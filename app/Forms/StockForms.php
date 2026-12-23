<?php

namespace App\Forms;

use App\Models\AuditLog;
use App\Models\Entry;
use App\Models\Item;
use App\Models\User;
use App\Services\Ledger;
use App\Support\Fmt;
use App\Support\RuleViolation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StockForms
{
    public function barang(Request $r, User $u): Form
    {
        $it = $r->integer('id') ? Item::with('recipe')->findOrFail($r->integer('id')) : null;
        $kind = $it->kind ?? (in_array($r->query('jenis'), ['mainan', 'bahan', 'menu'], true) ? $r->query('jenis') : 'mainan');
        $menu = $kind === 'menu';
        $units = array_intersect_key(config('ccm.units'), ['nasi' => 1, 'booth' => 1]);

        return (new Form($it ? "Ubah $it->name" : "Tambah $kind", [
            ['name' => 'name', 'label' => 'Nama', 'value' => $it?->name],
            ['name' => 'sku', 'label' => 'Kode (SKU)', 'value' => $it?->sku],
            $kind !== 'mainan' && ! $it ? ['name' => 'biz', 'label' => 'Usaha', 'type' => 'select', 'options' => $units] : null,
            $menu ? null : ['name' => 'uom', 'label' => 'Satuan', 'value' => $it->uom ?? ($kind === 'bahan' ? 'kg' : 'pcs')],
            $kind === 'bahan' ? null : ['name' => 'price', 'label' => 'Harga jual', 'type' => 'money', 'value' => $it?->price],
            $menu ? null : ['name' => 'min', 'label' => 'Stok minimum', 'type' => 'num', 'optional' => true, 'value' => $it?->min, 'hint' => 'Muncul pemberitahuan bila stok sampai di angka ini.'],
            $menu || $it ? null : ['name' => 'qty', 'label' => 'Stok awal (opsional)', 'type' => 'num', 'optional' => true, 'hint' => 'Hanya untuk barang yang sudah Anda punya sebelum memakai aplikasi.'],
            $menu || $it ? null : ['name' => 'cost', 'label' => 'Harga modal per satuan', 'type' => 'money', 'optional' => true],
            $menu ? ['name' => 'recipe', 'type' => 'rows', 'widths' => '2fr 1fr', 'value' => $it?->recipe->map->only('item_id', 'qty')->all(), 'cols' => [
                ['name' => 'item_id', 'label' => 'Bahan', 'type' => 'select', 'options' => Form::items('bahan')],
                ['name' => 'qty', 'label' => 'Jumlah per porsi', 'type' => 'num'],
            ]] : null,
        ], function (array $v, string $key) use ($it, $kind, $menu, $u) {
            return DB::transaction(function () use ($v, $key, $it, $kind, $menu, $u) {
                $twin = Item::whereRaw('lower(sku) = ?', [mb_strtolower($v['sku'])])->first();
                if ($twin && $twin->id !== $it?->id) {
                    throw new RuleViolation("Kode {$v['sku']} sudah dipakai $twin->name.");
                }
                if ($kind !== 'bahan' && $v['price'] <= 0) {
                    throw new RuleViolation('Harga jual belum diisi.');
                }
                if (($v['qty'] ?? 0) > 0 xor ($v['cost'] ?? 0) > 0) {
                    throw new RuleViolation('Stok awal perlu jumlah dan harga modal.');
                }
                if ($menu && (count(array_unique(array_column($v['recipe'], 'item_id'))) !== count($v['recipe']) || min(array_column($v['recipe'], 'qty')) <= 0)) {
                    throw new RuleViolation('Tiap bahan cukup satu baris dengan jumlah lebih dari 0.');
                }
                if ($it && isset($v['uom']) && $v['uom'] !== $it->uom && $it->qty !== 0) {
                    throw new RuleViolation('Satuan tidak bisa diganti selama masih ada stok, karena jumlahnya akan salah arti.');
                }
                $before = $it?->only('name', 'sku', 'uom', 'price', 'min');
                $item = $it ?? new Item(['kind' => $kind, 'biz' => $v['biz'] ?? 'edu']);
                $item->fill(['name' => $v['name'], 'sku' => $v['sku'], 'uom' => $menu ? 'porsi' : $v['uom'], 'price' => $v['price'] ?? 0, 'min' => $v['min'] ?? 0])->save();
                if ($menu) {
                    $item->recipe()->delete();
                    $item->recipe()->createMany($v['recipe']);
                }
                AuditLog::note($it ? 'Ubah barang' : 'Tambah barang', $item->name.': '.json_encode(['sebelum' => $before, 'sesudah' => $item->only('name', 'sku', 'uom', 'price', 'min')], JSON_UNESCAPED_UNICODE));
                if ($v['qty'] ?? 0) {
                    app(Ledger::class)->post($u, $key, today()->toDateString(), ['type' => 'opening', 'item_id' => $item->id, 'qty' => $v['qty'], 'cost' => $v['cost']]);
                }

                return "$item->name disimpan";
            });
        }))->with(wide: $menu, live: $menu ? 'resep' : null, data: $menu ? ['cost' => Item::where('kind', 'bahan')->get()->mapWithKeys(fn ($i) => [$i->id => $i->cost()])] : []);
    }

    public function sembunyikan(Request $r, User $u): Form
    {
        $it = Item::findOrFail($r->integer('id'));

        return (new Form("Berhenti menjual $it->name", [], function () use ($it) {
            if ($it->qty !== 0) {
                throw new RuleViolation('Stoknya masih ada. Habiskan atau nolkan lewat stok opname dulu.');
            }
            $used = Item::where('active', true)->whereHas('recipe', fn ($q) => $q->where('item_id', $it->id))->first();
            if ($used) {
                throw new RuleViolation("Masih dipakai di resep $used->name.");
            }
            $it->update(['active' => false]);
            AuditLog::note('Sembunyikan barang', $it->name);

            return "$it->name disembunyikan";
        }))->with(intro: 'Barang hilang dari kasir dan daftar stok. Riwayatnya tetap tersimpan.', submit: 'Ya, sembunyikan');
    }

    public function opname(Request $r, User $u): Form
    {
        $items = Item::where('kind', '<>', 'menu')->where('qty', '>', 0)->orderBy('name')->get();

        return (new Form('Stok opname', [
            ['name' => 'item_id', 'label' => 'Barang', 'type' => 'select', 'options' => $items->mapWithKeys(fn ($i) => [$i->id => "$i->name ($i->uom)"])->all(), 'value' => $r->query('id'), 'full' => true],
            Form::date(),
            ['name' => 'actual', 'label' => 'Jumlah fisik', 'type' => 'num', 'placeholder' => 'Hasil hitung'],
            ['name' => 'memo', 'label' => 'Keterangan (opsional)', 'full' => true, 'optional' => true],
        ], Form::posting($u, 'opname', 'Stok disesuaikan')))
            ->with(intro: 'Masukkan jumlah hasil hitung fisik. Selisihnya otomatis masuk ke biaya barang rusak & selisih stok.', live: 'opname', data: ['stock' => $items->mapWithKeys(fn ($i) => [$i->id => [$i->qty, $i->uom]])]);
    }

    public function rusak(Request $r, User $u): Form
    {
        $items = Item::where('kind', '<>', 'menu')->where('qty', '>', 0)->orderBy('name')->get();

        return (new Form('Barang rusak, basi, atau hilang', [
            ['name' => 'item_id', 'label' => 'Barang', 'type' => 'select', 'options' => $items->mapWithKeys(fn ($i) => [$i->id => "$i->name, sisa ".Fmt::qty($i->qty)." $i->uom"])->all(), 'value' => $r->query('id'), 'full' => true],
            Form::date(), ['name' => 'qty', 'label' => 'Jumlah rusak', 'type' => 'num'],
            ['name' => 'memo', 'label' => 'Alasan', 'full' => true, 'placeholder' => 'Contoh: listrik padam, es mencair'],
        ], Form::posting($u, 'waste', 'Kerusakan dicatat, stok berkurang')))->with(submit: 'Catat kerusakan');
    }

    public function retur(Request $r, User $u): Form
    {
        $e = Entry::where('kind', 'jual')->findOrFail($r->integer('id'));
        $done = $e->done();
        $items = Item::findMany(array_column($e->details(), 'item_id'))->keyBy('id');
        $lines = [];
        foreach ($e->details() as $d) {
            $left = $d['qty'] - ($done[$d['item_id']] ?? 0);
            if ($left > 0) {
                $lines[$d['item_id']] = ['label' => $items[$d['item_id']]->name, 'max' => $left, 'uom' => $items[$d['item_id']]->uom, 'unit' => $d['net'] / $d['qty'] * 1000];
            }
        }

        return (new Form('Retur dari pelanggan', [
            ['name' => 'items', 'type' => 'lines', 'items' => $lines],
            Form::date(), ['label' => 'Uang dikembalikan lewat'] + Form::method(value: 'tunai'),
            ['name' => 'damaged', 'label' => 'Kondisi mainan', 'type' => 'select', 'options' => ['0' => 'Bagus, masuk stok lagi', '1' => 'Rusak, tidak bisa dijual'], 'hint' => 'Makanan dan minuman tidak kembali ke stok.'],
            ['name' => 'memo', 'label' => 'Alasan retur'],
        ], Form::posting($u, 'sale_return', 'Retur dicatat', $e->id, command: fn ($v) => ['items' => $v['items'], 'method' => $v['method'], 'damaged' => $v['damaged'] === 1])))
            ->with(intro: $e->number().' · '.Fmt::date($e->date).' · '.$e->memo, submit: 'Kembalikan uang', live: 'retur');
    }
}

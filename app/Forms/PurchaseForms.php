<?php

namespace App\Forms;

use App\Models\Contact;
use App\Models\Entry;
use App\Models\Item;
use App\Models\User;
use App\Support\Fmt;
use App\Support\RuleViolation;
use Illuminate\Http\Request;

class PurchaseForms
{
    public function beli(Request $r, User $u): Form
    {
        return (new Form('Catat pembelian', [
            Form::date(),
            ['name' => 'contact_id', 'label' => 'Pemasok', 'type' => 'select', 'options' => Contact::active('pemasok')->get()->mapWithKeys(fn ($c) => [$c->id => "$c->name ($c->detail)"])->all()],
            ['name' => 'items', 'type' => 'rows', 'widths' => '2.2fr 1fr 1.3fr', 'cols' => [
                ['name' => 'item_id', 'label' => 'Barang', 'type' => 'select', 'options' => Form::items('mainan', 'bahan')],
                ['name' => 'qty', 'label' => 'Jumlah', 'type' => 'num', 'placeholder' => 'Jumlah'],
                ['name' => 'price', 'label' => 'Harga per satuan', 'type' => 'decimal', 'placeholder' => 'Harga satuan'],
            ]],
            ['name' => 'currency', 'label' => 'Mata uang harga', 'type' => 'select', 'options' => ['IDR' => 'Rupiah', 'CNY' => 'Yuan (CNY)', 'USD' => 'Dolar (USD)']],
            ['name' => 'rate', 'label' => 'Kurs ke rupiah', 'type' => 'decimal', 'optional' => true, 'placeholder' => 'Contoh 2280', 'hint' => 'Diisi hanya bila harga bukan rupiah.'],
            ['name' => 'extra', 'label' => 'Ongkir + bea masuk (Rp)', 'type' => 'money', 'optional' => true, 'hint' => 'Dibagi ke harga modal tiap barang.'],
            Form::method(credit: true),
            ['name' => 'transit', 'label' => 'Status barang', 'type' => 'select', 'full' => true, 'options' => ['0' => 'Sudah diterima, langsung masuk stok', '1' => 'Masih dikirim (impor atau luar kota)']],
        ], Form::posting($u, 'purchase', fn ($v) => $v['transit'] === 1 ? 'Pembelian disimpan. Stok bertambah saat kiriman diterima.' : 'Pembelian disimpan, stok bertambah', command: function ($v) {
            if ($v['currency'] !== 'IDR' && ! $v['rate']) {
                throw new RuleViolation('Kurs belum diisi.');
            }

            return ['contact_id' => $v['contact_id'], 'items' => $v['items'], 'rate' => $v['currency'] === 'IDR' ? null : $v['rate'], 'extra' => $v['extra'], 'method' => $v['method'], 'transit' => $v['transit'] === 1];
        })))->with(wide: true, submit: 'Simpan pembelian', live: 'beli');
    }

    public function terima(Request $r, User $u): Form
    {
        $e = Entry::where('kind', 'beli')->findOrFail($r->integer('id'));

        return (new Form('Terima kiriman', [
            ['name' => 'items', 'type' => 'lines', 'items' => self::remaining($e), 'fill' => true],
            Form::date(),
            ['name' => 'rest', 'label' => 'Bila ada yang kurang', 'type' => 'select', 'options' => ['menyusul' => 'Sisanya masih menyusul', 'hilang' => 'Sisanya hilang atau rusak, catat rugi']],
            ['name' => 'extra', 'label' => 'Bea atau ongkir tambahan', 'type' => 'money', 'optional' => true, 'hint' => 'Yang baru dibayar saat barang datang.'],
            ['label' => 'Tambahan dibayar lewat'] + Form::method(),
        ], Form::posting($u, 'receive', 'Kiriman diterima, stok bertambah', $e->id, command: fn ($v) => ['items' => $v['items'], 'rest_lost' => $v['rest'] === 'hilang', 'extra' => $v['extra'], 'method' => $v['method']])))
            ->with(intro: "$e->memo, dibeli ".Fmt::date($e->date).'. Hitung fisiknya dulu, lalu isi jumlah yang benar-benar datang.', submit: 'Terima barang');
    }

    public function kembalikan(Request $r, User $u): Form
    {
        $e = Entry::with('lines')->where('kind', 'beli')->findOrFail($r->integer('id'));

        return (new Form('Retur ke pemasok', [
            ['name' => 'items', 'type' => 'lines', 'items' => self::remaining($e)],
            Form::date(), ['name' => 'refund', 'label' => 'Nilai yang dikembalikan pemasok', 'type' => 'money'],
            ['label' => 'Dikembalikan lewat', 'options' => ['utang' => 'Potong utang', 'bank' => 'Bank / transfer', 'tunai' => 'Kas (tunai)']] + Form::method(value: $e->lines->contains('acc', '2-1100') ? 'utang' : 'bank'),
            ['name' => 'memo', 'label' => 'Alasan', 'placeholder' => 'Contoh: 3 unit cacat pabrik'],
        ], Form::posting($u, 'purchase_return', 'Retur ke pemasok dicatat', $e->id)))->with(intro: "$e->memo, ".Fmt::date($e->date), submit: 'Simpan retur');
    }

    private static function remaining(Entry $e): array
    {
        $done = $e->done();
        $items = Item::findMany(array_column($e->details(), 'item_id'))->keyBy('id');
        $out = [];
        foreach ($e->details() as $d) {
            $left = $d['qty'] - ($done[$d['item_id']] ?? 0);
            if ($left > 0) {
                $out[$d['item_id']] = ['label' => $items[$d['item_id']]->name, 'max' => $left, 'uom' => $items[$d['item_id']]->uom, 'unit' => $d['net'] / $d['qty'] * 1000];
            }
        }

        return $out;
    }
}

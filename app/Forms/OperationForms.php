<?php

namespace App\Forms;

use App\Models\AuditLog;
use App\Models\Contact;
use App\Models\Roster;
use App\Models\User;
use App\Services\Engine;
use App\Services\Ledger;
use App\Services\Rosters;
use App\Support\Fmt;
use App\Support\RuleViolation;
use Illuminate\Http\Request;

class OperationForms
{
    public function __construct(private Ledger $ledger, private Engine $engine) {}

    public function kontak(Request $r, User $u): Form
    {
        $c = $r->integer('id') ? Contact::findOrFail($r->integer('id')) : null;
        $kind = $c->kind ?? (in_array($r->query('jenis'), ['pemasok', 'penyewa', 'karyawan'], true) ? $r->query('jenis') : 'pemasok');

        return new Form($c ? "Ubah $c->name" : "Tambah $kind", [
            ['name' => 'name', 'label' => 'Nama', 'value' => $c?->name],
            $kind === 'pemasok'
                ? ['name' => 'detail', 'label' => 'Asal', 'type' => 'select', 'options' => ['Jakarta' => 'Jakarta', 'Impor' => 'Impor', 'Lokal' => 'Lokal'], 'value' => $c?->detail]
                : ['name' => 'detail', 'label' => $kind === 'penyewa' ? 'Ruangan' : 'Jabatan', 'optional' => true, 'value' => $c?->detail],
            $kind === 'karyawan' ? ['name' => 'biz', 'label' => 'Bekerja di', 'type' => 'select', 'options' => config('ccm.units'), 'value' => $c?->biz] : null,
            $kind === 'pemasok' ? null : ['name' => 'amount', 'label' => $kind === 'penyewa' ? 'Sewa per bulan' : 'Gaji pokok per bulan', 'type' => 'money', 'value' => $c?->amount],
            $kind === 'karyawan' ? ['name' => 'leave_days', 'label' => 'Jatah cuti per tahun', 'type' => 'select', 'optional' => true, 'options' => array_map(fn ($n) => "$n hari", range(0, 30)), 'value' => $c->leave_days ?? 12] : null,
            $c ? ['name' => 'active', 'label' => 'Status', 'type' => 'select', 'options' => ['1' => 'Aktif', '0' => 'Tidak aktif lagi'], 'value' => (string) (int) $c->active] : null,
        ], function (array $v) use ($c, $kind) {
            if ($kind !== 'pemasok' && $v['amount'] <= 0) {
                throw new RuleViolation('Jumlah per bulan belum diisi.');
            }
            if ($c && $v['active'] === 0 && collect($this->ledger->outstanding())->contains('contact_id', $c->id)) {
                throw new RuleViolation("$c->name masih punya tagihan, utang, atau deposit. Selesaikan dulu supaya tidak terlupa.");
            }
            $before = $c?->only('name', 'detail', 'amount', 'active');
            $contact = $c ?? new Contact(['kind' => $kind]);
            $contact->fill(['name' => $v['name'], 'detail' => $v['detail'] ?? '', 'amount' => $v['amount'] ?? 0, 'biz' => $kind === 'penyewa' ? 'sewa' : $v['biz'] ?? 'umum', 'active' => ($v['active'] ?? 1) === 1, 'leave_days' => $v['leave_days'] ?? $c->leave_days ?? 12])->save();
            if (! $contact->active) {
                // Tanpa ini, toko terlihat ada yang jaga padahal orangnya sudah keluar.
                Roster::where('contact_id', $contact->id)->where('date', '>', today()->toDateString())->delete();
            }
            AuditLog::note($c ? "Ubah $kind" : "Tambah $kind", $contact->name.': '.json_encode(['sebelum' => $before, 'sesudah' => $contact->only('name', 'detail', 'amount', 'active')], JSON_UNESCAPED_UNICODE));

            return "$contact->name disimpan";
        });
    }

    public function tagih(Request $r, User $u): Form
    {
        $c = Contact::active('penyewa')->findOrFail($r->integer('id'));
        $period = $this->period($r);

        return (new Form("Tagihan sewa $c->name", [['label' => 'Tanggal tagihan', 'value' => min(today()->toDateString(), $period.'-01')] + Form::date()],
            Form::posting($u, 'rent_invoice', 'Tagihan sewa dibuat', fixed: ['contact_id' => $c->id, 'period' => $period])))
            ->with(intro: Fmt::month($period).' · '.Fmt::rp($c->amount), submit: 'Buat tagihan');
    }

    public function bayar(Request $r, User $u): Form
    {
        $o = $this->open($r);
        $rent = $o['account'] === '1-1300';

        return (new Form(($rent ? 'Terima sewa ' : 'Bayar utang ').$o['name'], [
            Form::date(), Form::method(), ['name' => 'amount', 'label' => 'Jumlah', 'type' => 'money', 'value' => $o['amount'], 'full' => true],
        ], Form::posting($u, 'settle', $rent ? 'Pembayaran sewa diterima' : 'Pembayaran utang disimpan', fixed: ['reference' => $o['ref']])))
            ->with(intro: 'Sisa '.Fmt::rp($o['amount']).'. Boleh dibayar sebagian.');
    }

    public function hapus(Request $r, User $u): Form
    {
        $o = $this->open($r, '1-1300');

        return (new Form("Hapus piutang {$o['name']}", [
            Form::date(), ['name' => 'amount', 'label' => 'Jumlah yang tidak tertagih', 'type' => 'money', 'value' => $o['amount']],
            ['name' => 'memo', 'label' => 'Alasan', 'full' => true, 'placeholder' => 'Contoh: penyewa pindah tanpa kabar'],
        ], Form::posting($u, 'write_off', 'Piutang dihapus dan dicatat sebagai kerugian', fixed: ['reference' => $o['ref']])))
            ->with(intro: 'Pakai hanya bila uangnya sudah pasti tidak akan diterima. Jumlahnya menjadi biaya.', submit: 'Hapus piutang');
    }

    public function deposit(Request $r, User $u): Form
    {
        $c = Contact::active('penyewa')->findOrFail($r->integer('id'));

        return (new Form("Deposit $c->name", [Form::date(), Form::method(), ['name' => 'amount', 'label' => 'Jumlah deposit', 'type' => 'money', 'value' => $c->amount, 'full' => true]],
            Form::posting($u, 'deposit_in', 'Deposit diterima', fixed: ['contact_id' => $c->id])))
            ->with(intro: 'Deposit adalah uang titipan, bukan pendapatan. Dipakai bila penyewa menunggak atau merusak ruangan.', submit: 'Terima deposit');
    }

    public function pakaideposit(Request $r, User $u): Form
    {
        $o = $this->open($r, '2-1200');
        $bills = collect($this->ledger->outstanding('1-1300'))->where('contact_id', $o['contact_id']);

        return (new Form("Deposit {$o['name']}", [
            ['name' => 'use', 'label' => 'Dipakai untuk', 'type' => 'select', 'full' => true, 'options' => $bills->mapWithKeys(fn ($b) => [$b['ref'] => 'Menutup sewa yang belum dibayar '.Fmt::rp($b['amount'])])->all() + ['kembali' => 'Dikembalikan ke penyewa']],
            Form::date(), Form::method(), ['name' => 'amount', 'label' => 'Jumlah', 'type' => 'money', 'full' => true, 'value' => $bills->isEmpty() ? $o['amount'] : min($o['amount'], $bills->first()['amount'])],
        ], function (array $v, string $key) use ($u, $o) {
            $body = $v['use'] === 'kembali'
                ? ['type' => 'deposit_out', 'reference' => $o['ref'], 'amount' => $v['amount'], 'method' => $v['method']]
                : ['type' => 'deposit_apply', 'reference' => $o['ref'], 'invoice' => $v['use'], 'amount' => $v['amount']];
            $this->ledger->post($u, $key, $v['date'], $body);

            return $v['use'] === 'kembali' ? 'Deposit dikembalikan' : 'Deposit dipakai untuk menutup sewa';
        }))->with(intro: 'Sisa deposit '.Fmt::rp($o['amount']).'.');
    }

    public function gaji(Request $r, User $u): Form
    {
        $c = Contact::active('karyawan')->findOrFail($r->integer('id'));
        $period = $this->period($r);
        $days = Rosters::month($period, $c->id)[$c->id] ?? [];
        $came = implode(', ', array_map(fn ($s) => mb_strtolower(Roster::STATUS[$s])." $days[$s] hari", array_keys(array_intersect_key(Roster::STATUS, array_diff_key($days, ['jadwal' => 0, 'libur' => 0])))));

        return (new Form("Gaji $c->name", [
            Form::date(), Form::method(), ['name' => 'bonus', 'label' => 'Bonus / lembur', 'type' => 'money', 'optional' => true], ['name' => 'cut', 'label' => 'Potongan', 'type' => 'money', 'optional' => true],
        ], Form::posting($u, 'payroll', "Gaji $c->name dibayar", fixed: ['contact_id' => $c->id, 'period' => $period])))
            ->with(intro: Fmt::month($period).' · gaji pokok '.Fmt::rp($c->amount).($came ? ". Absen: $came".($days['menit'] ? ', bekerja '.Fmt::id($days['menit'] / 60, 1).' jam' : '').($days['telat'] ? ", terlambat {$days['telat']} kali" : '').'.' : ''), submit: 'Bayar gaji', live: 'gaji', data: ['base' => $c->amount]);
    }

    public function kas(Request $r, User $u): Form
    {
        return new Form('Catat kas & biaya', [
            ['name' => 'template', 'label' => 'Jenis transaksi', 'type' => 'select', 'options' => array_column($this->engine->templates(), 'name', 'key'), 'full' => true],
            Form::date(), ['name' => 'amount', 'label' => 'Jumlah', 'type' => 'money'], Form::method(value: 'tunai'),
            ['name' => 'biz', 'label' => 'Untuk usaha', 'type' => 'select', 'options' => config('ccm.units'), 'value' => 'umum'],
            ['name' => 'memo', 'label' => 'Keterangan (opsional)', 'full' => true, 'optional' => true],
        ], Form::posting($u, 'simple', 'Transaksi disimpan'));
    }

    public function jurnal(Request $r, User $u): Form
    {
        $accounts = collect($this->engine->accounts())->reject(fn ($a) => str_starts_with($a['code'], '1-14') || in_array($a['code'], ['1-1500', '2-1200'], true));

        return (new Form('Jurnal manual', [
            Form::date(), ['name' => 'memo', 'label' => 'Keterangan'],
            ['name' => 'lines', 'type' => 'rows', 'widths' => '2.4fr 1.2fr 1.2fr', 'value' => [['acc' => '1-1100'], ['acc' => '1-1200']], 'cols' => [
                ['name' => 'acc', 'label' => 'Akun', 'type' => 'select', 'options' => $accounts->map(fn ($a) => "{$a['code']} {$a['name']}")->all()],
                ['name' => 'd', 'label' => 'Debit', 'type' => 'money', 'optional' => true, 'placeholder' => 'Debit'], ['name' => 'c', 'label' => 'Kredit', 'type' => 'money', 'optional' => true, 'placeholder' => 'Kredit'],
            ]],
        ], Form::posting($u, 'manual', 'Jurnal disimpan')))
            ->with(wide: true, live: 'jurnal', intro: 'Untuk transaksi yang belum ada di menu lain. Akun stok, kiriman, dan deposit tidak tersedia di sini supaya rinciannya tetap cocok.');
    }

    private function period(Request $r): string
    {
        $p = (string) $r->query('bulan');

        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $p) ? $p : today()->format('Y-m');
    }

    private function open(Request $r, ?string $account = null): array
    {
        $o = $this->ledger->outstanding($account, [(string) $r->query('ref')])[$r->query('ref')] ?? abort(404, 'Tagihan sudah selesai.');

        return $o + ['name' => $o['contact_id'] ? Contact::find($o['contact_id'])->name : ''];
    }
}

<?php

namespace App\Forms;

use App\Models\AuditLog;
use App\Models\Entry;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\User;
use App\Services\Guardian;
use App\Services\Ledger;
use App\Support\Fmt;
use App\Support\RuleViolation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OwnerForms
{
    public function batal(Request $r, User $u): Form
    {
        $e = Entry::findOrFail($r->integer('id'));

        return (new Form('Batalkan transaksi', [['name' => 'memo', 'label' => 'Alasan pembatalan', 'full' => true, 'placeholder' => 'Contoh: salah jumlah']], function (array $v, string $key) use ($u, $e) {
            app(Ledger::class)->post($u, $key, today()->toDateString(), ['type' => 'reversal'], $v['memo'], $e->id);
            AuditLog::note('Batalkan transaksi', $e->number()." $e->memo. Alasan: {$v['memo']}");

            return 'Transaksi dibatalkan dengan jurnal balik';
        }))->with(intro: $e->number()." · $e->memo. Catatan aslinya tetap ada, lalu dibuat jurnal kebalikannya.", submit: 'Batalkan transaksi');
    }

    public function pengguna(Request $r, User $u): Form
    {
        $who = $r->integer('id') ? User::findOrFail($r->integer('id')) : null;

        return new Form($who ? "Ubah $who->name" : 'Tambah pengguna', [
            ['name' => 'name', 'label' => 'Nama', 'value' => $who?->name],
            ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'value' => $who?->email],
            ['name' => 'role', 'label' => 'Peran', 'type' => 'select', 'options' => config('ccm.roles'), 'value' => $who->role ?? 'kasir', 'hint' => 'Kasir hanya bisa menjual. Admin mengelola transaksi. Pemilik bisa semuanya.'],
            ['name' => 'password', 'label' => $who ? 'Kata sandi baru (kosongkan bila tetap)' : 'Kata sandi', 'type' => 'password', 'optional' => (bool) $who, 'hint' => 'Minimal 10 huruf.'],
            $who ? ['name' => 'active', 'label' => 'Status', 'type' => 'select', 'options' => ['1' => 'Aktif', '0' => 'Tidak boleh masuk lagi'], 'value' => (string) (int) $who->active] : null,
        ], function (array $v) use ($who, $u) {
            if (! filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
                throw new RuleViolation('Email tidak valid.');
            }
            if (User::where('email', $v['email'])->where('id', '<>', $who->id ?? 0)->exists()) {
                throw new RuleViolation('Email sudah dipakai.');
            }
            if ($v['password'] !== null && mb_strlen($v['password']) < 10) {
                throw new RuleViolation('Kata sandi minimal 10 huruf.');
            }
            if ($who?->is($u) && ($v['role'] !== 'pemilik' || ($v['active'] ?? 1) === 0)) {
                throw new RuleViolation('Anda tidak bisa menurunkan atau menonaktifkan akun sendiri.');
            }
            $user = $who ?? new User;
            $user->fill(array_filter(['name' => $v['name'], 'email' => $v['email'], 'role' => $v['role'], 'password' => $v['password']], fn ($x) => $x !== null) + ['active' => ($v['active'] ?? 1) === 1])->save();
            AuditLog::note($who ? 'Ubah pengguna' : 'Tambah pengguna', "$user->name, $user->role, ".($user->active ? 'aktif' : 'nonaktif').($v['password'] ? ', kata sandi diganti' : ''));

            return "$user->name disimpan";
        });
    }

    public function tutupbuku(Request $r, User $u): Form
    {
        $lock = Setting::read('lock_date');

        return (new Form('Tutup buku', [['name' => 'date', 'label' => 'Kunci semua transaksi sampai tanggal', 'type' => 'date', 'full' => true, 'value' => $lock ?? today()->subMonthNoOverflow()->endOfMonth()->toDateString()]], function (array $v) use ($lock) {
            if ($v['date'] >= today()->toDateString()) {
                throw new RuleViolation('Tanggal tutup buku harus sebelum hari ini.');
            }
            Setting::write('lock_date', $v['date']);
            AuditLog::note($lock && $v['date'] < $lock ? 'Buka kembali buku' : 'Tutup buku', 'Dari '.($lock ?? 'belum pernah')." menjadi {$v['date']}");

            return 'Pembukuan sampai '.Fmt::date($v['date']).' dikunci';
        }))->with(intro: 'Setelah laporan bulan itu diperiksa, kunci supaya angkanya tidak berubah lagi. Tanggal bisa dimundurkan, tetapi tercatat di riwayat.', submit: 'Kunci pembukuan');
    }

    public function bukashift(Request $r, User $u): Form
    {
        return (new Form('Buka shift', [['name' => 'opening', 'label' => 'Uang di laci sekarang', 'type' => 'money', 'optional' => true, 'full' => true]], function (array $v) use ($u) {
            if ($u->openShift()) {
                throw new RuleViolation('Shift Anda masih terbuka.');
            }
            Shift::create(['user_id' => $u->id, 'opened_at' => now(), 'opening' => $v['opening']]);

            return 'Shift dibuka. Selamat bekerja!';
        }))->with(intro: 'Hitung uang tunai di laci sebelum mulai berjualan.', submit: 'Mulai shift');
    }

    public function tutupshift(Request $r, User $u): Form
    {
        $shift = $u->openShift() ?? abort(404, 'Tidak ada shift yang terbuka.');

        // Jumlah menurut catatan sengaja tidak ditampilkan, supaya kasir melaporkan hasil hitung sebenarnya.
        return (new Form('Tutup shift', [
            ['name' => 'counted', 'label' => 'Uang di laci sekarang', 'type' => 'money', 'full' => true],
            ['name' => 'note', 'label' => 'Catatan (opsional)', 'optional' => true, 'full' => true],
        ], function (array $v, string $key) use ($u, $shift) {
            [$expected, $diff] = DB::transaction(function () use ($v, $u, $shift) {
                $shift = Shift::whereKey($shift->id)->whereNull('closed_at')->lockForUpdate()->first() ?? throw new RuleViolation('Shift ini sudah ditutup.');
                $expected = $shift->expectedCash();
                $diff = $v['counted'] - $expected;
                if ($diff !== 0) {
                    app(Ledger::class)->post($u, "shift-$shift->id", today()->toDateString(), ['type' => 'cash_count', 'expected' => $expected, 'counted' => $v['counted']],
                        ($diff < 0 ? 'Kas kurang' : 'Kas lebih')." saat tutup shift $u->name");
                }
                $shift->update(['closed_at' => now(), 'expected' => $expected, 'counted' => $v['counted'], 'note' => $v['note']]);

                return [$expected, $diff];
            });
            defer(fn () => app(Guardian::class)->backup('tutup shift'));

            return $diff === 0 ? 'Shift ditutup. Uang di laci pas.' : 'Shift ditutup. Uang '.($diff < 0 ? 'kurang ' : 'lebih ').Fmt::rp(abs($diff)).' dari catatan '.Fmt::rp($expected).'.';
        }))->with(intro: 'Dibuka '.$shift->opened_at->translatedFormat('j M, H.i').'. Hitung semua uang tunai di laci, termasuk modal awal.', submit: 'Tutup shift');
    }
}

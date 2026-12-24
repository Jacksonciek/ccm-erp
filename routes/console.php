<?php

use App\Models\AuditLog;
use App\Models\Entry;
use App\Models\User;
use App\Services\Engine;
use App\Services\Guardian;
use App\Services\Ledger;
use App\Services\Rosters;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;

Artisan::command('ccm:demo {--force : Tanpa bertanya lagi}', function (Engine $engine, Ledger $ledger, Guardian $guardian) {
    if (! config('ccm.demo') || app()->isProduction()) {
        $this->error('Ditolak: CCM_DEMO harus true dan aplikasi tidak boleh di mode production. Ini melindungi data asli.');

        return 1;
    }
    $demo = $engine->run('demo', args: [today()->toDateString()]); // dibuat dulu: bila mesin rusak, data lama belum tersentuh
    if (Schema::hasTable('entries') && Entry::exists()) {
        if (! $this->option('force') && ! $this->confirm('Semua data sekarang diganti data contoh. Lanjutkan?')) {
            return 1;
        }
        if (DB::getDriverName() === 'sqlite' && DB::getDatabaseName() !== ':memory:') {
            $this->line('Data lama dicadangkan ke '.$guardian->backup('sebelum data contoh'));
        }
    }
    Artisan::call('migrate:fresh', ['--force' => true]);

    DB::transaction(function () use ($demo, $ledger) {
        $now = now();
        foreach (['pemilik' => 'Pemilik Contoh', 'admin' => 'Admin Contoh', 'kasir' => 'Kasir Contoh'] as $role => $name) {
            User::create(['name' => $name, 'email' => "$role@demo.test", 'password' => config('ccm.demo_password'), 'role' => $role, 'active' => true]);
        }
        $stamp = fn ($row) => $row + ['created_at' => $now, 'updated_at' => $now];
        DB::table('contacts')->insert(array_map($stamp, $demo['book']['contacts']));
        DB::table('items')->insert(array_map(fn ($i) => $stamp(array_diff_key($i, ['recipe' => 0])), $demo['book']['items']));
        foreach ($demo['book']['items'] as $i) {
            DB::table('ingredients')->insert(array_map(fn ($r) => ['menu_id' => $i['id']] + $r, $i['recipe']));
        }
        foreach ($demo['book']['entries'] as $k => $e) {
            $ledger->store(array_diff_key($e, ['hash' => 0]), $e['hash'], $demo['flows'][$k], createdAt: $e['date'].' 09:00:00');
        }
        Rosters::demo();
    });
    $check = $guardian->verify();
    $this->info(($check['ok'] ? 'Siap: ' : 'ADA YANG TIDAK COCOK: ').$check['count'].' transaksi contoh. Akun dan kata sandinya ada di .env (CCM_DEMO_PASSWORD).');

    return $check['ok'] ? 0 : 1;
})->purpose('Mengisi database dengan data contoh');

Artisan::command('ccm:pemilik', function () {
    $name = $this->ask('Nama');
    $email = $this->ask('Email');
    $password = $this->secret('Kata sandi (minimal 10 huruf)');
    if (! $name || ! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen((string) $password) < 10) {
        $this->error('Nama, email yang benar, dan kata sandi minimal 10 huruf wajib diisi.');

        return 1;
    }
    $user = User::updateOrCreate(['email' => $email], ['name' => $name, 'password' => Hash::make($password), 'role' => 'pemilik', 'active' => true]);
    AuditLog::note('Akun pemilik dari terminal', $user->name, $user->id);
    $this->info("Akun $user->name siap dipakai.");
})->purpose('Membuat akun pemilik, atau mengganti kata sandinya bila lupa');

Artisan::command('ccm:periksa', function (Guardian $guardian) {
    $r = $guardian->verify();
    $this->table(['Pemeriksaan', 'Hasil', 'Keterangan'], array_map(fn ($c) => [$c['label'], $c['ok'] ? 'cocok' : 'TIDAK COCOK', $c['detail']], $r['checks']));

    return $r['ok'] ? 0 : 1;
})->purpose('Menghitung ulang seluruh pembukuan dari transaksi pertama');

Artisan::command('ccm:cadangkan', function (Guardian $guardian) {
    $this->info('Cadangan: '.$guardian->backup('terjadwal'));
})->purpose('Membuat cadangan database');

Artisan::command('ccm:pulihkan {berkas? : Nama berkas cadangan; kosongkan untuk memilih} {--force}', function (Guardian $guardian) {
    $list = array_column($guardian->backups(), 'path', 'name');
    $name = $this->argument('berkas') ?? ($list ? $this->choice('Pilih cadangan', array_keys($list), 0) : null);
    $file = $list[$name] ?? (is_file((string) $name) ? $name : null);
    if (! $file) {
        $this->error('Cadangan tidak ditemukan.');

        return 1;
    }
    $this->line(basename($file).' berisi '.$guardian->inspect($file).' transaksi. Data sekarang akan dicadangkan lebih dulu.');
    if (! $this->option('force') && ! $this->confirm('Ganti data sekarang dengan cadangan ini?')) {
        return 1;
    }
    $count = $guardian->restore($file);
    $check = $guardian->verify();
    $this->info("Dipulihkan: $count transaksi, pemeriksaan ".($check['ok'] ? 'cocok semua.' : 'MENEMUKAN MASALAH.'));

    return $check['ok'] ? 0 : 1;
})->purpose('Mengembalikan data dari cadangan');

Schedule::command('ccm:cadangkan')->dailyAt('22:30')->withoutOverlapping();
Schedule::command('ccm:periksa')->dailyAt('23:00')->withoutOverlapping();

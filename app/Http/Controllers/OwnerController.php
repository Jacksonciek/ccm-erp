<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\User;
use App\Services\Guardian;
use Illuminate\Http\Request;

class OwnerController
{
    public function show(Guardian $guardian)
    {
        return view('pengaturan', [
            'check' => Guardian::status(), 'lock' => Setting::read('lock_date'), 'users' => User::orderBy('name')->get(),
            'shifts' => Shift::with('user')->orderByDesc('id')->limit(10)->get(), 'backups' => array_slice($guardian->backups(), 0, 5),
            'logs' => AuditLog::with('user')->orderByDesc('id')->limit(30)->get(),
        ]);
    }

    public function verify(Request $request, Guardian $guardian)
    {
        $r = $guardian->verify();
        AuditLog::note('Periksa pembukuan', $r['ok'] ? 'Semua cocok' : 'Ada yang tidak cocok');
        $request->session()->flash('toast', $r['ok'] ? "Semua cocok, {$r['count']} transaksi diperiksa" : 'Ada yang tidak cocok. Lihat rinciannya.');

        return back();
    }

    public function backup(Request $request, Guardian $guardian)
    {
        $guardian->backup();
        $request->session()->flash('toast', 'Cadangan dibuat dan sudah diperiksa');

        return back();
    }

    public function download(Guardian $guardian, string $name)
    {
        $file = collect($guardian->backups())->firstWhere('name', $name) ?? abort(404);
        AuditLog::note('Unduh cadangan', $name);

        return response()->download($file['path']);
    }
}

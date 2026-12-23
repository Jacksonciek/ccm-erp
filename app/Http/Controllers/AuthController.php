<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController
{
    public function form()
    {
        return view('masuk', ['demo' => $this->demoAllowed()]);
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|string|max:200', 'password' => 'required|string|max:200']);
        // Kata sandi akun contoh diketahui umum, jadi akunnya mati begitu data asli dipakai.
        $demoAccount = str_ends_with(mb_strtolower($data['email']), '@demo.test') && ! config('ccm.demo');
        if ($demoAccount || ! Auth::attempt([...$data, 'active' => true], $request->boolean('remember'))) {
            AuditLog::note('Gagal masuk', $data['email'], User::where('email', $data['email'])->value('id'));

            return back()->withInput(['email' => $data['email']])->withErrors(['email' => 'Email atau kata sandi salah.']);
        }

        return $this->enter($request);
    }

    /** Tombol masuk cepat. Hanya ada di data contoh pada komputer lokal. */
    public function demo(Request $request, string $role)
    {
        abort_unless($this->demoAllowed(), 404);
        Auth::login(User::where('role', $role)->where('email', 'like', '%@demo.test')->firstOrFail());

        return $this->enter($request);
    }

    public function logout(Request $request)
    {
        AuditLog::note('Keluar', $request->user()->name);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function enter(Request $request)
    {
        $request->session()->regenerate();
        AuditLog::note('Masuk', $request->user()->name);

        return redirect()->intended($request->user()->manages() ? '/' : '/kasir');
    }

    private function demoAllowed(): bool
    {
        return config('ccm.demo') && app()->environment('local', 'testing');
    }
}

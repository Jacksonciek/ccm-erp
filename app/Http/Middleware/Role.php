<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** role:kasir = semua pengguna aktif, role:admin = admin dan pemilik, role:pemilik = pemilik saja. */
class Role
{
    public function handle(Request $request, Closure $next, string $role)
    {
        $user = $request->user();
        if (! $user->active) {
            Auth::logout();
            $request->session()->invalidate();

            return $request->expectsJson() ? response()->json(['message' => 'Akun ini sudah dinonaktifkan.'], 401) : redirect()->route('login');
        }
        if (! self::allows($user, $role)) {
            // Kasir yang membuka beranda langsung diarahkan ke pekerjaannya.
            return $request->is('/') ? redirect()->route('kasir') : abort(403, 'Bagian ini tidak tersedia untuk peran '.config('ccm.roles')[$user->role].'.');
        }

        return $next($request);
    }

    public static function allows($user, string $role): bool
    {
        return match ($role) {
            'kasir' => true, 'admin' => $user->manages(), default => $user->isOwner()
        };
    }
}

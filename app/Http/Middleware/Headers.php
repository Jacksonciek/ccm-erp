<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Halaman keuangan tidak boleh dibingkai situs lain atau menjalankan skrip dari luar. */
class Headers
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        $response->headers->add([
            'X-Frame-Options' => 'DENY', 'X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'same-origin',
            'Content-Security-Policy' => "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; img-src 'self' data:; connect-src 'self' https://fonts.googleapis.com https://fonts.gstatic.com; frame-ancestors 'none'; base-uri 'self'; form-action 'self'",
        ]);

        return $response;
    }
}

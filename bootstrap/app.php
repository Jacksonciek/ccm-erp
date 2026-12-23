<?php

use App\Http\Middleware\Headers;
use App\Http\Middleware\Role;
use App\Support\EngineDown;
use App\Support\RuleViolation;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['role' => Role::class]);
        $middleware->web(append: [Headers::class]);
        $middleware->redirectGuestsTo('/masuk');
        $middleware->redirectUsersTo('/');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontReport(RuleViolation::class);
        $exceptions->render(fn (RuleViolation $e, Request $r) => $r->expectsJson() ? response()->json(['message' => $e->getMessage()], 422) : null);
        $exceptions->render(function (EngineDown $e, Request $r) {
            $message = 'Mesin akuntansi tidak berjalan, jadi tidak ada yang disimpan. Coba lagi atau hubungi pengelola aplikasi.';

            return $r->expectsJson() ? response()->json(['message' => $message], 503) : response()->view('gangguan', ['message' => $message, 'code' => 503], 503);
        });
    })->create();

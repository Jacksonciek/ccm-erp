<?php

namespace App\Providers;

use App\Services\Alerts;
use App\Services\Engine;
use App\Services\Reports;
use Illuminate\Cache\RateLimiting\Limit;
use App\Support\Aset;
use App\Support\Fmt;
use Illuminate\Foundation\AliasLoader;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Nama pendek untuk dipakai di Blade.
        AliasLoader::getInstance(['Fmt' => Fmt::class, 'Aset' => Aset::class]);
        $this->app->singleton(Engine::class);
        $this->app->scoped(Reports::class);
        $this->app->scoped(Alerts::class);
    }

    public function boot(): void
    {
        // Penebak kata sandi: 5 kali per email dan 20 kali per alamat dalam satu menit.
        RateLimiter::for('masuk', fn (Request $r) => [Limit::perMinute(5)->by(mb_strtolower((string) $r->input('email')).'|'.$r->ip()), Limit::perMinute(20)->by($r->ip())]);
        View::composer('layouts.app', fn ($view) => $view->with('alertCount', count(app(Alerts::class)->list(auth()->user()))));
    }
}

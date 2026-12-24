<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\FormController;
use App\Http\Controllers\OwnerController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RosterController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/masuk', [AuthController::class, 'form'])->name('login');
    Route::post('/masuk', [AuthController::class, 'login'])->middleware('throttle:masuk');
    Route::post('/masuk/demo/{role}', [AuthController::class, 'demo']);
});

Route::middleware('auth')->group(function () {
    Route::post('/keluar', [AuthController::class, 'logout']);

    Route::middleware('role:kasir')->group(function () {
        Route::get('/kasir', [PosController::class, 'show'])->name('kasir');
        Route::post('/kasir', [PosController::class, 'store']);
        Route::get('/kasir/token', [PosController::class, 'token']);
        Route::get('/struk/{entry}', [PosController::class, 'receipt']);
        Route::get('/stok/{tab?}', [PageController::class, 'stock'])->whereIn('tab', ['bahan', 'menu']);
        Route::get('/jadwal', [RosterController::class, 'show']);
        Route::get('/pemberitahuan', [PageController::class, 'alerts']);
        Route::get('/cari', [PageController::class, 'search']);
        // Hak tiap isian diperiksa di FormController.
        Route::get('/isian/{form}', [FormController::class, 'show']);
        Route::post('/isian/{form}', [FormController::class, 'store']);
    });

    Route::middleware('role:admin')->group(function () {
        Route::get('/', [PageController::class, 'home']);
        Route::get('/beli', [PageController::class, 'purchases']);
        Route::get('/operasional/{tab?}', [PageController::class, 'operations'])->whereIn('tab', ['gaji', 'kas']);
        Route::get('/jadwal/rekap', [RosterController::class, 'recap']);
        Route::get('/barang/{item}', [PageController::class, 'item']);
        Route::get('/transaksi/{entry}', [PageController::class, 'entry']);
        Route::get('/laporan/{tab?}', [ReportController::class, 'show'])->whereIn('tab', ['neraca', 'jurnal', 'buku-besar', 'neraca-saldo', 'arus-kas']);
        Route::get('/proyeksi', [ReportController::class, 'projection']);
        Route::get('/proyeksi/hitung', [ReportController::class, 'calculate']);
        Route::get('/proyeksi/terburuk', [ReportController::class, 'worst']);
        Route::get('/pengaturan', [OwnerController::class, 'show']);
    });

    Route::middleware('role:pemilik')->group(function () {
        Route::post('/pengaturan/periksa', [OwnerController::class, 'verify']);
        Route::post('/pengaturan/cadangkan', [OwnerController::class, 'backup']);
        Route::get('/pengaturan/cadangan/{name}', [OwnerController::class, 'download']);
    });
});

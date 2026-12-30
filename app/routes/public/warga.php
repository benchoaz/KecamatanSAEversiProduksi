<?php

use App\Http\Controllers\WargaPortalController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Portal Warga Routes
|--------------------------------------------------------------------------
|
| Route untuk Pusat Kendali Warga (Super Dashboard)
|
*/

Route::prefix('portal-warga')->name('portal_warga.')->group(function () {
    Route::get('/masuk', [WargaPortalController::class, 'login'])->name('login');
    Route::post('/masuk/request', [WargaPortalController::class, 'requestAccess'])
        ->middleware('throttle:5,10')
        ->name('request');
    Route::match(['get', 'post'], '/verify/{phone}', [WargaPortalController::class, 'verify'])
        ->middleware('throttle:10,1')
        ->name('verify');
    Route::get('/dashboard', [WargaPortalController::class, 'dashboard'])->name('dashboard');
    Route::post('/keluar', [WargaPortalController::class, 'logout'])->name('logout');
    Route::get('/keluar', fn () => redirect()->route('portal_warga.dashboard'))->name('logout.get');

    // Operational & Holiday Management
    Route::post('/status-update', [WargaPortalController::class, 'updateOperationalStatus'])->name('status_update');
    Route::post('/update-name', [WargaPortalController::class, 'updateName'])->name('update_name');
    Route::post('/promo-toggle', [WargaPortalController::class, 'toggleSocialPromo'])->name('promo_toggle');

    // Bridge for Jasa (Using Session)
    Route::get('/jasa/{id}/bridge', [WargaPortalController::class, 'bridgeJasa'])->name('bridge.jasa');
});

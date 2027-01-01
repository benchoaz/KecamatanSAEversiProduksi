<?php

use App\Http\Controllers\EconomyController;
use App\Http\Controllers\UmkmRakyatController;
use App\Http\Controllers\UmkmSellerController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Economy Routes (UMKM, Jasa, Loker)
|--------------------------------------------------------------------------
|
| Route untuk halaman ekonomi - UMKM Rakyat, Lowongan Kerja, dan Jasa
|
*/

// Economy Hub (Main)
Route::get('/ekonomi', [EconomyController::class, 'index'])
    ->name('economy.index');

// Pendaftaran - HARUS di sebelum route /ekonomi/{id}
Route::get('/ekonomi/daftar', [EconomyController::class, 'create'])
    ->name('economy.create');
Route::post('/ekonomi/daftar', [EconomyController::class, 'store'])
    ->middleware(['public.lockdown', 'throttle:5,1'])
    ->name('economy.store');

// Kelola Jasa Mandiri (Akses menggunakan Super Dasbor Warga)
Route::get('/ekonomi/login', function () {
    return redirect()->route('portal_warga.login');
})->name('economy.login');
Route::post('/ekonomi/login', [EconomyController::class, 'authenticate'])
    ->name('economy.authenticate');
Route::get('/ekonomi/manage/{id}', [EconomyController::class, 'manage'])
    ->name('economy.manage');
Route::post('/ekonomi/manage/{id}', [EconomyController::class, 'update'])
    ->name('economy.update');

// Detail Produk UMKM (harus sebelum /{id} agar tidak bentrok)
Route::get('/ekonomi/produk/{id}', [EconomyController::class, 'showProduk'])
    ->name('economy.produk.show');

// Detail Jasa/WorkDirectory
Route::get('/ekonomi/{id}', [EconomyController::class, 'show'])
    ->name('economy.show');

// Redirects for backward compatibility
Route::get('/umkm', function () {
    return redirect()->route('economy.index', ['tab' => 'produk']);
})->name('public.umkm.index');

Route::get('/kerja', function () {
    return redirect()->route('economy.index', ['tab' => 'jasa']);
});

// ==========================================
// UMKM Rakyat (Seller Center)
// ==========================================

Route::prefix('umkm-rakyat')->name('umkm_rakyat.')->group(function () {
    // Publik Katalog
    Route::get('/', [UmkmRakyatController::class, 'index'])->name('index');
    Route::get('/terdekat', [UmkmRakyatController::class, 'nearby'])->name('nearby');
    Route::get('/produk', [UmkmRakyatController::class, 'allProducts'])->name('all_products');

    // Pendaftaran & Verifikasi Mandiri
    Route::get('/daftar', [UmkmRakyatController::class, 'create'])->name('create');
    Route::post('/daftar', [UmkmRakyatController::class, 'store'])->middleware(['public.lockdown', 'throttle:5,1'])->name('store');
    Route::get('/{id}/verifikasi', [UmkmRakyatController::class, 'verifyStep'])->name('verify_step');
    Route::post('/{id}/verifikasi', [UmkmRakyatController::class, 'processVerify'])->middleware('throttle:5,10')->name('process_verify');

    // Login Owner (Redirect ke Super Dasbor Warga)
    Route::get('/login', function () {
        return redirect()->route('portal_warga.login');
    })->name('login');
    // POST request untuk backward compatibility jika ada yg hardcode (opsional, better die/redirect)
    Route::post('/login/request', function () {
        return redirect()->route('portal_warga.login');
    })->name('send_access');

    // Dasbor Pemilik UMKM (Menggunakan Token + Sesi Portal Warga + Rate Limit)
    Route::middleware(['throttle:30,1', 'umkm.seller.access'])->prefix('{token}/manage')->name('manage')->group(function () {
        Route::get('/', [UmkmRakyatController::class, 'manage']);

        // Produk
        Route::get('/products', [UmkmRakyatController::class, 'manageProducts'])->name('.products');
        Route::post('/products', [UmkmRakyatController::class, 'storeProduct'])->name('.product.store');
        Route::put('/products/{productId}', [UmkmRakyatController::class, 'updateProduct'])->name('.product.update');
        Route::patch('/products/{productId}/toggle', [UmkmRakyatController::class, 'toggleProductAvailability'])->name('.product.toggle');
        Route::delete('/products/{productId}', [UmkmRakyatController::class, 'deleteProduct'])->name('.product.delete');

        // Toko/Settings
        Route::get('/settings', [UmkmRakyatController::class, 'manageSettings'])->name('.settings');
        Route::post('/settings', [UmkmRakyatController::class, 'updateSettings'])->name('.settings.update');

        // Professional Seller Centre (NEW & PERFECTED)
        Route::prefix('seller')->name('.seller')->group(function () {
            Route::get('/', [UmkmSellerController::class, 'dashboard'])->name('.dashboard');
            Route::get('/orders', [UmkmSellerController::class, 'orders'])->name('.orders');
            Route::post('/orders/{orderId}/status', [UmkmSellerController::class, 'updateOrderStatus'])->name('.orders.status');
            Route::get('/inventory', [UmkmSellerController::class, 'inventory'])->name('.inventory');
            Route::post('/inventory/{productId}/stock', [UmkmSellerController::class, 'updateStock'])->name('.inventory.stock');
        });
    });

    // Profil Toko & Etalase Publik (Tergantung slug)
    Route::get('/toko/{slug}', [UmkmRakyatController::class, 'show'])->name('show');
});

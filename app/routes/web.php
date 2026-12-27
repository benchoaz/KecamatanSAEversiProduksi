<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\LandingController;
// use App\Http\Controllers\Public\LayananController;
use App\Http\Controllers\PublicServiceController;
use App\Http\Controllers\SitemapController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

// Root Landing Page
Route::get('/', [LandingController::class, 'index'])->name('landing');

// Public Visitor (Buku Tamu)
Route::post('/public/visitor', [\App\Http\Controllers\Kecamatan\PelayananController::class, 'visitorStore'])
    ->middleware('throttle:10,1')
    ->name('public.visitor.store');
// Laporan Demografi & Statistik (Separate Pages)
Route::prefix('statistik')->group(function () {
    Route::get('/', [LandingController::class, 'statistik'])->name('landing.statistik.index');
    Route::get('/pendidikan', [LandingController::class, 'statPendidikan'])->name('landing.statistik.pendidikan');
    Route::get('/pekerjaan', [LandingController::class, 'statPekerjaan'])->name('landing.statistik.pekerjaan');
    Route::get('/agama', [LandingController::class, 'statAgama'])->name('landing.statistik.agama');
    Route::get('/kesehatan', [LandingController::class, 'statKesehatan'])->name('landing.statistik.kesehatan');
    Route::get('/kesejahteraan', [LandingController::class, 'statKesejahteraan'])->name('landing.statistik.kesejahteraan');
});
Route::post('/logout', [\App\Http\Controllers\AuthController::class, 'logout'])
    ->name('logout');

// Fallback GET logout to prevent 405 errors and redirect to landing page
Route::get('/logout', [\App\Http\Controllers\AuthController::class, 'logout']);
Route::get('/berita', [\App\Http\Controllers\PublicBeritaController::class, 'index'])->name('public.berita.index');
Route::get('/berita/{slug}', [\App\Http\Controllers\PublicBeritaController::class, 'show'])->name('public.berita.show');

// ============================================================
// KABUPATEN GATEWAY (HUB) ROUTES
// ============================================================
Route::prefix('hub')->name('hub.')->group(function () {
    Route::get('/login', [App\Http\Controllers\Hub\DashboardController::class, 'loginForm'])->name('login');
    Route::post('/login', [App\Http\Controllers\Hub\Auth\LoginController::class, 'login'])
        ->middleware('throttle:5,1')
        ->name('login.post');
    Route::post('/logout', [App\Http\Controllers\Hub\Auth\LoginController::class, 'logout'])->name('logout');
    // Fallback GET logout — cegah 405 jika user akses via URL langsung
    Route::get('/logout', [App\Http\Controllers\Hub\Auth\LoginController::class, 'logout'])->name('logout.get');

    Route::middleware(['auth', 'hub.admin'])->group(function () {
        // Dashboard Utama
        Route::get('/', [App\Http\Controllers\Hub\DashboardController::class, 'index'])->name('dashboard');
        Route::get('/districts', [App\Http\Controllers\Hub\DistrictController::class, 'index'])->name('districts.index');
        Route::post('/districts', [App\Http\Controllers\Hub\DistrictController::class, 'store'])->name('districts.store');
        Route::patch('/districts/{district}/toggle', [App\Http\Controllers\Hub\DistrictController::class, 'toggleStatus'])->name('districts.toggle');

        // WhatsApp & AI Hub
        Route::get('/whatsapp', [App\Http\Controllers\Hub\WhatsAppController::class, 'index'])->name('whatsapp.index');
        Route::post('/whatsapp/config', [App\Http\Controllers\Hub\WhatsAppController::class, 'storeConfig'])->name('whatsapp.config.store');
        Route::patch('/whatsapp/district/{district}', [App\Http\Controllers\Hub\WhatsAppController::class, 'updateDistrictConfig'])->name('whatsapp.district.update');

        // External API Settings
        Route::get('/api-settings', [App\Http\Controllers\Hub\ExternalApiController::class, 'index'])->name('api.index');
        Route::post('/api-settings', [App\Http\Controllers\Hub\ExternalApiController::class, 'store'])->name('api.store');
        Route::patch('/api-settings/{id}/toggle', [App\Http\Controllers\Hub\ExternalApiController::class, 'toggleStatus'])->name('api.toggle');

        // Workflow (n8n)
        Route::get('/workflow', [App\Http\Controllers\Hub\WorkflowController::class, 'index'])->name('workflow.index');
    });
});

// Public Service & Economy Routes
require __DIR__.'/public/layanan.php';
require __DIR__.'/public/economy.php';
require __DIR__.'/public/warga.php';

// Route Aliases for Landing Page compatibility
Route::get('/tracking', [PublicServiceController::class, 'trackingPage'])->name('public.tracking');
Route::get('/lacak-berkas', function () {
    return redirect()->route('public.tracking');
});
Route::post('/service/submit', [PublicServiceController::class, 'submit'])
    ->middleware('throttle:5,1')
    ->name('public.service.submit');
Route::post('/service/feedback/{uuid}', [PublicServiceController::class, 'submitFeedback'])
    ->middleware('throttle:10,1')
    ->name('public.service.feedback');
Route::get('/service/result/{service}', [PublicServiceController::class, 'downloadResult'])
    ->middleware('signed')
    ->whereNumber('service')
    ->name('public.service.download-result');

// Public Legal Pages (Required for TikTok & Meta Developer App Review)
Route::view('/kebijakan-privasi', 'public.legal_privacy')->name('legal.privacy');
Route::view('/privacy', 'public.legal_privacy');
Route::view('/ketentuan-layanan', 'public.legal_terms')->name('legal.terms');
Route::view('/terms', 'public.legal_terms');

// Receipt Routes
Route::get('/receipt/{uuid}/download', [\App\Http\Controllers\ReceiptController::class, 'generateReceipt'])->name('receipt.download');
Route::get('/receipt/{uuid}/preview', [\App\Http\Controllers\ReceiptController::class, 'previewReceipt'])->name('receipt.preview');

// Smart Redirect Tracking & OpenGraph Landing for UMKM Social Media Blasting
Route::middleware('throttle:60,1')->prefix('go/umkm')->name('umkm.smart_link')->group(function () {
    Route::get('/{slug}', [\App\Http\Controllers\UmkmSmartLinkController::class, 'show']);
    Route::get('/{slug}/wa', [\App\Http\Controllers\UmkmSmartLinkController::class, 'redirectWhatsapp'])->name('.wa');
});

// Temporary Signed Attachment Routes for Operator Layanan Desa (expires 30m)
Route::middleware(['signed', 'throttle:30,1'])->group(function () {
    Route::get('/konfirmasi-old/berkas/{token}', [\App\Http\Controllers\Desa\OperatorLayananController::class, 'viewSignedAttachments'])->name('old.berkas.view');
    Route::get('/konfirmasi-old/berkas/{token}/file/{attachmentId}', [\App\Http\Controllers\Desa\OperatorLayananController::class, 'streamSignedAttachment'])->name('old.berkas.file');
});

// Interactive API Documentation (OpenAPI 3.1 + Scalar)
Route::get('/docs/api', [\App\Http\Controllers\ApiDocsController::class, 'index'])->name('docs.api');
Route::get('/docs/api.json', [\App\Http\Controllers\ApiDocsController::class, 'spec'])->name('docs.api.spec');

// No-Code Embed Widgets for Website Desa & External Portals
Route::prefix('embed')->middleware('throttle:120,1')->name('embed.')->group(function () {
    Route::get('/berita', [\App\Http\Controllers\EmbedWidgetController::class, 'berita'])->name('berita');
    Route::get('/layanan', [\App\Http\Controllers\EmbedWidgetController::class, 'layanan'])->name('layanan');
    Route::get('/umkm', [\App\Http\Controllers\EmbedWidgetController::class, 'umkm'])->name('umkm');
});

// Auth Routes
Route::get('/login', [AuthController::class, 'login'])->name('login')->middleware('guest');
Route::post('/login', [AuthController::class, 'authenticate'])->name('authenticate');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// Dashboard & Authenticated Routes
Route::middleware(['auth'])->group(function () {
    Route::get('/dashboard', function () {
        $user = auth()->user();

        // FAIL-SAFE: Always allow 'admin' to access Kecamatan Dashboard
        if ($user->username === 'admin' ||
            $user->hasRole('Super Admin') ||
            $user->hasRole('Operator Kecamatan') ||
            $user->isModuleAdmin()) {
            return redirect()->route('kecamatan.dashboard');
        }

        // Desa Level Roles
        if ($user->hasRole('operator_layanan_desa')) {
            return redirect()->route('desa.layanan.index');
        }
        if ($user->hasRole('Operator Desa') || $user->desa_id) {
            return redirect()->route('desa.dashboard');
        }

        // Fallback for other logged-in users (e.g., Warga)
        return redirect('/')->with('error', 'Anda tidak memiliki akses ke dashboard khusus.');
    })->name('dashboard');

    // Profile Management
    Route::get('/profile', [\App\Http\Controllers\ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [\App\Http\Controllers\ProfileController::class, 'update'])->name('profile.update');
    Route::get('/profile/password', [\App\Http\Controllers\ProfileController::class, 'editPassword'])->name('profile.password.edit');
    Route::put('/profile/password', [\App\Http\Controllers\ProfileController::class, 'updatePassword'])->name('profile.password.update');
});

// Sitemap
Route::get('/sitemap.xml', [SitemapController::class, 'index']);

// Internal API: Service Decision Tree (AJAX — auth protected)
Route::middleware(['auth'])->prefix('api/layanan')->name('api.layanan.')->group(function () {
    Route::get('/nodes/{nodeId}/requirements', [\App\Http\Controllers\Kecamatan\ServiceNodeController::class, 'getRequirements'])->name('requirements');
    Route::get('/nodes/{nodeId}/children', [\App\Http\Controllers\Kecamatan\ServiceNodeController::class, 'getChildren'])->name('children');
    Route::delete('/requirements/{id}', [\App\Http\Controllers\Kecamatan\ServiceNodeController::class, 'destroyRequirement'])
        ->middleware('permission:view_seksi_pelayanan')
        ->name('requirements.destroy');
});

// Public API: Decision Tree untuk warga (tanpa auth)
Route::prefix('api/public/layanan')->name('api.public.layanan.')->group(function () {
    Route::get('/nodes/{nodeId}/children', [\App\Http\Controllers\Kecamatan\ServiceNodeController::class, 'getChildren'])->name('nodes');
    Route::get('/nodes/{nodeId}/requirements', [\App\Http\Controllers\Kecamatan\ServiceNodeController::class, 'getRequirements'])->name('requirements');
});

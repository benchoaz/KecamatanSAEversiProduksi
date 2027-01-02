<?php

use App\Http\Controllers\ApiDocsController;
use App\Http\Controllers\AuthController;
// use App\Http\Controllers\Public\LayananController;
use App\Http\Controllers\Desa\OperatorLayananController;
use App\Http\Controllers\EmbedWidgetController;
use App\Http\Controllers\ForcePasswordChangeController;
use App\Http\Controllers\Hub\Auth\LoginController;
use App\Http\Controllers\Hub\DashboardController;
use App\Http\Controllers\Hub\DistrictController;
use App\Http\Controllers\Hub\ExternalApiController;
use App\Http\Controllers\Hub\WhatsAppController;
use App\Http\Controllers\Kecamatan\PelayananController;
use App\Http\Controllers\Kecamatan\ServiceNodeController;
use App\Http\Controllers\Kecamatan\WebChatOperatorController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Public\InfoAgendaPublicController;
use App\Http\Controllers\PublicBeritaController;
use App\Http\Controllers\PublicServiceController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\SignedPreviewController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\UmkmSmartLinkController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

// Root Landing Page
Route::get('/', [LandingController::class, 'index'])->name('landing');
Route::get('/info-agenda', [InfoAgendaPublicController::class, 'index'])->name('public.info-agenda');

// Authenticated WebChat Operator Mode (web session + auth + CSRF + permission)
Route::post('/kecamatan/web-chat/operator-ask', [WebChatOperatorController::class, 'ask'])
    ->middleware(['auth', 'throttle:30,1'])
    ->name('kecamatan.web-chat.operator-ask');

// Public Visitor (Buku Tamu)
Route::post('/public/visitor', [PelayananController::class, 'visitorStore'])
    ->middleware(['public.lockdown', 'throttle:10,1'])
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
// Prevent Logout CSRF on GET requests (safe redirect without terminating session)
Route::get('/logout', fn () => redirect('/'));
Route::get('/berita', [PublicBeritaController::class, 'index'])->name('public.berita.index');
Route::get('/berita/{slug}', [PublicBeritaController::class, 'show'])->name('public.berita.show');

// ============================================================
// KABUPATEN GATEWAY (HUB) ROUTES
// ============================================================
Route::middleware(['hub.ready'])->prefix('hub')->name('hub.')->group(function () {
    Route::get('/login', [DashboardController::class, 'loginForm'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])
        ->middleware('throttle:5,1')
        ->name('login.post');
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
    // Prevent Logout CSRF on GET requests
    Route::get('/logout', fn () => redirect()->route('hub.login'))->name('logout.get');

    Route::middleware(['auth', 'hub.admin'])->group(function () {
        // Dashboard Utama
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/districts', [DistrictController::class, 'index'])->name('districts.index');
        Route::post('/districts', [DistrictController::class, 'store'])->name('districts.store');
        Route::patch('/districts/{district}/toggle', [DistrictController::class, 'toggleStatus'])->name('districts.toggle');

        // WhatsApp & AI Hub
        Route::get('/whatsapp', [WhatsAppController::class, 'index'])->name('whatsapp.index');
        Route::post('/whatsapp/config', [WhatsAppController::class, 'storeConfig'])->name('whatsapp.config.store');
        Route::patch('/whatsapp/district/{district}', [WhatsAppController::class, 'updateDistrictConfig'])->name('whatsapp.district.update');

        // External API Settings
        Route::get('/api-settings', [ExternalApiController::class, 'index'])->name('api.index');
        Route::post('/api-settings', [ExternalApiController::class, 'store'])->name('api.store');
        Route::patch('/api-settings/{id}/toggle', [ExternalApiController::class, 'toggleStatus'])->name('api.toggle');
    });
});

// Public Service & Economy Routes
require __DIR__.'/public/layanan.php';
require __DIR__.'/public/economy.php';
require __DIR__.'/public/warga.php';
require __DIR__.'/public/fasilitas.php';

// Route Aliases for Landing Page compatibility
Route::get('/tracking', [PublicServiceController::class, 'trackingPage'])->name('public.tracking');
Route::get('/lacak-berkas', function () {
    return redirect()->route('public.tracking');
});
Route::post('/service/submit', [PublicServiceController::class, 'submit'])
    ->middleware(['public.lockdown', 'throttle:5,1'])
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

// Receipt Routes (rate-limited to protect DomPDF CPU/RAM)
Route::middleware('throttle:15,1')->group(function () {
    Route::get('/receipt/{uuid}/download', [ReceiptController::class, 'generateReceipt'])->name('receipt.download');
    Route::get('/receipt/{uuid}/preview', [ReceiptController::class, 'previewReceipt'])->name('receipt.preview');
});

// Smart Redirect Tracking & OpenGraph Landing for UMKM Social Media Blasting
Route::middleware('throttle:60,1')->prefix('go/umkm')->name('umkm.smart_link')->group(function () {
    Route::get('/{slug}', [UmkmSmartLinkController::class, 'show']);
    Route::get('/{slug}/wa', [UmkmSmartLinkController::class, 'redirectWhatsapp'])->name('.wa');
});

// Temporary Signed Attachment Routes for Operator Layanan Desa (expires 30m)
Route::middleware(['signed', 'throttle:30,1'])->group(function () {
    Route::get('/konfirmasi-old/berkas/{token}', [OperatorLayananController::class, 'viewSignedAttachments'])->name('old.berkas.view');
    Route::get('/konfirmasi-old/berkas/{token}/file/{attachmentId}', [OperatorLayananController::class, 'streamSignedAttachment'])->name('old.berkas.file');
});

// Unified Hardened Signed Preview Routes (/s/*) — no-store, noindex, no-referrer
Route::get('/s/{type}/{id}', [SignedPreviewController::class, 'show'])
    ->middleware(['signed', 'throttle:30,1'])
    ->where('id', '[A-Za-z0-9\-]+')
    ->name('signed.preview');

// Interactive API Documentation (OpenAPI 3.1 + Scalar)
Route::get('/docs/api', [ApiDocsController::class, 'index'])->name('docs.api');
Route::get('/docs/api.json', [ApiDocsController::class, 'spec'])->name('docs.api.spec');

// No-Code Embed Widgets for Website Desa & External Portals
Route::prefix('embed')->middleware('throttle:120,1')->name('embed.')->group(function () {
    Route::get('/berita', [EmbedWidgetController::class, 'berita'])->name('berita');
    Route::get('/layanan', [EmbedWidgetController::class, 'layanan'])->name('layanan');
    Route::get('/umkm', [EmbedWidgetController::class, 'umkm'])->name('umkm');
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
            $user->isKabupatenSuperAdmin() ||
            $user->hasRole('Operator Kecamatan') ||
            $user->isVerifikator() ||
            $user->isAuditor() ||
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
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::get('/profile/password', [ProfileController::class, 'editPassword'])->name('profile.password.edit');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password.update');

    // Mandatory first-login / post-reset password change
    Route::get('/password/wajib-ganti', [ForcePasswordChangeController::class, 'show'])->name('password.force-change.show');
    Route::put('/password/wajib-ganti', [ForcePasswordChangeController::class, 'update'])
        ->middleware('throttle:10,1')
        ->name('password.force-change.update');
});

// Sitemap
Route::get('/sitemap.xml', [SitemapController::class, 'index']);

// Internal API: Service Decision Tree (AJAX — auth protected)
Route::middleware(['auth'])->prefix('api/layanan')->name('api.layanan.')->group(function () {
    Route::get('/nodes/{nodeId}/requirements', [ServiceNodeController::class, 'getRequirements'])->name('requirements');
    Route::get('/nodes/{nodeId}/children', [ServiceNodeController::class, 'getChildren'])->name('children');
    Route::delete('/requirements/{id}', [ServiceNodeController::class, 'destroyRequirement'])
        ->middleware('permission:view_layanan|view_seksi_pelayanan')
        ->name('requirements.destroy');
});

// Public API: Decision Tree untuk warga (tanpa auth)
Route::prefix('api/public/layanan')->name('api.public.layanan.')->group(function () {
    Route::get('/nodes/{nodeId}/children', [ServiceNodeController::class, 'getChildren'])->name('nodes');
    Route::get('/nodes/{nodeId}/requirements', [ServiceNodeController::class, 'getRequirements'])->name('requirements');
});

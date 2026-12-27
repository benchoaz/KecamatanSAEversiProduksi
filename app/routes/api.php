<?php

use App\Http\Controllers\Desa\SubmissionController;
/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'throttle:60,1'])->group(function () {
    Route::apiResource('submissions', SubmissionController::class);
    Route::post('submissions/{id}/status', [SubmissionController::class, 'changeStatus']);

    // SPJ Template & Draft Routes
    Route::get('/spj-template/{id}/download', [\App\Http\Controllers\SpjTemplateController::class, 'downloadDraft'])->name('spj.download');
    Route::delete('/spj-template/{id}', [\App\Http\Controllers\SpjTemplateController::class, 'destroy'])->name('spj.destroy');

    // Real-time Assistant Routes (SAE Helper)
    Route::post('/assistant/predict-docs', [\App\Http\Controllers\Desa\PembangunanController::class, 'predictDocs']);
    Route::post('/assistant/estimate-tax', [\App\Http\Controllers\Desa\PembangunanController::class, 'estimateTax']);
});

// WhatsApp Integration API
Route::post('/inbox/whatsapp', [\App\Http\Controllers\PublicServiceController::class, 'storeFromWhatsapp'])
    ->middleware('api.token')
    ->name('api.inbox.whatsapp');

// WhatsApp FAQ Search API (for bot integration)
Route::get('/faq/search', [\App\Http\Controllers\PublicServiceController::class, 'faqSearch'])
    ->middleware('throttle:30,1')
    ->name('api.faq.search');

// Website / App AI Chat API (terpisah dari laporan WhatsApp -> web_chat_logs)
Route::post('/web-chat/ask', [\App\Http\Controllers\Api\WebChatController::class, 'ask'])
    ->middleware(['throttle:15,1'])
    ->name('api.web-chat.ask');

// WhatsApp Status Check API (for bot integration)
Route::get('/status/check', [\App\Http\Controllers\PublicServiceController::class, 'checkStatus'])
    ->middleware('throttle:10,1')
    ->name('api.status.check');

// WhatsApp Reply API (for dashboard to send replies)
Route::post('/reply/send', [\App\Http\Controllers\WhatsAppReplyController::class, 'send'])
    ->middleware('api.token')
    ->name('api.reply.send');

// WhatsApp Bulk Reply API (for announcements)
Route::post('/reply/bulk', [\App\Http\Controllers\WhatsAppReplyController::class, 'sendBulk'])
    ->middleware('api.token')
    ->name('api.reply.bulk');

// WhatsApp Test Connection API
Route::post('/reply/test', [\App\Http\Controllers\WhatsAppReplyController::class, 'testConnection'])
    ->middleware('api.token')
    ->name('api.reply.test');

// WhatsApp Service Status API
Route::get('/reply/status', [\App\Http\Controllers\WhatsAppReplyController::class, 'getStatus'])
    ->middleware('api.token')
    ->name('api.reply.status');

// Open Data Public API v1 (SPBE / Satu Data Indonesia - Read-Only, Cached, Zero PII)
Route::prefix('v1/open')->middleware(['throttle:60,1'])->group(function () {
    Route::get('/berita', [\App\Http\Controllers\Api\OpenDataController::class, 'beritaIndex'])->name('api.open.berita.index');
    Route::get('/berita/{slug}', [\App\Http\Controllers\Api\OpenDataController::class, 'beritaShow'])->name('api.open.berita.show');
    Route::get('/rss/berita', [\App\Http\Controllers\Api\OpenDataController::class, 'beritaRss'])->name('api.open.berita.rss');
    Route::get('/layanan', [\App\Http\Controllers\Api\OpenDataController::class, 'layananIndex'])->name('api.open.layanan');
    Route::get('/umkm', [\App\Http\Controllers\Api\OpenDataController::class, 'umkmIndex'])->name('api.open.umkm');
    Route::get('/loker', [\App\Http\Controllers\Api\OpenDataController::class, 'lokerIndex'])->name('api.open.loker');
    Route::get('/desa', [\App\Http\Controllers\Api\OpenDataController::class, 'desaIndex'])->name('api.open.desa');
    Route::get('/faq', [\App\Http\Controllers\Api\OpenDataController::class, 'faqIndex'])->name('api.open.faq');
});

// Partner API v1 (Authenticated via Prefixed Scoped API Key)
Route::prefix('v1/partner')->group(function () {
    Route::get('/statistik/pelayanan', [\App\Http\Controllers\Api\PartnerStatsController::class, 'pelayanan'])
        ->middleware('api.token:stats-read')
        ->name('api.partner.stats.pelayanan');
    Route::get('/statistik/pengaduan', [\App\Http\Controllers\Api\PartnerStatsController::class, 'pengaduan'])
        ->middleware('api.token:stats-read')
        ->name('api.partner.stats.pengaduan');
    Route::get('/statistik/umkm', [\App\Http\Controllers\Api\PartnerStatsController::class, 'umkm'])
        ->middleware('api.token:stats-read')
        ->name('api.partner.stats.umkm');
});

// External API for WhatsApp Bot & Partner Integrations (UMKM, Jasa, FAQ)
// Rate limited: 60 requests per minute (plus per-token rate limit in ApiTokenMiddleware)
Route::prefix('v1/external')->middleware(['throttle:60,1'])->group(function () {
    Route::get('/umkm/search', [\App\Http\Controllers\ExternalApiController::class, 'searchUmkm'])
        ->middleware('api.token:umkm-read');
    Route::get('/jasa/search', [\App\Http\Controllers\ExternalApiController::class, 'searchJasa'])
        ->middleware('api.token:umkm-read');

    Route::get('/faq/search', [\App\Http\Controllers\ExternalApiController::class, 'searchFaq'])
        ->middleware('api.token:faq-read');
    Route::get('/config', [\App\Http\Controllers\ExternalApiController::class, 'getConfig'])
        ->middleware('api.token');

    // Owner endpoints (require PIN verification)
    Route::post('/owner/verify-pin', [\App\Http\Controllers\ExternalApiController::class, 'verifyOwnerPin'])
        ->middleware('api.token:owner-verify');
    Route::get('/owner/listings', [\App\Http\Controllers\ExternalApiController::class, 'getOwnerListings'])
        ->middleware('api.token:owner-verify');
    Route::post('/owner/toggle-listing', [\App\Http\Controllers\ExternalApiController::class, 'toggleListing'])
        ->middleware('api.token:owner-toggle');
});

// WhatsApp Bot API (Dashboard as Brain)
// All business logic handled in dashboard, n8n only routes
use App\Http\Controllers\Api\WhatsappController;

Route::prefix('whatsapp')->middleware(['api.token', 'throttle:60,1'])->group(function () {
    // Main entry point for n8n
    Route::post('/handle', [WhatsappController::class, 'handle'])
        ->name('api.whatsapp.handle');

    // Health check endpoint (no auth required)
    Route::get('/health', [WhatsappController::class, 'health'])
        ->withoutMiddleware(['api.token'])
        ->name('api.whatsapp.health');

    // Kabupaten Gateway Hub Routing
    Route::post('/hub/route', [\App\Http\Controllers\Api\HubWhatsappController::class, 'route'])
        ->name('api.whatsapp.hub.route');

    // Direct GOWA webhook (no n8n needed; verified via GOWA_WEBHOOK_SECRET HMAC)
    Route::post('/gowa-webhook', [WhatsappController::class, 'handleGowaWebhook'])
        ->withoutMiddleware(['api.token'])
        ->middleware(['throttle:120,1'])
        ->name('api.whatsapp.gowa-webhook');
});

// Global health check for n8n (compatibility alias)
Route::get('/health', [WhatsappController::class, 'health'])->name('api.health');

// AI Assistant Webhook for n8n
use App\Http\Controllers\Api\AiAssistantController;

Route::post('/webhook/ai-chat', [AiAssistantController::class, 'handleChat'])
    ->middleware(['api.token', 'throttle:60,1'])
    ->name('api.webhook.aichat');

// API Key Tester (requires Sanctum auth + Super Admin role)
Route::post('/settings/ai/test', [\App\Http\Controllers\ApplicationProfileController::class, 'testApiKey'])
    ->middleware(['auth:sanctum', 'role:Super Admin', 'throttle:30,1'])
    ->name('api.settings.ai.test');

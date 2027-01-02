<?php

use App\Http\Controllers\Api\AiAssistantController;
use App\Http\Controllers\Api\HubWhatsappController;
use App\Http\Controllers\Api\OpenDataController;
use App\Http\Controllers\Api\PartnerStatsController;
use App\Http\Controllers\Api\TelegramSecurityWebhookController;
use App\Http\Controllers\Api\WebChatController;
use App\Http\Controllers\Api\WhatsappController;
use App\Http\Controllers\ApplicationProfileController;
use App\Http\Controllers\Desa\PembangunanController;
use App\Http\Controllers\ExternalApiController;
use App\Http\Controllers\PublicServiceController;
use App\Http\Controllers\SpjTemplateController;
use App\Http\Controllers\WhatsAppReplyController;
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
    // SPJ Template & Draft Routes
    Route::get('/spj-template/{id}/download', [SpjTemplateController::class, 'downloadDraft'])->name('spj.download');
    Route::delete('/spj-template/{id}', [SpjTemplateController::class, 'destroy'])->name('spj.destroy');

    // Real-time Assistant Routes (SAE Helper)
    Route::post('/assistant/predict-docs', [PembangunanController::class, 'predictDocs']);
    Route::post('/assistant/estimate-tax', [PembangunanController::class, 'estimateTax']);
});

// WhatsApp Integration API
Route::post('/inbox/whatsapp', [PublicServiceController::class, 'storeFromWhatsapp'])
    ->middleware('api.token')
    ->name('api.inbox.whatsapp');

// WhatsApp FAQ Search API (for bot integration)
Route::get('/faq/search', [PublicServiceController::class, 'faqSearch'])
    ->middleware('throttle:30,1')
    ->name('api.faq.search');

// Website / App AI Chat API (terpisah dari laporan WhatsApp -> web_chat_logs)
Route::post('/web-chat/ask', [WebChatController::class, 'ask'])
    ->middleware(['public.lockdown', 'throttle:15,1'])
    ->name('api.web-chat.ask');

// WhatsApp Status Check API (for bot integration)
Route::get('/status/check', [PublicServiceController::class, 'checkStatus'])
    ->middleware('throttle:10,1')
    ->name('api.status.check');

// WhatsApp Reply API (for dashboard to send replies)
Route::post('/reply/send', [WhatsAppReplyController::class, 'send'])
    ->middleware('api.token')
    ->name('api.reply.send');

// WhatsApp Bulk Reply API (for announcements)
Route::post('/reply/bulk', [WhatsAppReplyController::class, 'sendBulk'])
    ->middleware('api.token')
    ->name('api.reply.bulk');

// WhatsApp Test Connection API
Route::post('/reply/test', [WhatsAppReplyController::class, 'testConnection'])
    ->middleware('api.token')
    ->name('api.reply.test');

// WhatsApp Service Status API
Route::get('/reply/status', [WhatsAppReplyController::class, 'getStatus'])
    ->middleware('api.token')
    ->name('api.reply.status');

// Open Data Public API v1 (SPBE / Satu Data Indonesia - Read-Only, Cached, Zero PII)
Route::prefix('v1/open')->middleware(['throttle:60,1'])->group(function () {
    Route::get('/berita', [OpenDataController::class, 'beritaIndex'])->name('api.open.berita.index');
    Route::get('/berita/{slug}', [OpenDataController::class, 'beritaShow'])->name('api.open.berita.show');
    Route::get('/rss/berita', [OpenDataController::class, 'beritaRss'])->name('api.open.berita.rss');
    Route::get('/layanan', [OpenDataController::class, 'layananIndex'])->name('api.open.layanan');
    Route::get('/umkm', [OpenDataController::class, 'umkmIndex'])->name('api.open.umkm');
    Route::get('/loker', [OpenDataController::class, 'lokerIndex'])->name('api.open.loker');
    Route::get('/desa', [OpenDataController::class, 'desaIndex'])->name('api.open.desa');
    Route::get('/faq', [OpenDataController::class, 'faqIndex'])->name('api.open.faq');
    Route::get('/harga-pangan', [OpenDataController::class, 'hargaPanganIndex'])->name('api.open.harga-pangan');
    Route::get('/agenda', [OpenDataController::class, 'agendaIndex'])->name('api.open.agenda');
    Route::get('/fasilitas', [OpenDataController::class, 'fasilitasIndex'])->name('api.open.fasilitas');
    Route::get('/fasilitas/jadwal', [OpenDataController::class, 'fasilitasJadwalIndex'])->name('api.open.fasilitas.jadwal');
});

// Partner API v1 (Authenticated via Prefixed Scoped API Key)
Route::prefix('v1/partner')->group(function () {
    Route::get('/statistik/pelayanan', [PartnerStatsController::class, 'pelayanan'])
        ->middleware('api.token:stats-read')
        ->name('api.partner.stats.pelayanan');
    Route::get('/statistik/pengaduan', [PartnerStatsController::class, 'pengaduan'])
        ->middleware('api.token:stats-read')
        ->name('api.partner.stats.pengaduan');
    Route::get('/statistik/umkm', [PartnerStatsController::class, 'umkm'])
        ->middleware('api.token:stats-read')
        ->name('api.partner.stats.umkm');
});

// External API for WhatsApp Bot & Partner Integrations (UMKM, Jasa, FAQ)
// Rate limited: 60 requests per minute (plus per-token rate limit in ApiTokenMiddleware)
Route::prefix('v1/external')->middleware(['throttle:60,1'])->group(function () {
    Route::get('/umkm/search', [ExternalApiController::class, 'searchUmkm'])
        ->middleware('api.token:umkm-read');
    Route::get('/jasa/search', [ExternalApiController::class, 'searchJasa'])
        ->middleware('api.token:umkm-read');

    Route::get('/faq/search', [ExternalApiController::class, 'searchFaq'])
        ->middleware('api.token:faq-read');
    Route::get('/config', [ExternalApiController::class, 'getConfig'])
        ->middleware('api.token');

    // Owner endpoints (require PIN verification)
    Route::post('/owner/verify-pin', [ExternalApiController::class, 'verifyOwnerPin'])
        ->middleware('api.token:owner-verify');
    Route::get('/owner/listings', [ExternalApiController::class, 'getOwnerListings'])
        ->middleware('api.token:owner-verify');
    Route::post('/owner/toggle-listing', [ExternalApiController::class, 'toggleListing'])
        ->middleware('api.token:owner-toggle');
});

// WhatsApp Bot API (Dashboard as Brain)
// All business logic handled in dashboard, n8n only routes

Route::prefix('whatsapp')->middleware(['api.token', 'throttle:60,1'])->group(function () {
    // Main entry point for n8n
    Route::post('/handle', [WhatsappController::class, 'handle'])
        ->name('api.whatsapp.handle');

    // Health check endpoint (no auth required)
    Route::get('/health', [WhatsappController::class, 'health'])
        ->withoutMiddleware(['api.token'])
        ->name('api.whatsapp.health');

    // Kabupaten Gateway Hub Routing
    Route::post('/hub/route', [HubWhatsappController::class, 'route'])
        ->name('api.whatsapp.hub.route');

    // Direct GOWA webhook (no n8n needed; verified via GOWA_WEBHOOK_SECRET HMAC)
    // High IP cap because all citizens share the GOWA container IP; per-phone throttling runs in WaRateLimiter
    Route::post('/gowa-webhook', [WhatsappController::class, 'handleGowaWebhook'])
        ->withoutMiddleware(['api.token'])
        ->middleware(['throttle:600,1'])
        ->name('api.whatsapp.gowa-webhook');
});

// Global health check for n8n (compatibility alias)
Route::get('/health', [WhatsappController::class, 'health'])->name('api.health');

// Telegram 2-Way Break-Glass Security Webhook (verified via X-Telegram-Bot-Api-Secret-Token + strict chat_id allowlist)
Route::post('/telegram/security-webhook', [TelegramSecurityWebhookController::class, 'handle'])
    ->middleware(['throttle:60,1'])
    ->name('api.telegram.security-webhook');

// AI Assistant Webhook for n8n

Route::post('/webhook/ai-chat', [AiAssistantController::class, 'handleChat'])
    ->middleware(['api.token', 'throttle:60,1'])
    ->name('api.webhook.aichat');

// API Key Tester (requires Sanctum auth + Super Admin role)
Route::post('/settings/ai/test', [ApplicationProfileController::class, 'testApiKey'])
    ->middleware(['auth:sanctum', 'role:Super Admin', 'throttle:30,1'])
    ->name('api.settings.ai.test');

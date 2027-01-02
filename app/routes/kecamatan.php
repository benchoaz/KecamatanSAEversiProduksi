<?php

use App\Http\Controllers\ApiTokenController;
use App\Http\Controllers\ApplicationProfileController;
use App\Http\Controllers\Kecamatan\AgendaAdminController;
use App\Http\Controllers\Kecamatan\AiManagerObservabilityController;
use App\Http\Controllers\Kecamatan\AnnouncementController;
use App\Http\Controllers\Kecamatan\AuditLogController;
use App\Http\Controllers\Kecamatan\BackupController;
use App\Http\Controllers\Kecamatan\BeritaController;
use App\Http\Controllers\Kecamatan\BeritaEditorialToolsController;
use App\Http\Controllers\Kecamatan\BeritaTakedownController;
use App\Http\Controllers\Kecamatan\BotSettingsController;
use App\Http\Controllers\Kecamatan\ComplaintPartnerController;
use App\Http\Controllers\Kecamatan\DashboardController;
// Removed RoleManagementController
use App\Http\Controllers\Kecamatan\DocumentAuditController;
use App\Http\Controllers\Kecamatan\EkbangController;
use App\Http\Controllers\Kecamatan\FacilityAdminController;
use App\Http\Controllers\Kecamatan\FacilityBookingAdminController;
use App\Http\Controllers\Kecamatan\FileController;
use App\Http\Controllers\Kecamatan\GeospasialWilayahController;
use App\Http\Controllers\Kecamatan\KesraController;
use App\Http\Controllers\Kecamatan\LaporanController;
use App\Http\Controllers\Kecamatan\LayananPublikController;
use App\Http\Controllers\Kecamatan\NewsBannerController;
use App\Http\Controllers\Kecamatan\NewsTargetController;
use App\Http\Controllers\Kecamatan\OperatorLayananDesaController;
use App\Http\Controllers\Kecamatan\PelayananController;
use App\Http\Controllers\Kecamatan\PembangunanController; // Keep for now or move
use App\Http\Controllers\Kecamatan\PemerintahanController;
use App\Http\Controllers\Kecamatan\ReferenceDataController;
use App\Http\Controllers\Kecamatan\SembakoPriceController;
use App\Http\Controllers\Kecamatan\ServiceNodeController;
use App\Http\Controllers\Kecamatan\ShortVideoStudioController;
use App\Http\Controllers\Kecamatan\SocialAudioLibraryController;
use App\Http\Controllers\Kecamatan\TrantibumController;
use App\Http\Controllers\Kecamatan\UmkmBlastingController;
use App\Http\Controllers\Kecamatan\UserManagementController;
use App\Http\Controllers\Kecamatan\VerifikasiController;
use App\Http\Controllers\Master\DesaMasterController;
use App\Http\Controllers\Pemerintahan\AparaturController;
use App\Http\Controllers\WebhookEndpointController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->prefix('kecamatan')->name('kecamatan.')->group(function () {
    Route::get('/', function () {
        return redirect()->route('kecamatan.dashboard');
    });
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Standardized Pelayanan Module (Akses: granular per sub-modul + fallback view_seksi_pelayanan)
    Route::prefix('pelayanan')->name('pelayanan.')->group(function () {
        Route::middleware(['permission:view_inbox|view_inbox_pelayanan|view_inbox_ekonomi|view_seksi_pelayanan'])->group(function () {
            Route::get('/inbox', [PelayananController::class, 'inbox'])->name('inbox');
        });

        Route::middleware(['permission:view_pengaduan|view_seksi_pelayanan'])->group(function () {
            Route::get('/pengaduan', [PelayananController::class, 'pengaduanIndex'])->name('pengaduan');
            Route::get('/pengaduan/rekap', [PelayananController::class, 'pengaduanRekap'])->name('pengaduan.rekap');
            Route::get('/pengaduan/rekap/export-csv', [PelayananController::class, 'pengaduanRekapCsv'])->name('pengaduan.rekap.csv');
            Route::get('/pengaduan/mitra', [ComplaintPartnerController::class, 'index'])->name('pengaduan.partners.index');
            Route::post('/pengaduan/mitra', [ComplaintPartnerController::class, 'store'])->name('pengaduan.partners.store');
            Route::put('/pengaduan/mitra/{id}', [ComplaintPartnerController::class, 'update'])->name('pengaduan.partners.update');
            Route::post('/pengaduan/mitra/{id}/toggle', [ComplaintPartnerController::class, 'toggle'])->name('pengaduan.partners.toggle');
            Route::post('/pengaduan/mitra/{id}/test-wa', [ComplaintPartnerController::class, 'testWhatsapp'])->name('pengaduan.partners.test-wa');
            Route::delete('/pengaduan/mitra/{id}', [ComplaintPartnerController::class, 'destroy'])->name('pengaduan.partners.destroy');
            Route::get('/pengaduan/{id}', [PelayananController::class, 'pengaduanShow'])->name('pengaduan.show');
            Route::get('/pengaduan/{id}/berita-acara', [PelayananController::class, 'pengaduanBeritaAcara'])->name('pengaduan.berita-acara');
            Route::post('/pengaduan/{id}/disposisi', [PelayananController::class, 'pengaduanDisposisi'])->name('pengaduan.disposisi');
            Route::put('/pengaduan/{id}', [PelayananController::class, 'pengaduanUpdateStatus'])->name('pengaduan.update-status');
            Route::put('/pengaduan/{id}/sender', [PelayananController::class, 'pengaduanUpdateSender'])->name('pengaduan.update-sender');
        });

        Route::middleware(['permission:view_statistics|view_seksi_pelayanan'])->group(function () {
            Route::get('/statistics', [PelayananController::class, 'statistics'])->name('statistics');
        });

        Route::middleware(['permission:view_visitor|view_seksi_pelayanan'])->prefix('visitor')->name('visitor.')->group(function () {
            Route::get('/', [PelayananController::class, 'visitorIndex'])->name('index');
            Route::post('/', [PelayananController::class, 'visitorStore'])->name('store');
            Route::put('/{id}', [PelayananController::class, 'visitorUpdate'])->name('update');
            Route::post('/clear', [PelayananController::class, 'visitorClear'])->name('clear');
        });

        Route::middleware(['permission:view_faq|view_seksi_pelayanan'])->prefix('faq')->name('faq.')->group(function () {
            Route::get('/', [PelayananController::class, 'faqIndex'])->name('index');
            Route::post('/', [PelayananController::class, 'faqStore'])->name('store');
            Route::post('/sync', [PelayananController::class, 'faqSync'])->name('sync');
            Route::put('/{id}', [PelayananController::class, 'faqUpdate'])->name('update');
        });

        Route::middleware(['permission:view_layanan|view_seksi_pelayanan'])->group(function () {
            Route::prefix('layanan')->name('layanan.')->group(function () {
                Route::get('/', [PelayananController::class, 'layananIndex'])->name('index');
                Route::get('/create', [PelayananController::class, 'layananCreate'])->name('create');
                Route::post('/', [PelayananController::class, 'layananStore'])->name('store');
                Route::get('/{id}/edit', [PelayananController::class, 'layananEdit'])->name('edit');
                Route::put('/{id}', [PelayananController::class, 'layananUpdate'])->name('update');
                Route::patch('/{id}/toggle-status', [PelayananController::class, 'layananToggleStatus'])->name('toggle-status');
                Route::delete('/{id}', [PelayananController::class, 'layananDestroy'])->name('destroy');

                // Node Manager (Decision Tree Builder)
                Route::get('/{id}/nodes', [ServiceNodeController::class, 'index'])->name('nodes.index');
                Route::post('/nodes', [ServiceNodeController::class, 'store'])->name('nodes.store');
                Route::put('/nodes/{node}', [ServiceNodeController::class, 'update'])->name('nodes.update');
                Route::delete('/nodes/{node}', [ServiceNodeController::class, 'destroy'])->name('nodes.destroy');

                // Requirements (per node)
                Route::post('/requirements', [ServiceNodeController::class, 'storeRequirement'])->name('requirements.store');
            });

            // Operator Layanan Desa (OLD) Management (must sit BEFORE catch-all /{id})
            Route::prefix('operator-desa')->name('operator-desa.')->group(function () {
                Route::get('/', [OperatorLayananDesaController::class, 'index'])->name('index');
                Route::post('/', [OperatorLayananDesaController::class, 'store'])->name('store');
                Route::put('/layanan-rules', [OperatorLayananDesaController::class, 'updateLayananRules'])->name('layanan-rules.update');
                Route::put('/{id}', [OperatorLayananDesaController::class, 'update'])->name('update');
                Route::delete('/{id}', [OperatorLayananDesaController::class, 'destroy'])->name('destroy');
                Route::post('/{id}/send-otp', [OperatorLayananDesaController::class, 'sendOtp'])->middleware('throttle:5,1')->name('send-otp');
                Route::post('/{id}/verify-otp', [OperatorLayananDesaController::class, 'verifyOtp'])->middleware('throttle:10,1')->name('verify-otp');
            });

            // Standalone Verifikasi & Audit Keaslian Dokumen Kependudukan (MUST sit BEFORE catch-all /{id})
            Route::prefix('audit-dokumen')->name('audit-dokumen.')->group(function () {
                Route::get('/', [DocumentAuditController::class, 'index'])->name('index');
                Route::post('/analyze', [DocumentAuditController::class, 'analyze'])->middleware('throttle:10,1')->name('analyze');
                Route::get('/bundle/{bundleKey}', [DocumentAuditController::class, 'bundleSummary'])->where('bundleKey', '[a-zA-Z0-9_\-]+')->name('bundle');
                Route::get('/{id}', [DocumentAuditController::class, 'show'])->whereNumber('id')->name('show');
                Route::get('/{id}/preview', [DocumentAuditController::class, 'preview'])->whereNumber('id')->name('preview');
                Route::post('/{id}/decision', [DocumentAuditController::class, 'saveDecision'])->whereNumber('id')->name('decision');
                Route::post('/{id}/purge', [DocumentAuditController::class, 'purgeNow'])->whereNumber('id')->name('purge');
                Route::delete('/{id}', [DocumentAuditController::class, 'destroy'])->whereNumber('id')->name('destroy');
            });
        });

        Route::middleware(['permission:view_feedback|view_seksi_pelayanan'])->group(function () {
            Route::get('/feedback/results', [PelayananController::class, 'feedbackIndex'])->name('feedback.index');
        });

        Route::middleware(['permission:view_inbox|view_inbox_pelayanan|view_inbox_ekonomi|view_pengaduan|view_seksi_pelayanan'])->group(function () {
            // Fast-track walk-in (tatap muka) submission (MUST sit BEFORE catch-all /{id})
            Route::post('/loket-cepat', [PelayananController::class, 'loketStore'])->name('loket-store');

            // Pelayanan Detail & Status Update: Catch-all ID routes moved to end
            // to avoid hijacking static prefixes like /visitor, /faq, /layanan
            Route::get('/{id}', [PelayananController::class, 'show'])->whereNumber('id')->name('show');
            Route::put('/{id}', [PelayananController::class, 'updateStatus'])->whereNumber('id')->name('update-status');
            Route::delete('/{id}', [PelayananController::class, 'destroy'])->whereNumber('id')->name('destroy');
            Route::post('/bulk-destroy', [PelayananController::class, 'bulkDestroy'])->name('bulk-destroy');
            Route::post('/clear-all', [PelayananController::class, 'clearAll'])->name('clear-all');
            Route::post('/{id}/history-comment', [PelayananController::class, 'addHistoryComment'])->whereNumber('id')->name('history-comment');
            Route::post('/{id}/screen-documents', [PelayananController::class, 'screenDocuments'])
                ->whereNumber('id')
                ->middleware('throttle:10,1')
                ->name('screen-documents');
            Route::post('/{id}/attachments', [PelayananController::class, 'storeAttachment'])->whereNumber('id')->name('attachments.store');
            Route::get('/{id}/result-file', [PelayananController::class, 'serveResultFile'])->whereNumber('id')->name('result.file');
            Route::get('/{id}/legacy-file/{slot}', [PelayananController::class, 'serveLegacyFile'])->whereNumber('id')->whereIn('slot', ['1', '2'])->name('legacy.file');
            Route::get('/attachment/{attachmentId}/file', [PelayananController::class, 'serveAttachment'])->name('attachment.file');
            Route::delete('/attachment/{attachmentId}', [PelayananController::class, 'destroyAttachment'])->name('attachment.destroy');
            Route::post('/attachment/{attachmentId}/validate', [PelayananController::class, 'validateAttachment'])
                ->middleware('throttle:10,1')
                ->name('attachment.validate');
        });
    });

    // Unified Social Media Audio Library & Short-Video Studio (Berita & UMKM)
    Route::middleware(['permission:view_berita|view_umkm|view_seksi_ekbang'])->prefix('social-studio')->name('social-studio.')->group(function () {
        Route::prefix('audio-library')->name('audio.')->group(function () {
            Route::get('/', [SocialAudioLibraryController::class, 'index'])->name('index');
            Route::post('/tracks', [SocialAudioLibraryController::class, 'storeTrack'])->middleware('throttle:20,1')->name('tracks.store');
            Route::put('/tracks/{id}', [SocialAudioLibraryController::class, 'updateTrack'])->whereNumber('id')->name('tracks.update');
            Route::patch('/tracks/{id}/toggle', [SocialAudioLibraryController::class, 'toggleTrack'])->whereNumber('id')->name('tracks.toggle');
            Route::delete('/tracks/{id}', [SocialAudioLibraryController::class, 'destroyTrack'])->whereNumber('id')->name('tracks.destroy');
            Route::post('/voices', [SocialAudioLibraryController::class, 'storeVoice'])->name('voices.store');
            Route::put('/voices/{id}', [SocialAudioLibraryController::class, 'updateVoice'])->whereNumber('id')->name('voices.update');
            Route::delete('/voices/{id}', [SocialAudioLibraryController::class, 'destroyVoice'])->whereNumber('id')->name('voices.destroy');
            Route::post('/voices/{id}/preview', [SocialAudioLibraryController::class, 'previewVoice'])->whereNumber('id')->middleware('throttle:15,1')->name('voices.preview');
        });

        Route::prefix('video')->name('video.')->group(function () {
            Route::get('/{type}/{id}/bootstrap', [ShortVideoStudioController::class, 'bootstrap'])->whereIn('type', ['berita', 'umkm'])->whereNumber('id')->name('bootstrap');
            Route::post('/{type}/{id}/storyboard', [ShortVideoStudioController::class, 'autoStoryboard'])->whereIn('type', ['berita', 'umkm'])->whereNumber('id')->middleware('throttle:15,1')->name('storyboard');
            Route::post('/{type}/{id}/vo-preview', [ShortVideoStudioController::class, 'voPreview'])->whereIn('type', ['berita', 'umkm'])->whereNumber('id')->middleware('throttle:15,1')->name('vo-preview');
            Route::post('/{type}/{id}/bgm-oneoff', [ShortVideoStudioController::class, 'uploadOneOffBgm'])->whereIn('type', ['berita', 'umkm'])->whereNumber('id')->middleware('throttle:15,1')->name('bgm-oneoff');
            Route::post('/{type}/{id}/render', [ShortVideoStudioController::class, 'render'])->whereIn('type', ['berita', 'umkm'])->whereNumber('id')->middleware('throttle:10,1')->name('render');
            Route::get('/renders/{renderId}/status', [ShortVideoStudioController::class, 'status'])->whereNumber('renderId')->name('status');
            Route::post('/renders/{renderId}/send-wa-preview', [ShortVideoStudioController::class, 'sendWaPreview'])->whereNumber('renderId')->middleware('throttle:10,1')->name('send-wa-preview');
        });
    });

    // UMKM & Jasa (Layanan Publik) (Akses: view_umkm atau fallback view_seksi_ekbang)
    Route::middleware(['permission:view_umkm|view_seksi_ekbang'])->prefix('umkm')->name('umkm.')->group(function () {
        // Media Sosial Product Blasting (MUST sit BEFORE catch-all /{id} routes)
        Route::prefix('blasting')->name('blasting.')->group(function () {
            Route::get('/', [UmkmBlastingController::class, 'index'])->name('index');
            Route::post('/generate', [UmkmBlastingController::class, 'generate'])->middleware('throttle:10,1')->name('generate');
            Route::post('/compilation', [UmkmBlastingController::class, 'generateCompilation'])->middleware('throttle:10,1')->name('compilation');
            Route::put('/settings/ai', [UmkmBlastingController::class, 'updateSettings'])->name('settings.update');
            Route::put('/accounts', [UmkmBlastingController::class, 'updateSocialAccounts'])->name('accounts.update');
            Route::post('/accounts/{platform}/test', [UmkmBlastingController::class, 'testSocialAccount'])->middleware('throttle:30,1')->name('accounts.test');
            Route::get('/tiktok/connect', [UmkmBlastingController::class, 'tiktokConnect'])->name('tiktok.connect');
            Route::get('/tiktok/callback', [UmkmBlastingController::class, 'tiktokCallback'])->name('tiktok.callback');
            Route::post('/prompt-generator', [UmkmBlastingController::class, 'generatePrompt'])->middleware('throttle:30,1')->name('prompt.generate');
            Route::post('/prompt-five-angle', [UmkmBlastingController::class, 'generateFiveAnglePrompt'])->middleware('throttle:30,1')->name('prompt.five-angle');
            Route::post('/{id}/media', [UmkmBlastingController::class, 'attachMedia'])->whereNumber('id')->middleware('throttle:10,1')->name('attach-media');
            Route::put('/{id}', [UmkmBlastingController::class, 'update'])->name('update');
            Route::post('/{id}/regenerate', [UmkmBlastingController::class, 'regenerate'])->middleware('throttle:10,1')->name('regenerate');
            Route::post('/{id}/send-wa-pack', [UmkmBlastingController::class, 'sendWaPack'])->middleware('throttle:10,1')->name('send-wa-pack');
            Route::post('/{id}/send-tiktok-inbox', [UmkmBlastingController::class, 'sendTikTokInbox'])->middleware('throttle:10,1')->name('send-tiktok-inbox');
            Route::post('/{id}/publish-meta', [UmkmBlastingController::class, 'publishMetaNow'])->middleware('throttle:10,1')->name('publish-meta');
            Route::post('/{id}/mark-published', [UmkmBlastingController::class, 'markPublished'])->name('mark-published');
            Route::post('/{id}/activate-umkm', [UmkmBlastingController::class, 'activateUmkm'])->whereNumber('id')->name('activate-umkm');
            Route::post('/{id}/withdraw', [UmkmBlastingController::class, 'withdraw'])->whereNumber('id')->middleware('throttle:15,1')->name('withdraw');
            Route::post('/{id}/takedown-target/{targetId}/confirm', [UmkmBlastingController::class, 'confirmManualTakedown'])->whereNumber('id')->whereNumber('targetId')->name('takedown.confirm');
            Route::post('/{id}/slides/{index}/primary', [UmkmBlastingController::class, 'selectPrimarySlide'])->whereNumber('id')->whereNumber('index')->middleware('throttle:20,1')->name('slides.primary');
            Route::delete('/{id}/slides/{index}', [UmkmBlastingController::class, 'removeSlide'])->whereNumber('id')->whereNumber('index')->middleware('throttle:20,1')->name('slides.remove');
            Route::post('/{id}/video-studio/vo-preview', [UmkmBlastingController::class, 'videoStudioVoPreview'])->whereNumber('id')->middleware('throttle:15,1')->name('video-studio.vo-preview');
            Route::post('/{id}/video-studio/render', [UmkmBlastingController::class, 'videoStudioRender'])->whereNumber('id')->middleware('throttle:10,1')->name('video-studio.render');
            Route::get('/{id}/video-studio/status', [UmkmBlastingController::class, 'videoStudioStatus'])->whereNumber('id')->name('video-studio.status');
            Route::post('/{id}/video-studio/reset-raw', [UmkmBlastingController::class, 'videoStudioResetRaw'])->whereNumber('id')->name('video-studio.reset-raw');
            Route::delete('/{id}', [UmkmBlastingController::class, 'destroy'])->name('destroy');
        });

        // Monitor & Sinkronisasi Harga Bahan Pokok (Sembako) Harian (MUST sit BEFORE catch-all /{id})
        Route::prefix('harga-pangan')->name('sembako.')->group(function () {
            Route::get('/', [SembakoPriceController::class, 'index'])->name('index');
            Route::post('/sync', [SembakoPriceController::class, 'syncNow'])->middleware('throttle:10,1')->name('sync');
            Route::put('/settings', [SembakoPriceController::class, 'updateSettings'])->name('settings.update');
            Route::post('/local-override', [SembakoPriceController::class, 'saveLocalOverride'])->name('local.save');
            Route::delete('/local-override', [SembakoPriceController::class, 'clearLocalOverride'])->name('local.clear');
        });

        Route::get('/', [LayananPublikController::class, 'umkmIndex'])->name('index');
        Route::get('/create', [LayananPublikController::class, 'umkmCreate'])->name('create');
        Route::post('/', [LayananPublikController::class, 'umkmStore'])->name('store');
        Route::get('/{id}/handover', [LayananPublikController::class, 'umkmHandover'])->name('handover');
        Route::get('/{id}/edit', [LayananPublikController::class, 'umkmEdit'])->name('edit');
        Route::put('/{id}', [LayananPublikController::class, 'umkmUpdate'])->name('update');
        Route::delete('/{id}', [LayananPublikController::class, 'umkmDestroy'])->name('destroy');
        Route::post('/{id}/reset-akses', [LayananPublikController::class, 'resetAkses'])->name('reset-akses');
        Route::post('/{id}/toggle-verify', [LayananPublikController::class, 'umkmToggleVerify'])->name('toggle-verify');
        Route::post('/{id}/toggle-status', [LayananPublikController::class, 'umkmToggleStatus'])->name('toggle-status');
        Route::post('/{id}/hard-delete', [LayananPublikController::class, 'umkmHardDelete'])->name('hard-delete');
    });

    // Jasa Management (Parallel to UMKM) (Akses: view_umkm atau fallback view_seksi_ekbang)
    Route::middleware(['permission:view_umkm|view_seksi_ekbang'])->prefix('jasa')->name('jasa.')->group(function () {
        Route::get('/create', [LayananPublikController::class, 'jasaCreate'])->name('create');
        Route::post('/', [LayananPublikController::class, 'jasaStore'])->name('store');
        Route::get('/{id}/handover', [LayananPublikController::class, 'jasaHandover'])->name('handover');
        Route::get('/{id}/edit', [LayananPublikController::class, 'jasaEdit'])->name('edit');
        Route::put('/{id}', [LayananPublikController::class, 'jasaUpdate'])->name('update');
        Route::delete('/{id}', [LayananPublikController::class, 'jasaDestroy'])->name('destroy');
        Route::post('/{id}/reset-akses', [LayananPublikController::class, 'jasaResetAkses'])->name('reset-akses');
        Route::post('/{id}/toggle-verify', [LayananPublikController::class, 'jasaToggleVerify'])->name('toggle-verify');
        Route::post('/{id}/toggle-status', [LayananPublikController::class, 'jasaToggleStatus'])->name('toggle-status');
        Route::post('/{id}/hard-delete', [LayananPublikController::class, 'jasaHardDelete'])->name('hard-delete');
    });

    // Verification & Approval (Akses: Operator Kecamatan, Verifikator, Super Admin)
    Route::middleware(['role:Operator Kecamatan,Verifikator,Super Admin'])->prefix('verifikasi')->name('verifikasi.')->group(function () {
        Route::get('/', [VerifikasiController::class, 'index'])->name('index');
        Route::get('/{uuid}', [VerifikasiController::class, 'show'])->name('show');
        Route::post('/{id}/process', [VerifikasiController::class, 'process'])->name('process');
    });

    // Modul Audit Logs (Akses: Auditor & Super Admin)
    Route::middleware(['role:Auditor,Super Admin'])->prefix('audit-logs')->name('audit-logs.')->group(function () {
        Route::get('/', [AuditLogController::class, 'index'])->name('index');
        Route::get('/export', [AuditLogController::class, 'export'])->name('export');
        Route::get('/stats', [AuditLogController::class, 'stats'])->name('stats');
        Route::get('/{auditLog}', [AuditLogController::class, 'show'])->name('show');
    });

    // Modul Laporan (Akses: Operator Kecamatan, Verifikator, Auditor, Super Admin)
    Route::middleware(['role:Operator Kecamatan,Verifikator,Auditor,Super Admin'])->prefix('laporan')->name('laporan.')->group(function () {
        Route::get('/', [LaporanController::class, 'index'])->name('index');
        Route::get('/ekbang', [LaporanController::class, 'ekbang'])->name('ekbang');
        Route::get('/pemerintahan', [LaporanController::class, 'pemerintahan'])->name('pemerintahan');
        Route::get('/kesra', [LaporanController::class, 'kesra'])->name('kesra');
        Route::get('/trantibum', [LaporanController::class, 'trantibum'])->name('trantibum');
        Route::get('/pelayanan', [LaporanController::class, 'pelayanan'])->name('pelayanan');
        Route::get('/export', [LaporanController::class, 'export'])->name('export');
    });

    // Manajemen Pengguna (Akses: Super Admin penuh, Operator Kecamatan hanya akun tingkat Desa)
    Route::middleware(['role:Super Admin,Operator Kecamatan'])->group(function () {
        Route::resource('users', UserManagementController::class)->except(['show']);
        Route::patch('/users/{user}/toggle-status', [UserManagementController::class, 'toggleStatus'])->name('users.toggle-status');
        Route::post('/users/{user}/force-logout', [UserManagementController::class, 'forceLogout'])->name('users.force-logout');
        Route::post('/users/{user}/reset-password', [UserManagementController::class, 'resetPassword'])->name('users.reset-password');
        Route::delete('/users/{user}/permanent', [UserManagementController::class, 'destroyPermanent'])->name('users.destroy-permanent');
        Route::get('/users/{user}/audit-logs', [UserManagementController::class, 'auditLogs'])->name('users.audit-logs');
    });

    // Pengaturan Sensitif (KHUSUS Super Admin)
    Route::middleware(['role:Super Admin'])->group(function () {
        Route::get('/settings/profile', [ApplicationProfileController::class, 'index'])->name('settings.profile');
        Route::put('/settings/profile', [ApplicationProfileController::class, 'update'])->name('settings.profile.update');
        Route::post('/settings/ai/test', [ApplicationProfileController::class, 'testApiKey'])->name('settings.ai.test');

        Route::get('/settings/geospasial', [GeospasialWilayahController::class, 'index'])->name('settings.geospasial');
        Route::post('/settings/geospasial/upload', [GeospasialWilayahController::class, 'upload'])->name('settings.geospasial.upload');
        Route::post('/settings/geospasial/sync-areas', [GeospasialWilayahController::class, 'syncAreas'])->name('settings.geospasial.sync-areas');
        Route::delete('/settings/geospasial/{type}', [GeospasialWilayahController::class, 'destroy'])->name('settings.geospasial.destroy');

        // Pelayanan / Public Service Settings
        Route::get('/settings/pelayanan', [ApplicationProfileController::class, 'pelayananSettings'])->name('settings.pelayanan');
        Route::put('/settings/pelayanan', [ApplicationProfileController::class, 'updatePelayananSettings'])->name('settings.pelayanan.update');
        Route::post('/settings/pelayanan/test-document-ai', [ApplicationProfileController::class, 'testDocumentAiKey'])
            ->middleware('throttle:10,1')
            ->name('settings.pelayanan.test-document-ai');

        // API Token Management & Data Sharing Center (Super Admin only)
        Route::prefix('settings/api-tokens')->name('settings.api-tokens.')->group(function () {
            Route::get('/', [ApiTokenController::class, 'index'])->name('index');
            Route::get('/create', [ApiTokenController::class, 'create'])->name('create');
            Route::post('/', [ApiTokenController::class, 'store'])->name('store');
            Route::get('/{apiToken}', [ApiTokenController::class, 'show'])->name('show');
            Route::post('/{apiToken}/rotate', [ApiTokenController::class, 'rotate'])->name('rotate');
            Route::put('/{apiToken}/revoke', [ApiTokenController::class, 'revoke'])->name('revoke');
            Route::delete('/{apiToken}', [ApiTokenController::class, 'destroy'])->name('destroy');
        });

        // Outbound Webhooks Management (Super Admin only)
        Route::prefix('settings/webhooks')->name('settings.webhooks.')->group(function () {
            Route::post('/', [WebhookEndpointController::class, 'store'])->name('store');
            Route::patch('/{webhook}/toggle', [WebhookEndpointController::class, 'toggle'])->name('toggle');
            Route::post('/{webhook}/test', [WebhookEndpointController::class, 'test'])->name('test');
            Route::delete('/{webhook}', [WebhookEndpointController::class, 'destroy'])->name('destroy');
        });

        // Backup & Recovery
        Route::prefix('settings/backup')->name('settings.backup.')->group(function () {
            Route::get('/', [BackupController::class, 'index'])->name('index');
            Route::post('/', [BackupController::class, 'update'])->name('update');
        });

        // Bot WhatsApp & Integrasi Management (GOWA / WAHA / Multi-Provider)
        Route::prefix('settings/bot')->name('settings.bot.')->group(function () {
            Route::get('/', [BotSettingsController::class, 'index'])->name('index');
            Route::put('/', [BotSettingsController::class, 'update'])->name('update');

            // Multi-provider WhatsApp settings
            Route::get('/provider', [BotSettingsController::class, 'providerSettings'])->name('provider');
            Route::put('/provider', [BotSettingsController::class, 'updateProvider'])->name('provider.update');
            Route::post('/provider/test', [BotSettingsController::class, 'testProvider'])->name('provider.test');
            Route::post('/sync-memory', [BotSettingsController::class, 'syncMemory'])->name('sync-memory');

            // BMKG Extreme Weather Broadcast & GOWA Group Picker
            Route::get('/whatsapp-groups', [BotSettingsController::class, 'fetchWhatsappGroups'])->middleware('throttle:15,1')->name('whatsapp-groups');
            Route::post('/weather/test-bmkg', [BotSettingsController::class, 'testBmkgConnection'])->middleware('throttle:15,1')->name('weather.test-bmkg');
            Route::post('/weather/test-broadcast', [BotSettingsController::class, 'testWeatherBroadcast'])->middleware('throttle:5,1')->name('weather.test-broadcast');

            // Trusted Numbers & Dynamic Global AI Memory Management
            Route::get('/trusted-memory', [BotSettingsController::class, 'trustedMemoryIndex'])->name('trusted-memory.index');
            Route::get('/ai-manager-audit', [AiManagerObservabilityController::class, 'index'])->name('ai-manager-audit.index');
            Route::get('/ai-manager-audit/export-csv', [AiManagerObservabilityController::class, 'exportCsv'])->name('ai-manager-audit.export-csv');
            Route::put('/ai-manager-schedule', [BotSettingsController::class, 'updateAiManagerSchedule'])->name('ai-manager-schedule.update');
            Route::post('/trusted-numbers', [BotSettingsController::class, 'storeTrustedNumber'])->name('trusted-numbers.store');
            Route::put('/trusted-numbers/{id}', [BotSettingsController::class, 'updateTrustedNumber'])->name('trusted-numbers.update');
            Route::delete('/trusted-numbers/{id}', [BotSettingsController::class, 'destroyTrustedNumber'])->name('trusted-numbers.destroy');
            Route::post('/memories', [BotSettingsController::class, 'storeGlobalMemory'])->name('memories.store');
            Route::post('/memories/{id}/approve', [BotSettingsController::class, 'approveGlobalMemory'])->name('memories.approve');
            Route::post('/memories/{id}/extend', [BotSettingsController::class, 'extendGlobalMemory'])->name('memories.extend');
            Route::post('/memories/{id}/activate', [BotSettingsController::class, 'activateGlobalMemory'])->name('memories.activate');
            Route::put('/memories/{id}', [BotSettingsController::class, 'updateGlobalMemory'])->name('memories.update');
            Route::delete('/memories/{id}', [BotSettingsController::class, 'destroyGlobalMemory'])->name('memories.destroy');
            Route::post('/memories-purge-expired', [BotSettingsController::class, 'purgeExpiredGlobalMemories'])->name('memories.purge-expired');
            Route::post('/memories/{id}/archive', [BotSettingsController::class, 'archiveGlobalMemory'])->name('memories.archive');
        });

        // Legacy URL redirects (backward compatibility for old bookmarks)
        Route::redirect('/settings/waha-n8n', '/kecamatan/settings/bot', 301);
        Route::redirect('/settings/waha-n8n/provider', '/kecamatan/settings/bot/provider', 301);
    });

    // Restrict operational Kecamatan routes to Super Admin & Operator Kecamatan
    Route::middleware(['role:Operator Kecamatan,Super Admin'])->group(function () {
        // Secure File Routes for Kecamatan
        Route::prefix('file')->name('file.')->group(function () {
            Route::get('/personil/{id}', [FileController::class, 'personil'])->name('personil');
            Route::get('/personil-foto/{id}', [FileController::class, 'personilFoto'])->name('personil-foto');
            Route::get('/lembaga/{id}', [FileController::class, 'lembaga'])->name('lembaga');
            Route::get('/dokumen/{id}', [FileController::class, 'dokumen'])->name('dokumen');
            Route::get('/perencanaan/ba/{id}', [FileController::class, 'perencanaanBa'])->name('perencanaan-ba');
            Route::get('/perencanaan/absensi/{id}', [FileController::class, 'perencanaanAbsensi'])->name('perencanaan-absensi');
            Route::get('/perencanaan/foto/{id}', [FileController::class, 'perencanaanFoto'])->name('perencanaan-foto');
        });

        // Pemerintahan (Monitoring Side) (Akses: view_pemerintahan atau fallback view_seksi_pemerintahan)
        Route::middleware(['permission:view_pemerintahan|view_pemerintahan_index|view_seksi_pemerintahan'])->prefix('pemerintahan')->name('pemerintahan.')->group(function () {
            Route::get('/', [PemerintahanController::class, 'index'])->name('index');
            Route::get('/export-audit', [PemerintahanController::class, 'exportAudit'])->name('export');

            // Administrative Governance Modules (Detailed Monitoring)
            Route::prefix('detail')->name('detail.')->group(function () {
                Route::get('/personil', [PemerintahanController::class, 'personilIndex'])->name('personil.index');
                Route::post('/personil', [PemerintahanController::class, 'personilStore'])->name('personil.store');
                Route::post('/personil/{id}/verify', [PemerintahanController::class, 'personilVerify'])->name('personil.verify');
                Route::post('/personil/{id}/unlock', [PemerintahanController::class, 'personilUnlock'])->name('personil.unlock');
                Route::post('/personil/{id}/terminate', [PemerintahanController::class, 'personilTerminate'])->name('personil.terminate');

                Route::get('/bpd', [PemerintahanController::class, 'bpdIndex'])->name('bpd.index');
                Route::post('/bpd', [PemerintahanController::class, 'personilStore'])->name('bpd.store'); // Reuse store for now

                Route::get('/lembaga', [PemerintahanController::class, 'lembagaIndex'])->name('lembaga.index');
                Route::post('/lembaga', [PemerintahanController::class, 'lembagaStore'])->name('lembaga.store');
                Route::post('/lembaga/{id}/verify', [PemerintahanController::class, 'lembagaVerify'])->name('lembaga.verify');
                Route::get('/perencanaan', [PemerintahanController::class, 'perencanaanIndex'])->name('perencanaan.index');
                Route::post('/perencanaan', [PemerintahanController::class, 'perencanaanStore'])->name('perencanaan.store');
                Route::get('/perencanaan/{id}', [PemerintahanController::class, 'perencanaanShow'])->name('perencanaan.show');
                Route::post('/perencanaan/{id}/verify', [PemerintahanController::class, 'perencanaanVerify'])->name('perencanaan.verify');
                Route::get('/laporan', [PemerintahanController::class, 'laporanIndex'])->name('laporan.index');
                Route::post('/laporan/{id}/verify', [PemerintahanController::class, 'laporanVerify'])->name('laporan.verify');
                Route::get('/inventaris', [PemerintahanController::class, 'inventarisIndex'])->name('inventaris.index');
                Route::post('/inventaris', [PemerintahanController::class, 'inventarisStore'])->name('inventaris.store');
                Route::get('/dokumen', [PemerintahanController::class, 'dokumenIndex'])->name('dokumen.index');
                Route::post('/dokumen', [PemerintahanController::class, 'dokumenStore'])->name('dokumen.store');
                Route::get('/peraturan', [PemerintahanController::class, 'peraturanIndex'])->name('peraturan.index');

                // Rekapitulasi Siltap 17 Desa
                Route::get('/rekap-siltap', [PemerintahanController::class, 'rekapSiltapIndex'])->name('rekap-siltap.index');
                Route::post('/rekap-siltap/{id}/update-pagu', [PemerintahanController::class, 'updatePagu'])->name('rekap-siltap.update-pagu');
                Route::get('/rekap-siltap/download', [PemerintahanController::class, 'rekapSiltapDownload'])->name('rekap-siltap.download');

                // Print Reports (A-I)
                Route::get('/print/rekap', [PemerintahanController::class, 'printRekap'])->name('print.rekap');
                Route::get('/print/desa', [PemerintahanController::class, 'printPerDesa'])->name('print.desa');
            });

            // Sub-Modul: Data Kepala Desa & Perangkat
            Route::resource('aparatur', AparaturController::class);
            Route::post('aparatur/{id}/verify', [AparaturController::class, 'verify'])->name('aparatur.verify');
        });

        // System Announcements (operasional)
        Route::resource('announcements', AnnouncementController::class)
            ->except(['show'])
            ->middleware(['permission:view_announcements']);

        // Agenda Kegiatan Kecamatan (Tahap 1: Info & Agenda Hari Ini)
        Route::resource('agendas', AgendaAdminController::class)
            ->except(['show'])
            ->middleware(['permission:view_agendas|manage_agendas|view_announcements|view_layanan|view_seksi_pelayanan']);

        // Modul Peminjaman Fasilitas Kecamatan (Tahap 2: Aula/Pendopo & Lapangan)
        Route::middleware(['permission:view_fasilitas|manage_fasilitas|view_layanan|view_seksi_pelayanan'])
            ->prefix('fasilitas')
            ->name('fasilitas.')
            ->group(function () {
                Route::get('/', fn () => redirect()->route('kecamatan.fasilitas.bookings.index'))->name('index');
                Route::get('/bookings', [FacilityBookingAdminController::class, 'index'])->name('bookings.index');
                Route::get('/bookings/{booking}', [FacilityBookingAdminController::class, 'show'])->whereNumber('booking')->name('bookings.show');
                Route::post('/bookings/{booking}/approve', [FacilityBookingAdminController::class, 'approve'])->whereNumber('booking')->name('bookings.approve');
                Route::post('/bookings/{booking}/reject', [FacilityBookingAdminController::class, 'reject'])->whereNumber('booking')->name('bookings.reject');
                Route::post('/bookings/{booking}/reschedule', [FacilityBookingAdminController::class, 'reschedule'])->whereNumber('booking')->name('bookings.reschedule');
                Route::post('/bookings/{booking}/cancel', [FacilityBookingAdminController::class, 'cancel'])->whereNumber('booking')->name('bookings.cancel');
                Route::post('/bookings/{booking}/outcome', [FacilityBookingAdminController::class, 'markOutcome'])->whereNumber('booking')->name('bookings.outcome');
                Route::get('/bookings/{booking}/letter', [FacilityBookingAdminController::class, 'serveLetter'])->whereNumber('booking')->name('bookings.letter');
                Route::get('/bookings/{booking}/pdf', [FacilityBookingAdminController::class, 'downloadPermit'])->whereNumber('booking')->name('bookings.pdf');
                Route::post('/walk-in', [FacilityBookingAdminController::class, 'storeWalkIn'])->name('walk-in.store');
                Route::post('/blocks', [FacilityBookingAdminController::class, 'storeInternalBlock'])->name('blocks.store');

                Route::get('/master', [FacilityAdminController::class, 'index'])->name('master.index');
                Route::post('/master', [FacilityAdminController::class, 'store'])->name('master.store');
                Route::put('/master/{facility}', [FacilityAdminController::class, 'update'])->whereNumber('facility')->name('master.update');
                Route::post('/settings', [FacilityAdminController::class, 'updateSettings'])->name('settings.update');
                Route::get('/export', [FacilityAdminController::class, 'exportCsv'])->name('export');
            });

        // Ekbang (Monitoring Side) (Akses: view_pembangunan atau fallback view_seksi_ekbang)
        Route::middleware(['permission:view_pembangunan|view_pembangunan_index|view_ssh|view_sbu|view_pencairan_dd|view_seksi_ekbang'])->prefix('ekbang')->name('ekbang.')->group(function () {
            Route::get('/', [EkbangController::class, 'index'])->name('index');
            Route::get('/export-audit', [EkbangController::class, 'exportAudit'])->name('export');
            Route::get('/dana-desa', [EkbangController::class, 'danaDesa'])->name('dana-desa.index');
            Route::get('/fisik', [EkbangController::class, 'fisik'])->name('fisik.index');
            Route::get('/realisasi', [EkbangController::class, 'realisasi'])->name('realisasi.index');
            Route::get('/kepatuhan', [EkbangController::class, 'kepatuhan'])->name('kepatuhan.index');
            Route::get('/audit', [EkbangController::class, 'audit'])->name('audit.index');
        });

        // Pembangunan & BLT (Monitoring Side) (Akses: view_pembangunan atau fallback view_seksi_ekbang)
        Route::middleware(['permission:view_pembangunan|view_pembangunan_index|view_ssh|view_sbu|view_pencairan_dd|view_seksi_ekbang'])->prefix('pembangunan')->name('pembangunan.')->group(function () {
            Route::get('/', [PembangunanController::class, 'index'])->name('index');
            Route::get('/{id}/detail', [PembangunanController::class, 'show'])->name('show');
            Route::get('/blt', [PembangunanController::class, 'bltIndex'])->name('blt.index');
            Route::post('/{id}/monitoring/{type}', [PembangunanController::class, 'updateMonitoring'])->name('update-monitoring');

            // Reference Data (SSH & SBU)
            Route::prefix('referensi')->name('referensi.')->group(function () {
                Route::prefix('ssh')->name('ssh.')->group(function () {
                    Route::get('/', [ReferenceDataController::class, 'sshIndex'])->name('index');
                    Route::post('/', [ReferenceDataController::class, 'sshStore'])->name('store');
                    Route::put('/{id}', [ReferenceDataController::class, 'sshUpdate'])->name('update');
                    Route::delete('/{id}', [ReferenceDataController::class, 'sshDestroy'])->name('destroy');
                });
                Route::prefix('sbu')->name('sbu.')->group(function () {
                    Route::get('/', [ReferenceDataController::class, 'sbuIndex'])->name('index');
                    Route::post('/', [ReferenceDataController::class, 'sbuStore'])->name('store');
                    Route::put('/{id}', [ReferenceDataController::class, 'sbuUpdate'])->name('update');
                    Route::delete('/{id}', [ReferenceDataController::class, 'sbuDestroy'])->name('destroy');
                });
            });
        });

        // Kesejahteraan Rakyat (Akses: view_kesra atau fallback view_seksi_kesra)
        Route::middleware(['permission:view_kesra|view_seksi_kesra'])->prefix('kesra')->name('kesra.')->group(function () {
            Route::get('/', [KesraController::class, 'index'])->name('index');
            Route::get('/export-audit', [KesraController::class, 'exportAudit'])->name('export');
            Route::get('/bansos', [KesraController::class, 'bansosIndex'])->name('bansos.index');
            Route::get('/pendidikan', [KesraController::class, 'pendidikanIndex'])->name('pendidikan.index');
            Route::get('/kesehatan', [KesraController::class, 'kesehatanIndex'])->name('kesehatan.index');
            Route::get('/sosial-budaya', [KesraController::class, 'sosialBudayaIndex'])->name('sosial-budaya.index');
            Route::get('/rekomendasi', [KesraController::class, 'rekomendasiIndex'])->name('rekomendasi.index');

            Route::post('/process/{id}', [KesraController::class, 'process'])->name('process');
        });

        // Trantibum Module - Isolated with role-based access (Akses: view_trantibum atau fallback view_seksi_trantibum)
        Route::middleware(['module.role:trantibum', 'permission:view_trantibum|view_trantibum_index|view_trantibum_kejadian|view_trantibum_relawan|view_seksi_trantibum'])->prefix('trantibum')->name('trantibum.')->group(function () {
            Route::get('/', [TrantibumController::class, 'index'])->name('index');
            Route::get('/kejadian', [TrantibumController::class, 'kejadian'])->name('kejadian');
            Route::get('/relawan', [TrantibumController::class, 'relawan'])->name('relawan');
            Route::get('/tagana', [TrantibumController::class, 'taganaIndex'])->name('tagana.index');
            Route::get('/emergency', [TrantibumController::class, 'emergencyIndex'])->name('emergency.index');
            Route::get('/export-audit', [TrantibumController::class, 'exportAudit'])->name('export');
            Route::get('/{id}', [TrantibumController::class, 'show'])->name('show');
        });

        // Modul Master Data (Akses: view_master_desa/view_pemerintahan atau fallback view_seksi_pemerintahan)
        Route::middleware(['permission:view_master_desa|view_pemerintahan|view_seksi_pemerintahan'])->prefix('master')->name('master.')->group(function () {
            Route::post('desa/sync-demografi', [DesaMasterController::class, 'syncDemografi'])->name('desa.sync-demografi');
            Route::resource('desa', DesaMasterController::class)->except(['show']);
        });

        // Modul Berita & Informasi (Kecamatan Internal CRUD, dibatasi permission view_berita)
        Route::middleware(['permission:view_berita'])->prefix('berita')->name('berita.')->group(function () {
            Route::get('/', [BeritaController::class, 'index'])->name('index');
            Route::post('/sync-desa', [BeritaController::class, 'syncDesaNews'])->name('sync-desa');
            Route::post('/ai-compose', [BeritaController::class, 'aiCompose'])->name('ai-compose');
            Route::post('/generate-social-copy', [BeritaController::class, 'generateSocialCopy'])->name('generate-social-copy');
            Route::post('/distribution-logs/{logId}/retry', [BeritaController::class, 'retryDistribution'])->name('distribution.retry');
            Route::post('/{id}/takedown', [BeritaTakedownController::class, 'withdraw'])->whereNumber('id')->name('takedown');
            Route::post('/distribution-logs/{logId}/takedown-confirm', [BeritaTakedownController::class, 'confirmManual'])->whereNumber('logId')->name('takedown.confirm');
            Route::post('/weekly-roundup', [BeritaEditorialToolsController::class, 'createWeeklyRoundup'])->name('weekly-roundup');
            Route::post('/editorial-prompt', [BeritaEditorialToolsController::class, 'generateEditorialPrompt'])->middleware('throttle:30,1')->name('editorial-prompt');

            // Pengaturan Target Website Distribusi Multi-Website
            Route::prefix('targets')->name('targets.')->group(function () {
                Route::get('/', [NewsTargetController::class, 'index'])->name('index');
                Route::post('/', [NewsTargetController::class, 'store'])->name('store');
                Route::put('/{id}', [NewsTargetController::class, 'update'])->name('update');
                Route::delete('/{id}', [NewsTargetController::class, 'destroy'])->name('destroy');
                Route::post('/{id}/test', [NewsTargetController::class, 'testConnection'])->name('test');
            });

            Route::get('/create', [BeritaController::class, 'create'])->name('create');
            Route::post('/', [BeritaController::class, 'store'])->name('store');
            Route::get('/{id}/edit', [BeritaController::class, 'edit'])->name('edit');
            Route::put('/{id}', [BeritaController::class, 'update'])->name('update');
            Route::delete('/{id}', [BeritaController::class, 'destroy'])->name('destroy');
            Route::delete('/{id}/force', [BeritaController::class, 'forceDestroy'])->name('force-destroy');
            Route::patch('/{id}/toggle-status', [BeritaController::class, 'toggleStatus'])->name('toggle-status');

            // Sub-Modul: Banner Iklan
            Route::resource('banners', NewsBannerController::class)->except(['show']);
            Route::patch('banners/{id}/toggle-status', [NewsBannerController::class, 'toggleStatus'])->name('banners.toggle-status');
        });
    });
});

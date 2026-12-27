<?php

namespace App\Providers;

use App\Models\Announcement;
use App\Services\ModuleSettingsService;
use App\Support\ModelCache;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(
            \App\Repositories\Interfaces\SubmissionRepositoryInterface::class,
            \App\Repositories\SubmissionRepository::class
        );

        // Register ModuleSettingsService as singleton
        $this->app->singleton(ModuleSettingsService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();

        try {
            \Illuminate\Support\Facades\Storage::extend('google', function ($app, $config) {
                $profile = \App\Models\AppProfile::first();
                $jsonContent = $profile->google_drive_json ?? null;
                $folderId = $profile->google_drive_folder_id ?? $config['folderId'] ?? '/';

                $client = new \Google\Client;

                if ($jsonContent) {
                    $authData = json_decode($jsonContent, true);
                    if ($authData && isset($authData['type']) && $authData['type'] === 'service_account') {
                        $client->setAuthConfig($authData);
                    }
                }

                $client->addScope(\Google\Service\Drive::DRIVE);
                $service = new \Google\Service\Drive($client);

                $options = [
                    'supportsAllDrives' => true,
                    'includeItemsFromAllDrives' => true,
                ];

                // Automatically detect TeamDrive/SharedDrive ID if possible
                if ($folderId !== '/' && ! empty($folderId)) {
                    try {
                        $file = $service->files->get($folderId, ['fields' => 'driveId', 'supportsAllDrives' => true]);
                        if (! empty($file->driveId)) {
                            $options['teamDriveId'] = $file->driveId;
                        }
                    } catch (\Exception $e) {
                        // Fallback or ignore
                    }
                }

                $adapter = new \Masbug\Flysystem\GoogleDriveAdapter($service, $folderId, $options);
                $driver = new \League\Flysystem\Filesystem($adapter);

                return new \Illuminate\Filesystem\FilesystemAdapter($driver, $adapter);
            });
        } catch (\Exception $e) {
            // Silence driver errors if config is missing
        }

        if (str_contains(config('app.url'), 'https://') && ! request()->is('api/*')) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }
        \App\Models\Menu::observe(\App\Observers\MenuObserver::class);
        \App\Models\Aspek::observe(\App\Observers\AspekObserver::class);
        \App\Models\Indikator::observe(\App\Observers\IndikatorObserver::class);

        // Site Wide Announcements (Public) - With Caching
        view()->composer('landing', function ($view) {
            $announcements = ModelCache::rememberCollection('public_announcements', 1800, Announcement::class, function () {
                return app(\App\Services\AnnouncementService::class)->getPublicAnnouncements();
            });
            $view->with('publicAnnouncements', $announcements);
        });

        // Desa Module Composer - With Caching
        view()->composer(['desa.*', 'layouts.desa'], function ($view) {
            if (auth()->check() && auth()->user()->desa_id) {
                $cacheKey = 'desa_announcements_'.auth()->user()->desa_id;
                $service = app(\App\Services\AnnouncementService::class);
                $view->with('internalAnnouncements', ModelCache::rememberCollection($cacheKey, 600, Announcement::class, fn () => $service->getDesaAnnouncements(auth()->user()->desa_id)));
            }
        });

        // Trantibum Module Composer - Isolated
        view()->composer(['kecamatan.trantibum.*', 'layouts.trantibum'], function ($view) {
            if (auth()->check()) {
                $userRole = auth()->user()->role->name ?? auth()->user()->role->nama_role ?? null;
                $allowedRoles = ['trantibum_admin', 'Super Admin', 'Operator Kecamatan', 'super_admin_kabupaten'];

                if (in_array($userRole, $allowedRoles)) {
                    $moduleService = app(ModuleSettingsService::class);
                    $view->with('moduleAnnouncements', $moduleService->getModuleAnnouncements('trantibum'));
                    $view->with('trantibumStats', $moduleService->getTrantibumStats());
                }
            }
        });

        // UMKM Module Composer - Isolated
        view()->composer(['kecamatan.layanan.umkm.*', 'layouts.umkm-admin'], function ($view) {
            if (auth()->check()) {
                $userRole = auth()->user()->role->name ?? auth()->user()->role->nama_role ?? null;
                $allowedRoles = ['umkm_admin', 'Super Admin', 'Operator Kecamatan'];

                if (in_array($userRole, $allowedRoles)) {
                    $moduleService = app(ModuleSettingsService::class);
                    $view->with('moduleAnnouncements', $moduleService->getModuleAnnouncements('umkm'));
                    $view->with('umkmStats', $moduleService->getUmkmStats());
                    $view->with('pendingUmkmCount', \App\Models\UmkmLocal::where('is_verified', false)->where('is_active', false)->count());
                }
            }
        });

        // Loker Module Composer - Isolated
        view()->composer(['kecamatan.layanan.loker.*', 'layouts.loker'], function ($view) {
            if (auth()->check()) {
                $userRole = auth()->user()->role->name ?? auth()->user()->role->nama_role ?? null;
                $allowedRoles = ['loker_admin', 'Super Admin', 'Operator Kecamatan'];

                if (in_array($userRole, $allowedRoles)) {
                    $moduleService = app(ModuleSettingsService::class);
                    $view->with('moduleAnnouncements', $moduleService->getModuleAnnouncements('loker'));
                    $view->with('lokerStats', $moduleService->getLokerStats());
                    $view->with('pendingLokerCount', \App\Models\Loker::where('status', 'pending')->count());
                }
            }
        });

        // Kecamatan General Layout Composer (for shared components) - With Caching
        view()->composer(['layouts.kecamatan', 'kecamatan.dashboard.*'], function ($view) {
            if (auth()->check() && ! auth()->user()->desa_id) {
                $service = app(\App\Services\AnnouncementService::class);
                $view->with('internalAnnouncements', ModelCache::rememberCollection('kecamatan_announcements', 600, Announcement::class, fn () => $service->getInternalAnnouncements()));

                // Specific for Kecamatan: Service Submissions Notifications - Cached
                $view->with('unreadServiceCount', Cache::remember(
                    'unread_service_count',
                    300,
                    fn () => \App\Models\PublicService::whereIn('status', ['Menunggu', 'Menunggu Klarifikasi'])->count()
                ));
                $view->with('recentUnreadServices', \App\Models\PublicService::whereIn('status', ['Menunggu', 'Menunggu Klarifikasi'])
                    ->orderBy('created_at', 'desc')
                    ->take(5)
                    ->get());
            }
        });

        // Dynamic Navigation Composer
        view()->composer(['layouts.partials.sidebar.*'], function ($view) {
            if (auth()->check()) {
                $dashboard = request()->is('desa*') ? 'desa' : 'kecamatan';
                $navService = app(\App\Services\NavigationService::class);
                $view->with('dynamicMenus', $navService->getMenus($dashboard));
            }
        });

        // Outbound Webhook Domain Events (Async Queue, Thin Payload, Zero PII)
        $this->registerOutboundWebhookHooks();
    }

    /**
     * Register lightweight model hooks to dispatch outbound webhooks.
     */
    private function registerOutboundWebhookHooks(): void
    {
        \App\Models\Berita::saved(function (\App\Models\Berita $berita) {
            if ($berita->status === 'published' && ($berita->wasRecentlyCreated || $berita->wasChanged('status'))) {
                app(\App\Services\WebhookDispatcherService::class)->dispatch('berita.published', [
                    'id' => $berita->id,
                    'judul' => $berita->judul,
                    'slug' => $berita->slug,
                    'kategori' => $berita->kategori,
                    'published_at' => $berita->published_at?->toIso8601String(),
                ]);
            }
        });

        \App\Models\UmkmLocal::saved(function (\App\Models\UmkmLocal $umkm) {
            if ($umkm->is_verified && $umkm->is_active && ($umkm->wasRecentlyCreated || $umkm->wasChanged('is_verified'))) {
                app(\App\Services\WebhookDispatcherService::class)->dispatch('umkm.verified', [
                    'id' => $umkm->id,
                    'jenis' => $umkm->module ?? 'umkm',
                    'nama_usaha' => $umkm->name,
                    'produk_jasa' => $umkm->product,
                ]);
            }
        });

        \App\Models\Loker::saved(function (\App\Models\Loker $loker) {
            if ($loker->is_verified && $loker->status === \App\Models\Loker::STATUS_AKTIF
                && ($loker->wasRecentlyCreated || $loker->wasChanged('is_verified'))) {
                app(\App\Services\WebhookDispatcherService::class)->dispatch('loker.published', [
                    'id' => $loker->id,
                    'judul' => $loker->title,
                    'kategori' => $loker->job_category,
                ]);
            }
        });

        \App\Models\PublicService::created(function (\App\Models\PublicService $service) {
            if ($service->category === \App\Models\PublicService::CATEGORY_PENGADUAN) {
                app(\App\Services\WebhookDispatcherService::class)->dispatch('pengaduan.created', [
                    'tracking_code' => $service->tracking_code ?? $service->uuid,
                    'category' => $service->category,
                    'desa_id' => $service->desa_id,
                    'status' => $service->status,
                    'created_at' => $service->created_at?->toIso8601String(),
                ]);
            }
        });

        \App\Models\PublicService::updated(function (\App\Models\PublicService $service) {
            if ($service->category === \App\Models\PublicService::CATEGORY_PENGADUAN && $service->wasChanged('status')) {
                app(\App\Services\WebhookDispatcherService::class)->dispatch('pengaduan.status_changed', [
                    'tracking_code' => $service->tracking_code ?? $service->uuid,
                    'status' => $service->status,
                    'updated_at' => $service->updated_at?->toIso8601String(),
                ]);
            }
        });
    }
}

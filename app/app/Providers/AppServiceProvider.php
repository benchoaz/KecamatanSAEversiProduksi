<?php

namespace App\Providers;

use App\Models\Announcement;
use App\Models\AppProfile;
use App\Models\Aspek;
use App\Models\Berita;
use App\Models\Indikator;
use App\Models\JobVacancy;
use App\Models\Loker;
use App\Models\Menu;
use App\Models\PublicService;
use App\Models\Umkm;
use App\Models\UmkmLocal;
use App\Observers\AspekObserver;
use App\Observers\IndikatorObserver;
use App\Observers\MenuObserver;
use App\Repositories\Interfaces\SubmissionRepositoryInterface;
use App\Repositories\SubmissionRepository;
use App\Services\AnnouncementService;
use App\Services\ModuleSettingsService;
use App\Services\NavigationService;
use App\Services\WebhookDispatcherService;
use App\Support\ModelCache;
use Google\Client;
use Google\Service\Drive;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use League\Flysystem\Filesystem;
use Masbug\Flysystem\GoogleDriveAdapter;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(
            SubmissionRepositoryInterface::class,
            SubmissionRepository::class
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
            Storage::extend('google', function ($app, $config) {
                $profile = AppProfile::first();
                $jsonContent = $profile->google_drive_json ?? null;
                $folderId = $profile->google_drive_folder_id ?? $config['folderId'] ?? '/';

                $client = new Client;

                if ($jsonContent) {
                    $authData = json_decode($jsonContent, true);
                    if ($authData && isset($authData['type']) && $authData['type'] === 'service_account') {
                        $client->setAuthConfig($authData);
                    }
                }

                $client->addScope(Drive::DRIVE);
                $service = new Drive($client);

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

                $adapter = new GoogleDriveAdapter($service, $folderId, $options);
                $driver = new Filesystem($adapter);

                return new FilesystemAdapter($driver, $adapter);
            });
        } catch (\Exception $e) {
            // Silence driver errors if config is missing
        }

        if (str_contains(config('app.url'), 'https://') && ! request()->is('api/*')) {
            URL::forceScheme('https');
        }
        Menu::observe(MenuObserver::class);
        Aspek::observe(AspekObserver::class);
        Indikator::observe(IndikatorObserver::class);

        // Site Wide Announcements (Public) - With Caching (does not overwrite controller-supplied collection)
        view()->composer('landing', function ($view) {
            $data = $view->getData();
            if (! array_key_exists('publicAnnouncements', $data)) {
                $announcements = ModelCache::rememberCollection('public_announcements', 1800, Announcement::class, function () {
                    return app(AnnouncementService::class)->getPublicAnnouncements();
                });
                $view->with('publicAnnouncements', $announcements);
            }
        });

        // Desa Module Composer - With Caching
        view()->composer(['desa.*', 'layouts.desa'], function ($view) {
            if (auth()->check() && auth()->user()->desa_id) {
                $cacheKey = 'desa_announcements_'.auth()->user()->desa_id;
                $service = app(AnnouncementService::class);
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
                    $view->with('pendingUmkmCount', Umkm::where('status', Umkm::STATUS_PENDING)->count());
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
                    $view->with('pendingLokerCount', JobVacancy::where('is_active', false)->count());
                }
            }
        });

        // Kecamatan General Layout Composer (for shared components) - With Caching
        view()->composer(['layouts.kecamatan', 'kecamatan.dashboard.*'], function ($view) {
            if (auth()->check() && ! auth()->user()->desa_id) {
                $service = app(AnnouncementService::class);
                $view->with('internalAnnouncements', ModelCache::rememberCollection('kecamatan_announcements', 600, Announcement::class, fn () => $service->getInternalAnnouncements()));

                // Specific for Kecamatan: Service Submissions Notifications - Cached
                $view->with('unreadServiceCount', Cache::remember(
                    'unread_service_count',
                    300,
                    fn () => PublicService::whereIn('status', ['Menunggu', 'Menunggu Klarifikasi'])->count()
                ));
                $view->with('recentUnreadServices', PublicService::whereIn('status', ['Menunggu', 'Menunggu Klarifikasi'])
                    ->orderBy('created_at', 'desc')
                    ->take(5)
                    ->get());
            }
        });

        // Dynamic Navigation Composer
        view()->composer(['layouts.partials.sidebar.*'], function ($view) {
            if (auth()->check()) {
                $dashboard = request()->is('desa*') ? 'desa' : 'kecamatan';
                $navService = app(NavigationService::class);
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
        Berita::saved(function (Berita $berita) {
            if ($berita->status === 'published' && ($berita->wasRecentlyCreated || $berita->wasChanged('status'))) {
                app(WebhookDispatcherService::class)->dispatch('berita.published', [
                    'id' => $berita->id,
                    'judul' => $berita->judul,
                    'slug' => $berita->slug,
                    'kategori' => $berita->kategori,
                    'published_at' => $berita->published_at?->toIso8601String(),
                ]);
            }
        });

        Umkm::saved(function (Umkm $umkm) {
            if ($umkm->is_verified && $umkm->status === Umkm::STATUS_AKTIF
                && ($umkm->wasRecentlyCreated || $umkm->wasChanged(['is_verified', 'status']))) {
                app(WebhookDispatcherService::class)->dispatch('umkm.verified', [
                    'id' => $umkm->id,
                    'jenis' => $umkm->jenis_usaha ?? 'umkm',
                    'nama_usaha' => $umkm->nama_usaha,
                    'desa' => $umkm->desa,
                ]);
            }
        });

        JobVacancy::saved(function (JobVacancy $job) {
            if ($job->is_active && ($job->wasRecentlyCreated || $job->wasChanged('is_active'))) {
                app(WebhookDispatcherService::class)->dispatch('loker.published', [
                    'id' => $job->id,
                    'judul' => $job->title,
                    'perusahaan' => $job->company_name,
                ]);
            }
        });

        UmkmLocal::saved(function (UmkmLocal $umkm) {
            if ($umkm->is_verified && $umkm->is_active && ($umkm->wasRecentlyCreated || $umkm->wasChanged('is_verified'))) {
                app(WebhookDispatcherService::class)->dispatch('umkm.verified', [
                    'id' => $umkm->id,
                    'jenis' => $umkm->module ?? 'umkm',
                    'nama_usaha' => $umkm->name,
                    'produk_jasa' => $umkm->product,
                ]);
            }
        });

        Loker::saved(function (Loker $loker) {
            if ($loker->is_verified && $loker->status === Loker::STATUS_AKTIF
                && ($loker->wasRecentlyCreated || $loker->wasChanged('is_verified'))) {
                app(WebhookDispatcherService::class)->dispatch('loker.published', [
                    'id' => $loker->id,
                    'judul' => $loker->title,
                    'kategori' => $loker->job_category,
                ]);
            }
        });

        PublicService::created(function (PublicService $service) {
            if ($service->category === PublicService::CATEGORY_PENGADUAN) {
                app(WebhookDispatcherService::class)->dispatch('pengaduan.created', [
                    'tracking_code' => $service->tracking_code ?? $service->uuid,
                    'category' => $service->category,
                    'desa_id' => $service->desa_id,
                    'status' => $service->status,
                    'created_at' => $service->created_at?->toIso8601String(),
                ]);
            }
        });

        PublicService::updated(function (PublicService $service) {
            if ($service->category === PublicService::CATEGORY_PENGADUAN && $service->wasChanged('status')) {
                app(WebhookDispatcherService::class)->dispatch('pengaduan.status_changed', [
                    'tracking_code' => $service->tracking_code ?? $service->uuid,
                    'status' => $service->status,
                    'updated_at' => $service->updated_at?->toIso8601String(),
                ]);
            }
        });
    }
}

<?php

namespace Tests\Feature;

use App\Http\Controllers\Kecamatan\NewsBannerController;
use App\Models\AuditLog;
use App\Models\NewsBanner;
use App\Models\Role;
use App\Models\User;
use App\Services\News\NewsBannerSlotService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicBeritaPortalTest extends TestCase
{
    public function test_banner_slot_service_assigns_explicit_and_auto_slots_without_duplication(): void
    {
        $service = new NewsBannerSlotService;

        $explicitTop = new NewsBanner(['title' => 'Top Explicit', 'position' => NewsBanner::POSITION_TOP, 'image_path' => 'berita/banners/top.webp']);
        $explicitSidebar = new NewsBanner(['title' => 'Sidebar Explicit', 'position' => NewsBanner::POSITION_SIDEBAR, 'image_path' => 'berita/banners/side.webp']);
        $autoFirst = new NewsBanner(['title' => 'Auto First', 'position' => NewsBanner::POSITION_AUTO, 'image_path' => 'berita/banners/auto1.webp']);
        $autoNull = new NewsBanner(['title' => 'Auto Null', 'position' => null, 'image_path' => 'berita/banners/auto2.webp']);
        $autoOverflow = new NewsBanner(['title' => 'Auto Overflow', 'position' => NewsBanner::POSITION_AUTO, 'image_path' => 'berita/banners/auto3.webp']);

        $slots = $service->resolve(collect([$explicitTop, $explicitSidebar, $autoFirst, $autoNull, $autoOverflow]));

        $this->assertSame(['Top Explicit'], $slots['top']->pluck('title')->all());
        $this->assertSame(['Auto First'], $slots['in_feed']->pluck('title')->all());
        $this->assertSame(['Sidebar Explicit', 'Auto Overflow'], $slots['sidebar']->pluck('title')->all());
        $this->assertSame(['Auto Null'], $slots['bottom']->pluck('title')->all());
    }

    public function test_safe_url_guards_allow_http_https_and_block_dangerous_schemes(): void
    {
        $validHttps = new NewsBanner(['link_url' => 'https://kecamatanbesuk.web.id/umkm']);
        $validHttp = new NewsBanner(['link_url' => 'http://example.com/promo']);
        $xssJs = new NewsBanner(['link_url' => 'javascript:alert(1)']);
        $xssData = new NewsBanner(['link_url' => 'data:text/html,<script>alert(1)</script>']);
        $empty = new NewsBanner(['link_url' => '   ']);

        $this->assertSame('https://kecamatanbesuk.web.id/umkm', $validHttps->safe_link_url);
        $this->assertSame('http://example.com/promo', $validHttp->safe_link_url);
        $this->assertNull($xssJs->safe_link_url);
        $this->assertNull($xssData->safe_link_url);
        $this->assertNull($empty->safe_link_url);

        $this->assertNull(NewsBannerSlotService::sanitizeExternalUrl('javascript:void(0)'));
        $this->assertNull(NewsBannerSlotService::sanitizeExternalUrl('vbscript:msgbox(1)'));
        $this->assertSame('https://besuk.probolinggokab.go.id', NewsBannerSlotService::sanitizeExternalUrl('https://besuk.probolinggokab.go.id'));
    }

    public function test_custom_berita_pagination_renders_accessible_horizontal_markup(): void
    {
        $items = collect(range(1, 12));
        $paginator = new LengthAwarePaginator(
            $items,
            49,
            12,
            1,
            ['path' => 'https://kecamatanbesuk.web.id/berita']
        );

        $html = $paginator->onEachSide(1)->links('public.berita.partials.pagination')->toHtml();

        $this->assertStringContainsString('warta-pagination', $html);
        $this->assertStringContainsString('Menampilkan', $html);
        $this->assertStringContainsString('49', $html);
        $this->assertStringContainsString('aria-current="page"', $html);
        $this->assertStringContainsString('Sebelumnya', $html);
        $this->assertStringContainsString('Berikutnya', $html);
        $this->assertStringNotContainsString('class="page-item"', $html);
        $this->assertStringNotContainsString('Showing 1 to 12', $html);
    }

    public function test_banner_slot_partial_handles_empty_safe_and_unsafe_banners(): void
    {
        $emptyHtml = view('public.berita.partials.banner-slot', [
            'slotKey' => 'top',
            'slotBanners' => collect(),
            'label' => 'Ruang Informasi & Promosi',
        ])->render();

        $this->assertStringContainsString('data-banner-slot="top"', $emptyHtml);
        $this->assertStringContainsString('warta-ad-placeholder', $emptyHtml);
        $this->assertStringContainsString('Ruang Informasi &amp; Promosi', $emptyHtml);
        $this->assertStringNotContainsString('warta-ad-meta', $emptyHtml);
        $this->assertStringNotContainsString('Kelola di Redaksi', $emptyHtml);
        $this->assertStringNotContainsString('Slot Iklan', $emptyHtml);
        $this->assertStringNotContainsString('Promosi · Info', $emptyHtml);
        $this->assertStringNotContainsString('1200×300 px', $emptyHtml);
        $this->assertStringNotContainsString('1200×320 px', $emptyHtml);
        $this->assertStringNotContainsString('600×450 px', $emptyHtml);

        $safeBanner = new NewsBanner([
            'title' => 'Promo Kopi Besuk',
            'image_path' => 'berita/banners/kopi.webp',
            'link_url' => 'https://kecamatanbesuk.web.id/umkm',
            'position' => NewsBanner::POSITION_SIDEBAR,
        ]);
        $unsafeBanner = new NewsBanner([
            'title' => 'Banner Tanpa Link Aman',
            'image_path' => 'berita/banners/aman.webp',
            'link_url' => 'javascript:alert(1)',
            'position' => NewsBanner::POSITION_SIDEBAR,
        ]);

        $populatedHtml = view('public.berita.partials.banner-slot', [
            'slotKey' => 'sidebar',
            'slotBanners' => collect([$safeBanner, $unsafeBanner]),
            'label' => 'Ruang Informasi & Promosi',
        ])->render();

        $this->assertStringContainsString('https://kecamatanbesuk.web.id/umkm', $populatedHtml);
        $this->assertStringContainsString('rel="noopener noreferrer"', $populatedHtml);
        $this->assertStringContainsString('alt="Promo Kopi Besuk"', $populatedHtml);
        $this->assertStringContainsString('alt="Banner Tanpa Link Aman"', $populatedHtml);
        $this->assertStringNotContainsString('javascript:alert(1)', $populatedHtml);
        $this->assertStringNotContainsString('href="#"', $populatedHtml);
        $this->assertStringNotContainsString('warta-ad-meta', $populatedHtml);
        $this->assertStringNotContainsString('warta-ad-placeholder', $populatedHtml);
        $this->assertStringNotContainsString('Promosi · Info', $populatedHtml);
        $this->assertStringNotContainsString('Slot Iklan Sidebar', $populatedHtml);
        $this->assertStringNotContainsString('Ruang Informasi &amp; Promosi</p>', $populatedHtml);
    }

    public function test_news_banner_position_label_falls_back_gracefully(): void
    {
        $nullPos = new NewsBanner(['title' => 'Legacy Banner', 'position' => null]);
        $topPos = new NewsBanner(['title' => 'Top Banner', 'position' => NewsBanner::POSITION_TOP]);

        $this->assertSame(NewsBanner::POSITIONS[NewsBanner::POSITION_AUTO], $nullPos->position_label);
        $this->assertSame(NewsBanner::POSITIONS[NewsBanner::POSITION_TOP], $topPos->position_label);
    }

    public function test_news_banner_controller_crud_works_with_production_audit_log_schema(): void
    {
        $originalDefault = Config::get('database.default');
        $connectionName = 'sqlite_banner_regression';

        Config::set("database.connections.{$connectionName}", [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
        Config::set('database.default', $connectionName);
        DB::purge($connectionName);

        try {
            Schema::create('roles', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('guard_name')->default('web');
                $table->timestamps();
            });

            Schema::create('users', function (Blueprint $table) {
                $table->id();
                $table->string('nama_lengkap');
                $table->string('username')->unique();
                $table->string('password');
                $table->unsignedBigInteger('role_id')->nullable();
                $table->string('status')->default('aktif');
                $table->timestamps();
            });

            Schema::create('news_banners', function (Blueprint $table) {
                $table->id();
                $table->string('title');
                $table->string('image_path');
                $table->string('link_url')->nullable();
                $table->string('position', 32)->default('auto');
                $table->integer('priority')->default(0);
                $table->boolean('is_active')->default(true);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });

            // Match production audit_log schema strictly: NOT NULL table_name/record_id, no model_type/model_id/details.
            Schema::create('audit_log', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('domain')->nullable();
                $table->string('action', 64);
                $table->string('table_name', 100);
                $table->unsignedBigInteger('record_id');
                $table->json('old_values')->nullable();
                $table->json('new_values')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->text('user_agent')->nullable();
                $table->timestamps();
            });

            $role = Role::create(['name' => 'Operator Kecamatan', 'guard_name' => 'web']);
            $user = User::create([
                'nama_lengkap' => 'Operator Uji',
                'username' => 'operator_banner_test',
                'password' => bcrypt('secret'),
                'role_id' => $role->id,
                'status' => 'aktif',
            ]);

            $this->actingAs($user);
            Storage::fake('public');

            $controller = app(NewsBannerController::class);

            // 1. Store
            $createRequest = Request::create('/kecamatan/berita/banners', 'POST', [
                'title' => 'Iklan Layanan Anti Pungli',
                'link_url' => 'https://kecamatanbesuk.web.id/pengaduan',
                'position' => NewsBanner::POSITION_TOP,
                'priority' => '10',
                'is_active' => '1',
            ], [], [
                'image' => UploadedFile::fake()->image('banner.png', 1200, 300),
            ]);
            $this->app->instance('request', $createRequest);

            $storeResponse = $controller->store($createRequest);
            $this->assertSame(302, $storeResponse->getStatusCode());
            $this->assertSame(route('kecamatan.berita.index', ['tab' => 'banners']), $storeResponse->getTargetUrl());

            $banner = NewsBanner::firstOrFail();
            $initialPath = $banner->image_path;
            $this->assertSame('Iklan Layanan Anti Pungli', $banner->title);
            $this->assertSame(NewsBanner::POSITION_TOP, $banner->position);
            $this->assertTrue($banner->is_active);
            Storage::disk('public')->assertExists($initialPath);

            $createAudit = AuditLog::where('table_name', 'news_banners')
                ->where('record_id', $banner->id)
                ->where('action', 'create')
                ->get();
            $this->assertCount(1, $createAudit);
            $this->assertSame('kecamatan', $createAudit->first()->domain);

            // 2. Update with replacement image
            $updateRequest = Request::create("/kecamatan/berita/banners/{$banner->id}", 'PUT', [
                'title' => 'Iklan Layanan Diperbarui',
                'link_url' => 'https://kecamatanbesuk.web.id/pelayanan',
                'position' => NewsBanner::POSITION_SIDEBAR,
                'priority' => '20',
                'is_active' => '1',
            ], [], [
                'image' => UploadedFile::fake()->image('banner-new.jpg', 800, 600),
            ]);
            $this->app->instance('request', $updateRequest);

            $updateResponse = $controller->update($updateRequest, $banner->id);
            $this->assertSame(302, $updateResponse->getStatusCode());
            $this->assertSame(route('kecamatan.berita.index', ['tab' => 'banners']), $updateResponse->getTargetUrl());

            $banner->refresh();
            $this->assertSame('Iklan Layanan Diperbarui', $banner->title);
            $this->assertSame(NewsBanner::POSITION_SIDEBAR, $banner->position);
            $this->assertSame(20, $banner->priority);
            $this->assertNotSame($initialPath, $banner->image_path);
            Storage::disk('public')->assertMissing($initialPath);
            Storage::disk('public')->assertExists($banner->image_path);

            $this->assertSame(
                1,
                AuditLog::where('table_name', 'news_banners')
                    ->where('record_id', $banner->id)
                    ->where('action', 'update')
                    ->count()
            );

            // 3. Toggle status
            $toggleResponse = $controller->toggleStatus($banner->id);
            $this->assertSame(302, $toggleResponse->getStatusCode());
            $banner->refresh();
            $this->assertFalse($banner->is_active);
            $this->assertSame(
                2,
                AuditLog::where('table_name', 'news_banners')
                    ->where('record_id', $banner->id)
                    ->where('action', 'update')
                    ->count()
            );

            // 4. Destroy
            $updatedPath = $banner->image_path;
            $destroyResponse = $controller->destroy($banner->id);
            $this->assertSame(302, $destroyResponse->getStatusCode());
            $this->assertSame(route('kecamatan.berita.index', ['tab' => 'banners']), $destroyResponse->getTargetUrl());
            $this->assertDatabaseMissing('news_banners', ['id' => $banner->id]);
            Storage::disk('public')->assertMissing($updatedPath);
            $this->assertSame(
                1,
                AuditLog::where('table_name', 'news_banners')
                    ->where('record_id', $banner->id)
                    ->where('action', 'delete')
                    ->count()
            );
        } finally {
            DB::purge($connectionName);
            Config::set('database.default', $originalDefault);
            Config::set("database.connections.{$connectionName}", null);
        }
    }
}

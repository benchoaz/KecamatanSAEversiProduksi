<?php

namespace Tests\Unit;

use App\Models\Announcement;
use App\Models\AppProfile;
use App\Models\Desa;
use App\Models\ServiceNode;
use App\Models\ServiceRequirement;
use App\Services\ServiceTreeService;
use App\Support\ModelCache;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class ModelCacheSecurityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertFalse(config('cache.serializable_classes'));

        config([
            'cache.default' => 'array',
            'cache.stores.array.serialize' => true,
        ]);

        Cache::purge('array');
        Cache::flush();
    }

    public function test_raw_eloquent_model_in_cache_is_blocked_as_incomplete_class(): void
    {
        $profile = new AppProfile(['app_name' => 'Test']);
        Cache::put('raw_profile_test', $profile, 60);

        $retrieved = Cache::get('raw_profile_test');

        $this->assertInstanceOf(\__PHP_Incomplete_Class::class, $retrieved);
    }

    public function test_remember_model_forever_round_trips_encrypted_casts_and_accessors_as_pure_array(): void
    {
        $secret = 'sk-test-secret-value-123456';
        $menu = ['menu_1' => ['label' => 'Pengaduan', 'active' => true]];

        $model = new AppProfile;
        $model->fill([
            'app_name' => 'BesukSAE',
            'region_level' => 'kecamatan',
            'region_name' => 'Besuk',
            'is_ai_active' => true,
            'whatsapp_bot_menu' => $menu,
            'openai_api_key' => $secret,
        ]);
        $model->exists = true;

        $calls = 0;
        $first = ModelCache::rememberModelForever('test_app_profile', AppProfile::class, function () use (&$calls, $model) {
            $calls++;

            return $model;
        });

        $this->assertSame(1, $calls);
        $this->assertSame($secret, $first->openai_api_key);

        $rawPayload = Cache::get('test_app_profile');
        $this->assertIsArray($rawPayload);
        $this->assertPureScalarOrArray($rawPayload);
        $this->assertSame(1, $rawPayload['__model_cache']);
        $this->assertTrue($rawPayload['exists']);
        $this->assertNotSame($secret, $rawPayload['attributes']['openai_api_key']);
        $this->assertStringNotContainsString($secret, json_encode($rawPayload));

        $hydrated = ModelCache::rememberModelForever('test_app_profile', AppProfile::class, function () use (&$calls) {
            $calls++;

            return new AppProfile(['app_name' => 'ShouldNotRun']);
        });

        $this->assertSame(1, $calls);
        $this->assertInstanceOf(AppProfile::class, $hydrated);
        $this->assertTrue($hydrated->exists);
        $this->assertSame('BesukSAE', $hydrated->app_name);
        $this->assertSame('Kecamatan Besuk', $hydrated->full_region_name);
        $this->assertTrue($hydrated->is_ai_active);
        $this->assertSame($menu, $hydrated->whatsapp_bot_menu);
        $this->assertSame($secret, $hydrated->openai_api_key);
    }

    public function test_remember_model_caches_null_without_rerunning_resolver(): void
    {
        $calls = 0;

        $first = ModelCache::rememberModel('test_null_model', 60, AppProfile::class, function () use (&$calls) {
            $calls++;

            return null;
        });

        $second = ModelCache::rememberModel('test_null_model', 60, AppProfile::class, function () use (&$calls) {
            $calls++;

            return new AppProfile(['app_name' => 'ShouldNotRun']);
        });

        $this->assertNull($first);
        $this->assertNull($second);
        $this->assertSame(1, $calls);
        $this->assertPureScalarOrArray(Cache::get('test_null_model'));
    }

    public function test_remember_collection_round_trips_announcement_and_desa_collections(): void
    {
        $older = new Announcement;
        $older->forceFill([
            'id' => 1,
            'title' => 'Lama',
            'ticker_speed' => Announcement::SPEED_FAST,
            'is_active' => true,
            'updated_at' => Carbon::parse('2026-12-20 08:00:00'),
        ]);
        $older->exists = true;

        $latest = new Announcement;
        $latest->forceFill([
            'id' => 2,
            'title' => 'Terbaru',
            'ticker_speed' => Announcement::SPEED_NORMAL,
            'is_active' => true,
            'updated_at' => Carbon::parse('2026-12-26 10:00:00'),
        ]);
        $latest->exists = true;

        $announcementCalls = 0;
        ModelCache::rememberCollection('test_announcements', 300, Announcement::class, function () use (&$announcementCalls, $older, $latest) {
            $announcementCalls++;

            return new EloquentCollection([$older, $latest]);
        });

        $this->assertPureScalarOrArray(Cache::get('test_announcements'));

        $hydratedAnnouncements = ModelCache::rememberCollection('test_announcements', 300, Announcement::class, function () use (&$announcementCalls) {
            $announcementCalls++;

            return new EloquentCollection;
        });

        $this->assertSame(1, $announcementCalls);
        $this->assertInstanceOf(EloquentCollection::class, $hydratedAnnouncements);
        $this->assertCount(2, $hydratedAnnouncements);
        $this->assertSame(Announcement::SPEED_NORMAL, Announcement::resolveCollectionTickerSpeed($hydratedAnnouncements));

        $desaA = new Desa;
        $desaA->forceFill(['id' => 1, 'nama_desa' => 'Besuk', 'jumlah_penduduk' => 4500]);
        $desaA->exists = true;

        $desaB = new Desa;
        $desaB->forceFill(['id' => 2, 'nama_desa' => 'Bago', 'jumlah_penduduk' => 3200]);
        $desaB->exists = true;

        ModelCache::rememberCollection('test_desas', 900, Desa::class, fn () => new EloquentCollection([$desaA, $desaB]));
        $hydratedDesas = ModelCache::rememberCollection('test_desas', 900, Desa::class, fn () => new EloquentCollection);

        $this->assertInstanceOf(EloquentCollection::class, $hydratedDesas);
        $this->assertSame(7700, $hydratedDesas->sum('jumlah_penduduk'));
    }

    public function test_self_heals_legacy_incomplete_class_entries_for_model_and_collection(): void
    {
        Cache::put('legacy_model_key', new AppProfile(['app_name' => 'Legacy']), 60);
        $this->assertInstanceOf(\__PHP_Incomplete_Class::class, Cache::get('legacy_model_key'));

        $healedModel = ModelCache::rememberModel('legacy_model_key', 60, AppProfile::class, function () {
            $fresh = new AppProfile(['app_name' => 'FreshProfile']);
            $fresh->exists = true;

            return $fresh;
        });

        $this->assertInstanceOf(AppProfile::class, $healedModel);
        $this->assertSame('FreshProfile', $healedModel->app_name);
        $this->assertPureScalarOrArray(Cache::get('legacy_model_key'));

        Cache::put('legacy_collection_key', new EloquentCollection([new Desa(['nama_desa' => 'Old'])]), 60);
        $this->assertInstanceOf(\__PHP_Incomplete_Class::class, Cache::get('legacy_collection_key'));

        $healedCollection = ModelCache::rememberCollection('legacy_collection_key', 60, Desa::class, function () {
            $fresh = new Desa;
            $fresh->forceFill(['id' => 10, 'nama_desa' => 'NewDesa', 'jumlah_penduduk' => 1234]);
            $fresh->exists = true;

            return new EloquentCollection([$fresh]);
        });

        $this->assertInstanceOf(EloquentCollection::class, $healedCollection);
        $this->assertCount(1, $healedCollection);
        $this->assertSame('NewDesa', $healedCollection->first()->nama_desa);
        $this->assertPureScalarOrArray(Cache::get('legacy_collection_key'));
    }

    public function test_service_tree_service_round_trips_nested_relations_through_hardened_cache(): void
    {
        $req = new ServiceRequirement;
        $req->forceFill(['id' => 99, 'node_id' => 2, 'label' => 'Scan KTP', 'type' => 'file_upload', 'is_required' => true, 'urutan' => 0]);
        $req->exists = true;

        $child = new ServiceNode;
        $child->forceFill(['id' => 2, 'master_layanan_id' => 7, 'parent_id' => 1, 'name' => 'KTP Baru', 'depth' => 1, 'is_leaf' => true, 'is_active' => true, 'urutan' => 0]);
        $child->exists = true;
        $child->setRelation('allChildren', new EloquentCollection);
        $child->setRelation('requirements', new EloquentCollection([$req]));

        $root = new ServiceNode;
        $root->forceFill(['id' => 1, 'master_layanan_id' => 7, 'parent_id' => null, 'name' => 'Adminduk', 'depth' => 0, 'is_leaf' => false, 'is_active' => true, 'urutan' => 0]);
        $root->exists = true;
        $root->setRelation('allChildren', new EloquentCollection([$child]));

        $service = new ServiceTreeService;
        $payload = [
            '__service_tree_cache' => 1,
            'nodes' => $service->serializeTree(new EloquentCollection([$root])),
        ];

        $this->assertPureScalarOrArray($payload);
        Cache::put('service_tree_7', $payload, 300);

        $hydrated = $service->getTree(7);

        $this->assertInstanceOf(EloquentCollection::class, $hydrated);
        $this->assertCount(1, $hydrated);

        $hydratedRoot = $hydrated->first();
        $this->assertInstanceOf(ServiceNode::class, $hydratedRoot);
        $this->assertTrue($hydratedRoot->exists);
        $this->assertSame('Adminduk', $hydratedRoot->name);
        $this->assertTrue($hydratedRoot->relationLoaded('allChildren'));

        $hydratedChild = $hydratedRoot->allChildren->first();
        $this->assertInstanceOf(ServiceNode::class, $hydratedChild);
        $this->assertSame('KTP Baru', $hydratedChild->name);
        $this->assertTrue($hydratedChild->is_leaf);
        $this->assertTrue($hydratedChild->relationLoaded('requirements'));

        $hydratedReq = $hydratedChild->requirements->first();
        $this->assertInstanceOf(ServiceRequirement::class, $hydratedReq);
        $this->assertSame('Scan KTP', $hydratedReq->label);
        $this->assertTrue($hydratedReq->is_required);
    }

    private function assertPureScalarOrArray(mixed $value, string $path = 'root'): void
    {
        if (is_array($value)) {
            foreach ($value as $k => $v) {
                $this->assertPureScalarOrArray($v, "{$path}.{$k}");
            }

            return;
        }

        $this->assertTrue(
            $value === null || is_scalar($value),
            "Non-scalar value found in cached payload at [{$path}]: ".get_debug_type($value)
        );
    }
}

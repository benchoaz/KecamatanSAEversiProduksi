<?php

namespace Tests\Unit;

use App\Services\Geospatial\GeoJsonLayerService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Tests\TestCase;

class GeoJsonLayerServiceTest extends TestCase
{
    use RefreshDatabase;

    private GeoJsonLayerService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        if (! Schema::hasTable('desa')) {
            Schema::create('desa', function (Blueprint $table) {
                $table->id();
                $table->string('kode_desa', 20)->unique();
                $table->string('nama_desa', 100);
                $table->decimal('luas_wilayah', 8, 2)->default(0);
                $table->timestamps();
            });
        } elseif (! Schema::hasColumn('desa', 'luas_wilayah')) {
            Schema::table('desa', function (Blueprint $table) {
                $table->decimal('luas_wilayah', 8, 2)->default(0);
            });
        }

        $this->service = app(GeoJsonLayerService::class);
    }

    public function test_strips_4d_coordinates_to_2d_rounded_to_6_decimals(): void
    {
        $raw = json_encode([
            'type' => 'FeatureCollection',
            'features' => [
                [
                    'type' => 'Feature',
                    'properties' => ['KDEPUM' => '35.13.13.2001', 'NAMOBJ' => 'Bago', 'luaskm2' => 1.47],
                    'geometry' => [
                        'type' => 'Polygon',
                        'coordinates' => [[
                            [113.45123456789, -7.77123456789, 0, null],
                            [113.46123456789, -7.77123456789, 0, null],
                            [113.46123456789, -7.78123456789, 0, null],
                            [113.45123456789, -7.77123456789, 0, null],
                        ]],
                    ],
                ],
            ],
        ]);

        $result = $this->service->normalizeCollection('desa', [$raw]);
        $coords = $result['geojson']['features'][0]['geometry']['coordinates'][0];

        $this->assertCount(2, $coords[0]);
        $this->assertSame([113.451235, -7.771235], $coords[0]);
    }

    public function test_merges_duplicate_desa_exclave_polygons_into_multipolygon_and_sums_area(): void
    {
        DB::table('desa')->insert([
            'kode_desa' => '35.13.13.2004',
            'nama_desa' => 'Sindet Lami',
            'luas_wilayah' => 0,
        ]);

        $raw = json_encode([
            'type' => 'FeatureCollection',
            'features' => [
                [
                    'type' => 'Feature',
                    'properties' => [
                        'OBJECTID' => 331,
                        'KDEPUM' => '35.13.13.2004',
                        'NAMOBJ' => 'Sindetlami',
                        'luaskm2' => 1.02,
                        'Luashektar' => 102.40,
                    ],
                    'geometry' => [
                        'type' => 'Polygon',
                        'coordinates' => [[[113.45, -7.78], [113.46, -7.78], [113.46, -7.79], [113.45, -7.78]]],
                    ],
                ],
                [
                    'type' => 'Feature',
                    'properties' => [
                        'OBJECTID' => 332,
                        'KDEPUM' => '35.13.13.2004',
                        'NAMOBJ' => 'Sindetlami',
                        'luaskm2' => 1.86,
                        'Luashektar' => 186.03,
                    ],
                    'geometry' => [
                        'type' => 'Polygon',
                        'coordinates' => [[[113.47, -7.80], [113.48, -7.80], [113.48, -7.81], [113.47, -7.80]]],
                    ],
                ],
            ],
        ]);

        $result = $this->service->normalizeCollection('desa', [$raw]);

        $this->assertSame(1, $result['meta']['feature_count']);
        $this->assertSame(1, $result['meta']['merged_count']);
        $this->assertSame(1, $result['meta']['matched_desa_count']);

        $feature = $result['geojson']['features'][0];
        $this->assertSame('MultiPolygon', $feature['geometry']['type']);
        $this->assertCount(2, $feature['geometry']['coordinates']);
        $this->assertSame('Sindet Lami', $feature['properties']['nama_desa']);
        $this->assertSame('35.13.13.2004', $feature['properties']['kode_desa']);
        $this->assertSame(2.88, $feature['properties']['luaskm2']);
        $this->assertSame(288.43, $feature['properties']['Luashektar']);
    }

    public function test_normalizes_kecamatan_dissolve_artifact_properties(): void
    {
        $raw = json_encode([
            'type' => 'FeatureCollection',
            'features' => [
                [
                    'type' => 'Feature',
                    'properties' => [
                        'NAMOBJ' => 'Besukkidul',
                        'WADMKD' => 'DESA BESUKKIDUL',
                        'KDEPUM' => '35.13.13.2010',
                        'WADMKC' => 'KECAMATAN BESUK',
                        'T_KEC' => 'Kecamatan Besuk',
                        'KDCPUM' => '35.13.13',
                        'luaskm2' => 1.65,
                    ],
                    'geometry' => [
                        'type' => 'Polygon',
                        'coordinates' => [[[113.44, -7.75], [113.50, -7.75], [113.50, -7.84], [113.44, -7.75]]],
                    ],
                ],
            ],
        ]);

        $result = $this->service->normalizeCollection('kecamatan', [$raw]);
        $props = $result['geojson']['features'][0]['properties'];

        $this->assertSame('Kecamatan Besuk', $props['nm_kecamatan']);
        $this->assertSame('Kecamatan Besuk', $props['NM_KEC']);
        $this->assertSame('Kecamatan Besuk', $props['NAMOBJ']);
        $this->assertSame('35.13.13', $props['kd_kecamatan']);
        $this->assertArrayNotHasKey('WADMKD', $props);
        $this->assertArrayNotHasKey('KDEPUM', $props);
    }

    public function test_rejects_invalid_json_and_out_of_bounds_coordinates(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->normalizeCollection('desa', ['{invalid json']);
    }

    public function test_rejects_out_of_bounds_wgs84_coordinates(): void
    {
        $raw = json_encode([
            'type' => 'FeatureCollection',
            'features' => [
                [
                    'type' => 'Feature',
                    'properties' => ['name' => 'Bad'],
                    'geometry' => [
                        'type' => 'Point',
                        'coordinates' => [200.5, -95.0],
                    ],
                ],
            ],
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->service->normalizeCollection('poi', [$raw]);
    }

    public function test_sanitizes_html_and_strips_unsafe_map_url(): void
    {
        $raw = json_encode([
            'type' => 'FeatureCollection',
            'features' => [
                [
                    'type' => 'Feature',
                    'properties' => [
                        'name' => '<script>alert(1)</script>Kantor Kecamatan',
                        'map_url' => 'javascript:alert(1)',
                    ],
                    'geometry' => [
                        'type' => 'Point',
                        'coordinates' => [113.47, -7.78],
                    ],
                ],
            ],
        ]);

        $result = $this->service->normalizeCollection('poi', [$raw]);
        $props = $result['geojson']['features'][0]['properties'];

        $this->assertSame('alert(1)Kantor Kecamatan', $props['name']);
        $this->assertArrayNotHasKey('map_url', $props);
    }

    public function test_sync_desa_areas_updates_database_and_forgets_cache(): void
    {
        DB::table('desa')->insert([
            'kode_desa' => '35.13.13.2001',
            'nama_desa' => 'Bago',
            'luas_wilayah' => 0,
        ]);

        Cache::put('landing_statistik_desas', ['stale' => true], 900);

        $raw = json_encode([
            'type' => 'FeatureCollection',
            'features' => [
                [
                    'type' => 'Feature',
                    'properties' => ['KDEPUM' => '35.13.13.2001', 'NAMOBJ' => 'Bago', 'luaskm2' => 1.47],
                    'geometry' => [
                        'type' => 'Polygon',
                        'coordinates' => [[[113.45, -7.77], [113.46, -7.77], [113.46, -7.78], [113.45, -7.77]]],
                    ],
                ],
            ],
        ]);

        $stored = $this->service->processAndStore('desa', [$raw], true);

        $this->assertSame(1, $stored['sync_result']['updated']);
        $this->assertSame(1.47, $stored['sync_result']['total_luas_km2']);
        $this->assertDatabaseHas('desa', [
            'kode_desa' => '35.13.13.2001',
            'luas_wilayah' => 1.47,
        ]);
        $this->assertNull(Cache::get('landing_statistik_desas'));
    }

    public function test_reset_layer_removes_custom_storage_file_and_falls_back_to_default(): void
    {
        $raw = json_encode([
            'type' => 'FeatureCollection',
            'features' => [
                [
                    'type' => 'Feature',
                    'properties' => ['name' => 'Custom POI'],
                    'geometry' => ['type' => 'Point', 'coordinates' => [113.47, -7.78]],
                ],
            ],
        ]);

        $this->service->processAndStore('poi', [$raw]);
        $this->assertStringStartsWith('/storage/geo/layer_poi.geojson?v=', (string) $this->service->getLayerPublicUrl('poi'));

        $this->assertTrue($this->service->resetLayer('poi'));
        $this->assertStringStartsWith('/data/geo/layer_poi.geojson?v=', (string) $this->service->getLayerPublicUrl('poi'));
    }
}

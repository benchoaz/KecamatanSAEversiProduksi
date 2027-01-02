<?php

namespace Tests\Feature;

use App\Models\Desa;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class GeospasialWilayahTest extends TestCase
{
    use RefreshDatabase;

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
                $table->string('website')->nullable();
                $table->boolean('is_active')->default(true);
                $table->string('status', 30)->default('aktif');
                $table->timestamps();
            });
        } elseif (! Schema::hasColumn('desa', 'luas_wilayah')) {
            Schema::table('desa', function (Blueprint $table) {
                $table->decimal('luas_wilayah', 8, 2)->default(0);
            });
        }
    }

    private function createUserWithRole(string $roleName): User
    {
        $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);

        return User::create([
            'nama_lengkap' => "User {$roleName}",
            'username' => 'geo_test_'.Str::random(6),
            'password' => 'secret1234',
            'role_id' => $role->id,
            'status' => User::STATUS_AKTIF,
        ]);
    }

    public function test_geospasial_page_is_accessible_by_super_admin(): void
    {
        $superAdmin = $this->createUserWithRole('Super Admin');

        $this->actingAs($superAdmin)
            ->get(route('kecamatan.settings.geospasial'))
            ->assertOk()
            ->assertSee('Geospasial Wilayah');
    }

    public function test_geospasial_page_is_forbidden_for_operator_kecamatan(): void
    {
        $operator = $this->createUserWithRole('Operator Kecamatan');

        $this->actingAs($operator)
            ->get(route('kecamatan.settings.geospasial'))
            ->assertForbidden();
    }

    public function test_super_admin_can_upload_multiple_desa_files_and_sync_areas(): void
    {
        $superAdmin = $this->createUserWithRole('Super Admin');

        Desa::create(['kode_desa' => '35.13.13.2001', 'nama_desa' => 'Bago', 'luas_wilayah' => 0]);
        Desa::create(['kode_desa' => '35.13.13.2002', 'nama_desa' => 'Kecik', 'luas_wilayah' => 0]);

        $file1 = UploadedFile::fake()->createWithContent('DESA_BAGO.json', json_encode([
            'type' => 'FeatureCollection',
            'features' => [[
                'type' => 'Feature',
                'properties' => ['KDEPUM' => '35.13.13.2001', 'NAMOBJ' => 'Bago', 'luaskm2' => 1.47],
                'geometry' => ['type' => 'Polygon', 'coordinates' => [[[113.45, -7.77, 0, null], [113.46, -7.77, 0, null], [113.46, -7.78, 0, null], [113.45, -7.77, 0, null]]]],
            ]],
        ]));

        $file2 = UploadedFile::fake()->createWithContent('DESA_KECIK.geojson', json_encode([
            'type' => 'FeatureCollection',
            'features' => [[
                'type' => 'Feature',
                'properties' => ['KDEPUM' => '35.13.13.2002', 'NAMOBJ' => 'Kecik', 'luaskm2' => 1.70],
                'geometry' => ['type' => 'Polygon', 'coordinates' => [[[113.46, -7.77, 0, null], [113.47, -7.77, 0, null], [113.47, -7.78, 0, null], [113.46, -7.77, 0, null]]]],
            ]],
        ]));

        $response = $this->actingAs($superAdmin)->post(route('kecamatan.settings.geospasial.upload'), [
            'type' => 'desa',
            'geojson_files' => [$file1, $file2],
            'sync_luas_desa' => '1',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        Storage::disk('public')->assertExists('geo/layer_desa.geojson');
        $this->assertDatabaseHas('desa', ['kode_desa' => '35.13.13.2001', 'luas_wilayah' => 1.47]);
        $this->assertDatabaseHas('desa', ['kode_desa' => '35.13.13.2002', 'luas_wilayah' => 1.70]);
    }

    public function test_invalid_geojson_upload_returns_validation_error(): void
    {
        $superAdmin = $this->createUserWithRole('Super Admin');

        $badFile = UploadedFile::fake()->createWithContent('broken.geojson', 'not-valid-json');

        $response = $this->actingAs($superAdmin)
            ->from(route('kecamatan.settings.geospasial'))
            ->post(route('kecamatan.settings.geospasial.upload'), [
                'type' => 'desa',
                'geojson_files' => [$badFile],
            ]);

        $response->assertRedirect(route('kecamatan.settings.geospasial'));
        $response->assertSessionHasErrors('geojson_file');
    }

    public function test_sync_areas_and_reset_layer_endpoints(): void
    {
        $superAdmin = $this->createUserWithRole('Super Admin');

        Desa::create(['kode_desa' => '35.13.13.2001', 'nama_desa' => 'Bago', 'luas_wilayah' => 0]);

        $payload = json_encode([
            'type' => 'FeatureCollection',
            'features' => [[
                'type' => 'Feature',
                'properties' => ['KDEPUM' => '35.13.13.2001', 'NAMOBJ' => 'Bago', 'luaskm2' => 1.47],
                'geometry' => ['type' => 'Polygon', 'coordinates' => [[[113.45, -7.77], [113.46, -7.77], [113.46, -7.78], [113.45, -7.77]]]],
            ]],
        ]);
        Storage::disk('public')->put('geo/layer_desa.geojson', $payload);

        $this->actingAs($superAdmin)
            ->post(route('kecamatan.settings.geospasial.sync-areas'))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('desa', ['kode_desa' => '35.13.13.2001', 'luas_wilayah' => 1.47]);

        $this->actingAs($superAdmin)
            ->delete(route('kecamatan.settings.geospasial.destroy', 'desa'))
            ->assertRedirect()
            ->assertSessionHas('success');

        Storage::disk('public')->assertMissing('geo/layer_desa.geojson');
    }

    public function test_baseline_geojson_assets_are_normalized_and_complete(): void
    {
        $kecPath = public_path('data/geo/layer_kecamatan.geojson');
        $desaPath = public_path('data/geo/layer_desa.geojson');

        $this->assertFileExists($kecPath);
        $this->assertFileExists($desaPath);

        $kec = json_decode((string) file_get_contents($kecPath), true);
        $this->assertSame('FeatureCollection', $kec['type']);
        $this->assertCount(1, $kec['features']);
        $this->assertSame('Kecamatan Besuk', $kec['features'][0]['properties']['nm_kecamatan']);
        $this->assertCount(2, $kec['features'][0]['geometry']['coordinates'][0][0]);

        $desa = json_decode((string) file_get_contents($desaPath), true);
        $this->assertSame('FeatureCollection', $desa['type']);
        $this->assertCount(17, $desa['features']);

        $totalArea = 0.0;
        $sindetlami = null;
        foreach ($desa['features'] as $feature) {
            $totalArea += (float) ($feature['properties']['luaskm2'] ?? 0);
            if (($feature['properties']['kode_desa'] ?? '') === '35.13.13.2004') {
                $sindetlami = $feature;
            }
            $samplePos = $feature['geometry']['type'] === 'MultiPolygon'
                ? $feature['geometry']['coordinates'][0][0][0]
                : $feature['geometry']['coordinates'][0][0];
            $this->assertCount(2, $samplePos);
        }

        $this->assertNotNull($sindetlami);
        $this->assertSame('MultiPolygon', $sindetlami['geometry']['type']);
        $this->assertSame(2.88, (float) $sindetlami['properties']['luaskm2']);
        $this->assertEqualsWithDelta(36.80, $totalArea, 0.01);

        $poiPath = public_path('data/geo/layer_poi.geojson');
        $this->assertFileExists($poiPath);
        $poi = json_decode((string) file_get_contents($poiPath), true);
        $this->assertSame('FeatureCollection', $poi['type']);
        $this->assertSame('Point', $poi['features'][0]['geometry']['type']);
        $this->assertSame([113.476503, -7.780611], $poi['features'][0]['geometry']['coordinates']);
    }

    public function test_populate_desa_luas_wilayah_migration_sets_36_80_km2_total(): void
    {
        $villages = [
            '35.13.13.2001' => 'Bago',
            '35.13.13.2002' => 'Kecik',
            '35.13.13.2003' => 'Alas Nyiur',
            '35.13.13.2004' => 'Sindet Lami',
            '35.13.13.2005' => 'Jambangan',
            '35.13.13.2006' => 'Klampokan',
            '35.13.13.2007' => 'Matekan',
            '35.13.13.2008' => 'Krampilan',
            '35.13.13.2009' => 'Besuk Agung',
            '35.13.13.2010' => 'Besuk Kidul',
            '35.13.13.2011' => 'Sumur Dalam',
            '35.13.13.2012' => 'Sindet Anyar',
            '35.13.13.2013' => 'Randu Jalak',
            '35.13.13.2014' => 'Alas Tengah',
            '35.13.13.2015' => 'Alas Kandang',
            '35.13.13.2016' => 'Alas Sumur Lor',
            '35.13.13.2017' => 'Sumberan',
        ];

        foreach ($villages as $code => $name) {
            DB::table('desa')->insert([
                'kode_desa' => $code,
                'nama_desa' => $name,
                'luas_wilayah' => 0,
            ]);
        }

        $migration = require database_path('migrations/2027_01_01_120000_populate_desa_luas_wilayah_km2.php');
        $migration->up();

        $total = (float) DB::table('desa')->sum('luas_wilayah');
        $this->assertEqualsWithDelta(36.80, $total, 0.01);
        $this->assertSame(2.88, (float) DB::table('desa')->where('kode_desa', '35.13.13.2004')->value('luas_wilayah'));
    }
}

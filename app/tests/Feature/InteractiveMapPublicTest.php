<?php

namespace Tests\Feature;

use App\Models\Desa;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class InteractiveMapPublicTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        if (! Schema::hasTable('desa')) {
            Schema::create('desa', function (Blueprint $table) {
                $table->id();
                $table->string('kode_desa', 20)->unique();
                $table->string('nama_desa', 100);
                $table->integer('jumlah_penduduk')->default(0);
                $table->integer('jumlah_laki_laki')->default(0);
                $table->integer('jumlah_perempuan')->default(0);
                $table->integer('jumlah_kk')->default(0);
                $table->decimal('luas_wilayah', 8, 2)->default(0);
                $table->decimal('latitude', 10, 7)->nullable();
                $table->decimal('longitude', 10, 7)->nullable();
                $table->string('website')->nullable();
                $table->string('website_url')->nullable();
                $table->string('tatadesa_domain')->nullable();
                $table->json('stat_pendidikan')->nullable();
                $table->json('stat_pekerjaan')->nullable();
                $table->json('stat_agama')->nullable();
                $table->json('stat_kesehatan')->nullable();
                $table->json('stat_desil')->nullable();
                $table->boolean('is_active')->default(true);
                $table->string('status', 30)->default('aktif');
                $table->timestamps();
            });
        } else {
            Schema::table('desa', function (Blueprint $table) {
                if (! Schema::hasColumn('desa', 'luas_wilayah')) {
                    $table->decimal('luas_wilayah', 8, 2)->default(0);
                }
                if (! Schema::hasColumn('desa', 'website_url')) {
                    $table->string('website_url')->nullable();
                }
                if (! Schema::hasColumn('desa', 'tatadesa_domain')) {
                    $table->string('tatadesa_domain')->nullable();
                }
                if (! Schema::hasColumn('desa', 'stat_desil')) {
                    $table->json('stat_desil')->nullable();
                }
                if (! Schema::hasColumn('desa', 'stat_kesehatan')) {
                    $table->json('stat_kesehatan')->nullable();
                }
                if (! Schema::hasColumn('desa', 'stat_agama')) {
                    $table->json('stat_agama')->nullable();
                }
                if (! Schema::hasColumn('desa', 'stat_pendidikan')) {
                    $table->json('stat_pendidikan')->nullable();
                }
                if (! Schema::hasColumn('desa', 'stat_pekerjaan')) {
                    $table->json('stat_pekerjaan')->nullable();
                }
            });
        }

        Desa::create([
            'kode_desa' => '35.13.13.2001',
            'nama_desa' => 'Desa Satu',
            'jumlah_penduduk' => 3200,
            'jumlah_laki_laki' => 1580,
            'jumlah_perempuan' => 1620,
            'jumlah_kk' => 1000,
            'luas_wilayah' => 2.50,
            'latitude' => -7.781,
            'longitude' => 113.471,
            'website' => 'https://desasatu.example.test',
            'stat_agama' => [['nama' => 'Islam', 'jumlah' => 3200]],
            'stat_pendidikan' => [['nama' => 'SLTA', 'jumlah' => 800]],
            'stat_kesehatan' => ['totalStunting' => 4, 'totalGiziNormal' => 120, 'totalGiziBuruk' => 1, 'totalTerdaftar' => 125],
            'stat_desil' => ['yearlyTrend' => [['tahun' => 2025, 'desil1' => 210, 'total' => 900]], 'totalKpm' => 210],
        ]);

        Desa::create([
            'kode_desa' => '35.13.13.2002',
            'nama_desa' => 'Desa Dua',
            'jumlah_penduduk' => 1800,
            'jumlah_laki_laki' => 900,
            'jumlah_perempuan' => 900,
            'jumlah_kk' => 600,
            'luas_wilayah' => 3.00,
            'latitude' => -7.791,
            'longitude' => 113.481,
            'website' => null,
            'website_url' => 'desadua.example.test',
            'tatadesa_domain' => 'desadua-fallback.example.test',
            'stat_agama' => [['nama' => 'Islam', 'jumlah' => 1800]],
            'stat_pendidikan' => [['nama' => 'SLTP', 'jumlah' => 400]],
            'stat_kesehatan' => ['totalStunting' => 2, 'totalGiziNormal' => 90, 'totalGiziBuruk' => 0, 'totalTerdaftar' => 92],
            'stat_desil' => ['yearlyTrend' => [['tahun' => 2025, 'desil1' => 180, 'total' => 550]], 'totalKpm' => 180],
        ]);
    }

    public function test_statistik_page_renders_interactive_map_component_and_table_sync(): void
    {
        $response = $this->get(route('landing.statistik.index'));

        $response->assertOk()
            ->assertSee('data-interactive-map-root', false)
            ->assertSee('id="statistikInteractiveMap-data"', false)
            ->assertSee('public-interactive-map.js?v=20270101.3', false)
            ->assertSee('public-interactive-map.css?v=20270101.3', false)
            ->assertSee('data-map-desa-row', false)
            ->assertSee('data-desa-kode="35.13.13.2001"', false)
            ->assertSee('"default_metric":"kepadatan"', false)
            ->assertSee('https://desadua.example.test', false)
            ->assertSee('<span>Portal</span>', false)
            ->assertSee('35.13.13.2001', false)
            ->assertSee('35.13.13.2002', false);
    }

    public function test_kesejahteraan_page_uses_rasio_desil1_as_default_metric(): void
    {
        $response = $this->get(route('landing.statistik.kesejahteraan'));

        $response->assertOk()
            ->assertSee('data-interactive-map-root', false)
            ->assertSee('"default_metric":"rasio_desil1"', false)
            ->assertSee('data-map-jump-kode="35.13.13.2001"', false);
    }

    public function test_kesehatan_page_renders_table_sync_markers(): void
    {
        $response = $this->get(route('landing.statistik.kesehatan'));

        $response->assertOk()
            ->assertSee('data-interactive-map-root', false)
            ->assertSee('data-map-desa-row', false)
            ->assertSee('"default_metric":"penduduk"', false);
    }
}

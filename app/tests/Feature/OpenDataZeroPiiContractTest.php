<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\OpenDataController;
use Illuminate\Support\Facades\Cache;
use ReflectionMethod;
use Tests\TestCase;

class OpenDataZeroPiiContractTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        Cache::put('open_api:app_profile', [
            'base_url' => 'https://kecamatanbesuk.web.id',
            'region_name' => 'Kecamatan Besuk',
        ], 600);
    }

    public function test_open_data_umkm_and_desa_endpoints_follow_spbe_satu_data_contract(): void
    {
        $umkmCacheKey = 'open_api:umkm:'.md5('|all|12|1');
        Cache::put($umkmCacheKey, [
            'items' => [
                [
                    'id' => 10,
                    'jenis' => 'umkm',
                    'nama_usaha' => 'Kopi Besuk Lestari',
                    'produk_jasa' => 'Kopi Robusta Bubuk',
                    'alamat' => 'Desa Besuk Agung',
                    'kontak_wa_masked' => '0812xxxx789',
                    'tautan_portal' => 'https://kecamatanbesuk.web.id/umkm',
                ],
            ],
            'pagination' => [
                'current_page' => 1,
                'per_page' => 12,
                'total' => 1,
                'last_page' => 1,
            ],
        ], 300);

        Cache::put('open_api:desa', [
            [
                'id' => 1,
                'kode_desa' => '35.13.13.2001',
                'nama_desa' => 'Besuk Agung',
                'kecamatan' => 'Besuk',
                'kabupaten' => 'Probolinggo',
                'website_url' => 'https://besukagung.desa.id',
            ],
        ], 300);

        $umkmResp = $this->getJson('/api/v1/open/umkm');
        $umkmResp->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta.standard', 'SPBE / Satu Data Indonesia (JSON)')
            ->assertJsonPath('meta.version', '1.0')
            ->assertJsonPath('data.0.kontak_wa_masked', '0812xxxx789')
            ->assertJsonMissingPath('data.0.tautan_wa');

        $this->assertStringNotContainsString('wa.me/', (string) $umkmResp->getContent());

        $desaResp = $this->getJson('/api/v1/open/desa');
        $desaResp->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta.count', 1)
            ->assertJsonPath('data.0.kode_desa', '35.13.13.2001');
    }

    public function test_phone_masking_never_leaks_raw_local_phone_and_wa_link_helper_is_removed(): void
    {
        $ctrl = new OpenDataController;

        $maskMethod = new ReflectionMethod(OpenDataController::class, 'maskPhone');

        $rawPhone = '0812-3456-7890';
        $masked = $maskMethod->invoke($ctrl, $rawPhone);

        $this->assertSame('0812xxxx890', $masked);
        $this->assertStringNotContainsString('34567', (string) $masked);
        $this->assertNull($maskMethod->invoke($ctrl, null));
        $this->assertFalse(method_exists($ctrl, 'waLink'));
    }
}

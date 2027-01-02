<?php

namespace Tests\Unit;

use App\Models\AppProfile;
use App\Services\ApplicationProfileService;
use App\Services\Geospatial\MapDatasetService;
use Tests\TestCase;

class MapDatasetServiceTest extends TestCase
{
    public function test_builds_normalized_payload_with_ranks_highlights_and_zero_area_safety(): void
    {
        $service = app(MapDatasetService::class);

        $desas = collect([
            (object) [
                'id' => 1,
                'kode_desa' => '35.99.01.2001',
                'nama_desa' => 'Alpha',
                'website' => 'https://alpha.example.test',
                'latitude' => -7.75,
                'longitude' => 113.45,
                'jumlah_penduduk' => 4000,
                'jumlah_kk' => 1000,
                'jumlah_laki_laki' => 1950,
                'jumlah_perempuan' => 2050,
                'luas_wilayah' => 2.00,
                'stat_desil' => [
                    'totalDesil1' => 999,
                    'yearlyTrend' => [
                        ['tahun' => 2024, 'desil1' => 250],
                        ['tahun' => 2025, 'desil1' => 200],
                    ],
                ],
                'stat_kesehatan' => ['totalStunting' => 5],
            ],
            (object) [
                'id' => 2,
                'kode_desa' => '35.99.01.2002',
                'nama_desa' => 'Beta',
                'website' => 'javascript:alert(1)',
                'latitude' => -7.76,
                'longitude' => 113.46,
                'jumlah_penduduk' => 2000,
                'jumlah_kk' => 500,
                'jumlah_laki_laki' => 1000,
                'jumlah_perempuan' => 1000,
                'luas_wilayah' => 4.00,
                'stat_desil' => json_encode([
                    'yearlyTrend' => [
                        ['tahun' => 2025, 'desil1' => 250],
                    ],
                ]),
                'stat_kesehatan' => json_encode(['totalStunting' => 12]),
            ],
            (object) [
                'id' => 3,
                'kode_desa' => '35.99.01.2003',
                'nama_desa' => 'Gamma',
                'website' => null,
                'latitude' => null,
                'longitude' => null,
                'jumlah_penduduk' => 500,
                'jumlah_kk' => 0,
                'jumlah_laki_laki' => 250,
                'jumlah_perempuan' => 250,
                'luas_wilayah' => 0.00,
                'stat_desil' => ['avgDesil1' => 30],
                'stat_kesehatan' => null,
            ],
        ]);

        $payload = $service->buildPublicPayload($desas, 'invalid_metric');

        $this->assertSame('kepadatan', $payload['config']['default_metric']);
        $this->assertSame(3, $payload['summary']['total_villages']);
        $this->assertSame(6500, $payload['summary']['total_penduduk']);
        $this->assertSame(1500, $payload['summary']['total_kk']);
        $this->assertSame(6.0, $payload['summary']['total_luas_km2']);
        $this->assertSame(480, $payload['summary']['total_desil1']);
        $this->assertSame(32.0, $payload['summary']['avg_rasio_desil1']);
        $this->assertSame(17, $payload['summary']['total_stunting']);

        $byCode = collect($payload['villages'])->keyBy('kode_desa');

        $alpha = $byCode['35.99.01.2001'];
        $this->assertSame('https://alpha.example.test', $alpha['website']);
        $this->assertSame(2000, $alpha['kepadatan']);
        $this->assertSame(200, $alpha['desil1']);
        $this->assertSame(2025, $alpha['desil_year']);
        $this->assertSame(20.0, $alpha['rasio_desil1']);
        $this->assertSame(1, $alpha['ranks']['penduduk']);
        $this->assertSame(1, $alpha['ranks']['kepadatan']);

        $beta = $byCode['35.99.01.2002'];
        $this->assertNull($beta['website']);
        $this->assertSame(500, $beta['kepadatan']);
        $this->assertSame(250, $beta['desil1']);
        $this->assertSame(50.0, $beta['rasio_desil1']);
        $this->assertSame(1, $beta['ranks']['luas_wilayah']);
        $this->assertSame(1, $beta['ranks']['rasio_desil1']);
        $this->assertSame(1, $beta['ranks']['stunting']);

        $gamma = $byCode['35.99.01.2003'];
        $this->assertSame(0, $gamma['kepadatan']);
        $this->assertSame(0.0, $gamma['rasio_desil1']);
        $this->assertSame(30, $gamma['desil1']);

        $highlights = collect($payload['highlights'])->keyBy('key');
        $this->assertSame('35.99.01.2001', $highlights['terpadat']['kode_desa']);
        $this->assertSame('35.99.01.2002', $highlights['terluas']['kode_desa']);
        $this->assertSame('35.99.01.2001', $highlights['penduduk']['kode_desa']);
        $this->assertSame('35.99.01.2002', $highlights['desil1']['kode_desa']);
    }

    public function test_extract_desil1_count_prefers_latest_year(): void
    {
        $stat = [
            'totalDesil1' => 800,
            'yearlyTrend' => [
                ['tahun' => 2023, 'desil1' => 300],
                ['tahun' => 2025, 'desil1' => 175],
                ['tahun' => 2024, 'desil1' => 220],
            ],
        ];

        $this->assertSame(175, MapDatasetService::extractDesil1Count($stat));
        $this->assertSame(0, MapDatasetService::extractDesil1Count(null));
        $this->assertSame(0, MapDatasetService::extractDesil1Count('not-json'));
    }

    public function test_resolve_village_website_priority_normalization_and_security(): void
    {
        $this->assertSame(
            'https://primary.example.test',
            MapDatasetService::resolveVillageWebsite((object) [
                'website' => 'https://primary.example.test',
                'website_url' => 'secondary.example.test',
                'tatadesa_domain' => 'tertiary.example.test',
            ])
        );

        $this->assertSame(
            'https://secondary.example.test',
            MapDatasetService::resolveVillageWebsite((object) [
                'website' => null,
                'website_url' => 'secondary.example.test',
                'tatadesa_domain' => 'tertiary.example.test',
            ])
        );

        $this->assertSame(
            'https://www.desa-uji.example.test/profil',
            MapDatasetService::sanitizeHttpUrl('  www.desa-uji.example.test/profil  ')
        );

        $this->assertSame(
            'https://tertiary.example.test',
            MapDatasetService::resolveVillageWebsite((object) [
                'website' => 'javascript:alert(1)',
                'website_url' => 'data:text/html,hi',
                'tatadesa_domain' => 'tertiary.example.test',
            ])
        );

        $unsafeInputs = [
            null,
            '',
            '   ',
            'javascript:alert(1)',
            'data:text/html,<script>alert(1)</script>',
            '//evil.example.test',
            'ftp://example.test',
            'not a url',
            'localhost',
            'https://user:pass@example.test',
        ];

        foreach ($unsafeInputs as $unsafe) {
            $this->assertNull(MapDatasetService::sanitizeHttpUrl($unsafe), 'Expected null for: '.var_export($unsafe, true));
        }
    }

    public function test_config_center_and_office_pin_respect_profile_coordinates_and_defaults(): void
    {
        $service = app(MapDatasetService::class);
        $originalService = app(ApplicationProfileService::class);

        try {
            $defaultStub = $this->createMock(ApplicationProfileService::class);
            $defaultStub->method('getProfile')->willReturn(new AppProfile([
                'region_name' => 'Wilayah Uji',
                'region_level' => 'kecamatan',
            ]));
            $this->app->instance(ApplicationProfileService::class, $defaultStub);

            $defaultPayload = $service->buildPublicPayload(collect());
            $this->assertSame(
                [AppProfile::DEFAULT_MAP_LATITUDE, AppProfile::DEFAULT_MAP_LONGITUDE],
                $defaultPayload['config']['center']
            );
            $this->assertFalse($defaultPayload['config']['office_pin']['from_profile']);
            $this->assertSame(AppProfile::DEFAULT_MAP_LATITUDE, $defaultPayload['config']['office_pin']['lat']);
            $this->assertSame(AppProfile::DEFAULT_MAP_LONGITUDE, $defaultPayload['config']['office_pin']['lng']);

            $customStub = $this->createMock(ApplicationProfileService::class);
            $customStub->method('getProfile')->willReturn(new AppProfile([
                'region_name' => 'Wilayah Uji',
                'region_level' => 'kecamatan',
                'map_latitude' => -7.7812345,
                'map_longitude' => 113.4798765,
            ]));
            $this->app->instance(ApplicationProfileService::class, $customStub);

            $customPayload = $service->buildPublicPayload(collect());
            $this->assertSame([-7.7812345, 113.4798765], $customPayload['config']['center']);
            $this->assertTrue($customPayload['config']['office_pin']['from_profile']);
            $this->assertSame(-7.7812345, $customPayload['config']['office_pin']['lat']);
            $this->assertSame(113.4798765, $customPayload['config']['office_pin']['lng']);
            $this->assertStringContainsString('-7.7812345,113.4798765', $customPayload['config']['office_pin']['map_url']);
        } finally {
            $this->app->instance(ApplicationProfileService::class, $originalService);
        }
    }
}

<?php

namespace Tests\Feature;

use App\Models\AppProfile;
use App\Models\WahaN8nSetting;
use App\Services\Weather\CapPolygonVerifier;
use App\Services\Weather\OpenMeteoClient;
use App\Services\WeatherBroadcastService;
use App\Services\WeatherService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class WeatherValidationAndOpenMeteoTest extends TestCase
{
    private string $originalDefault;

    private string $conn = 'sqlite_weather_validation';

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2027, 1, 1, 17, 0, 0, 'Asia/Jakarta'));
        Cache::flush();

        $this->originalDefault = (string) Config::get('database.default');
        Config::set("database.connections.{$this->conn}", ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        Config::set('database.default', $this->conn);
        DB::purge($this->conn);

        Schema::create('app_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('app_name')->nullable();
            $table->string('region_name')->nullable();
            $table->string('region_level')->nullable();
            $table->string('bmkg_adm4_code')->nullable();
            $table->decimal('map_latitude', 10, 8)->nullable();
            $table->decimal('map_longitude', 11, 8)->nullable();
            $table->string('ai_bot_name')->nullable();
            $table->timestamps();
        });

        Schema::create('waha_n8n_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_weather_alert_enabled')->default(true);
            $table->string('weather_alert_scope')->default('kecamatan');
            $table->string('weather_alert_min_severity')->default('Moderate');
            $table->timestamps();
        });

        Schema::create('bmkg_alert_logs', function (Blueprint $table) {
            $table->id();
            $table->string('source_type')->default('nowcast');
            $table->string('alert_guid')->nullable();
            $table->string('content_hash')->nullable();
            $table->string('severity')->nullable();
            $table->string('headline')->nullable();
            $table->string('area_matched')->nullable();
            $table->timestamp('effective_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->json('raw_payload')->nullable();
            $table->string('broadcast_status')->default('pending');
            $table->unsignedInteger('sent_groups_count')->default(0);
            $table->unsignedInteger('failed_groups_count')->default(0);
            $table->timestamps();
        });

        Schema::create('ai_global_memories', function (Blueprint $table) {
            $table->id();
            $table->string('topic_key')->nullable();
            $table->text('content')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        AppProfile::create([
            'app_name' => 'BesukSAE',
            'region_name' => 'Kecamatan Besuk',
            'region_level' => 'kecamatan',
            'bmkg_adm4_code' => '35.13.13.2012',
            'map_latitude' => -7.7926,
            'map_longitude' => 113.4948,
            'ai_bot_name' => 'SAPA BESUK',
        ]);

        WahaN8nSetting::create([
            'is_weather_alert_enabled' => true,
            'weather_alert_scope' => 'kecamatan',
            'weather_alert_min_severity' => 'Moderate',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Config::set('database.default', $this->originalDefault);
        DB::purge($this->conn);
        parent::tearDown();
    }

    public function test_cap_polygon_verifier_detects_inside_and_outside_points(): void
    {
        $verifier = new CapPolygonVerifier;
        $xml = simplexml_load_string(<<<'XML'
<info>
  <area>
    <areaDesc>Jawa Timur</areaDesc>
    <polygon>-7.85,113.44 -7.74,113.44 -7.74,113.52 -7.85,113.52 -7.85,113.44</polygon>
  </area>
</info>
XML);

        $polygons = $verifier->extractPolygons($xml);
        $this->assertCount(1, $polygons);
        $this->assertTrue($verifier->matchesAnyPolygon(-7.7926, 113.4948, $polygons));
        $this->assertFalse($verifier->matchesAnyPolygon(-7.2575, 112.7521, $polygons));
    }

    public function test_check_bmkg_alerts_accepts_when_text_and_cap_polygon_match(): void
    {
        $this->fakeBmkgFeed(
            'Hujan lebat di Jawa Timur khususnya BESUK, KRAKSAAN.',
            '<polygon>-7.85,113.44 -7.74,113.44 -7.74,113.52 -7.85,113.52 -7.85,113.44</polygon>'
        );

        $result = app(WeatherService::class)->checkBmkgAlerts('kecamatan', 'Moderate');

        $this->assertTrue($result['success']);
        $this->assertCount(1, $result['alerts']);
        $this->assertTrue($result['alerts'][0]['polygon_verified']);
        $this->assertSame(1, $result['alerts'][0]['polygon_count']);
        $this->assertArrayNotHasKey('polygons', $result['alerts'][0]);
    }

    public function test_check_bmkg_alerts_rejects_namesake_kecamatan_outside_cap_polygon(): void
    {
        // Polygon covers Surabaya area, NOT Besuk Probolinggo
        $this->fakeBmkgFeed(
            'Hujan lebat di Jawa Timur khususnya BESUK, SURABAYA.',
            '<polygon>-7.30,112.65 -7.20,112.65 -7.20,112.80 -7.30,112.80 -7.30,112.65</polygon>'
        );

        $result = app(WeatherService::class)->checkBmkgAlerts('kecamatan', 'Moderate');

        $this->assertTrue($result['success']);
        $this->assertCount(0, $result['alerts']);
    }

    public function test_check_bmkg_alerts_does_not_match_besuki_substring(): void
    {
        $this->fakeBmkgFeed(
            'Hujan lebat di Jawa Timur khususnya BESUKI, SITUBONDO.',
            '<polygon>-7.85,113.44 -7.74,113.44 -7.74,113.52 -7.85,113.52 -7.85,113.44</polygon>'
        );

        $result = app(WeatherService::class)->checkBmkgAlerts('kecamatan', 'Moderate');

        $this->assertTrue($result['success']);
        $this->assertCount(0, $result['alerts']);
    }

    public function test_check_bmkg_alerts_falls_back_to_text_when_cap_has_no_polygons(): void
    {
        $this->fakeBmkgFeed(
            'Hujan lebat di Jawa Timur khususnya BESUK, PAITON.',
            ''
        );

        $result = app(WeatherService::class)->checkBmkgAlerts('kecamatan', 'Moderate');

        $this->assertTrue($result['success']);
        $this->assertCount(1, $result['alerts']);
        $this->assertNull($result['alerts'][0]['polygon_verified']);
        $this->assertSame(0, $result['alerts'][0]['polygon_count']);
    }

    public function test_get_forecast_falls_back_to_open_meteo_when_bmkg_fails(): void
    {
        Http::fake([
            'https://api.bmkg.go.id/*' => Http::response(['error' => 'down'], 500),
            'https://api.open-meteo.com/*' => Http::response($this->sampleOpenMeteoPayload(), 200),
        ]);

        $forecast = app(WeatherService::class)->getForecast('35.13.13.2012', true);

        $this->assertTrue($forecast['success']);
        $this->assertTrue($forecast['is_fallback']);
        $this->assertSame('Gerimis Sedang', $forecast['current']);
        $this->assertStringContainsString(OpenMeteoClient::SOURCE_ATTRIBUTION, $forecast['source_attribution']);
    }

    public function test_format_alert_message_includes_open_meteo_cross_check_and_bmkg_attribution(): void
    {
        Http::fake([
            'https://api.open-meteo.com/*' => Http::response($this->sampleOpenMeteoPayload(), 200),
        ]);

        $alert = [
            'title' => 'Hujan Lebat disertai Petir di Jawa Timur',
            'severity' => 'Moderate',
            'area_matched' => 'Kec. Besuk, Kab. Probolinggo',
            'effective_at' => '2027-01-01T16:45:00+07:00',
            'expires_at' => '2027-01-01T18:30:00+07:00',
            'description' => 'Hujan lebat disertai petir berpotensi terjadi di sebagian wilayah Jawa Timur.',
            'instruction' => '',
            'link' => 'https://www.bmkg.go.id/alerts/nowcast/id/CJT_TEST.xml',
        ];

        $region = [
            'kecamatan' => 'Besuk',
            'kabupaten' => 'Probolinggo',
            'provinsi' => 'Jawa Timur',
        ];

        $message = app(WeatherBroadcastService::class)->formatAlertMessage($alert, $region);

        $this->assertStringContainsString('Pembanding Curah Hujan (Open-Meteo/ECMWF):', $message);
        $this->assertStringContainsString('Peluang 94%', $message);
        $this->assertStringContainsString('3.1 mm/jam', $message);
        $this->assertStringContainsString('Sumber Resmi: BMKG (Badan Meteorologi, Klimatologi, dan Geofisika)', $message);
        $this->assertStringNotContainsString('**', $message);
    }

    private function fakeBmkgFeed(string $description, string $polygonXml): void
    {
        $rss = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<rss version="2.0">
  <channel>
    <item>
      <title>Hujan Lebat disertai Petir di Jawa Timur</title>
      <link>https://www.bmkg.go.id/alerts/nowcast/id/CJT_TEST_alert.xml</link>
      <description>{$description}</description>
      <guid>test-guid-001</guid>
      <pubDate>Fri, 01 Jan 2027 16:45:00 +0700</pubDate>
    </item>
  </channel>
</rss>
XML;

        $cap = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<alert>
  <info>
    <language>id</language>
    <event>Hujan Lebat dan Petir</event>
    <urgency>Immediate</urgency>
    <severity>Moderate</severity>
    <certainty>Observed</certainty>
    <effective>2027-01-01T16:45:00+07:00</effective>
    <expires>2027-01-01T19:30:00+07:00</expires>
    <headline>Hujan Lebat disertai Petir di Jawa Timur</headline>
    <description>{$description}</description>
    <area>
      <areaDesc>Jawa Timur</areaDesc>
      {$polygonXml}
    </area>
  </info>
</alert>
XML;

        Http::fake([
            'https://api.bmkg.go.id/*' => Http::response([
                'lokasi' => [
                    'provinsi' => 'Jawa Timur',
                    'kotkab' => 'Probolinggo',
                    'kecamatan' => 'Besuk',
                    'desa' => 'Sindetanyar',
                    'lat' => -7.7926,
                    'lon' => 113.4948,
                ],
                'data' => [
                    [
                        'cuaca' => [
                            [
                                'local_datetime' => '2027-01-01 17:00:00',
                                'weather_desc' => 'Hujan Ringan',
                                't' => 25,
                                'hu' => 97,
                                'ws' => 3.9,
                            ],
                        ],
                    ],
                ],
            ], 200),
            'https://www.bmkg.go.id/alerts/nowcast/id/rss.xml' => Http::response($rss, 200),
            'https://www.bmkg.go.id/alerts/nowcast/id/CJT_TEST_alert.xml' => Http::response($cap, 200),
        ]);
    }

    private function sampleOpenMeteoPayload(): array
    {
        return [
            'current' => [
                'time' => '2027-01-01T17:00',
                'temperature_2m' => 26.1,
                'relative_humidity_2m' => 98,
                'precipitation' => 0.4,
                'rain' => 0.4,
                'weather_code' => 53,
                'wind_speed_10m' => 4.6,
                'cloud_cover' => 100,
            ],
            'hourly' => [
                'time' => [
                    '2027-01-01T16:00',
                    '2027-01-01T17:00',
                    '2027-01-01T18:00',
                    '2027-01-01T19:00',
                ],
                'temperature_2m' => [26.4, 26.1, 25.6, 25.2],
                'precipitation_probability' => [92, 93, 94, 94],
                'precipitation' => [0.8, 0.9, 1.7, 3.1],
                'weather_code' => [53, 53, 80, 81],
            ],
        ];
    }
}

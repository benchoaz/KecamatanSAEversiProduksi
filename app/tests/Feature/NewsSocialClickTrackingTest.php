<?php

namespace Tests\Feature;

use App\Models\NewsSocialClick;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class NewsSocialClickTrackingTest extends TestCase
{
    private string $originalDefault;

    private string $conn = 'sqlite_news_clicks';

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalDefault = (string) Config::get('database.default');
        Config::set("database.connections.{$this->conn}", ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        Config::set('database.default', $this->conn);
        DB::purge($this->conn);

        $mig = require database_path('migrations/2027_01_02_110000_add_berita_takedown_and_social_clicks.php');
        $mig->up();
    }

    protected function tearDown(): void
    {
        Config::set('database.default', $this->originalDefault);
        parent::tearDown();
    }

    public function test_records_daily_channel_clicks_without_pii(): void
    {
        NewsSocialClick::record(42, 'facebook');
        NewsSocialClick::record(42, 'fb');
        NewsSocialClick::record(42, 'ig');
        NewsSocialClick::record(42, 'tiktok');
        NewsSocialClick::record(42, 'whatsapp');

        $this->assertSame(2, (int) NewsSocialClick::where('berita_id', 42)->where('source_channel', 'fb')->value('clicks_count'));
        $this->assertSame(1, (int) NewsSocialClick::where('berita_id', 42)->where('source_channel', 'ig')->value('clicks_count'));
        $this->assertSame(1, (int) NewsSocialClick::where('berita_id', 42)->where('source_channel', 'tiktok')->value('clicks_count'));
        $this->assertSame(1, (int) NewsSocialClick::where('berita_id', 42)->where('source_channel', 'wa')->value('clicks_count'));

        $columns = Schema::getColumnListing('news_social_clicks');
        $this->assertNotContains('ip_address', $columns);
        $this->assertNotContains('user_agent', $columns);
    }
}

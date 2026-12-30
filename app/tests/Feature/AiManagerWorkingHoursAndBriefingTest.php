<?php

namespace Tests\Feature;

use App\Models\AiTrustedNumber;
use App\Models\AppProfile;
use App\Models\PublicService;
use App\Models\User;
use App\Models\WaSilentDigestItem;
use App\Services\WhatsApp\AiManagerBriefingService;
use App\Services\WhatsApp\WorkingHoursGuard;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AiManagerWorkingHoursAndBriefingTest extends TestCase
{
    private string $originalDefault;

    private string $conn = 'sqlite_ai_mgr_hours';

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->originalDefault = (string) Config::get('database.default');
        Config::set("database.connections.{$this->conn}", [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        Config::set('database.default', $this->conn);
        DB::purge($this->conn);

        Schema::create('app_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('app_name')->nullable();
            $table->string('region_name')->nullable();
            $table->string('region_level')->nullable();
            $table->string('public_url')->nullable();
            $table->string('office_hours_mon_thu')->nullable();
            $table->string('office_hours_fri')->nullable();
            $table->boolean('wa_manager_enabled')->default(true);
            $table->boolean('wa_quiet_hours_enabled')->default(true);
            $table->string('wa_morning_digest_time', 5)->default('07:35');
            $table->boolean('wa_closing_digest_enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('waha_n8n_settings', function (Blueprint $table) {
            $table->id();
            $table->string('active_provider')->default('gowa');
            $table->string('waha_api_url')->default('http://gowa.test');
            $table->string('waha_api_key')->nullable();
            $table->boolean('bot_enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('nama_lengkap');
            $table->string('username')->unique();
            $table->string('password');
            $table->string('status')->default('aktif');
            $table->timestamps();
        });

        Schema::create('ai_trusted_numbers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('phone_number')->unique();
            $table->string('lid_identifier')->nullable();
            $table->string('telegram_chat_id', 32)->nullable();
            $table->string('name');
            $table->string('position')->nullable();
            $table->string('role')->default('super_admin');
            $table->json('scopes')->nullable();
            $table->string('pin_hash')->nullable();
            $table->unsignedTinyInteger('pin_failed_attempts')->default(0);
            $table->timestamp('pin_locked_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('on_duty')->default(true);
            $table->timestamps();
        });

        Schema::create('wa_silent_digest_items', function (Blueprint $table) {
            $table->id();
            $table->string('scope', 40);
            $table->string('subject_type', 50);
            $table->unsignedBigInteger('subject_id');
            $table->string('priority', 20)->default('normal');
            $table->string('title', 180);
            $table->text('summary');
            $table->json('payload')->nullable();
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamps();
        });

        Schema::create('public_services', function (Blueprint $table) {
            $table->id();
            $table->string('uuid')->unique();
            $table->string('tracking_code')->nullable();
            $table->string('category')->default('pelayanan');
            $table->string('jenis_layanan')->nullable();
            $table->string('nama_pemohon')->nullable();
            $table->string('status')->default('menunggu_verifikasi');
            $table->string('source')->nullable();
            $table->string('desa_confirmation_status')->nullable();
            $table->boolean('is_sensitive')->default(false);
            $table->unsignedTinyInteger('rating')->nullable();
            $table->timestamp('feedback_at')->nullable();
            $table->timestamps();
        });

        AppProfile::create([
            'app_name' => 'BesukSAE',
            'region_name' => 'Besuk',
            'region_level' => 'kecamatan',
            'public_url' => 'https://kecamatanbesuk.web.id',
            'office_hours_mon_thu' => '07:30 - 16:00 WIB',
            'office_hours_fri' => '07:30 - 15:00 WIB',
            'wa_manager_enabled' => true,
            'wa_quiet_hours_enabled' => true,
            'wa_morning_digest_time' => '07:35',
            'wa_closing_digest_enabled' => true,
        ]);

        DB::table('waha_n8n_settings')->insert([
            'active_provider' => 'gowa',
            'waha_api_url' => 'http://gowa.test',
            'bot_enabled' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Config::set('database.default', $this->originalDefault);
        DB::purge($this->conn);
        parent::tearDown();
    }

    public function test_working_hours_and_quiet_hours_respect_profile(): void
    {
        $guard = app(WorkingHoursGuard::class);

        // Monday 10:00 WIB -> working, not quiet
        $monMorning = Carbon::create(2026, 12, 28, 10, 0, 0, 'Asia/Jakarta');
        $this->assertTrue($guard->isWorkingHours($monMorning));
        $this->assertFalse($guard->isQuietHours($monMorning));

        // Friday 15:30 WIB -> outside Friday hours (ends 15:00), not quiet
        $friLate = Carbon::create(2026, 12, 25, 15, 30, 0, 'Asia/Jakarta');
        $this->assertFalse($guard->isWorkingHours($friLate));
        $this->assertFalse($guard->isQuietHours($friLate));

        // Late night 22:30 WIB -> quiet
        $night = Carbon::create(2026, 12, 28, 22, 30, 0, 'Asia/Jakarta');
        $this->assertTrue($guard->isQuietHours($night));

        // Early morning 05:15 WIB -> quiet (cross-midnight)
        $early = Carbon::create(2026, 12, 29, 5, 15, 0, 'Asia/Jakarta');
        $this->assertTrue($guard->isQuietHours($early));

        $this->assertStringContainsString('07:30 - 16:00 WIB', $guard->officeHoursSummary());
        $this->assertStringContainsString('07:30 - 15:00 WIB', $guard->officeHoursSummary());
    }

    public function test_morning_and_closing_digest_flush_silent_items_without_backticks(): void
    {
        $user = User::create([
            'nama_lengkap' => 'Camat Besuk',
            'username' => 'camat',
            'password' => Hash::make('secret'),
            'status' => 'aktif',
        ]);

        $camat = AiTrustedNumber::create([
            'user_id' => $user->id,
            'phone_number' => '6281234567001',
            'name' => 'Camat Besuk',
            'role' => AiTrustedNumber::ROLE_SUPER_ADMIN,
            'scopes' => [AiTrustedNumber::SCOPE_CAMAT],
            'is_active' => true,
            'on_duty' => true,
        ]);

        PublicService::create([
            'uuid' => 'u-1',
            'tracking_code' => 'T-2026-0001',
            'category' => 'pelayanan',
            'jenis_layanan' => 'Rekomendasi Nikah',
            'nama_pemohon' => 'Budi',
            'status' => 'diproses',
            'source' => 'loket_kecamatan',
        ]);

        $silent = WaSilentDigestItem::create([
            'scope' => AiTrustedNumber::SCOPE_KESRA,
            'subject_type' => 'public_service',
            'subject_id' => 1,
            'title' => 'Permohonan SKTM (T-2026-0099)',
            'summary' => 'Ani - Desa Alastengah',
        ]);

        $sentMessages = [];
        Http::fake([
            'http://gowa.test/*' => function ($req) use (&$sentMessages) {
                if (str_contains($req->url(), '/send/message')) {
                    $sentMessages[] = (string) ($req->data()['message'] ?? '');

                    return Http::response(['results' => ['message_id' => 'msg_'.count($sentMessages)]], 200);
                }

                return Http::response(['results' => []], 200);
            },
        ]);

        Artisan::call('app:dispatch-ai-manager-digest', ['--mode' => 'morning']);
        $this->assertNotNull($silent->fresh()->dispatched_at);
        $this->assertNotEmpty($sentMessages);
        $this->assertStringContainsString('SKTM', $sentMessages[0]);
        $this->assertStringNotContainsString('`', $sentMessages[0]);

        $closing = app(AiManagerBriefingService::class)->buildClosingDigest($camat);
        $this->assertStringContainsString('tatap muka: *1*', $closing);
        $this->assertStringNotContainsString('`', $closing);
    }
}

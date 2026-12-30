<?php

namespace Tests\Unit;

use App\Models\AiTrustedNumber;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AiTrustedNumberSecurityTest extends TestCase
{
    private string $originalDefault;

    private string $conn = 'sqlite_trusted_sec_unit';

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalDefault = (string) Config::get('database.default');
        Config::set("database.connections.{$this->conn}", [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
        Config::set('database.default', $this->conn);
        DB::purge($this->conn);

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
            $table->timestamp('last_login')->nullable();
            $table->timestamp('force_logout_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ai_trusted_numbers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('phone_number')->unique();
            $table->string('lid_identifier')->nullable();
            $table->string('telegram_chat_id', 32)->nullable()->unique();
            $table->string('name');
            $table->string('position')->nullable();
            $table->string('role')->default('contributor');
            $table->json('scopes')->nullable();
            $table->string('pin_hash')->nullable();
            $table->unsignedTinyInteger('pin_failed_attempts')->default(0);
            $table->timestamp('pin_locked_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('on_duty')->default(true);
            $table->boolean('can_create_news')->default(false);
            $table->boolean('can_auto_publish_news')->default(false);
            $table->boolean('can_create_umkm_promo')->default(false);
            $table->boolean('can_auto_publish_umkm_promo')->default(false);
            $table->timestamp('last_command_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Config::set('database.default', $this->originalDefault);
        DB::purge($this->conn);

        parent::tearDown();
    }

    public function test_verify_pin_is_fail_closed_when_unset(): void
    {
        $trusted = AiTrustedNumber::create([
            'phone_number' => '6281234567890',
            'name' => 'Admin Tanpa PIN',
            'role' => AiTrustedNumber::ROLE_SUPER_ADMIN,
            'pin_hash' => null,
            'is_active' => true,
        ]);

        $this->assertFalse($trusted->hasPin());
        $this->assertFalse($trusted->verifyPin('123456'));
        $this->assertFalse($trusted->verifyPinFailClosed(''));
    }

    public function test_three_strike_pin_lockout_locks_for_30_minutes_and_resets(): void
    {
        $trusted = AiTrustedNumber::create([
            'phone_number' => '6281234567891',
            'telegram_chat_id' => '99887766',
            'name' => 'Admin IT',
            'role' => AiTrustedNumber::ROLE_SUPER_ADMIN,
            'scopes' => [AiTrustedNumber::SCOPE_SISTEM_KEAMANAN],
            'pin_hash' => Hash::make('246810'),
            'is_active' => true,
        ]);

        $this->assertTrue($trusted->verifyPinFailClosed('246810'));
        $this->assertFalse($trusted->verifyPinFailClosed('000000'));

        $f1 = $trusted->recordPinFailure();
        $this->assertFalse($f1['locked']);
        $this->assertSame(1, $f1['attempts']);

        $f2 = $trusted->recordPinFailure();
        $this->assertFalse($f2['locked']);
        $this->assertSame(2, $f2['attempts']);

        $f3 = $trusted->recordPinFailure();
        $this->assertTrue($f3['locked']);
        $this->assertTrue($trusted->isPinLocked());
        $this->assertGreaterThanOrEqual(29, $trusted->pinLockRemainingMinutes());

        // Even correct PIN is rejected while locked
        $this->assertFalse($trusted->verifyPinFailClosed('246810'));

        // Telegram lookup finds the exact same locked row
        $viaTelegram = AiTrustedNumber::findActiveByTelegramChatId('99887766');
        $this->assertNotNull($viaTelegram);
        $this->assertTrue($viaTelegram->isPinLocked());

        $trusted->resetPinFailures();
        $this->assertFalse($trusted->isPinLocked());
        $this->assertTrue($trusted->verifyPinFailClosed('246810'));
    }

    public function test_scopes_and_linked_user_status_enforced(): void
    {
        $activeUser = User::create([
            'nama_lengkap' => 'Admin Aktif',
            'username' => 'admin_aktif',
            'password' => bcrypt('secret'),
            'status' => 'aktif',
        ]);

        $inactiveUser = User::create([
            'nama_lengkap' => 'Admin Nonaktif',
            'username' => 'admin_nonaktif',
            'password' => bcrypt('secret'),
            'status' => 'nonaktif',
        ]);

        $superAll = AiTrustedNumber::create([
            'user_id' => $activeUser->id,
            'phone_number' => '6281111111111',
            'name' => 'Super',
            'role' => AiTrustedNumber::ROLE_SUPER_ADMIN,
            'scopes' => null,
            'is_active' => true,
        ]);

        $scopedEditor = AiTrustedNumber::create([
            'user_id' => $activeUser->id,
            'phone_number' => '6282222222222',
            'name' => 'Humas',
            'role' => AiTrustedNumber::ROLE_EDITOR,
            'scopes' => [AiTrustedNumber::SCOPE_HUMAS_BERITA],
            'is_active' => true,
        ]);

        $deactivated = AiTrustedNumber::create([
            'user_id' => $inactiveUser->id,
            'phone_number' => '6283333333333',
            'telegram_chat_id' => '555444333',
            'name' => 'Eks Petugas',
            'role' => AiTrustedNumber::ROLE_SUPER_ADMIN,
            'scopes' => [AiTrustedNumber::SCOPE_SISTEM_KEAMANAN],
            'is_active' => true,
        ]);

        $noUser = AiTrustedNumber::create([
            'user_id' => null,
            'phone_number' => '6284444444444',
            'name' => 'Tanpa Akun',
            'role' => AiTrustedNumber::ROLE_EDITOR,
            'scopes' => [AiTrustedNumber::SCOPE_SISTEM_KEAMANAN],
            'is_active' => true,
        ]);

        $this->assertTrue($superAll->hasScope(AiTrustedNumber::SCOPE_SISTEM_KEAMANAN));
        $this->assertTrue($superAll->hasScope(AiTrustedNumber::SCOPE_CAMAT));
        $this->assertTrue($superAll->canExecuteMutation());

        $this->assertTrue($scopedEditor->hasScope(AiTrustedNumber::SCOPE_HUMAS_BERITA));
        $this->assertFalse($scopedEditor->hasScope(AiTrustedNumber::SCOPE_SISTEM_KEAMANAN));

        $this->assertFalse($deactivated->isEffectivelyActive());
        $this->assertNull(AiTrustedNumber::findActiveByPhone('6283333333333'));
        $this->assertNull(AiTrustedNumber::findActiveByTelegramChatId('555444333'));

        $this->assertFalse($noUser->canExecuteMutation());
    }
}

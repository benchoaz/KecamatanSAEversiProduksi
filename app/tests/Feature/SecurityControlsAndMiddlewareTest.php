<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\PublicLockdownMiddleware;
use App\Http\Middleware\SecurityIpBlocklistMiddleware;
use App\Models\User;
use App\Services\Security\SecurityControlService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class SecurityControlsAndMiddlewareTest extends TestCase
{
    private string $originalDefault;

    private string $conn = 'sqlite_sec_ctrl_feat';

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->originalDefault = (string) Config::get('database.default');
        Config::set("database.connections.{$this->conn}", [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
        Config::set('database.default', $this->conn);
        Config::set('services.vps.public_ip', '43.173.6.29');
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

        Schema::create('security_controls', function (Blueprint $table) {
            $table->id();
            $table->string('type', 32)->index();
            $table->string('target', 64)->index();
            $table->string('reason', 255)->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedBigInteger('created_by_trusted_id')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_log', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('domain')->nullable();
            $table->string('action', 64);
            $table->string('table_name', 100);
            $table->unsignedBigInteger('record_id');
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Config::set('database.default', $this->originalDefault);
        DB::purge($this->conn);

        parent::tearDown();
    }

    public function test_ip_block_persists_rejects_protected_ips_and_bypasses_webhooks(): void
    {
        $service = app(SecurityControlService::class);

        // Protected IPs must be rejected
        $this->assertFalse($service->blockIp('127.0.0.1', 24)['success']);
        $this->assertFalse($service->blockIp('172.18.0.5', 24)['success']);
        $this->assertFalse($service->blockIp('10.0.0.1', 24)['success']);
        $this->assertFalse($service->blockIp('192.168.1.10', 24)['success']);
        $this->assertFalse($service->blockIp('43.173.6.29', 24)['success']);

        // Valid attacker IP is persisted and blocks even after cache flush (immune to Redis LRU eviction)
        $res = $service->blockIp('203.0.113.55', 24, 'Brute force test');
        $this->assertTrue($res['success']);
        Cache::flush();
        $this->assertTrue($service->isIpBlocked('203.0.113.55'));

        $mw = new SecurityIpBlocklistMiddleware;

        $blockedReq = Request::create('/berita', 'GET', [], [], [], ['REMOTE_ADDR' => '203.0.113.55']);
        $blockedResp = $mw->handle($blockedReq, fn () => new Response('OK', 200));
        $this->assertSame(403, $blockedResp->getStatusCode());

        // Vital webhooks are ALWAYS bypassed
        $gowaReq = Request::create('/api/whatsapp/gowa-webhook', 'POST', [], [], [], ['REMOTE_ADDR' => '203.0.113.55']);
        $this->assertSame(200, $mw->handle($gowaReq, fn () => new Response('OK', 200))->getStatusCode());

        $tgReq = Request::create('/api/telegram/security-webhook', 'POST', [], [], [], ['REMOTE_ADDR' => '203.0.113.55']);
        $this->assertSame(200, $mw->handle($tgReq, fn () => new Response('OK', 200))->getStatusCode());

        $this->assertSame(1, $service->unblockIp('203.0.113.55'));
        $this->assertFalse($service->isIpBlocked('203.0.113.55'));
    }

    public function test_public_lockdown_blocks_only_explicit_anonymous_post_routes(): void
    {
        $service = app(SecurityControlService::class);
        $service->setPublicLockdown(true, 60, 'Simulasi serangan spam');
        $this->assertTrue($service->isPublicLockdownActive());

        $mw = new PublicLockdownMiddleware;

        // Test blocked named POST route
        $lockedRoute = new Route('POST', '/layanan/apply', fn () => 'ok');
        $lockedRoute->name('apply.store');
        $lockedReq = Request::create('/layanan/apply', 'POST');
        $lockedReq->setRouteResolver(fn () => $lockedRoute);

        $this->assertSame(503, $mw->handle($lockedReq, fn () => new Response('OK', 200))->getStatusCode());

        // Test vital named route stays 200
        $vitalRoute = new Route('POST', '/layanan/check', fn () => 'ok');
        $vitalRoute->name('public.tracking.check');
        $vitalReq = Request::create('/layanan/check', 'POST');
        $vitalReq->setRouteResolver(fn () => $vitalRoute);

        $this->assertSame(200, $mw->handle($vitalReq, fn () => new Response('OK', 200))->getStatusCode());

        $service->setPublicLockdown(false);
        $this->assertFalse($service->isPublicLockdownActive());
        $this->assertSame(200, $mw->handle($lockedReq, fn () => new Response('OK', 200))->getStatusCode());
    }

    public function test_ensure_user_is_active_terminates_session_on_force_logout_at(): void
    {
        $user = User::create([
            'nama_lengkap' => 'Operator Test',
            'username' => 'operator_kick',
            'password' => bcrypt('secret'),
            'status' => 'aktif',
            'force_logout_at' => now()->addMinute(),
        ]);

        Auth::login($user);

        $req = Request::create('/kecamatan', 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/json']);
        $session = app('session')->driver('array');
        $session->put('login_at', now()->subMinutes(10)->timestamp);
        $req->setLaravelSession($session);

        $mw = new EnsureUserIsActive;
        $resp = $mw->handle($req, fn () => new Response('OK', 200));

        $this->assertSame(401, $resp->getStatusCode());
        $this->assertFalse(Auth::check());
    }
}

<?php

namespace Tests\Feature;

use App\Models\AppProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class VpsMaintenanceCommandsTest extends TestCase
{
    use RefreshDatabase;

    public function test_logging_stack_defaults_to_daily_rotation_with_14_days(): void
    {
        $stackChannels = config('logging.channels.stack.channels');

        $this->assertIsArray($stackChannels);
        $this->assertContains('daily', $stackChannels);
        $this->assertSame(14, config('logging.channels.daily.days'));
    }

    public function test_legacy_spatie_backup_schedule_is_disabled_by_default(): void
    {
        $this->assertFalse(config('backup.legacy_spatie_schedule_enabled'));
    }

    public function test_vps_metrics_command_outputs_valid_json_payload(): void
    {
        $exitCode = Artisan::call('system:vps-metrics');
        $this->assertSame(0, $exitCode);

        $decoded = json_decode(trim(Artisan::output()), true);
        $this->assertIsArray($decoded);
        $this->assertArrayHasKey('failed_jobs', $decoded);
        $this->assertArrayHasKey('latest_backup_age_hours', $decoded);
        $this->assertArrayHasKey('app_host', $decoded);
        $this->assertArrayHasKey('app_name', $decoded);
        $this->assertIsInt($decoded['failed_jobs']);
    }

    public function test_vps_alert_dry_run_redacts_secrets_and_uses_whatsapp_format(): void
    {
        AppProfile::create([
            'app_name' => 'Portal Uji',
            'region_name' => 'Kecamatan Demo',
            'umkm_blast_admin_wa' => '',
        ]);
        Cache::forget('app_profile_global');

        $exitCode = Artisan::call('system:vps-alert', [
            '--dry-run' => true,
            '--severity' => 'warning',
            '--key' => 'test-dry-run',
            '--title' => '**Test Alert**',
            '--message' => 'SSD 85% TOKEN=rahasia123|RESTIC_PASSWORD=supersecret',
        ]);

        $this->assertSame(0, $exitCode);
        $output = Artisan::output();

        $this->assertStringContainsString('*[PERINGATAN — VPS WATCHDOG]*', $output);
        $this->assertStringContainsString('Portal Uji', $output);
        $this->assertStringContainsString('Kecamatan Demo', $output);
        $this->assertStringNotContainsString('Besuk', $output);
        $this->assertStringNotContainsString('rahasia123', $output);
        $this->assertStringNotContainsString('supersecret', $output);
        $this->assertStringContainsString('TOKEN=[REDACTED]', $output);
        $this->assertStringContainsString('RESTIC_PASSWORD=[REDACTED]', $output);
        $this->assertStringNotContainsString('**', $output);
        $this->assertStringNotContainsString('###', $output);
        $this->assertFalse(Cache::has('vps_alert:test-dry-run'));
    }

    public function test_vps_alert_respects_cooldown_and_handles_missing_wa_target(): void
    {
        Cache::flush();

        // Tanpa nomor WA admin, command harus keluar sukses tanpa exception dan menyimpan cooldown
        $firstExit = Artisan::call('system:vps-alert', [
            '--severity' => 'warning',
            '--key' => 'cooldown-test',
            '--title' => 'Cooldown Test',
            '--message' => 'Detail uji',
            '--cooldown' => 6,
        ]);
        $this->assertSame(0, $firstExit);
        $this->assertTrue(Cache::has('vps_alert:cooldown-test'));

        $secondExit = Artisan::call('system:vps-alert', [
            '--severity' => 'warning',
            '--key' => 'cooldown-test',
            '--title' => 'Cooldown Test 2',
            '--message' => 'Detail uji 2',
            '--cooldown' => 6,
        ]);
        $this->assertSame(0, $secondExit);
        $this->assertStringContainsString('cooldown aktif', Artisan::output());
    }
}

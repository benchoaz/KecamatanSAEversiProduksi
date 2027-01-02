<?php

namespace App\Services\Security;

use App\Models\BackupLog;
use App\Services\AI\AiRouterService;
use App\Services\WhatsApp\Providers\GowaProvider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;

/**
 * Aggregates host snapshot (monitor.sh), Dual-Redis queue depth, backup health,
 * AI circuit breakers, GOWA session health, and 24h security counters.
 */
class SystemHealthService
{
    public function __construct(
        protected SecurityControlService $securityControls,
        protected AiRouterService $aiRouter
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function collect(bool $probeGowa = true): array
    {
        $snapshot = $this->readHostSnapshot();
        $queues = $this->collectQueueStats();
        $backup = $this->collectBackupStats();
        $ai = [
            'gemini' => $this->aiRouter->getCircuitState('gemini'),
            'zai' => $this->aiRouter->getCircuitState('zai'),
            'openai' => $this->aiRouter->getCircuitState('openai'),
            'openai_daily_wa' => $this->aiRouter->getOpenAiUsageToday('wa'),
            'openai_daily_limit' => AiRouterService::DEFAULT_OPENAI_DAILY_LIMIT,
        ];
        $security = $this->securityControls->getSecuritySummary24h();

        $gowa = [
            'webhook_locked' => $security['gowa_webhook_locked'],
            'status' => $snapshot['gowa']['session_status'] ?? 'unknown',
            'devices_count' => $snapshot['gowa']['devices_count'] ?? null,
            'volume_size' => $snapshot['gowa']['volume_size'] ?? null,
            'oom_killed' => (bool) ($snapshot['gowa']['oom_killed'] ?? false),
            'message' => null,
        ];

        if ($probeGowa) {
            try {
                $provider = new GowaProvider(
                    (string) config('services.gowa.url', 'http://gowa:3000'),
                    config('services.gowa.basic_auth')
                );
                $conn = $provider->checkConnection();
                $gowa['status'] = (string) ($conn['status'] ?? $gowa['status']);
                $gowa['message'] = (string) ($conn['message'] ?? '');
            } catch (\Throwable) {
                $gowa['status'] = 'error';
            }
        }

        return [
            'checked_at' => now('Asia/Jakarta')->format('d/m/Y H:i').' WIB',
            'snapshot' => $snapshot,
            'queues' => $queues,
            'backup' => $backup,
            'ai' => $ai,
            'gowa' => $gowa,
            'security' => $security,
        ];
    }

    public function formatServerReport(bool $probeGowa = true): string
    {
        $data = $this->collect($probeGowa);
        $snap = $data['snapshot'];
        $sec = $data['security'];
        $gowa = $data['gowa'];
        $ai = $data['ai'];
        $backup = $data['backup'];
        $queues = $data['queues'];

        $overall = 'AMAN';
        if (
            $gowa['webhook_locked']
            || $sec['public_lockdown']
            || ($snap['ram_percent'] ?? 0) >= 90
            || ($snap['disk_percent'] ?? 0) >= 90
            || in_array($gowa['status'], ['error', 'SCAN_QR_CODE', 'disconnected'], true)
        ) {
            $overall = 'PERHATIAN';
        }

        $ramText = isset($snap['ram_percent'])
            ? "{$snap['ram_percent']}% terpakai".(isset($snap['ram_free']) ? " (sisa {$snap['ram_free']})" : '')
            : 'Snapshot host belum tersedia';
        $diskText = isset($snap['disk_percent'])
            ? "{$snap['disk_percent']}% terpakai".(isset($snap['disk_free']) ? " (sisa {$snap['disk_free']})" : '')
            : 'Snapshot host belum tersedia';
        $containersText = isset($snap['containers_healthy'], $snap['containers_total'])
            ? "{$snap['containers_healthy']} / {$snap['containers_total']} berjalan sehat"
            : 'Menunggu snapshot monitor.sh';
        $sslText = isset($snap['ssl_days_left'])
            ? "Aktif (sisa {$snap['ssl_days_left']} hari)"
            : 'Belum terdata';

        $backupText = $backup['age_hours'] !== null
            ? "{$backup['age_hours']} jam lalu ({$backup['status']})"
            : 'Belum ada data backup';

        $gowaLockText = $gowa['webhook_locked'] ? 'DIKUNCI (HTTP 503)' : 'Terbuka (Normal)';
        $geminiState = ($ai['gemini']['available'] ?? true) ? 'Normal' : 'Cooldown';
        $zaiState = ($ai['zai']['available'] ?? true) ? 'Normal' : 'Cooldown';
        $openaiUsage = (int) ($ai['openai_daily_wa'] ?? 0);
        $openaiLimit = (int) ($ai['openai_daily_limit'] ?? 40);

        $appUpper = strtoupper((string) (appProfile()->app_name ?: 'KECAMATAN SAE'));
        $lines = [
            "*KESEHATAN SERVER & GOWA {$appUpper}*",
            "Waktu Cek: {$data['checked_at']} — Status Umum: *{$overall}*",
            '',
            '*1. Kapasitas VPS*',
            "• RAM: {$ramText}",
            "• Penyimpanan SSD: {$diskText}",
            "• Container Produksi: {$containersText}",
            "• Sertifikat SSL: {$sslText}",
            '',
            '*2. Gateway GOWA & Antrean Dual-Redis*',
            "• Sesi WhatsApp GOWA: {$gowa['status']} | Webhook: {$gowaLockText}",
            "• Antrean WA: {$queues['whatsapp']} | Default: {$queues['default']} | Video: {$queues['video_render']}",
            "• Failed Jobs (1 jam): {$queues['failed_last_hour']}",
            '',
            '*3. Backup & Mesin AI*',
            "• Backup DB Terakhir: {$backupText}",
            "• Gemini: {$geminiState} | Z.AI: {$zaiState} | OpenAI WA: {$openaiUsage}/{$openaiLimit}",
            '',
            '*4. Ringkasan Keamanan 24 Jam*',
            "• IP Diblokir Aktif: {$sec['active_ip_blocks_count']}",
            '• Mode Darurat Publik: '.($sec['public_lockdown'] ? 'AKTIF' : 'OFF'),
            '• Fail2ban SSH: '.($snap['fail2ban_banned'] ?? 'N/A').' IP',
            "• HMAC GOWA 401: {$sec['gowa_hmac_401_24h']} | Salah PIN Lockout: {$sec['pin_lockout_24h']}",
        ];

        return implode("\n", $lines);
    }

    public function formatSecurityReport(): string
    {
        $snap = $this->readHostSnapshot();
        $sec = $this->securityControls->getSecuritySummary24h();

        $blockedPreview = empty($sec['active_ip_blocks'])
            ? 'Tidak ada'
            : implode(', ', array_slice($sec['active_ip_blocks'], 0, 10));

        $envAudit = $snap['env_audit'] ?? [];
        $envNotes = [];
        if (isset($envAudit['app_debug']) && $envAudit['app_debug'] === true) {
            $envNotes[] = 'APP_DEBUG=true (BAHAYA)';
        }
        if (isset($envAudit['gowa_basic_auth_weak']) && $envAudit['gowa_basic_auth_weak'] === true) {
            $envNotes[] = 'GOWA_BASIC_AUTH lemah/default';
        }
        if (isset($envAudit['gowa_webhook_secret_missing']) && $envAudit['gowa_webhook_secret_missing'] === true) {
            $envNotes[] = 'GOWA_WEBHOOK_SECRET kosong';
        }
        if (isset($envAudit['env_perm_ok']) && $envAudit['env_perm_ok'] === false) {
            $envNotes[] = 'Izin app/.env bukan 600';
        }
        $envStatus = empty($envNotes) ? 'Sehat (tidak ada temuan)' : implode('; ', $envNotes);

        $appUpper = strtoupper((string) (appProfile()->app_name ?: 'KECAMATAN SAE'));

        return implode("\n", [
            "*LAPORAN KEAMANAN {$appUpper} (24 JAM)*",
            'Waktu Cek: '.now('Asia/Jakarta')->format('d/m/Y H:i').' WIB',
            '',
            '• Mode Darurat Publik: '.($sec['public_lockdown'] ? '*AKTIF*' : 'OFF'),
            '• Webhook GOWA: '.($sec['gowa_webhook_locked'] ? '*DIKUNCI (HTTP 503)*' : 'Normal'),
            "• IP Diblokir Persisten ({$sec['active_ip_blocks_count']}): {$blockedPreview}",
            "• Percobaan HMAC GOWA Palsu (401): {$sec['gowa_hmac_401_24h']}",
            "• Percobaan Webhook Telegram Palsu (401): {$sec['telegram_auth_401_24h']}",
            "• Lockout Salah PIN (WA/Telegram): {$sec['pin_lockout_24h']}",
            "• Outbound Rate Guard GOWA: {$sec['outbound_rate_guard_24h']}",
            '• Fail2ban SSH: '.($snap['fail2ban_banned'] ?? 'N/A').' IP',
            "• Audit Konfigurasi Host: {$envStatus}",
        ]);
    }

    public function formatGowaStatusReport(bool $probeGowa = true): string
    {
        $data = $this->collect($probeGowa);
        $gowa = $data['gowa'];

        $lines = [
            '*STATUS GATEWAY GOWA*',
            '• Status Koneksi: '.strtoupper((string) $gowa['status']),
            '• Kill-Switch Webhook: '.($gowa['webhook_locked'] ? '*DIKUNCI (HTTP 503)*' : 'Terbuka (Normal)'),
            '• Jumlah Device: '.($gowa['devices_count'] ?? 'N/A'),
            '• Ukuran Volume gowa_data: '.($gowa['volume_size'] ?? 'N/A'),
            '• OOM Killed: '.($gowa['oom_killed'] ? '*YA (PERLU CEK)*' : 'Tidak'),
            "• Outbound Rate Guard (24 jam): {$data['security']['outbound_rate_guard_24h']}",
            "• HMAC Invalid 401 (24 jam): {$data['security']['gowa_hmac_401_24h']}",
        ];

        if (! empty($gowa['message'])) {
            $lines[] = "• Detail: {$gowa['message']}";
        }

        return implode("\n", $lines);
    }

    /**
     * @return array<string, mixed>
     */
    protected function readHostSnapshot(): array
    {
        $path = storage_path('app/system_health_snapshot.json');
        if (! is_file($path) || ! is_readable($path)) {
            return [];
        }

        $raw = @file_get_contents($path);
        if (! is_string($raw) || trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @return array{whatsapp: string|int, default: string|int, video_render: string|int, failed_last_hour: int}
     */
    protected function collectQueueStats(): array
    {
        $stats = [
            'whatsapp' => 'N/A',
            'default' => 'N/A',
            'video_render' => 'N/A',
            'failed_last_hour' => 0,
        ];

        try {
            $conn = Redis::connection('queue');
            $prefix = (string) config('database.redis.options.prefix', '');
            foreach (['whatsapp', 'default', 'video_render'] as $q) {
                $stats[$q] = (int) $conn->llen("{$prefix}queues:{$q}");
            }
        } catch (\Throwable) {
            // Queue Redis may not be reachable in unit test environments
        }

        try {
            if (Schema::hasTable('failed_jobs')) {
                $stats['failed_last_hour'] = (int) DB::table('failed_jobs')
                    ->where('failed_at', '>=', now()->subHour())
                    ->count();
            }
        } catch (\Throwable) {
        }

        return $stats;
    }

    /**
     * @return array{age_hours: ?int, status: string}
     */
    protected function collectBackupStats(): array
    {
        try {
            if (! Schema::hasTable('backup_logs')) {
                return ['age_hours' => null, 'status' => 'N/A'];
            }

            $latest = BackupLog::query()
                ->whereNotNull('completed_at')
                ->orderByDesc('completed_at')
                ->first();

            if (! $latest || ! $latest->completed_at) {
                return ['age_hours' => null, 'status' => 'Belum ada'];
            }

            $hours = (int) abs(now()->diffInHours($latest->completed_at));

            return [
                'age_hours' => $hours,
                'status' => (string) ($latest->status ?? 'unknown'),
            ];
        } catch (\Throwable) {
            return ['age_hours' => null, 'status' => 'N/A'];
        }
    }
}

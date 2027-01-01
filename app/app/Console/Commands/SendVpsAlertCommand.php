<?php

namespace App\Console\Commands;

use App\Models\ModuleSetting;
use App\Services\WhatsApp\WhatsAppManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class SendVpsAlertCommand extends Command
{
    protected $signature = 'system:vps-alert
        {--severity=warning : Level peringatan (info, warning, critical)}
        {--key=general : Kunci cooldown unik}
        {--title=Peringatan Kesehatan VPS : Judul alert}
        {--message= : Detail masalah (pisahkan baris dengan newline atau |)}
        {--cooldown=12 : Cooldown jam antar alert key yang sama (1-48)}
        {--dry-run : Cetak pesan saja tanpa mengirim ke WhatsApp}';

    protected $description = 'Mengirim peringatan kesehatan VPS ke WhatsApp admin dengan cooldown dan redaksi rahasia';

    public function handle(): int
    {
        $severity = strtolower(trim((string) $this->option('severity')));
        if (! in_array($severity, ['info', 'warning', 'critical'], true)) {
            $severity = 'warning';
        }

        $rawKey = strtolower(trim((string) $this->option('key')));
        $safeKey = preg_replace('/[^a-z0-9_-]+/', '-', $rawKey) ?: 'general';
        $safeKey = trim($safeKey, '-') ?: 'general';

        $cooldownHours = max(1, min(48, (int) $this->option('cooldown')));
        $dryRun = (bool) $this->option('dry-run');

        $title = $this->sanitizeText((string) $this->option('title'), 120);
        if ($title === '') {
            $title = 'Peringatan Kesehatan VPS';
        }

        $rawMessage = (string) $this->option('message');
        $rawLines = preg_split('/\r?\n|\|/', $rawMessage) ?: [];
        $bulletLines = [];
        foreach ($rawLines as $line) {
            $cleanLine = $this->sanitizeText($line, 240);
            if ($cleanLine !== '') {
                $bulletLines[] = '• '.$cleanLine;
            }
        }
        $detailBlock = mb_substr(implode("\n", $bulletLines), 0, 900);

        $profile = null;
        try {
            $profile = appProfile();
        } catch (\Throwable) {
            $profile = null;
        }

        $systemLabel = trim((string) ($profile?->app_name ?: config('app.name', 'KecamatanSAE')));
        $regionLabel = trim((string) ($profile?->region_name ?? ''));
        if ($regionLabel !== '' && stripos($systemLabel, $regionLabel) === false) {
            $systemLabel .= ' ('.$regionLabel.')';
        }

        $severityLabel = match ($severity) {
            'critical' => 'KRITIS',
            'info' => 'INFO',
            default => 'PERINGATAN',
        };

        $lines = [
            "*[{$severityLabel} — VPS WATCHDOG]*",
            "Sistem: {$systemLabel}",
            "Judul: {$title}",
            'Waktu Cek: '.now('Asia/Jakarta')->format('d/m/Y H:i').' WIB',
        ];

        if ($detailBlock !== '') {
            $lines[] = '';
            $lines[] = '*Rincian Temuan:*';
            $lines[] = $detailBlock;
        }

        $lines[] = '';
        $lines[] = 'Periksa log /var/log/kecamatan-maintenance.log atau jalankan deploy_vps.py --check.';

        $message = implode("\n", $lines);

        if ($dryRun) {
            $this->line($message);

            return self::SUCCESS;
        }

        $cacheKey = "vps_alert:{$safeKey}";
        if (! Cache::add($cacheKey, 1, now()->addHours($cooldownHours))) {
            $this->line("Alert '{$safeKey}' sudah dikirim dalam {$cooldownHours} jam terakhir (cooldown aktif).");

            return self::SUCCESS;
        }

        try {
            $target = trim((string) ModuleSetting::getValue('backup', 'alert_wa_number', ''));
            if ($target === '') {
                $target = trim((string) ($profile?->umkm_blast_admin_wa ?? ''));
            }
            if ($target === '') {
                Log::info('[VpsAlert] Nomor WA admin belum dikonfigurasi; alert dilewati.', ['key' => $safeKey]);

                return self::SUCCESS;
            }

            WhatsAppManager::send($target, $message);
            $this->info("Alert VPS '{$safeKey}' terkirim.");
        } catch (\Throwable $e) {
            Log::warning('[VpsAlert] Gagal mengirim alert WA VPS: '.$this->sanitizeText($e->getMessage(), 200), [
                'key' => $safeKey,
            ]);
        }

        return self::SUCCESS;
    }

    private function sanitizeText(string $input, int $maxLength): string
    {
        $clean = trim($input);
        if ($clean === '') {
            return '';
        }

        // Redact pola kredensial/rahasia agar tidak pernah bocor ke WhatsApp atau log
        $clean = preg_replace(
            '/(MYSQL_PWD|DB_PASSWORD|RESTIC_PASSWORD|PASSWORD|TOKEN|SECRET|API_KEY)\s*[=:]\s*\S+/i',
            '$1=[REDACTED]',
            $clean
        ) ?? $clean;

        // Pastikan bebas Markdown web (**, ###, [teks](url))
        $clean = str_replace('**', '', $clean);
        $clean = preg_replace('/^#{1,6}\s*/', '', $clean) ?? $clean;
        $clean = preg_replace('/\[([^\]]+)\]\(([^)]+)\)/', '$1 ($2)', $clean) ?? $clean;

        return mb_substr(trim($clean), 0, $maxLength);
    }
}

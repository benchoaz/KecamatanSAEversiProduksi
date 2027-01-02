<?php

namespace App\Console\Commands;

use App\Models\AppProfile;
use App\Models\BackupLog;
use App\Models\ModuleSetting;
use App\Services\WhatsApp\WhatsAppManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class CheckBackupHealthCommand extends Command
{
    protected $signature = 'backup:check-health';

    protected $description = 'Dead-man switch: cek umur backup DB terakhir dan kirim alert WA bila melebihi ambang batas';

    public function handle(): int
    {
        $thresholdHours = (int) ModuleSetting::getValue('backup', 'stale_threshold_hours', 26);
        $thresholdHours = max(6, min(168, $thresholdHours));

        $latest = BackupLog::latestHealthy();

        if ($latest && $latest->created_at && $latest->created_at->greaterThanOrEqualTo(now()->subHours($thresholdHours))) {
            $ageHours = (int) $latest->created_at->diffInHours(now(), true);
            $this->info("Backup DB sehat: backup terakhir #{$latest->id} ({$ageHours} jam lalu, batas {$thresholdHours} jam).");

            return self::SUCCESS;
        }

        $reason = $latest
            ? 'Backup sehat terakhir berumur '.((int) $latest->created_at->diffInHours(now(), true))." jam (batas {$thresholdHours} jam)."
            : 'Belum ada riwayat backup sehat tercatat di backup_logs.';

        Log::warning('[BackupHealth] '.$reason);
        $this->warn($reason);

        // Cooldown 12 jam agar tidak spam WA
        if (! Cache::add('backup_stale_alert_sent', 1, now()->addHours(12))) {
            $this->line('Alert stale sudah dikirim dalam 12 jam terakhir (cooldown aktif).');

            return self::SUCCESS;
        }

        try {
            $target = trim((string) ModuleSetting::getValue('backup', 'alert_wa_number', ''));
            if ($target === '') {
                $target = trim((string) (AppProfile::first()?->umkm_blast_admin_wa ?? ''));
            }
            if ($target === '') {
                Log::info('[BackupHealth] Nomor WA admin belum dikonfigurasi; alert stale dilewati.');

                return self::SUCCESS;
            }

            $msg = implode("\n", [
                '*[KRITIS — BACKUP DB TERLAMBAT]*',
                'Sistem: '.(appProfile()->full_region_name ?: 'Kecamatan').' ('.(appProfile()->app_name ?: 'Kecamatan SAE').')',
                "Status: {$reason}",
                'Waktu Cek: '.now('Asia/Jakarta')->format('d/m/Y H:i').' WIB',
                '',
                'Segera periksa cron /etc/cron.d/kecamatan-db-backup dan menu Backup & Recovery.',
            ]);

            WhatsAppManager::send($target, $msg);
        } catch (\Throwable $e) {
            Log::warning('[BackupHealth] Gagal mengirim alert WA stale: '.$e->getMessage());
        }

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Models\BackupLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class VpsHealthMetricsCommand extends Command
{
    protected $signature = 'system:vps-metrics';

    protected $description = 'Mengeluarkan metrik kesehatan aplikasi VPS dalam format JSON satu baris (read-only)';

    public function handle(): int
    {
        $failedJobs = -1;
        try {
            $failedJobs = (int) DB::table('failed_jobs')->count();
        } catch (\Throwable) {
            $failedJobs = -1;
        }

        $latestBackupAgeHours = null;
        try {
            $latest = BackupLog::latestHealthy();
            if ($latest && $latest->created_at) {
                $latestBackupAgeHours = (int) $latest->created_at->diffInHours(now(), true);
            }
        } catch (\Throwable) {
            $latestBackupAgeHours = null;
        }

        $profile = null;
        try {
            $profile = appProfile();
        } catch (\Throwable) {
            $profile = null;
        }

        $appHost = (string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?: '');
        $appName = trim((string) ($profile?->app_name ?: config('app.name', 'KecamatanSAE')));

        $payload = [
            'failed_jobs' => $failedJobs,
            'latest_backup_age_hours' => $latestBackupAgeHours,
            'app_host' => $appHost,
            'app_name' => $appName !== '' ? $appName : 'KecamatanSAE',
        ];

        $this->line((string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }
}

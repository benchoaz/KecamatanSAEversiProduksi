<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        $schedule->command('desa:sync-demografi')->dailyAt('00:00')->withoutOverlapping();

        // Polling APIs & Scraping for news updates, Kabupaten Probolinggo officials, & daily Sembako prices
        $schedule->command('scrape:desa-news')->everyTwoHours()->withoutOverlapping();
        $schedule->command('scrape:kecamatan-news')->cron('0 */6 * * *')->withoutOverlapping();
        $schedule->command('probolinggo:sync-pejabat')->twiceDaily(1, 13)->withoutOverlapping();
        $schedule->command('sembako:sync-prices')->dailyAt('08:45')->timezone('Asia/Jakarta')->withoutOverlapping();
        $schedule->command('sembako:sync-prices')->dailyAt('11:30')->timezone('Asia/Jakarta')->withoutOverlapping();
        $schedule->command('sembako:sync-prices')->dailyAt('15:15')->timezone('Asia/Jakarta')->withoutOverlapping();

        // Check BMKG extreme weather alerts every 15 minutes
        $schedule->command('app:check-weather-alerts')->everyFifteenMinutes()->withoutOverlapping();

        // Check BMKG TEWS earthquakes (Haversine distance filter) every 10 minutes
        $schedule->command('app:check-earthquake-alerts')->everyTenMinutes()->withoutOverlapping();

        // Process Operator Layanan Desa (OLD) SLA reminders, escalations, and expiry
        $schedule->command('app:process-old-sla')->everyThirtyMinutes()->withoutOverlapping();

        // Process Pengaduan Masyarakat 3-tier SLA (Darurat/Tinggi/Normal) every 15 minutes
        $schedule->command('app:process-complaint-sla')->everyFifteenMinutes()->withoutOverlapping();

        // Unified AI Asisten Manager morning (07:35 WIB), closing (15:30 WIB), & weekly executive report (Mon 07:40 WIB)
        $schedule->command('app:dispatch-ai-manager-digest --mode=morning')->weekdays()->at('07:35')->timezone('Asia/Jakarta')->withoutOverlapping();
        $schedule->command('app:dispatch-ai-manager-digest --mode=closing')->weekdays()->at('15:30')->timezone('Asia/Jakarta')->withoutOverlapping();
        $schedule->command('app:dispatch-ai-manager-digest --mode=weekly_executive')->weeklyOn(1, '07:40')->timezone('Asia/Jakarta')->withoutOverlapping();

        // Automatically expire outdated global AI memories every hour
        $schedule->command('ai:expire-memories')->hourly()->withoutOverlapping();

        // Auto-publish scheduled UMKM social media blasts (Facebook Page, Instagram, TikTok Inbox draft)
        $schedule->command('app:publish-umkm-blasts')->everyFiveMinutes()->withoutOverlapping();

        // Auto-publish scheduled Berita & trigger omnichannel social media distribution
        $schedule->command('app:publish-scheduled-berita')->everyFiveMinutes()->withoutOverlapping();

        // Gentle 2h reminder & 12h expiry notice for all guided WhatsApp bot flows (07:00-21:00 WIB)
        $schedule->command('app:process-wa-session-reminders')->everyFifteenMinutes()->withoutOverlapping();

        // Hourly auto-purge of expired audit files+PII (24h after approved / 7d fallback) & Dukcapil result PDFs
        $schedule->command('app:cleanup-document-audits --days=7')->hourly()->withoutOverlapping();

        // Auto-delete ephemeral social media videos 30m after publish (+7d orphan sweep) to keep SSD clean
        $schedule->command('app:cleanup-social-videos --orphan-days=7')->everyFifteenMinutes()->withoutOverlapping();

        // UU PDP retention: anonymize whatsapp_logs >90d and prune stale ai_memories (30d context / 180d row)
        $schedule->command('app:prune-whatsapp-data')->dailyAt('01:30')->timezone('Asia/Jakarta')->withoutOverlapping();

        // Background jobs (whatsapp, default) diproses oleh container khusus `kecamatan-queue` di docker-compose.yml.

        // Dead-man switch monitoring backup database harian (alert WA bila backup sehat > 26 jam)
        $schedule->command('backup:check-health')->dailyAt('06:00')->withoutOverlapping();

        // Legacy Spatie Backup schedule dinonaktifkan secara default karena backup DB/media
        // utama dijalankan dari host cron terenkripsi (scripts/backup/backup-db.sh & backup-files.sh).
        // Aktifkan hanya bila SPATIE_BACKUP_SCHEDULE_ENABLED=true di environment.
        try {
            $profile = appProfile();
            if (config('backup.legacy_spatie_schedule_enabled', false) && $profile && $profile->is_backup_active) {
                // 1. Daily Database Backup (Fast & Critical) - 02:00 AM
                $schedule->command('backup:run --only-db --disable-notifications')->dailyAt('02:00')->withoutOverlapping();

                // 2. Weekly Full Backup (Photos, PDFs, DB) - Sunday 03:00 AM
                $schedule->command('backup:run --disable-notifications')->weeklyOn(0, '03:00')->withoutOverlapping();

                // 3. Daily Cleanup (Remove old backups) - 04:00 AM
                $schedule->command('backup:clean --disable-notifications')->dailyAt('04:00')->withoutOverlapping();
            }
        } catch (\Exception $e) {
            // Prevent failure if DB is not ready
        }
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}

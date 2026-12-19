<?php

namespace App\Console\Commands;

use App\Services\WeatherBroadcastService;
use Illuminate\Console\Command;

class CheckWeatherAlerts extends Command
{
    protected $signature = 'app:check-weather-alerts {--dry-run : Simulasi tanpa mengirim pesan ke WhatsApp}';

    protected $description = 'Cek peringatan dini cuaca ekstrem BMKG CAP dan kirim broadcast satu arah ke grup WhatsApp aktif';

    public function handle(WeatherBroadcastService $broadcastService): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $this->info($dryRun ? 'Menjalankan simulasi cek cuaca ekstrem BMKG (dry-run)...' : 'Memeriksa peringatan dini cuaca ekstrem BMKG...');

        $result = $broadcastService->runScheduledCheck($dryRun);
        $message = $result['message'] ?? 'Selesai.';

        if ($result['success'] ?? false) {
            $this->info($message);

            return 0;
        }

        $this->warn($message);

        return ($result['status'] ?? '') === 'locked' ? 0 : 1;
    }
}

<?php

namespace App\Console\Commands;

use App\Services\WeatherBroadcastService;
use Illuminate\Console\Command;

class CheckEarthquakeAlerts extends Command
{
    protected $signature = 'app:check-earthquake-alerts {--dry-run : Simulasi tanpa mengirim pesan ke WhatsApp}';

    protected $description = 'Cek info gempa bumi BMKG TEWS (filter jarak Haversine) dan broadcast satu arah ke grup WhatsApp aktif';

    public function handle(WeatherBroadcastService $broadcastService): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $this->info($dryRun ? 'Menjalankan simulasi cek gempa BMKG TEWS (dry-run)...' : 'Memeriksa gempa bumi BMKG TEWS...');

        $result = $broadcastService->runEarthquakeCheck($dryRun);
        $this->info($result['message'] ?? 'Selesai.');

        return ($result['success'] ?? false) || ($result['status'] ?? '') === 'locked' ? 0 : 1;
    }
}

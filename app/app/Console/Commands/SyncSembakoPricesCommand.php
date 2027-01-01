<?php

namespace App\Console\Commands;

use App\Services\Economy\SembakoSyncService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class SyncSembakoPricesCommand extends Command
{
    protected $signature = 'sembako:sync-prices
        {--date= : Tanggal target YYYY-MM-DD (default: hari ini WIB)}
        {--lookback=4 : Maksimal hari mundur otomatis saat hari libur / data pagi belum masuk}
        {--source= : Paksa sumber data (bapanas | siskaperbapo | auto)}';

    protected $description = 'Sinkronisasi otomatis harga bahan pokok (sembako) harian dari Panel Harga Bapanas / SISKAPERBAPO Jatim';

    public function handle(SembakoSyncService $syncService): int
    {
        $targetDate = $this->option('date') ? trim((string) $this->option('date')) : null;
        $lookback = max(0, min(10, (int) $this->option('lookback')));
        $sourceOverride = $this->option('source') ? trim((string) $this->option('source')) : null;

        $this->info('Menarik data harga bahan pokok harian...');

        try {
            $result = $syncService->sync($targetDate, $lookback, $sourceOverride);

            $usedSource = strtoupper((string) ($result['source'] ?? 'BAPANAS'));
            $this->info("✓ Sinkronisasi berhasil [{$usedSource}] (Tanggal efektif: {$result['effective_date']}).");
            $this->line("  Pasar acuan aktif : {$result['active_market_name']} (kode: {$result['active_market_code']})");

            foreach ($result['synced_counts'] as $scope => $count) {
                $this->line("  Scope [{$scope}]       : {$count} komoditas tersimpan");
            }

            if (! empty($result['stale_warning'])) {
                $this->warn("  Catatan kesegaran : {$result['stale_warning']}");
            }

            return self::SUCCESS;
        } catch (\Throwable $e) {
            Log::warning('SEMBAKO_SYNC_COMMAND_FAILED', [
                'error' => $e->getMessage(),
                'date' => $targetDate,
                'source' => $sourceOverride,
            ]);
            $this->error('✗ Gagal sinkronisasi harga bahan pokok: '.$e->getMessage());

            return self::FAILURE;
        }
    }
}

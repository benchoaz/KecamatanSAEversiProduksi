<?php

namespace App\Console\Commands;

use App\Services\ProbolinggoOfficialsService;
use Illuminate\Console\Command;

class SyncProbolinggoOfficials extends Command
{
    protected $signature = 'probolinggo:sync-pejabat {--force : Paksa ekstraksi ulang meskipun hash PDF belum berubah}';

    protected $description = 'Sinkronisasi otomatis daftar nama pejabat terbaru Kabupaten Probolinggo dari https://probolinggokab.go.id';

    public function handle(ProbolinggoOfficialsService $service): int
    {
        $this->info('Mengecek pembaruan daftar pejabat dari https://probolinggokab.go.id ...');

        try {
            $result = $service->sync((bool) $this->option('force'));

            if ($result['updated']) {
                $this->info("✓ Berhasil memperbarui {$result['count']} data pejabat (Update Pemkab: {$result['last_updated']}).");
            } else {
                $this->info("✓ Data pejabat sudah paling mutakhir ({$result['count']} pejabat, Update Pemkab: {$result['last_updated']}).");
            }
            $this->line('  Camat Besuk saat ini : '.($result['camat_besuk'] ?? '-'));
            $this->line('  Sumber PDF resmi     : '.$result['pdf_url']);

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('✗ Gagal sinkronisasi pejabat: '.$e->getMessage());

            return self::FAILURE;
        }
    }
}

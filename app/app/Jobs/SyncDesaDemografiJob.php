<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class SyncDesaDemografiJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 240;

    public function handle(): void
    {
        $lock = Cache::lock('sync_desa_demografi_lock', 300);
        if (! $lock->get()) {
            return;
        }

        try {
            $totalDesa = \App\Models\Desa::count();
            Cache::put('sync_desa_demografi_status', [
                'state' => 'running',
                'started_at' => now()->toIso8601String(),
                'message' => "Sedang menyinkronkan statistik {$totalDesa} desa dari API Tatadesa...",
            ], 3600);

            Artisan::call('desa:sync-demografi', ['--from-job' => true]);
            $output = trim((string) Artisan::output());
            Cache::forget('landing_statistik_desas');

            $updatedCount = preg_match_all('/Updated\s*\(/i', $output) ?: 0;

            Cache::put('sync_desa_demografi_status', [
                'state' => 'completed',
                'finished_at' => now()->toIso8601String(),
                'message' => "Sinkronisasi selesai ({$updatedCount}/{$totalDesa} desa berhasil diperbarui).",
            ], 86400);
        } catch (\Throwable $e) {
            Log::error('[SyncDesaDemografiJob] Failed: '.$e->getMessage());
            Cache::put('sync_desa_demografi_status', [
                'state' => 'failed',
                'finished_at' => now()->toIso8601String(),
                'message' => 'Sinkronisasi gagal: '.$e->getMessage(),
            ], 3600);
        } finally {
            optional($lock)->release();
        }
    }
}

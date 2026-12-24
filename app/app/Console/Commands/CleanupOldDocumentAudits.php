<?php

namespace App\Console\Commands;

use App\Models\DocumentScreening;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class CleanupOldDocumentAudits extends Command
{
    protected $signature = 'app:cleanup-document-audits {--days=30 : Hapus berkas fisik audit dokumen lebih lama dari N hari}';

    protected $description = 'Menghapus file fisik sementara audit dokumen (KTP/KK) yang melampaui masa retensi sambil menjaga riwayat audit.';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $cutoff = now()->subDays($days);

        $rows = DocumentScreening::whereNull('public_service_id')
            ->whereNotNull('uploaded_file_path')
            ->where('created_at', '<', $cutoff)
            ->get();

        $deleted = 0;
        foreach ($rows as $row) {
            $path = (string) $row->uploaded_file_path;
            if ($path !== '' && ! str_contains($path, '..') && Storage::disk('local')->exists($path)) {
                Storage::disk('local')->delete($path);
                $deleted++;
            }
            $row->update(['uploaded_file_path' => null]);
        }

        $this->info("Pembersihan selesai: {$deleted} berkas fisik audit lebih lama dari {$days} hari telah dihapus.");

        return self::SUCCESS;
    }
}

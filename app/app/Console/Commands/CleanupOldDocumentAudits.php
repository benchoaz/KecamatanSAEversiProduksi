<?php

namespace App\Console\Commands;

use App\Models\DocumentScreening;
use App\Models\PublicService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class CleanupOldDocumentAudits extends Command
{
    protected $signature = 'app:cleanup-document-audits {--days=7 : Fallback retensi hari bila purge_after_at belum terisi}';

    protected $description = 'Auto-purge file fisik & PII audit dokumen serta file PDF hasil Dukcapil yang melewati batas retensi privasi.';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $now = now();
        $fallbackCutoff = $now->copy()->subDays($days);

        // 1. Purge standalone document_screenings (file + PII, keep anonymous audit trail + SHA-256)
        $audits = DocumentScreening::whereNull('public_service_id')
            ->whereNull('pii_purged_at')
            ->where(function ($q) use ($now, $fallbackCutoff) {
                $q->where(function ($q2) use ($now) {
                    $q2->whereNotNull('purge_after_at')
                        ->where('purge_after_at', '<=', $now);
                })->orWhere(function ($q3) use ($fallbackCutoff) {
                    $q3->whereNull('purge_after_at')
                        ->where('created_at', '<', $fallbackCutoff);
                });
            })
            ->get();

        $purgedAudits = 0;
        foreach ($audits as $row) {
            self::purgeAuditPii($row);
            $purgedAudits++;
        }

        // 2. Purge Dukcapil result PDFs on public_services (3 days after first download OR 14 days if never downloaded)
        $services = PublicService::whereNotNull('result_file_path')
            ->whereNull('result_purged_at')
            ->where(function ($q) use ($now) {
                $q->where(function ($q2) use ($now) {
                    $q2->whereNotNull('result_downloaded_at')
                        ->where('result_downloaded_at', '<=', $now->copy()->subDays(3));
                })->orWhere(function ($q3) use ($now) {
                    $q3->whereNull('result_downloaded_at')
                        ->where(function ($q4) use ($now) {
                            $q4->where(function ($q5) use ($now) {
                                $q5->whereNotNull('result_expires_at')
                                    ->where('result_expires_at', '<=', $now->copy()->subDays(7));
                            })->orWhere('created_at', '<=', $now->copy()->subDays(14));
                        });
                });
            })
            ->get();

        $purgedResults = 0;
        foreach ($services as $svc) {
            $path = (string) $svc->result_file_path;
            if ($path !== '' && ! str_contains($path, '..')) {
                if (Storage::disk('local')->exists($path)) {
                    Storage::disk('local')->delete($path);
                }
                if (Storage::disk('public')->exists($path)) {
                    Storage::disk('public')->delete($path);
                }
            }
            $svc->update([
                'result_file_path' => null,
                'result_purged_at' => $now,
            ]);
            $purgedResults++;
        }

        // 3. Purge citizen requirement attachments on completed tickets older than 30 days (keep ticket & anonymous audit history)
        $completedCutoff = $now->copy()->subDays(30);
        $oldAttachments = \App\Models\PublicServiceAttachment::whereHas('publicService', function ($q) use ($completedCutoff) {
            $q->where('status', PublicService::STATUS_SELESAI)
                ->where('updated_at', '<=', $completedCutoff);
        })->whereNotNull('file_path')->where('file_path', '!=', '')->get();

        $purgedAttachments = 0;
        foreach ($oldAttachments as $att) {
            $p = (string) $att->file_path;
            if ($p !== '' && ! str_contains($p, '..')) {
                $removed = false;
                if (Storage::disk('local')->exists($p)) {
                    Storage::disk('local')->delete($p);
                    $removed = true;
                }
                if (Storage::disk('public')->exists($p)) {
                    Storage::disk('public')->delete($p);
                    $removed = true;
                }
                if ($removed) {
                    $purgedAttachments++;
                }
            }
            $att->update(['file_path' => '']);
        }

        $this->info("Auto-purge privasi selesai: {$purgedAudits} audit dokumen (file+PII), {$purgedResults} PDF hasil Dukcapil, & {$purgedAttachments} lampiran tiket selesai (>30 hari) dibersihkan.");

        return self::SUCCESS;
    }

    /**
     * Reusable helper to purge physical file + PII fields from a DocumentScreening while preserving anonymous audit metadata.
     */
    public static function purgeAuditPii(DocumentScreening $row): void
    {
        $path = (string) ($row->uploaded_file_path ?? '');
        if ($path !== '' && ! str_contains($path, '..') && Storage::disk('local')->exists($path)) {
            Storage::disk('local')->delete($path);
        }

        $res = is_array($row->result_json) ? $row->result_json : [];
        if (isset($res['data_ekstraksi'])) {
            $res['data_ekstraksi'] = [
                'jenis_dokumen' => $row->jenis_dokumen ?: 'Dokumen',
                'catatan' => 'Data pribadi telah dimusnahkan otomatis sesuai kebijakan privasi.',
            ];
        }

        $row->update([
            'uploaded_file_path' => null,
            'original_filename' => mb_substr(($row->jenis_dokumen ?: 'Dokumen').' (data pribadi dihapus)', 0, 255),
            'ekstraksi_json' => null,
            'result_json' => $res,
            'pii_purged_at' => now(),
        ]);
    }
}

<?php

namespace App\Actions\Pelayanan;

use App\Models\DesaConfirmation;
use App\Models\PublicService;
use App\Models\PublicServiceHistory;
use App\Models\User;
use App\Models\WorkDirectory;
use App\Services\DocumentForensics\DocumentPreprocessorService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Action atomik untuk memperbarui status pelayanan publik beserta
 * riwayat, override desa, berkas PDF hasil layanan, dan sinkronisasi WorkDirectory.
 */
class UpdatePublicServiceStatusAction
{
    /**
     * @param  array<string, mixed>  $data
     * @return array{complaint: PublicService, pdf_warnings: array<int, string>}
     */
    public function execute(
        PublicService $complaint,
        array $data,
        ?UploadedFile $resultFile,
        ?User $actor,
        ?string $overrideReason = null
    ): array {
        $oldStatus = $complaint->status;
        $completionType = $data['completion_type'] ?? null;
        $publicResponse = $completionType === 'whatsapp'
            ? ($data['wa_reply_text'] ?? null)
            : ($data['public_response'] ?? null);

        $updateData = [
            'status' => $data['status'],
            'internal_notes' => $data['internal_notes'] ?? null,
            'public_response' => $publicResponse,
            'handled_by' => $actor?->id,
            'handled_at' => now(),
            'completion_type' => $completionType,
            'ready_at' => $data['ready_at'] ?? null,
            'pickup_person' => $data['pickup_person'] ?? null,
            'pickup_notes' => $data['pickup_notes'] ?? null,
        ];

        $pdfPrecheckWarnings = [];
        if ($resultFile) {
            $path = $resultFile->store('private/public_services/results', 'local');
            $updateData['result_file_path'] = $path;
            $updateData['result_expires_at'] = now()->addDays(7);
            $updateData['result_downloaded_at'] = null;
            $updateData['result_download_count'] = 0;
            $updateData['result_purged_at'] = null;

            try {
                $absPdf = Storage::disk('local')->path($path);
                $precheck = app(DocumentPreprocessorService::class)
                    ->verifyDukcapilResultPdf($absPdf, $complaint->nama_pemohon, $complaint->nik ?? null);
                $pdfPrecheckWarnings = $precheck['warnings'] ?? [];
            } catch (\Throwable) {
                // Non-blocking pre-check
            }
        }

        if (! empty($publicResponse)) {
            $updateData['responded_at'] = now();
        }

        DB::transaction(function () use ($complaint, $updateData, $oldStatus, $data, $publicResponse, $completionType, $actor, $overrideReason) {
            if ($overrideReason !== null && $overrideReason !== '') {
                DesaConfirmation::create([
                    'public_service_id' => $complaint->id,
                    'desa_id' => $complaint->desa_id,
                    'operator_id' => null,
                    'decision' => 'override',
                    'reason' => $overrideReason,
                    'responded_from' => $actor?->username ?? 'admin',
                    'channel' => 'override',
                    'responded_at' => now(),
                    'meta' => ['user_id' => $actor?->id],
                ]);
            }

            $complaint->update($updateData);

            PublicServiceHistory::create([
                'public_service_id' => $complaint->id,
                'user_id' => $actor?->id,
                'status_from' => $oldStatus,
                'status_to' => $data['status'],
                'comment' => $data['internal_notes'] ?? null,
                'action_type' => 'status_update',
                'metadata' => [
                    'public_response' => $publicResponse,
                    'completion_type' => $completionType,
                ],
            ]);

            if (in_array($complaint->category, [PublicService::CATEGORY_UMKM, PublicService::CATEGORY_PEKERJAAN], true)) {
                $workDir = WorkDirectory::where('contact_phone', $complaint->whatsapp)
                    ->where('display_name', $complaint->nama_pemohon)
                    ->latest()
                    ->first();

                if ($workDir && $data['status'] === PublicService::STATUS_SELESAI) {
                    $workDir->update(['status' => 'active', 'is_verified' => true]);
                } elseif ($workDir && $data['status'] === PublicService::STATUS_DITOLAK) {
                    $workDir->update(['status' => 'inactive', 'is_verified' => false]);
                }
            }
        });

        return [
            'complaint' => $complaint->fresh(),
            'pdf_warnings' => $pdfPrecheckWarnings,
        ];
    }
}

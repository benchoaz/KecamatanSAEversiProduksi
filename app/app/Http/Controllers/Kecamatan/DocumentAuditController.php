<?php

namespace App\Http\Controllers\Kecamatan;

use App\Http\Controllers\Controller;
use App\Models\AppProfile;
use App\Models\DocumentScreening;
use App\Services\DocumentForensics\DocumentAuditPipelineService;
use App\Services\DocumentForensics\ForensicClientService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class DocumentAuditController extends Controller
{
    public function index(ForensicClientService $forensicClient)
    {
        $profile = AppProfile::first();
        $forensicHealth = $forensicClient->health();

        $audits = DocumentScreening::with(['screener', 'decider'])
            ->whereNull('public_service_id')
            ->latest()
            ->paginate(10);

        $latestAudit = $audits->first();

        $consensusProviders = DocumentAuditPipelineService::CONSENSUS_PROVIDERS;
        $consensusActive = ($profile?->document_ai_consensus_provider ?? 'none') !== 'none'
            && ! empty($profile?->document_ai_consensus_key);

        return view('kecamatan.pelayanan.audit_dokumen', compact(
            'profile',
            'forensicHealth',
            'audits',
            'latestAudit',
            'consensusProviders',
            'consensusActive'
        ));
    }

    public function analyze(Request $request, DocumentAuditPipelineService $pipeline)
    {
        $validated = $request->validate([
            'document' => 'required|file|mimes:jpg,jpeg,png,webp,pdf|max:10240',
            'jenis_layanan' => 'nullable|string|max:120',
            'nik' => 'nullable|string|max:20',
            'catatan_petugas' => 'nullable|string|max:500',
        ], [
            'document.required' => 'Pilih atau tarik file dokumen (JPG, PNG, WebP, atau PDF) terlebih dahulu.',
            'document.mimes' => 'Format file harus JPG, PNG, WebP, atau PDF.',
            'document.max' => 'Ukuran file maksimal 10 MB.',
        ]);

        $lock = Cache::lock('standalone_doc_audit_user_'.auth()->id(), 90);
        if (! $lock->get()) {
            return response()->json([
                'success' => false,
                'message' => 'Pemeriksaan dokumen Anda sebelumnya masih berjalan. Mohon tunggu sebentar.',
            ], 429);
        }

        $storedRel = null;
        try {
            $file = $request->file('document');
            $mime = $file->getMimeType() ?: $file->getClientMimeType() ?: 'application/octet-stream';
            if ($mime === 'image/jpg') {
                $mime = 'image/jpeg';
            }

            $ext = match ($mime) {
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
                'application/pdf' => 'pdf',
                default => strtolower($file->getClientOriginalExtension()),
            };

            if (! in_array($ext, ['jpg', 'png', 'webp', 'pdf'], true)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Format file tidak didukung. Gunakan JPG, PNG, WebP, atau PDF.',
                ], 422);
            }

            if ($ext !== 'pdf' && @getimagesize($file->getRealPath()) === false) {
                return response()->json([
                    'success' => false,
                    'message' => 'File gambar tampak rusak atau tidak dapat dibaca. Silakan unggah ulang.',
                ], 422);
            }

            $dir = 'document_audits/'.now()->format('Y/m');
            $filename = 'audit_'.Str::random(24).'.'.$ext;
            $storedRel = $file->storeAs($dir, $filename, 'local');
            $absPath = Storage::disk('local')->path($storedRel);

            $screening = $pipeline->auditUploadedFile(
                $storedRel,
                $absPath,
                $file->getClientOriginalName(),
                $mime,
                [
                    'jenis_layanan' => $validated['jenis_layanan'] ?? null,
                    'nik' => $validated['nik'] ?? null,
                    'catatan_petugas' => $validated['catatan_petugas'] ?? null,
                ],
                auth()->id()
            );

            return response()->json([
                'success' => true,
                'audit' => $this->formatAuditResponse($screening),
            ]);
        } catch (RuntimeException $e) {
            if ($storedRel && Storage::disk('local')->exists($storedRel)) {
                Storage::disk('local')->delete($storedRel);
            }

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            if ($storedRel && Storage::disk('local')->exists($storedRel)) {
                Storage::disk('local')->delete($storedRel);
            }
            Log::error('[DocumentAuditController] analyze failed', [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi gangguan teknis saat mengaudit dokumen. Silakan coba kembali.',
            ], 500);
        } finally {
            $lock->release();
        }
    }

    public function show(int $id)
    {
        $screening = DocumentScreening::with(['screener', 'decider'])
            ->whereNull('public_service_id')
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'audit' => $this->formatAuditResponse($screening),
        ]);
    }

    public function saveDecision(Request $request, int $id)
    {
        $screening = DocumentScreening::whereNull('public_service_id')->findOrFail($id);

        $validated = $request->validate([
            'keputusan_petugas' => 'required|in:diterima,perlu_verifikasi_fisik,ditolak',
            'keputusan_catatan' => 'nullable|string|max:500',
        ]);

        $screening->update([
            'keputusan_petugas' => $validated['keputusan_petugas'],
            'keputusan_catatan' => $validated['keputusan_catatan'] ?? null,
            'keputusan_oleh' => auth()->id(),
            'keputusan_at' => now(),
        ]);

        $screening->load(['screener', 'decider']);

        return response()->json([
            'success' => true,
            'message' => 'Keputusan petugas berhasil dicatat.',
            'audit' => $this->formatAuditResponse($screening),
        ]);
    }

    public function preview(int $id)
    {
        $screening = DocumentScreening::whereNull('public_service_id')->findOrFail($id);
        $rel = (string) $screening->uploaded_file_path;

        if ($rel === '' || str_contains($rel, '..') || ! Storage::disk('local')->exists($rel)) {
            abort(404, 'File dokumen tidak ditemukan.');
        }

        $full = Storage::disk('local')->path($rel);

        return response()->file($full, [
            'Content-Type' => $screening->file_mime ?: mime_content_type($full) ?: 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="dokumen_audit_'.$screening->id.'"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(int $id)
    {
        $screening = DocumentScreening::whereNull('public_service_id')->findOrFail($id);
        if (! empty($screening->uploaded_file_path) && Storage::disk('local')->exists($screening->uploaded_file_path)) {
            Storage::disk('local')->delete($screening->uploaded_file_path);
        }
        $screening->delete();

        return redirect()->route('kecamatan.pelayanan.audit-dokumen.index')
            ->with('success', 'Riwayat audit beserta file dokumen sementara telah dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function formatAuditResponse(DocumentScreening $s): array
    {
        $normalizedStatus = DocumentScreening::normalizeAdvisoryStatus($s->status_final);
        $res = $s->result_json ?? [];
        // Normalize legacy rows where `skor` stored risk score (0=good) instead of skor_kewajaran (100=good)
        $displayScore = isset($res['skor_kewajaran'])
            ? (int) $res['skor_kewajaran']
            : max(0, min(100, 100 - (int) $s->skor));

        return [
            'id' => $s->id,
            'original_filename' => $s->original_filename,
            'file_mime' => $s->file_mime,
            'is_pdf' => $s->file_mime === 'application/pdf',
            'preview_url' => route('kecamatan.pelayanan.audit-dokumen.preview', $s->id),
            'decision_url' => route('kecamatan.pelayanan.audit-dokumen.decision', $s->id),
            'destroy_url' => route('kecamatan.pelayanan.audit-dokumen.destroy', $s->id),
            'status_final' => $normalizedStatus,
            'status_label' => DocumentScreening::advisoryLabel($normalizedStatus),
            'disclaimer' => $res['disclaimer'] ?? DocumentAuditPipelineService::ADVISORY_DISCLAIMER,
            'skor_kewajaran' => $displayScore,
            'skor_risiko' => $res['skor_risiko'] ?? (100 - $displayScore),
            'skor_breakdown' => $res['skor_breakdown'] ?? [],
            'keyakinan' => $s->keyakinan,
            'tipe_dokumen_fisik' => $s->tipe_dokumen_fisik ?: $s->bentuk_dokumen,
            'jenis_dokumen' => $s->jenis_dokumen,
            'model_used' => $s->model_used,
            'ai_tokens_used' => $s->ai_tokens_used,
            'consensus_used' => (bool) $s->consensus_used,
            'consensus_provider' => $s->consensus_provider,
            'kelengkapan_bukti' => $s->kelengkapan_bukti ?: ($res['kelengkapan_bukti'] ?? []),
            'keputusan_petugas' => $s->keputusan_petugas,
            'keputusan_catatan' => $s->keputusan_catatan,
            'keputusan_oleh_nama' => $s->decider?->nama_lengkap ?? $s->decider?->username,
            'keputusan_at_formatted' => $s->keputusan_at?->timezone('Asia/Jakarta')->format('d M Y, H:i').($s->keputusan_at ? ' WIB' : ''),
            'screened_by' => $s->screener?->nama_lengkap ?? $s->screener?->username ?? 'Petugas',
            'created_at_formatted' => $s->created_at?->timezone('Asia/Jakarta')->format('d M Y, H:i').' WIB',
            'result' => $res,
        ];
    }
}

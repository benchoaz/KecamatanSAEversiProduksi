<?php

namespace App\Http\Controllers\Kecamatan;

use App\Console\Commands\CleanupOldDocumentAudits;
use App\Helpers\AuditHelper;
use App\Http\Controllers\Controller;
use App\Models\AppProfile;
use App\Models\DocumentScreening;
use App\Services\DocumentForensics\CrossDocumentMatchService;
use App\Services\DocumentForensics\DocumentAuditPipelineService;
use App\Services\DocumentForensics\DocumentPreprocessorService;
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

        $tokensToday = (int) DocumentScreening::whereNull('public_service_id')
            ->whereDate('created_at', today())
            ->sum('ai_tokens_used');
        $tokensThisMonth = (int) DocumentScreening::whereNull('public_service_id')
            ->whereYear('created_at', now()->year)
            ->whereMonth('created_at', now()->month)
            ->sum('ai_tokens_used');

        return view('kecamatan.pelayanan.audit_dokumen', compact(
            'profile',
            'forensicHealth',
            'audits',
            'latestAudit',
            'consensusProviders',
            'consensusActive',
            'tokensToday',
            'tokensThisMonth'
        ));
    }

    public function analyze(Request $request, DocumentAuditPipelineService $pipeline)
    {
        $validated = $request->validate([
            'document' => 'required|file|mimes:jpg,jpeg,png,webp,pdf|max:10240',
            'jenis_layanan' => 'nullable|string|max:120',
            'nik' => 'nullable|string|max:20',
            'catatan_petugas' => 'nullable|string|max:500',
            'pdf_page' => 'nullable|integer|min:1|max:10',
            'force_recheck' => 'nullable|boolean',
            'bundle_key' => ['nullable', 'string', 'max:48', 'regex:/^[a-zA-Z0-9_\-]+$/'],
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

            if ($ext !== 'pdf') {
                $imgInfo = @getimagesize($file->getRealPath());
                if ($imgInfo === false) {
                    return response()->json([
                        'success' => false,
                        'message' => 'File gambar tampak rusak atau tidak dapat dibaca. Silakan unggah ulang.',
                    ], 422);
                }
                if (($imgInfo[0] ?? 0) < 320 || ($imgInfo[1] ?? 0) < 320) {
                    return response()->json([
                        'success' => false,
                        'message' => "Resolusi foto terlalu rendah ({$imgInfo[0]}×{$imgInfo[1]} px). Minimal 320×320 px agar teks terbaca jelas — mohon minta foto ulang yang lebih dekat & fokus.",
                    ], 422);
                }
            }

            // Zero-token duplicate SHA-256 check (blocks silent re-submission of previously REJECTED documents)
            $bundleKey = ! empty($validated['bundle_key']) ? trim((string) $validated['bundle_key']) : null;
            $sha256 = @hash_file('sha256', $file->getRealPath()) ?: null;
            $previousAuditNote = null;
            if ($sha256) {
                $prevAudit = DocumentScreening::with('decider')
                    ->whereNull('public_service_id')
                    ->where('file_sha256', $sha256)
                    ->latest()
                    ->first();

                if ($prevAudit) {
                    $prevDate = $prevAudit->created_at?->timezone('Asia/Jakarta')->format('d M Y, H:i').' WIB';
                    $prevOfficer = $prevAudit->decider?->nama_lengkap ?? $prevAudit->decider?->username ?? 'Petugas';
                    if ($prevAudit->keputusan_petugas === 'ditolak' && ! $request->boolean('force_recheck')) {
                        return response()->json([
                            'success' => false,
                            'duplicate_rejected' => true,
                            'previous_audit_id' => $prevAudit->id,
                            'previous_show_url' => route('kecamatan.pelayanan.audit-dokumen.show', $prevAudit->id),
                            'message' => "Peringatan: Berkas identik (SHA-256 sama) pernah diperiksa pada {$prevDate} dan DITOLAK oleh {$prevOfficer}. Tinjau riwayat sebelumnya atau klik 'Tetap Periksa Ulang' bila diperlukan.",
                        ], 409);
                    }
                    $canReuseInContext = ($bundleKey === null) || ($prevAudit->bundle_key === $bundleKey);
                    if ($canReuseInContext
                        && ! $request->boolean('force_recheck')
                        && $prevAudit->status_final !== DocumentScreening::STATUS_CANNOT_ASSESS
                        && is_array($prevAudit->result_json)
                        && ! empty($prevAudit->result_json)) {
                        return response()->json([
                            'success' => true,
                            'reused_duplicate' => true,
                            'previous_audit_id' => $prevAudit->id,
                            'message' => "Berkas identik (SHA-256 sama) pernah diaudit pada {$prevDate}. Menampilkan hasil pemeriksaan sebelumnya untuk menghemat token AI.",
                            'audit' => $this->formatAuditResponse($prevAudit),
                        ]);
                    }
                    $decText = $prevAudit->keputusan_petugas ? str_replace('_', ' ', $prevAudit->keputusan_petugas) : 'belum diputuskan';
                    $previousAuditNote = "Catatan duplikat: Berkas identik ini sebelumnya pernah diaudit pada {$prevDate} (keputusan petugas: {$decText}).";
                }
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
                    'pdf_page' => (int) ($validated['pdf_page'] ?? 1),
                    'previous_audit_note' => $previousAuditNote,
                ],
                auth()->id(),
                null,
                null,
                $bundleKey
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

    public function bundleSummary(string $bundleKey, CrossDocumentMatchService $matcher)
    {
        $screenings = DocumentScreening::with(['screener', 'decider'])
            ->whereNull('public_service_id')
            ->where('bundle_key', $bundleKey)
            ->orderBy('id')
            ->get();

        $bundle = $matcher->analyzeScreenings($screenings);
        $bundle['bundle_key'] = $bundleKey;
        $bundle['documents'] = array_map(static function (array $doc): array {
            $doc['show_url'] = ! empty($doc['id'])
                ? route('kecamatan.pelayanan.audit-dokumen.show', $doc['id'])
                : null;

            return $doc;
        }, $bundle['documents']);

        return response()->json([
            'success' => true,
            'bundle' => $bundle,
        ]);
    }

    public function saveDecision(Request $request, int $id)
    {
        $screening = DocumentScreening::whereNull('public_service_id')->findOrFail($id);

        $validated = $request->validate([
            'keputusan_petugas' => 'required|in:diterima,perlu_verifikasi_fisik,ditolak',
            'keputusan_catatan' => 'nullable|string|max:500',
            'verifikasi_qr' => 'nullable|boolean',
            'verifikasi_siak' => 'nullable|boolean',
            'verifikasi_fisik' => 'nullable|boolean',
        ]);

        $qrChecked = (bool) ($validated['verifikasi_qr'] ?? false);
        $siakChecked = (bool) ($validated['verifikasi_siak'] ?? false);
        $fisikChecked = (bool) ($validated['verifikasi_fisik'] ?? false);
        $hasOfficerSourceCheck = $qrChecked || $siakChecked || $fisikChecked;

        if ($validated['keputusan_petugas'] === 'diterima'
            && ! $screening->isCryptoSourceVerified()
            && ! $hasOfficerSourceCheck) {
            return response()->json([
                'success' => false,
                'message' => 'Untuk memilih "Diterima", centang minimal 1 bukti verifikasi sumber (isi portal QR cocok dengan Nama/NIK, sudah cek SIAK/Dukcapil, atau sudah cocokkan dokumen fisik asli).',
            ], 422);
        }

        // Set privacy auto-purge timer based on officer decision: 24h if accepted, 7d if rejected/needs physical check
        $purgeAfter = $validated['keputusan_petugas'] === 'diterima'
            ? now()->addHours(24)
            : now()->addDays(7);

        $old = [
            'keputusan_petugas' => $screening->keputusan_petugas,
            'verifikasi_sumber_json' => $screening->verifikasi_sumber_json,
            'purge_after_at' => $screening->purge_after_at?->toIso8601String(),
        ];

        $officerName = auth()->user()?->nama_lengkap ?? auth()->user()?->username ?? 'Petugas';
        $verifikasiSumber = $hasOfficerSourceCheck ? [
            'qr_checked' => $qrChecked,
            'siak_checked' => $siakChecked,
            'fisik_checked' => $fisikChecked,
            'verified_by' => auth()->id(),
            'verified_by_name' => $officerName,
            'verified_at' => now()->toIso8601String(),
        ] : null;

        $screening->update([
            'keputusan_petugas' => $validated['keputusan_petugas'],
            'keputusan_catatan' => $validated['keputusan_catatan'] ?? null,
            'verifikasi_sumber_json' => $verifikasiSumber,
            'keputusan_oleh' => auth()->id(),
            'keputusan_at' => now(),
            'purge_after_at' => $screening->pii_purged_at ? $screening->purge_after_at : $purgeAfter,
        ]);

        AuditHelper::log('audit_dokumen_decision', 'document_screenings', $screening->id, $old, [
            'keputusan_petugas' => $validated['keputusan_petugas'],
            'verifikasi_sumber_json' => $verifikasiSumber,
            'purge_after_at' => $screening->purge_after_at?->toIso8601String(),
        ]);

        $screening->load(['screener', 'decider']);

        return response()->json([
            'success' => true,
            'message' => 'Keputusan petugas berhasil dicatat.',
            'audit' => $this->formatAuditResponse($screening),
        ]);
    }

    public function purgeNow(int $id)
    {
        $screening = DocumentScreening::whereNull('public_service_id')->findOrFail($id);

        if (! $screening->pii_purged_at) {
            CleanupOldDocumentAudits::purgeAuditPii($screening);
            AuditHelper::log('audit_dokumen_purge_pii', 'document_screenings', $screening->id, null, [
                'purged_by' => auth()->id(),
            ]);
        }

        $screening->refresh()->load(['screener', 'decider']);

        return response()->json([
            'success' => true,
            'message' => 'Berkas fisik dan data pribadi berhasil dimusnahkan. Jejak audit anonim tetap tersimpan.',
            'audit' => $this->formatAuditResponse($screening),
        ]);
    }

    public function preview(int $id, DocumentPreprocessorService $preprocessor)
    {
        $screening = DocumentScreening::whereNull('public_service_id')->findOrFail($id);
        $rel = (string) $screening->uploaded_file_path;

        if ($rel === '' || str_contains($rel, '..') || ! Storage::disk('local')->exists($rel)) {
            abort(404, 'File dokumen sudah dihapus atau tidak ditemukan.');
        }

        AuditHelper::log('audit_dokumen_preview', 'document_screenings', $screening->id, null, [
            'ip' => request()->ip(),
            'mime' => $screening->file_mime,
        ]);

        $full = Storage::disk('local')->path($rel);
        $mime = $screening->file_mime ?: mime_content_type($full) ?: 'application/octet-stream';
        $officerName = auth()->user()?->nama_lengkap ?? auth()->user()?->username ?? ('User#'.auth()->id());
        $regionLabel = strtoupper(appProfile()->full_region_name ?: 'KECAMATAN');
        $wmText = 'AUDIT '.$regionLabel.' | '.strtoupper(mb_substr($officerName, 0, 24)).' | '.now()->timezone('Asia/Jakarta')->format('d/m/Y H:i');

        $sourceImagePath = $full;
        $tempToClean = [];
        if ($mime === 'application/pdf') {
            $rendered = $preprocessor->renderPdfToPng($full, 1, 150);
            if (! empty($rendered)) {
                $sourceImagePath = $rendered[0];
                $tempToClean = $rendered;
            } else {
                return response()->file($full, [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => 'inline; filename="dokumen_audit_'.$screening->id.'.pdf"',
                    'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
                    'Pragma' => 'no-cache',
                    'X-Content-Type-Options' => 'nosniff',
                ]);
            }
        }

        try {
            $watermarked = $this->renderWatermarkedPreviewJpeg($sourceImagePath, $wmText);
            if ($watermarked !== null) {
                return response($watermarked, 200, [
                    'Content-Type' => 'image/jpeg',
                    'Content-Disposition' => 'inline; filename="preview_audit_'.$screening->id.'.jpg"',
                    'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
                    'Pragma' => 'no-cache',
                    'X-Content-Type-Options' => 'nosniff',
                ]);
            }
        } finally {
            if (! empty($tempToClean)) {
                $preprocessor->cleanupTempFiles($tempToClean);
            }
        }

        return response()->file($full, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="dokumen_audit_'.$screening->id.'"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(int $id)
    {
        $screening = DocumentScreening::whereNull('public_service_id')->findOrFail($id);
        $user = auth()->user();
        $isSuperAdmin = $user && method_exists($user, 'hasRole') && $user->hasRole('Super Admin');

        if (! $isSuperAdmin && (int) $screening->screened_by !== (int) auth()->id()) {
            abort(403, 'Hanya petugas pembuat audit atau Super Admin yang dapat menghapus riwayat ini.');
        }

        if (! empty($screening->uploaded_file_path) && Storage::disk('local')->exists($screening->uploaded_file_path)) {
            Storage::disk('local')->delete($screening->uploaded_file_path);
        }

        AuditHelper::log('audit_dokumen_destroy', 'document_screenings', $screening->id, [
            'jenis_dokumen' => $screening->jenis_dokumen,
            'file_sha256' => $screening->file_sha256,
        ], null);

        $screening->delete();

        return redirect()->route('kecamatan.pelayanan.audit-dokumen.index')
            ->with('success', 'Riwayat audit beserta file dokumen sementara telah dihapus.');
    }

    /**
     * Render a dynamic watermarked JPEG copy on-the-fly via PHP GD so raw KTP/KK cannot be saved clean.
     */
    protected function renderWatermarkedPreviewJpeg(string $imagePath, string $watermarkText): ?string
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagejpeg')) {
            return null;
        }

        $bytes = @file_get_contents($imagePath);
        if ($bytes === false || $bytes === '') {
            return null;
        }

        $src = @imagecreatefromstring($bytes);
        if (! $src) {
            return null;
        }

        $w = imagesx($src);
        $h = imagesy($src);
        $maxDim = 1280;
        $longest = max($w, $h);
        if ($longest > $maxDim) {
            $scale = $maxDim / $longest;
            $nw = max(1, (int) round($w * $scale));
            $nh = max(1, (int) round($h * $scale));
            $dst = imagecreatetruecolor($nw, $nh);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
            imagedestroy($src);
            $src = $dst;
            $w = $nw;
            $h = $nh;
        }

        imagealphablending($src, true);
        $dark = imagecolorallocatealpha($src, 15, 23, 42, 82);
        $light = imagecolorallocatealpha($src, 255, 255, 255, 88);

        $font = 4;
        $stepY = max(90, (int) round($h / 5));
        $stepX = max(280, (int) round($w / 2));
        for ($y = 35; $y < $h; $y += $stepY) {
            $offsetX = (($y / $stepY) % 2 === 0) ? 20 : 120;
            for ($x = $offsetX; $x < $w; $x += $stepX) {
                imagestring($src, $font, $x + 1, $y + 1, $watermarkText, $light);
                imagestring($src, $font, $x, $y, $watermarkText, $dark);
            }
        }

        ob_start();
        imagejpeg($src, null, 82);
        $out = ob_get_clean();
        imagedestroy($src);

        return is_string($out) && $out !== '' ? $out : null;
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

        $hasFile = ! empty($s->uploaded_file_path)
            && ! str_contains((string) $s->uploaded_file_path, '..')
            && Storage::disk('local')->exists((string) $s->uploaded_file_path);

        return [
            'id' => $s->id,
            'original_filename' => $s->original_filename,
            'file_mime' => $s->file_mime,
            'is_pdf' => $s->file_mime === 'application/pdf',
            'has_file' => $hasFile,
            'file_sha256_short' => $s->file_sha256 ? substr($s->file_sha256, 0, 12) : null,
            'preview_url' => $hasFile ? route('kecamatan.pelayanan.audit-dokumen.preview', $s->id) : null,
            'decision_url' => route('kecamatan.pelayanan.audit-dokumen.decision', $s->id),
            'purge_url' => route('kecamatan.pelayanan.audit-dokumen.purge', $s->id),
            'destroy_url' => route('kecamatan.pelayanan.audit-dokumen.destroy', $s->id),
            'pii_purged_at_formatted' => $s->pii_purged_at?->timezone('Asia/Jakarta')->format('d M Y, H:i').($s->pii_purged_at ? ' WIB' : ''),
            'purge_after_formatted' => $s->purge_after_at?->timezone('Asia/Jakarta')->format('d M Y, H:i').($s->purge_after_at ? ' WIB' : ''),
            'status_final' => $normalizedStatus,
            'status_label' => ($normalizedStatus === DocumentScreening::STATUS_NO_INDICATION && $s->isCryptoSourceVerified())
                ? 'Terverifikasi TTE BSrE (Layak Dilanjutkan)'
                : (($normalizedStatus === DocumentScreening::STATUS_NO_INDICATION && $s->isOfficerSourceVerified())
                    ? 'Tampilan Wajar & Terverifikasi Petugas'
                    : DocumentScreening::advisoryLabel($normalizedStatus)),
            'is_source_verified' => $s->isSourceVerified(),
            'is_crypto_source_verified' => $s->isCryptoSourceVerified(),
            'verifikasi_sumber_petugas' => $s->verifikasi_sumber_json,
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

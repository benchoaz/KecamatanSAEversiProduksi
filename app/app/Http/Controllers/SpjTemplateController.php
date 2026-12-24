<?php

namespace App\Http\Controllers;

use App\Models\PembangunanDokumenSpj;
use App\Services\SpjTemplateService;
use Illuminate\Support\Facades\Response;

class SpjTemplateController extends Controller
{
    protected $templateService;

    public function __construct(SpjTemplateService $templateService)
    {
        $this->templateService = $templateService;
    }

    /**
     * Pastikan hanya admin kecamatan atau pemilik desa yang berhak mengakses SPJ.
     */
    private function authorizeSpjAccess(PembangunanDokumenSpj $spjDoc): void
    {
        $user = auth()->user();

        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        if ($user->isSuperAdmin() || $user->isOperatorKecamatan() || $user->isVerifikator()) {
            return;
        }

        $ownerDesaId = $spjDoc->pembangunanDesa?->desa_id;
        if ($ownerDesaId === null || (int) $ownerDesaId !== (int) $user->desa_id) {
            abort(403, 'Anda tidak memiliki izin untuk mengakses dokumen SPJ desa lain.');
        }
    }

    /**
     * Mengunduh draft dokumen SPJ.
     */
    public function downloadDraft($id)
    {
        $spjDoc = PembangunanDokumenSpj::with(['pembangunanDesa.desa', 'masterDokumen'])->findOrFail($id);
        $this->authorizeSpjAccess($spjDoc);

        $metadata = $this->templateService->generateDraftMetadata($spjDoc);
        $preview = $this->templateService->getDraftPreview($spjDoc);

        // Untuk demo, kita return sebagai file teks .txt yang mensimulasikan konten terisi
        $filename = str_replace('.pdf', '.txt', $metadata['filename']);

        return Response::make($preview, 200, [
            'Content-Type' => 'text/plain',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /**
     * Menghapus baris dokumen SPJ (hanya jika status masih pending/draft).
     */
    public function destroy($id)
    {
        $spjDoc = PembangunanDokumenSpj::with('pembangunanDesa')->findOrFail($id);
        $this->authorizeSpjAccess($spjDoc);

        if ($spjDoc->status !== 'pending') {
            return response()->json(['message' => 'Dokumen yang sudah diunggah/diverifikasi tidak dapat dihapus.'], 422);
        }

        $spjDoc->delete();

        return response()->json(['message' => 'Draft dokumen SPJ berhasil dihapus.']);
    }
}

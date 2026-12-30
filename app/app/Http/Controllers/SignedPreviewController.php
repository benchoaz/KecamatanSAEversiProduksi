<?php

namespace App\Http\Controllers;

use App\Models\Berita;
use App\Models\PublicService;
use App\Models\TrantibumKejadian;
use App\Models\Umkm;
use App\Models\UmkmBlastCampaign;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Unified hardened preview endpoint for temporary signed URLs (`/s/{type}/{id}`).
 * Supports both integer IDs and UUID strings (e.g. `umkm`).
 * Enforces no-store, noindex, no-referrer, and PII-free access logging.
 */
class SignedPreviewController extends Controller
{
    public function show(Request $request, string $type, string $id): Response
    {
        Log::info('SIGNED_PREVIEW_ACCESS', [
            'type' => $type,
            'id' => $id,
            'ip' => $request->ip(),
        ]);

        return match ($type) {
            'public_service', 'service' => $this->previewPublicService((int) $id),
            'result_pdf' => $this->previewResultPdf((int) $id),
            'security_snapshot' => $this->previewSecuritySnapshot(),
            'umkm' => $this->previewUmkm($id),
            'blast' => $this->previewBlast((int) $id),
            'berita' => $this->previewBerita((int) $id),
            'trantibum' => $this->previewTrantibum((int) $id),
            default => abort(404),
        };
    }

    protected function previewPublicService(int $id): Response
    {
        $service = PublicService::findOrFail($id);
        $nik = (string) ($service->nik ?? '');
        $maskedNik = strlen($nik) >= 8 ? substr($nik, 0, 4).'********'.substr($nik, -4) : '[masked]';

        $payload = [
            'tracking_code' => $service->tracking_code ?? $service->uuid,
            'category' => $service->category,
            'status' => $service->status,
            'nama_pemohon' => $service->nama_pemohon,
            'nik_masked' => $maskedNik,
            'desa_id' => $service->desa_id,
            'created_at' => $service->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB',
        ];

        return $this->applySecurityHeaders(response()->json($payload));
    }

    protected function previewUmkm(string $id): Response
    {
        $umkm = Umkm::findOrFail($id);

        return $this->applySecurityHeaders(response()->json([
            'id' => $umkm->id,
            'nama_usaha' => $umkm->nama_usaha,
            'nama_pemilik' => $umkm->nama_pemilik,
            'desa' => $umkm->desa,
            'jenis_usaha' => $umkm->jenis_usaha,
            'status' => $umkm->status,
            'is_verified' => (bool) $umkm->is_verified,
            'allow_social_promo' => (bool) ($umkm->allow_social_promo ?? false),
            'created_at' => $umkm->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB',
        ]));
    }

    protected function previewBlast(int $id): Response
    {
        $campaign = UmkmBlastCampaign::with(['umkm', 'targets'])->findOrFail($id);
        $caps = is_array($campaign->captions) ? $campaign->captions : [];

        return $this->applySecurityHeaders(response()->json([
            'id' => $campaign->id,
            'title' => $campaign->title,
            'status' => $campaign->status,
            'umkm' => $campaign->umkm?->nama_usaha,
            'desa' => $campaign->umkm?->desa,
            'scheduled_at' => $campaign->scheduled_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB',
            'captions' => [
                'facebook' => $caps['facebook'] ?? null,
                'instagram' => $caps['instagram'] ?? null,
                'tiktok' => $caps['tiktok'] ?? null,
            ],
            'targets' => $campaign->targets->map(fn ($t) => [
                'platform' => $t->platform,
                'status' => $t->status,
                'permalink_url' => $t->permalink_url,
            ])->values()->all(),
        ]));
    }

    protected function previewBerita(int $id): Response
    {
        $berita = Berita::findOrFail($id);

        return $this->applySecurityHeaders(response()->json([
            'id' => $berita->id,
            'judul' => $berita->judul,
            'kategori' => $berita->kategori,
            'status' => $berita->status,
            'ringkasan' => $berita->ringkasan,
            'five_w_one_h' => $berita->five_w_one_h,
            'published_at' => $berita->published_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB',
        ]));
    }

    protected function previewTrantibum(int $id): Response
    {
        $kejadian = TrantibumKejadian::with('desa')->findOrFail($id);

        return $this->applySecurityHeaders(response()->json([
            'id' => $kejadian->id,
            'jenis_kejadian' => $kejadian->jenis_kejadian,
            'kategori' => $kejadian->kategori,
            'desa' => $kejadian->desa?->nama_desa,
            'waktu_kejadian' => $kejadian->waktu_kejadian?->timezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB',
            'kronologi' => $kejadian->kronologi,
            'dampak_kerusakan' => $kejadian->dampak_kerusakan,
            'kondisi_mutakhir' => $kejadian->kondisi_mutakhir,
            'upaya_penanganan' => $kejadian->upaya_penanganan,
            'status' => $kejadian->status,
        ]));
    }

    protected function previewResultPdf(int $id): Response
    {
        $service = PublicService::findOrFail($id);
        $path = trim((string) ($service->result_file_path ?? ''));

        if ($path === '' || str_contains($path, '..') || ! Storage::disk('local')->exists($path)) {
            abort(404);
        }

        $absPath = Storage::disk('local')->path($path);
        $response = response()->file($absPath, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="hasil-layanan-'.$id.'.pdf"',
        ]);

        return $this->applySecurityHeaders($response);
    }

    protected function previewSecuritySnapshot(): Response
    {
        $path = storage_path('app/system_health_snapshot.json');
        if (! is_file($path) || ! is_readable($path)) {
            abort(404);
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        if (! is_array($decoded)) {
            abort(404);
        }

        return $this->applySecurityHeaders(response()->json($decoded));
    }

    protected function applySecurityHeaders(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}

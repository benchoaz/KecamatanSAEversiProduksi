<?php

namespace App\Actions\SocialMedia;

use App\Models\Berita;
use App\Models\SocialVideoRender;
use App\Models\UmkmBlastCampaign;
use App\Services\WhatsApp\Providers\GowaProvider;
use App\Services\WhatsApp\WhatsAppManager;
use App\Support\PhoneNormalizer;
use Illuminate\Support\Facades\Storage;

/**
 * Mengirim preview MP4 hasil render Short-Video ke WA Pimpinan/Admin
 * menggunakan format asli WhatsApp (*tebal*, poin •, tanpa Markdown web).
 */
class SendVideoPreviewToWaAction
{
    /**
     * @return array{success: bool, message: string}
     */
    public function execute(SocialVideoRender $render, string $rawPhone): array
    {
        if ($render->status !== SocialVideoRender::STATUS_READY || empty($render->output_video_path)) {
            return ['success' => false, 'message' => 'Video belum selesai dirender atau file tidak tersedia.'];
        }

        $phone = PhoneNormalizer::normalize($rawPhone);
        if ($phone === '') {
            return ['success' => false, 'message' => 'Nomor WhatsApp tujuan tidak valid.'];
        }

        $baseUrl = rtrim((string) (appProfile()?->public_url ?: config('app.url')), '/');
        $videoUrl = str_starts_with((string) $render->output_video_path, 'http')
            ? (string) $render->output_video_path
            : $baseUrl.'/storage/'.ltrim((string) $render->output_video_path, '/');

        $renderable = $render->renderable;
        $label = $renderable instanceof Berita
            ? 'Berita: '.$renderable->judul
            : ($renderable instanceof UmkmBlastCampaign ? 'UMKM: '.$renderable->title : 'Konten #'.$render->renderable_id);

        $durText = $render->duration_sec ? number_format((float) $render->duration_sec, 1).' dtk' : '-';
        $sizeMb = $render->size_bytes ? number_format($render->size_bytes / 1048576, 1).' MB' : '-';

        $caption = "*PREVIEW VIDEO 9:16 (#{$render->id})*\n"
            ."{$label}\n"
            ."• Mode: *{$render->mode}*\n"
            ."• Durasi / Ukuran: {$durText} / {$sizeMb}\n\n"
            ."Balas cepat:\n"
            ."• *SETUJU BLAST #{$render->id}* — setujui & jadwalkan tayang\n"
            ."• *REVISI #{$render->id}: catatan* — minta perbaikan operator";

        $driver = WhatsAppManager::driver();
        if ($driver instanceof GowaProvider) {
            $res = $driver->sendVideo($phone, $videoUrl, $caption);
            if ($res['success'] ?? false) {
                return ['success' => true, 'message' => 'Preview video berhasil dikirim ke WhatsApp '.$phone.'.'];
            }
        }

        // Fallback teks + link HTTPS bila provider non-GOWA atau sendVideo gagal
        $fallbackText = $caption."\n\nTautan video:\n".$videoUrl;
        $sendRes = WhatsAppManager::send($phone, $fallbackText);

        return [
            'success' => (bool) ($sendRes['success'] ?? false),
            'message' => ($sendRes['success'] ?? false)
                ? 'Tautan preview video berhasil dikirim ke WhatsApp '.$phone.'.'
                : ('Gagal mengirim preview WA: '.($sendRes['message'] ?? 'error')),
        ];
    }

    public function canSendDirectVideo(SocialVideoRender $render): bool
    {
        return $render->status === SocialVideoRender::STATUS_READY
            && ! empty($render->output_video_path)
            && Storage::disk('public')->exists((string) $render->output_video_path);
    }
}

<?php

namespace App\Jobs;

use App\Models\Berita;
use App\Models\NewsDistributionLog;
use App\Models\SocialMediaAccount;
use App\Services\News\NewsDistributionOrchestrator;
use App\Services\WhatsApp\WaSocialCaptionHelper;
use App\Services\WhatsApp\WhatsAppManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class PublishNewsToTargetJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [60, 300, 900];

    public function __construct(
        public int $distributionLogId
    ) {}

    public function handle(NewsDistributionOrchestrator $orchestrator): void
    {
        $log = NewsDistributionLog::find($this->distributionLogId);
        if (! $log || $log->status === NewsDistributionLog::STATUS_PUBLISHED) {
            return;
        }

        // Serialisasi pengiriman per target (mencegah rate-limit login simultan di besuk.probolinggokab.go.id / Meta API)
        $lock = Cache::lock("news_dist_target:{$log->channel_type}:{$log->target_id}", 45);
        if (! $lock->get()) {
            $this->release(10);

            return;
        }

        try {
            $result = $orchestrator->executeLog($log);
            $willRetry = false;

            // Jika gagal karena error jaringan / timeout / rate-limit 429 / HTTP 5xx (transient), jadwalkan retry sesuai backoff
            if ($result->status === NewsDistributionLog::STATUS_FAILED
                && $this->attempts() < $this->tries
                && $this->isTransientError((string) $result->error_message)) {
                $delay = $this->backoff[$this->attempts() - 1] ?? 300;
                $result->update(['status' => NewsDistributionLog::STATUS_QUEUED]);
                $willRetry = true;
                $this->release($delay);
            }

            if (! $willRetry) {
                $this->notifySource($result);
            }
        } finally {
            optional($lock)->release();
        }
    }

    /**
     * Kabari pengirim berita (WhatsApp) tentang hasil akhir distribusi per kanal.
     */
    protected function notifySource(NewsDistributionLog $log): void
    {
        try {
            $berita = $log->berita;
            if (! $berita || $berita->input_channel !== 'whatsapp') {
                return;
            }

            $phone = $berita->sourceTrustedNumber?->phone_number;
            if (! $phone) {
                return;
            }

            $fallbackUrl = null;
            if ($log->status === NewsDistributionLog::STATUS_PUBLISHED
                && empty($log->remote_url)
                && $log->channel_type === NewsDistributionLog::CHANNEL_SOCIAL
                && $log->target_id) {
                $fallbackUrl = SocialMediaAccount::find($log->target_id)?->profileUrl();
            }

            $msg = $this->formatStatusMessage($log, $berita, $fallbackUrl);

            WhatsAppManager::send($phone, $msg);

            if ($log->status === NewsDistributionLog::STATUS_PUBLISHED && $this->isTikTokTarget($log)) {
                $copyableCaption = $this->extractCopyableTikTokCaption($berita);
                if ($copyableCaption !== '') {
                    usleep(450000);
                    WhatsAppManager::send($phone, $copyableCaption);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('[PublishNewsToTargetJob] Gagal kirim notifikasi WA', ['error' => $e->getMessage()]);
        }
    }

    public function isTikTokTarget(NewsDistributionLog $log): bool
    {
        return str_starts_with(strtoupper((string) $log->target_name_snapshot), 'TIKTOK');
    }

    /**
     * Ekstrak caption + tagar TikTok murni tanpa header/label untuk gelembung WA terpisah (1x tekan tahan).
     */
    public function extractCopyableTikTokCaption(Berita $berita): string
    {
        $captions = is_array($berita->social_captions) ? $berita->social_captions : [];

        return app(WaSocialCaptionHelper::class)->extractCopyableTikTokCaption($captions);
    }

    /**
     * Susun pesan status distribusi berita dengan format asli WhatsApp (*tebal*, URL mentah).
     */
    public function formatStatusMessage(NewsDistributionLog $log, Berita $berita, ?string $fallbackUrl = null): string
    {
        $target = $log->target_name_snapshot;
        if ($log->status === NewsDistributionLog::STATUS_PUBLISHED) {
            $resolvedUrl = trim((string) ($log->remote_url ?? ''));
            if ($resolvedUrl === '' && $fallbackUrl !== null) {
                $resolvedUrl = trim($fallbackUrl);
            }

            $isTikTok = $this->isTikTokTarget($log);
            $extraInfo = '';
            if ($resolvedUrl !== '') {
                $extraInfo .= "\nLink: {$resolvedUrl}";
            }
            if ($isTikTok) {
                $extraInfo .= "\nCatatan: Draf telah dikirim ke Kotak Masuk aplikasi TikTok untuk ditinjau dan dipublikasikan.";
                $captions = is_array($berita->social_captions) ? $berita->social_captions : [];
                $coverHook = trim((string) ($captions['video_cover_hook'] ?? ''));
                $ttCaption = app(WaSocialCaptionHelper::class)->extractCopyableTikTokCaption($captions);
                $hint = app(WaSocialCaptionHelper::class)->formatTikTokCopyHint($coverHook, $ttCaption !== '');
                if ($hint !== '') {
                    $extraInfo .= "\n\n{$hint}";
                }
            }

            return "✅ Berita *{$berita->judul}* berhasil terkirim ke *{$target}*.{$extraInfo}";
        }

        if ($log->status === NewsDistributionLog::STATUS_MANUAL_REQUIRED) {
            return "✋ Berita *{$berita->judul}* untuk *{$target}* perlu diunggah manual oleh admin.";
        }

        $reason = mb_substr((string) $log->error_message, 0, 400);

        return "⚠️ Berita *{$berita->judul}* GAGAL terkirim ke *{$target}*.\nAlasan: {$reason}\nAdmin dapat mengirim ulang dari menu Status Distribusi.";
    }

    protected function isTransientError(string $errorMessage): bool
    {
        return (bool) preg_match('/timeout|timed out|connection|could not resolve|HTTP 429|429|too many requests|HTTP 5\d\d|502|503|504/i', $errorMessage);
    }
}

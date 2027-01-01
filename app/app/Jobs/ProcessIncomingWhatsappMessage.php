<?php

namespace App\Jobs;

use App\Http\Controllers\Api\WhatsappController;
use App\Models\AiTrustedNumber;
use App\Models\WaNewsSession;
use App\Models\WaUmkmPromoSession;
use App\Models\WhatsappLog;
use App\Models\WhatsappSession;
use App\Services\WhatsApp\ComplaintHandler;
use App\Services\WhatsApp\JasaRegistrationBotHandler;
use App\Services\WhatsApp\OperatorComplaintReplyHandler;
use App\Services\WhatsApp\UmkmPromoRegistrationHandler;
use App\Services\WhatsApp\WhatsAppManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Request;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ProcessIncomingWhatsappMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 60;

    public function __construct(
        public string $phone,
        public string $replyTarget,
        public string $text,
        public bool $hasMedia,
        public ?string $mediaPath,
        public string $msgId = '',
        public string $repliedId = '',
        public string $quotedText = ''
    ) {}

    public function middleware(): array
    {
        return [
            (new WithoutOverlapping("wa_phone:{$this->phone}"))->releaseAfter(5)->expireAfter(60),
        ];
    }

    public function handle(): void
    {
        $dispatchStart = microtime(true);
        $userLock = Cache::lock("gowa_user_lock_{$this->phone}", 35);

        try {
            $userLock->block(20);

            $activeSession = WhatsappSession::where('phone', $this->phone)->first();
            $isTrustedSender = false;
            try {
                $isTrustedSender = AiTrustedNumber::findActiveByPhone($this->phone) !== null;
            } catch (\Throwable) {
            }

            $isWaitingWaPhoto = ($activeSession
                && ! $activeSession->isStale()
                && in_array($activeSession->state, [
                    UmkmPromoRegistrationHandler::STATE_FOTO,
                    JasaRegistrationBotHandler::STATE_FOTO,
                    ComplaintHandler::STATE_CONTENT,
                    OperatorComplaintReplyHandler::STATE_CONFIRM,
                ], true))
                || $isTrustedSender
                || ($this->repliedId !== '')
                || (WaNewsSession::findActiveForPhone($this->phone) !== null)
                || (WaUmkmPromoSession::findActiveForPhone($this->phone) !== null);

            if ($this->hasMedia && $this->text === '' && ! $isWaitingWaPhoto) {
                $profile = appProfile();
                $regionName = $profile->full_region_name ?: 'Kecamatan';
                $baseUrl = rtrim($profile->public_url ?: config('app.url'), '/');
                $reply = "Kami menerima foto/lampiran Anda. Agar tidak salah proses, mohon pilih tujuannya:\n\n".
                    "1️⃣ *Promosi Produk UMKM* (FB, IG & TikTok Kecamatan)\n".
                    "👉 Ketik *daftar umkm* lalu kirim foto produk saat diminta di Langkah 3.\n\n".
                    "2️⃣ *Berkas Pelayanan Administrasi (KTP/KK/Akta/Surat)*\n".
                    "👉 Demi keamanan data pribadi, unggah berkas asli (maks. 2 MB) melalui formulir resmi:\n".
                    "{$baseUrl}/#layanan\n\n".
                    "Khusus cetak KTP-el Baru/Hilang:\n".
                    "https://godigital-disdukcapil.probolinggokab.go.id/daftar_ktp\n\n".
                    "Ketik *MENU* untuk melihat seluruh layanan {$regionName}.";

                $sendResult = WhatsAppManager::send($this->replyTarget, $reply);
                if (! ($sendResult['success'] ?? false)) {
                    Log::warning('[GOWA Webhook] Failed to send media guidance reply', [
                        'error' => $sendResult['message'] ?? 'Unknown error',
                    ]);
                }
                WhatsappLog::logInteraction($this->phone, '[MEDIA_WITHOUT_CAPTION]', 'media_guidance', $reply, (bool) ($sendResult['success'] ?? false));

                return;
            }

            $ctrl = app(WhatsappController::class);
            $internalReq = Request::create('/api/whatsapp/handle', 'POST', [
                'phone' => $this->phone,
                'message' => $this->text !== '' ? $this->text : '[PHOTO_UPLOAD]',
                'media_path' => $this->mediaPath,
                'has_media' => $this->hasMedia,
                'msg_id' => $this->msgId,
                'replied_id' => $this->repliedId,
                'quoted_text' => $this->quotedText,
            ]);
            $brainResponse = $ctrl->handle($internalReq);
            $data = $brainResponse->getData(true);

            $finalReply = (string) ($data['reply'] ?? '');
            $intent = (string) ($data['intent'] ?? '');
            if (
                $this->hasMedia
                && $finalReply !== ''
                && ! str_starts_with($intent, 'umkm_promo_')
                && ! str_starts_with($intent, 'jasa_reg_')
                && ! str_starts_with($intent, 'news_')
                && ! str_starts_with($intent, 'complaint_')
                && ! str_starts_with($intent, 'operator_complaint_')
                && ! str_starts_with($intent, 'partner_complaint_')
                && ! str_starts_with($intent, 'ai_manager_')
            ) {
                $profile = appProfile();
                $baseUrl = rtrim($profile->public_url ?: config('app.url'), '/');
                $finalReply .= "\n\nCatatan: Lampiran foto/dokumen di chat WA belum otomatis tersimpan sebagai berkas permohonan resmi. Pastikan dokumen asli diunggah melalui formulir di {$baseUrl}/#layanan agar dapat diverifikasi petugas.";
            }

            if ($finalReply !== '') {
                $elapsedMs = (microtime(true) - $dispatchStart) * 1000;
                if ($elapsedMs < 500) {
                    usleep(random_int(600000, 1200000));
                }
                $sendResult = WhatsAppManager::send($this->replyTarget, $finalReply);
                if (! ($sendResult['success'] ?? false)) {
                    Log::warning('[GOWA Webhook] Failed to send bot reply', [
                        'intent' => $intent,
                        'error' => $sendResult['message'] ?? 'Unknown error',
                    ]);
                }

                $followUps = is_array($data['follow_up_messages'] ?? null) ? $data['follow_up_messages'] : [];
                foreach ($followUps as $extraMsg) {
                    $extraText = is_string($extraMsg) ? trim($extraMsg) : '';
                    if ($extraText === '') {
                        continue;
                    }
                    try {
                        usleep(450000);
                        $extraRes = WhatsAppManager::send($this->replyTarget, $extraText);
                        if (! ($extraRes['success'] ?? false)) {
                            Log::warning('[GOWA Webhook] Failed to send follow-up bubble', [
                                'intent' => $intent,
                                'error' => $extraRes['message'] ?? 'Unknown error',
                            ]);
                        }
                    } catch (\Throwable $e) {
                        Log::warning('[GOWA Webhook] Follow-up bubble exception', [
                            'intent' => $intent,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            }
        } catch (\Throwable $e) {
            try {
                Log::error('[GOWA Webhook Async Error] '.$e->getMessage());
            } catch (\Throwable) {
            }

            try {
                $regionName = appProfile()->full_region_name ?: 'Kecamatan';
                WhatsAppManager::send(
                    $this->replyTarget,
                    "🙏 *Mohon maaf Bapak/Ibu*, saat ini asisten otomatis kami sedang mengalami kendala sementara.\n\n".
                    "Silakan ketik *MENU* untuk melihat daftar layanan utama {$regionName}. Terima kasih! 😊"
                );
            } catch (\Throwable) {
            }
        } finally {
            optional($userLock)->release();
        }
    }
}

<?php

namespace App\Services\WhatsApp;

use App\Actions\SocialMedia\HandleWaBlastApprovalAction;
use App\Actions\SocialMedia\QueueShortVideoRenderAction;
use App\Actions\SocialMedia\WithdrawSocialContentAction;
use App\Contracts\WaBotFlowInterface;
use App\Models\AiTrustedNumber;
use App\Models\Berita;
use App\Models\NewsDistributionLog;
use App\Models\SocialAudioTrack;
use App\Models\SocialVoiceProfile;
use App\Models\UmkmBlastCampaign;
use App\Services\Media\ShortVideoStoryboardService;
use App\Services\Media\ShortVideoTimelineBuilder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Alur WhatsApp End-to-End modular (WaBotFlowInterface) untuk:
 * - Render video 9:16 langsung dari WA (`BUAT VIDEO`, `VIDEO BERITA #ID`, `VIDEO UMKM #ID`)
 * - Pemilihan mode (A/B), soundtrack dinamis, profil suara AI, & Voice Note WA sebagai VO asli
 * - Approval & revisi pimpinan (`SETUJU BLAST #ID`, `REVISI #ID: catatan`)
 * - Takedown Berita (`TARIK BERITA #ID [alasan]`, `SELESAI TARIK BERITA #ID`)
 */
class WaSocialVideoFlow implements WaBotFlowInterface
{
    public const STATE_TTL = 1800; // 30 menit

    public function __construct(
        protected HandleWaBlastApprovalAction $approvalAction,
        protected WithdrawSocialContentAction $withdrawAction,
        protected QueueShortVideoRenderAction $renderAction,
        protected ShortVideoStoryboardService $storyboardService,
        protected ShortVideoTimelineBuilder $timelineBuilder,
        protected WaMediaDownloader $mediaDownloader
    ) {}

    public function tryHandle(string $phone, string $message, ?string $mediaInput = null): ?array
    {
        $trusted = AiTrustedNumber::findActiveByPhone($phone);
        if (! $trusted) {
            return null;
        }

        $trimmed = trim($message);

        // 1. Perintah Approval & Revisi Video
        if (preg_match('/^SETUJU\s+BLAST\s+#?(\d+)$/i', $trimmed, $m)) {
            $res = $this->approvalAction->approve((int) $m[1], $trusted->name);

            return $this->reply('wa_blast_approved', $res['message']);
        }
        if (preg_match('/^REVISI\s+#?(\d+)\s*[:\-]\s*(.+)$/is', $trimmed, $m)) {
            $res = $this->approvalAction->requestRevision((int) $m[1], trim($m[2]), $trusted->name);

            return $this->reply('wa_blast_revision', $res['message']);
        }

        // 2. Perintah Takedown Berita (paritas dengan TARIK PROMO #ID UMKM)
        if (preg_match('/^TARIK\s+BERITA\s+#?(\d+)(?:\s+(.+))?$/is', $trimmed, $m)) {
            return $this->handleWithdrawBerita((int) $m[1], trim((string) ($m[2] ?? '')), $trusted->name);
        }
        if (preg_match('/^SELESAI\s+TARIK\s+BERITA\s+#?(\d+)$/i', $trimmed, $m)) {
            return $this->handleCompleteManualBeritaTakedown((int) $m[1], $trusted->name);
        }

        // 3. Trigger mulai pembuatan video 9:16
        if (preg_match('/^(?:[#\/!]?\s*)?VIDEO\s+(BERITA|UMKM)\s+#?(\d+)$/i', $trimmed, $m)) {
            return $this->startWizard($phone, strtolower($m[1]), (int) $m[2]);
        }
        if (preg_match('/^([#\/!]video|buat\s+video)$/i', $trimmed)) {
            $latestBerita = Berita::latest('id')->first();
            if ($latestBerita) {
                return $this->startWizard($phone, 'berita', $latestBerita->id);
            }
            $latestUmkm = UmkmBlastCampaign::latest('id')->first();
            if ($latestUmkm) {
                return $this->startWizard($phone, 'umkm', $latestUmkm->id);
            }

            return $this->reply('wa_video_empty', 'Belum ada Berita atau Kampanye UMKM yang dapat dijadikan video.');
        }

        // 4. Lanjutan state machine wizard video WA
        $state = Cache::get($this->stateKey($phone));
        if (! is_array($state)) {
            return null;
        }

        if (preg_match('/^(batal|cancel|keluar)$/i', $trimmed)) {
            $this->clearWizard($phone);

            return $this->reply('wa_video_cancelled', 'Sesi pembuatan video 9:16 dibatalkan.');
        }

        return match ($state['step'] ?? '') {
            'choose_mode' => $this->handleChooseMode($phone, $state, $trimmed),
            'choose_bgm' => $this->handleChooseBgm($phone, $state, $trimmed),
            'choose_vo' => $this->handleChooseVo($phone, $state, $trimmed, $mediaInput),
            default => null,
        };
    }

    protected function startWizard(string $phone, string $type, int $id): array
    {
        $entity = $type === 'berita'
            ? Berita::find($id)
            : UmkmBlastCampaign::find($id);

        if (! $entity) {
            return $this->reply('wa_video_not_found', "Data *{$type} #{$id}* tidak ditemukan.");
        }

        $title = $entity instanceof Berita ? $entity->judul : $entity->title;
        Cache::put($this->stateKey($phone), [
            'step' => 'choose_mode',
            'type' => $type,
            'entity_id' => $id,
            'title' => $title,
        ], self::STATE_TTL);

        $msg = "*STUDIO VIDEO 9:16 — {$title}*\n"
            ."Pilih mode output video:\n"
            ."• *1* — Montage Beat (foto/klip + musik dinamis, cepat)\n"
            ."• *2* — Editorial Narasi + VO + Subtitle otomatis\n\n"
            .'Balas angka *1* atau *2* (ketik *BATAL* untuk keluar).';

        return $this->reply('wa_video_choose_mode', $msg);
    }

    /**
     * @param  array<string, mixed>  $state
     */
    protected function handleChooseMode(string $phone, array $state, string $trimmed): array
    {
        $mode = match ($trimmed) {
            '1' => ShortVideoTimelineBuilder::MODE_MONTAGE_BEAT,
            '2' => ShortVideoTimelineBuilder::MODE_EDITORIAL_VO,
            default => null,
        };

        if ($mode === null) {
            return $this->reply('wa_video_retry_mode', 'Pilihan tidak valid. Balas *1* (Montage Beat) atau *2* (Narasi + VO).');
        }

        $tracks = SocialAudioTrack::active()->forDomain((string) $state['type'])->orderByDesc('id')->take(8)->get();
        $state['step'] = 'choose_bgm';
        $state['mode'] = $mode;
        $state['track_ids'] = $tracks->pluck('id')->values()->all();
        Cache::put($this->stateKey($phone), $state, self::STATE_TTL);

        $lines = [
            '*Pilih Soundtrack (BGM):*',
            '• *0* — Otomatis sesuai default & mood konten',
            '• *99* — Tanpa Musik',
        ];
        foreach ($tracks as $idx => $t) {
            $lines[] = '• *'.($idx + 1)."* — {$t->title} ({$t->mood_category})";
        }
        $lines[] = "\nBalas nomor pilihan Anda.";

        return $this->reply('wa_video_choose_bgm', implode("\n", $lines));
    }

    /**
     * @param  array<string, mixed>  $state
     */
    protected function handleChooseBgm(string $phone, array $state, string $trimmed): array
    {
        $trackId = null;
        if ($trimmed === '0') {
            $def = SocialAudioTrack::resolveDefault((string) $state['mode'], (string) $state['type']);
            $trackId = $def?->id;
        } elseif ($trimmed === '99') {
            $trackId = null;
        } elseif (ctype_digit($trimmed)) {
            $idx = (int) $trimmed - 1;
            $ids = (array) ($state['track_ids'] ?? []);
            if (! isset($ids[$idx])) {
                return $this->reply('wa_video_retry_bgm', 'Nomor soundtrack tidak ditemukan. Balas *0*, *99*, atau nomor yang tersedia.');
            }
            $trackId = (int) $ids[$idx];
        } else {
            return $this->reply('wa_video_retry_bgm', 'Balas *0* (Otomatis), *99* (Tanpa Musik), atau nomor soundtrack.');
        }

        $voices = SocialVoiceProfile::active()->forDomain((string) $state['type'])->orderBy('sort_order')->take(6)->get();
        $state['step'] = 'choose_vo';
        $state['bgm_track_id'] = $trackId;
        $state['voice_ids'] = $voices->pluck('id')->values()->all();
        Cache::put($this->stateKey($phone), $state, self::STATE_TTL);
        // Flag O(1) agar WhatsappController meneruskan Voice Note dari admin ini ke queue
        Cache::put("wa_video_vo_awaiting:{$phone}", 1, self::STATE_TTL);

        $lines = [
            '*Pilih Sumber Voice Over (VO):*',
            '• *0* — Tanpa VO (hanya soundtrack)',
        ];
        foreach ($voices as $idx => $v) {
            $lines[] = '• *'.($idx + 1)."* — AI: {$v->name} ({$v->voice_name})";
        }
        $lines[] = '• *Kirim langsung Voice Note WhatsApp* untuk memakai suara asli Anda!';

        return $this->reply('wa_video_choose_vo', implode("\n", $lines));
    }

    /**
     * @param  array<string, mixed>  $state
     */
    protected function handleChooseVo(string $phone, array $state, string $trimmed, ?string $mediaInput): array
    {
        $voiceSource = 'none';
        $voiceProfileId = null;
        $voicePath = null;

        if ($trimmed === '[AUDIO_UPLOAD]' && $mediaInput !== null && trim($mediaInput) !== '') {
            $stored = $this->mediaDownloader->storeAudio($mediaInput, 'social_videos/vo/wa', 'wa_vn_');
            if (! $stored) {
                return $this->reply('wa_video_vn_fail', 'Voice Note gagal diproses (format tidak didukung atau > 10 MB). Kirim ulang atau balas *0* (Tanpa VO).');
            }
            $voiceSource = 'upload';
            $voicePath = $stored;
        } elseif ($trimmed === '0') {
            $voiceSource = 'none';
        } elseif (ctype_digit($trimmed)) {
            $idx = (int) $trimmed - 1;
            $ids = (array) ($state['voice_ids'] ?? []);
            if (! isset($ids[$idx])) {
                return $this->reply('wa_video_retry_vo', 'Nomor profil suara tidak ditemukan. Balas *0*, nomor profil, atau kirim Voice Note.');
            }
            $voiceSource = 'gemini_tts';
            $voiceProfileId = (int) $ids[$idx];
        } else {
            return $this->reply('wa_video_retry_vo', 'Balas *0* (Tanpa VO), nomor profil suara AI, atau kirim Voice Note.');
        }

        $type = (string) $state['type'];
        $entity = $type === 'berita'
            ? Berita::find((int) $state['entity_id'])
            : UmkmBlastCampaign::with(['umkm', 'product'])->find((int) $state['entity_id']);

        if (! $entity) {
            $this->clearWizard($phone);

            return $this->reply('wa_video_not_found', 'Konten sumber sudah tidak tersedia.');
        }

        $slides = $this->collectSlidesForEntity($entity);
        if (empty($slides)) {
            $this->clearWizard($phone);

            return $this->reply('wa_video_no_media', 'Konten ini belum memiliki foto atau klip video untuk dirender.');
        }

        $mode = (string) $state['mode'];
        $sb = $entity instanceof Berita
            ? $this->storyboardService->buildForBerita($entity, $mode, $slides, allowAi: false)
            : $this->storyboardService->buildForUmkm($entity, $mode, $slides, allowAi: false);

        foreach ($slides as $i => &$slide) {
            if (isset($sb['slides'][$i])) {
                $slide['pill_text'] = $sb['slides'][$i]['pill_text'] ?? '';
                $slide['title'] = $sb['slides'][$i]['title'] ?? '';
                $slide['subtitle'] = $sb['slides'][$i]['subtitle'] ?? '';
            }
        }
        unset($slide);

        $bgmTrack = ! empty($state['bgm_track_id']) ? SocialAudioTrack::find((int) $state['bgm_track_id']) : null;
        $render = $this->renderAction->execute($entity, [
            'mode' => $mode,
            'slides' => $slides,
            'intro' => $sb['intro'] ?? [],
            'closing' => $sb['closing'] ?? [],
            'vo_script' => $sb['vo_script'] ?? '',
            'requested_wa_phone' => $phone,
            'audio' => [
                'bgm_track_id' => $bgmTrack?->id,
                'bgm_path' => $bgmTrack?->file_path,
                'voice_source' => $voiceSource,
                'voice_profile_id' => $voiceProfileId,
                'voice_path' => $voicePath,
                'ducking' => true,
            ],
        ]);

        $this->clearWizard($phone);

        return $this->reply(
            'wa_video_queued',
            "Render video 9:16 *#{$render->id}* sedang diproses di antrean.\n"
            ."• Mode: *{$mode}*\n"
            .'• Soundtrack: '.($bgmTrack ? "*{$bgmTrack->title}*" : 'Tanpa Musik')."\n"
            ."• Voice Over: *{$voiceSource}*\n\n"
            .'Hasil MP4 akan dikirim balik ke chat WhatsApp ini setelah selesai.'
        );
    }

    protected function handleWithdrawBerita(int $beritaId, string $reason, string $actor): array
    {
        $berita = Berita::find($beritaId);
        if (! $berita) {
            return $this->reply('wa_berita_not_found', "Berita *#{$beritaId}* tidak ditemukan.");
        }

        $res = $this->withdrawAction->withdrawBerita($berita, $actor, $reason);
        $lines = ["Penarikan medsos Berita *#{$beritaId} — {$berita->judul}* selesai."];
        if (! empty($res['auto_deleted'])) {
            $lines[] = '• Dihapus otomatis via API: '.implode(', ', $res['auto_deleted']);
        }
        if (! empty($res['manual_required'])) {
            $lines[] = '• Perlu hapus manual: '.implode(', ', array_column($res['manual_required'], 'platform'));
            $lines[] = "Ketik *SELESAI TARIK BERITA #{$beritaId}* setelah dihapus manual.";
        }

        return $this->reply('wa_berita_withdrawn', implode("\n", $lines));
    }

    protected function handleCompleteManualBeritaTakedown(int $beritaId, string $actor): array
    {
        $pendingLogs = NewsDistributionLog::where('berita_id', $beritaId)
            ->where('takedown_status', NewsDistributionLog::TAKEDOWN_MANUAL_REQUIRED)
            ->get();

        if ($pendingLogs->isEmpty()) {
            return $this->reply('wa_berita_takedown_none', "Tidak ada daftar hapus manual yang tersisa untuk Berita *#{$beritaId}*.");
        }

        foreach ($pendingLogs as $log) {
            $this->withdrawAction->confirmManualBeritaLog($log, $actor);
        }

        return $this->reply('wa_berita_takedown_done', "Seluruh penarikan manual untuk Berita *#{$beritaId}* telah ditandai selesai.");
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function collectSlidesForEntity(Berita|UmkmBlastCampaign $entity): array
    {
        $paths = [];
        if ($entity instanceof Berita) {
            if (! empty($entity->thumbnail) && ! str_starts_with((string) $entity->thumbnail, 'http')) {
                $paths[] = ['kind' => 'image', 'path' => $entity->thumbnail];
            }
            foreach ((array) ($entity->gallery_images ?? []) as $g) {
                if (is_string($g)) {
                    $paths[] = ['kind' => 'image', 'path' => $g];
                }
            }
        } else {
            $caps = is_array($entity->captions) ? $entity->captions : [];
            foreach ((array) ($caps['_carousel_slides'] ?? []) as $s) {
                if (is_string($s)) {
                    $paths[] = ['kind' => 'image', 'path' => $s];
                }
            }
            if (empty($paths) && ! empty($entity->poster_vertical_path)) {
                $paths[] = ['kind' => 'image', 'path' => $entity->poster_vertical_path];
            }
            if (empty($paths) && ! empty($entity->poster_square_path)) {
                $paths[] = ['kind' => 'image', 'path' => $entity->poster_square_path];
            }
        }

        $out = [];
        foreach ($paths as $p) {
            $norm = $this->timelineBuilder->normalizePublicRelativePath($p['path']);
            if ($norm !== '' && ! str_contains($norm, '..') && Storage::disk('public')->exists($norm)) {
                $out[] = ['kind' => $p['kind'], 'path' => $norm];
            }
        }

        return $out;
    }

    protected function stateKey(string $phone): string
    {
        return "wa_social_video_state:{$phone}";
    }

    protected function clearWizard(string $phone): void
    {
        Cache::forget($this->stateKey($phone));
        Cache::forget("wa_video_vo_awaiting:{$phone}");
    }

    protected function reply(string $intent, string $text): array
    {
        return ['success' => true, 'intent' => $intent, 'reply' => $text];
    }
}

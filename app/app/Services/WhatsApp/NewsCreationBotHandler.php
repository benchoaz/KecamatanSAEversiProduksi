<?php

namespace App\Services\WhatsApp;

use App\Contracts\WaBotFlowInterface;
use App\Helpers\YoutubeHelper;
use App\Models\AiCommandLog;
use App\Models\AiTrustedNumber;
use App\Models\Berita;
use App\Models\NewsDistributionTarget;
use App\Models\SocialMediaAccount;
use App\Models\User;
use App\Models\WahaN8nSetting;
use App\Models\WaNewsSession;
use App\Models\WaUmkmPromoSession;
use App\Services\Media\NewsImageCompressor;
use App\Services\News\NewsAiWriterService;
use App\Services\News\NewsDistributionOrchestrator;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * State Machine Pembuatan & Approval Berita via WhatsApp Bot untuk Nomor Khusus (AiTrustedNumber).
 */
class NewsCreationBotHandler implements WaBotFlowInterface
{
    public function __construct(
        protected NewsAiWriterService $aiWriter,
        protected NewsDistributionOrchestrator $orchestrator
    ) {}

    /**
     * Kembalikan array response bot jika pesan ditangani, atau null agar dilanjutkan ke handler lain.
     * Dilindungi Redis Per-Phone Lock agar burst foto/pesan dari 1 nomor tidak menimbulkan race condition,
     * sementara nomor berbeda tetap diproses secara paralel.
     */
    public function tryHandle(string $phone, string $message, ?string $mediaInput = null): ?array
    {
        $trusted = AiTrustedNumber::findActiveByPhone($phone);
        if (! $trusted) {
            return null;
        }

        $trimmed = trim($message);

        // Jika admin mengetik perintah promo UMKM, serahkan ke UmkmPromoBotHandler
        if (preg_match('/^(\/promo|!promo|buat\s+promo|promosi\s+umkm|setuju\s+promo\s+#?\d+|tolak\s+promo\s+#?\d+)/i', $trimmed)) {
            return null;
        }

        $isNewsCommand = (bool) preg_match('/^(\/berita|!berita|buat\s+berita|kirim\s+berita|setuju\s+#?\d+|tolak\s+#?\d+)/i', $trimmed);
        $hasActiveSession = WaNewsSession::where('phone', $phone)
            ->whereIn('state', WaNewsSession::activeStates())
            ->exists();

        if (! $isNewsCommand && ! $hasActiveSession) {
            return null;
        }

        try {
            return Cache::lock("wa_news_phone:{$phone}", 35)->block(15, function () use ($trusted, $phone, $trimmed, $mediaInput) {
                return $this->processLocked($trusted, $phone, $trimmed, $mediaInput);
            });
        } catch (LockTimeoutException $e) {
            return $this->reply(
                'news_busy',
                '⏳ Pesan Anda sebelumnya masih sedang diproses. Mohon tunggu 5 detik lalu kirim ulang.'
            );
        }
    }

    protected function processLocked(AiTrustedNumber $trusted, string $phone, string $trimmed, ?string $mediaInput): ?array
    {
        if ($trimmed === '[PHOTO_UPLOAD]') {
            $trimmed = '';
        }
        $upper = strtoupper($trimmed);

        // 1. Perintah Approval Editor/Admin: SETUJU #ID atau TOLAK #ID <alasan>
        if ($trusted->canAutoPublishNews()) {
            if (preg_match('/^SETUJU\s+#?(\d+)$/i', $trimmed, $m)) {
                return $this->handleApproveBerita($trusted, (int) $m[1]);
            }

            if (preg_match('/^TOLAK\s+#?(\d+)\s+(.+)$/is', $trimmed, $m)) {
                return $this->handleRejectBerita($trusted, (int) $m[1], trim($m[2]));
            }
        }

        // 2. Cek apakah sudah ada sesi berita aktif untuk nomor ini
        $activeSession = WaNewsSession::findActiveForPhone($phone);

        // 3. Perintah mulai berita baru: /berita, !berita, atau BUAT BERITA
        if (preg_match('/^(\/berita|!berita|buat\s+berita|kirim\s+berita)\b(.*)$/is', $trimmed, $m)) {
            if (! $trusted->canCreateNews()) {
                return $this->reply(
                    'news_unauthorized',
                    "Maaf {$trusted->name}, nomor Anda belum diaktifkan izin *Buat Berita WA*. Hubungi Admin Kecamatan untuk mengaktifkannya."
                );
            }

            if ($activeSession) {
                $activeSession->update(['state' => WaNewsSession::STATE_CANCELLED]);
            }
            WaUmkmPromoSession::where('phone', $phone)
                ->whereIn('state', WaUmkmPromoSession::activeStates())
                ->update(['state' => WaUmkmPromoSession::STATE_CANCELLED]);

            $initialText = trim($m[2]);

            // Shortcut: jika langsung menulis cerita di belakang /berita <cerita> => Mode 2 (Cerita Bebas)
            if ($initialText !== '') {
                return $this->startStoryMode($trusted, $phone, $initialText, $mediaInput);
            }

            // Tanpa teks tambahan => tampilkan menu pilihan 2 mode (5W+1H vs Cerita Bebas AI Auto-Expand)
            return $this->startChooseMode($trusted, $phone, $mediaInput);
        }

        // 4. Jika tidak ada sesi berita aktif, biarkan handler lain memproses pesan ini
        if (! $activeSession) {
            return null;
        }

        // Anti-duplikat webhook dalam 10 detik terakhir
        $msgHash = hash('sha256', $trimmed.'|'.(string) $mediaInput);
        if ($activeSession->last_message_hash === $msgHash && $activeSession->updated_at !== null && abs($activeSession->updated_at->diffInSeconds(now(), true)) <= 10) {
            return $this->reply('news_duplicate_ignored', '⏳ Pesan sebelumnya sedang diproses, mohon tunggu sebentar.');
        }

        $activeSession->update([
            'last_message_hash' => $msgHash,
            'expires_at' => now()->addHours(2),
        ]);

        // Deteksi otomatis link YouTube jika pengirim menyertakannya di tengah sesi berita
        if ($trimmed !== '' && YoutubeHelper::extractId($trimmed)) {
            $colData = is_array($activeSession->collected_data) ? $activeSession->collected_data : [];
            if (preg_match('#https?://(?:www\.|m\.)?(?:youtube\.com|youtu\.be)/\S+#i', $trimmed, $ym)) {
                $colData['youtube_url'] = rtrim($ym[0], '.,;)');
                $activeSession->update(['collected_data' => $colData]);
            }
        }

        // 5. Perintah batal sesi aktif (fast-path multi-bahasa + AI kontekstual)
        if (app(CancelIntentDetector::class)->isCancel($trimmed, "Pembuatan Berita ({$activeSession->state})", [
            'has_media' => $mediaInput !== null && trim((string) $mediaInput) !== '',
            'skip_words' => ['lewati', 'skip', 'tidak', 'belum', 'tanpa foto', 'selesai', 'terbitkan', 'publish', 'edit', 'ubah'],
        ])) {
            $activeSession->update(['state' => WaNewsSession::STATE_CANCELLED]);

            return $this->reply('news_cancelled', '❌ Sesi pembuatan berita telah dibatalkan.');
        }

        // 6. Routing berdasarkan state sesi
        return match ($activeSession->state) {
            WaNewsSession::STATE_CHOOSE_MODE => $this->handleChooseMode($trusted, $activeSession, $trimmed, $mediaInput),
            WaNewsSession::STATE_STORY_INPUT => $this->handleStoryInput($trusted, $activeSession, $trimmed, $mediaInput),
            WaNewsSession::STATE_INTERVIEW => $this->handleInterview($trusted, $activeSession, $trimmed, $mediaInput),
            WaNewsSession::STATE_CONFIRM_DATA => $this->handleConfirmData($trusted, $activeSession, $trimmed, $mediaInput),
            WaNewsSession::STATE_COLLECTING, WaNewsSession::STATE_CLARIFYING => $this->handleCollectingOrClarifying($trusted, $activeSession, $trimmed, $mediaInput),
            WaNewsSession::STATE_PREVIEW => $this->handlePreviewAction($trusted, $activeSession, $trimmed, $mediaInput),
            default => null,
        };
    }

    /** Urutan pertanyaan wawancara. */
    protected const INTERVIEW_STEPS = ['judul', 'what', 'who', 'when', 'where', 'why', 'how', 'foto'];

    protected const FIELD_LABELS = [
        'judul' => 'Judul',
        'what' => 'Apa kegiatannya',
        'who' => 'Siapa yang terlibat',
        'when' => 'Kapan',
        'where' => 'Di mana',
        'why' => 'Tujuan kegiatan',
        'how' => 'Jalannya kegiatan',
    ];

    protected function interviewQuestion(string $step): string
    {
        return match ($step) {
            'judul' => '(1/7) Apa *judul berita* yang diinginkan? (boleh singkat, nanti dirapikan AI)',
            'what' => '(2/7) *Apa* kegiatan atau peristiwanya? (What)',
            'who' => '(3/7) *Siapa* pejabat/pihak yang hadir atau menyelenggarakan? (Who)',
            'when' => '(4/7) *Kapan* terjadinya? Tulis hari, tanggal, dan jam. (When)',
            'where' => '(5/7) *Di mana* lokasinya? (Where)',
            'why' => '(6/7) *Mengapa* kegiatan ini dilakukan? Tujuannya? (Why) Ketik tanda *-* jika tidak ada.',
            'how' => '(7/7) *Bagaimana* jalannya kegiatan dan hasilnya? (How) Ketik tanda *-* jika tidak ada.',
            'foto' => '📷 Silakan *kirim foto* kegiatan (boleh lebih dari satu). Jika sudah selesai atau tidak ada foto, ketik *SELESAI*.',
            default => 'Silakan lanjutkan.',
        };
    }

    protected function startChooseMode(AiTrustedNumber $trusted, string $phone, ?string $mediaInput): array
    {
        $mediaPaths = [];
        if ($mediaInput && ($stored = $this->storeIncomingMedia($mediaInput))) {
            $mediaPaths[] = $stored;
        }

        WaNewsSession::create([
            'trusted_number_id' => $trusted->id,
            'phone' => $phone,
            'state' => WaNewsSession::STATE_CHOOSE_MODE,
            'raw_inputs' => [],
            'media_paths' => $mediaPaths,
            'extracted_5w1h' => [],
            'clarification_round' => 0,
            'selected_website_ids' => NewsDistributionTarget::where('is_active', true)->where('is_default_selected', true)->pluck('id')->all(),
            'selected_social_ids' => SocialMediaAccount::where('is_active', true)->pluck('id')->all(),
            'expires_at' => now()->addHours(2),
        ]);

        $trusted->update(['last_command_at' => now()]);
        $photoNote = count($mediaPaths) > 0 ? "\n📷 1 foto sudah tersimpan otomatis.\n" : '';

        return $this->reply(
            'news_choose_mode',
            "📝 *PEMBUATAN BERITA WHATSAPP*{$photoNote}\n"
            ."Silakan pilih cara menulis berita:\n\n"
            ."*1.* *Mode 5W+1H (Dipandu)*\n"
            ."Bot memandu tanya-jawab singkat (Judul, Apa, Siapa, Kapan, Di mana, Mengapa, Bagaimana + Foto) agar data lengkap.\n\n"
            ."*2.* *Mode Cerita Bebas (AI Kembangkan Otomatis)*\n"
            ."Cukup ketik cerita kegiatan dengan bahasa santai + kirim foto, AI otomatis mengembangkannya menjadi berita jurnalistik utuh.\n\n"
            .'Balas angka *1* atau *2* untuk mulai _(ketik *BATAL* untuk berhenti)_.'
        );
    }

    protected function handleChooseMode(AiTrustedNumber $trusted, WaNewsSession $session, string $text, ?string $mediaInput): array
    {
        $mediaPaths = is_array($session->media_paths) ? $session->media_paths : [];
        if ($mediaInput && ($stored = $this->storeIncomingMedia($mediaInput))) {
            $mediaPaths[] = $stored;
            $session->update(['media_paths' => $mediaPaths]);
            if ($text === '') {
                return $this->reply('news_choose_mode_media', '📷 Foto tersimpan (total '.count($mediaPaths)." foto).\nSilakan balas *1* (Mode 5W+1H) atau *2* (Mode Cerita Bebas).");
            }
        }

        $lower = strtolower(trim($text));

        if (in_array($lower, ['1', '5w1h', '5w+1h', 'panduan', 'wawancara', 'mode 1'], true)) {
            $session->update([
                'state' => WaNewsSession::STATE_INTERVIEW,
                'extracted_5w1h' => ['_step' => 'judul', '_mode' => 'structured_5w1h'],
            ]);

            return $this->reply(
                'news_interview_start',
                "📝 *Mode 1 — Panduan 5W+1H Aktif*\nSaya akan menanyakan beberapa hal satu per satu. Ketik *BATAL* kapan saja untuk berhenti.\n\n"
                .$this->interviewQuestion('judul')
            );
        }

        if (in_array($lower, ['2', 'cerita', 'cerita bebas', 'bebas', 'ai', 'auto', 'kembangkan', 'mode 2'], true)) {
            $session->update([
                'state' => WaNewsSession::STATE_STORY_INPUT,
                'extracted_5w1h' => ['_mode' => 'story_expand'],
            ]);

            return $this->reply(
                'news_story_start',
                "✍️ *Mode 2 — Cerita Bebas (AI Auto-Expand) Aktif*\n\n"
                ."Silakan ceritakan kegiatan atau peristiwanya dengan bahasa santai (boleh 1 pesan panjang atau beberapa pesan terpisah).\n"
                ."Anda juga bisa langsung mengirim *foto kegiatan* atau *link YouTube*.\n\n"
                ."💡 _Tips: Sebutkan kegiatan apa, siapa yang hadir, kapan, dan di mana agar hasilnya akurat._\n\n"
                .'Jika cerita & foto sudah lengkap, balas *PROSES* untuk mengembangkan berita secara otomatis.'
            );
        }

        // Smart fallback: jika user langsung mengetik cerita panjang (>= 60 karakter), otomatis masuk Mode 2
        if (mb_strlen($text) >= 60) {
            $session->update([
                'state' => WaNewsSession::STATE_STORY_INPUT,
                'raw_inputs' => [$text],
                'extracted_5w1h' => ['_mode' => 'story_expand'],
            ]);

            return $this->runAiAndBuildResponse($trusted, $session->fresh(), null, true, 'story_expand');
        }

        return $this->reply(
            'news_choose_mode_retry',
            "Mohon balas angka *1* (Mode 5W+1H Dipandu) atau *2* (Mode Cerita Bebas AI Auto-Expand).\nKetik *BATAL* untuk keluar."
        );
    }

    protected function startStoryMode(AiTrustedNumber $trusted, string $phone, string $initialText, ?string $mediaInput): array
    {
        $mediaPaths = [];
        if ($mediaInput && ($stored = $this->storeIncomingMedia($mediaInput))) {
            $mediaPaths[] = $stored;
        }

        $session = WaNewsSession::create([
            'trusted_number_id' => $trusted->id,
            'phone' => $phone,
            'state' => WaNewsSession::STATE_STORY_INPUT,
            'raw_inputs' => $initialText !== '' ? [$initialText] : [],
            'media_paths' => $mediaPaths,
            'extracted_5w1h' => ['_mode' => 'story_expand'],
            'clarification_round' => 0,
            'selected_website_ids' => NewsDistributionTarget::where('is_active', true)->where('is_default_selected', true)->pluck('id')->all(),
            'selected_social_ids' => SocialMediaAccount::where('is_active', true)->pluck('id')->all(),
            'expires_at' => now()->addHours(2),
        ]);

        $trusted->update(['last_command_at' => now()]);

        if (mb_strlen($initialText) >= 30) {
            return $this->runAiAndBuildResponse($trusted, $session, null, true, 'story_expand');
        }

        return $this->reply(
            'news_story_collecting',
            "✍️ *Mode Cerita Bebas Aktif*\nCerita awal diterima. Silakan lanjutkan detail kegiatan & kirim foto, lalu ketik *PROSES* untuk dikembangkan AI menjadi berita."
        );
    }

    protected function handleStoryInput(AiTrustedNumber $trusted, WaNewsSession $session, string $text, ?string $mediaInput): array
    {
        $mediaPaths = is_array($session->media_paths) ? $session->media_paths : [];
        $photoAdded = false;
        if ($mediaInput && ($stored = $this->storeIncomingMedia($mediaInput))) {
            $mediaPaths[] = $stored;
            $photoAdded = true;
        }

        $rawInputs = is_array($session->raw_inputs) ? $session->raw_inputs : [];
        $isTriggerProcess = (bool) preg_match('/^(proses|selesai|lanjut|buat|jadi|ok|oke|ya)[\s.!]*$/i', $text);

        if ($text !== '' && ! $isTriggerProcess) {
            $rawInputs[] = $text;
        }

        $session->update([
            'raw_inputs' => $rawInputs,
            'media_paths' => $mediaPaths,
        ]);

        if ($isTriggerProcess) {
            $combined = trim(implode("\n\n", $rawInputs));
            if (mb_strlen($combined) < 15) {
                return $this->reply(
                    'news_story_too_short',
                    '⚠️ Cerita masih terlalu singkat. Mohon ketik minimal 1–2 kalimat tentang kegiatannya (apa, siapa, lokasi), lalu ketik *PROSES*.'
                );
            }

            return $this->runAiAndBuildResponse($trusted, $session->fresh(), null, true, 'story_expand');
        }

        $parts = count($rawInputs);
        $photos = count($mediaPaths);
        $note = $photoAdded ? '📷 Foto & ' : '📝 ';

        return $this->reply(
            'news_story_chunk',
            "{$note}Cerita diterima ({$parts} bagian teks, {$photos} foto).\n"
            .'Lanjut tambah cerita/foto, atau balas *PROSES* untuk mengembangkan berita secara otomatis.'
        );
    }

    protected function startInterview(AiTrustedNumber $trusted, string $phone, ?string $mediaInput): array
    {
        $mediaPaths = [];
        if ($mediaInput && ($stored = $this->storeIncomingMedia($mediaInput))) {
            $mediaPaths[] = $stored;
        }

        WaNewsSession::create([
            'trusted_number_id' => $trusted->id,
            'phone' => $phone,
            'state' => WaNewsSession::STATE_INTERVIEW,
            'raw_inputs' => [],
            'media_paths' => $mediaPaths,
            'extracted_5w1h' => ['_step' => 'judul'],
            'clarification_round' => 0,
            'selected_website_ids' => NewsDistributionTarget::where('is_active', true)->where('is_default_selected', true)->pluck('id')->all(),
            'selected_social_ids' => SocialMediaAccount::where('is_active', true)->pluck('id')->all(),
            'expires_at' => now()->addHours(2),
        ]);

        $trusted->update(['last_command_at' => now()]);

        return $this->reply(
            'news_interview_start',
            "📝 *Pembuatan Berita Dimulai*\nSaya akan menanyakan beberapa hal satu per satu. Ketik *BATAL* kapan saja untuk berhenti.\n\n"
            .$this->interviewQuestion('judul')
        );
    }

    protected function handleInterview(AiTrustedNumber $trusted, WaNewsSession $session, string $text, ?string $mediaInput): array
    {
        $data = is_array($session->extracted_5w1h) ? $session->extracted_5w1h : [];
        $step = (string) ($data['_step'] ?? 'judul');
        if (! in_array($step, self::INTERVIEW_STEPS, true)) {
            $step = 'judul';
        }

        $mediaPaths = is_array($session->media_paths) ? $session->media_paths : [];
        $photoAdded = false;
        if ($mediaInput && ($stored = $this->storeIncomingMedia($mediaInput))) {
            $mediaPaths[] = $stored;
            $photoAdded = true;
            $session->update(['media_paths' => $mediaPaths]);
        }

        if ($step === 'foto') {
            $finish = in_array(strtoupper($text), ['SELESAI', 'LEWATI', 'SKIP', 'TIDAK', 'TIDAK ADA', 'CUKUP'], true);

            if ($finish) {
                return $this->moveToConfirmData($session, $data);
            }

            if ($photoAdded) {
                return $this->reply(
                    'news_media_added',
                    '📷 Foto diterima (total '.count($mediaPaths)." foto).\nKirim foto lagi atau ketik *SELESAI* jika sudah cukup."
                );
            }

            if ($mediaInput && ! $photoAdded) {
                return $this->reply('news_media_failed', '⚠️ Foto gagal diproses. Mohon kirim ulang fotonya (format JPG/PNG).');
            }

            return $this->reply('news_interview_photo', $this->interviewQuestion('foto'));
        }

        if ($text === '') {
            $note = $photoAdded ? "📷 Foto tersimpan. Silakan jawab pertanyaan berikut:\n\n" : '';

            return $this->reply('news_interview_repeat', $note.$this->interviewQuestion($step));
        }

        $data[$step] = $text === '-' ? '' : $text;

        $next = self::INTERVIEW_STEPS[array_search($step, self::INTERVIEW_STEPS, true) + 1];
        $data['_step'] = $next;
        $session->update(['extracted_5w1h' => $data]);

        return $this->reply('news_interview_next', $this->interviewQuestion($next));
    }

    protected function moveToConfirmData(WaNewsSession $session, array $data): array
    {
        $data['_step'] = 'confirm';
        $session->update([
            'state' => WaNewsSession::STATE_CONFIRM_DATA,
            'extracted_5w1h' => $data,
        ]);

        return $this->reply('news_confirm_data', $this->formatRecap($session->fresh()));
    }

    protected function formatRecap(WaNewsSession $session): string
    {
        $data = is_array($session->extracted_5w1h) ? $session->extracted_5w1h : [];
        $lines = [];
        foreach (self::FIELD_LABELS as $key => $label) {
            $value = trim((string) ($data[$key] ?? ''));
            $lines[] = "• *{$label}:* ".($value !== '' ? $value : '_(kosong)_');
        }
        $allMedia = is_array($session->media_paths) ? $session->media_paths : [];
        $photoCount = count(array_filter($allMedia, fn ($p) => is_string($p) && ! str_starts_with($p, 'social_videos/')));
        $hasVideo = count(array_filter($allMedia, fn ($p) => is_string($p) && str_starts_with($p, 'social_videos/'))) > 0;
        $colData = is_array($session->collected_data) ? $session->collected_data : [];
        $ytLine = ! empty($colData['youtube_url']) ? "\n*Video YouTube:* {$colData['youtube_url']}" : '';
        $vidLine = $hasVideo ? "\n*Video Medsos:* 1 video MP4 (otomatis hapus 30m pasca-terbit)" : '';

        return "📋 *Rekap Data Berita*\n\n".implode("\n", $lines)."\n• *Foto:* {$photoCount} gambar\n\n"
            ."Apakah data ini sudah benar?\n"
            ."• Balas *YA* untuk disusun AI menjadi berita\n"
            ."• Balas *UBAH <bagian> <isi baru>*, contoh: _UBAH KAPAN Senin, 21 Desember 2026_\n"
            ."  (bagian: judul, apa, siapa, kapan, dimana, mengapa, bagaimana)\n"
            .'• Kirim foto untuk menambah gambar • *BATAL* untuk membatalkan';
    }

    protected function handleConfirmData(AiTrustedNumber $trusted, WaNewsSession $session, string $text, ?string $mediaInput): array
    {
        $data = is_array($session->extracted_5w1h) ? $session->extracted_5w1h : [];

        if ($mediaInput && ($stored = $this->storeIncomingMedia($mediaInput))) {
            $mediaPaths = is_array($session->media_paths) ? $session->media_paths : [];
            $mediaPaths[] = $stored;
            $session->update(['media_paths' => $mediaPaths]);
            if ($text === '') {
                return $this->reply('news_media_added', '📷 Foto tambahan tersimpan (total '.count($mediaPaths)." foto).\nBalas *YA* jika data sudah benar.");
            }
        }

        if (preg_match('/^(ya|iya|ok|oke|yes|y|benar|sudah benar|betul|lanjut)[\s.!]*$/i', $text)) {
            $notes = [];
            foreach (self::FIELD_LABELS as $key => $label) {
                $value = trim((string) ($data[$key] ?? ''));
                if ($value !== '') {
                    $notes[] = ($key === 'judul' ? 'Judul usulan pelapor' : $label).": {$value}";
                }
            }

            $session->update([
                'raw_inputs' => [implode("\n", $notes)],
                'clarification_round' => 0,
            ]);

            return $this->runAiAndBuildResponse($trusted, $session->fresh(), null, true);
        }

        if (preg_match('/^ubah\s+(judul|apa|siapa|kapan|di\s*mana|dimana|mengapa|bagaimana)\s+(.+)$/is', $text, $m)) {
            $map = [
                'judul' => 'judul', 'apa' => 'what', 'siapa' => 'who', 'kapan' => 'when',
                'dimana' => 'where', 'mengapa' => 'why', 'bagaimana' => 'how',
            ];
            $key = $map[strtolower(str_replace(' ', '', $m[1]))] ?? null;
            if ($key) {
                $data[$key] = trim($m[2]);
                $session->update(['extracted_5w1h' => $data]);

                return $this->reply('news_confirm_data', $this->formatRecap($session->fresh()));
            }
        }

        return $this->reply('news_confirm_help', "Mohon balas *YA* jika data sudah benar, atau *UBAH <bagian> <isi baru>* untuk memperbaiki.\n\n".$this->formatRecap($session->fresh()));
    }

    protected function startNewSession(AiTrustedNumber $trusted, string $phone, string $initialText, ?string $mediaInput): array
    {
        $mediaPaths = [];
        if ($mediaInput) {
            $stored = $this->storeIncomingMedia($mediaInput);
            if ($stored) {
                $mediaPaths[] = $stored;
            }
        }

        $defaultWebsiteIds = NewsDistributionTarget::where('is_active', true)
            ->where('is_default_selected', true)
            ->pluck('id')
            ->all();

        $defaultSocialIds = SocialMediaAccount::where('is_active', true)
            ->pluck('id')
            ->all();

        $session = WaNewsSession::create([
            'trusted_number_id' => $trusted->id,
            'phone' => $phone,
            'state' => WaNewsSession::STATE_COLLECTING,
            'raw_inputs' => $initialText !== '' ? [$initialText] : [],
            'media_paths' => $mediaPaths,
            'clarification_round' => 0,
            'selected_website_ids' => $defaultWebsiteIds,
            'selected_social_ids' => $defaultSocialIds,
            'expires_at' => now()->addHours(2),
        ]);

        $trusted->update(['last_command_at' => now()]);

        if ($initialText === '') {
            $photoNote = count($mediaPaths) > 0 ? "\n📷 1 foto sudah tersimpan." : '';

            return $this->reply(
                'news_collecting',
                "📝 *Mode Pembuatan Berita 5W+1H Aktif*{$photoNote}\n\n"
                ."Silakan kirim kronologi kegiatan (bisa 1 paragraf langsung) yang memuat:\n"
                ."• *What* (Apa kegiatannya)\n"
                ."• *Who* (Siapa pejabat/peserta)\n"
                ."• *When* (Hari, tanggal, jam)\n"
                ."• *Where* (Lokasi spesifik)\n"
                ."• *Why/How* (Tujuan & hasil kegiatan)\n\n"
                .'Anda juga dapat mengirim foto kegiatan tambahan. Ketik *BATAL* untuk membatalkan.'
            );
        }

        return $this->runAiAndBuildResponse($trusted, $session);
    }

    protected function handleCollectingOrClarifying(AiTrustedNumber $trusted, WaNewsSession $session, string $text, ?string $mediaInput): array
    {
        $mediaPaths = is_array($session->media_paths) ? $session->media_paths : [];
        if ($mediaInput) {
            $stored = $this->storeIncomingMedia($mediaInput);
            if ($stored) {
                $mediaPaths[] = $stored;
            }
        }

        $rawInputs = is_array($session->raw_inputs) ? $session->raw_inputs : [];

        // Jika hanya kirim foto tanpa teks
        if ($text === '' && $mediaInput) {
            $session->update(['media_paths' => $mediaPaths]);

            return $this->reply(
                'news_media_added',
                '📷 Foto berhasil dilampirkan (Total: '.count($mediaPaths)." foto).\nSilakan kirim kronologi 5W+1H atau ketik *LANJUT* jika bahan teks sudah dikirim."
            );
        }

        $forcePreview = strtoupper($text) === 'LANJUT';
        if (! $forcePreview && $text !== '') {
            $rawInputs[] = $text;
        }

        $session->update([
            'raw_inputs' => $rawInputs,
            'media_paths' => $mediaPaths,
        ]);

        if (empty($rawInputs)) {
            return $this->reply('news_need_text', 'Mohon kirim teks kronologi kegiatan terlebih dahulu sebelum melanjutkan.');
        }

        return $this->runAiAndBuildResponse($trusted, $session, null, $forcePreview);
    }

    protected function runAiAndBuildResponse(
        AiTrustedNumber $trusted,
        WaNewsSession $session,
        ?string $revisionNote = null,
        bool $forcePreview = false,
        ?string $modeOverride = null
    ): array {
        $combinedNotes = implode("\n\n", is_array($session->raw_inputs) ? $session->raw_inputs : []);
        $existingFiveW = is_array($session->extracted_5w1h) ? $session->extracted_5w1h : [];
        $mode = $modeOverride ?? (string) ($existingFiveW['_mode'] ?? 'structured_5w1h');

        try {
            $draft = $this->aiWriter->compose([
                'raw_notes' => $combinedNotes,
                'revision_note' => $revisionNote,
                'mode' => $mode,
            ]);
        } catch (\Throwable $e) {
            Log::error('[NewsCreationBot] AI compose failed', ['error' => $e->getMessage()]);

            return $this->reply(
                'news_ai_error',
                '⚠️ Gagal menyusun berita dengan AI: '.$e->getMessage()."\nSilakan coba kirim ulang atau ketik *BATAL*."
            );
        }

        $missing = array_values(array_intersect(
            ['what', 'who', 'when', 'where'],
            array_map('strtolower', (array) ($draft['missing_fields'] ?? []))
        ));

        $round = (int) $session->clarification_round;

        // Jika unsur wajib masih kurang dan belum melewati 3 putaran & tidak dipaksa LANJUT
        if (! empty($missing) && ! $forcePreview && $round < 3 && $revisionNote === null) {
            $session->update([
                'state' => WaNewsSession::STATE_CLARIFYING,
                'extracted_5w1h' => $draft['five_w_one_h'] ?? [],
                'ai_draft' => $draft,
                'clarification_round' => $round + 1,
            ]);

            $labels = [
                'what' => '• *What*: Apa nama/inti kegiatannya?',
                'who' => '• *Who*: Siapa pejabat/pihak yang hadir atau menyelenggarakan?',
                'when' => '• *When*: Kapan hari, tanggal, dan jam pelaksanaannya?',
                'where' => '• *Where*: Di mana lokasi spesifiknya?',
            ];

            $questions = [];
            foreach ($missing as $field) {
                if (isset($labels[$field])) {
                    $questions[] = $labels[$field];
                }
            }

            return $this->reply(
                'news_clarify_5w1h',
                "🔎 *Unsur 5W+1H Belum Lengkap*\nAgar berita akurat dan tidak mengarang fakta, mohon lengkapi:\n"
                .implode("\n", $questions)
                ."\n\nBalas langsung jawabannya (atau ketik *LANJUT* untuk tetap menyusun draf apa adanya)."
            );
        }

        $fiveWToStore = is_array($draft['five_w_one_h'] ?? null) ? $draft['five_w_one_h'] : [];
        $fiveWToStore['_mode'] = $mode;

        $session->update([
            'state' => WaNewsSession::STATE_PREVIEW,
            'extracted_5w1h' => $fiveWToStore,
            'ai_draft' => $draft,
        ]);

        return $this->reply('news_preview', $this->formatPreviewMessage($trusted, $session->fresh()));
    }

    protected function handlePreviewAction(AiTrustedNumber $trusted, WaNewsSession $session, string $text, ?string $mediaInput): array
    {
        // Tambah foto di tahap preview
        if ($mediaInput) {
            $mediaPaths = is_array($session->media_paths) ? $session->media_paths : [];
            $stored = $this->storeIncomingMedia($mediaInput);
            if ($stored) {
                $mediaPaths[] = $stored;
                $session->update(['media_paths' => $mediaPaths]);
            }

            if ($text === '') {
                return $this->reply(
                    'news_media_added',
                    '📷 Foto tambahan tersimpan (Total: '.count($mediaPaths)." foto).\nKetik *TERBIT* untuk menerbitkan atau *REVISI <catatan>* untuk mengubah teks."
                );
            }
        }

        // Lihat caption lengkap FB, IG, & TikTok
        if (preg_match('/^LIHAT\s+CAPTION[\s.!]*$/i', $text)) {
            $draft = is_array($session->ai_draft) ? $session->ai_draft : [];
            $caps = is_array($draft['social_captions'] ?? null) ? $draft['social_captions'] : [];

            return $this->reply('news_captions_view', app(WaSocialCaptionHelper::class)->formatFullCaptionsView($caps));
        }

        // Ubah/tambah tagar kustom medsos
        if (preg_match('/^TAGAR\s+(.+)$/is', $text, $m)) {
            $draft = is_array($session->ai_draft) ? $session->ai_draft : [];
            $caps = is_array($draft['social_captions'] ?? null) ? $draft['social_captions'] : [];
            $judul = (string) ($draft['judul'] ?? '');
            $sourceText = $judul.' '.strip_tags((string) ($draft['konten_html'] ?? ''));

            $res = app(WaSocialCaptionHelper::class)->applyUserCustomTags(
                $caps,
                trim($m[1]),
                $sourceText,
                'news',
                ['judul' => $judul, 'kategori' => (string) ($draft['kategori_saran'] ?? 'Pemerintahan')]
            );

            if (empty($res['applied_tags'])) {
                return $this->reply('news_tags_invalid', 'Tagar tidak valid atau termasuk daftar terlarang (mis. #fyp, #viral). Contoh: *TAGAR #Bansos #KetahananPangan*');
            }

            $draft['social_captions'] = $res['captions'];
            $session->update(['ai_draft' => $draft]);

            $summary = app(WaSocialCaptionHelper::class)->formatHashtagSummaryBlock($res['captions']);
            $note = $res['rejected_count'] > 0 ? "\n({$res['rejected_count']} tagar disaring otomatis karena blacklist/klaim tanpa bukti.)" : '';

            return $this->reply('news_preview', "Tagar medsos diperbarui.\n\n{$summary}{$note}\n\nBalas *YA* untuk menerbitkan atau *LIHAT CAPTION* untuk cek teks lengkap.");
        }

        // Ubah judul instan tanpa memanggil ulang AI
        if (preg_match('/^UBAH\s+JUDUL\s+(.+)$/is', $text, $m)) {
            $draft = is_array($session->ai_draft) ? $session->ai_draft : [];
            $draft['judul'] = trim(strip_tags($m[1]));
            $session->update(['ai_draft' => $draft]);

            return $this->reply('news_preview', "✅ Judul diperbarui!\n\n".$this->formatPreviewMessage($trusted, $session->fresh()));
        }

        // Revisi draf
        if (preg_match('/^REVISI\s+(.+)$/is', $text, $m)) {
            return $this->runAiAndBuildResponse($trusted, $session, trim($m[1]), true);
        }

        // Konfirmasi YA / OK / TERBIT / TERBIT WEB SAJA
        if (preg_match('/^(TERBIT\s+WEB\s+SAJA|TERBIT|KIRIM|YA|IYA|OK|OKE|SIAP|YES|Y)(?:\s+(\d{4,6}))?[\s.!]*$/i', $text, $m)) {
            $cmd = strtoupper(preg_replace('/\s+/', ' ', trim($m[1])) ?? '');
            $pin = $m[2] ?? '';

            if ($trusted->hasPin() && ! $trusted->verifyPin($pin)) {
                return $this->reply(
                    'news_pin_required',
                    "🔐 Akun Anda dilindungi PIN.\nSilakan balas: *{$cmd} <PIN_ANDA>* (contoh: YA 123456) untuk melanjutkan publikasi."
                );
            }

            $webOnly = $cmd === 'TERBIT WEB SAJA';

            return $this->finalizeAndPublish($trusted, $session, $webOnly);
        }

        return $this->reply(
            'news_preview_help',
            "Pilihan konfirmasi draf berita:\n"
            ."• *YA* / *OK* — Terbitkan ke Website & Medsos\n"
            ."• *TERBIT WEB SAJA* — Hanya ke Website (tanpa medsos)\n"
            ."• *LIHAT CAPTION* — Lihat teks FB, IG & TikTok\n"
            ."• *TAGAR #kata1 #kata2* — Ubah/tambah tagar medsos\n"
            ."• *REVISI <catatan>* — Minta AI perbaiki draf\n"
            ."• Kirim foto untuk menambah lampiran gambar\n"
            .'• *BATAL* — Batalkan draf'
        );
    }

    protected function finalizeAndPublish(AiTrustedNumber $trusted, WaNewsSession $session, bool $webOnly): array
    {
        $draft = is_array($session->ai_draft) ? $session->ai_draft : [];
        if (empty($draft['judul']) || empty($draft['konten_html'])) {
            return $this->reply('news_empty_draft', '⚠️ Draf berita kosong. Silakan ulangi dengan mengetik */berita*.');
        }

        $allMedia = is_array($session->media_paths) ? $session->media_paths : [];
        $photoPaths = array_values(array_filter($allMedia, fn ($p) => is_string($p) && ! str_starts_with($p, 'social_videos/')));
        $videoPaths = array_values(array_filter($allMedia, fn ($p) => is_string($p) && str_starts_with($p, 'social_videos/')));
        $thumbnail = $photoPaths[0] ?? null;
        $gallery = count($photoPaths) > 1 ? array_slice($photoPaths, 1) : null;
        $socialVideoPath = $videoPaths[0] ?? null;
        $colData = is_array($session->collected_data) ? $session->collected_data : [];
        $youtubeUrl = ! empty($colData['youtube_url']) && YoutubeHelper::extractId($colData['youtube_url'])
            ? $colData['youtube_url']
            : null;

        $canAutoPublish = $trusted->canAutoPublishNews();
        $status = $canAutoPublish ? 'published' : 'draft';

        $berita = Berita::create([
            'judul' => $draft['judul'],
            'slug' => Str::slug($draft['judul']).'-'.Str::random(5),
            'ringkasan' => $draft['ringkasan'] ?? null,
            'konten' => $draft['konten_html'],
            'kategori' => $draft['kategori_saran'] ?? 'Pemerintahan',
            'thumbnail' => $thumbnail,
            'youtube_url' => $youtubeUrl,
            'social_video_path' => $socialVideoPath,
            'gallery_images' => $gallery,
            'five_w_one_h' => $draft['five_w_one_h'] ?? null,
            'social_captions' => $draft['social_captions'] ?? null,
            'status' => $status,
            'published_at' => $canAutoPublish ? now() : null,
            'input_channel' => 'whatsapp',
            'author_id' => $this->resolveAuthorId(),
            'source_trusted_number_id' => $trusted->id,
        ]);

        $session->update([
            'berita_id' => $berita->id,
            'state' => WaNewsSession::STATE_COMPLETED,
        ]);

        $this->logCommand($trusted, $session->phone, $canAutoPublish ? 'news_publish' : 'news_submit_review', $berita->judul);

        $publicUrl = route('public.berita.show', $berita->slug);

        if ($canAutoPublish) {
            $websiteIds = is_array($session->selected_website_ids) ? $session->selected_website_ids : [];
            $socialIds = $webOnly ? [] : (is_array($session->selected_social_ids) ? $session->selected_social_ids : []);

            $logs = $this->orchestrator->dispatchForBerita($berita, $websiteIds, $socialIds);

            $targetLines = ['✅ KecamatanSAE (Website Internal)'];
            foreach ($logs as $log) {
                $targetLines[] = '⏳ '.$log->target_name_snapshot.' (Sedang dikirim)';
            }

            return $this->reply(
                'news_published',
                "🎉 *BERITA TERBIT DI WEBSITE INTERNAL (#{$berita->id})*\n\n"
                ."*Judul:* {$berita->judul}\n"
                ."*Link:* {$publicUrl}\n\n"
                ."*Status Distribusi:*\n".implode("\n", $targetLines)."\n\n"
                .'Hasil pengiriman ke setiap portal/medsos akan dikabarkan lewat WhatsApp ini.'
            );
        }

        // Jika Kontributor -> notifikasi Editor/Super Admin untuk approval
        $this->notifyEditorsForApproval($berita, $trusted);

        return $this->reply(
            'news_pending_review',
            "📨 *DRAF BERITA TERKIRIM UNTUK PERSETUJUAN (#{$berita->id})*\n\n"
            ."*Judul:* {$berita->judul}\n"
            .'Notifikasi persetujuan telah dikirim ke Editor/Admin Kecamatan. Anda akan dikabari begitu berita disetujui.'
        );
    }

    /**
     * Kolom berita.author_id wajib terisi; berita dari WA dicatat atas nama admin pertama (nomor WA tidak terhubung ke akun user).
     */
    protected function resolveAuthorId(): int
    {
        $id = User::query()->orderBy('id')->value('id');

        return (int) ($id ?: 1);
    }

    protected function handleApproveBerita(AiTrustedNumber $approver, int $beritaId): array
    {
        $berita = Berita::find($beritaId);
        if (! $berita) {
            return $this->reply('news_approve_not_found', "⚠️ Berita #{$beritaId} tidak ditemukan.");
        }

        if ($berita->status === 'published') {
            return $this->reply('news_already_published', "ℹ️ Berita #{$beritaId} sudah berstatus terbit.");
        }

        $berita->update([
            'status' => 'published',
            'published_at' => now(),
            'reviewed_at' => now(),
        ]);

        $websiteIds = NewsDistributionTarget::where('is_active', true)
            ->where('is_default_selected', true)
            ->pluck('id')
            ->all();
        $socialIds = SocialMediaAccount::where('is_active', true)->pluck('id')->all();

        $logs = $this->orchestrator->dispatchForBerita($berita, $websiteIds, $socialIds);
        $publicUrl = route('public.berita.show', $berita->slug);

        // Kabari kontributor jika berasal dari WA
        if ($berita->sourceTrustedNumber && $berita->sourceTrustedNumber->phone_number) {
            WhatsAppManager::send(
                $berita->sourceTrustedNumber->phone_number,
                "✅ Berita Anda *#{$berita->id} ({$berita->judul})* telah *DISETUJUI* oleh {$approver->name} dan sedang didistribusikan.\nLink: {$publicUrl}"
            );
        }

        $this->logCommand($approver, $approver->phone_number, 'news_approve', "#{$berita->id} {$berita->judul}");

        return $this->reply(
            'news_approved',
            "✅ *Berita #{$berita->id} Disetujui & Diterbitkan*\n"
            ."Judul: {$berita->judul}\n"
            ."Link: {$publicUrl}\n"
            .'Distribusi dijadwalkan ke '.count($logs).' kanal tambahan.'
        );
    }

    protected function handleRejectBerita(AiTrustedNumber $approver, int $beritaId, string $reason): array
    {
        $berita = Berita::find($beritaId);
        if (! $berita) {
            return $this->reply('news_reject_not_found', "⚠️ Berita #{$beritaId} tidak ditemukan.");
        }

        $berita->update([
            'status' => 'draft',
            'rejection_reason' => $reason,
            'reviewed_at' => now(),
        ]);

        if ($berita->sourceTrustedNumber && $berita->sourceTrustedNumber->phone_number) {
            WhatsAppManager::send(
                $berita->sourceTrustedNumber->phone_number,
                "❌ Berita Anda *#{$berita->id} ({$berita->judul})* belum dapat diterbitkan oleh {$approver->name}.\nAlasan: {$reason}"
            );
        }

        $this->logCommand($approver, $approver->phone_number, 'news_reject', "#{$berita->id}: {$reason}");

        return $this->reply(
            'news_rejected',
            "❌ Berita #{$berita->id} ditolak dan alasan telah dikirim ke pelapor."
        );
    }

    protected function notifyEditorsForApproval(Berita $berita, AiTrustedNumber $contributor): void
    {
        $editors = AiTrustedNumber::where('is_active', true)
            ->where(function ($q) {
                $q->where('role', AiTrustedNumber::ROLE_SUPER_ADMIN)
                    ->orWhere('can_auto_publish_news', true);
            })
            ->where('id', '!=', $contributor->id)
            ->get();

        $editUrl = route('kecamatan.berita.edit', $berita->id);
        $msg = "📰 *PERMINTAAN PERSETUJUAN BERITA #{$berita->id}*\n"
            ."Pelapor: {$contributor->name}\n"
            ."Judul: *{$berita->judul}*\n"
            ."Ringkasan: {$berita->ringkasan}\n"
            ."Review Web: {$editUrl}\n\n"
            ."Balas cepat:\n"
            ."• *SETUJU #{$berita->id}*\n"
            ."• *TOLAK #{$berita->id} <alasan>*";

        foreach ($editors as $editor) {
            WhatsAppManager::send($editor->phone_number, $msg);
        }
    }

    protected function formatPreviewMessage(AiTrustedNumber $trusted, WaNewsSession $session): string
    {
        $draft = is_array($session->ai_draft) ? $session->ai_draft : [];
        $allMedia = is_array($session->media_paths) ? $session->media_paths : [];
        $photoCount = count(array_filter($allMedia, fn ($p) => is_string($p) && ! str_starts_with($p, 'social_videos/')));
        $hasVideo = count(array_filter($allMedia, fn ($p) => is_string($p) && str_starts_with($p, 'social_videos/'))) > 0;
        $colData = is_array($session->collected_data) ? $session->collected_data : [];
        $ytLine = ! empty($colData['youtube_url']) ? "\n*Video YouTube:* {$colData['youtube_url']}" : '';
        $vidLine = $hasVideo ? "\n*Video Medsos:* 1 video MP4 (otomatis hapus 30m pasca-terbit)" : '';

        $targetNames = ['KecamatanSAE'];
        $wIds = is_array($session->selected_website_ids) ? $session->selected_website_ids : [];
        if (! empty($wIds)) {
            foreach (NewsDistributionTarget::whereIn('id', $wIds)->pluck('name') as $name) {
                $targetNames[] = $name;
            }
        }
        $sIds = is_array($session->selected_social_ids) ? $session->selected_social_ids : [];
        if (! empty($sIds)) {
            foreach (SocialMediaAccount::whereIn('id', $sIds)->get() as $acc) {
                $targetNames[] = strtoupper((string) $acc->platform);
            }
        }

        $pinHint = $trusted->hasPin() ? ' <PIN>' : '';
        $publishActionLabel = $trusted->canAutoPublishNews() ? 'Langsung terbitkan ke semua target' : 'Kirim ke Editor untuk persetujuan';

        // Isi berita lengkap (teks polos) agar bisa divalidasi penuh oleh pengirim
        $html = (string) ($draft['konten_html'] ?? '');
        $plain = strip_tags(str_ireplace(['</p>', '<br>', '<br/>', '<br />', '</li>'], "\n\n", $html));
        $plain = trim(preg_replace("/\n{3,}/", "\n\n", html_entity_decode($plain)) ?? $plain);
        if (mb_strlen($plain) > 3000) {
            $plain = mb_substr($plain, 0, 3000)."\n…(dipotong untuk pratinjau)";
        }

        $tagBlock = app(WaSocialCaptionHelper::class)->formatHashtagSummaryBlock(
            is_array($draft['social_captions'] ?? null) ? $draft['social_captions'] : []
        );
        $tagSection = $tagBlock !== '' ? "\n\n{$tagBlock}" : '';

        return "📋 *DRAF BERITA — MOHON DIPERIKSA*\n\n"
            .'*Judul:* '.($draft['judul'] ?? '-')."\n"
            .'*Kategori:* '.($draft['kategori_saran'] ?? 'Pemerintahan')."\n"
            ."*Foto terlampir:* {$photoCount} gambar{$vidLine}{$ytLine}\n"
            .'*Target:* '.implode(', ', $targetNames)."\n\n"
            ."*Isi Berita:*\n{$plain}{$tagSection}\n\n"
            ."*Konfirmasi:*\n"
            ."• *YA{$pinHint}* atau *OK{$pinHint}* — {$publishActionLabel}\n"
            ."• *TERBIT WEB SAJA{$pinHint}* — Khusus website (tanpa medsos)\n"
            ."• *LIHAT CAPTION* — Lihat teks FB, IG & TikTok\n"
            ."• *TAGAR #kata1 #kata2* — Ubah/tambah tagar medsos\n"
            ."• *REVISI <catatan>* — Perbaiki isi berita\n"
            ."• Kirim foto lagi untuk menambah gambar\n"
            .'• *BATAL* — Batalkan draf';
    }

    protected function storeIncomingMedia(string $mediaInput): ?string
    {
        try {
            // Jika sudah berupa relative path di storage public (tolak path traversal)
            if (! Str::startsWith($mediaInput, ['http://', 'https://'])) {
                $clean = ltrim(str_replace('\\', '/', $mediaInput), '/');
                if (str_contains($clean, '..') || str_starts_with($clean, '/')) {
                    return null;
                }
                if (Storage::disk('public')->exists($clean)) {
                    return $clean;
                }

                // Path relatif dari GOWA (mis. statics/media/xxx.jpg atau xxx.mp4): unduh dari server GOWA dengan Basic Auth.
                $bytes = $this->downloadGowaMedia($clean);
                if ($bytes === null) {
                    Log::warning('[NewsCreationBot] Media GOWA gagal diunduh', ['path' => mb_substr($clean, 0, 120)]);

                    return null;
                }

                if ($this->isValidMp4VideoBytes($bytes)) {
                    $relPath = 'social_videos/berita/'.Str::uuid().'.mp4';
                    Storage::disk('public')->put($relPath, $bytes);

                    return $relPath;
                }

                return $this->persistImageBytes($bytes);
            }

            $parts = parse_url($mediaInput);
            $mediaHost = strtolower((string) ($parts['host'] ?? ''));
            $scheme = strtolower((string) ($parts['scheme'] ?? ''));
            if (! in_array($scheme, ['http', 'https'], true) || $mediaHost === '') {
                return null;
            }

            $client = Http::timeout(20)->withOptions(['verify' => true]);
            $settings = WahaN8nSetting::getSettings();
            $wahaUrl = (string) ($settings?->waha_api_url ?: config('services.waha.url', ''));
            $wahaHost = strtolower((string) (parse_url($wahaUrl, PHP_URL_HOST) ?? ''));

            // Hanya kirim X-Api-Key WAHA jika host media cocok persis dengan host WAHA (cegah kebocoran key)
            $isWahaHost = $wahaHost !== '' && $mediaHost === $wahaHost;
            if ($isWahaHost && ! empty($settings?->waha_api_key)) {
                $client = $client->withHeaders(['X-Api-Key' => $settings->waha_api_key]);
            } elseif (! $isWahaHost) {
                // Untuk URL non-WAHA, blokir IP privat/loopback (anti-SSRF)
                if (in_array($mediaHost, ['localhost', '127.0.0.1', '::1'], true) || ! str_contains($mediaHost, '.')) {
                    return null;
                }
                $ips = @gethostbynamel($mediaHost);
                if (is_array($ips)) {
                    foreach ($ips as $ip) {
                        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                            return null;
                        }
                    }
                }
            }

            $resp = $client->get($mediaInput);
            if (! $resp->successful()) {
                return null;
            }

            $body = $resp->body();
            // Batasi unduhan maksimal 20 MB (foto HP) untuk mencegah DoS memori; selanjutnya dikompres < 1 MB
            if ($body === '' || strlen($body) > 20 * 1024 * 1024) {
                return null;
            }

            // Validasi konten benar-benar file gambar yang sah
            $imgInfo = @getimagesizefromstring($body);
            if ($imgInfo === false || empty($imgInfo['mime'])) {
                return null;
            }

            $mime = strtolower((string) $imgInfo['mime']);
            $ext = match ($mime) {
                'image/png' => 'png',
                'image/webp' => 'webp',
                'image/jpeg', 'image/jpg' => 'jpg',
                default => null,
            };

            if ($ext === null) {
                return null;
            }

            // Kompres otomatis: maks 1600 px & < 1 MB (JPEG). Jika gagal, simpan asli.
            $compressed = app(NewsImageCompressor::class)->compress($body);
            if ($compressed) {
                $body = $compressed['content'];
                $ext = $compressed['extension'];
            }

            $relPath = 'berita/wa/'.now()->format('Y/m').'/wa_'.now()->format('YmdHis').'_'.Str::random(6).'.'.$ext;
            Storage::disk('public')->put($relPath, $body);

            return $relPath;
        } catch (\Throwable $e) {
            Log::warning('[NewsCreationBot] Gagal mengunduh media WA', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Unduh file media relatif dari GOWA (mengikuti pola handler Jasa/UMKM yang sudah berjalan).
     */
    protected function downloadGowaMedia(string $relativePath): ?string
    {
        $settings = WahaN8nSetting::getSettings();
        $basicAuth = (string) ($settings?->waha_api_key ?: config('services.gowa.basic_auth', ''));

        $bases = array_values(array_unique(array_filter([
            rtrim((string) ($settings?->waha_api_url ?: ''), '/'),
            rtrim((string) config('services.gowa.url', ''), '/'),
            'http://gowa:3000',
        ])));

        foreach ($bases as $base) {
            try {
                $req = Http::timeout(20)->connectTimeout(5);
                if ($basicAuth !== '' && str_contains($basicAuth, ':')) {
                    [$user, $pass] = explode(':', $basicAuth, 2);
                    $req = $req->withBasicAuth($user, $pass);
                }

                $resp = $req->get($base.'/'.$relativePath);
                $body = $resp->body();
                if ($resp->successful() && $body !== '' && strlen($body) <= 20 * 1024 * 1024
                    && (@getimagesizefromstring($body) !== false || $this->isValidMp4VideoBytes($body))) {
                    return $body;
                }
            } catch (\Throwable $e) {
                Log::info('[NewsCreationBot] GOWA base gagal', ['base' => $base, 'error' => mb_substr($e->getMessage(), 0, 150)]);
            }
        }

        return null;
    }

    /**
     * Validasi magic bytes ISO Base Media (MP4 / MOV: 'ftyp' pada offset byte ke-4) dan batas <= 20 MB.
     */
    protected function isValidMp4VideoBytes(string $bytes): bool
    {
        return strlen($bytes) >= 12
            && strlen($bytes) <= 20 * 1024 * 1024
            && substr($bytes, 4, 4) === 'ftyp';
    }

    /** Validasi, kompres (maks 1600 px & < 1 MB), lalu simpan gambar ke storage publik. */
    protected function persistImageBytes(string $body): ?string
    {
        $imgInfo = @getimagesizefromstring($body);
        if ($imgInfo === false || empty($imgInfo['mime'])) {
            return null;
        }

        $ext = match (strtolower((string) $imgInfo['mime'])) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/jpeg', 'image/jpg' => 'jpg',
            default => null,
        };
        if ($ext === null) {
            return null;
        }

        $compressed = app(NewsImageCompressor::class)->compress($body);
        if ($compressed) {
            $body = $compressed['content'];
            $ext = $compressed['extension'];
        }

        $relPath = 'berita/wa/'.now()->format('Y/m').'/wa_'.now()->format('YmdHis').'_'.Str::random(6).'.'.$ext;
        Storage::disk('public')->put($relPath, $body);

        return $relPath;
    }

    protected function logCommand(AiTrustedNumber $trusted, string $phone, string $command, string $summary): void
    {
        try {
            AiCommandLog::create([
                'trusted_number_id' => $trusted->id,
                'phone_number' => $phone,
                'raw_message' => mb_substr($summary, 0, 500),
                'parsed_action' => $command,
                'execution_status' => 'executed',
                'response_summary' => mb_substr($summary, 0, 500),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('[NewsCreationBot] Gagal menulis AiCommandLog', ['error' => $e->getMessage()]);
        }
    }

    protected function reply(string $intent, string $message): array
    {
        return [
            'success' => true,
            'intent' => $intent,
            'reply' => $message,
            'state_update' => null,
        ];
    }
}

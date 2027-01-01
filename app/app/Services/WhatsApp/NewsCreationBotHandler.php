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
use App\Models\WaNewsSession;
use App\Models\WaUmkmPromoSession;
use App\Services\News\NewsAiWriterService;
use App\Services\News\NewsDistributionOrchestrator;
use App\Services\News\NewsSocialCopyService;
use App\Services\SocialMedia\AttractiveCopyStyleService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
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
            $meta = is_array($activeSession->extracted_5w1h) ? $activeSession->extracted_5w1h : [];
            if (preg_match('#https?://(?:www\.|m\.)?(?:youtube\.com|youtu\.be)/\S+#i', $trimmed, $ym)) {
                $meta['_youtube_url'] = rtrim($ym[0], '.,;)');
                $activeSession->update(['extracted_5w1h' => $meta]);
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
        $mediaNote = count($mediaPaths) > 0
            ? "\n".$this->formatMediaSavedNote($mediaPaths[0], $mediaPaths)."\n"
            : '';

        return $this->reply(
            'news_choose_mode',
            "📝 *PEMBUATAN BERITA WHATSAPP*{$mediaNote}\n"
            ."Silakan pilih cara menulis berita:\n\n"
            ."*1.* *Mode 5W+1H (Dipandu)*\n"
            ."Bot memandu tanya-jawab singkat (Judul, Apa, Siapa, Kapan, Di mana, Mengapa, Bagaimana + Foto/Video) agar data lengkap.\n\n"
            ."*2.* *Mode Cerita Bebas (AI Kembangkan Otomatis)*\n"
            ."Cukup ketik cerita kegiatan dengan bahasa santai + kirim foto atau video pendek (MP4), AI otomatis menyusun berita & caption menarik.\n\n"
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
                return $this->reply(
                    'news_choose_mode_media',
                    $this->formatMediaSavedNote($stored, $mediaPaths)."\nSilakan balas *1* (Mode 5W+1H) atau *2* (Mode Cerita Bebas)."
                );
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
        $addedPath = null;
        if ($mediaInput && ($stored = $this->storeIncomingMedia($mediaInput))) {
            $mediaPaths[] = $stored;
            $addedPath = $stored;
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
        $mediaCounts = $this->countMedia($mediaPaths);
        $mediaBadge = $mediaCounts['videos'] > 0
            ? "{$mediaCounts['photos']} foto, {$mediaCounts['videos']} video MP4"
            : "{$mediaCounts['photos']} foto";
        $note = $addedPath !== null
            ? ($this->isVideoPath($addedPath) ? '🎬 Video MP4 & ' : '📷 Foto & ')
            : '📝 ';

        return $this->reply(
            'news_story_chunk',
            "{$note}Cerita diterima ({$parts} bagian teks, {$mediaBadge}).\n"
            .'Lanjut tambah cerita/foto/video, atau balas *PROSES* untuk mengembangkan berita & caption otomatis.'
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
        $addedPath = null;
        if ($mediaInput && ($stored = $this->storeIncomingMedia($mediaInput))) {
            $mediaPaths[] = $stored;
            $addedPath = $stored;
            $session->update(['media_paths' => $mediaPaths]);
        }

        if ($step === 'foto') {
            $finish = in_array(strtoupper($text), ['SELESAI', 'LEWATI', 'SKIP', 'TIDAK', 'TIDAK ADA', 'CUKUP'], true);

            if ($finish) {
                return $this->moveToConfirmData($session, $data);
            }

            if ($addedPath !== null) {
                return $this->reply(
                    'news_media_added',
                    $this->formatMediaSavedNote($addedPath, $mediaPaths)."\nKirim foto/video lagi atau ketik *SELESAI* jika sudah cukup."
                );
            }

            if ($mediaInput && $addedPath === null) {
                return $this->reply('news_media_failed', '⚠️ Media gagal diproses. Mohon kirim ulang (format foto JPG/PNG atau video MP4/MOV maks. 20 MB).');
            }

            return $this->reply('news_interview_photo', $this->interviewQuestion('foto'));
        }

        if ($text === '') {
            $note = $addedPath !== null ? $this->formatMediaSavedNote($addedPath, $mediaPaths)."\nSilakan jawab pertanyaan berikut:\n\n" : '';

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
        $counts = $this->countMedia($allMedia);
        $youtubeUrl = (string) ($data['_youtube_url'] ?? '');
        $ytLine = $youtubeUrl !== '' ? "\n• *Video YouTube:* {$youtubeUrl}" : '';
        $vidLine = $counts['videos'] > 0
            ? "\n• *Video Medsos:* {$counts['videos']} video MP4 (khusus medsos, otomatis hapus 30m pasca-terbit)"
            : '';

        return "📋 *Rekap Data Berita*\n\n".implode("\n", $lines)."\n• *Foto:* {$counts['photos']} gambar{$vidLine}{$ytLine}\n\n"
            ."Apakah data ini sudah benar?\n"
            ."• Balas *YA* untuk disusun AI menjadi berita & caption medsos\n"
            ."• Balas *UBAH <bagian> <isi baru>*, contoh: _UBAH KAPAN Senin, 21 Desember 2026_\n"
            ."  (bagian: judul, apa, siapa, kapan, dimana, mengapa, bagaimana)\n"
            .'• Kirim foto/video untuk menambah media • *BATAL* untuk membatalkan';
    }

    protected function handleConfirmData(AiTrustedNumber $trusted, WaNewsSession $session, string $text, ?string $mediaInput): array
    {
        $data = is_array($session->extracted_5w1h) ? $session->extracted_5w1h : [];

        if ($mediaInput && ($stored = $this->storeIncomingMedia($mediaInput))) {
            $mediaPaths = is_array($session->media_paths) ? $session->media_paths : [];
            $mediaPaths[] = $stored;
            $session->update(['media_paths' => $mediaPaths]);
            if ($text === '') {
                return $this->reply('news_media_added', $this->formatMediaSavedNote($stored, $mediaPaths)."\nBalas *YA* jika data sudah benar.");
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
        $addedPath = null;
        if ($mediaInput) {
            $stored = $this->storeIncomingMedia($mediaInput);
            if ($stored) {
                $mediaPaths[] = $stored;
                $addedPath = $stored;
            }
        }

        $rawInputs = is_array($session->raw_inputs) ? $session->raw_inputs : [];

        // Jika hanya kirim foto/video tanpa teks
        if ($text === '' && $mediaInput) {
            $session->update(['media_paths' => $mediaPaths]);
            $note = $addedPath !== null
                ? $this->formatMediaSavedNote($addedPath, $mediaPaths)
                : '⚠️ Media gagal diproses (format foto JPG/PNG atau video MP4/MOV maks. 20 MB).';

            return $this->reply(
                'news_media_added',
                "{$note}\nSilakan kirim kronologi 5W+1H atau ketik *LANJUT* jika bahan teks sudah dikirim."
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
        $allMedia = is_array($session->media_paths) ? $session->media_paths : [];
        $counts = $this->countMedia($allMedia);
        $styleSvc = app(AttractiveCopyStyleService::class);
        $mediaType = $styleSvc->detectMediaType($counts['videos'] > 0, $counts['photos']);
        $copyStyle = $styleSvc->normalizeStyle((string) ($existingFiveW['_copy_style'] ?? ''), $mediaType);
        $publishInternalWeb = array_key_exists('_publish_internal_web', $existingFiveW)
            ? (bool) $existingFiveW['_publish_internal_web']
            : true;

        try {
            $draft = $this->aiWriter->compose([
                'raw_notes' => $combinedNotes,
                'revision_note' => $revisionNote,
                'mode' => $mode,
                'copy_style' => $copyStyle,
                'media_type' => $mediaType,
                'social_only' => ! $publishInternalWeb,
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
        $fiveWToStore['_copy_style'] = $copyStyle;
        $fiveWToStore['_publish_internal_web'] = $publishInternalWeb;
        if (! empty($existingFiveW['_youtube_url'])) {
            $fiveWToStore['_youtube_url'] = $existingFiveW['_youtube_url'];
        }

        $session->update([
            'state' => WaNewsSession::STATE_PREVIEW,
            'extracted_5w1h' => $fiveWToStore,
            'ai_draft' => $draft,
        ]);

        return $this->reply('news_preview', $this->formatPreviewMessage($trusted, $session->fresh()));
    }

    protected function handlePreviewAction(AiTrustedNumber $trusted, WaNewsSession $session, string $text, ?string $mediaInput): array
    {
        // Tambah foto atau video di tahap preview
        if ($mediaInput) {
            $mediaPaths = is_array($session->media_paths) ? $session->media_paths : [];
            $stored = $this->storeIncomingMedia($mediaInput);
            if ($stored) {
                $mediaPaths[] = $stored;
                $session->update(['media_paths' => $mediaPaths]);
            }

            if ($text === '') {
                $note = $stored
                    ? $this->formatMediaSavedNote($stored, $mediaPaths)
                    : '⚠️ Media gagal diproses (format foto JPG/PNG atau video MP4/MOV maks. 20 MB).';

                return $this->reply(
                    'news_media_added',
                    "{$note}\nKetik *TERBIT* / *TERBIT TIKTOK SAJA* untuk menerbitkan atau *REVISI <catatan>*."
                );
            }
        }

        // Ubah target distribusi: TARGET TIKTOK | TARGET FB IG | TARGET TIKTOK WEB | TARGET WEB | TARGET MEDSOS | TARGET SEMUA
        $targetSelector = app(WaTargetSelectorService::class);
        if (($targetSpec = $targetSelector->parseTargetCommand($text)) !== null) {
            $resolved = $targetSelector->resolveNewsTargets($targetSpec);
            if (! $resolved['publish_internal_web'] && empty($resolved['website_ids']) && empty($resolved['social_ids'])) {
                $missingText = ! empty($resolved['missing_platforms'])
                    ? ' (Akun '.implode(', ', $resolved['missing_platforms']).' belum aktif/terhubung)'
                    : '';

                return $this->reply(
                    'news_target_empty',
                    "⚠️ Target yang dipilih tidak tersedia{$missingText}.\nContoh: *TARGET TIKTOK*, *TARGET IG FB*, *TARGET TIKTOK WEB*, *TARGET WEB*, *TARGET MEDSOS*, atau *TARGET SEMUA*."
                );
            }

            $meta = is_array($session->extracted_5w1h) ? $session->extracted_5w1h : [];
            $meta['_publish_internal_web'] = $resolved['publish_internal_web'];
            $session->update([
                'selected_website_ids' => $resolved['website_ids'],
                'selected_social_ids' => $resolved['social_ids'],
                'extracted_5w1h' => $meta,
            ]);

            $warnMissing = ! empty($resolved['missing_platforms'])
                ? "\n⚠️ Catatan: Akun ".implode(', ', $resolved['missing_platforms']).' belum aktif sehingga dilewati.'
                : '';

            return $this->reply(
                'news_target_updated',
                "🎯 *Target diperbarui:* {$resolved['summary_label']}{$warnMissing}\n\n"
                .$this->formatPreviewMessage($trusted, $session->fresh())
            );
        }

        // Ubah gaya penulisan caption: GAYA ATRAKTIF | GAYA VIDEO | GAYA CERITA | GAYA RESMI
        $styleSvc = app(AttractiveCopyStyleService::class);
        if (($newStyle = $styleSvc->parseStyleCommand($text)) !== null) {
            $meta = is_array($session->extracted_5w1h) ? $session->extracted_5w1h : [];
            $meta['_copy_style'] = $newStyle;
            $session->update(['extracted_5w1h' => $meta]);

            $draft = is_array($session->ai_draft) ? $session->ai_draft : [];
            $allMedia = is_array($session->media_paths) ? $session->media_paths : [];
            $counts = $this->countMedia($allMedia);
            $mediaType = $styleSvc->detectMediaType($counts['videos'] > 0, $counts['photos']);
            $publishInternalWeb = array_key_exists('_publish_internal_web', $meta) ? (bool) $meta['_publish_internal_web'] : true;

            $regenerated = app(NewsSocialCopyService::class)->generate([
                'judul' => (string) ($draft['judul'] ?? ''),
                'ringkasan' => (string) ($draft['ringkasan'] ?? ''),
                'konten' => (string) ($draft['konten_html'] ?? ''),
                'kategori' => (string) ($draft['kategori_saran'] ?? 'Pemerintahan'),
                'copy_style' => $newStyle,
                'media_type' => $mediaType,
                'social_only' => ! $publishInternalWeb,
                'fb_first_comment' => $publishInternalWeb,
            ], allowAi: true);

            $draft['social_captions'] = [
                'facebook' => $regenerated['facebook'],
                'instagram' => $regenerated['instagram'],
                'tiktok' => $regenerated['tiktok'],
                'tiktok_title' => $regenerated['tiktok_title'],
                'video_cover_hook' => $regenerated['video_cover_hook'],
                'copy_style' => $regenerated['copy_style'],
                'media_type' => $regenerated['media_type'],
                'fb_first_comment' => $regenerated['fb_first_comment'],
            ];
            $session->update(['ai_draft' => $draft]);

            return $this->reply(
                'news_style_updated',
                "✍️ *Gaya caption diubah ke:* {$styleSvc->styleLabel($newStyle)}\n\n"
                .app(WaSocialCaptionHelper::class)->formatFullCaptionsView($draft['social_captions'])
                ."\n\nBalas *YA* / *TERBIT TIKTOK SAJA* untuk mengirim."
            );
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

        // Konfirmasi publikasi (standar atau shortcut per platform: TERBIT TIKTOK SAJA, TERBIT IG SAJA, TERBIT WEB SAJA, dll.)
        if (($shortcut = $targetSelector->parsePublishShortcut($text)) !== null && ! $shortcut['manual_pack']) {
            $cmd = $shortcut['cmd'];
            $pin = $shortcut['pin'];

            if ($trusted->hasPin() && ! $trusted->verifyPin($pin)) {
                return $this->reply(
                    'news_pin_required',
                    "🔐 Akun Anda dilindungi PIN.\nSilakan balas: *{$cmd} <PIN_ANDA>* (contoh: {$cmd} 123456) untuk melanjutkan publikasi."
                );
            }

            if ($shortcut['override'] && is_array($shortcut['spec'])) {
                $resolved = $targetSelector->resolveNewsTargets($shortcut['spec']);
                if (! $resolved['publish_internal_web'] && empty($resolved['website_ids']) && empty($resolved['social_ids'])) {
                    $missingText = ! empty($resolved['missing_platforms'])
                        ? ' (Akun '.implode(', ', $resolved['missing_platforms']).' belum aktif/terhubung)'
                        : '';

                    return $this->reply(
                        'news_target_empty',
                        "⚠️ Gagal menerbitkan: kanal tujuan tidak tersedia{$missingText}."
                    );
                }

                return $this->finalizeAndPublish($trusted, $session, $resolved);
            }

            $meta = is_array($session->extracted_5w1h) ? $session->extracted_5w1h : [];
            $publishInternalWeb = array_key_exists('_publish_internal_web', $meta) ? (bool) $meta['_publish_internal_web'] : true;

            return $this->finalizeAndPublish($trusted, $session, [
                'publish_internal_web' => $publishInternalWeb,
                'website_ids' => is_array($session->selected_website_ids) ? $session->selected_website_ids : [],
                'social_ids' => is_array($session->selected_social_ids) ? $session->selected_social_ids : [],
            ]);
        }

        return $this->reply(
            'news_preview_help',
            "Pilihan konfirmasi draf berita:\n"
            ."• *YA* / *OK* — Terbitkan ke target saat ini\n"
            ."• *TERBIT TIKTOK SAJA* / *TERBIT IG SAJA* / *TERBIT FB SAJA* — Khusus 1 medsos (tanpa web)\n"
            ."• *TERBIT WEB SAJA* — Khusus website (tanpa medsos)\n"
            ."• *TARGET TIKTOK WEB* / *TARGET IG FB* / *TARGET SEMUA* — Ubah pilihan kanal\n"
            ."• *GAYA ATRAKTIF* / *VIDEO* / *CERITA* / *RESMI* — Ubah gaya caption\n"
            ."• *LIHAT CAPTION* — Lihat teks FB, IG & TikTok\n"
            ."• *TAGAR #kata1 #kata2* — Ubah/tambah tagar medsos\n"
            ."• *REVISI <catatan>* — Minta AI perbaiki draf\n"
            ."• Kirim foto/video untuk menambah media\n"
            .'• *BATAL* — Batalkan draf'
        );
    }

    /**
     * @param  array{publish_internal_web?: bool, website_ids?: array<int, int|string>, social_ids?: array<int, int|string>}  $targetOverride
     */
    protected function finalizeAndPublish(AiTrustedNumber $trusted, WaNewsSession $session, array $targetOverride = []): array
    {
        $draft = is_array($session->ai_draft) ? $session->ai_draft : [];
        if (empty($draft['judul']) || empty($draft['konten_html'])) {
            return $this->reply('news_empty_draft', '⚠️ Draf berita kosong. Silakan ulangi dengan mengetik */berita*.');
        }

        $meta = is_array($session->extracted_5w1h) ? $session->extracted_5w1h : [];
        $publishInternalWeb = array_key_exists('publish_internal_web', $targetOverride)
            ? (bool) $targetOverride['publish_internal_web']
            : (array_key_exists('_publish_internal_web', $meta) ? (bool) $meta['_publish_internal_web'] : true);
        $websiteIds = array_values(array_map('intval', $targetOverride['website_ids'] ?? (is_array($session->selected_website_ids) ? $session->selected_website_ids : [])));
        $socialIds = array_values(array_map('intval', $targetOverride['social_ids'] ?? (is_array($session->selected_social_ids) ? $session->selected_social_ids : [])));

        if (! $publishInternalWeb && empty($websiteIds) && empty($socialIds)) {
            return $this->reply('news_target_empty', '⚠️ Tidak ada target aktif yang dipilih. Gunakan *TARGET TIKTOK* atau *TARGET SEMUA*.');
        }

        $allMedia = is_array($session->media_paths) ? $session->media_paths : [];
        $photoPaths = array_values(array_filter($allMedia, fn ($p) => is_string($p) && ! $this->isVideoPath($p)));
        $videoPaths = array_values(array_filter($allMedia, fn ($p) => is_string($p) && $this->isVideoPath($p)));
        $thumbnail = $photoPaths[0] ?? null;
        $gallery = count($photoPaths) > 1 ? array_slice($photoPaths, 1) : null;
        $socialVideoPath = $videoPaths[0] ?? null;
        $youtubeUrl = ! empty($meta['_youtube_url']) && YoutubeHelper::extractId((string) $meta['_youtube_url'])
            ? (string) $meta['_youtube_url']
            : null;

        $socialCaptions = is_array($draft['social_captions'] ?? null) ? $draft['social_captions'] : [];
        $socialCaptions['_publish_mode'] = $publishInternalWeb ? 'web_and_social' : 'social_only';
        $socialCaptions['_target_prefs'] = [
            'publish_internal_web' => $publishInternalWeb,
            'website_ids' => $websiteIds,
            'social_ids' => $socialIds,
        ];

        $canAutoPublish = $trusted->canAutoPublishNews();
        $publishWebNow = $canAutoPublish && $publishInternalWeb;
        $status = $publishWebNow ? 'published' : 'draft';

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
            'social_captions' => $socialCaptions,
            'status' => $status,
            'published_at' => $publishWebNow ? now() : null,
            'input_channel' => 'whatsapp',
            'author_id' => $this->resolveAuthorId(),
            'source_trusted_number_id' => $trusted->id,
        ]);

        $session->update([
            'berita_id' => $berita->id,
            'selected_website_ids' => $websiteIds,
            'selected_social_ids' => $socialIds,
            'state' => WaNewsSession::STATE_COMPLETED,
        ]);

        $actionLog = $canAutoPublish
            ? ($publishInternalWeb ? 'news_publish' : 'news_publish_social_only')
            : 'news_submit_review';
        $this->logCommand($trusted, $session->phone, $actionLog, $berita->judul);

        $publicUrl = route('public.berita.show', $berita->slug);
        $targetSummary = app(WaTargetSelectorService::class)->formatNewsTargetSummary($publishInternalWeb, $websiteIds, $socialIds);

        if ($canAutoPublish) {
            $logs = $this->orchestrator->dispatchForBerita($berita, $websiteIds, $socialIds);

            $targetLines = [];
            if ($publishInternalWeb) {
                $targetLines[] = '✅ Website Internal (Tayang)';
            }
            foreach ($logs as $log) {
                $targetLines[] = '⏳ '.$log->target_name_snapshot.' (Sedang dikirim)';
            }

            $tiktokClipNote = '';
            $hasTikTokTarget = ! empty($socialIds)
                && SocialMediaAccount::whereIn('id', $socialIds)
                    ->whereRaw('LOWER(platform) = ?', ['tiktok'])
                    ->exists();
            if ($hasTikTokTarget && $socialVideoPath) {
                $ttLines = [];
                $coverHook = trim((string) ($socialCaptions['video_cover_hook'] ?? ''));
                $ttCap = trim((string) ($socialCaptions['tiktok'] ?? ''));
                if ($coverHook !== '') {
                    $ttLines[] = "Teks Sampul 3 Detik: {$coverHook}";
                }
                if ($ttCap !== '') {
                    $ttLines[] = $ttCap;
                }
                if (! empty($ttLines)) {
                    $tiktokClipNote = "\n\n*Caption TikTok (siap salin ke Draf):*\n".implode("\n", $ttLines);
                }
            }

            if (! $publishInternalWeb) {
                return $this->reply(
                    'news_published_social_only',
                    "🎬 *KONTEN MEDSOS DIPROSES (#{$berita->id})*\n"
                    ."_(Mode khusus media sosial — tidak ditampilkan di halaman berita website)_\n\n"
                    ."*Judul:* {$berita->judul}\n"
                    ."*Status Distribusi:*\n".implode("\n", $targetLines)
                    .$tiktokClipNote
                    ."\n\nHasil pengiriman ke setiap kanal akan dikabarkan lewat WhatsApp ini."
                );
            }

            return $this->reply(
                'news_published',
                "🎉 *BERITA TERBIT DI WEBSITE INTERNAL (#{$berita->id})*\n\n"
                ."*Judul:* {$berita->judul}\n"
                ."*Link:* {$publicUrl}\n\n"
                ."*Status Distribusi:*\n".implode("\n", $targetLines)
                .$tiktokClipNote
                ."\n\nHasil pengiriman ke setiap portal/medsos akan dikabarkan lewat WhatsApp ini."
            );
        }

        // Jika Kontributor -> notifikasi Editor/Super Admin untuk approval
        $this->notifyEditorsForApproval($berita, $trusted, $targetSummary);

        return $this->reply(
            'news_pending_review',
            "📨 *DRAF BERITA TERKIRIM UNTUK PERSETUJUAN (#{$berita->id})*\n\n"
            ."*Judul:* {$berita->judul}\n"
            ."*Target Diminta:* {$targetSummary}\n"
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

        $captions = is_array($berita->social_captions) ? $berita->social_captions : [];
        $prefs = is_array($captions['_target_prefs'] ?? null) ? $captions['_target_prefs'] : null;
        $publishInternalWeb = $prefs !== null
            ? (bool) ($prefs['publish_internal_web'] ?? true)
            : (($captions['_publish_mode'] ?? '') !== 'social_only');

        if ($publishInternalWeb) {
            $berita->update([
                'status' => 'published',
                'published_at' => now(),
                'reviewed_at' => now(),
            ]);
        } else {
            $berita->update([
                'reviewed_at' => now(),
            ]);
        }

        $websiteIds = $prefs !== null
            ? array_values(array_map('intval', (array) ($prefs['website_ids'] ?? [])))
            : ($publishInternalWeb
                ? NewsDistributionTarget::where('is_active', true)->where('is_default_selected', true)->pluck('id')->all()
                : []);
        $socialIds = $prefs !== null
            ? array_values(array_map('intval', (array) ($prefs['social_ids'] ?? [])))
            : SocialMediaAccount::where('is_active', true)->pluck('id')->all();

        $logs = $this->orchestrator->dispatchForBerita($berita, $websiteIds, $socialIds);
        $publicUrl = route('public.berita.show', $berita->slug);

        // Kabari kontributor jika berasal dari WA
        if ($berita->sourceTrustedNumber && $berita->sourceTrustedNumber->phone_number) {
            $linkLine = $publishInternalWeb ? "\nLink: {$publicUrl}" : "\n_(Mode khusus media sosial — tidak tampil di halaman berita web)_";
            WhatsAppManager::send(
                $berita->sourceTrustedNumber->phone_number,
                "✅ Berita Anda *#{$berita->id} ({$berita->judul})* telah *DISETUJUI* oleh {$approver->name} dan sedang didistribusikan.{$linkLine}"
            );
        }

        $this->logCommand($approver, $approver->phone_number, 'news_approve', "#{$berita->id} {$berita->judul}");

        $statusHeader = $publishInternalWeb
            ? "✅ *Berita #{$berita->id} Disetujui & Diterbitkan*\nJudul: {$berita->judul}\nLink: {$publicUrl}\n"
            : "✅ *Konten Medsos #{$berita->id} Disetujui (Tanpa Web)*\nJudul: {$berita->judul}\n";

        return $this->reply(
            'news_approved',
            $statusHeader.'Distribusi dijadwalkan ke '.count($logs).' kanal.'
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

    protected function notifyEditorsForApproval(Berita $berita, AiTrustedNumber $contributor, string $targetSummary = ''): void
    {
        $editors = AiTrustedNumber::where('is_active', true)
            ->where(function ($q) {
                $q->where('role', AiTrustedNumber::ROLE_SUPER_ADMIN)
                    ->orWhere('can_auto_publish_news', true);
            })
            ->where('id', '!=', $contributor->id)
            ->get();

        $editUrl = route('kecamatan.berita.edit', $berita->id);
        $targetLine = $targetSummary !== '' ? "\nTarget: {$targetSummary}" : '';
        $msg = "📰 *PERMINTAAN PERSETUJUAN BERITA #{$berita->id}*\n"
            ."Pelapor: {$contributor->name}\n"
            ."Judul: *{$berita->judul}*{$targetLine}\n"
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
        $meta = is_array($session->extracted_5w1h) ? $session->extracted_5w1h : [];
        $allMedia = is_array($session->media_paths) ? $session->media_paths : [];
        $counts = $this->countMedia($allMedia);
        $hasVideo = $counts['videos'] > 0;
        $youtubeUrl = (string) ($meta['_youtube_url'] ?? '');
        $ytLine = $youtubeUrl !== '' ? "\n*Video YouTube:* {$youtubeUrl}" : '';
        $vidLine = $hasVideo ? "\n*Video Medsos:* {$counts['videos']} video MP4 (otomatis hapus 30m pasca-terbit)" : '';
        $videoWebNote = $hasVideo
            ? "\n💡 _File video MP4 tidak tayang di halaman berita web — gunakan *TERBIT TIKTOK SAJA* bila ingin kirim khusus ke TikTok._"
            : '';

        $publishInternalWeb = array_key_exists('_publish_internal_web', $meta) ? (bool) $meta['_publish_internal_web'] : true;
        $wIds = is_array($session->selected_website_ids) ? $session->selected_website_ids : [];
        $sIds = is_array($session->selected_social_ids) ? $session->selected_social_ids : [];
        $targetSummary = app(WaTargetSelectorService::class)->formatNewsTargetSummary($publishInternalWeb, $wIds, $sIds);

        $styleSvc = app(AttractiveCopyStyleService::class);
        $mediaType = $styleSvc->detectMediaType($hasVideo, $counts['photos']);
        $copyStyle = $styleSvc->normalizeStyle((string) ($meta['_copy_style'] ?? ($draft['social_captions']['copy_style'] ?? '')), $mediaType);
        $styleLabel = $styleSvc->styleLabel($copyStyle);

        $coverHook = trim((string) ($draft['social_captions']['video_cover_hook'] ?? ''));
        $coverHookLine = ($hasVideo && $coverHook !== '') ? "\n*Teks Sampul 3 Detik:* {$coverHook}" : '';

        $pinHint = $trusted->hasPin() ? ' <PIN>' : '';
        $publishActionLabel = $trusted->canAutoPublishNews() ? 'Terbitkan ke target aktif di atas' : 'Kirim ke Editor untuk persetujuan';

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
            ."*Foto terlampir:* {$counts['photos']} gambar{$vidLine}{$ytLine}{$coverHookLine}\n"
            ."*Target:* {$targetSummary}\n"
            ."*Gaya Caption:* {$styleLabel}{$videoWebNote}\n\n"
            ."*Isi Berita:*\n{$plain}{$tagSection}\n\n"
            ."*Konfirmasi:*\n"
            ."• *YA{$pinHint}* / *OK{$pinHint}* — {$publishActionLabel}\n"
            ."• *TERBIT TIKTOK SAJA{$pinHint}* — Khusus TikTok (tanpa web/FB/IG)\n"
            ."• *TERBIT IG SAJA{$pinHint}* / *TERBIT FB SAJA{$pinHint}* / *TERBIT WEB SAJA{$pinHint}*\n"
            ."• *TARGET TIKTOK WEB* / *TARGET IG FB* / *TARGET SEMUA*\n"
            ."• *GAYA ATRAKTIF* / *VIDEO* / *CERITA* / *RESMI*\n"
            ."• *LIHAT CAPTION* — Lihat teks lengkap FB, IG & TikTok\n"
            ."• *TAGAR #kata1 #kata2* — Ubah/tambah tagar medsos\n"
            ."• *REVISI <catatan>* — Perbaiki isi berita\n"
            ."• Kirim foto/video lagi untuk menambah media\n"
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
            }

            $stored = app(WaMediaDownloader::class)->storeImageOrVideo(
                $mediaInput,
                'berita/wa/'.now()->format('Y/m'),
                'social_videos/berita',
                'wa_',
                false
            );

            return $stored['path'] ?? null;
        } catch (\Throwable $e) {
            Log::warning('[NewsCreationBot] Gagal mengunduh media WA', ['error' => $e->getMessage()]);

            return null;
        }
    }

    protected function isVideoPath(string $path): bool
    {
        return str_starts_with($path, 'social_videos/')
            || (bool) preg_match('/\.(mp4|mov)$/i', $path);
    }

    /**
     * @param  array<int, mixed>  $mediaPaths
     * @return array{photos: int, videos: int}
     */
    protected function countMedia(array $mediaPaths): array
    {
        $photos = 0;
        $videos = 0;
        foreach ($mediaPaths as $p) {
            if (! is_string($p) || $p === '') {
                continue;
            }
            if ($this->isVideoPath($p)) {
                $videos++;
            } else {
                $photos++;
            }
        }

        return ['photos' => $photos, 'videos' => $videos];
    }

    /**
     * @param  array<int, mixed>  $allMedia
     */
    protected function formatMediaSavedNote(string $storedPath, array $allMedia): string
    {
        $counts = $this->countMedia($allMedia);
        if ($this->isVideoPath($storedPath)) {
            return "🎬 Video MP4 diterima ({$counts['videos']} video, {$counts['photos']} foto — otomatis hapus 30m pasca-terbit).";
        }

        return "📷 Foto diterima ({$counts['photos']} foto".($counts['videos'] > 0 ? ", {$counts['videos']} video MP4" : '').').';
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

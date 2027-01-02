<?php

namespace App\Services\WhatsApp;

use App\Contracts\WaBotFlowInterface;
use App\Models\AiCommandLog;
use App\Models\AiTrustedNumber;
use App\Models\Umkm;
use App\Models\UmkmAdminLog;
use App\Models\UmkmBlastCampaign;
use App\Models\WaNewsSession;
use App\Models\WaUmkmPromoSession;
use App\Services\SocialMedia\AttractiveCopyStyleService;
use App\Services\UmkmBlastingService;
use App\Services\UmkmMarketingAiService;
use App\Services\UmkmPhotoStudioService;
use App\Services\UmkmTakedownService;
use App\Services\Wilayah\DesaMatcherService;
use App\Support\PhoneNormalizer;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * State Machine Pembuatan & Approval Promosi UMKM via WhatsApp Bot
 * khusus Admin Nomor Terpercaya (AiTrustedNumber) dengan 2 Mode:
 * 1) Mode Panduan Terstruktur (5 Langkah)
 * 2) Mode Cerita Bebas (AI Auto-Expand Copywriting)
 */
class UmkmPromoBotHandler implements WaBotFlowInterface
{
    protected const GUIDED_STEPS = ['usaha_desa', 'produk_harga', 'wa_penjual', 'keunggulan', 'foto'];

    protected const FIELD_LABELS = [
        'nama_usaha' => 'Nama Usaha',
        'desa' => 'Desa',
        'nama_produk' => 'Produk/Jasa',
        'harga' => 'Harga',
        'no_wa_penjual' => 'WA Penjual',
        'keunggulan' => 'Keunggulan/Promo',
    ];

    public function __construct(
        protected UmkmMarketingAiService $aiService,
        protected UmkmBlastingService $blastingService
    ) {}

    /**
     * Kembalikan array response bot jika pesan ditangani, atau null agar dilanjutkan ke handler lain.
     */
    public function tryHandle(string $phone, string $message, ?string $mediaInput = null): ?array
    {
        $trusted = AiTrustedNumber::findActiveByPhone($phone);
        if (! $trusted) {
            return null;
        }

        $trimmed = trim($message);
        $isPromoCommand = (bool) preg_match('/^([#\/!]promo|buat\s+promo|promosi\s+umkm|setuju\s+promo\s+#?\d+|tolak\s+promo\s+#?\d+|tarik\s+promo\s+#?\d+|selesai\s+tarik\s+#?\d+)/i', $trimmed);
        $hasActiveSession = WaUmkmPromoSession::where('phone', $phone)
            ->whereIn('state', WaUmkmPromoSession::activeStates())
            ->exists();

        if (! $isPromoCommand && ! $hasActiveSession) {
            return null;
        }

        try {
            return Cache::lock("wa_umkm_promo_phone:{$phone}", 35)->block(15, function () use ($trusted, $phone, $trimmed, $mediaInput) {
                return $this->processLocked($trusted, $phone, $trimmed, $mediaInput);
            });
        } catch (LockTimeoutException $e) {
            return $this->reply(
                'umkm_promo_busy',
                '⏳ Pesan promo Anda sebelumnya masih sedang diproses. Mohon tunggu 5 detik lalu kirim ulang.'
            );
        }
    }

    protected function processLocked(AiTrustedNumber $trusted, string $phone, string $trimmed, ?string $mediaInput): ?array
    {
        if ($trimmed === '[PHOTO_UPLOAD]') {
            $trimmed = '';
        }
        $upper = strtoupper($trimmed);

        // 1. Perintah Approval & Takedown Editor/Admin: SETUJU / TOLAK / TARIK / SELESAI TARIK
        if ($trusted->canAutoPublishUmkmPromo()) {
            if (preg_match('/^SETUJU\s+PROMO\s+#?(\d+)$/i', $trimmed, $m)) {
                return $this->handleApprovePromo($trusted, (int) $m[1]);
            }

            if (preg_match('/^TOLAK\s+PROMO\s+#?(\d+)\s+(.+)$/is', $trimmed, $m)) {
                return $this->handleRejectPromo($trusted, (int) $m[1], trim($m[2]));
            }

            if (preg_match('/^TARIK\s+PROMO\s+#?(\d+)(?:\s+(.+))?$/is', $trimmed, $m)) {
                return $this->handleWithdrawPromo($trusted, (int) $m[1], trim((string) ($m[2] ?? '')));
            }

            if (preg_match('/^SELESAI\s+TARIK\s+#?(\d+)$/i', $trimmed, $m)) {
                return $this->handleCompleteManualTakedown($trusted, (int) $m[1]);
            }
        }

        // 2. Cek apakah sudah ada sesi promo aktif
        $activeSession = WaUmkmPromoSession::findActiveForPhone($phone);

        // 3. Perintah mulai promo baru: #promo (standar), /promo, !promo, buat promo, promosi umkm
        if (preg_match('/^([#\/!]promo|buat\s+promo|promosi\s+umkm)\b(.*)$/is', $trimmed, $m)) {
            if (! $trusted->canCreateUmkmPromo()) {
                return $this->reply(
                    'umkm_promo_unauthorized',
                    "Maaf {$trusted->name}, nomor Anda belum diaktifkan izin *Promosi UMKM Admin*. Hubungi Super Admin Kecamatan."
                );
            }

            // Batalkan sesi berita atau promo lama agar tidak tumpang tindih
            if ($activeSession) {
                $activeSession->update(['state' => WaUmkmPromoSession::STATE_CANCELLED]);
            }
            WaNewsSession::where('phone', $phone)
                ->whereIn('state', WaNewsSession::activeStates())
                ->update(['state' => WaNewsSession::STATE_CANCELLED]);

            $initialText = trim($m[2]);
            if ($initialText !== '') {
                return $this->startStoryMode($trusted, $phone, $initialText, $mediaInput);
            }

            return $this->startChooseMode($trusted, $phone, $mediaInput);
        }

        if (! $activeSession) {
            return null;
        }

        // Anti-duplikat webhook dalam 10 detik terakhir
        $msgHash = hash('sha256', $trimmed.'|'.(string) $mediaInput);
        if ($activeSession->last_message_hash === $msgHash && $activeSession->updated_at !== null && abs($activeSession->updated_at->diffInSeconds(now(), true)) <= 10) {
            return $this->reply('umkm_promo_duplicate', '⏳ Pesan sebelumnya sedang diproses, mohon tunggu sebentar.');
        }

        $activeSession->update([
            'last_message_hash' => $msgHash,
            'expires_at' => now()->addHours(2),
        ]);

        // 4. Perintah batal (fast-path multi-bahasa + AI kontekstual)
        if (app(CancelIntentDetector::class)->isCancel($trimmed, "Pembuatan Promosi UMKM ({$activeSession->state})", [
            'has_media' => $mediaInput !== null && trim((string) $mediaInput) !== '',
            'skip_words' => ['lewati', 'skip', 'tidak', 'belum', 'tanpa foto', 'selesai', 'terbitkan', 'publish', 'edit', 'ubah'],
        ])) {
            $activeSession->update(['state' => WaUmkmPromoSession::STATE_CANCELLED]);

            return $this->reply('umkm_promo_cancelled', '❌ Sesi pembuatan promosi UMKM telah dibatalkan.');
        }

        // 5. Routing berdasarkan state
        return match ($activeSession->state) {
            WaUmkmPromoSession::STATE_CHOOSE_MODE => $this->handleChooseMode($trusted, $activeSession, $trimmed, $mediaInput),
            WaUmkmPromoSession::STATE_GUIDED_INPUT => $this->handleGuidedInput($trusted, $activeSession, $trimmed, $mediaInput),
            WaUmkmPromoSession::STATE_STORY_INPUT => $this->handleStoryInput($trusted, $activeSession, $trimmed, $mediaInput),
            WaUmkmPromoSession::STATE_CONFIRM_DATA => $this->handleConfirmData($trusted, $activeSession, $trimmed, $mediaInput),
            WaUmkmPromoSession::STATE_PREVIEW => $this->handlePreviewAction($trusted, $activeSession, $trimmed, $mediaInput),
            default => null,
        };
    }

    protected function startChooseMode(AiTrustedNumber $trusted, string $phone, ?string $mediaInput): array
    {
        $mediaPaths = [];
        if ($mediaInput) {
            $mediaPaths = $this->appendIncomingMedia($mediaPaths, $mediaInput);
        }

        WaUmkmPromoSession::create([
            'trusted_number_id' => $trusted->id,
            'phone' => $phone,
            'state' => WaUmkmPromoSession::STATE_CHOOSE_MODE,
            'mode' => 'guided_promo',
            'raw_inputs' => [],
            'media_paths' => $mediaPaths,
            'extracted_data' => [
                '_target_platforms' => WaTargetSelectorService::ALL_SOCIAL_PLATFORMS,
            ],
            'expires_at' => now()->addHours(2),
        ]);

        $trusted->update(['last_command_at' => now()]);
        $mediaNote = count($mediaPaths) > 0
            ? "\n".$this->formatMediaNote($mediaPaths)."\n"
            : '';

        return $this->reply(
            'umkm_promo_choose_mode',
            "📣 *PROMOSI UMKM VIA WHATSAPP (MODE ADMIN)*{$mediaNote}\n"
            ."Silakan pilih cara membuat konten promosi UMKM:\n\n"
            ."*1.* *Mode Panduan Terstruktur (5 Langkah)*\n"
            ."Bot memandu input satu per satu (Nama Usaha & Desa, Produk & Harga, No. WA Penjual, Keunggulan, Foto/Video) agar data katalog rapi.\n\n"
            ."*2.* *Mode Cerita Bebas (AI Kembangkan Otomatis)*\n"
            ."Cukup ketik cerita santai tentang produk UMKM + kirim foto atau video MP4, AI otomatis mengekstrak data & membuat copywriting promosi FB, IG, TikTok & WA.\n\n"
            .'Balas angka *1* atau *2* untuk mulai _(ketik *BATAL* untuk berhenti)_.'
        );
    }

    protected function handleChooseMode(AiTrustedNumber $trusted, WaUmkmPromoSession $session, string $text, ?string $mediaInput): array
    {
        $mediaPaths = is_array($session->media_paths) ? $session->media_paths : [];
        if ($mediaInput) {
            $updatedPaths = $this->appendIncomingMedia($mediaPaths, $mediaInput);
            if ($updatedPaths !== $mediaPaths) {
                $mediaPaths = $updatedPaths;
                $session->update(['media_paths' => $mediaPaths]);
            }
            if ($text === '') {
                return $this->reply('umkm_promo_media', $this->formatMediaNote($mediaPaths)."\nSilakan balas *1* (Mode Panduan) atau *2* (Mode Cerita Bebas).");
            }
        }

        $lower = strtolower(trim($text));

        if (in_array($lower, ['1', 'panduan', 'terstruktur', 'form', 'mode 1'], true)) {
            $session->update([
                'state' => WaUmkmPromoSession::STATE_GUIDED_INPUT,
                'mode' => 'guided_promo',
                'extracted_data' => ['_step' => 'usaha_desa'],
            ]);

            return $this->reply(
                'umkm_promo_guided_start',
                "📣 *Mode 1 — Panduan Terstruktur UMKM Aktif*\nKetik *BATAL* kapan saja untuk berhenti.\n\n"
                .$this->guidedQuestion('usaha_desa')
            );
        }

        if (in_array($lower, ['2', 'cerita', 'cerita bebas', 'bebas', 'ai', 'auto', 'kembangkan', 'mode 2'], true)) {
            $session->update([
                'state' => WaUmkmPromoSession::STATE_STORY_INPUT,
                'mode' => 'story_expand_promo',
            ]);

            return $this->reply(
                'umkm_promo_story_start',
                "✍️ *Mode 2 — Cerita Bebas Promo UMKM (AI Auto-Expand) Aktif*\n\n"
                ."Ceritakan tentang usaha/produk UMKM yang ingin dipromosikan (boleh beberapa pesan chat) dan kirim *foto produknya*.\n\n"
                ."💡 _Tips: Sebutkan nama usaha/produk, desa, harga (jika ada), keunggulan, dan nomor WA penjual agar pembeli bisa langsung order._\n\n"
                .'Jika cerita & foto sudah lengkap, balas *PROSES* untuk mengembangkan copywriting secara otomatis.'
            );
        }

        // Smart fallback: jika admin langsung mengetik deskripsi panjang (>= 45 karakter)
        if (mb_strlen($text) >= 45) {
            $session->update([
                'state' => WaUmkmPromoSession::STATE_STORY_INPUT,
                'mode' => 'story_expand_promo',
                'raw_inputs' => [$text],
            ]);

            return $this->runAiAndBuildPreview($trusted, $session->fresh());
        }

        return $this->reply(
            'umkm_promo_choose_retry',
            "Mohon balas angka *1* (Mode Panduan Terstruktur) atau *2* (Mode Cerita Bebas AI Auto-Expand).\nKetik *BATAL* untuk keluar."
        );
    }

    protected function guidedQuestion(string $step): string
    {
        return match ($step) {
            'usaha_desa' => "(1/5) Apa *Nama Usaha & Desa*-nya?\nFormat: *Nama Usaha - Nama Desa*\nContoh: _Kerupuk Bu Siti - Desa ".(appProfile()->sampleDesaNames(1)[0] ?? 'Sukamaju').'_',
            'produk_harga' => "(2/5) Apa *Nama Produk/Jasa & Harga/Tarif*-nya?\nFormat: *Nama Produk - Harga*\nContoh: _Kerupuk Udang 250gr - 15000_ atau _Ojek Lokal - 10000_ (tulis *-* jika tanya WA)",
            'wa_penjual' => "(3/5) Berapa *Nomor WhatsApp Penjual* untuk tombol order?\nContoh: _081234567890_ atau kirim *Kartu Kontak WA* (ketik *-* jika belum ada)",
            'keunggulan' => "(4/5) Apa *keunggulan produk/jasa / info promo*-nya?\nContoh: _Respon cepat area ".appProfile()->short_region_name.', siap panggil_ (ketik *-* untuk lewati)',
            'foto' => '📷 (5/5) Silakan *kirim foto produk / foto diri penyedia jasa / foto armada atau tempat kerja* (boleh lebih dari satu), atau *video pendek MP4/MOV* (maks. 20 MB). Jika belum ada media, ketik *SELESAI* (untuk Jasa tanpa foto, kartu info layanan dibuat otomatis).',
            default => 'Silakan lanjutkan.',
        };
    }

    protected function handleGuidedInput(AiTrustedNumber $trusted, WaUmkmPromoSession $session, string $text, ?string $mediaInput): array
    {
        $data = is_array($session->extracted_data) ? $session->extracted_data : [];
        $step = (string) ($data['_step'] ?? 'usaha_desa');
        if (! in_array($step, self::GUIDED_STEPS, true)) {
            $step = 'usaha_desa';
        }

        $mediaPaths = is_array($session->media_paths) ? $session->media_paths : [];
        $mediaAdded = false;
        if ($mediaInput) {
            $updatedPaths = $this->appendIncomingMedia($mediaPaths, $mediaInput);
            if ($updatedPaths !== $mediaPaths) {
                $mediaPaths = $updatedPaths;
                $mediaAdded = true;
                $session->update(['media_paths' => $mediaPaths]);
            }
        }

        if ($step === 'foto') {
            $finish = in_array(strtoupper($text), ['SELESAI', 'LEWATI', 'SKIP', 'TIDAK', 'TIDAK ADA', 'CUKUP', 'PROSES', 'LANJUT'], true);
            if ($finish) {
                $data['_step'] = 'confirm';
                $session->update([
                    'state' => WaUmkmPromoSession::STATE_CONFIRM_DATA,
                    'extracted_data' => $data,
                ]);

                return $this->reply('umkm_promo_confirm', $this->formatRecap($session->fresh()));
            }

            if ($mediaAdded) {
                return $this->reply('umkm_promo_media', $this->formatMediaNote($mediaPaths)."\nKirim foto/video lagi atau ketik *SELESAI* untuk lanjut.");
            }

            return $this->reply('umkm_promo_guided_photo', $this->guidedQuestion('foto'));
        }

        if ($text === '') {
            $note = $mediaAdded ? $this->formatMediaNote($mediaPaths)." Silakan jawab langkah berikut:\n\n" : '';

            return $this->reply('umkm_promo_guided_repeat', $note.$this->guidedQuestion($step));
        }

        if ($step === 'usaha_desa') {
            $parts = preg_split('/\s*[-–|]\s*/u', $text, 2);
            $data['nama_usaha'] = trim((string) ($parts[0] ?? $text));
            $rawDesa = trim((string) ($parts[1] ?? ''));
            $rawDesa = trim((string) preg_replace('/^desa\s+/i', '', $rawDesa));

            if ($rawDesa === '') {
                $data['desa'] = appProfile()->short_region_name;
            } else {
                $matcher = app(DesaMatcherService::class);
                if ($matcher->hasKnownDesas()) {
                    $match = $matcher->match($rawDesa);
                    if ($match['matched'] && $match['desa']) {
                        $data['desa'] = (string) $match['desa']->nama_desa;
                    } else {
                        $suggestions = ! empty($match['suggested_names'])
                            ? "\nMungkin maksud Anda: *".implode('*, *', $match['suggested_names']).'*.'
                            : '';

                        return $this->reply(
                            'umkm_promo_desa_invalid',
                            "⚠️ Desa *{$rawDesa}* tidak ditemukan dalam daftar desa resmi wilayah kami.{$suggestions}\n\n"
                            ."Mohon ketik ulang dengan nama desa yang benar.\n"
                            ."Contoh: *{$data['nama_usaha']} - Desa ".(appProfile()->sampleDesaNames(1)[0] ?? 'Sukamaju').'*'
                        );
                    }
                } else {
                    $data['desa'] = $rawDesa;
                }
            }

            // Cek apakah usaha sudah terdaftar di DB agar WA penjual otomatis terisi
            $existing = Umkm::whereRaw('LOWER(nama_usaha) = ?', [strtolower($data['nama_usaha'])])->first();
            if ($existing) {
                $session->update(['umkm_id' => $existing->id]);
                if (! empty($existing->no_wa)) {
                    $data['no_wa_penjual'] = $existing->no_wa;
                }
                if (! empty($existing->desa)) {
                    $data['desa'] = $existing->desa;
                }
                if (! empty($existing->jenis_usaha)) {
                    $data['jenis_usaha'] = $existing->jenis_usaha;
                }
            }
        } elseif ($step === 'produk_harga') {
            $parts = preg_split('/\s*[-–|]\s*/u', $text, 2);
            $data['nama_produk'] = trim((string) ($parts[0] ?? $text));
            $rawHarga = trim((string) ($parts[1] ?? ''));
            $data['harga'] = ($rawHarga === '' || $rawHarga === '-') ? '' : $rawHarga;
            if (empty($data['jenis_usaha'])) {
                $data['jenis_usaha'] = Umkm::inferJenisUsaha(
                    (string) ($data['nama_usaha'] ?? ''),
                    (string) ($data['nama_produk'] ?? ''),
                    (string) ($data['keunggulan'] ?? '')
                );
            }
        } elseif ($step === 'wa_penjual') {
            $data['no_wa_penjual'] = $text === '-' ? '' : $this->normalizeWa($text);
        } elseif ($step === 'keunggulan') {
            $data['keunggulan'] = $text === '-' ? '' : $text;
        }

        $nextIndex = array_search($step, self::GUIDED_STEPS, true) + 1;
        $next = self::GUIDED_STEPS[$nextIndex] ?? 'foto';

        // Lewati langkah wa_penjual jika sudah otomatis terisi dari UMKM terdaftar
        if ($next === 'wa_penjual' && ! empty($data['no_wa_penjual'])) {
            $next = 'keunggulan';
        }

        $data['_step'] = $next;
        $session->update(['extracted_data' => $data]);

        return $this->reply('umkm_promo_guided_next', $this->guidedQuestion($next));
    }

    protected function startStoryMode(AiTrustedNumber $trusted, string $phone, string $initialText, ?string $mediaInput): array
    {
        $mediaPaths = [];
        if ($mediaInput) {
            $mediaPaths = $this->appendIncomingMedia($mediaPaths, $mediaInput);
        }

        $session = WaUmkmPromoSession::create([
            'trusted_number_id' => $trusted->id,
            'phone' => $phone,
            'state' => WaUmkmPromoSession::STATE_STORY_INPUT,
            'mode' => 'story_expand_promo',
            'raw_inputs' => $initialText !== '' ? [$initialText] : [],
            'media_paths' => $mediaPaths,
            'extracted_data' => [
                '_target_platforms' => WaTargetSelectorService::ALL_SOCIAL_PLATFORMS,
            ],
            'expires_at' => now()->addHours(2),
        ]);

        $trusted->update(['last_command_at' => now()]);

        if (mb_strlen($initialText) >= 25) {
            return $this->runAiAndBuildPreview($trusted, $session);
        }

        return $this->reply(
            'umkm_promo_story_collecting',
            "✍️ *Mode Cerita Bebas Promo UMKM Aktif*\nCatatan awal diterima. Silakan lanjutkan detail produk & kirim foto, lalu ketik *PROSES*."
        );
    }

    protected function handleStoryInput(AiTrustedNumber $trusted, WaUmkmPromoSession $session, string $text, ?string $mediaInput): array
    {
        $mediaPaths = is_array($session->media_paths) ? $session->media_paths : [];
        $mediaAdded = false;
        if ($mediaInput) {
            $updatedPaths = $this->appendIncomingMedia($mediaPaths, $mediaInput);
            if ($updatedPaths !== $mediaPaths) {
                $mediaPaths = $updatedPaths;
                $mediaAdded = true;
            }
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
            if (mb_strlen($combined) < 12) {
                return $this->reply(
                    'umkm_promo_story_short',
                    '⚠️ Cerita produk masih terlalu singkat. Mohon tulis minimal nama usaha/produk dan desanya, lalu ketik *PROSES*.'
                );
            }

            return $this->runAiAndBuildPreview($trusted, $session->fresh());
        }

        $parts = count($rawInputs);
        $counts = $this->countMedia($mediaPaths);
        $mediaLabel = $counts['videos'] > 0
            ? "{$counts['photos']} foto, {$counts['videos']} video MP4"
            : "{$counts['photos']} foto";
        $note = $mediaAdded ? ($counts['videos'] > 0 && $this->isVideoPath((string) end($mediaPaths)) ? '🎬 Video MP4 & ' : '📷 Foto & ') : '📝 ';

        return $this->reply(
            'umkm_promo_story_chunk',
            "{$note}Info produk diterima ({$parts} bagian teks, {$mediaLabel}).\n"
            .'Lanjut tambah info/foto/video, atau balas *PROSES* untuk membuat copywriting promosi otomatis.'
        );
    }

    protected function formatRecap(WaUmkmPromoSession $session): string
    {
        $data = is_array($session->extracted_data) ? $session->extracted_data : [];
        $lines = [];
        foreach (self::FIELD_LABELS as $key => $label) {
            $val = trim((string) ($data[$key] ?? ''));
            $lines[] = "• *{$label}:* ".($val !== '' ? $val : '_(kosong)_');
        }
        $counts = $this->countMedia(is_array($session->media_paths) ? $session->media_paths : []);
        $vidLine = $counts['videos'] > 0 ? "\n• *Video Produk:* {$counts['videos']} video MP4" : '';

        return "📋 *Rekap Data Promosi UMKM*\n\n".implode("\n", $lines)."\n• *Foto Produk:* {$counts['photos']} gambar{$vidLine}\n\n"
            ."Apakah data ini sudah benar?\n"
            ."• Balas *YA* untuk disusun AI menjadi copywriting FB, IG, TikTok & WA\n"
            ."• Balas *UBAH <bagian> <isi baru>* (bagian: usaha, desa, produk, harga, wa, keunggulan)\n"
            .'• Kirim foto/video untuk menambah media • *BATAL* untuk membatalkan';
    }

    protected function handleConfirmData(AiTrustedNumber $trusted, WaUmkmPromoSession $session, string $text, ?string $mediaInput): array
    {
        $data = is_array($session->extracted_data) ? $session->extracted_data : [];

        if ($mediaInput) {
            $mediaPaths = is_array($session->media_paths) ? $session->media_paths : [];
            $updatedPaths = $this->appendIncomingMedia($mediaPaths, $mediaInput);
            if ($updatedPaths !== $mediaPaths) {
                $mediaPaths = $updatedPaths;
                $session->update(['media_paths' => $mediaPaths]);
            }
            if ($text === '') {
                return $this->reply('umkm_promo_media', $this->formatMediaNote($mediaPaths)."\nBalas *YA* jika data sudah benar.");
            }
        }

        if (preg_match('/^(ya|iya|ok|oke|yes|y|benar|lanjut|proses)[\s.!]*$/i', $text)) {
            return $this->runAiAndBuildPreview($trusted, $session->fresh());
        }

        if (preg_match('/^ubah\s+(usaha|desa|produk|harga|wa|keunggulan)\s+(.+)$/is', $text, $m)) {
            $map = [
                'usaha' => 'nama_usaha',
                'desa' => 'desa',
                'produk' => 'nama_produk',
                'harga' => 'harga',
                'wa' => 'no_wa_penjual',
                'keunggulan' => 'keunggulan',
            ];
            $key = $map[strtolower($m[1])] ?? null;
            if ($key) {
                $val = trim($m[2]);
                $data[$key] = $key === 'no_wa_penjual' ? $this->normalizeWa($val) : $val;
                $session->update(['extracted_data' => $data]);

                return $this->reply('umkm_promo_confirm', $this->formatRecap($session->fresh()));
            }
        }

        return $this->reply('umkm_promo_confirm_help', "Mohon balas *YA* untuk lanjut ke AI, atau *UBAH <bagian> <isi baru>*.\n\n".$this->formatRecap($session->fresh()));
    }

    protected function runAiAndBuildPreview(AiTrustedNumber $trusted, WaUmkmPromoSession $session, ?string $revisionNote = null, ?string $copyStyleOverride = null): array
    {
        $data = is_array($session->extracted_data) ? $session->extracted_data : [];
        $combinedNotes = implode("\n\n", is_array($session->raw_inputs) ? $session->raw_inputs : []);
        $counts = $this->countMedia(is_array($session->media_paths) ? $session->media_paths : []);
        $styleSvc = app(AttractiveCopyStyleService::class);
        $mediaType = $styleSvc->detectMediaType($counts['videos'] > 0, $counts['photos']);
        $copyStyle = $styleSvc->normalizeStyle($copyStyleOverride ?? ($data['_copy_style'] ?? null), $mediaType);

        $input = [
            'raw_notes' => $combinedNotes,
            'nama_usaha' => (string) ($data['nama_usaha'] ?? ''),
            'nama_pemilik' => (string) ($data['nama_pemilik'] ?? ''),
            'desa' => (string) ($data['desa'] ?? ''),
            'jenis_usaha' => (string) ($data['jenis_usaha'] ?? ''),
            'nama_produk' => (string) ($data['nama_produk'] ?? ''),
            'harga' => $data['harga'] ?? null,
            'no_wa_penjual' => (string) ($data['no_wa_penjual'] ?? ''),
            'keunggulan' => (string) ($data['keunggulan'] ?? ''),
            'revision_note' => $revisionNote,
            'copy_style' => $copyStyle,
            'media_type' => $mediaType,
        ];

        $result = $this->aiService->composeFromAdminInput($input, $session->mode ?: 'guided_promo');
        $extracted = is_array($result['extracted'] ?? null) ? $result['extracted'] : $data;
        $extracted['_copy_style'] = $copyStyle;
        $extracted['_target_platforms'] = is_array($data['_target_platforms'] ?? null) && ! empty($data['_target_platforms'])
            ? array_values($data['_target_platforms'])
            : WaTargetSelectorService::ALL_SOCIAL_PLATFORMS;

        $session->update([
            'state' => WaUmkmPromoSession::STATE_PREVIEW,
            'extracted_data' => $extracted,
            'ai_draft' => [
                'facebook' => $result['facebook'] ?? '',
                'instagram' => $result['instagram'] ?? '',
                'tiktok' => $result['tiktok'] ?? '',
                'whatsapp' => $result['whatsapp'] ?? '',
                'tiktok_video_script' => $result['tiktok_video_script'] ?? '',
                'video_cover_hook' => $result['video_cover_hook'] ?? '',
                'copy_style' => $result['copy_style'] ?? $copyStyle,
                'media_type' => $result['media_type'] ?? $mediaType,
                'ai_source' => $result['ai_source'] ?? 'template_fallback',
            ],
        ]);

        return $this->reply('umkm_promo_preview', $this->formatPreview($trusted, $session->fresh()));
    }

    protected function formatPreview(AiTrustedNumber $trusted, WaUmkmPromoSession $session): string
    {
        $ext = is_array($session->extracted_data) ? $session->extracted_data : [];
        $draft = is_array($session->ai_draft) ? $session->ai_draft : [];
        $counts = $this->countMedia(is_array($session->media_paths) ? $session->media_paths : []);
        $styleSvc = app(AttractiveCopyStyleService::class);
        $mediaType = $styleSvc->detectMediaType($counts['videos'] > 0, $counts['photos']);
        $copyStyle = $styleSvc->normalizeStyle((string) ($ext['_copy_style'] ?? ($draft['copy_style'] ?? '')), $mediaType);
        $targetPlatforms = is_array($ext['_target_platforms'] ?? null) && ! empty($ext['_target_platforms'])
            ? array_values($ext['_target_platforms'])
            : WaTargetSelectorService::ALL_SOCIAL_PLATFORMS;
        $targetLabel = implode(', ', array_map('strtoupper', $targetPlatforms)).(count($targetPlatforms) === 1 ? ' saja' : '');

        $namaUsaha = $ext['nama_usaha'] ?: 'UMKM Warga';
        $namaProduk = $ext['nama_produk'] ?: $namaUsaha;
        $desa = $ext['desa'] ?: (appProfile()?->region_name ?: 'Kecamatan');
        $harga = ! empty($ext['harga']) ? 'Rp '.number_format((float) $ext['harga'], 0, ',', '.') : 'Tanya WA';
        $wa = ! empty($ext['no_wa_penjual']) ? $ext['no_wa_penjual'] : '⚠️ Belum diisi';
        $mediaLine = $counts['videos'] > 0
            ? "📷 {$counts['photos']} foto, 🎬 {$counts['videos']} video MP4"
            : "📷 {$counts['photos']} gambar";
        $coverHook = trim((string) ($draft['video_cover_hook'] ?? ''));
        $coverHookLine = ($counts['videos'] > 0 && $coverHook !== '') ? "\n🎯 *Teks Sampul 3 Detik:* {$coverHook}" : '';

        $igPreview = mb_substr((string) ($draft['instagram'] ?? $draft['facebook'] ?? ''), 0, 380);
        $ttPreview = mb_substr((string) ($draft['tiktok'] ?? ''), 0, 180);

        $waWarning = empty($ext['no_wa_penjual'])
            ? "\n⚠️ _No. WA penjual belum terdeteksi — balas *UBAH WA 08xxxx* agar tombol Order WA aktif._\n"
            : '';

        $pinHint = $trusted->hasPin() ? ' <PIN>' : '';
        $publishLabel = $trusted->canAutoPublishUmkmPromo()
            ? "Kirim Paket WA / Publikasikan ke {$targetLabel}"
            : 'Ajukan ke Editor Kecamatan untuk persetujuan tayang';

        $tagBlock = app(WaSocialCaptionHelper::class)->formatHashtagSummaryBlock($draft);
        $tagSection = $tagBlock !== '' ? "\n\n{$tagBlock}" : '';

        return "✨ *PREVIEW PROMOSI UMKM*\n\n"
            ."🏪 *Usaha:* {$namaUsaha} (Desa {$desa})\n"
            ."📦 *Produk:* {$namaProduk}\n"
            ."💰 *Harga:* {$harga}\n"
            ."📞 *WA Penjual:* {$wa}\n"
            ."{$mediaLine}{$coverHookLine}\n"
            ."🎯 *Target Medsos:* {$targetLabel}\n"
            ."✍️ *Gaya Caption:* {$styleSvc->styleLabel($copyStyle)}{$waWarning}\n\n"
            ."━━━ *CUPLIKAN CAPTION IG/FB* ━━━\n{$igPreview}\n\n"
            ."━━━ *CAPTION TIKTOK* ━━━\n{$ttPreview}{$tagSection}\n\n"
            ."*Aksi Selanjutnya:*\n"
            ."• Balas *YA{$pinHint}* / *TERBIT{$pinHint}* — {$publishLabel}\n"
            ."• Balas *TERBIT TIKTOK SAJA{$pinHint}* / *TERBIT IG SAJA{$pinHint}* / *TERBIT FB SAJA{$pinHint}*\n"
            ."• Balas *PAKET WA* — Kirim paket siap posting manual saja\n"
            ."• Balas *TARGET TIKTOK* / *TARGET IG FB* / *TARGET SEMUA*\n"
            ."• Balas *GAYA ATRAKTIF* / *VIDEO* / *CERITA* / *RESMI*\n"
            ."• Balas *LIHAT CAPTION* — Lihat teks lengkap FB, IG & TikTok\n"
            ."• Balas *TAGAR #kata1 #kata2* — Ubah/tambah tagar medsos\n"
            ."• Balas *REVISI <catatan>* — Minta AI perbaiki copywriting\n"
            ."• Balas *UBAH HARGA <nominal>* atau *UBAH WA <nomor>*\n"
            ."• Kirim foto/video untuk menambah media produk\n"
            .'• Balas *BATAL* untuk membatalkan';
    }

    protected function handlePreviewAction(AiTrustedNumber $trusted, WaUmkmPromoSession $session, string $text, ?string $mediaInput): array
    {
        if ($mediaInput) {
            $mediaPaths = is_array($session->media_paths) ? $session->media_paths : [];
            $updatedPaths = $this->appendIncomingMedia($mediaPaths, $mediaInput);
            if ($updatedPaths !== $mediaPaths) {
                $mediaPaths = $updatedPaths;
                $session->update(['media_paths' => $mediaPaths]);
            }
            if ($text === '') {
                return $this->reply('umkm_promo_media', $this->formatMediaNote($mediaPaths)."\nKetik *YA* / *TERBIT TIKTOK SAJA* untuk menerbitkan atau *REVISI <catatan>*.");
            }
        }

        // Ubah target platform: TARGET TIKTOK | TARGET IG FB | TARGET SEMUA
        $targetSelector = app(WaTargetSelectorService::class);
        if (($targetSpec = $targetSelector->parseTargetCommand($text)) !== null) {
            $resolved = $targetSelector->resolveUmkmPlatforms($targetSpec);
            if (empty($resolved['platforms'])) {
                $missing = ! empty($resolved['missing_platforms'])
                    ? ' (Akun '.implode(', ', $resolved['missing_platforms']).' belum aktif)'
                    : '';

                return $this->reply('umkm_promo_target_empty', "⚠️ Target medsos tidak tersedia{$missing}.\nContoh: *TARGET TIKTOK*, *TARGET IG FB*, atau *TARGET SEMUA*.");
            }

            $ext = is_array($session->extracted_data) ? $session->extracted_data : [];
            $ext['_target_platforms'] = $resolved['platforms'];
            $session->update(['extracted_data' => $ext]);

            $warnMissing = ! empty($resolved['missing_platforms'])
                ? "\n⚠️ Akun ".implode(', ', $resolved['missing_platforms']).' belum aktif sehingga dilewati.'
                : '';

            return $this->reply('umkm_promo_target_updated', "🎯 *Target diperbarui:* {$resolved['summary_label']}{$warnMissing}\n\n".$this->formatPreview($trusted, $session->fresh()));
        }

        // Ubah gaya penulisan: GAYA ATRAKTIF | VIDEO | CERITA | RESMI
        $styleSvc = app(AttractiveCopyStyleService::class);
        if (($newStyle = $styleSvc->parseStyleCommand($text)) !== null) {
            return $this->runAiAndBuildPreview($trusted, $session, null, $newStyle);
        }

        if (preg_match('/^LIHAT\s+CAPTION[\s.!]*$/i', $text)) {
            $draft = is_array($session->ai_draft) ? $session->ai_draft : [];

            return $this->reply('umkm_promo_captions_view', app(WaSocialCaptionHelper::class)->formatFullCaptionsView($draft));
        }

        if (preg_match('/^TAGAR\s+(.+)$/is', $text, $m)) {
            $ext = is_array($session->extracted_data) ? $session->extracted_data : [];
            $draft = is_array($session->ai_draft) ? $session->ai_draft : [];
            $sourceText = implode(' ', array_filter([
                (string) ($ext['nama_usaha'] ?? ''),
                (string) ($ext['nama_produk'] ?? ''),
                (string) ($ext['jenis_usaha'] ?? ''),
                (string) ($ext['desa'] ?? ''),
                (string) ($ext['keunggulan'] ?? ''),
            ]));

            $res = app(WaSocialCaptionHelper::class)->applyUserCustomTags(
                $draft,
                trim($m[1]),
                $sourceText,
                'umkm',
                ['desa' => (string) ($ext['desa'] ?? '')]
            );

            if (empty($res['applied_tags'])) {
                return $this->reply('umkm_promo_tags_invalid', 'Tagar tidak valid atau termasuk daftar terlarang/klaim tanpa bukti. Contoh: *TAGAR #KeripikSingkong #OlehOlehLokal*');
            }

            $session->update(['ai_draft' => $res['captions']]);
            $summary = app(WaSocialCaptionHelper::class)->formatHashtagSummaryBlock($res['captions']);
            $note = $res['rejected_count'] > 0 ? "\n({$res['rejected_count']} tagar disaring otomatis karena blacklist/klaim tanpa bukti.)" : '';

            return $this->reply('umkm_promo_preview', "Tagar promosi diperbarui.\n\n{$summary}{$note}\n\nBalas *YA* untuk menerbitkan atau *LIHAT CAPTION* untuk cek teks lengkap.");
        }

        if (preg_match('/^UBAH\s+HARGA\s+(.+)$/is', $text, $m)) {
            $ext = is_array($session->extracted_data) ? $session->extracted_data : [];
            $ext['harga'] = preg_replace('/[^0-9]/', '', $m[1]) ?: $ext['harga'] ?? null;
            $session->update(['extracted_data' => $ext]);

            return $this->runAiAndBuildPreview($trusted, $session->fresh(), 'Sesuaikan harga menjadi '.$m[1]);
        }

        if (preg_match('/^UBAH\s+WA\s+(.+)$/is', $text, $m)) {
            $ext = is_array($session->extracted_data) ? $session->extracted_data : [];
            $ext['no_wa_penjual'] = $this->normalizeWa($m[1]);
            $session->update(['extracted_data' => $ext]);

            return $this->reply('umkm_promo_preview', "✅ Nomor WA penjual diperbarui.\n\n".$this->formatPreview($trusted, $session->fresh()));
        }

        if (preg_match('/^REVISI\s+(.+)$/is', $text, $m)) {
            return $this->runAiAndBuildPreview($trusted, $session, trim($m[1]));
        }

        if (($shortcut = $targetSelector->parsePublishShortcut($text)) !== null) {
            $cmd = $shortcut['cmd'];
            $pin = $shortcut['pin'];

            if ($trusted->hasPin() && ! $trusted->verifyPin($pin)) {
                return $this->reply(
                    'umkm_promo_pin_required',
                    "🔐 Akun Anda dilindungi PIN.\nSilakan balas: *{$cmd} <PIN_ANDA>* untuk melanjutkan publikasi promo."
                );
            }

            $ext = is_array($session->extracted_data) ? $session->extracted_data : [];
            $platforms = is_array($ext['_target_platforms'] ?? null) && ! empty($ext['_target_platforms'])
                ? array_values($ext['_target_platforms'])
                : WaTargetSelectorService::ALL_SOCIAL_PLATFORMS;
            $directApiPublish = false;

            if ($shortcut['override'] && is_array($shortcut['spec'])) {
                $resolved = $targetSelector->resolveUmkmPlatforms($shortcut['spec']);
                if (empty($resolved['platforms'])) {
                    $missing = ! empty($resolved['missing_platforms'])
                        ? ' (Akun '.implode(', ', $resolved['missing_platforms']).' belum aktif)'
                        : '';

                    return $this->reply('umkm_promo_target_empty', "⚠️ Gagal menerbitkan: target medsos tidak tersedia{$missing}.");
                }
                $platforms = $resolved['platforms'];
                $directApiPublish = true;
            } elseif (! $shortcut['manual_pack'] && count($platforms) < count(WaTargetSelectorService::ALL_SOCIAL_PLATFORMS)) {
                // Jika admin sudah mempersempit target dengan TARGET <platform>, YA langsung eksekusi API ke target itu
                $directApiPublish = true;
            }

            return $this->finalizeAndPublish($trusted, $session, $platforms, $directApiPublish, (bool) $shortcut['manual_pack']);
        }

        return $this->reply(
            'umkm_promo_preview_help',
            "Pilihan konfirmasi promosi UMKM:\n"
            ."• *YA* / *TERBIT* — Terbitkan ke Katalog & Buat Kampanye Medsos\n"
            ."• *TERBIT TIKTOK SAJA* / *TERBIT IG SAJA* / *TERBIT FB SAJA*\n"
            ."• *PAKET WA* — Kirim paket siap posting manual\n"
            ."• *TARGET TIKTOK* / *TARGET IG FB* / *TARGET SEMUA*\n"
            ."• *GAYA ATRAKTIF* / *VIDEO* / *CERITA* / *RESMI*\n"
            ."• *LIHAT CAPTION* — Lihat teks lengkap FB, IG & TikTok\n"
            ."• *TAGAR #kata1 #kata2* — Ubah/tambah tagar medsos\n"
            ."• *REVISI <catatan>* — Minta AI perbaiki teks promosi\n"
            ."• *UBAH HARGA <nominal>* / *UBAH WA <nomor>*\n"
            ."• Kirim foto/video untuk menambah media\n"
            .'• *BATAL* — Batalkan'
        );
    }

    /**
     * @param  array<int, string>|null  $selectedPlatforms
     */
    protected function finalizeAndPublish(
        AiTrustedNumber $trusted,
        WaUmkmPromoSession $session,
        ?array $selectedPlatforms = null,
        bool $directApiPublish = false,
        bool $forceManualPack = false
    ): array {
        $ext = is_array($session->extracted_data) ? $session->extracted_data : [];
        $draft = is_array($session->ai_draft) ? $session->ai_draft : [];
        $allMedia = is_array($session->media_paths) ? $session->media_paths : [];
        $photoPaths = array_values(array_filter($allMedia, fn ($p) => is_string($p) && ! $this->isVideoPath($p)));
        $videoPaths = array_values(array_filter($allMedia, fn ($p) => is_string($p) && $this->isVideoPath($p)));
        $primaryPhoto = $photoPaths[0] ?? null;
        $socialVideoPath = $videoPaths[0] ?? null;

        $platforms = ! empty($selectedPlatforms)
            ? array_values(array_unique(array_intersect($selectedPlatforms, WaTargetSelectorService::ALL_SOCIAL_PLATFORMS)))
            : (is_array($ext['_target_platforms'] ?? null) && ! empty($ext['_target_platforms'])
                ? array_values(array_unique($ext['_target_platforms']))
                : WaTargetSelectorService::ALL_SOCIAL_PLATFORMS);

        $styleSvc = app(AttractiveCopyStyleService::class);
        $mediaType = $styleSvc->detectMediaType($socialVideoPath !== null, count($photoPaths));
        $copyStyle = $styleSvc->normalizeStyle((string) ($ext['_copy_style'] ?? ($draft['copy_style'] ?? '')), $mediaType);

        $regionLabel = trim((string) (appProfile()?->region_name ?: 'Kecamatan')) ?: 'Kecamatan';
        $namaUsaha = trim((string) ($ext['nama_usaha'] ?? '')) ?: 'UMKM Warga '.$regionLabel;
        $namaProduk = trim((string) ($ext['nama_produk'] ?? '')) ?: $namaUsaha;
        $desa = trim((string) ($ext['desa'] ?? '')) ?: $regionLabel;
        $keunggulan = trim((string) ($ext['keunggulan'] ?? ''));
        $jenisUsaha = trim((string) ($ext['jenis_usaha'] ?? '')) ?: Umkm::inferJenisUsaha($namaUsaha, $namaProduk, $keunggulan);
        $noWa = trim((string) ($ext['no_wa_penjual'] ?? '')) ?: $session->phone;
        $harga = ! empty($ext['harga']) && is_numeric($ext['harga']) ? (int) $ext['harga'] : 0;

        $canAutoPublish = $trusted->canAutoPublishUmkmPromo();

        // 1. Cari atau buat record UMKM
        $umkm = $session->umkm_id ? Umkm::find($session->umkm_id) : null;
        if (! $umkm && $noWa !== '') {
            $umkm = Umkm::where('no_wa', $noWa)->first();
        }
        if (! $umkm) {
            $umkm = Umkm::whereRaw('LOWER(nama_usaha) = ?', [strtolower($namaUsaha)])->first();
        }

        if (! $umkm) {
            $umkm = Umkm::create([
                'nama_usaha' => $namaUsaha,
                'nama_pemilik' => trim((string) ($ext['nama_pemilik'] ?? '')) ?: $namaUsaha,
                'no_wa' => $noWa,
                'desa' => $desa,
                'jenis_usaha' => $jenisUsaha,
                'deskripsi' => $keunggulan ?: "{$namaProduk} asli warga Desa {$desa}.",
                'foto_usaha' => $primaryPhoto,
                'status' => $canAutoPublish ? Umkm::STATUS_AKTIF : Umkm::STATUS_PENDING,
                'source' => Umkm::SOURCE_WHATSAPP,
                'is_verified' => $canAutoPublish,
                'allow_social_promo' => true,
            ]);
        } else {
            $update = ['allow_social_promo' => true];
            if ($canAutoPublish && $umkm->status !== Umkm::STATUS_AKTIF) {
                $update['status'] = Umkm::STATUS_AKTIF;
                $update['is_verified'] = true;
            }
            if ($primaryPhoto && empty($umkm->foto_usaha)) {
                $update['foto_usaha'] = $primaryPhoto;
            }
            $umkm->update($update);
        }

        // 2. Buat / update produk UMKM
        $product = $umkm->products()->create([
            'nama_produk' => $namaProduk,
            'harga' => $harga,
            'deskripsi' => $keunggulan ?: "{$namaProduk} dari {$namaUsaha} (Desa {$desa}).",
            'foto_produk' => $primaryPhoto,
            'is_available' => true,
        ]);

        // 3. Buat kampanye blasting + poster sesuai target platform, lalu simpan copywriting & video bila ada
        $campaign = $this->blastingService->createDraftCampaign(
            $umkm,
            $product,
            $platforms,
            UmkmPhotoStudioService::PRESET_ORIGINAL_RAW,
            null,
            [],
            null,
            $copyStyle,
            $mediaType
        );
        $captions = is_array($campaign->captions) ? $campaign->captions : [];
        if (! empty($draft['facebook'])) {
            $captions['facebook'] = $draft['facebook'];
        }
        if (! empty($draft['instagram'])) {
            $captions['instagram'] = $draft['instagram'];
        }
        if (! empty($draft['tiktok'])) {
            $captions['tiktok'] = $draft['tiktok'];
        }
        if (! empty($draft['whatsapp'])) {
            $captions['whatsapp'] = $draft['whatsapp'];
        }
        if (! empty($draft['video_cover_hook'])) {
            $captions['_video_cover_hook'] = $draft['video_cover_hook'];
        }
        $captions['_copy_style'] = $copyStyle;
        $captions['_media_type'] = $mediaType;

        $campaignUpdate = [
            'captions' => $captions,
            'tiktok_video_script' => $draft['tiktok_video_script'] ?: $campaign->tiktok_video_script,
            'ai_source' => $draft['ai_source'] ?? $campaign->ai_source,
        ];
        if ($socialVideoPath !== null) {
            $captions['_video_studio'] = array_merge(is_array($captions['_video_studio'] ?? null) ? $captions['_video_studio'] : [], [
                'raw_video_path' => $socialVideoPath,
                'render_status' => 'idle',
            ]);
            $campaignUpdate['captions'] = $captions;
            $campaignUpdate['social_video_path'] = $socialVideoPath;
        }
        $campaign->update($campaignUpdate);

        UmkmAdminLog::create([
            'umkm_id' => $umkm->id,
            'action' => 'promo_wa_admin',
            'actor' => $trusted->name,
            'notes' => "Promosi UMKM dibuat via WA Admin ({$session->mode}), Campaign #{$campaign->id}, target: ".implode(',', $platforms).'.',
        ]);

        $session->update([
            'umkm_id' => $umkm->id,
            'campaign_id' => $campaign->id,
            'state' => WaUmkmPromoSession::STATE_COMPLETED,
        ]);

        $this->logCommand($trusted, $session->phone, $canAutoPublish ? 'umkm_promo_publish' : 'umkm_promo_submit', "#{$campaign->id} {$namaUsaha} - {$namaProduk}");

        $smartUrl = $this->blastingService->buildSmartUrl($umkm, $campaign->id, $platforms[0] ?? 'whatsapp');
        $targetLabel = implode(', ', array_map('strtoupper', $platforms));

        if ($canAutoPublish) {
            if ($directApiPublish && ! $forceManualPack) {
                $pubRes = $this->blastingService->publishCampaignNow($campaign->fresh(['umkm', 'product', 'targets']), null, $platforms);
                $tiktokHintSection = '';
                $followUps = [];
                if (in_array('tiktok', $platforms, true)) {
                    $captionHelper = app(WaSocialCaptionHelper::class);
                    $pureTikTokCaption = $captionHelper->extractCopyableTikTokCaption($captions);
                    $hint = $captionHelper->formatTikTokCopyHint(
                        (string) ($captions['_video_cover_hook'] ?? ''),
                        $pureTikTokCaption !== ''
                    );
                    if ($hint !== '') {
                        $tiktokHintSection = "\n\n{$hint}";
                    }
                    if ($pureTikTokCaption !== '') {
                        $followUps[] = $pureTikTokCaption;
                    }
                }

                if ($pubRes['success']) {
                    return $this->reply(
                        'umkm_promo_published',
                        "🎉 *PROMOSI UMKM DIPUBLIKASIKAN (#{$campaign->id})*\n\n"
                        ."🏪 *Usaha:* {$umkm->nama_usaha} (Desa {$umkm->desa})\n"
                        ."📦 *Produk:* {$product->nama_produk}\n"
                        ."🎯 *Target:* {$targetLabel}\n"
                        ."ℹ️ {$pubRes['message']}\n"
                        ."🔗 *Smart Link Order:* {$smartUrl}{$tiktokHintSection}",
                        $followUps
                    );
                }

                $packRes = $this->blastingService->sendManualPackToAdminWa($campaign->fresh(), $session->phone);

                return $this->reply(
                    'umkm_promo_published_fallback',
                    "⚠️ Publikasi API ke *{$targetLabel}* belum berhasil: {$pubRes['message']}\n\n"
                    .(($packRes['success'] ?? false)
                        ? 'Paket siap posting manual sudah dikirim ke chat ini sebagai cadangan.'
                        : 'Silakan tinjau kampanye di /kecamatan/umkm/blasting.')
                    .$tiktokHintSection,
                    $followUps
                );
            }

            $packRes = $this->blastingService->sendManualPackToAdminWa($campaign->fresh(), $session->phone);
            $packNote = ($packRes['success'] ?? false)
                ? '✅ Paket siap posting (poster + caption FB/IG/TikTok + skrip video) sudah dikirim ke chat ini.'
                : 'ℹ️ Kampanye tersimpan di dashboard /kecamatan/umkm/blasting.';

            return $this->reply(
                'umkm_promo_published',
                "🎉 *PROMOSI UMKM AKTIF (#{$campaign->id})*\n\n"
                ."🏪 *Usaha:* {$umkm->nama_usaha} (Desa {$umkm->desa})\n"
                ."📦 *Produk:* {$product->nama_produk}\n"
                ."🎯 *Target:* {$targetLabel}\n"
                ."🔗 *Smart Link Order:* {$smartUrl}\n\n"
                ."{$packNote}"
            );
        }

        $this->notifyEditorsForApproval($campaign, $umkm, $trusted);

        return $this->reply(
            'umkm_promo_pending_approval',
            "📨 *DRAF PROMOSI UMKM TERKIRIM KE EDITOR (#{$campaign->id})*\n\n"
            ."Usaha: *{$umkm->nama_usaha}* — {$product->nama_produk}\n"
            ."Target: {$targetLabel}\n"
            .'Menunggu persetujuan Editor Kecamatan. Anda akan dikabari otomatis setelah disetujui.'
        );
    }

    protected function handleApprovePromo(AiTrustedNumber $approver, int $campaignId): array
    {
        $campaign = UmkmBlastCampaign::with(['umkm', 'product'])->find($campaignId);
        if (! $campaign) {
            return $this->reply('umkm_promo_approve_not_found', "⚠️ Kampanye promo #{$campaignId} tidak ditemukan.");
        }

        if ($campaign->umkm) {
            $campaign->umkm->update([
                'status' => Umkm::STATUS_AKTIF,
                'is_verified' => true,
                'allow_social_promo' => true,
            ]);
        }

        $wasDraftOrManual = in_array($campaign->status, ['draft', 'ready_manual'], true);

        $this->blastingService->sendManualPackToAdminWa($campaign, $approver->phone_number);

        $scheduledNote = '';
        if ($wasDraftOrManual) {
            $scheduledAt = now()->addMinutes(5);
            $campaign->update([
                'status' => 'scheduled',
                'scheduled_at' => $scheduledAt,
                'approved_at' => $campaign->approved_at ?: now(),
            ]);
            $campaign->targets()->where('status', 'ready_manual')->update(['status' => 'pending']);
            $scheduledNote = "\n⏰ Otomatis dijadwalkan tayang ke FB/IG/TikTok sekitar *{$scheduledAt->format('H:i')} WIB* (bisa diedit di /kecamatan/umkm/blasting).";
        }

        $session = WaUmkmPromoSession::where('campaign_id', $campaign->id)->latest()->first();
        if ($session && $session->phone && $session->phone !== $approver->phone_number) {
            $smartUrl = $campaign->umkm ? $this->blastingService->buildSmartUrl($campaign->umkm, $campaign->id, 'whatsapp') : '';
            WhatsAppManager::send(
                $session->phone,
                "✅ Promosi UMKM *#{$campaign->id} ({$campaign->title})* telah *DISETUJUI* oleh {$approver->name} dan dijadwalkan tayang otomatis!{$scheduledNote}\nLink: {$smartUrl}"
            );
        }

        $this->logCommand($approver, $approver->phone_number, 'umkm_promo_approve', "#{$campaign->id} {$campaign->title}");

        return $this->reply(
            'umkm_promo_approved',
            "✅ *Promosi UMKM #{$campaign->id} Disetujui*\nKampanye: {$campaign->title}{$scheduledNote}\nPaket cadangan siap posting juga telah dikirim ke WhatsApp Anda."
        );
    }

    protected function handleRejectPromo(AiTrustedNumber $approver, int $campaignId, string $reason): array
    {
        $campaign = UmkmBlastCampaign::find($campaignId);
        if (! $campaign) {
            return $this->reply('umkm_promo_reject_not_found', "⚠️ Kampanye promo #{$campaignId} tidak ditemukan.");
        }

        $campaign->update(['status' => 'cancelled']);

        $session = WaUmkmPromoSession::where('campaign_id', $campaign->id)->latest()->first();
        if ($session && $session->phone) {
            WhatsAppManager::send(
                $session->phone,
                "❌ Draf Promosi UMKM *#{$campaign->id} ({$campaign->title})* belum dapat ditayangkan oleh {$approver->name}.\nAlasan: {$reason}"
            );
        }

        $this->logCommand($approver, $approver->phone_number, 'umkm_promo_reject', "#{$campaign->id}: {$reason}");

        return $this->reply('umkm_promo_rejected', "❌ Promosi UMKM #{$campaign->id} ditolak dan alasan telah dikirim ke pelapor.");
    }

    protected function notifyEditorsForApproval(UmkmBlastCampaign $campaign, Umkm $umkm, AiTrustedNumber $contributor): void
    {
        $editors = AiTrustedNumber::where('is_active', true)
            ->where(function ($q) {
                $q->where('role', AiTrustedNumber::ROLE_SUPER_ADMIN)
                    ->orWhere('role', AiTrustedNumber::ROLE_EDITOR)
                    ->orWhere('can_auto_publish_umkm_promo', true);
            })
            ->where('id', '!=', $contributor->id)
            ->get();

        $msg = "📣 *PERMINTAAN PERSETUJUAN PROMOSI UMKM #{$campaign->id}*\n"
            ."Pengirim: {$contributor->name}\n"
            ."Usaha: *{$umkm->nama_usaha}* (Desa {$umkm->desa})\n"
            ."Kampanye: {$campaign->title}\n\n"
            ."Balas cepat:\n"
            ."• *SETUJU PROMO #{$campaign->id}*\n"
            ."• *TOLAK PROMO #{$campaign->id} <alasan>*";

        foreach ($editors as $editor) {
            WhatsAppManager::send($editor->phone_number, $msg);
        }
    }

    protected function handleWithdrawPromo(AiTrustedNumber $trusted, int $campaignId, string $reason): array
    {
        $campaign = UmkmBlastCampaign::with(['umkm', 'targets'])->find($campaignId);
        if (! $campaign) {
            return $this->reply('umkm_promo_not_found', "Kampanye promosi #{$campaignId} tidak ditemukan.");
        }

        $finalReason = $reason !== '' ? $reason : 'Penarikan promosi via WA Admin ('.$trusted->name.')';
        $res = app(UmkmTakedownService::class)->withdrawCampaign(
            $campaign,
            'wa_admin:'.$trusted->name,
            $finalReason,
            [
                'attempt_api_delete' => true,
                'notify_admin' => false,
            ]
        );

        $this->logCommand($trusted, $trusted->phone_number, 'umkm_promo_withdraw', "Tarik promo #{$campaignId}: {$finalReason}");

        $lines = [
            "🛑 *PENARIKAN PROMOSI DIPROSES (#{$campaign->id})*",
            "• Kampanye: *{$campaign->title}*",
            "• Alasan: {$res['reason']}",
            '• Smart Link & Tombol WA: *Dimatikan otomatis ✓*',
        ];
        if (! empty($res['auto_deleted'])) {
            $lines[] = '• Dihapus otomatis via API: *'.implode(', ', $res['auto_deleted']).' ✓*';
        }
        if (! empty($res['manual_required'])) {
            $lines[] = '';
            $lines[] = '*Masih Perlu Hapus Manual di Aplikasi:*';
            foreach ($res['manual_required'] as $m) {
                $url = $m['url'] ? " ({$m['url']})" : '';
                $lines[] = "• {$m['platform']}{$url}";
            }
            $lines[] = '';
            $lines[] = "Setelah dihapus manual, balas:\n`SELESAI TARIK #{$campaign->id}`";
        } else {
            $lines[] = '• Status: *Tuntas 100% ✓* (pemilik UMKM sudah dikabari via WA).';
        }

        return $this->reply('umkm_promo_withdrawn', implode("\n", $lines));
    }

    protected function handleCompleteManualTakedown(AiTrustedNumber $trusted, int $campaignId): array
    {
        $campaign = UmkmBlastCampaign::with(['umkm', 'targets'])->find($campaignId);
        if (! $campaign) {
            return $this->reply('umkm_promo_not_found', "Kampanye promosi #{$campaignId} tidak ditemukan.");
        }

        $res = app(UmkmTakedownService::class)->completeAllManualTakedown(
            $campaign,
            'wa_admin:'.$trusted->name
        );

        $this->logCommand($trusted, $trusted->phone_number, 'umkm_promo_takedown_complete', "Selesai tarik manual #{$campaignId} ({$res['updated_targets']} kanal)");

        return $this->reply(
            'umkm_promo_takedown_completed',
            "✅ *PENARIKAN MANUAL SELESAI (#{$campaign->id})*\n\n"
            ."Kampanye *{$campaign->title}* telah ditandai tuntas 100% ({$res['updated_targets']} kanal manual dikonfirmasi).\n"
            .'Notifikasi penyelesaian otomatis telah dikirim ke pemilik UMKM via WhatsApp.'
        );
    }

    protected function storeIncomingImage(string $mediaInput): ?string
    {
        return app(WaMediaDownloader::class)->storeImage($mediaInput, 'umkm/products', 'wa_');
    }

    /**
     * Unduh foto atau video pendek MP4/MOV (<= 20 MB + ekstrak thumbnail otomatis) lalu tambahkan ke daftar media sesi.
     *
     * @param  array<int, mixed>  $mediaPaths
     * @return array<int, mixed>
     */
    protected function appendIncomingMedia(array $mediaPaths, string $mediaInput): array
    {
        $saved = app(WaMediaDownloader::class)->storeImageOrVideo(
            $mediaInput,
            'umkm/products',
            'social_videos/umkm',
            'wa_',
            true,
            'umkm/products'
        );

        if ($saved === null) {
            return $mediaPaths;
        }

        if ($saved['type'] === 'video') {
            $mediaPaths[] = $saved['path'];
            if (! empty($saved['thumb_path'])) {
                array_unshift($mediaPaths, $saved['thumb_path']);
            }
        } else {
            $mediaPaths[] = $saved['path'];
        }

        return array_values(array_unique($mediaPaths));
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
     * @param  array<int, mixed>  $mediaPaths
     */
    protected function formatMediaNote(array $mediaPaths): string
    {
        $counts = $this->countMedia($mediaPaths);
        if ($counts['videos'] > 0) {
            return "🎬 Media produk tersimpan ({$counts['videos']} video MP4, {$counts['photos']} foto).";
        }

        return "📷 Foto produk tersimpan (total {$counts['photos']} foto).";
    }

    protected function normalizeWa(string $raw): string
    {
        return PhoneNormalizer::toIndonesian($raw);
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
            Log::warning('[UmkmPromoBot] Gagal menulis AiCommandLog', ['error' => $e->getMessage()]);
        }
    }

    /**
     * @param  array<int, string>  $followUpMessages
     */
    protected function reply(string $intent, string $message, array $followUpMessages = []): array
    {
        $payload = [
            'success' => true,
            'intent' => $intent,
            'reply' => $message,
            'state_update' => null,
        ];

        if ($followUpMessages !== []) {
            $payload['follow_up_messages'] = array_values($followUpMessages);
        }

        return $payload;
    }
}

<?php

namespace App\Services\WhatsApp;

use App\Models\AiMemory;
use App\Models\AppProfile;
use App\Models\PublicService;
use App\Models\Umkm;
use App\Models\UmkmAdminLog;
use App\Models\UmkmProduct;
use App\Models\WahaN8nSetting;
use App\Models\WhatsappSession;
use App\Services\UmkmBlastingService;
use App\Services\UmkmPhotoStudioService;
use App\Services\UmkmTakedownService;
use App\Services\UmkmVideoRenderService;
use App\Services\Wilayah\DesaMatcherService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class UmkmPromoRegistrationHandler
{
    public const STATE_NAMA_DESA = 'UMKM_PROMO_NAMA_DESA';

    public const STATE_PRODUK_HARGA = 'UMKM_PROMO_PRODUK_HARGA';

    public const STATE_FOTO = 'UMKM_PROMO_FOTO';

    public const STATE_CONFIRM = 'UMKM_PROMO_CONFIRM';

    public const STATE_EXISTING_CHOICE = 'UMKM_PROMO_EXISTING_CHOICE';

    public const STATE_WITHDRAW_CHOICE = 'UMKM_PROMO_WITHDRAW_CHOICE';

    public const STATE_WITHDRAW_PRODUCT = 'UMKM_PROMO_WITHDRAW_PRODUCT';

    public const STATE_WITHDRAW_REASON = 'UMKM_PROMO_WITHDRAW_REASON';

    public const STATE_WITHDRAW_CONFIRM = 'UMKM_PROMO_WITHDRAW_CONFIRM';

    private const MAX_IMAGE_BYTES = 5242880; // 5 MB

    private const MAX_VIDEO_BYTES = 15728640; // 15 MB

    private const MAX_PHOTOS = 5;

    public static function isPromoState(?string $state): bool
    {
        return is_string($state) && str_starts_with($state, 'UMKM_PROMO_');
    }

    /**
     * Start the guided WhatsApp UMKM promotion registration flow.
     */
    public function initiate(string $phone, WhatsappSession $session): array
    {
        $existing = $this->findUmkmByPhone($phone);

        if ($existing) {
            $session->updateState(self::STATE_EXISTING_CHOICE, [
                'existing_umkm_id' => $existing->id,
                'nama_usaha' => $existing->nama_usaha,
                'desa' => $existing->desa,
                'jenis_usaha' => $existing->jenis_usaha,
            ]);

            $statusPromo = $existing->allow_social_promo ? 'Aktif' : 'Belum diaktifkan';

            return [
                'success' => true,
                'intent' => 'umkm_promo_existing',
                'reply' => "📣 *PROMOSI UMKM — USAHA TERDAFTAR*\n\n".
                    "Nomor Anda sudah terdaftar untuk usaha:\n".
                    "• *{$existing->nama_usaha}* (Desa {$existing->desa})\n".
                    "• Status Promosi Medsos: *{$statusPromo}*\n\n".
                    "Silakan pilih langkah:\n".
                    "1️⃣ Ketik *1* atau *TAMBAH PRODUK* untuk menambah produk baru + foto\n".
                    '2️⃣ Ketik *2* atau *AJUKAN PROMOSI* untuk mengaktifkan promosi di FB, IG & TikTok resmi '.(appProfile()->full_region_name ?: 'Kecamatan')."\n".
                    "3️⃣ Ketik *3* atau *TARIK PROMOSI* untuk menghentikan / menarik produk dari promosi medsos\n\n".
                    '_Ketik MENU atau BATAL untuk keluar._',
                'state_update' => self::STATE_EXISTING_CHOICE,
            ];
        }

        $ownerName = $this->resolveOwnerName($phone);

        $session->updateState(self::STATE_NAMA_DESA, [
            'nama_pemilik' => $ownerName,
        ]);

        return [
            'success' => true,
            'intent' => 'umkm_promo_start',
            'reply' => "📣 *DAFTAR PROMOSI UMKM VIA WHATSAPP*\n".
                "Tidak perlu buka website — cukup ikuti 4 langkah singkat di chat ini.\n\n".
                "*Langkah 1/4 — Nama Usaha & Desa*\n".
                "Kirim dengan format:\n".
                "`Nama Usaha - Nama Desa`\n\n".
                "Contoh:\n".
                "_Kerupuk Bu Siti - Desa Bago_\n\n".
                '_Ketik BATAL kapan saja untuk membatalkan._',
            'state_update' => self::STATE_NAMA_DESA,
        ];
    }

    /**
     * Route active UMKM_PROMO_* conversation states.
     */
    public function handleState(
        WhatsappSession $session,
        string $message,
        ?string $mediaPath = null,
        bool $hasMedia = false
    ): array {
        $trimmed = trim($message);
        $lower = strtolower($trimmed);

        $isFotoStep = $session->state === self::STATE_FOTO;
        $isConfirmStep = in_array($session->state, [self::STATE_CONFIRM, self::STATE_WITHDRAW_CONFIRM], true);
        if (app(CancelIntentDetector::class)->isCancel($trimmed, "Promosi UMKM ({$session->state})", [
            'has_media' => $hasMedia || ($mediaPath !== null && trim($mediaPath) !== ''),
            'allow_simple_no' => $isConfirmStep,
            'skip_words' => $isFotoStep ? ['lewati', 'skip', 'tidak', 'belum', 'nanti', 'tanpa foto', 'ga ada', 'gak ada'] : [],
        ])) {
            $session->clear();

            return [
                'success' => true,
                'intent' => 'umkm_promo_cancel',
                'reply' => "Baik, proses promosi UMKM dibatalkan.\n\nKetik *MENU* untuk layanan lainnya atau *PROMOSI* jika ingin mulai lagi.",
                'state_update' => null,
            ];
        }

        if (in_array($lower, ['menu', '0'], true)) {
            $session->clear();

            return app(IntentHandler::class)->handle($session->phone, 'menu');
        }

        // Layer-1 Anti-Echo Content Moderation (blocks profanity, slurs, leetspeak, gambling/adult/illegal content)
        $moderation = app(ContentModerationGuard::class);
        if ($trimmed !== '' && $trimmed !== '[PHOTO_UPLOAD]' && $moderation->isBlockedPublicListing($trimmed)) {
            return [
                'success' => true,
                'intent' => 'umkm_promo_moderated',
                'reply' => $moderation->politeWarning(),
                'state_update' => $session->state,
            ];
        }

        return match ($session->state) {
            self::STATE_EXISTING_CHOICE => $this->handleExistingChoice($session, $lower),
            self::STATE_WITHDRAW_CHOICE => $this->handleWithdrawChoice($session, $lower),
            self::STATE_WITHDRAW_PRODUCT => $this->handleWithdrawProduct($session, $trimmed, $lower),
            self::STATE_WITHDRAW_REASON => $this->handleWithdrawReason($session, $trimmed, $lower),
            self::STATE_WITHDRAW_CONFIRM => $this->handleWithdrawConfirm($session, $trimmed, $lower),
            self::STATE_NAMA_DESA => $this->handleNamaDesa($session, $trimmed),
            self::STATE_PRODUK_HARGA => $this->handleProdukHarga($session, $trimmed),
            self::STATE_FOTO => $this->handleFoto($session, $trimmed, $lower, $mediaPath, $hasMedia),
            self::STATE_CONFIRM => $this->handleConfirm($session, $trimmed, $lower, $mediaPath, $hasMedia),
            default => $this->initiate($session->phone, $session),
        };
    }

    protected function handleExistingChoice(WhatsappSession $session, string $lower): array
    {
        $temp = $session->temp_data ?? [];
        $umkm = ! empty($temp['existing_umkm_id']) ? Umkm::find($temp['existing_umkm_id']) : null;

        if (! $umkm) {
            $session->clear();

            return $this->initiate($session->phone, $session);
        }

        if (in_array($lower, ['1', 'tambah produk', 'tambah'], true) || str_contains($lower, 'tambah')) {
            $session->updateState(self::STATE_PRODUK_HARGA, $temp);

            return [
                'success' => true,
                'intent' => 'umkm_promo_add_product',
                'reply' => "*Tambah Produk — {$umkm->nama_usaha}*\n\n".
                    "Kirim detail produk dengan format:\n".
                    "`Nama Produk - Harga - Keunggulan singkat`\n\n".
                    "Contoh:\n".
                    "_Kerupuk Udang - 15000 - Renyah asli buatan rumahan_\n\n".
                    '_Ketik BATAL untuk keluar._',
                'state_update' => self::STATE_PRODUK_HARGA,
            ];
        }

        if (in_array($lower, ['2', 'ajukan promosi', 'promosi', 'promo'], true) || str_contains($lower, 'ajukan')) {
            $umkm->update(['allow_social_promo' => true]);

            UmkmAdminLog::create([
                'umkm_id' => $umkm->id,
                'action' => 'activate',
                'actor' => 'system',
                'notes' => 'Pemilik mengaktifkan izin promosi media sosial via Bot WhatsApp.',
            ]);

            $session->clear();

            return [
                'success' => true,
                'intent' => 'umkm_promo_activated',
                'reply' => "✅ *PROMOSI DIAKTIFKAN*\n\n".
                    "Usaha *{$umkm->nama_usaha}* (Desa {$umkm->desa}) sudah masuk daftar promosi bergiliran media sosial resmi ".(appProfile()->full_region_name ?: 'Kecamatan')." (Facebook, Instagram & TikTok).\n\n".
                    "Atur profil lengkap atau tambah foto lain di:\n".
                    $this->getPublicUrl()."/portal-warga/masuk\n\n".
                    'Ketik *MENU* untuk kembali.',
                'state_update' => null,
            ];
        }

        if (in_array($lower, ['3', 'tarik promosi', 'tarik', 'hapus promosi', 'hentikan promosi', 'hentikan'], true)
            || str_contains($lower, 'tarik')
            || str_contains($lower, 'henti')) {
            $session->updateState(self::STATE_WITHDRAW_CHOICE, $temp);

            return [
                'success' => true,
                'intent' => 'umkm_promo_withdraw_menu',
                'reply' => "🛑 *TARIK / HENTIKAN PROMOSI — {$umkm->nama_usaha}*\n\n".
                    "Pilih tindakan yang Anda inginkan:\n".
                    "1️⃣ *Produk Habis* — Nonaktifkan 1 produk + matikan link pesanannya\n".
                    "2️⃣ *Hentikan Promosi Medsos* — Usaha tidak dipromosikan lagi ke depan (tetap ada di web)\n".
                    "3️⃣ *Tarik Postingan Tayang* — Matikan link pesanan sekarang + hapus postingan FB/IG/TikTok yang sudah terlanjur tayang\n\n".
                    'Balas dengan angka *1*, *2*, atau *3*.'."\n".
                    '_Ketik BATAL untuk keluar._',
                'state_update' => self::STATE_WITHDRAW_CHOICE,
            ];
        }

        return [
            'success' => true,
            'intent' => 'umkm_promo_existing_retry',
            'reply' => "Balas dengan *1* (Tambah Produk), *2* (Aktifkan Promosi), atau *3* (Tarik / Hentikan Promosi).\n\n_Ketik BATAL untuk keluar._",
            'state_update' => self::STATE_EXISTING_CHOICE,
        ];
    }

    protected function handleWithdrawChoice(WhatsappSession $session, string $lower): array
    {
        $temp = $session->temp_data ?? [];
        $umkm = ! empty($temp['existing_umkm_id']) ? Umkm::find($temp['existing_umkm_id']) : null;
        if (! $umkm) {
            $session->clear();

            return $this->initiate($session->phone, $session);
        }

        if ($lower === '1' || str_contains($lower, 'habis') || str_contains($lower, 'produk')) {
            $products = UmkmProduct::where('umkm_id', $umkm->id)
                ->where('is_available', true)
                ->orderBy('id')
                ->get();

            if ($products->isEmpty()) {
                return [
                    'success' => true,
                    'intent' => 'umkm_promo_withdraw_no_product',
                    'reply' => "Saat ini tidak ada produk aktif pada *{$umkm->nama_usaha}*.\n\nKetik *2* untuk menghentikan promosi medsos atau *3* untuk menarik postingan tayang, atau *BATAL* untuk keluar.",
                    'state_update' => self::STATE_WITHDRAW_CHOICE,
                ];
            }

            $temp['withdraw_mode'] = 'product';
            if ($products->count() === 1) {
                $p = $products->first();
                $temp['withdraw_product_id'] = $p->id;
                $temp['withdraw_product_name'] = $p->nama_produk;
                $session->updateState(self::STATE_WITHDRAW_REASON, $temp);

                return $this->askWithdrawReason("Nonaktifkan produk *{$p->nama_produk}*");
            }

            $list = [];
            $map = [];
            foreach ($products->values() as $idx => $p) {
                $num = $idx + 1;
                $map[(string) $num] = ['id' => $p->id, 'name' => $p->nama_produk];
                $list[] = "{$num}. {$p->nama_produk}";
            }
            $temp['withdraw_product_map'] = $map;
            $session->updateState(self::STATE_WITHDRAW_PRODUCT, $temp);

            return [
                'success' => true,
                'intent' => 'umkm_promo_withdraw_pick_product',
                'reply' => "*Pilih Produk yang Ingin Dinonaktifkan:*\n\n"
                    .implode("\n", $list)
                    ."\n\nBalas dengan *nomor produk* di atas.\n_Ketik BATAL untuk keluar._",
                'state_update' => self::STATE_WITHDRAW_PRODUCT,
            ];
        }

        if ($lower === '2' || str_contains($lower, 'henti')) {
            $temp['withdraw_mode'] = 'opt_out';
            $session->updateState(self::STATE_WITHDRAW_REASON, $temp);

            return $this->askWithdrawReason("Hentikan promosi medsos untuk *{$umkm->nama_usaha}*");
        }

        if ($lower === '3' || str_contains($lower, 'tayang') || str_contains($lower, 'tarik')) {
            $temp['withdraw_mode'] = 'withdraw_published';
            $session->updateState(self::STATE_WITHDRAW_REASON, $temp);

            return $this->askWithdrawReason("Tarik seluruh postingan tayang *{$umkm->nama_usaha}*");
        }

        return [
            'success' => true,
            'intent' => 'umkm_promo_withdraw_retry',
            'reply' => "Balas dengan *1* (Produk Habis), *2* (Hentikan Promosi Medsos), atau *3* (Tarik Postingan Tayang).\n\n_Ketik BATAL untuk keluar._",
            'state_update' => self::STATE_WITHDRAW_CHOICE,
        ];
    }

    protected function handleWithdrawProduct(WhatsappSession $session, string $trimmed, string $lower): array
    {
        $temp = $session->temp_data ?? [];
        $map = is_array($temp['withdraw_product_map'] ?? null) ? $temp['withdraw_product_map'] : [];
        $picked = $map[$trimmed] ?? null;

        if (! $picked) {
            return [
                'success' => true,
                'intent' => 'umkm_promo_withdraw_pick_retry',
                'reply' => 'Nomor produk tidak valid. Balas dengan nomor sesuai daftar di atas, atau ketik *BATAL*.',
                'state_update' => self::STATE_WITHDRAW_PRODUCT,
            ];
        }

        $temp['withdraw_product_id'] = $picked['id'];
        $temp['withdraw_product_name'] = $picked['name'];
        $session->updateState(self::STATE_WITHDRAW_REASON, $temp);

        return $this->askWithdrawReason("Nonaktifkan produk *{$picked['name']}*");
    }

    protected function askWithdrawReason(string $actionLabel): array
    {
        return [
            'success' => true,
            'intent' => 'umkm_promo_withdraw_reason',
            'reply' => "Pilihan: {$actionLabel}.\n\n"
                ."*Pilih alasan singkat:*\n"
                ."1. Stok habis / tutup sementara\n"
                ."2. Salah harga / foto / info\n"
                ."3. Tidak ingin dipromosikan lagi\n\n"
                .'Balas *1*, *2*, *3*, atau ketik alasan Anda sendiri.',
            'state_update' => self::STATE_WITHDRAW_REASON,
        ];
    }

    protected function handleWithdrawReason(WhatsappSession $session, string $trimmed, string $lower): array
    {
        $reasonMap = [
            '1' => 'Stok habis / tutup sementara',
            '2' => 'Salah harga / foto / info produk',
            '3' => 'Permintaan pemilik (tidak ingin dipromosikan lagi)',
        ];

        $reason = $reasonMap[$trimmed] ?? Str::limit($trimmed, 200, '');
        if ($reason === '' || $reason === '[PHOTO_UPLOAD]') {
            return [
                'success' => true,
                'intent' => 'umkm_promo_withdraw_reason_retry',
                'reply' => 'Mohon pilih angka *1*, *2*, *3*, atau ketik alasan singkat penarikan.',
                'state_update' => self::STATE_WITHDRAW_REASON,
            ];
        }

        $temp = $session->temp_data ?? [];
        $temp['withdraw_reason'] = $reason;
        $session->updateState(self::STATE_WITHDRAW_CONFIRM, $temp);

        $modeLabel = match ($temp['withdraw_mode'] ?? '') {
            'product' => 'Nonaktifkan produk *'.($temp['withdraw_product_name'] ?? '-').'* & tarik promosinya',
            'opt_out' => 'Hentikan promosi medsos ke depan (usaha tetap di web)',
            default => 'Matikan link pesanan + tarik seluruh postingan medsos yang sudah tayang',
        };

        return [
            'success' => true,
            'intent' => 'umkm_promo_withdraw_confirm',
            'reply' => "⚠️ *KONFIRMASI PENARIKAN PROMOSI*\n\n"
                .'• Usaha: *'.($temp['nama_usaha'] ?? '-')."*\n"
                ."• Aksi: {$modeLabel}\n"
                ."• Alasan: {$reason}\n\n"
                .'Ketik *YA TARIK* untuk memproses sekarang, atau ketik *BATAL* untuk membatalkan.',
            'state_update' => self::STATE_WITHDRAW_CONFIRM,
        ];
    }

    protected function handleWithdrawConfirm(WhatsappSession $session, string $trimmed, string $lower): array
    {
        if (! in_array($lower, ['ya tarik', 'yatarik', 'ya', 'konfirmasi'], true)) {
            return [
                'success' => true,
                'intent' => 'umkm_promo_withdraw_confirm_retry',
                'reply' => 'Ketik *YA TARIK* untuk memproses penarikan, atau *BATAL* untuk membatalkan.',
                'state_update' => self::STATE_WITHDRAW_CONFIRM,
            ];
        }

        $temp = $session->temp_data ?? [];
        $umkm = ! empty($temp['existing_umkm_id']) ? Umkm::find($temp['existing_umkm_id']) : null;
        if (! $umkm) {
            $session->clear();

            return [
                'success' => true,
                'intent' => 'umkm_promo_withdraw_missing',
                'reply' => 'Data usaha tidak ditemukan. Ketik *PROMOSI* untuk memulai ulang.',
                'state_update' => null,
            ];
        }

        $reason = (string) ($temp['withdraw_reason'] ?? 'Permintaan pemilik via WA');
        $mode = (string) ($temp['withdraw_mode'] ?? 'withdraw_published');
        $takedown = app(UmkmTakedownService::class);
        $session->clear();

        if ($mode === 'product' && ! empty($temp['withdraw_product_id'])) {
            $product = UmkmProduct::where('umkm_id', $umkm->id)->find($temp['withdraw_product_id']);
            if ($product) {
                $res = $takedown->deactivateProduct($umkm, $product, 'owner_wa', $reason, true);
                $hasManual = collect($res['results'])->contains(fn ($r) => ! empty($r['manual_required']));

                $reply = "✅ *PRODUK DINONAKTIFKAN*\n\n"
                    ."Produk *{$product->nama_produk}* sudah ditandai tidak tersedia dan link pemesanan WA langsung dimatikan.\n";
                if ($hasManual) {
                    $reply .= "Tiket penghapusan postingan IG/TikTok sudah dikirim ke Admin Humas Kecamatan. Anda akan dikabari via WA begitu selesai dihapus.\n";
                }
                $reply .= "\nKetik *MENU* untuk layanan lainnya.";

                return ['success' => true, 'intent' => 'umkm_promo_product_deactivated', 'reply' => $reply, 'state_update' => null];
            }
        }

        if ($mode === 'opt_out') {
            $res = $takedown->optOutUmkm($umkm, 'owner_wa', $reason, false);

            return [
                'success' => true,
                'intent' => 'umkm_promo_opt_out',
                'reply' => "✅ *PROMOSI MEDSOS DIHENTIKAN*\n\n"
                    ."Usaha *{$umkm->nama_usaha}* sudah dikeluarkan dari antrean promosi medsos ".(appProfile()->full_region_name ?: 'Kecamatan')
                    .($res['cancelled_pending'] > 0 ? " ({$res['cancelled_pending']} draf/jadwal dibatalkan)." : '.')
                    ."\n\nKetik *PROMOSI* kapan saja jika ingin mengaktifkan lagi.",
                'state_update' => null,
            ];
        }

        $res = $takedown->optOutUmkm($umkm, 'owner_wa', $reason, true);
        $autoDeleted = [];
        $manualPlatforms = [];
        foreach ($res['withdrawn_results'] as $wr) {
            foreach ($wr['auto_deleted'] ?? [] as $p) {
                $autoDeleted[$p] = true;
            }
            foreach ($wr['manual_required'] ?? [] as $m) {
                $manualPlatforms[$m['platform'] ?? 'Medsos'] = true;
            }
        }

        $lines = [
            '✅ *PENARIKAN PROMOSI DIPROSES*',
            '',
            "• Link pesanan & tombol WA *{$umkm->nama_usaha}* langsung dimatikan saat ini juga.",
            '• Usaha dikeluarkan dari antrean promosi medsos berikutnya.',
        ];
        if (! empty($autoDeleted)) {
            $lines[] = '• Postingan dihapus otomatis: *'.implode(', ', array_keys($autoDeleted)).' ✓*';
        }
        if (! empty($manualPlatforms)) {
            $lines[] = '• Untuk *'.implode(' & ', array_keys($manualPlatforms)).'*, tiket penghapusan sudah dikirim ke Admin Humas Kecamatan. Anda akan menerima kabar WA begitu selesai dihapus.';
        } else {
            $lines[] = '• Seluruh penarikan sudah tuntas 100%.';
        }
        $lines[] = '';
        $lines[] = 'Ketik *MENU* untuk layanan lainnya.';

        return [
            'success' => true,
            'intent' => 'umkm_promo_withdrawn_owner',
            'reply' => implode("\n", $lines),
            'state_update' => null,
        ];
    }

    protected function handleNamaDesa(WhatsappSession $session, string $message): array
    {
        if ($message === '' || $message === '[PHOTO_UPLOAD]') {
            return [
                'success' => true,
                'intent' => 'umkm_promo_nama_retry',
                'reply' => "Mohon ketik *Nama Usaha* dan *Nama Desa* terlebih dahulu.\n\nContoh:\n_Kerupuk Bu Siti - Desa Bago_",
                'state_update' => self::STATE_NAMA_DESA,
            ];
        }

        $temp = $session->temp_data ?? [];
        [$namaUsaha, $desa] = $this->parseNamaAndDesa($message);

        // Fast-path: user previously gave business name without desa and now replies with a short desa name (not a question)
        $pendingNamaUsaha = trim((string) ($temp['pending_nama_usaha'] ?? ''));
        $isShortNonQuestion = ! str_contains($message, '?') && count(preg_split('/\s+/u', trim($message)) ?: []) <= 3;
        if ($desa === '' && $pendingNamaUsaha !== '' && $isShortNonQuestion) {
            $desaCandidate = trim((string) preg_replace('/^desa\s+/iu', '', $message));
            if ($desaCandidate !== '' && mb_strlen($desaCandidate) >= 2 && mb_strlen($desaCandidate) <= 60) {
                $namaUsaha = $pendingNamaUsaha;
                $desa = $desaCandidate;
            }
        }

        // Conversational AI layer when input is natural/ambiguous (no structured "X - Y" or contains a question)
        $hasStructuredDash = (bool) preg_match('/\S\s*-\s*\S/u', $message);
        if ((! $hasStructuredDash || str_contains($message, '?')) && ($desa === '' || str_contains($message, '?'))) {
            $ai = app(ConversationalFormAssistant::class)->analyze(
                ConversationalFormAssistant::FLOW_UMKM,
                'Langkah 1/4 — Nama Usaha & Desa',
                $message,
                $temp
            );

            if ($ai !== null) {
                if ($ai['intent'] === 'CANCEL' && $ai['confidence'] >= 0.75) {
                    $session->clear();

                    return [
                        'success' => true,
                        'intent' => 'umkm_promo_cancel',
                        'reply' => "Baik, proses promosi UMKM dibatalkan.\n\nKetik *MENU* untuk layanan lainnya atau *PROMOSI* jika ingin mulai lagi.",
                        'state_update' => null,
                    ];
                }

                if ($ai['intent'] === 'ABUSIVE') {
                    return [
                        'success' => true,
                        'intent' => 'umkm_promo_moderated',
                        'reply' => app(ContentModerationGuard::class)->politeWarning(),
                        'state_update' => self::STATE_NAMA_DESA,
                    ];
                }

                if ($ai['intent'] === 'QUESTION' && ! empty($ai['reply_to_question'])) {
                    $hint = $pendingNamaUsaha !== ''
                        ? "Untuk melanjutkan, silakan ketik *nama desanya saja* untuk usaha *{$pendingNamaUsaha}*."
                        : 'Untuk melanjutkan *Langkah 1/4*, silakan sebutkan *Nama Usaha* dan *Nama Desa* Anda (boleh langsung cerita santai).';

                    return [
                        'success' => true,
                        'intent' => 'umkm_promo_qa_step1',
                        'reply' => $ai['reply_to_question']."\n\n{$hint}",
                        'state_update' => self::STATE_NAMA_DESA,
                    ];
                }

                if (in_array($ai['intent'], ['PROVIDE_DATA', 'REVISE'], true) && ! empty($ai['extracted'])) {
                    $ex = $ai['extracted'];
                    if (! empty($ex['nama_usaha'])) {
                        $namaUsaha = (string) $ex['nama_usaha'];
                    } elseif ($pendingNamaUsaha !== '') {
                        $namaUsaha = $pendingNamaUsaha;
                    }
                    if (! empty($ex['desa'])) {
                        $desa = (string) $ex['desa'];
                    }

                    // Multi-slot jump: citizen gave Usaha + Desa + Produk all in 1 natural message!
                    if ($namaUsaha !== '' && $desa !== '' && ! empty($ex['nama_produk'])) {
                        $matcher = app(DesaMatcherService::class);
                        $match = $matcher->match($desa);
                        if ($match['matched'] && $match['desa'] !== null) {
                            $desa = $match['desa']->nama_desa;
                        } elseif ($matcher->hasKnownDesas()) {
                            $temp['pending_nama_usaha'] = Str::limit($namaUsaha, 120, '');
                            $temp['pending_draft_produk'] = Str::limit((string) $ex['nama_produk'], 120, '');
                            $temp['pending_draft_harga'] = isset($ex['harga']) ? max(0, (float) $ex['harga']) : 0;
                            $temp['pending_draft_deskripsi'] = Str::limit((string) ($ex['deskripsi'] ?? ''), 500, '');
                            $session->updateState(self::STATE_NAMA_DESA, $temp);

                            return [
                                'success' => true,
                                'intent' => 'umkm_promo_desa_outside',
                                'reply' => $matcher->buildOutsideVillageRegistrationReply(
                                    $match['cleaned_input'] ?: $desa,
                                    'Promosi UMKM',
                                    'Nama Usaha - Nama Desa',
                                    $match['suggested_names']
                                ),
                                'state_update' => self::STATE_NAMA_DESA,
                            ];
                        }

                        unset($temp['pending_nama_usaha'], $temp['pending_draft_produk'], $temp['pending_draft_harga'], $temp['pending_draft_deskripsi']);
                        $temp['nama_usaha'] = Str::limit($namaUsaha, 120, '');
                        $temp['desa'] = Str::limit($desa, 80, '');
                        if (empty($temp['nama_pemilik'])) {
                            $temp['nama_pemilik'] = 'Pemilik '.$temp['nama_usaha'];
                        }
                        $temp['nama_produk'] = Str::limit((string) $ex['nama_produk'], 120, '');
                        $temp['harga'] = isset($ex['harga']) ? max(0, (float) $ex['harga']) : 0;
                        $temp['deskripsi'] = Str::limit((string) ($ex['deskripsi'] ?? ''), 500, '');
                        if (empty($temp['jenis_usaha'])) {
                            $temp['jenis_usaha'] = $this->detectCategory(
                                $temp['nama_usaha'].' '.$temp['nama_produk'].' '.$temp['deskripsi']
                            );
                        }

                        $session->updateState(self::STATE_FOTO, $temp);
                        $hargaLabel = $temp['harga'] > 0
                            ? 'Rp '.number_format($temp['harga'], 0, ',', '.')
                            : 'Menyesuaikan / Tanya Penjual';

                        return [
                            'success' => true,
                            'intent' => 'umkm_promo_multislot_step3',
                            'reply' => "Tercatat lengkap Bapak/Ibu:\n".
                                "• Usaha: *{$temp['nama_usaha']}* (Desa {$temp['desa']})\n".
                                "• Produk: *{$temp['nama_produk']}* — *{$hargaLabel}*\n".
                                ($temp['deskripsi'] !== '' ? "• Keunggulan: {$temp['deskripsi']}\n" : '').
                                "\n*Langkah 3/4 — Foto / Video Produk*\n".
                                "Silakan kirim *1–5 foto produk* (atau 1 video pendek) langsung di chat ini.\n\n".
                                '_Atau ketik LEWATI jika belum ada foto._',
                            'state_update' => self::STATE_FOTO,
                        ];
                    }
                }
            }
        }

        if ($namaUsaha === '' || mb_strlen($namaUsaha) < 2) {
            return [
                'success' => true,
                'intent' => 'umkm_promo_nama_retry',
                'reply' => "Nama usaha terlalu pendek. Mohon kirim dengan format:\n`Nama Usaha - Nama Desa`\n\nContoh:\n_Warung Kopi Barokah - Desa Sindet Anyar_",
                'state_update' => self::STATE_NAMA_DESA,
            ];
        }

        if ($desa === '') {
            $temp['pending_nama_usaha'] = Str::limit($namaUsaha, 120, '');
            $session->updateState(self::STATE_NAMA_DESA, $temp);

            $samples = appProfile()->sampleDesaNames(2);
            $sampleA = $samples[0] ?? 'Sukamaju';
            $sampleB = $samples[1] ?? 'Mekarjaya';

            return [
                'success' => true,
                'intent' => 'umkm_promo_desa_retry',
                'reply' => "Nama usaha *{$namaUsaha}* sudah kami simpan. Sekarang cukup balas *nama desanya saja* (contoh: _{$sampleA}_ atau _Desa {$sampleB}_).\n\n".
                    '_Atau kirim ulang keduanya dengan format: '.$namaUsaha.' - Nama Desa._',
                'state_update' => self::STATE_NAMA_DESA,
            ];
        }

        $matcher = app(DesaMatcherService::class);
        $desaMatch = $matcher->match($desa);
        if ($desaMatch['matched'] && $desaMatch['desa'] !== null) {
            $desa = $desaMatch['desa']->nama_desa;
        } elseif ($matcher->hasKnownDesas()) {
            $temp['pending_nama_usaha'] = Str::limit($namaUsaha, 120, '');
            $session->updateState(self::STATE_NAMA_DESA, $temp);

            return [
                'success' => true,
                'intent' => 'umkm_promo_desa_outside',
                'reply' => $matcher->buildOutsideVillageRegistrationReply(
                    $desaMatch['cleaned_input'] ?: $desa,
                    'Promosi UMKM',
                    'Nama Usaha - Nama Desa',
                    $desaMatch['suggested_names']
                ),
                'state_update' => self::STATE_NAMA_DESA,
            ];
        }

        $draftProduk = trim((string) ($temp['pending_draft_produk'] ?? ''));
        $draftHarga = isset($temp['pending_draft_harga']) ? max(0, (float) $temp['pending_draft_harga']) : 0;
        $draftDeskripsi = trim((string) ($temp['pending_draft_deskripsi'] ?? ''));

        unset($temp['pending_nama_usaha'], $temp['pending_draft_produk'], $temp['pending_draft_harga'], $temp['pending_draft_deskripsi']);
        $temp['nama_usaha'] = Str::limit($namaUsaha, 120, '');
        $temp['desa'] = Str::limit($desa, 80, '');
        if (empty($temp['nama_pemilik'])) {
            $temp['nama_pemilik'] = 'Pemilik '.$temp['nama_usaha'];
        }

        // Jika sebelumnya sudah ada draft produk dari pesan multi-slot (saat warga memperbaiki desa typo), langsung lompat ke Langkah 3/4
        if ($draftProduk !== '') {
            $temp['nama_produk'] = Str::limit($draftProduk, 120, '');
            $temp['harga'] = $draftHarga;
            $temp['deskripsi'] = Str::limit($draftDeskripsi, 500, '');
            if (empty($temp['jenis_usaha'])) {
                $temp['jenis_usaha'] = $this->detectCategory(
                    $temp['nama_usaha'].' '.$temp['nama_produk'].' '.$temp['deskripsi']
                );
            }
            $session->updateState(self::STATE_FOTO, $temp);
            $hargaLabel = $temp['harga'] > 0
                ? 'Rp '.number_format($temp['harga'], 0, ',', '.')
                : 'Menyesuaikan / Tanya Penjual';

            return [
                'success' => true,
                'intent' => 'umkm_promo_multislot_step3',
                'reply' => "Tercatat lengkap Bapak/Ibu:\n".
                    "• Usaha: *{$temp['nama_usaha']}* (Desa {$temp['desa']})\n".
                    "• Produk: *{$temp['nama_produk']}* — *{$hargaLabel}*\n".
                    ($temp['deskripsi'] !== '' ? "• Keunggulan: {$temp['deskripsi']}\n" : '').
                    "\n*Langkah 3/4 — Foto / Video Produk*\n".
                    "Silakan kirim *1–5 foto produk* (atau 1 video pendek) langsung di chat ini.\n\n".
                    '_Atau ketik LEWATI jika belum ada foto._',
                'state_update' => self::STATE_FOTO,
            ];
        }

        $session->updateState(self::STATE_PRODUK_HARGA, $temp);

        return [
            'success' => true,
            'intent' => 'umkm_promo_step2',
            'reply' => "Tercatat: *{$temp['nama_usaha']}* (Desa {$temp['desa']}).\n\n".
                "*Langkah 2/4 — Produk, Harga & Keunggulan*\n".
                "Kirim dengan format:\n".
                "`Nama Produk - Harga - Keunggulan singkat`\n\n".
                "Contoh:\n".
                "_Kerupuk Udang - 15rb - Renyah tanpa pengawet_\n\n".
                '_Ketik BATAL untuk membatalkan._',
            'state_update' => self::STATE_PRODUK_HARGA,
        ];
    }

    protected function handleProdukHarga(WhatsappSession $session, string $message): array
    {
        if ($message === '' || $message === '[PHOTO_UPLOAD]') {
            return [
                'success' => true,
                'intent' => 'umkm_promo_produk_retry',
                'reply' => "Mohon ketik detail produknya dulu.\n\nContoh:\n_Kerupuk Udang - 15000 - Renyah tanpa pengawet_",
                'state_update' => self::STATE_PRODUK_HARGA,
            ];
        }

        $temp = $session->temp_data ?? [];
        [$namaProduk, $harga, $deskripsi] = $this->parseProdukHargaDeskripsi($message);

        // Use Conversational AI for natural sentences without "-" or questions
        $hasStructuredDash = (bool) preg_match('/\S\s*-\s*\S/u', $message);
        if (! $hasStructuredDash || str_contains($message, '?')) {
            $ai = app(ConversationalFormAssistant::class)->analyze(
                ConversationalFormAssistant::FLOW_UMKM,
                'Langkah 2/4 — Produk, Harga & Keunggulan',
                $message,
                $temp
            );

            if ($ai !== null) {
                if ($ai['intent'] === 'CANCEL' && $ai['confidence'] >= 0.75) {
                    $session->clear();

                    return [
                        'success' => true,
                        'intent' => 'umkm_promo_cancel',
                        'reply' => "Baik, proses promosi UMKM dibatalkan.\n\nKetik *MENU* untuk layanan lainnya atau *PROMOSI* jika ingin mulai lagi.",
                        'state_update' => null,
                    ];
                }

                if ($ai['intent'] === 'ABUSIVE') {
                    return [
                        'success' => true,
                        'intent' => 'umkm_promo_moderated',
                        'reply' => app(ContentModerationGuard::class)->politeWarning(),
                        'state_update' => self::STATE_PRODUK_HARGA,
                    ];
                }

                if ($ai['intent'] === 'QUESTION' && ! empty($ai['reply_to_question'])) {
                    return [
                        'success' => true,
                        'intent' => 'umkm_promo_qa_step2',
                        'reply' => $ai['reply_to_question']."\n\nUntuk melanjutkan *Langkah 2/4*, silakan sebutkan *nama produk, harga, dan keunggulan singkatnya*.",
                        'state_update' => self::STATE_PRODUK_HARGA,
                    ];
                }

                if (in_array($ai['intent'], ['PROVIDE_DATA', 'REVISE'], true) && ! empty($ai['extracted'])) {
                    $ex = $ai['extracted'];
                    if (! empty($ex['nama_usaha'])) {
                        $temp['nama_usaha'] = Str::limit((string) $ex['nama_usaha'], 120, '');
                    }
                    if (! empty($ex['desa'])) {
                        $temp['desa'] = Str::limit((string) $ex['desa'], 80, '');
                    }
                    if (! empty($ex['nama_produk'])) {
                        $namaProduk = (string) $ex['nama_produk'];
                    }
                    if (isset($ex['harga'])) {
                        $harga = (float) $ex['harga'];
                    }
                    if (! empty($ex['deskripsi'])) {
                        $deskripsi = (string) $ex['deskripsi'];
                    }
                }
            }
        }

        if ($namaProduk === '' || mb_strlen($namaProduk) < 2) {
            return [
                'success' => true,
                'intent' => 'umkm_promo_produk_retry',
                'reply' => "Nama produk belum jelas. Silakan kirim dengan format:\n`Nama Produk - Harga - Keunggulan singkat`\n\nContoh:\n_Madu Kelulut - 50000 - Murni hasil panen lokal_",
                'state_update' => self::STATE_PRODUK_HARGA,
            ];
        }

        $temp['nama_produk'] = Str::limit($namaProduk, 120, '');
        $temp['harga'] = max(0, (float) $harga);
        $temp['deskripsi'] = Str::limit($deskripsi, 500, '');
        if (empty($temp['jenis_usaha'])) {
            $temp['jenis_usaha'] = $this->detectCategory(
                ($temp['nama_usaha'] ?? '').' '.$temp['nama_produk'].' '.$temp['deskripsi']
            );
        }

        $session->updateState(self::STATE_FOTO, $temp);

        $hargaLabel = $temp['harga'] > 0
            ? 'Rp '.number_format($temp['harga'], 0, ',', '.')
            : 'Menyesuaikan / Tanya Penjual';

        return [
            'success' => true,
            'intent' => 'umkm_promo_step3',
            'reply' => "Tercatat:\n".
                "• Produk: *{$temp['nama_produk']}*\n".
                "• Harga: *{$hargaLabel}*\n".
                "• Kategori: *{$temp['jenis_usaha']}*\n\n".
                "*Langkah 3/4 — Foto atau Video Produk*\n".
                "Silakan *kirim 1 foto produk* atau *1 video pendek (MP4/MOV, maks. 15 MB)* langsung di chat ini.\n\n".
                'Atau ketik *LEWATI* jika belum siap sekarang.',
            'state_update' => self::STATE_FOTO,
        ];
    }

    protected function handleFoto(
        WhatsappSession $session,
        string $message,
        string $lower,
        ?string $mediaPath,
        bool $hasMedia
    ): array {
        $temp = $session->temp_data ?? [];

        if (in_array($lower, ['lewati', 'skip', 'tidak', 'belum', 'nanti'], true)) {
            $temp['foto_path'] = null;
            $session->updateState(self::STATE_CONFIRM, $temp);

            return $this->buildConfirmPrompt($session, $temp);
        }

        if ($mediaPath !== null && trim($mediaPath) !== '') {
            return Cache::lock('wa_promo_media:'.$session->phone, 12)->block(8, function () use ($session, $mediaPath) {
                $session->refresh();
                $temp = $session->temp_data ?? [];
                $saved = $this->downloadAndStoreGowaMedia($mediaPath);
                if ($saved !== null) {
                    if ($saved['type'] === 'video') {
                        $temp['video_path'] = $saved['path'];
                        $temp['foto_path'] = $saved['thumb_path'] ?? null;
                        $temp['foto_paths'] = $temp['foto_path'] ? [$temp['foto_path']] : [];
                    } else {
                        $paths = is_array($temp['foto_paths'] ?? null) ? $temp['foto_paths'] : [];
                        if (count($paths) < self::MAX_PHOTOS) {
                            $paths[] = $saved['path'];
                        }
                        $temp['foto_paths'] = $paths;
                        $temp['foto_path'] = $paths[0] ?? $saved['path'];
                        $temp['video_path'] = null;
                    }
                    $session->updateState(self::STATE_CONFIRM, $temp);

                    return $this->buildConfirmPrompt($session, $temp);
                }

                return [
                    'success' => true,
                    'intent' => 'umkm_promo_photo_failed',
                    'reply' => "Media sudah diterima, namun belum dapat disimpan otomatis (format foto JPG/PNG/WEBP maks. 5 MB atau video MP4/MOV maks. 15 MB).\n\n".
                        'Silakan coba kirim ulang foto/video produk, atau ketik *LEWATI* untuk melanjutkan — media bisa ditambahkan menyusul lewat Portal Warga.',
                    'state_update' => self::STATE_FOTO,
                ];
            });
        }

        if ($hasMedia) {
            return [
                'success' => true,
                'intent' => 'umkm_promo_photo_unreadable',
                'reply' => "Foto sudah masuk, tetapi file gambarnya belum terbaca otomatis oleh sistem WhatsApp gateway.\n\n".
                    'Silakan ketik *LEWATI* untuk melanjutkan pendaftaran — nanti foto dapat dilengkapi via Portal Warga atau dikirim ke petugas.',
                'state_update' => self::STATE_FOTO,
            ];
        }

        return [
            'success' => true,
            'intent' => 'umkm_promo_photo_reminder',
            'reply' => "Silakan kirim *1 foto produk* langsung di chat ini.\n\nAtau ketik *LEWATI* jika ingin melanjutkan tanpa foto.",
            'state_update' => self::STATE_FOTO,
        ];
    }

    protected function buildConfirmPrompt(WhatsappSession $session, array $temp): array
    {
        $hargaLabel = ($temp['harga'] ?? 0) > 0
            ? 'Rp '.number_format((float) $temp['harga'], 0, ',', '.')
            : 'Tanya Penjual';
        $photoCount = is_array($temp['foto_paths'] ?? null) ? count($temp['foto_paths']) : (! empty($temp['foto_path']) ? 1 : 0);
        $fotoLabel = ! empty($temp['video_path'])
            ? ('Video pendek tersimpan'.(! empty($temp['foto_path']) ? ' + foto thumbnail otomatis ✓' : ''))
            : ($photoCount > 1 ? "{$photoCount} foto produk tersimpan (Carousel siap!)" : ($photoCount === 1 ? '1 foto tersimpan (bisa kirim tambahan maks. 5 foto)' : 'Belum ada (dapat dilengkapi nanti)'));
        $desk = ! empty($temp['deskripsi']) ? $temp['deskripsi'] : '-';

        return [
            'success' => true,
            'intent' => 'umkm_promo_confirm_prompt',
            'reply' => "*Langkah 4/4 — Konfirmasi & Izin Promosi*\n\n".
                "• Usaha: *{$temp['nama_usaha']}*\n".
                "• Desa: *{$temp['desa']}*\n".
                "• Kategori: *{$temp['jenis_usaha']}*\n".
                "• Produk: *{$temp['nama_produk']}*\n".
                "• Harga: *{$hargaLabel}*\n".
                "• Keunggulan: {$desk}\n".
                "• Media Produk: *{$fotoLabel}*\n".
                "• Kontak WA: *{$session->phone}*\n\n".
                'Apakah data di atas benar dan Anda *setuju* produk ini dipromosikan di *Facebook, Instagram, TikTok & Website Resmi '.(appProfile()->full_region_name ?: 'Kecamatan')."*?\n\n".
                'Kirim foto tambahan (maks. 5 foto) jika ada, atau balas *YA* untuk mengirim (*BATAL* untuk membatalkan).',
            'state_update' => self::STATE_CONFIRM,
        ];
    }

    protected function handleConfirm(
        WhatsappSession $session,
        string $trimmed,
        string $lower,
        ?string $mediaPath = null,
        bool $hasMedia = false
    ): array {
        // Accept additional photos (#2..#5) sent as an album or follow-up during confirmation
        if ($mediaPath !== null && trim($mediaPath) !== '') {
            return Cache::lock('wa_promo_media:'.$session->phone, 12)->block(8, function () use ($session, $mediaPath) {
                $session->refresh();
                $temp = $session->temp_data ?? [];
                $paths = is_array($temp['foto_paths'] ?? null)
                    ? $temp['foto_paths']
                    : (! empty($temp['foto_path']) ? [$temp['foto_path']] : []);

                if (count($paths) >= self::MAX_PHOTOS) {
                    return [
                        'success' => true,
                        'intent' => 'umkm_promo_photo_limit',
                        'reply' => '✅ Maksimal *'.self::MAX_PHOTOS.' foto* sudah tersimpan. Balas *YA* untuk mengirim promosi sekarang, atau *BATAL* untuk membatalkan.',
                        'state_update' => self::STATE_CONFIRM,
                    ];
                }

                $saved = $this->downloadAndStoreGowaMedia($mediaPath);
                if ($saved !== null && $saved['type'] === 'image') {
                    $paths[] = $saved['path'];
                    $temp['foto_paths'] = $paths;
                    $temp['foto_path'] = $paths[0];
                    $session->updateState(self::STATE_CONFIRM, $temp);
                    $cnt = count($paths);

                    return [
                        'success' => true,
                        'intent' => 'umkm_promo_photo_added',
                        'reply' => "✅ Foto #{$cnt} tersimpan (total *{$cnt}/".self::MAX_PHOTOS."* foto — otomatis jadi Carousel IG & Slide TikTok).\n\nKirim foto lagi jika ada, atau balas *YA* untuk selesai.",
                        'state_update' => self::STATE_CONFIRM,
                    ];
                }

                return [
                    'success' => true,
                    'intent' => 'umkm_promo_confirm_retry',
                    'reply' => 'Balas *YA* untuk menyimpan & mengajukan promosi, atau *BATAL* untuk membatalkan.',
                    'state_update' => self::STATE_CONFIRM,
                ];
            });
        }

        if (! app(CancelIntentDetector::class)->isConfirm($trimmed, 'Promosi UMKM - konfirmasi simpan & tayangkan promosi')) {
            // Let Conversational AI handle natural field revisions or side questions at confirmation step
            $temp = $session->temp_data ?? [];
            $ai = app(ConversationalFormAssistant::class)->analyze(
                ConversationalFormAssistant::FLOW_UMKM,
                'Langkah 4/4 — Konfirmasi & Pratinjau Promosi',
                $trimmed,
                $temp
            );

            if ($ai !== null) {
                if ($ai['intent'] === 'CANCEL' && $ai['confidence'] >= 0.75) {
                    $session->clear();

                    return [
                        'success' => true,
                        'intent' => 'umkm_promo_cancel',
                        'reply' => "Baik, proses promosi UMKM dibatalkan.\n\nKetik *MENU* untuk layanan lainnya atau *PROMOSI* jika ingin mulai lagi.",
                        'state_update' => null,
                    ];
                }

                if ($ai['intent'] === 'ABUSIVE') {
                    return [
                        'success' => true,
                        'intent' => 'umkm_promo_moderated',
                        'reply' => app(ContentModerationGuard::class)->politeWarning(),
                        'state_update' => self::STATE_CONFIRM,
                    ];
                }

                if ($ai['intent'] === 'QUESTION' && ! empty($ai['reply_to_question'])) {
                    return [
                        'success' => true,
                        'intent' => 'umkm_promo_qa_confirm',
                        'reply' => $ai['reply_to_question']."\n\nBalas *YA* untuk mengirim promosi sekarang, atau *BATAL* untuk membatalkan.",
                        'state_update' => self::STATE_CONFIRM,
                    ];
                }

                if (in_array($ai['intent'], ['REVISE', 'PROVIDE_DATA'], true) && ! empty($ai['extracted'])) {
                    $ex = $ai['extracted'];
                    $updated = false;
                    foreach (['nama_usaha' => 120, 'desa' => 80, 'nama_produk' => 120, 'deskripsi' => 500] as $f => $lim) {
                        if (! empty($ex[$f])) {
                            $temp[$f] = Str::limit((string) $ex[$f], $lim, '');
                            $updated = true;
                        }
                    }
                    if (isset($ex['harga'])) {
                        $temp['harga'] = max(0, (float) $ex['harga']);
                        $updated = true;
                    }
                    if ($updated) {
                        $session->updateState(self::STATE_CONFIRM, $temp);
                        $prompt = $this->buildConfirmPrompt($session, $temp);
                        $prompt['reply'] = "Data sudah diperbarui.\n\n".$prompt['reply'];
                        $prompt['intent'] = 'umkm_promo_confirm_revised';

                        return $prompt;
                    }
                }

                if ($ai['intent'] !== 'CONFIRM' || $ai['confidence'] < 0.75) {
                    return [
                        'success' => true,
                        'intent' => 'umkm_promo_confirm_retry',
                        'reply' => 'Balas *YA* untuk menyimpan & mengajukan promosi, ketik bagian yang ingin diubah jika ada koreksi, atau *BATAL* untuk membatalkan.',
                        'state_update' => self::STATE_CONFIRM,
                    ];
                }
            } else {
                return [
                    'success' => true,
                    'intent' => 'umkm_promo_confirm_retry',
                    'reply' => 'Balas *YA* untuk menyimpan & mengajukan promosi, kirim foto tambahan jika ada, atau *BATAL* untuk membatalkan.',
                    'state_update' => self::STATE_CONFIRM,
                ];
            }
        }

        $temp = $session->temp_data ?? [];
        $fotoPaths = is_array($temp['foto_paths'] ?? null) ? array_values(array_filter($temp['foto_paths'])) : [];
        $fotoPath = $fotoPaths[0] ?? ($temp['foto_path'] ?? null);
        $extraPhotoAbs = [];
        foreach (array_slice($fotoPaths, 1, self::MAX_PHOTOS - 1) as $rel) {
            if (Storage::disk('public')->exists($rel)) {
                $extraPhotoAbs[] = Storage::disk('public')->path($rel);
            }
        }
        $firstPhotoAbs = ($fotoPath && Storage::disk('public')->exists($fotoPath))
            ? Storage::disk('public')->path($fotoPath)
            : null;
        $harga = max(0, (float) ($temp['harga'] ?? 0));
        $baseUrl = $this->getPublicUrl();

        // Mode A: Add product to existing UMKM
        if (! empty($temp['existing_umkm_id'])) {
            $umkm = Umkm::find($temp['existing_umkm_id']);
            if ($umkm) {
                $product = $umkm->products()->create([
                    'nama_produk' => $temp['nama_produk'],
                    'harga' => $harga,
                    'deskripsi' => $temp['deskripsi'] ?: null,
                    'foto_produk' => $fotoPath,
                    'is_available' => true,
                ]);

                // Automatically create a ready-to-review blasting draft (Clean Photo Fit + Carousel if >=2 photos + AI captions)
                try {
                    $draft = app(UmkmBlastingService::class)->createDraftCampaign(
                        $umkm,
                        $product,
                        ['facebook', 'instagram', 'tiktok'],
                        UmkmPhotoStudioService::PRESET_ORIGINAL_RAW,
                        $firstPhotoAbs,
                        $extraPhotoAbs
                    );
                    if (! empty($temp['video_path'])) {
                        $caps = is_array($draft->captions) ? $draft->captions : [];
                        $caps['_video_studio'] = array_merge(is_array($caps['_video_studio'] ?? null) ? $caps['_video_studio'] : [], [
                            'raw_video_path' => $temp['video_path'],
                            'render_status' => 'idle',
                        ]);
                        $draft->update([
                            'social_video_path' => $temp['video_path'],
                            'captions' => $caps,
                        ]);
                    }
                } catch (\Throwable $e) {
                    Log::warning('[UmkmPromoWA] Auto draft campaign failed: '.$e->getMessage());
                }

                $updates = ['allow_social_promo' => true];
                if (empty($umkm->foto_usaha) && $fotoPath) {
                    $updates['foto_usaha'] = $fotoPath;
                }
                $umkm->update($updates);

                UmkmAdminLog::create([
                    'umkm_id' => $umkm->id,
                    'action' => 'activate',
                    'actor' => 'system',
                    'notes' => "Produk baru \"{$temp['nama_produk']}\" ditambahkan via Bot WhatsApp.",
                ]);

                $this->notifyAdminOfNewSubmission($umkm, $product, false, $baseUrl);

                $session->clear();

                return [
                    'success' => true,
                    'intent' => 'umkm_promo_product_saved',
                    'reply' => "✅ *PRODUK BERHASIL DITAMBAHKAN*\n\n".
                        "Produk *{$temp['nama_produk']}* sudah ditambahkan ke *{$umkm->nama_usaha}* dan izin promosi media sosial aktif.\n\n".
                        'Tim '.(appProfile()->full_region_name ?: 'Kecamatan')." akan memasukkannya ke jadwal promosi FB, IG & TikTok resmi.\n\n".
                        "Kelola profil usaha:\n{$baseUrl}/portal-warga/masuk\n\n".
                        'Ketik *MENU* untuk kembali.',
                    'state_update' => null,
                ];
            }
        }

        // Mode B: New UMKM registration (source MUST use ENUM value 'self-service')
        $namaUsaha = (string) ($temp['nama_usaha'] ?? 'Usaha Warga');
        $desaName = (string) ($temp['desa'] ?? appProfile()->short_region_name);
        $namaPemilik = (string) ($temp['nama_pemilik'] ?? ('Pemilik '.$namaUsaha));
        $jenisUsaha = (string) ($temp['jenis_usaha'] ?? 'Lainnya');
        $namaProduk = (string) ($temp['nama_produk'] ?? $namaUsaha);
        $deskripsi = ! empty($temp['deskripsi']) ? (string) $temp['deskripsi'] : null;

        $umkm = Umkm::create([
            'nama_usaha' => $namaUsaha,
            'nama_pemilik' => $namaPemilik,
            'no_wa' => $session->phone,
            'desa' => $desaName,
            'jenis_usaha' => $jenisUsaha,
            'deskripsi' => $deskripsi,
            'foto_usaha' => $fotoPath,
            'status' => Umkm::STATUS_PENDING,
            'source' => Umkm::SOURCE_SELF,
            'allow_social_promo' => true,
        ]);

        $product = $umkm->products()->create([
            'nama_produk' => $namaProduk,
            'harga' => $harga,
            'deskripsi' => $deskripsi,
            'foto_produk' => $fotoPath,
            'is_available' => true,
        ]);

        // Automatically create a ready-to-review blasting draft (Clean Photo Fit + Carousel if >=2 photos + AI captions)
        try {
            $draft = app(UmkmBlastingService::class)->createDraftCampaign(
                $umkm,
                $product,
                ['facebook', 'instagram', 'tiktok'],
                UmkmPhotoStudioService::PRESET_ORIGINAL_RAW,
                $firstPhotoAbs,
                $extraPhotoAbs
            );
            if (! empty($temp['video_path'])) {
                $caps = is_array($draft->captions) ? $draft->captions : [];
                $caps['_video_studio'] = array_merge(is_array($caps['_video_studio'] ?? null) ? $caps['_video_studio'] : [], [
                    'raw_video_path' => $temp['video_path'],
                    'render_status' => 'idle',
                ]);
                $draft->update([
                    'social_video_path' => $temp['video_path'],
                    'captions' => $caps,
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('[UmkmPromoWA] Auto draft campaign failed: '.$e->getMessage());
        }

        $desaMatch = app(DesaMatcherService::class)->match($desaName);
        $desaRecord = $desaMatch['matched'] ? $desaMatch['desa'] : null;

        PublicService::create([
            'uuid' => (string) Str::uuid(),
            'desa_id' => $desaRecord?->id,
            'nama_desa_manual' => $desaRecord ? null : $desaName,
            'nama_pemohon' => $namaPemilik,
            'jenis_layanan' => 'Pendaftaran UMKM',
            'uraian' => "Pendaftaran promosi UMKM via WhatsApp: {$namaUsaha} (Desa {$desaName}). Produk: {$namaProduk}. Harga: Rp ".number_format($harga, 0, ',', '.').'.',
            'whatsapp' => $session->phone,
            'status' => PublicService::STATUS_MENUNGGU,
            'category' => PublicService::CATEGORY_UMKM,
            'source' => 'whatsapp_bot',
        ]);

        UmkmAdminLog::create([
            'umkm_id' => $umkm->id,
            'action' => 'create',
            'actor' => 'system',
            'notes' => 'Pendaftaran promosi UMKM via Bot WhatsApp.',
        ]);

        $this->notifyAdminOfNewSubmission($umkm, $product, true, $baseUrl);

        $session->clear();

        return [
            'success' => true,
            'intent' => 'umkm_promo_submitted',
            'reply' => "✅ *PENDAFTARAN PROMOSI DITERIMA*\n\n".
                "Terima kasih! Data usaha *{$umkm->nama_usaha}* (Desa {$umkm->desa}) beserta produk *{$namaProduk}* sudah masuk ke antrean verifikasi Admin ".(appProfile()->full_region_name ?: 'Kecamatan').".\n\n".
                'Setelah diverifikasi, usaha Anda akan otomatis masuk jadwal promosi bergiliran di *Facebook, Instagram & TikTok resmi '.(appProfile()->full_region_name ?: 'Kecamatan')."*.\n\n".
                "Pantau & lengkapi profil usaha kapan saja di:\n{$baseUrl}/portal-warga/masuk\n\n".
                'Ketik *MENU* untuk layanan lainnya.',
            'state_update' => null,
        ];
    }

    /**
     * Kirim notifikasi singkat ke WA Admin Humas saat warga mengajukan promosi UMKM lewat bot WA.
     */
    protected function notifyAdminOfNewSubmission(Umkm $umkm, UmkmProduct $product, bool $isNewUmkm, string $baseUrl): void
    {
        try {
            $profile = AppProfile::first();
            $adminPhone = trim((string) ($profile?->umkm_blast_admin_wa ?: WahaN8nSetting::getSettings()?->operator_number));
            if ($adminPhone === '') {
                return;
            }

            $label = $isNewUmkm ? 'PENDAFTARAN UMKM BARU (WA)' : 'PRODUK PROMOSI BARU (WA)';
            $harga = $product->harga > 0 ? 'Rp '.number_format((float) $product->harga, 0, ',', '.') : 'Menyesuaikan';
            $msg = "*{$label}*\n\n"
                ."Usaha: *{$umkm->nama_usaha}*\n"
                ."Desa: {$umkm->desa}\n"
                ."Produk: *{$product->nama_produk}* ({$harga})\n"
                ."WA Pelaku Usaha: {$umkm->no_wa}\n\n"
                ."Draf poster & caption AI sudah disiapkan.\n"
                ."Tinjau & publikasikan di:\n{$baseUrl}/kecamatan/umkm/blasting";

            WhatsAppManager::send($adminPhone, $msg);
        } catch (\Throwable $e) {
            Log::warning('[UmkmPromoWA] Gagal kirim notifikasi WA ke admin: '.$e->getMessage());
        }
    }

    /**
     * Download photo (<= 5MB) or short MP4/MOV video (<= 15MB) from GOWA safely
     * (restricts scheme, host & port to configured GOWA API URL) and extract a JPEG frame for videos.
     *
     * @return array{type: 'image'|'video', path: string, thumb_path?: ?string}|null
     */
    protected function downloadAndStoreGowaMedia(string $mediaPath): ?array
    {
        try {
            $settings = WahaN8nSetting::getSettings();
            $gowaBase = rtrim((string) ($settings?->waha_api_url ?: config('services.gowa.url', 'http://127.0.0.1:3099')), '/');
            $basicAuth = (string) ($settings?->waha_api_key ?: config('services.gowa.basic_auth', ''));

            $trimmedPath = trim($mediaPath);
            if (preg_match('#^https?://#i', $trimmedPath)) {
                $targetHost = strtolower((string) parse_url($trimmedPath, PHP_URL_HOST));
                $allowedHost = strtolower((string) parse_url($gowaBase, PHP_URL_HOST));
                $targetPort = parse_url($trimmedPath, PHP_URL_PORT);
                $allowedPort = parse_url($gowaBase, PHP_URL_PORT);
                if ($targetHost === '' || ($allowedHost !== '' && $targetHost !== $allowedHost) || ($allowedPort !== null && $targetPort !== $allowedPort)) {
                    Log::warning('[UmkmPromoWA] Rejected media URL outside GOWA host/port', ['host' => $targetHost, 'port' => $targetPort]);

                    return null;
                }
                $url = $trimmedPath;
            } else {
                $cleanRel = ltrim(str_replace('..', '', $trimmedPath), '/');
                $url = "{$gowaBase}/{$cleanRel}";
            }

            $req = Http::timeout(25);
            if ($basicAuth !== '' && str_contains($basicAuth, ':')) {
                [$user, $pass] = explode(':', $basicAuth, 2);
                $req = $req->withBasicAuth($user, $pass);
            }

            $resp = $req->get($url);
            if (! $resp->successful()) {
                Log::warning('[UmkmPromoWA] Media download failed', ['status' => $resp->status(), 'url' => $url]);

                return null;
            }

            $bytes = $resp->body();
            $len = strlen($bytes);
            if ($len === 0 || $len > self::MAX_VIDEO_BYTES) {
                Log::warning('[UmkmPromoWA] Media size invalid', ['bytes' => $len]);

                return null;
            }

            // 1. Check image first (<= 5 MB)
            if ($len <= self::MAX_IMAGE_BYTES) {
                $info = @getimagesizefromstring($bytes);
                if ($info && isset($info[2])) {
                    $ext = match ($info[2]) {
                        IMAGETYPE_JPEG => 'jpg',
                        IMAGETYPE_PNG => 'png',
                        IMAGETYPE_WEBP => 'webp',
                        default => null,
                    };
                    if ($ext !== null) {
                        $filename = 'umkm/usaha/wa_'.Str::random(24).".{$ext}";
                        Storage::disk('public')->put($filename, $bytes);

                        return ['type' => 'image', 'path' => $filename];
                    }
                }
            }

            // 2. Check MP4/MOV video magic bytes (`ftyp` box at offset 4)
            $isIsoBmff = $len > 12 && substr($bytes, 4, 4) === 'ftyp';
            $contentType = strtolower((string) $resp->header('Content-Type'));
            if ($isIsoBmff || str_contains($contentType, 'video/mp4') || str_contains($contentType, 'video/quicktime')) {
                $videoRel = 'social_videos/umkm/wa_'.Str::random(20).'.mp4';
                Storage::disk('public')->makeDirectory('social_videos/umkm');
                Storage::disk('public')->put($videoRel, $bytes);

                // Extract 1 crisp JPEG frame for Etalase / 1:1 poster automatically
                $thumbRel = null;
                try {
                    $candThumb = 'umkm/usaha/wa_thumb_'.Str::random(20).'.jpg';
                    Storage::disk('public')->makeDirectory('umkm/usaha');
                    $ok = app(UmkmVideoRenderService::class)->extractThumbnailFrame(
                        Storage::disk('public')->path($videoRel),
                        Storage::disk('public')->path($candThumb)
                    );
                    if ($ok) {
                        $thumbRel = $candThumb;
                    }
                } catch (\Throwable $e) {
                    Log::warning('[UmkmPromoWA] Video thumbnail extract skipped', ['error' => $e->getMessage()]);
                }

                return ['type' => 'video', 'path' => $videoRel, 'thumb_path' => $thumbRel];
            }

            Log::warning('[UmkmPromoWA] Media is neither valid image nor MP4/MOV video');

            return null;
        } catch (\Throwable $e) {
            Log::error('[UmkmPromoWA] downloadAndStoreGowaMedia error', ['error' => $e->getMessage()]);

            return null;
        }
    }

    protected function parseNamaAndDesa(string $input): array
    {
        $clean = trim($input);

        // Split by dash, comma, slash, or newline
        $parts = preg_split('/\s*(?:[-–—,\n\/]+)\s*/u', $clean, 2);
        if (count($parts) === 2 && trim($parts[0]) !== '' && trim($parts[1]) !== '') {
            $namaUsaha = trim($parts[0]);
            $desa = trim(preg_replace('/^desa\s+/iu', '', trim($parts[1])));

            return [$namaUsaha, $desa];
        }

        // Try matching known village name from DB inside the sentence (mendukung bentuk tanpa spasi)
        $extracted = app(DesaMatcherService::class)->extractFromQuery($clean);
        if ($extracted['known_desa'] !== null && $extracted['keyword'] !== '') {
            return [$extracted['keyword'], $extracted['known_desa']->nama_desa];
        }
        if ($extracted['outside_desa'] !== null && $extracted['keyword'] !== '') {
            return [$extracted['keyword'], $extracted['outside_desa']];
        }

        return [$clean, ''];
    }

    protected function parseProdukHargaDeskripsi(string $input): array
    {
        $parts = array_values(array_filter(array_map('trim', preg_split('/\s*(?:[-–—\n|]+)\s*/u', trim($input)))));

        if (count($parts) >= 2) {
            $namaProduk = $parts[0];
            $harga = 0;
            $descParts = [];

            foreach (array_slice($parts, 1) as $part) {
                $parsed = $this->extractPrice($part);
                if ($harga === 0.0 || $harga === 0) {
                    if ($parsed !== null) {
                        $harga = $parsed;
                        $leftover = trim(preg_replace('/(?:rp\.?\s*)?\d+(?:[.,]\d+)?\s*(?:rb|ribu|k|jt|juta)?/iu', '', $part));
                        if (mb_strlen($leftover) >= 4) {
                            $descParts[] = $leftover;
                        }

                        continue;
                    }
                }
                $descParts[] = $part;
            }

            return [$namaProduk, $harga, implode('. ', $descParts)];
        }

        // Single-line fallback: try extracting price anywhere inside
        $harga = $this->extractPrice($input) ?? 0;
        $namaProduk = trim(preg_replace('/(?:rp\.?\s*)?\d+(?:[.,]\d+)?\s*(?:rb|ribu|k|jt|juta)?/iu', '', $input));
        $namaProduk = trim($namaProduk, ' -–—,.');

        return [$namaProduk !== '' ? $namaProduk : trim($input), $harga, ''];
    }

    protected function extractPrice(string $text): ?float
    {
        if (preg_match('/(?:rp\.?\s*)?(\d+(?:[.,]\d+)?)\s*(rb|ribu|k|jt|juta)\b/iu', $text, $m)) {
            $num = (float) str_replace(',', '.', str_replace('.', '', (string) $m[1]));
            // Handle decimal like 1.5jt or 12.5rb
            if (preg_match('/^\d+[.,]\d{1,2}$/', $m[1])) {
                $num = (float) str_replace(',', '.', $m[1]);
            }
            $unit = strtolower($m[2]);
            $mult = in_array($unit, ['jt', 'juta'], true) ? 1000000 : 1000;

            return $num * $mult;
        }

        if (preg_match('/(?:rp\.?\s*)?(\d{1,3}(?:[.,]\d{3})+|\d{4,})\b/iu', $text, $m)) {
            $digits = preg_replace('/[^0-9]/', '', $m[1]);

            return $digits !== '' ? (float) $digits : null;
        }

        // Indonesian word-based prices (e.g. "Seribu Rupiah", "dua ribu", "lima belas ribu", "lima ratus")
        $wordMap = [
            'seratus ribu' => 100000,
            'lima puluh ribu' => 50000,
            'empat puluh ribu' => 40000,
            'tiga puluh ribu' => 30000,
            'dua puluh lima ribu' => 25000,
            'dua puluh ribu' => 20000,
            'lima belas ribu' => 15000,
            'dua belas ribu' => 12000,
            'sepuluh ribu' => 10000,
            'sembilan ribu' => 9000,
            'delapan ribu' => 8000,
            'tujuh ribu' => 7000,
            'enam ribu' => 6000,
            'lima ribu' => 5000,
            'empat ribu' => 4000,
            'tiga ribu' => 3000,
            'dua ribu lima ratus' => 2500,
            'dua ribu' => 2000,
            'seribu lima ratus' => 1500,
            'seribu' => 1000,
            'lima ratus' => 500,
        ];
        $lower = mb_strtolower($text);
        foreach ($wordMap as $phrase => $val) {
            if (preg_match('/\b'.preg_quote($phrase, '/').'\b/iu', $lower)) {
                return (float) $val;
            }
        }

        return null;
    }

    protected function detectCategory(string $text): string
    {
        $lower = strtolower($text);
        foreach (Umkm::getStandardCategories() as $cat) {
            foreach ($cat['keywords'] ?? [] as $kw) {
                if (str_contains($lower, strtolower($kw))) {
                    return $cat['name'];
                }
            }
        }

        if (preg_match('/cangkarok|kerupuk|kripik|madu|kue|roti|kopi|sambal|es\s|nasi|gorengan|lontong|soto|ayam|ikan|peyek|jamu|cemilan|camilan|jajanan|snack|gurih|renyah|pedas|rengginang|opak|tape|bakso|seblak|dimsum|minuman|makanan/iu', $lower)) {
            return 'Kuliner';
        }

        return 'Lainnya';
    }

    protected function findUmkmByPhone(string $phone): ?Umkm
    {
        $clean = preg_replace('/[^0-9]/', '', $phone);
        if (strlen($clean) < 9) {
            return null;
        }
        $suffix = substr($clean, -10);

        return Umkm::whereIn('status', [Umkm::STATUS_AKTIF, Umkm::STATUS_PENDING])
            ->orderByDesc('created_at')
            ->get()
            ->first(function ($row) use ($suffix) {
                $digits = preg_replace('/[^0-9]/', '', (string) $row->no_wa);

                return strlen($digits) >= 9 && substr($digits, -10) === $suffix;
            });
    }

    protected function resolveOwnerName(string $phone): string
    {
        $clean = preg_replace('/[^0-9]/', '', $phone);
        $name = AiMemory::where('phone_number', $clean)->value('user_name');

        return (! empty($name) && strtolower($name) !== 'belum diketahui')
            ? trim($name)
            : 'Pemilik Usaha';
    }

    protected function getPublicUrl(): string
    {
        $profile = appProfile();
        if ($profile && ! empty($profile->public_url)) {
            return rtrim($profile->public_url, '/');
        }

        return rtrim((string) config('app.url'), '/');
    }
}

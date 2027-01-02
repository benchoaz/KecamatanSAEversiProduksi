<?php

namespace App\Services\WhatsApp;

use App\Models\WhatsappSession;
use App\Services\FaqSearchService;

class StateHandler
{
    protected IntentHandler $intentHandler;

    protected ComplaintHandler $complaintHandler;

    protected OwnerHandler $ownerHandler;

    protected StatusHandler $statusHandler;

    protected SyaratHandler $syaratHandler;

    protected UmkmHandler $umkmHandler;

    protected JasaHandler $jasaHandler;

    public function __construct(
        IntentHandler $intentHandler,
        ComplaintHandler $complaintHandler,
        OwnerHandler $ownerHandler,
        StatusHandler $statusHandler,
        SyaratHandler $syaratHandler,
        UmkmHandler $umkmHandler,
        JasaHandler $jasaHandler
    ) {
        $this->intentHandler = $intentHandler;
        $this->complaintHandler = $complaintHandler;
        $this->ownerHandler = $ownerHandler;
        $this->statusHandler = $statusHandler;
        $this->syaratHandler = $syaratHandler;
        $this->umkmHandler = $umkmHandler;
        $this->jasaHandler = $jasaHandler;
    }

    /**
     * Handle message based on current session state
     */
    public function handle(WhatsappSession $session, string $message, ?string $mediaPath = null, bool $hasMedia = false): array
    {
        // Trusted admin confirmation / PIN states MUST take priority before 6-digit PIN status override
        if (in_array($session->state, [
            TrustedCommandHandler::STATE_CONFIRM_ACTION,
            TrustedCommandHandler::STATE_CONFIRM_PIN,
        ], true)) {
            return app(TrustedCommandHandler::class)->handleSessionState($session, $message);
        }

        $messageLower = strtolower(trim($message));

        // Acute life/safety emergencies ALWAYS break out of ANY guided flow immediately
        if (preg_match('/\b(kebakaran|ambulans|ambulance|kecelakaan|darurat|polisi|maling|rampok|begal|melahirkan|pingsan|sekarat)\b/u', $messageLower)) {
            $session->clear();

            return $this->intentHandler->handle($session->phone, $message);
        }

        // Guided UMKM Promotion Registration states MUST bypass keyword overrides (descriptions may contain "produk"/"umkm")
        if (UmkmPromoRegistrationHandler::isPromoState($session->state)) {
            return app(UmkmPromoRegistrationHandler::class)->handleState($session, $message, $mediaPath, $hasMedia);
        }

        // Guided Jasa Registration & UU PDP deletion states MUST also bypass keyword overrides
        if (JasaRegistrationBotHandler::isJasaState($session->state)) {
            return app(JasaRegistrationBotHandler::class)->handleState($session, $message, $mediaPath, $hasMedia);
        }

        // Direct WhatsApp Complaint desa, content & confirm steps MUST bypass topic-switch (text may contain "desa", "ktp", "banjir", etc.)
        if ($session->state === ComplaintHandler::STATE_DESA) {
            return $this->complaintHandler->handleDesa($session, $message);
        }
        if ($session->state === ComplaintHandler::STATE_CONTENT) {
            return $this->complaintHandler->handleContent($session, $message, $mediaPath, $hasMedia);
        }
        if ($session->state === ComplaintHandler::STATE_CONFIRM) {
            return $this->complaintHandler->handleConfirm($session, $message, $mediaPath, $hasMedia);
        }

        // 1. GLOBAL COMMANDS (always reset state & return cleanly)
        if (in_array($messageLower, ['menu', 'daftar menu', 'lihat menu', 'tampilkan menu', 'kembali', '0', 'halo', 'hai', 'assalamualaikum'], true)) {
            \Log::info('StateHandler Global Command Triggered', ['state' => $session->state, 'message' => $messageLower]);

            if ($messageLower === '0' || $messageLower === 'kembali') {
                $message = 'menu';
            }

            $session->clear();

            return $this->intentHandler->handle($session->phone, $message);
        }

        // 1b. HYBRID CANCEL DETECTION (local multi-language fast-path + contextual AI)
        if (app(CancelIntentDetector::class)->isCancel($message, "Sub-menu {$session->state}", [
            'has_media' => $hasMedia || ($mediaPath !== null && trim($mediaPath) !== ''),
        ])) {
            \Log::info('StateHandler Cancel Intent Triggered', ['state' => $session->state, 'message' => mb_substr($messageLower, 0, 80)]);

            $session->clear();

            return [
                'success' => true,
                'intent' => 'cancel',
                'reply' => "Baik, permintaan Anda telah dibatalkan.\n\nKetik *MENU* atau *0* untuk kembali ke Menu Utama.",
                'state_update' => null,
            ];
        }

        // 2. SHORT NUMBERS MATCHING ACTIVE SUB-MENU STATE (checked BEFORE topic-switch)
        if ($this->matchesActiveStateNumber($session->state, $messageLower)) {
            return match ($session->state) {
                'KK_SUBMENU' => $this->intentHandler->handleKkSubmenu($session->phone, $messageLower),
                'ADM_SUBMENU', 'MENU_ADMIN' => $this->handleMenuAdmin($session, $messageLower),
                'MAIN_MENU' => $this->intentHandler->handle($session->phone, $message),
                'MENU_EKONOMI' => $this->handleMenuEkonomi($session, $messageLower),
                OwnerHandler::STATE_OWNER_MENU => $this->ownerHandler->handleMenuChoice($session, $message),
                'WAITING_COMPLAINT_NAME' => $this->complaintHandler->handleName($session, $message),
                'WAITING_COMPLAINT_CATEGORY' => $this->complaintHandler->handleCategory($session, $message),
                default => $this->intentHandler->handle($session->phone, $message),
            };
        }

        // 3. TOPIC SWITCH: Clear intent for ANOTHER service breaks out of ANY active state
        $switchedTopic = $this->detectTopicSwitch($messageLower, $session->state);
        if ($switchedTopic !== null) {
            \Log::info('StateHandler Topic Switch Triggered', [
                'from_state' => $session->state,
                'to_topic' => $switchedTopic,
                'message_preview' => mb_substr($messageLower, 0, 60),
            ]);

            $session->clear();

            // Standalone jasa keyword (e.g. "ojek" from menu 4 Pengaduan) -> search Jasa directly
            if ($switchedTopic === 'jasa_keyword') {
                return $this->jasaHandler->search($message, $session->phone);
            }

            return $this->intentHandler->handle($session->phone, $message);
        }

        // 4. HANDLE WITHIN ACTIVE MODE (with empty-search topic-switch fallback for Jasa & UMKM)
        if (str_starts_with((string) $session->state, 'NAV_PATH:')) {
            return $this->intentHandler->handle($session->phone, $message);
        }

        if ($session->state === 'MENU_JASA') {
            $jasaRes = $this->jasaHandler->search($message, $session->phone);
            if (! empty($jasaRes['not_found'])) {
                $fallback = $this->tryCrossTopicFallback($session, $message, 'MENU_JASA');
                if ($fallback !== null) {
                    return $fallback;
                }
            }

            return $jasaRes;
        }

        if ($session->state === 'WAITING_UMKM_SEARCH') {
            $umkmRes = $this->umkmHandler->search($message);
            if (! empty($umkmRes['not_found'])) {
                $fallback = $this->tryCrossTopicFallback($session, $message, 'WAITING_UMKM_SEARCH');
                if ($fallback !== null) {
                    return $fallback;
                }
            }

            return $umkmRes;
        }

        return match ($session->state) {
            'KK_SUBMENU' => $this->intentHandler->handleKkSubmenu($session->phone, $message),
            'ADM_SUBMENU', 'MENU_ADMIN' => $this->handleMenuAdmin($session, $messageLower),
            'MAIN_MENU' => $this->intentHandler->handle($session->phone, $message),
            'MENU_EKONOMI' => $this->handleMenuEkonomi($session, $messageLower),
            OwnerHandler::STATE_OWNER_MENU => $this->ownerHandler->handleMenuChoice($session, $message),
            // Direct WhatsApp complaint flow (Name -> Desa -> Content -> Confirm + optional photo)
            ComplaintHandler::STATE_NAME => $this->complaintHandler->handleName($session, $message),
            ComplaintHandler::STATE_DESA => $this->complaintHandler->handleDesa($session, $message),
            ComplaintHandler::STATE_CONTENT => $this->complaintHandler->handleContent($session, $message, $mediaPath, $hasMedia),
            ComplaintHandler::STATE_CONFIRM => $this->complaintHandler->handleConfirm($session, $message, $mediaPath, $hasMedia),
            'WAITING_COMPLAINT_WA' => $this->complaintHandler->handleWhatsApp($session, $message),
            'WAITING_COMPLAINT_CATEGORY' => $this->complaintHandler->handleCategory($session, $message),
            'WAITING_STATUS_PIN' => $this->statusHandler->handle($session->phone, $message),
            default => [
                'success' => true,
                'intent' => 'state_expired',
                'reply' => 'Sesi Anda telah berakhir. Ketik *MENU* untuk memulai lagi.',
                'state_update' => null,
            ],
        };
    }

    /**
     * Check whether input is a short numeric/word choice intended for the current state.
     */
    protected function matchesActiveStateNumber(?string $state, string $messageLower): bool
    {
        if (in_array($state, ['KK_SUBMENU', 'ADM_SUBMENU', 'MENU_ADMIN', 'MENU_EKONOMI', 'WAITING_COMPLAINT_CATEGORY', OwnerHandler::STATE_OWNER_MENU], true)) {
            return $this->isSelection($messageLower, '1')
                || $this->isSelection($messageLower, '2')
                || $this->isSelection($messageLower, '3');
        }

        if ($state === 'WAITING_COMPLAINT_NAME') {
            return $this->isSelection($messageLower, '1')
                || $this->isSelection($messageLower, '2');
        }

        if ($state === 'MAIN_MENU') {
            return (bool) preg_match('/^[1-9]$/', $messageLower)
                || in_array($messageLower, ['satu', 'dua', 'tiga', 'empat', 'lima'], true);
        }

        return false;
    }

    /**
     * Detect a clear intent belonging to a DIFFERENT service/topic so the user is never trapped.
     */
    protected function detectTopicSwitch(string $messageLower, ?string $currentState): ?string
    {
        // Always allow emergency keywords to break out of ANY state
        if (preg_match('/\b(kebakaran|ambulans|ambulance|kecelakaan|darurat|polisi|maling|rampok|begal|korupsi|pungli|melahirkan|pingsan)\b/u', $messageLower)) {
            return 'emergency';
        }

        // Direct tracking codes (6 digits or 8-char alphanumeric with digit)
        if (
            preg_match('/^[0-9]{6}$/', $messageLower)
            || (strlen($messageLower) === 8 && preg_match('/^[a-z0-9]{8}$/', $messageLower) && preg_match('/[0-9]/', $messageLower))
        ) {
            return 'status_code';
        }

        // Explicit prefix commands across all modes
        $isAdminIntent = (bool) preg_match(
            '/\b(kk\s+baru|kartu\s+keluarga|buat\s+kk|urus\s+kk|pecah\s+kk|ganti\s+kk|kk\s+hilang|kk\s+rusak|buat\s+ktp|urus\s+ktp|ktp\s+baru|ktp\s+hilang|ktp\s+rusak|ktp\s+online|e-?ktp|akta\s+lahir|akta\s+kelahiran|akta\s+kematian|akta\s+nikah|buat\s+akta|urus\s+akta|kia|sktm|domisili|surat\s+pindah|skpwni|skdwni|pengantar\s+nikah|syarat|persyaratan|cek\s+status|status\s+berkas|lacak|lupa\s+pin)\b/u',
            $messageLower
        ) || str_starts_with($messageLower, 'syarat')
          || str_starts_with($messageLower, 'cek')
          || str_starts_with($messageLower, 'status')
          || str_starts_with($messageLower, 'lacak')
          || str_starts_with($messageLower, 'lupa');

        $isRegistrationIntent = (bool) preg_match(
            '/\b(daftar\s+promosi|mau\s+promosi|ingin\s+promosi|daftar\s+umkm|daftar\s+jasa|mau\s+daftar\s+jasa|hapus\s+jasa|nonaktif\s+jasa)\b/u',
            $messageLower
        );

        $isComplaintIntent = str_starts_with($messageLower, 'pengaduan')
            || str_starts_with($messageLower, 'lapor')
            || str_starts_with($messageLower, 'aduan')
            || (bool) preg_match('/\b(mau\s+lapor|mau\s+mengadu|ingin\s+mengadu|ingin\s+lapor|buat\s+pengaduan)\b/u', $messageLower);

        $isUmkmIntent = str_starts_with($messageLower, 'umkm')
            || str_starts_with($messageLower, 'produk')
            || str_starts_with($messageLower, 'etalase');

        $isJasaPrefix = str_starts_with($messageLower, 'jasa');
        $isJasaKeyword = (bool) preg_match(
            '/^(?:cari\s+)?(?:ojek|tukang(?:\s+\w+)?|service\s+ac|servis\s+ac|servis\s+\w+|montir|pijat|laundry|sopir|supir|driver|jahit|las|art|asisten\s+rumah|buruh\s+tani|kuli)(?:\s+desa\s+[\w\s]+)?$/u',
            $messageLower
        );

        $inAdmin = in_array($currentState, ['KK_SUBMENU', 'ADM_SUBMENU', 'MENU_ADMIN', 'WAITING_STATUS_PIN'], true);
        $inComplaint = in_array($currentState, ['WAITING_COMPLAINT_NAME', 'WAITING_COMPLAINT_WA', 'WAITING_COMPLAINT_CATEGORY'], true);
        $inJasa = ($currentState === 'MENU_JASA');
        $inUmkm = ($currentState === 'WAITING_UMKM_SEARCH');

        // Owner quick holiday toggle outside complaint/search names
        if (! $inComplaint && in_array($messageLower, ['libur', 'buka'], true)) {
            return 'owner_toggle';
        }

        if ($isRegistrationIntent) {
            return 'registration';
        }

        if ($isAdminIntent && ! $inAdmin) {
            return 'admin';
        }
        // Even inside admin sub-menus, switching between e.g. KK/KTP/status/syarat should re-route cleanly
        if ($isAdminIntent && $inAdmin && preg_match('/\b(kk\s+baru|buat\s+kk|urus\s+kk|ktp|akta|kia|sktm|domisili|pindah|cek\s+status|lacak|syarat)\b/u', $messageLower)) {
            return 'admin_switch';
        }

        if ($isComplaintIntent && ! $inComplaint) {
            return 'complaint';
        }

        if ($isUmkmIntent && ! $inUmkm) {
            return 'umkm';
        }

        if (($isJasaPrefix || $isJasaKeyword) && ! $inJasa) {
            return $isJasaPrefix ? 'jasa' : 'jasa_keyword';
        }

        return null;
    }

    /**
     * When an in-mode search (Jasa or UMKM) finds 0 results, check if the text matches another
     * known FAQ/service intent before returning "tidak ditemukan".
     */
    protected function tryCrossTopicFallback(WhatsappSession $session, string $message, string $currentState): ?array
    {
        $lower = strtolower(trim($message));

        // 1. Check clear intent for another topic (already covered in detectTopicSwitch, double-checked here)
        $switch = $this->detectTopicSwitch($lower, $currentState);
        if ($switch !== null) {
            $session->clear();

            return $switch === 'jasa_keyword'
                ? $this->jasaHandler->search($message, $session->phone)
                : $this->intentHandler->handle($session->phone, $message);
        }

        // 2. For multi-word natural questions (3+ words or containing question words),
        //    try FAQ search first, then AI fallback before saying "jasa/umkm tidak ditemukan".
        $wordCount = count(array_filter(preg_split('/\s+/', $lower)));
        $looksLikeQuestion = str_contains($message, '?')
            || (bool) preg_match('/\b(mau|ingin|cara|bagaimana|gimana|kapan|dimana|berapa|jam\s+buka|biaya|gratis|bisa|apa|siapa|kenapa|mengapa|cuaca|camat|bupati)\b/u', $lower);

        if ($wordCount >= 3 || $looksLikeQuestion) {
            if (app(ServiceMemoryMatcher::class)->hasActiveOverrideForText($lower)) {
                $aiRes = app(AiHandler::class)->handle($session->phone, $message, null);
                if ($aiRes !== null) {
                    $session->clear();

                    return $aiRes;
                }
            }

            $faq = app(FaqSearchService::class)->search($lower);
            if (! empty($faq['found'])) {
                $session->clear();

                return $this->syaratHandler->search($lower);
            }

            if ($looksLikeQuestion) {
                $aiRes = app(AiHandler::class)->handle($session->phone, $message, null);
                if ($aiRes !== null) {
                    $session->clear();

                    return $aiRes;
                }
            }
        }

        return null;
    }

    /**
     * Handle Administrasi Sub-menu
     */
    protected function handleMenuAdmin(WhatsappSession $session, string $message): array
    {
        if ($this->isSelection($message, '1')) {
            // Show status check
            return [
                'success' => true,
                'intent' => 'status',
                'reply' => "🏛️ *CEK STATUS BERKAS*\n\n".
                    "Silakan masukkan *Kode Lacak* (6 angka lama atau 8 karakter kode baru) untuk melihat perkembangan berkas Anda.\n\n".
                    "💡 *Tips:* Jika Anda lupa kode lacak, silakan ketik *LUPA*.\n\n".
                    'Ketik *MENU* atau *0* untuk kembali.',
                'state_update' => 'WAITING_STATUS_PIN',
            ];
        }

        if ($this->isSelection($message, '2')) {
            // Show layanan/syarat link
            return $this->intentHandler->getLayananLink();
        }

        if ($this->isSelection($message, '3') || $message === 'menu' || $message === 'kembali' || $message === '0') {
            $session->clear();

            return $this->intentHandler->handle($session->phone, 'menu');
        }

        // Check for lupa pin
        if (
            str_contains($message, 'lupa') ||
            str_contains($message, 'forgot')
        ) {
            return $this->statusHandler->handleForgotPin($session->phone);
        }

        // Jika tidak ada yang cocok, jangan langsung bilang tidak valid.
        // Berikan ke IntentHandler untuk dicek apakah ini pertanyaan AI atau Keyword lain.
        return $this->intentHandler->handle($session->phone, $message);
    }

    /**
     * Handle Ekonomi Sub-menu
     */
    protected function handleMenuEkonomi(WhatsappSession $session, string $message): array
    {
        $baseUrl = (string) (config('services.app_defaults.public_base_url') ?: config('app.url', 'https://localhost'));

        if ($this->isSelection($message, '1')) {
            return $this->umkmHandler->browseFeatured();
        }

        if ($this->isSelection($message, '2')) {
            return [
                'success' => true,
                'intent' => 'jasa_link',
                'reply' => "🔧 *Direktori Jasa & Tenaga Ahli*\n\n".
                    "Temukan tukang, tenaga harian, dan penyedia jasa:\n".
                    "{$baseUrl}/ekonomi?tab=jasa\n\n".
                    'Ketik *MENU* atau *0* untuk kembali.',
                'state_update' => null,
            ];
        }

        if ($this->isSelection($message, '3') || $message === 'menu' || $message === 'kembali') {
            $session->clear();

            return $this->intentHandler->handle($session->phone, 'menu');
        }

        // Jika tidak ada yang cocok, jangan langsung bilang tidak valid.
        // Berikan ke IntentHandler untuk dicek apakah ini pertanyaan AI atau Keyword lain.
        return $this->intentHandler->handle($session->phone, $message);
    }

    /**
     * Map basic numeric strings to technical emojis often sent by WA
     */
    protected function isSelection(string $message, string $number): bool
    {
        $clean = strtolower(trim($message));
        $wordMap = [
            'satu' => '1',
            'dua' => '2',
            'tiga' => '3',
            'empat' => '4',
            'lima' => '5',
        ];
        if (isset($wordMap[$clean])) {
            return $wordMap[$clean] === $number;
        }

        return $clean === $number;
    }
}

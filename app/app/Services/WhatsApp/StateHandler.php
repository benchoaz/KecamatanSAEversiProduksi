<?php

namespace App\Services\WhatsApp;

use App\Models\WhatsappSession;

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

        // Guided UMKM Promotion Registration states MUST bypass keyword overrides (descriptions may contain "produk"/"umkm")
        if (UmkmPromoRegistrationHandler::isPromoState($session->state)) {
            return app(UmkmPromoRegistrationHandler::class)->handleState($session, $message, $mediaPath, $hasMedia);
        }

        // Guided Jasa Registration & UU PDP deletion states MUST also bypass keyword overrides
        if (JasaRegistrationBotHandler::isJasaState($session->state)) {
            return app(JasaRegistrationBotHandler::class)->handleState($session, $message, $mediaPath, $hasMedia);
        }

        $messageLower = strtolower(trim($message));

        // Global commands & Keyword Overrides (prevents getting trapped in MENU_JASA / WAITING_UMKM_SEARCH)
        if (
            in_array($messageLower, ['menu', 'kembali', '0', 'batal', 'stop', 'halo', 'hai', 'assalamualaikum'], true) ||
            str_starts_with($messageLower, 'syarat') ||
            str_starts_with($messageLower, 'umkm') ||
            str_starts_with($messageLower, 'produk') ||
            str_starts_with($messageLower, 'etalase') ||
            str_starts_with($messageLower, 'jasa') ||
            str_starts_with($messageLower, 'pengaduan') ||
            str_starts_with($messageLower, 'lapor') ||
            str_starts_with($messageLower, 'aduan') ||
            str_starts_with($messageLower, 'cek') ||
            str_starts_with($messageLower, 'status') ||
            str_starts_with($messageLower, 'lacak') ||
            str_starts_with($messageLower, 'lupa') ||
            preg_match('/^[0-9]{6}$/', $messageLower) ||
            (strlen($messageLower) === 8 && preg_match('/^[a-z0-9]{8}$/', $messageLower) && preg_match('/[0-9]/', $messageLower))
        ) {
            \Log::info('StateHandler Keyword Override Triggered', ['message' => $message]);

            // If it's a numeric override for "Back" (0) or "KEMBALI", ensure we go to menu
            if ($messageLower === '0' || $messageLower === 'kembali') {
                $message = 'menu';
            }

            $session->clear();

            return $this->intentHandler->handle($session->phone, $message);
        }

        return match ($session->state) {
            'KK_SUBMENU' => $this->intentHandler->handleKkSubmenu($session->phone, $messageLower),
            'ADM_SUBMENU', 'MENU_ADMIN' => $this->handleMenuAdmin($session, $messageLower),
            'MAIN_MENU' => $this->intentHandler->handle($session->phone, $message),
            'MENU_EKONOMI' => $this->handleMenuEkonomi($session, $messageLower),
            'MENU_JASA' => $this->jasaHandler->search($message, $session->phone),
            'WAITING_UMKM_SEARCH' => $this->umkmHandler->search($message),
            // New simplified complaint flow - form link
            'WAITING_COMPLAINT_NAME' => $this->complaintHandler->handleName($session, $message),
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
        $baseUrl = env('PUBLIC_BASE_URL', config('app.url', 'https://localhost'));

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
                    'Ketik *MENU* untuk kembali.',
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

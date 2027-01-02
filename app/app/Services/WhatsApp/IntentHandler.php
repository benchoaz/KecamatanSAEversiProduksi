<?php

namespace App\Services\WhatsApp;

use App\Models\AiMemory;
use App\Models\WhatsappSession;
use App\Services\FaqSearchService;

class IntentHandler
{
    protected StatusHandler $statusHandler;

    protected SyaratHandler $syaratHandler;

    protected UmkmHandler $umkmHandler;

    protected JasaHandler $jasaHandler;

    protected ComplaintHandler $complaintHandler;

    protected OwnerHandler $ownerHandler;

    protected FaqSearchService $faqSearchService;

    protected AiHandler $aiHandler;

    public function __construct(
        StatusHandler $statusHandler,
        SyaratHandler $syaratHandler,
        UmkmHandler $umkmHandler,
        JasaHandler $jasaHandler,
        ComplaintHandler $complaintHandler,
        OwnerHandler $ownerHandler,
        FaqSearchService $faqSearchService,
        AiHandler $aiHandler
    ) {
        $this->statusHandler = $statusHandler;
        $this->syaratHandler = $syaratHandler;
        $this->umkmHandler = $umkmHandler;
        $this->jasaHandler = $jasaHandler;
        $this->complaintHandler = $complaintHandler;
        $this->ownerHandler = $ownerHandler;
        $this->faqSearchService = $faqSearchService;
        $this->aiHandler = $aiHandler;
    }

    /**
     * Handle incoming message and detect intent
     */
    public function handle(string $phone, string $message): array
    {
        $messageLower = strtolower(trim($message));
        $phone = $this->normalizePhone($phone);

        $session = WhatsappSession::where('phone', $phone)->first();
        $state = $session ? $session->state : null;

        // 0. TRUSTED NUMBER COMMANDS & NATURAL MEMORY UPDATES (HIGHEST PRIORITY FOR VERIFIED ADMINS)
        $trustedSession = $session ?? WhatsappSession::getOrCreate($phone);
        $trustedResponse = app(TrustedCommandHandler::class)->tryHandle($phone, $message, $trustedSession);
        if ($trustedResponse !== null) {
            return $trustedResponse;
        }

        // 0b. OPERATOR LAYANAN DESA (OLD) & CITIZEN ANTI-CATUT COMMANDS (MUST RUN BEFORE GLOBAL 'batal')
        $oldResponse = app(DesaConfirmationBotHandler::class)->tryHandle($phone, $message);
        if ($oldResponse !== null) {
            return $oldResponse;
        }

        // 1. GLOBAL KEYWORDS: Reset to main menu or cancel (HIGHEST PRIORITY)
        if (app(CancelIntentDetector::class)->isCancel($message, 'Menu utama WhatsApp', ['use_ai' => false])) {
            if ($session) {
                $session->clear();
            }

            return [
                'success' => true,
                'intent' => 'cancel',
                'reply' => "Baik, permintaan Anda telah dibatalkan.\n\nKetik *MENU* atau *0* untuk kembali ke Menu Utama.",
                'state_update' => null,
            ];
        }

        if ($this->matchesIntent($messageLower, ['menu', 'daftar menu', 'lihat menu', 'tampilkan menu', 'help', 'bantuan', '0'])) {
            return $this->getMainMenu($phone);
        }

        // 1b. DETERMINISTIC HUMAN HANDOFF / HUBUNGI PETUGAS (office-hours aware + 24/7 PENGADUAN)
        if ($this->matchesIntent($messageLower, [
            'petugas', 'hubungi petugas', 'chat petugas', 'bicara dengan petugas', 'bicara petugas',
            'admin', 'hubungi admin', 'chat admin', 'cs', 'customer service', 'operator', 'jam kerja', 'jam layanan', 'jam buka',
        ]) || preg_match('/\b(hubungi|bicara|ngomong|ngobrol|chat|tanya|ketemu|sambung(?:kan)?)\s+(?:ke\s+|dengan\s+|sama\s+)?(?:petugas|admin|operator|cs|orang)\b/u', $messageLower)) {
            return $this->handleHumanHandoffResponse();
        }

        // 2. GREETINGS: Warm response for hello/hi
        $greetings = ['halo', 'hai', 'hallo', 'pagi', 'siang', 'sore', 'malam', 'assalamualaikum', 'salam', 'tes', 'test', 'oi'];
        if ($this->matchesIntent($messageLower, $greetings)) {
            // Give it to AI for a warm personalized greeting if AI is active
            $aiResponse = $this->aiHandler->handle($phone, $message);
            if ($aiResponse) {
                return $aiResponse;
            }

            // Manual warm fallback if AI is off / quota exhausted
            return [
                'success' => true,
                'intent' => 'greeting',
                'reply' => '👋 *Halo Bapak/Ibu, selamat datang di layanan digital '.$this->getRegionName()."*.\n\n".
                    "Silakan ketik *MENU* untuk melihat daftar layanan utama yang tersedia.\n\n".
                    "Anda juga bisa langsung mengetik kebutuhan Anda, misalnya:\n".
                    "• *syarat KTP* atau *syarat KK*\n".
                    "• *cek status* untuk melacak berkas\n\n".
                    'Terima kasih! 😊',
                'state_update' => null,
            ];
        }

        // 3. EMERGENCY DETECTOR: Handle emergency keywords FIRST (CONTAIN matching for safety)
        // Must run BEFORE aiPriorityKeywords so "lapor kebakaran" / "lapor maling" always get instant emergency numbers
        $emergencyKeywords = [
            'kebakaran', 'rumah terbakar', 'pasar terbakar', 'ada api', 'pemadam', 'damkar', 'bom',
            'ambulance', 'ambulans', 'kecelakaan', 'darurat', 'pingsan', 'sekarat', 'kritis',
            'polisi', 'maling', 'rampok', 'begal', 'bunuh', 'kriminal',
            'korupsi', 'pungli', 'penyelewengan',
            'hamil', 'melahirkan', 'persalinan', 'kontraksi',
        ];
        if ($this->containsIntent($messageLower, $emergencyKeywords)) {
            return $this->handleEmergencyResponse($messageLower);
        }

        // 4. DIRECT COMPLAINT INTENT vs AI-PRIORITY KEYWORDS
        // Catch natural abbreviations & casual phrasing: "sy mo mengadu", "sya mau lapor", "mw ngadu pak", "pengen lapor"
        if (preg_match('/^(?:(?:saya|sy|sya|aku|ak|kulo|kaula)\s+)?(?:(?:mau|mo|mw|ingin|pengen|pingin|pgn|buat|bikin|ajukan|kirim|sampaikan)\s+)?(?:pengaduan|lapor|melapor|mengadu|ngadu|aduan)(?:\s+(?:warga|masyarakat|kecamatan|pak|bu|mas|mbak|min|dong|ya|nih|di\s+sini))*[\!\.\?]*$/iu', trim($message))) {
            return $this->complaintHandler->initiate($phone);
        }

        // Direct to AI for longer curhat / complaint inquiries
        // Exclude 'umkm'/'produk'/'ekonomi' and 'jasa' so UmkmHandler & JasaHandler handle real DB searches!
        $aiPriorityKeywords = [
            'laporan', 'mengadu', 'curhat', 'aduan', 'lapor',
        ];
        if ($this->containsIntent($messageLower, $aiPriorityKeywords)) {
            $aiResponse = $this->aiHandler->handle($phone, $message);
            if ($aiResponse) {
                return $aiResponse;
            }
        }

        // 4. STATE NAVIGATION: Handle Nested Menus & Sub-Menus (HIGHER PRIORITY THAN ROOT)
        if ($state && str_starts_with($state, 'NAV_PATH:')) {
            $path = str_replace('NAV_PATH:', '', $state);

            return $this->handleMenuNavigation($phone, $message, $path);
        }

        if ($session && $session->state === 'KK_SUBMENU') {
            return $this->handleKkSubmenu($phone, $message);
        }

        // --- NEW: Prioritize Submenu States over Root Numbers ---
        if ($session && $session->state === 'ADM_SUBMENU') {
            if ($this->isSelection($messageLower, '1') || $messageLower === 'status' || $messageLower === 'cek status') {
                return $this->statusHandler->handle($phone, 'STATUS');
            }
            if ($this->isSelection($messageLower, '2') || $messageLower === 'syarat') {
                return $this->getLayananLink();
            }
            if ($this->isSelection($messageLower, '3') || $messageLower === 'menu' || $messageLower === 'kembali') {
                return $this->getMainMenu($phone);
            }
        }

        if ($session && $session->state === 'MENU_ADMIN') {
            if ($this->isSelection($messageLower, '1')) {
                return $this->syaratHandler->search('');
            }
            if ($this->isSelection($messageLower, '2')) {
                return $this->statusHandler->handle($phone, null);
            }
            if ($this->isSelection($messageLower, '3')) {
                return $this->complaintHandler->initiate($phone, 'pelayanan');
            }
        }

        // 5. ROOT MENU NAVIGATION (Only if state is MAIN_MENU)
        if ($state === 'MAIN_MENU') {
            $activeMenu = $this->getActiveMenuMapping();
            foreach ($activeMenu as $number => $item) {
                if ($this->isSelection($messageLower, (string) $number)) {
                    // If this is a submenu, enter it using ORIGINAL index (safe when items above are disabled)
                    if (($item['action'] ?? '') === 'submenu') {
                        $origIdx = $item['_original_index'] ?? ($number - 1);

                        return $this->enterSubmenu($phone, (string) $origIdx, $item);
                    }

                    // Otherwise execute the direct action
                    return $this->executeMenuAction($item['action'] ?? 'custom', $phone, $item);
                }
            }
        }

        // 5b. DETERMINISTIC KK BARU SUB-MENU (avoids leaving MAIN_MENU stale & losing "2" choice to AI)
        // If an active global AI memory overrides KK / all services (e.g. maintenance), let AI answer first.
        if (preg_match('/\b(?:kk\s+baru|kartu\s+keluarga\s+baru|urus\s+kk|buat\s+kk|pembuatan\s+kk|daftar\s+kk)\b/iu', $messageLower)) {
            if ($this->hasActiveServiceMemoryForMessage($messageLower)) {
                $aiResponse = $this->aiHandler->handle($phone, $message, $state);
                if ($aiResponse) {
                    return $aiResponse;
                }
            }

            return $this->getKkBaruSubmenu($phone);
        }

        // 5c. BARE NUMBER / WORD CHOICE WITHOUT ACTIVE MENU STATE
        // Show Main Menu directly so the citizen can immediately pick without an extra "MENU" round-trip.
        if (empty($state) && $this->parseBareChoiceNumber($messageLower) !== null) {
            $mainMenu = $this->getMainMenu($phone);

            return [
                'success' => true,
                'intent' => 'ambiguous_number_choice',
                'reply' => "Sepertinya sesi menu sebelumnya sudah berakhir. Berikut daftar layanan kami — silakan balas angkanya langsung:\n\n".($mainMenu['reply'] ?? ''),
                'state_update' => 'MAIN_MENU',
            ];
        }

        // --- KEYWORD FALLBACKS ---

        // Direct or embedded tracking code check ("8F3K9A12", "123456", or "cek berkas kode 8F3K9A12 pak")
        $embeddedCode = $this->statusHandler->extractTrackingCode($message);
        if (
            $embeddedCode !== null
            && (
                preg_match('/^(?:#|LAPOR-)?[A-Za-z0-9\-]{6,36}$/', trim($message))
                || preg_match('/\b(status|cek|lacak|berkas|pin|kode)\b/iu', $messageLower)
            )
        ) {
            return $this->statusHandler->handle($phone, $embeddedCode);
        }

        // Status check intent
        if ($this->matchesIntent($messageLower, ['status', 'cek', 'lacak'])) {
            $query = trim(str_replace(['status', 'cek', 'lacak'], '', $messageLower));

            return $this->statusHandler->handle($phone, $query ?: null);
        }

        // LUPA PIN (Forgot PIN) intent
        if ($this->matchesIntent($messageLower, ['lupa pin', 'lupin', 'forgot pin', 'lupa', 'forget'])) {
            return $this->statusHandler->handleForgotPin($phone);
        }

        // SYARAT (requirements) intent - with AI backup for typos, regional languages & nuanced sub-cases
        if (
            str_starts_with($messageLower, 'syarat') ||
            str_starts_with($messageLower, 'buat') ||
            $this->matchesIntent($messageLower, ['persyaratan', 'ketentuan'])
        ) {
            // Extract query - remove "syarat" or "buat" prefix
            $query = str_replace(['syarat', 'persyaratan', 'ketentuan', 'buat'], '', $messageLower);
            $query = trim($query);

            // If just "syarat" or "buat" without query, show link to layanan page
            if (empty($query) || strlen($query) < 2) {
                return $this->getLayananLink();
            }

            // If an active global AI memory overrides this service (e.g. maintenance / blanko kosong), let AI answer first
            if ($this->hasActiveServiceMemoryForMessage($messageLower)) {
                $aiResponse = $this->aiHandler->handle($phone, $message, $state);
                if ($aiResponse) {
                    return $aiResponse;
                }
            }

            $syaratRes = $this->syaratHandler->search($query);
            $queryWords = count(preg_split('/\s+/u', $query) ?: []);

            // Backup to AiHandler when FAQ lookup fails (typo/regional dialect) or returns multiple ambiguous topics on a natural question
            if (
                ($syaratRes['intent'] ?? '') === 'syarat_not_found'
                || (($syaratRes['intent'] ?? '') === 'syarat_suggestions' && ($queryWords >= 3 || str_contains($message, '?')))
            ) {
                $aiResponse = $this->aiHandler->handle($phone, $message, $state);
                if ($aiResponse !== null) {
                    return $aiResponse;
                }
            }

            return $syaratRes;
        }

        // Guided Jasa / Service Provider Registration & Removal (UU PDP) via WhatsApp
        // Check BEFORE UMKM promo regex so "saya mau promosi servis AC" routes to Jasa, not UMKM Produk!
        if (preg_match('/(?:hapus|nonaktif(?:kan)?|cabut)\s+jasa|^hapus\s+jasa$/iu', trim($message))) {
            return app(JasaRegistrationBotHandler::class)->initiateDelete(
                $phone,
                $session ?? WhatsappSession::getOrCreate($phone)
            );
        }
        if (
            preg_match('/(?:daftar|mau|ingin|ikut|ajukan|buat)\s+jasa|^daftar\s+jasa$/iu', trim($message))
            || (
                preg_match('/\b(?:daftar|mau|ingin|ikut|titip|pasang|ajukan|buat|promosi|promo|iklan)\b/iu', trim($message))
                && preg_match('/\b(?:tukang|servis|service|ojek|sopir|supir|driver|pijat|laundry|jahit|montir|las|art|asisten\s+rumah|buruh|kuli|jasa)\b/iu', trim($message))
            )
        ) {
            return app(JasaRegistrationBotHandler::class)->initiate(
                $phone,
                $session ?? WhatsappSession::getOrCreate($phone)
            );
        }

        // Guided UMKM Promotion Registration via WhatsApp (before search & AI fallback)
        if (preg_match('/(?:daftar|mau|ingin|ikut|titip|pasang|ajukan|buat)\s+(?:promosi|promo|iklan|umkm)|^promosi(?:\s+(?:produk|umkm|usaha))?$|^daftar\s+umkm$/iu', trim($message))) {
            return app(UmkmPromoRegistrationHandler::class)->initiate(
                $phone,
                $session ?? WhatsappSession::getOrCreate($phone)
            );
        }

        // UMK search intent - interactive featured list when no query, unified DB search when query given
        if (preg_match('/^(umkm|umk|produk|etalase)(?:\s+(.*))?$/iu', trim($message), $umkmMatch)) {
            $query = trim((string) ($umkmMatch[2] ?? ''));
            if ($query === '' || strlen($query) < 2) {
                return $this->umkmHandler->browseFeatured();
            }

            return $this->umkmHandler->search($query);
        }

        // JASA search intent
        if (str_starts_with($messageLower, 'jasa')) {
            $query = trim(substr($message, 4));

            return $this->jasaHandler->search($query, $phone);
        }

        // LOKER keyword
        if ($this->matchesIntent($messageLower, ['loker', 'lowongan', 'kerja'])) {
            $baseUrl = $this->getPublicUrl();

            return [
                'success' => true,
                'intent' => 'jasa_link',
                'reply' => "🔧 *Direktori Jasa & Tenaga Ahli*\n\n".
                    "Temukan tukang, tenaga harian, dan penyedia jasa lokal:\n".
                    "{$baseUrl}/ekonomi?tab=jasa\n\n".
                    'Ketik *MENU* atau *0* untuk kembali.',
                'state_update' => null,
            ];
        }

        // KTP Online & POS Delivery Intent (honor active Pimpinan/Admin maintenance notices first!)
        if ($this->matchesIntent($messageLower, ['ktp online', 'ktp pos', 'kirim ktp', 'ktp rumah', 'ktp paket'])) {
            if ($this->hasActiveServiceMemoryForMessage($messageLower)) {
                $aiResponse = $this->aiHandler->handle($phone, $message, $state);
                if ($aiResponse !== null) {
                    return $aiResponse;
                }
            }

            return [
                'success' => true,
                'intent' => 'ktp_pos_online',
                'reply' => "📯 *PENGIRIMAN KTP-el ONLINE & POS*\n\n".
                    "Untuk pengajuan cetak KTP-el secara online dan dikirim langsung ke rumah via Pos, silakan daftar melalui link resmi Disdukcapil Kabupaten Probolinggo berikut:\n".
                    "👉 https://godigital-disdukcapil.probolinggokab.go.id/daftar_ktp\n\n".
                    "📎 *Dokumen Persyaratan (Maksimal 2MB):*\n".
                    "1. Foto Bukti Perekaman / Surat Keterangan / Surat Kehilangan dari Kepolisian / KTP Rusak\n".
                    "2. Foto Kartu Keluarga (KK) Asli\n\n".
                    'Ketik *MENU* atau *0* untuk kembali.',
                'state_update' => null,
            ];
        }

        // Complaint submission intent
        if ($this->matchesIntent($messageLower, ['pengaduan', 'lapor', 'aduan', 'complaint'])) {
            return $this->complaintHandler->initiate($phone);
        }

        // --- STATE BASED HANDLING ---
        // --- STATE BASED HANDLING MOVED UP ---

        // Quick Holiday Toggles
        if ($messageLower === 'libur' || $messageLower === 'buka') {
            return $this->ownerHandler->toggleHolidayStatus($phone, $messageLower);
        }

        // --- AI SMART FALLBACK ---
        $aiResponse = $this->aiHandler->handle($phone, $message, $state);
        if ($aiResponse !== null) {
            return $aiResponse;
        }

        // --- FAQ NATURAL LANGUAGE FALLBACK ---
        // Hindari kecocokan semu pada pesan terlalu singkat (1-2 huruf seperti "p", "ai", "ok")
        if (mb_strlen($messageLower) >= 3) {
            try {
                $faqData = $this->faqSearchService->search($messageLower);
                if (! empty($faqData['found'])) {
                    // We can just use SyaratHandler to format it properly with links
                    return $this->syaratHandler->search($messageLower);
                }
            } catch (\Throwable) {
                // Lanjut ke pesan fallback sopan jika pencarian FAQ gagal
            }
        }

        // Unknown intent (Jika AI mati, kuota habis, atau pertanyaan di luar kata kunci)
        return [
            'success' => true,
            'intent' => 'unknown',
            'reply' => $this->getUnknownIntentMessage(),
            'state_update' => null,
        ];
    }

    protected function matchesIntent(string $message, array $keywords): bool
    {
        // Special case for menu typos
        if (in_array('menu', $keywords) && in_array($message, ['mwnu', 'mennu', 'meenu', 'menuu'])) {
            return true;
        }

        foreach ($keywords as $keyword) {
            if ($message === $keyword || str_starts_with($message, $keyword.' ')) {
                return true;
            }
        }

        return false;
    }

    protected function containsIntent(string $message, array $keywords): bool
    {
        foreach ($keywords as $keyword) {
            // Use regex to match whole words only, avoiding substring matches like 'api' in 'tapi'
            $pattern = '/\b'.preg_quote($keyword, '/').'\b/i';
            if (preg_match($pattern, $message)) {
                return true;
            }
        }

        return false;
    }

    protected function getActiveMenuMapping(?array $menuItems = null): array
    {
        if ($menuItems === null) {
            $profile = appProfile();
            $menuItems = $profile->whatsapp_bot_menu;
            if (is_string($menuItems)) {
                $menuItems = json_decode($menuItems, true);
            }
            $menuItems = $menuItems ?: $this->defaultBotMenu();
        }

        $mapping = [];
        $numbering = 1;
        foreach ($menuItems as $origIndex => $item) {
            if (! ($item['enabled'] ?? true)) {
                continue;
            }
            $item['_original_index'] = $origIndex;
            $mapping[$numbering] = $item;
            $numbering++;
        }

        return $mapping;
    }

    protected function handleMenuNavigation(string $phone, string $message, string $path): array
    {
        $profile = appProfile();
        $fullMenu = $profile->whatsapp_bot_menu;
        if (is_string($fullMenu)) {
            $fullMenu = json_decode($fullMenu, true);
        }
        $fullMenu = $fullMenu ?: $this->defaultBotMenu();

        $indices = explode('.', $path);
        $currentMenu = $fullMenu;
        $parentLabel = 'MENU UTAMA';

        foreach ($indices as $idx) {
            if (isset($currentMenu[$idx]['children'])) {
                $parentLabel = $currentMenu[$idx]['label'];
                $currentMenu = $currentMenu[$idx]['children'];
            } else {
                return $this->getMainMenu($phone);
            }
        }

        $messageLower = strtolower(trim($message));
        $activeMapping = $this->getActiveMenuMapping($currentMenu);
        foreach ($activeMapping as $number => $item) {
            if ($this->isSelection($messageLower, (string) $number)) {
                $action = $item['action'] ?? 'custom';
                if ($action === 'submenu' && ! empty($item['children'])) {
                    $origIdx = $item['_original_index'] ?? ($number - 1);

                    return $this->enterSubmenu($phone, $path.'.'.$origIdx, $item);
                }
                if ($action === 'back') {
                    $newPath = count($indices) > 1 ? implode('.', array_slice($indices, 0, -1)) : null;
                    if ($newPath === null) {
                        return $this->getMainMenu($phone);
                    }

                    return $this->handleMenuNavigation($phone, 'RE-RENDER', $newPath);
                }

                return $this->executeMenuAction($action, $phone, $item);
            }
        }

        // Do not trap citizens in a submenu re-render loop if they typed a natural question or tracking code
        if ($message !== 'RE-RENDER' && trim($message) !== '') {
            $code = $this->statusHandler->extractTrackingCode($message);
            if ($code !== null) {
                return $this->statusHandler->handle($phone, $code);
            }

            $words = count(preg_split('/\s+/u', trim($message)) ?: []);
            if ($words >= 2 || str_contains($message, '?')) {
                $aiRes = $this->aiHandler->handle($phone, $message, 'NAV_PATH:'.$path);
                if ($aiRes !== null) {
                    return $aiRes;
                }
            }
        }

        return [
            'success' => true,
            'intent' => 'submenu_render',
            'reply' => $this->renderMenu($activeMapping, $parentLabel, $phone),
            'state_update' => 'NAV_PATH:'.$path,
        ];
    }

    protected function enterSubmenu(string $phone, string $newPath, array $item): array
    {
        $children = $item['children'] ?? [];
        $activeMapping = $this->getActiveMenuMapping($children);

        return [
            'success' => true,
            'intent' => 'submenu_enter',
            'reply' => $this->renderMenu($activeMapping, $item['label'] ?? 'Sub-Menu', $phone),
            'state_update' => 'NAV_PATH:'.$newPath,
        ];
    }

    protected function executeMenuAction(string $action, string $phone, array $item = []): array
    {
        switch ($action) {
            case 'administrasi':
                return $this->getAdministrasiSubmenu($phone);
            case 'umkm_produk':
                return $this->umkmHandler->browseFeatured();
            case 'jasa':
                return $this->jasaHandler->browseMenu();
            case 'pengaduan':
                return $this->complaintHandler->initiate($phone, 'pengaduan');
            case 'kelola_profil':
                return $this->ownerHandler->initiate($phone);
            case 'custom':
                if (! empty($item['url'])) {
                    return [
                        'success' => true,
                        'intent' => 'external_link',
                        'reply' => "*{$item['label']}*\n\nSilakan akses tautan berikut:\n{$item['url']}\n\nKetik *MENU* atau *0* untuk kembali.",
                        'state_update' => null,
                    ];
                }

                return $this->getMainMenu($phone);
            default:
                return $this->getMainMenu($phone);
        }
    }

    protected function getMainMenu(?string $phone = null): array
    {
        $regionTitle = strtoupper(appProfile()->full_region_name ?? 'KECAMATAN BESUK');
        $activeMapping = $this->getActiveMenuMapping();

        return [
            'success' => true,
            'intent' => 'menu',
            'reply' => $this->renderMenu($activeMapping, $regionTitle, $phone),
            'state_update' => 'MAIN_MENU',
        ];
    }

    protected function renderMenu(array $mapping, string $title, ?string $phone = null): string
    {
        $greeting = $this->getUserGreeting($phone);
        $menu = ($greeting ? $greeting."\n\n" : '').'*LAYANAN DIGITAL '.strtoupper($title)."*\n\n";
        $menu .= "Silakan pilih layanan dengan mengetik angkanya:\n\n";

        foreach ($mapping as $num => $item) {
            $label = $item['label'] ?? 'Pilihan';
            $desc = $item['description'] ?? '';
            $menu .= "{$num}. *{$label}*".($desc ? "\n   {$desc}" : '')."\n\n";
        }

        $menu .= "Atau tulis langsung pertanyaan Anda.\n";
        $menu .= 'Ketik *MENU* untuk kembali ke daftar ini.';

        return $menu;
    }

    protected function getPublicUrl(): string
    {
        $profile = appProfile();
        if (! empty($profile->public_url)) {
            return rtrim($profile->public_url, '/');
        }

        return rtrim((string) (config('services.app_defaults.public_base_url') ?: config('app.url', 'https://kecamatanbesuk.web.id')), '/');
    }

    protected function handleHumanHandoffResponse(): array
    {
        $profile = appProfile();
        $regionName = $profile->full_region_name ?: 'Kecamatan Besuk';
        $address = $profile->address ?: "Kantor {$regionName}";
        $officePhone = $profile->phone ?: '-';
        $monThu = $profile->office_hours_mon_thu ?: '07.30 - 16.00 WIB';
        $fri = $profile->office_hours_fri ?: '07.30 - 15.00 WIB';

        $now = now('Asia/Jakarta');
        $dow = (int) $now->dayOfWeekIso; // 1=Mon ... 7=Sun
        $hm = (int) $now->format('Hi');
        $isOfficeHours = ($dow >= 1 && $dow <= 4 && $hm >= 730 && $hm < 1600)
            || ($dow === 5 && $hm >= 730 && $hm < 1500);

        if ($isOfficeHours) {
            $reply = "*LAYANAN PETUGAS {$regionName}*\n\n".
                "Saat ini berada dalam *jam kerja* kantor.\n".
                "Bapak/Ibu dapat menghubungi atau datang langsung ke:\n".
                "• Alamat: {$address}\n".
                "• Telepon: {$officePhone}\n".
                "• Jam Kerja: Senin–Kamis ({$monThu}), Jumat ({$fri})\n\n".
                "Untuk laporan warga/keluhan, ketik *PENGADUAN*.\n".
                'Ketik *MENU* untuk kembali ke layanan otomatis.';
        } else {
            $reply = "*INFO JAM KERJA PETUGAS {$regionName}*\n\n".
                "Saat ini berada *di luar jam kerja* kantor.\n".
                "Petugas melayani sesuai jam kerja:\n".
                "• Senin–Kamis: {$monThu}\n".
                "• Jumat: {$fri}\n".
                "• Alamat: {$address}\n\n".
                "Khusus *PENGADUAN & ASPIRASI*, layanan tetap terbuka *24 jam* — silakan ketik *PENGADUAN* sekarang.\n".
                'Ketik *MENU* untuk kembali ke layanan otomatis.';
        }

        return [
            'success' => true,
            'intent' => 'human_handoff',
            'reply' => $reply,
            'state_update' => null,
        ];
    }

    protected function defaultBotMenu(): array
    {
        return [
            ['number' => '1', 'label' => 'LAYANAN & CEK BERKAS', 'description' => 'Syarat KTP/KK/Surat & Lacak Status Berkas', 'action' => 'administrasi', 'enabled' => true],
            ['number' => '2', 'label' => 'CARI PRODUK UMKM', 'description' => 'Lihat Etalase & Belanja Produk Warga Lokal', 'action' => 'umkm_produk', 'enabled' => true],
            ['number' => '3', 'label' => 'CARI JASA & TENAGA KERJA', 'description' => 'Cari Tukang, Ojek, Servis, ART & Buruh Harian', 'action' => 'jasa', 'enabled' => true],
            ['number' => '4', 'label' => 'PENGADUAN WARGA', 'description' => 'Sampaikan Laporan, Keluhan, atau Aspirasi', 'action' => 'pengaduan', 'enabled' => true],
            ['number' => '5', 'label' => 'DAFTAR PROMOSI UMKM / JASA', 'description' => 'Daftarkan Usaha/Jasa Anda (Gratis) & Kelola Profil', 'action' => 'kelola_profil', 'enabled' => true],
        ];
    }

    protected function parseBareChoiceNumber(string $message): ?string
    {
        $clean = strtolower(trim($message));
        $wordMap = [
            'satu' => '1',
            'dua' => '2',
            'tiga' => '3',
            'empat' => '4',
            'lima' => '5',
            'enam' => '6',
            'tujuh' => '7',
            'delapan' => '8',
            'sembilan' => '9',
        ];
        if (isset($wordMap[$clean])) {
            return $wordMap[$clean];
        }
        if (preg_match('/^[1-9]$/', $clean)) {
            return $clean;
        }

        return null;
    }

    protected function isSelection(string $message, string $number): bool
    {
        $parsed = $this->parseBareChoiceNumber($message);
        if ($parsed !== null) {
            return $parsed === $number;
        }

        return trim($message) === $number;
    }

    public function getKkBaruSubmenu(?string $phone = null): array
    {
        $greeting = $this->getUserGreeting($phone);
        $reply = ($greeting ? $greeting."\n\n" : '')."🪪 *LAYANAN KARTU KELUARGA (KK)*\n\n";
        $reply .= "Silakan pilih keperluan KK yang ingin Bapak/Ibu urus:\n\n";
        $reply .= "1. *Pecah KK* (Membentuk KK baru / pindah / menikah)\n";
        $reply .= "2. *Menambahkan anak* (Kelahiran baru)\n";
        $reply .= "3. *KK Hilang / Rusak*\n\n";
        $reply .= 'Balas angka *1*, *2*, atau *3* (atau ketik *MENU* / *0* untuk kembali).';

        return [
            'success' => true,
            'intent' => 'kk_submenu',
            'reply' => $reply,
            'state_update' => 'KK_SUBMENU',
        ];
    }

    public function handleKkSubmenu(string $phone, string $message): array
    {
        $messageLower = strtolower(trim($message));
        $baseUrl = $this->getPublicUrl();

        if ($messageLower === 'menu' || $messageLower === 'kembali' || $messageLower === '0') {
            return $this->getMainMenu($phone);
        }

        // Always honor active Pimpinan/Admin notices affecting KK / Dukcapil even inside KK_SUBMENU
        if ($this->hasActiveServiceMemoryForMessage('kartu keluarga kk '.$messageLower)) {
            $aiRes = $this->aiHandler->handle($phone, 'Pengurusan KK: '.$message, null);
            if ($aiRes !== null) {
                return $aiRes;
            }
        }

        if (
            $this->isSelection($messageLower, '1')
            || preg_match('/\b(pecah|nikah|menikah|manten|kawin|pisah|keluarga\s+baru|pindah)\b/u', $messageLower)
        ) {
            return [
                'success' => true,
                'intent' => 'kk_pecah',
                'reply' => "🪪 *PECAH KK / KK BARU*\n\n".
                    "Untuk pengurusan Pecah KK / KK Baru, silakan siapkan foto/scan dokumen asli (maks. 2 MB per file):\n".
                    "1. Kartu Keluarga (KK) asal asli\n".
                    "2. Buku Nikah / Akta Perkawinan (bila membentuk keluarga baru)\n".
                    "3. KTP-el pemohon & anggota dewasa yang pindah/pecah KK\n".
                    "4. Formulir perubahan data KK (F-1.05): https://godigital-disdukcapil.probolinggokab.go.id/doc/FormulirF105.pdf\n\n".
                    "_(Pengurusan KK tidak memerlukan Surat Pengantar RT/RW atau foto 3x4.)_\n\n".
                    "Jika berkas lengkap sudah siap, ajukan melalui:\n{$baseUrl}/#layanan\n\n".
                    'Ketik *MENU* untuk layanan lainnya.',
                'state_update' => null,
            ];
        }

        if (
            $this->isSelection($messageLower, '2')
            || preg_match('/\b(anak|kelahiran|lahir|lahiran|bayi|balita)\b/u', $messageLower)
        ) {
            return [
                'success' => true,
                'intent' => 'kk_tambah_anak',
                'reply' => "👶 *MENAMBAHKAN ANAK (KELAHIRAN BARU) KE KK*\n\n".
                    "Untuk menambahkan anak baru lahir ke Kartu Keluarga, siapkan foto/scan dokumen asli (maks. 2 MB per file):\n".
                    "1. Surat Keterangan Lahir dari RS / Puskesmas / Bidan\n".
                    "2. Kartu Keluarga (KK) orang tua asli\n".
                    "3. KTP-el kedua orang tua asli\n".
                    "4. Buku Nikah / Akta Perkawinan orang tua (atau SPTJM resmi Disdukcapil bila belum ada)\n".
                    "5. Formulir F-2.01 (Akta Kelahiran): https://godigital-disdukcapil.probolinggokab.go.id/doc/form_lahir.pdf\n\n".
                    "_(Pengurusan KK tidak memerlukan Surat Pengantar RT/RW atau foto 3x4.)_\n\n".
                    "Jika berkas lengkap sudah siap, ajukan melalui:\n{$baseUrl}/#layanan\n\n".
                    'Ketik *MENU* untuk layanan lainnya.',
                'state_update' => null,
            ];
        }

        if (
            $this->isSelection($messageLower, '3')
            || preg_match('/\b(hilang|ilang|kehilangan|rusak|sobek|robek|luntur|kebakar|terbakar|basah)\b/u', $messageLower)
        ) {
            return [
                'success' => true,
                'intent' => 'kk_hilang_rusak',
                'reply' => "🪪 *KK HILANG / RUSAK*\n\n".
                    "Untuk pengurusan cetak ulang KK hilang atau rusak, siapkan foto/scan dokumen asli (maks. 2 MB per file):\n".
                    "1. Surat Keterangan Kehilangan dari Kepolisian/Polsek (khusus KK hilang)\n".
                    "2. Fisik KK lama yang rusak (khusus KK rusak)\n".
                    "3. KTP-el pemohon\n\n".
                    "_(Pengurusan KK tidak memerlukan Surat Pengantar RT/RW atau foto 3x4.)_\n\n".
                    "Jika berkas lengkap sudah siap, ajukan melalui:\n{$baseUrl}/#layanan\n\n".
                    'Ketik *MENU* untuk layanan lainnya.',
                'state_update' => null,
            ];
        }

        if ($messageLower === 'menu' || $messageLower === 'kembali' || $messageLower === '0') {
            return $this->getMainMenu($phone);
        }

        // Delegate other natural questions/sub-cases (e.g. "ubah pendidikan di KK gimana?") to AiHandler
        $words = count(preg_split('/\s+/u', trim($message)) ?: []);
        if ($words >= 2 || str_contains($message, '?')) {
            $aiRes = $this->aiHandler->handle($phone, $message, 'KK_SUBMENU');
            if ($aiRes !== null) {
                return $aiRes;
            }
        }

        return [
            'success' => true,
            'intent' => 'kk_submenu_retry',
            'reply' => "Balas angka *1* (Pecah KK), *2* (Menambahkan anak kelahiran baru), atau *3* (KK Hilang/Rusak).\n\nKetik *MENU* atau *0* untuk kembali ke Menu Utama.",
            'state_update' => 'KK_SUBMENU',
        ];
    }

    protected function normalizePhone(string $phone): string
    {
        // Handle WAHA format: 628123:1@c.us or 628123@c.us
        // We only want the part before : or @
        $phone = explode('@', $phone)[0];
        $phone = explode(':', $phone)[0];

        $phone = preg_replace('/[^0-9]/', '', $phone);
        if (str_starts_with($phone, '0')) {
            $phone = '62'.substr($phone, 1);
        }

        return $phone;
    }

    protected function getUnknownIntentMessage(): string
    {
        return "🙏 *Mohon maaf Bapak/Ibu*, saat ini asisten otomatis kami belum dapat menjawab pertanyaan bebas secara langsung.\n\n".
            'Untuk memudahkan Anda mengakses layanan *'.$this->getRegionName()."*, silakan ketik *MENU* agar kami tampilkan daftar layanan utama yang tersedia.\n\n".
            "Anda juga bisa langsung mengetik perintah singkat berikut:\n".
            "• *MENU* — Menampilkan daftar layanan utama\n".
            "• *syarat KTP* / *syarat KK* — Cek persyaratan berkas\n".
            "• *cek status* — Lacak status pengajuan berkas\n\n".
            'Terima kasih telah menghubungi layanan digital kami. 😊';
    }

    protected function getUmkmLink(): array
    {
        return $this->umkmHandler->browseFeatured();
    }

    public function getLayananLink(): array
    {
        $baseUrl = $this->getPublicUrl();
        $layananUrl = $baseUrl.'/#layanan';

        return [
            'success' => true,
            'intent' => 'syarat_link',
            'reply' => "🏛️ *SYARAT & PENGAJUAN LAYANAN ONLINE*\n\n".
                "Ajukan langsung via web:\n".
                "👉 {$layananUrl}\n\n".
                "Atau langsung ketik layanan yang dicari:\n".
                "• *syarat ktp*\n".
                "• *syarat kk*\n".
                "• *syarat sktm*\n".
                "• *syarat domisili*\n".
                "• *syarat akta*\n\n".
                'Ketik *MENU* atau *0* untuk kembali.',
            'state_update' => 'ADM_SUBMENU',
        ];
    }

    protected function getRegionName(): string
    {
        $profile = appProfile();

        return $profile->region_name ?? 'Kecamatan';
    }

    public function getAdministrasiSubmenu(?string $phone = null): array
    {
        $greeting = $this->getUserGreeting($phone);
        $reply = ($greeting ? $greeting."\n\n" : '')."🏛️ *MENU ADMINISTRASI*\n\n";
        $reply .= "Silakan pilih layanan yang diinginkan:\n\n";
        $reply .= "1. *STATUS* - Lacak Berkas Anda\n";
        $reply .= "2. *SYARAT* - Syarat & Ajukan Online\n";
        $reply .= "3. *MENU* - Kembali ke Menu Utama\n\n";
        $reply .= "Ketik angka *1*, *2*, atau *3*.\n";
        $reply .= 'Atau ketik *MENU* atau *0* untuk kembali.';

        return [
            'success' => true,
            'intent' => 'administrasi_submenu',
            'reply' => $reply,
            'state_update' => 'ADM_SUBMENU',
        ];
    }

    protected function handleEmergencyResponse(string $message): array
    {
        $reply = "🚨 *LAYANAN DARURAT CEPAT*\n\n";
        if (preg_match('/\b(kebakaran|terbakar|ada\s+api|pemadam|damkar)\b/u', $message)) {
            $reply .= "🔥 *KEBAKARAN:* Segera hubungi Pemadam Kebakaran / BPBD di *112*\n\n";
        } elseif (str_contains($message, 'korupsi') || str_contains($message, 'pungli') || str_contains($message, 'penyelewengan')) {
            $reply .= "⚖️ *ADUAN KORUPSI/PUNGLI:* Silakan lapor melalui SP4N LAPOR:\n👉 https://www.lapor.go.id\n\n";
        } elseif ($this->containsIntent($message, ['polisi', 'maling', 'rampok', 'begal', 'kriminal'])) {
            $reply .= "👮 *KEAMANAN (Polisi):* Hubungi Call Center Polri di *110*\n\n";
        } elseif ($this->containsIntent($message, ['ambulance', 'ambulans', 'kecelakaan', 'hamil', 'melahirkan', 'pingsan'])) {
            $reply .= "🚑 *DARURAT MEDIS / AMBULANCE:*\n";
            $reply .= "☎️ Hubungi: *119*\n";
            $reply .= "🟢 WhatsApp: *081 8181 91 119* (Khusus Ambulans)\n\n";
            if (str_contains($message, 'hamil') || str_contains($message, 'melahirkan')) {
                $reply .= "🤰 *INFO PERSALINAN:* Tetap tenang, siapkan buku KIA/KK, dan segera menuju Puskesmas/RS terdekat atau hubungi bidan desa.\n\n";
            }
        }

        if (! (str_contains($message, 'korupsi') || str_contains($message, 'pungli') || str_contains($message, 'penyelewengan'))) {
            $reply .= "🆘 *PANGGILAN DARURAT (UMUM):*\n";
            $reply .= "☎️ Hubungi: *112* (Bebas Pulsa)\n\n";
        }

        $reply .= 'Ketik *MENU* untuk layanan lainnya.';

        return [
            'success' => true,
            'intent' => 'emergency',
            'reply' => $reply,
            'state_update' => null,
        ];
    }

    protected function getUserGreeting(?string $phone): ?string
    {
        if (! $phone) {
            return null;
        }

        $phoneClean = preg_replace('/[^0-9]/', '', $phone);
        $memory = AiMemory::where('phone_number', $phoneClean)->first();

        if ($memory && ! empty($memory->user_name) && $memory->user_name !== 'Belum diketahui') {
            return "Baik Pak/Bu *{$memory->user_name}*, silakan pilih menu di bawah ini:";
        }

        return null;
    }

    /**
     * Check whether any active global AI memory overrides the requested service
     * (covering all Dukcapil & Kecamatan synonyms via ServiceMemoryMatcher).
     */
    protected function hasActiveServiceMemoryForMessage(string $messageLower): bool
    {
        return app(ServiceMemoryMatcher::class)->hasActiveOverrideForText($messageLower);
    }
}

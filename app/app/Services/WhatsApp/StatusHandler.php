<?php

namespace App\Services\WhatsApp;

use App\Models\AiMemory;
use App\Models\AppProfile;
use App\Models\PublicService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;

class StatusHandler
{
    /**
     * Cache TTL in seconds (5 minutes)
     */
    private const CACHE_TTL = 300;

    /**
     * Handle status check request
     */
    public function handle($phone, ?string $query = null): array
    {
        // Normalize phone to string
        if (! is_string($phone)) {
            if (is_array($phone)) {
                $phone = reset($phone);
            }
            $phone = (string) $phone;
        }
        // If a specific query (PIN, sentence containing code, or question) is provided
        if ($query && strtoupper(trim($query)) !== 'STATUS') {
            $queryTrim = trim($query);
            $queryLower = strtolower($queryTrim);
            if ($queryLower === 'lupa' || $queryLower === 'forgot' || str_contains($queryLower, 'lupa pin') || $queryLower === 'lupin') {
                return $this->handleForgotPin($phone);
            }

            $extractedCode = $this->extractTrackingCode($queryTrim);
            $senderPhone = $this->normalizePhone($phone);

            if ($extractedCode !== null) {
                $upperQuery = strtoupper($extractedCode);
                $failKey = "whatsapp_pin_fail:{$senderPhone}";
                if ((int) Cache::get($failKey, 0) >= 5) {
                    return [
                        'success' => true,
                        'intent' => 'status_rate_limited',
                        'reply' => "Terlalu banyak percobaan kode lacak yang salah dari nomor ini.\n\nDemi keamanan data warga, silakan tunggu *10 menit* sebelum mencoba lagi, atau ketik *LUPA* untuk melihat berkas yang terdaftar pada nomor WhatsApp Anda.",
                        'state_update' => null,
                    ];
                }

                $cacheKey = $this->getCacheKey('pin_v2', $upperQuery);
                $cached = Cache::get($cacheKey);

                if ($cached && isset($cached['record_phone'], $cached['owner_result'], $cached['stranger_result'])) {
                    $isOwner = ($senderPhone === $cached['record_phone']);

                    return $isOwner ? $cached['owner_result'] : $cached['stranger_result'];
                }

                $service = PublicService::whereRaw('UPPER(tracking_code) = ?', [$upperQuery])
                    ->orWhere('uuid', strtolower($extractedCode))
                    ->first();

                if ($service) {
                    $recordPhone = $this->normalizePhone($service->whatsapp);
                    $isOwner = ($senderPhone === $recordPhone);

                    $ownerResult = [
                        'success' => true,
                        'intent' => 'status',
                        'reply' => $this->formatSingleStatus($service, false),
                        'state_update' => 'ADM_SUBMENU',
                    ];

                    $strangerResult = [
                        'success' => true,
                        'intent' => 'status',
                        'reply' => "⚠️ _Perhatian: Anda melacak berkas yang terdaftar dengan nomor WhatsApp lain. Demi perlindungan data pribadi (UU PDP), sebagian identitas & detail disamarkan._\n\n".$this->formatSingleStatus($service, true),
                        'state_update' => 'ADM_SUBMENU',
                    ];

                    if ($isOwner) {
                        $this->updateAiMemory($senderPhone, $service->nama_pemohon);
                    }

                    Cache::put($cacheKey, [
                        'record_phone' => $recordPhone,
                        'owner_result' => $ownerResult,
                        'stranger_result' => $strangerResult,
                    ], self::CACHE_TTL);

                    return $isOwner ? $ownerResult : $strangerResult;
                }

                Cache::put($failKey, ((int) Cache::get($failKey, 0)) + 1, 600);

                $baseUrl = rtrim($this->getPublicUrl(), '/');

                return [
                    'success' => true,
                    'intent' => 'status_code_not_found',
                    'reply' => "Kode lacak *{$upperQuery}* belum ditemukan di sistem kami.\n\n".
                        "Mohon periksa kembali penulisan kode (6 angka PIN lama atau 8 karakter kode baru).\n".
                        "• Lupa kode lacak? Ketik *LUPA*\n".
                        "• Cek via website: {$baseUrl}/layanan\n\n".
                        'Ketik *MENU* atau *0* untuk kembali.',
                    'state_update' => 'WAITING_STATUS_PIN',
                ];
            }

            // No tracking code found in query: if user asked a natural question (e.g. "kode lacak dilihat dimana?"), delegate to AI
            $wordCount = count(preg_split('/\s+/u', $queryTrim) ?: []);
            if (str_contains($queryTrim, '?') || $wordCount >= 2) {
                $aiRes = app(AiHandler::class)->handle($phone, $queryTrim, 'WAITING_STATUS_PIN');
                if ($aiRes !== null) {
                    return $aiRes;
                }
            }
        }

        // Clean phone number (remove +, spaces, etc.)
        $cleanPhone = $this->normalizePhone($phone);

        // Try cache for phone number lookup
        $cacheKey = $this->getCacheKey('phone', $cleanPhone);
        $cached = Cache::get($cacheKey);

        if ($cached) {
            return $cached;
        }

        // Search for public services by phone number (multiple matching strategies)
        $services = $this->findByPhone($cleanPhone);

        if ($services->isEmpty()) {
            $result = [
                'success' => true,
                'intent' => 'status',
                'reply' => $this->formatNotFound($cleanPhone),
                'state_update' => 'ADM_SUBMENU',
            ];

            // Cache negative result for shorter time (2 minutes)
            Cache::put($cacheKey, $result, 120);

            return $result;
        }

        if ($services->count() === 1) {
            $service = $services->first();
            $result = [
                'success' => true,
                'intent' => 'status',
                'reply' => $this->formatSingleStatus($service),
                'state_update' => 'ADM_SUBMENU',
            ];
            $this->updateAiMemory($cleanPhone, $service->nama_pemohon);
        } else {
            // Multiple services found
            $result = [
                'success' => true,
                'intent' => 'status',
                'reply' => $this->formatMultipleStatus($services),
                'state_update' => 'ADM_SUBMENU',
            ];
        }

        // Cache the result
        Cache::put($cacheKey, $result, self::CACHE_TTL);

        return $result;
    }

    /**
     * Handle forgot PIN (LUPA PIN) request
     */
    public function handleForgotPin($phone): array
    {
        // Normalize phone to string
        if (! is_string($phone)) {
            if (is_array($phone)) {
                $phone = reset($phone);
            }
            $phone = (string) $phone;
        }

        $cleanPhone = $this->normalizePhone($phone);

        // Find all services by phone number
        $services = $this->findByPhone($cleanPhone);

        if ($services->isEmpty()) {
            return [
                'success' => true,
                'intent' => 'lupa_pin',
                'reply' => $this->formatNoServicesForForgotPin($cleanPhone),
                'state_update' => 'ADM_SUBMENU',
            ];
        }

        return [
            'success' => true,
            'intent' => 'lupa_pin',
            'reply' => $this->formatForgotPinResponse($services),
            'state_update' => 'ADM_SUBMENU',
        ];
    }

    /**
     * Normalize phone number to standard format
     */
    protected function normalizePhone($phone): string
    {
        // Handle if phone is an array or object
        if (! is_string($phone)) {
            if (is_array($phone)) {
                $phone = reset($phone); // Get first element
            }
            $phone = (string) $phone;
        }

        // Handle WAHA format: 628123:1@c.us or 628123@c.us
        // We only want the part before : or @
        $phone = explode('@', $phone)[0];
        $phone = explode(':', $phone)[0];

        // Remove all non-numeric characters
        $clean = preg_replace('/[^0-9]/', '', $phone);

        // If starts with 0, convert to 62
        if (str_starts_with($clean, '0')) {
            $clean = '62'.substr($clean, 1);
        }

        return $clean;
    }

    /**
     * Find services by phone number with multiple matching strategies
     */
    protected function findByPhone(string $phone): Collection
    {
        if (empty($phone)) {
            return collect();
        }

        // Try exact match first
        $services = PublicService::where('whatsapp', $phone)
            ->latest()
            ->get();

        if ($services->isNotEmpty()) {
            return $services;
        }

        // Try suffix match (last 10 digits) - now using indexed column
        if (strlen($phone) >= 10) {
            $suffix = substr($phone, -10);
            $services = PublicService::where('whatsapp_suffix', $suffix)
                ->latest()
                ->get();

            if ($services->isNotEmpty()) {
                return $services;
            }
        }

        // Fallback: LIKE search (slower)
        if (strlen($phone) >= 10) {
            $suffix = substr($phone, -10);
            $services = PublicService::where('whatsapp', 'LIKE', "%{$suffix}")
                ->latest()
                ->get();
        }

        return $services ?? collect();
    }

    /**
     * Extract a valid tracking code (UUID, LAPOR-XXXX, 8-char alphanumeric with digit, or 6-digit PIN)
     * from either a bare code or a natural-language sentence.
     */
    public function extractTrackingCode(string $text): ?string
    {
        $clean = trim($text);
        if ($clean === '') {
            return null;
        }

        // 1. Full UUID
        if (preg_match('/\b([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})\b/i', $clean, $m)) {
            return strtolower($m[1]);
        }

        // 2. Prefixed LAPOR-XXXXXX or #XXXXXX
        if (preg_match('/\bLAPOR-([A-Z0-9]{6,10})\b/i', $clean, $m)) {
            return strtoupper($m[1]);
        }

        // 3. Bare exact 6-digit or 8-char alphanumeric with at least 1 digit
        $bare = ltrim($clean, '#');
        if (preg_match('/^[0-9]{6}$/', $bare)) {
            return $bare;
        }
        if (strlen($bare) === 8 && preg_match('/^[A-Za-z0-9]{8}$/', $bare) && preg_match('/[0-9]/', $bare)) {
            return strtoupper($bare);
        }

        // 4. Embedded inside sentence: 8-char alphanumeric containing BOTH letter and digit (avoids matching ordinary words/dates)
        if (preg_match_all('/\b([A-Za-z0-9]{8})\b/', $clean, $matches)) {
            foreach ($matches[1] as $candidate) {
                if (preg_match('/[A-Za-z]/', $candidate) && preg_match('/[0-9]/', $candidate)) {
                    return strtoupper($candidate);
                }
            }
        }

        // 5. Embedded 6-digit PIN inside sentence (avoid phone numbers >= 10 digits thanks to \b)
        if (preg_match('/\b([0-9]{6})\b/', $clean, $m)) {
            return $m[1];
        }

        return null;
    }

    /**
     * Privacy-safe status lookup for anonymous Website Chatbot visitors (UU PDP compliant: masks applicant name).
     *
     * @return array{reply: string, intent: string, source_engine: string}|null
     */
    public function lookupForWebChat(string $code, ?string $sessionId = null, ?string $ipHash = null): ?array
    {
        $ipFailKey = ($ipHash !== null && $ipHash !== '') ? "web_status_fail:ip:{$ipHash}" : null;
        $sidFailKey = ($sessionId !== null && $sessionId !== '') ? "web_status_fail:sid:{$sessionId}" : null;

        if (($ipFailKey !== null && (int) Cache::get($ipFailKey, 0) >= 5)
            || ($sidFailKey !== null && (int) Cache::get($sidFailKey, 0) >= 5)) {
            return [
                'reply' => "Terlalu banyak percobaan kode lacak yang tidak ditemukan.\n\nDemi keamanan data warga, silakan tunggu *10 menit* sebelum mencoba kembali.",
                'intent' => 'web_status_rate_limited',
                'source_engine' => 'web_status_lookup',
            ];
        }

        $upper = strtoupper(trim($code));
        $service = PublicService::whereRaw('UPPER(tracking_code) = ?', [$upper])
            ->orWhere('uuid', strtolower(trim($code)))
            ->first();

        $baseUrl = rtrim($this->getPublicUrl(), '/');

        if (! $service) {
            if ($ipFailKey !== null) {
                Cache::put($ipFailKey, ((int) Cache::get($ipFailKey, 0)) + 1, 600);
            }
            if ($sidFailKey !== null) {
                Cache::put($sidFailKey, ((int) Cache::get($sidFailKey, 0)) + 1, 600);
            }

            return [
                'reply' => "Kode lacak *{$upper}* belum ditemukan di sistem kami.\n\nMohon pastikan penulisan 6 angka / 8 karakter kode lacak sudah benar, atau cek melalui halaman resmi:\n{$baseUrl}/layanan",
                'intent' => 'web_status_not_found',
                'source_engine' => 'web_status_lookup',
            ];
        }

        $isPrivate = (bool) $service->is_sensitive
            || ($service->privacy_type !== null && $service->privacy_type !== PublicService::PRIVACY_NORMAL);
        $maskedName = $isPrivate
            ? 'Dirahasiakan'
            : $this->maskApplicantName((string) $service->nama_pemohon);
        $displayService = $isPrivate ? 'Pengaduan Masyarakat' : (string) $service->jenis_layanan;

        $statusLabel = trim((string) preg_replace('/^[^\p{L}\p{N}]+/u', '', $this->getStatusBadge((string) $service->status)));
        $trackingUrl = "{$baseUrl}/layanan?q={$service->tracking_code}";

        $lines = [
            '*INFORMASI STATUS BERKAS / LAYANAN*',
            '',
            "• Pemohon: *{$maskedName}*",
            "• Layanan: {$displayService}",
            "• Kode Lacak: *{$service->tracking_code}*",
            "• Status: *{$statusLabel}*",
            '• Tanggal Pengajuan: '.$service->created_at->format('d/m/Y'),
            '',
            'Untuk melihat tanggapan lengkap petugas atau mengunduh berkas hasil, buka tautan di atas dan verifikasi dengan Nomor WhatsApp pendaftar.',
            $trackingUrl,
        ];

        return [
            'reply' => implode("\n", $lines),
            'intent' => 'web_status_found',
            'source_engine' => 'web_status_lookup',
        ];
    }

    protected function maskApplicantName(string $name): string
    {
        $trimmed = trim($name);
        if ($trimmed === '' || strcasecmp($trimmed, 'ANONIM') === 0) {
            return 'ANONIM';
        }

        $parts = preg_split('/\s+/u', $trimmed) ?: [];
        $masked = array_map(function (string $w) {
            $len = mb_strlen($w);
            if ($len <= 2) {
                return mb_substr($w, 0, 1).'*';
            }

            return mb_substr($w, 0, 2).str_repeat('*', min(4, $len - 2));
        }, $parts);

        return implode(' ', $masked);
    }

    /**
     * Generate cache key
     */
    protected function getCacheKey(string $type, string $identifier): string
    {
        return "whatsapp_status:{$type}:".md5($identifier);
    }

    /**
     * Format single service status (masks PII and hides sensitive details for non-owner lookups).
     */
    protected function formatSingleStatus(PublicService $service, bool $maskForNonOwner = false): string
    {
        $statusLabel = $this->getStatusBadge($service->status);
        $baseUrl = $this->getPublicUrl();
        $trackingUrl = rtrim($baseUrl, '/').'/layanan?q='.$service->tracking_code;
        $isSensitiveOrPrivate = (bool) $service->is_sensitive
            || ($service->privacy_type && $service->privacy_type !== PublicService::PRIVACY_NORMAL);

        $displayName = $maskForNonOwner
            ? ($isSensitiveOrPrivate ? 'Dirahasiakan' : $this->maskApplicantName((string) $service->nama_pemohon))
            : (string) $service->nama_pemohon;

        $msg = "📂 *INFORMASI BERKAS ANDA*\n\n";
        $msg .= "Nama: *{$displayName}*\n";
        $msg .= "Layanan: {$service->jenis_layanan}\n";
        $msg .= "━━━━━━━━━━━━━━━━━\n";
        $msg .= "🔑 *PIN Lacak:* `{$service->tracking_code}`\n";
        $msg .= "📊 *Status:* {$statusLabel}\n";
        $msg .= "📅 *Tanggal:* {$service->created_at->format('d/m/Y')}\n";
        $msg .= "━━━━━━━━━━━━━━━━━\n";

        $response = $service->effective_public_response;
        if ($response && ! ($maskForNonOwner && $isSensitiveOrPrivate)) {
            $msg .= "\n💬 *Tanggapan Petugas:*\n_{$response}_\n";
        } elseif ($maskForNonOwner && $isSensitiveOrPrivate) {
            $msg .= "\n🔒 _Detail tanggapan disembunyikan karena berkas bersifat rahasia. Gunakan nomor WhatsApp pemohon asli untuk melihat detail lengkap._\n";
        }

        if (! $maskForNonOwner && $service->completion_type === 'digital' && $service->result_file_path) {
            $msg .= "\n✨ *Dokumen Selesai:* Silakan cek di website atau hubungi admin.\n";
        }

        $msg .= "\n🔗 *Cek Detail Lengkap:*\n{$trackingUrl}\n\n";
        $msg .= '_Ketik MENU atau 0 untuk kembali._';

        return $msg;
    }

    /**
     * Format multiple services status
     */
    protected function formatMultipleStatus($services): string
    {
        $baseUrl = $this->getPublicUrl();

        $msg = "📂 *DAFTAR BERKAS LAYANAN ANDA*\n\n";
        $msg .= "Halo! Kami menemukan *{$services->count()}* berkas yang terdaftar dengan nomor ini:\n\n";

        foreach ($services as $index => $service) {
            $num = $index + 1;
            $statusLabel = $this->getStatusBadge($service->status);

            $msg .= "{$num}. *{$service->jenis_layanan}*\n";
            $msg .= "   📌 PIN: `{$service->tracking_code}`\n";
            $msg .= "   📊 Status: {$statusLabel}\n";
            $msg .= '   📅 '.$service->created_at->format('d/m/Y')."\n\n";
        }

        $msg .= "━━━━━━━━━━━━━━━━━\n\n";
        $msg .= "💡 *Tips:* Ketik langsung **Kode Lacak** (8 karakter atau PIN 6 angka lama) untuk melihat detail lengkap, atau kunjungi portal kami:\n";
        $msg .= rtrim($baseUrl, '/')."/layanan\n\n";
        $msg .= '_Ketik MENU atau 0 untuk kembali._';

        return $msg;
    }

    protected function getPublicUrl(): string
    {
        $profile = AppProfile::first();
        if ($profile && ! empty($profile->public_url)) {
            return rtrim($profile->public_url, '/');
        }

        return rtrim((string) (config('services.app_defaults.public_base_url') ?: config('app.url')), '/');
    }

    /**
     * Get status badge with emoji
     */
    protected function getStatusBadge(string $status): string
    {
        return match (strtolower($status)) {
            'pending', 'menunggu_verifikasi' => '⏳ Menunggu Antrean',
            'menunggu_kelengkapan' => '📎 Menunggu Kelengkapan Berkas',
            'diproses' => '⚙️ Sedang Dikerjakan',
            'selesai' => '✅ Selesai & Siap Diambil',
            'ditolak' => '❌ Perlu Perbaikan / Ditolak',
            default => '📋 '.ucfirst($status),
        };
    }

    /**
     * Format response when service not found
     */
    protected function formatNotFound(string $phone): string
    {
        $baseUrl = $this->getPublicUrl();
        $trackingUrl = rtrim($baseUrl, '/').'/layanan';

        return "❌ *Berkas Tidak Ditemukan*\n\n".
            "Kami tidak menemukan berkas layanan yang terdaftar dengan nomor *{$phone}*.\n\n".
            "🔗 *Cek Langsung di Website:*\n".
            "{$trackingUrl}\n\n".
            "💡 *Saran Aktif:*\n".
            "- Ketik langsung **Kode Lacak** (8 karakter atau PIN 6 angka lama) jika ada.\n".
            "- Ketik **MENU** untuk melihat opsi lain.\n\n".
            "━━━━━━━━━━━━━━━━━\n".
            'Butuh bantuan? Silakan hubungi petugas kecamatan.';
    }

    /**
     * Format response for forgot PIN - no services found
     */
    protected function formatNoServicesForForgotPin(string $phone): string
    {
        return "⚠️ *Nomor Tidak Terdaftar*\n\n".
            "Maaf, nomor *{$phone}* belum terdaftar memiliki layanan aktif di sistem kami.\n\n".
            "💡 *Langkah Selanjutnya:*\n".
            "- Silakan ajukan layanan baru di website.\n".
            "- Atau hubungi petugas jika ini adalah kesalahan.\n\n".
            "━━━━━━━━━━━━━━━━━\n".
            'Ketik *MENU* atau *0* untuk kembali';
    }

    /**
     * Format response for forgot PIN - services found
     */
    protected function formatForgotPinResponse($services): string
    {
        $reply = "🔑 *PENCARIAN PIN LACAK*\n\n";
        $reply .= "Ditemukan *{$services->count()}* PIN yang terdaftar pada nomor Anda:\n\n";

        foreach ($services as $service) {
            $statusLabel = $this->getStatusBadge($service->status);
            $reply .= "📌 *{$service->jenis_layanan}*\n";
            $reply .= "   PIN: `{$service->tracking_code}`\n";
            $reply .= "   Status: {$statusLabel}\n\n";
        }

        $reply .= "━━━━━━━━━━━━━━━━━\n";
        $reply .= "💡 *Tips:* Ketik PIN di atas untuk melihat detail lengkap.\n\n".
            'Ketik *MENU* untuk kembali.';

        return $reply;
    }

    /**
     * Update AI Memory with a detected name
     */
    protected function updateAiMemory(string $phone, ?string $name): void
    {
        if (empty($phone) || empty($name)) {
            return;
        }

        $phoneClean = preg_replace('/[^0-9]/', '', $phone);
        $memory = AiMemory::firstOrCreate(['phone_number' => $phoneClean]);

        // Only update if currently unknown or if the name is significantly different
        if (empty($memory->user_name) || $memory->user_name === 'Belum diketahui') {
            $memory->user_name = $name;
            $memory->save();
        }
    }
}

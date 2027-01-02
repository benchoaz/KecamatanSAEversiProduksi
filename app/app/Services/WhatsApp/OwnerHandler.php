<?php

namespace App\Services\WhatsApp;

use App\Models\Umkm;
use App\Models\UmkmLocal;
use App\Models\WhatsappSession;
use App\Models\WorkDirectory;

class OwnerHandler
{
    public const STATE_OWNER_MENU = 'OWNER_MENU';

    /**
     * Initiate interactive UMKM / Jasa registration & profile menu.
     */
    public function initiate(string $phone): array
    {
        $kecamatan = $this->getRegionName();

        return [
            'success' => true,
            'intent' => 'owner_menu',
            'reply' => "🌟 *DAFTAR PROMOSI UMKM / JASA — {$kecamatan}*\n\n".
                "Silakan pilih layanan dengan membalas angkanya:\n\n".
                "1. *Daftar Promosi Produk UMKM*\n".
                "   Gratis tayang di Etalase, FB, IG & TikTok resmi (4 langkah via WA)\n\n".
                "2. *Daftar Jasa / Tenaga Kerja*\n".
                "   Ojek, tukang, servis, buruh tani, ART, dll. (masuk direktori pencarian warga)\n\n".
                "3. *Kelola Profil & Portal Warga*\n".
                "   Link dashboard web, ubah status BUKA/LIBUR, atau hapus data jasa\n\n".
                'Balas angka *1*, *2*, atau *3* (ketik *MENU* untuk kembali).',
            'state_update' => self::STATE_OWNER_MENU,
        ];
    }

    /**
     * Handle user choice inside OWNER_MENU.
     */
    public function handleMenuChoice(WhatsappSession $session, string $message): array
    {
        $lower = strtolower(trim($message));

        if (
            in_array($lower, ['1', 'satu'], true)
            || preg_match('/\b(umkm|produk|promosi)\b/u', $lower)
        ) {
            return app(UmkmPromoRegistrationHandler::class)->initiate($session->phone, $session);
        }

        if (
            in_array($lower, ['2', 'dua'], true)
            || preg_match('/\b(jasa|tenaga|ojek|tukang|buruh)\b/u', $lower)
        ) {
            return app(JasaRegistrationBotHandler::class)->initiate($session->phone, $session);
        }

        if (
            in_array($lower, ['3', 'tiga'], true)
            || preg_match('/\b(profil|portal|web|kelola)\b/u', $lower)
        ) {
            $baseUrl = $this->getPublicUrl();
            $kecamatan = $this->getRegionName();

            return [
                'success' => true,
                'intent' => 'owner_portal_link',
                'reply' => "📱 *KELOLA PROFIL & PORTAL WARGA — {$kecamatan}*\n\n".
                    "• Portal Warga: {$baseUrl}/portal-warga/masuk\n".
                    "• Form Web UMKM: {$baseUrl}/umkm-rakyat/daftar\n".
                    "• Form Web Jasa: {$baseUrl}/ekonomi/daftar\n\n".
                    "Pintasan pemilik terdaftar:\n".
                    "• Ketik *LIBUR* / *BUKA* untuk ubah status operasional\n".
                    "• Ketik *HAPUS JASA* untuk menarik data jasa dari direktori\n\n".
                    'Ketik *MENU* atau *0* untuk kembali.',
                'state_update' => null,
            ];
        }

        return [
            'success' => true,
            'intent' => 'owner_menu_retry',
            'reply' => "Mohon balas angka *1* (Daftar Promosi UMKM), *2* (Daftar Jasa / Tenaga Kerja), atau *3* (Kelola Profil & Portal Warga).\n\nKetik *MENU* untuk kembali ke Menu Utama.",
            'state_update' => self::STATE_OWNER_MENU,
        ];
    }

    /**
     * Handle Forgot PIN - Redirect to PIN-less portal
     */
    public function handleForgotOwnerPin(string $phone): array
    {
        $baseUrl = $this->getPublicUrl();

        return [
            'success' => true,
            'intent' => 'owner_lupa_pin',
            'reply' => "📱 *Dashboard Manajemen Mandiri*\n\n".
                "Kelola profil toko atau jasa Anda kapan saja langsung dari HP melalui tautan di bawah ini:\n\n".
                "🌐 {$baseUrl}/portal-warga/masuk\n\n".
                'Klik tautan tersebut untuk akses tanpa repot. Ketik *MENU* atau *0* untuk kembali.',
            'state_update' => null,
        ];
    }

    /**
     * Quick toggle holiday status for assets strictly owned by this phone (exact 10-digit suffix match).
     */
    public function toggleHolidayStatus(string $phone, string $action): array
    {
        $action = strtolower($action);
        $isHoliday = ($action === 'libur');
        $newStatusLabel = $isHoliday ? 'DILIBURKAN 🔴' : 'DIBUKA KEMBALI 🟢';

        // Strict phone normalization & minimum length guard (prevents wildcard LIKE '%%' updating every row!)
        $cleanPhone = preg_replace('/[^0-9]/', '', $phone);
        if (strlen($cleanPhone) < 9) {
            return [
                'success' => false,
                'intent' => 'owner_invalid_phone',
                'reply' => 'Nomor WhatsApp tidak valid untuk memperbarui status usaha/jasa.',
                'state_update' => null,
            ];
        }

        $targetSuffix = substr($cleanPhone, -10);
        $matchesPhone = function (?string $stored) use ($targetSuffix): bool {
            $digits = preg_replace('/[^0-9]/', '', (string) $stored);

            return strlen($digits) >= 9 && substr($digits, -10) === $targetSuffix;
        };

        $umkmIds = Umkm::query()->get(['id', 'no_wa'])->filter(fn ($r) => $matchesPhone($r->no_wa))->pluck('id')->all();
        $jasaIds = WorkDirectory::query()->get(['id', 'contact_phone'])->filter(fn ($r) => $matchesPhone($r->contact_phone))->pluck('id')->all();
        $localIds = UmkmLocal::query()->get(['id', 'contact_wa'])->filter(fn ($r) => $matchesPhone($r->contact_wa))->pluck('id')->all();

        $umkmCount = ! empty($umkmIds) ? Umkm::whereIn('id', $umkmIds)->update(['is_on_holiday' => $isHoliday]) : 0;
        $jasaCount = ! empty($jasaIds) ? WorkDirectory::whereIn('id', $jasaIds)->update(['is_on_holiday' => $isHoliday]) : 0;
        $localCount = ! empty($localIds) ? UmkmLocal::whereIn('id', $localIds)->update(['is_on_holiday' => $isHoliday]) : 0;

        $total = $umkmCount + $jasaCount + $localCount;

        if ($total === 0) {
            $baseUrl = $this->getPublicUrl();

            return [
                'success' => true,
                'intent' => 'owner_not_found',
                'reply' => "Nomor WhatsApp Anda belum terdaftar sebagai pemilik usaha/jasa.\n\n".
                    "Silakan daftar terlebih dahulu:\n".
                    "• Daftar UMKM: {$baseUrl}/umkm-rakyat/daftar\n".
                    "• Daftar Jasa: {$baseUrl}/ekonomi/daftar\n\n".
                    'Ketik *MENU* atau *0* untuk kembali.',
                'state_update' => null,
            ];
        }

        $reply = "✅ *BERHASIL DIUPDATE!* \n\n";
        $reply .= "Sip! Seluruh layanan atau toko Anda sekarang sudah {$newStatusLabel}.\n";

        if ($isHoliday) {
            $reply .= "\nStatus [LIBUR] akan tampil di hasil pencarian warga agar mereka tahu Anda sedang tidak melayani.";
        } else {
            $reply .= "\nStatus [Lagi Buka] akan tampil kembali di hasil pencarian warga.";
        }

        $reply .= "\n\nKetik *MENU* atau *0* untuk kembali.";

        return [
            'success' => true,
            'intent' => 'owner_holiday_toggled',
            'reply' => $reply,
            'state_update' => null,
        ];
    }

    /**
     * Error response
     */
    protected function errorResponse(): array
    {
        return [
            'success' => false,
            'intent' => 'error',
            'reply' => 'Terjadi kesalahan sistem. Silakan coba lagi nanti.',
            'state_update' => null,
        ];
    }

    protected function getPublicUrl(): string
    {
        $profile = appProfile();
        if ($profile && ! empty($profile->public_url)) {
            return rtrim($profile->public_url, '/');
        }

        return rtrim((string) config('app.url'), '/');
    }

    protected function getRegionName(): string
    {
        $profile = appProfile();

        return $profile?->region_name ?: 'Besuk';
    }
}

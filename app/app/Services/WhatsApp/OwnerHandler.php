<?php

namespace App\Services\WhatsApp;

class OwnerHandler
{
    /**
     * Initiate owner toggle flow (request PIN)
     */
    public function initiate(string $phone): array
    {
        $baseUrl = $this->getPublicUrl();
        $kecamatan = $this->getRegionName();

        return [
            'success' => true,
            'intent' => 'owner_portal_link',
            'reply' => "🌟 *Halo Warga {$kecamatan}!* 🌟\n\n".
                "Ingin mengubah jam buka Jasa atau mengelola produk UMKM Anda? Sekarang makin gampang lho!\n\n".
                "Klik tautan pribadi di bawah ini untuk akses cepat ke Dashboard Anda:\n".
                "🌐 {$baseUrl}/portal-warga/masuk\n\n".
                'Butuh bantuan lain? Ketik *MENU* kapan saja ya! 😊',
            'state_update' => null,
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
                'Klik tautan tersebut untuk akses tanpa repot. Ketik *MENU* untuk kembali.',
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

        $umkmIds = \App\Models\Umkm::query()->get(['id', 'no_wa'])->filter(fn ($r) => $matchesPhone($r->no_wa))->pluck('id')->all();
        $jasaIds = \App\Models\WorkDirectory::query()->get(['id', 'contact_phone'])->filter(fn ($r) => $matchesPhone($r->contact_phone))->pluck('id')->all();
        $localIds = \App\Models\UmkmLocal::query()->get(['id', 'contact_wa'])->filter(fn ($r) => $matchesPhone($r->contact_wa))->pluck('id')->all();

        $umkmCount = ! empty($umkmIds) ? \App\Models\Umkm::whereIn('id', $umkmIds)->update(['is_on_holiday' => $isHoliday]) : 0;
        $jasaCount = ! empty($jasaIds) ? \App\Models\WorkDirectory::whereIn('id', $jasaIds)->update(['is_on_holiday' => $isHoliday]) : 0;
        $localCount = ! empty($localIds) ? \App\Models\UmkmLocal::whereIn('id', $localIds)->update(['is_on_holiday' => $isHoliday]) : 0;

        $total = $umkmCount + $jasaCount + $localCount;

        if ($total === 0) {
            return [
                'success' => true,
                'intent' => 'owner_not_found',
                'reply' => "Waduh, sepertinya nomor WhatsApp Anda belum terdaftar di sistem kami nih. 😊\n\nYuk, daftarkan usaha atau jasa Anda terlebih dahulu melalui menu *KELOLA PROFIL* agar bisa dikelola lewat sini!",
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

        $reply .= "\n\nKetik *MENU* untuk kembali.";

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

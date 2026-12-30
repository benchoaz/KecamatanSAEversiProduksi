<?php

namespace App\Services;

use App\Models\PortalLoginToken;
use App\Models\PublicService;
use App\Models\Umkm;
use App\Models\UmkmLocal;
use App\Models\WahaN8nSetting;
use App\Models\WorkDirectory;
use App\Services\WhatsApp\WhatsAppManager;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;

class PortalService
{
    /**
     * Normalize phone number to base format (removing leading 0 or 62)
     */
    public function normalizePhone(?string $phone): string
    {
        $clean = preg_replace('/[^0-9]/', '', (string) $phone);
        $base = $clean;

        if (str_starts_with($clean, '62')) {
            $base = substr($clean, 2);
        } elseif (str_starts_with($clean, '0')) {
            $base = substr($clean, 1);
        }

        return ltrim($base, '0');
    }

    /**
     * Standardize phone for WhatsApp sending (628...)
     */
    public function formatForWA(string $phone): string
    {
        $clean = preg_replace('/[^0-9]/', '', $phone);
        if (str_starts_with($clean, '0')) {
            return '62'.substr($clean, 1);
        }
        if (! str_starts_with($clean, '62')) {
            return '62'.$clean;
        }

        return $clean;
    }

    /**
     * Return exact normalized phone variants for strict WHERE IN queries (prevents LIKE substring IDOR).
     *
     * @return array<int, string>
     */
    public function phoneVariants(?string $phone): array
    {
        $base = $this->normalizePhone($phone);
        if (strlen($base) < 9) {
            return [];
        }

        return array_values(array_unique([
            $base,
            '0'.$base,
            '62'.$base,
            '+62'.$base,
        ]));
    }

    public function findAssetsByPhone(string $phone): array
    {
        $variants = $this->phoneVariants($phone);

        // Guard against short/invalid inputs causing false-positive matches across citizen records
        if (empty($variants)) {
            return [
                'umkm' => null,
                'jasa' => null,
                'umkmLocal' => null,
                'services' => collect(),
            ];
        }

        return [
            'umkm' => Umkm::whereIn('no_wa', $variants)->first(),
            'jasa' => WorkDirectory::whereIn('contact_phone', $variants)->first(),
            'umkmLocal' => UmkmLocal::whereIn('contact_wa', $variants)->first(),
            'services' => PublicService::whereIn('whatsapp', $variants)->latest()->get(),
        ];
    }

    /**
     * Request and send a magic link access.
     *
     * @return string 'sent' | 'not_found' | 'send_failed'
     */
    public function requestAccess(string $inputPhone): string
    {
        $assets = $this->findAssetsByPhone($inputPhone);
        $umkm = $assets['umkm'];
        $jasa = $assets['jasa'];
        $umkmLocal = $assets['umkmLocal'];

        if (! $umkm && ! $jasa && ! $umkmLocal) {
            Log::info('PortalService: No assets found for phone '.$inputPhone);

            return 'not_found';
        }

        // Authoritative data
        $authPhone = $umkm ? $umkm->no_wa : ($jasa ? $jasa->contact_phone : $umkmLocal->contact_wa);
        $name = $umkm ? $umkm->nama_pemilik : ($jasa ? $jasa->display_name : $umkmLocal->name);

        $phoneSend = $this->formatForWA($authPhone);
        $expiresAt = now()->addHour();

        // Generate Signed URL
        $signedUrl = URL::temporarySignedRoute(
            'portal_warga.verify', $expiresAt, ['phone' => $phoneSend]
        );

        // Single-Use Token Tracking
        $urlParts = parse_url($signedUrl);
        parse_str($urlParts['query'] ?? '', $queryParts);
        $signature = $queryParts['signature'] ?? null;

        if ($signature) {
            PortalLoginToken::create([
                'phone' => $phoneSend,
                'signature' => $signature,
                'expires_at' => $expiresAt,
            ]);

            return $this->sendWhatsApp($phoneSend, $this->buildMagicLinkMessage($name, $signedUrl))
                ? 'sent'
                : 'send_failed';
        }

        return 'send_failed';
    }

    /**
     * Send generic WhatsApp message via the active WhatsAppManager provider (GOWA/WAHA/Fonnte/etc.)
     */
    public function sendWhatsApp(string $phone, string $message): bool
    {
        try {
            $wahaSettings = WahaN8nSetting::getSettings();

            if (! $wahaSettings || ! $wahaSettings->bot_enabled) {
                Log::warning('PortalService: Bot is disabled or settings missing.');

                return false;
            }

            $formattedPhone = $this->formatForWA($phone);
            $result = WhatsAppManager::send($formattedPhone, $message);

            if (! ($result['success'] ?? false)) {
                Log::error('PortalService: WhatsApp send failed', [
                    'phone' => $formattedPhone,
                    'provider' => $wahaSettings->active_provider ?? 'waha',
                    'message' => $result['message'] ?? 'Unknown error',
                ]);

                return false;
            }

            return true;
        } catch (\Exception $e) {
            Log::error('PortalService: WhatsApp failed to send: '.$e->getMessage());

            return false;
        }
    }

    /**
     * Send Complaint Confirmation WhatsApp
     */
    public function sendComplaintConfirmation(PublicService $service): bool
    {
        $kategori = $service->category === 'pengaduan' ? '📢 Pengaduan' : '📋 Permohonan Layanan';

        $msg = "✅ *Laporan Diterima!*\n\n";
        $msg .= "Halo *{$service->nama_pemohon}*, laporan Anda telah berhasil kami terima.\n\n";
        $msg .= "━━━━━━━━━━━━━━━━━\n";
        $msg .= "🔑 *PIN Lacak:* `{$service->tracking_code}`\n";
        $msg .= "📁 *Jenis:* {$kategori}\n";
        $msg .= '🕐 *Waktu:* '.now()->format('d/m/Y H:i')." WIB\n";
        $msg .= "━━━━━━━━━━━━━━━━━\n\n";
        $msg .= "Simpan PIN di atas untuk melacak status laporan Anda.\n";
        $msg .= "Reply ke nomor ini atau kunjungi:\n";
        $msg .= route('public.tracking')."?q={$service->tracking_code}\n\n";
        $msg .= '_Pesan ini dikirim otomatis oleh sistem._';

        return $this->sendWhatsApp($service->whatsapp, $msg);
    }

    protected function buildMagicLinkMessage(string $name, string $url): string
    {
        return "🔐 *Pusat Kendali Profil Warga*\n\n".
               "Halo *{$name}*,\n".
               "Seseorang (atau Anda sendiri) meminta akses untuk masuk ke Dasbor Ekonomi & UMKM Kecamatan Digital.\n\n".
               "Klik tautan aman di bawah ini untuk mengelola profil *UMKM* atau *Jasa/Pekerjaan* Anda secara langsung tanpa PIN maupun Password:\n".
               "{$url}\n\n".
               '_PENTING: Tautan ini akan mengelola data warga Anda di aplikasi kecamatan. JANGAN BAGIKAN link ini ke siapapun._';
    }
}

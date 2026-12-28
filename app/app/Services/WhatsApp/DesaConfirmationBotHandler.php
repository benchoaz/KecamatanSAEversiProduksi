<?php

namespace App\Services\WhatsApp;

use App\Models\DesaServiceOperator;
use App\Models\PublicService;
use App\Services\DesaConfirmationService;
use Illuminate\Support\Facades\Cache;

class DesaConfirmationBotHandler
{
    public function __construct(protected DesaConfirmationService $service) {}

    /**
     * Intercept strict OLD & citizen anti-catut commands before generic keywords.
     * Returns response array if matched, or null to let IntentHandler continue normally.
     */
    public function tryHandle(string $phone, string $message): ?array
    {
        $trimmed = trim($message);
        if ($trimmed === '') {
            return null;
        }

        $isOldCmd = (bool) preg_match('/^(VALID|TOLAK|LIHAT|BATAL|OTP)[\s#:\-]+([A-Z0-9]{6,8})(?:[\s:\-]+([\s\S]+))?$/iu', $trimmed, $m);
        if (! $isOldCmd) {
            return null;
        }

        $cmd = strtoupper($m[1]);
        $codeOrOtp = strtoupper($m[2]);
        $rest = trim((string) ($m[3] ?? ''));
        $normPhone = $this->service->normalizePhone($phone);

        // Rate limit: 10 commands per minute per phone number
        $rateKey = "old_cmd_rate_{$normPhone}";
        $hits = (int) Cache::get($rateKey, 0);
        if ($hits >= 10) {
            return [
                'success' => false,
                'intent' => 'old_rate_limited',
                'reply' => 'Terlalu banyak perintah konfirmasi dalam 1 menit. Mohon tunggu sebentar sebelum mencoba lagi.',
                'state_update' => null,
            ];
        }
        Cache::put($rateKey, $hits + 1, 60);

        // OTP verification by replying "OTP 123456"
        if ($cmd === 'OTP' && preg_match('/^\d{6}$/', $codeOrOtp)) {
            $operator = DesaServiceOperator::where('whatsapp', $normPhone)->first();
            if (! $operator) {
                return [
                    'success' => false,
                    'intent' => 'old_otp_denied',
                    'reply' => 'Nomor Anda belum terdaftar sebagai calon Operator Layanan Desa.',
                    'state_update' => null,
                ];
            }
            $res = $this->service->verifyOtp($operator, $codeOrOtp);

            return [
                'success' => (bool) $res['success'],
                'intent' => 'old_otp_verify',
                'reply' => $res['message'],
                'state_update' => null,
            ];
        }

        // Lookup PublicService by tracking_code (supports both new 8-char and legacy 6-digit codes)
        $service = PublicService::with('desa')
            ->whereRaw('UPPER(tracking_code) = ?', [$codeOrOtp])
            ->first();

        if (! $service) {
            return [
                'success' => false,
                'intent' => 'old_not_found',
                'reply' => "Kode permohonan *{$codeOrOtp}* tidak ditemukan. Pastikan kode sesuai pesan notifikasi.",
                'state_update' => null,
            ];
        }

        // Citizen anti-catut cancellation: BATAL {KODE}
        if ($cmd === 'BATAL') {
            $res = $this->service->cancelByCitizen($service, $normPhone);

            return [
                'success' => (bool) $res['success'],
                'intent' => 'old_citizen_cancel',
                'reply' => $res['message'],
                'state_update' => null,
            ];
        }

        // Operator commands: VALID, TOLAK, LIHAT
        $operator = DesaServiceOperator::where('whatsapp', $normPhone)->first();

        if ($cmd === 'LIHAT') {
            if (! $operator || $operator->status !== DesaServiceOperator::STATUS_AKTIF || ! $operator->verified_at || (int) $operator->desa_id !== (int) $service->desa_id) {
                return [
                    'success' => false,
                    'intent' => 'old_lihat_denied',
                    'reply' => 'Akses ditolak. Hanya Operator Layanan Desa aktif dari desa terkait yang dapat membuka berkas ini.',
                    'state_update' => null,
                ];
            }

            $url = $this->service->buildSignedAttachmentUrl($service, 30);

            return [
                'success' => true,
                'intent' => 'old_lihat',
                'reply' => "🔗 *Tautan Berkas Aman (berlaku 30 menit)*\nKode: *{$service->tracking_code}*\nPemohon: {$service->nama_pemohon} (NIK {$this->service->maskNik($service->nik)})\n{$url}\n\nJangan bagikan tautan ini ke pihak lain.",
                'state_update' => null,
            ];
        }

        // VALID / TOLAK
        $res = $this->service->processDecision(
            $service,
            strtolower($cmd),
            $operator,
            $rest,
            'whatsapp',
            $normPhone
        );

        return [
            'success' => (bool) $res['success'],
            'intent' => 'old_'.strtolower($cmd),
            'reply' => $res['message'],
            'state_update' => null,
        ];
    }
}

<?php

namespace App\Services;

use App\Jobs\ScreenPublicServiceForManagerJob;
use App\Models\DesaConfirmation;
use App\Models\DesaServiceOperator;
use App\Models\MasterLayanan;
use App\Models\PublicService;
use App\Models\PublicServiceHistory;
use App\Models\ServiceNode;
use App\Models\WahaN8nSetting;
use App\Services\WhatsApp\WhatsAppManager;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class DesaConfirmationService
{
    public const MAX_ACTIVE_PER_DESA = 3;

    public const FALLBACK_KEYWORDS = ['sktm', 'domisili', 'nikah', 'bpjs', 'pindah', 'skpwni', 'skdwni', 'kedatangan'];

    public function normalizePhone(string $phone): string
    {
        return DesaServiceOperator::normalizeWhatsapp($phone);
    }

    public function maskNik(?string $nik): string
    {
        $clean = preg_replace('/[^0-9]/', '', (string) $nik);
        if (strlen($clean) < 8) {
            return $clean !== '' ? str_repeat('*', strlen($clean)) : '-';
        }

        return substr($clean, 0, 4).str_repeat('*', max(4, strlen($clean) - 8)).substr($clean, -4);
    }

    public function resolveMasterLayanan(PublicService $service): ?MasterLayanan
    {
        // Prefer exact relation via service_node_id when submitted via ServiceNavigator tree
        if (! empty($service->service_node_id)) {
            $node = ServiceNode::with('masterLayanan')->find($service->service_node_id);
            if ($node?->masterLayanan) {
                return $node->masterLayanan;
            }
        }

        $jenis = trim((string) $service->jenis_layanan);
        if ($jenis === '') {
            return null;
        }

        // Split combined node-based label ("Master Name — Node Name") to match master service name
        $baseJenis = trim(explode(' — ', $jenis)[0]);
        $lowerBase = strtolower($baseJenis);
        $lowerFull = strtolower($jenis);

        return MasterLayanan::query()
            ->where(function ($q) use ($baseJenis, $lowerBase, $lowerFull) {
                $q->whereRaw('LOWER(slug) = ?', [$lowerBase])
                    ->orWhereRaw('LOWER(nama_layanan) = ?', [$lowerBase])
                    ->orWhereRaw('LOWER(slug) = ?', [$lowerFull])
                    ->orWhereRaw('LOWER(nama_layanan) = ?', [$lowerFull])
                    ->orWhere('nama_layanan', 'like', "%{$baseJenis}%");
            })
            ->first();
    }

    public function shouldRequireConfirmation(PublicService $service): bool
    {
        if ($service->category !== PublicService::CATEGORY_PELAYANAN || empty($service->desa_id)) {
            return false;
        }

        $master = $this->resolveMasterLayanan($service);
        if ($master !== null) {
            return (bool) $master->requires_desa_confirmation;
        }

        $lower = strtolower((string) $service->jenis_layanan);
        foreach (self::FALLBACK_KEYWORDS as $kw) {
            if (str_contains($lower, $kw)) {
                return true;
            }
        }

        return false;
    }

    public function buildSignedAttachmentUrl(PublicService $service, int $minutes = 30): string
    {
        if (empty($service->desa_confirm_token)) {
            $service->update(['desa_confirm_token' => Str::random(40)]);
        }

        $signed = URL::temporarySignedRoute(
            'old.berkas.view',
            now()->addMinutes($minutes),
            ['token' => $service->desa_confirm_token]
        );

        $publicBase = rtrim((string) (appProfile()->public_url ?? ''), '/');
        if ($publicBase !== '' && ! str_contains($publicBase, 'localhost')) {
            $appBase = rtrim((string) config('app.url'), '/');
            if ($appBase !== '' && str_starts_with($signed, $appBase)) {
                return $publicBase.substr($signed, strlen($appBase));
            }
        }

        return $signed;
    }

    /**
     * Initiate anti-catut check and OLD WhatsApp confirmation (fail-open: never throws).
     */
    public function initiateIfRequired(PublicService $service): void
    {
        try {
            // FR-5: High-risk detection (>3 distinct NIKs from same WA number in 24h)
            if (! empty($service->whatsapp_suffix) && ! empty($service->nik)) {
                $distinctNiks = PublicService::query()
                    ->where('whatsapp_suffix', $service->whatsapp_suffix)
                    ->where('created_at', '>=', now()->subDay())
                    ->whereNotNull('nik')
                    ->distinct('nik')
                    ->count('nik');

                if ($distinctNiks > 3 && ! $service->risk_flag) {
                    $service->update(['risk_flag' => true]);
                }
            }

            // Assisted submission by OLD or walk-in verified at Kecamatan loket skips village confirmation
            if (in_array($service->source, ['operator_layanan_desa', 'loket_kecamatan'], true)) {
                return;
            }

            if (! $this->shouldRequireConfirmation($service)) {
                return;
            }

            $token = $service->desa_confirm_token ?: Str::random(40);
            $service->update([
                'desa_confirmation_status' => PublicService::DESA_CONFIRM_MENUNGGU,
                'desa_confirm_token' => $token,
            ]);
            $service->refresh();
            $desaName = $service->desa?->nama_desa ?? 'Desa';

            // 1. Send anti-catut WA notice to citizen
            if (! empty($service->whatsapp)) {
                $citizenMsg = "Permohonan *{$service->jenis_layanan}* (*{$service->tracking_code}*) diterima dan sedang dikonfirmasi oleh Operator Layanan Desa *{$desaName}*.\n\n"
                    ."Bukan Anda yang mengajukan?\n"
                    ."Balas: *BATAL {$service->tracking_code}*";
                $this->safeSend($service->whatsapp, $citizenMsg);
            }

            // 2. Notify all active & verified OLDs for the village
            $operators = DesaServiceOperator::query()
                ->active()
                ->where('desa_id', $service->desa_id)
                ->orderByDesc('is_primary')
                ->limit(self::MAX_ACTIVE_PER_DESA)
                ->get();

            if ($operators->isEmpty()) {
                DesaConfirmation::create([
                    'public_service_id' => $service->id,
                    'desa_id' => $service->desa_id,
                    'operator_id' => null,
                    'decision' => 'notified',
                    'reason' => 'Belum ada Operator Layanan Desa aktif/terverifikasi di desa ini. Berkas diteruskan ke Kecamatan.',
                    'channel' => 'system',
                    'notified_at' => now(),
                    'meta' => ['no_active_old' => true],
                ]);

                $service->update(['desa_confirmation_status' => PublicService::DESA_CONFIRM_TIDAK_PERLU]);

                return;
            }

            $signedUrl = $this->buildSignedAttachmentUrl($service, 30);
            $maskedNik = $this->maskNik($service->nik);
            $waktu = $service->created_at?->timezone('Asia/Jakarta')->format('d M Y, H:i').' WIB';

            $oldMsg = "🔔 *Konfirmasi Layanan Desa {$desaName}*\n"
                ."Kode: *{$service->tracking_code}*\n"
                ."Pemohon: {$service->nama_pemohon} (NIK {$maskedNik})\n"
                ."Layanan: {$service->jenis_layanan}\n"
                ."Waktu: {$waktu}\n"
                ."Lihat berkas (berlaku 30 mnt): {$signedUrl}\n\n"
                ."Balas:\n"
                ."✅ *VALID {$service->tracking_code}*\n"
                ."❌ *TOLAK {$service->tracking_code} {alasan}*\n"
                ."🔗 *LIHAT {$service->tracking_code}* (kirim ulang tautan)";

            foreach ($operators as $op) {
                $res = $this->safeSend($op->whatsapp, $oldMsg);
                DesaConfirmation::create([
                    'public_service_id' => $service->id,
                    'desa_id' => $service->desa_id,
                    'operator_id' => $op->id,
                    'decision' => 'notified',
                    'responded_from' => $op->whatsapp,
                    'channel' => 'whatsapp',
                    'notified_at' => now(),
                    'meta' => ['send_ok' => (bool) ($res['success'] ?? false), 'provider_msg' => mb_substr((string) ($res['message'] ?? ''), 0, 200)],
                ]);
            }
        } catch (\Throwable $e) {
            Log::error('[OLD] initiateIfRequired failed (non-fatal): '.$e->getMessage(), [
                'service_id' => $service->id,
            ]);
        }
    }

    public function sendOtp(DesaServiceOperator $operator): array
    {
        $otp = (string) random_int(100000, 999999);
        $operator->update([
            'otp_code' => $otp,
            'otp_expires_at' => now()->addMinutes(15),
        ]);

        $desaName = $operator->desa?->nama_desa ?? 'Desa';
        $msg = "🔐 *Kode Verifikasi Operator Layanan Desa*\n\n"
            ."Yth. {$operator->nama} (Desa {$desaName}),\n"
            ."Kode OTP pendaftaran Anda: *{$otp}*\n"
            ."Berlaku 15 menit.\n\n"
            ."Anda juga dapat membalas langsung:\n"
            ."*OTP {$otp}*\n\n"
            .'Jangan bagikan kode ini kepada siapa pun.';

        $res = $this->safeSend($operator->whatsapp, $msg);

        return [
            'success' => (bool) ($res['success'] ?? false),
            'message' => ($res['success'] ?? false)
                ? "Kode OTP berhasil dikirim ke {$operator->whatsapp}."
                : ('Gagal mengirim OTP: '.($res['message'] ?? 'Provider error')),
            'otp_debug_sent' => true,
        ];
    }

    public function verifyOtp(DesaServiceOperator $operator, string $code): array
    {
        $code = trim($code);
        if (empty($operator->otp_code) || empty($operator->otp_expires_at)) {
            return ['success' => false, 'message' => 'Tidak ada OTP aktif. Silakan kirim ulang OTP.'];
        }
        if ($operator->otp_expires_at->isPast()) {
            return ['success' => false, 'message' => 'Kode OTP sudah kedaluwarsa. Silakan kirim ulang OTP.'];
        }
        if (! hash_equals((string) $operator->otp_code, $code)) {
            return ['success' => false, 'message' => 'Kode OTP tidak cocok.'];
        }

        // Enforce max active OLDs per desa
        $activeCount = DesaServiceOperator::query()
            ->active()
            ->where('desa_id', $operator->desa_id)
            ->where('id', '!=', $operator->id)
            ->count();
        if ($activeCount >= self::MAX_ACTIVE_PER_DESA) {
            return ['success' => false, 'message' => 'Batas maksimal '.self::MAX_ACTIVE_PER_DESA.' Operator Layanan Desa aktif per desa sudah tercapai.'];
        }

        $operator->update([
            'status' => DesaServiceOperator::STATUS_AKTIF,
            'verified_at' => now(),
            'otp_code' => null,
            'otp_expires_at' => null,
        ]);

        return ['success' => true, 'message' => "Nomor {$operator->nama} ({$operator->whatsapp}) berhasil diverifikasi dan aktif sebagai Operator Layanan Desa."];
    }

    public function processDecision(
        PublicService $service,
        string $decision,
        ?DesaServiceOperator $operator,
        ?string $reason,
        string $channel = 'whatsapp',
        ?string $fromPhone = null,
        ?int $actorUserId = null
    ): array {
        $decision = strtolower(trim($decision));
        if (! in_array($decision, ['valid', 'tolak'], true)) {
            return ['success' => false, 'message' => 'Keputusan tidak dikenali.'];
        }

        // Block unauthorized or cross-village operator
        if ($channel !== 'override') {
            if (! $operator || $operator->status !== DesaServiceOperator::STATUS_AKTIF || ! $operator->verified_at) {
                $this->logUnauthorizedAttempt($service, $decision, $fromPhone, 'Nomor tidak terdaftar atau belum terverifikasi sebagai OLD.');

                return ['success' => false, 'message' => 'Nomor Anda tidak terdaftar sebagai Operator Layanan Desa aktif.'];
            }
            if ((int) $operator->desa_id !== (int) $service->desa_id) {
                $this->logUnauthorizedAttempt($service, $decision, $fromPhone, 'OLD desa berbeda mencoba mengonfirmasi.');

                return ['success' => false, 'message' => 'Anda tidak berwenang mengonfirmasi pengajuan dari desa lain.'];
            }
        }

        // One final decision rule (only Kecamatan override can supersede)
        if (in_array($service->desa_confirmation_status, [
            PublicService::DESA_CONFIRM_TERKONFIRMASI,
            PublicService::DESA_CONFIRM_DITOLAK,
            PublicService::DESA_CONFIRM_DIBATALKAN_WARGA,
        ], true) && $channel !== 'override') {
            return [
                'success' => false,
                'message' => "Pengajuan {$service->tracking_code} sudah memiliki keputusan final ({$service->desa_confirmation_status}). Perubahan hanya dapat dilakukan oleh Kecamatan.",
            ];
        }

        $reason = trim((string) $reason);
        if ($decision === 'tolak' && mb_strlen($reason) < 5) {
            return [
                'success' => false,
                'message' => "Alasan penolakan wajib diisi minimal 5 karakter.\nContoh: TOLAK {$service->tracking_code} surat pengantar desa belum sesuai",
            ];
        }

        $newConfirmStatus = $decision === 'valid'
            ? PublicService::DESA_CONFIRM_TERKONFIRMASI
            : PublicService::DESA_CONFIRM_DITOLAK;

        $service->update([
            'desa_confirmation_status' => $newConfirmStatus,
            'desa_confirmed_at' => now(),
            'desa_confirmed_by' => $operator?->id,
        ]);

        DesaConfirmation::create([
            'public_service_id' => $service->id,
            'desa_id' => $service->desa_id,
            'operator_id' => $operator?->id,
            'decision' => $decision,
            'reason' => $reason !== '' ? $reason : null,
            'responded_from' => $fromPhone ?: $operator?->whatsapp,
            'channel' => $channel,
            'responded_at' => now(),
        ]);

        $desaName = $service->desa?->nama_desa ?? 'Desa';
        $actorLabel = $operator ? "OLD {$desaName} ({$operator->nama})" : 'Operator';

        PublicServiceHistory::create([
            'public_service_id' => $service->id,
            'user_id' => $actorUserId ?? $operator?->user_id,
            'status_from' => $service->status,
            'status_to' => $service->status,
            'comment' => $decision === 'valid'
                ? "Dikonfirmasi VALID oleh {$actorLabel} via {$channel}."
                : "DITOLAK oleh {$actorLabel} via {$channel}. Alasan: {$reason}",
            'action_type' => 'old_confirmation',
            'metadata' => ['decision' => $decision, 'channel' => $channel, 'reason' => $reason],
        ]);

        // Notify citizen of the village decision
        if (! empty($service->whatsapp)) {
            if ($decision === 'valid') {
                $citizenMsg = "✅ *Konfirmasi Desa Selesai*\n\n"
                    ."Permohonan *{$service->jenis_layanan}* (*{$service->tracking_code}*) telah *terkonfirmasi* oleh Operator Layanan Desa *{$desaName}*.\n"
                    .'Berkas Anda kini diteruskan ke petugas Kecamatan untuk verifikasi akhir.';
            } else {
                $citizenMsg = "⚠️ *Permohonan Perlu Perbaikan*\n\n"
                    ."Permohonan *{$service->jenis_layanan}* (*{$service->tracking_code}*) belum dapat dikonfirmasi oleh Operator Layanan Desa *{$desaName}*.\n"
                    ."Alasan: *{$reason}*\n\n"
                    .'Silakan koordinasi dengan Operator Layanan Desa setempat untuk melengkapi/memperbaiki berkas.';
            }
            $this->safeSend($service->whatsapp, $citizenMsg);
        }

        if ($decision === 'valid') {
            ScreenPublicServiceForManagerJob::dispatch($service->id)->onQueue('default');
        }

        return [
            'success' => true,
            'status' => $newConfirmStatus,
            'message' => $decision === 'valid'
                ? "✅ Permohonan *{$service->tracking_code}* ({$service->nama_pemohon}) berhasil dikonfirmasi *VALID*. Notifikasi telah dikirim ke pemohon dan petugas Kecamatan."
                : "❌ Permohonan *{$service->tracking_code}* ({$service->nama_pemohon}) ditandai *DITOLAK*. Alasan tercatat dan pemohon telah diberi tahu.",
        ];
    }

    public function cancelByCitizen(PublicService $service, string $fromPhone): array
    {
        $fromNorm = $this->normalizePhone($fromPhone);
        $fromSuffix = PublicService::generateWhatsAppSuffix($fromNorm);

        if (empty($service->whatsapp_suffix) || $fromSuffix !== $service->whatsapp_suffix) {
            $this->logUnauthorizedAttempt($service, 'batal', $fromNorm, 'Nomor WA bukan pemilik permohonan.');

            return [
                'success' => false,
                'message' => 'Pembatalan ditolak: nomor WhatsApp Anda tidak cocok dengan nomor yang tercatat pada permohonan ini.',
            ];
        }

        if ($service->status === PublicService::STATUS_SELESAI) {
            return [
                'success' => false,
                'message' => "Permohonan *{$service->tracking_code}* sudah selesai diproses dan tidak dapat dibatalkan lewat WhatsApp. Silakan hubungi kantor Kecamatan.",
            ];
        }

        $oldStatus = $service->status;
        $service->update([
            'desa_confirmation_status' => PublicService::DESA_CONFIRM_DIBATALKAN_WARGA,
            'status' => PublicService::STATUS_DITOLAK,
            'public_response' => 'Dibatalkan oleh pemilik nomor WhatsApp pemohon melalui perintah BATAL.',
        ]);

        DesaConfirmation::create([
            'public_service_id' => $service->id,
            'desa_id' => $service->desa_id,
            'operator_id' => null,
            'decision' => 'batal',
            'reason' => 'Dibatalkan pemohon (indikasi bukan yang mengajukan / dibatalkan mandiri).',
            'responded_from' => $fromNorm,
            'channel' => 'whatsapp',
            'responded_at' => now(),
        ]);

        PublicServiceHistory::create([
            'public_service_id' => $service->id,
            'user_id' => null,
            'status_from' => $oldStatus,
            'status_to' => PublicService::STATUS_DITOLAK,
            'comment' => 'Dibatalkan oleh pemohon melalui WA (BATAL '.$service->tracking_code.').',
            'action_type' => 'citizen_cancel',
        ]);

        // Notify village OLDs
        if ($service->desa_id) {
            $operators = DesaServiceOperator::active()->where('desa_id', $service->desa_id)->get();
            foreach ($operators as $op) {
                $this->safeSend($op->whatsapp, "⛔ *Info Pembatalan:* Permohonan *{$service->tracking_code}* ({$service->jenis_layanan}) telah *dibatalkan oleh pemohon*. Konfirmasi desa tidak diperlukan lagi.");
            }
        }

        return [
            'success' => true,
            'message' => "⛔ Permohonan *{$service->tracking_code}* telah *dibatalkan*. Kami telah memberi tahu Operator Layanan Desa dan Kecamatan.\n\nJika merasa data Anda disalahgunakan, silakan lapor ke Kantor ".(appProfile()->full_region_name ?: 'Kecamatan').'.',
        ];
    }

    /**
     * SLA escalation check: 2h reminder, 24h escalation to backup & kecamatan, 48h expire (non-blocking).
     */
    public function processSlaEscalations(): array
    {
        $reminded = 0;
        $escalated = 0;
        $expired = 0;

        $pending = PublicService::with('desa')
            ->where('desa_confirmation_status', PublicService::DESA_CONFIRM_MENUNGGU)
            ->get();

        $kecOperator = WahaN8nSetting::getSettings()?->operator_number;

        foreach ($pending as $service) {
            $master = $this->resolveMasterLayanan($service);
            $reminderHours = max(1, (int) ($master?->desa_sla_hours ?? 2));
            $hoursElapsed = (int) $service->created_at->diffInHours(now(), true);

            $operators = $service->desa_id
                ? DesaServiceOperator::active()->where('desa_id', $service->desa_id)->get()
                : collect();

            if ($hoursElapsed >= 48) {
                $service->update(['desa_confirmation_status' => PublicService::DESA_CONFIRM_KEDALUWARSA]);
                DesaConfirmation::create([
                    'public_service_id' => $service->id,
                    'desa_id' => $service->desa_id,
                    'decision' => 'kedaluwarsa',
                    'reason' => 'SLA 48 jam terlewat tanpa respons OLD. Kecamatan dapat melakukan verifikasi manual.',
                    'channel' => 'system',
                    'responded_at' => now(),
                ]);
                ScreenPublicServiceForManagerJob::dispatch($service->id)->onQueue('default');
                $expired++;

                continue;
            }

            if ($hoursElapsed >= 24 && ! $service->desa_sla_escalated_at) {
                $desaName = $service->desa?->nama_desa ?? 'Desa';
                $msg = "⚠️ *ESKALASI SLA (24 JAM)*\nPermohonan *{$service->tracking_code}* ({$service->jenis_layanan} — {$service->nama_pemohon}, Desa *{$desaName}*) belum dikonfirmasi.\nMohon segera balas: *VALID {$service->tracking_code}* atau *TOLAK {$service->tracking_code} alasan*.";

                foreach ($operators as $op) {
                    $this->safeSend($op->whatsapp, $msg);
                }
                if (! empty($kecOperator)) {
                    $this->safeSend($kecOperator, "⚠️ *Eskalasi OLD 24 Jam:* Berkas *{$service->tracking_code}* (Desa {$desaName}) belum direspons Operator Layanan Desa.");
                }

                $service->update(['desa_sla_escalated_at' => now()]);
                DesaConfirmation::create([
                    'public_service_id' => $service->id,
                    'desa_id' => $service->desa_id,
                    'decision' => 'escalated',
                    'reason' => 'Eskalasi otomatis 24 jam ke OLD cadangan & Kecamatan.',
                    'channel' => 'system',
                    'notified_at' => now(),
                ]);
                $escalated++;
            } elseif ($hoursElapsed >= $reminderHours && ! $service->desa_sla_reminded_at) {
                $msg = "⏳ *Pengingat Konfirmasi Layanan Desa*\nPermohonan *{$service->tracking_code}* ({$service->jenis_layanan} — {$service->nama_pemohon}) menunggu konfirmasi Anda.\nBalas: *VALID {$service->tracking_code}* atau *TOLAK {$service->tracking_code} alasan*.";

                foreach ($operators as $op) {
                    $this->safeSend($op->whatsapp, $msg);
                }

                $service->update(['desa_sla_reminded_at' => now()]);
                DesaConfirmation::create([
                    'public_service_id' => $service->id,
                    'desa_id' => $service->desa_id,
                    'decision' => 'reminder',
                    'reason' => "Pengingat otomatis {$reminderHours} jam terkirim ke OLD.",
                    'channel' => 'system',
                    'notified_at' => now(),
                ]);
                $reminded++;
            }
        }

        return compact('reminded', 'escalated', 'expired');
    }

    protected function logUnauthorizedAttempt(PublicService $service, string $decision, ?string $fromPhone, string $reason): void
    {
        DesaConfirmation::create([
            'public_service_id' => $service->id,
            'desa_id' => $service->desa_id,
            'operator_id' => null,
            'decision' => $decision,
            'reason' => $reason,
            'responded_from' => $fromPhone,
            'channel' => 'whatsapp',
            'responded_at' => now(),
            'meta' => ['unauthorized' => true],
        ]);
    }

    protected function safeSend(string $phone, string $message): array
    {
        try {
            return WhatsAppManager::send($this->normalizePhone($phone), $message);
        } catch (\Throwable $e) {
            Log::warning('[OLD WA Send Failed] '.$e->getMessage());

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
}

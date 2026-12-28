<?php

namespace App\Services\WhatsApp;

use App\Models\AiTrustedNumber;
use App\Models\PublicService;
use App\Models\PublicServiceAttachment;
use App\Models\PublicServiceHistory;
use App\Models\WaComplaintMessageLink;
use App\Models\WahaN8nSetting;
use App\Models\WhatsappSession;
use App\Support\PhoneNormalizer;
use App\Traits\HasWhatsAppNotifications;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Handles natural-language operator responses to citizen complaints via native WhatsApp Reply.
 * Enforces:
 *   - 3-layer complaint identification (GOWA replied_id -> quoted tracking_code)
 *   - Mandatory human confirmation ("YA") before sending any message to citizens
 *   - 3-layer legal audit trail (raw_input, ai_draft, final_sent_text + WA message IDs)
 */
class OperatorComplaintReplyHandler
{
    use HasWhatsAppNotifications;

    public const STATE_CONFIRM = 'WAITING_OPERATOR_COMPLAINT_CONFIRM';

    public function tryHandle(
        string $phone,
        string $message,
        WhatsappSession $session,
        ?string $mediaPath = null,
        bool $hasMedia = false,
        string $msgId = '',
        string $repliedId = '',
        string $quotedText = ''
    ): ?array {
        $auth = $this->authorizeOperator($phone);
        if (! $auth['authorized']) {
            return null;
        }

        // 1. Handle active confirmation step (YA / BATAL / manual revision)
        // If operator explicitly Replies to a DIFFERENT complaint card, switch focus cleanly instead of overwriting current draft.
        if ($session->state === self::STATE_CONFIRM) {
            $pendingId = (int) ($session->getTempValue('op_cmp_service_id') ?? 0);
            if ($repliedId !== '' || $quotedText !== '') {
                $repliedService = $this->resolveComplaintFromReply($repliedId, $quotedText);
                if ($repliedService && $repliedService->id !== $pendingId) {
                    $session->clear();
                } else {
                    return $this->handleConfirmation($session, $phone, $message, $msgId, $auth);
                }
            } else {
                return $this->handleConfirmation($session, $phone, $message, $msgId, $auth);
            }
        }

        // 2. Only trigger on native WhatsApp Reply (replied_id or quoted_text) so normal chats/commands aren't hijacked
        if ($repliedId === '' && $quotedText === '') {
            return null;
        }

        $service = $this->resolveComplaintFromReply($repliedId, $quotedText);
        if (! $service) {
            return null;
        }

        // Sensitive complaint guard: ONLY Super Admin / Pimpinan
        if ($service->is_sensitive && ! $auth['is_super_admin']) {
            return [
                'success' => true,
                'intent' => 'operator_complaint_forbidden',
                'reply' => 'Aduan `LAPOR-'.$service->tracking_code.'` bersifat *Rahasia Pimpinan (Sensitif)*. Hanya Pimpinan / Super Admin yang berwenang memprosesnya.',
                'state_update' => null,
            ];
        }

        $rawText = trim($message);
        if ($rawText === '[PHOTO_UPLOAD]') {
            $rawText = 'Pengaduan sudah selesai ditangani (terlampir foto bukti).';
        }

        $analysis = app(ComplaintAiAssistant::class)->analyzeOperatorReply($service, $rawText);

        // If operator asked for help / seems confused -> show actionable suggestions
        if ($analysis['action'] === 'bantu') {
            $sugLines = [];
            foreach ($analysis['suggestions'] as $idx => $s) {
                $sugLines[] = ($idx + 1).'. '.$s;
            }
            $sugBlock = ! empty($sugLines)
                ? implode("\n", $sugLines)
                : "1. Balas: *sedang dicek petugas*\n2. Balas: *sudah selesai ditangani* (+ foto bukti)";

            return [
                'success' => true,
                'intent' => 'operator_complaint_help',
                'reply' => "*SARAN PENANGANAN — LAPOR-{$service->tracking_code}*\n\n".
                    "Silakan klik *Reply* lagi pada kartu aduan di atas dengan salah satu langkah berikut:\n".
                    "{$sugBlock}\n\n".
                    '_Anda cukup ketik pakai bahasa sehari-hari, nanti saya bantu rapikan bahasanya sebelum dikirim ke warga._',
                'state_update' => null,
            ];
        }

        // Save pending confirmation payload in session (with 3-layer legal audit fields)
        $session->setTempValue('op_cmp_service_id', $service->id);
        $session->setTempValue('op_cmp_raw_input', $rawText);
        $session->setTempValue('op_cmp_inbound_msg_id', $msgId);
        $session->setTempValue('op_cmp_ai_draft', $analysis['draft_reply']);
        $session->setTempValue('op_cmp_final_text', $analysis['draft_reply']);
        $session->setTempValue('op_cmp_target_status', $analysis['target_status']);
        $session->setTempValue('op_cmp_action', $analysis['action']);
        $session->setTempValue('op_cmp_used_ai', $analysis['used_ai']);
        $session->setTempValue('op_cmp_media_path', ($hasMedia && $mediaPath) ? $mediaPath : null);

        $statusLabel = match ($analysis['target_status']) {
            PublicService::STATUS_DIPROSES => 'Sedang Diproses',
            PublicService::STATUS_SELESAI => 'Selesai',
            PublicService::STATUS_DITOLAK => 'Ditolak',
            default => $service->status_label,
        };

        $mediaNote = ($hasMedia && $mediaPath) ? "\n• Lampiran: *1 foto bukti akan disimpan*" : '';
        $aiNote = $service->is_sensitive ? ' (Mode Rahasia — Tanpa AI)' : ($analysis['used_ai'] ? ' (Dirapikan AI)' : '');

        $preview = "*PRATINJAU BALASAN KE PELAPOR*{$aiNote}\n\n".
            "• Aduan: `LAPOR-{$service->tracking_code}` ({$service->nama_pemohon})\n".
            "• Status Baru: *{$statusLabel}*{$mediaNote}\n\n".
            "*Pesan yang akan dikirim ke warga:*\n".
            "\"{$analysis['draft_reply']}\"\n\n".
            "Balas *YA* untuk mengirim sekarang.\n".
            "Atau ketik kalimat revisi jika ingin mengubah pesan, atau balas *BATAL*.";

        return [
            'success' => true,
            'intent' => 'operator_complaint_preview',
            'reply' => $preview,
            'state_update' => self::STATE_CONFIRM,
        ];
    }

    protected function handleConfirmation(
        WhatsappSession $session,
        string $phone,
        string $message,
        string $confirmMsgId,
        array $auth
    ): array {
        $trimmed = trim($message);
        $lower = strtolower($trimmed);

        if (
            in_array($lower, ['0', 'menu'], true)
            || app(CancelIntentDetector::class)->isCancel($trimmed, 'Konfirmasi draf balasan operator untuk pengaduan warga', [
                'allow_simple_no' => true,
            ])
        ) {
            $session->clear();

            return [
                'success' => true,
                'intent' => 'operator_complaint_cancelled',
                'reply' => 'Dibatalkan. Belum ada pesan yang dikirim ke pelapor.',
                'state_update' => null,
            ];
        }

        $serviceId = $session->getTempValue('op_cmp_service_id');
        $service = $serviceId ? PublicService::find($serviceId) : null;
        if (! $service) {
            $session->clear();

            return [
                'success' => true,
                'intent' => 'operator_complaint_expired',
                'reply' => 'Sesi konfirmasi pengaduan sudah kedaluwarsa. Silakan *Reply* ulang kartu aduannya.',
                'state_update' => null,
            ];
        }

        if ($service->is_sensitive && ! $auth['is_super_admin']) {
            $session->clear();

            return [
                'success' => true,
                'intent' => 'operator_complaint_forbidden',
                'reply' => 'Akses ditolak: hanya Pimpinan / Super Admin yang berwenang memproses aduan sensitif.',
                'state_update' => null,
            ];
        }

        // If operator typed something other than confirmation -> treat as manual edit of the draft text
        if (! app(CancelIntentDetector::class)->isConfirm($trimmed, 'Konfirmasi pengiriman draf balasan operator ke pelapor')) {
            $session->setTempValue('op_cmp_final_text', $trimmed);

            return [
                'success' => true,
                'intent' => 'operator_complaint_revised',
                'reply' => "*DRAF DIPERBARUI*\n\n".
                    "\"{$trimmed}\"\n\n".
                    'Balas *YA* untuk mengirim ke pelapor, atau balas *BATAL*.',
                'state_update' => self::STATE_CONFIRM,
            ];
        }

        // Confirmed with YA -> persist status, optional photo evidence, send WA to citizen, log 3-layer audit!
        $oldStatus = $service->status;
        $targetStatus = (string) ($session->getTempValue('op_cmp_target_status') ?: PublicService::STATUS_DIPROSES);
        $rawInput = (string) ($session->getTempValue('op_cmp_raw_input') ?? '');
        $inboundMsgId = (string) ($session->getTempValue('op_cmp_inbound_msg_id') ?? '');
        $aiDraft = (string) ($session->getTempValue('op_cmp_ai_draft') ?? '');
        $finalText = (string) ($session->getTempValue('op_cmp_final_text') ?? $aiDraft);
        $usedAi = (bool) $session->getTempValue('op_cmp_used_ai');
        $mediaPath = $session->getTempValue('op_cmp_media_path');

        $updateData = [
            'status' => $targetStatus,
            'public_response' => $finalText,
            'handled_at' => now(),
            'responded_at' => now(),
        ];
        if ($service->first_responded_at === null) {
            $updateData['first_responded_at'] = now();
        }
        $service->update($updateData);

        $savedEvidenceSha = null;
        if (is_string($mediaPath) && $mediaPath !== '') {
            $savedEvidenceSha = $this->saveOperatorEvidence($service, $mediaPath);
        }

        // Send WA to citizen & capture outbound message_id
        $waSent = false;
        $outboundMsgId = null;
        if (! empty($service->whatsapp)) {
            try {
                $waType = ($oldStatus === $targetStatus) ? 'wa_reply' : 'status_update';
                $waBody = $this->buildWaMessage($service->fresh(), $waType);
                $res = WhatsAppManager::driver()->sendMessage($service->whatsapp, $waBody);
                $waSent = (bool) ($res['success'] ?? false);
                $outboundMsgId = data_get($res, 'data.results.message_id')
                    ?? data_get($res, 'data.message_id')
                    ?? data_get($res, 'message_id');
            } catch (\Throwable $e) {
                Log::error('[OperatorComplaintReply] Gagal kirim WA ke pelapor: '.$e->getMessage());
            }
        }

        // 3-LAYER LEGAL AUDIT TRAIL (append-only)
        PublicServiceHistory::create([
            'public_service_id' => $service->id,
            'user_id' => null,
            'status_from' => $oldStatus,
            'status_to' => $targetStatus,
            'comment' => "Diproses via Reply WA oleh {$auth['actor_name']} ({$phone})",
            'action_type' => 'wa_operator_reply',
            'metadata' => [
                'actor_phone' => $phone,
                'actor_name' => $auth['actor_name'],
                'raw_input' => $rawInput,
                'inbound_wa_message_id' => $inboundMsgId ?: null,
                'ai_draft' => $usedAi ? $aiDraft : null,
                'final_sent_text' => $finalText,
                'confirm_wa_message_id' => $confirmMsgId ?: null,
                'confirmed_at' => now('Asia/Jakarta')->toIso8601String(),
                'outbound_wa_message_id' => $outboundMsgId,
                'wa_sent' => $waSent,
                'evidence_sha256' => $savedEvidenceSha,
            ],
        ]);

        $session->clear();

        $deliveryLine = $waSent
            ? 'Notifikasi WhatsApp *BERHASIL terkirim* ke pelapor.'
            : 'PERHATIAN: Status tersimpan, tetapi pengiriman WA ke pelapor *GAGAL* — silakan hubungi pelapor secara manual.';

        return [
            'success' => true,
            'intent' => 'operator_complaint_sent',
            'reply' => "*ADUAN DIPERBARUI — LAPOR-{$service->tracking_code}*\n\n".
                "• Status: *{$service->fresh()->status_label}*\n".
                "• {$deliveryLine}\n".
                '• Jejak persetujuan & riwayat telah dicatat di sistem.',
            'state_update' => null,
        ];
    }

    protected function resolveComplaintFromReply(string $repliedId, string $quotedText): ?PublicService
    {
        // Layer 1: Exact GOWA stanzaId / wa_message_id match
        if ($repliedId !== '') {
            $link = WaComplaintMessageLink::where('wa_message_id', $repliedId)
                ->where('actor_type', 'operator')
                ->latest('id')
                ->first();
            if ($link && $link->service) {
                return $link->service;
            }
        }

        // Layer 2: Fallback parse tracking code from quoted message text (LAPOR-XXXXXX)
        if ($quotedText !== '' && preg_match('/LAPOR-([A-Z0-9]{6,8})/i', $quotedText, $m)) {
            $code = strtoupper($m[1]);

            return PublicService::where('category', PublicService::CATEGORY_PENGADUAN)
                ->whereRaw('UPPER(tracking_code) = ?', [$code])
                ->first();
        }

        return null;
    }

    /**
     * @return array{authorized: bool, is_super_admin: bool, actor_name: string}
     */
    protected function authorizeOperator(string $phone): array
    {
        $norm = PhoneNormalizer::toIndonesian($phone, true);
        if ($norm === '') {
            return ['authorized' => false, 'is_super_admin' => false, 'actor_name' => ''];
        }

        // Check Trusted Numbers (Super Admin / Editor) — supports both phone_number & WhatsApp @lid
        $trusted = AiTrustedNumber::findActiveByPhone($phone) ?? AiTrustedNumber::findActiveByPhone($norm);
        if ($trusted && in_array($trusted->role, [AiTrustedNumber::ROLE_SUPER_ADMIN, AiTrustedNumber::ROLE_EDITOR], true)) {
            return [
                'authorized' => true,
                'is_super_admin' => $trusted->role === AiTrustedNumber::ROLE_SUPER_ADMIN,
                'actor_name' => $trusted->name,
            ];
        }

        // Check Profile complaint operator numbers (primary + backups)
        $profile = appProfile();
        $allowed = [];
        if ($profile) {
            if (! empty($profile->whatsapp_complaint)) {
                $allowed[] = PhoneNormalizer::toIndonesian((string) $profile->whatsapp_complaint, true);
            }
            if (! empty($profile->whatsapp_complaint_backup)) {
                foreach (preg_split('/[,;\s]+/', (string) $profile->whatsapp_complaint_backup) ?: [] as $bp) {
                    $allowed[] = PhoneNormalizer::toIndonesian($bp, true);
                }
            }
        }
        $settings = WahaN8nSetting::getSettings();
        if ($settings && ! empty($settings->operator_number)) {
            $allowed[] = PhoneNormalizer::toIndonesian((string) $settings->operator_number, true);
        }

        if (in_array($norm, array_filter($allowed), true)) {
            return [
                'authorized' => true,
                'is_super_admin' => false,
                'actor_name' => 'Operator Pengaduan',
            ];
        }

        return ['authorized' => false, 'is_super_admin' => false, 'actor_name' => ''];
    }

    protected function saveOperatorEvidence(PublicService $service, string $mediaPath): ?string
    {
        try {
            $bytes = app(WaMediaDownloader::class)->fetchBytes($mediaPath);
            if (! $bytes || strlen($bytes) > 5 * 1024 * 1024) {
                return null;
            }

            $mime = 'image/jpeg';
            $ext = 'jpg';
            $imgInfo = @getimagesizefromstring($bytes);
            if ($imgInfo !== false && ! empty($imgInfo['mime'])) {
                $mime = strtolower((string) $imgInfo['mime']);
                $ext = match ($mime) {
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                    default => 'jpg',
                };
            } elseif (str_starts_with($bytes, '%PDF-')) {
                $mime = 'application/pdf';
                $ext = 'pdf';
            } else {
                return null;
            }

            $destDir = 'private/pengaduan/'.now('Asia/Jakarta')->format('Y/m').'/'.$service->id;
            $destRel = $destDir.'/operator_'.Str::uuid()->toString().'.'.$ext;

            Storage::disk('local')->put($destRel, $bytes);
            $sha256 = hash('sha256', $bytes);

            PublicServiceAttachment::create([
                'public_service_id' => $service->id,
                'label' => 'Bukti Tindak Lanjut Operator (WA)',
                'file_path' => $destRel,
                'original_name' => 'operator_bukti.'.$ext,
                'file_type' => $mime,
                'file_sha256' => $sha256,
                'uploaded_by_role' => 'operator',
            ]);

            return $sha256;
        } catch (\Throwable $e) {
            Log::warning('[OperatorComplaintReply] Gagal simpan foto bukti operator: '.$e->getMessage());

            return null;
        }
    }
}

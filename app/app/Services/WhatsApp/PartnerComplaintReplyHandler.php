<?php

namespace App\Services\WhatsApp;

use App\Models\ComplaintDisposition;
use App\Models\ComplaintPartner;
use App\Models\PublicServiceAttachment;
use App\Models\PublicServiceHistory;
use App\Models\WaComplaintMessageLink;
use App\Services\ApplicationProfileService;
use App\Traits\HasWhatsAppNotifications;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Handles natural-language WhatsApp replies from registered regional partners
 * (Kades, Polsek, Koramil, Puskesmas, Bidan Desa, KUA, Diknas, MUI, etc.).
 * Zero-login closed-loop: partner replies to the disposition card -> logged in dashboard -> operator notified.
 */
class PartnerComplaintReplyHandler
{
    use HasWhatsAppNotifications;

    public function tryHandle(
        string $phone,
        string $message,
        ?string $mediaPath = null,
        bool $hasMedia = false,
        string $msgId = '',
        string $repliedId = '',
        string $quotedText = ''
    ): ?array {
        $partner = ComplaintPartner::findActiveByPhone($phone);
        if (! $partner) {
            return null;
        }

        $disposition = $this->resolveDisposition($partner, $repliedId, $quotedText, $message);
        if (! $disposition || ! $disposition->service) {
            return null;
        }

        $rawText = trim($message);
        if ($rawText === '[PHOTO_UPLOAD]') {
            $rawText = 'Terlampir foto bukti tindak lanjut dari mitra.';
        }

        $lower = mb_strtolower($rawText);
        $newStatus = ComplaintDisposition::STATUS_DIPROSES;
        $now = now();

        if (preg_match('/\b(selesai|beres|tuntas|sudah\s+ditangani|sudah\s+selesai|sudah\s+dibantu|sudah\s+diperbaiki)\b/u', $lower)) {
            $newStatus = ComplaintDisposition::STATUS_SELESAI;
        } elseif (preg_match('/\b(tolak|bukan\s+kewenangan|salah\s+alamat|tidak\s+sesuai)\b/u', $lower)) {
            $newStatus = ComplaintDisposition::STATUS_DITOLAK;
        } elseif (mb_strlen($rawText) <= 25 && preg_match('/\b(siap|terima|diterima|oke|ok|baik|acc)\b/u', $lower)) {
            $newStatus = ComplaintDisposition::STATUS_DITERIMA;
        }

        $evidencePath = $disposition->partner_evidence_path;
        $evidenceSha = $disposition->partner_evidence_sha256;
        if ($hasMedia && $mediaPath) {
            $saved = $this->savePartnerEvidence($disposition, $mediaPath);
            if ($saved) {
                $evidencePath = $saved['path'];
                $evidenceSha = $saved['sha256'];
            }
        }

        $updates = [
            'status' => $newStatus,
            'raw_partner_input' => $rawText,
            'partner_response' => $rawText,
            'partner_evidence_path' => $evidencePath,
            'partner_evidence_sha256' => $evidenceSha,
        ];
        if ($disposition->acknowledged_at === null) {
            $updates['acknowledged_at'] = $now;
        }
        if ($newStatus === ComplaintDisposition::STATUS_SELESAI && $disposition->resolved_at === null) {
            $updates['resolved_at'] = $now;
        }
        $disposition->update($updates);

        $service = $disposition->service;
        PublicServiceHistory::create([
            'public_service_id' => $service->id,
            'user_id' => null,
            'status_from' => $service->status,
            'status_to' => $service->status,
            'comment' => "Balasan Mitra {$partner->name} ({$partner->institution_name}): {$rawText}",
            'action_type' => 'partner_wa_reply',
            'metadata' => [
                'disposition_id' => $disposition->id,
                'dispatch_code' => $disposition->dispatch_code,
                'partner_id' => $partner->id,
                'partner_name' => $partner->name,
                'partner_phone' => $phone,
                'disposition_status' => $newStatus,
                'raw_input' => $rawText,
                'inbound_wa_message_id' => $msgId ?: null,
                'evidence_sha256' => $evidenceSha,
            ],
        ]);

        // Notify Kecamatan Complaint Operator(s) so they can forward result to citizen (1-door communication)
        $this->notifyOperatorsOfPartnerReply($disposition->fresh(['service.desa', 'partner']));

        return [
            'success' => true,
            'intent' => 'partner_complaint_reply_recorded',
            'reply' => "*TERIMA KASIH — LAPORAN MITRA TERCATAT*\n\n".
                "• Kode Disposisi: `DISP-{$disposition->dispatch_code}`\n".
                "• Status Tercatat: *{$disposition->fresh()->status_label}*\n".
                ($evidenceSha ? "• Foto bukti tersimpan dengan jejak digital SHA-256.\n" : '').
                "\nOperator Kecamatan sudah diberi tahu untuk meneruskan perkembangan ini kepada pelapor.",
            'state_update' => null,
        ];
    }

    protected function resolveDisposition(
        ComplaintPartner $partner,
        string $repliedId,
        string $quotedText,
        string $message
    ): ?ComplaintDisposition {
        if ($repliedId !== '') {
            $link = WaComplaintMessageLink::where('wa_message_id', $repliedId)
                ->where('actor_type', 'partner')
                ->latest('id')
                ->first();
            if ($link && $link->disposition_id) {
                return ComplaintDisposition::with('service')->find($link->disposition_id);
            }
        }

        foreach ([$quotedText, $message] as $txt) {
            if ($txt !== '' && preg_match('/DISP-([A-Z0-9]{6})/i', $txt, $m)) {
                return ComplaintDisposition::with('service')
                    ->where('dispatch_code', strtoupper($m[1]))
                    ->where('complaint_partner_id', $partner->id)
                    ->first();
            }
        }

        return null;
    }

    protected function notifyOperatorsOfPartnerReply(ComplaintDisposition $disposition): void
    {
        try {
            $service = $disposition->service;
            $partner = $disposition->partner;
            if (! $service || ! $partner) {
                return;
            }

            $operatorPhones = $this->resolveOperatorPhones($service);
            if (empty($operatorPhones)) {
                return;
            }

            $baseUrl = rtrim((string) app(ApplicationProfileService::class)->getPublicUrl(), '/');
            $detailUrl = "{$baseUrl}/kecamatan/pelayanan/pengaduan/{$service->id}";

            $msg = "*UPDATE DARI MITRA WILAYAH*\n";
            $msg .= "ID: `LAPOR-{$service->tracking_code}` (`DISP-{$disposition->dispatch_code}`)\n";
            $msg .= "──────────────────\n";
            $msg .= "• *Mitra:* {$partner->name} ({$partner->institution_name})\n";
            $msg .= "• *Status Mitra:* *{$disposition->status_label}*\n";
            $msg .= "• *Laporan Mitra:* {$disposition->partner_response}\n";
            if ($disposition->partner_evidence_sha256) {
                $msg .= "• *Lampiran:* 1 foto bukti tersimpan di dashboard.\n";
            }
            $msg .= "──────────────────\n\n";
            $msg .= "_Cukup klik *Reply* pesan ini untuk langsung mengabari/menutup aduan ke pelapor (atau buka {$detailUrl})._";

            $driver = WhatsAppManager::driver();
            foreach ($operatorPhones as $opPhone) {
                $res = $driver->sendMessage($opPhone, $msg);
                $waMsgId = data_get($res, 'data.results.message_id')
                    ?? data_get($res, 'data.message_id')
                    ?? data_get($res, 'message_id');

                if (is_string($waMsgId) && trim($waMsgId) !== '') {
                    WaComplaintMessageLink::create([
                        'wa_message_id' => trim($waMsgId),
                        'phone' => $opPhone,
                        'actor_type' => 'operator',
                        'public_service_id' => $service->id,
                        'disposition_id' => $disposition->id,
                        'created_at' => now(),
                    ]);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('[PartnerComplaintReply] Gagal kirim notif ke operator: '.$e->getMessage());
        }
    }

    /**
     * @return array{path: string, sha256: string}|null
     */
    protected function savePartnerEvidence(ComplaintDisposition $disposition, string $mediaPath): ?array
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

            $destDir = 'private/pengaduan/'.now('Asia/Jakarta')->format('Y/m').'/'.$disposition->public_service_id;
            $destRel = $destDir.'/mitra_'.$disposition->id.'_'.Str::uuid()->toString().'.'.$ext;

            Storage::disk('local')->put($destRel, $bytes);
            $sha256 = hash('sha256', $bytes);

            PublicServiceAttachment::create([
                'public_service_id' => $disposition->public_service_id,
                'label' => 'Bukti Tindak Lanjut Mitra ('.($disposition->partner?->name ?? 'Mitra').')',
                'file_path' => $destRel,
                'original_name' => 'mitra_bukti.'.$ext,
                'file_type' => $mime,
                'file_sha256' => $sha256,
                'uploaded_by_role' => 'mitra',
            ]);

            return ['path' => $destRel, 'sha256' => $sha256];
        } catch (\Throwable $e) {
            Log::warning('[PartnerComplaintReply] Gagal simpan bukti mitra: '.$e->getMessage());

            return null;
        }
    }
}

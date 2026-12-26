<?php

namespace App\Services\WhatsApp;

use App\Models\ComplaintDisposition;
use App\Models\ComplaintPartner;
use App\Models\PublicService;
use App\Models\PublicServiceHistory;
use App\Models\WaComplaintMessageLink;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class ComplaintDispositionService
{
    /**
     * Suggest relevant active partners based on complaint desa_id and text keywords.
     *
     * @return Collection<int, ComplaintPartner>
     */
    public function suggestPartners(PublicService $service): Collection
    {
        if ($service->is_sensitive) {
            return collect();
        }

        $text = mb_strtolower((string) $service->uraian.' '.(string) $service->jenis_layanan);
        $targetRoles = [];

        if (preg_match('/\b(hamil|persalinan|melahirkan|stunting|balita|posyandu|imunisasi|bidan|bayi)\b/u', $text)) {
            $targetRoles[] = 'bidan_desa';
            $targetRoles[] = 'puskesmas';
        }
        if (preg_match('/\b(puskesmas|dokter|ambulans|ambulance|dbd|wabah|sakit|berobat|kesehatan|rujukan)\b/u', $text)) {
            $targetRoles[] = 'puskesmas';
        }
        if (preg_match('/\b(polisi|polsek|maling|pencurian|begal|keributan|tawuran|laka|kecelakaan|kehilangan|kamtibmas|narkoba|kriminal)\b/u', $text)) {
            $targetRoles[] = 'polsek';
        }
        if (preg_match('/\b(banjir|longsor|pohon\s+tumbang|bencana|kebakaran|babinsa|koramil|darurat)\b/u', $text)) {
            $targetRoles[] = 'koramil';
            $targetRoles[] = 'kades';
        }
        if (preg_match('/\b(nikah|rujuk|kua|buku\s+nikah|wakaf|penghulu)\b/u', $text)) {
            $targetRoles[] = 'kua';
        }
        if (preg_match('/\b(sekolah|sd\b|smp\b|sma\b|guru|siswa|murid|pip\b|beasiswa|pendidikan|ppdb|zonasi)\b/u', $text)) {
            $targetRoles[] = 'diknas';
        }
        if (preg_match('/\b(mui|masjid|mushola|agama|keagamaan|kerukunan|ulama|pengajian)\b/u', $text)) {
            $targetRoles[] = 'mui';
        }
        if (empty($targetRoles) || $service->desa_id) {
            $targetRoles[] = 'kades';
        }

        $targetRoles = array_values(array_unique($targetRoles));

        return ComplaintPartner::with('desa')
            ->where('is_active', true)
            ->whereIn('role_type', $targetRoles)
            ->where(function ($q) use ($service) {
                $q->whereNull('desa_id');
                if ($service->desa_id) {
                    $q->orWhere('desa_id', $service->desa_id);
                }
            })
            ->orderByRaw('CASE WHEN desa_id IS NOT NULL THEN 0 ELSE 1 END')
            ->limit(6)
            ->get();
    }

    /**
     * Dispatch a complaint to one or more partners via WhatsApp and log disposition records.
     *
     * @param  array<int, int|string>  $partnerIds
     * @return array{sent: int, failed: int, dispositions: array<int, ComplaintDisposition>}
     */
    public function dispatchToPartners(
        PublicService $service,
        array $partnerIds,
        ?string $instructionNote = null,
        ?int $dispatchedByUserId = null
    ): array {
        if ($service->is_sensitive) {
            throw new \InvalidArgumentException('Aduan sensitif (Rahasia Pimpinan) dilarang didisposisikan ke mitra eksternal.');
        }

        $partners = ComplaintPartner::where('is_active', true)
            ->whereIn('id', $partnerIds)
            ->get();

        if ($partners->isEmpty()) {
            throw new \InvalidArgumentException('Pilih minimal 1 mitra wilayah yang aktif.');
        }

        $hideIdentity = in_array($service->privacy_type, [PublicService::PRIVACY_ANONIM, PublicService::PRIVACY_RAHASIA], true);
        $regionName = strtoupper(appProfile()->region_name ?? 'KECAMATAN');
        $desaLabel = $service->desa?->nama_desa ? "Desa {$service->desa->nama_desa}" : 'Umum / Kecamatan';
        $urgencyLabel = strtoupper((string) ($service->urgency ?? 'normal'));
        $reporterDisplay = $hideIdentity ? 'DIRAHASIAKAN OLEH KECAMATAN' : ($service->nama_pemohon ?? 'Warga');

        $sent = 0;
        $failed = 0;
        $createdDispositions = [];
        $driver = WhatsAppManager::driver();

        foreach ($partners as $partner) {
            $code = ComplaintDisposition::generateDispatchCode();

            $msg = "*DISPOSISI PENGADUAN — KECAMATAN {$regionName}*\n";
            $msg .= "Kode: `DISP-{$code}` | Prioritas: *{$urgencyLabel}*\n";
            $msg .= "──────────────────\n";
            $msg .= "• *Yth:* {$partner->name} ({$partner->institution_name})\n";
            $msg .= "• *Lokasi:* {$desaLabel}\n";
            $msg .= "• *Pelapor:* {$reporterDisplay}\n";
            $msg .= "• *Uraian Aduan:*\n{$service->uraian}\n";
            if ($instructionNote && trim($instructionNote) !== '') {
                $msg .= "\n• *Arahan Kecamatan:* ".trim($instructionNote)."\n";
            }
            $msg .= "──────────────────\n\n";
            $msg .= "*Cara Lapor Perkembangan (Tanpa Login):*\n";
            $msg .= "Cukup klik *Reply* pada pesan ini dengan bahasa biasa (mis. _\"sedang kami cek ke lokasi\"_ atau _\"sudah selesai ditangani\"_ + boleh kirim foto bukti).\n\n";
            $msg .= '_Komunikasi ke pelapor tetap satu pintu melalui Kecamatan._';

            $res = ['success' => false];
            try {
                $res = $driver->sendMessage($partner->whatsapp_number, $msg);
            } catch (\Throwable $e) {
                Log::error('[ComplaintDisposition] Gagal kirim WA mitra: '.$e->getMessage());
            }

            $waMsgId = data_get($res, 'data.results.message_id')
                ?? data_get($res, 'data.message_id')
                ?? data_get($res, 'message_id');

            $disp = ComplaintDisposition::create([
                'public_service_id' => $service->id,
                'complaint_partner_id' => $partner->id,
                'dispatch_code' => $code,
                'partner_wa_message_id' => is_string($waMsgId) ? trim($waMsgId) : null,
                'dispatched_by' => $dispatchedByUserId,
                'instruction_note' => $instructionNote ? trim($instructionNote) : null,
                'hide_reporter_identity' => $hideIdentity,
                'status' => ComplaintDisposition::STATUS_DIKIRIM,
                'dispatched_at' => now(),
            ]);

            if (is_string($waMsgId) && trim($waMsgId) !== '') {
                WaComplaintMessageLink::create([
                    'wa_message_id' => trim($waMsgId),
                    'phone' => $partner->whatsapp_number,
                    'actor_type' => 'partner',
                    'public_service_id' => $service->id,
                    'disposition_id' => $disp->id,
                    'created_at' => now(),
                ]);
            }

            if ($res['success'] ?? false) {
                $sent++;
            } else {
                $failed++;
            }

            $createdDispositions[] = $disp;
        }

        // Update complaint status to diproses if still menunggu_verifikasi
        $oldStatus = $service->status;
        $updates = ['handled_at' => now()];
        if ($service->status === PublicService::STATUS_MENUNGGU) {
            $updates['status'] = PublicService::STATUS_DIPROSES;
        }
        if ($service->first_responded_at === null) {
            $updates['first_responded_at'] = now();
        }
        if ($dispatchedByUserId) {
            $updates['handled_by'] = $dispatchedByUserId;
        }
        $service->update($updates);

        $partnerNames = $partners->pluck('name')->implode(', ');
        PublicServiceHistory::create([
            'public_service_id' => $service->id,
            'user_id' => $dispatchedByUserId,
            'status_from' => $oldStatus,
            'status_to' => $service->fresh()->status,
            'comment' => "Disposisi dikirim ke: {$partnerNames}".($instructionNote ? " | Arahan: {$instructionNote}" : ''),
            'action_type' => 'disposition',
            'metadata' => [
                'partner_ids' => $partners->pluck('id')->all(),
                'partner_names' => $partnerNames,
                'sent' => $sent,
                'failed' => $failed,
                'hide_reporter_identity' => $hideIdentity,
            ],
        ]);

        return ['sent' => $sent, 'failed' => $failed, 'dispositions' => $createdDispositions];
    }
}

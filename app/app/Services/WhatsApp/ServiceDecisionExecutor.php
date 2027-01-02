<?php

namespace App\Services\WhatsApp;

use App\Actions\Pelayanan\UpdatePublicServiceStatusAction;
use App\Models\AiTrustedNumber;
use App\Models\ComplaintDisposition;
use App\Models\ComplaintPartner;
use App\Models\PublicService;
use App\Models\PublicServiceHistory;
use App\Models\User;
use App\Models\WaComplaintMessageLink;
use App\Models\WaDecisionMessageLink;
use App\Models\WhatsappSession;
use App\Services\ApplicationProfileService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Atomic executor for unified WhatsApp decision card replies (2-stage Camat sign,
 * ready-pickup, PDF TTE delivery, and complaint triage/disposition).
 */
class ServiceDecisionExecutor
{
    public function __construct(
        protected AiManagerDispatcher $dispatcher,
        protected UpdatePublicServiceStatusAction $statusAction
    ) {}

    /**
     * Validate & stage a card reply into STATE_CONFIRM_L2 (5-minute TTL).
     *
     * @param  array{action: ?string, note: string, target: string}  $parsed
     * @return array<string, mixed>|null
     */
    public function stageCardReply(
        AiTrustedNumber $trusted,
        WaDecisionMessageLink $link,
        array $parsed,
        WhatsappSession $session,
        ?string $mediaPath = null
    ): ?array {
        $action = $parsed['action'] ?? null;
        if ($action === null) {
            return null;
        }

        $stage = $this->extractStage($link->decision_group_key);
        $isComplaint = $link->subject_type === 'complaint' || $stage === 'complaint';

        if (! $trusted->canExecuteMutation()) {
            return [
                'success' => false,
                'intent' => 'ai_manager_user_unlinked',
                'reply' => 'Akses ditolak: nomor WA Anda belum ditautkan ke akun pengguna aktif di Dashboard untuk menjalankan perubahan status.',
                'state_update' => null,
            ];
        }

        $note = trim((string) ($parsed['note'] ?? ''));
        $target = trim((string) ($parsed['target'] ?? ''));

        // Mandatory notes for destructive / citizen-facing answers
        if ($action === 'reject' && mb_strlen($note) < 3) {
            return [
                'success' => false,
                'intent' => 'ai_manager_note_required',
                'reply' => 'Alasan penolakan wajib diisi. Contoh: balas kartu dengan *3 berkas belum lengkap*',
                'state_update' => null,
            ];
        }
        if ($action === 'option_2' && mb_strlen($note) < 3) {
            $example = $isComplaint ? '*2 sudah diperiksa petugas di lokasi*' : '*2 mohon unggah ulang KK asli*';

            return [
                'success' => false,
                'intent' => 'ai_manager_note_required',
                'reply' => "Catatan/tanggapan wajib diisi. Contoh: balas kartu dengan {$example}",
                'state_update' => null,
            ];
        }
        if ($isComplaint && $action === 'disposition' && $target === '') {
            return [
                'success' => false,
                'intent' => 'ai_manager_target_required',
                'reply' => 'Nama mitra wajib diisi. Contoh: balas kartu dengan *4 PLN* atau *4 Puskesmas*',
                'state_update' => null,
            ];
        }

        $service = PublicService::with('desa')->find($link->subject_id);
        if (! $service) {
            return [
                'success' => false,
                'intent' => 'ai_manager_not_found',
                'reply' => 'Data berkas tidak ditemukan atau sudah dihapus.',
                'state_update' => null,
            ];
        }

        $label = $this->describeAction($stage, $action, $note, $target, $service);

        $session->state = AiManagerRouter::STATE_CONFIRM_L2;
        $session->temp_data = [
            'action' => 'card_decision',
            'wa_message_id' => $link->wa_message_id,
            'decision_group_key' => $link->decision_group_key,
            'subject_type' => $link->subject_type,
            'subject_id' => $link->subject_id,
            'stage' => $stage,
            'decision_action' => $action,
            'note' => $note,
            'target' => $target,
            'media_path' => $mediaPath,
            'expires_at_ts' => now()->timestamp + AiManagerRouter::CONFIRM_TTL_SECONDS,
        ];
        $session->save();

        return [
            'success' => true,
            'intent' => 'ai_manager_confirm_l2',
            'reply' => "*KONFIRMASI TINDAKAN*\n".
                "• Kode: *{$service->tracking_code}*\n".
                "• Pemohon: {$service->nama_pemohon}\n".
                "• Tindakan: *{$label}*\n\n".
                'Balas *YA* dalam 5 menit untuk menjalankan, atau *BATAL* untuk membatalkan.',
            'state_update' => AiManagerRouter::STATE_CONFIRM_L2,
        ];
    }

    /**
     * Execute a previously staged card decision inside an atomic locked transaction.
     *
     * @param  array<string, mixed>  $pending
     * @return array{success: bool, message: string}
     */
    public function executeStagedDecision(AiTrustedNumber $trusted, array $pending): array
    {
        $groupKey = (string) ($pending['decision_group_key'] ?? '');
        $subjectId = (int) ($pending['subject_id'] ?? 0);
        $stage = (string) ($pending['stage'] ?? 'stage1');
        $action = (string) ($pending['decision_action'] ?? '');
        $note = (string) ($pending['note'] ?? '');
        $target = (string) ($pending['target'] ?? '');
        $mediaPath = isset($pending['media_path']) ? (string) $pending['media_path'] : null;

        if ($groupKey === '' || $subjectId <= 0 || $action === '') {
            return ['success' => false, 'message' => 'Data konfirmasi tidak lengkap.'];
        }

        $actor = $trusted->user()->first();
        $postHook = null;

        $result = DB::transaction(function () use ($trusted, $actor, $groupKey, $subjectId, $stage, $action, $note, $target, $mediaPath, &$postHook) {
            $links = WaDecisionMessageLink::where('decision_group_key', $groupKey)
                ->lockForUpdate()
                ->get();

            $already = $links->first(fn (WaDecisionMessageLink $l) => $l->resolved_at !== null);
            if ($already) {
                return [
                    'success' => true,
                    'message' => "Kartu ini sudah diputus sebelumnya ({$already->resolution_action}). Tidak ada tindakan ganda dijalankan.",
                ];
            }

            $service = PublicService::with('desa')->find($subjectId);
            if (! $service) {
                return ['success' => false, 'message' => 'Data layanan tidak ditemukan.'];
            }

            if ($stage === 'complaint') {
                $exec = $this->executeComplaintDecision($trusted, $actor, $service, $action, $note, $target, $postHook);
            } else {
                $exec = $this->executeServiceDecision($trusted, $actor, $service, $stage, $action, $note, $mediaPath, $postHook);
            }

            if ($exec['success']) {
                WaDecisionMessageLink::where('decision_group_key', $groupKey)->update([
                    'resolved_at' => now(),
                    'resolved_by_trusted_id' => $trusted->id,
                    'resolution_action' => $action,
                ]);
            }

            return $exec;
        });

        if (is_callable($postHook)) {
            try {
                $postHook();
            } catch (\Throwable $e) {
                Log::warning('[ServiceDecisionExecutor] Post-commit hook error: '.$e->getMessage());
            }
        }

        return $result;
    }

    /**
     * @return array{success: bool, message: string}
     */
    protected function executeServiceDecision(
        AiTrustedNumber $trusted,
        ?User $actor,
        PublicService $service,
        string $stage,
        string $action,
        string $note,
        ?string $mediaPath,
        mixed &$postHook
    ): array {
        $routing = $this->dispatcher->resolveServiceRouting($service);
        $actorName = $trusted->name;

        if ($action === 'approve') {
            if ($stage === 'stage1') {
                $this->statusAction->execute($service, [
                    'status' => PublicService::STATUS_DIPROSES,
                    'internal_notes' => "Disetujui tahap 1 oleh {$actorName} via WhatsApp.".(($note !== '') ? " Catatan: {$note}" : ''),
                ], null, $actor);

                if ($routing['requires_camat_sign']) {
                    $postHook = function () use ($service, $actorName, $note) {
                        $this->dispatcher->dispatchCamatSignStage2($service->fresh(['desa']), $actorName, $note);
                    };

                    return [
                        'success' => true,
                        'message' => "Berkas *{$service->tracking_code}* disetujui. Kartu Permohonan ACC/TTD otomatis dikirim ke WA Camat.",
                    ];
                }

                $postHook = fn () => $this->notifyCitizen(
                    $service->fresh(),
                    "Permohonan *{$service->jenis_layanan}* (*{$service->tracking_code}*) telah diverifikasi dan sedang diproses petugas."
                );

                return [
                    'success' => true,
                    'message' => "Berkas *{$service->tracking_code}* disetujui dan berstatus *diproses*.",
                ];
            }

            // Stage 2: Camat ACC
            $service->update([
                'status' => PublicService::STATUS_DIPROSES,
                'camat_approved_at' => now(),
                'camat_approved_by_trusted_id' => $trusted->id,
                'internal_notes' => "Di-ACC Camat ({$actorName}) via WhatsApp.".(($note !== '') ? " Catatan: {$note}" : ''),
            ]);

            PublicServiceHistory::create([
                'public_service_id' => $service->id,
                'user_id' => $actor?->id,
                'status_from' => $service->status,
                'status_to' => PublicService::STATUS_DIPROSES,
                'comment' => "Di-ACC Camat ({$actorName}) via WhatsApp.",
                'action_type' => 'camat_acc',
            ]);

            $postHook = function () use ($service, $routing, $actorName) {
                $kasiRecipients = $this->dispatcher->resolveRecipientsForScope($routing['scope']);
                $msg = "*ACC CAMAT DITERIMA*\n".
                    "Kode: *{$service->tracking_code}*\n".
                    "• Layanan: {$service->jenis_layanan}\n".
                    "• Pemohon: {$service->nama_pemohon}\n".
                    "• Di-ACC oleh: {$actorName}\n\n".
                    'Surat siap dicetak/diselesaikan. Ketik *SIAP AMBIL* (balas kartu) atau lampirkan PDF ber-TTE.';
                foreach ($kasiRecipients as $k) {
                    $this->safeSend($k->phone_number, $msg);
                }
            };

            return [
                'success' => true,
                'message' => "ACC Camat untuk *{$service->tracking_code}* tercatat. Notifikasi sudah dikirim ke Kasi terkait.",
            ];
        }

        if ($action === 'ready_pickup') {
            $this->statusAction->execute($service, [
                'status' => PublicService::STATUS_SELESAI,
                'completion_type' => 'physical',
                'ready_at' => now(),
                'public_response' => 'Dokumen fisik sudah selesai dan siap diambil di Kantor Kecamatan.',
                'internal_notes' => "Ditandai SIAP AMBIL oleh {$actorName} via WhatsApp.",
            ], null, $actor);

            $fresh = $service->fresh();
            $postHook = fn () => $this->notifyCitizen(
                $fresh,
                "Surat *{$fresh->jenis_layanan}* (*{$fresh->tracking_code}*) telah *SELESAI* dan *SIAP DIAMBIL* di Kantor Kecamatan pada jam kerja.\n\nPenilaian layanan: ".$this->trackUrl($fresh)
            );

            return [
                'success' => true,
                'message' => "Berkas *{$service->tracking_code}* ditandai *SELESAI (Siap Ambil)*. Notifikasi sudah dikirim ke pemohon.",
            ];
        }

        if ($action === 'attach_pdf') {
            $destRel = "private/public_services/results/wa_{$service->id}_".Str::random(10).'.pdf';
            if ($mediaPath !== null && $mediaPath !== '' && Storage::disk('local')->exists($mediaPath)) {
                Storage::disk('local')->copy($mediaPath, $destRel);
            } else {
                $destRel = $mediaPath ?: $destRel;
            }

            $service->update([
                'status' => PublicService::STATUS_SELESAI,
                'completion_type' => 'digital',
                'result_file_path' => $destRel,
                'result_expires_at' => now()->addDays(7),
                'result_downloaded_at' => null,
                'result_download_count' => 0,
                'result_purged_at' => null,
                'responded_at' => now(),
                'handled_by' => $actor?->id,
                'handled_at' => now(),
                'public_response' => 'Dokumen hasil (PDF ber-TTE) telah diterbitkan dan dikirim melalui WhatsApp.',
            ]);

            PublicServiceHistory::create([
                'public_service_id' => $service->id,
                'user_id' => $actor?->id,
                'status_from' => $service->status,
                'status_to' => PublicService::STATUS_SELESAI,
                'comment' => "PDF hasil diunggah via WhatsApp oleh {$actorName}.",
                'action_type' => 'digital_result_wa',
            ]);

            $fresh = $service->fresh();
            $postHook = function () use ($fresh) {
                $downloadUrl = $this->safeDownloadUrl($fresh);
                $this->notifyCitizen(
                    $fresh,
                    "Dokumen *{$fresh->jenis_layanan}* (*{$fresh->tracking_code}*) telah *SELESAI*.\n\nUnduh dokumen PDF resmi (berlaku 7 hari, maks 5x):\n{$downloadUrl}"
                );
            };

            return [
                'success' => true,
                'message' => "Dokumen PDF *{$service->tracking_code}* berhasil disimpan dan dikirim ke pemohon (status *SELESAI*).",
            ];
        }

        if ($action === 'option_2') {
            $oldStatus = $service->status;
            $this->statusAction->execute($service, [
                'status' => PublicService::STATUS_MENUNGGU_KELENGKAPAN,
                'public_response' => $stage === 'camat_sign' ? null : $note,
                'internal_notes' => ($stage === 'camat_sign' ? "Revisi Camat ({$actorName}): " : "Permintaan kelengkapan ({$actorName}): ").$note,
            ], null, $actor);

            if ($stage === 'camat_sign') {
                $postHook = function () use ($service, $routing, $actorName, $note) {
                    $msg = "*REVISI DARI CAMAT*\nKode: *{$service->tracking_code}*\n• Dari: {$actorName}\n• Catatan: {$note}";
                    foreach ($this->dispatcher->resolveRecipientsForScope($routing['scope']) as $k) {
                        $this->safeSend($k->phone_number, $msg);
                    }
                };

                return [
                    'success' => true,
                    'message' => "Permintaan revisi *{$service->tracking_code}* telah diteruskan ke Kasi terkait.",
                ];
            }

            $postHook = fn () => $this->notifyCitizen(
                $service->fresh(),
                "Permohonan *{$service->jenis_layanan}* (*{$service->tracking_code}*) memerlukan kelengkapan berkas:\n• {$note}"
            );

            return [
                'success' => true,
                'message' => "Permintaan kelengkapan *{$service->tracking_code}* telah dikirim ke pemohon (dari {$oldStatus} ke menunggu_kelengkapan).",
            ];
        }

        if ($action === 'reject') {
            $this->statusAction->execute($service, [
                'status' => PublicService::STATUS_DITOLAK,
                'public_response' => $note,
                'internal_notes' => "Ditolak oleh {$actorName} via WhatsApp: {$note}",
            ], null, $actor);

            $postHook = fn () => $this->notifyCitizen(
                $service->fresh(),
                "Mohon maaf, permohonan *{$service->jenis_layanan}* (*{$service->tracking_code}*) belum dapat disetujui.\nAlasan: {$note}"
            );

            return [
                'success' => true,
                'message' => "Permohonan *{$service->tracking_code}* *DITOLAK*. Alasan telah dikirim ke pemohon.",
            ];
        }

        return ['success' => false, 'message' => 'Aksi kartu layanan tidak dikenali.'];
    }

    /**
     * @return array{success: bool, message: string}
     */
    protected function executeComplaintDecision(
        AiTrustedNumber $trusted,
        ?User $actor,
        PublicService $service,
        string $action,
        string $note,
        string $target,
        mixed &$postHook
    ): array {
        $oldStatus = $service->status;
        $actorName = $trusted->name;

        if ($action === 'approve') {
            $service->update([
                'status' => PublicService::STATUS_DIPROSES,
                'handled_by' => $actor?->id,
                'handled_at' => now(),
                'first_responded_at' => $service->first_responded_at ?? now(),
            ]);
            PublicServiceHistory::create([
                'public_service_id' => $service->id,
                'user_id' => $actor?->id,
                'status_from' => $oldStatus,
                'status_to' => PublicService::STATUS_DIPROSES,
                'comment' => "Aduan ditandai DIPROSES oleh {$actorName} via WhatsApp.",
                'action_type' => 'wa_manager_triage',
            ]);
            $postHook = fn () => $this->notifyCitizen(
                $service->fresh(),
                "Laporan Anda (*LAPOR-{$service->tracking_code}*) sedang ditindaklanjuti oleh petugas kami."
            );

            return ['success' => true, 'message' => "Aduan *LAPOR-{$service->tracking_code}* ditandai *DIPROSES*."];
        }

        if ($action === 'option_2') {
            $service->update([
                'status' => PublicService::STATUS_SELESAI,
                'public_response' => $note,
                'responded_at' => now(),
                'first_responded_at' => $service->first_responded_at ?? now(),
                'handled_by' => $actor?->id,
                'handled_at' => now(),
            ]);
            PublicServiceHistory::create([
                'public_service_id' => $service->id,
                'user_id' => $actor?->id,
                'status_from' => $oldStatus,
                'status_to' => PublicService::STATUS_SELESAI,
                'comment' => "Aduan diselesaikan oleh {$actorName} via WhatsApp: {$note}",
                'action_type' => 'wa_manager_resolve',
            ]);
            $postHook = fn () => $this->notifyCitizen(
                $service->fresh(),
                "Laporan Anda (*LAPOR-{$service->tracking_code}*) telah *SELESAI* ditangani.\n\nTanggapan petugas:\n{$note}"
            );

            return ['success' => true, 'message' => "Aduan *LAPOR-{$service->tracking_code}* *SELESAI* dan pelapor sudah dikabari."];
        }

        if ($action === 'reject') {
            $service->update([
                'status' => PublicService::STATUS_DITOLAK,
                'public_response' => $note,
                'responded_at' => now(),
                'handled_by' => $actor?->id,
                'handled_at' => now(),
            ]);
            PublicServiceHistory::create([
                'public_service_id' => $service->id,
                'user_id' => $actor?->id,
                'status_from' => $oldStatus,
                'status_to' => PublicService::STATUS_DITOLAK,
                'comment' => "Aduan ditolak oleh {$actorName} via WhatsApp: {$note}",
                'action_type' => 'wa_manager_reject',
            ]);
            $postHook = fn () => $this->notifyCitizen(
                $service->fresh(),
                "Laporan Anda (*LAPOR-{$service->tracking_code}*) tidak dapat diproses.\nAlasan: {$note}"
            );

            return ['success' => true, 'message' => "Aduan *LAPOR-{$service->tracking_code}* *DITOLAK*."];
        }

        if ($action === 'disposition') {
            $partner = ComplaintPartner::where('is_active', true)
                ->where(function ($q) use ($target) {
                    $q->whereRaw('LOWER(name) LIKE ?', ['%'.strtolower($target).'%'])
                        ->orWhereRaw('LOWER(institution_name) LIKE ?', ['%'.strtolower($target).'%']);
                })
                ->first();

            if (! $partner) {
                return ['success' => false, 'message' => "Mitra \"{$target}\" tidak ditemukan atau tidak aktif."];
            }

            $dispCode = strtoupper(Str::random(6));
            $disp = ComplaintDisposition::create([
                'public_service_id' => $service->id,
                'partner_id' => $partner->id,
                'dispatch_code' => $dispCode,
                'status' => ComplaintDisposition::STATUS_DIKIRIM,
                'dispatched_at' => now(),
                'dispatched_by' => $actor?->id,
            ]);

            $service->update([
                'status' => PublicService::STATUS_DIPROSES,
                'first_responded_at' => $service->first_responded_at ?? now(),
            ]);

            $postHook = function () use ($partner, $disp, $service) {
                $msg = "*DISPOSISI PENGADUAN — DISP-{$disp->dispatch_code}*\n".
                    "Yth. *{$partner->name}* ({$partner->institution_name}),\n".
                    "Mohon tindak lanjut aduan *LAPOR-{$service->tracking_code}*:\n".
                    Str::limit((string) $service->uraian, 260)."\n\n".
                    'Cukup Reply pesan ini dengan perkembangan penanganan. Terima kasih.';
                $res = $this->safeSend($partner->whatsapp_number, $msg);
                $waMsgId = data_get($res, 'data.results.message_id') ?? data_get($res, 'data.message_id') ?? data_get($res, 'message_id');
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
            };

            return [
                'success' => true,
                'message' => "Aduan *LAPOR-{$service->tracking_code}* berhasil didisposisikan ke *{$partner->name}* (DISP-{$dispCode}).",
            ];
        }

        return ['success' => false, 'message' => 'Aksi pengaduan tidak dikenali.'];
    }

    protected function extractStage(string $groupKey): string
    {
        if (str_ends_with($groupKey, ':camat_sign')) {
            return 'camat_sign';
        }
        if (str_starts_with($groupKey, 'complaint:')) {
            return 'complaint';
        }

        return 'stage1';
    }

    protected function describeAction(string $stage, string $action, string $note, string $target, PublicService $service): string
    {
        if ($stage === 'complaint') {
            return match ($action) {
                'approve' => 'Tandai Diproses',
                'option_2' => "Selesai & jawab: {$note}",
                'reject' => "Tolak: {$note}",
                'disposition' => "Disposisi ke mitra: {$target}",
                default => $action,
            };
        }

        return match ($action) {
            'approve' => $stage === 'camat_sign' ? 'ACC / Setujui TTD Camat' : 'Setujui Verifikasi Tahap 1',
            'ready_pickup' => 'Selesai (Surat Fisik Siap Ambil)',
            'attach_pdf' => 'Kirim PDF Hasil & Tandai Selesai',
            'option_2' => $stage === 'camat_sign' ? "Revisi ke Kasi: {$note}" : "Minta Lengkapi: {$note}",
            'reject' => "Tolak: {$note}",
            default => $action,
        };
    }

    protected function notifyCitizen(PublicService $service, string $message): void
    {
        if (empty($service->whatsapp)) {
            return;
        }
        $this->safeSend($service->whatsapp, $message);
    }

    /**
     * @return array<string, mixed>
     */
    protected function safeSend(string $phone, string $message): array
    {
        try {
            return WhatsAppManager::driver()->sendMessage($phone, $message);
        } catch (\Throwable $e) {
            Log::warning('[ServiceDecisionExecutor] Gagal kirim WA: '.$e->getMessage());

            return ['success' => false];
        }
    }

    protected function trackUrl(PublicService $service): string
    {
        $baseUrl = rtrim((string) app(ApplicationProfileService::class)->getPublicUrl(), '/');

        return "{$baseUrl}/layanan?q={$service->tracking_code}";
    }

    protected function safeDownloadUrl(PublicService $service): string
    {
        try {
            return URL::temporarySignedRoute('public.service.download-result', now()->addDays(7), ['service' => $service->id]);
        } catch (\Throwable) {
            return $this->trackUrl($service);
        }
    }
}

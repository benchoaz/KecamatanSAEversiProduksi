<?php

namespace App\Services\WhatsApp;

use App\Models\AiTrustedNumber;
use App\Models\JobVacancy;
use App\Models\Umkm;
use App\Models\UmkmBlastCampaign;
use App\Models\WaDecisionMessageLink;
use App\Models\WhatsappSession;
use App\Models\WorkDirectory;
use App\Services\UmkmBlastingService;
use App\Services\UmkmTakedownService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Atomic executor for `umkm_ekonomi` decision cards:
 * - umkm (UUID via subject_uuid)
 * - work_directory (Jasa Warga)
 * - job_vacancy (Loker + anti-scam warning)
 * - umkm_blast_campaign (publish, schedule, caption revision, L3 PIN takedown, manual takedown complete, studio web)
 */
class EconomyDecisionExecutor
{
    public const SCAM_KEYWORDS = [
        'biaya admin',
        'transfer uang',
        'bayar pendaftaran',
        'biaya pendaftaran',
        'uang jaminan',
        'judi',
        'slot',
        'pinjol',
    ];

    /**
     * Detect suspicious scam indicators inside a JobVacancy listing.
     *
     * @return array<int, string>
     */
    public static function detectScamFlags(JobVacancy $job): array
    {
        $haystack = strtolower($job->title.' '.$job->company_name.' '.$job->description);
        $hits = [];

        foreach (self::SCAM_KEYWORDS as $kw) {
            if (Str::contains($haystack, $kw)) {
                $hits[] = $kw;
            }
        }

        return $hits;
    }

    /**
     * @param  array{action: ?string, note: string, target: string}  $parsed
     * @return array<string, mixed>|null
     */
    public function stageCardReply(
        AiTrustedNumber $trusted,
        WaDecisionMessageLink $link,
        array $parsed,
        WhatsappSession $session
    ): ?array {
        $action = $parsed['action'] ?? null;
        if ($action === null) {
            return null;
        }

        $note = trim((string) ($parsed['note'] ?? ''));
        $subjectType = $link->subject_type;

        // L1 immediate shortcut: defer campaign to web studio
        if ($subjectType === 'umkm_blast_campaign' && $action === 'studio_web') {
            $baseUrl = rtrim((string) (appProfile()->public_url ?: config('app.url', 'https://kecamatanbesuk.web.id')), '/');

            return [
                'success' => true,
                'intent' => 'ai_manager_blast_studio',
                'reply' => "Draf promosi *#BLAST-{$link->subject_id}* ditunda untuk dipoles via Studio Web.\nBuka: {$baseUrl}/kecamatan/umkm/blasting",
                'state_update' => null,
            ];
        }

        if (! $trusted->canExecuteMutation()) {
            return [
                'success' => false,
                'intent' => 'ai_manager_user_unlinked',
                'reply' => 'Akses ditolak: nomor WA Anda belum ditautkan ke akun pengguna aktif di Dashboard.',
                'state_update' => null,
            ];
        }

        if (in_array($action, ['reject', 'option_2'], true) && mb_strlen($note) < 3) {
            $hint = $subjectType === 'umkm_blast_campaign' && $action === 'reject'
                ? '*3 permintaan pemilik UMKM*'
                : ($action === 'option_2' ? '*2 buat caption lebih singkat dan ramah*' : '*3 data belum lengkap*');

            return [
                'success' => false,
                'intent' => 'ai_manager_note_required',
                'reply' => "Alasan/arahan wajib diisi. Contoh: balas kartu dengan {$hint}",
                'state_update' => null,
            ];
        }

        // Blast takedown (`3` / `TARIK`) requires strict Level 3 (Fail-Closed PIN + 3-strike lockout)
        $requiresPin = ($subjectType === 'umkm_blast_campaign' && $action === 'reject');
        if ($requiresPin) {
            if (! $trusted->hasPin()) {
                return [
                    'success' => false,
                    'intent' => 'ai_manager_pin_unset',
                    'reply' => 'Akses ditolak (Fail-Closed): penarikan promosi (takedown) wajib PIN keamanan. Atur PIN terlebih dahulu di Dashboard.',
                    'state_update' => null,
                ];
            }
            if ($trusted->isPinLocked()) {
                return [
                    'success' => false,
                    'intent' => 'ai_manager_pin_locked',
                    'reply' => 'Aksi Level 3 sedang dikunci karena 3x salah PIN. Coba lagi dalam '.$trusted->pinLockRemainingMinutes().' menit.',
                    'state_update' => null,
                ];
            }
        }

        $label = $this->describeAction($subjectType, $action, $note, $link);
        $nextState = $requiresPin ? AiManagerRouter::STATE_CONFIRM_L3_PIN : AiManagerRouter::STATE_CONFIRM_L2;

        $session->updateState($nextState, [
            'action' => 'economy_decision',
            'wa_message_id' => $link->wa_message_id,
            'decision_group_key' => $link->decision_group_key,
            'subject_type' => $subjectType,
            'subject_id' => $link->subject_id,
            'subject_uuid' => $link->subject_uuid,
            'decision_action' => $action,
            'note' => $note,
            'expires_at_ts' => now()->timestamp + AiManagerRouter::CONFIRM_TTL_SECONDS,
        ]);

        $prompt = $requiresPin
            ? 'Balas dengan *PIN Anda* (atau *YA PIN*) dalam 5 menit, atau balas *BATAL*.'
            : 'Balas *YA* dalam 5 menit untuk menjalankan, atau *BATAL* untuk membatalkan.';

        return [
            'success' => true,
            'intent' => $requiresPin ? 'ai_manager_confirm_l3' : 'ai_manager_confirm_l2',
            'reply' => ($requiresPin ? "*KONFIRMASI PENARIKAN PROMOSI (LEVEL 3)*\n" : "*KONFIRMASI EKONOMI / UMKM (LEVEL 2)*\n").
                "• Tindakan: *{$label}*\n\n{$prompt}",
            'state_update' => $nextState,
        ];
    }

    /**
     * @param  array<string, mixed>  $pending
     * @return array{success: bool, message: string}
     */
    public function executeStagedDecision(AiTrustedNumber $trusted, array $pending): array
    {
        $groupKey = (string) ($pending['decision_group_key'] ?? '');
        $subjectType = (string) ($pending['subject_type'] ?? '');
        $subjectId = (int) ($pending['subject_id'] ?? 0);
        $subjectUuid = isset($pending['subject_uuid']) ? (string) $pending['subject_uuid'] : null;
        $action = (string) ($pending['decision_action'] ?? '');
        $note = (string) ($pending['note'] ?? '');

        if ($groupKey === '' || $subjectType === '' || $action === '') {
            return ['success' => false, 'message' => 'Data konfirmasi tidak lengkap.'];
        }

        $actor = $trusted->user()->first();
        $postHook = null;

        $result = DB::transaction(function () use ($trusted, $actor, $groupKey, $subjectType, $subjectId, $subjectUuid, $action, $note, &$postHook) {
            $links = WaDecisionMessageLink::where('decision_group_key', $groupKey)
                ->lockForUpdate()
                ->get();

            $already = $links->first(fn (WaDecisionMessageLink $l) => $l->resolved_at !== null);
            if ($already && ! in_array($action, ['complete_takedown', 'option_2'], true)) {
                return [
                    'success' => true,
                    'message' => "Kartu ini sudah diputus sebelumnya ({$already->resolution_action}). Tidak ada tindakan ganda dijalankan.",
                ];
            }

            $exec = match ($subjectType) {
                'umkm' => $this->executeUmkm($subjectUuid ?: (string) $subjectId, $action, $note, $postHook),
                'work_directory' => $this->executeWorkDirectory($subjectId, $action, $note, $postHook),
                'job_vacancy' => $this->executeJobVacancy($subjectId, $action, $note),
                'umkm_blast_campaign' => $this->executeBlastCampaign($trusted, $actor?->id, $subjectId, $action, $note),
                default => ['success' => false, 'message' => 'Jenis kartu ekonomi tidak dikenali.'],
            };

            if ($exec['success'] && $action !== 'option_2') {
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
                Log::warning('[EconomyDecisionExecutor] Post-commit hook error: '.$e->getMessage());
            }
        }

        return $result;
    }

    /**
     * @return array{success: bool, message: string}
     */
    protected function executeUmkm(string $uuid, string $action, string $note, mixed &$postHook): array
    {
        $umkm = Umkm::find($uuid);
        if (! $umkm) {
            return ['success' => false, 'message' => 'Data UMKM tidak ditemukan.'];
        }

        if ($action === 'approve') {
            $umkm->update([
                'status' => Umkm::STATUS_AKTIF,
                'is_verified' => true,
            ]);

            $baseUrl = rtrim((string) (appProfile()->public_url ?: config('app.url', 'https://kecamatanbesuk.web.id')), '/');
            $portalUrl = "{$baseUrl}/portal-warga/login";
            $etalaseUrl = "{$baseUrl}/go/umkm/".($umkm->slug ?: $umkm->id);

            if (! empty($umkm->no_wa)) {
                $postHook = fn () => $this->safeSend(
                    $umkm->no_wa,
                    "Selamat! Usaha *{$umkm->nama_usaha}* telah *VERIFIKASI & AKTIF* di etalase digital Kecamatan.\n\n".
                    "• Link etalase: {$etalaseUrl}\n".
                    "• Kelola produk mandiri: {$portalUrl}"
                );
            }

            return [
                'success' => true,
                'message' => "UMKM *{$umkm->nama_usaha}* berhasil *diaktifkan & diverifikasi*. Link kelola mandiri telah dikirim ke pemilik.",
            ];
        }

        if ($action === 'option_2') {
            if (! empty($umkm->no_wa)) {
                $postHook = fn () => $this->safeSend(
                    $umkm->no_wa,
                    "Pendaftaran UMKM *{$umkm->nama_usaha}* memerlukan kelengkapan data:\n• {$note}\n\nSilakan perbarui agar dapat segera diaktifkan."
                );
            }

            return [
                'success' => true,
                'message' => "Permintaan kelengkapan untuk UMKM *{$umkm->nama_usaha}* telah dikirim ke pemilik.",
            ];
        }

        if ($action === 'reject') {
            $umkm->update([
                'status' => Umkm::STATUS_NONAKTIF,
                'is_verified' => false,
            ]);
            if (! empty($umkm->no_wa)) {
                $postHook = fn () => $this->safeSend(
                    $umkm->no_wa,
                    "Mohon maaf, pendaftaran UMKM *{$umkm->nama_usaha}* belum dapat disetujui.\nAlasan: {$note}"
                );
            }

            return [
                'success' => true,
                'message' => "UMKM *{$umkm->nama_usaha}* dinonaktifkan/ditolak.",
            ];
        }

        return ['success' => false, 'message' => 'Aksi UMKM tidak dikenali.'];
    }

    /**
     * @return array{success: bool, message: string}
     */
    protected function executeWorkDirectory(int $id, string $action, string $note, mixed &$postHook): array
    {
        $work = WorkDirectory::find($id);
        if (! $work) {
            return ['success' => false, 'message' => 'Data jasa warga tidak ditemukan.'];
        }

        if ($action === 'approve') {
            $work->update(['status' => 'active', 'is_verified' => true]);
            if (! empty($work->contact_phone)) {
                $postHook = fn () => $this->safeSend(
                    $work->contact_phone,
                    "Profil jasa *{$work->job_title}* ({$work->display_name}) telah *VERIFIKASI & AKTIF* di direktori warga Kecamatan."
                );
            }

            return ['success' => true, 'message' => "Jasa *{$work->job_title}* ({$work->display_name}) *diaktifkan*."];
        }

        if ($action === 'reject') {
            $work->update(['status' => 'inactive', 'is_verified' => false]);
            if (! empty($work->contact_phone)) {
                $postHook = fn () => $this->safeSend(
                    $work->contact_phone,
                    "Mohon maaf, pendaftaran jasa *{$work->job_title}* belum dapat diaktifkan.\nAlasan: {$note}"
                );
            }

            return ['success' => true, 'message' => "Jasa *{$work->job_title}* *dinonaktifkan*."];
        }

        return ['success' => false, 'message' => 'Aksi jasa tidak dikenali.'];
    }

    /**
     * @return array{success: bool, message: string}
     */
    protected function executeJobVacancy(int $id, string $action, string $note): array
    {
        $job = JobVacancy::find($id);
        if (! $job) {
            return ['success' => false, 'message' => 'Data lowongan kerja tidak ditemukan.'];
        }

        if ($action === 'approve') {
            $job->update(['is_active' => true]);

            return ['success' => true, 'message' => "Lowongan *{$job->title}* ({$job->company_name}) *diaktifkan*."];
        }

        if ($action === 'reject') {
            $job->update(['is_active' => false]);

            return ['success' => true, 'message' => "Lowongan *{$job->title}* *ditolak/dinonaktifkan*. Alasan: {$note}"];
        }

        return ['success' => false, 'message' => 'Aksi lowongan tidak dikenali.'];
    }

    /**
     * @return array{success: bool, message: string}
     */
    protected function executeBlastCampaign(
        AiTrustedNumber $trusted,
        ?int $actorUserId,
        int $id,
        string $action,
        string $note
    ): array {
        $campaign = UmkmBlastCampaign::with(['umkm', 'product', 'targets'])->find($id);
        if (! $campaign) {
            return ['success' => false, 'message' => 'Kampanye blasting tidak ditemukan.'];
        }

        $blasting = app(UmkmBlastingService::class);

        if ($action === 'approve') {
            $res = $blasting->publishCampaignNow($campaign, $actorUserId);

            return [
                'success' => $res['success'],
                'message' => "*BLAST #BLAST-{$campaign->id}*\n".$res['message'],
            ];
        }

        if ($action === 'schedule') {
            $scheduledAt = $this->parseScheduleTime($note);
            $blasting->scheduleCampaign($campaign, $scheduledAt, $actorUserId);

            return [
                'success' => true,
                'message' => "Kampanye *#BLAST-{$campaign->id}* dijadwalkan tayang otomatis pada *".$scheduledAt->timezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB*.',
            ];
        }

        if ($action === 'option_2') {
            $updated = $blasting->regenerateCaptionWithInstruction($campaign, $note);
            $caps = is_array($updated->captions) ? $updated->captions : [];
            $snippet = Str::limit((string) ($caps['facebook'] ?? $caps['instagram'] ?? ''), 180);

            return [
                'success' => true,
                'message' => "Caption *#BLAST-{$campaign->id}* diperbarui.\nArahan: {$note}\n\nCuplikan baru:\n{$snippet}\n\nBalas kartu dengan *1* untuk tayangkan atau *2 <arahan>* lagi.",
            ];
        }

        if ($action === 'reject') {
            $res = app(UmkmTakedownService::class)->withdrawCampaign($campaign, $trusted->name, $note);
            $auto = implode(', ', $res['auto_deleted'] ?? []) ?: 'Tidak ada';
            $manualCount = count($res['manual_required'] ?? []);
            $manualNote = $manualCount > 0
                ? "\n• Perlu hapus manual: {$manualCount} platform (balas *SELESAI TARIK* setelah dihapus)"
                : '';

            return [
                'success' => true,
                'message' => "Kampanye *#BLAST-{$campaign->id}* berhasil *DITARIK (TAKEDOWN)*.\n• Smart link dinonaktifkan seketika.\n• Terhapus otomatis API: {$auto}{$manualNote}",
            ];
        }

        if ($action === 'complete_takedown') {
            $updated = $campaign->targets()
                ->where('status', 'manual_takedown_required')
                ->update(['status' => 'deleted_manual', 'error_message' => null]);

            $campaign->update(['takedown_completed_at' => now()]);

            return [
                'success' => true,
                'message' => "Penarikan manual *#BLAST-{$campaign->id}* ditutup ({$updated} platform ditandai selesai tarik).",
            ];
        }

        return ['success' => false, 'message' => 'Aksi blasting tidak dikenali.'];
    }

    protected function parseScheduleTime(string $raw): Carbon
    {
        $clean = strtolower(trim($raw));
        $now = Carbon::now('Asia/Jakarta');

        if (preg_match('/(\d{4}-\d{2}-\d{2})\s+(\d{1,2})[:.](\d{2})/', $clean, $m)) {
            return Carbon::createFromFormat('Y-m-d H:i', "{$m[1]} ".sprintf('%02d:%02d', (int) $m[2], (int) $m[3]), 'Asia/Jakarta');
        }

        if (str_contains($clean, 'besok') && preg_match('/(\d{1,2})[:.](\d{2})/', $clean, $m)) {
            return $now->copy()->addDay()->setTime((int) $m[1], (int) $m[2], 0);
        }

        if (preg_match('/(\d{1,2})[:.](\d{2})/', $clean, $m)) {
            $candidate = $now->copy()->setTime((int) $m[1], (int) $m[2], 0);

            return $candidate->isFuture() ? $candidate : $candidate->addDay();
        }

        return $now->copy()->addDay()->setTime(9, 0, 0);
    }

    protected function describeAction(string $subjectType, string $action, string $note, WaDecisionMessageLink $link): string
    {
        $code = $subjectType === 'umkm_blast_campaign' ? "#BLAST-{$link->subject_id}" : ($link->subject_uuid ?: "#{$link->subject_id}");

        return match ($subjectType) {
            'umkm_blast_campaign' => match ($action) {
                'approve' => "TAYANGKAN promosi {$code} ke FB/IG/TikTok Inbox",
                'schedule' => "JADWALKAN {$code} ({$note})",
                'option_2' => "GANTI CAPTION {$code}: {$note}",
                'reject' => "TARIK / TAKEDOWN {$code}: {$note}",
                'complete_takedown' => "Tandai SELESAI TARIK manual {$code}",
                default => "{$action} {$code}",
            },
            default => match ($action) {
                'approve' => "Aktifkan & verifikasi {$subjectType} {$code}",
                'option_2' => "Minta kelengkapan {$code}: {$note}",
                'reject' => "Nonaktifkan/tolak {$code}: {$note}",
                default => "{$action} {$code}",
            },
        };
    }

    protected function safeSend(string $phone, string $message): void
    {
        try {
            WhatsAppManager::driver()->sendMessage($phone, $message);
        } catch (\Throwable $e) {
            Log::warning('[EconomyDecisionExecutor] Gagal kirim WA: '.$e->getMessage());
        }
    }
}

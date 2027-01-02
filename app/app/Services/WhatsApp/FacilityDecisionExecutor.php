<?php

namespace App\Services\WhatsApp;

use App\Actions\Facility\ApproveFacilityBookingAction;
use App\Actions\Facility\RejectFacilityBookingAction;
use App\Models\AiTrustedNumber;
use App\Models\FacilityBooking;
use App\Models\WaDecisionMessageLink;
use App\Models\WhatsappSession;
use Illuminate\Support\Facades\DB;

/**
 * Atomic executor for `facility_booking` WhatsApp decision cards (Step 3 in AiManagerRouter).
 * Operator replies `1` (Setujui) or `2 <alasan>` (Tolak) -> Level 2 confirmation (`YA`).
 */
class FacilityDecisionExecutor
{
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

        if ($action === 'studio_web' || $action === 'reject' && trim((string) ($parsed['note'] ?? '')) === '' && $action === 'reject') {
            // Option 3 ("tunda / tinjau di dashboard") maps to defer when no rejection note given
            if ($action === 'studio_web') {
                return [
                    'success' => true,
                    'intent' => 'ai_manager_facility_deferred',
                    'reply' => "Pengajuan fasilitas *#{$link->subject_id}* ditunda untuk ditinjau di Dashboard Kecamatan.",
                    'state_update' => null,
                ];
            }
        }

        if (! $trusted->canExecuteMutation()) {
            return [
                'success' => false,
                'intent' => 'ai_manager_user_unlinked',
                'reply' => 'Akses ditolak: nomor WA Anda belum ditautkan ke akun pengguna aktif di Dashboard.',
                'state_update' => null,
            ];
        }

        $booking = FacilityBooking::with('facility')->find($link->subject_id);
        if (! $booking) {
            return [
                'success' => false,
                'intent' => 'ai_manager_facility_not_found',
                'reply' => 'Data pengajuan fasilitas tidak ditemukan.',
                'state_update' => null,
            ];
        }

        $note = trim((string) ($parsed['note'] ?? ''));
        $decision = match ($action) {
            'approve' => 'approve',
            'option_2', 'reject' => 'reject',
            default => null,
        };

        if ($decision === null) {
            return [
                'success' => true,
                'intent' => 'ai_manager_facility_deferred',
                'reply' => "Pengajuan *{$booking->booking_code}* ditunda untuk ditinjau di Dashboard Web.",
                'state_update' => null,
            ];
        }

        if ($decision === 'reject' && mb_strlen($note) < 3) {
            return [
                'success' => false,
                'intent' => 'ai_manager_note_required',
                'reply' => 'Alasan penolakan wajib diisi. Contoh: balas kartu dengan *2 fasilitas dipakai agenda kedinasan*',
                'state_update' => null,
            ];
        }

        $label = $decision === 'approve'
            ? "SETUJUI peminjaman {$booking->booking_code} ({$booking->facility?->name} — {$booking->event_title})"
            : "TOLAK peminjaman {$booking->booking_code} dengan alasan: {$note}";

        $session->updateState(AiManagerRouter::STATE_CONFIRM_L2, [
            'action' => 'facility_decision',
            'wa_message_id' => $link->wa_message_id,
            'decision_group_key' => $link->decision_group_key,
            'subject_id' => $booking->id,
            'decision_action' => $decision,
            'note' => $note,
            'expires_at_ts' => now()->timestamp + AiManagerRouter::CONFIRM_TTL_SECONDS,
        ]);

        return [
            'success' => true,
            'intent' => 'ai_manager_confirm_l2',
            'reply' => "*KONFIRMASI PEMINJAMAN FASILITAS (LEVEL 2)*\n• Tindakan: *{$label}*\n\nBalas *YA* dalam 5 menit untuk menjalankan, atau *BATAL* untuk membatalkan.",
            'state_update' => AiManagerRouter::STATE_CONFIRM_L2,
        ];
    }

    /**
     * @param  array<string, mixed>  $pending
     * @return array{success: bool, message: string}
     */
    public function executeStagedDecision(AiTrustedNumber $trusted, array $pending): array
    {
        $groupKey = (string) ($pending['decision_group_key'] ?? '');
        $bookingId = (int) ($pending['subject_id'] ?? 0);
        $decision = (string) ($pending['decision_action'] ?? '');
        $note = (string) ($pending['note'] ?? '');
        $actor = $trusted->user()->first();

        if (! $actor) {
            return ['success' => false, 'message' => 'Akun pengguna petugas tidak ditemukan.'];
        }

        $alreadyResolved = DB::transaction(function () use ($groupKey) {
            $links = WaDecisionMessageLink::where('decision_group_key', $groupKey)->lockForUpdate()->get();

            return $links->first(fn (WaDecisionMessageLink $l) => $l->resolved_at !== null);
        });

        if ($alreadyResolved) {
            return [
                'success' => true,
                'message' => "Kartu peminjaman ini sudah diputus sebelumnya ({$alreadyResolved->resolution_action}).",
            ];
        }

        $booking = FacilityBooking::find($bookingId);
        if (! $booking) {
            return ['success' => false, 'message' => 'Data pengajuan fasilitas tidak ditemukan.'];
        }

        $res = $decision === 'approve'
            ? app(ApproveFacilityBookingAction::class)->execute($booking, $actor, $note !== '' ? $note : 'Disetujui via Kartu Keputusan WA')
            : app(RejectFacilityBookingAction::class)->execute($booking, $actor, $note);

        if ($res['success']) {
            WaDecisionMessageLink::where('decision_group_key', $groupKey)->update([
                'resolved_at' => now(),
                'resolved_by_trusted_id' => $trusted->id,
                'resolution_action' => $decision,
            ]);
        }

        return [
            'success' => $res['success'],
            'message' => $res['message'],
        ];
    }
}

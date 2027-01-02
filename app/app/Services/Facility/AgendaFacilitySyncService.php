<?php

namespace App\Services\Facility;

use App\Models\Agenda;
use App\Models\Facility;
use App\Models\FacilityBooking;
use App\Models\FacilityBookingLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AgendaFacilitySyncService
{
    public function __construct(
        protected FacilityScheduleService $scheduleService,
        protected FacilityBookingCodeGenerator $codeGenerator
    ) {}

    /**
     * Synchronize an Agenda with a Facility internal_block atomically (DB::transaction + lockForUpdate).
     *
     * @return array{success: bool, message?: string, conflicts?: array<int, array<string, string>>}
     */
    public function syncFromAgenda(Agenda $agenda, ?User $actor = null, bool $forceResolveConflicts = false): array
    {
        // If agenda is cancelled or no longer blocks a facility, release any linked internal_block
        if ($agenda->status === Agenda::STATUS_CANCELLED || ! $agenda->blocks_facility_slot || (! $agenda->facility_id && ! $agenda->facility_slug)) {
            $this->releaseFromAgenda($agenda, $actor);

            return ['success' => true];
        }

        $facility = $agenda->facility_id
            ? Facility::find($agenda->facility_id)
            : Facility::where('slug', $agenda->facility_slug)->first();

        if (! $facility) {
            return ['success' => true];
        }

        $startAt = Carbon::parse($agenda->agenda_date->toDateString().' '.$agenda->start_time, 'Asia/Jakarta');
        $endAt = $agenda->end_time
            ? Carbon::parse($agenda->agenda_date->toDateString().' '.$agenda->end_time, 'Asia/Jakarta')
            : $startAt->copy()->addHours(2);

        return DB::transaction(function () use ($agenda, $facility, $startAt, $endAt, $actor, $forceResolveConflicts) {
            // Pessimistic lock on facility row to guarantee zero double-booking race conditions
            $lockedFacility = Facility::whereKey($facility->id)->lockForUpdate()->firstOrFail();

            $check = $this->scheduleService->checkSlotAvailability(
                $lockedFacility,
                $startAt,
                $endAt,
                $agenda->facility_booking_id ? (int) $agenda->facility_booking_id : null,
                true
            );

            $hardConflicts = $check['hard_conflicts'];
            if ($hardConflicts->isNotEmpty() && ! $forceResolveConflicts) {
                $conflictList = $hardConflicts->map(fn (FacilityBooking $b) => [
                    'booking_code' => $b->booking_code,
                    'event_title' => $b->event_title,
                    'time' => $b->start_at->format('H:i').'–'.$b->end_at->format('H:i').' WIB',
                ])->values()->all();

                $codes = implode(', ', array_column($conflictList, 'booking_code'));

                return [
                    'success' => false,
                    'message' => "Bentrok dengan jadwal fasilitas yang sudah disetujui ({$codes}). Silakan selesaikan jadwal terdampak secara resmi di Dashboard Fasilitas.",
                    'conflicts' => $conflictList,
                ];
            }

            $regionName = (string) (appProfile()?->full_region_name ?: 'Kecamatan');
            $actorLabel = $actor?->nama_lengkap ?? $actor?->name ?? 'Sistem Agenda';

            $bookingPayload = [
                'facility_id' => $lockedFacility->id,
                'booking_type' => FacilityBooking::TYPE_INTERNAL_BLOCK,
                'source_channel' => FacilityBooking::SOURCE_AGENDA_SYNC,
                'status' => FacilityBooking::STATUS_APPROVED,
                'start_at' => $startAt,
                'end_at' => $endAt,
                'effective_end_at' => $check['effective_end_at'],
                'applicant_type' => 'instansi',
                'applicant_name' => $actorLabel,
                'organization_name' => $agenda->organizer ?: $regionName,
                'applicant_phone' => '0000000000',
                'event_title' => $agenda->title,
                'event_category' => $agenda->category,
                'is_public_activity' => (bool) $agenda->is_public,
                'decided_by' => $actor?->id,
                'decided_at' => now(),
                'decision_note' => "Sinkronisasi otomatis dari Agenda #AGD-{$agenda->id}",
            ];

            $existingBooking = $agenda->facility_booking_id
                ? FacilityBooking::find($agenda->facility_booking_id)
                : null;

            if ($existingBooking) {
                $oldStatus = $existingBooking->status;
                $existingBooking->update($bookingPayload);
                $booking = $existingBooking->fresh();
                $actionName = 'rescheduled';
            } else {
                $bookingPayload['uuid'] = (string) Str::uuid();
                $bookingPayload['booking_code'] = $this->codeGenerator->generate($startAt);
                $booking = FacilityBooking::create($bookingPayload);
                $oldStatus = null;
                $actionName = 'blocked';
            }

            FacilityBookingLog::create([
                'facility_booking_id' => $booking->id,
                'actor_user_id' => $actor?->id,
                'actor_label' => $actorLabel,
                'action' => $actionName,
                'from_status' => $oldStatus,
                'to_status' => FacilityBooking::STATUS_APPROVED,
                'note' => "Blokir otomatis dari Agenda #AGD-{$agenda->id}: {$agenda->title}",
                'created_at' => now(),
            ]);

            if ((int) $agenda->facility_booking_id !== (int) $booking->id || (int) $agenda->facility_id !== (int) $lockedFacility->id) {
                $agenda->updateQuietly([
                    'facility_id' => $lockedFacility->id,
                    'facility_slug' => $lockedFacility->slug,
                    'facility_booking_id' => $booking->id,
                ]);
            }

            return ['success' => true];
        });
    }

    public function releaseFromAgenda(Agenda $agenda, ?User $actor = null): void
    {
        if (! $agenda->facility_booking_id) {
            return;
        }

        $booking = FacilityBooking::find($agenda->facility_booking_id);
        if (! $booking || $booking->status === FacilityBooking::STATUS_CANCELLED) {
            return;
        }

        $oldStatus = $booking->status;
        $booking->update([
            'status' => FacilityBooking::STATUS_CANCELLED,
            'decision_note' => "Dilepas otomatis karena Agenda #AGD-{$agenda->id} dibatalkan/diubah.",
        ]);

        FacilityBookingLog::create([
            'facility_booking_id' => $booking->id,
            'actor_user_id' => $actor?->id,
            'actor_label' => $actor?->nama_lengkap ?? $actor?->name ?? 'Sistem Agenda',
            'action' => 'cancelled',
            'from_status' => $oldStatus,
            'to_status' => FacilityBooking::STATUS_CANCELLED,
            'note' => "Slot dilepas dari Agenda #AGD-{$agenda->id}",
            'created_at' => now(),
        ]);
    }
}

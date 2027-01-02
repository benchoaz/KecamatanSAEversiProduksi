<?php

namespace App\Actions\Facility;

use App\Jobs\SendFacilityBookingNotificationJob;
use App\Models\Facility;
use App\Models\FacilityBooking;
use App\Models\FacilityBookingLog;
use App\Models\User;
use App\Services\Facility\FacilityBookingCodeGenerator;
use App\Services\Facility\FacilityScheduleService;
use App\Support\PhoneNormalizer;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SubmitFacilityBookingAction
{
    public function __construct(
        protected FacilityScheduleService $scheduleService,
        protected FacilityBookingCodeGenerator $codeGenerator
    ) {}

    /**
     * Submit a new public/WhatsApp/walk-in facility booking.
     *
     * @param  array<string, mixed>  $data
     * @return array{success: bool, message: string, booking?: FacilityBooking, warnings?: array<int, string>}
     */
    public function execute(
        Facility $facility,
        array $data,
        ?UploadedFile $letterFile = null,
        ?User $walkInOperator = null,
        bool $autoApproveWalkIn = false
    ): array {
        $startAt = Carbon::parse($data['start_at'], 'Asia/Jakarta');
        $endAt = Carbon::parse($data['end_at'], 'Asia/Jakarta');
        $isWalkIn = $walkInOperator !== null;

        $check = $this->scheduleService->checkSlotAvailability($facility, $startAt, $endAt, null, $isWalkIn);
        if ($check['hard_blocked']) {
            return [
                'success' => false,
                'message' => $check['errors'][0] ?? 'Jadwal tidak tersedia untuk diajukan.',
            ];
        }

        // Store uploaded letter safely in public disk with random UUID filename
        $letterPath = $data['letter_file_path'] ?? null;
        if ($letterFile !== null) {
            $ext = strtolower($letterFile->getClientOriginalExtension() ?: ($letterFile->guessExtension() ?: 'pdf'));
            if (! in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true)) {
                $ext = 'pdf';
            }
            $dir = 'facility_letters/'.Carbon::now('Asia/Jakarta')->format('Y/m');
            $filename = (string) Str::uuid().'.'.$ext;
            $letterPath = Storage::disk('public')->putFileAs($dir, $letterFile, $filename);
        }

        $desaId = ! empty($data['desa_id']) ? (int) $data['desa_id'] : null;

        if ($facility->requiresLetterFor($desaId) && empty($letterPath) && ! $isWalkIn) {
            $regionName = (string) (appProfile()?->full_region_name ?: 'Kecamatan');

            return [
                'success' => false,
                'message' => "Pengajuan {$facility->name} untuk pemohon di luar wilayah desa {$regionName} wajib melampirkan surat permohonan (PDF/JPG/PNG maks 3 MB).",
            ];
        }

        $normalizedPhone = PhoneNormalizer::toIndonesian((string) ($data['applicant_phone'] ?? ''));
        if ($normalizedPhone === '' && ! $isWalkIn) {
            return [
                'success' => false,
                'message' => 'Nomor WhatsApp pemohon tidak valid.',
            ];
        }

        $status = ($isWalkIn && $autoApproveWalkIn)
            ? FacilityBooking::STATUS_APPROVED
            : FacilityBooking::STATUS_PENDING;

        $booking = DB::transaction(function () use ($facility, $data, $startAt, $endAt, $check, $letterPath, $normalizedPhone, $status, $walkInOperator, $isWalkIn) {
            if ($status === FacilityBooking::STATUS_APPROVED) {
                $lockedFacility = Facility::whereKey($facility->id)->lockForUpdate()->firstOrFail();
                $recheck = $this->scheduleService->checkSlotAvailability($lockedFacility, $startAt, $endAt, null, true);
                if ($recheck['hard_conflicts']->isNotEmpty()) {
                    throw new \RuntimeException('Slot waktu baru saja terisi oleh jadwal lain.');
                }
            }

            $booking = FacilityBooking::create([
                'uuid' => (string) Str::uuid(),
                'booking_code' => $this->codeGenerator->generate($startAt),
                'facility_id' => $facility->id,
                'booking_type' => FacilityBooking::TYPE_PUBLIC,
                'source_channel' => (string) ($data['source_channel'] ?? ($isWalkIn ? FacilityBooking::SOURCE_WALK_IN : FacilityBooking::SOURCE_WEB)),
                'status' => $status,
                'start_at' => $startAt,
                'end_at' => $endAt,
                'effective_end_at' => $check['effective_end_at'],
                'applicant_type' => (string) ($data['applicant_type'] ?? 'perorangan'),
                'applicant_name' => trim((string) ($data['applicant_name'] ?? '')),
                'organization_name' => ! empty($data['organization_name']) ? trim((string) $data['organization_name']) : null,
                'applicant_phone' => $normalizedPhone !== '' ? $normalizedPhone : '0000000000',
                'desa_id' => ! empty($data['desa_id']) ? (int) $data['desa_id'] : null,
                'outside_region_label' => ! empty($data['outside_region_label']) ? trim((string) $data['outside_region_label']) : null,
                'event_title' => trim((string) ($data['event_title'] ?? '')),
                'event_category' => ! empty($data['event_category']) ? trim((string) $data['event_category']) : null,
                'estimated_attendees' => ! empty($data['estimated_attendees']) ? (int) $data['estimated_attendees'] : null,
                'requested_amenities' => is_array($data['requested_amenities'] ?? null) ? array_values($data['requested_amenities']) : null,
                'event_notes' => ! empty($data['event_notes']) ? trim((string) $data['event_notes']) : null,
                'letter_file_path' => $letterPath,
                'is_public_activity' => array_key_exists('is_public_activity', $data) ? (bool) $data['is_public_activity'] : true,
                'agreed_rules_at' => now(),
                'decided_by' => $status === FacilityBooking::STATUS_APPROVED ? $walkInOperator?->id : null,
                'decided_at' => $status === FacilityBooking::STATUS_APPROVED ? now() : null,
                'decision_note' => $status === FacilityBooking::STATUS_APPROVED ? 'Disetujui langsung via Loket Walk-In.' : null,
            ]);

            FacilityBookingLog::create([
                'facility_booking_id' => $booking->id,
                'actor_user_id' => $walkInOperator?->id,
                'actor_label' => $walkInOperator ? ($walkInOperator->nama_lengkap ?? $walkInOperator->name ?? 'Operator') : 'Pemohon',
                'action' => $status === FacilityBooking::STATUS_APPROVED ? 'approved' : 'submitted',
                'from_status' => null,
                'to_status' => $status,
                'note' => $isWalkIn ? 'Dicatat melalui Loket Walk-In.' : 'Pengajuan peminjaman dikirim.',
                'created_at' => now(),
            ]);

            return $booking;
        });

        SendFacilityBookingNotificationJob::dispatch(
            $booking->id,
            $status === FacilityBooking::STATUS_APPROVED ? 'approved' : 'submitted'
        )->onQueue('whatsapp');

        return [
            'success' => true,
            'message' => "Pengajuan berhasil dicatat dengan kode *{$booking->booking_code}*.",
            'booking' => $booking,
            'warnings' => $check['warnings'],
        ];
    }
}

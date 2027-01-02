<?php

namespace App\Http\Controllers\Kecamatan;

use App\Actions\Facility\ApproveFacilityBookingAction;
use App\Actions\Facility\CancelFacilityBookingAction;
use App\Actions\Facility\CreateInternalBlockAction;
use App\Actions\Facility\RejectFacilityBookingAction;
use App\Actions\Facility\RescheduleFacilityBookingAction;
use App\Actions\Facility\SubmitFacilityBookingAction;
use App\Http\Controllers\Controller;
use App\Models\Desa;
use App\Models\Facility;
use App\Models\FacilityBooking;
use App\Models\FacilityBookingLog;
use App\Services\Facility\FacilityPermitPdfService;
use App\Services\Facility\FacilityScheduleService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class FacilityBookingAdminController extends Controller
{
    public function __construct(
        protected FacilityScheduleService $scheduleService,
        protected ApproveFacilityBookingAction $approveAction,
        protected RejectFacilityBookingAction $rejectAction,
        protected RescheduleFacilityBookingAction $rescheduleAction,
        protected CancelFacilityBookingAction $cancelAction,
        protected CreateInternalBlockAction $internalBlockAction,
        protected SubmitFacilityBookingAction $submitAction,
        protected FacilityPermitPdfService $pdfService
    ) {}

    public function index(Request $request)
    {
        $status = (string) $request->query('status', '');
        $facilityId = $request->query('facility_id');
        $search = trim((string) $request->query('q', ''));
        $now = Carbon::now('Asia/Jakarta');

        // 1 single aggregation query for KPI cards
        $stats = FacilityBooking::select([
            DB::raw("SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_count"),
            DB::raw("SUM(CASE WHEN status = 'approved' AND start_at >= '{$now->copy()->startOfMonth()->toDateTimeString()}' THEN 1 ELSE 0 END) as approved_month"),
            DB::raw("SUM(CASE WHEN status = 'approved' AND start_at BETWEEN '{$now->copy()->startOfWeek()->toDateTimeString()}' AND '{$now->copy()->endOfWeek()->toDateTimeString()}' THEN 1 ELSE 0 END) as scheduled_week"),
            DB::raw("SUM(CASE WHEN status IN ('rejected','cancelled') THEN 1 ELSE 0 END) as rejected_cancelled"),
        ])->first();

        $bookings = FacilityBooking::with(['facility', 'desa'])
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($facilityId, fn ($q) => $q->where('facility_id', (int) $facilityId))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('booking_code', 'like', "%{$search}%")
                        ->orWhere('event_title', 'like', "%{$search}%")
                        ->orWhere('applicant_name', 'like', "%{$search}%")
                        ->orWhere('organization_name', 'like', "%{$search}%");
                });
            })
            ->orderByRaw("CASE status WHEN 'pending' THEN 1 WHEN 'approved' THEN 2 ELSE 3 END ASC")
            ->orderByDesc('start_at')
            ->paginate(15)
            ->withQueryString();

        $facilities = Facility::orderBy('sort_order')->get();
        $desas = Desa::orderBy('nama_desa')->get(['id', 'nama_desa']);

        return view('kecamatan.fasilitas.bookings', compact('bookings', 'stats', 'facilities', 'desas', 'status', 'facilityId', 'search'));
    }

    public function show(FacilityBooking $booking)
    {
        $booking->load(['facility', 'desa', 'decider', 'logs']);
        $overlapCheck = $this->scheduleService->checkSlotAvailability(
            $booking->facility,
            $booking->start_at,
            $booking->end_at,
            $booking->id,
            true
        );

        return view('kecamatan.fasilitas.show', compact('booking', 'overlapCheck'));
    }

    public function approve(Request $request, FacilityBooking $booking)
    {
        $res = $this->approveAction->execute(
            $booking,
            auth()->user(),
            $request->input('decision_note'),
            $request->boolean('reject_conflicting_pending', false)
        );

        return redirect()->route('kecamatan.fasilitas.bookings.show', $booking->id)
            ->with($res['success'] ? 'success' : 'error', $res['message']);
    }

    public function reject(Request $request, FacilityBooking $booking)
    {
        $validated = $request->validate(['decision_note' => 'required|string|min:3|max:500']);
        $res = $this->rejectAction->execute($booking, auth()->user(), $validated['decision_note']);

        return redirect()->route('kecamatan.fasilitas.bookings.show', $booking->id)
            ->with($res['success'] ? 'success' : 'error', $res['message']);
    }

    public function reschedule(Request $request, FacilityBooking $booking)
    {
        $validated = $request->validate([
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i',
            'decision_note' => 'nullable|string|max:500',
        ]);

        $newStart = Carbon::parse($validated['start_date'].' '.$validated['start_time'], 'Asia/Jakarta');
        $newEnd = Carbon::parse(($validated['end_date'] ?: $validated['start_date']).' '.$validated['end_time'], 'Asia/Jakarta');

        $res = $this->rescheduleAction->execute($booking, $newStart, $newEnd, auth()->user(), $validated['decision_note'] ?? null);

        return redirect()->route('kecamatan.fasilitas.bookings.show', $booking->id)
            ->with($res['success'] ? 'success' : 'error', $res['message']);
    }

    public function cancel(Request $request, FacilityBooking $booking)
    {
        $validated = $request->validate(['decision_note' => 'required|string|min:3|max:500']);
        $res = $this->cancelAction->execute($booking, $validated['decision_note'], auth()->user(), false);

        return redirect()->route('kecamatan.fasilitas.bookings.show', $booking->id)
            ->with($res['success'] ? 'success' : 'error', $res['message']);
    }

    public function markOutcome(Request $request, FacilityBooking $booking)
    {
        $validated = $request->validate([
            'outcome' => 'required|in:completed,no_show',
            'post_event_note' => 'nullable|string|max:1000',
        ]);

        $old = $booking->status;
        $booking->update([
            'status' => $validated['outcome'],
            'post_event_note' => $validated['post_event_note'] ?? null,
        ]);

        FacilityBookingLog::create([
            'facility_booking_id' => $booking->id,
            'actor_user_id' => auth()->id(),
            'actor_label' => auth()->user()?->nama_lengkap ?? auth()->user()?->name ?? 'Operator',
            'action' => $validated['outcome'],
            'from_status' => $old,
            'to_status' => $validated['outcome'],
            'note' => $validated['post_event_note'] ?? null,
            'created_at' => now(),
        ]);

        return redirect()->route('kecamatan.fasilitas.bookings.show', $booking->id)
            ->with('success', 'Status pasca-kegiatan berhasil diperbarui.');
    }

    public function storeWalkIn(Request $request)
    {
        $validated = $request->validate([
            'facility_id' => 'required|integer|exists:facilities,id',
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i',
            'applicant_type' => 'required|string|max:30',
            'applicant_name' => 'required|string|max:120',
            'organization_name' => 'nullable|string|max:150',
            'applicant_phone' => 'required|string|max:25',
            'desa_id' => 'nullable|integer|exists:desa,id',
            'event_title' => 'required|string|max:180',
            'auto_approve' => 'nullable|boolean',
            'letter_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:3072',
        ]);

        $facility = Facility::findOrFail((int) $validated['facility_id']);
        $payload = [
            'start_at' => $validated['start_date'].' '.$validated['start_time'],
            'end_at' => ($validated['end_date'] ?: $validated['start_date']).' '.$validated['end_time'],
            'applicant_type' => $validated['applicant_type'],
            'applicant_name' => $validated['applicant_name'],
            'organization_name' => $validated['organization_name'] ?? null,
            'applicant_phone' => $validated['applicant_phone'],
            'desa_id' => $validated['desa_id'] ?? null,
            'event_title' => $validated['event_title'],
            'source_channel' => FacilityBooking::SOURCE_WALK_IN,
        ];

        $res = $this->submitAction->execute(
            $facility,
            $payload,
            $request->file('letter_file'),
            auth()->user(),
            $request->boolean('auto_approve', true)
        );

        return redirect()->route('kecamatan.fasilitas.bookings.index')
            ->with($res['success'] ? 'success' : 'error', $res['message']);
    }

    public function storeInternalBlock(Request $request)
    {
        $validated = $request->validate([
            'facility_id' => 'required|integer|exists:facilities,id',
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i',
            'event_title' => 'required|string|min:3|max:180',
            'note' => 'nullable|string|max:500',
            'cancel_affected_approved' => 'nullable|boolean',
        ]);

        $facility = Facility::findOrFail((int) $validated['facility_id']);
        $startAt = Carbon::parse($validated['start_date'].' '.$validated['start_time'], 'Asia/Jakarta');
        $endAt = Carbon::parse(($validated['end_date'] ?: $validated['start_date']).' '.$validated['end_time'], 'Asia/Jakarta');

        $res = $this->internalBlockAction->execute(
            $facility,
            $startAt,
            $endAt,
            $validated['event_title'],
            auth()->user(),
            $validated['note'] ?? null,
            $request->boolean('cancel_affected_approved', false)
        );

        return redirect()->route('kecamatan.fasilitas.bookings.index')
            ->with($res['success'] ? 'success' : 'error', $res['message']);
    }

    /**
     * Serve applicant letter file ONLY through authenticated operator route with strict privacy headers.
     */
    public function serveLetter(FacilityBooking $booking)
    {
        abort_unless(! empty($booking->letter_file_path) && Storage::disk('public')->exists($booking->letter_file_path), 404);

        $fullPath = Storage::disk('public')->path($booking->letter_file_path);

        return $this->pdfService->applyPrivacyHeaders(response()->file($fullPath));
    }

    public function downloadPermit(FacilityBooking $booking)
    {
        abort_unless($booking->status === FacilityBooking::STATUS_APPROVED, 404);

        return $this->pdfService->downloadPermit($booking);
    }
}

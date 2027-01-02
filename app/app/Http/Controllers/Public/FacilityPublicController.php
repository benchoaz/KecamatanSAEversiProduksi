<?php

namespace App\Http\Controllers\Public;

use App\Actions\Facility\CancelFacilityBookingAction;
use App\Actions\Facility\SubmitFacilityBookingAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Facility\SubmitFacilityBookingRequest;
use App\Models\Desa;
use App\Models\Facility;
use App\Models\FacilityBooking;
use App\Services\Facility\FacilityPermitPdfService;
use App\Services\Facility\FacilityScheduleService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FacilityPublicController extends Controller
{
    public function __construct(
        protected FacilityScheduleService $scheduleService,
        protected SubmitFacilityBookingAction $submitAction,
        protected CancelFacilityBookingAction $cancelAction,
        protected FacilityPermitPdfService $pdfService
    ) {}

    public function index()
    {
        abort_unless($this->scheduleService->isModuleActive(), 404);

        $facilities = Facility::visiblePublic()->get();
        $todaySummary = collect($this->scheduleService->getTodayFacilitySummary())->keyBy('slug');

        return view('public.fasilitas.index', compact('facilities', 'todaySummary'));
    }

    public function show(string $slug, Request $request)
    {
        abort_unless($this->scheduleService->isModuleActive(), 404);

        $facility = Facility::visiblePublic()->where('slug', $slug)->firstOrFail();
        $now = Carbon::now('Asia/Jakarta');
        $year = max(2025, min(2035, (int) $request->query('year', $now->year)));
        $month = max(1, min(12, (int) $request->query('month', $now->month)));

        $calendar = $this->scheduleService->getPublicMonthCalendar($facility, $year, $month);

        return view('public.fasilitas.show', compact('facility', 'calendar', 'year', 'month'));
    }

    /**
     * AJAX Monthly Calendar — 100% Zero-PII JSON.
     */
    public function scheduleJson(string $slug, Request $request): JsonResponse
    {
        abort_unless($this->scheduleService->isModuleActive(), 404);

        $facility = Facility::visiblePublic()->where('slug', $slug)->firstOrFail();
        $now = Carbon::now('Asia/Jakarta');
        $year = max(2025, min(2035, (int) $request->query('year', $now->year)));
        $month = max(1, min(12, (int) $request->query('month', $now->month)));

        return response()->json([
            'success' => true,
            'data' => $this->scheduleService->getPublicMonthCalendar($facility, $year, $month),
        ]);
    }

    /**
     * Real-time Slot Conflict Checker (Zero-PII JSON).
     */
    public function checkSlot(string $slug, Request $request): JsonResponse
    {
        abort_unless($this->scheduleService->isModuleActive(), 404);

        $facility = Facility::visiblePublic()->where('slug', $slug)->firstOrFail();
        $validated = $request->validate([
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i',
        ]);

        $startAt = Carbon::parse($validated['start_date'].' '.$validated['start_time'], 'Asia/Jakarta');
        $endDate = $validated['end_date'] ?? $validated['start_date'];
        $endAt = Carbon::parse($endDate.' '.$validated['end_time'], 'Asia/Jakarta');

        $check = $this->scheduleService->checkSlotAvailability($facility, $startAt, $endAt);

        return response()->json([
            'success' => true,
            'available' => $check['available'],
            'hard_blocked' => $check['hard_blocked'],
            'has_pending_warning' => $check['has_pending_warning'],
            'errors' => $check['errors'],
            'warnings' => $check['warnings'],
            'conflicts' => $check['hard_conflicts']->map(fn (FacilityBooking $b) => $b->toZeroPiiArray())->values()->all(),
        ]);
    }

    /**
     * Public Booking Application Form with sanitized pre-fill support from WebChat (?tanggal=&sesi=).
     */
    public function apply(?string $slug, Request $request)
    {
        abort_unless($this->scheduleService->isModuleActive(), 404);

        $facilities = Facility::bookable()->get();
        $selectedFacility = $slug
            ? $facilities->firstWhere('slug', $slug)
            : $facilities->first();

        abort_if(! $selectedFacility && $slug !== null, 404);

        $desas = Desa::orderBy('nama_desa')->get(['id', 'nama_desa']);

        // Sanitize optional pre-fill query parameters from WebChat Hybrid flow
        $prefillDate = null;
        $rawDate = trim((string) $request->query('tanggal', ''));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDate)) {
            try {
                $prefillDate = Carbon::parse($rawDate, 'Asia/Jakarta')->toDateString();
            } catch (\Throwable) {
                $prefillDate = null;
            }
        }

        $rawSesi = strtolower(trim((string) $request->query('sesi', '')));
        $preset = FacilityScheduleService::SESSION_PRESETS[$rawSesi] ?? null;
        $prefillStart = $preset['start'] ?? '08:00';
        $prefillEnd = $preset['end'] ?? '12:00';

        return view('public.fasilitas.apply', compact(
            'facilities',
            'selectedFacility',
            'desas',
            'prefillDate',
            'prefillStart',
            'prefillEnd',
            'rawSesi'
        ));
    }

    public function store(SubmitFacilityBookingRequest $request)
    {
        abort_unless($this->scheduleService->isModuleActive(), 404);

        $validated = $request->validated();
        $facility = Facility::bookable()->findOrFail((int) $validated['facility_id']);

        $endDate = $validated['end_date'] ?: $validated['start_date'];
        $payload = [
            'start_at' => $validated['start_date'].' '.$validated['start_time'],
            'end_at' => $endDate.' '.$validated['end_time'],
            'applicant_type' => $validated['applicant_type'],
            'applicant_name' => $validated['applicant_name'],
            'organization_name' => $validated['organization_name'] ?? null,
            'applicant_phone' => $validated['applicant_phone'],
            'desa_id' => $validated['desa_id'] ?? null,
            'outside_region_label' => $validated['outside_region_label'] ?? null,
            'event_title' => $validated['event_title'],
            'event_category' => $validated['event_category'] ?? null,
            'estimated_attendees' => $validated['estimated_attendees'] ?? null,
            'requested_amenities' => $validated['requested_amenities'] ?? [],
            'event_notes' => $validated['event_notes'] ?? null,
            'is_public_activity' => $request->boolean('is_public_activity', true),
            'source_channel' => FacilityBooking::SOURCE_WEB,
        ];

        $result = $this->submitAction->execute($facility, $payload, $request->file('letter_file'));

        if (! $result['success']) {
            return redirect()->back()->withInput()->with('error', $result['message']);
        }

        /** @var FacilityBooking $booking */
        $booking = $result['booking'];

        return redirect()
            ->route('public.fasilitas.track', ['code' => $booking->booking_code])
            ->with('success', "Pengajuan berhasil dikirim! Kode Booking Anda: {$booking->booking_code}. Masukkan 4 digit terakhir nomor WA Anda untuk melihat status & mengunduh bukti izin setelah disetujui.")
            ->with('booking_warnings', $result['warnings'] ?? []);
    }

    /**
     * Anti-IDOR Tracking: requires booking_code AND last 4 digits of applicant_phone.
     */
    public function track(Request $request)
    {
        abort_unless($this->scheduleService->isModuleActive(), 404);

        $code = strtoupper(trim((string) $request->input('code', $request->query('code', ''))));
        $lastFour = preg_replace('/[^0-9]/', '', (string) $request->input('last_four', '')) ?? '';
        $booking = null;
        $trackError = null;

        if ($request->isMethod('post') || ($code !== '' && $lastFour !== '')) {
            $found = FacilityBooking::with(['facility', 'logs'])
                ->where('booking_code', $code)
                ->where('booking_type', FacilityBooking::TYPE_PUBLIC)
                ->first();

            if (! $found || ! $found->matchesLastFourPhone($lastFour)) {
                $trackError = 'Kode booking atau 4 digit terakhir nomor WhatsApp tidak cocok.';
            } else {
                $booking = $found;
            }
        }

        return view('public.fasilitas.track', compact('code', 'lastFour', 'booking', 'trackError'));
    }

    public function selfCancel(Request $request)
    {
        $validated = $request->validate([
            'code' => 'required|string|max:24',
            'last_four' => 'required|digits:4',
            'reason' => 'nullable|string|max:300',
        ]);

        $booking = FacilityBooking::where('booking_code', strtoupper(trim($validated['code'])))
            ->where('booking_type', FacilityBooking::TYPE_PUBLIC)
            ->first();

        if (! $booking || ! $booking->matchesLastFourPhone($validated['last_four'])) {
            return redirect()->route('public.fasilitas.track')->with('error', 'Verifikasi kode booking dan 4 digit WA gagal.');
        }

        $res = $this->cancelAction->execute($booking, (string) ($validated['reason'] ?? ''), null, true);

        return redirect()
            ->route('public.fasilitas.track', ['code' => $booking->booking_code])
            ->with($res['success'] ? 'success' : 'error', $res['message']);
    }

    public function downloadPermit(Request $request)
    {
        $code = strtoupper(trim((string) $request->query('code', '')));
        $lastFour = preg_replace('/[^0-9]/', '', (string) $request->query('last_four', '')) ?? '';

        $booking = FacilityBooking::with(['facility', 'desa', 'decider'])
            ->where('booking_code', $code)
            ->where('booking_type', FacilityBooking::TYPE_PUBLIC)
            ->where('status', FacilityBooking::STATUS_APPROVED)
            ->first();

        abort_unless($booking && $booking->matchesLastFourPhone($lastFour), 403, 'Verifikasi unduh bukti izin tidak valid.');

        return $this->pdfService->downloadPermit($booking);
    }

    /**
     * Public QR Verification Page — 100% Zero-PII.
     */
    public function verifyQr(string $uuid)
    {
        $booking = FacilityBooking::with('facility')
            ->where('uuid', $uuid)
            ->firstOrFail();

        $publicData = $booking->toZeroPiiArray();

        return view('public.fasilitas.verify', compact('booking', 'publicData'));
    }
}

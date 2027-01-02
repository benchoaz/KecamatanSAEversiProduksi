<?php

namespace Tests\Unit\Facility;

use App\Models\Facility;
use App\Models\FacilityBooking;
use App\Services\Facility\FacilityBookingCodeGenerator;
use App\Services\Facility\FacilityScheduleService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class FacilityScheduleServiceTest extends TestCase
{
    use RefreshDatabase;

    private function createFacility(array $overrides = []): Facility
    {
        return Facility::create(array_merge([
            'name' => 'Aula / Pendopo Kantor',
            'slug' => 'aula-pendopo-kantor-'.Str::random(4),
            'category' => Facility::CATEGORY_RUANG_PERTEMUAN,
            'open_time' => '08:00:00',
            'close_time' => '21:00:00',
            'allow_night_slot' => true,
            'buffer_minutes' => 60,
            'min_lead_days' => 2,
            'max_advance_days' => 60,
            'max_duration_days' => 2,
            'require_letter' => false,
            'status' => Facility::STATUS_AKTIF,
        ], $overrides));
    }

    public function test_overlap_detection_respects_buffer_minutes_and_allows_adjacent_slot(): void
    {
        $facility = $this->createFacility(['buffer_minutes' => 60]);
        $svc = app(FacilityScheduleService::class);

        $date = Carbon::now('Asia/Jakarta')->addDays(5)->toDateString();
        $start1 = Carbon::parse("{$date} 09:00", 'Asia/Jakarta');
        $end1 = Carbon::parse("{$date} 12:00", 'Asia/Jakarta');

        FacilityBooking::create([
            'uuid' => (string) Str::uuid(),
            'booking_code' => 'PJM-20270110-AAAA',
            'facility_id' => $facility->id,
            'booking_type' => FacilityBooking::TYPE_PUBLIC,
            'source_channel' => FacilityBooking::SOURCE_WEB,
            'status' => FacilityBooking::STATUS_APPROVED,
            'start_at' => $start1,
            'end_at' => $end1,
            'effective_end_at' => $svc->calculateEffectiveEnd($facility, $end1), // 13:00
            'applicant_type' => 'perorangan',
            'applicant_name' => 'Budi Rahasia',
            'applicant_phone' => '6281234567890',
            'event_title' => 'Pengajian Warga',
            'is_public_activity' => true,
        ]);

        // 12:30-14:00 overlaps cleaning buffer (ends 13:00) -> MUST block
        $insideBuffer = $svc->checkSlotAvailability(
            $facility,
            Carbon::parse("{$date} 12:30", 'Asia/Jakarta'),
            Carbon::parse("{$date} 14:00", 'Asia/Jakarta')
        );
        $this->assertTrue($insideBuffer['hard_blocked']);

        // 13:00-15:00 starts right at effective_end_at -> MUST be available!
        $adjacent = $svc->checkSlotAvailability(
            $facility,
            Carbon::parse("{$date} 13:00", 'Asia/Jakarta'),
            Carbon::parse("{$date} 15:00", 'Asia/Jakarta')
        );
        $this->assertTrue($adjacent['available']);
        $this->assertFalse($adjacent['hard_blocked']);
    }

    public function test_carbon3_safe_lead_days_and_max_duration_validation(): void
    {
        $facility = $this->createFacility(['min_lead_days' => 3, 'max_duration_days' => 1]);
        $svc = app(FacilityScheduleService::class);

        // Tomorrow (H-1) violates min_lead_days = 3
        $tomorrow = Carbon::now('Asia/Jakarta')->addDay()->toDateString();
        $tooSoon = $svc->checkSlotAvailability(
            $facility,
            Carbon::parse("{$tomorrow} 09:00", 'Asia/Jakarta'),
            Carbon::parse("{$tomorrow} 11:00", 'Asia/Jakarta')
        );
        $this->assertTrue($tooSoon['hard_blocked']);
        $this->assertNotEmpty($tooSoon['errors']);

        // 3 days duration violates max_duration_days = 1
        $startDay = Carbon::now('Asia/Jakarta')->addDays(5)->toDateString();
        $endDay = Carbon::now('Asia/Jakarta')->addDays(7)->toDateString();
        $tooLong = $svc->checkSlotAvailability(
            $facility,
            Carbon::parse("{$startDay} 09:00", 'Asia/Jakarta'),
            Carbon::parse("{$endDay} 12:00", 'Asia/Jakarta')
        );
        $this->assertTrue($tooLong['hard_blocked']);
    }

    public function test_booking_code_generator_format_has_no_ambiguous_chars(): void
    {
        $code = app(FacilityBookingCodeGenerator::class)->generate();
        $this->assertMatchesRegularExpression('/^PJM-\d{8}-[23456789ABCDEFGHJKLMNPQRSTUVWXYZ]{4}$/', $code);
    }
}

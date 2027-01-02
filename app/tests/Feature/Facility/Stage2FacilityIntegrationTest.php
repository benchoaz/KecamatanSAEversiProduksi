<?php

namespace Tests\Feature\Facility;

use App\Actions\Agenda\CancelAgendaAction;
use App\Actions\Agenda\SaveAgendaAction;
use App\Actions\Facility\ApproveFacilityBookingAction;
use App\Actions\Facility\SubmitFacilityBookingAction;
use App\Jobs\SendFacilityBookingNotificationJob;
use App\Models\Agenda;
use App\Models\AiTrustedNumber;
use App\Models\Desa;
use App\Models\Facility;
use App\Models\FacilityBooking;
use App\Models\Role;
use App\Models\User;
use App\Models\WaDecisionMessageLink;
use App\Models\WhatsappSession;
use App\Services\WhatsApp\AiManagerRouter;
use App\Services\WhatsApp\FacilityBookingBotHandler;
use Carbon\Carbon;
use Database\Seeders\FacilitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Stage2FacilityIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(FacilitySeeder::class);
    }

    private function createAdmin(string $username = 'admin_fac'): User
    {
        $role = Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        $user = User::create([
            'nama_lengkap' => 'Operator Fasilitas',
            'username' => $username,
            'email' => $username.'@example.test',
            'password' => Hash::make('Password123!'),
            'role_id' => $role->id,
            'status' => 'aktif',
        ]);
        $user->assignRole($role);

        return $user;
    }

    public function test_agenda_sync_creates_and_releases_internal_block_and_prevents_overwrite_of_approved_booking(): void
    {
        Queue::fake();
        $admin = $this->createAdmin('admin_sync');
        $pendopo = Facility::where('slug', 'aula-pendopo-kantor')->firstOrFail();
        $date = Carbon::now('Asia/Jakarta')->addDays(6)->toDateString();

        // 1. Agenda with blocks_facility_slot=true auto-creates internal_block
        $res = app(SaveAgendaAction::class)->execute([
            'title' => 'Rakor Muspika',
            'category' => Agenda::CATEGORY_RAPAT,
            'agenda_date' => $date,
            'start_time' => '09:00',
            'end_time' => '11:00',
            'location' => 'Pendopo Kantor',
            'facility_slug' => 'aula-pendopo-kantor',
            'blocks_facility_slot' => true,
        ], $admin);

        $this->assertTrue($res['success']);
        /** @var Agenda $agenda */
        $agenda = $res['agenda'];
        $this->assertNotNull($agenda->facility_booking_id);
        $this->assertDatabaseHas('facility_bookings', [
            'id' => $agenda->facility_booking_id,
            'facility_id' => $pendopo->id,
            'booking_type' => FacilityBooking::TYPE_INTERNAL_BLOCK,
            'status' => FacilityBooking::STATUS_APPROVED,
        ]);

        // 2. Citizen cannot submit overlapping booking during internal_block
        $blockedSubmit = app(SubmitFacilityBookingAction::class)->execute($pendopo, [
            'start_at' => "{$date} 10:00",
            'end_at' => "{$date} 12:00",
            'applicant_type' => 'perorangan',
            'applicant_name' => 'Warga Uji',
            'applicant_phone' => '081234567891',
            'event_title' => 'Acara Bentrok',
        ]);
        $this->assertFalse($blockedSubmit['success']);

        // 3. Cancelling agenda releases internal_block
        app(CancelAgendaAction::class)->execute($agenda, $admin);
        $this->assertSame(
            FacilityBooking::STATUS_CANCELLED,
            FacilityBooking::findOrFail($agenda->facility_booking_id)->status
        );

        // 4. Now citizen books & gets approved; new agenda CANNOT silently overwrite it
        $submit = app(SubmitFacilityBookingAction::class)->execute($pendopo, [
            'start_at' => "{$date} 09:00",
            'end_at' => "{$date} 11:00",
            'applicant_type' => 'organisasi',
            'applicant_name' => 'Ketua Pemuda',
            'organization_name' => 'Karang Taruna Bago',
            'applicant_phone' => '081234567892',
            'event_title' => 'Pelatihan Pemuda',
        ]);
        $this->assertTrue($submit['success']);
        app(ApproveFacilityBookingAction::class)->execute($submit['booking'], $admin);

        $conflictAgenda = app(SaveAgendaAction::class)->execute([
            'title' => 'Agenda Mendadak',
            'category' => Agenda::CATEGORY_RAPAT,
            'agenda_date' => $date,
            'start_time' => '09:30',
            'end_time' => '11:30',
            'location' => 'Pendopo Kantor',
            'facility_slug' => 'aula-pendopo-kantor',
            'blocks_facility_slot' => true,
        ], $admin);

        $this->assertFalse($conflictAgenda['success']);
        $this->assertNotEmpty($conflictAgenda['conflicts']);
    }

    public function test_public_calendar_qr_and_open_data_are_strictly_zero_pii_and_tracking_enforces_anti_idor(): void
    {
        Queue::fake();
        $admin = $this->createAdmin('admin_pii');
        $pendopo = Facility::where('slug', 'aula-pendopo-kantor')->firstOrFail();
        $date = Carbon::now('Asia/Jakarta')->addDays(7)->toDateString();

        $submit = app(SubmitFacilityBookingAction::class)->execute($pendopo, [
            'start_at' => "{$date} 09:00",
            'end_at' => "{$date} 11:00",
            'applicant_type' => 'perorangan',
            'applicant_name' => 'Siti Rahasia Pribadi',
            'applicant_phone' => '081299994567',
            'event_title' => 'Tasyakuran Warga',
        ]);
        $booking = $submit['booking'];
        app(ApproveFacilityBookingAction::class)->execute($booking, $admin);

        // 1. Public JSON Calendar MUST NOT leak personal applicant_name or phone
        $calRes = $this->getJson("/fasilitas/{$pendopo->slug}/jadwal?year=".substr($date, 0, 4).'&month='.(int) substr($date, 5, 2));
        $calRes->assertOk();
        $calBody = $calRes->getContent();
        $this->assertStringNotContainsString('Siti Rahasia Pribadi', $calBody);
        $this->assertStringNotContainsString('4567', $calBody);
        $this->assertStringContainsString('Kegiatan Masyarakat', $calBody);

        // 2. Public QR Verify page MUST NOT leak PII
        $qrRes = $this->get("/fasilitas/verifikasi/{$booking->uuid}");
        $qrRes->assertOk();
        $qrRes->assertSee($booking->booking_code);
        $qrRes->assertDontSee('Siti Rahasia Pribadi');
        $qrRes->assertDontSee('081299994567');

        // 3. Open Data API SPBE MUST NOT leak PII
        $openRes = $this->getJson('/api/v1/open/fasilitas/jadwal?slug='.$pendopo->slug.'&year='.substr($date, 0, 4).'&month='.(int) substr($date, 5, 2));
        $openRes->assertOk();
        $openRes->assertJsonPath('meta.standard', 'SPBE / Satu Data Indonesia (JSON)');
        $this->assertStringNotContainsString('Siti Rahasia Pribadi', $openRes->getContent());

        // 4. Tracking rejects wrong last 4 digits, accepts correct last 4 digits
        $badTrack = $this->post('/fasilitas/lacak', [
            'code' => $booking->booking_code,
            'last_four' => '0000',
        ]);
        $badTrack->assertOk();
        $badTrack->assertSee('tidak cocok');

        $goodTrack = $this->post('/fasilitas/lacak', [
            'code' => $booking->booking_code,
            'last_four' => '4567',
        ]);
        $goodTrack->assertOk();
        $goodTrack->assertSee($booking->event_title);
    }

    public function test_double_approval_conflict_is_rejected_and_fifo_pending_gives_soft_warning(): void
    {
        Queue::fake();
        $admin = $this->createAdmin('admin_fifo');
        $pendopo = Facility::where('slug', 'aula-pendopo-kantor')->firstOrFail();
        $date = Carbon::now('Asia/Jakarta')->addDays(8)->toDateString();

        $b1 = app(SubmitFacilityBookingAction::class)->execute($pendopo, [
            'start_at' => "{$date} 09:00",
            'end_at' => "{$date} 11:00",
            'applicant_type' => 'organisasi',
            'applicant_name' => 'Pemohon Satu',
            'organization_name' => 'PKK Desa A',
            'applicant_phone' => '081211112222',
            'event_title' => 'Rapat PKK',
        ]);
        $this->assertTrue($b1['success']);

        // Second submission on same pending slot succeeds with soft-warning (FIFO)
        $b2 = app(SubmitFacilityBookingAction::class)->execute($pendopo, [
            'start_at' => "{$date} 09:30",
            'end_at' => "{$date} 11:30",
            'applicant_type' => 'organisasi',
            'applicant_name' => 'Pemohon Dua',
            'organization_name' => 'Karang Taruna B',
            'applicant_phone' => '081233334444',
            'event_title' => 'Rapat Pemuda',
        ]);
        $this->assertTrue($b2['success']);
        $this->assertNotEmpty($b2['warnings']);

        // First approval succeeds
        $ap1 = app(ApproveFacilityBookingAction::class)->execute($b1['booking'], $admin);
        $this->assertTrue($ap1['success']);

        // Second conflicting approval MUST fail atomically
        $ap2 = app(ApproveFacilityBookingAction::class)->execute($b2['booking'], $admin);
        $this->assertFalse($ap2['success']);
    }

    public function test_whatsapp_full_booking_flow_and_operator_decision_card_approval(): void
    {
        Queue::fake();
        $admin = $this->createAdmin('admin_wa_fac');
        $adminPhone = '6281122334455';
        AiTrustedNumber::create([
            'user_id' => $admin->id,
            'phone_number' => $adminPhone,
            'name' => 'Operator Pelayanan',
            'role' => AiTrustedNumber::ROLE_EDITOR,
            'scopes' => [AiTrustedNumber::SCOPE_PELAYANAN_CAPIL],
            'is_active' => true,
            'on_duty' => true,
        ]);

        $citizenPhone = '6285678901234';
        $handler = app(FacilityBookingBotHandler::class);
        $date = Carbon::now('Asia/Jakarta')->addDays(9)->toDateString();

        // 1. Citizen triggers booking directly for Pendopo
        $s1 = $handler->tryHandle($citizenPhone, 'mau pinjam pendopo');
        $this->assertSame(FacilityBookingBotHandler::STATE_DATETIME, $s1['state_update']);

        // 2. Date & session
        $s2 = $handler->tryHandle($citizenPhone, "{$date} pagi");
        $this->assertSame(FacilityBookingBotHandler::STATE_IDENTITY, $s2['state_update']);

        // 3. Identity & Desa
        $s3 = $handler->tryHandle($citizenPhone, 'Ahmad Fauzi - Karang Taruna - Desa Bago');
        $this->assertSame(FacilityBookingBotHandler::STATE_EVENT, $s3['state_update']);

        // 4. Event title & attendees
        $s4 = $handler->tryHandle($citizenPhone, 'Pelatihan Digital UMKM - 80 orang');
        $this->assertSame(FacilityBookingBotHandler::STATE_LETTER, $s4['state_update']);

        // 5. Optional letter skipped for Pendopo
        $s5 = $handler->tryHandle($citizenPhone, 'LEWATI');
        $this->assertSame(FacilityBookingBotHandler::STATE_CONFIRM, $s5['state_update']);

        // 6. Confirm YA -> booking created & notification job queued
        $s6 = $handler->tryHandle($citizenPhone, 'YA');
        $this->assertTrue($s6['success']);
        $this->assertStringContainsString('PJM-', $s6['reply']);
        Queue::assertPushed(SendFacilityBookingNotificationJob::class);

        $booking = FacilityBooking::where('event_title', 'Pelatihan Digital UMKM')->firstOrFail();
        $this->assertSame(FacilityBooking::SOURCE_WHATSAPP, $booking->source_channel);

        // 7. Operator replies `1` to Decision Card -> Level 2 -> YA approves atomically
        WaDecisionMessageLink::create([
            'wa_message_id' => 'wa_msg_fac_001',
            'phone' => $adminPhone,
            'decision_group_key' => "facility_booking:{$booking->id}",
            'scope' => AiTrustedNumber::SCOPE_PELAYANAN_CAPIL,
            'subject_type' => 'facility_booking',
            'subject_id' => $booking->id,
            'subject_uuid' => $booking->uuid,
            'expires_at' => now()->addDays(7),
        ]);

        $adminSession = WhatsappSession::getOrCreate($adminPhone);
        $router = app(AiManagerRouter::class);
        $cardStage = $router->tryHandleCardReply($adminPhone, '1', $adminSession, null, false, 'm2', 'wa_msg_fac_001');
        $this->assertSame(AiManagerRouter::STATE_CONFIRM_L2, $cardStage['state_update']);

        $cardExec = $router->tryHandleActiveState($adminPhone, 'YA', $adminSession->fresh());
        $this->assertTrue($cardExec['success']);
        $this->assertSame(FacilityBooking::STATUS_APPROVED, $booking->fresh()->status);
    }

    public function test_webchat_hybrid_prefill_and_anti_idor_tracking_challenge(): void
    {
        Queue::fake();
        $pendopo = Facility::where('slug', 'aula-pendopo-kantor')->firstOrFail();
        $date = Carbon::now('Asia/Jakarta')->addDays(10)->toDateString();

        // 1. WebChat Hybrid returns pre-fill URL when slot is available
        $hybridRes = $this->postJson('/api/web-chat/ask', [
            'message' => "mau pinjam pendopo {$date} pagi untuk pengajian",
            'session_id' => 'web_hybrid_test_1',
        ]);
        $hybridRes->assertOk();
        $hybridRes->assertJsonPath('source_engine', 'facility_local_db');
        $this->assertStringContainsString("/fasilitas/{$pendopo->slug}/ajukan?tanggal={$date}&sesi=pagi", (string) $hybridRes->json('reply'));

        // 2. WebChat PJM tracking requires 4-digit WA challenge
        $submit = app(SubmitFacilityBookingAction::class)->execute($pendopo, [
            'start_at' => "{$date} 08:00",
            'end_at' => "{$date} 12:00",
            'applicant_type' => 'perorangan',
            'applicant_name' => 'Rahmat',
            'applicant_phone' => '081355559876',
            'event_title' => 'Pengajian Pagi',
        ]);
        $code = $submit['booking']->booking_code;

        $challenge = $this->postJson('/api/web-chat/ask', [
            'message' => "cek {$code}",
            'session_id' => 'web_track_test_2',
        ]);
        $challenge->assertOk();
        $this->assertStringContainsString('4 digit terakhir', (string) $challenge->json('reply'));
        $this->assertStringNotContainsString('Pengajian Pagi', (string) $challenge->json('reply'));

        $verified = $this->postJson('/api/web-chat/ask', [
            'message' => '9876',
            'session_id' => 'web_track_test_2',
        ]);
        $verified->assertOk();
        $this->assertStringContainsString('Pengajian Pagi', (string) $verified->json('reply'));
    }

    public function test_local_villages_are_exempt_from_permit_letter_while_outside_applicants_still_require_letter(): void
    {
        Queue::fake();
        Storage::fake('public');

        $desa = Desa::create([
            'kode_desa' => '35.13.13.2001',
            'nama_desa' => 'Bago',
            'is_active' => true,
        ]);

        $lapangan = Facility::where('slug', 'lapangan-kecamatan')->firstOrFail();
        $this->assertTrue($lapangan->require_letter);
        $this->assertFalse($lapangan->requiresLetterFor($desa->id));
        $this->assertTrue($lapangan->requiresLetterFor(null));

        $date = Carbon::now('Asia/Jakarta')->addDays(11)->toDateString();

        // 1. Pemohon dari desa wilayah setempat mengajukan Lapangan TANPA surat -> BERHASIL
        $localRes = $this->post(route('public.fasilitas.store'), [
            'facility_id' => $lapangan->id,
            'start_date' => $date,
            'end_date' => $date,
            'start_time' => '08:00',
            'end_time' => '11:00',
            'applicant_type' => 'desa',
            'applicant_name' => 'Kepala Desa Bago',
            'organization_name' => 'Pemerintah Desa Bago',
            'applicant_phone' => '081234500001',
            'desa_id' => $desa->id,
            'event_title' => 'Turnamen Sepak Bola Antar Dusun',
            'agreed_rules' => '1',
        ]);
        $localRes->assertRedirect();
        $this->assertDatabaseHas('facility_bookings', [
            'facility_id' => $lapangan->id,
            'desa_id' => $desa->id,
            'event_title' => 'Turnamen Sepak Bola Antar Dusun',
            'letter_file_path' => null,
            'status' => FacilityBooking::STATUS_PENDING,
        ]);

        // 2. Pemohon luar wilayah (desa_id null) mengajukan Lapangan TANPA surat -> DITOLAK
        $outsideNoLetter = app(SubmitFacilityBookingAction::class)->execute($lapangan, [
            'start_at' => "{$date} 13:00",
            'end_at' => "{$date} 16:00",
            'applicant_type' => 'organisasi',
            'applicant_name' => 'Panitia Luar',
            'applicant_phone' => '081234500002',
            'desa_id' => null,
            'event_title' => 'Event Komunitas Luar',
        ]);
        $this->assertFalse($outsideNoLetter['success']);
        $this->assertStringContainsString('wajib melampirkan surat', $outsideNoLetter['message']);

        // 3. Pemohon luar wilayah DENGAN surat -> BERHASIL
        $fakeLetter = UploadedFile::fake()->create('surat-permohonan.pdf', 120, 'application/pdf');
        $outsideWithLetter = app(SubmitFacilityBookingAction::class)->execute($lapangan, [
            'start_at' => "{$date} 13:00",
            'end_at' => "{$date} 16:00",
            'applicant_type' => 'organisasi',
            'applicant_name' => 'Panitia Luar Resmi',
            'applicant_phone' => '081234500003',
            'desa_id' => null,
            'event_title' => 'Event Komunitas Resmi',
        ], $fakeLetter);
        $this->assertTrue($outsideWithLetter['success']);
        $this->assertNotNull($outsideWithLetter['booking']->letter_file_path);

        // 4. WhatsApp Bot: pemohon Desa Bago pinjam Lapangan langsung melompati langkah surat ke KONFIRMASI
        $handler = app(FacilityBookingBotHandler::class);
        $waLocalPhone = '6285611112222';
        $dateWa = Carbon::now('Asia/Jakarta')->addDays(12)->toDateString();

        $w1 = $handler->tryHandle($waLocalPhone, 'mau pinjam lapangan');
        $this->assertSame(FacilityBookingBotHandler::STATE_DATETIME, $w1['state_update']);
        $w2 = $handler->tryHandle($waLocalPhone, "{$dateWa} pagi");
        $this->assertSame(FacilityBookingBotHandler::STATE_IDENTITY, $w2['state_update']);
        $w3 = $handler->tryHandle($waLocalPhone, 'Slamet - Karang Taruna - Desa Bago');
        $this->assertSame(FacilityBookingBotHandler::STATE_EVENT, $w3['state_update']);
        $w4 = $handler->tryHandle($waLocalPhone, 'Senam Massal Warga - 250 orang');
        $this->assertSame(FacilityBookingBotHandler::STATE_CONFIRM, $w4['state_update']);
        $this->assertStringContainsString('tidak memerlukan surat izin pinjam', $w4['reply']);
        $w5 = $handler->tryHandle($waLocalPhone, 'YA');
        $this->assertTrue($w5['success']);
        $this->assertStringContainsString('PJM-', $w5['reply']);

        // 5. WhatsApp Bot: pemohon luar wilayah pinjam Lapangan tetap WAJIB surat (LEWATI ditolak)
        $waOutPhone = '6285611113333';
        $handler->tryHandle($waOutPhone, 'mau pinjam lapangan');
        $handler->tryHandle($waOutPhone, "{$dateWa} siang");
        $handler->tryHandle($waOutPhone, 'Doni - Komunitas Luar - Kecamatan Kraksaan');
        $o4 = $handler->tryHandle($waOutPhone, 'Pameran Luar - 100 orang');
        $this->assertSame(FacilityBookingBotHandler::STATE_LETTER, $o4['state_update']);
        $o5 = $handler->tryHandle($waOutPhone, 'LEWATI');
        $this->assertFalse($o5['success']);
        $this->assertSame(FacilityBookingBotHandler::STATE_LETTER, $o5['state_update']);
    }
}

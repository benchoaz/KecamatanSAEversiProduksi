<?php

namespace Tests\Feature\Agenda;

use App\Models\Agenda;
use App\Models\AiTrustedNumber;
use App\Models\Announcement;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsappSession;
use App\Services\Agenda\AgendaScheduleService;
use App\Services\WhatsApp\AgendaBotHandler;
use App\Services\WhatsApp\AiManagerRouter;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Stage1InfoAgendaTest extends TestCase
{
    use RefreshDatabase;

    private function createAdminUser(string $username = 'admin_agenda'): User
    {
        $role = Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);

        $user = User::create([
            'nama_lengkap' => 'Operator Agenda Uji',
            'username' => $username,
            'email' => $username.'@example.test',
            'password' => Hash::make('Password123!'),
            'role_id' => $role->id,
            'status' => 'aktif',
        ]);
        $user->assignRole($role);

        return $user;
    }

    public function test_announcement_ordered_by_priority_puts_important_above_normal(): void
    {
        $admin = $this->createAdminUser('admin_ann_prio');
        $now = Carbon::now('Asia/Jakarta');

        $normal = Announcement::create([
            'title' => 'Info Biasa',
            'content' => 'Konten normal saja',
            'target_type' => 'public',
            'display_mode' => 'banner',
            'start_date' => $now->copy()->subDay()->toDateString(),
            'end_date' => $now->copy()->addDays(5)->toDateString(),
            'priority' => 'normal',
            'is_active' => true,
            'created_by' => $admin->id,
        ]);

        $important = Announcement::create([
            'title' => 'Info Penting',
            'content' => '* Layanan tutup sementara * Dibuka kembali Senin',
            'target_type' => 'public',
            'display_mode' => 'banner',
            'start_date' => $now->copy()->subDay()->toDateString(),
            'end_date' => $now->copy()->addDays(5)->toDateString(),
            'priority' => 'important',
            'is_active' => true,
            'created_by' => $admin->id,
        ]);

        $ordered = Announcement::active()->orderedByPriority()->pluck('id')->all();
        $this->assertSame([$important->id, $normal->id], $ordered);

        // Verify computed_status for scheduled item
        $scheduled = Announcement::create([
            'title' => 'Info Masa Depan',
            'content' => 'Mulai lusa',
            'target_type' => 'trantibum',
            'display_mode' => 'notification',
            'start_date' => $now->copy()->addDays(2)->toDateString(),
            'end_date' => $now->copy()->addDays(5)->toDateString(),
            'priority' => 'normal',
            'is_active' => true,
            'created_by' => $admin->id,
        ]);

        $this->assertSame('TERJADWAL', $scheduled->computed_status);
        $this->assertSame('TRANTIBUM', $scheduled->target_label);

        // Verify bullet formatter cleans raw `*`
        $svc = app(AgendaScheduleService::class);
        $bullets = $svc->formatAnnouncementBullets($important->content);
        $this->assertCount(2, $bullets);
        $this->assertSame('Layanan tutup sementara', $bullets[0]);
    }

    public function test_landing_bundle_includes_banner_announcements_and_public_agendas_only(): void
    {
        $admin = $this->createAdminUser('admin_ann_bundle');
        $now = Carbon::now('Asia/Jakarta');

        Announcement::create([
            'title' => 'Pengumuman Banner Publik',
            'content' => 'Pengumuman mode banner harus tetap tampil.',
            'target_type' => 'public',
            'display_mode' => 'banner',
            'start_date' => $now->toDateString(),
            'end_date' => $now->copy()->addDays(3)->toDateString(),
            'priority' => 'important',
            'is_active' => true,
            'created_by' => $admin->id,
        ]);

        Agenda::create([
            'title' => 'Rakor Publik Hari Ini',
            'slug' => 'rakor-publik-hari-ini',
            'category' => Agenda::CATEGORY_RAPAT,
            'agenda_date' => $now->toDateString(),
            'start_time' => '09:00:00',
            'end_time' => '11:00:00',
            'location' => 'Pendopo Kantor',
            'is_public' => true,
            'status' => Agenda::STATUS_SCHEDULED,
        ]);

        Agenda::create([
            'title' => 'Rapat Internal Rahasia',
            'slug' => 'rapat-internal-rahasia',
            'category' => Agenda::CATEGORY_RAPAT,
            'agenda_date' => $now->toDateString(),
            'start_time' => '13:00:00',
            'location' => 'Ruang Camat',
            'is_public' => false,
            'status' => Agenda::STATUS_SCHEDULED,
        ]);

        $bundle = app(AgendaScheduleService::class)->getLandingInfoAndAgenda();
        $this->assertCount(1, $bundle['announcements']);
        $this->assertSame('Pengumuman Banner Publik', $bundle['announcements']->first()->title);
        $this->assertCount(1, $bundle['today_agendas']);
        $this->assertSame('Rakor Publik Hari Ini', $bundle['today_agendas']->first()->title);

        $publicRes = $this->get('/info-agenda');
        $publicRes->assertOk();
        $publicRes->assertSee('Pengumuman Banner Publik');
        $publicRes->assertSee('Rakor Publik Hari Ini');
        $publicRes->assertDontSee('Rapat Internal Rahasia');
    }

    public function test_admin_can_crud_and_cancel_agenda_in_dashboard(): void
    {
        $admin = $this->createAdminUser();
        $tomorrow = Carbon::now('Asia/Jakarta')->addDay()->toDateString();

        $this->actingAs($admin)
            ->post(route('kecamatan.agendas.store'), [
                'title' => 'Apel Pagi Kecamatan',
                'category' => Agenda::CATEGORY_APEL_UPACARA,
                'agenda_date' => $tomorrow,
                'start_time' => '07:30',
                'end_time' => '08:30',
                'location' => 'Halaman Kantor Kecamatan',
                'is_public' => '1',
            ])
            ->assertRedirect(route('kecamatan.agendas.index'));

        $agenda = Agenda::where('title', 'Apel Pagi Kecamatan')->firstOrFail();
        $this->assertTrue($agenda->is_public);

        $this->actingAs($admin)
            ->delete(route('kecamatan.agendas.destroy', $agenda->id))
            ->assertRedirect(route('kecamatan.agendas.index'));

        $this->assertSame(Agenda::STATUS_CANCELLED, $agenda->fresh()->status);
    }

    public function test_whatsapp_admin_agenda_add_confirm_and_cancel_flow(): void
    {
        $admin = $this->createAdminUser('admin_wa_ag');
        $phone = '6281234509988';

        AiTrustedNumber::create([
            'user_id' => $admin->id,
            'phone_number' => $phone,
            'name' => 'Camat Uji',
            'role' => AiTrustedNumber::ROLE_SUPER_ADMIN,
            'scopes' => [AiTrustedNumber::SCOPE_CAMAT],
            'is_active' => true,
            'on_duty' => true,
        ]);

        $session = WhatsappSession::getOrCreate($phone);
        $router = app(AiManagerRouter::class);

        // 1. Stage #agenda tambah
        $staged = $router->tryHandleExplicitCommand(
            $phone,
            '#agenda tambah besok jam 09.00-12.00 Rakor Kepala Desa di Pendopo Kantor',
            $session
        );
        $this->assertNotNull($staged);
        $this->assertSame(AiManagerRouter::STATE_CONFIRM_L2, $staged['state_update']);
        $this->assertStringContainsString('Rakor Kepala Desa', $staged['reply']);
        $this->assertStringContainsString('Aula / Pendopo Kantor', $staged['reply']);

        // 2. Confirm YA
        $confirmed = $router->tryHandleActiveState($phone, 'YA', $session->fresh());
        $this->assertNotNull($confirmed);
        $this->assertTrue($confirmed['success']);
        $this->assertDatabaseHas('agendas', [
            'title' => 'Rakor Kepala Desa',
            'source_channel' => Agenda::SOURCE_WHATSAPP,
            'facility_slug' => 'aula-pendopo-kantor',
            'blocks_facility_slot' => true,
        ]);

        $agenda = Agenda::where('title', 'Rakor Kepala Desa')->firstOrFail();

        // 3. List via #agenda
        $list = $router->tryHandleExplicitCommand($phone, '#agenda', $session->fresh());
        $this->assertStringContainsString("#AGD-{$agenda->id}", $list['reply']);

        // 4. Cancel via #agenda batal <ID> -> YA
        $stageCancel = $router->tryHandleExplicitCommand($phone, "#agenda batal {$agenda->id}", $session->fresh());
        $this->assertSame(AiManagerRouter::STATE_CONFIRM_L2, $stageCancel['state_update']);
        $execCancel = $router->tryHandleActiveState($phone, 'YA', $session->fresh());
        $this->assertTrue($execCancel['success']);
        $this->assertSame(Agenda::STATUS_CANCELLED, $agenda->fresh()->status);
    }

    public function test_webchat_public_blocks_admin_mutation_and_operator_endpoint_requires_auth(): void
    {
        // 1. Public WebChat MUST block `#agenda tambah`
        $publicRes = $this->postJson('/api/web-chat/ask', [
            'message' => '#agenda tambah besok 09.00 Rapat Palsu di Pendopo',
        ]);
        $publicRes->assertOk();
        $publicRes->assertJsonPath('source_engine', 'operator_auth_guard');
        $this->assertDatabaseMissing('agendas', ['title' => 'Rapat Palsu']);

        // 2. Guest cannot call authenticated operator endpoint
        $this->postJson('/kecamatan/web-chat/operator-ask', [
            'message' => '#agenda',
        ])->assertStatus(401);

        // 3. Authenticated operator CAN stage and confirm agenda
        $admin = $this->createAdminUser('admin_webchat_op');
        $stageRes = $this->actingAs($admin)->postJson('/kecamatan/web-chat/operator-ask', [
            'message' => '#agenda tambah besok 10.00-11.30 Sosialisasi SPBE di Aula Kecamatan',
        ]);
        $stageRes->assertOk();
        $stageRes->assertJsonPath('awaiting_confirm', true);

        $confirmRes = $this->actingAs($admin)->postJson('/kecamatan/web-chat/operator-ask', [
            'message' => 'YA',
        ]);
        $confirmRes->assertOk();
        $confirmRes->assertJsonPath('success', true);
        $this->assertDatabaseHas('agendas', [
            'title' => 'Sosialisasi SPBE',
            'source_channel' => Agenda::SOURCE_WEBCHAT,
            'created_by' => $admin->id,
        ]);
    }

    public function test_citizen_can_query_public_agenda_via_whatsapp_and_webchat_without_internal_leak(): void
    {
        $today = Carbon::now('Asia/Jakarta')->toDateString();

        Agenda::create([
            'title' => 'Pelayanan Jemput Bola KTP',
            'slug' => 'pelayanan-jemput-bola-ktp',
            'category' => Agenda::CATEGORY_PELAYANAN,
            'agenda_date' => $today,
            'start_time' => '08:00:00',
            'end_time' => '12:00:00',
            'location' => 'Balai Desa Bago',
            'is_public' => true,
            'status' => Agenda::STATUS_SCHEDULED,
        ]);

        Agenda::create([
            'title' => 'Evaluasi Internal Pegawai',
            'slug' => 'evaluasi-internal-pegawai',
            'category' => Agenda::CATEGORY_RAPAT,
            'agenda_date' => $today,
            'start_time' => '14:00:00',
            'location' => 'Ruang Rapat',
            'is_public' => false,
            'status' => Agenda::STATUS_SCHEDULED,
        ]);

        // WA Bot deterministic check
        $waRes = app(AgendaBotHandler::class)->tryHandle('6289911223344', 'agenda hari ini apa ya?');
        $this->assertNotNull($waRes);
        $this->assertStringContainsString('Pelayanan Jemput Bola KTP', $waRes['reply']);
        $this->assertStringNotContainsString('Evaluasi Internal Pegawai', $waRes['reply']);

        // WebChat deterministic check
        $webRes = $this->postJson('/api/web-chat/ask', [
            'message' => 'agenda hari ini apa?',
        ]);
        $webRes->assertOk();
        $webRes->assertJsonPath('source_engine', 'agenda_local_db');
        $this->assertStringContainsString('Pelayanan Jemput Bola KTP', (string) $webRes->json('reply'));
        $this->assertStringNotContainsString('Evaluasi Internal Pegawai', (string) $webRes->json('reply'));
    }
}

<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\HubWhatsappController;
use App\Http\Controllers\Api\PartnerStatsController;
use App\Models\Aspek;
use App\Models\Desa;
use App\Models\MasterLayanan;
use App\Models\Menu;
use App\Models\PembangunanLogbook;
use App\Models\PublicService;
use App\Models\Role;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class Http500CrudRegressionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Ensure minimal required tables exist in SQLite test environment
        if (! Schema::hasTable('desa')) {
            Schema::create('desa', function (Blueprint $table) {
                $table->id();
                $table->string('kode_desa', 20)->unique();
                $table->string('nama_desa', 100);
                $table->string('kecamatan', 100)->default('Besuk');
                $table->string('kabupaten', 100)->default('Probolinggo');
                $table->string('status', 30)->default('aktif');
                $table->string('website')->nullable();
                $table->string('website_url')->nullable();
                $table->string('tatadesa_domain')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }
    }

    public function test_desa_mass_assignment_persists_all_fields(): void
    {
        $desa = Desa::create([
            'kode_desa' => '35.13.13.2099',
            'nama_desa' => 'Desa Uji Regresi',
            'kecamatan' => 'Besuk',
            'kabupaten' => 'Probolinggo',
            'status' => 'aktif',
            'website_url' => 'https://uji.desa.id',
            'tatadesa_domain' => 'uji.tatadesa.com',
        ]);

        $this->assertDatabaseHas('desa', [
            'id' => $desa->id,
            'kode_desa' => '35.13.13.2099',
            'nama_desa' => 'Desa Uji Regresi',
            'website_url' => 'https://uji.desa.id',
        ]);
    }

    public function test_master_layanan_with_count_nodes_relationship_exists(): void
    {
        $layanan = MasterLayanan::create([
            'nama_layanan' => 'Layanan Test Nodes',
            'deskripsi_syarat' => 'Syarat test',
            'ikon' => 'fa-file',
            'warna_bg' => 'bg-blue-50',
            'warna_text' => 'text-blue-600',
            'is_active' => true,
            'urutan' => 1,
        ]);

        $loaded = MasterLayanan::withCount('nodes')->findOrFail($layanan->id);
        $this->assertSame(0, (int) $loaded->nodes_count);
    }

    public function test_user_has_role_accepts_array_and_password_cast_hashes(): void
    {
        $role = Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        $user = User::create([
            'nama_lengkap' => 'Admin Test',
            'username' => 'admin_test_'.Str::random(5),
            'password' => 'secret1234',
            'role_id' => $role->id,
            'status' => User::STATUS_AKTIF,
        ]);

        $this->assertTrue(Hash::check('secret1234', $user->password));
        $this->assertTrue($user->hasRole(['Super Admin', 'Auditor']));
        $this->assertFalse($user->hasRole(['Operator Desa', 'Verifikator']));
    }

    public function test_public_service_whatsapp_suffix_handles_null(): void
    {
        $this->assertSame('', PublicService::generateWhatsAppSuffix(null));
        $this->assertSame('8123456789', PublicService::generateWhatsAppSuffix('08123456789'));
    }

    public function test_pembangunan_logbook_has_created_by_relation(): void
    {
        $logbook = new PembangunanLogbook;
        $this->assertInstanceOf(BelongsTo::class, $logbook->createdBy());
    }

    public function test_hub_whatsapp_route_returns_503_when_hub_tables_absent(): void
    {
        if (Schema::hasTable('hub_districts')) {
            $this->markTestSkipped('hub_districts table exists in this environment.');
        }

        $controller = app(HubWhatsappController::class);
        $request = Request::create('/api/whatsapp/hub/route', 'POST', [
            'from' => '628123456789',
            'text' => 'halo',
        ]);
        $response = $controller->route($request);

        $this->assertSame(503, $response->getStatusCode());
        $this->assertSame('unavailable', $response->getData(true)['status']);
    }

    public function test_hub_web_login_returns_503_when_hub_tables_absent(): void
    {
        if (Schema::hasTable('hub_districts')) {
            $this->markTestSkipped('hub_districts table exists in this environment.');
        }

        $response = $this->get('/hub/login');
        $response->assertStatus(503);
    }

    public function test_umkm_rakyat_all_products_route_renders_without_route_not_found(): void
    {
        $response = $this->get('/umkm-rakyat/produk');
        $response->assertOk();
    }

    public function test_kesra_and_trantibum_desa_controllers_are_separated_and_crud_safe(): void
    {
        $desa = Desa::create([
            'kode_desa' => '35.13.13.2088',
            'nama_desa' => 'Desa Separat Test',
            'kecamatan' => 'Besuk',
            'kabupaten' => 'Probolinggo',
            'status' => 'aktif',
        ]);

        $role = Role::firstOrCreate(['name' => User::ROLE_OPERATOR_DESA, 'guard_name' => 'web']);
        $user = User::create([
            'nama_lengkap' => 'Operator Desa Test',
            'username' => 'op_desa_'.Str::random(5),
            'password' => 'password123',
            'role_id' => $role->id,
            'desa_id' => $desa->id,
            'status' => User::STATUS_AKTIF,
        ]);

        $menuKesra = Menu::firstOrCreate(['kode_menu' => 'kesra'], ['nama_menu' => 'Kesejahteraan Rakyat', 'urutan' => 3]);
        $menuTrantibum = Menu::firstOrCreate(['kode_menu' => 'trantibum'], ['nama_menu' => 'Trantibum', 'urutan' => 4]);

        $aspekKesra = Aspek::firstOrCreate(
            ['kode_aspek' => 'kes_test_'.Str::random(4)],
            ['menu_id' => $menuKesra->id, 'nama_aspek' => 'Bansos Test', 'urutan' => 1]
        );
        $aspekTrantibum = Aspek::firstOrCreate(
            ['kode_aspek' => 'trb_test_'.Str::random(4)],
            ['menu_id' => $menuTrantibum->id, 'nama_aspek' => 'Linmas Test', 'urutan' => 1]
        );

        $this->actingAs($user);

        // Kesra create & delete
        $resKesra = $this->post(route('desa.kesra.store'), [
            'aspek_id' => $aspekKesra->id,
            'kategori_kesra' => 'bansos',
            'tahun' => 2026,
            'periode' => 'bulanan',
            'bulan' => 12,
            'judul' => 'Penyaluran Bansos',
            'deskripsi' => 'Uji laporan Seksi Kesra',
        ]);
        $kesraSub = Submission::where('menu_id', $menuKesra->id)->where('desa_id', $desa->id)->first();
        $this->assertNotNull($kesraSub);
        $resKesra->assertRedirect(route('desa.kesra.show', $kesraSub->id));
        $this->delete(route('desa.kesra.destroy', $kesraSub->id))->assertRedirect(route('desa.kesra.index'));

        // Trantibum create & delete (distinct module)
        $resTrb = $this->post(route('desa.trantibum.store'), [
            'aspek_id' => $aspekTrantibum->id,
            'tahun' => 2026,
            'periode' => 'bulanan',
            'bulan' => 12,
            'judul' => 'Patroli Linmas',
            'deskripsi' => 'Uji laporan Seksi Trantibum',
        ]);
        $trbSub = Submission::where('menu_id', $menuTrantibum->id)->where('desa_id', $desa->id)->first();
        $this->assertNotNull($trbSub);
        $resTrb->assertRedirect(route('desa.trantibum.show', $trbSub->id));
        $this->delete(route('desa.trantibum.destroy', $trbSub->id))->assertRedirect(route('desa.trantibum.index'));
    }

    public function test_partner_stats_pengaduan_endpoint_no_ambiguous_created_at(): void
    {
        $controller = app(PartnerStatsController::class);
        $request = Request::create('/api/v1/partner/statistik/pengaduan?tahun=2026', 'GET');
        $response = $controller->pengaduan($request);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue($response->getData(true)['success']);
    }

    public function test_whatsapp_controller_rejects_array_phone_gracefully(): void
    {
        $response = $this->postJson('/api/whatsapp/handle', [
            'phone' => ['invalid'],
            'message' => 'halo',
        ]);

        $this->assertContains($response->getStatusCode(), [401, 403, 422]);
    }
}

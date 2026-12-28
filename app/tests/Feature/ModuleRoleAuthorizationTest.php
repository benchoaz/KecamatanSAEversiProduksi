<?php

namespace Tests\Feature;

use App\Http\Middleware\ModuleRoleMiddleware;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ModuleRoleAuthorizationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware([ModuleRoleMiddleware::class.':umkm'])
            ->get('/_test/module/umkm', fn () => response()->json(['ok' => true, 'module' => 'umkm']))
            ->name('test.module.umkm');

        Route::middleware([ModuleRoleMiddleware::class.':pelayanan'])
            ->get('/_test/module/pelayanan', fn () => response()->json(['ok' => true, 'module' => 'pelayanan']))
            ->name('test.module.pelayanan');
    }

    private function makeUserWithRole(string $roleName, string $username = 'staff_user'): User
    {
        $role = new Role(['name' => $roleName, 'guard_name' => 'web']);
        $role->id = crc32($roleName);
        $role->exists = true;

        $user = new User([
            'nama_lengkap' => 'Test '.$roleName,
            'username' => $username,
            'status' => User::STATUS_AKTIF,
        ]);
        $user->id = crc32($username.'_'.$roleName);
        $user->exists = true;
        $user->setRelation('role', $role);
        $user->setRelation('roles', collect([$role]));

        return $user;
    }

    public function test_unauthenticated_json_request_returns_401(): void
    {
        $this->getJson('/_test/module/umkm')
            ->assertStatus(401)
            ->assertJson(['message' => 'Unauthenticated.']);
    }

    public function test_super_admin_and_operator_kecamatan_can_access_all_modules(): void
    {
        $superAdmin = $this->makeUserWithRole(User::ROLE_SUPER_ADMIN, 'camat_admin');
        $operatorKec = $this->makeUserWithRole(User::ROLE_OPERATOR_KECAMATAN, 'op_kecamatan');
        $kabupatenHub = $this->makeUserWithRole('super_admin_kabupaten', 'hub_kabupaten');

        foreach ([$superAdmin, $operatorKec, $kabupatenHub] as $actor) {
            $this->actingAs($actor)->getJson('/_test/module/umkm')->assertStatus(200);
            $this->actingAs($actor)->getJson('/_test/module/pelayanan')->assertStatus(200);
        }
    }

    public function test_module_admins_are_isolated_to_their_own_domain(): void
    {
        $umkmAdmin = $this->makeUserWithRole(User::ROLE_UMKM_ADMIN, 'petugas_umkm');
        $pelayananAdmin = $this->makeUserWithRole(User::ROLE_ADMIN_PELAYANAN, 'petugas_pelayanan');
        $operatorDesa = $this->makeUserWithRole(User::ROLE_OPERATOR_DESA, 'perangkat_desa');

        // UMKM admin allowed on UMKM, blocked on Pelayanan
        $this->actingAs($umkmAdmin)->getJson('/_test/module/umkm')->assertStatus(200);
        $this->actingAs($umkmAdmin)->getJson('/_test/module/pelayanan')
            ->assertStatus(403)
            ->assertJson(['module' => 'pelayanan']);

        // Pelayanan admin allowed on Pelayanan, blocked on UMKM
        $this->actingAs($pelayananAdmin)->getJson('/_test/module/pelayanan')->assertStatus(200);
        $this->actingAs($pelayananAdmin)->getJson('/_test/module/umkm')
            ->assertStatus(403)
            ->assertJson(['module' => 'umkm']);

        // Operator Desa blocked from Kecamatan module routes
        $this->actingAs($operatorDesa)->getJson('/_test/module/umkm')->assertStatus(403);
        $this->actingAs($operatorDesa)->getJson('/_test/module/pelayanan')->assertStatus(403);
    }
}

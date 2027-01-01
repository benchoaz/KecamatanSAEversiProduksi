<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\ModuleRoleMiddleware;
use App\Listeners\AuditActivityListener;
use App\Models\AuditLog;
use App\Models\Desa;
use App\Models\NavMenu;
use App\Models\Role;
use App\Models\User;
use App\Services\UserManagementService;
use Illuminate\Auth\Events\Login;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    /** @var array<string, Role> */
    private array $roles = [];

    private Desa $desaA;

    private Desa $desaB;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
            'session.driver' => 'array',
        ]);

        DB::purge('sqlite');
        DB::reconnect('sqlite');

        $this->buildSchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ([
            'Super Admin',
            'super_admin_kabupaten',
            'Operator Kecamatan',
            'Operator Desa',
            'operator_layanan_desa',
            'Verifikator',
            'Auditor',
            'pelayanan_admin',
            'trantibum_admin',
            'umkm_admin',
            'loker_admin',
        ] as $name) {
            $this->roles[$name] = Role::create(['name' => $name, 'guard_name' => 'web']);
        }

        $this->desaA = Desa::create([
            'kode_desa' => '351301',
            'nama_desa' => 'Desa Alpha',
            'kecamatan' => 'Kecamatan Uji',
            'kabupaten' => 'Kabupaten Uji',
            'status' => 'aktif',
        ]);

        $this->desaB = Desa::create([
            'kode_desa' => '351302',
            'nama_desa' => 'Desa Beta',
            'kecamatan' => 'Kecamatan Uji',
            'kabupaten' => 'Kabupaten Uji',
            'status' => 'aktif',
        ]);

        DB::table('app_profiles')->insert([
            'app_name' => 'Portal Uji',
            'region_name' => 'Wilayah Uji',
            'region_level' => 'kecamatan',
        ]);

        NavMenu::create([
            'name' => 'Pengaturan Sistem',
            'slug' => 'kecamatan-settings',
            'target_dashboard' => 'kecamatan',
            'permission_name' => 'view_settings_profile',
            'order' => 1,
        ]);

        NavMenu::create([
            'name' => 'Pelayanan Kecamatan',
            'slug' => 'kecamatan-inbox',
            'target_dashboard' => 'kecamatan',
            'permission_name' => 'view_inbox',
            'order' => 2,
        ]);

        NavMenu::create([
            'name' => 'Administrasi Desa',
            'slug' => 'desa-admin',
            'target_dashboard' => 'desa',
            'permission_name' => 'view_desa_admin',
            'order' => 3,
        ]);
    }

    private function buildSchema(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });

        Schema::create('desa', function (Blueprint $table) {
            $table->id();
            $table->string('kode_desa')->nullable();
            $table->string('nama_desa');
            $table->string('kecamatan')->nullable();
            $table->string('kabupaten')->nullable();
            $table->string('status')->default('aktif');
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('nama_lengkap');
            $table->string('username')->unique();
            $table->string('password');
            $table->unsignedBigInteger('role_id')->nullable();
            $table->unsignedBigInteger('desa_id')->nullable();
            $table->string('status')->default('aktif');
            $table->timestamp('last_login')->nullable();
            $table->timestamp('force_logout_at')->nullable();
            $table->boolean('must_change_password')->default(false);
            $table->string('foto')->nullable();
            $table->string('no_hp')->nullable();
            $table->string('remember_token')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_log', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('domain')->nullable();
            $table->string('action');
            $table->string('table_name')->nullable();
            $table->unsignedBigInteger('record_id')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();
        });

        Schema::create('app_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('app_name')->nullable();
            $table->string('region_name')->nullable();
            $table->string('region_level')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('whatsapp_complaint')->nullable();
            $table->string('phone')->nullable();
            $table->timestamps();
        });

        Schema::create('navigation_menus', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('icon')->nullable();
            $table->string('route_name')->nullable();
            $table->string('target_dashboard')->default('kecamatan');
            $table->string('permission_name')->nullable();
            $table->integer('order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('navigation_sub_menus', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('menu_id');
            $table->string('name');
            $table->string('slug')->nullable();
            $table->string('route_name')->nullable();
            $table->string('permission_name')->nullable();
            $table->integer('order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('menu', function (Blueprint $table) {
            $table->id();
            $table->string('kode_menu')->unique();
            $table->string('nama_menu')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('desa_service_operators', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('desa_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('nama');
            $table->string('jabatan')->nullable();
            $table->string('whatsapp')->unique();
            $table->boolean('is_primary')->default(false);
            $table->string('status')->default('menunggu_verifikasi');
            $table->string('otp_code')->nullable();
            $table->timestamp('otp_expires_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('submission', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('submitted_by')->nullable();
            $table->timestamps();
        });

        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title')->nullable();
            $table->text('content')->nullable();
            $table->boolean('is_active')->default(true);
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('target_type')->default('internal');
            $table->json('target_desa_ids')->nullable();
            $table->string('display_mode')->nullable();
            $table->timestamps();
        });

        Schema::create('public_services', function (Blueprint $table) {
            $table->id();
            $table->string('uuid')->nullable();
            $table->string('status')->default('Menunggu');
            $table->unsignedBigInteger('desa_id')->nullable();
            $table->unsignedBigInteger('handled_by')->nullable();
            $table->string('desa_confirmation_status')->nullable();
            $table->timestamps();
        });
    }

    private function makeUser(
        string $username,
        ?string $roleName,
        ?int $desaId = null,
        array $overrides = []
    ): User {
        $role = $roleName !== null ? $this->roles[$roleName] : null;
        $user = User::create(array_merge([
            'nama_lengkap' => ucwords(str_replace('_', ' ', $username)),
            'username' => $username,
            'password' => 'SecretPass123!',
            'role_id' => $role?->id,
            'desa_id' => $desaId,
            'status' => User::STATUS_AKTIF,
            'must_change_password' => false,
        ], $overrides));

        if ($role) {
            $user->syncRoles([$role->name]);
        }

        return $user->fresh(['role', 'desa']);
    }

    public function test_assignable_roles_show_only_core_roles_and_hide_unused_module_admins(): void
    {
        $service = app(UserManagementService::class);
        $superAdmin = $this->makeUser('sa_user', 'Super Admin');
        $kabAdmin = $this->makeUser('kab_user', 'super_admin_kabupaten');
        $opKec = $this->makeUser('op_kec', 'Operator Kecamatan');

        $saRoleNames = $service->getAssignableRoles($superAdmin)->pluck('name')->all();
        $this->assertContains('Super Admin', $saRoleNames);
        $this->assertContains('Operator Kecamatan', $saRoleNames);
        $this->assertContains('Operator Desa', $saRoleNames);
        $this->assertContains('operator_layanan_desa', $saRoleNames);
        $this->assertNotContains('super_admin_kabupaten', $saRoleNames);
        $this->assertNotContains('pelayanan_admin', $saRoleNames);
        $this->assertNotContains('loker_admin', $saRoleNames);
        $this->assertNotContains('trantibum_admin', $saRoleNames);
        $this->assertNotContains('umkm_admin', $saRoleNames);

        $kabRoleNames = $service->getAssignableRoles($kabAdmin)->pluck('name')->all();
        $this->assertContains('super_admin_kabupaten', $kabRoleNames);

        $opKecRoleNames = $service->getAssignableRoles($opKec)->pluck('name')->all();
        $this->assertEqualsCanonicalizing(['Operator Desa', 'operator_layanan_desa'], $opKecRoleNames);
    }

    public function test_super_admin_hierarchy_and_self_protections_are_enforced_by_policy(): void
    {
        $coreAdmin = $this->makeUser('admin', 'Super Admin');
        $superAdmin = $this->makeUser('sa_regular', 'Super Admin');
        $kabAdmin = $this->makeUser('sa_kab', 'super_admin_kabupaten');

        $this->assertFalse(Gate::forUser($superAdmin)->allows('update', $kabAdmin));
        $this->assertFalse(Gate::forUser($superAdmin)->allows('resetPassword', $kabAdmin));
        $this->assertFalse(Gate::forUser($superAdmin)->allows('toggleStatus', $kabAdmin));
        $this->assertFalse(Gate::forUser($superAdmin)->allows('delete', $kabAdmin));

        $this->assertFalse(Gate::forUser($superAdmin)->allows('toggleStatus', $superAdmin));
        $this->assertFalse(Gate::forUser($superAdmin)->allows('forceLogout', $superAdmin));
        $this->assertFalse(Gate::forUser($superAdmin)->allows('resetPassword', $superAdmin));
        $this->assertFalse(Gate::forUser($superAdmin)->allows('delete', $superAdmin));

        $this->assertFalse(Gate::forUser($superAdmin)->allows('delete', $coreAdmin));
        $this->assertFalse(Gate::forUser($superAdmin)->allows('toggleStatus', $coreAdmin));
        $this->assertFalse(Gate::forUser($superAdmin)->allows('resetPassword', $coreAdmin));
    }

    public function test_operator_kecamatan_can_manage_only_desa_users_and_desa_permissions(): void
    {
        $opKec = $this->makeUser('op_kec_1', 'Operator Kecamatan');
        $sa = $this->makeUser('sa_target', 'Super Admin');
        $verif = $this->makeUser('verif_target', 'Verifikator');
        $desaUser = $this->makeUser('op_desa_alpha', 'Operator Desa', $this->desaA->id);

        $this->actingAs($opKec);

        // Index only shows Desa-scoped accounts
        $response = $this->get(route('kecamatan.users.index'));
        $response->assertOk();
        $response->assertSee('Op Desa Alpha');
        $response->assertDontSee('Sa Target');
        $response->assertDontSee('Verif Target');

        // Cannot touch non-Desa accounts
        $this->get(route('kecamatan.users.edit', $sa))->assertForbidden();
        $this->get(route('kecamatan.users.edit', $verif))->assertForbidden();
        $this->patch(route('kecamatan.users.toggle-status', $verif))->assertForbidden();
        $this->post(route('kecamatan.users.force-logout', $verif))->assertForbidden();
        $this->post(route('kecamatan.users.reset-password', $verif))->assertForbidden();
        $this->delete(route('kecamatan.users.destroy-permanent', $desaUser))->assertForbidden();

        // Cannot create a Kecamatan-level role
        $this->post(route('kecamatan.users.store'), [
            'nama_lengkap' => 'Escalated User',
            'username' => 'esc_user',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
            'role_id' => $this->roles['Verifikator']->id,
            'status' => 'aktif',
        ])->assertForbidden();

        // Can create Operator Desa and only Desa permissions survive whitelist
        $storeRes = $this->post(route('kecamatan.users.store'), [
            'nama_lengkap' => 'Operator Desa Baru',
            'username' => 'op_desa_baru',
            'no_hp' => '081234567890',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
            'role_id' => $this->roles['Operator Desa']->id,
            'desa_id' => $this->desaA->id,
            'status' => 'aktif',
            'must_change_password' => '1',
            'permissions' => ['view_desa_admin', 'view_inbox', 'view_settings_profile'],
        ]);
        $storeRes->assertRedirect(route('kecamatan.users.index'));

        $created = User::where('username', 'op_desa_baru')->firstOrFail();
        $this->assertSame('6281234567890', $created->no_hp);
        $this->assertTrue($created->must_change_password);
        $perms = $created->getPermissionNames()->all();
        $this->assertContains('view_desa_admin', $perms);
        $this->assertNotContains('view_inbox', $perms);
        $this->assertNotContains('view_settings_profile', $perms);
    }

    public function test_audit_activity_listener_updates_last_login(): void
    {
        $user = $this->makeUser('login_tracker', 'Operator Desa', $this->desaA->id, ['last_login' => null]);
        $this->assertNull($user->last_login);

        app(AuditActivityListener::class)->handleLogin(new Login('web', $user, false));

        $user->refresh();
        $this->assertNotNull($user->last_login);
    }

    public function test_must_change_password_middleware_redirects_and_clears_after_update(): void
    {
        $user = $this->makeUser('first_login_user', 'Operator Desa', $this->desaA->id, [
            'must_change_password' => true,
            'password' => 'TempPass123!',
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('password.force-change.show'));

        $this->actingAs($user)
            ->get(route('password.force-change.show'))
            ->assertOk()
            ->assertSee('Pembaruan Password Diperlukan');

        $this->actingAs($user)
            ->put(route('password.force-change.update'), [
                'current_password' => 'TempPass123!',
                'password' => 'NewStrongPass99!',
                'password_confirmation' => 'NewStrongPass99!',
            ])
            ->assertRedirect(route('dashboard'));

        $user->refresh();
        $this->assertFalse($user->must_change_password);
        $this->assertTrue(Hash::check('NewStrongPass99!', $user->password));
    }

    public function test_updating_password_role_or_deactivating_sets_force_logout_at(): void
    {
        $service = app(UserManagementService::class);
        $admin = $this->makeUser('sa_force', 'Super Admin');
        $target = $this->makeUser('target_force', 'Operator Desa', $this->desaA->id);

        $this->assertNull($target->force_logout_at);

        // Role change
        $target = $service->updateUser($admin, $target, [
            'nama_lengkap' => $target->nama_lengkap,
            'role_id' => $this->roles['Verifikator']->id,
            'status' => User::STATUS_AKTIF,
        ]);
        $this->assertNotNull($target->force_logout_at);
        $this->assertNull($target->desa_id);

        // Password change
        $target->forceFill(['force_logout_at' => null])->save();
        $target = $service->updateUser($admin, $target, [
            'nama_lengkap' => $target->nama_lengkap,
            'role_id' => $this->roles['Verifikator']->id,
            'status' => User::STATUS_AKTIF,
            'password' => 'ChangedPass456!',
        ]);
        $this->assertNotNull($target->force_logout_at);

        // Deactivation via toggleStatus
        $target->forceFill(['force_logout_at' => null])->save();
        $target = $service->toggleStatus($admin, $target);
        $this->assertSame(User::STATUS_NONAKTIF, $target->status);
        $this->assertNotNull($target->force_logout_at);
    }

    public function test_reset_password_sets_flags_and_never_logs_plaintext_in_audit_log(): void
    {
        $service = app(UserManagementService::class);
        $admin = $this->makeUser('sa_reset', 'Super Admin');
        $target = $this->makeUser('target_reset', 'Operator Desa', $this->desaA->id);

        $result = $service->resetPassword($admin, $target, false);
        $plain = $result['plain_password'];

        $this->assertGreaterThanOrEqual(12, strlen($plain));
        $target->refresh();
        $this->assertTrue($target->must_change_password);
        $this->assertNotNull($target->force_logout_at);
        $this->assertTrue(Hash::check($plain, $target->password));

        $logs = AuditLog::where('action', 'USER_PASSWORD_RESET')->get();
        $this->assertNotEmpty($logs);
        foreach ($logs as $log) {
            $encoded = json_encode([$log->old_values, $log->new_values]);
            $this->assertStringNotContainsString($plain, (string) $encoded);
        }
    }

    public function test_conditional_permanent_delete_respects_login_and_related_records(): void
    {
        $service = app(UserManagementService::class);
        $admin = $this->makeUser('sa_del', 'Super Admin');

        $freshUnused = $this->makeUser('unused_user', 'Operator Desa', $this->desaA->id, ['last_login' => null]);
        $loggedInUser = $this->makeUser('logged_in_user', 'Operator Desa', $this->desaA->id, ['last_login' => now()]);
        $relatedUser = $this->makeUser('related_user', 'Operator Desa', $this->desaB->id, ['last_login' => null]);

        DB::table('submission')->insert(['submitted_by' => $relatedUser->id]);

        $this->assertTrue($service->canPermanentlyDelete($admin, $freshUnused));
        $this->assertFalse($service->canPermanentlyDelete($admin, $loggedInUser));
        $this->assertFalse($service->canPermanentlyDelete($admin, $relatedUser));

        $service->permanentlyDelete($admin, $freshUnused);
        $this->assertDatabaseMissing('users', ['id' => $freshUnused->id]);

        $this->expectException(HttpException::class);
        $service->permanentlyDelete($admin, $loggedInUser);
    }

    public function test_index_renders_cleanly_when_user_has_null_role(): void
    {
        $admin = $this->makeUser('sa_null_check', 'Super Admin');
        $this->makeUser('orphan_role_user', null, null);

        $this->actingAs($admin)
            ->get(route('kecamatan.users.index'))
            ->assertOk()
            ->assertSee('Orphan Role User')
            ->assertSee('Tanpa Role');
    }

    public function test_module_role_middleware_allows_loker_admin_for_loker_module(): void
    {
        $lokerAdmin = $this->makeUser('loker_mgr', 'loker_admin');

        $request = Request::create('/kecamatan/loker', 'GET');
        $request->setUserResolver(fn () => $lokerAdmin);
        $request->setRouteResolver(fn () => new class
        {
            public function getName(): string
            {
                return 'kecamatan.loker.index';
            }
        });

        $middleware = new ModuleRoleMiddleware;
        $response = $middleware->handle($request, fn () => response('OK', 200), 'loker');

        $this->assertSame(200, $response->getStatusCode());
    }

    public function test_operator_layanan_desa_store_uses_service_and_enforces_min_8_password(): void
    {
        Permission::firstOrCreate(['name' => 'view_seksi_pelayanan', 'guard_name' => 'web']);
        $opKec = $this->makeUser('op_kec_old', 'Operator Kecamatan');
        $opKec->givePermissionTo('view_seksi_pelayanan');

        // Reject < 8 char password
        $this->actingAs($opKec)
            ->post('/kecamatan/pelayanan/operator-desa', [
                'desa_id' => $this->desaA->id,
                'nama' => 'Operator Pendek',
                'whatsapp' => '081299990001',
                'create_account' => '1',
                'username' => 'old_short_pwd',
                'password' => '123456',
            ])
            ->assertSessionHasErrors(['password']);

        // Allow Operator Kecamatan to create operator_layanan_desa login account
        $this->actingAs($opKec)
            ->post('/kecamatan/pelayanan/operator-desa', [
                'desa_id' => $this->desaA->id,
                'nama' => 'Operator Desa Test',
                'whatsapp' => '081299990002',
                'create_account' => '1',
                'username' => 'old_valid_user',
                'password' => 'ValidPass123!',
            ])
            ->assertRedirect(route('kecamatan.pelayanan.operator-desa.index'));

        $created = User::where('username', 'old_valid_user')->firstOrFail();
        $this->assertTrue($created->must_change_password);
        $this->assertSame('6281299990002', $created->no_hp);
        $this->assertSame($this->roles['operator_layanan_desa']->id, $created->role_id);
    }

    public function test_dashboard_redirects_verifikator_auditor_and_kabupaten_admin_to_kecamatan_dashboard(): void
    {
        foreach (['Verifikator', 'Auditor', 'super_admin_kabupaten'] as $roleName) {
            $user = $this->makeUser('dash_'.strtolower($roleName), $roleName);
            $this->flushSession();
            $this->actingAs($user)
                ->get(route('dashboard'))
                ->assertRedirect(route('kecamatan.dashboard'));
        }
    }

    public function test_force_password_change_sets_force_logout_at_and_keeps_current_session_valid(): void
    {
        $user = $this->makeUser('force_session_user', 'Operator Desa', $this->desaA->id, [
            'must_change_password' => true,
            'password' => 'TempPass123!',
            'force_logout_at' => null,
        ]);

        $response = $this->actingAs($user)
            ->withSession(['login_at' => now()->subMinutes(10)->timestamp])
            ->put(route('password.force-change.update'), [
                'current_password' => 'TempPass123!',
                'password' => 'NewStrongPass99!',
                'password_confirmation' => 'NewStrongPass99!',
            ]);

        $response->assertRedirect(route('dashboard'));
        $user->refresh();
        $this->assertFalse($user->must_change_password);
        $this->assertNotNull($user->force_logout_at);
        $this->assertGreaterThanOrEqual($user->force_logout_at->timestamp, (int) session('login_at'));
    }

    public function test_index_permanent_delete_form_uses_data_user_name_attribute(): void
    {
        $admin = $this->makeUser('sa_attr_check', 'Super Admin');
        $deletable = $this->makeUser('del_quote_user', 'Operator Desa', $this->desaA->id, [
            'nama_lengkap' => "O'Connor Test",
            'last_login' => null,
        ]);

        $response = $this->actingAs($admin)->get(route('kecamatan.users.index'));
        $response->assertOk();
        $response->assertSee('data-user-name=', false);
        $response->assertSee('this.dataset.userName', false);
        $response->assertDontSee('addslashes(', false);
        $response->assertSee(route('kecamatan.users.destroy-permanent', $deletable->id), false);
    }

    public function test_check_permission_expands_legacy_section_and_pipe_delimited_permissions(): void
    {
        Permission::firstOrCreate(['name' => 'view_inbox', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'view_layanan', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'view_pengaduan', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'view_seksi_pelayanan', 'guard_name' => 'web']);

        $op = $this->makeUser('op_granular', 'Operator Kecamatan');
        $op->givePermissionTo(['view_inbox', 'view_layanan']);
        $this->actingAs($op);

        $middleware = new CheckPermission;
        $makeReq = function (string $uri) use ($op): Request {
            $req = Request::create($uri, 'GET');
            $req->setUserResolver(fn () => $op);

            return $req;
        };

        // Legacy coarse section permission expands to child granular permissions
        $resSection = $middleware->handle($makeReq('/test'), fn () => response('OK', 200), 'view_seksi_pelayanan');
        $this->assertSame(200, $resSection->getStatusCode());

        // Pipe-delimited OR passes when one matches
        $resPipe = $middleware->handle($makeReq('/test'), fn () => response('OK', 200), 'view_inbox|view_seksi_pelayanan');
        $this->assertSame(200, $resPipe->getStatusCode());

        // Missing permission is denied with 403
        try {
            $middleware->handle($makeReq('/test'), fn () => response('OK', 200), 'view_pengaduan');
            $this->fail('Expected 403 HttpException for missing view_pengaduan');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        // Legacy direct grant of view_seksi_pelayanan still authorizes granular OR routes
        $legacy = $this->makeUser('op_legacy_seksi', 'Operator Kecamatan');
        $legacy->givePermissionTo('view_seksi_pelayanan');
        $this->actingAs($legacy);
        $legacyReq = Request::create('/test', 'GET');
        $legacyReq->setUserResolver(fn () => $legacy);
        $this->assertSame(
            200,
            $middleware->handle($legacyReq, fn () => response('OK', 200), 'view_pengaduan|view_seksi_pelayanan')->getStatusCode()
        );
    }

    public function test_route_permission_middleware_matches_granular_menu_permissions(): void
    {
        foreach (['view_inbox', 'view_layanan', 'view_pemerintahan', 'view_pengaduan', 'view_umkm', 'view_kesra'] as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        $op = $this->makeUser('op_samsul_like', 'Operator Kecamatan');
        $op->givePermissionTo(['view_inbox', 'view_layanan', 'view_pemerintahan']);
        $this->actingAs($op);

        $middleware = new CheckPermission;
        $runRoutePerm = function (string $routeName) use ($op, $middleware): int {
            $route = app('router')->getRoutes()->getByName($routeName);
            $this->assertNotNull($route, "Route {$routeName} should exist");
            $permMw = collect($route->gatherMiddleware())
                ->first(fn ($m) => is_string($m) && str_starts_with($m, 'permission:'));
            $this->assertNotNull($permMw, "Route {$routeName} should have permission middleware");
            $arg = substr($permMw, strlen('permission:'));

            $req = Request::create('/'.$route->uri(), 'GET');
            $req->setUserResolver(fn () => $op);

            try {
                return $middleware->handle($req, fn () => response('OK', 200), $arg)->getStatusCode();
            } catch (HttpException $e) {
                return $e->getStatusCode();
            }
        };

        $this->assertSame(200, $runRoutePerm('kecamatan.pelayanan.inbox'));
        $this->assertSame(200, $runRoutePerm('kecamatan.pelayanan.audit-dokumen.index'));
        $this->assertSame(200, $runRoutePerm('kecamatan.pemerintahan.index'));
        $this->assertSame(403, $runRoutePerm('kecamatan.pelayanan.pengaduan'));
        $this->assertSame(403, $runRoutePerm('kecamatan.umkm.index'));
        $this->assertSame(403, $runRoutePerm('kecamatan.kesra.index'));
    }

    public function test_edit_user_form_only_checks_direct_permissions(): void
    {
        $admin = $this->makeUser('sa_edit_perm', 'Super Admin');
        $rolePerm = Permission::firstOrCreate(['name' => 'view_settings_profile', 'guard_name' => 'web']);
        $directPerm = Permission::firstOrCreate(['name' => 'view_inbox', 'guard_name' => 'web']);

        $this->roles['Operator Kecamatan']->givePermissionTo($rolePerm);
        $target = $this->makeUser('op_direct_only', 'Operator Kecamatan');
        $target->givePermissionTo($directPerm);

        $response = $this->actingAs($admin)->get(route('kecamatan.users.edit', $target));
        $response->assertOk();

        $viewData = $response->original->getData();
        $this->assertContains('view_inbox', $viewData['userPermissions']);
        $this->assertNotContains('view_settings_profile', $viewData['userPermissions']);
    }

    public function test_kecamatan_dashboard_renders_permission_gated_cards_with_bootstrap_icon_boxes(): void
    {
        foreach (['view_inbox', 'view_layanan', 'view_pemerintahan'] as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        $op = $this->makeUser('op_dash_cards', 'Operator Kecamatan');
        $op->givePermissionTo(['view_inbox', 'view_layanan', 'view_pemerintahan']);
        $this->actingAs($op);

        $html = view('kecamatan.dashboard.index', [
            'stats' => [
                'total_penduduk' => 1000,
                'laporan_masuk' => 5,
                'jumlah_desa' => 17,
                'pengunjung_hari_ini' => 10,
                'last_updated' => now()->toDateTimeString(),
            ],
            'activities' => collect(),
        ])->render();

        $this->assertStringContainsString('domain-icon-box', $html);
        $this->assertStringNotContainsString('fa-chart-line-up', $html);
        $this->assertStringContainsString('Inbox Terpadu', $html);
        $this->assertStringContainsString('Daftar Layanan &amp; Audit', $html);
        $this->assertStringContainsString('Pemerintahan', $html);
        $this->assertStringNotContainsString('Ekonomi &amp; Pembangunan', $html);
        $this->assertStringNotContainsString('Kesejahteraan Rakyat', $html);
        $this->assertStringNotContainsString('Trantibum &amp; Linmas', $html);
    }
}

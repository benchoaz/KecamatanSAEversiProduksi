<?php

namespace App\Http\Controllers\Kecamatan;

use App\Http\Controllers\Controller;
use App\Models\Desa;
use App\Models\NavMenu;
use App\Models\NavSubMenu;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class UserManagementController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeSuperAdmin();

        $query = User::with(['role', 'desa']);

        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('nama_lengkap', 'like', '%'.$request->search.'%')
                    ->orWhere('username', 'like', '%'.$request->search.'%');
            });
        }

        if ($request->filled('role_id')) {
            $query->where('role_id', $request->role_id);
        }

        $users = $query->latest()->paginate(10);
        $roles = $this->getAssignableRoles();

        return view('kecamatan.users.index', compact('users', 'roles'));
    }

    public function create()
    {
        $this->authorizeSuperAdmin();

        $roles = $this->getAssignableRoles();
        $villages = Desa::active()->get();
        $menus = NavMenu::with('subMenus')->orderBy('order')->get();

        return view('kecamatan.users.create', compact('roles', 'villages', 'menus'));
    }

    public function store(Request $request)
    {
        $this->authorizeSuperAdmin();

        $validated = $request->validate([
            'nama_lengkap' => 'required|string|max:150',
            'username' => 'required|string|alpha_dash|unique:users,username|max:50',
            'password' => 'required|string|min:8|confirmed',
            'role_id' => 'required|exists:roles,id',
            'desa_id' => 'nullable|exists:desa,id',
            'status' => 'required|in:aktif,nonaktif',
        ]);

        $role = Role::findOrFail($request->role_id);
        $this->guardRoleEscalation($role);

        // Validation Logic: Operator Desa & Operator Layanan Desa MUST have desa_id
        $isDesaRole = $this->isDesaScopedRole($role);

        if ($isDesaRole && empty($request->desa_id)) {
            return back()->withErrors(['desa_id' => 'Role tingkat Desa wajib memilih Desa penempatan.'])->withInput($request->except(['password', 'password_confirmation']));
        }

        // Validation Logic: Kecamatan/Admin MUST NOT have desa_id
        if (! $isDesaRole) {
            $validated['desa_id'] = null;
        }

        $validated['password'] = Hash::make($request->password);
        $user = User::create($validated);

        // Sinkronkan role ke tabel Spatie model_has_roles agar konsisten dengan users.role_id
        $user->syncRoles([$role->name]);

        $this->syncWhitelistedPermissions($user, $role, $request->input('permissions', []));

        // Clear navigation cache
        app(\App\Services\NavigationService::class)->clearCache($user->id);

        return redirect()->route('kecamatan.users.index')
            ->with('success', 'User berhasil ditambahkan ke sistem.');
    }

    public function edit(User $user)
    {
        $this->authorizeSuperAdmin();

        if ($user->role && $this->isKabupatenSuperAdminRole($user->role) && ! $this->actorIsKabupatenSuperAdmin()) {
            abort(403, 'Anda tidak berwenang mengubah akun Super Admin Kabupaten.');
        }

        $roles = $this->getAssignableRoles();
        $villages = Desa::active()->get();
        $menus = NavMenu::with('subMenus')->orderBy('order')->get();
        $userPermissions = $user->getPermissionNames()->toArray();

        return view('kecamatan.users.edit', compact('user', 'roles', 'villages', 'menus', 'userPermissions'));
    }

    public function update(Request $request, User $user)
    {
        $this->authorizeSuperAdmin();

        if ($user->role && $this->isKabupatenSuperAdminRole($user->role) && ! $this->actorIsKabupatenSuperAdmin()) {
            abort(403, 'Anda tidak berwenang mengubah akun Super Admin Kabupaten.');
        }

        $validated = $request->validate([
            'nama_lengkap' => 'required|string|max:150',
            'role_id' => 'required|exists:roles,id',
            'desa_id' => 'nullable|exists:desa,id',
            'status' => 'required|in:aktif,nonaktif',
            'password' => 'nullable|string|min:8|confirmed',
        ]);

        if ($user->id === auth()->id() && $validated['status'] === 'nonaktif') {
            return back()->withErrors(['status' => 'Anda tidak dapat menonaktifkan akun Anda sendiri.'])->withInput();
        }

        $role = Role::findOrFail($request->role_id);
        $this->guardRoleEscalation($role);

        $isDesaRole = $this->isDesaScopedRole($role);

        if ($isDesaRole && empty($request->desa_id)) {
            return back()->withErrors(['desa_id' => 'Role tingkat Desa wajib memilih Desa penempatan.'])->withInput($request->except(['password', 'password_confirmation']));
        }

        if (! $isDesaRole) {
            $validated['desa_id'] = null;
        }

        if ($request->filled('password')) {
            $validated['password'] = Hash::make($request->password);
        } else {
            unset($validated['password']);
        }

        // Username is immutable (not included in validated/update)
        $user->update($validated);

        // Sinkronkan role ke tabel Spatie model_has_roles agar konsisten dengan users.role_id
        $user->syncRoles([$role->name]);

        $this->syncWhitelistedPermissions($user, $role, $request->input('permissions', []));

        // Clear navigation cache
        app(\App\Services\NavigationService::class)->clearCache($user->id);

        return redirect()->route('kecamatan.users.index')
            ->with('success', 'Data user berhasil diperbarui.');
    }

    public function destroy(User $user)
    {
        $this->authorizeSuperAdmin();

        if ($user->id === auth()->id()) {
            return back()->with('error', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
        }

        if ($user->role && $this->isKabupatenSuperAdminRole($user->role) && ! $this->actorIsKabupatenSuperAdmin()) {
            abort(403, 'Anda tidak berwenang menonaktifkan akun Super Admin Kabupaten.');
        }

        // Absolute rule: Logical deactivation
        $user->update(['status' => 'nonaktif']);

        return back()->with('success', 'Akses user telah dinonaktifkan.');
    }

    protected function authorizeSuperAdmin(): void
    {
        $actor = auth()->user();
        if (! $actor || ! $actor->isSuperAdmin()) {
            abort(403, 'Hanya Super Admin yang berwenang mengelola pengguna.');
        }
    }

    protected function actorIsKabupatenSuperAdmin(): bool
    {
        $actor = auth()->user();
        $roleName = strtolower(trim((string) ($actor?->role?->nama_role ?? '')));

        return $roleName === 'super_admin_kabupaten';
    }

    protected function isKabupatenSuperAdminRole(Role $role): bool
    {
        return strtolower(trim((string) $role->nama_role)) === 'super_admin_kabupaten';
    }

    protected function guardRoleEscalation(Role $role): void
    {
        if ($this->isKabupatenSuperAdminRole($role) && ! $this->actorIsKabupatenSuperAdmin()) {
            abort(403, 'Hanya Super Admin Kabupaten yang dapat menetapkan role super_admin_kabupaten.');
        }
    }

    protected function getAssignableRoles()
    {
        $query = Role::query()->orderBy('id');
        if (! $this->actorIsKabupatenSuperAdmin()) {
            $query->whereRaw('LOWER(name) != ?', ['super_admin_kabupaten']);
        }

        return $query->get();
    }

    protected function isDesaScopedRole(Role $role): bool
    {
        $name = strtolower(trim((string) $role->nama_role));

        return in_array($name, ['operator desa', 'operator_desa', 'operator_layanan_desa'], true);
    }

    /**
     * Hanya izinkan permission yang terdaftar di NavMenu / NavSubMenu (cegah arbitrary permission injection)
     * serta blokir permission khusus Super Admin untuk role non-Super Admin.
     */
    protected function syncWhitelistedPermissions(User $user, Role $role, array $requestedPermissions): void
    {
        $roleNameLower = strtolower(trim((string) $role->name));
        if (in_array($roleNameLower, ['super admin', 'super_admin_kabupaten'], true)) {
            app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
            $user->syncPermissions([]);

            return;
        }

        $superAdminOnlyMenuIds = NavMenu::whereIn('slug', ['kecamatan-users', 'kecamatan-settings'])
            ->pluck('id')
            ->all();

        $allowed = NavMenu::whereNotNull('permission_name')
            ->whereNotIn('id', $superAdminOnlyMenuIds)
            ->pluck('permission_name')
            ->merge(
                NavSubMenu::whereNotNull('permission_name')
                    ->whereNotIn('menu_id', $superAdminOnlyMenuIds)
                    ->pluck('permission_name')
            )
            ->map(fn ($p) => trim((string) $p))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $clean = array_values(array_intersect(
            array_map(fn ($p) => trim((string) $p), array_filter($requestedPermissions, 'is_string')),
            $allowed
        ));

        foreach ($clean as $permName) {
            \Spatie\Permission\Models\Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web']);
        }

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
        $user->syncPermissions($clean);
    }
}

<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\NavMenu;
use App\Models\NavSubMenu;
use App\Models\Role;
use App\Models\User;
use App\Services\WhatsApp\WhatsAppManager;
use App\Support\PhoneNormalizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class UserManagementService
{
    public const SUPER_ADMIN_ONLY_MENU_SLUGS = ['kecamatan-users', 'kecamatan-settings'];

    /**
     * Tables & columns referencing users.id checked before allowing permanent delete.
     *
     * @var array<int, array{0: string, 1: string}>
     */
    private const RELATED_RECORD_CHECKS = [
        ['submission', 'submitted_by'],
        ['bukti_dukung', 'uploaded_by'],
        ['verifikasi', 'verifikator_id'],
        ['audit_log', 'user_id'],
        ['public_services', 'handled_by'],
        ['public_service_history', 'user_id'],
        ['berita', 'author_id'],
        ['berita', 'created_by'],
        ['announcements', 'created_by'],
        ['desa_service_operators', 'user_id'],
        ['desa_service_operators', 'created_by'],
        ['umkm', 'owner_user_id'],
        ['loker', 'owner_user_id'],
        ['umkm_locals', 'owner_user_id'],
        ['pembangunan_dokumen_spj', 'uploaded_by'],
        ['pembangunan_dokumen_spj', 'verified_by'],
    ];

    public function __construct(
        private readonly NavigationService $navigationService
    ) {}

    public function isSuperAdmin(User $actor): bool
    {
        return $actor->isCoreSuperAdmin();
    }

    public function isKabupatenSuperAdmin(User $actor): bool
    {
        return $actor->isKabupatenSuperAdmin();
    }

    public function isDesaScopedRole(?Role $role): bool
    {
        if (! $role) {
            return false;
        }

        $name = strtolower(trim((string) ($role->name ?? $role->nama_role ?? '')));

        return in_array($name, array_map('strtolower', User::DESA_SCOPED_ROLES), true);
    }

    public function isKabupatenSuperAdminRole(?Role $role): bool
    {
        if (! $role) {
            return false;
        }

        return strtolower(trim((string) ($role->name ?? $role->nama_role ?? ''))) === User::ROLE_SUPER_ADMIN_KABUPATEN;
    }

    public function canManageTarget(User $actor, User $target): bool
    {
        if ($this->isKabupatenSuperAdmin($actor)) {
            return true;
        }

        if ($this->isSuperAdmin($actor)) {
            return ! $target->isKabupatenSuperAdmin();
        }

        if ($actor->isOperatorKecamatan()) {
            return $this->isDesaScopedRole($target->role);
        }

        return false;
    }

    /**
     * Core assignable roles for the actor. Unused legacy module-admin roles are hidden from dropdowns.
     *
     * @return Collection<int, Role>
     */
    public function getAssignableRoles(User $actor): Collection
    {
        $query = Role::query()->orderBy('id');

        if (! $this->isSuperAdmin($actor)) {
            if ($actor->isOperatorKecamatan()) {
                $desaRoleNames = array_map('strtolower', User::DESA_SCOPED_ROLES);

                return $query->whereIn(DB::raw('LOWER(name)'), $desaRoleNames)->get();
            }

            return collect();
        }

        $coreNames = array_map('strtolower', User::CORE_ASSIGNABLE_ROLES);
        if (! $this->isKabupatenSuperAdmin($actor)) {
            $coreNames = array_values(array_diff($coreNames, [User::ROLE_SUPER_ADMIN_KABUPATEN]));
        }

        return $query->whereIn(DB::raw('LOWER(name)'), $coreNames)->get();
    }

    /**
     * Query users visible/manageable by the actor, with optional filters.
     *
     * @param  array<string, mixed>  $filters
     */
    public function getManageableUsersQuery(User $actor, array $filters = []): Builder
    {
        $query = User::query()->with(['role', 'desa']);

        if (! $this->isSuperAdmin($actor)) {
            if ($actor->isOperatorKecamatan()) {
                $desaRoleNames = array_map('strtolower', User::DESA_SCOPED_ROLES);
                $query->whereHas('role', function (Builder $q) use ($desaRoleNames) {
                    $q->whereIn(DB::raw('LOWER(name)'), $desaRoleNames);
                });
            } else {
                return $query->whereRaw('1 = 0');
            }
        }

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $phoneVariants = preg_match('/\d{4,}/', $search) ? PhoneNormalizer::variants($search) : [];

            $query->where(function (Builder $q) use ($search, $phoneVariants) {
                $q->where('nama_lengkap', 'like', '%'.$search.'%')
                    ->orWhere('username', 'like', '%'.$search.'%')
                    ->orWhere('no_hp', 'like', '%'.$search.'%');

                foreach ($phoneVariants as $variant) {
                    $q->orWhere('no_hp', 'like', '%'.$variant.'%');
                }
            });
        }

        if (! empty($filters['role_id'])) {
            $query->where('role_id', (int) $filters['role_id']);
        }

        if (! empty($filters['desa_id'])) {
            $query->where('desa_id', (int) $filters['desa_id']);
        }

        if (! empty($filters['status']) && in_array($filters['status'], [User::STATUS_AKTIF, User::STATUS_NONAKTIF], true)) {
            $query->where('status', $filters['status']);
        }

        return $query;
    }

    /**
     * @return array{total: int, aktif: int, nonaktif: int, operator_desa: int}
     */
    public function getSummaryStats(User $actor): array
    {
        $base = $this->getManageableUsersQuery($actor);
        $desaRoleNames = array_map('strtolower', User::DESA_SCOPED_ROLES);

        return [
            'total' => (clone $base)->count(),
            'aktif' => (clone $base)->where('status', User::STATUS_AKTIF)->count(),
            'nonaktif' => (clone $base)->where('status', User::STATUS_NONAKTIF)->count(),
            'operator_desa' => (clone $base)->whereHas('role', function (Builder $q) use ($desaRoleNames) {
                $q->whereIn(DB::raw('LOWER(name)'), $desaRoleNames);
            })->count(),
        ];
    }

    public function normalizePhone(?string $raw): ?string
    {
        $trimmed = trim((string) $raw);
        if ($trimmed === '') {
            return null;
        }

        $normalized = PhoneNormalizer::toIndonesian($trimmed);

        return $normalized !== '' ? $normalized : null;
    }

    public function assertRoleAssignable(User $actor, Role $role, ?User $existingTarget = null): void
    {
        $assignableIds = $this->getAssignableRoles($actor)->pluck('id')->all();
        if (in_array($role->id, $assignableIds, true)) {
            return;
        }

        // Allow Super Admin to keep an existing legacy module-admin role unchanged while editing that account.
        if ($this->isSuperAdmin($actor)
            && $existingTarget !== null
            && (int) $existingTarget->role_id === (int) $role->id
            && ! $this->isKabupatenSuperAdminRole($role)) {
            return;
        }

        abort(403, 'Anda tidak berwenang menetapkan role ini.');
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, string>  $permissions
     * @return array{user: User, whatsapp_result: ?array}
     */
    public function createUser(
        User $actor,
        array $data,
        array $permissions = [],
        bool $sendViaWhatsapp = false
    ): array {
        abort_unless($actor->canManageUsers(), 403, 'Anda tidak berwenang menambah pengguna.');

        $role = Role::findOrFail((int) $data['role_id']);
        $this->assertRoleAssignable($actor, $role);

        $isDesaRole = $this->isDesaScopedRole($role);
        $desaId = $data['desa_id'] ?? null;

        if ($isDesaRole && empty($desaId)) {
            throw ValidationException::withMessages([
                'desa_id' => 'Role tingkat Desa wajib memilih Desa penempatan.',
            ]);
        }

        if (! $isDesaRole) {
            $desaId = null;
        }

        $plainPassword = (string) $data['password'];
        $passwordValue = Hash::isHashed($plainPassword) ? $plainPassword : $plainPassword;
        $phone = $this->normalizePhone($data['no_hp'] ?? null);

        $user = User::create([
            'nama_lengkap' => trim((string) $data['nama_lengkap']),
            'username' => trim((string) $data['username']),
            'password' => $passwordValue,
            'role_id' => $role->id,
            'desa_id' => $desaId,
            'no_hp' => $phone,
            'status' => in_array($data['status'] ?? User::STATUS_AKTIF, [User::STATUS_AKTIF, User::STATUS_NONAKTIF], true)
                ? $data['status']
                : User::STATUS_AKTIF,
            'must_change_password' => (bool) ($data['must_change_password'] ?? true),
        ]);

        $user->syncRoles([$role->name]);
        $this->syncWhitelistedPermissions($actor, $user, $role, $permissions);
        $this->navigationService->clearCache($user->id);

        $waResult = null;
        if ($sendViaWhatsapp && ! Hash::isHashed($plainPassword) && filled($user->no_hp)) {
            $waResult = $this->sendCredentialsViaWhatsapp($user, $plainPassword, 'Akun Baru');
        }

        $this->writeAuditLog($actor, $user, 'CREATE_USER', null, [
            'username' => $user->username,
            'nama_lengkap' => $user->nama_lengkap,
            'role' => $role->name,
            'desa_id' => $user->desa_id,
            'status' => $user->status,
            'no_hp' => $user->no_hp,
            'must_change_password' => (bool) $user->must_change_password,
            'sent_via_whatsapp' => (bool) ($waResult['success'] ?? false),
        ]);

        return [
            'user' => $user->fresh(['role', 'desa']),
            'whatsapp_result' => $waResult,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, string>|null  $permissions  Pass null to leave permissions untouched.
     */
    public function updateUser(
        User $actor,
        User $target,
        array $data,
        ?array $permissions = null
    ): User {
        abort_unless($this->canManageTarget($actor, $target), 403, 'Anda tidak berwenang mengubah akun pengguna ini.');

        $role = Role::findOrFail((int) $data['role_id']);
        $this->assertRoleAssignable($actor, $role, $target);

        $newStatus = in_array($data['status'] ?? $target->status, [User::STATUS_AKTIF, User::STATUS_NONAKTIF], true)
            ? $data['status']
            : $target->status;

        if ($target->id === $actor->id && $newStatus === User::STATUS_NONAKTIF) {
            throw ValidationException::withMessages([
                'status' => 'Anda tidak dapat menonaktifkan akun Anda sendiri.',
            ]);
        }

        $isDesaRole = $this->isDesaScopedRole($role);
        $desaId = array_key_exists('desa_id', $data) ? $data['desa_id'] : $target->desa_id;

        if ($isDesaRole && empty($desaId)) {
            throw ValidationException::withMessages([
                'desa_id' => 'Role tingkat Desa wajib memilih Desa penempatan.',
            ]);
        }

        if (! $isDesaRole) {
            $desaId = null;
        }

        $oldSnapshot = [
            'nama_lengkap' => $target->nama_lengkap,
            'role_id' => $target->role_id,
            'role' => $target->role?->name,
            'desa_id' => $target->desa_id,
            'status' => $target->status,
            'no_hp' => $target->no_hp,
            'must_change_password' => (bool) ($target->must_change_password ?? false),
        ];

        $passwordChanged = ! empty($data['password']);
        $roleChanged = (int) $target->role_id !== (int) $role->id;
        $deactivated = $target->status === User::STATUS_AKTIF && $newStatus === User::STATUS_NONAKTIF;

        $updateData = [
            'nama_lengkap' => trim((string) $data['nama_lengkap']),
            'role_id' => $role->id,
            'desa_id' => $desaId,
            'status' => $newStatus,
            'no_hp' => array_key_exists('no_hp', $data) ? $this->normalizePhone($data['no_hp']) : $target->no_hp,
        ];

        if ($passwordChanged) {
            $updateData['password'] = (string) $data['password'];
            if (array_key_exists('must_change_password', $data)) {
                $updateData['must_change_password'] = (bool) $data['must_change_password'];
            }
        } elseif (array_key_exists('must_change_password', $data)) {
            $updateData['must_change_password'] = (bool) $data['must_change_password'];
        }

        if (($passwordChanged || $roleChanged || $deactivated) && $target->id !== $actor->id) {
            $updateData['force_logout_at'] = now();
        }

        $target->update($updateData);
        $target->syncRoles([$role->name]);

        if ($permissions !== null) {
            $this->syncWhitelistedPermissions($actor, $target, $role, $permissions);
        }

        $this->navigationService->clearCache($target->id);

        $this->writeAuditLog($actor, $target, 'UPDATE_USER', $oldSnapshot, [
            'nama_lengkap' => $target->nama_lengkap,
            'role_id' => $target->role_id,
            'role' => $role->name,
            'desa_id' => $target->desa_id,
            'status' => $target->status,
            'no_hp' => $target->no_hp,
            'must_change_password' => (bool) ($target->must_change_password ?? false),
            'password_changed' => $passwordChanged,
            'force_logout_triggered' => isset($updateData['force_logout_at']),
        ]);

        return $target->fresh(['role', 'desa']);
    }

    public function toggleStatus(User $actor, User $target): User
    {
        abort_unless($this->canManageTarget($actor, $target), 403, 'Anda tidak berwenang mengubah status akun ini.');
        abort_if($actor->id === $target->id, 403, 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
        abort_if($target->username === 'admin', 403, 'Akun utama sistem tidak dapat dinonaktifkan.');

        $oldStatus = $target->status;
        $newStatus = $target->status === User::STATUS_AKTIF ? User::STATUS_NONAKTIF : User::STATUS_AKTIF;

        $payload = ['status' => $newStatus];
        if ($newStatus === User::STATUS_NONAKTIF) {
            $payload['force_logout_at'] = now();
        }

        $target->update($payload);
        $this->navigationService->clearCache($target->id);

        $action = $newStatus === User::STATUS_NONAKTIF ? 'USER_DEACTIVATED' : 'USER_ACTIVATED';
        $this->writeAuditLog($actor, $target, $action, ['status' => $oldStatus], [
            'status' => $newStatus,
            'force_logout_triggered' => $newStatus === User::STATUS_NONAKTIF,
        ]);

        return $target->fresh(['role', 'desa']);
    }

    public function forceLogout(User $actor, User $target): User
    {
        abort_unless($this->canManageTarget($actor, $target), 403, 'Anda tidak berwenang memutus sesi akun ini.');
        abort_if($actor->id === $target->id, 403, 'Gunakan tombol Keluar untuk mengakhiri sesi Anda sendiri.');

        $target->forceFill(['force_logout_at' => now()])->save();

        $this->writeAuditLog($actor, $target, 'USER_FORCE_LOGOUT', null, [
            'force_logout_at' => $target->force_logout_at?->toIso8601String(),
        ]);

        return $target->fresh(['role', 'desa']);
    }

    /**
     * Reset password to a strong 12-char readable random password, forcing logout & change on next login.
     *
     * @return array{user: User, plain_password: string, whatsapp_result: ?array}
     */
    public function resetPassword(User $actor, User $target, bool $sendViaWhatsapp = false): array
    {
        abort_unless($this->canManageTarget($actor, $target), 403, 'Anda tidak berwenang mereset password akun ini.');
        abort_if($actor->id === $target->id, 403, 'Gunakan halaman Profil untuk mengubah password Anda sendiri.');
        abort_if(
            $target->username === 'admin' && $actor->username !== 'admin' && ! $this->isKabupatenSuperAdmin($actor),
            403,
            'Hanya Super Admin Kabupaten yang dapat mereset password akun utama sistem.'
        );

        $plainPassword = $this->generateStrongPassword(12);

        $target->update([
            'password' => $plainPassword,
            'must_change_password' => true,
            'force_logout_at' => now(),
        ]);

        $waResult = null;
        if ($sendViaWhatsapp && filled($target->no_hp)) {
            $waResult = $this->sendCredentialsViaWhatsapp($target, $plainPassword, 'Reset Password');
        }

        // Security invariant: NEVER log plaintext password in AuditLog.
        $this->writeAuditLog($actor, $target, 'USER_PASSWORD_RESET', null, [
            'must_change_password' => true,
            'force_logout_triggered' => true,
            'sent_via_whatsapp' => (bool) ($waResult['success'] ?? false),
        ]);

        return [
            'user' => $target->fresh(['role', 'desa']),
            'plain_password' => $plainPassword,
            'whatsapp_result' => $waResult,
        ];
    }

    public function hasRelatedRecords(User $target): bool
    {
        foreach (self::RELATED_RECORD_CHECKS as [$table, $column]) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                continue;
            }

            if (DB::table($table)->where($column, $target->id)->exists()) {
                return true;
            }
        }

        return false;
    }

    public function canPermanentlyDelete(User $actor, User $target): bool
    {
        if (! $this->isSuperAdmin($actor)) {
            return false;
        }

        if ($actor->id === $target->id || $target->username === 'admin') {
            return false;
        }

        if ($target->isKabupatenSuperAdmin() && ! $this->isKabupatenSuperAdmin($actor)) {
            return false;
        }

        if ($target->last_login !== null) {
            return false;
        }

        return ! $this->hasRelatedRecords($target);
    }

    public function permanentlyDelete(User $actor, User $target): void
    {
        abort_unless(
            $this->canPermanentlyDelete($actor, $target),
            403,
            'Akun hanya dapat dihapus permanen oleh Super Admin jika belum pernah login dan tidak memiliki riwayat/relasi data.'
        );

        $snapshot = [
            'username' => $target->username,
            'nama_lengkap' => $target->nama_lengkap,
            'role' => $target->role?->name,
            'desa_id' => $target->desa_id,
        ];
        $targetId = $target->id;

        try {
            $target->syncRoles([]);
            $target->syncPermissions([]);
            $target->delete();
        } catch (QueryException $e) {
            throw ValidationException::withMessages([
                'user' => 'Pengguna masih memiliki relasi data aktif di database. Nonaktifkan statusnya saja.',
            ]);
        }

        $this->navigationService->clearCache($targetId);

        if (Schema::hasTable('audit_log')) {
            AuditLog::create([
                'user_id' => $actor->id,
                'domain' => 'kecamatan',
                'action' => 'USER_PERMANENT_DELETE',
                'table_name' => 'users',
                'record_id' => $targetId,
                'old_values' => $snapshot,
                'new_values' => null,
                'ip_address' => request()?->ip(),
                'user_agent' => request()?->userAgent(),
            ]);
        }
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function getRecentAuditLogs(User $target, int $limit = 10): Collection
    {
        if (! Schema::hasTable('audit_log')) {
            return collect();
        }

        return AuditLog::query()
            ->with('user:id,nama_lengkap,username')
            ->where(function (Builder $q) use ($target) {
                $q->where('user_id', $target->id)
                    ->orWhere(function (Builder $sub) use ($target) {
                        $sub->where('table_name', 'users')
                            ->where('record_id', $target->id);
                    });
            })
            ->latest('created_at')
            ->limit($limit)
            ->get()
            ->map(function (AuditLog $log) {
                return [
                    'id' => $log->id,
                    'action' => strtoupper(str_replace('_', ' ', (string) $log->action)),
                    'table_name' => $log->table_name,
                    'actor' => $log->user?->nama_lengkap ?? $log->user?->username ?? 'Sistem',
                    'ip_address' => $log->ip_address,
                    'created_at' => $log->created_at?->format('d M Y H:i') ?? '-',
                    'created_at_human' => $log->created_at?->diffForHumans() ?? '-',
                    'old_values' => $this->sanitizeAuditPayload($log->old_values),
                    'new_values' => $this->sanitizeAuditPayload($log->new_values),
                ];
            });
    }

    /**
     * Sync only whitelisted permissions from NavMenu/NavSubMenu.
     * Operator Kecamatan is strictly limited to target_dashboard = 'desa'.
     *
     * @param  array<int, mixed>  $requestedPermissions
     */
    public function syncWhitelistedPermissions(User $actor, User $user, Role $role, array $requestedPermissions): void
    {
        if (! Schema::hasTable((new NavMenu)->getTable()) || ! Schema::hasTable('permissions')) {
            return;
        }

        $roleNameLower = strtolower(trim((string) $role->name));
        if (in_array($roleNameLower, ['super admin', User::ROLE_SUPER_ADMIN_KABUPATEN], true)) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            $user->syncPermissions([]);

            return;
        }

        $menuQuery = NavMenu::query()->whereNotIn('slug', self::SUPER_ADMIN_ONLY_MENU_SLUGS);

        if (! $this->isSuperAdmin($actor) && $actor->isOperatorKecamatan()) {
            $menuQuery->where('target_dashboard', 'desa');
        }

        $allowedMenuIds = (clone $menuQuery)->pluck('id')->all();

        $allowed = (clone $menuQuery)
            ->whereNotNull('permission_name')
            ->pluck('permission_name')
            ->merge(
                NavSubMenu::query()
                    ->whereNotNull('permission_name')
                    ->whereIn('menu_id', $allowedMenuIds)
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
            Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web']);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user->syncPermissions($clean);
    }

    /**
     * Send credentials via active WhatsApp gateway using native WhatsApp formatting.
     *
     * @return array{success: bool, message: string}
     */
    public function sendCredentialsViaWhatsapp(User $user, string $plainPassword, string $contextLabel): array
    {
        $phone = $this->normalizePhone($user->no_hp);
        if (! $phone) {
            return ['success' => false, 'message' => 'Nomor WhatsApp pengguna kosong atau tidak valid.'];
        }

        $profile = appProfile();
        $appName = $profile->app_name ?? 'Sistem Informasi Kecamatan';
        $regionName = $profile->full_region_name ?? '';
        $loginUrl = url('/login');

        $message = implode("\n", [
            "*Informasi Akses Akun — {$contextLabel}*",
            trim("{$appName} {$regionName}"),
            '',
            "Halo *{$user->nama_lengkap}*,",
            'Berikut detail akses akun Anda:',
            "• Username: *{$user->username}*",
            "• Password Sementara: *{$plainPassword}*",
            "• Login: {$loginUrl}",
            '',
            'Demi keamanan, sistem akan meminta Anda mengganti password saat login pertama.',
            'Jangan bagikan password ini kepada siapa pun.',
        ]);

        return WhatsAppManager::send($phone, $message);
    }

    public function generateStrongPassword(int $length = 12): string
    {
        $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $lower = 'abcdefghjkmnpqrstuvwxyz';
        $digits = '23456789';
        $symbols = '!@#$%&*';

        $chars = [
            $upper[random_int(0, strlen($upper) - 1)],
            $lower[random_int(0, strlen($lower) - 1)],
            $digits[random_int(0, strlen($digits) - 1)],
            $symbols[random_int(0, strlen($symbols) - 1)],
        ];

        $pool = $upper.$lower.$digits;
        while (count($chars) < max(8, $length)) {
            $chars[] = $pool[random_int(0, strlen($pool) - 1)];
        }

        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }

        return implode('', $chars);
    }

    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    private function writeAuditLog(User $actor, User $target, string $action, ?array $oldValues, ?array $newValues): void
    {
        if (! Schema::hasTable('audit_log')) {
            return;
        }

        $domain = $this->isDesaScopedRole($actor->role) ? 'desa' : 'kecamatan';

        AuditLog::create([
            'user_id' => $actor->id,
            'domain' => $domain,
            'action' => $action,
            'table_name' => 'users',
            'record_id' => $target->id,
            'old_values' => $oldValues ? $this->sanitizeAuditPayload($oldValues) : null,
            'new_values' => $newValues ? $this->sanitizeAuditPayload($newValues) : null,
            'ip_address' => request()?->ip(),
            'user_agent' => request()?->userAgent(),
        ]);
    }

    /**
     * Strip sensitive credential keys before storing or returning audit payloads.
     *
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>|null
     */
    private function sanitizeAuditPayload(?array $payload): ?array
    {
        if (! is_array($payload)) {
            return null;
        }

        $blocked = ['password', 'remember_token', 'plain_password', 'password_confirmation'];
        foreach ($blocked as $key) {
            unset($payload[$key]);
        }

        return $payload;
    }
}

<?php

namespace App\Http\Controllers\Kecamatan;

use App\Http\Controllers\Controller;
use App\Models\Desa;
use App\Models\NavMenu;
use App\Models\User;
use App\Services\UserManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserManagementController extends Controller
{
    public function __construct(
        private readonly UserManagementService $userManagementService
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', User::class);

        $actor = auth()->user();
        $filters = $request->only(['search', 'role_id', 'desa_id', 'status']);

        $users = $this->userManagementService
            ->getManageableUsersQuery($actor, $filters)
            ->latest()
            ->paginate(12)
            ->withQueryString();

        $stats = $this->userManagementService->getSummaryStats($actor);
        $roles = $this->userManagementService->getAssignableRoles($actor);
        $villages = Desa::active()->orderBy('nama_desa')->get();
        $isDelegatedMode = ! $this->userManagementService->isSuperAdmin($actor);

        $deletableIds = $users->getCollection()
            ->filter(fn (User $u) => $this->userManagementService->canPermanentlyDelete($actor, $u))
            ->pluck('id')
            ->all();

        $manageableTargetIds = $users->getCollection()
            ->filter(fn (User $u) => $this->userManagementService->canManageTarget($actor, $u))
            ->pluck('id')
            ->all();

        return view('kecamatan.users.index', compact(
            'users',
            'stats',
            'roles',
            'villages',
            'isDelegatedMode',
            'deletableIds',
            'manageableTargetIds'
        ));
    }

    public function create(): View
    {
        $this->authorize('create', User::class);

        $actor = auth()->user();
        $roles = $this->userManagementService->getAssignableRoles($actor);
        $villages = Desa::active()->orderBy('nama_desa')->get();
        $isDelegatedMode = ! $this->userManagementService->isSuperAdmin($actor);

        $menusQuery = NavMenu::with('subMenus')->orderBy('order');
        if ($isDelegatedMode) {
            $menusQuery->where('target_dashboard', 'desa');
        }
        $menus = $menusQuery->get();

        return view('kecamatan.users.create', compact('roles', 'villages', 'menus', 'isDelegatedMode'));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', User::class);

        $validated = $request->validate([
            'nama_lengkap' => 'required|string|max:150',
            'username' => 'required|string|alpha_dash|unique:users,username|max:50',
            'no_hp' => 'nullable|string|max:25',
            'password' => 'required|string|min:8|confirmed',
            'role_id' => 'required|exists:roles,id',
            'desa_id' => 'nullable|exists:desa,id',
            'status' => 'required|in:aktif,nonaktif',
            'must_change_password' => 'nullable|boolean',
            'send_via_whatsapp' => 'nullable|boolean',
            'permissions' => 'nullable|array',
            'permissions.*' => 'string|max:150',
        ]);

        $result = $this->userManagementService->createUser(
            auth()->user(),
            [
                ...$validated,
                'must_change_password' => $request->boolean('must_change_password'),
            ],
            $request->input('permissions', []),
            $request->boolean('send_via_whatsapp')
        );

        $message = 'Pengguna baru berhasil ditambahkan ke sistem.';
        if ($request->boolean('send_via_whatsapp')) {
            $wa = $result['whatsapp_result'];
            if ($wa && ($wa['success'] ?? false)) {
                $message .= ' Detail akses telah dikirim melalui WhatsApp.';
            } else {
                $message .= ' Namun pengiriman WhatsApp gagal: '.($wa['message'] ?? 'nomor belum diisi.');
            }
        }

        return redirect()->route('kecamatan.users.index')->with('success', $message);
    }

    public function edit(User $user): View
    {
        $this->authorize('update', $user);

        $actor = auth()->user();
        $roles = $this->userManagementService->getAssignableRoles($actor);
        $villages = Desa::active()->orderBy('nama_desa')->get();
        $isDelegatedMode = ! $this->userManagementService->isSuperAdmin($actor);

        // Include target's current legacy role if Super Admin is editing an older module-admin account.
        if (! $isDelegatedMode && $user->role && ! $roles->contains('id', $user->role_id) && ! $this->userManagementService->isKabupatenSuperAdminRole($user->role)) {
            $roles = $roles->push($user->role);
        }

        $menusQuery = NavMenu::with('subMenus')->orderBy('order');
        if ($isDelegatedMode) {
            $menusQuery->where('target_dashboard', 'desa');
        }
        $menus = $menusQuery->get();
        $userPermissions = $user->getDirectPermissions()->pluck('name')->toArray();

        return view('kecamatan.users.edit', compact(
            'user',
            'roles',
            'villages',
            'menus',
            'userPermissions',
            'isDelegatedMode'
        ));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);

        $validated = $request->validate([
            'nama_lengkap' => 'required|string|max:150',
            'no_hp' => 'nullable|string|max:25',
            'role_id' => 'required|exists:roles,id',
            'desa_id' => 'nullable|exists:desa,id',
            'status' => 'required|in:aktif,nonaktif',
            'password' => 'nullable|string|min:8|confirmed',
            'must_change_password' => 'nullable|boolean',
            'permissions' => 'nullable|array',
            'permissions.*' => 'string|max:150',
        ]);

        $payload = $validated;
        if ($request->filled('password')) {
            $payload['must_change_password'] = $request->boolean('must_change_password');
        } elseif ($request->has('must_change_password')) {
            $payload['must_change_password'] = $request->boolean('must_change_password');
        } else {
            $payload['must_change_password'] = false;
        }

        $this->userManagementService->updateUser(
            auth()->user(),
            $user,
            $payload,
            $request->input('permissions', [])
        );

        return redirect()->route('kecamatan.users.index')
            ->with('success', 'Data pengguna berhasil diperbarui.');
    }

    public function destroy(User $user): RedirectResponse
    {
        $this->authorize('toggleStatus', $user);

        if ($user->status === User::STATUS_AKTIF) {
            $this->userManagementService->toggleStatus(auth()->user(), $user);
        }

        return back()->with('success', 'Akses pengguna telah dinonaktifkan dan sesi aktifnya diputus.');
    }

    public function toggleStatus(User $user): RedirectResponse
    {
        $this->authorize('toggleStatus', $user);

        $updated = $this->userManagementService->toggleStatus(auth()->user(), $user);
        $label = $updated->status === User::STATUS_AKTIF ? 'diaktifkan kembali' : 'dinonaktifkan dan sesi aktifnya diputus';

        return back()->with('success', "Akun {$updated->nama_lengkap} berhasil {$label}.");
    }

    public function forceLogout(User $user): RedirectResponse
    {
        $this->authorize('forceLogout', $user);

        $this->userManagementService->forceLogout(auth()->user(), $user);

        return back()->with('success', "Sesi aktif {$user->nama_lengkap} telah diputus. Pengguna wajib login kembali.");
    }

    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        $this->authorize('resetPassword', $user);

        $sendViaWa = $request->boolean('send_via_whatsapp');
        $result = $this->userManagementService->resetPassword(auth()->user(), $user, $sendViaWa);

        $wa = $result['whatsapp_result'];

        return redirect()->route('kecamatan.users.index')
            ->with('reset_credentials', [
                'nama' => $user->nama_lengkap,
                'username' => $user->username,
                'password' => $result['plain_password'],
                'wa_requested' => $sendViaWa,
                'wa_sent' => (bool) ($wa['success'] ?? false),
                'wa_message' => $wa['message'] ?? null,
            ])
            ->with('success', "Password {$user->nama_lengkap} berhasil direset. Pengguna wajib mengganti password saat login berikutnya.");
    }

    public function destroyPermanent(User $user): RedirectResponse
    {
        $this->authorize('permanentDelete', $user);

        $nama = $user->nama_lengkap;
        $this->userManagementService->permanentlyDelete(auth()->user(), $user);

        return redirect()->route('kecamatan.users.index')
            ->with('success', "Akun {$nama} telah dihapus permanen dari sistem.");
    }

    public function auditLogs(User $user): JsonResponse
    {
        $this->authorize('view', $user);

        $logs = $this->userManagementService->getRecentAuditLogs($user, 10);

        return response()->json([
            'user' => [
                'id' => $user->id,
                'nama_lengkap' => $user->nama_lengkap,
                'username' => $user->username,
            ],
            'logs' => $logs,
        ]);
    }
}

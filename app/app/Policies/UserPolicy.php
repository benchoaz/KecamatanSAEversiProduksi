<?php

namespace App\Policies;

use App\Models\User;
use App\Services\UserManagementService;

class UserPolicy
{
    public function __construct(
        private readonly UserManagementService $userManagementService
    ) {}

    public function viewAny(User $user): bool
    {
        return $user->canManageUsers();
    }

    public function view(User $user, User $target): bool
    {
        return $this->userManagementService->canManageTarget($user, $target);
    }

    public function create(User $user): bool
    {
        return $user->canManageUsers();
    }

    public function update(User $user, User $target): bool
    {
        return $this->userManagementService->canManageTarget($user, $target);
    }

    public function toggleStatus(User $user, User $target): bool
    {
        if (! $this->userManagementService->canManageTarget($user, $target)) {
            return false;
        }

        return $user->id !== $target->id && $target->username !== 'admin';
    }

    public function forceLogout(User $user, User $target): bool
    {
        if (! $this->userManagementService->canManageTarget($user, $target)) {
            return false;
        }

        return $user->id !== $target->id;
    }

    public function resetPassword(User $user, User $target): bool
    {
        if (! $this->userManagementService->canManageTarget($user, $target)) {
            return false;
        }

        if ($user->id === $target->id) {
            return false;
        }

        if ($target->username === 'admin'
            && $user->username !== 'admin'
            && ! $user->isKabupatenSuperAdmin()) {
            return false;
        }

        return true;
    }

    public function delete(User $user, User $target): bool
    {
        if (! $user->isCoreSuperAdmin()) {
            return false;
        }

        if ($user->id === $target->id || $target->username === 'admin') {
            return false;
        }

        if ($target->isKabupatenSuperAdmin() && ! $user->isKabupatenSuperAdmin()) {
            return false;
        }

        return true;
    }

    public function permanentDelete(User $user, User $target): bool
    {
        return $this->userManagementService->canPermanentlyDelete($user, $target);
    }

    public function deleteAny(User $user): bool
    {
        return $user->isCoreSuperAdmin();
    }
}

<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    private function isSuperAdmin(User $user): bool
    {
        return $user->isSuperAdmin()
            || $user->username === 'admin'
            || $user->hasRole('super_admin_kabupaten');
    }

    private function isKabupatenSuperAdmin(User $user): bool
    {
        $roleName = strtolower(trim((string) ($user->role?->name ?? '')));

        return $roleName === 'super_admin_kabupaten'
            || $user->hasRole('super_admin_kabupaten');
    }

    public function viewAny(User $user): bool
    {
        return $this->isSuperAdmin($user);
    }

    public function view(User $user, User $target): bool
    {
        return $this->isSuperAdmin($user);
    }

    public function create(User $user): bool
    {
        return $this->isSuperAdmin($user);
    }

    public function update(User $user, User $target): bool
    {
        if (! $this->isSuperAdmin($user)) {
            return false;
        }

        if ($this->isKabupatenSuperAdmin($target) && ! $this->isKabupatenSuperAdmin($user)) {
            return false;
        }

        return true;
    }

    public function delete(User $user, User $target): bool
    {
        if (! $this->isSuperAdmin($user)) {
            return false;
        }

        if ($user->id === $target->id || $target->username === 'admin') {
            return false;
        }

        if ($this->isKabupatenSuperAdmin($target) && ! $this->isKabupatenSuperAdmin($user)) {
            return false;
        }

        return true;
    }

    public function deleteAny(User $user): bool
    {
        return $this->isSuperAdmin($user);
    }
}

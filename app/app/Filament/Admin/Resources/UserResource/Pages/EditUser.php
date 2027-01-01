<?php

namespace App\Filament\Admin\Resources\UserResource\Pages;

use App\Filament\Admin\Resources\UserResource;
use App\Models\User;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (UserResource::isProtectedKabupatenRoleId($data['role_id'] ?? null)
            && ! UserResource::actorIsKabupatenSuperAdmin(auth()->user())) {
            abort(403, 'Hanya Super Admin Kabupaten yang dapat menetapkan role super_admin_kabupaten.');
        }

        if ($this->record->id === auth()->id()
            && strtolower((string) ($data['status'] ?? User::STATUS_AKTIF)) !== User::STATUS_AKTIF) {
            abort(403, 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
        }

        // Username is immutable on edit
        unset($data['username']);

        return $data;
    }

    protected function afterSave(): void
    {
        $roleName = $this->record->role?->name;
        if ($roleName) {
            $this->record->syncRoles([$roleName]);
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->visible(fn (): bool => UserResource::canDelete($this->record)),
        ];
    }
}

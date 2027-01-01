<?php

namespace App\Filament\Admin\Resources\UserResource\Pages;

use App\Filament\Admin\Resources\UserResource;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (UserResource::isProtectedKabupatenRoleId($data['role_id'] ?? null)
            && ! UserResource::actorIsKabupatenSuperAdmin(auth()->user())) {
            abort(403, 'Hanya Super Admin Kabupaten yang dapat menetapkan role super_admin_kabupaten.');
        }

        return $data;
    }

    protected function afterCreate(): void
    {
        $roleName = $this->record->role?->name;
        if ($roleName) {
            $this->record->syncRoles([$roleName]);
        }
    }
}

<?php

namespace App\Filament\Admin\Resources\UserResource\Pages;

use App\Filament\Admin\Resources\UserResource;
use App\Services\NavigationService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Validation\ValidationException;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (UserResource::isProtectedKabupatenRoleId($data['role_id'] ?? null)
            && ! UserResource::actorIsKabupatenSuperAdmin(auth()->user())) {
            abort(403, 'Hanya Super Admin Kabupaten yang dapat menetapkan role super_admin_kabupaten.');
        }

        if (UserResource::isDesaScopedRoleId($data['role_id'] ?? null)) {
            if (empty($data['desa_id'])) {
                throw ValidationException::withMessages([
                    'desa_id' => 'Role tingkat Desa wajib memilih Desa penempatan.',
                ]);
            }
        } else {
            $data['desa_id'] = null;
        }

        return $data;
    }

    protected function afterCreate(): void
    {
        $roleName = $this->record->role?->name;
        if ($roleName) {
            $this->record->syncRoles([$roleName]);
        }

        app(NavigationService::class)->clearCache($this->record->id);
    }
}

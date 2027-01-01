<?php

namespace App\Filament\Admin\Resources\UserResource\Pages;

use App\Filament\Admin\Resources\UserResource;
use App\Models\User;
use App\Services\NavigationService;
use App\Services\UserManagementService;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Validation\ValidationException;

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

        if (UserResource::isDesaScopedRoleId($data['role_id'] ?? null)) {
            if (empty($data['desa_id'])) {
                throw ValidationException::withMessages([
                    'desa_id' => 'Role tingkat Desa wajib memilih Desa penempatan.',
                ]);
            }
        } else {
            $data['desa_id'] = null;
        }

        $passwordChanged = ! empty($data['password']);
        $roleChanged = (int) ($data['role_id'] ?? $this->record->role_id) !== (int) $this->record->role_id;
        $deactivated = $this->record->status === User::STATUS_AKTIF
            && strtolower((string) ($data['status'] ?? $this->record->status)) === User::STATUS_NONAKTIF;

        if (($passwordChanged || $roleChanged || $deactivated) && $this->record->id !== auth()->id()) {
            $data['force_logout_at'] = now();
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

        app(NavigationService::class)->clearCache($this->record->id);
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->label('Hapus Permanen')
                ->visible(fn (): bool => UserResource::canDelete($this->record)
                    && auth()->user() !== null
                    && app(UserManagementService::class)->canPermanentlyDelete(auth()->user(), $this->record))
                ->action(function (): void {
                    $actor = auth()->user();
                    if (! $actor) {
                        abort(403);
                    }

                    try {
                        app(UserManagementService::class)->permanentlyDelete($actor, $this->record);

                        Notification::make()
                            ->success()
                            ->title('Akun dihapus permanen')
                            ->send();

                        $this->redirect(UserResource::getUrl('index'));
                    } catch (ValidationException $e) {
                        Notification::make()
                            ->danger()
                            ->title('Tidak dapat menghapus user')
                            ->body(collect($e->errors())->flatten()->first() ?? 'Pengguna masih memiliki relasi data.')
                            ->send();
                    }
                }),
        ];
    }
}

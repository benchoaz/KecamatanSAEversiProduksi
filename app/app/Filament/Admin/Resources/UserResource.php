<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\UserResource\Pages;
use App\Models\Role;
use App\Models\User;
use App\Services\UserManagementService;
use App\Support\PhoneNormalizer;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class UserResource extends Resource
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static string|\UnitEnum|null $navigationGroup = 'SISTEM';

    public static function actorIsSuperAdmin(?User $user): bool
    {
        return (bool) ($user && $user->isCoreSuperAdmin());
    }

    public static function actorIsKabupatenSuperAdmin(?User $user): bool
    {
        return (bool) ($user && $user->isKabupatenSuperAdmin());
    }

    public static function isProtectedKabupatenRoleId(mixed $roleId): bool
    {
        if (! $roleId) {
            return false;
        }

        $roleName = Role::query()->whereKey($roleId)->value('name');

        return strtolower(trim((string) $roleName)) === User::ROLE_SUPER_ADMIN_KABUPATEN;
    }

    public static function isDesaScopedRoleId(mixed $roleId): bool
    {
        if (! $roleId) {
            return false;
        }

        $roleName = strtolower(trim((string) Role::query()->whereKey($roleId)->value('name')));

        return in_array($roleName, array_map('strtolower', User::DESA_SCOPED_ROLES), true);
    }

    public static function canViewAny(): bool
    {
        return self::actorIsSuperAdmin(auth()->user());
    }

    public static function canCreate(): bool
    {
        return self::actorIsSuperAdmin(auth()->user());
    }

    public static function canView(Model $record): bool
    {
        return self::actorIsSuperAdmin(auth()->user());
    }

    public static function canEdit(Model $record): bool
    {
        $actor = auth()->user();
        if (! self::actorIsSuperAdmin($actor)) {
            return false;
        }

        if ($record instanceof User
            && self::actorIsKabupatenSuperAdmin($record)
            && ! self::actorIsKabupatenSuperAdmin($actor)) {
            return false;
        }

        return true;
    }

    public static function canDelete(Model $record): bool
    {
        $actor = auth()->user();
        if (! self::actorIsSuperAdmin($actor)) {
            return false;
        }

        if ($record instanceof User) {
            if ($record->id === $actor->id || $record->username === 'admin') {
                return false;
            }

            if (self::actorIsKabupatenSuperAdmin($record) && ! self::actorIsKabupatenSuperAdmin($actor)) {
                return false;
            }
        }

        return true;
    }

    public static function canDeleteAny(): bool
    {
        return self::actorIsSuperAdmin(auth()->user());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Pengguna')
                    ->schema([
                        Forms\Components\TextInput::make('nama_lengkap')
                            ->label('Nama Lengkap')
                            ->required()
                            ->maxLength(150),
                        Forms\Components\TextInput::make('username')
                            ->required()
                            ->alphaDash()
                            ->unique(ignoreRecord: true)
                            ->disabledOn('edit')
                            ->maxLength(50),
                        Forms\Components\TextInput::make('no_hp')
                            ->label('Nomor WhatsApp')
                            ->placeholder('0812xxxxxxxx / 62812xxxxxxxx')
                            ->maxLength(25)
                            ->dehydrateStateUsing(function (?string $state): ?string {
                                $trimmed = trim((string) $state);
                                if ($trimmed === '') {
                                    return null;
                                }

                                $normalized = PhoneNormalizer::toIndonesian($trimmed);

                                return $normalized !== '' ? $normalized : null;
                            }),
                        Forms\Components\TextInput::make('password')
                            ->password()
                            ->revealable()
                            ->minLength(8)
                            ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? Hash::make($state) : null)
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->required(fn (string $context): bool => $context === 'create'),
                        Forms\Components\Select::make('role_id')
                            ->label('Role / Peran')
                            ->relationship(
                                'role',
                                'name',
                                modifyQueryUsing: function (Builder $query, ?User $record): Builder {
                                    $coreNames = array_map('strtolower', User::CORE_ASSIGNABLE_ROLES);
                                    if (! self::actorIsKabupatenSuperAdmin(auth()->user())) {
                                        $coreNames = array_values(array_diff($coreNames, [User::ROLE_SUPER_ADMIN_KABUPATEN]));
                                    }

                                    return $query->where(fn (Builder $q) => $q
                                        ->whereIn(DB::raw('LOWER(name)'), $coreNames)
                                        ->when(
                                            $record?->role_id && (! self::isProtectedKabupatenRoleId($record->role_id) || self::actorIsKabupatenSuperAdmin(auth()->user())),
                                            fn (Builder $sub) => $sub->orWhereKey($record->role_id)
                                        )
                                    );
                                }
                            )
                            ->live()
                            ->required()
                            ->preload()
                            ->searchable(),
                        Forms\Components\Select::make('desa_id')
                            ->label('Desa Penempatan')
                            ->relationship('desa', 'nama_desa')
                            ->preload()
                            ->searchable()
                            ->visible(fn (Get $get): bool => self::isDesaScopedRoleId($get('role_id')))
                            ->required(fn (Get $get): bool => self::isDesaScopedRoleId($get('role_id'))),
                        Forms\Components\Select::make('status')
                            ->options([
                                User::STATUS_AKTIF => 'Aktif',
                                User::STATUS_NONAKTIF => 'Non-Aktif',
                            ])
                            ->default(User::STATUS_AKTIF)
                            ->required()
                            ->native(false),
                        Forms\Components\Toggle::make('must_change_password')
                            ->label('Wajib ganti password saat login pertama')
                            ->default(fn (string $context): bool => $context === 'create')
                            ->inline(false),
                    ])->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('nama_lengkap')
                    ->label('Nama Lengkap')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('username')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('no_hp')
                    ->label('WhatsApp')
                    ->placeholder('—')
                    ->searchable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('role.name')
                    ->label('Role')
                    ->badge()
                    ->placeholder('Tanpa Role')
                    ->color(fn (?string $state): string => match ($state) {
                        'Super Admin', 'super_admin_kabupaten' => 'danger',
                        'Operator Kecamatan' => 'warning',
                        'Operator Desa', 'operator_layanan_desa' => 'success',
                        default => 'gray',
                    })
                    ->sortable(),
                Tables\Columns\TextColumn::make('desa.nama_desa')
                    ->label('Desa')
                    ->placeholder('Kecamatan')
                    ->sortable(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn (?string $state): string => match ($state) {
                        User::STATUS_AKTIF => 'success',
                        User::STATUS_NONAKTIF => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\IconColumn::make('must_change_password')
                    ->label('Wajib Ganti')
                    ->boolean()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('last_login')
                    ->label('Login Terakhir')
                    ->dateTime('d M Y H:i')
                    ->placeholder('Belum pernah')
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('role')
                    ->relationship('role', 'name'),
                Tables\Filters\SelectFilter::make('desa')
                    ->relationship('desa', 'nama_desa'),
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        User::STATUS_AKTIF => 'Aktif',
                        User::STATUS_NONAKTIF => 'Non-Aktif',
                    ]),
            ])
            ->recordActions([
                Actions\EditAction::make(),
                Actions\Action::make('toggleStatus')
                    ->label(fn (User $record): string => $record->status === User::STATUS_AKTIF ? 'Nonaktifkan' : 'Aktifkan')
                    ->icon('heroicon-o-power')
                    ->color(fn (User $record): string => $record->status === User::STATUS_AKTIF ? 'danger' : 'success')
                    ->requiresConfirmation()
                    ->visible(function (User $record): bool {
                        $actor = auth()->user();

                        return $actor !== null
                            && $record->id !== $actor->id
                            && $record->username !== 'admin'
                            && self::canEdit($record);
                    })
                    ->action(function (User $record): void {
                        $actor = auth()->user();
                        if (! $actor) {
                            abort(403);
                        }

                        $updated = app(UserManagementService::class)->toggleStatus($actor, $record);
                        $label = $updated->status === User::STATUS_AKTIF ? 'diaktifkan' : 'dinonaktifkan & sesi diputus';

                        Notification::make()
                            ->success()
                            ->title("Akun {$label}")
                            ->body("Status akun {$updated->nama_lengkap} berhasil diperbarui.")
                            ->send();
                    }),
                Actions\Action::make('forceLogout')
                    ->label('Paksa Logout')
                    ->icon('heroicon-o-arrow-right-on-rectangle')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->visible(function (User $record): bool {
                        $actor = auth()->user();

                        return $actor !== null
                            && $record->id !== $actor->id
                            && self::canEdit($record);
                    })
                    ->action(function (User $record): void {
                        $actor = auth()->user();
                        if (! $actor) {
                            abort(403);
                        }

                        app(UserManagementService::class)->forceLogout($actor, $record);

                        Notification::make()
                            ->success()
                            ->title('Sesi aktif diputus')
                            ->body("Pengguna {$record->nama_lengkap} wajib login kembali.")
                            ->send();
                    }),
                Actions\Action::make('resetPassword')
                    ->label('Reset Sandi')
                    ->icon('heroicon-o-key')
                    ->color('warning')
                    ->visible(function (User $record): bool {
                        $actor = auth()->user();

                        return $actor !== null
                            && $record->id !== $actor->id
                            && self::canEdit($record)
                            && ($record->username !== 'admin' || $actor->username === 'admin' || self::actorIsKabupatenSuperAdmin($actor));
                    })
                    ->schema([
                        Forms\Components\Toggle::make('send_via_whatsapp')
                            ->label('Kirim password sementara ke WhatsApp pengguna')
                            ->default(false),
                    ])
                    ->action(function (User $record, array $data): void {
                        $actor = auth()->user();
                        if (! $actor) {
                            abort(403);
                        }

                        $result = app(UserManagementService::class)->resetPassword(
                            $actor,
                            $record,
                            (bool) ($data['send_via_whatsapp'] ?? false)
                        );

                        $body = "Password sementara untuk {$record->username}: {$result['plain_password']}. Wajib diganti saat login berikutnya.";
                        if (! empty($data['send_via_whatsapp'])) {
                            $wa = $result['whatsapp_result'];
                            $body .= ($wa['success'] ?? false)
                                ? ' (Terkirim ke WhatsApp)'
                                : ' (Gagal kirim WA: '.($wa['message'] ?? 'nomor kosong').')';
                        }

                        Notification::make()
                            ->warning()
                            ->title('Password berhasil direset (Salin Sekarang)')
                            ->body($body)
                            ->persistent()
                            ->send();
                    }),
                Actions\DeleteAction::make()
                    ->label('Hapus Permanen')
                    ->visible(function (User $record): bool {
                        $actor = auth()->user();

                        return $actor !== null
                            && app(UserManagementService::class)->canPermanentlyDelete($actor, $record);
                    })
                    ->action(function (User $record): void {
                        $actor = auth()->user();
                        if (! $actor) {
                            abort(403);
                        }

                        try {
                            app(UserManagementService::class)->permanentlyDelete($actor, $record);

                            Notification::make()
                                ->success()
                                ->title('Akun dihapus permanen')
                                ->send();
                        } catch (ValidationException $e) {
                            Notification::make()
                                ->danger()
                                ->title('Tidak dapat menghapus user')
                                ->body(collect($e->errors())->flatten()->first() ?? 'Pengguna masih memiliki relasi data.')
                                ->send();
                        }
                    }),
            ])
            ->toolbarActions([
                Actions\BulkActionGroup::make([
                    Actions\BulkAction::make('deactivateSelected')
                        ->label('Nonaktifkan Terpilih')
                        ->icon('heroicon-o-power')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->action(function (Collection $records): void {
                            $actor = auth()->user();
                            if (! $actor) {
                                abort(403);
                            }

                            $service = app(UserManagementService::class);
                            $deactivated = 0;
                            $skipped = 0;

                            foreach ($records as $record) {
                                if (! $record instanceof User
                                    || $record->id === $actor->id
                                    || $record->username === 'admin'
                                    || ! $service->canManageTarget($actor, $record)
                                    || $record->status === User::STATUS_NONAKTIF) {
                                    $skipped++;

                                    continue;
                                }

                                $service->toggleStatus($actor, $record);
                                $deactivated++;
                            }

                            Notification::make()
                                ->success()
                                ->title('Proses nonaktifkan selesai')
                                ->body("{$deactivated} akun dinonaktifkan, {$skipped} dilewati/dilindungi.")
                                ->send();
                        }),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}

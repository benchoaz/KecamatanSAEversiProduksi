<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\UserResource\Pages;
use App\Models\Role;
use App\Models\User;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;

class UserResource extends Resource
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static string|\UnitEnum|null $navigationGroup = 'SISTEM';

    public static function actorIsSuperAdmin(?User $user): bool
    {
        return (bool) ($user && (
            $user->isSuperAdmin()
            || $user->username === 'admin'
            || $user->hasRole('super_admin_kabupaten')
        ));
    }

    public static function actorIsKabupatenSuperAdmin(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        $roleName = strtolower(trim((string) ($user->role?->name ?? '')));

        return $roleName === 'super_admin_kabupaten'
            || $user->hasRole('super_admin_kabupaten');
    }

    public static function isProtectedKabupatenRoleId(mixed $roleId): bool
    {
        if (! $roleId) {
            return false;
        }

        $roleName = Role::query()->whereKey($roleId)->value('name');

        return strtolower(trim((string) $roleName)) === 'super_admin_kabupaten';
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
                            ->required()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('username')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->disabledOn('edit')
                            ->maxLength(255),
                        Forms\Components\TextInput::make('password')
                            ->password()
                            ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? Hash::make($state) : null)
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->required(fn (string $context): bool => $context === 'create'),
                        Forms\Components\Select::make('role_id')
                            ->relationship(
                                'role',
                                'name',
                                modifyQueryUsing: function (Builder $query): Builder {
                                    if (! self::actorIsKabupatenSuperAdmin(auth()->user())) {
                                        $query->whereRaw('LOWER(name) != ?', ['super_admin_kabupaten']);
                                    }

                                    return $query;
                                }
                            )
                            ->required()
                            ->preload()
                            ->searchable(),
                        Forms\Components\Select::make('desa_id')
                            ->relationship('desa', 'nama_desa')
                            ->preload()
                            ->searchable(),
                        Forms\Components\Select::make('status')
                            ->options([
                                User::STATUS_AKTIF => 'Aktif',
                                User::STATUS_NONAKTIF => 'Non-Aktif',
                            ])
                            ->required()
                            ->native(false),
                    ])->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('nama_lengkap')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('username')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('role.name')
                    ->label('Role')
                    ->badge()
                    ->color(fn (?string $state): string => match ($state) {
                        'Super Admin' => 'danger',
                        'Operator Kecamatan' => 'warning',
                        'Operator Desa' => 'success',
                        default => 'gray',
                    })
                    ->sortable(),
                Tables\Columns\TextColumn::make('desa.nama_desa')
                    ->label('Desa')
                    ->placeholder('Kecamatan')
                    ->sortable(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        User::STATUS_AKTIF => 'success',
                        User::STATUS_NONAKTIF => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('last_login')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('role')
                    ->relationship('role', 'name'),
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        User::STATUS_AKTIF => 'Aktif',
                        User::STATUS_NONAKTIF => 'Non-Aktif',
                    ]),
            ])
            ->recordActions([
                Actions\EditAction::make(),
                Actions\DeleteAction::make()
                    ->visible(fn (User $record): bool => self::canDelete($record))
                    ->action(function (User $record) {
                        if (! self::canDelete($record)) {
                            abort(403, 'Anda tidak berwenang menghapus akun ini.');
                        }

                        try {
                            $record->delete();
                        } catch (QueryException $e) {
                            Notification::make()
                                ->danger()
                                ->title('Tidak dapat menghapus user')
                                ->body('Pengguna masih memiliki relasi data aktif. Nonaktifkan statusnya saja.')
                                ->send();
                        }
                    }),
            ])
            ->toolbarActions([
                Actions\BulkActionGroup::make([
                    Actions\DeleteBulkAction::make()
                        ->action(function (Collection $records) {
                            $blocked = 0;
                            $protected = 0;
                            foreach ($records as $record) {
                                if (! $record instanceof User || ! self::canDelete($record)) {
                                    $protected++;

                                    continue;
                                }

                                try {
                                    $record->delete();
                                } catch (QueryException) {
                                    $blocked++;
                                }
                            }
                            if ($blocked > 0 || $protected > 0) {
                                Notification::make()
                                    ->warning()
                                    ->title('Sebagian user tidak dihapus')
                                    ->body("{$protected} akun dilindungi, {$blocked} pengguna masih memiliki data terkait. Nonaktifkan statusnya saja.")
                                    ->send();
                            }
                        }),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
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

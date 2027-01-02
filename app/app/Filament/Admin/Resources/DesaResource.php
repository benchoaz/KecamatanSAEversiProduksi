<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\DesaResource\Pages;
use App\Models\Desa;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;

class DesaResource extends Resource
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-home-modern';

    protected static string|\UnitEnum|null $navigationGroup = 'MASTER DATA';

    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return (bool) ($user && ($user->isSuperAdmin() || $user->isOperatorKecamatan()));
    }

    public static function canView(Model $record): bool
    {
        return self::canViewAny();
    }

    public static function canCreate(): bool
    {
        return self::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        return self::canViewAny();
    }

    public static function canDelete(Model $record): bool
    {
        return (bool) auth()->user()?->isSuperAdmin();
    }

    public static function canDeleteAny(): bool
    {
        return (bool) auth()->user()?->isSuperAdmin();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Desa')
                    ->schema([
                        Forms\Components\TextInput::make('kode_desa')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->maxLength(20),
                        Forms\Components\TextInput::make('nama_desa')
                            ->required()
                            ->maxLength(100),
                        Forms\Components\TextInput::make('kecamatan')
                            ->default(fn () => appProfile()->short_region_name)
                            ->required(),
                        Forms\Components\TextInput::make('kabupaten')
                            ->default(fn () => appProfile()->short_parent_region_name)
                            ->required(),
                        Forms\Components\Select::make('status')
                            ->options([
                                Desa::STATUS_AKTIF => 'Aktif',
                                Desa::STATUS_TIDAK_AKTIF => 'Tidak Aktif',
                            ])
                            ->required()
                            ->native(false),
                        Forms\Components\TextInput::make('telepon')
                            ->tel()
                            ->maxLength(20),
                        Forms\Components\TextInput::make('email')
                            ->email()
                            ->maxLength(100),
                        Forms\Components\TextInput::make('website')
                            ->url()
                            ->maxLength(255)
                            ->placeholder('https://namadesa.tatadesa.com'),
                        Forms\Components\Textarea::make('alamat_kantor')
                            ->columnSpanFull(),
                    ])->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('kode_desa')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('nama_desa')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        Desa::STATUS_AKTIF => 'success',
                        Desa::STATUS_TIDAK_AKTIF => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('kecamatan')
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('kabupaten')
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('telepon')
                    ->searchable(),
                Tables\Columns\TextColumn::make('email')
                    ->searchable(),
                Tables\Columns\TextColumn::make('website')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        Desa::STATUS_AKTIF => 'Aktif',
                        Desa::STATUS_TIDAK_AKTIF => 'Tidak Aktif',
                    ]),
            ])
            ->recordActions([
                Actions\EditAction::make(),
                Actions\DeleteAction::make()
                    ->action(function (Desa $record) {
                        try {
                            $record->delete();
                        } catch (QueryException) {
                            Notification::make()
                                ->danger()
                                ->title('Tidak dapat menghapus desa')
                                ->body('Desa masih memiliki data terkait (personil, dokumen, layanan, atau laporan). Ubah status menjadi Tidak Aktif saja.')
                                ->send();
                        }
                    }),
            ])
            ->toolbarActions([
                Actions\BulkActionGroup::make([
                    Actions\DeleteBulkAction::make()
                        ->action(function (Collection $records) {
                            $blocked = 0;
                            foreach ($records as $record) {
                                try {
                                    $record->delete();
                                } catch (QueryException) {
                                    $blocked++;
                                }
                            }
                            if ($blocked > 0) {
                                Notification::make()
                                    ->warning()
                                    ->title('Sebagian desa tidak dihapus')
                                    ->body("{$blocked} desa masih memiliki data terkait. Ubah status menjadi Tidak Aktif saja.")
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
            'index' => Pages\ListDesas::route('/'),
            'create' => Pages\CreateDesa::route('/create'),
            'edit' => Pages\EditDesa::route('/{record}/edit'),
        ];
    }
}

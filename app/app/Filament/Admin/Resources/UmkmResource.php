<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\UmkmResource\Pages;
use App\Filament\Admin\Resources\UmkmResource\RelationManagers;
use App\Models\Desa;
use App\Models\Umkm;
use App\Models\UmkmAdminLog;
use App\Models\User;
use Filament\Actions;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class UmkmResource extends Resource
{
    public static function isUmkmManager(?User $user): bool
    {
        return (bool) ($user && (
            $user->isSuperAdmin()
            || $user->isOperatorKecamatan()
            || $user->hasRole(User::ROLE_UMKM_ADMIN)
        ));
    }

    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return self::isUmkmManager($user)
            || (bool) ($user && $user->isOperatorDesa() && $user->desa_id !== null);
    }

    public static function canCreate(): bool
    {
        return self::canViewAny();
    }

    public static function canView(Model $record): bool
    {
        $user = auth()->user();
        if (self::isUmkmManager($user)) {
            return true;
        }

        if ($user && $user->isOperatorDesa() && $user->desa_id !== null) {
            $namaDesa = (string) ($user->desa?->nama_desa ?? '');

            return $namaDesa !== '' && strcasecmp(trim((string) $record->desa), trim($namaDesa)) === 0;
        }

        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return self::canView($record);
    }

    public static function canDelete(Model $record): bool
    {
        return self::canView($record);
    }

    public static function canDeleteAny(): bool
    {
        return self::isUmkmManager(auth()->user());
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();

        if ($user && $user->isOperatorDesa()) {
            // Operator Desa only sees UMKM from their village
            $namaDesa = $user->desa->nama_desa ?? '';

            return $query->where('desa', $namaDesa);
        }

        // Super Admin, Operator Kecamatan, and umkm_admin can see all
        return $query;
    }

    protected static ?string $model = Umkm::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-storefront';

    protected static ?string $navigationLabel = 'UMKM Rakyat';

    protected static ?string $modelLabel = 'UMKM Rakyat';

    protected static ?string $pluralModelLabel = 'UMKM Rakyat';

    protected static string|\UnitEnum|null $navigationGroup = null; // Top level as requested

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Identitas Usaha')
                    ->schema([
                        Forms\Components\TextInput::make('nama_usaha')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('nama_pemilik')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('no_wa')
                            ->required()
                            ->tel()
                            ->maxLength(255),
                        Forms\Components\Select::make('desa')
                            ->required()
                            ->options(fn () => Desa::orderBy('nama_desa')->pluck('nama_desa', 'nama_desa'))
                            ->searchable(),
                        Forms\Components\TextInput::make('jenis_usaha')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\Textarea::make('deskripsi')
                            ->maxLength(65535)
                            ->columnSpanFull(),
                    ])->columns(2),

                Section::make('Status & Teknis')
                    ->schema([
                        Forms\Components\Select::make('status')
                            ->options([
                                'pending' => 'Pending Verification',
                                'aktif' => 'Aktif',
                                'nonaktif' => 'Non-Aktif',
                            ])
                            ->required()
                            ->native(false),
                        Forms\Components\Select::make('source')
                            ->options([
                                'admin' => 'Admin Input',
                                'self-service' => 'Self Service',
                            ])
                            ->required(),
                        Forms\Components\FileUpload::make('foto_usaha')
                            ->image()
                            ->disk('public')
                            ->maxSize(5120)
                            ->directory('umkm/usaha'),
                    ])->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\ImageColumn::make('foto_usaha')
                    ->circular(),
                Tables\Columns\TextColumn::make('nama_usaha')
                    ->searchable()
                    ->sortable()
                    ->description(fn (Umkm $record) => $record->jenis_usaha),
                Tables\Columns\TextColumn::make('nama_pemilik')
                    ->searchable(),
                Tables\Columns\TextColumn::make('no_wa')
                    ->label('WhatsApp')
                    ->url(fn (Umkm $record) => 'https://wa.me/'.preg_replace('/[^0-9]/', '', $record->no_wa), true),
                Tables\Columns\TextColumn::make('desa')
                    ->badge()
                    ->color('gray')
                    ->sortable(),
                Tables\Columns\SelectColumn::make('status')
                    ->options([
                        'pending' => 'Pending',
                        'aktif' => 'Aktif',
                        'nonaktif' => 'Non-Aktif',
                    ])
                    ->sortable(),
                Tables\Columns\TextColumn::make('source')
                    ->badge()
                    ->color(fn (?string $state): string => match ($state) {
                        'admin' => 'info',
                        'self-service' => 'success',
                        'whatsapp' => 'warning',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status'),
                Tables\Filters\SelectFilter::make('desa')
                    ->options(fn () => Desa::orderBy('nama_desa')->pluck('nama_desa', 'nama_desa')),
            ])
            ->recordActions([
                Actions\Action::make('suspend')
                    ->label('Suspend')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->hidden(fn (Umkm $record) => $record->status === 'suspended')
                    ->requiresConfirmation()
                    ->modalHeading('Suspend UMKM?')
                    ->modalDescription('Toko ini akan disembunyikan dari katalog publik.')
                    ->action(function (Umkm $record) {
                        $record->update(['status' => 'suspended']);
                        UmkmAdminLog::create([
                            'umkm_id' => $record->id,
                            'action' => 'suspend',
                            'actor' => 'admin',
                            'notes' => 'Suspended by admin due to violation',
                        ]);
                    }),
                Actions\Action::make('reactivate')
                    ->label('Aktifkan')
                    ->icon('heroicon-o-arrow-path')
                    ->color('success')
                    ->visible(fn (Umkm $record) => $record->status === 'suspended')
                    ->action(function (Umkm $record) {
                        $record->update(['status' => 'aktif']);
                        UmkmAdminLog::create([
                            'umkm_id' => $record->id,
                            'action' => 'reactivate',
                            'actor' => 'admin',
                            'notes' => 'Reactivated by admin',
                        ]);
                    }),
                Actions\Action::make('verify')
                    ->label('Verifikasi')
                    ->icon('heroicon-o-check-badge')
                    ->color('success')
                    ->hidden(fn (Umkm $record) => in_array($record->status, ['aktif', 'suspended']))
                    ->action(function (Umkm $record) {
                        $record->update(['status' => 'aktif']);
                        UmkmAdminLog::create([
                            'umkm_id' => $record->id,
                            'action' => 'verify',
                            'actor' => 'admin',
                            'notes' => 'Verified by admin via dashboard',
                        ]);
                    }),
                Actions\EditAction::make(),
                Actions\DeleteAction::make(),
            ])
            ->toolbarActions([
                Actions\BulkActionGroup::make([
                    Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\ProductsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUmkms::route('/'),
            'create' => Pages\CreateUmkm::route('/create'),
            'edit' => Pages\EditUmkm::route('/{record}/edit'),
        ];
    }
}

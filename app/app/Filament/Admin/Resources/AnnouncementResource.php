<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\AnnouncementResource\Pages;
use App\Models\Announcement;
use App\Models\Desa;
use Filament\Actions;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class AnnouncementResource extends Resource
{
    protected static ?string $model = Announcement::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-megaphone';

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
        return self::canViewAny();
    }

    public static function canDeleteAny(): bool
    {
        return self::canViewAny();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Detail Pengumuman')
                    ->schema([
                        Forms\Components\TextInput::make('title')
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),
                        Forms\Components\Textarea::make('content')
                            ->label('Isi Pengumuman')
                            ->required()
                            ->maxLength(500)
                            ->rows(4)
                            ->columnSpanFull(),
                        Forms\Components\Select::make('target_type')
                            ->label('Target Audiens')
                            ->options([
                                'public' => 'Publik (Landing Page)',
                                'service' => 'Publik (Halaman Pelayanan)',
                                'all_desa' => 'Semua Desa',
                                'specific_desa' => 'Desa Tertentu',
                                'internal' => 'Internal Kecamatan',
                                'trantibum' => 'Modul Trantibum',
                                'umkm' => 'Modul UMKM',
                                'loker' => 'Modul Loker',
                                'pelayanan' => 'Modul Pelayanan',
                            ])
                            ->required()
                            ->live(),
                        Forms\Components\Select::make('target_desa_ids')
                            ->label('Pilih Desa')
                            ->multiple()
                            ->options(fn () => Desa::pluck('nama_desa', 'id')->toArray())
                            ->searchable()
                            ->preload()
                            ->visible(fn (Get $get) => $get('target_type') === 'specific_desa'),
                        Forms\Components\Select::make('display_mode')
                            ->label('Mode Tampilan')
                            ->options([
                                'ticker' => 'Tulisan Berjalan (Ticker)',
                                'banner' => 'Banner Statis',
                                'notification' => 'Notifikasi Popup',
                            ])
                            ->default('ticker')
                            ->required()
                            ->live(),
                        Forms\Components\Select::make('ticker_speed')
                            ->label('Kecepatan Tulisan Berjalan')
                            ->options(Announcement::tickerSpeedOptions())
                            ->default(Announcement::SPEED_SLOW)
                            ->visible(fn (Get $get) => ($get('display_mode') ?? 'ticker') === 'ticker'),
                        Forms\Components\Select::make('priority')
                            ->label('Prioritas')
                            ->options([
                                'normal' => 'Normal',
                                'important' => 'Penting / Urgent',
                            ])
                            ->default('normal')
                            ->required(),
                        Forms\Components\Toggle::make('is_active')
                            ->required()
                            ->default(true),
                        Forms\Components\DatePicker::make('start_date')
                            ->required()
                            ->default(now()),
                        Forms\Components\DatePicker::make('end_date')
                            ->required()
                            ->default(now()->addDays(7)),
                    ])->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('title')
                    ->searchable()
                    ->limit(50)
                    ->sortable(),
                Tables\Columns\TextColumn::make('target_type')
                    ->badge(),
                Tables\Columns\TextColumn::make('ticker_speed')
                    ->label('Kecepatan')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => Announcement::TICKER_SPEED_SHORT_LABELS[Announcement::normalizeTickerSpeed($state)] ?? 'Lambat')
                    ->color(fn (?string $state): string => match (Announcement::normalizeTickerSpeed($state)) {
                        Announcement::SPEED_FAST => 'warning',
                        Announcement::SPEED_NORMAL => 'info',
                        default => 'success',
                    }),
                Tables\Columns\TextColumn::make('priority')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'important', 'urgent' => 'danger',
                        'high' => 'warning',
                        'normal' => 'success',
                        'low' => 'gray',
                        default => 'gray',
                    }),
                Tables\Columns\IconColumn::make('is_active')
                    ->boolean(),
                Tables\Columns\TextColumn::make('start_date')
                    ->date()
                    ->sortable(),
                Tables\Columns\TextColumn::make('end_date')
                    ->date()
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('priority')
                    ->options([
                        'normal' => 'Normal',
                        'important' => 'Penting / Urgent',
                    ]),
                Tables\Filters\TernaryFilter::make('is_active'),
            ])
            ->recordActions([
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
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAnnouncements::route('/'),
            'create' => Pages\CreateAnnouncement::route('/create'),
            'edit' => Pages\EditAnnouncement::route('/{record}/edit'),
        ];
    }
}

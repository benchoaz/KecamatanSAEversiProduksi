<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\AnnouncementResource\Pages;
use App\Models\Announcement;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class AnnouncementResource extends Resource
{
    protected static ?string $model = Announcement::class;

    protected static ?string $navigationIcon = 'heroicon-o-megaphone';

    public static function canViewAny(): bool
    {
        return auth()->user()->isSuperAdmin() || auth()->user()->isOperatorKecamatan();
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Detail Pengumuman')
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
                            ->options(fn () => \App\Models\Desa::pluck('nama_desa', 'id')->toArray())
                            ->searchable()
                            ->preload()
                            ->visible(fn (Forms\Get $get) => $get('target_type') === 'specific_desa'),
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
                            ->visible(fn (Forms\Get $get) => ($get('display_mode') ?? 'ticker') === 'ticker'),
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
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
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

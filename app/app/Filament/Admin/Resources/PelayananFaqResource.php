<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\PelayananFaqResource\Pages;
use App\Models\PelayananFaq;
use Filament\Actions;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class PelayananFaqResource extends Resource
{
    protected static ?string $model = PelayananFaq::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-question-mark-circle';

    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return (bool) ($user && ($user->isSuperAdmin() || $user->isOperatorKecamatan() || $user->isAdminPelayanan()));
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
                Section::make('Detail FAQ')
                    ->schema([
                        Forms\Components\Select::make('category')
                            ->options([
                                'Layanan' => 'Layanan',
                                'Dokumen' => 'Dokumen',
                                'Umum' => 'Umum',
                                'Emergency' => 'Emergency',
                            ])
                            ->required(),
                        Forms\Components\Toggle::make('is_active')
                            ->required()
                            ->default(true),
                        Forms\Components\TextInput::make('keywords')
                            ->placeholder('e.g. kk, ktp, pindah')
                            ->default('')
                            ->dehydrateStateUsing(fn ($state) => (string) ($state ?? ''))
                            ->columnSpanFull(),
                        Forms\Components\TextInput::make('question')
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),
                        Forms\Components\RichEditor::make('answer')
                            ->required()
                            ->columnSpanFull(),
                    ])->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('category')
                    ->badge(),
                Tables\Columns\TextColumn::make('question')
                    ->searchable()
                    ->limit(50),
                Tables\Columns\IconColumn::make('is_active')
                    ->boolean(),
                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('category')
                    ->options([
                        'Layanan' => 'Layanan',
                        'Dokumen' => 'Dokumen',
                        'Umum' => 'Umum',
                        'Emergency' => 'Emergency',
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
            'index' => Pages\ListPelayananFaqs::route('/'),
            'create' => Pages\CreatePelayananFaq::route('/create'),
            'edit' => Pages\EditPelayananFaq::route('/{record}/edit'),
        ];
    }
}

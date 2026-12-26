<?php

namespace App\Filament\Admin\Pages;

use App\Models\BackupLog;
use App\Models\ModuleSetting;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class BackupSetting extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-cloud';

    protected static string $view = 'filament.admin.pages.backup-setting';

    protected static ?string $navigationGroup = 'Konfigurasi Sistem';

    protected static ?string $navigationLabel = 'Pengaturan Backup';

    protected static ?string $title = 'Pengaturan Backup Google Drive';

    public ?array $data = [];

    // Hanya super admin yang boleh melihat menu ini
    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user ? $user->isSuperAdmin() : false;
    }

    public function mount(): void
    {
        $this->form->fill([
            'gdrive_path' => ModuleSetting::getValue('backup', 'gdrive_path', 'gdrive:besuksae-backup/db/'),
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('Konfigurasi Rclone (Google Drive / Cloudflare R2)')
                    ->description('Tentukan lokasi folder cloud tempat file backup akan disimpan secara otomatis.')
                    ->schema([
                        TextInput::make('gdrive_path')
                            ->label('Alamat Folder (Rclone Path)')
                            ->required()
                            ->maxLength(255)
                            ->rule(fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail): void {
                                if (! BackupLog::isValidRclonePath((string) $value)) {
                                    $fail('Format path rclone tidak valid. Gunakan remote:folder/ tanpa spasi atau karakter khusus.');
                                }
                            })
                            ->hint('Contoh format: gdrive:besuksae-backup/db/')
                            ->helperText('Pastikan remote sudah terhubung di VPS Anda via perintah "rclone config".')
                            ->prefixIcon('heroicon-m-folder-open'),
                    ]),
            ])
            ->statePath('data');
    }

    public function submit(): void
    {
        $data = $this->form->getState();

        ModuleSetting::setValue('backup', 'gdrive_path', trim($data['gdrive_path']), 'string', 'Lokasi folder Google Drive/R2 untuk backup cronjob (Rclone)');

        Notification::make()
            ->title('Pengaturan Berhasil Disimpan!')
            ->success()
            ->body('Alamat penyimpanan off-site yang baru akan otomatis digunakan pada backup berikutnya.')
            ->send();
    }
}

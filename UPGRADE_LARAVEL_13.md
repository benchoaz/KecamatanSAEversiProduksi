# Upgrade Checklist — Branch `chore/upgrade-laravel-13`

Branch ini **sudah berhasil menyelesaikan resolusi dependensi penuh** untuk **Laravel 13 + Filament v5 + Livewire v4** di PHP `8.3.38` dengan **`0` security vulnerability advisories** (turun dari 171 di Laravel 10.50.2 → 41 di Laravel 10.50.5 → **0** di Laravel 13.49.0).

> **Jangan merge/deploy ke `main` sebelum seluruh langkah migrasi kode & uji regresi di bawah selesai.**

## Paket Terkunci Utama (`composer.lock`)

| Paket | Versi Baru | Catatan |
| :--- | :--- | :--- |
| `laravel/framework` | `v13.49.0` | Dukungan keamanan s/d Maret 2028 (PHP 8.3–8.6) |
| `filament/filament` | `v5.12.7` | Membutuhkan migrasi kode v3 → v4 → v5 |
| `livewire/livewire` | `v4.4.13` | Ikut bersama Filament v5 |
| `laravel/sanctum` | `v4.5.0` | Cek config & migrasi token |
| `laravel/tinker` | `v3.2.0` | Kompatibel Laravel 13 |
| `spatie/laravel-backup` | `10.3.3` | Cek config `config/backup.php` & cron jam 02:00 |
| `spatie/laravel-permission` | `7.4.2` | Cek migrasi & cache permission |
| `barryvdh/laravel-dompdf` | `v3.1.2` | Dengan `dompdf/dompdf v3.1.6` |
| `masbug/flysystem-google-drive-ext` | `v2.6.0` | Cek backup Google Drive |
| `bacon/bacon-qr-code` | `v3.1.1` | Sudah dimigrasikan di `ReceiptController` |
| `nesbot/carbon` | `3.17.0` | **Perhatikan perubahan Carbon 2 → 3** |

## Cakupan Migrasi Kode yang Sudah Terdata

1. **Filament v3 → v4 → v5 (12 resource/page/relation manager):**
   - `Forms\Form`: **12** kemunculan → `Filament\Schemas\Schema`
   - `Forms\Components\Section`: **15** kemunculan → `Filament\Schemas\Components\Section`
   - `Tables\Actions\*`: **53** kemunculan → `Filament\Actions\*`
   - `->actions(`: **11** kemunculan → `->recordActions(`
   - `->bulkActions(`: **11** kemunculan → `->toolbarActions(`
   - `$navigationIcon`, `$navigationGroup`, `$view` (pada custom Page seperti `BackupSetting.php`): cek signature tipe properti Filament v4/v5 (`BackedEnum|string|null`, `UnitEnum|string|null`, non-static `$view`).
   - Jalankan skrip resmi: `vendor/bin/filament-v4` lalu `vendor/bin/filament-v5` di WSL (setelah PHP 8.3 aktif).
2. **Carbon 2 → Carbon 3:**
   - **29** panggilan `diffIn(Days|Hours|Minutes|Seconds)(...)`: di Carbon 3 hasilnya bertipe `float` dan **bernilai negatif** jika urutan tanggal terbalik (tambahkan `(int)` atau `abs: true` bila perlu).
3. **Migrasi Database:**
   - **5** panggilan `->change()` di `database/migrations/` (pastikan tidak bergantung perilaku lama `doctrine/dbal`).
4. **Laravel 10 → 13:**
   - Hapus konfigurasi `spatie/laravel-ignition` bila masih dirujuk di `config/` atau `bootstrap/`.
   - Verifikasi `phpunit.xml` dengan PHPUnit 12 (`--migrate-configuration`).
   - Uji `app/Http/Kernel.php`, `app/Console/Kernel.php`, `app/Exceptions/Handler.php`, serta middleware `permission:` Spatie Permission v7.

## Checklist Uji Regresi Sebelum Merge ke `main`

- [ ] Jalankan `bash /mnt/c/BesukSAE/scripts/dev/upgrade-wsl-php83.sh` (WSL PHP 8.3 + `composer install`).
- [ ] Login, logout, dan otorisasi role (`Super Admin`, `view_seksi_ekbang`, `view_seksi_pelayanan`).
- [ ] Seluruh halaman Filament Admin (CRUD UMKM, Produk, Berita, Desa, User, BackupSetting).
- [ ] Modul `/kecamatan/umkm/blasting`, Prompt Studio, Posting Meta/TikTok.
- [ ] Webhook GOWA WhatsApp Bot, `kecamatan-queue`, & `kecamatan-scheduler`.
- [ ] Cetak Resi PDF + QR Code (`ReceiptController` + `dompdf 3.1.6` + `bacon-qr-code 3.1.1`).
- [ ] Simulasi `php artisan backup:run --only-db`.
- [ ] Setelah stabil di Laravel 13, opsional naikkan `FROM php:8.3-fpm-alpine` → `php:8.4-fpm-alpine` di `app/Dockerfile` untuk dukungan PHP hingga **31 Des 2028**.

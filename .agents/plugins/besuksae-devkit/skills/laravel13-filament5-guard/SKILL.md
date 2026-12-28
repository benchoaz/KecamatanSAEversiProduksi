---
name: laravel13-filament5-guard
description: >-
  Prosedur standar pengembangan, refactoring, migrasi database, pemeriksaan gaya kode (Pint),
  dan pengujian PHPUnit 12 pada stack Laravel 13 + Filament v5 + Livewire v4 + Carbon 3 +
  MariaDB 10.11 di BesukSAE. Gunakan skill ini sebelum membuat atau memodifikasi Resource
  Filament, komponen Livewire, Migration, Role/Permission, atau Open Data API SPBE.
---

# Laravel 13 + Filament v5 + Carbon 3 Quality Guard

Gunakan checklist dan perintah standar ini setiap kali menambahkan fitur atau memperbaiki bug di dalam folder `app/`.

## 1. Checklist Kompatibilitas Filament v5 & Carbon 3

- **Schema vs Form (Filament v5)**:
  - Gunakan `use Filament\Schemas\Schema;` pada method `public static function form(Schema $schema): Schema`.
  - Komponen layout berada di `Filament\Schemas\Components\*` (mis. `Section`, `Grid`, `Tabs`), sedangkan field input tetap di `Filament\Forms\Components\*` (mis. `TextInput`, `Select`, `FileUpload`).
- **Table Actions (Filament v5)**:
  - Gunakan `Filament\Actions\EditAction`, `Filament\Actions\DeleteAction`, `Filament\Actions\BulkActionGroup` dengan `->recordActions([...])` dan `->toolbarActions([...])`.
- **Carbon 3 Diff Safety**:
  - Jangan mengasumsikan `$dateA->diffInDays($dateB)` menghasilkan integer positif seperti di Carbon 2. Gunakan `(int) abs($dateA->diffInDays($dateB))` atau `$dateA->diffInDays($dateB, true)`.

## 2. Checklist Migration MariaDB 10.11 Aman-Produksi

```php
Schema::table('public_services', function (Blueprint $table) {
    if (! Schema::hasColumn('public_services', 'kolom_baru')) {
        $table->string('kolom_baru', 100)->nullable()->after('status');
    }
});
```

- Selalu bungkus penambahan kolom dengan `! Schema::hasColumn(...)` dan penghapusan dengan `Schema::hasColumn(...)`.
- Hindari ketergantungan pada perilaku lama `doctrine/dbal` saat memanggil `->change()`.

## 3. Checklist Penambahan Role atau Endpoint Open Data SPBE

- **Role Baru**: Wajib perbarui `ModuleRoleMiddleware.php`, konstanta & helper di `app/Models/User.php`, serta Seeder di `database/seeders/`.
- **Endpoint `/api/v1/open/*`**: Wajib dibungkus envelope `OpenDataController` (`standard: SPBE / Satu Data Indonesia (JSON)`), di-cache (`Cache::remember`), diberi `throttle:60,1`, dan **100% bebas PII** (NIK, No. KK, nomor WA mentah, email pribadi).

## 4. Perintah Verifikasi Wajib (via WSL PHP 8.3)

Jalankan pemeriksaan syntax, Laravel Pint, dan PHPUnit 12 sebelum commit:

```powershell
# 1. Cek format kode pada file yang diubah (dry-run test atau auto-fix)
wsl -e bash -lc "cd /mnt/c/BesukSAE/app && php vendor/bin/pint --dirty --test"

# 2. Jalankan seluruh Unit & Feature Test
wsl -e bash -lc "cd /mnt/c/BesukSAE/app && php vendor/bin/phpunit"
```

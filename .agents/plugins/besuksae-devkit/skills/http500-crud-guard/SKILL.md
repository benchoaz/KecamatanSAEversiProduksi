---
name: http500-crud-guard
description: >-
  Checklist dan prosedur audit pra-commit untuk mencegah bug HTTP 500 pada operasi
  Upload, Delete, Create/Update, Filament v5, API, Backup, dan OPcache di BesukSAE.
  Gunakan skill ini sebelum commit/deploy perubahan CRUD, Resource Filament, migrasi
  MariaDB, atau konfigurasi Docker/PHP/Nginx.
---

# HTTP 500 CRUD & Schema Guard

Gunakan panduan ini setiap kali menulis atau mereview fitur CRUD, upload berkas, delete, Filament v5 Resource, atau konfigurasi infrastruktur di `app/`.

## 1. Checklist Pencegahan HTTP 500 pada Controller & Model

- **Strip Upload Key sebelum Mass-Assignment**:
  - Jangan pernah melempar `$validated` yang masih berisi field file (`dokumen_sk`, `file_dokumen`, `file_sk`, `foto`) langsung ke `Model::create()`/`update()`. Gunakan `Arr::except($validated, [...])`.
  - Jangan gunakan `$request->except(...)` untuk mengisi model karena `_token` akan ikut masuk (`SQLSTATE 1054 Unknown column '_token'`).
- **Jangan Campur `$guarded` dan `$fillable`**:
  - Di Eloquent, bila `$fillable` didefinisikan maka `$guarded` diabaikan — pilih **salah satu** (contoh: `Desa` memakai `$guarded = ['id'];` saja).
- **Guard `desa_id` Null untuk Super Admin**:
  - Di semua endpoint `Desa\*::store()`, selalu cek `abort_unless(auth()->user()?->desa_id !== null, 403, ...)`.
- **Enum, NOT NULL & Optional Array Keys**:
  - Cocokkan nilai `ENUM` dengan skema MariaDB produksi (`personil_desa.status`, `submission.status`, `verifikasi.status`, `work_directory.data_source`, `berita.status`).
  - Selalu berikan fallback `?? null` atau `?? 0` untuk key opsional di `$validated['key']` (cegah PHP 8.3 `Undefined array key`).
  - Selalu cek keberadaan relasi yang dipanggil via `withCount(...)` / `with(...)` / `foreach` (mis. `MasterLayanan::nodes()`, `DesaSubmission::files()`, `PembangunanLogbook::createdBy()`).
- **ZIP Export & Temporary Storage**:
  - Wajib panggil `File::ensureDirectoryExists(storage_path('app/temp'))` sebelum `ZipFile::saveAsFile(...)`, cek disk `public` + `local`, dan tangani kondisi 0 file dengan redirect `with('error', ...)`.
- **Pemisahan Modul Kesra & Trantibum**:
  - Seksi **Kesra** (Kesejahteraan Rakyat) dan Seksi **Trantibum** (Ketentraman & Ketertiban Umum) adalah dua Kepala Seksi berbeda dengan tupoksi berbeda. Jaga controller, route, dan view keduanya tetap terpisah.
- **Guard Modul Hub Kabupaten**:
  - Endpoint `/hub/*` dan `/api/whatsapp/hub/route` dijaga oleh `EnsureHubTablesExist` (`hub.ready`) agar tidak melempar `SQLSTATE[42S02]` pada deployment Kecamatan.

## 2. Checklist Filament v5

- Gunakan `->disk('public')` dan `->maxSize(...)` pada setiap `FileUpload` (dan `->fileAttachmentsDisk('public')` pada `RichEditor`).
- Gunakan `default => 'gray'` pada setiap ekspresi `match ($state)` agar enum/nilai tak terduga tidak memicu `UnhandledMatchError`.
- Bungkus `DeleteAction` & `DeleteBulkAction` pada tabel induk (`UserResource`, `DesaResource`) dengan `try/catch (QueryException)` + Filament `Notification` ramah pengguna (cegah `SQLSTATE 1451`).
- Di `UserResource`, hash password dengan `Hash::make` (`dehydrateStateUsing`) serta gunakan relasi Spatie `role.name` (bukan `nama_role`).
- Gunakan `auth()->user()?->...` (null-safe) di seluruh `canViewAny()` / `canView()` / `getEloquentQuery()`.
- Pastikan opsi `Select` status cocok dengan ENUM MariaDB produksi (jangan tampilkan `'archived'` pada `berita.status`).

## 3. Checklist Infrastruktur, Backup & Queue

- `app/docker/php/conf.d/opcache.ini`: wajib `opcache.memory_consumption=96` dan `opcache.enable_cli=0` (file di `conf.d/` dimuat **setelah** `local.ini` dan menimpa nilainya!).
- `app/docker/php/local.ini`: set `upload_max_filesize = 25M` (lebih tinggi dari validasi Laravel `max:20480`).
- `app/config/database.php`: sertakan `'dump' => ['add_extra_option' => '--skip-ssl']` agar `mariadb-dump` tidak gagal error `2026 TLS/SSL`.
- `app/app/Console/Kernel.php`: semua perintah `backup:run` dan `backup:clean` wajib menyertakan `--disable-notifications` bila SMTP belum aktif.
- `app/config/queue.php`: set Redis `retry_after >= 260` (lebih besar dari timeout job terpanjang).
- Pastikan folder `storage/app/livewire-tmp` dan `storage/app/temp` ada dan dapat ditulis oleh `www-data` (`82:82`).

## 4. Perintah Audit Cepat (PowerShell)

```powershell
# 1. Cari $request->except yang rawan memasukkan _token ke Model
Select-String -Path "app/app/Http/Controllers/*.php","app/app/Http/Controllers/**/*.php" -Pattern 'new \w+\(\$request->except'

# 2. Cari match($state) tanpa default di Filament
Select-String -Path "app/app/Filament/*.php","app/app/Filament/**/*.php" -Pattern "match \(\$state\)" -Context 0,6

# 3. Cari FileUpload Filament tanpa ->disk(
Select-String -Path "app/app/Filament/*.php","app/app/Filament/**/*.php" -Pattern "FileUpload::make" -Context 0,5

# 4. Cari pemakaian auth()->user()-> tanpa null-safe di Filament
Select-String -Path "app/app/Filament/*.php","app/app/Filament/**/*.php" -Pattern "auth\(\)->user\(\)->"

# 5. Verifikasi regresi HTTP 500 via WSL PHP 8.3
wsl -e bash -lc "cd /mnt/c/BesukSAE/app && php vendor/bin/phpunit tests/Feature/Http500CrudRegressionTest.php"
```

---
description: Aturan arsitektur wajib, konvensi Laravel 13 + Filament 5 + Carbon 3, keamanan storage, role, dan WhatsApp Bot GOWA pada proyek BesukSAE / KecamatanSAE.
---

# BesukSAE / KecamatanSAE — Workspace Engineering Rules (`AGENTS.md`)

Seluruh perubahan kode pada repositori ini **WAJIB** mematuhi aturan arsitektur dan operasional berikut:

## 1. Pemisahan Layer & Struktur Kode (`app/`)
- **Thin Controllers, Rich Services**: DILARANG menulis logika bisnis kompleks, pemanggilan HTTP API pihak ketiga, atau orkestrasi AI langsung di dalam Controller (`app/app/Http/Controllers/`). Tempatkan seluruh logika bisnis di `app/app/Services/` dan injeksikan ke Controller atau Job.
- **Penempatan Route Wajib Tepat**:
  - `app/routes/web.php`: Landing page publik & autentikasi.
  - `app/routes/public/*.php`: Formulir layanan warga, portal ekonomi/UMKM/loker publik.
  - `app/routes/kecamatan.php`: Dashboard operator/admin kecamatan.
  - `app/routes/desa.php`: Dashboard operator desa.
  - `app/routes/api.php`: Endpoint API (`v1/open`, `v1/partner`, `v1/external`, `whatsapp/gowa-webhook`, Sanctum).
- **Eksekusi PHP/Artisan/PHPUnit Lokal**: Pada mesin Windows ini, PHP 8.3 CLI tersedia di WSL (`wsl -e bash -lc "cd /mnt/c/BesukSAE/app && php ..."`).

## 2. Konvensi Stack: Laravel 13 + Filament v5 + Livewire v4 + Carbon 3
- **Filament v5**:
  - Gunakan `Filament\Schemas\Schema` dan `Filament\Schemas\Components\Section` (bukan `Forms\Form` lama dari Filament v3).
  - Gunakan `Filament\Actions\*`, `->recordActions([...])`, dan `->toolbarActions([...])` pada Table (bukan `Tables\Actions\*`, `->actions()`, atau `->bulkActions()`).
  - Perhatikan tipe properti halaman/resource Filament v5 (`$navigationIcon`, `$navigationGroup`, non-static `$view` pada custom `Page`).
- **Carbon 3**:
  - Panggilan `diffInDays()`, `diffInHours()`, `diffInMinutes()`, dan `diffInSeconds()` di Carbon 3 mengembalikan `float` dan **bisa bernilai negatif** bila urutan argumen terbalik. Gunakan cast `(int)` atau parameter `abs: true` secara eksplisit.
- **HTTP Client Eksternal**:
  - Saat memanggil API pemerintah/eksternal (BMKG, Pemkab Probolinggo, Meta Graph, TikTok, Gemini), selalu set `timeout()` yang masuk akal dan `->withOptions(['force_ip_resolve' => 'v4'])` untuk mencegah IPv6 timeout di WSL/container.

## 3. Database (MariaDB 10.11) & Redis Dual-Instance
- **Migrasi Aman Produksi**:
  - Selalu cek keberadaan kolom/tabel (`Schema::hasColumn(...)` / `Schema::hasTable(...)`) sebelum menambah atau memodifikasi kolom agar idempoten.
  - Kolom baru pada tabel yang sudah berisi data produksi WAJIB `->nullable()` atau memiliki `->default(...)`.
  - Pastikan tabel referensi sudah ada sebelum mendefinisikan `foreignId()->constrained()`.
- **Dual Redis**:
  - `kecamatan-redis` (`allkeys-lru`): khusus Cache & Session.
  - `kecamatan-redis-queue` (`noeviction`, `REDIS_QUEUE_HOST=redis-queue`): khusus Queue (`whatsapp`, `default`, `video_render`) agar job tidak pernah terhapus saat memori penuh.

## 4. Storage, Upload Warga, & Keamanan Data (SPBE / Zero-PII)
- **Disk Publik Wajib**: Semua berkas unggahan warga atau aset yang diakses operator via URL WAJIB menggunakan `Storage::disk('public')->put(...)`. DILARANG memakai `Storage::put(...)` default (`local`/private) untuk berkas layanan publik.
- **Symlink & Ownership**: `public/storage` di VPS menggunakan symlink **relatif** `../storage/app/public`, dan folder `storage/app/public/public_services/` dimiliki `www-data (82:82)`. Jangan pernah mengubahnya menjadi absolute path atau mengubah ownership-nya.
- **Perlindungan PII**:
  - Endpoint `/api/v1/open/*` (SPBE / Satu Data) WAJIB bebas PII (tidak boleh mengekspos NIK, No. KK, alamat rumah pelapor, atau nomor telepon utuh — gunakan masking `0812xxxx789` jika menampilkan kontak UMKM/Loker).
  - Jangan pernah mencatat (log) raw header Authorization, token API, atau isi pesan mentah berdata sensitif ke file log produksi.
- **Larangan Commit Git**: DILARANG men-stage/commit `.env*`, `*.sql`, `*.sqlite`, `backups/`, `acme.json`, atau perubahan runtime `app/storage/app/pejabat_probolinggokab.json`.

## 5. Hierarki Role & Hak Akses
Setiap penambahan atau perubahan role WAJIB disinkronkan di **3 tempat sekaligus**:
1. `app/app/Http/Middleware/ModuleRoleMiddleware.php`
2. `app/app/Models/User.php` (konstanta `ROLE_*` & helper `is*()` / `canAccessPanel()`)
3. Seeder terkait di `app/database/seeders/`
*(Catatan: user dengan `username === 'admin'` atau role `super_admin_kabupaten` selalu memiliki bypass akses penuh).*

## 6. Aturan Kritis Bot WhatsApp (GOWA + SAPA BESUK AI)
- **Anti-Grup & Anti-Loop**: Bot TIDAK BOLEH membalas event dari grup (`@g.us`), channel (`@newsletter`), `status@broadcast`, `from_me=true`, atau nomor bot sendiri.
- **Format Pesan Asli WhatsApp**: Di seluruh respons WhatsApp (`AiHandler`, `IntentHandler`, `StateHandler`, dll.), DILARANG menggunakan Markdown web (`**tebal**`, `### Judul`, `[teks](url)`). Gunakan format asli WhatsApp (`*tebal*`, poin `•`, dan URL mentah tanpa tanda kurung).
- **Aturan `AiMemory`**: Nama warga di `ai_memories.user_name` HANYA boleh diperbarui jika respons AI mengeluarkan tag eksplisit `[SET_NAME:nama]`. Jika kosong, tampilkan sebagai `'Belum diketahui'`.
- **Verifikasi GOWA**: Endpoint `/api/whatsapp/gowa-webhook` wajib memverifikasi HMAC-SHA256 `X-Hub-Signature-256` menggunakan `config('services.gowa.webhook_secret')` di environment produksi, dan segera mengembalikan HTTP 200 (< 15 ms) dengan mendelegasikan pemrosesan ke job `ProcessIncomingWhatsappMessage` pada queue `whatsapp`.

## 7. Standar Modularitas, Clean Code & Zero-Hardcode Wilayah
- **Anti-God-Class & Modular Monolith**: Jangan menambah fitur baru ke Controller/Service > 400 baris (`PelayananController`, `UmkmBlastingController`, `DocumentAuditPipelineService`, `AiHandler`, `NewsCreationBotHandler`); ekstrak ke `App\Actions\<Domain>\*` atau `App\Services\<Domain>\*`. Alur Bot WA baru wajib memakai `WaBotFlowInterface` + `WaBotRouter`.
- **Shared Primitives & Zero `env()`**: Wajib pakai `PhoneNormalizer`, `WaMediaDownloader`, `appProfile()`, dan `config(...)` — dilarang memanggil `AppProfile::first()` langsung, `env()` di luar `config/`, atau `dispatch(...)->afterResponse()` untuk pekerjaan berat.
- **White-Label / Multi-Kecamatan**: Dilarang meng-hardcode `"Besuk"`, `"SAPA BESUK"`, `"kecamatanbesuk.web.id"`, atau jumlah desa pada kode/prompt baru; gunakan `appProfile()` dan tabel `desas` (detail lengkap: skill `modular-architecture-guard`).

## 8. Standar UI & Pencegahan Bug Visual/Runtime
- **Modal Bootstrap 5 Wajib di `@section('modal')`**: Di seluruh view di bawah `layouts.kecamatan` dan `layouts.desa`, seluruh `<div class="modal ...">` WAJIB diletakkan di `@section('modal')` (di luar `.app-container`/`.page-content`) dan dilarang menambahkan `animation`/`transform` permanen pada `.page-content`/`.main-content` agar modal tidak gelap atau terkunci di bawah `.modal-backdrop`.
- **Audit UI Pra-Deploy**: Saat mengubah Blade/CSS/JS (modal, kalender, mobile layout, form kondisional), wajib mengikuti checklist skill `ui-runtime-bug-guard` (pisahkan Bootstrap 5 vs Tailwind/DaisyUI, pastikan `pb-24 lg:pb-12` di portal publik mobile, dan verifikasi `queue:restart` + sinkronisasi data seeder di produksi).

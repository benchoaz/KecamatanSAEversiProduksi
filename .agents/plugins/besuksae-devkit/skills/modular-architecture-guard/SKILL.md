---
name: modular-architecture-guard
description: >-
  Panduan arsitektur Modular Monolith, Scalability, Maintainability, Clean Code, dan
  kesiapan Multi-Kecamatan/White-Label untuk BesukSAE. Gunakan skill ini sebelum
  menambah fitur atau modul baru, memecah Controller/Service besar (refactoring),
  menambah alur Bot WhatsApp, merancang integrasi/berbagi data, atau memastikan
  kode bebas hardcode wilayah agar aplikasi mudah dikembangkan dan tahan skala besar.
---

# Modular Architecture, Clean Code & Multi-Kecamatan Guard

Gunakan panduan ini setiap kali menambahkan fitur baru, merancang modul, atau melakukan refactoring di `c:\BesukSAE` agar kode tetap modular, hemat RAM (VPS 3,6 GB), mudah dirawat, dan siap direplikasi ke kecamatan lain maupun terhubung ke Hub Kabupaten.

## 1. Arsitektur Target: Modular Monolith + Dedicated Async Queue

Ikuti 4 lapisan tegas tanpa memecah ke microservice yang boros RAM:

1. **Delivery (`Routes`, `Http/Controllers`, `Http/Requests`)**:
   - Controller wajib tipis (**target < 200 baris**): terima request, validasi via `FormRequest`, panggil `Action`/`Service`, kembalikan response.
   - Endpoint webhook (GOWA/eksternal) wajib merespons `< 15 ms` dan melempar pemrosesan berat ke Queued Job.
2. **Application (`app/Actions/<Domain>/`, `app/Jobs/`, `app/Events/`)**:
   - Gunakan **Action Pattern** (1 aksi bisnis = 1 class, contoh: `App\Actions\Pelayanan\UpdatePublicServiceStatusAction`) lengkap dengan `DB::transaction()` untuk operasi tulis lintas tabel.
   - Putus ketergantungan lintas domain (mis. Pelayanan -> Notifikasi WA / Sinkron Direktori) menggunakan `Event` + `Listener` (`afterCommit`) atau `Job`.
3. **Domain (`app/Services/<Domain>/`, `app/Contracts/`, `app/Support/`)**:
   - Kelompokkan service baru ke folder domain yang tepat: `AI`, `DocumentForensics`, `Hub`, `Media`, `News`, `Pelayanan`, `Security`, `SocialMedia`, atau `WhatsApp`.
   - Pisahkan logika baca agregasi yang kompleks ke Query Service (contoh: `App\Services\Pelayanan\PelayananInboxQueryService`).
4. **Infrastructure (MariaDB 10.11 + Dual Redis)**:
   - `kecamatan-redis` (`allkeys-lru`) khusus cache & session; `kecamatan-redis-queue` (`noeviction`) khusus queue (`whatsapp`, `default`, `video_render`).

### Aturan Anti-God-Class (Strangler Fig / Boy Scout Rule)
- **DILARANG** menambah fitur baru ke dalam Controller/Service yang sudah **> 400 baris** (mis. `PelayananController`, `UmkmBlastingController`, `DocumentAuditPipelineService`, `DocumentScreeningService`, `AiHandler`, `NewsCreationBotHandler`, `UmkmPromoRegistrationHandler`).
- Saat menyentuh file besar tersebut, wajib ekstrak logika baru (dan potong sedikit bagian lama yang tersentuh) ke class `Action` atau sub-`Service` baru di folder domain terkait, lalu panggil dari orkestratornya.

## 2. Batas Domain, Hierarki Wilayah & Ekstensibilitas

- **Pemisahan Hierarki Pemerintahan**:
  - **Desa** (`routes/desa.php`, `Controllers/Desa/`): entri data & pelayanan dasar tingkat desa; wajib guard `desa_id` non-null.
  - **Kecamatan** (`routes/kecamatan.php`, `Controllers/Kecamatan/`): verifikator & operasional lintas desa; **Seksi Kesra** dan **Seksi Trantibum** wajib tetap terpisah tegas.
  - **Kabupaten / Hub** (`Services/Hub/`, middleware `hub.ready` / `EnsureHubTablesExist`): agregator *read-only*, distribusi master data pusat, & routing gateway tanpa merusak kedaulatan database kecamatan.
- **Ekstensi Bot WhatsApp (Strategy Pattern)**:
  - Setiap alur percakapan bot baru **WAJIB** mengimplementasikan `App\Contracts\WaBotFlowInterface` dan didaftarkan di `App\Services\WhatsApp\WaBotRouter`.
  - **DILARANG** menumpuk cabang `if/elseif` alur baru di dalam `WhatsappController`.
- **Feature Toggle Modul**:
  - Fitur/modul opsional dikendalikan lewat `App\Services\ModuleSettingsService` (`module_settings`) agar tiap kecamatan dapat mengaktifkan atau menonaktifkan modul tanpa ubah kode.
- **Berbagi Data & Integrasi Eksternal (3 Kanal Terpisah)**:
  - **Publik Tanpa Token** (`/api/v1/open/*`, RSS, Embed): hanya data terverifikasi & **100% bebas PII**.
  - **Partner API** (`/api/v1/partner/*`): wajib token ter-hash (`SHA-256`, tanpa `plain_token`) + `abilities` eksplisit (*least privilege*) + `throttle`.
  - **Outbound Webhook**: wajib async lewat queue + tanda tangan `HMAC-SHA256` + *thin payload*.

## 3. Clean Code, DRY & Shared Primitives

Jangan menulis ulang logika yang sudah tersedia di lapisan bersama:

| Kebutuhan | Gunakan Primitif Ini | Yang Dilarang |
| :--- | :--- | :--- |
| Normalisasi nomor WA/HP | `App\Support\PhoneNormalizer` | Menulis ulang regex `08 -> 628` di handler/controller |
| Download & kompresi media GOWA | `App\Services\WhatsApp\WaMediaDownloader` | Duplikasi download HTTP media tanpa SSRF guard |
| Profil & identitas wilayah | `appProfile()` / `ApplicationProfileService` | Memanggil `AppProfile::first()` langsung di request/loop |
| Cache model ringan | `App\Support\ModelCache` | Query ulang master statis di setiap request |
| Konfigurasi runtime | `config('services....')` / `config('app....')` | Memanggil `env(...)` di luar folder `config/` |
| Kunci API AI | Isolasi 3-arah (Bot WA/Web, Forensik, UMKM) | Mencampur kuota/API key antar domain AI |

## 4. Kesiapan White-Label & Multi-Kecamatan (Zero Hardcode Wilayah)

- **DILARANG** menulis hardcode `"Besuk"`, `"SAPA BESUK"`, `"kecamatanbesuk.web.id"`, `"Jl. Raya Besuk"`, jumlah desa (`17`), atau nama pejabat di kode PHP, Blade, maupun prompt AI baru.
- Ambil seluruh identitas wilayah secara dinamis dari `appProfile()` (`region_name`, `app_name`, `tagline`, `public_url`, `ai_bot_name`, `bmkg_adm4_code`, `whatsapp_bot_number`), daftar desa dari tabel `desas` (di-cache), dan nama pejabat dari `ProbolinggoOfficialsService`.
- Setiap penambahan konfigurasi identitas wilayah baru wajib ikut didukung di halaman Pengaturan Profil dan perintah inisialisasi `php artisan wilayah:init` (`App\Console\Commands\WilayahInitCommand`).

## 5. Scalability & Performa (Ramah VPS 3,6 GB)

- **Anti-Blocking PHP-FPM**: Tugas berat atau pemanggilan HTTP eksternal (AI, GOWA, Meta/TikTok, FFmpeg, webhook keluar) **WAJIB** berjalan di Queued Job (`redis-queue`), **DILARANG** memakai `dispatch(...)->afterResponse()`.
- **Concurrency & Caching**:
  - Gunakan `WithoutOverlapping` pada Job per nomor WA atau per entitas agar tidak terjadi race condition.
  - Cache metadata panggilan API eksternal yang jarang berubah (pola `GowaProvider::resolveDeviceId()`).
  - Gabungkan beberapa query `COUNT(*)` dashboard menjadi 1 query agregasi tunggal dan tambahkan index/composite index di migration untuk kolom filter/pencarian baru.
- **Maintainability (Test-First Guard)**:
  - Setiap `Action`, `Service`, atau `WaBotFlowInterface` baru wajib disertai minimal 1 Unit/Feature Test di `app/tests/Unit/` atau `app/tests/Feature/` dan lolos Pint + PHPUnit 12 via WSL PHP 8.3.

## 6. Perintah Audit Modularitas Cepat (PowerShell)

Jalankan sebelum commit fitur baru atau saat merencanakan refactor:

```powershell
# 1. Pantau God Classes (> 450 baris) di Controllers & Services
Get-ChildItem -Path 'app/app/Http/Controllers','app/app/Services' -Recurse -Filter '*.php' |
  ForEach-Object { $c = (Get-Content $_.FullName).Count; if ($c -ge 450) { "{0,4} | {1}" -f $c, $_.FullName } } |
  Sort-Object -Descending | Select-Object -First 15

# 2. Cek pemanggilan AppProfile::first() langsung (wajib pakai appProfile())
Select-String -Path 'app/app/**/*.php' -Pattern 'AppProfile::first\('

# 3. Cek pemanggilan env() di luar config/ (berisiko kosong saat config:cache)
Select-String -Path 'app/app/**/*.php' -Pattern '\benv\('

# 4. Cek penggunaan ->afterResponse( yang menahan worker PHP-FPM
Select-String -Path 'app/app/**/*.php' -Pattern '->afterResponse\('

# 5. Cek hardcode nama wilayah pada baris tambahan di git diff
git diff -- app/ | Select-String -Pattern '^\+.*(SAPA BESUK|kecamatanbesuk\.web\.id|Jl\. Raya Besuk)'

# 6. Verifikasi gaya kode & test suite via WSL PHP 8.3
wsl -e bash -lc "cd /mnt/c/BesukSAE/app && php vendor/bin/pint --dirty --test && php vendor/bin/phpunit"
```

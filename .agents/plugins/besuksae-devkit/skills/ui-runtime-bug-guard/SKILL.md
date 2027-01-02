---
name: ui-runtime-bug-guard
description: >-
  Checklist dan skrip audit standar untuk menemukan bug UI/DOM, modal gelap tertutup
  backdrop (CSS stacking context trap), tabrakan Bootstrap 5 vs Tailwind/DaisyUI,
  overflow/tabrakan mobile viewport, sinkronisasi form kondisional, data drift seeder,
  dan stale queue worker pasca-deploy di BesukSAE. Gunakan skill ini sebelum commit/deploy
  perubahan Blade/CSS/JS atau saat diminta cek bug dan celah.
---

# UI & Runtime Bug Guard (BesukSAE)

Skill standar untuk menangkap bug visual, interaktivitas, dan runtime yang sering lolos dari PHPUnit/HTTP 200 check biasa (seperti modal Bootstrap gelap/terkunci di bawah backdrop, tombol mobile bertabrakan, atau cache/worker stale).

---

## 1. Modal Gelap / Terkunci di Bawah Backdrop (CSS Stacking Context Trap)

**Gejala**: Modal terbuka tetapi warnanya gelap/abu-abu, terpotong di bawah header atau di samping sidebar, dan tidak bisa diklik (tertutup `.modal-backdrop`).

**Akar Penyebab**:
- Elemen induk (`.page-content`, `.card`, `.glass-card`, dsb.) memiliki properti CSS yang menciptakan *stacking context* dan *containing block* baru untuk `position: fixed`:
  - `transform` (termasuk `animation: fadeUpApp ... forwards` yang berakhir di `transform: translateY(0)`!)
  - `filter`, `backdrop-filter`, `perspective`, `contain: layout/paint`, `will-change: transform`
- Akibatnya `.modal` di dalam `@section('content')` terperangkap di bawah `.modal-backdrop` (`z-index: 1050` pada `<body>`).

**Aturan Wajib**:
1. **Selalu letakkan `<div class="modal ...">` di dalam `@section('modal')`** pada seluruh view yang memakai `layouts.kecamatan` atau `layouts.desa` (layout me-render `@yield('modal')` langsung sebagai anak `<body>` di luar `.app-container`).
2. **Dilarang memberi `transform` permanen (`animation: ... forwards` dengan `transform`) pada `.app-container`, `.main-content`, atau `.page-content`.**
3. Pertahankan guard defensif `show.bs.modal` di `layouts/kecamatan.blade.php` dan `layouts/desa.blade.php` yang memindahkan `.modal` ke `document.body` (selama tidak berada di dalam `<form>` induk).

---

## 2. Tabrakan Framework CSS (Bootstrap 5 vs Tailwind vs DaisyUI)

- **`layouts/public.blade.php`** memuat **Tailwind CDN + DaisyUI 4.6**:
  - **DILARANG** memakai class `.btn` DaisyUI untuk tombol kompak/navigasi kalender/toolbar (karena `.btn` DaisyUI memaksakan `min-height: 3rem`, padding besar, dan `flex-wrap` yang merusak layout mobile `360px–390px`). Gunakan utilitas Tailwind murni (`inline-flex items-center justify-center h-9 px-3 rounded-lg ...`).
- **`layouts/kecamatan.blade.php` & `layouts/desa.blade.php`** memakai **Bootstrap 5.3** (BUKAN Tailwind):
  - Gunakan utilitas Bootstrap 5 (`d-flex`, `flex-wrap`, `gap-2`, `gap-3`, `mb-3`, `rounded-4`). Jangan mengandalkan utilitas khusus Tailwind seperti `gap-1.5` atau `space-y-3` tanpa memastikan definisinya tersedia.
- **Anti-Slop Visual**:
  - Hindari ikon klise AI seperti `fa-bolt` (petir) pada tombol dinas/pemerintahan; gunakan ikon semantik (`fa-calendar-plus`, `fa-plus`, `fa-sliders-h`).

---

## 3. Mobile Viewport & Floating Overlay Safety (`360px–390px`)

- Setiap halaman publik di bawah `layouts/public.blade.php` wajib memiliki bottom padding memadai (`pb-24 lg:pb-12`) agar tombol submit/CTA tidak tertutup bottom navigation bar mobile (`64px`) atau tombol aksesibilitas melayang (`#a11y-trigger-wrap`).
- Header navigasi bertombol kiri–tengah–kanan (seperti kalender bulanan) wajib memiliki `whitespace-nowrap`, `shrink-0` pada tombol prev/next, dan label singkat di `< 640px` (`sm:hidden`) agar tidak bertabrakan.
- Gunakan `style="font-variant-numeric: tabular-nums;"` pada kalender, angka KPI, dan jadwal jam.

---

## 4. Sinkronisasi Form Kondisional (Client UX + Server Enforcement)

- Jika sebuah input bersifat kondisional (mis. `letter_file` wajib untuk luar wilayah tetapi bebas untuk desa wilayah):
  1. Sinkronkan status `required`, visibilitas, dan badge baik saat event `change` **maupun saat inisialisasi halaman** (penting ketika halaman dirender ulang dengan `old()` setelah validasi error).
  2. Selalu duplikasi aturan bisnis secara terpusat di Model/Service (`Facility::requiresLetterFor(?int $desaId)`) — **jangan pernah** mengandalkan validasi JS klien saja.

---

## 5. Data Drift Seeder & Stale Queue Worker Pasca-Deploy

- **Queue Worker**: Setiap deploy `--quick` yang mengubah kode di `app/Jobs/`, `app/Services/`, `app/Actions/`, atau `app/Models/` yang dijalankan worker **WAJIB** diikuti `docker compose exec -T app php artisan queue:restart` agar `kecamatan-queue` & `kecamatan-worker-default` tidak terus menjalankan kode lama di memori.
- **Data Drift Seeder**: Perubahan pada Seeder (`FacilitySeeder`, `MasterLayananSeeder`, dll.) tidak otomatis memperbarui baris yang sudah ada di DB produksi saat `--quick`. Selalu verifikasi baris eksisting di DB produksi dan sinkronkan secara non-destruktif bila teks aturan/metadata ikut berubah.

---

## 6. Perintah Audit Cepat (PowerShell — Jalankan Sebelum/Sesudah Deploy)

```powershell
# 1. Deteksi semua view admin yang menaruh Bootstrap modal di luar @section('modal')
Get-ChildItem -Path "app\resources\views\kecamatan","app\resources\views\desa" -Recurse -Filter "*.blade.php" | ForEach-Object {
    $t = Get-Content $_.FullName -Raw
    if ($t -match '<div[^>]*class="[^"]*\bmodal\b' -and $t -notmatch "@section\(['""]modal['""]\)") {
        $_.FullName
    }
}

# 2. Deteksi animasi/transform berbahaya pada wrapper layout utama
Select-String -Path "app\resources\views\layouts\*.blade.php","app\public\css\*.css","app\public\css\min\*.css" -Pattern "(page-content|main-content|app-container)[^}]*(animation|transform|filter|backdrop-filter)"

# 3. Deteksi pemakaian class .btn DaisyUI di view publik baru atau ikon klise fa-bolt
Select-String -Path "app\resources\views\public\fasilitas\*.blade.php","app\resources\views\public\info-agenda.blade.php" -Pattern 'class="[^"]*\bbtn\b'
Select-String -Path "app\resources\views\kecamatan\**\*.blade.php" -Pattern "fa-bolt"

# 4. Verifikasi tampilan & interaksi langsung di browser (atau subagent browser) saat menyentuh modal/kalender/mobile UI
```

> **Prinsip Emas Verifikasi**: Status `HTTP 200` dan `PHPUnit PASS` hanya membuktikan server merespons — untuk setiap perubahan **modal, dropdown, kalender, atau layout mobile**, selalu audit stacking context CSS + penempatan `@section('modal')` + responsivitas lebar 360px.

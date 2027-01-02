@php
    $profile = appProfile();
    $regionFull = $profile->full_region_name ?: 'Kecamatan';
    $regionShort = trim(preg_replace('/^kecamatan\s+/i', '', $regionFull)) ?: 'Wilayah';
    $appHubName = $regionShort.' Media Hub';
    $portalUrl = rtrim($profile->public_url ?: config('app.url', url('/')), '/');
    $portalHost = parse_url($portalUrl, PHP_URL_HOST) ?: request()->getHost();
    $desaCount = \App\Models\Desa::count();
    $parentRegion = $profile->parent_region_name;
    $provinceName = config('services.bapanas.default_province_name', 'Jawa Timur');
    $officeAddress = $profile->address ?: "Kantor {$regionFull}, {$parentRegion}, {$provinceName}";
    $officePhone = $profile->phone ?: null;
    $mailFrom = (string) config('mail.from.address', '');
    $validMailFrom = ($mailFrom !== '' && ! str_ends_with(strtolower($mailFrom), '@example.com')) ? $mailFrom : '';
    $officeEmail = $profile->email ?: ($validMailFrom ?: "admin@{$portalHost}");
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ketentuan Layanan — {{ $appHubName }} &amp; Portal {{ $regionFull }}</title>
    <style>
        :root { --bg: #f8fafc; --surface: #ffffff; --ink: #0f172a; --muted: #475569; --border: #e2e8f0; --accent: #0f5c4d; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", sans-serif; background: var(--bg); color: var(--ink); line-height: 1.65; }
        .wrap { max-width: 820px; margin: 40px auto; padding: 0 20px; }
        .card { background: var(--surface); border: 1px solid var(--border); border-radius: 12px; padding: 32px 36px; }
        .eyebrow { font-size: 12px; font-weight: 700; letter-spacing: 0.06em; text-transform: uppercase; color: var(--accent); margin-bottom: 6px; }
        h1 { margin: 0 0 8px; font-size: 26px; line-height: 1.25; }
        .meta { font-size: 13px; color: var(--muted); margin-bottom: 24px; padding-bottom: 16px; border-bottom: 1px solid var(--border); }
        .en-box { background: #f8fafc; border: 1px solid var(--border); border-left: 3px solid var(--accent); border-radius: 8px; padding: 14px 18px; margin-bottom: 22px; font-size: 13.5px; color: #334155; }
        .en-box strong.en-title { display: block; font-size: 12px; letter-spacing: 0.04em; text-transform: uppercase; color: var(--accent); margin-bottom: 4px; }
        h2 { font-size: 17px; margin: 24px 0 8px; color: var(--ink); }
        p, li { font-size: 14.5px; color: #334155; }
        ul { padding-left: 20px; }
        .footer { margin-top: 28px; padding-top: 16px; border-top: 1px solid var(--border); font-size: 13px; color: var(--muted); display: flex; justify-content: space-between; flex-wrap: wrap; gap: 12px; }
        a { color: var(--accent); text-decoration: none; font-weight: 600; }
        a:hover { text-decoration: underline; }
    </style>
</head>
<body>
<div class="wrap">
    <article class="card">
        <div class="eyebrow">Pemerintah {{ $regionFull }} &middot; {{ $parentRegion }}</div>
        <h1>Ketentuan Layanan (Terms of Service)</h1>
        <div class="meta">Berlaku untuk portal <strong>{{ $portalHost }}</strong> dan integrasi <strong>{{ $appHubName }}</strong> &middot; Pembaruan terakhir: 31 Desember 2026</div>

        <div class="en-box" lang="en">
            <strong class="en-title">English Summary — Terms of Service ({{ $appHubName }})</strong>
            By accessing <strong>{{ $portalHost }}</strong> or using <strong>{{ $appHubName }}</strong>, users and authorized government operators agree to publish only lawful, accurate public information and verified local SME (UMKM) promotional media that comply with applicable Indonesian law and the TikTok &amp; Meta Community Guidelines. Social media publishing via TikTok Login Kit (<code>user.info.basic</code>) and Content Posting API (<code>video.upload</code>) is initiated strictly with explicit OAuth consent from the account owner, who may disconnect access at any time. For inquiries or support, contact <a href="mailto:{{ $officeEmail }}">{{ $officeEmail }}</a>.
        </div>

        <p>Dengan menggunakan portal <strong>{{ $portalHost }}</strong> dan fitur <strong>{{ $appHubName }}</strong> (promosi UMKM lokal &amp; publikasi media sosial resmi), Anda menyetujui ketentuan berikut:</p>

        <h2>1. Ruang Lingkup Layanan</h2>
        <p>{{ $appHubName }} adalah sistem bantu resmi Pemerintah {{ $regionFull }} untuk mempublikasikan informasi pelayanan publik dan mempromosikan produk UMKM warga dari {{ $desaCount }} desa di {{ $regionFull }} ke saluran media sosial terhubung (Facebook, Instagram, TikTok, dan WhatsApp).</p>

        <h2>2. Tanggung Jawab Konten</h2>
        <ul>
            <li>Pelaku UMKM dan petugas yang mengunggah foto, video, dan deskripsi produk bertanggung jawab penuh atas kebenaran informasi, kepemilikan hak cipta media, dan kepatuhan terhadap hukum yang berlaku serta Pedoman Komunitas TikTok &amp; Meta.</li>
            <li>Dilarang mengunggah konten ilegal, menyesatkan, melanggar hak cipta, atau mengandung unsur SARA/ujaran kebencian.</li>
        </ul>

        <h2>3. Integrasi Akun Pihak Ketiga (TikTok &amp; Meta)</h2>
        <ul>
            <li>Koneksi akun TikTok dilakukan melalui mekanisme OAuth resmi TikTok Login Kit dengan persetujuan eksplisit pemilik/admin akun.</li>
            <li>Publikasi konten hanya dilakukan atas aksi atau jadwal yang disetujui petugas berwenang. Pengguna dapat memutuskan koneksi akun kapan saja.</li>
        </ul>

        <h2>4. Batasan Tanggung Jawab</h2>
        <p>Layanan disediakan untuk kepentingan pelayanan masyarakat dan pemberdayaan ekonomi lokal. Ketersediaan fitur publikasi media sosial bergantung pada kebijakan dan ketersediaan API platform pihak ketiga (TikTok/Meta).</p>

        <h2>5. Perubahan Ketentuan</h2>
        <p>Pemerintah {{ $regionFull }} dapat memperbarui ketentuan ini sewaktu-waktu dan menampilkan tanggal pembaruan terbaru pada halaman ini.</p>

        <h2>6. Kontak Resmi (Contact Information)</h2>
        <p>{{ $officeAddress }}<br>
        @if($officePhone)Telepon: {{ $officePhone }}<br>@endif
        Email: <a href="mailto:{{ $officeEmail }}">{{ $officeEmail }}</a><br>
        Portal: <a href="{{ $portalUrl }}">{{ $portalUrl }}</a></p>

        <div class="footer">
            <span>&copy; {{ date('Y') }} Pemerintah {{ $regionFull }}</span>
            <span><a href="{{ route('legal.privacy') }}">Kebijakan Privasi (Privacy Policy)</a> &middot; <a href="{{ url('/') }}">Kembali ke Beranda</a></span>
        </div>
    </article>
</div>
</body>
</html>

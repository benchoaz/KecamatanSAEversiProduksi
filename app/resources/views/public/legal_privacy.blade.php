@php
    $profile = appProfile();
    $regionFull = $profile->full_region_name ?: 'Kecamatan';
    $regionShort = trim(preg_replace('/^kecamatan\s+/i', '', $regionFull)) ?: 'Wilayah';
    $appHubName = $regionShort.' Media Hub';
    $portalUrl = rtrim($profile->public_url ?: config('app.url', url('/')), '/');
    $portalHost = parse_url($portalUrl, PHP_URL_HOST) ?: request()->getHost();
    $parentRegion = $profile->parent_region_name;
    $parentShort = $profile->short_parent_region_name;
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
    <title>Kebijakan Privasi — {{ $appHubName }} &amp; Portal {{ $regionFull }}</title>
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
        <h1>Kebijakan Privasi (Privacy Policy)</h1>
        <div class="meta">Berlaku untuk portal <strong>{{ $portalHost }}</strong> dan integrasi <strong>{{ $appHubName }}</strong> &middot; Pembaruan terakhir: 31 Desember 2026</div>

        <div class="en-box" lang="en">
            <strong class="en-title">English Summary — Privacy Policy ({{ $appHubName }})</strong>
            <strong>{{ $appHubName }}</strong> (<a href="{{ $portalUrl }}">{{ $portalUrl }}</a>) is the official public service and local SME (UMKM) media portal operated by the Government of {{ $regionFull }}, {{ $parentShort }} Regency, Indonesia. When an authorized administrator connects an official TikTok account via TikTok Login Kit (<code>user.info.basic</code>) and Content Posting API (<code>video.upload</code>), we store the OAuth tokens in encrypted form solely to display the connected profile name and upload approved promotional photo/video drafts to the creator's TikTok App Inbox. We never sell or share user data or OAuth tokens with third parties. Users may revoke TikTok OAuth access at any time from the TikTok app settings or request data deletion (processed within 3 business days) via <a href="mailto:{{ $officeEmail }}">{{ $officeEmail }}</a>.
        </div>

        <p>Pemerintah {{ $regionFull }} berkomitmen melindungi privasi warga, pelaku UMKM, serta petugas yang menggunakan layanan digital kami sesuai Undang-Undang Perlindungan Data Pribadi (UU PDP).</p>

        <h2>1. Data yang Kami Kumpulkan</h2>
        <ul>
            <li><strong>Promosi UMKM &amp; Integrasi Media Sosial (TikTok / Meta):</strong> nama usaha, desa, deskripsi/harga produk, foto/video promosi yang diserahkan secara sukarela oleh pelaku UMKM, serta token akses OAuth terenkripsi dan informasi profil dasar akun media sosial resmi yang dihubungkan secara eksplisit oleh admin/pemilik akun.</li>
            <li><strong>Pelayanan Publik:</strong> data permohonan warga yang diunggah untuk memproses layanan administrasi kecamatan.</li>
        </ul>

        <h2>2. Penggunaan Data &amp; Integrasi TikTok / Meta</h2>
        <ul>
            <li>Token akses OAuth dari TikTok (<code>user.info.basic</code>, <code>video.upload</code>) maupun Meta Graph API digunakan <strong>semata-mata</strong> untuk menyiapkan draf atau memublikasikan materi promosi UMKM lokal dan informasi resmi {{ $regionFull }} atas perintah petugas/pemilik akun.</li>
            <li>Kami <strong>tidak pernah</strong> menjual, menyewakan, atau membagikan token maupun data pribadi pengguna kepada pihak ketiga di luar kebutuhan teknis publikasi yang disetujui.</li>
        </ul>

        <h2>3. Penyimpanan, Keamanan &amp; Retensi Data</h2>
        <ul>
            <li>Seluruh token OAuth disimpan dalam bentuk terenkripsi di server privat dengan akses terbatas.</li>
            <li>Berkas persyaratan layanan publik dan hasil pemeriksaan dokumen dibersihkan otomatis sesuai jadwal retensi privasi (24 jam hingga 30 hari).</li>
        </ul>

        <h2>4. Pencabutan Akses &amp; Penghapusan Data</h2>
        <p>Pemilik akun media sosial atau pelaku UMKM dapat mencabut koneksi OAuth kapan saja melalui halaman pengaturan akun TikTok/Meta masing-masing atau dengan menghubungi admin {{ $regionFull }}. Permintaan penghapusan data promosi UMKM diproses maksimal 3 hari kerja melalui kontak resmi di bawah ini.</p>

        <h2>5. Kontak Resmi (Contact Information)</h2>
        <p>{{ $officeAddress }}<br>
        @if($officePhone)Telepon: {{ $officePhone }}<br>@endif
        Email: <a href="mailto:{{ $officeEmail }}">{{ $officeEmail }}</a><br>
        Portal: <a href="{{ $portalUrl }}">{{ $portalUrl }}</a></p>

        <div class="footer">
            <span>&copy; {{ date('Y') }} Pemerintah {{ $regionFull }}</span>
            <span><a href="{{ route('legal.terms') }}">Ketentuan Layanan (Terms of Service)</a> &middot; <a href="{{ url('/') }}">Kembali ke Beranda</a></span>
        </div>
    </article>
</div>
</body>
</html>

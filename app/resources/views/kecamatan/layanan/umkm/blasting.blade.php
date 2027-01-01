@extends('layouts.kecamatan')

@section('title', 'Media Sosial Product Blasting UMKM')

@section('content')
@php
    $fbAcc = $socialAccounts->get('facebook');
    $igAcc = $socialAccounts->get('instagram');
    $ttAcc = $socialAccounts->get('tiktok');

    $tokenHealth = function ($acc) {
        if (! $acc || empty($acc->access_token)) {
            return ['state' => 'missing', 'label' => 'Belum Konek', 'bg' => '#f1f5f9', 'color' => '#475569', 'warn' => null];
        }
        $exp = $acc->token_expires_at ?? null;
        $isTikTok = ($acc->platform ?? '') === 'tiktok';
        $hasRefresh = $isTikTok && ! empty($acc->refresh_token);
        if ($exp && $exp->isPast()) {
            return [
                'state' => 'expired',
                'label' => 'Token Kedaluwarsa',
                'bg' => '#fef2f2',
                'color' => '#991b1b',
                'warn' => $hasRefresh ? 'Sesi perlu disegarkan — klik Uji Koneksi' : 'Kedaluwarsa '.$exp->diffForHumans(),
            ];
        }
        if (! $hasRefresh && $exp && (int) now()->diffInDays($exp, false) <= 7) {
            return ['state' => 'expiring', 'label' => 'Segera Habis', 'bg' => '#fffbeb', 'color' => '#92400e', 'warn' => 'Berakhir '.$exp->format('d M Y')];
        }
        if ($acc->is_active) {
            return ['state' => 'active', 'label' => 'Aktif', 'bg' => '#dcfce7', 'color' => '#166534', 'warn' => null];
        }

        return ['state' => 'ready', 'label' => 'Token Siap', 'bg' => '#e0f2fe', 'color' => '#075985', 'warn' => null];
    };

    $fbHealth = $tokenHealth($fbAcc);
    $igHealth = $tokenHealth($igAcc);
    $ttModeLabel = match($ttAcc?->audit_status ?? 'manual_pack') {
        'approved' => 'Direct Post',
        'inbox_draft' => 'Draf Inbox',
        default => 'Mode WA',
    };
    $ttHealth = ($ttAcc?->audit_status ?? 'manual_pack') === 'manual_pack'
        ? ['state' => 'manual', 'label' => 'Mode WA', 'bg' => '#f1f5f9', 'color' => '#334155', 'warn' => null]
        : $tokenHealth($ttAcc);
    $aiActive = (bool) ($profile?->is_umkm_ai_active && ! empty($profile?->umkm_ai_key));
    $hasTokenWarning = ! empty($fbHealth['warn']) || ! empty($igHealth['warn']) || ! empty($ttHealth['warn']);

    $socialRows = [
        [
            'key' => 'facebook',
            'label' => 'Facebook Page',
            'icon' => 'fab fa-facebook',
            'color' => '#1877f2',
            'acc' => $fbAcc,
            'health' => $fbHealth,
            'url' => $fbAcc?->meta['url'] ?? 'https://www.facebook.com/profile.php?id=61597927284187',
            'handle' => 'Page ID: '.($fbAcc?->external_account_id ?: '1584280064762430'),
            'id_label' => 'Page ID Facebook',
            'id_placeholder' => '1584280064762430',
            'token_placeholder' => 'Meta System User Token (EAAG...)',
        ],
        [
            'key' => 'instagram',
            'label' => 'Instagram Profesional',
            'icon' => 'fab fa-instagram',
            'color' => '#c13584',
            'acc' => $igAcc,
            'health' => $igHealth,
            'url' => $igAcc?->meta['url'] ?? 'https://www.instagram.com/kecamatanbesukofficial/',
            'handle' => $igAcc?->account_name ?: '@kecamatanbesukofficial',
            'id_label' => 'IG Business Account ID',
            'id_placeholder' => '17841431194164264',
            'token_placeholder' => 'Meta System User Token (sama / terpisah)',
        ],
        [
            'key' => 'tiktok',
            'label' => 'TikTok Resmi',
            'icon' => 'fab fa-tiktok',
            'color' => '#0f172a',
            'acc' => $ttAcc,
            'health' => $ttHealth,
            'url' => $ttAcc?->meta['url'] ?? 'https://www.tiktok.com/@officialkecamatanbesuk',
            'handle' => '@officialkecamatanbesuk',
            'id_label' => 'Username TikTok',
            'id_placeholder' => 'officialkecamatanbesuk',
            'token_placeholder' => 'Token OAuth TikTok (opsional bila mode WA)',
        ],
    ];
@endphp

<div class="container-fluid px-4 py-4">
    {{-- Page Header --}}
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
        <div>
            <h1 class="fw-bold fs-3 text-slate-900 mb-1">Media Sosial Product Blasting UMKM</h1>
            <p class="text-slate-500 small mb-0">Promosi bergiliran 17 desa ke <strong>Facebook, Instagram, TikTok, dan WhatsApp</strong> dengan AI copywriter terisolasi, poster otomatis (1:1 &amp; 9:16), dan pelacak klik WA.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('kecamatan.umkm.index') }}" class="btn btn-outline-secondary btn-sm rounded-3 px-3">
                <i class="fas fa-store me-1"></i> Etalase UMKM
            </a>
            @if(!empty($promptStudio['enabled']))
                <button type="button" class="btn btn-sm rounded-3 px-3 fw-semibold"
                        style="border:1px solid #0f5c4d;color:#0f5c4d;background:#fff;"
                        onclick="window.openPromptStudio()">
                    <i class="fas fa-sliders-h me-1"></i> Prompt Studio (Foto/Video)
                </button>
            @endif
            <form action="{{ route('kecamatan.umkm.blasting.compilation') }}" method="POST">
                @csrf
                <button type="submit" class="btn btn-outline-secondary btn-sm fw-semibold rounded-3 px-3" title="Gabungkan 3 UMKM dari 3 desa berbeda menjadi Carousel 4 slide">
                    <i class="fas fa-layer-group me-1"></i> Kompilasi Mingguan (3 Desa)
                </button>
            </form>
            <form action="{{ route('kecamatan.umkm.blasting.generate') }}" method="POST">
                @csrf
                <button type="submit" class="btn btn-sm text-white fw-semibold rounded-3 px-3" style="background:#0f5c4d;">
                    <i class="fas fa-magic me-1"></i> Auto-Buat Draf (Giliran Adil)
                </button>
            </form>
        </div>
    </div>

    @if($errors->any())
        <div class="alert alert-danger border-0 rounded-3 shadow-sm small mb-3">
            <ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    {{-- 4 KPI Cards --}}
    <div class="row g-3 mb-3">
        @foreach([
            ['label' => 'Antrean Giliran Adil', 'value' => $stats['ready_queue'], 'sub' => 'UMKM siap dipromosikan', 'accent' => '#0f5c4d'],
            ['label' => 'Tayang Bulan Ini', 'value' => $stats['published_month'], 'sub' => 'Kampanye terpublikasi', 'accent' => '#1d4ed8'],
            ['label' => 'Total Klik Produk', 'value' => $stats['total_views'], 'sub' => 'Dari link UTM medsos/WA', 'accent' => '#0f766e'],
            ['label' => 'Klik Beli via WA', 'value' => $stats['total_wa_clicks'], 'sub' => 'Prospek langsung penjual', 'accent' => '#b45309'],
        ] as $kpi)
            <div class="col-6 col-lg-3">
                <div class="bg-white border rounded-3 p-3 h-100" style="border-color:#e2e8f0;border-left:3px solid {{ $kpi['accent'] }};">
                    <div class="text-slate-500 small fw-semibold">{{ $kpi['label'] }}</div>
                    <div class="fs-3 fw-bold text-slate-900 my-1">{{ $kpi['value'] }}</div>
                    <div class="text-slate-500" style="font-size:0.74rem;">{{ $kpi['sub'] }}</div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- Compact 1-Line Connection & AI Status Bar (Buffer/Metricool Pattern) --}}
    <div class="bg-white border rounded-4 px-3 py-2 mb-3 shadow-sm" style="border-color:{{ $hasTokenWarning ? '#fde68a' : '#e2e8f0' }};">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="d-flex flex-wrap align-items-center gap-2 small">
                <span class="fw-semibold text-slate-600 me-1" style="font-size:0.76rem;"><i class="fas fa-plug me-1 text-slate-400"></i>Status Koneksi:</span>

                <span class="badge rounded-pill fw-semibold d-inline-flex align-items-center gap-1 py-1 px-2"
                      data-top-badge="facebook"
                      style="background:{{ $fbHealth['bg'] }};color:{{ $fbHealth['color'] }};font-size:0.72rem;"
                      title="{{ $fbHealth['warn'] ?? ($fbAcc?->updated_at ? 'Diperbarui '.$fbAcc->updated_at->diffForHumans() : 'Facebook Page') }}">
                    <i class="fab fa-facebook"></i> <span data-top-badge-text="facebook">FB: {{ $fbHealth['label'] }}</span>
                </span>

                <span class="badge rounded-pill fw-semibold d-inline-flex align-items-center gap-1 py-1 px-2"
                      data-top-badge="instagram"
                      style="background:{{ $igHealth['bg'] }};color:{{ $igHealth['color'] }};font-size:0.72rem;"
                      title="{{ $igHealth['warn'] ?? ($igAcc?->updated_at ? 'Diperbarui '.$igAcc->updated_at->diffForHumans() : 'Instagram Profesional') }}">
                    <i class="fab fa-instagram"></i> <span data-top-badge-text="instagram">IG: {{ $igHealth['label'] }}</span>
                </span>

                <span class="badge rounded-pill fw-semibold d-inline-flex align-items-center gap-1 py-1 px-2"
                      data-top-badge="tiktok"
                      style="background:{{ $ttHealth['bg'] }};color:{{ $ttHealth['color'] }};font-size:0.72rem;"
                      title="{{ $ttHealth['warn'] ?? 'TikTok '.$ttModeLabel }}">
                    <i class="fab fa-tiktok"></i> <span data-top-badge-text="tiktok">TikTok: {{ $ttModeLabel }}</span>
                </span>

                <span class="badge rounded-pill fw-semibold d-inline-flex align-items-center gap-1 py-1 px-2"
                      style="background:{{ $aiActive ? '#dcfce7' : '#f1f5f9' }};color:{{ $aiActive ? '#166534' : '#475569' }};font-size:0.72rem;">
                    <i class="fas fa-key"></i> AI: {{ $aiActive ? strtoupper((string) ($profile?->umkm_ai_provider ?: 'gemini')).' Aktif' : 'Template Lokal' }}
                </span>

                <span id="topTokenWarningBadge"
                      class="badge rounded-pill fw-semibold py-1 px-2 {{ $hasTokenWarning ? '' : 'd-none' }}"
                      style="background:#fef2f2;color:#991b1b;font-size:0.71rem;">
                    <i class="fas fa-exclamation-triangle me-1"></i>Periksa masa berlaku token
                </span>
            </div>

            <button class="btn btn-outline-secondary btn-sm rounded-3 py-1 px-3 fw-semibold"
                    type="button"
                    data-bs-toggle="collapse"
                    data-bs-target="#blastingSettingsPanel"
                    aria-expanded="false"
                    aria-controls="blastingSettingsPanel"
                    style="font-size:0.76rem;">
                <i class="fas fa-cog me-1"></i> Kelola Akun &amp; AI
            </button>
        </div>
    </div>

    {{-- Collapsible Setup-Once Settings Panel (Social Accounts + Isolated AI) --}}
    <div class="collapse mb-4" id="blastingSettingsPanel">
        <div class="card border shadow-sm rounded-4" style="border-color:#e2e8f0;">
            <div class="card-header bg-white border-bottom py-2 px-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <ul class="nav nav-pills nav-sm gap-1" role="tablist">
                    <li class="nav-item">
                        <button class="nav-link active py-1 px-3 small fw-semibold" data-bs-toggle="tab" data-bs-target="#settings-social-tab" type="button">
                            <i class="fas fa-share-alt me-1"></i> Akun Media Sosial (FB / IG / TikTok)
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link py-1 px-3 small fw-semibold" data-bs-toggle="tab" data-bs-target="#settings-ai-tab" type="button">
                            <i class="fas fa-key me-1"></i> AI Copywriter, Tagar &amp; Rotasi
                        </button>
                    </li>
                </ul>
                <button class="btn btn-outline-secondary btn-sm rounded-3 py-1" type="button" data-bs-toggle="collapse" data-bs-target="#guideMetaToken" style="font-size:0.74rem;">
                    <i class="fas fa-question-circle me-1"></i> Panduan Token Meta
                </button>
            </div>

            <div class="collapse border-bottom" id="guideMetaToken" style="background:#f8fafc;">
                <div class="px-4 py-3 small text-slate-700">
                    <div class="fw-bold mb-1">4 Langkah Token Permanen (System User Meta Business):</div>
                    <ol class="mb-0 ps-3">
                        <li>Buka <strong>business.facebook.com</strong> → <em>Pengaturan Bisnis</em> → <em>Pengguna Sistem (System Users)</em> → pilih <strong>Pengelola Publikasi Besuk</strong>.</li>
                        <li>Pastikan aset <strong>Halaman Facebook Pemerintah Kecamatan Besuk</strong> (<code>1584280064762430</code>), akun <strong>Instagram @kecamatanbesukofficial</strong> (<code>17841431194164264</code>), dan aplikasi <strong>BesukSAE Promosi UMKM</strong> (<code>1696358175536756</code>) sudah ditetapkan.</li>
                        <li>Klik <em>Buat Token Baru (Generate token)</em>, pilih aplikasi <strong>BesukSAE Promosi UMKM</strong>, masa berlaku <strong>Never</strong>, lalu centang izin <code>pages_show_list</code>, <code>pages_read_engagement</code>, <code>pages_manage_posts</code>, <code>instagram_basic</code>, dan <code>instagram_content_publish</code>.</li>
                        <li>Tempelkan token ke kolom di bawah lalu klik <strong>Simpan Konfigurasi Akun</strong> dan <strong>Uji Koneksi</strong>. (Jangan kirim token di chat.)</li>
                    </ol>
                </div>
            </div>

            <div class="tab-content">
                {{-- Tab 1: Social Accounts --}}
                <div class="tab-pane fade show active" id="settings-social-tab">
                    <form action="{{ route('kecamatan.umkm.blasting.accounts.update') }}" method="POST">
                        @csrf @method('PUT')
                        <div class="card-body p-3">
                            <div id="socialTestAlert" class="d-none alert small rounded-3 py-2 px-3 mb-3"></div>
                            <div class="row g-3 align-items-stretch">
                                @foreach($socialRows as $row)
                                    @php
                                        $acc = $row['acc'];
                                        $hasToken = !empty($acc?->access_token);
                                        $isActive = (bool) ($acc?->is_active ?? false);
                                        $h = $row['health'];
                                    @endphp
                                    <div class="col-lg-4 d-flex">
                                        <div class="border rounded-3 p-3 w-100 d-flex flex-column" style="border-color:#e2e8f0;background:#fff;">
                                            <div class="d-flex justify-content-between align-items-start mb-2">
                                                <div>
                                                    <div class="fw-bold text-slate-900 small">
                                                        <i class="{{ $row['icon'] }} me-1" style="color:{{ $row['color'] }};"></i> {{ $row['label'] }}
                                                    </div>
                                                    <a href="{{ $row['url'] }}" target="_blank" rel="noopener" class="text-decoration-none" style="font-size:0.74rem;color:#0f5c4d;">
                                                        {{ $row['handle'] }} <i class="fas fa-external-link-alt ms-1" style="font-size:0.65rem;"></i>
                                                    </a>
                                                </div>
                                                <span class="badge"
                                                      data-card-badge="{{ $row['key'] }}"
                                                      data-has-warn="{{ !empty($h['warn']) ? '1' : '0' }}"
                                                      style="background:{{ $h['bg'] }};color:{{ $h['color'] }};font-size:0.7rem;">
                                                    {{ $h['label'] }}
                                                </span>
                                            </div>

                                            <div class="mb-2">
                                                <label class="form-label mb-1 fw-semibold text-slate-600" style="font-size:0.72rem;">{{ $row['id_label'] }}</label>
                                                <input type="text"
                                                       name="accounts[{{ $row['key'] }}][external_account_id]"
                                                       value="{{ $acc?->external_account_id }}"
                                                       placeholder="{{ $row['id_placeholder'] }}"
                                                       class="form-control form-control-sm">
                                            </div>

                                            <div class="mb-2">
                                                <label class="form-label mb-1 fw-semibold text-slate-600" style="font-size:0.72rem;">Access Token (Terenkripsi)</label>
                                                <input type="password"
                                                       name="accounts[{{ $row['key'] }}][access_token]"
                                                       placeholder="{{ $hasToken ? '•••••••• (tersimpan, isi untuk ganti)' : $row['token_placeholder'] }}"
                                                       autocomplete="new-password"
                                                       class="form-control form-control-sm">
                                            </div>

                                            @if($row['key'] === 'tiktok')
                                                @php
                                                    $ttMeta = is_array($acc?->meta) ? $acc->meta : [];
                                                    $hasTtSecret = ! empty($ttMeta['client_secret_enc']);
                                                    $ttEnv = $tiktokClientEnv ?? 'unconfigured';
                                                    $ttNeedsOauth = ($ttEnv === 'production' && empty($acc?->access_token));
                                                @endphp
                                                <div class="mb-2">
                                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                                        <label class="form-label mb-0 fw-semibold text-slate-600" style="font-size:0.72rem;">Mode Posting TikTok</label>
                                                        @if($ttEnv === 'sandbox')
                                                            <span class="badge" style="background:#fef3c7;color:#92400e;font-size:0.65rem;" title="Menggunakan Sandbox Client Key (sb...)">Key: Sandbox</span>
                                                        @elseif($ttEnv === 'production')
                                                            <span class="badge" style="background:#dcfce7;color:#166534;font-size:0.65rem;" title="Menggunakan Production Client Key">Key: Production</span>
                                                        @endif
                                                    </div>
                                                    <select name="accounts[tiktok][audit_status]" class="form-select form-select-sm">
                                                        <option value="manual_pack" {{ ($acc?->audit_status ?? 'manual_pack') === 'manual_pack' ? 'selected' : '' }}>Paket 1-Klik WA Admin</option>
                                                        <option value="inbox_draft" {{ ($acc?->audit_status ?? '') === 'inbox_draft' ? 'selected' : '' }}>Upload ke Draf TikTok (Inbox)</option>
                                                        <option value="approved" {{ ($acc?->audit_status ?? '') === 'approved' ? 'selected' : '' }}>Direct Post (Butuh Audit video.publish)</option>
                                                    </select>
                                                </div>
                                                <details class="border rounded-3 px-2 py-1 mb-2" style="border-color:#e2e8f0;background:#f8fafc;" {{ ($ttEnv === 'sandbox' || $ttNeedsOauth) ? 'open' : '' }}>
                                                    <summary class="fw-semibold text-slate-700" style="font-size:0.72rem;cursor:pointer;">Pengaturan OAuth TikTok (Client Key &amp; Secret)</summary>
                                                    <div class="pt-2">
                                                        @if($ttEnv === 'sandbox')
                                                            <div class="rounded-2 px-2 py-1 mb-2" style="background:#fffbeb;border:1px solid #fde68a;color:#92400e;font-size:0.68rem;line-height:1.35;">
                                                                Masih memakai <strong>Sandbox Key</strong> (<code>sb...</code>). Jika app TikTok sudah <strong>Live</strong>, ganti Client Key &amp; Secret Production, klik <em>Simpan</em>, lalu hubungkan ulang via OAuth.
                                                            </div>
                                                        @elseif($ttNeedsOauth)
                                                            <div class="rounded-2 px-2 py-1 mb-2" style="background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;font-size:0.68rem;line-height:1.35;">
                                                                <strong>Production Key siap!</strong> Klik tombol di bawah untuk menyelesaikan otorisasi OAuth TikTok Live.
                                                            </div>
                                                        @endif
                                                        <div class="mb-2">
                                                            <label class="form-label mb-1 fw-semibold text-slate-600" style="font-size:0.71rem;">TikTok Client Key</label>
                                                            <input type="text"
                                                                   name="accounts[tiktok][client_key]"
                                                                   value="{{ $ttMeta['client_key'] ?? '' }}"
                                                                   placeholder="Dari developers.tiktok.com"
                                                                   class="form-control form-control-sm">
                                                        </div>
                                                        <div class="mb-2">
                                                            <label class="form-label mb-1 fw-semibold text-slate-600" style="font-size:0.71rem;">
                                                                TikTok Client Secret
                                                                @if($hasTtSecret)
                                                                    <span class="text-success fw-normal">(Tersimpan)</span>
                                                                @endif
                                                            </label>
                                                            <input type="password"
                                                                   name="accounts[tiktok][client_secret]"
                                                                   placeholder="{{ $hasTtSecret ? 'Kosongkan jika tidak diganti' : 'Client Secret dari portal TikTok' }}"
                                                                   autocomplete="new-password"
                                                                   class="form-control form-control-sm">
                                                        </div>
                                                        <div class="mb-2 d-grid">
                                                            <a href="{{ route('kecamatan.umkm.blasting.tiktok.connect') }}" class="btn btn-sm {{ $ttNeedsOauth ? 'btn-dark' : 'btn-outline-dark' }} rounded-3 fw-semibold" style="font-size:0.72rem;">
                                                                <i class="fab fa-tiktok me-1"></i> Hubungkan TikTok via OAuth
                                                            </a>
                                                        </div>
                                                        <div class="text-slate-500" style="font-size:0.67rem;line-height:1.35;">
                                                            Redirect URI: <code class="text-slate-700">{{ route('kecamatan.umkm.blasting.tiktok.callback') }}</code><br>
                                                            Privasi: <a href="{{ route('legal.privacy') }}" target="_blank">/kebijakan-privasi</a> · Ketentuan: <a href="{{ route('legal.terms') }}" target="_blank">/ketentuan-layanan</a>
                                                        </div>
                                                    </div>
                                                </details>
                                            @else
                                                <input type="hidden" name="accounts[{{ $row['key'] }}][audit_status]" value="{{ $acc?->audit_status ?? 'ready' }}">
                                            @endif

                                            <div class="text-slate-500 mt-auto pb-1" data-card-meta="{{ $row['key'] }}" style="font-size:0.7rem;">
                                                @if($h['warn'])
                                                    <span class="text-danger fw-semibold"><i class="fas fa-exclamation-circle me-1"></i>{{ $h['warn'] }}</span>
                                                @elseif($row['key'] === 'tiktok' && !empty($acc?->refresh_token) && !empty($acc?->access_token))
                                                    OAuth aktif (Auto-refresh){{ $acc?->updated_at ? ' · '.$acc->updated_at->format('d M H:i') : '' }}
                                                @elseif($acc?->updated_at)
                                                    Diperbarui: {{ $acc->updated_at->format('d M Y H:i') }}
                                                @endif
                                            </div>

                                            <div class="d-flex justify-content-between align-items-center pt-2 mt-auto border-top">
                                                <div class="form-check form-switch mb-0">
                                                    <input class="form-check-input" type="checkbox" role="switch" id="switch_{{ $row['key'] }}" name="accounts[{{ $row['key'] }}][is_active]" value="1" {{ $isActive ? 'checked' : '' }}>
                                                    <label class="form-check-label text-slate-700" for="switch_{{ $row['key'] }}" style="font-size:0.74rem;">Auto-Post</label>
                                                </div>
                                                <button type="button"
                                                        class="btn btn-outline-secondary btn-sm rounded-3 py-0 px-2 btn-test-social"
                                                        style="font-size:0.74rem;"
                                                        data-platform="{{ $row['key'] }}"
                                                        data-url="{{ route('kecamatan.umkm.blasting.accounts.test', $row['key']) }}">
                                                    <i class="fas fa-plug me-1"></i> Uji Koneksi
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                        <div class="card-footer bg-white border-top py-2 px-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <span class="text-slate-500" style="font-size:0.74rem;">Token disimpan <strong>terenkripsi</strong>. FB/IG auto-post memerlukan <strong>URL Publik HTTPS</strong>.</span>
                            <button type="submit" class="btn btn-sm text-white fw-semibold rounded-3 px-3" style="background:#0f5c4d;">
                                <i class="fas fa-save me-1"></i> Simpan Konfigurasi Akun
                            </button>
                        </div>
                    </form>
                </div>

                {{-- Tab 2: Isolated UMKM AI & Rotation Settings --}}
                <div class="tab-pane fade" id="settings-ai-tab">
                    <form action="{{ route('kecamatan.umkm.blasting.settings.update') }}" method="POST">
                        @csrf @method('PUT')
                        <div class="card-body p-4">
                            <div class="p-2 rounded-3 small mb-3" style="background:#f8fafc;border:1px solid #e2e8f0;color:#475569;font-size:0.76rem;">
                                <i class="fas fa-shield-alt me-1 text-primary"></i>
                                API key di bawah <strong>wajib terpisah</strong> dari AI Bot WhatsApp dan AI Pemeriksa Dokumen. Bila nonaktif/limit, sistem otomatis memakai template lokal anti-slop.
                            </div>
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <div class="form-check form-switch mb-3">
                                        <input type="checkbox" class="form-check-input" id="is_umkm_ai_active" name="is_umkm_ai_active" value="1" {{ $profile?->is_umkm_ai_active ? 'checked' : '' }}>
                                        <label class="form-check-label small fw-semibold" for="is_umkm_ai_active">Aktifkan AI Copywriter Khusus</label>
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label small fw-semibold">Provider AI</label>
                                        <select name="umkm_ai_provider" class="form-select form-select-sm">
                                            <option value="gemini" {{ ($profile?->umkm_ai_provider ?? 'gemini') === 'gemini' ? 'selected' : '' }}>Google Gemini (2.5 Flash)</option>
                                            <option value="openai" {{ ($profile?->umkm_ai_provider ?? '') === 'openai' ? 'selected' : '' }}>OpenAI (GPT-4o mini)</option>
                                            <option value="deepseek" {{ ($profile?->umkm_ai_provider ?? '') === 'deepseek' ? 'selected' : '' }}>DeepSeek Chat</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="form-label small fw-semibold">API Key Khusus Promosi UMKM</label>
                                        <input type="password" name="umkm_ai_key" class="form-control form-control-sm" placeholder="{{ !empty($profile?->umkm_ai_key) ? '•••••••• (tersimpan, isi untuk ganti)' : 'Masukkan API key baru terpisah...' }}">
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="mb-2">
                                        <label class="form-label small fw-semibold">Cooldown Rotasi Adil (Hari)</label>
                                        <input type="number" min="1" max="60" name="umkm_blast_cooldown_days" value="{{ $profile?->umkm_blast_cooldown_days ?? 7 }}" class="form-control form-control-sm">
                                    </div>
                                    <div>
                                        <label class="form-label small fw-semibold">WA Admin Humas (Paket 1-Klik)</label>
                                        <input type="text" name="umkm_blast_admin_wa" value="{{ $profile?->umkm_blast_admin_wa }}" class="form-control form-control-sm" placeholder="0812xxxx">
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="mb-2">
                                        <label class="form-label small fw-semibold">Tagar Wajib Wilayah (<code>#</code>)</label>
                                        <input type="text" name="social_default_hashtags" value="{{ $profile?->social_default_hashtags }}" class="form-control form-control-sm" placeholder="#UMKM{{ preg_replace('/[^a-zA-Z0-9]/', '', $profile?->region_name ?? 'Besuk') }} #ProbolinggoSAE">
                                        <div class="text-slate-500 mt-1" style="font-size:0.7rem;">Dipadukan otomatis dengan tagar desa &amp; kategori (FB 3–4, IG 5–7, TikTok 4–5).</div>
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label small fw-semibold">Tagar Musiman / Event Aktif (Opsional)</label>
                                        <input type="text" name="seasonal_hashtags" value="{{ $seasonalHashtags ?? '' }}" class="form-control form-control-sm" placeholder="Contoh: #RamadanBesuk #HariJadiProbolinggo">
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label small fw-semibold">Mention Mitra (<code>@</code> — IG &amp; TikTok)</label>
                                        <input type="text" name="social_default_mentions" value="{{ $profile?->social_default_mentions }}" class="form-control form-control-sm" placeholder="@pemkabprobolinggo @kecamatanbesukofficial">
                                    </div>
                                    <div class="form-check form-switch mt-2">
                                        <input type="checkbox" class="form-check-input" id="fb_first_comment_enabled" name="fb_first_comment_enabled" value="1" {{ ($fbFirstCommentEnabled ?? true) ? 'checked' : '' }}>
                                        <label class="form-check-label small fw-semibold" for="fb_first_comment_enabled">Taruh Link FB di Komentar Pertama</label>
                                        <div class="text-slate-500" style="font-size:0.69rem;">Menjaga jangkauan organik Facebook agar tidak turun karena tautan keluar di badan caption.</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="card-footer bg-white border-top py-2 px-4 d-flex justify-content-end">
                            <button type="submit" class="btn btn-sm text-white fw-semibold rounded-3 px-3" style="background:#0f5c4d;">
                                <i class="fas fa-save me-1"></i> Simpan Pengaturan AI, Tagar &amp; Rotasi
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    {{-- Main Daily Workspace (Above the Fold!) --}}
    <div class="row g-4">
        {{-- Left Column: Create Draft + Channel Performance + Fair-Rotation Queue --}}
        <div class="col-lg-4">
            <div class="card border shadow-sm rounded-4 mb-3" style="border-color:#e2e8f0;">
                <div class="card-header bg-white border-bottom py-3 px-4">
                    <h6 class="fw-bold text-slate-800 mb-0"><i class="fas fa-plus-circle me-2" style="color:#0f5c4d;"></i>Buat Draf Kampanye</h6>
                </div>
                <div class="card-body p-3">
                    <form action="{{ route('kecamatan.umkm.blasting.generate') }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        <div class="mb-2">
                            <label class="form-label small fw-semibold text-slate-700 mb-1">Pilih UMKM</label>
                            <select name="umkm_id" class="form-select form-select-sm">
                                <option value="">— Otomatis Giliran Adil Berikutnya —</option>
                                @foreach($allUmkms as $u)
                                    <option value="{{ $u->id }}">{{ $u->nama_usaha }} (Desa {{ $u->desa }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-semibold text-slate-700 mb-1">Foto Produk / Hasil Prompt Studio (opsional · maks. 5 foto)</label>
                            <input type="file" name="custom_photos[]" accept="image/jpeg,image/png,image/webp" multiple class="form-control form-control-sm"
                                onchange="if(this.files.length > 5){ alert('Maksimal 5 foto sekaligus (otomatis jadi Carousel IG & Slide TikTok).'); this.value=''; return; } for(const f of this.files){ if(f.size > 8*1024*1024){ alert('Ukuran tiap foto maksimal 8 MB.'); this.value=''; return; } }">
                            <div class="text-slate-500 mt-1" style="font-size:0.7rem;">
                                Pilih 1 foto untuk posting tunggal atau <strong>2–5 foto</strong> untuk otomatis jadi Carousel IG &amp; Slide TikTok bersih. Kosongkan untuk memakai <strong>Foto Asli Polos</strong> dari Etalase.
                                @if(!empty($promptStudio['enabled']))
                                    <a href="javascript:void(0)" onclick="window.openPromptStudio && window.openPromptStudio()" class="fw-semibold text-decoration-none" style="color:#0f5c4d;">Buka Prompt Studio</a>.
                                @endif
                            </div>
                        </div>
                        <details class="border rounded-3 px-3 py-2 mb-2" style="border-color:#e2e8f0;background:#f8fafc;">
                            <summary class="small fw-semibold text-slate-700" style="cursor:pointer;">Lampiran Video / YouTube (opsional)</summary>
                            <div class="pt-2">
                                <div class="mb-2">
                                    <label class="form-label fw-semibold text-slate-600 mb-1" style="font-size:0.72rem;">Video Pendek (MP4/MOV ≤ 20 MB)</label>
                                    <input type="file" name="social_video" accept="video/mp4,video/quicktime" class="form-control form-control-sm"
                                        onchange="if(this.files[0] && this.files[0].size > 20*1024*1024){ alert('Ukuran video maksimal 20 MB agar cepat & hemat server.'); this.value=''; }">
                                    <div class="text-slate-500 mt-1" style="font-size:0.69rem;">
                                        Otomatis jadi FB Video, IG Reels, &amp; Draf TikTok lalu terhapus 30 menit setelah terbit.
                                    </div>
                                </div>
                                <div>
                                    <label class="form-label fw-semibold text-slate-600 mb-1" style="font-size:0.72rem;">Link YouTube (untuk Web)</label>
                                    <input type="url" name="youtube_url" class="form-control form-control-sm" placeholder="https://youtu.be/...">
                                </div>
                            </div>
                        </details>
                        <div class="mb-2">
                            <label class="form-label small fw-semibold text-slate-700 d-block mb-1">Gaya Penulisan Caption</label>
                            <select name="copy_style" class="form-select form-select-sm bg-slate-50 border-slate-200">
                                @foreach(app(\App\Services\SocialMedia\AttractiveCopyStyleService::class)->styleOptions() as $code => $opt)
                                    <option value="{{ $code }}">{{ $opt['label'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-slate-700 d-block mb-1">Target Platform</label>
                            <div class="d-flex flex-wrap gap-2 small">
                                <label class="form-check-label"><input type="checkbox" name="platforms[]" value="facebook" class="form-check-input me-1" checked>FB</label>
                                <label class="form-check-label"><input type="checkbox" name="platforms[]" value="instagram" class="form-check-input me-1" checked>IG</label>
                                <label class="form-check-label"><input type="checkbox" name="platforms[]" value="tiktok" class="form-check-input me-1" checked>TikTok</label>
                                <label class="form-check-label"><input type="checkbox" name="platforms[]" value="whatsapp_group" class="form-check-input me-1">Grup WA</label>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-sm w-100 text-white fw-semibold rounded-3 py-2" style="background:#0f5c4d;">
                            <i class="fas fa-plus-circle me-1"></i> Buat Draf Kampanye &amp; Caption AI
                        </button>
                    </form>
                </div>
            </div>

            {{-- Per-Channel Click Analytics (Tahap 2) --}}
            <div class="card border shadow-sm rounded-4 mb-3" style="border-color:#e2e8f0;">
                <div class="card-header bg-white border-bottom py-2 px-4 d-flex justify-content-between align-items-center">
                    <h6 class="fw-bold text-slate-800 mb-0 small"><i class="fas fa-chart-bar me-2" style="color:#0f5c4d;"></i>Performa Klik per Kanal</h6>
                    <span class="text-slate-400" style="font-size:0.7rem;">UTM Tracking</span>
                </div>
                <div class="list-group list-group-flush small">
                    @foreach($platformBreakdown ?? [] as $ch)
                        <div class="list-group-item d-flex justify-content-between align-items-center py-2 px-4">
                            <span class="fw-semibold text-slate-700" style="font-size:0.78rem;">
                                <i class="{{ $ch['icon'] }} me-2" style="color:{{ $ch['color'] }};width:14px;"></i>{{ $ch['label'] }}
                            </span>
                            <div class="d-flex align-items-center gap-2" style="font-variant-numeric:tabular-nums;font-size:0.74rem;">
                                <span class="badge bg-light text-slate-700 border">{{ $ch['views'] }} klik</span>
                                <span class="badge" style="background:{{ $ch['wa'] > 0 ? '#dcfce7' : '#f8fafc' }};color:{{ $ch['wa'] > 0 ? '#166534' : '#64748b' }};border:1px solid #e2e8f0;">
                                    <i class="fab fa-whatsapp me-1"></i>{{ $ch['wa'] }}
                                </span>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- Fair-Rotation Preview --}}
            <div class="card border shadow-sm rounded-4" style="border-color:#e2e8f0;">
                <div class="card-header bg-white border-bottom py-2 px-4">
                    <h6 class="fw-bold text-slate-800 mb-0 small"><i class="fas fa-list-ol me-2 text-slate-400"></i>Urutan Giliran Adil Berikutnya</h6>
                </div>
                <div class="list-group list-group-flush small">
                    @forelse($candidates->take(5) as $idx => $cand)
                        <div class="list-group-item d-flex justify-content-between align-items-center py-2 px-4">
                            <div>
                                <div class="fw-semibold text-slate-800">{{ $idx + 1 }}. {{ $cand->nama_usaha }}</div>
                                <div class="text-slate-500" style="font-size:0.72rem;">Desa {{ $cand->desa }} · {{ $cand->jenis_usaha }}</div>
                            </div>
                            <span class="badge bg-light text-slate-700 border">{{ $cand->blast_count }}× tayang</span>
                        </div>
                    @empty
                        <div class="p-3 text-center text-slate-500 small">Semua UMKM sedang dalam masa cooldown rotasi.</div>
                    @endforelse
                </div>
            </div>
        </div>

        {{-- Right Column: Campaigns Studio + Filter & Search --}}
        <div class="col-lg-8">
            <div class="card border shadow-sm rounded-4" style="border-color:#e2e8f0;">
                <div class="card-header bg-white border-bottom py-3 px-4">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <h6 class="fw-bold text-slate-800 mb-0">Daftar Kampanye &amp; Studio Preview</h6>
                        <span class="small text-slate-500">
                            Scheduler otomatis: tiap 5 menit · TikTok: <strong>{{ $ttModeLabel }}</strong>
                        </span>
                    </div>

                    {{-- Strip Panduan Alur 3 Langkah --}}
                    <div class="rounded-3 px-3 py-2 mb-2 border d-flex flex-wrap align-items-center gap-2" style="background:#eef6f4;border-color:#cce3dd;font-size:0.73rem;color:#0f3d33;">
                        <span class="fw-bold"><i class="fas fa-route me-1"></i>Alur Cepat:</span>
                        <span><strong>1.</strong> Buat Draf (foto asli)</span>
                        <span class="opacity-50">→</span>
                        <span><strong>2.</strong> Percantik via <strong>Prompt Studio / VO &amp; Teks</strong> <em>(opsional)</em></span>
                        <span class="opacity-50">→</span>
                        <span><strong>3.</strong> Posting <strong>FB &amp; IG / TikTok</strong></span>
                    </div>

                    {{-- Filter Pills + Search --}}
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div class="d-flex flex-wrap gap-1">
                            @foreach([
                                'all' => 'Semua',
                                'draft' => 'Draf',
                                'scheduled' => 'Dijadwalkan',
                                'published' => 'Tayang',
                                'takedown_pending' => 'Perlu Takedown',
                                'withdrawn' => 'Ditarik',
                            ] as $sKey => $sLabel)
                                @php
                                    $isCur = ($filterStatus ?? 'all') === $sKey;
                                    $cnt = $statusCounts[$sKey] ?? 0;
                                    $isUrgent = $sKey === 'takedown_pending' && $cnt > 0;
                                @endphp
                                <a href="{{ route('kecamatan.umkm.blasting.index', array_filter(['status' => $sKey === 'all' ? null : $sKey, 'q' => $filterSearch ?: null])) }}"
                                   class="btn btn-sm rounded-pill py-0 px-3 fw-semibold text-decoration-none"
                                   style="font-size:0.74rem;background:{{ $isCur ? ($isUrgent ? '#b91c1c' : '#0f5c4d') : ($isUrgent ? '#fef2f2' : '#f8fafc') }};color:{{ $isCur ? '#fff' : ($isUrgent ? '#b91c1c' : '#475569') }};border:1px solid {{ $isCur ? ($isUrgent ? '#b91c1c' : '#0f5c4d') : ($isUrgent ? '#fecaca' : '#e2e8f0') }};">
                                    {{ $sLabel }} <span class="ms-1 opacity-75">{{ $cnt }}</span>
                                </a>
                            @endforeach
                        </div>

                        <form action="{{ route('kecamatan.umkm.blasting.index') }}" method="GET" class="d-flex gap-1">
                            @if(($filterStatus ?? 'all') !== 'all')
                                <input type="hidden" name="status" value="{{ $filterStatus }}">
                            @endif
                            <input type="search" name="q" value="{{ $filterSearch ?? '' }}" class="form-control form-control-sm rounded-3" placeholder="Cari UMKM / desa..." style="max-width:190px;font-size:0.75rem;">
                            <button type="submit" class="btn btn-outline-secondary btn-sm rounded-3 py-0 px-2" title="Cari"><i class="fas fa-search"></i></button>
                        </form>
                    </div>
                </div>

                <div class="card-body p-3">
                    @forelse($campaigns as $camp)
                        @php
                            $caps = $camp->captions ?? [];
                            $cacheVer = $camp->updated_at?->timestamp ?? time();
                            $sqUrl = $camp->poster_square_path ? asset('storage/'.$camp->poster_square_path).'?v='.$cacheVer : null;
                            $vtUrl = $camp->poster_vertical_path ? asset('storage/'.$camp->poster_vertical_path).'?v='.$cacheVer : null;
                            $activeStyle = (string) ($caps['_poster_style'] ?? 'auto');
                            $activeEngine = (string) ($caps['_image_engine'] ?? '');
                            $engineBadge = match($activeEngine) {
                                'custom_upload' => ['Foto Custom / AI', '#ede9fe', '#5b21b6'],
                                'no_photo' => ['Belum Ada Foto', '#fef3c7', '#92400e'],
                                'original', 'local_enhanced' => ['Foto Asli Polos', '#e0f2fe', '#075985'],
                                default => null,
                            };
                            $hasManualPending = $camp->targets->contains(fn ($t) => $t->status === 'manual_takedown_required');
                            $statusBadge = match($camp->status) {
                                'published' => ['#dcfce7', '#166534', 'Tayang'],
                                'ready_manual' => ['#dbeafe', '#1e40af', 'Siap Posting (WA)'],
                                'scheduled' => ['#fef3c7', '#92400e', 'Dijadwalkan'],
                                'withdrawn' => $hasManualPending ? ['#fef2f2', '#991b1b', 'Perlu Hapus Manual'] : ['#f1f5f9', '#475569', 'Ditarik'],
                                'cancelled' => ['#f1f5f9', '#64748b', 'Dibatalkan'],
                                default => ['#f1f5f9', '#334155', 'Draf'],
                            };
                            // Deduplicate legacy "X — X" titles cleanly on display
                            $displayTitle = (string) $camp->title;
                            if (str_contains($displayTitle, ' — ')) {
                                [$tLeft, $tRight] = explode(' — ', $displayTitle, 2);
                                if (mb_strtolower(trim($tLeft)) === mb_strtolower(trim($tRight))) {
                                    $displayTitle = trim($tLeft);
                                }
                            }
                            // Human-readable AI source badge (never raw "template_fallback")
                            $rawAiSrc = (string) ($camp->ai_source ?? '');
                            $isAiCopy = str_starts_with($rawAiSrc, 'umkm_ai:');
                            $copyBadgeLabel = $isAiCopy
                                ? 'Teks AI ('.strtoupper(str_replace('umkm_ai:', '', $rawAiSrc)).')'
                                : 'Template Lokal';
                            $copyBadgeTitle = $isAiCopy
                                ? 'Caption dibuat otomatis oleh AI Promosi UMKM terisolasi'
                                : 'Caption dibuat dari template lokal anti-slop (AI nonaktif atau sedang limit)';
                            $targetsByPlatform = $camp->targets->keyBy('platform');
                        @endphp
                        <div class="border rounded-4 p-3 mb-3 bg-white" style="border-color:#e2e8f0;">
                            {{-- Card Header: Title + Status + Per-Platform Status Pills --}}
                            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                                <div>
                                    <div class="d-flex align-items-center gap-2 flex-wrap">
                                        <span class="fw-bold text-slate-900">{{ $displayTitle }}</span>
                                        <span class="badge" style="background:{{ $statusBadge[0] }};color:{{ $statusBadge[1] }};">{{ $statusBadge[2] }}</span>
                                        @if($engineBadge)
                                            <span class="badge" style="background:{{ $engineBadge[1] }};color:{{ $engineBadge[2] }};">{{ $engineBadge[0] }}</span>
                                        @endif
                                        <span class="badge bg-light text-slate-600 border" title="{{ $copyBadgeTitle }}">{{ $copyBadgeLabel }}</span>
                                        @if(($caps['_campaign_type'] ?? '') === 'weekly_compilation')
                                            <span class="badge" style="background:#ede9fe;color:#5b21b6;border:1px solid #ddd6fe;">Kompilasi 3 Desa</span>
                                        @endif
                                        @if($camp->umkm && $camp->umkm->status !== \App\Models\Umkm::STATUS_AKTIF)
                                            <span class="badge" style="background:#fef3c7;color:#92400e;border:1px solid #fde68a;" title="UMKM belum aktif di Etalase & Giliran Adil">UMKM Pending</span>
                                        @endif
                                        @if(!empty($caps['_owner_notified_at']))
                                            <span class="badge" style="background:#f0fdf4;color:#166534;border:1px solid #bbf7d0;" title="Pemilik UMKM sudah dikabari via WhatsApp">WA Pemilik ✓</span>
                                        @endif
                                        @if($camp->social_video_path)
                                            <span class="badge" style="background:#eef6f4;color:#0f5c4d;border:1px solid #cce3dd;">Video Siap</span>
                                        @endif
                                        @if(!empty($caps['_ai_media']))
                                            <span class="badge" style="background:#fffbeb;color:#92400e;border:1px solid #fde68a;" title="Aktifkan label Konten AI saat posting di IG/TikTok">Media AI</span>
                                        @endif
                                    </div>
                                    <div class="text-slate-500 small mt-1 d-flex flex-wrap align-items-center gap-2">
                                        <span>Desa {{ $camp->umkm?->desa ?? '-' }}</span>
                                        <span>· <i class="fas fa-eye me-1"></i>{{ $camp->view_clicks_count }} klik</span>
                                        <span>· <i class="fab fa-whatsapp me-1 text-success"></i>{{ $camp->wa_clicks_count }} klik beli</span>
                                        @if($camp->scheduled_at && $camp->status === 'scheduled')
                                            <span class="text-warning-emphasis fw-semibold">· <i class="far fa-clock me-1"></i>{{ $camp->scheduled_at->format('d M H:i') }}</span>
                                        @endif
                                        @if($camp->umkm?->slug)
                                            · <a href="{{ route('umkm.smart_link', ['slug' => $camp->umkm->slug, 'c' => $camp->id, 'src' => 'tiktok']) }}" target="_blank" class="text-decoration-none">Preview Landing</a>
                                        @endif
                                    </div>
                                </div>

                                {{-- Compact Action Toolbar --}}
                                <div class="d-flex flex-wrap gap-1 align-items-center">
                                    @if(! in_array($camp->status, ['withdrawn', 'cancelled'], true))
                                        @if(($caps['_campaign_type'] ?? '') === 'weekly_compilation')
                                            <form action="{{ route('kecamatan.umkm.blasting.regenerate', $camp->id) }}" method="POST" class="d-flex gap-1 align-items-center">
                                                @csrf
                                                <button type="submit" class="btn btn-outline-secondary btn-sm rounded-3" title="Regenerasi ulang 4 slide Kompilasi Mingguan"><i class="fas fa-sync-alt"></i></button>
                                            </form>
                                        @elseif($camp->umkm)
                                            <form action="{{ route('kecamatan.umkm.blasting.regenerate', $camp->id) }}" method="POST" class="d-flex gap-1 align-items-center">
                                                @csrf
                                                <button type="submit" class="btn btn-outline-secondary btn-sm rounded-3" title="Regenerasi ulang Caption AI"><i class="fas fa-sync-alt"></i></button>
                                            </form>
                                        @endif
                                        <div class="btn-group btn-group-sm" role="group" aria-label="Publikasi Meta">
                                            <form action="{{ route('kecamatan.umkm.blasting.publish-meta', $camp->id) }}" method="POST" onsubmit="return confirm('Publikasikan kampanye ini HANYA ke Facebook Page?')" class="d-inline">
                                                @csrf
                                                <input type="hidden" name="platform" value="facebook">
                                                <button type="submit" class="btn btn-outline-primary btn-sm rounded-start-3" style="font-size:0.74rem;" title="Posting hanya ke Facebook Page">
                                                    <i class="fab fa-facebook me-1"></i>FB
                                                </button>
                                            </form>
                                            <form action="{{ route('kecamatan.umkm.blasting.publish-meta', $camp->id) }}" method="POST" onsubmit="return confirm('Publikasikan kampanye ini HANYA ke Instagram?')" class="d-inline">
                                                @csrf
                                                <input type="hidden" name="platform" value="instagram">
                                                <button type="submit" class="btn btn-outline-danger btn-sm rounded-0" style="font-size:0.74rem;" title="Posting hanya ke Instagram">
                                                    <i class="fab fa-instagram me-1"></i>IG
                                                </button>
                                            </form>
                                            <form action="{{ route('kecamatan.umkm.blasting.publish-meta', $camp->id) }}" method="POST" onsubmit="return confirm('Publikasikan poster/video & caption ini ke target Facebook/Instagram yang dipilih?')" class="d-inline">
                                                @csrf
                                                <input type="hidden" name="platform" value="all">
                                                <button type="submit" class="btn btn-primary btn-sm rounded-end-3" style="font-size:0.74rem;" title="Posting ke target Facebook & Instagram">
                                                    FB+IG
                                                </button>
                                            </form>
                                        </div>
                                        <form action="{{ route('kecamatan.umkm.blasting.send-tiktok-inbox', $camp->id) }}" method="POST">
                                            @csrf
                                            <button type="submit" class="btn btn-dark btn-sm rounded-3" style="font-size:0.74rem;" title="Kirim poster 9:16 langsung ke Draf Kotak Masuk TikTok">
                                                <i class="fab fa-tiktok me-1"></i>TikTok
                                            </button>
                                        </form>
                                        <form action="{{ route('kecamatan.umkm.blasting.send-wa-pack', $camp->id) }}" method="POST">
                                            @csrf
                                            <button type="submit" class="btn btn-success btn-sm rounded-3" style="font-size:0.74rem;"><i class="fab fa-whatsapp me-1"></i>WA</button>
                                        </form>
                                    @endif
                                    @if(config('umkm_prompt.video_studio.enabled', true) && ! in_array($camp->status, ['withdrawn', 'cancelled'], true))
                                        @php
                                            $vsData = is_array($caps['_video_studio'] ?? null) ? $caps['_video_studio'] : [];
                                            $voSvc = app(\App\Services\UmkmVoiceOverService::class);
                                            $defTexts = $voSvc->buildDefaultOverlayTexts($camp);
                                            $vsPayload = [
                                                'title' => $displayTitle,
                                                'vo_url' => route('kecamatan.umkm.blasting.video-studio.vo-preview', $camp->id),
                                                'render_url' => route('kecamatan.umkm.blasting.video-studio.render', $camp->id),
                                                'status_url' => route('kecamatan.umkm.blasting.video-studio.status', $camp->id),
                                                'hook_text' => (string) ($vsData['hook_text'] ?? $defTexts['hook']),
                                                'info_text' => (string) ($vsData['info_text'] ?? $defTexts['info']),
                                                'cta_text' => (string) ($vsData['cta_text'] ?? $defTexts['cta']),
                                                'vo_script' => (string) ($vsData['vo_script'] ?? $voSvc->buildDefaultScript($camp, 10)),
                                                'vo_source' => (string) ($vsData['vo_source'] ?? 'gemini_tts'),
                                                'vo_style' => (string) ($vsData['vo_style'] ?? 'ceria_kuliner'),
                                                'text_style' => (string) ($vsData['text_style'] ?? 'besuk_emerald'),
                                                'render_status' => (string) ($vsData['render_status'] ?? 'idle'),
                                                'video_url' => $camp->social_video_path ? asset('storage/'.$camp->social_video_path).'?v='.$cacheVer : null,
                                                'raw_video_url' => ! empty($vsData['raw_video_path']) ? asset('storage/'.$vsData['raw_video_path']) : null,
                                                'vo_audio_url' => ! empty($vsData['vo_audio_path']) ? asset('storage/'.$vsData['vo_audio_path']) : null,
                                            ];
                                        @endphp
                                        <button type="button"
                                            class="btn btn-outline-success btn-sm rounded-3 fw-semibold js-open-video-studio"
                                            style="font-size:0.74rem;"
                                            data-studio="{{ json_encode($vsPayload, JSON_UNESCAPED_UNICODE) }}"
                                            title="Tambahkan Voice Over &amp; Teks Overlay Safe-Zone ke Video Promosi">
                                            <i class="fas fa-microphone-alt me-1"></i>VO &amp; Teks
                                        </button>
                                    @endif
                                    @if($camp->umkm && $camp->umkm->status !== \App\Models\Umkm::STATUS_AKTIF)
                                        <form action="{{ route('kecamatan.umkm.blasting.activate-umkm', $camp->id) }}" method="POST">
                                            @csrf
                                            <button type="submit" class="btn btn-warning btn-sm rounded-3 fw-semibold" style="font-size:0.74rem;" title="Verifikasi & aktifkan UMKM agar tampil di Etalase dan masuk Giliran Adil">
                                                <i class="fas fa-check-circle me-1"></i>Aktifkan UMKM
                                            </button>
                                        </form>
                                    @endif
                                    @if(! in_array($camp->status, ['published', 'withdrawn', 'cancelled'], true))
                                        <form action="{{ route('kecamatan.umkm.blasting.mark-published', $camp->id) }}" method="POST">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-primary btn-sm rounded-3" style="font-size:0.74rem;" title="Tandai kampanye sudah tayang manual">Tandai Tayang</button>
                                        </form>
                                    @endif
                                    @if(in_array($camp->status, ['published', 'partial', 'scheduled', 'ready_manual'], true))
                                        <button type="button"
                                            class="btn btn-outline-danger btn-sm rounded-3 fw-semibold js-open-withdraw-modal"
                                            style="font-size:0.74rem;"
                                            data-withdraw-url="{{ route('kecamatan.umkm.blasting.withdraw', $camp->id) }}"
                                            data-withdraw-title="{{ $displayTitle }}"
                                            data-has-product="{{ $camp->umkm_product_id ? '1' : '0' }}"
                                            title="Matikan Smart Link & tarik promosi dari media sosial">
                                            <i class="fas fa-ban me-1"></i>Tarik Promosi
                                        </button>
                                    @elseif($camp->status === 'withdrawn' && ! $hasManualPending)
                                        <form action="{{ route('kecamatan.umkm.blasting.destroy', $camp->id) }}" method="POST" onsubmit="return confirm('Hapus permanen riwayat kampanye ini beserta seluruh file posternya?')">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger btn-sm rounded-3 fw-semibold" style="font-size:0.74rem;" title="Hapus permanen riwayat & file poster">
                                                <i class="fas fa-trash me-1"></i>Hapus Riwayat &amp; File
                                            </button>
                                        </form>
                                    @elseif(! in_array($camp->status, ['withdrawn'], true))
                                        <form action="{{ route('kecamatan.umkm.blasting.destroy', $camp->id) }}" method="POST" onsubmit="return confirm('Hapus draf kampanye ini beserta posternya?')">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger btn-sm rounded-3" title="Hapus draf kampanye"><i class="fas fa-trash"></i></button>
                                        </form>
                                    @endif
                                </div>
                            </div>

                            {{-- Per-Platform Target Publish Status Strip --}}
                            @if($camp->targets->isNotEmpty())
                                <div class="d-flex flex-wrap gap-1 mb-3">
                                    @foreach([
                                        'facebook' => ['FB', 'fab fa-facebook'],
                                        'instagram' => ['IG', 'fab fa-instagram'],
                                        'tiktok' => ['TikTok', 'fab fa-tiktok'],
                                        'whatsapp_group' => ['WA', 'fab fa-whatsapp'],
                                    ] as $pKey => [$pShort, $pIcon])
                                        @php $t = $targetsByPlatform->get($pKey); @endphp
                                        @if($t)
                                            @php
                                                $tStyle = match($t->status) {
                                                    'published', 'sent' => ['#dcfce7', '#166534', 'Tayang'],
                                                    'failed' => ['#fef2f2', '#991b1b', 'Gagal'],
                                                    'inbox_sent', 'ready_manual' => ['#dbeafe', '#1e40af', 'Terkirim'],
                                                    'deleted_api' => ['#f1f5f9', '#475569', 'Dihapus API ✓'],
                                                    'deleted_manual' => ['#f1f5f9', '#475569', 'Dihapus Manual ✓'],
                                                    'manual_takedown_required' => ['#fef2f2', '#b91c1c', 'Perlu Hapus Manual'],
                                                    'cancelled' => ['#f8fafc', '#64748b', 'Dibatalkan'],
                                                    default => ['#f8fafc', '#64748b', 'Menunggu'],
                                                };
                                                $tTooltip = $t->error_message
                                                    ? $t->error_message
                                                    : ($t->published_at ? 'Terbit '.$t->published_at->format('d M Y H:i') : $tStyle[2]);
                                            @endphp
                                            @php
                                                $safeLink = ($t->permalink_url && str_starts_with(strtolower((string) $t->permalink_url), 'https://')) ? $t->permalink_url : null;
                                            @endphp
                                            @if($safeLink)
                                                <a href="{{ $safeLink }}" target="_blank" rel="noopener noreferrer"
                                                   class="badge text-decoration-none fw-semibold"
                                                   style="background:{{ $tStyle[0] }};color:{{ $tStyle[1] }};border:1px solid rgba(15,23,42,0.08);font-size:0.69rem;"
                                                   title="{{ $tTooltip }}">
                                                    <i class="{{ $pIcon }} me-1"></i>{{ $pShort }}: {{ $tStyle[2] }} <i class="fas fa-external-link-alt ms-1" style="font-size:0.6rem;"></i>
                                                </a>
                                            @else
                                                <span class="badge fw-semibold"
                                                      style="background:{{ $tStyle[0] }};color:{{ $tStyle[1] }};border:1px solid rgba(15,23,42,0.08);font-size:0.69rem;"
                                                      title="{{ $tTooltip }}">
                                                    <i class="{{ $pIcon }} me-1"></i>{{ $pShort }}: {{ $tStyle[2] }}
                                                </span>
                                            @endif
                                        @endif
                                    @endforeach
                                </div>
                            @endif

                            {{-- Panel Checklist Penarikan Promosi (hanya muncul bila ditarik / ada tugas manual) --}}
                            @if($camp->status === 'withdrawn' || $hasManualPending)
                                <div class="rounded-3 p-3 mb-3 border" style="background:{{ $hasManualPending ? '#fef2f2' : '#f8fafc' }};border-color:{{ $hasManualPending ? '#fecaca' : '#e2e8f0' }};">
                                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                        <div class="fw-bold small" style="color:{{ $hasManualPending ? '#991b1b' : '#334155' }};">
                                            <i class="fas {{ $hasManualPending ? 'fa-exclamation-triangle' : 'fa-check-circle text-success' }} me-1"></i>
                                            {{ $hasManualPending ? 'Checklist Penarikan Manual Diperlukan' : 'Penarikan Promosi Tuntas 100%' }}
                                        </div>
                                        <div class="text-slate-500" style="font-size:0.71rem;">
                                            @if($camp->withdrawn_at)
                                                Ditarik {{ $camp->withdrawn_at->format('d M Y H:i') }}
                                            @endif
                                            @if($camp->withdrawn_by)
                                                · oleh {{ $camp->withdrawn_by }}
                                            @endif
                                        </div>
                                    </div>
                                    @if($camp->withdrawn_reason)
                                        <div class="small text-slate-600 mb-2">Alasan: <strong>{{ $camp->withdrawn_reason }}</strong></div>
                                    @endif
                                    <div class="d-flex flex-column gap-1">
                                        <div class="d-flex justify-content-between align-items-center bg-white rounded-2 px-2 py-1 border small">
                                            <span><i class="fas fa-link me-1 text-slate-500"></i>Smart Link &amp; Tombol WA</span>
                                            <span class="badge bg-success-subtle text-success">Dimatikan ✓</span>
                                        </div>
                                        @foreach($camp->targets as $t)
                                            @php
                                                $tSafeUrl = ($t->permalink_url && str_starts_with(strtolower((string) $t->permalink_url), 'https://')) ? $t->permalink_url : null;
                                                if (! $tSafeUrl && $t->platform === 'instagram') {
                                                    $tSafeUrl = 'https://www.instagram.com/kecamatanbesukofficial/';
                                                } elseif (! $tSafeUrl && $t->platform === 'tiktok') {
                                                    $tSafeUrl = 'https://www.tiktok.com/@officialkecamatanbesuk';
                                                }
                                            @endphp
                                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 bg-white rounded-2 px-2 py-1 border small">
                                                <div>
                                                    <span class="fw-semibold text-uppercase">{{ $t->platform }}</span>
                                                    @if($t->error_message && $t->status === 'manual_takedown_required')
                                                        <span class="text-slate-500 ms-1" style="font-size:0.72rem;">— {{ \Illuminate\Support\Str::limit($t->error_message, 90) }}</span>
                                                    @endif
                                                </div>
                                                <div class="d-flex align-items-center gap-1">
                                                    @if($t->status === 'manual_takedown_required')
                                                        @if($tSafeUrl)
                                                            <a href="{{ $tSafeUrl }}" target="_blank" rel="noopener noreferrer" class="btn btn-outline-secondary btn-sm py-0 px-2 rounded-2" style="font-size:0.71rem;">
                                                                Buka Post <i class="fas fa-external-link-alt ms-1"></i>
                                                            </a>
                                                        @endif
                                                        <form action="{{ route('kecamatan.umkm.blasting.takedown.confirm', [$camp->id, $t->id]) }}" method="POST" class="d-inline">
                                                            @csrf
                                                            <button type="submit" class="btn btn-success btn-sm py-0 px-2 rounded-2 fw-semibold" style="font-size:0.71rem;">
                                                                Tandai Sudah Dihapus ✓
                                                            </button>
                                                        </form>
                                                    @elseif($t->status === 'deleted_api')
                                                        <span class="badge bg-success-subtle text-success">Dihapus Otomatis via API ✓</span>
                                                    @elseif($t->status === 'deleted_manual')
                                                        <span class="badge bg-success-subtle text-success">Sudah Dihapus Manual ✓</span>
                                                    @elseif($t->status === 'cancelled')
                                                        <span class="badge bg-light text-slate-600 border">Dibatalkan ✓</span>
                                                    @else
                                                        <span class="badge bg-light text-slate-600 border">{{ $t->status }}</span>
                                                    @endif
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endif

                            {{-- Card Body: Posters (with Lightbox) + Single-Row Caption Tabs (disembunyikan bila sudah ditarik) --}}
                            @if(! in_array($camp->status, ['withdrawn', 'cancelled'], true))
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <div class="row g-2 align-items-start">
                                        @if($sqUrl)
                                            <div class="col-7">
                                                <div class="border rounded-3 overflow-hidden bg-light">
                                                    <button type="button" class="btn p-0 border-0 w-100 d-block position-relative"
                                                            data-url="{{ $sqUrl }}"
                                                            data-title="{{ $displayTitle }} — Poster 1:1 (FB/IG)"
                                                            onclick="window.openPosterLightbox(this.dataset.url, this.dataset.title)"
                                                            title="Klik untuk perbesar pratinjau">
                                                        <img src="{{ $sqUrl }}" class="w-100 d-block" style="aspect-ratio:1/1;object-fit:contain;background:#f8fafc;" alt="Poster 1:1">
                                                    </button>
                                                    <div class="d-flex justify-content-between align-items-center px-2 py-1 border-top bg-white" style="font-size:0.69rem;">
                                                        <span class="fw-semibold text-slate-700">1:1 FB/IG</span>
                                                        <a href="{{ $sqUrl }}" download class="text-decoration-none fw-semibold" style="color:#0f5c4d;" title="Unduh Poster 1:1"><i class="fas fa-download"></i></a>
                                                    </div>
                                                </div>
                                            </div>
                                        @endif
                                        @if($vtUrl)
                                            <div class="col-5">
                                                <div class="border rounded-3 overflow-hidden bg-light">
                                                    <button type="button" class="btn p-0 border-0 w-100 d-block position-relative"
                                                            data-url="{{ $vtUrl }}"
                                                            data-title="{{ $displayTitle }} — Poster 9:16 (TikTok/Story)"
                                                            onclick="window.openPosterLightbox(this.dataset.url, this.dataset.title)"
                                                            title="Klik untuk perbesar pratinjau">
                                                        <img src="{{ $vtUrl }}" class="w-100 d-block" style="aspect-ratio:9/16;object-fit:contain;background:#f8fafc;" alt="Poster 9:16">
                                                    </button>
                                                    <div class="d-flex justify-content-between align-items-center px-2 py-1 border-top bg-white" style="font-size:0.69rem;">
                                                        <span class="fw-semibold text-slate-700">9:16</span>
                                                        <a href="{{ $vtUrl }}" download class="text-decoration-none fw-semibold" style="color:#0f5c4d;" title="Unduh Poster 9:16"><i class="fas fa-download"></i></a>
                                                    </div>
                                                </div>
                                            </div>
                                        @endif
                                    </div>
                                    @php
                                        $carouselRels = is_array($caps['_carousel_slides'] ?? null) ? $caps['_carousel_slides'] : [];
                                    @endphp
                                    @if(count($carouselRels) >= 2)
                                        <div class="mt-2 pt-2 border-top">
                                            <div class="d-flex justify-content-between align-items-center mb-1">
                                                <span class="fw-semibold text-slate-700" style="font-size:0.69rem;">
                                                    <i class="fas fa-images me-1" style="color:#0f5c4d;"></i>Carousel {{ count($carouselRels) }} Slide
                                                </span>
                                                <span class="text-slate-400" style="font-size:0.65rem;">IG &amp; TikTok</span>
                                            </div>
                                            @php $canCurateSlides = ($caps['_campaign_type'] ?? '') !== 'weekly_compilation' && ! in_array($camp->status, ['withdrawn', 'cancelled'], true); @endphp
                                            <div class="d-flex gap-2 overflow-auto pb-1">
                                                @foreach($carouselRels as $sIdx => $sRel)
                                                    @php $sUrl = asset('storage/'.$sRel).'?v='.$cacheVer; @endphp
                                                    <div class="border rounded-2 overflow-hidden flex-shrink-0 bg-white d-flex flex-column" style="width:74px;border-color:{{ $sIdx === 0 ? '#0f5c4d' : '#e2e8f0' }} !important;">
                                                        <button type="button" class="btn p-0 border-0 w-100 d-block"
                                                                style="background:#f8fafc;"
                                                                data-url="{{ $sUrl }}"
                                                                data-title="{{ $displayTitle }} — Slide {{ $sIdx + 1 }}/{{ count($carouselRels) }}"
                                                                onclick="window.openPosterLightbox(this.dataset.url, this.dataset.title)"
                                                                title="Klik perbesar Slide {{ $sIdx + 1 }}">
                                                            <img src="{{ $sUrl }}" class="w-100 d-block" style="aspect-ratio:1/1;object-fit:cover;" alt="Slide {{ $sIdx + 1 }}">
                                                        </button>
                                                        @if($canCurateSlides)
                                                            <div class="d-flex align-items-center justify-content-between px-1 py-1 border-top" style="font-size:0.62rem;gap:2px;">
                                                                @if($sIdx === 0)
                                                                    <span class="fw-bold text-truncate" style="color:#0f5c4d;" title="Foto Utama (FB &amp; Etalase)">★ Utama</span>
                                                                @else
                                                                    <form action="{{ route('kecamatan.umkm.blasting.slides.primary', [$camp->id, $sIdx]) }}" method="POST" class="m-0">
                                                                        @csrf
                                                                        <button type="submit" class="btn btn-link p-0 text-decoration-none fw-semibold" style="font-size:0.62rem;color:#0f5c4d;" title="Jadikan Foto Utama (FB, Slide #1 &amp; Etalase)">★ Utama</button>
                                                                    </form>
                                                                @endif
                                                                <form action="{{ route('kecamatan.umkm.blasting.slides.remove', [$camp->id, $sIdx]) }}" method="POST" class="m-0" onsubmit="return confirm('Hapus foto ini dari rangkaian slide?')">
                                                                    @csrf @method('DELETE')
                                                                    <button type="submit" class="btn btn-link p-0 text-danger text-decoration-none fw-bold" style="font-size:0.65rem;line-height:1;" title="Hapus foto ini">✕</button>
                                                                </form>
                                                            </div>
                                                        @endif
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endif
                                </div>
                                <div class="col-md-8">
                                    <form action="{{ route('kecamatan.umkm.blasting.update', $camp->id) }}" method="POST">
                                        @csrf @method('PUT')
                                        <ul class="nav nav-tabs nav-tabs-sm mb-2 small flex-nowrap overflow-auto" role="tablist" style="white-space:nowrap;">
                                            <li class="nav-item"><button class="nav-link active py-1 px-2" data-bs-toggle="tab" data-bs-target="#tab-fb-{{ $camp->id }}" type="button">Facebook</button></li>
                                            <li class="nav-item"><button class="nav-link py-1 px-2" data-bs-toggle="tab" data-bs-target="#tab-ig-{{ $camp->id }}" type="button">Instagram</button></li>
                                            <li class="nav-item"><button class="nav-link py-1 px-2" data-bs-toggle="tab" data-bs-target="#tab-tt-{{ $camp->id }}" type="button">TikTok</button></li>
                                            @if(!empty($promptStudio['enabled']))
                                                <li class="nav-item"><button class="nav-link py-1 px-2" data-bs-toggle="tab" data-bs-target="#tab-prompt-{{ $camp->id }}" type="button"><i class="fas fa-sliders-h me-1"></i>Prompt AI</button></li>
                                            @endif
                                        </ul>
                                        <div class="tab-content">
                                            <div class="tab-pane fade show active" id="tab-fb-{{ $camp->id }}">
                                                <textarea name="caption_facebook" rows="4" class="form-control form-control-sm small">{{ $caps['facebook'] ?? '' }}</textarea>
                                            </div>
                                            <div class="tab-pane fade" id="tab-ig-{{ $camp->id }}">
                                                <textarea name="caption_instagram" rows="4" class="form-control form-control-sm small">{{ $caps['instagram'] ?? '' }}</textarea>
                                            </div>
                                            <div class="tab-pane fade" id="tab-tt-{{ $camp->id }}">
                                                <textarea name="caption_tiktok" rows="2" class="form-control form-control-sm small mb-2">{{ $caps['tiktok'] ?? '' }}</textarea>
                                                <textarea name="tiktok_video_script" rows="3" class="form-control form-control-sm small" placeholder="Skrip video 15 detik...">{{ $camp->tiktok_video_script }}</textarea>
                                            </div>
                                            @if(!empty($promptStudio['enabled']))
                                                @php
                                                    $promptHistory = array_slice(is_array($caps['_media_prompts'] ?? null) ? $caps['_media_prompts'] : [], 0, 3);
                                                @endphp
                                                <div class="tab-pane fade" id="tab-prompt-{{ $camp->id }}">
                                                    <div class="p-3 rounded-3 border" style="background:#f8fafc;border-color:#e2e8f0;">
                                                        <div class="small fw-semibold text-slate-900 mb-1">Alur 3 Langkah (Gratis di Aplikasi AI Luar)</div>
                                                        <ol class="small text-slate-600 ps-3 mb-2" style="line-height:1.5;">
                                                            <li>Buat &amp; salin prompt produk (foto atau video).</li>
                                                            <li>Tempel di Dreamina, Kling, Google Flow, atau Gemini beserta foto acuan.</li>
                                                            <li>Unggah hasil MP4/gambar di panel bawah untuk diposting.</li>
                                                        </ol>
                                                        <button type="button" class="btn btn-sm fw-semibold rounded-3 text-white"
                                                                style="background:#0f5c4d;"
                                                                data-campaign-id="{{ $camp->id }}"
                                                                data-umkm-id="{{ $camp->umkm_id }}"
                                                                data-product-id="{{ $camp->umkm_product_id }}"
                                                                data-title="{{ $displayTitle }}"
                                                                data-attach-url="{{ route('kecamatan.umkm.blasting.attach-media', $camp->id) }}"
                                                                onclick="window.openPromptStudio({ campaignId: Number(this.dataset.campaignId), umkmId: this.dataset.umkmId, productId: this.dataset.productId ? Number(this.dataset.productId) : null, title: this.dataset.title, attachUrl: this.dataset.attachUrl })">
                                                            <i class="fas fa-sliders-h me-1"></i> Buka Prompt Studio untuk Kampanye Ini
                                                        </button>
                                                        @if(!empty($promptHistory))
                                                            <div class="mt-3 pt-2 border-top">
                                                                <div class="fw-semibold text-slate-700 mb-2" style="font-size:0.74rem;">Riwayat prompt terakhir</div>
                                                                @foreach($promptHistory as $pIdx => $ph)
                                                                    @php $phId = "ph-{$camp->id}-{$pIdx}"; @endphp
                                                                    <div class="bg-white border rounded-3 p-2 mb-2" style="border-color:#e2e8f0;">
                                                                        <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                                                                            <span class="fw-semibold text-slate-800" style="font-size:0.73rem;">
                                                                                {{ $ph['engine_label'] ?? $ph['engine'] ?? 'Prompt' }} · {{ ($ph['media_type'] ?? 'video') === 'video' ? 'Video' : 'Foto' }} {{ $ph['aspect_ratio'] ?? '' }}
                                                                            </span>
                                                                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2 rounded-2"
                                                                                    style="font-size:0.7rem;"
                                                                                    data-copy-target="{{ $phId }}"
                                                                                    data-orig-label="Salin"
                                                                                    onclick="window.copyPromptQuick(this)">Salin</button>
                                                                        </div>
                                                                        <div id="{{ $phId }}" class="text-slate-600" style="font-family:ui-monospace,SFMono-Regular,Consolas,monospace;font-size:0.7rem;display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden;white-space:pre-wrap;">{{ $ph['prompt'] ?? '' }}</div>
                                                                    </div>
                                                                @endforeach
                                                            </div>
                                                        @endif
                                                    </div>
                                                </div>
                                            @endif
                                        </div>

                                        {{-- Quick Schedule + Save --}}
                                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2">
                                            <div class="d-flex flex-wrap align-items-center gap-1">
                                                <input type="datetime-local" id="sched-{{ $camp->id }}" name="scheduled_at" value="{{ $camp->scheduled_at?->format('Y-m-d\TH:i') }}" class="form-control form-control-sm" style="max-width:190px;font-size:0.74rem;">
                                                <button type="button" class="btn btn-light border btn-sm py-0 px-2 rounded-2" style="font-size:0.69rem;" onclick="window.setQuickSchedule('sched-{{ $camp->id }}', 0, 17, 0)">Hari ini 17:00</button>
                                                <button type="button" class="btn btn-light border btn-sm py-0 px-2 rounded-2" style="font-size:0.69rem;" onclick="window.setQuickSchedule('sched-{{ $camp->id }}', 1, 8, 0)">Besok 08:00</button>
                                                <button type="button" class="btn btn-light border btn-sm py-0 px-2 rounded-2" style="font-size:0.69rem;" onclick="window.setQuickSchedule('sched-{{ $camp->id }}', 1, 12, 0)">Besok 12:00</button>
                                            </div>
                                            <button type="submit" class="btn btn-sm btn-outline-secondary rounded-3 px-3 fw-semibold" style="font-size:0.74rem;">Simpan Caption/Jadwal</button>
                                        </div>
                                    </form>
                                    @if(!empty($promptStudio['enabled']))
                                        <details class="border rounded-3 mt-2" style="border-color:#e2e8f0;background:#f8fafc;">
                                            <summary class="px-3 py-2 small fw-semibold text-slate-700" style="cursor:pointer;">
                                                Unggah Hasil Video/Foto dari Aplikasi AI
                                            </summary>
                                            <form action="{{ route('kecamatan.umkm.blasting.attach-media', $camp->id) }}" method="POST" enctype="multipart/form-data" class="px-3 pb-3 pt-2 border-top bg-white rounded-bottom-3">
                                                @csrf
                                                <div class="row g-2 align-items-end">
                                                    <div class="col-md-5">
                                                        <label class="form-label mb-1 fw-semibold text-slate-600" style="font-size:0.71rem;">Video (MP4/MOV, maks. 20 MB)</label>
                                                        <input type="file" name="social_video" accept="video/mp4,video/quicktime" class="form-control form-control-sm"
                                                               onchange="if(this.files[0] && this.files[0].size > 20*1024*1024){ alert('Ukuran video maksimal 20 MB.'); this.value=''; }">
                                                    </div>
                                                    <div class="col-md-4">
                                                        <label class="form-label mb-1 fw-semibold text-slate-600" style="font-size:0.71rem;">Atau Foto Poster</label>
                                                        <input type="file" name="poster_image" accept="image/jpeg,image/png,image/webp" class="form-control form-control-sm">
                                                    </div>
                                                    <div class="col-md-3">
                                                        <label class="form-label mb-1 fw-semibold text-slate-600" style="font-size:0.71rem;">Slot</label>
                                                        <select name="poster_slot" class="form-select form-select-sm">
                                                            <option value="square">1:1 FB/IG</option>
                                                            <option value="vertical">9:16 TikTok</option>
                                                        </select>
                                                    </div>
                                                </div>
                                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2">
                                                    <div class="form-check mb-0">
                                                        <input class="form-check-input" type="checkbox" name="ai_generated" value="1" id="aiMedia_{{ $camp->id }}" checked>
                                                        <label class="form-check-label text-slate-600" for="aiMedia_{{ $camp->id }}" style="font-size:0.72rem;">Tandai media dibuat dengan AI</label>
                                                    </div>
                                                    <button type="submit" class="btn btn-sm text-white fw-semibold rounded-3 px-3" style="background:#0f5c4d;">
                                                        <i class="fas fa-upload me-1"></i> Simpan Hasil AI
                                                    </button>
                                                </div>
                                            </form>
                                        </details>
                                    @endif
                                </div>
                            </div>
                            @endif
                        </div>
                    @empty
                        <div class="text-center py-5 text-slate-500">
                            <i class="fas fa-bullhorn fa-2x mb-2 opacity-50"></i>
                            <p class="small mb-2">
                                @if(!empty($filterSearch) || ($filterStatus ?? 'all') !== 'all')
                                    Tidak ada kampanye yang cocok dengan filter saat ini.
                                @else
                                    Belum ada kampanye blasting UMKM.
                                @endif
                            </p>
                            @if(!empty($filterSearch) || ($filterStatus ?? 'all') !== 'all')
                                <a href="{{ route('kecamatan.umkm.blasting.index') }}" class="btn btn-outline-secondary btn-sm rounded-3">Reset Filter</a>
                            @else
                                <p class="small text-slate-400">Klik <strong>Auto-Buat Draf (Giliran Adil)</strong> di kanan atas untuk langsung membuat poster 1:1 / 9:16 dan caption siap tayang.</p>
                            @endif
                        </div>
                    @endforelse
                </div>
                @if($campaigns->hasPages())
                    <div class="card-footer bg-white">{{ $campaigns->links() }}</div>
                @endif
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
window.openPosterLightbox = function (url, title) {
    const modalEl = document.getElementById('posterLightboxModal');
    if (!modalEl) return;
    document.getElementById('posterLightboxTitle').textContent = title || 'Pratinjau Poster';
    document.getElementById('posterLightboxImg').src = url;
    document.getElementById('posterLightboxDownload').href = url;
    bootstrap.Modal.getOrCreateInstance(modalEl).show();
};

window.setQuickSchedule = function (inputId, addDays, hour, minute) {
    const input = document.getElementById(inputId);
    if (!input) return;
    const d = new Date();
    d.setDate(d.getDate() + addDays);
    d.setHours(hour, minute, 0, 0);
    const pad = (n) => String(n).padStart(2, '0');
    input.value = d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes());
    input.focus();
};

document.querySelectorAll('.btn-test-social').forEach(btn => {
    btn.addEventListener('click', async () => {
        const url = btn.dataset.url;
        const platform = btn.dataset.platform;
        const origHtml = btn.innerHTML;
        const alertBox = document.getElementById('socialTestAlert');
        const extInput = document.querySelector(`input[name="accounts[${platform}][external_account_id]"]`);
        const tokenInput = document.querySelector(`input[name="accounts[${platform}][access_token]"]`);
        const auditSelect = document.querySelector(`select[name="accounts[${platform}][audit_status]"]`);

        const payload = {};
        if (extInput && extInput.value.trim() !== '') {
            payload.external_account_id = extInput.value.trim();
        }
        if (tokenInput && tokenInput.value.trim() !== '') {
            payload.access_token = tokenInput.value.trim();
        }
        if (auditSelect && auditSelect.value) {
            payload.audit_status = auditSelect.value;
        }

        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Menguji...';

        try {
            const resp = await fetch(url, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}',
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify(payload),
            });
            const data = await resp.json();
            alertBox.className = 'alert small rounded-3 py-2 px-3 mb-3 ' + (data.success ? 'alert-success' : 'alert-warning');
            alertBox.textContent = '[' + platform.toUpperCase() + '] ' + (data.message || (data.success ? 'Koneksi OK.' : 'Koneksi gagal.'));
            if (data.health) {
                const cardBadge = document.querySelector(`[data-card-badge="${platform}"]`);
                if (cardBadge) {
                    cardBadge.textContent = data.health.label;
                    cardBadge.style.background = data.health.bg;
                    cardBadge.style.color = data.health.color;
                    cardBadge.dataset.hasWarn = data.health.warn ? '1' : '0';
                }
                const cardMeta = document.querySelector(`[data-card-meta="${platform}"]`);
                if (cardMeta) {
                    cardMeta.innerHTML = '';
                    if (data.health.warn) {
                        const span = document.createElement('span');
                        span.className = 'text-danger fw-semibold';
                        span.innerHTML = '<i class="fas fa-exclamation-circle me-1"></i>';
                        span.appendChild(document.createTextNode(data.health.warn));
                        cardMeta.appendChild(span);
                    } else if (data.health.meta_note) {
                        cardMeta.textContent = data.health.meta_note;
                    }
                }
                const topBadge = document.querySelector(`[data-top-badge="${platform}"]`);
                const topBadgeText = document.querySelector(`[data-top-badge-text="${platform}"]`);
                if (topBadge && topBadgeText) {
                    topBadge.style.background = data.health.bg;
                    topBadge.style.color = data.health.color;
                    const prefix = platform === 'facebook' ? 'FB' : (platform === 'instagram' ? 'IG' : 'TikTok');
                    topBadgeText.textContent = prefix + ': ' + (data.health.top_label || data.health.label);
                }
                const warnBanner = document.getElementById('topTokenWarningBadge');
                if (warnBanner) {
                    const anyWarn = Array.from(document.querySelectorAll('[data-card-badge]')).some(el => el.dataset.hasWarn === '1');
                    warnBanner.classList.toggle('d-none', !anyWarn);
                }
            }
            alertBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        } catch (err) {
            alertBox.className = 'alert alert-danger small rounded-3 py-2 px-3 mb-3';
            alertBox.textContent = '[' + platform.toUpperCase() + '] Gagal menghubungi server.';
            alertBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        } finally {
            btn.disabled = false;
            btn.innerHTML = origHtml;
        }
    });
});
</script>
@endpush
@endsection

@section('modal')
{{-- Poster Lightbox Modal --}}
<div class="modal fade" id="posterLightboxModal" tabindex="-1" aria-labelledby="posterLightboxTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header py-2 px-3 border-bottom">
                <h6 class="modal-title fw-bold small text-slate-900" id="posterLightboxTitle">Pratinjau Poster</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body p-3 text-center" style="background:#f8fafc;">
                <img id="posterLightboxImg" src="" alt="Pratinjau poster ukuran penuh" class="img-fluid rounded-3 border" style="max-height:75vh;object-fit:contain;background:#fff;">
            </div>
            <div class="modal-footer py-2 px-3 border-top">
                <a id="posterLightboxDownload" href="#" download class="btn btn-sm text-white fw-semibold rounded-3 px-3" style="background:#0f5c4d;">
                    <i class="fas fa-download me-1"></i> Unduh Poster
                </a>
                <button type="button" class="btn btn-sm btn-outline-secondary rounded-3" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

@if(!empty($promptStudio['enabled']))
    @include('kecamatan.layanan.umkm.partials.prompt-studio')
@endif

@if(config('umkm_prompt.video_studio.enabled', true))
    @include('kecamatan.layanan.umkm.partials.video-studio-modal')
@endif

{{-- Modal Penarikan / Takedown Promosi --}}
<div class="modal fade" id="withdrawCampaignModal" tabindex="-1" aria-labelledby="withdrawCampaignTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="withdrawCampaignForm" method="POST" action="#" class="modal-content rounded-4 border-0 shadow">
            @csrf
            <div class="modal-header py-3 px-4 border-bottom">
                <div>
                    <h6 class="modal-title fw-bold text-slate-900 mb-0" id="withdrawCampaignTitle">Tarik / Cabut Promosi Medsos</h6>
                    <div class="text-slate-500 small" id="withdrawCampaignSubtitle">-</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body p-4">
                <div class="alert alert-warning py-2 px-3 small rounded-3 mb-3">
                    <strong>Efek instan (&lt; 1 detik):</strong> Tautan Smart Link &amp; tombol pesan WhatsApp langsung dimatikan. Postingan Facebook (&amp; Instagram bila token berizin) akan dicoba hapus otomatis via API; TikTok / IG fallback masuk daftar hapus manual.
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold small text-slate-700">Alasan Penarikan</label>
                    <select name="reason_preset" class="form-select form-select-sm rounded-3 mb-2">
                        @foreach(\App\Services\UmkmTakedownService::REASON_PRESETS as $rKey => $rLabel)
                            <option value="{{ $rKey }}">{{ $rLabel }}</option>
                        @endforeach
                        <option value="custom">Alasan lainnya (tulis di bawah)</option>
                    </select>
                    <input type="text" name="reason_note" maxlength="200" class="form-control form-control-sm rounded-3" placeholder="Catatan tambahan (opsional)...">
                </div>

                <div class="d-flex flex-column gap-2 small">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="attempt_api_delete" value="1" id="wdApiDelete" checked>
                        <label class="form-check-label text-slate-700" for="wdApiDelete">Coba hapus otomatis postingan Facebook &amp; Instagram via API</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="opt_out_umkm" value="1" id="wdOptOut">
                        <label class="form-check-label text-slate-700" for="wdOptOut">Sekalian nonaktifkan izin promosi medsos UMKM ini (keluar dari Giliran Adil)</label>
                    </div>
                    <div class="form-check" id="wdProductWrap">
                        <input class="form-check-input" type="checkbox" name="deactivate_product" value="1" id="wdDeactivateProduct">
                        <label class="form-check-label text-slate-700" for="wdDeactivateProduct">Sekalian tandai produk terkait sebagai <strong>Stok Habis</strong></label>
                    </div>
                </div>
            </div>
            <div class="modal-footer py-2 px-4 border-top">
                <button type="button" class="btn btn-outline-secondary btn-sm rounded-3" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-danger btn-sm fw-semibold rounded-3 px-3">
                    <i class="fas fa-ban me-1"></i>Jalankan Penarikan Sekarang
                </button>
            </div>
        </form>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const modalEl = document.getElementById('withdrawCampaignModal');
    if (!modalEl) return;
    const formEl = document.getElementById('withdrawCampaignForm');
    const subEl = document.getElementById('withdrawCampaignSubtitle');
    const prodWrap = document.getElementById('wdProductWrap');
    document.querySelectorAll('.js-open-withdraw-modal').forEach(function (btn) {
        btn.addEventListener('click', function () {
            formEl.setAttribute('action', btn.getAttribute('data-withdraw-url') || '#');
            subEl.textContent = btn.getAttribute('data-withdraw-title') || '';
            if (prodWrap) {
                prodWrap.style.display = btn.getAttribute('data-has-product') === '1' ? '' : 'none';
            }
            const bsModal = bootstrap.Modal.getOrCreateInstance(modalEl);
            bsModal.show();
        });
    });
});
</script>
@endsection

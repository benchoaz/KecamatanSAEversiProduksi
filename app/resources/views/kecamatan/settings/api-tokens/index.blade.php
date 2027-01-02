@extends('layouts.kecamatan')

@section('title', 'Pusat Berbagi Data & Integrasi')

@section('content')
    <style>
        .bsk-hub {
            --bsk-bg: #ffffff;
            --bsk-surface: #f8fafc;
            --bsk-ink: #0f172a;
            --bsk-muted: #475569;
            --bsk-subtle: #64748b;
            --bsk-border: #e2e8f0;
            --bsk-accent: #1d4ed8;
            --bsk-accent-hover: #1e40af;
            --bsk-accent-soft: #eff6ff;
            --bsk-success-ink: #15803d;
            --bsk-success-bg: #f0fdf4;
            --bsk-success-border: #bbf7d0;
            --bsk-warn-ink: #b45309;
            --bsk-warn-bg: #fffbeb;
            --bsk-warn-border: #fde68a;
            --bsk-danger-ink: #b91c1c;
            --bsk-danger-bg: #fef2f2;
            --bsk-danger-border: #fecaca;
            color: var(--bsk-ink);
        }

        .bsk-hub .bsk-tabular {
            font-variant-numeric: tabular-nums;
        }

        .bsk-hub .bsk-mono {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 0.8125rem;
        }

        .bsk-hub .bsk-btn-primary {
            background-color: var(--bsk-accent);
            border: 1px solid var(--bsk-accent);
            color: #ffffff;
            font-weight: 500;
            font-size: 0.875rem;
            padding: 0.5rem 1rem;
            border-radius: 8px;
            transition: background-color 0.15s ease, border-color 0.15s ease;
        }

        .bsk-hub .bsk-btn-primary:hover,
        .bsk-hub .bsk-btn-primary:focus-visible {
            background-color: var(--bsk-accent-hover);
            border-color: var(--bsk-accent-hover);
            color: #ffffff;
            outline: 2px solid rgba(29, 78, 216, 0.25);
            outline-offset: 2px;
        }

        .bsk-hub .bsk-btn-ghost {
            background-color: #ffffff;
            border: 1px solid var(--bsk-border);
            color: var(--bsk-ink);
            font-weight: 500;
            font-size: 0.8125rem;
            padding: 0.375rem 0.75rem;
            border-radius: 6px;
            transition: background-color 0.15s ease, border-color 0.15s ease;
        }

        .bsk-hub .bsk-btn-ghost:hover,
        .bsk-hub .bsk-btn-ghost:focus-visible {
            background-color: var(--bsk-surface);
            border-color: #cbd5e1;
            color: var(--bsk-ink);
        }

        .bsk-hub .bsk-metrics {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 1rem;
            margin-bottom: 1.5rem;
        }

        @media (max-width: 767.98px) {
            .bsk-hub .bsk-metrics {
                grid-template-columns: 1fr;
            }
        }

        .bsk-hub .bsk-metric-card {
            background: var(--bsk-surface);
            border: 1px solid var(--bsk-border);
            border-radius: 10px;
            padding: 1rem 1.25rem;
        }

        .bsk-hub .bsk-metric-label {
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--bsk-subtle);
            margin-bottom: 0.25rem;
        }

        .bsk-hub .bsk-metric-value {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--bsk-ink);
            line-height: 1.2;
        }

        .bsk-hub .bsk-tabs {
            border-bottom: 1px solid var(--bsk-border);
            gap: 0.25rem;
            margin-bottom: 1.5rem;
        }

        .bsk-hub .bsk-tabs .nav-link {
            border: none;
            border-bottom: 2px solid transparent;
            background: transparent;
            color: var(--bsk-muted);
            font-weight: 500;
            font-size: 0.875rem;
            padding: 0.65rem 1rem;
            border-radius: 0;
            margin-bottom: -1px;
        }

        .bsk-hub .bsk-tabs .nav-link:hover {
            color: var(--bsk-ink);
            border-bottom-color: #cbd5e1;
        }

        .bsk-hub .bsk-tabs .nav-link.active {
            color: var(--bsk-accent);
            border-bottom-color: var(--bsk-accent);
            font-weight: 600;
            background: transparent;
        }

        .bsk-hub .bsk-panel {
            background: var(--bsk-bg);
            border: 1px solid var(--bsk-border);
            border-radius: 10px;
            overflow: hidden;
        }

        .bsk-hub .bsk-table thead th {
            background: var(--bsk-surface) !important;
            color: var(--bsk-muted) !important;
            font-size: 0.72rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            border-bottom: 1px solid var(--bsk-border) !important;
            padding: 0.75rem 1rem;
            white-space: nowrap;
        }

        .bsk-hub .bsk-table tbody td {
            padding: 0.875rem 1rem;
            border-bottom: 1px solid var(--bsk-border);
            vertical-align: middle;
            font-size: 0.875rem;
        }

        .bsk-hub .bsk-table tbody tr:last-child td {
            border-bottom: none;
        }

        .bsk-hub .bsk-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            font-size: 0.75rem;
            font-weight: 600;
            padding: 0.2rem 0.55rem;
            border-radius: 6px;
            border: 1px solid transparent;
            white-space: nowrap;
        }

        .bsk-hub .bsk-pill-success {
            color: var(--bsk-success-ink);
            background: var(--bsk-success-bg);
            border-color: var(--bsk-success-border);
        }

        .bsk-hub .bsk-pill-warn {
            color: var(--bsk-warn-ink);
            background: var(--bsk-warn-bg);
            border-color: var(--bsk-warn-border);
        }

        .bsk-hub .bsk-pill-danger {
            color: var(--bsk-danger-ink);
            background: var(--bsk-danger-bg);
            border-color: var(--bsk-danger-border);
        }

        .bsk-hub .bsk-pill-neutral {
            color: var(--bsk-muted);
            background: var(--bsk-surface);
            border-color: var(--bsk-border);
        }

        .bsk-hub .bsk-pill-accent {
            color: var(--bsk-accent);
            background: var(--bsk-accent-soft);
            border-color: #bfdbfe;
        }

        .bsk-hub .bsk-scope-tag {
            display: inline-block;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 0.72rem;
            color: var(--bsk-muted);
            background: var(--bsk-surface);
            border: 1px solid var(--bsk-border);
            border-radius: 4px;
            padding: 0.12rem 0.45rem;
            margin: 0.1rem 0.2rem 0.1rem 0;
        }

        .bsk-hub .bsk-catalog-row {
            padding: 1.125rem 1.25rem;
            border-bottom: 1px solid var(--bsk-border);
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: flex-start;
            gap: 1rem;
        }

        .bsk-hub .bsk-catalog-row:last-child {
            border-bottom: none;
        }

        .bsk-hub .bsk-code-block {
            background: #0f172a;
            color: #e2e8f0;
            border-radius: 8px;
            padding: 0.875rem 1rem;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 0.8rem;
            overflow-x: auto;
            margin: 0;
        }

        .bsk-hub .bsk-alert-flat {
            border-radius: 8px;
            padding: 0.875rem 1rem;
            font-size: 0.875rem;
            display: flex;
            align-items: flex-start;
            gap: 0.75rem;
            margin-bottom: 1.25rem;
        }
    </style>

    <div class="container-fluid py-4 bsk-hub">

        {{-- Page Header --}}
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
            <div>
                <h4 class="mb-1 fw-bold" style="color: var(--bsk-ink); letter-spacing: -0.01em;">
                    Pusat Berbagi Data &amp; Integrasi
                </h4>
                <p class="mb-0" style="color: var(--bsk-muted); font-size: 0.9rem;">
                    Kelola kunci akses aplikasi mitra (Website Desa, Portal Kabupaten, Bot WhatsApp, n8n) secara terukur dan aman.
                </p>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <a href="{{ route('docs.api') }}" target="_blank" rel="noopener noreferrer" class="btn bsk-btn-ghost py-2 px-3">
                    <i class="fas fa-book me-1"></i>Dokumentasi API
                </a>
                <a href="{{ route('kecamatan.settings.api-tokens.create') }}" class="btn bsk-btn-primary">
                    <i class="fas fa-plus me-2"></i>Tambah Kunci Akses
                </a>
            </div>
        </div>

        {{-- Flash Messages --}}
        @if(session('success'))
            <div class="bsk-alert-flat" role="alert"
                style="background: var(--bsk-success-bg); border: 1px solid var(--bsk-success-border); color: var(--bsk-success-ink);">
                <i class="fas fa-check-circle mt-1"></i>
                <div class="flex-grow-1">{{ session('success') }}</div>
            </div>
        @endif

        @if(session('error'))
            <div class="bsk-alert-flat" role="alert"
                style="background: var(--bsk-danger-bg); border: 1px solid var(--bsk-danger-border); color: var(--bsk-danger-ink);">
                <i class="fas fa-exclamation-circle mt-1"></i>
                <div class="flex-grow-1">{{ session('error') }}</div>
            </div>
        @endif

        {{-- Show-once Webhook Signing Secret --}}
        @if(session('webhook_secret'))
            <div class="bsk-panel p-3 mb-4" style="border-color: #bbf7d0; background: #f0fdf4;">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <div class="small fw-semibold" style="color: #15803d;">
                        <i class="fas fa-lock me-1"></i>Signing Secret HMAC-SHA256 untuk "{{ session('webhook_name') }}" (Tampil Sekali)
                    </div>
                    <button type="button" class="btn bsk-btn-ghost py-1 px-2"
                        onclick="bskCopyText(@js(session('webhook_secret')), this)">
                        <i class="fas fa-copy me-1"></i>Salin Secret
                    </button>
                </div>
                <code class="bsk-mono d-block p-2 rounded text-break"
                    style="background: #0f172a; color: #f8fafc;">{{ session('webhook_secret') }}</code>
                <div class="small mt-2" style="color: var(--bsk-muted);">
                    Gunakan secret ini untuk memverifikasi header <code class="bsk-mono">X-BesukSAE-Signature</code> di sisi aplikasi penerima.
                </div>
            </div>
        @endif

        {{-- Summary Metrics Strip --}}
        <div class="bsk-metrics">
            <div class="bsk-metric-card">
                <div class="bsk-metric-label">Kunci Akses Aktif</div>
                <div class="bsk-metric-value bsk-tabular">{{ $stats['active_tokens'] }}</div>
            </div>
            <div class="bsk-metric-card">
                <div class="bsk-metric-label">Webhook Aktif</div>
                <div class="bsk-metric-value bsk-tabular">{{ $stats['active_webhooks'] }}</div>
            </div>
            <div class="bsk-metric-card">
                <div class="bsk-metric-label">Permintaan 24 Jam Terakhir</div>
                <div class="bsk-metric-value bsk-tabular">{{ $stats['requests_last_24h'] }}</div>
            </div>
        </div>

        @php $tab = $activeTab ?? 'keys'; @endphp

        {{-- Underline Navigation Tabs --}}
        <ul class="nav bsk-tabs" id="integrationTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link {{ $tab === 'keys' ? 'active' : '' }}" id="tab-keys-btn" data-bs-toggle="tab" data-bs-target="#tab-keys"
                    type="button" role="tab" aria-controls="tab-keys" aria-selected="{{ $tab === 'keys' ? 'true' : 'false' }}">
                    <i class="fas fa-key me-2"></i>Kunci Akses (API Key)
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link {{ $tab === 'catalog' ? 'active' : '' }}" id="tab-catalog-btn" data-bs-toggle="tab" data-bs-target="#tab-catalog"
                    type="button" role="tab" aria-controls="tab-catalog" aria-selected="{{ $tab === 'catalog' ? 'true' : 'false' }}">
                    <i class="fas fa-database me-2"></i>Katalog Data
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link {{ $tab === 'webhooks' ? 'active' : '' }}" id="tab-webhooks-btn" data-bs-toggle="tab" data-bs-target="#tab-webhooks"
                    type="button" role="tab" aria-controls="tab-webhooks" aria-selected="{{ $tab === 'webhooks' ? 'true' : 'false' }}">
                    <i class="fas fa-bolt me-2"></i>Kirim Otomatis (Webhook)
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link {{ $tab === 'logs' ? 'active' : '' }}" id="tab-guide-btn" data-bs-toggle="tab" data-bs-target="#tab-guide"
                    type="button" role="tab" aria-controls="tab-guide" aria-selected="{{ $tab === 'logs' ? 'true' : 'false' }}">
                    <i class="fas fa-history me-2"></i>Riwayat Akses &amp; Panduan
                </button>
            </li>
        </ul>

        <div class="tab-content" id="integrationTabsContent">

            {{-- TAB 1: KUNCI AKSES (API KEY) --}}
            <div class="tab-pane fade {{ $tab === 'keys' ? 'show active' : '' }}" id="tab-keys" role="tabpanel" aria-labelledby="tab-keys-btn">
                <div class="bsk-panel">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 bsk-table">
                            <thead>
                                <tr>
                                    <th class="ps-4">Aplikasi Mitra</th>
                                    <th>Identifikasi Kunci</th>
                                    <th>Izin Akses</th>
                                    <th>Pemakaian Terakhir</th>
                                    <th>Batas &amp; Masa Berlaku</th>
                                    <th>Status</th>
                                    <th class="text-end pe-4">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($tokens as $token)
                                    <tr>
                                        <td class="ps-4">
                                            <div class="fw-semibold" style="color: var(--bsk-ink);">{{ $token->name }}</div>
                                            @if($token->description)
                                                <div class="small" style="color: var(--bsk-muted);">{{ $token->description }}</div>
                                            @endif
                                            <div class="small bsk-tabular" style="color: var(--bsk-subtle);">
                                                Oleh {{ $token->user->nama_lengkap ?? 'Admin' }} &middot; {{ $token->created_at->format('d M Y H:i') }}
                                            </div>
                                        </td>
                                        <td>
                                            <span class="bsk-mono px-2 py-1 rounded"
                                                style="background: var(--bsk-surface); border: 1px solid var(--bsk-border); color: var(--bsk-ink);">
                                                {{ $token->maskedToken() }}
                                            </span>
                                        </td>
                                        <td style="max-width: 240px;">
                                            @if($token->abilities && count($token->abilities) > 0)
                                                @foreach(array_slice($token->abilities, 0, 3) as $ability)
                                                    <span class="bsk-scope-tag">{{ $ability }}</span>
                                                @endforeach
                                                @if(count($token->abilities) > 3)
                                                    <span class="bsk-scope-tag">+{{ count($token->abilities) - 3 }} lainnya</span>
                                                @endif
                                            @else
                                                <span class="bsk-pill bsk-pill-warn">Akses Penuh (Legacy)</span>
                                            @endif
                                        </td>
                                        <td class="bsk-tabular">
                                            @if($token->last_used_at)
                                                <span class="small fw-medium" style="color: var(--bsk-success-ink);">
                                                    {{ $token->last_used_at->diffForHumans() }}
                                                </span>
                                            @else
                                                <span class="small" style="color: var(--bsk-subtle);">Belum pernah</span>
                                            @endif
                                        </td>
                                        <td class="bsk-tabular">
                                            <div class="small" style="color: var(--bsk-ink);">
                                                {{ $token->rate_limit_per_minute ?? 60 }} req/menit
                                            </div>
                                            <div class="small" style="color: var(--bsk-subtle);">
                                                @if($token->expires_at)
                                                    Sampai {{ $token->expires_at->format('d M Y H:i') }}
                                                @else
                                                    Tanpa batas waktu
                                                @endif
                                            </div>
                                        </td>
                                        <td>
                                            @if($token->isRevoked())
                                                <span class="bsk-pill bsk-pill-danger">
                                                    <i class="fas fa-ban"></i>Dicabut
                                                </span>
                                            @elseif($token->isExpired())
                                                <span class="bsk-pill bsk-pill-warn">
                                                    <i class="fas fa-clock"></i>Kedaluwarsa
                                                </span>
                                            @else
                                                <span class="bsk-pill bsk-pill-success">
                                                    <i class="fas fa-check-circle"></i>Aktif
                                                </span>
                                            @endif
                                        </td>
                                        <td class="text-end pe-4">
                                            <div class="d-inline-flex gap-1">
                                                <a href="{{ route('kecamatan.settings.api-tokens.show', $token) }}"
                                                    class="btn bsk-btn-ghost" title="Lihat Detail">
                                                    <i class="fas fa-eye"></i>
                                                </a>

                                                @if($token->isValid())
                                                    <form action="{{ route('kecamatan.settings.api-tokens.rotate', $token) }}"
                                                        method="POST" class="d-inline"
                                                        onsubmit="return confirm('Putar kunci akses ini? Kunci baru akan dibuat dan kunci lama tetap aktif selama 24 jam masa transisi.')">
                                                        @csrf
                                                        <button type="submit" class="btn bsk-btn-ghost" title="Putar Kunci (Transisi 24 Jam)">
                                                            <i class="fas fa-sync-alt"></i>
                                                        </button>
                                                    </form>

                                                    <form action="{{ route('kecamatan.settings.api-tokens.revoke', $token) }}"
                                                        method="POST" class="d-inline"
                                                        onsubmit="return confirm('Cabut kunci akses ini sekarang? Aplikasi mitra yang memakainya akan langsung terputus.')">
                                                        @csrf
                                                        @method('PUT')
                                                        <button type="submit" class="btn bsk-btn-ghost"
                                                            style="color: var(--bsk-warn-ink);" title="Cabut Kunci">
                                                            <i class="fas fa-ban"></i>
                                                        </button>
                                                    </form>
                                                @endif

                                                <form action="{{ route('kecamatan.settings.api-tokens.destroy', $token) }}"
                                                    method="POST" class="d-inline"
                                                    onsubmit="return confirm('Hapus catatan kunci akses ini secara permanen?')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn bsk-btn-ghost"
                                                        style="color: var(--bsk-danger-ink);" title="Hapus Permanen">
                                                        <i class="fas fa-trash-alt"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="text-center py-5">
                                            <div class="mb-2" style="color: var(--bsk-subtle);">
                                                <i class="fas fa-key fa-2x"></i>
                                            </div>
                                            <div class="fw-semibold mb-1" style="color: var(--bsk-ink);">
                                                Belum ada kunci akses aplikasi mitra
                                            </div>
                                            <p class="small mb-3" style="color: var(--bsk-muted);">
                                                Buat kunci akses pertama dengan memilih preset peran agar integrasi berjalan aman.
                                            </p>
                                            <a href="{{ route('kecamatan.settings.api-tokens.create') }}" class="btn bsk-btn-primary">
                                                <i class="fas fa-plus me-2"></i>Buat Kunci Pertama
                                            </a>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                @if($tokens->hasPages())
                    <div class="mt-3">
                        {{ $tokens->links() }}
                    </div>
                @endif
            </div>

            {{-- TAB 2: KATALOG DATA --}}
            <div class="tab-pane fade {{ $tab === 'catalog' ? 'show active' : '' }}" id="tab-catalog" role="tabpanel" aria-labelledby="tab-catalog-btn">
                <div class="bsk-panel">
                    @foreach($catalog as $item)
                        <div class="bsk-catalog-row">
                            <div style="flex: 1 1 420px;">
                                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                    <span class="fw-semibold" style="color: var(--bsk-ink);">{{ $item['name'] }}</span>
                                    @if($item['access'] === 'public')
                                        <span class="bsk-pill bsk-pill-success">Publik</span>
                                    @else
                                        <span class="bsk-pill bsk-pill-accent">Butuh Kunci ({{ $item['scope'] }})</span>
                                    @endif

                                    @if($item['status'] === 'phase2')
                                        <span class="bsk-pill bsk-pill-neutral">Rencana Tahap 2</span>
                                    @else
                                        <span class="bsk-pill bsk-pill-neutral">{{ $item['method'] }} JSON</span>
                                    @endif
                                </div>
                                <p class="small mb-2" style="color: var(--bsk-muted);">{{ $item['description'] }}</p>
                                <div class="d-flex flex-wrap align-items-center gap-3 small">
                                    <code class="bsk-mono px-2 py-1 rounded"
                                        style="background: var(--bsk-surface); border: 1px solid var(--bsk-border); color: var(--bsk-ink);">
                                        {{ $item['endpoint'] }}
                                    </code>
                                    <span style="color: var(--bsk-subtle);">
                                        <i class="fas fa-shield-alt me-1"></i>{{ $item['privacy_note'] }}
                                    </span>
                                </div>
                            </div>
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <button type="button" class="btn bsk-btn-ghost"
                                    onclick="bskCopyText(@js($item['endpoint']), this)">
                                    <i class="fas fa-copy me-1"></i>Salin URL
                                </button>
                                @if(!empty($item['embed_code']))
                                    <button type="button" class="btn bsk-btn-ghost"
                                        onclick="bskCopyText(@js($item['embed_code']), this)"
                                        title="Salin kode iframe untuk Website Desa">
                                        <i class="fas fa-window-maximize me-1"></i>Salin Embed
                                    </button>
                                @endif
                                @if(!empty($item['rss_url']))
                                    <button type="button" class="btn bsk-btn-ghost"
                                        onclick="bskCopyText(@js($item['rss_url']), this)">
                                        <i class="fas fa-rss me-1"></i>RSS
                                    </button>
                                @endif
                                <button type="button" class="btn bsk-btn-ghost"
                                    onclick="bskOpenSampleModal(@js($item['name']), @js($item['endpoint']), @js($item['sample_json']))">
                                    <i class="fas fa-code me-1"></i>Contoh JSON
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- TAB 3: KIRIM OTOMATIS (WEBHOOK) --}}
            <div class="tab-pane fade {{ $tab === 'webhooks' ? 'show active' : '' }}" id="tab-webhooks" role="tabpanel" aria-labelledby="tab-webhooks-btn">
                <div class="row g-3">
                    <div class="col-lg-5">
                        <div class="bsk-panel p-4">
                            <h6 class="fw-semibold mb-1">Tambah Tujuan Webhook</h6>
                            <p class="small mb-3" style="color: var(--bsk-muted);">
                                {{ appProfile()->app_name ?: 'Aplikasi' }} akan mengirim HTTP POST bertanda tangan <code class="bsk-mono">HMAC-SHA256</code> secara otomatis saat kejadian terpilih berlangsung.
                            </p>

                            <form action="{{ route('kecamatan.settings.webhooks.store') }}" method="POST">
                                @csrf
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold">Nama Aplikasi Penerima <span class="text-danger">*</span></label>
                                    <input type="text" name="name" class="form-control form-control-sm @error('name') is-invalid @enderror"
                                        value="{{ old('name') }}" placeholder="Contoh: Website Desa {{ appProfile()->sampleDesaNames(1)[0] ?? 'Sukamaju' }}" required>
                                    @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>

                                <div class="mb-3">
                                    <label class="form-label small fw-semibold">URL Tujuan (HTTPS) <span class="text-danger">*</span></label>
                                    <input type="url" name="url" class="form-control form-control-sm bsk-mono @error('url') is-invalid @enderror"
                                        value="{{ old('url') }}" placeholder="https://desa.example.id/api/webhook" required>
                                    @error('url') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    <div class="form-text">Alamat lokal/privat otomatis ditolak demi keamanan server.</div>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label small fw-semibold">Kejadian yang Dikirim <span class="text-danger">*</span></label>
                                    <div class="p-2 rounded" style="background: var(--bsk-surface); border: 1px solid var(--bsk-border);">
                                        @foreach($webhookEvents as $eventKey => $eventDesc)
                                            <div class="form-check mb-1">
                                                <input class="form-check-input" type="checkbox" name="events[]"
                                                    value="{{ $eventKey }}" id="wh_ev_{{ str_replace('.', '_', $eventKey) }}"
                                                    @checked(in_array($eventKey, old('events', ['berita.published'])))>
                                                <label class="form-check-label small" for="wh_ev_{{ str_replace('.', '_', $eventKey) }}">
                                                    <span class="bsk-mono fw-semibold">{{ $eventKey }}</span>
                                                    <span class="d-block" style="color: var(--bsk-muted); font-size: 0.76rem;">{{ $eventDesc }}</span>
                                                </label>
                                            </div>
                                        @endforeach
                                    </div>
                                    @error('events') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                                </div>

                                <button type="submit" class="btn bsk-btn-primary w-100">
                                    <i class="fas fa-plus me-1"></i>Simpan Tujuan Webhook
                                </button>
                            </form>
                        </div>
                    </div>

                    <div class="col-lg-7">
                        <div class="bsk-panel">
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0 bsk-table">
                                    <thead>
                                        <tr>
                                            <th class="ps-4">Tujuan &amp; Kejadian</th>
                                            <th>Pengiriman Terakhir</th>
                                            <th>Status</th>
                                            <th class="text-end pe-4">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($webhooks as $wh)
                                            <tr>
                                                <td class="ps-4">
                                                    <div class="fw-semibold">{{ $wh->name }}</div>
                                                    <div class="bsk-mono small text-break" style="color: var(--bsk-subtle);">{{ $wh->url }}</div>
                                                    <div class="mt-1">
                                                        @foreach(($wh->events ?? []) as $ev)
                                                            <span class="bsk-scope-tag">{{ $ev }}</span>
                                                        @endforeach
                                                    </div>
                                                </td>
                                                <td class="bsk-tabular small">
                                                    @if($wh->last_triggered_at)
                                                        <div>
                                                            @if($wh->last_status_code && $wh->last_status_code >= 200 && $wh->last_status_code < 300)
                                                                <span class="bsk-pill bsk-pill-success">HTTP {{ $wh->last_status_code }}</span>
                                                            @else
                                                                <span class="bsk-pill bsk-pill-danger">{{ $wh->last_status_code ? 'HTTP '.$wh->last_status_code : 'Gagal' }}</span>
                                                            @endif
                                                        </div>
                                                        <div style="color: var(--bsk-subtle);">{{ $wh->last_triggered_at->diffForHumans() }}</div>
                                                    @else
                                                        <span style="color: var(--bsk-subtle);">Belum pernah</span>
                                                    @endif
                                                </td>
                                                <td>
                                                    @if($wh->is_active)
                                                        <span class="bsk-pill bsk-pill-success">Aktif</span>
                                                    @else
                                                        <span class="bsk-pill bsk-pill-warn">Dijeda</span>
                                                    @endif
                                                </td>
                                                <td class="text-end pe-4">
                                                    <div class="d-inline-flex gap-1">
                                                        <form action="{{ route('kecamatan.settings.webhooks.test', $wh) }}" method="POST" class="d-inline">
                                                            @csrf
                                                            <button type="submit" class="btn bsk-btn-ghost" title="Kirim Tes Ping">
                                                                <i class="fas fa-paper-plane"></i>
                                                            </button>
                                                        </form>
                                                        <form action="{{ route('kecamatan.settings.webhooks.toggle', $wh) }}" method="POST" class="d-inline">
                                                            @csrf
                                                            @method('PATCH')
                                                            <button type="submit" class="btn bsk-btn-ghost" title="{{ $wh->is_active ? 'Jeda' : 'Aktifkan' }}">
                                                                <i class="fas {{ $wh->is_active ? 'fa-pause' : 'fa-play' }}"></i>
                                                            </button>
                                                        </form>
                                                        <form action="{{ route('kecamatan.settings.webhooks.destroy', $wh) }}" method="POST" class="d-inline"
                                                            onsubmit="return confirm('Hapus tujuan webhook ini?')">
                                                            @csrf
                                                            @method('DELETE')
                                                            <button type="submit" class="btn bsk-btn-ghost" style="color: var(--bsk-danger-ink);" title="Hapus">
                                                                <i class="fas fa-trash-alt"></i>
                                                            </button>
                                                        </form>
                                                    </div>
                                                </td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="4" class="text-center py-5">
                                                    <div class="fw-semibold mb-1">Belum ada tujuan webhook</div>
                                                    <div class="small" style="color: var(--bsk-muted);">
                                                        Tambahkan URL aplikasi penerima di formulir sebelah kiri untuk mengaktifkan notifikasi otomatis.
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- TAB 4: RIWAYAT AKSES & PANDUAN --}}
            <div class="tab-pane fade {{ $tab === 'logs' ? 'show active' : '' }}" id="tab-guide" role="tabpanel" aria-labelledby="tab-guide-btn">
                <div class="bsk-panel mb-4">
                    <div class="px-4 py-3 border-bottom d-flex justify-content-between align-items-center"
                        style="background: var(--bsk-surface); border-color: var(--bsk-border) !important;">
                        <h6 class="mb-0 fw-semibold">Riwayat Akses API Mitra (50 Terbaru, Retensi 30 Hari)</h6>
                        <span class="small bsk-tabular" style="color: var(--bsk-subtle);">{{ $accessLogs->count() }} catatan</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 bsk-table">
                            <thead>
                                <tr>
                                    <th class="ps-4">Waktu</th>
                                    <th>Aplikasi Mitra</th>
                                    <th>Endpoint</th>
                                    <th>Status</th>
                                    <th>Latensi</th>
                                    <th class="pe-4">Alamat IP</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($accessLogs as $log)
                                    <tr class="bsk-tabular">
                                        <td class="ps-4 small" style="color: var(--bsk-muted);">
                                            {{ $log->created_at?->format('d M Y H:i:s') }}
                                        </td>
                                        <td class="small fw-medium">
                                            {{ $log->apiToken?->name ?? 'Token Dihapus / Legacy' }}
                                        </td>
                                        <td>
                                            <span class="bsk-scope-tag">{{ $log->method }}</span>
                                            <code class="bsk-mono small">{{ $log->endpoint }}</code>
                                        </td>
                                        <td>
                                            @if($log->status_code >= 200 && $log->status_code < 300)
                                                <span class="bsk-pill bsk-pill-success">{{ $log->status_code }}</span>
                                            @elseif($log->status_code >= 400 && $log->status_code < 500)
                                                <span class="bsk-pill bsk-pill-warn">{{ $log->status_code }}</span>
                                            @else
                                                <span class="bsk-pill bsk-pill-danger">{{ $log->status_code }}</span>
                                            @endif
                                        </td>
                                        <td class="small" style="color: var(--bsk-muted);">{{ $log->duration_ms }} ms</td>
                                        <td class="pe-4 bsk-mono small" style="color: var(--bsk-subtle);">{{ $log->ip_address }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="text-center py-4 small" style="color: var(--bsk-muted);">
                                            Belum ada catatan permintaan API menggunakan kunci akses database.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="row g-3">
                    <div class="col-lg-7">
                        <div class="bsk-panel p-4 h-100">
                            <h6 class="fw-semibold mb-1">Cara Menghubungkan Aplikasi Eksternal</h6>
                            <p class="small mb-3" style="color: var(--bsk-muted);">
                                {{ appProfile()->app_name ?: 'Aplikasi' }} menyediakan kontrak JSON baku. Aplikasi mitra (Website Desa, Portal Kabupaten, atau n8n) cukup mengirim kunci akses di header HTTP berikut:
                            </p>

                            <div class="mb-3">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <span class="small fw-semibold" style="color: var(--bsk-muted);">Contoh Permintaan (cURL)</span>
                                    <button type="button" class="btn bsk-btn-ghost py-1 px-2"
                                        onclick="bskCopyText(@js('curl -H "Authorization: Bearer bsk_live_KUNCI_ANDA" '.$baseUrl.'/api/v1/external/umkm/search?q=semua'), this)">
                                        <i class="fas fa-copy me-1"></i>Salin
                                    </button>
                                </div>
                                <pre class="bsk-code-block">curl -H "Authorization: Bearer bsk_live_KUNCI_ANDA" \
  {{ $baseUrl }}/api/v1/external/umkm/search?q=semua</pre>
                            </div>

                            <div>
                                <div class="small fw-semibold mb-1" style="color: var(--bsk-muted);">Header Alternatif (jika proxy menghapus Authorization)</div>
                                <pre class="bsk-code-block">X-API-TOKEN: bsk_live_KUNCI_ANDA</pre>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-5">
                        <div class="bsk-panel p-4 h-100">
                            <h6 class="fw-semibold mb-3">Standar Keamanan Kunci Akses</h6>
                            <ul class="small mb-0 ps-3" style="color: var(--bsk-muted); line-height: 1.7;">
                                <li class="mb-2">
                                    <strong style="color: var(--bsk-ink);">Hash SHA-256 Satu Arah:</strong> Kunci asli tidak pernah disimpan di database. Hanya prefix identifikasi (<code class="bsk-mono">bsk_live_...</code>) yang ditampilkan di daftar.
                                </li>
                                <li class="mb-2">
                                    <strong style="color: var(--bsk-ink);">Tampil Sekali:</strong> Salin kunci segera setelah dibuat. Jika hilang, gunakan tombol <strong>Putar Kunci</strong> untuk membuat kunci baru dengan masa transisi 24 jam.
                                </li>
                                <li class="mb-2">
                                    <strong style="color: var(--bsk-ink);">Izin Spesifik (Least Privilege):</strong> Setiap kunci wajib dibatasi pada modul yang dibutuhkan saja.
                                </li>
                                <li>
                                    <strong style="color: var(--bsk-ink);">Batas Permintaan Otomatis:</strong> Setiap kunci memiliki batas permintaan per menit untuk menjaga stabilitas server kecamatan.
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>

    @push('scripts')
        <script>
            function bskCopyText(text, btn) {
                const onCopied = () => {
                    if (btn) {
                        const original = btn.innerHTML;
                        btn.innerHTML = '<i class="fas fa-check me-1"></i>Disalin';
                        setTimeout(() => { btn.innerHTML = original; }, 2000);
                    }
                    bskShowToast('Berhasil disalin ke clipboard');
                };

                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(text).then(onCopied).catch(() => {
                        bskFallbackCopy(text);
                        onCopied();
                    });
                } else {
                    bskFallbackCopy(text);
                    onCopied();
                }
            }

            function bskFallbackCopy(text) {
                const ta = document.createElement('textarea');
                ta.value = text;
                ta.style.position = 'fixed';
                ta.style.opacity = '0';
                document.body.appendChild(ta);
                ta.select();
                document.execCommand('copy');
                ta.remove();
            }

            function bskOpenSampleModal(title, url, jsonString) {
                document.getElementById('sampleModalTitle').textContent = title;
                document.getElementById('sampleModalUrl').textContent = url;
                document.getElementById('sampleModalBody').textContent = jsonString;
                const modal = new bootstrap.Modal(document.getElementById('sampleJsonModal'));
                modal.show();
            }

            function bskShowToast(message) {
                const toast = document.createElement('div');
                toast.className = 'position-fixed bottom-0 end-0 m-4 px-3 py-2 rounded shadow-sm';
                toast.style.cssText = 'z-index:9999; background:#0f172a; color:#ffffff; font-size:0.85rem;';
                toast.innerHTML = '<i class="fas fa-check me-2" style="color:#4ade80;"></i>' + message;
                document.body.appendChild(toast);
                setTimeout(() => toast.remove(), 2400);
            }
        </script>
    @endpush
@endsection

@section('modal')
    {{-- Sample JSON Modal --}}
    <div class="modal fade" id="sampleJsonModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                <div class="modal-header border-bottom py-3">
                    <div>
                        <h6 class="modal-title fw-bold mb-0" id="sampleModalTitle">Contoh Respons JSON</h6>
                        <small class="font-monospace text-muted" id="sampleModalUrl"></small>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body p-3">
                    <pre id="sampleModalBody" class="mb-0 p-3 rounded"
                        style="background: #0f172a; color: #e2e8f0; font-size: 0.8rem; max-height: 360px; overflow: auto;"></pre>
                </div>
                <div class="modal-footer border-top py-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>
@endsection

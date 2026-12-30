@extends('layouts.kecamatan')

@section('title', 'Observability & Audit Hukum AI Asisten Manager')

@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600&display=swap" rel="stylesheet">
<style>
    .tm-scope {
        --tm-bg: #f8fafc;
        --tm-surface: #ffffff;
        --tm-subtle: #f1f5f9;
        --tm-ink: #0f172a;
        --tm-ink-2: #334155;
        --tm-muted: #475569;
        --tm-border: #e2e8f0;
        --tm-border-strong: #cbd5e1;
        --tm-accent: #0f5c4d;
        --tm-accent-hover: #0b473b;
        --tm-ok-ink: #166534;
        --tm-ok-bg: #f0fdf4;
        --tm-ok-border: #bbf7d0;
        --tm-warn-ink: #9a3412;
        --tm-warn-bg: #fff7ed;
        --tm-warn-border: #fed7aa;
        --tm-err-ink: #991b1b;
        --tm-err-bg: #fef2f2;
        --tm-err-border: #fecaca;
        color: var(--tm-ink);
    }

    .tm-mono {
        font-family: 'IBM Plex Mono', ui-monospace, SFMono-Regular, Menlo, monospace;
        font-variant-numeric: tabular-nums;
    }

    .tm-header {
        border-bottom: 1px solid var(--tm-border);
        padding-bottom: 1rem;
        margin-bottom: 1.25rem;
    }

    .tm-title {
        font-size: 1.4rem;
        font-weight: 700;
        letter-spacing: -0.02em;
        color: var(--tm-ink);
        margin: 0 0 0.25rem;
    }

    .tm-sub {
        font-size: 0.84rem;
        color: var(--tm-muted);
        margin: 0;
    }

    .tm-ledger {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        border: 1px solid var(--tm-border);
        border-radius: 10px;
        overflow: hidden;
        background: var(--tm-surface);
        margin-bottom: 1.25rem;
    }

    @media (max-width: 991.98px) {
        .tm-ledger { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }

    @media (max-width: 575.98px) {
        .tm-ledger { grid-template-columns: minmax(0, 1fr); }
    }

    .tm-ledger-cell {
        padding: 0.95rem 1.05rem;
        border-right: 1px solid var(--tm-border);
        border-bottom: 1px solid var(--tm-border);
    }

    .tm-ledger-cell:last-child { border-right: 0; }
    @media (min-width: 992px) { .tm-ledger-cell { border-bottom: 0; } }

    .tm-ledger-k {
        font-size: 0.69rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: var(--tm-muted);
        margin-bottom: 0.3rem;
    }

    .tm-ledger-v {
        font-size: 1.38rem;
        font-weight: 700;
        color: var(--tm-ink);
        line-height: 1.2;
    }

    .tm-ledger-note {
        font-size: 0.74rem;
        color: var(--tm-muted);
        margin-top: 0.25rem;
    }

    .tm-module-strip {
        display: grid;
        grid-template-columns: repeat(5, minmax(0, 1fr));
        border: 1px solid var(--tm-border);
        border-radius: 10px;
        overflow: hidden;
        background: var(--tm-surface);
        margin-bottom: 1.25rem;
    }

    @media (max-width: 1199.98px) {
        .tm-module-strip { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    }

    @media (max-width: 575.98px) {
        .tm-module-strip { grid-template-columns: minmax(0, 1fr); }
    }

    .tm-module-cell {
        padding: 0.85rem 1rem;
        border-right: 1px solid var(--tm-border);
        border-bottom: 1px solid var(--tm-border);
    }

    .tm-module-cell:last-child { border-right: 0; }
    @media (min-width: 1200px) { .tm-module-cell { border-bottom: 0; } }

    .tm-module-title {
        font-size: 0.72rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: var(--tm-accent);
        margin-bottom: 0.4rem;
    }

    .tm-module-row {
        display: flex;
        justify-content: space-between;
        align-items: baseline;
        font-size: 0.78rem;
        color: var(--tm-ink-2);
        padding: 0.14rem 0;
    }

    .tm-card {
        background: var(--tm-surface);
        border: 1px solid var(--tm-border);
        border-radius: 10px;
        overflow: hidden;
        margin-bottom: 1.25rem;
    }

    .tm-card-head {
        padding: 0.88rem 1.1rem;
        border-bottom: 1px solid var(--tm-border);
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 0.75rem;
        background: var(--tm-surface);
    }

    .tm-card-title {
        font-size: 0.92rem;
        font-weight: 700;
        margin: 0;
        color: var(--tm-ink);
    }

    .tm-card-meta {
        font-size: 0.75rem;
        color: var(--tm-muted);
    }

    .tm-card-body { padding: 1rem 1.1rem; }

    .tm-filter-bar {
        background: var(--tm-surface);
        border: 1px solid var(--tm-border);
        border-radius: 10px;
        padding: 0.85rem 1rem;
        margin-bottom: 1.25rem;
    }

    .tm-label {
        display: block;
        font-size: 0.72rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: var(--tm-muted);
        margin-bottom: 0.25rem;
    }

    .tm-select {
        width: 100%;
        background: var(--tm-surface);
        border: 1px solid var(--tm-border-strong);
        border-radius: 6px;
        color: var(--tm-ink);
        font-size: 0.82rem;
        padding: 0.44rem 0.65rem;
    }

    .tm-select:focus {
        outline: none;
        border-color: var(--tm-accent);
        box-shadow: 0 0 0 3px rgba(15, 92, 77, 0.14);
    }

    .tm-btn-primary {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        background: var(--tm-accent);
        color: #ffffff;
        border: 1px solid var(--tm-accent);
        border-radius: 6px;
        padding: 0.46rem 0.88rem;
        font-size: 0.8rem;
        font-weight: 600;
        cursor: pointer;
        text-decoration: none;
    }

    .tm-btn-primary:hover {
        background: var(--tm-accent-hover);
        border-color: var(--tm-accent-hover);
        color: #ffffff;
    }

    .tm-btn-primary:focus-visible,
    .tm-btn-secondary:focus-visible {
        outline: 2px solid var(--tm-accent);
        outline-offset: 2px;
    }

    .tm-btn-secondary {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        background: var(--tm-surface);
        color: var(--tm-ink);
        border: 1px solid var(--tm-border-strong);
        border-radius: 6px;
        padding: 0.44rem 0.82rem;
        font-size: 0.79rem;
        font-weight: 600;
        cursor: pointer;
        text-decoration: none;
    }

    .tm-btn-secondary:hover {
        background: var(--tm-bg);
        border-color: var(--tm-ink-2);
        color: var(--tm-ink);
    }

    .tm-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.8rem;
    }

    .tm-table th {
        background: var(--tm-bg);
        color: var(--tm-muted);
        font-size: 0.69rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        padding: 0.62rem 0.85rem;
        border-bottom: 1px solid var(--tm-border);
        text-align: left;
        white-space: nowrap;
    }

    .tm-table td {
        padding: 0.68rem 0.85rem;
        border-bottom: 1px solid var(--tm-border);
        color: var(--tm-ink-2);
        vertical-align: top;
    }

    .tm-table tbody tr:hover td {
        background: var(--tm-bg);
    }

    .tm-table tr:last-child td { border-bottom: 0; }

    .tm-pill {
        display: inline-flex;
        align-items: center;
        font-size: 0.68rem;
        font-weight: 700;
        letter-spacing: 0.03em;
        padding: 0.16rem 0.48rem;
        border-radius: 4px;
        border: 1px solid var(--tm-border);
        background: var(--tm-subtle);
        color: var(--tm-ink-2);
        text-transform: uppercase;
        white-space: nowrap;
    }

    .tm-pill.is-ok {
        background: var(--tm-ok-bg);
        border-color: var(--tm-ok-border);
        color: var(--tm-ok-ink);
    }

    .tm-pill.is-warn {
        background: var(--tm-warn-bg);
        border-color: var(--tm-warn-border);
        color: var(--tm-warn-ink);
    }

    .tm-pill.is-err {
        background: var(--tm-err-bg);
        border-color: var(--tm-err-border);
        color: var(--tm-err-ink);
    }

    .tm-progress-track {
        width: 72px;
        height: 6px;
        background: var(--tm-subtle);
        border-radius: 3px;
        overflow: hidden;
        display: inline-block;
        vertical-align: middle;
        margin-right: 0.45rem;
        border: 1px solid var(--tm-border);
    }

    .tm-progress-fill {
        height: 100%;
        background: var(--tm-accent);
    }

    .tm-empty {
        padding: 1.5rem 1rem;
        text-align: center;
        color: var(--tm-muted);
        font-size: 0.82rem;
    }

    .tm-pager {
        padding: 0.75rem 1rem;
        border-top: 1px solid var(--tm-border);
        background: var(--tm-bg);
    }
</style>
@endpush

@section('content')
@php
    $p = $metrics['pelayanan'];
    $g = $metrics['pengaduan'];
    $u = $metrics['umkm'];
    $h = $metrics['humas'];
    $t = $metrics['trantibum'];
    $d = $metrics['decisions'];
    $s = $metrics['security'];
    $ratio = $d['total_cards'] > 0 ? (int) round(($d['resolved_cards'] / $d['total_cards']) * 100) : 0;
@endphp
<div class="container-fluid px-4 py-4 tm-scope">
    <div class="tm-header d-flex justify-content-between align-items-start flex-wrap gap-3">
        <div>
            <h1 class="tm-title">Observability &amp; Audit Hukum AI Asisten Manager</h1>
            <p class="tm-sub">
                Jejak keputusan kartu WhatsApp, kecepatan respon per bidang, dan kontrol keamanan aktif.
                Periode <span class="tm-mono fw-semibold">{{ $from->format('d/m/Y') }}</span> s.d. <span class="tm-mono fw-semibold">{{ $to->format('d/m/Y') }}</span> (WIB).
                Seluruh nomor WhatsApp disamarkan (Zero-PII).
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('kecamatan.settings.bot.ai-manager-audit.export-csv', request()->query()) }}" class="tm-btn-primary">
                <i class="fas fa-file-csv" aria-hidden="true"></i> Unduh CSV Audit
            </a>
            <a href="{{ route('kecamatan.settings.bot.trusted-memory.index') }}" class="tm-btn-secondary">
                <i class="fas fa-user-shield" aria-hidden="true"></i> Nomor Khusus &amp; Memori AI
            </a>
            <a href="{{ route('kecamatan.settings.bot.index') }}" class="tm-btn-secondary">
                <i class="fas fa-arrow-left" aria-hidden="true"></i> Pengaturan Bot
            </a>
        </div>
    </div>

    {{-- Filter Bar --}}
    <form method="GET" action="{{ route('kecamatan.settings.bot.ai-manager-audit.index') }}" class="tm-filter-bar">
        <div class="row g-2 align-items-end">
            <div class="col-6 col-md-3 col-lg-2">
                <label for="filter-days" class="tm-label">Periode</label>
                <select id="filter-days" name="days" class="tm-select">
                    <option value="7" @selected($filters['days'] === 7)>7 Hari Terakhir</option>
                    <option value="30" @selected($filters['days'] === 30)>30 Hari Terakhir</option>
                    <option value="90" @selected($filters['days'] === 90)>90 Hari Terakhir</option>
                    <option value="365" @selected($filters['days'] === 365)>1 Tahun Terakhir</option>
                </select>
            </div>
            <div class="col-6 col-md-4 col-lg-3">
                <label for="filter-scope" class="tm-label">Bidang (Scope)</label>
                <select id="filter-scope" name="scope" class="tm-select">
                    <option value="">Semua Bidang (9 Scope)</option>
                    @foreach($allScopes as $sc)
                        <option value="{{ $sc }}" @selected($filters['scope'] === $sc)>{{ $scopeLabels[$sc] ?? $sc }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <label for="filter-status" class="tm-label">Status Kartu</label>
                <select id="filter-status" name="status" class="tm-select">
                    <option value="all" @selected($filters['status'] === 'all')>Semua Status</option>
                    <option value="resolved" @selected($filters['status'] === 'resolved')>Sudah Diputus</option>
                    <option value="pending" @selected($filters['status'] === 'pending')>Menunggu Keputusan</option>
                </select>
            </div>
            <div class="col-6 col-md-2 col-lg-5 d-flex gap-2 flex-wrap">
                <button type="submit" class="tm-btn-primary">
                    <i class="fas fa-filter" aria-hidden="true"></i> Terapkan
                </button>
                <a href="{{ route('kecamatan.settings.bot.ai-manager-audit.index') }}" class="tm-btn-secondary">
                    Reset
                </a>
            </div>
        </div>
    </form>

    {{-- 4-Column Metric Ledger --}}
    <div class="tm-ledger">
        <div class="tm-ledger-cell">
            <div class="tm-ledger-k">Kartu Keputusan WA</div>
            <div class="tm-ledger-v tm-mono">{{ $d['total_cards'] }}</div>
            <div class="tm-ledger-note tm-mono">{{ $d['resolved_cards'] }} diputus ({{ $ratio }}%) &middot; {{ $d['pending_cards'] }} menunggu</div>
        </div>
        <div class="tm-ledger-cell">
            <div class="tm-ledger-k">Rata-rata Respon Kartu</div>
            <div class="tm-ledger-v tm-mono">
                {{ $d['avg_response_minutes'] !== null ? $d['avg_response_minutes'].' mnt' : '—' }}
            </div>
            <div class="tm-ledger-note">Dari kartu terkirim hingga diputus</div>
        </div>
        <div class="tm-ledger-cell">
            <div class="tm-ledger-k">Pelayanan / Walk-In</div>
            <div class="tm-ledger-v tm-mono">{{ $p['total'] }} <span style="font-size: 0.9rem; font-weight: 500; color: var(--tm-muted);">/ {{ $p['walk_in'] }}</span></div>
            <div class="tm-ledger-note tm-mono">ACC Camat: {{ $p['camat_acc'] }} &middot; Selesai: {{ $p['selesai'] }}</div>
        </div>
        <div class="tm-ledger-cell">
            <div class="tm-ledger-k">Kontrol Keamanan Aktif</div>
            <div class="tm-ledger-v tm-mono">{{ $s['active_controls'] }}</div>
            <div class="tm-ledger-note tm-mono">Perintah AI: {{ $s['commands_total'] }} &middot; Gagal/Ditolak: {{ $s['commands_failed'] }}</div>
        </div>
    </div>

    {{-- Compact Cross-Module Strip --}}
    <div class="tm-module-strip">
        <div class="tm-module-cell">
            <div class="tm-module-title">Pelayanan Berkas</div>
            <div class="tm-module-row"><span>Selesai / Ditolak</span><span class="tm-mono fw-semibold">{{ $p['selesai'] }} / {{ $p['ditolak'] }}</span></div>
            <div class="tm-module-row"><span>Antrean terbuka</span><span class="tm-mono fw-semibold">{{ $p['terbuka'] }}</span></div>
            <div class="tm-module-row"><span>Rating (rendah &le;2)</span><span class="tm-mono fw-semibold">{{ $p['avg_rating'] !== null ? number_format($p['avg_rating'], 1).'/5' : '—' }} ({{ $p['low_rating'] }})</span></div>
        </div>
        <div class="tm-module-cell">
            <div class="tm-module-title">Pengaduan &amp; SLA</div>
            <div class="tm-module-row"><span>Masuk periode ini</span><span class="tm-mono fw-semibold">{{ $g['total'] }}</span></div>
            <div class="tm-module-row"><span>Selesai</span><span class="tm-mono fw-semibold">{{ $g['selesai'] }}</span></div>
            <div class="tm-module-row"><span>Lewat SLA / Terbuka</span><span class="tm-mono fw-semibold">{{ $g['sla_breached'] }} / {{ $g['terbuka'] }}</span></div>
        </div>
        <div class="tm-module-cell">
            <div class="tm-module-title">Ekonomi UMKM</div>
            <div class="tm-module-row"><span>UMKM aktif baru</span><span class="tm-mono fw-semibold">{{ $u['verified'] }}</span></div>
            <div class="tm-module-row"><span>Pending verifikasi</span><span class="tm-mono fw-semibold">{{ $u['pending'] }}</span></div>
            <div class="tm-module-row"><span>Blasting tayang / tarik</span><span class="tm-mono fw-semibold">{{ $u['blast_published'] }} / {{ $u['blast_withdrawn'] }}</span></div>
        </div>
        <div class="tm-module-cell">
            <div class="tm-module-title">Humas &amp; Berita</div>
            <div class="tm-module-row"><span>Berita terbit</span><span class="tm-mono fw-semibold">{{ $h['berita_published'] }}</span></div>
            <div class="tm-module-row"><span>Berita draf</span><span class="tm-mono fw-semibold">{{ $h['berita_draft'] }}</span></div>
            <div class="tm-module-row"><span>Banner aktif</span><span class="tm-mono fw-semibold">{{ $h['banners_active'] }}</span></div>
        </div>
        <div class="tm-module-cell">
            <div class="tm-module-title">Trantibum</div>
            <div class="tm-module-row"><span>Kejadian masuk</span><span class="tm-mono fw-semibold">{{ $t['kejadian_total'] }}</span></div>
            <div class="tm-module-row"><span>Selesai</span><span class="tm-mono fw-semibold">{{ $t['kejadian_selesai'] }}</span></div>
            <div class="tm-module-row"><span>Terbuka saat ini</span><span class="tm-mono fw-semibold">{{ $t['kejadian_terbuka'] }}</span></div>
        </div>
    </div>

    {{-- Per-Scope Performance --}}
    <div class="tm-card">
        <div class="tm-card-head">
            <h2 class="tm-card-title">Performa Respon Per Bidang (9 Scope)</h2>
            <span class="tm-card-meta">Dihitung dari tabel <span class="tm-mono">wa_decision_message_links</span></span>
        </div>
        <div class="table-responsive">
            <table class="tm-table">
                <thead>
                    <tr>
                        <th>Bidang</th>
                        <th class="text-end">Total Kartu</th>
                        <th class="text-end">Diputus</th>
                        <th class="text-end">Menunggu</th>
                        <th>Tingkat Selesai</th>
                        <th class="text-end">Rata-rata Respon</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($scopeStats as $row)
                        <tr>
                            <td>
                                <span class="fw-semibold" style="color: var(--tm-ink);">{{ $row['label'] }}</span>
                                <span class="tm-mono d-block" style="font-size: 0.71rem; color: var(--tm-muted);">{{ $row['scope'] }}</span>
                            </td>
                            <td class="text-end tm-mono">{{ $row['total'] }}</td>
                            <td class="text-end tm-mono">{{ $row['resolved'] }}</td>
                            <td class="text-end tm-mono">{{ $row['pending'] }}</td>
                            <td style="white-space: nowrap;">
                                <span class="tm-progress-track" aria-hidden="true">
                                    <span class="tm-progress-fill" style="width: {{ $row['completion_rate'] }}%;"></span>
                                </span>
                                <span class="tm-mono">{{ $row['completion_rate'] }}%</span>
                            </td>
                            <td class="text-end tm-mono">
                                {{ $row['avg_minutes'] !== null ? $row['avg_minutes'].' mnt' : '—' }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- Legal Decision Audit Table --}}
    <div class="tm-card">
        <div class="tm-card-head">
            <h2 class="tm-card-title">Log Audit Keputusan Hukum</h2>
            <span class="tm-card-meta tm-mono">{{ $auditLinks->total() }} rekaman sesuai filter</span>
        </div>
        @if($auditLinks->isEmpty())
            <div class="tm-empty">Belum ada kartu keputusan yang sesuai dengan filter periode, bidang, atau status ini.</div>
        @else
            <div class="table-responsive">
                <table class="tm-table">
                    <thead>
                        <tr>
                            <th>Waktu Kirim</th>
                            <th>Bidang</th>
                            <th>Subjek</th>
                            <th>Status &amp; Aksi</th>
                            <th>Eksekutor (Akun &amp; WA Tersamar)</th>
                            <th>Waktu Putus &amp; Durasi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($auditLinks as $link)
                            @php
                                $trusted = $link->resolvedByTrusted;
                                $linkedUser = $trusted?->user;
                                $subRef = $link->subject_uuid ?: ($link->subject_id ?? '—');
                                $dur = ($link->created_at && $link->resolved_at)
                                    ? (int) round(abs($link->created_at->diffInMinutes($link->resolved_at, true)))
                                    : null;
                                $maskedPhone = $analytics->maskPhone($trusted?->phone_number ?: $link->phone);
                            @endphp
                            <tr>
                                <td class="tm-mono" style="white-space: nowrap;">
                                    {{ $link->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') ?? '—' }}
                                </td>
                                <td>
                                    <span class="fw-semibold">{{ $scopeLabels[$link->scope] ?? $link->scope }}</span>
                                    <span class="tm-mono d-block" style="font-size: 0.7rem; color: var(--tm-muted);">{{ $link->scope }}</span>
                                </td>
                                <td>
                                    <span class="tm-mono fw-semibold">{{ $link->subject_type ?? '—' }}</span>
                                    <span class="tm-mono d-block" style="font-size: 0.71rem; color: var(--tm-muted); max-width: 190px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="{{ $subRef }}">
                                        Ref: {{ $subRef }}
                                    </span>
                                </td>
                                <td>
                                    @if($link->isResolved())
                                        <span class="tm-pill is-ok">Diputus</span>
                                    @else
                                        <span class="tm-pill is-warn">Menunggu</span>
                                    @endif
                                    @if($link->resolution_action)
                                        <div class="tm-mono mt-1" style="font-size: 0.73rem; color: var(--tm-ink);">{{ $link->resolution_action }}</div>
                                    @endif
                                </td>
                                <td>
                                    <div class="fw-semibold" style="color: var(--tm-ink);">{{ $trusted?->name ?? 'Belum diputus' }}</div>
                                    <div class="tm-mono" style="font-size: 0.72rem; color: var(--tm-muted);">
                                        {{ $linkedUser?->username ? '@'.$linkedUser->username : 'Tanpa tautan akun' }} &middot; {{ $maskedPhone }}
                                    </div>
                                </td>
                                <td class="tm-mono" style="white-space: nowrap;">
                                    @if($link->resolved_at)
                                        <div>{{ $link->resolved_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}</div>
                                        <div style="font-size: 0.71rem; color: var(--tm-muted);">Durasi: {{ $dur }} mnt</div>
                                    @else
                                        <span style="color: var(--tm-muted);">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($auditLinks->hasPages())
                <div class="tm-pager">
                    {{ $auditLinks->links('pagination::bootstrap-5') }}
                </div>
            @endif
        @endif
    </div>

    {{-- Bottom 2-Column Panel: Security Controls & Recent AI Command Logs --}}
    <div class="row g-3">
        <div class="col-lg-5">
            <div class="tm-card h-100 mb-0">
                <div class="tm-card-head">
                    <h2 class="tm-card-title">Kontrol Keamanan Aktif</h2>
                    <span class="tm-card-meta tm-mono">{{ $activeControls->count() }} aktif</span>
                </div>
                @if($activeControls->isEmpty())
                    <div class="tm-empty">Tidak ada pemblokiran IP, lockdown publik, atau kunci webhook GOWA yang sedang aktif.</div>
                @else
                    <div class="table-responsive">
                        <table class="tm-table">
                            <thead>
                                <tr>
                                    <th>Jenis &amp; Target</th>
                                    <th>Alasan</th>
                                    <th>Kedaluwarsa</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($activeControls as $ctrl)
                                    <tr>
                                        <td>
                                            <span class="tm-pill is-err">{{ $ctrl->type }}</span>
                                            <div class="tm-mono mt-1" style="font-size: 0.74rem;">{{ $ctrl->target ?: 'global' }}</div>
                                        </td>
                                        <td>{{ $ctrl->reason ?: '—' }}</td>
                                        <td class="tm-mono" style="white-space: nowrap;">
                                            {{ $ctrl->expires_at ? $ctrl->expires_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') : 'Permanen' }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        <div class="col-lg-7">
            <div class="tm-card h-100 mb-0">
                <div class="tm-card-head">
                    <h2 class="tm-card-title">Log Perintah AI Terbaru</h2>
                    <span class="tm-card-meta">15 entri terakhir</span>
                </div>
                @if($commandLogs->isEmpty())
                    <div class="tm-empty">Belum ada log perintah AI tercatat.</div>
                @else
                    <div class="table-responsive">
                        <table class="tm-table">
                            <thead>
                                <tr>
                                    <th>Waktu</th>
                                    <th>Aksi</th>
                                    <th>Status</th>
                                    <th>No. WA (Tersamar)</th>
                                    <th>Ringkasan</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($commandLogs as $log)
                                    @php
                                        $st = strtolower((string) $log->execution_status);
                                        $pillClass = match (true) {
                                            in_array($st, ['executed', 'success', 'ok'], true) => 'is-ok',
                                            in_array($st, ['pending_confirm', 'pending_approval'], true) => 'is-warn',
                                            in_array($st, ['failed', 'denied', 'error'], true) => 'is-err',
                                            default => '',
                                        };
                                    @endphp
                                    <tr>
                                        <td class="tm-mono" style="white-space: nowrap;">
                                            {{ $log->created_at?->timezone('Asia/Jakarta')->format('d/m H:i') ?? '—' }}
                                        </td>
                                        <td class="tm-mono">{{ $log->parsed_action ?: '—' }}</td>
                                        <td><span class="tm-pill {{ $pillClass }}">{{ $log->execution_status ?: '—' }}</span></td>
                                        <td class="tm-mono" style="white-space: nowrap;">{{ $analytics->maskPhone($log->phone_number) }}</td>
                                        <td>{{ \Illuminate\Support\Str::limit((string) ($log->response_summary ?: $log->raw_message), 90) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection

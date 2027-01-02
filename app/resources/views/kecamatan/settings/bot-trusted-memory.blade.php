@extends('layouts.kecamatan')

@section('title', 'Nomor Khusus & Memori Global AI Bot')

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
        margin: 0 0 0.2rem;
    }

    .tm-sub {
        font-size: 0.85rem;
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

    @media (max-width: 767.98px) {
        .tm-ledger { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }

    .tm-ledger-cell {
        padding: 0.9rem 1rem;
        border-right: 1px solid var(--tm-border);
        border-bottom: 1px solid var(--tm-border);
    }

    .tm-ledger-cell:last-child { border-right: 0; }
    @media (min-width: 768px) { .tm-ledger-cell { border-bottom: 0; } }

    .tm-ledger-k {
        font-size: 0.7rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: var(--tm-muted);
        margin-bottom: 0.25rem;
    }

    .tm-ledger-v {
        font-size: 1.35rem;
        font-weight: 700;
        color: var(--tm-ink);
        line-height: 1.2;
    }

    .tm-card {
        background: var(--tm-surface);
        border: 1px solid var(--tm-border);
        border-radius: 10px;
        overflow: hidden;
        margin-bottom: 1.25rem;
    }

    .tm-card-head {
        padding: 0.9rem 1.15rem;
        border-bottom: 1px solid var(--tm-border);
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 0.75rem;
    }

    .tm-card-title {
        font-size: 0.95rem;
        font-weight: 700;
        margin: 0;
        color: var(--tm-ink);
    }

    .tm-card-body { padding: 1.15rem; }

    .tm-btn-primary {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        background: var(--tm-accent);
        color: #ffffff;
        border: 1px solid var(--tm-accent);
        border-radius: 6px;
        padding: 0.48rem 0.9rem;
        font-size: 0.8rem;
        font-weight: 600;
        cursor: pointer;
        text-decoration: none;
    }
    .tm-btn-primary:hover { background: var(--tm-accent-hover); border-color: var(--tm-accent-hover); color: #ffffff; }

    .tm-btn-secondary {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        background: var(--tm-surface);
        color: var(--tm-ink);
        border: 1px solid var(--tm-border-strong);
        border-radius: 6px;
        padding: 0.45rem 0.8rem;
        font-size: 0.78rem;
        font-weight: 600;
        cursor: pointer;
        text-decoration: none;
    }
    .tm-btn-secondary:hover { background: var(--tm-bg); border-color: var(--tm-ink-2); color: var(--tm-ink); }

    .tm-btn-danger {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        background: var(--tm-err-bg);
        color: var(--tm-err-ink);
        border: 1px solid var(--tm-err-border);
        border-radius: 6px;
        padding: 0.35rem 0.65rem;
        font-size: 0.75rem;
        font-weight: 600;
        cursor: pointer;
    }
    .tm-btn-danger:hover { background: #fee2e2; }

    .tm-input, .tm-select, .tm-textarea {
        width: 100%;
        background: var(--tm-surface);
        border: 1px solid var(--tm-border-strong);
        border-radius: 6px;
        color: var(--tm-ink);
        font-size: 0.84rem;
        padding: 0.48rem 0.7rem;
    }
    .tm-input:focus, .tm-select:focus, .tm-textarea:focus {
        outline: none;
        border-color: var(--tm-accent);
        box-shadow: 0 0 0 3px rgba(15, 92, 77, 0.14);
    }

    .tm-label {
        display: block;
        font-size: 0.76rem;
        font-weight: 600;
        color: var(--tm-ink-2);
        margin-bottom: 0.3rem;
    }

    .tm-pill {
        display: inline-flex;
        align-items: center;
        font-size: 0.7rem;
        font-weight: 700;
        letter-spacing: 0.03em;
        padding: 0.18rem 0.48rem;
        border-radius: 4px;
        border: 1px solid var(--tm-border);
        background: var(--tm-subtle);
        color: var(--tm-ink-2);
        text-transform: uppercase;
    }
    .tm-pill.is-active, .tm-pill.is-executed { background: var(--tm-ok-bg); border-color: var(--tm-ok-border); color: var(--tm-ok-ink); }
    .tm-pill.is-pending_approval, .tm-pill.is-pending_confirm { background: var(--tm-warn-bg); border-color: var(--tm-warn-border); color: var(--tm-warn-ink); }
    .tm-pill.is-denied, .tm-pill.is-failed, .tm-pill.is-expired { background: var(--tm-err-bg); border-color: var(--tm-err-border); color: var(--tm-err-ink); }

    .tm-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.81rem;
    }
    .tm-table th {
        background: var(--tm-bg);
        color: var(--tm-muted);
        font-size: 0.7rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        padding: 0.6rem 0.85rem;
        border-bottom: 1px solid var(--tm-border);
        text-align: left;
    }
    .tm-table td {
        padding: 0.7rem 0.85rem;
        border-bottom: 1px solid var(--tm-border);
        color: var(--tm-ink-2);
        vertical-align: top;
    }
    .tm-table tr:last-child td { border-bottom: 0; }

    .tm-filter-tabs {
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem;
    }
    .tm-filter-tab {
        padding: 0.32rem 0.65rem;
        border-radius: 6px;
        border: 1px solid var(--tm-border);
        background: var(--tm-surface);
        color: var(--tm-ink-2);
        font-size: 0.76rem;
        font-weight: 600;
        text-decoration: none;
    }
    .tm-filter-tab.is-current {
        background: var(--tm-accent);
        border-color: var(--tm-accent);
        color: #ffffff;
    }

    .tm-notice {
        background: var(--tm-bg);
        border: 1px solid var(--tm-border);
        border-left: 3px solid var(--tm-accent);
        border-radius: 6px;
        padding: 0.8rem 1rem;
        font-size: 0.8rem;
        color: var(--tm-ink-2);
        line-height: 1.5;
    }

    .tm-err-box {
        background: var(--tm-err-bg);
        border: 1px solid var(--tm-err-border);
        border-left: 3px solid var(--tm-err-ink);
        color: var(--tm-err-ink);
        border-radius: 6px;
        padding: 0.75rem 1rem;
        font-size: 0.82rem;
        margin-bottom: 1rem;
    }
</style>
@endpush

@section('content')
<div class="container-fluid px-4 py-4 tm-scope">
    <div class="tm-header d-flex justify-content-between align-items-start flex-wrap gap-3">
        <div>
            <h1 class="tm-title">Nomor Khusus &amp; Memori Global AI Bot</h1>
            <p class="tm-sub">Kelola nomor WhatsApp terverifikasi yang dapat memperbarui informasi terbaru, instruksi AI, dan sinkronisasi langsung dari chat WhatsApp.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('kecamatan.settings.bot.ai-manager-audit.index') }}" class="tm-btn-primary">
                <i class="fas fa-clipboard-check"></i> Audit &amp; Observability AI
            </a>
            <a href="{{ route('kecamatan.settings.bot.index') }}" class="tm-btn-secondary">
                <i class="fas fa-arrow-left"></i> Kembali ke Pengaturan Bot
            </a>
        </div>
    </div>

    @if($errors->any())
        <div class="tm-err-box" role="alert">
            <strong>Periksa kembali isian berikut:</strong>
            <ul class="mb-0 mt-1 ps-3">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- 4-Column Metric Ledger --}}
    <div class="tm-ledger">
        <div class="tm-ledger-cell">
            <div class="tm-ledger-k">Nomor Khusus Aktif</div>
            <div class="tm-ledger-v tm-mono">{{ $metrics['trusted_active'] }}</div>
        </div>
        <div class="tm-ledger-cell">
            <div class="tm-ledger-k">Memori Aktif di Otak AI</div>
            <div class="tm-ledger-v tm-mono">{{ $metrics['memories_active'] }}<span style="font-size: 0.85rem; color: #475569; font-weight: 500;">/{{ \App\Services\WhatsApp\TrustedMemoryService::MAX_ACTIVE_IN_PROMPT }}</span></div>
        </div>
        <div class="tm-ledger-cell">
            <div class="tm-ledger-k">Menunggu Persetujuan</div>
            <div class="tm-ledger-v tm-mono">{{ $metrics['memories_pending'] }}</div>
        </div>
        <div class="tm-ledger-cell">
            <div class="tm-ledger-k">Perintah WA (7 Hari)</div>
            <div class="tm-ledger-v tm-mono">{{ $metrics['commands_7d'] }}</div>
        </div>
    </div>

    {{-- Section 0: Jam Kerja & Jadwal Digest AI Asisten Manager --}}
    <div class="tm-card">
        <div class="tm-card-head">
            <div>
                <h2 class="tm-card-title">Jadwal &amp; Jam Kerja AI Asisten Manager</h2>
            </div>
            <button type="button" class="tm-btn-secondary" data-bs-toggle="collapse" data-bs-target="#tmScheduleBox">
                <i class="fas fa-clock"></i> Atur Jadwal
            </button>
        </div>
        <div class="collapse" id="tmScheduleBox">
            <div class="tm-card-body" style="background: #f8fafc;">
                <form action="{{ route('kecamatan.settings.bot.ai-manager-schedule.update') }}" method="POST">
                    @csrf
                    @method('PUT')
                    <div class="row g-3 align-items-end">
                        <div class="col-md-3">
                            <label class="tm-label">Jam Kerja Senin-Kamis</label>
                            <input type="text" name="office_hours_mon_thu" class="tm-input tm-mono" value="{{ old('office_hours_mon_thu', $profile->office_hours_mon_thu ?? '07:30 - 16:00 WIB') }}" required>
                        </div>
                        <div class="col-md-3">
                            <label class="tm-label">Jam Kerja Jumat</label>
                            <input type="text" name="office_hours_fri" class="tm-input tm-mono" value="{{ old('office_hours_fri', $profile->office_hours_fri ?? '07:30 - 15:00 WIB') }}" required>
                        </div>
                        <div class="col-md-2">
                            <label class="tm-label">Digest Pagi (WIB)</label>
                            <input type="text" name="wa_morning_digest_time" class="tm-input tm-mono" value="{{ old('wa_morning_digest_time', $profile->wa_morning_digest_time ?? '07:35') }}" placeholder="07:35" required>
                        </div>
                        <div class="col-md-4 d-flex flex-wrap gap-3 pb-1">
                            <div class="form-check">
                                <input type="hidden" name="wa_manager_enabled" value="0">
                                <input class="form-check-input" type="checkbox" name="wa_manager_enabled" value="1" id="tmMgrEnabled" @checked($profile->wa_manager_enabled ?? true)>
                                <label class="form-check-label small fw-semibold" for="tmMgrEnabled">Aktif</label>
                            </div>
                            <div class="form-check">
                                <input type="hidden" name="wa_quiet_hours_enabled" value="0">
                                <input class="form-check-input" type="checkbox" name="wa_quiet_hours_enabled" value="1" id="tmQuietEnabled" @checked($profile->wa_quiet_hours_enabled ?? true)>
                                <label class="form-check-label small fw-semibold" for="tmQuietEnabled">Jam Tenang (21:00-06:30)</label>
                            </div>
                            <div class="form-check">
                                <input type="hidden" name="wa_closing_digest_enabled" value="0">
                                <input class="form-check-input" type="checkbox" name="wa_closing_digest_enabled" value="1" id="tmClosingEnabled" @checked($profile->wa_closing_digest_enabled ?? true)>
                                <label class="form-check-label small fw-semibold" for="tmClosingEnabled">Rekap Sore</label>
                            </div>
                        </div>
                        <div class="col-12 d-flex justify-content-end">
                            <button type="submit" class="tm-btn-primary">Simpan Jadwal Manager</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Section 1: Global AI Memories --}}
    <div class="tm-card">
        <div class="tm-card-head">
            <div>
                <h2 class="tm-card-title">Memori &amp; Informasi Terbaru AI</h2>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <div class="tm-filter-tabs">
                    @foreach(['active' => 'Aktif', 'archived' => 'Nonaktif', 'pending_approval' => 'Menunggu', 'superseded' => 'Digantikan', 'expired' => 'Kedaluwarsa', 'all' => 'Semua'] as $stKey => $stLabel)
                        <a href="{{ route('kecamatan.settings.bot.trusted-memory.index', ['status' => $stKey]) }}"
                           class="tm-filter-tab {{ $statusFilter === $stKey ? 'is-current' : '' }}">
                            {{ $stLabel }}
                            @if($stKey === 'active' && ($metrics['memories_active'] ?? 0) > 0)
                                <span class="tm-mono ms-1">({{ $metrics['memories_active'] }})</span>
                            @elseif($stKey === 'archived' && ($metrics['memories_archived'] ?? 0) > 0)
                                <span class="tm-mono ms-1">({{ $metrics['memories_archived'] }})</span>
                            @elseif($stKey === 'pending_approval' && ($metrics['memories_pending'] ?? 0) > 0)
                                <span class="tm-mono ms-1">({{ $metrics['memories_pending'] }})</span>
                            @endif
                        </a>
                    @endforeach
                </div>
                <button type="button" class="tm-btn-primary" data-bs-toggle="collapse" data-bs-target="#tmAddMemoryBox">
                    <i class="fas fa-plus"></i> Tambah Info Baru
                </button>
                @if(in_array($statusFilter, ['expired'], true))
                    <form action="{{ route('kecamatan.settings.bot.memories.purge-expired') }}" method="POST" class="m-0" onsubmit="return confirm('Hapus PERMANEN semua memori kedaluwarsa? Tidak bisa dikembalikan.');">
                        @csrf
                        <button type="submit" class="tm-btn-danger">Hapus Semua Kedaluwarsa</button>
                    </form>
                @endif
            </div>
        </div>

        <div class="collapse {{ $errors->has('content') ? 'show' : '' }}" id="tmAddMemoryBox">
            <div class="tm-card-body border-bottom" style="background: #f8fafc;">
                <form action="{{ route('kecamatan.settings.bot.memories.store') }}" method="POST">
                    @csrf
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="tm-label">Kategori</label>
                            <select name="category" class="tm-select" required>
                                @foreach(\App\Models\AiGlobalMemory::CATEGORIES as $catKey => $catLabel)
                                    <option value="{{ $catKey }}">{{ $catLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="tm-label">Masa Berlaku (TTL)</label>
                            <select name="duration" class="tm-select" required>
                                <option value="1h">1 Hari</option>
                                <option value="3h">3 Hari</option>
                                <option value="7h" selected>7 Hari (Default)</option>
                                <option value="30h">30 Hari</option>
                                <option value="permanen">Permanen</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="tm-label">Kunci Topik (Opsional — untuk auto-ganti info lama)</label>
                            <input type="text" name="topic_key" class="tm-input tm-mono" placeholder="mis. blanko_ktp atau jam_pelayanan" maxlength="100">
                        </div>
                        <div class="col-md-2">
                            <label class="tm-label">Prioritas (1-10)</label>
                            <input type="number" name="priority" class="tm-input tm-mono" value="7" min="1" max="10">
                        </div>
                        <div class="col-12">
                            <label class="tm-label">Isi Informasi / Instruksi Terbaru</label>
                            <textarea name="content" rows="2" class="tm-textarea" required maxlength="1000" placeholder="Contoh: Mulai besok Rabu 20 Des pelayanan KTP dipindah sementara ke Pendopo Kecamatan hingga Jumat."></textarea>
                        </div>
                        <div class="col-12 d-flex justify-content-end">
                            <button type="submit" class="tm-btn-primary">Simpan &amp; Aktifkan di AI</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div class="table-responsive">
            <table class="tm-table">
                <thead>
                    <tr>
                        <th style="width: 78px;">Kode</th>
                        <th style="width: 140px;">Kategori &amp; Topik</th>
                        <th>Isi Informasi</th>
                        <th style="width: 150px;">Masa Berlaku</th>
                        <th style="width: 120px;">Sumber</th>
                        <th style="width: 170px; text-align: right;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($memories as $mem)
                        <tr>
                            <td class="tm-mono fw-semibold" style="color: #0f172a;">
                                {{ $mem->code }}
                                <div class="mt-1"><span class="tm-pill is-{{ $mem->status }}">{{ str_replace('_', ' ', $mem->status) }}</span></div>
                            </td>
                            <td>
                                <div class="fw-semibold" style="color: #0f172a;">{{ $mem->category_label }}</div>
                                <div class="tm-mono small" style="color: #475569;">{{ $mem->topic_key }}</div>
                            </td>
                            <td>
                                <div style="color: #0f172a; line-height: 1.5;">{{ $mem->content }}</div>
                                <div class="collapse mt-2" id="tmEdit{{ $mem->id }}">
                                    <form action="{{ route('kecamatan.settings.bot.memories.update', $mem->id) }}" method="POST" class="p-2 border rounded" style="background: #f8fafc;">
                                        @csrf
                                        @method('PUT')
                                        <label class="tm-label">Isi Informasi / Instruksi ({{ $mem->code }})</label>
                                        <textarea name="content" rows="4" class="tm-textarea" required maxlength="1000">{{ $mem->content }}</textarea>
                                        <div class="row g-2 mt-1">
                                            <div class="col-md-5">
                                                <label class="tm-label">Kategori</label>
                                                <select name="category" class="tm-select">
                                                    @foreach(\App\Models\AiGlobalMemory::CATEGORIES as $catKey => $catLabel)
                                                        <option value="{{ $catKey }}" @selected($mem->category === $catKey)>{{ $catLabel }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-md-3">
                                                <label class="tm-label">Prioritas</label>
                                                <input type="number" name="priority" class="tm-input tm-mono" min="1" max="10" value="{{ $mem->priority }}">
                                            </div>
                                            <div class="col-md-4">
                                                <label class="tm-label">Masa Berlaku</label>
                                                <select name="duration" class="tm-select">
                                                    <option value="keep" selected>Tidak diubah</option>
                                                    <option value="1h">1 Hari dari sekarang</option>
                                                    <option value="3h">3 Hari dari sekarang</option>
                                                    <option value="7h">7 Hari dari sekarang</option>
                                                    <option value="30h">30 Hari dari sekarang</option>
                                                    <option value="permanen">Permanen</option>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="d-flex justify-content-end gap-2 mt-2">
                                            <button type="button" class="tm-btn-secondary py-1 px-2" style="font-size: 0.74rem;" data-bs-toggle="collapse" data-bs-target="#tmEdit{{ $mem->id }}">Batal</button>
                                            <button type="submit" class="tm-btn-primary py-1 px-2" style="font-size: 0.74rem;">Simpan Perubahan</button>
                                        </div>
                                    </form>
                                </div>
                                @if($mem->supersedes_id)
                                    <div class="small mt-1" style="color: #475569;">Menggantikan <span class="tm-mono">M-{{ $mem->supersedes_id }}</span></div>
                                @endif
                            </td>
                            <td class="tm-mono small">
                                @if($mem->expires_at)
                                    {{ $mem->expires_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}
                                @else
                                    Permanen
                                @endif
                                <div style="color: #64748b;">Update: {{ $mem->updated_at->timezone('Asia/Jakarta')->format('d/m H:i') }}</div>
                            </td>
                            <td class="small">
                                @if($mem->trustedNumber)
                                    <div class="fw-semibold" style="color: #0f172a;">{{ $mem->trustedNumber->name }}</div>
                                    <div class="tm-mono" style="color: #475569;">WA</div>
                                @else
                                    <div class="fw-semibold" style="color: #0f172a;">{{ $mem->creator?->nama_lengkap ?? 'Admin Web' }}</div>
                                    <div class="tm-mono" style="color: #475569;">Dashboard</div>
                                @endif
                            </td>
                            <td class="text-end">
                                <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                                    <button type="button" class="tm-btn-secondary py-1 px-2" style="font-size: 0.74rem;" data-bs-toggle="collapse" data-bs-target="#tmEdit{{ $mem->id }}" title="Edit isi informasi">Edit</button>
                                    @if($mem->status === \App\Models\AiGlobalMemory::STATUS_PENDING)
                                        <form action="{{ route('kecamatan.settings.bot.memories.approve', $mem->id) }}" method="POST" class="m-0">
                                            @csrf
                                            <button type="submit" class="tm-btn-primary py-1 px-2" style="font-size: 0.74rem;">Setujui</button>
                                        </form>
                                    @endif
                                    @if(in_array($mem->status, ['archived', 'expired', 'superseded', 'draft'], true))
                                        <form action="{{ route('kecamatan.settings.bot.memories.activate', $mem->id) }}" method="POST" class="m-0">
                                            @csrf
                                            <button type="submit" class="tm-btn-primary py-1 px-2" style="font-size: 0.74rem;" title="Aktifkan kembali di otak AI">Aktifkan</button>
                                        </form>
                                    @endif
                                    @if(in_array($mem->status, ['active', 'expired'], true))
                                        <form action="{{ route('kecamatan.settings.bot.memories.extend', $mem->id) }}" method="POST" class="m-0">
                                            @csrf
                                            <input type="hidden" name="duration" value="7h">
                                            <button type="submit" class="tm-btn-secondary py-1 px-2" style="font-size: 0.74rem;" title="Perpanjang 7 hari">+7h</button>
                                        </form>
                                    @endif
                                    @if(in_array($mem->status, ['active', 'pending_approval'], true))
                                        <form action="{{ route('kecamatan.settings.bot.memories.archive', $mem->id) }}" method="POST" class="m-0" onsubmit="return confirm('Nonaktifkan memori {{ $mem->code }} dari acuan AI? Memori tetap tersimpan dan bisa diaktifkan kembali kapan saja.');">
                                            @csrf
                                            <button type="submit" class="tm-btn-danger">Nonaktifkan</button>
                                        </form>
                                    @endif
                                    @if(in_array($mem->status, ['archived', 'expired', 'superseded', 'draft'], true))
                                        <form action="{{ route('kecamatan.settings.bot.memories.destroy', $mem->id) }}" method="POST" class="m-0" onsubmit="return confirm('Hapus {{ $mem->code }} PERMANEN? Tidak bisa dikembalikan.');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="tm-btn-danger" title="Hapus permanen">Hapus</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center py-4" style="color: #475569;">
                                Belum ada data memori global pada filter ini. Tambahkan melalui tombol <strong>Tambah Info Baru</strong> atau kirim pesan <span class="tm-mono">#catat ...</span> dari nomor khusus WhatsApp.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($memories->hasPages())
            <div class="px-3 py-2 border-top">{{ $memories->links() }}</div>
        @endif
    </div>

    {{-- Section 2: Trusted Numbers + Quick WA Guide --}}
    <div class="row g-4">
        <div class="col-xl-7">
            <div class="tm-card mb-0">
                <div class="tm-card-head">
                    <h2 class="tm-card-title">Daftar Nomor Khusus Terverifikasi</h2>
                    <button type="button" class="tm-btn-primary" data-bs-toggle="collapse" data-bs-target="#tmAddNumberBox">
                        <i class="fas fa-plus"></i> Tambah Nomor Khusus
                    </button>
                </div>

                <div class="collapse {{ $errors->has('phone_number') || $errors->has('pin') ? 'show' : '' }}" id="tmAddNumberBox">
                    <div class="tm-card-body border-bottom" style="background: #f8fafc;">
                        <form action="{{ route('kecamatan.settings.bot.trusted-numbers.store') }}" method="POST" autocomplete="off">
                            @csrf
                            <div class="row g-2">
                                <div class="col-md-4">
                                    <label class="tm-label">Nomor WhatsApp</label>
                                    <input type="text" name="phone_number" value="{{ old('phone_number') }}" class="tm-input tm-mono" placeholder="08xxxxxxxxxx" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="tm-label">Nama Pemegang</label>
                                    <input type="text" name="name" value="{{ old('name') }}" class="tm-input" placeholder="Mis. Camat {{ appProfile()->short_region_name }}" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="tm-label">Jabatan (Opsional)</label>
                                    <input type="text" name="position" value="{{ old('position') }}" class="tm-input" placeholder="Mis. Camat / Kasi Pelayanan">
                                </div>
                                <div class="col-md-4">
                                    <label class="tm-label">Role Kewenangan</label>
                                    <select name="role" class="tm-select" required>
                                        <option value="super_admin">Super Admin (Penuh + #perintah)</option>
                                        <option value="editor" selected>Editor (Kelola Info &amp; #sync)</option>
                                        <option value="contributor">Kontributor (Usulan Perlu Persetujuan)</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="tm-label">PIN Aksi Kritis (4-6 digit, Opsional)</label>
                                    <input type="password" name="pin" class="tm-input tm-mono" autocomplete="new-password" placeholder="Kosongkan jika tanpa PIN" maxlength="6">
                                </div>
                                <div class="col-md-4">
                                    <label class="tm-label">LID GOWA (Opsional)</label>
                                    <input type="text" name="lid_identifier" value="{{ old('lid_identifier') }}" class="tm-input tm-mono" placeholder="Opsional bila pakai @lid">
                                </div>
                                <div class="col-md-6">
                                    <label class="tm-label">Akun Pengguna Terkait (Untuk Audit Aksi)</label>
                                    <select name="user_id" class="tm-select">
                                        <option value="">-- Tidak terhubung (baca saja) --</option>
                                        @foreach(($users ?? collect()) as $u)
                                            <option value="{{ $u->id }}">{{ $u->nama_lengkap ?: $u->username }} ({{ $u->username }})</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="tm-label">Telegram Chat ID (Opsional Break-Glass)</label>
                                    <input type="text" name="telegram_chat_id" value="{{ old('telegram_chat_id') }}" class="tm-input tm-mono" placeholder="Contoh: 123456789">
                                </div>
                                <div class="col-12">
                                    <label class="tm-label">Scope / Bidang Kewenangan WA (kosongkan = semua untuk Super Admin)</label>
                                    <div class="d-flex flex-wrap gap-3">
                                        @foreach(($allScopes ?? \App\Models\AiTrustedNumber::ALL_SCOPES) as $sc)
                                            <label class="small d-inline-flex align-items-center gap-1" style="cursor:pointer;">
                                                <input type="checkbox" name="scopes[]" value="{{ $sc }}" class="form-check-input mt-0">
                                                <span class="tm-mono">{{ $sc }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                                <div class="col-12 mt-2 d-flex flex-wrap gap-4 align-items-center">
                                    <div class="form-check">
                                        <input type="hidden" name="can_create_news" value="0">
                                        <input class="form-check-input" type="checkbox" name="can_create_news" value="1" id="tmCanCreateNews" checked>
                                        <label class="form-check-label small fw-semibold" for="tmCanCreateNews">
                                            Izinkan Buat Berita via WA (<code>/berita</code>)
                                        </label>
                                    </div>
                                    <div class="form-check">
                                        <input type="hidden" name="can_auto_publish_news" value="0">
                                        <input class="form-check-input" type="checkbox" name="can_auto_publish_news" value="1" id="tmCanAutoPublish" checked>
                                        <label class="form-check-label small fw-semibold" for="tmCanAutoPublish">
                                            Izinkan Auto-Publish &amp; Approval (<code>TERBIT</code> / <code>SETUJU</code>)
                                        </label>
                                    </div>
                                </div>
                                <div class="col-12 d-flex justify-content-end mt-2">
                                    <button type="submit" class="tm-btn-primary">Simpan Nomor Khusus</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="tm-table">
                        <thead>
                            <tr>
                                <th>Pemegang &amp; Nomor</th>
                                <th>Role</th>
                                <th>Keamanan</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($trustedNumbers as $tn)
                                <tr>
                                    <td>
                                        <div class="fw-semibold" style="color: #0f172a;">{{ $tn->name }}</div>
                                        <div class="tm-mono small" style="color: #475569;">{{ $tn->phone_number }}@if($tn->position) &middot; {{ $tn->position }}@endif</div>
                                    </td>
                                    <td>
                                        <span class="tm-pill">{{ $tn->role_label }}</span>
                                        <div class="mt-1">
                                            <span class="tm-pill {{ $tn->is_active ? 'is-active' : 'is-expired' }}">{{ $tn->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                                        </div>
                                    </td>
                                    <td class="small">
                                        <div>PIN: <strong>{{ $tn->hasPin() ? 'Aktif' : 'Tidak diset' }}</strong></div>
                                        <div class="tm-mono" style="color: #64748b;">{{ $tn->memories_count }} info</div>
                                        <div class="mt-1 d-flex flex-wrap gap-1">
                                            @if($tn->canCreateNews())
                                                <span class="tm-pill is-active" style="font-size: 0.68rem;">Berita WA</span>
                                            @endif
                                            @if($tn->canAutoPublishNews())
                                                <span class="tm-pill" style="font-size: 0.68rem; background:#dbeafe; color:#1d4ed8;">Auto-Publish</span>
                                            @endif
                                            @if(isset($tn->on_duty) && ! $tn->on_duty)
                                                <span class="tm-pill is-pending_approval" style="font-size: 0.68rem;">Cuti</span>
                                            @endif
                                            @foreach(($tn->scopes ?? []) as $scBadge)
                                                <span class="tm-pill" style="font-size: 0.64rem;">{{ $scBadge }}</span>
                                            @endforeach
                                        </div>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                            @if($tn->role !== \App\Models\AiTrustedNumber::ROLE_SUPER_ADMIN)
                                                <form action="{{ route('kecamatan.settings.bot.trusted-numbers.update', $tn->id) }}" method="POST" class="m-0">
                                                    @csrf
                                                    @method('PUT')
                                                    <input type="hidden" name="name" value="{{ $tn->name }}">
                                                    <input type="hidden" name="position" value="{{ $tn->position }}">
                                                    <input type="hidden" name="role" value="{{ $tn->role }}">
                                                    <input type="hidden" name="lid_identifier" value="{{ $tn->lid_identifier }}">
                                                    @if($tn->is_active)
                                                        <input type="hidden" name="is_active" value="1">
                                                    @endif
                                                    <input type="hidden" name="can_create_news" value="{{ $tn->can_create_news ? '0' : '1' }}">
                                                    <input type="hidden" name="can_auto_publish_news" value="{{ $tn->can_create_news ? '0' : ($tn->role !== 'contributor' ? '1' : '0') }}">
                                                    <button type="submit" class="tm-btn-secondary py-1 px-2" style="font-size: 0.74rem;">
                                                        {{ $tn->can_create_news ? 'Cabut Berita WA' : 'Aktifkan Berita WA' }}
                                                    </button>
                                                </form>
                                            @endif
                                            <form action="{{ route('kecamatan.settings.bot.trusted-numbers.update', $tn->id) }}" method="POST" class="m-0">
                                                @csrf
                                                @method('PUT')
                                                <input type="hidden" name="name" value="{{ $tn->name }}">
                                                <input type="hidden" name="position" value="{{ $tn->position }}">
                                                <input type="hidden" name="role" value="{{ $tn->role }}">
                                                <input type="hidden" name="lid_identifier" value="{{ $tn->lid_identifier }}">
                                                <input type="hidden" name="can_create_news" value="{{ $tn->can_create_news ? '1' : '0' }}">
                                                <input type="hidden" name="can_auto_publish_news" value="{{ $tn->can_auto_publish_news ? '1' : '0' }}">
                                                @if(!$tn->is_active)
                                                    <input type="hidden" name="is_active" value="1">
                                                @endif
                                                <button type="submit" class="tm-btn-secondary py-1 px-2" style="font-size: 0.74rem;">
                                                    {{ $tn->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                                </button>
                                            </form>
                                            <form action="{{ route('kecamatan.settings.bot.trusted-numbers.destroy', $tn->id) }}" method="POST" class="m-0" onsubmit="return confirm('Hapus nomor khusus {{ addslashes($tn->name) }}?');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="tm-btn-danger">Hapus</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="text-center py-4" style="color: #475569;">
                                        Belum ada nomor khusus terdaftar. Tambahkan nomor Camat atau Operator Kecamatan agar dapat mengirim pembaruan langsung via WhatsApp.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-xl-5">
            <div class="tm-card mb-4">
                <div class="tm-card-head">
                    <h2 class="tm-card-title">Ringkasan Perintah via WhatsApp</h2>
                </div>
                <div class="tm-card-body">
                    <div class="tm-notice mb-3">
                        Nomor khusus tetap bisa chat biasa ke bot (mis. <span class="tm-mono">syarat KTP</span> atau <span class="tm-mono">halo</span>) untuk mengetes jawaban warga. Mode perintah hanya aktif saat memakai prefix <span class="tm-mono">#</span> atau kalimat instruksi jelas (mis. <em>"Bot, catat ya..."</em>).
                    </div>
                    <table class="tm-table">
                        <tbody>
                            <tr><td class="tm-mono fw-semibold" style="width: 44%;">#catat &lt;isi&gt;</td><td>Simpan info baru (default 7 hari)</td></tr>
                            <tr><td class="tm-mono fw-semibold">#catat layanan 3h &lt;isi&gt;</td><td>Simpan dengan kategori &amp; durasi</td></tr>
                            <tr><td class="tm-mono fw-semibold">#update M-12 &lt;isi&gt;</td><td>Ganti info lama dgn versi terbaru</td></tr>
                            <tr><td class="tm-mono fw-semibold">#hapus M-12</td><td>Nonaktifkan memori dari AI</td></tr>
                            <tr><td class="tm-mono fw-semibold">#daftar / #cari &lt;kata&gt;</td><td>Lihat / cari memori aktif</td></tr>
                            <tr><td class="tm-mono fw-semibold">#perintah &lt;aturan&gt;</td><td>Tambah instruksi AI (Super Admin)</td></tr>
                            <tr><td class="tm-mono fw-semibold">#sync / #status</td><td>Refresh cache/pejabat &amp; cek status</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="tm-card mb-0">
                <div class="tm-card-head">
                    <h2 class="tm-card-title">Log Perintah Khusus Terbaru</h2>
                </div>
                <div class="table-responsive" style="max-height: 290px; overflow-y: auto;">
                    <table class="tm-table">
                        <thead>
                            <tr>
                                <th>Waktu &amp; Pengirim</th>
                                <th>Aksi</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($commandLogs as $log)
                                <tr>
                                    <td class="small">
                                        <div class="fw-semibold" style="color: #0f172a;">{{ $log->trustedNumber?->name ?? $log->phone_number }}</div>
                                        <div class="tm-mono" style="color: #64748b; font-size: 0.72rem;">{{ $log->created_at?->timezone('Asia/Jakarta')->format('d/m H:i') }}</div>
                                    </td>
                                    <td class="small">
                                        <span class="tm-mono fw-semibold">{{ $log->parsed_action }}</span>
                                        <div style="color: #475569;">{{ \Illuminate\Support\Str::limit($log->response_summary ?: $log->raw_message, 65) }}</div>
                                    </td>
                                    <td><span class="tm-pill is-{{ $log->execution_status }}">{{ str_replace('_', ' ', $log->execution_status) }}</span></td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="text-center py-3" style="color: #475569;">Belum ada aktivitas perintah khusus.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

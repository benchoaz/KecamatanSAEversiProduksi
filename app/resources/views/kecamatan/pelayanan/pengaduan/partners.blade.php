@extends('layouts.kecamatan')

@section('title', 'Direktori Mitra Tindak Lanjut Pengaduan')

@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600&display=swap" rel="stylesheet">
<style>
    .cp-scope {
        --cp-bg: #f8fafc;
        --cp-surface: #ffffff;
        --cp-subtle: #f1f5f9;
        --cp-ink: #0f172a;
        --cp-ink-2: #334155;
        --cp-muted: #475569;
        --cp-border: #e2e8f0;
        --cp-border-strong: #cbd5e1;
        --cp-accent: #0f5c4d;
        --cp-accent-hover: #0b473b;
        --cp-ok-ink: #166534;
        --cp-ok-bg: #f0fdf4;
        --cp-ok-border: #bbf7d0;
        --cp-err-ink: #991b1b;
        --cp-err-bg: #fef2f2;
        --cp-err-border: #fecaca;
        color: var(--cp-ink);
    }
    .cp-mono {
        font-family: 'IBM Plex Mono', ui-monospace, SFMono-Regular, Menlo, monospace;
        font-variant-numeric: tabular-nums;
    }
    .cp-header {
        border-bottom: 1px solid var(--cp-border);
        padding-bottom: 1rem;
        margin-bottom: 1.25rem;
    }
    .cp-title { font-size: 1.35rem; font-weight: 700; letter-spacing: -0.02em; margin: 0 0 0.2rem; color: var(--cp-ink); }
    .cp-sub { font-size: 0.84rem; color: var(--cp-muted); margin: 0; }
    .cp-ledger {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        border: 1px solid var(--cp-border);
        border-radius: 10px;
        overflow: hidden;
        background: var(--cp-surface);
        margin-bottom: 1.25rem;
    }
    @media (max-width: 767.98px) { .cp-ledger { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    .cp-ledger-cell { padding: 0.85rem 1rem; border-right: 1px solid var(--cp-border); border-bottom: 1px solid var(--cp-border); }
    .cp-ledger-cell:last-child { border-right: 0; }
    @media (min-width: 768px) { .cp-ledger-cell { border-bottom: 0; } }
    .cp-ledger-k { font-size: 0.7rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: var(--cp-muted); margin-bottom: 0.25rem; }
    .cp-ledger-v { font-size: 1.35rem; font-weight: 700; color: var(--cp-ink); line-height: 1.2; }
    .cp-card { background: var(--cp-surface); border: 1px solid var(--cp-border); border-radius: 10px; overflow: hidden; margin-bottom: 1.25rem; }
    .cp-card-head { padding: 0.9rem 1.15rem; border-bottom: 1px solid var(--cp-border); display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 0.75rem; }
    .cp-card-title { font-size: 0.95rem; font-weight: 700; margin: 0; color: var(--cp-ink); }
    .cp-card-body { padding: 1.15rem; }
    .cp-btn-primary {
        display: inline-flex; align-items: center; gap: 0.4rem; background: var(--cp-accent); color: #fff;
        border: 1px solid var(--cp-accent); border-radius: 6px; padding: 0.46rem 0.88rem; font-size: 0.8rem; font-weight: 600; cursor: pointer; text-decoration: none;
    }
    .cp-btn-primary:hover { background: var(--cp-accent-hover); border-color: var(--cp-accent-hover); color: #fff; }
    .cp-btn-secondary {
        display: inline-flex; align-items: center; gap: 0.35rem; background: var(--cp-surface); color: var(--cp-ink);
        border: 1px solid var(--cp-border-strong); border-radius: 6px; padding: 0.4rem 0.75rem; font-size: 0.77rem; font-weight: 600; cursor: pointer; text-decoration: none;
    }
    .cp-btn-secondary:hover { background: var(--cp-bg); border-color: var(--cp-ink-2); color: var(--cp-ink); }
    .cp-btn-danger {
        display: inline-flex; align-items: center; gap: 0.35rem; background: var(--cp-err-bg); color: var(--cp-err-ink);
        border: 1px solid var(--cp-err-border); border-radius: 6px; padding: 0.36rem 0.65rem; font-size: 0.75rem; font-weight: 600; cursor: pointer;
    }
    .cp-btn-danger:hover { background: #fee2e2; }
    .cp-input, .cp-select {
        width: 100%; background: var(--cp-surface); border: 1px solid var(--cp-border-strong); border-radius: 6px;
        color: var(--cp-ink); font-size: 0.83rem; padding: 0.46rem 0.68rem;
    }
    .cp-input:focus, .cp-select:focus { outline: none; border-color: var(--cp-accent); box-shadow: 0 0 0 3px rgba(15, 92, 77, 0.14); }
    .cp-label { display: block; font-size: 0.75rem; font-weight: 600; color: var(--cp-ink-2); margin-bottom: 0.28rem; }
    .cp-pill {
        display: inline-flex; align-items: center; font-size: 0.7rem; font-weight: 700; letter-spacing: 0.03em;
        padding: 0.18rem 0.48rem; border-radius: 4px; border: 1px solid var(--cp-border); background: var(--cp-subtle); color: var(--cp-ink-2); text-transform: uppercase;
    }
    .cp-pill.is-active { background: var(--cp-ok-bg); border-color: var(--cp-ok-border); color: var(--cp-ok-ink); }
    .cp-table { width: 100%; border-collapse: collapse; font-size: 0.81rem; }
    .cp-table th { background: var(--cp-bg); color: var(--cp-muted); font-size: 0.7rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; padding: 0.6rem 0.85rem; border-bottom: 1px solid var(--cp-border); text-align: left; }
    .cp-table td { padding: 0.72rem 0.85rem; border-bottom: 1px solid var(--cp-border); color: var(--cp-ink-2); vertical-align: top; }
    .cp-table tr:last-child td { border-bottom: 0; }
</style>
@endpush

@section('content')
<div class="container-fluid px-4 py-4 cp-scope">
    <div class="cp-header d-flex justify-content-between align-items-start flex-wrap gap-3">
        <div>
            <h1 class="cp-title">Direktori Mitra Tindak Lanjut Pengaduan</h1>
            <p class="cp-sub">Kelola kontak WhatsApp mitra lintas sektor (Kades, Polsek, Koramil, Puskesmas, Bidan Desa, KUA, Diknas, MUI, dan mitra tambahan) untuk disposisi cepat 1 klik.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('kecamatan.pelayanan.pengaduan') }}" class="cp-btn-secondary">
                <i class="fas fa-arrow-left"></i> Daftar Pengaduan
            </a>
            <button type="button" class="cp-btn-primary" data-bs-toggle="collapse" data-bs-target="#cpAddPartnerBox">
                <i class="fas fa-plus"></i> Tambah Mitra Wilayah
            </button>
        </div>
    </div>

    @if($errors->any())
        <div class="alert alert-danger border-0 py-2 px-3 small mb-3">
            <strong>Periksa kembali isian berikut:</strong>
            <ul class="mb-0 mt-1 ps-3">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="cp-ledger">
        <div class="cp-ledger-cell">
            <div class="cp-ledger-k">Total Mitra Terdaftar</div>
            <div class="cp-ledger-v cp-mono">{{ $metrics['total'] }}</div>
        </div>
        <div class="cp-ledger-cell">
            <div class="cp-ledger-k">Mitra Aktif</div>
            <div class="cp-ledger-v cp-mono">{{ $metrics['active'] }}</div>
        </div>
        <div class="cp-ledger-cell">
            <div class="cp-ledger-k">Mitra Tingkat Desa</div>
            <div class="cp-ledger-v cp-mono">{{ $metrics['desa_level'] }}</div>
        </div>
        <div class="cp-ledger-cell">
            <div class="cp-ledger-k">Total Disposisi Terkirim</div>
            <div class="cp-ledger-v cp-mono">{{ $metrics['dispositions'] }}</div>
        </div>
    </div>

    {{-- Form Tambah Mitra --}}
    <div class="collapse {{ $errors->any() ? 'show' : '' }}" id="cpAddPartnerBox">
        <div class="cp-card">
            <div class="cp-card-head">
                <h2 class="cp-card-title">Tambah Kontak Mitra Baru</h2>
            </div>
            <div class="cp-card-body" style="background: #f8fafc;">
                <form action="{{ route('kecamatan.pelayanan.pengaduan.partners.store') }}" method="POST">
                    @csrf
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="cp-label">Kategori Mitra</label>
                            <select name="role_type" id="cpRoleSelect" class="cp-select" required onchange="document.getElementById('cpCustomRoleWrap').style.display = this.value === '__custom__' ? 'block' : 'none';">
                                @foreach($allRoles as $rKey => $rLabel)
                                    <option value="{{ $rKey }}" @selected(old('role_type') === $rKey)>{{ $rLabel }}</option>
                                @endforeach
                                <option value="__custom__" @selected(old('role_type') === '__custom__')>+ Tambah Kategori Baru (PLN, PDAM, PKH, dll.)</option>
                            </select>
                        </div>
                        <div class="col-md-4" id="cpCustomRoleWrap" style="display: {{ old('role_type') === '__custom__' ? 'block' : 'none' }};">
                            <label class="cp-label">Nama Kategori Baru</label>
                            <input type="text" name="custom_role_label" value="{{ old('custom_role_label') }}" class="cp-input" placeholder="Mis. Pendamping PKH / PLN / PDAM">
                        </div>
                        <div class="col-md-4">
                            <label class="cp-label">Desa (Khusus Kades / Bidan Desa / Kadus)</label>
                            <select name="desa_id" class="cp-select">
                                <option value="">Se-Kecamatan (Lintas Desa)</option>
                                @foreach($desas as $d)
                                    <option value="{{ $d->id }}" @selected((string) old('desa_id') === (string) $d->id)>Desa {{ $d->nama_desa }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="cp-label">Nama Pejabat / Petugas</label>
                            <input type="text" name="name" value="{{ old('name') }}" class="cp-input" required placeholder="Mis. Bpk. H. Ahmad / Piket Polsek {{ appProfile()->short_region_name }}">
                        </div>
                        <div class="col-md-4">
                            <label class="cp-label">Instansi / Unit</label>
                            <input type="text" name="institution_name" value="{{ old('institution_name') }}" class="cp-input" required placeholder="Mis. Pemdes {{ appProfile()->sampleDesaNames(1)[0] ?? 'Sukamaju' }} / Polsek {{ appProfile()->short_region_name }} / Puskesmas">
                        </div>
                        <div class="col-md-2">
                            <label class="cp-label">No. WhatsApp Utama</label>
                            <input type="text" name="whatsapp_number" value="{{ old('whatsapp_number') }}" class="cp-input cp-mono" required placeholder="0812xxxxxxxx">
                        </div>
                        <div class="col-md-2">
                            <label class="cp-label">WA Cadangan (Opsional)</label>
                            <input type="text" name="secondary_whatsapp" value="{{ old('secondary_whatsapp') }}" class="cp-input cp-mono" placeholder="0813xxxxxxxx">
                        </div>
                        <div class="col-md-8">
                            <label class="cp-label">Catatan (Opsional)</label>
                            <input type="text" name="notes" value="{{ old('notes') }}" class="cp-input" placeholder="Mis. Kontak piket 24 jam atau bidang khusus">
                        </div>
                        <div class="col-md-4 d-flex align-items-end justify-content-between gap-2">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="working_hours_only" value="1" id="cpWorkHours" @checked(old('working_hours_only'))>
                                <label class="form-check-label small" for="cpWorkHours">Pengingat jam kerja saja</label>
                            </div>
                            <button type="submit" class="cp-btn-primary">Simpan Mitra</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Filter & Tabel --}}
    <div class="cp-card">
        <div class="cp-card-head">
            <h2 class="cp-card-title">Daftar Mitra Wilayah</h2>
            <form action="{{ route('kecamatan.pelayanan.pengaduan.partners.index') }}" method="GET" class="d-flex flex-wrap gap-2">
                <input type="text" name="search" value="{{ $search }}" class="cp-input" style="width: 200px;" placeholder="Cari nama / instansi / WA...">
                <select name="role" class="cp-select" style="width: 190px;">
                    <option value="">Semua Kategori</option>
                    @foreach($allRoles as $rKey => $rLabel)
                        <option value="{{ $rKey }}" @selected($roleFilter === $rKey)>{{ $rLabel }}</option>
                    @endforeach
                </select>
                <select name="desa_id" class="cp-select" style="width: 170px;">
                    <option value="">Semua Wilayah</option>
                    @foreach($desas as $d)
                        <option value="{{ $d->id }}" @selected((string) $desaFilter === (string) $d->id)>Desa {{ $d->nama_desa }}</option>
                    @endforeach
                </select>
                <button type="submit" class="cp-btn-secondary">Filter</button>
                @if($search !== '' || $roleFilter !== '' || $desaFilter)
                    <a href="{{ route('kecamatan.pelayanan.pengaduan.partners.index') }}" class="cp-btn-secondary">Reset</a>
                @endif
            </form>
        </div>

        <div class="table-responsive">
            <table class="cp-table">
                <thead>
                    <tr>
                        <th>Kategori &amp; Wilayah</th>
                        <th>Nama &amp; Instansi</th>
                        <th>WhatsApp</th>
                        <th>Status</th>
                        <th style="text-align: right;">Disposisi</th>
                        <th style="text-align: right; width: 240px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($partners as $p)
                        <tr>
                            <td>
                                <div class="fw-semibold" style="color: #0f172a;">{{ $p->role_label }}</div>
                                <div class="small" style="color: #475569;">{{ $p->desa ? 'Desa '.$p->desa->nama_desa : 'Se-Kecamatan' }}</div>
                            </td>
                            <td>
                                <div class="fw-semibold" style="color: #0f172a;">{{ $p->name }}</div>
                                <div class="small" style="color: #475569;">{{ $p->institution_name }}</div>
                                @if($p->notes)
                                    <div class="small" style="color: #64748b;">{{ $p->notes }}</div>
                                @endif
                                <div class="collapse mt-2" id="cpEdit{{ $p->id }}">
                                    <form action="{{ route('kecamatan.pelayanan.pengaduan.partners.update', $p->id) }}" method="POST" class="p-2 border rounded" style="background:#f8fafc;">
                                        @csrf
                                        @method('PUT')
                                        <div class="row g-2">
                                            <div class="col-md-6">
                                                <label class="cp-label">Nama Pejabat / Petugas</label>
                                                <input type="text" name="name" value="{{ $p->name }}" class="cp-input" required>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="cp-label">Instansi / Unit</label>
                                                <input type="text" name="institution_name" value="{{ $p->institution_name }}" class="cp-input" required>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="cp-label">WA Utama</label>
                                                <input type="text" name="whatsapp_number" value="{{ $p->whatsapp_number }}" class="cp-input cp-mono" required>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="cp-label">WA Cadangan</label>
                                                <input type="text" name="secondary_whatsapp" value="{{ $p->secondary_whatsapp }}" class="cp-input cp-mono">
                                            </div>
                                            <div class="col-md-4">
                                                <label class="cp-label">Desa</label>
                                                <select name="desa_id" class="cp-select">
                                                    <option value="">Se-Kecamatan</option>
                                                    @foreach($desas as $d)
                                                        <option value="{{ $d->id }}" @selected($p->desa_id == $d->id)>Desa {{ $d->nama_desa }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-12 d-flex justify-content-between align-items-center mt-1">
                                                <div class="form-check">
                                                    <input class="form-check-input" type="checkbox" name="working_hours_only" value="1" id="cpWh{{ $p->id }}" @checked($p->working_hours_only)>
                                                    <label class="form-check-label small" for="cpWh{{ $p->id }}">Jam kerja saja</label>
                                                </div>
                                                <div class="d-flex gap-1">
                                                    <button type="button" class="cp-btn-secondary" data-bs-toggle="collapse" data-bs-target="#cpEdit{{ $p->id }}">Batal</button>
                                                    <button type="submit" class="cp-btn-primary">Simpan</button>
                                                </div>
                                            </div>
                                        </div>
                                    </form>
                                </div>
                            </td>
                            <td class="cp-mono small">
                                <div>{{ $p->whatsapp_number }}</div>
                                @if($p->secondary_whatsapp)
                                    <div style="color: #64748b;">Cad: {{ $p->secondary_whatsapp }}</div>
                                @endif
                            </td>
                            <td>
                                <span class="cp-pill {{ $p->is_active ? 'is-active' : '' }}">{{ $p->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                            </td>
                            <td class="cp-mono text-end fw-semibold">{{ $p->dispositions_count }}</td>
                            <td class="text-end">
                                <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                                    <button type="button" class="cp-btn-secondary" data-bs-toggle="collapse" data-bs-target="#cpEdit{{ $p->id }}">Edit</button>
                                    <form action="{{ route('kecamatan.pelayanan.pengaduan.partners.test-wa', $p->id) }}" method="POST" class="m-0">
                                        @csrf
                                        <button type="submit" class="cp-btn-secondary" title="Kirim pesan uji WA">Tes WA</button>
                                    </form>
                                    <form action="{{ route('kecamatan.pelayanan.pengaduan.partners.toggle', $p->id) }}" method="POST" class="m-0">
                                        @csrf
                                        <button type="submit" class="cp-btn-secondary">{{ $p->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                    </form>
                                    <form action="{{ route('kecamatan.pelayanan.pengaduan.partners.destroy', $p->id) }}" method="POST" class="m-0" onsubmit="return confirm('Hapus mitra {{ $p->name }}?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="cp-btn-danger">Hapus</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center py-4" style="color: #475569;">
                                Belum ada mitra wilayah terdaftar. Klik <strong>Tambah Mitra Wilayah</strong> untuk mendaftarkan Kades, Polsek, Koramil, Puskesmas, Bidan Desa, KUA, Diknas, MUI, atau mitra lainnya.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($partners->hasPages())
            <div class="px-3 py-2 border-top">{{ $partners->links() }}</div>
        @endif
    </div>
</div>
@endsection

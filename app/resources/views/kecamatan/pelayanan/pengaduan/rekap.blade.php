@extends('layouts.kecamatan')

@section('title', 'Rekap Laporan Pengaduan Masyarakat')

@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600&display=swap" rel="stylesheet">
<style>
    .rk-scope {
        --rk-bg: #f8fafc; --rk-surface: #ffffff; --rk-ink: #0f172a; --rk-ink-2: #334155;
        --rk-muted: #475569; --rk-border: #e2e8f0; --rk-accent: #0f5c4d; color: var(--rk-ink);
    }
    .rk-mono { font-family: 'IBM Plex Mono', ui-monospace, monospace; font-variant-numeric: tabular-nums; }
    .rk-ledger { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); border: 1px solid var(--rk-border); border-radius: 10px; overflow: hidden; background: var(--rk-surface); margin-bottom: 1.25rem; }
    @media (max-width: 767.98px) { .rk-ledger { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    .rk-cell { padding: 0.9rem 1rem; border-right: 1px solid var(--rk-border); border-bottom: 1px solid var(--rk-border); }
    .rk-cell:last-child { border-right: 0; }
    @media (min-width: 768px) { .rk-cell { border-bottom: 0; } }
    .rk-k { font-size: 0.7rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: var(--rk-muted); margin-bottom: 0.2rem; }
    .rk-v { font-size: 1.4rem; font-weight: 700; color: var(--rk-ink); line-height: 1.2; }
    .rk-card { background: var(--rk-surface); border: 1px solid var(--rk-border); border-radius: 10px; overflow: hidden; margin-bottom: 1.25rem; }
    .rk-head { padding: 0.85rem 1.1rem; border-bottom: 1px solid var(--rk-border); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.6rem; }
    .rk-table { width: 100%; border-collapse: collapse; font-size: 0.82rem; }
    .rk-table th { background: var(--rk-bg); color: var(--rk-muted); font-size: 0.7rem; font-weight: 700; text-transform: uppercase; padding: 0.6rem 0.85rem; border-bottom: 1px solid var(--rk-border); text-align: left; }
    .rk-table td { padding: 0.68rem 0.85rem; border-bottom: 1px solid var(--rk-border); color: var(--rk-ink-2); }
    .rk-table tr:last-child td { border-bottom: 0; }
    @media print { .no-print { display: none !important; } }
</style>
@endpush

@section('content')
<div class="container-fluid px-4 py-4 rk-scope">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 pb-3 mb-3 border-bottom">
        <div>
            <h1 class="h4 fw-bold mb-1" style="letter-spacing: -0.02em;">Rekap Laporan Pengaduan Masyarakat</h1>
            <p class="small mb-0" style="color: #475569;">Periode <span class="rk-mono fw-semibold">{{ $from }}</span> s.d. <span class="rk-mono fw-semibold">{{ $to }}</span> — Kinerja SLA, sebaran desa, dan respons mitra wilayah.</p>
        </div>
        <div class="d-flex flex-wrap gap-2 no-print">
            <a href="{{ route('kecamatan.pelayanan.pengaduan') }}" class="btn btn-sm btn-outline-secondary">Kembali</a>
            <a href="{{ route('kecamatan.pelayanan.pengaduan.rekap.csv', array_filter(['from' => $from, 'to' => $to, 'desa_id' => $desaId, 'urgency' => $urgency])) }}" class="btn btn-sm btn-outline-dark fw-semibold">Ekspor CSV (Excel)</a>
            <button type="button" class="btn btn-sm btn-dark fw-semibold" onclick="window.print()">Cetak / PDF</button>
        </div>
    </div>

    {{-- Filter Bar --}}
    <form action="{{ route('kecamatan.pelayanan.pengaduan.rekap') }}" method="GET" class="rk-card p-3 no-print">
        <div class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">Dari Tanggal</label>
                <input type="date" name="from" value="{{ $from }}" class="form-control form-control-sm rk-mono">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">Sampai Tanggal</label>
                <input type="date" name="to" value="{{ $to }}" class="form-control form-control-sm rk-mono">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">Desa</label>
                <select name="desa_id" class="form-select form-select-sm">
                    <option value="">Semua Desa</option>
                    @foreach($desas as $d)
                        <option value="{{ $d->id }}" @selected((string) $desaId === (string) $d->id)>Desa {{ $d->nama_desa }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Urgensi</label>
                <select name="urgency" class="form-select form-select-sm">
                    <option value="">Semua</option>
                    <option value="darurat" @selected($urgency === 'darurat')>Darurat</option>
                    <option value="tinggi" @selected($urgency === 'tinggi')>Tinggi</option>
                    <option value="normal" @selected($urgency === 'normal')>Normal</option>
                </select>
            </div>
            <div class="col-md-1">
                <button type="submit" class="btn btn-sm btn-dark w-100 fw-semibold">Terapkan</button>
            </div>
        </div>
    </form>

    {{-- 4-Column Executive KPI Ledger --}}
    <div class="rk-ledger">
        <div class="rk-cell">
            <div class="rk-k">Total Pengaduan</div>
            <div class="rk-v rk-mono">{{ $total }}</div>
            <div class="small" style="color:#475569;">Selesai: {{ $selesai }} · Proses: {{ $diproses }} · Tunggu: {{ $menunggu }}</div>
        </div>
        <div class="rk-cell">
            <div class="rk-k">Kepatuhan SLA</div>
            <div class="rk-v rk-mono">{{ $slaPct }}%</div>
            <div class="small" style="color:#475569;">Lewat SLA: {{ $overdueCount }} aduan</div>
        </div>
        <div class="rk-cell">
            <div class="rk-k">Rata-Rata Respons Pertama</div>
            <div class="rk-v rk-mono">{{ $avgFirstRespMins !== null ? ($avgFirstRespMins >= 60 ? round($avgFirstRespMins / 60, 1).' jam' : $avgFirstRespMins.' mnt') : '—' }}</div>
            <div class="small" style="color:#475569;">Target normal &le; 6 jam</div>
        </div>
        <div class="rk-cell">
            <div class="rk-k">Aduan Sensitif &amp; Rating</div>
            <div class="rk-v rk-mono">{{ $avgRating !== null ? $avgRating.'/5' : '—' }}</div>
            <div class="small" style="color:#475569;">Jalur Rahasia Pimpinan: {{ $sensitifCount }} (agregat)</div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="rk-card">
                <div class="rk-head"><h2 class="h6 fw-bold mb-0">Sebaran Pengaduan per Desa</h2></div>
                <div class="table-responsive">
                    <table class="rk-table">
                        <thead><tr><th>Desa / Wilayah</th><th class="text-end">Total</th><th class="text-end">Selesai</th><th class="text-end">SLA Lewat</th></tr></thead>
                        <tbody>
                            @forelse($byDesa as $desaName => $row)
                                <tr>
                                    <td class="fw-semibold">{{ $desaName }}</td>
                                    <td class="text-end rk-mono">{{ $row['total'] }}</td>
                                    <td class="text-end rk-mono">{{ $row['selesai'] }}</td>
                                    <td class="text-end rk-mono">{{ $row['terlambat'] }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center py-3">Tidak ada pengaduan pada periode ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="rk-card">
                <div class="rk-head"><h2 class="h6 fw-bold mb-0">Kinerja Respons Mitra Wilayah</h2></div>
                <div class="table-responsive">
                    <table class="rk-table">
                        <thead><tr><th>Mitra Wilayah</th><th class="text-end">Disposisi</th><th class="text-end">Selesai</th><th class="text-end">Rata2 Ack</th></tr></thead>
                        <tbody>
                            @forelse($byPartner as $pName => $row)
                                <tr>
                                    <td class="fw-semibold">{{ $pName }}</td>
                                    <td class="text-end rk-mono">{{ $row['total'] }}</td>
                                    <td class="text-end rk-mono">{{ $row['selesai'] }}</td>
                                    <td class="text-end rk-mono">{{ $row['avg_ack_mins'] !== null ? ($row['avg_ack_mins'] >= 60 ? round($row['avg_ack_mins'] / 60, 1).' j' : $row['avg_ack_mins'].' m') : '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center py-3">Belum ada disposisi mitra pada periode ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

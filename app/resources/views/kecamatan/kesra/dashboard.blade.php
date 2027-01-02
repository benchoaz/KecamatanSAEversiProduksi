@extends('layouts.kecamatan')

@section('title', 'Dashboard Kesejahteraan Rakyat')

@section('content')
    @php
        $waitingCount = (int) ($stats['waiting'] ?? 0);
        $returnedCount = (int) ($stats['returned'] ?? 0);
        $reviewedCount = (int) ($stats['reviewed'] ?? 0);
    @endphp

    <div class="civic-module-shell">
        {{-- Page Header + Utility Action (Export Paket Audit in Header, not Red Orphan Card) --}}
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 pb-3 mb-4 border-bottom border-slate-200">
            <div>
                <h1 class="h4 fw-bold text-slate-900 mb-1">Dashboard Kesejahteraan Rakyat</h1>
                <p class="text-slate-600 small mb-0">Pemantauan bidang pelayanan dan pemberdayaan sosial (Pasal 439) {{ appProfile()->full_region_name }}.</p>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <a href="{{ route('kecamatan.kesra.export', ['desa_id' => request('desa_id')]) }}"
                    class="btn btn-civic-secondary btn-sm">
                    <i class="fas fa-file-zipper me-1"></i> Unduh Paket Audit (PDF ZIP)
                </a>
            </div>
        </div>

        {{-- Summary KPI Row (Glanceable Numbers First + WCAG AA Contrast) --}}
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="civic-kpi-card h-100 d-flex flex-column">
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <span class="civic-kpi-label">Menunggu Telaah</span>
                        <span class="civic-kpi-icon civic-icon-indigo" aria-hidden="true">
                            <i class="fas fa-file-import"></i>
                        </span>
                    </div>
                    <div class="d-flex align-items-baseline gap-2 mb-2">
                        <span class="civic-kpi-value">{{ number_format($waitingCount) }}</span>
                        <span class="small fw-semibold text-slate-500">Laporan</span>
                    </div>
                    <p class="text-slate-600 small mb-4 flex-grow-1">
                        Laporan desa yang perlu ditinjau kelengkapan administrasinya sebelum validasi.
                    </p>
                    <a href="{{ route('kecamatan.kesra.bansos.index') }}" class="btn btn-civic-action-indigo btn-sm w-100">
                        Buka Daftar Telaah <i class="fas fa-arrow-right ms-1"></i>
                    </a>
                </div>
            </div>

            <div class="col-md-4">
                <div class="civic-kpi-card h-100 d-flex flex-column">
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <span class="civic-kpi-label">Dikembalikan</span>
                        <span class="civic-kpi-icon civic-icon-amber" aria-hidden="true">
                            <i class="fas fa-rotate-left"></i>
                        </span>
                    </div>
                    <div class="d-flex align-items-baseline gap-2 mb-2">
                        <span class="civic-kpi-value">{{ number_format($returnedCount) }}</span>
                        <span class="small fw-semibold text-slate-500">Laporan</span>
                    </div>
                    <p class="text-slate-600 small mb-4 flex-grow-1">
                        Laporan yang memerlukan perbaikan dokumen atau kelengkapan data dari pihak desa.
                    </p>
                    <a href="{{ route('kecamatan.kesra.bansos.index') }}" class="btn btn-civic-action-amber btn-sm w-100">
                        Lihat Perbaikan <i class="fas fa-arrow-right ms-1"></i>
                    </a>
                </div>
            </div>

            <div class="col-md-4">
                <div class="civic-kpi-card h-100 d-flex flex-column">
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <span class="civic-kpi-label">Direkomendasikan</span>
                        <span class="civic-kpi-icon civic-icon-emerald" aria-hidden="true">
                            <i class="fas fa-check-double"></i>
                        </span>
                    </div>
                    <div class="d-flex align-items-baseline gap-2 mb-2">
                        <span class="civic-kpi-value">{{ number_format($reviewedCount) }}</span>
                        <span class="small fw-semibold text-slate-500">Selesai</span>
                    </div>
                    <p class="text-slate-600 small mb-4 flex-grow-1">
                        Laporan yang telah tervalidasi dan diteruskan ke tingkat pimpinan/Camat.
                    </p>
                    <a href="{{ route('kecamatan.kesra.rekomendasi.index') }}" class="btn btn-civic-action-emerald btn-sm w-100">
                        Daftar Rekomendasi <i class="fas fa-arrow-right ms-1"></i>
                    </a>
                </div>
            </div>
        </div>

        {{-- Monitoring Table --}}
        <div class="civic-panel">
            <div class="civic-panel-header d-flex justify-content-between align-items-center gap-2">
                <div>
                    <h2 class="h6 fw-bold text-slate-900 mb-0">Laporan Terbaru Bidang Kesra</h2>
                    <span class="text-slate-500 small">10 pengajuan terakhir dari desa pada bidang kesejahteraan rakyat</span>
                </div>
                <a href="{{ route('kecamatan.kesra.bansos.index') }}" class="btn btn-civic-ghost btn-sm">
                    Lihat Semua <i class="fas fa-arrow-right ms-1"></i>
                </a>
            </div>
            <div class="table-responsive">
                <table class="table civic-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th class="ps-4">Asal Desa</th>
                            <th>Program / Aspek</th>
                            <th class="text-center">Tahun</th>
                            <th class="text-center">Status</th>
                            <th class="text-end pe-4">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($recentSubmissions as $s)
                            <tr>
                                <td class="ps-4">
                                    <div class="fw-semibold text-slate-900">Desa {{ optional($s->desa)->nama_desa ?? '-' }}</div>
                                    <div class="text-slate-500 small">{{ $s->created_at->diffForHumans() }}</div>
                                </td>
                                <td>
                                    <div class="fw-semibold text-slate-800">{{ optional($s->aspek)->nama_aspek ?? '-' }}</div>
                                    <div class="small text-slate-500">Verifikasi Bidang Kesejahteraan</div>
                                </td>
                                <td class="text-center">
                                    <span class="civic-pill civic-pill-neutral civic-num">{{ $s->tahun }}</span>
                                </td>
                                <td class="text-center">
                                    @php
                                        $statusMap = [
                                            'submitted' => ['label' => 'Menunggu Telaah', 'class' => 'civic-pill-indigo'],
                                            'reviewed' => ['label' => 'Direkomendasikan', 'class' => 'civic-pill-emerald'],
                                            'approved' => ['label' => 'Disetujui', 'class' => 'civic-pill-emerald'],
                                            'returned' => ['label' => 'Dikembalikan', 'class' => 'civic-pill-amber'],
                                        ];
                                        $meta = $statusMap[$s->status] ?? ['label' => ucfirst((string) $s->status), 'class' => 'civic-pill-neutral'];
                                    @endphp
                                    <span class="civic-pill {{ $meta['class'] }}">{{ $meta['label'] }}</span>
                                </td>
                                <td class="text-end pe-4">
                                    <a href="{{ route('kecamatan.verifikasi.show', $s->uuid) }}"
                                        class="btn btn-civic-ghost btn-sm"
                                        title="Buka detail verifikasi">
                                        Detail <i class="fas fa-chevron-right ms-1 small"></i>
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center py-5 px-4">
                                    <div class="civic-empty-icon mx-auto mb-3">
                                        <i class="fas fa-inbox"></i>
                                    </div>
                                    <div class="fw-semibold text-slate-800 mb-1">Antrian Laporan Kosong</div>
                                    <p class="text-slate-500 small mb-0">Belum ada laporan masuk untuk bidang kesejahteraan rakyat saat ini.</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection

@push('styles')
    <style>
        .civic-module-shell {
            max-width: 1440px;
        }
        .civic-num,
        .civic-kpi-value {
            font-variant-numeric: tabular-nums;
        }
        .civic-kpi-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 1.25rem;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }
        .civic-kpi-card:hover {
            border-color: #cbd5e1;
            box-shadow: 0 4px 12px rgba(15, 23, 42, 0.04);
        }
        .civic-kpi-label {
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            color: #475569;
        }
        .civic-kpi-value {
            font-size: 1.875rem;
            font-weight: 700;
            line-height: 1.15;
            color: #0f172a;
        }
        .civic-kpi-icon {
            width: 36px;
            height: 36px;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.95rem;
            flex-shrink: 0;
        }
        .civic-icon-indigo { background: #eef2ff; color: #4338ca; }
        .civic-icon-amber { background: #fffbeb; color: #b45309; }
        .civic-icon-emerald { background: #ecfdf5; color: #047857; }

        /* WCAG AA Action Buttons (> 4.5:1 text contrast on light bg) */
        .btn-civic-action-indigo {
            background: #ffffff;
            color: #3730a3 !important;
            border: 1px solid #c7d2fe;
            border-radius: 8px;
            font-weight: 600;
            padding: 0.5rem 0.9rem;
        }
        .btn-civic-action-indigo:hover {
            background: #eef2ff;
            border-color: #818cf8;
            color: #312e81 !important;
        }
        .btn-civic-action-amber {
            background: #ffffff;
            color: #92400e !important;
            border: 1px solid #fcd34d;
            border-radius: 8px;
            font-weight: 600;
            padding: 0.5rem 0.9rem;
        }
        .btn-civic-action-amber:hover {
            background: #fffbeb;
            border-color: #f59e0b;
            color: #78350f !important;
        }
        .btn-civic-action-emerald {
            background: #ffffff;
            color: #065f46 !important;
            border: 1px solid #a7f3d0;
            border-radius: 8px;
            font-weight: 600;
            padding: 0.5rem 0.9rem;
        }
        .btn-civic-action-emerald:hover {
            background: #ecfdf5;
            border-color: #34d399;
            color: #064e3b !important;
        }
        .btn-civic-secondary {
            background: #ffffff;
            color: #1e293b !important;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font-weight: 600;
            padding: 0.45rem 0.85rem;
        }
        .btn-civic-secondary:hover {
            background: #f8fafc;
            border-color: #94a3b8;
            color: #0f172a !important;
        }
        .btn-civic-ghost {
            background: transparent;
            color: #334155 !important;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            font-weight: 600;
            padding: 0.35rem 0.75rem;
        }
        .btn-civic-ghost:hover {
            background: #f8fafc;
            border-color: #cbd5e1;
            color: #0f172a !important;
        }

        .civic-panel {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            overflow: hidden;
        }
        .civic-panel-header {
            padding: 1rem 1.25rem;
            border-bottom: 1px solid #f1f5f9;
            background: #ffffff;
        }
        .civic-table thead th {
            background: #f8fafc !important;
            color: #475569 !important;
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            border-bottom: 1px solid #e2e8f0 !important;
            padding-top: 0.75rem;
            padding-bottom: 0.75rem;
        }
        .civic-table tbody td {
            border-bottom: 1px solid #f1f5f9;
            padding-top: 0.85rem;
            padding-bottom: 0.85rem;
            font-size: 0.875rem;
        }
        .civic-table tbody tr:last-child td {
            border-bottom: none;
        }
        .civic-pill {
            display: inline-flex;
            align-items: center;
            padding: 0.25rem 0.65rem;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 700;
            border: 1px solid transparent;
        }
        .civic-pill-indigo { background: #eef2ff; color: #3730a3; border-color: #c7d2fe; }
        .civic-pill-amber { background: #fffbeb; color: #92400e; border-color: #fde68a; }
        .civic-pill-emerald { background: #ecfdf5; color: #065f46; border-color: #a7f3d0; }
        .civic-pill-neutral { background: #f8fafc; color: #475569; border-color: #e2e8f0; }

        .civic-empty-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            color: #94a3b8;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
        }
    </style>
@endpush

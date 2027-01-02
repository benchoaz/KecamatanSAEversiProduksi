@extends('layouts.kecamatan')

@section('title', 'Dashboard Trantibum')

@section('content')
    @php
        $totalKejadian = (int) ($stats['total_kejadian'] ?? 0);
        $kejadianBulanIni = (int) ($stats['kejadian_bulan_ini'] ?? 0);
        $totalRelawan = (int) ($stats['total_relawan'] ?? 0);
        $desaTerdampak = (int) ($stats['desa_terdampak'] ?? 0);
        $hasActiveMonthIncident = $kejadianBulanIni > 0;
    @endphp

    <div class="civic-module-shell">
        {{-- Page Header --}}
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 pb-3 mb-4 border-bottom border-slate-200">
            <div>
                <h1 class="h4 fw-bold text-slate-900 mb-1">Dashboard Trantibum &amp; Linmas</h1>
                <p class="text-slate-600 small mb-0">Pemantauan ketentraman, ketertiban umum, dan kesiapsiagaan relawan wilayah {{ appProfile()->full_region_name }}.</p>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <a href="{{ route('kecamatan.trantibum.emergency.index') }}" class="btn btn-civic-secondary btn-sm">
                    <i class="fas fa-phone-volume me-1"></i> Kontak Darurat
                </a>
                <a href="{{ route('kecamatan.trantibum.export') }}" class="btn btn-civic-secondary btn-sm">
                    <i class="fas fa-file-arrow-down me-1"></i> Export Data
                </a>
            </div>
        </div>

        {{-- KPI Summary Row (60-30-10 Civic Neutral + Conditional Semantic Accent) --}}
        <div class="row g-3 mb-4">
            <div class="col-xl-3 col-sm-6">
                <div class="civic-kpi-card h-100">
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <span class="civic-kpi-label">Total Kejadian</span>
                        <span class="civic-kpi-icon civic-icon-slate" aria-hidden="true">
                            <i class="fas fa-clipboard-list"></i>
                        </span>
                    </div>
                    <div class="civic-kpi-value">{{ number_format($totalKejadian) }}</div>
                    <div class="civic-kpi-meta">Akumulasi seluruh laporan tercatat</div>
                </div>
            </div>

            <div class="col-xl-3 col-sm-6">
                <div class="civic-kpi-card h-100 {{ $hasActiveMonthIncident ? 'civic-kpi-alert' : '' }}">
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <span class="civic-kpi-label">Kejadian Bulan Ini</span>
                        <span class="civic-kpi-icon {{ $hasActiveMonthIncident ? 'civic-icon-danger' : 'civic-icon-emerald' }}" aria-hidden="true">
                            <i class="fas {{ $hasActiveMonthIncident ? 'fa-triangle-exclamation' : 'fa-circle-check' }}"></i>
                        </span>
                    </div>
                    <div class="civic-kpi-value {{ $hasActiveMonthIncident ? 'text-civic-danger' : '' }}">{{ number_format($kejadianBulanIni) }}</div>
                    <div class="civic-kpi-meta">
                        @if($hasActiveMonthIncident)
                            <span class="civic-status-dot civic-dot-danger"></span> Perlu pemantauan aktif bulan ini
                        @else
                            <span class="civic-status-dot civic-dot-emerald"></span> Kondisi wilayah kondusif
                        @endif
                    </div>
                </div>
            </div>

            <div class="col-xl-3 col-sm-6">
                <div class="civic-kpi-card h-100">
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <span class="civic-kpi-label">Relawan Aktif</span>
                        <span class="civic-kpi-icon civic-icon-emerald" aria-hidden="true">
                            <i class="fas fa-users-cog"></i>
                        </span>
                    </div>
                    <div class="civic-kpi-value">{{ number_format($totalRelawan) }}</div>
                    <div class="civic-kpi-meta">Personil siaga desa terdaftar</div>
                </div>
            </div>

            <div class="col-xl-3 col-sm-6">
                <div class="civic-kpi-card h-100">
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <span class="civic-kpi-label">Desa Terdampak</span>
                        <span class="civic-kpi-icon civic-icon-indigo" aria-hidden="true">
                            <i class="fas fa-map-location-dot"></i>
                        </span>
                    </div>
                    <div class="civic-kpi-value">{{ number_format($desaTerdampak) }}</div>
                    <div class="civic-kpi-meta">Wilayah desa memiliki catatan kejadian</div>
                </div>
            </div>
        </div>

        {{-- Main Monitoring Content (Balanced Height Grid) --}}
        <div class="row g-4 align-items-stretch">
            <div class="col-lg-8">
                <div class="civic-panel h-100 d-flex flex-column">
                    <div class="civic-panel-header d-flex justify-content-between align-items-center gap-2">
                        <div>
                            <h2 class="h6 fw-bold text-slate-900 mb-0">Laporan Kejadian Terbaru</h2>
                            <span class="text-slate-500 small">5 catatan trantibum terakhir dari seluruh desa</span>
                        </div>
                        <a href="{{ route('kecamatan.trantibum.kejadian') }}" class="btn btn-civic-ghost btn-sm">
                            Lihat Semua <i class="fas fa-arrow-right ms-1"></i>
                        </a>
                    </div>
                    <div class="table-responsive flex-grow-1">
                        <table class="table civic-table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th class="ps-4">Desa</th>
                                    <th>Kategori</th>
                                    <th>Kejadian</th>
                                    <th class="pe-4 text-end">Waktu</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($recent_incidents as $incident)
                                    <tr>
                                        <td class="ps-4">
                                            <span class="fw-semibold text-slate-900">{{ optional($incident->desa)->nama_desa ?? '-' }}</span>
                                        </td>
                                        <td>
                                            @if($incident->kategori == 'Bencana Alam')
                                                <span class="civic-pill civic-pill-danger">Bencana Alam</span>
                                            @elseif($incident->kategori == 'Kriminalitas')
                                                <span class="civic-pill civic-pill-slate">Kriminalitas</span>
                                            @elseif($incident->kategori == 'Ketertiban Umum')
                                                <span class="civic-pill civic-pill-amber">Ketertiban Umum</span>
                                            @else
                                                <span class="civic-pill civic-pill-neutral">{{ $incident->kategori }}</span>
                                            @endif
                                        </td>
                                        <td class="text-slate-700">{{ $incident->jenis_kejadian }}</td>
                                        <td class="pe-4 text-end text-slate-500 small civic-num">
                                            {{ optional($incident->waktu_kejadian)->diffForHumans() ?? '-' }}
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="text-center py-5 px-4">
                                            <div class="civic-empty-icon mx-auto mb-3">
                                                <i class="fas fa-shield-halved"></i>
                                            </div>
                                            <div class="fw-semibold text-slate-800 mb-1">Belum Ada Laporan Kejadian</div>
                                            <p class="text-slate-500 small mb-0">Situasi ketentraman dan ketertiban wilayah tercatat aman. Laporan dari desa akan muncul di tabel ini.</p>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="civic-panel h-100 d-flex flex-column">
                    <div class="civic-panel-header">
                        <h2 class="h6 fw-bold text-slate-900 mb-0">Statistik Kategori</h2>
                        <span class="text-slate-500 small">Proporsi kejadian berdasarkan jenis laporan</span>
                    </div>
                    <div class="p-4 flex-grow-1 d-flex flex-column {{ $categories->isEmpty() ? 'justify-content-center' : '' }}">
                        @forelse($categories as $category => $count)
                            @php
                                $denominator = max(1, $totalKejadian);
                                $pct = min(100, round(($count / $denominator) * 100));
                            @endphp
                            <div class="mb-3">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <span class="small fw-semibold text-slate-800">{{ $category }}</span>
                                    <span class="small fw-bold text-slate-700 civic-num">{{ number_format($count) }} <span class="text-slate-400 fw-normal">({{ $pct }}%)</span></span>
                                </div>
                                <div class="progress civic-progress">
                                    <div class="progress-bar civic-progress-bar" role="progressbar" style="width: {{ $pct }}%" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100"></div>
                                </div>
                            </div>
                        @empty
                            <div class="text-center py-4">
                                <div class="civic-empty-icon mx-auto mb-3">
                                    <i class="fas fa-chart-bar"></i>
                                </div>
                                <div class="fw-semibold text-slate-800 mb-1">Belum Ada Distribusi</div>
                                <p class="text-slate-500 small mb-0">Grafik proporsi kategori otomatis terbentuk setelah ada laporan kejadian yang tercatat.</p>
                            </div>
                        @endforelse
                    </div>
                </div>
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
        .civic-kpi-alert {
            border-color: #fecaca;
            background: #fffafa;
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
            margin-bottom: 0.35rem;
        }
        .civic-kpi-meta {
            font-size: 0.78rem;
            color: #64748b;
            display: flex;
            align-items: center;
            gap: 0.4rem;
        }
        .text-civic-danger {
            color: #b91c1c !important;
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
        .civic-icon-slate { background: #f1f5f9; color: #334155; }
        .civic-icon-emerald { background: #ecfdf5; color: #047857; }
        .civic-icon-indigo { background: #eef2ff; color: #4338ca; }
        .civic-icon-danger { background: #fee2e2; color: #b91c1c; }

        .civic-status-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            display: inline-block;
            flex-shrink: 0;
        }
        .civic-dot-emerald { background: #10b981; }
        .civic-dot-danger { background: #dc2626; }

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
        .civic-pill-danger { background: #fef2f2; color: #b91c1c; border-color: #fecaca; }
        .civic-pill-amber { background: #fffbeb; color: #b45309; border-color: #fde68a; }
        .civic-pill-slate { background: #f1f5f9; color: #1e293b; border-color: #cbd5e1; }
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
        .civic-progress {
            height: 7px;
            background: #f1f5f9;
            border-radius: 999px;
        }
        .civic-progress-bar {
            background: #334155;
            border-radius: 999px;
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
    </style>
@endpush

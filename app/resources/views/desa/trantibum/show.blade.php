@extends('layouts.desa')

@section('title', 'Detail Laporan Trantibum')
@section('breadcrumb', 'Trantibum / Detail')

@section('content')
    <div class="content-wrapper">
        <div class="page-header mb-4">
            <div class="row align-items-center">
                <div class="col">
                    <h1 class="page-title fw-bold text-primary-900">
                        <i class="fas fa-shield-halved text-brand-600 me-2"></i>
                        Detail Laporan Ketentraman & Ketertiban Umum
                    </h1>
                    <p class="text-secondary mt-1 mb-0">{{ $submission->aspek->nama_aspek ?? '-' }} — {{ ucfirst((string) $submission->periode) }} {{ $submission->tahun }}</p>
                </div>
                <div class="col-auto d-flex gap-2">
                    <a href="{{ route('desa.trantibum.index') }}" class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left me-1"></i>Kembali
                    </a>
                    @if(in_array($submission->status, ['draft', 'returned'], true))
                        <a href="{{ route('desa.trantibum.edit', $submission->id) }}" class="btn btn-warning">
                            <i class="fas fa-edit me-1"></i>Edit
                        </a>
                        <form action="{{ route('desa.trantibum.submit', $submission->id) }}" method="POST" onsubmit="return confirm('Kirim laporan ini ke Seksi Trantibum Kecamatan?')">
                            @csrf
                            <button type="submit" class="btn btn-brand">
                                <i class="fas fa-paper-plane me-1"></i>Kirim ke Kecamatan
                            </button>
                        </form>
                    @endif
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm rounded-3 mb-4">
            <div class="card-body p-4">
                <div class="row g-3 mb-3">
                    <div class="col-md-3">
                        <div class="text-muted small">Status</div>
                        <span class="badge bg-{{ $submission->status === 'approved' ? 'success' : ($submission->status === 'submitted' ? 'warning' : 'secondary') }}">
                            {{ strtoupper((string) $submission->status) }}
                        </span>
                    </div>
                    <div class="col-md-3">
                        <div class="text-muted small">Periode</div>
                        <div class="fw-semibold">{{ ucfirst((string) $submission->periode) }} {{ $submission->tahun }}</div>
                    </div>
                    <div class="col-md-3">
                        <div class="text-muted small">Desa</div>
                        <div class="fw-semibold">{{ $submission->desa->nama_desa ?? '-' }}</div>
                    </div>
                    <div class="col-md-3">
                        <div class="text-muted small">Tanggal Kirim</div>
                        <div class="fw-semibold">{{ $submission->submitted_at?->format('d M Y H:i') ?? '-' }}</div>
                    </div>
                </div>

                <hr>
                <div class="mb-2 text-muted small fw-semibold">Kronologi / Catatan Situasi Trantibum</div>
                <div class="bg-light rounded-3 p-3" style="white-space: pre-line;">{{ $submission->catatan_desa ?: 'Belum ada uraian.' }}</div>

                @if($submission->verifikasi->isNotEmpty())
                    <hr>
                    <h6 class="fw-bold mb-2">Riwayat Telaah / Verifikasi</h6>
                    <ul class="list-group list-group-flush">
                        @foreach($submission->verifikasi as $v)
                            <li class="list-group-item px-0">
                                <div class="d-flex justify-content-between">
                                    <span class="badge bg-info-subtle text-info">{{ strtoupper((string) ($v->to_status ?? $v->status)) }}</span>
                                    <small class="text-muted">{{ $v->created_at?->format('d M Y H:i') }}</small>
                                </div>
                                <div class="small mt-1">{{ $v->catatan ?? '-' }}</div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </div>
@endsection

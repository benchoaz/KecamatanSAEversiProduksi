@extends('layouts.kecamatan')

@section('title', 'Peminjaman Fasilitas Kecamatan')

@section('content')
<div class="container-fluid px-3 px-md-4 py-4">
    <div class="d-flex flex-column flex-xl-row justify-content-between align-items-xl-center gap-3 mb-4">
        <div style="max-width: 620px;">
            <h1 class="text-slate-900 fw-bold fs-3 mb-1">Peminjaman Fasilitas Publik</h1>
            <p class="text-slate-500 small mb-0">Kelola antrean verifikasi Aula/Pendopo Kantor &amp; Lapangan, loket cepat walk-in, dan blokir jadwal dinas.</p>
        </div>
        <div class="d-flex flex-wrap gap-2 flex-shrink-0">
            <a href="{{ route('kecamatan.fasilitas.master.index') }}" class="btn btn-light border fw-bold btn-sm px-3">
                <i class="fas fa-sliders-h me-1"></i> Master &amp; Pengaturan
            </a>
            <a href="{{ route('kecamatan.fasilitas.export') }}" class="btn btn-outline-secondary fw-bold btn-sm px-3">
                <i class="fas fa-file-csv me-1"></i> Export CSV
            </a>
            <button type="button" class="btn btn-outline-dark fw-bold btn-sm px-3" data-bs-toggle="modal" data-bs-target="#internalBlockModal">
                <i class="fas fa-ban me-1"></i> Blokir Jadwal Dinas
            </button>
            <button type="button" class="btn btn-primary fw-bold btn-sm px-3" data-bs-toggle="modal" data-bs-target="#walkInModal">
                <i class="fas fa-plus me-1"></i> Loket Walk-In
            </button>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success border-0 shadow-sm rounded-4 small">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger border-0 shadow-sm rounded-4 small">{{ session('error') }}</div>
    @endif

    {{-- KPI Cards --}}
    <div class="row g-3 mb-4" style="font-variant-numeric: tabular-nums;">
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm rounded-4 p-3">
                <div class="text-muted small fw-bold">Menunggu Verifikasi</div>
                <div class="fs-3 fw-bold text-warning">{{ (int) ($stats->pending_count ?? 0) }}</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm rounded-4 p-3">
                <div class="text-muted small fw-bold">Disetujui Bulan Ini</div>
                <div class="fs-3 fw-bold text-success">{{ (int) ($stats->approved_month ?? 0) }}</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm rounded-4 p-3">
                <div class="text-muted small fw-bold">Terjadwal Minggu Ini</div>
                <div class="fs-3 fw-bold text-primary">{{ (int) ($stats->scheduled_week ?? 0) }}</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm rounded-4 p-3">
                <div class="text-muted small fw-bold">Ditolak / Batal</div>
                <div class="fs-3 fw-bold text-secondary">{{ (int) ($stats->rejected_cancelled ?? 0) }}</div>
            </div>
        </div>
    </div>

    {{-- Filter --}}
    <form method="GET" action="{{ route('kecamatan.fasilitas.bookings.index') }}" class="card border-0 shadow-sm rounded-4 p-3 mb-4">
        <div class="row g-2 align-items-center">
            <div class="col-md-3">
                <select name="status" class="form-select form-select-sm">
                    <option value="">-- Semua Status --</option>
                    @foreach(\App\Models\FacilityBooking::STATUS_LABELS as $k => $lbl)
                        <option value="{{ $k }}" {{ $status === $k ? 'selected' : '' }}>{{ $lbl }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <select name="facility_id" class="form-select form-select-sm">
                    <option value="">-- Semua Fasilitas --</option>
                    @foreach($facilities as $f)
                        <option value="{{ $f->id }}" {{ (string) $facilityId === (string) $f->id ? 'selected' : '' }}>{{ $f->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <input type="search" name="q" value="{{ $search }}" class="form-control form-control-sm" placeholder="Cari kode PJM-..., kegiatan, pemohon...">
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary btn-sm w-100 fw-bold">Filter</button>
            </div>
        </div>
    </form>

    {{-- Table --}}
    <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="bg-slate-50 border-bottom">
                    <tr>
                        <th class="ps-4 py-3 small text-muted">Kode &amp; Fasilitas</th>
                        <th class="py-3 small text-muted">Jadwal</th>
                        <th class="py-3 small text-muted">Kegiatan &amp; Pemohon</th>
                        <th class="py-3 text-center small text-muted">Status</th>
                        <th class="pe-4 py-3 text-end small text-muted">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($bookings as $b)
                        <tr>
                            <td class="ps-4 py-3">
                                <div class="fw-bold small text-dark">{{ $b->booking_code }}</div>
                                <div class="text-muted text-[11px]">{{ $b->facility?->name }} · <span class="text-uppercase">{{ $b->source_channel }}</span></div>
                            </td>
                            <td class="py-3 small">
                                <div class="fw-bold">{{ $b->start_at?->translatedFormat('D, d M Y') }}</div>
                                <div class="text-muted text-[11px]">{{ $b->start_at?->format('H:i') }}–{{ $b->end_at?->format('H:i') }} WIB</div>
                            </td>
                            <td class="py-3 small">
                                <div class="fw-bold text-dark">{{ $b->event_title }}</div>
                                <div class="text-muted text-[11px]">
                                    {{ $b->applicant_name }}
                                    @if($b->organization_name) · {{ $b->organization_name }} @endif
                                    @if($b->desa) · Desa {{ $b->desa->nama_desa }} @endif
                                </div>
                            </td>
                            <td class="py-3 text-center">
                                @php
                                    $cls = match($b->status) {
                                        'pending' => 'bg-warning-subtle text-warning-emphasis',
                                        'approved' => $b->booking_type === 'internal_block' ? 'bg-secondary-subtle text-secondary-emphasis' : 'bg-success-subtle text-success-emphasis',
                                        'rejected', 'cancelled' => 'bg-danger-subtle text-danger-emphasis',
                                        default => 'bg-light text-dark',
                                    };
                                @endphp
                                <span class="badge {{ $cls }} rounded-pill">{{ $b->status_label }}</span>
                            </td>
                            <td class="pe-4 py-3 text-end">
                                <a href="{{ route('kecamatan.fasilitas.bookings.show', $b->id) }}" class="btn btn-sm btn-primary fw-bold px-3">Detail</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center py-5 text-muted small">Belum ada data pengajuan peminjaman fasilitas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($bookings->hasPages())
            <div class="card-footer bg-white py-3 px-4">{{ $bookings->links() }}</div>
        @endif
    </div>
</div>
@endsection

@section('modal')
{{-- Modal Walk-In --}}
<div class="modal fade" id="walkInModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form action="{{ route('kecamatan.fasilitas.walk-in.store') }}" method="POST" enctype="multipart/form-data" class="modal-content rounded-4 border-0 shadow">
            @csrf
            <div class="modal-header"><h5 class="modal-title fw-bold fs-6">Loket Cepat Peminjaman (Walk-In)</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body p-4 row g-3">
                <div class="col-md-6"><label class="form-label small fw-bold">Fasilitas</label><select name="facility_id" class="form-select" required>@foreach($facilities as $f)<option value="{{ $f->id }}">{{ $f->name }}</option>@endforeach</select></div>
                <div class="col-md-6"><label class="form-label small fw-bold">Jenis Pemohon</label><select name="applicant_type" class="form-select" required>@foreach(\App\Models\FacilityBooking::APPLICANT_TYPES as $k => $lbl)<option value="{{ $k }}">{{ $lbl }}</option>@endforeach</select></div>
                <div class="col-md-3"><label class="form-label small fw-bold">Tgl Mulai</label><input type="date" name="start_date" class="form-control" value="{{ now('Asia/Jakarta')->toDateString() }}" required></div>
                <div class="col-md-3"><label class="form-label small fw-bold">Tgl Selesai</label><input type="date" name="end_date" class="form-control"></div>
                <div class="col-md-3"><label class="form-label small fw-bold">Jam Mulai</label><input type="time" name="start_time" class="form-control" value="08:00" required></div>
                <div class="col-md-3"><label class="form-label small fw-bold">Jam Selesai</label><input type="time" name="end_time" class="form-control" value="12:00" required></div>
                <div class="col-md-4"><label class="form-label small fw-bold">Nama Pemohon</label><input type="text" name="applicant_name" class="form-control" required></div>
                <div class="col-md-4"><label class="form-label small fw-bold">Organisasi</label><input type="text" name="organization_name" class="form-control"></div>
                <div class="col-md-4"><label class="form-label small fw-bold">No. WA Pemohon</label><input type="text" name="applicant_phone" class="form-control" required></div>
                <div class="col-md-6"><label class="form-label small fw-bold">Nama Kegiatan</label><input type="text" name="event_title" class="form-control" required></div>
                <div class="col-md-6"><label class="form-label small fw-bold">Desa</label><select name="desa_id" class="form-select"><option value="">-- Umum / Luar Wilayah --</option>@foreach($desas as $d)<option value="{{ $d->id }}">{{ $d->nama_desa }}</option>@endforeach</select></div>
                <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="auto_approve" value="1" id="walkInApprove" checked><label class="form-check-label small fw-bold" for="walkInApprove">Langsung Setujui &amp; Kirim Bukti Izin WA</label></div></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-primary fw-bold">Simpan</button></div>
        </form>
    </div>
</div>

{{-- Modal Internal Block --}}
<div class="modal fade" id="internalBlockModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form action="{{ route('kecamatan.fasilitas.blocks.store') }}" method="POST" class="modal-content rounded-4 border-0 shadow">
            @csrf
            <div class="modal-header"><h5 class="modal-title fw-bold fs-6">Blokir Jadwal Dinas / Perawatan</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body p-4 row g-3">
                <div class="col-12"><label class="form-label small fw-bold">Fasilitas</label><select name="facility_id" class="form-select" required>@foreach($facilities as $f)<option value="{{ $f->id }}">{{ $f->name }}</option>@endforeach</select></div>
                <div class="col-12"><label class="form-label small fw-bold">Nama Agenda Dinas / Alasan Blokir</label><input type="text" name="event_title" class="form-control" placeholder="Contoh: Musrenbang Kecamatan / Pemeliharaan" required></div>
                <div class="col-6"><label class="form-label small fw-bold">Tgl Mulai</label><input type="date" name="start_date" class="form-control" value="{{ now('Asia/Jakarta')->toDateString() }}" required></div>
                <div class="col-6"><label class="form-label small fw-bold">Tgl Selesai</label><input type="date" name="end_date" class="form-control"></div>
                <div class="col-6"><label class="form-label small fw-bold">Jam Mulai</label><input type="time" name="start_time" class="form-control" value="08:00" required></div>
                <div class="col-6"><label class="form-label small fw-bold">Jam Selesai</label><input type="time" name="end_time" class="form-control" value="15:00" required></div>
                <div class="col-12"><label class="form-label small fw-bold">Catatan</label><textarea name="note" rows="2" class="form-control"></textarea></div>
                <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="cancel_affected_approved" value="1" id="cancelAffected"><label class="form-check-label small text-danger fw-bold" for="cancelAffected">Jika bentrok, batalkan jadwal warga terdampak &amp; kirim notif WA otomatis</label></div></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-dark fw-bold">Buat Blokir</button></div>
        </form>
    </div>
</div>
@endsection

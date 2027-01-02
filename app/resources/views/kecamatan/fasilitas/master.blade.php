@extends('layouts.kecamatan')

@section('title', 'Master Fasilitas & Pengaturan')

@section('content')
<div class="container-fluid px-4 py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <a href="{{ route('kecamatan.fasilitas.bookings.index') }}" class="text-muted small fw-bold text-decoration-none">&larr; Kembali ke Antrean</a>
            <h1 class="fs-3 fw-bold text-dark mt-1 mb-0">Master Fasilitas &amp; Pengaturan Modul</h1>
        </div>
    </div>

    @if(session('success'))<div class="alert alert-success rounded-4 small">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger rounded-4 small"><ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm rounded-4 p-4 mb-4">
                <h6 class="fw-bold mb-3">Daftar Master Fasilitas ({{ $facilities->count() }})</h6>
                <div class="table-responsive">
                    <table class="table table-sm align-middle small">
                        <thead><tr><th>Nama</th><th>Operasional</th><th>Aturan</th><th>Status</th><th>Booking</th></tr></thead>
                        <tbody>
                            @foreach($facilities as $f)
                                <tr>
                                    <td><strong>{{ $f->name }}</strong><div class="text-muted text-[11px]">{{ $f->slug }}</div></td>
                                    <td>{{ $f->operating_hours_label }}<div class="text-muted text-[11px]">Buffer {{ $f->buffer_minutes }}m</div></td>
                                    <td>Min H-{{ $f->min_lead_days }} · Maks {{ $f->max_duration_days }}h · {{ $f->require_letter ? 'Wajib Surat (Luar Wilayah)' : 'Opsional' }}</td>
                                    <td><span class="badge bg-light text-dark border">{{ $f->status_label }}</span></td>
                                    <td>{{ $f->bookings_count }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card border-0 shadow-sm rounded-4 p-4">
                <h6 class="fw-bold mb-3">Tambah Fasilitas Baru</h6>
                <form action="{{ route('kecamatan.fasilitas.master.store') }}" method="POST" enctype="multipart/form-data" class="row g-3">
                    @csrf
                    <div class="col-md-6"><label class="form-label small fw-bold">Nama Fasilitas</label><input type="text" name="name" class="form-control form-control-sm" required></div>
                    <div class="col-md-6"><label class="form-label small fw-bold">Kategori</label><select name="category" class="form-select form-select-sm">@foreach(\App\Models\Facility::CATEGORIES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                    <div class="col-md-3"><label class="form-label small fw-bold">Jam Buka</label><input type="time" name="open_time" value="08:00" class="form-control form-control-sm" required></div>
                    <div class="col-md-3"><label class="form-label small fw-bold">Jam Tutup</label><input type="time" name="close_time" value="21:00" class="form-control form-control-sm" required></div>
                    <div class="col-md-3"><label class="form-label small fw-bold">Buffer (menit)</label><input type="number" name="buffer_minutes" value="60" class="form-control form-control-sm" required></div>
                    <div class="col-md-3"><label class="form-label small fw-bold">Min H-berapa</label><input type="number" name="min_lead_days" value="2" class="form-control form-control-sm" required></div>
                    <div class="col-md-4"><label class="form-label small fw-bold">Maks Advance (hari)</label><input type="number" name="max_advance_days" value="60" class="form-control form-control-sm" required></div>
                    <div class="col-md-4"><label class="form-label small fw-bold">Maks Durasi (hari)</label><input type="number" name="max_duration_days" value="1" class="form-control form-control-sm" required></div>
                    <div class="col-md-4"><label class="form-label small fw-bold">Status</label><select name="status" class="form-select form-select-sm">@foreach(\App\Models\Facility::STATUSES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                    <div class="col-12"><label class="form-label small fw-bold">Perlengkapan (pisahkan koma)</label><input type="text" name="amenities_text" class="form-control form-control-sm" placeholder="Kursi, Sound System, Proyektor"></div>
                    <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="require_letter" value="1" id="reqLetter" checked><label class="form-check-label small fw-bold" for="reqLetter">Wajib unggah surat permohonan <span class="text-muted fw-normal">(khusus pemohon luar wilayah; desa wilayah kecamatan bebas surat)</span></label></div></div>
                    <div class="col-12 text-end"><button type="submit" class="btn btn-primary btn-sm px-4 fw-bold">Simpan Fasilitas</button></div>
                </form>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card border-0 shadow-sm rounded-4 p-4">
                <h6 class="fw-bold mb-3">Pengaturan Modul Fasilitas</h6>
                <form action="{{ route('kecamatan.fasilitas.settings.update') }}" method="POST" class="space-y-3">
                    @csrf
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" name="is_active" value="1" id="modActive" {{ $moduleConfig['is_active'] ? 'checked' : '' }}>
                        <label class="form-check-label small fw-bold" for="modActive">Aktifkan Portal Publik Fasilitas</label>
                    </div>
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" name="strict_block_pending" value="1" id="strictPending" {{ $moduleConfig['strict_block_pending'] ? 'checked' : '' }}>
                        <label class="form-check-label small fw-bold" for="strictPending">Mode Ketat: Pengajuan Pending ikut mengunci slot</label>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Batas Pembatalan Mandiri (jam sebelum acara)</label>
                        <input type="number" name="cancel_cutoff_hours" value="{{ $moduleConfig['cancel_cutoff_hours'] }}" min="1" max="168" class="form-control form-control-sm" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Nomor WA Operator Tambahan (pisahkan koma)</label>
                        <input type="text" name="operator_wa_numbers" value="{{ $moduleConfig['operator_wa_numbers'] }}" class="form-control form-control-sm" placeholder="0812xxx, 0813xxx">
                    </div>
                    <button type="submit" class="btn btn-dark btn-sm w-100 fw-bold">Simpan Pengaturan</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

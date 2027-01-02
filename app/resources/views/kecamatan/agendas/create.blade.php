@extends('layouts.kecamatan')

@section('title', 'Buat Agenda Baru')

@section('content')
<div class="container-fluid px-4 py-4">
    <div class="mb-4">
        <a href="{{ route('kecamatan.agendas.index') }}" class="btn btn-link text-slate-500 text-decoration-none p-0 small fw-bold">
            <i class="fas fa-arrow-left me-1"></i> Kembali ke Daftar Agenda
        </a>
    </div>

    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
                <div class="card-header bg-white py-3 px-4 border-bottom">
                    <h5 class="mb-0 fw-bold fs-6">Form Agenda Kegiatan Baru</h5>
                </div>
                <div class="card-body p-4">
                    @if(session('error'))
                        <div class="alert alert-danger small rounded-3">{{ session('error') }}</div>
                    @endif
                    @if($errors->any())
                        <div class="alert alert-danger small rounded-3">
                            <ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
                        </div>
                    @endif

                    <form action="{{ route('kecamatan.agendas.store') }}" method="POST">
                        @csrf
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label small fw-bold">Judul Kegiatan</label>
                                <input type="text" name="title" value="{{ old('title') }}" class="form-control @error('title') is-invalid @enderror" required>
                                @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-bold">Kategori</label>
                                <select name="category" class="form-select" required>
                                    @foreach(\App\Models\Agenda::CATEGORIES as $k => $lbl)
                                        <option value="{{ $k }}" {{ old('category', 'kegiatan') === $k ? 'selected' : '' }}>{{ $lbl }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-bold">Penyelenggara / Bidang (Opsional)</label>
                                <input type="text" name="organizer" value="{{ old('organizer') }}" class="form-control" placeholder="Contoh: Seksi Pemerintahan">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold">Tanggal Pelaksanaan</label>
                                <input type="date" name="agenda_date" value="{{ old('agenda_date', now('Asia/Jakarta')->toDateString()) }}" class="form-control @error('agenda_date') is-invalid @enderror" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold">Jam Mulai (WIB)</label>
                                <input type="time" name="start_time" value="{{ old('start_time', '08:00') }}" class="form-control @error('start_time') is-invalid @enderror" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold">Jam Selesai (Opsional)</label>
                                <input type="time" name="end_time" value="{{ old('end_time') }}" class="form-control @error('end_time') is-invalid @enderror">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-bold">Lokasi</label>
                                <input type="text" name="location" value="{{ old('location') }}" class="form-control @error('location') is-invalid @enderror" placeholder="Pendopo Kantor / Balai Desa..." required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-bold">Pemakaian Fasilitas Kecamatan (Opsional)</label>
                                <select name="facility_slug" class="form-select">
                                    <option value="">-- Tidak memakai fasilitas khusus --</option>
                                    @foreach($facilityOptions as $slug => $name)
                                        <option value="{{ $slug }}" {{ old('facility_slug') === $slug ? 'selected' : '' }}>{{ $name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-bold">Keterangan / Ringkasan (Opsional)</label>
                                <textarea name="description" rows="3" class="form-control">{{ old('description') }}</textarea>
                            </div>
                            <div class="col-md-6">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="is_public" value="1" id="is_public" {{ old('is_public', true) ? 'checked' : '' }}>
                                    <label class="form-check-label small fw-bold" for="is_public">Tampilkan untuk Publik (Beranda, WA, WebChat)</label>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="blocks_facility_slot" value="1" id="blocks_facility_slot" {{ old('blocks_facility_slot') ? 'checked' : '' }}>
                                    <label class="form-check-label small fw-bold" for="blocks_facility_slot">Kunci slot fasilitas (Blokir Dinas)</label>
                                </div>
                            </div>
                        </div>

                        <hr class="my-4">
                        <div class="d-flex justify-content-end gap-2">
                            <a href="{{ route('kecamatan.agendas.index') }}" class="btn btn-light">Batal</a>
                            <button type="submit" class="btn btn-primary px-5 fw-bold">Simpan Agenda</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

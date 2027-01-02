@extends('layouts.kecamatan')

@section('title', 'Edit Agenda Kegiatan')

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
                    <h5 class="mb-0 fw-bold fs-6">Ubah Agenda #AGD-{{ $agenda->id }}</h5>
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

                    <form action="{{ route('kecamatan.agendas.update', $agenda->id) }}" method="POST">
                        @csrf
                        @method('PUT')
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label small fw-bold">Judul Kegiatan</label>
                                <input type="text" name="title" value="{{ old('title', $agenda->title) }}" class="form-control @error('title') is-invalid @enderror" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold">Kategori</label>
                                <select name="category" class="form-select" required>
                                    @foreach(\App\Models\Agenda::CATEGORIES as $k => $lbl)
                                        <option value="{{ $k }}" {{ old('category', $agenda->category) === $k ? 'selected' : '' }}>{{ $lbl }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold">Status</label>
                                <select name="status" class="form-select" required>
                                    @foreach(\App\Models\Agenda::STATUSES as $k => $lbl)
                                        <option value="{{ $k }}" {{ old('status', $agenda->status) === $k ? 'selected' : '' }}>{{ $lbl }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold">Penyelenggara</label>
                                <input type="text" name="organizer" value="{{ old('organizer', $agenda->organizer) }}" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold">Tanggal</label>
                                <input type="date" name="agenda_date" value="{{ old('agenda_date', $agenda->agenda_date?->format('Y-m-d')) }}" class="form-control" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold">Jam Mulai</label>
                                <input type="time" name="start_time" value="{{ old('start_time', substr((string) $agenda->start_time, 0, 5)) }}" class="form-control" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold">Jam Selesai</label>
                                <input type="time" name="end_time" value="{{ old('end_time', $agenda->end_time ? substr((string) $agenda->end_time, 0, 5) : '') }}" class="form-control">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-bold">Lokasi</label>
                                <input type="text" name="location" value="{{ old('location', $agenda->location) }}" class="form-control" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-bold">Pemakaian Fasilitas</label>
                                <select name="facility_slug" class="form-select">
                                    <option value="">-- Tidak memakai fasilitas khusus --</option>
                                    @foreach($facilityOptions as $slug => $name)
                                        <option value="{{ $slug }}" {{ old('facility_slug', $agenda->facility_slug) === $slug ? 'selected' : '' }}>{{ $name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-bold">Keterangan</label>
                                <textarea name="description" rows="3" class="form-control">{{ old('description', $agenda->description) }}</textarea>
                            </div>
                            <div class="col-md-6">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="is_public" value="1" id="is_public" {{ old('is_public', $agenda->is_public) ? 'checked' : '' }}>
                                    <label class="form-check-label small fw-bold" for="is_public">Tampilkan untuk Publik</label>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="blocks_facility_slot" value="1" id="blocks_facility_slot" {{ old('blocks_facility_slot', $agenda->blocks_facility_slot) ? 'checked' : '' }}>
                                    <label class="form-check-label small fw-bold" for="blocks_facility_slot">Kunci slot fasilitas (Blokir Dinas)</label>
                                </div>
                            </div>
                        </div>

                        <hr class="my-4">
                        <div class="d-flex justify-content-end gap-2">
                            <a href="{{ route('kecamatan.agendas.index') }}" class="btn btn-light">Batal</a>
                            <button type="submit" class="btn btn-primary px-5 fw-bold">Simpan Perubahan</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

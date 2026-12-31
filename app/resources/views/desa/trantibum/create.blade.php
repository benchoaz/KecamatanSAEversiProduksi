@extends('layouts.desa')

@section('title', 'Tambah Laporan Trantibum')
@section('breadcrumb', 'Trantibum / Tambah Laporan')

@section('content')
    <div class="content-wrapper">
        <div class="page-header mb-4">
            <div class="row align-items-center">
                <div class="col">
                    <h1 class="page-title fw-bold text-primary-900">
                        <i class="fas fa-shield-halved text-brand-600 me-2"></i>
                        Tambah Laporan Ketentraman & Ketertiban Umum
                    </h1>
                    <p class="text-secondary mt-1 mb-0">Seksi Trantibum — Ketentraman, ketertiban umum, Linmas, dan penanganan gangguan di desa</p>
                </div>
                <div class="col-auto">
                    <a href="{{ route('desa.trantibum.index') }}" class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left me-1"></i>Kembali
                    </a>
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm rounded-3">
            <div class="card-body p-4">
                @if($errors->any())
                    <div class="alert alert-danger">
                        <ul class="mb-0 small">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form action="{{ route('desa.trantibum.store') }}" method="POST">
                    @csrf
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Aspek Trantibum</label>
                            <select name="aspek_id" class="form-select" required>
                                <option value="">-- Pilih Aspek --</option>
                                @foreach($aspeks as $aspek)
                                    <option value="{{ $aspek->id }}" @selected(old('aspek_id') == $aspek->id)>{{ $aspek->nama_aspek }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Tanggal Kegiatan / Kejadian (Opsional)</label>
                            <input type="date" name="tanggal_kejadian" class="form-control" value="{{ old('tanggal_kejadian') }}">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Tahun</label>
                            <input type="number" name="tahun" class="form-control" value="{{ old('tahun', date('Y')) }}" min="2020" max="2100" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Periode Pelaporan</label>
                            <select name="periode" class="form-select" required>
                                <option value="bulanan" @selected(old('periode', 'bulanan') === 'bulanan')>Bulanan</option>
                                <option value="triwulan" @selected(old('periode') === 'triwulan')>Triwulan</option>
                                <option value="semester" @selected(old('periode') === 'semester')>Semester</option>
                                <option value="tahunan" @selected(old('periode') === 'tahunan')>Tahunan</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Bulan (1-12, jika bulanan)</label>
                            <input type="number" name="bulan" class="form-control" value="{{ old('bulan', date('n')) }}" min="1" max="12">
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Judul Laporan Trantibum</label>
                            <input type="text" name="judul" class="form-control" value="{{ old('judul') }}" placeholder="Contoh: Laporan Patroli Rutin Linmas & Kamtibmas" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Kronologi / Ringkasan Situasi Wilayah</label>
                            <textarea name="deskripsi" class="form-control" rows="4" required placeholder="Tuliskan kondisi ketentraman, ketertiban umum, atau kegiatan Linmas di desa...">{{ old('deskripsi') }}</textarea>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end gap-2 mt-4">
                        <a href="{{ route('desa.trantibum.index') }}" class="btn btn-light border px-4">Batal</a>
                        <button type="submit" class="btn btn-brand px-4">Simpan Draft</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@extends('layouts.desa')

@section('title', 'Tambah Laporan Kesra')
@section('breadcrumb', 'Kesra / Tambah Laporan')

@section('content')
    <div class="content-wrapper">
        <div class="page-header mb-4">
            <div class="row align-items-center">
                <div class="col">
                    <h1 class="page-title fw-bold text-primary-900">
                        <i class="fas fa-hands-helping text-brand-600 me-2"></i>
                        Tambah Laporan Kesejahteraan Rakyat
                    </h1>
                    <p class="text-secondary mt-1 mb-0">Seksi Kesra — Bansos, pendidikan, kesehatan, dan kehidupan sosial budaya desa</p>
                </div>
                <div class="col-auto">
                    <a href="{{ route('desa.kesra.index') }}" class="btn btn-outline-secondary">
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

                <form action="{{ route('desa.kesra.store') }}" method="POST">
                    @csrf
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Aspek Kesra</label>
                            <select name="aspek_id" class="form-select" required>
                                <option value="">-- Pilih Aspek --</option>
                                @foreach($aspeks as $aspek)
                                    <option value="{{ $aspek->id }}" @selected(old('aspek_id') == $aspek->id)>{{ $aspek->nama_aspek }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Kategori Seksi Kesra</label>
                            <select name="kategori_kesra" class="form-select" required>
                                <option value="bansos" @selected(old('kategori_kesra') === 'bansos')>Bantuan Sosial & Kesejahteraan</option>
                                <option value="pendidikan" @selected(old('kategori_kesra') === 'pendidikan')>Pendidikan & Kepemudaan</option>
                                <option value="kesehatan" @selected(old('kategori_kesra') === 'kesehatan')>Kesehatan, Stunting & Posyandu</option>
                                <option value="sosial_budaya" @selected(old('kategori_kesra') === 'sosial_budaya')>Sosial, Budaya & Keagamaan</option>
                            </select>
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
                            <label class="form-label fw-semibold">Judul Laporan</label>
                            <input type="text" name="judul" class="form-control" value="{{ old('judul') }}" placeholder="Contoh: Penyaluran Bantuan Pangan Bulan Ini" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Uraian Kegiatan / Capaian</label>
                            <textarea name="deskripsi" class="form-control" rows="4" required placeholder="Tuliskan ringkasan pelaksanaan program kesejahteraan rakyat...">{{ old('deskripsi') }}</textarea>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end gap-2 mt-4">
                        <a href="{{ route('desa.kesra.index') }}" class="btn btn-light border px-4">Batal</a>
                        <button type="submit" class="btn btn-brand px-4">Simpan Draft</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

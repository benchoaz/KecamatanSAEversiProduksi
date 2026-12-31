@extends('layouts.desa')

@section('title', 'Edit Laporan Kesra')
@section('breadcrumb', 'Kesra / Edit Laporan')

@section('content')
    @php
        $lines = explode("\n", (string) ($submission->catatan_desa ?? ''), 2);
        $firstLine = $lines[0] ?? '';
        $parsedKategori = 'bansos';
        $parsedJudul = $firstLine;
        if (preg_match('/^\[([A-Z_]+)\]\s*(.*)$/', $firstLine, $m)) {
            $parsedKategori = strtolower($m[1]);
            $parsedJudul = $m[2];
        }
        $parsedDeskripsi = $lines[1] ?? '';
    @endphp

    <div class="content-wrapper">
        <div class="page-header mb-4">
            <div class="row align-items-center">
                <div class="col">
                    <h1 class="page-title fw-bold text-primary-900">
                        <i class="fas fa-hands-helping text-brand-600 me-2"></i>
                        Edit Laporan Kesejahteraan Rakyat
                    </h1>
                </div>
                <div class="col-auto">
                    <a href="{{ route('desa.kesra.show', $submission->id) }}" class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left me-1"></i>Kembali
                    </a>
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm rounded-3">
            <div class="card-body p-4">
                <form action="{{ route('desa.kesra.update', $submission->id) }}" method="POST">
                    @csrf
                    @method('PUT')
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Aspek Kesra</label>
                            <select name="aspek_id" class="form-select" required>
                                @foreach($aspeks as $aspek)
                                    <option value="{{ $aspek->id }}" @selected(old('aspek_id', $submission->aspek_id) == $aspek->id)>{{ $aspek->nama_aspek }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Kategori Seksi Kesra</label>
                            <select name="kategori_kesra" class="form-select" required>
                                <option value="bansos" @selected(old('kategori_kesra', $parsedKategori) === 'bansos')>Bantuan Sosial & Kesejahteraan</option>
                                <option value="pendidikan" @selected(old('kategori_kesra', $parsedKategori) === 'pendidikan')>Pendidikan & Kepemudaan</option>
                                <option value="kesehatan" @selected(old('kategori_kesra', $parsedKategori) === 'kesehatan')>Kesehatan, Stunting & Posyandu</option>
                                <option value="sosial_budaya" @selected(old('kategori_kesra', $parsedKategori) === 'sosial_budaya')>Sosial, Budaya & Keagamaan</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Judul Laporan</label>
                            <input type="text" name="judul" class="form-control" value="{{ old('judul', $parsedJudul) }}" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Uraian Kegiatan / Capaian</label>
                            <textarea name="deskripsi" class="form-control" rows="4" required>{{ old('deskripsi', $parsedDeskripsi) }}</textarea>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end gap-2 mt-4">
                        <a href="{{ route('desa.kesra.show', $submission->id) }}" class="btn btn-light border px-4">Batal</a>
                        <button type="submit" class="btn btn-brand px-4">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

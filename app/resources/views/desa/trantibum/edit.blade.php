@extends('layouts.desa')

@section('title', 'Edit Laporan Trantibum')
@section('breadcrumb', 'Trantibum / Edit Laporan')

@section('content')
    @php
        $lines = explode("\n", (string) ($submission->catatan_desa ?? ''), 2);
        $firstLine = $lines[0] ?? '';
        $parsedTanggal = '';
        $parsedJudul = $firstLine;
        if (preg_match('/^(.*)\s*\(Tanggal:\s*([0-9\-]+)\)\s*$/', $firstLine, $m)) {
            $parsedJudul = trim($m[1]);
            $parsedTanggal = $m[2];
        }
        $parsedDeskripsi = $lines[1] ?? '';
    @endphp

    <div class="content-wrapper">
        <div class="page-header mb-4">
            <div class="row align-items-center">
                <div class="col">
                    <h1 class="page-title fw-bold text-primary-900">
                        <i class="fas fa-shield-halved text-brand-600 me-2"></i>
                        Edit Laporan Ketentraman & Ketertiban Umum
                    </h1>
                </div>
                <div class="col-auto">
                    <a href="{{ route('desa.trantibum.show', $submission->id) }}" class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left me-1"></i>Kembali
                    </a>
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm rounded-3">
            <div class="card-body p-4">
                <form action="{{ route('desa.trantibum.update', $submission->id) }}" method="POST">
                    @csrf
                    @method('PUT')
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Aspek Trantibum</label>
                            <select name="aspek_id" class="form-select" required>
                                @foreach($aspeks as $aspek)
                                    <option value="{{ $aspek->id }}" @selected(old('aspek_id', $submission->aspek_id) == $aspek->id)>{{ $aspek->nama_aspek }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Tanggal Kegiatan / Kejadian (Opsional)</label>
                            <input type="date" name="tanggal_kejadian" class="form-control" value="{{ old('tanggal_kejadian', $parsedTanggal) }}">
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Judul Laporan Trantibum</label>
                            <input type="text" name="judul" class="form-control" value="{{ old('judul', $parsedJudul) }}" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Kronologi / Ringkasan Situasi Wilayah</label>
                            <textarea name="deskripsi" class="form-control" rows="4" required>{{ old('deskripsi', $parsedDeskripsi) }}</textarea>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end gap-2 mt-4">
                        <a href="{{ route('desa.trantibum.show', $submission->id) }}" class="btn btn-light border px-4">Batal</a>
                        <button type="submit" class="btn btn-brand px-4">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

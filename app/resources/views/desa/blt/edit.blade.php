@extends('layouts.desa')

@section('title', 'Edit Laporan BLT Desa')

@section('content')
    <div class="container-fluid py-4">
        <div class="row justify-content-center">
            <div class="col-lg-10">
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb mb-2">
                        <li class="breadcrumb-item"><a href="{{ route('desa.pembangunan.index') }}" class="text-decoration-none">Pembangunan</a></li>
                        <li class="breadcrumb-item"><a href="{{ route('desa.blt.index') }}" class="text-decoration-none">BLT Desa</a></li>
                        <li class="breadcrumb-item active">Edit</li>
                    </ol>
                </nav>
                <div class="d-flex align-items-center justify-content-between mb-4">
                    <h2 class="fw-bold text-slate-800 mb-0">Edit Laporan BLT Desa</h2>
                    <span class="badge bg-slate-100 text-slate-600 rounded-pill px-3 py-2 fw-normal">Status: {{ $item->status_laporan }}</span>
                </div>

                @if($errors->any())
                    <div class="alert alert-danger rounded-4">
                        <ul class="mb-0 small">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form action="{{ route('desa.blt.update', $item->id) }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    @method('PUT')

                    <div class="card border-0 shadow-sm rounded-4 mb-4">
                        <div class="card-header bg-white border-0 pt-4 px-4">
                            <h5 class="fw-bold text-slate-800 mb-0">A. Informasi & Realisasi Penyaluran</h5>
                        </div>
                        <div class="card-body p-4">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label fw-bold text-slate-700">Tahun Anggaran</label>
                                    <input type="number" name="tahun_anggaran" class="form-control rounded-3 py-2" value="{{ old('tahun_anggaran', $item->tahun_anggaran) }}" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold text-slate-700">Jumlah KPM Ditetapkan</label>
                                    <input type="number" name="jumlah_kpm" class="form-control rounded-3 py-2" value="{{ old('jumlah_kpm', $item->jumlah_kpm) }}" min="0" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold text-slate-700">Jumlah KPM Terealisasi</label>
                                    <input type="number" name="kpm_terealisasi" class="form-control rounded-3 py-2" value="{{ old('kpm_terealisasi', $item->kpm_terealisasi) }}" min="0" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-bold text-slate-700">Total Dana Tersalurkan (Rp)</label>
                                    <input type="number" name="total_dana_tersalurkan" class="form-control rounded-3 py-2" value="{{ old('total_dana_tersalurkan', $item->total_dana_tersalurkan) }}" min="0" step="0.01" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-bold text-slate-700">Status Penyaluran</label>
                                    <select name="status_penyaluran" class="form-select rounded-3 py-2" required>
                                        <option value="Tepat Waktu" @selected(old('status_penyaluran', $item->status_penyaluran) === 'Tepat Waktu')>Tepat Waktu</option>
                                        <option value="Bertahap" @selected(old('status_penyaluran', $item->status_penyaluran) === 'Bertahap')>Bertahap</option>
                                        <option value="Tertunda" @selected(old('status_penyaluran', $item->status_penyaluran) === 'Tertunda')>Tertunda</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="card border-0 shadow-sm rounded-4 mb-4">
                        <div class="card-header bg-white border-0 pt-4 px-4">
                            <h5 class="fw-bold text-slate-800 mb-0">B. Perbarui Dokumen Lampiran (Opsional)</h5>
                        </div>
                        <div class="card-body p-4">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label fw-bold text-slate-700">Berita Acara (PDF)</label>
                                    <input type="file" name="dokumen_ba" class="form-control rounded-3" accept=".pdf">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold text-slate-700">Daftar KPM (PDF/XLS/CSV)</label>
                                    <input type="file" name="daftar_kpm_file" class="form-control rounded-3">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold text-slate-700">Foto Penyaluran (JPG/PNG)</label>
                                    <input type="file" name="foto_penyaluran" class="form-control rounded-3" accept="image/*">
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end gap-3 mb-5">
                        <a href="{{ route('desa.blt.index') }}" class="btn btn-outline-secondary rounded-pill px-4">Batal</a>
                        <button type="submit" class="btn btn-primary rounded-pill px-5">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

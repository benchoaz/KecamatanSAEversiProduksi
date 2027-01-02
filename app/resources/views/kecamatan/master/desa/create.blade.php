@extends('layouts.kecamatan')

@section('title', 'Tambah Desa Baru')

@section('content')
    <div class="container-fluid py-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h4 class="fw-bold mb-1">Tambah Desa Baru</h4>
                <p class="text-muted small mb-0">Registrasi referensi wilayah desa ke dalam sistem</p>
            </div>
            <a href="{{ route('kecamatan.master.desa.index') }}" class="btn btn-light border">
                <i class="fas fa-arrow-left me-1"></i> Kembali
            </a>
        </div>

        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-body p-4">
                <form action="{{ route('kecamatan.master.desa.store') }}" method="POST">
                    @csrf
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Kode Desa (Kemendagri)</label>
                            <input type="text" name="kode_desa" class="form-control @error('kode_desa') is-invalid @enderror" value="{{ old('kode_desa') }}" placeholder="Contoh: 35.xx.xx.2001" required>
                            @error('kode_desa')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Nama Desa</label>
                            <input type="text" name="nama_desa" class="form-control @error('nama_desa') is-invalid @enderror" value="{{ old('nama_desa') }}" required>
                            @error('nama_desa')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Kecamatan</label>
                            <input type="text" name="kecamatan" class="form-control" value="{{ old('kecamatan', appProfile()->short_region_name) }}" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Kabupaten</label>
                            <input type="text" name="kabupaten" class="form-control" value="{{ old('kabupaten', appProfile()->short_parent_region_name) }}" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Status</label>
                            <select name="status" class="form-select" required>
                                <option value="aktif" @selected(old('status', 'aktif') === 'aktif')>Aktif</option>
                                <option value="tidak_aktif" @selected(old('status') === 'tidak_aktif')>Tidak Aktif</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Link Website Resmi Desa (Opsional)</label>
                            <input type="text" name="website" class="form-control" value="{{ old('website') }}" placeholder="https://nama-desa.desa.id">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Domain TataDesa (Opsional)</label>
                            <input type="text" name="tatadesa_domain" class="form-control" value="{{ old('tatadesa_domain') }}" placeholder="contoh.tatadesa.com">
                        </div>
                    </div>
                    <div class="mt-4 d-flex justify-content-end gap-2">
                        <a href="{{ route('kecamatan.master.desa.index') }}" class="btn btn-light border px-4">Batal</a>
                        <button type="submit" class="btn btn-primary px-4">Simpan Desa</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@extends('layouts.kecamatan')

@section('title', 'Ubah Data Desa')

@section('content')
    <div class="container-fluid py-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h4 class="fw-bold mb-1">Ubah Data Desa {{ $desa->nama_desa }}</h4>
                <p class="text-muted small mb-0">Perbarui referensi wilayah desa</p>
            </div>
            <a href="{{ route('kecamatan.master.desa.index') }}" class="btn btn-light border">
                <i class="fas fa-arrow-left me-1"></i> Kembali
            </a>
        </div>

        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-body p-4">
                <form action="{{ route('kecamatan.master.desa.update', $desa->id) }}" method="POST">
                    @csrf
                    @method('PUT')
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Kode Desa (Kemendagri)</label>
                            <input type="text" name="kode_desa" class="form-control @error('kode_desa') is-invalid @enderror" value="{{ old('kode_desa', $desa->kode_desa) }}" required>
                            @error('kode_desa')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Nama Desa</label>
                            <input type="text" name="nama_desa" class="form-control @error('nama_desa') is-invalid @enderror" value="{{ old('nama_desa', $desa->nama_desa) }}" required>
                            @error('nama_desa')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Link Website Resmi Desa</label>
                            <input type="text" name="website" class="form-control" value="{{ old('website', $desa->website) }}">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Domain TataDesa</label>
                            <input type="text" name="tatadesa_domain" class="form-control" value="{{ old('tatadesa_domain', $desa->tatadesa_domain) }}">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Telepon</label>
                            <input type="text" name="telepon" class="form-control" value="{{ old('telepon', $desa->telepon) }}">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Email</label>
                            <input type="email" name="email" class="form-control" value="{{ old('email', $desa->email) }}">
                        </div>
                        <div class="col-md-8">
                            <label class="form-label fw-bold">Alamat Kantor</label>
                            <input type="text" name="alamat_kantor" class="form-control" value="{{ old('alamat_kantor', $desa->alamat_kantor) }}">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Status</label>
                            <select name="status" class="form-select" required>
                                <option value="aktif" @selected(old('status', $desa->status) === 'aktif')>Aktif</option>
                                <option value="tidak_aktif" @selected(old('status', $desa->status) === 'tidak_aktif')>Tidak Aktif</option>
                            </select>
                        </div>
                    </div>
                    <div class="mt-4 d-flex justify-content-end gap-2">
                        <a href="{{ route('kecamatan.master.desa.index') }}" class="btn btn-light border px-4">Batal</a>
                        <button type="submit" class="btn btn-primary px-4">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

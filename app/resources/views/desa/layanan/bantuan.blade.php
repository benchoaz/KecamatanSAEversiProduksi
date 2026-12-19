@extends('layouts.desa')

@section('title', 'Jalur Bantuan Resmi — Operator Layanan Desa')

@section('content')
<div class="container-fluid px-4 py-4" style="max-width:860px;">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="fw-bold fs-3 text-slate-900 mb-1">Ajukan Layanan (Jalur Bantuan OLD)</h1>
            <p class="text-slate-500 small mb-0">Khusus warga lansia/tanpa HP. Pengajuan otomatis bertanda <strong>Terkonfirmasi OLD</strong> dan tercatat dalam audit.</p>
        </div>
        <a href="{{ route('desa.layanan.index') }}" class="btn btn-outline-secondary btn-sm rounded-3">Kembali</a>
    </div>

    @if($errors->any())
        <div class="alert alert-danger border-0 rounded-3 small mb-3">
            <ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="card border shadow-sm rounded-4" style="border-color:#e2e8f0;">
        <div class="card-body p-4">
            <form action="{{ route('desa.layanan-bantuan.store') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small">Desa Pemohon</label>
                        <select name="desa_id" class="form-select" required>
                            @foreach($desas as $d)
                                <option value="{{ $d->id }}">{{ $d->nama_desa }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small">Jenis Layanan</label>
                        <select name="jenis_layanan" class="form-select" required>
                            @foreach($layananList as $ml)
                                <option value="{{ $ml->nama_layanan }}">{{ $ml->nama_layanan }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small">Nama Pemohon (sesuai KTP)</label>
                        <input type="text" name="nama_pemohon" value="{{ old('nama_pemohon') }}" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small">NIK Pemohon (16 digit)</label>
                        <input type="text" name="nik" maxlength="16" pattern="[0-9]{16}" value="{{ old('nik') }}" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small">Nomor WhatsApp Warga (Opsional)</label>
                        <input type="text" name="whatsapp" value="{{ old('whatsapp') }}" class="form-control" placeholder="Kosongkan jika warga tidak punya HP">
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold small">Keterangan / Keperluan</label>
                        <textarea name="uraian" rows="3" class="form-control" required>{{ old('uraian') }}</textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold small">Unggah Dokumen Persyaratan Asli (JPG/PNG/PDF, maks. 5 MB)</label>
                        <input type="file" name="attachments[]" multiple accept=".jpg,.jpeg,.png,.webp,.pdf" class="form-control" required>
                    </div>
                </div>
                <div class="mt-4 text-end">
                    <button type="submit" class="btn text-white fw-semibold px-4 rounded-3" style="background:#0f5c4d;">
                        <i class="fas fa-paper-plane me-1"></i> Kirim Pengajuan Bantuan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

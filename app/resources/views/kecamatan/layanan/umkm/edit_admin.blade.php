@extends('layouts.kecamatan')

@section('title', 'Koreksi Data UMKM')

@section('content')
@php
    $normDesa = fn (?string $s) => strtolower((string) preg_replace('/\s+/', '', trim((string) $s)));
    $currentDesaNorm = $normDesa(old('desa', $umkm->desa));
    $categories = [
        'Kuliner',
        'Minuman',
        'Kerajinan',
        'Fashion & Kecantikan',
        'Hasil Bumi',
        'Jasa',
        'Lainnya',
    ];
    $currentCat = old('jenis_usaha', $umkm->jenis_usaha);
    if ($currentCat && ! in_array($currentCat, $categories, true)) {
        array_unshift($categories, $currentCat);
    }

    $hasPhoto = ! empty($umkm->foto_usaha) || $umkm->products->contains(fn ($p) => ! empty($p->foto_produk));
    $hasCategory = ! empty($umkm->jenis_usaha);
    $hasWa = ! empty($umkm->no_wa) && strlen(preg_replace('/\D/', '', (string) $umkm->no_wa)) >= 9;
    $hasPromoReady = $umkm->status === \App\Models\Umkm::STATUS_AKTIF && (bool) $umkm->allow_social_promo;
@endphp

<div class="container-fluid px-4 py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <a href="{{ route('kecamatan.umkm.index') }}"
           class="btn btn-link text-slate-600 text-decoration-none p-0 small fw-semibold">
            <i class="fas fa-arrow-left me-1"></i> Kembali ke Etalase UMKM
        </a>
        <a href="{{ route('kecamatan.umkm.blasting.index', ['q' => $umkm->nama_usaha]) }}"
           class="btn btn-sm rounded-3 fw-semibold px-3"
           style="border:1px solid #0f5c4d;color:#0f5c4d;background:#fff;">
            <i class="fas fa-bullhorn me-1"></i> Promosikan di Blasting <i class="fas fa-arrow-right ms-1"></i>
        </a>
    </div>

    <div class="row justify-content-center">
        <div class="col-lg-8">
            {{-- Readiness Checklist Bar --}}
            <div class="bg-white border rounded-4 px-3 py-3 mb-3 shadow-sm" style="border-color:#e2e8f0;">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span class="small fw-bold text-slate-700">Kesiapan Promosi Medsos:</span>
                    <div class="d-flex flex-wrap gap-2">
                        @foreach([
                            ['ok' => $hasPhoto, 'label' => 'Foto Produk'],
                            ['ok' => $hasCategory, 'label' => 'Kategori'],
                            ['ok' => $hasWa, 'label' => 'WA Penjual'],
                            ['ok' => $hasPromoReady, 'label' => 'Aktif & Izin Promosi'],
                        ] as $chk)
                            <span class="badge rounded-pill fw-semibold py-1 px-2"
                                  style="background:{{ $chk['ok'] ? '#dcfce7' : '#fffbeb' }};color:{{ $chk['ok'] ? '#166534' : '#92400e' }};border:1px solid {{ $chk['ok'] ? '#bbf7d0' : '#fde68a' }};font-size:0.72rem;">
                                <i class="fas {{ $chk['ok'] ? 'fa-check-circle' : 'fa-exclamation-circle' }} me-1"></i>{{ $chk['label'] }}
                            </span>
                        @endforeach
                    </div>
                </div>
            </div>

            @if($errors->any())
                <div class="alert alert-danger border-0 rounded-4 shadow-sm small mb-3">
                    <div class="fw-bold mb-1">Periksa kembali isian berikut:</div>
                    <ul class="mb-0 ps-3">@foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach</ul>
                </div>
            @endif

            <div class="card border shadow-sm rounded-4 overflow-hidden" style="border-color:#e2e8f0;">
                <div class="card-header bg-white py-3 px-4 border-bottom d-flex justify-content-between align-items-center">
                    <div>
                        <h5 class="mb-0 fw-bold fs-6 text-slate-900">Koreksi Data Administratif &amp; Kesiapan Promosi</h5>
                        <div class="text-slate-500" style="font-size:0.74rem;">Data di sini menjadi sumber otomatis untuk Tagar 4-Lapis, Prompt Studio, dan Smart Link UMKM.</div>
                    </div>
                </div>

                <form action="{{ route('kecamatan.umkm.update', $umkm->id) }}" method="POST">
                    @csrf
                    @method('PUT')

                    <div class="card-body p-4">
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label small fw-bold text-slate-700 mb-1">Nama Usaha / Toko <span class="text-danger">*</span></label>
                                <input type="text" name="nama_usaha" class="form-control form-control-sm @error('nama_usaha') is-invalid @enderror"
                                       value="{{ old('nama_usaha', $umkm->nama_usaha) }}" required>
                                @error('nama_usaha') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-bold text-slate-700 mb-1">Nama Pemilik <span class="text-danger">*</span></label>
                                <input type="text" name="nama_pemilik" class="form-control form-control-sm @error('nama_pemilik') is-invalid @enderror"
                                       value="{{ old('nama_pemilik', $umkm->nama_pemilik) }}" placeholder="Contoh: Ibu Sri" required>
                                <div class="text-slate-500 mt-1" style="font-size:0.7rem;">Nama asli pemilik membuat cerita promosi lebih hangat &amp; dipercaya warga.</div>
                                @error('nama_pemilik') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-md-4">
                                <label class="form-label small fw-bold text-slate-700 mb-1">Nomor WhatsApp <span class="text-danger">*</span></label>
                                <input type="text" name="no_wa" class="form-control form-control-sm @error('no_wa') is-invalid @enderror"
                                       value="{{ old('no_wa', $umkm->no_wa) }}" required>
                                @error('no_wa') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold text-slate-700 mb-1">Asal Desa <span class="text-danger">*</span></label>
                                <select name="desa" class="form-select form-select-sm @error('desa') is-invalid @enderror" required>
                                    @foreach($desas as $desa)
                                        <option value="{{ $desa->nama_desa }}" {{ $currentDesaNorm === $normDesa($desa->nama_desa) ? 'selected' : '' }}>
                                            {{ $desa->nama_desa }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('desa') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold text-slate-700 mb-1">Kategori / Jenis Usaha <span class="text-danger">*</span></label>
                                <select name="jenis_usaha" class="form-select form-select-sm @error('jenis_usaha') is-invalid @enderror" required>
                                    @foreach($categories as $cat)
                                        <option value="{{ $cat }}" {{ $currentCat === $cat ? 'selected' : '' }}>{{ $cat }}</option>
                                    @endforeach
                                </select>
                                <div class="text-slate-500 mt-1" style="font-size:0.7rem;">Menentukan tagar niche &amp; gaya foto otomatis.</div>
                                @error('jenis_usaha') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label small fw-bold text-slate-700 mb-1">Nomor NIB (OSS RBA)</label>
                                <div class="input-group input-group-sm">
                                    <input type="text" name="nib_number"
                                           class="form-control @error('nib_number') is-invalid @enderror"
                                           value="{{ old('nib_number', $umkm->nib_number) }}" placeholder="13 digit angka (opsional)">
                                    <a href="https://oss.go.id" target="_blank" rel="noopener" class="btn btn-outline-secondary" title="Cek di Website OSS">
                                        <i class="fas fa-external-link-alt"></i>
                                    </a>
                                </div>
                                @error('nib_number') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-bold text-slate-700 mb-1">Status di Etalase Publik</label>
                                <select name="status" class="form-select form-select-sm">
                                    <option value="aktif" {{ old('status', $umkm->status) === 'aktif' ? 'selected' : '' }}>Aktif (Tampil di Etalase &amp; Siap Promosi)</option>
                                    <option value="pending" {{ old('status', $umkm->status) === 'pending' ? 'selected' : '' }}>Pending (Menunggu Verifikasi)</option>
                                    <option value="nonaktif" {{ old('status', $umkm->status) === 'nonaktif' ? 'selected' : '' }}>Nonaktif (Disembunyikan)</option>
                                </select>
                            </div>
                        </div>

                        <div class="p-3 rounded-3 border mb-4" style="background:#f8fafc;border-color:#e2e8f0;">
                            <div class="row g-2">
                                <div class="col-md-6">
                                    <div class="form-check form-switch mb-0">
                                        <input class="form-check-input" type="checkbox" name="is_verified" id="is_verified" value="1" {{ old('is_verified', $umkm->is_verified) ? 'checked' : '' }}>
                                        <label class="form-check-label small fw-semibold text-slate-800" for="is_verified">
                                            Tandai Terverifikasi Resmi <i class="fas fa-check-circle text-primary ms-1"></i>
                                        </label>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-check form-switch mb-0">
                                        <input class="form-check-input" type="checkbox" name="allow_social_promo" id="allow_social_promo" value="1" {{ old('allow_social_promo', $umkm->allow_social_promo) ? 'checked' : '' }}>
                                        <label class="form-check-label small fw-semibold text-slate-800" for="allow_social_promo">
                                            Ikut Giliran Promosi Medsos (FB/IG/TikTok)
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- Akun Medsos UMKM untuk Auto-Mention & Collab --}}
                        <div class="mb-4">
                            <div class="small fw-bold text-slate-800 mb-1">Akun Media Sosial UMKM (Opsional — Memperluas Jangkauan)</div>
                            <div class="text-slate-500 mb-2" style="font-size:0.73rem;">
                                Jika diisi, akun penjual otomatis di-<strong>@mention</strong> pada caption IG/TikTok Kecamatan agar penjual mendapat notifikasi dan dapat langsung me-repost.
                            </div>
                            <div class="row g-2">
                                <div class="col-md-6">
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text bg-light fw-semibold" style="color:#c13584;"><i class="fab fa-instagram me-1"></i>@</span>
                                        <input type="text" name="instagram_handle" class="form-control"
                                               value="{{ old('instagram_handle', $umkm->instagram_handle) }}"
                                               placeholder="username_ig_umkm (tanpa spasi)">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text bg-light fw-semibold text-dark"><i class="fab fa-tiktok me-1"></i>@</span>
                                        <input type="text" name="tiktok_handle" class="form-control"
                                               value="{{ old('tiktok_handle', $umkm->tiktok_handle) }}"
                                               placeholder="username_tiktok_umkm">
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- Tautan Marketplace (Pendampingan Admin) --}}
                        <div class="mb-4">
                            <div class="small fw-bold text-slate-800 mb-1">Tautan Marketplace (Pendampingan Admin)</div>
                            <div class="text-slate-500 mb-2" style="font-size:0.73rem;">
                                Bila diisi, tautan toko otomatis ikut ditampilkan pada komentar pertama Facebook &amp; Smart Link. Semua perubahan tercatat di log audit.
                            </div>
                            <div class="vstack gap-2">
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-light text-success fw-bold" style="width:105px;">Tokopedia</span>
                                    <input type="url" name="tokopedia_url" class="form-control @error('tokopedia_url') is-invalid @enderror"
                                           value="{{ old('tokopedia_url', $umkm->tokopedia_url) }}" placeholder="https://www.tokopedia.com/...">
                                </div>
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-light text-warning fw-bold" style="width:105px;">Shopee</span>
                                    <input type="url" name="shopee_url" class="form-control @error('shopee_url') is-invalid @enderror"
                                           value="{{ old('shopee_url', $umkm->shopee_url) }}" placeholder="https://shopee.co.id/...">
                                </div>
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-light text-dark fw-bold" style="width:105px;">TikTok Shop</span>
                                    <input type="url" name="tiktok_url" class="form-control @error('tiktok_url') is-invalid @enderror"
                                           value="{{ old('tiktok_url', $umkm->tiktok_url) }}" placeholder="https://www.tiktok.com/@...">
                                </div>
                            </div>
                        </div>

                        <div class="mb-0 opacity-75">
                            <label class="form-label small fw-bold text-slate-700 mb-1">Token Akses Mandiri Pemilik (Read-Only)</label>
                            <input type="text" class="form-control form-control-sm bg-light font-monospace"
                                   value="{{ $umkm->manage_token }}" disabled>
                            <div class="form-text" style="font-size:0.71rem;">Untuk mereset token ini, gunakan menu "Reset Akses / Link" di halaman daftar UMKM.</div>
                        </div>
                    </div>

                    <div class="card-footer bg-white border-top py-3 px-4 d-flex justify-content-between align-items-center">
                        <a href="{{ route('kecamatan.umkm.index') }}" class="btn btn-outline-secondary btn-sm rounded-3 px-3">Batal</a>
                        <button type="submit" class="btn btn-sm text-white fw-semibold rounded-3 px-4 py-2" style="background:#0f5c4d;">
                            <i class="fas fa-save me-1"></i> Simpan Perbaikan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

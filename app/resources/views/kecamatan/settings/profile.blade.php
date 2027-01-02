@extends('layouts.kecamatan')

@section('title', 'Pengaturan Profil Aplikasi')

@section('content')
    <div class="container-fluid px-4 py-4">
        <form action="{{ route('kecamatan.settings.profile.update') }}" method="POST" enctype="multipart/form-data" id="profileSettingsForm">
            @csrf
            @method('PUT')

            <!-- Header + Sticky Save Button -->
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                <div>
                    <h4 class="fw-bold text-dark mb-1">Pengaturan Profil Aplikasi</h4>
                    <p class="text-muted small mb-0">Kelola identitas wilayah, tampilan beranda, kontak resmi, dan backup cloud.</p>
                </div>
                <button type="submit" class="btn btn-primary px-4 py-2 rounded-3 fw-semibold shadow-sm">
                    <i class="fas fa-save me-2"></i>Simpan Perubahan
                </button>
            </div>

            <!-- Single Notification Banner -->
            @if(session('success'))
                <div class="alert alert-success border-0 shadow-sm rounded-3 py-2 px-3 mb-4 small d-flex align-items-center gap-2">
                    <i class="fas fa-check-circle"></i>
                    <span>{{ session('success') }}</span>
                </div>
            @endif

            @if($errors->any())
                <div class="alert alert-danger border-0 shadow-sm rounded-3 py-3 px-3 mb-4 small">
                    <div class="fw-bold mb-1"><i class="fas fa-exclamation-triangle me-1"></i>Periksa kembali isian berikut:</div>
                    <ul class="mb-0 ps-3">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="row g-4">
                <div class="col-xl-8">
                    <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
                        <!-- Navigation Tabs -->
                        <div class="card-header bg-white px-4 pt-3 pb-0 border-bottom">
                            <ul class="nav nav-tabs card-header-tabs border-0" id="profileTabs" role="tablist">
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link active fw-semibold small" id="tab-identitas-btn" data-bs-toggle="tab" data-bs-target="#tab-identitas" type="button" role="tab">
                                        <i class="fas fa-id-card me-1"></i> Identitas &amp; Logo
                                    </button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link fw-semibold small" id="tab-beranda-btn" data-bs-toggle="tab" data-bs-target="#tab-beranda" type="button" role="tab">
                                        <i class="fas fa-desktop me-1"></i> Beranda &amp; Peta
                                    </button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link fw-semibold small" id="tab-kontak-btn" data-bs-toggle="tab" data-bs-target="#tab-kontak" type="button" role="tab">
                                        <i class="fas fa-address-book me-1"></i> Kontak &amp; Portal
                                    </button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link fw-semibold small" id="tab-backup-btn" data-bs-toggle="tab" data-bs-target="#tab-backup" type="button" role="tab">
                                        <i class="fab fa-google-drive me-1"></i> Backup Cloud
                                    </button>
                                </li>
                            </ul>
                        </div>

                        <div class="card-body p-4">
                            <div class="tab-content" id="profileTabsContent">
                                <!-- TAB 1: IDENTITAS & LOGO -->
                                <div class="tab-pane fade show active" id="tab-identitas" role="tabpanel">
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label class="form-label small fw-semibold">Nama Branding Utama</label>
                                            <input type="text" name="app_name" value="{{ old('app_name', $profile->app_name) }}"
                                                class="form-control bg-light border-secondary-subtle" placeholder="Contoh: KecamatanSAE" required>
                                            <div class="form-text small">Muncul di judul tab browser dan header sistem.</div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label small fw-semibold">Nama Resmi Wilayah</label>
                                            <input type="text" name="region_name" value="{{ old('region_name', $profile->region_name) }}"
                                                class="form-control bg-light border-secondary-subtle" placeholder="Contoh: Nama Kecamatan" required>
                                            <div class="form-text small">Muncul di sidebar dan kop laporan.</div>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small fw-semibold">Tingkat Wilayah</label>
                                            <select name="region_level" class="form-select bg-light border-secondary-subtle" required>
                                                <option value="desa" {{ old('region_level', $profile->region_level) === 'desa' ? 'selected' : '' }}>Desa</option>
                                                <option value="kecamatan" {{ old('region_level', $profile->region_level) === 'kecamatan' ? 'selected' : '' }}>Kecamatan</option>
                                                <option value="kabupaten" {{ old('region_level', $profile->region_level) === 'kabupaten' ? 'selected' : '' }}>Kabupaten</option>
                                            </select>
                                        </div>
                                        <div class="col-md-8">
                                            <label class="form-label small fw-semibold">Tagline / Slogan</label>
                                            <input type="text" name="tagline" value="{{ old('tagline', $profile->tagline) }}"
                                                class="form-control bg-light border-secondary-subtle" placeholder="Slogan resmi wilayah">
                                        </div>
                                    </div>

                                    <hr class="my-4">

                                    <!-- Logo Sistem -->
                                    <div class="row align-items-center g-3 mb-4">
                                        <div class="col-md-3 text-center">
                                            <div class="p-3 bg-light border rounded-3 d-inline-flex align-items-center justify-content-center" style="min-height: 110px; min-width: 110px;">
                                                @if($profile->logo_path)
                                                    <img id="logo_preview" src="{{ asset('storage/' . $profile->logo_path) }}" class="img-fluid rounded-2" style="max-height: 88px;" alt="Logo">
                                                @else
                                                    <i id="logo_placeholder" class="fas fa-image text-secondary fa-2x"></i>
                                                    <img id="logo_preview" src="#" class="img-fluid rounded-2 d-none" style="max-height: 88px;" alt="Logo">
                                                @endif
                                            </div>
                                        </div>
                                        <div class="col-md-9">
                                            <label class="form-label small fw-semibold">Logo Resmi Wilayah</label>
                                            <input type="file" name="logo_path" accept="image/png,image/jpeg,image/jpg"
                                                onchange="previewImage(this, 'logo_preview', 'logo_placeholder')"
                                                class="form-control form-control-sm">
                                            <div class="form-text small">Format PNG/JPG, maksimal 2 MB. PNG transparan disarankan.</div>
                                        </div>
                                    </div>

                                    <!-- Branding Kreatif -->
                                    <div class="p-3 bg-light border rounded-3">
                                        <div class="row align-items-center g-3">
                                            <div class="col-md-3 text-center">
                                                <div class="p-2 bg-white border rounded-3 d-inline-flex align-items-center justify-content-center" style="min-height: 100px; min-width: 110px;">
                                                    @if($profile->branding_image_path)
                                                        <img id="branding_preview" src="{{ asset('storage/' . $profile->branding_image_path) }}" class="img-fluid rounded-2" style="max-height: 84px;" alt="Branding">
                                                    @else
                                                        <i id="branding_placeholder" class="fas fa-palette text-secondary fa-2x"></i>
                                                        <img id="branding_preview" src="#" class="img-fluid rounded-2 d-none" style="max-height: 84px;" alt="Branding">
                                                    @endif
                                                </div>
                                            </div>
                                            <div class="col-md-9">
                                                <div class="d-flex justify-content-between align-items-center mb-2">
                                                    <label class="form-label small fw-semibold mb-0">Banner Visual Branding Layanan</label>
                                                    <div class="form-check form-switch mb-0">
                                                        <input class="form-check-input" type="checkbox" name="is_branding_active" id="is_branding_active" {{ $profile->is_branding_active ? 'checked' : '' }}>
                                                        <label class="form-check-label small" for="is_branding_active">Tampilkan</label>
                                                    </div>
                                                </div>
                                                <input type="file" name="branding_image_path" accept="image/png,image/jpeg,image/jpg,image/webp"
                                                    onchange="previewImage(this, 'branding_preview', 'branding_placeholder')"
                                                    class="form-control form-control-sm bg-white">
                                                <div class="form-text small">PNG/JPG/WEBP, maksimal 5 MB.</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- TAB 2: BERANDA & PETA -->
                                <div class="tab-pane fade" id="tab-beranda" role="tabpanel">
                                    <!-- Tokoh Utama / Pimpinan -->
                                    <div class="d-flex justify-content-between align-items-center mb-3">
                                        <h6 class="fw-bold mb-0">Foto Pimpinan (Hero Beranda)</h6>
                                        <div class="form-check form-switch mb-0">
                                            <input class="form-check-input" type="checkbox" id="heroActive" name="hero_image_active" {{ $profile->hero_image_active ? 'checked' : '' }}>
                                            <label class="form-check-label small fw-semibold" for="heroActive">Tampilkan</label>
                                        </div>
                                    </div>
                                    <div class="row g-3 align-items-start mb-4">
                                        <div class="col-md-4">
                                            <div class="bg-light border rounded-3 p-2 text-center">
                                                @if($profile->hero_image_path)
                                                    <img id="hero_preview" src="{{ asset('storage/' . $profile->hero_image_path) }}" class="img-fluid rounded-2" style="max-height: 180px;" alt="Pimpinan">
                                                @else
                                                    <div id="hero_placeholder" class="py-5 text-secondary small"><i class="fas fa-user fa-2x d-block mb-1"></i>Belum ada foto</div>
                                                    <img id="hero_preview" src="#" class="img-fluid rounded-2 d-none" style="max-height: 180px;" alt="Pimpinan">
                                                @endif
                                            </div>
                                        </div>
                                        <div class="col-md-8">
                                            <div class="mb-2">
                                                <label class="form-label small fw-semibold">Upload Foto Pimpinan (PNG/JPG/WEBP, maks 2 MB)</label>
                                                <input type="file" name="hero_image_path" accept="image/jpeg,image/jpg,image/png,image/webp"
                                                    onchange="previewImage(this, 'hero_preview', 'hero_placeholder')" class="form-control form-control-sm">
                                            </div>
                                            <div class="row g-2">
                                                <div class="col-md-6">
                                                    <label class="form-label small fw-semibold">Nama Pimpinan</label>
                                                    <input type="text" name="leader_name" value="{{ old('leader_name', $profile->leader_name) }}" class="form-control form-control-sm">
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label small fw-semibold">Jabatan / Gelar</label>
                                                    <input type="text" name="leader_title" value="{{ old('leader_title', $profile->leader_title) }}" class="form-control form-control-sm">
                                                </div>
                                                <div class="col-12">
                                                    <label class="form-label small fw-semibold">Keterangan Foto (Alt Text)</label>
                                                    <input type="text" name="hero_image_alt" value="{{ old('hero_image_alt', $profile->hero_image_alt) }}" class="form-control form-control-sm">
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <hr class="my-4">

                                    <!-- Background Pemandangan -->
                                    <h6 class="fw-bold mb-3">Background Pemandangan Beranda</h6>
                                    <div class="row g-3 align-items-center mb-4">
                                        <div class="col-md-4">
                                            <div class="ratio ratio-16x9 bg-light border rounded-3 overflow-hidden">
                                                @if($profile->hero_bg_path)
                                                    <img id="bg_preview" src="{{ asset('storage/' . $profile->hero_bg_path) }}" class="w-100 h-100 object-fit-cover" alt="Background">
                                                @else
                                                    <div id="bg_placeholder" class="d-flex align-items-center justify-content-center text-secondary"><i class="fas fa-mountain fa-2x"></i></div>
                                                    <img id="bg_preview" src="#" class="w-100 h-100 object-fit-cover d-none" alt="Background">
                                                @endif
                                            </div>
                                        </div>
                                        <div class="col-md-8">
                                            <div class="mb-3">
                                                <label class="form-label small fw-semibold">Upload Gambar Background (maks 3 MB)</label>
                                                <input type="file" name="hero_bg_path" accept="image/jpeg,image/png,image/jpg"
                                                    onchange="previewImage(this, 'bg_preview', 'bg_placeholder')" class="form-control form-control-sm">
                                            </div>
                                            <div class="row g-3">
                                                <div class="col-6">
                                                    <div class="d-flex justify-content-between small">
                                                        <span class="fw-semibold">Transparansi</span>
                                                        <strong id="opacityValue">{{ $profile->hero_bg_opacity ?? 10 }}%</strong>
                                                    </div>
                                                    <input type="range" name="hero_bg_opacity" class="form-range" min="0" max="100"
                                                        value="{{ $profile->hero_bg_opacity ?? 10 }}"
                                                        oninput="document.getElementById('opacityValue').innerText = this.value + '%'">
                                                </div>
                                                <div class="col-6">
                                                    <div class="d-flex justify-content-between small">
                                                        <span class="fw-semibold">Blur</span>
                                                        <strong id="blurValue">{{ $profile->hero_bg_blur ?? 0 }}px</strong>
                                                    </div>
                                                    <input type="range" name="hero_bg_blur" class="form-range" min="0" max="20"
                                                        value="{{ $profile->hero_bg_blur ?? 0 }}"
                                                        oninput="document.getElementById('blurValue').innerText = this.value + 'px'">
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <hr class="my-4">

                                    <!-- Galeri & Peta -->
                                    <h6 class="fw-bold mb-3">Galeri Potensi &amp; Titik Pusat Peta</h6>
                                    <div class="row g-3 mb-3">
                                        <div class="col-md-6">
                                            <label class="form-label small fw-semibold">Visual Pariwisata</label>
                                            <div class="ratio ratio-16x9 bg-light border rounded-3 overflow-hidden mb-2">
                                                @if($profile->image_pariwisata)
                                                    <img id="pariwisata_preview" src="{{ asset('storage/' . $profile->image_pariwisata) }}" class="w-100 h-100 object-fit-cover" alt="Pariwisata">
                                                @else
                                                    <div id="pariwisata_placeholder" class="d-flex align-items-center justify-content-center text-secondary"><i class="fas fa-camera fa-lg"></i></div>
                                                    <img id="pariwisata_preview" src="#" class="w-100 h-100 object-fit-cover d-none" alt="Pariwisata">
                                                @endif
                                            </div>
                                            <input type="file" name="image_pariwisata" accept="image/jpeg,image/png,image/jpg"
                                                onchange="previewImage(this, 'pariwisata_preview', 'pariwisata_placeholder')" class="form-control form-control-sm">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label small fw-semibold">Visual Festival Budaya</label>
                                            <div class="ratio ratio-16x9 bg-light border rounded-3 overflow-hidden mb-2">
                                                @if($profile->image_festival)
                                                    <img id="festival_preview" src="{{ asset('storage/' . $profile->image_festival) }}" class="w-100 h-100 object-fit-cover" alt="Festival">
                                                @else
                                                    <div id="festival_placeholder" class="d-flex align-items-center justify-content-center text-secondary"><i class="fas fa-camera fa-lg"></i></div>
                                                    <img id="festival_preview" src="#" class="w-100 h-100 object-fit-cover d-none" alt="Festival">
                                                @endif
                                            </div>
                                            <input type="file" name="image_festival" accept="image/jpeg,image/png,image/jpg"
                                                onchange="previewImage(this, 'festival_preview', 'festival_placeholder')" class="form-control form-control-sm">
                                        </div>
                                    </div>
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label class="form-label small fw-semibold">Latitude Pusat Peta</label>
                                            <input type="number" step="any" name="map_latitude" value="{{ old('map_latitude', $profile->map_latitude ?? \App\Models\AppProfile::DEFAULT_MAP_LATITUDE) }}" class="form-control form-control-sm">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label small fw-semibold">Longitude Pusat Peta</label>
                                            <input type="number" step="any" name="map_longitude" value="{{ old('map_longitude', $profile->map_longitude ?? \App\Models\AppProfile::DEFAULT_MAP_LONGITUDE) }}" class="form-control form-control-sm">
                                        </div>
                                        <div class="col-12">
                                            <div class="form-text small text-muted mt-0">
                                                <i class="fas fa-circle-info me-1"></i>
                                                Klik kanan langsung pada titik bangunan kantor di Google Maps untuk menyalin koordinat tepat (hindari menyalin <code>@lat,lng</code> dari address bar URL). Koordinat ini otomatis menyinkronkan pin Kantor pada peta wilayah.
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- TAB 3: KONTAK, JAM LAYANAN & MENU PORTAL -->
                                <div class="tab-pane fade" id="tab-kontak" role="tabpanel">
                                    <div class="row g-3 mb-4">
                                        <div class="col-12">
                                            <label class="form-label small fw-semibold">Alamat Kantor Resmi</label>
                                            <textarea name="address" rows="2" class="form-control form-control-sm">{{ old('address', $profile->address) }}</textarea>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small fw-semibold">Telepon Kantor</label>
                                            <input type="text" name="phone" value="{{ old('phone', $profile->phone) }}" class="form-control form-control-sm" placeholder="(0335) 123456">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small fw-semibold">WA Admin Layanan (KTP/KK)</label>
                                            <input type="text" name="whatsapp_service" value="{{ old('whatsapp_service', $profile->whatsapp_service) }}" class="form-control form-control-sm" placeholder="08xxxxxxxxxx">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small fw-semibold">WA Admin Pengaduan</label>
                                            <input type="text" name="whatsapp_complaint" value="{{ old('whatsapp_complaint', $profile->whatsapp_complaint) }}" class="form-control form-control-sm" placeholder="08xxxxxxxxxx">
                                        </div>
                                        <div class="col-md-12">
                                            <label class="form-label small fw-semibold mb-1">Nomor WA Operator Pengaduan Cadangan (Opsional)</label>
                                            <input type="text" name="whatsapp_complaint_backup" value="{{ old('whatsapp_complaint_backup', $profile->whatsapp_complaint_backup) }}" class="form-control form-control-sm" placeholder="Pisahkan dengan koma, mis. 0812xxxx, 0813xxxx">
                                            <div class="form-text small">Jika operator utama sedang dinas luar/cuti, notifikasi &amp; rekap pagi juga dikirim ke nomor cadangan ini.</div>
                                        </div>
                                        <div class="col-12">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" name="is_operator_notification_enabled" id="notifOp" value="1"
                                                    {{ ($profile->is_operator_notification_enabled ?? true) ? 'checked' : '' }}>
                                                <label class="form-check-label small fw-semibold" for="notifOp">Kirim notifikasi WhatsApp otomatis ke Admin Layanan/Pengaduan saat ada aktivitas warga</label>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Jam Layanan (sejajar 3 kolom = 12) -->
                                    <h6 class="fw-bold mb-2">Jam Layanan Kantor</h6>
                                    <div class="row g-3 mb-4">
                                        <div class="col-md-4">
                                            <label class="form-label small fw-semibold">Senin – Kamis</label>
                                            <input type="text" name="office_hours_mon_thu" value="{{ old('office_hours_mon_thu', $profile->office_hours_mon_thu) }}" class="form-control form-control-sm" placeholder="07:30 - 16:00 WIB">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small fw-semibold">Jumat</label>
                                            <input type="text" name="office_hours_fri" value="{{ old('office_hours_fri', $profile->office_hours_fri) }}" class="form-control form-control-sm" placeholder="07:30 - 15:00 WIB">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small fw-semibold text-muted">Sabtu – Minggu</label>
                                            <input type="text" class="form-control form-control-sm bg-light text-muted" value="Libur" readonly>
                                        </div>
                                    </div>

                                    <!-- Jejaring Sosial -->
                                    <h6 class="fw-bold mb-2">Tautan Media Sosial Resmi</h6>
                                    <div class="row g-3 mb-4">
                                        <div class="col-md-6">
                                            <label class="form-label small">Instagram</label>
                                            <input type="url" name="instagram_url" value="{{ old('instagram_url', $profile->instagram_url) }}" class="form-control form-control-sm" placeholder="https://instagram.com/...">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label small">Facebook</label>
                                            <input type="url" name="facebook_url" value="{{ old('facebook_url', $profile->facebook_url) }}" class="form-control form-control-sm" placeholder="https://facebook.com/...">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label small">YouTube</label>
                                            <input type="url" name="youtube_url" value="{{ old('youtube_url', $profile->youtube_url) }}" class="form-control form-control-sm" placeholder="https://youtube.com/@...">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label small">X (Twitter)</label>
                                            <input type="url" name="x_url" value="{{ old('x_url', $profile->x_url) }}" class="form-control form-control-sm" placeholder="https://x.com/...">
                                        </div>
                                    </div>

                                    <hr class="my-4">

                                    <!-- Visibilitas Menu Portal Publik -->
                                    <h6 class="fw-bold mb-3">Visibilitas Menu Halaman Depan (Portal Publik)</h6>
                                    <div class="row g-2">
                                        @php
                                            $portalMenus = [
                                                ['name' => 'is_menu_pelayanan_active', 'label' => 'Menu Pelayanan', 'checked' => $profile->is_menu_pelayanan_active ?? true],
                                                ['name' => 'is_menu_pengaduan_active', 'label' => 'Menu Pengaduan', 'checked' => (bool) $profile->is_menu_pengaduan_active],
                                                ['name' => 'is_menu_berita_active', 'label' => 'Menu Berita', 'checked' => $profile->is_menu_berita_active ?? true],
                                                ['name' => 'is_menu_statistik_active', 'label' => 'Menu Statistik', 'checked' => $profile->is_menu_statistik_active ?? true],
                                                ['name' => 'is_menu_umkm_active', 'label' => 'Menu UMKM & Loker', 'checked' => (bool) $profile->is_menu_umkm_active],
                                            ];
                                        @endphp
                                        @foreach($portalMenus as $pm)
                                            <div class="col-md-6">
                                                <div class="p-2 px-3 bg-light border rounded-3 d-flex justify-content-between align-items-center">
                                                    <span class="small fw-semibold">{{ $pm['label'] }}</span>
                                                    <div class="form-check form-switch mb-0">
                                                        <input class="form-check-input" type="checkbox" name="{{ $pm['name'] }}" {{ $pm['checked'] ? 'checked' : '' }}>
                                                    </div>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>

                                <!-- TAB 4: BACKUP CLOUD (GOOGLE DRIVE) -->
                                <div class="tab-pane fade" id="tab-backup" role="tabpanel">
                                    <div class="d-flex justify-content-between align-items-center p-3 bg-light border rounded-3 mb-3">
                                        <div>
                                            <div class="fw-bold small">Aktifkan Backup Otomatis Google Drive</div>
                                            <div class="text-muted small">Mencadangkan database harian &amp; file mingguan secara berkala.</div>
                                        </div>
                                        <div class="form-check form-switch mb-0">
                                            <input class="form-check-input" type="checkbox" name="is_backup_active" value="1" {{ $profile->is_backup_active ? 'checked' : '' }}>
                                        </div>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label small fw-semibold">Status Google Service Account JSON Key</label>
                                        @if(!empty($googleDriveClientEmail))
                                            <div class="alert alert-success py-2 px-3 small mb-2 d-flex justify-content-between align-items-center">
                                                <span><i class="fas fa-lock me-1"></i>Kunci tersimpan aman: <code>{{ $googleDriveClientEmail }}</code></span>
                                                <div class="form-check mb-0">
                                                    <input class="form-check-input" type="checkbox" name="clear_google_drive_json" value="1" id="clearGdriveKey">
                                                    <label class="form-check-label small text-danger" for="clearGdriveKey">Hapus Key</label>
                                                </div>
                                            </div>
                                        @else
                                            <div class="alert alert-secondary py-2 px-3 small mb-2">Belum ada Service Account JSON Key yang disimpan.</div>
                                        @endif
                                        <textarea name="google_drive_json" rows="4" class="form-control form-control-sm font-monospace"
                                            placeholder="Kosongkan jika tidak ingin mengganti key. Tempel isi JSON baru di sini untuk memperbarui..."></textarea>
                                        <div class="form-text small">Demi keamanan, isi private key yang tersimpan tidak pernah ditampilkan kembali di layar.</div>
                                    </div>

                                    <div class="row g-3">
                                        <div class="col-md-8">
                                            <label class="form-label small fw-semibold">ID Folder Google Drive</label>
                                            <input type="text" name="google_drive_folder_id" value="{{ old('google_drive_folder_id', $profile->google_drive_folder_id) }}"
                                                class="form-control form-control-sm" placeholder="Contoh: 1abc123...">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small fw-semibold">Frekuensi Backup</label>
                                            <select name="backup_frequency" class="form-select form-select-sm">
                                                <option value="daily" {{ $profile->backup_frequency === 'daily' ? 'selected' : '' }}>Harian (Daily)</option>
                                                <option value="weekly" {{ $profile->backup_frequency === 'weekly' ? 'selected' : '' }}>Mingguan (Weekly)</option>
                                                <option value="monthly" {{ $profile->backup_frequency === 'monthly' ? 'selected' : '' }}>Bulanan (Monthly)</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="card-footer bg-light px-4 py-3 d-flex justify-content-end border-top">
                            <button type="submit" class="btn btn-primary px-4 rounded-3 fw-semibold">
                                <i class="fas fa-save me-2"></i>Simpan Perubahan
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Sidebar Pintasan & Audit -->
                <div class="col-xl-4">
                    <div class="card border-0 shadow-sm rounded-4 mb-4">
                        <div class="card-header bg-white py-3 px-4 border-bottom">
                            <h6 class="fw-bold mb-0">Pengaturan Terpisah</h6>
                        </div>
                        <div class="list-group list-group-flush small">
                            <a href="{{ route('kecamatan.settings.bot.index') }}" class="list-group-item list-group-item-action px-4 py-3 d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="fw-semibold text-dark"><i class="fab fa-whatsapp text-success me-2"></i>Bot WhatsApp &amp; AI</div>
                                    <div class="text-muted">Nomor Bot WA, API Key Gemini, &amp; Menu Bot</div>
                                </div>
                                <i class="fas fa-chevron-right text-muted"></i>
                            </a>
                            <a href="{{ route('kecamatan.settings.bot.trusted-memory.index') }}" class="list-group-item list-group-item-action px-4 py-3 d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="fw-semibold text-dark"><i class="fas fa-user-shield text-primary me-2"></i>Nomor Khusus WA</div>
                                    <div class="text-muted">Izin pembuat berita WA &amp; PIN</div>
                                </div>
                                <i class="fas fa-chevron-right text-muted"></i>
                            </a>
                            <a href="{{ route('kecamatan.berita.targets.index') }}" class="list-group-item list-group-item-action px-4 py-3 d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="fw-semibold text-dark"><i class="fas fa-globe text-info me-2"></i>Target Website Berita</div>
                                    <div class="text-muted">Login CMS Pemkab &amp; multi-website</div>
                                </div>
                                <i class="fas fa-chevron-right text-muted"></i>
                            </a>
                            <a href="{{ route('kecamatan.settings.backup.index') }}" class="list-group-item list-group-item-action px-4 py-3 d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="fw-semibold text-dark"><i class="fas fa-database text-warning me-2"></i>Backup &amp; Restore</div>
                                    <div class="text-muted">Riwayat cadangan &amp; pemulihan</div>
                                </div>
                                <i class="fas fa-chevron-right text-muted"></i>
                            </a>
                        </div>
                    </div>

                    <div class="card border-0 shadow-sm rounded-4">
                        <div class="card-body p-4">
                            <h6 class="fw-bold mb-3">Audit Perubahan Terakhir</h6>
                            <div class="d-flex align-items-start gap-3 small">
                                <i class="fas fa-history text-muted mt-1"></i>
                                <div>
                                    <div class="text-muted">Terakhir diperbarui oleh:</div>
                                    <div class="fw-bold text-dark">{{ $profile->editor ? $profile->editor->nama_lengkap : 'Sistem' }}</div>
                                    <div class="text-muted">{{ $profile->updated_at ? $profile->updated_at->format('d M Y, H:i') : '-' }} WIB</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <script>
        function previewImage(input, previewId, placeholderId) {
            const preview = document.getElementById(previewId);
            const placeholder = document.getElementById(placeholderId);
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                reader.onload = function (e) {
                    preview.src = e.target.result;
                    preview.classList.remove('d-none');
                    if (placeholder) placeholder.classList.add('d-none');
                };
                reader.readAsDataURL(input.files[0]);
            }
        }
    </script>
@endsection

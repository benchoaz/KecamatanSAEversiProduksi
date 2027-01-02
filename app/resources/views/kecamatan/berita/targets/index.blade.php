@extends('layouts.kecamatan')

@php
    $profile = appProfile();
    $regionFull = $profile->full_region_name ?: 'Kecamatan';
    $regionShort = $profile->short_region_name;
    $regionSlug = strtolower((string) preg_replace('/[^a-z0-9]+/i', '', $regionShort)) ?: 'kecamatan';
    $parentSlug = strtolower((string) preg_replace('/[^a-z0-9]+/i', '', $profile->short_parent_region_name)) ?: 'kabupaten';
    $govBaseUrl = rtrim((string) (config('services.app_defaults.gov_website_url') ?: "https://{$regionSlug}.{$parentSlug}kab.go.id"), '/');
    $govHost = parse_url($govBaseUrl, PHP_URL_HOST) ?: "{$regionSlug}.{$parentSlug}kab.go.id";
@endphp

@section('title', 'Pengaturan Target Website Berita')

@section('content')
    <div class="container-fluid px-4 py-4">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
            <div>
                <a href="{{ route('kecamatan.berita.index') }}"
                    class="btn btn-link text-slate-500 text-decoration-none p-0 small fw-bold mb-1">
                    <i class="fas fa-arrow-left me-1"></i> Kembali ke Daftar Berita
                </a>
                <h4 class="fw-bold text-slate-800 mb-1">Target Website Distribusi Berita</h4>
                <p class="text-slate-500 small mb-0">
                    Kelola kredensial login website tujuan (disimpan terenkripsi). Berita yang diterbitkan di KecamatanSAE dapat langsung terkirim ke website-website ini.
                </p>
            </div>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-outline-primary rounded-3 fw-bold btn-sm px-3"
                    onclick="applyPemkabPreset()">
                    <i class="fas fa-magic me-1"></i> Preset {{ $govHost }}
                </button>
            </div>
        </div>

        @if(session('success'))
            <div class="alert alert-success border-0 shadow-sm rounded-4 mb-4">
                <i class="fas fa-check-circle me-2"></i> {{ session('success') }}
            </div>
        @endif

        @if(session('error'))
            <div class="alert alert-danger border-0 shadow-sm rounded-4 mb-4">
                <i class="fas fa-exclamation-triangle me-2"></i> {{ session('error') }}
            </div>
        @endif

        @if($errors->any())
            <div class="alert alert-danger border-0 shadow-sm rounded-4 mb-4">
                <ul class="mb-0 small">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="row g-4">
            <!-- Form Tambah Target Baru -->
            <div class="col-lg-5">
                <div class="card border-0 shadow-premium rounded-4 overflow-hidden">
                    <div class="card-header bg-white py-3 px-4 border-bottom border-light">
                        <h5 class="mb-0 fw-bold fs-6"><i class="fas fa-globe me-2 text-primary"></i>Tambah Target Website</h5>
                    </div>
                    <form action="{{ route('kecamatan.berita.targets.store') }}" method="POST">
                        @csrf
                        <div class="card-body p-4">
                            <div class="mb-3">
                                <label class="form-label small fw-bold text-slate-700">Nama Target</label>
                                <input type="text" name="name" id="f-name" class="form-control bg-slate-50 border-slate-200"
                                    placeholder="Contoh: Portal Resmi {{ $regionFull }} (Pemkab)" value="{{ old('name') }}" required>
                            </div>

                            <div class="mb-3">
                                <label class="form-label small fw-bold text-slate-700">Tipe Adapter</label>
                                <select name="adapter_type" id="f-adapter" class="form-select bg-slate-50 border-slate-200"
                                    onchange="toggleAdapterFields()" required>
                                    @foreach($adapterOptions as $val => $label)
                                        <option value="{{ $val }}" {{ old('adapter_type') === $val ? 'selected' : '' }}>
                                            {{ $label }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="mb-3">
                                <label class="form-label small fw-bold text-slate-700">Base URL Website</label>
                                <input type="url" name="base_url" id="f-base-url" class="form-control bg-slate-50 border-slate-200"
                                    placeholder="{{ $govBaseUrl }}" value="{{ old('base_url') }}" required>
                            </div>

                            <div id="cms-paths-group" class="row g-2 mb-3">
                                <div class="col-4">
                                    <label class="form-label small fw-bold text-slate-700">Path Login</label>
                                    <input type="text" name="login_path" id="f-login-path"
                                        class="form-control form-control-sm bg-slate-50" value="{{ old('login_path', '/cms/login') }}">
                                </div>
                                <div class="col-4">
                                    <label class="form-label small fw-bold text-slate-700">Path Create</label>
                                    <input type="text" name="create_path" id="f-create-path"
                                        class="form-control form-control-sm bg-slate-50" value="{{ old('create_path', '/cms/berita-create') }}">
                                </div>
                                <div class="col-4">
                                    <label class="form-label small fw-bold text-slate-700">Path Store</label>
                                    <input type="text" name="store_path" id="f-store-path"
                                        class="form-control form-control-sm bg-slate-50" value="{{ old('store_path', '/cms/berita-store') }}">
                                </div>
                            </div>

                            <div id="cred-login-group" class="p-3 bg-slate-50 rounded-3 border border-slate-200 mb-3">
                                <div class="small fw-bold text-slate-700 mb-2">
                                    <i class="fas fa-lock me-1 text-success"></i> Kredensial Login (Terenkripsi)
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small text-slate-600 mb-1">Email / Username Login CMS</label>
                                    <input type="text" name="cred_email" class="form-control form-control-sm"
                                        placeholder="admin.{{ $regionSlug }}@{{ $parentSlug }}kab.go.id" autocomplete="off">
                                </div>
                                <div>
                                    <label class="form-label small text-slate-600 mb-1">Kata Sandi / Application Password</label>
                                    <input type="password" name="cred_password" class="form-control form-control-sm"
                                        placeholder="••••••••••••" autocomplete="new-password">
                                </div>
                            </div>

                            <div id="cred-token-group" class="p-3 bg-slate-50 rounded-3 border border-slate-200 mb-3 d-none">
                                <div class="small fw-bold text-slate-700 mb-2">
                                    <i class="fas fa-key me-1 text-primary"></i> Token Webhook / REST API
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small text-slate-600 mb-1">Bearer Token</label>
                                    <input type="password" name="cred_token" class="form-control form-control-sm" autocomplete="new-password">
                                </div>
                                <div>
                                    <label class="form-label small text-slate-600 mb-1">HMAC Secret (Opsional)</label>
                                    <input type="password" name="cred_hmac_secret" class="form-control form-control-sm" autocomplete="new-password">
                                </div>
                            </div>

                            <div class="row g-2 mb-3">
                                <div class="col-6">
                                    <label class="form-label small fw-bold text-slate-700">Status Default Kirim</label>
                                    <select name="default_action" class="form-select form-select-sm bg-slate-50">
                                        <option value="publish">Langsung Publish</option>
                                        <option value="draft">Simpan sebagai Draft</option>
                                    </select>
                                </div>
                                <div class="col-6 d-flex flex-column justify-content-end gap-1">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="is_active" value="1" id="c-active" checked>
                                        <label class="form-check-label small" for="c-active">Aktif</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="is_default_selected" value="1" id="c-default" checked>
                                        <label class="form-check-label small" for="c-default">Centang otomatis</label>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="card-footer bg-slate-50 border-0 p-3">
                            <button type="submit" class="btn btn-primary w-100 rounded-3 fw-bold">
                                <i class="fas fa-plus me-1"></i> Simpan Target Website
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Daftar Target Terdaftar -->
            <div class="col-lg-7">
                <div class="card border-0 shadow-premium rounded-4 overflow-hidden">
                    <div class="card-header bg-white py-3 px-4 border-bottom border-light d-flex justify-content-between align-items-center">
                        <h5 class="mb-0 fw-bold fs-6">Daftar Website Tujuan ({{ $targets->count() }})</h5>
                        <span class="badge bg-primary-subtle text-primary">Website internal KecamatanSAE selalu aktif</span>
                    </div>
                    <div class="card-body p-0">
                        @forelse($targets as $target)
                            <div class="p-4 border-bottom border-slate-100">
                                <div class="d-flex justify-content-between align-items-start gap-3">
                                    <div>
                                        <div class="d-flex align-items-center gap-2 mb-1">
                                            <span class="fw-bold text-slate-800">{{ $target->name }}</span>
                                            @if($target->is_active)
                                                <span class="badge bg-success-subtle text-success">Aktif</span>
                                            @else
                                                <span class="badge bg-secondary-subtle text-secondary">Nonaktif</span>
                                            @endif
                                            @if($target->is_default_selected)
                                                <span class="badge bg-info-subtle text-info">Default</span>
                                            @endif
                                        </div>
                                        <div class="small text-slate-500 mb-1">
                                            <i class="fas fa-link me-1"></i>
                                            <a href="{{ $target->base_url }}" target="_blank" class="text-decoration-none">{{ $target->base_url }}</a>
                                            <span class="mx-1">•</span>
                                            <span>{{ $target->adapter_label }}</span>
                                        </div>
                                        <div class="small text-slate-500 mb-2">
                                            <i class="fas fa-shield-alt me-1 text-success"></i> {{ $target->credential_summary }}
                                        </div>

                                        @if($target->last_health_check_at)
                                            <div class="small {{ $target->last_health_status === 'ok' ? 'text-success' : 'text-danger' }}">
                                                <i class="fas {{ $target->last_health_status === 'ok' ? 'fa-check-circle' : 'fa-times-circle' }} me-1"></i>
                                                {{ $target->last_health_message }}
                                                <span class="text-slate-400">({{ $target->last_health_check_at->diffForHumans() }})</span>
                                            </div>
                                        @endif

                                        @if(!empty($target->cached_categories))
                                            <div class="mt-2 d-flex flex-wrap gap-1">
                                                @foreach($target->cached_categories as $cat)
                                                    <span class="badge bg-light text-dark border small fw-normal">{{ $cat['name'] ?? $cat['id'] }}</span>
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>

                                    <div class="d-flex flex-column gap-2 flex-shrink-0">
                                        <form action="{{ route('kecamatan.berita.targets.test', $target->id) }}" method="POST">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-success rounded-3 fw-bold w-100">
                                                <i class="fas fa-plug me-1"></i> Test Login & Sync
                                            </button>
                                        </form>
                                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-3"
                                            data-bs-toggle="collapse" data-bs-target="#edit-target-{{ $target->id }}">
                                            <i class="fas fa-edit me-1"></i> Edit Kredensial
                                        </button>
                                        <form action="{{ route('kecamatan.berita.targets.destroy', $target->id) }}" method="POST"
                                            onsubmit="return confirm('Hapus target website {{ $target->name }}?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger rounded-3 w-100">
                                                <i class="fas fa-trash me-1"></i> Hapus
                                            </button>
                                        </form>
                                    </div>
                                </div>

                                <!-- Inline Edit Collapse -->
                                <div class="collapse mt-3 pt-3 border-top border-slate-100" id="edit-target-{{ $target->id }}">
                                    <form action="{{ route('kecamatan.berita.targets.update', $target->id) }}" method="POST">
                                        @csrf
                                        @method('PUT')
                                        <div class="row g-2">
                                            <div class="col-md-6">
                                                <label class="form-label small fw-bold">Nama Target</label>
                                                <input type="text" name="name" class="form-control form-control-sm" value="{{ $target->name }}" required>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label small fw-bold">Tipe Adapter</label>
                                                <select name="adapter_type" class="form-select form-select-sm" required>
                                                    @foreach($adapterOptions as $val => $label)
                                                        <option value="{{ $val }}" {{ $target->adapter_type === $val ? 'selected' : '' }}>{{ $label }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-md-12">
                                                <label class="form-label small fw-bold">Base URL</label>
                                                <input type="url" name="base_url" class="form-control form-control-sm" value="{{ $target->base_url }}" required>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label small">Path Login</label>
                                                <input type="text" name="login_path" class="form-control form-control-sm" value="{{ $target->login_path }}">
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label small">Path Create</label>
                                                <input type="text" name="create_path" class="form-control form-control-sm" value="{{ $target->create_path }}">
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label small">Path Store</label>
                                                <input type="text" name="store_path" class="form-control form-control-sm" value="{{ $target->store_path }}">
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label small">Email / Username Baru (kosongkan jika tetap)</label>
                                                <input type="text" name="cred_email" class="form-control form-control-sm" autocomplete="off">
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label small">Password Baru (kosongkan jika tetap)</label>
                                                <input type="password" name="cred_password" class="form-control form-control-sm" autocomplete="new-password">
                                            </div>
                                            @if(!empty($target->cached_categories))
                                                <div class="col-md-6">
                                                    <label class="form-label small">Kategori Default CMS</label>
                                                    <select name="default_category_id" class="form-select form-select-sm">
                                                        <option value="">Otomatis cocokkan nama kategori</option>
                                                        @foreach($target->cached_categories as $cat)
                                                            <option value="{{ $cat['id'] }}"
                                                                {{ ($target->default_config['default_category_id'] ?? '') === $cat['id'] ? 'selected' : '' }}>
                                                                {{ $cat['name'] }}
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                            @endif
                                            <div class="col-md-6">
                                                <label class="form-label small">Status Default Kirim</label>
                                                <select name="default_action" class="form-select form-select-sm">
                                                    <option value="publish" {{ ($target->default_config['default_action'] ?? 'publish') === 'publish' ? 'selected' : '' }}>Langsung Publish</option>
                                                    <option value="draft" {{ ($target->default_config['default_action'] ?? 'publish') === 'draft' ? 'selected' : '' }}>Simpan Draft</option>
                                                </select>
                                            </div>
                                            <div class="col-12 d-flex align-items-center justify-content-between mt-2">
                                                <div class="d-flex gap-3">
                                                    <div class="form-check">
                                                        <input class="form-check-input" type="checkbox" name="is_active" value="1" {{ $target->is_active ? 'checked' : '' }}>
                                                        <label class="form-check-label small">Aktif</label>
                                                    </div>
                                                    <div class="form-check">
                                                        <input class="form-check-input" type="checkbox" name="is_default_selected" value="1" {{ $target->is_default_selected ? 'checked' : '' }}>
                                                        <label class="form-check-label small">Centang otomatis</label>
                                                    </div>
                                                </div>
                                                <button type="submit" class="btn btn-sm btn-primary rounded-3 fw-bold px-3">
                                                    Simpan Perubahan
                                                </button>
                                            </div>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        @empty
                            <div class="p-5 text-center text-slate-400">
                                <i class="fas fa-globe fa-2x mb-2"></i>
                                <p class="small mb-0">Belum ada target website eksternal. Klik tombol <strong>Preset {{ $govHost }}</strong> di atas untuk langsung mengisi konfigurasi.</p>
                            </div>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
        <script>
            function toggleAdapterFields() {
                const adapter = document.getElementById('f-adapter').value;
                const cmsPaths = document.getElementById('cms-paths-group');
                const loginGroup = document.getElementById('cred-login-group');
                const tokenGroup = document.getElementById('cred-token-group');

                cmsPaths.classList.toggle('d-none', adapter !== 'laravel_cms_session' && adapter !== 'custom_webhook');
                loginGroup.classList.toggle('d-none', adapter !== 'laravel_cms_session' && adapter !== 'wordpress_rest');
                tokenGroup.classList.toggle('d-none', adapter !== 'custom_webhook');
            }

            function applyPemkabPreset() {
                document.getElementById('f-name').value = @json("Portal Resmi {$regionFull} (Pemkab)");
                document.getElementById('f-adapter').value = 'laravel_cms_session';
                document.getElementById('f-base-url').value = @json($govBaseUrl);
                document.getElementById('f-login-path').value = '/cms/login';
                document.getElementById('f-create-path').value = '/cms/berita-create';
                document.getElementById('f-store-path').value = '/cms/berita-store';
                toggleAdapterFields();
                document.querySelector('input[name="cred_email"]').focus();
            }

            document.addEventListener('DOMContentLoaded', toggleAdapterFields);
        </script>
    @endpush
@endsection

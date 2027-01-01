@extends('layouts.kecamatan')

@section('title', 'Tambah Pengguna Baru')

@section('content')
    <div class="container-fluid py-4">
        <div class="row justify-content-center">
            <div class="col-lg-8">
                <!-- Header & Access Rules Alert -->
                <div class="mb-4">
                    <nav aria-label="breadcrumb">
                        <ol class="breadcrumb mb-1">
                            <li class="breadcrumb-item"><a href="{{ route('kecamatan.users.index') }}">Manajemen
                                    Pengguna</a></li>
                            <li class="breadcrumb-item active" aria-current="page">Tambah Baru</li>
                        </ol>
                    </nav>
                    <h4 class="fw-bold">Pendaftaran Pengguna Baru</h4>
                    <p class="text-muted">Tentukan hak akses dan penempatan unit kerja pengguna secara tepat.</p>
                </div>

                <div class="alert bg-soft-primary border-0 rounded-4 mb-4">
                    <div class="d-flex gap-3">
                        <i class="fas fa-shield-alt text-primary fs-4 mt-1"></i>
                        <div>
                            <h6 class="fw-bold text-primary mb-1">Aturan Keamanan Sistem</h6>
                            <ul class="mb-0 small text-dark opacity-75">
                                <li><strong>Super Admin & Kec:</strong> Tidak terikat pada desa tertentu.</li>
                                <li><strong>Operator Desa:</strong> Wajib dipilihkan desa penempatan untuk membatasi ruang
                                    lingkup data.</li>
                                <li><strong>Username:</strong> Bersifat permanen dan tidak dapat diubah di masa depan.</li>
                            </ul>
                        </div>
                    </div>
                </div>

                <form action="{{ route('kecamatan.users.store') }}" method="POST" autocomplete="off">
                    @csrf

                    <div class="card border-0 shadow-sm rounded-4 mb-4 overflow-hidden">
                        <div class="card-header bg-white py-3 border-bottom border-light">
                            <h6 class="mb-0 fw-bold"><i class="fas fa-user-circle me-2 text-primary"></i> Identitas Akun
                            </h6>
                        </div>
                        <div class="card-body p-4">
                            <div class="row g-3">
                                <div class="col-12">
                                    <label class="form-label fw-bold">Nama Lengkap</label>
                                    <input type="text" name="nama_lengkap"
                                        class="form-control @error('nama_lengkap') is-invalid @enderror"
                                        value="{{ old('nama_lengkap') }}" placeholder="Masukan nama lengkap sesuai SK"
                                        required>
                                    @error('nama_lengkap') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-bold">Username</label>
                                    <div class="input-group">
                                        <span class="input-group-text border-end-0 bg-transparent text-muted">@</span>
                                        <input type="text" name="username" autocomplete="off"
                                            class="form-control border-start-0 @error('username') is-invalid @enderror"
                                            value="{{ old('username') }}" placeholder="username_unik" required>
                                    </div>
                                    @error('username') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-bold">Nomor WhatsApp <small class="text-muted fw-normal">(Opsional)</small></label>
                                    <input type="text" name="no_hp"
                                        class="form-control @error('no_hp') is-invalid @enderror"
                                        value="{{ old('no_hp') }}" placeholder="0812xxxxxxxx / 62812xxxxxxxx">
                                    <div class="form-text x-small">Digunakan untuk pengiriman kredensial &amp; notifikasi akun.</div>
                                    @error('no_hp') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-bold">Password Awal</label>
                                    <div class="input-group">
                                        <input type="password" name="password" id="password_input" autocomplete="new-password"
                                            class="form-control @error('password') is-invalid @enderror" required placeholder="Min. 8 karakter">
                                        <button class="btn btn-outline-secondary" type="button" onclick="togglePassword('password_input', this)" title="Tampilkan/Sembunyikan">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                    </div>
                                    @error('password') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-bold">Konfirmasi Password</label>
                                    <div class="input-group">
                                        <input type="password" name="password_confirmation" id="password_confirm_input" autocomplete="new-password"
                                            class="form-control" required placeholder="Ulangi password">
                                        <button class="btn btn-outline-secondary" type="button" onclick="togglePassword('password_confirm_input', this)" title="Tampilkan/Sembunyikan">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                    </div>
                                </div>
                                <div class="col-12">
                                    <div class="p-3 bg-light rounded-3 border d-flex flex-column gap-2">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="must_change_password" value="1" id="must_change_password"
                                                {{ old('must_change_password', '1') ? 'checked' : '' }}>
                                            <label class="form-check-label small fw-semibold" for="must_change_password">
                                                Wajib ganti password saat login pertama
                                            </label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="send_via_whatsapp" value="1" id="send_via_whatsapp"
                                                {{ old('send_via_whatsapp') ? 'checked' : '' }}>
                                            <label class="form-check-label small" for="send_via_whatsapp">
                                                Kirim detail akun ke WhatsApp pengguna (jika nomor WA terisi)
                                            </label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="card border-0 shadow-sm rounded-4 mb-4 overflow-hidden">
                        <div class="card-header bg-white py-3 border-bottom border-light">
                            <h6 class="mb-0 fw-bold"><i class="fas fa-user-shield me-2 text-warning"></i> Hak Akses &
                                Penempatan</h6>
                        </div>
                        <div class="card-body p-4">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label fw-bold">Pilih Role / Peran</label>
                                    <select name="role_id" id="role_select"
                                        class="form-select @error('role_id') is-invalid @enderror" required>
                                        <option value="">Pilih Role...</option>
                                        @foreach($roles as $role)
                                            <option value="{{ $role->id }}" data-role="{{ $role->nama_role }}" {{ old('role_id') == $role->id ? 'selected' : '' }}>
                                                {{ ucwords(str_replace('_', ' ', $role->nama_role)) }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @error('role_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-md-6" id="desa_select_container" style="display: none;">
                                    <label class="form-label fw-bold">Desa Penempatan</label>
                                    <select name="desa_id" class="form-select @error('desa_id') is-invalid @enderror">
                                        <option value="">Pilih Desa...</option>
                                        @foreach($villages as $desa)
                                            <option value="{{ $desa->id }}" {{ old('desa_id') == $desa->id ? 'selected' : '' }}>
                                                {{ $desa->nama_desa }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @error('desa_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label fw-bold">Status Akun</label>
                                    <select name="status" class="form-select" required>
                                        <option value="aktif" {{ old('status') == 'aktif' ? 'selected' : '' }}>Aktif</option>
                                        <option value="nonaktif" {{ old('status') == 'nonaktif' ? 'selected' : '' }}>Non-Aktif
                                        </option>
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Section Otorisasi Menu Terintegrasi --}}
                    <div class="card border-0 shadow-sm rounded-4 mb-4 overflow-hidden">
                        <div class="card-header bg-white py-3 border-bottom border-light d-flex align-items-center justify-content-between">
                            <h6 class="mb-0 fw-bold"><i class="fas fa-shield-halved me-2 text-danger"></i> Otorisasi Menu (Akses Khusus)</h6>
                            <div class="d-flex gap-2" id="quick_select_wrapper">
                                <div class="dropdown">
                                    <button class="btn btn-xs btn-outline-primary dropdown-toggle py-1 px-2" type="button" data-bs-toggle="dropdown" style="font-size:11px;">
                                        Pilih Cepat
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0" style="font-size:12px;">
                                        <li><a class="dropdown-item" href="javascript:void(0)" onclick="checkAllVisible()">Centang Semua</a></li>
                                        <li><a class="dropdown-item" href="javascript:void(0)" onclick="uncheckAllVisible()">Hapus Semua</a></li>
                                        <li><hr class="dropdown-divider"></li>
                                        <li><a class="dropdown-item" href="javascript:void(0)" onclick="checkBySection('pelayanan')">Hanya Pelayanan</a></li>
                                        <li><a class="dropdown-item" href="javascript:void(0)" onclick="checkBySection('administrasi')">Hanya Administrasi</a></li>
                                        <li><a class="dropdown-item" href="javascript:void(0)" onclick="checkBySection('sektoral')">Hanya Modul Sektoral</a></li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                        <div id="superadmin_full_access_notice" class="p-4 bg-light border-top" style="display: none;">
                            <div class="d-flex align-items-start gap-3 p-3 rounded-3 bg-white border border-primary-subtle">
                                <i class="fas fa-crown text-primary fs-5 mt-1"></i>
                                <div>
                                    <div class="fw-bold text-dark small mb-1">Akses Penuh Otomatis (Super Admin)</div>
                                    <p class="text-muted small mb-0">Role Super Admin otomatis memiliki wewenang penuh ke seluruh modul Kecamatan, Desa, Manajemen Pengguna, dan Pengaturan Sistem tanpa perlu mencentang izin menu satu per satu.</p>
                                </div>
                            </div>
                        </div>
                        <div class="card-body p-0" id="permission_matrix_body">
                            <ul class="nav nav-tabs nav-fill bg-light border-0" id="permissionTabs" role="tablist">
                                @if(! ($isDelegatedMode ?? false))
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link active py-3 border-0 rounded-0 fw-semibold" id="kecamatan-tab" data-bs-toggle="tab" data-bs-target="#kecamatan-pane" type="button" role="tab">
                                        <i class="fas fa-city me-1"></i> Dashboard Kecamatan
                                    </button>
                                </li>
                                @endif
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link {{ ($isDelegatedMode ?? false) ? 'active' : '' }} py-3 border-0 rounded-0 fw-semibold" id="desa-tab" data-bs-toggle="tab" data-bs-target="#desa-pane" type="button" role="tab">
                                        <i class="fas fa-house-chimney me-1"></i> Dashboard Desa
                                    </button>
                                </li>
                            </ul>
                            
                            <div class="tab-content p-4" id="permissionTabsContent">
                                {{-- Dashboard Kecamatan Pane --}}
                                @if(! ($isDelegatedMode ?? false))
                                <div class="tab-pane fade show active" id="kecamatan-pane" role="tabpanel" tabindex="0">
                                    @php
                                        $kecamatanMenus = $menus->where('target_dashboard', 'kecamatan');
                                        $superAdminOnlySlugs = ['kecamatan-users', 'kecamatan-settings'];
                                        $groups = [
                                            'ADMINISTRASI & OTORITAS' => [
                                                'section' => 'administrasi',
                                                'slugs' => ['kecamatan-dashboard', 'kecamatan-audit', 'kecamatan-users', 'kecamatan-settings'],
                                            ],
                                            'PELAYANAN PUBLIK' => [
                                                'section' => 'pelayanan',
                                                'slugs' => ['kecamatan-inbox', 'kecamatan-pengaduan', 'kecamatan-visitor', 'kecamatan-faq', 'kecamatan-layanan', 'kecamatan-statistics', 'kecamatan-feedback', 'kecamatan-features'],
                                            ],
                                            'MODUL SEKTORAL' => [
                                                'section' => 'sektoral',
                                                'slugs' => ['kecamatan-pemerintahan', 'kecamatan-pembangunan', 'kecamatan-kesra', 'kecamatan-trantibum', 'kecamatan-laporan', 'kecamatan-berita', 'kecamatan-umkm', 'kecamatan-announcements', 'kecamatan-geospasial'],
                                            ],
                                        ];
                                        $mappedSlugs = collect($groups)->pluck('slugs')->flatten()->all();
                                        $extraSlugs = $kecamatanMenus->whereNotIn('slug', $mappedSlugs)->pluck('slug')->all();
                                        if (! empty($extraSlugs)) {
                                            $groups['MODUL TAMBAHAN'] = [
                                                'section' => 'sektoral',
                                                'slugs' => $extraSlugs,
                                            ];
                                        }
                                    @endphp

                                    @foreach($groups as $groupName => $groupMeta)
                                        @php $groupItems = $kecamatanMenus->whereIn('slug', $groupMeta['slugs']); @endphp
                                        @if($groupItems->isNotEmpty())
                                        <div class="mb-4">
                                            <div class="d-flex align-items-center mb-3">
                                                <div class="flex-grow-1 border-bottom border-light-subtle"></div>
                                                <span class="mx-3 x-small fw-bold text-muted letter-spacing-1">{{ $groupName }}</span>
                                                <div class="flex-grow-1 border-bottom border-light-subtle"></div>
                                            </div>
                                            <div class="row g-3">
                                                @foreach($groupItems as $menu)
                                                    @php $isSuperAdminOnly = in_array($menu->slug, $superAdminOnlySlugs, true); @endphp
                                                    <div class="col-md-6 col-xl-4 {{ $isSuperAdminOnly ? 'superadmin-only-menu' : '' }}">
                                                        <div class="menu-item p-3 border rounded-3 h-100 bg-white transition-all shadow-hover">
                                                            <div class="form-check d-flex align-items-center gap-2">
                                                                <input class="form-check-input menu-parent" type="checkbox" name="permissions[]" 
                                                                       id="p_m_{{ $menu->id }}" value="{{ $menu->permission_name }}"
                                                                       {{ in_array($menu->permission_name, old('permissions', [])) ? 'checked' : '' }}
                                                                       data-group="{{ $menu->id }}"
                                                                       data-section="{{ $groupMeta['section'] }}">
                                                                <label class="form-check-label fw-bold cursor-pointer text-dark" for="p_m_{{ $menu->id }}" style="font-size:0.9rem;">
                                                                    <i class="{{ $menu->icon }} text-primary opacity-75 me-2" style="width:18px;"></i> {{ $menu->name }}
                                                                </label>
                                                            </div>
                                                            @if($menu->subMenus->count() > 0)
                                                                <div class="submenu-list ms-4 mt-2 pt-2 border-top border-light">
                                                                    @foreach($menu->subMenus as $sub)
                                                                        <div class="form-check mb-1">
                                                                            <input class="form-check-input menu-child child-group-{{ $menu->id }}" type="checkbox" name="permissions[]" 
                                                                                   id="p_s_{{ $sub->id }}" value="{{ $sub->permission_name }}"
                                                                                   {{ in_array($sub->permission_name, old('permissions', [])) ? 'checked' : '' }}
                                                                                   data-parent="{{ $menu->id }}">
                                                                            <label class="form-check-label x-small cursor-pointer text-muted" for="p_s_{{ $sub->id }}">
                                                                                {{ $sub->name }}
                                                                            </label>
                                                                        </div>
                                                                    @endforeach
                                                                </div>
                                                            @endif
                                                        </div>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                        @endif
                                    @endforeach
                                </div>
                                @endif

                                {{-- Dashboard Desa Pane --}}
                                <div class="tab-pane fade {{ ($isDelegatedMode ?? false) ? 'show active' : '' }}" id="desa-pane" role="tabpanel" tabindex="0">
                                    <div class="row g-3">
                                        @foreach($menus->where('target_dashboard', 'desa') as $menu)
                                            <div class="col-12">
                                                <div class="menu-item p-3 border rounded-3 mb-2 bg-white">
                                                    <div class="form-check d-flex align-items-center gap-2">
                                                        <input class="form-check-input menu-parent" type="checkbox" name="permissions[]" 
                                                               id="p_m_d_{{ $menu->id }}" value="{{ $menu->permission_name }}"
                                                               {{ in_array($menu->permission_name, old('permissions', [])) ? 'checked' : '' }}
                                                               data-group="{{ $menu->id }}">
                                                        <label class="form-check-label fw-bold cursor-pointer" for="p_m_d_{{ $menu->id }}">
                                                            <i class="{{ $menu->icon }} text-muted me-2" style="width:20px;"></i> {{ $menu->name }}
                                                        </label>
                                                    </div>
                                                    @if($menu->subMenus->count() > 0)
                                                        <div class="submenu-list ms-4 mt-2 pt-2 border-top border-light row">
                                                            @foreach($menu->subMenus as $sub)
                                                                <div class="col-md-6 mb-1">
                                                                    <div class="form-check">
                                                                        <input class="form-check-input menu-child child-group-{{ $menu->id }}" type="checkbox" name="permissions[]" 
                                                                               id="p_s_d_{{ $sub->id }}" value="{{ $sub->permission_name }}"
                                                                               {{ in_array($sub->permission_name, old('permissions', [])) ? 'checked' : '' }}
                                                                               data-parent="{{ $menu->id }}">
                                                                        <label class="form-check-label small cursor-pointer" for="p_s_d_{{ $sub->id }}">
                                                                            {{ $sub->name }}
                                                                        </label>
                                                                    </div>
                                                                </div>
                                                            @endforeach
                                                        </div>
                                                    @endif
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end gap-3 mb-5">
                        <a href="{{ route('kecamatan.users.index') }}" class="btn btn-light px-4">Batal</a>
                        <button type="submit" class="btn btn-primary px-5 d-flex align-items-center gap-2"
                            style="background-color: #4f46e5; border-color: #4f46e5; color: white;">
                            <i class="fas fa-save"></i>
                            <span>Simpan Akun</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const roleSelect = document.getElementById('role_select');
                const desaContainer = document.getElementById('desa_select_container');

                const superAdminNotice = document.getElementById('superadmin_full_access_notice');
                const matrixBody = document.getElementById('permission_matrix_body');
                const quickSelectWrapper = document.getElementById('quick_select_wrapper');

                function toggleDesaSelect() {
                    const selectedOption = roleSelect.options[roleSelect.selectedIndex];
                    if (!selectedOption) return;

                    const roleName = (selectedOption.getAttribute('data-role') || '').toLowerCase().trim();
                    const isSuperAdmin = ['super admin', 'super_admin_kabupaten'].includes(roleName);
                    const isOperatorDesa = ['operator desa', 'operator_desa', 'operator_layanan_desa'].includes(roleName);

                    if (superAdminNotice && matrixBody) {
                        superAdminNotice.style.display = isSuperAdmin ? 'block' : 'none';
                        matrixBody.style.display = isSuperAdmin ? 'none' : 'block';
                        if (quickSelectWrapper) {
                            quickSelectWrapper.style.display = isSuperAdmin ? 'none' : 'flex';
                        }
                    }

                    // Sembunyikan & uncheck menu khusus Super Admin untuk role lain
                    document.querySelectorAll('.superadmin-only-menu').forEach(el => {
                        el.style.display = isSuperAdmin ? '' : 'none';
                        if (!isSuperAdmin) {
                            el.querySelectorAll('input[type="checkbox"]').forEach(cb => cb.checked = false);
                        }
                    });

                    if (isOperatorDesa) {
                        desaContainer.style.display = 'block';
                        // Switch to Desa tab automatically
                        const desaTab = document.getElementById('desa-tab');
                        if (desaTab) {
                            const tabInstance = bootstrap.Tab.getOrCreateInstance(desaTab);
                            tabInstance.show();
                        }
                    } else {
                        desaContainer.style.display = 'none';
                        // If they select another role and we are on the Desa tab, maybe switch back to Kecamatan
                        const activeTab = document.querySelector('#permissionTabs .nav-link.active');
                        if (activeTab && activeTab.id === 'desa-tab') {
                            const kecTab = document.getElementById('kecamatan-tab');
                            if (kecTab) bootstrap.Tab.getOrCreateInstance(kecTab).show();
                        }
                    }
                }

                roleSelect.addEventListener('change', toggleDesaSelect);

                // Initial check on page load (for old input validation)
                toggleDesaSelect();

                // Parent-Child sync logic
                document.querySelectorAll('.menu-parent').forEach(parent => {
                    parent.addEventListener('change', function() {
                        const groupId = this.dataset.group;
                        document.querySelectorAll('.child-group-' + groupId).forEach(child => {
                            child.checked = this.checked;
                        });
                    });
                });

                document.querySelectorAll('.menu-child').forEach(child => {
                    child.addEventListener('change', function() {
                        const parentId = this.dataset.parent;
                        const parent = document.querySelector('.menu-parent[data-group="' + parentId + '"]');
                        const cousins = document.querySelectorAll('.child-group-' + parentId);
                        const anyChecked = Array.from(cousins).some(c => c.checked);
                        if(anyChecked && !parent.checked) {
                            parent.checked = true;
                        }
                    });
                });
            });

            function checkAllVisible() {
                const activePane = document.querySelector('.tab-pane.active');
                activePane.querySelectorAll('input[type="checkbox"]').forEach(c => {
                    if (!c.closest('.superadmin-only-menu') || c.closest('.superadmin-only-menu').style.display !== 'none') {
                        c.checked = true;
                    }
                });
            }

            function uncheckAllVisible() {
                const activePane = document.querySelector('.tab-pane.active');
                activePane.querySelectorAll('input[type="checkbox"]').forEach(c => c.checked = false);
            }

            function checkBySection(section) {
                const activePane = document.querySelector('.tab-pane.active');
                activePane.querySelectorAll('.menu-parent[data-section="' + section + '"]').forEach(parent => {
                    if (parent.closest('.superadmin-only-menu') && parent.closest('.superadmin-only-menu').style.display === 'none') {
                        return;
                    }
                    parent.checked = true;
                    // Trigger change to check children
                    const groupId = parent.dataset.group;
                    document.querySelectorAll('.child-group-' + groupId).forEach(child => {
                        child.checked = true;
                    });
                });
            }

            function togglePassword(inputId, btnElement) {
                const input = document.getElementById(inputId);
                const icon = btnElement.querySelector('i');
                if (input.type === 'password') {
                    input.type = 'text';
                    icon.classList.remove('fa-eye');
                    icon.classList.add('fa-eye-slash');
                } else {
                    input.type = 'password';
                    icon.classList.remove('fa-eye-slash');
                    icon.classList.add('fa-eye');
                }
            }
        </script>
    @endpush

    <style>
        .bg-soft-primary { background: rgba(30, 66, 159, 0.08); }
        .x-small { font-size: 0.7rem; }
        .letter-spacing-1 { letter-spacing: 1px; }
        .cursor-pointer { cursor: pointer; }
        .transition-all { transition: all 0.2s ease-in-out; }
        .shadow-hover:hover { 
            box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.08) !important; 
            border-color: var(--bs-primary) !important;
            transform: translateY(-2px);
        }
        .menu-item { border: 1px solid #edf2f7; }
        .form-check-input:checked { background-color: var(--bs-primary); border-color: var(--bs-primary); }
        #permissionTabs .nav-link {
            color: #475569 !important;
            background: #f8fafc !important;
            border-bottom: 3px solid transparent !important;
            transition: all 0.2s;
            border-radius: 0 !important;
        }
        #permissionTabs .nav-link:hover {
            color: #1e293b !important;
            background: #f1f5f9 !important;
        }
        #permissionTabs .nav-link.active {
            color: #1e40af !important;
            border-bottom: 3px solid #2563eb !important;
            background: #ffffff !important;
        }
        .dropdown-item:active { background-color: var(--bs-primary); }
    </style>
@endsection
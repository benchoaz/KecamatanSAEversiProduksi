@php
    $user = auth()->user();
    $isSuperAdmin = $user && ($user->username === 'admin' || $user->hasRole('Super Admin') || $user->hasRole('super_admin_kabupaten'));
    $can = fn (string $perm) => $isSuperAdmin || ($user && $user->can($perm));
    $canAny = fn (array $perms) => $isSuperAdmin || ($user && $user->canAny($perms));
    $ekbangMenu = \App\Models\Menu::where('kode_menu', 'ekbang')->first();
    $ekbangActive = ! $ekbangMenu || $ekbangMenu->is_active;
@endphp

<aside class="sidebar" id="sidebar">
    <div class="sidebar-header">
        <div class="logo">
            <div class="logo-icon bg-gradient-to-br from-brand-500 to-brand-700 text-white rounded-xl flex items-center justify-center shadow-lg">
                @if(appProfile()->logo_path)
                    <img src="{{ asset('storage/' . appProfile()->logo_path) }}" class="img-fluid"
                        style="max-height: 48px; filter: drop-shadow(0 4px 12px rgba(0,0,0,0.2));">
                @else
                    <i class="fas fa-landmark"></i>
                @endif
            </div>
            <div class="logo-text">
                <span class="logo-title fw-bold text-uppercase">DASHBOARD</span>
                <span class="logo-subtitle tracking-wider text-slate-600 fw-black">{{ strtoupper(appProfile()->full_region_name) }}</span>
            </div>
        </div>
        <button class="sidebar-close" id="sidebarClose"><i class="fas fa-times"></i></button>
    </div>

    <nav class="sidebar-nav">
        {{-- 1. UTAMA --}}
        @if($can('view_dashboard'))
        <div class="nav-section">
            <span class="nav-section-title text-slate-500 fw-black opacity-100" style="letter-spacing: 1px;">UTAMA</span>
            <ul class="nav-menu">
                <li class="nav-item">
                    <a href="{{ route('kecamatan.dashboard') }}"
                        class="nav-link {{ request()->is('kecamatan/dashboard*') ? 'active' : '' }}">
                        <span class="nav-icon"><i class="fas fa-layer-group"></i></span>
                        <span class="nav-text">Beranda Pusat</span>
                    </a>
                </li>
            </ul>
        </div>
        @endif

        {{-- 2. PELAYANAN PUBLIK --}}
        @if($canAny(['view_inbox', 'view_pengaduan', 'view_layanan', 'view_fasilitas', 'manage_fasilitas', 'view_faq', 'view_visitor', 'view_statistics', 'view_feedback', 'view_pelayanan_settings']))
        <div class="nav-section">
            <span class="nav-section-title text-slate-500 fw-black opacity-100" style="letter-spacing: 1px;">PELAYANAN PUBLIK</span>
            <ul class="nav-menu">
                @if($can('view_inbox'))
                <li class="nav-item">
                    <a href="{{ route('kecamatan.pelayanan.inbox') }}"
                        class="nav-link {{ request()->is('kecamatan/pelayanan/inbox*') ? 'active' : '' }}">
                        <span class="nav-icon"><i class="fas fa-inbox"></i></span>
                        <span class="nav-text">Inbox Terpadu</span>
                    </a>
                </li>
                @endif

                @if($can('view_pengaduan'))
                <li class="nav-item">
                    <a href="{{ route('kecamatan.pelayanan.pengaduan') }}"
                        class="nav-link {{ request()->is('kecamatan/pelayanan/pengaduan*') ? 'active' : '' }}">
                        <span class="nav-icon"><i class="fas fa-bullhorn"></i></span>
                        <span class="nav-text">Pengaduan Masyarakat</span>
                    </a>
                </li>
                @endif

                @if($can('view_layanan'))
                <li class="nav-item">
                    <a href="{{ route('kecamatan.pelayanan.layanan.index') }}"
                        class="nav-link {{ request()->is('kecamatan/pelayanan/layanan*') ? 'active' : '' }}">
                        <span class="nav-icon"><i class="fas fa-concierge-bell"></i></span>
                        <span class="nav-text">Daftar Layanan</span>
                    </a>
                </li>
                @if($canAny(['view_fasilitas', 'manage_fasilitas', 'view_layanan']))
                <li class="nav-item">
                    <a href="{{ route('kecamatan.fasilitas.bookings.index') }}"
                        class="nav-link {{ request()->is('kecamatan/fasilitas*') ? 'active' : '' }}">
                        <span class="nav-icon"><i class="fas fa-building-columns"></i></span>
                        <span class="nav-text">Peminjaman Fasilitas</span>
                    </a>
                </li>
                @endif
                <li class="nav-item">
                    <a href="{{ route('kecamatan.pelayanan.operator-desa.index') }}"
                        class="nav-link {{ request()->is('kecamatan/pelayanan/operator-desa*') ? 'active' : '' }}">
                        <span class="nav-icon"><i class="fas fa-user-check"></i></span>
                        <span class="nav-text">Operator Layanan Desa</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="{{ route('kecamatan.pelayanan.audit-dokumen.index') }}"
                        class="nav-link {{ request()->is('kecamatan/pelayanan/audit-dokumen*') ? 'active' : '' }}">
                        <span class="nav-icon"><i class="fas fa-shield-alt"></i></span>
                        <span class="nav-text">Audit Keaslian Dokumen</span>
                    </a>
                </li>
                @endif

                @if($can('view_faq'))
                <li class="nav-item">
                    <a href="{{ route('kecamatan.pelayanan.faq.index') }}"
                        class="nav-link {{ request()->is('kecamatan/pelayanan/faq*') ? 'active' : '' }}">
                        <span class="nav-icon"><i class="fas fa-robot"></i></span>
                        <span class="nav-text">FAQ Administrasi</span>
                    </a>
                </li>
                @endif

                @if($can('view_visitor'))
                <li class="nav-item">
                    <a href="{{ route('kecamatan.pelayanan.visitor.index') }}"
                        class="nav-link {{ request()->is('kecamatan/pelayanan/visitor*') ? 'active' : '' }}">
                        <span class="nav-icon"><i class="fas fa-clipboard-user"></i></span>
                        <span class="nav-text">Buku Tamu</span>
                    </a>
                </li>
                @endif

                @if($can('view_statistics'))
                <li class="nav-item">
                    <a href="{{ route('kecamatan.pelayanan.statistics') }}"
                        class="nav-link {{ request()->is('kecamatan/pelayanan/statistics*') ? 'active' : '' }}">
                        <span class="nav-icon"><i class="fas fa-chart-pie"></i></span>
                        <span class="nav-text">Statistik Layanan</span>
                    </a>
                </li>
                @endif

                @if($can('view_feedback'))
                <li class="nav-item">
                    <a href="{{ route('kecamatan.pelayanan.feedback.index') }}"
                        class="nav-link {{ request()->is('kecamatan/pelayanan/feedback*') ? 'active' : '' }}">
                        <span class="nav-icon"><i class="fas fa-star-half-alt"></i></span>
                        <span class="nav-text">Hasil Survei (Feedback)</span>
                    </a>
                </li>
                @endif

                @if($can('view_pelayanan_settings'))
                <li class="nav-item">
                    <a href="{{ route('kecamatan.settings.pelayanan') }}"
                        class="nav-link {{ request()->is('kecamatan/settings/pelayanan*') ? 'active' : '' }}">
                        <span class="nav-icon"><i class="fas fa-cog"></i></span>
                        <span class="nav-text">Pengaturan Layanan</span>
                    </a>
                </li>
                @endif
            </ul>
        </div>
        @endif

                {{-- 3. BIDANG PENGAWASAN --}}
        @php
            $canTrantibum = $canAny(['view_trantibum', 'view_trantibum_index', 'view_trantibum_kejadian', 'view_trantibum_relawan', 'view_seksi_trantibum'])
                || ($user && $user->hasRole(\App\Models\User::ROLE_TRANTIBUM_ADMIN));
        @endphp
        @if($canAny(['view_pemerintahan', 'view_pembangunan', 'view_kesra', 'view_laporan']) || $canTrantibum)
        <div class="nav-section">
            <span class="nav-section-title text-slate-500 fw-black opacity-100" style="letter-spacing: 1px;">BIDANG PENGAWASAN</span>
            <ul class="nav-menu">
                @if($can('view_pemerintahan'))
                <li class="nav-item">
                    <a href="{{ route('kecamatan.pemerintahan.index') }}"
                        class="nav-link {{ request()->is('kecamatan/pemerintahan*') ? 'active' : '' }}">
                        <span class="nav-icon"><i class="fas fa-shield-halved"></i></span>
                        <span class="nav-text">Pemerintahan</span>
                    </a>
                </li>
                @endif

                @if($ekbangActive && $can('view_pembangunan'))
                <li class="nav-item has-submenu {{ request()->is('kecamatan/pembangunan*') || request()->is('kecamatan/ekbang*') ? 'open' : '' }}">
                    <a href="javascript:void(0)" class="nav-link submenu-toggle {{ request()->is('kecamatan/pembangunan*') || request()->is('kecamatan/ekbang*') ? 'active' : '' }}">
                        <span class="nav-icon"><i class="fas fa-chart-line"></i></span>
                        <span class="nav-text">Ekonomi & Pembangunan</span>
                        <span class="ms-auto small"><i class="fas fa-chevron-right nav-arrow"></i></span>
                    </a>
                    <ul class="nav-submenu">
                        <li class="nav-submenu-item">
                            <a href="{{ route('kecamatan.pembangunan.index') }}"
                                class="nav-sublink {{ request()->routeIs('kecamatan.pembangunan.index') ? 'active' : '' }}">
                                <i class="fas fa-dot-circle me-2 small"></i> Monitoring Utama
                            </a>
                        </li>
                        <li class="nav-submenu-item">
                            <a href="{{ route('kecamatan.ekbang.index') }}"
                                class="nav-sublink {{ request()->is('kecamatan/ekbang*') ? 'active' : '' }}">
                                <i class="fas fa-dot-circle me-2 small"></i> Monitoring Ekbang
                            </a>
                        </li>
                        <li class="nav-submenu-item">
                            <a href="{{ route('kecamatan.pembangunan.referensi.ssh.index') }}"
                                class="nav-sublink {{ request()->is('kecamatan/pembangunan/referensi/ssh*') ? 'active' : '' }}">
                                <i class="fas fa-dot-circle me-2 small"></i> Master SSH
                            </a>
                        </li>
                        <li class="nav-submenu-item">
                            <a href="{{ route('kecamatan.pembangunan.referensi.sbu.index') }}"
                                class="nav-sublink {{ request()->is('kecamatan/pembangunan/referensi/sbu*') ? 'active' : '' }}">
                                <i class="fas fa-dot-circle me-2 small"></i> Master SBU
                            </a>
                        </li>
                    </ul>
                </li>
                @endif

                @if($can('view_kesra'))
                <li class="nav-item">
                    <a href="{{ route('kecamatan.kesra.index') }}"
                        class="nav-link {{ request()->is('kecamatan/kesra*') ? 'active' : '' }}">
                        <span class="nav-icon"><i class="fas fa-dove"></i></span>
                        <span class="nav-text">Kesejahteraan Sosial</span>
                    </a>
                </li>
                @endif

                @if($canTrantibum)
                <li class="nav-item has-submenu {{ request()->is('kecamatan/trantibum*') ? 'open' : '' }}">
                    <a href="javascript:void(0)" class="nav-link submenu-toggle {{ request()->is('kecamatan/trantibum*') ? 'active' : '' }}">
                        <span class="nav-icon"><i class="fas fa-user-shield"></i></span>
                        <span class="nav-text">Trantibum & Linmas</span>
                        <span class="ms-auto small"><i class="fas fa-chevron-right nav-arrow"></i></span>
                    </a>
                    <ul class="nav-submenu">
                        <li class="nav-submenu-item">
                            <a href="{{ route('kecamatan.trantibum.index') }}"
                                class="nav-sublink {{ request()->routeIs('kecamatan.trantibum.index') ? 'active' : '' }}">
                                <i class="fas fa-dot-circle me-2 small"></i> Dashboard Monitoring
                            </a>
                        </li>
                        <li class="nav-submenu-item">
                            <a href="{{ route('kecamatan.trantibum.kejadian') }}"
                                class="nav-sublink {{ request()->is('kecamatan/trantibum/kejadian*') ? 'active' : '' }}">
                                <i class="fas fa-dot-circle me-2 small"></i> Data Laporan
                            </a>
                        </li>
                        <li class="nav-submenu-item">
                            <a href="{{ route('kecamatan.trantibum.relawan') }}"
                                class="nav-sublink {{ request()->is('kecamatan/trantibum/relawan*') ? 'active' : '' }}">
                                <i class="fas fa-dot-circle me-2 small"></i> Relawan Tangguh
                            </a>
                        </li>
                        <li class="nav-submenu-item">
                            <a href="{{ route('kecamatan.trantibum.tagana.index') }}"
                                class="nav-sublink {{ request()->is('kecamatan/trantibum/tagana*') ? 'active' : '' }}">
                                <i class="fas fa-dot-circle me-2 small"></i> Data TAGANA
                            </a>
                        </li>
                        <li class="nav-submenu-item">
                            <a href="{{ route('kecamatan.trantibum.emergency.index') }}"
                                class="nav-sublink {{ request()->is('kecamatan/trantibum/emergency*') ? 'active' : '' }}">
                                <i class="fas fa-dot-circle me-2 small"></i> Darurat & Tanggap
                            </a>
                        </li>
                    </ul>
                </li>
                @endif

                @if($can('view_laporan'))
                <li class="nav-item">
                    <a href="{{ route('kecamatan.laporan.index') }}"
                        class="nav-link {{ request()->is('kecamatan/laporan*') ? 'active' : '' }}">
                        <span class="nav-icon"><i class="fas fa-file-invoice"></i></span>
                        <span class="nav-text">Laporan Terpadu</span>
                    </a>
                </li>
                @endif
            </ul>
        </div>
        @endif

        {{-- 4. PUBLIKASI & EKONOMI WARGA --}}
        @if($canAny(['view_umkm', 'view_berita', 'view_announcements', 'view_agendas', 'manage_agendas']))
        <div class="nav-section">
            <span class="nav-section-title text-slate-500 fw-black opacity-100" style="letter-spacing: 1px;">PUBLIKASI & EKONOMI WARGA</span>
            <ul class="nav-menu">
                @if($can('view_umkm'))
                <li class="nav-item">
                    <a href="{{ route('kecamatan.umkm.index') }}"
                        class="nav-link {{ (request()->is('kecamatan/umkm*') && !request()->is('kecamatan/umkm/blasting*') && !request()->is('kecamatan/umkm/harga-pangan*')) || request()->is('kecamatan/jasa*') ? 'active' : '' }}">
                        <span class="nav-icon"><i class="fas fa-store"></i></span>
                        <span class="nav-text">Etalase Usaha & Jasa</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="{{ route('kecamatan.umkm.blasting.index') }}"
                        class="nav-link {{ request()->is('kecamatan/umkm/blasting*') ? 'active' : '' }}">
                        <span class="nav-icon"><i class="fas fa-bullhorn"></i></span>
                        <span class="nav-text">Blasting Medsos UMKM</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="{{ route('kecamatan.umkm.sembako.index') }}"
                        class="nav-link {{ request()->is('kecamatan/umkm/harga-pangan*') ? 'active' : '' }}">
                        <span class="nav-icon"><i class="fas fa-scale-balanced"></i></span>
                        <span class="nav-text">Pantauan Harga Pangan</span>
                    </a>
                </li>
                @endif

                @if($can('view_berita'))
                <li class="nav-item">
                    <a href="{{ route('kecamatan.berita.index') }}"
                        class="nav-link {{ request()->is('kecamatan/berita*') ? 'active' : '' }}">
                        <span class="nav-icon"><i class="fas fa-newspaper"></i></span>
                        <span class="nav-text">Berita & Artikel</span>
                    </a>
                </li>
                @endif

                @if($can('view_announcements'))
                <li class="nav-item">
                    <a href="{{ route('kecamatan.announcements.index') }}"
                        class="nav-link {{ request()->is('kecamatan/announcements*') ? 'active' : '' }}">
                        <span class="nav-icon"><i class="fas fa-megaphone fa-bullhorn"></i></span>
                        <span class="nav-text">Pengumuman</span>
                    </a>
                </li>
                @endif

                @if($canAny(['view_agendas', 'manage_agendas', 'view_announcements', 'view_layanan']))
                <li class="nav-item">
                    <a href="{{ route('kecamatan.agendas.index') }}"
                        class="nav-link {{ request()->is('kecamatan/agendas*') ? 'active' : '' }}">
                        <span class="nav-icon"><i class="fas fa-calendar-check"></i></span>
                        <span class="nav-text">Agenda Kegiatan</span>
                    </a>
                </li>
                @endif
            </ul>
        </div>
        @endif

        {{-- 5. BOT & INTEGRASI --}}
        @if($canAny(['view_settings_bot', 'view_settings_api_tokens']))
        <div class="nav-section">
            <span class="nav-section-title text-slate-500 fw-black opacity-100" style="letter-spacing: 1px;">BOT & INTEGRASI</span>
            <ul class="nav-menu">
                @if($can('view_settings_bot'))
                <li class="nav-item">
                    <a href="{{ route('kecamatan.settings.bot.index') }}"
                        class="nav-link {{ request()->routeIs('kecamatan.settings.bot.index') ? 'active' : '' }}">
                        <span class="nav-icon"><i class="fab fa-whatsapp"></i></span>
                        <span class="nav-text">BOT Manajemen</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="{{ route('kecamatan.settings.bot.provider') }}"
                        class="nav-link {{ request()->routeIs('kecamatan.settings.bot.provider') ? 'active' : '' }}">
                        <span class="nav-icon"><i class="fas fa-plug"></i></span>
                        <span class="nav-text">Provider WA & Workflow</span>
                    </a>
                </li>
                @endif

                @if($can('view_settings_api_tokens'))
                <li class="nav-item">
                    <a href="{{ route('kecamatan.settings.api-tokens.index') }}"
                        class="nav-link {{ request()->is('kecamatan/settings/api-tokens*') ? 'active' : '' }}">
                        <span class="nav-icon"><i class="fas fa-key"></i></span>
                        <span class="nav-text">Manajemen API Token</span>
                    </a>
                </li>
                @endif
            </ul>
        </div>
        @endif

        {{-- 6. SISTEM & PENGATURAN --}}
        @php $canManageUsers = $user && $user->canManageUsers(); @endphp
        @if($canManageUsers || $canAny(['view_users', 'view_master_desa', 'view_geospasial', 'view_settings_profile', 'view_settings_features', 'view_settings_backup', 'view_audit_logs']))
        <div class="nav-section">
            <span class="nav-section-title text-slate-500 fw-black opacity-100" style="letter-spacing: 1px;">SISTEM & PENGATURAN</span>
            <ul class="nav-menu">
                @if($canManageUsers || $can('view_users'))
                <li class="nav-item">
                    <a href="{{ route('kecamatan.users.index') }}"
                        class="nav-link {{ request()->is('kecamatan/users*') ? 'active' : '' }}">
                        <span class="nav-icon"><i class="fas fa-user-gear"></i></span>
                        <span class="nav-text">Manajemen Pengguna</span>
                    </a>
                </li>
                @endif

                @if($can('view_master_desa'))
                <li class="nav-item">
                    <a href="{{ route('kecamatan.master.desa.index') }}"
                        class="nav-link {{ request()->is('kecamatan/master/desa*') ? 'active' : '' }}">
                        <span class="nav-icon"><i class="fas fa-map-location-dot"></i></span>
                        <span class="nav-text">Data Master Desa</span>
                    </a>
                </li>
                @endif

                @if($can('view_geospasial'))
                <li class="nav-item">
                    <a href="{{ route('kecamatan.settings.geospasial') }}"
                        class="nav-link {{ request()->is('kecamatan/settings/geospasial*') ? 'active' : '' }}">
                        <span class="nav-icon"><i class="fas fa-globe-asia"></i></span>
                        <span class="nav-text">Geospasial Wilayah</span>
                    </a>
                </li>
                @endif

                @if($can('view_settings_profile'))
                <li class="nav-item">
                    <a href="{{ route('kecamatan.settings.profile') }}"
                        class="nav-link {{ request()->is('kecamatan/settings/profile*') ? 'active' : '' }}">
                        <span class="nav-icon"><i class="fas fa-sliders"></i></span>
                        <span class="nav-text">Pengaturan Aplikasi</span>
                    </a>
                </li>
                @endif


                @if($can('view_settings_backup'))
                <li class="nav-item">
                    <a href="{{ route('kecamatan.settings.backup.index') }}"
                        class="nav-link {{ request()->is('kecamatan/settings/backup*') ? 'active' : '' }}">
                        <span class="nav-icon"><i class="fas fa-database"></i></span>
                        <span class="nav-text">Backup & Recovery</span>
                    </a>
                </li>
                @endif

                @if($can('view_audit_logs'))
                <li class="nav-item">
                    <a href="{{ route('kecamatan.audit-logs.index') }}"
                        class="nav-link {{ request()->is('kecamatan/audit-logs*') ? 'active' : '' }}">
                        <span class="nav-icon"><i class="fas fa-clipboard-list"></i></span>
                        <span class="nav-text">Audit Aktivitas</span>
                    </a>
                </li>
                @endif
            </ul>
        </div>
        @endif
    </nav>

    <div class="sidebar-footer">
        <div class="user-card border-0 shadow-sm" style="background: rgba(15,23,42,0.04);">
            <div class="user-avatar bg-brand-600 text-white"><i class="fas fa-user-tie"></i></div>
            <div class="user-info">
                <span class="user-name text-truncate text-slate-900 fw-black">{{ auth()->user()->nama_lengkap }}</span>
                <span
                    class="user-role small fw-bold text-uppercase tracking-tighter" style="color: #475569 !important; font-size: 11px; opacity: 1;">{{ optional(auth()->user()->role)->nama_role }}</span>
            </div>
        </div>

        <!-- Logout Button -->
        <a href="#"
            class="btn btn-danger btn-sm w-100 rounded-3 d-flex align-items-center justify-content-center gap-2 py-2 shadow-sm mt-2"
            onclick="event.preventDefault(); if(confirm('Konfirmasi Keluar\n\nApakah Anda yakin ingin keluar dari aplikasi?')) document.getElementById('logout-form').submit();"
            style="font-size: 13px;">
            <i class="fas fa-power-off"></i>
            <span>Keluar Aplikasi</span>
        </a>
        <form id="logout-form" action="{{ route('logout') }}" method="POST" style="display: none;">
            @csrf
        </form>
    </div>
</aside>

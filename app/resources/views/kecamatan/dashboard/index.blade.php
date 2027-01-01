@extends('layouts.kecamatan')

@section('title', 'Dashboard Monitoring')

@section('content')
    <div class="dashboard container-fluid px-4 py-4">
        <!-- Modern Formal Welcome Section -->
        <div class="welcome-banner premium-welcome p-5 rounded-5 mb-5 position-relative overflow-hidden shadow-2xl animate-entrance"
            style="background: #ffffff; border: 1px solid #e2e8f0;">

            {{-- Animated Background Objects Removed for White Theme --}}
            <div class="position-relative z-2">
                <div class="d-flex align-items-center gap-3 mb-4">
                    <span
                        class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-20 px-3 py-1.5 rounded-pill small tracking-widest text-uppercase fw-bold">
                        <i class="fas fa-shield-check me-1"></i> Otoritas Sistem
                    </span>
                    <div class="h-px bg-white bg-opacity-10 flex-grow-1"></div>
                    <span class="text-slate-400 small fw-bold uppercase tracking-wider">
                        <i class="far fa-calendar-alt me-1"></i> {{ now()->translatedFormat('l, d F Y') }}
                    </span>
                    @if($stats['last_updated'])
                        <div class="h-px bg-white bg-opacity-10 w-4"></div>
                        <span class="text-slate-500 small tracking-wider">
                            <i class="fas fa-sync-alt me-1"></i> Terakhir Sinkron: <span class="text-info">{{ \Carbon\Carbon::parse($stats['last_updated'])->diffForHumans() }}</span>
                        </span>
                    @endif
                </div>

                <div class="row align-items-center">
                    <div class="col-lg-8">
                        <div class="d-flex align-items-center gap-4 mb-2">
                            <div>
                                <h1 class="display-5 fw-black text-white mb-1 tracking-tight">
                                    <span class="text-info">{{ auth()->user()->nama_lengkap }}</span>
                                </h1>
                                <p class="text-slate-400 fs-5 mb-0 font-medium">
                                    Pusat Kendali Operasional Administrasi <span
                                        class="text-slate-200 fw-bold">{{ appProfile()->full_region_name }}</span>.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>


        </div>

        <!-- Metric Cards - Clean & Premium Layout - User Request -->
        <div class="row g-3 g-md-4 mb-5">
            <!-- Total Penduduk -->
            <div class="col-6 col-xl-3 animate-entrance" style="animation-delay: 0.1s">
                <div class="card border-0 shadow-sm rounded-4 h-100 overflow-hidden" style="background: white; border: 1px solid #f1f5f9 !important;">
                    <div class="card-body p-3 p-md-4">
                        <div class="d-flex align-items-center gap-3 mb-2">
                            <div class="bg-primary-50 text-primary-600 rounded-3 d-flex align-items-center justify-content-center"
                                style="width: 42px; height: 42px;">
                                <i class="fas fa-users fa-lg"></i>
                            </div>
                            <span class="text-tertiary small fw-black text-uppercase tracking-wider">Penduduk</span>
                        </div>
                        <h3 class="mb-0 fw-black text-primary-900 stat-value" data-count="{{ $stats['total_penduduk'] ?? 0 }}">0</h3>
                    </div>
                </div>
            </div>

            <!-- Permohonan -->
            <div class="col-6 col-xl-3 animate-entrance" style="animation-delay: 0.2s">
                <div class="card border-0 shadow-sm rounded-4 h-100 overflow-hidden" style="background: white; border: 1px solid #f1f5f9 !important;">
                    <div class="card-body p-3 p-md-4">
                        <div class="d-flex align-items-center gap-3 mb-2">
                            <div class="bg-success-50 text-success-600 rounded-3 d-flex align-items-center justify-content-center"
                                style="width: 42px; height: 42px;">
                                <i class="fas fa-file-alt fa-lg"></i>
                            </div>
                            <span class="text-tertiary small fw-black text-uppercase tracking-wider">Izin</span>
                        </div>
                        <h3 class="mb-0 fw-black text-primary-900 stat-value" data-count="{{ $stats['laporan_masuk'] ?? 0 }}">0</h3>
                    </div>
                </div>
            </div>

            <!-- Jumlah Desa -->
            <div class="col-6 col-xl-3 animate-entrance" style="animation-delay: 0.3s">
                <div class="card border-0 shadow-sm rounded-4 h-100 overflow-hidden" style="background: white; border: 1px solid #f1f5f9 !important;">
                    <div class="card-body p-3 p-md-4">
                        <div class="d-flex align-items-center gap-3 mb-2">
                            <div class="bg-info-50 text-info-500 rounded-3 d-flex align-items-center justify-content-center"
                                style="width: 42px; height: 42px;">
                                <i class="fas fa-map fa-lg"></i>
                            </div>
                            <span class="text-tertiary small fw-black text-uppercase tracking-wider">Desa</span>
                        </div>
                        <h3 class="mb-0 fw-black text-primary-900 stat-value" data-count="{{ $stats['jumlah_desa'] ?? 0 }}">0</h3>
                    </div>
                </div>
            </div>

            <!-- Visitor -->
            <div class="col-6 col-xl-3 animate-entrance" style="animation-delay: 0.4s">
                <div class="card border-0 shadow-sm rounded-4 h-100 overflow-hidden" style="background: white; border: 1px solid #f1f5f9 !important;">
                    <div class="card-body p-3 p-md-4">
                        <div class="d-flex align-items-center gap-3 mb-2">
                            <div class="bg-warning-50 text-warning-500 rounded-3 d-flex align-items-center justify-content-center"
                                style="width: 42px; height: 42px;">
                                <i class="fas fa-eye fa-lg"></i>
                            </div>
                            <span class="text-tertiary small fw-black text-uppercase tracking-wider">Tamu</span>
                        </div>
                        <h3 class="mb-0 fw-black text-primary-900 stat-value" data-count="{{ $stats['pengunjung_hari_ini'] ?? 0 }}">0</h3>
                    </div>
                </div>
            </div>
        </div>

        @php
            $dashUser = auth()->user();
            $dashIsSuperAdmin = $dashUser && ($dashUser->username === 'admin' || $dashUser->hasRole('Super Admin') || $dashUser->hasRole('super_admin_kabupaten'));
            $dashCan = fn (string $perm) => $dashIsSuperAdmin || ($dashUser && $dashUser->can($perm));

            $quickAccessCards = collect([
                [
                    'perm' => 'view_inbox',
                    'route' => route('kecamatan.pelayanan.inbox'),
                    'icon' => 'fa-inbox',
                    'color' => 'indigo',
                    'title' => 'Inbox Terpadu',
                    'desc' => 'Kelola berkas permohonan warga',
                ],
                [
                    'perm' => 'view_pengaduan',
                    'route' => route('kecamatan.pelayanan.pengaduan'),
                    'icon' => 'fa-bullhorn',
                    'color' => 'rose',
                    'title' => 'Pengaduan Masyarakat',
                    'desc' => 'Pantau laporan dan disposisi warga',
                ],
                [
                    'perm' => 'view_layanan',
                    'route' => route('kecamatan.pelayanan.layanan.index'),
                    'icon' => 'fa-concierge-bell',
                    'color' => 'sky',
                    'title' => 'Daftar Layanan & Audit',
                    'desc' => 'Atur layanan publik dan audit dokumen',
                ],
                [
                    'perm' => 'view_visitor',
                    'route' => route('kecamatan.pelayanan.visitor.index'),
                    'icon' => 'fa-clipboard-user',
                    'color' => 'emerald',
                    'title' => 'Buku Tamu',
                    'desc' => 'Catat kunjungan warga tatap muka',
                ],
                [
                    'perm' => 'view_pemerintahan',
                    'route' => route('kecamatan.pemerintahan.index'),
                    'icon' => 'fa-building-columns',
                    'color' => 'slate',
                    'title' => 'Pemerintahan',
                    'desc' => 'Monitoring SK, BPD, & Profil Desa',
                ],
                [
                    'perm' => 'view_pembangunan',
                    'route' => route('kecamatan.ekbang.index'),
                    'icon' => 'fa-chart-line',
                    'color' => 'teal',
                    'title' => 'Ekonomi & Pembangunan',
                    'desc' => 'Monitoring APBDes & Realisasi Fisik',
                ],
                [
                    'perm' => 'view_kesra',
                    'route' => route('kecamatan.kesra.index'),
                    'icon' => 'fa-heart-pulse',
                    'color' => 'rose',
                    'title' => 'Kesejahteraan Rakyat',
                    'desc' => 'Data Bantuan Sosial & Layanan Warga',
                ],
                [
                    'perm' => 'view_trantibum',
                    'route' => route('kecamatan.trantibum.index'),
                    'icon' => 'fa-shield-halved',
                    'color' => 'amber',
                    'title' => 'Trantibum & Linmas',
                    'desc' => 'Laporan Ketertiban & Keamanan Wilayah',
                ],
                [
                    'perm' => 'view_umkm',
                    'route' => route('kecamatan.umkm.index'),
                    'icon' => 'fa-store',
                    'color' => 'violet',
                    'title' => 'Etalase UMKM & Blasting',
                    'desc' => 'Kelola UMKM, jasa, & promosi warga',
                ],
            ])->filter(fn (array $card) => $dashCan($card['perm']))->values();
        @endphp

        <div class="row g-5">
            <!-- Quick Access Domain Grid (Permission-Gated) -->
            <div class="col-xl-8 animate-entrance" style="animation-delay: 0.5s">
                <div class="mb-4 d-flex align-items-center justify-content-between">
                    <div>
                        <h4 class="fw-black text-primary-900 mb-1 tracking-tight">Bidang Pengawasan & Layanan Wilayah</h4>
                        <p class="text-tertiary small mb-0 font-medium">Akses cepat ke modul operasional sesuai hak akses akun Anda</p>
                    </div>
                </div>

                @if($quickAccessCards->isNotEmpty())
                    <div class="row g-4">
                        @foreach($quickAccessCards as $card)
                            <div class="col-md-6">
                                <a href="{{ $card['route'] }}" class="text-decoration-none d-block h-100">
                                    <div class="card border-0 shadow-soft rounded-5 p-4 h-100 position-relative overflow-hidden domain-card transition-all"
                                        style="background: white;">
                                        <div class="d-flex align-items-center gap-4 position-relative z-10">
                                            <div class="domain-icon-box domain-icon-{{ $card['color'] }} shadow-sm">
                                                <i class="fas {{ $card['icon'] }} fa-lg"></i>
                                            </div>
                                            <div>
                                                <h6 class="mb-1 fw-black text-primary-900 fs-5">{{ $card['title'] }}</h6>
                                                <p class="mb-0 text-tertiary small leading-snug">{{ $card['desc'] }}</p>
                                            </div>
                                        </div>
                                    </div>
                                </a>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="card border-0 shadow-soft rounded-5 p-5 text-center" style="background: white;">
                        <div class="domain-icon-box domain-icon-slate mx-auto mb-3">
                            <i class="fas fa-lock fa-lg"></i>
                        </div>
                        <h6 class="fw-black text-primary-900 mb-1">Belum Ada Modul Aktif</h6>
                        <p class="text-tertiary small mb-0">Akun Anda belum memiliki izin akses modul operasional. Hubungi Super Admin untuk pengaturan hak akses.</p>
                    </div>
                @endif
            </div>

            <!-- Activity Log -->
            <div class="col-xl-4 animate-entrance" style="animation-delay: 0.6s">
                <div class="card border-0 glass-card-v2 shadow-premium rounded-5 overflow-hidden h-100 border border-white">
                    <div class="card-header bg-white bg-opacity-80 border-0 py-4 px-4">
                        <h5 class="fw-black text-primary-900 mb-0 tracking-tight flex items-center justify-between">
                            Audit Aktivitas
                            <span class="badge bg-slate-100 text-slate-500 rounded-pill font-bold">Terbaru</span>
                        </h5>
                    </div>
                    <div class="card-body p-0 max-h-[500px] overflow-y-auto custom-scrollbar">
                        <div class="list-group list-group-flush">
                            @foreach($activities as $activity)
                                <div
                                    class="list-group-item border-start-0 border-end-0 border-top-0 border-bottom border-primary-50 px-4 py-4 bg-transparent hover:bg-slate-50 transition-colors">
                                    <div class="d-flex gap-4">
                                        <div class="flex-shrink-0 bg-{{ $activity->type }} text-white rounded-3xl d-flex align-items-center justify-content-center shadow-sm"
                                            style="width: 40px; height: 40px; font-size: 14px;">
                                            <i class="fas {{ $activity->icon }}"></i>
                                        </div>
                                        <div class="flex-grow-1">
                                            <div class="small text-primary-900 fw-black mb-1">{{ $activity->message }}</div>
                                            <div class="d-flex align-items-center justify-content-between">
                                                <span class="text-tertiary fw-bold"
                                                    style="font-size: 10px; color: #94a3b8 !important;">
                                                    <i class="far fa-clock me-1"></i> {{ $activity->time }}
                                                </span>
                                                <span
                                                    class="text-[10px] font-bold text-{{ $activity->type }} uppercase tracking-widest opacity-70">
                                                    {{ $activity->type }}
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                    <div class="card-footer bg-white border-0 text-center py-4">
                        <a href="{{ route('kecamatan.laporan.index') }}"
                            class="text-brand-600 font-extrabold text-[11px] uppercase tracking-[2px] text-decoration-none hover:text-brand-800 transition-colors">
                            RIWAYAT LENGKAP <i class="fas fa-chevron-right ms-2 scale-75"></i>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('styles')
    <style>
        .animate-entrance {
            opacity: 1 !important;
            transform: none !important;
            animation: fadeInUp 0.8s cubic-bezier(0.16, 1, 0.3, 1) both !important;
        }

        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(30px) scale(0.98);
            }

            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }

        .glass-card-v2 {
            background: rgba(255, 255, 255, 0.98) !important;
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border: 1px solid rgba(255, 255, 255, 1) !important;
            transition: all 0.4s cubic-bezier(0.165, 0.84, 0.44, 1);
        }

        .glass-card-v2:hover {
            transform: translateY(-5px);
            box-shadow: 0 30px 60px -12px rgba(0, 0, 0, 0.08) !important;
        }

        .stat-item .stat-value {
            font-size: 2.2rem;
            background: linear-gradient(135deg, #1e293b 0%, #334155 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .shadow-soft {
            box-shadow: 0 10px 30px -5px rgba(0, 0, 0, 0.03);
        }

        .domain-card {
            border: 1px solid #f1f5f9 !important;
        }

        .domain-card:hover {
            border-color: #e2e8f0 !important;
            box-shadow: 0 20px 40px -10px rgba(0, 0, 0, 0.05) !important;
            transform: scale(1.02);
        }

        .rounded-4xl {
            border-radius: 1.5rem;
        }

        .rounded-5 {
            border-radius: 2rem;
        }

        .custom-scrollbar::-webkit-scrollbar {
            width: 4px;
        }

        .custom-scrollbar::-webkit-scrollbar-track {
            background: transparent;
        }

        .custom-scrollbar::-webkit-scrollbar-thumb {
            background: #e2e8f0;
            border-radius: 10px;
        }

        .custom-scrollbar::-webkit-scrollbar-thumb:hover {
            background: #cbd5e1;
        }

        .fw-black {
            font-weight: 900 !important;
        }

        /* Override Force untuk Teks di Banner Putih */
        .premium-welcome * {
            color: #1e293b !important;
        }
        .premium-welcome .badge {
            border-color: #cbd5e1 !important;
            background-color: #f1f5f9 !important;
        }
        .premium-welcome .welcome-avatar div {
            background-color: #0f172a !important;
        }
        .domain-icon-box {
            width: 60px;
            height: 60px;
            min-width: 60px;
            border-radius: 1rem;
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .domain-icon-indigo { background-color: #4f46e5; }
        .domain-icon-rose { background-color: #e11d48; }
        .domain-icon-sky { background-color: #0284c7; }
        .domain-icon-emerald { background-color: #059669; }
        .domain-icon-slate { background-color: #0f172a; }
        .domain-icon-teal { background-color: #0d9488; }
        .domain-icon-amber { background-color: #d97706; }
        .domain-icon-violet { background-color: #7c3aed; }

        .premium-welcome .welcome-avatar i {
            color: #ffffff !important;
        }
    </style>
@endpush

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const counters = document.querySelectorAll('.stat-value');
            counters.forEach(counter => {
                const target = parseInt(counter.getAttribute('data-count')) || 0;
                if (target === 0) {
                    counter.textContent = '0';
                    return;
                }
                const duration = 2000;
                const step = target / (duration / 16);
                let current = 0;
                const timer = setInterval(() => {
                    current += step;
                    if (current >= target) {
                        counter.textContent = target.toLocaleString('id-ID');
                        clearInterval(timer);
                    } else {
                        counter.textContent = Math.floor(current).toLocaleString('id-ID');
                    }
                }, 16);
            });
        });
    </script>
@endpush
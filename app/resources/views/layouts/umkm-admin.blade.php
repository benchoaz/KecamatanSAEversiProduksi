<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard UMKM') - {{ appProfile()->region_name }}</title>
    @if(appProfile()->logo_path)
        <link rel="icon" href="{{ asset('storage/' . appProfile()->logo_path) }}" type="image/png">
    @endif

    <!-- Fonts - Poppins -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
        rel="stylesheet">

    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <!-- Styles -->
    <link rel="stylesheet" href="{{ asset('css/min/dashboard.min.css?v=2.1') }}">
    <link rel="stylesheet" href="{{ asset('css/buttons-fix.css') }}">
    <link rel="stylesheet" href="{{ asset('css/layout-fix.css') }}">
    <link rel="stylesheet" href="{{ asset('css/font-fix.css') }}">
    <link rel="stylesheet" href="{{ asset('css/dashboard-premium.css') }}">
    
    <!-- UMKM Module Specific Styles -->
    <style>
        /* UMKM Brand Colors */
        :root {
            --umkm-primary: #f97316;
            --umkm-secondary: #ea580c;
            --umkm-accent: #fb923c;
            --umkm-light: #fff7ed;
        }
        
        .sidebar {
            background: linear-gradient(180deg, #ea580c 0%, #c2410c 100%) !important;
        }
        
        .sidebar-header .logo-icon {
            background: rgba(255, 255, 255, 0.1) !important;
        }
        
        .nav-link.active {
            background: rgba(255, 255, 255, 0.15) !important;
            border-left-color: #fed7aa !important;
        }
        
        .nav-link:hover {
            background: rgba(255, 255, 255, 0.1) !important;
        }
        
        .ticker-move-internal {
            display: inline-flex;
            align-items: center;
            width: max-content;
            white-space: nowrap;
            animation: announcement-ticker-seamless var(--ticker-duration, 45s) linear infinite;
            will-change: transform;
        }
        .ticker-move-internal .ticker-group {
            display: inline-flex;
            align-items: center;
            flex-shrink: 0;
            padding-right: 3rem;
        }
        .hover\:pause-animation:hover,
        .ticker-move-internal:hover { animation-play-state: paused; }
        @keyframes announcement-ticker-seamless {
            0% { transform: translate3d(0, 0, 0); }
            100% { transform: translate3d(-50%, 0, 0); }
        }
        @media (prefers-reduced-motion: reduce) {
            .ticker-move-internal { animation: none; }
        }
        .alert-emerald {
            background-color: var(--success-50);
            border: 1px solid rgba(22, 163, 74, 0.1) !important;
        }
        .icon-box-emerald {
            background-color: var(--success-500);
            color: white;
            width: 40px;
            height: 40px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 10px rgba(34, 197, 94, 0.2);
        }
        .text-emerald-900 { color: #064e3b; }
        .text-emerald-700 { color: #047857; }
        .alert-danger {
            background-color: var(--danger-50);
            border: 1px solid rgba(239, 68, 68, 0.1) !important;
        }
        .icon-box-danger {
            background-color: var(--danger-500);
            color: white;
            width: 40px;
            height: 40px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 10px rgba(239, 68, 68, 0.2);
        }
        
        /* UMKM Badge */
        .umkm-badge {
            background: linear-gradient(135deg, #f97316, #ea580c);
            color: white;
            padding: 0.25rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 600;
        }
    </style>
    @stack('styles')
    @vite(['resources/css/a11y-fast.css', 'resources/js/fast-ui.js'])
</head>

<body>
    <a href="#main-content" class="a11y-skip-link">Langsung ke Konten Utama</a>
    <div class="app-container">
        <!-- Sidebar UMKM Admin (Isolated) -->
        @include('layouts.partials.sidebar.umkm')

        <!-- Main Content -->
        <main id="main-content" tabindex="-1" class="main-content">
            <!-- Header -->
            @include('layouts.partials.header')

            <!-- Page Content -->
            <div class="page-content">
                @if(isset($moduleAnnouncements) && $moduleAnnouncements->count() > 0)
                    <div class="px-4 mt-3">
                        @foreach($moduleAnnouncements as $ann)
                            @if($ann->display_mode == 'ticker')
                                @php
                                    $annSpeed = \App\Models\Announcement::normalizeTickerSpeed($ann->ticker_speed);
                                    $annDuration = \App\Models\Announcement::estimateTickerDurationSeconds($ann->content . ' ' . $ann->title, $annSpeed, 1);
                                @endphp
                                <div class="bg-orange-50/50 border border-orange-100 rounded-3 overflow-hidden py-1 mb-2">
                                    <div class="d-flex align-items-center">
                                        <div class="px-3 border-end border-orange-100 text-[10px] fw-bold text-orange-500 uppercase tracking-tighter flex-shrink-0">
                                            INFO UMKM
                                        </div>
                                        <div class="flex-grow-1 overflow-hidden whitespace-nowrap">
                                            <div class="ticker-move-internal js-announcement-ticker hover:pause-animation"
                                                data-ticker-speed="{{ $annSpeed }}"
                                                style="--ticker-duration: {{ $annDuration }}s;">
                                                <div class="ticker-group">
                                                    <span class="text-slate-600 small fw-medium px-3">
                                                        {{ $ann->content }} &nbsp;&bull;&nbsp; {{ $ann->title }}
                                                    </span>
                                                </div>
                                                <div class="ticker-group" aria-hidden="true">
                                                    <span class="text-slate-600 small fw-medium px-3">
                                                        {{ $ann->content }} &nbsp;&bull;&nbsp; {{ $ann->title }}
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                @include('layouts.partials.ticker-speed-script')
                            @else
                                <div class="alert {{ $ann->priority == 'important' ? 'alert-warning border-0 shadow-sm' : 'alert-info border-0 shadow-sm' }} d-flex align-items-center py-2 px-3 rounded-4 mb-3">
                                    <i class="fas {{ $ann->priority == 'important' ? 'fa-exclamation-circle' : 'fa-info-circle' }} me-2"></i>
                                    <div class="flex-grow-1">
                                        <strong class="small">{{ $ann->title }}:</strong> 
                                        <span class="small">{{ $ann->content }}</span>
                                    </div>
                                </div>
                            @endif
                        @endforeach
                    </div>
                @endif

                @if(session('success'))
                    <div class="alert alert-success mt-4 mx-4">
                        <i class="fas fa-check-circle me-2"></i>
                        {{ session('success') }}
                    </div>
                @endif

                @yield('content')
            </div>
        </main>
    </div>

    <!-- Mobile Overlay -->
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="{{ asset('js/dashboard.js?v=2.1') }}"></script>
    @stack('scripts')

    {{-- Modal Section - Rendered outside of stacked context --}}
    @yield('modal')
    @include('layouts.partials.session-timeout')
</body>

</html>

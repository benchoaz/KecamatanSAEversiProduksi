<!DOCTYPE html>
<html lang="id" data-theme="light">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Berita &amp; Informasi - {{ appProfile()->full_region_name }}</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Newsreader:ital,opsz,wght@0,6..72,500;0,6..72,600;0,6..72,700;1,6..72,400&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="{{ asset('css/public-berita.css') }}?v=20261230">
    @vite(['resources/css/a11y-fast.css', 'resources/js/fast-ui.js'])
</head>

<body class="warta-body">
    <a href="#main-content" class="a11y-skip-link">Langsung ke Konten Utama</a>

    <header class="warta-masthead sticky top-0 z-50">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <a href="{{ route('public.berita.index') }}" class="flex items-center gap-2 shrink-0 min-h-[44px]">
                    <span class="font-extrabold text-lg tracking-tight" style="color: var(--warta-accent);">WARTA</span>
                    <span class="warta-muted font-semibold text-xs tracking-wider uppercase hidden sm:inline">{{ appProfile()->region_name }}</span>
                </a>
                <span class="hidden md:inline-block w-px h-5" style="background-color: var(--warta-border);" aria-hidden="true"></span>
                <div class="hidden sm:flex items-center rounded-md overflow-hidden" style="border: 1px solid var(--warta-border);" role="group" aria-label="Atur ukuran teks">
                    <button type="button" onclick="changeFontSize(-1)" aria-label="Kecilkan ukuran teks" class="min-w-[36px] min-h-[36px] px-2 text-xs font-bold hover:opacity-80" style="color: var(--warta-ink);">A-</button>
                    <span class="w-px h-5" style="background-color: var(--warta-border);" aria-hidden="true"></span>
                    <button type="button" onclick="changeFontSize(1)" aria-label="Besarkan ukuran teks" class="min-w-[36px] min-h-[36px] px-2 text-xs font-bold hover:opacity-80" style="color: var(--warta-ink);">A+</button>
                </div>
            </div>

            <nav aria-label="Navigasi Utama Warta" class="flex items-center gap-3">
                <span class="hidden lg:inline text-xs font-medium warta-muted tabular">
                    {{ now()->locale('id')->isoFormat('dddd, D MMMM YYYY') }}
                </span>
                <a href="/" class="warta-accent-btn min-h-[44px] px-4 inline-flex items-center gap-2 text-sm font-semibold">
                    <i class="fas fa-arrow-left text-xs" aria-hidden="true"></i>
                    <span>Beranda</span>
                </a>
            </nav>
        </div>
    </header>

    @if($popularBerita->count() > 0)
        <div class="warta-ticker py-2 overflow-hidden relative z-40" role="region" aria-label="Berita Terbaru">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex items-center gap-3">
                <span class="text-[11px] font-bold px-2.5 py-1 rounded uppercase tracking-wider flex-none" style="background-color: #065f46; color: #ffffff;">Terkini</span>
                <div class="overflow-hidden flex-1 min-w-0">
                    <div id="newsTickerTrack" class="ticker-animate gap-10 text-sm">
                        @foreach($popularBerita as $item)
                            <a href="{{ route('public.berita.show', $item->slug) }}" class="hover:underline text-slate-100">{{ $item->judul }}</a>
                        @endforeach
                        <span aria-hidden="true" class="inline-flex gap-10">
                            @foreach($popularBerita as $item)
                                <a href="{{ route('public.berita.show', $item->slug) }}" tabindex="-1" aria-hidden="true" class="hover:underline text-slate-100">{{ $item->judul }}</a>
                            @endforeach
                        </span>
                    </div>
                </div>
                <button type="button" id="tickerToggleBtn" aria-pressed="false" aria-label="Jeda berita berjalan"
                    class="flex-none min-w-[40px] min-h-[36px] px-2 rounded border border-slate-600 text-slate-100 hover:bg-slate-800 text-xs font-semibold">
                    <i class="fas fa-pause" aria-hidden="true"></i>
                </button>
            </div>
        </div>
    @endif

    @php
        $topBanners = $bannerSlots['top'] ?? collect();
        $inFeedBanners = $bannerSlots['in_feed'] ?? collect();
        $sidebarBanners = $bannerSlots['sidebar'] ?? collect();
        $bottomBanners = $bannerSlots['bottom'] ?? collect();
        $activeSearch = $search ?? '';
        $activeDesaId = $desaId ?? null;
        $activeDesaModel = $selectedDesa ?? null;
        $excerptFor = function ($model, int $limit = 140): string {
            $clean = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string) ($model->ringkasan ?: $model->konten)))) ?? '');
            return \Illuminate\Support\Str::limit($clean, $limit);
        };
        $safeExt = fn ($url) => \App\Services\News\NewsBannerSlotService::sanitizeExternalUrl($url);
        $showHero = $berita->currentPage() === 1 && $activeSearch === '' && $berita->count() > 0;
    @endphp

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6">
        @include('public.berita.partials.banner-slot', [
            'slotKey' => 'top',
            'slotBanners' => $topBanners,
            'label' => 'Ruang Publikasi Utama',
            'placeholderTitle' => 'Slot Banner Utama (Leaderboard Atas)',
            'placeholderDesc' => 'Ruang strategis untuk kampanye layanan publik, pengumuman resmi, atau promosi UMKM.',
            'placeholderSpec' => '1200×300 px · Rasio 4:1',
        ])
    </div>

    <main id="main-content" tabindex="-1" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 lg:py-10 pb-24 lg:pb-16 text-size-base">
        <div class="lg:grid lg:grid-cols-12 lg:gap-10">
            <div class="lg:col-span-8 min-w-0">
                <header class="mb-6 pb-5 border-b warta-rule">
                    <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-3">
                        <div>
                            <p class="text-xs font-bold uppercase tracking-widest mb-1.5" style="color: var(--warta-accent);">Portal Berita Resmi</p>
                            <h1 class="warta-display-tight text-3xl sm:text-4xl font-semibold" style="color: var(--warta-ink);">Warta Digital</h1>
                            <p class="warta-muted text-sm sm:text-base mt-1.5 max-w-2xl">
                                Laporan kegiatan, kebijakan, dan informasi publik dari Pemerintah {{ appProfile()->full_region_name }} beserta desa binaan.
                            </p>
                        </div>
                        <p class="text-xs font-semibold warta-muted tabular shrink-0">
                            {{ number_format($berita->total(), 0, ',', '.') }} arsip dipublikasikan
                        </p>
                    </div>
                </header>

                <!-- Filter Wilayah -->
                <nav aria-label="Filter Berita Wilayah" class="mb-6 warta-filter-wrap">
                    <ul class="flex items-center gap-2 overflow-x-auto pb-2 scrollbar-hide">
                        <li class="flex-none">
                            <a href="{{ route('public.berita.index', $activeSearch !== '' ? ['search' => $activeSearch] : []) }}"
                               @if(!$activeDesaId) aria-current="page" @endif
                               class="warta-filter-pill {{ !$activeDesaId ? 'is-active' : '' }}">
                                <i class="fas fa-landmark text-xs" aria-hidden="true"></i>
                                <span>Semua Wilayah</span>
                            </a>
                        </li>
                        @foreach($desas as $desa)
                            <li class="flex-none">
                                <a href="{{ route('public.berita.index', array_filter(['desa_id' => $desa->id, 'search' => $activeSearch !== '' ? $activeSearch : null])) }}"
                                   @if($activeDesaId === $desa->id) aria-current="page" @endif
                                   class="warta-filter-pill {{ $activeDesaId === $desa->id ? 'is-active' : '' }}">
                                    <span>Desa {{ $desa->nama_desa }}</span>
                                    @if(isset($counts[$desa->id]) && $counts[$desa->id] > 0)
                                        <span class="px-1.5 py-0.5 text-[11px] font-bold rounded tabular {{ $activeDesaId === $desa->id ? 'bg-white text-emerald-900' : 'bg-emerald-100 text-emerald-900' }}">
                                            {{ $counts[$desa->id] }}
                                            <span class="sr-only"> berita baru 24 jam terakhir</span>
                                        </span>
                                    @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </nav>

                @if($activeSearch !== '' || $activeDesaModel)
                    <div class="mb-6 px-4 py-3 warta-panel flex flex-wrap items-center justify-between gap-3 text-sm" style="background-color: var(--warta-surface-subtle);">
                        <p class="warta-muted">
                            Menampilkan <strong class="tabular" style="color: var(--warta-ink);">{{ number_format($berita->total(), 0, ',', '.') }}</strong> berita
                            @if($activeDesaModel)
                                di <strong style="color: var(--warta-ink);">Desa {{ $activeDesaModel->nama_desa }}</strong>
                            @endif
                            @if($activeSearch !== '')
                                untuk kata kunci <strong style="color: var(--warta-ink);">“{{ $activeSearch }}”</strong>
                            @endif
                        </p>
                        <a href="{{ route('public.berita.index') }}" class="text-xs font-bold hover:underline inline-flex items-center gap-1.5 min-h-[36px]" style="color: var(--warta-accent);">
                            <i class="fas fa-times" aria-hidden="true"></i>
                            <span>Reset Filter</span>
                        </a>
                    </div>
                @endif

                @if($berita->count() > 0)
                    @if($showHero)
                        @php
                            $highlight = $berita->first();
                            $hlExt = $safeExt($highlight->external_url);
                            $hlHref = $hlExt ?: route('public.berita.show', $highlight->slug);
                            $remaining = $berita->slice(1)->values();
                            $useSpotlightList = ($remaining->count() % 2 === 1) && ($remaining->count() >= 3);
                            $spotlightItems = $useSpotlightList ? $remaining->take(3) : collect();
                            $gridItems = $useSpotlightList ? $remaining->slice(3)->values() : $remaining;
                        @endphp

                        <!-- Lead Story -->
                        <article class="mb-8 warta-hero overflow-hidden md:flex flex-row-reverse">
                            <div class="md:w-[52%] overflow-hidden bg-slate-100">
                                <a href="{{ $hlHref }}" class="block h-full" @if($hlExt) target="_blank" rel="noopener noreferrer" @endif>
                                    <img src="{{ $highlight->thumbnail_url }}"
                                         alt="{{ $highlight->judul }}"
                                         class="w-full h-56 md:h-full md:min-h-[300px] object-cover">
                                </a>
                            </div>
                            <div class="md:w-[48%] p-6 sm:p-7 flex flex-col justify-center">
                                <span class="warta-badge-accent px-2.5 py-1 mb-3.5 w-fit">
                                    {{ $highlight->desa ? 'Desa ' . $highlight->desa->nama_desa : ($highlight->kategori ?: 'Laporan Utama') }}
                                </span>
                                <h2 class="warta-display-tight text-2xl sm:text-[1.75rem] font-semibold mb-3">
                                    <a href="{{ $hlHref }}"
                                       class="warta-card-title hover:underline"
                                       @if($hlExt) target="_blank" rel="noopener noreferrer" @endif>
                                        {{ $highlight->judul }}
                                        @if($hlExt)<span class="sr-only"> (membuka situs eksternal di tab baru)</span>@endif
                                    </a>
                                </h2>
                                <p class="warta-muted text-sm leading-relaxed mb-5 line-clamp-3">
                                    {{ $excerptFor($highlight, 170) }}
                                </p>
                                <div class="flex flex-wrap items-center gap-2 text-xs warta-muted pt-4 border-t warta-rule tabular">
                                    <span class="font-semibold" style="color: var(--warta-ink);">{{ $highlight->author->nama_lengkap ?? 'Redaksi Kecamatan' }}</span>
                                    <span aria-hidden="true">•</span>
                                    <time datetime="{{ optional($highlight->published_at)->toIso8601String() }}">
                                        {{ optional($highlight->published_at)->locale('id')->isoFormat('D MMMM YYYY') }}
                                    </time>
                                </div>
                            </div>
                        </article>

                        <!-- In-Feed Banner Slot -->
                        <div class="mb-8">
                            @include('public.berita.partials.banner-slot', [
                                'slotKey' => 'in_feed',
                                'slotBanners' => $inFeedBanners,
                                'label' => 'Slot Publikasi Tengah Berita',
                                'placeholderTitle' => 'Ruang Banner Tengah Daftar Berita',
                                'placeholderDesc' => 'Cocok untuk infografis program, sosialisasi pajak/layanan, atau mitra UMKM.',
                                'placeholderSpec' => '1200×320 px · Rasio 3:1 – 4:1',
                            ])
                        </div>

                        @if($spotlightItems->isNotEmpty())
                            <section aria-labelledby="spotlightHeading" class="mb-10">
                                <div class="flex items-baseline justify-between mb-4 pb-2.5 border-b warta-rule">
                                    <h2 id="spotlightHeading" class="warta-display text-xl sm:text-2xl font-semibold" style="color: var(--warta-ink);">Sorotan Terkini</h2>
                                    <span class="text-xs font-semibold warta-muted uppercase tracking-wider">Pilihan Redaksi</span>
                                </div>
                                <div class="space-y-4">
                                    @foreach($spotlightItems as $item)
                                        @php
                                            $itemExt = $safeExt($item->external_url);
                                            $itemHref = $itemExt ?: route('public.berita.show', $item->slug);
                                        @endphp
                                        <article class="warta-card overflow-hidden sm:flex">
                                            <div class="sm:w-[36%] shrink-0 bg-slate-100 aspect-[16/10] sm:aspect-auto overflow-hidden">
                                                <a href="{{ $itemHref }}" class="block h-full" @if($itemExt) target="_blank" rel="noopener noreferrer" @endif>
                                                    <img src="{{ $item->thumbnail_url }}"
                                                         alt="{{ $item->judul }}"
                                                         loading="lazy"
                                                         class="w-full h-full object-cover sm:min-h-[160px]">
                                                </a>
                                            </div>
                                            <div class="p-5 flex-1 flex flex-col justify-between min-w-0">
                                                <div>
                                                    <span class="inline-block text-[11px] font-bold uppercase tracking-wider mb-1.5" style="color: var(--warta-accent);">
                                                        {{ $item->desa ? 'Desa ' . $item->desa->nama_desa : ($item->kategori ?: 'Kecamatan') }}
                                                    </span>
                                                    <h3 class="warta-display text-lg font-semibold leading-snug mb-2">
                                                        <a href="{{ $itemHref }}"
                                                           class="warta-card-title hover:underline"
                                                           @if($itemExt) target="_blank" rel="noopener noreferrer" @endif>
                                                            {{ $item->judul }}
                                                            @if($itemExt)<span class="sr-only"> (membuka situs eksternal di tab baru)</span>@endif
                                                        </a>
                                                    </h3>
                                                    <p class="warta-muted text-sm line-clamp-2">{{ $excerptFor($item, 130) }}</p>
                                                </div>
                                                <div class="flex items-center justify-between text-xs warta-muted pt-3 mt-3 border-t warta-rule tabular">
                                                    <span class="truncate">{{ $item->author->nama_lengkap ?? 'Redaksi Kecamatan' }}</span>
                                                    <span class="shrink-0 ml-2">{{ optional($item->published_at)->locale('id')->diffForHumans() }}</span>
                                                </div>
                                            </div>
                                        </article>
                                    @endforeach
                                </div>
                            </section>
                        @endif

                        @if($gridItems->isNotEmpty())
                            <section aria-labelledby="latestNewsHeading" class="mb-8">
                                <div class="flex items-baseline justify-between mb-5 pb-2.5 border-b warta-rule">
                                    <h2 id="latestNewsHeading" class="warta-display text-xl sm:text-2xl font-semibold" style="color: var(--warta-ink);">Kabar Terbaru</h2>
                                    <span class="text-xs font-semibold warta-muted tabular">{{ $gridItems->count() }} berita</span>
                                </div>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    @foreach($gridItems as $item)
                                        @php
                                            $itemExt = $safeExt($item->external_url);
                                            $itemHref = $itemExt ?: route('public.berita.show', $item->slug);
                                            $isLonelyLast = ($gridItems->count() % 2 === 1) && $loop->last;
                                        @endphp
                                        <article class="warta-card overflow-hidden flex flex-col {{ $isLonelyLast ? 'md:col-span-2 md:flex-row' : '' }}">
                                            <div class="relative bg-slate-100 overflow-hidden {{ $isLonelyLast ? 'aspect-[16/10] md:w-1/2 md:aspect-auto shrink-0' : 'aspect-[16/10]' }}">
                                                <a href="{{ $itemHref }}" class="block h-full" @if($itemExt) target="_blank" rel="noopener noreferrer" @endif>
                                                    <img src="{{ $item->thumbnail_url }}"
                                                         alt="{{ $item->judul }}"
                                                         loading="lazy"
                                                         class="w-full h-full object-cover">
                                                </a>
                                                <span class="absolute top-3 left-3 bg-slate-900/90 text-white text-[11px] font-bold px-2.5 py-1 rounded">
                                                    {{ $item->desa ? 'Desa ' . $item->desa->nama_desa : 'Kecamatan' }}
                                                </span>
                                            </div>
                                            <div class="p-5 flex-1 flex flex-col min-w-0">
                                                <h3 class="text-base font-bold leading-snug mb-2">
                                                    <a href="{{ $itemHref }}"
                                                       class="warta-card-title hover:underline"
                                                       @if($itemExt) target="_blank" rel="noopener noreferrer" @endif>
                                                        {{ $item->judul }}
                                                        @if($itemExt)<span class="sr-only"> (membuka situs eksternal di tab baru)</span>@endif
                                                    </a>
                                                </h3>
                                                <p class="warta-muted text-sm mb-4 line-clamp-2 flex-1">
                                                    {{ $excerptFor($item, 115) }}
                                                </p>
                                                <div class="flex items-center justify-between text-xs warta-muted pt-3 border-t warta-rule tabular">
                                                    <span class="truncate">{{ $item->author->nama_lengkap ?? 'Redaksi Kecamatan' }}</span>
                                                    <span class="shrink-0 ml-2">{{ optional($item->published_at)->locale('id')->diffForHumans() }}</span>
                                                </div>
                                            </div>
                                        </article>
                                    @endforeach
                                </div>
                            </section>
                        @endif
                    @else
                        @php
                            $allItems = $berita->getCollection()->values();
                            $firstBatch = $allItems->take(4);
                            $secondBatch = $allItems->slice(4)->values();
                        @endphp

                        <section aria-labelledby="pagedNewsHeading" class="mb-8">
                            <div class="flex items-baseline justify-between mb-5 pb-2.5 border-b warta-rule">
                                <h2 id="pagedNewsHeading" class="warta-display text-xl sm:text-2xl font-semibold" style="color: var(--warta-ink);">
                                    {{ $activeSearch !== '' ? 'Hasil Pencarian Berita' : 'Arsip Halaman ' . $berita->currentPage() }}
                                </h2>
                                <span class="text-xs font-semibold warta-muted tabular">
                                    Halaman {{ $berita->currentPage() }} / {{ $berita->lastPage() }}
                                </span>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                @foreach($firstBatch as $item)
                                    @php
                                        $itemExt = $safeExt($item->external_url);
                                        $itemHref = $itemExt ?: route('public.berita.show', $item->slug);
                                        $isLonelyLast = ($firstBatch->count() % 2 === 1) && $loop->last;
                                    @endphp
                                    <article class="warta-card overflow-hidden flex flex-col {{ $isLonelyLast ? 'md:col-span-2 md:flex-row' : '' }}">
                                        <div class="relative bg-slate-100 overflow-hidden {{ $isLonelyLast ? 'aspect-[16/10] md:w-1/2 md:aspect-auto shrink-0' : 'aspect-[16/10]' }}">
                                            <a href="{{ $itemHref }}" class="block h-full" @if($itemExt) target="_blank" rel="noopener noreferrer" @endif>
                                                <img src="{{ $item->thumbnail_url }}"
                                                     alt="{{ $item->judul }}"
                                                     loading="lazy"
                                                     class="w-full h-full object-cover">
                                            </a>
                                            <span class="absolute top-3 left-3 bg-slate-900/90 text-white text-[11px] font-bold px-2.5 py-1 rounded">
                                                {{ $item->desa ? 'Desa ' . $item->desa->nama_desa : 'Kecamatan' }}
                                            </span>
                                        </div>
                                        <div class="p-5 flex-1 flex flex-col min-w-0">
                                            <h3 class="text-base font-bold leading-snug mb-2">
                                                <a href="{{ $itemHref }}"
                                                   class="warta-card-title hover:underline"
                                                   @if($itemExt) target="_blank" rel="noopener noreferrer" @endif>
                                                    {{ $item->judul }}
                                                    @if($itemExt)<span class="sr-only"> (membuka situs eksternal di tab baru)</span>@endif
                                                </a>
                                            </h3>
                                            <p class="warta-muted text-sm mb-4 line-clamp-2 flex-1">
                                                {{ $excerptFor($item, 115) }}
                                            </p>
                                            <div class="flex items-center justify-between text-xs warta-muted pt-3 border-t warta-rule tabular">
                                                <span class="truncate">{{ $item->author->nama_lengkap ?? 'Redaksi Kecamatan' }}</span>
                                                <span class="shrink-0 ml-2">{{ optional($item->published_at)->locale('id')->diffForHumans() }}</span>
                                            </div>
                                        </div>
                                    </article>
                                @endforeach
                            </div>

                            <div class="my-8">
                                @include('public.berita.partials.banner-slot', [
                                    'slotKey' => 'in_feed',
                                    'slotBanners' => $inFeedBanners,
                                    'label' => 'Slot Publikasi Tengah Berita',
                                    'placeholderTitle' => 'Ruang Banner Tengah Daftar Berita',
                                    'placeholderDesc' => 'Cocok untuk infografis program, sosialisasi pajak/layanan, atau mitra UMKM.',
                                    'placeholderSpec' => '1200×320 px · Rasio 3:1 – 4:1',
                                ])
                            </div>

                            @if($secondBatch->isNotEmpty())
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    @foreach($secondBatch as $item)
                                        @php
                                            $itemExt = $safeExt($item->external_url);
                                            $itemHref = $itemExt ?: route('public.berita.show', $item->slug);
                                            $isLonelyLast = ($secondBatch->count() % 2 === 1) && $loop->last;
                                        @endphp
                                        <article class="warta-card overflow-hidden flex flex-col {{ $isLonelyLast ? 'md:col-span-2 md:flex-row' : '' }}">
                                            <div class="relative bg-slate-100 overflow-hidden {{ $isLonelyLast ? 'aspect-[16/10] md:w-1/2 md:aspect-auto shrink-0' : 'aspect-[16/10]' }}">
                                                <a href="{{ $itemHref }}" class="block h-full" @if($itemExt) target="_blank" rel="noopener noreferrer" @endif>
                                                    <img src="{{ $item->thumbnail_url }}"
                                                         alt="{{ $item->judul }}"
                                                         loading="lazy"
                                                         class="w-full h-full object-cover">
                                                </a>
                                                <span class="absolute top-3 left-3 bg-slate-900/90 text-white text-[11px] font-bold px-2.5 py-1 rounded">
                                                    {{ $item->desa ? 'Desa ' . $item->desa->nama_desa : 'Kecamatan' }}
                                                </span>
                                            </div>
                                            <div class="p-5 flex-1 flex flex-col min-w-0">
                                                <h3 class="text-base font-bold leading-snug mb-2">
                                                    <a href="{{ $itemHref }}"
                                                       class="warta-card-title hover:underline"
                                                       @if($itemExt) target="_blank" rel="noopener noreferrer" @endif>
                                                        {{ $item->judul }}
                                                        @if($itemExt)<span class="sr-only"> (membuka situs eksternal di tab baru)</span>@endif
                                                    </a>
                                                </h3>
                                                <p class="warta-muted text-sm mb-4 line-clamp-2 flex-1">
                                                    {{ $excerptFor($item, 115) }}
                                                </p>
                                                <div class="flex items-center justify-between text-xs warta-muted pt-3 border-t warta-rule tabular">
                                                    <span class="truncate">{{ $item->author->nama_lengkap ?? 'Redaksi Kecamatan' }}</span>
                                                    <span class="shrink-0 ml-2">{{ optional($item->published_at)->locale('id')->diffForHumans() }}</span>
                                                </div>
                                            </div>
                                        </article>
                                    @endforeach
                                </div>
                            @endif
                        </section>
                    @endif

                    <!-- Dedicated Scoped Pagination -->
                    <div class="mt-8">
                        {{ $berita->onEachSide(1)->links('public.berita.partials.pagination') }}
                    </div>
                @else
                    <div class="warta-panel text-center py-16 px-6" style="border-style: dashed;">
                        <p class="text-xs font-bold uppercase tracking-widest warta-muted mb-2">Arsip Kosong</p>
                        <h2 class="warta-display text-2xl font-semibold mb-2" style="color: var(--warta-ink);">
                            {{ $activeSearch !== '' ? 'Tidak ada berita yang cocok' : 'Belum ada berita dipublikasikan' }}
                        </h2>
                        <p class="warta-muted text-sm max-w-md mx-auto mb-5">
                            @if($activeSearch !== '')
                                Coba gunakan kata kunci yang lebih singkat atau hapus filter wilayah untuk melihat arsip berita lainnya.
                            @else
                                Silakan kembali lagi nanti untuk membaca informasi terbaru dari {{ appProfile()->full_region_name }}.
                            @endif
                        </p>
                        @if($activeSearch !== '' || $activeDesaId)
                            <a href="{{ route('public.berita.index') }}" class="warta-accent-btn min-h-[44px] px-5 inline-flex items-center text-sm font-semibold">
                                Lihat Semua Berita
                            </a>
                        @endif
                    </div>
                @endif
            </div>

            <!-- Sidebar -->
            <aside class="lg:col-span-4 mt-10 lg:mt-0" aria-label="Pencarian, Berita Populer, dan Layanan">
                <div class="sticky-sidebar space-y-6">
                    <section class="warta-panel p-5 sm:p-6">
                        <h2 class="warta-display text-lg font-semibold mb-3" style="color: var(--warta-ink);">Cari Berita</h2>
                        <form action="{{ route('public.berita.index') }}" method="GET" class="flex gap-2">
                            @if($activeDesaId)
                                <input type="hidden" name="desa_id" value="{{ $activeDesaId }}">
                            @endif
                            <label for="newsSearchInput" class="sr-only">Kata kunci pencarian berita</label>
                            <input type="text" id="newsSearchInput" name="search" value="{{ $activeSearch }}" placeholder="Contoh: UMKM, Desa..."
                                class="flex-1 min-w-0 rounded-md py-2.5 px-3 text-sm min-h-[44px]"
                                style="background-color: var(--warta-bg); border: 1px solid var(--warta-border-strong); color: var(--warta-ink);">
                            <button type="submit" aria-label="Cari berita"
                                class="warta-accent-btn min-w-[44px] min-h-[44px] flex items-center justify-center shrink-0">
                                <i class="fas fa-search" aria-hidden="true"></i>
                            </button>
                        </form>
                    </section>

                    @if($popularBerita->count() > 0)
                        <section class="warta-panel p-5 sm:p-6">
                            <h2 class="warta-display text-lg font-semibold mb-4 pb-3 border-b warta-rule" style="color: var(--warta-ink);">Terpopuler</h2>
                            <ol>
                                @foreach($popularBerita as $index => $pop)
                                    <li class="flex gap-3.5 items-start py-3.5 first:pt-0 last:pb-0 border-b last:border-b-0 warta-rule">
                                        <span class="flex-none text-lg font-extrabold tabular w-7 leading-none pt-0.5" style="color: var(--warta-accent);">{{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}</span>
                                        <div class="min-w-0">
                                            <h3 class="text-sm font-semibold leading-snug">
                                                <a href="{{ route('public.berita.show', $pop->slug) }}" class="warta-card-title hover:underline">{{ $pop->judul }}</a>
                                            </h3>
                                            <p class="text-xs warta-muted mt-1 tabular">{{ number_format($pop->view_count, 0, ',', '.') }} pembaca</p>
                                        </div>
                                    </li>
                                @endforeach
                            </ol>
                        </section>
                    @endif

                    <!-- Sidebar Banner Ad Slot -->
                    @include('public.berita.partials.banner-slot', [
                        'slotKey' => 'sidebar',
                        'slotBanners' => $sidebarBanners,
                        'label' => 'Slot Iklan Sidebar',
                        'placeholderTitle' => 'Ruang Banner Sidebar',
                        'placeholderDesc' => 'Tampil persisten di samping daftar berita dan artikel.',
                        'placeholderSpec' => '600×450 px · Rasio 4:3',
                    ])

                    <section class="warta-track-card p-6">
                        <p class="text-[11px] font-bold uppercase tracking-widest mb-1.5" style="color: #6ee7b7;">Pelayanan Publik</p>
                        <h2 class="warta-display text-xl font-semibold mb-2 text-white">Lacak Layanan</h2>
                        <p class="text-slate-300 text-sm leading-relaxed mb-4">Masukkan nomor registrasi untuk memantau status dokumen permohonan Anda.</p>
                        <form action="{{ route('public.tracking') }}" method="GET" class="space-y-3">
                            <label for="sidebarTicketInput" class="sr-only">Nomor registrasi tiket layanan</label>
                            <input type="text" id="sidebarTicketInput" name="ticket_id" placeholder="Contoh: T-2026-XXXX"
                                class="warta-track-input w-full py-2.5 px-3 text-sm tabular">
                            <button type="submit" class="w-full min-h-[44px] bg-emerald-700 hover:bg-emerald-600 text-white rounded-md font-semibold text-sm transition-colors">
                                Cek Status
                            </button>
                        </form>
                    </section>
                </div>
            </aside>
        </div>

        @if($bottomBanners->isNotEmpty())
            <div class="mt-12">
                @include('public.berita.partials.banner-slot', [
                    'slotKey' => 'bottom',
                    'slotBanners' => $bottomBanners,
                    'label' => 'Ruang Publikasi Bawah',
                    'placeholderTitle' => 'Slot Banner Bawah',
                    'placeholderDesc' => 'Tampil di atas footer portal berita.',
                    'placeholderSpec' => '1200×300 px · Rasio 4:1',
                ])
            </div>
        @endif
    </main>

    <footer class="py-8 mt-6 border-t warta-rule" style="background-color: var(--warta-surface);">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col sm:flex-row items-center justify-between gap-2 text-sm warta-muted">
            <p>&copy; {{ date('Y') }} Pemerintah {{ appProfile()->full_region_name }}.</p>
            <p class="text-xs">Portal Informasi &amp; Warta Resmi Kecamatan</p>
        </div>
    </footer>

    <script>
        let currentSizeIndex = 1;
        const sizeClasses = ['text-size-sm', 'text-size-base', 'text-size-lg', 'text-size-xl'];
        function changeFontSize(direction) {
            const main = document.getElementById('main-content');
            main.classList.remove(sizeClasses[currentSizeIndex]);
            currentSizeIndex = Math.max(0, Math.min(sizeClasses.length - 1, currentSizeIndex + direction));
            main.classList.add(sizeClasses[currentSizeIndex]);
            try { localStorage.setItem('preferred-news-font-size', currentSizeIndex); } catch (e) {}
            if (typeof window.a11yAnnounce === 'function') {
                window.a11yAnnounce('Ukuran teks diubah.');
            }
        }
        document.addEventListener('DOMContentLoaded', () => {
            try {
                const pref = localStorage.getItem('preferred-news-font-size');
                if (pref !== null) {
                    const main = document.getElementById('main-content');
                    main.classList.remove('text-size-base');
                    currentSizeIndex = Math.max(0, Math.min(sizeClasses.length - 1, parseInt(pref, 10) || 1));
                    main.classList.add(sizeClasses[currentSizeIndex]);
                }
            } catch (e) {}

            const btn = document.getElementById('tickerToggleBtn');
            const track = document.getElementById('newsTickerTrack');
            if (btn && track) {
                btn.addEventListener('click', () => {
                    const paused = track.classList.toggle('ticker-paused');
                    btn.setAttribute('aria-pressed', String(paused));
                    btn.setAttribute('aria-label', paused ? 'Jalankan berita berjalan' : 'Jeda berita berjalan');
                    btn.innerHTML = paused ? '<i class="fas fa-play" aria-hidden="true"></i>' : '<i class="fas fa-pause" aria-hidden="true"></i>';
                });
            }
        });
    </script>

    @include('layouts.partials.public.accessibility-panel')
</body>

</html>

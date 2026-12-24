<!DOCTYPE html>
<html lang="id" data-theme="light">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Berita &amp; Informasi - {{ appProfile()->full_region_name }}</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="{{ asset('css/public-berita.css') }}">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        .text-size-sm { font-size: 0.875rem; }
        .text-size-base { font-size: 1rem; }
        .text-size-lg { font-size: 1.125rem; }
        .text-size-xl { font-size: 1.25rem; }
        .scrollbar-hide::-webkit-scrollbar { display: none; }
        .scrollbar-hide { -ms-overflow-style: none; scrollbar-width: none; }

        @keyframes ticker {
            0% { transform: translateX(0); }
            100% { transform: translateX(-50%); }
        }
        .ticker-animate {
            display: inline-flex;
            white-space: nowrap;
            animation: ticker 35s linear infinite;
        }
        .ticker-paused { animation-play-state: paused !important; }
        @media (prefers-reduced-motion: reduce) {
            .ticker-animate { animation: none; }
        }
        @media (min-width: 1024px) {
            .sticky-sidebar { position: sticky; top: 5.5rem; }
        }
        .tabular { font-variant-numeric: tabular-nums; }
    </style>
    @vite(['resources/css/a11y-fast.css', 'resources/js/fast-ui.js'])
</head>

<body class="bg-slate-50 text-slate-900">
    <a href="#main-content" class="a11y-skip-link">Langsung ke Konten Utama</a>

    <header class="bg-white border-b border-slate-200 sticky top-0 z-50">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <a href="{{ route('public.berita.index') }}" class="flex items-baseline gap-1.5 font-extrabold text-lg tracking-tight shrink-0">
                    <span class="text-emerald-800">WARTA</span>
                    <span class="text-slate-600 font-semibold text-sm hidden sm:inline">{{ strtoupper(appProfile()->region_name) }}</span>
                </a>
                <div class="hidden sm:flex items-center border border-slate-200 rounded-lg overflow-hidden ml-2" role="group" aria-label="Atur ukuran teks">
                    <button type="button" onclick="changeFontSize(-1)" aria-label="Kecilkan ukuran teks" class="min-w-[36px] min-h-[36px] px-2 text-xs font-bold text-slate-700 hover:bg-slate-100">A-</button>
                    <span class="w-px h-5 bg-slate-200" aria-hidden="true"></span>
                    <button type="button" onclick="changeFontSize(1)" aria-label="Besarkan ukuran teks" class="min-w-[36px] min-h-[36px] px-2 text-xs font-bold text-slate-700 hover:bg-slate-100">A+</button>
                </div>
            </div>
            <nav aria-label="Navigasi Utama Warta" class="flex items-center gap-2">
                <a href="/" class="min-h-[44px] px-3 inline-flex items-center gap-1.5 text-sm font-semibold text-white bg-emerald-800 hover:bg-emerald-900 rounded-lg">
                    <i class="fas fa-arrow-left text-xs" aria-hidden="true"></i>
                    <span>Beranda</span>
                </a>
            </nav>
        </div>
    </header>

    <!-- Breaking News Ticker (with Pause/Play button per WCAG 2.2.2) -->
    @if($popularBerita->count() > 0)
    <div class="bg-slate-900 text-white py-2 overflow-hidden relative z-40" role="region" aria-label="Berita Terbaru">
        <div class="max-w-7xl mx-auto px-4 flex items-center gap-3">
            <span class="bg-emerald-700 text-white text-[11px] font-bold px-2.5 py-1 rounded uppercase tracking-wider flex-none">Terkini</span>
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

    <main id="main-content" tabindex="-1" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 lg:py-12 pb-24 lg:pb-16 text-size-base">
        <div class="lg:grid lg:grid-cols-12 lg:gap-10">
            <div class="lg:col-span-8">
                <div class="mb-6">
                    <h1 class="text-3xl sm:text-4xl font-extrabold text-slate-900 mb-2">Warta Digital</h1>
                    <p class="text-slate-600">Informasi resmi dari Pemerintah {{ appProfile()->full_region_name }} dan desa binaan.</p>
                </div>

                <!-- Filter Wilayah -->
                <nav aria-label="Filter Berita Wilayah" class="mb-8 relative">
                    <ul class="flex items-center gap-2 overflow-x-auto pb-2 scrollbar-hide">
                        <li class="flex-none">
                            <a href="{{ route('public.berita.index') }}"
                               @if(!request('desa_id')) aria-current="page" @endif
                               class="min-h-[44px] inline-flex items-center gap-2 px-4 py-2 rounded-lg border text-sm font-semibold whitespace-nowrap transition-colors {{ !request('desa_id') ? 'bg-emerald-800 text-white border-emerald-800' : 'bg-white text-slate-700 border-slate-300 hover:border-emerald-700' }}">
                                <i class="fas fa-landmark text-xs" aria-hidden="true"></i>
                                <span>Kecamatan</span>
                            </a>
                        </li>
                        @foreach($desas as $desa)
                            <li class="flex-none">
                                <a href="{{ route('public.berita.index', ['desa_id' => $desa->id]) }}"
                                   @if(request('desa_id') == $desa->id) aria-current="page" @endif
                                   class="min-h-[44px] inline-flex items-center gap-2 px-4 py-2 rounded-lg border text-sm font-semibold whitespace-nowrap transition-colors {{ request('desa_id') == $desa->id ? 'bg-emerald-800 text-white border-emerald-800' : 'bg-white text-slate-700 border-slate-300 hover:border-emerald-700' }}">
                                    <span>Desa {{ $desa->nama_desa }}</span>
                                    @if(isset($counts[$desa->id]) && $counts[$desa->id] > 0)
                                        <span class="px-1.5 py-0.5 text-[11px] font-bold rounded tabular {{ request('desa_id') == $desa->id ? 'bg-white text-emerald-900' : 'bg-emerald-100 text-emerald-900' }}">
                                            {{ $counts[$desa->id] }}
                                            <span class="sr-only"> berita</span>
                                        </span>
                                    @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </nav>

                @if($berita->count() > 0)
                    @php
                        $highlight = $berita->first();
                        $hlExcerpt = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string) ($highlight->ringkasan ?: $highlight->konten)))) ?? '');
                    @endphp
                    <article class="mb-10 bg-white rounded-xl border border-slate-200 overflow-hidden md:flex flex-row-reverse">
                        <div class="md:w-1/2 overflow-hidden bg-slate-100">
                            <img src="{{ $highlight->thumbnail_url }}"
                                 alt="{{ $highlight->judul }}"
                                 class="w-full h-56 md:h-full object-cover">
                        </div>
                        <div class="md:w-1/2 p-6 sm:p-8 flex flex-col justify-center">
                            <span class="inline-block bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-bold px-2.5 py-1 rounded mb-4 w-fit">
                                {{ $highlight->desa ? 'Desa ' . $highlight->desa->nama_desa : 'Berita Utama' }}
                            </span>
                            <h2 class="text-2xl font-extrabold text-slate-900 mb-3 leading-snug">
                                <a href="{{ $highlight->external_url ?: route('public.berita.show', $highlight->slug) }}"
                                   class="hover:text-emerald-800 hover:underline"
                                   {{ $highlight->external_url ? 'target=_blank rel=noopener' : '' }}>
                                    {{ $highlight->judul }}
                                    @if($highlight->external_url)<span class="sr-only"> (membuka situs eksternal di tab baru)</span>@endif
                                </a>
                            </h2>
                            <p class="text-slate-600 text-sm leading-relaxed mb-5 line-clamp-3">
                                {{ Str::limit($hlExcerpt, 160) }}
                            </p>
                            <div class="flex flex-wrap items-center gap-2 text-xs text-slate-600 tabular">
                                <span class="font-semibold text-slate-900">{{ $highlight->author->nama_lengkap ?? 'Admin' }}</span>
                                <span aria-hidden="true">•</span>
                                <time datetime="{{ optional($highlight->published_at)->toIso8601String() }}">
                                    {{ optional($highlight->published_at)->isoFormat('D MMMM YYYY') }}
                                </time>
                            </div>
                        </div>
                    </article>

                    <section aria-labelledby="latestNewsHeading" class="mb-10">
                        <h2 id="latestNewsHeading" class="text-xl font-bold text-slate-900 mb-5">Kabar Terbaru</h2>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            @foreach($berita->skip(1) as $item)
                                @php
                                    $itemExcerpt = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string) ($item->ringkasan ?: $item->konten)))) ?? '');
                                @endphp
                                <article class="bg-white rounded-xl border border-slate-200 overflow-hidden flex flex-col">
                                    <div class="relative aspect-video bg-slate-100 overflow-hidden">
                                        <img src="{{ $item->thumbnail_url }}"
                                             alt="{{ $item->judul }}"
                                             loading="lazy"
                                             class="w-full h-full object-cover">
                                        <span class="absolute top-3 left-3 bg-slate-900/90 text-white text-[11px] font-bold px-2.5 py-1 rounded">
                                            {{ $item->desa ? 'Desa ' . $item->desa->nama_desa : 'Kecamatan' }}
                                        </span>
                                    </div>
                                    <div class="p-5 flex-1 flex flex-col">
                                        <h3 class="text-base font-bold text-slate-900 mb-2 leading-snug">
                                            <a href="{{ $item->external_url ?: route('public.berita.show', $item->slug) }}"
                                               class="hover:text-emerald-800 hover:underline"
                                               {{ $item->external_url ? 'target=_blank rel=noopener' : '' }}>
                                                {{ $item->judul }}
                                                @if($item->external_url)<span class="sr-only"> (membuka situs eksternal di tab baru)</span>@endif
                                            </a>
                                        </h3>
                                        <p class="text-slate-600 text-sm mb-4 line-clamp-2 flex-1">
                                            {{ Str::limit($itemExcerpt, 110) }}
                                        </p>
                                        <div class="flex items-center justify-between text-xs text-slate-600 pt-3 border-t border-slate-100 tabular">
                                            <span>{{ $item->author->nama_lengkap ?? 'Admin' }}</span>
                                            <span>{{ optional($item->published_at)->diffForHumans() }}</span>
                                        </div>
                                    </div>
                                </article>
                            @endforeach
                        </div>
                    </section>

                    <div class="flex justify-center mt-8">
                        {{ $berita->links() }}
                    </div>
                @else
                    <div class="text-center py-16 bg-white rounded-xl border border-dashed border-slate-300">
                        <h2 class="text-lg font-bold text-slate-900 mb-1">Belum ada berita dipublikasikan</h2>
                        <p class="text-slate-600 text-sm">Silakan cek kembali nanti untuk informasi terbaru.</p>
                    </div>
                @endif
            </div>

            <!-- Sidebar -->
            <aside class="lg:col-span-4 mt-10 lg:mt-0" aria-label="Pencarian dan Berita Populer">
                <div class="sticky-sidebar space-y-6">
                    <section class="bg-white p-6 rounded-xl border border-slate-200">
                        <h2 class="text-base font-bold text-slate-900 mb-3">Cari Berita</h2>
                        <form action="{{ route('public.berita.index') }}" method="GET" class="flex gap-2">
                            <label for="newsSearchInput" class="sr-only">Kata kunci pencarian berita</label>
                            <input type="text" id="newsSearchInput" name="search" value="{{ request('search') }}" placeholder="Cari berita..."
                                class="flex-1 min-w-0 bg-slate-50 border border-slate-300 rounded-lg py-2.5 px-3 text-sm text-slate-900 min-h-[44px]">
                            <button type="submit" aria-label="Cari berita"
                                class="min-w-[44px] min-h-[44px] rounded-lg bg-emerald-800 hover:bg-emerald-900 text-white flex items-center justify-center">
                                <i class="fas fa-search" aria-hidden="true"></i>
                            </button>
                        </form>
                    </section>

                    <section class="bg-white p-6 rounded-xl border border-slate-200">
                        <h2 class="text-base font-bold text-slate-900 mb-4 pb-3 border-b border-slate-100">Terpopuler</h2>
                        <ol class="space-y-4">
                            @foreach($popularBerita as $index => $pop)
                                <li class="flex gap-3 items-start">
                                    <span class="flex-none text-lg font-extrabold text-emerald-800 tabular w-7">0{{ $index + 1 }}</span>
                                    <div class="min-w-0">
                                        <h3 class="text-sm font-semibold text-slate-900 leading-snug">
                                            <a href="{{ route('public.berita.show', $pop->slug) }}" class="hover:text-emerald-800 hover:underline">{{ $pop->judul }}</a>
                                        </h3>
                                        <p class="text-xs text-slate-600 mt-1 tabular">{{ number_format($pop->view_count) }} pembaca</p>
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    </section>

                    @if($banners->count() > 0)
                        @foreach($banners as $banner)
                            <div class="bg-white rounded-xl overflow-hidden border border-slate-200">
                                <a href="{{ $banner->link_url ?: '#' }}" {{ $banner->link_url ? 'target="_blank" rel="noopener noreferrer"' : '' }}>
                                    <img src="{{ asset('storage/' . $banner->image_path) }}"
                                         alt="{{ $banner->title }}"
                                         loading="lazy"
                                         class="w-full h-auto object-cover">
                                </a>
                            </div>
                        @endforeach
                    @endif

                    <section class="bg-slate-900 rounded-xl p-6 text-white">
                        <h2 class="text-base font-bold mb-2">Lacak Layanan</h2>
                        <p class="text-slate-300 text-sm mb-4">Masukkan nomor registrasi untuk cek status dokumen Anda.</p>
                        <form action="{{ route('public.tracking') }}" method="GET" class="space-y-3">
                            <label for="sidebarTicketInput" class="sr-only">Nomor registrasi tiket layanan</label>
                            <input type="text" id="sidebarTicketInput" name="ticket_id" placeholder="Contoh: T-2026-XXXX"
                                class="w-full bg-white/10 border border-slate-500 rounded-lg py-2.5 px-3 text-sm text-white placeholder-slate-300 min-h-[44px]">
                            <button type="submit" class="w-full min-h-[44px] bg-emerald-700 hover:bg-emerald-600 text-white rounded-lg font-semibold text-sm">
                                Cek Status
                            </button>
                        </form>
                    </section>
                </div>
            </aside>
        </div>
    </main>

    <footer class="bg-white border-t border-slate-200 py-8 mt-10">
        <div class="max-w-7xl mx-auto px-4 text-center text-sm text-slate-600">
            <p>&copy; {{ date('Y') }} Pemerintah {{ appProfile()->full_region_name }}.</p>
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

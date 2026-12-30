<!DOCTYPE html>
<html lang="id" data-theme="light">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $berita->judul }} - Warta {{ appProfile()->full_region_name }}</title>
    <meta name="description" content="{{ \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string) ($berita->ringkasan ?: $berita->konten)))) ?? ''), 160) }}">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Newsreader:ital,opsz,wght@0,6..72,500;0,6..72,600;0,6..72,700;1,6..72,400&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Merriweather:ital,wght@0,400;0,700;1,400&display=swap" rel="stylesheet">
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
                <div class="hidden sm:flex items-center rounded-md overflow-hidden" style="border: 1px solid var(--warta-border);" role="group" aria-label="Atur ukuran teks artikel">
                    <button type="button" onclick="changeFontSize(-1)" aria-label="Kecilkan ukuran teks" class="min-w-[36px] min-h-[36px] px-2 text-xs font-bold hover:opacity-80" style="color: var(--warta-ink);">A-</button>
                    <span class="w-px h-5" style="background-color: var(--warta-border);" aria-hidden="true"></span>
                    <button type="button" onclick="changeFontSize(1)" aria-label="Besarkan ukuran teks" class="min-w-[36px] min-h-[36px] px-2 text-xs font-bold hover:opacity-80" style="color: var(--warta-ink);">A+</button>
                </div>
            </div>
            <nav aria-label="Navigasi Warta" class="flex items-center gap-2">
                <a href="{{ route('public.berita.index') }}" class="min-h-[44px] px-3 inline-flex items-center gap-1.5 text-sm font-semibold rounded-md hover:opacity-80" style="color: var(--warta-ink);">
                    <i class="fas fa-newspaper text-xs" aria-hidden="true"></i>
                    <span>Daftar Berita</span>
                </a>
                <a href="/" class="warta-accent-btn min-h-[44px] px-4 inline-flex items-center gap-1.5 text-sm font-semibold">
                    <i class="fas fa-home text-xs" aria-hidden="true"></i>
                    <span class="hidden sm:inline">Beranda</span>
                </a>
            </nav>
        </div>
    </header>

    @php
        $safeHtml = app(\App\Services\HtmlSanitizerService::class)->sanitizeArticle($berita->konten);
        $shareUrl = urlencode(url()->current());
        $shareText = urlencode($berita->judul);
        $plainBody = strip_tags($safeHtml);
        $readMinutes = max(1, (int) ceil(str_word_count($plainBody) / 200));
        $topBanners = $bannerSlots['top'] ?? collect();
        $inFeedBanners = $bannerSlots['in_feed'] ?? collect();
        $sidebarBanners = $bannerSlots['sidebar'] ?? collect();
        $bottomBanners = $bannerSlots['bottom'] ?? collect();
        $belowArticleBanners = $bottomBanners->isNotEmpty() ? $bottomBanners : $inFeedBanners;
    @endphp

    @if($topBanners->isNotEmpty())
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6">
            @include('public.berita.partials.banner-slot', [
                'slotKey' => 'top',
                'slotBanners' => $topBanners,
                'label' => 'Ruang Publikasi Utama',
            ])
        </div>
    @endif

    <main id="main-content" tabindex="-1" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 lg:py-10 pb-24 lg:pb-16 text-size-base">
        <div class="lg:grid lg:grid-cols-12 lg:gap-10">
            <!-- Main Article Column -->
            <div class="lg:col-span-8 min-w-0">
                <nav class="mb-5 text-sm warta-muted" aria-label="Breadcrumb">
                    <ol class="flex flex-wrap items-center gap-2">
                        <li><a href="/" class="hover:underline" style="color: var(--warta-ink-muted);">Beranda</a></li>
                        <li aria-hidden="true"><i class="fas fa-chevron-right text-[10px]"></i></li>
                        <li><a href="{{ route('public.berita.index') }}" class="hover:underline" style="color: var(--warta-ink-muted);">Berita</a></li>
                        <li aria-hidden="true"><i class="fas fa-chevron-right text-[10px]"></i></li>
                        <li aria-current="page" class="font-semibold truncate max-w-[260px]" style="color: var(--warta-ink);">{{ $berita->judul }}</li>
                    </ol>
                </nav>

                <article class="warta-panel overflow-hidden">
                    <div class="p-6 sm:p-8 lg:p-10 border-b warta-rule">
                        <div class="flex flex-wrap items-center gap-2 mb-4">
                            <span class="warta-badge-accent px-2.5 py-1">
                                {{ $berita->kategori ?: 'Umum' }}
                            </span>
                            @if($berita->desa)
                                <span class="text-xs font-semibold px-2.5 py-1 rounded border warta-rule warta-muted">
                                    Desa {{ $berita->desa->nama_desa }}
                                </span>
                            @endif
                        </div>
                        <h1 class="warta-display-tight text-2xl sm:text-3xl lg:text-[2.35rem] font-semibold mb-5" style="color: var(--warta-ink);">
                            {{ $berita->judul }}
                        </h1>
                        <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm warta-muted tabular">
                            <span class="font-semibold" style="color: var(--warta-ink);">{{ $berita->author->nama_lengkap ?? 'Redaksi Kecamatan' }}</span>
                            <span aria-hidden="true">•</span>
                            <time datetime="{{ optional($berita->published_at)->toIso8601String() }}">
                                {{ optional($berita->published_at)->locale('id')->isoFormat('dddd, D MMMM YYYY') }}
                            </time>
                            <span aria-hidden="true">•</span>
                            <span>{{ $readMinutes }} menit baca</span>
                            <span aria-hidden="true">•</span>
                            <span>{{ number_format($berita->view_count, 0, ',', '.') }} pembaca</span>
                        </div>
                    </div>

                    @if($berita->thumbnail_url)
                        <figure class="bg-slate-100 border-b warta-rule">
                            <img src="{{ $berita->thumbnail_url }}"
                                 alt="{{ $berita->judul }}"
                                 class="w-full h-auto object-cover max-h-[520px]">
                        </figure>
                    @endif

                    @php
                        $ytEmbed = \App\Helpers\YoutubeHelper::embedUrl($berita->youtube_url);
                        $ytShorts = \App\Helpers\YoutubeHelper::isShorts($berita->youtube_url);
                    @endphp
                    @if($ytEmbed)
                        <div class="px-6 sm:px-8 lg:px-10 pt-6">
                            <div class="{{ $ytShorts ? 'max-w-xs mx-auto aspect-[9/16]' : 'w-full aspect-video' }} rounded-lg overflow-hidden border warta-rule bg-slate-900">
                                <iframe src="{{ $ytEmbed }}"
                                    title="Video {{ $berita->judul }}"
                                    class="w-full h-full"
                                    loading="lazy"
                                    referrerpolicy="strict-origin-when-cross-origin"
                                    allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                                    allowfullscreen></iframe>
                            </div>
                        </div>
                    @endif

                    <div class="p-6 sm:p-8 lg:p-10 article-content">
                        {!! $safeHtml !!}
                    </div>

                    <!-- Share Section -->
                    <div class="px-6 sm:px-8 lg:px-10 py-5 border-t warta-rule flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4" style="background-color: var(--warta-surface-subtle);">
                        <p class="text-sm warta-muted">
                            Diterbitkan oleh <strong style="color: var(--warta-ink);">{{ $berita->author->nama_lengkap ?? 'Redaksi Kecamatan' }}</strong>
                        </p>
                        <div class="flex items-center gap-2" role="group" aria-label="Bagikan berita ini">
                            <span class="text-xs font-bold warta-muted uppercase tracking-wider mr-1">Bagikan:</span>
                            <a href="https://www.facebook.com/sharer/sharer.php?u={{ $shareUrl }}"
                               target="_blank" rel="noopener noreferrer"
                               aria-label="Bagikan berita ke Facebook (tab baru)"
                               class="w-11 h-11 rounded-md border warta-rule flex items-center justify-center hover:opacity-80"
                               style="background-color: var(--warta-surface); color: var(--warta-ink);">
                                <i class="fab fa-facebook-f" aria-hidden="true"></i>
                            </a>
                            <a href="https://wa.me/?text={{ $shareText }}%20{{ $shareUrl }}"
                               target="_blank" rel="noopener noreferrer"
                               aria-label="Bagikan berita ke WhatsApp (tab baru)"
                               class="w-11 h-11 rounded-md border warta-rule flex items-center justify-center hover:opacity-80"
                               style="background-color: var(--warta-surface); color: var(--warta-ink);">
                                <i class="fab fa-whatsapp" aria-hidden="true"></i>
                            </a>
                            <a href="https://twitter.com/intent/tweet?text={{ $shareText }}&url={{ $shareUrl }}"
                               target="_blank" rel="noopener noreferrer"
                               aria-label="Bagikan berita ke X / Twitter (tab baru)"
                               class="w-11 h-11 rounded-md border warta-rule flex items-center justify-center hover:opacity-80"
                               style="background-color: var(--warta-surface); color: var(--warta-ink);">
                                <i class="fab fa-x-twitter" aria-hidden="true"></i>
                            </a>
                        </div>
                    </div>
                </article>

                <div class="mt-8">
                    @include('public.berita.partials.banner-slot', [
                        'slotKey' => 'bottom',
                        'slotBanners' => $belowArticleBanners,
                        'label' => 'Ruang Publikasi Bawah Artikel',
                        'placeholderTitle' => 'Slot Banner Bawah Artikel',
                        'placeholderDesc' => 'Tampil setelah artikel selesai dibaca untuk pengumuman atau promosi lokal.',
                        'placeholderSpec' => '1200×300 px · Rasio 4:1',
                    ])
                </div>
            </div>

            <!-- Sidebar -->
            <aside class="lg:col-span-4 mt-10 lg:mt-0" aria-label="Informasi Tambahan">
                <div class="sticky-sidebar space-y-6">
                    <section class="warta-panel p-5 sm:p-6">
                        <h2 class="warta-display text-lg font-semibold mb-3" style="color: var(--warta-ink);">Cari Berita</h2>
                        <form action="{{ route('public.berita.index') }}" method="GET" class="flex gap-2">
                            <label for="detailSearchInput" class="sr-only">Kata kunci pencarian berita</label>
                            <input type="text" id="detailSearchInput" name="search" placeholder="Contoh: UMKM, Desa..."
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
                            <h2 class="warta-display text-lg font-semibold mb-4 pb-3 border-b warta-rule" style="color: var(--warta-ink);">Berita Populer</h2>
                            <ol>
                                @foreach($popularBerita as $index => $pop)
                                    <li class="flex gap-3.5 items-start py-3.5 first:pt-0 last:pb-0 border-b last:border-b-0 warta-rule">
                                        <span class="flex-none text-lg font-extrabold tabular w-7 leading-none pt-0.5" style="color: var(--warta-accent);">{{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}</span>
                                        <div class="min-w-0">
                                            <h3 class="text-sm font-semibold leading-snug">
                                                <a href="{{ route('public.berita.show', $pop->slug) }}" class="warta-card-title hover:underline">{{ $pop->judul }}</a>
                                            </h3>
                                            <p class="text-xs warta-muted mt-1 tabular">{{ number_format($pop->view_count, 0, ',', '.') }} penayangan</p>
                                        </div>
                                    </li>
                                @endforeach
                            </ol>
                        </section>
                    @endif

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
                        <h2 class="warta-display text-xl font-semibold mb-2 text-white">Kembali ke Layanan</h2>
                        <p class="text-slate-300 text-sm leading-relaxed mb-4">Lihat seluruh layanan administrasi publik {{ appProfile()->full_region_name }}.</p>
                        <a href="/" class="w-full min-h-[44px] inline-flex items-center justify-center bg-emerald-700 hover:bg-emerald-600 text-white rounded-md font-semibold text-sm transition-colors">
                            Ke Beranda Utama
                        </a>
                    </section>
                </div>
            </aside>
        </div>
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
                window.a11yAnnounce('Ukuran teks artikel diubah.');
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
        });
    </script>

    @include('layouts.partials.public.accessibility-panel')
</body>

</html>

<!DOCTYPE html>
<html lang="id" data-theme="light">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $berita->judul }} - Warta {{ appProfile()->full_region_name }}</title>
    <meta name="description" content="{{ trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string) ($berita->ringkasan ?: $berita->konten)))) ?? '') }}">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Merriweather:ital,wght@0,400;0,700;1,400&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="{{ asset('css/public-berita.css') }}">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        .text-size-sm { font-size: 0.9375rem; }
        .text-size-base { font-size: 1.0625rem; }
        .text-size-lg { font-size: 1.1875rem; }
        .text-size-xl { font-size: 1.3125rem; }

        .article-content {
            font-family: 'Merriweather', Georgia, serif;
            color: #1e293b;
            line-height: 1.85;
        }
        .article-content p { margin-bottom: 1.4em; }
        .article-content h2 {
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 1.4rem;
            font-weight: 800;
            margin: 2rem 0 0.75rem;
            color: #0f172a;
        }
        .article-content h3 {
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 1.15rem;
            font-weight: 700;
            margin: 1.5rem 0 0.6rem;
            color: #1e293b;
        }
        .article-content ul { list-style: disc; padding-left: 1.5rem; margin-bottom: 1.4em; }
        .article-content ol { list-style: decimal; padding-left: 1.5rem; margin-bottom: 1.4em; }
        .article-content blockquote {
            border-left: 3px solid #047857;
            padding: 0.5rem 1rem;
            background: #f8fafc;
            font-style: italic;
            color: #334155;
            margin: 1.5rem 0;
        }
        .article-content a { color: #047857; text-decoration: underline; text-underline-offset: 2px; }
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
                <a href="{{ route('public.berita.index') }}" class="flex items-baseline gap-1.5 text-slate-900 font-extrabold text-lg tracking-tight shrink-0">
                    <span class="text-emerald-800">WARTA</span>
                    <span class="text-slate-600 font-semibold text-sm hidden sm:inline">{{ strtoupper(appProfile()->region_name) }}</span>
                </a>
                <div class="hidden sm:flex items-center border border-slate-200 rounded-lg overflow-hidden ml-2" role="group" aria-label="Atur ukuran teks artikel">
                    <button type="button" onclick="changeFontSize(-1)" aria-label="Kecilkan ukuran teks" class="min-w-[36px] min-h-[36px] px-2 text-xs font-bold text-slate-700 hover:bg-slate-100">A-</button>
                    <span class="w-px h-5 bg-slate-200" aria-hidden="true"></span>
                    <button type="button" onclick="changeFontSize(1)" aria-label="Besarkan ukuran teks" class="min-w-[36px] min-h-[36px] px-2 text-xs font-bold text-slate-700 hover:bg-slate-100">A+</button>
                </div>
            </div>
            <nav aria-label="Navigasi Warta" class="flex items-center gap-2">
                <a href="{{ route('public.berita.index') }}" class="min-h-[44px] px-3 inline-flex items-center gap-1.5 text-sm font-semibold text-slate-700 hover:text-emerald-800 rounded-lg hover:bg-slate-100">
                    <i class="fas fa-newspaper text-xs" aria-hidden="true"></i>
                    <span>Daftar Berita</span>
                </a>
                <a href="/" class="min-h-[44px] px-3 inline-flex items-center gap-1.5 text-sm font-semibold text-white bg-emerald-800 hover:bg-emerald-900 rounded-lg">
                    <i class="fas fa-home text-xs" aria-hidden="true"></i>
                    <span class="hidden sm:inline">Beranda</span>
                </a>
            </nav>
        </div>
    </header>

    @php
        $rawContent = (string) ($berita->konten ?? '');
        // Jika konten berisi tag HTML (mis. hasil AI), sanitasi allowlist aman lalu render HTML asli agar screen reader mengenali paragraf <p>.
        $hasHtmlTags = (bool) preg_match('/<\s*(p|br|ul|ol|li|h[2-4]|strong|b|em|i|blockquote)\b/i', $rawContent);
        if ($hasHtmlTags) {
            $safeHtml = preg_replace('/<(script|style|iframe|object|embed)[^>]*>.*?<\/\1>/is', '', $rawContent) ?? '';
            $safeHtml = strip_tags($safeHtml, '<p><br><strong><b><em><i><ul><ol><li><h2><h3><h4><blockquote>');
            $safeHtml = preg_replace('/\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $safeHtml) ?? $safeHtml;
            $safeHtml = preg_replace('/javascript\s*:/i', '', $safeHtml) ?? $safeHtml;
        } else {
            $safeHtml = nl2br(e($rawContent));
        }
        $shareUrl = urlencode(url()->current());
        $shareText = urlencode($berita->judul);
        $plainBody = strip_tags($safeHtml);
        $readMinutes = max(1, (int) ceil(str_word_count($plainBody) / 200));
    @endphp

    <main id="main-content" tabindex="-1" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 lg:py-12 pb-24 lg:pb-16 text-size-base">
        <div class="lg:grid lg:grid-cols-12 lg:gap-10">
            <!-- Main Article Column -->
            <div class="lg:col-span-8">
                <nav class="mb-6 text-sm text-slate-600" aria-label="Breadcrumb">
                    <ol class="flex flex-wrap items-center gap-2">
                        <li><a href="/" class="hover:text-emerald-800 hover:underline">Beranda</a></li>
                        <li aria-hidden="true"><i class="fas fa-chevron-right text-[10px] text-slate-400"></i></li>
                        <li><a href="{{ route('public.berita.index') }}" class="hover:text-emerald-800 hover:underline">Berita</a></li>
                        <li aria-hidden="true"><i class="fas fa-chevron-right text-[10px] text-slate-400"></i></li>
                        <li aria-current="page" class="text-slate-900 font-semibold truncate max-w-[260px]">{{ $berita->judul }}</li>
                    </ol>
                </nav>

                <article class="bg-white border border-slate-200 rounded-xl overflow-hidden">
                    <div class="p-6 sm:p-8 lg:p-10 border-b border-slate-100">
                        <div class="mb-4">
                            <span class="inline-block bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-bold px-3 py-1 rounded-md">
                                {{ $berita->kategori ?: 'Umum' }}
                            </span>
                        </div>
                        <h1 class="text-2xl sm:text-3xl lg:text-4xl font-extrabold text-slate-900 leading-tight mb-5">
                            {{ $berita->judul }}
                        </h1>
                        <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-slate-600 tabular">
                            <span class="font-semibold text-slate-900">{{ $berita->author->nama_lengkap ?? 'Admin Kecamatan' }}</span>
                            <span aria-hidden="true">•</span>
                            <time datetime="{{ optional($berita->published_at)->toIso8601String() }}">
                                {{ optional($berita->published_at)->isoFormat('dddd, D MMMM YYYY') }}
                            </time>
                            <span aria-hidden="true">•</span>
                            <span>{{ $readMinutes }} menit baca</span>
                        </div>
                    </div>

                    @if($berita->thumbnail_url)
                    <figure class="bg-slate-100 border-b border-slate-100">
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
                        <div class="{{ $ytShorts ? 'max-w-xs mx-auto aspect-[9/16]' : 'w-full aspect-video' }} rounded-xl overflow-hidden shadow-sm border border-slate-200 bg-slate-900">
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
                    <div class="px-6 sm:px-8 lg:px-10 py-6 border-t border-slate-200 bg-slate-50 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
                        <p class="text-sm text-slate-700">
                            Diterbitkan oleh <strong>{{ $berita->author->nama_lengkap ?? 'Admin Kecamatan' }}</strong>
                        </p>
                        <div class="flex items-center gap-2" role="group" aria-label="Bagikan berita ini">
                            <span class="text-xs font-bold text-slate-600 uppercase tracking-wider mr-1">Bagikan:</span>
                            <a href="https://www.facebook.com/sharer/sharer.php?u={{ $shareUrl }}"
                               target="_blank" rel="noopener noreferrer"
                               aria-label="Bagikan berita ke Facebook (tab baru)"
                               class="w-11 h-11 rounded-lg bg-white border border-slate-300 text-slate-700 flex items-center justify-center hover:border-emerald-700 hover:text-emerald-800">
                                <i class="fab fa-facebook-f" aria-hidden="true"></i>
                            </a>
                            <a href="https://wa.me/?text={{ $shareText }}%20{{ $shareUrl }}"
                               target="_blank" rel="noopener noreferrer"
                               aria-label="Bagikan berita ke WhatsApp (tab baru)"
                               class="w-11 h-11 rounded-lg bg-white border border-slate-300 text-slate-700 flex items-center justify-center hover:border-emerald-700 hover:text-emerald-800">
                                <i class="fab fa-whatsapp" aria-hidden="true"></i>
                            </a>
                            <a href="https://twitter.com/intent/tweet?text={{ $shareText }}&url={{ $shareUrl }}"
                               target="_blank" rel="noopener noreferrer"
                               aria-label="Bagikan berita ke X / Twitter (tab baru)"
                               class="w-11 h-11 rounded-lg bg-white border border-slate-300 text-slate-700 flex items-center justify-center hover:border-emerald-700 hover:text-emerald-800">
                                <i class="fab fa-x-twitter" aria-hidden="true"></i>
                            </a>
                        </div>
                    </div>
                </article>
            </div>

            <!-- Sidebar -->
            <aside class="lg:col-span-4 mt-10 lg:mt-0" aria-label="Informasi Tambahan">
                <div class="sticky-sidebar space-y-6">
                    <section class="bg-white p-6 rounded-xl border border-slate-200">
                        <h2 class="text-base font-bold text-slate-900 mb-3">Cari Berita</h2>
                        <form action="{{ route('public.berita.index') }}" method="GET" class="flex gap-2">
                            <label for="detailSearchInput" class="sr-only">Kata kunci pencarian berita</label>
                            <input type="text" id="detailSearchInput" name="search" placeholder="Contoh: UMKM, Desa..."
                                class="flex-1 min-w-0 bg-slate-50 border border-slate-300 rounded-lg py-2.5 px-3 text-sm text-slate-900 min-h-[44px]">
                            <button type="submit" aria-label="Cari berita"
                                class="min-w-[44px] min-h-[44px] rounded-lg bg-emerald-800 hover:bg-emerald-900 text-white flex items-center justify-center">
                                <i class="fas fa-search" aria-hidden="true"></i>
                            </button>
                        </form>
                    </section>

                    <section class="bg-white p-6 rounded-xl border border-slate-200">
                        <h2 class="text-base font-bold text-slate-900 mb-4 pb-3 border-b border-slate-100">
                            Berita Populer
                        </h2>
                        <ol class="space-y-4">
                            @foreach($popularBerita as $index => $pop)
                                <li class="flex gap-3 items-start">
                                    <span class="flex-none text-lg font-extrabold text-emerald-800 tabular w-7">0{{ $index + 1 }}</span>
                                    <div class="min-w-0">
                                        <h3 class="text-sm font-semibold text-slate-900 leading-snug">
                                            <a href="{{ route('public.berita.show', $pop->slug) }}" class="hover:text-emerald-800 hover:underline">
                                                {{ $pop->judul }}
                                            </a>
                                        </h3>
                                        <p class="text-xs text-slate-600 mt-1 tabular">
                                            {{ number_format($pop->view_count) }} penayangan
                                        </p>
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
                        <h2 class="text-base font-bold mb-2">Kembali ke Layanan</h2>
                        <p class="text-slate-300 text-sm mb-4">Lihat seluruh layanan administrasi publik Kecamatan {{ appProfile()->region_name }}.</p>
                        <a href="/" class="w-full min-h-[44px] inline-flex items-center justify-center bg-emerald-700 hover:bg-emerald-600 text-white rounded-lg font-semibold text-sm">
                            Ke Beranda Utama
                        </a>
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

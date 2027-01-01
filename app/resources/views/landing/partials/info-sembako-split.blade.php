@php
    $monitor = $sembakoMonitor ?? ['enabled' => false, 'has_data' => false];
    $tabs = $monitor['tabs'] ?? [];
    $hasSembako = (bool) (($monitor['enabled'] ?? false) && ($monitor['has_data'] ?? false) && !empty($tabs));
    $defaultTabKey = $hasSembako ? ($monitor['default_tab'] ?? array_key_first($tabs)) : null;

    $priorityRank = static function ($item): int {
        $p = strtolower(trim((string) ($item->priority ?? 'normal')));
        if ($p === 'urgent') {
            return 30;
        }
        if ($p === 'important' || $p === 'high') {
            return 20;
        }
        if (is_numeric($p)) {
            return (int) $p;
        }

        return 10;
    };

    $allAnnouncements = collect($publicAnnouncements ?? [])
        ->merge(collect($serviceAnnouncements ?? []))
        ->unique('id')
        ->sortByDesc(fn ($item) => sprintf('%05d-%010d', $priorityRank($item), (int) ($item->created_at?->timestamp ?? 0)))
        ->values();

    $topAnnouncement = $allAnnouncements->first();
    $totalAnnouncements = $allAnnouncements->count();
    $hasFullSembakoSection = (bool) (appProfile()->is_menu_umkm_active ?? true);
    $rawSourceUrl = trim((string) ($monitor['source_url'] ?? ''));
    $safeSourceUrl = preg_match('#^https?://#i', $rawSourceUrl) === 1 ? $rawSourceUrl : '';
@endphp

<div id="pengumuman" class="container mx-auto px-4 sm:px-6 relative z-10 mt-6 sm:mt-10 mb-8 sm:mb-12">
    <section aria-label="Informasi Terkini dan Pantauan Harga Bahan Pokok"
        class="bg-white rounded-3xl sm:rounded-[2rem] shadow-[0_16px_40px_rgba(15,23,42,0.06)] border border-slate-200/80 overflow-hidden">

        <div class="grid grid-cols-1 lg:grid-cols-12 divide-y lg:divide-y-0 lg:divide-x divide-slate-200/80">

            {{-- PANEL KIRI: 1 INFO LIVE (5 Kolom saat split, 12 Kolom jika sembako kosong/nonaktif) --}}
            <div class="{{ $hasSembako ? 'lg:col-span-5' : 'lg:col-span-12' }} p-4 sm:p-7 flex flex-col justify-between bg-white">
                <div>
                    {{-- Header Info Hari Ini --}}
                    <div class="flex items-center justify-between gap-2.5 mb-3.5 sm:mb-5">
                        <div class="flex items-center gap-3">
                            <div class="w-9 h-9 sm:w-11 sm:h-11 bg-amber-100 text-amber-600 rounded-xl sm:rounded-2xl flex items-center justify-center shrink-0 border border-amber-200/60">
                                <i class="fas fa-bolt text-base sm:text-lg" aria-hidden="true"></i>
                            </div>
                            <div>
                                <h2 class="text-base sm:text-xl font-black text-slate-900 leading-tight">Info Hari Ini</h2>
                                <p class="text-[10px] sm:text-[11px] font-bold text-slate-400 uppercase tracking-wider mt-0.5">
                                    Update Terkini Kecamatan
                                </p>
                            </div>
                        </div>

                        @if($totalAnnouncements > 1)
                            <button type="button"
                                onclick="document.getElementById('allAnnouncementsModal')?.showModal()"
                                class="inline-flex items-center gap-1.5 text-xs font-bold text-teal-700 hover:text-teal-900 shrink-0 py-1.5 px-2.5 rounded-lg hover:bg-teal-50 transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-teal-700"
                                style="font-variant-numeric: tabular-nums;">
                                <span>Semua Info ({{ $totalAnnouncements }})</span>
                                <i class="fas fa-chevron-right text-[10px]" aria-hidden="true"></i>
                            </button>
                        @else
                            <a href="#berita"
                                class="inline-flex items-center gap-1.5 text-xs font-bold text-teal-700 hover:text-teal-900 shrink-0 py-1.5 px-2.5 rounded-lg hover:bg-teal-50 transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-teal-700">
                                <span>Semua Info</span>
                                <i class="fas fa-chevron-right text-[10px]" aria-hidden="true"></i>
                            </a>
                        @endif
                    </div>

                    {{-- 1 Kartu Info Live Utama --}}
                    @if($topAnnouncement)
                        @php
                            $isImportant = in_array(strtolower((string) ($topAnnouncement->priority ?? '')), ['important', 'urgent'], true)
                                || (is_numeric($topAnnouncement->priority ?? null) && (int) $topAnnouncement->priority >= 5);
                            $isServiceInfo = ($topAnnouncement->target_type ?? '') === 'service';
                            $badgeLabel = $isImportant ? 'Penting' : ($isServiceInfo ? 'Layanan' : 'Info');
                            $badgeClasses = $isImportant
                                ? 'bg-amber-100 text-amber-800 border-amber-200'
                                : 'bg-teal-50 text-teal-800 border-teal-200';
                            $displayTitle = trim((string) ($topAnnouncement->title ?? '')) !== ''
                                ? $topAnnouncement->title
                                : 'Agenda Kecamatan';
                        @endphp
                        <article class="bg-slate-50 hover:bg-white p-3.5 sm:p-5 rounded-2xl border border-slate-200/80 hover:border-teal-300 transition-colors">
                            <div class="flex items-center justify-between gap-2 mb-2">
                                <span class="{{ $badgeClasses }} border text-[10px] sm:text-[11px] font-extrabold px-2 py-0.5 rounded-md uppercase tracking-wide">
                                    {{ $badgeLabel }}
                                </span>
                                @if($topAnnouncement->created_at)
                                    <span class="text-[11px] sm:text-xs text-slate-400 font-semibold" style="font-variant-numeric: tabular-nums;">
                                        {{ $topAnnouncement->created_at->diffForHumans() }}
                                    </span>
                                @endif
                            </div>

                            <h3 class="text-sm sm:text-base font-bold text-slate-900 mb-1.5 leading-snug">
                                {{ $displayTitle }}
                            </h3>

                            <p class="text-xs text-slate-600 leading-relaxed mb-3.5 sm:mb-5 line-clamp-3 sm:line-clamp-none">
                                {{ Str::limit($topAnnouncement->content, 240) }}
                            </p>

                            <div class="pt-2.5 sm:pt-3 border-t border-slate-200/70 flex flex-wrap items-center justify-between gap-2">
                                <button type="button"
                                    data-bot-query="{{ $topAnnouncement->content }}"
                                    onclick="if (typeof openBotWithQuery === 'function') { openBotWithQuery(this.dataset.botQuery); }"
                                    class="text-xs font-bold text-teal-700 hover:text-teal-900 inline-flex items-center gap-1.5 focus-visible:outline focus-visible:outline-2 focus-visible:outline-teal-700 rounded">
                                    <span>Pelajari Selengkapnya</span>
                                    <i class="fas fa-chevron-right text-[9px]" aria-hidden="true"></i>
                                </button>
                                <span class="hidden sm:inline text-[11px] text-slate-400 font-medium">Klik untuk tanya via Asisten</span>
                            </div>
                        </article>
                    @else
                        <div class="bg-slate-50/80 border border-slate-200/70 rounded-2xl p-6 text-center">
                            <p class="text-xs font-semibold text-slate-500">
                                Belum ada pengumuman khusus hari ini.
                            </p>
                            <p class="text-[11px] text-slate-400 mt-1">
                                Seluruh layanan tatap muka maupun daring berjalan normal sesuai jam kerja.
                            </p>
                        </div>
                    @endif
                </div>

                {{-- Footer Bantuan Cepat Info --}}
                <div class="mt-3.5 sm:mt-5 pt-3 sm:pt-4 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2 text-[11px] sm:text-xs text-slate-500">
                    <span>Ada kendala terkait layanan di atas?</span>
                    <button type="button"
                        onclick="if (typeof openBotWithQuery === 'function') { openBotWithQuery('Saya ingin bertanya mengenai informasi layanan kecamatan hari ini'); }"
                        class="inline-flex items-center gap-1.5 font-bold text-teal-700 hover:text-teal-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-teal-700 rounded">
                        <span>Tanya Petugas / AI</span>
                        <span aria-hidden="true">&rarr;</span>
                    </button>
                </div>
            </div>

            {{-- PANEL KANAN: RINGKASAN HARGA BAHAN POKOK 2 KOLOM (7 Kolom) --}}
            @if($hasSembako)
                <div class="lg:col-span-7 p-4 sm:p-7 bg-slate-50/60 flex flex-col justify-between">
                    <div>
                        {{-- Header Panel Sembako --}}
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 sm:gap-3 mb-3.5 sm:mb-5">
                            <div class="flex items-start sm:items-center gap-3">
                                <div class="w-9 h-9 sm:w-11 sm:h-11 bg-teal-50 text-teal-700 rounded-xl sm:rounded-2xl flex items-center justify-center shrink-0 border border-teal-200/80">
                                    <i class="fas fa-scale-balanced text-base sm:text-lg" aria-hidden="true"></i>
                                </div>
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-1.5 sm:gap-2">
                                        <h2 class="text-base sm:text-xl font-black text-slate-900 leading-tight">
                                            Harga Bahan Pokok
                                        </h2>
                                        <span class="inline-flex items-center gap-1 text-[10px] sm:text-[11px] font-semibold {{ ($monitor['is_fresh'] ?? true) ? 'text-emerald-800 bg-emerald-50 border-emerald-200' : 'text-amber-800 bg-amber-50 border-amber-200' }} border px-1.5 sm:px-2 py-0.5 rounded-md">
                                            <span class="w-1.5 h-1.5 rounded-full {{ ($monitor['is_fresh'] ?? true) ? 'bg-emerald-600' : 'bg-amber-600' }}"></span>
                                            {{ $monitor['freshness_label'] ?? 'Update Terkini' }}
                                        </span>
                                    </div>
                                    <p class="text-[11px] sm:text-xs text-slate-500 mt-0.5" style="font-variant-numeric: tabular-nums;">
                                        Pantauan
                                        <strong id="top-sembako-active-label" class="font-semibold text-slate-700">
                                            {{ $tabs[$defaultTabKey]['label'] ?? ($monitor['area_name'] ?? '') }}
                                        </strong>
                                        @if(!empty($monitor['effective_date_label']))
                                            <span class="mx-1 text-slate-300" aria-hidden="true">&middot;</span>
                                            <span>{{ $monitor['effective_date_label'] }}</span>
                                        @endif
                                    </p>
                                </div>
                            </div>

                            {{-- Switcher Pasar Ringkas (Bila tersedia > 1 titik pantau) --}}
                            @if(count($tabs) > 1)
                                <div role="tablist" aria-label="Pilih cakupan pasar ringkasan" class="inline-flex flex-wrap bg-slate-200/75 p-0.5 sm:p-1 rounded-xl gap-1 self-start sm:self-center shrink-0">
                                    @foreach($tabs as $tKey => $tab)
                                        @php $isActiveTab = ($tKey === $defaultTabKey); @endphp
                                        <button type="button"
                                            role="tab"
                                            id="top-sembako-tab-btn-{{ $tKey }}"
                                            aria-selected="{{ $isActiveTab ? 'true' : 'false' }}"
                                            aria-controls="top-sembako-tab-panel-{{ $tKey }}"
                                            data-top-sembako-tab="{{ $tKey }}"
                                            data-top-sembako-label="{{ $tab['label'] }}"
                                            onclick="window.switchTopSembakoTab(this.dataset.topSembakoTab)"
                                            class="js-top-sembako-tab-btn px-2.5 sm:px-3 py-1 sm:py-1.5 rounded-lg text-[11px] sm:text-xs font-bold transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-700 {{ $isActiveTab ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900' }}">
                                            {{ $tab['label'] }}
                                        </button>
                                    @endforeach
                                </div>
                            @endif
                        </div>

                        {{-- Panel Per Titik Pantau (Gaya 2 Kolom x 3 Baris = 6 Komoditas Utama) --}}
                        @foreach($tabs as $tKey => $tab)
                            @php
                                $isActiveTab = ($tKey === $defaultTabKey);
                                $previewItems = array_slice($tab['featured'] ?? [], 0, 6);
                                $shownCount = count($previewItems);
                                $totalCount = (int) ($tab['total_count'] ?? $shownCount);
                                $upCount = (int) ($tab['up_count'] ?? 0);
                                $downCount = (int) ($tab['down_count'] ?? 0);
                                $flatCount = max(0, $totalCount - $upCount - $downCount);
                            @endphp
                            <div id="top-sembako-tab-panel-{{ $tKey }}"
                                role="tabpanel"
                                aria-labelledby="top-sembako-tab-btn-{{ $tKey }}"
                                data-top-sembako-panel="{{ $tKey }}"
                                data-top-sembako-total="{{ $totalCount }}"
                                class="js-top-sembako-tab-panel {{ $isActiveTab ? '' : 'hidden' }}"
                                style="font-variant-numeric: tabular-nums;">

                                {{-- Sub-bar Ringkasan Tren --}}
                                <div class="mb-3 sm:mb-4 px-3 py-1.5 sm:px-3.5 sm:py-2 rounded-xl bg-white border border-slate-200/80 flex flex-wrap items-center justify-between gap-1.5 sm:gap-2 text-[11px] sm:text-xs">
                                    <span class="text-slate-600 font-medium">
                                        Menampilkan <strong class="text-slate-800">{{ $shownCount }} dari {{ $totalCount }}</strong> komoditas
                                    </span>
                                    <div class="flex items-center gap-2.5 sm:gap-3 font-semibold">
                                        <span class="text-rose-700 inline-flex items-center gap-0.5" title="Jumlah komoditas naik">
                                            <span aria-hidden="true">&uarr;</span> Naik: {{ $upCount }}
                                        </span>
                                        <span class="text-emerald-700 inline-flex items-center gap-0.5" title="Jumlah komoditas turun">
                                            <span aria-hidden="true">&darr;</span> Turun: {{ $downCount }}
                                        </span>
                                        <span class="text-slate-500" title="Jumlah komoditas stabil">
                                            Tetap: {{ $flatCount }}
                                        </span>
                                    </div>
                                </div>

                                {{-- Grid 2 Kolom (Tetap 2 Kolom di Mobile & Desktop agar ringkas, 3 Baris x 2 = 6 Komoditas) --}}
                                <div class="grid grid-cols-2 gap-2 sm:gap-3">
                                    @foreach($previewItems as $item)
                                        @php
                                            $trend = $item['trend'] ?? 'flat';
                                            $diff = (int) ($item['change_amount'] ?? 0);
                                        @endphp
                                        <div class="min-w-0 bg-white p-2.5 sm:p-3.5 rounded-xl border border-slate-200/80 hover:border-teal-300 transition-colors flex flex-col sm:flex-row sm:items-center justify-between gap-1.5 sm:gap-3">
                                            <div class="min-w-0">
                                                <div class="flex items-center gap-1">
                                                    <span class="text-xs sm:text-sm font-bold text-slate-900 truncate" title="{{ $item['name'] }}">
                                                        {{ $item['name'] }}
                                                    </span>
                                                    @if(!empty($item['is_area_fallback']))
                                                        <span class="text-[9px] sm:text-[10px] font-medium text-slate-500 bg-slate-100 border border-slate-200 px-1 py-0.5 rounded shrink-0" title="Menggunakan rata-rata wilayah">
                                                            Kab.
                                                        </span>
                                                    @endif
                                                </div>
                                                <div class="text-[10px] sm:text-xs text-slate-500 font-medium leading-tight mt-0.5">
                                                    per {{ $item['unit'] }}
                                                </div>
                                            </div>

                                            <div class="flex flex-wrap items-center justify-between sm:block sm:text-right shrink-0 gap-x-1.5 gap-y-1 pt-1 sm:pt-0 border-t sm:border-t-0 border-slate-100">
                                                <div class="text-xs sm:text-sm font-extrabold text-slate-900 sm:mb-1 whitespace-nowrap">
                                                    Rp {{ number_format((int) $item['price_today'], 0, ',', '.') }}
                                                </div>
                                                @if($trend === 'up' && $diff > 0)
                                                    <span class="inline-flex items-center gap-0.5 text-[10px] sm:text-[11px] font-bold text-rose-800 bg-rose-50 border border-rose-200 px-1.5 sm:px-2 py-0.5 rounded-md whitespace-nowrap">
                                                        <span aria-hidden="true">&uarr;</span> +{{ number_format($diff, 0, ',', '.') }}
                                                    </span>
                                                @elseif($trend === 'down' && $diff < 0)
                                                    <span class="inline-flex items-center gap-0.5 text-[10px] sm:text-[11px] font-bold text-emerald-800 bg-emerald-50 border border-emerald-200 px-1.5 sm:px-2 py-0.5 rounded-md whitespace-nowrap">
                                                        <span aria-hidden="true">&darr;</span> -{{ number_format(abs($diff), 0, ',', '.') }}
                                                    </span>
                                                @else
                                                    <span class="inline-flex items-center text-[10px] sm:text-[11px] font-semibold text-slate-600 bg-slate-100 border border-slate-200/80 px-1.5 sm:px-2 py-0.5 rounded-md whitespace-nowrap">
                                                        Tetap
                                                    </span>
                                                @endif
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>

                    {{-- Footer Panel Sembako --}}
                    @php
                        $defaultTotalCount = (int) ($tabs[$defaultTabKey]['total_count'] ?? 0);
                    @endphp
                    <div class="mt-4 sm:mt-5 pt-3 sm:pt-4 border-t border-slate-200/80 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 sm:gap-3" style="font-variant-numeric: tabular-nums;">
                        <div class="text-xs text-slate-500">
                            Sumber:
                            @if($safeSourceUrl !== '')
                                <a href="{{ $safeSourceUrl }}" target="_blank" rel="noopener noreferrer" class="font-semibold text-slate-700 hover:text-teal-800 underline underline-offset-2">
                                    {{ $monitor['source_label'] ?? 'Panel Harga Pangan Resmi' }}
                                </a>
                            @else
                                <span class="font-semibold text-slate-700">{{ $monitor['source_label'] ?? 'Panel Harga Pangan Resmi' }}</span>
                            @endif
                        </div>

                        @if($hasFullSembakoSection)
                            <a href="#harga-pangan"
                                class="inline-flex items-center justify-center gap-1.5 text-xs font-bold text-teal-800 bg-teal-50 hover:bg-teal-700 hover:text-white border border-teal-200 hover:border-teal-700 px-3.5 py-2 rounded-xl transition-colors shrink-0 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-700">
                                <span>Lihat Semua <span id="top-sembako-total-cta">{{ $defaultTotalCount }}</span> Komoditas</span>
                                <span aria-hidden="true">&darr;</span>
                            </a>
                        @else
                            <button type="button"
                                onclick="if (typeof openBotWithQuery === 'function') { openBotWithQuery('Info harga sembako lengkap hari ini'); }"
                                class="inline-flex items-center justify-center gap-1.5 text-xs font-bold text-teal-800 bg-teal-50 hover:bg-teal-700 hover:text-white border border-teal-200 hover:border-teal-700 px-3.5 py-2 rounded-xl transition-colors shrink-0 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-700">
                                <span>Tanya Daftar Lengkap (<span id="top-sembako-total-cta">{{ $defaultTotalCount }}</span> Item)</span>
                                <span aria-hidden="true">&rarr;</span>
                            </button>
                        @endif
                    </div>
                </div>
            @endif

        </div>
    </section>
</div>

{{-- Dialog Daftar Lengkap Pengumuman (Aktif bila terdapat > 1 Info Hari Ini) --}}
@if($totalAnnouncements > 1)
    <dialog id="allAnnouncementsModal" class="modal modal-bottom sm:modal-middle">
        <div class="modal-box max-w-2xl bg-white p-0 rounded-3xl overflow-hidden border border-slate-200">
            <div class="px-6 py-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 bg-amber-100 text-amber-600 rounded-xl flex items-center justify-center">
                        <i class="fas fa-bolt text-sm" aria-hidden="true"></i>
                    </div>
                    <div>
                        <h3 class="text-base font-black text-slate-900 leading-tight">Semua Info Hari Ini</h3>
                        <p class="text-xs text-slate-500" style="font-variant-numeric: tabular-nums;">
                            {{ $totalAnnouncements }} pengumuman terkini
                        </p>
                    </div>
                </div>
                <form method="dialog">
                    <button type="submit" aria-label="Tutup daftar pengumuman"
                        class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-200/60 flex items-center justify-center transition-colors">
                        <i class="fas fa-times" aria-hidden="true"></i>
                    </button>
                </form>
            </div>

            <div class="p-6 max-h-[70vh] overflow-y-auto space-y-3.5">
                @foreach($allAnnouncements as $ann)
                    @php
                        $annImportant = in_array(strtolower((string) ($ann->priority ?? '')), ['important', 'urgent'], true)
                            || (is_numeric($ann->priority ?? null) && (int) $ann->priority >= 5);
                        $annIsService = ($ann->target_type ?? '') === 'service';
                        $annBadge = $annImportant ? 'Penting' : ($annIsService ? 'Layanan' : 'Info');
                        $annBadgeCls = $annImportant
                            ? 'bg-amber-100 text-amber-800 border-amber-200'
                            : 'bg-teal-50 text-teal-800 border-teal-200';
                        $annTitle = trim((string) ($ann->title ?? '')) !== '' ? $ann->title : 'Agenda Kecamatan';
                    @endphp
                    <article class="bg-slate-50 p-4 rounded-2xl border border-slate-200/80">
                        <div class="flex items-center justify-between gap-2 mb-2">
                            <span class="{{ $annBadgeCls }} border text-[10px] font-extrabold px-2 py-0.5 rounded uppercase tracking-wide">
                                {{ $annBadge }}
                            </span>
                            @if($ann->created_at)
                                <span class="text-xs text-slate-400 font-semibold" style="font-variant-numeric: tabular-nums;">
                                    {{ $ann->created_at->diffForHumans() }}
                                </span>
                            @endif
                        </div>
                        <h4 class="text-sm font-bold text-slate-900 mb-1.5">{{ $annTitle }}</h4>
                        <p class="text-xs text-slate-600 leading-relaxed mb-3">{{ $ann->content }}</p>
                        <button type="button"
                            data-bot-query="{{ $ann->content }}"
                            onclick="document.getElementById('allAnnouncementsModal')?.close(); if (typeof openBotWithQuery === 'function') { openBotWithQuery(this.dataset.botQuery); }"
                            class="text-xs font-bold text-teal-700 hover:text-teal-900 inline-flex items-center gap-1.5">
                            <span>Tanyakan Detail via Asisten</span>
                            <i class="fas fa-chevron-right text-[9px]" aria-hidden="true"></i>
                        </button>
                    </article>
                @endforeach
            </div>
        </div>
        <form method="dialog" class="modal-backdrop">
            <button type="submit">Tutup</button>
        </form>
    </dialog>
@endif

@if($hasSembako && count($tabs) > 1)
    <script>
        window.switchTopSembakoTab = function (targetKey, skipSync) {
            if (!targetKey) return;
            var activeLabel = '';
            var activeTotal = '';

            document.querySelectorAll('.js-top-sembako-tab-panel').forEach(function (panel) {
                var isMatch = panel.getAttribute('data-top-sembako-panel') === targetKey;
                panel.classList.toggle('hidden', !isMatch);
                if (isMatch) {
                    activeTotal = panel.getAttribute('data-top-sembako-total') || '';
                }
            });

            document.querySelectorAll('.js-top-sembako-tab-btn').forEach(function (btn) {
                var isMatch = btn.getAttribute('data-top-sembako-tab') === targetKey;
                btn.setAttribute('aria-selected', isMatch ? 'true' : 'false');
                btn.classList.toggle('bg-white', isMatch);
                btn.classList.toggle('text-slate-900', isMatch);
                btn.classList.toggle('shadow-sm', isMatch);
                btn.classList.toggle('text-slate-600', !isMatch);
                if (isMatch) {
                    activeLabel = btn.getAttribute('data-top-sembako-label') || '';
                }
            });

            var labelEl = document.getElementById('top-sembako-active-label');
            if (labelEl && activeLabel) {
                labelEl.textContent = activeLabel;
            }

            var totalEl = document.getElementById('top-sembako-total-cta');
            if (totalEl && activeTotal) {
                totalEl.textContent = activeTotal;
            }

            if (!skipSync && typeof window.switchSembakoMarketTab === 'function') {
                window.switchSembakoMarketTab(targetKey, true);
            }
        };
    </script>
@endif

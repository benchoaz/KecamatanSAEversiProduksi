@php
    $monitor = $sembakoMonitor ?? ['enabled' => false, 'has_data' => false];
    $tabs = $monitor['tabs'] ?? [];
    $hasSembako = (bool) (($monitor['enabled'] ?? false) && ($monitor['has_data'] ?? false) && !empty($tabs));
    $defaultTabKey = $hasSembako ? ($monitor['default_tab'] ?? array_key_first($tabs)) : null;

    $scheduleSvc = app(\App\Services\Agenda\AgendaScheduleService::class);
    $bundle = $infoAgendaBundle ?? $scheduleSvc->getLandingInfoAndAgenda();
    $allAnnouncements = collect($bundle['announcements'] ?? []);
    $topAnnouncements = collect($bundle['top_announcements'] ?? $allAnnouncements->take(2));
    $extraAnnouncementsCount = (int) ($bundle['extra_announcements_count'] ?? max(0, $allAnnouncements->count() - 2));
    $panelAgendas = collect($bundle['panel_agendas'] ?? []);
    $todayAgendasCount = collect($bundle['today_agendas'] ?? [])->count();
    $todayLabel = $bundle['today_label'] ?? now('Asia/Jakarta')->translatedFormat('l, d F Y');
    $facilitySummary = $bundle['facility_summary'] ?? [];
    $totalAnnouncements = $allAnnouncements->count();
    $rawSourceUrl = trim((string) ($monitor['source_url'] ?? ''));
    $safeSourceUrl = preg_match('#^https?://#i', $rawSourceUrl) === 1 ? $rawSourceUrl : '';
@endphp

<div id="pengumuman" class="container mx-auto px-4 sm:px-6 relative z-10 mt-6 sm:mt-10 mb-8 sm:mb-12">
    <section aria-label="Info dan Agenda Hari Ini serta Pantauan Harga Bahan Pokok"
        class="bg-white rounded-2xl shadow-[0_1px_3px_rgba(15,23,42,0.05)] border border-slate-300/80 overflow-hidden">
        <div class="h-1 w-full bg-teal-700"></div>

        <div class="grid grid-cols-1 lg:grid-cols-12 divide-y lg:divide-y-0 lg:divide-x divide-slate-200/80">

            {{-- PANEL KIRI: TATA LETAK 1 (RINGKAS BERTUMPUK) — INFO PENTING + AGENDA HARI INI --}}
            <div class="{{ $hasSembako ? 'lg:col-span-5' : 'lg:col-span-12' }} p-4 sm:p-6 flex flex-col justify-between bg-white">
                <div class="space-y-4">
                    {{-- Header Info & Agenda Hari Ini --}}
                    <div class="flex items-center justify-between gap-2.5">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-9 h-9 sm:w-10 sm:h-10 bg-teal-50 text-teal-700 rounded-xl flex items-center justify-center shrink-0 border border-teal-200/80">
                                <i class="fas fa-bullhorn text-sm sm:text-base" aria-hidden="true"></i>
                            </div>
                            <div class="min-w-0">
                                <h2 class="text-base sm:text-lg font-bold text-slate-900 tracking-tight leading-tight">
                                    Info &amp; Agenda Hari Ini
                                </h2>
                                <p class="text-[10px] sm:text-[11px] font-semibold text-slate-500 uppercase tracking-wider mt-0.5 truncate">
                                    Update Resmi · {{ $todayLabel }}
                                </p>
                            </div>
                        </div>

                        <a href="{{ route('public.info-agenda') }}"
                            class="inline-flex items-center gap-1 text-xs font-bold text-teal-700 hover:text-teal-900 shrink-0 py-1.5 px-2.5 rounded-lg hover:bg-teal-50 transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-teal-700">
                            <span>Semua</span>
                            <i class="fas fa-chevron-right text-[10px]" aria-hidden="true"></i>
                        </a>
                    </div>

                    {{-- BLOK ATAS: PENGUMUMAN PENTING & LAYANAN (MAKS 2 KARTU) --}}
                    <div class="space-y-2.5">
                        @if($topAnnouncements->isNotEmpty())
                            @foreach($topAnnouncements as $ann)
                                @php
                                    $p = strtolower(trim((string) ($ann->priority ?? 'normal')));
                                    $isUrgent = $p === 'urgent';
                                    $isImportant = $p === 'important' || $p === 'high';
                                    $isServiceInfo = ($ann->target_type ?? '') === 'service';
                                    $badgeLabel = $isUrgent ? 'Darurat' : ($isImportant ? 'Penting' : ($isServiceInfo ? 'Layanan' : 'Info'));
                                    $badgeClasses = $isUrgent
                                        ? 'bg-rose-100 text-rose-800 border-rose-200'
                                        : ($isImportant ? 'bg-amber-100 text-amber-800 border-amber-200' : 'bg-teal-50 text-teal-800 border-teal-200');
                                    $displayTitle = trim((string) ($ann->title ?? '')) !== '' ? $ann->title : 'Informasi Kecamatan';
                                    $excerpt = $scheduleSvc->formatCardExcerpt((string) $ann->content, $topAnnouncements->count() > 1 ? 115 : 175);
                                    $validUntilLabel = $ann->end_date ? 's.d. ' . $ann->end_date->translatedFormat('d M Y') : null;
                                    $bulletsJson = $scheduleSvc->formatAnnouncementBullets((string) $ann->content);
                                @endphp
                                <article class="bg-slate-50/90 hover:bg-white p-3.5 rounded-xl border border-slate-200/80 hover:border-teal-300 transition-colors">
                                    <div class="flex items-center justify-between gap-2 mb-1.5">
                                        <span class="{{ $badgeClasses }} border text-[10px] font-bold px-2 py-0.5 rounded uppercase tracking-wide">
                                            {{ $badgeLabel }}
                                        </span>
                                        @if($validUntilLabel)
                                            <span class="text-[10px] sm:text-[11px] text-slate-500 font-semibold" style="font-variant-numeric: tabular-nums;">
                                                {{ $validUntilLabel }}
                                            </span>
                                        @endif
                                    </div>

                                    <h3 class="text-xs sm:text-sm font-bold text-slate-900 mb-1 leading-snug">
                                        {{ $displayTitle }}
                                    </h3>

                                    <p class="text-[11px] sm:text-xs text-slate-600 leading-relaxed mb-2">
                                        {{ $excerpt }}
                                    </p>

                                    <div class="flex items-center justify-between gap-2">
                                        <button type="button"
                                            data-info-title="{{ $displayTitle }}"
                                            data-info-badge="{{ $badgeLabel }}"
                                            data-info-period="{{ $ann->start_date && $ann->end_date ? $ann->start_date->translatedFormat('d M Y') . ' – ' . $ann->end_date->translatedFormat('d M Y') : ($validUntilLabel ?? 'Berlaku saat ini') }}"
                                            data-info-bullets='@json($bulletsJson)'
                                            onclick="window.openInfoDetailModal(this)"
                                            class="text-[11px] sm:text-xs font-bold text-teal-700 hover:text-teal-900 inline-flex items-center gap-1 focus-visible:outline focus-visible:outline-2 focus-visible:outline-teal-700 rounded">
                                            <span>Baca Selengkapnya</span>
                                            <i class="fas fa-chevron-right text-[9px]" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                </article>
                            @endforeach

                            @if($extraAnnouncementsCount > 0)
                                <div class="flex justify-end">
                                    <button type="button"
                                        onclick="document.getElementById('allAnnouncementsModal')?.showModal()"
                                        class="text-[11px] font-bold text-teal-700 hover:text-teal-900 bg-teal-50/70 hover:bg-teal-100/70 border border-teal-200/80 px-2.5 py-1 rounded-lg transition-colors">
                                        +{{ $extraAnnouncementsCount }} info lainnya · Lihat semua &rarr;
                                    </button>
                                </div>
                            @endif
                        @else
                            <div class="bg-emerald-50/60 border border-emerald-200/80 rounded-xl px-3.5 py-2.5 flex items-center gap-2.5">
                                <i class="fas fa-check-circle text-emerald-600 text-sm shrink-0" aria-hidden="true"></i>
                                <p class="text-xs font-semibold text-emerald-900 leading-snug">
                                    Seluruh layanan berjalan normal sesuai jam kerja.
                                </p>
                            </div>
                        @endif
                    </div>

                    {{-- PEMISAH TIPIS EDITORIAL + BLOK BAWAH: AGENDA KEGIATAN --}}
                    <div class="pt-3 border-t border-slate-200/80">
                        <div class="flex items-center justify-between gap-2 mb-2.5">
                            <span class="text-[10px] sm:text-[11px] font-extrabold text-slate-500 uppercase tracking-wider flex items-center gap-1.5">
                                <i class="fas fa-calendar-day text-teal-700" aria-hidden="true"></i>
                                <span>Agenda Kegiatan {{ $todayAgendasCount > 0 ? '(' . $todayAgendasCount . ' Hari Ini)' : 'Terdekat' }}</span>
                            </span>
                            <a href="{{ route('public.info-agenda', ['periode' => 'minggu']) }}"
                                class="text-[11px] font-bold text-teal-700 hover:text-teal-900">
                                Jadwal 7 Hari &rarr;
                            </a>
                        </div>

                        @if($panelAgendas->isNotEmpty())
                            <div class="divide-y divide-slate-100 border border-slate-200/80 rounded-xl bg-white overflow-hidden">
                                @foreach($panelAgendas as $ag)
                                    <button type="button"
                                        data-agenda-title="{{ $ag->title }}"
                                        data-agenda-date="{{ $ag->agenda_date?->translatedFormat('l, d F Y') ?? '-' }}"
                                        data-agenda-time="{{ $ag->time_range_label }}"
                                        data-agenda-location="{{ $ag->location }}"
                                        data-agenda-category="{{ $ag->category_label }}"
                                        data-agenda-organizer="{{ $ag->organizer ?? appProfile()->full_region_name }}"
                                        data-agenda-facility="{{ $ag->facility_badge_label ?? '' }}"
                                        data-agenda-description="{{ $ag->description ?? '' }}"
                                        onclick="window.openAgendaDetailModal(this)"
                                        class="w-full text-left px-3 py-2.5 hover:bg-slate-50 transition-colors flex items-start gap-3">
                                        <div class="w-20 shrink-0 pt-0.5" style="font-variant-numeric: tabular-nums;">
                                            <div class="text-[10px] font-extrabold {{ $ag->is_currently_ongoing ? 'text-emerald-700' : 'text-teal-800' }} uppercase tracking-tight">
                                                {{ $ag->is_currently_ongoing ? 'Berlangsung' : $ag->relative_day_label }}
                                            </div>
                                            <div class="text-[11px] font-bold text-slate-700 leading-tight mt-0.5">
                                                {{ substr((string) $ag->start_time, 0, 5) }}{{ $ag->end_time ? '–' . substr((string) $ag->end_time, 0, 5) : '' }}
                                            </div>
                                        </div>
                                        <div class="min-w-0 flex-1">
                                            <div class="text-xs font-bold text-slate-900 leading-snug line-clamp-1">
                                                {{ $ag->title }}
                                            </div>
                                            <div class="flex flex-wrap items-center gap-1.5 mt-0.5 text-[11px] text-slate-500">
                                                <span class="truncate"><i class="fas fa-map-marker-alt text-teal-700/80 mr-1 text-[10px]" aria-hidden="true"></i>{{ $ag->location }}</span>
                                                @if($ag->facility_badge_label)
                                                    <span class="text-[9px] font-bold bg-teal-50 text-teal-800 border border-teal-200 px-1.5 py-0.5 rounded shrink-0">
                                                        {{ $ag->facility_badge_label }}
                                                    </span>
                                                @endif
                                            </div>
                                        </div>
                                        <i class="fas fa-chevron-right text-[10px] text-slate-300 mt-1.5 shrink-0" aria-hidden="true"></i>
                                    </button>
                                @endforeach
                            </div>
                        @else
                            <div class="bg-slate-50/80 border border-slate-200/70 rounded-xl px-3.5 py-3 text-xs text-slate-500">
                                Belum ada agenda kegiatan publik terjadwal dalam 7 hari ke depan.
                            </div>
                        @endif
                    </div>

                    {{-- STRIP RINGKAS STATUS FASILITAS HARI INI (AKTIF OTOMATIS DI TAHAP 2) --}}
                    @if(!empty($facilitySummary))
                        <div class="pt-3 border-t border-slate-200/80">
                            <div class="flex items-center justify-between gap-2 mb-2">
                                <span class="text-[10px] font-extrabold text-slate-500 uppercase tracking-wider">
                                    Status Fasilitas Hari Ini
                                </span>
                                @if(\Illuminate\Support\Facades\Route::has('public.fasilitas.index'))
                                    <a href="{{ route('public.fasilitas.index') }}" class="text-[11px] font-bold text-teal-700 hover:text-teal-900">
                                        Cek &amp; Pinjam &rarr;
                                    </a>
                                @endif
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                @foreach(array_slice($facilitySummary, 0, 2) as $fac)
                                    <a href="{{ \Illuminate\Support\Facades\Route::has('public.fasilitas.show') ? route('public.fasilitas.show', $fac['slug']) : '#' }}"
                                        class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl border border-slate-200/80 bg-slate-50/70 hover:bg-white hover:border-teal-300 transition-colors text-[11px]">
                                        <span class="font-bold text-slate-800 truncate">{{ $fac['name'] }}</span>
                                        <span class="font-bold shrink-0 px-1.5 py-0.5 rounded text-[10px] {{ ($fac['is_busy_now'] ?? false) ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800' }}">
                                            {{ $fac['status_label'] }}
                                        </span>
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>

                {{-- Footer Bantuan Cepat Info & Agenda --}}
                <div class="mt-4 pt-3 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2 text-[11px] sm:text-xs text-slate-500">
                    <span>Butuh info layanan atau jadwal?</span>
                    <button type="button"
                        onclick="if (typeof openBotWithQuery === 'function') { openBotWithQuery('Info dan agenda kegiatan kecamatan hari ini'); }"
                        class="inline-flex items-center gap-1.5 font-bold text-teal-700 hover:text-teal-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-teal-700 rounded">
                        <span>Tanya Asisten AI</span>
                        <span aria-hidden="true">&rarr;</span>
                    </button>
                </div>
            </div>

            {{-- PANEL KANAN: RINGKASAN HARGA BAHAN POKOK 2 KOLOM (7 Kolom) --}}
            @if($hasSembako)
                <div id="harga-pangan" class="lg:col-span-7 p-4 sm:p-7 bg-slate-50/60 flex flex-col justify-between scroll-mt-24">
                    <div>
                        {{-- Header Panel Sembako --}}
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 sm:gap-3 mb-3.5 sm:mb-5">
                            <div class="flex items-start sm:items-center gap-3">
                                <div class="w-9 h-9 sm:w-11 sm:h-11 bg-teal-50 text-teal-700 rounded-xl flex items-center justify-center shrink-0 border border-teal-200/80">
                                    <i class="fas fa-scale-balanced text-base sm:text-lg" aria-hidden="true"></i>
                                </div>
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-1.5 sm:gap-2">
                                        <h2 class="text-base sm:text-xl font-bold text-slate-900 tracking-tight leading-tight">
                                            Harga Bahan Pokok
                                        </h2>
                                        <span class="inline-flex items-center text-[10px] sm:text-[11px] font-semibold {{ ($monitor['is_fresh'] ?? true) ? 'text-emerald-800 bg-emerald-50 border-emerald-200' : 'text-amber-800 bg-amber-50 border-amber-200' }} border px-2 py-0.5 rounded">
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
                                                    <span class="text-xs sm:text-sm font-bold text-slate-900 truncate" title="{{ $item['name'] ?? '-' }}">
                                                        {{ $item['name'] ?? '-' }}
                                                    </span>
                                                    @if(!empty($item['is_area_fallback']))
                                                        <span class="text-[9px] sm:text-[10px] font-medium text-slate-500 bg-slate-100 border border-slate-200 px-1 py-0.5 rounded shrink-0" title="Menggunakan rata-rata wilayah">
                                                            Kab.
                                                        </span>
                                                    @endif
                                                </div>
                                                <div class="text-[10px] sm:text-xs text-slate-500 font-medium leading-tight mt-0.5">
                                                    per {{ $item['unit'] ?? 'kg' }}
                                                </div>
                                            </div>

                                            <div class="flex flex-wrap items-center justify-between sm:block sm:text-right shrink-0 gap-x-1.5 gap-y-1 pt-1 sm:pt-0 border-t sm:border-t-0 border-slate-100">
                                                <div class="text-xs sm:text-sm font-bold text-slate-900 sm:mb-1 whitespace-nowrap">
                                                    Rp {{ number_format((int) ($item['price_today'] ?? 0), 0, ',', '.') }}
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
                                <a href="{{ $safeSourceUrl }}" target="_blank" rel="noopener noreferrer" class="font-semibold text-slate-700 hover:text-teal-700 no-underline transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-700 rounded-sm">
                                    {{ $monitor['source_label'] ?? 'Panel Harga Pangan Resmi' }}
                                </a>
                            @else
                                <span class="font-semibold text-slate-700">{{ $monitor['source_label'] ?? 'Panel Harga Pangan Resmi' }}</span>
                            @endif
                        </div>

                        <button type="button"
                            onclick="window.openAllSembakoModal()"
                            class="inline-flex items-center justify-center gap-1.5 text-xs font-bold text-teal-800 bg-teal-50 hover:bg-teal-700 hover:text-white border border-teal-200 hover:border-teal-700 px-3.5 py-2 rounded-lg transition-colors shrink-0 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-700">
                            <i class="fas fa-table-list text-[11px]" aria-hidden="true"></i>
                            <span>Lihat Semua <span id="top-sembako-total-cta">{{ $defaultTotalCount }}</span> Komoditas</span>
                        </button>
                    </div>
                </div>
            @endif

        </div>
    </section>
</div>

{{-- Modal Baca Detail Info Resmi (Anti-422 WebChat) --}}
<dialog id="infoDetailModal" class="modal modal-bottom sm:modal-middle">
    <div class="modal-box max-w-lg bg-white p-0 rounded-2xl overflow-hidden border border-slate-200">
        <div class="h-1 w-full bg-teal-700"></div>
        <div class="px-5 py-4 bg-slate-50 border-b border-slate-200 flex items-start justify-between gap-3">
            <div class="min-w-0">
                <div class="flex items-center gap-2 mb-1">
                    <span id="infoModalBadge" class="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded bg-amber-100 text-amber-800 border border-amber-200">Info</span>
                    <span id="infoModalPeriod" class="text-[11px] font-semibold text-slate-500"></span>
                </div>
                <h3 id="infoModalTitle" class="text-base font-bold text-slate-900 leading-snug"></h3>
            </div>
            <form method="dialog">
                <button type="submit" aria-label="Tutup detail informasi"
                    class="w-8 h-8 rounded-lg text-slate-500 hover:text-slate-800 hover:bg-slate-200/60 flex items-center justify-center">
                    <i class="fas fa-times" aria-hidden="true"></i>
                </button>
            </form>
        </div>
        <div id="infoModalBody" class="p-5 text-sm text-slate-700 leading-relaxed max-h-[60vh] overflow-y-auto space-y-2"></div>
        <div class="px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex items-center justify-between gap-2">
            <a href="{{ route('public.info-agenda') }}" class="text-xs font-bold text-slate-600 hover:text-teal-700">
                Semua Info &amp; Agenda
            </a>
            <button type="button" id="infoModalAskAiBtn"
                class="inline-flex items-center gap-1.5 text-xs font-bold bg-teal-700 hover:bg-teal-800 text-white px-3.5 py-2 rounded-lg transition-colors">
                <i class="fas fa-comments text-[11px]" aria-hidden="true"></i>
                <span>Tanya Asisten AI</span>
            </button>
        </div>
    </div>
    <form method="dialog" class="modal-backdrop"><button type="submit">Tutup</button></form>
</dialog>

{{-- Modal Detail Agenda Kegiatan --}}
<dialog id="agendaDetailModal" class="modal modal-bottom sm:modal-middle">
    <div class="modal-box max-w-lg bg-white p-0 rounded-2xl overflow-hidden border border-slate-200">
        <div class="h-1 w-full bg-teal-700"></div>
        <div class="px-5 py-4 bg-slate-50 border-b border-slate-200 flex items-start justify-between gap-3">
            <div class="min-w-0">
                <span id="agendaModalCategory" class="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded bg-teal-50 text-teal-800 border border-teal-200">Agenda</span>
                <h3 id="agendaModalTitle" class="text-base font-bold text-slate-900 leading-snug mt-1.5"></h3>
            </div>
            <form method="dialog">
                <button type="submit" aria-label="Tutup detail agenda"
                    class="w-8 h-8 rounded-lg text-slate-500 hover:text-slate-800 hover:bg-slate-200/60 flex items-center justify-center">
                    <i class="fas fa-times" aria-hidden="true"></i>
                </button>
            </form>
        </div>
        <div class="p-5 space-y-2.5 text-xs sm:text-sm text-slate-700">
            <div class="flex items-start gap-2.5"><i class="fas fa-calendar text-teal-700 mt-0.5 w-4" aria-hidden="true"></i><span id="agendaModalDate" class="font-semibold"></span></div>
            <div class="flex items-start gap-2.5"><i class="fas fa-clock text-teal-700 mt-0.5 w-4" aria-hidden="true"></i><span id="agendaModalTime" class="font-semibold"></span></div>
            <div class="flex items-start gap-2.5"><i class="fas fa-map-marker-alt text-teal-700 mt-0.5 w-4" aria-hidden="true"></i><span id="agendaModalLocation"></span></div>
            <div class="flex items-start gap-2.5"><i class="fas fa-users text-teal-700 mt-0.5 w-4" aria-hidden="true"></i><span id="agendaModalOrganizer"></span></div>
            <div id="agendaModalFacilityWrap" class="hidden flex items-start gap-2.5"><i class="fas fa-building text-teal-700 mt-0.5 w-4" aria-hidden="true"></i><span id="agendaModalFacility" class="font-semibold text-teal-800"></span></div>
            <p id="agendaModalDescription" class="hidden pt-2 border-t border-slate-100 text-xs text-slate-600 leading-relaxed"></p>
        </div>
        <div class="px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex items-center justify-between gap-2">
            <a href="{{ route('public.info-agenda') }}" class="text-xs font-bold text-teal-700 hover:text-teal-900">
                Lihat Semua Jadwal &rarr;
            </a>
            <form method="dialog">
                <button type="submit" class="px-3 py-1.5 rounded-lg text-xs font-bold text-slate-600 hover:text-slate-900 hover:bg-slate-200/70 transition-colors">
                    Tutup
                </button>
            </form>
        </div>
    </div>
    <form method="dialog" class="modal-backdrop"><button type="submit">Tutup</button></form>
</dialog>

<script>
    window.openInfoDetailModal = function (btn) {
        var title = btn.getAttribute('data-info-title') || 'Informasi Kecamatan';
        var badge = btn.getAttribute('data-info-badge') || 'Info';
        var period = btn.getAttribute('data-info-period') || '';
        var bullets = [];
        try { bullets = JSON.parse(btn.getAttribute('data-info-bullets') || '[]'); } catch (e) {}

        var titleEl = document.getElementById('infoModalTitle');
        var badgeEl = document.getElementById('infoModalBadge');
        var periodEl = document.getElementById('infoModalPeriod');
        var bodyEl = document.getElementById('infoModalBody');
        var askBtn = document.getElementById('infoModalAskAiBtn');

        if (titleEl) titleEl.textContent = title;
        if (badgeEl) badgeEl.textContent = badge;
        if (periodEl) periodEl.textContent = period;
        if (bodyEl) {
            bodyEl.innerHTML = '';
            if (Array.isArray(bullets) && bullets.length > 1) {
                var ul = document.createElement('ul');
                ul.className = 'list-disc ps-5 space-y-1.5 text-xs sm:text-sm text-slate-700';
                bullets.forEach(function (item) {
                    var li = document.createElement('li');
                    li.textContent = item;
                    ul.appendChild(li);
                });
                bodyEl.appendChild(ul);
            } else {
                var p = document.createElement('p');
                p.className = 'text-xs sm:text-sm text-slate-700 leading-relaxed';
                p.textContent = (bullets && bullets[0]) ? bullets[0] : '';
                bodyEl.appendChild(p);
            }
        }
        if (askBtn) {
            askBtn.onclick = function () {
                document.getElementById('infoDetailModal')?.close();
                if (typeof openBotWithQuery === 'function') {
                    var safePrompt = ('Mohon penjelasan mengenai info: ' + title).slice(0, 140);
                    openBotWithQuery(safePrompt);
                }
            };
        }
        document.getElementById('infoDetailModal')?.showModal();
    };

    window.openAgendaDetailModal = function (btn) {
        var set = function (id, val) {
            var el = document.getElementById(id);
            if (el) el.textContent = val || '-';
        };
        set('agendaModalTitle', btn.getAttribute('data-agenda-title'));
        set('agendaModalCategory', btn.getAttribute('data-agenda-category'));
        set('agendaModalDate', btn.getAttribute('data-agenda-date'));
        set('agendaModalTime', btn.getAttribute('data-agenda-time'));
        set('agendaModalLocation', btn.getAttribute('data-agenda-location'));
        set('agendaModalOrganizer', btn.getAttribute('data-agenda-organizer'));

        var fac = btn.getAttribute('data-agenda-facility') || '';
        var facWrap = document.getElementById('agendaModalFacilityWrap');
        if (facWrap) {
            facWrap.classList.toggle('hidden', fac === '');
            set('agendaModalFacility', 'Fasilitas: ' + fac);
        }

        var desc = btn.getAttribute('data-agenda-description') || '';
        var descEl = document.getElementById('agendaModalDescription');
        if (descEl) {
            descEl.classList.toggle('hidden', desc === '');
            descEl.textContent = desc;
        }
        document.getElementById('agendaDetailModal')?.showModal();
    };
</script>

{{-- Dialog Daftar Lengkap Pengumuman (Aktif bila terdapat > 1 Info Hari Ini) --}}
@if($totalAnnouncements > 1)
    <dialog id="allAnnouncementsModal" class="modal modal-bottom sm:modal-middle">
        <div class="modal-box max-w-2xl bg-white p-0 rounded-2xl overflow-hidden border border-slate-200">
            <div class="px-6 py-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 bg-teal-50 text-teal-700 border border-teal-200/80 rounded-xl flex items-center justify-center">
                        <i class="fas fa-bullhorn text-sm" aria-hidden="true"></i>
                    </div>
                    <div>
                        <h3 class="text-base font-bold text-slate-900 tracking-tight leading-tight">Semua Info Hari Ini</h3>
                        <p class="text-xs text-slate-500" style="font-variant-numeric: tabular-nums;">
                            {{ $totalAnnouncements }} pengumuman terkini
                        </p>
                    </div>
                </div>
                <form method="dialog">
                    <button type="submit" aria-label="Tutup daftar pengumuman"
                        class="w-8 h-8 rounded-lg text-slate-500 hover:text-slate-800 hover:bg-slate-200/60 flex items-center justify-center transition-colors">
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
                    <article class="bg-slate-50 p-4 rounded-xl border border-slate-200/80">
                        <div class="flex items-center justify-between gap-2 mb-2">
                            <span class="{{ $annBadgeCls }} border text-[10px] font-bold px-2 py-0.5 rounded uppercase tracking-wide">
                                {{ $annBadge }}
                            </span>
                            @if($ann->created_at)
                                <span class="text-xs text-slate-500 font-semibold" style="font-variant-numeric: tabular-nums;">
                                    {{ $ann->created_at->diffForHumans() }}
                                </span>
                            @endif
                        </div>
                        <h4 class="text-sm font-bold text-slate-900 mb-1.5">{{ $annTitle }}</h4>
                        <p class="text-xs text-slate-600 leading-relaxed mb-3">{{ $scheduleSvc->formatCardExcerpt((string) $ann->content, 300) }}</p>
                        <button type="button"
                            data-bot-query="{{ \Illuminate\Support\Str::limit('Mohon penjelasan mengenai info: ' . $annTitle, 140, '') }}"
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

{{-- Dialog Daftar Lengkap Harga Bahan Pokok --}}
@if($hasSembako)
    <dialog id="allSembakoModal" aria-labelledby="allSembakoModalTitle" class="modal modal-bottom sm:modal-middle">
        <div class="modal-box max-w-4xl w-full bg-white p-0 rounded-2xl overflow-hidden border border-slate-200">
            <div class="h-1 w-full bg-teal-700"></div>

            {{-- Header Modal --}}
            <div class="px-5 py-4 sm:px-6 bg-slate-50 border-b border-slate-200 flex items-start justify-between gap-3">
                <div class="flex items-start gap-3 min-w-0">
                    <div class="w-9 h-9 bg-teal-50 text-teal-700 border border-teal-200/80 rounded-xl flex items-center justify-center shrink-0">
                        <i class="fas fa-scale-balanced text-sm" aria-hidden="true"></i>
                    </div>
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 id="allSembakoModalTitle" class="text-base sm:text-lg font-bold text-slate-900 tracking-tight leading-tight">
                                Pantauan Harga Bahan Pokok
                            </h3>
                            <span class="inline-flex items-center text-[10px] sm:text-[11px] font-semibold {{ ($monitor['is_fresh'] ?? true) ? 'text-emerald-800 bg-emerald-50 border-emerald-200' : 'text-amber-800 bg-amber-50 border-amber-200' }} border px-2 py-0.5 rounded">
                                {{ $monitor['freshness_label'] ?? 'Update Terkini' }}
                            </span>
                        </div>
                        <p class="text-xs text-slate-600 mt-1" style="font-variant-numeric: tabular-nums;">
                            Data efektif: <strong class="font-semibold text-slate-800">{{ $monitor['effective_date_label'] ?? '-' }}</strong>
                            <span class="mx-1.5 text-slate-300" aria-hidden="true">|</span>
                            Sumber:
                            @if($safeSourceUrl !== '')
                                <a href="{{ $safeSourceUrl }}" target="_blank" rel="noopener noreferrer" class="font-semibold text-teal-800 hover:text-teal-950 no-underline transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-700 rounded-sm">{{ $monitor['source_label'] ?? 'Panel Harga Pangan Resmi' }}</a>
                            @else
                                <span class="font-semibold text-slate-800">{{ $monitor['source_label'] ?? 'Panel Harga Pangan Resmi' }}</span>
                            @endif
                        </p>
                    </div>
                </div>
                <form method="dialog">
                    <button type="submit" aria-label="Tutup daftar harga bahan pokok"
                        class="w-8 h-8 rounded-lg text-slate-500 hover:text-slate-800 hover:bg-slate-200/60 flex items-center justify-center shrink-0 transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-teal-700">
                        <i class="fas fa-times" aria-hidden="true"></i>
                    </button>
                </form>
            </div>

            {{-- Toolbar Tab Pasar & Pencarian --}}
            <div class="px-5 py-3 sm:px-6 bg-white border-b border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                @if(count($tabs) > 1)
                    <div role="tablist" aria-label="Pilih titik pantau pasar lengkap" class="inline-flex flex-wrap bg-slate-200/75 p-0.5 rounded-xl gap-1 self-start sm:self-center">
                        @foreach($tabs as $tKey => $tab)
                            @php $isActiveTab = ($tKey === $defaultTabKey); @endphp
                            <button type="button"
                                role="tab"
                                id="modal-sembako-tab-btn-{{ $tKey }}"
                                aria-selected="{{ $isActiveTab ? 'true' : 'false' }}"
                                aria-controls="modal-sembako-panel-{{ $tKey }}"
                                data-modal-sembako-tab="{{ $tKey }}"
                                onclick="window.switchTopSembakoTab(this.dataset.modalSembakoTab)"
                                class="js-modal-sembako-tab-btn px-3 py-1.5 rounded-lg text-xs font-bold transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-700 {{ $isActiveTab ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900' }}">
                                {{ $tab['label'] }}
                            </button>
                        @endforeach
                    </div>
                @else
                    @php $onlyTab = reset($tabs); @endphp
                    <div class="text-xs text-slate-600">
                        <span class="font-semibold text-slate-800">{{ $onlyTab['subtitle'] ?? 'Titik Pantau' }}:</span>
                        <span>{{ $onlyTab['label'] ?? '-' }}</span>
                    </div>
                @endif

                <div class="w-full sm:w-72">
                    <label for="sembako-modal-search" class="sr-only">Cari komoditas bahan pokok</label>
                    <input type="search"
                        id="sembako-modal-search"
                        placeholder="Cari komoditas: beras, cabai, minyak, telur..."
                        oninput="window.filterAllSembakoModal(this.value)"
                        class="w-full text-xs font-medium text-slate-800 bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 focus:bg-white focus:border-teal-700 focus:outline-none">
                </div>
            </div>

            {{-- Body Scrollable: Tabel Lengkap Per Titik Pantau --}}
            <div class="max-h-[60vh] overflow-y-auto bg-white">
                @foreach($tabs as $tKey => $tab)
                    @php
                        $isActiveTab = ($tKey === $defaultTabKey);
                        $tabTotalCount = (int) ($tab['total_count'] ?? count($tab['all_items'] ?? []));
                        $tabUpCount = (int) ($tab['up_count'] ?? 0);
                        $tabDownCount = (int) ($tab['down_count'] ?? 0);
                        $tabFlatCount = max(0, $tabTotalCount - $tabUpCount - $tabDownCount);
                    @endphp
                    <div id="modal-sembako-panel-{{ $tKey }}"
                        role="tabpanel"
                        aria-labelledby="{{ count($tabs) > 1 ? 'modal-sembako-tab-btn-' . $tKey : 'allSembakoModalTitle' }}"
                        data-modal-sembako-panel="{{ $tKey }}"
                        class="js-modal-sembako-panel {{ $isActiveTab ? '' : 'hidden' }}"
                        style="font-variant-numeric: tabular-nums;">

                        {{-- Sub-bar Ringkasan Tren --}}
                        <div class="px-5 py-2.5 sm:px-6 bg-slate-50/70 border-b border-slate-200/80 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-600">
                            <div>
                                <span class="font-semibold text-slate-800">{{ $tab['subtitle'] ?? 'Titik Pantau' }}:</span>
                                <span>{{ $tab['label'] ?? '-' }}</span>
                            </div>
                            <div class="flex flex-wrap items-center gap-3 text-[11px] font-semibold">
                                <span class="inline-flex items-center gap-0.5 text-rose-700">
                                    <span aria-hidden="true">&uarr;</span> Naik: {{ $tabUpCount }}
                                </span>
                                <span class="inline-flex items-center gap-0.5 text-emerald-700">
                                    <span aria-hidden="true">&darr;</span> Turun: {{ $tabDownCount }}
                                </span>
                                <span class="text-slate-500">
                                    Tetap: {{ $tabFlatCount }}
                                </span>
                                <span class="text-slate-500">
                                    Total: {{ $tabTotalCount }} komoditas
                                </span>
                            </div>
                        </div>

                        <table class="w-full text-left border-collapse text-xs">
                            <thead class="bg-slate-100 sticky top-0 z-10 border-b border-slate-200 text-slate-700">
                                <tr>
                                    <th class="py-2.5 px-4 sm:px-6 font-bold">Komoditas</th>
                                    <th class="py-2.5 px-3 font-bold hidden sm:table-cell">Kategori</th>
                                    <th class="py-2.5 px-3 font-bold hidden sm:table-cell">Satuan</th>
                                    <th class="py-2.5 px-3 sm:px-4 font-bold text-right">Harga</th>
                                    <th class="py-2.5 px-4 sm:px-6 font-bold text-right">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200/70">
                                @foreach($tab['all_items'] ?? [] as $allItem)
                                    @php
                                        $aTrend = $allItem['trend'] ?? 'flat';
                                        $aDiff = (int) ($allItem['change_amount'] ?? 0);
                                        $aPriceToday = (int) ($allItem['price_today'] ?? 0);
                                        $aPriceYesterday = (int) ($allItem['price_yesterday'] ?? 0);
                                    @endphp
                                    <tr class="hover:bg-slate-50" data-search="{{ mb_strtolower(($allItem['name'] ?? '') . ' ' . ($allItem['category'] ?? '')) }}">
                                        <td class="py-2.5 px-4 sm:px-6">
                                            <div class="font-semibold text-slate-900">
                                                {{ $allItem['name'] ?? '-' }}
                                                @if(!empty($allItem['is_area_fallback']))
                                                    <span class="text-[10px] font-normal text-slate-500">(Kab.)</span>
                                                @endif
                                            </div>
                                            <div class="text-[10px] text-slate-500 sm:hidden">
                                                per {{ $allItem['unit'] ?? 'kg' }}
                                            </div>
                                        </td>
                                        <td class="py-2.5 px-3 text-slate-600 hidden sm:table-cell">{{ $allItem['category'] ?? 'Bahan Pokok' }}</td>
                                        <td class="py-2.5 px-3 text-slate-600 hidden sm:table-cell">{{ $allItem['unit'] ?? 'kg' }}</td>
                                        <td class="py-2.5 px-3 sm:px-4 text-right">
                                            <div class="font-bold text-slate-900 whitespace-nowrap">
                                                Rp {{ number_format($aPriceToday, 0, ',', '.') }}
                                            </div>
                                            @if($aPriceYesterday > 0 && $aPriceYesterday !== $aPriceToday)
                                                <div class="text-[10px] text-slate-500 whitespace-nowrap">
                                                    Kemarin Rp {{ number_format($aPriceYesterday, 0, ',', '.') }}
                                                </div>
                                            @endif
                                        </td>
                                        <td class="py-2.5 px-4 sm:px-6 text-right whitespace-nowrap">
                                            @if($aTrend === 'up' && $aDiff > 0)
                                                <span class="inline-flex items-center gap-0.5 text-[11px] font-bold text-rose-800 bg-rose-50 border border-rose-200 px-2 py-0.5 rounded">
                                                    <span aria-hidden="true">&uarr;</span> +{{ number_format($aDiff, 0, ',', '.') }}
                                                </span>
                                            @elseif($aTrend === 'down' && $aDiff < 0)
                                                <span class="inline-flex items-center gap-0.5 text-[11px] font-bold text-emerald-800 bg-emerald-50 border border-emerald-200 px-2 py-0.5 rounded">
                                                    <span aria-hidden="true">&darr;</span> -{{ number_format(abs($aDiff), 0, ',', '.') }}
                                                </span>
                                            @else
                                                <span class="inline-flex items-center text-[11px] font-semibold text-slate-600 bg-slate-100 border border-slate-200/80 px-2 py-0.5 rounded">
                                                    Tetap
                                                </span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                                <tr id="sembako-drawer-empty-{{ $tKey }}" class="hidden">
                                    <td colspan="5" class="py-6 px-4 text-center text-xs text-slate-500">
                                        Tidak ada komoditas yang cocok dengan pencarian Anda.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                @endforeach
            </div>

            {{-- Footer Modal --}}
            <div class="px-5 py-3.5 sm:px-6 bg-slate-50 border-t border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <p class="text-[11px] text-slate-600 leading-relaxed">
                    Harga eceran di tingkat pedagang kecil desa dapat berbeda tipis mengikuti biaya distribusi setempat.
                </p>
                <button type="button"
                    onclick="document.getElementById('allSembakoModal')?.close(); if (typeof openBotWithQuery === 'function') { openBotWithQuery('Info harga sembako hari ini'); }"
                    class="inline-flex items-center justify-center gap-2 text-xs font-bold text-teal-800 hover:text-white bg-white hover:bg-teal-700 border border-teal-700/30 hover:border-teal-700 px-4 py-2 rounded-xl transition-colors shrink-0 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-700">
                    <i class="fas fa-comments text-xs" aria-hidden="true"></i>
                    <span>Tanya Harga Pangan ke Asisten AI</span>
                </button>
            </div>
        </div>
        <form method="dialog" class="modal-backdrop">
            <button type="submit">Tutup</button>
        </form>
    </dialog>

    <script>
        window._activeSembakoTabKey = @json($defaultTabKey);

        window.switchTopSembakoTab = function (targetKey) {
            if (!targetKey) return;
            window._activeSembakoTabKey = targetKey;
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

            document.querySelectorAll('.js-modal-sembako-panel').forEach(function (panel) {
                var isMatch = panel.getAttribute('data-modal-sembako-panel') === targetKey;
                panel.classList.toggle('hidden', !isMatch);
            });

            document.querySelectorAll('.js-modal-sembako-tab-btn').forEach(function (btn) {
                var isMatch = btn.getAttribute('data-modal-sembako-tab') === targetKey;
                btn.setAttribute('aria-selected', isMatch ? 'true' : 'false');
                btn.classList.toggle('bg-white', isMatch);
                btn.classList.toggle('text-slate-900', isMatch);
                btn.classList.toggle('shadow-sm', isMatch);
                btn.classList.toggle('text-slate-600', !isMatch);
            });

            var labelEl = document.getElementById('top-sembako-active-label');
            if (labelEl && activeLabel) {
                labelEl.textContent = activeLabel;
            }

            var totalEl = document.getElementById('top-sembako-total-cta');
            if (totalEl && activeTotal) {
                totalEl.textContent = activeTotal;
            }
        };

        window.filterAllSembakoModal = function (query) {
            var needle = (query || '').toLowerCase().trim();
            document.querySelectorAll('.js-modal-sembako-panel').forEach(function (panel) {
                var tabKey = panel.getAttribute('data-modal-sembako-panel');
                var visibleCount = 0;
                panel.querySelectorAll('tr[data-search]').forEach(function (row) {
                    var hay = row.getAttribute('data-search') || '';
                    var isMatch = (needle === '' || hay.indexOf(needle) !== -1);
                    row.style.display = isMatch ? '' : 'none';
                    if (isMatch) visibleCount++;
                });
                var emptyRow = document.getElementById('sembako-drawer-empty-' + tabKey);
                if (emptyRow) {
                    emptyRow.classList.toggle('hidden', visibleCount > 0);
                }
            });
        };

        window.openAllSembakoModal = function () {
            if (window._activeSembakoTabKey) {
                window.switchTopSembakoTab(window._activeSembakoTabKey);
            }
            var searchInput = document.getElementById('sembako-modal-search');
            if (searchInput) {
                searchInput.value = '';
            }
            window.filterAllSembakoModal('');
            document.getElementById('allSembakoModal')?.showModal();
        };
    </script>
@endif

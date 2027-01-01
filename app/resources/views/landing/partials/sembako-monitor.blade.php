@php
    $monitor = $sembakoMonitor ?? ['enabled' => false, 'has_data' => false];
@endphp

@if(($monitor['enabled'] ?? false) && ($monitor['has_data'] ?? false))
@php
    $tabs = $monitor['tabs'] ?? [];
    $defaultTabKey = $monitor['default_tab'] ?? array_key_first($tabs);
    $rawSourceUrl = trim((string) ($monitor['source_url'] ?? ''));
    $safeSourceUrl = preg_match('#^https?://#i', $rawSourceUrl) === 1 ? $rawSourceUrl : '';
@endphp
<section id="harga-pangan" aria-labelledby="sembako-heading" class="mb-16">
    <div class="bg-white border border-slate-300/80 rounded-2xl overflow-hidden shadow-[0_1px_3px_rgba(15,23,42,0.04)]">
        {{-- Top Civic Accent Line --}}
        <div class="h-1 w-full bg-teal-700"></div>

        {{-- Header Bar: Utilitarian Civic Market Ledger --}}
        <div class="px-5 py-5 md:px-8 md:py-6 border-b border-slate-200 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 bg-slate-50/70">
            <div>
                <div class="flex flex-wrap items-center gap-2 mb-1.5">
                    <span class="text-[11px] font-bold uppercase tracking-[0.12em] text-teal-800">
                        Indeks Harga Konsumen Harian
                    </span>
                    <span class="text-slate-300" aria-hidden="true">&middot;</span>
                    <span class="inline-flex items-center text-[11px] font-semibold {{ ($monitor['is_fresh'] ?? true) ? 'text-emerald-800 bg-emerald-50 border-emerald-200' : 'text-amber-800 bg-amber-50 border-amber-200' }} border px-2 py-0.5 rounded">
                        {{ $monitor['freshness_label'] ?? 'Update Terkini' }}
                    </span>
                </div>
                <h3 id="sembako-heading" class="text-xl md:text-2xl font-bold text-slate-900 tracking-tight">
                    Pantauan Harga Bahan Pokok
                </h3>
                <p class="text-xs text-slate-600 mt-1" style="font-variant-numeric: tabular-nums;">
                    Data efektif: <strong class="font-semibold text-slate-800">{{ $monitor['effective_date_label'] ?? '-' }}</strong>
                    <span class="mx-1.5 text-slate-300">|</span>
                    Sumber:
                    @if($safeSourceUrl !== '')
                        <a href="{{ $safeSourceUrl }}" target="_blank" rel="noopener noreferrer" class="font-semibold text-teal-800 hover:text-teal-950 no-underline transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-700 rounded-sm">{{ $monitor['source_label'] ?? 'Panel Harga Pangan Resmi' }}</a>
                    @else
                        <span class="font-semibold text-slate-800">{{ $monitor['source_label'] ?? 'Panel Harga Pangan Resmi' }}</span>
                    @endif
                </p>
            </div>

            {{-- Market Scope Switcher (No Layout Shift, Keyboard Accessible) --}}
            @if(count($tabs) > 1)
                <div role="tablist" aria-label="Pilih titik pantau pasar" class="inline-flex flex-wrap bg-slate-200/75 p-1 rounded-xl gap-1 self-start lg:self-center">
                    @foreach($tabs as $tKey => $tab)
                        @php $isActive = ($tKey === $defaultTabKey); @endphp
                        <button type="button"
                            role="tab"
                            id="sembako-tab-btn-{{ $tKey }}"
                            aria-selected="{{ $isActive ? 'true' : 'false' }}"
                            aria-controls="sembako-tab-panel-{{ $tKey }}"
                            data-sembako-tab="{{ $tKey }}"
                            onclick="window.switchSembakoMarketTab(this.dataset.sembakoTab)"
                            class="js-sembako-tab-btn px-3.5 py-2 rounded-lg text-xs font-bold transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-700 {{ $isActive ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900' }}">
                            <span>{{ $tab['label'] }}</span>
                        </button>
                    @endforeach
                </div>
            @elseif(count($tabs) === 1)
                @php $onlyTab = reset($tabs); @endphp
                <div class="self-start lg:self-center bg-white border border-slate-200 rounded-xl px-3.5 py-2">
                    <span class="text-[11px] text-slate-500 font-medium block leading-none mb-0.5">Titik Pantau</span>
                    <span class="text-xs font-bold text-slate-900">{{ $onlyTab['label'] }}</span>
                </div>
            @endif
        </div>

        {{-- Tab Panels --}}
        @foreach($tabs as $tKey => $tab)
            @php
                $isActive = ($tKey === $defaultTabKey);
                $featuredItems = $tab['featured'] ?? [];
                $halfCount = (int) ceil(count($featuredItems) / 2);
                $leftColumn = array_slice($featuredItems, 0, $halfCount);
                $rightColumn = array_slice($featuredItems, $halfCount);
            @endphp
            <div id="sembako-tab-panel-{{ $tKey }}"
                role="tabpanel"
                aria-labelledby="sembako-tab-btn-{{ $tKey }}"
                data-sembako-panel="{{ $tKey }}"
                class="js-sembako-tab-panel {{ $isActive ? '' : 'hidden' }}">

                {{-- Sub-bar Info Cakupan --}}
                <div class="px-5 py-2.5 md:px-8 bg-white border-b border-slate-200/80 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-600" style="font-variant-numeric: tabular-nums;">
                    <div>
                        <span class="font-semibold text-slate-800">{{ $tab['subtitle'] ?? 'Titik Pantau' }}:</span>
                        <span>{{ $tab['label'] ?? '-' }}</span>
                    </div>
                    <div class="flex items-center gap-4 text-[11px] font-semibold">
                        <span class="inline-flex items-center gap-1 text-rose-700">
                            <span aria-hidden="true">&uarr;</span> Naik: {{ (int) ($tab['up_count'] ?? 0) }}
                        </span>
                        <span class="inline-flex items-center gap-1 text-emerald-700">
                            <span aria-hidden="true">&darr;</span> Turun: {{ (int) ($tab['down_count'] ?? 0) }}
                        </span>
                        <span class="text-slate-500">
                            Total terpantau: {{ (int) ($tab['total_count'] ?? 0) }} komoditas
                        </span>
                    </div>
                </div>

                {{-- 2-Column Crisp Ledger Table (Compact 2-Column Grid di Mobile, 2-Column Ledger di Desktop) --}}
                <div class="grid grid-cols-2 divide-x divide-slate-200" style="font-variant-numeric: tabular-nums;">
                    @foreach([$leftColumn, $rightColumn] as $colIdx => $colItems)
                        <div class="divide-y divide-slate-200/80 min-w-0">
                            @foreach($colItems as $idx => $item)
                                @php
                                    $rowNum = ($colIdx * $halfCount) + $idx + 1;
                                    $trend = $item['trend'] ?? 'flat';
                                    $diff = (int) ($item['change_amount'] ?? 0);
                                    $priceToday = (int) ($item['price_today'] ?? 0);
                                    $priceYesterday = (int) ($item['price_yesterday'] ?? 0);
                                @endphp
                                <div class="p-2.5 sm:px-5 sm:py-3.5 md:px-6 flex flex-col sm:flex-row sm:items-center justify-between gap-1.5 sm:gap-3 hover:bg-slate-50/90 transition-colors min-w-0">
                                    <div class="flex items-baseline gap-1.5 sm:gap-3 min-w-0">
                                        <span class="hidden sm:inline text-[11px] font-semibold text-slate-500 w-5 shrink-0">
                                            {{ str_pad((string) $rowNum, 2, '0', STR_PAD_LEFT) }}
                                        </span>
                                        <div class="min-w-0">
                                            <div class="flex items-center gap-1">
                                                <span class="text-xs sm:text-sm font-semibold text-slate-900 truncate" title="{{ $item['name'] ?? '-' }}">
                                                    {{ $item['name'] ?? '-' }}
                                                </span>
                                                @if(!empty($item['is_area_fallback']))
                                                    <span class="text-[9px] sm:text-[10px] font-medium text-slate-600 bg-slate-100 border border-slate-200 px-1 sm:px-1.5 py-0.5 rounded shrink-0" title="Menggunakan rata-rata kabupaten karena titik pasar belum menginput item ini">
                                                        Kab.
                                                    </span>
                                                @endif
                                            </div>
                                            <span class="text-[10px] sm:text-[11px] text-slate-500 font-medium block leading-tight">
                                                per {{ $item['unit'] ?? 'kg' }}
                                            </span>
                                        </div>
                                    </div>

                                    <div class="flex flex-wrap items-center justify-between sm:justify-end gap-x-1.5 gap-y-1 sm:gap-2.5 shrink-0">
                                        <div class="sm:text-right">
                                            <div class="text-xs sm:text-sm md:text-base font-bold text-slate-900 leading-tight whitespace-nowrap">
                                                Rp {{ number_format($priceToday, 0, ',', '.') }}
                                            </div>
                                            @if($priceYesterday > 0 && $priceYesterday !== $priceToday)
                                                <div class="hidden sm:block text-[10px] text-slate-500">
                                                    Kemarin Rp {{ number_format($priceYesterday, 0, ',', '.') }}
                                                </div>
                                            @endif
                                        </div>

                                        @if($trend === 'up' && $diff > 0)
                                            <span class="inline-flex items-center gap-0.5 text-[10px] sm:text-[11px] font-bold text-rose-800 bg-rose-50 border border-rose-200 px-1.5 sm:px-2 py-0.5 rounded sm:min-w-[74px] justify-end whitespace-nowrap" title="Naik dibanding data sebelumnya">
                                                <span aria-hidden="true">&uarr;</span> +{{ number_format($diff, 0, ',', '.') }}
                                            </span>
                                        @elseif($trend === 'down' && $diff < 0)
                                            <span class="inline-flex items-center gap-0.5 text-[10px] sm:text-[11px] font-bold text-emerald-800 bg-emerald-50 border border-emerald-200 px-1.5 sm:px-2 py-0.5 rounded sm:min-w-[74px] justify-end whitespace-nowrap" title="Turun dibanding data sebelumnya">
                                                <span aria-hidden="true">&darr;</span> -{{ number_format(abs($diff), 0, ',', '.') }}
                                            </span>
                                        @else
                                            <span class="inline-flex items-center justify-center text-[10px] sm:text-[11px] font-semibold text-slate-600 bg-slate-100 border border-slate-200/80 px-1.5 sm:px-2 py-0.5 rounded sm:min-w-[64px] whitespace-nowrap">
                                                Tetap
                                            </span>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </div>

                {{-- Expandable Full Commodity Drawer (70+ Commodities with Instant Filter) --}}
                @if(($tab['total_count'] ?? 0) > count($featuredItems))
                    <details class="group border-t border-slate-200 bg-slate-50/50">
                        <summary class="px-5 py-3.5 md:px-8 cursor-pointer list-none flex flex-wrap items-center justify-between gap-3 text-xs font-bold text-slate-700 hover:text-teal-800 hover:bg-slate-100/70 transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-teal-700">
                            <span class="inline-flex items-center gap-2">
                                <i class="fas fa-table-list text-teal-700" aria-hidden="true"></i>
                                <span>Lihat Daftar Lengkap {{ $tab['total_count'] }} Komoditas Pangan</span>
                            </span>
                            <span class="inline-flex items-center gap-1.5 text-teal-800">
                                <span class="group-open:hidden">Buka Tabel</span>
                                <span class="hidden group-open:inline">Tutup Tabel</span>
                                <i class="fas fa-chevron-down text-[10px] transition-transform group-open:rotate-180" aria-hidden="true"></i>
                            </span>
                        </summary>

                        <div class="px-5 pb-6 pt-3 md:px-8 border-t border-slate-200 bg-white">
                            <div class="mb-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                <label for="sembako-search-{{ $tKey }}" class="text-xs font-semibold text-slate-600">
                                    Filter cepat komoditas pada {{ $tab['label'] }}:
                                </label>
                                <div class="relative w-full sm:w-72">
                                    <input type="search"
                                        id="sembako-search-{{ $tKey }}"
                                        data-sembako-drawer="{{ $tKey }}"
                                        placeholder="Ketik: elpiji, pupuk, ikan, cabai..."
                                        oninput="window.filterSembakoDrawer(this.dataset.sembakoDrawer, this.value)"
                                        class="w-full text-xs font-medium text-slate-800 bg-slate-50 border border-slate-300 rounded-lg pl-3 pr-3 py-2 focus:bg-white focus:border-teal-700 focus:outline-none">
                                </div>
                            </div>

                            <div class="max-h-80 overflow-y-auto border border-slate-200 rounded-xl">
                                <table class="w-full text-left border-collapse text-xs" style="font-variant-numeric: tabular-nums;">
                                    <thead class="bg-slate-100 sticky top-0 z-10 border-b border-slate-200 text-slate-700">
                                        <tr>
                                            <th class="py-2.5 px-3.5 font-bold">Komoditas</th>
                                            <th class="py-2.5 px-3 font-bold hidden sm:table-cell">Kategori</th>
                                            <th class="py-2.5 px-3 font-bold">Satuan</th>
                                            <th class="py-2.5 px-3.5 font-bold text-right">Harga</th>
                                            <th class="py-2.5 px-3.5 font-bold text-right">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody id="sembako-drawer-body-{{ $tKey }}" class="divide-y divide-slate-200/70">
                                        @foreach($tab['all_items'] as $allItem)
                                            @php
                                                $aTrend = $allItem['trend'] ?? 'flat';
                                                $aDiff = (int) ($allItem['change_amount'] ?? 0);
                                            @endphp
                                            <tr class="hover:bg-slate-50" data-search="{{ mb_strtolower(($allItem['name'] ?? '') . ' ' . ($allItem['category'] ?? '')) }}">
                                                <td class="py-2 px-3.5 font-semibold text-slate-900">
                                                    {{ $allItem['name'] ?? '-' }}
                                                    @if(!empty($allItem['is_area_fallback']))
                                                        <span class="text-[10px] font-normal text-slate-500">(Kab.)</span>
                                                    @endif
                                                </td>
                                                <td class="py-2 px-3 text-slate-600 hidden sm:table-cell">{{ $allItem['category'] ?? 'Bahan Pokok' }}</td>
                                                <td class="py-2 px-3 text-slate-600">{{ $allItem['unit'] ?? 'kg' }}</td>
                                                <td class="py-2 px-3.5 font-bold text-slate-900 text-right">
                                                    Rp {{ number_format((int) ($allItem['price_today'] ?? 0), 0, ',', '.') }}
                                                </td>
                                                <td class="py-2 px-3.5 text-right">
                                                    @if($aTrend === 'up' && $aDiff > 0)
                                                        <span class="text-rose-700 font-bold">&uarr; +{{ number_format($aDiff, 0, ',', '.') }}</span>
                                                    @elseif($aTrend === 'down' && $aDiff < 0)
                                                        <span class="text-emerald-700 font-bold">&darr; -{{ number_format(abs($aDiff), 0, ',', '.') }}</span>
                                                    @else
                                                        <span class="text-slate-500">Tetap</span>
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
                        </div>
                    </details>
                @endif
            </div>
        @endforeach

        {{-- Footer Bar: AI Grounding Action & Open Data Attribution --}}
        <div class="px-5 py-3.5 md:px-8 bg-slate-50 border-t border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <p class="text-[11px] text-slate-600 leading-relaxed">
                Harga eceran di tingkat pedagang kecil desa dapat berbeda tipis mengikuti biaya distribusi setempat.
            </p>
            <button type="button"
                onclick="if (typeof openBotWithQuery === 'function') { openBotWithQuery('Info harga sembako hari ini'); }"
                class="inline-flex items-center justify-center gap-2 text-xs font-bold text-teal-800 hover:text-white bg-white hover:bg-teal-700 border border-teal-700/30 hover:border-teal-700 px-4 py-2 rounded-xl transition-colors shrink-0 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-700">
                <i class="fas fa-comments text-xs" aria-hidden="true"></i>
                <span>Tanya Harga Pangan ke Asisten AI</span>
            </button>
        </div>
    </div>
</section>

<script>
    window.switchSembakoMarketTab = function (targetKey, skipSync) {
        if (!targetKey) return;
        document.querySelectorAll('.js-sembako-tab-panel').forEach(function (panel) {
            var isMatch = panel.getAttribute('data-sembako-panel') === targetKey;
            panel.classList.toggle('hidden', !isMatch);
        });
        document.querySelectorAll('.js-sembako-tab-btn').forEach(function (btn) {
            var isMatch = btn.getAttribute('data-sembako-tab') === targetKey;
            btn.setAttribute('aria-selected', isMatch ? 'true' : 'false');
            btn.classList.toggle('bg-white', isMatch);
            btn.classList.toggle('text-slate-900', isMatch);
            btn.classList.toggle('shadow-sm', isMatch);
            btn.classList.toggle('text-slate-600', !isMatch);
        });
        if (!skipSync && typeof window.switchTopSembakoTab === 'function') {
            window.switchTopSembakoTab(targetKey, true);
        }
    };

    window.filterSembakoDrawer = function (tabKey, query) {
        var tbody = document.getElementById('sembako-drawer-body-' + tabKey);
        if (!tbody) return;
        var needle = (query || '').toLowerCase().trim();
        var visibleCount = 0;
        tbody.querySelectorAll('tr[data-search]').forEach(function (row) {
            var hay = row.getAttribute('data-search') || '';
            var isMatch = (needle === '' || hay.indexOf(needle) !== -1);
            row.style.display = isMatch ? '' : 'none';
            if (isMatch) visibleCount++;
        });
        var emptyRow = document.getElementById('sembako-drawer-empty-' + tabKey);
        if (emptyRow) {
            emptyRow.classList.toggle('hidden', visibleCount > 0);
        }
    };
</script>
@endif

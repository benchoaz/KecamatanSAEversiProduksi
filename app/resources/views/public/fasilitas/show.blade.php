@extends('layouts.public')

@section('title', 'Jadwal ' . $facility->name . ' — ' . appProfile()->full_region_name)

@section('content')
@php
    $prevDate = \Carbon\Carbon::createFromDate($year, $month, 1)->subMonth();
    $nextDate = \Carbon\Carbon::createFromDate($year, $month, 1)->addMonth();
    $todayStr = now('Asia/Jakarta')->toDateString();
@endphp
<div class="max-w-6xl mx-auto px-4 sm:px-6 pt-6 sm:pt-10 pb-24 lg:pb-12">
    <div class="mb-4">
        <a href="{{ route('public.fasilitas.index') }}"
            class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-500 hover:text-teal-700 transition-colors">
            <i class="fas fa-arrow-left text-[10px]" aria-hidden="true"></i>
            <span>Kembali ke Katalog Fasilitas</span>
        </a>
    </div>

    {{-- Header Detail Fasilitas --}}
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden mb-5 sm:mb-6">
        <div class="h-1 w-full bg-teal-700"></div>
        <div class="p-4 sm:p-6 flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div class="min-w-0">
                <span class="inline-block text-[10px] font-extrabold uppercase tracking-wider px-2.5 py-0.5 rounded bg-teal-50 text-teal-800 border border-teal-200">
                    {{ $facility->category_label }}
                </span>
                <h1 class="text-xl sm:text-2xl font-extrabold text-slate-900 tracking-tight mt-2 leading-snug">
                    {{ $facility->name }}
                </h1>
                <div class="flex flex-wrap items-center gap-2 mt-2.5 text-[11px] sm:text-xs text-slate-600" style="font-variant-numeric: tabular-nums;">
                    <span class="inline-flex items-center gap-1.5 bg-slate-50 border border-slate-200/80 px-2.5 py-1 rounded-lg">
                        <i class="fas fa-clock text-teal-700 text-[10px]" aria-hidden="true"></i>
                        <span>Operasional: <strong class="text-slate-900">{{ $facility->operating_hours_label }}</strong></span>
                    </span>
                    <span class="inline-flex items-center gap-1.5 bg-slate-50 border border-slate-200/80 px-2.5 py-1 rounded-lg">
                        <i class="fas fa-hourglass-half text-teal-700 text-[10px]" aria-hidden="true"></i>
                        <span>Jeda: <strong class="text-slate-900">{{ $facility->buffer_minutes }} mnt</strong></span>
                    </span>
                    <span class="inline-flex items-center gap-1.5 bg-slate-50 border border-slate-200/80 px-2.5 py-1 rounded-lg">
                        <i class="fas fa-calendar-check text-teal-700 text-[10px]" aria-hidden="true"></i>
                        <span>Min. pengajuan: <strong class="text-slate-900">H-{{ $facility->min_lead_days }}</strong></span>
                    </span>
                </div>
            </div>
            @if($facility->status === \App\Models\Facility::STATUS_AKTIF)
                <a href="{{ route('public.fasilitas.apply', $facility->slug) }}"
                    class="w-full md:w-auto inline-flex items-center justify-center gap-2 px-5 py-3 rounded-xl bg-teal-700 hover:bg-teal-800 text-white text-sm font-bold transition-colors shrink-0">
                    <i class="fas fa-calendar-plus" aria-hidden="true"></i>
                    <span>Ajukan Pemakaian</span>
                </a>
            @endif
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 sm:gap-6 items-start">
        {{-- Kalender Bulanan --}}
        <section class="lg:col-span-7 bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 shadow-sm">
            {{-- Navigasi Bulan (Pure Tailwind, anti-tabrakan DaisyUI .btn) --}}
            <div class="flex items-center justify-between gap-2 pb-3.5 mb-3.5 border-b border-slate-100">
                <a href="{{ route('public.fasilitas.show', ['slug' => $facility->slug, 'year' => $prevDate->year, 'month' => $prevDate->month]) }}"
                    aria-label="Bulan sebelumnya: {{ $prevDate->translatedFormat('F Y') }}"
                    class="inline-flex items-center justify-center gap-1.5 h-9 px-2.5 sm:px-3 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 hover:border-teal-700 text-slate-700 hover:text-teal-800 text-xs font-bold whitespace-nowrap transition-colors shrink-0">
                    <i class="fas fa-chevron-left text-[10px]" aria-hidden="true"></i>
                    <span class="hidden sm:inline">{{ $prevDate->translatedFormat('M Y') }}</span>
                    <span class="sm:hidden">{{ $prevDate->translatedFormat('M') }}</span>
                </a>

                <h2 class="text-sm sm:text-base font-extrabold text-slate-900 tracking-tight text-center whitespace-nowrap truncate">
                    {{ $calendar['month_label'] }}
                </h2>

                <a href="{{ route('public.fasilitas.show', ['slug' => $facility->slug, 'year' => $nextDate->year, 'month' => $nextDate->month]) }}"
                    aria-label="Bulan berikutnya: {{ $nextDate->translatedFormat('F Y') }}"
                    class="inline-flex items-center justify-center gap-1.5 h-9 px-2.5 sm:px-3 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 hover:border-teal-700 text-slate-700 hover:text-teal-800 text-xs font-bold whitespace-nowrap transition-colors shrink-0">
                    <span class="hidden sm:inline">{{ $nextDate->translatedFormat('M Y') }}</span>
                    <span class="sm:hidden">{{ $nextDate->translatedFormat('M') }}</span>
                    <i class="fas fa-chevron-right text-[10px]" aria-hidden="true"></i>
                </a>
            </div>

            <div class="grid grid-cols-7 gap-1 sm:gap-1.5 text-center text-[11px] font-bold text-slate-500 mb-2">
                <div>Sen</div><div>Sel</div><div>Rab</div><div>Kam</div><div>Jum</div><div>Sab</div><div>Min</div>
            </div>

            @php
                $firstDay = \Carbon\Carbon::createFromDate($year, $month, 1);
                $padStart = $firstDay->dayOfWeekIso - 1;
            @endphp
            <div class="grid grid-cols-7 gap-1 sm:gap-1.5" style="font-variant-numeric: tabular-nums;">
                @for($i = 0; $i < $padStart; $i++)
                    <div class="min-h-[46px] sm:min-h-[54px]"></div>
                @endfor
                @foreach($calendar['days'] as $dateStr => $dayData)
                    @php
                        $stateCls = match($dayData['state']) {
                            'blocked' => 'bg-slate-200/90 border-slate-400 text-slate-900',
                            'booked' => 'bg-rose-50 border-rose-300 text-rose-900',
                            'pending' => 'bg-amber-50 border-amber-300 text-amber-900',
                            'maintenance' => 'bg-slate-100 border-slate-200 text-slate-400',
                            default => 'bg-emerald-50/40 border-emerald-200/90 text-slate-800 hover:border-teal-600 hover:bg-emerald-50',
                        };
                        $dotCls = match($dayData['state']) {
                            'blocked' => 'bg-slate-700',
                            'booked' => 'bg-rose-600',
                            'pending' => 'bg-amber-500',
                            default => 'bg-teal-600',
                        };
                        $dayNum = (int) substr($dateStr, 8, 2);
                        $slotCount = count($dayData['slots']);
                        $isToday = ($dateStr === $todayStr);
                    @endphp
                    <button type="button"
                        data-day-date="{{ $dateStr }}"
                        data-day-label="{{ \Carbon\Carbon::parse($dateStr)->translatedFormat('l, d F Y') }}"
                        data-day-slots='@json($dayData["slots"])'
                        onclick="window.selectFacilityDay(this)"
                        aria-label="{{ \Carbon\Carbon::parse($dateStr)->translatedFormat('d F Y') }}{{ $slotCount > 0 ? ' — ' . $slotCount . ' jadwal terpakai' : ' — tersedia' }}"
                        class="js-facility-day-btn min-h-[46px] sm:min-h-[54px] rounded-lg border {{ $stateCls }} {{ $isToday ? 'ring-1 ring-teal-600/80' : '' }} flex flex-col items-center justify-center gap-0.5 py-1 px-0.5 transition-all">
                        <span class="text-xs sm:text-sm font-bold leading-none">{{ $dayNum }}</span>
                        @if($slotCount > 0)
                            <span class="inline-flex items-center gap-0.5 text-[9px] sm:text-[10px] font-bold leading-none mt-0.5">
                                <span class="w-1.5 h-1.5 rounded-full {{ $dotCls }}" aria-hidden="true"></span>
                                <span class="sm:hidden">{{ $slotCount }}</span>
                                <span class="hidden sm:inline">{{ $slotCount }} slot</span>
                            </span>
                        @elseif($isToday)
                            <span class="text-[8px] sm:text-[9px] font-bold text-teal-700 leading-none mt-0.5">Hari ini</span>
                        @endif
                    </button>
                @endforeach
            </div>

            <div class="grid grid-cols-2 sm:flex sm:flex-wrap gap-x-4 gap-y-2 mt-4 pt-3.5 border-t border-slate-100 text-[11px] font-semibold text-slate-600">
                <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-emerald-100 border border-emerald-300 shrink-0"></span> Tersedia</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-amber-100 border border-amber-300 shrink-0"></span> Antrean Verifikasi</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-rose-100 border border-rose-300 shrink-0"></span> Terjadwal (Disetujui)</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-slate-200 border border-slate-400 shrink-0"></span> Diblokir Dinas</span>
            </div>
        </section>

        {{-- Panel Timeline Harian --}}
        <section id="selectedDayPanel" class="lg:col-span-5 bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 shadow-sm scroll-mt-24">
            <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wider mb-1">Timeline Harian</h3>
            <p id="selectedDayLabel" class="text-xs text-slate-500 mb-4">Ketuk salah satu tanggal pada kalender untuk melihat rincian slot.</p>
            <div id="selectedDaySlots" class="space-y-2.5 text-xs text-slate-600">
                <div class="p-4 rounded-xl bg-slate-50 border border-slate-200/80 text-center text-slate-500">
                    Belum ada tanggal dipilih.
                </div>
            </div>
            <div id="selectedDayCtaWrap" class="hidden mt-4 pt-3.5 border-t border-slate-100">
                <a id="selectedDayApplyLink" href="{{ route('public.fasilitas.apply', $facility->slug) }}"
                    class="w-full inline-flex items-center justify-center gap-1.5 py-2.5 px-4 rounded-xl bg-teal-700 hover:bg-teal-800 text-white text-xs sm:text-sm font-bold transition-colors">
                    <span>Ajukan Pemakaian pada Tanggal Ini</span>
                    <i class="fas fa-arrow-right text-[11px]" aria-hidden="true"></i>
                </a>
            </div>
        </section>
    </div>
</div>

<script>
    window.selectFacilityDay = function (btn) {
        var dateStr = btn.getAttribute('data-day-date') || '';
        var dateLabel = btn.getAttribute('data-day-label') || dateStr;
        var slots = [];
        try { slots = JSON.parse(btn.getAttribute('data-day-slots') || '[]'); } catch (e) {}

        document.querySelectorAll('.js-facility-day-btn').forEach(function (el) {
            el.classList.remove('ring-2', 'ring-teal-700', 'ring-offset-1', 'shadow-sm');
        });
        btn.classList.add('ring-2', 'ring-teal-700', 'ring-offset-1', 'shadow-sm');

        var lbl = document.getElementById('selectedDayLabel');
        var box = document.getElementById('selectedDaySlots');
        var ctaWrap = document.getElementById('selectedDayCtaWrap');
        var applyLink = document.getElementById('selectedDayApplyLink');

        if (lbl) lbl.textContent = dateLabel;
        if (box) {
            box.innerHTML = '';
            if (!slots.length) {
                var empty = document.createElement('div');
                empty.className = 'p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 font-semibold leading-relaxed';
                empty.textContent = 'Belum ada jadwal terpakai pada tanggal ini. Seluruh sesi operasional masih terbuka.';
                box.appendChild(empty);
            } else {
                slots.forEach(function (s) {
                    var card = document.createElement('div');
                    card.className = 'p-3.5 rounded-xl bg-slate-50 border border-slate-200';
                    var top = document.createElement('div');
                    top.className = 'flex items-center justify-between gap-2 font-bold text-slate-900';
                    top.style.fontVariantNumeric = 'tabular-nums';
                    var timeEl = document.createElement('span');
                    timeEl.textContent = (s.start_time || '') + '–' + (s.end_time || '') + ' WIB';
                    var stEl = document.createElement('span');
                    stEl.className = 'text-[10px] uppercase tracking-wide px-2 py-0.5 rounded bg-slate-200/80 text-slate-700';
                    stEl.textContent = s.status_label || '';
                    top.appendChild(timeEl);
                    top.appendChild(stEl);
                    var title = document.createElement('div');
                    title.className = 'font-bold text-teal-800 mt-1.5 text-sm';
                    title.textContent = s.event_title || 'Kegiatan Masyarakat';
                    var org = document.createElement('div');
                    org.className = 'text-[11px] text-slate-500 mt-0.5';
                    org.textContent = s.organization_label || 'Kegiatan Masyarakat';
                    card.appendChild(top);
                    card.appendChild(title);
                    card.appendChild(org);
                    box.appendChild(card);
                });
            }
        }
        if (ctaWrap && applyLink && dateStr) {
            applyLink.href = @js(route('public.fasilitas.apply', $facility->slug)) + '?tanggal=' + encodeURIComponent(dateStr);
            ctaWrap.classList.remove('hidden');
        }
        if (window.innerWidth < 1024) {
            var panel = document.getElementById('selectedDayPanel');
            if (panel) panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    };
</script>
@endsection

@extends('layouts.public')

@section('title', 'Jadwal ' . $facility->name . ' — ' . appProfile()->full_region_name)

@section('content')
@php
    $prevDate = \Carbon\Carbon::createFromDate($year, $month, 1)->subMonth();
    $nextDate = \Carbon\Carbon::createFromDate($year, $month, 1)->addMonth();
@endphp
<div class="max-w-6xl mx-auto px-4 sm:px-6 py-8 sm:py-12">
    <div class="mb-4">
        <a href="{{ route('public.fasilitas.index') }}" class="text-xs font-bold text-slate-500 hover:text-teal-700">
            &larr; Kembali ke Katalog Fasilitas
        </a>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden mb-6">
        <div class="h-1 w-full bg-teal-700"></div>
        <div class="p-6 flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
                <span class="text-[10px] font-extrabold uppercase tracking-wider px-2.5 py-0.5 rounded bg-teal-50 text-teal-800 border border-teal-200">{{ $facility->category_label }}</span>
                <h1 class="text-2xl font-extrabold text-slate-900 mt-2">{{ $facility->name }}</h1>
                <p class="text-xs sm:text-sm text-slate-600 mt-1">
                    Jam operasional: <strong>{{ $facility->operating_hours_label }}</strong> · Jeda pembersihan: <strong>{{ $facility->buffer_minutes }} menit</strong> · Minimal pengajuan: <strong>H-{{ $facility->min_lead_days }}</strong>
                </p>
            </div>
            @if($facility->status === \App\Models\Facility::STATUS_AKTIF)
                <a href="{{ route('public.fasilitas.apply', $facility->slug) }}"
                    class="inline-flex items-center justify-center gap-2 px-5 py-3 rounded-xl bg-teal-700 hover:bg-teal-800 text-white text-sm font-bold shrink-0">
                    <i class="fas fa-calendar-plus" aria-hidden="true"></i>
                    <span>Ajukan Pemakaian</span>
                </a>
            @endif
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <section class="lg:col-span-7 bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
            <div class="flex items-center justify-between mb-4">
                <a href="{{ route('public.fasilitas.show', ['slug' => $facility->slug, 'year' => $prevDate->year, 'month' => $prevDate->month]) }}"
                    class="btn btn-xs btn-outline">&larr; {{ $prevDate->translatedFormat('M Y') }}</a>
                <h2 class="text-base font-extrabold text-slate-900">{{ $calendar['month_label'] }}</h2>
                <a href="{{ route('public.fasilitas.show', ['slug' => $facility->slug, 'year' => $nextDate->year, 'month' => $nextDate->month]) }}"
                    class="btn btn-xs btn-outline">{{ $nextDate->translatedFormat('M Y') }} &rarr;</a>
            </div>

            <div class="grid grid-cols-7 gap-1.5 text-center text-[11px] font-bold text-slate-500 mb-2">
                <div>Sen</div><div>Sel</div><div>Rab</div><div>Kam</div><div>Jum</div><div>Sab</div><div>Min</div>
            </div>

            @php
                $firstDay = \Carbon\Carbon::createFromDate($year, $month, 1);
                $padStart = $firstDay->dayOfWeekIso - 1;
            @endphp
            <div class="grid grid-cols-7 gap-1.5">
                @for($i = 0; $i < $padStart; $i++)
                    <div class="h-12"></div>
                @endfor
                @foreach($calendar['days'] as $dateStr => $dayData)
                    @php
                        $stateCls = match($dayData['state']) {
                            'blocked' => 'bg-slate-200 border-slate-400 text-slate-800',
                            'booked' => 'bg-rose-50 border-rose-300 text-rose-900',
                            'pending' => 'bg-amber-50 border-amber-300 text-amber-900',
                            'maintenance' => 'bg-slate-100 border-slate-200 text-slate-400',
                            default => 'bg-emerald-50/50 border-emerald-200 text-slate-800 hover:border-teal-600',
                        };
                        $dayNum = (int) substr($dateStr, 8, 2);
                    @endphp
                    <button type="button"
                        data-day-date="{{ $dateStr }}"
                        data-day-slots='@json($dayData["slots"])'
                        onclick="window.selectFacilityDay(this)"
                        class="h-12 rounded-xl border {{ $stateCls }} flex flex-col items-center justify-center text-xs font-bold transition-colors">
                        <span>{{ $dayNum }}</span>
                        @if(count($dayData['slots']) > 0)
                            <span class="text-[9px] font-semibold">{{ count($dayData['slots']) }} slot</span>
                        @endif
                    </button>
                @endforeach
            </div>

            <div class="flex flex-wrap gap-3 mt-4 pt-3 border-t border-slate-100 text-[11px] font-semibold text-slate-600">
                <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-emerald-100 border border-emerald-300"></span> Tersedia</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-amber-100 border border-amber-300"></span> Antrean Verifikasi</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-rose-100 border border-rose-300"></span> Terjadwal (Disetujui)</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-slate-200 border border-slate-400"></span> Diblokir Dinas</span>
            </div>
        </section>

        <section class="lg:col-span-5 bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
            <h3 class="text-sm font-extrabold text-slate-900 uppercase tracking-wider mb-1">Timeline Harian (Zero-PII)</h3>
            <p id="selectedDayLabel" class="text-xs text-slate-500 mb-4">Klik salah satu tanggal pada kalender untuk melihat rincian slot.</p>
            <div id="selectedDaySlots" class="space-y-2.5 text-xs text-slate-600">
                <div class="p-4 rounded-xl bg-slate-50 border border-slate-200/80 text-center">
                    Belum ada tanggal dipilih.
                </div>
            </div>
            <div id="selectedDayCtaWrap" class="hidden mt-4 pt-3 border-t border-slate-100">
                <a id="selectedDayApplyLink" href="{{ route('public.fasilitas.apply', $facility->slug) }}"
                    class="w-full inline-flex items-center justify-center gap-1.5 py-2.5 px-4 rounded-xl bg-teal-700 hover:bg-teal-800 text-white text-xs font-bold">
                    Ajukan Pemakaian pada Tanggal Ini &rarr;
                </a>
            </div>
        </section>
    </div>
</div>

<script>
    window.selectFacilityDay = function (btn) {
        var dateStr = btn.getAttribute('data-day-date') || '';
        var slots = [];
        try { slots = JSON.parse(btn.getAttribute('data-day-slots') || '[]'); } catch (e) {}

        var lbl = document.getElementById('selectedDayLabel');
        var box = document.getElementById('selectedDaySlots');
        var ctaWrap = document.getElementById('selectedDayCtaWrap');
        var applyLink = document.getElementById('selectedDayApplyLink');

        if (lbl) lbl.textContent = 'Jadwal tanggal: ' + dateStr;
        if (box) {
            box.innerHTML = '';
            if (!slots.length) {
                var empty = document.createElement('div');
                empty.className = 'p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 font-semibold';
                empty.textContent = 'Belum ada jadwal terpakai pada tanggal ini. Seluruh sesi operasional masih terbuka.';
                box.appendChild(empty);
            } else {
                slots.forEach(function (s) {
                    var card = document.createElement('div');
                    card.className = 'p-3 rounded-xl bg-slate-50 border border-slate-200';
                    var top = document.createElement('div');
                    top.className = 'flex items-center justify-between gap-2 font-bold text-slate-900';
                    top.textContent = (s.start_time || '') + '–' + (s.end_time || '') + ' WIB · ' + (s.status_label || '');
                    var title = document.createElement('div');
                    title.className = 'font-bold text-teal-800 mt-1';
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
    };
</script>
@endsection

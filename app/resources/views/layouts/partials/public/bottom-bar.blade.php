@php
    $items = [
        ['icon' => 'home', 'label' => 'BERANDA', 'url' => '/', 'active' => request()->is('/') || request()->is('home')],
        ['icon' => 'landmark', 'label' => 'LAYANAN', 'url' => '#layanan', 'active' => request()->is('layanan*') || request()->is('#layanan'), 'visible' => appProfile()->is_menu_pelayanan_active],
        ['icon' => 'megaphone', 'label' => 'LAPOR', 'ariaLabel' => 'Pengaduan Masyarakat', 'url' => '#pengaduan', 'active' => false, 'isAction' => true, 'visible' => appProfile()->is_menu_pengaduan_active],
        ['icon' => 'bar-chart', 'label' => 'STATISTIK', 'url' => route('landing.statistik.index'), 'active' => request()->is('statistik*'), 'visible' => appProfile()->is_menu_statistik_active],
        ['icon' => 'newspaper', 'label' => 'BERITA', 'url' => '#berita', 'active' => request()->is('berita*') || request()->is('#berita'), 'visible' => appProfile()->is_menu_berita_active],
        ['icon' => 'store', 'label' => 'UMKM', 'url' => route('economy.index'), 'active' => request()->is('ekonomi*'), 'visible' => appProfile()->is_menu_umkm_active],
    ];
    $activeColor = 'text-[#047857]';
    $inactiveColor = 'text-slate-600';
    $svgIcons = [
        'home' => '<path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>',
        'landmark' => '<line x1="3" y1="22" x2="21" y2="22"/><line x1="6" y1="18" x2="6" y2="11"/><line x1="10" y1="18" x2="10" y2="11"/><line x1="14" y1="18" x2="14" y2="11"/><line x1="18" y1="18" x2="18" y2="11"/><polygon points="12 2 20 7 4 7"/>',
        'megaphone' => '<path d="m3 11 18-5v12L3 14v-3z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/>',
        'bar-chart' => '<line x1="12" y1="20" x2="12" y2="10"/><line x1="18" y1="20" x2="18" y2="4"/><line x1="6" y1="20" x2="6" y2="16"/>',
        'newspaper' => '<path d="M4 22h16a2 2 0 0 0 2-2V4a2 2 0 0 0-2-2H8a2 2 0 0 0-2 2v16a2 2 0 0 1-2 2Zm0 0a2 2 0 0 1-2-2v-9c0-1.1.9-2 2-2h2"/><path d="M18 14h-8"/><path d="M15 18h-5"/><path d="M10 6h8v4h-8V6Z"/>',
        'store' => '<path d="m2 7 4.41-4.41A2 2 0 0 1 7.83 2h8.34a2 2 0 0 1 1.42.59L22 7"/><path d="M4 12v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8"/><path d="M15 22v-4a2 2 0 0 0-2-2h-2a2 2 0 0 0-2 2v4"/><path d="M2 7h20"/>',
    ];
@endphp

<nav aria-label="Navigasi Bawah" class="fixed bottom-0 left-0 right-0 z-[100] lg:hidden bg-white border-t border-slate-200 pb-safe">
    <div class="grid grid-cols-6 min-h-16 w-full max-w-lg mx-auto">
        @foreach($items as $item)
            @php
                $visible = $item['visible'] ?? true;
                if (!$visible) continue;
                $path = $svgIcons[$item['icon']] ?? $svgIcons['home'];
            @endphp

            @if(isset($item['isAction']) && $item['isAction'])
            <button type="button"
               onclick="const m=document.getElementById('complaintModal'); if(m && m.showModal) m.showModal();"
               aria-label="{{ $item['ariaLabel'] ?? ucfirst(strtolower($item['label'])) }}"
               class="flex flex-col items-center justify-center relative min-h-[48px] min-w-0 px-0.5 py-1.5 transition-colors duration-150 active:bg-slate-100">
                <span class="flex flex-col items-center gap-1 max-w-full">
                    <svg class="civic-icon {{ $inactiveColor }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $path !!}</svg>
                    <span class="text-[9px] font-bold uppercase tracking-tight leading-none truncate max-w-full {{ $inactiveColor }}">
                        {{ $item['label'] }}
                    </span>
                </span>
            </button>
            @else
            <a href="{{ $item['url'] }}"
               @if($item['active']) aria-current="page" @endif
               class="flex flex-col items-center justify-center relative min-h-[48px] min-w-0 px-0.5 py-1.5 transition-colors duration-150 active:bg-slate-100">
                @if($item['active'])
                    <span class="absolute top-0 inset-x-3 h-0.5 bg-[#047857]" aria-hidden="true"></span>
                @endif
                <span class="flex flex-col items-center gap-1 max-w-full">
                    <svg class="civic-icon {{ $item['active'] ? $activeColor : $inactiveColor }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $path !!}</svg>
                    <span class="text-[9px] font-bold uppercase tracking-tight leading-none truncate max-w-full {{ $item['active'] ? $activeColor : $inactiveColor }}">
                        {{ $item['label'] }}
                    </span>
                </span>
            </a>
            @endif
        @endforeach
    </div>
</nav>

<style>
    .pb-safe {
        padding-bottom: env(safe-area-inset-bottom);
    }
</style>

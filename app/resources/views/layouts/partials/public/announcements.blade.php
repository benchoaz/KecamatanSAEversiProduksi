@if(isset($publicAnnouncements) && $publicAnnouncements->count() > 0)
    @php
        $tickerSpeed = \App\Models\Announcement::resolveCollectionTickerSpeed($publicAnnouncements);
        $tickerSpeedLabel = \App\Models\Announcement::TICKER_SPEED_SHORT_LABELS[$tickerSpeed] ?? 'Lambat';
        $tickerDuration = \App\Models\Announcement::estimateTickerDurationSeconds(
            $publicAnnouncements->pluck('content')->implode(' '),
            $tickerSpeed,
            $publicAnnouncements->count()
        );
    @endphp
    <div
        class="js-ticker-container relative bg-gradient-to-r from-slate-900 via-slate-800 to-slate-900 border-b border-slate-700 overflow-hidden z-40">
        <div class="absolute inset-0 bg-[url('https://www.transparenttextures.com/patterns/carbon-fibre.png')] opacity-10">
        </div>
        <div class="container mx-auto max-w-7xl flex items-center h-10">
            <!-- Label -->
            <div
                class="relative z-10 flex items-center h-full bg-rose-600 px-6 transform -skew-x-12 -ml-4 shadow-lg shadow-rose-900/50">
                <div
                    class="transform skew-x-12 flex items-center gap-2 text-white font-black text-[10px] uppercase tracking-widest">
                    <span class="animate-pulse w-2 h-2 bg-white rounded-full"></span>
                    Info
                </div>
            </div>

            <!-- Ticker Content -->
            <div class="flex-1 overflow-hidden relative h-full flex items-center pl-6">
                <div class="ticker-wrap w-full">
                    <div class="ticker-move js-announcement-ticker hover:pause-animation"
                        data-ticker-speed="{{ $tickerSpeed }}"
                        style="--ticker-duration: {{ $tickerDuration }}s;">
                        <div class="ticker-group">
                            @foreach($publicAnnouncements as $ann)
                                <div class="inline-flex items-center mx-8 group cursor-pointer"
                                    data-bot-query="{{ $ann->content }}"
                                    onclick="openBotWithQuery(this.dataset.botQuery)">
                                    <span class="text-rose-400 mr-2 text-xs"><i class="fas fa-chevron-right"></i></span>
                                    <span class="text-xs font-bold text-slate-300 group-hover:text-white transition-colors">
                                        {{ $ann->content }}
                                    </span>
                                    <span
                                        class="ml-3 text-[9px] font-bold text-slate-500 border border-slate-700 px-1.5 rounded bg-slate-800/50">{{ $ann->created_at->diffForHumans() }}</span>
                                </div>
                            @endforeach
                        </div>
                        <!-- Duplicate for seamless infinite scroll -->
                        <div class="ticker-group" aria-hidden="true">
                            @foreach($publicAnnouncements as $ann)
                                <div class="inline-flex items-center mx-8 group cursor-pointer"
                                    data-bot-query="{{ $ann->content }}"
                                    onclick="openBotWithQuery(this.dataset.botQuery)">
                                    <span class="text-rose-400 mr-2 text-xs"><i class="fas fa-chevron-right"></i></span>
                                    <span class="text-xs font-bold text-slate-300 group-hover:text-white transition-colors">
                                        {{ $ann->content }}
                                    </span>
                                    <span
                                        class="ml-3 text-[9px] font-bold text-slate-500 border border-slate-700 px-1.5 rounded bg-slate-800/50">{{ $ann->created_at->diffForHumans() }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>

            <!-- Speed Switcher -->
            <button type="button" onclick="window.besukCycleTickerSpeed(this)"
                aria-label="Kecepatan teks berjalan: {{ $tickerSpeedLabel }}. Klik untuk mengganti kecepatan."
                title="Ubah kecepatan teks berjalan (Lambat / Normal / Cepat)"
                class="z-10 hidden sm:inline-flex items-center gap-1.5 text-[10px] font-bold text-slate-300 hover:text-white border border-slate-700/80 bg-slate-800/80 rounded-md px-2 py-1 mr-1 transition-colors shrink-0">
                <i class="fas fa-gauge-high text-[9px] text-rose-400"></i>
                <span class="js-ticker-speed-label">{{ $tickerSpeedLabel }}</span>
            </button>

            <!-- Close Button -->
            <button type="button" onclick="this.parentElement.parentElement.remove()"
                aria-label="Tutup pengumuman"
                class="z-10 px-4 text-slate-500 hover:text-white transition-colors">
                <i class="fas fa-times text-xs"></i>
            </button>
        </div>
    </div>
    @include('layouts.partials.ticker-speed-script')
@endif

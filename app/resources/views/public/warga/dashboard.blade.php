@extends('layouts.seller')

@section('title', 'Beranda UMKM')

@section('content')
<div class="space-y-8 pb-10">
    
    <!-- TOP SECTION: Welcome & Quick Stats -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Hero Welcome -->
        <div class="lg:col-span-2 bg-white rounded-[2.5rem] p-8 md:p-10 border border-slate-100 shadow-sm relative overflow-hidden group">
            <div class="absolute top-0 right-0 w-64 h-64 bg-blue-50 rounded-full blur-3xl -translate-y-1/2 translate-x-1/2 opacity-50 group-hover:bg-blue-100 transition-colors duration-700"></div>
            
            <div class="relative z-10">
                <div class="flex items-center gap-3 mb-6">
                    <span class="px-4 py-1.5 bg-blue-50 text-blue-600 text-[10px] font-black uppercase tracking-widest rounded-full border border-blue-100">Pemilik Toko Terverifikasi</span>
                </div>
                
                <div class="flex items-start justify-between gap-6">
                    <div>
                        <h2 class="text-4xl md:text-5xl font-black text-slate-900 leading-tight">Halo, {{ $userName }}</h2>
                        <p class="text-slate-500 font-medium mt-4 max-w-md leading-relaxed">Selamat datang kembali! Lapak Anda terpantau aman hari ini. Siap untuk melayani pesanan baru?</p>
                        
                        <div class="flex items-center gap-6 mt-8">
                            <div class="flex items-center gap-3 bg-slate-50 px-4 py-2 rounded-2xl border border-slate-100">
                                <i class="fab fa-whatsapp text-emerald-500 text-lg"></i>
                                <span class="text-xs font-bold text-slate-600">+{{ $phone }}</span>
                            </div>
                        </div>
                    </div>
                    <div class="hidden md:block">
                        <div class="w-32 h-32 bg-slate-100 rounded-[2.5rem] overflow-hidden border-4 border-white shadow-lg">
                            <img src="https://ui-avatars.com/api/?name={{ urlencode($userName) }}&background=0D8ABC&color=fff&size=200" alt="Avatar" class="w-full h-full object-cover">
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Sales Today Chart (Real Data) -->
        <div class="bg-white rounded-[2.5rem] p-8 border border-slate-100 shadow-sm flex flex-col">
            @php
                $salesDiffPct = $salesYesterday > 0
                    ? round((($salesToday - $salesYesterday) / $salesYesterday) * 100)
                    : ($salesToday > 0 ? 100 : 0);
            @endphp
            <div class="flex items-center justify-between mb-6">
                <div>
                    <h3 class="text-sm font-black text-slate-800">Penjualan Hari Ini</h3>
                    <p class="text-[10px] font-bold text-slate-400 mt-1 uppercase tracking-widest">Data 7 hari terakhir</p>
                </div>
                @if($primaryUmkm)
                    <div class="px-3 py-1 {{ $primaryUmkm->is_on_holiday ? 'bg-rose-50 text-rose-600' : 'bg-emerald-50 text-emerald-600' }} rounded-full text-[9px] font-black uppercase tracking-tighter">
                        {{ $primaryUmkm->is_on_holiday ? 'Sedang Libur' : 'Sedang Buka' }}
                    </div>
                @endif
            </div>
            
            <div class="flex-1 flex flex-col justify-center">
                <div class="text-3xl font-black text-slate-900 mb-2">Rp {{ number_format($salesToday, 0, ',', '.') }}</div>
                <div class="text-xs font-bold {{ $salesDiffPct >= 0 ? 'text-emerald-500' : 'text-rose-500' }} flex items-center gap-1">
                    <i class="fas {{ $salesDiffPct >= 0 ? 'fa-arrow-up' : 'fa-arrow-down' }}"></i>
                    {{ $salesDiffPct >= 0 ? '+' : '' }}{{ $salesDiffPct }}% dari kemarin
                </div>
                <div class="h-24 mt-6">
                    <canvas id="miniChart"></canvas>
                </div>
            </div>
        </div>
    </div>

    <!-- MIDDLE SECTION: Assets & Charts -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
        
        <!-- Lapak & Bisnis List -->
        <div class="lg:col-span-2 space-y-6">
            <div class="flex items-center justify-between px-2">
                <h3 class="font-black text-xl text-slate-800">Lapak & Bisnis Saya</h3>
                <a href="{{ route('umkm_rakyat.create') }}" class="text-[10px] font-black text-blue-600 hover:underline uppercase tracking-widest flex items-center gap-2">
                    <i class="fas fa-plus-circle"></i> Tambah Baru
                </a>
            </div>

            @if(count($allAssets) > 0)
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                @foreach($allAssets as $asset)
                    @php 
                        $item = $asset['data'];
                        $type = $asset['type'];
                        $name = $type === 'umkm' ? $item->nama_usaha : ($type === 'jasa' ? $item->job_title : $item->name);
                        $opStatus = $item->operational_status;
                        $manageUrl = match($type) {
                            'umkm' => route('umkm_rakyat.manage.seller.dashboard', $item->manage_token),
                            'jasa' => route('portal_warga.bridge.jasa', $item->id),
                            default => route('economy.produk.show', $item->id),
                        };
                        $manageLabel = match($type) {
                            'umkm' => 'Atur Toko & Produk',
                            'jasa' => 'Atur Profil Jasa',
                            default => 'Lihat Detail Produk',
                        };
                        $manageIcon = match($type) {
                            'umkm' => 'fa-box-open',
                            'jasa' => 'fa-briefcase',
                            default => 'fa-eye',
                        };
                        $products = $type === 'umkm_local' ? explode(',', $item->product) : [];
                    @endphp
                    
                    <div class="bg-white rounded-[2.5rem] p-6 shadow-sm border border-slate-100 hover:shadow-xl hover:shadow-blue-900/5 transition-all group">
                        <div class="flex items-center gap-4 mb-6">
                            <div class="w-16 h-16 {{ $opStatus['bg'] }} {{ $opStatus['text'] }} rounded-2xl flex items-center justify-center text-2xl shadow-inner border-2 border-white">
                                <i class="fas {{ $opStatus['icon'] }}"></i>
                            </div>
                            <div class="min-w-0">
                                <h4 class="text-lg font-black text-slate-800 leading-tight truncate">{{ $name }}</h4>
                                <span class="text-[9px] font-black px-2 py-0.5 rounded-full {{ $opStatus['bg'] }} {{ $opStatus['text'] }} uppercase tracking-wider">{{ $opStatus['label'] }}</span>
                            </div>
                        </div>

                        <div class="mb-6">
                            <a href="{{ $manageUrl }}" class="w-full flex items-center justify-center gap-3 py-4 bg-slate-900 text-white rounded-2xl font-black text-[11px] uppercase tracking-[0.2em] shadow-xl shadow-slate-900/20 hover:bg-slate-800 transition-all">
                                <i class="fas {{ $manageIcon }} opacity-50 text-base"></i> {{ $manageLabel }}
                            </a>
                        </div>

                        <a href="{{ match($type) { 'umkm' => route('umkm_rakyat.show', $item->slug), 'jasa' => route('economy.show', $item->id), 'umkm_local' => route('economy.produk.show', $item->id), default => '#' } }}" target="_blank" class="text-[9px] font-bold text-slate-400 hover:text-blue-600 uppercase tracking-widest flex items-center justify-center gap-2 border-t border-slate-50 pt-4">
                            <i class="fas fa-eye text-[10px]"></i> Lihat Lapak Publik
                        </a>
                    </div>
                @endforeach
            </div>
            @else
            <div class="bg-white rounded-[2.5rem] p-12 text-center border-2 border-dashed border-slate-100">
                <div class="w-20 h-20 bg-slate-50 rounded-full flex items-center justify-center mx-auto mb-6 text-slate-300">
                    <i class="fas fa-store-alt-slash text-3xl"></i>
                </div>
                <h4 class="text-lg font-black text-slate-800 mb-2">Belum Ada Lapak</h4>
                <p class="text-xs text-slate-500 font-medium mb-8">Daftarkan usaha Anda sekarang.</p>
                <a href="{{ route('umkm_rakyat.create') }}" class="inline-flex py-4 px-8 bg-blue-600 text-white rounded-2xl font-black text-xs shadow-lg shadow-blue-200">
                    Daftar UMKM Baru
                </a>
            </div>
            @endif
        </div>

        <!-- Order Status / Distribution -->
        <div class="space-y-6">
            <h3 class="font-black text-xl text-slate-800 px-2">Status Pesanan</h3>
            <div class="bg-white rounded-[2.5rem] p-8 border border-slate-100 shadow-sm">
                <div class="h-64">
                    <canvas id="statusChart"></canvas>
                </div>
                
                <div class="mt-8 space-y-4">
                    <div class="flex items-center justify-between text-xs font-bold">
                        <div class="flex items-center gap-2">
                            <div class="w-3 h-3 bg-blue-600 rounded-full"></div>
                            <span class="text-slate-500">Menunggu</span>
                        </div>
                        <span class="text-slate-800">{{ $orderStats['pending'] }} Pesanan</span>
                    </div>
                    <div class="flex items-center justify-between text-xs font-bold">
                        <div class="flex items-center gap-2">
                            <div class="w-3 h-3 bg-amber-500 rounded-full"></div>
                            <span class="text-slate-500">Diproses</span>
                        </div>
                        <span class="text-slate-800">{{ $orderStats['processed'] }} Pesanan</span>
                    </div>
                    <div class="flex items-center justify-between text-xs font-bold">
                        <div class="flex items-center gap-2">
                            <div class="w-3 h-3 bg-emerald-500 rounded-full"></div>
                            <span class="text-slate-500">Selesai</span>
                        </div>
                        <span class="text-slate-800">{{ $orderStats['completed'] }} Pesanan</span>
                    </div>
                </div>
            </div>

            <!-- Social Media Promotion Card (Real Blasting Stats + Opt-in Toggle + Self-Service Pack) -->
            @if($primaryUmkm)
                @php
                    $latestCampaign = $promoStats['latest_campaign'] ?? null;
                    $captions = $latestCampaign?->captions ?? [];
                    $byPlatform = $promoStats['by_platform'] ?? [];
                @endphp
                <div class="bg-gradient-to-br from-slate-800 to-slate-900 rounded-[2.5rem] p-7 text-white shadow-xl shadow-slate-900/10 space-y-5">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h4 class="text-lg font-black leading-tight">Promosi Medsos Kecamatan</h4>
                            <p class="text-[11px] font-medium text-slate-400 mt-1">
                                Rotasi gratis FB, IG & TikTok resmi Kecamatan.
                            </p>
                        </div>
                        <span class="px-2.5 py-1 rounded-full text-[9px] font-black uppercase tracking-wider {{ $primaryUmkm->allow_social_promo ? 'bg-emerald-500/20 text-emerald-300' : 'bg-rose-500/20 text-rose-300' }}">
                            {{ $primaryUmkm->allow_social_promo ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </div>

                    <div class="grid grid-cols-2 gap-3 text-center">
                        <div class="bg-white/5 rounded-2xl p-3 border border-white/10">
                            <div class="text-xl font-black text-white">{{ (int) ($primaryUmkm->blast_count ?? 0) }}x</div>
                            <div class="text-[9px] font-bold text-slate-400 uppercase tracking-wider mt-0.5">Tayang</div>
                        </div>
                        <div class="bg-white/5 rounded-2xl p-3 border border-white/10">
                            <div class="text-xl font-black text-emerald-300">{{ $promoStats['total_wa_clicks'] }}</div>
                            <div class="text-[9px] font-bold text-slate-400 uppercase tracking-wider mt-0.5">Klik WA</div>
                        </div>
                    </div>

                    <div class="flex items-center justify-between text-[11px] text-slate-300 bg-white/5 rounded-2xl px-4 py-2.5 border border-white/10">
                        <span>Total Dilihat</span>
                        <span class="font-black text-white">{{ $promoStats['total_views'] }} klik</span>
                    </div>

                    <div class="text-[10px] text-slate-400 flex items-center justify-between">
                        <span>Terakhir dipromosikan</span>
                        <span class="font-bold text-slate-200">
                            {{ $primaryUmkm->last_blasted_at ? $primaryUmkm->last_blasted_at->translatedFormat('d M Y') : 'Menunggu antrean' }}
                        </span>
                    </div>

                    @if(!empty($byPlatform))
                        <div class="flex flex-wrap gap-1.5">
                            @foreach($byPlatform as $src => $cnt)
                                <span class="px-2.5 py-1 bg-white/10 rounded-lg text-[10px] font-bold text-slate-200">
                                    {{ strtoupper(str_replace('_', ' ', $src)) }}: {{ $cnt }}
                                </span>
                            @endforeach
                        </div>
                    @endif

                    <form action="{{ route('portal_warga.promo_toggle') }}" method="POST">
                        @csrf
                        <input type="hidden" name="umkm_id" value="{{ $primaryUmkm->id }}">
                        <input type="hidden" name="allow_social_promo" value="{{ $primaryUmkm->allow_social_promo ? 0 : 1 }}">
                        <button type="submit" class="w-full py-3 {{ $primaryUmkm->allow_social_promo ? 'bg-white/10 hover:bg-white/20 text-white border border-white/20' : 'bg-emerald-500 hover:bg-emerald-600 text-slate-950' }} rounded-2xl text-[10px] font-black uppercase tracking-[0.15em] transition-all">
                            {{ $primaryUmkm->allow_social_promo ? 'Nonaktifkan Sementara' : 'Ikutkan Promosi Gratis' }}
                        </button>
                    </form>

                    @if($latestCampaign)
                        <div class="pt-4 border-t border-white/10 space-y-3">
                            <p class="text-[10px] font-black text-slate-300 uppercase tracking-wider">Materi Siap Posting Mandiri</p>
                            <div class="grid grid-cols-2 gap-2">
                                @if($latestCampaign->poster_square_path)
                                    <a href="{{ asset('storage/'.$latestCampaign->poster_square_path) }}" download class="py-2.5 px-3 bg-blue-500/20 hover:bg-blue-500/30 border border-blue-400/30 text-blue-200 rounded-xl text-[10px] font-bold text-center transition-colors">
                                        <i class="fas fa-download mr-1"></i> Poster 1:1
                                    </a>
                                @endif
                                @if($latestCampaign->poster_vertical_path)
                                    <a href="{{ asset('storage/'.$latestCampaign->poster_vertical_path) }}" download class="py-2.5 px-3 bg-pink-500/20 hover:bg-pink-500/30 border border-pink-400/30 text-pink-200 rounded-xl text-[10px] font-bold text-center transition-colors">
                                        <i class="fas fa-download mr-1"></i> Poster 9:16
                                    </a>
                                @endif
                            </div>

                            <div class="grid grid-cols-2 gap-2">
                                @foreach(['whatsapp' => 'WA Status', 'instagram' => 'Caption IG', 'facebook' => 'Caption FB', 'tiktok' => 'Caption TikTok'] as $key => $label)
                                    @if(!empty($captions[$key]))
                                        <button type="button" onclick="copyPromoText(this)" data-copy="{{ $captions[$key] }}" class="py-2 px-3 bg-white/10 hover:bg-white/20 rounded-xl text-[10px] font-bold text-slate-200 transition-colors">
                                            <i class="fas fa-copy mr-1"></i> {{ $label }}
                                        </button>
                                    @endif
                                @endforeach
                            </div>

                            @if(!empty($latestCampaign->tiktok_video_script))
                                <button type="button" onclick="copyPromoText(this)" data-copy="{{ $latestCampaign->tiktok_video_script }}" class="w-full py-2 px-3 bg-amber-500/20 hover:bg-amber-500/30 border border-amber-400/30 text-amber-200 rounded-xl text-[10px] font-bold transition-colors">
                                    <i class="fas fa-video mr-1"></i> Salin Skrip Video 15 Detik
                                </button>
                            @endif
                        </div>
                    @endif
                </div>
            @endif
        </div>

    </div>
</div>
@endsection

@section('extra_js')
<script>
    function copyPromoText(btn) {
        const text = btn.getAttribute('data-copy') || '';
        const original = btn.innerHTML;
        navigator.clipboard.writeText(text).then(() => {
            btn.innerHTML = '<i class="fas fa-check mr-1"></i> Tersalin!';
            setTimeout(() => { btn.innerHTML = original; }, 1800);
        });
    }

    // Mini Chart for Sales (Real 7-day data)
    const miniCtx = document.getElementById('miniChart').getContext('2d');
    new Chart(miniCtx, {
        type: 'line',
        data: {
            labels: @json($salesChartLabels),
            datasets: [{
                data: @json($salesChartValues),
                borderColor: '#10b981',
                borderWidth: 3,
                tension: 0.4,
                pointRadius: 2,
                fill: true,
                backgroundColor: (context) => {
                    const gradient = context.chart.ctx.createLinearGradient(0, 0, 0, 100);
                    gradient.addColorStop(0, 'rgba(16, 185, 129, 0.2)');
                    gradient.addColorStop(1, 'rgba(16, 185, 129, 0)');
                    return gradient;
                }
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: { x: { display: false }, y: { display: false } }
        }
    });

    // Status Distribution Chart (Real order counts)
    const statusCtx = document.getElementById('statusChart').getContext('2d');
    new Chart(statusCtx, {
        type: 'bar',
        data: {
            labels: ['Menunggu', 'Diproses', 'Selesai'],
            datasets: [{
                label: 'Pesanan',
                data: [
                    {{ (int) $orderStats['pending'] }},
                    {{ (int) $orderStats['processed'] }},
                    {{ (int) $orderStats['completed'] }}
                ],
                backgroundColor: ['#2563eb', '#f59e0b', '#10b981'],
                borderRadius: 10
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                x: { grid: { display: false } },
                y: { beginAtZero: true, grid: { borderDash: [5, 5] }, ticks: { precision: 0 } }
            }
        }
    });
</script>
@endsection

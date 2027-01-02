
<nav aria-label="Navigasi Utama" class="navbar bg-white/95 backdrop-blur-xl shadow-sm px-3 md:px-6 py-2 sticky top-0 z-50 border-b border-slate-100">
    <div class="navbar-start flex items-center">
        <!-- Mobile Drawer Toggle -->
        <div class="dropdown lg:hidden mr-2">
            <button type="button" tabindex="0" aria-label="Buka menu navigasi" aria-haspopup="true" class="btn btn-ghost btn-circle text-teal-700 min-w-[44px] min-h-[44px]">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h8m-8 6h16" />
                </svg>
            </button>
            <ul tabindex="0" class="menu menu-sm dropdown-content mt-3 z-[1] p-2 shadow-xl bg-white rounded-2xl w-64 border border-teal-50">
                <div class="px-4 py-3 mb-2 border-b border-slate-50">
                    <span class="text-[10px] font-black uppercase tracking-[0.2em] text-teal-600">Menu Navigasi</span>
                </div>
                <li><a href="/" class="py-3 font-bold {{ request()->is('/') ? 'text-teal-600 bg-teal-50' : 'text-slate-600' }}">Beranda</a></li>
                
                @if(appProfile()->is_menu_pelayanan_active)
                <li><a href="{{ request()->is('/') ? '#layanan' : '/#layanan' }}" class="py-3 font-bold text-slate-600">Layanan</a></li>
                @endif

                @if(\Illuminate\Support\Facades\Route::has('public.fasilitas.index') && app(\App\Services\Facility\FacilityScheduleService::class)->isModuleActive())
                <li><a href="{{ route('public.fasilitas.index') }}" class="py-3 font-bold {{ request()->is('fasilitas*') ? 'text-teal-600 bg-teal-50' : 'text-slate-600' }}">Fasilitas</a></li>
                @endif
                
                @if(appProfile()->is_menu_umkm_active)
                <li><a href="{{ route('economy.index') }}" class="py-3 font-bold {{ request()->is('ekonomi*') ? 'text-teal-600 bg-teal-50' : 'text-slate-600' }}">Pusat Ekonomi</a></li>
                @endif
                
                @if(appProfile()->is_menu_statistik_active)
                <li><a href="{{ route('landing.statistik.index') }}" class="py-3 font-bold {{ request()->is('statistik*') ? 'text-teal-600 bg-teal-50' : 'text-slate-600' }}">Statistik</a></li>
                @endif
                
                @if(appProfile()->is_menu_berita_active)
                <li><a href="{{ request()->is('/') ? '#berita' : '/#berita' }}" class="py-3 font-bold text-slate-600">Berita</a></li>
                @endif
                
                <div class="mt-4 pt-4 border-t border-slate-50">
                    @if(appProfile()->is_menu_pengaduan_active)
                    <button type="button" onclick="const m=document.getElementById('complaintModal'); if(m){m.showModal();}else{window.location.href='/#pengaduan';}" class="btn btn-sm btn-error btn-outline w-full rounded-xl">
                        <i class="fas fa-exclamation-circle"></i> Lapor!
                    </button>
                    @endif
                </div>
            </ul>
        </div>

        <a href="/" class="flex items-center gap-3">
            @if(appProfile()->logo_path)
                <img src="{{ asset('storage/' . appProfile()->logo_path) }}?v={{ file_exists(storage_path('app/public/' . appProfile()->logo_path)) ? filemtime(storage_path('app/public/' . appProfile()->logo_path)) : time() }}"
                    alt="Logo {{ appProfile()->region_name }}"
                    class="h-10 md:h-14 lg:h-16 w-auto object-contain flex-shrink-0 transition-transform hover:scale-105">
            @else
                <div
                    class="w-12 h-12 bg-gradient-to-br from-teal-500 to-teal-600 rounded-xl flex items-center justify-center shadow-lg flex-shrink-0 border border-white/20">
                    <i class="fas fa-landmark text-white text-xl"></i>
                </div>
            @endif
            <div>
                <div class="text-[10px] md:text-xs font-black text-[#003366] uppercase tracking-wide leading-tight">
                    {{ strtoupper(appProfile()->full_region_name) }}
                </div>
                <div class="text-[8px] md:text-[10px] text-slate-500 font-medium tracking-wider">{{ appProfile()->app_name }}</div>
            </div>
        </a>
    </div>
    <div class="navbar-center hidden lg:flex">
        <ul class="menu menu-horizontal px-1 gap-1">
            <li><a href="/"
                    class="text-sm font-medium {{ request()->is('/') ? 'text-teal-600 bg-teal-50' : 'text-gray-600 hover:text-teal-600 hover:bg-teal-50' }} rounded-lg">Beranda</a>
            </li>
            @if(appProfile()->is_menu_pelayanan_active)
            <li><a href="{{ request()->is('/') ? '#layanan' : '/#layanan' }}"
                    class="text-sm font-medium text-gray-600 hover:text-teal-600 hover:bg-teal-50 rounded-lg">Layanan</a>
            </li>
            @endif

            @if(\Illuminate\Support\Facades\Route::has('public.fasilitas.index') && app(\App\Services\Facility\FacilityScheduleService::class)->isModuleActive())
            <li><a href="{{ route('public.fasilitas.index') }}"
                    class="text-sm font-medium {{ request()->is('fasilitas*') ? 'text-teal-600 bg-teal-50' : 'text-gray-600 hover:text-teal-600 hover:bg-teal-50' }} rounded-lg">Fasilitas</a>
            </li>
            @endif
            
            @if(appProfile()->is_menu_umkm_active)
            <li><a href="{{ route('economy.index') }}"
                    class="text-sm font-medium {{ request()->is('ekonomi*') ? 'text-teal-600 bg-teal-50' : 'text-gray-600 hover:text-teal-600 hover:bg-teal-50' }} rounded-lg">Pusat
                    Ekonomi</a>
            </li>
            @endif
            
            @if(appProfile()->is_menu_statistik_active)
            <li>
                <a href="{{ route('landing.statistik.index') }}"
                    class="text-sm font-medium {{ request()->is('statistik*') ? 'text-teal-600 bg-teal-50' : 'text-gray-600 hover:text-teal-600 hover:bg-teal-50' }} rounded-lg">
                    Statistik
                </a>
            </li>
            @endif
            
            @if(appProfile()->is_menu_berita_active)
            <li><a href="{{ request()->is('/') ? '#berita' : '/#berita' }}"
                    class="text-sm font-medium text-gray-600 hover:text-teal-600 hover:bg-teal-50 rounded-lg">Berita</a>
            </li>
            @endif
        </ul>
    </div>
    <div class="navbar-end gap-2">

        @if(appProfile()->is_menu_pengaduan_active)
        <button type="button" onclick="const m=document.getElementById('complaintModal'); if(m){m.showModal();}else{window.location.href='/#pengaduan';}"
            class="btn btn-sm bg-rose-50 hover:bg-rose-700 text-rose-700 hover:text-white border border-rose-200 hidden lg:flex rounded-lg px-4 font-bold transition-colors gap-1.5">
            <svg class="civic-icon" style="width:16px;height:16px" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
            <span>Lapor!</span>
        </button>
        @endif
        <div class="hidden lg:block w-px h-6 bg-slate-200 mx-1"></div>
        
        <!-- Mobile Portal Admin Icon -->
        <a href="{{ route('login') }}"
            aria-label="Masuk ke Portal Admin"
            title="Portal Admin"
            class="lg:hidden btn btn-ghost btn-circle text-emerald-800 transition-colors min-w-[44px] min-h-[44px]">
            <svg class="civic-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" x2="3" y1="12" y2="12"/></svg>
        </a>

        <!-- Desktop Portal Admin Button -->
        <a href="{{ route('login') }}"
            class="hidden lg:flex btn btn-sm bg-teal-700 hover:bg-teal-800 text-white border-0 rounded-xl px-6 font-black shadow-lg shadow-teal-900/10 transition-all">
            Portal Admin
        </a>
    </div>
</nav>
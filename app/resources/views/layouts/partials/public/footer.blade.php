@php
    $profile = appProfile();
    $regionFull = $profile->full_region_name ?: trim(ucfirst((string) $profile->region_level).' '.$profile->region_name);
    $hasSocial = $profile->facebook_url || $profile->instagram_url || $profile->youtube_url || $profile->x_url;
@endphp

<footer class="bg-slate-950 text-slate-200 pt-16 pb-28 lg:pb-12 border-t border-slate-800">
    <div class="container mx-auto max-w-7xl px-6">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-12 gap-10 pb-12 border-b border-slate-800/80">
            <!-- Col 1: Identitas Instansi -->
            <div class="lg:col-span-5 space-y-5">
                <div class="flex items-center gap-4">
                    @if($profile->logo_path)
                        <img src="{{ asset('storage/' . $profile->logo_path) }}"
                            class="w-14 h-14 object-contain shrink-0"
                            alt="Logo {{ $regionFull }}">
                    @endif
                    <div>
                        <h2 class="text-white font-bold text-xl leading-tight tracking-normal">
                            {{ strtoupper($regionFull) }}
                        </h2>
                        @if($profile->tagline)
                            <p class="text-xs text-emerald-400 font-medium tracking-wide mt-1">
                                {{ $profile->tagline }}
                            </p>
                        @endif
                    </div>
                </div>

                <p class="text-sm leading-relaxed text-slate-300 max-w-md">
                    <span class="text-white font-semibold">{{ $profile->app_name }}</span> — Portal informasi dan layanan administrasi publik resmi Pemerintah {{ $regionFull }}, Kabupaten Probolinggo.
                </p>

                @if($hasSocial)
                    <div class="pt-1">
                        <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-300 mb-3">Media Sosial Resmi</div>
                        <div class="flex items-center gap-2.5">
                            @if($profile->facebook_url)
                                <a href="{{ $profile->facebook_url }}" target="_blank" rel="noopener noreferrer"
                                    class="w-9 h-9 rounded-lg border border-slate-700 bg-slate-900 flex items-center justify-center text-slate-200 hover:text-white hover:border-slate-500 transition-colors"
                                    aria-label="Facebook Resmi">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"/></svg>
                                </a>
                            @endif
                            @if($profile->instagram_url)
                                <a href="{{ $profile->instagram_url }}" target="_blank" rel="noopener noreferrer"
                                    class="w-9 h-9 rounded-lg border border-slate-700 bg-slate-900 flex items-center justify-center text-slate-200 hover:text-white hover:border-slate-500 transition-colors"
                                    aria-label="Instagram Resmi">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="20" height="20" x="2" y="2" rx="5" ry="5"/><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"/><line x1="17.5" x2="17.51" y1="6.5" y2="6.5"/></svg>
                                </a>
                            @endif
                            @if($profile->youtube_url)
                                <a href="{{ $profile->youtube_url }}" target="_blank" rel="noopener noreferrer"
                                    class="w-9 h-9 rounded-lg border border-slate-700 bg-slate-900 flex items-center justify-center text-slate-200 hover:text-white hover:border-slate-500 transition-colors"
                                    aria-label="YouTube Resmi">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 17a24.12 24.12 0 0 1 0-10 2 2 0 0 1 1.4-1.4 49.56 49.56 0 0 1 16.2 0A2 2 0 0 1 21.5 7a24.12 24.12 0 0 1 0 10 2 2 0 0 1-1.4 1.4 49.55 49.55 0 0 1-16.2 0A2 2 0 0 1 2.5 17"/><path d="m10 15 5-3-5-3z"/></svg>
                                </a>
                            @endif
                            @if($profile->x_url)
                                <a href="{{ $profile->x_url }}" target="_blank" rel="noopener noreferrer"
                                    class="w-9 h-9 rounded-lg border border-slate-700 bg-slate-900 flex items-center justify-center text-slate-200 hover:text-white hover:border-slate-500 transition-colors"
                                    aria-label="X Resmi">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 4l11.733 16h4.267l-11.733 -16z"/><path d="M4 20l6.768 -6.768m2.46 -2.46l6.772 -6.772"/></svg>
                                </a>
                            @endif
                        </div>
                    </div>
                @endif
            </div>

            <!-- Col 2: Navigasi -->
            <div class="lg:col-span-3">
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-200 mb-5">Navigasi</h3>
                <ul class="space-y-3 text-sm">
                    <li>
                        <a href="/" class="text-slate-200 hover:text-white transition-colors inline-flex items-center gap-2">
                            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="text-slate-400" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                            <span>Beranda</span>
                        </a>
                    </li>
                    @if($profile->is_menu_pelayanan_active)
                        <li>
                            <a href="{{ request()->is('/') ? '#layanan' : '/#layanan' }}" class="text-slate-200 hover:text-white transition-colors inline-flex items-center gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="text-slate-400" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                                <span>Layanan Publik</span>
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('public.tracking') }}" class="text-slate-200 hover:text-white transition-colors inline-flex items-center gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="text-slate-400" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                                <span>Lacak Berkas</span>
                            </a>
                        </li>
                    @endif
                    @if($profile->is_menu_umkm_active)
                        <li>
                            <a href="{{ route('economy.index') }}" class="text-slate-200 hover:text-white transition-colors inline-flex items-center gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="text-slate-400" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                                <span>Pusat Ekonomi</span>
                            </a>
                        </li>
                    @endif
                    @if($profile->is_menu_berita_active)
                        <li>
                            <a href="{{ route('public.berita.index') }}" class="text-slate-200 hover:text-white transition-colors inline-flex items-center gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="text-slate-400" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                                <span>Berita &amp; Informasi</span>
                            </a>
                        </li>
                    @endif
                    <li>
                        <a href="{{ route('legal.privacy') }}" class="text-slate-200 hover:text-white transition-colors inline-flex items-center gap-2">
                            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="text-slate-400" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                            <span>Kebijakan Privasi</span>
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('legal.terms') }}" class="text-slate-200 hover:text-white transition-colors inline-flex items-center gap-2">
                            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="text-slate-400" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                            <span>Ketentuan Layanan</span>
                        </a>
                    </li>
                </ul>
            </div>

            <!-- Col 3: Kontak Resmi (Lucide SVG inline, tanpa kotak squircle neon) -->
            <div class="lg:col-span-4">
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-200 mb-5">Kontak Kantor</h3>
                <ul class="space-y-4 text-sm">
                    <li class="flex items-start gap-3">
                        <svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" class="text-slate-300 shrink-0 mt-0.5" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                        <div>
                            <div class="text-[11px] uppercase tracking-wider text-slate-300 font-semibold">Alamat Kantor</div>
                            <div class="text-white leading-relaxed mt-0.5">{{ $profile->address ?: 'Jl. Raya Besuk No. 87, Kecamatan Besuk, Kabupaten Probolinggo' }}</div>
                        </div>
                    </li>
                    @if($profile->phone)
                        <li class="flex items-start gap-3">
                            <svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" class="text-slate-300 shrink-0 mt-0.5" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                            <div>
                                <div class="text-[11px] uppercase tracking-wider text-slate-300 font-semibold">Telepon Kantor</div>
                                <div class="text-white font-semibold mt-0.5" style="font-variant-numeric: tabular-nums;">{{ $profile->phone }}</div>
                            </div>
                        </li>
                    @endif
                    @if($profile->office_hours_mon_thu || $profile->office_hours_fri)
                        @php
                            $hoursMonThu = $profile->office_hours_mon_thu ?: '07:30 - 16:00 WIB';
                            $hoursFri = $profile->office_hours_fri ?: '07:30 - 15:00 WIB';
                        @endphp
                        <li class="flex items-start gap-3">
                            <svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" class="text-slate-300 shrink-0 mt-0.5" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                            <div>
                                <div class="text-[11px] uppercase tracking-wider text-slate-300 font-semibold">Jam Pelayanan</div>
                                <div class="text-slate-200 text-xs mt-0.5">
                                    @if(trim($hoursMonThu) === trim($hoursFri))
                                        Senin–Jumat: {{ $hoursMonThu }}
                                    @else
                                        Senin–Kamis: {{ $hoursMonThu }}<br>
                                        Jumat: {{ $hoursFri }}
                                    @endif
                                </div>
                            </div>
                        </li>
                    @endif
                </ul>
            </div>
        </div>

        {{-- Bottom Bar Bersih (Tanpa Badge AI Slop) --}}
        <div class="pt-6 pl-0 sm:pl-16 lg:pl-16 flex flex-col lg:flex-row justify-between items-center gap-3 text-xs text-slate-300">
            <div class="flex flex-col sm:flex-row items-center gap-2 sm:gap-4 text-center sm:text-left">
                <p>&copy; {{ date('Y') }} Pemerintah {{ $regionFull }}, Kabupaten Probolinggo.</p>
                <div class="flex flex-wrap items-center justify-center gap-x-3 gap-y-1">
                    <a href="{{ route('legal.privacy') }}" class="text-slate-200 hover:text-white underline underline-offset-4 transition-colors">
                        Kebijakan Privasi (Privacy Policy)
                    </a>
                    <span class="text-slate-600" aria-hidden="true">&middot;</span>
                    <a href="{{ route('legal.terms') }}" class="text-slate-200 hover:text-white underline underline-offset-4 transition-colors">
                        Ketentuan Layanan (Terms of Service)
                    </a>
                </div>
            </div>
            <p>Aksesibilitas: tekan <kbd class="px-1.5 py-0.5 bg-slate-800 border border-slate-600 rounded text-white">Alt</kbd> + <kbd class="px-1.5 py-0.5 bg-slate-800 border border-slate-600 rounded text-white">A</kbd> untuk membuka menu disabilitas.</p>
        </div>
    </div>
</footer>

{{-- Global Civic Accessibility Panel (aktif di seluruh halaman publik) --}}
@include('layouts.partials.public.accessibility-panel')

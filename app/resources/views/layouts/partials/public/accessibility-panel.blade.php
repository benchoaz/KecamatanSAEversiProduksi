{{-- Global Civic Accessibility Suite (WCAG 2.1 AA) --}}
<script>
    (function () {
        try {
            var s = JSON.parse(localStorage.getItem('besuk_a11y_v1') || 'null');
            if (!s) return;
            var r = document.documentElement;
            if (s.theme) r.setAttribute('data-a11y-theme', s.theme);
            if (s.font) r.setAttribute('data-a11y-font', s.font);
            if (s.spacing) r.setAttribute('data-a11y-spacing', 'true');
            if (s.dyslexia) r.setAttribute('data-a11y-dyslexia', 'true');
            if (s.underline) r.setAttribute('data-a11y-underline', 'true');
            if (s.hideImages) r.setAttribute('data-a11y-hide-images', 'true');
            if (s.reduceMotion) r.setAttribute('data-a11y-reduce-motion', 'true');
            if (s.bigCursor) r.setAttribute('data-a11y-big-cursor', 'true');
            if (s.readingGuide) r.setAttribute('data-a11y-reading-guide', 'true');
        } catch (e) {}
    })();
</script>
<link rel="stylesheet" href="{{ asset('css/accessibility.css') }}?v=20261224">

<div id="a11y-root">
    {{-- Reading Guide Line --}}
    <div id="a11y-reading-guide" aria-hidden="true"></div>

    {{-- Single Universal Access Floating Trigger --}}
    <div id="a11y-trigger-wrap">
        <button type="button" id="a11y-trigger" aria-label="Buka Menu Aksesibilitas (Alt+A)" aria-expanded="false" aria-controls="a11y-drawer" title="Menu Aksesibilitas (Alt+A)">
            {{-- Universal Access Icon (UN / ISO Standard SVG) --}}
            <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="10"/>
                <circle cx="12" cy="7.5" r="1.25" fill="currentColor" stroke="none"/>
                <path d="M7.5 10.5h9"/>
                <path d="M12 10.5v4"/>
                <path d="M10 18.5l2-4 2 4"/>
            </svg>
            <span id="a11y-active-dot" aria-hidden="true"></span>
        </button>

        <button type="button" id="a11y-stop-speech-fab" aria-label="Hentikan Pembaca Suara">
            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><rect x="5" y="5" width="14" height="14" rx="2"/></svg>
            <span>Stop Suara</span>
        </button>
    </div>

    {{-- Backdrop --}}
    <div id="a11y-backdrop" aria-hidden="true"></div>

    {{-- Accessibility Drawer --}}
    <aside id="a11y-drawer" role="dialog" aria-modal="true" aria-labelledby="a11y-drawer-heading" aria-hidden="true">
        <div class="a11y-drawer-header">
            <h2 class="a11y-drawer-title" id="a11y-drawer-heading">
                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#047857" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="10"/>
                    <circle cx="12" cy="7.5" r="1.25" fill="#047857" stroke="none"/>
                    <path d="M7.5 10.5h9"/><path d="M12 10.5v4"/><path d="M10 18.5l2-4 2 4"/>
                </svg>
                <span>Menu Aksesibilitas</span>
            </h2>
            <button type="button" id="a11y-close-btn" class="a11y-close-btn" aria-label="Tutup Menu Aksesibilitas">
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
            </button>
        </div>

        <div class="a11y-drawer-body">
            {{-- 1. Profil Cepat --}}
            <div>
                <div class="a11y-section-label">Profil Cepat</div>
                <div class="a11y-grid-2">
                    <button type="button" class="a11y-opt-btn" data-a11y-preset="blind">
                        <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"/><path d="M15.54 8.46a5 5 0 0 1 0 7.07"/><path d="M19.07 4.93a10 10 0 0 1 0 14.14"/></svg>
                        <span>Tunanetra (Suara)</span>
                    </button>
                    <button type="button" class="a11y-opt-btn" data-a11y-preset="low-vision">
                        <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                        <span>Low-Vision</span>
                    </button>
                    <button type="button" class="a11y-opt-btn" data-a11y-preset="dyslexia">
                        <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7V4h16v3"/><path d="M9 20h6"/><path d="M12 4v16"/></svg>
                        <span>Ramah Disleksia</span>
                    </button>
                    <button type="button" class="a11y-opt-btn" data-a11y-preset="epilepsy">
                        <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="10" y1="15" x2="10" y2="9"/><line x1="14" y1="15" x2="14" y2="9"/></svg>
                        <span>Hentikan Gerak</span>
                    </button>
                </div>
            </div>

            {{-- 2. Pembaca Suara Bahasa Indonesia --}}
            <div>
                <div class="a11y-section-label">Pembaca Suara (Bahasa Indonesia)</div>
                <div class="a11y-grid-2" style="margin-bottom: 8px;">
                    <button type="button" class="a11y-opt-btn" data-a11y-toggle="tts" aria-pressed="false">
                        <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 5 6 9H2v6h4l5 4V5Z"/><path d="M15.54 8.46a5 5 0 0 1 0 7.07"/></svg>
                        <span>Baca Saat Klik</span>
                    </button>
                    <button type="button" id="a11y-read-page-btn" class="a11y-opt-btn">
                        <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="6 3 20 12 6 21 6 3"/></svg>
                        <span>Baca Halaman</span>
                    </button>
                </div>
                <div class="a11y-grid-4">
                    <button type="button" class="a11y-opt-btn is-center" data-a11y-set-rate="0.85">0.85x</button>
                    <button type="button" class="a11y-opt-btn is-center" data-a11y-set-rate="1">1.0x</button>
                    <button type="button" class="a11y-opt-btn is-center" data-a11y-set-rate="1.25">1.25x</button>
                    <button type="button" class="a11y-opt-btn is-center" onclick="window.speechSynthesis && window.speechSynthesis.cancel()">Stop</button>
                </div>
                <div id="a11y-tts-notice" style="display:none;margin-top:6px;font-size:11px;color:#b91c1c;"></div>
            </div>

            {{-- 3. Ukuran Teks --}}
            <div>
                <div class="a11y-section-label">Ukuran Teks</div>
                <div class="a11y-grid-4">
                    <button type="button" class="a11y-opt-btn is-center" data-a11y-set-font="100">100%</button>
                    <button type="button" class="a11y-opt-btn is-center" data-a11y-set-font="112">112%</button>
                    <button type="button" class="a11y-opt-btn is-center" data-a11y-set-font="125">125%</button>
                    <button type="button" class="a11y-opt-btn is-center" data-a11y-set-font="140">140%</button>
                </div>
            </div>

            {{-- 4. Mode Kontras & Warna --}}
            <div>
                <div class="a11y-section-label">Kontras &amp; Tampilan</div>
                <div class="a11y-grid-2">
                    <button type="button" class="a11y-opt-btn" data-a11y-set-theme="high-contrast">
                        <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 2a10 10 0 0 0 0 20Z" fill="currentColor"/></svg>
                        <span>Kontras Tinggi</span>
                    </button>
                    <button type="button" class="a11y-opt-btn" data-a11y-set-theme="dark">
                        <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/></svg>
                        <span>Mode Gelap</span>
                    </button>
                    <button type="button" class="a11y-opt-btn" data-a11y-set-theme="grayscale">
                        <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 15h18"/></svg>
                        <span>Skala Abu-abu</span>
                    </button>
                    <button type="button" class="a11y-opt-btn" data-a11y-toggle="hideImages">
                        <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="2" y1="2" x2="22" y2="22"/><path d="M10.41 10.41a2 2 0 1 1-2.83-2.83"/><rect x="3" y="3" width="18" height="18" rx="2"/></svg>
                        <span>Redupkan Gambar</span>
                    </button>
                </div>
            </div>

            {{-- 5. Alat Bantu Baca --}}
            <div>
                <div class="a11y-section-label">Alat Bantu Baca &amp; Navigasi</div>
                <div class="a11y-grid-2">
                    <button type="button" class="a11y-opt-btn" data-a11y-toggle="dyslexia">
                        <span>Font Ramah Baca</span>
                    </button>
                    <button type="button" class="a11y-opt-btn" data-a11y-toggle="spacing">
                        <span>Spasi Teks Lebar</span>
                    </button>
                    <button type="button" class="a11y-opt-btn" data-a11y-toggle="underline">
                        <span>Garis Bawah Link</span>
                    </button>
                    <button type="button" class="a11y-opt-btn" data-a11y-toggle="readingGuide">
                        <span>Garis Bantu Baca</span>
                    </button>
                    <button type="button" class="a11y-opt-btn" data-a11y-toggle="bigCursor">
                        <span>Kursor Besar</span>
                    </button>
                    <button type="button" class="a11y-opt-btn" data-a11y-toggle="reduceMotion">
                        <span>Hentikan Animasi</span>
                    </button>
                </div>
            </div>
        </div>

        <div class="a11y-drawer-footer">
            <span class="a11y-shortcut-hint">Pintasan: <strong>Alt+A</strong> / <strong>Esc</strong></span>
            <button type="button" id="a11y-reset-btn" class="a11y-reset-btn">Atur Ulang Semua</button>
        </div>
    </aside>
</div>

<script src="{{ asset('js/accessibility.js') }}?v=20261224b" defer></script>

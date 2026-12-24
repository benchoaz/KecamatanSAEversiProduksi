/**
 * KecamatanSAE — Global Civic Accessibility Suite (WCAG 2.1 AA)
 * Unified TTS (id-ID), Presets, Persistence (localStorage), Keyboard Alt+A / Esc, Instant Reset
 */
(function () {
    'use strict';

    const STORAGE_KEY = 'besuk_a11y_v1';
    const ROOT = document.documentElement;

    const DEFAULT_STATE = {
        theme: 'default',       // default | high-contrast | dark | grayscale
        font: '100',            // 100 | 112 | 125 | 140
        spacing: false,
        dyslexia: false,
        underline: false,
        hideImages: false,
        reduceMotion: false,
        bigCursor: false,
        readingGuide: false,
        tts: false,
        ttsRate: 1.0,
    };

    let state = { ...DEFAULT_STATE };
    let lastFocusedBeforeDrawer = null;

    function loadState() {
        try {
            const raw = localStorage.getItem(STORAGE_KEY);
            if (raw) {
                const parsed = JSON.parse(raw);
                if (parsed && typeof parsed === 'object') {
                    state = { ...DEFAULT_STATE, ...parsed };
                }
            }
        } catch (e) {
            state = { ...DEFAULT_STATE };
        }
        applyState();
        if (typeof window.a11yAnnounce === 'function') {
            window.a11yAnnounce('Pengaturan aksesibilitas dikembalikan ke awal.');
        }
    }

    function saveState() {
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify(state));
        } catch (e) {
            // ignore storage quota errors
        }
        applyState();
        if (typeof window.a11yAnnounce === 'function') {
            window.a11yAnnounce('Pengaturan aksesibilitas dikembalikan ke awal.');
        }
    }

    function hasAnyActiveSetting() {
        return state.theme !== 'default'
            || state.font !== '100'
            || state.spacing
            || state.dyslexia
            || state.underline
            || state.hideImages
            || state.reduceMotion
            || state.bigCursor
            || state.readingGuide
            || state.tts;
    }

    function applyState() {
        ROOT.setAttribute('data-a11y-theme', state.theme);
        ROOT.setAttribute('data-a11y-font', state.font);
        ROOT.setAttribute('data-a11y-spacing', String(!!state.spacing));
        ROOT.setAttribute('data-a11y-dyslexia', String(!!state.dyslexia));
        ROOT.setAttribute('data-a11y-underline', String(!!state.underline));
        ROOT.setAttribute('data-a11y-hide-images', String(!!state.hideImages));
        ROOT.setAttribute('data-a11y-reduce-motion', String(!!state.reduceMotion));
        ROOT.setAttribute('data-a11y-big-cursor', String(!!state.bigCursor));
        ROOT.setAttribute('data-a11y-reading-guide', String(!!state.readingGuide));

        const dot = document.getElementById('a11y-active-dot');
        if (dot) {
            dot.classList.toggle('is-visible', hasAnyActiveSetting());
        }

        syncButtons();
    }

    function syncButtons() {
        document.querySelectorAll('[data-a11y-set-theme]').forEach(btn => {
            const active = btn.getAttribute('data-a11y-set-theme') === state.theme;
            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-pressed', String(active));
        });

        document.querySelectorAll('[data-a11y-set-font]').forEach(btn => {
            const active = btn.getAttribute('data-a11y-set-font') === state.font;
            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-pressed', String(active));
        });

        document.querySelectorAll('[data-a11y-set-rate]').forEach(btn => {
            const active = parseFloat(btn.getAttribute('data-a11y-set-rate')) === state.ttsRate;
            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-pressed', String(active));
        });

        document.querySelectorAll('[data-a11y-toggle]').forEach(btn => {
            const key = btn.getAttribute('data-a11y-toggle');
            const active = !!state[key];
            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-pressed', String(active));
        });
    }

    // --- Speech Synthesis (Bahasa Indonesia id-ID / in-ID) ---
    let cachedVoices = [];

    function refreshVoices() {
        if (!supportsSpeech()) return [];
        const list = window.speechSynthesis.getVoices() || [];
        if (list.length > 0) {
            cachedVoices = list;
        }
        return cachedVoices;
    }

    function findIndonesianVoice(voices) {
        const list = Array.isArray(voices) ? voices : [];
        const matches = list.filter(v => {
            const lang = String(v.lang || '').toLowerCase().replace('_', '-');
            const name = String(v.name || '').toLowerCase();
            return lang === 'id'
                || lang.startsWith('id-')
                || lang === 'in'
                || lang.startsWith('in-')
                || lang === 'ind'
                || name.includes('indonesia')
                || name.includes('bahasa');
        });
        if (matches.length === 0) return null;
        return matches.find(v => (v.name || '').toLowerCase().includes('google') && !v.localService)
            || matches.find(v => v.localService)
            || matches[0];
    }

    if (supportsSpeech()) {
        refreshVoices();
        if (typeof window.speechSynthesis.addEventListener === 'function') {
            window.speechSynthesis.addEventListener('voiceschanged', refreshVoices);
        } else {
            window.speechSynthesis.onvoiceschanged = refreshVoices;
        }
    }

    function showTtsNotice(message) {
        const notice = document.getElementById('a11y-tts-notice');
        if (!notice) return;
        if (message) {
            notice.setAttribute('role', 'status');
            notice.textContent = message;
            notice.style.display = 'block';
        } else {
            notice.style.display = 'none';
            notice.textContent = '';
        }
    }

    function supportsSpeech() {
        return typeof window !== 'undefined' && 'speechSynthesis' in window && typeof SpeechSynthesisUtterance !== 'undefined';
    }

    function setSpeakingUi(speaking) {
        const stopFab = document.getElementById('a11y-stop-speech-fab');
        if (stopFab) {
            stopFab.classList.toggle('is-visible', speaking);
        }
    }

    function stopSpeech() {
        if (supportsSpeech()) {
            window.speechSynthesis.cancel();
        }
        setSpeakingUi(false);
    }

    function speakText(text) {
        if (!supportsSpeech()) {
            showTtsNotice('Browser Anda belum mendukung fitur pembaca suara.');
            return;
        }

        const clean = String(text || '').replace(/\s+/g, ' ').trim();
        if (!clean || clean.length < 2) return;

        const doSpeak = () => {
            window.speechSynthesis.cancel();
            const utter = new SpeechSynthesisUtterance(clean.slice(0, 600));
            utter.lang = 'id-ID';
            utter.rate = state.ttsRate || 1.0;

            const voices = refreshVoices();
            const idVoice = findIndonesianVoice(voices);
            if (idVoice) {
                utter.voice = idVoice;
                utter.lang = idVoice.lang || 'id-ID';
                showTtsNotice('');
            } else if (voices.length > 0) {
                showTtsNotice('Suara Bahasa Indonesia belum terpasang di HP ini. Unduh paket suara "Indonesian" di Pengaturan → Teks-ke-ucapan.');
            }

            utter.onstart = () => setSpeakingUi(true);
            utter.onend = () => setSpeakingUi(false);
            utter.onerror = () => setSpeakingUi(false);

            window.speechSynthesis.speak(utter);
        };

        // On mobile Chrome, getVoices() may be empty until voiceschanged fires
        const current = refreshVoices();
        if (current.length === 0) {
            let started = false;
            const onReady = () => {
                if (started) return;
                started = true;
                doSpeak();
            };
            if (typeof window.speechSynthesis.addEventListener === 'function') {
                window.speechSynthesis.addEventListener('voiceschanged', onReady, { once: true });
            }
            window.setTimeout(onReady, 350);
        } else {
            doSpeak();
        }
    }

    function readPageSummary() {
        const h1 = document.querySelector('h1')?.innerText?.trim() || document.title;
        const mainText = document.querySelector('main')?.innerText || document.body.innerText || '';
        const snippet = mainText.replace(/\s+/g, ' ').trim().slice(0, 420);
        speakText(`${h1}. ${snippet}`);
    }

    // --- Drawer Open / Close ---
    function openDrawer() {
        const drawer = document.getElementById('a11y-drawer');
        const backdrop = document.getElementById('a11y-backdrop');
        const trigger = document.getElementById('a11y-trigger');
        if (!drawer || !backdrop) return;

        lastFocusedBeforeDrawer = document.activeElement;
        drawer.classList.add('is-open');
        backdrop.classList.add('is-open');
        drawer.setAttribute('aria-hidden', 'false');
        if (trigger) trigger.setAttribute('aria-expanded', 'true');

        const closeBtn = document.getElementById('a11y-close-btn');
        if (closeBtn) closeBtn.focus();
    }

    function closeDrawer() {
        const drawer = document.getElementById('a11y-drawer');
        const backdrop = document.getElementById('a11y-backdrop');
        const trigger = document.getElementById('a11y-trigger');
        if (!drawer || !backdrop) return;

        drawer.classList.remove('is-open');
        backdrop.classList.remove('is-open');
        drawer.setAttribute('aria-hidden', 'true');
        if (trigger) trigger.setAttribute('aria-expanded', 'false');

        if (lastFocusedBeforeDrawer && typeof lastFocusedBeforeDrawer.focus === 'function') {
            lastFocusedBeforeDrawer.focus();
        }
    }

    function toggleDrawer() {
        const drawer = document.getElementById('a11y-drawer');
        if (drawer && drawer.classList.contains('is-open')) {
            closeDrawer();
        } else {
            openDrawer();
        }
    }

    // --- Presets ---
    function applyPreset(name) {
        if (name === 'blind') {
            state = { ...DEFAULT_STATE, tts: true, reduceMotion: true, underline: true };
            saveState();
            speakText('Mode ramah tunanetra aktif. Klik atau tekan Tab pada teks untuk mendengarkan.');
        } else if (name === 'low-vision') {
            state = { ...DEFAULT_STATE, font: '125', theme: 'high-contrast', bigCursor: true, underline: true };
            saveState();
        } else if (name === 'dyslexia') {
            state = { ...DEFAULT_STATE, dyslexia: true, spacing: true, readingGuide: true, reduceMotion: true };
            saveState();
        } else if (name === 'epilepsy') {
            state = { ...state, reduceMotion: true };
            saveState();
        }
        // Announce changes to screen readers
        if (typeof window.a11yAnnounce === 'function') {
            if (name === 'blind') window.a11yAnnounce('Mode ramah tunanetra aktif.');
            else if (name === 'low-vision') window.a11yAnnounce('Mode low-vision dan kontras tinggi aktif.');
            else if (name === 'dyslexia') window.a11yAnnounce('Mode ramah disleksia aktif.');
            else if (name === 'epilepsy') window.a11yAnnounce('Animasi dihentikan.');
        }
    }

    function resetAll() {
        stopSpeech();
        state = { ...DEFAULT_STATE };
        try {
            localStorage.removeItem(STORAGE_KEY);
        } catch (e) {
            // ignore
        }
        applyState();
        if (typeof window.a11yAnnounce === 'function') {
            window.a11yAnnounce('Pengaturan aksesibilitas dikembalikan ke awal.');
        }
    }

    // --- Event Bindings ---
    document.addEventListener('DOMContentLoaded', function () {
        loadState();

        const trigger = document.getElementById('a11y-trigger');
        const closeBtn = document.getElementById('a11y-close-btn');
        const backdrop = document.getElementById('a11y-backdrop');
        const resetBtn = document.getElementById('a11y-reset-btn');
        const readPageBtn = document.getElementById('a11y-read-page-btn');
        const stopFab = document.getElementById('a11y-stop-speech-fab');

        if (trigger) trigger.addEventListener('click', toggleDrawer);
        if (closeBtn) closeBtn.addEventListener('click', closeDrawer);
        if (backdrop) backdrop.addEventListener('click', closeDrawer);
        if (resetBtn) resetBtn.addEventListener('click', resetAll);
        if (readPageBtn) readPageBtn.addEventListener('click', readPageSummary);
        if (stopFab) stopFab.addEventListener('click', stopSpeech);

        document.querySelectorAll('[data-a11y-preset]').forEach(btn => {
            btn.addEventListener('click', () => applyPreset(btn.getAttribute('data-a11y-preset')));
        });

        document.querySelectorAll('[data-a11y-set-theme]').forEach(btn => {
            btn.addEventListener('click', () => {
                const t = btn.getAttribute('data-a11y-set-theme');
                state.theme = state.theme === t ? 'default' : t;
                saveState();
            });
        });

        document.querySelectorAll('[data-a11y-set-font]').forEach(btn => {
            btn.addEventListener('click', () => {
                state.font = btn.getAttribute('data-a11y-set-font');
                saveState();
            });
        });

        document.querySelectorAll('[data-a11y-set-rate]').forEach(btn => {
            btn.addEventListener('click', () => {
                state.ttsRate = parseFloat(btn.getAttribute('data-a11y-set-rate')) || 1.0;
                saveState();
            });
        });

        document.querySelectorAll('[data-a11y-toggle]').forEach(btn => {
            btn.addEventListener('click', () => {
                const key = btn.getAttribute('data-a11y-toggle');
                state[key] = !state[key];
                if (key === 'tts' && !state.tts) {
                    stopSpeech();
                } else if (key === 'tts' && state.tts) {
                    speakText('Pembaca suara aktif. Klik atau fokuskan pada teks untuk mendengarkan.');
                }
                saveState();
            });
        });

        // Keyboard shortcuts: Alt+A toggle, Esc stops speech or closes drawer
        document.addEventListener('keydown', function (e) {
            if (e.altKey && (e.key === 'a' || e.key === 'A')) {
                e.preventDefault();
                toggleDrawer();
                return;
            }
            if (e.key === 'Tab') {
                const drawer = document.getElementById('a11y-drawer');
                if (drawer && drawer.classList.contains('is-open')) {
                    const focusables = drawer.querySelectorAll('button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])');
                    if (focusables.length > 0) {
                        const first = focusables[0];
                        const last = focusables[focusables.length - 1];
                        if (e.shiftKey && document.activeElement === first) {
                            e.preventDefault();
                            last.focus();
                        } else if (!e.shiftKey && document.activeElement === last) {
                            e.preventDefault();
                            first.focus();
                        }
                    }
                }
                return;
            }
            if (e.key === 'Escape') {
                if (supportsSpeech() && window.speechSynthesis.speaking) {
                    stopSpeech();
                }
                const drawer = document.getElementById('a11y-drawer');
                if (drawer && drawer.classList.contains('is-open')) {
                    closeDrawer();
                }
            }
        });

        // Reading Guide pointer tracking
        const guide = document.getElementById('a11y-reading-guide');
        document.addEventListener('mousemove', function (e) {
            if (state.readingGuide && guide) {
                guide.style.top = e.clientY + 'px';
            }
        }, { passive: true });

        // TTS on click / focus (ignore clicks inside accessibility drawer)
        let focusTimer = null;
        document.addEventListener('focusin', function (e) {
            if (!state.tts || e.target.closest('#a11y-root')) return;
            clearTimeout(focusTimer);
            focusTimer = setTimeout(() => {
                const txt = e.target.getAttribute('aria-label') || e.target.innerText || e.target.placeholder || '';
                if (txt.trim()) speakText(txt);
            }, 180);
        });

        document.addEventListener('click', function (e) {
            if (!state.tts || e.target.closest('#a11y-root')) return;
            const target = e.target.closest('h1, h2, h3, h4, p, a, button, li');
            if (target) {
                const txt = target.getAttribute('aria-label') || target.innerText || '';
                if (txt.trim()) speakText(txt);
            }
        });
    });
})();

/**
 * BesukSAE — Accessible Idle Session Auto-Logout (WCAG 2.2 AA)
 * Shows an alertdialog warning 2 minutes before session expiry and auto-logs out cleanly.
 */
(function () {
    'use strict';

    const cfg = window.__SESSION_TIMEOUT__;
    if (!cfg || !cfg.lifetimeMinutes || !cfg.logoutUrl) return;

    const totalMs = Math.max(5, Number(cfg.lifetimeMinutes)) * 60 * 1000;
    const warnBeforeMs = Math.min(2 * 60 * 1000, Math.floor(totalMs * 0.25));
    const STORAGE_KEY = 'besuk_last_activity_ts';

    let warned = false;
    let loggedOut = false;
    let lastFocus = null;

    const modal = document.getElementById('sessionTimeoutModal');
    const countdownEl = document.getElementById('sessionTimeoutCountdown');
    const stayBtn = document.getElementById('sessionStayBtn');
    const logoutNowBtn = document.getElementById('sessionLogoutNowBtn');
    const logoutForm = document.getElementById('sessionAutoLogoutForm');

    function getLastActivity() {
        const stored = Number(localStorage.getItem(STORAGE_KEY) || 0);
        return stored > 0 ? stored : Date.now();
    }

    function markActivity() {
        if (warned || loggedOut) return;
        try {
            localStorage.setItem(STORAGE_KEY, String(Date.now()));
        } catch (e) {
            // ignore storage errors
        }
    }

    function formatRemaining(ms) {
        const totalSec = Math.max(0, Math.ceil(ms / 1000));
        const m = Math.floor(totalSec / 60);
        const s = totalSec % 60;
        return `${m}:${String(s).padStart(2, '0')}`;
    }

    function showWarning(remainingMs) {
        if (!modal) return;
        warned = true;
        lastFocus = document.activeElement;
        modal.classList.remove('hidden');
        modal.style.display = 'flex';
        if (countdownEl) countdownEl.textContent = formatRemaining(remainingMs);
        if (typeof window.a11yAnnounce === 'function') {
            window.a11yAnnounce('Peringatan: Sesi login Anda akan berakhir dalam ' + formatRemaining(remainingMs) + '.', 'assertive');
        }
        if (stayBtn) stayBtn.focus();
    }

    function hideWarning() {
        warned = false;
        if (!modal) return;
        modal.classList.add('hidden');
        modal.style.display = 'none';
        if (lastFocus && typeof lastFocus.focus === 'function') {
            lastFocus.focus();
        }
    }

    function performLogout() {
        if (loggedOut) return;
        loggedOut = true;
        try {
            localStorage.removeItem(STORAGE_KEY);
        } catch (e) {
            // ignore
        }
        if (logoutForm) {
            logoutForm.submit();
        } else {
            window.location.href = cfg.loginUrl || '/login';
        }
    }

    function pingServer() {
        fetch(window.location.href, {
            method: 'HEAD',
            credentials: 'same-origin',
            cache: 'no-store',
        }).catch(() => {});
    }

    // Initialize activity timestamp
    try {
        localStorage.setItem(STORAGE_KEY, String(Date.now()));
    } catch (e) {}

    ['click', 'keydown', 'mousemove', 'scroll', 'touchstart'].forEach((evt) => {
        window.addEventListener(evt, () => {
            if (!warned) markActivity();
        }, { passive: true });
    });

    if (stayBtn) {
        stayBtn.addEventListener('click', () => {
            hideWarning();
            markActivity();
            pingServer();
            if (typeof window.a11yAnnounce === 'function') {
                window.a11yAnnounce('Sesi login diperpanjang.');
            }
        });
    }

    if (logoutNowBtn) {
        logoutNowBtn.addEventListener('click', performLogout);
    }

    setInterval(() => {
        if (loggedOut) return;
        const elapsed = Date.now() - getLastActivity();
        const remaining = totalMs - elapsed;

        if (remaining <= 0) {
            performLogout();
            return;
        }

        if (remaining <= warnBeforeMs) {
            if (!warned) {
                showWarning(remaining);
            } else if (countdownEl) {
                countdownEl.textContent = formatRemaining(remaining);
            }
        } else if (warned) {
            // Extended in another tab
            hideWarning();
        }
    }, 1000);
})();

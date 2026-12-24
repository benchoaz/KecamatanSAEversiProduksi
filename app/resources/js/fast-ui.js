/**
 * BesukSAE — Microsoft FAST / Fluent UI Web Components v3
 * Selective registration + Adaptive Theme Sync (WCAG 2.2 Level AA)
 */

// Selective registration (keeps bundle small and avoids clashes with Alpine/DaisyUI)
import '@fluentui/web-components/button/define.js';
import '@fluentui/web-components/text-input/define.js';
import '@fluentui/web-components/textarea/define.js';
import '@fluentui/web-components/checkbox/define.js';
import '@fluentui/web-components/dialog/define.js';
import '@fluentui/web-components/dialog-body/define.js';
import '@fluentui/web-components/dropdown/define.js';
import '@fluentui/web-components/listbox/define.js';
import '@fluentui/web-components/option/define.js';
import '@fluentui/web-components/field/define.js';
import '@fluentui/web-components/label/define.js';
import '@fluentui/web-components/message-bar/define.js';
import '@fluentui/web-components/tooltip/define.js';
import '@fluentui/web-components/link/define.js';

import { setTheme } from '@fluentui/web-components';
import {
    webLightTheme,
    webDarkTheme,
    teamsHighContrastTheme,
} from '@fluentui/tokens';

function resolveFluentTheme() {
    const html = document.documentElement;
    const a11yTheme = html.getAttribute('data-a11y-theme') || 'default';
    const forcedColors = window.matchMedia && window.matchMedia('(forced-colors: active)').matches;

    if (a11yTheme === 'high-contrast' || forcedColors) {
        return teamsHighContrastTheme;
    }
    if (a11yTheme === 'dark') {
        return webDarkTheme;
    }
    if (a11yTheme === 'default' && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
        // Respect explicit data-theme="light" set by public pages
        if (html.getAttribute('data-theme') !== 'light') {
            return webDarkTheme;
        }
    }
    return webLightTheme;
}

function applyFluentTheme() {
    try {
        setTheme(resolveFluentTheme());
    } catch (err) {
        console.warn('[FAST UI] Theme apply skipped:', err);
    }
}

function ensureLiveRegion() {
    let region = document.getElementById('a11y-live-announcer');
    if (!region) {
        region = document.createElement('div');
        region.id = 'a11y-live-announcer';
        region.className = 'sr-only';
        region.setAttribute('aria-live', 'polite');
        region.setAttribute('aria-atomic', 'true');
        document.body.appendChild(region);
    }
    return region;
}

window.a11yAnnounce = function a11yAnnounce(message, politeness = 'polite') {
    if (!message) return;
    const region = ensureLiveRegion();
    region.setAttribute('aria-live', politeness === 'assertive' ? 'assertive' : 'polite');
    region.textContent = '';
    window.setTimeout(() => {
        region.textContent = String(message);
    }, 30);
};

function enhanceKeyboardAccess() {
    // Allow Enter/Space activation on custom role="button" elements
    document.addEventListener('keydown', (e) => {
        const target = e.target;
        if (!target || target.getAttribute('role') !== 'button') return;
        if (e.key === 'Enter' || e.key === ' ') {
            const tag = target.tagName;
            if (tag !== 'BUTTON' && tag !== 'A' && tag !== 'FLUENT-BUTTON') {
                e.preventDefault();
                target.click();
            }
        }
    });

    // Ensure Escape closes open native <dialog> modals cleanly
    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape') return;
        const openDialogs = document.querySelectorAll('dialog[open]');
        if (openDialogs.length > 0) {
            const topDialog = openDialogs[openDialogs.length - 1];
            if (typeof topDialog.close === 'function') {
                topDialog.close();
            }
        }
    });
}

function initFastAccessibility() {
    applyFluentTheme();
    ensureLiveRegion();
    enhanceKeyboardAccess();

    // Sync Fluent Adaptive Color System whenever the accessibility panel changes data-a11y-theme
    const observer = new MutationObserver((mutations) => {
        for (const m of mutations) {
            if (m.attributeName === 'data-a11y-theme' || m.attributeName === 'data-theme') {
                applyFluentTheme();
                break;
            }
        }
    });
    observer.observe(document.documentElement, {
        attributes: true,
        attributeFilter: ['data-a11y-theme', 'data-theme'],
    });

    if (window.matchMedia) {
        const fcQuery = window.matchMedia('(forced-colors: active)');
        const csQuery = window.matchMedia('(prefers-color-scheme: dark)');
        fcQuery.addEventListener?.('change', applyFluentTheme);
        csQuery.addEventListener?.('change', applyFluentTheme);
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initFastAccessibility);
} else {
    initFastAccessibility();
}

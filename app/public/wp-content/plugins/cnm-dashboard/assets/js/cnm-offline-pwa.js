/**
 * CNM Exam Prep — PWA Service Worker Registration & Calm Offline Status Banner
 *
 * - Registers /cnm-sw.js cleanly on HTTPS, localhost, 127.0.0.1, or *.local hosts.
 * - Ensures <link rel="manifest"> and <meta name="theme-color"> are present in <head>.
 * - Listens to window offline/online events and displays a calm, accessible,
 *   high-contrast #cnmOfflineStatusBanner (role="status", aria-live="polite")
 *   supporting both Dark Mode and Daylight Light Mode (WCAG 2.1 AA >= 4.5:1).
 * - Uses strictly DOM-safe createElement/textContent nodes and accessible live regions.
 */
(function () {
    'use strict';

    if (window.__CNM_OFFLINE_PWA_INIT__) {
        return;
    }
    window.__CNM_OFFLINE_PWA_INIT__ = true;

    var BANNER_ID = 'cnmOfflineStatusBanner';
    var STYLE_ID = 'cnmOfflineStatusBannerStyle';
    var wasOffline = false;
    var onlineHideTimer = null;

    function isEligibleForServiceWorker() {
        if (!('serviceWorker' in navigator)) {
            return false;
        }
        var proto = window.location.protocol;
        var host = (window.location.hostname || '').toLowerCase();
        if (proto === 'https:') {
            return true;
        }
        if (host === 'localhost' || host === '127.0.0.1' || host.slice(-6) === '.local') {
            return true;
        }
        return false;
    }

    function ensureHeadPwaTags() {
        var head = document.head || document.getElementsByTagName('head')[0];
        if (!head) {
            return;
        }
        if (!head.querySelector('link[rel="manifest"]')) {
            var link = document.createElement('link');
            link.rel = 'manifest';
            link.href = '/manifest.webmanifest';
            head.appendChild(link);
        }
        if (!head.querySelector('meta[name="theme-color"]')) {
            var meta = document.createElement('meta');
            meta.name = 'theme-color';
            meta.content = '#070E1B';
            head.appendChild(meta);
        }
    }

    function ensureBannerStyles() {
        if (document.getElementById(STYLE_ID)) {
            return;
        }
        var style = document.createElement('style');
        style.id = STYLE_ID;
        style.textContent = ''
            + '#' + BANNER_ID + '{'
            + 'position:fixed;left:16px;right:16px;bottom:16px;z-index:9998;'
            + 'max-width:540px;margin:0 auto;padding:12px 16px;border-radius:12px;'
            + 'display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;'
            + 'background:#132036;border:1px solid #F2B84B;color:#F8FAFC;'
            + 'box-shadow:0 14px 32px rgba(0,0,0,0.45);font-size:13.5px;line-height:1.45;font-weight:500;'
            + '}'
            + '#' + BANNER_ID + '[hidden]{display:none !important;}'
            + '#' + BANNER_ID + '.is-online{background:#0F2A26;border-color:#34D399;color:#ECFDF5;}'
            + '#' + BANNER_ID + ' .cnm-offline-msg{display:flex;align-items:center;gap:10px;flex:1 1 220px;}'
            + '#' + BANNER_ID + ' .cnm-offline-dot{width:10px;height:10px;border-radius:50%;background:#F2B84B;flex-shrink:0;}'
            + '#' + BANNER_ID + '.is-online .cnm-offline-dot{background:#34D399;}'
            + '#' + BANNER_ID + ' .cnm-offline-retry{'
            + 'appearance:none;border:0;border-radius:8px;min-height:36px;padding:6px 14px;'
            + 'background:#F2B84B;color:#17120A;font-size:13px;font-weight:700;cursor:pointer;'
            + '}'
            + '#' + BANNER_ID + ' .cnm-offline-retry:focus-visible{outline:2px solid #FFFFFF;outline-offset:2px;}'
            + 'html[data-cnm-theme="light"] #' + BANNER_ID + '{'
            + 'background:#FEF3C7;border-color:#B45309;color:#78350F;box-shadow:0 12px 28px rgba(15,23,42,0.16);'
            + '}'
            + 'html[data-cnm-theme="light"] #' + BANNER_ID + '.is-online{'
            + 'background:#ECFDF5;border-color:#047857;color:#065F46;'
            + '}'
            + 'html[data-cnm-theme="light"] #' + BANNER_ID + ' .cnm-offline-dot{background:#B45309;}'
            + 'html[data-cnm-theme="light"] #' + BANNER_ID + '.is-online .cnm-offline-dot{background:#047857;}'
            + 'html[data-cnm-theme="light"] #' + BANNER_ID + ' .cnm-offline-retry{'
            + 'background:#78350F;color:#FFFFFF;'
            + '}';

        var target = document.head || document.documentElement;
        if (target) {
            target.appendChild(style);
        }
    }

    function ensureBannerElement() {
        var existing = document.getElementById(BANNER_ID);
        if (existing) {
            return existing;
        }
        if (!document.body) {
            return null;
        }
        ensureBannerStyles();

        var banner = document.createElement('div');
        banner.id = BANNER_ID;
        banner.setAttribute('role', 'status');
        banner.setAttribute('aria-live', 'polite');
        banner.setAttribute('aria-atomic', 'true');
        banner.hidden = true;

        var msgWrap = document.createElement('span');
        msgWrap.className = 'cnm-offline-msg';

        var dot = document.createElement('span');
        dot.className = 'cnm-offline-dot';
        dot.setAttribute('aria-hidden', 'true');

        var text = document.createElement('span');
        text.className = 'cnm-offline-text';
        text.textContent = 'You are offline. Your saved progress stays safe and will sync once reconnected.';

        msgWrap.appendChild(dot);
        msgWrap.appendChild(text);

        var retryBtn = document.createElement('button');
        retryBtn.type = 'button';
        retryBtn.className = 'cnm-offline-retry';
        retryBtn.textContent = 'Retry';
        retryBtn.addEventListener('click', function () {
            window.location.reload();
        });

        banner.appendChild(msgWrap);
        banner.appendChild(retryBtn);
        document.body.appendChild(banner);

        return banner;
    }

    function showOfflineBanner() {
        wasOffline = true;
        if (onlineHideTimer) {
            window.clearTimeout(onlineHideTimer);
            onlineHideTimer = null;
        }
        var banner = ensureBannerElement();
        if (!banner) {
            return;
        }
        banner.classList.remove('is-online');
        var text = banner.querySelector('.cnm-offline-text');
        var retryBtn = banner.querySelector('.cnm-offline-retry');
        if (text) {
            text.textContent = 'You are offline. Saved work stays safe and will sync once your connection returns.';
        }
        if (retryBtn) {
            retryBtn.hidden = false;
        }
        banner.hidden = false;
    }

    function showOnlineRestoredBanner() {
        if (!wasOffline) {
            var existing = document.getElementById(BANNER_ID);
            if (existing) {
                existing.hidden = true;
            }
            return;
        }
        wasOffline = false;
        var banner = ensureBannerElement();
        if (!banner) {
            return;
        }
        banner.classList.add('is-online');
        var text = banner.querySelector('.cnm-offline-text');
        var retryBtn = banner.querySelector('.cnm-offline-retry');
        if (text) {
            text.textContent = 'Back online — your connection has been restored.';
        }
        if (retryBtn) {
            retryBtn.hidden = true;
        }
        banner.hidden = false;

        if (onlineHideTimer) {
            window.clearTimeout(onlineHideTimer);
        }
        onlineHideTimer = window.setTimeout(function () {
            banner.hidden = true;
            banner.classList.remove('is-online');
        }, 4000);
    }

    function registerServiceWorker() {
        if (!isEligibleForServiceWorker()) {
            return;
        }
        try {
            navigator.serviceWorker.register('/cnm-sw.js', { scope: '/' }).catch(function () {
                // Silent fail-safe: offline banner still works even if SW is unavailable
            });
        } catch (e) {
            // Ignore restricted context errors
        }
    }

    function boot() {
        ensureHeadPwaTags();
        ensureBannerElement();

        if (typeof navigator !== 'undefined' && navigator.onLine === false) {
            showOfflineBanner();
        }

        window.addEventListener('offline', showOfflineBanner);
        window.addEventListener('online', showOnlineRestoredBanner);

        if (document.readyState === 'complete') {
            registerServiceWorker();
        } else {
            window.addEventListener('load', registerServiceWorker);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();

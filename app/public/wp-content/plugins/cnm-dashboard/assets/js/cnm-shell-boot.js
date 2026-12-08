/**
 * CNM Shared Boot Config Hydrator
 *
 * Hydrates server-emitted <script type="application/json"> islands into the
 * expected window globals and root attributes without executable inline scripts.
 */
(function () {
    'use strict';

    function parseJsonIsland(id) {
        var el = document.getElementById(id);
        if (!el) return null;
        try {
            return JSON.parse(el.textContent || '{}');
        } catch (err) {
            return null;
        }
    }

    var shellBoot = parseJsonIsland('cnmShellBootConfig');
    if (shellBoot && typeof shellBoot === 'object') {
        if (shellBoot.mode && document.documentElement && !document.documentElement.getAttribute('data-cnm-mode')) {
            document.documentElement.setAttribute('data-cnm-mode', String(shellBoot.mode));
        }
        if (shellBoot.wpApiSettings && typeof shellBoot.wpApiSettings === 'object') {
            window.wpApiSettings = window.wpApiSettings || {};
            if (shellBoot.wpApiSettings.root) {
                window.wpApiSettings.root = shellBoot.wpApiSettings.root;
            }
            if (shellBoot.wpApiSettings.nonce) {
                window.wpApiSettings.nonce = shellBoot.wpApiSettings.nonce;
            }
            if (shellBoot.wpApiSettings.student_id) {
                window.wpApiSettings.student_id = shellBoot.wpApiSettings.student_id;
            }
        }
        if (shellBoot.langConfig) {
            window.CNM_LANG_CONFIG = window.CNM_LANG_CONFIG || shellBoot.langConfig;
            window.CNM_I18N_CONFIG = window.CNM_I18N_CONFIG || window.CNM_LANG_CONFIG;
        }
        if (shellBoot.studentPrefs) {
            window.CNM_STUDENT_PREFS = window.CNM_STUDENT_PREFS || shellBoot.studentPrefs;
        }
    }

    var lpBoot = parseJsonIsland('cnmLessonPlayerBootJson');
    if (lpBoot && typeof lpBoot === 'object') {
        if (lpBoot.restNonce !== undefined) {
            window.cnm_rest = { nonce: lpBoot.restNonce };
        }
        if (lpBoot.playerConfig) {
            window.CNM_LESSON_PLAYER_CONFIG = lpBoot.playerConfig;
        }
        if (lpBoot.practice) {
            window.CNM_PRACTICE = lpBoot.practice;
        }
    }

    var redirectCfg = parseJsonIsland('cnmRedirectConfig');
    if (redirectCfg && redirectCfg.redirectUrl && window.location && typeof window.location.replace === 'function') {
        window.location.replace(redirectCfg.redirectUrl);
    }
})();

/**
 * CNM Admin OS Pre-Paint Theme & Sidebar Rail Bootstrap
 * Must execute synchronously before Admin OS shell renders to prevent FOUC.
 */
(function () {
    'use strict';
    var d = document.documentElement;
    d.classList.add('has-cnm-admin-os');
    try {
        var t = localStorage.getItem('cnm_admin_os_theme');
        d.setAttribute('data-cnm-admin-theme', (t === 'light' || t === 'dark') ? t : 'dark');
        if (localStorage.getItem('cnm_admin_os_rail') === 'collapsed') {
            d.setAttribute('data-cnm-rail-collapsed', '1');
        } else {
            d.removeAttribute('data-cnm-rail-collapsed');
        }
    } catch (e) {
        d.setAttribute('data-cnm-admin-theme', 'dark');
    }
})();

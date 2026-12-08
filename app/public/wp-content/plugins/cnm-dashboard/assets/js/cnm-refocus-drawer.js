(function () {
    'use strict';
    if (window.__cnmRhDrawerInitialized) {
        return;
    }
    window.__cnmRhDrawerInitialized = true;

    function initDrawer() {
        var menuBtn = document.getElementById('cnmRhMenuBtn');
        var closeBtn = document.getElementById('cnmRhDrawerCloseBtn');
        var drawer = document.getElementById('cnmRhNavDrawer');
        var backdrop = document.getElementById('cnmRhBackdrop');
        var lastFocusedBeforeOpen = null;
        var isolatedEls = [];

        if (!drawer) {
            return;
        }

        function isMobile() {
            return window.matchMedia('(max-width: 959px)').matches;
        }

        function unisolateBackground() {
            if (isolatedEls.length > 0) {
                isolatedEls.forEach(function (el) {
                    if (el.getAttribute('data-cnm-drawer-isolated') === 'true') {
                        el.removeAttribute('inert');
                        try { el.inert = false; } catch (e) {}
                        el.removeAttribute('data-cnm-drawer-isolated');
                    }
                });
                isolatedEls = [];
            }
            var stray = document.querySelectorAll('[data-cnm-drawer-isolated]');
            for (var i = 0; i < stray.length; i++) {
                stray[i].removeAttribute('inert');
                try { stray[i].inert = false; } catch (e) {}
                stray[i].removeAttribute('data-cnm-drawer-isolated');
            }
        }

        function isolateBackground() {
            unisolateBackground();
            var curr = drawer;
            while (curr && curr !== document.body) {
                var parent = curr.parentElement;
                if (!parent) {
                    break;
                }
                var siblings = Array.prototype.slice.call(parent.children);
                for (var i = 0; i < siblings.length; i++) {
                    var el = siblings[i];
                    if (
                        el === curr ||
                        el === drawer ||
                        el === backdrop ||
                        el.contains(drawer) ||
                        el.contains(backdrop) ||
                        el.tagName === 'SCRIPT' ||
                        el.tagName === 'STYLE'
                    ) {
                        continue;
                    }
                    if (!el.hasAttribute('inert')) {
                        el.setAttribute('data-cnm-drawer-isolated', 'true');
                        el.setAttribute('inert', '');
                        try { el.inert = true; } catch (e) {}
                        isolatedEls.push(el);
                    }
                }
                curr = parent;
            }
        }

        function openDrawer() {
            if (!drawer) {
                return;
            }
            lastFocusedBeforeOpen = (document.activeElement && document.activeElement !== document.body)
                ? document.activeElement
                : menuBtn;

            drawer.removeAttribute('inert');
            try { drawer.inert = false; } catch (e) {}
            drawer.removeAttribute('aria-hidden');

            drawer.classList.add('is-open');
            drawer.setAttribute('role', 'dialog');
            drawer.setAttribute('aria-modal', 'true');

            if (backdrop) {
                backdrop.classList.add('is-open');
                backdrop.removeAttribute('aria-hidden');
            }
            if (menuBtn) {
                menuBtn.setAttribute('aria-expanded', 'true');
            }

            document.body.classList.add('cnm-rh-drawer-open');
            document.body.classList.add('menu-open');

            isolateBackground();

            if (closeBtn) {
                closeBtn.focus();
            } else {
                var first = drawer.querySelector('a[href], button:not([disabled])');
                if (first) {
                    first.focus();
                }
            }
        }

        function closeDrawer(restoreFocus) {
            if (!drawer) {
                return;
            }

            drawer.classList.remove('is-open');
            drawer.removeAttribute('role');
            drawer.removeAttribute('aria-modal');

            if (backdrop) {
                backdrop.classList.remove('is-open');
                backdrop.setAttribute('aria-hidden', 'true');
            }
            if (menuBtn) {
                menuBtn.setAttribute('aria-expanded', 'false');
            }

            document.body.classList.remove('cnm-rh-drawer-open');
            document.body.classList.remove('menu-open');

            unisolateBackground();

            if (isMobile()) {
                drawer.setAttribute('inert', '');
                try { drawer.inert = true; } catch (e) {}
                drawer.setAttribute('aria-hidden', 'true');
            } else {
                drawer.removeAttribute('inert');
                try { drawer.inert = false; } catch (e) {}
                drawer.removeAttribute('aria-hidden');
            }

            if (restoreFocus) {
                var target = lastFocusedBeforeOpen || menuBtn;
                if (target && typeof target.focus === 'function') {
                    target.focus();
                }
            }
        }

        function syncViewportState() {
            if (isMobile()) {
                if (!drawer.classList.contains('is-open')) {
                    drawer.setAttribute('inert', '');
                    try { drawer.inert = true; } catch (e) {}
                    drawer.setAttribute('aria-hidden', 'true');
                    if (menuBtn) {
                        menuBtn.setAttribute('aria-expanded', 'false');
                    }
                }
            } else {
                if (drawer.classList.contains('is-open')) {
                    closeDrawer(false);
                }
                drawer.removeAttribute('inert');
                try { drawer.inert = false; } catch (e) {}
                drawer.removeAttribute('aria-hidden');
                drawer.removeAttribute('role');
                drawer.removeAttribute('aria-modal');
                unisolateBackground();
                document.body.classList.remove('cnm-rh-drawer-open');
                document.body.classList.remove('menu-open');
                if (menuBtn) {
                    menuBtn.setAttribute('aria-expanded', 'false');
                }
            }
        }

        if (menuBtn) {
            menuBtn.addEventListener('click', function (e) {
                e.preventDefault();
                if (drawer.classList.contains('is-open')) {
                    closeDrawer(true);
                } else {
                    openDrawer();
                }
            });
        }
        if (closeBtn) {
            closeBtn.addEventListener('click', function (e) {
                e.preventDefault();
                closeDrawer(true);
            });
        }
        if (backdrop) {
            backdrop.addEventListener('click', function (e) {
                e.preventDefault();
                closeDrawer(true);
            });
        }

        document.addEventListener('keydown', function (e) {
            if (!drawer || !drawer.classList.contains('is-open') || !isMobile()) {
                return;
            }
            if (e.key === 'Escape') {
                e.preventDefault();
                closeDrawer(true);
                return;
            }
            if (e.key === 'Tab') {
                var focusables = drawer.querySelectorAll(
                    'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
                );
                var visible = Array.prototype.filter.call(focusables, function (el) {
                    return !el.hidden && el.offsetParent !== null;
                });
                if (!visible.length) {
                    e.preventDefault();
                    return;
                }
                var first = visible[0];
                var last = visible[visible.length - 1];
                if (e.shiftKey && (document.activeElement === first || !drawer.contains(document.activeElement))) {
                    e.preventDefault();
                    last.focus();
                } else if (!e.shiftKey && document.activeElement === last) {
                    e.preventDefault();
                    first.focus();
                }
            }
        });

        var mql = window.matchMedia('(max-width: 959px)');
        if (typeof mql.addEventListener === 'function') {
            mql.addEventListener('change', syncViewportState);
        } else if (typeof mql.addListener === 'function') {
            mql.addListener(syncViewportState);
        }
        window.addEventListener('resize', syncViewportState);

        syncViewportState();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initDrawer);
    } else {
        initDrawer();
    }
})();

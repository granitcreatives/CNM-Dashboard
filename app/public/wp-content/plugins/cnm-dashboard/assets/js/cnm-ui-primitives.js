/**
 * CNM Dashboard — Accessible UI Primitives (`window.CNMUI`)
 *
 * Zero-dependency IIFE providing:
 * - CNMUI.toast(message, type = 'info', durationMs = 4200)
 * - CNMUI.alert(message, opts = {}) -> Promise<void>
 * - CNMUI.confirm(message, opts = {}) -> Promise<boolean>
 * - CNMUI.prompt(message, opts = {}) -> Promise<string|null>
 * - CNMUI.trapFocus(containerEl, onEscape) -> release()
 *
 * Security & Accessibility Guarantees:
 * - Strictly textContent + DOM APIs (ZERO innerHTML anywhere — zero XSS risk).
 * - WCAG 2.1 AA focus trapping, Escape/backdrop dismissal, and focus restoration.
 * - Full Dark Mode & Daylight Light Mode styling via assets/css/cnm-design-tokens.css.
 */
(function (root, doc) {
    'use strict';

    if (root.CNMUI && root.CNMUI.__cnmUiVersion === '1.0.0') {
        return;
    }

    var SVG_NS = 'http://www.w3.org/2000/svg';
    var FOCUSABLE_SELECTOR = [
        'a[href]',
        'area[href]',
        'button:not([disabled])',
        'input:not([disabled]):not([type="hidden"])',
        'select:not([disabled])',
        'textarea:not([disabled])',
        '[tabindex]:not([tabindex="-1"])',
        'summary',
        '[contenteditable="true"]'
    ].join(',');

    var MAX_VISIBLE_TOASTS = 5;
    var modalCounter = 0;
    var activeModalCount = 0;

    function normalizeMessage(message) {
        if (message === null || message === undefined) {
            return '';
        }
        return String(message);
    }

    function normalizeTone(type) {
        var t = String(type || 'info').toLowerCase().trim();
        if (t === 'success' || t === 'ok') return 'success';
        if (t === 'warning' || t === 'warn') return 'warning';
        if (t === 'error' || t === 'danger' || t === 'fail') return 'error';
        return 'info';
    }

    function isFocusableVisible(el) {
        if (!el || el.nodeType !== 1) return false;
        if (el.hasAttribute('disabled') || el.getAttribute('aria-hidden') === 'true') return false;
        var style = root.getComputedStyle ? root.getComputedStyle(el) : null;
        if (style) {
            if (style.display === 'none' || style.visibility === 'hidden') return false;
        }
        var rect = el.getBoundingClientRect ? el.getBoundingClientRect() : null;
        if (rect && rect.width === 0 && rect.height === 0) return false;
        return true;
    }

    function getFocusableElements(container) {
        if (!container || !container.querySelectorAll) return [];
        var list = container.querySelectorAll(FOCUSABLE_SELECTOR);
        var visible = [];
        for (var i = 0; i < list.length; i++) {
            if (isFocusableVisible(list[i])) {
                visible.push(list[i]);
            }
        }
        return visible;
    }

    function createSvgIcon(tone) {
        var svg = doc.createElementNS(SVG_NS, 'svg');
        svg.setAttribute('viewBox', '0 0 20 20');
        svg.setAttribute('width', '18');
        svg.setAttribute('height', '18');
        svg.setAttribute('fill', 'none');
        svg.setAttribute('aria-hidden', 'true');
        svg.setAttribute('focusable', 'false');

        var path = doc.createElementNS(SVG_NS, 'path');
        path.setAttribute('stroke', 'currentColor');
        path.setAttribute('stroke-width', '1.8');
        path.setAttribute('stroke-linecap', 'round');
        path.setAttribute('stroke-linejoin', 'round');

        if (tone === 'success') {
            path.setAttribute('d', 'M16.5 5.5L8.25 13.75L4 9.5');
        } else if (tone === 'warning') {
            path.setAttribute('d', 'M10 3.2L17.4 16H2.6L10 3.2ZM10 8V11.5M10 13.8H10.01');
        } else if (tone === 'error') {
            path.setAttribute('d', 'M10 17.5a7.5 7.5 0 1 0 0-15 7.5 7.5 0 0 0 0 15ZM12.5 7.5L7.5 12.5M7.5 7.5L12.5 12.5');
        } else if (tone === 'close') {
            path.setAttribute('d', 'M14.5 5.5L5.5 14.5M5.5 5.5L14.5 14.5');
        } else {
            path.setAttribute('d', 'M10 17.5a7.5 7.5 0 1 0 0-15 7.5 7.5 0 0 0 0 15ZM10 9V13.5M10 6.5H10.01');
        }

        svg.appendChild(path);
        return svg;
    }

    /**
     * Installs a real Tab / Shift+Tab + Escape focus trap on any modal, drawer,
     * or command palette element and returns an idempotent `release()` cleanup function.
     *
     * @param {HTMLElement} containerEl
     * @param {Function} [onEscape]
     * @returns {Function} release
     */
    function trapFocus(containerEl, onEscape) {
        if (!containerEl || containerEl.nodeType !== 1) {
            return function () {};
        }

        var released = false;

        function handleKeyDown(e) {
            if (released) return;
            if (!doc.body || !doc.body.contains(containerEl)) {
                release();
                return;
            }

            if (e.key === 'Escape' || e.key === 'Esc') {
                if (typeof onEscape === 'function') {
                    e.preventDefault();
                    e.stopPropagation();
                    onEscape(e);
                }
                return;
            }

            if (e.key !== 'Tab') {
                return;
            }

            var focusables = getFocusableElements(containerEl);
            if (!focusables.length) {
                e.preventDefault();
                if (!containerEl.hasAttribute('tabindex')) {
                    containerEl.setAttribute('tabindex', '-1');
                }
                try { containerEl.focus(); } catch (err) { /* ignore */ }
                return;
            }

            var first = focusables[0];
            var last = focusables[focusables.length - 1];
            var active = doc.activeElement;

            if (!containerEl.contains(active)) {
                e.preventDefault();
                (e.shiftKey ? last : first).focus();
                return;
            }

            if (e.shiftKey) {
                if (active === first || active === containerEl) {
                    e.preventDefault();
                    last.focus();
                }
            } else {
                if (active === last) {
                    e.preventDefault();
                    first.focus();
                }
            }
        }

        doc.addEventListener('keydown', handleKeyDown, true);

        function release() {
            if (released) return;
            released = true;
            doc.removeEventListener('keydown', handleKeyDown, true);
        }

        return release;
    }

    function ensureToastStack() {
        var stack = doc.getElementById('cnm-ui-toast-stack');
        if (stack) {
            return stack;
        }
        if (!doc.body) {
            return null;
        }
        stack = doc.createElement('div');
        stack.id = 'cnm-ui-toast-stack';
        stack.className = 'cnm-ui-toast-stack';
        stack.setAttribute('role', 'status');
        stack.setAttribute('aria-live', 'polite');
        stack.setAttribute('aria-relevant', 'additions text');
        doc.body.appendChild(stack);
        return stack;
    }

    function dismissToastElement(toastEl) {
        if (!toastEl || toastEl.__cnmDismissed) return;
        toastEl.__cnmDismissed = true;
        if (toastEl.__cnmTimer) {
            clearTimeout(toastEl.__cnmTimer);
            toastEl.__cnmTimer = null;
        }
        toastEl.classList.add('is-leaving');
        setTimeout(function () {
            if (toastEl.parentNode) {
                toastEl.parentNode.removeChild(toastEl);
            }
        }, 180);
    }

    /**
     * Displays a non-blocking stacked notification toast in `#cnm-ui-toast-stack`.
     *
     * @param {string} message
     * @param {'info'|'success'|'warning'|'error'} [type='info']
     * @param {number} [durationMs=4200]
     */
    function toast(message, type, durationMs) {
        var text = normalizeMessage(message);
        var tone = normalizeTone(type);
        var ms = (typeof durationMs === 'number' && !isNaN(durationMs)) ? durationMs : 4200;

        if (!doc.body) {
            var deferredHandle = { dismiss: function () {} };
            doc.addEventListener('DOMContentLoaded', function onReady() {
                doc.removeEventListener('DOMContentLoaded', onReady);
                var realHandle = toast(text, tone, ms);
                if (realHandle && typeof realHandle.dismiss === 'function') {
                    deferredHandle.dismiss = realHandle.dismiss;
                }
            });
            return deferredHandle;
        }

        var stack = ensureToastStack();
        if (!stack) {
            return { dismiss: function () {} };
        }

        while (stack.children.length >= MAX_VISIBLE_TOASTS) {
            dismissToastElement(stack.firstElementChild);
            if (stack.firstElementChild && stack.firstElementChild.parentNode) {
                stack.removeChild(stack.firstElementChild);
            } else {
                break;
            }
        }

        var item = doc.createElement('div');
        item.className = 'cnm-ui-toast cnm-ui-toast--' + tone;
        item.setAttribute('role', 'status');
        item.setAttribute('aria-live', 'polite');
        item.setAttribute('aria-atomic', 'true');

        var iconWrap = doc.createElement('span');
        iconWrap.className = 'cnm-ui-toast__icon';
        iconWrap.setAttribute('aria-hidden', 'true');
        iconWrap.appendChild(createSvgIcon(tone));

        var msgEl = doc.createElement('div');
        msgEl.className = 'cnm-ui-toast__message';
        msgEl.textContent = text;

        var closeBtn = doc.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'cnm-ui-toast__close';
        closeBtn.setAttribute('aria-label', 'Dismiss notification');
        closeBtn.appendChild(createSvgIcon('close'));
        closeBtn.addEventListener('click', function () {
            dismissToastElement(item);
        });

        item.appendChild(iconWrap);
        item.appendChild(msgEl);
        item.appendChild(closeBtn);
        stack.appendChild(item);

        // Trigger enter transition cleanly on next frame
        if (root.requestAnimationFrame) {
            root.requestAnimationFrame(function () {
                item.classList.add('is-visible');
            });
        } else {
            item.classList.add('is-visible');
        }

        var remaining = ms;
        var startedAt = Date.now();

        function startTimer() {
            if (remaining <= 0) return;
            startedAt = Date.now();
            item.__cnmTimer = setTimeout(function () {
                dismissToastElement(item);
            }, remaining);
        }

        function pauseTimer() {
            if (item.__cnmTimer) {
                clearTimeout(item.__cnmTimer);
                item.__cnmTimer = null;
                var elapsed = Date.now() - startedAt;
                remaining = Math.max(800, remaining - elapsed);
            }
        }

        if (ms > 0) {
            startTimer();
            item.addEventListener('mouseenter', pauseTimer);
            item.addEventListener('mouseleave', startTimer);
            item.addEventListener('focusin', pauseTimer);
            item.addEventListener('focusout', startTimer);
        }

        return {
            element: item,
            dismiss: function () {
                dismissToastElement(item);
            }
        };
    }

    function openDialog(config) {
        return new Promise(function (resolve) {
            function mount() {
                modalCounter += 1;
                var uid = 'cnm-ui-dialog-' + modalCounter;
                var titleId = uid + '-title';
                var descId = uid + '-desc';
                var previouslyFocused = doc.activeElement;
                var settled = false;
                var releaseTrap = null;

                var backdrop = doc.createElement('div');
                backdrop.className = 'cnm-ui-modal-backdrop';
                backdrop.setAttribute('data-cnm-ui-modal', uid);

                var dialog = doc.createElement('div');
                dialog.className = 'cnm-ui-modal cnm-ui-modal--' + normalizeTone(config.tone);
                dialog.setAttribute('role', 'dialog');
                dialog.setAttribute('aria-modal', 'true');
                dialog.setAttribute('aria-labelledby', titleId);
                dialog.setAttribute('aria-describedby', descId);
                dialog.setAttribute('tabindex', '-1');

                var header = doc.createElement('div');
                header.className = 'cnm-ui-modal__header';

                var badge = doc.createElement('span');
                badge.className = 'cnm-ui-modal__badge cnm-ui-modal__badge--' + normalizeTone(config.tone);
                badge.setAttribute('aria-hidden', 'true');
                badge.appendChild(createSvgIcon(normalizeTone(config.tone)));

                var titleEl = doc.createElement('h2');
                titleEl.id = titleId;
                titleEl.className = 'cnm-ui-modal__title';
                titleEl.textContent = config.title;

                var closeBtn = doc.createElement('button');
                closeBtn.type = 'button';
                closeBtn.className = 'cnm-ui-modal__close';
                closeBtn.setAttribute('aria-label', 'Close dialog');
                closeBtn.appendChild(createSvgIcon('close'));

                header.appendChild(badge);
                header.appendChild(titleEl);
                header.appendChild(closeBtn);

                var body = doc.createElement('div');
                body.className = 'cnm-ui-modal__body';

                var descEl = doc.createElement('p');
                descEl.id = descId;
                descEl.className = 'cnm-ui-modal__message';
                descEl.textContent = config.message;
                body.appendChild(descEl);

                var inputEl = null;
                if (config.mode === 'prompt') {
                    var fieldWrap = doc.createElement('div');
                    fieldWrap.className = 'cnm-ui-modal__field';

                    var inputId = uid + '-input';
                    var labelEl = doc.createElement('label');
                    labelEl.className = 'cnm-ui-modal__label';
                    labelEl.setAttribute('for', inputId);
                    labelEl.textContent = config.inputLabel || config.title || 'Response';

                    inputEl = doc.createElement('input');
                    inputEl.id = inputId;
                    inputEl.type = config.inputType || 'text';
                    inputEl.className = 'cnm-ui-modal__input';
                    inputEl.value = config.defaultValue;
                    if (config.placeholder) {
                        inputEl.setAttribute('placeholder', config.placeholder);
                    }
                    inputEl.setAttribute('autocomplete', 'off');

                    fieldWrap.appendChild(labelEl);
                    fieldWrap.appendChild(inputEl);
                    body.appendChild(fieldWrap);
                }

                var footer = doc.createElement('div');
                footer.className = 'cnm-ui-modal__footer';

                var cancelBtn = null;
                if (config.mode === 'confirm' || config.mode === 'prompt') {
                    cancelBtn = doc.createElement('button');
                    cancelBtn.type = 'button';
                    cancelBtn.className = 'cnm-ui-btn cnm-ui-btn--secondary';
                    cancelBtn.textContent = config.cancelText;
                    footer.appendChild(cancelBtn);
                }

                var primaryBtn = doc.createElement('button');
                primaryBtn.type = 'button';
                primaryBtn.className = 'cnm-ui-btn ' + (config.danger ? 'cnm-ui-btn--danger' : 'cnm-ui-btn--primary');
                primaryBtn.textContent = config.primaryText;
                footer.appendChild(primaryBtn);

                dialog.appendChild(header);
                dialog.appendChild(body);
                dialog.appendChild(footer);
                backdrop.appendChild(dialog);

                function cleanupAndResolve(value) {
                    if (settled) return;
                    settled = true;
                    if (typeof releaseTrap === 'function') {
                        releaseTrap();
                        releaseTrap = null;
                    }
                    activeModalCount = Math.max(0, activeModalCount - 1);
                    if (activeModalCount === 0 && doc.body) {
                        doc.body.classList.remove('cnm-ui-modal-open');
                    }
                    backdrop.classList.remove('is-open');
                    if (backdrop.parentNode) {
                        backdrop.parentNode.removeChild(backdrop);
                    }
                    if (previouslyFocused && typeof previouslyFocused.focus === 'function' && doc.contains(previouslyFocused)) {
                        try { previouslyFocused.focus(); } catch (err) { /* ignore */ }
                    }
                    resolve(value);
                }

                function dismiss() {
                    if (config.mode === 'confirm') {
                        cleanupAndResolve(false);
                    } else if (config.mode === 'prompt') {
                        cleanupAndResolve(null);
                    } else {
                        cleanupAndResolve(undefined);
                    }
                }

                function confirmAction() {
                    if (config.mode === 'confirm') {
                        cleanupAndResolve(true);
                    } else if (config.mode === 'prompt') {
                        cleanupAndResolve(inputEl ? inputEl.value : '');
                    } else {
                        cleanupAndResolve(undefined);
                    }
                }

                closeBtn.addEventListener('click', dismiss);
                if (cancelBtn) {
                    cancelBtn.addEventListener('click', dismiss);
                }
                primaryBtn.addEventListener('click', confirmAction);

                backdrop.addEventListener('mousedown', function (e) {
                    if (e.target === backdrop) {
                        dismiss();
                    }
                });

                if (inputEl) {
                    inputEl.addEventListener('keydown', function (e) {
                        if (e.key === 'Enter') {
                            e.preventDefault();
                            confirmAction();
                        }
                    });
                }

                doc.body.appendChild(backdrop);
                activeModalCount += 1;
                doc.body.classList.add('cnm-ui-modal-open');

                releaseTrap = trapFocus(dialog, dismiss);

                if (root.requestAnimationFrame) {
                    root.requestAnimationFrame(function () {
                        backdrop.classList.add('is-open');
                    });
                } else {
                    backdrop.classList.add('is-open');
                }

                // Focus initial interactive control
                var initialFocus = inputEl || (config.danger && cancelBtn ? cancelBtn : primaryBtn);
                try {
                    initialFocus.focus();
                    if (inputEl && inputEl.value && typeof inputEl.select === 'function') {
                        inputEl.select();
                    }
                } catch (err) { /* ignore */ }
            }

            if (doc.body) {
                mount();
            } else {
                doc.addEventListener('DOMContentLoaded', function onReady() {
                    doc.removeEventListener('DOMContentLoaded', onReady);
                    mount();
                });
            }
        });
    }

    /**
     * Accessible modal alert dialog.
     *
     * @param {string} message
     * @param {{ title?: string, tone?: string, okText?: string }} [opts]
     * @returns {Promise<void>}
     */
    function alertDialog(message, opts) {
        var o = (opts && typeof opts === 'object') ? opts : {};
        return openDialog({
            mode: 'alert',
            message: normalizeMessage(message),
            title: normalizeMessage(o.title || 'Notice'),
            tone: normalizeTone(o.tone || 'info'),
            primaryText: normalizeMessage(o.okText || 'OK'),
            danger: o.tone === 'error' || o.tone === 'danger'
        });
    }

    /**
     * Accessible modal confirmation dialog.
     *
     * @param {string} message
     * @param {{ title?: string, confirmText?: string, cancelText?: string, danger?: boolean }} [opts]
     * @returns {Promise<boolean>}
     */
    function confirmDialog(message, opts) {
        var o = (opts && typeof opts === 'object') ? opts : {};
        var isDanger = Boolean(o.danger || o.tone === 'danger' || o.tone === 'error');
        return openDialog({
            mode: 'confirm',
            message: normalizeMessage(message),
            title: normalizeMessage(o.title || (isDanger ? 'Confirm Action' : 'Please Confirm')),
            tone: isDanger ? 'error' : normalizeTone(o.tone || 'warning'),
            primaryText: normalizeMessage(o.confirmText || 'Confirm'),
            cancelText: normalizeMessage(o.cancelText || 'Cancel'),
            danger: isDanger
        });
    }

    /**
     * Accessible modal prompt dialog with labelled input.
     *
     * @param {string} message
     * @param {{ title?: string, defaultValue?: string, placeholder?: string, confirmText?: string, cancelText?: string, inputLabel?: string, inputType?: string }} [opts]
     * @returns {Promise<string|null>}
     */
    function promptDialog(message, opts) {
        var o = (opts && typeof opts === 'object') ? opts : {};
        return openDialog({
            mode: 'prompt',
            message: normalizeMessage(message),
            title: normalizeMessage(o.title || 'Enter Details'),
            tone: normalizeTone(o.tone || 'info'),
            defaultValue: (o.defaultValue !== undefined && o.defaultValue !== null) ? String(o.defaultValue) : '',
            placeholder: o.placeholder ? String(o.placeholder) : '',
            inputLabel: o.inputLabel ? String(o.inputLabel) : '',
            inputType: o.inputType ? String(o.inputType) : 'text',
            primaryText: normalizeMessage(o.confirmText || 'Save'),
            cancelText: normalizeMessage(o.cancelText || 'Cancel'),
            danger: false
        });
    }

    root.CNMUI = {
        __cnmUiVersion: '1.0.0',
        toast: toast,
        alert: alertDialog,
        confirm: confirmDialog,
        prompt: promptDialog,
        trapFocus: trapFocus
    };
})(window, document);

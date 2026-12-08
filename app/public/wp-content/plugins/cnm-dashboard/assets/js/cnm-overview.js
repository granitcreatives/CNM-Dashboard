(function () {
    'use strict';

    var bootEl = document.getElementById('cnmOverviewBootJson');
    var boot = {};
    if (bootEl && bootEl.textContent) {
        try {
            boot = JSON.parse(bootEl.textContent) || {};
        } catch (e) {
            boot = {};
        }
    }

    if (boot.pulseConfig) {
        window.CNM_PULSE_CONFIG = boot.pulseConfig;
    }
    if (Array.isArray(boot.coursesWithLessons)) {
        window.cnmCoursesWithLessons = boot.coursesWithLessons;
    }
    if (Array.isArray(boot.dueReviewItems)) {
        window.cnmInitialDueReviewItems = boot.dueReviewItems;
    }

    var rawInitHash = String(window.location.hash || '').trim();
    window.__cnmInitialSettingsHash = rawInitHash;

    var ROUTE_MAP = {
        'dashboard': { pageId: 'page-today', hash: '#today', bc: 'Workspace / Today' },
        'today': { pageId: 'page-today', hash: '#today', bc: 'Workspace / Today' },
        'learn': { pageId: 'page-learn', hash: '#learn', bc: 'Workspace / Learn' },
        'practice': { pageId: 'page-practice', hash: '#practice', bc: 'Workspace / Practice & tests' },
        'practice-tests': { pageId: 'page-practice', hash: '#practice', bc: 'Workspace / Practice & tests' },
        'plan': { pageId: 'page-plan', hash: '#plan', bc: 'Workspace / Plan & revise' },
        'plan-revise': { pageId: 'page-plan', hash: '#plan', bc: 'Workspace / Plan & revise' },
        'support': { pageId: 'page-support', hash: '#support', bc: 'Workspace / Support', supportTab: 'tutorial' },
        'tutorial': { pageId: 'page-support', hash: '#support', bc: 'Workspace / Support', supportTab: 'tutorial' },
        'programs': { pageId: 'page-programs', hash: '#programs', bc: 'Workspace / My programs' },
        'my-programs': { pageId: 'page-programs', hash: '#programs', bc: 'Workspace / My programs' },
        'revision': { pageId: 'page-revision', hash: '#revision', bc: 'Workspace / Plan & revise' },
        'review-queue': { pageId: 'page-revision', hash: '#revision', bc: 'Workspace / Plan & revise' },
        'add-test': { pageId: 'page-add-test', hash: '#add-test', bc: 'Workspace / Practice & tests / Log Test Result', interceptAppJs: true },
        'test-history': { pageId: 'page-test-history', hash: '#test-history', bc: 'Workspace / Practice & tests / Test History', interceptAppJs: true },
        'test-analysis': { pageId: 'page-test-history', hash: '#test-history', bc: 'Workspace / Practice & tests / Test History', interceptAppJs: true },
        'study-planner': { pageId: 'page-study-planner', hash: '#study-planner', bc: 'Workspace / Plan & revise / Study Planner', interceptAppJs: true },
        'profile-settings': { pageId: 'page-settings', hash: '#profile-settings', bc: 'Workspace / Profile Settings', interceptAppJs: true },
        'settings': { pageId: 'page-settings', hash: '#settings', bc: 'Workspace / Profile Settings', interceptAppJs: true }
    };

    var LEGACY_HASH_REDIRECTS = boot.legacyRedirects || {};

    function normalizeKey(val) {
        return String(val || '').trim().replace(/^.*#/, '').toLowerCase().replace(/[\s_]+/g, '-');
    }

    function resolveLegacyRedirect(key) {
        var target = LEGACY_HASH_REDIRECTS[key];
        if (!target) {
            return '';
        }
        var qs = window.location.search || '';
        if (qs && target.indexOf('?') === -1) {
            return target + qs;
        }
        return target;
    }

    var initKey = normalizeKey(rawInitHash);
    var initRedirect = resolveLegacyRedirect(initKey);
    if (initRedirect) {
        window.location.replace(initRedirect);
        return;
    }

    if (ROUTE_MAP[initKey] && ROUTE_MAP[initKey].interceptAppJs && window.history && window.history.replaceState) {
        window.history.replaceState(null, '', window.location.pathname + window.location.search);
    }

    function activateSpaPane(routeVal) {
        var key = normalizeKey(routeVal);
        var legacyRedirect = resolveLegacyRedirect(key);
        if (legacyRedirect) {
            window.location.replace(legacyRedirect);
            return true;
        }
        var cfg = ROUTE_MAP[key];
        if (cfg && cfg.redirectUrl) {
            window.location.replace(cfg.redirectUrl);
            return true;
        }
        var pageId = cfg ? cfg.pageId : ('page-' + key);
        var targetPage = document.getElementById(pageId);
        if (!targetPage) {
            return false;
        }

        document.querySelectorAll('.cnm-content-page').forEach(function (el) {
            if (el.id === pageId) {
                el.classList.add('active');
                el.style.display = 'block';
            } else {
                el.classList.remove('active');
                el.style.display = 'none';
            }
        });

        var devPlaceholder = document.getElementById('cnm-dev-placeholder');
        if (devPlaceholder) {
            devPlaceholder.style.display = 'none';
        }

        var bc = document.getElementById('breadcrumb');
        if (pageId === 'page-support') {
            var desiredTab = (cfg && cfg.supportTab) ? cfg.supportTab : (window.__cnmRequestedSupportTab || 'tutorial');
            if (key === 'support' && window.__cnmRequestedSupportTab === 'doubts') {
                desiredTab = 'doubts';
            }
            if (typeof window.cnmSwitchSupportTab === 'function') {
                window.cnmSwitchSupportTab(desiredTab);
            }
            if (bc) {
                bc.textContent = 'Workspace / Support';
            }
        } else if (bc) {
            bc.textContent = cfg ? cfg.bc : ('Workspace / ' + key.replace(/-/g, ' '));
        }

        var targetHash = cfg ? cfg.hash : ('#' + key);
        if (window.location.hash !== targetHash && window.history && window.history.replaceState) {
            window.history.replaceState(null, '', targetHash);
        }
        window.scrollTo({ top: 0, behavior: 'instant' });
        return true;
    }

    window.cnmActivateSpaPane = activateSpaPane;
    window.cnmNavigateTo = activateSpaPane;
    window.cnmActivateOperatorSettings = function (h) {
        return activateSpaPane(h || '#profile-settings');
    };

    if (initKey && ROUTE_MAP[initKey]) {
        document.addEventListener('DOMContentLoaded', function () {
            setTimeout(function () { activateSpaPane(initKey); }, 0);
            setTimeout(function () { activateSpaPane(initKey); }, 60);
        });
    }

    window.addEventListener('hashchange', function (e) {
        var k = normalizeKey(window.location.hash);
        var legacyUrl = resolveLegacyRedirect(k);
        if (legacyUrl) {
            e.stopImmediatePropagation();
            window.location.replace(legacyUrl);
            return;
        }
        if (ROUTE_MAP[k] && ROUTE_MAP[k].interceptAppJs) {
            e.stopImmediatePropagation();
            activateSpaPane(k);
        } else if (ROUTE_MAP[k]) {
            setTimeout(function () { activateSpaPane(k); }, 0);
        }
    }, true);

    document.addEventListener('click', function (e) {
        var link = e.target && e.target.closest ? e.target.closest('a[href*="#"], [data-target]') : null;
        if (!link) {
            return;
        }
        var href = link.getAttribute('href') || '';
        var dt = link.getAttribute('data-target') || '';
        var k = '';
        if (href.indexOf('#') !== -1) {
            var pathPart = href.split('#')[0];
            if (!pathPart || pathPart === window.location.pathname || pathPart.slice(-10) === '/dashboard') {
                k = normalizeKey(href);
            }
        } else if (dt) {
            k = normalizeKey(dt);
        }
        if (!k) {
            return;
        }
        var legacyUrl = resolveLegacyRedirect(k);
        if (legacyUrl) {
            e.preventDefault();
            e.stopImmediatePropagation();
            window.location.replace(legacyUrl);
            return;
        }
        if (ROUTE_MAP[k] && ROUTE_MAP[k].interceptAppJs) {
            if (document.getElementById(ROUTE_MAP[k].pageId)) {
                e.preventDefault();
                e.stopImmediatePropagation();
                activateSpaPane(k);
            }
        }
    }, true);

    function initOverviewUi() {
        var tabBtns = Array.prototype.slice.call(document.querySelectorAll('#cnmSupportHubTabs .cnm-support-tab-btn'));
        var panes = {
            tutorial: document.getElementById('supportPaneTutorial'),
            relief: document.getElementById('supportPaneRelief')
        };
        window.cnmSwitchSupportTab = function (tabKey) {
            var key = (tabKey === 'relief') ? 'relief' : 'tutorial';
            tabBtns.forEach(function (btn) {
                var isMatch = btn.getAttribute('data-support-tab') === key;
                btn.classList.toggle('is-active', isMatch);
                btn.setAttribute('aria-selected', isMatch ? 'true' : 'false');
            });
            Object.keys(panes).forEach(function (k) {
                if (panes[k]) {
                    panes[k].style.display = (k === key) ? 'block' : 'none';
                }
            });
            var bc = document.getElementById('breadcrumb');
            if (bc) {
                bc.textContent = 'Workspace / Support';
            }
        };
        tabBtns.forEach(function (btn) {
            btn.addEventListener('click', function () {
                window.cnmSwitchSupportTab(btn.getAttribute('data-support-tab') || 'tutorial');
            });
        });

        function setDrawerOpen(drawer, open) {
            if (!drawer) {
                return;
            }
            drawer.classList.toggle('is-open', Boolean(open));
            var btn = drawer.querySelector('.cnm-progressive-drawer__toggle');
            if (btn) {
                btn.setAttribute('aria-expanded', open ? 'true' : 'false');
                var caret = btn.querySelector('.cnm-progressive-drawer__caret');
                if (caret) {
                    caret.textContent = open ? 'Collapse \u25B4' : 'Expand \u25BE';
                }
            }
        }

        function setBonusMovesOpen(open) {
            var list = document.getElementById('cnmTbMoves');
            var btn = document.getElementById('cnmTbBonusMovesToggle');
            if (!list || !btn) {
                return;
            }
            list.classList.toggle('is-all-moves-open', Boolean(open));
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            var count = parseInt(btn.getAttribute('data-bonus-count') || '2', 10);
            var plural = count === 1 ? '' : 's';
            btn.textContent = open
                ? ('Hide ' + count + ' optional bonus move' + plural + ' \u25B4')
                : ('After #1: Show ' + count + ' optional bonus move' + plural + ' \u25BE');
        }

        document.querySelectorAll('.cnm-progressive-drawer__toggle').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var drawer = btn.closest('.cnm-progressive-drawer');
                if (!drawer) {
                    return;
                }
                setDrawerOpen(drawer, !drawer.classList.contains('is-open'));
            });
        });

        var bonusBtn = document.getElementById('cnmTbBonusMovesToggle');
        if (bonusBtn) {
            bonusBtn.addEventListener('click', function () {
                var list = document.getElementById('cnmTbMoves');
                var isOpen = list ? list.classList.contains('is-all-moves-open') : false;
                setBonusMovesOpen(!isOpen);
            });
        }

        var freshSlateBtn = document.getElementById('cnmFreshSlateMvdBtn');
        if (freshSlateBtn) {
            freshSlateBtn.addEventListener('click', function () {
                var mvdPill = document.getElementById('cnmVibeMvd');
                if (mvdPill && !mvdPill.disabled) {
                    mvdPill.click();
                }
                var tb = document.getElementById('cnmTacticalBriefingCard');
                if (tb && typeof tb.scrollIntoView === 'function') {
                    tb.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            });
        }

        var revCapBtn = document.getElementById('cnmRevBatchCapToggle');
        var revWrap = document.getElementById('remainingQueueItemsInnerWrap');
        if (revCapBtn && revWrap) {
            revCapBtn.addEventListener('click', function () {
                var isCapped = revWrap.classList.toggle('is-batch-capped');
                revCapBtn.setAttribute('aria-expanded', isCapped ? 'false' : 'true');
                revCapBtn.textContent = isCapped ? 'Show All Due Items' : 'Focus on Top 5 Today (Calm Mode)';
            });
            revCapBtn.textContent = revWrap.classList.contains('is-batch-capped') ? 'Show All Due Items' : 'Focus on Top 5 Today (Calm Mode)';
        }

        (function initHeaderDropdowns() {
            var dropdownConfigs = [
                { wrapId: 'cnmHeaderProgramsDropdown', btnId: 'cnmHeaderProgramsBtn', menuId: 'cnmHeaderProgramsMenu' },
                { wrapId: 'cnmHeaderAccountDropdown', btnId: 'cnmHeaderAccountBtn', menuId: 'cnmHeaderAccountMenu' }
            ];
            var items = [];
            dropdownConfigs.forEach(function (cfg) {
                var wrap = document.getElementById(cfg.wrapId);
                var btn = document.getElementById(cfg.btnId);
                var menu = document.getElementById(cfg.menuId);
                if (wrap && btn && menu) {
                    items.push({ wrap: wrap, btn: btn, menu: menu });
                }
            });
            if (!items.length) {
                return;
            }
            function closeAll(exceptItem) {
                items.forEach(function (item) {
                    if (exceptItem && item === exceptItem) {
                        return;
                    }
                    item.menu.hidden = true;
                    item.btn.setAttribute('aria-expanded', 'false');
                });
            }
            items.forEach(function (item) {
                item.btn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    var willOpen = item.menu.hidden;
                    closeAll(item);
                    item.menu.hidden = !willOpen;
                    item.btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
                });
                item.menu.addEventListener('click', function (e) {
                    if (e.target && e.target.closest && e.target.closest('a')) {
                        closeAll();
                    }
                });
            });
            document.addEventListener('click', function (e) {
                var insideAny = items.some(function (item) { return item.wrap.contains(e.target); });
                if (!insideAny) {
                    closeAll();
                }
            });
            document.addEventListener('keydown', function (e) {
                if (e.key !== 'Escape') {
                    return;
                }
                var openItem = items.find(function (item) { return !item.menu.hidden; });
                if (openItem) {
                    closeAll();
                    openItem.btn.focus();
                }
            });
        })();

        document.addEventListener('click', function (e) {
            var chk = e.target && e.target.closest ? e.target.closest('button.check[data-task-id]') : null;
            if (chk && !chk.classList.contains('done') && typeof window.cnmCelebrateWin === 'function') {
                setTimeout(function () {
                    if (chk.classList.contains('done')) {
                        window.cnmCelebrateWin({ title: 'Task Completed \u2713', subtext: 'Saved to your study plan.', tone: 'emerald' });
                    }
                }, 450);
            }
            var revBtn = e.target && e.target.closest ? e.target.closest('[data-action="rate-review"], .cnm-rev-rate-btn') : null;
            if (revBtn && typeof window.cnmCelebrateWin === 'function') {
                window.cnmCelebrateWin({ title: 'Review Saved \u2713', subtext: 'Next review date updated.', tone: 'gold' });
            }
        });

        function notifyOverview(message, type) {
            var text = String(message || '');
            var tone = type || 'info';
            if (window.CNMUI && typeof window.CNMUI.toast === 'function') {
                window.CNMUI.toast(text, tone);
                return;
            }
            var fallbackToast = document.getElementById('toast');
            if (fallbackToast) {
                fallbackToast.textContent = text;
                fallbackToast.classList.add('show');
                setTimeout(function () { fallbackToast.classList.remove('show'); }, 4000);
            }
        }

        var restNonce = (boot.pulseConfig && boot.pulseConfig.nonce) ? boot.pulseConfig.nonce : '';
        var studentId = (boot.pulseConfig && boot.pulseConfig.targetStudentId) ? boot.pulseConfig.targetStudentId : 0;

        window.cnmCompleteMission = function (missionSlot, missionTitle) {
            fetch('/wp-json/cnm-dashboard/v1/dashboard/mission/complete', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': restNonce
                },
                body: JSON.stringify({
                    mission_slot: missionSlot,
                    mission_title: missionTitle,
                    student_id: studentId
                })
            })
            .then(function (res) {
                if (!res.ok) {
                    throw new Error('Failed to mark mission as completed.');
                }
                return res.json();
            })
            .then(function () {
                window.location.reload();
            })
            .catch(function (err) {
                notifyOverview(err && err.message ? err.message : 'Failed to mark mission as completed.', 'error');
            });
        };

        var settingsForm = document.getElementById('cnm-settings-form');
        if (settingsForm) {
            settingsForm.addEventListener('submit', function (e) {
                e.preventDefault();
                var displayName = (document.getElementById('settings_display_name') || {}).value || '';
                displayName = displayName.trim();
                if (!displayName) {
                    notifyOverview('Display name cannot be empty.', 'warning');
                    return;
                }
                var payload = {
                    display_name: displayName,
                    cnm_settings_email_digests: document.getElementById('settings_email_digests').checked ? 1 : 0,
                    cnm_settings_sponsor_alerts: document.getElementById('settings_sponsor_alerts').checked ? 1 : 0,
                    cnm_settings_radar_alerts: document.getElementById('settings_radar_alerts').checked ? 1 : 0,
                    cnm_settings_mission_pings: document.getElementById('settings_mission_pings').checked ? 1 : 0,
                    student_id: studentId
                };
                fetch('/wp-json/cnm-dashboard/v1/dashboard/settings', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': restNonce
                    },
                    body: JSON.stringify(payload)
                })
                .then(function (res) {
                    return res.json().then(function (data) {
                        if (!res.ok) {
                            throw new Error(data.error || 'Server error occurred.');
                        }
                        return data;
                    });
                })
                .then(function () {
                    notifyOverview('Settings updated successfully!', 'success');
                    setTimeout(function () { window.location.reload(); }, 700);
                })
                .catch(function (err) {
                    notifyOverview('Failed to save settings: ' + (err && err.message ? err.message : 'Please retry.'), 'error');
                });
            });
        }
    }

    function applyOverviewPrefs(prefs) {
        if (!prefs || typeof prefs !== 'object') {
            return;
        }
        var r = prefs.study_rhythm || {};
        var n = prefs.notifications || {};
        var mins = parseInt(r.default_focus_minutes, 10);
        if (mins === 25 || mins === 50 || mins === 90) {
            var focusLinks = document.querySelectorAll('a[href*="/dashboard/refocus/focus-blocks"]');
            for (var i = 0; i < focusLinks.length; i++) {
                var href = focusLinks[i].getAttribute('href') || '';
                if (href.indexOf('suggested_duration=') !== -1) {
                    focusLinks[i].setAttribute('href', href.replace(/suggested_duration=\d+/, 'suggested_duration=' + mins));
                }
            }
        }
        if (n.inapp_weekly_review === false) {
            document.querySelectorAll('a[href*="/dashboard/refocus/weekly-review"]').forEach(function (el) { el.style.display = 'none'; });
        }
        if (n.inapp_due_recall === false) {
            document.querySelectorAll('.cnm-due-recall-badge, #cnmDueRecallBadge').forEach(function (el) { el.style.display = 'none'; });
        }
        var cap = typeof r.batch_cap === 'number' ? r.batch_cap : null;
        if (cap === 3 || cap === 5) {
            var revItems = document.querySelectorAll('#page-revision .task, #page-revision .cnm-rh-task-item');
            for (var j = 0; j < revItems.length; j++) {
                revItems[j].style.display = j < cap ? '' : 'none';
            }
        }
    }

    if (!window.__cnmOverviewPrefsConsumerWired) {
        window.__cnmOverviewPrefsConsumerWired = true;
        window.addEventListener('cnm:prefs-changed', function (e) {
            if (e && e.detail) {
                applyOverviewPrefs(e.detail);
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            initOverviewUi();
            var payload = window.CNM_STUDENT_PREFS || {};
            if (payload.prefs) {
                applyOverviewPrefs(payload.prefs);
            }
        });
    } else {
        initOverviewUi();
        var payload = window.CNM_STUDENT_PREFS || {};
        if (payload.prefs) {
            applyOverviewPrefs(payload.prefs);
        }
    }
})();

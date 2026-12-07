/**
 * CNM Admin OS v2 — Client Runtime Controller
 *
 * Responsibilities:
 * 1. Collapsible Desktop Left Sidebar (252px <-> 68px) persisted in localStorage ('cnm_admin_os_rail')
 * 2. Instant Dual-Theme Controller ('dark' <-> 'light') persisted in localStorage ('cnm_admin_os_theme')
 * 3. Global Ctrl+K / Cmd+K Operator Command Palette (#cnm-os-cmdk-modal) with keyboard navigation,
 *    instant client-side actions/consoles, and debounced /wp-json/cnm-dashboard/v1/admin/omnibar search.
 */
(function () {
    'use strict';

    if (window.__cnmAdminOsShellInitialized) {
        return;
    }
    window.__cnmAdminOsShellInitialized = true;

    var STORAGE_THEME_KEY = 'cnm_admin_os_theme';
    var STORAGE_RAIL_KEY = 'cnm_admin_os_rail';

    function safeGetStorage(key) {
        try {
            return window.localStorage.getItem(key);
        } catch (e) {
            return null;
        }
    }

    function safeSetStorage(key, val) {
        try {
            window.localStorage.setItem(key, val);
        } catch (e) {
            // Ignore private-mode storage quota errors
        }
    }

    function getInitials(name) {
        var clean = String(name || '').trim();
        if (!clean) {
            return 'ST';
        }
        var parts = clean.split(/\s+/).filter(Boolean);
        if (parts.length >= 2) {
            return (parts[0].charAt(0) + parts[1].charAt(0)).toUpperCase();
        }
        return clean.slice(0, 2).toUpperCase();
    }

    function initAdminOsShell() {
        var docEl = document.documentElement;
        docEl.classList.add('has-cnm-admin-os');

        /* ------------------------------------------------------------------
           1. Dual-Theme State & Segmented Toggle
           ------------------------------------------------------------------ */
        var btnThemeDark = document.getElementById('cnm-os-theme-dark');
        var btnThemeLight = document.getElementById('cnm-os-theme-light');

        function getCurrentTheme() {
            var attr = docEl.getAttribute('data-cnm-admin-theme');
            return attr === 'light' ? 'light' : 'dark';
        }

        function syncThemeButtons(theme) {
            var isLight = theme === 'light';
            if (btnThemeDark) {
                btnThemeDark.classList.toggle('is-active', !isLight);
                btnThemeDark.setAttribute('aria-pressed', !isLight ? 'true' : 'false');
            }
            if (btnThemeLight) {
                btnThemeLight.classList.toggle('is-active', isLight);
                btnThemeLight.setAttribute('aria-pressed', isLight ? 'true' : 'false');
            }
        }

        function setAdminTheme(nextTheme) {
            var resolved = nextTheme === 'light' ? 'light' : 'dark';
            docEl.setAttribute('data-cnm-admin-theme', resolved);
            safeSetStorage(STORAGE_THEME_KEY, resolved);
            syncThemeButtons(resolved);
        }

        window.cnmSetAdminTheme = setAdminTheme;
        syncThemeButtons(getCurrentTheme());

        if (btnThemeDark) {
            btnThemeDark.addEventListener('click', function () {
                setAdminTheme('dark');
            });
        }
        if (btnThemeLight) {
            btnThemeLight.addEventListener('click', function () {
                setAdminTheme('light');
            });
        }

        /* ------------------------------------------------------------------
           2. Collapsible Desktop Sidebar Rail (252px <-> 68px)
           ------------------------------------------------------------------ */
        var railCollapseBtn = document.getElementById('cnm-os-rail-collapse-btn');
        var topbarRailBtn = document.getElementById('cnm-os-topbar-rail-btn');

        function isRailCollapsed() {
            return docEl.getAttribute('data-cnm-rail-collapsed') === '1';
        }

        function syncRailButtons(collapsed) {
            var expandedStr = collapsed ? 'false' : 'true';
            if (railCollapseBtn) {
                railCollapseBtn.setAttribute('aria-expanded', expandedStr);
                railCollapseBtn.setAttribute('title', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
            }
            if (topbarRailBtn) {
                topbarRailBtn.setAttribute('aria-expanded', expandedStr);
                topbarRailBtn.setAttribute('title', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
            }
        }

        function setRailCollapsed(collapsed) {
            if (collapsed) {
                docEl.setAttribute('data-cnm-rail-collapsed', '1');
                safeSetStorage(STORAGE_RAIL_KEY, 'collapsed');
            } else {
                docEl.removeAttribute('data-cnm-rail-collapsed');
                safeSetStorage(STORAGE_RAIL_KEY, 'expanded');
            }
            syncRailButtons(Boolean(collapsed));
        }

        function toggleRailCollapsed() {
            setRailCollapsed(!isRailCollapsed());
        }

        syncRailButtons(isRailCollapsed());

        if (railCollapseBtn) {
            railCollapseBtn.addEventListener('click', toggleRailCollapsed);
        }
        if (topbarRailBtn) {
            topbarRailBtn.addEventListener('click', toggleRailCollapsed);
        }

        /* ------------------------------------------------------------------
           2B. Live IST Telemetry Clock (#cnm-os-live-clock)
           ------------------------------------------------------------------ */
        var liveClockEl = document.getElementById('cnm-os-live-clock');
        if (liveClockEl) {
            var updateLiveClock = function () {
                try {
                    var now = new Date();
                    var istStr = now.toLocaleTimeString('en-GB', {
                        timeZone: 'Asia/Kolkata',
                        hour12: false,
                        hour: '2-digit',
                        minute: '2-digit',
                        second: '2-digit'
                    });
                    liveClockEl.textContent = istStr + ' IST';
                } catch (e) {
                    // Preserve server-rendered IST time on older runtimes
                }
            };
            updateLiveClock();
            window.setInterval(updateLiveClock, 1000);
        }

        /* ------------------------------------------------------------------
           3. Global Ctrl+K / Cmd+K Operator Command Palette
           ------------------------------------------------------------------ */
        var modal = document.getElementById('cnm-os-cmdk-modal');
        var triggerBtn = document.getElementById('cnm-os-cmdk-trigger');
        var inputEl = document.getElementById('cnm-os-cmdk-input');
        var closeBtn = document.getElementById('cnm-os-cmdk-close');
        var resultsEl = document.getElementById('cnm-os-cmdk-results');
        var spinnerEl = document.getElementById('cnm-os-cmdk-spinner');

        if (!modal || !inputEl || !resultsEl) {
            return;
        }

        var isAdmin = modal.getAttribute('data-is-admin') === '1';
        var restRoot = modal.getAttribute('data-rest-root')
            || (window.wpApiSettings && window.wpApiSettings.root)
            || '/wp-json/';
        if (restRoot.charAt(restRoot.length - 1) !== '/') {
            restRoot += '/';
        }
        var restNonce = modal.getAttribute('data-rest-nonce')
            || (window.wpApiSettings && window.wpApiSettings.nonce)
            || '';
        var adminUrl = modal.getAttribute('data-admin-url') || '/admin';
        var latestSwitchUrl = modal.getAttribute('data-switch-url') || '/admin/switch';
        var latestSwitchNonce = modal.getAttribute('data-switch-nonce') || '';
        var switchedStudentId = parseInt(modal.getAttribute('data-switched-student') || '0', 10) || 0;

        var consolesList = [];
        try {
            var rawConsoles = modal.getAttribute('data-consoles') || '[]';
            var parsedConsoles = JSON.parse(rawConsoles);
            if (Array.isArray(parsedConsoles)) {
                consolesList = parsedConsoles;
            }
        } catch (err) {
            consolesList = [];
        }

        var isOpen = false;
        var lastFocusedEl = null;
        var selectedIndex = 0;
        var currentEntries = [];
        var remoteState = {
            students: [],
            courses: [],
            loadedOnce: false
        };
        var debounceTimer = null;
        var activeAbortController = null;

        function isStudentRowLoadedOnPage(studentId) {
            var numericId = Number(studentId);
            if (!numericId) {
                return false;
            }
            var jsonScript = document.getElementById('cnm-admin-student-rows-json');
            if (jsonScript && jsonScript.textContent) {
                try {
                    var data = JSON.parse(jsonScript.textContent);
                    if (Array.isArray(data)) {
                        return data.some(function (row) {
                            return row && Number(row.id) === numericId;
                        });
                    }
                    if (data && typeof data === 'object') {
                        return Boolean(data[String(numericId)] || data[numericId]);
                    }
                } catch (e) {
                    // Fallback to DOM check
                }
            }
            return Boolean(document.querySelector('.cnm-btn-inspect-360[data-student-id="' + String(numericId) + '"]'));
        }

        function submitStudentSwitch(studentId) {
            if (!latestSwitchUrl || !latestSwitchNonce) {
                return;
            }
            var form = document.createElement('form');
            form.method = 'POST';
            form.action = latestSwitchUrl;
            form.style.display = 'none';

            var nonceInput = document.createElement('input');
            nonceInput.type = 'hidden';
            nonceInput.name = 'cnm_admin_switch_nonce';
            nonceInput.value = latestSwitchNonce;
            form.appendChild(nonceInput);

            var idInput = document.createElement('input');
            idInput.type = 'hidden';
            idInput.name = 'student_id';
            idInput.value = String(Number(studentId) || 0);
            form.appendChild(idInput);

            document.body.appendChild(form);
            form.submit();
        }

        function inspectStudentFromOmnibar(stu) {
            var sid = Number(stu && stu.id ? stu.id : 0);
            var fallbackUrl = (stu && stu.inspect_url)
                ? String(stu.inspect_url)
                : (adminUrl + (adminUrl.indexOf('?') === -1 ? '?' : '&') + 'search=' + encodeURIComponent('#' + sid) + '&inspect_student=' + encodeURIComponent(String(sid)));

            closeCmdk(false);

            if (sid > 0 && typeof window.cnmOpenStudent360 === 'function' && isStudentRowLoadedOnPage(sid)) {
                window.cnmOpenStudent360(sid);
                return;
            }
            window.location.href = fallbackUrl;
        }

        function triggerProvisionStudent() {
            closeCmdk(false);
            if (typeof window.cnmOpenProvisionDrawer === 'function') {
                window.cnmOpenProvisionDrawer();
                return;
            }
            var sep = adminUrl.indexOf('?') === -1 ? '?' : '&';
            window.location.href = adminUrl + sep + 'open_provision=1';
        }

        function buildQuickActions(queryLower) {
            var actions = [];
            var curTheme = getCurrentTheme();

            if (isAdmin) {
                actions.push({
                    id: 'act-provision-student',
                    icon: '+',
                    title: '+ Enroll New Scholar',
                    subtitle: 'Provision scholar identity with 5R engine entitlements',
                    badge: 'Action',
                    keywords: 'provision enroll create add new student scholar account register',
                    onSelect: triggerProvisionStudent
                });

                if (switchedStudentId > 0 && latestSwitchNonce) {
                    actions.push({
                        id: 'act-exit-switch',
                        icon: '↩',
                        title: 'Exit Switched Scholar Context (#' + String(switchedStudentId) + ')',
                        subtitle: 'Clear impersonation cookie and return to Lab Command',
                        badge: 'Session',
                        keywords: 'exit clear stop switch impersonate student scholar',
                        onSelect: function () {
                            closeCmdk(false);
                            submitStudentSwitch(0);
                        }
                    });
                }
            }

            if (curTheme === 'dark') {
                actions.push({
                    id: 'act-theme-light',
                    icon: '☀',
                    title: 'Switch to Alabaster Lab Surface',
                    subtitle: 'High-contrast architectural daylight lab surface',
                    badge: 'Surface',
                    keywords: 'theme light alabaster daylight bright white mode surface',
                    onSelect: function () {
                        setAdminTheme('light');
                        closeCmdk(true);
                    }
                });
            } else {
                actions.push({
                    id: 'act-theme-dark',
                    icon: '☾',
                    title: 'Switch to Obsidian Lab Surface',
                    subtitle: 'Aerospace dark-room rank engineering surface',
                    badge: 'Surface',
                    keywords: 'theme dark obsidian night navy executive mode surface',
                    onSelect: function () {
                        setAdminTheme('dark');
                        closeCmdk(true);
                    }
                });
            }

            if (!queryLower) {
                return actions;
            }
            return actions.filter(function (a) {
                var hay = (a.title + ' ' + a.subtitle + ' ' + a.keywords).toLowerCase();
                return hay.indexOf(queryLower) !== -1;
            });
        }

        function buildFilteredConsoles(queryLower) {
            if (!queryLower) {
                return consolesList;
            }
            return consolesList.filter(function (c) {
                var hay = (String(c.label || '') + ' ' + String(c.group || '') + ' ' + String(c.key || '')).toLowerCase();
                return hay.indexOf(queryLower) !== -1;
            });
        }

        function updateSelectionHighlight() {
            var nodes = resultsEl.querySelectorAll('.cnm-os-cmdk-item');
            if (!nodes.length) {
                inputEl.removeAttribute('aria-activedescendant');
                return;
            }
            if (selectedIndex < 0) {
                selectedIndex = nodes.length - 1;
            } else if (selectedIndex >= nodes.length) {
                selectedIndex = 0;
            }
            for (var i = 0; i < nodes.length; i++) {
                var isSel = i === selectedIndex;
                nodes[i].classList.toggle('is-selected', isSel);
                nodes[i].setAttribute('aria-selected', isSel ? 'true' : 'false');
                if (isSel) {
                    inputEl.setAttribute('aria-activedescendant', nodes[i].id);
                    if (typeof nodes[i].scrollIntoView === 'function') {
                        nodes[i].scrollIntoView({ block: 'nearest' });
                    }
                }
            }
        }

        function appendSectionHeader(label) {
            var h = document.createElement('div');
            h.className = 'cnm-os-cmdk-section-title';
            h.setAttribute('aria-hidden', 'true');
            h.textContent = label;
            resultsEl.appendChild(h);
        }

        function renderResults() {
            var query = String(inputEl.value || '').trim();
            var queryLower = query.toLowerCase();

            while (resultsEl.firstChild) {
                resultsEl.removeChild(resultsEl.firstChild);
            }
            currentEntries = [];

            var quickActions = buildQuickActions(queryLower);
            var matchedConsoles = buildFilteredConsoles(queryLower);
            var students = isAdmin && Array.isArray(remoteState.students) ? remoteState.students : [];
            var courses = isAdmin && Array.isArray(remoteState.courses) ? remoteState.courses : [];

            var renderOrder = queryLower ? ['students', 'courses', 'actions', 'consoles'] : ['actions', 'students', 'courses', 'consoles'];

            renderOrder.forEach(function (sectionKey) {
                if (sectionKey === 'actions' && quickActions.length > 0) {
                    appendSectionHeader('Quick Actions');
                    quickActions.forEach(function (act) {
                        var idx = currentEntries.length;
                        var row = document.createElement('div');
                        row.className = 'cnm-os-cmdk-item';
                        row.id = 'cnm-cmdk-opt-' + idx;
                        row.setAttribute('role', 'option');

                        var main = document.createElement('div');
                        main.className = 'cnm-os-cmdk-item-main';

                        var icon = document.createElement('span');
                        icon.className = 'cnm-os-cmdk-item-icon';
                        icon.textContent = act.icon;

                        var copy = document.createElement('div');
                        copy.className = 'cnm-os-cmdk-item-copy';

                        var title = document.createElement('div');
                        title.className = 'cnm-os-cmdk-item-title';
                        title.textContent = act.title;

                        var sub = document.createElement('div');
                        sub.className = 'cnm-os-cmdk-item-sub';
                        sub.textContent = act.subtitle;

                        copy.appendChild(title);
                        copy.appendChild(sub);
                        main.appendChild(icon);
                        main.appendChild(copy);

                        var tag = document.createElement('span');
                        tag.className = 'cnm-os-cmdk-tag';
                        tag.textContent = act.badge;

                        row.appendChild(main);
                        row.appendChild(tag);

                        row.addEventListener('mouseenter', function () {
                            selectedIndex = idx;
                            updateSelectionHighlight();
                        });
                        row.addEventListener('click', function (e) {
                            e.preventDefault();
                            act.onSelect();
                        });

                        currentEntries.push({ execute: act.onSelect });
                        resultsEl.appendChild(row);
                    });
                }

                if (sectionKey === 'students' && students.length > 0) {
                    appendSectionHeader('Scholars');
                    students.forEach(function (stu) {
                        var idx = currentEntries.length;
                        var sid = Number(stu.id || 0);
                        var sName = String(stu.name || stu.display_name || ('Student #' + sid));

                        var row = document.createElement('div');
                        row.className = 'cnm-os-cmdk-item';
                        row.id = 'cnm-cmdk-opt-' + idx;
                        row.setAttribute('role', 'option');

                        var main = document.createElement('div');
                        main.className = 'cnm-os-cmdk-item-main';

                        var icon = document.createElement('span');
                        icon.className = 'cnm-os-cmdk-item-icon';
                        icon.textContent = getInitials(sName);

                        var copy = document.createElement('div');
                        copy.className = 'cnm-os-cmdk-item-copy';

                        var title = document.createElement('div');
                        title.className = 'cnm-os-cmdk-item-title';

                        var nameSpan = document.createElement('span');
                        nameSpan.textContent = sName;
                        title.appendChild(nameSpan);

                        var idTag = document.createElement('span');
                        idTag.className = 'cnm-os-cmdk-tag';
                        idTag.textContent = '#' + String(sid);
                        title.appendChild(idTag);

                        if (stu.exam_label && stu.exam_label !== 'Unset') {
                            var examTag = document.createElement('span');
                            examTag.className = 'cnm-os-cmdk-tag';
                            examTag.textContent = String(stu.exam_label);
                            title.appendChild(examTag);
                        }

                        if (Array.isArray(stu.active_programs)) {
                            stu.active_programs.slice(0, 5).forEach(function (prog) {
                                var pTag = document.createElement('span');
                                pTag.className = 'cnm-os-cmdk-tag is-accent';
                                pTag.textContent = String(prog);
                                title.appendChild(pTag);
                            });
                        }

                        var subParts = [];
                        if (stu.email) {
                            subParts.push(String(stu.email));
                        }
                        if (stu.login) {
                            subParts.push('@' + String(stu.login));
                        }
                        if (stu.class_label && stu.class_label !== 'Unset') {
                            subParts.push(String(stu.class_label));
                        }
                        if (stu.is_fixture) {
                            subParts.push('Fixture');
                        }

                        var sub = document.createElement('div');
                        sub.className = 'cnm-os-cmdk-item-sub';
                        sub.textContent = subParts.join(' · ');

                        copy.appendChild(title);
                        copy.appendChild(sub);
                        main.appendChild(icon);
                        main.appendChild(copy);

                        var actionsWrap = document.createElement('div');
                        actionsWrap.className = 'cnm-os-cmdk-actions';

                        var btnInspect = document.createElement('button');
                        btnInspect.type = 'button';
                        btnInspect.className = 'cnm-os-cmdk-act-btn is-primary';
                        btnInspect.textContent = '360° Dossier';
                        btnInspect.addEventListener('click', function (ev) {
                            ev.stopPropagation();
                            inspectStudentFromOmnibar(stu);
                        });
                        actionsWrap.appendChild(btnInspect);

                        if (latestSwitchNonce && sid > 0) {
                            var btnSwitch = document.createElement('button');
                            btnSwitch.type = 'button';
                            btnSwitch.className = 'cnm-os-cmdk-act-btn';
                            btnSwitch.textContent = 'Enter Lab ↗';
                            btnSwitch.addEventListener('click', function (ev) {
                                ev.stopPropagation();
                                closeCmdk(false);
                                submitStudentSwitch(sid);
                            });
                            actionsWrap.appendChild(btnSwitch);
                        }

                        row.appendChild(main);
                        row.appendChild(actionsWrap);

                        var primaryFn = function () {
                            inspectStudentFromOmnibar(stu);
                        };
                        row.addEventListener('mouseenter', function () {
                            selectedIndex = idx;
                            updateSelectionHighlight();
                        });
                        row.addEventListener('click', function () {
                            primaryFn();
                        });

                        currentEntries.push({ execute: primaryFn });
                        resultsEl.appendChild(row);
                    });
                }

                if (sectionKey === 'courses' && courses.length > 0) {
                    appendSectionHeader('5R Curriculum Modules');
                    courses.forEach(function (crs) {
                        var idx = currentEntries.length;
                        var cid = Number(crs.id || 0);
                        var cTitle = String(crs.title || ('Course #' + cid));
                        var targetUrl = String(crs.curriculum_url || '/admin/courses');

                        var row = document.createElement('div');
                        row.className = 'cnm-os-cmdk-item';
                        row.id = 'cnm-cmdk-opt-' + idx;
                        row.setAttribute('role', 'option');

                        var main = document.createElement('div');
                        main.className = 'cnm-os-cmdk-item-main';

                        var icon = document.createElement('span');
                        icon.className = 'cnm-os-cmdk-item-icon';
                        icon.textContent = 'C' + String(cid || '');

                        var copy = document.createElement('div');
                        copy.className = 'cnm-os-cmdk-item-copy';

                        var title = document.createElement('div');
                        title.className = 'cnm-os-cmdk-item-title';

                        var tSpan = document.createElement('span');
                        tSpan.textContent = cTitle;
                        title.appendChild(tSpan);

                        if (crs.product_code) {
                            var prodTag = document.createElement('span');
                            prodTag.className = 'cnm-os-cmdk-tag is-accent';
                            prodTag.textContent = String(crs.product_code).toUpperCase();
                            title.appendChild(prodTag);
                        }

                        var sub = document.createElement('div');
                        sub.className = 'cnm-os-cmdk-item-sub';
                        sub.textContent = 'Course #' + String(cid) + ' · Status: ' + String(crs.status || 'draft');

                        copy.appendChild(title);
                        copy.appendChild(sub);
                        main.appendChild(icon);
                        main.appendChild(copy);

                        var actionsWrap = document.createElement('div');
                        actionsWrap.className = 'cnm-os-cmdk-actions';

                        var openBtn = document.createElement('button');
                        openBtn.type = 'button';
                        openBtn.className = 'cnm-os-cmdk-act-btn';
                        openBtn.textContent = 'Open in Curriculum';
                        openBtn.addEventListener('click', function (ev) {
                            ev.stopPropagation();
                            closeCmdk(false);
                            window.location.href = targetUrl;
                        });
                        actionsWrap.appendChild(openBtn);

                        row.appendChild(main);
                        row.appendChild(actionsWrap);

                        var openCourseFn = function () {
                            closeCmdk(false);
                            window.location.href = targetUrl;
                        };
                        row.addEventListener('mouseenter', function () {
                            selectedIndex = idx;
                            updateSelectionHighlight();
                        });
                        row.addEventListener('click', openCourseFn);

                        currentEntries.push({ execute: openCourseFn });
                        resultsEl.appendChild(row);
                    });
                }

                if (sectionKey === 'consoles' && matchedConsoles.length > 0) {
                    appendSectionHeader('Consoles');
                    matchedConsoles.forEach(function (con) {
                        var idx = currentEntries.length;
                        var cUrl = String(con.url || '/admin');

                        var row = document.createElement('div');
                        row.className = 'cnm-os-cmdk-item';
                        row.id = 'cnm-cmdk-opt-' + idx;
                        row.setAttribute('role', 'option');

                        var main = document.createElement('div');
                        main.className = 'cnm-os-cmdk-item-main';

                        var icon = document.createElement('span');
                        icon.className = 'cnm-os-cmdk-item-icon';
                        icon.textContent = '↗';

                        var copy = document.createElement('div');
                        copy.className = 'cnm-os-cmdk-item-copy';

                        var title = document.createElement('div');
                        title.className = 'cnm-os-cmdk-item-title';
                        title.textContent = String(con.label || con.key || 'Console');

                        var sub = document.createElement('div');
                        sub.className = 'cnm-os-cmdk-item-sub';
                        sub.textContent = String(con.group || 'CNM Admin OS');

                        copy.appendChild(title);
                        copy.appendChild(sub);
                        main.appendChild(icon);
                        main.appendChild(copy);

                        var tag = document.createElement('span');
                        tag.className = 'cnm-os-cmdk-tag';
                        tag.textContent = 'Console';

                        row.appendChild(main);
                        row.appendChild(tag);

                        var goConsoleFn = function () {
                            closeCmdk(false);
                            window.location.href = cUrl;
                        };
                        row.addEventListener('mouseenter', function () {
                            selectedIndex = idx;
                            updateSelectionHighlight();
                        });
                        row.addEventListener('click', goConsoleFn);

                        currentEntries.push({ execute: goConsoleFn });
                        resultsEl.appendChild(row);
                    });
                }
            });

            if (currentEntries.length === 0) {
                var emptyDiv = document.createElement('div');
                emptyDiv.className = 'cnm-os-cmdk-empty';
                emptyDiv.textContent = 'No matching students, courses, or operator commands found.';
                resultsEl.appendChild(emptyDiv);
                inputEl.removeAttribute('aria-activedescendant');
                return;
            }

            if (selectedIndex >= currentEntries.length) {
                selectedIndex = 0;
            }
            updateSelectionHighlight();
        }

        function setLoading(loading) {
            if (spinnerEl) {
                spinnerEl.classList.toggle('is-loading', Boolean(loading));
            }
        }

        function fetchOmnibarResults(query) {
            if (!isAdmin) {
                return;
            }
            if (activeAbortController) {
                activeAbortController.abort();
                activeAbortController = null;
            }
            if (typeof window.AbortController === 'function') {
                activeAbortController = new window.AbortController();
            }

            setLoading(true);
            var endpoint = restRoot + 'cnm-dashboard/v1/admin/omnibar?q=' + encodeURIComponent(query || '');
            var headers = { 'Accept': 'application/json' };
            if (restNonce) {
                headers['X-WP-Nonce'] = restNonce;
            }

            window.fetch(endpoint, {
                method: 'GET',
                headers: headers,
                credentials: 'same-origin',
                signal: activeAbortController ? activeAbortController.signal : undefined
            })
                .then(function (res) {
                    if (!res.ok) {
                        throw new Error('HTTP ' + res.status);
                    }
                    return res.json();
                })
                .then(function (json) {
                    var payload = (json && json.data && (Array.isArray(json.data.students) || Array.isArray(json.data.courses)))
                        ? json.data
                        : json;

                    remoteState.students = (payload && Array.isArray(payload.students)) ? payload.students : [];
                    remoteState.courses = (payload && Array.isArray(payload.courses)) ? payload.courses : [];
                    remoteState.loadedOnce = true;

                    if (payload && payload.switch_action_url) {
                        latestSwitchUrl = String(payload.switch_action_url);
                    }
                    if (payload && payload.switch_nonce) {
                        latestSwitchNonce = String(payload.switch_nonce);
                    }

                    setLoading(false);
                    selectedIndex = 0;
                    renderResults();
                })
                .catch(function (err) {
                    if (err && err.name === 'AbortError') {
                        return;
                    }
                    setLoading(false);
                });
        }

        function openCmdk() {
            if (isOpen) {
                inputEl.focus();
                inputEl.select();
                return;
            }
            lastFocusedEl = document.activeElement;
            isOpen = true;
            modal.classList.add('is-open');
            modal.setAttribute('aria-hidden', 'false');
            inputEl.setAttribute('aria-expanded', 'true');
            if (triggerBtn) {
                triggerBtn.setAttribute('aria-expanded', 'true');
            }

            selectedIndex = 0;
            renderResults();

            window.setTimeout(function () {
                inputEl.focus();
                inputEl.select();
            }, 15);

            if (isAdmin) {
                fetchOmnibarResults(String(inputEl.value || '').trim());
            }
        }

        function closeCmdk(restoreFocus) {
            if (!isOpen) {
                return;
            }
            isOpen = false;
            modal.classList.remove('is-open');
            modal.setAttribute('aria-hidden', 'true');
            inputEl.setAttribute('aria-expanded', 'false');
            if (triggerBtn) {
                triggerBtn.setAttribute('aria-expanded', 'false');
            }
            if (debounceTimer) {
                window.clearTimeout(debounceTimer);
                debounceTimer = null;
            }
            if (activeAbortController) {
                activeAbortController.abort();
                activeAbortController = null;
            }
            setLoading(false);

            if (restoreFocus !== false) {
                var target = (lastFocusedEl && typeof lastFocusedEl.focus === 'function') ? lastFocusedEl : triggerBtn;
                if (target && typeof target.focus === 'function') {
                    target.focus();
                }
            }
        }

        window.cnmOpenCommandPalette = openCmdk;
        window.cnmCloseCommandPalette = closeCmdk;

        if (triggerBtn) {
            triggerBtn.addEventListener('click', function (e) {
                e.preventDefault();
                openCmdk();
            });
        }

        if (closeBtn) {
            closeBtn.addEventListener('click', function (e) {
                e.preventDefault();
                closeCmdk(true);
            });
        }

        modal.addEventListener('mousedown', function (e) {
            if (e.target === modal) {
                closeCmdk(true);
            }
        });

        inputEl.addEventListener('input', function () {
            selectedIndex = 0;
            renderResults();

            if (!isAdmin) {
                return;
            }
            if (debounceTimer) {
                window.clearTimeout(debounceTimer);
            }
            var q = String(inputEl.value || '').trim();
            debounceTimer = window.setTimeout(function () {
                fetchOmnibarResults(q);
            }, 180);
        });

        inputEl.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                selectedIndex += 1;
                updateSelectionHighlight();
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                selectedIndex -= 1;
                updateSelectionHighlight();
            } else if (e.key === 'Enter') {
                if (currentEntries[selectedIndex] && typeof currentEntries[selectedIndex].execute === 'function') {
                    e.preventDefault();
                    currentEntries[selectedIndex].execute();
                }
            } else if (e.key === 'Escape') {
                e.preventDefault();
                e.stopPropagation();
                closeCmdk(true);
            }
        });

        document.addEventListener('keydown', function (e) {
            var isK = (e.key && e.key.toLowerCase() === 'k') || e.code === 'KeyK';
            if (isK && (e.ctrlKey || e.metaKey) && !e.altKey) {
                e.preventDefault();
                if (isOpen) {
                    closeCmdk(true);
                } else {
                    openCmdk();
                }
                return;
            }
            if (e.key === 'Escape' && isOpen) {
                e.preventDefault();
                closeCmdk(true);
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAdminOsShell);
    } else {
        initAdminOsShell();
    }
})();

(function () {
    'use strict';

    const rootEl = document.getElementById('cnm-admin-flight-deck-root');
    const ADMIN_BASE_URL = (rootEl && rootEl.dataset.adminBase) ? rootEl.dataset.adminBase : '/admin';
    const REST_BASE_URL = (rootEl && rootEl.dataset.restBase) ? rootEl.dataset.restBase.replace(/\/+$/, '') : '/wp-json/cnm-dashboard/v1/admin';
    const REST_NONCE = (rootEl && rootEl.dataset.restNonce) ? rootEl.dataset.restNonce : '';
    const AUTO_OPEN_STUDENT_ID = rootEl ? parseInt(rootEl.dataset.autoOpenId || '0', 10) : 0;
    const SPONSOR_SHOW_FIXTURES_INIT = rootEl ? (rootEl.dataset.sponsorShowFixtures === '1') : false;

    const CANONICAL_KEYS = ['reconnect', 'reinforce', 'refocus', 'rewire', 'rise'];
    const CANONICAL_PERM_NAMES = CANONICAL_KEYS.map(function (k) { return 'access_' + k; });

    let studentRowsMap = {};
    try {
        const jsonEl = document.getElementById('cnm-admin-student-rows-json');
        if (jsonEl && jsonEl.textContent) {
            studentRowsMap = JSON.parse(jsonEl.textContent) || {};
        }
    } catch (err) {
        studentRowsMap = {};
    }
    window.cnmAdminOverviewRows = studentRowsMap;

    let pendingPermForm = null;
    let lastModalTrigger = null;
    let last360Trigger = null;
    let lastProvTrigger = null;
    let current360StudentId = 0;

    function notifyUser(msg, type) {
        if (window.CNMUI && typeof window.CNMUI.toast === 'function') {
            window.CNMUI.toast(msg, type || 'info');
            return;
        }
        const live = document.getElementById('cnm-crm-live-feedback');
        if (live) {
            live.textContent = msg;
            live.hidden = false;
        }
    }

    async function apiRequest(path, method, body) {
        const opts = {
            method: method || 'GET',
            credentials: 'same-origin',
            headers: {
                'X-WP-Nonce': REST_NONCE
            }
        };
        if (body !== undefined && body !== null) {
            opts.headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify(body);
        }
        const resp = await fetch(REST_BASE_URL + path, opts);
        const data = await resp.json().catch(function () { return {}; });
        if (!resp.ok || data.success === false) {
            throw new Error(data.error || data.message || ('Request failed (' + resp.status + ')'));
        }
        return data;
    }

    // Strip transient feedback banners from browser URL history
    if (window.history && typeof window.history.replaceState === 'function') {
        try {
            const urlObj = new URL(window.location.href);
            let mutated = false;
            ['success_msg', 'error_msg', 'refresh_kpis'].forEach(function (param) {
                if (urlObj.searchParams.has(param)) {
                    urlObj.searchParams.delete(param);
                    mutated = true;
                }
            });
            if (mutated) {
                window.history.replaceState({}, document.title, urlObj.pathname + urlObj.search + urlObj.hash);
            }
        } catch (err) {
            // Ignore malformed URL edge cases
        }
    }

    // Workspace Segmented Tab Switcher
    window.cnmSwitchWorkspaceTab = function (tabName) {
        const isSponsors = (tabName === 'sponsors');
        const btnStudents = document.getElementById('cnm-tab-btn-students');
        const btnSponsors = document.getElementById('cnm-tab-btn-sponsors');
        const paneStudents = document.getElementById('cnm-tab-pane-students');
        const paneSponsors = document.getElementById('cnm-tab-pane-sponsors');
        const cohortSwitch = document.getElementById('cnm-cohort-quick-switch');

        if (btnStudents) {
            btnStudents.classList.toggle('is-active', !isSponsors);
            btnStudents.setAttribute('aria-selected', !isSponsors ? 'true' : 'false');
        }
        if (btnSponsors) {
            btnSponsors.classList.toggle('is-active', isSponsors);
            btnSponsors.setAttribute('aria-selected', isSponsors ? 'true' : 'false');
        }
        if (paneStudents) paneStudents.hidden = isSponsors;
        if (paneSponsors) paneSponsors.hidden = !isSponsors;
        if (cohortSwitch) cohortSwitch.hidden = isSponsors;
    };

    window.setFixtureCohortMode = function (val) {
        const hiddenInput = document.getElementById('cnm-show-fixtures-input');
        const form = document.getElementById('cnm-admin-dir-filter-form');
        if (!hiddenInput || !form) return;
        hiddenInput.value = val === '1' ? '1' : '0';
        form.submit();
    };

    window.toggleFixtureFilter = function (btn) {
        const hiddenInput = document.getElementById('cnm-show-fixtures-input');
        const nextVal = (hiddenInput && hiddenInput.value === '1') ? '0' : '1';
        if (btn) {
            btn.setAttribute('aria-pressed', nextVal === '1' ? 'true' : 'false');
            btn.classList.toggle('is-active', nextVal === '1');
        }
        window.setFixtureCohortMode(nextVal);
    };

    window.cnmInspectOrNavigateStudent = function (studentId, triggerEl) {
        const key = String(studentId || '');
        if (key && studentRowsMap[key]) {
            window.cnmOpenStudent360(studentId, triggerEl);
            return;
        }
        if (studentId > 0) {
            window.location.href = ADMIN_BASE_URL + '?inspect_student=' + encodeURIComponent(String(studentId));
        }
    };

    window.cnmSwitch360Tab = function (subTab) {
        ['entitlements', 'pulse', 'dossier', 'security'].forEach(function (name) {
            const btn = document.getElementById('cnm-360-tab-btn-' + name);
            const pane = document.getElementById('cnm-360-pane-' + name);
            const active = (name === subTab);
            if (btn) {
                btn.classList.toggle('is-active', active);
                btn.setAttribute('aria-selected', active ? 'true' : 'false');
            }
            if (pane) {
                pane.hidden = !active;
            }
        });
    };

    function createBadgeEl(text, extraClass) {
        const span = document.createElement('span');
        span.className = 'cnm-badge' + (extraClass ? ' ' + extraClass : '');
        span.textContent = text;
        return span;
    }

    function renderDossierTags(tags) {
        const wrap = document.getElementById('cnm-360-tags-list');
        if (!wrap) return;
        wrap.textContent = '';
        if (!Array.isArray(tags) || tags.length === 0) {
            const empty = document.createElement('span');
            empty.className = 'cnm-adm-ov-panel-sub';
            empty.textContent = 'No CRM tags assigned yet.';
            wrap.appendChild(empty);
            return;
        }
        tags.forEach(function (t) {
            const chip = document.createElement('span');
            chip.className = 'cnm-saved-seg-chip';
            const badge = createBadgeEl(t.label || t.slug, 'is-tag');
            chip.appendChild(badge);
            const delBtn = document.createElement('button');
            delBtn.type = 'button';
            delBtn.className = 'cnm-saved-seg-del';
            delBtn.setAttribute('aria-label', 'Remove tag ' + (t.label || t.slug));
            delBtn.textContent = '×';
            delBtn.addEventListener('click', function () {
                window.cnmDeleteDrawerTag(t.slug);
            });
            chip.appendChild(delBtn);
            wrap.appendChild(chip);
        });
    }

    function renderDossierNotes(notes) {
        const wrap = document.getElementById('cnm-360-notes-list');
        if (!wrap) return;
        wrap.textContent = '';
        if (!Array.isArray(notes) || notes.length === 0) {
            const empty = document.createElement('p');
            empty.className = 'cnm-adm-ov-panel-sub';
            empty.textContent = 'No staff notes recorded yet.';
            wrap.appendChild(empty);
            return;
        }
        notes.forEach(function (n) {
            const card = document.createElement('div');
            card.className = 'cnm-360-dossier-item';
            const head = document.createElement('div');
            head.className = 'cnm-360-dossier-item-head';
            const meta = document.createElement('span');
            meta.className = 'cnm-student-meta-line';
            meta.textContent = '[' + String(n.category || 'general').toUpperCase() + '] ' + (n.author_name || 'Admin') + ' · ' + (n.created_at || '');
            head.appendChild(meta);
            const delBtn = document.createElement('button');
            delBtn.type = 'button';
            delBtn.className = 'cnm-adm-btn cnm-adm-btn-ghost';
            delBtn.textContent = 'Delete';
            delBtn.addEventListener('click', function () {
                window.cnmDeleteDrawerNote(n.id);
            });
            head.appendChild(delBtn);
            card.appendChild(head);

            const body = document.createElement('p');
            body.className = 'cnm-360-note-text';
            body.textContent = n.note_text || '';
            card.appendChild(body);
            wrap.appendChild(card);
        });
    }

    function renderDossierOrders(orders) {
        const wrap = document.getElementById('cnm-360-orders-list');
        if (!wrap) return;
        wrap.textContent = '';
        if (!Array.isArray(orders) || orders.length === 0) {
            const empty = document.createElement('p');
            empty.className = 'cnm-adm-ov-panel-sub';
            empty.textContent = 'No commerce orders found for this scholar.';
            wrap.appendChild(empty);
            return;
        }
        orders.forEach(function (o) {
            const card = document.createElement('div');
            card.className = 'cnm-360-dossier-item';
            const title = document.createElement('div');
            title.className = 'cnm-student-name-row';
            const ordNo = document.createElement('strong');
            ordNo.textContent = o.order_number || ('Order #' + o.id);
            title.appendChild(ordNo);
            title.appendChild(createBadgeEl((o.product_code || '') + ' · ₹' + Number(o.amount_inr || 0).toFixed(0), 'is-exam'));
            title.appendChild(createBadgeEl(String(o.payment_status || '').toUpperCase(), o.payment_status === 'paid' || o.payment_status === 'captured' ? 'is-student' : 'is-none'));
            card.appendChild(title);
            const sub = document.createElement('div');
            sub.className = 'cnm-student-meta-line';
            sub.textContent = (o.gateway_provider || '') + ' · Admission: ' + (o.admission_status || '') + ' · ' + (o.created_at || '');
            card.appendChild(sub);
            wrap.appendChild(card);
        });
    }

    function renderDossierTimeline(events) {
        const wrap = document.getElementById('cnm-360-timeline-list');
        if (!wrap) return;
        wrap.textContent = '';
        if (!Array.isArray(events) || events.length === 0) {
            const empty = document.createElement('p');
            empty.className = 'cnm-adm-ov-panel-sub';
            empty.textContent = 'No recent study or doubt activity recorded.';
            wrap.appendChild(empty);
            return;
        }
        events.forEach(function (ev) {
            const item = document.createElement('div');
            item.className = 'cnm-360-dossier-item';
            const row = document.createElement('div');
            row.className = 'cnm-360-dossier-item-head';
            row.appendChild(createBadgeEl(ev.engine || 'EVENT', 'is-exam'));
            const ts = document.createElement('span');
            ts.className = 'cnm-student-meta-line';
            ts.textContent = ev.time_label || ev.timestamp || '';
            row.appendChild(ts);
            item.appendChild(row);
            const title = document.createElement('div');
            title.className = 'cnm-360-note-text';
            title.textContent = (ev.title || '') + (ev.detail ? ' — ' + ev.detail : '');
            item.appendChild(title);
            wrap.appendChild(item);
        });
    }

    async function loadStudent360Dossier(studentId) {
        try {
            const data = await apiRequest('/students/' + encodeURIComponent(String(studentId)) + '/dossier', 'GET');
            const dossier = data.dossier || {};
            if (current360StudentId !== studentId) return;
            renderDossierTags(dossier.tags || []);
            renderDossierNotes(dossier.notes || []);
            renderDossierOrders(dossier.orders || []);
            renderDossierTimeline(dossier.timeline || []);
        } catch (err) {
            renderDossierNotes([]);
            renderDossierOrders([]);
            renderDossierTimeline([]);
        }
    }

    window.cnmAddDrawerTag = async function () {
        if (!current360StudentId) return;
        const input = document.getElementById('cnm-360-new-tag');
        const label = input ? input.value.trim() : '';
        if (!label) return;
        try {
            await apiRequest('/students/' + current360StudentId + '/tags', 'POST', { tag_label: label });
            if (input) input.value = '';
            notifyUser('Tag added.', 'success');
            await loadStudent360Dossier(current360StudentId);
        } catch (err) {
            notifyUser(err.message, 'error');
        }
    };

    window.cnmDeleteDrawerTag = async function (slug) {
        if (!current360StudentId || !slug) return;
        try {
            await apiRequest('/students/' + current360StudentId + '/tags/' + encodeURIComponent(slug), 'DELETE');
            notifyUser('Tag removed.', 'success');
            await loadStudent360Dossier(current360StudentId);
        } catch (err) {
            notifyUser(err.message, 'error');
        }
    };

    window.cnmAddDrawerNote = async function () {
        if (!current360StudentId) return;
        const noteEl = document.getElementById('cnm-360-new-note');
        const catEl = document.getElementById('cnm-360-note-category');
        const text = noteEl ? noteEl.value.trim() : '';
        const cat = catEl ? catEl.value : 'general';
        if (!text) return;
        try {
            await apiRequest('/students/' + current360StudentId + '/notes', 'POST', { note_text: text, category: cat });
            if (noteEl) noteEl.value = '';
            notifyUser('Staff note saved.', 'success');
            await loadStudent360Dossier(current360StudentId);
        } catch (err) {
            notifyUser(err.message, 'error');
        }
    };

    window.cnmDeleteDrawerNote = async function (noteId) {
        if (!current360StudentId || !noteId) return;
        try {
            await apiRequest('/students/' + current360StudentId + '/notes/' + encodeURIComponent(String(noteId)), 'DELETE');
            notifyUser('Note deleted.', 'success');
            await loadStudent360Dossier(current360StudentId);
        } catch (err) {
            notifyUser(err.message, 'error');
        }
    };

    window.cnmCreateFollowUpTask = async function (studentId, btn) {
        if (!studentId) return;
        try {
            await apiRequest('/students/' + studentId + '/follow-up', 'POST', {});
            if (btn) {
                btn.textContent = 'Task Scheduled ✓';
                btn.disabled = true;
            }
            notifyUser('Follow-up triage task created in staff queue.', 'success');
        } catch (err) {
            notifyUser(err.message, 'error');
        }
    };

    window.cnmCreateFollowUpFromDrawer = function (btn) {
        if (current360StudentId > 0) {
            window.cnmCreateFollowUpTask(current360StudentId, btn);
        }
    };

    // Saved Segments
    window.cnmPromptSaveSegment = function () {
        const bar = document.getElementById('cnm-save-segment-bar');
        const input = document.getElementById('cnm-save-segment-name');
        if (!bar) return;
        bar.hidden = !bar.hidden;
        if (!bar.hidden && input) input.focus();
    };

    window.cnmSubmitSaveSegment = async function () {
        const input = document.getElementById('cnm-save-segment-name');
        const name = input ? input.value.trim() : '';
        if (!name) return;
        const form = document.getElementById('cnm-admin-dir-filter-form');
        const filters = {};
        if (form) {
            new FormData(form).forEach(function (v, k) {
                filters[k] = String(v);
            });
        }
        try {
            await apiRequest('/segments', 'POST', { name: name, filters: filters });
            window.location.reload();
        } catch (err) {
            notifyUser(err.message, 'error');
        }
    };

    window.cnmDeleteSavedSegment = async function (segId, btn) {
        if (!segId) return;
        try {
            await apiRequest('/segments/' + encodeURIComponent(String(segId)), 'DELETE');
            const chip = btn ? btn.closest('.cnm-saved-seg-chip') : null;
            if (chip) chip.remove();
            notifyUser('Saved segment removed.', 'success');
        } catch (err) {
            notifyUser(err.message, 'error');
        }
    };

    // Bulk Selection & CRM Bulk Actions
    function getSelectedStudentIds() {
        return Array.from(document.querySelectorAll('.cnm-bulk-student-cb:checked'))
            .map(function (cb) { return parseInt(cb.value, 10); })
            .filter(function (id) { return id > 0; });
    }

    window.cnmToggleSelectAllStudents = function (masterCb) {
        const checked = Boolean(masterCb && masterCb.checked);
        document.querySelectorAll('.cnm-bulk-student-cb').forEach(function (cb) {
            cb.checked = checked;
        });
        window.cnmRefreshBulkBar();
    };

    window.cnmRefreshBulkBar = function () {
        const ids = getSelectedStudentIds();
        const bar = document.getElementById('cnm-bulk-action-bar');
        const countEl = document.getElementById('cnm-bulk-selected-count');
        if (countEl) countEl.textContent = String(ids.length);
        if (bar) bar.hidden = (ids.length === 0);
    };

    window.cnmClearBulkSelection = function () {
        const master = document.getElementById('cnm-bulk-select-all');
        if (master) master.checked = false;
        document.querySelectorAll('.cnm-bulk-student-cb').forEach(function (cb) { cb.checked = false; });
        window.cnmRefreshBulkBar();
    };

    window.cnmOpenBulkEnrolModal = function () {
        const modal = document.getElementById('cnm-bulk-enrol-modal');
        if (modal) { modal.hidden = false; modal.classList.add('is-open'); }
    };

    window.cnmCloseBulkEnrolModal = function () {
        const modal = document.getElementById('cnm-bulk-enrol-modal');
        if (modal) { modal.classList.remove('is-open'); modal.hidden = true; }
    };

    window.cnmToggleBulkExpiry = function (val) {
        const wrap = document.getElementById('cnm-bulk-expiry-wrap');
        if (wrap) wrap.hidden = (val !== 'finite');
    };

    window.cnmSubmitBulkEnrol = async function () {
        const ids = getSelectedStudentIds();
        const programs = Array.from(document.querySelectorAll('.cnm-bulk-prog-cb:checked')).map(function (cb) { return cb.value; });
        const durEl = document.getElementById('cnm-bulk-duration-type');
        const expEl = document.getElementById('cnm-bulk-expires-at');
        const dur = durEl ? durEl.value : 'unlimited';
        const exp = expEl ? expEl.value : '';
        if (ids.length === 0 || programs.length === 0) {
            notifyUser('Select at least one scholar and one program.', 'error');
            return;
        }
        try {
            await apiRequest('/bulk/enrol', 'POST', {
                student_ids: ids,
                programs: programs,
                duration_type: dur,
                expires_at: exp
            });
            window.cnmCloseBulkEnrolModal();
            window.location.reload();
        } catch (err) {
            notifyUser(err.message, 'error');
        }
    };

    window.cnmRunBulkTag = async function (mode) {
        const ids = getSelectedStudentIds();
        const input = document.getElementById('cnm-bulk-tag-input');
        const tagLabel = input ? input.value.trim() : '';
        if (ids.length === 0 || !tagLabel) {
            notifyUser('Select scholars and enter a tag label.', 'error');
            return;
        }
        try {
            await apiRequest('/bulk/tag', 'POST', { student_ids: ids, tag_label: tagLabel, mode: mode || 'add' });
            window.location.reload();
        } catch (err) {
            notifyUser(err.message, 'error');
        }
    };

    window.cnmOpenBulkMessageModal = function () {
        const modal = document.getElementById('cnm-bulk-message-modal');
        if (modal) { modal.hidden = false; modal.classList.add('is-open'); }
    };

    window.cnmCloseBulkMessageModal = function () {
        const modal = document.getElementById('cnm-bulk-message-modal');
        if (modal) { modal.classList.remove('is-open'); modal.hidden = true; }
    };

    window.cnmSubmitBulkMessage = async function () {
        const ids = getSelectedStudentIds();
        const ch = document.getElementById('cnm-bulk-msg-channel')?.value || 'whatsapp';
        const sub = document.getElementById('cnm-bulk-msg-subject')?.value || '';
        const body = document.getElementById('cnm-bulk-msg-body')?.value || '';
        if (ids.length === 0 || !body.trim()) {
            notifyUser('Select scholars and enter a message body.', 'error');
            return;
        }
        try {
            const res = await apiRequest('/bulk/stage-message', 'POST', {
                student_ids: ids,
                channel: ch,
                subject: sub,
                message: body
            });
            window.cnmCloseBulkMessageModal();
            window.cnmClearBulkSelection();
            notifyUser('Staged ' + (res.queued || 0) + ' ' + ch + ' messages in notification queue.', 'success');
        } catch (err) {
            notifyUser(err.message, 'error');
        }
    };

    // Open Student 360° Slide-Over Sheet
    window.cnmOpenStudent360 = function (studentId, triggerEl) {
        const key = String(studentId || '');
        const row = studentRowsMap[key];
        if (!row) {
            if (studentId > 0) {
                window.location.href = ADMIN_BASE_URL + '?inspect_student=' + encodeURIComponent(key);
            }
            return false;
        }
        current360StudentId = Number(row.id) || 0;

        const provBackdrop = document.getElementById('cnm-os-provision-drawer-backdrop');
        if (provBackdrop && !provBackdrop.hidden) {
            window.cnmCloseProvisionDrawer(true);
        }
        last360Trigger = triggerEl || document.activeElement;

        const backdrop = document.getElementById('cnm-os-student-drawer-backdrop');
        const drawer = document.getElementById('cnm-os-student-drawer');
        const form = document.getElementById('cnm-360-perm-form');
        if (!backdrop || !drawer || !form) return false;

        const avatar = document.getElementById('cnm-360-avatar');
        const nameEl = document.getElementById('cnm-360-student-name');
        const idEl = document.getElementById('cnm-360-student-id');
        const badgesWrap = document.getElementById('cnm-360-badges');
        const metaEl = document.getElementById('cnm-360-meta');
        const switchInput = document.getElementById('cnm-360-switch-student-id');
        const switchBtn = document.getElementById('cnm-360-switch-btn');

        if (avatar) {
            avatar.textContent = row.initials || 'ST';
            avatar.setAttribute('data-tone', String(row.tone || 0));
        }
        if (nameEl) nameEl.textContent = row.display_name || ('Student #' + row.id);
        if (idEl) idEl.textContent = '#' + row.id;
        if (metaEl) {
            metaEl.textContent = (row.user_email || '') + ' · @' + (row.user_login || '') + (row.phone ? (' · ' + row.phone) : '');
        }

        if (badgesWrap) {
            badgesWrap.textContent = '';
            badgesWrap.appendChild(createBadgeEl(row.is_fixture ? 'TEST FIXTURE' : 'SCHOLAR', row.is_fixture ? 'is-fixture' : 'is-student'));
            if (row.is_disabled) {
                badgesWrap.appendChild(createBadgeEl('DISABLED', 'is-disabled'));
            }
            const streamParts = [];
            if (row.exam_label && row.exam_label !== 'Unset') streamParts.push(row.exam_label);
            if (row.class_label && row.class_label !== 'Unset') streamParts.push(row.class_label);
            badgesWrap.appendChild(createBadgeEl(streamParts.length > 0 ? streamParts.join(' · ') : 'Profile Unset', streamParts.length > 0 ? 'is-exam' : 'is-none'));
        }

        if (switchInput) switchInput.value = String(row.id);
        if (switchBtn) {
            switchBtn.textContent = row.is_switched ? 'In Scholar Lab' : 'Enter Scholar Lab ↗';
            switchBtn.className = 'cnm-adm-btn ' + (row.is_switched ? 'cnm-adm-btn-emerald' : 'cnm-adm-btn-outline-gold');
        }

        delete form.dataset.confirmed;
        form.dataset.studentId = String(row.id);
        form.dataset.studentName = row.display_name || ('Student #' + row.id);
        const formStudentId = document.getElementById('cnm-360-form-student-id');
        if (formStudentId) formStudentId.value = String(row.id);

        const durSelect = document.getElementById('cnm-360-duration-type');
        const expContainer = form.querySelector('.student-expiry-container');
        const expInput = document.getElementById('cnm-360-expires-at');
        if (durSelect) durSelect.value = '';
        if (expContainer) expContainer.hidden = true;
        if (expInput) { expInput.required = false; expInput.value = ''; }

        const termErr = form.querySelector('.student-term-error');
        const pwdErr = form.querySelector('.student-pwd-error');
        if (termErr) { termErr.hidden = true; termErr.textContent = ''; }
        if (pwdErr) { pwdErr.hidden = true; pwdErr.textContent = ''; }

        const pwdInput = document.getElementById('cnm-360-new-pwd');
        if (pwdInput) { pwdInput.value = ''; pwdInput.type = 'password'; }

        const ents = row.entitlements || {};
        let activeCount = 0;
        CANONICAL_KEYS.forEach(function (pKey) {
            const ent = ents[pKey] || {};
            const isActive = Boolean(ent.active);
            if (isActive) activeCount++;
            const chk = document.getElementById('cnm-360-chk-' + pKey);
            if (chk) {
                chk.checked = isActive;
                chk.dataset.initialActive = isActive ? '1' : '0';
            }
            const termEl = document.getElementById('cnm-360-term-' + pKey);
            if (termEl) {
                if (isActive) {
                    termEl.textContent = ent.is_unlimited ? 'Unlimited' : (ent.expires_label || 'Active');
                    termEl.className = 'cnm-ent-pill cnm-adm-tabular ' + (ent.expiring_soon ? 'is-expiring' : 'is-active');
                } else if (ent.is_expired) {
                    termEl.textContent = 'Expired';
                    termEl.className = 'cnm-ent-pill is-expired cnm-adm-tabular';
                } else {
                    termEl.textContent = 'Not granted';
                    termEl.className = 'cnm-ent-pill is-none cnm-adm-tabular';
                }
            }
        });

        const fullEnt = ents.full_cnm || {};
        const fullInitialActive = Boolean(fullEnt.active);
        const fullChecked = (fullInitialActive || activeCount === 5);
        const fullChk = document.getElementById('cnm-360-chk-full_cnm');
        const fullTerm = document.getElementById('cnm-360-term-full_cnm');
        if (fullChk) {
            fullChk.checked = fullChecked;
            fullChk.dataset.initialActive = fullInitialActive ? '1' : '0';
        }
        if (fullTerm) {
            fullTerm.textContent = fullChecked ? 'All 5 Active' : 'Bundle';
            fullTerm.className = 'cnm-ent-pill cnm-adm-tabular ' + (fullChecked ? 'is-full' : 'is-none');
        }

        const pulse = row.pulse || {};
        const setTxt = function (id, txt) { const e = document.getElementById(id); if (e) e.textContent = txt; };
        setTxt('cnm-360-pulse-registered', pulse.registered_at || '—');
        setTxt('cnm-360-pulse-ent-count', activeCount + ' / 5 Active');
        setTxt('cnm-360-pulse-focus', (pulse.focus_sessions || 0) + ' Blocks · ' + (pulse.focus_minutes || 0) + 'm');
        setTxt('cnm-360-pulse-streak', (pulse.current_streak || 0) + 'd Streak · ' + (pulse.total_xp || 0) + ' XP');
        setTxt('cnm-360-pulse-concepts', (pulse.lectures_done || 0) + '/' + (pulse.lectures_touched || 0) + ' Done · ' + (pulse.watched_minutes || 0) + 'm');
        const hasAcc = pulse.avg_chk_pct !== null && pulse.avg_chk_pct !== undefined && (pulse.checkpoints_run || 0) > 0;
        setTxt('cnm-360-pulse-checkpoints', (pulse.checkpoints_run || 0) + ' Runs' + (hasAcc ? (' · ' + Math.round(Number(pulse.avg_chk_pct)) + '% Acc') : ''));
        if ((pulse.tests_count || 0) > 0 && pulse.best_score !== null && pulse.best_score !== undefined) {
            const maxPart = pulse.best_max ? ('/' + Math.round(Number(pulse.best_max))) : '';
            setTxt('cnm-360-pulse-scores', 'Best ' + Math.round(Number(pulse.best_score)) + maxPart + ' (' + pulse.tests_count + ')');
        } else {
            setTxt('cnm-360-pulse-scores', '0 Verified Tests');
        }
        setTxt('cnm-360-pulse-triage', (pulse.open_doubts || 0) + ' Open · ' + (pulse.paid_orders || 0) + '/' + (pulse.orders_count || 0) + ' Paid');

        const parentsWrap = document.getElementById('cnm-360-pulse-parents');
        if (parentsWrap) {
            parentsWrap.textContent = '';
            const parents = Array.isArray(pulse.parents) ? pulse.parents : [];
            if (parents.length === 0) {
                const emptyP = document.createElement('p');
                emptyP.className = 'cnm-adm-ov-panel-sub';
                emptyP.textContent = 'No parent sponsor linked to this student yet.';
                parentsWrap.appendChild(emptyP);
            } else {
                parents.forEach(function (par) {
                    const card = document.createElement('div');
                    card.className = 'cnm-360-parent-item';
                    const topRow = document.createElement('div');
                    topRow.className = 'cnm-student-name-row';
                    const pName = document.createElement('strong');
                    pName.className = 'cnm-student-name';
                    pName.textContent = par.parent_name || 'Parent';
                    topRow.appendChild(pName);
                    const relPill = document.createElement('span');
                    relPill.className = 'cnm-sponsor-rel-pill';
                    relPill.textContent = par.relationship_label || 'Parent';
                    topRow.appendChild(relPill);
                    topRow.appendChild(createBadgeEl('Read-Only Scoped', 'is-student'));
                    card.appendChild(topRow);
                    const contactParts = [];
                    if (par.parent_email) contactParts.push(par.parent_email);
                    if (par.parent_phone) contactParts.push(par.parent_phone);
                    if (contactParts.length > 0) {
                        const contactLine = document.createElement('div');
                        contactLine.className = 'cnm-student-meta-line';
                        contactLine.textContent = contactParts.join(' · ');
                        card.appendChild(contactLine);
                    }
                    parentsWrap.appendChild(card);
                });
            }
        }

        const disableChk = document.getElementById('cnm-360-account-disabled');
        if (disableChk) {
            const isDis = Boolean(row.is_disabled);
            disableChk.checked = isDis;
            disableChk.dataset.initialDisabled = isDis ? '1' : '0';
        }

        window.cnmSwitch360Tab('entitlements');
        backdrop.hidden = false;
        drawer.hidden = false;
        backdrop.classList.add('is-open');
        drawer.classList.add('is-open');

        renderDossierTags(row.crm_tags || []);
        loadStudent360Dossier(current360StudentId);

        const closeBtn = document.getElementById('cnm-360-close-btn');
        if (closeBtn) closeBtn.focus();
        return true;
    };

    window.cnmCloseStudent360 = function (skipFocusRestore) {
        const backdrop = document.getElementById('cnm-os-student-drawer-backdrop');
        const drawer = document.getElementById('cnm-os-student-drawer');
        if (drawer) { drawer.classList.remove('is-open'); drawer.hidden = true; }
        if (backdrop) { backdrop.classList.remove('is-open'); backdrop.hidden = true; }
        if (!skipFocusRestore && last360Trigger && typeof last360Trigger.focus === 'function') {
            last360Trigger.focus();
        }
        last360Trigger = null;
    };

    window.cnmOpenProvisionDrawer = function (triggerEl) {
        const stuBackdrop = document.getElementById('cnm-os-student-drawer-backdrop');
        if (stuBackdrop && !stuBackdrop.hidden) {
            window.cnmCloseStudent360(true);
        }
        lastProvTrigger = triggerEl || document.activeElement;
        const backdrop = document.getElementById('cnm-os-provision-drawer-backdrop');
        const drawer = document.getElementById('cnm-os-provision-drawer');
        if (!backdrop || !drawer) return;
        backdrop.hidden = false;
        drawer.hidden = false;
        backdrop.classList.add('is-open');
        drawer.classList.add('is-open');
        const nameInput = document.getElementById('prov-name');
        if (nameInput) nameInput.focus();
    };

    window.cnmCloseProvisionDrawer = function (skipFocusRestore) {
        const backdrop = document.getElementById('cnm-os-provision-drawer-backdrop');
        const drawer = document.getElementById('cnm-os-provision-drawer');
        if (drawer) { drawer.classList.remove('is-open'); drawer.hidden = true; }
        if (backdrop) { backdrop.classList.remove('is-open'); backdrop.hidden = true; }
        if (!skipFocusRestore && lastProvTrigger && typeof lastProvTrigger.focus === 'function') {
            lastProvTrigger.focus();
        }
        lastProvTrigger = null;
    };

    window.focusProvisionStudentForm = window.cnmOpenProvisionDrawer;

    window.togglePasswordVisibility = function (fieldId, button) {
        const input = document.getElementById(fieldId);
        if (!input || !button) return;
        const openIcon = button.querySelector('.eye-icon-open');
        const closedIcon = button.querySelector('.eye-icon-closed');
        const labelSpan = button.querySelector('span');
        const showing = input.type === 'password';
        input.type = showing ? 'text' : 'password';
        if (openIcon) openIcon.hidden = showing;
        if (closedIcon) closedIcon.hidden = !showing;
        if (labelSpan) labelSpan.textContent = showing ? 'Hide' : 'Show';
    };

    function createCryptoPassword(len) {
        const charset = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
        const length = len || 12;
        const values = new Uint32Array(length);
        if (window.crypto && typeof window.crypto.getRandomValues === 'function') {
            window.crypto.getRandomValues(values);
        }
        let out = '';
        for (let i = 0; i < length; i++) {
            out += charset[values[i] % charset.length];
        }
        return out;
    }

    window.generateFieldPassword = function (fieldId, btn) {
        const input = document.getElementById(fieldId);
        if (!input) return;
        input.value = createCryptoPassword(12);
        input.type = 'text';
        if (btn) {
            const orig = btn.textContent;
            btn.textContent = 'Generated!';
            setTimeout(function () { btn.textContent = orig; }, 1400);
        }
    };

    window.copyFieldPassword = function (fieldId, btn) {
        const input = document.getElementById(fieldId);
        if (!input || !input.value) return;
        const markCopied = function () {
            if (!btn) return;
            const orig = btn.textContent;
            btn.textContent = 'Copied!';
            setTimeout(function () { btn.textContent = orig; }, 1600);
        };
        if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
            navigator.clipboard.writeText(input.value).then(markCopied).catch(function () {});
        }
    };

    window.regenerateProvisionPassword = function (btn) {
        const input = document.getElementById('prov-pwd');
        if (!input) return;
        input.value = createCryptoPassword(12);
        if (btn) {
            const orig = btn.textContent;
            btn.textContent = 'Updated!';
            setTimeout(function () { btn.textContent = orig; }, 1400);
        }
    };

    window.copyProvisionPassword = function (btn) {
        window.copyFieldPassword('prov-pwd', btn);
    };

    window.syncFullCnmMatrix = function (form, changedInput) {
        if (!form || !changedInput) return;
        const fullBox = form.querySelector('input[name="access_full_cnm"]');
        const fullTerm = document.getElementById('cnm-360-term-full_cnm');
        const progBoxes = CANONICAL_PERM_NAMES.map(function (n) {
            return form.querySelector('input[name="' + n + '"]');
        }).filter(Boolean);

        if (changedInput.name === 'access_full_cnm') {
            progBoxes.forEach(function (box) { box.checked = changedInput.checked; });
        } else if (fullBox) {
            fullBox.checked = progBoxes.length === 5 && progBoxes.every(function (box) { return box.checked; });
        }

        if (fullBox && fullTerm) {
            fullTerm.textContent = fullBox.checked ? 'All 5 Active' : 'Bundle';
            fullTerm.className = 'cnm-ent-pill cnm-adm-tabular ' + (fullBox.checked ? 'is-full' : 'is-none');
        }
        const termErr = form.querySelector('.student-term-error');
        if (termErr) { termErr.hidden = true; termErr.textContent = ''; }
    };

    window.toggleStudentExpiry = function (selectEl) {
        if (!selectEl) return;
        const bar = selectEl.closest('.cnm-grant-terms-bar');
        if (bar) {
            const container = bar.querySelector('.student-expiry-container');
            const dateInput = container ? container.querySelector('input[name="default_expires_at"]') : null;
            const isFinite = selectEl.value === 'finite';
            if (container) container.hidden = !isFinite;
            if (dateInput) {
                dateInput.required = isFinite;
                if (!isFinite) dateInput.value = '';
            }
        }
    };

    function openAdminConfirmModal(form, revokedLabels, newlyDisabled) {
        const modal = document.getElementById('cnm-admin-ov-confirm-modal');
        const desc = document.getElementById('cnm-ov-modal-desc');
        const confirmBtn = document.getElementById('cnm-ov-modal-confirm');
        if (!modal || !desc) {
            form.dataset.confirmed = '1';
            form.submit();
            return;
        }
        pendingPermForm = form;
        lastModalTrigger = document.activeElement;
        const studentName = form.dataset.studentName || 'this student';
        const studentId = form.dataset.studentId || '';
        desc.textContent = '';
        const intro = document.createElement('p');
        intro.textContent = 'Please confirm the following governance changes for ' + studentName + (studentId ? ' (#' + studentId + ')' : '') + ':';
        desc.appendChild(intro);
        const list = document.createElement('ul');
        if (revokedLabels.length > 0) {
            const liRevoke = document.createElement('li');
            liRevoke.textContent = 'Revoke active program entitlement(s): ' + revokedLabels.join(', ');
            list.appendChild(liRevoke);
        }
        if (newlyDisabled) {
            const liDisable = document.createElement('li');
            liDisable.textContent = 'Disable student account login immediately';
            list.appendChild(liDisable);
        }
        desc.appendChild(list);
        modal.removeAttribute('hidden');
        modal.classList.add('is-open');
        if (confirmBtn) confirmBtn.focus();
    }

    window.handleStudentPermSubmit = function (event, form) {
        if (!form || form.dataset.confirmed === '1') return true;
        const termErr = form.querySelector('.student-term-error');
        const pwdErr = form.querySelector('.student-pwd-error');
        if (termErr) { termErr.hidden = true; termErr.textContent = ''; }
        if (pwdErr) { pwdErr.hidden = true; pwdErr.textContent = ''; }

        const pwdInput = form.querySelector('input[name="new_password"]');
        if (pwdInput && pwdInput.value.length > 0 && pwdInput.value.length < 8) {
            if (event) event.preventDefault();
            window.cnmSwitch360Tab('security');
            if (pwdErr) { pwdErr.textContent = 'New password must be at least 8 characters long.'; pwdErr.hidden = false; }
            pwdInput.focus();
            return false;
        }

        const allBoxes = Array.from(form.querySelectorAll('input[type="checkbox"][data-initial-active]'));
        const newlyGranted = allBoxes.filter(function (box) {
            return box.name !== 'access_full_cnm' && box.dataset.initialActive === '0' && box.checked;
        });

        if (newlyGranted.length > 0) {
            const durSelect = form.querySelector('select[name="default_duration_type"]');
            const expInput = form.querySelector('input[name="default_expires_at"]');
            const durVal = durSelect ? durSelect.value : '';
            if (!durVal) {
                if (event) event.preventDefault();
                window.cnmSwitch360Tab('entitlements');
                if (termErr) {
                    const labels = newlyGranted.map(function (b) { return b.dataset.prodLabel || b.name; }).join(', ');
                    termErr.textContent = 'Select Unlimited or Finite Expiry Date for newly granted program(s): ' + labels + '.';
                    termErr.hidden = false;
                }
                if (durSelect) durSelect.focus();
                return false;
            }
            if (durVal === 'finite') {
                const expVal = expInput ? expInput.value : '';
                const today = new Date();
                today.setHours(0, 0, 0, 0);
                const parsedExp = expVal ? new Date(expVal + 'T00:00:00') : null;
                if (!expVal || !parsedExp || parsedExp <= today) {
                    if (event) event.preventDefault();
                    window.cnmSwitch360Tab('entitlements');
                    if (termErr) {
                        termErr.textContent = 'Select a valid future expiration date for finite entitlement terms.';
                        termErr.hidden = false;
                    }
                    if (expInput) expInput.focus();
                    return false;
                }
            }
        }

        const revokedLabels = allBoxes
            .filter(function (box) { return box.name !== 'access_full_cnm' && box.dataset.initialActive === '1' && !box.checked; })
            .map(function (box) { return box.dataset.prodLabel || box.name; });
        const disableBox = form.querySelector('input[name="account_disabled"]');
        const newlyDisabled = Boolean(disableBox && disableBox.dataset.initialDisabled === '0' && disableBox.checked);

        if (revokedLabels.length > 0 || newlyDisabled) {
            if (event) event.preventDefault();
            openAdminConfirmModal(form, revokedLabels, newlyDisabled);
            return false;
        }
        return true;
    };

    window.closeAdminConfirmModal = function () {
        const modal = document.getElementById('cnm-admin-ov-confirm-modal');
        if (modal) { modal.classList.remove('is-open'); modal.setAttribute('hidden', ''); }
        pendingPermForm = null;
        if (lastModalTrigger && typeof lastModalTrigger.focus === 'function') lastModalTrigger.focus();
        lastModalTrigger = null;
    };

    window.confirmPendingPermSubmit = function () {
        if (!pendingPermForm) { window.closeAdminConfirmModal(); return; }
        const formToSubmit = pendingPermForm;
        pendingPermForm = null;
        formToSubmit.dataset.confirmed = '1';
        formToSubmit.submit();
    };

    document.addEventListener('keydown', function (ev) {
        if (ev.key !== 'Escape') return;
        const modal = document.getElementById('cnm-admin-ov-confirm-modal');
        if (modal && !modal.hasAttribute('hidden')) { ev.preventDefault(); window.closeAdminConfirmModal(); return; }
        const bulkEnrol = document.getElementById('cnm-bulk-enrol-modal');
        if (bulkEnrol && !bulkEnrol.hidden) { ev.preventDefault(); window.cnmCloseBulkEnrolModal(); return; }
        const bulkMsg = document.getElementById('cnm-bulk-message-modal');
        if (bulkMsg && !bulkMsg.hidden) { ev.preventDefault(); window.cnmCloseBulkMessageModal(); return; }
        const stuBackdrop = document.getElementById('cnm-os-student-drawer-backdrop');
        if (stuBackdrop && !stuBackdrop.hidden) { ev.preventDefault(); window.cnmCloseStudent360(); return; }
        const provBackdrop = document.getElementById('cnm-os-provision-drawer-backdrop');
        if (provBackdrop && !provBackdrop.hidden) { ev.preventDefault(); window.cnmCloseProvisionDrawer(); }
    });

    ['cnm-admin-ov-confirm-modal', 'cnm-os-student-drawer-backdrop', 'cnm-os-provision-drawer-backdrop'].forEach(function (id) {
        const el = document.getElementById(id);
        if (!el) return;
        el.addEventListener('click', function (ev) {
            if (ev.target !== el) return;
            if (id === 'cnm-admin-ov-confirm-modal') window.closeAdminConfirmModal();
            if (id === 'cnm-os-student-drawer-backdrop') window.cnmCloseStudent360();
            if (id === 'cnm-os-provision-drawer-backdrop') window.cnmCloseProvisionDrawer();
        });
    });

    window.applyProvisionPreset = function (preset) {
        const form = document.getElementById('cnm-provision-form');
        if (!form) return;
        form.querySelectorAll('input[name="access_programs[]"]').forEach(function (box) {
            if (preset === 'full') box.checked = true;
            else if (preset === 'core') box.checked = (box.value === 'reconnect' || box.value === 'reinforce');
        });
        window.syncProvisionLegacyLevel(form);
    };

    window.syncProvisionLegacyLevel = function (form) {
        if (!form) return;
        const checked = Array.from(form.querySelectorAll('input[name="access_programs[]"]:checked')).map(function (b) { return b.value; });
        const legacyInput = document.getElementById('prov-legacy-access-level');
        if (legacyInput) legacyInput.value = checked.length === 5 ? 'full' : (checked[0] || 'reconnect');
        const errProgs = document.getElementById('error-prov-programs');
        if (errProgs && checked.length > 0) { errProgs.hidden = true; errProgs.textContent = ''; }
    };

    window.toggleProvExpiry = function (val) {
        const container = document.getElementById('prov-expiry-container');
        const input = document.getElementById('prov-expires-at');
        const isFinite = (val === 'finite');
        if (container) container.hidden = !isFinite;
        if (input) { input.required = isFinite; if (!isFinite) input.value = ''; }
    };

    window.validateProvisionForm = function (form) {
        let isValid = true;
        const errorName = document.getElementById('error-prov-name');
        const errorEmail = document.getElementById('error-prov-email');
        const errorPwd = document.getElementById('error-prov-pwd');
        const errorProgs = document.getElementById('error-prov-programs');
        const errorDuration = document.getElementById('error-prov-duration');
        const errorExpiry = document.getElementById('error-prov-expiry');

        [errorName, errorEmail, errorPwd, errorProgs, errorDuration, errorExpiry].forEach(function (el) {
            if (el) { el.hidden = true; el.textContent = ''; }
        });

        const name = form.name.value.trim();
        const email = form.email.value.trim();
        const password = form.password.value;
        const checkedProgs = form.querySelectorAll('input[name="access_programs[]"]:checked');
        const durationType = form.duration_type.value;
        const expiresAt = form.expires_at.value;

        if (!name || name.length < 2 || name.length > 100 || !/^[a-zA-Z\s\-\'\.]+$/.test(name)) {
            if (errorName) { errorName.textContent = 'Enter a valid student name (2-100 letters/spaces).'; errorName.hidden = false; }
            isValid = false;
        }
        if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
            if (errorEmail) { errorEmail.textContent = 'Please enter a valid email address.'; errorEmail.hidden = false; }
            isValid = false;
        }
        if (!password || password.length < 8) {
            if (errorPwd) { errorPwd.textContent = 'Password must be at least 8 characters long.'; errorPwd.hidden = false; }
            isValid = false;
        }
        if (!checkedProgs || checkedProgs.length === 0) {
            if (errorProgs) { errorProgs.textContent = 'Select at least one CNM program entitlement.'; errorProgs.hidden = false; }
            isValid = false;
        }
        if (!durationType) {
            if (errorDuration) { errorDuration.textContent = 'Explicit duration choice is required.'; errorDuration.hidden = false; }
            isValid = false;
        } else if (durationType === 'finite') {
            const expDate = expiresAt ? new Date(expiresAt + 'T00:00:00') : null;
            const today = new Date();
            today.setHours(0, 0, 0, 0);
            if (!expiresAt || !expDate || expDate <= today) {
                if (errorExpiry) { errorExpiry.textContent = 'Expiration date must be a future date.'; errorExpiry.hidden = false; }
                isValid = false;
            }
        }
        return isValid;
    };

    window.toggleSponsorFixtures = function (btn) {
        if (!btn) return;
        const nextPressed = btn.getAttribute('aria-pressed') !== 'true';
        btn.setAttribute('aria-pressed', nextPressed ? 'true' : 'false');
        btn.classList.toggle('is-active', nextPressed);
        window.filterSponsorMappings();
    };

    window.filterSponsorMappings = function () {
        const searchInput = document.getElementById('cnm-sponsor-search');
        const fixtureToggle = document.getElementById('cnm-sponsor-fixture-toggle');
        const fallbackNote = document.getElementById('cnm-sponsor-fallback-note');
        const liveCount = document.getElementById('cnm-sponsor-count-live');
        const emptyFiltered = document.getElementById('cnm-sponsor-empty-filtered');
        const items = Array.from(document.querySelectorAll('#cnm-sponsor-list .cnm-sponsor-item'));
        if (!items.length) return;

        const query = searchInput ? searchInput.value.trim().toLowerCase() : '';
        const showFixturesInSponsors = fixtureToggle
            ? fixtureToggle.getAttribute('aria-pressed') === 'true'
            : SPONSOR_SHOW_FIXTURES_INIT;

        if (fallbackNote) fallbackNote.hidden = !showFixturesInSponsors;

        let visibleCount = 0;
        items.forEach(function (item) {
            const isFix = item.getAttribute('data-is-fixture') === '1';
            const haystack = item.getAttribute('data-search') || '';
            const show = (!isFix || showFixturesInSponsors) && (query === '' || haystack.indexOf(query) !== -1);
            item.hidden = !show;
            if (show) visibleCount++;
        });

        if (emptyFiltered) {
            emptyFiltered.hidden = visibleCount > 0;
            const msgSpan = emptyFiltered.querySelector('span') || emptyFiltered;
            if (visibleCount === 0) {
                msgSpan.textContent = query !== ''
                    ? 'No sponsor links matched your search.'
                    : '0 verified real parent links yet. Enable Show Fixtures to inspect isolated test links.';
            }
        }
        if (liveCount) {
            const total = items.length;
            liveCount.textContent = 'Showing ' + visibleCount + ' of ' + total + ' parent-student ' + (total === 1 ? 'link' : 'links');
        }
    };

    (function initDeepLinks() {
        const searchStr = window.location.search || '';
        if (searchStr.indexOf('tab=sponsors') !== -1 || window.location.hash === '#sponsors') {
            window.cnmSwitchWorkspaceTab('sponsors');
        }
        if (searchStr.indexOf('open_provision=1') !== -1) {
            window.cnmOpenProvisionDrawer(document.getElementById('cnm-btn-open-provision-drawer'));
        } else if (AUTO_OPEN_STUDENT_ID > 0 && studentRowsMap[String(AUTO_OPEN_STUDENT_ID)]) {
            const triggerBtn = document.querySelector('.cnm-btn-inspect-360[data-student-id="' + AUTO_OPEN_STUDENT_ID + '"]');
            window.cnmOpenStudent360(AUTO_OPEN_STUDENT_ID, triggerBtn);
        }
    })();
})();

/* REWIRE Module Widgets JS (extracted from templates/rewire/*.php) */

(function() {
    'use strict';

    const root = document.querySelector('[data-rewire7-root]');
    if (!root) { return; }
    const studentId = root ? (root.getAttribute('data-student-id') || '0') : '0';
    let revision = root ? parseInt(root.getAttribute('data-revision') || '1', 10) : 1;

    const restRoot = (window.wpApiSettings && window.wpApiSettings.root) ? window.wpApiSettings.root.replace(/\/$/, '') : '/wp-json';
    const restNonce = (window.wpApiSettings && window.wpApiSettings.nonce) ? window.wpApiSettings.nonce : '';

    function genId(prefix) {
        return prefix + Date.now() + '_' + Math.random().toString(36).substring(2, 9);
    }

    function pendingKey(scope) { return 'cnm_rewire7_pending_act_' + studentId + '_' + scope; }
    function getPendingActionId(scope) {
        let act = null;
        try { act = localStorage.getItem(pendingKey(scope)); } catch (e) {}
        if (!act) {
            act = genId('act_' + scope + '_');
            try { localStorage.setItem(pendingKey(scope), act); } catch (e) {}
        }
        return act;
    }
    function clearPendingActionId(scope) {
        try { localStorage.removeItem(pendingKey(scope)); } catch (e) {}
    }

    function showToast(msg) {
        const toast = document.getElementById('cnm-rewire-toast');
        const text = document.getElementById('cnm-rewire-toast-text');
        if (toast && text) {
            text.textContent = msg;
            toast.classList.add('show');
            setTimeout(function() { toast.classList.remove('show'); }, 3500);
        }
    }

    function showConflictBanner(msg) {
        const banner = document.getElementById('cnm-rewire-conflict-banner');
        const msgEl = document.getElementById('cnm-rewire-conflict-msg');
        if (msg && msgEl) { msgEl.textContent = msg; }
        if (banner) {
            banner.style.display = 'block';
            banner.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    }

    // ---- Draft recovery -------------------------------------------------
    function draftKey(id) { return 'cnm_rewire7_draft_' + studentId + '_' + id; }
    function bindDraft(id, scope) {
        const el = document.getElementById(id);
        if (!el) { return; }
        try {
            const saved = localStorage.getItem(draftKey(id));
            if (saved && saved !== el.value) {
                el.value = saved;
                const ind = document.getElementById('draft-ind-' + id);
                if (ind) { ind.style.display = 'block'; }
            }
        } catch (e) {}
        el.addEventListener('input', function() {
            try {
                if (el.value && el.value.trim() !== '') { localStorage.setItem(draftKey(id), el.value); }
                else { localStorage.removeItem(draftKey(id)); }
            } catch (e) {}
            if (scope) { clearPendingActionId(scope); }
        });
    }
    function clearDraft(id) {
        try { localStorage.removeItem(draftKey(id)); } catch (e) {}
        const ind = document.getElementById('draft-ind-' + id);
        if (ind) { ind.style.display = 'none'; }
    }

    // ---- API ------------------------------------------------------------
    /**
     * POST a mutation. Sends action_id + expected_revision; handles 409 (stale tab / payload
     * mismatch) without losing the user's draft, and keeps revision in sync on success.
     * @returns {Promise<{ok:boolean,status:number,data:Object|null,error:string}>}
     */
    async function post(path, scope, payload, options) {
        options = options || {};
        const actionId = options.freshAction ? genId('act_' + scope + '_') : getPendingActionId(scope);
        const body = Object.assign({}, payload, { action_id: actionId, expected_revision: revision });
        try {
            const res = await fetch(restRoot + '/cnm-dashboard/v1/rewire/' + path, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': restNonce,
                    'X-Action-ID': actionId,
                    'X-Expected-Revision': String(revision)
                },
                body: JSON.stringify(body)
            });
            let json = null;
            try { json = await res.json(); } catch (e) {}
            if (res.status === 409) {
                clearPendingActionId(scope);
                showConflictBanner('This page is out of date (changed in another tab or session). Your typed text is kept as a draft. Reload to reconcile.');
                return { ok: false, status: 409, data: null, error: (json && json.error) || 'Conflict' };
            }
            if (res.ok && json && json.success) {
                clearPendingActionId(scope);
                if (json.data && json.data.revision) { revision = json.data.revision; }
                return { ok: true, status: res.status, data: json.data || null, error: '' };
            }
            return { ok: false, status: res.status, data: null, error: (json && json.error) || 'Request failed' };
        } catch (err) {
            return { ok: false, status: 0, data: null, error: 'Network error. Nothing was lost; try again.' };
        }
    }

    // ---- Mobile drawer Escape + focus trap ------------------------------
    document.addEventListener('keydown', function(e) {
        const sidebar = document.getElementById('cnmSidebar');
        const open = sidebar && (sidebar.classList.contains('active') || sidebar.classList.contains('open'));
        if (!open) { return; }
        if (e.key === 'Escape') {
            sidebar.classList.remove('active', 'open');
            const menuBtn = document.getElementById('menu');
            if (menuBtn) { menuBtn.setAttribute('aria-expanded', 'false'); menuBtn.focus(); }
        } else if (e.key === 'Tab') {
            const f = sidebar.querySelectorAll('a, button, input, [tabindex="0"]');
            if (f.length > 0) {
                const first = f[0], last = f[f.length - 1];
                if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
                else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
            }
        }
    });

    // ---- Optional calm chime (WebAudio, synthesized; no audio files, never autoplays) ----
    let audioCtx = null;
    function calmChime(kind) {
        const Ctx = window.AudioContext || window.webkitAudioContext;
        if (!Ctx) { return; }
        try {
            if (!audioCtx) { audioCtx = new Ctx(); }
            if (audioCtx.state === 'suspended' && audioCtx.resume) { audioCtx.resume(); }
            const now = audioCtx.currentTime;
            const freqs = kind === 'done' ? [392.0, 493.88, 587.33] : (kind === 'out' ? [329.63] : [440.0]);
            freqs.forEach(function(f, i) {
                const osc = audioCtx.createOscillator();
                const gain = audioCtx.createGain();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(f, now + i * 0.12);
                gain.gain.setValueAtTime(0.0001, now + i * 0.12);
                gain.gain.exponentialRampToValueAtTime(0.05, now + i * 0.12 + 0.04);
                gain.gain.exponentialRampToValueAtTime(0.0001, now + i * 0.12 + 0.9);
                osc.connect(gain);
                gain.connect(audioCtx.destination);
                osc.start(now + i * 0.12);
                osc.stop(now + i * 0.12 + 0.95);
            });
        } catch (e) { /* audio is optional */ }
    }

    window.CNMRewire7 = {
        post: post,
        toast: showToast,
        conflict: showConflictBanner,
        bindDraft: bindDraft,
        clearDraft: clearDraft,
        clearPending: clearPendingActionId,
        chime: calmChime,
        getRevision: function() { return revision; }
    };
})();

(function() {
    'use strict';

    const root = document.getElementById('cnm-rewire-workspace-root');
    if (!root) { return; }
    const wsBoot = (function(){var el=document.getElementById('cnmRewireWorkspaceBoot');if(!el||!el.textContent)return{};try{return JSON.parse(el.textContent)||{};}catch(e){return{};}})();
    const studentId = root ? (root.getAttribute('data-student-id') || '0') : '0';
    let currentRevision = root ? parseInt(root.getAttribute('data-revision') || '1', 10) : 1;

    // Helper: Generate client action_id
    function generateActionId(prefix) {
        return (prefix || 'act_rw_') + Date.now() + '_' + Math.random().toString(36).substring(2, 9);
    }

    // Helper: LocalStorage draft keys
    function draftKey(fieldId) {
        return `cnm_rewire_draft_${studentId}_${fieldId}`;
    }

    function saveDraft(fieldId, val) {
        try {
            if (val && val.trim() !== '') {
                localStorage.setItem(draftKey(fieldId), val);
            } else {
                localStorage.removeItem(draftKey(fieldId));
            }
        } catch (e) {}
    }

    function clearDraft(fieldId) {
        try {
            localStorage.removeItem(draftKey(fieldId));
            const ind = document.getElementById('draft-ind-' + fieldId);
            if (ind) ind.style.display = 'none';
        } catch (e) {}
    }

    function restoreDraft(fieldId) {
        try {
            const saved = localStorage.getItem(draftKey(fieldId));
            const elem = document.getElementById(fieldId);
            if (saved && elem && saved !== elem.value) {
                elem.value = saved;
                const ind = document.getElementById('draft-ind-' + fieldId);
                if (ind) ind.style.display = 'block';
            }
        } catch (e) {}
    }

    // Stable pending action_id per form scope (reused across network retries until success)
    function getPendingActionId(scope) {
        const k = `cnm_rewire_pending_act_${studentId}_${scope}`;
        let act = localStorage.getItem(k);
        if (!act) {
            act = generateActionId('act_' + scope + '_');
            localStorage.setItem(k, act);
        }
        return act;
    }

    function clearPendingActionId(scope) {
        try {
            localStorage.removeItem(`cnm_rewire_pending_act_${studentId}_${scope}`);
        } catch (e) {}
    }

    // Inline conflict banner helper
    function showConflictBanner(msg) {
        const banner = document.getElementById('cnm-rewire-conflict-banner');
        const msgEl = document.getElementById('cnm-rewire-conflict-msg');
        if (msg && msgEl) {
            msgEl.textContent = msg;
        }
        if (banner) {
            banner.style.display = 'block';
            banner.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    }

    // Bind auto-save drafts for text fields and clear pending action_id on input
    const fieldScopeMap = {
        'mvd-notes': 'mvd',
        'script-childhood': 'script',
        'script-inherited': 'script',
        'script-effort': 'script',
        'script-energy': 'script',
        'script-patterns': 'script',
        'selfdef-old-script': 'selfdef',
        'selfdef-painful-result': 'selfdef',
        'selfdef-mantra': 'selfdef'
    };

    const draftFieldIds = Object.keys(fieldScopeMap);

    draftFieldIds.forEach(id => {
        restoreDraft(id);
        const el = document.getElementById(id);
        if (el) {
            el.addEventListener('input', () => {
                saveDraft(id, el.value);
                clearPendingActionId(fieldScopeMap[id]);
            });
        }
    });

    // Also clear pending action ID on other inputs in MVD and SelfDef
    ['mvd-toggle-active', 'mvd-hero-hours', 'mvd-floor-hours'].forEach(id => {
        const el = document.getElementById(id);
        if (el) {
            el.addEventListener('change', () => clearPendingActionId('mvd'));
            el.addEventListener('input', () => clearPendingActionId('mvd'));
        }
    });
    document.querySelectorAll('.mvd-comp-checkbox').forEach(cb => {
        cb.addEventListener('change', () => clearPendingActionId('mvd'));
    });
    ['selfdef-p1-trait', 'selfdef-p1-proof', 'selfdef-p2-trait', 'selfdef-p2-proof', 'selfdef-p3-trait', 'selfdef-p3-proof'].forEach(id => {
        const el = document.getElementById(id);
        if (el) {
            el.addEventListener('input', () => clearPendingActionId('selfdef'));
        }
    });

    // Mobile Drawer Focus-Trap and Escape Key Handling
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            const sidebar = document.getElementById('cnmSidebar');
            const menuBtn = document.getElementById('menu');
            if (sidebar && (sidebar.classList.contains('active') || sidebar.classList.contains('open'))) {
                sidebar.classList.remove('active', 'open');
                if (menuBtn) {
                    menuBtn.setAttribute('aria-expanded', 'false');
                    menuBtn.focus();
                }
            }
        } else if (e.key === 'Tab') {
            const sidebar = document.getElementById('cnmSidebar');
            if (sidebar && (sidebar.classList.contains('active') || sidebar.classList.contains('open'))) {
                const focusables = sidebar.querySelectorAll('a, button, input, [tabindex="0"]');
                if (focusables.length > 0) {
                    const first = focusables[0];
                    const last = focusables[focusables.length - 1];
                    if (e.shiftKey && document.activeElement === first) {
                        e.preventDefault();
                        last.focus();
                    } else if (!e.shiftKey && document.activeElement === last) {
                        e.preventDefault();
                        first.focus();
                    }
                }
            }
        }
    });

    // Section tab switcher
    const tabBtns = document.querySelectorAll('.cnm-rewire-tab-btn[role="tab"]');
    const sections = document.querySelectorAll('.cnm-rewire-section');

    tabBtns.forEach(btn => {
        btn.addEventListener('click', () => {
            tabBtns.forEach(b => {
                b.classList.remove('active');
                b.setAttribute('aria-selected', 'false');
            });
            sections.forEach(s => s.style.display = 'none');

            btn.classList.add('active');
            btn.setAttribute('aria-selected', 'true');
            const targetId = btn.getAttribute('aria-controls');
            const targetSection = document.getElementById(targetId);
            if (targetSection) {
                targetSection.style.display = 'block';
            }
        });
    });

    // Helper: show toast notification
    function showToast(msg) {
        const toast = document.getElementById('cnm-rewire-toast');
        const text = document.getElementById('cnm-rewire-toast-text');
        if (toast && text) {
            text.textContent = msg;
            toast.classList.add('show');
            setTimeout(() => toast.classList.remove('show'), 3500);
        }
    }

    const restRoot = (window.wpApiSettings && window.wpApiSettings.root) ? window.wpApiSettings.root.replace(/\/$/, '') : '/wp-json';
    const restNonce = (window.wpApiSettings && window.wpApiSettings.nonce) ? window.wpApiSettings.nonce : '';

    // Sync MVD toggle directly to window.CNM_PULSE_CONFIG and POST /pulse/vibe-mode
    const mvdToggleEl = document.getElementById('mvd-toggle-active');
    if (mvdToggleEl) {
        mvdToggleEl.addEventListener('change', async function() {
            const isChecked = mvdToggleEl.checked;
            const vibeMode = isChecked ? 'mvd' : 'flow';
            if (window.CNM_PULSE_CONFIG) {
                window.CNM_PULSE_CONFIG.active_vibe_mode = vibeMode;
            }
            try {
                await fetch(`${restRoot}/cnm-dashboard/v1/pulse/vibe-mode`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': restNonce
                    },
                    body: JSON.stringify({ vibe_mode: vibeMode })
                });
            } catch (err) {
                console.warn('Failed to sync pulse vibe mode:', err);
            }
        });
    }

    // Language switcher for Inner Study Script
    let currentLang = wsBoot.lang || 'en';
    const promptsEn = wsBoot.promptsEn || {};
    const promptsHinglish = wsBoot.promptsHinglish || {};

    function renderScriptPrompts(l) {
        const p = (l === 'hinglish') ? promptsHinglish : promptsEn;
        if (!p) return;

        function updateList(listElem, titleElem, data, defaultTitle) {
            if (!listElem) return;
            while (listElem.firstChild) {
                listElem.removeChild(listElem.firstChild);
            }
            if (data && Array.isArray(data.questions)) {
                data.questions.forEach(q => {
                    const li = document.createElement('li');
                    li.textContent = q;
                    listElem.appendChild(li);
                });
            }
            if (titleElem) {
                titleElem.textContent = (data && data.title) ? data.title : defaultTitle;
            }
        }

        updateList(document.getElementById('script-cat1-prompts'), document.getElementById('script-cat1-title'), p.childhood_conditioning, (l === 'hinglish') ? '🏡 Bachpan Ki Conditioning' : '🏡 Childhood Conditioning');
        updateList(document.getElementById('script-cat2-prompts'), document.getElementById('script-cat2-title'), p.inherited_beliefs, (l === 'hinglish') ? '💖 Chhupe Hue Beliefs Aur Emotions' : '💖 Inherited Beliefs & Emotional Associations');
        updateList(document.getElementById('script-cat3-prompts'), document.getElementById('script-cat3-title'), p.effort_value_judgments, (l === 'hinglish') ? '⏳ Effort Aur Value Ka Judgement' : '⏳ Effort & Value Judgments');
        updateList(document.getElementById('script-cat4-prompts'), document.getElementById('script-cat4-title'), p.test_session_energy, (l === 'hinglish') ? '🎯 Test/Study Session Energy' : '🎯 Test / Study Session Energy');
        updateList(document.getElementById('script-cat5-prompts'), document.getElementById('script-cat5-title'), p.patterns_avoidances, (l === 'hinglish') ? '⚡ Patterns Aur Avoidance Tactics' : '⚡ Patterns & Avoidance Tactics');
    }

    const btnEn = document.getElementById('btn-script-lang-en');
    const btnHinglish = document.getElementById('btn-script-lang-hinglish');

    if (btnEn && btnHinglish) {
        btnEn.addEventListener('click', () => {
            currentLang = 'en';
            btnEn.className = 'cnm-rewire-btn cnm-rewire-btn-primary';
            btnHinglish.className = 'cnm-rewire-btn cnm-rewire-btn-secondary';
            renderScriptPrompts('en');
        });
        btnHinglish.addEventListener('click', () => {
            currentLang = 'hinglish';
            btnHinglish.className = 'cnm-rewire-btn cnm-rewire-btn-primary';
            btnEn.className = 'cnm-rewire-btn cnm-rewire-btn-secondary';
            renderScriptPrompts('hinglish');
        });
    }

    // Save MVD
    const btnSaveMvd = document.getElementById('btn-save-mvd');
    if (btnSaveMvd) {
        btnSaveMvd.addEventListener('click', async () => {
            btnSaveMvd.disabled = true;
            btnSaveMvd.textContent = 'Saving...';

            const checkboxes = document.querySelectorAll('.mvd-comp-checkbox');
            const components = Array.isArray(wsBoot.components) ? wsBoot.components.map(function(c){ return Object.assign({}, c); }) : [];
            checkboxes.forEach(cb => {
                const idx = parseInt(cb.getAttribute('data-index'), 10);
                if (components[idx]) {
                    components[idx].completed = cb.checked;
                }
            });

            const actionId = getPendingActionId('mvd');
            const payload = {
                action_id: actionId,
                expected_revision: currentRevision,
                is_active_today: document.getElementById('mvd-toggle-active').checked,
                hero_hours: parseFloat(document.getElementById('mvd-hero-hours').value) || 8.0,
                mvd_hours: parseFloat(document.getElementById('mvd-floor-hours').value) || 2.5,
                components: components,
                notes: document.getElementById('mvd-notes').value
            };

            try {
                const res = await fetch(`${restRoot}/cnm-dashboard/v1/rewire/mvd-settings`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': restNonce,
                        'X-Action-ID': actionId,
                        'X-Expected-Revision': String(currentRevision)
                    },
                    body: JSON.stringify(payload)
                });
                const data = await res.json();
                if (res.status === 409) {
                    clearPendingActionId('mvd');
                    showConflictBanner('Conflict: Workspace was modified in another tab or session. Please reload to reconcile.');
                } else if (data.success) {
                    clearPendingActionId('mvd');
                    clearDraft('mvd-notes');
                    if (data.data && data.data.revision) {
                        currentRevision = data.data.revision;
                    }
                    syncOperatorHqCharts();
                    showToast('Minimum Viable Day settings saved.');
                } else {
                    showToast('Error saving MVD: ' + (data.error || 'Unknown error'));
                }
            } catch (err) {
                showToast('Network error while saving MVD settings.');
            } finally {
                btnSaveMvd.disabled = false;
                btnSaveMvd.textContent = 'Save MVD Settings';
            }
        });
    }

    // Save Inner Study Script
    const btnSaveScript = document.getElementById('btn-save-script');
    if (btnSaveScript) {
        btnSaveScript.addEventListener('click', async () => {
            btnSaveScript.disabled = true;
            btnSaveScript.textContent = 'Saving...';

            const actionId = getPendingActionId('script');
            const payload = {
                action_id: actionId,
                expected_revision: currentRevision,
                language: currentLang,
                childhood_conditioning: document.getElementById('script-childhood').value,
                inherited_beliefs: document.getElementById('script-inherited').value,
                effort_value_judgments: document.getElementById('script-effort').value,
                test_session_energy: document.getElementById('script-energy').value,
                patterns_avoidances: document.getElementById('script-patterns').value,
            };

            try {
                const res = await fetch(`${restRoot}/cnm-dashboard/v1/rewire/script-reflection`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': restNonce,
                        'X-Action-ID': actionId,
                        'X-Expected-Revision': String(currentRevision)
                    },
                    body: JSON.stringify(payload)
                });
                const data = await res.json();
                if (res.status === 409) {
                    clearPendingActionId('script');
                    showConflictBanner('Conflict: Workspace was modified in another tab or session. Please reload to reconcile.');
                } else if (data.success) {
                    clearPendingActionId('script');
                    ['script-childhood', 'script-inherited', 'script-effort', 'script-energy', 'script-patterns'].forEach(clearDraft);
                    if (data.data && data.data.revision) {
                        currentRevision = data.data.revision;
                    }
                    syncOperatorHqCharts();
                    showToast('Inner Study Script reflections saved.');
                } else {
                    showToast('Error: ' + (data.error || 'Failed to save reflections.'));
                }
            } catch (err) {
                showToast('Network error while saving Inner Study Script.');
            } finally {
                btnSaveScript.disabled = false;
                btnSaveScript.textContent = 'Save Inner Study Script';
            }
        });
    }

    // Save Self-Definition Statement
    const btnSaveSelfDef = document.getElementById('btn-save-selfdef');
    if (btnSaveSelfDef) {
        btnSaveSelfDef.addEventListener('click', async () => {
            btnSaveSelfDef.disabled = true;
            btnSaveSelfDef.textContent = 'Saving...';

            const actionId = getPendingActionId('selfdef');
            const payload = {
                action_id: actionId,
                expected_revision: currentRevision,
                old_script: document.getElementById('selfdef-old-script').value,
                painful_result: document.getElementById('selfdef-painful-result').value,
                pillar_1: {
                    name: 'Discipline',
                    trait: document.getElementById('selfdef-p1-trait').value,
                    proof: document.getElementById('selfdef-p1-proof').value,
                },
                pillar_2: {
                    name: 'Focus',
                    trait: document.getElementById('selfdef-p2-trait').value,
                    proof: document.getElementById('selfdef-p2-proof').value,
                },
                pillar_3: {
                    name: 'Resilience',
                    trait: document.getElementById('selfdef-p3-trait').value,
                    proof: document.getElementById('selfdef-p3-proof').value,
                },
                winner_mantra: document.getElementById('selfdef-mantra').value,
            };

            try {
                const res = await fetch(`${restRoot}/cnm-dashboard/v1/rewire/self-definition`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': restNonce,
                        'X-Action-ID': actionId,
                        'X-Expected-Revision': String(currentRevision)
                    },
                    body: JSON.stringify(payload)
                });
                const data = await res.json();
                if (res.status === 409) {
                    clearPendingActionId('selfdef');
                    showConflictBanner('Conflict: Workspace was modified in another tab or session. Please reload to reconcile.');
                } else if (data.success) {
                    clearPendingActionId('selfdef');
                    ['selfdef-old-script', 'selfdef-painful-result', 'selfdef-mantra'].forEach(clearDraft);
                    if (data.data && data.data.revision) {
                        currentRevision = data.data.revision;
                    }
                    syncOperatorHqCharts();
                    showToast('Self-Definition Statement saved.');
                } else {
                    showToast('Error: ' + (data.error || 'Failed to save statement.'));
                }
            } catch (err) {
                showToast('Network error while saving Self-Definition.');
            } finally {
                btnSaveSelfDef.disabled = false;
                btnSaveSelfDef.textContent = 'Save Self-Definition Statement';
            }
        });
    }

    function syncOperatorHqCharts() {
        const strip = document.getElementById('cnmOperatorHqCharts');
        if (!strip) return;
        const mvdBoxes = document.querySelectorAll('.mvd-comp-checkbox');
        const mvdMax = Math.max(1, mvdBoxes.length);
        let mvdDone = 0;
        mvdBoxes.forEach(cb => { if (cb.checked) mvdDone++; });

        const scriptIds = ['script-childhood', 'script-inherited', 'script-effort', 'script-energy', 'script-patterns'];
        let scriptDone = 0;
        scriptIds.forEach(id => {
            const el = document.getElementById(id);
            if (el && (el.value || '').trim() !== '') scriptDone++;
        });

        const pillarPairs = [
            ['selfdef-p1-trait', 'selfdef-p1-proof'],
            ['selfdef-p2-trait', 'selfdef-p2-proof'],
            ['selfdef-p3-trait', 'selfdef-p3-proof']
        ];
        let pillarsDone = 0;
        pillarPairs.forEach(pair => {
            const tEl = document.getElementById(pair[0]);
            const pEl = document.getElementById(pair[1]);
            if (tEl && pEl && (tEl.value || '').trim() !== '' && (pEl.value || '').trim() !== '') {
                pillarsDone++;
            }
        });

        const mvdPct = Math.round((mvdDone / mvdMax) * 100);
        const armorDone = mvdDone + scriptDone + pillarsDone;
        const armorTotal = mvdMax + 5 + 3;
        const armorPct = Math.round((armorDone / Math.max(1, armorTotal)) * 100);

        const shieldBadge = document.getElementById('cnmRwShieldBadge');
        const armorBadge = document.getElementById('cnmRwArmorBadge');
        const shieldMount = document.getElementById('cnmRwShieldChart');
        const armorMount = document.getElementById('cnmRwArmorChart');

        if (shieldBadge) shieldBadge.textContent = `${mvdDone} / ${mvdMax} MVD (${mvdPct}%)`;
        if (armorBadge) armorBadge.textContent = `${armorPct}% Equipped`;

        if (shieldMount) {
            shieldMount.setAttribute('data-cnm-chart-data', JSON.stringify({
                value: mvdDone,
                max: mvdMax,
                segments: 10,
                label: 'Streak Shield Charge',
                unit: `of ${mvdMax} Blocks`,
                accent: 'emerald'
            }));
        }
        if (armorMount) {
            armorMount.setAttribute('data-cnm-chart-data', JSON.stringify({
                centerValue: `${armorDone}/${armorTotal}`,
                centerLabel: 'Armor Ready',
                slices: [
                    { label: 'MVD Blocks', value: mvdDone, color: '#10B981' },
                    { label: 'Mindset Re-Coding', value: scriptDone, color: '#38BDF8' },
                    { label: 'Identity Pillars', value: pillarsDone, color: '#A855F7' }
                ]
            }));
        }
        if (window.CNM_GAMIFIED_CHARTS && typeof window.CNM_GAMIFIED_CHARTS.mountAll === 'function') {
            window.CNM_GAMIFIED_CHARTS.mountAll(strip);
        }
    }
})();

/* Wave 2: Mental Battery & Friction Check + Identity Shift shortcuts (device-local only; zero server writes). */
(function () {
    'use strict';
    var hud = document.getElementById('cnmRwCognitiveHud');
    if (!hud) { return; }
    var readOnly = hud.getAttribute('data-read-only') === '1';
    var sid = hud.getAttribute('data-student-id') || '0';
    var d = new Date();
    var dayKey = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    var KEY = 'cnm_rw_checkin_' + sid + '_' + dayKey;

    var batteryCopy = {
        1: 'Running low. Your MVD floor counts as a full win today.',
        2: 'A bit low. Pick one small MVD piece and start there.',
        3: 'Steady. A normal planned session fits well.',
        4: 'Charged. A good window for a harder chapter.',
        5: 'Fully charged. Try a timed problem set while it lasts.'
    };
    var frictionCopy = {
        smooth: { deg: -55, text: 'Starting feels easy. Begin your planned block now.' },
        sticky: { deg: 0, text: 'Use a 2-minute start: open the book and solve just one question.' },
        heavy: { deg: 55, text: 'Make it smaller. Switch on MVD mode and pick one 15-minute piece.' }
    };

    function load() {
        try { return JSON.parse(localStorage.getItem(KEY) || '{}') || {}; } catch (e) { return {}; }
    }
    function save(state) {
        try { localStorage.setItem(KEY, JSON.stringify(state)); } catch (e) {}
    }

    var state = load();
    var segs = Array.prototype.slice.call(hud.querySelectorAll('[data-battery-level]'));
    var chips = Array.prototype.slice.call(hud.querySelectorAll('[data-friction]'));
    var batteryOut = document.getElementById('cnmRwBatteryReadout');
    var frictionOut = document.getElementById('cnmRwFrictionReadout');
    var needle = document.getElementById('cnmRwFrictionNeedle');
    var mvdBtn = document.getElementById('cnmRwFrictionMvdBtn');

    var nextTitleEl    = document.getElementById('cnmRwNextStepTitle');
    var nextGuidanceEl = document.getElementById('cnmRwNextGuidance');
    var nextCtaBtn     = document.getElementById('cnmRwNextStepCta');

    function updateNextStepForBattery(level) {
        if (!nextTitleEl) return;
        if (level === 1 || level === 2) {
            nextTitleEl.textContent = 'Protect Your Energy Floor — Do 1 Light-Day Block Only';
            if (nextGuidanceEl) {
                nextGuidanceEl.textContent = 'On lower energy days, completing just one 15–30 min block prevents momentum drop without fatigue.';
            }
        } else if (level >= 3) {
            nextTitleEl.textContent = 'Complete Your Next Daily Goal Block (Floor Progress)';
            if (nextGuidanceEl) {
                nextGuidanceEl.textContent = 'Keeping a daily 15–30 min subject touch prevents multi-day momentum decay.';
            }
        }
    }

    function updateNextStepForFriction(fKey) {
        if (!nextTitleEl) return;
        if (fKey === 'heavy') {
            nextTitleEl.textContent = 'Lower the Friction: Start with 10 Minutes Only';
            if (nextGuidanceEl) {
                nextGuidanceEl.textContent = 'Starting resistance is highest before minute 3. Bounded short blocks break activation paralysis.';
            }
        } else if (fKey === 'sticky') {
            nextTitleEl.textContent = 'Paced Progression: Step into Your Next Focus Block';
            if (nextGuidanceEl) {
                nextGuidanceEl.textContent = 'Take one clear step forward with steady pacing.';
            }
        } else if (fKey === 'smooth') {
            nextTitleEl.textContent = 'Channel Your Momentum: Complete Your Core Goals';
            if (nextGuidanceEl) {
                nextGuidanceEl.textContent = 'Capitalize on calm focus for high-yield problem solving.';
            }
        }
    }

    function paintBattery(level) {
        segs.forEach(function (s) {
            var l = parseInt(s.getAttribute('data-battery-level'), 10);
            s.classList.toggle('is-on', level > 0 && l <= level);
            s.setAttribute('aria-checked', l === level ? 'true' : 'false');
        });
        hud.setAttribute('data-battery', String(level || 0));
        if (batteryOut) { batteryOut.textContent = level ? batteryCopy[level] : 'Tap a bar to check in. Any level is okay.'; }
        if (level > 0) { updateNextStepForBattery(level); }
    }
    function paintFriction(key) {
        chips.forEach(function (c) {
            var on = c.getAttribute('data-friction') === key;
            c.classList.toggle('is-active', on);
            c.setAttribute('aria-checked', on ? 'true' : 'false');
        });
        var f = frictionCopy[key];
        if (needle) { needle.style.transform = 'rotate(' + (f ? f.deg : -90) + 'deg)'; }
        if (frictionOut) { frictionOut.textContent = f ? f.text : 'Pick one. There is no wrong answer.'; }
        if (mvdBtn) { mvdBtn.hidden = key !== 'heavy'; }
        if (key) { updateNextStepForFriction(key); }
    }

    segs.forEach(function (s) {
        s.addEventListener('click', function () {
            if (readOnly) { return; }
            state.battery = parseInt(s.getAttribute('data-battery-level'), 10) || 0;
            save(state);
            paintBattery(state.battery);
        });
    });
    chips.forEach(function (c) {
        c.addEventListener('click', function () {
            if (readOnly) { return; }
            state.friction = c.getAttribute('data-friction');
            save(state);
            paintFriction(state.friction);
        });
    });

    function openTab(id) {
        var tab = document.getElementById(id);
        if (tab) {
            tab.click();
            var panel = document.getElementById(tab.getAttribute('aria-controls'));
            if (panel && panel.scrollIntoView) { panel.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
        }
    }
    if (mvdBtn) { mvdBtn.addEventListener('click', function () { openTab('tab-mvd'); }); }
    var idBtn = document.getElementById('cnmRwIdentityEditBtn');
    if (idBtn) { idBtn.addEventListener('click', function () { openTab('tab-identity'); }); }

    if (nextCtaBtn) {
        nextCtaBtn.addEventListener('click', function() {
            var mvdTab = document.getElementById('tab-mvd');
            if (mvdTab) mvdTab.click();
            var uncheckedComp = document.querySelector('.mvd-comp-checkbox:not(:checked)');
            if (uncheckedComp) {
                var compCard = uncheckedComp.closest('.cnm-mvd-item') || uncheckedComp;
                if (compCard && compCard.scrollIntoView) {
                    compCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
                uncheckedComp.focus();
            } else {
                var idTab = document.getElementById('tab-identity');
                if (idTab) idTab.click();
            }
        });
    }

    // Progressive Disclosure Drawers Toggle Handler
    document.querySelectorAll('.cnm-progressive-drawer__toggle').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var drawer = this.closest('.cnm-progressive-drawer');
            if (!drawer) return;
            var isOpen = drawer.classList.toggle('is-open');
            this.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            var icon = this.querySelector('.cnm-progressive-drawer__toggle-icon');
            if (icon) {
                icon.textContent = isOpen ? '▴' : '▾';
            }
        });
    });

    paintBattery(parseInt(state.battery, 10) || 0);
    paintFriction(state.friction || '');
})();

(function() {
    'use strict';

    const root = document.getElementById('cnm-rewire-logs-root');
    if (!root) { return; }
    const lgBoot = (function(){var el=document.getElementById('cnmRewireLogsBoot');if(!el||!el.textContent)return{};try{return JSON.parse(el.textContent)||{};}catch(e){return{};}})();
    const studentId = root ? (root.getAttribute('data-student-id') || '0') : '0';
    const todayYmd = root ? (root.getAttribute('data-today-ymd') || '') : '';
    let currentRevision = root ? parseInt(root.getAttribute('data-revision') || '1', 10) : 1;

    function escHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function generateActionId(prefix) {
        return (prefix || 'act_rw_log_') + Date.now() + '_' + Math.random().toString(36).substring(2, 9);
    }

    function getPendingActionId(scope) {
        const k = `cnm_rewire_pending_act_${studentId}_${scope}`;
        let act = localStorage.getItem(k);
        if (!act) {
            act = generateActionId('act_' + scope + '_');
            localStorage.setItem(k, act);
        }
        return act;
    }

    function clearPendingActionId(scope) {
        try {
            localStorage.removeItem(`cnm_rewire_pending_act_${studentId}_${scope}`);
        } catch (e) {}
    }

    function showConflictBanner(msg) {
        const banner = document.getElementById('cnm-rewire-conflict-banner');
        const msgEl = document.getElementById('cnm-rewire-conflict-msg');
        if (msg && msgEl) {
            msgEl.textContent = msg;
        }
        if (banner) {
            banner.style.display = 'block';
            banner.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    }

    function setInlineError(elId, msg) {
        const errEl = document.getElementById(elId);
        if (!errEl) return;
        if (msg) {
            errEl.textContent = msg;
            errEl.style.display = 'block';
        } else {
            errEl.textContent = '';
            errEl.style.display = 'none';
        }
    }

    function draftKey(fieldId) {
        return `cnm_rewire_draft_${studentId}_${fieldId}`;
    }

    function saveDraft(fieldId, val) {
        try {
            if (val && val.trim() !== '') {
                localStorage.setItem(draftKey(fieldId), val);
            } else {
                localStorage.removeItem(draftKey(fieldId));
            }
        } catch (e) {}
    }

    function clearDraft(fieldId) {
        try {
            localStorage.removeItem(draftKey(fieldId));
            const ind = document.getElementById('draft-ind-' + fieldId);
            if (ind) ind.style.display = 'none';
        } catch (e) {}
    }

    function restoreDraft(fieldId) {
        try {
            const saved = localStorage.getItem(draftKey(fieldId));
            const elem = document.getElementById(fieldId);
            if (saved && elem && saved !== elem.value) {
                elem.value = saved;
                const ind = document.getElementById('draft-ind-' + fieldId);
                if (ind) ind.style.display = 'block';
            }
        } catch (e) {}
    }

    const logScopeMap = {
        'critic-trigger-input': 'crit',
        'critic-phrase-input': 'crit',
        'critic-reframe-input': 'crit',
        'ledger-root-cause': 'ledger',
        'ledger-corrective-action': 'ledger',
        'win-effort': 'win',
        'win-discipline': 'win',
        'win-learning': 'win',
        'win-persistence': 'win'
    };

    Object.keys(logScopeMap).forEach(id => {
        restoreDraft(id);
        const el = document.getElementById(id);
        if (el) {
            el.addEventListener('input', () => {
                saveDraft(id, el.value);
                clearPendingActionId(logScopeMap[id]);
            });
        }
    });

    ['critic-name-select', 'critic-custom-name'].forEach(id => {
        const el = document.getElementById(id);
        if (el) {
            el.addEventListener('change', () => clearPendingActionId('crit'));
            el.addEventListener('input', () => clearPendingActionId('crit'));
        }
    });
    ['ledger-date', 'ledger-subject', 'ledger-source', 'ledger-error-type', 'ledger-review-date'].forEach(id => {
        const el = document.getElementById(id);
        if (el) {
            el.addEventListener('change', () => clearPendingActionId('ledger'));
            el.addEventListener('input', () => clearPendingActionId('ledger'));
        }
    });
    ['win-date', 'win-day'].forEach(id => {
        const el = document.getElementById(id);
        if (el) {
            el.addEventListener('change', () => clearPendingActionId('win'));
            el.addEventListener('input', () => clearPendingActionId('win'));
        }
    });

    // Auto-sync #win-date -> #win-day
    const winDateEl = document.getElementById('win-date');
    const winDayEl = document.getElementById('win-day');
    const dayNames = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
    function syncWinDayFromDate() {
        if (!winDateEl || !winDayEl) return;
        const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(winDateEl.value || '');
        if (m) {
            const dt = new Date(Date.UTC(+m[1], +m[2] - 1, +m[3]));
            winDayEl.value = dayNames[dt.getUTCDay()] || winDayEl.value;
        }
    }
    if (winDateEl) {
        winDateEl.addEventListener('change', syncWinDayFromDate);
        winDateEl.addEventListener('input', syncWinDayFromDate);
    }

    // Mobile Drawer Focus-Trap and Escape Key Handling
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            const sidebar = document.getElementById('cnmSidebar');
            const menuBtn = document.getElementById('menu');
            if (sidebar && (sidebar.classList.contains('active') || sidebar.classList.contains('open'))) {
                sidebar.classList.remove('active', 'open');
                if (menuBtn) {
                    menuBtn.setAttribute('aria-expanded', 'false');
                    menuBtn.focus();
                }
            }
        } else if (e.key === 'Tab') {
            const sidebar = document.getElementById('cnmSidebar');
            if (sidebar && (sidebar.classList.contains('active') || sidebar.classList.contains('open'))) {
                const focusables = sidebar.querySelectorAll('a, button, input, [tabindex="0"]');
                if (focusables.length > 0) {
                    const first = focusables[0];
                    const last = focusables[focusables.length - 1];
                    if (e.shiftKey && document.activeElement === first) {
                        e.preventDefault();
                        last.focus();
                    } else if (!e.shiftKey && document.activeElement === last) {
                        e.preventDefault();
                        first.focus();
                    }
                }
            }
        }
    });

    // Tab switching + URL ?tab= deep-linking + Studio & Sidebar subnav sync
    const tabBtns = document.querySelectorAll('.cnm-rewire-tab-btn[role="tab"]');
    const sections = document.querySelectorAll('.cnm-rewire-section');

    function activateLogTab(tabKey, pushHistory) {
        const keyMap = { critic: 'tab-critic', ledger: 'tab-ledger', wins: 'tab-wins' };
        const btn = document.getElementById(keyMap[tabKey] || 'tab-critic');
        if (!btn) return;

        tabBtns.forEach(b => {
            b.classList.remove('active');
            b.setAttribute('aria-selected', 'false');
        });
        sections.forEach(s => { s.style.display = 'none'; });

        btn.classList.add('active');
        btn.setAttribute('aria-selected', 'true');
        const targetId = btn.getAttribute('aria-controls');
        const targetSection = document.getElementById(targetId);
        if (targetSection) {
            targetSection.style.display = 'block';
            if (tabKey === 'ledger' && window.CNM_GAMIFIED_CHARTS && typeof window.CNM_GAMIFIED_CHARTS.mountAll === 'function') {
                const deck = document.getElementById('cnmBugTrackerCharts');
                if (deck) window.CNM_GAMIFIED_CHARTS.mountAll(deck);
            }
        }

        if (pushHistory && window.history && window.history.replaceState) {
            try {
                const u = new URL(window.location.href);
                u.searchParams.set('tab', tabKey);
                window.history.replaceState({}, '', u.toString());
            } catch (err) {}
        }
    }

    tabBtns.forEach(btn => {
        btn.addEventListener('click', () => {
            const k = btn.getAttribute('data-tab-key') || 'critic';
            activateLogTab(k, true);
        });
    });

    // Boot from URL ?tab= or #hash
    (function initTabFromUrl() {
        try {
            const u = new URL(window.location.href);
            const qTab = (u.searchParams.get('tab') || '').toLowerCase();
            const hTab = (window.location.hash || '').replace(/^#/, '').toLowerCase();
            if (['critic', 'ledger', 'wins'].includes(qTab)) {
                activateLogTab(qTab, false);
            } else if (['critic', 'ledger', 'wins'].includes(hTab)) {
                activateLogTab(hTab, false);
            }
        } catch (err) {}
    })();

    function showToast(msg) {
        const toast = document.getElementById('cnm-rewire-toast');
        const text = document.getElementById('cnm-rewire-toast-text');
        if (toast && text) {
            text.textContent = msg;
            toast.classList.add('show');
            setTimeout(() => toast.classList.remove('show'), 3500);
        }
    }

    const restRoot = (window.wpApiSettings && window.wpApiSettings.root) ? window.wpApiSettings.root.replace(/\/$/, '') : '/wp-json';
    const restNonce = (window.wpApiSettings && window.wpApiSettings.nonce) ? window.wpApiSettings.nonce : '';

    // Critic custom name toggle
    const criticSelect = document.getElementById('critic-name-select');
    const criticCustom = document.getElementById('critic-custom-name');
    if (criticSelect && criticCustom) {
        criticSelect.addEventListener('change', () => {
            criticCustom.style.display = (criticSelect.value === 'Custom') ? 'block' : 'none';
        });
    }

    function updateCriticCounters() {
        const cards = document.querySelectorAll('#critic-entries-list .cnm-rewire-entry-card');
        const totalEl = document.getElementById('cnmRwCriticTotal');
        const tabCntEl = document.getElementById('tab-count-critic');
        if (totalEl) totalEl.textContent = String(cards.length);
        if (tabCntEl) tabCntEl.textContent = String(cards.length);
    }

    // Submit Critic Entry
    const formCritic = document.getElementById('form-critic-entry');
    if (formCritic) {
        formCritic.addEventListener('submit', async (e) => {
            e.preventDefault();
            setInlineError('critic-inline-error', '');
            const btn = document.getElementById('btn-submit-critic');
            btn.disabled = true;

            const actionId = getPendingActionId('crit');
            const name = (criticSelect.value === 'Custom') ? criticCustom.value.trim() : criticSelect.value;
            const payload = {
                action_id: actionId,
                expected_revision: currentRevision,
                critic_name: name || 'The Critic',
                trigger: document.getElementById('critic-trigger-input').value,
                phrase: document.getElementById('critic-phrase-input').value,
                reframe: document.getElementById('critic-reframe-input').value
            };

            try {
                const res = await fetch(`${restRoot}/cnm-dashboard/v1/rewire/critic-log`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': restNonce,
                        'X-Action-ID': actionId,
                        'X-Expected-Revision': String(currentRevision)
                    },
                    body: JSON.stringify(payload)
                });
                const d = await res.json();
                if (res.status === 409) {
                    clearPendingActionId('crit');
                    showConflictBanner('Conflict: Workspace was modified in another tab or session. Please reload.');
                } else if (d.success) {
                    clearPendingActionId('crit');
                    if (d.data && d.data.revision) {
                        currentRevision = d.data.revision;
                    }
                    showToast('Critic moment logged.');
                    formCritic.reset();
                    ['critic-trigger-input', 'critic-phrase-input', 'critic-reframe-input'].forEach(clearDraft);
                    const list = document.getElementById('critic-entries-list');
                    const empty = document.getElementById('empty-critic-msg');
                    if (empty) empty.remove();
                    const card = document.createElement('div');
                    card.className = 'cnm-rewire-entry-card';
                    card.setAttribute('data-critic-card', '1');
                    card.innerHTML = `
                        <div class="cnm-rewire-entry-header">
                            <span class="cnm-rewire-badge cnm-rewire-badge-critic">${escHtml(d.data.critic_name)}</span>
                            <span class="cnm-rewire-entry-date">${escHtml(d.data.logged_at)}</span>
                        </div>
                        <div class="cnm-u-text-error cnm-u-font-semi cnm-fs-base cnm-mb-2">
                            &ldquo;${escHtml(d.data.phrase)}&rdquo;
                        </div>
                        ${d.data.trigger ? `<div class="cnm-u-color-muted cnm-fs-sm cnm-u-mb-2"><strong>Trigger:</strong> ${escHtml(d.data.trigger)}</div>` : ''}
                        ${d.data.reframe ? `<div class="cnm-bg-success-soft cnm-border-l-success cnm-pad-btn-sm cnm-radius-md cnm-u-color-emerald cnm-fs-md"><strong>Reframe:</strong> ${escHtml(d.data.reframe)}</div>` : ''}
                    `;
                    list.insertBefore(card, list.firstChild);
                    updateCriticCounters();
                    if (d.data.reframe) {
                        const refEl = document.getElementById('cnmRwCriticReframed');
                        if (refEl) refEl.textContent = String((parseInt(refEl.textContent || '0', 10) || 0) + 1);
                    }
                    const latestEl = document.getElementById('cnmRwCriticLatest');
                    if (latestEl && d.data.critic_name) latestEl.textContent = d.data.critic_name;
                } else {
                    const errMsg = d.error || 'Failed to save critic entry.';
                    setInlineError('critic-inline-error', errMsg);
                    showToast('Error: ' + errMsg);
                }
            } catch (err) {
                setInlineError('critic-inline-error', 'Network error while saving critic entry.');
                showToast('Network error while saving critic entry.');
            } finally {
                btn.disabled = false;
            }
        });
    }

    // Recompute Learning Ledger stats
    function updateLedgerCounters() {
        const cards = document.querySelectorAll('#ledger-entries-list .cnm-rewire-entry-card');
        let total = 0;
        let reviewed = 0;
        let due = 0;
        const typeCounts = { a: 0, b: 0, c: 0, d: 0 };
        cards.forEach(c => {
            total++;
            const st = c.getAttribute('data-ledger-status') || '';
            const rDate = c.getAttribute('data-review-date') || '';
            const errType = (c.getAttribute('data-error-type') || 'a').toLowerCase();
            if (Object.prototype.hasOwnProperty.call(typeCounts, errType)) {
                typeCounts[errType]++;
            } else {
                typeCounts.a++;
            }
            if (st === 'reviewed') {
                reviewed++;
            } else if (!rDate || !todayYmd || rDate <= todayYmd) {
                due++;
            }
        });
        const pending = Math.max(0, total - reviewed);
        const marksReclaimed = reviewed * 4;
        const closurePct = total > 0 ? Math.round((reviewed / total) * 100) : 0;
        const totEl = document.getElementById('cnmRwLedgerTotal');
        const pendEl = document.getElementById('cnmRwLedgerPending');
        const revEl = document.getElementById('cnmRwLedgerReviewed');
        const tabCnt = document.getElementById('tab-count-ledger');
        const tabPill = document.getElementById('tab-pill-ledger');
        if (totEl) totEl.textContent = String(total);
        if (pendEl) pendEl.textContent = `${pending}`;
        if (revEl) revEl.textContent = String(reviewed);
        if (tabCnt) tabCnt.textContent = String(total);
        if (tabPill) tabPill.textContent = pending > 0 ? `${pending} Open` : 'Hourly';

        // Sync Gamified Bug Tracker Telemetry Deck
        const deck = document.getElementById('cnmBugTrackerCharts');
        if (deck) {
            const funnelEl = document.getElementById('cnmBugFunnelChart');
            const dnaEl = document.getElementById('cnmBugDnaChart');
            const closureEl = document.getElementById('cnmBugClosureChart');
            const funnelBadge = document.getElementById('cnmBugFunnelBadge');
            const dnaBadge = document.getElementById('cnmBugDnaBadge');
            const closureBadge = document.getElementById('cnmBugClosureBadge');

            let topBadge = '4 Error Types';
            if (total > 0) {
                let topKey = 'a';
                let topVal = -1;
                ['a', 'b', 'c', 'd'].forEach(k => {
                    if (typeCounts[k] > topVal) {
                        topVal = typeCounts[k];
                        topKey = k;
                    }
                });
                topBadge = `Top: Type ${topKey.toUpperCase()}`;
            }

            if (funnelBadge) funnelBadge.textContent = `+${marksReclaimed} Marks`;
            if (dnaBadge) dnaBadge.textContent = topBadge;
            if (closureBadge) closureBadge.textContent = `${reviewed} / ${total} Closed`;

            if (funnelEl) {
                funnelEl.setAttribute('data-cnm-chart-data', JSON.stringify({
                    stages: [
                        { label: 'Captured Bugs', value: total, color: '#38BDF8' },
                        { label: 'Active Queue', value: pending, color: '#F59E0B' },
                        { label: 'Bugs Squashed', value: reviewed, color: '#10B981' },
                        { label: '+Marks Protected', value: marksReclaimed, color: '#A855F7' }
                    ]
                }));
            }
            if (dnaEl) {
                dnaEl.setAttribute('data-cnm-chart-data', JSON.stringify({
                    centerValue: String(total),
                    centerLabel: total === 1 ? 'Bug Logged' : 'Bugs Logged',
                    slices: [
                        { label: 'Type A Calc Rush', value: typeCounts.a, color: '#F59E0B' },
                        { label: 'Type B Concept Gap', value: typeCounts.b, color: '#38BDF8' },
                        { label: 'Type C Misread', value: typeCounts.c, color: '#A855F7' },
                        { label: 'Type D Time Pressure', value: typeCounts.d, color: '#F43F5E' }
                    ]
                }));
            }
            if (closureEl) {
                const sublabel = total === 0
                    ? 'Log First Bug'
                    : (closurePct >= 75 ? 'High Closure' : (closurePct >= 40 ? 'Closing Fast' : 'Queue Active'));
                closureEl.setAttribute('data-cnm-chart-data', JSON.stringify({
                    value: closurePct,
                    max: 100,
                    label: 'Squashed',
                    sublabel: sublabel,
                    unit: '%',
                    accent: 'emerald'
                }));
            }
            if (window.CNM_GAMIFIED_CHARTS && typeof window.CNM_GAMIFIED_CHARTS.mountAll === 'function') {
                window.CNM_GAMIFIED_CHARTS.mountAll(deck);
            }
        }
    }

    // Submit Learning Ledger Entry
    const formLedger = document.getElementById('form-ledger-entry');
    if (formLedger) {
        formLedger.addEventListener('submit', async (e) => {
            e.preventDefault();
            setInlineError('ledger-inline-error', '');
            const btn = document.getElementById('btn-submit-ledger');
            btn.disabled = true;

            const actionId = getPendingActionId('ledger');
            const payload = {
                action_id: actionId,
                expected_revision: currentRevision,
                date: document.getElementById('ledger-date').value,
                subject: document.getElementById('ledger-subject').value,
                source_name: document.getElementById('ledger-source').value,
                error_type: document.getElementById('ledger-error-type').value,
                root_cause: document.getElementById('ledger-root-cause').value,
                corrective_action: document.getElementById('ledger-corrective-action').value,
                review_date: document.getElementById('ledger-review-date').value
            };

            try {
                const res = await fetch(`${restRoot}/cnm-dashboard/v1/rewire/learning-ledger`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': restNonce,
                        'X-Action-ID': actionId,
                        'X-Expected-Revision': String(currentRevision)
                    },
                    body: JSON.stringify(payload)
                });
                const d = await res.json();
                if (res.status === 409) {
                    clearPendingActionId('ledger');
                    showConflictBanner('Conflict: Workspace was modified in another tab or session. Please reload.');
                } else if (d.success) {
                    clearPendingActionId('ledger');
                    if (d.data && d.data.revision) {
                        currentRevision = d.data.revision;
                    }
                    showToast('Mistake logged in Learning Ledger.');
                    formLedger.reset();
                    ['ledger-root-cause', 'ledger-corrective-action'].forEach(clearDraft);
                    document.getElementById('ledger-date').value = lgBoot.todayYmd || todayYmd;
                    document.getElementById('ledger-review-date').value = lgBoot.plus3Ymd || '';
                    const list = document.getElementById('ledger-entries-list');
                    const empty = document.getElementById('empty-ledger-msg');
                    if (empty) empty.remove();
                    const typeLower = d.data.error_type ? String(d.data.error_type).toLowerCase() : 'a';
                    const card = document.createElement('div');
                    card.className = 'cnm-rewire-entry-card';
                    card.id = `ledger-row-${escHtml(d.data.id)}`;
                    card.setAttribute('data-ledger-card', '1');
                    card.setAttribute('data-error-type', typeLower);
                    card.setAttribute('data-ledger-status', 'pending_review');
                    card.setAttribute('data-review-date', String(d.data.review_date || ''));
                    card.innerHTML = `
                        <div class="cnm-rewire-entry-header">
                            <div class="cnm-u-flex cnm-u-gap-2 cnm-u-items-center cnm-u-flex-wrap">
                                <span class="cnm-rewire-badge cnm-rewire-badge-error-${escHtml(typeLower)}">Type ${escHtml(d.data.error_type)}</span>
                                <strong class="cnm-u-color-primary cnm-fs-base">${escHtml(d.data.subject)}</strong>
                                ${d.data.source_name ? `<span class="cnm-u-color-muted cnm-fs-sm">(${escHtml(d.data.source_name)})</span>` : ''}
                            </div>
                            <div class="cnm-u-flex cnm-gap-2 cnm-u-items-center cnm-u-flex-wrap">
                                <span class="cnm-rewire-entry-date">Review: ${escHtml(d.data.review_date)}</span>
                                <button type="button" class="cnm-rewire-btn cnm-rewire-btn-secondary btn-toggle-ledger-status cnm-u-minh-44 cnm-min-w-touch cnm-pad-btn-sm cnm-fs-md" data-id="${escHtml(d.data.id)}" data-status="reviewed">Mark Reviewed</button>
                            </div>
                        </div>
                        <div class="cnm-fs-md cnm-text-secondary cnm-mb-2">
                            <strong>Root Cause:</strong> ${escHtml(d.data.root_cause)}
                        </div>
                        <div class="cnm-bg-gold-tint cnm-border-l-gold cnm-pad-btn-sm cnm-radius-md cnm-text-gold-strong cnm-fs-md">
                            <strong>Corrective Action:</strong> ${escHtml(d.data.corrective_action)}
                        </div>
                    `;
                    list.insertBefore(card, list.firstChild);
                    bindLedgerButtons();
                    updateLedgerCounters();
                } else {
                    const errMsg = d.error || 'Failed to save mistake entry.';
                    setInlineError('ledger-inline-error', errMsg);
                    showToast('Error: ' + errMsg);
                }
            } catch (err) {
                setInlineError('ledger-inline-error', 'Network error while saving mistake entry.');
                showToast('Network error while saving mistake entry.');
            } finally {
                btn.disabled = false;
            }
        });
    }

    // Toggle ledger status
    function bindLedgerButtons() {
        document.querySelectorAll('.btn-toggle-ledger-status').forEach(btn => {
            btn.onclick = async () => {
                const id = btn.getAttribute('data-id');
                const status = btn.getAttribute('data-status');
                const actionId = generateActionId('act_status_');
                try {
                    const res = await fetch(`${restRoot}/cnm-dashboard/v1/rewire/learning-ledger/status`, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-WP-Nonce': restNonce,
                            'X-Action-ID': actionId,
                            'X-Expected-Revision': String(currentRevision)
                        },
                        body: JSON.stringify({
                            action_id: actionId,
                            expected_revision: currentRevision,
                            entry_id: id,
                            status: status,
                            self_verified: (status === 'reviewed')
                        })
                    });
                    if (res.status === 409) {
                        showConflictBanner('Workspace was modified in another tab or session. Please reload to sync.');
                        return;
                    }
                    const d = await res.json();
                    if (d.success) {
                        if (d.data && d.data.revision) {
                            currentRevision = d.data.revision;
                        }
                        const isRev = (status === 'reviewed');
                        const isGamified = document.documentElement && document.documentElement.getAttribute('data-cnm-mode') === 'gamified';
                        btn.textContent = isRev ? (isGamified ? 'Bug Squashed' : 'Revised') : (isGamified ? 'Squash Bug (+90 XP)' : 'Mark as Revised');
                        btn.className = `cnm-rewire-btn ${isRev ? 'cnm-rewire-btn-ghost' : 'cnm-rewire-btn-secondary'} btn-toggle-ledger-status`;
                        btn.setAttribute('data-status', isRev ? 'pending_review' : 'reviewed');
                        const parentCard = btn.closest('.cnm-rewire-entry-card');
                        if (parentCard) {
                            parentCard.setAttribute('data-ledger-status', isRev ? 'reviewed' : 'pending_review');
                        }
                        updateLedgerCounters();
                        if (isRev && d.data && d.data.xp_event && d.data.xp_event.awarded) {
                            window.dispatchEvent(new CustomEvent('cnm:xp-awarded', {
                                detail: {
                                    xp_awarded: d.data.xp_event.xp_awarded,
                                    label: isGamified ? 'Bug Squashed!' : 'Mistake Revised',
                                    sfx_cue: d.data.xp_event.sfx_cue || 'bug_squash'
                                }
                            }));
                        }
                        showToast(isRev ? (isGamified ? 'Bug squashed and XP credited.' : 'Mistake marked as revised.') : 'Reopened for review.');
                    } else {
                        showToast('Failed to update status: ' + (d.error || 'Server error'));
                    }
                } catch (e) {
                    showToast('Network error while updating status.');
                }
            };
        });
    }
    bindLedgerButtons();

    // Submit Daily Win Entry
    const formWin = document.getElementById('form-win-entry');
    if (formWin) {
        formWin.addEventListener('submit', async (e) => {
            e.preventDefault();
            setInlineError('win-inline-error', '');
            const btn = document.getElementById('btn-submit-win');
            btn.disabled = true;

            const actionId = getPendingActionId('win');
            const payload = {
                action_id: actionId,
                expected_revision: currentRevision,
                date: document.getElementById('win-date').value,
                day: document.getElementById('win-day').value,
                win_effort: document.getElementById('win-effort').value,
                win_discipline: document.getElementById('win-discipline').value,
                win_learning: document.getElementById('win-learning').value,
                proof_persistence: document.getElementById('win-persistence').value
            };

            try {
                const res = await fetch(`${restRoot}/cnm-dashboard/v1/rewire/win-log`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': restNonce,
                        'X-Action-ID': actionId,
                        'X-Expected-Revision': String(currentRevision)
                    },
                    body: JSON.stringify(payload)
                });
                const d = await res.json();
                if (res.status === 409) {
                    clearPendingActionId('win');
                    showConflictBanner('Conflict: Workspace was modified in another tab or session. Please reload.');
                } else if (d.success) {
                    clearPendingActionId('win');
                    if (d.data && d.data.revision) {
                        currentRevision = d.data.revision;
                    }
                    showToast('Daily win recorded.');
                    formWin.reset();
                    ['win-effort', 'win-discipline', 'win-learning', 'win-persistence'].forEach(clearDraft);
                    document.getElementById('win-date').value = lgBoot.todayYmd || todayYmd;
                    document.getElementById('win-day').value = lgBoot.todayDay || '';
                    const list = document.getElementById('win-entries-list');
                    const empty = document.getElementById('empty-win-msg');
                    if (empty) empty.remove();
                    const card = document.createElement('div');
                    card.className = 'cnm-rewire-entry-card';
                    card.setAttribute('data-win-card', '1');
                    card.setAttribute('data-win-date', String((d.data && d.data.date) || ''));
                    card.innerHTML = `
                        <div class="cnm-rewire-entry-header">
                            <span class="cnm-rewire-badge cnm-rewire-badge-win">★ Win</span>
                            <span class="cnm-rewire-entry-date">${escHtml(d.data.day)} · ${escHtml(d.data.date)}</span>
                        </div>
                        <div class="cnm-fs-md cnm-leading-normal cnm-text-secondary">
                            <div><strong>Effort:</strong> ${escHtml(d.data.win_effort)}</div>
                            ${d.data.win_discipline ? `<div><strong>Discipline:</strong> ${escHtml(d.data.win_discipline)}</div>` : ''}
                            ${d.data.win_learning ? `<div><strong>Learning:</strong> ${escHtml(d.data.win_learning)}</div>` : ''}
                            ${d.data.proof_persistence ? `<div class="cnm-u-text-success cnm-u-mt-1"><strong>Persistence:</strong> ${escHtml(d.data.proof_persistence)}</div>` : ''}
                        </div>
                    `;
                    list.insertBefore(card, list.firstChild);
                    const tabCntWin = document.getElementById('tab-count-wins');
                    if (tabCntWin) {
                        const allWinCards = document.querySelectorAll('#win-entries-list .cnm-rewire-entry-card');
                        tabCntWin.textContent = String(allWinCards.length);
                    }
                    document.dispatchEvent(new CustomEvent('cnm-rw-wins-changed', { detail: { added: true } }));
                } else {
                    const errMsg = d.error || 'Failed to save win log.';
                    setInlineError('win-inline-error', errMsg);
                    showToast('Error: ' + errMsg);
                }
            } catch (err) {
                setInlineError('win-inline-error', 'Network error while saving win log.');
                showToast('Network error while saving win log.');
            } finally {
                btn.disabled = false;
            }
        });
    }
})();

/* Wave 2 + 9.9/10 Quick-Log Starters, Spaced Review Presets, Live Filters & Win-Day Counter */
(function () {
    'use strict';
    if (!document.getElementById('cnm-rewire-logs-root')) { return; }

    // 1. Thinking-trap chips (Inner Critic)
    var traps = {
        rank: {
            trigger: 'Thinking about my final rank or result',
            phrase: "If this mock goes badly, my whole rank is finished.",
            reframe: "One paper is one data point, not my final rank. What I control right now is the next question."
        },
        comparison: {
            trigger: "Seeing a friend's score or a topper's post",
            phrase: "Everyone else is ahead of me.",
            reframe: "Their path is not my scoreboard. I compare me-today with me-last-week."
        },
        perfectionism: {
            trigger: 'Right before starting a hard chapter or question',
            phrase: "If I can't do it perfectly, there's no point starting.",
            reframe: "Done imperfectly beats not started. I will give it a rough 10-minute first attempt."
        },
        tilt: {
            trigger: 'Right after seeing a mock test result',
            phrase: "I'm just not good enough for this.",
            reframe: "This score shows me which marks to recover next. I will log three mistakes in my Learning Ledger."
        }
    };
    var fieldMap = { trigger: 'critic-trigger-input', phrase: 'critic-phrase-input', reframe: 'critic-reframe-input' };
    var starters = [];
    Object.keys(traps).forEach(function (k) {
        Object.keys(fieldMap).forEach(function (f) { starters.push(traps[k][f]); });
    });
    var chipWrap = document.getElementById('cnmRwTrapChips');
    var hint = document.getElementById('cnmRwTrapHint');
    if (chipWrap) {
        var chips = Array.prototype.slice.call(chipWrap.querySelectorAll('[data-trap]'));
        chips.forEach(function (chip) {
            chip.addEventListener('click', function () {
                var t = traps[chip.getAttribute('data-trap')];
                if (!t) { return; }
                var filled = 0;
                Object.keys(fieldMap).forEach(function (f) {
                    var el = document.getElementById(fieldMap[f]);
                    if (!el) { return; }
                    var cur = (el.value || '').trim();
                    if (cur === '' || starters.indexOf(cur) !== -1) {
                        el.value = t[f];
                        el.dispatchEvent(new Event('input', { bubbles: true }));
                        filled++;
                    }
                });
                chips.forEach(function (c) {
                    var on = c === chip;
                    c.classList.toggle('is-active', on);
                    c.setAttribute('aria-pressed', on ? 'true' : 'false');
                });
                if (hint) {
                    hint.textContent = filled > 0
                        ? 'Starter added. Rewrite it in your own words before you save.'
                        : 'Your own words are already there, so nothing was replaced.';
                }
                var reframe = document.getElementById(fieldMap.reframe);
                if (reframe) { reframe.focus(); }
            });
        });
        var formCritic = document.getElementById('form-critic-entry');
        if (formCritic) {
            formCritic.addEventListener('reset', function () {
                chips.forEach(function (c) { c.classList.remove('is-active'); c.setAttribute('aria-pressed', 'false'); });
            });
        }
    }

    // 2. Learning Ledger 1-Tap Subject Prefix Chips & Error Starters
    var subjInput = document.getElementById('ledger-subject');
    document.querySelectorAll('[data-ledger-subject-chip]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (!subjInput) return;
            var subj = btn.getAttribute('data-ledger-subject-chip') || '';
            var cur = subjInput.value.trim();
            if (cur === '' || /^(Physics|Chemistry|Mathematics|Biology)\s*·?\s*$/i.test(cur)) {
                subjInput.value = subj + ' · ';
            } else if (!cur.toLowerCase().startsWith(subj.toLowerCase())) {
                subjInput.value = subj + ' · ' + cur.replace(/^(Physics|Chemistry|Mathematics|Biology)\s*·\s*/i, '');
            }
            subjInput.dispatchEvent(new Event('input', { bubbles: true }));
            subjInput.focus();
        });
    });

    var ledgerStarters = {
        A: {
            root: 'Rushed the calculation/sign conversion without writing the intermediate step.',
            fix: 'Re-solve 5 similar problems writing every sign and unit explicitly.'
        },
        B: {
            root: 'Conceptual or formula recall gap on the core chapter principle.',
            fix: 'Review the concept note and solve 4 untimed application questions.'
        },
        C: {
            root: 'Misread the question stem / overlooked a key constraint (NOT / units / graph axis).',
            fix: 'Underline given constraints and target quantity before starting any calculation.'
        },
        D: {
            root: 'Spent too long stuck on one step under time pressure instead of skipping and returning.',
            fix: 'Apply the 90-second move-on rule and practice a timed 15-minute mini-drill.'
        }
    };
    var ledgerStarterValues = [];
    Object.keys(ledgerStarters).forEach(function (k) {
        ledgerStarterValues.push(ledgerStarters[k].root, ledgerStarters[k].fix);
    });
    document.querySelectorAll('[data-ledger-starter]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var code = btn.getAttribute('data-ledger-starter') || 'A';
            var tpl = ledgerStarters[code];
            if (!tpl) return;
            var typeSel = document.getElementById('ledger-error-type');
            var rootEl = document.getElementById('ledger-root-cause');
            var fixEl = document.getElementById('ledger-corrective-action');
            if (typeSel) {
                typeSel.value = code;
                typeSel.dispatchEvent(new Event('change', { bubbles: true }));
            }
            if (rootEl && (rootEl.value.trim() === '' || ledgerStarterValues.indexOf(rootEl.value.trim()) !== -1)) {
                rootEl.value = tpl.root;
                rootEl.dispatchEvent(new Event('input', { bubbles: true }));
            }
            if (fixEl && (fixEl.value.trim() === '' || ledgerStarterValues.indexOf(fixEl.value.trim()) !== -1)) {
                fixEl.value = tpl.fix;
                fixEl.dispatchEvent(new Event('input', { bubbles: true }));
            }
        });
    });

    // Spaced Review Date Presets (+1d, +3d, +7d)
    document.querySelectorAll('[data-review-offset]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var days = parseInt(btn.getAttribute('data-review-offset') || '3', 10);
            var revInput = document.getElementById('ledger-review-date');
            if (!revInput) return;
            var d = new Date();
            d.setDate(d.getDate() + days);
            var yyyy = d.getFullYear();
            var mm = String(d.getMonth() + 1).padStart(2, '0');
            var dd = String(d.getDate()).padStart(2, '0');
            revInput.value = yyyy + '-' + mm + '-' + dd;
            revInput.dispatchEvent(new Event('change', { bubbles: true }));
            document.querySelectorAll('[data-review-offset]').forEach(function (b) {
                b.classList.toggle('is-active', b === btn);
            });
        });
    });

    // 3. Daily Win 1-Tap Starters
    document.querySelectorAll('[data-win-starter]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var text = btn.getAttribute('data-win-starter') || '';
            var effortEl = document.getElementById('win-effort');
            if (effortEl) {
                effortEl.value = text;
                effortEl.dispatchEvent(new Event('input', { bubbles: true }));
                effortEl.focus();
            }
        });
    });

    // 4. Live Filtering on Learning Ledger, Critic Feed & Daily Wins
    var activeLedgerFilter = 'all';
    var ledgerSearchInput = document.getElementById('ledger-search-input');
    var rootEl = document.getElementById('cnm-rewire-logs-root');
    var todayStr = rootEl ? (rootEl.getAttribute('data-today-ymd') || '') : '';

    function filterLedgerCards() {
        var q = (ledgerSearchInput ? ledgerSearchInput.value : '').trim().toLowerCase();
        document.querySelectorAll('#ledger-entries-list .cnm-rewire-entry-card').forEach(function (card) {
            var st = card.getAttribute('data-ledger-status') || 'pending_review';
            var errType = card.getAttribute('data-error-type') || 'a';
            var rDate = card.getAttribute('data-review-date') || '';
            var show = true;
            if (activeLedgerFilter === 'pending') show = (st !== 'reviewed');
            else if (activeLedgerFilter === 'reviewed') show = (st === 'reviewed');
            else if (activeLedgerFilter === 'due') show = (st !== 'reviewed' && (!rDate || !todayStr || rDate <= todayStr));
            else if (activeLedgerFilter.indexOf('type-') === 0) show = ('type-' + errType === activeLedgerFilter);
            if (show && q !== '') {
                show = (card.textContent || '').toLowerCase().indexOf(q) !== -1;
            }
            card.style.display = show ? '' : 'none';
        });
    }

    document.querySelectorAll('[data-ledger-filter]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            activeLedgerFilter = btn.getAttribute('data-ledger-filter') || 'all';
            document.querySelectorAll('[data-ledger-filter]').forEach(function (b) {
                b.classList.toggle('is-active', b === btn);
            });
            filterLedgerCards();
        });
    });
    if (ledgerSearchInput) {
        ledgerSearchInput.addEventListener('input', filterLedgerCards);
    }

    var criticSearchInput = document.getElementById('critic-search-input');
    if (criticSearchInput) {
        criticSearchInput.addEventListener('input', function () {
            var q = criticSearchInput.value.trim().toLowerCase();
            document.querySelectorAll('#critic-entries-list .cnm-rewire-entry-card').forEach(function (card) {
                card.style.display = (q === '' || (card.textContent || '').toLowerCase().indexOf(q) !== -1) ? '' : 'none';
            });
        });
    }

    var winSearchInput = document.getElementById('win-search-input');
    if (winSearchInput) {
        winSearchInput.addEventListener('input', function () {
            var q = winSearchInput.value.trim().toLowerCase();
            document.querySelectorAll('#win-entries-list .cnm-rewire-entry-card').forEach(function (card) {
                card.style.display = (q === '' || (card.textContent || '').toLowerCase().indexOf(q) !== -1) ? '' : 'none';
            });
        });
    }

    // 5. Win-day evidence counter
    var daysEl = document.getElementById('cnmRwWinDays');
    var weekEl = document.getElementById('cnmRwWinWeek');
    var monthEl = document.getElementById('cnmRwWinMonth');
    var noteEl = document.getElementById('cnmRwWinNote');
    var box = document.getElementById('cnmRwWinEvidence');

    function toUtcDay(str) {
        var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(str || ''));
        return m ? Date.UTC(+m[1], +m[2] - 1, +m[3]) / 86400000 : null;
    }
    function compute() {
        var list = document.getElementById('win-entries-list');
        if (!list) { return { days: 0, week: 0, month: 0 }; }
        var seen = {};
        list.querySelectorAll('[data-win-date]').forEach(function (el) {
            var day = toUtcDay(el.getAttribute('data-win-date'));
            if (day !== null) { seen[day] = true; }
        });
        var days = Object.keys(seen).map(Number);
        var now = new Date();
        var today = Date.UTC(now.getFullYear(), now.getMonth(), now.getDate()) / 86400000;
        var week = days.filter(function (d) { return d <= today && d > today - 7; }).length;
        var month = days.filter(function (d) { return d <= today && d > today - 30; }).length;
        return { days: days.length, week: week, month: month };
    }
    function paint(celebrate) {
        var s = compute();
        if (daysEl) { daysEl.textContent = String(s.days); }
        if (weekEl) { weekEl.textContent = String(s.week); }
        if (monthEl) { monthEl.textContent = String(s.month); }
        if (noteEl) {
            noteEl.textContent = celebrate
                ? 'Win logged. That is one more piece of real evidence in your journal.'
                : (s.days === 0
                    ? 'Log your first win today. Small wins count.'
                    : 'Every logged day stays in your evidence journal. A gap never erases it.');
        }
        if (celebrate && box) {
            box.classList.remove('is-celebrating');
            void box.offsetWidth;
            box.classList.add('is-celebrating');
        }
    }
    document.addEventListener('cnm-rw-wins-changed', function () { paint(true); });
    paint(false);
})();

(function() {
    'use strict';
    const bootEl = document.getElementById('cnmRewireContractsBoot');
    if (!bootEl) { return; }
    const ctBoot = (function(){var el=document.getElementById('cnmRewireContractsBoot');if(!el||!el.textContent)return{};try{return JSON.parse(el.textContent)||{};}catch(e){return{};}})();
    const C = window.CNMRewire7;

    // Tabs + Summary Pod navigation + Roving Arrow Key Support
    const tabs = Array.prototype.slice.call(document.querySelectorAll('.cnm-rewire-tab-btn[role="tab"]'));
    const sections = document.querySelectorAll('.cnm-rewire-section');
    const summaryPods = document.querySelectorAll('.cnm-rw-summary-pod[data-jump-tab]');

    function activateTab(btn, focusTab) {
        if (!btn) return;
        tabs.forEach(function(b) {
            const isTarget = (b === btn);
            b.classList.toggle('active', isTarget);
            b.setAttribute('aria-selected', isTarget ? 'true' : 'false');
            b.setAttribute('tabindex', isTarget ? '0' : '-1');
        });
        sections.forEach(function(s) { s.style.display = 'none'; });
        const targetId = btn.getAttribute('aria-controls');
        const targetSection = targetId ? document.getElementById(targetId) : null;
        if (targetSection) { targetSection.style.display = 'block'; }
        summaryPods.forEach(function(pod) {
            pod.classList.toggle('is-active', pod.getAttribute('data-jump-tab') === btn.id);
        });
        if (focusTab) { btn.focus(); }
    }

    tabs.forEach(function(btn, idx) {
        btn.addEventListener('click', function() {
            activateTab(btn, false);
        });
        btn.addEventListener('keydown', function(e) {
            let nextIdx = -1;
            if (e.key === 'ArrowRight') { nextIdx = (idx + 1) % tabs.length; }
            else if (e.key === 'ArrowLeft') { nextIdx = (idx - 1 + tabs.length) % tabs.length; }
            else if (e.key === 'Home') { nextIdx = 0; }
            else if (e.key === 'End') { nextIdx = tabs.length - 1; }
            if (nextIdx !== -1) {
                e.preventDefault();
                activateTab(tabs[nextIdx], true);
            }
        });
    });

    summaryPods.forEach(function(pod) {
        pod.addEventListener('click', function() {
            const tabEl = document.getElementById(pod.getAttribute('data-jump-tab'));
            if (tabEl) { activateTab(tabEl, false); }
        });
    });

    // Drafts
    C.bindDraft('circle-reflection', 'circle');
    C.bindDraft('bug-pattern', 'bug');
    C.bindDraft('bug-trigger', 'bug');
    C.bindDraft('bug-workaround', 'bug');
    C.bindDraft('share-note', 'share');

    const bucketLabels = ctBoot.bucketLabels || {};
    const sectionLabelsMap = ctBoot.sectionLabels || {};

    // ---- Circle of Control ----
    const list = document.getElementById('rw7-worry-list');
    const dirtyBadge = document.getElementById('cnmRwCircleDirtyBadge');
    const worryHeader = document.getElementById('cnmRwWorryHeader');
    const emptyWorries = document.getElementById('rw7-empty-worries');

    function setCircleDirty(isDirty) {
        if (dirtyBadge) {
            dirtyBadge.style.display = isDirty ? 'inline-flex' : 'none';
        }
    }

    function syncWorryListChrome() {
        const count = list ? list.querySelectorAll('.cnm-rw7-worry-row').length : 0;
        if (worryHeader) { worryHeader.style.display = count > 0 ? '' : 'none'; }
        if (emptyWorries) { emptyWorries.style.display = count === 0 ? '' : 'none'; }
    }

    function bindRow(row) {
        row.querySelectorAll('input, select').forEach(function(el) {
            el.addEventListener('input', function() { C.clearPending('circle'); setCircleDirty(true); });
            el.addEventListener('change', function() { C.clearPending('circle'); setCircleDirty(true); });
        });
        const rm = row.querySelector('.rw7-w-remove');
        if (rm) {
            rm.addEventListener('click', function() {
                row.remove();
                C.clearPending('circle');
                setCircleDirty(true);
                syncWorryListChrome();
                document.dispatchEvent(new CustomEvent('cnm-rw7-circle-changed'));
            });
        }
    }

    function buildRow(prefillText, prefillBucket, prefillStep) {
        const row = document.createElement('div');
        row.className = 'cnm-rw7-worry-row';

        const text = document.createElement('input');
        text.type = 'text';
        text.className = 'cnm-rewire-input rw7-w-text';
        text.maxLength = 300;
        text.placeholder = 'e.g. Mock score dropped in Organic Chemistry';
        text.setAttribute('aria-label', 'Worry');
        if (prefillText) { text.value = prefillText; }

        const sel = document.createElement('select');
        sel.className = 'cnm-rewire-select rw7-w-bucket';
        sel.setAttribute('aria-label', 'Which circle');
        Object.keys(bucketLabels).forEach(function(k) {
            const o = document.createElement('option');
            o.value = k;
            o.textContent = bucketLabels[k];
            if (prefillBucket && prefillBucket === k) { o.selected = true; }
            sel.appendChild(o);
        });

        const step = document.createElement('input');
        step.type = 'text';
        step.className = 'cnm-rewire-input rw7-w-step';
        step.maxLength = 300;
        step.placeholder = 'One small next step';
        step.setAttribute('aria-label', 'One small next step');
        if (prefillStep) { step.value = prefillStep; }

        const rm = document.createElement('button');
        rm.type = 'button';
        rm.className = 'cnm-rewire-btn cnm-rewire-btn-ghost rw7-w-remove';
        rm.textContent = 'Remove';
        rm.setAttribute('aria-label', 'Remove this worry');

        row.appendChild(text);
        row.appendChild(sel);
        row.appendChild(step);
        row.appendChild(rm);
        bindRow(row);
        return row;
    }

    list.querySelectorAll('.cnm-rw7-worry-row').forEach(bindRow);

    // Check if a controllable note was promoted from Bio-Reset Routine
    try {
        const promotedNote = sessionStorage.getItem('cnm_rw7_promoted_control_note');
        if (promotedNote && promotedNote.trim() !== '') {
            sessionStorage.removeItem('cnm_rw7_promoted_control_note');
            const pRow = buildRow(promotedNote.trim(), 'control', '');
            list.appendChild(pRow);
            setCircleDirty(true);
            syncWorryListChrome();
        }
    } catch (e) {}

    document.getElementById('btn-add-worry').addEventListener('click', function() {
        const row = buildRow();
        list.appendChild(row);
        syncWorryListChrome();
        row.querySelector('.rw7-w-text').focus();
        C.clearPending('circle');
        setCircleDirty(true);
    });

    const reflEl = document.getElementById('circle-reflection');
    if (reflEl) {
        reflEl.addEventListener('input', function() { setCircleDirty(true); });
    }

    document.getElementById('btn-save-circle').addEventListener('click', async function() {
        const btn = this;
        btn.disabled = true;
        const worries = [];
        list.querySelectorAll('.cnm-rw7-worry-row').forEach(function(row) {
            const text = row.querySelector('.rw7-w-text').value.trim();
            if (text !== '') {
                worries.push({
                    text: text,
                    bucket: row.querySelector('.rw7-w-bucket').value,
                    next_step: row.querySelector('.rw7-w-step').value.trim()
                });
            }
        });
        const r = await C.post('circle-of-control', 'circle', {
            worries: worries,
            reflection: document.getElementById('circle-reflection').value
        });
        if (r.ok) {
            C.clearDraft('circle-reflection');
            setCircleDirty(false);
            C.toast('Worksheet saved.');
        } else if (r.status !== 409) {
            C.toast('Could not save: ' + r.error);
        }
        btn.disabled = false;
    });

    // ---- Bugs ----
    const bugList = document.getElementById('rw7-bug-list');
    const statusLabels = ctBoot.statusLabels || {};
    let activeBugFilter = 'all';

    function applyBugFilter() {
        if (!bugList) return;
        bugList.querySelectorAll('.rw7-bug').forEach(function(card) {
            const st = card.getAttribute('data-bug-status') || 'open';
            const show = (activeBugFilter === 'all' || st === activeBugFilter);
            card.style.display = show ? '' : 'none';
        });
    }

    document.querySelectorAll('.cnm-rw-bug-filter').forEach(function(fBtn) {
        fBtn.addEventListener('click', function() {
            activeBugFilter = fBtn.getAttribute('data-filter-status') || 'all';
            document.querySelectorAll('.cnm-rw-bug-filter').forEach(function(b) {
                const match = (b === fBtn);
                b.classList.toggle('is-active', match);
                b.setAttribute('aria-pressed', match ? 'true' : 'false');
            });
            applyBugFilter();
        });
    });

    // Quick-fill preset chips
    document.querySelectorAll('.cnm-rw-bug-preset').forEach(function(chip) {
        chip.addEventListener('click', function() {
            const pEl = document.getElementById('bug-pattern');
            const tEl = document.getElementById('bug-trigger');
            const wEl = document.getElementById('bug-workaround');
            if (pEl) { pEl.value = chip.getAttribute('data-pattern') || ''; pEl.dispatchEvent(new Event('input', { bubbles: true })); }
            if (tEl) { tEl.value = chip.getAttribute('data-trigger') || ''; tEl.dispatchEvent(new Event('input', { bubbles: true })); }
            if (wEl) { wEl.value = chip.getAttribute('data-workaround') || ''; wEl.dispatchEvent(new Event('input', { bubbles: true })); }
            if (pEl) { pEl.focus(); }
        });
    });

    // Wave 2: 1-Tap Study Contract Starter Chips (Circle of Control & Study Bugs)
    document.querySelectorAll('.cnm-contract-chip').forEach(function(chip) {
        chip.addEventListener('click', function() {
            var tab = chip.getAttribute('data-target-tab');
            if (tab === 'circle') {
                var worry = chip.getAttribute('data-worry') || '';
                var bucket = chip.getAttribute('data-bucket') || 'control';
                var step = chip.getAttribute('data-step') || '';
                var row = buildRow(worry, bucket, step);
                list.appendChild(row);
                syncWorryListChrome();
                setCircleDirty(true);
                var stepInput = row.querySelector('.rw7-w-step');
                if (stepInput) { stepInput.focus(); }
            } else if (tab === 'bugs') {
                var pattern = chip.getAttribute('data-pattern') || '';
                var trigger = chip.getAttribute('data-trigger') || '';
                var workaround = chip.getAttribute('data-workaround') || '';
                var pEl = document.getElementById('bug-pattern');
                var tEl = document.getElementById('bug-trigger');
                var wEl = document.getElementById('bug-workaround');
                if (pEl) { pEl.value = pattern; pEl.dispatchEvent(new Event('input', { bubbles: true })); }
                if (tEl) { tEl.value = trigger; tEl.dispatchEvent(new Event('input', { bubbles: true })); }
                if (wEl) { wEl.value = workaround; wEl.dispatchEvent(new Event('input', { bubbles: true })); }
                if (wEl) { wEl.focus(); }
            }
        });
    });

    function bindBugButtons(scope) {
        scope.querySelectorAll('.rw7-bug-set').forEach(function(btn) {
            btn.addEventListener('click', async function() {
                const card = btn.closest('.rw7-bug');
                btn.disabled = true;
                const r = await C.post('study-bugs/status', 'bugstatus', {
                    bug_id: card.getAttribute('data-bug-id'),
                    status: btn.getAttribute('data-status')
                }, { freshAction: true });
                if (r.ok) {
                    const newStatus = btn.getAttribute('data-status') || 'open';
                    card.querySelector('.rw7-bug-status').textContent = statusLabels[newStatus] || '';
                    card.setAttribute('data-bug-status', newStatus);
                    card.querySelectorAll('.rw7-bug-set').forEach(function(b) {
                        const isMatch = b.getAttribute('data-status') === newStatus;
                        b.classList.toggle('is-active', isMatch);
                        b.setAttribute('aria-pressed', isMatch ? 'true' : 'false');
                    });
                    applyBugFilter();
                    document.dispatchEvent(new CustomEvent('cnm-rw7-bugs-changed'));
                    C.toast('Status updated.');
                } else if (r.status !== 409) { C.toast('Could not update: ' + r.error); }
                btn.disabled = false;
            });
        });
    }
    bindBugButtons(bugList);

    function addLine(card, label, value) {
        if (!value) { return; }
        const d = document.createElement('div');
        d.className = 'cnm-rw7-wrap';
        const s = document.createElement('strong');
        s.textContent = label + ' ';
        d.appendChild(s);
        d.appendChild(document.createTextNode(value));
        card.appendChild(d);
    }

    document.getElementById('form-bug').addEventListener('submit', async function(e) {
        e.preventDefault();
        const btn = document.getElementById('btn-add-bug');
        const pattern = document.getElementById('bug-pattern').value.trim();
        if (pattern === '') { C.toast('Describe the pattern first.'); return; }
        btn.disabled = true;
        const r = await C.post('study-bugs', 'bug', {
            pattern: pattern,
            trigger: document.getElementById('bug-trigger').value,
            workaround: document.getElementById('bug-workaround').value
        });
        if (r.ok && r.data && r.data.bug) {
            const b = r.data.bug;
            ['bug-pattern', 'bug-trigger', 'bug-workaround'].forEach(function(id) {
                document.getElementById(id).value = '';
                C.clearDraft(id);
            });
            const empty = document.getElementById('rw7-empty-bugs');
            if (empty) { empty.remove(); }

            const curStatus = (b.status && statusLabels[b.status]) ? b.status : 'open';
            const card = document.createElement('div');
            card.className = 'cnm-rewire-entry-card rw7-bug';
            card.setAttribute('data-bug-id', b.bug_id);
            card.setAttribute('data-bug-status', curStatus);

            const head = document.createElement('div');
            head.className = 'cnm-rewire-entry-header';
            const strong = document.createElement('strong');
            strong.className = 'cnm-rw7-wrap';
            strong.textContent = b.pattern;
            const badge = document.createElement('span');
            badge.className = 'cnm-rewire-badge rw7-bug-status';
            badge.textContent = statusLabels[curStatus] || statusLabels.open;
            head.appendChild(strong);
            head.appendChild(badge);
            card.appendChild(head);
            addLine(card, 'Trigger:', b.trigger);
            addLine(card, 'Workaround:', b.workaround);

            const actions = document.createElement('div');
            actions.className = 'cnm-rw7-actions';
            Object.keys(statusLabels).forEach(function(k) {
                const isAct = (k === curStatus);
                const sb = document.createElement('button');
                sb.type = 'button';
                sb.className = 'cnm-rewire-btn cnm-rewire-btn-ghost rw7-bug-set' + (isAct ? ' is-active' : '');
                sb.setAttribute('data-status', k);
                sb.setAttribute('aria-pressed', isAct ? 'true' : 'false');
                sb.textContent = statusLabels[k];
                actions.appendChild(sb);
            });
            card.appendChild(actions);
            bugList.insertBefore(card, bugList.firstChild);
            bindBugButtons(card);
            applyBugFilter();
            document.dispatchEvent(new CustomEvent('cnm-rw7-bugs-changed'));
            C.toast('Pattern added.');
        } else if (r.status !== 409) { C.toast('Could not add: ' + r.error); }
        btn.disabled = false;
    });

    // ---- Share & Accessible Modals ----
    document.querySelectorAll('.rw7-share-section').forEach(function(cb) {
        cb.addEventListener('change', function() { C.clearPending('share'); });
    });

    const shareBtn = document.getElementById('btn-share-snapshot');
    const shareModal = document.getElementById('cnmSharePreviewModal');
    const previewSections = document.getElementById('cnmSharePreviewSections');
    const confirmShareBtn = document.getElementById('btnConfirmShareSnapshot');
    const cancelShareBtn = document.getElementById('btnCancelSharePreview');

    const revokeModal = document.getElementById('cnmRevokeConfirmModal');
    const confirmRevokeBtn = document.getElementById('btnConfirmRevoke');
    const cancelRevokeBtn = document.getElementById('btnCancelRevoke');
    const shareList = document.getElementById('rw7-share-list');
    let pendingRevokeUid = null;
    let pendingRevokeCard = null;
    let pendingRevokeBtn = null;
    let lastModalTrigger = null;

    function closeShareModal() {
        if (shareModal) { shareModal.style.display = 'none'; }
        if (lastModalTrigger && typeof lastModalTrigger.focus === 'function') {
            lastModalTrigger.focus();
            lastModalTrigger = null;
        }
    }

    function closeRevokeModal() {
        if (revokeModal) { revokeModal.style.display = 'none'; }
        pendingRevokeUid = null;
        if (lastModalTrigger && typeof lastModalTrigger.focus === 'function') {
            lastModalTrigger.focus();
            lastModalTrigger = null;
        }
    }

    function updateShareSummaryPod() {
        const podVal = document.getElementById('cnmRwPodShareVal');
        if (!podVal || !shareList) return;
        let activeCount = 0;
        shareList.querySelectorAll('.rw7-share').forEach(function(card) {
            const stEl = card.querySelector('.rw7-share-status');
            if (stEl && stEl.textContent.trim() === 'Shared') { activeCount++; }
        });
        podVal.setAttribute('data-active-shares', String(activeCount));
        podVal.textContent = activeCount > 0 ? (activeCount + ' active shared') : 'Private (0 shared)';
    }

    function bindRevokeBtn(btn) {
        btn.addEventListener('click', function() {
            const card = btn.closest('.rw7-share');
            pendingRevokeUid = card.getAttribute('data-snapshot-uid');
            pendingRevokeCard = card;
            pendingRevokeBtn = btn;
            lastModalTrigger = btn;
            if (revokeModal) {
                revokeModal.style.display = 'flex';
                if (confirmRevokeBtn) { confirmRevokeBtn.focus(); }
            }
        });
    }

    document.querySelectorAll('.rw7-share-revoke').forEach(bindRevokeBtn);

    if (shareBtn && shareModal) {
        shareBtn.addEventListener('click', function() {
            const picked = [];
            const pickedLabels = [];
            document.querySelectorAll('.rw7-share-section:checked').forEach(function(cb) {
                picked.push(cb.value);
                const lbl = cb.closest('label') ? cb.closest('label').querySelector('span').textContent.trim() : cb.value;
                pickedLabels.push(lbl);
            });
            if (picked.length === 0) { C.toast('Tick at least one section to share.'); return; }
            if (previewSections) {
                previewSections.textContent = '';
                const strong = document.createElement('strong');
                strong.textContent = 'Selected Sections (' + picked.length + '):';
                previewSections.appendChild(strong);
                const ul = document.createElement('ul');
                ul.style.cssText = 'margin:6px 0 0 16px; padding:0;';
                pickedLabels.forEach(function(l) {
                    const li = document.createElement('li');
                    li.textContent = l;
                    ul.appendChild(li);
                });
                previewSections.appendChild(ul);
            }
            lastModalTrigger = shareBtn;
            shareModal.style.display = 'flex';
            if (confirmShareBtn) { confirmShareBtn.focus(); }
        });

        if (cancelShareBtn) {
            cancelShareBtn.addEventListener('click', closeShareModal);
        }

        if (confirmShareBtn) {
            confirmShareBtn.addEventListener('click', async function() {
                const picked = [];
                document.querySelectorAll('.rw7-share-section:checked').forEach(function(cb) { picked.push(cb.value); });
                confirmShareBtn.disabled = true;
                const r = await C.post('mentor-share', 'share', {
                    sections: picked,
                    student_note: document.getElementById('share-note').value
                });
                if (r.ok) {
                    C.clearDraft('share-note');
                    const noteEl = document.getElementById('share-note');
                    if (noteEl) { noteEl.value = ''; }
                    // Immediately insert the shared snapshot card in-DOM so state is instant
                    if (shareList && r.data && (r.data.snapshot_uid || (r.data.snapshot && r.data.snapshot.snapshot_uid))) {
                        const snapUid = r.data.snapshot_uid || (r.data.snapshot && r.data.snapshot.snapshot_uid) || '';
                        const snapVer = r.data.share_version || (r.data.snapshot && r.data.snapshot.share_version) || 1;
                        const snapAt = r.data.shared_at || (r.data.snapshot && r.data.snapshot.shared_at) || 'Just now';
                        const emptyShares = document.getElementById('rw7-empty-shares');
                        if (emptyShares) { emptyShares.remove(); }
                        const sCard = document.createElement('div');
                        sCard.className = 'cnm-rewire-entry-card rw7-share';
                        sCard.setAttribute('data-snapshot-uid', snapUid);
                        const sHead = document.createElement('div');
                        sHead.className = 'cnm-rewire-entry-header';
                        const sStrong = document.createElement('strong');
                        sStrong.textContent = 'Snapshot v' + snapVer;
                        const sBadge = document.createElement('span');
                        sBadge.className = 'cnm-rewire-badge rw7-share-status';
                        sBadge.textContent = 'Shared';
                        sHead.appendChild(sStrong);
                        sHead.appendChild(sBadge);
                        sCard.appendChild(sHead);
                        const sSecs = document.createElement('div');
                        sSecs.className = 'cnm-rw7-wrap';
                        const secKeys = Array.isArray(r.data.sections) ? r.data.sections : picked;
                        const secNames = secKeys.map(function(k) { return sectionLabelsMap[k] || k; });
                        sSecs.textContent = secNames.join(', ');
                        sCard.appendChild(sSecs);
                        const sDate = document.createElement('div');
                        sDate.className = 'cnm-rewire-entry-date';
                        sDate.textContent = snapAt;
                        sCard.appendChild(sDate);
                        const sActions = document.createElement('div');
                        sActions.className = 'cnm-rw7-actions';
                        const revBtn = document.createElement('button');
                        revBtn.type = 'button';
                        revBtn.className = 'cnm-rewire-btn cnm-rewire-btn-secondary rw7-share-revoke';
                        revBtn.textContent = 'Stop sharing';
                        sActions.appendChild(revBtn);
                        sCard.appendChild(sActions);
                        shareList.insertBefore(sCard, shareList.firstChild);
                        bindRevokeBtn(revBtn);
                        updateShareSummaryPod();
                    }
                    document.querySelectorAll('.rw7-share-section:checked').forEach(function(cb) { cb.checked = false; });
                    closeShareModal();
                    C.toast('Snapshot shared with your mentor.');
                } else if (r.status !== 409) {
                    C.toast('Could not share: ' + r.error);
                }
                confirmShareBtn.disabled = false;
            });
        }
    }

    if (cancelRevokeBtn && revokeModal) {
        cancelRevokeBtn.addEventListener('click', closeRevokeModal);
    }

    if (confirmRevokeBtn && revokeModal) {
        confirmRevokeBtn.addEventListener('click', async function() {
            if (!pendingRevokeUid) return;
            confirmRevokeBtn.disabled = true;
            const r = await C.post('mentor-share/revoke', 'revoke', { snapshot_uid: pendingRevokeUid }, { freshAction: true });
            if (r.ok) {
                if (pendingRevokeCard) {
                    pendingRevokeCard.querySelector('.rw7-share-status').textContent = 'Sharing stopped';
                }
                if (pendingRevokeBtn) {
                    pendingRevokeBtn.remove();
                }
                updateShareSummaryPod();
                closeRevokeModal();
                C.toast('Sharing stopped. Your mentor can no longer see this snapshot.');
            } else {
                if (r.status !== 409) { C.toast('Could not stop sharing: ' + r.error); }
            }
            confirmRevokeBtn.disabled = false;
            pendingRevokeUid = null;
        });
    }

    // Escape & Focus Trap inside active modal
    document.addEventListener('keydown', function(e) {
        const activeModal = (shareModal && shareModal.style.display === 'flex') ? shareModal
            : ((revokeModal && revokeModal.style.display === 'flex') ? revokeModal : null);
        if (!activeModal) return;
        if (e.key === 'Escape') {
            if (activeModal === shareModal) { closeShareModal(); }
            else { closeRevokeModal(); }
            return;
        }
        if (e.key === 'Tab') {
            const focusables = activeModal.querySelectorAll('button:not([disabled]), [href], input, select, textarea, [tabindex]:not([tabindex="-1"])');
            if (focusables.length > 0) {
                const first = focusables[0];
                const last = focusables[focusables.length - 1];
                if (e.shiftKey && document.activeElement === first) {
                    e.preventDefault();
                    last.focus();
                } else if (!e.shiftKey && document.activeElement === last) {
                    e.preventDefault();
                    first.focus();
                }
            }
        }
    });
})();

/* Wave 2: Circle-of-Control split + Study-Bug squash meter + Top 3-Pod Summary Strip. Event-driven only. */
(function () {
    'use strict';
    if (!document.getElementById('cnmRewireContractsBoot')) { return; }
    var list = document.getElementById('rw7-worry-list');
    var addBtn = document.getElementById('btn-add-worry');
    var bugList = document.getElementById('rw7-bug-list');

    function setText(id, v) {
        var el = document.getElementById(id);
        if (el && el.textContent !== String(v)) { el.textContent = String(v); }
    }
    function setWidth(id, pct) {
        var el = document.getElementById(id);
        if (el) { el.style.width = Math.max(0, Math.min(100, pct)) + '%'; }
    }

    function paintCircle() {
        if (!list) { return; }
        var control = 0, influence = 0, outside = 0, steps = 0;
        list.querySelectorAll('.cnm-rw7-worry-row').forEach(function (row) {
            var text = row.querySelector('.rw7-w-text');
            if (!text || text.value.trim() === '') { return; }
            var bucket = (row.querySelector('.rw7-w-bucket') || {}).value || 'control';
            if (bucket === 'outside') { outside++; } else if (bucket === 'influence') { influence++; } else { control++; }
            var step = row.querySelector('.rw7-w-step');
            if (step && step.value.trim() !== '') { steps++; }
        });
        var inside = control + influence;
        var total = inside + outside;
        var pct = total > 0 ? Math.round((inside / total) * 100) : 0;
        setText('cnmRwCocInside', inside);
        setText('cnmRwCocOutside', outside);
        setText('cnmRwCocInsideDetail', control + ' control · ' + influence + ' influence');
        setText('cnmRwCocStepDetail', steps + ' small next step' + (steps === 1 ? '' : 's') + ' written');
        setWidth('cnmRwCocBarIn', pct);
        var bar = document.getElementById('cnmRwCocBar');
        if (bar) { bar.setAttribute('aria-label', pct + '% of your worries are inside your control or influence'); }
        setText('cnmRwCocNote', total === 0
            ? 'Add a worry below to see your split.'
            : (outside > 0
                ? pct + '% is yours to act on. For the ' + outside + ' outside item' + (outside === 1 ? '' : 's') + ', notice it and let it go for now.'
                : 'Everything listed is yours to act on. Pick the smallest next step first.'));

        // Sync Top Summary Pod 1
        setText('cnmRwPodCircleVal', inside + ' actionable');
        setText('cnmRwPodCircleSub', steps + ' next step' + (steps === 1 ? '' : 's') + ' ready · ' + outside + ' outside noise');
    }

    function paintBugs() {
        if (!bugList) { return; }
        var counts = { open: 0, watching: 0, resolved: 0 };
        bugList.querySelectorAll('.rw7-bug').forEach(function (card) {
            var s = card.getAttribute('data-bug-status') || 'open';
            if (!Object.prototype.hasOwnProperty.call(counts, s)) { s = 'open'; }
            counts[s]++;
        });
        var total = counts.open + counts.watching + counts.resolved;
        var rPct = total > 0 ? Math.round((counts.resolved / total) * 100) : 0;
        var wPct = total > 0 ? Math.round((counts.watching / total) * 100) : 0;
        setText('cnmRwSquashPct', rPct + '%');
        setText('cnmRwSquashResolved', counts.resolved);
        setText('cnmRwSquashWatching', counts.watching);
        setText('cnmRwSquashOpen', counts.open);
        setWidth('cnmRwSquashResolvedBar', rPct);
        setWidth('cnmRwSquashWatchingBar', Math.min(wPct, 100 - rPct));
        setText('cnmRwSquashNote', total === 0
            ? 'Track a pattern to start your squash rate.'
            : (counts.resolved > 0
                ? counts.resolved + ' of ' + total + ' patterns squashed. Each one is a workaround that worked.'
                : 'Patterns tracked: ' + total + '. Try one workaround this week and mark it Watching.'));

        // Sync Tab Counter & Top Summary Pod 2
        setText('cnmRwTabBugsCount', total);
        setText('cnmRwPodBugsVal', counts.open + ' open');
        setText('cnmRwPodBugsSub', counts.watching + ' watching · ' + counts.resolved + ' resolved');
    }

    if (list) {
        list.addEventListener('input', paintCircle);
        list.addEventListener('change', paintCircle);
        list.addEventListener('click', function (e) {
            if (e.target && e.target.closest && e.target.closest('.rw7-w-remove')) { setTimeout(paintCircle, 0); }
        });
    }
    if (addBtn) { addBtn.addEventListener('click', function () { setTimeout(paintCircle, 0); }); }
    document.addEventListener('cnm-rw7-circle-changed', paintCircle);
    document.addEventListener('cnm-rw7-bugs-changed', paintBugs);

    paintCircle();
    paintBugs();
})();

(function() {
    'use strict';
    const C = window.CNMRewire7;
    const rootEl = document.getElementById('cnm-rewire-reset-root');
    if (!rootEl) { return; }
    const rsBoot = (function(){var el=document.getElementById('cnmRewireResetBoot');if(!el||!el.textContent)return{};try{return JSON.parse(el.textContent)||{};}catch(e){return{};}})();
    let sessionId = rootEl.getAttribute('data-session-id') || '';
    const stepEls = Array.prototype.slice.call(document.querySelectorAll('#rw7-reset-steps .cnm-rw7-step'));
    const statusEl = document.getElementById('rw7-reset-status');
    const startBtn = document.getElementById('btn-reset-start');
    const progressPill = document.getElementById('rw7-steps-progress-pill');
    const noteEl = document.getElementById('reset-note');
    const noteCounter = document.getElementById('reset-note-counter');
    const recentList = document.getElementById('rw7-recent-resets-list');
    let state = rsBoot.status || 'idle';

    C.bindDraft('reset-note', 'reset');

    function paintNoteCounter() {
        if (!noteEl || !noteCounter) { return; }
        noteCounter.textContent = String((noteEl.value || '').length) + ' / 500';
    }
    if (noteEl) {
        noteEl.addEventListener('input', paintNoteCounter);
        paintNoteCounter();
    }

    function completedIds() {
        return stepEls.filter(function(li) { return li.querySelector('.rw7-step-done').checked; })
            .map(function(li) { return li.getAttribute('data-step-id'); });
    }

    function currentStepId() {
        const done = completedIds();
        const next = stepEls.find(function(li) { return done.indexOf(li.getAttribute('data-step-id')) === -1; });
        return next ? next.getAttribute('data-step-id') : stepEls[stepEls.length - 1].getAttribute('data-step-id');
    }

    function paint() {
        const cur = currentStepId();
        const doneCount = completedIds().length;
        stepEls.forEach(function(li) {
            const done = li.querySelector('.rw7-step-done').checked;
            li.classList.toggle('is-done', done);
            li.classList.toggle('is-current', li.getAttribute('data-step-id') === cur && state !== 'completed');
            if (li.getAttribute('data-step-id') === cur && state !== 'completed') { li.setAttribute('aria-current', 'step'); }
            else { li.removeAttribute('aria-current'); }
        });
        if (progressPill) {
            progressPill.textContent = String(doneCount) + ' of ' + String(stepEls.length) + ' steps checked';
            progressPill.classList.toggle('is-all-done', stepEls.length > 0 && doneCount === stepEls.length);
        }
        const labels = {
            idle: 'Not started. Begin when you want a short reset.',
            in_progress: 'In progress. Pause or stop any time.',
            paused: 'Paused. Resume whenever you are ready.',
            completed: 'Finished. Well done for taking a pause.'
        };
        statusEl.textContent = labels[state] || labels.idle;
        statusEl.classList.remove('is-idle', 'is-running', 'is-paused', 'is-completed');
        statusEl.classList.add(
            state === 'in_progress' ? 'is-running' :
            (state === 'paused' ? 'is-paused' :
            (state === 'completed' ? 'is-completed' : 'is-idle'))
        );
        startBtn.textContent = state === 'paused' ? 'Resume' : (state === 'in_progress' ? 'Continue' : 'Begin');
    }

    async function save(nextState, btn) {
        // Every action changes the payload, so each save uses a fresh action_id.
        btn.disabled = true;
        const doneArr = completedIds();
        const payload = {
            status: nextState,
            current_step: currentStepId(),
            completed_steps: doneArr,
            note: document.getElementById('reset-note').value
        };
        if (sessionId) { payload.session_id = sessionId; }
        const r = await C.post('reset-session', 'reset', payload, { freshAction: true });
        if (r.ok && r.data && r.data.session) {
            sessionId = r.data.session.session_id || sessionId;
            state = nextState;
            C.clearDraft('reset-note');
            paint();
            if (nextState === 'completed') {
                const returnTodayBtn = document.getElementById('cnmResetReturnTodayBtn');
                if (returnTodayBtn) {
                    returnTodayBtn.style.display = 'inline-flex';
                }
                if (typeof window.cnmCelebrateWin === 'function') {
                    window.cnmCelebrateWin({
                        title: 'Reset Logged ✓',
                        subtext: 'Reset completed.',
                        tone: 'emerald'
                    });
                }
                if (recentList) {
                const emptyRes = document.getElementById('rw7-empty-resets');
                if (emptyRes) { emptyRes.remove(); }
                const item = document.createElement('div');
                item.className = 'cnm-rewire-entry-card rw7-recent-reset-item';
                const dt = document.createElement('span');
                dt.className = 'cnm-rewire-entry-date';
                dt.textContent = r.data.session.updated_at || 'Just now';
                const body = document.createElement('div');
                body.className = 'cnm-rw7-wrap';
                body.textContent = doneArr.length + ' of ' + stepEls.length + ' steps completed';
                item.appendChild(dt);
                item.appendChild(body);
                const savedNote = (r.data.session.note || document.getElementById('reset-note').value || '').trim();
                if (savedNote) {
                    const noteDiv = document.createElement('div');
                    noteDiv.className = 'cnm-rw7-recent-note';
                    noteDiv.style.marginTop = '6px';
                    noteDiv.style.fontSize = '13px';
                    noteDiv.style.color = 'var(--cnm-rw-text-sub, #94A3B8)';
                    noteDiv.style.fontStyle = 'italic';
                    noteDiv.textContent = '\u201c' + savedNote + '\u201d';
                    item.appendChild(noteDiv);
                }
                recentList.insertBefore(item, recentList.firstChild);
                }
            }
            C.toast(nextState === 'paused' ? 'Paused. Your place is saved.' : (nextState === 'completed' ? 'Reset finished.' : 'Saved.'));
        } else if (r.status !== 409) {
            C.toast('Could not save: ' + r.error);
        }
        btn.disabled = false;
    }

    stepEls.forEach(function(li) {
        li.querySelector('.rw7-step-done').addEventListener('change', function() { C.clearPending('reset'); paint(); });
    });

    startBtn.addEventListener('click', function() {
        const returnTodayBtn = document.getElementById('cnmResetReturnTodayBtn');
        if (returnTodayBtn) {
            returnTodayBtn.style.display = 'none';
        }
        if (state === 'completed') {
            sessionId = '';
            stepEls.forEach(function(li) { li.querySelector('.rw7-step-done').checked = false; });
        }
        if (window.CNMRewireBioPacer && typeof window.CNMRewireBioPacer.start === 'function') {
            window.CNMRewireBioPacer.start();
        }
        save('in_progress', startBtn);
    });
    document.getElementById('btn-reset-pause').addEventListener('click', function() {
        if (state === 'idle') { C.toast('Nothing to pause yet. Press Begin first.'); return; }
        if (window.CNMRewireBioPacer && typeof window.CNMRewireBioPacer.pause === 'function') {
            window.CNMRewireBioPacer.pause();
        }
        save('paused', this);
    });
    document.getElementById('btn-reset-complete').addEventListener('click', function() {
        if (window.CNMRewireBioPacer && typeof window.CNMRewireBioPacer.stop === 'function') {
            window.CNMRewireBioPacer.stop();
        }
        save('completed', this);
    });

    paint();
})();

/* Wave 2: 3-Protocol Bio-Reset Engine. Pure client pacer: no fetch, no storage of content, nothing shared. */
(function () {
    'use strict';
    var engine = document.getElementById('cnmRwBioResetEngine');
    if (!engine) { return; }

    var PROTOCOLS = {
        box: {
            rounds: 4,
            phases: [
                { label: 'Inhale', secs: 4, orb: 'grow', text: 'Breathe in slowly through your nose.' },
                { label: 'Hold', secs: 4, orb: 'hold-big', text: 'Hold gently. Shoulders soft.' },
                { label: 'Exhale', secs: 4, orb: 'shrink', text: 'Breathe out slowly through your mouth.' },
                { label: 'Hold', secs: 4, orb: 'hold-small', text: 'Pause before the next breath.' }
            ]
        },
        sigh: {
            rounds: 5,
            phases: [
                { label: 'Inhale', secs: 2, orb: 'grow', text: 'Inhale through your nose.' },
                { label: 'Top-up', secs: 1, orb: 'grow-more', text: 'A second short sip of air on top.' },
                { label: 'Long exhale', secs: 6, orb: 'shrink', text: 'Let it all out slowly through your mouth.' }
            ]
        },
        ground: {
            rounds: 1,
            phases: [
                { label: 'See 5', secs: 15, orb: 'hold-big', text: 'Name 5 things you can see around you.' },
                { label: 'Feel 4', secs: 12, orb: 'hold-big', text: 'Notice 4 things you can feel: chair, feet, pen, desk.' },
                { label: 'Hear 3', secs: 10, orb: 'hold-big', text: 'Listen for 3 sounds, near or far.' },
                { label: 'Smell 2', secs: 8, orb: 'hold-big', text: 'Notice 2 smells, or 2 scents you like.' },
                { label: 'Notice 1', secs: 6, orb: 'hold-big', text: 'Name 1 thing you will do next in your study block.' }
            ]
        }
    };
    var CIRC = 540.35;
    var reduceMotion = (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) ||
        !!(window.CNM_STUDENT_PREFS && window.CNM_STUDENT_PREFS.prefs && window.CNM_STUDENT_PREFS.prefs.appearance && window.CNM_STUDENT_PREFS.prefs.appearance.reduced_motion);

    var protoBtns = Array.prototype.slice.call(engine.querySelectorAll('[data-protocol]'));
    var ring = document.getElementById('cnmRwBioRingProgress');
    var orb = document.getElementById('cnmRwBioOrb');
    var phaseEl = document.getElementById('cnmRwBioPhase');
    var countEl = document.getElementById('cnmRwBioCount');
    var instrEl = document.getElementById('cnmRwBioInstruction');
    var metaEl = document.getElementById('cnmRwBioMeta');
    var pacerStartBtn = document.getElementById('cnmRwBioStartPause');
    var startIcon = document.getElementById('cnmRwBioStartIcon');
    var pauseIcon = document.getElementById('cnmRwBioPauseIcon');
    var startLabel = document.getElementById('cnmRwBioStartLabel');
    var stopBtn = document.getElementById('cnmRwBioStop');
    var soundBtn = document.getElementById('cnmRwBioSoundToggle');
    var soundIconOff = document.getElementById('cnmRwBioSoundIconOff');
    var soundIconOn = document.getElementById('cnmRwBioSoundIconOn');
    var soundLabel = document.getElementById('cnmRwBioSoundLabel');

    var SOUND_KEY = 'cnm_rw_bio_chime';
    var soundOn = false;
    try { soundOn = localStorage.getItem(SOUND_KEY) === 'on'; } catch (e) {}
    if (window.CNM_STUDENT_PREFS && window.CNM_STUDENT_PREFS.prefs && window.CNM_STUDENT_PREFS.prefs.tools && typeof window.CNM_STUDENT_PREFS.prefs.tools.sound_chimes !== 'undefined') {
        soundOn = !!window.CNM_STUDENT_PREFS.prefs.tools.sound_chimes;
    }

    var current = 'box';
    var timer = null;
    var running = false;
    var round = 1, phaseIdx = 0, phaseElapsed = 0, totalElapsed = 0;

    function totalSecs(p) {
        return p.phases.reduce(function (s, ph) { return s + ph.secs; }, 0) * p.rounds;
    }
    function chime(kind) {
        if (soundOn && window.CNMRewire7 && typeof window.CNMRewire7.chime === 'function') {
            window.CNMRewire7.chime(kind);
        }
    }
    function paintSound() {
        if (!soundBtn) { return; }
        soundBtn.setAttribute('aria-pressed', soundOn ? 'true' : 'false');
        soundBtn.classList.toggle('is-active', soundOn);
        if (soundIconOff) { soundIconOff.style.display = soundOn ? 'none' : ''; }
        if (soundIconOn) { soundIconOn.style.display = soundOn ? '' : 'none'; }
        if (soundLabel) {
            soundLabel.textContent = soundOn ? 'Chime: On' : 'Chime: Off';
        }
    }
    function paintPacerBtn() {
        if (!pacerStartBtn) { return; }
        if (running) {
            if (startIcon) { startIcon.style.display = 'none'; }
            if (pauseIcon) { pauseIcon.style.display = ''; }
            if (startLabel) { startLabel.textContent = 'Pause Pacer'; }
        } else if (engine.classList.contains('is-paused')) {
            if (startIcon) { startIcon.style.display = ''; }
            if (pauseIcon) { pauseIcon.style.display = 'none'; }
            if (startLabel) { startLabel.textContent = 'Resume Pacer'; }
        } else {
            if (startIcon) { startIcon.style.display = ''; }
            if (pauseIcon) { pauseIcon.style.display = 'none'; }
            if (startLabel) { startLabel.textContent = 'Start 1-Min Pacer'; }
        }
    }
    function setOrb(state, secs) {
        if (!orb) { return; }
        orb.style.transitionDuration = reduceMotion ? '0s' : (secs + 's');
        orb.setAttribute('data-orb', state);
    }
    function paintRing() {
        var p = PROTOCOLS[current];
        var frac = Math.min(1, totalElapsed / totalSecs(p));
        if (ring) { ring.setAttribute('stroke-dashoffset', String(CIRC * (1 - frac))); }
    }
    function enterPhase() {
        var p = PROTOCOLS[current];
        var ph = p.phases[phaseIdx];
        phaseEl.textContent = ph.label;
        instrEl.textContent = ph.text;
        countEl.textContent = String(ph.secs - phaseElapsed);
        metaEl.textContent = p.rounds > 1 ? ('Round ' + round + ' of ' + p.rounds) : ('Step ' + (phaseIdx + 1) + ' of ' + p.phases.length);
        setOrb(ph.orb, ph.secs - phaseElapsed);
        chime(/exhale/i.test(ph.label) ? 'out' : 'in');
    }
    function finish() {
        stopTimer();
        running = false;
        totalElapsed = totalSecs(PROTOCOLS[current]);
        paintRing();
        phaseEl.textContent = 'Done';
        countEl.textContent = '✓';
        instrEl.textContent = 'Nice. Take that steadier feeling into your next small step.';
        setOrb('rest', 1);
        if (stopBtn) { stopBtn.disabled = true; }
        engine.classList.remove('is-running', 'is-paused');
        engine.classList.add('is-complete');
        paintPacerBtn();
        chime('done');
    }
    function tick() {
        var p = PROTOCOLS[current];
        phaseElapsed++;
        totalElapsed++;
        var ph = p.phases[phaseIdx];
        if (phaseElapsed >= ph.secs) {
            phaseElapsed = 0;
            phaseIdx++;
            if (phaseIdx >= p.phases.length) {
                phaseIdx = 0;
                round++;
                if (round > p.rounds) { finish(); return; }
            }
            enterPhase();
        } else {
            countEl.textContent = String(ph.secs - phaseElapsed);
        }
        paintRing();
    }
    function stopTimer() {
        if (timer) { clearInterval(timer); timer = null; }
    }
    function resetState() {
        stopTimer();
        running = false;
        if (orb) { orb.style.transform = ''; }
        round = 1; phaseIdx = 0; phaseElapsed = 0; totalElapsed = 0;
        paintRing();
        var p = PROTOCOLS[current];
        phaseEl.textContent = 'Ready';
        countEl.textContent = String(Math.round(totalSecs(p))) + 's';
        instrEl.textContent = 'Press Start Pacer right here (or Begin below) when you are ready. You can pause or stop at any point.';
        metaEl.textContent = p.rounds > 1 ? ('Round 0 of ' + p.rounds) : ('Step 0 of ' + p.phases.length);
        setOrb('rest', 0.6);
        if (stopBtn) { stopBtn.disabled = true; }
        engine.classList.remove('is-running', 'is-complete', 'is-paused');
        paintPacerBtn();
    }
    function start() {
        if (running) { return; }
        if (engine.classList.contains('is-complete')) { resetState(); }
        running = true;
        engine.classList.add('is-running');
        engine.classList.remove('is-paused');
        if (stopBtn) { stopBtn.disabled = false; }
        if (orb) { orb.style.transform = ''; }
        enterPhase();
        paintPacerBtn();
        timer = setInterval(tick, 1000);
    }
    function pause() {
        if (running) {
            stopTimer();
            running = false;
            engine.classList.add('is-paused');
            phaseEl.textContent = 'Paused';
            if (orb) {
                orb.style.transitionDuration = '0s';
                orb.style.transform = window.getComputedStyle(orb).transform;
            }
            paintPacerBtn();
        }
    }

    function selectProtocol(btn, focusBtn) {
        if (!btn) return;
        current = btn.getAttribute('data-protocol') || 'box';
        protoBtns.forEach(function (b) {
            var on = b === btn;
            b.classList.toggle('is-active', on);
            b.setAttribute('aria-checked', on ? 'true' : 'false');
            b.setAttribute('tabindex', on ? '0' : '-1');
        });
        engine.setAttribute('data-protocol', current);
        resetState();
        if (focusBtn) { btn.focus(); }
    }

    protoBtns.forEach(function (btn, idx) {
        btn.addEventListener('click', function () {
            selectProtocol(btn, false);
        });
        btn.addEventListener('keydown', function (e) {
            var nextIdx = -1;
            if (e.key === 'ArrowRight' || e.key === 'ArrowDown') { nextIdx = (idx + 1) % protoBtns.length; }
            else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') { nextIdx = (idx - 1 + protoBtns.length) % protoBtns.length; }
            else if (e.key === 'Home') { nextIdx = 0; }
            else if (e.key === 'End') { nextIdx = protoBtns.length - 1; }
            if (nextIdx !== -1) {
                e.preventDefault();
                selectProtocol(protoBtns[nextIdx], true);
            }
        });
    });

    if (pacerStartBtn) {
        pacerStartBtn.addEventListener('click', function () {
            if (running) { pause(); }
            else { start(); }
        });
    }
    if (stopBtn) { stopBtn.addEventListener('click', resetState); }
    window.CNMRewireBioPacer = { start: start, pause: pause, stop: resetState };
    if (soundBtn) {
        soundBtn.addEventListener('click', function () {
            soundOn = !soundOn;
            try { localStorage.setItem(SOUND_KEY, soundOn ? 'on' : 'off'); } catch (e) {}
            paintSound();
            if (soundOn) { chime('in'); }
        });
    }
    document.addEventListener('visibilitychange', function () {
        if (document.hidden && running) { pause(); }
    });
    window.addEventListener('pagehide', stopTimer);

    window.addEventListener('cnm:prefs-changed', function (ev) {
        var p = ev.detail && ev.detail.prefs ? ev.detail.prefs : null;
        if (!p) return;
        if (p.tools && typeof p.tools.sound_chimes !== 'undefined') {
            soundOn = !!p.tools.sound_chimes;
            paintSound();
        }
        if (p.appearance && typeof p.appearance.reduced_motion !== 'undefined') {
            reduceMotion = !!p.appearance.reduced_motion;
        }
    });

    engine.setAttribute('data-protocol', current);
    paintSound();
    resetState();
})();

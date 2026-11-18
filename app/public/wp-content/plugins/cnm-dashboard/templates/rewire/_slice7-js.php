<?php
/**
 * REWIRE Slice 7 shared client helper (partial).
 * Exposes window.CNMRewire7: stale-tab revision handling, stable action_id per form scope,
 * localStorage draft recovery, toast + conflict banner, and mobile drawer Escape/focus-trap.
 * Expects an element with [data-rewire7-root] carrying data-student-id and data-revision.
 */
?>
<script>
(function() {
    'use strict';

    const root = document.querySelector('[data-rewire7-root]');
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
</script>

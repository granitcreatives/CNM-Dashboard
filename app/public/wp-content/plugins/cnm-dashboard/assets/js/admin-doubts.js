(function () {
    'use strict';

    var bootEl = document.getElementById('cnm-doubts-bootstrap');
    var nonce = bootEl ? (bootEl.getAttribute('data-nonce') || '') : '';
    var tutors = [];
    try {
        tutors = bootEl ? JSON.parse(bootEl.getAttribute('data-tutors') || '[]') : [];
    } catch (e) {
        tutors = [];
    }

    window.cnm_doubt_admin = {
        nonce: nonce,
        currentUserId: bootEl ? parseInt(bootEl.getAttribute('data-current-user') || '0', 10) : 0,
        tutors: tutors
    };

    var activeStatus = '';
    var activeAgeing = '';
    var onlyBreached = false;

    function showBanner(msg, isError) {
        var b = document.getElementById('status-banner');
        if (!b) return;
        b.className = 'banner ' + (isError ? 'banner-error' : 'banner-success');
        b.textContent = msg;
        b.style.display = 'block';
        setTimeout(function () { b.style.display = 'none'; }, 5000);
    }

    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    }

    function nl2br(str) {
        return str ? str.replace(/\n/g, '<br>') : '';
    }

    function formatTime(sec) {
        if (!sec && sec !== 0) return '';
        var m = Math.floor(sec / 60);
        var s = sec % 60;
        return (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s;
    }

    function apiHeaders() {
        return { 'X-WP-Nonce': nonce, 'Content-Type': 'application/json' };
    }

    function updateStats(stats, fallbackDoubts) {
        var s = stats || {};
        var age = s.ageing || {};
        document.getElementById('stat-total').textContent = (typeof s.total === 'number') ? s.total : fallbackDoubts.length;
        document.getElementById('stat-open').textContent = s.open || 0;
        document.getElementById('stat-answered').textContent = s.answered || 0;
        document.getElementById('stat-resolved').textContent = s.resolved || 0;
        document.getElementById('stat-reopened').textContent = s.reopened || 0;
        document.getElementById('stat-age-lt4h').textContent = age.lt_4h || 0;
        document.getElementById('stat-age-lt24h').textContent = age.lt_24h || 0;
        document.getElementById('stat-age-overdue24h').textContent = age.overdue_24h || 0;
        document.getElementById('stat-sla-breached').textContent = s.sla_breached || 0;
    }

    function fetchDoubts() {
        var list = document.getElementById('doubts-list');
        if (!list) return;
        list.innerHTML = '<div class="empty-state"><h4>Loading doubt inquiries...</h4></div>';

        var search = (document.getElementById('filter-search') || {}).value || '';
        var tutorId = (document.getElementById('filter-tutor') || {}).value || '';
        var priority = (document.getElementById('filter-priority') || {}).value || '';

        var url = '/wp-json/cnm-dashboard/v1/courses/admin/doubts/inbox?limit=100';
        if (activeStatus) url += '&status=' + encodeURIComponent(activeStatus);
        if (activeAgeing) url += '&ageing=' + encodeURIComponent(activeAgeing);
        if (onlyBreached) url += '&sla_breached=1';
        if (priority) url += '&priority=' + encodeURIComponent(priority);
        if (search.trim()) url += '&search=' + encodeURIComponent(search.trim());
        if (tutorId) url += '&assigned_tutor_id=' + encodeURIComponent(tutorId);

        fetch(url, { headers: apiHeaders() })
            .then(function (res) {
                if (!res.ok) throw new Error('HTTP ' + res.status);
                return res.json();
            })
            .then(function (data) {
                var doubts = data.doubts || [];
                updateStats(data.stats, doubts);
                renderDoubts(doubts);
            })
            .catch(function (err) {
                var msg = (err && err.message) ? err.message : 'Unknown error';
                list.innerHTML = '<div class="empty-state"><h4>Failed to load doubts</h4><p>' + escapeHtml(msg) + '</p></div>';
                showBanner('Error loading doubts: ' + msg, true);
            });
    }

    function renderDoubts(doubts) {
        var list = document.getElementById('doubts-list');
        if (!doubts || doubts.length === 0) {
            list.innerHTML = '<div class="empty-state"><h4>No doubts found</h4><p>No inquiries match this SLA or status filter.</p></div>';
            return;
        }

        var html = doubts.map(function (d) {
            var safeId = parseInt(d.id, 10) || 0;
            var statusCls = String(d.status || '').replace(/[^a-z0-9_-]/gi, '');
            var statusBadge = '<span class="badge badge-' + escapeHtml(statusCls) + '">' + escapeHtml(d.status || '') + '</span>';
            var slaBadge = d.sla_breached
                ? '<span class="badge badge-breach">SLA BREACHED (L' + (parseInt(d.escalation_level, 10) || 1) + ')</span>'
                : '<span class="badge badge-ref">SLA ' + escapeHtml(String(d.sla_target_hours || 24)) + 'h &middot; ' + escapeHtml(String(d.age_hours || 0)) + 'h old</span>';

            var refBadge = '<span class="badge badge-ref">General Discussion</span>';
            if (d.reference_type === 'video_timestamp' && d.video_timestamp_seconds !== null) {
                refBadge = '<span class="badge badge-ref">Video ' + escapeHtml(formatTime(d.video_timestamp_seconds)) + '</span>';
            } else if (d.reference_type === 'checkpoint_question' && d.question_id) {
                refBadge = '<span class="badge badge-ref">Checkpoint #' + escapeHtml(d.question_id) + '</span>';
            }

            var tutorOptions = '<option value="">-- Unassigned --</option>' + tutors.map(function (t) {
                var sel = (Number(d.assigned_tutor_id) === Number(t.id)) ? 'selected' : '';
                return '<option value="' + escapeHtml(t.id) + '" ' + sel + '>' + escapeHtml(t.name) + '</option>';
            }).join('');

            var prio = String(d.priority || 'normal').toLowerCase();
            var prioOpts = ['urgent', 'high', 'normal', 'low'].map(function (p) {
                return '<option value="' + p + '" ' + (p === prio ? 'selected' : '') + '>' + p.toUpperCase() + '</option>';
            }).join('');

            var resolveBtn = d.status !== 'resolved'
                ? '<button type="button" class="btn btn-sm" onclick="resolveDoubt(' + safeId + ')">Mark Resolved</button>'
                : '<button type="button" class="btn btn-sm" onclick="reopenDoubt(' + safeId + ')">Reopen</button>';

            return '<div class="doubt-card" id="doubt-card-' + safeId + '">'
                + '  <div class="doubt-header">'
                + '    <div>'
                + '      <div class="doubt-title">' + escapeHtml(d.title) + '</div>'
                + '      <div class="doubt-meta">'
                + '        <span><strong>' + escapeHtml(d.student_name || ('Student #' + d.student_id)) + '</strong> (ID: ' + escapeHtml(d.student_id) + ')</span>'
                + '        <span>' + escapeHtml(d.subject_name) + ' &bull; ' + escapeHtml(d.topic_name) + '</span>'
                + '        <span>Created: ' + escapeHtml(d.created_at) + '</span>'
                + '      </div>'
                + '    </div>'
                + '    <div class="filter-inputs">' + slaBadge + refBadge + statusBadge + '</div>'
                + '  </div>'
                + '  <div class="doubt-content">' + nl2br(escapeHtml(d.content)) + '</div>'
                + '  <div id="thread-' + safeId + '" class="replies-thread cnm-u-hidden"></div>'
                + '  <div class="reply-form">'
                + '    <div class="controls-card">'
                + '      <div class="filter-inputs">'
                + '        <label for="tutor-select-' + safeId + '">Tutor:</label>'
                + '        <select aria-label="Assign Tutor" class="select-input" id="tutor-select-' + safeId + '">' + tutorOptions + '</select>'
                + '        <button type="button" class="btn btn-sm" onclick="assignTutor(' + safeId + ')">Assign</button>'
                + '        <select aria-label="Priority" class="select-input" onchange="updatePriority(' + safeId + ', this.value)">' + prioOpts + '</select>'
                + '        <button type="button" class="btn btn-sm" onclick="escalateDoubt(' + safeId + ')">Escalate</button>'
                + '        <button type="button" class="btn btn-sm" onclick="openAuditModal(' + safeId + ')">Audit</button>'
                + '      </div>'
                + '      <div class="filter-inputs">'
                + '        <button type="button" class="btn btn-sm" onclick="toggleThread(' + safeId + ')">Thread (' + (parseInt(d.replies_count, 10) || 0) + ')</button>'
                + resolveBtn
                + '      </div>'
                + '    </div>'
                + '    <textarea id="reply-text-' + safeId + '" class="reply-textarea" placeholder="Type tutor clarification / reply to student..."></textarea>'
                + '    <div><button type="button" class="btn btn-gold btn-sm" onclick="sendReply(' + safeId + ')">Send Reply as Staff</button></div>'
                + '  </div>'
                + '</div>';
        }).join('');

        list.innerHTML = html;
    }

    window.toggleThread = function (doubtId) {
        var threadEl = document.getElementById('thread-' + doubtId);
        if (!threadEl) return;
        if (!threadEl.classList.contains('cnm-u-hidden') && threadEl.style.display === 'flex') {
            threadEl.classList.add('cnm-u-hidden');
            threadEl.style.display = 'none';
            return;
        }
        threadEl.classList.remove('cnm-u-hidden');
        threadEl.style.display = 'flex';
        threadEl.textContent = 'Loading thread history...';
        fetch('/wp-json/cnm-dashboard/v1/courses/doubts/' + doubtId, { headers: apiHeaders() })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                var replies = data.replies || [];
                if (!replies.length) {
                    threadEl.textContent = 'No replies yet in this thread.';
                    return;
                }
                threadEl.innerHTML = replies.map(function (r) {
                    var isTutor = (r.author_role === 'tutor' || r.author_role === 'admin');
                    return '<div class="reply-item ' + (isTutor ? 'reply-tutor' : 'reply-student') + '">'
                        + '<div class="reply-meta"><span><strong>' + escapeHtml(r.author_name || r.author_role) + '</strong> (' + escapeHtml(r.author_role) + ')</span><span>' + escapeHtml(r.created_at) + '</span></div>'
                        + '<div>' + nl2br(escapeHtml(r.content)) + '</div></div>';
                }).join('');
            });
    };

    window.sendReply = function (doubtId) {
        var textEl = document.getElementById('reply-text-' + doubtId);
        var content = textEl ? textEl.value.trim() : '';
        if (!content) {
            if (window.CNMUI) window.CNMUI.toast('Please enter reply text.', 'warning');
            return;
        }
        fetch('/wp-json/cnm-dashboard/v1/courses/doubts/' + doubtId + '/reply', {
            method: 'POST',
            headers: apiHeaders(),
            body: JSON.stringify({ content: content, action_id: 'rpl_act_' + doubtId + '_' + Date.now() })
        }).then(function (r) {
            if (!r.ok) throw new Error('HTTP ' + r.status);
            return r.json();
        }).then(function () {
            showBanner('Reply dispatched successfully.', false);
            if (textEl) textEl.value = '';
            fetchDoubts();
        }).catch(function (err) {
            showBanner('Error sending reply: ' + err.message, true);
        });
    };

    window.resolveDoubt = async function (doubtId) {
        var ok = window.CNMUI
            ? await window.CNMUI.confirm('Mark this doubt as resolved?', { title: 'Resolve Doubt', confirmText: 'Mark Resolved', cancelText: 'Cancel' })
            : true;
        if (!ok) return;
        fetch('/wp-json/cnm-dashboard/v1/courses/doubts/' + doubtId + '/resolve', {
            method: 'POST',
            headers: apiHeaders(),
            body: JSON.stringify({ action_id: 'res_adm_' + doubtId + '_' + Date.now() })
        }).then(function () { showBanner('Doubt marked as resolved.', false); fetchDoubts(); });
    };

    window.reopenDoubt = function (doubtId) {
        fetch('/wp-json/cnm-dashboard/v1/courses/doubts/' + doubtId + '/reopen', {
            method: 'POST',
            headers: apiHeaders(),
            body: JSON.stringify({ action_id: 'reop_adm_' + doubtId + '_' + Date.now() })
        }).then(function () { showBanner('Doubt reopened.', false); fetchDoubts(); });
    };

    window.assignTutor = function (doubtId) {
        var sel = document.getElementById('tutor-select-' + doubtId);
        var tutorId = sel ? sel.value : '';
        fetch('/wp-json/cnm-dashboard/v1/courses/admin/doubts/' + doubtId + '/assign', {
            method: 'POST',
            headers: apiHeaders(),
            body: JSON.stringify({ tutor_id: tutorId })
        }).then(function (r) { return r.json(); }).then(function (d) {
            showBanner(d && d.success ? 'Tutor assigned and audited.' : (d.error || 'Assign failed'), !(d && d.success));
        });
    };

    window.updatePriority = function (doubtId, priority) {
        fetch('/wp-json/cnm-dashboard/v1/courses/admin/doubts/' + doubtId + '/priority', {
            method: 'POST',
            headers: apiHeaders(),
            body: JSON.stringify({ priority: priority })
        }).then(function (r) { return r.json(); }).then(function () {
            showBanner('Priority & SLA updated.', false);
            fetchDoubts();
        });
    };

    window.escalateDoubt = function (doubtId) {
        fetch('/wp-json/cnm-dashboard/v1/courses/admin/doubts/' + doubtId + '/escalate', {
            method: 'POST',
            headers: apiHeaders(),
            body: JSON.stringify({ reason: 'Manual staff SLA escalation' })
        }).then(function (r) { return r.json(); }).then(function () {
            showBanner('Doubt escalated.', false);
            fetchDoubts();
        });
    };

    window.openAuditModal = function (doubtId) {
        var modal = document.getElementById('audit-trail-modal');
        var body = document.getElementById('audit-trail-body');
        if (!modal || !body) return;
        modal.style.display = 'flex';
        body.textContent = 'Loading audit trail...';
        fetch('/wp-json/cnm-dashboard/v1/courses/admin/doubts/' + doubtId + '/audit', { headers: apiHeaders() })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                var items = (d && Array.isArray(d.audit)) ? d.audit : [];
                if (!items.length) {
                    body.textContent = 'No assignment or escalation audit entries yet.';
                    return;
                }
                body.innerHTML = items.map(function (a) {
                    return '<div class="doubt-content"><strong>' + escapeHtml(a.action_type) + '</strong> by '
                        + escapeHtml(a.assigned_by_name || 'Staff')
                        + (a.new_tutor_name ? (' &rarr; ' + escapeHtml(a.new_tutor_name)) : '')
                        + '<div>' + escapeHtml(a.reason || '') + ' &middot; ' + escapeHtml(a.created_at || '') + '</div></div>';
                }).join('');
            });
    };

    function loadRoutingRules() {
        var list = document.getElementById('routing-rules-list');
        if (!list) return;
        fetch('/wp-json/cnm-dashboard/v1/courses/admin/doubts/routing-rules', { headers: apiHeaders() })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                var rules = (d && Array.isArray(d.rules)) ? d.rules : [];
                if (!rules.length) {
                    list.textContent = 'No subject routing rules configured yet.';
                    return;
                }
                list.innerHTML = rules.map(function (ru) {
                    return '<div class="doubt-content"><strong>' + escapeHtml(ru.subject_name) + '</strong> &middot; SLA '
                        + escapeHtml(ru.sla_target_hours) + 'h &middot; Default Tutor #' + escapeHtml(ru.default_tutor_id || 'Unset')
                        + ' &middot; Escalation #' + escapeHtml(ru.escalation_tutor_id || 'Unset') + '</div>';
                }).join('');
            });
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('#status-tabs .tab-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                document.querySelectorAll('#status-tabs .tab-btn').forEach(function (b) { b.classList.remove('active'); });
                btn.classList.add('active');
                activeStatus = btn.getAttribute('data-status') || '';
                fetchDoubts();
            });
        });

        document.querySelectorAll('[data-ageing-filter]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var val = btn.getAttribute('data-ageing-filter') || '';
                activeAgeing = (activeAgeing === val) ? '' : val;
                fetchDoubts();
            });
        });

        var breachBtn = document.getElementById('btn-filter-sla-breached');
        if (breachBtn) {
            breachBtn.addEventListener('click', function () {
                onlyBreached = !onlyBreached;
                breachBtn.classList.toggle('is-active', onlyBreached);
                fetchDoubts();
            });
        }

        var sweepBtn = document.getElementById('btn-run-sla-escalation');
        if (sweepBtn) {
            sweepBtn.addEventListener('click', function () {
                sweepBtn.disabled = true;
                fetch('/wp-json/cnm-dashboard/v1/courses/admin/doubts/run-sla-escalation', {
                    method: 'POST', headers: apiHeaders(), body: '{}'
                }).then(function (r) { return r.json(); }).then(function (d) {
                    showBanner('SLA sweep complete: escalated ' + ((d && d.escalated_count) || 0) + ' overdue doubt(s).', false);
                    fetchDoubts();
                }).finally(function () { sweepBtn.disabled = false; });
            });
        }

        var rModal = document.getElementById('routing-rules-modal');
        var rBtn = document.getElementById('btn-routing-rules');
        var rClose = document.getElementById('btn-close-routing-modal');
        if (rBtn && rModal) {
            rBtn.addEventListener('click', function () { rModal.style.display = 'flex'; loadRoutingRules(); });
        }
        if (rClose && rModal) {
            rClose.addEventListener('click', function () { rModal.style.display = 'none'; });
        }

        var rForm = document.getElementById('routing-rule-form');
        if (rForm) {
            rForm.addEventListener('submit', function (e) {
                e.preventDefault();
                fetch('/wp-json/cnm-dashboard/v1/courses/admin/doubts/routing-rules', {
                    method: 'POST',
                    headers: apiHeaders(),
                    body: JSON.stringify({
                        subject_name: document.getElementById('rule-subject').value,
                        default_tutor_id: document.getElementById('rule-default-tutor').value || null,
                        escalation_tutor_id: document.getElementById('rule-esc-tutor').value || null,
                        sla_target_hours: document.getElementById('rule-sla-hours').value || 24
                    })
                }).then(function () { loadRoutingRules(); showBanner('Routing rule saved.', false); });
            });
        }

        var aModal = document.getElementById('audit-trail-modal');
        var aClose = document.getElementById('btn-close-audit-modal');
        if (aClose && aModal) {
            aClose.addEventListener('click', function () { aModal.style.display = 'none'; });
        }

        var timer;
        var searchEl = document.getElementById('filter-search');
        if (searchEl) {
            searchEl.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(fetchDoubts, 300); });
        }
        var tutorEl = document.getElementById('filter-tutor');
        if (tutorEl) tutorEl.addEventListener('change', fetchDoubts);
        var prioEl = document.getElementById('filter-priority');
        if (prioEl) prioEl.addEventListener('change', fetchDoubts);
        var refBtn = document.getElementById('btn-refresh');
        if (refBtn) refBtn.addEventListener('click', fetchDoubts);

        try {
            var qsSearch = new URLSearchParams(window.location.search).get('search');
            if (qsSearch && searchEl) searchEl.value = qsSearch;
        } catch (e) {}

        fetchDoubts();
    });
})();

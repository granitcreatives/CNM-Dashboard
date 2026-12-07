<?php
/**
 * Admin Doubt Resolution & Discussion Manager Template
 *
 * Route: /admin/doubts
 * Provides administrative oversight, tutor assignment, response handling, and lifecycle tracking.
 *
 * @var string $title
 * @var WP_User $current_user
 */

$restNonce = wp_create_nonce('wp_rest');
$tutors = get_users(['role__in' => ['administrator', 'tutor', 'cnm_tutor', 'mentor']]);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo esc_html($title ?? 'Doubt Resolution Inbox - CNM Staff'); ?></title>
    <style>
        :root {
            --bg-dark: #0b1120;
            --bg-card: #1e293b;
            --bg-card-alt: #162032;
            --border: rgba(255, 255, 255, 0.1);
            --gold: #D6AF36;
            --text-light: #f1f5f9;
            --text-muted: #94a3b8;
            --success: #10b981;
            --warning: #f59e0b;
            --info: #3b82f6;
            --danger: #ef4444;
            --purple: #a855f7;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            background-color: var(--bg-dark);
            color: var(--text-light);
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            padding: 24px 20px;
        }
        .container { max-width: 1320px; margin: 0 auto; }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
            padding-bottom: 16px;
            border-bottom: 1px solid var(--border);
            flex-wrap: wrap;
            gap: 16px;
        }
        .header-left { display: flex; align-items: center; gap: 16px; }
        .header-title { font-size: 22px; font-weight: 700; color: #fff; }
        .header-actions { display: flex; gap: 10px; align-items: center; }
        .btn {
            background: rgba(255, 255, 255, 0.08);
            color: #fff;
            border: 1px solid var(--border);
            padding: 8px 16px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.2s;
        }
        .btn:hover { background: rgba(255, 255, 255, 0.15); }
        .btn-gold {
            background: var(--gold);
            color: #000;
            border: none;
            font-weight: 700;
        }
        .btn-gold:hover { background: #e5c158; }
        .btn-sm { padding: 5px 10px; font-size: 12px; }

        /* KPI cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }
        .stat-card {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 16px 20px;
        }
        .stat-label { font-size: 12px; color: var(--text-muted); text-transform: uppercase; font-weight: 600; margin-bottom: 6px; }
        .stat-value { font-size: 26px; font-weight: 700; color: #fff; }

        /* Filters */
        .controls-card {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 16px 20px;
            margin-bottom: 24px;
            display: flex;
            flex-wrap: wrap;
            gap: 16px;
            align-items: center;
            justify-content: space-between;
        }
        .tab-group { display: flex; gap: 8px; flex-wrap: wrap; }
        .tab-btn {
            background: transparent;
            border: 1px solid var(--border);
            color: var(--text-muted);
            padding: 6px 14px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
        }
        .tab-btn.active {
            background: rgba(214, 175, 54, 0.15);
            border-color: var(--gold);
            color: var(--gold);
        }
        .filter-inputs { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
        .search-input, .select-input {
            background: rgba(0, 0, 0, 0.3);
            border: 1px solid var(--border);
            color: #fff;
            padding: 7px 12px;
            border-radius: 6px;
            font-size: 13px;
        }
        .search-input { min-width: 220px; }

        /* Doubts list */
        .doubts-container { display: flex; flex-direction: column; gap: 16px; }
        .doubt-card {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 20px;
            transition: border-color 0.2s;
        }
        .doubt-card:hover { border-color: rgba(214, 175, 54, 0.4); }
        .doubt-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 12px;
            gap: 12px;
            flex-wrap: wrap;
        }
        .doubt-title { font-size: 16px; font-weight: 700; color: #fff; margin-bottom: 4px; }
        .doubt-meta { font-size: 12.5px; color: var(--text-muted); display: flex; gap: 12px; flex-wrap: wrap; align-items: center; }
        .badge {
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 11.5px;
            font-weight: 700;
            text-transform: uppercase;
        }
        .badge-open { background: rgba(245, 158, 11, 0.15); color: #fbbf24; border: 1px solid rgba(245, 158, 11, 0.3); }
        .badge-answered { background: rgba(59, 130, 246, 0.15); color: #60a5fa; border: 1px solid rgba(59, 130, 246, 0.3); }
        .badge-resolved { background: rgba(16, 185, 129, 0.15); color: #34d399; border: 1px solid rgba(16, 185, 129, 0.3); }
        .badge-reopened { background: rgba(168, 85, 247, 0.15); color: #c084fc; border: 1px solid rgba(168, 85, 247, 0.3); }
        .badge-ref { background: rgba(255, 255, 255, 0.08); color: #cbd5e1; border: 1px solid var(--border); }

        .doubt-content {
            background: rgba(0, 0, 0, 0.2);
            border-radius: 6px;
            padding: 12px 16px;
            margin-bottom: 16px;
            font-size: 13.5px;
            line-height: 1.5;
            color: #cbd5e1;
        }

        /* Reply thread */
        .replies-thread {
            margin-top: 14px;
            border-top: 1px solid rgba(255, 255, 255, 0.08);
            padding-top: 14px;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .reply-item {
            padding: 10px 14px;
            border-radius: 6px;
            font-size: 13px;
            line-height: 1.4;
        }
        .reply-tutor {
            background: rgba(59, 130, 246, 0.08);
            border-left: 3px solid #3b82f6;
        }
        .reply-student {
            background: rgba(255, 255, 255, 0.03);
            border-left: 3px solid rgba(255, 255, 255, 0.2);
        }
        .reply-meta {
            font-size: 11.5px;
            color: var(--text-muted);
            margin-bottom: 4px;
            display: flex;
            justify-content: space-between;
        }

        /* Reply form */
        .reply-form {
            margin-top: 14px;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .reply-textarea {
            width: 100%;
            background: rgba(0, 0, 0, 0.3);
            border: 1px solid var(--border);
            color: #fff;
            padding: 10px 12px;
            border-radius: 6px;
            font-size: 13px;
            resize: vertical;
            min-height: 70px;
        }
        .reply-actions { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }

        .empty-state {
            text-align: center;
            padding: 48px 20px;
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 8px;
            color: var(--text-muted);
        }
        .empty-state h4 { color: #fff; font-size: 16px; margin-bottom: 8px; }

        .banner {
            padding: 12px 16px;
            border-radius: 6px;
            font-size: 13px;
            margin-bottom: 16px;
            display: none;
        }
        .banner-success { background: rgba(16, 185, 129, 0.15); border: 1px solid rgba(16, 185, 129, 0.3); color: #34d399; }
        .banner-error { background: rgba(239, 68, 68, 0.15); border: 1px solid rgba(239, 68, 68, 0.3); color: #f87171; }
    </style>
</head>
<body>
<?php
$activeTab = 'doubts';
include __DIR__ . '/nav-header.php';
?>
<div class="container">
    <div class="header">
        <div class="header-left">
            <h1 class="header-title">🎓 Academic Doubt Resolution Inbox</h1>
        </div>
        <div class="header-actions">
            <a href="<?php echo esc_url(site_url('/admin/courses')); ?>" class="btn">📚 Curriculum Manager</a>
            <a href="<?php echo esc_url(site_url('/admin')); ?>" class="btn">⚙️ Admin Switchboard</a>
            <button id="btn-refresh" class="btn btn-gold">🔄 Refresh</button>
        </div>
    </div>

    <div id="status-banner" class="banner"></div>

    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-label">Total Doubts</div>
            <div id="stat-total" class="stat-value">0</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Open / Unanswered</div>
            <div id="stat-open" class="stat-value" style="color: #fbbf24;">0</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Answered</div>
            <div id="stat-answered" class="stat-value" style="color: #60a5fa;">0</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Resolved</div>
            <div id="stat-resolved" class="stat-value" style="color: #34d399;">0</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Reopened</div>
            <div id="stat-reopened" class="stat-value" style="color: #c084fc;">0</div>
        </div>
    </div>

    <div class="controls-card">
        <div class="tab-group" id="status-tabs">
            <button class="tab-btn active" data-status="">All Doubts</button>
            <button class="tab-btn" data-status="open">Open</button>
            <button class="tab-btn" data-status="answered">Answered</button>
            <button class="tab-btn" data-status="resolved">Resolved</button>
            <button class="tab-btn" data-status="reopened">Reopened</button>
        </div>
        <div class="filter-inputs">
            <input type="text" id="filter-search" class="search-input" placeholder="🔍 Search doubts, students, topics...">
            <select id="filter-tutor" class="select-input">
                <option value="">All Tutors</option>
                <?php foreach ($tutors as $tut): ?>
                    <option value="<?php echo esc_attr($tut->ID); ?>"><?php echo esc_html($tut->display_name); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <div id="doubts-list" class="doubts-container">
        <div class="empty-state">
            <h4>Loading doubt inquiries...</h4>
            <p>Connecting to LMS database</p>
        </div>
    </div>
</div>

<script>
window.cnm_doubt_admin = {
    nonce: '<?php echo esc_js($restNonce); ?>',
    currentUserId: <?php echo (int) get_current_user_id(); ?>,
    tutors: <?php echo wp_json_encode(array_map(fn($t) => ['id' => $t->ID, 'name' => $t->display_name], $tutors), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
};

(function() {
    var activeStatus = '';
    var currentDoubts = [];

    function showBanner(msg, isError) {
        var b = document.getElementById('status-banner');
        b.className = 'banner ' + (isError ? 'banner-error' : 'banner-success');
        b.textContent = msg;
        b.style.display = 'block';
        setTimeout(function() { b.style.display = 'none'; }, 5000);
    }

    function formatTime(sec) {
        if (!sec && sec !== 0) return '';
        var m = Math.floor(sec / 60);
        var s = sec % 60;
        return (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s;
    }

    function fetchDoubts() {
        var list = document.getElementById('doubts-list');
        list.innerHTML = '<div class="empty-state"><h4>Loading doubt inquiries...</h4></div>';

        var search = document.getElementById('filter-search').value.trim();
        var tutorId = document.getElementById('filter-tutor').value;

        var url = '/wp-json/cnm-dashboard/v1/courses/admin/doubts/inbox?limit=100';
        if (activeStatus) url += '&status=' + encodeURIComponent(activeStatus);
        if (search) url += '&search=' + encodeURIComponent(search);
        if (tutorId) url += '&assigned_tutor_id=' + encodeURIComponent(tutorId);

        fetch(url, {
            headers: {
                'X-WP-Nonce': window.cnm_doubt_admin.nonce,
                'Content-Type': 'application/json'
            }
        })
        .then(function(res) {
            if (!res.ok) throw new Error('HTTP ' + res.status);
            return res.json();
        })
        .then(function(data) {
            currentDoubts = data.doubts || [];
            updateStats(currentDoubts);
            renderDoubts(currentDoubts);
        })
        .catch(function(err) {
            var errMsg = (err && err.message) ? err.message : 'Unknown error';
            list.innerHTML = '<div class="empty-state"><h4 style="color:#ef4444;">Failed to load doubts</h4><p>' + escapeHtml(errMsg) + '</p></div>';
            showBanner('Error loading doubts: ' + errMsg, true);
        });
    }

    function updateStats(doubts) {
        var total = doubts.length;
        var open = 0, answered = 0, resolved = 0, reopened = 0;
        doubts.forEach(function(d) {
            if (d.status === 'open') open++;
            else if (d.status === 'answered') answered++;
            else if (d.status === 'resolved') resolved++;
            else if (d.status === 'reopened') reopened++;
        });
        document.getElementById('stat-total').textContent = total;
        document.getElementById('stat-open').textContent = open;
        document.getElementById('stat-answered').textContent = answered;
        document.getElementById('stat-resolved').textContent = resolved;
        document.getElementById('stat-reopened').textContent = reopened;
    }

    function renderDoubts(doubts) {
        var list = document.getElementById('doubts-list');
        if (!doubts || doubts.length === 0) {
            list.innerHTML = '<div class="empty-state"><h4>No doubts found</h4><p>All student inquiries for this filter are resolved or none have been submitted.</p></div>';
            return;
        }

        var html = '';
        doubts.forEach(function(d) {
            var safeId = parseInt(d.id, 10) || 0;
            var safeStatusClass = String(d.status || '').replace(/[^a-z0-9_-]/gi, '');
            var statusBadge = '<span class="badge badge-' + escapeHtml(safeStatusClass) + '">' + escapeHtml(d.status || '') + '</span>';
            var refBadge = '';
            if (d.reference_type === 'video_timestamp' && d.video_timestamp_seconds !== null) {
                refBadge = '<span class="badge badge-ref">⏱️ Video: ' + escapeHtml(formatTime(d.video_timestamp_seconds)) + '</span>';
            } else if (d.reference_type === 'checkpoint_question' && d.question_id) {
                refBadge = '<span class="badge badge-ref">❓ Checkpoint Question #' + escapeHtml(d.question_id) + '</span>';
            } else {
                refBadge = '<span class="badge badge-ref">📖 General Discussion</span>';
            }

            var tutorOptions = '<option value="">-- Unassigned --</option>';
            window.cnm_doubt_admin.tutors.forEach(function(t) {
                var sel = (d.assigned_tutor_id === t.id) ? 'selected' : '';
                tutorOptions += '<option value="' + escapeHtml(t.id) + '" ' + sel + '>' + escapeHtml(t.name) + '</option>';
            });

            html += '<div class="doubt-card" id="doubt-card-' + safeId + '">';
            html += '  <div class="doubt-header">';
            html += '    <div>';
            html += '      <div class="doubt-title">' + escapeHtml(d.title) + '</div>';
            html += '      <div class="doubt-meta">';
            html += '        <span>👤 <strong>' + escapeHtml(d.student_name) + '</strong> (ID: ' + escapeHtml(d.student_id) + ')</span>';
            html += '        <span>📚 ' + escapeHtml(d.subject_name) + ' &bull; ' + escapeHtml(d.topic_name) + '</span>';
            html += '        <span>🗓️ ' + escapeHtml(d.created_at) + '</span>';
            html += '      </div>';
            html += '    </div>';
            html += '    <div style="display:flex; gap:8px; align-items:center;">';
            html += '      ' + refBadge;
            html += '      ' + statusBadge;
            html += '    </div>';
            html += '  </div>';

            html += '  <div class="doubt-content">' + nl2br(escapeHtml(d.content)) + '</div>';

            // Thread container placeholder
            html += '  <div id="thread-' + safeId + '" class="replies-thread" style="display:none;"></div>';

            // Actions & reply row
            html += '  <div class="reply-form">';
            html += '    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">';
            html += '      <div style="display:flex; gap:8px; align-items:center;">';
            html += '        <label style="font-size:12px; color:var(--text-muted);">Assigned Tutor:</label>';
            html += '        <select class="select-input" id="tutor-select-' + safeId + '" style="padding:4px 8px; font-size:12px;">' + tutorOptions + '</select>';
            html += '        <button class="btn btn-sm" onclick="assignTutor(' + safeId + ')">Save</button>';
            html += '        <button class="btn btn-sm" onclick="toggleThread(' + safeId + ')">💬 View Thread (' + (parseInt(d.replies_count, 10) || 0) + ')</button>';
            html += '      </div>';
            html += '      <div style="display:flex; gap:8px;">';
            if (d.status !== 'resolved') {
                html += '        <button class="btn btn-sm" style="color:#34d399; border-color:rgba(16,185,129,0.3);" onclick="resolveDoubt(' + safeId + ')">✅ Mark Resolved</button>';
            } else {
                html += '        <button class="btn btn-sm" style="color:#c084fc; border-color:rgba(168,85,247,0.3);" onclick="reopenDoubt(' + safeId + ')">🔄 Reopen</button>';
            }
            html += '      </div>';
            html += '    </div>';

            html += '    <div style="margin-top:10px;">';
            html += '      <textarea id="reply-text-' + safeId + '" class="reply-textarea" placeholder="Type tutor clarification / reply to student..."></textarea>';
            html += '      <div style="display:flex; justify-content:flex-end; margin-top:6px;">';
            html += '        <button class="btn btn-gold btn-sm" onclick="sendReply(' + safeId + ')">📨 Send Reply as Staff</button>';
            html += '      </div>';
            html += '    </div>';
            html += '  </div>';

            html += '</div>';
        });

        list.innerHTML = html;
    }

    window.toggleThread = function(doubtId) {
        var threadEl = document.getElementById('thread-' + doubtId);
        if (!threadEl) return;
        if (threadEl.style.display === 'block') {
            threadEl.style.display = 'none';
            return;
        }

        threadEl.style.display = 'block';
        threadEl.innerHTML = '<div style="font-size:12px; color:var(--text-muted);">Loading thread history...</div>';

        fetch('/wp-json/cnm-dashboard/v1/courses/doubts/' + doubtId, {
            headers: {
                'X-WP-Nonce': window.cnm_doubt_admin.nonce,
                'Content-Type': 'application/json'
            }
        })
        .then(function(res) { return res.json(); })
        .then(function(data) {
            var replies = data.replies || [];
            if (replies.length === 0) {
                threadEl.innerHTML = '<div style="font-size:12px; color:var(--text-muted);">No replies yet in this thread.</div>';
                return;
            }
            var thHtml = '';
            replies.forEach(function(r) {
                var isTutor = (r.author_role === 'tutor' || r.author_role === 'admin');
                thHtml += '<div class="reply-item ' + (isTutor ? 'reply-tutor' : 'reply-student') + '">';
                thHtml += '  <div class="reply-meta">';
                thHtml += '    <span><strong>' + (isTutor ? '👨‍🏫 ' : '👤 ') + escapeHtml(r.author_name) + '</strong> (' + escapeHtml(r.author_role) + ')</span>';
                thHtml += '    <span>' + escapeHtml(r.created_at) + '</span>';
                thHtml += '  </div>';
                thHtml += '  <div>' + nl2br(escapeHtml(r.content)) + '</div>';
                thHtml += '</div>';
            });
            threadEl.innerHTML = thHtml;
        })
        .catch(function(err) {
            threadEl.innerHTML = '<div style="font-size:12px; color:#ef4444;">Failed to load thread: ' + escapeHtml((err && err.message) ? err.message : 'Unknown error') + '</div>';
        });
    };

    window.sendReply = function(doubtId) {
        var textEl = document.getElementById('reply-text-' + doubtId);
        var content = textEl.value.trim();
        if (!content) {
            if (window.CNMUI) window.CNMUI.toast('Please enter reply text.', 'warning');
            else showBanner('Please enter reply text.', true);
            return;
        }

        var actionId = 'rpl_act_' + doubtId + '_' + Date.now();
        fetch('/wp-json/cnm-dashboard/v1/courses/doubts/' + doubtId + '/reply', {
            method: 'POST',
            headers: {
                'X-WP-Nonce': window.cnm_doubt_admin.nonce,
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({ content: content, action_id: actionId })
        })
        .then(function(res) {
            if (!res.ok) throw new Error('HTTP ' + res.status);
            return res.json();
        })
        .then(function(data) {
            showBanner('Reply dispatched successfully. Doubt status updated to Answered.');
            textEl.value = '';
            fetchDoubts();
        })
        .catch(function(err) {
            showBanner('Error sending reply: ' + err.message, true);
        });
    };

    window.resolveDoubt = async function(doubtId) {
        var ok = window.CNMUI
            ? await window.CNMUI.confirm('Mark this doubt as resolved?', {
                title: 'Resolve Doubt',
                confirmText: 'Mark Resolved',
                cancelText: 'Cancel'
            })
            : false;
        if (!ok) return;
        var actionId = 'res_adm_' + doubtId + '_' + Date.now();
        fetch('/wp-json/cnm-dashboard/v1/courses/doubts/' + doubtId + '/resolve', {
            method: 'POST',
            headers: {
                'X-WP-Nonce': window.cnm_doubt_admin.nonce,
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({ action_id: actionId })
        })
        .then(function(res) { return res.json(); })
        .then(function() {
            showBanner('Doubt marked as resolved.');
            fetchDoubts();
        })
        .catch(function(err) {
            showBanner('Error: ' + err.message, true);
        });
    };

    window.reopenDoubt = function(doubtId) {
        var actionId = 'reop_adm_' + doubtId + '_' + Date.now();
        fetch('/wp-json/cnm-dashboard/v1/courses/doubts/' + doubtId + '/reopen', {
            method: 'POST',
            headers: {
                'X-WP-Nonce': window.cnm_doubt_admin.nonce,
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({ action_id: actionId })
        })
        .then(function(res) { return res.json(); })
        .then(function() {
            showBanner('Doubt reopened.');
            fetchDoubts();
        })
        .catch(function(err) {
            showBanner('Error: ' + err.message, true);
        });
    };

    window.assignTutor = function(doubtId) {
        var tutorId = document.getElementById('tutor-select-' + doubtId).value;
        fetch('/wp-json/cnm-dashboard/v1/courses/admin/doubts/' + doubtId + '/assign', {
            method: 'POST',
            headers: {
                'X-WP-Nonce': window.cnm_doubt_admin.nonce,
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({ tutor_id: tutorId })
        })
        .then(function(res) { return res.json(); })
        .then(function() {
            showBanner('Tutor assigned.');
        })
        .catch(function(err) {
            showBanner('Error: ' + err.message, true);
        });
    };

    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function nl2br(str) {
        if (!str) return '';
        return str.replace(/\n/g, '<br>');
    }

    // Tab clicks
    document.querySelectorAll('#status-tabs .tab-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            document.querySelectorAll('#status-tabs .tab-btn').forEach(function(b) { b.classList.remove('active'); });
            btn.classList.add('active');
            activeStatus = btn.getAttribute('data-status') || '';
            fetchDoubts();
        });
    });

    document.getElementById('btn-refresh').addEventListener('click', fetchDoubts);
    document.getElementById('filter-search').addEventListener('input', debounce(fetchDoubts, 300));
    document.getElementById('filter-tutor').addEventListener('change', fetchDoubts);

    function debounce(fn, ms) {
        var t;
        return function() {
            clearTimeout(t);
            t = setTimeout(fn, ms);
        };
    }

    // Prefill search filter when deep-linked from Mentoring Workspace
    try {
        var qsSearch = new URLSearchParams(window.location.search).get('search');
        if (qsSearch) {
            var searchEl = document.getElementById('filter-search');
            if (searchEl) searchEl.value = qsSearch;
        }
    } catch (e) {}

    // Initial load
    fetchDoubts();
})();
</script>
</body>
</html>

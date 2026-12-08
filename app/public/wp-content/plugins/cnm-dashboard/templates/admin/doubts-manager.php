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
    <?php if (function_exists('cnm_enqueue_print_style')) {
        cnm_enqueue_print_style('css/cnm-design-tokens.css', 'cnm-design-tokens');
        cnm_enqueue_print_style('css/admin-os-shell.css', 'cnm-admin-os-shell');
    } ?>
    <style>
        :root {
            --bg-dark: var(--cnm-os-bg);
            --bg-card: var(--cnm-os-surface);
            --bg-card-alt: var(--cnm-os-surface-subtle);
            --border: var(--cnm-os-border-strong);
            --gold: var(--cnm-gold-text);
            --text-light: var(--cnm-ink-primary);
            --text-muted: var(--cnm-ink-muted);
            --success: var(--cnm-emerald-text);
            --warning: var(--cnm-gold-text);
            --info: var(--cnm-status-info);
            --danger: var(--cnm-error-text);
            --purple: var(--cnm-purple-text);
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
        .header-title { font-size: 22px; font-weight: 700; color: var(--text-light); }
        .header-actions { display: flex; gap: 10px; align-items: center; }
        .btn {
            background: var(--bg-card-alt);
            color: var(--text-light);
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
        .btn:hover { background: var(--cnm-surface-hover); }
        .btn-gold {
            background: var(--cnm-gold);
            color: var(--cnm-gold-ink);
            border: none;
            font-weight: 700;
        }
        .btn-gold:hover { background: var(--cnm-gold-hover); }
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
        .stat-value { font-size: 26px; font-weight: 700; color: var(--text-light); }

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
            background: var(--cnm-gold-bg-soft);
            border-color: var(--cnm-gold-border);
            color: var(--gold);
        }
        .filter-inputs { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
        .search-input, .select-input {
            background: var(--cnm-surface-input);
            border: 1px solid var(--border);
            color: var(--text-light);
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
        .doubt-title { font-size: 16px; font-weight: 700; color: var(--text-light); margin-bottom: 4px; }
        .doubt-meta { font-size: 12.5px; color: var(--text-muted); display: flex; gap: 12px; flex-wrap: wrap; align-items: center; }
        .badge {
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 11.5px;
            font-weight: 700;
            text-transform: uppercase;
        }
        .badge-open { background: var(--cnm-gold-bg-soft); color: var(--cnm-gold-text); border: 1px solid var(--cnm-gold-border); }
        .badge-answered { background: var(--cnm-status-info-bg); color: var(--cnm-status-info-text); border: 1px solid var(--cnm-status-info-border); }
        .badge-resolved { background: var(--cnm-status-success-bg); color: var(--cnm-emerald-text); border: 1px solid var(--cnm-status-success-border); }
        .badge-reopened { background: var(--cnm-purple-bg); color: var(--cnm-purple-text); border: 1px solid var(--cnm-purple-border); }
        .badge-ref { background: var(--bg-card-alt); color: var(--cnm-ink-secondary); border: 1px solid var(--border); }

        .doubt-content {
            background: var(--bg-card-alt);
            border-radius: 6px;
            padding: 12px 16px;
            margin-bottom: 16px;
            font-size: 13.5px;
            line-height: 1.5;
            color: var(--cnm-ink-secondary);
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
            background: var(--cnm-surface-input);
            border: 1px solid var(--border);
            color: var(--text-light);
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
        .empty-state h4 { color: var(--text-light); font-size: 16px; margin-bottom: 8px; }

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
            <div id="stat-open" class="stat-value cnm-u-xb2467b">0</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Answered</div>
            <div id="stat-answered" class="stat-value cnm-u-xc5021f">0</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Resolved</div>
            <div id="stat-resolved" class="stat-value cnm-u-x254d0c">0</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Reopened</div>
            <div id="stat-reopened" class="stat-value cnm-u-x21b55e">0</div>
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
            <select id="filter-tutor" aria-label="Filter by Tutor" class="select-input">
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
            list.innerHTML = '<div class="empty-state"><h4 class="cnm-u-xe8f3aa">Failed to load doubts</h4><p>' + escapeHtml(errMsg) + '</p></div>';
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
            html += '    <div class="cnm-u-flex cnm-u-gap-2 cnm-u-items-center">';
            html += '      ' + refBadge;
            html += '      ' + statusBadge;
            html += '    </div>';
            html += '  </div>';

            html += '  <div class="doubt-content">' + nl2br(escapeHtml(d.content)) + '</div>';

            // Thread container placeholder
            html += '  <div id="thread-' + safeId + '" class="replies-thread cnm-u-hidden"></div>';

            // Actions & reply row
            html += '  <div class="reply-form">';
            html += '    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-u-xa6798b">';
            html += '      <div class="cnm-u-flex cnm-u-gap-2 cnm-u-items-center">';
            html += '        <label class="cnm-u-x7a4594 cnm-u-xbf4b67">Assigned Tutor:</label>';
            html += '        <select aria-label="Assign Tutor" class="select-input cnm-u-xc19378 cnm-u-x7a4594" id="tutor-select-' + safeId + '">' + tutorOptions + '</select>';
            html += '        <button class="btn btn-sm" onclick="assignTutor(' + safeId + ')">Save</button>';
            html += '        <button class="btn btn-sm" onclick="toggleThread(' + safeId + ')">💬 View Thread (' + (parseInt(d.replies_count, 10) || 0) + ')</button>';
            html += '      </div>';
            html += '      <div class="cnm-u-flex cnm-u-gap-2">';
            if (d.status !== 'resolved') {
                html += '        <button class="btn btn-sm cnm-u-x254d0c cnm-u-xd699b9" onclick="resolveDoubt(' + safeId + ')">✅ Mark Resolved</button>';
            } else {
                html += '        <button class="btn btn-sm cnm-u-x21b55e cnm-u-xe5145a" onclick="reopenDoubt(' + safeId + ')">🔄 Reopen</button>';
            }
            html += '      </div>';
            html += '    </div>';

            html += '    <div class="cnm-u-x54d32d">';
            html += '      <textarea id="reply-text-' + safeId + '" class="reply-textarea" placeholder="Type tutor clarification / reply to student..."></textarea>';
            html += '      <div class="cnm-u-flex cnm-u-justify-end cnm-u-x082f6e">';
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
        threadEl.innerHTML = '<div class="cnm-u-x7a4594 cnm-u-xbf4b67">Loading thread history...</div>';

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
                threadEl.innerHTML = '<div class="cnm-u-x7a4594 cnm-u-xbf4b67">No replies yet in this thread.</div>';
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
            threadEl.innerHTML = '<div class="cnm-u-x7a4594 cnm-u-xe8f3aa">Failed to load thread: ' + escapeHtml((err && err.message) ? err.message : 'Unknown error') + '</div>';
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

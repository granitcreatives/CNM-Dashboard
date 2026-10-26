<?php
/**
 * Student Dashboard View: Live Sessions & Webinars
 */
if (!defined('ABSPATH')) exit;

$currentStudentId = get_current_user_id();
$restNonce = wp_create_nonce('wp_rest');
?>
<div class="cnm-live-student-wrap" style="max-width: 1000px; margin: 0 auto; padding: 24px 16px; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; color: #f8fafc;">
    <!-- Top Header -->
    <div style="margin-bottom: 24px; border-bottom: 1px solid rgba(255,255,255,0.1); padding-bottom: 16px;">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
            <div>
                <h1 style="font-size: 22px; font-weight: 800; margin: 0; color: var(--primary-gold, #f59e0b); display: flex; align-items: center; gap: 10px;">
                    <span>🎥</span> Live Sessions & Interactive Webinars
                </h1>
                <p style="margin: 6px 0 0 0; color: #94a3b8; font-size: 13px;">
                    Cohort masterclasses, doubt workshops, and mentor check-ins with external conferencing.
                </p>
            </div>
            <div style="font-size: 12px; color: #94a3b8; background: rgba(255,255,255,0.05); padding: 6px 12px; border-radius: 6px; border: 1px solid rgba(255,255,255,0.1);">
                🌍 Your Timezone: <span id="studentLocalTz" style="color: #38bdf8; font-weight: 600;">Detecting...</span>
            </div>
        </div>
    </div>

    <!-- Alert Box -->
    <div id="studentLiveAlert" style="display: none; padding: 12px 16px; border-radius: 8px; margin-bottom: 20px; font-size: 13px; font-weight: 600;"></div>

    <!-- Tabs Navigation -->
    <div style="display: flex; gap: 8px; margin-bottom: 20px; border-bottom: 1px solid rgba(255,255,255,0.1); padding-bottom: 8px;">
        <button type="button" id="tabUpcoming" onclick="switchTab('upcoming')" style="background: none; border: none; color: #f59e0b; border-bottom: 2px solid #f59e0b; padding: 8px 16px; font-weight: 700; font-size: 13px; cursor: pointer;">
            Upcoming Sessions
        </button>
        <button type="button" id="tabMyRegistrations" onclick="switchTab('my_registrations')" style="background: none; border: none; color: #94a3b8; padding: 8px 16px; font-weight: 600; font-size: 13px; cursor: pointer;">
            My Registered Sessions
        </button>
        <button type="button" id="tabRecordings" onclick="switchTab('recordings')" style="background: none; border: none; color: #94a3b8; padding: 8px 16px; font-weight: 600; font-size: 13px; cursor: pointer;">
            Recordings & Resources
        </button>
    </div>

    <!-- Sessions Container -->
    <div id="sessionsListContainer" style="display: flex; flex-direction: column; gap: 16px;">
        <div style="text-align: center; padding: 40px; color: #94a3b8; font-size: 13px;">Loading live sessions...</div>
    </div>
</div>

<!-- Modal: Recording & Resources Viewer -->
<div id="studentResourceModal" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.8); z-index: 99999; align-items: center; justify-content: center; backdrop-filter: blur(4px);">
    <div style="background: #0f172a; border: 1px solid rgba(255,255,255,0.15); border-radius: 12px; width: 90%; max-width: 550px; padding: 24px; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.5); color: #f8fafc;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; border-bottom: 1px solid rgba(255,255,255,0.1); padding-bottom: 10px;">
            <h3 id="resModalTitle" style="margin: 0; font-size: 16px; font-weight: 700; color: #f59e0b;">Session Recording & Materials</h3>
            <button type="button" onclick="closeResourceModal()" style="background: none; border: none; color: #94a3b8; font-size: 20px; cursor: pointer;">&times;</button>
        </div>
        <div id="resModalContent"></div>
        <div style="margin-top: 20px; text-align: right;">
            <button type="button" onclick="closeResourceModal()" style="background: rgba(255,255,255,0.1); color: #fff; border: 1px solid rgba(255,255,255,0.2); padding: 8px 16px; border-radius: 6px; font-size: 12px; cursor: pointer;">Close</button>
        </div>
    </div>
</div>

<script>
var restNonce = '<?php echo esc_js($restNonce); ?>';
var currentStudentId = <?php echo (int)$currentStudentId; ?>;
var allSessions = [];
var currentTab = 'upcoming';

document.addEventListener('DOMContentLoaded', function() {
    var detectedTz = Intl.DateTimeFormat().resolvedOptions().timeZone || 'Asia/Kolkata';
    var tzEl = document.getElementById('studentLocalTz');
    if (tzEl) tzEl.textContent = detectedTz;
    loadStudentSessions();
});

function showAlert(msg, isError) {
    var el = document.getElementById('studentLiveAlert');
    if (!el) return;
    el.style.display = 'block';
    el.style.background = isError ? 'rgba(239, 68, 68, 0.15)' : 'rgba(16, 185, 129, 0.15)';
    el.style.color = isError ? '#f87171' : '#34d399';
    el.style.border = isError ? '1px solid rgba(239, 68, 68, 0.3)' : '1px solid rgba(16, 185, 129, 0.3)';
    el.textContent = msg;
    setTimeout(function() { el.style.display = 'none'; }, 4000);
}

function switchTab(tab) {
    currentTab = tab;
    ['upcoming', 'my_registrations', 'recordings'].forEach(function(t) {
        var el = document.getElementById('tab' + t.charAt(0).toUpperCase() + t.slice(1).replace('_r', 'R'));
        if (el) {
            if (t === tab) {
                el.style.color = '#f59e0b';
                el.style.borderBottom = '2px solid #f59e0b';
                el.style.fontWeight = '700';
            } else {
                el.style.color = '#94a3b8';
                el.style.borderBottom = 'none';
                el.style.fontWeight = '600';
            }
        }
    });
    renderSessions();
}

async function loadStudentSessions() {
    try {
        var res = await fetch('/wp-json/cnm-dashboard/v1/live-sessions/upcoming', {
            headers: { 'X-WP-Nonce': restNonce }
        });
        var data = await res.json();
        allSessions = data.sessions || [];
        renderSessions();
    } catch (e) {
        console.error(e);
        document.getElementById('sessionsListContainer').innerHTML = '<div style="text-align: center; padding: 24px; color: #ef4444;">Failed to load live sessions.</div>';
    }
}

function renderSessions() {
    var container = document.getElementById('sessionsListContainer');
    if (!container) return;

    var filtered = allSessions.filter(function(s) {
        if (currentTab === 'my_registrations') return s.is_registered === true;
        if (currentTab === 'recordings') return (s.has_recording || s.has_resources || s.recording_url || (s.resources && s.resources.length > 0) || s.status === 'completed');
        return true;
    });

    if (filtered.length === 0) {
        var emptyMsg = currentTab === 'my_registrations'
            ? 'You have not registered for any upcoming sessions.'
            : (currentTab === 'recordings' ? 'No session recordings or learning resources are currently published.' : 'No upcoming live sessions found for your enrolled programs.');
        container.innerHTML = '<div style="text-align: center; padding: 40px; color: #94a3b8; background: rgba(255,255,255,0.02); border-radius: 8px; border: 1px dashed rgba(255,255,255,0.1);">' + emptyMsg + '</div>';
        return;
    }

    var html = '';
    filtered.forEach(function(s) {
        // Convert UTC time to student local time using Intl
        var startUtc = new Date(s.start_time_utc);
        var endUtc = new Date(s.end_time_utc);
        var localTimeStr = startUtc.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }) + ', ' +
                           startUtc.toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' }) + ' - ' +
                           endUtc.toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' });

        var isEntitled = s.is_entitled;
        var isRegistered = s.is_registered;

        var spotsBadge = s.capacity > 0 
            ? (s.is_full ? '<span style="color: #ef4444; font-size: 11px; font-weight: 700;">● Full Capacity</span>' : '<span style="color: #38bdf8; font-size: 11px;">' + s.spots_left + ' spots left</span>')
            : '<span style="color: #94a3b8; font-size: 11px;">Open Capacity</span>';

        html += '<div id="sessionCard_' + s.id + '" style="background: rgba(30, 41, 59, 0.7); border: 1px solid rgba(255,255,255,0.08); border-radius: 10px; padding: 20px; display: flex; flex-direction: column; gap: 14px; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.2);">' +
            '<div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; flex-wrap: wrap;">' +
                '<div>' +
                    '<div style="display: flex; align-items: center; gap: 8px; margin-bottom: 6px;">' +
                        '<span style="background: rgba(245, 158, 11, 0.2); color: #f59e0b; border: 1px solid rgba(245, 158, 11, 0.3); padding: 2px 8px; border-radius: 4px; font-size: 11px; font-weight: 700;">' + escapeHtml(s.program_slug.toUpperCase()) + '</span>' +
                        (s.batch_id ? '<span style="background: rgba(148, 163, 184, 0.15); color: #cbd5e1; padding: 2px 8px; border-radius: 4px; font-size: 11px;">' + escapeHtml(s.batch_id) + '</span>' : '') +
                        '<span style="background: rgba(59, 130, 246, 0.15); color: #60a5fa; padding: 2px 8px; border-radius: 4px; font-size: 11px;">' + escapeHtml(s.meeting_provider) + '</span>' +
                    '</div>' +
                    '<h3 style="margin: 0 0 6px 0; font-size: 16px; font-weight: 700; color: #fff;">' + escapeHtml(s.title) + '</h3>' +
                    '<div style="font-size: 12px; color: #94a3b8;">Instructor: <strong style="color: #f1f5f9;">' + escapeHtml(s.tutor_name) + '</strong></div>' +
                '</div>' +
                '<div style="text-align: right;">' +
                    (isRegistered ? '<span style="background: rgba(16, 185, 129, 0.2); color: #34d399; border: 1px solid rgba(16, 185, 129, 0.3); padding: 4px 10px; border-radius: 6px; font-size: 12px; font-weight: 700;">✓ Registered</span>' : spotsBadge) +
                '</div>' +
            '</div>' +

            '<div style="background: rgba(0,0,0,0.25); border-radius: 6px; padding: 12px 14px; display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; font-size: 12px;">' +
                '<div>' +
                    '<span style="color: #64748b; display: block; margin-bottom: 2px;">Your Local Time:</span>' +
                    '<strong style="color: #38bdf8;">' + escapeHtml(localTimeStr) + '</strong>' +
                '</div>' +
                '<div>' +
                    '<span style="color: #64748b; display: block; margin-bottom: 2px;">Session Time (' + escapeHtml(s.timezone) + '):</span>' +
                    '<span style="color: #cbd5e1;">' + escapeHtml(s.formatted_session_time) + '</span>' +
                '</div>' +
            '</div>' +

            (s.description ? '<p style="margin: 0; font-size: 13px; color: #94a3b8; line-height: 1.4;">' + escapeHtml(s.description) + '</p>' : '') +

            '<div style="display: flex; justify-content: space-between; align-items: center; border-top: 1px solid rgba(255,255,255,0.06); padding-top: 12px; flex-wrap: wrap; gap: 10px;">' +
                '<div>' +
                    (!isEntitled ? '<span style="font-size: 12px; color: #f87171;">⚠️ Requires active ' + escapeHtml(s.program_slug.toUpperCase()) + ' entitlement</span>' : '') +
                '</div>' +
                '<div style="display: flex; gap: 8px; align-items: center;">' +
                    renderCardActions(s) +
                '</div>' +
            '</div>' +
        '</div>';
    });

    container.innerHTML = html;
}

function renderCardActions(s) {
    var html = '';
    var isEntitled = s.is_entitled;
    var isRegistered = s.is_registered;

    if (s.has_recording || s.has_resources || s.recording_url || (s.resources && s.resources.length > 0)) {
        html += '<button type="button" id="btnResources_' + s.id + '" onclick="viewResources(' + s.id + ')" style="background: rgba(59, 130, 246, 0.2); color: #60a5fa; border: 1px solid rgba(59, 130, 246, 0.4); padding: 6px 14px; border-radius: 6px; font-size: 12px; font-weight: 600; cursor: pointer;">📼 Recording & Resources</button>';
    }

    if (isRegistered) {
        // Evaluate joining window
        var nowUtc = new Date().getTime();
        var startUtc = new Date(s.start_time_utc).getTime();
        var endUtc = new Date(s.end_time_utc).getTime();
        var windowStart = startUtc - (15 * 60 * 1000);

        if (nowUtc >= windowStart && nowUtc <= endUtc) {
            html += '<button type="button" id="btnJoinSession_' + s.id + '" onclick="requestJoinLink(' + s.id + ')" style="background: #16a34a; color: #fff; border: none; padding: 7px 16px; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer; box-shadow: 0 2px 4px rgba(22, 163, 74, 0.4);">Join Session Now →</button>';
        } else if (nowUtc < windowStart) {
            var mins = Math.ceil((windowStart - nowUtc) / (60 * 1000));
            html += '<span id="joinWindowNotice_' + s.id + '" style="font-size: 11px; color: #94a3b8; background: rgba(255,255,255,0.05); padding: 5px 10px; border-radius: 4px;">Joining link opens in ' + mins + 'm</span>';
        } else {
            html += '<span style="font-size: 11px; color: #64748b;">Session Ended</span>';
        }

        html += '<button type="button" id="btnCancelReg_' + s.id + '" onclick="cancelRegistration(' + s.id + ')" style="background: none; border: 1px solid rgba(239, 68, 68, 0.3); color: #fca5a5; padding: 6px 12px; border-radius: 6px; font-size: 12px; cursor: pointer;">Cancel Registration</button>';
    } else if (isEntitled) {
        if (s.is_full) {
            html += '<button type="button" disabled style="background: rgba(255,255,255,0.1); color: #64748b; border: none; padding: 7px 14px; border-radius: 6px; font-size: 12px; cursor: not-allowed;">Session Full</button>';
        } else {
            html += '<button type="button" id="btnRegisterSession_' + s.id + '" onclick="registerForSession(' + s.id + ')" style="background: var(--primary-gold, #f59e0b); color: #000; border: none; padding: 7px 18px; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer;">Register for Session</button>';
        }
    }

    return html;
}

async function registerForSession(sessionId) {
    var btn = document.getElementById('btnRegisterSession_' + sessionId);
    if (btn) {
        btn.disabled = true;
        btn.textContent = 'Registering...';
    }

    var actionId = 'reg_sess_' + sessionId + '_' + currentStudentId + '_' + Date.now();

    try {
        var res = await fetch('/wp-json/cnm-dashboard/v1/live-sessions/' + sessionId + '/register', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
            body: JSON.stringify({ action_id: actionId })
        });
        var data = await res.json();
        if (!res.ok) throw new Error(data.error || 'Failed to register for session.');

        showAlert('Successfully registered! Scheduled reminders staged.', false);
        loadStudentSessions();
    } catch (err) {
        showAlert(err.message, true);
        if (btn) {
            btn.disabled = false;
            btn.textContent = 'Register for Session';
        }
    }
}

async function cancelRegistration(sessionId) {
    if (!confirm('Are you sure you want to cancel your registration?')) return;
    try {
        var res = await fetch('/wp-json/cnm-dashboard/v1/live-sessions/' + sessionId + '/cancel-registration', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce }
        });
        var data = await res.json();
        if (!res.ok) throw new Error(data.error || 'Failed to cancel registration.');

        showAlert('Registration cancelled.', false);
        loadStudentSessions();
    } catch (err) {
        showAlert(err.message, true);
    }
}

async function requestJoinLink(sessionId) {
    try {
        var res = await fetch('/wp-json/cnm-dashboard/v1/live-sessions/' + sessionId + '/join', {
            headers: { 'X-WP-Nonce': restNonce }
        });
        var data = await res.json();
        if (!res.ok) throw new Error(data.error || 'Cannot retrieve join link.');

        if (data.can_join && data.meeting_link) {
            var msg = 'Redirecting to ' + data.meeting_provider + ' conferencing.\n';
            if (data.meeting_id) msg += 'Meeting ID: ' + data.meeting_id + '\n';
            if (data.meeting_passcode) msg += 'Passcode: ' + data.meeting_passcode + '\n';
            window.open(data.meeting_link, '_blank');
        } else {
            alert(data.message || 'Joining link not active yet.');
        }
    } catch (err) {
        alert(err.message);
    }
}

async function viewResources(sessionId) {
    try {
        var res = await fetch('/wp-json/cnm-dashboard/v1/live-sessions/' + sessionId + '/recording', {
            headers: { 'X-WP-Nonce': restNonce }
        });
        var data = await res.json();
        if (!res.ok) throw new Error(data.error || 'Failed to load resources.');

        document.getElementById('resModalTitle').textContent = data.title || 'Session Resources';
        var html = '';
        if (data.recording_url) {
            html += '<div style="margin-bottom: 16px; padding: 12px; background: rgba(59, 130, 246, 0.1); border-radius: 8px; border: 1px solid rgba(59, 130, 246, 0.3);">' +
                '<h4 style="margin: 0 0 6px 0; font-size: 13px; color: #60a5fa;">🎥 Session Recording</h4>' +
                '<a href="' + escapeHtml(data.recording_url) + '" target="_blank" style="color: #38bdf8; font-size: 13px; text-decoration: underline;">Watch Full Recording →</a>' +
                (data.recording_passcode ? '<div style="font-size: 11px; color: #94a3b8; margin-top: 4px;">Passcode: <code style="background: rgba(0,0,0,0.3); padding: 2px 6px; border-radius: 4px;">' + escapeHtml(data.recording_passcode) + '</code></div>' : '') +
            '</div>';
        }

        if (data.resources && data.resources.length > 0) {
            html += '<div>' +
                '<h4 style="margin: 0 0 8px 0; font-size: 13px; color: #f59e0b;">📁 Learning Materials & Notes</h4>' +
                '<ul style="margin: 0; padding-left: 20px; font-size: 13px; color: #cbd5e1;">';
            data.resources.forEach(function(r) {
                html += '<li style="margin-bottom: 6px;"><a href="' + escapeHtml(r.url) + '" target="_blank" style="color: #38bdf8; text-decoration: underline;">' + escapeHtml(r.title || 'Resource Link') + '</a>' + (r.type ? ' (' + escapeHtml(r.type) + ')' : '') + '</li>';
            });
            html += '</ul></div>';
        }

        if (!data.recording_url && (!data.resources || data.resources.length === 0)) {
            html = '<div style="color: #94a3b8; font-size: 13px;">No recording or resources have been published yet.</div>';
        }

        document.getElementById('resModalContent').innerHTML = html;
        document.getElementById('studentResourceModal').style.display = 'flex';
    } catch (e) {
        alert(e.message);
    }
}

function closeResourceModal() {
    document.getElementById('studentResourceModal').style.display = 'none';
}

function escapeHtml(str) {
    if (!str) return '';
    return String(str).replace(/[&<>"']/g, function(m) {
        return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[m];
    });
}
</script>

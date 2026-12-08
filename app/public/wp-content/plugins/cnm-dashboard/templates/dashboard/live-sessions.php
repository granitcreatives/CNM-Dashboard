<?php
/**
 * Student Dashboard View: Live Sessions & Webinars
 *
 * Implements approved shared visual system and design tokens for live sessions.
 */
if (!defined('ABSPATH')) exit;

$currentStudentId = get_current_user_id();
$restNonce = wp_create_nonce('wp_rest');
?>
<div class="cnm-live-student-wrap">
<?php if (!empty($is_trial_expired_readonly) || !empty($viewModel['is_trial_expired_readonly']) || !empty($payload['is_trial_expired_readonly'])) { if (function_exists('cnm_render_pro_upgrade_gate_html')) { echo cnm_render_pro_upgrade_gate_html(['program' => 'reconnect', 'is_readonly_banner' => true]); } } ?>
    <!-- Top Header -->
    <div class="title-row">
        <div>
            <div class="eyebrow">LIVE SESSIONS</div>
            <h1>Interactive Masterclasses</h1>
            <p>Cohort masterclasses, doubt workshops, and mentor check-ins with external conferencing.</p>
        </div>
        <div class="date">
            <span class="tag">🌍 Timezone: <strong id="studentLocalTz" class="cnm-s-c-gold">Detecting...</strong></span>
        </div>
    </div>

    <!-- Alert Box -->
    <div id="studentLiveAlert" class="feedback cnm-u-hidden cnm-u-mb-5"></div>
    <script>
    (function() {
        var n = window.CNM_STUDENT_PREFS && window.CNM_STUDENT_PREFS.prefs && window.CNM_STUDENT_PREFS.prefs.notifications;
        if (n && n.inapp_live_banner === false) {
            var al = document.getElementById('studentLiveAlert');
            if (al) al.setAttribute('data-banner-muted', '1');
        }
    })();
    </script>

    <!-- Tabs Navigation -->
    <div class="tabs cnm-u-mb-6">
        <button type="button" id="tabUpcoming" class="active" onclick="switchTab('upcoming')">
            Upcoming Sessions
        </button>
        <button type="button" id="tabMyRegistrations" onclick="switchTab('my_registrations')">
            My Registered Sessions
        </button>
        <button type="button" id="tabRecordings" onclick="switchTab('recordings')">
            Recordings & Resources
        </button>
    </div>

    <!-- Sessions Container -->
    <div id="sessionsListContainer" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-4">
        <div class="card cnm-u-text-center cnm-s-p-40px cnm-s-c-muted cnm-s-fs-13px">
            Loading live sessions...
        </div>
    </div>
</div>

<!-- Modal: Recording & Resources Viewer -->
<div id="studentResourceModal" class="cnm-u-hidden cnm-s-pos-fixed cnm-s-inset-0 cnm-s-bg-rgba-5-8-5-0p85 cnm-s-z-99999 cnm-u-items-center cnm-u-justify-center cnm-s-bf-blur-4px cnm-s-p-16px">
    <div class="card cnm-u-w-full cnm-s-maxw-550px cnm-s-maxh-85vh cnm-s-ovy-auto cnm-s-p-24px">
        <div class="section-head cnm-u-mb-4 cnm-s-bb-1px-solid-line cnm-s-pb-10px">
            <h3 id="resModalTitle" class="cnm-u-m-0 cnm-s-fs-16px cnm-u-font-bold cnm-s-c-gold">Session Recording & Materials</h3>
            <button type="button" onclick="closeResourceModal()" class="btn text cnm-s-fs-18px cnm-s-p-0-4px cnm-s-lh-1">&times;</button>
        </div>
        <div id="resModalContent"></div>
        <div class="cnm-u-mt-5 cnm-u-text-right">
            <button type="button" onclick="closeResourceModal()" class="btn">Close</button>
        </div>
    </div>
</div>

<script>
var restNonce = '<?php echo esc_js($restNonce); ?>';
var currentStudentId = <?php echo (int)$currentStudentId; ?>;
var allSessions = [];
var currentTab = 'upcoming';
function getReadableProvider(provider) {
    var p = (provider || '').toLowerCase();
    if (p.indexOf('zoom') !== -1) return 'Zoom Classroom';
    if (p.indexOf('meet') !== -1 || p.indexOf('google') !== -1) return 'Google Meet';
    if (p.indexOf('teams') !== -1) return 'Microsoft Teams';
    if (p.indexOf('livekit') !== -1 || p.indexOf('live_kit') !== -1) return 'Interactive Live Classroom';
    return provider ? provider.charAt(0).toUpperCase() + provider.slice(1) : 'Live Classroom';
}

function getReadableBatch(batchId) {
    if (!batchId) return '';
    var b = batchId.replace(/_/g, ' ').replace(/-/g, ' ');
    return b.replace(/\b[a-z]/g, function(letter) { return letter.toUpperCase(); }).replace('Batch ', '') + ' Cohort';
}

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
    el.className = isError ? 'feedback error' : 'feedback';
    if (isError) {
        el.style.borderColor = 'rgba(239, 68, 68, 0.4)';
        el.style.color = '#f87171';
        el.style.background = 'rgba(239, 68, 68, 0.1)';
    } else {
        el.style.borderColor = 'rgba(82, 168, 104, 0.4)';
        el.style.color = 'var(--green)';
        el.style.background = 'rgba(82, 168, 104, 0.1)';
    }
    el.textContent = msg;
    setTimeout(function() { el.style.display = 'none'; }, 4000);
}

function switchTab(tab) {
    currentTab = tab;
    ['upcoming', 'my_registrations', 'recordings'].forEach(function(t) {
        var el = document.getElementById('tab' + t.charAt(0).toUpperCase() + t.slice(1).replace('_r', 'R'));
        if (el) {
            if (t === tab) {
                el.classList.add('active');
            } else {
                el.classList.remove('active');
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
        var container = document.getElementById('sessionsListContainer');
        if (container) {
            container.innerHTML = '<div class="card cnm-u-text-center cnm-s-p-24px cnm-s-c-error-text">Failed to load live sessions.</div>';
        }
    }
}

function renderSessions() {
    var container = document.getElementById('sessionsListContainer');
    if (!container) return;

    var nowUtc = new Date().getTime();
    var filtered = allSessions.filter(function(s) {
        var endUtc = new Date(s.end_time_utc).getTime();
        var isEnded = (endUtc <= nowUtc) || (s.status === 'completed' || s.status === 'cancelled');

        if (currentTab === 'my_registrations') {
            return s.is_registered === true && !isEnded;
        }
        if (currentTab === 'recordings') {
            var hasRecording = Boolean(s.recording_url || s.has_recording);
            var hasResources = Boolean((Array.isArray(s.resources) && s.resources.length > 0) || s.has_resources);
            return hasRecording || hasResources;
        }
        // 'upcoming' tab
        return !isEnded && (s.status === 'scheduled' || s.status === 'live');
    });

    if (filtered.length === 0) {
        var emptyMsg = currentTab === 'my_registrations'
            ? 'You have not registered for any upcoming sessions.'
            : (currentTab === 'recordings' ? 'No session recordings or learning resources are currently published.' : 'No upcoming live sessions found for your enrolled programs.');
        container.innerHTML = '<div class="card empty cnm-s-p-40px cnm-u-text-center"><div class="eyebrow cnm-u-mb-2">SCHEDULE EMPTY</div><h2>' + emptyMsg + '</h2><p class="mini">Upcoming masterclasses and revision workshops will appear here automatically.</p></div>';
        return;
    }

    var html = '';
    filtered.forEach(function(s) {
        var startUtc = new Date(s.start_time_utc);
        var endUtc = new Date(s.end_time_utc);
        var localTimeStr = startUtc.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }) + ', ' +
                           startUtc.toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' }) + ' - ' +
                           endUtc.toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' });

        var isEntitled = s.is_entitled;
        var isRegistered = s.is_registered;
        var isEnded = (endUtc.getTime() <= nowUtc) || (s.status === 'completed' || s.status === 'cancelled');

        var rightStatusBadge = '';
        if (isRegistered) {
            rightStatusBadge = '<span class="tag cnm-s-bg-rgba-82-168-104-0p15 cnm-s-c-green-2 cnm-s-b-1px-solid-green-2">✓ Registered</span>';
        } else if (isEnded) {
            rightStatusBadge = '<span class="tag cnm-s-op-0p7">Session Ended</span>';
        } else if (s.capacity > 0) {
            rightStatusBadge = s.is_full ? '<span class="tag cnm-s-c-error-text cnm-s-bc-rgba-239-68-68-0p3">● Full Capacity</span>' : '<span class="tag">' + s.spots_left + ' spots left</span>';
        } else {
            rightStatusBadge = '<span class="tag">Open Capacity</span>';
        }

        var detectedTz = (document.getElementById('studentLocalTz') ? document.getElementById('studentLocalTz').textContent.trim() : '').toLowerCase();
        var sessionTz = (s.timezone || '').toLowerCase();
        var sameTz = (detectedTz && (detectedTz === sessionTz || (detectedTz === 'asia/calcutta' && sessionTz === 'asia/kolkata') || (detectedTz === 'asia/kolkata' && sessionTz === 'asia/calcutta')));

        var timeBoxHtml = '';
        if (sameTz) {
            timeBoxHtml = '<div class="cnm-s-bg-bg cnm-s-b-1px-solid-line cnm-s-rad-8px cnm-s-p-12px-14px cnm-s-fs-12px">' +
                '<span class="subtle cnm-u-block cnm-s-mb-2px">Scheduled Time (' + escapeHtml(s.timezone) + '):</span>' +
                '<strong class="cnm-s-c-gold cnm-s-fs-13px">' + escapeHtml(s.formatted_session_time || localTimeStr) + '</strong>' +
            '</div>';
        } else {
            timeBoxHtml = '<div class="cnm-s-bg-bg cnm-s-b-1px-solid-line cnm-s-rad-8px cnm-s-p-12px-14px cnm-u-grid cnm-s-gtc-rep-auto-fit-mm-200px-1fr cnm-u-gap-3 cnm-s-fs-12px">' +
                '<div>' +
                    '<span class="subtle cnm-u-block cnm-s-mb-2px">Your Local Time:</span>' +
                    '<strong class="cnm-s-c-gold">' + escapeHtml(localTimeStr) + '</strong>' +
                '</div>' +
                '<div>' +
                    '<span class="subtle cnm-u-block cnm-s-mb-2px">Session Time (' + escapeHtml(s.timezone) + '):</span>' +
                    '<span class="cnm-s-c-text">' + escapeHtml(s.formatted_session_time) + '</span>' +
                '</div>' +
            '</div>';
        }

        html += '<div id="sessionCard_' + s.id + '" class="card cnm-u-flex cnm-u-flex-col cnm-s-g-14px">' +
            '<div class="title-row cnm-u-items-start cnm-u-mb-0">' +
                '<div>' +
                    '<div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-s-mb-6px cnm-u-flex-wrap">' +
                        '<span class="tag gold">' + escapeHtml(s.program_slug.toUpperCase()) + '</span>' +
                        (s.batch_id ? '<span class="tag">' + escapeHtml(getReadableBatch(s.batch_id)) + '</span>' : '') +
                        '<span class="tag">' + escapeHtml(getReadableProvider(s.meeting_provider)) + '</span>' +
                    '</div>' +
                    '<h3 class="cnm-s-m-0-0-6px-0 cnm-s-fs-17px cnm-u-font-bold cnm-s-c-text">' + escapeHtml(s.title) + '</h3>' +
                    '<small class="cnm-s-c-muted">Instructor: <strong class="cnm-s-c-text">' + escapeHtml(s.tutor_name) + '</strong></small>' +
                '</div>' +
                '<div class="cnm-u-text-right cnm-u-shrink-0">' +
                    rightStatusBadge +
                '</div>' +
            '</div>' +
            timeBoxHtml +

            (s.description ? '<p class="mini cnm-u-m-0 cnm-s-lh-1p5">' + escapeHtml(s.description) + '</p>' : '') +

            '<div class="section-head cnm-s-bt-1px-solid-line cnm-s-pt-12px cnm-u-mb-0 cnm-u-flex-wrap cnm-s-g-10px">' +
                '<div>' +
                    (!isEntitled ? '<span class="cnm-s-fs-12px cnm-s-c-error-text"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" class="cnm-s-va-middle"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg> Requires active ' + escapeHtml(s.program_slug.toUpperCase()) + ' entitlement</span>' : '') +
                '</div>' +
                '<div class="cnm-u-flex cnm-u-gap-2 cnm-u-items-center cnm-u-flex-wrap">' +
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
        html += '<button type="button" id="btnResources_' + s.id + '" onclick="viewResources(' + s.id + ')" class="btn">📼 Recording & Resources</button>';
    }

    if (isRegistered) {
        var nowUtc = new Date().getTime();
        var startUtc = new Date(s.start_time_utc).getTime();
        var endUtc = new Date(s.end_time_utc).getTime();
        var windowStart = startUtc - (15 * 60 * 1000);

        if (nowUtc >= windowStart && nowUtc <= endUtc) {
            html += '<button type="button" id="btnJoinSession_' + s.id + '" onclick="requestJoinLink(' + s.id + ')" class="btn primary cnm-s-bg-green-2 cnm-s-bc-green cnm-s-c-white">Join Session Now →</button>';
        } else if (nowUtc < windowStart) {
            var mins = Math.ceil((windowStart - nowUtc) / (60 * 1000));
            html += '<span id="joinWindowNotice_' + s.id + '" class="tag">Joining opens in ' + mins + 'm</span>';
        } else {
            html += '<span class="tag cnm-s-op-0p6">Session Ended</span>';
        }

        html += '<button type="button" id="btnCancelReg_' + s.id + '" onclick="cancelRegistration(' + s.id + ')" class="btn text cnm-u-text-error">Cancel Registration</button>';
    } else if (isEntitled) {
        if (s.is_full) {
            html += '<button type="button" disabled class="btn cnm-s-op-0p5 cnm-u-cursor-disabled">Session Full</button>';
        } else {
            html += '<button type="button" id="btnRegisterSession_' + s.id + '" onclick="registerForSession(' + s.id + ')" class="btn primary">Register for Session</button>';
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
    var confirmed = window.CNMUI
        ? await window.CNMUI.confirm('Are you sure you want to cancel your registration?', {
            title: 'Cancel Registration',
            confirmText: 'Cancel Registration',
            cancelText: 'Keep Seat',
            danger: true
        })
        : false;
    if (!confirmed) return;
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
            if (window.CNMUI) window.CNMUI.toast(data.message || 'Joining link not active yet.', 'info');
            else showAlert(data.message || 'Joining link not active yet.', false);
        }
    } catch (err) {
        if (window.CNMUI) window.CNMUI.toast(err.message || 'Cannot retrieve join link.', 'error');
        else showAlert(err.message || 'Cannot retrieve join link.', true);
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
            html += '<div class="card cnm-u-mb-4 cnm-s-p-16px cnm-s-bg-bg cnm-s-b-1px-solid-line">' +
                '<h4 class="cnm-s-m-0-0-6px-0 cnm-s-fs-13px cnm-s-c-gold">🎥 Session Recording</h4>' +
                '<a href="' + escapeHtml(data.recording_url) + '" target="_blank" class="cnm-s-c-text cnm-s-fs-13px cnm-s-td-underline">Watch Full Recording →</a>' +
                (data.recording_passcode ? '<div class="cnm-s-fs-11px cnm-s-c-muted cnm-s-mt-6px">Passcode: <code class="cnm-s-bg-panel cnm-s-b-1px-solid-line cnm-s-p-2px-6px cnm-s-rad-4px">' + escapeHtml(data.recording_passcode) + '</code></div>' : '') +
            '</div>';
        }

        if (data.resources && data.resources.length > 0) {
            html += '<div>' +
                '<h4 class="cnm-s-m-0-0-8px-0 cnm-s-fs-13px cnm-s-c-gold">📁 Learning Materials & Notes</h4>' +
                '<ul class="cnm-u-m-0 cnm-s-pl-20px cnm-s-fs-13px cnm-s-c-muted">';
            data.resources.forEach(function(r) {
                html += '<li class="cnm-s-mb-6px"><a href="' + escapeHtml(r.url) + '" target="_blank" class="cnm-s-c-text cnm-s-td-underline">' + escapeHtml(r.title || 'Resource Link') + '</a>' + (r.type ? ' (' + escapeHtml(r.type) + ')' : '') + '</li>';
            });
            html += '</ul></div>';
        }

        if (!data.recording_url && (!data.resources || data.resources.length === 0)) {
            html = '<div class="cnm-s-c-muted cnm-s-fs-13px cnm-u-text-center cnm-s-p-20px">No recording or resources have been published yet.</div>';
        }

        document.getElementById('resModalContent').innerHTML = html;
        document.getElementById('studentResourceModal').style.display = 'flex';
    } catch (e) {
        if (window.CNMUI) window.CNMUI.toast(e.message || 'Failed to load resources.', 'error');
        else showAlert(e.message || 'Failed to load resources.', true);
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

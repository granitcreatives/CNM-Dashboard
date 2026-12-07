<?php
/**
 * Admin Console: Live Sessions & Webinars Management
 */
if (!defined('ABSPATH')) exit;

$tutors = get_users(['role__in' => ['administrator', 'editor', 'author']]);
$restNonce = wp_create_nonce('wp_rest');
$activeTab = 'live-sessions';
include __DIR__ . '/nav-header.php';
?>
<div class="wrap cnm-live-admin-wrap" style="max-width: 1200px; margin: 20px auto; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; color: #0f172a;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; border-bottom: 2px solid #e2e8f0; padding-bottom: 12px;">
        <div>
            <h1 style="font-size: 24px; font-weight: 800; margin: 0; color: #1e293b; display: flex; align-items: center; gap: 10px;">
                <span>📡</span> Live Sessions & Webinars Console
            </h1>
            <p style="margin: 4px 0 0 0; color: #64748b; font-size: 13px;">
                Schedule cohorts, manage external meeting links, monitor capacity, enforce program entitlements and record verified attendance.
            </p>
        </div>
        <button type="button" id="btnToggleCreateForm" onclick="toggleCreateForm()" style="background: #2563eb; color: #fff; border: none; padding: 10px 18px; border-radius: 6px; font-weight: 700; cursor: pointer; font-size: 13px;">
            + Schedule New Session
        </button>
    </div>

    <!-- Provider Infrastructure & Capabilities Notice -->
    <div style="background: #f8fafc; border-left: 4px solid #3b82f6; padding: 14px 18px; border-radius: 6px; margin-bottom: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
        <h4 style="margin: 0 0 6px 0; font-size: 14px; font-weight: 700; color: #1e40af; display: flex; align-items: center; gap: 6px;">
            <span>ℹ️</span> External Conferencing Infrastructure Notice
        </h4>
        <p style="margin: 0; font-size: 12px; color: #475569; line-height: 1.5;">
            Conferencing is managed through external providers (Google Meet, Zoom, MS Teams). 
            <strong>Explicit Provider Limitations:</strong> Native in-browser audio/video SDKs, automated cloud recording sync, and automated attendance webhooks are currently <em>unavailable</em>. Attendance must be marked explicitly via the staff roster below. Recordings and learning resources are published manually.
        </p>
    </div>

    <!-- Alert Banner -->
    <div id="adminLiveAlert" style="display: none; padding: 12px 16px; border-radius: 6px; margin-bottom: 20px; font-size: 13px; font-weight: 600;"></div>

    <!-- Create Session Form (Collapsible) -->
    <div id="createSessionCard" style="display: none; background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 24px; margin-bottom: 24px; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05);">
        <h3 style="margin-top: 0; margin-bottom: 16px; font-size: 16px; font-weight: 700; color: #1e293b;">
            Schedule a Live Session or Masterclass
        </h3>
        <form id="createSessionForm" onsubmit="handleCreateSession(event)">
            <div style="display: grid; grid-template-columns: 2fr 1fr 1fr; gap: 16px; margin-bottom: 16px;">
                <div>
                    <label style="display: block; font-size: 12px; font-weight: 700; margin-bottom: 6px; color: #334155;">Session Title *</label>
                    <input type="text" id="cs_title" required placeholder="e.g. NEET Biology Rapid Autopsy & Problem Solving" style="width: 100%; padding: 8px 12px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px; box-sizing: border-box;">
                </div>
                <div>
                    <label style="display: block; font-size: 12px; font-weight: 700; margin-bottom: 6px; color: #334155;">Target Program *</label>
                    <select id="cs_program" required style="width: 100%; padding: 8px 12px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px; box-sizing: border-box;">
                        <option value="all">All Programs (Any Entitlement)</option>
                        <option value="rewire">REWIRE</option>
                        <option value="refocus">REFOCUS</option>
                        <option value="reconnect">RECONNECT</option>
                        <option value="reinforce">REINFORCE</option>
                        <option value="rise">RISE</option>
                    </select>
                </div>
                <div>
                    <label style="display: block; font-size: 12px; font-weight: 700; margin-bottom: 6px; color: #334155;">Cohort / Batch (Optional)</label>
                    <input type="text" id="cs_batch" placeholder="e.g. batch_neet_2026_a" style="width: 100%; padding: 8px 12px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px; box-sizing: border-box;">
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 16px; margin-bottom: 16px;">
                <div>
                    <label style="display: block; font-size: 12px; font-weight: 700; margin-bottom: 6px; color: #334155;">Instructor / Tutor *</label>
                    <select id="cs_tutor" required style="width: 100%; padding: 8px 12px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px; box-sizing: border-box;">
                        <?php foreach ($tutors as $t): ?>
                            <option value="<?php echo esc_attr($t->ID); ?>"><?php echo esc_html($t->display_name); ?> (#<?php echo esc_html($t->ID); ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label style="display: block; font-size: 12px; font-weight: 700; margin-bottom: 6px; color: #334155;">Meeting Provider *</label>
                    <select id="cs_provider" required style="width: 100%; padding: 8px 12px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px; box-sizing: border-box;">
                        <option value="google_meet">Google Meet</option>
                        <option value="zoom">Zoom</option>
                        <option value="teams">Microsoft Teams</option>
                        <option value="external">External Meeting Link</option>
                    </select>
                </div>
                <div>
                    <label style="display: block; font-size: 12px; font-weight: 700; margin-bottom: 6px; color: #334155;">Max Capacity (0 = Unlimited)</label>
                    <input type="number" id="cs_capacity" value="0" min="0" style="width: 100%; padding: 8px 12px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px; box-sizing: border-box;">
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 2fr 1fr 1fr; gap: 16px; margin-bottom: 16px;">
                <div>
                    <label style="display: block; font-size: 12px; font-weight: 700; margin-bottom: 6px; color: #334155;">External Meeting URL *</label>
                    <input type="url" id="cs_link" required placeholder="https://meet.google.com/xyz-abc-def" style="width: 100%; padding: 8px 12px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px; box-sizing: border-box;">
                </div>
                <div>
                    <label style="display: block; font-size: 12px; font-weight: 700; margin-bottom: 6px; color: #334155;">Meeting ID (Optional)</label>
                    <input type="text" id="cs_meeting_id" placeholder="xyz-abc-def" style="width: 100%; padding: 8px 12px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px; box-sizing: border-box;">
                </div>
                <div>
                    <label style="display: block; font-size: 12px; font-weight: 700; margin-bottom: 6px; color: #334155;">Passcode (Optional)</label>
                    <input type="text" id="cs_passcode" placeholder="123456" style="width: 100%; padding: 8px 12px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px; box-sizing: border-box;">
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 16px; margin-bottom: 16px;">
                <div>
                    <label style="display: block; font-size: 12px; font-weight: 700; margin-bottom: 6px; color: #334155;">Start Time *</label>
                    <input type="datetime-local" id="cs_start_time" required style="width: 100%; padding: 8px 12px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px; box-sizing: border-box;">
                </div>
                <div>
                    <label style="display: block; font-size: 12px; font-weight: 700; margin-bottom: 6px; color: #334155;">End Time *</label>
                    <input type="datetime-local" id="cs_end_time" required style="width: 100%; padding: 8px 12px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px; box-sizing: border-box;">
                </div>
                <div>
                    <label style="display: block; font-size: 12px; font-weight: 700; margin-bottom: 6px; color: #334155;">Source Timezone</label>
                    <select id="cs_timezone" style="width: 100%; padding: 8px 12px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px; box-sizing: border-box;">
                        <option value="Asia/Kolkata">Asia/Kolkata (IST +05:30)</option>
                        <option value="UTC">UTC (+00:00)</option>
                        <option value="America/New_York">America/New_York (EST/EDT)</option>
                        <option value="Europe/London">Europe/London (GMT/BST)</option>
                    </select>
                </div>
            </div>

            <div style="margin-bottom: 16px;">
                <label style="display: block; font-size: 12px; font-weight: 700; margin-bottom: 6px; color: #334155;">Description & Agenda</label>
                <textarea id="cs_description" rows="3" placeholder="Overview of topics, preparation notes, questions..." style="width: 100%; padding: 8px 12px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px; box-sizing: border-box;"></textarea>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 10px;">
                <button type="button" onclick="toggleCreateForm()" style="background: #e2e8f0; color: #334155; border: none; padding: 8px 16px; border-radius: 6px; font-weight: 600; cursor: pointer;">Cancel</button>
                <button type="submit" id="btnSubmitCreateSession" style="background: #16a34a; color: #fff; border: none; padding: 8px 20px; border-radius: 6px; font-weight: 700; cursor: pointer;">Schedule Session</button>
            </div>
        </form>
    </div>

    <!-- Active Sessions Table -->
    <div style="background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; overflow: hidden; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05);">
        <div style="padding: 16px 20px; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; background: #f8fafc;">
            <h3 style="margin: 0; font-size: 15px; font-weight: 700; color: #1e293b;">
                Active & Scheduled Live Sessions
            </h3>
            <div style="display: flex; gap: 10px;">
                <select id="filterProgram" onchange="loadSessions()" style="padding: 6px 10px; border: 1px solid #cbd5e1; border-radius: 4px; font-size: 12px;">
                    <option value="">All Programs</option>
                    <option value="rewire">REWIRE</option>
                    <option value="refocus">REFOCUS</option>
                    <option value="reconnect">RECONNECT</option>
                    <option value="reinforce">REINFORCE</option>
                    <option value="rise">RISE</option>
                </select>
                <button type="button" onclick="loadSessions()" style="background: #f1f5f9; border: 1px solid #cbd5e1; padding: 6px 12px; border-radius: 4px; font-size: 12px; cursor: pointer; font-weight: 600;">🔄 Refresh</button>
            </div>
        </div>

        <div style="overflow-x: auto;">
            <table id="tableLiveSessions" style="width: 100%; border-collapse: collapse; text-align: left; font-size: 13px;">
                <thead>
                    <tr style="background: #f1f5f9; color: #475569; font-weight: 700; border-bottom: 1px solid #e2e8f0;">
                        <th style="padding: 12px 16px;">Session</th>
                        <th style="padding: 12px 16px;">Program / Batch</th>
                        <th style="padding: 12px 16px;">Tutor</th>
                        <th style="padding: 12px 16px;">Schedule & Timezone</th>
                        <th style="padding: 12px 16px;">Capacity / Registrations</th>
                        <th style="padding: 12px 16px;">Status</th>
                        <th style="padding: 12px 16px; text-align: right;">Actions</th>
                    </tr>
                </thead>
                <tbody id="sessionsTableBody">
                    <tr><td colspan="7" style="padding: 24px; text-align: center; color: #94a3b8;">Loading live sessions...</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal: Registration Roster & Attendance Marking -->
<div id="rosterModal" role="dialog" aria-modal="true" aria-labelledby="rosterModalTitle" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.6); z-index: 99999; align-items: center; justify-content: center; backdrop-filter: blur(2px);">
    <div style="background: #fff; border-radius: 10px; width: 90%; max-width: 900px; max-height: 85vh; display: flex; flex-direction: column; overflow: hidden; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.3);">
        <div style="padding: 16px 20px; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; background: #f8fafc;">
            <div>
                <h3 id="rosterModalTitle" style="margin: 0; font-size: 16px; font-weight: 800; color: #1e293b;">Session Roster & Attendance</h3>
                <span id="rosterModalSubtitle" style="font-size: 12px; color: #64748b;">Mark verified attendance separately from registration.</span>
            </div>
            <button type="button" aria-label="Close" onclick="closeRosterModal()" style="background: none; border: none; font-size: 22px; cursor: pointer; color: #64748b;">&times;</button>
        </div>
        <div id="rosterModalAlert" style="display: none; margin: 12px 20px 0 20px; padding: 10px 14px; border-radius: 6px; font-size: 12px; font-weight: 600;"></div>
        <div style="padding: 16px 20px; overflow-y: auto; flex: 1;">
            <table style="width: 100%; border-collapse: collapse; font-size: 13px;">
                <thead>
                    <tr style="background: #f1f5f9; color: #475569; border-bottom: 2px solid #cbd5e1;">
                        <th style="padding: 10px;">Student</th>
                        <th style="padding: 10px;">Email / Mobile</th>
                        <th style="padding: 10px;">Registered At</th>
                        <th style="padding: 10px; text-align: center;">Attended?</th>
                        <th style="padding: 10px;">Duration (min)</th>
                        <th style="padding: 10px;">Notes</th>
                        <th style="padding: 10px; text-align: right;">Action</th>
                    </tr>
                </thead>
                <tbody id="rosterTableBody"></tbody>
            </table>
        </div>
        <div style="padding: 12px 20px; border-top: 1px solid #e2e8f0; background: #f8fafc; text-align: right;">
            <button type="button" onclick="closeRosterModal()" style="background: #e2e8f0; color: #334155; border: none; padding: 8px 16px; border-radius: 6px; font-weight: 600; cursor: pointer;">Close</button>
        </div>
    </div>
</div>

<!-- Modal: Edit / Reschedule Session -->
<div id="editModal" role="dialog" aria-modal="true" aria-labelledby="editModalTitle" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.6); z-index: 99999; align-items: center; justify-content: center;">
    <div style="background: #fff; border-radius: 10px; width: 90%; max-width: 650px; padding: 24px; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.3);">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
            <h3 id="editModalTitle" style="margin: 0; font-size: 16px; font-weight: 700; color: #1e293b;">Edit / Reschedule Session</h3>
            <button type="button" aria-label="Close" onclick="closeEditModal()" style="background: none; border: none; font-size: 22px; line-height: 1; cursor: pointer; color: #64748b;">&times;</button>
        </div>
        <input type="hidden" id="edit_session_id">
        <div style="display: flex; flex-direction: column; gap: 12px; margin-bottom: 16px;">
            <div>
                <label style="display: block; font-size: 11px; font-weight: 700; margin-bottom: 4px; color: #475569;">Title</label>
                <input type="text" id="edit_title" style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px; box-sizing: border-box;">
            </div>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                <div>
                    <label style="display: block; font-size: 11px; font-weight: 700; margin-bottom: 4px; color: #475569;">Start Time (UTC or ISO)</label>
                    <input type="datetime-local" id="edit_start_time" style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px; box-sizing: border-box;">
                </div>
                <div>
                    <label style="display: block; font-size: 11px; font-weight: 700; margin-bottom: 4px; color: #475569;">End Time (UTC or ISO)</label>
                    <input type="datetime-local" id="edit_end_time" style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px; box-sizing: border-box;">
                </div>
            </div>
            <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 12px;">
                <div>
                    <label style="display: block; font-size: 11px; font-weight: 700; margin-bottom: 4px; color: #475569;">Meeting Link</label>
                    <input type="url" id="edit_link" style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px; box-sizing: border-box;">
                </div>
                <div>
                    <label style="display: block; font-size: 11px; font-weight: 700; margin-bottom: 4px; color: #475569;">Capacity</label>
                    <input type="number" id="edit_capacity" min="0" style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px; box-sizing: border-box;">
                </div>
            </div>
        </div>
        <div style="display: flex; justify-content: flex-end; gap: 10px;">
            <button type="button" onclick="closeEditModal()" style="background: #e2e8f0; color: #334155; border: none; padding: 8px 16px; border-radius: 6px; font-weight: 600; cursor: pointer;">Cancel</button>
            <button type="button" id="btnSaveEditSession" onclick="submitEditSession()" style="background: #2563eb; color: #fff; border: none; padding: 8px 20px; border-radius: 6px; font-weight: 700; cursor: pointer;">Save Changes</button>
        </div>
    </div>
</div>

<!-- Modal: Cancel Session -->
<div id="cancelModal" role="dialog" aria-modal="true" aria-labelledby="cancelModalTitle" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.6); z-index: 99999; align-items: center; justify-content: center;">
    <div style="background: #fff; border-radius: 10px; width: 90%; max-width: 500px; padding: 24px; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.3);">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
            <h3 id="cancelModalTitle" style="margin: 0; font-size: 16px; font-weight: 700; color: #dc2626;">Cancel Live Session</h3>
            <button type="button" aria-label="Close" onclick="closeCancelModal()" style="background: none; border: none; font-size: 22px; line-height: 1; cursor: pointer; color: #64748b;">&times;</button>
        </div>
        <p style="font-size: 13px; color: #475569; margin-top: 0;">
            Cancelling this session will revoke joining links, suppress pending reminders, and stage WhatsApp cancellation notifications for all registered students.
        </p>
        <input type="hidden" id="cancel_session_id">
        <div style="margin-bottom: 16px;">
            <label style="display: block; font-size: 12px; font-weight: 700; margin-bottom: 6px; color: #334155;">Cancellation Reason *</label>
            <textarea id="cancel_reason" rows="3" required placeholder="e.g. Instructor emergency, rescheduled to next week..." style="width: 100%; padding: 8px 12px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px; box-sizing: border-box;"></textarea>
        </div>
        <div style="display: flex; justify-content: flex-end; gap: 10px;">
            <button type="button" onclick="closeCancelModal()" style="background: #e2e8f0; color: #334155; border: none; padding: 8px 16px; border-radius: 6px; font-weight: 600; cursor: pointer;">Keep Session</button>
            <button type="button" id="btnConfirmCancelSession" onclick="submitCancelSession()" style="background: #dc2626; color: #fff; border: none; padding: 8px 20px; border-radius: 6px; font-weight: 700; cursor: pointer;">Confirm Cancellation</button>
        </div>
    </div>
</div>

<!-- Modal: Recording & Resources -->
<div id="recordingModal" role="dialog" aria-modal="true" aria-labelledby="recordingModalTitle" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.6); z-index: 99999; align-items: center; justify-content: center;">
    <div style="background: #fff; border-radius: 10px; width: 90%; max-width: 600px; padding: 24px; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.3);">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
            <h3 id="recordingModalTitle" style="margin: 0; font-size: 16px; font-weight: 700; color: #1e293b;">Publish Recording & Learning Resources</h3>
            <button type="button" aria-label="Close" onclick="closeRecordingModal()" style="background: none; border: none; font-size: 22px; line-height: 1; cursor: pointer; color: #64748b;">&times;</button>
        </div>
        <input type="hidden" id="rec_session_id">
        <div style="display: flex; flex-direction: column; gap: 12px; margin-bottom: 16px;">
            <div>
                <label style="display: block; font-size: 11px; font-weight: 700; margin-bottom: 4px; color: #475569;">Recording URL</label>
                <input type="url" id="rec_url" placeholder="https://drive.google.com/... or https://zoom.us/rec/..." style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px; box-sizing: border-box;">
            </div>
            <div>
                <label style="display: block; font-size: 11px; font-weight: 700; margin-bottom: 4px; color: #475569;">Recording Passcode (Optional)</label>
                <input type="text" id="rec_passcode" placeholder="Passcode123" style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px; box-sizing: border-box;">
            </div>
            <div>
                <label style="display: block; font-size: 11px; font-weight: 700; margin-bottom: 4px; color: #475569;">Resource Links (JSON array or one URL per line)</label>
                <textarea id="rec_resources" rows="3" placeholder='[{"title":"Class Notes PDF","url":"https://...","type":"pdf"}]' style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 12px; box-sizing: border-box;"></textarea>
            </div>
        </div>
        <div style="display: flex; justify-content: flex-end; gap: 10px;">
            <button type="button" onclick="closeRecordingModal()" style="background: #e2e8f0; color: #334155; border: none; padding: 8px 16px; border-radius: 6px; font-weight: 600; cursor: pointer;">Cancel</button>
            <button type="button" id="btnSaveRecording" onclick="submitRecording()" style="background: #16a34a; color: #fff; border: none; padding: 8px 20px; border-radius: 6px; font-weight: 700; cursor: pointer;">Save & Publish</button>
        </div>
    </div>
</div>

<script>
var restNonce = '<?php echo esc_js($restNonce); ?>';
var activeSessions = [];
var currentRosterSessionId = 0;

document.addEventListener('DOMContentLoaded', function() {
    loadSessions();
});

function showAlert(msg, isError) {
    var el = document.getElementById('adminLiveAlert');
    if (!el) return;
    el.style.display = 'block';
    el.style.background = isError ? '#fef2f2' : '#f0fdf4';
    el.style.color = isError ? '#dc2626' : '#16a34a';
    el.style.border = isError ? '1px solid #fecaca' : '1px solid #bbf7d0';
    el.textContent = msg;
    setTimeout(function() { el.style.display = 'none'; }, 4000);
}

function toggleCreateForm() {
    var el = document.getElementById('createSessionCard');
    if (el) el.style.display = el.style.display === 'none' ? 'block' : 'none';
}

async function loadSessions() {
    var program = document.getElementById('filterProgram').value;
    var url = '/wp-json/cnm-dashboard/v1/live-sessions/admin';
    if (program) url += '?program_slug=' + encodeURIComponent(program);

    try {
        var res = await fetch(url, { headers: { 'X-WP-Nonce': restNonce } });
        var data = await res.json();
        activeSessions = data.sessions || [];
        renderSessionsTable(activeSessions);
    } catch (e) {
        console.error(e);
        document.getElementById('sessionsTableBody').innerHTML = '<tr><td colspan="7" style="padding: 16px; color: red;">Failed to load sessions.</td></tr>';
    }
}

function renderSessionsTable(sessions) {
    var tbody = document.getElementById('sessionsTableBody');
    if (!tbody) return;
    if (!sessions || sessions.length === 0) {
        tbody.innerHTML = '<tr><td colspan="7" style="padding: 24px; text-align: center; color: #94a3b8;">No live sessions found.</td></tr>';
        return;
    }

    var html = '';
    sessions.forEach(function(s) {
        var statusColor = s.status === 'scheduled' ? '#2563eb' : (s.status === 'live' ? '#16a34a' : (s.status === 'completed' ? '#059669' : '#dc2626'));
        var capText = s.capacity > 0 ? (s.registered_count + ' / ' + s.capacity) : (s.registered_count + ' (Unlimited)');
        if (s.is_full) capText += ' <span style="color: #dc2626; font-size: 11px; font-weight: 700;">[FULL]</span>';

        html += '<tr style="border-bottom: 1px solid #e2e8f0;">' +
            '<td style="padding: 12px 16px; font-weight: 700; color: #1e293b;">' + escapeHtml(s.title) + '<div style="font-size: 11px; color: #64748b; font-weight: 400;">ID #' + s.id + ' • ' + escapeHtml(s.meeting_provider) + '</div></td>' +
            '<td style="padding: 12px 16px;"><span style="background: #e2e8f0; padding: 2px 6px; border-radius: 4px; font-size: 11px; font-weight: 600;">' + escapeHtml(s.program_slug.toUpperCase()) + '</span>' + (s.batch_id ? '<div style="font-size: 11px; color: #64748b; margin-top: 2px;">' + escapeHtml(s.batch_id) + '</div>' : '') + '</td>' +
            '<td style="padding: 12px 16px; font-size: 12px;">' + escapeHtml(s.tutor_name) + '</td>' +
            '<td style="padding: 12px 16px; font-size: 12px;">' + escapeHtml(s.formatted_session_time) + '<div style="font-size: 11px; color: #64748b;">(' + escapeHtml(s.timezone) + ')</div></td>' +
            '<td style="padding: 12px 16px; font-size: 12px; font-weight: 600;">' + capText + '</td>' +
            '<td style="padding: 12px 16px;"><span style="background: ' + statusColor + '20; color: ' + statusColor + '; padding: 3px 8px; border-radius: 4px; font-size: 11px; font-weight: 700;">' + escapeHtml(s.status.toUpperCase()) + '</span></td>' +
            '<td style="padding: 12px 16px; text-align: right; white-space: nowrap;">' +
                '<button type="button" id="btnOpenRoster_' + s.id + '" onclick="openRosterModal(' + s.id + ')" class="button button-small" style="margin-right: 4px;">👥 Roster</button>' +
                '<button type="button" id="btnEditSession_' + s.id + '" onclick="openEditModal(' + s.id + ')" class="button button-small" style="margin-right: 4px;">✏️ Edit</button>' +
                '<button type="button" id="btnPublishRecording_' + s.id + '" onclick="openRecordingModal(' + s.id + ')" class="button button-small" style="margin-right: 4px;">📼 Rec</button>' +
                (s.status !== 'cancelled' ? '<button type="button" id="btnCancelSession_' + s.id + '" onclick="openCancelModal(' + s.id + ')" class="button button-small button-link-delete" style="color: #dc2626;">Cancel</button>' : '') +
            '</td>' +
        '</tr>';
    });
    tbody.innerHTML = html;
}

async function handleCreateSession(e) {
    e.preventDefault();
    var btn = document.getElementById('btnSubmitCreateSession');
    btn.disabled = true;
    btn.textContent = 'Scheduling...';

    var payload = {
        title: document.getElementById('cs_title').value,
        program_slug: document.getElementById('cs_program').value,
        batch_id: document.getElementById('cs_batch').value.trim() || null,
        tutor_id: parseInt(document.getElementById('cs_tutor').value),
        meeting_provider: document.getElementById('cs_provider').value,
        capacity: parseInt(document.getElementById('cs_capacity').value) || 0,
        meeting_link: document.getElementById('cs_link').value,
        meeting_id: document.getElementById('cs_meeting_id').value.trim() || null,
        meeting_passcode: document.getElementById('cs_passcode').value.trim() || null,
        start_time: document.getElementById('cs_start_time').value,
        end_time: document.getElementById('cs_end_time').value,
        timezone: document.getElementById('cs_timezone').value,
        description: document.getElementById('cs_description').value.trim() || null
    };

    try {
        var res = await fetch('/wp-json/cnm-dashboard/v1/live-sessions/admin', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
            body: JSON.stringify(payload)
        });
        var data = await res.json();
        if (!res.ok) throw new Error(data.error || 'Failed to create session.');

        showAlert('Session scheduled successfully!', false);
        document.getElementById('createSessionForm').reset();
        toggleCreateForm();
        loadSessions();
    } catch (err) {
        showAlert(err.message, true);
    } finally {
        btn.disabled = false;
        btn.textContent = 'Schedule Session';
    }
}

async function openRosterModal(sessionId) {
    currentRosterSessionId = sessionId;
    document.getElementById('rosterModal').style.display = 'flex';
    document.getElementById('rosterTableBody').innerHTML = '<tr><td colspan="7" style="padding: 16px; text-align: center;">Loading roster...</td></tr>';

    try {
        var res = await fetch('/wp-json/cnm-dashboard/v1/live-sessions/admin/' + sessionId, {
            headers: { 'X-WP-Nonce': restNonce }
        });
        var session = await res.json();
        document.getElementById('rosterModalTitle').textContent = 'Roster: ' + session.title;
        renderRoster(session.registrations || []);
    } catch (e) {
        document.getElementById('rosterTableBody').innerHTML = '<tr><td colspan="7" style="padding: 16px; color: red;">Failed to load roster.</td></tr>';
    }
}

function renderRoster(registrations) {
    var tbody = document.getElementById('rosterTableBody');
    if (!tbody) return;
    if (!registrations || registrations.length === 0) {
        tbody.innerHTML = '<tr><td colspan="7" style="padding: 20px; text-align: center; color: #94a3b8;">No registered students yet.</td></tr>';
        return;
    }

    var html = '';
    registrations.forEach(function(r) {
        var isAtt = (r.attended === 1 || r.attended === '1' || r.attended === true);
        html += '<tr style="border-bottom: 1px solid #f1f5f9;">' +
            '<td style="padding: 10px; font-weight: 700;">' + escapeHtml(r.display_name) + ' <span style="font-size: 11px; color: #64748b; font-weight: normal;">(#' + r.student_id + ')</span></td>' +
            '<td style="padding: 10px; font-size: 12px;">' + escapeHtml(r.user_email) + (r.phone_number ? '<br>' + escapeHtml(r.phone_number) : '') + '</td>' +
            '<td style="padding: 10px; font-size: 11px; color: #64748b;">' + escapeHtml(r.registered_at.substr(0,16)) + '</td>' +
            '<td style="padding: 10px; text-align: center;">' +
                '<input type="checkbox" id="att_check_' + r.student_id + '" ' + (isAtt ? 'checked' : '') + ' style="transform: scale(1.2); cursor: pointer;">' +
            '</td>' +
            '<td style="padding: 10px;"><input type="number" id="att_dur_' + r.student_id + '" value="' + (r.duration_minutes || '') + '" placeholder="min" style="width: 70px; padding: 4px; font-size: 12px; border: 1px solid #cbd5e1; border-radius: 4px;"></td>' +
            '<td style="padding: 10px;"><input type="text" id="att_notes_' + r.student_id + '" value="" placeholder="Notes" style="width: 120px; padding: 4px; font-size: 12px; border: 1px solid #cbd5e1; border-radius: 4px;"></td>' +
            '<td style="padding: 10px; text-align: right;">' +
                '<button type="button" id="btnMarkAtt_' + r.student_id + '" onclick="saveAttendanceRow(' + r.student_id + ')" class="button button-small" style="font-weight: 600;">Save</button>' +
            '</td>' +
        '</tr>';
    });
    tbody.innerHTML = html;
}

async function saveAttendanceRow(studentId) {
    var checkEl = document.getElementById('att_check_' + studentId);
    var durEl = document.getElementById('att_dur_' + studentId);
    var notesEl = document.getElementById('att_notes_' + studentId);
    var btn = document.getElementById('btnMarkAtt_' + studentId);

    btn.disabled = true;
    btn.textContent = 'Saving...';

    var payload = {
        student_id: studentId,
        attended: checkEl.checked ? 1 : 0,
        duration_minutes: parseInt(durEl.value) || 0,
        notes: notesEl.value.trim() || null
    };

    try {
        var res = await fetch('/wp-json/cnm-dashboard/v1/live-sessions/admin/' + currentRosterSessionId + '/attendance', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
            body: JSON.stringify(payload)
        });
        var data = await res.json();
        if (!res.ok) throw new Error(data.error || 'Failed to save attendance.');
        btn.textContent = '✓ Saved';
        setTimeout(function() { btn.disabled = false; btn.textContent = 'Save'; }, 1500);
    } catch (e) {
        if (window.CNMUI) window.CNMUI.toast(e.message || 'Failed to save attendance.', 'error');
        else showAlert(e.message || 'Failed to save attendance.', true);
        btn.disabled = false;
        btn.textContent = 'Save';
    }
}

function closeRosterModal() {
    document.getElementById('rosterModal').style.display = 'none';
}

function openEditModal(sessionId) {
    var s = activeSessions.find(function(x) { return x.id === sessionId; });
    if (!s) return;
    document.getElementById('edit_session_id').value = s.id;
    document.getElementById('edit_title').value = s.title;
    document.getElementById('edit_link').value = s.meeting_link;
    document.getElementById('edit_capacity').value = s.capacity;
    document.getElementById('edit_start_time').value = s.start_time_wall ? s.start_time_wall.substr(0,16) : (s.start_time_utc ? s.start_time_utc.substr(0,16) : '');
    document.getElementById('edit_end_time').value = s.end_time_wall ? s.end_time_wall.substr(0,16) : (s.end_time_utc ? s.end_time_utc.substr(0,16) : '');
    document.getElementById('editModal').style.display = 'flex';
}

function closeEditModal() {
    document.getElementById('editModal').style.display = 'none';
}

async function submitEditSession() {
    var id = document.getElementById('edit_session_id').value;
    var btn = document.getElementById('btnSaveEditSession');
    btn.disabled = true;
    btn.textContent = 'Saving...';

    var payload = {
        title: document.getElementById('edit_title').value,
        meeting_link: document.getElementById('edit_link').value,
        capacity: parseInt(document.getElementById('edit_capacity').value) || 0,
        start_time: document.getElementById('edit_start_time').value,
        end_time: document.getElementById('edit_end_time').value
    };

    try {
        var res = await fetch('/wp-json/cnm-dashboard/v1/live-sessions/admin/' + id, {
            method: 'PUT',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
            body: JSON.stringify(payload)
        });
        var data = await res.json();
        if (!res.ok) throw new Error(data.error || 'Failed to update session.');
        showAlert('Session updated and rescheduled successfully.', false);
        closeEditModal();
        loadSessions();
    } catch (e) {
        if (window.CNMUI) window.CNMUI.toast(e.message || 'Failed to update session.', 'error');
        else showAlert(e.message || 'Failed to update session.', true);
    } finally {
        btn.disabled = false;
        btn.textContent = 'Save Changes';
    }
}

function openCancelModal(sessionId) {
    document.getElementById('cancel_session_id').value = sessionId;
    document.getElementById('cancel_reason').value = '';
    document.getElementById('cancelModal').style.display = 'flex';
}

function closeCancelModal() {
    document.getElementById('cancelModal').style.display = 'none';
}

async function submitCancelSession() {
    var id = document.getElementById('cancel_session_id').value;
    var reason = document.getElementById('cancel_reason').value.trim();
    if (!reason) {
        if (window.CNMUI) window.CNMUI.toast('Cancellation reason is required.', 'warning');
        else showAlert('Cancellation reason is required.', true);
        return;
    }
    var btn = document.getElementById('btnConfirmCancelSession');
    btn.disabled = true;
    btn.textContent = 'Cancelling...';

    try {
        var res = await fetch('/wp-json/cnm-dashboard/v1/live-sessions/admin/' + id + '/cancel', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
            body: JSON.stringify({ reason: reason })
        });
        var data = await res.json();
        if (!res.ok) throw new Error(data.error || 'Failed to cancel session.');
        showAlert('Session cancelled and notifications queued.', false);
        closeCancelModal();
        loadSessions();
    } catch (e) {
        if (window.CNMUI) window.CNMUI.toast(e.message || 'Failed to cancel session.', 'error');
        else showAlert(e.message || 'Failed to cancel session.', true);
    } finally {
        btn.disabled = false;
        btn.textContent = 'Confirm Cancellation';
    }
}

function openRecordingModal(sessionId) {
    var s = activeSessions.find(function(x) { return x.id === sessionId; });
    if (!s) return;
    document.getElementById('rec_session_id').value = s.id;
    document.getElementById('rec_url').value = s.recording_url || '';
    document.getElementById('rec_passcode').value = s.recording_passcode || '';
    document.getElementById('rec_resources').value = s.resources ? JSON.stringify(s.resources) : '';
    document.getElementById('recordingModal').style.display = 'flex';
}

function closeRecordingModal() {
    document.getElementById('recordingModal').style.display = 'none';
}

async function submitRecording() {
    var id = document.getElementById('rec_session_id').value;
    var btn = document.getElementById('btnSaveRecording');
    btn.disabled = true;

    var resources = null;
    var resRaw = document.getElementById('rec_resources').value.trim();
    if (resRaw) {
        try {
            resources = JSON.parse(resRaw);
        } catch (_) {
            resources = [{ title: 'Learning Resource', url: resRaw, type: 'link' }];
        }
    }

    var payload = {
        recording_url: document.getElementById('rec_url').value.trim() || null,
        recording_passcode: document.getElementById('rec_passcode').value.trim() || null,
        resources: resources
    };

    try {
        var res = await fetch('/wp-json/cnm-dashboard/v1/live-sessions/admin/' + id + '/recording', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
            body: JSON.stringify(payload)
        });
        var data = await res.json();
        if (!res.ok) throw new Error(data.error || 'Failed to update recording.');
        showAlert('Recording & resources published successfully.', false);
        closeRecordingModal();
        loadSessions();
    } catch (e) {
        if (window.CNMUI) window.CNMUI.toast(e.message || 'Failed to update recording.', 'error');
        else showAlert(e.message || 'Failed to update recording.', true);
    } finally {
        btn.disabled = false;
    }
}

document.addEventListener('keydown', function(e) {
    if (e.key !== 'Escape') return;
    if (document.getElementById('rosterModal') && document.getElementById('rosterModal').style.display !== 'none') closeRosterModal();
    if (document.getElementById('editModal') && document.getElementById('editModal').style.display !== 'none') closeEditModal();
    if (document.getElementById('cancelModal') && document.getElementById('cancelModal').style.display !== 'none') closeCancelModal();
    if (document.getElementById('recordingModal') && document.getElementById('recordingModal').style.display !== 'none') closeRecordingModal();
});

function escapeHtml(str) {
    if (!str) return '';
    return String(str).replace(/[&<>"']/g, function(m) {
        return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[m];
    });
}
</script>

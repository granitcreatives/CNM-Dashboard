<?php
/**
 * Connected Mentor / Tutor Workspace (/admin/mentoring)
 *
 * Assignment-scoped console where an assigned mentor or tutor inspects:
 *  1. Student's deliberately shared weekly review snapshot (private unshared drafts are never exposed).
 *  2. Clearly separated learning evidence:
 *     - Independent Practice (Assessed)
 *     - Assisted & Solution-Viewed Activity (Non-Independent)
 *     - Self-Reported Study Task Completion (Canonical Planner)
 *  3. Connected Contextual Lesson Doubts (linking directly to /admin/doubts).
 *  4. Mentor Strategy Feedback + Concrete Suggested Next Action form (with retry identity + payload lock).
 *
 * @var string $restNonce
 * @var \WP_User $mentorUser
 * @var array $assignedStudents
 */

if (!defined('ABSPATH')) {
    exit;
}

$restNonce        = $restNonce ?? wp_create_nonce('wp_rest');
$mentorUser       = $mentorUser ?? wp_get_current_user();
$assignedStudents = is_array($assignedStudents ?? null) ? $assignedStudents : [];
$todayStr         = wp_date('Y-m-d');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mentoring Workspace &middot; CNM Academic Console</title>
    <style>
        :root {
            --bg-main: #0f120f;
            --bg-card: #181c18;
            --bg-inset: #111511;
            --border: #2a3129;
            --gold: #dfc182;
            --green: #52c41a;
            --amber: #f0b36b;
            --red: #f87171;
            --blue: #60a5fa;
            --text: #f1f0e9;
            --muted: #9ca59a;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            background: var(--bg-main);
            color: var(--text);
            font-family: 'DM Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            line-height: 1.5;
        }
        .mentor-container {
            max-width: 1380px;
            margin: 0 auto;
            padding: 0 24px 48px 24px;
        }
        .mentor-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 16px;
            flex-wrap: wrap;
            margin-bottom: 20px;
        }
        .mentor-eyebrow {
            font-size: 11px;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            color: var(--gold);
            font-weight: 700;
        }
        .mentor-title {
            margin: 6px 0 4px 0;
            font-size: 26px;
            font-weight: 800;
        }
        .mentor-sub {
            margin: 0;
            color: var(--muted);
            font-size: 13.5px;
        }
        .mentor-layout {
            display: grid;
            grid-template-columns: 320px 1fr;
            gap: 20px;
            align-items: start;
        }
        .panel-card {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 10px;
            padding: 18px;
        }
        .panel-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            margin-bottom: 12px;
            flex-wrap: wrap;
        }
        .panel-title {
            margin: 0;
            font-size: 16px;
            font-weight: 700;
        }
        .badge {
            display: inline-flex;
            align-items: center;
            padding: 3px 8px;
            border-radius: 999px;
            font-size: 10.5px;
            font-weight: 700;
            letter-spacing: 0.3px;
        }
        .badge-gold { background: rgba(223, 193, 130, 0.15); color: var(--gold); border: 1px solid rgba(223, 193, 130, 0.35); }
        .badge-green { background: rgba(82, 196, 26, 0.15); color: var(--green); border: 1px solid rgba(82, 196, 26, 0.35); }
        .badge-amber { background: rgba(240, 179, 107, 0.15); color: var(--amber); border: 1px solid rgba(240, 179, 107, 0.35); }
        .badge-blue { background: rgba(96, 165, 250, 0.15); color: var(--blue); border: 1px solid rgba(96, 165, 250, 0.35); }
        .badge-muted { background: #232822; color: var(--muted); border: 1px solid #323931; }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            min-height: 40px;
            padding: 8px 14px;
            border-radius: 6px;
            border: 1px solid var(--border);
            background: #222821;
            color: var(--text);
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            transition: background 0.15s ease, border-color 0.15s ease;
        }
        .btn:hover:not(:disabled) { border-color: var(--gold); }
        .btn:disabled { opacity: 0.55; cursor: not-allowed; }
        .btn-gold {
            background: var(--gold);
            color: #141715;
            border-color: var(--gold);
        }
        .btn-gold:hover:not(:disabled) { background: #ebd19a; }
        .btn-danger-outline {
            background: transparent;
            color: var(--red);
            border-color: rgba(248, 113, 113, 0.45);
        }

        .student-list {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .student-item {
            width: 100%;
            text-align: left;
            background: var(--bg-inset);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 12px;
            color: var(--text);
            cursor: pointer;
            transition: border-color 0.15s ease, background 0.15s ease;
        }
        .student-item:hover, .student-item:focus-visible {
            border-color: var(--gold);
            outline: none;
        }
        .student-item.active {
            border-color: var(--gold);
            background: rgba(223, 193, 130, 0.08);
        }
        .student-name {
            font-size: 14px;
            font-weight: 700;
            margin-bottom: 4px;
        }
        .student-meta {
            font-size: 11.5px;
            color: var(--muted);
            margin-bottom: 8px;
        }
        .evidence-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
            margin-top: 16px;
        }
        .evidence-card {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 10px;
            padding: 16px;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .evidence-card.independent { border-top: 3px solid var(--green); }
        .evidence-card.assisted { border-top: 3px solid var(--amber); }
        .evidence-card.self-reported { border-top: 3px solid var(--blue); }
        .metric-row {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 8px;
        }
        .metric-box {
            background: var(--bg-inset);
            border: 1px solid var(--border);
            border-radius: 6px;
            padding: 10px;
        }
        .metric-label { font-size: 11px; color: var(--muted); }
        .metric-val { font-size: 20px; font-weight: 800; margin-top: 2px; }
        .policy-note {
            font-size: 11.5px;
            color: var(--muted);
            background: var(--bg-inset);
            padding: 8px 10px;
            border-radius: 6px;
            border-left: 2px solid var(--border);
        }
        .reflection-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
            margin-top: 12px;
        }
        .reflection-box {
            background: var(--bg-inset);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 12px 14px;
        }
        .reflection-label {
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            color: var(--gold);
            margin-bottom: 6px;
            font-weight: 700;
        }
        .reflection-text {
            font-size: 13.5px;
            white-space: pre-wrap;
            color: var(--text);
        }
        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
        }
        label.field-label {
            display: block;
            font-size: 12px;
            color: var(--muted);
            margin-bottom: 5px;
            font-weight: 600;
        }
        .field-input, .field-select, .field-textarea {
            width: 100%;
            background: var(--bg-inset);
            color: var(--text);
            border: 1px solid var(--border);
            border-radius: 6px;
            padding: 10px 12px;
            font-size: 13px;
            font-family: inherit;
        }
        .field-input:focus, .field-select:focus, .field-textarea:focus {
            outline: 2px solid var(--gold);
            border-color: var(--gold);
        }
        .status-banner {
            display: none;
            padding: 12px 14px;
            border-radius: 8px;
            font-size: 13px;
            margin-bottom: 16px;
        }
        .status-banner.error {
            display: block;
            background: rgba(248, 113, 113, 0.14);
            border: 1px solid rgba(248, 113, 113, 0.4);
            color: var(--red);
        }
        .status-banner.success {
            display: block;
            background: rgba(82, 196, 26, 0.14);
            border: 1px solid rgba(82, 196, 26, 0.4);
            color: var(--green);
        }
        @media (max-width: 1024px) {
            .mentor-layout { grid-template-columns: 1fr; }
            .evidence-grid { grid-template-columns: 1fr; }
            .reflection-grid { grid-template-columns: 1fr; }
            .form-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
<?php
$activeTab = 'mentoring';
include __DIR__ . '/nav-header.php';
?>
<main class="mentor-container" id="cnm-mentoring-workspace" data-mentor-id="<?php echo (int) ($mentorUser->ID ?? 0); ?>">
    <div class="mentor-header">
        <div>
            <div class="mentor-eyebrow">Connected REFOCUS &amp; REINFORCE Mentorship</div>
            <h1 class="mentor-title">Assigned Student Mentoring Workspace</h1>
            <p class="mentor-sub">
                Inspect deliberately shared weekly reviews, compare independent vs assisted practice and self-reported planner execution, and send concrete next actions.
            </p>
        </div>
        <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
            <a href="<?php echo esc_url(home_url('/admin/doubts')); ?>" class="btn" id="btn-open-doubt-desk">
                &#128172; Open Doubt Desk
            </a>
            <button type="button" class="btn btn-gold" id="btn-refresh-mentoring">
                &#8635; Refresh Assigned Students
            </button>
        </div>
    </div>

    <div id="mentor-global-banner" class="status-banner" role="status"></div>

    <div class="mentor-layout">
        <!-- Left Sidebar: Assigned Students -->
        <aside class="panel-card" aria-label="Assigned Students">
            <div class="panel-head">
                <h2 class="panel-title">Assigned Students</h2>
                <span class="badge badge-gold" id="assigned-students-count"><?php echo count($assignedStudents); ?></span>
            </div>
            <p style="font-size: 11.5px; color: var(--muted); margin: 0 0 12px 0;">
                Only students explicitly assigned to your mentor profile appear here. Private unshared review drafts remain hidden.
            </p>
            <div id="mentor-students-list" class="student-list"></div>
        </aside>

        <!-- Right Workspace: Selected Student Shared Review, Separated Evidence, Doubts & Feedback -->
        <section id="mentor-detail-pane" aria-live="polite">
            <div class="panel-card" id="mentor-empty-selection" style="text-align: center; padding: 48px 24px;">
                <h3 style="margin: 0 0 8px 0; font-size: 18px;" id="mentor-empty-heading">
                    <?php echo empty($assignedStudents) ? 'No students are currently assigned to your mentor profile.' : 'Select an assigned student to view their shared weekly review and learning evidence.'; ?>
                </h3>
                <p style="margin: 0; color: var(--muted); font-size: 13px;">
                    <?php echo empty($assignedStudents) ? 'Student-to-mentor assignments are managed in Identities & Import.' : 'Private student working drafts are never shown until the student deliberately shares a weekly review snapshot.'; ?>
                </p>
            </div>

            <div id="mentor-active-workspace" style="display: none; flex-direction: column; gap: 18px;">
                <!-- Student Header + Shared Week Selector -->
                <div class="panel-card">
                    <div class="panel-head" style="margin-bottom: 0;">
                        <div>
                            <div class="mentor-eyebrow" id="detail-student-meta">ASSIGNED STUDENT</div>
                            <h2 style="margin: 4px 0 0 0; font-size: 22px;" id="detail-student-name">Student</h2>
                        </div>
                        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                            <label for="mentor-week-select" style="font-size: 12px; color: var(--muted);">Review Week:</label>
                            <select id="mentor-week-select" class="field-select" style="width: auto; min-width: 170px;"></select>
                        </div>
                    </div>
                </div>

                <!-- 1. Immutable Shared Weekly Review Snapshot -->
                <div class="panel-card" id="mentor-shared-review-panel">
                    <div class="panel-head">
                        <div>
                            <span class="mentor-eyebrow">1. DELIBERATELY SHARED WEEKLY REVIEW</span>
                            <h3 class="panel-title" style="margin-top: 4px;" id="shared-review-heading">Weekly Review Snapshot</h3>
                        </div>
                        <span class="badge badge-muted" id="shared-review-badge">Not Shared Yet</span>
                    </div>
                    <div id="shared-review-body"></div>
                </div>

                <!-- 2. Separated Learning Evidence (3 Distinct Panels) -->
                <div>
                    <div class="mentor-eyebrow" style="margin-bottom: 6px;">2. SEPARATED LEARNING EVIDENCE</div>
                    <div class="evidence-grid" id="mentor-evidence-grid">
                        <!-- A. Independent Practice -->
                        <div class="evidence-card independent" id="evidence-card-independent" data-evidence-category="independent_practice">
                            <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px;">
                                <strong style="font-size: 14px;">Independent Practice</strong>
                                <span class="badge badge-green">Server-Assessed</span>
                            </div>
                            <div class="policy-note">
                                Questions solved correctly without hints or viewing the worked solution, plus independent spaced reassessments and verified test scores.
                            </div>
                            <div id="evidence-independent-body"></div>
                        </div>

                        <!-- B. Assisted & Solution-Viewed Activity -->
                        <div class="evidence-card assisted" id="evidence-card-assisted" data-evidence-category="assisted_activity">
                            <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px;">
                                <strong style="font-size: 14px;">Assisted &amp; Solution-Viewed</strong>
                                <span class="badge badge-amber">Not Independent Solves</span>
                            </div>
                            <div class="policy-note">
                                Hint-assisted and solution-viewed activity is recorded separately. Watching or reading a solution never counts as independently solving.
                            </div>
                            <div id="evidence-assisted-body"></div>
                        </div>

                        <!-- C. Self-Reported Study Execution -->
                        <div class="evidence-card self-reported" id="evidence-card-self-reported" data-evidence-category="self_reported_task_completion">
                            <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px;">
                                <strong style="font-size: 14px;">Self-Reported Task Completion</strong>
                                <span class="badge badge-blue">Self-Reported</span>
                            </div>
                            <div class="policy-note">
                                Canonical planner study blocks marked complete against &ldquo;Done means...&rdquo; conditions. Separate from assessed scores.
                            </div>
                            <div id="evidence-self-reported-body"></div>
                        </div>
                    </div>
                </div>

                <!-- 3. Connected Contextual Lesson Doubts -->
                <div class="panel-card" id="mentor-contextual-doubts-panel">
                    <div class="panel-head">
                        <div>
                            <span class="mentor-eyebrow">3. CONTEXTUAL LESSON DOUBTS</span>
                            <h3 class="panel-title" style="margin-top: 4px;">Chapter Workspace &amp; Doubt Desk Threads</h3>
                        </div>
                        <a href="<?php echo esc_url(home_url('/admin/doubts')); ?>" class="btn" id="detail-doubt-desk-link">
                            Resolve in Doubt Desk &rarr;
                        </a>
                    </div>
                    <div id="mentor-doubts-body"></div>
                </div>

                <!-- 3B. Shared REWIRE Mental Armor Snapshots -->
                <div class="panel-card" id="mentor-rewire-shares-panel">
                    <div class="panel-head">
                        <div>
                            <span class="mentor-eyebrow">REWIRE MENTAL ARMOR</span>
                            <h3 class="panel-title" style="margin-top: 4px;">Shared Study Contracts &amp; Circle of Control</h3>
                        </div>
                        <span class="badge badge-muted" id="mentor-rewire-badge">Loading...</span>
                    </div>
                    <div id="mentor-rewire-shares-body">
                        <div style="font-size: 13px; color: var(--muted); padding: 12px 0;">
                            No REWIRE mental armor snapshots shared by this student yet.
                        </div>
                    </div>
                </div>

                <!-- 4. Mentor Feedback & Concrete Suggested Next Action -->
                <div class="panel-card" id="mentor-feedback-panel">
                    <div class="panel-head">
                        <div>
                            <span class="mentor-eyebrow">4. MENTOR FEEDBACK &amp; SUGGESTED NEXT ACTION</span>
                            <h3 class="panel-title" style="margin-top: 4px;">Respond to Shared Weekly Review</h3>
                        </div>
                    </div>

                    <div id="mentor-existing-feedback-list" style="margin-bottom: 16px;"></div>

                    <div id="mentor-feedback-unshared-gate" style="display: none; background: var(--bg-inset); border: 1px dashed var(--border); border-radius: 8px; padding: 16px; color: var(--muted); font-size: 13px;">
                        Feedback submission opens once this student deliberately shares a weekly review snapshot for the selected week.
                    </div>

                    <form id="mentor-feedback-form" style="display: none;" onsubmit="return false;">
                        <input type="hidden" id="mentor-fb-share-id" value="">

                        <div style="margin-bottom: 14px;">
                            <label class="field-label" for="mentor-fb-text">Written Strategy Feedback for Student</label>
                            <textarea id="mentor-fb-text" class="field-textarea" rows="3" placeholder="Acknowledge what worked, address their obstacle or question, and explain why the suggested next action below is the priority."></textarea>
                        </div>

                        <div style="margin-bottom: 14px;">
                            <label class="field-label" for="mentor-fb-clarification">Clarification Question for Student (Optional)</label>
                            <input type="text" id="mentor-fb-clarification" class="field-input" placeholder="e.g. Did the Rotational Dynamics errors happen under timed pressure or untimed practice?">
                        </div>

                        <div style="background: var(--bg-inset); border: 1px solid var(--border); border-radius: 8px; padding: 14px; margin-bottom: 14px;">
                            <div class="mentor-eyebrow" style="margin-bottom: 10px;">CONCRETE SUGGESTED NEXT ACTION (STUDENT CAN ADD TO PLANNER)</div>

                            <div style="margin-bottom: 12px;">
                                <label class="field-label" for="mentor-action-title">Action Title</label>
                                <input type="text" id="mentor-action-title" class="field-input" placeholder="e.g. Solve 6 rotational dynamics torque problems independently">
                            </div>

                            <div class="form-grid" style="margin-bottom: 12px;">
                                <div>
                                    <label class="field-label" for="mentor-action-subject">Subject</label>
                                    <select id="mentor-action-subject" class="field-select">
                                        <option value="Physics">Physics</option>
                                        <option value="Chemistry">Chemistry</option>
                                        <option value="Mathematics">Mathematics</option>
                                        <option value="Biology">Biology</option>
                                        <option value="General">General / Strategy</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="field-label" for="mentor-action-type">Task Type</label>
                                    <select id="mentor-action-type" class="field-select">
                                        <option value="Practice">Practice</option>
                                        <option value="Revision">Revision</option>
                                        <option value="Theory">Theory</option>
                                        <option value="Strategy">Strategy</option>
                                    </select>
                                </div>
                            </div>

                            <div class="form-grid" style="margin-bottom: 12px;">
                                <div>
                                    <label class="field-label" for="mentor-action-duration">Estimated Duration (Minutes)</label>
                                    <input type="number" id="mentor-action-duration" class="field-input" value="35" min="5" max="240" step="5">
                                </div>
                                <div>
                                    <label class="field-label" for="mentor-action-date">Suggested Target Date</label>
                                    <input type="date" id="mentor-action-date" class="field-input" value="<?php echo esc_attr($todayStr); ?>">
                                </div>
                            </div>

                            <div>
                                <label class="field-label" for="mentor-action-criterion">Done means... (Explicit Completion Condition)</label>
                                <textarea id="mentor-action-criterion" class="field-textarea" rows="2" placeholder="e.g. Attempt all 6 questions before revealing any hints and capture any mistake to Revision Queue"></textarea>
                            </div>
                        </div>

                        <div id="mentor-fb-error" class="status-banner" role="alert"></div>

                        <div style="display: flex; justify-content: flex-end; gap: 10px; align-items: center; flex-wrap: wrap;">
                            <button type="button" class="btn btn-danger-outline" id="btn-discard-pending-feedback" style="display: none;">
                                Discard Pending Retry
                            </button>
                            <button type="button" class="btn btn-gold" id="btn-submit-mentor-feedback">
                                Send Feedback &amp; Suggested Action
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </section>
    </div>
</main>

<script>
window.CNM_MENTORING_BOOT = {
    nonce: <?php echo wp_json_encode($restNonce); ?>,
    mentorId: <?php echo (int) ($mentorUser->ID ?? 0); ?>,
    today: <?php echo wp_json_encode($todayStr); ?>,
    initialStudents: <?php echo wp_json_encode($assignedStudents); ?>
};

(function() {
    var boot = window.CNM_MENTORING_BOOT || {};
    var nonce = boot.nonce || '';
    var mentorId = boot.mentorId || 0;
    var students = Array.isArray(boot.initialStudents) ? boot.initialStudents : [];
    var selectedStudentId = 0;
    var selectedWeekKey = '';
    var currentDetail = null;

    var PENDING_KEY_PREFIX = 'cnm_mentor_staff_pending:' + mentorId + ':';
    var pendingMem = {};

    function getPendingFeedback(shareId) {
        var k = String(shareId);
        if (pendingMem[k]) return pendingMem[k];
        try {
            var raw = sessionStorage.getItem(PENDING_KEY_PREFIX + k);
            if (raw) {
                var parsed = JSON.parse(raw);
                if (parsed && parsed.actionId && parsed.payload) {
                    pendingMem[k] = parsed;
                    return parsed;
                }
            }
        } catch (e) {}
        return null;
    }

    function ensurePendingFeedback(shareId, payload) {
        var existing = getPendingFeedback(shareId);
        if (existing) return existing;
        var entry = {
            actionId: 'mfb_' + mentorId + '_' + shareId + '_' + Date.now() + '_' + Math.random().toString(36).slice(2, 8),
            payload: JSON.parse(JSON.stringify(payload))
        };
        pendingMem[String(shareId)] = entry;
        try {
            sessionStorage.setItem(PENDING_KEY_PREFIX + String(shareId), JSON.stringify(entry));
        } catch (e) {}
        return entry;
    }

    function clearPendingFeedback(shareId) {
        var k = String(shareId);
        delete pendingMem[k];
        try {
            sessionStorage.removeItem(PENDING_KEY_PREFIX + k);
        } catch (e) {}
    }

    function el(tag, attrs, text) {
        var node = document.createElement(tag);
        if (attrs) {
            Object.keys(attrs).forEach(function(k) {
                if (k === 'className') node.className = attrs[k];
                else if (k === 'style') node.style.cssText = attrs[k];
                else node.setAttribute(k, attrs[k]);
            });
        }
        if (text !== undefined && text !== null) {
            node.textContent = String(text);
        }
        return node;
    }

    function showGlobalBanner(msg, isError) {
        var b = document.getElementById('mentor-global-banner');
        if (!b) return;
        if (!msg) { b.className = 'status-banner'; b.style.display = 'none'; b.textContent = ''; return; }
        b.className = 'status-banner ' + (isError ? 'error' : 'success');
        b.textContent = msg;
        b.style.display = 'block';
    }

    function showFormError(msg, isSuccess) {
        var b = document.getElementById('mentor-fb-error');
        if (!b) return;
        if (!msg) { b.className = 'status-banner'; b.style.display = 'none'; b.textContent = ''; return; }
        b.className = 'status-banner ' + (isSuccess ? 'success' : 'error');
        b.textContent = msg;
        b.style.display = 'block';
    }

    function renderStudentsList() {
        var host = document.getElementById('mentor-students-list');
        var countEl = document.getElementById('assigned-students-count');
        if (countEl) countEl.textContent = String(students.length);
        if (!host) return;
        host.textContent = '';

        if (!students.length) {
            var empty = el('div', { style: 'padding:18px 12px; text-align:center; color:var(--muted); font-size:13px; background:var(--bg-inset); border-radius:8px; border:1px dashed var(--border);' },
                'No students are currently assigned to your mentor profile.');
            host.appendChild(empty);
            return;
        }

        students.forEach(function(st) {
            var btn = el('button', {
                type: 'button',
                className: 'student-item' + (st.student_id === selectedStudentId ? ' active' : ''),
                'data-student-id': String(st.student_id)
            });
            btn.appendChild(el('div', { className: 'student-name' }, st.display_name || ('Student #' + st.student_id)));
            var metaParts = [];
            if (st.target_exam) metaParts.push(st.target_exam);
            if (st.academic_class) metaParts.push('Class ' + st.academic_class);
            metaParts.push(st.email || '');
            btn.appendChild(el('div', { className: 'student-meta' }, metaParts.filter(Boolean).join(' \u00b7 ')));

            var badges = el('div', { style: 'display:flex; gap:6px; flex-wrap:wrap;' });
            if (st.has_shared_review) {
                if (st.needs_feedback) {
                    badges.appendChild(el('span', { className: 'badge badge-amber' }, 'Shared ' + st.latest_shared_week_key + ' \u00b7 Needs Feedback'));
                } else {
                    badges.appendChild(el('span', { className: 'badge badge-green' }, 'Shared ' + st.latest_shared_week_key + ' \u00b7 Reviewed'));
                }
            } else {
                badges.appendChild(el('span', { className: 'badge badge-muted' }, 'No Shared Review Yet'));
            }
            if (st.open_doubts_count > 0) {
                badges.appendChild(el('span', { className: 'badge badge-gold' }, st.open_doubts_count + ' Open Doubt' + (st.open_doubts_count === 1 ? '' : 's')));
            }
            btn.appendChild(badges);

            btn.addEventListener('click', function() {
                loadStudentDetail(st.student_id, '');
            });
            host.appendChild(btn);
        });
    }

    function fetchAssignedStudents(preserveSelection) {
        return fetch('/wp-json/cnm-dashboard/v1/mentoring/mentor/students', {
            headers: { 'X-WP-Nonce': nonce }
        })
        .then(function(res) {
            return res.json().then(function(d) { return { ok: res.ok, status: res.status, data: d }; });
        })
        .then(function(r) {
            if (!r.ok || !r.data || !r.data.success) {
                showGlobalBanner((r.data && r.data.message) || 'Could not load assigned students.', true);
                return;
            }
            students = r.data.students || [];
            renderStudentsList();
            if (preserveSelection && selectedStudentId) {
                loadStudentDetail(selectedStudentId, selectedWeekKey);
            } else if (!selectedStudentId && students.length > 0) {
                loadStudentDetail(students[0].student_id, '');
            }
        })
        .catch(function() {
            showGlobalBanner('Network error loading assigned students.', true);
        });
    }

    function loadStudentDetail(studentId, weekKey, retryCount) {
        var attempt = retryCount || 0;
        selectedStudentId = studentId;
        renderStudentsList();
        showGlobalBanner('', false);

        var url = '/wp-json/cnm-dashboard/v1/mentoring/mentor/students/' + studentId;
        if (weekKey) url += '?week_key=' + encodeURIComponent(weekKey);

        fetch(url, { headers: { 'X-WP-Nonce': nonce } })
        .then(function(res) {
            return res.json().then(function(d) { return { ok: res.ok, status: res.status, data: d }; });
        })
        .then(function(r) {
            if (!r.ok || !r.data || !r.data.success) {
                showGlobalBanner((r.data && r.data.message) || 'Access denied or failed to load student workspace.', true);
                return;
            }
            currentDetail = r.data;
            selectedWeekKey = currentDetail.active_week_key || '';
            renderStudentWorkspace(currentDetail);
        })
        .catch(function() {
            if (attempt < 2) {
                setTimeout(function() {
                    loadStudentDetail(studentId, weekKey, attempt + 1);
                }, 250);
                return;
            }
            showGlobalBanner('Network error loading student workspace.', true);
        });
    }

    function renderStudentWorkspace(detail) {
        document.getElementById('mentor-empty-selection').style.display = 'none';
        var ws = document.getElementById('mentor-active-workspace');
        ws.style.display = 'flex';

        var st = detail.student || {};
        document.getElementById('detail-student-name').textContent = st.display_name || ('Student #' + st.student_id);
        var metaBits = ['ASSIGNED STUDENT'];
        if (st.target_exam) metaBits.push(st.target_exam);
        if (st.academic_class) metaBits.push('CLASS ' + st.academic_class);
        document.getElementById('detail-student-meta').textContent = metaBits.join(' \u00b7 ');

        // Week selector
        var weekSel = document.getElementById('mentor-week-select');
        weekSel.textContent = '';
        var weeks = Array.isArray(detail.shared_weeks) ? detail.shared_weeks.slice() : [];
        var hasActiveInList = weeks.some(function(w) { return w.week_key === detail.active_week_key; });
        if (!hasActiveInList && detail.active_week_key) {
            weeks.unshift({ week_key: detail.active_week_key, share_version: 0 });
        }
        weeks.forEach(function(w) {
            var label = w.week_key + (w.share_version > 0 ? (' (Shared v' + w.share_version + ')') : ' (No share yet)');
            var opt = el('option', { value: w.week_key }, label);
            if (w.week_key === detail.active_week_key) opt.selected = true;
            weekSel.appendChild(opt);
        });

        renderSharedReview(detail);
        renderSeparatedEvidence(detail.learning_evidence || {});
        renderContextualDoubts((detail.learning_evidence || {}).contextual_doubts || {});
        renderRewireShares(detail.student ? detail.student.student_id : selectedStudentId);
        renderFeedbackSection(detail);
    }

    function renderSharedReview(detail) {
        var heading = document.getElementById('shared-review-heading');
        var badge = document.getElementById('shared-review-badge');
        var body = document.getElementById('shared-review-body');
        body.textContent = '';

        var sr = detail.shared_review;
        heading.textContent = 'Weekly Review \u00b7 ' + (detail.active_week_key || '');

        if (!sr) {
            badge.className = 'badge badge-muted';
            badge.textContent = 'No Shared Review';
            var empty = el('div', {
                id: 'mentor-no-shared-review-notice',
                style: 'background:var(--bg-inset); border:1px dashed var(--border); border-radius:8px; padding:18px; color:var(--muted); font-size:13.5px;'
            }, 'This student has not deliberately shared a weekly review for ' + (detail.active_week_key || 'this week') + ' yet. Private student drafts remain private in the student workspace.');
            body.appendChild(empty);
            return;
        }

        badge.className = 'badge badge-green';
        badge.textContent = 'Shared Snapshot \u00b7 Version #' + sr.share_version + ' (' + sr.shared_at + ')';

        var snap = sr.snapshot || {};
        body.appendChild(el('div', { style: 'font-size:12px; color:var(--muted); margin-bottom:10px;' },
            'Immutable snapshot shared deliberately by the student. Later private draft edits do not alter this shared review unless the student explicitly shares a new version.'));

        var grid = el('div', { className: 'reflection-grid' });

        var b1 = el('div', { className: 'reflection-box' });
        b1.appendChild(el('div', { className: 'reflection-label' }, 'What Worked Well'));
        b1.appendChild(el('div', { className: 'reflection-text', id: 'shared-review-what-worked' }, snap.what_worked || '—'));
        grid.appendChild(b1);

        var b2 = el('div', { className: 'reflection-box' });
        b2.appendChild(el('div', { className: 'reflection-label' }, 'What Got in the Way'));
        b2.appendChild(el('div', { className: 'reflection-text', id: 'shared-review-obstacles' }, snap.what_got_in_way || '—'));
        grid.appendChild(b2);

        var b3 = el('div', { className: 'reflection-box' });
        b3.appendChild(el('div', { className: 'reflection-label' }, 'Planned Adjustments'));
        var adjs = Array.isArray(snap.adjustments) && snap.adjustments.length ? snap.adjustments.join('\n\u2022 ') : '—';
        b3.appendChild(el('div', { className: 'reflection-text', id: 'shared-review-adjustments' }, adjs !== '—' ? ('\u2022 ' + adjs) : '—'));
        grid.appendChild(b3);

        var b4 = el('div', { className: 'reflection-box' });
        b4.appendChild(el('div', { className: 'reflection-label' }, 'Question for Mentor'));
        b4.appendChild(el('div', { className: 'reflection-text', id: 'shared-review-question' }, snap.mentor_question || '—'));
        grid.appendChild(b4);

        body.appendChild(grid);

        // Privacy flags + Submitted Snapshot vs Subsequent Activity distinction
        var pFlags = sr.privacy_flags || {};
        var flagRow = el('div', { style: 'display:flex; gap:8px; flex-wrap:wrap; margin-top:12px;' });
        flagRow.appendChild(el('span', { className: 'badge ' + (pFlags.include_reflections !== false ? 'badge-green' : 'badge-muted') },
            pFlags.include_reflections !== false ? 'Personal Reflections Opted In' : 'Personal Reflections Kept Private'));
        flagRow.appendChild(el('span', { className: 'badge ' + (pFlags.include_distraction_notes ? 'badge-amber' : 'badge-muted') },
            pFlags.include_distraction_notes ? 'Distraction Notes Included' : 'Distraction Notes Excluded'));
        flagRow.appendChild(el('span', { className: 'badge badge-gold', id: 'shared-review-discussion-status' },
            'Discussion: ' + (sr.discussion_status === 'discussion_closed' ? 'Closed' : (sr.discussion_status === 'feedback_available' ? 'Feedback Available' : 'Awaiting Feedback'))));
        body.appendChild(flagRow);

        var subAct = detail.subsequent_activity || null;
        if (subAct) {
            var subBox = el('div', {
                id: 'mentor-subsequent-activity-box',
                style: 'margin-top:12px; background:var(--bg-inset); border:1px solid var(--border); border-left:3px solid var(--gold); border-radius:8px; padding:12px 14px; font-size:12.5px;'
            });
            subBox.appendChild(el('strong', { style: 'display:block; color:var(--gold); margin-bottom:4px;' },
                'Submitted Snapshot vs Subsequent Activity (Since ' + (subAct.since_shared_at || sr.shared_at) + ')'));
            subBox.appendChild(el('div', { style: 'color:var(--text);' },
                (subAct.note || 'Subsequent activity is distinguished from the submitted review snapshot.') +
                ' \u2014 New tasks completed since share: ' + (subAct.new_completed_tasks_count || 0) +
                ' \u00b7 New practice attempts: ' + (subAct.new_practice_attempts_count || 0) +
                ' \u00b7 New focus sessions: ' + (subAct.new_focus_sessions_count || 0) + ' (' + (subAct.new_focus_minutes || 0) + 'm).'));
            body.appendChild(subBox);
        }

        // Discussion thread in Mentor Console
        var thread = Array.isArray(sr.discussion_thread) ? sr.discussion_thread : [];
        var discWrap = el('div', {
            id: 'mentor-discussion-thread-box',
            style: 'margin-top:12px; background:var(--bg-inset); border:1px solid var(--border); border-radius:8px; padding:12px 14px;'
        });
        discWrap.appendChild(el('div', { className: 'reflection-label' }, 'Contextual Review Discussion Thread'));
        var threadList = el('div', { id: 'mentor-thread-messages-list' });
        if (thread.length) {
            thread.forEach(function(msg) {
                var item = el('div', { style: 'font-size:12.5px; padding:6px 0; border-bottom:1px solid var(--border);' });
                item.appendChild(el('strong', { style: 'color:var(--gold);' }, (msg.author_name || msg.author_role || 'Participant') + ' (' + (msg.created_at || '') + '): '));
                item.appendChild(el('span', null, msg.message || ''));
                threadList.appendChild(item);
            });
        } else {
            threadList.appendChild(el('div', { style: 'font-size:12px; color:var(--muted);' }, 'No follow-up discussion messages yet.'));
        }
        discWrap.appendChild(threadList);

        // Discussion Thread Inline Reply Input
        var replyBox = el('div', { style: 'margin-top:12px; display:flex; gap:8px; flex-wrap:wrap;' });
        var replyInput = el('input', {
            type: 'text',
            id: 'mentor-disc-reply-input',
            className: 'field-input',
            placeholder: 'Write follow-up guidance for student...',
            style: 'flex:1; min-width:200px; min-height:44px;'
        });
        var replyBtn = el('button', {
            type: 'button',
            id: 'mentor-disc-reply-btn',
            className: 'btn btn-primary',
            style: 'min-height:44px; white-space:nowrap;'
        }, 'Reply to Student');
        var replyStatus = el('div', {
            id: 'mentor-disc-reply-status',
            role: 'alert',
            'aria-live': 'polite',
            style: 'margin-top:8px; font-size:12.5px; display:none;'
        });
        var discActionStorageKey = 'cnm_mentor_disc_aid_' + String(sr.share_id || '0');
        replyInput.addEventListener('input', function() {
            try { window.sessionStorage.removeItem(discActionStorageKey); } catch (e) {}
            replyStatus.style.display = 'none';
        });
        replyBtn.addEventListener('click', function() {
            var txt = replyInput.value.trim();
            if (!txt) {
                replyStatus.style.display = 'block';
                replyStatus.style.color = '#fbbf24';
                replyStatus.textContent = 'Please enter a message before sending.';
                return;
            }
            var actionId = '';
            try {
                var saved = JSON.parse(window.sessionStorage.getItem(discActionStorageKey) || 'null');
                if (saved && saved.txt === txt && saved.aid) {
                    actionId = saved.aid;
                }
            } catch (e) {}
            if (!actionId) {
                actionId = 'disc_' + String(sr.share_id || '0') + '_' + Date.now() + '_' + Math.random().toString(36).slice(2, 8);
                try { window.sessionStorage.setItem(discActionStorageKey, JSON.stringify({ txt: txt, aid: actionId })); } catch (e) {}
            }
            replyBtn.disabled = true;
            replyStatus.style.display = 'none';
            fetch('/wp-json/cnm-dashboard/v1/mentoring/mentor/reviews/' + encodeURIComponent(sr.share_id) + '/discussion', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
                body: JSON.stringify({ message: txt, action_id: actionId })
            }).then(function(r) {
                return r.json().catch(function() { return {}; }).then(function(data) {
                    return { ok: r.ok, status: r.status, data: data };
                });
            }).then(function(res) {
                replyBtn.disabled = false;
                var payload = res.data || {};
                if (res.ok && payload.status !== 'error' && payload.success !== false) {
                    try { window.sessionStorage.removeItem(discActionStorageKey); } catch (e) {}
                    replyInput.value = '';
                    var newItem = el('div', { style: 'font-size:12.5px; padding:6px 0; border-bottom:1px solid var(--border);' });
                    newItem.appendChild(el('strong', { style: 'color:var(--gold);' }, 'You (Mentor, Just now): '));
                    newItem.appendChild(el('span', null, txt));
                    threadList.appendChild(newItem);
                    replyStatus.style.display = 'block';
                    replyStatus.style.color = '#34d399';
                    replyStatus.textContent = 'Reply sent to student.';
                } else {
                    replyStatus.style.display = 'block';
                    replyStatus.style.color = '#f87171';
                    replyStatus.textContent = 'Could not post reply: ' + (payload.message || payload.error || ('HTTP ' + res.status));
                }
            }).catch(function() {
                replyBtn.disabled = false;
                replyStatus.style.display = 'block';
                replyStatus.style.color = '#f87171';
                replyStatus.textContent = 'Network error posting reply. Click Reply again to retry safely.';
            });
        });
        replyBox.appendChild(replyInput);
        replyBox.appendChild(replyBtn);
        discWrap.appendChild(replyBox);
        discWrap.appendChild(replyStatus);

        body.appendChild(discWrap);
    }

    function renderRewireShares(studentId) {
        var badge = document.getElementById('mentor-rewire-badge');
        var host = document.getElementById('mentor-rewire-shares-body');
        if (!host || !studentId) return;
        host.textContent = 'Loading shared REWIRE contracts...';

        fetch('/wp-json/cnm-dashboard/v1/rewire/mentor-shares?student_id=' + encodeURIComponent(studentId), {
            credentials: 'same-origin',
            headers: { 'X-WP-Nonce': nonce }
        })
        .then(function(res) {
            return res.json().catch(function() { return {}; }).then(function(data) {
                return { ok: res.ok, data: data };
            });
        })
        .then(function(resp) {
            host.textContent = '';
            var res = resp.data || {};
            var shares = (resp.ok && res && res.data && Array.isArray(res.data.shares))
                ? res.data.shares
                : ((resp.ok && res && Array.isArray(res.data)) ? res.data : []);
            if (!shares.length) {
                if (badge) { badge.className = 'badge badge-muted'; badge.textContent = 'No Shares'; }
                host.appendChild(el('div', {
                    style: 'background: var(--bg-inset); border: 1px dashed var(--border); border-radius: 8px; padding: 16px; color: var(--muted); font-size: 13px;'
                }, 'This student has not shared any REWIRE study contracts or mental armor snapshots yet.'));
                return;
            }
            if (badge) { badge.className = 'badge badge-green'; badge.textContent = shares.length + ' Shared Snapshot' + (shares.length > 1 ? 's' : ''); }
            shares.forEach(function(sh) {
                var card = el('div', {
                    style: 'background: var(--bg-inset); border: 1px solid var(--border); border-radius: 8px; padding: 14px; margin-bottom: 12px;'
                });
                var topRow = el('div', { style: 'display: flex; justify-content: space-between; align-items: baseline; gap: 8px; flex-wrap: wrap; margin-bottom: 8px;' });
                topRow.appendChild(el('strong', { style: 'color: var(--gold); font-size: 13.5px;' }, 'Snapshot v' + (sh.share_version || sh.version || 1) + ' · ' + (sh.shared_at || sh.created_at || 'Recently')));
                topRow.appendChild(el('span', { className: 'badge ' + (sh.status === 'revoked' ? 'badge-muted' : 'badge-green') }, sh.status === 'revoked' ? 'Revoked' : 'Active Share'));
                card.appendChild(topRow);

                if (sh.student_note) {
                    var noteBox = el('div', { style: 'font-size: 12.5px; color: var(--text); margin-bottom: 8px;' });
                    noteBox.appendChild(el('strong', null, 'Student note: '));
                    noteBox.appendChild(el('span', null, String(sh.student_note)));
                    card.appendChild(noteBox);
                }

                var snap = sh.snapshot || {};
                var snapSections = (snap && typeof snap.sections === 'object' && snap.sections) ? snap.sections : snap;
                var cocSection = snapSections.circle_of_control || null;
                if (cocSection) {
                    var coc = el('div', { style: 'font-size: 12.5px; margin-bottom: 6px;' });
                    coc.appendChild(el('strong', null, 'Circle of Control: '));
                    if (Array.isArray(cocSection.worries) && cocSection.worries.length) {
                        var grouped = { control: [], influence: [], outside: [] };
                        cocSection.worries.forEach(function(w) {
                            var b = (w && w.bucket && grouped[w.bucket]) ? w.bucket : 'control';
                            var label = (w && (w.text || w.worry || w.title)) ? String(w.text || w.worry || w.title) : '';
                            if (label) grouped[b].push(label);
                        });
                        var parts = [];
                        if (grouped.control.length) parts.push('In control: ' + grouped.control.join(', '));
                        if (grouped.influence.length) parts.push('Influence: ' + grouped.influence.join(', '));
                        if (grouped.outside.length) parts.push('Outside: ' + grouped.outside.join(', '));
                        coc.appendChild(el('span', { style: 'color: var(--text);' }, parts.length ? parts.join(' | ') : 'None listed'));
                    } else if (Array.isArray(cocSection.in_my_control)) {
                        coc.appendChild(el('span', { style: 'color: var(--text);' }, cocSection.in_my_control.join(', ') || 'None listed'));
                    } else {
                        coc.appendChild(el('span', { style: 'color: var(--muted);' }, 'None listed'));
                    }
                    card.appendChild(coc);
                }
                var studyBugs = Array.isArray(snapSections.study_bugs) ? snapSections.study_bugs : (Array.isArray(snap.study_bugs) ? snap.study_bugs : []);
                if (studyBugs.length) {
                    var bugs = el('div', { style: 'font-size: 12.5px; margin-top: 6px;' });
                    bugs.appendChild(el('strong', null, 'Tracked Study Bugs (' + studyBugs.length + '): '));
                    var bugList = studyBugs.map(function(b) { return (b.title || b.pattern || 'Pattern') + ' [' + (b.status || 'open') + ']'; }).join(' · ');
                    bugs.appendChild(el('span', { style: 'color: var(--muted);' }, bugList));
                    card.appendChild(bugs);
                }
                host.appendChild(card);
            });
        })
        .catch(function() {
            if (badge) { badge.className = 'badge badge-muted'; badge.textContent = 'Unavailable'; }
            host.textContent = 'Could not load REWIRE snapshots.';
        });
    }

    function renderSeparatedEvidence(ev) {
        // A. Independent Practice
        var indHost = document.getElementById('evidence-independent-body');
        indHost.textContent = '';
        var ind = ev.independent_practice || {};
        var indMetrics = el('div', { className: 'metric-row' });
        var m1 = el('div', { className: 'metric-box' });
        m1.appendChild(el('div', { className: 'metric-label' }, 'Independently Solved'));
        m1.appendChild(el('div', { className: 'metric-val', id: 'metric-ind-solved', style: 'color:var(--green);' }, ind.independently_solved_questions || 0));
        indMetrics.appendChild(m1);

        var m2 = el('div', { className: 'metric-box' });
        m2.appendChild(el('div', { className: 'metric-label' }, 'Reassessments Passed'));
        m2.appendChild(el('div', { className: 'metric-val', id: 'metric-reassess-passed' },
            (ind.reassessments_passed_independently || 0) + ' / ' + ((ind.reassessments_passed_independently || 0) + (ind.reassessments_pending_or_scheduled || 0))));
        indMetrics.appendChild(m2);
        indHost.appendChild(indMetrics);

        var attempts = Array.isArray(ind.recent_practice_attempts) ? ind.recent_practice_attempts : [];
        if (attempts.length) {
            var attList = el('div', { style: 'margin-top:8px; display:flex; flex-direction:column; gap:6px;' });
            attempts.slice(0, 4).forEach(function(a) {
                attList.appendChild(el('div', { style: 'font-size:12px; background:var(--bg-inset); padding:8px; border-radius:6px; border:1px solid var(--border);' },
                    a.lesson_title + ' (Attempt #' + a.attempt_number + '): ' + a.independently_solved + '/' + a.total_questions + ' solved independently'));
            });
            indHost.appendChild(attList);
        } else {
            indHost.appendChild(el('div', { style: 'font-size:12px; color:var(--muted); margin-top:6px;' }, 'No completed practice attempts recorded yet.'));
        }

        // B. Assisted & Solution-Viewed Activity
        var asstHost = document.getElementById('evidence-assisted-body');
        asstHost.textContent = '';
        var asst = ev.assisted_activity || {};
        var asstMetrics = el('div', { className: 'metric-row' });
        var am1 = el('div', { className: 'metric-box' });
        am1.appendChild(el('div', { className: 'metric-label' }, 'Hint-Assisted Questions'));
        am1.appendChild(el('div', { className: 'metric-val', id: 'metric-hint-assisted', style: 'color:var(--amber);' }, asst.hint_assisted_questions || 0));
        asstMetrics.appendChild(am1);

        var am2 = el('div', { className: 'metric-box' });
        am2.appendChild(el('div', { className: 'metric-label' }, 'Solution Viewed'));
        am2.appendChild(el('div', { className: 'metric-val', id: 'metric-solution-viewed', style: 'color:var(--amber);' }, asst.solution_viewed_questions || 0));
        asstMetrics.appendChild(am2);
        asstHost.appendChild(asstMetrics);

        asstHost.appendChild(el('div', { style: 'font-size:12px; color:var(--muted); margin-top:8px;' },
            'Skipped independent attempt before reveal: ' + (asst.bypassed_attempt_events || 0) + ' time(s).'));

        // C. Self-Reported Study Execution
        var srHost = document.getElementById('evidence-self-reported-body');
        srHost.textContent = '';
        var srExec = ev.self_reported_execution || {};
        var srMetrics = el('div', { className: 'metric-row' });
        var sm1 = el('div', { className: 'metric-box' });
        sm1.appendChild(el('div', { className: 'metric-label' }, 'Completed (Self-Reported)'));
        sm1.appendChild(el('div', { className: 'metric-val', id: 'metric-self-reported-done', style: 'color:var(--blue);' },
            (srExec.self_reported_completed_tasks || 0) + ' / ' + (srExec.scheduled_tasks || 0)));
        srMetrics.appendChild(sm1);

        var sm2 = el('div', { className: 'metric-box' });
        sm2.appendChild(el('div', { className: 'metric-label' }, 'Planned Time (' + (srExec.week_key || '') + ')'));
        sm2.appendChild(el('div', { className: 'metric-val' }, (srExec.recorded_hours || 0) + 'h'));
        srMetrics.appendChild(sm2);
        srHost.appendChild(srMetrics);

        var srTasks = Array.isArray(srExec.tasks) ? srExec.tasks : [];
        if (srTasks.length) {
            var tList = el('div', { style: 'margin-top:8px; display:flex; flex-direction:column; gap:6px;' });
            srTasks.slice(0, 5).forEach(function(t) {
                var prefix = t.is_completed ? '\u2713 [Self-reported Done] ' : '\u25cb [Planned] ';
                tList.appendChild(el('div', { style: 'font-size:12px; background:var(--bg-inset); padding:8px; border-radius:6px; border:1px solid var(--border);' },
                    prefix + t.title + ' (' + t.subject + ', ' + t.duration_minutes + 'm) \u2014 Done means: ' + (t.completion_criterion || '—')));
            });
            srHost.appendChild(tList);
        } else {
            srHost.appendChild(el('div', { style: 'font-size:12px; color:var(--muted); margin-top:6px;' }, 'No planner tasks scheduled for this week.'));
        }
    }

    function renderContextualDoubts(doubtsBlock) {
        var host = document.getElementById('mentor-doubts-body');
        host.textContent = '';
        var items = Array.isArray(doubtsBlock.items) ? doubtsBlock.items : [];
        if (!items.length) {
            host.appendChild(el('div', { style: 'font-size:13px; color:var(--muted);' },
                'No contextual lecture or practice-question doubts submitted by this student yet.'));
            return;
        }
        var list = el('div', { style: 'display:flex; flex-direction:column; gap:8px;' });
        items.forEach(function(d) {
            var row = el('div', {
                className: 'mentor-doubt-row',
                'data-doubt-id': String(d.id),
                style: 'display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; background:var(--bg-inset); border:1px solid var(--border); border-radius:8px; padding:10px 14px;'
            });
            var left = el('div');
            left.appendChild(el('strong', { style: 'font-size:13.5px; display:block;' }, d.title));
            left.appendChild(el('div', { style: 'font-size:12px; color:var(--muted); margin-top:2px;' },
                d.lesson_title + ' \u00b7 ' + d.reference_label + ' \u00b7 Status: ' + d.status + ' (' + d.replies_count + ' replies)'));
            row.appendChild(left);

            var link = el('a', {
                href: d.doubt_desk_url || '/admin/doubts',
                className: 'btn mentor-open-doubt-link',
                style: 'min-height:34px; padding:6px 12px; font-size:12px;'
            }, 'Open in Doubt Desk \u2192');
            row.appendChild(link);
            list.appendChild(row);
        });
        host.appendChild(list);
    }

    function setFeedbackFormLocked(locked, payload) {
        var ids = ['mentor-fb-text', 'mentor-action-title', 'mentor-action-subject', 'mentor-action-type', 'mentor-action-duration', 'mentor-action-date', 'mentor-action-criterion'];
        if (payload) {
            document.getElementById('mentor-fb-text').value = payload.feedback_text || '';
            var sa = payload.suggested_action || {};
            document.getElementById('mentor-action-title').value = sa.title || '';
            document.getElementById('mentor-action-subject').value = sa.subject || 'Physics';
            document.getElementById('mentor-action-type').value = sa.task_type || 'Practice';
            document.getElementById('mentor-action-duration').value = String(sa.duration_minutes || 35);
            document.getElementById('mentor-action-date').value = sa.target_date || boot.today;
            document.getElementById('mentor-action-criterion').value = sa.completion_criterion || '';
        }
        ids.forEach(function(id) {
            var node = document.getElementById(id);
            if (!node) return;
            if (node.tagName.toLowerCase() === 'select') node.disabled = !!locked;
            else node.readOnly = !!locked;
        });
        var discardBtn = document.getElementById('btn-discard-pending-feedback');
        if (discardBtn) discardBtn.style.display = locked ? 'inline-flex' : 'none';
    }

    function renderFeedbackSection(detail) {
        var listHost = document.getElementById('mentor-existing-feedback-list');
        var gate = document.getElementById('mentor-feedback-unshared-gate');
        var form = document.getElementById('mentor-feedback-form');
        var btnSubmit = document.getElementById('btn-submit-mentor-feedback');
        listHost.textContent = '';
        showFormError('', false);

        var history = Array.isArray(detail.feedback_history) ? detail.feedback_history : [];
        if (history.length) {
            var wrap = el('div', { style: 'display:flex; flex-direction:column; gap:10px;' });
            history.forEach(function(fb) {
                var card = el('div', {
                    className: 'mentor-sent-feedback-card',
                    'data-feedback-id': String(fb.id),
                    style: 'background:var(--bg-inset); border:1px solid var(--border); border-radius:8px; padding:12px 14px;'
                });
                var head = el('div', { style: 'display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:6px; flex-wrap:wrap;' });
                head.appendChild(el('strong', { style: 'font-size:13px; color:var(--gold);' }, 'Sent by ' + (fb.mentor_name || 'Mentor') + ' \u00b7 ' + fb.created_at));
                head.appendChild(el('span', { className: 'badge ' + (fb.is_added_to_plan ? 'badge-green' : 'badge-muted') },
                    fb.is_added_to_plan ? ('\u2713 Added to Student Planner (' + (fb.scheduled_task ? fb.scheduled_task.scheduled_date : '') + ')') : 'Awaiting Student Add-to-Plan'));
                card.appendChild(head);
                card.appendChild(el('div', { style: 'font-size:13px; white-space:pre-wrap; margin-bottom:8px;' }, fb.feedback_text));
                var sa = fb.suggested_action || {};
                card.appendChild(el('div', { style: 'font-size:12px; color:var(--muted); border-top:1px solid var(--border); padding-top:6px;' },
                    'Suggested Action: ' + sa.title + ' (' + sa.subject + ', ' + sa.duration_minutes + 'm) \u2014 Done means: ' + sa.completion_criterion));
                wrap.appendChild(card);
            });
            listHost.appendChild(wrap);
        }

        if (!detail.shared_review) {
            gate.style.display = 'block';
            form.style.display = 'none';
            return;
        }

        gate.style.display = 'none';
        form.style.display = 'block';
        var shareId = detail.shared_review.id;
        document.getElementById('mentor-fb-share-id').value = String(shareId);

        var pending = getPendingFeedback(shareId);
        if (pending) {
            setFeedbackFormLocked(true, pending.payload);
            btnSubmit.textContent = '\u21bb Retry Sending Feedback';
            showFormError('Unresolved feedback submission preserved. Click "Retry Sending Feedback" to resend your exact original feedback and suggested action without duplicates.', false);
        } else {
            setFeedbackFormLocked(false, null);
            btnSubmit.textContent = 'Send Feedback & Suggested Action';
        }
    }

    function collectFeedbackPayload() {
        var clarInput = document.getElementById('mentor-fb-clarification');
        return {
            feedback_text: document.getElementById('mentor-fb-text').value.trim(),
            clarification_question: clarInput ? clarInput.value.trim() : '',
            suggested_action: {
                title: document.getElementById('mentor-action-title').value.trim(),
                subject: document.getElementById('mentor-action-subject').value,
                task_type: document.getElementById('mentor-action-type').value,
                duration_minutes: parseInt(document.getElementById('mentor-action-duration').value, 10) || 35,
                target_date: document.getElementById('mentor-action-date').value || boot.today,
                completion_criterion: document.getElementById('mentor-action-criterion').value.trim()
            }
        };
    }

    document.getElementById('mentor-week-select').addEventListener('change', function(e) {
        if (selectedStudentId) {
            loadStudentDetail(selectedStudentId, e.target.value);
        }
    });

    document.getElementById('btn-refresh-mentoring').addEventListener('click', function() {
        fetchAssignedStudents(true);
    });

    document.getElementById('btn-discard-pending-feedback').addEventListener('click', function() {
        var shareId = parseInt(document.getElementById('mentor-fb-share-id').value, 10) || 0;
        if (shareId) clearPendingFeedback(shareId);
        setFeedbackFormLocked(false, null);
        document.getElementById('btn-submit-mentor-feedback').textContent = 'Send Feedback & Suggested Action';
        showFormError('', false);
    });

    document.getElementById('btn-submit-mentor-feedback').addEventListener('click', function() {
        var btn = document.getElementById('btn-submit-mentor-feedback');
        if (btn.disabled) return;
        var shareId = parseInt(document.getElementById('mentor-fb-share-id').value, 10) || 0;
        if (!shareId) return;

        var existing = getPendingFeedback(shareId);
        var basePayload = existing ? existing.payload : collectFeedbackPayload();
        var pending = ensurePendingFeedback(shareId, basePayload);
        var locked = pending.payload;

        setFeedbackFormLocked(true, locked);
        btn.disabled = true;
        btn.textContent = 'Saving Feedback...';
        showFormError('', false);

        fetch('/wp-json/cnm-dashboard/v1/mentoring/mentor/reviews/' + shareId + '/feedback', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
            body: JSON.stringify({
                action_id: pending.actionId,
                feedback_text: locked.feedback_text,
                clarification_question: locked.clarification_question || '',
                suggested_action: locked.suggested_action
            })
        })
        .then(function(res) {
            return res.json().then(function(d) { return { ok: res.ok, status: res.status, data: d }; });
        })
        .then(function(r) {
            btn.disabled = false;
            var d = r.data || {};
            if (r.ok && d.success && d.feedback) {
                clearPendingFeedback(shareId);
                if (currentDetail) {
                    var existingHist = Array.isArray(currentDetail.feedback_history) ? currentDetail.feedback_history.slice() : [];
                    var filteredHist = existingHist.filter(function(item) { return Number(item.id) !== Number(d.feedback.id); });
                    currentDetail.feedback_history = [d.feedback].concat(filteredHist);
                    renderFeedbackSection(currentDetail);
                }
                setFeedbackFormLocked(false, {
                    feedback_text: '',
                    suggested_action: {
                        title: '',
                        subject: 'Physics',
                        task_type: 'Practice',
                        duration_minutes: 35,
                        target_date: boot.today,
                        completion_criterion: ''
                    }
                });
                btn.textContent = 'Send Feedback & Suggested Action';
                showFormError('\u2713 Feedback and suggested next action saved for student.', true);
                fetchAssignedStudents(true);
                return;
            }

            if (r.status >= 400 && r.status < 500) {
                clearPendingFeedback(shareId);
                setFeedbackFormLocked(false, null);
                btn.textContent = 'Send Feedback & Suggested Action';
                showFormError(d.message || d.error || 'Could not save feedback.', false);
            } else {
                btn.textContent = '\u21bb Retry Sending Feedback';
                showFormError((d.message || 'Server error while saving feedback.') + ' Original feedback is locked for safe retry.', false);
            }
        })
        .catch(function() {
            btn.disabled = false;
            btn.textContent = '\u21bb Retry Sending Feedback';
            showFormError('Network error: feedback confirmation was not received. Click "Retry Sending Feedback" to resend without duplicates.', false);
        });
    });

    // Boot initial view
    renderStudentsList();
    if (students.length > 0) {
        loadStudentDetail(students[0].student_id, '');
    }
})();
</script>
</body>
</html>

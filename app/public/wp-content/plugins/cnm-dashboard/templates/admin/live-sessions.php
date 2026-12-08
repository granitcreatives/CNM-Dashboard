<?php
/**
 * Admin Console: Live Sessions & Webinars Management
 */
if (!defined('ABSPATH')) exit;

$tutors = get_users(['role__in' => ['administrator', 'editor', 'author']]);
$restNonce = wp_create_nonce('wp_rest');
$activeTab = 'live-sessions';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CNM Admin — Live Sessions &amp; Webinars</title>
    <?php if (function_exists('cnm_enqueue_print_style')) { cnm_enqueue_print_style('css/cnm-design-tokens.css', 'cnm-design-tokens'); } ?>
</head>
<body class="cnm-admin-page">
<?php
include __DIR__ . '/nav-header.php';
?>
<div class="wrap cnm-live-admin-wrap cnm-u-x691db8 cnm-u-xc569e1 cnm-u-xb6c20a cnm-u-x1a1048">
    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-5 cnm-u-xf3b9ba cnm-u-x9800b6">
        <div>
            <h1 class="cnm-u-x7f0901 cnm-u-x6b1af0 cnm-u-m-0 cnm-u-xfbd013 cnm-u-flex cnm-u-items-center cnm-u-xa6798b">
                <span>📡</span> Live Sessions & Webinars Console
            </h1>
            <p class="cnm-u-xbd940d cnm-u-x648508 cnm-u-xeefff2">
                Schedule cohorts, manage external meeting links, monitor capacity, enforce program entitlements and record verified attendance.
            </p>
        </div>
        <div class="cnm-u-flex cnm-u-gap-2 cnm-u-items-center">
            <a href="<?php echo esc_url(site_url('/admin/batches')); ?>" class="cnm-u-xb575e9 cnm-u-color-primary cnm-u-x067d8a cnm-u-x398bc3 cnm-u-xb08f71 cnm-u-font-semi cnm-u-x8410c9 cnm-u-xbc605c">
                Manage Batches &amp; Timetables
            </a>
            <button type="button" id="btnToggleCreateForm" onclick="toggleCreateForm()" class="cnm-u-xb4ce68 cnm-u-xbbd2b8 cnm-u-x067d8a cnm-u-x3c4a19 cnm-u-xb08f71 cnm-u-font-bold cnm-u-x8410c9 cnm-u-xeefff2">
                + Schedule New Session
            </button>
        </div>
    </div>

    <!-- Provider Infrastructure & Capabilities Notice -->
    <div class="cnm-u-x92acff cnm-u-xd790d3 cnm-u-xfb77ce cnm-u-xb08f71 cnm-u-mb-6 cnm-u-x4762f0">
        <h4 class="cnm-u-x98fa46 cnm-u-xdf6710 cnm-u-font-bold cnm-u-x9952b5 cnm-u-flex cnm-u-items-center cnm-u-x63af93">
            <span>ℹ️</span> External Conferencing Infrastructure Notice
        </h4>
        <p class="cnm-u-m-0 cnm-u-x7a4594 cnm-u-xb4bcb9 cnm-u-xc09af2">
            Conferencing is managed through external providers (Google Meet, Zoom, MS Teams). 
            <strong>Explicit Provider Limitations:</strong> Native in-browser audio/video SDKs, automated cloud recording sync, and automated attendance webhooks are currently <em>unavailable</em>. Attendance must be marked explicitly via the staff roster below. Recordings and learning resources are published manually.
        </p>
    </div>

    <!-- Alert Banner -->
    <div id="adminLiveAlert" class="cnm-u-hidden cnm-u-xb5edc1 cnm-u-xb08f71 cnm-u-mb-5 cnm-u-xeefff2 cnm-u-font-semi"></div>

    <!-- Create Session Form (Collapsible) -->
    <div id="createSessionCard" class="cnm-u-hidden cnm-u-x3e542b cnm-u-x6d6765 cnm-u-x76ed9a cnm-u-x0acd09 cnm-u-mb-6 cnm-u-xe5ebf0" style="display: none;">
        <h3 class="cnm-u-xc31228 cnm-u-mb-4 cnm-u-xb87efa cnm-u-font-bold cnm-u-xfbd013">
            Schedule a Live Session or Masterclass
        </h3>
        <form id="createSessionForm" onsubmit="handleCreateSession(event)">
            <div class="cnm-u-grid cnm-u-x74e2d4 cnm-u-gap-4 cnm-u-mb-4">
                <div>
                    <label class="cnm-u-block cnm-u-x7a4594 cnm-u-font-bold cnm-u-x4feedf cnm-u-xd5f978">Session Title *</label>
                    <input type="text" id="cs_title" required placeholder="e.g. NEET Biology Rapid Autopsy & Problem Solving" class="cnm-u-w-full cnm-u-x966836 cnm-u-xb38aea cnm-u-xb08f71 cnm-u-xeefff2 cnm-u-x9da40e">
                </div>
                <div>
                    <label class="cnm-u-block cnm-u-x7a4594 cnm-u-font-bold cnm-u-x4feedf cnm-u-xd5f978">Target Program *</label>
                    <select id="cs_program" required class="cnm-u-w-full cnm-u-x966836 cnm-u-xb38aea cnm-u-xb08f71 cnm-u-xeefff2 cnm-u-x9da40e">
                        <option value="all">All Programs (Any Entitlement)</option>
                        <option value="rewire">REWIRE</option>
                        <option value="refocus">REFOCUS</option>
                        <option value="reconnect">RECONNECT</option>
                        <option value="reinforce">REINFORCE</option>
                        <option value="rise">RISE</option>
                    </select>
                </div>
                <div>
                    <label for="cs_batch" class="cnm-u-block cnm-u-x7a4594 cnm-u-font-bold cnm-u-x4feedf cnm-u-xd5f978">Cohort / Batch (Optional)</label>
                    <input type="text" id="cs_batch" list="cnmBatchesDatalist" placeholder="e.g. batch_neet_2026_a" class="cnm-u-w-full cnm-u-x966836 cnm-u-xb38aea cnm-u-xb08f71 cnm-u-xeefff2 cnm-u-x9da40e">
                    <datalist id="cnmBatchesDatalist">
                        <?php
                        $lsBatches = class_exists(\CNM\Dashboard\Services\Batch\BatchManagementService::class)
                            ? (new \CNM\Dashboard\Services\Batch\BatchManagementService())->listBatches()
                            : [];
                        foreach ($lsBatches as $bRow):
                        ?>
                            <option value="<?php echo esc_attr((string) ($bRow['batch_code'] ?? '')); ?>"><?php echo esc_html((string) ($bRow['title'] ?? '')); ?></option>
                        <?php endforeach; ?>
                    </datalist>
                </div>
            </div>

            <div class="cnm-u-grid cnm-u-xbbd9b2 cnm-u-gap-4 cnm-u-mb-4">
                <div>
                    <label class="cnm-u-block cnm-u-x7a4594 cnm-u-font-bold cnm-u-x4feedf cnm-u-xd5f978">Instructor / Tutor *</label>
                    <select id="cs_tutor" required class="cnm-u-w-full cnm-u-x966836 cnm-u-xb38aea cnm-u-xb08f71 cnm-u-xeefff2 cnm-u-x9da40e">
                        <?php foreach ($tutors as $t): ?>
                            <option value="<?php echo esc_attr($t->ID); ?>"><?php echo esc_html($t->display_name); ?> (#<?php echo esc_html($t->ID); ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="cnm-u-block cnm-u-x7a4594 cnm-u-font-bold cnm-u-x4feedf cnm-u-xd5f978">Meeting Provider *</label>
                    <select id="cs_provider" required class="cnm-u-w-full cnm-u-x966836 cnm-u-xb38aea cnm-u-xb08f71 cnm-u-xeefff2 cnm-u-x9da40e">
                        <option value="google_meet">Google Meet</option>
                        <option value="zoom">Zoom</option>
                        <option value="teams">Microsoft Teams</option>
                        <option value="external">External Meeting Link</option>
                    </select>
                </div>
                <div>
                    <label class="cnm-u-block cnm-u-x7a4594 cnm-u-font-bold cnm-u-x4feedf cnm-u-xd5f978">Max Capacity (0 = Unlimited)</label>
                    <input type="number" id="cs_capacity" value="0" min="0" class="cnm-u-w-full cnm-u-x966836 cnm-u-xb38aea cnm-u-xb08f71 cnm-u-xeefff2 cnm-u-x9da40e">
                </div>
            </div>

            <div class="cnm-u-grid cnm-u-x74e2d4 cnm-u-gap-4 cnm-u-mb-4">
                <div>
                    <label class="cnm-u-block cnm-u-x7a4594 cnm-u-font-bold cnm-u-x4feedf cnm-u-xd5f978">External Meeting URL *</label>
                    <input type="url" id="cs_link" required placeholder="https://meet.google.com/xyz-abc-def" class="cnm-u-w-full cnm-u-x966836 cnm-u-xb38aea cnm-u-xb08f71 cnm-u-xeefff2 cnm-u-x9da40e">
                </div>
                <div>
                    <label class="cnm-u-block cnm-u-x7a4594 cnm-u-font-bold cnm-u-x4feedf cnm-u-xd5f978">Meeting ID (Optional)</label>
                    <input type="text" id="cs_meeting_id" placeholder="xyz-abc-def" class="cnm-u-w-full cnm-u-x966836 cnm-u-xb38aea cnm-u-xb08f71 cnm-u-xeefff2 cnm-u-x9da40e">
                </div>
                <div>
                    <label class="cnm-u-block cnm-u-x7a4594 cnm-u-font-bold cnm-u-x4feedf cnm-u-xd5f978">Passcode (Optional)</label>
                    <input type="text" id="cs_passcode" placeholder="123456" class="cnm-u-w-full cnm-u-x966836 cnm-u-xb38aea cnm-u-xb08f71 cnm-u-xeefff2 cnm-u-x9da40e">
                </div>
            </div>

            <div class="cnm-u-grid cnm-u-xbbd9b2 cnm-u-gap-4 cnm-u-mb-4">
                <div>
                    <label class="cnm-u-block cnm-u-x7a4594 cnm-u-font-bold cnm-u-x4feedf cnm-u-xd5f978">Start Time *</label>
                    <input type="datetime-local" id="cs_start_time" required class="cnm-u-w-full cnm-u-x966836 cnm-u-xb38aea cnm-u-xb08f71 cnm-u-xeefff2 cnm-u-x9da40e">
                </div>
                <div>
                    <label class="cnm-u-block cnm-u-x7a4594 cnm-u-font-bold cnm-u-x4feedf cnm-u-xd5f978">End Time *</label>
                    <input type="datetime-local" id="cs_end_time" required class="cnm-u-w-full cnm-u-x966836 cnm-u-xb38aea cnm-u-xb08f71 cnm-u-xeefff2 cnm-u-x9da40e">
                </div>
                <div>
                    <label class="cnm-u-block cnm-u-x7a4594 cnm-u-font-bold cnm-u-x4feedf cnm-u-xd5f978">Source Timezone</label>
                    <select id="cs_timezone" class="cnm-u-w-full cnm-u-x966836 cnm-u-xb38aea cnm-u-xb08f71 cnm-u-xeefff2 cnm-u-x9da40e">
                        <option value="Asia/Kolkata">Asia/Kolkata (IST +05:30)</option>
                        <option value="UTC">UTC (+00:00)</option>
                        <option value="America/New_York">America/New_York (EST/EDT)</option>
                        <option value="Europe/London">Europe/London (GMT/BST)</option>
                    </select>
                </div>
            </div>

            <div class="cnm-u-mb-4">
                <label class="cnm-u-block cnm-u-x7a4594 cnm-u-font-bold cnm-u-x4feedf cnm-u-xd5f978">Description & Agenda</label>
                <textarea id="cs_description" rows="3" placeholder="Overview of topics, preparation notes, questions..." class="cnm-u-w-full cnm-u-x966836 cnm-u-xb38aea cnm-u-xb08f71 cnm-u-xeefff2 cnm-u-x9da40e"></textarea>
            </div>

            <div class="cnm-u-flex cnm-u-justify-end cnm-u-xa6798b">
                <button type="button" onclick="toggleCreateForm()" class="cnm-u-xb575e9 cnm-u-xd5f978 cnm-u-x067d8a cnm-u-x398bc3 cnm-u-xb08f71 cnm-u-font-semi cnm-u-x8410c9">Cancel</button>
                <button type="submit" id="btnSubmitCreateSession" class="cnm-u-x3044f5 cnm-u-xbbd2b8 cnm-u-x067d8a cnm-u-xb9ed00 cnm-u-xb08f71 cnm-u-font-bold cnm-u-x8410c9">Schedule Session</button>
            </div>
        </form>
    </div>

    <!-- Active Sessions Table -->
    <div class="cnm-u-x3e542b cnm-u-x6d6765 cnm-u-x76ed9a cnm-u-x9e7cc8 cnm-u-xe5ebf0">
        <div class="cnm-u-x401e6d cnm-u-xfe8036 cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-x92acff">
            <h3 class="cnm-u-m-0 cnm-u-xf11276 cnm-u-font-bold cnm-u-xfbd013">
                Active & Scheduled Live Sessions
            </h3>
            <div class="cnm-u-flex cnm-u-xa6798b">
                <select id="filterProgram" aria-label="Filter by Program" onchange="loadSessions()" class="cnm-u-x5d9a1b cnm-u-xb38aea cnm-u-x903ce3 cnm-u-x7a4594">
                    <option value="">All Programs</option>
                    <option value="rewire">REWIRE</option>
                    <option value="refocus">REFOCUS</option>
                    <option value="reconnect">RECONNECT</option>
                    <option value="reinforce">REINFORCE</option>
                    <option value="rise">RISE</option>
                </select>
                <button type="button" onclick="loadSessions()" class="cnm-u-x92acff cnm-u-xb38aea cnm-u-xd11d5c cnm-u-x903ce3 cnm-u-x7a4594 cnm-u-x8410c9 cnm-u-font-semi cnm-u-color-primary">🔄 Refresh</button>
            </div>
        </div>

        <div class="cnm-u-x42d445">
            <table id="tableLiveSessions" class="cnm-u-w-full cnm-u-x57b942 cnm-u-x26cef2 cnm-u-xeefff2">
                <thead>
                    <tr class="cnm-u-x92acff cnm-u-color-primary cnm-u-font-bold cnm-u-xfe8036">
                        <th class="cnm-u-xb5edc1">Session</th>
                        <th class="cnm-u-xb5edc1">Program / Batch</th>
                        <th class="cnm-u-xb5edc1">Tutor</th>
                        <th class="cnm-u-xb5edc1">Schedule & Timezone</th>
                        <th class="cnm-u-xb5edc1">Capacity / Registrations</th>
                        <th class="cnm-u-xb5edc1">Status</th>
                        <th class="cnm-u-xb5edc1 cnm-u-text-right">Actions</th>
                    </tr>
                </thead>
                <tbody id="sessionsTableBody">
                    <tr><td colspan="7" class="cnm-u-x0acd09 cnm-u-text-center cnm-u-x648508">Loading live sessions...</td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Cohort Batches Quick Overview -->
    <div class="cnm-u-x3e542b cnm-u-x6d6765 cnm-u-x76ed9a cnm-u-x9e7cc8 cnm-u-xe5ebf0 cnm-u-mt-4">
        <div class="cnm-u-x401e6d cnm-u-xfe8036 cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-x92acff">
            <h3 class="cnm-u-m-0 cnm-u-xf11276 cnm-u-font-bold cnm-u-xfbd013">
                Active Cohort Batches &amp; Faculty Allocation (<?php echo count($lsBatches ?? []); ?>)
            </h3>
            <a href="<?php echo esc_url(site_url('/admin/batches')); ?>" class="cnm-u-x92acff cnm-u-xb38aea cnm-u-xd11d5c cnm-u-x903ce3 cnm-u-x7a4594 cnm-u-x8410c9 cnm-u-font-semi cnm-u-color-primary">
                Open Full Batch &amp; Timetable Studio &rarr;
            </a>
        </div>
        <div class="cnm-u-x401e6d">
            <?php if (empty($lsBatches)): ?>
                <p class="cnm-u-m-0 cnm-u-x7a4594 cnm-u-x648508">No cohort batches configured yet. Use <a href="<?php echo esc_url(site_url('/admin/batches')); ?>" class="cnm-u-color-primary cnm-u-font-semi">Batches &amp; Timetables</a> to create cohorts, assign faculty, and set weekly timetable slots.</p>
            <?php else: ?>
                <div class="cnm-u-flex cnm-u-flex-wrap cnm-u-gap-2">
                    <?php foreach (array_slice($lsBatches, 0, 8) as $bItem): ?>
                        <div class="cnm-u-xb5edc1 cnm-u-xb08f71 cnm-u-x7a4594 cnm-u-x6d6765">
                            <strong><?php echo esc_html((string) ($bItem['batch_code'] ?? '')); ?></strong> &middot;
                            <?php echo esc_html((string) ($bItem['title'] ?? '')); ?>
                            (<?php echo (int) ($bItem['enrolled_count'] ?? 0); ?>/<?php echo (int) ($bItem['capacity'] ?? 0); ?> students &middot;
                            Faculty: <?php echo esc_html((string) ($bItem['lead_faculty_name'] ?? 'Unassigned')); ?> &middot;
                            <?php echo (int) ($bItem['slot_count'] ?? 0); ?> slots)
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Modal: Registration Roster & Attendance Marking -->
<div id="rosterModal" role="dialog" aria-modal="true" aria-labelledby="rosterModalTitle" class="cnm-u-hidden cnm-u-x8c08ae cnm-u-xc01d9c cnm-u-xa809d6 cnm-u-x865a05 cnm-u-items-center cnm-u-justify-center cnm-u-x027206">
    <div class="cnm-u-x3e542b cnm-u-x420aab cnm-u-x950cc1 cnm-u-xca5dea cnm-u-x3f1b1f cnm-u-flex cnm-u-flex-col cnm-u-x9e7cc8 cnm-u-x1427cf">
        <div class="cnm-u-x401e6d cnm-u-xfe8036 cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-x92acff">
            <div>
                <h3 id="rosterModalTitle" class="cnm-u-m-0 cnm-u-xb87efa cnm-u-x6b1af0 cnm-u-xfbd013">Session Roster & Attendance</h3>
                <span id="rosterModalSubtitle" class="cnm-u-x7a4594 cnm-u-x648508">Mark verified attendance separately from registration.</span>
            </div>
            <button type="button" aria-label="Close" onclick="closeRosterModal()" class="cnm-u-x44a448 cnm-u-x067d8a cnm-u-x253abc cnm-u-x8410c9 cnm-u-x648508">&times;</button>
        </div>
        <div id="rosterModalAlert" class="cnm-u-hidden cnm-u-xad4a3e cnm-u-x8ebf6e cnm-u-xb08f71 cnm-u-x7a4594 cnm-u-font-semi"></div>
        <div class="cnm-u-x401e6d cnm-u-xdb6e0e cnm-u-xee3d55">
            <table class="cnm-u-w-full cnm-u-x57b942 cnm-u-xeefff2">
                <thead>
                    <tr class="cnm-u-x92acff cnm-u-xb4bcb9 cnm-u-x1f459e">
                        <th class="cnm-u-x801160">Student</th>
                        <th class="cnm-u-x801160">Email / Mobile</th>
                        <th class="cnm-u-x801160">Registered At</th>
                        <th class="cnm-u-x801160 cnm-u-text-center">Attended?</th>
                        <th class="cnm-u-x801160">Duration (min)</th>
                        <th class="cnm-u-x801160">Notes</th>
                        <th class="cnm-u-x801160 cnm-u-text-right">Action</th>
                    </tr>
                </thead>
                <tbody id="rosterTableBody"></tbody>
            </table>
        </div>
        <div class="cnm-u-x885b48 cnm-u-xeb399c cnm-u-x92acff cnm-u-text-right">
            <button type="button" onclick="closeRosterModal()" class="cnm-u-xb575e9 cnm-u-xd5f978 cnm-u-x067d8a cnm-u-x398bc3 cnm-u-xb08f71 cnm-u-font-semi cnm-u-x8410c9">Close</button>
        </div>
    </div>
</div>

<!-- Modal: Edit / Reschedule Session -->
<div id="editModal" role="dialog" aria-modal="true" aria-labelledby="editModalTitle" class="cnm-u-hidden cnm-u-x8c08ae cnm-u-xc01d9c cnm-u-xa809d6 cnm-u-x865a05 cnm-u-items-center cnm-u-justify-center">
    <div class="cnm-u-x3e542b cnm-u-x420aab cnm-u-x950cc1 cnm-u-xb1285b cnm-u-x0acd09 cnm-u-x1427cf">
        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-4">
            <h3 id="editModalTitle" class="cnm-u-m-0 cnm-u-xb87efa cnm-u-font-bold cnm-u-xfbd013">Edit / Reschedule Session</h3>
            <button type="button" aria-label="Close" onclick="closeEditModal()" class="cnm-u-x44a448 cnm-u-x067d8a cnm-u-x253abc cnm-u-x6b9c27 cnm-u-x8410c9 cnm-u-x648508">&times;</button>
        </div>
        <input type="hidden" id="edit_session_id">
        <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-3 cnm-u-mb-4">
            <div>
                <label class="cnm-u-block cnm-u-xe9e0e4 cnm-u-font-bold cnm-u-mb-1 cnm-u-xb4bcb9">Title</label>
                <input type="text" id="edit_title" class="cnm-u-w-full cnm-u-xcb92ec cnm-u-xb38aea cnm-u-xb08f71 cnm-u-xeefff2 cnm-u-x9da40e">
            </div>
            <div class="cnm-u-grid cnm-u-x80ed41 cnm-u-gap-3">
                <div>
                    <label class="cnm-u-block cnm-u-xe9e0e4 cnm-u-font-bold cnm-u-mb-1 cnm-u-xb4bcb9">Start Time (UTC or ISO)</label>
                    <input type="datetime-local" id="edit_start_time" class="cnm-u-w-full cnm-u-xcb92ec cnm-u-xb38aea cnm-u-xb08f71 cnm-u-xeefff2 cnm-u-x9da40e">
                </div>
                <div>
                    <label class="cnm-u-block cnm-u-xe9e0e4 cnm-u-font-bold cnm-u-mb-1 cnm-u-xb4bcb9">End Time (UTC or ISO)</label>
                    <input type="datetime-local" id="edit_end_time" class="cnm-u-w-full cnm-u-xcb92ec cnm-u-xb38aea cnm-u-xb08f71 cnm-u-xeefff2 cnm-u-x9da40e">
                </div>
            </div>
            <div class="cnm-u-grid cnm-u-xf3e356 cnm-u-gap-3">
                <div>
                    <label class="cnm-u-block cnm-u-xe9e0e4 cnm-u-font-bold cnm-u-mb-1 cnm-u-xb4bcb9">Meeting Link</label>
                    <input type="url" id="edit_link" class="cnm-u-w-full cnm-u-xcb92ec cnm-u-xb38aea cnm-u-xb08f71 cnm-u-xeefff2 cnm-u-x9da40e">
                </div>
                <div>
                    <label class="cnm-u-block cnm-u-xe9e0e4 cnm-u-font-bold cnm-u-mb-1 cnm-u-xb4bcb9">Capacity</label>
                    <input type="number" id="edit_capacity" min="0" class="cnm-u-w-full cnm-u-xcb92ec cnm-u-xb38aea cnm-u-xb08f71 cnm-u-xeefff2 cnm-u-x9da40e">
                </div>
            </div>
        </div>
        <div class="cnm-u-flex cnm-u-justify-end cnm-u-xa6798b">
            <button type="button" onclick="closeEditModal()" class="cnm-u-xb575e9 cnm-u-xd5f978 cnm-u-x067d8a cnm-u-x398bc3 cnm-u-xb08f71 cnm-u-font-semi cnm-u-x8410c9">Cancel</button>
            <button type="button" id="btnSaveEditSession" onclick="submitEditSession()" class="cnm-u-xb4ce68 cnm-u-xbbd2b8 cnm-u-x067d8a cnm-u-xb9ed00 cnm-u-xb08f71 cnm-u-font-bold cnm-u-x8410c9">Save Changes</button>
        </div>
    </div>
</div>

<!-- Modal: Cancel Session -->
<div id="cancelModal" role="dialog" aria-modal="true" aria-labelledby="cancelModalTitle" class="cnm-u-hidden cnm-u-x8c08ae cnm-u-xc01d9c cnm-u-xa809d6 cnm-u-x865a05 cnm-u-items-center cnm-u-justify-center">
    <div class="cnm-u-x3e542b cnm-u-x420aab cnm-u-x950cc1 cnm-u-x72fca9 cnm-u-x0acd09 cnm-u-x1427cf">
        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-3">
            <h3 id="cancelModalTitle" class="cnm-u-m-0 cnm-u-xb87efa cnm-u-font-bold cnm-u-xe8f3aa">Cancel Live Session</h3>
            <button type="button" aria-label="Close" onclick="closeCancelModal()" class="cnm-u-x44a448 cnm-u-x067d8a cnm-u-x253abc cnm-u-x6b9c27 cnm-u-x8410c9 cnm-u-x648508">&times;</button>
        </div>
        <p class="cnm-u-xeefff2 cnm-u-xb4bcb9 cnm-u-xc31228">
            Cancelling this session will revoke joining links, suppress pending reminders, and stage WhatsApp cancellation notifications for all registered students.
        </p>
        <input type="hidden" id="cancel_session_id">
        <div class="cnm-u-mb-4">
            <label class="cnm-u-block cnm-u-x7a4594 cnm-u-font-bold cnm-u-x4feedf cnm-u-xd5f978">Cancellation Reason *</label>
            <textarea id="cancel_reason" rows="3" required placeholder="e.g. Instructor emergency, rescheduled to next week..." class="cnm-u-w-full cnm-u-x966836 cnm-u-xb38aea cnm-u-xb08f71 cnm-u-xeefff2 cnm-u-x9da40e"></textarea>
        </div>
        <div class="cnm-u-flex cnm-u-justify-end cnm-u-xa6798b">
            <button type="button" onclick="closeCancelModal()" class="cnm-u-xb575e9 cnm-u-xd5f978 cnm-u-x067d8a cnm-u-x398bc3 cnm-u-xb08f71 cnm-u-font-semi cnm-u-x8410c9">Keep Session</button>
            <button type="button" id="btnConfirmCancelSession" onclick="submitCancelSession()" class="cnm-u-xe51076 cnm-u-xbbd2b8 cnm-u-x067d8a cnm-u-xb9ed00 cnm-u-xb08f71 cnm-u-font-bold cnm-u-x8410c9">Confirm Cancellation</button>
        </div>
    </div>
</div>

<!-- Modal: Recording & Resources -->
<div id="recordingModal" role="dialog" aria-modal="true" aria-labelledby="recordingModalTitle" class="cnm-u-hidden cnm-u-x8c08ae cnm-u-xc01d9c cnm-u-xa809d6 cnm-u-x865a05 cnm-u-items-center cnm-u-justify-center">
    <div class="cnm-u-x3e542b cnm-u-x420aab cnm-u-x950cc1 cnm-u-xdc271c cnm-u-x0acd09 cnm-u-x1427cf">
        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-3">
            <h3 id="recordingModalTitle" class="cnm-u-m-0 cnm-u-xb87efa cnm-u-font-bold cnm-u-xfbd013">Publish Recording & Learning Resources</h3>
            <button type="button" aria-label="Close" onclick="closeRecordingModal()" class="cnm-u-x44a448 cnm-u-x067d8a cnm-u-x253abc cnm-u-x6b9c27 cnm-u-x8410c9 cnm-u-x648508">&times;</button>
        </div>
        <input type="hidden" id="rec_session_id">
        <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-3 cnm-u-mb-4">
            <div>
                <label class="cnm-u-block cnm-u-xe9e0e4 cnm-u-font-bold cnm-u-mb-1 cnm-u-xb4bcb9">Recording URL</label>
                <input type="url" id="rec_url" placeholder="https://drive.google.com/... or https://zoom.us/rec/..." class="cnm-u-w-full cnm-u-xcb92ec cnm-u-xb38aea cnm-u-xb08f71 cnm-u-xeefff2 cnm-u-x9da40e">
            </div>
            <div>
                <label class="cnm-u-block cnm-u-xe9e0e4 cnm-u-font-bold cnm-u-mb-1 cnm-u-xb4bcb9">Recording Passcode (Optional)</label>
                <input type="text" id="rec_passcode" placeholder="Passcode123" class="cnm-u-w-full cnm-u-xcb92ec cnm-u-xb38aea cnm-u-xb08f71 cnm-u-xeefff2 cnm-u-x9da40e">
            </div>
            <div>
                <label class="cnm-u-block cnm-u-xe9e0e4 cnm-u-font-bold cnm-u-mb-1 cnm-u-xb4bcb9">Resource Links (JSON array or one URL per line)</label>
                <textarea id="rec_resources" rows="3" placeholder='[{"title":"Class Notes PDF","url":"https://...","type":"pdf"}]' class="cnm-u-w-full cnm-u-xcb92ec cnm-u-xb38aea cnm-u-xb08f71 cnm-u-x7a4594 cnm-u-x9da40e"></textarea>
            </div>
        </div>
        <div class="cnm-u-flex cnm-u-justify-end cnm-u-xa6798b">
            <button type="button" onclick="closeRecordingModal()" class="cnm-u-xb575e9 cnm-u-xd5f978 cnm-u-x067d8a cnm-u-x398bc3 cnm-u-xb08f71 cnm-u-font-semi cnm-u-x8410c9">Cancel</button>
            <button type="button" id="btnSaveRecording" onclick="submitRecording()" class="cnm-u-x3044f5 cnm-u-xbbd2b8 cnm-u-x067d8a cnm-u-xb9ed00 cnm-u-xb08f71 cnm-u-font-bold cnm-u-x8410c9">Save & Publish</button>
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
        document.getElementById('sessionsTableBody').innerHTML = '<tr><td colspan="7" class="cnm-u-x872b66 cnm-u-x31981a">Failed to load sessions.</td></tr>';
    }
}

function renderSessionsTable(sessions) {
    var tbody = document.getElementById('sessionsTableBody');
    if (!tbody) return;
    if (!sessions || sessions.length === 0) {
        tbody.innerHTML = '<tr><td colspan="7" class="cnm-u-x0acd09 cnm-u-text-center cnm-u-x648508">No live sessions found.</td></tr>';
        return;
    }

    var html = '';
    sessions.forEach(function(s) {
        var statusCls = s.status === 'scheduled' ? 'is-scheduled' : ((s.status === 'live' || s.status === 'completed') ? 'is-active' : 'is-cancelled');
        var capText = s.capacity > 0 ? (s.registered_count + ' / ' + s.capacity) : (s.registered_count + ' (Unlimited)');
        if (s.is_full) capText += ' <span class="cnm-u-xe8f3aa cnm-u-xe9e0e4 cnm-u-font-bold">[FULL]</span>';

        html += '<tr class="cnm-u-xfe8036">' +
            '<td class="cnm-u-xb5edc1 cnm-u-font-bold cnm-u-xfbd013">' + escapeHtml(s.title) + '<div class="cnm-u-xe9e0e4 cnm-u-x648508 cnm-u-x1c653f">ID #' + s.id + ' • ' + escapeHtml(s.meeting_provider) + '</div></td>' +
            '<td class="cnm-u-xb5edc1"><span class="cnm-u-xb575e9 cnm-u-x2108a8 cnm-u-x903ce3 cnm-u-xe9e0e4 cnm-u-font-semi">' + escapeHtml(s.program_slug.toUpperCase()) + '</span>' + (s.batch_id ? '<div class="cnm-u-xe9e0e4 cnm-u-x648508 cnm-u-xaeb83f">' + escapeHtml(s.batch_id) + '</div>' : '') + '</td>' +
            '<td class="cnm-u-xb5edc1 cnm-u-x7a4594">' + escapeHtml(s.tutor_name) + '</td>' +
            '<td class="cnm-u-xb5edc1 cnm-u-x7a4594">' + escapeHtml(s.formatted_session_time) + '<div class="cnm-u-xe9e0e4 cnm-u-x648508">(' + escapeHtml(s.timezone) + ')</div></td>' +
            '<td class="cnm-u-xb5edc1 cnm-u-x7a4594 cnm-u-font-semi">' + capText + '</td>' +
            '<td class="cnm-u-xb5edc1"><span class="cnm-live-badge ' + statusCls + '">' + escapeHtml(s.status.toUpperCase()) + '</span></td>' +
            '<td class="cnm-u-xb5edc1 cnm-u-text-right cnm-u-x93c6e1">' +
                '<button type="button" id="btnOpenRoster_' + s.id + '" onclick="openRosterModal(' + s.id + ')" class="button button-small cnm-u-x043e24">👥 Roster</button>' +
                '<button type="button" id="btnEditSession_' + s.id + '" onclick="openEditModal(' + s.id + ')" class="button button-small cnm-u-x043e24">✏️ Edit</button>' +
                '<button type="button" id="btnPublishRecording_' + s.id + '" onclick="openRecordingModal(' + s.id + ')" class="button button-small cnm-u-x043e24">📼 Rec</button>' +
                (s.status !== 'cancelled' ? '<button type="button" id="btnCancelSession_' + s.id + '" onclick="openCancelModal(' + s.id + ')" class="button button-small button-link-delete cnm-u-xe8f3aa">Cancel</button>' : '') +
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
    document.getElementById('rosterTableBody').innerHTML = '<tr><td colspan="7" class="cnm-u-x872b66 cnm-u-text-center">Loading roster...</td></tr>';

    try {
        var res = await fetch('/wp-json/cnm-dashboard/v1/live-sessions/admin/' + sessionId, {
            headers: { 'X-WP-Nonce': restNonce }
        });
        var session = await res.json();
        document.getElementById('rosterModalTitle').textContent = 'Roster: ' + session.title;
        renderRoster(session.registrations || []);
    } catch (e) {
        document.getElementById('rosterTableBody').innerHTML = '<tr><td colspan="7" class="cnm-u-x872b66 cnm-u-x31981a">Failed to load roster.</td></tr>';
    }
}

function renderRoster(registrations) {
    var tbody = document.getElementById('rosterTableBody');
    if (!tbody) return;
    if (!registrations || registrations.length === 0) {
        tbody.innerHTML = '<tr><td colspan="7" class="cnm-u-xf8d354 cnm-u-text-center cnm-u-x648508">No registered students yet.</td></tr>';
        return;
    }

    var html = '';
    registrations.forEach(function(r) {
        var isAtt = (r.attended === 1 || r.attended === '1' || r.attended === true);
        html += '<tr class="cnm-u-xdacfc7">' +
            '<td class="cnm-u-x801160 cnm-u-font-bold">' + escapeHtml(r.display_name) + ' <span class="cnm-u-xe9e0e4 cnm-u-x648508 cnm-u-x10ba0c">(#' + r.student_id + ')</span></td>' +
            '<td class="cnm-u-x801160 cnm-u-x7a4594">' + escapeHtml(r.user_email) + (r.phone_number ? '<br>' + escapeHtml(r.phone_number) : '') + '</td>' +
            '<td class="cnm-u-x801160 cnm-u-xe9e0e4 cnm-u-x648508">' + escapeHtml(r.registered_at.substr(0,16)) + '</td>' +
            '<td class="cnm-u-x801160 cnm-u-text-center">' +
                '<input type="checkbox" id="att_check_' + r.student_id + '" ' + (isAtt ? 'checked' : '') + ' class="cnm-u-x93663a cnm-u-x8410c9">' +
            '</td>' +
            '<td class="cnm-u-x801160"><input type="number" id="att_dur_' + r.student_id + '" value="' + (r.duration_minutes || '') + '" placeholder="min" class="cnm-u-xbe8da0 cnm-u-xbb6b1d cnm-u-x7a4594 cnm-u-xb38aea cnm-u-x903ce3"></td>' +
            '<td class="cnm-u-x801160"><input type="text" id="att_notes_' + r.student_id + '" value="" placeholder="Notes" class="cnm-u-x3b3384 cnm-u-xbb6b1d cnm-u-x7a4594 cnm-u-xb38aea cnm-u-x903ce3"></td>' +
            '<td class="cnm-u-x801160 cnm-u-text-right">' +
                '<button type="button" id="btnMarkAtt_' + r.student_id + '" onclick="saveAttendanceRow(' + r.student_id + ')" class="button button-small cnm-u-font-semi">Save</button>' +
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
</body>
</html>

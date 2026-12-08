<?php
/**
 * Admin Batch / Cohort, Timetable Slots & Faculty Allocation Template (A04)
 *
 * Route: /admin/batches
 */

if (!defined('ABSPATH')) {
    exit;
}

$batches = is_array($batches ?? null) ? $batches : [];
$faculty = is_array($faculty ?? null) ? $faculty : [];
$restNonce = (string) ($restNonce ?? wp_create_nonce('wp_rest'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo esc_html($title ?? 'Batches, Cohorts & Timetable - CNM Admin'); ?></title>
    <?php
    cnm_enqueue_print_style('css/cnm-design-tokens.css', 'cnm-design-tokens');
    cnm_enqueue_print_style('css/admin-orders.css', 'cnm-admin-orders');
    ?>
</head>
<body>
<?php
$activeTab = 'batches';
include __DIR__ . '/nav-header.php';
?>
<main class="cnm-orders-shell container">
    <div class="header">
        <div>
            <div class="header-eyebrow">
                <a href="<?php echo esc_url(site_url('/admin/live-sessions')); ?>">&larr; Live Sessions</a>
                <span>|</span>
                <span>A04 Cohort Batches, Faculty &amp; Timetable</span>
            </div>
            <h1>Batches, Cohorts &amp; Timetable Slots</h1>
            <p class="header-sub">Create student batches, allocate lead faculty, enroll students, and manage weekly timetable slots.</p>
        </div>
    </div>

    <section class="cnm-panel-card" aria-label="Create or Update Cohort Batch">
        <h2>Create / Update Cohort Batch</h2>
        <form id="batchSaveForm" class="cnm-form-grid">
            <input type="text" id="batchCode" class="cnm-orders-input" required placeholder="Batch Code (e.g. BATCH_JEE_2026_A)" aria-label="Batch Code">
            <input type="text" id="batchTitle" class="cnm-orders-input" required placeholder="Batch Title (e.g. JEE Main Dropper Alpha)" aria-label="Batch Title">
            <select id="batchProgram" class="orders-select" aria-label="Program">
                <option value="all">All Programs</option>
                <option value="reconnect">RECONNECT</option>
                <option value="reinforce">REINFORCE</option>
                <option value="refocus">REFOCUS</option>
                <option value="rise">RISE</option>
            </select>
            <select id="batchExam" class="orders-select" aria-label="Target Exam">
                <option value="JEE_MAIN">JEE Main</option>
                <option value="JEE_ADVANCED">JEE Advanced</option>
                <option value="NEET">NEET UG</option>
            </select>
            <select id="batchFaculty" class="orders-select" aria-label="Lead Faculty">
                <option value="">-- Assign Lead Faculty --</option>
                <?php foreach ($faculty as $f): ?>
                    <option value="<?php echo (int) $f['id']; ?>"><?php echo esc_html((string) $f['name']); ?></option>
                <?php endforeach; ?>
            </select>
            <input type="number" id="batchCapacity" class="cnm-orders-input" value="100" min="1" aria-label="Capacity">
            <button type="submit" class="btn btn-gold">Save Batch</button>
        </form>
    </section>

    <section class="cnm-panel-card" aria-label="Batches List">
        <h2>Configured Batches</h2>
        <div class="orders-table-wrapper">
            <table>
                <thead><tr><th>Code</th><th>Title</th><th>Program / Exam</th><th>Lead Faculty</th><th>Enrolled / Cap</th><th>Slots</th><th>Action</th></tr></thead>
                <tbody id="batchesTableBody">
                    <?php if (empty($batches)): ?>
                        <tr><td colspan="7">No batches created yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($batches as $b): ?>
                            <tr>
                                <td><strong><?php echo esc_html((string) ($b['batch_code'] ?? '')); ?></strong></td>
                                <td><?php echo esc_html((string) ($b['title'] ?? '')); ?></td>
                                <td><?php echo esc_html(strtoupper((string) ($b['program_slug'] ?? '')) . ' · ' . (string) ($b['target_exam'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($b['lead_faculty_name'] ?? 'Unassigned')); ?></td>
                                <td class="tabular"><?php echo (int) ($b['enrolled_count'] ?? 0); ?> / <?php echo (int) ($b['capacity'] ?? 0); ?></td>
                                <td class="tabular"><?php echo (int) ($b['slot_count'] ?? 0); ?></td>
                                <td><button type="button" class="btn-sm btn-gold" onclick="openBatchWorkspace(<?php echo (int) $b['id']; ?>, '<?php echo esc_js((string) ($b['title'] ?? '')); ?>')">Manage Roster &amp; Slots</button></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section id="batchDetailPanel" class="cnm-panel-card cnm-u-hidden" aria-label="Batch Roster and Timetable">
        <h2 id="batchDetailTitle">Batch Workspace</h2>
        <input type="hidden" id="activeBatchId" value="">
        <div class="cnm-form-grid">
            <form id="batchEnrollForm" class="toolbar-group">
                <input type="number" id="enrollStudentId" class="cnm-orders-input" min="1" required placeholder="Student ID to Enroll" aria-label="Student ID">
                <button type="submit" class="btn btn-gold">Enroll Student</button>
            </form>
            <form id="batchSlotForm" class="toolbar-group">
                <select id="slotDay" class="orders-select" aria-label="Day of Week">
                    <option value="1">Mon</option><option value="2">Tue</option><option value="3">Wed</option>
                    <option value="4">Thu</option><option value="5">Fri</option><option value="6">Sat</option><option value="7">Sun</option>
                </select>
                <input type="text" id="slotStart" class="cnm-orders-input" value="16:00" placeholder="16:00" aria-label="Start Time">
                <input type="text" id="slotEnd" class="cnm-orders-input" value="17:30" placeholder="17:30" aria-label="End Time">
                <input type="text" id="slotSubject" class="cnm-orders-input" placeholder="Subject" required aria-label="Subject">
                <select id="slotFaculty" class="orders-select" aria-label="Slot Faculty">
                    <option value="">-- Faculty --</option>
                    <?php foreach ($faculty as $f): ?>
                        <option value="<?php echo (int) $f['id']; ?>"><?php echo esc_html((string) $f['name']); ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-gold">+ Add Slot</button>
            </form>
        </div>
        <div class="cnm-form-grid">
            <div class="orders-table-wrapper">
                <table>
                    <thead><tr><th>Student</th><th>Email</th><th>Enrolled</th></tr></thead>
                    <tbody id="batchEnrollmentsBody"></tbody>
                </table>
            </div>
            <div class="orders-table-wrapper">
                <table>
                    <thead><tr><th>Day</th><th>Time</th><th>Subject</th><th>Faculty</th><th>Action</th></tr></thead>
                    <tbody id="batchSlotsBody"></tbody>
                </table>
            </div>
        </div>
    </section>
</main>

<div id="cnm-batches-bootstrap" hidden data-nonce="<?php echo esc_attr($restNonce); ?>"></div>
<?php
cnm_enqueue_print_script('js/cnm-ui-primitives.js', 'cnm-ui-primitives', [], false, false);
cnm_enqueue_print_script('js/admin-batches.js', 'cnm-admin-batches');
?>
</body>
</html>

<?php
/**
 * Partial: CRM Import Batches History & Consolidated Staff Action Queue Tabs.
 *
 * @var array $staffMentors
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<!-- TAB 3: IMPORT BATCHES HISTORY -->
<div id="tab-batches" class="tab-content">
    <div class="card">
        <div class="toolbar-row">
            <h2 class="card-title cnm-u-m-0">Import Batches History <span id="batchesCountBadge" class="badge badge-muted tabular cnm-ml-2">0</span></h2>
            <div class="toolbar-controls">
                <label class="toggle-pill" title="Hide automated test batches (browser_crm_test.csv)">
                    <input type="checkbox" id="batchesHideTestToggle" onchange="renderBatchesTable()">
                    <span id="batchesHideTestLabel">Hide Test Batches</span>
                </label>
                <button type="button" class="btn btn-sm btn-ghost" onclick="loadBatches()">Refresh</button>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Workbook &amp; Batch UID</th>
                        <th>Status</th>
                        <th>Total Rows</th>
                        <th>Imported</th>
                        <th>Conflicts</th>
                        <th>Created</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody id="batchesTbody">
                    <tr><td colspan="7" class="cnm-u-text-center cnm-text-muted">Loading batches...</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- TAB 4: CONSOLIDATED STAFF ACTION QUEUE -->
<div id="tab-queue" class="tab-content">
    <div class="card">
        <div class="toolbar-row">
            <h2 class="card-title cnm-u-m-0">Consolidated Staff Action Queue <span id="queueTotalBadge" class="badge badge-muted tabular cnm-ml-2">0</span></h2>
            <div class="toolbar-controls">
                <select id="queueTaskTypeFilter" class="select-input" onchange="resetQueuePageAndLoad()" aria-label="Filter by Task Type">
                    <option value="">All Task Types</option>
                    <option value="mentor_assignment">Mentor Assignment</option>
                    <option value="onboarding_followup">Onboarding Follow-up</option>
                    <option value="diagnostic_review">Diagnostic Review</option>
                    <option value="first_mission_review">First Mission Review</option>
                </select>
                <select id="queueStatusFilter" class="select-input" onchange="resetQueuePageAndLoad()" aria-label="Filter by Queue Status">
                    <option value="">All Statuses</option>
                    <option value="pending" selected>Pending</option>
                    <option value="completed">Completed</option>
                </select>
                <input type="search" id="queueSearchInput" class="input-text" placeholder="Search Student / #ID..." aria-label="Search queue by student or ID" oninput="renderStaffQueuePage()">
                <button type="button" class="btn btn-sm btn-ghost" onclick="loadStaffQueue()">Refresh</button>
            </div>
        </div>

        <!-- Bulk Assign Selected Bar -->
        <div id="queueBulkBar" class="bulk-bar">
            <span id="queueBulkCount" class="cnm-fs-md cnm-u-font-bold cnm-u-text-gold">0 tasks selected</span>
            <div class="cnm-u-flex cnm-u-gap-2 cnm-u-items-center cnm-u-flex-wrap">
                <select id="queueBulkMentorSelect" class="select-input cnm-w-auto cnm-min-w-md cnm-pad-chip cnm-fs-sm" aria-label="Select Staff Owner for Bulk Assignment">
                    <option value="">-- Select Staff / Mentor Owner --</option>
                    <?php foreach ($staffMentors as $sm):
                        $smId = is_array($sm) ? (int) ($sm['ID'] ?? 0) : (int) ($sm->ID ?? 0);
                        $smName = is_array($sm) ? (string) ($sm['display_name'] ?? '') : (string) ($sm->display_name ?? '');
                        if ($smId <= 0) {
                            continue;
                        }
                    ?>
                        <option value="<?php echo esc_attr((string) $smId); ?>">#<?php echo esc_html((string) $smId); ?> &mdash; <?php echo esc_html($smName); ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="button" class="btn btn-sm btn-gold-outline" id="queueBulkAssignBtn" onclick="bulkAssignSelectedTasks()">Assign Selected</button>
                <button type="button" class="btn btn-sm btn-ghost" onclick="clearQueueSelection()">Clear</button>
            </div>
        </div>

        <datalist id="cnmStaffMentorList">
            <?php foreach ($staffMentors as $sm):
                $smId = is_array($sm) ? (int) ($sm['ID'] ?? 0) : (int) ($sm->ID ?? 0);
                $smName = is_array($sm) ? (string) ($sm['display_name'] ?? '') : (string) ($sm->display_name ?? '');
                if ($smId <= 0) {
                    continue;
                }
            ?>
                <option value="<?php echo esc_attr((string) $smId); ?>"><?php echo esc_html($smName . ' (#' . $smId . ')'); ?></option>
            <?php endforeach; ?>
        </datalist>

        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th class="cnm-w-icon-lg"><input type="checkbox" id="queueSelectAll" aria-label="Select all visible tasks" onchange="toggleSelectAllQueue(this.checked)"></th>
                        <th>Task</th>
                        <th>Student</th>
                        <th>Task Type</th>
                        <th>Due Date</th>
                        <th>Status</th>
                        <th>Owner</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="staffQueueTbody">
                    <tr><td colspan="8" class="cnm-u-text-center cnm-text-muted">Loading staff queue...</td></tr>
                </tbody>
            </table>
        </div>
        <div id="queuePaginationBar" class="pagination-bar cnm-u-hidden">
            <span id="queuePaginationSummary" class="tabular"></span>
            <div class="cnm-u-flex cnm-u-gap-2 cnm-u-items-center">
                <button type="button" class="btn btn-sm btn-ghost" id="queuePrevBtn" onclick="changeQueuePage(-1)">&larr; Prev</button>
                <span id="queuePageIndicator" class="tabular cnm-u-font-bold cnm-u-color-primary">Page 1 of 1</span>
                <button type="button" class="btn btn-sm btn-ghost" id="queueNextBtn" onclick="changeQueuePage(1)">Next &rarr;</button>
            </div>
        </div>
    </div>
</div>

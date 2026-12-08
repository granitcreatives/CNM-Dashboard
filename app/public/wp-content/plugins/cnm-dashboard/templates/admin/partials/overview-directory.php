<?php
/**
 * Admin Overview Partial: Scholar Intelligence Matrix, Saved Segments & Bulk CRM Bar
 */

if (!defined('ABSPATH')) {
    exit;
}

$activeSegment = isset($filters['segment']) ? (string) $filters['segment'] : '';
$activeTag = isset($filters['tag']) ? (string) $filters['tag'] : '';
$savedSegmentsList = is_array($savedSegments ?? null) ? $savedSegments : [];
$availableTagsList = is_array($availableTags ?? null) ? $availableTags : [];
$opsKpisSafe = is_array($operationalKpis ?? null) ? $operationalKpis : [];
$expiring7dCount = (int) ($opsKpisSafe['expiring_7d_count'] ?? 0);
$atRisk7dCount = (int) ($opsKpisSafe['at_risk_7d_count'] ?? 0);

$quickBaseArgs = array_filter([
    'show_fixtures' => $showFixtures ? '1' : null,
]);
$isAllQuick = (
    $activeExam === 'all'
    && $activeProgram === 'all'
    && !$triageOnly
    && $activeStatus === 'all'
    && $activeSearch === ''
    && $activeSegment === ''
    && $activeTag === ''
);
?>
<!-- PANE 1: Sticky Filter Bar + Saved Segments + Bulk CRM Actions + Scholar Intelligence Table -->
<div id="cnm-tab-pane-students" role="tabpanel" aria-labelledby="cnm-tab-btn-students">
    <form method="GET" action="<?php echo esc_url(home_url('/admin')); ?>" class="cnm-adm-ov-toolbar" id="cnm-admin-dir-filter-form">
        <input type="hidden" name="show_fixtures" id="cnm-show-fixtures-input" value="<?php echo $showFixtures ? '1' : '0'; ?>">
        <input type="hidden" name="triage" id="cnm-triage-input" value="<?php echo $triageOnly ? '1' : '0'; ?>">

        <div class="cnm-adm-ov-search-wrap">
            <label for="cnm-admin-student-search" class="screen-reader-text">Search scholars by name, email, phone, parent, login, or ID</label>
            <input
                id="cnm-admin-student-search"
                type="text"
                name="search"
                class="cnm-adm-ov-input"
                placeholder="Search by name, email, phone, parent, @login, or #ID..."
                value="<?php echo esc_attr($activeSearch); ?>"
            >
        </div>

        <div class="cnm-adm-ov-filter-selects">
            <select name="program" id="cnm-filter-program" class="cnm-adm-ov-select" aria-label="Filter by program" onchange="this.form.submit()">
                <option value="all" <?php selected($activeProgram, 'all'); ?>>All Programs</option>
                <option value="reconnect" <?php selected($activeProgram, 'reconnect'); ?>>RECONNECT</option>
                <option value="reinforce" <?php selected($activeProgram, 'reinforce'); ?>>REINFORCE</option>
                <option value="refocus" <?php selected($activeProgram, 'refocus'); ?>>REFOCUS</option>
                <option value="rewire" <?php selected($activeProgram, 'rewire'); ?>>REWIRE</option>
                <option value="rise" <?php selected($activeProgram, 'rise'); ?>>RISE</option>
                <option value="full_cnm" <?php selected($activeProgram, 'full_cnm'); ?>>Full CNM (All 5)</option>
                <option value="unentitled" <?php selected($activeProgram, 'unentitled'); ?>>Unentitled (0 Programs)</option>
            </select>

            <select name="exam" id="cnm-filter-exam" class="cnm-adm-ov-select" aria-label="Filter by target exam" onchange="this.form.submit()">
                <option value="all" <?php selected($activeExam, 'all'); ?>>All Exams</option>
                <option value="NEET" <?php selected($activeExam, 'NEET'); ?>>NEET</option>
                <option value="JEE" <?php selected($activeExam, 'JEE'); ?>>JEE</option>
            </select>

            <select name="status" id="cnm-filter-status" class="cnm-adm-ov-select" aria-label="Filter by account status" onchange="this.form.submit()">
                <option value="all" <?php selected($activeStatus, 'all'); ?>>All Status</option>
                <option value="active" <?php selected($activeStatus, 'active'); ?>>Active Only</option>
                <option value="disabled" <?php selected($activeStatus, 'disabled'); ?>>Disabled Only</option>
            </select>

            <select name="segment" id="cnm-filter-segment" class="cnm-adm-ov-select" aria-label="Filter by lifecycle segment" onchange="this.form.submit()">
                <option value="" <?php selected($activeSegment, ''); ?>>All Segments</option>
                <option value="expiring_7d" <?php selected($activeSegment, 'expiring_7d'); ?>>Expiring &le; 7d</option>
                <option value="expiring_30d" <?php selected($activeSegment, 'expiring_30d'); ?>>Expiring &le; 30d</option>
                <option value="at_risk_7d" <?php selected($activeSegment, 'at_risk_7d'); ?>>At-Risk (7d+ Inactive)</option>
            </select>

            <?php if (!empty($availableTagsList) || $activeTag !== ''): ?>
                <select name="tag" id="cnm-filter-tag" class="cnm-adm-ov-select" aria-label="Filter by CRM tag" onchange="this.form.submit()">
                    <option value="">All Tags</option>
                    <?php foreach ($availableTagsList as $tg): ?>
                        <option value="<?php echo esc_attr($tg['slug']); ?>" <?php selected($activeTag, $tg['slug']); ?>>
                            <?php echo esc_html($tg['label'] . ' (' . $tg['count'] . ')'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>
        </div>

        <div class="cnm-adm-ov-toolbar-actions">
            <button type="submit" class="cnm-adm-btn cnm-adm-btn-primary">Search</button>
            <button type="button" id="cnm-btn-save-segment" class="cnm-adm-btn cnm-adm-btn-ghost" onclick="window.cnmPromptSaveSegment()">+ Save Segment</button>
            <?php if ($hasActiveFilter): ?>
                <a href="<?php echo esc_url(home_url('/admin')); ?>" class="cnm-adm-btn cnm-adm-btn-ghost">Reset</a>
            <?php endif; ?>
        </div>
    </form>

    <div id="cnm-save-segment-bar" class="cnm-save-segment-bar" hidden>
        <label for="cnm-save-segment-name" class="screen-reader-text">Segment name</label>
        <input type="text" id="cnm-save-segment-name" class="cnm-adm-ov-input" placeholder="Name this segment (e.g. JEE Expiring 7d)...">
        <button type="button" id="cnm-save-segment-submit" class="cnm-adm-btn cnm-adm-btn-primary" onclick="window.cnmSubmitSaveSegment()">Save Segment</button>
        <button type="button" class="cnm-adm-btn cnm-adm-btn-ghost" onclick="window.cnmPromptSaveSegment()">Cancel</button>
    </div>

    <div id="cnm-crm-live-feedback" class="cnm-adm-ov-alert is-info" role="status" aria-live="polite" hidden></div>

    <!-- Quick Stream & Saved Segments Ribbon -->
    <div class="cnm-lab-quick-pills" role="navigation" aria-label="Quick cohort stream and saved segments">
        <a href="<?php echo esc_url(add_query_arg($quickBaseArgs, home_url('/admin'))); ?>" class="cnm-lab-quick-pill cnm-adm-tabular <?php echo $isAllQuick ? 'is-active' : ''; ?>">All Scholars (<?php echo (int) ($showFixtures ? $totalAllStudents : $realStudents); ?>)</a>
        <a href="<?php echo esc_url(add_query_arg(array_merge($quickBaseArgs, $activeExam === 'NEET' ? [] : ['exam' => 'NEET']), home_url('/admin'))); ?>" class="cnm-lab-quick-pill cnm-adm-tabular <?php echo $activeExam === 'NEET' ? 'is-active' : ''; ?>">NEET Stream (<?php echo (int) $neetScholars; ?>)</a>
        <a href="<?php echo esc_url(add_query_arg(array_merge($quickBaseArgs, $activeExam === 'JEE' ? [] : ['exam' => 'JEE']), home_url('/admin'))); ?>" class="cnm-lab-quick-pill cnm-adm-tabular <?php echo $activeExam === 'JEE' ? 'is-active' : ''; ?>">JEE Stream (<?php echo (int) $jeeScholars; ?>)</a>
        <a href="<?php echo esc_url(add_query_arg(array_merge($quickBaseArgs, $activeProgram === 'full_cnm' ? [] : ['program' => 'full_cnm']), home_url('/admin'))); ?>" class="cnm-lab-quick-pill cnm-adm-tabular <?php echo $activeProgram === 'full_cnm' ? 'is-active' : ''; ?>">Full 5R Engine (<?php echo (int) ($progCounts['full_cnm'] ?? 0); ?>)</a>
        <a href="<?php echo esc_url(add_query_arg(array_merge($quickBaseArgs, $triageOnly ? [] : ['triage' => '1']), home_url('/admin'))); ?>" class="cnm-lab-quick-pill cnm-adm-tabular <?php echo $triageOnly ? 'is-active' : ''; ?>">Triage Alert (<?php echo (int) $openDoubts; ?> Open)</a>
        <a href="<?php echo esc_url(add_query_arg(array_merge($quickBaseArgs, $activeSegment === 'expiring_7d' ? [] : ['segment' => 'expiring_7d']), home_url('/admin'))); ?>" class="cnm-lab-quick-pill cnm-adm-tabular <?php echo $activeSegment === 'expiring_7d' ? 'is-active' : ''; ?>">Expiring &le;7d (<?php echo (int) $expiring7dCount; ?>)</a>
        <a href="<?php echo esc_url(add_query_arg(array_merge($quickBaseArgs, $activeSegment === 'at_risk_7d' ? [] : ['segment' => 'at_risk_7d']), home_url('/admin'))); ?>" class="cnm-lab-quick-pill cnm-adm-tabular <?php echo $activeSegment === 'at_risk_7d' ? 'is-active' : ''; ?>">At-Risk 7d+ (<?php echo (int) $atRisk7dCount; ?>)</a>

        <?php foreach ($savedSegmentsList as $seg): ?>
            <?php
            $segFilters = array_filter((array) ($seg['filters'] ?? []), static fn($v): bool => $v !== '' && $v !== 'all' && $v !== '0');
            $segUrl = add_query_arg($segFilters, home_url('/admin'));
            ?>
            <span class="cnm-saved-seg-chip">
                <a href="<?php echo esc_url($segUrl); ?>" class="cnm-lab-quick-pill cnm-adm-tabular">
                    &#9733; <?php echo esc_html((string) ($seg['name'] ?? 'Segment')); ?>
                </a>
                <button
                    type="button"
                    class="cnm-saved-seg-del"
                    aria-label="Delete saved segment <?php echo esc_attr((string) ($seg['name'] ?? '')); ?>"
                    onclick="window.cnmDeleteSavedSegment(<?php echo (int) ($seg['id'] ?? 0); ?>, this)"
                >&times;</button>
            </span>
        <?php endforeach; ?>
    </div>

    <!-- Bulk CRM Action Bar (activates when >=1 student checkbox selected) -->
    <div id="cnm-bulk-action-bar" class="cnm-bulk-action-bar" role="region" aria-label="Bulk CRM actions" hidden>
        <div class="cnm-bulk-summary">
            <strong id="cnm-bulk-selected-count" class="cnm-adm-tabular">0</strong> scholars selected
        </div>
        <div class="cnm-bulk-controls">
            <button type="button" id="cnm-bulk-btn-enrol" class="cnm-adm-btn cnm-adm-btn-primary" onclick="window.cnmOpenBulkEnrolModal()">Bulk Enrol</button>
            <div class="cnm-bulk-tag-inline">
                <label for="cnm-bulk-tag-input" class="screen-reader-text">Bulk tag label</label>
                <input type="text" id="cnm-bulk-tag-input" class="cnm-adm-ov-input" placeholder="Tag label (e.g. VIP)">
                <button type="button" id="cnm-bulk-btn-tag" class="cnm-adm-btn cnm-adm-btn-ghost" onclick="window.cnmRunBulkTag('add')">+ Bulk Tag</button>
            </div>
            <button type="button" id="cnm-bulk-btn-message" class="cnm-adm-btn cnm-adm-btn-ghost" onclick="window.cnmOpenBulkMessageModal()">Queue Staged Message</button>
            <button type="button" class="cnm-adm-btn cnm-adm-btn-ghost" onclick="window.cnmClearBulkSelection()">Clear</button>
        </div>
    </div>

    <?php if ($autoFixtureFallback): ?>
        <div class="cnm-adm-ov-alert is-info" role="status">
            <span>No real scholar profiles matched &ldquo;<?php echo esc_html($activeSearch); ?>&rdquo; &mdash; automatically showing matching test fixture accounts.</span>
        </div>
    <?php endif; ?>

    <div class="cnm-os-table-meta-bar cnm-adm-tabular">
        <span>
            Showing <strong><?php echo (int) $displayedCount; ?></strong> of <strong><?php echo (int) $totalStudents; ?></strong>
            <?php echo ($showFixtures || $autoFixtureFallback) ? 'scholar profiles (including isolated fixtures)' : 'real scholar profiles'; ?>
        </span>
        <span>Source: SQL-Indexed <code>wp_cnm_entitlements</code> + Cached Operational Rollups</span>
    </div>

    <?php if (empty($studentRows)): ?>
        <div class="cnm-adm-ov-alert is-info" role="status">
            <span>No scholar profiles matched the active filter criteria. Reset filters or switch to Fixtures Vault to broaden search.</span>
        </div>
    <?php else: ?>
        <div class="cnm-os-table-wrap">
            <table class="cnm-os-table" id="cnm-os-students-table">
                <thead>
                    <tr>
                        <th scope="col" class="cnm-col-select">
                            <input type="checkbox" id="cnm-bulk-select-all" aria-label="Select all scholars on this page" onchange="window.cnmToggleSelectAllStudents(this)">
                        </th>
                        <th scope="col">Scholar</th>
                        <th scope="col">Stream &amp; Cohort</th>
                        <th scope="col">5R Engine Access</th>
                        <th scope="col">Cognitive &amp; Lab Telemetry</th>
                        <th scope="col" class="is-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($studentRows as $row): ?>
                        <?php
                        $sid = (int) ($row['id'] ?? 0);
                        $dispName = (string) ($row['display_name'] ?? ('Student #' . $sid));
                        $initials = $extractInitials($dispName);
                        $tone = $sid % 6;
                        $userLogin = (string) ($row['user_login'] ?? '');
                        $userEmail = (string) ($row['user_email'] ?? '');
                        $userPhone = (string) ($row['phone'] ?? '');
                        $classLabel = (string) ($row['class_label'] ?? 'Unset');
                        $examLabel = (string) ($row['exam_label'] ?? 'Unset');
                        $isDisabled = !empty($row['is_disabled']);
                        $isFixture = !empty($row['is_fixture']);
                        $isSwitched = ($switchedStudentId === $sid);
                        $ents = is_array($row['entitlements'] ?? null) ? $row['entitlements'] : [];
                        $rowTags = is_array($row['crm_tags'] ?? null) ? $row['crm_tags'] : [];
                        $pulse = isset($jsStudentMap[(string) $sid]['pulse'])
                            ? $jsStudentMap[(string) $sid]['pulse']
                            : ['open_doubts' => 0, 'total_doubts' => 0, 'orders_count' => 0, 'paid_orders' => 0, 'parents' => []];

                        $rowClasses = ['cnm-os-student-row'];
                        if ($isSwitched) {
                            $rowClasses[] = 'is-switched';
                        }
                        if ($isDisabled) {
                            $rowClasses[] = 'is-disabled';
                        }

                        $activeProgCount = 0;
                        foreach ($canonicalPrograms as $pKey => $pLabel) {
                            if (!empty($ents[$pKey]['active'])) {
                                $activeProgCount++;
                            }
                        }
                        $hasFullBadge = (!empty($ents['full_cnm']['active']) || $activeProgCount === 5);
                        $hasAnyActiveEnt = ($activeProgCount > 0 || $hasFullBadge);
                        $parentCount = count($pulse['parents'] ?? []);
                        $openDoubtsRow = (int) ($pulse['open_doubts'] ?? 0);
                        $calibState = (string) ($pulse['calibration_state'] ?? 'STANDBY');
                        $focusMinsRow = (int) ($pulse['focus_minutes'] ?? 0);
                        $streakRow = (int) ($pulse['current_streak'] ?? 0);
                        $chkRunsRow = (int) ($pulse['checkpoints_run'] ?? 0);
                        $bestScoreRow = $pulse['best_score'] ?? null;
                        $bestMaxRow = $pulse['best_max'] ?? null;
                        ?>
                        <tr class="<?php echo esc_attr(implode(' ', $rowClasses)); ?>" id="student-row-<?php echo (int) $sid; ?>" data-student-id="<?php echo (int) $sid; ?>">
                            <td data-label="Select" class="cnm-col-select">
                                <input type="checkbox" class="cnm-bulk-student-cb" value="<?php echo (int) $sid; ?>" aria-label="Select scholar #<?php echo (int) $sid; ?>" onchange="window.cnmRefreshBulkBar()">
                            </td>
                            <td data-label="Scholar">
                                <div class="cnm-os-student-cell">
                                    <span class="cnm-os-avatar" data-tone="<?php echo (int) $tone; ?>" aria-hidden="true"><?php echo esc_html($initials); ?></span>
                                    <div class="cnm-student-identity">
                                        <div class="cnm-student-name-row">
                                            <span class="cnm-student-name"><?php echo esc_html($dispName); ?></span>
                                            <span class="cnm-student-id-pill cnm-adm-tabular">#<?php echo (int) $sid; ?></span>
                                            <?php if ($isFixture): ?>
                                                <span class="cnm-badge is-fixture">TEST FIXTURE</span>
                                            <?php else: ?>
                                                <span class="cnm-badge is-student">STUDENT</span>
                                            <?php endif; ?>
                                            <?php if ($isDisabled): ?>
                                                <span class="cnm-badge is-disabled">DISABLED</span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="cnm-student-meta-line">
                                            <?php echo esc_html($userEmail); ?> &middot; @<?php echo esc_html($userLogin); ?><?php echo $userPhone !== '' ? (' · ' . esc_html($userPhone)) : ''; ?>
                                        </div>
                                        <?php if (!empty($rowTags)): ?>
                                            <div class="cnm-crm-row-tags">
                                                <?php foreach (array_slice($rowTags, 0, 4) as $rTag): ?>
                                                    <span class="cnm-badge is-tag"><?php echo esc_html((string) $rTag['label']); ?></span>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>

                            <td data-label="Stream &amp; Cohort">
                                <?php if ($examLabel !== 'Unset' || $classLabel !== 'Unset'): ?>
                                    <span class="cnm-badge is-exam">
                                        <?php
                                        $academicParts = [];
                                        if ($examLabel !== 'Unset') {
                                            $academicParts[] = $examLabel;
                                        }
                                        if ($classLabel !== 'Unset') {
                                            $academicParts[] = $classLabel;
                                        }
                                        echo esc_html(implode(' · ', $academicParts));
                                        ?>
                                    </span>
                                <?php else: ?>
                                    <span class="cnm-badge is-none">Profile Unset</span>
                                <?php endif; ?>
                            </td>

                            <td data-label="5R Engine Access">
                                <div class="cnm-os-ent-pills">
                                    <?php if (!$hasAnyActiveEnt): ?>
                                        <span class="cnm-ent-pill is-none">No active grants</span>
                                    <?php else: ?>
                                        <?php if ($hasFullBadge): ?>
                                            <span class="cnm-ent-pill is-full cnm-adm-tabular" title="All 5 CNM Programs Active">FULL CNM</span>
                                        <?php endif; ?>
                                        <?php foreach ($canonicalPrograms as $pKey => $pLabel): ?>
                                            <?php
                                            $pEnt = $ents[$pKey] ?? [];
                                            if (empty($pEnt['active'])) {
                                                continue;
                                            }
                                            $shortCode = $shortProgramCodes[$pKey] ?? strtoupper(substr($pKey, 0, 2));
                                            $isUnlim = !empty($pEnt['is_unlimited']);
                                            $expLabel = !empty($pEnt['expires_label']) ? (string) $pEnt['expires_label'] : '';
                                            $pSource = !empty($pEnt['source']) ? (string) $pEnt['source'] : 'entitlement';
                                            $suffix = $isUnlim ? ' · ∞' : ($expLabel !== '' && strtolower($expLabel) !== 'unlimited' ? (' · ' . $expLabel) : '');
                                            $pillClass = 'cnm-ent-pill cnm-adm-tabular ' . (!empty($pEnt['expiring_soon']) ? 'is-expiring' : 'is-active');
                                            $tooltip = $pLabel . ($expLabel !== '' ? (' · ' . $expLabel) : ($isUnlim ? ' · Unlimited' : '')) . ' · Source: ' . $pSource;
                                            ?>
                                            <span class="<?php echo esc_attr($pillClass); ?>" data-prog="<?php echo esc_attr($pKey); ?>" title="<?php echo esc_attr($tooltip); ?>">
                                                <?php echo esc_html($shortCode . $suffix); ?>
                                            </span>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <td data-label="Cognitive &amp; Lab Telemetry">
                                <div class="cnm-os-pulse-pills">
                                    <?php if ($calibState === 'TRIAGE_ALERT'): ?>
                                        <span class="cnm-calib-badge is-triage cnm-adm-tabular">&#9679; Triage (<?php echo (int) $openDoubtsRow; ?>)</span>
                                    <?php elseif ($calibState === 'ACTIVE_FLOW'): ?>
                                        <span class="cnm-calib-badge is-flow cnm-adm-tabular">&#9679; Active Flow</span>
                                    <?php elseif ($calibState === 'CALIBRATING'): ?>
                                        <span class="cnm-calib-badge is-calibrating cnm-adm-tabular">&#9676; Calibrating</span>
                                    <?php else: ?>
                                        <span class="cnm-calib-badge is-standby cnm-adm-tabular">&#9675; Standby</span>
                                    <?php endif; ?>
                                    <?php if ($focusMinsRow > 0): ?><span class="cnm-pulse-pill is-sky cnm-adm-tabular"><?php echo (int) $focusMinsRow; ?>m Focus</span><?php endif; ?>
                                    <?php if ($streakRow > 0): ?><span class="cnm-pulse-pill is-linked cnm-adm-tabular"><?php echo (int) $streakRow; ?>d Streak</span><?php endif; ?>
                                    <?php if ($bestScoreRow !== null): ?>
                                        <span class="cnm-pulse-pill is-sky cnm-adm-tabular">Best <?php echo esc_html((string) round((float) $bestScoreRow)); ?><?php echo $bestMaxRow ? '/' . (int) round((float) $bestMaxRow) : ''; ?></span>
                                    <?php elseif ($chkRunsRow > 0): ?>
                                        <span class="cnm-pulse-pill cnm-adm-tabular"><?php echo (int) $chkRunsRow . ' ' . ($chkRunsRow === 1 ? 'Drill' : 'Drills'); ?></span>
                                    <?php endif; ?>
                                    <?php if ($parentCount > 0): ?><span class="cnm-pulse-pill is-linked cnm-adm-tabular"><?php echo (int) $parentCount . ' ' . ($parentCount === 1 ? 'Sponsor' : 'Sponsors'); ?></span><?php endif; ?>
                                    <?php if ($focusMinsRow === 0 && $streakRow === 0 && $bestScoreRow === null && $chkRunsRow === 0 && $openDoubtsRow === 0 && $parentCount === 0): ?>
                                        <span class="cnm-pulse-pill is-muted cnm-adm-tabular">0 sessions &middot; Ready</span>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <td data-label="Actions" class="is-right">
                                <div class="cnm-os-row-actions">
                                    <?php if ($activeSegment === 'at_risk_7d'): ?>
                                        <button type="button" class="cnm-adm-btn cnm-adm-btn-ghost" onclick="window.cnmCreateFollowUpTask(<?php echo (int) $sid; ?>, this)">Follow-Up</button>
                                    <?php endif; ?>
                                    <form method="POST" action="<?php echo esc_url(home_url('/admin/switch')); ?>" class="cnm-inline-form">
                                        <?php wp_nonce_field('cnm_admin_switch_action', 'cnm_admin_switch_nonce'); ?>
                                        <input type="hidden" name="student_id" value="<?php echo (int) $sid; ?>">
                                        <button type="submit" class="cnm-adm-btn <?php echo $isSwitched ? 'cnm-adm-btn-emerald' : 'cnm-adm-btn-outline-gold'; ?>">
                                            <?php echo $isSwitched ? 'In Lab' : 'Enter Lab &#8599;'; ?>
                                        </button>
                                    </form>
                                    <button
                                        type="button"
                                        class="cnm-adm-btn cnm-adm-btn-ghost cnm-btn-inspect-360"
                                        data-student-id="<?php echo (int) $sid; ?>"
                                        onclick="window.cnmOpenStudent360(<?php echo (int) $sid; ?>, this)"
                                    >360&deg; Dossier &rsaquo;</button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <!-- State-Preserving Pagination Footer -->
    <?php if ($totalPages > 1): ?>
        <nav class="cnm-adm-ov-pagination" aria-label="Student directory pagination">
            <span class="cnm-adm-ov-panel-sub cnm-adm-tabular">
                Page <?php echo (int) $page; ?> of <?php echo (int) $totalPages; ?> &middot; <?php echo (int) $totalStudents; ?> matching <?php echo $totalStudents === 1 ? 'account' : 'accounts'; ?>
            </span>
            <div class="cnm-adm-ov-header-actions">
                <?php if ($page > 1): ?>
                    <a href="<?php echo esc_url(add_query_arg(array_merge($paginationBaseArgs, ['page' => $page - 1]), home_url('/admin'))); ?>" class="cnm-adm-btn cnm-adm-btn-ghost">&larr; Previous</a>
                <?php endif; ?>
                <?php if ($page < $totalPages): ?>
                    <a href="<?php echo esc_url(add_query_arg(array_merge($paginationBaseArgs, ['page' => $page + 1]), home_url('/admin'))); ?>" class="cnm-adm-btn cnm-adm-btn-ghost">Next &rarr;</a>
                <?php endif; ?>
            </div>
        </nav>
    <?php endif; ?>
</div>

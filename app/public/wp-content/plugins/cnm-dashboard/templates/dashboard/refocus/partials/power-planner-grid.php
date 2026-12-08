<?php
/**
 * Partial: Power Planner Weekly Grid, Review Queue & Sidebar Cards
 */
if (!defined('ABSPATH')) {
    return;
}
?>
<!-- Return to Plan & REFOCUS Navigation -->
<div class="cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-mb-4 cnm-s-pb-12px cnm-s-bb-1px-solid-line cnm-u-flex-wrap cnm-u-gap-2">
    <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-3 cnm-u-flex-wrap">
        <a class="btn text cnm-u-font-semi cnm-u-iflex cnm-u-items-center cnm-s-g-6px cnm-s-fs-13px" href="<?php echo esc_url(site_url('/dashboard/refocus')); ?>">← REFOCUS Overview</a>
        <a class="btn text cnm-u-font-semi cnm-u-iflex cnm-u-items-center cnm-s-g-6px cnm-s-fs-13px" href="<?php echo esc_url(site_url('/dashboard/refocus/weekly-planner')); ?>">← Weekly Planner Hub</a>
        <a class="btn text cnm-u-font-semi cnm-u-iflex cnm-u-items-center cnm-s-g-6px cnm-s-fs-13px cnm-s-c-gold" href="<?php echo esc_url(site_url('/dashboard/refocus/blueprint')); ?>">90-Day Blueprint ↗</a>
    </div>
    <span class="tag gold">REFOCUS · POWER PLANNER</span>
</div>

<!-- 1. Hero Header Bar -->
<div class="cnm-planner-header-bar">
    <div class="cnm-planner-title-block">
        <div class="cnm-u-flex cnm-u-items-center cnm-s-g-14px">
            <div class="cnm-planner-icon-badge">⚡</div>
            <div>
                <h2 class="cnm-planner-main-title">WEEKLY POWER PLANNER</h2>
                <p class="cnm-planner-sub-title">Plan your week. Execute with focus. Win your rank.</p>
            </div>
        </div>
    </div>

    <div class="cnm-planner-header-nav cnm-u-flex cnm-u-items-center cnm-u-gap-2">
        <div class="cnm-date-display-box cnm-u-flex cnm-u-items-center cnm-s-g-10px cnm-s-bg-rgba-0-0-0-0p5 cnm-s-b-1px-solid-rgba-255-255-255-0p15 cnm-s-rad-10px cnm-s-p-5px-10px">
            <button type="button" class="cnm-date-arrow-btn cnm-s-bg-rgba-255-255-255-0p06 cnm-s-b-1px-solid-rgba-255-255-255-0p1 cnm-s-c-primary-gold cnm-u-cursor-pointer cnm-s-fs-16px cnm-s-fw-800 cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-s-w-28px cnm-s-h-28px cnm-s-rad-6px cnm-s-tr-all-0p2s-ease" id="prevDayBtn" title="Previous Day">‹</button>
            <span id="selectedDateTitle" class="cnm-s-fs-13p5px cnm-s-fw-800 cnm-s-c-primary-gold">Monday, 3 Aug 2026</span>
            <span class="today-badge cnm-u-hidden cnm-s-bg-primary-gold cnm-s-c-gold-ink cnm-u-text-95 cnm-s-fw-900 cnm-s-p-2px-7px cnm-s-rad-4px cnm-s-tt-uppercase" id="selectedTodayBadge">TODAY</span>
            <button type="button" class="cnm-date-arrow-btn cnm-s-bg-rgba-255-255-255-0p06 cnm-s-b-1px-solid-rgba-255-255-255-0p1 cnm-s-c-primary-gold cnm-u-cursor-pointer cnm-s-fs-16px cnm-s-fw-800 cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-s-w-28px cnm-s-h-28px cnm-s-rad-6px cnm-s-tr-all-0p2s-ease" id="nextDayBtn" title="Next Day">›</button>
        </div>
    </div>
</div>

<!-- 2. Top Controls Bar & Legend -->
<div class="cnm-planner-controls-bar">
    <div class="cnm-u-flex cnm-s-g-14px cnm-u-items-center cnm-u-flex-wrap">
        <div class="cnm-planner-legend">
            <span class="cnm-legend-item tag-physics">Physics</span>
            <span class="cnm-legend-item tag-chemistry"><?php echo $showBio ? 'Biology' : 'Chemistry'; ?></span>
            <span class="cnm-legend-item tag-math"><?php echo $showBio ? 'Chemistry' : 'Mathematics'; ?></span>
            <span class="cnm-legend-item tag-tests">Tests</span>
            <span class="cnm-legend-item tag-mocks">Mocks</span>
            <span class="cnm-legend-item tag-planning">Planning</span>
            <span class="cnm-legend-item tag-revision">Revision</span>
        </div>
    </div>
    <button type="button" class="cnm-btn-theme-gold cnm-s-bg-grad-135deg-gold-deep-0pct-gold-deep-100 cnm-s-c-black cnm-s-fw-900 cnm-s-b-none cnm-s-rad-8px cnm-s-p-9px-22px cnm-s-fs-13px cnm-u-cursor-pointer cnm-s-sh-0-4px-14px-rgba-212-175-55-0p35 cnm-s-tr-all-0p2s-ease" id="openAddBlockModalBtn">+ Add Task</button>
</div>

<!-- 2b. ACTIVE RECALL REVIEW QUEUE (COLLAPSIBLE) -->
<div class="cnm-review-queue-section cnm-card cnm-glass-card cnm-u-mb-5 cnm-s-p-16px-20px cnm-s-b-1px-solid-rgba-212-175-55-0p25 cnm-s-bg-grad-180deg-rgba-20-20-20-0p75-0pct-rgba cnm-s-rad-12px cnm-s-sh-0-8px-24px-rgba-0-0-0-0p45" id="cnmReviewQueueSection">
    <div class="cnm-rq-header cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-s-g-14px cnm-u-cursor-pointer" id="cnmRqToggleHeader">
        <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-3">
            <div class="cnm-s-w-34px cnm-s-h-34px cnm-s-rad-8px cnm-s-bg-rgba-212-175-55-0p15 cnm-s-b-1px-solid-rgba-212-175-55-0p35 cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-s-fs-17px cnm-s-c-primary-gold">⚡</div>
            <div>
                <div class="cnm-u-flex cnm-u-items-center cnm-s-g-10px cnm-u-flex-wrap">
                    <h3 class="cnm-u-m-0 cnm-s-fs-14px cnm-s-fw-900 cnm-s-ls-0p6px cnm-s-c-white cnm-s-tt-uppercase">Active Recall Review Queue</h3>
                    <div id="cnmRqBadgesRow" class="cnm-u-flex cnm-s-g-6px cnm-u-items-center">
                        <span class="cnm-rq-badge cnm-rq-badge-overdue cnm-u-hidden cnm-s-bg-rgba-239-68-68-0p2 cnm-s-c-error-text cnm-s-b-1px-solid-rgba-239-68-68-0p4 cnm-s-fs-10p5px cnm-s-fw-800 cnm-s-p-2px-8px cnm-s-rad-12px" id="rqBadgeOverdue">Overdue: <strong id="rqCountOverdue">0</strong></span>
                        <span class="cnm-rq-badge cnm-rq-badge-today cnm-u-hidden cnm-s-bg-rgba-212-175-55-0p2 cnm-s-c-amber-bright cnm-s-b-1px-solid-rgba-212-175-55-0p4 cnm-s-fs-10p5px cnm-s-fw-800 cnm-s-p-2px-8px cnm-s-rad-12px" id="rqBadgeToday">Due Today: <strong id="rqCountToday">0</strong></span>
                        <span class="cnm-rq-badge cnm-rq-badge-upcoming cnm-s-bg-rgba-59-130-246-0p15 cnm-s-c-status-info-text cnm-s-b-1px-solid-rgba-59-130-246-0p3 cnm-s-fs-10p5px cnm-s-fw-800 cnm-s-p-2px-8px cnm-s-rad-12px" id="rqBadgeUpcoming">Upcoming (7d): <strong id="rqCountUpcoming">0</strong></span>
                    </div>
                </div>
                <p class="cnm-s-m-3px-0-0-0 cnm-s-fs-11p5px cnm-s-c-text-muted">Spaced retrieval with transparent interval defaults (1, 3, 7, 14, 30 days). Student-reported recall outcomes.</p>
            </div>
        </div>
        <div onclick="event.stopPropagation();" class="cnm-u-flex cnm-u-items-center cnm-s-g-10px">
            <button type="button" class="cnm-btn-theme-gold cnm-s-bg-grad-135deg-gold-deep-0pct-gold-deep-100 cnm-s-c-black cnm-s-fw-900 cnm-s-b-none cnm-s-rad-7px cnm-s-p-7px-16px cnm-s-fs-12px cnm-u-cursor-pointer cnm-u-flex cnm-u-items-center cnm-s-g-6px cnm-s-sh-0-4px-12px-rgba-212-175-55-0p3 cnm-s-tr-all-0p2s-ease" id="openAddReviewItemBtn"><span>+</span> Add Review Item</button>
            <button type="button" class="cnm-rq-toggle-btn cnm-s-bg-rgba-255-255-255-0p06 cnm-s-b-1px-solid-rgba-255-255-255-0p12 cnm-s-c-primary-gold cnm-s-w-30px cnm-s-h-30px cnm-s-rad-6px cnm-u-cursor-pointer cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-s-fs-15px cnm-s-tr-transform-0p2s-ease" id="cnmRqToggleBtn" title="Toggle Review Queue">▾</button>
        </div>
    </div>

    <div class="cnm-rq-body cnm-s-mt-14px cnm-s-bt-1px-solid-rgba-255-255-255-0p08 cnm-s-pt-14px" id="cnmRqBody">
        <div class="cnm-u-flex cnm-u-gap-2 cnm-s-mb-14px cnm-u-flex-wrap cnm-u-items-center">
            <button type="button" class="cnm-rq-tab-btn active cnm-s-bg-rgba-212-175-55-0p2 cnm-s-c-primary-gold cnm-s-b-1px-solid-rgba-212-175-55-0p4 cnm-s-p-5px-12px cnm-s-fs-11p5px cnm-s-fw-800 cnm-s-rad-6px cnm-u-cursor-pointer" data-tab="all">All (Due &amp; Upcoming)</button>
            <button type="button" class="cnm-rq-tab-btn cnm-s-bg-rgba-255-255-255-0p05 cnm-u-color-primary cnm-s-b-1px-solid-rgba-255-255-255-0p1 cnm-s-p-5px-12px cnm-s-fs-11p5px cnm-u-font-bold cnm-s-rad-6px cnm-u-cursor-pointer" data-tab="overdue">Overdue (<span id="rqTabCountOverdue">0</span>)</button>
            <button type="button" class="cnm-rq-tab-btn cnm-s-bg-rgba-255-255-255-0p05 cnm-u-color-primary cnm-s-b-1px-solid-rgba-255-255-255-0p1 cnm-s-p-5px-12px cnm-s-fs-11p5px cnm-u-font-bold cnm-s-rad-6px cnm-u-cursor-pointer" data-tab="today">Due Today (<span id="rqTabCountToday">0</span>)</button>
            <button type="button" class="cnm-rq-tab-btn cnm-s-bg-rgba-255-255-255-0p05 cnm-u-color-primary cnm-s-b-1px-solid-rgba-255-255-255-0p1 cnm-s-p-5px-12px cnm-s-fs-11p5px cnm-u-font-bold cnm-s-rad-6px cnm-u-cursor-pointer" data-tab="upcoming">Upcoming 7 Days (<span id="rqTabCountUpcoming">0</span>)</button>
            <button type="button" class="cnm-rq-tab-btn cnm-s-bg-rgba-255-255-255-0p05 cnm-s-c-text-muted cnm-s-b-1px-solid-rgba-255-255-255-0p1 cnm-s-p-5px-12px cnm-s-fs-11p5px cnm-u-font-bold cnm-s-rad-6px cnm-u-cursor-pointer cnm-u-ml-auto" data-tab="archived">Archived (<span id="rqCountArchived">0</span>)</button>
        </div>
        <div id="cnmRqItemsContainer" class="cnm-u-flex cnm-u-flex-col cnm-s-g-10px">
            <div class="cnm-u-text-center cnm-u-py-5 cnm-s-c-text-muted cnm-s-fs-12px">Loading review queue... ⏳</div>
        </div>
    </div>
</div>

<!-- 3. Main Workspace Grid Layout -->
<div class="cnm-planner-grid-layout">
    <div class="cnm-planner-grid-container">
        <div class="cnm-card cnm-glass-card cnm-s-p-16px cnm-s-sh-0-12px-32px-rgba-0-0-0-0p4">
            <table class="cnm-planner-table">
                <thead>
                    <tr>
                        <th class="cnm-s-w-110px">Time Block</th>
                        <?php foreach ($daysOfWeek as $day): ?>
                        <th class="day-col-header" data-day="<?php echo esc_attr($day); ?>">
                            <div class="cnm-s-fs-12px cnm-s-fw-800 cnm-s-ls-0p5px-2"><?php echo strtoupper(substr($day, 0, 3)); ?></div>
                            <div class="cnm-u-text-10 cnm-s-op-0p7 cnm-u-font-semi cnm-s-tt-none cnm-s-mt-2px"><?php echo esc_html((string) $day); ?></div>
                            <span class="today-badge col-badge cnm-u-hidden cnm-s-mt-2px">TODAY</span>
                        </th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($timeBlocks as $blockName => $bMeta): ?>
                    <tr>
                        <td class="time-block-label">
                            <div class="cnm-s-fs-16px cnm-s-mb-2px"><?php echo esc_html((string) $bMeta['icon']); ?></div>
                            <strong><?php echo esc_html($blockName); ?></strong>
                            <span><?php echo esc_html($bMeta['time']); ?></span>
                        </td>
                        <?php foreach ($daysOfWeek as $day): ?>
                        <td class="planner-cell day-cell" data-day="<?php echo esc_attr($day); ?>" data-slot="<?php echo esc_attr($blockName); ?>">
                            <div class="cell-blocks-wrap" id="cell_<?php echo esc_attr($day . '_' . $blockName); ?>"></div>
                        </td>
                        <?php endforeach; ?>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mt-4 cnm-s-pt-12px cnm-s-bt-1px-solid-rgba-255-255-255-0p08 cnm-u-flex-wrap cnm-u-gap-3">
                <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-3 cnm-s-fx-1 cnm-s-maxw-400px">
                    <span class="cnm-s-fs-12px cnm-u-font-bold cnm-s-c-text-secondary cnm-s-ws-nowrap">Progress this Week</span>
                    <div class="cnm-s-fx-1 cnm-s-h-6px cnm-s-bg-rgba-255-255-255-0p08 cnm-s-rad-3px cnm-s-ov-hidden">
                        <div id="tableBottomProgressFill" class="cnm-s-w-0pct cnm-s-h-100pct cnm-s-bg-grad-90deg-primary-gold-0pct-primary-eme cnm-s-tr-width-0p3s-ease"></div>
                    </div>
                    <span id="tableBottomProgressText" class="cnm-s-fs-12px cnm-s-fw-800 cnm-s-c-primary-gold">0%</span>
                </div>
                <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-4 cnm-s-fs-11p5px cnm-s-c-text-secondary">
                    <span class="cnm-u-flex cnm-u-items-center cnm-u-gap-1"><span class="cnm-u-color-emerald cnm-s-fw-800">✓</span> Completed</span>
                    <span class="cnm-u-flex cnm-u-items-center cnm-u-gap-1"><span class="cnm-s-c-amber cnm-s-fw-800">○</span> Pending</span>
                    <span class="cnm-u-flex cnm-u-items-center cnm-u-gap-1"><span class="cnm-s-c-blue-bright cnm-s-fw-800">⚡</span> In Progress</span>
                </div>
            </div>
        </div>
    </div>

    <div class="cnm-planner-sidebar">
        <div class="cnm-card cnm-glass-card cnm-s-p-18px cnm-s-bl-4px-solid-primary-gold">
            <div class="cnm-card-header cnm-s-bb-1px-solid-border-color cnm-s-pb-8px">
                <div>
                    <h3 class="cnm-title-section cnm-s-fs-13px cnm-s-c-primary-gold">AI RECOMMENDED FOCUS</h3>
                    <span class="cnm-u-text-10 cnm-s-c-text-muted cnm-u-block cnm-s-mt-2px">Rank Snapshot + Exam Weightage</span>
                </div>
                <span class="cnm-label-small cnm-badge-gold">Rank Engine</span>
            </div>

            <div id="aiRecContainer" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-3 cnm-u-mt-3">
                <?php if (empty($aiRecommendations)): ?>
                    <div class="cnm-s-fs-12px cnm-s-c-text-secondary cnm-u-text-center cnm-s-p-14px-10px cnm-s-bg-rgba-0-0-0-0p25 cnm-s-rad-8px cnm-s-b-1px-dashed-rgba-255-255-255-0p1">
                        <?php echo !empty($hasBcCandidates)
                            ? 'All current high-priority chapters have been allocated to this week\'s planner.'
                            : 'You\'re currently in maintenance mode. No high-priority B/C chapters require immediate planner allocation.'; ?>
                    </div>
                <?php else: ?>
                    <?php foreach ($aiRecommendations as $rIdx => $rec):
                        $pLevel = strtolower((string) ($rec['priority_level'] ?? 'high'));
                        $pScore = $rec['priority_score'] ?? 0;
                    ?>
                        <div class="cnm-rec-item cnm-s-bg-rgba-0-0-0-0p35 cnm-s-b-1px-solid-rgba-255-255-255-0p08 cnm-s-rad-10px cnm-s-p-12px cnm-u-flex cnm-u-flex-col cnm-s-g-6px">
                            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-u-gap-2">
                                <div>
                                    <div class="cnm-s-fs-12p5px cnm-s-fw-800 cnm-s-c-white cnm-s-lh-1p3"><?php echo ($rIdx + 1) . '. ' . esc_html($rec['chapter']); ?></div>
                                    <div class="cnm-s-fs-11px cnm-s-c-text-secondary cnm-s-mt-2px"><?php echo esc_html($rec['subject']); ?> • <?php echo esc_html($rec['class_level']); ?> • Grade <?php echo esc_html($rec['grade']); ?> • <?php echo esc_html($rec['weightage_label']); ?> • Score <?php echo number_format((float) $pScore, 2); ?></div>
                                </div>
                                <span class="cnm-pp-priority-badge cnm-pp-priority--<?php echo esc_attr($pLevel); ?>"><?php echo esc_html($rec['priority_level']); ?></span>
                            </div>
                            <div class="cnm-pp-priority-reason cnm-pp-priority--<?php echo esc_attr($pLevel); ?>">"<?php echo esc_html($rec['reason']); ?>"</div>
                            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-s-mt-2px">
                                <span class="cnm-s-fs-10p5px cnm-s-c-text-muted">Rec: <?php echo (int) $rec['recommended_blocks']; ?> Focus Block<?php echo $rec['recommended_blocks'] > 1 ? 's' : ''; ?></span>
                                <button type="button" class="cnm-btn-schedule-block cnm-s-bg-rgba-212-175-55-0p15 cnm-s-b-1px-solid-primary-gold cnm-s-c-primary-gold cnm-s-fs-10p5px cnm-u-font-bold cnm-s-p-4px-10px cnm-s-rad-6px cnm-u-cursor-pointer cnm-s-tr-all-0p2s-ease" data-chap-name="<?php echo esc_attr($rec['chapter']); ?>" data-subject="<?php echo esc_attr($rec['subject']); ?>" data-class="<?php echo esc_attr($rec['class_level']); ?>">+ Schedule Block</button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <div class="cnm-card cnm-glass-card cnm-s-p-18px">
            <div class="cnm-card-header cnm-s-bb-1px-solid-border-color cnm-s-pb-8px"><h3 class="cnm-title-section cnm-s-fs-13px">WEEK SUMMARY</h3><span class="cnm-label-small cnm-badge-gold">Execution</span></div>
            <div class="cnm-u-grid cnm-s-gtc-1fr-1fr cnm-s-g-10px cnm-s-mt-14px">
                <div class="cnm-s-bg-rgba-0-0-0-0p3 cnm-s-b-1px-solid-rgba-255-255-255-0p06 cnm-s-rad-8px cnm-s-p-10px cnm-u-text-center"><span id="sidebarTotalTasks" class="cnm-s-fs-20px cnm-s-fw-900 cnm-s-c-white cnm-u-block">0</span><span class="cnm-s-fs-10p5px cnm-s-c-text-muted">Total Tasks</span></div>
                <div class="cnm-s-bg-rgba-0-0-0-0p3 cnm-s-b-1px-solid-rgba-255-255-255-0p06 cnm-s-rad-8px cnm-s-p-10px cnm-u-text-center"><span id="sidebarCompTasks" class="cnm-s-fs-20px cnm-s-fw-900 cnm-u-color-emerald cnm-u-block">0</span><span class="cnm-s-fs-10p5px cnm-s-c-text-muted">Completed</span></div>
                <div class="cnm-s-bg-rgba-0-0-0-0p3 cnm-s-b-1px-solid-rgba-255-255-255-0p06 cnm-s-rad-8px cnm-s-p-10px cnm-u-text-center"><span id="sidebarProgTasks" class="cnm-s-fs-20px cnm-s-fw-900 cnm-s-c-blue-bright cnm-u-block">0</span><span class="cnm-s-fs-10p5px cnm-s-c-text-muted">In Progress</span></div>
                <div class="cnm-s-bg-rgba-0-0-0-0p3 cnm-s-b-1px-solid-rgba-255-255-255-0p06 cnm-s-rad-8px cnm-s-p-10px cnm-u-text-center"><span id="sidebarPendTasks" class="cnm-s-fs-20px cnm-s-fw-900 cnm-s-c-amber cnm-u-block">0</span><span class="cnm-s-fs-10p5px cnm-s-c-text-muted">Pending</span></div>
            </div>
            <div class="cnm-s-mt-14px">
                <div class="cnm-u-flex cnm-u-justify-between cnm-s-fs-11p5px cnm-u-font-bold cnm-s-mb-6px"><span>Completion Rate</span><span id="sidebarCompRateText" class="cnm-s-c-primary-gold">0%</span></div>
                <div class="cnm-s-h-6px cnm-s-bg-rgba-255-255-255-0p06 cnm-s-rad-3px cnm-s-ov-hidden"><div id="sidebarCompRateBar" class="cnm-s-w-0pct cnm-s-h-100pct cnm-s-bg-emerald cnm-s-tr-width-0p3s-ease"></div></div>
            </div>
        </div>

        <div class="cnm-card cnm-glass-card cnm-s-p-18px">
            <div class="cnm-card-header cnm-s-bb-1px-solid-border-color cnm-s-pb-8px"><h3 class="cnm-title-section cnm-s-fs-13px">FOCUS SUBJECTS</h3><span class="cnm-label-small cnm-badge-purple"><?php echo esc_html($targetExam); ?></span></div>
            <div id="subjectDistributionWrap" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-2 cnm-u-mt-3"></div>
        </div>

        <div class="cnm-card cnm-glass-card cnm-s-p-16px cnm-s-bl-4px-solid-primary-purple">
            <div class="cnm-s-fs-11px cnm-s-fw-800 cnm-s-c-violet cnm-s-tt-uppercase cnm-u-mb-1">AI Weekly Strategy</div>
            <div id="plannerIntelligenceList" class="cnm-s-fs-12px cnm-s-c-text-primary cnm-u-leading-14">Maintain balanced focus distribution across Physics, Chemistry, and <?php echo $showBio ? 'Biology' : 'Math'; ?> throughout this week.</div>
        </div>
    </div>
</div>

<!-- 4. Bottom Coaching Tip Strip -->
<div class="cnm-card cnm-glass-card cnm-s-mt-18px cnm-s-p-16px-22px cnm-s-bl-4px-solid-primary-gold">
    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-s-g-14px">
        <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-3">
            <div class="cnm-s-fs-22px">💡</div>
            <div>
                <h4 class="cnm-s-m-0-0-2px-0 cnm-s-fs-13p5px cnm-s-fw-800 cnm-s-c-primary-gold">Planner Tip</h4>
                <p class="cnm-u-m-0 cnm-s-fs-12p5px cnm-s-c-text-secondary">Plan your week on Sunday. Follow the plan with discipline. Review &amp; improve every week.</p>
            </div>
        </div>
        <div class="cnm-s-fs-12px cnm-s-fst-italic cnm-s-c-rgba-255-255-255-0p7 cnm-u-text-right">“A good plan today is a great rank tomorrow.” — <strong class="cnm-s-c-primary-gold cnm-s-fst-normal">CNM System Labs</strong></div>
    </div>
</div>

<div class="cnm-planner-next-step-footer cnm-s-mt-18px cnm-u-flex cnm-u-items-center cnm-u-gap-4 cnm-u-flex-wrap cnm-s-bg-rgba-255-255-255-0p03 cnm-s-b-1px-solid-border-color cnm-s-rad-12px cnm-s-p-16px-22px">
    <span class="cnm-s-fs-13px cnm-s-c-text-muted cnm-s-fx-1">Ready to execute? Start your deep work session:</span>
    <a href="<?php echo esc_url(site_url('/dashboard/refocus/focus-blocks')); ?>" class="cnm-nav-link cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-s-fs-14px cnm-u-font-bold cnm-s-c-primary-gold cnm-s-td-none cnm-s-p-8px-16px cnm-s-b-1px-solid-rgba-245-158-11-0p35 cnm-s-rad-8px"><span>→</span> Start Focus Block</a>
</div>

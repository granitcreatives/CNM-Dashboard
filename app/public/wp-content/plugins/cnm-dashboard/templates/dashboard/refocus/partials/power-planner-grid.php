<?php
/**
 * Partial: Power Planner Weekly Grid, Review Queue & Sidebar Cards
 */
if (!defined('ABSPATH')) {
    return;
}
?>
<!-- Return to Plan & REFOCUS Navigation -->
<div class="cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-mb-4 cnm-pb-3 cnm-border-b cnm-u-flex-wrap cnm-u-gap-2">
    <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-3 cnm-u-flex-wrap">
        <a class="btn text cnm-u-font-semi cnm-u-iflex cnm-u-items-center cnm-gap-2 cnm-fs-md" href="<?php echo esc_url(site_url('/dashboard/refocus')); ?>">← REFOCUS Overview</a>
        <a class="btn text cnm-u-font-semi cnm-u-iflex cnm-u-items-center cnm-gap-2 cnm-fs-md" href="<?php echo esc_url(site_url('/dashboard/refocus/weekly-planner')); ?>">← Weekly Planner Hub</a>
        <a class="btn text cnm-u-font-semi cnm-u-iflex cnm-u-items-center cnm-gap-2 cnm-fs-md cnm-text-gold" href="<?php echo esc_url(site_url('/dashboard/refocus/blueprint')); ?>">90-Day Blueprint ↗</a>
    </div>
    <span class="tag gold">REFOCUS · POWER PLANNER</span>
</div>

<!-- 1. Hero Header Bar -->
<div class="cnm-planner-header-bar">
    <div class="cnm-planner-title-block">
        <div class="cnm-u-flex cnm-u-items-center cnm-gap-3">
            <div class="cnm-planner-icon-badge">⚡</div>
            <div>
                <h2 class="cnm-planner-main-title">WEEKLY POWER PLANNER</h2>
                <p class="cnm-planner-sub-title">Plan your week. Execute with focus. Win your rank.</p>
            </div>
        </div>
    </div>

    <div class="cnm-planner-header-nav cnm-u-flex cnm-u-items-center cnm-u-gap-2">
        <div class="cnm-date-display-box cnm-u-flex cnm-u-items-center cnm-gap-2 cnm-bg-inset cnm-border cnm-radius-md cnm-pad-chip">
            <button type="button" class="cnm-date-arrow-btn cnm-bg-subtle cnm-border cnm-text-gold cnm-u-cursor-pointer cnm-fs-lg cnm-fw-extrabold cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-w-icon-lg cnm-h-icon-lg cnm-radius-sm cnm-transition" id="prevDayBtn" title="Previous Day">‹</button>
            <span id="selectedDateTitle" class="cnm-fs-md cnm-fw-extrabold cnm-text-gold">Monday, 3 Aug 2026</span>
            <span class="today-badge cnm-u-hidden cnm-bg-gold cnm-text-gold-ink cnm-u-text-95 cnm-fw-black cnm-pad-badge cnm-radius-xs cnm-uppercase" id="selectedTodayBadge">TODAY</span>
            <button type="button" class="cnm-date-arrow-btn cnm-bg-subtle cnm-border cnm-text-gold cnm-u-cursor-pointer cnm-fs-lg cnm-fw-extrabold cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-w-icon-lg cnm-h-icon-lg cnm-radius-sm cnm-transition" id="nextDayBtn" title="Next Day">›</button>
        </div>
    </div>
</div>

<!-- 2. Top Controls Bar & Legend -->
<div class="cnm-planner-controls-bar">
    <div class="cnm-u-flex cnm-gap-3 cnm-u-items-center cnm-u-flex-wrap">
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
    <button type="button" class="cnm-btn-theme-gold cnm-bg-gold-soft cnm-text-gold-ink cnm-fw-black cnm-border-none cnm-radius-ctrl cnm-pad-btn-lg cnm-fs-md cnm-u-cursor-pointer cnm-shadow-sm cnm-transition" id="openAddBlockModalBtn">+ Add Task</button>
</div>

<!-- 2b. ACTIVE RECALL REVIEW QUEUE (COLLAPSIBLE) -->
<div class="cnm-review-queue-section cnm-card cnm-glass-card cnm-u-mb-5 cnm-pad-card cnm-border-gold cnm-bg-hero-gradient cnm-radius-md cnm-shadow-lg" id="cnmReviewQueueSection">
    <div class="cnm-rq-header cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-gap-3 cnm-u-cursor-pointer" id="cnmRqToggleHeader">
        <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-3">
            <div class="cnm-w-icon-lg cnm-h-icon-lg cnm-radius-ctrl cnm-bg-gold-soft cnm-border-gold cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-fs-lg cnm-text-gold">⚡</div>
            <div>
                <div class="cnm-u-flex cnm-u-items-center cnm-gap-2 cnm-u-flex-wrap">
                    <h3 class="cnm-u-m-0 cnm-fs-base cnm-fw-black cnm-tracking-wide cnm-text-white cnm-uppercase">Active Recall Review Queue</h3>
                    <div id="cnmRqBadgesRow" class="cnm-u-flex cnm-gap-2 cnm-u-items-center">
                        <span class="cnm-rq-badge cnm-rq-badge-overdue cnm-u-hidden cnm-bg-error-soft cnm-text-error cnm-border-error cnm-fs-2xs cnm-fw-extrabold cnm-pad-badge cnm-radius-md" id="rqBadgeOverdue">Overdue: <strong id="rqCountOverdue">0</strong></span>
                        <span class="cnm-rq-badge cnm-rq-badge-today cnm-u-hidden cnm-bg-gold-soft cnm-text-gold-strong cnm-border-gold cnm-fs-2xs cnm-fw-extrabold cnm-pad-badge cnm-radius-md" id="rqBadgeToday">Due Today: <strong id="rqCountToday">0</strong></span>
                        <span class="cnm-rq-badge cnm-rq-badge-upcoming cnm-bg-info-soft cnm-text-info cnm-border-info cnm-fs-2xs cnm-fw-extrabold cnm-pad-badge cnm-radius-md" id="rqBadgeUpcoming">Upcoming (7d): <strong id="rqCountUpcoming">0</strong></span>
                    </div>
                </div>
                <p class="cnm-mt-1 cnm-fs-xs cnm-text-muted">Spaced retrieval with transparent interval defaults (1, 3, 7, 14, 30 days). Student-reported recall outcomes.</p>
            </div>
        </div>
        <div onclick="event.stopPropagation();" class="cnm-u-flex cnm-u-items-center cnm-gap-2">
            <button type="button" class="cnm-btn-theme-gold cnm-bg-gold-soft cnm-text-gold-ink cnm-fw-black cnm-border-none cnm-radius-sm cnm-pad-btn cnm-fs-sm cnm-u-cursor-pointer cnm-u-flex cnm-u-items-center cnm-gap-2 cnm-shadow-md cnm-transition" id="openAddReviewItemBtn"><span>+</span> Add Review Item</button>
            <button type="button" class="cnm-rq-toggle-btn cnm-bg-subtle cnm-border cnm-text-gold cnm-w-icon-lg cnm-h-icon-lg cnm-radius-sm cnm-u-cursor-pointer cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-fs-body cnm-transition-transform" id="cnmRqToggleBtn" title="Toggle Review Queue">▾</button>
        </div>
    </div>

    <div class="cnm-rq-body cnm-mt-3 cnm-border-t cnm-pt-3" id="cnmRqBody">
        <div class="cnm-u-flex cnm-u-gap-2 cnm-mb-3 cnm-u-flex-wrap cnm-u-items-center">
            <button type="button" class="cnm-rq-tab-btn active cnm-bg-gold-soft cnm-text-gold cnm-border-gold cnm-pad-chip cnm-fs-xs cnm-fw-extrabold cnm-radius-sm cnm-u-cursor-pointer" data-tab="all">All (Due &amp; Upcoming)</button>
            <button type="button" class="cnm-rq-tab-btn cnm-bg-subtle cnm-u-color-primary cnm-border cnm-pad-chip cnm-fs-xs cnm-u-font-bold cnm-radius-sm cnm-u-cursor-pointer" data-tab="overdue">Overdue (<span id="rqTabCountOverdue">0</span>)</button>
            <button type="button" class="cnm-rq-tab-btn cnm-bg-subtle cnm-u-color-primary cnm-border cnm-pad-chip cnm-fs-xs cnm-u-font-bold cnm-radius-sm cnm-u-cursor-pointer" data-tab="today">Due Today (<span id="rqTabCountToday">0</span>)</button>
            <button type="button" class="cnm-rq-tab-btn cnm-bg-subtle cnm-u-color-primary cnm-border cnm-pad-chip cnm-fs-xs cnm-u-font-bold cnm-radius-sm cnm-u-cursor-pointer" data-tab="upcoming">Upcoming 7 Days (<span id="rqTabCountUpcoming">0</span>)</button>
            <button type="button" class="cnm-rq-tab-btn cnm-bg-subtle cnm-text-muted cnm-border cnm-pad-chip cnm-fs-xs cnm-u-font-bold cnm-radius-sm cnm-u-cursor-pointer cnm-u-ml-auto" data-tab="archived">Archived (<span id="rqCountArchived">0</span>)</button>
        </div>
        <div id="cnmRqItemsContainer" class="cnm-u-flex cnm-u-flex-col cnm-gap-2">
            <div class="cnm-u-text-center cnm-u-py-5 cnm-text-muted cnm-fs-sm">Loading review queue... ⏳</div>
        </div>
    </div>
</div>

<!-- 3. Main Workspace Grid Layout -->
<div class="cnm-planner-grid-layout">
    <div class="cnm-planner-grid-container">
        <div class="cnm-card cnm-glass-card cnm-p-4 cnm-shadow-lg">
            <table class="cnm-planner-table">
                <thead>
                    <tr>
                        <th class="cnm-w-sm">Time Block</th>
                        <?php foreach ($daysOfWeek as $day): ?>
                        <th class="day-col-header" data-day="<?php echo esc_attr($day); ?>">
                            <div class="cnm-fs-sm cnm-fw-extrabold cnm-tracking-wide"><?php echo strtoupper(substr($day, 0, 3)); ?></div>
                            <div class="cnm-u-text-10 cnm-opacity-75 cnm-u-font-semi cnm-normal-case cnm-mt-1"><?php echo esc_html((string) $day); ?></div>
                            <span class="today-badge col-badge cnm-u-hidden cnm-mt-1">TODAY</span>
                        </th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($timeBlocks as $blockName => $bMeta): ?>
                    <tr>
                        <td class="time-block-label">
                            <div class="cnm-fs-lg cnm-mb-1"><?php echo esc_html((string) $bMeta['icon']); ?></div>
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

            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mt-4 cnm-pt-3 cnm-border-t cnm-u-flex-wrap cnm-u-gap-3">
                <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-3 cnm-flex-1 cnm-max-w-sm">
                    <span class="cnm-fs-sm cnm-u-font-bold cnm-text-secondary cnm-nowrap">Progress this Week</span>
                    <div class="cnm-flex-1 cnm-h-bar-sm cnm-bg-subtle cnm-radius-xs cnm-overflow-hidden">
                        <div id="tableBottomProgressFill" class="cnm-w-0 cnm-h-full cnm-bg-gold-soft cnm-transition-width"></div>
                    </div>
                    <span id="tableBottomProgressText" class="cnm-fs-sm cnm-fw-extrabold cnm-text-gold">0%</span>
                </div>
                <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-4 cnm-fs-xs cnm-text-secondary">
                    <span class="cnm-u-flex cnm-u-items-center cnm-u-gap-1"><span class="cnm-u-color-emerald cnm-fw-extrabold">✓</span> Completed</span>
                    <span class="cnm-u-flex cnm-u-items-center cnm-u-gap-1"><span class="cnm-text-gold cnm-fw-extrabold">○</span> Pending</span>
                    <span class="cnm-u-flex cnm-u-items-center cnm-u-gap-1"><span class="cnm-text-blue cnm-fw-extrabold">⚡</span> In Progress</span>
                </div>
            </div>
        </div>
    </div>

    <div class="cnm-planner-sidebar">
        <div class="cnm-card cnm-glass-card cnm-p-4 cnm-border-l-gold">
            <div class="cnm-card-header cnm-border-b cnm-pb-2">
                <div>
                    <h3 class="cnm-title-section cnm-fs-md cnm-text-gold">AI RECOMMENDED FOCUS</h3>
                    <span class="cnm-u-text-10 cnm-text-muted cnm-u-block cnm-mt-1">Rank Snapshot + Exam Weightage</span>
                </div>
                <span class="cnm-label-small cnm-badge-gold">Rank Engine</span>
            </div>

            <div id="aiRecContainer" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-3 cnm-u-mt-3">
                <?php if (empty($aiRecommendations)): ?>
                    <div class="cnm-fs-sm cnm-text-secondary cnm-u-text-center cnm-pad-card-sm cnm-bg-inset cnm-radius-ctrl cnm-border-dashed">
                        <?php echo !empty($hasBcCandidates)
                            ? 'All current high-priority chapters have been allocated to this week\'s planner.'
                            : 'You\'re currently in maintenance mode. No high-priority B/C chapters require immediate planner allocation.'; ?>
                    </div>
                <?php else: ?>
                    <?php foreach ($aiRecommendations as $rIdx => $rec):
                        $pLevel = strtolower((string) ($rec['priority_level'] ?? 'high'));
                        $pScore = $rec['priority_score'] ?? 0;
                    ?>
                        <div class="cnm-rec-item cnm-bg-inset cnm-border cnm-radius-md cnm-p-3 cnm-u-flex cnm-u-flex-col cnm-gap-2">
                            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-u-gap-2">
                                <div>
                                    <div class="cnm-fs-sm cnm-fw-extrabold cnm-text-white cnm-leading-tight"><?php echo ($rIdx + 1) . '. ' . esc_html($rec['chapter']); ?></div>
                                    <div class="cnm-fs-xs cnm-text-secondary cnm-mt-1"><?php echo esc_html($rec['subject']); ?> • <?php echo esc_html($rec['class_level']); ?> • Grade <?php echo esc_html($rec['grade']); ?> • <?php echo esc_html($rec['weightage_label']); ?> • Score <?php echo number_format((float) $pScore, 2); ?></div>
                                </div>
                                <span class="cnm-pp-priority-badge cnm-pp-priority--<?php echo esc_attr($pLevel); ?>"><?php echo esc_html($rec['priority_level']); ?></span>
                            </div>
                            <div class="cnm-pp-priority-reason cnm-pp-priority--<?php echo esc_attr($pLevel); ?>">"<?php echo esc_html($rec['reason']); ?>"</div>
                            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-mt-1">
                                <span class="cnm-fs-2xs cnm-text-muted">Rec: <?php echo (int) $rec['recommended_blocks']; ?> Focus Block<?php echo $rec['recommended_blocks'] > 1 ? 's' : ''; ?></span>
                                <button type="button" class="cnm-btn-schedule-block cnm-bg-gold-soft cnm-border-gold cnm-text-gold cnm-fs-2xs cnm-u-font-bold cnm-pad-chip cnm-radius-sm cnm-u-cursor-pointer cnm-transition" data-chap-name="<?php echo esc_attr($rec['chapter']); ?>" data-subject="<?php echo esc_attr($rec['subject']); ?>" data-class="<?php echo esc_attr($rec['class_level']); ?>">+ Schedule Block</button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <div class="cnm-card cnm-glass-card cnm-p-4">
            <div class="cnm-card-header cnm-border-b cnm-pb-2"><h3 class="cnm-title-section cnm-fs-md">WEEK SUMMARY</h3><span class="cnm-label-small cnm-badge-gold">Execution</span></div>
            <div class="cnm-u-grid cnm-grid-2 cnm-gap-2 cnm-mt-3">
                <div class="cnm-bg-inset cnm-border cnm-radius-ctrl cnm-p-2 cnm-u-text-center"><span id="sidebarTotalTasks" class="cnm-fs-2xl cnm-fw-black cnm-text-white cnm-u-block">0</span><span class="cnm-fs-2xs cnm-text-muted">Total Tasks</span></div>
                <div class="cnm-bg-inset cnm-border cnm-radius-ctrl cnm-p-2 cnm-u-text-center"><span id="sidebarCompTasks" class="cnm-fs-2xl cnm-fw-black cnm-u-color-emerald cnm-u-block">0</span><span class="cnm-fs-2xs cnm-text-muted">Completed</span></div>
                <div class="cnm-bg-inset cnm-border cnm-radius-ctrl cnm-p-2 cnm-u-text-center"><span id="sidebarProgTasks" class="cnm-fs-2xl cnm-fw-black cnm-text-blue cnm-u-block">0</span><span class="cnm-fs-2xs cnm-text-muted">In Progress</span></div>
                <div class="cnm-bg-inset cnm-border cnm-radius-ctrl cnm-p-2 cnm-u-text-center"><span id="sidebarPendTasks" class="cnm-fs-2xl cnm-fw-black cnm-text-gold cnm-u-block">0</span><span class="cnm-fs-2xs cnm-text-muted">Pending</span></div>
            </div>
            <div class="cnm-mt-3">
                <div class="cnm-u-flex cnm-u-justify-between cnm-fs-xs cnm-u-font-bold cnm-mb-2"><span>Completion Rate</span><span id="sidebarCompRateText" class="cnm-text-gold">0%</span></div>
                <div class="cnm-h-bar-sm cnm-bg-subtle cnm-radius-xs cnm-overflow-hidden"><div id="sidebarCompRateBar" class="cnm-w-0 cnm-h-full cnm-bg-success-cta cnm-transition-width"></div></div>
            </div>
        </div>

        <div class="cnm-card cnm-glass-card cnm-p-4">
            <div class="cnm-card-header cnm-border-b cnm-pb-2"><h3 class="cnm-title-section cnm-fs-md">FOCUS SUBJECTS</h3><span class="cnm-label-small cnm-badge-purple"><?php echo esc_html($targetExam); ?></span></div>
            <div id="subjectDistributionWrap" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-2 cnm-u-mt-3"></div>
        </div>

        <div class="cnm-card cnm-glass-card cnm-p-4 cnm-border-l-purple">
            <div class="cnm-fs-xs cnm-fw-extrabold cnm-text-purple cnm-uppercase cnm-u-mb-1">AI Weekly Strategy</div>
            <div id="plannerIntelligenceList" class="cnm-fs-sm cnm-text-primary cnm-u-leading-14">Maintain balanced focus distribution across Physics, Chemistry, and <?php echo $showBio ? 'Biology' : 'Math'; ?> throughout this week.</div>
        </div>
    </div>
</div>

<!-- 4. Bottom Coaching Tip Strip -->
<div class="cnm-card cnm-glass-card cnm-mt-4 cnm-pad-card cnm-border-l-gold">
    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-gap-3">
        <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-3">
            <div class="cnm-fs-2xl">💡</div>
            <div>
                <h4 class="cnm-mb-1 cnm-fs-md cnm-fw-extrabold cnm-text-gold">Planner Tip</h4>
                <p class="cnm-u-m-0 cnm-fs-sm cnm-text-secondary">Plan your week on Sunday. Follow the plan with discipline. Review &amp; improve every week.</p>
            </div>
        </div>
        <div class="cnm-fs-sm cnm-italic cnm-text-primary cnm-u-text-right">“A good plan today is a great rank tomorrow.” — <strong class="cnm-text-gold cnm-not-italic">CNM System Labs</strong></div>
    </div>
</div>

<div class="cnm-planner-next-step-footer cnm-mt-4 cnm-u-flex cnm-u-items-center cnm-u-gap-4 cnm-u-flex-wrap cnm-bg-subtle cnm-border cnm-radius-md cnm-pad-card">
    <span class="cnm-fs-md cnm-text-muted cnm-flex-1">Ready to execute? Start your deep work session:</span>
    <a href="<?php echo esc_url(site_url('/dashboard/refocus/focus-blocks')); ?>" class="cnm-nav-link cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-fs-base cnm-u-font-bold cnm-text-gold cnm-no-underline cnm-pad-btn cnm-border-warning cnm-radius-ctrl"><span>→</span> Start Focus Block</a>
</div>

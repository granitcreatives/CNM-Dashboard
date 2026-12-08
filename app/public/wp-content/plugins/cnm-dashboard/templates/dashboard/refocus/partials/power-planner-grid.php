<?php
/**
 * Partial: Power Planner Weekly Grid, Review Queue & Sidebar Cards
 */
if (!defined('ABSPATH')) {
    return;
}
?>
<!-- Return to Plan & REFOCUS Navigation -->
<div class="cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-mb-4 cnm-u-x9800b6 cnm-u-x9d2155 cnm-u-flex-wrap cnm-u-gap-2">
    <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-3 cnm-u-flex-wrap">
        <a class="btn text cnm-u-font-semi cnm-u-iflex cnm-u-items-center cnm-u-x63af93 cnm-u-xeefff2" href="<?php echo esc_url(site_url('/dashboard/refocus')); ?>">← REFOCUS Overview</a>
        <a class="btn text cnm-u-font-semi cnm-u-iflex cnm-u-items-center cnm-u-x63af93 cnm-u-xeefff2" href="<?php echo esc_url(site_url('/dashboard/refocus/weekly-planner')); ?>">← Weekly Planner Hub</a>
        <a class="btn text cnm-u-font-semi cnm-u-iflex cnm-u-items-center cnm-u-x63af93 cnm-u-xeefff2 cnm-u-x3c372a" href="<?php echo esc_url(site_url('/dashboard/refocus/blueprint')); ?>">90-Day Blueprint ↗</a>
    </div>
    <span class="tag gold">REFOCUS · POWER PLANNER</span>
</div>

<!-- 1. Hero Header Bar -->
<div class="cnm-planner-header-bar">
    <div class="cnm-planner-title-block">
        <div class="cnm-u-flex cnm-u-items-center cnm-u-x1e4e71">
            <div class="cnm-planner-icon-badge">⚡</div>
            <div>
                <h2 class="cnm-planner-main-title">WEEKLY POWER PLANNER</h2>
                <p class="cnm-planner-sub-title">Plan your week. Execute with focus. Win your rank.</p>
            </div>
        </div>
    </div>

    <div class="cnm-planner-header-nav cnm-u-flex cnm-u-items-center cnm-u-gap-2">
        <div class="cnm-date-display-box cnm-u-flex cnm-u-items-center cnm-u-xa6798b cnm-u-xb2255a cnm-u-x50a0db cnm-u-x420aab cnm-u-x0911a8">
            <button type="button" class="cnm-date-arrow-btn cnm-u-x99cb54 cnm-u-x82d3c8 cnm-u-x38ae72 cnm-u-x8410c9 cnm-u-xb87efa cnm-u-x6b1af0 cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-u-x3666be cnm-u-xfbc1ae cnm-u-xb08f71 cnm-u-x4e108a" id="prevDayBtn" title="Previous Day">‹</button>
            <span id="selectedDateTitle" class="cnm-u-x309466 cnm-u-x6b1af0 cnm-u-x38ae72">Monday, 3 Aug 2026</span>
            <span class="today-badge cnm-u-hidden cnm-u-x25d848 cnm-u-x0f094d cnm-u-xa7b54d cnm-u-x1b959d cnm-u-x7fea3f cnm-u-x903ce3 cnm-u-x4342a5" id="selectedTodayBadge">TODAY</span>
            <button type="button" class="cnm-date-arrow-btn cnm-u-x99cb54 cnm-u-x82d3c8 cnm-u-x38ae72 cnm-u-x8410c9 cnm-u-xb87efa cnm-u-x6b1af0 cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-u-x3666be cnm-u-xfbc1ae cnm-u-xb08f71 cnm-u-x4e108a" id="nextDayBtn" title="Next Day">›</button>
        </div>
    </div>
</div>

<!-- 2. Top Controls Bar & Legend -->
<div class="cnm-planner-controls-bar">
    <div class="cnm-u-flex cnm-u-x1e4e71 cnm-u-items-center cnm-u-flex-wrap">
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
    <button type="button" class="cnm-btn-theme-gold cnm-u-x404753 cnm-u-x0d755c cnm-u-x1b959d cnm-u-x067d8a cnm-u-x76ed9a cnm-u-xdd01a7 cnm-u-xeefff2 cnm-u-x8410c9 cnm-u-x751816 cnm-u-x4e108a" id="openAddBlockModalBtn">+ Add Task</button>
</div>

<!-- 2b. ACTIVE RECALL REVIEW QUEUE (COLLAPSIBLE) -->
<div class="cnm-review-queue-section cnm-card cnm-glass-card cnm-u-mb-5 cnm-u-x401e6d cnm-u-xd38266 cnm-u-x64202f cnm-u-xf9fa07 cnm-u-xc7559e" id="cnmReviewQueueSection">
    <div class="cnm-rq-header cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-u-x1e4e71 cnm-u-x8410c9" id="cnmRqToggleHeader">
        <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-3">
            <div class="cnm-u-x274116 cnm-u-x64d7b6 cnm-u-x76ed9a cnm-u-xecf65c cnm-u-x2b8f7c cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-u-x364996 cnm-u-x38ae72">⚡</div>
            <div>
                <div class="cnm-u-flex cnm-u-items-center cnm-u-xa6798b cnm-u-flex-wrap">
                    <h3 class="cnm-u-m-0 cnm-u-xdf6710 cnm-u-x1b959d cnm-u-x291cef cnm-u-xbbd2b8 cnm-u-x4342a5">Active Recall Review Queue</h3>
                    <div id="cnmRqBadgesRow" class="cnm-u-flex cnm-u-x63af93 cnm-u-items-center">
                        <span class="cnm-rq-badge cnm-rq-badge-overdue cnm-u-hidden cnm-u-x3f141a cnm-u-x8b328e cnm-u-x6dbe2f cnm-u-x05998e cnm-u-x6b1af0 cnm-u-xebf01a cnm-u-xf9fa07" id="rqBadgeOverdue">Overdue: <strong id="rqCountOverdue">0</strong></span>
                        <span class="cnm-rq-badge cnm-rq-badge-today cnm-u-hidden cnm-u-x45f517 cnm-u-xa13c09 cnm-u-xa09263 cnm-u-x05998e cnm-u-x6b1af0 cnm-u-xebf01a cnm-u-xf9fa07" id="rqBadgeToday">Due Today: <strong id="rqCountToday">0</strong></span>
                        <span class="cnm-rq-badge cnm-rq-badge-upcoming cnm-u-x654103 cnm-u-xee0034 cnm-u-x5e213c cnm-u-x05998e cnm-u-x6b1af0 cnm-u-xebf01a cnm-u-xf9fa07" id="rqBadgeUpcoming">Upcoming (7d): <strong id="rqCountUpcoming">0</strong></span>
                    </div>
                </div>
                <p class="cnm-u-x74640e cnm-u-x556be5 cnm-u-xbf4b67">Spaced retrieval with transparent interval defaults (1, 3, 7, 14, 30 days). Student-reported recall outcomes.</p>
            </div>
        </div>
        <div onclick="event.stopPropagation();" class="cnm-u-flex cnm-u-items-center cnm-u-xa6798b">
            <button type="button" class="cnm-btn-theme-gold cnm-u-x404753 cnm-u-x0d755c cnm-u-x1b959d cnm-u-x067d8a cnm-u-x244373 cnm-u-x80cbd4 cnm-u-x7a4594 cnm-u-x8410c9 cnm-u-flex cnm-u-items-center cnm-u-x63af93 cnm-u-x89808b cnm-u-x4e108a" id="openAddReviewItemBtn"><span>+</span> Add Review Item</button>
            <button type="button" class="cnm-rq-toggle-btn cnm-u-x99cb54 cnm-u-x701142 cnm-u-x38ae72 cnm-u-xf145b7 cnm-u-x4392f3 cnm-u-xb08f71 cnm-u-x8410c9 cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-u-xf11276 cnm-u-x0eaae8" id="cnmRqToggleBtn" title="Toggle Review Queue">▾</button>
        </div>
    </div>

    <div class="cnm-rq-body cnm-u-xb26aec cnm-u-x87dc2b cnm-u-xcd6488" id="cnmRqBody">
        <div class="cnm-u-flex cnm-u-gap-2 cnm-u-x390758 cnm-u-flex-wrap cnm-u-items-center">
            <button type="button" class="cnm-rq-tab-btn active cnm-u-x45f517 cnm-u-x38ae72 cnm-u-xa09263 cnm-u-x9ece07 cnm-u-x556be5 cnm-u-x6b1af0 cnm-u-xb08f71 cnm-u-x8410c9" data-tab="all">All (Due &amp; Upcoming)</button>
            <button type="button" class="cnm-rq-tab-btn cnm-u-x5660d9 cnm-u-x1a1048 cnm-u-x82d3c8 cnm-u-x9ece07 cnm-u-x556be5 cnm-u-font-bold cnm-u-xb08f71 cnm-u-x8410c9" data-tab="overdue">Overdue (<span id="rqTabCountOverdue">0</span>)</button>
            <button type="button" class="cnm-rq-tab-btn cnm-u-x5660d9 cnm-u-x1a1048 cnm-u-x82d3c8 cnm-u-x9ece07 cnm-u-x556be5 cnm-u-font-bold cnm-u-xb08f71 cnm-u-x8410c9" data-tab="today">Due Today (<span id="rqTabCountToday">0</span>)</button>
            <button type="button" class="cnm-rq-tab-btn cnm-u-x5660d9 cnm-u-x1a1048 cnm-u-x82d3c8 cnm-u-x9ece07 cnm-u-x556be5 cnm-u-font-bold cnm-u-xb08f71 cnm-u-x8410c9" data-tab="upcoming">Upcoming 7 Days (<span id="rqTabCountUpcoming">0</span>)</button>
            <button type="button" class="cnm-rq-tab-btn cnm-u-x5660d9 cnm-u-xbf4b67 cnm-u-x82d3c8 cnm-u-x9ece07 cnm-u-x556be5 cnm-u-font-bold cnm-u-xb08f71 cnm-u-x8410c9 cnm-u-ml-auto" data-tab="archived">Archived (<span id="rqCountArchived">0</span>)</button>
        </div>
        <div id="cnmRqItemsContainer" class="cnm-u-flex cnm-u-flex-col cnm-u-xa6798b">
            <div class="cnm-u-text-center cnm-u-x3c9ee7 cnm-u-xbf4b67 cnm-u-x7a4594">Loading review queue... ⏳</div>
        </div>
    </div>
</div>

<!-- 3. Main Workspace Grid Layout -->
<div class="cnm-planner-grid-layout">
    <div class="cnm-planner-grid-container">
        <div class="cnm-card cnm-glass-card cnm-u-x872b66 cnm-u-x8941ac">
            <table class="cnm-planner-table">
                <thead>
                    <tr>
                        <th class="cnm-u-x9ed99d">Time Block</th>
                        <?php foreach ($daysOfWeek as $day): ?>
                        <th class="day-col-header" data-day="<?php echo esc_attr($day); ?>">
                            <div class="cnm-u-x7a4594 cnm-u-x6b1af0 cnm-u-x5db9ed"><?php echo strtoupper(substr($day, 0, 3)); ?></div>
                            <div class="cnm-u-xcdc34a cnm-u-xf91366 cnm-u-font-semi cnm-u-x5e677f cnm-u-xaeb83f"><?php echo esc_html((string) $day); ?></div>
                            <span class="today-badge col-badge cnm-u-hidden cnm-u-xaeb83f">TODAY</span>
                        </th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($timeBlocks as $blockName => $bMeta): ?>
                    <tr>
                        <td class="time-block-label">
                            <div class="cnm-u-xb87efa cnm-u-xcdbb71"><?php echo esc_html((string) $bMeta['icon']); ?></div>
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

            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mt-4 cnm-u-xa702f8 cnm-u-x87dc2b cnm-u-flex-wrap cnm-u-gap-3">
                <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-3 cnm-u-xee3d55 cnm-u-x2c8110">
                    <span class="cnm-u-x7a4594 cnm-u-font-bold cnm-u-x0f6b1e cnm-u-x93c6e1">Progress this Week</span>
                    <div class="cnm-u-xee3d55 cnm-u-x2cd242 cnm-u-x0881c5 cnm-u-xeeaa02 cnm-u-x9e7cc8">
                        <div id="tableBottomProgressFill" class="cnm-u-xa8a534 cnm-u-x5e11b4 cnm-u-x2e5705 cnm-u-xf0b22a"></div>
                    </div>
                    <span id="tableBottomProgressText" class="cnm-u-x7a4594 cnm-u-x6b1af0 cnm-u-x38ae72">0%</span>
                </div>
                <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-4 cnm-u-x556be5 cnm-u-x0f6b1e">
                    <span class="cnm-u-flex cnm-u-items-center cnm-u-gap-1"><span class="cnm-u-x1b1142 cnm-u-x6b1af0">✓</span> Completed</span>
                    <span class="cnm-u-flex cnm-u-items-center cnm-u-gap-1"><span class="cnm-u-xce8662 cnm-u-x6b1af0">○</span> Pending</span>
                    <span class="cnm-u-flex cnm-u-items-center cnm-u-gap-1"><span class="cnm-u-xc5021f cnm-u-x6b1af0">⚡</span> In Progress</span>
                </div>
            </div>
        </div>
    </div>

    <div class="cnm-planner-sidebar">
        <div class="cnm-card cnm-glass-card cnm-u-x0af041 cnm-u-x03d099">
            <div class="cnm-card-header cnm-u-x31df06 cnm-u-xa2525a">
                <div>
                    <h3 class="cnm-title-section cnm-u-xeefff2 cnm-u-x38ae72">AI RECOMMENDED FOCUS</h3>
                    <span class="cnm-u-xcdc34a cnm-u-xbf4b67 cnm-u-block cnm-u-xaeb83f">Rank Snapshot + Exam Weightage</span>
                </div>
                <span class="cnm-label-small cnm-badge-gold">Rank Engine</span>
            </div>

            <div id="aiRecContainer" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-3 cnm-u-mt-3">
                <?php if (empty($aiRecommendations)): ?>
                    <div class="cnm-u-x7a4594 cnm-u-x0f6b1e cnm-u-text-center cnm-u-x5f6587 cnm-u-xf9a8b1 cnm-u-x76ed9a cnm-u-x51012d">
                        <?php echo !empty($hasBcCandidates)
                            ? 'All current high-priority chapters have been allocated to this week\'s planner.'
                            : 'You\'re currently in maintenance mode. No high-priority B/C chapters require immediate planner allocation.'; ?>
                    </div>
                <?php else: ?>
                    <?php foreach ($aiRecommendations as $rIdx => $rec):
                        $pLevel = strtolower((string) ($rec['priority_level'] ?? 'high'));
                        $pScore = $rec['priority_score'] ?? 0;
                    ?>
                        <div class="cnm-rec-item cnm-u-x3327a4 cnm-u-x2acde7 cnm-u-x420aab cnm-u-xe850a7 cnm-u-flex cnm-u-flex-col cnm-u-x63af93">
                            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-u-gap-2">
                                <div>
                                    <div class="cnm-u-xad2a2a cnm-u-x6b1af0 cnm-u-xbbd2b8 cnm-u-x116212"><?php echo ($rIdx + 1) . '. ' . esc_html($rec['chapter']); ?></div>
                                    <div class="cnm-u-xe9e0e4 cnm-u-x0f6b1e cnm-u-xaeb83f"><?php echo esc_html($rec['subject']); ?> • <?php echo esc_html($rec['class_level']); ?> • Grade <?php echo esc_html($rec['grade']); ?> • <?php echo esc_html($rec['weightage_label']); ?> • Score <?php echo number_format((float) $pScore, 2); ?></div>
                                </div>
                                <span class="cnm-pp-priority-badge cnm-pp-priority--<?php echo esc_attr($pLevel); ?>"><?php echo esc_html($rec['priority_level']); ?></span>
                            </div>
                            <div class="cnm-pp-priority-reason cnm-pp-priority--<?php echo esc_attr($pLevel); ?>">"<?php echo esc_html($rec['reason']); ?>"</div>
                            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-xaeb83f">
                                <span class="cnm-u-x05998e cnm-u-xbf4b67">Rec: <?php echo (int) $rec['recommended_blocks']; ?> Focus Block<?php echo $rec['recommended_blocks'] > 1 ? 's' : ''; ?></span>
                                <button type="button" class="cnm-btn-schedule-block cnm-u-x67d5c0 cnm-u-x37d664 cnm-u-x38ae72 cnm-u-x05998e cnm-u-font-bold cnm-u-x348ff7 cnm-u-xb08f71 cnm-u-x8410c9 cnm-u-x4e108a" data-chap-name="<?php echo esc_attr($rec['chapter']); ?>" data-subject="<?php echo esc_attr($rec['subject']); ?>" data-class="<?php echo esc_attr($rec['class_level']); ?>">+ Schedule Block</button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <div class="cnm-card cnm-glass-card cnm-u-x0af041">
            <div class="cnm-card-header cnm-u-x31df06 cnm-u-xa2525a"><h3 class="cnm-title-section cnm-u-xeefff2">WEEK SUMMARY</h3><span class="cnm-label-small cnm-badge-gold">Execution</span></div>
            <div class="cnm-u-grid cnm-u-x80ed41 cnm-u-xa6798b cnm-u-xb26aec">
                <div class="cnm-u-x5ef3be cnm-u-x5a50ff cnm-u-x76ed9a cnm-u-x801160 cnm-u-text-center"><span id="sidebarTotalTasks" class="cnm-u-x4ef9d2 cnm-u-x1b959d cnm-u-xbbd2b8 cnm-u-block">0</span><span class="cnm-u-x05998e cnm-u-xbf4b67">Total Tasks</span></div>
                <div class="cnm-u-x5ef3be cnm-u-x5a50ff cnm-u-x76ed9a cnm-u-x801160 cnm-u-text-center"><span id="sidebarCompTasks" class="cnm-u-x4ef9d2 cnm-u-x1b959d cnm-u-x1b1142 cnm-u-block">0</span><span class="cnm-u-x05998e cnm-u-xbf4b67">Completed</span></div>
                <div class="cnm-u-x5ef3be cnm-u-x5a50ff cnm-u-x76ed9a cnm-u-x801160 cnm-u-text-center"><span id="sidebarProgTasks" class="cnm-u-x4ef9d2 cnm-u-x1b959d cnm-u-xc5021f cnm-u-block">0</span><span class="cnm-u-x05998e cnm-u-xbf4b67">In Progress</span></div>
                <div class="cnm-u-x5ef3be cnm-u-x5a50ff cnm-u-x76ed9a cnm-u-x801160 cnm-u-text-center"><span id="sidebarPendTasks" class="cnm-u-x4ef9d2 cnm-u-x1b959d cnm-u-xce8662 cnm-u-block">0</span><span class="cnm-u-x05998e cnm-u-xbf4b67">Pending</span></div>
            </div>
            <div class="cnm-u-xb26aec">
                <div class="cnm-u-flex cnm-u-justify-between cnm-u-x556be5 cnm-u-font-bold cnm-u-x4feedf"><span>Completion Rate</span><span id="sidebarCompRateText" class="cnm-u-x38ae72">0%</span></div>
                <div class="cnm-u-x2cd242 cnm-u-x99cb54 cnm-u-xeeaa02 cnm-u-x9e7cc8"><div id="sidebarCompRateBar" class="cnm-u-xa8a534 cnm-u-x5e11b4 cnm-u-x5213f5 cnm-u-xf0b22a"></div></div>
            </div>
        </div>

        <div class="cnm-card cnm-glass-card cnm-u-x0af041">
            <div class="cnm-card-header cnm-u-x31df06 cnm-u-xa2525a"><h3 class="cnm-title-section cnm-u-xeefff2">FOCUS SUBJECTS</h3><span class="cnm-label-small cnm-badge-purple"><?php echo esc_html($targetExam); ?></span></div>
            <div id="subjectDistributionWrap" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-2 cnm-u-mt-3"></div>
        </div>

        <div class="cnm-card cnm-glass-card cnm-u-x872b66 cnm-u-x31a383">
            <div class="cnm-u-xe9e0e4 cnm-u-x6b1af0 cnm-u-x88160c cnm-u-x4342a5 cnm-u-mb-1">AI Weekly Strategy</div>
            <div id="plannerIntelligenceList" class="cnm-u-x7a4594 cnm-u-x29dc4c cnm-u-x0c84f6">Maintain balanced focus distribution across Physics, Chemistry, and <?php echo $showBio ? 'Biology' : 'Math'; ?> throughout this week.</div>
        </div>
    </div>
</div>

<!-- 4. Bottom Coaching Tip Strip -->
<div class="cnm-card cnm-glass-card cnm-u-xfb3bd8 cnm-u-x69af10 cnm-u-x03d099">
    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-u-x1e4e71">
        <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-3">
            <div class="cnm-u-x253abc">💡</div>
            <div>
                <h4 class="cnm-u-x805803 cnm-u-x309466 cnm-u-x6b1af0 cnm-u-x38ae72">Planner Tip</h4>
                <p class="cnm-u-m-0 cnm-u-xad2a2a cnm-u-x0f6b1e">Plan your week on Sunday. Follow the plan with discipline. Review &amp; improve every week.</p>
            </div>
        </div>
        <div class="cnm-u-x7a4594 cnm-u-xb99638 cnm-u-xe055ae cnm-u-text-right">“A good plan today is a great rank tomorrow.” — <strong class="cnm-u-x38ae72 cnm-u-x4a5f0b">CNM System Labs</strong></div>
    </div>
</div>

<div class="cnm-planner-next-step-footer cnm-u-xfb3bd8 cnm-u-flex cnm-u-items-center cnm-u-gap-4 cnm-u-flex-wrap cnm-u-x6930dc cnm-u-x87cb09 cnm-u-xf9fa07 cnm-u-x69af10">
    <span class="cnm-u-xeefff2 cnm-u-xbf4b67 cnm-u-xee3d55">Ready to execute? Start your deep work session:</span>
    <a href="<?php echo esc_url(site_url('/dashboard/refocus/focus-blocks')); ?>" class="cnm-nav-link cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-u-xdf6710 cnm-u-font-bold cnm-u-x38ae72 cnm-u-xbc605c cnm-u-x398bc3 cnm-u-x6453fd cnm-u-x76ed9a"><span>→</span> Start Focus Block</a>
</div>

<?php
/**
 * Connected REFOCUS Planning Journey
 * My Roadmap -> Weekly Plan -> Today's Work -> Weekly Review
 *
 * Implements canonical task store integration with power_planner in UniversalToolRepository.
 *
 * @var \CNM\Dashboard\DTOs\DashboardDTO $dto
 */

$plan = $dto->refocusPlan ?? [];
$todayTasks = $plan['today_tasks'] ?? $dto->todayPlannedTasks ?? [];
$overdueTasks = $plan['overdue_tasks'] ?? [];
$weekSchedule = $plan['week_schedule'] ?? [];
$weeklyCapacity = $plan['weekly_capacity'] ?? [];
$roadmap = $plan['roadmap'] ?? ['goal' => 'Build stronger foundations.', 'horizon' => 'Target Exam 2027', 'priorities' => []];
$weeklyReview = $plan['weekly_review'] ?? [];
$refocusSessions = $plan['refocus_sessions'] ?? [];
$mentoring = $plan['mentoring'] ?? [];
$assignedMentor = $mentoring['assigned_mentor'] ?? null;
$isReviewShared = !empty($mentoring['is_shared']) && !empty($mentoring['shared_review']);
$sharedReviewMeta = $mentoring['shared_review'] ?? null;
$hasUnsharedDraftChanges = !empty($mentoring['has_unshared_draft_changes']);
$mentorFeedbackItems = is_array($mentoring['feedback_items'] ?? null) ? $mentoring['feedback_items'] : [];

$todayStr = $plan['current_date'] ?? wp_date('Y-m-d');
$activeWeekKey = $plan['active_week_key'] ?? wp_date('o-\WW');
$weekBoundsLabel = $plan['week_bounds']['label'] ?? 'Current Week';

// Weekly capacity calculations
$declaredWeeklyHours = (float)($weeklyCapacity['weekly_availability_hours'] ?? 28.5);
$totalScheduledMinutes = (int)($weeklyCapacity['total_scheduled_minutes'] ?? 0);
$totalScheduledHours = round($totalScheduledMinutes / 60, 1);
$isWeeklyOverloaded = !empty($weeklyCapacity['is_overloaded']);
$capacityPercent = $declaredWeeklyHours > 0 ? min(100, round(($totalScheduledHours / $declaredWeeklyHours) * 100)) : 0;
?>

<div class="cnm-refocus-hub-container" id="cnm-refocus-hub"
     data-rest-nonce="<?php echo esc_attr(wp_create_nonce('wp_rest')); ?>" data-today="<?php echo esc_attr($todayStr); ?>" data-active-week="<?php echo esc_attr($activeWeekKey); ?>" data-student-id="<?php echo esc_attr($dto->studentId); ?>">
    
    <!-- REFOCUS Hub Header -->
    <div class="title-row cnm-u-mb-6 cnm-u-items-start">
        <div>
            <div class="eyebrow cnm-text-gold cnm-tracking-widest cnm-u-font-semi cnm-uppercase cnm-fs-xs">
                REFOCUS &middot; Study Strategy, Planning &amp; Mentorship
            </div>
            <h1 class="cnm-mt-2 cnm-mb-2 cnm-fs-4xl cnm-u-font-bold">A plan that fits your week.</h1>
            <p class="cnm-u-m-0 cnm-text-muted cnm-fs-base">Make room for learning&mdash;and for the rest of your day.</p>
        </div>
        <div class="cnm-u-flex cnm-gap-2 cnm-u-items-center cnm-u-flex-wrap">
            <a class="btn" id="cnm-btn-back-refocus-overview" href="<?php echo esc_url(site_url('/dashboard/refocus')); ?>" aria-label="Open REFOCUS Overview">
                &larr; REFOCUS Overview
            </a>
            <button type="button" class="btn" id="cnm-btn-open-availability" aria-label="Set declared study availability">
                &#9889; Availability (<?php echo esc_html($declaredWeeklyHours); ?>h/wk)
            </button>
            <button type="button" class="btn primary" id="cnm-btn-open-add-task" aria-label="Schedule a new task">
                + Add task
            </button>
        </div>
    </div>

    <?php if (!empty($_GET['from']) && $_GET['from'] === 'blueprint'): ?>
    <div id="cnm-plan-blueprint-context-banner" class="cnm-u-mb-4 cnm-pad-card-sm cnm-radius-md cnm-border-gold cnm-bg-gold-soft cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-gap-3 cnm-u-flex-wrap">
        <div class="cnm-fs-md cnm-text-primary">
            <strong class="cnm-u-text-gold">90-Day Blueprint Context:</strong>
            Review your weekly commitments below, or return to Blueprint to select and apply suggested tasks. Opening this view never schedules work automatically.
        </div>
        <a href="<?php echo esc_url(site_url('/dashboard/refocus/blueprint')); ?>" class="btn text cnm-u-text-gold cnm-u-font-bold cnm-fs-md cnm-no-underline">
            &larr; Back to 90-Day Blueprint
        </a>
    </div>
    <?php endif; ?>

    <!-- 4 Journey Tabs Matching Prototype -->
    <div class="tabs cnm-u-mb-6 cnm-border-b cnm-pb-3 cnm-u-flex cnm-u-gap-2 cnm-u-flex-wrap cnm-u-items-center" id="cnm-refocus-tab-nav" role="tablist">
        <button type="button" class="active" data-refocus-tab="today" role="tab" aria-selected="true" aria-controls="cnm-tab-pane-today">Today</button>
        <button type="button" data-refocus-tab="week" role="tab" aria-selected="false" aria-controls="cnm-tab-pane-week">Weekly Plan</button>
        <button type="button" data-refocus-tab="roadmap" role="tab" aria-selected="false" aria-controls="cnm-tab-pane-roadmap">My Roadmap</button>
        <button type="button" data-refocus-tab="review" role="tab" aria-selected="false" aria-controls="cnm-tab-pane-review">Weekly Review</button>
        
        <div class="cnm-u-ml-auto cnm-u-flex cnm-gap-2 cnm-u-items-center cnm-u-flex-wrap">
            <a href="<?php echo esc_url(site_url('/dashboard/refocus/weekly-planner')); ?>" class="btn text cnm-fs-sm cnm-text-gold cnm-no-underline" id="cnm-btn-open-weekly-planner-v1">
                Weekly Planner &nearr;
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard/refocus/blueprint')); ?>" class="btn text cnm-fs-sm cnm-text-gold cnm-no-underline" id="cnm-btn-open-blueprint-from-plan">
                90-Day Blueprint &nearr;
            </a>
            <button type="button" onclick="window.cnmNavigateTo('revision')" class="btn text cnm-fs-sm cnm-text-gold">
                Review Queue (<?php echo count($dto->dueReviewItems); ?>) &nearr;
            </button>
            <button type="button" onclick="window.cnmNavigateTo('power-planner')" class="btn text cnm-fs-sm cnm-text-muted">
                Power Planner Matrix &nearr;
            </button>
        </div>
    </div>

    <!-- ==================================================================== -->
    <!-- TAB 1: TODAY'S WORK                                                  -->
    <!-- ==================================================================== -->
    <div class="cnm-refocus-tab-pane cnm-u-block" id="cnm-tab-pane-today" role="tabpanel">
        <?php
        $planNextTask = null;
        if (is_array($todayTasks)) {
            foreach ($todayTasks as $ptItem) {
                $ptStatus = strtolower((string) ($ptItem['status'] ?? 'pending'));
                if ($ptStatus !== 'completed' && $ptStatus !== 'done' && $ptStatus !== 'cancelled') {
                    $planNextTask = $ptItem;
                    break;
                }
            }
        }
        ?>
        <?php if ($planNextTask !== null): ?>
            <section class="cnm-plan-next-step-hero" id="cnmPlanNextStepHero" aria-labelledby="cnmPlanNextStepTitle">
                <div class="cnm-plan-next-step-head">
                    <div>
                        <span class="cnm-plan-next-step-eyebrow">Your #1 Study Plan Step Right Now</span>
                        <h3 class="cnm-plan-next-step-title" id="cnmPlanNextStepTitle"><?php echo esc_html((string) ($planNextTask['title'] ?? 'Next planned block')); ?></h3>
                    </div>
                    <?php if (!empty($planNextTask['subject']) || !empty($planNextTask['duration_formatted'])): ?>
                        <span class="tag gold"><?php echo esc_html(trim((string) ($planNextTask['subject'] ?? '') . (!empty($planNextTask['duration_formatted']) ? ' · ' . $planNextTask['duration_formatted'] : ''))); ?></span>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>
        
        <!-- Overdue Tasks (Displayed Separately if present) -->
        <?php if (!empty($overdueTasks)): ?>
            <div class="card cnm-u-mb-6 cnm-bc-strong cnm-bg-inset" id="cnm-overdue-container">
                <div class="section-head cnm-u-mb-4">
                    <div>
                        <span class="tag gold cnm-u-text-10 cnm-tracking-wide">OVERDUE UNFINISHED WORK</span>
                        <h3 class="cnm-mt-2 cnm-fs-lg">Unfinished tasks from earlier dates</h3>
                    </div>
                    <div class="cnm-u-flex cnm-u-gap-2">
                        <button type="button" class="btn sm cnm-fs-sm cnm-pad-btn-sm" id="cnm-btn-reschedule-all-overdue">
                            Move all to Today &rarr;
                        </button>
                    </div>
                </div>
                <p class="mini cnm-mt-0 cnm-mb-3 cnm-text-muted">
                    Unfinished work stays visible honestly. You can reschedule to Today or cancel.
                </p>
                <div class="cnm-overdue-list cnm-u-flex cnm-u-flex-col cnm-u-gap-2">
                    <?php foreach ($overdueTasks as $ot): ?>
                        <div class="task cnm-overdue-item cnm-pad-card-sm cnm-bg-elevated cnm-radius-ctrl cnm-border cnm-u-flex cnm-u-items-center cnm-u-gap-3" data-task-id="<?php echo esc_attr($ot['id']); ?>" data-task-date="<?php echo esc_attr($ot['scheduled_date']); ?>">
                            <span class="tag cnm-bg-error-soft cnm-text-error cnm-u-text-10">
                                Due <?php echo esc_html(date('j M', strtotime($ot['scheduled_date']))); ?>
                            </span>
                            <div class="detail cnm-flex-1">
                                <strong class="cnm-fs-md cnm-text-primary"><?php echo esc_html($ot['title']); ?></strong>
                                <div class="mini cnm-text-muted cnm-fs-xs">
                                    <?php echo esc_html($ot['subject']); ?> &middot; <?php echo esc_html($ot['duration_formatted']); ?>
                                    <?php if (!empty($ot['completion_criterion'])): ?>
                                        &middot; <span class="cnm-text-gold">Done means: <?php echo esc_html($ot['completion_criterion']); ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="cnm-u-flex cnm-gap-2">
                                <button type="button" class="btn sm cnm-btn-move-overdue cnm-fs-xs cnm-pad-chip" data-task-id="<?php echo esc_attr($ot['id']); ?>" data-task-date="<?php echo esc_attr($ot['scheduled_date']); ?>">
                                    Move to Today
                                </button>
                                <button type="button" class="btn sm text cnm-btn-cancel-overdue cnm-fs-xs cnm-u-text-error cnm-pad-chip" data-task-id="<?php echo esc_attr($ot['id']); ?>" data-task-date="<?php echo esc_attr($ot['scheduled_date']); ?>">
                                    Dismiss
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- Today's Execution Queue -->
        <div class="grid">
            <div class="card">
                <div class="section-head cnm-u-mb-4">
                    <div>
                        <h2>Today's Execution Queue</h2>
                        <span class="mini cnm-text-muted"><?php echo esc_html($dto->configuredDateFormatted); ?></span>
                    </div>
                    <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2">
                        <span class="tag" id="cnm-today-count-tag"><?php echo count($todayTasks); ?> tasks</span>
                        <button type="button" class="btn text cnm-fs-sm cnm-text-gold" id="cnm-btn-adjust-today">
                            Adjust today &rarr;
                        </button>
                    </div>
                </div>

                <div class="cnm-task-list" id="cnm-refocus-today-task-list">
                    <?php if (!empty($todayTasks)): ?>
                        <?php foreach ($todayTasks as $t): 
                            $isDone = !empty($t['done']) || !empty($t['is_completed']);
                            $taskId = $t['id'] ?? '';
                            $source = $t['source'] ?? 'planner';
                            $sourceUrl = $t['source_url'] ?? null;
                            $criterion = $t['completion_criterion'] ?? '';
                            $note = $t['completion_note'] ?? '';
                            $completedAt = $t['completed_at'] ?? '';
                        ?>
                            <div class="task cnm-plan-task-row <?php echo $isDone ? 'is-completed' : ''; ?> cnm-u-flex cnm-u-items-start cnm-gap-3 cnm-py-4 cnm-border-t" data-task-id="<?php echo esc_attr($taskId); ?>" data-task-date="<?php echo esc_attr($todayStr); ?>">
                                
                                <!-- Checkbox / Complete Button -->
                                <button type="button" 
                                        class="check <?php echo $isDone ? 'done' : ''; ?> cnm-task-toggle-btn" 
                                        data-task-id="<?php echo esc_attr($taskId); ?>" 
                                        data-task-date="<?php echo esc_attr($todayStr); ?>"
                                        data-is-done="<?php echo $isDone ? '1' : '0'; ?>"
                                        aria-label="<?php echo $isDone ? 'Reopen task' : 'Record outcome for'; ?> <?php echo esc_attr($t['title']); ?>">
                                    <?php echo $isDone ? '&#10003;' : ''; ?>
                                </button>

                                <div class="detail cnm-flex-1">
                                    <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap">
                                        <?php if ($source === 'lesson' && !empty($sourceUrl)): ?>
                                            <a href="<?php echo esc_url($sourceUrl); ?>" class="cnm-task-title-link cnm-fs-base cnm-u-font-semi cnm-text-primary cnm-no-underline">
                                                <?php echo esc_html($t['title']); ?> &nearr;
                                            </a>
                                            <span class="tag gold cnm-fs-2xs">Lesson Activity</span>
                                        <?php elseif ($source === 'review_queue'): ?>
                                            <a href="#revision" onclick="window.cnmNavigateTo('revision')" class="cnm-fs-base cnm-u-font-semi cnm-text-primary cnm-no-underline">
                                                <?php echo esc_html($t['title']); ?> &nearr;
                                            </a>
                                            <span class="tag blue cnm-fs-2xs">Review Queue</span>
                                        <?php elseif ($source === 'blueprint' || (!empty($t['origin']) && $t['origin'] === 'blueprint') || !empty($t['blueprint_task_id'])): ?>
                                            <strong class="cnm-fs-base cnm-text-primary"><?php echo esc_html($t['title']); ?></strong>
                                            <a href="<?php echo esc_url(site_url('/dashboard/refocus/blueprint')); ?>" class="tag gold cnm-fs-2xs cnm-no-underline">90-Day Blueprint</a>
                                        <?php else: ?>
                                            <strong class="cnm-fs-base cnm-text-primary"><?php echo esc_html($t['title']); ?></strong>
                                            <span class="tag cnm-fs-2xs cnm-bg-hover">External / Study</span>
                                        <?php endif; ?>
                                    </div>

                                    <div class="cnm-u-mt-1 cnm-fs-sm cnm-text-muted">
                                        <?php echo esc_html($t['sub'] ?? ($t['subject'] ?? 'General')); ?>
                                    </div>

                                    <?php if (!empty($criterion)): ?>
                                        <div class="cnm-mt-2 cnm-fs-xs cnm-text-gold cnm-bg-inset cnm-pad-chip cnm-radius-xs cnm-u-ib">
                                            <strong>Done means:</strong> <?php echo esc_html($criterion); ?>
                                        </div>
                                    <?php endif; ?>

                                    <?php if ($isDone): ?>
                                        <div class="cnm-mt-2 cnm-fs-xs cnm-text-success">
                                            &#10003; <strong>Self-reported completion:</strong> <?php echo esc_html($note ?: 'Condition confirmed'); ?>
                                            <?php if ($completedAt): ?> &middot; <?php echo esc_html(date('g:i A', strtotime($completedAt))); ?><?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2">
                                    <span class="task-time cnm-fs-sm cnm-text-muted"><?php echo esc_html($t['time'] ?? '25 min'); ?></span>
                                    <button type="button" class="btn sm text cnm-btn-edit-task" data-task-id="<?php echo esc_attr($taskId); ?>" data-task-date="<?php echo esc_attr($todayStr); ?>" title="Edit task" aria-label="Edit task">&#9998;</button>
                                    <button type="button" class="btn sm text cnm-btn-reschedule-task" data-task-id="<?php echo esc_attr($taskId); ?>" data-task-date="<?php echo esc_attr($todayStr); ?>" title="Reschedule task" aria-label="Reschedule task">&#128197;</button>
                                    <button type="button" class="btn sm text cnm-btn-cancel-task cnm-u-text-error" data-task-id="<?php echo esc_attr($taskId); ?>" data-task-date="<?php echo esc_attr($todayStr); ?>" title="Cancel task" aria-label="Cancel task">&#10005;</button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="empty cnm-u-text-center cnm-pad-card-lg">
                            <h3 class="cnm-fs-xl cnm-mb-2">No tasks scheduled for today.</h3>
                            <p class="mini cnm-u-mb-4">Schedule focused study time or pick from your roadmap priorities.</p>
                            <button type="button" class="btn primary" onclick="document.getElementById('cnm-btn-open-add-task').click()">+ Add your first task</button>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Side Card: Contextual Support & Targeted Revision -->
            <div class="stack">
                <div class="card">
                    <div class="eyebrow cnm-text-gold cnm-u-text-10">ROOM FOR THE UNEXPECTED</div>
                    <h3 class="cnm-mt-3 cnm-mb-2 cnm-fs-lg">Flexible pacing</h3>
                    <p class="mini cnm-leading-relaxed cnm-u-mb-4">
                        Your unscheduled time stays free. Unfinished tasks won't automatically pile up tomorrow.
                    </p>
                    <button type="button" class="btn cnm-u-w-full" id="cnm-btn-adjust-today-side">
                        Adjust today &rarr;
                    </button>
                </div>

                <div class="card">
                    <div class="eyebrow cnm-text-gold cnm-u-text-10">REVIEW QUEUE</div>
                    <h3 class="cnm-mt-3 cnm-mb-2 cnm-fs-lg">Due for recall check</h3>
                    <p class="mini cnm-leading-relaxed cnm-u-mb-4">
                        <?php echo count($dto->dueReviewItems); ?> items due today from your marked practice and checkpoints.
                    </p>
                    <a class="btn primary cnm-u-block cnm-u-text-center cnm-no-underline" href="#revision" onclick="window.cnmNavigateTo('revision'); return false;">
                        Open Review Queue &rarr;
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- ==================================================================== -->
    <!-- TAB 2: WEEKLY PLAN                                                   -->
    <!-- ==================================================================== -->
    <div class="cnm-refocus-tab-pane cnm-u-hidden" id="cnm-tab-pane-week" role="tabpanel">
        
        <!-- Unified Canonical Weekly Planner Banner -->
        <div class="cnm-bg-gold-tint cnm-border-gold cnm-radius-md cnm-pad-card cnm-u-mb-5 cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-gap-3">
            <div>
                <div class="cnm-u-text-gold cnm-fs-xs cnm-u-font-bold cnm-uppercase cnm-tracking-wider cnm-u-mb-1">Study Planner</div>
                <h3 class="cnm-mb-1 cnm-fs-lg cnm-u-font-bold cnm-u-color-primary">Intelligent Weekly Planner</h3>
                <p class="cnm-u-m-0 cnm-fs-md cnm-text-secondary">Plan study blocks with strict capacity control, subject distribution analysis, and zero-overload balance.</p>
            </div>
            <a href="<?php echo esc_url(site_url('/dashboard/refocus/weekly-planner')); ?>" class="btn primary cnm-u-font-bold cnm-no-underline cnm-pad-btn cnm-u-minh-44 cnm-u-iflex cnm-u-items-center cnm-u-gap-2">
                Open Fullscreen Weekly Planner &rarr;
            </a>
        </div>

        <!-- Week Controls & Capacity Header -->
        <div class="card cnm-u-mb-6">
            <div class="section-head cnm-u-mb-4">
                <div class="cnm-u-flex cnm-u-items-center cnm-gap-3">
                    <button type="button" class="btn sm" id="cnm-btn-prev-week" aria-label="Previous week">&larr; Previous</button>
                    <h2 id="cnm-week-heading-label" class="cnm-fs-xl cnm-u-m-0"><?php echo esc_html($weekBoundsLabel); ?></h2>
                    <button type="button" class="btn sm" id="cnm-btn-next-week" aria-label="Next week">Next &rarr;</button>
                    <button type="button" class="btn sm text cnm-fs-sm cnm-text-gold" id="cnm-btn-current-week">This Week</button>
                </div>

                <!-- Overload Warning / Capacity Badge -->
                <div class="cnm-u-flex cnm-u-items-center cnm-gap-2">
                    <?php if ($isWeeklyOverloaded): ?>
                        <span class="tag cnm-bg-error-soft cnm-text-error cnm-border-error cnm-fs-xs">
                            &#9888; Overload: <?php echo esc_html($totalScheduledHours); ?>h scheduled / <?php echo esc_html($declaredWeeklyHours); ?>h available
                        </span>
                    <?php else: ?>
                        <span class="tag cnm-bg-hover cnm-text-success cnm-fs-xs">
                            Scheduled: <?php echo esc_html($totalScheduledHours); ?>h / Available: <?php echo esc_html($declaredWeeklyHours); ?>h
                        </span>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Capacity Progress Bar -->
            <div class="cnm-bg-card cnm-radius-xs cnm-h-bar-sm cnm-u-w-full cnm-overflow-hidden cnm-u-mb-2">
                <div style="background: <?php echo $isWeeklyOverloaded ? '#ef4444' : 'var(--gold)'; ?>; height: 100%; width: <?php echo min(100, $capacityPercent); ?>%;"></div>
            </div>
            <div class="mini cnm-text-muted cnm-u-flex cnm-u-justify-between">
                <span>Capacity comparison guides realistic planning without compulsory quotas.</span>
                <span><?php echo (int) $capacityPercent; ?>% allocated</span>
            </div>
        </div>

        <!-- 7-Day Matrix Columns (Mon - Sun) -->
        <div class="week seven-days cnm-u-grid cnm-grid-7 cnm-u-gap-3 cnm-overflow-x-auto cnm-pb-2" id="cnm-week-matrix">
            <?php foreach ($weekSchedule as $day): 
                $dDate = $day['date'];
                $isToday = !empty($day['is_today']);
                $dayBlocks = $day['blocks'] ?? [];
                $dayMinutes = (int)($day['total_minutes'] ?? 0);
                $availMins = (int)($day['available_minutes'] ?? 270);
                $isDayOverloaded = !empty($day['is_overloaded']);
            ?>
                <div class="daycol <?php echo $isToday ? 'today' : ''; ?>" data-date="<?php echo esc_attr($dDate); ?>" style="border: 1px solid <?php echo $isToday ? 'var(--gold)' : 'var(--line)'; ?>; border-radius: 8px; min-height: 240px; padding: 12px; background: #161a16; display: flex; flex-direction: column;">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-u-mb-2">
                        <div>
                            <strong style="font-size: 14px; color: <?php echo $isToday ? 'var(--gold)' : 'var(--text)'; ?>;">
                                <?php echo esc_html($day['day_short']); ?> <span class="subtle cnm-fw-normal cnm-fs-sm"><?php echo esc_html($day['day_number']); ?></span>
                            </strong>
                            <?php if ($isToday): ?>
                                <span class="tag gold cnm-fs-2xs cnm-pad-badge cnm-u-block cnm-mt-1">TODAY</span>
                            <?php endif; ?>
                        </div>
                        <small style="font-size: 10px; color: <?php echo $isDayOverloaded ? '#fca5a5' : 'var(--muted)'; ?>;">
                            <?php echo round($dayMinutes / 60, 1); ?>h / <?php echo round($availMins / 60, 1); ?>h
                        </small>
                    </div>

                    <?php if ($isDayOverloaded): ?>
                        <span class="tag cnm-bg-error-soft cnm-text-error cnm-fs-2xs cnm-mb-2">Overload</span>
                    <?php endif; ?>

                    <!-- Task Cards for this day -->
                    <div class="cnm-day-blocks-container cnm-flex-1 cnm-u-flex cnm-u-flex-col cnm-u-gap-2">
                        <?php foreach ($dayBlocks as $blk): 
                            $bDone = !empty($blk['is_completed']);
                            $bSub = strtolower($blk['subject'] ?? '');
                            $subClass = str_contains($bSub, 'chem') ? 'chem' : (str_contains($bSub, 'math') ? 'math' : '');
                        ?>
                            <div class="planitem <?php echo esc_attr($subClass); ?> cnm-week-task-card" data-task-id="<?php echo esc_attr($blk['id']); ?>" data-task-date="<?php echo esc_attr($dDate); ?>" style="cursor: pointer; padding: 10px 8px; border-radius: 4px; font-size: 11px; line-height: 1.4; <?php echo $bDone ? 'opacity: 0.65; border-left-color: var(--green);' : ''; ?>">
                                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-u-gap-1">
                                    <strong class="cnm-text-primary"><?php echo $bDone ? '&#10003; ' : ''; ?><?php echo esc_html($blk['title']); ?></strong>
                                    <span class="cnm-fs-2xs cnm-text-muted"><?php echo esc_html($blk['duration']); ?>m</span>
                                </div>
                                <div class="mini cnm-u-text-10 cnm-text-muted cnm-u-mt-1 cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-gap-1 cnm-u-flex-wrap">
                                    <span><?php echo esc_html($blk['subject']); ?></span>
                                    <?php if (($blk['source'] ?? '') === 'blueprint' || (!empty($blk['origin']) && $blk['origin'] === 'blueprint') || !empty($blk['blueprint_task_id'])): ?>
                                        <span class="tag gold cnm-fs-2xs cnm-pad-badge">Blueprint</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>

                        <?php if (empty($dayBlocks)): ?>
                            <div class="mini cnm-u-color-muted cnm-fs-xs cnm-py-2 cnm-u-text-center">
                                Flexible
                            </div>
                        <?php endif; ?>
                    </div>

                    <button type="button" class="btn sm text cnm-btn-add-to-day cnm-u-w-full cnm-u-text-10 cnm-py-1 cnm-text-gold cnm-border-t-dashed cnm-u-mt-2" data-date="<?php echo esc_attr($dDate); ?>">
                        + Add task
                    </button>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="section-note cnm-u-mt-4 cnm-fs-sm cnm-text-muted">
            Use Today to record honest completion. Click any card to edit, reschedule, or cancel.
        </div>
    </div>

    <?php require __DIR__ . '/partials/connected-plan-roadmap-review.php'; ?>

    <?php require __DIR__ . '/partials/connected-plan-modals.php'; ?>
</div>

<!-- ==================================================================== -->
<!-- CLIENT-SIDE CONTROLLER SCRIPT                                        -->
<!-- ==================================================================== -->
<?php cnm_enqueue_print_script('js/refocus-widgets.js', 'cnm-refocus-widgets', [], true); ?>

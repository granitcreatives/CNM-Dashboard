<?php
/**
 * Partial: REFOCUS Connected Plan Roadmap & Weekly Review Tabs
 */
if (!defined('ABSPATH')) {
    return;
}
?>
<!-- ==================================================================== -->
<!-- TAB 3: MY ROADMAP                                                    -->
<!-- ==================================================================== -->
<div class="cnm-refocus-tab-pane cnm-u-hidden" id="cnm-tab-pane-roadmap" role="tabpanel">
    
    <!-- High-level Goal & Horizon Card -->
    <div class="card cnm-u-mb-6 cnm-relative">
        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-u-gap-4">
            <div>
                <span class="tag gold cnm-u-text-10">EDITABLE STUDENT ROADMAP</span>
                <h2 id="cnm-roadmap-goal-display" class="cnm-mt-3 cnm-mb-2 cnm-fs-3xl">
                    <?php echo esc_html($roadmap['goal'] ?? 'Build strong foundations.'); ?>
                </h2>
                <p class="mini cnm-text-muted cnm-u-mb-0" id="cnm-roadmap-horizon-display">
                    Horizon: <strong><?php echo esc_html($roadmap['horizon'] ?? 'Target Exam 2027'); ?></strong>
                </p>
            </div>
            <button type="button" class="btn" id="cnm-btn-edit-roadmap-goal">
                &#9998; Edit Goal
            </button>
        </div>
        <p class="section-note cnm-mt-3 cnm-u-mb-0 cnm-fs-sm cnm-text-muted">
            Review this direction weekly. It is a planning proposal, not a prediction of your score or rank.
        </p>
    </div>

    <!-- 3 Current Priorities -->
    <div class="section-head cnm-u-mb-4">
        <div>
            <h3 class="cnm-fs-xl cnm-u-m-0">Current Strategic Priorities (Up to 3)</h3>
            <p class="mini cnm-text-muted cnm-mt-1">Each priority has an explicit, verifiable target outcome.</p>
        </div>
        <?php if (count($roadmap['priorities'] ?? []) < 3): ?>
            <button type="button" class="btn primary sm" id="cnm-btn-add-priority">+ Add Priority</button>
        <?php endif; ?>
    </div>

    <div class="grid cnm-grid-auto-lg cnm-gap-4" id="cnm-priorities-grid">
        <?php 
        $priorities = $roadmap['priorities'] ?? [];
        if (!empty($priorities)):
            foreach ($priorities as $idx => $p): 
                $pId = $p['id'] ?? ('prio_' . ($idx + 1));
                $pTitle = $p['title'] ?? 'Priority';
                $pOutcome = $p['outcome'] ?? '';
                $pTarget = $p['target_date'] ?? '';
                $pCount = (int)($p['linked_task_count'] ?? 0);
        ?>
            <div class="card cnm-priority-card cnm-u-flex cnm-u-flex-col cnm-u-justify-between" data-priority-id="<?php echo esc_attr($pId); ?>">
                <div>
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-mb-2">
                        <span class="tag gold cnm-fs-2xs">Priority 0<?php echo $idx + 1; ?></span>
                        <?php if ($pTarget): ?>
                            <span class="mini cnm-text-muted cnm-fs-xs">Target: <?php echo esc_html(date('j M Y', strtotime($pTarget))); ?></span>
                        <?php endif; ?>
                    </div>

                    <h3 class="cnm-fs-lg cnm-mb-2 cnm-text-primary"><?php echo esc_html($pTitle); ?></h3>

                    <div class="cnm-bg-card cnm-pad-input cnm-radius-sm cnm-border cnm-u-mb-3">
                        <span class="mini cnm-text-gold cnm-u-text-10 cnm-u-block cnm-mb-1">CONCRETE OUTCOME</span>
                        <div class="cnm-fs-sm cnm-leading-normal cnm-text-primary"><?php echo esc_html($pOutcome ?: 'Outcome not yet defined.'); ?></div>
                    </div>

                    <div class="mini cnm-text-muted cnm-fs-xs cnm-mb-3">
                        &#128197; <?php echo (int) $pCount; ?> weekly task<?php echo $pCount === 1 ? '' : 's'; ?> linked
                    </div>
                </div>

                <div class="cnm-u-flex cnm-u-gap-2">
                    <button type="button" class="btn primary sm cnm-btn-create-task-from-priority cnm-flex-1 cnm-fs-sm" data-priority-id="<?php echo esc_attr($pId); ?>" data-priority-title="<?php echo esc_attr($pTitle); ?>" data-priority-outcome="<?php echo esc_attr($pOutcome); ?>">
                        + Create weekly task
                    </button>
                    <button type="button" class="btn sm cnm-btn-edit-priority" data-priority-id="<?php echo esc_attr($pId); ?>" title="Edit Priority">&#9998;</button>
                </div>
            </div>
        <?php endforeach; ?>
        <?php else: ?>
            <div class="card cnm-col-span-full cnm-u-text-center cnm-pad-card-lg">
                <h3 class="cnm-fs-xl cnm-mb-2">No priorities defined yet.</h3>
                <p class="mini cnm-u-mb-4">Define up to 3 concrete priorities to guide your weekly planning.</p>
                <button type="button" class="btn primary" id="cnm-btn-add-first-priority">+ Add your first priority</button>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- ==================================================================== -->
<!-- TAB 4: WEEKLY REVIEW                                                 -->
<!-- ==================================================================== -->
<div class="cnm-refocus-tab-pane cnm-u-hidden" id="cnm-tab-pane-review" role="tabpanel">
    <?php 
    $summary = $weeklyReview['auto_summary'] ?? [];
    ?>

    <!-- Week Performance Summary live from Canonical Store -->
    <div class="card cnm-u-mb-6">
        <div class="section-head cnm-u-mb-4">
            <div>
                <span class="tag gold cnm-u-text-10">WEEKLY EVIDENCE</span>
                <h2 class="cnm-fs-2xl cnm-mt-2">Weekly Summary &middot; <?php echo esc_html($activeWeekKey); ?></h2>
            </div>
            <div class="cnm-u-flex cnm-u-flex-col cnm-items-end cnm-gap-2">
                <?php if ($isReviewShared && $sharedReviewMeta && $assignedMentor): ?>
                    <span id="cnm-review-status-badge" data-review-status="shared" class="tag cnm-bg-success-soft cnm-text-success cnm-border-success cnm-fs-xs">
                        Shared &middot; Version #<?php echo (int)($sharedReviewMeta['share_version'] ?? 1); ?> (Retrievable by <?php echo esc_html($assignedMentor['mentor_name']); ?>)
                    </span>
                <?php else: ?>
                    <span id="cnm-review-status-badge" data-review-status="draft" class="tag cnm-bg-hover cnm-text-muted cnm-fs-xs">
                        Draft (Saved to your workspace)
                    </span>
                <?php endif; ?>
                <span id="cnm-review-unshared-changes-badge" class="tag" style="background: rgba(240, 179, 107, 0.16); color: #f0b36b; border: 1px solid rgba(240, 179, 107, 0.4); font-size: 10px; <?php echo ($isReviewShared && $hasUnsharedDraftChanges) ? '' : 'display: none;'; ?>">
                    Draft edited since Version #<?php echo (int)($sharedReviewMeta['share_version'] ?? 1); ?> &mdash; earlier shared snapshot is unchanged
                </span>
            </div>
        </div>

        <!-- 4 Summary Stats -->
        <div class="stats cnm-u-grid cnm-grid-4 cnm-gap-3 cnm-u-mb-4">
            <div class="card cnm-bg-card cnm-p-4">
                <span class="mini cnm-text-muted cnm-fs-xs">Scheduled Tasks</span>
                <div class="cnm-fs-3xl cnm-u-font-bold cnm-text-primary cnm-u-mt-1"><?php echo (int)($summary['total_scheduled'] ?? 0); ?></div>
            </div>
            <div class="card cnm-bg-card cnm-p-4">
                <span class="mini cnm-text-success cnm-fs-xs">Completed (Self-reported)</span>
                <div class="cnm-fs-3xl cnm-u-font-bold cnm-text-success cnm-u-mt-1"><?php echo (int)($summary['total_completed'] ?? 0); ?></div>
            </div>
            <div class="card cnm-bg-card cnm-p-4">
                <span class="mini cnm-text-muted cnm-fs-xs">Unfinished</span>
                <div class="cnm-fs-3xl cnm-u-font-bold cnm-text-muted cnm-u-mt-1"><?php echo (int)($summary['total_unfinished'] ?? 0); ?></div>
            </div>
            <div class="card cnm-bg-card cnm-p-4">
                <span class="mini cnm-text-gold cnm-fs-xs">Recorded Time</span>
                <div class="cnm-fs-3xl cnm-u-font-bold cnm-text-gold cnm-u-mt-1"><?php echo round(((int)($summary['total_minutes'] ?? 0)) / 60, 1); ?> hrs</div>
            </div>
        </div>

        <?php if (!empty($summary['covered_sources'])): ?>
            <div class="mini cnm-text-muted">
                <strong>Covered this week:</strong>
                <?php foreach ($summary['covered_sources'] as $sItem): ?>
                    <span class="tag cnm-ml-2 cnm-u-text-10"><?php echo esc_html($sItem['title']); ?></span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Reflection & Adjustment Form -->
    <div class="grid">
        <div class="card">
            <h3 class="cnm-fs-xl cnm-mb-4">Weekly Reflection</h3>

            <label for="cnm-review-worked" class="cnm-u-block cnm-fs-sm cnm-text-muted cnm-mb-2">
                What worked well this week?
            </label>
            <textarea id="cnm-review-worked" rows="3" placeholder="e.g. Morning physics blocks went smoothly; free-body diagrams were clear." class="cnm-u-w-full cnm-bg-card cnm-text-primary cnm-border cnm-radius-sm cnm-p-3 cnm-mb-4 cnm-box-border"><?php echo esc_textarea($weeklyReview['what_worked'] ?? ''); ?></textarea>

            <label for="cnm-review-obstacles" class="cnm-u-block cnm-fs-sm cnm-text-muted cnm-mb-2">
                What got in the way?
            </label>
            <textarea id="cnm-review-obstacles" rows="3" placeholder="e.g. Got stuck on rolling friction question on Thursday; lost 45 minutes." class="cnm-u-w-full cnm-bg-card cnm-text-primary cnm-border cnm-radius-sm cnm-p-3 cnm-mb-4 cnm-box-border"><?php echo esc_textarea($weeklyReview['what_got_in_way'] ?? ''); ?></textarea>

            <label class="cnm-u-block cnm-fs-sm cnm-text-muted cnm-mb-2">
                Adjustments for next week (1 to 3 concrete actions)
            </label>
            <?php 
            $adjs = $weeklyReview['adjustments'] ?? ['', '', ''];
            for ($aIdx = 0; $aIdx < 3; $aIdx++): 
                $aVal = $adjs[$aIdx] ?? '';
            ?>
                <input type="text" class="cnm-review-adj-input cnm-u-w-full cnm-bg-card cnm-text-primary cnm-border cnm-radius-sm cnm-pad-input cnm-mb-2 cnm-box-border" id="cnm-review-adj-<?php echo (int) $aIdx; ?>" value="<?php echo esc_attr($aVal); ?>" placeholder="Action <?php echo $aIdx + 1; ?> (e.g. <?php echo $aIdx === 0 ? 'Spend 10 mins drawing diagram before equations' : ($aIdx === 1 ? 'Take a 5 min break at 45 mins' : 'Optional third action'); ?>)">
            <?php endfor; ?>

            <label for="cnm-review-mentor-q" class="cnm-u-block cnm-fs-sm cnm-text-muted cnm-mt-2 cnm-mb-2">
                Question for your mentor (optional)
            </label>
            <textarea id="cnm-review-mentor-q" rows="2" placeholder="e.g. Should I revisit conservation of energy before advancing to rotational dynamics?" class="cnm-u-w-full cnm-bg-card cnm-text-primary cnm-border cnm-radius-sm cnm-p-3 cnm-u-mb-5 cnm-box-border"><?php echo esc_textarea($weeklyReview['mentor_question'] ?? ''); ?></textarea>

            <div id="cnm-review-share-error" role="alert" class="cnm-u-hidden cnm-u-text-error cnm-bg-error-soft cnm-border-error cnm-radius-sm cnm-pad-input cnm-fs-sm cnm-mb-3"></div>

            <div class="cnm-u-flex cnm-gap-2 cnm-u-justify-end cnm-u-items-center cnm-u-flex-wrap">
                <span id="cnm-review-save-msg" class="mini cnm-text-gold cnm-u-hidden"></span>
                <button type="button" class="btn sm text cnm-u-hidden cnm-u-text-error cnm-fs-sm" id="cnm-btn-discard-pending-share">
                    Discard Pending Retry
                </button>
                <button type="button" class="btn<?php echo $assignedMentor ? '' : ' primary'; ?>" id="cnm-btn-save-review-draft">Save Review Draft</button>
                <?php if ($assignedMentor): ?>
                    <button type="button" class="btn primary" id="cnm-btn-share-with-mentor" data-mentor-name="<?php echo esc_attr($assignedMentor['mentor_name']); ?>">
                        <?php if ($isReviewShared && $hasUnsharedDraftChanges): ?>
                            Share Updated Snapshot with <?php echo esc_html($assignedMentor['mentor_name']); ?>
                        <?php elseif ($isReviewShared): ?>
                            Re-share Snapshot with <?php echo esc_html($assignedMentor['mentor_name']); ?>
                        <?php else: ?>
                            Share Review with <?php echo esc_html($assignedMentor['mentor_name']); ?>
                        <?php endif; ?>
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <!-- Mentor, Feedback & Contextual REFOCUS Live Sessions -->
        <div class="stack">
            <div class="card" id="cnm-study-mentor-card" data-has-mentor="<?php echo $assignedMentor ? '1' : '0'; ?>">
                <div class="eyebrow cnm-text-gold cnm-u-text-10">STUDY MENTOR</div>
                <?php if ($assignedMentor): ?>
                    <h3 id="cnm-assigned-mentor-name" class="cnm-mt-3 cnm-mb-2 cnm-fs-lg">
                        <?php echo esc_html($assignedMentor['mentor_name']); ?>
                    </h3>
                    <p class="mini cnm-leading-relaxed cnm-u-mb-3 cnm-text-muted">
                        Private drafts stay in your workspace until you deliberately share a snapshot. Later draft edits never alter an already-shared review unless you explicitly share an updated snapshot.
                    </p>
                <?php else: ?>
                    <h3 id="cnm-assigned-mentor-name" class="cnm-mt-3 cnm-mb-2 cnm-fs-lg">
                        No Mentor Assigned Yet
                    </h3>
                    <p class="mini cnm-leading-relaxed cnm-u-mb-3 cnm-text-muted" id="cnm-no-mentor-notice">
                        No academic mentor is currently assigned to your account. Your weekly review drafts and reflections stay private in your personal workspace.
                    </p>
                <?php endif; ?>
                <div class="cnm-pt-2 cnm-border-t cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap">
                    <span class="mini cnm-text-muted cnm-fs-xs">Have a lecture timestamp or practice question doubt?</span>
                    <a class="btn sm text cnm-fs-xs cnm-py-1 cnm-text-gold" href="<?php echo esc_url(home_url('/dashboard/courses')); ?>">
                        Ask in Chapter Workspace &rarr;
                    </a>
                </div>
            </div>

            <!-- Mentor Feedback & Suggested Next Action Card -->
            <div class="card" id="cnm-mentor-feedback-card" style="<?php echo !empty($mentorFeedbackItems) ? '' : 'display: none;'; ?>">
                <div class="eyebrow cnm-text-gold cnm-u-text-10">MENTOR FEEDBACK &amp; NEXT ACTION</div>
                <h3 class="cnm-mt-2 cnm-mb-3 cnm-fs-lg">Guidance for <?php echo esc_html($activeWeekKey); ?></h3>

                <div id="cnm-mentor-feedback-list" class="cnm-u-flex cnm-u-flex-col cnm-gap-3">
                    <?php foreach ($mentorFeedbackItems as $fb):
                        $fbId = (int)($fb['id'] ?? 0);
                        $sug = $fb['suggested_action'] ?? [];
                        $isAdded = !empty($fb['is_added_to_plan']);
                        $schedDate = $fb['scheduled_task']['scheduled_date'] ?? ($sug['target_date'] ?? $todayStr);
                    ?>
                        <div class="cnm-mentor-feedback-item cnm-bg-card cnm-border cnm-radius-ctrl cnm-p-3" data-feedback-id="<?php echo esc_attr((string)$fbId); ?>">
                            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-gap-2 cnm-u-mb-2">
                                <strong class="cnm-fs-md cnm-text-gold"><?php echo esc_html($fb['mentor_name'] ?? 'Assigned Mentor'); ?></strong>
                                <span class="mini cnm-fs-xs cnm-text-muted"><?php echo esc_html($fb['created_at'] ?? ''); ?></span>
                            </div>
                            <p class="cnm-mentor-feedback-body cnm-fs-md cnm-leading-normal cnm-text-primary cnm-mb-3 cnm-pre-wrap"><?php echo esc_html($fb['feedback_text'] ?? ''); ?></p>

                            <div class="cnm-mentor-suggested-action cnm-bg-elevated cnm-border cnm-radius-sm cnm-p-3">
                                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-u-gap-2 cnm-mb-2">
                                    <div>
                                        <span class="tag gold cnm-fs-2xs cnm-u-mb-1 cnm-u-ib">SUGGESTED NEXT ACTION</span>
                                        <div class="cnm-mentor-action-title cnm-fs-md cnm-u-font-bold cnm-text-primary">
                                            <?php echo esc_html($sug['title'] ?? ''); ?>
                                        </div>
                                    </div>
                                    <span class="mini cnm-fs-xs cnm-text-muted cnm-nowrap">
                                        <?php echo esc_html(($sug['subject'] ?? 'General') . ' · ' . (int)($sug['duration_minutes'] ?? 30) . ' min'); ?>
                                    </span>
                                </div>
                                <div class="mini cnm-mentor-action-criterion cnm-text-secondary cnm-fs-xs cnm-mb-2">
                                    <strong>Done means:</strong> <?php echo esc_html($sug['completion_criterion'] ?? ''); ?>
                                </div>
                                <div class="cnm-mentor-add-error mini cnm-u-hidden cnm-u-text-error cnm-u-mb-2" role="alert"></div>
                                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap">
                                    <span class="mini cnm-fs-xs cnm-text-muted">
                                        Target date: <strong><?php echo esc_html($schedDate); ?></strong>
                                    </span>
                                    <button type="button"
                                            class="btn sm <?php echo $isAdded ? '' : 'primary '; ?>cnm-btn-add-mentor-suggestion"
                                            data-feedback-id="<?php echo esc_attr((string)$fbId); ?>"
                                            data-target-date="<?php echo esc_attr($sug['target_date'] ?? $todayStr); ?>"
                                            data-added="<?php echo $isAdded ? '1' : '0'; ?>"
                                            <?php echo $isAdded ? 'disabled' : ''; ?>>
                                        <?php if ($isAdded): ?>
                                            &#10003; Added to Planner (<?php echo esc_html($schedDate); ?>)
                                        <?php else: ?>
                                            + Add Suggested Action to Plan
                                        <?php endif; ?>
                                    </button>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="card">
                <div class="eyebrow cnm-text-gold cnm-u-text-10">LIVE STRATEGY SESSIONS</div>
                <h3 class="cnm-mt-3 cnm-mb-2 cnm-fs-lg">REFOCUS Workshops</h3>
                
                <?php if (!empty($refocusSessions)): ?>
                    <div class="cnm-u-flex cnm-u-flex-col cnm-gap-2">
                        <?php foreach ($refocusSessions as $rs): ?>
                            <div class="cnm-pad-input cnm-bg-card cnm-radius-sm cnm-border">
                                <strong class="cnm-fs-md cnm-text-primary"><?php echo esc_html($rs['title']); ?></strong>
                                <div class="mini cnm-text-muted cnm-mt-1">
                                    <?php echo esc_html(date('l, j M &middot; g:i A', strtotime($rs['starts_at']))); ?>
                                </div>
                                <a class="btn sm text cnm-fs-xs cnm-py-1 cnm-text-gold" href="<?php echo esc_url(site_url('/dashboard/live-sessions/' . $rs['id'])); ?>">
                                    View Session &rarr;
                                </a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="mini cnm-text-muted cnm-u-mb-0">
                        No live REFOCUS strategy sessions are scheduled for this week.
                    </p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

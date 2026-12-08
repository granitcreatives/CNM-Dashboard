<?php
/**
 * Partial: REFOCUS Mock Autopsy Question Review Table, Follow-Up Log & Modals
 */
if (!defined('ABSPATH')) {
    return;
}
?>
<!-- 8. QUESTION REVIEW & MISTAKE ENTRY TABLE -->
<div class="cnm-autopsy-card">
    <div class="cnm-autopsy-card-header">
        <h3 class="cnm-autopsy-section-title">
            <span>ðŸ“</span> Reviewed Questions & Mistakes (<span id="cnmReviewedCountHeader"><?php echo count($items); ?></span>)
        </h3>
        <button type="button" class="cnm-autopsy-btn-gold" id="cnmBtnAddMistakeSecondary">
            <span>âž•</span> Fast Mistake Entry
        </button>
    </div>

    <div class="cnm-overflow-x-auto">
        <table class="cnm-autopsy-table" id="cnmQuestionsTable">
            <thead>
                <tr>
                    <th class="cnm-w-avatar-lg">Ref</th>
                    <th class="cnm-w-sm">Subject & Topic</th>
                    <th class="cnm-w-sm">Outcome</th>
                    <th class="cnm-w-sm">Primary Cause</th>
                    <th class="cnm-w-sm">Marks Math</th>
                    <th>Diagnosis & Corrective Action</th>
                    <th class="cnm-w-sm cnm-u-text-right">Actions</th>
                </tr>
            </thead>
            <tbody id="cnmQuestionsTableBody">
                <?php if (empty($items)): ?>
                <tr id="cnmEmptyQuestionsRow">
                    <td colspan="7" class="cnm-u-text-center cnm-pad-card-lg cnm-u-color-muted">
                        No questions reviewed yet for this test. Click <strong>"Fast Mistake Entry"</strong> to record reviewed questions.
                    </td>
                </tr>
                <?php else: ?>
                    <?php foreach ($items as $it): 
                        $outcomeBadgeClass = 'cnm-badge-incorrect';
                        if ($it['outcome'] === 'unattempted') $outcomeBadgeClass = 'cnm-badge-unattempted';
                        if ($it['outcome'] === 'correct') $outcomeBadgeClass = 'cnm-badge-correct';
                        if ($it['outcome'] === 'partially_correct') $outcomeBadgeClass = 'cnm-badge-partial';
                        if ($it['outcome'] === 'unknown') $outcomeBadgeClass = 'cnm-badge-unknown';

                        $isScheduled = !empty($it['action_task_published']);
                        $isReviewQueue = !empty($it['review_item_uid']);
                    ?>
                    <tr data-entry-uid="<?php echo esc_attr($it['entry_uid']); ?>">
                        <td>
                            <strong class="cnm-text-white cnm-fs-md"><?php echo esc_html($it['question_ref']); ?></strong>
                            <div class="cnm-fs-xs cnm-u-color-muted"><?php echo esc_html($it['question_type']); ?></div>
                        </td>
                        <td>
                            <strong class="cnm-text-blue"><?php echo esc_html($it['subject']); ?></strong>
                            <?php if (!empty($it['chapter_link'])): ?>
                                <div class="cnm-fs-xs cnm-u-color-muted"><?php echo esc_html($it['chapter_link']); ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="cnm-autopsy-badge <?php echo esc_attr($outcomeBadgeClass); ?>">
                                <?php echo esc_html(str_replace('_', ' ', $it['outcome'])); ?>
                            </span>
                            <?php if ($it['outcome'] === 'unattempted' && !empty($it['unattempted_reason'])): ?>
                                <div class="cnm-fs-xs cnm-u-color-muted cnm-mt-1">
                                    (<?php echo esc_html(str_replace('_', ' ', $it['unattempted_reason'])); ?>)
                                </div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="cnm-autopsy-badge cnm-badge-cause">
                                <?php echo esc_html($it['primary_cause']); ?>
                            </span>
                            <?php if (!empty($it['contributing_causes_list'])): ?>
                                <div class="cnm-fs-xs cnm-u-color-muted cnm-u-mt-1">
                                    + <?php echo esc_html(implode(', ', $it['contributing_causes_list'])); ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($it['has_marking_data'])): ?>
                                <div class="cnm-fs-sm cnm-fw-extrabold cnm-u-text-gold">
                                    Diff: <?php echo esc_html((string) $it['marks_difference']); ?>m
                                </div>
                                <div class="cnm-fs-xs cnm-u-color-muted">
                                    Unearned: <?php echo esc_html((string) $it['marks_unearned']); ?>m â€¢ Pen: <?php echo esc_html((string) $it['marks_penalty']); ?>m
                                </div>
                                <div class="cnm-fs-xs cnm-u-color-secondary">
                                    (<?php echo esc_html((string) $it['awarded_marks']); ?> / <?php echo esc_html((string) $it['max_marks']); ?>)
                                </div>
                            <?php else: ?>
                                <span class="cnm-fs-xs cnm-u-color-muted cnm-italic">Omitted</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($it['what_happened'])): ?>
                                <div class="cnm-fs-sm cnm-u-color-secondary cnm-u-mb-1">
                                    <strong class="cnm-u-color-muted">Happened:</strong> <?php echo esc_html($it['what_happened']); ?>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($it['corrective_action'])): ?>
                                <div class="cnm-fs-xs cnm-u-text-success">
                                    <strong>Fix:</strong> <?php echo esc_html($it['corrective_action']); ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td class="cnm-u-text-right">
                            <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-1 cnm-items-end">
                                <?php if ($isScheduled): ?>
                                    <span class="cnm-autopsy-badge cnm-bg-success-soft cnm-u-text-success cnm-border-success" title="Corrective task scheduled in Weekly Power Planner">
                                        âœ“ In Planner
                                    </span>
                                <?php else: ?>
                                    <button type="button" class="cnm-autopsy-btn-secondary cnm-btn-schedule-task cnm-pad-chip cnm-fs-xs" data-entry-uid="<?php echo esc_attr($it['entry_uid']); ?>" title="Preview and schedule corrective task into Power Planner">
                                        âš¡ Plan Task
                                    </button>
                                <?php endif; ?>

                                <?php if ($isReviewQueue): ?>
                                    <span class="cnm-autopsy-badge cnm-bg-gold-soft cnm-text-gold-strong cnm-border" title="Concept added to Review Queue for active recall">
                                        ðŸ” In Review
                                    </span>
                                <?php else: ?>
                                    <button type="button" class="cnm-autopsy-btn-secondary cnm-btn-add-review cnm-pad-chip cnm-fs-xs" data-entry-uid="<?php echo esc_attr($it['entry_uid']); ?>" title="1-click add to Review Queue for active recall">
                                        ðŸ” Review Queue
                                    </button>
                                <?php endif; ?>

                                <div class="cnm-u-flex cnm-u-gap-1 cnm-mt-1">
                                    <button type="button" class="cnm-autopsy-btn-secondary cnm-btn-log-followup cnm-pad-badge cnm-u-text-10" data-entry-uid="<?php echo esc_attr($it['entry_uid']); ?>" title="Log follow-up practice attempt">
                                        ðŸŽ¯ Follow-Up
                                    </button>
                                    <button type="button" class="cnm-autopsy-btn-secondary cnm-btn-edit-entry cnm-pad-badge cnm-u-text-10" data-entry-uid="<?php echo esc_attr($it['entry_uid']); ?>" title="Edit entry">
                                        âœï¸
                                    </button>
                                    <button type="button" class="cnm-autopsy-btn-secondary cnm-btn-delete-entry cnm-pad-badge cnm-u-text-10 cnm-u-text-error" data-entry-uid="<?php echo esc_attr($it['entry_uid']); ?>" title="Delete entry">
                                        ðŸ—‘ï¸
                                    </button>
                                </div>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- 9. FOLLOW-UP PRACTICE LOG -->
<div class="cnm-autopsy-card">
    <div class="cnm-autopsy-card-header">
        <h3 class="cnm-autopsy-section-title">
            <span>ðŸŽ¯</span> Follow-Up Practice Log (<span id="cnmFollowupCountHeader"><?php echo count($followups); ?></span>)
        </h3>
        <span class="cnm-fs-xs cnm-u-color-muted">
            Separate from historical test score â€¢ Re-solve original vs new practice
        </span>
    </div>

    <div class="cnm-overflow-x-auto">
        <table class="cnm-autopsy-table" id="cnmFollowupTable">
            <thead>
                <tr>
                    <th class="cnm-w-sm">Date</th>
                    <th>Topic / Reference</th>
                    <th class="cnm-w-sm">Type</th>
                    <th class="cnm-w-sm">Attempted / Correct</th>
                    <th class="cnm-w-sm">Accuracy</th>
                    <th>Notes</th>
                </tr>
            </thead>
            <tbody id="cnmFollowupTableBody">
                <?php if (empty($followups)): ?>
                <tr id="cnmEmptyFollowupRow">
                    <td colspan="6" class="cnm-u-text-center cnm-pad-card-lg cnm-u-color-muted">
                        No follow-up practice sessions logged yet. Click "Follow-Up" on any reviewed mistake to record follow-up practice.
                    </td>
                </tr>
                <?php else: ?>
                    <?php foreach ($followups as $fl): 
                        $pct = ($fl['questions_attempted'] > 0) ? round(($fl['questions_correct'] / $fl['questions_attempted']) * 100, 1) : 0;
                    ?>
                    <tr>
                        <td><?php echo esc_html($fl['practice_date']); ?></td>
                        <td><strong class="cnm-text-white"><?php echo esc_html($fl['topic']); ?></strong></td>
                        <td>
                            <span class="cnm-autopsy-badge cnm-bg-info-soft cnm-text-blue cnm-border-info">
                                <?php echo !empty($fl['is_repeat_of_original']) ? 'Re-solved Original' : 'New Fresh Practice'; ?>
                            </span>
                        </td>
                        <td><?php echo (int) $fl['questions_correct']; ?> / <?php echo (int) $fl['questions_attempted']; ?> Qs</td>
                        <td><strong class="cnm-u-text-success"><?php echo (float) $pct; ?>%</strong></td>
                        <td class="cnm-u-color-secondary cnm-fs-xs"><?php echo esc_html($fl['notes']); ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

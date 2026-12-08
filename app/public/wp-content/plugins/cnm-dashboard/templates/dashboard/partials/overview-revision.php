<?php
/**
 * Partial: Overview Revision Deck (#page-revision) + Dream Target Customizer Modal
 */
if (!defined('ABSPATH')) {
    return;
}

$revItem = null;
if (!empty($dto->dueReviewItems)) {
    foreach ($dto->dueReviewItems as $di) {
        if (empty($di['latest_recall_result'])) {
            $revItem = $di;
            break;
        }
    }
    if (!$revItem) {
        $revItem = $dto->dueReviewItems[0];
    }
}
if (!$revItem && !empty($dto->recentReviewedItem)) {
    $revItem = [
        'item_uid'             => $dto->recentReviewedItem['item_uid'],
        'concept_title'        => $dto->recentReviewedItem['concept_title'],
        'subject'              => $dto->recentReviewedItem['subject'],
        'recall_prompt'        => 'Static friction limits and applied forces.',
        'short_note'           => 'Static friction adjusts to oppose slipping, up to its maximum μₛN.',
        'latest_recall_result' => $dto->recentReviewedItem['recall_result'],
        'next_review_date'     => $dto->recentReviewedItem['scheduled_next_date'],
    ];
}
$isAlreadyReviewed = $revItem && !empty($revItem['latest_recall_result']);
?>
<div class="cnm-content-page" id="page-revision">
    <div class="title-row">
        <div>
            <div class="eyebrow"><?php echo esc_html(cnm_t('REFOCUS / REVISION · SPACED ACTIVE RECALL DECK')); ?></div>
            <h1><?php echo esc_html(cnm_t('Bring it back to mind.')); ?></h1>
            <p><?php echo esc_html(cnm_t('Retrieve before revealing. Rate your recall honestly to lock the optimal spaced interval.')); ?></p>
        </div>
        <div class="date"><?php echo esc_html($dto->configuredDateFormatted); ?><br><span class="tag"><?php echo esc_html(cnm_t('Active Recall')); ?></span></div>
    </div>

    <div class="cnm-revision-deck-hud" id="cnmRevisionDeckHud" role="region" aria-label="Tactile Active Recall Deck Controls">
        <div class="cnm-rev-hud-left">
            <span class="cnm-rev-hud-pill cnm-rev-hud-pill--due"><strong><?php echo count($dto->dueReviewItems ?? []); ?></strong> Due in Recall Deck</span>
            <span class="cnm-rev-hud-pill">Schedule: <strong>1d &rarr; 3d &rarr; 7d &rarr; 14d &rarr; 30d</strong></span>
        </div>
        <div class="cnm-rev-hud-shortcuts" aria-label="Keyboard Recall Shortcuts">
            <span class="cnm-rev-key-chip"><kbd>Space</kbd> Reveal</span>
            <span class="cnm-rev-key-chip"><kbd>1</kbd> Recalled (+7d+)</span>
            <span class="cnm-rev-key-chip"><kbd>2</kbd> Partly (+3d)</span>
            <span class="cnm-rev-key-chip"><kbd>3</kbd> Needed Note (+1d)</span>
        </div>
    </div>

    <?php if ($revItem): ?>
        <div class="grid cnm-revision-deck-grid">
            <div class="card cnm-tactile-flashcard" id="revisionCard" data-item-uid="<?php echo esc_attr($revItem['item_uid']); ?>" data-due-date="<?php echo esc_attr($revItem['next_review_date']); ?>">
                <?php
                $revTagTodayIso = function_exists('wp_date') ? wp_date('Y-m-d') : gmdate('Y-m-d');
                $revTagNextRaw = trim((string) ($revItem['next_review_date'] ?? ''));
                $revTagPrefix = ($revTagNextRaw !== '' && strtotime($revTagNextRaw) !== false && substr($revTagNextRaw, 0, 10) < $revTagTodayIso)
                    ? ('DUE NOW (OVERDUE SINCE ' . strtoupper(wp_date('j M', strtotime($revTagNextRaw))) . ')')
                    : 'DUE TODAY';
                ?>
                <div class="cnm-flashcard-top-bar">
                    <span class="tag gold" id="revisionSubjectTag"><?php echo esc_html($revTagPrefix . ' · ' . strtoupper($revItem['subject'])); ?></span>
                    <span class="cnm-flashcard-mode-badge">Active Retrieval Prompt</span>
                </div>
                <h2 id="revisionConceptTitle" class="cnm-mt-4"><?php echo esc_html($revItem['concept_title']); ?></h2>
                <p id="revisionPrompt" class="cnm-flashcard-prompt cnm-mt-3 cnm-mb-5 cnm-fs-body cnm-text-primary">Before looking at the explanation: <?php echo esc_html($revItem['recall_prompt']); ?></p>
                <div id="revisionRevealContainer">
                    <?php if ($isAlreadyReviewed):
                        $revTodayIso = function_exists('wp_date') ? wp_date('Y-m-d') : gmdate('Y-m-d');
                        $rawRevNext = trim((string) ($revItem['next_review_date'] ?? ''));
                        if ($rawRevNext !== '' && strtotime($rawRevNext) !== false) {
                            $readableNextDate = substr($rawRevNext, 0, 10) < $revTodayIso
                                ? ('Due now (overdue since ' . wp_date('j M', strtotime($rawRevNext)) . ')')
                                : wp_date('j F', strtotime($rawRevNext));
                        } else {
                            $readableNextDate = 'in spaced interval';
                        }
                    ?>
                        <div class="feedback">Review recorded as self-reported recall. Next review: <strong><?php echo esc_html($readableNextDate); ?></strong>.</div>
                        <a class="btn primary cnm-mt-3" href="#today">Back to your day →</a>
                    <?php else: ?>
                        <button type="button" class="btn primary cnm-reveal-card-btn" id="btnRevealExplanation" data-action="reveal"><span><?php echo esc_html(cnm_t('Reveal explanation')); ?></span><kbd class="cnm-recall-key-hint" aria-hidden="true">Space</kbd></button>
                        <div id="revealedExplanation" class="cnm-u-hidden cnm-u-mt-5">
                            <div class="feedback" id="revisionShortNote"><?php echo esc_html($revItem['short_note'] ?: 'Static friction adjusts to oppose slipping, up to its maximum μₛN.'); ?></div>
                            <p class="mini cnm-u-mt-4"><?php echo esc_html(cnm_t('How did your recall go? This is your own assessment.')); ?></p>
                            <div class="cnm-recall-actions">
                                <button type="button" class="btn primary cnm-recall-rate-btn cnm-recall-rate-btn--strong" data-action="record-recall" data-result="recalled_independently" data-uid="<?php echo esc_attr($revItem['item_uid']); ?>"><span class="cnm-recall-btn-label"><?php echo esc_html(cnm_t('I recalled it')); ?></span><span class="cnm-recall-interval-pill">+7d+</span><kbd class="cnm-recall-key-hint" aria-hidden="true">1</kbd></button>
                                <button type="button" class="btn cnm-recall-rate-btn cnm-recall-rate-btn--partial" data-action="record-recall" data-result="partly_recalled" data-uid="<?php echo esc_attr($revItem['item_uid']); ?>"><span class="cnm-recall-btn-label"><?php echo esc_html(cnm_t('Partly recalled')); ?></span><span class="cnm-recall-interval-pill">+3d</span><kbd class="cnm-recall-key-hint" aria-hidden="true">2</kbd></button>
                                <button type="button" class="btn cnm-recall-rate-btn cnm-recall-rate-btn--again" data-action="record-recall" data-result="could_not_recall" data-uid="<?php echo esc_attr($revItem['item_uid']); ?>"><span class="cnm-recall-btn-label"><?php echo esc_html(cnm_t('Needed the explanation')); ?></span><span class="cnm-recall-interval-pill">+1d</span><kbd class="cnm-recall-key-hint" aria-hidden="true">3</kbd></button>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="card">
                <h3>Why this is here</h3>
                <p class="mini">Created from practice question review. Scheduled using transparent spaced repetition intervals [1, 3, 7, 14, 30] calendar days.</p>
                <?php if (!empty($revItem['chapter_link'])): ?><a class="btn text" href="<?php echo esc_url($revItem['chapter_link']); ?>" target="_blank" rel="noopener">See original lesson / question ↗</a><?php endif; ?>
                <details class="cnm-u-mt-5"><summary>About this review</summary>Recall ratings are self-reported. They guide review scheduling and are not a verified mastery score.</details>
            </div>
        </div>
        <div class="card cnm-u-mt-6" id="remainingReviewQueueCard">
            <div class="section-head cnm-u-mb-3">
                <h3>Remaining Review Queue</h3>
                <?php $remainingItems = array_values(array_filter($dto->dueReviewItems ?? [], fn($it) => $it['item_uid'] !== ($revItem['item_uid'] ?? ''))); ?>
                <span class="tag gold" id="remainingQueueBadge"><?php echo count($remainingItems); ?> remaining</span>
            </div>
            <div id="remainingQueueItemsList">
                <?php if (!empty($remainingItems)): ?>
                    <?php if (!$isParentObserver): ?>
                        <div class="cnm-batch-cap-bar" id="cnmRevBatchCapBar"><span>Calm revision pace: take 1 concept at a time — untouched items wait safely.</span><button type="button" class="btn cnm-u-minh-44 cnm-nowrap" id="cnmRevBatchCapToggle" aria-expanded="false">Focus on Top 5 Today (Calm Mode)</button></div>
                    <?php endif; ?>
                    <div class="cnm-due-queue-list is-batch-capped cnm-u-flex cnm-u-flex-col cnm-gap-2" id="remainingQueueItemsInnerWrap">
                        <?php foreach ($remainingItems as $rem): ?>
                            <div class="task cnm-due-queue-item cnm-pad-card-sm cnm-bg-card cnm-border cnm-radius-ctrl cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-gap-3" data-item-uid="<?php echo esc_attr($rem['item_uid']); ?>" data-due-date="<?php echo esc_attr($rem['next_review_date']); ?>">
                                <div class="cnm-u-flex cnm-gap-2 cnm-u-items-center cnm-min-w-0"><span class="tag"><?php echo esc_html(strtoupper($rem['subject'])); ?></span><div class="detail cnm-min-w-0"><strong><?php echo esc_html($rem['concept_title']); ?></strong><small class="cnm-u-block cnm-text-muted cnm-fs-xs cnm-mt-1">Ready to refresh (<?php echo esc_html($rem['next_review_date']); ?>) · <?php echo esc_html($rem['recall_prompt'] ?? 'Concept review'); ?></small></div></div>
                                <button type="button" class="btn primary cnm-btn-load-review cnm-fs-sm cnm-pad-btn-sm cnm-nowrap" data-action="load-review" data-uid="<?php echo esc_attr($rem['item_uid']); ?>">Review now →</button>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="mini cnm-u-m-0 cnm-text-muted" id="noRemainingQueueNotice">No other review items due today. You are all caught up!</p>
                <?php endif; ?>
            </div>
        </div>
    <?php else: ?>
        <div class="card empty">
            <div class="eyebrow">REVISION QUEUE</div><h2>No items due for review right now.</h2>
            <p>When you complete practice sets or identify questions to revisit, they will appear here automatically.</p>
            <a class="btn primary" href="<?php echo esc_url(site_url('/dashboard')); ?>">Back to Today →</a>
        </div>
    <?php endif; ?>
</div>

<?php if (!$isParentObserver): ?>
    <div class="cnm-target-customizer-popover" id="cnmDreamTargetModal" role="dialog" aria-modal="true" aria-labelledby="cnmDreamTargetModalTitle" aria-hidden="true" hidden>
        <div class="cnm-target-customizer-box">
            <div class="cnm-target-customizer-head">
                <div><span class="cnm-rh-card-eyebrow cnm-mb-1 cnm-u-text-gold">PERSONALIZE YOUR NORTH STAR</span><h3 id="cnmDreamTargetModalTitle" class="cnm-u-m-0 cnm-fs-lg cnm-fw-extrabold cnm-u-color-primary">Dream College &amp; Target Rank Customizer</h3></div>
                <button type="button" class="cnm-target-close-btn" id="cnmCloseDreamTargetModal" aria-label="Close Target Customizer">&times;</button>
            </div>
            <?php $isNeetDream = stripos((string) $cleanExamType, 'NEET') !== false; ?>
            <div class="cnm-target-presets-row" aria-label="Quick Dream Target Presets">
                <?php if ($isNeetDream): ?>
                    <button type="button" class="cnm-target-preset-chip" data-dream-preset="1" data-dream-college="AIIMS NEW DELHI (MBBS)" data-dream-air="50">AIIMS Delhi · MBBS</button>
                    <button type="button" class="cnm-target-preset-chip" data-dream-preset="1" data-dream-college="CMC VELLORE (MBBS)" data-dream-air="200">CMC Vellore · MBBS</button>
                    <button type="button" class="cnm-target-preset-chip" data-dream-preset="1" data-dream-college="JIPMER PUDUCHERRY (MBBS)" data-dream-air="300">JIPMER · MBBS</button>
                <?php else: ?>
                    <button type="button" class="cnm-target-preset-chip" data-dream-preset="1" data-dream-college="IIT BOMBAY (CSE)" data-dream-air="60">IIT Bombay · CSE</button>
                    <button type="button" class="cnm-target-preset-chip" data-dream-preset="1" data-dream-college="IIT DELHI (MnC)" data-dream-air="300">IIT Delhi · MnC</button>
                    <button type="button" class="cnm-target-preset-chip" data-dream-preset="1" data-dream-college="IIT MADRAS (AI & DS)" data-dream-air="450">IIT Madras · AI</button>
                    <button type="button" class="cnm-target-preset-chip" data-dream-preset="1" data-dream-college="NIT TRICHY (CSE)" data-dream-air="1200">NIT Trichy · CSE</button>
                <?php endif; ?>
            </div>
            <form id="cnmDreamTargetForm" class="cnm-target-customizer-form">
                <input type="hidden" id="cnmTargetYearInput" name="target_year" value="<?php echo (int) $targetExamYear; ?>">
                <input type="hidden" id="cnmTargetExamInput" name="exam_type" value="<?php echo esc_attr($cleanExamType); ?>">
                <div class="cnm-target-field"><label>Target Exam Track (Admission Verified)</label><div class="cnm-set-admission-item cnm-pad-input cnm-flex-row cnm-u-items-center cnm-u-justify-between"><strong><?php echo esc_html($cleanExamType . ' ' . (int) $targetExamYear); ?></strong><span class="cnm-set-lock-badge">Locked</span></div></div>
                <div class="cnm-target-field"><label for="cnmDreamCollegeInput">Dream College &amp; Program</label><input type="text" id="cnmDreamCollegeInput" name="dream_college" maxlength="80" value="<?php echo esc_attr($dreamCollege); ?>" placeholder="e.g. IIT BOMBAY (CSE)" required></div>
                <div class="cnm-target-field"><label for="cnmTargetAirInput">Target All-India Rank (AIR)</label><input type="number" id="cnmTargetAirInput" name="target_air" min="1" max="50000" value="<?php echo (int) $targetAirGoal; ?>" required></div>
                <div class="cnm-target-actions"><button type="button" class="cnm-rh-btn cnm-rh-btn-secondary" id="cnmCancelDreamTargetBtn">Cancel</button><button type="submit" class="cnm-rh-btn cnm-rh-btn-primary" id="cnmSaveDreamTargetBtn">Save North Star &rarr;</button></div>
            </form>
        </div>
    </div>
<?php endif; ?>

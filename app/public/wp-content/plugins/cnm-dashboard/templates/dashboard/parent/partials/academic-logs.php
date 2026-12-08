<?php
/**
 * Parent Portal Partial: Academic Progress Ledger & RISE Score Audit Logs (Table + Mobile Cards)
 */
if (!defined('ABSPATH')) {
    exit;
}
?>
<div class="cnm-content-page is-hidden" id="page-rise-score" hidden>
    <!-- 1. Academic Progress & Learning Ledger -->
    <section class="cnm-parent-section-card" aria-label="<?php echo cnm_esc_t('Academic Progress and Learning Ledger', $activeLang); ?>">
        <div class="cnm-parent-card-head">
            <div>
                <h2 class="cnm-parent-section-title"><?php echo cnm_esc_t('Academic Progress & Learning Ledger', $activeLang); ?></h2>
                <p class="cnm-parent-section-sub"><?php echo cnm_esc_t('Verified concept lessons, learning checkpoints, and problem-solving completions.', $activeLang); ?></p>
            </div>
            <span class="cnm-parent-scope-badge"><?php echo cnm_esc_t('Academic Scope (Confidential reflections redacted)', $activeLang); ?></span>
        </div>

        <?php if (empty($academic_journey)): ?>
            <p class="cnm-parent-muted"><?php echo cnm_esc_t('No academic activity or checkpoint submissions logged for this student yet.', $activeLang); ?></p>
        <?php else: ?>
            <div class="cnm-parent-table-wrap cnm-parent-table-wrap--cards-mobile">
                <table class="cnm-parent-table">
                    <thead>
                        <tr>
                            <th><?php echo cnm_esc_t('Date', $activeLang); ?></th>
                            <th><?php echo cnm_esc_t('Activity', $activeLang); ?></th>
                            <th><?php echo cnm_esc_t('Subject / Topic', $activeLang); ?></th>
                            <th><?php echo cnm_esc_t('Score / Status', $activeLang); ?></th>
                            <th><?php echo cnm_esc_t('Category', $activeLang); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($academic_journey as $ev): ?>
                            <?php
                            $p = is_array($ev['payload'] ?? null) ? $ev['payload'] : (json_decode($ev['payload_json'] ?? '{}', true) ?: []);
                            $taxParts = array_filter([$p['subject_name'] ?? null, $p['topic_name'] ?? null, $p['sub_topic_name'] ?? null]);
                            ?>
                            <tr>
                                <td><?php echo esc_html((string) ($ev['formatted_date'] ?? ($ev['occurred_at'] ?? ''))); ?></td>
                                <td>
                                    <strong data-no-i18n="1"><?php echo esc_html((string) ($ev['title'] ?? ($ev['event_type'] ?? ''))); ?></strong>
                                    <span class="cnm-parent-muted cnm-u-block"><?php echo esc_html((string) ($ev['subtitle'] ?? '')); ?></span>
                                </td>
                                <td><?php echo esc_html(!empty($taxParts) ? implode(' • ', $taxParts) : 'Curriculum Core'); ?></td>
                                <td>
                                    <?php if (isset($ev['formatted_score']) && $ev['formatted_score'] !== ''): ?>
                                        <strong><?php echo esc_html((string) $ev['formatted_score']); ?></strong>
                                    <?php elseif (isset($ev['score']) && (float) $ev['score'] > 0): ?>
                                        <strong><?php echo esc_html((string) round((float) $ev['score'], 1)); ?>%</strong>
                                    <?php else: ?>
                                        <span class="cnm-parent-status-done"><?php echo cnm_esc_t('Completed', $activeLang); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><span class="cnm-parent-scope-badge"><?php echo esc_html(ucfirst((string) ($ev['category'] ?? 'Academic'))); ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <div class="cnm-parent-mobile-cards">
                    <?php foreach ($academic_journey as $ev): ?>
                        <div class="cnm-parent-mobile-card">
                            <div class="cnm-parent-mobile-card-row">
                                <strong data-no-i18n="1"><?php echo esc_html((string) ($ev['title'] ?? ($ev['event_type'] ?? ''))); ?></strong>
                                <span class="cnm-parent-scope-badge"><?php echo esc_html(ucfirst((string) ($ev['category'] ?? 'Academic'))); ?></span>
                            </div>
                            <span class="cnm-parent-muted"><?php echo esc_html((string) ($ev['formatted_date'] ?? ($ev['occurred_at'] ?? ''))); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </section>

    <!-- 2. RISE Score Audit Logs -->
    <section class="cnm-parent-section-card" aria-label="<?php echo cnm_esc_t('RISE Score Audit Logs', $activeLang); ?>">
        <div class="cnm-parent-card-head">
            <div>
                <h2 class="cnm-parent-section-title"><?php echo cnm_esc_t('RISE Score Audit Logs', $activeLang); ?></h2>
                <p class="cnm-parent-section-sub"><?php echo cnm_esc_t('Historical student test scores with clear separation of verified vs manual logs.', $activeLang); ?></p>
            </div>
        </div>

        <?php if (empty($test_history)): ?>
            <p class="cnm-parent-muted"><?php echo cnm_esc_t('No test results logged for this student yet.', $activeLang); ?></p>
        <?php else: ?>
            <div class="cnm-parent-table-wrap cnm-parent-table-wrap--cards-mobile">
                <table class="cnm-parent-table">
                    <thead>
                        <tr>
                            <th><?php echo cnm_esc_t('Date', $activeLang); ?></th>
                            <th><?php echo cnm_esc_t('Test Name', $activeLang); ?></th>
                            <th><?php echo cnm_esc_t('Syllabus Scope', $activeLang); ?></th>
                            <th><?php echo cnm_esc_t('Score', $activeLang); ?></th>
                            <th><?php echo cnm_esc_t('Data Source', $activeLang); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($test_history as $row): ?>
                            <tr>
                                <td><?php echo esc_html((string) $row->attemptDate); ?></td>
                                <td>
                                    <strong data-no-i18n="1"><?php echo esc_html((string) $row->testName); ?></strong>
                                    <span class="cnm-parent-muted cnm-u-block">Source: <?php echo esc_html((string) $row->testSource); ?></span>
                                </td>
                                <td>
                                    <?php if (!empty($row->subTopicName)): ?>
                                        Sub-topic: <strong><?php echo esc_html((string) $row->subTopicName); ?></strong>
                                    <?php elseif ($row->isManual && $row->testScope === 'full_syllabus'): ?>
                                        Full Syllabus (<?php echo esc_html((string) $row->subjectStream); ?>)
                                    <?php elseif ($row->isManual && $row->testScope === 'subject_test'): ?>
                                        Subject: <strong><?php echo esc_html((string) $row->subjectName); ?></strong>
                                    <?php else: ?>
                                        General Assessment
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?php echo esc_html((string) $row->scoreObtained); ?> / <?php echo esc_html((string) $row->maxScoreDisplay); ?></strong>
                                    <span class="cnm-parent-score-pct"><?php echo esc_html((string) round((float) $row->scorePercentage, 1)); ?>%</span>
                                </td>
                                <td>
                                    <?php if ($row->isManual): ?>
                                        <span class="cnm-parent-badge-warning"><?php echo cnm_esc_t('Manual Performance Log', $activeLang); ?></span>
                                    <?php else: ?>
                                        <span class="cnm-parent-badge-success"><?php echo cnm_esc_t('Verified Assessment', $activeLang); ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <div class="cnm-parent-mobile-cards" id="cnmParentTestMobileCards">
                    <?php foreach ($test_history as $row): ?>
                        <div class="cnm-parent-mobile-card">
                            <div class="cnm-parent-mobile-card-row">
                                <strong data-no-i18n="1"><?php echo esc_html((string) $row->testName); ?></strong>
                                <span class="cnm-parent-score-pct"><?php echo esc_html((string) round((float) $row->scorePercentage, 1)); ?>%</span>
                            </div>
                            <div class="cnm-parent-mobile-card-row">
                                <span class="cnm-parent-muted"><?php echo esc_html((string) $row->attemptDate); ?> · <?php echo esc_html((string) $row->scoreObtained); ?>/<?php echo esc_html((string) $row->maxScoreDisplay); ?></span>
                                <span class="<?php echo $row->isManual ? 'cnm-parent-badge-warning' : 'cnm-parent-badge-success'; ?>">
                                    <?php echo $row->isManual ? cnm_esc_t('Manual Log', $activeLang) : cnm_esc_t('Verified', $activeLang); ?>
                                </span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </section>
</div>

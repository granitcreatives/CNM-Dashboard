<?php
/**
 * Shared Partial: Per-Question Time Analytics & Speed vs Accuracy 4-Quadrant Breakdown.
 * Expects $speedAccuracy array produced by CbtExamEngineService::computeSpeedAccuracyAnalytics().
 */
if (!defined('ABSPATH')) {
    exit;
}

if (function_exists('cnm_enqueue_print_style')) {
    cnm_enqueue_print_style('css/cnm-design-tokens.css', 'cnm-design-tokens');
    cnm_enqueue_print_style('css/student-learning.css', 'cnm-student-learning');
}

$sa = is_array($speedAccuracy ?? null) ? $speedAccuracy : [];
$hasTiming = !empty($sa['has_timing_data']);
$quadrants = is_array($sa['quadrants'] ?? null) ? $sa['quadrants'] : [];
$questions = is_array($sa['questions'] ?? null) ? $sa['questions'] : [];
$avgSec    = (float) ($sa['avg_seconds_per_question'] ?? 0.0);
$targetSec = (int) ($sa['target_seconds_per_question'] ?? 90);
$timedCnt  = (int) ($sa['timed_questions_count'] ?? 0);
?>
<section class="cnm-learning-card cnm-speed-accuracy-card" id="cnmSpeedAccuracySection" aria-label="Per-Question Speed vs Accuracy Analytics">
    <div class="cnm-learning-card__head">
        <div>
            <h2 class="cnm-learning-card__title">Per-Question Speed &amp; Accuracy Breakdown</h2>
            <p class="cnm-learning-header__sub">
                Classified against <?php echo esc_html((string) $targetSec); ?>s target pace per question
                <?php if ($hasTiming) : ?>
                    &middot; <?php echo esc_html((string) $timedCnt); ?> timed questions (<?php echo esc_html((string) $avgSec); ?>s avg)
                <?php endif; ?>
            </p>
        </div>
    </div>

    <?php if (!$hasTiming) : ?>
        <div class="cnm-learning-empty" id="cnmSpeedAccuracyEmpty">
            <p><strong>No timed per-question responses recorded yet.</strong></p>
            <p>Submit a timed CBT exam or checkpoint to inspect Fast+Accurate, Fast+Silly Mistake, Slow+Accurate, and Slow+Wrong execution quadrants.</p>
        </div>
    <?php else : ?>
        <div class="cnm-speed-quad-grid">
            <div class="cnm-speed-quad-box cnm-speed-quad-box--fast-acc">
                <span class="cnm-learning-kpi__label">Fast + Accurate</span>
                <strong class="cnm-learning-kpi__value"><?php echo esc_html((string) ((int) ($quadrants['fast_accurate']['count'] ?? 0))); ?></strong>
                <span class="cnm-learning-kpi__meta"><?php echo esc_html((string) ($quadrants['fast_accurate']['pct'] ?? 0)); ?>% of timed</span>
            </div>
            <div class="cnm-speed-quad-box cnm-speed-quad-box--fast-silly">
                <span class="cnm-learning-kpi__label">Fast + Silly Mistake</span>
                <strong class="cnm-learning-kpi__value"><?php echo esc_html((string) ((int) ($quadrants['fast_silly_mistake']['count'] ?? 0))); ?></strong>
                <span class="cnm-learning-kpi__meta"><?php echo esc_html((string) ($quadrants['fast_silly_mistake']['pct'] ?? 0)); ?>% of timed</span>
            </div>
            <div class="cnm-speed-quad-box cnm-speed-quad-box--slow-acc">
                <span class="cnm-learning-kpi__label">Slow + Accurate</span>
                <strong class="cnm-learning-kpi__value"><?php echo esc_html((string) ((int) ($quadrants['slow_accurate']['count'] ?? 0))); ?></strong>
                <span class="cnm-learning-kpi__meta"><?php echo esc_html((string) ($quadrants['slow_accurate']['pct'] ?? 0)); ?>% of timed</span>
            </div>
            <div class="cnm-speed-quad-box cnm-speed-quad-box--slow-wrong">
                <span class="cnm-learning-kpi__label">Slow + Wrong</span>
                <strong class="cnm-learning-kpi__value"><?php echo esc_html((string) ((int) ($quadrants['slow_wrong']['count'] ?? 0))); ?></strong>
                <span class="cnm-learning-kpi__meta"><?php echo esc_html((string) ($quadrants['slow_wrong']['pct'] ?? 0)); ?>% of timed</span>
            </div>
        </div>

        <?php if (!empty($questions)) : ?>
            <div class="cnm-timing-table-wrap">
                <table class="cnm-timing-table">
                    <thead>
                        <tr>
                            <th>Question</th>
                            <th>Subject / Chapter</th>
                            <th>Time Spent</th>
                            <th>Outcome</th>
                            <th>Quadrant</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach (array_slice($questions, 0, 25) as $idx => $qRow) : ?>
                            <?php
                            $qNo = (int) ($qRow['question_no'] ?? 0);
                            $qLabel = $qNo > 0 ? ('Q' . $qNo) : ('#' . (int) ($qRow['question_id'] ?? ($idx + 1)));
                            ?>
                            <tr data-no-i18n="1">
                                <td><strong><?php echo esc_html($qLabel); ?></strong></td>
                                <td>
                                    <?php echo esc_html((string) ($qRow['subject'] ?? 'General')); ?>
                                    <?php if (!empty($qRow['chapter_key'])) : ?>
                                        &middot; <?php echo esc_html((string) $qRow['chapter_key']); ?>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo esc_html((string) ((int) ($qRow['time_spent_seconds'] ?? 0))); ?>s</td>
                                <td><?php echo !empty($qRow['is_correct']) ? 'Correct' : 'Incorrect'; ?></td>
                                <td><span class="cnm-flashcard-badge"><?php echo esc_html((string) ($qRow['quadrant_label'] ?? '')); ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>

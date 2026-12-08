<?php
/**
 * NTA CBT Examination Hub, Authentic 5-State Cockpit & Calibrated Scorecard Template
 *
 * @var string     $mode           'hub' | 'cockpit' | 'results'
 * @var array      $catalog
 * @var array|null $attempt
 * @var int        $studentId
 * @var bool       $is_parent_view
 */

if (!defined('ABSPATH')) {
    exit;
}

$mode          = (string) ($mode ?? 'hub');
$catalog       = is_array($catalog ?? null) ? $catalog : [];
$attempt       = is_array($attempt ?? null) ? $attempt : null;
$isParent      = !empty($is_parent_view);
$tests         = (array) ($catalog['tests'] ?? []);
$activeAttempt = $catalog['active_attempt'] ?? null;
$history       = (array) ($catalog['history'] ?? []);
$restBase      = esc_url_raw(rest_url('cnm-dashboard/v1/rise/cbt'));
$restNonce     = wp_create_nonce('wp_rest');
$cbtHubUrl     = site_url('/dashboard/rise/cbt');
$riseHomeUrl   = site_url('/dashboard/rise');
$jsonFlags     = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>

<div class="cnm-cbt-wrap" id="cnmCbtRoot"
     data-mode="<?php echo esc_attr($mode); ?>"
     data-rest-base="<?php echo esc_attr($restBase); ?>"
     data-rest-nonce="<?php echo esc_attr($restNonce); ?>"
     data-hub-url="<?php echo esc_attr($cbtHubUrl); ?>">

    <?php if ($mode === 'hub'): ?>
        <!-- ================================================================= -->
        <!-- MODE 1: NTA 3-HR CBT MOCK SERIES HUB                              -->
        <!-- ================================================================= -->
        <div class="cnm-cbt-header-bar">
            <div>
                <span class="cnm-cbt-pill">RISE · Official NTA CBT Simulator</span>
                <h1 class="cnm-cbt-title cnm-mt-2">NTA 3-Hr CBT Mock Series</h1>
                <p class="cnm-cbt-sub">Authentic 5-state NTA palette, Section B on-screen numeric keypad, JEE Advanced partial marking, and exam-calibrated percentile projections.</p>
            </div>
            <a href="<?php echo esc_url($riseHomeUrl); ?>" class="cnm-cbt-btn cnm-cbt-btn--ghost">&larr; Back to RISE Home</a>
        </div>

        <?php if ($activeAttempt && !$isParent): ?>
            <div class="cnm-cbt-card cnm-mb-4 cnm-bc-info cnm-u-flex cnm-u-flex-wrap cnm-u-items-center cnm-u-justify-between cnm-gap-3">
                <div>
                    <span class="cnm-cbt-pill">In-Progress CBT Attempt</span>
                    <div class="cnm-fw-extrabold cnm-fs-lg cnm-mt-2">You have an active CBT exam session running on the server clock.</div>
                </div>
                <a href="<?php echo esc_url(site_url('/dashboard/rise/cbt/attempt/' . rawurlencode((string) $activeAttempt['attempt_uid']))); ?>" class="cnm-cbt-btn cnm-cbt-btn--primary">
                    Resume Active CBT Test &rarr;
                </a>
            </div>
        <?php endif; ?>

        <div class="cnm-cbt-tabs" role="tablist" aria-label="Filter mock tests by exam stream">
            <button type="button" class="cnm-cbt-tab active" data-stream-filter="ALL">All Exams</button>
            <button type="button" class="cnm-cbt-tab" data-stream-filter="JEE_MAIN">JEE Main</button>
            <button type="button" class="cnm-cbt-tab" data-stream-filter="JEE_ADVANCED">JEE Advanced</button>
            <button type="button" class="cnm-cbt-tab" data-stream-filter="NEET">NEET UG</button>
        </div>

        <div class="cnm-cbt-grid" id="cnmCbtTestGrid">
            <?php foreach ($tests as $t): ?>
                <?php
                $stream = (string) ($t['exam_stream'] ?? 'JEE_MAIN');
                $pillCls = $stream === 'JEE_ADVANCED' ? 'cnm-cbt-pill cnm-cbt-pill--adv' : ($stream === 'NEET' ? 'cnm-cbt-pill cnm-cbt-pill--neet' : 'cnm-cbt-pill');
                $subjectsLabel = implode(' · ', (array) ($t['subject_order'] ?? []));
                ?>
                <article class="cnm-cbt-test-card" data-stream="<?php echo esc_attr($stream); ?>">
                    <div>
                        <span class="<?php echo esc_attr($pillCls); ?>"><?php echo esc_html(str_replace('_', ' ', $stream)); ?></span>
                        <h2 class="cnm-mt-2 cnm-mb-2 cnm-fs-xl cnm-fw-extrabold"><?php echo esc_html((string) $t['title']); ?></h2>
                        <div class="cnm-cbt-meta-row">
                            <span>⏱ <?php echo (int) $t['duration_minutes']; ?> mins</span>
                            <span>•</span>
                            <span><?php echo (int) $t['total_questions']; ?> Qs</span>
                            <span>•</span>
                            <span>Max <?php echo (int) round((float) $t['max_marks']); ?> Marks</span>
                        </div>
                        <div class="cnm-cbt-sub cnm-u-mt-2"><?php echo esc_html($subjectsLabel); ?></div>
                    </div>
                    <div>
                        <?php if (!$isParent): ?>
                            <button type="button"
                                    class="cnm-cbt-btn cnm-cbt-btn--primary cnm-cbt-start-btn cnm-u-w-full"
                                    data-test-id="<?php echo (int) $t['id']; ?>"
                                   >
                                Launch NTA CBT Cockpit &rarr;
                            </button>
                        <?php else: ?>
                            <span class="cnm-cbt-sub">Parent Observer Mode (Read-Only)</span>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <?php if (!empty($history)): ?>
            <div class="cnm-cbt-card cnm-u-mt-6">
                <h2 class="cnm-cbt-title cnm-fs-lg">Recent CBT Attempts</h2>
                <div class="cnm-overflow-x-auto">
                    <table class="cnm-cbt-table">
                        <thead>
                            <tr>
                                <th>Mock Test</th>
                                <th>Status</th>
                                <th>Score</th>
                                <th>Accuracy</th>
                                <th>Calibrated Percentile</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($history as $h): ?>
                                <tr>
                                    <td><?php echo esc_html((string) ($h['test_title'] ?? ('CBT #' . (int) $h['test_id']))); ?></td>
                                    <td><?php echo esc_html(ucfirst((string) $h['status'])); ?></td>
                                    <td data-no-i18n="1"><?php echo esc_html(sprintf('%.2f / %.0f', (float) $h['total_marks'], (float) $h['max_marks'])); ?></td>
                                    <td data-no-i18n="1"><?php echo esc_html(sprintf('%.1f%%', (float) $h['accuracy_pct'])); ?></td>
                                    <td data-no-i18n="1">
                                        <?php echo $h['estimated_percentile'] !== null ? esc_html(sprintf('%.2f %%ile', (float) $h['estimated_percentile'])) : '—'; ?>
                                    </td>
                                    <td>
                                        <a href="<?php echo esc_url(site_url('/dashboard/rise/cbt/attempt/' . rawurlencode((string) $h['attempt_uid']))); ?>" class="cnm-cbt-btn cnm-cbt-btn--ghost cnm-min-h-touch cnm-px-3 cnm-fs-md">
                                            <?php echo $h['status'] === 'submitted' ? 'View Scorecard' : 'Resume'; ?>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

    <?php elseif ($mode === 'cockpit' && $attempt !== null): ?>
        <!-- ================================================================= -->
        <!-- MODE 2: AUTHENTIC NTA CBT EXAMINATION COCKPIT                     -->
        <!-- ================================================================= -->
        <header class="cnm-cbt-header-bar">
            <div>
                <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap">
                    <a href="<?php echo esc_url($cbtHubUrl); ?>" class="cnm-cbt-btn cnm-cbt-btn--ghost cnm-min-h-touch cnm-px-3">&larr; Hub</a>
                    <span class="cnm-cbt-pill"><?php echo esc_html(str_replace('_', ' ', (string) $attempt['exam_stream'])); ?></span>
                </div>
                <h1 class="cnm-cbt-title cnm-mt-2"><?php echo esc_html((string) $attempt['title']); ?></h1>
            </div>

            <div class="cnm-u-flex cnm-u-items-center cnm-gap-2 cnm-u-flex-wrap">
                <button type="button" id="cnmCbtLangBtn" class="cnm-cbt-btn cnm-cbt-btn--ghost cnm-u-minh-44">
                    Paper: EN / हिं
                </button>
                <div class="cnm-cbt-clock" id="cnmCbtClockBox" aria-live="polite">
                    <span class="cnm-cbt-clock-lbl">Server Timer</span>
                    <span class="cnm-cbt-clock-val" id="cnmCbtClock" data-no-i18n="1">--:--:--</span>
                </div>
                <button type="button" id="cnmCbtSubmitBtn" class="cnm-cbt-btn cnm-cbt-btn--success">
                    Submit CBT Test
                </button>
            </div>
        </header>

        <!-- Subject Navigation Tabs -->
        <div class="cnm-cbt-tabs" id="cnmCbtSubjectTabs" role="tablist" aria-label="Exam Subject Sections"></div>

        <div class="cnm-cbt-cockpit-grid">
            <!-- Left: Active Question Stage -->
            <main class="cnm-cbt-card" id="cnmCbtStage">
                <div class="cnm-cbt-q-meta">
                    <strong id="cnmCbtQHeader">Question 1</strong>
                    <div class="cnm-u-flex cnm-u-gap-2 cnm-u-flex-wrap cnm-u-items-center">
                        <span class="cnm-cbt-pill" id="cnmCbtSectionBadge">Section A</span>
                        <span class="cnm-cbt-pill" id="cnmCbtMarksBadge">+4 / -1</span>
                        <span class="cnm-cbt-sub" id="cnmCbtSaveState" role="status">Synced</span>
                    </div>
                </div>

                <div class="cnm-cbt-stem" id="cnmCbtQStem" data-no-i18n="1"></div>
                <div id="cnmCbtInputHost" data-no-i18n="1"></div>

                <div class="cnm-cbt-actions">
                    <div class="cnm-u-flex cnm-u-gap-2 cnm-u-flex-wrap">
                        <button type="button" id="cnmCbtPrevBtn" class="cnm-cbt-btn cnm-cbt-btn--ghost">&larr; Previous</button>
                        <button type="button" id="cnmCbtClearBtn" class="cnm-cbt-btn cnm-cbt-btn--ghost">Clear Response</button>
                    </div>
                    <div class="cnm-u-flex cnm-u-gap-2 cnm-u-flex-wrap">
                        <button type="button" id="cnmCbtMarkNextBtn" class="cnm-cbt-btn cnm-cbt-btn--purple">Mark for Review &amp; Next</button>
                        <button type="button" id="cnmCbtSaveNextBtn" class="cnm-cbt-btn cnm-cbt-btn--primary">Save &amp; Next &rarr;</button>
                    </div>
                </div>
            </main>

            <!-- Right: Authentic 5-State NTA Question Palette -->
            <div role="complementary" aria-label="Question Palette" class="cnm-cbt-card">
                <h2 class="cnm-cbt-title cnm-fs-lg cnm-u-mb-3">NTA Question Palette</h2>
                <div class="cnm-nta-legend">
                    <div class="cnm-nta-leg-item">
                        <span class="cnm-nta-dot cnm-nta-state-not_visited" id="cnmCntNotVisited">0</span>
                        <span>Not Visited</span>
                    </div>
                    <div class="cnm-nta-leg-item">
                        <span class="cnm-nta-dot cnm-nta-state-not_answered" id="cnmCntNotAnswered">0</span>
                        <span>Not Answered</span>
                    </div>
                    <div class="cnm-nta-leg-item">
                        <span class="cnm-nta-dot cnm-nta-state-answered" id="cnmCntAnswered">0</span>
                        <span>Answered</span>
                    </div>
                    <div class="cnm-nta-leg-item">
                        <span class="cnm-nta-dot cnm-nta-state-marked_review" id="cnmCntMarked">0</span>
                        <span>Marked for Review</span>
                    </div>
                    <div class="cnm-nta-leg-item cnm-nta-leg-item--full">
                        <span class="cnm-nta-dot cnm-nta-state-answered_and_marked" id="cnmCntAnsMarked">0</span>
                        <span>Answered &amp; Marked for Review <em>(Evaluated per NTA rules)</em></span>
                    </div>
                </div>

                <div class="cnm-nta-grid" id="cnmCbtPaletteGrid" role="navigation" aria-label="Questions grid"></div>
            </div>
        </div>

        <script id="cnmCbtBootstrapData" type="application/json"><?php echo wp_json_encode($attempt, $jsonFlags); ?></script>

    <?php elseif ($mode === 'results' && $attempt !== null): ?>
        <!-- ================================================================= -->
        <!-- MODE 3: GRADED CBT SCORECARD & CALIBRATED PERCENTILE              -->
        <!-- ================================================================= -->
        <?php
        $bd          = (array) ($attempt['subject_breakdown'] ?? []);
        $subjectsBd  = (array) ($bd['subjects'] ?? []);
        $summaryBd   = (array) ($bd['summary'] ?? []);
        $pctInfo     = (array) ($bd['percentile'] ?? []);
        $estPct      = (float) ($attempt['estimated_percentile'] ?? ($pctInfo['estimated_percentile'] ?? 0.0));
        $airBand     = (string) ($pctInfo['estimated_air_band'] ?? 'Calibrating');
        $tierLabel   = (string) ($pctInfo['tier_label'] ?? '');
        ?>
        <div class="cnm-cbt-header-bar">
            <div>
                <span class="cnm-cbt-pill">CBT Attempt Sealed &amp; Graded</span>
                <h1 class="cnm-cbt-title cnm-mt-2"><?php echo esc_html((string) $attempt['title']); ?></h1>
                <p class="cnm-cbt-sub"><?php echo esc_html($tierLabel); ?> <?php echo !empty($pctInfo['cohort_blended']) ? ('· Blended with ' . (int) $pctInfo['cohort_size'] . ' CNM cohort attempts') : '· Empirical NTA Distribution Curve'; ?></p>
            </div>
            <div class="cnm-u-flex cnm-gap-2 cnm-u-flex-wrap">
                <a href="<?php echo esc_url($cbtHubUrl); ?>" class="cnm-cbt-btn cnm-cbt-btn--primary">&larr; All CBT Mocks</a>
                <a href="<?php echo esc_url($riseHomeUrl); ?>" class="cnm-cbt-btn cnm-cbt-btn--ghost">RISE Home</a>
            </div>
        </div>

        <div class="cnm-cbt-score-grid">
            <div class="cnm-cbt-kpi">
                <div class="cnm-cbt-kpi-lbl">Total Marks</div>
                <div class="cnm-cbt-kpi-val" data-no-i18n="1"><?php echo esc_html(sprintf('%.2f / %.0f', (float) $attempt['total_marks'], (float) $attempt['max_marks'])); ?></div>
            </div>
            <div class="cnm-cbt-kpi">
                <div class="cnm-cbt-kpi-lbl">Calibrated Percentile</div>
                <div class="cnm-cbt-kpi-val cnm-u-text-info" data-no-i18n="1"><?php echo esc_html(sprintf('%.2f %%ile', $estPct)); ?></div>
                <div class="cnm-cbt-sub"><?php echo esc_html($airBand); ?></div>
            </div>
            <div class="cnm-cbt-kpi">
                <div class="cnm-cbt-kpi-lbl">Accuracy Rate</div>
                <div class="cnm-cbt-kpi-val cnm-u-color-emerald" data-no-i18n="1"><?php echo esc_html(sprintf('%.1f%%', (float) $attempt['accuracy_pct'])); ?></div>
                <div class="cnm-cbt-sub"><?php echo (int) ($summaryBd['correct'] ?? 0); ?> Correct · <?php echo (int) ($summaryBd['incorrect'] ?? 0); ?> Incorrect</div>
            </div>
            <div class="cnm-cbt-kpi">
                <div class="cnm-cbt-kpi-lbl">Attempted</div>
                <div class="cnm-cbt-kpi-val" data-no-i18n="1"><?php echo (int) ($summaryBd['attempted'] ?? 0); ?> / <?php echo (int) ($summaryBd['total_questions'] ?? count((array) $attempt['questions'])); ?></div>
                <div class="cnm-cbt-sub"><?php echo (int) ($summaryBd['unattempted'] ?? 0); ?> Unattempted</div>
            </div>
        </div>

        <?php if (!empty($subjectsBd)): ?>
            <div class="cnm-cbt-card cnm-mb-4">
                <h2 class="cnm-cbt-title cnm-fs-lg">Subject-Wise Performance Breakdown</h2>
                <div class="cnm-overflow-x-auto">
                    <table class="cnm-cbt-table">
                        <thead>
                            <tr>
                                <th>Subject</th>
                                <th>Marks</th>
                                <th>Correct</th>
                                <th>Incorrect</th>
                                <th>Unattempted</th>
                                <th>Accuracy</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($subjectsBd as $sb): ?>
                                <tr>
                                    <td><strong><?php echo esc_html((string) $sb['subject']); ?></strong></td>
                                    <td data-no-i18n="1"><?php echo esc_html(sprintf('%.2f / %.0f', (float) $sb['marks'], (float) $sb['max_marks'])); ?></td>
                                    <td class="cnm-u-color-emerald"><?php echo (int) $sb['correct']; ?><?php echo !empty($sb['partial']) ? (' (+' . (int) $sb['partial'] . ' partial)') : ''; ?></td>
                                    <td class="cnm-text-rose"><?php echo (int) $sb['incorrect']; ?></td>
                                    <td><?php echo (int) $sb['unattempted']; ?></td>
                                    <td data-no-i18n="1"><?php echo esc_html(sprintf('%.1f%%', (float) $sb['accuracy_pct'])); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

        <?php
        $speedAccuracy = is_array($attempt['speed_accuracy'] ?? null) ? $attempt['speed_accuracy'] : [];
        $speedPanelFile = __DIR__ . '/partials/speed-accuracy-panel.php';
        if (file_exists($speedPanelFile)) {
            include $speedPanelFile;
        }
        ?>

        <?php if (!empty($attempt['questions'])): ?>
            <div class="cnm-cbt-card" id="cnmCbtReviewList">
                <h2 class="cnm-cbt-title cnm-fs-lg cnm-mb-3">Question-by-Question Solutions &amp; Audit</h2>
                <?php foreach ($attempt['questions'] as $q): ?>
                    <?php
                    $mAward = (float) ($q['marks_awarded'] ?? 0.0);
                    $badgeColor = $mAward > 0 ? '#10B981' : ($mAward < 0 ? '#F43F5E' : '#94A3B8');
                    $ca = $q['correct_answer'] ?? [];
                    $caText = isset($ca['option']) ? (string) $ca['option']
                        : (isset($ca['options']) ? implode(', ', (array) $ca['options'])
                        : (isset($ca['value']) ? (string) $ca['value'] : '—'));
                    ?>
                    <article data-no-i18n="1" class="cnm-py-3 cnm-border-b-subtle">
                        <div class="cnm-u-flex cnm-u-justify-between cnm-gap-2 cnm-u-flex-wrap cnm-u-mb-2">
                            <strong>Q<?php echo (int) $q['question_order']; ?> · <?php echo esc_html((string) $q['subject']); ?> · <?php echo esc_html((string) $q['chapter_key']); ?> · <?php echo (int) ($q['time_spent_seconds'] ?? 0); ?>s</strong>
                            <span style="font-weight: 800; color: <?php echo esc_attr($badgeColor); ?>;">
                                <?php echo esc_html(($mAward > 0 ? '+' : '') . sprintf('%.2f', $mAward) . ' Marks'); ?>
                            </span>
                        </div>
                        <div class="cnm-cbt-stem cnm-fs-body cnm-u-mb-2"><?php echo esc_html((string) $q['stem_en']); ?></div>
                        <div class="cnm-cbt-sub">
                            <strong>Correct Answer:</strong> <?php echo esc_html($caText); ?>
                            <?php if (!empty($q['solution_en'])): ?>
                                <div class="cnm-mt-2"><?php echo esc_html((string) $q['solution_en']); ?></div>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php
if (function_exists('cnm_enqueue_print_style')) {
    cnm_enqueue_print_style('css/rise-widgets.css', 'cnm-rise-widgets');
}
if (function_exists('cnm_enqueue_print_script')) {
    cnm_enqueue_print_script('js/rise-widgets.js', 'cnm-rise-widgets');
}
?>

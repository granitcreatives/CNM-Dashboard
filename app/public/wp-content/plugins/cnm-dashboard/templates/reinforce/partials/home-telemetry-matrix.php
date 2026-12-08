<?php
if (!defined('ABSPATH')) {
    exit;
}
?>
        <!-- Progressive Disclosure Drawer 1: Telemetry, Speed-Lab & Battle Matrix -->
        <div class="cnm-progressive-drawer" id="cnmReinforceTelemetryDrawer" data-drawer-id="cnmReinforceTelemetryDrawer">
            <button type="button" class="cnm-progressive-drawer__toggle" aria-expanded="false" data-drawer-target="cnmReinforceTelemetryDrawer">
                <span class="cnm-progressive-drawer__toggle-label">⚡ Speed-Lab Telemetry, Error DNA &amp; 3-Subject Readiness Matrix</span>
                <span class="cnm-progressive-drawer__toggle-icon" aria-hidden="true">▾</span>
            </button>
            <div class="cnm-progressive-drawer__body">

                <!-- Quick Program Jump Navigation -->
                <div class="cnm-reinforce-quick-nav cnm-u-flex cnm-gap-2 cnm-u-mb-5 cnm-u-flex-wrap">
                    <a href="<?php echo esc_url(site_url('/dashboard/reinforce/map')); ?>" class="cnm-btn cnm-btn-secondary cnm-btn-sm cnm-u-iflex cnm-u-items-center cnm-gap-2">
                        🗺️ Topic &amp; Practice Map
                    </a>
                    <a href="<?php echo esc_url($drillsUrl); ?>" class="cnm-btn cnm-btn-secondary cnm-btn-sm cnm-u-iflex cnm-u-items-center cnm-gap-2">
                        ⚡ Timed Sectional Drills
                    </a>
                    <a href="<?php echo esc_url($resourcesUrl); ?>" class="cnm-btn cnm-btn-secondary cnm-btn-sm cnm-u-iflex cnm-u-items-center cnm-gap-2">
                        📖 Cheat-Sheet &amp; Formula Vault
                    </a>
                    <a href="<?php echo esc_url(site_url('/dashboard/reinforce/doubts') . $buildScopeQuery()); ?>" class="cnm-btn cnm-btn-secondary cnm-btn-sm cnm-u-iflex cnm-u-items-center cnm-gap-2">
                        💬 Execution Doubts
                    </a>
                    <a href="<?php echo esc_url($recoverUrl); ?>" class="cnm-btn cnm-btn-secondary cnm-btn-sm cnm-u-iflex cnm-u-items-center cnm-gap-2">
                        🎯 Mistake Redemption Arena
                    </a>
                </div>

        <?php if (is_array($pulseSnapshot)): ?>
            <?php
            $sv = $pulseSnapshot['solving_velocity'] ?? [];
            $dna = $pulseSnapshot['error_dna'] ?? [];
            $dnaItems = is_array($dna['items'] ?? null) ? $dna['items'] : [];
            $chapters = is_array($pulseSnapshot['chapter_mastery'] ?? null) ? $pulseSnapshot['chapter_mastery'] : [];
            $weakLink = $pulseSnapshot['weakest_link'] ?? null;
            $xpBoost = $pulseSnapshot['xp_boost'] ?? [];
            $unlockMarks = (int) ($pulseSnapshot['unlockable_marks'] ?? 0);
            $benchSec = (int) ($sv['benchmark_seconds'] ?? 90);
            $avgSec = $sv['avg_seconds_per_q'] ?? null;
            $hasTiming = !empty($sv['has_timing_data']) && $avgSec !== null;
            $velAccuracy = (float) ($sv['accuracy_pct'] ?? ($stats['accuracy_percentage'] ?? 0.0));
            $velPctBar = $hasTiming ? min(100, max(12, (int) round(($benchSec / max(1, (int) $avgSec)) * 75))) : 0;
            $paceStatus = (string) ($sv['pace_status'] ?? 'calibrating');
            $comboStreak = (int) ($sv['active_combo_streak'] ?? 0);
            $blitzTarget = $weakLink ?: ($pulseSnapshot['smart_next_move'] ?? null);
            $scopeSuffix = $buildScopeQuery();
            $scopeTrimmed = ltrim($scopeSuffix, '?');
            $blitzUrl = '';
            if (is_array($blitzTarget) && !empty($blitzTarget['url'])) {
                $rawUrl = (string) $blitzTarget['url'];
                if ($scopeTrimmed !== '') {
                    $blitzUrl = $rawUrl . (strpos($rawUrl, '?') === false ? '?' : '&') . $scopeTrimmed;
                } else {
                    $blitzUrl = $rawUrl;
                }
            }
            ?>

            <!-- 3. Futuristic Speed-Lab Intelligence Deck -->
            <section class="cnm-speed-lab-deck" id="cnmSpeedLabDeck" aria-label="REINFORCE Speed-Lab Telemetry">
                <div class="cnm-speed-lab-top">
                    <div class="cnm-speed-lab-title-group">
                        <span class="cnm-sl-badge">⚡ PRACTICE SPEED &amp; ACCURACY</span>
                        <h2 class="cnm-sl-heading">Velocity, Error DNA &amp; Weakest-Link Radar</h2>
                    </div>
                    <div class="cnm-sl-hud-pills">
                        <span class="cnm-sl-pill cnm-sl-pill-combo" id="cnmHomeComboPill">
                            🔥 <strong><?php echo (int) $comboStreak; ?>x</strong> Combo
                        </span>
                        <a href="<?php echo esc_url($recoverUrl); ?>" class="cnm-sl-pill cnm-sl-pill-marks" id="cnmHomeRecoverPill">
                            💎 +<?php echo (int) $unlockMarks; ?> Marks Recoverable
                        </a>
                        <span class="cnm-sl-pill cnm-sl-pill-xp">
                            ⚡ LVL <?php echo (int) ($xpBoost['current_level'] ?? 1); ?> · <?php echo esc_html((string) ($xpBoost['multiplier_label'] ?? '1.0x')); ?>
                        </span>
                    </div>
                </div>

                <!-- 1. Speed-vs-Accuracy Telemetry Bar -->
                <div class="cnm-sl-telemetry-bar" id="cnmSpeedAccuracyBar">
                    <div class="cnm-sl-metric-block">
                        <div class="cnm-sl-metric-head">
                            <span class="cnm-sl-metric-label">Solving Velocity</span>
                            <span class="cnm-sl-status-chip cnm-sl-pace-<?php echo esc_attr($paceStatus); ?>">
                                <?php echo esc_html((string) ($sv['pace_label'] ?? 'Calibrating Pace')); ?>
                            </span>
                        </div>
                        <div class="cnm-sl-metric-val-row">
                            <strong><?php echo $hasTiming ? esc_html((string) $avgSec . 's / Q') : 'Calibrating'; ?></strong>
                            <span class="cnm-sl-target-note">Target ≤ <?php echo (int) $benchSec; ?>s / Q</span>
                        </div>
                        <div class="cnm-sl-track" aria-hidden="true">
                            <div class="cnm-sl-fill cnm-sl-fill-speed cnm-sl-pace-<?php echo esc_attr($paceStatus); ?>" style="width: <?php echo (int) $velPctBar; ?>%;"></div>
                        </div>
                    </div>

                    <div class="cnm-sl-metric-block">
                        <div class="cnm-sl-metric-head">
                            <span class="cnm-sl-metric-label">Independent Accuracy</span>
                            <span class="cnm-sl-target-note">
                                <?php echo (int) ($sv['questions_correct'] ?? 0); ?> / <?php echo (int) ($sv['questions_solved'] ?? 0); ?> Qs
                            </span>
                        </div>
                        <div class="cnm-sl-metric-val-row">
                            <strong><?php echo esc_html(number_format($velAccuracy, 1)); ?>%</strong>
                            <span class="cnm-sl-target-note"><?php echo !empty($sv['has_accuracy_data']) ? 'First-attempt verified' : 'Solve 1 set to calibrate'; ?></span>
                        </div>
                        <div class="cnm-sl-track" aria-hidden="true">
                            <div class="cnm-sl-fill cnm-sl-fill-acc" style="width: <?php echo min(100, max(0, (int) round($velAccuracy))); ?>%;"></div>
                        </div>
                    </div>
                </div>

                <!-- 2. Error DNA Breakdown Pills -->
                <div class="cnm-sl-dna-panel" id="cnmErrorDnaPills">
                    <div class="cnm-sl-panel-head">
                        <span class="cnm-sl-metric-label">Error DNA Breakdown</span>
                        <span class="cnm-sl-target-note">
                            <?php if (!empty($dna['dominant_label']) && (int) ($dna['total'] ?? 0) > 0): ?>
                                Dominant Leak: <strong><?php echo esc_html((string) $dna['dominant_label']); ?></strong> (<?php echo (int) ($dna['total'] ?? 0); ?> logged)
                            <?php else: ?>
                                Tap Error DNA pills on practice feedback to calibrate your mistake profile
                            <?php endif; ?>
                        </span>
                    </div>
                    <div class="cnm-sl-dna-grid">
                        <?php foreach ($dnaItems as $dItem): ?>
                            <?php $isDom = !empty($dna['dominant']) && $dna['dominant'] === ($dItem['key'] ?? ''); ?>
                            <div class="cnm-sl-dna-pill cnm-dna-tone-<?php echo esc_attr((string) ($dItem['tone'] ?? 'purple')); ?> <?php echo $isDom ? 'is-dominant' : ''; ?>"
                                 data-dna-key="<?php echo esc_attr((string) ($dItem['key'] ?? '')); ?>">
                                <div class="cnm-sl-dna-pill-top">
                                    <span class="cnm-sl-dna-name"><?php echo esc_html((string) ($dItem['icon'] ?? '') . ' ' . (string) ($dItem['label'] ?? '')); ?></span>
                                    <span class="cnm-sl-dna-count"><?php echo (int) ($dItem['count'] ?? 0); ?></span>
                                </div>
                                <div class="cnm-sl-dna-mini-bar" aria-hidden="true">
                                    <span style="width: <?php echo min(100, max(0, (int) round((float) ($dItem['pct'] ?? 0)))); ?>%;"></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- 3. Chapter Mastery Heatmap + 1-Click Weakest-Link Blitz -->
                <div class="cnm-sl-split-grid">
                    <div class="cnm-sl-heatmap-panel" id="cnmChapterMasteryHeatmap">
                        <div class="cnm-sl-panel-head">
                            <span class="cnm-sl-metric-label">Chapter Mastery Heatmap</span>
                            <span class="cnm-sl-legend-row">
                                <span class="cnm-hm-dot cnm-hm-mastered"></span>≥75%
                                <span class="cnm-hm-dot cnm-hm-building"></span>45–74%
                                <span class="cnm-hm-dot cnm-hm-weak"></span>&lt;45%
                                <span class="cnm-hm-dot cnm-hm-untested"></span>New
                            </span>
                        </div>
                        <?php if (empty($chapters)): ?>
                            <p class="cnm-sl-empty-note">Chapter heatmap populates as REINFORCE practice modules become active.</p>
                        <?php else: ?>
                            <div class="cnm-sl-chapter-grid">
                                <?php foreach (array_slice($chapters, 0, 12) as $chNode): ?>
                                    <?php
                                    $chStatus = (string) ($chNode['status'] ?? 'untested');
                                    $chAcc = $chNode['accuracy_pct'];
                                    $chHref = (string) ($chNode['url'] ?? '') . $buildScopeQuery();
                                    $chAria = sprintf(
                                        '%s (%s): %s',
                                        (string) ($chNode['title'] ?? ''),
                                        (string) ($chNode['subject_name'] ?? ''),
                                        $chAcc !== null ? ($chAcc . '% mastery') : ucwords(str_replace('_', ' ', $chStatus))
                                    );
                                    ?>
                                    <?php if ($isParentView): ?>
                                        <button type="button"
                                                class="cnm-sl-chapter-tile cnm-hm-<?php echo esc_attr($chStatus); ?>"
                                                data-ch-title="<?php echo esc_attr((string) ($chNode['title'] ?? '')); ?>"
                                                data-ch-meta="<?php echo esc_attr($chAria); ?>"
                                                aria-label="<?php echo esc_attr($chAria); ?>">
                                            <span class="cnm-sl-ch-subj"><?php echo esc_html((string) ($chNode['subject_name'] ?? '')); ?></span>
                                            <span class="cnm-sl-ch-name"><?php echo esc_html((string) ($chNode['chapter_name'] ?? $chNode['title'] ?? '')); ?></span>
                                            <span class="cnm-sl-ch-score"><?php echo $chAcc !== null ? esc_html((string) $chAcc . '%') : esc_html(ucwords(str_replace('_', ' ', $chStatus))); ?></span>
                                        </button>
                                    <?php else: ?>
                                        <a href="<?php echo esc_url($chHref); ?>"
                                           class="cnm-sl-chapter-tile cnm-hm-<?php echo esc_attr($chStatus); ?>"
                                           data-ch-title="<?php echo esc_attr((string) ($chNode['title'] ?? '')); ?>"
                                           data-ch-meta="<?php echo esc_attr($chAria); ?>"
                                           aria-label="<?php echo esc_attr($chAria); ?>">
                                            <span class="cnm-sl-ch-subj"><?php echo esc_html((string) ($chNode['subject_name'] ?? '')); ?></span>
                                            <span class="cnm-sl-ch-name"><?php echo esc_html((string) ($chNode['chapter_name'] ?? $chNode['title'] ?? '')); ?></span>
                                            <span class="cnm-sl-ch-score"><?php echo $chAcc !== null ? esc_html((string) $chAcc . '%') : esc_html(ucwords(str_replace('_', ' ', $chStatus))); ?></span>
                                        </a>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                            <div class="cnm-sl-heatmap-focus" id="cnmHomeHeatmapFocus">Hover or tap any chapter tile to inspect mastery &amp; jump directly into practice.</div>
                        <?php endif; ?>
                    </div>

                    <div class="cnm-sl-blitz-card" id="cnmWeakestLinkBlitz">
                        <span class="cnm-sl-blitz-eyebrow">🎯 1-CLICK WEAKEST-LINK BLITZ</span>
                        <h3 class="cnm-sl-blitz-title">
                            <?php echo esc_html((string) ($blitzTarget['title'] ?? 'Target Weakest Chapter')); ?>
                        </h3>
                        <p class="cnm-sl-blitz-reason">
                            <?php echo esc_html((string) ($blitzTarget['reason'] ?? 'Eliminate your highest-leak topic with focused timed practice.')); ?>
                        </p>
                        <div class="cnm-sl-blitz-actions">
                            <?php if ($isParentView): ?>
                                <span class="cnm-badge-observer">Observer Mode (Read-Only)</span>
                            <?php else: ?>
                                <?php if ($blitzUrl !== ''): ?>
                                    <a href="<?php echo esc_url($blitzUrl); ?>" class="cnm-btn cnm-btn-primary" id="cnmBtnWeakestBlitz">
                                        ⚡ Launch Weakest-Link Blitz →
                                    </a>
                                <?php endif; ?>
                                <a href="<?php echo esc_url($drillsUrl); ?>" class="cnm-btn cnm-btn-outline" id="cnmBtnOpenSpeedDrills">
                                    ⏱️ Timed Speed Drills
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <?php
        // 3-Subject Battle-Readiness Comparison Matrix
        $battleNormalizeSubject = static function (?string $raw): string {
            $val = strtolower(trim((string) $raw));
            if ($val === '') {
                return '';
            }
            if (strpos($val, 'phys') !== false) {
                return 'physics';
            }
            if (strpos($val, 'chem') !== false) {
                return 'chemistry';
            }
            if (strpos($val, 'bio') !== false || strpos($val, 'botan') !== false || strpos($val, 'zoolog') !== false) {
                return 'biology';
            }
            if (strpos($val, 'math') !== false) {
                return 'mathematics';
            }
            return '';
        };

        $battleExamRaw = strtoupper(trim((string) ($student['target_exam'] ?? ($pulseSnapshot['dream_target']['exam_stream'] ?? 'JEE'))));
        $battleIsNeet = stripos($battleExamRaw, 'NEET') !== false;
        $battleLessonSubject = [];
        $battleSetsCount = ['physics' => 0, 'chemistry' => 0, 'mathematics' => 0, 'biology' => 0];
        foreach ($publishedSets as $bSet) {
            $bLid = (int) ($bSet['lesson_id'] ?? 0);
            $bSk = $battleNormalizeSubject((string) ($bSet['subject_key'] ?? '') ?: (string) ($bSet['subject_name'] ?? ''));
            if ($bSk === '') {
                $bSk = $battleNormalizeSubject((string) ($bSet['course_title'] ?? ''));
            }
            if ($bSk !== '') {
                if ($bLid > 0) {
                    $battleLessonSubject[$bLid] = $bSk;
                }
                if (isset($battleSetsCount[$bSk])) {
                    $battleSetsCount[$bSk]++;
                }
            }
        }

        if (!$battleIsNeet && $battleSetsCount['biology'] > 0 && $battleSetsCount['mathematics'] === 0) {
            $battleIsNeet = true;
        }
        $battleThirdKey = $battleIsNeet ? 'biology' : 'mathematics';
        $battleThirdLabel = $battleIsNeet ? 'Biology' : 'Mathematics';
        $battleThirdIcon = $battleIsNeet ? '🧬' : '📐';
        $battleBenchSec = $battleIsNeet ? 48 : 90;

        $battleMatrix = [
            'physics' => [
                'key' => 'physics',
                'name' => 'Physics',
                'icon' => '⚛️',
                'attempts' => 0,
                'correct' => 0,
                'answered' => 0,
                'timed_sec' => 0,
                'timed_q' => 0,
                'due_reassessments' => 0,
                'sets_available' => $battleSetsCount['physics'],
            ],
            'chemistry' => [
                'key' => 'chemistry',
                'name' => 'Chemistry',
                'icon' => '🧪',
                'attempts' => 0,
                'correct' => 0,
                'answered' => 0,
                'timed_sec' => 0,
                'timed_q' => 0,
                'due_reassessments' => 0,
                'sets_available' => $battleSetsCount['chemistry'],
            ],
            $battleThirdKey => [
                'key' => $battleThirdKey,
                'name' => $battleThirdLabel,
                'icon' => $battleThirdIcon,
                'attempts' => 0,
                'correct' => 0,
                'answered' => 0,
                'timed_sec' => 0,
                'timed_q' => 0,
                'due_reassessments' => 0,
                'sets_available' => $battleSetsCount[$battleThirdKey],
            ],
        ];

        // Hydrate Subject Battleground Matrix purely from precomputed controller/service view-model data (zero SQL in template)
        $bgPayload = is_array($battleground ?? null)
            ? $battleground
            : (is_array($data['battleground'] ?? null) ? $data['battleground'] : []);
        $bgSubjects = is_array($bgPayload['subjects'] ?? null) ? $bgPayload['subjects'] : [];
        foreach ($bgSubjects as $bgSubj) {
            $sk = $battleNormalizeSubject((string) ($bgSubj['subject_key'] ?? $bgSubj['subject_name'] ?? ''));
            if ($sk === '' || !isset($battleMatrix[$sk])) {
                continue;
            }
            $setsList = is_array($bgSubj['sets'] ?? null) ? $bgSubj['sets'] : [];
            $battleMatrix[$sk]['sets_available'] = max($battleMatrix[$sk]['sets_available'], count($setsList));
            foreach ($setsList as $setRow) {
                $att = is_array($setRow['attempt'] ?? null) ? $setRow['attempt'] : null;
                if ($att && (($att['status'] ?? '') === 'completed')) {
                    $qCorrect = max(0, (int) ($att['score'] ?? $att['correct_count'] ?? 0));
                    $qTotal = max($qCorrect, (int) ($att['total_questions'] ?? $setRow['total_questions'] ?? 0));
                    $battleMatrix[$sk]['attempts']++;
                    $battleMatrix[$sk]['correct'] += $qCorrect;
                    $battleMatrix[$sk]['answered'] += $qTotal;
                    $durSec = (int) ($att['time_spent_seconds'] ?? $att['elapsed_seconds'] ?? 0);
                    if ($durSec > 0 && $qTotal > 0) {
                        $battleMatrix[$sk]['timed_sec'] += $durSec;
                        $battleMatrix[$sk]['timed_q'] += $qTotal;
                    }
                }
            }
        }
        if (is_array($pulseSnapshot ?? null) && is_array($pulseSnapshot['chapter_mastery'] ?? null)) {
            foreach ($pulseSnapshot['chapter_mastery'] as $cmRow) {
                $sk = $battleNormalizeSubject((string) ($cmRow['subject'] ?? $cmRow['subject_key'] ?? ''));
                if ($sk !== '' && isset($battleMatrix[$sk]) && $battleMatrix[$sk]['attempts'] === 0) {
                    $cmTotal = max(0, (int) ($cmRow['total_attempts'] ?? $cmRow['questions_answered'] ?? 0));
                    $cmAcc = (float) ($cmRow['accuracy_pct'] ?? 0.0);
                    if ($cmTotal > 0) {
                        $battleMatrix[$sk]['attempts'] += 1;
                        $battleMatrix[$sk]['answered'] += $cmTotal;
                        $battleMatrix[$sk]['correct'] += (int) round(($cmAcc / 100.0) * $cmTotal);
                    }
                }
            }
        }
        ?>

        <!-- 3-Subject Battle-Readiness Comparison Matrix -->
        <section class="cnm-reinforce-section cnm-battle-matrix-section" id="cnmSubjectBattleMatrix" aria-label="3-Subject Battle-Readiness Comparison Matrix">
            <div class="cnm-section-header">
                <div>
                    <h2 class="cnm-section-title">⚔️ 3-Subject Battle-Readiness Matrix</h2>
                    <p class="cnm-section-sub">Side-by-side independent accuracy, solving pace, and due mistake recalls for <?php echo esc_html($battleIsNeet ? 'NEET (PCB)' : 'JEE (PCM)'); ?>.</p>
                </div>
            </div>
            <div class="cnm-battle-matrix-grid">
                <?php foreach ($battleMatrix as $bm): ?>
                    <?php
                    $hasAttempts = ((int) $bm['attempts'] > 0 && (int) $bm['answered'] > 0);
                    $accPct = $hasAttempts ? round(((int) $bm['correct'] / max(1, (int) $bm['answered'])) * 100, 1) : null;
                    $avgPace = ((int) $bm['timed_q'] > 0 && (int) $bm['timed_sec'] > 0)
                        ? max(1, (int) round((int) $bm['timed_sec'] / (int) $bm['timed_q']))
                        : null;
                    $dueCount = (int) $bm['due_reassessments'];
                    $badgeText = 'Calibrating';
                    $badgeTone = 'is-calibrating';
                    if ($hasAttempts && $accPct !== null) {
                        if ($accPct >= 75.0) {
                            $badgeText = 'Battle Ready';
                            $badgeTone = 'is-ready';
                        } elseif ($accPct >= 45.0) {
                            $badgeText = 'Building';
                            $badgeTone = 'is-building';
                        } else {
                            $badgeText = 'Priority Fix';
                            $badgeTone = 'is-focus';
                        }
                    }
                    $subjMapHref = site_url('/dashboard/reinforce/map') . $buildScopeQuery(['subject' => $bm['key']]);
                    ?>
                    <article class="cnm-bm-card <?php echo $hasAttempts ? '' : 'is-calibrating'; ?>" data-battle-subject="<?php echo esc_attr($bm['key']); ?>">
                        <div class="cnm-bm-card-head">
                            <div class="cnm-bm-subj-title">
                                <span class="cnm-bm-icon" aria-hidden="true"><?php echo esc_html($bm['icon']); ?></span>
                                <h3><?php echo esc_html($bm['name']); ?></h3>
                            </div>
                            <span class="cnm-bm-badge <?php echo esc_attr($badgeTone); ?>">
                                <?php echo esc_html($badgeText); ?>
                            </span>
                        </div>

                        <div class="cnm-bm-metrics">
                            <div class="cnm-bm-metric">
                                <span class="cnm-bm-metric-lbl">Indep. Accuracy</span>
                                <strong class="cnm-bm-metric-val">
                                    <?php echo $accPct !== null ? esc_html(number_format($accPct, 1) . '%') : 'Calibrating'; ?>
                                </strong>
                            </div>
                            <div class="cnm-bm-metric">
                                <span class="cnm-bm-metric-lbl">Avg Pace</span>
                                <strong class="cnm-bm-metric-val">
                                    <?php echo $avgPace !== null ? esc_html((string) $avgPace . 's / Q') : 'Calibrating'; ?>
                                </strong>
                            </div>
                            <div class="cnm-bm-metric">
                                <span class="cnm-bm-metric-lbl">Due Reassess</span>
                                <strong class="cnm-bm-metric-val <?php echo $dueCount > 0 ? 'is-due-alert' : ''; ?>">
                                    <?php echo (int) $dueCount; ?> due
                                </strong>
                            </div>
                        </div>

                        <div class="cnm-bm-bar-track" aria-hidden="true">
                            <div class="cnm-bm-bar-fill <?php echo esc_attr($badgeTone); ?>" style="width: <?php echo $accPct !== null ? min(100, max(6, (int) round($accPct))) : 0; ?>%;"></div>
                        </div>

                        <div class="cnm-bm-card-foot">
                            <span class="cnm-bm-foot-meta">
                                <?php
                                if ($hasAttempts) {
                                    echo esc_html((int) $bm['correct'] . '/' . (int) $bm['answered'] . ' Qs · Target ≤ ' . $battleBenchSec . 's/Q');
                                } else {
                                    echo esc_html((int) $bm['sets_available'] . ' sets on map · 0 attempts yet');
                                }
                                ?>
                            </span>
                            <a href="<?php echo esc_url($subjMapHref); ?>" class="cnm-btn cnm-btn-outline cnm-bm-link" id="cnm-bm-map-<?php echo esc_attr($bm['key']); ?>">
                                Map <?php echo esc_html($bm['name']); ?> →
                            </a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
        </div><!-- /.cnm-progressive-drawer__body -->
    </div><!-- /#cnmReinforceTelemetryDrawer -->

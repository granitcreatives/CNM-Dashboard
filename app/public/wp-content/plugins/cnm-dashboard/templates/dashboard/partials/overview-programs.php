<?php
/**
 * Partial: Overview 5 Canonical Programs OS Hub (#page-programs)
 */
if (!defined('ABSPATH')) {
    return;
}
?>
<div class="cnm-content-page" id="page-programs">
    <div class="cnm-programs-os-hero">
        <div>
            <div class="eyebrow cnm-u-text-gold cnm-s-fw-800">YOUR 5 STUDY PROGRAMS</div>
            <h1 class="cnm-s-m-6px-0-8px cnm-u-color-primary">Your CNM 5-Program Operating System</h1>
            <p class="cnm-u-m-0 cnm-s-c-ink-soft cnm-s-maxw-720px">Every concept learned, problem solved, focus block executed, mindset pattern rewired, and mock rehearsed feeds a single connected intelligence spine.</p>
        </div>
        <div class="cnm-programs-os-status-pill"><span class="cnm-programs-os-dot" aria-hidden="true"></span><span><strong><?php echo (int) ($dto->entitledCount ?? 5); ?> / 5</strong> Programs Active</span></div>
    </div>

    <div class="cnm-programs-pipeline-strip" id="cnmProgramsPipelineStrip" role="region" aria-label="CNM 5-Program Closed Loop Pipeline">
        <a href="<?php echo esc_url(site_url('/dashboard/courses')); ?>" class="cnm-pipeline-node cnm-pipeline-node--reconnect"><span class="cnm-pipeline-step">01 · RECONNECT</span><strong>Concept Clarity</strong><small><?php echo count($dto->courseProgress ?? []); ?> Topics Active</small></a>
        <span class="cnm-pipeline-arrow" aria-hidden="true">&rarr;</span>
        <a href="<?php echo esc_url(site_url('/dashboard/reinforce')); ?>" class="cnm-pipeline-node cnm-pipeline-node--reinforce"><span class="cnm-pipeline-step">02 · REINFORCE</span><strong>Speed &amp; Recall</strong><small><?php echo !$isVelCalibrating && $avgSecPerQ > 0 ? ((int) $avgSecPerQ . 's/Q · ' . (int) $accuracyPct . '% Acc') : (count($dto->dueReviewItems ?? []) . ' Recall Due'); ?></small></a>
        <span class="cnm-pipeline-arrow" aria-hidden="true">&rarr;</span>
        <a href="<?php echo esc_url(site_url('/dashboard/refocus')); ?>" class="cnm-pipeline-node cnm-pipeline-node--refocus"><span class="cnm-pipeline-step">03 · REFOCUS</span><strong>Daily Execution</strong><small>Vibe: <?php echo esc_html(strtoupper($activeVibeMode)); ?> · <?php echo (int) $streakDays; ?>d Streak</small></a>
        <span class="cnm-pipeline-arrow" aria-hidden="true">&rarr;</span>
        <a href="<?php echo esc_url(site_url('/dashboard/rewire')); ?>" class="cnm-pipeline-node cnm-pipeline-node--rewire"><span class="cnm-pipeline-step">04 · REWIRE</span><strong>Mental Armor</strong><small>Focus &amp; Mindset</small></a>
        <span class="cnm-pipeline-arrow" aria-hidden="true">&rarr;</span>
        <a href="<?php echo esc_url(site_url('/dashboard/rise')); ?>" class="cnm-pipeline-node cnm-pipeline-node--rise"><span class="cnm-pipeline-step">05 · RISE</span><strong>Exam Temperament</strong><small>Goal: AIR &le; <?php echo (int) $targetAirGoal; ?></small></a>
    </div>

    <div class="cnm-programs-os-matrix" id="cnmProgramsOsMatrix">
        <?php
        $programCards = [
            [
                'key' => 'reconnect', 'num' => '01 · RECONNECT',
                'telemetry' => count($dto->courseProgress ?? []) . ' Syllabus Topics · ' . (!empty($dto->savedLessonProgress) ? 'Lesson in Progress' : 'Ready to Launch'),
                'title' => 'RECONNECT — Concept Clarity & Interactive Lectures',
                'desc' => 'Understand concepts deeply through structured syllabus lectures, interactive mid-lesson checkpoints, anchored moment notes, and formula occlusion decks.',
                'ctaLabel' => 'Launch RECONNECT →', 'ctaUrl' => site_url('/dashboard/courses'), 'ctaId' => '', 'ctaClass' => 'cnm-rh-btn cnm-rh-btn-primary',
                'proLabel' => 'Explore RECONNECT Pro →', 'proUrl' => site_url('/dashboard/upgrade/reconnect'),
                'tiles' => [
                    ['Theory Lectures & Pro Player', site_url('/dashboard/courses'), 'Syllabus-aligned video lessons with 1x–2x Pro HUD, Cinema Focus, and Spaced Recall capture.'],
                    ['Formula & Concept Library', site_url('/dashboard/courses/library'), 'High-yield formula charts with interactive Active-Recall Occlusion blur-to-reveal mode.'],
                    ['Revisit Queue & Anchored Notes', site_url('/dashboard/courses/revisit'), 'Timestamped lecture moments and flagged checkpoints ready for rapid concept revision.'],
                ],
            ],
            [
                'key' => 'reinforce', 'num' => '02 · REINFORCE',
                'telemetry' => (!$isVelCalibrating && $avgSecPerQ > 0 ? ('Velocity: ' . (int) $avgSecPerQ . 's/Q · ' . (int) $accuracyPct . '% Acc') : ('Benchmark: ' . ($isNeet ? '48s/Q' : '90s/Q'))) . ' · ' . count($dto->dueReviewItems ?? []) . ' Due Recall',
                'title' => 'REINFORCE — Adaptive Problem Speed-Lab & Redemption Arena',
                'desc' => 'Practise independently with per-question pace gauges, 1-tap Error DNA tagging, rough-work scratchpad canvas, and spaced mistake reassessments.',
                'ctaLabel' => 'Launch REINFORCE →', 'ctaUrl' => site_url('/dashboard/reinforce'), 'ctaId' => '', 'ctaClass' => 'cnm-rh-btn cnm-rh-btn-primary',
                'proLabel' => 'Explore REINFORCE Pro →', 'proUrl' => site_url('/dashboard/upgrade/reinforce'),
                'tiles' => [
                    ['Practice & Topic Mastery Map', site_url('/dashboard/reinforce/map'), 'Chapter-by-chapter independent problem sets, pace gauges, and mastery heatmaps.'],
                    ['Timed Speed-Lab Drills', site_url('/dashboard/reinforce/drills'), 'High-velocity problem blitzes with Error DNA tagging and accuracy diagnostics.'],
                    ['Spaced-Recall Redemption Arena', site_url('/dashboard/reinforce/reassessments'), 'Redeem past mistakes independently on a forgetting-curve schedule.'],
                ],
            ],
            [
                'key' => 'refocus', 'num' => '03 · REFOCUS',
                'telemetry' => (int) $streakDays . 'd Streak · LVL ' . (int) $currentLevel . ' · Vibe: ' . strtoupper($activeVibeMode),
                'title' => 'REFOCUS — Execution Command Deck, Zen Focus & 90-Day Blueprint',
                'desc' => 'Translate syllabus goals into daily missions, sustainable weekly blocks, ambient Zen focus sprints, and high-ROI mock autopsies.',
                'ctaLabel' => 'Open REFOCUS Overview ↗', 'ctaUrl' => site_url('/dashboard/refocus'), 'ctaId' => 'cnm-btn-open-refocus-overview', 'ctaClass' => 'btn primary cnm-s-fs-12p5px cnm-s-p-9px-16px',
                'proLabel' => 'Explore REFOCUS Pro →', 'proUrl' => site_url('/dashboard/upgrade/refocus'),
                'tiles' => [
                    ['Overview & Rank Snapshot', site_url('/dashboard/refocus'), 'Your next mission, priority reason, weekly capacity, and A/B/C syllabus confidence.'],
                    ['Weekly Power Planner', site_url('/dashboard/refocus/weekly-planner'), 'Structured time blocks, subject-mix balance strip, and burnout guard.'],
                    ['90-Day Blueprint', site_url('/dashboard/refocus/blueprint'), '3-phase strategic horizon bar and weekly capacity feasibility gauge.'],
                    ['Daily Missions & Zen Focus Blocks', site_url('/dashboard/refocus/daily-missions'), 'Timed focus sessions and distraction-free study blocks.'],
                    ['Mock Autopsy & Victory Vault', site_url('/dashboard/refocus/mock-autopsy'), 'Systematic post-mock error conversion funnel and evidence-backed milestone badges.'],
                ],
            ],
            [
                'key' => 'rewire', 'num' => '04 · REWIRE',
                'telemetry' => 'Private to Student · Focus & Mindset',
                'title' => 'REWIRE — Mindset & Study Consistency',
                'desc' => 'Deconstruct study friction, reframe inner-critic traps, keep momentum on low-energy days with a Light Day plan, and run 60-second bio-resets.',
                'ctaLabel' => 'Launch REWIRE Studio →', 'ctaUrl' => site_url('/dashboard/rewire'), 'ctaId' => '', 'ctaClass' => 'cnm-rh-btn cnm-rh-btn-primary',
                'proLabel' => 'Explore REWIRE Pro →', 'proUrl' => site_url('/dashboard/upgrade/rewire'),
                'tiles' => [
                    ['Light Day Plan & Study Script', site_url('/dashboard/rewire'), 'Mental Battery check-in, student-chosen MVD floor, and Self-Definition Statement.'],
                    ['Inner Critic, Ledger & Win Logs', site_url('/dashboard/rewire/logs'), '1-tap cognitive trap reframing, mistake root-cause ledger, and daily win evidence.'],
                    ['Circle of Control & Study Bugs', site_url('/dashboard/rewire/contracts'), 'Separate execution from external noise and share opt-in mentor snapshots.'],
                    ['3-Protocol Bio-Reset Engine', site_url('/dashboard/rewire/reset'), 'Box 4-4-4-4, Double-Inhale Sigh, and 5-4-3-2-1 Grounding pacer.'],
                ],
            ],
            [
                'key' => 'rise', 'num' => '05 · RISE',
                'telemetry' => $targetExamLabel . ' · ' . ($rankSampleCount > 0 ? ('Estimate: ' . $projectedRank) : 'Awaiting first mock') . ' · ' . (int) $testsCompleted . ' Tests',
                'title' => 'RISE — Pro CBT Exam Cockpit, 3-Round Strategy & Rank-Jump Simulator',
                'desc' => 'Rehearse under authentic NTA/JEE/NEET CBT conditions, allocate 180-minute 3-round paper tactics, and convert lost marks via 4-quadrant pace-vs-accuracy analytics.',
                'ctaLabel' => 'Launch RISE Cockpit →', 'ctaUrl' => site_url('/dashboard/rise'), 'ctaId' => '', 'ctaClass' => 'cnm-rh-btn cnm-rh-btn-primary',
                'proLabel' => 'Explore RISE Pro →', 'proUrl' => site_url('/dashboard/upgrade/rise'),
                'tiles' => [
                    ['Timed Rehearsal & What-If Simulator', site_url('/dashboard/rise'), 'Server-timed sectional & full-length CBT rehearsals with keyboard shortcuts.'],
                    ['4-Quadrant Pace vs Accuracy Matrix', site_url('/dashboard/rise/analytics'), 'Visual SVG diagnostic across Mastery Zone, Deep Grind, Rush Traps, and Priority Leaks.'],
                    ['180-Min 3-Round Exam Plan & RISE Card', site_url('/dashboard/rise/exam-plan'), 'Round-by-round paper allocator, pre-exam box breathing, and pocket anchor card.'],
                    ['Rehearsal Autopsy & Calmness Tools', site_url('/dashboard/rise/autopsy'), 'Root-cause mark recovery plus Calm & Exam Plan and Bio-Reset.'],
                ],
            ],
        ];
        foreach ($programCards as $pc):
            $isEntitled = !empty($dto->entitledPrograms[$pc['key']]);
        ?>
            <div class="card program-card cnm-os-program-card cnm-os-program-card--<?php echo esc_attr($pc['key']); ?>">
                <div class="cnm-os-program-head">
                    <div>
                        <div class="cnm-os-program-badges"><span class="cnm-os-code-pill cnm-os-code-pill--<?php echo esc_attr($pc['key']); ?>"><?php echo esc_html($pc['num']); ?></span><span class="cnm-os-telemetry-pill"><?php echo esc_html($pc['telemetry']); ?></span></div>
                        <strong class="cnm-os-program-title"><?php echo esc_html($pc['title']); ?></strong>
                        <p class="cnm-os-program-desc"><?php echo esc_html($pc['desc']); ?></p>
                    </div>
                    <div class="cnm-os-program-cta-wrap">
                        <?php if ($isEntitled): ?>
                            <a class="<?php echo esc_attr($pc['ctaClass']); ?>" <?php if ($pc['ctaId'] !== ''): ?>id="<?php echo esc_attr($pc['ctaId']); ?>"<?php endif; ?> href="<?php echo esc_url($pc['ctaUrl']); ?>"><?php echo esc_html($pc['ctaLabel']); ?></a>
                            <span class="tag">Active</span>
                        <?php else: ?>
                            <a class="cnm-upg-btn-primary cnm-s-p-8px-14px cnm-s-fs-12p5px" href="<?php echo esc_url($pc['proUrl']); ?>"><?php echo esc_html($pc['proLabel']); ?></a> <span class="tag gold">Restricted</span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="cnm-os-module-grid">
                    <?php foreach ($pc['tiles'] as $tile): ?>
                        <div class="cnm-os-module-tile">
                            <div class="cnm-os-module-top"><strong><?php echo esc_html($tile[0]); ?></strong><?php if ($isEntitled): ?><a class="btn text" href="<?php echo esc_url($tile[1]); ?>">Open &nearr;</a><?php else: ?><span class="mini">Locked</span><?php endif; ?></div>
                            <span class="mini"><?php echo esc_html($tile[2]); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <div class="section-note cnm-u-mt-4"><?php echo (int) ($dto->entitledCount ?? 5); ?> of 5 canonical programs active for this student account.</div>
</div>

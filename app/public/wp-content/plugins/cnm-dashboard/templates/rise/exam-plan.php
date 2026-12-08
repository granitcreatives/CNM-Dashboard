<?php
/**
 * RISE Exam-Day Tactical Plan, Pacing Strategy, Non-Clinical Calm & Planner Handoff Template (Slice 9)
 *
 * @var array $payload
 * @var array $analyticsPayload
 * @var int $studentId
 * @var bool $is_parent_view
 * @var string $examType
 */

if (!defined('ABSPATH')) {
    exit;
}

$plan       = $payload['plan'] ?? [];
$isParent   = !empty($is_parent_view);
$examType   = $payload['exam_type'] ?? $examType ?? 'JEE';
$version    = (int)($plan['version'] ?? 1);
$logistics  = $plan['logistics_checklist'] ?? [];
$strategy   = $plan['section_strategy'] ?? [];
$calm       = $plan['calm_protocol'] ?? [];
$recall     = $plan['recall_exercises'] ?? [];
$tasks      = $plan['linked_planner_tasks'] ?? [];
$serverThreeRound = is_array($plan['three_round_budget'] ?? null) ? $plan['three_round_budget'] : [];
$serverGuardrails = is_array($plan['guardrails'] ?? null) ? $plan['guardrails'] : [];
$serverReadiness  = is_array($plan['readiness_checklist'] ?? null) ? $plan['readiness_checklist'] : [];
$serverTacticalJson = wp_json_encode([
    'three_round_budget'  => $serverThreeRound,
    'guardrails'          => $serverGuardrails,
    'readiness_checklist' => $serverReadiness,
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

$analytics  = $analyticsPayload['analytics'] ?? [];
$totalDone  = (int)($analytics['total_completed_rehearsals'] ?? 0);
$avgPace    = (int)($analytics['time_allocation']['avg_seconds_per_q'] ?? 0);
?>

<div class="cnm-rise-container" id="cnm-rise-exam-plan-root" data-student-id="<?php echo esc_attr((string)$studentId); ?>" data-plan-version="<?php echo esc_attr((string)$version); ?>" data-exam-type="<?php echo esc_attr($examType); ?>">

    <!-- Programme Navigation Strip (1:1 Order & Labels with Left Sidebar) -->
    <nav class="cnm-rise-nav-strip" aria-label="RISE Programme Navigation">
        <a href="<?php echo esc_url(site_url('/dashboard/rise')); ?>" class="cnm-rise-nav-tab">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <circle cx="12" cy="12" r="10"></circle>
                <polyline points="12 6 12 12 16 14"></polyline>
            </svg>
            <span>Exam Cockpit</span>
        </a>
        <a href="<?php echo esc_url(site_url('/dashboard/rise/analytics')); ?>" class="cnm-rise-nav-tab">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <line x1="18" y1="20" x2="18" y2="10"></line>
                <line x1="12" y1="20" x2="12" y2="4"></line>
                <line x1="6" y1="20" x2="6" y2="14"></line>
            </svg>
            <span>Debrief &amp; Analytics</span>
        </a>
        <a href="<?php echo esc_url(site_url('/dashboard/rise/autopsy')); ?>" class="cnm-rise-nav-tab">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <circle cx="11" cy="11" r="8"></circle>
                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
            </svg>
            <span>Autopsy &amp; Synthesis</span>
        </a>
        <a href="<?php echo esc_url(site_url('/dashboard/rise/exam-plan')); ?>" class="cnm-rise-nav-tab active" aria-current="page">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                <polyline points="14 2 14 8 20 8"></polyline>
                <line x1="16" y1="13" x2="8" y2="13"></line>
                <line x1="16" y1="17" x2="8" y2="17"></line>
                <polyline points="10 9 9 9 8 9"></polyline>
            </svg>
            <span>Exam-Day Plan</span>
        </a>
    </nav>

    <!-- Header / Grounded Orientation -->
    <div class="cnm-rise-hero cnm-u-mt-5">
        <div class="cnm-rise-badge">
<?php if (!empty($is_trial_expired_readonly) || !empty($viewModel['is_trial_expired_readonly']) || !empty($payload['is_trial_expired_readonly'])) { if (function_exists('cnm_render_pro_upgrade_gate_html')) { echo cnm_render_pro_upgrade_gate_html(['program' => 'rise', 'is_readonly_banner' => true]); } } ?>RISE · Exam-Day Operations</div>
        <h1 class="cnm-rise-title">Exam-Day Tactical Plan</h1>
        <p class="cnm-rise-lead">
            Eliminate exam-morning cognitive load. Review official verified logistics, rehearsed section order,
            time budgets, and non-clinical grounding routines.
        </p>

        <div class="cnm-rise-notice-strip" role="note">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <circle cx="12" cy="12" r="10"></circle>
                <line x1="12" y1="16" x2="12" y2="12"></line>
                <line x1="12" y1="8" x2="12.01" y2="8"></line>
            </svg>
            <span><strong>Verified Guidelines:</strong> Logistics checklist complies strictly with official NTA/JEE/NEET examination day bulletins (printed admit card, valid government photo ID, transparent ballpoints, transparent bottle, arrival 90 mins prior). No unverified exam rules.</span>
        </div>

        <?php if ($isParent): ?>
            <div class="cnm-rise-notice-strip cnm-rise-notice-parent cnm-u-mt-3 cnm-bg-inset cnm-bc-strong" role="note">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#4ECDC4" stroke-width="2" aria-hidden="true">
                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                    <circle cx="12" cy="12" r="3"></circle>
                </svg>
                <span><strong>Parent / Observer Mode:</strong> You are viewing the student's exam logistics and pacing strategy in read-only mode. Private reflections and active recall cards are protected.</span>
            </div>
        <?php endif; ?>
    </div>

    <!-- Exam Type Switcher -->
    <div class="cnm-rise-exam-switcher cnm-u-mt-5 cnm-u-flex cnm-gap-2 cnm-u-items-center">
        <span class="cnm-rise-subtle-hint cnm-u-font-semi">Active Blueprint:</span>
        <a href="<?php echo esc_url(add_query_arg('exam_type', 'JEE')); ?>" class="cnm-rise-btn cnm-rise-btn-sm <?php echo $examType === 'JEE' ? 'cnm-rise-btn-primary' : ''; ?>">
            JEE (Main / Advanced)
        </a>
        <a href="<?php echo esc_url(add_query_arg('exam_type', 'NEET')); ?>" class="cnm-rise-btn cnm-rise-btn-sm <?php echo $examType === 'NEET' ? 'cnm-rise-btn-primary' : ''; ?>">
            NEET (UG)
        </a>
    </div>

    <!-- 2-Column Operational Grid -->
    <div class="cnm-rise-grid-2col cnm-u-mt-6">

        <!-- Left Column: Official Logistics Checklist -->
        <div class="cnm-rise-card" id="cnmLogisticsCard">
            <div class="cnm-rise-card-header">
                <h2 class="cnm-rise-section-title">Official Logistics Checklist</h2>
                <span class="cnm-rise-subtle-hint">NTA / Center Entrance Requirements</span>
            </div>
            <p class="cnm-rise-subtle-hint cnm-u-mb-4">
                Verify each requirement the evening before the exam. Keep documents in a transparent folder.
            </p>

            <form id="cnmLogisticsForm" onsubmit="return false;">
                <div class="cnm-rise-checklist-group" id="cnmLogisticsList">
                    <?php foreach ($logistics as $idx => $item): ?>
                        <label class="cnm-rise-checkbox-label" for="log_<?php echo esc_attr($item['id']); ?>">
                            <input type="checkbox"
                                   id="log_<?php echo esc_attr($item['id']); ?>"
                                   name="logistics[]"
                                   value="<?php echo esc_attr($item['id']); ?>"
                                   <?php checked(!empty($item['checked'])); ?>
                                   <?php disabled($isParent); ?>
                                   class="cnm-rise-checkbox cnm-logistics-item-chk"
                                   data-id="<?php echo esc_attr($item['id']); ?>"
                                   data-category="<?php echo esc_attr($item['category'] ?? 'logistics'); ?>">
                            <span class="cnm-rise-chk-text <?php echo !empty($item['checked']) ? 'checked-item' : ''; ?>">
                                <?php echo esc_html($item['label']); ?>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>

                <?php if (!$isParent): ?>
                    <div class="cnm-mt-4 cnm-u-flex cnm-u-gap-3 cnm-u-items-center">
                        <button type="button" id="cnmSaveLogisticsBtn" class="cnm-rise-btn cnm-rise-btn-primary">
                            Save Checklist State
                        </button>
                        <span id="cnmLogisticsStatus" class="cnm-rise-status-feedback" role="status" aria-live="polite"></span>
                    </div>
                <?php endif; ?>
            </form>
        </div>

        <!-- Right Column: Section Strategy & Pacing Execution -->
        <div class="cnm-rise-card" id="cnmStrategyCard">
            <div class="cnm-rise-card-header">
                <h2 class="cnm-rise-section-title">Section Pacing Strategy</h2>
                <span class="cnm-rise-subtle-hint">Rehearsed Execution Order</span>
            </div>
            <p class="cnm-rise-subtle-hint cnm-u-mb-4">
                Directly connected to <?php echo (int)$totalDone; ?> completed rehearsals. Average historical pace: <strong><?php echo (int)$avgPace; ?>s</strong> per attempted question.
            </p>

            <!-- Section Order Visual Sequence -->
            <div class="cnm-rise-strategy-sequence">
                <label class="cnm-rise-label">Planned Subject Order &amp; Time Allocation</label>
                <div class="cnm-rise-strategy-flow">
                    <?php
                    $isNeet = ($examType === 'NEET');
                    $defaultOrder = $isNeet ? ['Biology', 'Chemistry', 'Physics'] : ['Chemistry', 'Physics', 'Mathematics'];
                    $order = $strategy['section_order'] ?? $defaultOrder;
                    $budgets = $strategy['time_budgets'] ?? [];
                    foreach ($order as $i => $subj):
                        $budgetMin = (int)($budgets[$subj] ?? ($isNeet && $subj === 'Biology' ? 50 : 45));
                    ?>
                        <div class="cnm-rise-flow-step">
                            <span class="cnm-rise-step-num"><?php echo $i + 1; ?></span>
                            <div class="cnm-rise-step-info">
                                <strong><?php echo esc_html($subj); ?></strong>
                                <span class="cnm-rise-subtle-hint"><?php echo (int) $budgetMin; ?> mins</span>
                            </div>
                        </div>
                        <?php if ($i < count($order) - 1): ?>
                            <span class="cnm-rise-flow-arrow">&rarr;</span>
                        <?php endif; ?>
                    <?php endforeach; ?>
                    <div class="cnm-rise-flow-step buffer-step">
                        <span class="cnm-rise-step-num">&#9873;</span>
                        <div class="cnm-rise-step-info">
                            <strong>Buffer Review</strong>
                            <span class="cnm-rise-subtle-hint"><?php echo (int)($budgets['Buffer'] ?? 15); ?> mins</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Skip Threshold & Tactical Rules -->
            <div class="cnm-u-mt-5">
                <div class="cnm-rise-threshold-box">
                    <span class="cnm-rise-meta-label">Skip / Flag Threshold</span>
                    <strong class="cnm-u-text-gold cnm-fs-lg"><?php echo (int)($strategy['skip_threshold_seconds'] ?? 90); ?> Seconds</strong>
                    <p class="cnm-rise-subtle-hint cnm-u-mt-1 cnm-u-mb-0">
                        If no clear solution formula or approach crystallizes within <?php echo (int)($strategy['skip_threshold_seconds'] ?? 90); ?>s, flag and advance immediately.
                    </p>
                </div>

                <div class="cnm-u-mt-4">
                    <label class="cnm-rise-label">Execution Guardrails</label>
                    <ul class="cnm-rise-syllabus-list cnm-pl-4">
                        <?php foreach (($strategy['rules'] ?? []) as $r): ?>
                            <li class="cnm-mb-2"><?php echo esc_html($r); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>

            <?php if (!$isParent): ?>
                <div class="cnm-u-mt-5">
                    <button type="button" id="cnmOpenStrategyEditBtn" class="cnm-rise-btn cnm-rise-btn-sm">
                        Adjust Strategy &amp; Time Budgets
                    </button>
                    <span id="cnmStrategyStatus" class="cnm-rise-status-feedback" role="status" aria-live="polite"></span>
                </div>
            <?php endif; ?>
        </div>

    </div>

    <!-- 180-Minute 3-Round Paper Execution Blueprint -->
    <div class="cnm-rise-card cnm-u-mt-6" id="cnmRiseThreeRoundCard">
        <div class="cnm-rise-card-header">
            <div>
                <div class="cnm-rise-badge cnm-mb-2">180-Minute 3-Round Execution Blueprint</div>
                <h2 class="cnm-rise-section-title">3-Round Paper Time Allocator &amp; Negative-Marking Guardrails</h2>
                <span class="cnm-rise-subtle-hint">Split your 180-minute exam budget into controlled passes so easy marks never get trapped behind hard questions.</span>
            </div>
            <?php if (!$isParent): ?>
                <button type="button" id="cnmOpenTacticalBreathingBtn" class="cnm-rise-btn cnm-rise-btn-primary cnm-rise-btn-sm">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9.59 4.59A2 2 0 1 1 11 8H2m10.59 11.41A2 2 0 1 0 14 16H2m15.73-8.27A2.5 2.5 0 1 1 19.5 12H2"/></svg>
                    <span>Launch 60s Pre-Exam Reset</span>
                </button>
            <?php endif; ?>
        </div>

        <!-- Preset Pills -->
        <div class="cnm-u-flex cnm-u-gap-2 cnm-u-flex-wrap cnm-u-items-center cnm-mb-2">
            <span class="cnm-rise-subtle-hint cnm-u-font-bold">Presets:</span>
            <button type="button" class="cnm-rise-quad-pill-btn is-selected cnm-round-preset-btn" data-r1="55" data-r2="85">Balanced (55 / 85 / 40m)</button>
            <button type="button" class="cnm-rise-quad-pill-btn cnm-round-preset-btn" data-r1="45" data-r2="95">Deep Round-2 (45 / 95 / 40m)</button>
            <button type="button" class="cnm-rise-quad-pill-btn cnm-round-preset-btn" data-r1="65" data-r2="80">High-Accuracy Sweep (65 / 80 / 35m)</button>
        </div>

        <!-- Live 180-Minute Stacked Budget Bar -->
        <div class="cnm-rise-rounds-bar" aria-label="180-Minute 3-Round Time Allocation Bar">
            <div class="cnm-rise-round-seg cnm-rise-round-seg-1 cnm-w-1-2" id="cnmRound1Bar">R1: 55m</div>
            <div class="cnm-rise-round-seg cnm-rise-round-seg-2 cnm-w-1-2" id="cnmRound2Bar">R2: 85m</div>
            <div class="cnm-rise-round-seg cnm-rise-round-seg-3 cnm-w-1-2" id="cnmRound3Bar">R3: 40m</div>
        </div>
        <div class="cnm-u-flex cnm-u-justify-between cnm-fs-sm cnm-u-color-muted cnm-u-flex-wrap cnm-u-gap-2">
            <span>Total Paper Budget: <strong class="cnm-u-color-primary">180 / 180 mins</strong></span>
            <span id="cnmRoundBufferStatus" class="cnm-text-teal cnm-u-font-bold">Healthy 40m verification buffer locked.</span>
        </div>

        <div class="cnm-rise-rounds-grid">
            <div class="cnm-rise-round-card">
                <div class="cnm-rise-slider-head">
                    <span class="cnm-rise-slider-title cnm-text-teal">Round 1: High-Confidence Sprints</span>
                    <span class="cnm-rise-slider-readout cnm-text-teal cnm-bc-strong cnm-bg-inset" id="cnmRound1Readout">55m</span>
                </div>
                <input type="range" id="cnmRound1Slider" class="cnm-rise-range" min="30" max="90" step="5" value="55" <?php disabled($isParent); ?> aria-label="Round 1 minutes">
                <p class="cnm-rise-subtle-hint cnm-mt-1">Sweep all sections for direct sitters (&lt;60s/Q). Lock momentum early.</p>
            </div>

            <div class="cnm-rise-round-card">
                <div class="cnm-rise-slider-head">
                    <span class="cnm-rise-slider-title cnm-u-text-gold">Round 2: Calculated Multi-Concept</span>
                    <span class="cnm-rise-slider-readout" id="cnmRound2Readout">85m</span>
                </div>
                <input type="range" id="cnmRound2Slider" class="cnm-rise-range" min="40" max="115" step="5" value="85" <?php disabled($isParent); ?> aria-label="Round 2 minutes">
                <p class="cnm-rise-subtle-hint cnm-mt-1">Solve flagged 2–3 step problems with clean scratchpad pacing.</p>
            </div>

            <div class="cnm-rise-round-card">
                <div class="cnm-rise-slider-head">
                    <span class="cnm-rise-slider-title cnm-text-purple">Round 3: Buffer &amp; Verification</span>
                    <span class="cnm-rise-slider-readout cnm-text-purple cnm-bc-strong cnm-bg-purple-soft" id="cnmRound3Readout">40m</span>
                </div>
                <div id="cnmRound3Display" class="cnm-u-minh-44 cnm-u-flex cnm-u-items-center cnm-fs-2xl cnm-fw-black cnm-u-color-primary">
                    40 mins reserved
                </div>
                <p class="cnm-rise-subtle-hint cnm-mt-1">Verify marked-for-review choices, signs, units &amp; final integer entries.</p>
            </div>
        </div>

        <!-- Negative-Marking Guardrail Checklist -->
        <div class="cnm-mt-4">
            <label class="cnm-rise-label">Negative-Marking Guardrail Checklist (-1 / -0.25 Protection)</label>
            <div class="cnm-rise-checklist-group" id="cnmRiseGuardrailsGroup">
                <label class="cnm-rise-checkbox-label">
                    <input type="checkbox" class="cnm-rise-checkbox cnm-rise-guardrail-chk" data-guardrail-id="ego_trap_90s" checked <?php disabled($isParent); ?>>
                    <span><strong>90-Second Ego-Trap Gate:</strong> Flag and advance immediately if solution path is unclear at 90s.</span>
                </label>
                <label class="cnm-rise-checkbox-label">
                    <input type="checkbox" class="cnm-rise-checkbox cnm-rise-guardrail-chk" data-guardrail-id="stem_unit_audit" checked <?php disabled($isParent); ?>>
                    <span><strong>Stem &amp; Unit Audit:</strong> Re-read &ldquo;INCORRECT / NOT&rdquo; wording and SI units before locking choice.</span>
                </label>
                <label class="cnm-rise-checkbox-label">
                    <input type="checkbox" class="cnm-rise-checkbox cnm-rise-guardrail-chk" data-guardrail-id="zero_blind_guessing" checked <?php disabled($isParent); ?>>
                    <span><strong>Zero Blind Guessing:</strong> Never click an option unless &ge; 2 distractors are eliminated logically.</span>
                </label>
            </div>
        </div>
    </div>

    <!-- Exam-Day Biological & Tactical Readiness Checklist -->
    <div class="cnm-rise-card cnm-rise-bio-readiness-card" id="cnmExamDayReadinessCard">
        <div class="cnm-rise-card-header">
            <div>
                <div class="cnm-rise-badge cnm-mb-2 cnm-bc-strong cnm-text-teal">Pre-Exam Physiology &amp; Discipline</div>
                <h2 class="cnm-rise-section-title">Exam-Day Biological &amp; Tactical Readiness Checklist</h2>
                <span class="cnm-rise-subtle-hint">5-point exam-hall calibration protocol persisted locally per student.</span>
            </div>
            <?php if (!$isParent): ?>
                <button type="button" id="cnmExamReadinessResetBtn" class="cnm-rise-btn cnm-rise-btn-sm cnm-rise-bio-reset-btn">
                    Reset Checks
                </button>
            <?php endif; ?>
        </div>

        <div class="cnm-rise-bio-grid">
            <div class="cnm-rise-bio-ring-panel">
                <div class="cnm-rise-bio-ring-box">
                    <svg viewBox="0 0 112 112" class="cnm-rise-bio-ring-svg" id="cnmExamReadinessRingSvg" aria-hidden="true">
                        <circle cx="56" cy="56" r="42" class="cnm-rise-bio-ring-bg"></circle>
                        <circle cx="56" cy="56" r="42" class="cnm-rise-bio-ring-fg" id="cnmExamReadinessRingCircle" stroke-dasharray="263.89" stroke-dashoffset="263.89"></circle>
                    </svg>
                    <div class="cnm-rise-bio-ring-center">
                        <span class="cnm-rise-bio-ring-pct" id="cnmExamReadinessPct">0%</span>
                        <span class="cnm-rise-bio-ring-sub" id="cnmExamReadinessCount">0 / 5</span>
                    </div>
                </div>
                <span class="cnm-rise-subtle-hint" id="cnmExamReadinessStatus">
                    <?php echo $isParent ? 'Read-only student protocol summary' : 'Tap completed pillars below to calibrate readiness'; ?>
                </span>
            </div>

            <div class="cnm-rise-bio-items" id="cnmExamReadinessList">
                <?php
                $bioItems = [
                    [
                        'id'    => 'circadian_peak',
                        'title' => 'Circadian 9 AM Peak Sync',
                        'desc'  => 'Wake time, light meal, and mental warm-up aligned to your real NTA exam morning slot.'
                    ],
                    [
                        'id'    => 'endurance_180',
                        'title' => '180-Min Sitting Endurance',
                        'desc'  => 'Full 3-hour rehearsal sitting completed cleanly with zero mid-paper phone breaks.'
                    ],
                    [
                        'id'    => 'round1_skip',
                        'title' => 'Round-1 Skip Discipline',
                        'desc'  => 'Verified 90-second ego-trap cutoff: flag tricky traps early to protect easy marks.'
                    ],
                    [
                        'id'    => 'cbt_muscle',
                        'title' => 'CBT Keyboard Muscle Memory',
                        'desc'  => 'Smooth palette navigation, Mark-for-Review toggles, and numeric keypad verification.'
                    ],
                    [
                        'id'    => 'calm_rehearsed',
                        'title' => 'Calmness Reset Rehearsed',
                        'desc'  => '60-second Box-Breathing recovery practiced before at least one timed sitting.'
                    ],
                ];
                foreach ($bioItems as $bItem): ?>
                    <label class="cnm-rise-bio-item" for="bio_<?php echo esc_attr($bItem['id']); ?>">
                        <input type="checkbox"
                               id="bio_<?php echo esc_attr($bItem['id']); ?>"
                               class="cnm-rise-bio-chk"
                               data-readiness-id="<?php echo esc_attr($bItem['id']); ?>"
                               <?php disabled($isParent); ?>>
                        <span>
                            <span class="cnm-rise-bio-item-title"><?php echo esc_html($bItem['title']); ?></span>
                            <span class="cnm-rise-bio-item-desc"><?php echo esc_html($bItem['desc']); ?></span>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Non-Clinical Calm & Grounding Widget (Slice 9) -->
    <div class="cnm-rise-card cnm-u-mt-6" id="cnmCalmSection">
        <div class="cnm-rise-card-header">
            <h2 class="cnm-rise-section-title">Non-Clinical Calm &amp; Grounding Protocols</h2>
            <span class="cnm-rise-subtle-hint">Pre-exam physiological regulation with pause and exit controls</span>
        </div>

        <?php if ($isParent): ?>
            <div class="cnm-rise-privacy-alert">
                <span class="cnm-rise-privacy-tag">[Private to student]</span>
                <p class="cnm-rise-subtle-hint cnm-mt-2">
                    The student's calm grounding routines, personal breathing sequence logs, and tension reflections are kept private to support stress-free rehearsal.
                </p>
            </div>
        <?php else: ?>
            <div class="cnm-rise-calm-container">
                <!-- 4-4-4-4 Box Breathing Interactive Widget -->
                <div class="cnm-rise-calm-box">
                    <div class="cnm-rise-box-header">
                        <div class="cnm-rise-box-badge">Interactive Widget</div>
                        <h3 class="cnm-rise-calm-title">4-4-4-4 Box Breathing Sequence</h3>
                        <p class="cnm-rise-subtle-hint">Use 5-10 minutes prior to entering the exam hall or during mid-exam cognitive resets.</p>
                    </div>

                    <!-- Breathing Circle Display -->
                    <div class="cnm-rise-breathing-stage">
                        <div class="cnm-rise-breathing-orb" id="cnmBreathingOrb" aria-live="polite">
                            <span class="cnm-rise-orb-phase" id="cnmOrbPhase">Ready</span>
                            <span class="cnm-rise-orb-count" id="cnmOrbCount">4s</span>
                        </div>
                    </div>

                    <!-- Controls: Start, Pause, Exit -->
                    <div class="cnm-rise-breathing-controls" role="group" aria-label="Box breathing controls">
                        <button type="button" id="cnmStartBreathingBtn" class="cnm-rise-btn cnm-rise-btn-primary">
                            Start Breathing Sequence
                        </button>
                        <button type="button" id="cnmPauseBreathingBtn" class="cnm-rise-btn cnm-u-hidden">
                            Pause
                        </button>
                        <button type="button" id="cnmExitBreathingBtn" class="cnm-rise-btn cnm-rise-btn-secondary cnm-u-hidden">
                            Exit Routine
                        </button>
                    </div>
                </div>

                <!-- 5-4-3-2-1 Sensory Grounding & Panic Reset Protocols -->
                <div class="cnm-rise-grounding-protocols">
                    <div class="cnm-rise-protocol-card">
                        <h4 class="cnm-rise-protocol-title">5-4-3-2-1 Sensory Grounding</h4>
                        <ol class="cnm-rise-grounding-list">
                            <li><strong>5</strong> things you can visually see (desk, scratchpad, clock, pen, screen)</li>
                            <li><strong>4</strong> sensations you can physically feel (feet on floor, chair support, pen grip, breath)</li>
                            <li><strong>3</strong> distant sounds you can hear (fan hum, paper rustle, quiet room)</li>
                            <li><strong>2</strong> slow, rhythmic diaphragmatic breaths</li>
                            <li><strong>1</strong> deliberate mental affirmation: &ldquo;One question at a time.&rdquo;</li>
                        </ol>
                    </div>

                    <div class="cnm-rise-protocol-card cnm-mt-3">
                        <h4 class="cnm-rise-protocol-title">3-Breath Panic Reset Trigger</h4>
                        <p class="cnm-rise-subtle-hint cnm-u-mb-0">
                            If heart rate spikes or blankness occurs: <strong>Put pen down completely</strong>. Lean back firmly against the chair. Close eyes and take 3 deep belly breaths before touching the question again.
                        </p>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Authored Active Recall Cards -->
    <div class="cnm-rise-card cnm-u-mt-6" id="cnmRecallSection">
        <div class="cnm-rise-card-header">
            <h2 class="cnm-rise-section-title">Authored Active Recall Checkpoints</h2>
            <span class="cnm-rise-subtle-hint">High-frequency formula verification before stepping into center</span>
        </div>

        <?php if ($isParent): ?>
            <div class="cnm-rise-privacy-alert">
                <span class="cnm-rise-privacy-tag">[Private to student]</span>
                <p class="cnm-rise-subtle-hint cnm-mt-2">
                    Student active recall cards and practice test flashcards are private.
                </p>
            </div>
        <?php else: ?>
            <div class="cnm-rise-recall-grid">
                <?php foreach ($recall as $rc): ?>
                    <div class="cnm-rise-recall-card" id="recall_<?php echo esc_attr($rc['id']); ?>">
                        <div class="cnm-rise-recall-top">
                            <span class="cnm-rise-subject-pill"><?php echo esc_html($rc['subject']); ?></span>
                            <span class="cnm-rise-subtle-hint">Active Recall</span>
                        </div>
                        <div class="cnm-rise-recall-prompt">
                            <?php echo esc_html($rc['prompt']); ?>
                        </div>
                        <div class="cnm-rise-recall-solution-wrap cnm-u-hidden" id="sol_<?php echo esc_attr($rc['id']); ?>">
                            <div class="cnm-rise-recall-solution">
                                <strong>Answer / Formula:</strong>
                                <div><?php echo esc_html($rc['solution']); ?></div>
                            </div>
                        </div>
                        <div class="cnm-rise-recall-actions">
                            <button type="button" class="cnm-rise-btn cnm-rise-btn-sm cnm-toggle-solution-btn" data-target="sol_<?php echo esc_attr($rc['id']); ?>">
                                Reveal Solution
                            </button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Handoff to REFOCUS Planner (Slice 9) -->
    <div class="cnm-rise-card cnm-u-mt-6" id="cnmPlannerHandoffSection">
        <div class="cnm-rise-card-header">
            <h2 class="cnm-rise-section-title">REFOCUS Planner Integration</h2>
            <span class="cnm-rise-subtle-hint">Turn rehearsal insights into scheduled focus sessions</span>
        </div>
        <p class="cnm-rise-lead cnm-fs-base cnm-u-mb-5">
            Bridge your rehearsal performance directly into the REFOCUS daily and weekly study planner.
            Schedule revision drills for identified time-traps or high-error syllabus areas.
        </p>

        <?php if (!$isParent): ?>
            <!-- Add Task Form -->
            <form id="cnmPlannerHandoffForm" onsubmit="return false;" class="cnm-bg-inset cnm-p-4 cnm-radius-ctrl cnm-border">
                <div class="cnm-rise-form-row">
                    <div class="cnm-rise-form-group cnm-rise-col-half">
                        <label for="cnmHandoffTitle" class="cnm-rise-label">Action / Task Title</label>
                        <input type="text" id="cnmHandoffTitle" name="title" class="cnm-rise-input" placeholder="e.g. 45-min rotational dynamics speed sprint" required>
                    </div>
                    <div class="cnm-rise-form-group cnm-rise-col-quarter">
                        <label for="cnmHandoffFocus" class="cnm-rise-label">Focus Area</label>
                        <select id="cnmHandoffFocus" name="focus_area" class="cnm-rise-select">
                            <option value="Physics Speed Sprint">Physics Speed Sprint</option>
                            <option value="Organic Chemistry Recall">Organic Chemistry Recall</option>
                            <?php if ($examType === 'NEET'): ?>
                                <option value="Biology Diagram Recall" selected>Biology Diagram Recall</option>
                            <?php else: ?>
                                <option value="Math Calculation Accuracy">Math Calculation Accuracy</option>
                            <?php endif; ?>
                            <option value="Full Rehearsal Mock">Full Rehearsal Mock</option>
                        </select>
                    </div>
                    <div class="cnm-rise-form-group cnm-rise-col-quarter">
                        <label for="cnmHandoffDate" class="cnm-rise-label">Target Date</label>
                        <input type="date" id="cnmHandoffDate" name="target_date" class="cnm-rise-input" value="<?php echo esc_attr(date('Y-m-d', strtotime('+1 day'))); ?>">
                    </div>
                </div>
                <div class="cnm-mt-3 cnm-u-flex cnm-u-gap-3 cnm-u-items-center">
                    <button type="button" id="cnmSubmitHandoffBtn" class="cnm-rise-btn cnm-rise-btn-primary">
                        Schedule in REFOCUS Planner
                    </button>
                    <span id="cnmHandoffStatus" class="cnm-rise-status-feedback" role="status" aria-live="polite"></span>
                </div>
            </form>
        <?php endif; ?>

        <!-- List of Linked Tasks -->
        <div class="cnm-u-mt-5">
            <label class="cnm-rise-label">Active Linked Planner Tasks</label>
            <div class="cnm-rise-task-list" id="cnmLinkedTasksList">
                <?php if (!empty($tasks)): ?>
                    <?php foreach ($tasks as $tsk): ?>
                        <div class="cnm-rise-task-item" id="task_<?php echo esc_attr($tsk['task_id']); ?>">
                            <div class="cnm-rise-task-main">
                                <span class="cnm-rise-task-bullet">&#10003;</span>
                                <div>
                                    <strong><?php echo esc_html($tsk['title']); ?></strong>
                                    <div class="cnm-rise-subtle-hint">
                                        Focus: <?php echo esc_html($tsk['focus_area']); ?> · Target Date: <?php echo esc_html($tsk['target_date']); ?>
                                    </div>
                                </div>
                            </div>
                            <span class="cnm-rise-type-pill">REFOCUS Planner</span>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <div class="cnm-rise-empty-state" style="padding: 20px; <?php echo !empty($tasks) ? 'display: none;' : ''; ?>" id="cnmEmptyTasksState">
                <p class="cnm-rise-subtle-hint">No tasks linked to the REFOCUS planner yet. Create an action item above after reviewing your debrief.</p>
            </div>
        </div>
    </div>

    <?php if (!$isParent): ?>
    <!-- 60-Second Pre-Exam Tactical Box-Breathing Overlay -->
    <div id="cnmPreExamBreathingModal" class="cnm-rise-calm-overlay" role="dialog" aria-modal="true" aria-labelledby="cnmTacticalCalmTitle">
        <div class="cnm-rise-calm-modal-box">
            <div class="cnm-rise-badge cnm-u-mb-2">60-Second Pre-Exam Reset · 4-4-4-4</div>
            <h2 id="cnmTacticalCalmTitle" class="cnm-mb-2 cnm-fs-2xl cnm-fw-extrabold cnm-u-color-primary">Tactical Box-Breathing Protocol</h2>
            <p class="cnm-rise-subtle-hint cnm-mb-2">
                Put your pen down. Drop your shoulders. Reset pre-exam cortisol before Round 1 begins.
            </p>
            <div id="cnmTacticalRemainingLabel" class="cnm-fs-md cnm-u-font-bold cnm-u-text-gold">60s remaining in protocol</div>

            <div class="cnm-rise-tactical-orb-wrap">
                <div class="cnm-rise-tactical-orb" id="cnmTacticalOrb" aria-live="polite">
                    <span id="cnmTacticalPhase" class="cnm-fs-body cnm-fw-extrabold cnm-u-color-primary">Breathe In</span>
                    <span id="cnmTacticalPhaseSec" class="cnm-fs-3xl cnm-fw-black cnm-text-teal cnm-u-tabular">4s</span>
                </div>
            </div>

            <div class="cnm-u-flex cnm-u-justify-center cnm-gap-2 cnm-u-flex-wrap">
                <button type="button" id="cnmTacticalPauseBtn" class="cnm-rise-btn cnm-rise-btn-secondary cnm-rise-btn-sm">Pause</button>
                <button type="button" id="cnmTacticalCloseBtn" class="cnm-rise-btn cnm-rise-btn-primary cnm-rise-btn-sm">Exit &amp; Ready for Paper &rarr;</button>
            </div>
        </div>
    </div>
    <?php endif; ?>

</div>

<!-- Client Controller Script -->
<?php
$decodedServerTactical = [];
if (!empty($serverTacticalJson) && is_string($serverTacticalJson)) {
    $tmpTactical = json_decode($serverTacticalJson, true);
    if (is_array($tmpTactical)) {
        $decodedServerTactical = $tmpTactical;
    }
}
$riseExamPlanBoot = [
    'isParent'       => !empty($isParent),
    'serverTactical' => $decodedServerTactical,
];
?>
<script id="cnmRiseExamPlanBoot" type="application/json"><?php echo wp_json_encode($riseExamPlanBoot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<?php
if (function_exists('cnm_enqueue_print_script')) {
    cnm_enqueue_print_script('js/rise-widgets.js', 'cnm-rise-widgets');
}
?>

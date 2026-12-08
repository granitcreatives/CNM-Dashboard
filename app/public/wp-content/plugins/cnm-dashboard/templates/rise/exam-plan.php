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
    <div class="cnm-rise-hero" style="margin-top: 20px;">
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
            <div class="cnm-rise-notice-strip cnm-rise-notice-parent" role="note" style="margin-top: 12px; background: rgba(78, 205, 196, 0.1); border-color: rgba(78, 205, 196, 0.3);">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#4ECDC4" stroke-width="2" aria-hidden="true">
                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                    <circle cx="12" cy="12" r="3"></circle>
                </svg>
                <span><strong>Parent / Observer Mode:</strong> You are viewing the student's exam logistics and pacing strategy in read-only mode. Private reflections and active recall cards are protected.</span>
            </div>
        <?php endif; ?>
    </div>

    <!-- Exam Type Switcher -->
    <div class="cnm-rise-exam-switcher" style="margin-top: 20px; display: flex; gap: 10px; align-items: center;">
        <span class="cnm-rise-subtle-hint" style="font-weight: 600;">Active Blueprint:</span>
        <a href="<?php echo esc_url(add_query_arg('exam_type', 'JEE')); ?>" class="cnm-rise-btn cnm-rise-btn-sm <?php echo $examType === 'JEE' ? 'cnm-rise-btn-primary' : ''; ?>">
            JEE (Main / Advanced)
        </a>
        <a href="<?php echo esc_url(add_query_arg('exam_type', 'NEET')); ?>" class="cnm-rise-btn cnm-rise-btn-sm <?php echo $examType === 'NEET' ? 'cnm-rise-btn-primary' : ''; ?>">
            NEET (UG)
        </a>
    </div>

    <!-- 2-Column Operational Grid -->
    <div class="cnm-rise-grid-2col" style="margin-top: 24px;">

        <!-- Left Column: Official Logistics Checklist -->
        <div class="cnm-rise-card" id="cnmLogisticsCard">
            <div class="cnm-rise-card-header">
                <h2 class="cnm-rise-section-title">Official Logistics Checklist</h2>
                <span class="cnm-rise-subtle-hint">NTA / Center Entrance Requirements</span>
            </div>
            <p class="cnm-rise-subtle-hint" style="margin-bottom: 16px;">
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
                    <div style="margin-top: 18px; display: flex; gap: 12px; align-items: center;">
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
            <p class="cnm-rise-subtle-hint" style="margin-bottom: 16px;">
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
            <div style="margin-top: 20px;">
                <div class="cnm-rise-threshold-box">
                    <span class="cnm-rise-meta-label">Skip / Flag Threshold</span>
                    <strong style="color: #F2B84B; font-size: 16px;"><?php echo (int)($strategy['skip_threshold_seconds'] ?? 90); ?> Seconds</strong>
                    <p class="cnm-rise-subtle-hint" style="margin-top: 4px; margin-bottom: 0;">
                        If no clear solution formula or approach crystallizes within <?php echo (int)($strategy['skip_threshold_seconds'] ?? 90); ?>s, flag and advance immediately.
                    </p>
                </div>

                <div style="margin-top: 16px;">
                    <label class="cnm-rise-label">Execution Guardrails</label>
                    <ul class="cnm-rise-syllabus-list" style="padding-left: 20px;">
                        <?php foreach (($strategy['rules'] ?? []) as $r): ?>
                            <li style="margin-bottom: 6px;"><?php echo esc_html($r); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>

            <?php if (!$isParent): ?>
                <div style="margin-top: 20px;">
                    <button type="button" id="cnmOpenStrategyEditBtn" class="cnm-rise-btn cnm-rise-btn-sm">
                        Adjust Strategy &amp; Time Budgets
                    </button>
                    <span id="cnmStrategyStatus" class="cnm-rise-status-feedback" role="status" aria-live="polite"></span>
                </div>
            <?php endif; ?>
        </div>

    </div>

    <!-- 180-Minute 3-Round Paper Execution Blueprint -->
    <div class="cnm-rise-card" style="margin-top: 24px;" id="cnmRiseThreeRoundCard">
        <div class="cnm-rise-card-header">
            <div>
                <div class="cnm-rise-badge" style="margin-bottom: 6px;">180-Minute 3-Round Execution Blueprint</div>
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
        <div style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center; margin-bottom: 6px;">
            <span class="cnm-rise-subtle-hint" style="font-weight: 700;">Presets:</span>
            <button type="button" class="cnm-rise-quad-pill-btn is-selected cnm-round-preset-btn" data-r1="55" data-r2="85">Balanced (55 / 85 / 40m)</button>
            <button type="button" class="cnm-rise-quad-pill-btn cnm-round-preset-btn" data-r1="45" data-r2="95">Deep Round-2 (45 / 95 / 40m)</button>
            <button type="button" class="cnm-rise-quad-pill-btn cnm-round-preset-btn" data-r1="65" data-r2="80">High-Accuracy Sweep (65 / 80 / 35m)</button>
        </div>

        <!-- Live 180-Minute Stacked Budget Bar -->
        <div class="cnm-rise-rounds-bar" aria-label="180-Minute 3-Round Time Allocation Bar">
            <div class="cnm-rise-round-seg cnm-rise-round-seg-1" id="cnmRound1Bar" style="width: 30.6%;">R1: 55m</div>
            <div class="cnm-rise-round-seg cnm-rise-round-seg-2" id="cnmRound2Bar" style="width: 47.2%;">R2: 85m</div>
            <div class="cnm-rise-round-seg cnm-rise-round-seg-3" id="cnmRound3Bar" style="width: 22.2%;">R3: 40m</div>
        </div>
        <div style="display: flex; justify-content: space-between; font-size: 12px; color: #8E9CAE; flex-wrap: wrap; gap: 8px;">
            <span>Total Paper Budget: <strong style="color: #F4F7FC;">180 / 180 mins</strong></span>
            <span id="cnmRoundBufferStatus" style="color: #4ECDC4; font-weight: 700;">Healthy 40m verification buffer locked.</span>
        </div>

        <div class="cnm-rise-rounds-grid">
            <div class="cnm-rise-round-card">
                <div class="cnm-rise-slider-head">
                    <span class="cnm-rise-slider-title" style="color: #4ECDC4;">Round 1: High-Confidence Sprints</span>
                    <span class="cnm-rise-slider-readout" id="cnmRound1Readout" style="color: #4ECDC4; border-color: rgba(78,205,196,0.35); background: rgba(78,205,196,0.12);">55m</span>
                </div>
                <input type="range" id="cnmRound1Slider" class="cnm-rise-range" min="30" max="90" step="5" value="55" <?php disabled($isParent); ?> aria-label="Round 1 minutes">
                <p class="cnm-rise-subtle-hint" style="margin: 4px 0 0;">Sweep all sections for direct sitters (&lt;60s/Q). Lock momentum early.</p>
            </div>

            <div class="cnm-rise-round-card">
                <div class="cnm-rise-slider-head">
                    <span class="cnm-rise-slider-title" style="color: #F2B84B;">Round 2: Calculated Multi-Concept</span>
                    <span class="cnm-rise-slider-readout" id="cnmRound2Readout">85m</span>
                </div>
                <input type="range" id="cnmRound2Slider" class="cnm-rise-range" min="40" max="115" step="5" value="85" <?php disabled($isParent); ?> aria-label="Round 2 minutes">
                <p class="cnm-rise-subtle-hint" style="margin: 4px 0 0;">Solve flagged 2–3 step problems with clean scratchpad pacing.</p>
            </div>

            <div class="cnm-rise-round-card">
                <div class="cnm-rise-slider-head">
                    <span class="cnm-rise-slider-title" style="color: #9D8DF1;">Round 3: Buffer &amp; Verification</span>
                    <span class="cnm-rise-slider-readout" id="cnmRound3Readout" style="color: #9D8DF1; border-color: rgba(157,141,241,0.35); background: rgba(157,141,241,0.12);">40m</span>
                </div>
                <div style="min-height: 44px; display: flex; align-items: center; font-size: 20px; font-weight: 900; color: #F4F7FC;" id="cnmRound3Display">
                    40 mins reserved
                </div>
                <p class="cnm-rise-subtle-hint" style="margin: 4px 0 0;">Verify marked-for-review choices, signs, units &amp; final integer entries.</p>
            </div>
        </div>

        <!-- Negative-Marking Guardrail Checklist -->
        <div style="margin-top: 18px;">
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
                <div class="cnm-rise-badge" style="margin-bottom: 6px; border-color: rgba(78,205,196,0.35); color: #4ECDC4;">Pre-Exam Physiology &amp; Discipline</div>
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
    <div class="cnm-rise-card" style="margin-top: 24px;" id="cnmCalmSection">
        <div class="cnm-rise-card-header">
            <h2 class="cnm-rise-section-title">Non-Clinical Calm &amp; Grounding Protocols</h2>
            <span class="cnm-rise-subtle-hint">Pre-exam physiological regulation with pause and exit controls</span>
        </div>

        <?php if ($isParent): ?>
            <div class="cnm-rise-privacy-alert">
                <span class="cnm-rise-privacy-tag">[Private to student]</span>
                <p class="cnm-rise-subtle-hint" style="margin-top: 6px;">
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
                        <button type="button" id="cnmPauseBreathingBtn" class="cnm-rise-btn" style="display: none;">
                            Pause
                        </button>
                        <button type="button" id="cnmExitBreathingBtn" class="cnm-rise-btn cnm-rise-btn-secondary" style="display: none;">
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

                    <div class="cnm-rise-protocol-card" style="margin-top: 14px;">
                        <h4 class="cnm-rise-protocol-title">3-Breath Panic Reset Trigger</h4>
                        <p class="cnm-rise-subtle-hint" style="margin-bottom: 0;">
                            If heart rate spikes or blankness occurs: <strong>Put pen down completely</strong>. Lean back firmly against the chair. Close eyes and take 3 deep belly breaths before touching the question again.
                        </p>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Authored Active Recall Cards -->
    <div class="cnm-rise-card" style="margin-top: 24px;" id="cnmRecallSection">
        <div class="cnm-rise-card-header">
            <h2 class="cnm-rise-section-title">Authored Active Recall Checkpoints</h2>
            <span class="cnm-rise-subtle-hint">High-frequency formula verification before stepping into center</span>
        </div>

        <?php if ($isParent): ?>
            <div class="cnm-rise-privacy-alert">
                <span class="cnm-rise-privacy-tag">[Private to student]</span>
                <p class="cnm-rise-subtle-hint" style="margin-top: 6px;">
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
                        <div class="cnm-rise-recall-solution-wrap" id="sol_<?php echo esc_attr($rc['id']); ?>" style="display: none;">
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
    <div class="cnm-rise-card" style="margin-top: 24px;" id="cnmPlannerHandoffSection">
        <div class="cnm-rise-card-header">
            <h2 class="cnm-rise-section-title">REFOCUS Planner Integration</h2>
            <span class="cnm-rise-subtle-hint">Turn rehearsal insights into scheduled focus sessions</span>
        </div>
        <p class="cnm-rise-lead" style="font-size: 14px; margin-bottom: 20px;">
            Bridge your rehearsal performance directly into the REFOCUS daily and weekly study planner.
            Schedule revision drills for identified time-traps or high-error syllabus areas.
        </p>

        <?php if (!$isParent): ?>
            <!-- Add Task Form -->
            <form id="cnmPlannerHandoffForm" onsubmit="return false;" style="background: rgba(14, 25, 45, 0.6); padding: 18px; border-radius: 8px; border: 1px solid rgba(255, 255, 255, 0.08);">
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
                <div style="margin-top: 14px; display: flex; gap: 12px; align-items: center;">
                    <button type="button" id="cnmSubmitHandoffBtn" class="cnm-rise-btn cnm-rise-btn-primary">
                        Schedule in REFOCUS Planner
                    </button>
                    <span id="cnmHandoffStatus" class="cnm-rise-status-feedback" role="status" aria-live="polite"></span>
                </div>
            </form>
        <?php endif; ?>

        <!-- List of Linked Tasks -->
        <div style="margin-top: 20px;">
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
            <div class="cnm-rise-badge" style="margin-bottom: 8px;">60-Second Pre-Exam Reset · 4-4-4-4</div>
            <h2 id="cnmTacticalCalmTitle" style="margin: 0 0 6px; font-size: 22px; font-weight: 800; color: #F4F7FC;">Tactical Box-Breathing Protocol</h2>
            <p class="cnm-rise-subtle-hint" style="margin: 0 0 10px;">
                Put your pen down. Drop your shoulders. Reset pre-exam cortisol before Round 1 begins.
            </p>
            <div style="font-size: 13px; font-weight: 700; color: #F2B84B;" id="cnmTacticalRemainingLabel">60s remaining in protocol</div>

            <div class="cnm-rise-tactical-orb-wrap">
                <div class="cnm-rise-tactical-orb" id="cnmTacticalOrb" aria-live="polite">
                    <span id="cnmTacticalPhase" style="font-size: 15px; font-weight: 800; color: #F4F7FC;">Breathe In</span>
                    <span id="cnmTacticalPhaseSec" style="font-size: 26px; font-weight: 900; color: #4ECDC4; font-variant-numeric: tabular-nums;">4s</span>
                </div>
            </div>

            <div style="display: flex; justify-content: center; gap: 10px; flex-wrap: wrap;">
                <button type="button" id="cnmTacticalPauseBtn" class="cnm-rise-btn cnm-rise-btn-secondary cnm-rise-btn-sm">Pause</button>
                <button type="button" id="cnmTacticalCloseBtn" class="cnm-rise-btn cnm-rise-btn-primary cnm-rise-btn-sm">Exit &amp; Ready for Paper &rarr;</button>
            </div>
        </div>
    </div>
    <?php endif; ?>

</div>

<!-- Client Controller Script -->
<script>
(function() {
    const root = document.getElementById('cnm-rise-exam-plan-root');
    if (!root) return;

    const studentId = parseInt(root.getAttribute('data-student-id'), 10) || 0;
    let planVersion = parseInt(root.getAttribute('data-plan-version'), 10) || 1;
    const examType = root.getAttribute('data-exam-type') || 'JEE';
    const isParent = <?php echo $isParent ? 'true' : 'false'; ?>;

    // -------------------------------------------------------------------------
    // 1. Logistics Checklist Saving & Version-Guarded Draft Persistence
    // -------------------------------------------------------------------------
    const saveLogisticsBtn = document.getElementById('cnmSaveLogisticsBtn');
    const logisticsStatus = document.getElementById('cnmLogisticsStatus');
    const checklistStorageKey = 'cnm_rise_checklist_' + studentId + '_' + examType;
    const logisticsCheckboxes = document.querySelectorAll('.cnm-logistics-item-chk');
    let pendingLogisticsActionId = null;

    // Only restore unsaved local draft if its planVersion matches current server planVersion (never overwrite newer server state)
    try {
        const savedChecklist = localStorage.getItem(checklistStorageKey);
        if (savedChecklist) {
            const parsed = JSON.parse(savedChecklist);
            if (parsed && parsed.dirty === true && parseInt(parsed.version, 10) === planVersion && parsed.items && typeof parsed.items === 'object') {
                logisticsCheckboxes.forEach(chk => {
                    const id = chk.getAttribute('data-id');
                    if (id && parsed.items[id] !== undefined) {
                        chk.checked = !!parsed.items[id];
                        const label = chk.closest('label');
                        const text = label ? label.querySelector('.cnm-rise-chk-text') : null;
                        if (text) {
                            text.classList.toggle('checked-item', chk.checked);
                        }
                    }
                });
            }
        }
    } catch(e) {}

    logisticsCheckboxes.forEach(chk => {
        chk.addEventListener('change', function() {
            if (isParent) return;
            pendingLogisticsActionId = null;
            const state = {};
            logisticsCheckboxes.forEach(c => {
                const id = c.getAttribute('data-id');
                if (id) state[id] = c.checked;
            });
            try { localStorage.setItem(checklistStorageKey, JSON.stringify({ version: planVersion, dirty: true, items: state })); } catch(e) {}
            const label = chk.closest('label');
            const text = label ? label.querySelector('.cnm-rise-chk-text') : null;
            if (text) {
                text.classList.toggle('checked-item', chk.checked);
            }
        });
    });

    if (saveLogisticsBtn && !isParent) {
        saveLogisticsBtn.addEventListener('click', async function() {
            const checkboxes = document.querySelectorAll('.cnm-logistics-item-chk');
            const checklist = [];
            checkboxes.forEach(chk => {
                checklist.push({
                    id: chk.getAttribute('data-id'),
                    label: chk.closest('label').querySelector('.cnm-rise-chk-text').textContent.trim(),
                    checked: chk.checked,
                    category: chk.getAttribute('data-category') || 'logistics'
                });
            });

            saveLogisticsBtn.disabled = true;
            if (logisticsStatus) logisticsStatus.textContent = 'Saving checklist...';

            if (!pendingLogisticsActionId) {
                pendingLogisticsActionId = 'log_' + Date.now() + '_' + Math.random().toString(36).substring(2, 10);
            }
            const actionId = pendingLogisticsActionId;

            const headers = {
                'Content-Type': 'application/json',
                'X-Action-ID': actionId,
                'X-Expected-Revision': planVersion.toString()
            };
            if (window.wpApiSettings && window.wpApiSettings.nonce) {
                headers['X-WP-Nonce'] = window.wpApiSettings.nonce;
            }

            try {
                const res = await fetch('/wp-json/cnm-dashboard/v1/rise/exam-plan/logistics', {
                    method: 'POST',
                    headers: headers,
                    body: JSON.stringify({
                        student_id: studentId,
                        exam_type: examType,
                        checklist: checklist
                    })
                });

                const data = await res.json();
                if (res.ok && data.status === 'success') {
                    pendingLogisticsActionId = null;
                    if (logisticsStatus) {
                        logisticsStatus.style.color = '#4ECDC4';
                        logisticsStatus.textContent = 'Checklist saved successfully.';
                    }
                    if (data.data && data.data.plan && data.data.plan.version !== undefined) {
                        planVersion = parseInt(data.data.plan.version, 10);
                        root.setAttribute('data-plan-version', planVersion.toString());
                    }
                    try { localStorage.removeItem(checklistStorageKey); } catch(e) {}
                } else if (res.status === 409) {
                    const serverVer = (data && data.data && (data.data.current_version || (data.data.plan && data.data.plan.version)));
                    if (serverVer !== undefined && serverVer !== null) {
                        planVersion = parseInt(serverVer, 10);
                        root.setAttribute('data-plan-version', planVersion.toString());
                    }
                    pendingLogisticsActionId = null;
                    if (logisticsStatus) {
                        logisticsStatus.style.color = '#F59E0B';
                        logisticsStatus.textContent = 'Plan was updated in another tab (synced to v' + planVersion + '). Click Save again to apply.';
                    }
                } else {
                    if (logisticsStatus) {
                        logisticsStatus.style.color = '#FF6B6B';
                        logisticsStatus.textContent = (data && data.message) ? data.message : 'Error saving checklist.';
                    }
                }
            } catch (err) {
                if (logisticsStatus) {
                    logisticsStatus.style.color = '#FF6B6B';
                    logisticsStatus.textContent = 'Network error saving checklist.';
                }
            } finally {
                saveLogisticsBtn.disabled = false;
            }
        });
    }

    // -------------------------------------------------------------------------
    // 2. Interactive 4-4-4-4 Box Breathing Widget with Pause & Exit Controls
    // -------------------------------------------------------------------------
    const orb = document.getElementById('cnmBreathingOrb');
    const phaseEl = document.getElementById('cnmOrbPhase');
    const countEl = document.getElementById('cnmOrbCount');
    const startBreathingBtn = document.getElementById('cnmStartBreathingBtn');
    const pauseBreathingBtn = document.getElementById('cnmPauseBreathingBtn');
    const exitBreathingBtn = document.getElementById('cnmExitBreathingBtn');

    let breathingInterval = null;
    let breathingPhase = 0; // 0: inhale, 1: hold_full, 2: exhale, 3: hold_empty
    let secondsLeft = 4;
    let isPaused = false;

    const phases = [
        { name: 'Inhale Slowly', class: 'phase-inhale' },
        { name: 'Hold Full', class: 'phase-hold' },
        { name: 'Exhale Steadily', class: 'phase-exhale' },
        { name: 'Hold Empty', class: 'phase-hold-empty' }
    ];

    function updateBreathingDisplay() {
        if (!phaseEl || !countEl || !orb) return;
        const cur = phases[breathingPhase];
        phaseEl.textContent = cur.name;
        countEl.textContent = secondsLeft + 's';

        orb.className = 'cnm-rise-breathing-orb ' + cur.class;
    }

    function tickBreathing() {
        if (isPaused) return;

        secondsLeft--;
        if (secondsLeft <= 0) {
            breathingPhase = (breathingPhase + 1) % 4;
            secondsLeft = 4;
        }
        updateBreathingDisplay();
    }

    if (startBreathingBtn) {
        startBreathingBtn.addEventListener('click', function() {
            if (isPaused) {
                isPaused = false;
                startBreathingBtn.style.display = 'none';
                pauseBreathingBtn.style.display = 'inline-flex';
                return;
            }

            breathingPhase = 0;
            secondsLeft = 4;
            isPaused = false;
            updateBreathingDisplay();

            clearInterval(breathingInterval);
            breathingInterval = setInterval(tickBreathing, 1000);

            startBreathingBtn.style.display = 'none';
            pauseBreathingBtn.style.display = 'inline-flex';
            exitBreathingBtn.style.display = 'inline-flex';
        });
    }

    if (pauseBreathingBtn) {
        pauseBreathingBtn.addEventListener('click', function() {
            isPaused = true;
            if (phaseEl) phaseEl.textContent = 'Paused';
            pauseBreathingBtn.style.display = 'none';
            startBreathingBtn.textContent = 'Resume Breathing';
            startBreathingBtn.style.display = 'inline-flex';
        });
    }

    if (exitBreathingBtn) {
        exitBreathingBtn.addEventListener('click', function() {
            clearInterval(breathingInterval);
            breathingInterval = null;
            isPaused = false;
            breathingPhase = 0;
            secondsLeft = 4;

            if (phaseEl) phaseEl.textContent = 'Ready';
            if (countEl) countEl.textContent = '4s';
            if (orb) orb.className = 'cnm-rise-breathing-orb';

            startBreathingBtn.textContent = 'Start Breathing Sequence';
            startBreathingBtn.style.display = 'inline-flex';
            pauseBreathingBtn.style.display = 'none';
            exitBreathingBtn.style.display = 'none';
        });
    }

    // -------------------------------------------------------------------------
    // 3. Solution Reveal for Active Recall Cards
    // -------------------------------------------------------------------------
    document.querySelectorAll('.cnm-toggle-solution-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const targetId = btn.getAttribute('data-target');
            const target = document.getElementById(targetId);
            if (!target) return;

            if (target.style.display === 'none' || target.style.display === '') {
                target.style.display = 'block';
                btn.textContent = 'Hide Solution';
            } else {
                target.style.display = 'none';
                btn.textContent = 'Reveal Solution';
            }
        });
    });

    // -------------------------------------------------------------------------
    // 4. REFOCUS Planner Handoff Form
    // -------------------------------------------------------------------------
    const handoffBtn = document.getElementById('cnmSubmitHandoffBtn');
    const handoffStatus = document.getElementById('cnmHandoffStatus');
    const handoffTitle = document.getElementById('cnmHandoffTitle');
    const handoffFocus = document.getElementById('cnmHandoffFocus');
    const handoffDate = document.getElementById('cnmHandoffDate');
    const tasksList = document.getElementById('cnmLinkedTasksList');
    const emptyTasks = document.getElementById('cnmEmptyTasksState');

    if (handoffBtn && !isParent) {
        handoffBtn.addEventListener('click', async function() {
            const title = handoffTitle ? handoffTitle.value.trim() : '';
            if (!title) {
                if (handoffStatus) {
                    handoffStatus.style.color = '#FF6B6B';
                    handoffStatus.textContent = 'Task title is required.';
                }
                return;
            }

            const focus = handoffFocus ? handoffFocus.value : 'General Exam Prep';
            const targetDate = handoffDate ? handoffDate.value : '';

            handoffBtn.disabled = true;
            if (handoffStatus) handoffStatus.textContent = 'Scheduling in REFOCUS planner...';

            const handoffKey = title + '|' + focus + '|' + targetDate;
            if (!handoffBtn.dataset.pendingActionId || handoffBtn.dataset.pendingKey !== handoffKey) {
                handoffBtn.dataset.pendingKey = handoffKey;
                handoffBtn.dataset.pendingActionId = 'tsk_' + Date.now() + '_' + Math.random().toString(36).substring(2, 10);
            }
            const actionId = handoffBtn.dataset.pendingActionId;

            const headers = {
                'Content-Type': 'application/json',
                'X-Action-ID': actionId,
                'X-Expected-Revision': planVersion.toString()
            };
            if (window.wpApiSettings && window.wpApiSettings.nonce) {
                headers['X-WP-Nonce'] = window.wpApiSettings.nonce;
            }

            try {
                const res = await fetch('/wp-json/cnm-dashboard/v1/rise/exam-plan/planner-handoff', {
                    method: 'POST',
                    headers: headers,
                    body: JSON.stringify({
                        student_id: studentId,
                        exam_type: examType,
                        task: {
                            title: title,
                            focus_area: focus,
                            target_date: targetDate
                        }
                    })
                });

                const data = await res.json();
                if (res.ok && data.status === 'success') {
                    delete handoffBtn.dataset.pendingActionId;
                    delete handoffBtn.dataset.pendingKey;
                    if (handoffStatus) {
                        handoffStatus.style.color = '#4ECDC4';
                        handoffStatus.textContent = 'Scheduled in REFOCUS planner!';
                    }
                    if (handoffTitle) handoffTitle.value = '';

                    if (data.data && data.data.plan && data.data.plan.version !== undefined) {
                        planVersion = parseInt(data.data.plan.version, 10);
                        root.setAttribute('data-plan-version', planVersion.toString());
                    }

                    // Dynamically prepend new task to list using safe DOM nodes (no innerHTML interpolation)
                    if (emptyTasks) emptyTasks.style.display = 'none';
                    if (tasksList && data.data && data.data.task) {
                        const t = data.data.task;
                        const item = document.createElement('div');
                        item.className = 'cnm-rise-task-item';
                        item.id = 'task_' + String(t.task_id || '');

                        const mainDiv = document.createElement('div');
                        mainDiv.className = 'cnm-rise-task-main';

                        const bullet = document.createElement('span');
                        bullet.className = 'cnm-rise-task-bullet';
                        bullet.textContent = '\u2713';

                        const textWrap = document.createElement('div');
                        const titleStrong = document.createElement('strong');
                        titleStrong.textContent = String(t.title || '');
                        const hintDiv = document.createElement('div');
                        hintDiv.className = 'cnm-rise-subtle-hint';
                        hintDiv.textContent = 'Focus: ' + String(t.focus_area || '') + ' \u00b7 Target Date: ' + String(t.target_date || '');

                        textWrap.appendChild(titleStrong);
                        textWrap.appendChild(hintDiv);
                        mainDiv.appendChild(bullet);
                        mainDiv.appendChild(textWrap);

                        const pill = document.createElement('span');
                        pill.className = 'cnm-rise-type-pill';
                        pill.textContent = 'REFOCUS Planner';

                        item.appendChild(mainDiv);
                        item.appendChild(pill);
                        tasksList.insertBefore(item, tasksList.firstChild);
                    }
                } else if (res.status === 409) {
                    const serverVer = (data && data.data && (data.data.current_version || (data.data.plan && data.data.plan.version)));
                    if (serverVer !== undefined && serverVer !== null) {
                        planVersion = parseInt(serverVer, 10);
                        root.setAttribute('data-plan-version', planVersion.toString());
                    }
                    delete handoffBtn.dataset.pendingActionId;
                    if (handoffStatus) {
                        handoffStatus.style.color = '#F59E0B';
                        handoffStatus.textContent = 'Plan was updated in another tab (synced to v' + planVersion + '). Click Schedule again to apply.';
                    }
                } else {
                    if (handoffStatus) {
                        handoffStatus.style.color = '#FF6B6B';
                        handoffStatus.textContent = (data && data.message) ? data.message : 'Error scheduling planner task.';
                    }
                }
            } catch (err) {
                if (handoffStatus) {
                    handoffStatus.style.color = '#FF6B6B';
                    handoffStatus.textContent = 'Network error scheduling task.';
                }
            } finally {
                handoffBtn.disabled = false;
            }
        });
    }

    // -------------------------------------------------------------------------
    // 5. Interactive 180-Minute 3-Round Time Allocator
    // -------------------------------------------------------------------------
    const r1Slider = document.getElementById('cnmRound1Slider');
    const r2Slider = document.getElementById('cnmRound2Slider');
    const r1Readout = document.getElementById('cnmRound1Readout');
    const r2Readout = document.getElementById('cnmRound2Readout');
    const r3Readout = document.getElementById('cnmRound3Readout');
    const r3Display = document.getElementById('cnmRound3Display');
    const r1Bar = document.getElementById('cnmRound1Bar');
    const r2Bar = document.getElementById('cnmRound2Bar');
    const r3Bar = document.getElementById('cnmRound3Bar');
    const bufferStatusEl = document.getElementById('cnmRoundBufferStatus');

    function updateThreeRoundBudget(changedSlider) {
        if (!r1Slider || !r2Slider) return;
        let r1 = parseInt(r1Slider.value, 10) || 55;
        let r2 = parseInt(r2Slider.value, 10) || 85;
        if (r1 + r2 > 170) {
            if (changedSlider === 'r1') {
                r2 = 170 - r1;
                r2Slider.value = String(r2);
            } else {
                r1 = 170 - r2;
                r1Slider.value = String(r1);
            }
        }
        const r3 = Math.max(10, 180 - r1 - r2);
        if (r1Readout) r1Readout.textContent = r1 + 'm';
        if (r2Readout) r2Readout.textContent = r2 + 'm';
        if (r3Readout) r3Readout.textContent = r3 + 'm';
        if (r3Display) r3Display.textContent = r3 + ' mins reserved';

        if (r1Bar) {
            r1Bar.style.width = ((r1 / 180) * 100).toFixed(1) + '%';
            r1Bar.textContent = 'R1: ' + r1 + 'm';
        }
        if (r2Bar) {
            r2Bar.style.width = ((r2 / 180) * 100).toFixed(1) + '%';
            r2Bar.textContent = 'R2: ' + r2 + 'm';
        }
        if (r3Bar) {
            r3Bar.style.width = ((r3 / 180) * 100).toFixed(1) + '%';
            r3Bar.textContent = 'R3: ' + r3 + 'm';
        }
        if (bufferStatusEl) {
            if (r3 < 20) {
                bufferStatusEl.style.color = '#F59E0B';
                bufferStatusEl.textContent = 'Tight ' + r3 + 'm buffer — leave at least 20m for verification & mark checks.';
            } else {
                bufferStatusEl.style.color = '#4ECDC4';
                bufferStatusEl.textContent = 'Healthy ' + r3 + 'm verification buffer locked.';
            }
        }
    }

    const threeRoundKey = 'cnm_rise_three_round_budget_' + studentId + '_' + examType;
    const guardrailsKey = 'cnm_rise_guardrails_' + studentId + '_' + examType;
    const serverTactical = <?php echo $serverTacticalJson ?: '{}'; ?>;
    const guardrailChecks = Array.from(document.querySelectorAll('.cnm-rise-guardrail-chk'));
    let tacticalSaveTimer = null;
    let pendingTacticalActionId = null;

    function collectThreeRoundBudget() {
        const r1 = r1Slider ? (parseInt(r1Slider.value, 10) || 55) : 55;
        const r2 = r2Slider ? (parseInt(r2Slider.value, 10) || 85) : 85;
        const r3 = Math.max(10, 180 - r1 - r2);
        return { r1: r1, r2: r2, r3: r3 };
    }

    function collectGuardrails() {
        const out = {};
        guardrailChecks.forEach(chk => {
            const gid = chk.getAttribute('data-guardrail-id');
            if (gid) out[gid] = !!chk.checked;
        });
        return out;
    }

    function collectReadinessChecklist() {
        const out = {};
        document.querySelectorAll('.cnm-rise-bio-chk').forEach(chk => {
            const rid = chk.getAttribute('data-readiness-id');
            if (rid) out[rid] = !!chk.checked;
        });
        return out;
    }

    async function syncTacticalStateToServer(immediate) {
        if (isParent) return;
        const runSync = async () => {
            if (!pendingTacticalActionId) {
                pendingTacticalActionId = 'tac_' + Date.now() + '_' + Math.random().toString(36).substring(2, 10);
            }
            const actionId = pendingTacticalActionId;
            const headers = {
                'Content-Type': 'application/json',
                'X-Action-ID': actionId,
                'X-Expected-Revision': planVersion.toString()
            };
            if (window.wpApiSettings && window.wpApiSettings.nonce) {
                headers['X-WP-Nonce'] = window.wpApiSettings.nonce;
            }
            try {
                const res = await fetch('/wp-json/cnm-dashboard/v1/rise/exam-plan/tactical-state', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: headers,
                    body: JSON.stringify({
                        student_id: studentId,
                        exam_type: examType,
                        three_round_budget: collectThreeRoundBudget(),
                        guardrails: collectGuardrails(),
                        readiness_checklist: collectReadinessChecklist(),
                        action_id: actionId,
                        expected_revision: planVersion
                    })
                });
                const data = await res.json().catch(() => ({}));
                if (res.ok && data.status === 'success') {
                    pendingTacticalActionId = null;
                    if (data.data && data.data.plan && data.data.plan.version !== undefined) {
                        planVersion = parseInt(data.data.plan.version, 10);
                        root.setAttribute('data-plan-version', planVersion.toString());
                    }
                } else if (res.status === 409) {
                    const serverVer = (data && data.data && (data.data.current_version || (data.data.plan && data.data.plan.version)));
                    if (serverVer !== undefined && serverVer !== null) {
                        planVersion = parseInt(serverVer, 10);
                        root.setAttribute('data-plan-version', planVersion.toString());
                    }
                    pendingTacticalActionId = null;
                }
            } catch (e) {
                // Keep versioned localStorage draft for offline/retry fallback
            }
        };
        if (tacticalSaveTimer) clearTimeout(tacticalSaveTimer);
        if (immediate) {
            runSync();
        } else {
            tacticalSaveTimer = setTimeout(runSync, 350);
        }
    }

    function persistThreeRound() {
        if (isParent || !r1Slider || !r2Slider) return;
        pendingTacticalActionId = null;
        try {
            localStorage.setItem(threeRoundKey, JSON.stringify({
                version: planVersion,
                r1: parseInt(r1Slider.value, 10) || 55,
                r2: parseInt(r2Slider.value, 10) || 85
            }));
        } catch(e) {}
        syncTacticalStateToServer(false);
    }

    if (r1Slider && r2Slider) {
        const srvBudget = (serverTactical && serverTactical.three_round_budget) ? serverTactical.three_round_budget : null;
        if (srvBudget && srvBudget.r1 && srvBudget.r2) {
            r1Slider.value = String(srvBudget.r1);
            r2Slider.value = String(srvBudget.r2);
        } else if (!isParent) {
            try {
                const savedThreeRound = localStorage.getItem(threeRoundKey);
                if (savedThreeRound) {
                    const parsed = JSON.parse(savedThreeRound);
                    if (parsed && parsed.r1 && parsed.r2 && (parsed.version === undefined || parseInt(parsed.version, 10) === planVersion)) {
                        r1Slider.value = String(parsed.r1);
                        r2Slider.value = String(parsed.r2);
                    }
                }
            } catch(e) {}
        }

        const srvGuard = (serverTactical && serverTactical.guardrails) ? serverTactical.guardrails : null;
        let fallbackGuard = null;
        if (!srvGuard || Object.keys(srvGuard).length === 0) {
            try {
                const rawGuard = localStorage.getItem(guardrailsKey);
                if (rawGuard) {
                    const parsedGuard = JSON.parse(rawGuard);
                    if (parsedGuard && (parsedGuard.version === undefined || parseInt(parsedGuard.version, 10) === planVersion)) {
                        fallbackGuard = parsedGuard.items || parsedGuard;
                    }
                }
            } catch(e) {}
        }
        guardrailChecks.forEach(chk => {
            const gid = chk.getAttribute('data-guardrail-id');
            if (gid && srvGuard && srvGuard[gid] !== undefined) {
                chk.checked = !!srvGuard[gid];
            } else if (gid && fallbackGuard && fallbackGuard[gid] !== undefined) {
                chk.checked = !!fallbackGuard[gid];
            }
            chk.addEventListener('change', function() {
                if (isParent) return;
                pendingTacticalActionId = null;
                try { localStorage.setItem(guardrailsKey, JSON.stringify({ version: planVersion, items: collectGuardrails() })); } catch(e) {}
                syncTacticalStateToServer(true);
            });
        });

        r1Slider.addEventListener('input', () => {
            if (isParent) return;
            updateThreeRoundBudget('r1');
            persistThreeRound();
        });
        r2Slider.addEventListener('input', () => {
            if (isParent) return;
            updateThreeRoundBudget('r2');
            persistThreeRound();
        });
        document.querySelectorAll('.cnm-round-preset-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                if (isParent) return;
                document.querySelectorAll('.cnm-round-preset-btn').forEach(b => b.classList.remove('is-selected'));
                this.classList.add('is-selected');
                r1Slider.value = this.getAttribute('data-r1') || '55';
                r2Slider.value = this.getAttribute('data-r2') || '85';
                updateThreeRoundBudget('preset');
                persistThreeRound();
            });
        });
        updateThreeRoundBudget('init');
    }

    // -------------------------------------------------------------------------
    // 6. 60-Second Pre-Exam Tactical Box-Breathing Overlay
    // -------------------------------------------------------------------------
    const openTacticalBtn = document.getElementById('cnmOpenTacticalBreathingBtn');
    const tacticalModal = document.getElementById('cnmPreExamBreathingModal');
    const tacticalOrb = document.getElementById('cnmTacticalOrb');
    const tacticalPhaseEl = document.getElementById('cnmTacticalPhase');
    const tacticalSecEl = document.getElementById('cnmTacticalPhaseSec');
    const tacticalRemEl = document.getElementById('cnmTacticalRemainingLabel');
    const tacticalPauseBtn = document.getElementById('cnmTacticalPauseBtn');
    const tacticalCloseBtn = document.getElementById('cnmTacticalCloseBtn');

    if (openTacticalBtn && tacticalModal && !isParent) {
        let tacTimer = null;
        let tacTotalLeft = 60;
        let tacPaused = false;
        const tacSteps = [
            { label: 'Breathe In', cls: 'phase-in' },
            { label: 'Hold Steady', cls: 'phase-hold' },
            { label: 'Breathe Out', cls: 'phase-out' },
            { label: 'Hold Empty', cls: 'phase-rest' }
        ];
        let tacStepIdx = 0;
        let tacStepSec = 4;

        function renderTacticalState() {
            const st = tacSteps[tacStepIdx];
            if (tacticalPhaseEl) tacticalPhaseEl.textContent = tacPaused ? 'Paused' : st.label;
            if (tacticalSecEl) tacticalSecEl.textContent = tacStepSec + 's';
            if (tacticalOrb) tacticalOrb.className = 'cnm-rise-tactical-orb ' + (tacPaused ? '' : st.cls);
            if (tacticalRemEl) {
                tacticalRemEl.textContent = tacTotalLeft > 0
                    ? (tacTotalLeft + 's remaining in protocol')
                    : 'Protocol Complete — Enter Paper Calm & Sharp';
            }
        }

        function stopTacticalProtocol() {
            clearInterval(tacTimer);
            tacTimer = null;
            tacticalModal.classList.remove('is-open');
            if (openTacticalBtn) openTacticalBtn.focus();
        }

        openTacticalBtn.addEventListener('click', function() {
            // Stop inline breathing timer if running so two timers never run simultaneously
            if (exitBreathingBtn && exitBreathingBtn.style.display !== 'none') {
                exitBreathingBtn.click();
            }
            tacTotalLeft = 60;
            tacPaused = false;
            tacStepIdx = 0;
            tacStepSec = 4;
            if (tacticalPauseBtn) tacticalPauseBtn.textContent = 'Pause';
            tacticalModal.classList.add('is-open');
            renderTacticalState();
            if (tacticalCloseBtn) tacticalCloseBtn.focus();
            clearInterval(tacTimer);
            tacTimer = setInterval(function() {
                if (tacPaused) return;
                if (tacTotalLeft <= 0) {
                    clearInterval(tacTimer);
                    tacTimer = null;
                    renderTacticalState();
                    return;
                }
                tacTotalLeft--;
                tacStepSec--;
                if (tacStepSec <= 0) {
                    tacStepIdx = (tacStepIdx + 1) % 4;
                    tacStepSec = 4;
                }
                renderTacticalState();
            }, 1000);
        });

        if (tacticalPauseBtn) {
            tacticalPauseBtn.addEventListener('click', function() {
                tacPaused = !tacPaused;
                tacticalPauseBtn.textContent = tacPaused ? 'Resume' : 'Pause';
                renderTacticalState();
            });
        }
        if (tacticalCloseBtn) {
            tacticalCloseBtn.addEventListener('click', stopTacticalProtocol);
        }
        tacticalModal.addEventListener('click', function(e) {
            if (e.target === tacticalModal) stopTacticalProtocol();
        });
        document.addEventListener('keydown', function(e) {
            if (!tacticalModal.classList.contains('is-open')) return;
            if (e.key === 'Escape') {
                stopTacticalProtocol();
            } else if (e.key === 'Tab') {
                const focusables = tacticalModal.querySelectorAll('button:not([disabled]), [href], [tabindex]:not([tabindex="-1"])');
                if (focusables.length > 0) {
                    const first = focusables[0];
                    const last = focusables[focusables.length - 1];
                    if (e.shiftKey && document.activeElement === first) {
                        e.preventDefault();
                        last.focus();
                    } else if (!e.shiftKey && document.activeElement === last) {
                        e.preventDefault();
                        first.focus();
                    }
                }
            }
        });
    }

    // -------------------------------------------------------------------------
    // 7. Exam-Day Biological & Tactical Readiness Checklist (localStorage)
    // -------------------------------------------------------------------------
    const bioCard = document.getElementById('cnmExamDayReadinessCard');
    if (bioCard) {
        const bioStorageKey = 'cnm_rise_exam_day_readiness_v1_' + studentId;
        const bioChecks = Array.from(bioCard.querySelectorAll('.cnm-rise-bio-chk'));
        const bioRingCircle = document.getElementById('cnmExamReadinessRingCircle');
        const bioPctEl = document.getElementById('cnmExamReadinessPct');
        const bioCountEl = document.getElementById('cnmExamReadinessCount');
        const bioStatusEl = document.getElementById('cnmExamReadinessStatus');
        const bioResetBtn = document.getElementById('cnmExamReadinessResetBtn');
        const ringCirc = 263.89;

        function loadBioState() {
            try {
                const raw = localStorage.getItem(bioStorageKey);
                return raw ? JSON.parse(raw) : {};
            } catch (e) {
                return {};
            }
        }

        function saveBioState(state) {
            try {
                localStorage.setItem(bioStorageKey, JSON.stringify(state));
            } catch (e) {}
        }

        function renderBioRing() {
            const total = bioChecks.length || 5;
            let checked = 0;
            bioChecks.forEach(chk => {
                const label = chk.closest('.cnm-rise-bio-item');
                if (chk.checked) {
                    checked++;
                    if (label) label.classList.add('is-checked');
                } else if (label) {
                    label.classList.remove('is-checked');
                }
            });
            const pct = Math.round((checked / total) * 100);
            const offset = ringCirc * (1 - checked / total);
            if (bioRingCircle) {
                bioRingCircle.style.strokeDashoffset = offset.toFixed(2);
                bioRingCircle.style.stroke = checked === total ? '#34D399' : (checked >= 3 ? '#F2B84B' : '#4ECDC4');
            }
            if (bioPctEl) bioPctEl.textContent = pct + '%';
            if (bioCountEl) bioCountEl.textContent = checked + ' / ' + total;
            if (bioStatusEl && !isParent) {
                bioStatusEl.textContent = checked === total
                    ? 'All 5 exam-hall protocols calibrated.'
                    : (checked === 0
                        ? 'Tap completed pillars below to calibrate readiness'
                        : (total - checked) + ' remaining pillar(s) to lock protocol');
            }
        }

        const srvReadiness = (serverTactical && serverTactical.readiness_checklist && Object.keys(serverTactical.readiness_checklist).length > 0)
            ? serverTactical.readiness_checklist
            : null;
        const initialBioState = srvReadiness || loadBioState();
        bioChecks.forEach(chk => {
            const id = chk.getAttribute('data-readiness-id');
            if (id && initialBioState && initialBioState[id] === true) {
                chk.checked = true;
            }
            chk.addEventListener('change', function() {
                if (isParent) {
                    chk.checked = !!(initialBioState && initialBioState[id]);
                    return;
                }
                pendingTacticalActionId = null;
                const nextState = {};
                bioChecks.forEach(c => {
                    const cid = c.getAttribute('data-readiness-id');
                    if (cid) nextState[cid] = !!c.checked;
                });
                saveBioState(nextState);
                renderBioRing();
                syncTacticalStateToServer(true);
            });
        });

        if (bioResetBtn && !isParent) {
            bioResetBtn.addEventListener('click', function() {
                pendingTacticalActionId = null;
                bioChecks.forEach(c => { c.checked = false; });
                saveBioState({});
                renderBioRing();
                syncTacticalStateToServer(true);
            });
        }

        renderBioRing();
    }

})();
</script>

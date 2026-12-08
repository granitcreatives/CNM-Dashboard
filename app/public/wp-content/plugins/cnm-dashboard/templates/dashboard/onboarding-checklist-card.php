<?php
/**
 * Component: Student Onboarding & Activation Checklist Card
 *
 * Displays authoritative progress across the 6 journey milestones:
 * Access Granted -> First Login -> Onboarding Submitted -> Diagnostic Completed -> Mentor Assigned -> First Mission
 *
 * Strict invariants:
 * - Shows authoritative completion evidence and timestamps only.
 * - Honestly displays missing evidence notes (zero fabricated timestamps or page-view completions).
 * - Distinguishes operational activation from academic readiness (0.00% Collecting Data).
 * - Provides working next-step links reusing existing onboarding, diagnostic, and mission tools.
 */

$currentStudentId = (int)($dto->studentId ?? $dto->userId ?? get_current_user_id());
if ($currentStudentId <= 0) {
    return;
}

$journeyService = new \CNM\Dashboard\Services\Onboarding\OnboardingJourneyService();
$checklist = $journeyService->getStudentChecklist($currentStudentId);
$milestones = $checklist['milestones'] ?? [];
$completedCount = (int)($checklist['completed_count'] ?? 0);
$totalCount = (int)($checklist['total_milestones'] ?? 6);
$progressPct = round(($completedCount / max(1, $totalCount)) * 100);
$isFullyActivated = !empty($checklist['is_fully_activated']);
$readiness = $checklist['academic_readiness'] ?? [];
?>

<div class="cnm-card cnm-glass-card cnm-col-span-full cnm-u-w-full cnm-border-gold cnm-bg-inset cnm-u-mt-4 cnm-radius-md cnm-p-5" id="studentOnboardingJourneyCard">
    <!-- Header -->
    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-u-gap-3 cnm-border-b cnm-pb-3 cnm-u-mb-4">
        <div class="cnm-u-flex cnm-u-items-center cnm-gap-2">
            <span class="cnm-fs-2xl">🎯</span>
            <div>
                <h3 class="cnm-u-m-0 cnm-fs-lg cnm-u-font-bold cnm-text-bright">Your Getting Started Checklist</h3>
                <span class="cnm-fs-sm cnm-text-muted">Simple setup steps to personalize your study workspace</span>
            </div>
        </div>
        <div class="cnm-u-flex cnm-u-items-center cnm-gap-2">
            <span class="cnm-fs-md cnm-u-font-bold cnm-text-gold"><?php echo (int) $completedCount; ?> / <?php echo (int) $totalCount; ?> Completed (<?php echo (int) $progressPct; ?>%)</span>
            <div class="cnm-w-sm cnm-h-bar cnm-bg-subtle cnm-radius-xs cnm-overflow-hidden">
                <div style="width: <?php echo (int) $progressPct; ?>%; height: 100%; background: linear-gradient(90deg, #f59e0b, #10b981); border-radius: 4px;"></div>
            </div>
        </div>
    </div>

    <!-- Academic Readiness Separation Banner -->
    <div class="cnm-bg-subtle cnm-border cnm-radius-ctrl cnm-pad-input cnm-u-mb-4 cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-gap-2">
        <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2">
            <span class="cnm-fs-base">🔒</span>
            <span class="cnm-fs-sm cnm-u-color-secondary">
                <strong>Academic Readiness Baseline:</strong> <?php echo number_format((float)($readiness['score'] ?? 0), 2); ?>% (<?php echo esc_html($readiness['state'] ?? 'Collecting Data'); ?>) — <?php echo esc_html($readiness['risk_summary'] ?? 'Insufficient evidence'); ?>
            </span>
        </div>
        <span class="cnm-fs-xs cnm-u-color-muted cnm-italic">
            Your setup progress is tracked separately from your academic readiness score.
        </span>
    </div>

    <!-- Milestones Grid -->
    <div class="cnm-u-grid cnm-grid-auto-md cnm-u-gap-3">
        <?php foreach ($milestones as $key => $m): 
            $isDone = !empty($m['completed']);
            $cardBorder = $isDone ? 'rgba(16, 185, 129, 0.3)' : 'rgba(255, 255, 255, 0.1)';
            $cardBg = $isDone ? 'rgba(16, 185, 129, 0.04)' : 'rgba(255, 255, 255, 0.02)';
            $badgeBg = $isDone ? 'rgba(16, 185, 129, 0.2)' : 'rgba(245, 158, 11, 0.15)';
            $badgeColor = $isDone ? '#34d399' : '#f59e0b';
        ?>
        <div style="padding: 14px; border-radius: 8px; border: 1px solid <?php echo esc_attr($cardBorder); ?>; background: <?php echo esc_attr($cardBg); ?>; display: flex; flex-direction: column; justify-content: space-between; gap: 8px;">
            <div>
                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-mb-2">
                    <span class="cnm-fs-md cnm-u-font-bold cnm-text-bright"><?php echo esc_html($m['title']); ?></span>
                    <span style="font-size: 10px; font-weight: 700; padding: 2px 8px; border-radius: 4px; background: <?php echo esc_attr($badgeBg); ?>; color: <?php echo esc_attr($badgeColor); ?>;">
                        <?php echo $isDone ? '✓ Completed' : '⏳ Pending'; ?>
                    </span>
                </div>
                <p class="cnm-mb-2 cnm-fs-sm cnm-text-muted cnm-leading-tight">
                    <?php echo esc_html($m['description']); ?>
                </p>
            </div>

            <div>
                <?php if ($isDone): ?>
                    <div class="cnm-fs-xs cnm-u-color-emerald cnm-fw-medium">
                        <?php if (!empty($m['completed_at'])): ?>
                            Completed: <?php echo esc_html(substr((string)$m['completed_at'], 0, 10)); ?>
                        <?php else: ?>
                            Step completed
                        <?php endif; ?>
                        <?php if ($key === 'diagnostic_completed' && !empty($m['evidence']['score_percentage'])): ?>
                            (Logged Result: <?php echo number_format((float)$m['evidence']['score_percentage'], 1); ?>%<?php echo !empty($m['evidence']['is_manual']) ? ' - Self-Logged' : ''; ?>)
                        <?php elseif ($key === 'onboarding_submitted' && !empty($m['evidence']['target_exam'])): ?>
                            (Exam: <?php echo esc_html($m['evidence']['target_exam']); ?>)
                        <?php endif; ?>
                    </div>
                    <?php if ($key === 'diagnostic_completed'): ?>
                        <div class="cnm-mt-2">
                            <button type="button" id="btnOpenDiagModal" onclick="openDiagResultModal()" class="cnm-btn cnm-u-hidden cnm-u-minh-44 cnm-bg-gold-soft cnm-text-gold cnm-border-warning cnm-pad-input cnm-fs-sm cnm-radius-sm cnm-u-font-semi cnm-u-cursor-pointer">
                                Retry Saved Submission →
                            </button>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="cnm-fs-xs cnm-u-text-error cnm-u-mb-2 cnm-leading-tight">
                        ⚠️ <?php echo esc_html($m['missing_note'] ?? 'Action required.'); ?>
                    </div>
                    <?php if ($key === 'diagnostic_completed'): ?>
                        <div class="cnm-u-flex cnm-u-gap-2 cnm-u-items-center cnm-u-flex-wrap">
                            <button type="button" id="btnOpenDiagModal" onclick="openDiagResultModal()" class="cnm-btn cnm-u-minh-44 cnm-bg-gold cnm-text-gold-ink cnm-border-none cnm-pad-btn cnm-fs-sm cnm-radius-sm cnm-u-font-bold cnm-u-cursor-pointer">
                                Log Diagnostic Result →
                            </button>
                            <a href="<?php echo esc_url(home_url('/dashboard/rise')); ?>" class="cnm-u-iflex cnm-u-items-center cnm-u-minh-44 cnm-px-2 cnm-fs-sm cnm-text-gold cnm-underline">
                                Open RISE Tests
                            </a>
                        </div>
                    <?php elseif ($key === 'first_mission_completed'): ?>
                        <div class="cnm-u-flex cnm-u-gap-2 cnm-u-items-center cnm-u-flex-wrap">
                            <button type="button" id="btnCompleteFirstMission" onclick="completeFirstMissionAction()" class="cnm-btn cnm-u-minh-44 cnm-bg-gold cnm-text-gold-ink cnm-border-none cnm-pad-btn cnm-fs-sm cnm-radius-sm cnm-u-font-bold cnm-u-cursor-pointer">
                                Complete First Mission →
                            </button>
                            <a href="<?php echo esc_url(home_url('/dashboard/refocus/daily-missions')); ?>" class="cnm-u-iflex cnm-u-items-center cnm-u-minh-44 cnm-px-2 cnm-fs-sm cnm-text-gold cnm-underline">
                                Missions View
                            </a>
                        </div>
                    <?php elseif (!empty($m['action_url'])): ?>
                        <a href="<?php echo esc_url(home_url($m['action_url'])); ?>" class="cnm-btn cnm-btn--primary cnm-u-iflex cnm-u-items-center cnm-u-minh-44 cnm-pad-btn cnm-fs-sm cnm-no-underline cnm-radius-sm cnm-u-font-semi">
                            <?php echo esc_html($m['action_label'] ?? 'Take Action →'); ?>
                        </a>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Student-Facing Modal for Logging Diagnostic Result -->
    <div id="diagResultModal" role="dialog" aria-modal="true" aria-labelledby="diagResultModalTitle" class="cnm-u-hidden cnm-fixed cnm-inset-0 cnm-bg-backdrop cnm-z-modal cnm-u-items-center cnm-u-justify-center cnm-blur-sm">
        <div class="cnm-bg-card cnm-border-warning cnm-radius-md cnm-p-6 cnm-max-w-sm cnm-w-full cnm-shadow-md cnm-text-bright">
            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-4 cnm-border-b cnm-pb-2">
                <h3 id="diagResultModalTitle" class="cnm-u-m-0 cnm-fs-lg cnm-u-font-bold cnm-text-gold cnm-u-flex cnm-u-items-center cnm-u-gap-2">
                    <span>📝</span> Log Diagnostic Result
                </h3>
                <button type="button" aria-label="Close" onclick="closeDiagResultModal()" class="cnm-min-w-touch cnm-u-minh-44 cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-bg-transparent cnm-border-none cnm-u-color-muted cnm-fs-2xl cnm-u-cursor-pointer cnm-leading-none">&times;</button>
            </div>
            <p class="cnm-fs-sm cnm-u-color-muted cnm-mt-0 cnm-u-mb-4 cnm-u-leading-14">
                Log your starting practice test score so we can establish a clear study baseline for your plan.
            </p>
            <div id="diagModalAlert" class="cnm-u-hidden cnm-p-2 cnm-radius-sm cnm-fs-sm cnm-u-mb-3"></div>
            <form id="diagResultForm" onsubmit="submitDiagResultForm(event)" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-3">
                <div>
                    <label for="modal_diag_test_name" class="cnm-u-block cnm-fs-xs cnm-u-font-semi cnm-u-color-secondary cnm-u-mb-1">Test Name</label>
                    <input type="text" id="modal_diag_test_name" value="" placeholder="e.g. NEET Baseline Diagnostic" oninput="saveDiagDraft()" required class="cnm-u-w-full cnm-bg-inset cnm-border cnm-text-white cnm-pad-btn-sm cnm-radius-sm cnm-fs-md cnm-box-border">
                </div>
                <div class="cnm-u-grid cnm-grid-3 cnm-gap-2">
                    <div>
                        <label for="modal_diag_source" class="cnm-u-block cnm-fs-xs cnm-u-font-semi cnm-u-color-secondary cnm-u-mb-1">Test Source</label>
                        <select id="modal_diag_source" onchange="saveDiagDraft()" class="cnm-u-w-full cnm-bg-track cnm-border cnm-text-white cnm-pad-btn-sm cnm-radius-sm cnm-fs-md cnm-box-border">
                            <option value="Allen">Allen</option>
                            <option value="Aakash">Aakash</option>
                            <option value="PW">PW</option>
                            <option value="Self Practice">Self Practice</option>
                            <option value="Other">Other Assessment</option>
                        </select>
                    </div>
                    <div>
                        <label for="modal_diag_stream" class="cnm-u-block cnm-fs-xs cnm-u-font-semi cnm-u-color-secondary cnm-u-mb-1">Subject Stream</label>
                        <select id="modal_diag_stream" onchange="saveDiagDraft()" class="cnm-u-w-full cnm-bg-track cnm-border cnm-text-white cnm-pad-btn-sm cnm-radius-sm cnm-fs-md cnm-box-border">
                            <option value="NEET">NEET</option>
                            <option value="JEE">JEE</option>
                        </select>
                    </div>
                    <div>
                        <label for="modal_diag_attempt_date" class="cnm-u-block cnm-fs-xs cnm-u-font-semi cnm-u-color-secondary cnm-u-mb-1">Attempt Date</label>
                        <input type="date" id="modal_diag_attempt_date" oninput="saveDiagDraft()" onchange="saveDiagDraft()" required class="cnm-u-w-full cnm-bg-track cnm-border cnm-text-white cnm-pad-btn-sm cnm-radius-sm cnm-fs-md cnm-box-border">
                    </div>
                </div>
                <div class="cnm-u-grid cnm-grid-3 cnm-gap-2">
                    <div>
                        <label for="modal_diag_physics" class="cnm-u-block cnm-fs-xs cnm-u-font-semi cnm-u-color-secondary cnm-u-mb-1">Physics Marks</label>
                        <input type="number" id="modal_diag_physics" value="" placeholder="0.0" step="any" oninput="saveDiagDraft()" required class="cnm-u-w-full cnm-bg-inset cnm-border cnm-text-white cnm-p-2 cnm-radius-sm cnm-fs-md cnm-box-border">
                    </div>
                    <div>
                        <label for="modal_diag_chemistry" class="cnm-u-block cnm-fs-xs cnm-u-font-semi cnm-u-color-secondary cnm-u-mb-1">Chemistry Marks</label>
                        <input type="number" id="modal_diag_chemistry" value="" placeholder="0.0" step="any" oninput="saveDiagDraft()" required class="cnm-u-w-full cnm-bg-inset cnm-border cnm-text-white cnm-p-2 cnm-radius-sm cnm-fs-md cnm-box-border">
                    </div>
                    <div>
                        <label id="modal_diag_lbl_bio" for="modal_diag_math_bio" class="cnm-u-block cnm-fs-xs cnm-u-font-semi cnm-u-color-secondary cnm-u-mb-1">Biology/Maths Marks</label>
                        <input type="number" id="modal_diag_math_bio" value="" placeholder="0.0" step="any" oninput="saveDiagDraft()" required class="cnm-u-w-full cnm-bg-inset cnm-border cnm-text-white cnm-p-2 cnm-radius-sm cnm-fs-md cnm-box-border">
                    </div>
                </div>
                <div>
                    <label for="modal_diag_max_marks" class="cnm-u-block cnm-fs-xs cnm-u-font-semi cnm-u-color-secondary cnm-u-mb-1">Maximum Score</label>
                    <input type="number" id="modal_diag_max_marks" value="" placeholder="720" step="any" oninput="saveDiagDraft()" required class="cnm-u-w-full cnm-bg-inset cnm-border cnm-text-white cnm-pad-btn-sm cnm-radius-sm cnm-fs-md cnm-box-border">
                </div>
                <div class="cnm-u-flex cnm-u-justify-end cnm-gap-2 cnm-mt-2 cnm-u-flex-wrap">
                    <button type="button" id="btnAbandonDiagDraft" onclick="abandonDiagDraft()" class="cnm-btn cnm-u-minh-44 cnm-bg-error-soft cnm-text-error cnm-border-error cnm-pad-input cnm-radius-sm cnm-fs-sm cnm-u-cursor-pointer cnm-u-hidden">Abandon Draft / Reset</button>
                    <button type="button" onclick="closeDiagResultModal()" class="cnm-btn cnm-u-minh-44 cnm-bg-subtle cnm-text-white cnm-border cnm-pad-btn cnm-radius-sm cnm-fs-sm cnm-u-cursor-pointer">Cancel</button>
                    <button type="submit" id="btnSubmitDiagResult" class="cnm-btn cnm-u-minh-44 cnm-bg-gold cnm-text-gold-ink cnm-border-none cnm-pad-btn cnm-radius-sm cnm-fs-sm cnm-u-font-bold cnm-u-cursor-pointer">Save Logged Diagnostic Result</button>
                </div>
            </form>
        </div>
    </div>

    <script type="application/json" id="cnmOnboardingChecklistCfgJson"><?php echo wp_json_encode([
        'studentId' => (int) $currentStudentId,
        'nonce'     => wp_create_nonce('wp_rest'),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
    <?php cnm_enqueue_print_script('js/public-chrome.js', 'cnm-public-chrome-js', [], false, true); ?>
</div>

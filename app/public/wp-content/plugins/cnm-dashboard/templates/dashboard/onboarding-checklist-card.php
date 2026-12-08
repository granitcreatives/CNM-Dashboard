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

<div class="cnm-card cnm-glass-card cnm-s-gc-span-2 cnm-u-w-full cnm-s-b-1px-solid-rgba-212-175-55-0p3 cnm-s-bg-rgba-15-23-42-0p6 cnm-u-mt-4 cnm-s-rad-12px cnm-s-p-20px" id="studentOnboardingJourneyCard">
    <!-- Header -->
    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-u-gap-3 cnm-s-bb-1px-solid-rgba-255-255-255-0p08 cnm-s-pb-14px cnm-u-mb-4">
        <div class="cnm-u-flex cnm-u-items-center cnm-s-g-10px">
            <span class="cnm-s-fs-22px">🎯</span>
            <div>
                <h3 class="cnm-u-m-0 cnm-s-fs-17px cnm-u-font-bold cnm-s-c-text-primary-ink-bright">Your Getting Started Checklist</h3>
                <span class="cnm-s-fs-12px cnm-s-c-text-muted-ink-muted">Simple setup steps to personalize your study workspace</span>
            </div>
        </div>
        <div class="cnm-u-flex cnm-u-items-center cnm-s-g-10px">
            <span class="cnm-s-fs-13px cnm-u-font-bold cnm-s-c-primary-gold-amber"><?php echo (int) $completedCount; ?> / <?php echo (int) $totalCount; ?> Completed (<?php echo (int) $progressPct; ?>%)</span>
            <div class="cnm-s-w-120px cnm-s-h-8px cnm-s-bg-rgba-255-255-255-0p1 cnm-s-rad-4px cnm-s-ov-hidden">
                <div style="width: <?php echo (int) $progressPct; ?>%; height: 100%; background: linear-gradient(90deg, #f59e0b, #10b981); border-radius: 4px;"></div>
            </div>
        </div>
    </div>

    <!-- Academic Readiness Separation Banner -->
    <div class="cnm-s-bg-rgba-148-163-184-0p08 cnm-s-b-1px-solid-rgba-148-163-184-0p2 cnm-s-rad-8px cnm-s-p-10px-14px cnm-u-mb-4 cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-s-g-10px">
        <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2">
            <span class="cnm-s-fs-14px">🔒</span>
            <span class="cnm-s-fs-12px cnm-u-color-secondary">
                <strong>Academic Readiness Baseline:</strong> <?php echo number_format((float)($readiness['score'] ?? 0), 2); ?>% (<?php echo esc_html($readiness['state'] ?? 'Collecting Data'); ?>) — <?php echo esc_html($readiness['risk_summary'] ?? 'Insufficient evidence'); ?>
            </span>
        </div>
        <span class="cnm-s-fs-11px cnm-u-color-muted cnm-s-fst-italic">
            Your setup progress is tracked separately from your academic readiness score.
        </span>
    </div>

    <!-- Milestones Grid -->
    <div class="cnm-u-grid cnm-s-gtc-rep-auto-fit-mm-240px-1fr cnm-u-gap-3">
        <?php foreach ($milestones as $key => $m): 
            $isDone = !empty($m['completed']);
            $cardBorder = $isDone ? 'rgba(16, 185, 129, 0.3)' : 'rgba(255, 255, 255, 0.1)';
            $cardBg = $isDone ? 'rgba(16, 185, 129, 0.04)' : 'rgba(255, 255, 255, 0.02)';
            $badgeBg = $isDone ? 'rgba(16, 185, 129, 0.2)' : 'rgba(245, 158, 11, 0.15)';
            $badgeColor = $isDone ? '#34d399' : '#f59e0b';
        ?>
        <div style="padding: 14px; border-radius: 8px; border: 1px solid <?php echo esc_attr($cardBorder); ?>; background: <?php echo esc_attr($cardBg); ?>; display: flex; flex-direction: column; justify-content: space-between; gap: 8px;">
            <div>
                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-s-mb-6px">
                    <span class="cnm-s-fs-13px cnm-u-font-bold cnm-s-c-ink-bright"><?php echo esc_html($m['title']); ?></span>
                    <span style="font-size: 10px; font-weight: 700; padding: 2px 8px; border-radius: 4px; background: <?php echo esc_attr($badgeBg); ?>; color: <?php echo esc_attr($badgeColor); ?>;">
                        <?php echo $isDone ? '✓ Completed' : '⏳ Pending'; ?>
                    </span>
                </div>
                <p class="cnm-s-m-0-0-8px-0 cnm-s-fs-12px cnm-s-c-text-secondary-ink-muted cnm-s-lh-1p3">
                    <?php echo esc_html($m['description']); ?>
                </p>
            </div>

            <div>
                <?php if ($isDone): ?>
                    <div class="cnm-s-fs-11px cnm-u-color-emerald cnm-s-fw-500">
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
                        <div class="cnm-s-mt-6px">
                            <button type="button" id="btnOpenDiagModal" onclick="openDiagResultModal()" class="cnm-btn cnm-u-hidden cnm-u-minh-44 cnm-s-bg-rgba-245-158-11-0p2 cnm-s-c-primary-gold-amber cnm-s-b-1px-solid-rgba-245-158-11-0p4 cnm-s-p-10px-14px cnm-s-fs-12px cnm-s-rad-6px cnm-u-font-semi cnm-u-cursor-pointer">
                                Retry Saved Submission →
                            </button>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="cnm-s-fs-11px cnm-u-text-error cnm-u-mb-2 cnm-s-lh-1p3">
                        ⚠️ <?php echo esc_html($m['missing_note'] ?? 'Action required.'); ?>
                    </div>
                    <?php if ($key === 'diagnostic_completed'): ?>
                        <div class="cnm-u-flex cnm-u-gap-2 cnm-u-items-center cnm-u-flex-wrap">
                            <button type="button" id="btnOpenDiagModal" onclick="openDiagResultModal()" class="cnm-btn cnm-u-minh-44 cnm-s-bg-primary-gold-amber cnm-s-c-gold-ink cnm-s-b-none cnm-s-p-10px-16px cnm-s-fs-12px cnm-s-rad-6px cnm-u-font-bold cnm-u-cursor-pointer">
                                Log Diagnostic Result →
                            </button>
                            <a href="<?php echo esc_url(home_url('/dashboard/rise')); ?>" class="cnm-u-iflex cnm-u-items-center cnm-u-minh-44 cnm-s-p-0-8px cnm-s-fs-12px cnm-s-c-primary-gold-amber cnm-s-td-underline">
                                Open RISE Tests
                            </a>
                        </div>
                    <?php elseif ($key === 'first_mission_completed'): ?>
                        <div class="cnm-u-flex cnm-u-gap-2 cnm-u-items-center cnm-u-flex-wrap">
                            <button type="button" id="btnCompleteFirstMission" onclick="completeFirstMissionAction()" class="cnm-btn cnm-u-minh-44 cnm-s-bg-primary-gold-amber cnm-s-c-gold-ink cnm-s-b-none cnm-s-p-10px-16px cnm-s-fs-12px cnm-s-rad-6px cnm-u-font-bold cnm-u-cursor-pointer">
                                Complete First Mission →
                            </button>
                            <a href="<?php echo esc_url(home_url('/dashboard/refocus/daily-missions')); ?>" class="cnm-u-iflex cnm-u-items-center cnm-u-minh-44 cnm-s-p-0-8px cnm-s-fs-12px cnm-s-c-primary-gold-amber cnm-s-td-underline">
                                Missions View
                            </a>
                        </div>
                    <?php elseif (!empty($m['action_url'])): ?>
                        <a href="<?php echo esc_url(home_url($m['action_url'])); ?>" class="cnm-btn cnm-btn--primary cnm-u-iflex cnm-u-items-center cnm-u-minh-44 cnm-s-p-10px-16px cnm-s-fs-12px cnm-s-td-none cnm-s-rad-6px cnm-u-font-semi">
                            <?php echo esc_html($m['action_label'] ?? 'Take Action →'); ?>
                        </a>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Student-Facing Modal for Logging Diagnostic Result -->
    <div id="diagResultModal" role="dialog" aria-modal="true" aria-labelledby="diagResultModalTitle" class="cnm-u-hidden cnm-s-pos-fixed cnm-s-inset-0 cnm-s-bg-rgba-0-0-0-0p8 cnm-s-z-99999 cnm-u-items-center cnm-u-justify-center cnm-s-bf-blur-4px">
        <div class="cnm-s-bg-surface-card cnm-s-b-1px-solid-rgba-245-158-11-0p4 cnm-s-rad-12px cnm-s-p-24px cnm-s-maxw-500px cnm-s-w-90pct cnm-s-sh-0-20px-25px-5px-rgba-0-0-0-0p5 cnm-s-c-ink-bright">
            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-4 cnm-s-bb-1px-solid-rgba-255-255-255-0p1 cnm-s-pb-10px">
                <h3 id="diagResultModalTitle" class="cnm-u-m-0 cnm-s-fs-16px cnm-u-font-bold cnm-s-c-primary-gold-amber cnm-u-flex cnm-u-items-center cnm-u-gap-2">
                    <span>📝</span> Log Diagnostic Result
                </h3>
                <button type="button" aria-label="Close" onclick="closeDiagResultModal()" class="cnm-s-minw-44px cnm-u-minh-44 cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-s-bg-none cnm-s-b-none cnm-u-color-muted cnm-s-fs-20px cnm-u-cursor-pointer cnm-s-lh-1">&times;</button>
            </div>
            <p class="cnm-s-fs-12px cnm-u-color-muted cnm-s-mt-0 cnm-u-mb-4 cnm-u-leading-14">
                Log your starting practice test score so we can establish a clear study baseline for your plan.
            </p>
            <div id="diagModalAlert" class="cnm-u-hidden cnm-s-p-10px cnm-s-rad-6px cnm-s-fs-12px cnm-u-mb-3"></div>
            <form id="diagResultForm" onsubmit="submitDiagResultForm(event)" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-3">
                <div>
                    <label for="modal_diag_test_name" class="cnm-u-block cnm-s-fs-11px cnm-u-font-semi cnm-u-color-secondary cnm-u-mb-1">Test Name</label>
                    <input type="text" id="modal_diag_test_name" value="" placeholder="e.g. NEET Baseline Diagnostic" oninput="saveDiagDraft()" required class="cnm-u-w-full cnm-s-bg-rgba-0-0-0-0p3 cnm-s-b-1px-solid-rgba-255-255-255-0p2 cnm-s-c-white cnm-s-p-8px-10px cnm-s-rad-6px cnm-s-fs-13px cnm-s-bs-border-box">
                </div>
                <div class="cnm-u-grid cnm-s-gtc-1fr-1fr-1fr cnm-s-g-10px">
                    <div>
                        <label for="modal_diag_source" class="cnm-u-block cnm-s-fs-11px cnm-u-font-semi cnm-u-color-secondary cnm-u-mb-1">Test Source</label>
                        <select id="modal_diag_source" onchange="saveDiagDraft()" class="cnm-u-w-full cnm-s-bg-surface-track cnm-s-b-1px-solid-rgba-255-255-255-0p2 cnm-s-c-white cnm-s-p-8px-10px cnm-s-rad-6px cnm-s-fs-13px cnm-s-bs-border-box">
                            <option value="Allen">Allen</option>
                            <option value="Aakash">Aakash</option>
                            <option value="PW">PW</option>
                            <option value="Self Practice">Self Practice</option>
                            <option value="Other">Other Assessment</option>
                        </select>
                    </div>
                    <div>
                        <label for="modal_diag_stream" class="cnm-u-block cnm-s-fs-11px cnm-u-font-semi cnm-u-color-secondary cnm-u-mb-1">Subject Stream</label>
                        <select id="modal_diag_stream" onchange="saveDiagDraft()" class="cnm-u-w-full cnm-s-bg-surface-track cnm-s-b-1px-solid-rgba-255-255-255-0p2 cnm-s-c-white cnm-s-p-8px-10px cnm-s-rad-6px cnm-s-fs-13px cnm-s-bs-border-box">
                            <option value="NEET">NEET</option>
                            <option value="JEE">JEE</option>
                        </select>
                    </div>
                    <div>
                        <label for="modal_diag_attempt_date" class="cnm-u-block cnm-s-fs-11px cnm-u-font-semi cnm-u-color-secondary cnm-u-mb-1">Attempt Date</label>
                        <input type="date" id="modal_diag_attempt_date" oninput="saveDiagDraft()" onchange="saveDiagDraft()" required class="cnm-u-w-full cnm-s-bg-surface-track cnm-s-b-1px-solid-rgba-255-255-255-0p2 cnm-s-c-white cnm-s-p-8px-10px cnm-s-rad-6px cnm-s-fs-13px cnm-s-bs-border-box">
                    </div>
                </div>
                <div class="cnm-u-grid cnm-s-gtc-rep-3-1fr cnm-s-g-10px">
                    <div>
                        <label for="modal_diag_physics" class="cnm-u-block cnm-s-fs-11px cnm-u-font-semi cnm-u-color-secondary cnm-u-mb-1">Physics Marks</label>
                        <input type="number" id="modal_diag_physics" value="" placeholder="0.0" step="any" oninput="saveDiagDraft()" required class="cnm-u-w-full cnm-s-bg-rgba-0-0-0-0p3 cnm-s-b-1px-solid-rgba-255-255-255-0p2 cnm-s-c-white cnm-s-p-8px cnm-s-rad-6px cnm-s-fs-13px cnm-s-bs-border-box">
                    </div>
                    <div>
                        <label for="modal_diag_chemistry" class="cnm-u-block cnm-s-fs-11px cnm-u-font-semi cnm-u-color-secondary cnm-u-mb-1">Chemistry Marks</label>
                        <input type="number" id="modal_diag_chemistry" value="" placeholder="0.0" step="any" oninput="saveDiagDraft()" required class="cnm-u-w-full cnm-s-bg-rgba-0-0-0-0p3 cnm-s-b-1px-solid-rgba-255-255-255-0p2 cnm-s-c-white cnm-s-p-8px cnm-s-rad-6px cnm-s-fs-13px cnm-s-bs-border-box">
                    </div>
                    <div>
                        <label id="modal_diag_lbl_bio" for="modal_diag_math_bio" class="cnm-u-block cnm-s-fs-11px cnm-u-font-semi cnm-u-color-secondary cnm-u-mb-1">Biology/Maths Marks</label>
                        <input type="number" id="modal_diag_math_bio" value="" placeholder="0.0" step="any" oninput="saveDiagDraft()" required class="cnm-u-w-full cnm-s-bg-rgba-0-0-0-0p3 cnm-s-b-1px-solid-rgba-255-255-255-0p2 cnm-s-c-white cnm-s-p-8px cnm-s-rad-6px cnm-s-fs-13px cnm-s-bs-border-box">
                    </div>
                </div>
                <div>
                    <label for="modal_diag_max_marks" class="cnm-u-block cnm-s-fs-11px cnm-u-font-semi cnm-u-color-secondary cnm-u-mb-1">Maximum Score</label>
                    <input type="number" id="modal_diag_max_marks" value="" placeholder="720" step="any" oninput="saveDiagDraft()" required class="cnm-u-w-full cnm-s-bg-rgba-0-0-0-0p3 cnm-s-b-1px-solid-rgba-255-255-255-0p2 cnm-s-c-white cnm-s-p-8px-10px cnm-s-rad-6px cnm-s-fs-13px cnm-s-bs-border-box">
                </div>
                <div class="cnm-u-flex cnm-u-justify-end cnm-s-g-10px cnm-s-mt-10px cnm-u-flex-wrap">
                    <button type="button" id="btnAbandonDiagDraft" onclick="abandonDiagDraft()" class="cnm-btn cnm-u-minh-44 cnm-s-bg-rgba-239-68-68-0p2 cnm-s-c-error-text cnm-s-b-1px-solid-rgba-239-68-68-0p4 cnm-s-p-10px-14px cnm-s-rad-6px cnm-s-fs-12px cnm-u-cursor-pointer cnm-u-hidden">Abandon Draft / Reset</button>
                    <button type="button" onclick="closeDiagResultModal()" class="cnm-btn cnm-u-minh-44 cnm-s-bg-rgba-255-255-255-0p1 cnm-s-c-white cnm-s-b-1px-solid-rgba-255-255-255-0p2 cnm-s-p-10px-16px cnm-s-rad-6px cnm-s-fs-12px cnm-u-cursor-pointer">Cancel</button>
                    <button type="submit" id="btnSubmitDiagResult" class="cnm-btn cnm-u-minh-44 cnm-s-bg-primary-gold-amber cnm-s-c-gold-ink cnm-s-b-none cnm-s-p-10px-18px cnm-s-rad-6px cnm-s-fs-12px cnm-u-font-bold cnm-u-cursor-pointer">Save Logged Diagnostic Result</button>
                </div>
            </form>
        </div>
    </div>

    <script>
    function getDraftStorageKey() {
        return 'cnm_diag_draft_' + <?php echo (int) $currentStudentId; ?>;
    }

    function setDiagFormLocked(locked) {
        var fieldIds = [
            'modal_diag_test_name',
            'modal_diag_source',
            'modal_diag_stream',
            'modal_diag_attempt_date',
            'modal_diag_physics',
            'modal_diag_chemistry',
            'modal_diag_math_bio',
            'modal_diag_max_marks'
        ];
        fieldIds.forEach(function(id) {
            var el = document.getElementById(id);
            if (el) {
                if (el.tagName === 'SELECT') {
                    el.disabled = locked;
                } else {
                    el.readOnly = locked;
                }
                el.style.opacity = locked ? '0.75' : '1';
                el.style.cursor = locked ? 'not-allowed' : 'auto';
            }
        });
    }

    function saveDiagDraft(exactPayload) {
        var key = getDraftStorageKey();
        var existingDraft = {};
        try {
            existingDraft = JSON.parse(localStorage.getItem(key)) || {};
        } catch (_) { existingDraft = {}; }

        var draft = {
            action_id: existingDraft.action_id || ('diag_log_' + <?php echo (int) $currentStudentId; ?> + '_' + Date.now()),
            test_name: document.getElementById('modal_diag_test_name').value,
            test_source: document.getElementById('modal_diag_source').value,
            subject_stream: document.getElementById('modal_diag_stream').value,
            attempt_date: document.getElementById('modal_diag_attempt_date').value,
            physics_marks: document.getElementById('modal_diag_physics').value,
            chemistry_marks: document.getElementById('modal_diag_chemistry').value,
            math_bio_marks: document.getElementById('modal_diag_math_bio').value,
            max_marks: document.getElementById('modal_diag_max_marks').value,
            submitted_payload: exactPayload !== undefined ? exactPayload : (existingDraft.submitted_payload || null)
        };

        localStorage.setItem(key, JSON.stringify(draft));
        var abandonBtn = document.getElementById('btnAbandonDiagDraft');
        if (abandonBtn) {
            abandonBtn.style.display = 'inline-block';
            if (draft.submitted_payload) {
                abandonBtn.textContent = 'Discard & Start New';
            }
        }
    }

    function restoreDiagDraft() {
        var key = getDraftStorageKey();
        var raw = localStorage.getItem(key);
        var dateInput = document.getElementById('modal_diag_attempt_date');
        if (dateInput && !dateInput.value) {
            dateInput.value = new Date().toISOString().slice(0, 10);
        }
        var btnSubmit = document.getElementById('btnSubmitDiagResult');
        var abandonBtn = document.getElementById('btnAbandonDiagDraft');
        var alertBox = document.getElementById('diagModalAlert');

        if (!raw) {
            setDiagFormLocked(false);
            if (btnSubmit) btnSubmit.textContent = 'Save Logged Diagnostic Result';
            if (abandonBtn) abandonBtn.style.display = 'none';
            return false;
        }
        try {
            var draft = JSON.parse(raw);
            if (!draft || typeof draft !== 'object') {
                setDiagFormLocked(false);
                return false;
            }

            // If submitted_payload exists, populate from submitted_payload to guarantee displayed form exactly reflects the saved submission
            var sp = draft.submitted_payload;
            if (sp) {
                if (sp.test_name !== undefined) document.getElementById('modal_diag_test_name').value = sp.test_name;
                if (sp.test_source !== undefined) document.getElementById('modal_diag_source').value = sp.test_source;
                if (sp.subject_stream !== undefined) document.getElementById('modal_diag_stream').value = sp.subject_stream;
                if (sp.attempt_date) document.getElementById('modal_diag_attempt_date').value = sp.attempt_date;
                if (sp.physics_marks !== undefined) document.getElementById('modal_diag_physics').value = sp.physics_marks;
                if (sp.chemistry_marks !== undefined) document.getElementById('modal_diag_chemistry').value = sp.chemistry_marks;
                if (sp.math_bio_marks !== undefined) document.getElementById('modal_diag_math_bio').value = sp.math_bio_marks;
                if (sp.max_marks !== undefined) document.getElementById('modal_diag_max_marks').value = sp.max_marks;

                // Lock fields and offer Retry saved submission plus Discard & Start New
                setDiagFormLocked(true);
                if (btnSubmit) btnSubmit.textContent = 'Retry Saved Submission';
                if (abandonBtn) {
                    abandonBtn.textContent = 'Discard & Start New';
                    abandonBtn.style.display = 'inline-block';
                }
                if (alertBox) {
                    alertBox.style.display = 'block';
                    alertBox.style.background = 'rgba(245, 158, 11, 0.15)';
                    alertBox.style.color = '#fbbf24';
                    alertBox.textContent = 'Pending submission detected. Form fields are locked to preserve the original payload. Click "Retry Saved Submission" to retry, or "Discard & Start New" to make changes.';
                }
                var openBtn = document.getElementById('btnOpenDiagModal');
                if (openBtn) {
                    openBtn.style.display = 'inline-block';
                    openBtn.textContent = 'Retry Saved Submission →';
                }
                return true;
            }

            // Normal unsubmitted draft
            setDiagFormLocked(false);
            if (draft.test_name !== undefined) document.getElementById('modal_diag_test_name').value = draft.test_name;
            if (draft.test_source !== undefined) document.getElementById('modal_diag_source').value = draft.test_source;
            if (draft.subject_stream !== undefined) document.getElementById('modal_diag_stream').value = draft.subject_stream;
            if (draft.attempt_date) document.getElementById('modal_diag_attempt_date').value = draft.attempt_date;
            if (draft.physics_marks !== undefined) document.getElementById('modal_diag_physics').value = draft.physics_marks;
            if (draft.chemistry_marks !== undefined) document.getElementById('modal_diag_chemistry').value = draft.chemistry_marks;
            if (draft.math_bio_marks !== undefined) document.getElementById('modal_diag_math_bio').value = draft.math_bio_marks;
            if (draft.max_marks !== undefined) document.getElementById('modal_diag_max_marks').value = draft.max_marks;

            if (btnSubmit) btnSubmit.textContent = 'Save Logged Diagnostic Result';
            if (abandonBtn) {
                abandonBtn.textContent = 'Abandon Draft / Reset';
                abandonBtn.style.display = 'inline-block';
            }
            if (alertBox && (draft.test_name || draft.physics_marks)) {
                alertBox.style.display = 'block';
                alertBox.style.background = 'rgba(245, 158, 11, 0.15)';
                alertBox.style.color = '#fbbf24';
                alertBox.textContent = 'Diagnostic draft restored from your previous session.';
            }
            return true;
        } catch (_) {
            setDiagFormLocked(false);
            return false;
        }
    }

    function abandonDiagDraft() {
        var key = getDraftStorageKey();
        localStorage.removeItem(key);
        localStorage.removeItem('cnm_diag_form_action_id_' + <?php echo (int) $currentStudentId; ?>);
        setDiagFormLocked(false);
        var form = document.getElementById('diagResultForm');
        if (form) form.reset();
        var dateInput = document.getElementById('modal_diag_attempt_date');
        if (dateInput) dateInput.value = new Date().toISOString().slice(0, 10);
        var btnSubmit = document.getElementById('btnSubmitDiagResult');
        if (btnSubmit) {
            btnSubmit.disabled = false;
            btnSubmit.textContent = 'Save Logged Diagnostic Result';
        }
        var abandonBtn = document.getElementById('btnAbandonDiagDraft');
        if (abandonBtn) {
            abandonBtn.style.display = 'none';
            abandonBtn.textContent = 'Abandon Draft / Reset';
        }
        var alertBox = document.getElementById('diagModalAlert');
        if (alertBox) {
            alertBox.style.display = 'block';
            alertBox.style.background = 'rgba(148, 163, 184, 0.15)';
            alertBox.style.color = '#cbd5e1';
            alertBox.textContent = 'Diagnostic draft discarded. Ready for a new submission.';
            setTimeout(function() { alertBox.style.display = 'none'; }, 2000);
        }
    }

    var diagModalTrapCleanup = null;
    function openDiagResultModal() {
        var modal = document.getElementById('diagResultModal');
        if (modal) {
            modal.style.display = 'flex';
            if (window.CNMUI && typeof window.CNMUI.trapFocus === 'function') {
                diagModalTrapCleanup = window.CNMUI.trapFocus(modal, closeDiagResultModal);
            }
        }
        restoreDiagDraft();
    }
    function closeDiagResultModal() {
        var modal = document.getElementById('diagResultModal');
        if (modal) modal.style.display = 'none';
        if (typeof diagModalTrapCleanup === 'function') {
            diagModalTrapCleanup();
            diagModalTrapCleanup = null;
        }
    }
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            var modal = document.getElementById('diagResultModal');
            if (modal && modal.style.display !== 'none') closeDiagResultModal();
        }
    });

    async function submitDiagResultForm(e) {
        e.preventDefault();
        var btn = document.getElementById('btnSubmitDiagResult');
        var alertBox = document.getElementById('diagModalAlert');
        var abandonBtn = document.getElementById('btnAbandonDiagDraft');

        var key = getDraftStorageKey();
        var draft = {};
        try { draft = JSON.parse(localStorage.getItem(key)) || {}; } catch (_) { draft = {}; }

        var name = document.getElementById('modal_diag_test_name').value.trim();
        var source = document.getElementById('modal_diag_source').value;
        var stream = document.getElementById('modal_diag_stream').value;
        var attemptDate = document.getElementById('modal_diag_attempt_date').value || new Date().toISOString().slice(0, 10);
        var maxVal = document.getElementById('modal_diag_max_marks').value.trim();
        var pVal = document.getElementById('modal_diag_physics').value.trim();
        var cVal = document.getElementById('modal_diag_chemistry').value.trim();
        var mbVal = document.getElementById('modal_diag_math_bio').value.trim();

        var max = maxVal !== '' ? parseFloat(maxVal) : 720;
        var p = pVal !== '' ? parseFloat(pVal) : 0;
        var c = cVal !== '' ? parseFloat(cVal) : 0;
        var mb = mbVal !== '' ? parseFloat(mbVal) : 0;
        var scoreObtained = p + c + mb;

        var payload = null;

        // Semantic field comparison when submitted_payload exists:
        // NEVER silently submit old subject marks, source, stream, or maximum marks when displayed form contains different values.
        if (draft.submitted_payload && draft.action_id) {
            var sp = draft.submitted_payload;
            var isSameName      = (sp.test_name === name);
            var isSameSource    = (sp.test_source === source);
            var isSameStream    = (sp.subject_stream === stream);
            var isSameDate      = (sp.attempt_date === attemptDate);
            var isSameMax       = (parseFloat(sp.max_marks) === max);
            var isSamePhysics   = (parseFloat(sp.physics_marks) === p);
            var isSameChemistry = (parseFloat(sp.chemistry_marks) === c);
            var isSameMathBio   = (parseFloat(sp.math_bio_marks) === mb);
            var isSameTotal     = (Math.abs(parseFloat(sp.score_obtained) - scoreObtained) < 0.001);

            var isExactMatch = isSameName && isSameSource && isSameStream && isSameDate &&
                               isSameMax && isSamePhysics && isSameChemistry && isSameMathBio && isSameTotal;

            if (!isExactMatch) {
                // Explicitly reject edits while submitted_payload exists
                if (alertBox) {
                    alertBox.style.display = 'block';
                    alertBox.style.background = 'rgba(239, 68, 68, 0.2)';
                    alertBox.style.color = '#fca5a5';
                    alertBox.textContent = 'Form values differ from the saved pending submission. Edits are rejected until you click "Discard & Start New".';
                }
                btn.disabled = false;
                btn.textContent = 'Retry Saved Submission';
                if (abandonBtn) {
                    abandonBtn.style.display = 'inline-block';
                    abandonBtn.textContent = 'Discard & Start New';
                }
                return;
            }

            // Exact match confirmed: safely reuse the saved submission payload
            payload = sp;
        } else {
            var actionId = draft.action_id || ('diag_log_' + <?php echo (int) $currentStudentId; ?> + '_' + Date.now());
            payload = {
                action_id: actionId,
                test_type: 'diagnostic',
                test_scope: 'full_syllabus',
                test_name: name,
                max_marks: max,
                score_obtained: scoreObtained,
                physics_marks: p,
                chemistry_marks: c,
                math_bio_marks: mb,
                subject_stream: stream,
                test_source: source,
                is_manual: 1,
                attempt_date: attemptDate,
                submitted_at: new Date().toISOString().replace('T', ' ').slice(0, 19)
            };
        }

        // Lock form fields and persist exact submitted_payload before dispatching network request
        setDiagFormLocked(true);
        saveDiagDraft(payload);

        btn.disabled = true;
        btn.textContent = draft.submitted_payload ? 'Retrying...' : 'Saving...';

        var nonce = (window.wpApiSettings && window.wpApiSettings.nonce) || (window.cnm_rest && window.cnm_rest.nonce) || '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>';

        try {
            var res = await fetch('/wp-json/cnm-dashboard/v1/tests/manual', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
                body: JSON.stringify(payload)
            });
            var data = await res.json();
            if (!res.ok) throw new Error(data.error || 'Failed to log diagnostic result.');

            // Success: clear draft & action ID from localStorage
            localStorage.removeItem(key);
            localStorage.removeItem('cnm_diag_form_action_id_' + <?php echo (int) $currentStudentId; ?>);
            setDiagFormLocked(false);

            alertBox.style.display = 'block';
            alertBox.style.background = 'rgba(16, 185, 129, 0.2)';
            alertBox.style.color = '#34d399';
            alertBox.textContent = 'Diagnostic result successfully logged! Refreshing...';
            setTimeout(function() { window.location.reload(); }, 600);
        } catch (err) {
            // Failed response: preserve exact payload and action_id in localStorage for retry
            alertBox.style.display = 'block';
            alertBox.style.background = 'rgba(239, 68, 68, 0.2)';
            alertBox.style.color = '#f87171';
            alertBox.textContent = err.message + ' (Saved submission locked for retry. Click "Discard & Start New" to make changes.)';
            btn.disabled = false;
            btn.textContent = 'Retry Saved Submission';
            if (abandonBtn) {
                abandonBtn.style.display = 'inline-block';
                abandonBtn.textContent = 'Discard & Start New';
            }
            setDiagFormLocked(true);
        }
    }

    document.addEventListener('DOMContentLoaded', function() {
        restoreDiagDraft();
    });

    async function completeFirstMissionAction() {
        var btn = document.getElementById('btnCompleteFirstMission');
        if (btn) {
            btn.disabled = true;
            btn.textContent = 'Completing...';
        }
        try {
            var nonce = (window.wpApiSettings && window.wpApiSettings.nonce) || (window.cnm_rest && window.cnm_rest.nonce) || '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>';
            // Ensure missions are initialized for today before attempting to complete slot 1
            await fetch('/wp-json/cnm-dashboard/v1/missions?student_id=<?php echo (int) $currentStudentId; ?>', {
                headers: { 'X-WP-Nonce': nonce }
            });
            var res = await fetch('/wp-json/cnm-dashboard/v1/missions/1/complete', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': nonce
                },
                body: JSON.stringify({
                    student_id: <?php echo (int) $currentStudentId; ?>
                })
            });
            if (!res.ok) throw new Error('Failed to complete first mission.');
            window.location.reload();
        } catch (err) {
            if (window.CNMUI) window.CNMUI.toast(err.message || 'Failed to complete first mission.', 'error');
            if (btn) {
                btn.disabled = false;
                btn.textContent = 'Complete First Mission →';
            }
        }
    }
    </script>
</div>

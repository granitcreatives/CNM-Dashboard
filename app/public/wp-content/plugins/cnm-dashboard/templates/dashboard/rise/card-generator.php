<?php
/**
 * Component: RISE -> RISE Card Generator
 *
 * Generate a printable, personalized exam-day operating card.
 * Your pocket operating system for exam day.
 *
 * @var object $dto DashboardDTO
 */

$studentName = esc_html($dto->userName ?? 'Arjun Sharma');
$targetExam  = get_user_meta($dto->studentId, 'cnm_target_exam', true) ?: 'JEE Main 2025';
?>

<div class="cnm-rise-wrapper" id="riseCardGeneratorWrapper">

    <!-- ═══════════════════════════════════════
         1. HEADER BAR
    ════════════════════════════════════════ -->
    <div class="cnm-rise-header">
        <div class="cnm-rise-header-left">
            <span class="cnm-rise-eyebrow">RISE • EXAM-DAY OPERATING SYSTEM</span>
            <h1 class="cnm-rise-title">RISE Card Generator</h1>
            <p class="cnm-rise-subtitle">Your personal pocket operating system. Always with you on exam day.</p>
        </div>
        <div class="cnm-rise-header-right">
            <span class="cnm-rise-badge gold">Target: <?php echo esc_html($targetExam); ?></span>
            <button type="button" class="cnm-btn cnm-btn-primary" onclick="window.print();">
                🖨️ Print RISE Card
            </button>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         2. STEP WORKFLOW INDICATOR
    ════════════════════════════════════════ -->
    <div class="cnm-card cnm-glass-card cnm-rise-steps-bar" style="margin-bottom:24px;">
        <div class="cnm-step-item active">
            <span class="cnm-step-num">1</span>
            <div class="cnm-step-info">
                <span class="cnm-step-title">Fill Details</span>
                <span class="cnm-step-sub">Personalize Your Card</span>
            </div>
        </div>
        <div class="cnm-step-arrow">›</div>
        <div class="cnm-step-item active">
            <span class="cnm-step-num">2</span>
            <div class="cnm-step-info">
                <span class="cnm-step-title">Preview Card</span>
                <span class="cnm-step-sub">Review Front & Back</span>
            </div>
        </div>
        <div class="cnm-step-arrow">›</div>
        <div class="cnm-step-item">
            <span class="cnm-step-num">3</span>
            <div class="cnm-step-info">
                <span class="cnm-step-title">Download & Print</span>
                <span class="cnm-step-sub">Carry on Exam Day</span>
            </div>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         3. MAIN 2-COLUMN WORKSPACE
    ════════════════════════════════════════ -->
    <div class="cnm-rise-main-grid" style="grid-template-columns: 45% 55%;">

        <!-- LEFT COLUMN: FORM CONTROLS (45%) -->
        <div class="cnm-rise-col-left">

            <div class="cnm-card cnm-glass-card cnm-rise-card">
                <h3 class="cnm-rise-card-title">PERSONALIZE YOUR RISE CARD</h3>
                <p class="cnm-rise-card-sub">Fill in your details below. This will be your pocket reminder on exam day.</p>

                <div class="cnm-form-group" style="margin-top:16px;">
                    <label class="cnm-form-label">Your Name</label>
                    <input type="text" id="riseCardNameInput" class="cnm-input" value="<?php echo $studentName; ?>">
                </div>

                <div class="cnm-form-group" style="margin-top:12px;">
                    <label class="cnm-form-label">Target Exam & Domain</label>
                    <input type="text" id="riseCardExamInput" class="cnm-input" value="<?php echo esc_attr($targetExam); ?>">
                </div>

                <div class="cnm-form-group" style="margin-top:12px;">
                    <label class="cnm-form-label">Your Performance Mantra</label>
                    <textarea id="riseCardMantraInput" class="cnm-input" style="height:65px; resize:none;">One Question At A Time. Stay Calm. Stay Logical. Keep Moving.</textarea>
                </div>

                <div class="cnm-form-group" style="margin-top:12px;">
                    <label class="cnm-form-label">Your Biggest Trigger</label>
                    <select id="riseCardTriggerInput" class="cnm-input">
                        <option value="Difficult Questions" selected>Difficult Questions in Test</option>
                        <option value="Time Pressure">Time Running Out</option>
                        <option value="Calculation Traps">Stuck on Calculations</option>
                    </select>
                </div>

                <div class="cnm-form-group" style="margin-top:12px;">
                    <label class="cnm-form-label">Your Anchor Breath</label>
                    <select id="riseCardBreathInput" class="cnm-input">
                        <option value="4-4-4 Box Breathing" selected>4-4-4 Box Breathing</option>
                        <option value="Deep Physiological Sigh">Deep Physiological Sigh</option>
                        <option value="5-Second Hold Reset">5-Second Hold Reset</option>
                    </select>
                </div>

                <div class="cnm-form-group" style="margin-top:12px;">
                    <label class="cnm-form-label">Your Recovery Plan</label>
                    <textarea id="riseCardRecoveryInput" class="cnm-input" style="height:65px; resize:none;">Pause. Breathe. Use TQ Protocol. Move to the next question.</textarea>
                </div>
            </div>

        </div>

        <!-- RIGHT COLUMN: LIVE CARD PREVIEW CENTERPIECE (55%) -->
        <div class="cnm-rise-col-right">

            <div class="cnm-card cnm-glass-card cnm-rise-card" style="border: 2px solid var(--primary-gold);">
                <div class="cnm-rise-card-header">
                    <h3 class="cnm-rise-card-title">YOUR RISE CARD PREVIEW</h3>
                    <span class="cnm-rise-badge gold">Live Interactive Preview</span>
                </div>

                <!-- CARD PREVIEW CONTAINER (DUAL SIDED) -->
                <div class="cnm-card-preview-container" style="display:flex; flex-direction:column; gap:20px; margin-top:16px;">

                    <!-- FRONT OF CARD -->
                    <div class="cnm-pocket-card front">
                        <div class="cnm-card-inner-header">
                            <span class="cnm-card-brand">CNM STUDENT OS</span>
                            <div class="cnm-card-main-title">— RISE PROTOCOL —</div>
                        </div>

                        <div class="cnm-rise-letters-grid">
                            <div class="cnm-letter-row">
                                <span class="cnm-letter-badge">R</span>
                                <div class="cnm-letter-desc">
                                    <strong class="font-gold">REST & TRUST:</strong> Trust your preparation. Let go of perfectionism.
                                </div>
                            </div>
                            <div class="cnm-letter-row">
                                <span class="cnm-letter-badge">I</span>
                                <div class="cnm-letter-desc">
                                    <strong class="font-gold">INTENTION:</strong> I will stay calm. I will stay logical. I will keep moving.
                                </div>
                            </div>
                            <div class="cnm-letter-row">
                                <span class="cnm-letter-badge">S</span>
                                <div class="cnm-letter-desc">
                                    <strong class="font-gold">STRATEGY:</strong> Easy questions first. Use TQ protocol. Manage time.
                                </div>
                            </div>
                            <div class="cnm-letter-row">
                                <span class="cnm-letter-badge">E</span>
                                <div class="cnm-letter-desc">
                                    <strong class="font-gold">EXECUTE:</strong> One question at a time. Focus on what I can control.
                                </div>
                            </div>
                        </div>

                        <div class="cnm-card-footer-quote">
                            "I DON'T RISE TO THE OCCASION. I FOLLOW MY SYSTEM."
                        </div>
                    </div>

                    <!-- BACK OF CARD -->
                    <div class="cnm-pocket-card back">
                        <div class="cnm-card-inner-header" style="justify-content:space-between; display:flex;">
                            <span class="font-gold font-bold" id="previewCardName"><?php echo $studentName; ?></span>
                            <span class="text-muted" id="previewCardExam"><?php echo esc_html($targetExam); ?></span>
                        </div>

                        <div class="cnm-card-back-sections" style="display:flex; flex-direction:column; gap:10px; margin-top:12px;">
                            <div>
                                <span class="cnm-card-label">💬 MY MANTRA</span>
                                <div class="cnm-card-val" id="previewCardMantra">One Question At A Time. Stay Calm. Stay Logical. Keep Moving.</div>
                            </div>
                            <div>
                                <span class="cnm-card-label">⚠️ MY TRIGGER</span>
                                <div class="cnm-card-val" id="previewCardTrigger">Difficult Questions in Test</div>
                            </div>
                            <div>
                                <span class="cnm-card-label">🫁 ANCHOR BREATH</span>
                                <div class="cnm-card-val" id="previewCardBreath">4-4-4 Box Breathing</div>
                            </div>
                            <div>
                                <span class="cnm-card-label">🔄 RECOVERY PLAN</span>
                                <div class="cnm-card-val" id="previewCardRecovery">Pause. Breathe. Use TQ Protocol. Move to the next question.</div>
                            </div>
                        </div>

                        <div class="cnm-card-footer-quote" style="margin-top:14px; border-top:1px dashed rgba(255,255,255,0.1); padding-top:10px;">
                            I TRUST MY PREPARATION. I EXECUTE MY PLAN. I EARN MY RESULT.
                        </div>
                    </div>

                </div>

                <!-- CARD ACTIONS BAR -->
                <div style="display:flex; gap:12px; margin-top:20px;">
                    <button type="button" class="cnm-btn cnm-btn-primary" style="flex:1;" onclick="window.print();">
                        📥 Download PDF Card
                    </button>
                    <button type="button" class="cnm-btn cnm-btn-secondary" style="flex:1;" onclick="window.print();">
                        🖨️ Print Pocket Card
                    </button>
                </div>
            </div>

            <!-- AI EXAM DAY MENTOR HIGHLIGHT CARD -->
            <div class="cnm-card cnm-glass-card cnm-rise-card cnm-rise-ai-mentor" style="margin-top:16px;">
                <div class="cnm-ai-mentor-badge">
                    <span>🤖 AI EXAM DAY ADVISOR</span>
                </div>
                <h4 class="cnm-ai-title">Exam Day Protocol Tip</h4>
                <p class="cnm-ai-text">
                    "Print your RISE Card and keep it in your pocket or exam clipboard. Read your mantra 5 minutes before entering the exam hall to activate calm focus."
                </p>
            </div>

        </div>

    </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const nameInput     = document.getElementById('riseCardNameInput');
    const examInput     = document.getElementById('riseCardExamInput');
    const mantraInput   = document.getElementById('riseCardMantraInput');
    const triggerInput  = document.getElementById('riseCardTriggerInput');
    const breathInput   = document.getElementById('riseCardBreathInput');
    const recoveryInput = document.getElementById('riseCardRecoveryInput');

    function syncCardPreview() {
        if (nameInput) document.getElementById('previewCardName').textContent = nameInput.value || 'Student';
        if (examInput) document.getElementById('previewCardExam').textContent = examInput.value || 'Target Exam';
        if (mantraInput) document.getElementById('previewCardMantra').textContent = mantraInput.value || '';
        if (triggerInput) document.getElementById('previewCardTrigger').textContent = triggerInput.value || '';
        if (breathInput) document.getElementById('previewCardBreath').textContent = breathInput.value || '';
        if (recoveryInput) document.getElementById('previewCardRecovery').textContent = recoveryInput.value || '';
    }

    [nameInput, examInput, mantraInput, triggerInput, breathInput, recoveryInput].forEach(el => {
        if (el) el.addEventListener('input', syncCardPreview);
    });
});
</script>

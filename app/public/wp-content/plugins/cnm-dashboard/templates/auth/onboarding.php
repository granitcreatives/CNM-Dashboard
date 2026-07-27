<div style="display: flex; min-height: 100vh; align-items: center; justify-content: center; background: radial-gradient(circle at top right, rgba(123, 97, 255, 0.15), transparent), radial-gradient(circle at bottom left, rgba(0, 242, 254, 0.1), transparent); padding: 40px 20px;">
    <div class="cnm-card cnm-glass-card" style="width: 100%; max-width: 580px; padding: 40px; border-radius: 16px;">
        
        <!-- Onboarding Header -->
        <div style="text-align: center; margin-bottom: 32px;">
            <h1 class="cnm-title-page cnm-text-gradient" style="font-size: 32px; margin-bottom: 8px;">Welcome to Student OS</h1>
            <p class="cnm-text-body" style="color: var(--text-secondary);">Set up your preferences to initialize your diagnostics dashboard</p>
        </div>

        <!-- Progress Steps indicator -->
        <div style="display: flex; justify-content: space-between; margin-bottom: 40px; position: relative;">
            <div style="position: absolute; top: 12px; left: 0; right: 0; height: 2px; background: rgba(255,255,255,0.1); z-index: 1;"></div>
            <div id="progress-line" style="position: absolute; top: 12px; left: 0; width: 0%; height: 2px; background: var(--primary-gold); z-index: 2; transition: width 0.4s;"></div>
            
            <div class="step-indicator active-step" id="ind-1" style="position: relative; z-index: 3; display: flex; flex-direction: column; align-items: center;">
                <div class="step-dot" style="width: 26px; height: 26px; border-radius: 50%; background: var(--primary-gold); color: #000; display: flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 700;">1</div>
                <span class="cnm-label-small" style="font-size: 9px; margin-top: 6px;">Profile</span>
            </div>
            <div class="step-indicator" id="ind-2" style="position: relative; z-index: 3; display: flex; flex-direction: column; align-items: center;">
                <div class="step-dot" style="width: 26px; height: 26px; border-radius: 50%; background: #222; color: #fff; display: flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 700; border: 1px solid var(--border-color);">2</div>
                <span class="cnm-label-small" style="font-size: 9px; margin-top: 6px; color: var(--text-secondary);">Exam</span>
            </div>
            <div class="step-indicator" id="ind-3" style="position: relative; z-index: 3; display: flex; flex-direction: column; align-items: center;">
                <div class="step-dot" style="width: 26px; height: 26px; border-radius: 50%; background: #222; color: #fff; display: flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 700; border: 1px solid var(--border-color);">3</div>
                <span class="cnm-label-small" style="font-size: 9px; margin-top: 6px; color: var(--text-secondary);">Class</span>
            </div>
            <div class="step-indicator" id="ind-4" style="position: relative; z-index: 3; display: flex; flex-direction: column; align-items: center;">
                <div class="step-dot" style="width: 26px; height: 26px; border-radius: 50%; background: #222; color: #fff; display: flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 700; border: 1px solid var(--border-color);">4</div>
                <span class="cnm-label-small" style="font-size: 9px; margin-top: 6px; color: var(--text-secondary);">Goal</span>
            </div>
            <div class="step-indicator" id="ind-5" style="position: relative; z-index: 3; display: flex; flex-direction: column; align-items: center;">
                <div class="step-dot" style="width: 26px; height: 26px; border-radius: 50%; background: #222; color: #fff; display: flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 700; border: 1px solid var(--border-color);">5</div>
                <span class="cnm-label-small" style="font-size: 9px; margin-top: 6px; color: var(--text-secondary);">Ready</span>
            </div>
        </div>

        <?php if (!empty($error)): ?>
            <div style="background: rgba(220, 53, 69, 0.1); border: 1px solid var(--color-danger); color: var(--color-danger); padding: 12px; border-radius: 8px; font-size: 14px; margin-bottom: 20px;">
                <?php echo esc_html($error); ?>
            </div>
        <?php endif; ?>

        <!-- Onboarding Form -->
        <form method="POST" action="<?php echo esc_url(home_url('/onboarding')); ?>">
            
            <!-- STEP 1: Profile -->
            <div class="onboard-step" id="step-1" style="display: block;">
                <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 16px;">Verify Profile Details</h3>
                <div style="display: flex; flex-direction: column; gap: 20px;">
                    <div>
                        <label class="cnm-label-small" style="display: block; margin-bottom: 8px;">Full Name</label>
                        <input type="text" class="cnm-input" value="<?php echo esc_attr($studentName); ?>" disabled style="width: 100%; background: rgba(0,0,0,0.1); cursor: not-allowed;">
                    </div>
                    <div>
                        <label class="cnm-label-small" style="display: block; margin-bottom: 8px;">Email Address</label>
                        <input type="email" class="cnm-input" value="<?php echo esc_attr($studentEmail); ?>" disabled style="width: 100%; background: rgba(0,0,0,0.1); cursor: not-allowed;">
                    </div>
                    <div>
                        <label class="cnm-label-small" style="display: block; margin-bottom: 8px;">Mobile Number</label>
                        <input type="tel" name="mobile" id="field-mobile" class="cnm-input" value="<?php echo esc_attr($studentMobile); ?>" placeholder="e.g. 9876543210" required style="width: 100%;" maxlength="10" inputmode="numeric" pattern="[0-9]*" onkeypress="return event.charCode >= 48 && event.charCode <= 57" oninput="this.value = this.value.replace(/[^0-9]/g, '').substring(0, 10)">
                        <div class="cnm-inline-error" id="error-onboard-mobile" style="color: var(--color-danger); font-size: 12px; margin-top: 4px; display: none;"></div>
                    </div>
                </div>
            </div>

            <!-- STEP 2: Exam -->
            <div class="onboard-step" id="step-2" style="display: none;">
                <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 16px;">Select Target Exam</h3>
                <p class="cnm-text-body" style="margin-bottom: 20px;">We customize study trackers, readiness levels, and rank trajectory engines to match your syllabus domain.</p>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                    <label style="cursor: pointer;">
                        <input type="radio" name="target_exam" value="JEE" checked style="display:none;" onchange="updateRadioSelection('JEE')">
                        <div id="card-exam-JEE" class="cnm-card cnm-glass-card" style="padding: 24px; text-align: center; border: 2px solid var(--primary-gold); transition: all 0.3s;">
                            <h4 style="font-size: 20px; font-weight:700; color: var(--text-primary); margin-bottom: 6px;">JEE</h4>
                            <span class="cnm-label-small" style="color: var(--primary-gold);">Engineering Track</span>
                        </div>
                    </label>
                    <label style="cursor: pointer;">
                        <input type="radio" name="target_exam" value="NEET" style="display:none;" onchange="updateRadioSelection('NEET')">
                        <div id="card-exam-NEET" class="cnm-card cnm-glass-card" style="padding: 24px; text-align: center; border: 2px solid transparent; transition: all 0.3s; background: rgba(255,255,255,0.01);">
                            <h4 style="font-size: 20px; font-weight:700; color: var(--text-primary); margin-bottom: 6px;">NEET</h4>
                            <span class="cnm-label-small" style="color: var(--text-secondary);">Medical Track</span>
                        </div>
                    </label>
                </div>
            </div>

            <!-- STEP 3: Class -->
            <div class="onboard-step" id="step-3" style="display: none;">
                <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 16px;">Select Current Class</h3>
                <p class="cnm-text-body" style="margin-bottom: 20px;">Choose the syllabus prep timeline corresponding to your class state.</p>
                <div style="display: flex; flex-direction: column; gap: 12px;">
                    <label style="cursor: pointer;">
                        <input type="radio" name="class" value="11" style="display:none;" onchange="updateClassSelection('11')">
                        <div id="card-class-11" class="cnm-card cnm-glass-card" style="padding: 16px 20px; display: flex; justify-content: space-between; align-items: center; border: 2px solid transparent; background: rgba(255,255,255,0.01); transition: all 0.3s;">
                            <span class="cnm-text-body" style="font-weight: 700;">Class 11 Prep</span>
                            <span class="cnm-label-small">2-Year Syllabus Scale</span>
                        </div>
                    </label>
                    <label style="cursor: pointer;">
                        <input type="radio" name="class" value="12" checked style="display:none;" onchange="updateClassSelection('12')">
                        <div id="card-class-12" class="cnm-card cnm-glass-card" style="padding: 16px 20px; display: flex; justify-content: space-between; align-items: center; border: 2px solid var(--primary-gold); transition: all 0.3s;">
                            <span class="cnm-text-body" style="font-weight: 700;">Class 12 Prep</span>
                            <span class="cnm-label-small" style="color: var(--primary-gold);">1-Year Syllabus Scale</span>
                        </div>
                    </label>
                    <label style="cursor: pointer;">
                        <input type="radio" name="class" value="Dropper" style="display:none;" onchange="updateClassSelection('Dropper')">
                        <div id="card-class-Dropper" class="cnm-card cnm-glass-card" style="padding: 16px 20px; display: flex; justify-content: space-between; align-items: center; border: 2px solid transparent; background: rgba(255,255,255,0.01); transition: all 0.3s;">
                            <span class="cnm-text-body" style="font-weight: 700;">Dropper Preparation</span>
                            <span class="cnm-label-small">Repeater Focus Track</span>
                        </div>
                    </label>
                </div>
            </div>

            <!-- STEP 4: Goal -->
            <div class="onboard-step" id="step-4" style="display: none;">
                <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 16px;">Configure Target Rank Goal</h3>
                <p class="cnm-text-body" style="margin-bottom: 20px;">What rank threshold are you striving for in the target exam?</p>
                <div style="display: flex; flex-direction: column; gap: 12px;">
                    <div>
                        <label class="cnm-label-small" style="display: block; margin-bottom: 8px;">Target AIR (All India Rank)</label>
                        <input type="number" name="target_rank" class="cnm-input" value="1000" min="1" max="100000" style="width: 100%; font-size: 24px; font-weight:700; color: var(--primary-gold); padding: 12px; text-align: center;">
                        <p class="cnm-text-body" style="font-size: 12px; color: var(--text-secondary); text-align: center; margin-top: 10px;">Our Potential Upgrade calculator calibrates your milestone targets against this goal.</p>
                    </div>
                </div>
            </div>

            <!-- STEP 5: Ready -->
            <div class="onboard-step" id="step-5" style="display: none;">
                <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 16px;">Initialize Readiness Snapshot</h3>
                <p class="cnm-text-body" style="margin-bottom: 20px;">Ready to generate your starting diagnostics tracker? Clicking complete will setup your initial database snapshot and activate your daily learning track.</p>
                
                <div style="background: rgba(0,242,254,0.02); border: 1px solid var(--border-color); padding: 20px; border-radius: 12px; margin-bottom: 24px; display: flex; align-items: center; gap: 16px;">
                    <div style="width: 48px; height: 48px; border-radius: 50%; background: rgba(0, 242, 254, 0.1); display:flex; align-items: center; justify-content: center; font-size: 24px;">🚀</div>
                    <div>
                        <h4 style="color: var(--text-primary); margin: 0; font-size:16px;">Calibrate Engine</h4>
                        <p class="cnm-text-body" style="font-size:12px; color: var(--text-secondary); margin-top: 2px;">Your initial Readiness Score will be computed dynamically from profile configurations.</p>
                    </div>
                </div>
            </div>

            <!-- Footer navigation -->
            <div style="display: flex; justify-content: space-between; border-top: 1px solid var(--border-color); padding-top: 24px; margin-top: 32px;">
                <button type="button" id="btn-prev" class="cnm-btn cnm-btn-secondary" style="visibility: hidden; height: 42px; width: 100px;" onclick="navigateStep(-1)">Back</button>
                <button type="button" id="btn-next" class="cnm-btn cnm-btn-primary" style="height: 42px; width: 120px;" onclick="navigateStep(1)">Next Step</button>
                <button type="submit" id="btn-submit" class="cnm-btn cnm-btn-primary" style="display: none; height: 42px; width: 160px; background: var(--primary-emerald); color: #000; border-color: var(--primary-emerald);">Complete Setup</button>
            </div>
        </form>
    </div>
</div>

<script>
let currentStep = 1;
const totalSteps = 5;

function navigateStep(direction) {
    if (direction === 1 && currentStep === 1) {
        const errorEl = document.getElementById('error-onboard-mobile');
        errorEl.style.display = 'none';

        const mobile = document.getElementById('field-mobile').value.replace(/\s+/g, '');
        const mobileRegex = /^[6-9][0-9]{9}$/;

        if (!mobile) {
            errorEl.textContent = 'Mobile number is required.';
            errorEl.style.display = 'block';
            return;
        } else if (!mobileRegex.test(mobile)) {
            errorEl.textContent = 'Please enter a valid 10-digit Indian mobile number (must start with 6-9).';
            errorEl.style.display = 'block';
            return;
        } else if (/^(.)\1{9}$/.test(mobile)) {
            errorEl.textContent = 'Obvious placeholder/test numbers are not allowed.';
            errorEl.style.display = 'block';
            return;
        } else {
            const placeholders = ['1234567890', '9876543210', '0987654321', '0123456789', '6789012345'];
            if (placeholders.includes(mobile)) {
                errorEl.textContent = 'Obvious placeholder/test numbers are not allowed.';
                errorEl.style.display = 'block';
                return;
            }
        }
    }

    document.getElementById(`step-${currentStep}`).style.display = 'none';
    currentStep += direction;
    document.getElementById(`step-${currentStep}`).style.display = 'block';

    // Update progress bar width
    const progressPercent = ((currentStep - 1) / (totalSteps - 1)) * 100;
    document.getElementById('progress-line').style.width = `${progressPercent}%`;

    // Update steps dots colors
    for (let i = 1; i <= totalSteps; i++) {
        const dot = document.getElementById(`ind-${i}`).querySelector('.step-dot');
        const text = document.getElementById(`ind-${i}`).querySelector('.cnm-label-small');
        if (i < currentStep) {
            dot.style.background = 'var(--primary-emerald)';
            dot.style.borderColor = 'var(--primary-emerald)';
            dot.style.color = '#000000';
            text.style.color = 'var(--primary-emerald)';
        } else if (i === currentStep) {
            dot.style.background = 'var(--primary-gold)';
            dot.style.borderColor = 'var(--primary-gold)';
            dot.style.color = '#000000';
            text.style.color = 'var(--primary-gold)';
        } else {
            dot.style.background = '#222';
            dot.style.borderColor = 'var(--border-color)';
            dot.style.color = '#ffffff';
            text.style.color = 'var(--text-secondary)';
        }
    }

    // Toggle navigation buttons
    document.getElementById('btn-prev').style.visibility = currentStep === 1 ? 'hidden' : 'visible';
    
    if (currentStep === totalSteps) {
        document.getElementById('btn-next').style.display = 'none';
        document.getElementById('btn-submit').style.display = 'block';
    } else {
        document.getElementById('btn-next').style.display = 'block';
        document.getElementById('btn-submit').style.display = 'none';
    }
}

function updateRadioSelection(selectedExam) {
    const exams = ['JEE', 'NEET'];
    exams.forEach(ex => {
        const card = document.getElementById(`card-exam-${ex}`);
        const text = card.querySelector('.cnm-label-small');
        if (ex === selectedExam) {
            card.style.borderColor = 'var(--primary-gold)';
            card.style.background = 'rgba(255,255,255,0.02)';
            text.style.color = 'var(--primary-gold)';
        } else {
            card.style.borderColor = 'transparent';
            card.style.background = 'rgba(255,255,255,0.01)';
            text.style.color = 'var(--text-secondary)';
        }
    });
}

function updateClassSelection(selectedClass) {
    const classes = ['11', '12', 'Dropper'];
    classes.forEach(c => {
        const card = document.getElementById(`card-class-${c}`);
        const label = card.querySelector('.cnm-label-small');
        if (c === selectedClass) {
            card.style.borderColor = 'var(--primary-gold)';
            label.style.color = 'var(--primary-gold)';
        } else {
            card.style.borderColor = 'transparent';
            label.style.color = 'var(--text-secondary)';
        }
    });
}
</script>

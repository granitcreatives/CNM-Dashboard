<div style="display: flex; min-height: 100vh; align-items: center; justify-content: center; background: radial-gradient(circle at top right, rgba(123, 97, 255, 0.15), transparent), radial-gradient(circle at bottom left, rgba(0, 242, 254, 0.1), transparent); padding: 40px 20px;">
    <div class="cnm-card cnm-glass-card" style="width: 100%; max-width: 520px; padding: 40px; border-radius: 16px;">
        <div style="text-align: center; margin-bottom: 24px;">
            <h1 class="cnm-title-page cnm-text-gradient" style="font-size: 32px; margin-bottom: 8px;">Create Account</h1>
            <p class="cnm-text-body" style="color: var(--text-secondary);">Join CNM Student OS to track and accelerate prep</p>
        </div>

        <?php if (!empty($error)): ?>
            <div style="background: rgba(220, 53, 69, 0.1); border: 1px solid var(--color-danger); color: var(--color-danger); padding: 12px; border-radius: 8px; font-size: 14px; margin-bottom: 20px;">
                <?php echo esc_html($error); ?>
            </div>
        <?php endif; ?>

        <!-- Tab Switches -->
        <div style="display: flex; background: rgba(0,0,0,0.3); border: 1px solid var(--border-color); padding: 4px; border-radius: 8px; margin-bottom: 28px;">
            <button type="button" id="tab-student" class="cnm-btn" style="flex: 1; height: 38px; border: none; font-size: 14px; transition: all 0.3s; background: <?php echo $active_tab === 'student' ? 'var(--primary-gold)' : 'transparent'; ?>; color: <?php echo $active_tab === 'student' ? '#000000' : 'var(--text-primary)'; ?>;" onclick="switchTab('student')">Student Portal</button>
            <button type="button" id="tab-parent" class="cnm-btn" style="flex: 1; height: 38px; border: none; font-size: 14px; transition: all 0.3s; background: <?php echo $active_tab === 'parent' ? 'var(--primary-gold)' : 'transparent'; ?>; color: <?php echo $active_tab === 'parent' ? '#000000' : 'var(--text-primary)'; ?>;" onclick="switchTab('parent')">Parent Sponsor</button>
        </div>

        <form id="reg-form" method="POST" action="<?php echo esc_url(home_url('/register')); ?>" style="display: flex; flex-direction: column; gap: 20px;">
            <input type="hidden" name="role" id="role-field" value="<?php echo esc_attr($active_tab); ?>">

            <div>
                <label class="cnm-label-small" style="display: block; margin-bottom: 8px;">Full Name</label>
                <input type="text" name="name" class="cnm-input" placeholder="e.g. Rahul Sharma" required style="width: 100%;">
            </div>

            <div>
                <label class="cnm-label-small" style="display: block; margin-bottom: 8px;">Email Address</label>
                <input type="email" name="email" class="cnm-input" placeholder="e.g. rahul@domain.com" required style="width: 100%;">
            </div>

            <div>
                <label class="cnm-label-small" style="display: block; margin-bottom: 8px;">Mobile Number</label>
                <input type="text" name="mobile" class="cnm-input" placeholder="e.g. +91 98765 43210" required style="width: 100%;">
            </div>

            <div>
                <label class="cnm-label-small" style="display: block; margin-bottom: 8px;">Password</label>
                <input type="password" name="password" class="cnm-input" placeholder="Create secure password" required style="width: 100%;">
            </div>

            <!-- Student Metadata fields -->
            <div id="student-only-fields" style="display: <?php echo $active_tab === 'student' ? 'flex' : 'none'; ?>; flex-direction: column; gap: 20px;">
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                    <div>
                        <label class="cnm-label-small" style="display: block; margin-bottom: 8px;">Class prep</label>
                        <select name="class" class="cnm-input" style="width: 100%; background: #000; color: #fff;">
                            <option value="11">Class 11</option>
                            <option value="12" selected>Class 12</option>
                            <option value="Dropper">Dropper</option>
                        </select>
                    </div>
                    <div>
                        <label class="cnm-label-small" style="display: block; margin-bottom: 8px;">Target Exam</label>
                        <select name="target_exam" class="cnm-input" style="width: 100%; background: #000; color: #fff;">
                            <option value="JEE" selected>JEE Advanced</option>
                            <option value="NEET">NEET UG</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="cnm-label-small" style="display: block; margin-bottom: 8px;">Target Exam Year</label>
                    <input type="number" name="target_year" class="cnm-input" value="<?php echo date('Y') + 1; ?>" style="width: 100%;">
                </div>
            </div>

            <!-- Parent linking fields -->
            <div id="parent-only-fields" style="display: <?php echo $active_tab === 'parent' ? 'block' : 'none'; ?>;">
                <div>
                    <label class="cnm-label-small" style="display: block; margin-bottom: 8px;">Student Monitoring Code (Optional)</label>
                    <input type="text" name="student_code" class="cnm-input" placeholder="e.g. CNM-X8K4M2Q9" style="width: 100%;">
                    <p class="cnm-text-body" style="font-size: 11px; color: var(--text-secondary); margin-top: 6px;">Enter the sharing token copied from the student's dashboard Sponsor Gateway.</p>
                </div>
            </div>

            <button type="submit" class="cnm-btn cnm-btn-primary" style="width: 100%; height: 46px; font-size: 15px; margin-top: 8px;">Create Account</button>
        </form>

        <div style="text-align: center; margin-top: 28px; border-top: 1px solid var(--border-color); padding-top: 24px;">
            <p class="cnm-text-body" style="font-size: 14px;">Already have an account? <a href="<?php echo esc_url(home_url('/login')); ?>" style="color: var(--primary-gold); text-decoration: none; font-weight: 600;">Sign In</a></p>
        </div>
    </div>
</div>

<script>
function switchTab(role) {
    document.getElementById('role-field').value = role;
    
    // Toggle active tab buttons colors
    const tabStudent = document.getElementById('tab-student');
    const tabParent = document.getElementById('tab-parent');
    
    if (role === 'student') {
        tabStudent.style.background = 'var(--primary-gold)';
        tabStudent.style.color = '#000000';
        tabParent.style.background = 'transparent';
        tabParent.style.color = 'var(--text-primary)';
        
        document.getElementById('student-only-fields').style.display = 'flex';
        document.getElementById('parent-only-fields').style.display = 'none';
    } else {
        tabParent.style.background = 'var(--primary-gold)';
        tabParent.style.color = '#000000';
        tabStudent.style.background = 'transparent';
        tabStudent.style.color = 'var(--text-primary)';
        
        document.getElementById('student-only-fields').style.display = 'none';
        document.getElementById('parent-only-fields').style.display = 'block';
    }
}
</script>

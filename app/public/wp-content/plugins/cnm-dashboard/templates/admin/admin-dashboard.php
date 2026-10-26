<?php
$activeTab = 'overview';
include __DIR__ . '/nav-header.php';
?>
<div style="min-height: 100vh; background: radial-gradient(circle at top right, rgba(123, 97, 255, 0.05), transparent), radial-gradient(circle at bottom left, rgba(0, 242, 254, 0.03), transparent); padding: 20px 20px 40px;">
    <div style="max-width: 1100px; margin: 0 auto;">
        
        <!-- Header -->
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 28px; border-bottom: 1px solid var(--border-color); padding-bottom: 20px;">
            <div>
                <h1 class="cnm-title-page cnm-text-gradient" style="font-size: 32px; margin-bottom: 6px;">Administration Overview</h1>
                <p class="cnm-text-body" style="color: var(--text-secondary); margin-bottom: 0;">Search students, audit parent mappings, and switch active profiles.</p>
            </div>
            <div>
                <a href="<?php echo esc_url(home_url('/logout')); ?>" class="cnm-btn cnm-btn-secondary" style="height: 38px; border-color: var(--color-danger); color: var(--color-danger);">Sign Out</a>
            </div>
        </div>

        <!-- Administrative Consoles Quick Launch -->
        <div style="margin-bottom: 32px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                <h3 style="font-size: 16px; font-weight: 700; color: #f1f0e9; margin: 0; display: flex; align-items: center; gap: 8px;">
                    <span style="color: #dfc182;">&#9638;</span> Verified Management Consoles
                </h3>
                <span style="font-size: 12px; color: #a3aaa1;">Direct Switchboard Access</span>
            </div>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 14px;">
                <a href="<?php echo esc_url(home_url('/admin/courses')); ?>" class="cnm-console-card" id="adminCardCurriculum" style="background: #191c1a; border: 1px solid #2c302c; border-radius: 8px; padding: 16px; text-decoration: none; color: inherit; transition: all 0.18s ease; display: flex; flex-direction: column; gap: 6px;">
                    <span style="font-size: 20px;">&#128218;</span>
                    <strong style="font-size: 14px; color: #f1f0e9;">Curriculum</strong>
                    <span style="font-size: 11px; color: #a3aaa1;">Courses, sections & PDF notes</span>
                </a>
                <a href="<?php echo esc_url(home_url('/admin/identities')); ?>" class="cnm-console-card" id="adminCardIdentities" style="background: #191c1a; border: 1px solid #2c302c; border-radius: 8px; padding: 16px; text-decoration: none; color: inherit; transition: all 0.18s ease; display: flex; flex-direction: column; gap: 6px;">
                    <span style="font-size: 20px;">&#128101;</span>
                    <strong style="font-size: 14px; color: #f1f0e9;">Identities & Import</strong>
                    <span style="font-size: 11px; color: #a3aaa1;">Unified IDs & lead workbooks</span>
                </a>
                <a href="<?php echo esc_url(home_url('/admin/orders')); ?>" class="cnm-console-card" id="adminCardOrders" style="background: #191c1a; border: 1px solid #2c302c; border-radius: 8px; padding: 16px; text-decoration: none; color: inherit; transition: all 0.18s ease; display: flex; flex-direction: column; gap: 6px;">
                    <span style="font-size: 20px;">&#128179;</span>
                    <strong style="font-size: 14px; color: #f1f0e9;">Orders & Admissions</strong>
                    <span style="font-size: 11px; color: #a3aaa1;">Commerce lifecycle & retries</span>
                </a>
                <a href="<?php echo esc_url(home_url('/admin/doubts')); ?>" class="cnm-console-card" id="adminCardDoubts" style="background: #191c1a; border: 1px solid #2c302c; border-radius: 8px; padding: 16px; text-decoration: none; color: inherit; transition: all 0.18s ease; display: flex; flex-direction: column; gap: 6px;">
                    <span style="font-size: 20px;">&#128172;</span>
                    <strong style="font-size: 14px; color: #f1f0e9;">Doubt Desk</strong>
                    <span style="font-size: 11px; color: #a3aaa1;">Student Q&A & tutor replies</span>
                </a>
                <a href="<?php echo esc_url(home_url('/admin/live-sessions')); ?>" class="cnm-console-card" id="adminCardLiveSessions" style="background: #191c1a; border: 1px solid #2c302c; border-radius: 8px; padding: 16px; text-decoration: none; color: inherit; transition: all 0.18s ease; display: flex; flex-direction: column; gap: 6px;">
                    <span style="font-size: 20px;">&#127916;</span>
                    <strong style="font-size: 14px; color: #f1f0e9;">Live Sessions</strong>
                    <span style="font-size: 11px; color: #a3aaa1;">Webinars & attendance roster</span>
                </a>
                <a href="<?php echo esc_url(home_url('/admin/beta')); ?>" class="cnm-console-card" id="adminCardBeta" style="background: #191c1a; border: 1px solid #2c302c; border-radius: 8px; padding: 16px; text-decoration: none; color: inherit; transition: all 0.18s ease; display: flex; flex-direction: column; gap: 6px;">
                    <span style="font-size: 20px;">&#9881;</span>
                    <strong style="font-size: 14px; color: #f1f0e9;">Beta Operations</strong>
                    <span style="font-size: 11px; color: #a3aaa1;">Outbox telemetry & diagnostics</span>
                </a>
            </div>
        </div>

        <!-- Feedback Messages -->
        <?php if (!empty($success_msg)): ?>
            <div style="background: rgba(16, 185, 129, 0.15); border: 1px solid var(--primary-emerald); color: var(--primary-emerald); padding: 12px 20px; border-radius: 8px; font-size: 14px; margin-bottom: 24px; font-weight: 600;">
                ✓ <?php echo esc_html($success_msg); ?>
            </div>
        <?php endif; ?>
        <?php if (!empty($error_msg)): ?>
            <div style="background: rgba(239, 68, 68, 0.15); border: 1px solid var(--color-danger); color: var(--color-danger); padding: 12px 20px; border-radius: 8px; font-size: 14px; margin-bottom: 24px; font-weight: 600;">
                ✗ <?php echo esc_html($error_msg); ?>
            </div>
        <?php endif; ?>

        <!-- Active switched student warning -->
        <?php if ($switchedStudentId): ?>
            <div style="background: rgba(255, 193, 7, 0.1); border: 1px solid var(--primary-gold); padding: 16px 20px; border-radius: 12px; display: flex; justify-content: space-between; align-items: center; margin-bottom: 32px;">
                <div style="display: flex; align-items: center; gap: 12px;">
                    <span style="font-size: 20px;">👁</span>
                    <p class="cnm-text-body" style="margin: 0; color: var(--primary-gold); font-weight: 700;">Currently switched profile: <?php echo esc_html($switchedStudentName); ?></p>
                </div>
                <form method="POST" action="<?php echo esc_url(home_url('/admin/switch')); ?>" style="margin: 0;">
                    <?php wp_nonce_field('cnm_admin_switch_action', 'cnm_admin_switch_nonce'); ?>
                    <input type="hidden" name="student_id" value="0">
                    <button type="submit" class="cnm-btn cnm-btn-primary" style="height: 34px; font-size:12px;">Exit Switched View</button>
                </form>
            </div>
        <?php endif; ?>

        <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 32px; width: 100%;">
            
            <!-- Left Panel: Search & Switcher -->
            <div style="display: flex; flex-direction: column; gap: 24px;">
                <div class="cnm-card cnm-glass-card" style="padding: 28px;">
                    <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 16px;">Student Directory Switcher</h3>
                    
                    <!-- Search Input -->
                    <form method="GET" action="<?php echo esc_url(home_url('/admin')); ?>" style="display: flex; gap: 12px; margin-bottom: 24px;">
                        <input type="text" name="search" class="cnm-input" placeholder="Search by name, username or email..." value="<?php echo esc_attr($search); ?>" style="flex: 1;">
                        <button type="submit" class="cnm-btn cnm-btn-primary" style="height: 42px; width: 90px;">Search</button>
                    </form>

                    <!-- Students list -->
                    <div style="display: flex; flex-direction: column; gap: 16px;">
                        <?php if (empty($students)): ?>
                            <p class="cnm-text-body" style="color: var(--text-secondary); text-align: center; padding: 20px 0;">No student accounts found matching query.</p>
                        <?php else: ?>
                            <?php foreach ($students as $student): ?>
                                <?php
                                $class = get_user_meta($student->ID, 'cnm_class', true) ?: 'N/A';
                                $exam = get_user_meta($student->ID, 'cnm_target_exam', true) ?: 'N/A';
                                $isDisabled = get_user_meta($student->ID, 'cnm_account_disabled', true);
                                ?>
                                <div style="background: rgba(255,255,255,0.01); border: 1px solid var(--border-color); padding: 20px; border-radius: 12px; display: flex; flex-direction: column; gap: 16px; transition: background 0.2s;">
                                    <div style="display: flex; justify-content: space-between; align-items: center; width: 100%;">
                                        <div>
                                            <?php
                                            $isDemoOrTest = (
                                                str_starts_with($student->user_login, 'demo_') || 
                                                str_starts_with($student->user_login, 'test_') || 
                                                str_contains(strtolower($student->user_login), 'demo') || 
                                                str_contains(strtolower($student->user_login), 'test') ||
                                                str_contains(strtolower($student->user_email), 'example.com') ||
                                                str_contains(strtolower($student->user_email), '@test.')
                                            );
                                            ?>
                                            <h4 style="font-size: 16px; font-weight:700; color: var(--text-primary); margin: 0; display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                                <?php echo esc_html($student->display_name); ?>
                                                <?php if ($isDemoOrTest): ?>
                                                    <span style="background: rgba(245, 158, 11, 0.15); color: #f59e0b; border: 1px solid rgba(245, 158, 11, 0.4); font-size: 10px; font-weight: 700; padding: 2px 8px; border-radius: 4px; text-transform: uppercase; letter-spacing: 0.5px;">DEMO / TEST</span>
                                                <?php else: ?>
                                                    <span style="background: rgba(16, 185, 129, 0.15); color: #10b981; border: 1px solid rgba(16, 185, 129, 0.4); font-size: 10px; font-weight: 700; padding: 2px 8px; border-radius: 4px; text-transform: uppercase; letter-spacing: 0.5px;">STUDENT</span>
                                                <?php endif; ?>
                                                <?php if ($isDisabled): ?>
                                                    <span style="background: var(--color-danger); color: #fff; font-size: 10px; padding: 2px 6px; border-radius: 4px;">Disabled</span>
                                                <?php endif; ?>
                                            </h4>
                                            <p class="cnm-text-body" style="font-size:12px; color: var(--text-secondary); margin-top: 4px; margin-bottom: 0;">Email: <?php echo esc_html($student->user_email); ?> | Username: <?php echo esc_html($student->user_login); ?> | Class: <?php echo esc_html($class); ?> | Exam: <?php echo esc_html($exam); ?></p>
                                        </div>
                                        <form method="POST" action="<?php echo esc_url(home_url('/admin/switch')); ?>" style="margin:0;">
                                            <?php wp_nonce_field('cnm_admin_switch_action', 'cnm_admin_switch_nonce'); ?>
                                            <input type="hidden" name="student_id" value="<?php echo (int) $student->ID; ?>">
                                            <button type="submit" class="cnm-btn cnm-btn-primary" style="height: 34px; font-size:12px; background: <?php echo $switchedStudentId === (int)$student->ID ? 'var(--primary-emerald)' : 'var(--primary-gold)'; ?>; color: #000; border-color: <?php echo $switchedStudentId === (int)$student->ID ? 'var(--primary-emerald)' : 'var(--primary-gold)'; ?>;">
                                                <?php echo $switchedStudentId === (int)$student->ID ? 'Viewing' : 'Switch Profile'; ?>
                                            </button>
                                        </form>
                                    </div>

                                    <!-- Permission / Reset controls form -->
                                    <form method="POST" action="<?php echo esc_url(home_url('/admin/permissions')); ?>" style="border-top: 1px solid rgba(255,255,255,0.05); padding-top: 12px; margin: 0; display: flex; flex-direction: column; gap: 12px; font-size: 13px;">
                                        <?php wp_nonce_field('cnm_admin_permissions_action', 'cnm_admin_permissions_nonce'); ?>
                                        <input type="hidden" name="student_id" value="<?php echo (int) $student->ID; ?>">
                                        
                                        <div style="display: flex; flex-wrap: wrap; gap: 14px; align-items: center;">
                                            <span style="font-weight: 600; color: var(--text-secondary);">Access Matrix:</span>
                                            <label style="display: flex; align-items: center; gap: 5px; cursor: pointer; color: var(--text-primary);">
                                                <input type="checkbox" name="access_rewire" value="1" <?php checked(get_user_meta($student->ID, 'cnm_access_rewire', true), 1); ?> style="accent-color: var(--primary-gold);"> REWIRE
                                            </label>
                                            <label style="display: flex; align-items: center; gap: 5px; cursor: pointer; color: var(--text-primary);">
                                                <input type="checkbox" name="access_refocus" value="1" <?php checked(get_user_meta($student->ID, 'cnm_access_refocus', true), 1); ?> style="accent-color: var(--primary-gold);"> REFOCUS
                                            </label>
                                            <label style="display: flex; align-items: center; gap: 5px; cursor: pointer; color: var(--text-primary);">
                                                <input type="checkbox" name="access_rise" value="1" <?php checked(get_user_meta($student->ID, 'cnm_access_rise', true), 1); ?> style="accent-color: var(--primary-gold);"> RISE
                                            </label>
                                            <label style="display: flex; align-items: center; gap: 5px; cursor: pointer; color: var(--text-primary);">
                                                <input type="checkbox" name="access_reconnect" value="1" <?php checked(get_user_meta($student->ID, 'cnm_access_reconnect', true), 1); ?> style="accent-color: var(--primary-gold);"> RECONNECT
                                            </label>
                                            <label style="display: flex; align-items: center; gap: 5px; cursor: pointer; color: var(--text-primary);">
                                                <input type="checkbox" name="access_reinforce" value="1" <?php checked(get_user_meta($student->ID, 'cnm_access_reinforce', true), 1); ?> style="accent-color: var(--primary-gold);"> REINFORCE
                                            </label>
                                            <label style="display: flex; align-items: center; gap: 5px; cursor: pointer; color: var(--primary-gold); font-weight: 700;">
                                                <input type="checkbox" name="access_full_cnm" value="1" <?php checked(get_user_meta($student->ID, 'cnm_access_full_cnm', true), 1); ?> style="accent-color: var(--primary-gold);"> FULL CNM (All 5)
                                            </label>
                                        </div>

                                        <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap; background: rgba(255,255,255,0.02); padding: 8px 12px; border-radius: 6px; font-size: 12px;">
                                            <span style="color: var(--text-secondary); font-weight: 600;">Grant Terms (for new access):</span>
                                            <select name="default_duration_type" class="cnm-input duration-type-select" style="height: 28px; padding: 2px 8px; font-size: 12px; background: #000; color: #fff; border: 1px solid var(--border-color);" onchange="toggleStudentExpiry(this);">
                                                <option value="" selected>Preserve existing terms / choose for new access</option>
                                                <option value="unlimited">Lifetime / Unlimited Access</option>
                                                <option value="finite">Finite Expiry Date</option>
                                            </select>
                                            <div class="student-expiry-container" style="display: none; align-items: center; gap: 6px;">
                                                <span style="color: var(--text-secondary); font-size: 12px;">Expires:</span>
                                                <input type="date" name="default_expires_at" class="cnm-input" style="height: 28px; padding: 2px 8px; font-size: 12px; background: #000; color: #fff; border: 1px solid var(--border-color);">
                                            </div>
                                        </div>

                                        <div style="display: flex; gap: 12px; align-items: center; flex-wrap: wrap;">
                                            <div style="display: flex; align-items: center; gap: 6px; flex: 1; min-width: 200px;">
                                                <span style="color: var(--text-secondary); white-space: nowrap;">Reset Pass:</span>
                                                <input type="text" name="new_password" class="cnm-input" placeholder="New raw password" style="height: 28px; padding: 4px 8px; font-size: 12px; flex: 1;">
                                            </div>
                                            
                                            <label style="display: flex; align-items: center; gap: 6px; cursor: pointer; color: var(--color-warning);">
                                                <input type="checkbox" name="account_disabled" value="1" <?php checked(get_user_meta($student->ID, 'cnm_account_disabled', true), 1); ?> style="accent-color: var(--color-warning);"> Disable Account
                                            </label>

                                            <button type="submit" class="cnm-btn cnm-btn-secondary" style="height: 28px; padding: 0 12px; font-size: 12px; border-color: var(--primary-gold); color: var(--primary-gold);">Update Student</button>
                                        </div>
                                    </form>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <!-- Pagination Controls -->
                    <?php if (isset($totalPages) && $totalPages > 1): ?>
                        <div style="display: flex; justify-content: space-between; align-items: center; padding-top: 16px; border-top: 1px solid var(--border-color); margin-top: 16px; flex-wrap: wrap; gap: 8px;">
                            <span style="font-size: 12px; color: var(--text-secondary);">
                                Page <?php echo (int) $page; ?> of <?php echo (int) $totalPages; ?> (<?php echo (int) $totalStudents; ?> total accounts)
                            </span>
                            <div style="display: flex; gap: 8px;">
                                <?php if ($page > 1): ?>
                                    <a href="<?php echo esc_url(add_query_arg(['page' => $page - 1, 'search' => $search], home_url('/admin'))); ?>" class="cnm-btn cnm-btn-secondary" style="height: 30px; font-size: 12px; padding: 0 12px; display: inline-flex; align-items: center; border-color: var(--border-color);">&larr; Previous</a>
                                <?php endif; ?>
                                <?php if ($page < $totalPages): ?>
                                    <a href="<?php echo esc_url(add_query_arg(['page' => $page + 1, 'search' => $search], home_url('/admin'))); ?>" class="cnm-btn cnm-btn-secondary" style="height: 30px; font-size: 12px; padding: 0 12px; display: inline-flex; align-items: center; border-color: var(--border-color);">Next &rarr;</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Right Panel: Provisioning & Mappings -->
            <div>
                <!-- Provision New Student Card -->
                <div class="cnm-card cnm-glass-card" style="padding: 28px; margin-bottom: 24px;">
                    <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 16px;">Provision New Student</h3>
                    <p class="cnm-text-body" style="font-size: 13px; color: var(--text-secondary); margin-bottom: 20px;">Directly create a student profile and assign explicit product permissions with duration choice in under 60 seconds.</p>
                    
                    <form method="POST" action="<?php echo esc_url(home_url('/admin/create-student')); ?>" style="display: flex; flex-direction: column; gap: 16px; margin: 0;" onsubmit="return validateProvisionForm(this);" novalidate>
                        <?php wp_nonce_field('cnm_admin_create_student_action', 'cnm_admin_create_student_nonce'); ?>
                        <div>
                            <label class="cnm-label-small" style="display: block; margin-bottom: 6px;">Full Name</label>
                            <input type="text" name="name" class="cnm-input" placeholder="Student Name" required style="width: 100%; height: 38px;">
                            <div class="cnm-inline-error" id="error-prov-name" style="color: var(--color-danger); font-size: 12px; margin-top: 4px; display: none;"></div>
                        </div>
                        <div>
                            <label class="cnm-label-small" style="display: block; margin-bottom: 6px;">Email Address</label>
                            <input type="email" name="email" class="cnm-input" placeholder="student@example.com" required style="width: 100%; height: 38px;">
                            <div class="cnm-inline-error" id="error-prov-email" style="color: var(--color-danger); font-size: 12px; margin-top: 4px; display: none;"></div>
                        </div>
                        <div>
                            <label class="cnm-label-small" style="display: block; margin-bottom: 6px;">Password</label>
                            <div style="position: relative; display: flex; align-items: center;">
                                <input type="password" name="password" id="prov-pwd" class="cnm-input" value="<?php echo wp_generate_password(12, false); ?>" required style="width: 100%; height: 38px; padding-right: 40px;">
                                <button type="button" onclick="togglePasswordVisibility('prov-pwd', this)" style="position: absolute; right: 12px; background: none; border: none; cursor: pointer; padding: 0; display: flex; align-items: center; justify-content: center; color: var(--text-secondary); width: 20px; height: 20px;">
                                    <svg class="eye-icon-open" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display: block;">
                                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                        <circle cx="12" cy="12" r="3"></circle>
                                    </svg>
                                    <svg class="eye-icon-closed" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display: none;">
                                        <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path>
                                        <line x1="1" y1="1" x2="23" y2="23"></line>
                                    </svg>
                                </button>
                            </div>
                            <div class="cnm-inline-error" id="error-prov-pwd" style="color: var(--color-danger); font-size: 12px; margin-top: 4px; display: none;"></div>
                        </div>
                        <div>
                            <label class="cnm-label-small" style="display: block; margin-bottom: 6px;">Initial Access Level</label>
                            <select name="access_level" class="cnm-input" style="width: 100%; height: 38px; background: #000; color: #fff; border: 1px solid var(--border-color);">
                                <option value="rewire">REWIRE Only</option>
                                <option value="refocus">REFOCUS Only</option>
                                <option value="rise">RISE Only</option>
                                <option value="reconnect">RECONNECT Only</option>
                                <option value="reinforce">REINFORCE Only</option>
                                <option value="full">FULL CNM (All 5 Programs)</option>
                            </select>
                        </div>
                        <div>
                            <label class="cnm-label-small" style="display: block; margin-bottom: 6px;">Duration Term</label>
                            <select name="duration_type" id="prov-duration-type" class="cnm-input" style="width: 100%; height: 38px; background: #000; color: #fff; border: 1px solid var(--border-color);" onchange="toggleProvExpiry(this.value);" required>
                                <option value="">-- Select Duration Term --</option>
                                <option value="unlimited">Lifetime / Unlimited Access</option>
                                <option value="finite">Finite Expiry Date</option>
                            </select>
                            <div class="cnm-inline-error" id="error-prov-duration" style="color: var(--color-danger); font-size: 12px; margin-top: 4px; display: none;"></div>
                        </div>
                        <div id="prov-expiry-container" style="display: none;">
                            <label class="cnm-label-small" style="display: block; margin-bottom: 6px;">Expiration Date</label>
                            <input type="date" name="expires_at" id="prov-expires-at" class="cnm-input" style="width: 100%; height: 38px; background: #000; color: #fff; border: 1px solid var(--border-color);">
                            <div class="cnm-inline-error" id="error-prov-expiry" style="color: var(--color-danger); font-size: 12px; margin-top: 4px; display: none;"></div>
                        </div>
                        <button type="submit" class="cnm-btn cnm-btn-primary" style="height: 40px; font-weight: 700; width: 100%;">Create & Provision</button>
                    </form>
                </div>

                <!-- Sponsor Connections Card -->
                <div class="cnm-card cnm-glass-card" style="padding: 28px;">
                    <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 16px;">Sponsor Connections</h3>
                    <p class="cnm-text-body" style="font-size: 13px; color: var(--text-secondary); margin-bottom: 20px;">Active mapping link audits registering parents to student endpoints.</p>

                    <div style="display: flex; flex-direction: column; gap: 16px;">
                        <?php if (empty($mappings)): ?>
                            <p class="cnm-text-body" style="font-size: 13px; color: var(--text-secondary); text-align: center; padding: 20px 0;">No active parent linkages found.</p>
                        <?php else: ?>
                            <?php foreach ($mappings as $map): ?>
                                <div style="background: rgba(255,255,255,0.01); border-left: 3px solid var(--primary-gold); padding: 12px 16px; border-radius: 4px; font-size: 13px;">
                                    <div style="font-weight: 700; color: var(--text-primary);">Sponsor: <?php echo esc_html($map->parent_name); ?></div>
                                    <div style="color: var(--text-secondary); margin-top: 4px;">Student: <?php echo esc_html($map->student_name); ?></div>
                                    <div style="font-size: 11px; color: var(--text-muted); margin-top: 8px;">Linked on: <?php echo date('M d, Y', strtotime($map->created_at)); ?></div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <!-- Pagination Controls -->
                    <?php if (isset($totalPages) && $totalPages > 1): ?>
                        <div style="display: flex; justify-content: space-between; align-items: center; padding-top: 16px; border-top: 1px solid var(--border-color); margin-top: 16px; flex-wrap: wrap; gap: 8px;">
                            <span style="font-size: 12px; color: var(--text-secondary);">
                                Page <?php echo (int) $page; ?> of <?php echo (int) $totalPages; ?> (<?php echo (int) $totalStudents; ?> total accounts)
                            </span>
                            <div style="display: flex; gap: 8px;">
                                <?php if ($page > 1): ?>
                                    <a href="<?php echo esc_url(add_query_arg(['page' => $page - 1, 'search' => $search], home_url('/admin'))); ?>" class="cnm-btn cnm-btn-secondary" style="height: 30px; font-size: 12px; padding: 0 12px; display: inline-flex; align-items: center; border-color: var(--border-color);">&larr; Previous</a>
                                <?php endif; ?>
                                <?php if ($page < $totalPages): ?>
                                    <a href="<?php echo esc_url(add_query_arg(['page' => $page + 1, 'search' => $search], home_url('/admin'))); ?>" class="cnm-btn cnm-btn-secondary" style="height: 30px; font-size: 12px; padding: 0 12px; display: inline-flex; align-items: center; border-color: var(--border-color);">Next &rarr;</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

        </div>
    </div>
</div>

<script>
function togglePasswordVisibility(fieldId, button) {
    const input = document.getElementById(fieldId);
    const openIcon = button.querySelector('.eye-icon-open');
    const closedIcon = button.querySelector('.eye-icon-closed');
    if (input.type === 'password') {
        input.type = 'text';
        openIcon.style.display = 'none';
        closedIcon.style.display = 'block';
    } else {
        input.type = 'password';
        openIcon.style.display = 'block';
        closedIcon.style.display = 'none';
    }
}
function toggleProvExpiry(val) {
    const container = document.getElementById('prov-expiry-container');
    const input = document.getElementById('prov-expires-at');
    if (val === 'finite') {
        container.style.display = 'block';
        input.required = true;
    } else {
        container.style.display = 'none';
        input.required = false;
        input.value = '';
    }
}
function toggleStudentExpiry(selectEl) {
    const container = selectEl.parentElement.querySelector('.student-expiry-container');
    if (container) {
        container.style.display = selectEl.value === 'finite' ? 'inline-flex' : 'none';
    }
}
function validateProvisionForm(form) {
    let isValid = true;
    const errorName = document.getElementById('error-prov-name');
    const errorEmail = document.getElementById('error-prov-email');
    const errorPwd = document.getElementById('error-prov-pwd');
    const errorDuration = document.getElementById('error-prov-duration');
    const errorExpiry = document.getElementById('error-prov-expiry');

    errorName.style.display = 'none';
    errorEmail.style.display = 'none';
    errorPwd.style.display = 'none';
    errorDuration.style.display = 'none';
    errorExpiry.style.display = 'none';

    const name = form.name.value.trim();
    const email = form.email.value.trim();
    const password = form.password.value;
    const durationType = form.duration_type.value;
    const expiresAt = form.expires_at.value;

    const nameRegex = /^[a-zA-Z\s\-\'\.]+$/;
    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

    if (!name) {
        errorName.textContent = 'Student name is required.';
        errorName.style.display = 'block';
        isValid = false;
    } else if (name.length < 2 || name.length > 100) {
        errorName.textContent = 'Student name must be between 2 and 100 characters.';
        errorName.style.display = 'block';
        isValid = false;
    } else if (!nameRegex.test(name)) {
        errorName.textContent = 'Student name can only contain letters, spaces, hyphens, periods, and apostrophes.';
        errorName.style.display = 'block';
        isValid = false;
    }

    if (!email) {
        errorEmail.textContent = 'Email address is required.';
        errorEmail.style.display = 'block';
        isValid = false;
    } else if (!emailRegex.test(email)) {
        errorEmail.textContent = 'Please enter a valid email address.';
        errorEmail.style.display = 'block';
        isValid = false;
    }

    if (!password) {
        errorPwd.textContent = 'Password is required.';
        errorPwd.style.display = 'block';
        isValid = false;
    } else if (password.length < 8) {
        errorPwd.textContent = 'Password must be at least 8 characters long.';
        errorPwd.style.display = 'block';
        isValid = false;
    }

    if (!durationType) {
        errorDuration.textContent = 'Explicit duration choice is required.';
        errorDuration.style.display = 'block';
        isValid = false;
    } else if (durationType === 'finite') {
        if (!expiresAt) {
            errorExpiry.textContent = 'Expiration date is required for finite duration.';
            errorExpiry.style.display = 'block';
            isValid = false;
        } else {
            const expDate = new Date(expiresAt);
            const today = new Date();
            today.setHours(0,0,0,0);
            if (expDate <= today) {
                errorExpiry.textContent = 'Expiration date must be a future date.';
                errorExpiry.style.display = 'block';
                isValid = false;
            }
        }
    }

    return isValid;
}
</script>


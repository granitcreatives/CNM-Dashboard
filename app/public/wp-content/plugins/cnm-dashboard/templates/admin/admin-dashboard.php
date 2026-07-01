<div style="min-height: 100vh; background: radial-gradient(circle at top right, rgba(123, 97, 255, 0.05), transparent), radial-gradient(circle at bottom left, rgba(0, 242, 254, 0.03), transparent); padding: 40px 20px;">
    <div style="max-width: 1100px; margin: 0 auto;">
        
        <!-- Header -->
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 40px; border-bottom: 1px solid var(--border-color); padding-bottom: 24px;">
            <div>
                <h1 class="cnm-title-page cnm-text-gradient" style="font-size: 36px; margin-bottom: 8px;">Administration Workspace</h1>
                <p class="cnm-text-body" style="color: var(--text-secondary); margin-bottom: 0;">Search students, audit parent mappings, and switch active profiles.</p>
            </div>
            <div>
                <a href="<?php echo esc_url(home_url('/logout')); ?>" class="cnm-btn cnm-btn-secondary" style="height: 38px; border-color: var(--color-danger); color: var(--color-danger);">Sign Out</a>
            </div>
        </div>

        <!-- Active switched student warning -->
        <?php if ($switchedStudentId): ?>
            <div style="background: rgba(255, 193, 7, 0.1); border: 1px solid var(--primary-gold); padding: 16px 20px; border-radius: 12px; display: flex; justify-content: space-between; align-items: center; margin-bottom: 32px;">
                <div style="display: flex; align-items: center; gap: 12px;">
                    <span style="font-size: 20px;">👁</span>
                    <p class="cnm-text-body" style="margin: 0; color: var(--primary-gold); font-weight: 700;">Currently switched profile: <?php echo esc_html($switchedStudentName); ?></p>
                </div>
                <form method="POST" action="<?php echo esc_url(home_url('/admin/switch')); ?>" style="margin: 0;">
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
                    <div style="display: flex; flex-direction: column; gap: 12px;">
                        <?php if (empty($students)): ?>
                            <p class="cnm-text-body" style="color: var(--text-secondary); text-align: center; padding: 20px 0;">No student accounts found matching query.</p>
                        <?php else: ?>
                            <?php foreach ($students as $student): ?>
                                <?php
                                $class = get_user_meta($student->ID, 'cnm_class', true) ?: 'N/A';
                                $exam = get_user_meta($student->ID, 'cnm_target_exam', true) ?: 'N/A';
                                ?>
                                <div style="background: rgba(255,255,255,0.01); border: 1px solid var(--border-color); padding: 16px 20px; border-radius: 12px; display: flex; justify-content: space-between; align-items: center; transition: background 0.2s;">
                                    <div>
                                        <h4 style="font-size: 16px; font-weight:700; color: var(--text-primary); margin: 0;"><?php echo esc_html($student->display_name); ?></h4>
                                        <p class="cnm-text-body" style="font-size:12px; color: var(--text-secondary); margin-top: 4px; margin-bottom: 0;">Email: <?php echo esc_html($student->user_email); ?> | Class: <?php echo esc_html($class); ?> | Exam: <?php echo esc_html($exam); ?></p>
                                    </div>
                                    <form method="POST" action="<?php echo esc_url(home_url('/admin/switch')); ?>" style="margin:0;">
                                        <input type="hidden" name="student_id" value="<?php echo (int) $student->ID; ?>">
                                        <button type="submit" class="cnm-btn cnm-btn-primary" style="height: 36px; font-size:12px; background: <?php echo $switchedStudentId === (int)$student->ID ? 'var(--primary-emerald)' : 'var(--primary-gold)'; ?>; color: #000; border-color: <?php echo $switchedStudentId === (int)$student->ID ? 'var(--primary-emerald)' : 'var(--primary-gold)'; ?>;">
                                            <?php echo $switchedStudentId === (int)$student->ID ? 'Viewing' : 'Switch Profile'; ?>
                                        </button>
                                    </form>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Right Panel: Mappings & Audit logs -->
            <div>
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
                </div>
            </div>

        </div>
    </div>
</div>

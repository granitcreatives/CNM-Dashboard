<?php
/**
 * Admin Curriculum & Course Management Template
 *
 * @var array  $courses  List of all courses with sections and lessons.
 * @var array  $students List of registered students for progress inspection.
 * @var string $version  Asset version string.
 */
?>
<div class="cnm-curriculum-admin-container" style="max-width: 1280px; margin: 0 auto; padding: 24px 20px;">
    <!-- Header -->
    <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 24px; border-bottom: 1px solid rgba(255,255,255,0.1); padding-bottom: 16px;">
        <div>
            <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 8px;">
                <a href="<?php echo esc_url(site_url('/admin')); ?>" style="color: #94a3b8; text-decoration: none; font-size: 13px;">&larr; Admin Portal</a>
                <span style="color: #475569;">|</span>
                <span style="color: #D6AF36; font-size: 13px; font-weight: 600;">LMS Curriculum Engine</span>
            </div>
            <h1 style="font-size: 26px; font-weight: 700; color: #fff; margin: 0 0 6px 0;">Curriculum & Course Management</h1>
            <p style="color: #94a3b8; margin: 0; font-size: 14px;">Authoritative curriculum hierarchy across the 5 CNM programs (REWIRE, REFOCUS, RISE, RECONNECT, REINFORCE).</p>
        </div>
        <div style="display: flex; gap: 10px;">
            <button type="button" class="cnm-btn" id="cnm-btn-toggle-inspector" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.15); color: #e2e8f0; padding: 8px 14px; border-radius: 6px; cursor: pointer; font-size: 13px; font-weight: 600;">
                📊 Student Progress Inspector
            </button>
            <button type="button" class="cnm-btn" id="cnm-btn-open-create-course" style="background: #D6AF36; color: #000; border: none; padding: 8px 16px; border-radius: 6px; cursor: pointer; font-size: 13px; font-weight: 700;">
                + Create Course
            </button>
        </div>
    </div>

    <!-- Student Progress Inspector Card (Toggleable) -->
    <div id="cnm-student-inspector-card" style="display: none; background: #161c24; border: 1px solid rgba(214, 175, 54, 0.3); border-radius: 8px; padding: 20px; margin-bottom: 24px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
            <h3 style="margin: 0; color: #D6AF36; font-size: 16px; font-weight: 600;">Student Progress Inspector</h3>
            <button type="button" id="cnm-btn-close-inspector" style="background: transparent; border: none; color: #94a3b8; font-size: 18px; cursor: pointer;">&times;</button>
        </div>
        <div style="display: flex; gap: 12px; align-items: center; margin-bottom: 16px;">
            <label for="cnm-inspector-student-select" style="color: #94a3b8; font-size: 13px;">Select Student:</label>
            <select id="cnm-inspector-student-select" style="background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 4px; padding: 6px 12px; font-size: 13px;">
                <option value="">-- Choose a student --</option>
                <?php foreach ($students as $student): ?>
                    <option value="<?php echo esc_attr($student->ID); ?>">
                        #<?php echo esc_html($student->ID); ?> - <?php echo esc_html($student->display_name); ?> (<?php echo esc_html($student->user_email); ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="button" id="cnm-btn-load-student-progress" style="background: #3b82f6; color: #fff; border: none; padding: 6px 14px; border-radius: 4px; font-size: 13px; font-weight: 600; cursor: pointer;">
                Load Progress
            </button>
        </div>
        <div id="cnm-inspector-results" style="display: none; background: #0b0f14; border-radius: 6px; padding: 16px;">
            <!-- Dynamically populated -->
        </div>
    </div>

    <!-- Create Course Modal/Form (Toggleable) -->
    <div id="cnm-create-course-panel" style="display: none; background: #161c24; border: 1px solid rgba(255,255,255,0.15); border-radius: 8px; padding: 20px; margin-bottom: 24px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
            <h3 style="margin: 0; color: #fff; font-size: 16px; font-weight: 600;">Create New Course</h3>
            <button type="button" id="cnm-btn-close-create-course" style="background: transparent; border: none; color: #94a3b8; font-size: 18px; cursor: pointer;">&times;</button>
        </div>
        <form id="cnm-create-course-form" style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
            <div>
                <label style="display: block; color: #94a3b8; font-size: 12px; margin-bottom: 4px;">Course Title *</label>
                <input type="text" name="title" required placeholder="e.g. Organic Reaction Mechanisms" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 4px; padding: 8px 12px;">
            </div>
            <div>
                <label style="display: block; color: #94a3b8; font-size: 12px; margin-bottom: 4px;">Program / Product Entitlement *</label>
                <select name="product_code" required style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 4px; padding: 8px 12px;">
                    <option value="reconnect">RECONNECT (Conceptual Learning, Lectures & Notes)</option>
                    <option value="reinforce">REINFORCE (Problem-Solving, Exercises & Worked Solutions)</option>
                    <option value="refocus">REFOCUS (Study Execution & Mock Autopsy)</option>
                    <option value="rewire">REWIRE (Cognitive Reframing & Mindset)</option>
                    <option value="rise">RISE (Diagnostic Intelligence & Readiness)</option>
                    <option value="full_cnm">FULL_CNM (Universal Umbrella Access)</option>
                </select>
            </div>
            <div style="grid-column: 1 / -1;">
                <label style="display: block; color: #94a3b8; font-size: 12px; margin-bottom: 4px;">Description</label>
                <textarea name="description" rows="2" placeholder="Course overview and syllabus outline..." style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 4px; padding: 8px 12px;"></textarea>
            </div>
            <div>
                <label style="display: block; color: #94a3b8; font-size: 12px; margin-bottom: 4px;">Completion Threshold (%)</label>
                <input type="number" name="completion_threshold_pct" value="85" min="1" max="100" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 4px; padding: 8px 12px;">
            </div>
            <div>
                <label style="display: block; color: #94a3b8; font-size: 12px; margin-bottom: 4px;">Initial Publication Status</label>
                <select name="status" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 4px; padding: 8px 12px;">
                    <option value="draft">Draft (Hidden from students)</option>
                    <option value="published">Published (Visible to entitled students)</option>
                </select>
            </div>
            <div style="grid-column: 1 / -1; display: flex; justify-content: flex-end; gap: 10px;">
                <button type="button" id="cnm-btn-cancel-create-course" style="background: transparent; color: #94a3b8; border: 1px solid rgba(255,255,255,0.2); padding: 8px 16px; border-radius: 4px; cursor: pointer;">Cancel</button>
                <button type="submit" style="background: #D6AF36; color: #000; border: none; font-weight: 700; padding: 8px 18px; border-radius: 4px; cursor: pointer;">Save Course</button>
            </div>
        </form>
    </div>

    <!-- Program Filter Pills -->
    <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 20px;">
        <button type="button" class="cnm-filter-pill active" data-filter="all" style="background: #D6AF36; color: #000; border: none; padding: 6px 14px; border-radius: 20px; font-size: 12px; font-weight: 700; cursor: pointer;">
            All Programs (<?php echo count($courses); ?>)
        </button>
        <?php
        $programs = [
            'reconnect' => 'RECONNECT (Theory)',
            'reinforce' => 'REINFORCE (Practice)',
            'refocus'   => 'REFOCUS',
            'rewire'    => 'REWIRE',
            'rise'      => 'RISE',
            'full_cnm'  => 'FULL_CNM',
        ];
        foreach ($programs as $code => $label):
            $count = count(array_filter($courses, fn($c) => strtolower($c['product_code'] ?? '') === $code));
        ?>
            <button type="button" class="cnm-filter-pill" data-filter="<?php echo esc_attr($code); ?>" style="background: rgba(255,255,255,0.06); color: #cbd5e1; border: 1px solid rgba(255,255,255,0.12); padding: 6px 14px; border-radius: 20px; font-size: 12px; font-weight: 600; cursor: pointer;">
                <?php echo esc_html($label); ?> (<?php echo $count; ?>)
            </button>
        <?php endforeach; ?>
    </div>

    <!-- Course Tree List -->
    <div id="cnm-courses-admin-list" style="display: flex; flex-direction: column; gap: 16px;">
        <?php if (empty($courses)): ?>
            <div style="background: #161c24; border: 1px dashed rgba(255,255,255,0.15); border-radius: 8px; padding: 32px; text-align: center; color: #94a3b8;">
                <p style="margin: 0 0 8px 0; font-size: 16px; color: #fff; font-weight: 600;">No courses created yet.</p>
                <p style="margin: 0; font-size: 13px;">Click "+ Create Course" above to add the first curriculum module.</p>
            </div>
        <?php else: ?>
            <?php foreach ($courses as $c): 
                $isPublished = ($c['status'] ?? 'draft') === 'published';
                $sections = $c['sections'] ?? [];
                $totalLessons = 0;
                foreach ($sections as $s) {
                    $totalLessons += count($s['lessons'] ?? []);
                }
            ?>
                <div class="cnm-course-admin-row" data-product="<?php echo esc_attr(strtolower($c['product_code'] ?? '')); ?>" style="background: #161c24; border: 1px solid rgba(255,255,255,0.1); border-radius: 8px; overflow: hidden;">
                    <!-- Course Header Bar -->
                    <div style="display: flex; justify-content: space-between; align-items: center; padding: 14px 18px; background: rgba(255,255,255,0.03); border-bottom: 1px solid rgba(255,255,255,0.06);">
                        <div style="display: flex; align-items: center; gap: 12px;">
                            <span style="font-size: 11px; font-weight: 700; padding: 3px 8px; border-radius: 4px; background: rgba(214,175,54,0.15); color: #D6AF36; border: 1px solid rgba(214,175,54,0.3);">
                                <?php echo esc_html(strtoupper($c['product_code'] ?? 'GENERAL')); ?>
                            </span>
                            <span style="font-weight: 700; font-size: 16px; color: #fff;">
                                <?php echo esc_html($c['title']); ?>
                            </span>
                            <span style="font-size: 12px; color: #64748b;">
                                (ID: #<?php echo esc_html($c['id']); ?> &bull; <?php echo count($sections); ?> Sections &bull; <?php echo $totalLessons; ?> Lessons)
                            </span>
                        </div>
                        <div style="display: flex; align-items: center; gap: 10px;">
                            <!-- Publication Status Badge & Toggle -->
                            <button type="button" class="cnm-toggle-status-btn" data-course-id="<?php echo esc_attr($c['id']); ?>" data-current-status="<?php echo esc_attr($c['status'] ?? 'draft'); ?>" style="background: <?php echo $isPublished ? 'rgba(16,185,129,0.15)' : 'rgba(239,68,68,0.15)'; ?>; color: <?php echo $isPublished ? '#34d399' : '#f87171'; ?>; border: 1px solid <?php echo $isPublished ? 'rgba(16,185,129,0.3)' : 'rgba(239,68,68,0.3)'; ?>; font-size: 11px; font-weight: 700; padding: 4px 10px; border-radius: 4px; cursor: pointer;">
                                <?php echo $isPublished ? '● Published' : '○ Draft (Hidden)'; ?>
                            </button>
                            <span style="font-size: 12px; color: #94a3b8;">Req: <?php echo esc_html($c['completion_threshold_pct'] ?? 85); ?>%</span>
                        </div>
                    </div>

                    <!-- Course Sections & Lessons Content -->
                    <div style="padding: 14px 18px;">
                        <?php if (empty($sections)): ?>
                            <p style="color: #64748b; font-size: 13px; margin: 0; font-style: italic;">No sections added yet to this course.</p>
                        <?php else: ?>
                            <div style="display: flex; flex-direction: column; gap: 10px;">
                                <?php foreach ($sections as $sec): 
                                    $lessons = $sec['lessons'] ?? [];
                                ?>
                                    <div style="background: #0f141a; border: 1px solid rgba(255,255,255,0.06); border-radius: 6px; padding: 10px 14px;">
                                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                                            <span style="color: #cbd5e1; font-weight: 600; font-size: 13.5px;">
                                                📂 <?php echo esc_html($sec['title']); ?>
                                            </span>
                                            <span style="color: #64748b; font-size: 12px;">
                                                <?php echo count($lessons); ?> Lessons
                                            </span>
                                        </div>

                                        <?php if (!empty($lessons)): ?>
                                            <div style="display: flex; flex-direction: column; gap: 6px; padding-left: 12px; border-left: 2px solid rgba(255,255,255,0.1);">
                                                <?php foreach ($lessons as $les): 
                                                    $isLesPublished = ($les['status'] ?? 'draft') === 'published';
                                                ?>
                                                    <div style="display: flex; justify-content: space-between; align-items: center; font-size: 12.5px; padding: 4px 0;">
                                                        <div style="display: flex; align-items: center; gap: 8px;">
                                                            <span style="color: #94a3b8;">▶ <?php echo esc_html($les['title']); ?></span>
                                                            <span style="color: #64748b; font-size: 11px;">(<?php echo gmdate('i:s', (int) ($les['duration_seconds'] ?? 0)); ?>)</span>
                                                        </div>
                                                        <span style="font-size: 10px; font-weight: 600; padding: 2px 6px; border-radius: 3px; background: <?php echo $isLesPublished ? 'rgba(16,185,129,0.1)' : 'rgba(239,68,68,0.1)'; ?>; color: <?php echo $isLesPublished ? '#34d399' : '#f87171'; ?>;">
                                                            <?php echo strtoupper($les['status'] ?? 'draft'); ?>
                                                        </span>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<script>
window.cnm_rest = window.cnm_rest || { nonce: '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>' };
document.addEventListener('DOMContentLoaded', function() {
    // 1. Program Filter Tabs
    var filterBtns = document.querySelectorAll('.cnm-filter-pill');
    var courseRows = document.querySelectorAll('.cnm-course-admin-row');

    filterBtns.forEach(function(btn) {
        btn.addEventListener('click', function() {
            filterBtns.forEach(function(b) {
                b.style.background = 'rgba(255,255,255,0.06)';
                b.style.color = '#cbd5e1';
                b.style.border = '1px solid rgba(255,255,255,0.12)';
            });
            btn.style.background = '#D6AF36';
            btn.style.color = '#000';
            btn.style.border = 'none';

            var filter = btn.getAttribute('data-filter');
            courseRows.forEach(function(row) {
                if (filter === 'all' || row.getAttribute('data-product') === filter) {
                    row.style.display = 'block';
                } else {
                    row.style.display = 'none';
                }
            });
        });
    });

    // 2. Toggle Status (Draft <-> Published)
    var statusBtns = document.querySelectorAll('.cnm-toggle-status-btn');
    statusBtns.forEach(function(btn) {
        btn.addEventListener('click', function() {
            var courseId = btn.getAttribute('data-course-id');
            var currStatus = btn.getAttribute('data-current-status');
            var newStatus = currStatus === 'published' ? 'draft' : 'published';

            btn.disabled = true;
            btn.textContent = 'Updating...';

            fetch('/wp-json/cnm-dashboard/v1/courses/' + courseId, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': (typeof cnm_rest !== 'undefined' ? cnm_rest.nonce : '')
                },
                body: JSON.stringify({ status: newStatus })
            })
            .then(function(res) { return res.json(); })
            .then(function(data) {
                if (data.success) {
                    window.location.reload();
                } else {
                    alert('Failed to update status: ' + (data.message || data.error));
                    btn.disabled = false;
                }
            })
            .catch(function(err) {
                alert('Request failed: ' + err.message);
                btn.disabled = false;
            });
        });
    });

    // 3. Toggle Inspector Card
    var toggleInspectorBtn = document.getElementById('cnm-btn-toggle-inspector');
    var inspectorCard = document.getElementById('cnm-student-inspector-card');
    var closeInspectorBtn = document.getElementById('cnm-btn-close-inspector');

    if (toggleInspectorBtn && inspectorCard) {
        toggleInspectorBtn.addEventListener('click', function() {
            inspectorCard.style.display = inspectorCard.style.display === 'none' ? 'block' : 'none';
        });
    }
    if (closeInspectorBtn && inspectorCard) {
        closeInspectorBtn.addEventListener('click', function() {
            inspectorCard.style.display = 'none';
        });
    }

    // 4. Load Student Progress via REST
    var loadProgressBtn = document.getElementById('cnm-btn-load-student-progress');
    var studentSelect = document.getElementById('cnm-inspector-student-select');
    var resultsBox = document.getElementById('cnm-inspector-results');

    if (loadProgressBtn && studentSelect && resultsBox) {
        loadProgressBtn.addEventListener('click', function() {
            var studentId = studentSelect.value;
            if (!studentId) {
                alert('Please select a student.');
                return;
            }

            loadProgressBtn.disabled = true;
            loadProgressBtn.textContent = 'Loading...';

            fetch('/wp-json/cnm-dashboard/v1/courses/admin/student-progress/' + studentId)
            .then(function(res) { return res.json(); })
            .then(function(data) {
                loadProgressBtn.disabled = false;
                loadProgressBtn.textContent = 'Load Progress';

                if (data.success) {
                    resultsBox.style.display = 'block';
                    var sum = data.summary || {};
                    var courses = data.courses || [];
                    var html = '<div style="color: #fff; font-size: 14px; margin-bottom: 12px;"><strong>Student #' + studentId + ' Summary:</strong></div>';
                    html += '<div style="display: flex; gap: 16px; margin-bottom: 16px;">';
                    html += '<div style="background: rgba(255,255,255,0.05); padding: 8px 14px; border-radius: 4px;"><span style="color: #94a3b8; font-size: 11px;">Enrolled Courses:</span> <strong style="color: #D6AF36;">' + (sum.enrolled_courses_count || courses.length) + '</strong></div>';
                    html += '<div style="background: rgba(255,255,255,0.05); padding: 8px 14px; border-radius: 4px;"><span style="color: #94a3b8; font-size: 11px;">Completed Lectures:</span> <strong style="color: #34d399;">' + (sum.completed_lectures_count || 0) + '</strong></div>';
                    html += '</div>';

                    if (courses.length === 0) {
                        html += '<p style="color: #94a3b8; font-size: 12px;">No active accessible courses for this student.</p>';
                    } else {
                        html += '<table style="width: 100%; border-collapse: collapse; font-size: 12px; color: #cbd5e1;">';
                        html += '<tr style="border-bottom: 1px solid rgba(255,255,255,0.1); text-align: left;"><th style="padding: 6px;">Course</th><th style="padding: 6px;">Program</th><th style="padding: 6px;">Lessons</th><th style="padding: 6px;">Progress</th></tr>';
                        courses.forEach(function(c) {
                            html += '<tr style="border-bottom: 1px solid rgba(255,255,255,0.04);">';
                            html += '<td style="padding: 6px; color: #fff;">' + c.title + '</td>';
                            html += '<td style="padding: 6px;">' + (c.product_code || '').toUpperCase() + '</td>';
                            html += '<td style="padding: 6px;">' + c.completed_lessons + ' / ' + c.total_lessons + '</td>';
                            html += '<td style="padding: 6px; color: #34d399;">' + c.progress_percent + '%</td>';
                            html += '</tr>';
                        });
                        html += '</table>';
                    }

                    resultsBox.innerHTML = html;
                } else {
                    alert('Failed to load progress: ' + (data.message || data.error));
                }
            })
            .catch(function(err) {
                loadProgressBtn.disabled = false;
                loadProgressBtn.textContent = 'Load Progress';
                alert('Error loading student progress: ' + err.message);
            });
        });
    }

    // 5. Create Course Panel
    var openCreateBtn = document.getElementById('cnm-btn-open-create-course');
    var createPanel = document.getElementById('cnm-create-course-panel');
    var closeCreateBtn = document.getElementById('cnm-btn-close-create-course');
    var cancelCreateBtn = document.getElementById('cnm-btn-cancel-create-course');
    var createForm = document.getElementById('cnm-create-course-form');

    if (openCreateBtn && createPanel) {
        openCreateBtn.addEventListener('click', function() {
            createPanel.style.display = 'block';
        });
    }
    var hidePanel = function() { if (createPanel) createPanel.style.display = 'none'; };
    if (closeCreateBtn) closeCreateBtn.addEventListener('click', hidePanel);
    if (cancelCreateBtn) cancelCreateBtn.addEventListener('click', hidePanel);

    if (createForm) {
        createForm.addEventListener('submit', function(e) {
            e.preventDefault();
            var formData = new FormData(createForm);
            var payload = {};
            formData.forEach(function(val, key) { payload[key] = val; });

            fetch('/wp-json/cnm-dashboard/v1/courses', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': (typeof cnm_rest !== 'undefined' ? cnm_rest.nonce : '')
                },
                body: JSON.stringify(payload)
            })
            .then(function(res) { return res.json(); })
            .then(function(data) {
                if (data.success) {
                    window.location.reload();
                } else {
                    alert('Error creating course: ' + (data.message || data.error));
                }
            })
            .catch(function(err) {
                alert('Request failed: ' + err.message);
            });
        });
    }
});
</script>

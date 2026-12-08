<?php
/**
 * Template: Log Test Result (Dual-mode: Embedded in #page-add-test or Standalone /tests/add)
 */
$isEmbedded = !empty($is_embedded);
$backHref = $isEmbedded ? '#practice' : esc_url(site_url('/dashboard#practice'));
$historyHref = $isEmbedded ? '#test-history' : esc_url(site_url('/dashboard#test-history'));
?>
<?php if (!$isEmbedded): ?>
<div class="cnm-app-wrapper">
    <!-- Sidebar -->
    <?php echo cnm_view('components/sidebar', ['dto' => $dto, 'active_target' => 'add-test']); ?>

    <!-- Workspace Panel -->
    <div class="cnm-workspace">
        <!-- Top Navbar -->
        <header class="cnm-navbar">
            <div class="cnm-navbar-left">
                <button class="cnm-mobile-toggle" id="mobileToggle" aria-label="Toggle navigation">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="4" y1="12" x2="20" y2="12"></line>
                        <line x1="4" y1="6" x2="20" y2="6"></line>
                        <line x1="4" y1="18" x2="20" y2="18"></line>
                    </svg>
                </button>
            </div>
            <div class="cnm-navbar-right">
                <div class="cnm-profile-pill">
                    <div class="cnm-profile-avatar">
                        <?php echo esc_html(strtoupper(substr($dto->userName, 0, 1))); ?>
                    </div>
                    <div class="cnm-profile-info">
                        <span class="cnm-profile-name"><?php echo esc_html($dto->userName); ?></span>
                        <?php
                        $targetExam = get_user_meta($dto->studentId, 'cnm_target_exam', true);
                        if ($targetExam):
                        ?>
                        <span class="cnm-profile-exam">Target Exam: <?php echo esc_html($targetExam); ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </header>

        <!-- Dynamic Content Body -->
        <main class="cnm-main-content">
<?php endif; ?>

            <div class="cnm-test-mgmt-shell">
                <div class="cnm-test-mgmt-hero">
                    <div>
                        <div class="eyebrow cnm-u-text-gold cnm-fw-extrabold">REINFORCE + RISE · ACADEMIC SCORE TELEMETRY</div>
                        <h1 class="cnm-test-mgmt-title">Log Test Result</h1>
                        <p class="cnm-test-mgmt-sub">Record offline or external test scores to update your Weakness Radar, Mock Autopsy queue, and RISE rank trajectory.</p>
                    </div>
                    <div class="cnm-test-mgmt-actions">
                        <a href="<?php echo esc_url((string) $backHref); ?>" data-target="practice" onclick="if(window.cnmNavigateTo && document.getElementById('page-practice')){window.cnmNavigateTo('practice');return false;}" class="cnm-rh-btn cnm-rh-btn-secondary">
                            &larr; Practice Hub
                        </a>
                        <a href="<?php echo esc_url((string) $historyHref); ?>" data-target="test-history" onclick="if(window.cnmNavigateTo && document.getElementById('page-test-history')){window.cnmNavigateTo('test-history');return false;}" class="cnm-rh-btn cnm-rh-btn-primary">
                            📊 Test History &rarr;
                        </a>
                    </div>
                </div>

                <!-- Status Alert Card -->
                <div id="add-test-alert" class="hidden mb-6 p-4 rounded-lg border text-sm cnm-u-hidden cnm-p-3 cnm-radius-md cnm-u-mb-5 cnm-fs-md"></div>

                <!-- Unified Log Test Result Card -->
                <div class="cnm-card cnm-glass-card cnm-test-form-card">
                    <form id="add-offline-test-form" class="space-y-6 cnm-u-flex cnm-u-flex-col cnm-u-gap-6">
                        
                        <!-- SECTION 1: Test Information -->
                        <div class="cnm-form-section cnm-border-b cnm-pb-6">
                            <h3 class="cnm-fs-md cnm-fw-extrabold cnm-u-text-gold cnm-uppercase cnm-tracking-wider cnm-mb-4 cnm-u-flex cnm-u-items-center cnm-u-gap-2">
                                <span class="cnm-u-ib cnm-w-dot cnm-h-bar cnm-bg-gold cnm-radius-full"></span>
                                1. Test Information
                            </h3>
                            <div class="cnm-test-form-grid-3">
                                <div>
                                    <label for="offline_test_name" class="cnm-label-small cnm-u-block cnm-u-mb-2 cnm-text-secondary">Test Name</label>
                                    <input type="text" id="offline_test_name" class="cnm-input" placeholder="e.g. Minor Test 04" required>
                                </div>
                                <div>
                                    <label for="offline_test_date" class="cnm-label-small cnm-u-block cnm-u-mb-2 cnm-text-secondary">Attempt Date</label>
                                    <input type="date" id="offline_test_date" value="<?php echo esc_attr(wp_date('Y-m-d')); ?>" class="cnm-input" required>
                                </div>
                                <div>
                                    <label for="test_source" class="cnm-label-small cnm-u-block cnm-u-mb-2 cnm-text-secondary">Test Source</label>
                                    <select id="test_source" class="cnm-input">
                                        <option value="Allen">Allen</option>
                                        <option value="Aakash">Aakash</option>
                                        <option value="PW">PW (PhysicsWallah)</option>
                                        <option value="School">School</option>
                                        <option value="Self Practice">Self Practice</option>
                                        <option value="Other">Other</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- SECTION 2: Test Scope & Details -->
                        <div class="cnm-form-section cnm-border-b cnm-pb-6">
                            <h3 class="cnm-fs-md cnm-fw-extrabold cnm-u-text-gold cnm-uppercase cnm-tracking-wider cnm-mb-4 cnm-u-flex cnm-u-items-center cnm-u-gap-2">
                                <span class="cnm-u-ib cnm-w-dot cnm-h-bar cnm-bg-gold cnm-radius-full"></span>
                                2. Test Scope &amp; Selection
                            </h3>
                            <div class="cnm-u-flex cnm-u-flex-col cnm-gap-4">
                                <div>
                                    <label for="test_scope" class="cnm-label-small cnm-u-block cnm-u-mb-2 cnm-text-secondary">Test Scope</label>
                                    <select id="test_scope" class="cnm-input" required>
                                        <option value="full_syllabus">Full Syllabus Test</option>
                                        <option value="subject_test">Subject Test</option>
                                        <option value="chapter_test">Chapter Test</option>
                                    </select>
                                </div>

                                <!-- Subject Stream (Only for Full Syllabus) -->
                                <div id="wrapper-subject-stream">
                                    <label for="offline_subject_stream" class="cnm-label-small cnm-u-block cnm-u-mb-2 cnm-text-secondary">Subject Stream</label>
                                    <select id="offline_subject_stream" class="cnm-input">
                                        <option value="JEE">JEE (Physics, Chemistry, Maths)</option>
                                        <option value="NEET">NEET (Physics, Chemistry, Biology)</option>
                                    </select>
                                </div>

                                <!-- Academic Dropdowns (Conditional) -->
                                <div id="wrapper-subject-select" class="cnm-u-hidden">
                                    <label for="subject_id" class="cnm-label-small cnm-u-block cnm-u-mb-2 cnm-text-secondary">Subject</label>
                                    <select id="subject_id" class="cnm-input">
                                        <option value="">-- Select Subject --</option>
                                        <?php foreach (($subjects ?? []) as $subj) : ?>
                                            <option value="<?php echo esc_attr($subj->subject_id); ?>"><?php echo esc_html($subj->subject_name); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div id="wrapper-topic-select" class="cnm-u-hidden">
                                    <label for="topic_id" class="cnm-label-small cnm-u-block cnm-u-mb-2 cnm-text-secondary">Topic</label>
                                    <select id="topic_id" class="cnm-input">
                                        <option value="">-- Select Topic --</option>
                                    </select>
                                </div>

                                <div id="wrapper-subtopic-select" class="cnm-u-hidden">
                                    <label for="sub_topic_id" class="cnm-label-small cnm-u-block cnm-u-mb-2 cnm-text-secondary">Sub-topic / Chapter</label>
                                    <select id="sub_topic_id" class="cnm-input">
                                        <option value="">-- Select Sub-topic --</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- SECTION 3: Marks Entry -->
                        <div class="cnm-form-section cnm-border-b cnm-pb-6">
                            <h3 class="cnm-fs-md cnm-fw-extrabold cnm-u-text-gold cnm-uppercase cnm-tracking-wider cnm-mb-4 cnm-u-flex cnm-u-items-center cnm-u-gap-2">
                                <span class="cnm-u-ib cnm-w-dot cnm-h-bar cnm-bg-gold cnm-radius-full"></span>
                                3. Marks Entry
                            </h3>
                            <div class="cnm-u-flex cnm-u-flex-col cnm-gap-4">
                                <!-- Subject-Specific Marks (Only for Full Syllabus) -->
                                <div id="wrapper-marks-grid" class="cnm-test-form-grid-3 cnm-test-marks-subbox">
                                    <div>
                                        <label for="offline_physics_marks" class="cnm-label-small cnm-u-block cnm-mb-2 cnm-text-secondary">Physics Marks</label>
                                        <input type="number" step="0.01" id="offline_physics_marks" class="cnm-input" placeholder="0.00" required>
                                    </div>
                                    <div>
                                        <label for="offline_chemistry_marks" class="cnm-label-small cnm-u-block cnm-mb-2 cnm-text-secondary">Chemistry Marks</label>
                                        <input type="number" step="0.01" id="offline_chemistry_marks" class="cnm-input" placeholder="0.00" required>
                                    </div>
                                    <div id="field-math-bio-wrapper">
                                        <label for="offline_math_bio_marks" id="lbl-math-bio" class="cnm-label-small cnm-u-block cnm-mb-2 cnm-text-secondary">Mathematics Marks</label>
                                        <input type="number" step="0.01" id="offline_math_bio_marks" class="cnm-input" placeholder="0.00" required>
                                    </div>
                                </div>

                                <!-- Generic Score Obtained (For Subject/Chapter Test) -->
                                <div id="wrapper-score-obtained" class="cnm-u-hidden">
                                    <label for="offline_score_obtained" class="cnm-label-small cnm-u-block cnm-u-mb-2 cnm-text-secondary">Score Obtained</label>
                                    <input type="number" step="0.01" id="offline_score_obtained" class="cnm-input" placeholder="e.g. 84">
                                </div>

                                <!-- Maximum Marks -->
                                <div>
                                    <label for="offline_max_marks" class="cnm-label-small cnm-u-block cnm-u-mb-2 cnm-text-secondary">Maximum Score</label>
                                    <input type="number" step="0.01" id="offline_max_marks" min="1" class="cnm-input" placeholder="e.g. 300" required>
                                </div>
                            </div>
                        </div>

                        <!-- SECTION 4: Knowledge Gaps -->
                        <div id="wrapper-weakness-selection" class="cnm-form-section cnm-border-b cnm-pb-6">
                            <h3 class="cnm-fs-md cnm-fw-extrabold cnm-text-rose cnm-uppercase cnm-tracking-wider cnm-mb-2 cnm-u-flex cnm-u-items-center cnm-u-gap-2">
                                <span class="cnm-u-ib cnm-w-dot cnm-h-bar cnm-bg-danger-cta cnm-radius-full"></span>
                                4. Where Did You Lose Marks?
                            </h3>
                            <p class="cnm-fs-sm cnm-u-color-muted cnm-mb-3 cnm-leading-normal">
                                Select the chapters or concepts where you made mistakes in this test. These concepts will be added to your Weakness Radar for revision tracking.
                            </p>
                            <div id="weakness-checkbox-container" class="cnm-test-weakness-box">
                                <!-- Populated dynamically by JS -->
                            </div>
                        </div>

                        <!-- Submit Action -->
                        <button type="submit" id="btn-submit-test" class="cnm-btn cnm-btn-primary cnm-u-w-full cnm-min-h-touch cnm-pad-card-sm cnm-fs-base cnm-text-gold-ink cnm-fw-extrabold cnm-radius-md cnm-uppercase cnm-tracking-wider cnm-u-cursor-pointer cnm-border-none cnm-bg-gold-soft">
                            Save Test Result
                        </button>
                    </form>
                </div>
            </div>

<?php if (!$isEmbedded): ?>
        </main>
    </div>
</div>
<?php endif; ?>

<script id="cnmAddTestBoot" type="application/json"><?php echo wp_json_encode([
    'topics'      => $topics ?? [],
    'subTopics'   => $sub_topics ?? [],
    'studentId'   => (int) $student_id,
    'nonce'       => wp_create_nonce('wp_rest'),
    'redirectUrl' => site_url('/dashboard#test-history'),
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<?php cnm_enqueue_print_script('js/add-test-widgets.js', 'cnm-add-test-widgets', [], true, true); ?>

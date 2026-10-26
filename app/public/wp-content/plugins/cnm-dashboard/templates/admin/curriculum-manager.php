<?php
/**
 * Admin Curriculum & Course Management Template
 *
 * Provides comprehensive administration for the 5 CNM programs:
 * REWIRE, RECONNECT, REINFORCE, REFOCUS, and RISE.
 *
 * Supports:
 * - Course / Section / Lesson CRUD and ordering
 * - Validated shared academic taxonomy selection (Subject -> Topic -> Subtopic)
 * - Concept <-> Practice cross-program linking
 * - Protected PDF upload, viewing, and deletion
 * - Real-time validation and upload feedback
 * - Student progress inspection
 *
 * @var array  $courses          Enriched list of courses with sections, lessons, and resources.
 * @var array  $students         List of registered students for progress inspection.
 * @var array  $taxonomy         Full academic taxonomy (subjects, topics, subtopics).
 * @var array  $publishedLessons Published lessons for concept/practice link dropdowns.
 * @var string $version          Asset version string.
 */

$taxonomy = $taxonomy ?? [
    'subjects' => [],
    'topics' => [],
    'subtopics' => []
];
$publishedLessons = $publishedLessons ?? [];

$activeTab = 'curriculum';
include __DIR__ . '/nav-header.php';
?>
<div class="cnm-curriculum-admin-container" style="max-width: 1320px; margin: 0 auto; padding: 24px 20px; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; color: #f1f5f9;">
    <!-- Header -->
    <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 24px; border-bottom: 1px solid rgba(255,255,255,0.1); padding-bottom: 16px; flex-wrap: wrap; gap: 16px;">
        <div>
            <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 8px;">
                <a href="<?php echo esc_url(site_url('/admin')); ?>" style="color: #94a3b8; text-decoration: none; font-size: 13px;">&larr; Admin Portal</a>
                <span style="color: #475569;">|</span>
                <span style="color: #D6AF36; font-size: 13px; font-weight: 600;">LMS Curriculum & Content Engine</span>
            </div>
            <h1 style="font-size: 26px; font-weight: 800; color: #fff; margin: 0 0 6px 0;">Curriculum & Course Management</h1>
            <p style="color: #94a3b8; margin: 0; font-size: 14px;">Manage courses, sections, lectures, protected PDF resources, and academic taxonomy mappings.</p>
        </div>
        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
            <button type="button" class="cnm-btn" id="cnm-btn-toggle-inspector" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.15); color: #e2e8f0; padding: 9px 15px; border-radius: 6px; cursor: pointer; font-size: 13px; font-weight: 600;">
                📊 Student Inspector
            </button>
            <button type="button" class="cnm-btn" id="cnm-btn-open-create-course" style="background: #D6AF36; color: #000; border: none; padding: 9px 18px; border-radius: 6px; cursor: pointer; font-size: 13px; font-weight: 700;">
                + Create Course
            </button>
        </div>
    </div>

    <!-- Student Progress Inspector Card (Toggleable) -->
    <div id="cnm-student-inspector-card" style="display: none; background: #161c24; border: 1px solid rgba(214, 175, 54, 0.3); border-radius: 8px; padding: 20px; margin-bottom: 24px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
            <h3 style="margin: 0; color: #D6AF36; font-size: 16px; font-weight: 600;">Student Progress Inspector</h3>
            <button type="button" id="cnm-btn-close-inspector" style="background: transparent; border: none; color: #94a3b8; font-size: 20px; cursor: pointer;">&times;</button>
        </div>
        <div style="display: flex; gap: 12px; align-items: center; margin-bottom: 16px; flex-wrap: wrap;">
            <label for="cnm-inspector-student-select" style="color: #94a3b8; font-size: 13px;">Select Student:</label>
            <select id="cnm-inspector-student-select" style="background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 4px; padding: 7px 12px; font-size: 13px;">
                <option value="">-- Choose a student --</option>
                <?php foreach ($students as $student): ?>
                    <option value="<?php echo esc_attr($student->ID); ?>">
                        #<?php echo esc_html($student->ID); ?> - <?php echo esc_html($student->display_name); ?> (<?php echo esc_html($student->user_email); ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="button" id="cnm-btn-load-student-progress" style="background: #3b82f6; color: #fff; border: none; padding: 7px 16px; border-radius: 4px; font-size: 13px; font-weight: 600; cursor: pointer;">
                Load Progress
            </button>
        </div>
        <div id="cnm-inspector-results" style="display: none; background: #0b0f14; border-radius: 6px; padding: 16px;"></div>
    </div>

    <!-- Create / Edit Course Modal/Panel (Toggleable) -->
    <div id="cnm-create-course-panel" style="display: none; background: #161c24; border: 1px solid rgba(214,175,54,0.4); border-radius: 10px; padding: 24px; margin-bottom: 28px; box-shadow: 0 8px 30px rgba(0,0,0,0.4);">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px;">
            <h3 id="cnm-course-form-title" style="margin: 0; color: #fff; font-size: 18px; font-weight: 700;">Create New Course</h3>
            <button type="button" id="cnm-btn-close-create-course" style="background: transparent; border: none; color: #94a3b8; font-size: 20px; cursor: pointer;">&times;</button>
        </div>
        <form id="cnm-create-course-form" style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
            <input type="hidden" name="course_id" id="cnm-course-field-id" value="">
            <div>
                <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 5px;">Course Title *</label>
                <input type="text" name="title" id="cnm-course-field-title" required placeholder="e.g. Classical Mechanics Mastery" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 9px 12px; font-size: 13.5px;">
            </div>
            <div>
                <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 5px;">Program / Product Entitlement *</label>
                <select name="product_code" id="cnm-course-field-product" required style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 9px 12px; font-size: 13.5px;">
                    <option value="reconnect">RECONNECT (Conceptual Learning, Lectures & Notes)</option>
                    <option value="reinforce">REINFORCE (Problem-Solving, Exercises & Worked Solutions)</option>
                    <option value="refocus">REFOCUS (Study Execution & Mock Autopsy)</option>
                    <option value="rewire">REWIRE (Cognitive Reframing & Mindset)</option>
                    <option value="rise">RISE (Diagnostic Intelligence & Readiness)</option>
                    <option value="full_cnm">FULL_CNM (Universal Umbrella Access)</option>
                </select>
            </div>
            <div style="grid-column: 1 / -1;">
                <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 5px;">Description / Syllabus</label>
                <textarea name="description" id="cnm-course-field-description" rows="2" placeholder="Course overview and objectives..." style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 9px 12px; font-size: 13.5px;"></textarea>
            </div>
            <div>
                <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 5px;">Completion Threshold (%)</label>
                <input type="number" name="completion_threshold_pct" id="cnm-course-field-threshold" value="85" min="1" max="100" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 9px 12px; font-size: 13.5px;">
            </div>
            <div>
                <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 5px;">Initial Publication Status</label>
                <select name="status" id="cnm-course-field-status" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 9px 12px; font-size: 13.5px;">
                    <option value="draft">Draft (Hidden from students)</option>
                    <option value="published">Published (Visible to entitled students)</option>
                </select>
            </div>
            <div>
                <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 5px;">Sort Order</label>
                <input type="number" name="sort_order" id="cnm-course-field-sort" value="0" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 9px 12px; font-size: 13.5px;">
            </div>
            <div style="grid-column: 1 / -1; display: flex; justify-content: flex-end; gap: 10px; margin-top: 8px;">
                <button type="button" id="cnm-btn-cancel-create-course" style="background: transparent; color: #94a3b8; border: 1px solid rgba(255,255,255,0.2); padding: 8px 16px; border-radius: 5px; cursor: pointer; font-size: 13px;">Cancel</button>
                <button type="submit" id="cnm-btn-save-course-submit" style="background: #D6AF36; color: #000; border: none; font-weight: 700; padding: 8px 20px; border-radius: 5px; cursor: pointer; font-size: 13px;">Save Course</button>
            </div>
        </form>
    </div>

    <!-- Section Modal/Panel (Toggleable) -->
    <div id="cnm-section-modal" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.75); z-index: 9999; display: none; align-items: center; justify-content: center; padding: 20px;">
        <div style="background: #161c24; border: 1px solid rgba(255,255,255,0.15); border-radius: 10px; max-width: 520px; width: 100%; padding: 24px; box-shadow: 0 10px 40px rgba(0,0,0,0.5);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                <h3 id="cnm-section-modal-title" style="margin: 0; color: #fff; font-size: 17px; font-weight: 700;">Add Section</h3>
                <button type="button" id="cnm-btn-close-section-modal" style="background: transparent; border: none; color: #94a3b8; font-size: 20px; cursor: pointer;">&times;</button>
            </div>
            <form id="cnm-section-form">
                <input type="hidden" name="course_id" id="cnm-section-course-id" value="">
                <input type="hidden" name="section_id" id="cnm-section-id" value="">
                <div style="margin-bottom: 14px;">
                    <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 4px;">Section Title *</label>
                    <input type="text" name="title" id="cnm-section-title" required placeholder="e.g. Kinematics in One Dimension" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 8px 12px; font-size: 13.5px;">
                </div>
                <div style="margin-bottom: 14px;">
                    <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 4px;">Sort Order</label>
                    <input type="number" name="sort_order" id="cnm-section-sort" value="0" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 8px 12px; font-size: 13.5px;">
                </div>
                <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 18px;">
                    <button type="button" id="cnm-btn-cancel-section" style="background: transparent; color: #94a3b8; border: 1px solid rgba(255,255,255,0.2); padding: 8px 16px; border-radius: 5px; cursor: pointer;">Cancel</button>
                    <button type="submit" style="background: #3b82f6; color: #fff; border: none; font-weight: 700; padding: 8px 20px; border-radius: 5px; cursor: pointer;">Save Section</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Comprehensive Lesson Modal (Create / Edit with Taxonomy, Cross-Link, and PDF Upload) -->
    <div id="cnm-lesson-modal" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.8); z-index: 10000; align-items: center; justify-content: center; padding: 20px; overflow-y: auto;">
        <div style="background: #161c24; border: 1px solid rgba(214,175,54,0.4); border-radius: 12px; max-width: 780px; width: 100%; padding: 28px; box-shadow: 0 12px 50px rgba(0,0,0,0.6); max-height: 90vh; overflow-y: auto;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 12px;">
                <div>
                    <h3 id="cnm-lesson-modal-title" style="margin: 0; color: #fff; font-size: 19px; font-weight: 700;">Lesson Editor</h3>
                    <p style="margin: 4px 0 0 0; color: #94a3b8; font-size: 13px;">Configure lecture media, academic taxonomy, concept/practice linking, and protected PDF study notes.</p>
                </div>
                <button type="button" id="cnm-btn-close-lesson-modal" style="background: transparent; border: none; color: #94a3b8; font-size: 24px; cursor: pointer; line-height: 1;">&times;</button>
            </div>

            <!-- Error Banner in Modal -->
            <div id="cnm-lesson-modal-error" style="display: none; background: rgba(239,68,68,0.15); border: 1px solid rgba(239,68,68,0.4); color: #f87171; padding: 12px 16px; border-radius: 6px; font-size: 13px; margin-bottom: 18px;"></div>
            <!-- Success Banner in Modal -->
            <div id="cnm-lesson-modal-success" style="display: none; background: rgba(16,185,129,0.15); border: 1px solid rgba(16,185,129,0.4); color: #34d399; padding: 12px 16px; border-radius: 6px; font-size: 13px; margin-bottom: 18px;"></div>

            <form id="cnm-lesson-form">
                <input type="hidden" name="course_id" id="cnm-lesson-course-id" value="">
                <input type="hidden" name="lesson_id" id="cnm-lesson-id" value="">

                <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 14px; margin-bottom: 14px;">
                    <div>
                        <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 4px;">Lesson Title *</label>
                        <input type="text" name="title" id="cnm-lesson-title" required placeholder="e.g. Newton's Second Law & Free Body Diagrams" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 8px 12px; font-size: 13.5px;">
                    </div>
                    <div>
                        <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 4px;">Assign Section *</label>
                        <select name="section_id" id="cnm-lesson-section-id" required style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 8px 12px; font-size: 13.5px;"></select>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 14px; margin-bottom: 14px;">
                    <div>
                        <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 4px;">Duration (Seconds) *</label>
                        <input type="number" name="duration_seconds" id="cnm-lesson-duration" required min="1" value="600" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 8px 12px; font-size: 13.5px;">
                    </div>
                    <div>
                        <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 4px;">Status</label>
                        <select name="status" id="cnm-lesson-status" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 8px 12px; font-size: 13.5px;">
                            <option value="draft">Draft (Hidden)</option>
                            <option value="published">Published</option>
                        </select>
                    </div>
                    <div>
                        <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 4px;">Sort Order</label>
                        <input type="number" name="sort_order" id="cnm-lesson-sort" value="0" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 8px 12px; font-size: 13.5px;">
                    </div>
                </div>

                <div style="margin-bottom: 14px;">
                    <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 4px;">Media Reference (Local Fixture File)</label>
                    <input type="text" name="media_reference" id="cnm-lesson-media-ref" value="sample_lecture.mp4" placeholder="e.g. sample_lecture.mp4" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 8px 12px; font-size: 13.5px;">
                    <span style="font-size: 11.5px; color: #64748b; margin-top: 3px; display: block;">Local fixture delivered through signed, time-limited token endpoint.</span>
                </div>

                <!-- Academic Taxonomy Group -->
                <div style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08); border-radius: 8px; padding: 14px 16px; margin-bottom: 16px;">
                    <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 10px;">
                        <span style="color: #D6AF36; font-size: 13px; font-weight: 700;">Shared Academic Taxonomy Mapping</span>
                        <span style="color: #64748b; font-size: 11.5px;">(Validated Subject &rarr; Topic &rarr; Subtopic)</span>
                    </div>
                    <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 12px;">
                        <div>
                            <label style="display: block; color: #94a3b8; font-size: 11.5px; margin-bottom: 3px;">1. Subject</label>
                            <select name="subject_id" id="cnm-lesson-tax-subject" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 4px; padding: 7px 10px; font-size: 12.5px;">
                                <option value="">-- Select Subject --</option>
                                <?php foreach ($taxonomy['subjects'] as $sub): ?>
                                    <option value="<?php echo esc_attr($sub['subject_id']); ?>"><?php echo esc_html($sub['subject_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label style="display: block; color: #94a3b8; font-size: 11.5px; margin-bottom: 3px;">2. Chapter / Topic</label>
                            <select name="topic_id" id="cnm-lesson-tax-topic" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 4px; padding: 7px 10px; font-size: 12.5px;">
                                <option value="">-- Select Topic --</option>
                            </select>
                        </div>
                        <div>
                            <label style="display: block; color: #94a3b8; font-size: 11.5px; margin-bottom: 3px;">3. Subtopic</label>
                            <select name="sub_topic_id" id="cnm-lesson-tax-subtopic" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 4px; padding: 7px 10px; font-size: 12.5px;">
                                <option value="">-- Select Subtopic --</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Concept <-> Practice Linking Group -->
                <div style="background: rgba(59,130,246,0.04); border: 1px solid rgba(59,130,246,0.2); border-radius: 8px; padding: 14px 16px; margin-bottom: 16px;">
                    <div style="color: #60a5fa; font-size: 13px; font-weight: 700; margin-bottom: 8px;">Cross-Program Linking (Concept &harr; Practice)</div>
                    <div id="cnm-crosslink-container">
                        <label id="cnm-crosslink-label" style="display: block; color: #94a3b8; font-size: 12px; margin-bottom: 4px;">Link to Complementary Lesson</label>
                        <select name="linked_lesson_id" id="cnm-lesson-crosslink" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 4px; padding: 8px 12px; font-size: 13px;">
                            <option value="">-- None (Standalone) --</option>
                            <?php foreach ($publishedLessons as $pl): ?>
                                <option value="<?php echo esc_attr($pl['id']); ?>" data-product="<?php echo esc_attr(strtolower($pl['product_code'])); ?>">
                                    [<?php echo esc_html(strtoupper($pl['product_code'])); ?>] <?php echo esc_html($pl['title']); ?> (<?php echo esc_html($pl['course_title']); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- Protected PDF Resource Group -->
                <div style="background: rgba(214,175,54,0.04); border: 1px solid rgba(214,175,54,0.25); border-radius: 8px; padding: 16px; margin-bottom: 18px;">
                    <div style="color: #D6AF36; font-size: 13.5px; font-weight: 700; margin-bottom: 10px; display: flex; align-items: center; gap: 8px;">
                        <span>📄 Protected PDF Study Notes / Worksheet</span>
                    </div>

                    <!-- Existing Attached PDF Card -->
                    <div id="cnm-attached-resource-box" style="display: none; background: #0f141a; border: 1px solid rgba(255,255,255,0.1); border-radius: 6px; padding: 12px 16px; margin-bottom: 12px; justify-content: space-between; align-items: center;">
                        <div style="display: flex; align-items: center; gap: 10px;">
                            <span style="font-size: 20px;">📄</span>
                            <div>
                                <div id="cnm-attached-resource-title" style="color: #fff; font-weight: 600; font-size: 13.5px;"></div>
                                <div id="cnm-attached-resource-meta" style="color: #64748b; font-size: 12px;"></div>
                            </div>
                        </div>
                        <div style="display: flex; gap: 8px;">
                            <a id="cnm-attached-resource-view" href="#" target="_blank" style="background: rgba(255,255,255,0.08); color: #cbd5e1; border: 1px solid rgba(255,255,255,0.15); padding: 5px 10px; border-radius: 4px; font-size: 12px; text-decoration: none;">View</a>
                            <button type="button" id="cnm-btn-delete-resource" style="background: rgba(239,68,68,0.15); color: #f87171; border: 1px solid rgba(239,68,68,0.3); padding: 5px 10px; border-radius: 4px; font-size: 12px; cursor: pointer;">Remove PDF</button>
                        </div>
                    </div>

                    <!-- Upload Form Controls -->
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                        <div>
                            <label style="display: block; color: #94a3b8; font-size: 12px; margin-bottom: 3px;">Resource Document Title</label>
                            <input type="text" id="cnm-upload-resource-title" placeholder="e.g. Chapter 4 Concept Notes" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 4px; padding: 7px 10px; font-size: 12.5px;">
                        </div>
                        <div>
                            <label style="display: block; color: #94a3b8; font-size: 12px; margin-bottom: 3px;">Select PDF File (.pdf only, max 25MB)</label>
                            <input type="file" id="cnm-upload-resource-file" accept="application/pdf,.pdf" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #94a3b8; border: 1px solid rgba(255,255,255,0.2); border-radius: 4px; padding: 6px 10px; font-size: 12px;">
                        </div>
                    </div>
                    <div id="cnm-upload-progress-text" style="display: none; color: #3b82f6; font-size: 12px; margin-top: 8px;">Uploading protected PDF...</div>
                </div>

                <div style="display: flex; justify-content: flex-end; gap: 10px; border-top: 1px solid rgba(255,255,255,0.08); padding-top: 16px;">
                    <button type="button" id="cnm-btn-cancel-lesson" style="background: transparent; color: #94a3b8; border: 1px solid rgba(255,255,255,0.2); padding: 9px 18px; border-radius: 5px; cursor: pointer; font-size: 13.5px;">Cancel</button>
                    <button type="submit" id="cnm-btn-save-lesson-submit" style="background: #D6AF36; color: #000; border: none; font-weight: 700; padding: 9px 24px; border-radius: 5px; cursor: pointer; font-size: 13.5px;">Save Lesson</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Checkpoint Modal (Manage Lesson Checkpoint) -->
    <div id="cnm-checkpoint-modal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.85); z-index: 10000; overflow-y: auto; padding: 30px 20px; box-sizing: border-box;">
        <div style="max-width: 860px; margin: 0 auto; background: #161c24; border: 1px solid rgba(214,175,54,0.4); border-radius: 12px; padding: 28px; box-shadow: 0 10px 40px rgba(0,0,0,0.6);">
            <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 20px; border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 16px;">
                <div>
                    <h3 id="cnm-chk-modal-heading" style="margin: 0 0 6px 0; color: #fff; font-size: 19px; font-weight: 700;">Manage Learning Checkpoint</h3>
                    <div id="cnm-chk-lesson-subtitle" style="color: #94a3b8; font-size: 13px;">Lesson: <strong id="cnm-chk-lesson-title-display" style="color: #D6AF36;"></strong></div>
                </div>
                <button type="button" id="cnm-btn-close-checkpoint-modal" style="background: transparent; border: none; color: #94a3b8; font-size: 24px; cursor: pointer;">&times;</button>
            </div>

            <div id="cnm-chk-alert-error" style="display: none; background: rgba(239,68,68,0.15); border: 1px solid rgba(239,68,68,0.3); color: #f87171; border-radius: 6px; padding: 12px; font-size: 13px; margin-bottom: 16px;"></div>
            <div id="cnm-chk-alert-success" style="display: none; background: rgba(16,185,129,0.15); border: 1px solid rgba(16,185,129,0.3); color: #34d399; border-radius: 6px; padding: 12px; font-size: 13px; margin-bottom: 16px;"></div>

            <form id="cnm-checkpoint-form">
                <input type="hidden" id="cnm-chk-lesson-id" value="">
                <input type="hidden" id="cnm-chk-id" value="">

                <div style="display: grid; grid-template-columns: 2fr 1fr 1fr; gap: 14px; margin-bottom: 20px;">
                    <div>
                        <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 4px;">Checkpoint Title *</label>
                        <input type="text" id="cnm-chk-title" required placeholder="e.g. Real Gas Equations Concept Checkpoint" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 8px 12px; font-size: 13px;">
                    </div>
                    <div>
                        <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 4px;">Passing Score (%)</label>
                        <input type="number" id="cnm-chk-passing-percentage" value="70" min="0" max="100" style="width: 100%; box-sizing: border-box; background: #0f141a; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 8px 12px; font-size: 13px;">
                    </div>
                    <div>
                        <label style="display: block; color: #94a3b8; font-size: 12.5px; margin-bottom: 4px;">Status</label>
                        <div id="cnm-chk-status-badge" style="padding: 9px 12px; background: rgba(255,255,255,0.05); border-radius: 5px; font-size: 12.5px; font-weight: 700; color: #94a3b8; text-align: center;">Draft</div>
                    </div>
                </div>

                <!-- Questions Container -->
                <div style="margin-bottom: 24px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                        <h4 style="margin: 0; color: #D6AF36; font-size: 15px; font-weight: 700;">Multiple-Choice Questions</h4>
                        <button type="button" id="cnm-btn-add-checkpoint-question" style="background: rgba(214,175,54,0.15); color: #D6AF36; border: 1px solid rgba(214,175,54,0.3); padding: 6px 14px; border-radius: 5px; font-size: 12.5px; font-weight: 600; cursor: pointer;">
                            + Add Question
                        </button>
                    </div>

                    <div id="cnm-chk-questions-list" style="display: flex; flex-direction: column; gap: 16px;">
                        <!-- Dynamic Question Cards rendered here -->
                    </div>
                </div>

                <!-- Action Footer Controls -->
                <div style="display: flex; justify-content: space-between; align-items: center; border-top: 1px solid rgba(255,255,255,0.08); padding-top: 18px; flex-wrap: wrap; gap: 12px;">
                    <div style="display: flex; gap: 10px;">
                        <button type="button" id="cnm-btn-publish-checkpoint-submit" style="background: #10b981; color: #fff; border: none; font-weight: 700; padding: 9px 18px; border-radius: 5px; cursor: pointer; font-size: 13px;">
                            ● Publish Checkpoint
                        </button>
                        <button type="button" id="cnm-btn-unpublish-checkpoint-submit" style="display: none; background: rgba(239,68,68,0.15); color: #f87171; border: 1px solid rgba(239,68,68,0.3); font-weight: 600; padding: 9px 18px; border-radius: 5px; cursor: pointer; font-size: 13px;">
                            ○ Revert to Draft
                        </button>
                    </div>
                    <div style="display: flex; gap: 10px;">
                        <button type="button" id="cnm-btn-cancel-checkpoint" style="background: transparent; color: #94a3b8; border: 1px solid rgba(255,255,255,0.2); padding: 9px 18px; border-radius: 5px; cursor: pointer; font-size: 13px;">Cancel</button>
                        <button type="submit" id="cnm-btn-save-checkpoint-submit" style="background: #D6AF36; color: #000; border: none; font-weight: 700; padding: 9px 24px; border-radius: 5px; cursor: pointer; font-size: 13.5px;">Save Checkpoint</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Program Filter Pills -->
    <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 22px;">
        <button type="button" class="cnm-filter-pill active" data-filter="all" style="background: #D6AF36; color: #000; border: none; padding: 6px 15px; border-radius: 20px; font-size: 12.5px; font-weight: 700; cursor: pointer;">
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
            <button type="button" class="cnm-filter-pill" data-filter="<?php echo esc_attr($code); ?>" style="background: rgba(255,255,255,0.06); color: #cbd5e1; border: 1px solid rgba(255,255,255,0.12); padding: 6px 15px; border-radius: 20px; font-size: 12.5px; font-weight: 600; cursor: pointer;">
                <?php echo esc_html($label); ?> (<?php echo $count; ?>)
            </button>
        <?php endforeach; ?>
    </div>

    <!-- Course Tree List -->
    <div id="cnm-courses-admin-list" style="display: flex; flex-direction: column; gap: 20px;">
        <?php if (empty($courses)): ?>
            <div style="background: #161c24; border: 1px dashed rgba(255,255,255,0.15); border-radius: 10px; padding: 40px; text-align: center; color: #94a3b8;">
                <p style="margin: 0 0 8px 0; font-size: 17px; color: #fff; font-weight: 700;">No courses created yet.</p>
                <p style="margin: 0; font-size: 13.5px;">Click "+ Create Course" above to build the curriculum hierarchy.</p>
            </div>
        <?php else: ?>
            <?php foreach ($courses as $c): 
                $isPublished = ($c['status'] ?? 'draft') === 'published';
                $sections = $c['sections'] ?? [];
                $unsectioned = $c['unsectioned_lessons'] ?? [];
                $totalLessons = 0;
                foreach ($sections as $s) {
                    $totalLessons += count($s['lessons'] ?? []);
                }
                $totalLessons += count($unsectioned);
            ?>
                <div class="cnm-course-admin-row" data-course-id="<?php echo esc_attr($c['id']); ?>" data-product="<?php echo esc_attr(strtolower($c['product_code'] ?? '')); ?>" style="background: #161c24; border: 1px solid rgba(255,255,255,0.1); border-radius: 10px; overflow: hidden; box-shadow: 0 4px 16px rgba(0,0,0,0.2);">
                    <!-- Course Header Bar -->
                    <div style="display: flex; justify-content: space-between; align-items: center; padding: 16px 20px; background: rgba(255,255,255,0.03); border-bottom: 1px solid rgba(255,255,255,0.06); flex-wrap: wrap; gap: 12px;">
                        <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
                            <span style="font-size: 11px; font-weight: 800; padding: 3px 8px; border-radius: 4px; background: rgba(214,175,54,0.15); color: #D6AF36; border: 1px solid rgba(214,175,54,0.3); text-transform: uppercase;">
                                <?php echo esc_html($c['product_code'] ?? 'GENERAL'); ?>
                            </span>
                            <span style="font-weight: 700; font-size: 17px; color: #fff;">
                                <?php echo esc_html($c['title']); ?>
                            </span>
                            <span style="font-size: 12.5px; color: #64748b;">
                                (#<?php echo esc_html($c['id']); ?> &bull; <?php echo count($sections); ?> Sections &bull; <?php echo $totalLessons; ?> Lessons)
                            </span>
                        </div>
                        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                            <!-- Publication Toggle -->
                            <button type="button" class="cnm-toggle-course-status-btn" data-course-id="<?php echo esc_attr($c['id']); ?>" data-current-status="<?php echo esc_attr($c['status'] ?? 'draft'); ?>" style="background: <?php echo $isPublished ? 'rgba(16,185,129,0.15)' : 'rgba(239,68,68,0.15)'; ?>; color: <?php echo $isPublished ? '#34d399' : '#f87171'; ?>; border: 1px solid <?php echo $isPublished ? 'rgba(16,185,129,0.3)' : 'rgba(239,68,68,0.3)'; ?>; font-size: 11.5px; font-weight: 700; padding: 5px 11px; border-radius: 5px; cursor: pointer;">
                                <?php echo $isPublished ? '● Published' : '○ Draft'; ?>
                            </button>
                            <!-- Add Section Button -->
                            <button type="button" class="cnm-btn-add-section" data-course-id="<?php echo esc_attr($c['id']); ?>" data-course-title="<?php echo esc_attr($c['title']); ?>" style="background: rgba(59,130,246,0.15); color: #60a5fa; border: 1px solid rgba(59,130,246,0.3); font-size: 11.5px; font-weight: 600; padding: 5px 11px; border-radius: 5px; cursor: pointer;">
                                + Add Section
                            </button>
                            <!-- Edit Course Button -->
                            <button type="button" class="cnm-btn-edit-course" data-course='<?php echo esc_attr(json_encode($c)); ?>' style="background: rgba(255,255,255,0.06); color: #cbd5e1; border: 1px solid rgba(255,255,255,0.15); font-size: 11.5px; font-weight: 600; padding: 5px 11px; border-radius: 5px; cursor: pointer;">
                                Edit Course
                            </button>
                            <!-- Delete Course Button -->
                            <button type="button" class="cnm-btn-delete-course" data-course-id="<?php echo esc_attr($c['id']); ?>" style="background: transparent; color: #ef4444; border: 1px solid rgba(239,68,68,0.25); font-size: 11.5px; padding: 5px 9px; border-radius: 5px; cursor: pointer;">
                                🗑
                            </button>
                        </div>
                    </div>

                    <!-- Course Sections & Lessons Content -->
                    <div style="padding: 16px 20px;">
                        <?php if (empty($sections) && empty($unsectioned)): ?>
                            <p style="color: #64748b; font-size: 13.5px; margin: 0; font-style: italic;">No sections or lessons created in this course yet. Click "+ Add Section" above to begin.</p>
                        <?php else: ?>
                            <div style="display: flex; flex-direction: column; gap: 14px;">
                                <?php foreach ($sections as $sec): 
                                    $lessons = $sec['lessons'] ?? [];
                                ?>
                                    <div class="cnm-section-card" data-section-id="<?php echo esc_attr($sec['id']); ?>" style="background: #0f141a; border: 1px solid rgba(255,255,255,0.06); border-radius: 8px; padding: 14px 18px;">
                                        <!-- Section Header -->
                                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; flex-wrap: wrap; gap: 8px;">
                                            <div style="display: flex; align-items: center; gap: 8px;">
                                                <span style="color: #D6AF36; font-size: 14px;">📂</span>
                                                <span style="color: #e2e8f0; font-weight: 700; font-size: 14.5px;">
                                                    <?php echo esc_html($sec['title']); ?>
                                                </span>
                                                <span style="color: #64748b; font-size: 12px;">
                                                    (Order: <?php echo esc_html($sec['sort_order'] ?? 0); ?> &bull; <?php echo count($lessons); ?> Lessons)
                                                </span>
                                            </div>
                                            <div style="display: flex; align-items: center; gap: 8px;">
                                                <button type="button" class="cnm-btn-add-lesson" data-course-id="<?php echo esc_attr($c['id']); ?>" data-product-code="<?php echo esc_attr(strtolower($c['product_code'] ?? '')); ?>" data-section-id="<?php echo esc_attr($sec['id']); ?>" style="background: #D6AF36; color: #000; border: none; font-size: 11.5px; font-weight: 700; padding: 4px 10px; border-radius: 4px; cursor: pointer;">
                                                    + Add Lesson
                                                </button>
                                                <button type="button" class="cnm-btn-edit-section" data-section='<?php echo esc_attr(json_encode($sec)); ?>' style="background: rgba(255,255,255,0.06); color: #cbd5e1; border: 1px solid rgba(255,255,255,0.12); font-size: 11px; padding: 4px 8px; border-radius: 4px; cursor: pointer;">
                                                    Edit
                                                </button>
                                                <button type="button" class="cnm-btn-delete-section" data-section-id="<?php echo esc_attr($sec['id']); ?>" style="background: transparent; color: #ef4444; border: 1px solid rgba(239,68,68,0.25); font-size: 11px; padding: 4px 7px; border-radius: 4px; cursor: pointer;">
                                                    🗑
                                                </button>
                                            </div>
                                        </div>

                                        <!-- Lessons List -->
                                        <?php if (empty($lessons)): ?>
                                            <div style="padding-left: 12px; color: #64748b; font-size: 12.5px; font-style: italic;">
                                                No lessons in this section.
                                            </div>
                                        <?php else: ?>
                                            <div style="display: flex; flex-direction: column; gap: 8px; padding-left: 14px; border-left: 2px solid rgba(255,255,255,0.08);">
                                                <?php foreach ($lessons as $les): 
                                                    $isLesPublished = ($les['status'] ?? 'draft') === 'published';
                                                    $hasPdf = !empty($les['has_resource']);
                                                ?>
                                                    <div class="cnm-lesson-row" data-lesson-id="<?php echo esc_attr($les['id']); ?>" style="display: flex; justify-content: space-between; align-items: center; background: rgba(255,255,255,0.02); border: 1px solid rgba(255,255,255,0.04); border-radius: 6px; padding: 10px 14px; flex-wrap: wrap; gap: 10px;">
                                                        <div>
                                                            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                                                <span style="color: #D6AF36; font-weight: 700; font-size: 12px;">#<?php echo esc_html($les['sort_order'] ?? 0); ?></span>
                                                                <strong style="color: #fff; font-size: 14px;"><?php echo esc_html($les['title']); ?></strong>
                                                                <span style="color: #64748b; font-size: 12px;">(<?php echo gmdate('i:s', (int) ($les['duration_seconds'] ?? 0)); ?>)</span>
                                                                <?php if ($hasPdf): ?>
                                                                    <span style="font-size: 11px; background: rgba(59,130,246,0.15); color: #60a5fa; border: 1px solid rgba(59,130,246,0.3); padding: 2px 7px; border-radius: 4px; font-weight: 600;">
                                                                        📄 <?php echo esc_html($les['resource_title'] ?: 'PDF Notes'); ?>
                                                                    </span>
                                                                <?php endif; ?>
                                                            </div>

                                                            <!-- Taxonomy Breadcrumb & Crosslink -->
                                                            <div style="font-size: 12px; color: #94a3b8; margin-top: 4px; display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                                                <?php if (!empty($les['subject_name'])): ?>
                                                                    <span>📚 <?php echo esc_html($les['subject_name']); ?> &rsaquo; <?php echo esc_html($les['topic_name'] ?? ''); ?> &rsaquo; <strong><?php echo esc_html($les['sub_topic_name'] ?? ''); ?></strong></span>
                                                                <?php else: ?>
                                                                    <span style="color: #64748b;">(No taxonomy mapped)</span>
                                                                <?php endif; ?>

                                                                <?php if (!empty($les['linked_practice_lesson_id'])): ?>
                                                                    <span style="color: #60a5fa;">&bull; 🔗 Linked Practice: Lesson #<?php echo esc_html($les['linked_practice_lesson_id']); ?></span>
                                                                <?php endif; ?>
                                                                <?php if (!empty($les['linked_concept_lesson_id'])): ?>
                                                                    <span style="color: #D6AF36;">&bull; 🔗 Linked Concept: Lesson #<?php echo esc_html($les['linked_concept_lesson_id']); ?></span>
                                                                <?php endif; ?>
                                                            </div>
                                                        </div>

                                                        <div style="display: flex; align-items: center; gap: 8px;">
                                                            <!-- Lesson Status Toggle -->
                                                            <button type="button" class="cnm-toggle-lesson-status-btn" data-lesson-id="<?php echo esc_attr($les['id']); ?>" data-current-status="<?php echo esc_attr($les['status'] ?? 'draft'); ?>" style="background: <?php echo $isLesPublished ? 'rgba(16,185,129,0.15)' : 'rgba(239,68,68,0.15)'; ?>; color: <?php echo $isLesPublished ? '#34d399' : '#f87171'; ?>; border: 1px solid <?php echo $isLesPublished ? 'rgba(16,185,129,0.3)' : 'rgba(239,68,68,0.3)'; ?>; font-size: 11px; font-weight: 700; padding: 3px 9px; border-radius: 4px; cursor: pointer;">
                                                                <?php echo $isLesPublished ? '● Published' : '○ Draft'; ?>
                                                            </button>
                                                            <!-- Edit Lesson Button -->
                                                            <button type="button" class="cnm-btn-edit-lesson" data-lesson-id="<?php echo esc_attr($les['id']); ?>" data-lesson='<?php echo esc_attr(json_encode($les)); ?>' data-course-id="<?php echo esc_attr($c['id']); ?>" data-product-code="<?php echo esc_attr(strtolower($c['product_code'] ?? '')); ?>" style="background: rgba(255,255,255,0.06); color: #cbd5e1; border: 1px solid rgba(255,255,255,0.12); font-size: 11.5px; padding: 4px 9px; border-radius: 4px; cursor: pointer;">
                                                                Edit &amp; PDF
                                                            </button>
                                                            <!-- Delete Lesson Button -->
                                                            <button type="button" class="cnm-btn-manage-checkpoint" data-lesson-id="<?php echo esc_attr($les['id']); ?>" data-lesson-title="<?php echo esc_attr($les['title']); ?>" style="background: rgba(214,175,54,0.12); color: #D6AF36; border: 1px solid rgba(214,175,54,0.3); font-size: 11.5px; padding: 4px 9px; border-radius: 4px; cursor: pointer; font-weight: 600;">🎯 Checkpoint</button>
                                                            <button type="button" class="cnm-btn-delete-lesson" data-lesson-id="<?php echo esc_attr($les['id']); ?>" style="background: transparent; color: #ef4444; border: 1px solid rgba(239,68,68,0.25); font-size: 11px; padding: 4px 7px; border-radius: 4px; cursor: pointer;">
                                                                🗑
                                                            </button>
                                                        </div>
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
window.cnm_curriculum = {
    taxonomy: <?php echo json_encode($taxonomy); ?>,
    publishedLessons: <?php echo json_encode($publishedLessons); ?>,
    courses: <?php echo json_encode($courses); ?>
};

document.addEventListener('DOMContentLoaded', function() {
    var restHeaders = {
        'Content-Type': 'application/json',
        'X-WP-Nonce': (typeof cnm_rest !== 'undefined' ? cnm_rest.nonce : '')
    };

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

    // 2. Course Status Toggle
    document.querySelectorAll('.cnm-toggle-course-status-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var courseId = btn.getAttribute('data-course-id');
            var currStatus = btn.getAttribute('data-current-status');
            var newStatus = currStatus === 'published' ? 'draft' : 'published';
            btn.disabled = true;
            btn.textContent = 'Updating...';

            fetch('/wp-json/cnm-dashboard/v1/courses/' + courseId, {
                method: 'POST',
                headers: restHeaders,
                body: JSON.stringify({ status: newStatus })
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.success) window.location.reload();
                else { alert('Failed: ' + (d.message || d.error)); btn.disabled = false; }
            });
        });
    });

    // 3. Lesson Status Toggle
    document.querySelectorAll('.cnm-toggle-lesson-status-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var lessonId = btn.getAttribute('data-lesson-id');
            var currStatus = btn.getAttribute('data-current-status');
            var newStatus = currStatus === 'published' ? 'draft' : 'published';
            btn.disabled = true;
            btn.textContent = '...';

            fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId, {
                method: 'POST',
                headers: restHeaders,
                body: JSON.stringify({ status: newStatus })
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.success) window.location.reload();
                else { alert('Failed: ' + (d.message || d.error)); btn.disabled = false; }
            });
        });
    });

    // 4. Create / Edit Course Modal
    var openCreateCourseBtn = document.getElementById('cnm-btn-open-create-course');
    var coursePanel = document.getElementById('cnm-create-course-panel');
    var closeCourseBtn = document.getElementById('cnm-btn-close-create-course');
    var cancelCourseBtn = document.getElementById('cnm-btn-cancel-create-course');
    var courseForm = document.getElementById('cnm-create-course-form');

    if (openCreateCourseBtn && coursePanel) {
        openCreateCourseBtn.addEventListener('click', function() {
            document.getElementById('cnm-course-form-title').textContent = 'Create New Course';
            document.getElementById('cnm-course-field-id').value = '';
            courseForm.reset();
            coursePanel.style.display = 'block';
            coursePanel.scrollIntoView({ behavior: 'smooth' });
        });
    }
    var hideCoursePanel = function() { if (coursePanel) coursePanel.style.display = 'none'; };
    if (closeCourseBtn) closeCourseBtn.addEventListener('click', hideCoursePanel);
    if (cancelCourseBtn) cancelCourseBtn.addEventListener('click', hideCoursePanel);

    document.querySelectorAll('.cnm-btn-edit-course').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var data = JSON.parse(btn.getAttribute('data-course'));
            document.getElementById('cnm-course-form-title').textContent = 'Edit Course #' + data.id;
            document.getElementById('cnm-course-field-id').value = data.id;
            document.getElementById('cnm-course-field-title').value = data.title || '';
            document.getElementById('cnm-course-field-product').value = data.product_code || 'reconnect';
            document.getElementById('cnm-course-field-description').value = data.description || '';
            document.getElementById('cnm-course-field-threshold').value = data.completion_threshold_pct || 85;
            document.getElementById('cnm-course-field-status').value = data.status || 'draft';
            document.getElementById('cnm-course-field-sort').value = data.sort_order || 0;
            coursePanel.style.display = 'block';
            coursePanel.scrollIntoView({ behavior: 'smooth' });
        });
    });

    document.querySelectorAll('.cnm-btn-delete-course').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var courseId = btn.getAttribute('data-course-id');
            if (!confirm('Are you sure you want to delete Course #' + courseId + '? All sections and lessons inside will be permanently deleted.')) return;
            fetch('/wp-json/cnm-dashboard/v1/courses/' + courseId, { method: 'DELETE', headers: restHeaders })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.success) window.location.reload();
                else alert('Error: ' + (d.message || d.error));
            });
        });
    });

    if (courseForm) {
        courseForm.addEventListener('submit', function(e) {
            e.preventDefault();
            var courseId = document.getElementById('cnm-course-field-id').value;
            var payload = {
                title: document.getElementById('cnm-course-field-title').value,
                product_code: document.getElementById('cnm-course-field-product').value,
                description: document.getElementById('cnm-course-field-description').value,
                completion_threshold_pct: parseInt(document.getElementById('cnm-course-field-threshold').value, 10),
                status: document.getElementById('cnm-course-field-status').value,
                sort_order: parseInt(document.getElementById('cnm-course-field-sort').value, 10)
            };

            var url = courseId ? ('/wp-json/cnm-dashboard/v1/courses/' + courseId) : '/wp-json/cnm-dashboard/v1/courses';
            fetch(url, { method: 'POST', headers: restHeaders, body: JSON.stringify(payload) })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.success) window.location.reload();
                else alert('Error: ' + (d.message || d.error));
            })
            .catch(function(err) { alert('Request failed: ' + err.message); });
        });
    }

    // 5. Section Modal
    var sectionModal = document.getElementById('cnm-section-modal');
    var sectionForm = document.getElementById('cnm-section-form');
    var closeSectionBtn = document.getElementById('cnm-btn-close-section-modal');
    var cancelSectionBtn = document.getElementById('cnm-btn-cancel-section');

    var hideSectionModal = function() { if (sectionModal) sectionModal.style.display = 'none'; };
    if (closeSectionBtn) closeSectionBtn.addEventListener('click', hideSectionModal);
    if (cancelSectionBtn) cancelSectionBtn.addEventListener('click', hideSectionModal);

    document.querySelectorAll('.cnm-btn-add-section').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var courseId = btn.getAttribute('data-course-id');
            var courseTitle = btn.getAttribute('data-course-title');
            document.getElementById('cnm-section-modal-title').textContent = 'Add Section (' + courseTitle + ')';
            document.getElementById('cnm-section-course-id').value = courseId;
            document.getElementById('cnm-section-id').value = '';
            sectionForm.reset();
            sectionModal.style.display = 'flex';
        });
    });

    document.querySelectorAll('.cnm-btn-edit-section').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var data = JSON.parse(btn.getAttribute('data-section'));
            document.getElementById('cnm-section-modal-title').textContent = 'Edit Section #' + data.id;
            document.getElementById('cnm-section-course-id').value = data.course_id;
            document.getElementById('cnm-section-id').value = data.id;
            document.getElementById('cnm-section-title').value = data.title || '';
            document.getElementById('cnm-section-sort').value = data.sort_order || 0;
            sectionModal.style.display = 'flex';
        });
    });

    document.querySelectorAll('.cnm-btn-delete-section').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var sectionId = btn.getAttribute('data-section-id');
            if (!confirm('Are you sure you want to delete this section?')) return;
            fetch('/wp-json/cnm-dashboard/v1/courses/sections/' + sectionId, { method: 'DELETE', headers: restHeaders })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.success) window.location.reload();
                else alert('Error: ' + (d.message || d.error));
            });
        });
    });

    if (sectionForm) {
        sectionForm.addEventListener('submit', function(e) {
            e.preventDefault();
            var sectionId = document.getElementById('cnm-section-id').value;
            var courseId = document.getElementById('cnm-section-course-id').value;
            var payload = {
                course_id: parseInt(courseId, 10),
                title: document.getElementById('cnm-section-title').value,
                sort_order: parseInt(document.getElementById('cnm-section-sort').value, 10)
            };

            var url = sectionId ? ('/wp-json/cnm-dashboard/v1/courses/sections/' + sectionId) : ('/wp-json/cnm-dashboard/v1/courses/' + courseId + '/sections');
            fetch(url, { method: 'POST', headers: restHeaders, body: JSON.stringify(payload) })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.success) window.location.reload();
                else alert('Error: ' + (d.message || d.error));
            });
        });
    }

    // 6. Comprehensive Lesson Modal with Cascading Taxonomy & PDF Upload
    var lessonModal = document.getElementById('cnm-lesson-modal');
    var lessonForm = document.getElementById('cnm-lesson-form');
    var closeLessonBtn = document.getElementById('cnm-btn-close-lesson-modal');
    var cancelLessonBtn = document.getElementById('cnm-btn-cancel-lesson');
    var taxSubjectSelect = document.getElementById('cnm-lesson-tax-subject');
    var taxTopicSelect = document.getElementById('cnm-lesson-tax-topic');
    var taxSubTopicSelect = document.getElementById('cnm-lesson-tax-subtopic');
    var lessonModalError = document.getElementById('cnm-lesson-modal-error');
    var lessonModalSuccess = document.getElementById('cnm-lesson-modal-success');

    var hideLessonModal = function() { if (lessonModal) lessonModal.style.display = 'none'; };
    if (closeLessonBtn) closeLessonBtn.addEventListener('click', hideLessonModal);
    if (cancelLessonBtn) cancelLessonBtn.addEventListener('click', hideLessonModal);

    function populateTaxonomyTopics(subjectId, selectedTopicId) {
        taxTopicSelect.innerHTML = '<option value="">-- Select Topic --</option>';
        taxSubTopicSelect.innerHTML = '<option value="">-- Select Subtopic --</option>';
        if (!subjectId) return;

        var topics = window.cnm_curriculum.taxonomy.topics || [];
        topics.forEach(function(t) {
            if (parseInt(t.subject_id, 10) === parseInt(subjectId, 10)) {
                var opt = document.createElement('option');
                opt.value = t.topic_id;
                opt.textContent = t.topic_name;
                if (selectedTopicId && parseInt(selectedTopicId, 10) === parseInt(t.topic_id, 10)) {
                    opt.selected = true;
                }
                taxTopicSelect.appendChild(opt);
            }
        });
    }

    function populateTaxonomySubtopics(topicId, selectedSubTopicId) {
        taxSubTopicSelect.innerHTML = '<option value="">-- Select Subtopic --</option>';
        if (!topicId) return;

        var subtopics = window.cnm_curriculum.taxonomy.subtopics || [];
        subtopics.forEach(function(s) {
            if (parseInt(s.topic_id, 10) === parseInt(topicId, 10)) {
                var opt = document.createElement('option');
                opt.value = s.sub_topic_id;
                opt.textContent = s.sub_topic_name;
                if (selectedSubTopicId && parseInt(selectedSubTopicId, 10) === parseInt(s.sub_topic_id, 10)) {
                    opt.selected = true;
                }
                taxSubTopicSelect.appendChild(opt);
            }
        });
    }

    if (taxSubjectSelect) {
        taxSubjectSelect.addEventListener('change', function() {
            populateTaxonomyTopics(this.value, null);
        });
    }
    if (taxTopicSelect) {
        taxTopicSelect.addEventListener('change', function() {
            populateTaxonomySubtopics(this.value, null);
        });
    }

    function setupLessonSectionDropdown(courseId, selectedSectionId) {
        var sectionSelect = document.getElementById('cnm-lesson-section-id');
        sectionSelect.innerHTML = '';
        var courses = window.cnm_curriculum.courses || [];
        var c = courses.find(function(item) { return parseInt(item.id, 10) === parseInt(courseId, 10); });
        if (c && c.sections) {
            c.sections.forEach(function(s) {
                var opt = document.createElement('option');
                opt.value = s.id;
                opt.textContent = s.title;
                if (selectedSectionId && parseInt(selectedSectionId, 10) === parseInt(s.id, 10)) {
                    opt.selected = true;
                }
                sectionSelect.appendChild(opt);
            });
        }
    }

    function setupCrosslinkDropdown(courseProductCode, currentLinkedId) {
        var crosslinkSelect = document.getElementById('cnm-lesson-crosslink');
        var crosslinkLabel = document.getElementById('cnm-crosslink-label');
        crosslinkSelect.value = currentLinkedId || '';

        if (courseProductCode === 'reconnect') {
            crosslinkLabel.textContent = 'Link to REINFORCE (Problem-Solving / Worked Solution)';
        } else if (courseProductCode === 'reinforce') {
            crosslinkLabel.textContent = 'Link to RECONNECT (Core Theory / Concept Lecture)';
        } else {
            crosslinkLabel.textContent = 'Link to Related Practice / Concept Lecture';
        }
    }

    // Open Lesson Modal for New Lesson
    document.querySelectorAll('.cnm-btn-add-lesson').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var courseId = btn.getAttribute('data-course-id');
            var sectionId = btn.getAttribute('data-section-id');
            var productCode = btn.getAttribute('data-product-code');

            document.getElementById('cnm-lesson-modal-title').textContent = 'Add Lesson';
            document.getElementById('cnm-lesson-course-id').value = courseId;
            document.getElementById('cnm-lesson-id').value = '';
            document.getElementById('cnm-attached-resource-box').style.display = 'none';
            lessonModalError.style.display = 'none';
            lessonModalSuccess.style.display = 'none';

            lessonForm.reset();
            setupLessonSectionDropdown(courseId, sectionId);
            setupCrosslinkDropdown(productCode, '');
            populateTaxonomyTopics(null, null);
            document.getElementById('cnm-lesson-duration').value = 600;
            document.getElementById('cnm-lesson-media-ref').value = 'sample_lecture.mp4';
            lessonModal.style.display = 'flex';
        });
    });

    // Open Lesson Modal for Edit
    document.querySelectorAll('.cnm-btn-edit-lesson').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var les = JSON.parse(btn.getAttribute('data-lesson'));
            var courseId = btn.getAttribute('data-course-id');
            var productCode = btn.getAttribute('data-product-code');

            document.getElementById('cnm-lesson-modal-title').textContent = 'Edit Lesson #' + les.id;
            document.getElementById('cnm-lesson-course-id').value = courseId;
            document.getElementById('cnm-lesson-id').value = les.id;
            document.getElementById('cnm-lesson-title').value = les.title || '';
            document.getElementById('cnm-lesson-duration').value = les.duration_seconds || 600;
            document.getElementById('cnm-lesson-status').value = les.status || 'draft';
            document.getElementById('cnm-lesson-sort').value = les.sort_order || 0;
            document.getElementById('cnm-lesson-media-ref').value = les.media_reference || 'sample_lecture.mp4';
            lessonModalError.style.display = 'none';
            lessonModalSuccess.style.display = 'none';

            setupLessonSectionDropdown(courseId, les.section_id);

            // Setup crosslinks
            var linkedId = (productCode === 'reconnect') ? les.linked_practice_lesson_id : les.linked_concept_lesson_id;
            setupCrosslinkDropdown(productCode, linkedId);

            // Setup taxonomy
            if (les.subject_id) {
                taxSubjectSelect.value = les.subject_id;
                populateTaxonomyTopics(les.subject_id, les.topic_id);
                if (les.topic_id) {
                    populateTaxonomySubtopics(les.topic_id, les.sub_topic_id);
                }
            } else {
                taxSubjectSelect.value = '';
                populateTaxonomyTopics(null, null);
            }

            // Attached Resource UI
            var resBox = document.getElementById('cnm-attached-resource-box');
            if (les.resource_filename) {
                resBox.style.display = 'flex';
                document.getElementById('cnm-attached-resource-title').textContent = les.resource_title || les.resource_filename;
                document.getElementById('cnm-attached-resource-meta').textContent = Math.round((les.resource_filesize || 0) / 1024) + ' KB • Stored in Protected Storage';
                document.getElementById('cnm-attached-resource-view').href = '/dashboard/courses/lesson/' + les.id + '/resource';
            } else {
                resBox.style.display = 'none';
            }

            lessonModal.style.display = 'flex';
        });
    });

    // Delete Lesson
    document.querySelectorAll('.cnm-btn-delete-lesson').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var lessonId = btn.getAttribute('data-lesson-id');
            if (!confirm('Are you sure you want to delete Lesson #' + lessonId + '? Progress and attached PDF will be deleted.')) return;
            fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId, { method: 'DELETE', headers: restHeaders })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.success) window.location.reload();
                else alert('Error: ' + (d.message || d.error));
            });
        });
    });

    // Delete Attached Resource
    var deleteResourceBtn = document.getElementById('cnm-btn-delete-resource');
    if (deleteResourceBtn) {
        deleteResourceBtn.addEventListener('click', function() {
            var lessonId = document.getElementById('cnm-lesson-id').value;
            if (!lessonId || !confirm('Remove attached protected PDF resource from this lesson?')) return;
            fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/resource', { method: 'DELETE', headers: restHeaders })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.success) {
                    document.getElementById('cnm-attached-resource-box').style.display = 'none';
                    lessonModalSuccess.textContent = 'Protected PDF removed.';
                    lessonModalSuccess.style.display = 'block';
                } else {
                    lessonModalError.textContent = d.message || d.error;
                    lessonModalError.style.display = 'block';
                }
            });
        });
    }

    // Save Lesson Form Submit
    if (lessonForm) {
        lessonForm.addEventListener('submit', function(e) {
            e.preventDefault();
            lessonModalError.style.display = 'none';
            lessonModalSuccess.style.display = 'none';

            var lessonId = document.getElementById('cnm-lesson-id').value;
            var courseId = document.getElementById('cnm-lesson-course-id').value;
            var submitBtn = document.getElementById('cnm-btn-save-lesson-submit');
            submitBtn.disabled = true;
            submitBtn.textContent = 'Saving...';

            var crosslinkVal = document.getElementById('cnm-lesson-crosslink').value;
            var courses = window.cnm_curriculum.courses || [];
            var c = courses.find(function(item) { return parseInt(item.id, 10) === parseInt(courseId, 10); });
            var pCode = c ? (c.product_code || '').toLowerCase() : '';

            var payload = {
                course_id: parseInt(courseId, 10),
                section_id: parseInt(document.getElementById('cnm-lesson-section-id').value, 10),
                title: document.getElementById('cnm-lesson-title').value,
                duration_seconds: parseInt(document.getElementById('cnm-lesson-duration').value, 10),
                status: document.getElementById('cnm-lesson-status').value,
                sort_order: parseInt(document.getElementById('cnm-lesson-sort').value, 10),
                media_reference: document.getElementById('cnm-lesson-media-ref').value,
                subject_id: taxSubjectSelect.value ? parseInt(taxSubjectSelect.value, 10) : null,
                topic_id: taxTopicSelect.value ? parseInt(taxTopicSelect.value, 10) : null,
                sub_topic_id: taxSubTopicSelect.value ? parseInt(taxSubTopicSelect.value, 10) : null
            };

            if (pCode === 'reconnect') {
                payload.linked_practice_lesson_id = crosslinkVal ? parseInt(crosslinkVal, 10) : null;
            } else if (pCode === 'reinforce') {
                payload.linked_concept_lesson_id = crosslinkVal ? parseInt(crosslinkVal, 10) : null;
            }

            var url = lessonId ? ('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId) : ('/wp-json/cnm-dashboard/v1/courses/' + courseId + '/lessons');

            fetch(url, { method: 'POST', headers: restHeaders, body: JSON.stringify(payload) })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (!d.success) {
                    throw new Error(d.message || d.error || 'Failed to save lesson.');
                }
                var activeLessonId = lessonId || d.lesson_id;

                // Check if user also selected a PDF to upload
                var fileInput = document.getElementById('cnm-upload-resource-file');
                if (fileInput && fileInput.files && fileInput.files.length > 0) {
                    var pdfFile = fileInput.files[0];
                    var fd = new FormData();
                    fd.append('resource_file', pdfFile);
                    fd.append('resource_title', document.getElementById('cnm-upload-resource-title').value || pdfFile.name);

                    var uploadText = document.getElementById('cnm-upload-progress-text');
                    uploadText.style.display = 'block';

                    return fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + activeLessonId + '/resource', {
                        method: 'POST',
                        headers: { 'X-WP-Nonce': (typeof cnm_rest !== 'undefined' ? cnm_rest.nonce : '') },
                        body: fd
                    })
                    .then(function(upRes) { return upRes.json(); })
                    .then(function(upData) {
                        if (!upData.success) {
                            throw new Error(upData.message || upData.error || 'Lesson saved, but PDF upload failed.');
                        }
                        window.location.reload();
                    });
                } else {
                    window.location.reload();
                }
            })
            .catch(function(err) {
                submitBtn.disabled = false;
                submitBtn.textContent = 'Save Lesson';
                lessonModalError.textContent = err.message;
                lessonModalError.style.display = 'block';
            });
        });
    }

    // 7. Student Inspector
    var toggleInspectorBtn = document.getElementById('cnm-btn-toggle-inspector');
    var inspectorCard = document.getElementById('cnm-student-inspector-card');
    var closeInspectorBtn = document.getElementById('cnm-btn-close-inspector');
    if (toggleInspectorBtn && inspectorCard) {
        toggleInspectorBtn.addEventListener('click', function() {
            inspectorCard.style.display = inspectorCard.style.display === 'none' ? 'block' : 'none';
        });
    }
    if (closeInspectorBtn && inspectorCard) {
        closeInspectorBtn.addEventListener('click', function() { inspectorCard.style.display = 'none'; });
    }

    var loadProgressBtn = document.getElementById('cnm-btn-load-student-progress');
    var studentSelect = document.getElementById('cnm-inspector-student-select');
    var resultsBox = document.getElementById('cnm-inspector-results');
    if (loadProgressBtn && studentSelect && resultsBox) {
        loadProgressBtn.addEventListener('click', function() {
            var studentId = studentSelect.value;
            if (!studentId) { alert('Select student'); return; }
            loadProgressBtn.disabled = true;
            loadProgressBtn.textContent = 'Loading...';

            fetch('/wp-json/cnm-dashboard/v1/courses/admin/student-progress/' + studentId)
            .then(function(r) { return r.json(); })
            .then(function(d) {
                loadProgressBtn.disabled = false;
                loadProgressBtn.textContent = 'Load Progress';
                if (d.success) {
                    resultsBox.style.display = 'block';
                    var sum = d.summary || {};
                    var courses = d.courses || [];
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
                    alert('Failed: ' + (d.message || d.error));
                }
            });
        });
    }

    // =========================================================================
    // 8. Learning Checkpoint Management Logic
    // =========================================================================
    var checkpointModal = document.getElementById('cnm-checkpoint-modal');
    var chkLessonIdInput = document.getElementById('cnm-chk-lesson-id');
    var chkIdInput = document.getElementById('cnm-chk-id');
    var chkTitleInput = document.getElementById('cnm-chk-title');
    var chkPassingInput = document.getElementById('cnm-chk-passing-percentage');
    var chkStatusBadge = document.getElementById('cnm-chk-status-badge');
    var chkQuestionsList = document.getElementById('cnm-chk-questions-list');
    var chkAlertError = document.getElementById('cnm-chk-alert-error');
    var chkAlertSuccess = document.getElementById('cnm-chk-alert-success');
    var btnAddQuestion = document.getElementById('cnm-btn-add-checkpoint-question');
    var btnPublishCheckpoint = document.getElementById('cnm-btn-publish-checkpoint-submit');
    var btnUnpublishCheckpoint = document.getElementById('cnm-btn-unpublish-checkpoint-submit');
    var btnCloseChkModal = document.getElementById('cnm-btn-close-checkpoint-modal');
    var btnCancelChk = document.getElementById('cnm-btn-cancel-checkpoint');
    var checkpointForm = document.getElementById('cnm-checkpoint-form');

    function closeCheckpointModal() {
        if (checkpointModal) checkpointModal.style.display = 'none';
    }
    if (btnCloseChkModal) btnCloseChkModal.addEventListener('click', closeCheckpointModal);
    if (btnCancelChk) btnCancelChk.addEventListener('click', closeCheckpointModal);

    function createQuestionCardHtml(q, qIndex) {
        var num = qIndex + 1;
        var qId = q.id || '';
        var promptText = q.question_text || '';
        var choices = q.choices || [
            { id: 'A', text: '' },
            { id: 'B', text: '' },
            { id: 'C', text: '' },
            { id: 'D', text: '' }
        ];
        var correctChoice = q.correct_choice_id || 'A';
        var explanation = q.explanation || '';
        var topicId = q.topic_id || '';

        var html = '<div class="cnm-chk-q-card" data-q-index="' + qIndex + '" style="background: #0f141a; border: 1px solid rgba(255,255,255,0.1); border-radius: 8px; padding: 18px; position: relative;">';
        html += '<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">';
        html += '<strong style="color: #D6AF36; font-size: 13.5px;">Question #' + num + '</strong>';
        html += '<button type="button" class="cnm-btn-remove-q" style="background: rgba(239,68,68,0.12); color: #f87171; border: 1px solid rgba(239,68,68,0.25); border-radius: 4px; padding: 3px 8px; font-size: 11px; cursor: pointer;">Remove</button>';
        html += '</div>';

        html += '<input type="hidden" class="cnm-q-id" value="' + qId + '">';

        html += '<div style="margin-bottom: 12px;">';
        html += '<label style="display: block; color: #94a3b8; font-size: 12px; margin-bottom: 4px;">Question Prompt Text *</label>';
        html += '<textarea class="cnm-q-prompt" required rows="2" style="width: 100%; box-sizing: border-box; background: #161c24; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 7px 10px; font-size: 13px;">' + promptText + '</textarea>';
        html += '</div>';

        html += '<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 12px;">';
        ['A', 'B', 'C', 'D'].forEach(function(letter, idx) {
            var chVal = (choices[idx] && choices[idx].text) ? choices[idx].text : '';
            var isChecked = correctChoice === letter ? 'checked' : '';
            html += '<div style="display: flex; align-items: center; gap: 8px; background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08); border-radius: 5px; padding: 6px 10px;">';
            html += '<input type="radio" name="chk_correct_choice_' + qIndex + '" value="' + letter + '" ' + isChecked + ' class="cnm-q-correct-radio" title="Mark as correct answer">';
            html += '<strong style="color: #D6AF36; font-size: 12px; width: 14px;">' + letter + '</strong>';
            html += '<input type="text" class="cnm-q-choice-text" data-choice-id="' + letter + '" value="' + chVal + '" placeholder="Choice ' + letter + '" required style="flex: 1; background: transparent; color: #fff; border: none; font-size: 12.5px;">';
            html += '</div>';
        });
        html += '</div>';

        html += '<div style="margin-bottom: 12px;">';
        html += '<label style="display: block; color: #94a3b8; font-size: 12px; margin-bottom: 4px;">Explanation (Shown to students after submission) *</label>';
        html += '<textarea class="cnm-q-explanation" required rows="2" placeholder="Step-by-step conceptual solution and explanation..." style="width: 100%; box-sizing: border-box; background: #161c24; color: #fff; border: 1px solid rgba(255,255,255,0.2); border-radius: 5px; padding: 7px 10px; font-size: 12.5px;">' + explanation + '</textarea>';
        html += '</div>';

        html += '</div>';
        return html;
    }

    // Delegate Click to Open Checkpoint Modal
    document.addEventListener('click', function(e) {
        var btn = e.target.closest('.cnm-btn-manage-checkpoint');
        if (!btn) return;
        var lessonId = btn.getAttribute('data-lesson-id');
        var lessonTitle = btn.getAttribute('data-lesson-title');

        chkAlertError.style.display = 'none';
        chkAlertSuccess.style.display = 'none';
        chkLessonIdInput.value = lessonId;
        chkIdInput.value = '';
        chkTitleInput.value = 'Checkpoint: ' + lessonTitle;
        document.getElementById('cnm-chk-lesson-title-display').textContent = lessonTitle;
        chkQuestionsList.innerHTML = '<div style="color: #94a3b8; font-size: 13px;">Loading checkpoint...</div>';
        checkpointModal.style.display = 'block';

        fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/checkpoint', { headers: restHeaders })
        .then(function(r) { return r.json(); })
        .then(function(d) {
            chkQuestionsList.innerHTML = '';
            var chk = d.checkpoint;
            if (chk) {
                chkIdInput.value = chk.id;
                chkTitleInput.value = chk.title;
                chkPassingInput.value = chk.passing_percentage;
                chkStatusBadge.textContent = chk.status === 'published' ? '● Published' : '○ Draft';
                chkStatusBadge.style.color = chk.status === 'published' ? '#34d399' : '#94a3b8';
                if (chk.status === 'published') {
                    btnPublishCheckpoint.style.display = 'none';
                    btnUnpublishCheckpoint.style.display = 'inline-block';
                } else {
                    btnPublishCheckpoint.style.display = 'inline-block';
                    btnUnpublishCheckpoint.style.display = 'none';
                }
                var questions = chk.questions || [];
                if (questions.length === 0) {
                    chkQuestionsList.innerHTML = createQuestionCardHtml({}, 0);
                } else {
                    questions.forEach(function(q, idx) {
                        chkQuestionsList.insertAdjacentHTML('beforeend', createQuestionCardHtml(q, idx));
                    });
                }
            } else {
                chkTitleInput.value = 'Checkpoint: ' + lessonTitle;
                chkPassingInput.value = '70';
                chkStatusBadge.textContent = '○ Draft';
                chkStatusBadge.style.color = '#94a3b8';
                btnPublishCheckpoint.style.display = 'none';
                btnUnpublishCheckpoint.style.display = 'none';
                chkQuestionsList.innerHTML = createQuestionCardHtml({}, 0);
            }
        })
        .catch(function(err) {
            chkQuestionsList.innerHTML = createQuestionCardHtml({}, 0);
        });
    });

    // Add Question Button Click
    if (btnAddQuestion) {
        btnAddQuestion.addEventListener('click', function() {
            var currentCount = chkQuestionsList.querySelectorAll('.cnm-chk-q-card').length;
            chkQuestionsList.insertAdjacentHTML('beforeend', createQuestionCardHtml({}, currentCount));
        });
    }

    // Remove Question Button Click (Event delegation)
    if (chkQuestionsList) {
        chkQuestionsList.addEventListener('click', function(e) {
            if (e.target.classList.contains('cnm-btn-remove-q')) {
                var card = e.target.closest('.cnm-chk-q-card');
                if (card) {
                    card.remove();
                    // Re-index remaining questions
                    var cards = chkQuestionsList.querySelectorAll('.cnm-chk-q-card');
                    cards.forEach(function(c, idx) {
                        c.setAttribute('data-q-index', idx);
                        var heading = c.querySelector('strong');
                        if (heading) heading.textContent = 'Question #' + (idx + 1);
                        var radios = c.querySelectorAll('.cnm-q-correct-radio');
                        radios.forEach(function(r) { r.name = 'chk_correct_choice_' + idx; });
                    });
                }
            }
        });
    }

    // Helper to gather checkpoint questions payload
    function getCheckpointPayload() {
        var lessonId = chkLessonIdInput.value;
        var title = chkTitleInput.value;
        var passingPercentage = parseFloat(chkPassingInput.value) || 70;
        var cards = chkQuestionsList.querySelectorAll('.cnm-chk-q-card');
        var questions = [];

        cards.forEach(function(card, idx) {
            var qId = card.querySelector('.cnm-q-id').value;
            var promptText = card.querySelector('.cnm-q-prompt').value;
            var explanation = card.querySelector('.cnm-q-explanation').value;
            var checkedRadio = card.querySelector('.cnm-q-correct-radio:checked');
            var correctChoice = checkedRadio ? checkedRadio.value : 'A';

            var choices = [];
            var choiceInputs = card.querySelectorAll('.cnm-q-choice-text');
            choiceInputs.forEach(function(ci) {
                choices.push({
                    id: ci.getAttribute('data-choice-id'),
                    text: ci.value
                });
            });

            questions.push({
                id: qId ? parseInt(qId, 10) : null,
                question_text: promptText,
                choices: choices,
                correct_choice_id: correctChoice,
                explanation: explanation,
                sort_order: idx + 1
            });
        });

        return {
            title: title,
            passing_percentage: passingPercentage,
            questions: questions
        };
    }

    // Save Checkpoint Submit
    if (checkpointForm) {
        checkpointForm.addEventListener('submit', function(e) {
            e.preventDefault();
            chkAlertError.style.display = 'none';
            chkAlertSuccess.style.display = 'none';

            var lessonId = chkLessonIdInput.value;
            var payload = getCheckpointPayload();
            var saveBtn = document.getElementById('cnm-btn-save-checkpoint-submit');
            saveBtn.disabled = true;
            saveBtn.textContent = 'Saving...';

            fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/checkpoint', {
                method: 'POST',
                headers: restHeaders,
                body: JSON.stringify(payload)
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                saveBtn.disabled = false;
                saveBtn.textContent = 'Save Checkpoint';
                if (!d.success) {
                    throw new Error(d.message || d.error || 'Failed to save checkpoint.');
                }
                chkIdInput.value = d.checkpoint.id;
                chkAlertSuccess.textContent = 'Checkpoint saved successfully.';
                chkAlertSuccess.style.display = 'block';
                btnPublishCheckpoint.style.display = 'inline-block';
            })
            .catch(function(err) {
                saveBtn.disabled = false;
                saveBtn.textContent = 'Save Checkpoint';
                chkAlertError.textContent = err.message;
                chkAlertError.style.display = 'block';
            });
        });
    }

    // Publish Checkpoint Button Click
    if (btnPublishCheckpoint) {
        btnPublishCheckpoint.addEventListener('click', function() {
            var chkId = chkIdInput.value;
            if (!chkId) {
                // Trigger save first if not saved yet
                checkpointForm.dispatchEvent(new Event('submit', { cancelable: true }));
                return;
            }

            chkAlertError.style.display = 'none';
            chkAlertSuccess.style.display = 'none';
            btnPublishCheckpoint.disabled = true;
            btnPublishCheckpoint.textContent = 'Publishing...';

            fetch('/wp-json/cnm-dashboard/v1/courses/checkpoints/' + chkId + '/publish', {
                method: 'POST',
                headers: restHeaders
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                btnPublishCheckpoint.disabled = false;
                btnPublishCheckpoint.textContent = '● Publish Checkpoint';
                if (!d.success) {
                    throw new Error(d.message || d.error || 'Failed to publish checkpoint.');
                }
                chkStatusBadge.textContent = '● Published';
                chkStatusBadge.style.color = '#34d399';
                btnPublishCheckpoint.style.display = 'none';
                btnUnpublishCheckpoint.style.display = 'inline-block';
                chkAlertSuccess.textContent = 'Checkpoint published! Now live for enrolled students.';
                chkAlertSuccess.style.display = 'block';
            })
            .catch(function(err) {
                btnPublishCheckpoint.disabled = false;
                btnPublishCheckpoint.textContent = '● Publish Checkpoint';
                chkAlertError.textContent = err.message;
                chkAlertError.style.display = 'block';
            });
        });
    }

    // Unpublish Checkpoint Button Click
    if (btnUnpublishCheckpoint) {
        btnUnpublishCheckpoint.addEventListener('click', function() {
            var chkId = chkIdInput.value;
            if (!chkId) return;

            btnUnpublishCheckpoint.disabled = true;
            btnUnpublishCheckpoint.textContent = 'Reverting...';

            fetch('/wp-json/cnm-dashboard/v1/courses/checkpoints/' + chkId + '/unpublish', {
                method: 'POST',
                headers: restHeaders
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                btnUnpublishCheckpoint.disabled = false;
                btnUnpublishCheckpoint.textContent = '○ Revert to Draft';
                if (!d.success) {
                    throw new Error(d.message || d.error || 'Failed to unpublish checkpoint.');
                }
                chkStatusBadge.textContent = '○ Draft';
                chkStatusBadge.style.color = '#94a3b8';
                btnPublishCheckpoint.style.display = 'inline-block';
                btnUnpublishCheckpoint.style.display = 'none';
                chkAlertSuccess.textContent = 'Checkpoint reverted to draft.';
                chkAlertSuccess.style.display = 'block';
            })
            .catch(function(err) {
                btnUnpublishCheckpoint.disabled = false;
                btnUnpublishCheckpoint.textContent = '○ Revert to Draft';
                chkAlertError.textContent = err.message;
                chkAlertError.style.display = 'block';
            });
        });
    }
});
</script>

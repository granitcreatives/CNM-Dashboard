<?php if (!defined('ABSPATH')) { exit; } ?>
    <!-- Student Progress Inspector Card (Toggleable) -->
    <div id="cnm-student-inspector-card" class="cnm-cur-panel cnm-u-hidden">
        <div class="cnm-cur-panel-head">
            <div>
                <h3 class="cnm-cur-panel-title">Student Progress Inspector</h3>
                <p class="cnm-cur-panel-sub">Filter by real student or search any #ID / email live across the full roster.</p>
            </div>
            <button type="button" id="cnm-btn-close-inspector" class="cnm-cur-modal-close" aria-label="Close Student Inspector">&times;</button>
        </div>
        <div class="cnm-u-flex cnm-s-g-10px cnm-u-items-center cnm-u-mb-4 cnm-u-flex-wrap">
            <input type="search" id="cnm-inspector-student-search" class="cnm-cur-input cnm-s-fx-1-1-220px cnm-s-w-auto" placeholder="Search any student by name, email, or #ID..." aria-label="Filter students">
            <label for="cnm-inspector-student-select" class="cnm-cur-label cnm-u-mb-0">Select Student:</label>
            <select id="cnm-inspector-student-select" class="cnm-cur-select cnm-s-fx-1-1-260px cnm-s-w-auto cnm-s-maxw-100pct">
                <option value="">-- Choose a student --</option>
                <?php foreach ($students as $student): ?>
                    <option value="<?php echo esc_attr($student->ID); ?>">
                        #<?php echo esc_html($student->ID); ?> - <?php echo esc_html($student->display_name); ?> (<?php echo esc_html($student->user_email); ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="button" id="cnm-btn-load-student-progress" class="cnm-cur-btn-info">
                Load Progress
            </button>
        </div>
        <div id="cnm-inspector-results" class="cnm-cur-inspector-results cnm-u-hidden"></div>
    </div>

    <!-- Create / Edit Course Modal/Panel (Toggleable) -->
    <div id="cnm-create-course-panel" class="cnm-cur-panel cnm-u-hidden">
        <div class="cnm-cur-panel-head">
            <h3 id="cnm-course-form-title" class="cnm-cur-panel-title">Create New Course</h3>
            <button type="button" id="cnm-btn-close-create-course" class="cnm-cur-modal-close" aria-label="Close Course Form">&times;</button>
        </div>
        <form id="cnm-create-course-form" class="cnm-cur-grid-3 cnm-u-mb-0">
            <input type="hidden" name="course_id" id="cnm-course-field-id" value="">
            <div class="cnm-cur-span-2">
                <label class="cnm-cur-label" for="cnm-course-field-title">Course Title *</label>
                <input type="text" name="title" id="cnm-course-field-title" class="cnm-cur-input" required placeholder="e.g. Rotational Motion & Rigid Body Dynamics">
            </div>
            <div>
                <label class="cnm-cur-label" for="cnm-course-field-product">Program / Product Entitlement *</label>
                <select name="product_code" id="cnm-course-field-product" class="cnm-cur-select" required>
                    <option value="reconnect">RECONNECT (Conceptual Learning, Lectures &amp; Notes)</option>
                    <option value="reinforce">REINFORCE (Problem-Solving, Exercises &amp; Worked Solutions)</option>
                    <option value="refocus">REFOCUS (Study Execution &amp; Mock Autopsy)</option>
                    <option value="rewire">REWIRE (Cognitive Reframing &amp; Mindset)</option>
                    <option value="rise">RISE (Diagnostic Intelligence &amp; Readiness)</option>
                    <option value="full_cnm">FULL_CNM (Universal Umbrella Access)</option>
                </select>
            </div>
            <div>
                <label class="cnm-cur-label" for="cnm-course-field-exam-stream">Exam Stream</label>
                <select name="exam_stream" id="cnm-course-field-exam-stream" class="cnm-cur-select">
                    <option value="JEE">JEE (Main &amp; Advanced)</option>
                    <option value="NEET">NEET (UG)</option>
                    <option value="JEE & NEET">JEE &amp; NEET (Shared Foundation)</option>
                </select>
            </div>
            <div>
                <label class="cnm-cur-label" for="cnm-course-field-class-level">Class Level</label>
                <select name="class_level" id="cnm-course-field-class-level" class="cnm-cur-select">
                    <option value="11">Class 11</option>
                    <option value="12">Class 12</option>
                    <option value="11 & 12">Class 11 &amp; 12</option>
                </select>
            </div>
            <div>
                <label class="cnm-cur-label" for="cnm-course-field-subject">Primary Subject (Optional for Draft)</label>
                <select name="subject_id" id="cnm-course-field-subject" class="cnm-cur-select">
                    <option value="">-- Mapping pending --</option>
                    <?php foreach ($taxonomy['subjects'] as $sub): ?>
                        <option value="<?php echo esc_attr($sub['subject_id']); ?>"><?php echo esc_html($sub['subject_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="cnm-cur-span-full">
                <label class="cnm-cur-label" for="cnm-course-field-description">Description / Syllabus</label>
                <textarea name="description" id="cnm-course-field-description" class="cnm-cur-textarea" rows="2" placeholder="Course overview and objectives..."></textarea>
            </div>
            <div>
                <label class="cnm-cur-label" for="cnm-course-field-threshold">Completion Threshold (%)</label>
                <input type="number" name="completion_threshold_pct" id="cnm-course-field-threshold" class="cnm-cur-input" value="85" min="1" max="100">
            </div>
            <div>
                <label class="cnm-cur-label" for="cnm-course-field-status">Initial Publication Status</label>
                <select name="status" id="cnm-course-field-status" class="cnm-cur-select">
                    <option value="draft">Draft (Hidden from students)</option>
                    <option value="published">Published (Visible to entitled students)</option>
                </select>
            </div>
            <div>
                <label class="cnm-cur-label" for="cnm-course-field-sort">Sort Order</label>
                <input type="number" name="sort_order" id="cnm-course-field-sort" class="cnm-cur-input" value="1">
            </div>
            <div class="cnm-cur-span-full cnm-u-flex cnm-u-justify-end cnm-s-g-10px cnm-u-mt-1">
                <button type="button" id="cnm-btn-cancel-create-course" class="cnm-cur-btn-secondary">Cancel</button>
                <button type="submit" id="cnm-btn-save-course-submit" class="cnm-cur-btn-primary">Save Course</button>
            </div>
        </form>
    </div>

    <!-- Section / Chapter Modal/Panel (Toggleable) -->
    <div id="cnm-section-modal" class="cnm-cur-modal-backdrop is-centered cnm-u-hidden" role="dialog" aria-modal="true" aria-labelledby="cnm-section-modal-title">
        <div class="cnm-cur-modal-card">
            <div class="cnm-cur-modal-head">
                <h3 id="cnm-section-modal-title" class="cnm-cur-panel-title">Add Chapter (Section)</h3>
                <button type="button" id="cnm-btn-close-section-modal" class="cnm-cur-modal-close" aria-label="Close Chapter Modal">&times;</button>
            </div>
            <form id="cnm-section-form">
                <input type="hidden" name="course_id" id="cnm-section-course-id" value="">
                <input type="hidden" name="section_id" id="cnm-section-id" value="">
                <div class="cnm-cur-grid-2-1">
                    <div>
                        <label class="cnm-cur-label" for="cnm-section-title">Chapter / Section Title *</label>
                        <input type="text" name="title" id="cnm-section-title" class="cnm-cur-input" required placeholder="e.g. Rotational Motion">
                    </div>
                    <div>
                        <label class="cnm-cur-label" for="cnm-section-sort">Sort Order</label>
                        <input type="number" name="sort_order" id="cnm-section-sort" class="cnm-cur-input" value="1">
                    </div>
                </div>
                <div class="cnm-cur-grid-2">
                    <div>
                        <label class="cnm-cur-label" for="cnm-section-exam-stream">Exam Stream</label>
                        <select id="cnm-section-exam-stream" class="cnm-cur-select">
                            <option value="JEE">JEE</option>
                            <option value="NEET">NEET</option>
                            <option value="JEE & NEET">JEE &amp; NEET</option>
                        </select>
                    </div>
                    <div>
                        <label class="cnm-cur-label" for="cnm-section-class-level">Class Level</label>
                        <select id="cnm-section-class-level" class="cnm-cur-select">
                            <option value="11">Class 11</option>
                            <option value="12">Class 12</option>
                            <option value="11 & 12">Class 11 &amp; 12</option>
                        </select>
                    </div>
                </div>
                <div class="cnm-cur-subpanel is-gold">
                    <div class="cnm-s-fs-12px cnm-s-c-cur-accent cnm-u-font-bold cnm-u-mb-2">Canonical Chapter Taxonomy (Optional while drafting &mdash; shows "Mapping pending" if omitted)</div>
                    <div class="cnm-cur-grid-2 cnm-u-mb-0">
                        <div>
                            <label class="cnm-cur-label" for="cnm-section-subject-id">Subject</label>
                            <select id="cnm-section-subject-id" class="cnm-cur-select">
                                <option value="">-- Mapping pending --</option>
                                <?php foreach ($taxonomy['subjects'] as $sub): ?>
                                    <option value="<?php echo esc_attr($sub['subject_id']); ?>"><?php echo esc_html($sub['subject_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="cnm-cur-label" for="cnm-section-topic-id">Canonical Chapter / Topic</label>
                            <select id="cnm-section-topic-id" class="cnm-cur-select">
                                <option value="">-- Mapping pending --</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="cnm-cur-subpanel is-sky">
                    <div class="cnm-s-fs-12px cnm-s-c-cur-sky-fg cnm-u-font-bold cnm-u-mb-2">Guided Prerequisite Concept (Guides students without locking lessons)</div>
                    <div class="cnm-s-mb-10px">
                        <label class="cnm-cur-label" for="cnm-section-prereq-lesson-id">Prerequisite Lesson</label>
                        <select id="cnm-section-prereq-lesson-id" class="cnm-cur-select">
                            <option value="">-- None --</option>
                            <?php foreach ($publishedLessons as $pl): ?>
                                <option value="<?php echo esc_attr($pl['id']); ?>">[#<?php echo esc_html($pl['id']); ?>] <?php echo esc_html($pl['title']); ?> (<?php echo esc_html($pl['course_title']); ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="cnm-cur-label" for="cnm-section-prereq-note">Prerequisite Guidance Note</label>
                        <input type="text" id="cnm-section-prereq-note" class="cnm-cur-input" placeholder="e.g. Before torque: review vectors and force components">
                    </div>
                </div>
                <div class="cnm-u-flex cnm-u-justify-end cnm-s-g-10px cnm-s-mt-18px">
                    <button type="button" id="cnm-btn-cancel-section" class="cnm-cur-btn-secondary">Cancel</button>
                    <button type="submit" id="cnm-btn-save-section-submit" class="cnm-cur-btn-info">Save Chapter</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Content Approval Workflow, Scheduled Publish & Revision Rollback Modal -->
    <div id="cnm-revision-workflow-modal" class="cnm-cur-modal-backdrop is-centered cnm-u-hidden" role="dialog" aria-modal="true" aria-labelledby="cnm-wf-modal-title">
        <div class="cnm-cur-modal-card is-wide">
            <div class="cnm-cur-modal-head">
                <div>
                    <h3 id="cnm-wf-modal-title" class="cnm-cur-panel-title">Content Approval Workflow &amp; Revisions</h3>
                    <p id="cnm-wf-lesson-subtitle" class="cnm-cur-panel-sub">Review state transitions (Draft &rarr; Review &rarr; Published), scheduled publish &amp; snapshot rollback.</p>
                </div>
                <button type="button" id="cnm-btn-close-wf-modal" class="cnm-cur-modal-close" aria-label="Close Workflow Modal">&times;</button>
            </div>
            <div id="cnm-wf-alert" class="cnm-cur-alert cnm-u-hidden" role="alert"></div>
            <input type="hidden" id="cnm-wf-lesson-id" value="">

            <div class="cnm-cur-subpanel is-gold">
                <div class="cnm-cur-grid-3">
                    <div>
                        <span class="cnm-cur-label">Current Workflow State</span>
                        <div id="cnm-wf-state-badge" class="cnm-status-toggle-btn is-draft">DRAFT</div>
                    </div>
                    <div>
                        <label class="cnm-cur-label" for="cnm-wf-scheduled-at">Schedule Publish (Optional UTC)</label>
                        <input type="datetime-local" id="cnm-wf-scheduled-at" class="cnm-cur-input">
                    </div>
                    <div>
                        <label class="cnm-cur-label" for="cnm-wf-summary">Change Summary</label>
                        <input type="text" id="cnm-wf-summary" class="cnm-cur-input" placeholder="e.g. Verified derivations &amp; MCQs">
                    </div>
                </div>
                <div class="cnm-u-flex cnm-u-gap-2 cnm-u-flex-wrap">
                    <button type="button" id="cnm-btn-wf-submit-review" class="cnm-cur-btn-secondary">Submit for Review</button>
                    <button type="button" id="cnm-btn-wf-approve-publish" class="cnm-cur-btn-primary">Approve &amp; Publish / Schedule</button>
                </div>
            </div>

            <div class="cnm-cur-subpanel">
                <h4 class="cnm-cur-panel-title">Revision Snapshots</h4>
                <div id="cnm-wf-revisions-list" class="cnm-wf-revisions-list">Loading revisions...</div>
            </div>
        </div>
    </div>


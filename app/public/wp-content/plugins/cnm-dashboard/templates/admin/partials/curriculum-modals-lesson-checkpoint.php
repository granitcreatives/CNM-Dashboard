<?php if (!defined('ABSPATH')) { exit; } ?>
    <!-- Comprehensive Lesson & RECONNECT Supplements Modal -->
    <div id="cnm-lesson-modal" class="cnm-cur-modal-backdrop cnm-u-hidden" role="dialog" aria-modal="true" aria-labelledby="cnm-lesson-modal-title">
        <div class="cnm-cur-modal-card is-wide is-gold">
            <div class="cnm-cur-modal-head">
                <div>
                    <div class="cnm-u-flex cnm-u-items-center cnm-s-g-10px cnm-u-flex-wrap">
                        <h3 id="cnm-lesson-modal-title" class="cnm-cur-panel-title">Lesson &amp; Supplements Studio</h3>
                        <span id="cnm-lesson-tax-status-badge" class="cnm-badge-pending">Mapping pending</span>
                        <a id="cnm-lesson-preview-link" href="#" target="_blank" class="cnm-adm-btn-ghost cnm-cur-link-btn cnm-u-hidden">Preview as Student (?preview=1) &nearr;</a>
                    </div>
                    <p class="cnm-cur-panel-sub">Configure lecture video (.mp4), captions (.vtt), academic taxonomy, concept visuals, formula chart, and handbook.</p>
                </div>
                <button type="button" id="cnm-btn-close-lesson-modal" class="cnm-cur-modal-close" aria-label="Close Lesson Modal">&times;</button>
            </div>

            <!-- Error Banner in Modal -->
            <div id="cnm-lesson-modal-error" class="cnm-cur-alert is-error cnm-u-hidden"></div>
            <!-- Success Banner in Modal -->
            <div id="cnm-lesson-modal-success" class="cnm-cur-alert is-success cnm-u-hidden"></div>

            <form id="cnm-lesson-form">
                <input type="hidden" name="course_id" id="cnm-lesson-course-id" value="">
                <input type="hidden" name="lesson_id" id="cnm-lesson-id" value="">

                <div class="cnm-cur-grid-2-1">
                    <div>
                        <label class="cnm-cur-label" for="cnm-lesson-title">Lesson Title *</label>
                        <input type="text" name="title" id="cnm-lesson-title" class="cnm-cur-input" required placeholder="e.g. Moment of Inertia & Mass Distribution">
                    </div>
                    <div>
                        <label class="cnm-cur-label" for="cnm-lesson-section-id">Assign Chapter (Section) *</label>
                        <select name="section_id" id="cnm-lesson-section-id" class="cnm-cur-select" required></select>
                    </div>
                </div>

                <div class="cnm-cur-grid-3">
                    <div>
                        <label class="cnm-cur-label cnm-u-flex cnm-u-justify-between cnm-u-items-center" for="cnm-lesson-duration">
                            <span>Duration (Seconds) *</span>
                            <span id="cnm-lesson-duration-readout" class="cnm-adm-tabular cnm-s-c-cur-accent cnm-u-font-bold">10:00</span>
                        </label>
                        <input type="number" name="duration_seconds" id="cnm-lesson-duration" class="cnm-cur-input" required min="1" value="600">
                    </div>
                    <div>
                        <label class="cnm-cur-label" for="cnm-lesson-status">Publication Status</label>
                        <select name="status" id="cnm-lesson-status" class="cnm-cur-select">
                            <option value="draft">Draft (Hidden from students; Admin Preview enabled)</option>
                            <option value="published">Published (Requires Media + Taxonomy Mapping)</option>
                        </select>
                    </div>
                    <div>
                        <label class="cnm-cur-label" for="cnm-lesson-sort">Sort Order</label>
                        <input type="number" name="sort_order" id="cnm-lesson-sort" class="cnm-cur-input" value="1">
                    </div>
                </div>

                <div class="cnm-cur-grid-2">
                    <div>
                        <label class="cnm-cur-label" for="cnm-lesson-description">Concept Summary / Lesson Description</label>
                        <textarea name="description" id="cnm-lesson-description" class="cnm-cur-textarea" rows="2" placeholder="Clear 1-2 sentence conceptual summary shown below the video stage..."></textarea>
                    </div>
                    <div>
                        <label class="cnm-cur-label" for="cnm-lesson-outline-text">Timestamped Lesson Outline (One per line: <code>mm:ss | Segment Title</code>)</label>
                        <textarea id="cnm-lesson-outline-text" class="cnm-cur-textarea cnm-s-ff-monospace" rows="2" placeholder="00:00 | Why mass distribution matters&#10;03:15 | Discrete point masses vs continuous bodies"></textarea>
                    </div>
                </div>

                <!-- Lecture Media (.mp4) & Captions (.vtt) Panel -->
                <div class="cnm-cur-subpanel is-emerald">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-s-mb-10px cnm-u-flex-wrap cnm-u-gap-2">
                        <span class="cnm-s-c-cur-emerald-fg cnm-s-fs-13px cnm-u-font-bold">Lecture Video (.mp4) &amp; WebVTT Captions (.vtt)</span>
                        <span class="cnm-s-c-cur-muted cnm-s-fs-11p5px">Author uploads are stored with <code>is_test_fixture = 0</code> in protected storage</span>
                    </div>
                    <div class="cnm-cur-grid-2 cnm-u-mb-0 cnm-s-ai-start">
                        <div>
                            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-s-g-6px cnm-u-mb-1 cnm-u-flex-wrap">
                                <label for="cnm-lesson-media-ref" class="cnm-cur-label cnm-u-mb-0">Active Media Reference (Protected Storage)</label>
                                <button type="button" id="cnm-btn-use-sample-video" class="cnm-adm-btn-ghost">Use sample_lecture.mp4</button>
                            </div>
                            <input type="text" name="media_reference" id="cnm-lesson-media-ref" class="cnm-cur-input" value="" placeholder="Leave empty for draft or upload .mp4 below">
                            <div class="cnm-u-mt-2 cnm-u-flex cnm-u-gap-2 cnm-u-items-center cnm-u-flex-wrap">
                                <input type="file" id="cnm-upload-video-file" class="cnm-cur-input cnm-s-fx-1-1-180px cnm-s-w-auto cnm-s-p-6px-8px cnm-s-fs-12px" accept="video/mp4,.mp4">
                                <button type="button" id="cnm-btn-upload-video" class="cnm-cur-btn-primary cnm-s-ws-nowrap">Upload .mp4</button>
                            </div>
                            <div id="cnm-video-upload-progress-wrap" class="cnm-u-hidden cnm-u-mt-2">
                                <div class="cnm-s-bg-cur-input-bg cnm-s-h-6px cnm-s-rad-3px cnm-s-ov-hidden cnm-s-b-1px-solid-cur-border">
                                    <div id="cnm-video-upload-progress-bar" class="cnm-s-bg-cur-emerald-fg cnm-s-w-0pct cnm-s-h-100pct cnm-s-tr-width-0p15s"></div>
                                </div>
                                <div id="cnm-video-upload-status-text" class="cnm-s-fs-11p5px cnm-s-c-cur-emerald-fg cnm-u-mt-1">Uploading video...</div>
                            </div>
                        </div>
                        <div>
                            <label class="cnm-cur-label" for="cnm-upload-captions-file">WebVTT Closed Captions (.vtt, optional, max 5MB)</label>
                            <div id="cnm-attached-captions-box" class="cnm-cur-subpanel cnm-u-hidden cnm-s-p-6px-10px cnm-u-mb-2 cnm-u-justify-between cnm-u-items-center cnm-s-fs-12px">
                                <span id="cnm-attached-captions-label" class="cnm-s-c-cur-emerald-fg cnm-u-font-semi">CC Attached</span>
                                <button type="button" id="cnm-btn-delete-captions" class="cnm-adm-btn-ghost">Remove .vtt</button>
                            </div>
                            <div class="cnm-u-flex cnm-u-gap-2 cnm-u-items-center cnm-u-flex-wrap">
                                <input type="file" id="cnm-upload-captions-file" class="cnm-cur-input cnm-s-fx-1-1-180px cnm-s-w-auto cnm-s-p-6px-8px cnm-s-fs-12px" accept=".vtt,text/vtt">
                                <button type="button" id="cnm-btn-upload-captions" class="cnm-adm-btn-ghost cnm-s-ws-nowrap">Upload .vtt</button>
                            </div>
                            <div id="cnm-captions-upload-status" class="cnm-u-hidden cnm-s-fs-11p5px cnm-s-c-cur-sky-fg cnm-u-mt-1"></div>
                        </div>
                    </div>
                </div>

                <!-- Academic Taxonomy Group -->
                <div class="cnm-cur-subpanel">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-gap-2 cnm-s-mb-10px cnm-u-flex-wrap">
                        <div>
                            <span class="cnm-s-c-cur-accent cnm-s-fs-13px cnm-u-font-bold">Shared Academic Taxonomy Mapping</span>
                            <span class="cnm-s-c-cur-muted cnm-s-fs-11p5px cnm-s-ml-6px">(Drafts may be saved unmapped as "Mapping pending"; required before publishing)</span>
                        </div>
                    </div>
                    <div class="cnm-cur-grid-3 cnm-u-mb-0">
                        <div>
                            <label class="cnm-cur-label" for="cnm-lesson-tax-subject">1. Subject</label>
                            <select name="subject_id" id="cnm-lesson-tax-subject" class="cnm-cur-select">
                                <option value="">-- Mapping pending --</option>
                                <?php foreach ($taxonomy['subjects'] as $sub): ?>
                                    <option value="<?php echo esc_attr($sub['subject_id']); ?>"><?php echo esc_html($sub['subject_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="cnm-cur-label" for="cnm-lesson-tax-topic">2. Chapter / Topic</label>
                            <select name="topic_id" id="cnm-lesson-tax-topic" class="cnm-cur-select">
                                <option value="">-- Mapping pending --</option>
                            </select>
                        </div>
                        <div>
                            <label class="cnm-cur-label" for="cnm-lesson-tax-subtopic">3. Subtopic</label>
                            <select name="sub_topic_id" id="cnm-lesson-tax-subtopic" class="cnm-cur-select">
                                <option value="">-- Mapping pending --</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Concept <-> Practice Linking Group -->
                <div class="cnm-cur-subpanel is-sky">
                    <div class="cnm-s-c-cur-sky-fg cnm-s-fs-13px cnm-u-font-bold cnm-u-mb-2">Cross-Program Linking (Concept &harr; Practice)</div>
                    <div id="cnm-crosslink-container">
                        <label id="cnm-crosslink-label" class="cnm-cur-label" for="cnm-lesson-crosslink">Link to Complementary Lesson</label>
                        <select name="linked_lesson_id" id="cnm-lesson-crosslink" class="cnm-cur-select">
                            <option value="">-- None (Standalone) --</option>
                            <?php foreach ($publishedLessons as $pl): ?>
                                <option value="<?php echo esc_attr($pl['id']); ?>" data-product="<?php echo esc_attr(strtolower($pl['product_code'])); ?>">
                                    [<?php echo esc_html(strtoupper($pl['product_code'])); ?>] <?php echo esc_html($pl['title']); ?> (<?php echo esc_html($pl['course_title']); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- RECONNECT Contextual Learning Supplements (Visuals, Formula Chart, Handbook & PDF) -->
                <div class="cnm-cur-subpanel is-gold cnm-s-mb-18px">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-3 cnm-u-flex-wrap cnm-u-gap-2">
                        <span class="cnm-s-c-cur-accent cnm-s-fs-14px cnm-u-font-bold">RECONNECT Contextual Supplements (Visuals, Formula Chart, Handbook &amp; PDF)</span>
                        <span id="cnm-supplements-save-hint" class="cnm-s-fs-11p5px cnm-s-c-cur-muted">Save lesson first to upload visuals, formula charts, or handbooks.</span>
                    </div>

                    <!-- 1. Concept Visuals / Diagrams -->
                    <div id="cnm-lesson-visuals-section" class="cnm-cur-subpanel cnm-s-bg-cur-surface cnm-u-mb-3">
                        <div class="cnm-s-fs-12p5px cnm-u-font-bold cnm-s-c-cur-text cnm-u-mb-2">1. Concept Visuals &amp; Diagrams (.svg, .png, .jpg, .webp &mdash; max 10MB)</div>
                        <div id="cnm-attached-visuals-list" class="cnm-u-flex cnm-u-flex-col cnm-s-g-6px cnm-s-mb-10px"></div>
                        <div class="cnm-cur-grid-3 cnm-u-mb-2">
                            <input type="text" id="cnm-visual-title" class="cnm-cur-input" placeholder="Visual Title (e.g. Moment of Inertia Axis Diagram)">
                            <input type="text" id="cnm-visual-label" class="cnm-cur-input" placeholder="Badge Label (e.g. Axis & Mass Distribution)">
                            <input type="text" id="cnm-visual-alt" class="cnm-cur-input" placeholder="Accessible Alt Text *">
                        </div>
                        <div class="cnm-u-flex cnm-u-gap-2 cnm-u-items-center cnm-u-flex-wrap">
                            <input type="text" id="cnm-visual-caption" class="cnm-cur-input cnm-s-fx-2-1-200px cnm-s-w-auto" placeholder="Explanatory caption shown below diagram...">
                            <input type="file" id="cnm-upload-visual-file" class="cnm-cur-input cnm-s-fx-1-1-180px cnm-s-w-auto cnm-s-p-6px-8px cnm-s-fs-12px" accept=".svg,.png,.jpg,.jpeg,.webp,image/svg+xml,image/png,image/jpeg,image/webp">
                            <button type="button" id="cnm-btn-upload-visual" class="cnm-adm-btn-gold-outline">+ Attach Visual</button>
                        </div>
                    </div>

                    <!-- 2. Formula Chart -->
                    <div id="cnm-lesson-formula-section" class="cnm-cur-subpanel cnm-s-bg-cur-surface cnm-u-mb-3">
                        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-2 cnm-u-flex-wrap cnm-u-gap-2">
                            <span class="cnm-s-fs-12p5px cnm-u-font-bold cnm-s-c-cur-text">2. Formula Chart (Symbols, Units, Axis/Conditions &amp; Vector Notes)</span>
                            <div class="cnm-u-flex cnm-s-g-6px cnm-u-flex-wrap">
                                <button type="button" id="cnm-btn-save-formula-chart" class="cnm-adm-btn-ghost">Save Formula Chart</button>
                                <button type="button" id="cnm-btn-delete-formula-chart" class="cnm-adm-btn-danger-quiet cnm-u-hidden cnm-s-w-auto cnm-s-p-0-10px">Clear</button>
                            </div>
                        </div>
                        <div class="cnm-cur-grid-2 cnm-u-mb-2">
                            <input type="text" id="cnm-formula-chart-title" class="cnm-cur-input" placeholder="Formula Chart Title (e.g. Rotational Inertia & Parallel-Axis Relations)">
                            <input type="text" id="cnm-formula-chart-overview" class="cnm-cur-input" placeholder="Axis & Reference Conditions (e.g. Rigid body about fixed axis OO')">
                        </div>
                        <div class="cnm-vbuilder-head">
                            <span class="cnm-s-c-cur-muted cnm-s-fs-11px">Visual Formula Builder (syncs automatically with JSON)</span>
                            <div class="cnm-u-flex cnm-s-g-6px cnm-u-flex-wrap">
                                <button type="button" id="cnm-btn-add-formula-row" class="cnm-vbuilder-add-btn">+ Add Formula Row</button>
                                <button type="button" id="cnm-btn-toggle-formula-json" class="cnm-vbuilder-toggle-btn">Toggle Raw JSON</button>
                            </div>
                        </div>
                        <div id="cnm-formula-visual-builder" class="cnm-vbuilder-list"></div>
                        <div id="cnm-formula-json-wrap" class="cnm-u-hidden">
                            <label class="cnm-cur-label" for="cnm-formula-chart-entries">Formula Entries (JSON array of <code>{"name","expression","units","conditions","symbols":[{"symbol","meaning","unit"}]}</code>)</label>
                            <textarea id="cnm-formula-chart-entries" class="cnm-cur-textarea cnm-s-fs-11p5px cnm-s-ff-monospace" rows="3" placeholder='[{"name":"Moment of Inertia (Discrete)","expression":"I = Î£ m_i r_iÂ²","units":"kgÂ·mÂ²","conditions":"r_i is perpendicular distance from rotation axis","symbols":[{"symbol":"I","meaning":"Moment of inertia","unit":"kgÂ·mÂ²"}]}]'></textarea>
                        </div>
                    </div>

                    <!-- 3. Structured Handbook & Protected PDF Study Notes -->
                    <div id="cnm-lesson-handbook-section" class="cnm-cur-subpanel cnm-s-bg-cur-surface cnm-u-mb-0">
                        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-2 cnm-u-flex-wrap cnm-u-gap-2">
                            <span class="cnm-s-fs-12p5px cnm-u-font-bold cnm-s-c-cur-text">3. Concept Handbook &amp; Protected PDF Study Notes / Worksheet</span>
                            <div class="cnm-u-flex cnm-s-g-6px cnm-u-flex-wrap">
                                <button type="button" id="cnm-btn-save-handbook" class="cnm-adm-btn-ghost">Save Handbook Sections</button>
                                <button type="button" id="cnm-btn-delete-handbook" class="cnm-adm-btn-danger-quiet cnm-u-hidden cnm-s-w-auto cnm-s-p-0-10px">Clear</button>
                            </div>
                        </div>
                        <div class="cnm-cur-grid-2 cnm-u-mb-2">
                            <input type="text" id="cnm-handbook-title" class="cnm-cur-input" placeholder="Handbook Title (e.g. Rotational Motion Concept Handbook)">
                            <input type="text" id="cnm-handbook-summary" class="cnm-cur-input" placeholder="Handbook Subtitle / Reading Guide">
                        </div>
                        <div class="cnm-vbuilder-head">
                            <span class="cnm-s-c-cur-muted cnm-s-fs-11px">Visual Handbook Builder (syncs automatically with JSON)</span>
                            <div class="cnm-u-flex cnm-s-g-6px cnm-u-flex-wrap">
                                <button type="button" id="cnm-btn-add-handbook-row" class="cnm-vbuilder-add-btn">+ Add Handbook Section</button>
                                <button type="button" id="cnm-btn-toggle-handbook-json" class="cnm-vbuilder-toggle-btn">Toggle Raw JSON</button>
                            </div>
                        </div>
                        <div id="cnm-handbook-visual-builder" class="cnm-vbuilder-list"></div>
                        <div id="cnm-handbook-json-wrap" class="cnm-u-hidden cnm-s-mb-10px">
                            <label class="cnm-cur-label" for="cnm-handbook-sections">Handbook Sections (JSON array of <code>{"id","title","content","key_takeaway","formula_note"}</code>)</label>
                            <textarea id="cnm-handbook-sections" class="cnm-cur-textarea cnm-s-fs-11p5px cnm-s-ff-monospace" rows="3" placeholder='[{"id":"sec-1","title":"1. Physical Meaning of Moment of Inertia","content":"Moment of inertia measures rotational inertia about a chosen axis.","key_takeaway":"Same mass further from the axis increases I quadratically (rÂ²).","formula_note":"I = Î£ m_i r_iÂ²"}]'></textarea>
                        </div>

                        <!-- Existing Attached PDF Card -->
                        <div id="cnm-attached-resource-box" class="cnm-cur-subpanel cnm-u-hidden cnm-s-p-10px-14px cnm-s-mb-10px cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-s-g-10px">
                            <div class="cnm-u-flex cnm-u-items-center cnm-s-g-10px">
                                <div>
                                    <div id="cnm-attached-resource-title" class="cnm-s-c-cur-text cnm-u-font-semi cnm-s-fs-13px"></div>
                                    <div id="cnm-attached-resource-meta" class="cnm-s-c-cur-muted cnm-s-fs-11p5px"></div>
                                </div>
                            </div>
                            <div class="cnm-u-flex cnm-u-gap-2 cnm-u-flex-wrap">
                                <a id="cnm-attached-resource-view" href="#" target="_blank" class="cnm-adm-btn-ghost cnm-cur-link-btn">View PDF</a>
                                <button type="button" id="cnm-btn-delete-resource" class="cnm-adm-btn-danger-quiet cnm-s-w-auto cnm-s-p-0-12px">Remove PDF</button>
                            </div>
                        </div>

                        <!-- Upload Form Controls -->
                        <div class="cnm-cur-grid-2 cnm-u-mb-0">
                            <div>
                                <label class="cnm-cur-label" for="cnm-upload-resource-title">Optional Companion PDF Title</label>
                                <input type="text" id="cnm-upload-resource-title" class="cnm-cur-input" placeholder="e.g. Rotational Motion Printable Handbook PDF">
                            </div>
                            <div>
                                <label class="cnm-cur-label" for="cnm-upload-resource-file">Select PDF File (.pdf only, max 25MB)</label>
                                <input type="file" id="cnm-upload-resource-file" class="cnm-cur-input cnm-s-p-6px-8px cnm-s-fs-12px" accept="application/pdf,.pdf">
                            </div>
                        </div>
                        <div id="cnm-upload-progress-text" class="cnm-u-hidden cnm-s-c-cur-sky-fg cnm-s-fs-12px cnm-u-mt-2">Uploading protected PDF...</div>
                    </div>
                </div>

                <div class="cnm-cur-modal-foot">
                    <div class="cnm-s-fs-12px cnm-s-c-cur-muted">
                        Drafts save even when taxonomy or video is pending. Publishing enforces media &amp; taxonomy readiness.
                    </div>
                    <div class="cnm-u-flex cnm-s-g-10px">
                        <button type="button" id="cnm-btn-cancel-lesson" class="cnm-cur-btn-secondary">Cancel</button>
                        <button type="submit" id="cnm-btn-save-lesson-submit" class="cnm-cur-btn-primary">Save Lesson</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Checkpoint Modal (Manage Lesson Checkpoint) -->
    <div id="cnm-checkpoint-modal" class="cnm-cur-modal-backdrop cnm-u-hidden" role="dialog" aria-modal="true" aria-labelledby="cnm-chk-modal-heading">
        <div class="cnm-cur-modal-card is-wide is-gold">
            <div class="cnm-cur-modal-head">
                <div>
                    <h3 id="cnm-chk-modal-heading" class="cnm-cur-panel-title">Manage Learning Checkpoint</h3>
                    <div id="cnm-chk-lesson-subtitle" class="cnm-cur-panel-sub">Lesson: <strong id="cnm-chk-lesson-title-display" class="cnm-s-c-cur-accent"></strong></div>
                </div>
                <button type="button" id="cnm-btn-close-checkpoint-modal" class="cnm-cur-modal-close" aria-label="Close Checkpoint Modal">&times;</button>
            </div>

            <div id="cnm-chk-alert-error" class="cnm-cur-alert is-error cnm-u-hidden"></div>
            <div id="cnm-chk-alert-success" class="cnm-cur-alert is-success cnm-u-hidden"></div>

            <form id="cnm-checkpoint-form">
                <input type="hidden" id="cnm-chk-lesson-id" value="">
                <input type="hidden" id="cnm-chk-id" value="">

                <div class="cnm-cur-grid-3 cnm-u-mb-5">
                    <div>
                        <label class="cnm-cur-label" for="cnm-chk-title">Checkpoint Title *</label>
                        <input type="text" id="cnm-chk-title" class="cnm-cur-input" required placeholder="e.g. Real Gas Equations Concept Checkpoint">
                    </div>
                    <div>
                        <label class="cnm-cur-label" for="cnm-chk-passing-percentage">Passing Score (%)</label>
                        <input type="number" id="cnm-chk-passing-percentage" class="cnm-cur-input" value="70" min="0" max="100">
                    </div>
                    <div>
                        <span class="cnm-cur-label">Status</span>
                        <div id="cnm-chk-status-badge" class="cnm-status-toggle-btn is-draft cnm-u-w-full cnm-u-minh-44">Draft</div>
                    </div>
                </div>

                <!-- Questions Container -->
                <div class="cnm-u-mb-6">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-3 cnm-s-g-10px cnm-u-flex-wrap">
                        <h4 class="cnm-u-m-0 cnm-s-c-cur-accent cnm-s-fs-15px cnm-u-font-bold">Multiple-Choice Questions</h4>
                        <button type="button" id="cnm-btn-add-checkpoint-question" class="cnm-adm-btn-gold-outline">
                            + Add Question
                        </button>
                    </div>

                    <div id="cnm-chk-questions-list" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-4">
                        <!-- Dynamic Question Cards rendered here -->
                    </div>
                </div>

                <!-- Action Footer Controls -->
                <div class="cnm-cur-modal-foot">
                    <div class="cnm-u-flex cnm-s-g-10px cnm-u-flex-wrap">
                        <button type="button" id="cnm-btn-publish-checkpoint-submit" class="cnm-status-toggle-btn is-published cnm-u-minh-44 cnm-s-p-0-18px">
                            â— Publish Checkpoint
                        </button>
                        <button type="button" id="cnm-btn-unpublish-checkpoint-submit" class="cnm-status-toggle-btn is-draft cnm-u-hidden cnm-u-minh-44 cnm-s-p-0-18px">
                            â—‹ Revert to Draft
                        </button>
                    </div>
                    <div class="cnm-u-flex cnm-s-g-10px">
                        <button type="button" id="cnm-btn-cancel-checkpoint" class="cnm-cur-btn-secondary">Cancel</button>
                        <button type="submit" id="cnm-btn-save-checkpoint-submit" class="cnm-cur-btn-primary">Save Checkpoint</button>
                    </div>
                </div>
            </form>
        </div>
    </div>


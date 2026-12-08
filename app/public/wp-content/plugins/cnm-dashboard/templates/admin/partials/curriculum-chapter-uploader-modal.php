<?php if (!defined('ABSPATH')) { exit; } ?>
    <!-- Udemy-Style 4-Tab Direct Chapter Content Uploader Modal / Drawer -->
    <div id="cnm-chapter-content-uploader-modal" class="cnm-cur-modal-backdrop cnm-u-hidden" role="dialog" aria-modal="true" aria-labelledby="cnm-uc-modal-title">
        <div class="cnm-cur-modal-card is-wide is-gold cnm-uc-modal-card">
            <div class="cnm-cur-modal-head cnm-uc-modal-head">
                <div class="cnm-uc-head-info">
                    <div class="cnm-uc-head-top">
                        <span class="cnm-uc-eyebrow-pill">Udemy-Style Direct Chapter Studio</span>
                        <span id="cnm-uc-weightage-pill" class="cnm-chapter-weightage-badge is-high-yield">~6.00% &middot; High-Yield</span>
                        <span id="cnm-uc-lesson-slot-badge" class="cnm-badge-mapped">Pre-Built Chapter Slot</span>
                    </div>
                    <h3 id="cnm-uc-modal-title" class="cnm-cur-panel-title">Upload Chapter Content</h3>
                    <p id="cnm-uc-chapter-context" class="cnm-cur-panel-sub">Upload lecture video (.mp4), captions (.vtt), PDF study notes, formula card, chapter test (MCQ), and practice exercise directly to this chapter.</p>
                </div>
                <button type="button" id="cnm-btn-close-chapter-uploader" class="cnm-cur-modal-close" aria-label="Close Chapter Content Uploader">&times;</button>
            </div>

            <div id="cnm-uc-alert-error" class="cnm-cur-alert is-error cnm-u-hidden"></div>
            <div id="cnm-uc-alert-success" class="cnm-cur-alert is-success cnm-u-hidden"></div>

            <!-- 4-Tab Bar -->
            <div class="cnm-uc-tabs" role="tablist" aria-label="Chapter Content Upload Tabs">
                <button type="button" class="cnm-uc-tab-btn is-active" id="cnm-uc-tab-video" role="tab" aria-selected="true" aria-controls="cnm-uc-pane-video" data-uc-tab="video">
                    <span>1. Video &amp; Captions (.mp4 / .vtt)</span>
                </button>
                <button type="button" class="cnm-uc-tab-btn" id="cnm-uc-tab-pdf" role="tab" aria-selected="false" aria-controls="cnm-uc-pane-pdf" data-uc-tab="pdf">
                    <span>2. PDF, Notes &amp; Formula Sheet</span>
                </button>
                <button type="button" class="cnm-uc-tab-btn" id="cnm-uc-tab-test" role="tab" aria-selected="false" aria-controls="cnm-uc-pane-test" data-uc-tab="test">
                    <span>3. Chapter Test (MCQ) &amp; Exercise</span>
                </button>
                <button type="button" class="cnm-uc-tab-btn" id="cnm-uc-tab-options" role="tab" aria-selected="false" aria-controls="cnm-uc-pane-options" data-uc-tab="options">
                    <span>4. Sequencing, Bookmarks &amp; Doubts</span>
                </button>
            </div>

            <form id="cnm-chapter-uploader-form">
                <input type="hidden" id="cnm-uc-course-id" name="course_id" value="">
                <input type="hidden" id="cnm-uc-section-id" name="section_id" value="">
                <input type="hidden" id="cnm-uc-lesson-id" name="lesson_id" value="">

                <!-- Tab 1: Lecture Video & Captions (.mp4 / .vtt) -->
                <div id="cnm-uc-pane-video" class="cnm-uc-tab-pane" role="tabpanel" aria-labelledby="cnm-uc-tab-video">
                    <div class="cnm-cur-subpanel is-emerald">
                        <div class="cnm-uc-pane-head">
                            <div>
                                <strong class="cnm-s-c-cur-emerald-fg cnm-s-fs-13p5px">Lecture Video (.mp4) &amp; Duration</strong>
                                <div class="cnm-s-c-cur-muted cnm-s-fs-12px">Upload an H.264 `.mp4` lecture file directly into protected byte-range storage or use a reference filename.</div>
                            </div>
                            <button type="button" id="cnm-uc-btn-sample-video" class="cnm-adm-btn-ghost">Use sample_lecture.mp4</button>
                        </div>

                        <div id="cnm-uc-video-dropzone" class="cnm-uc-dropzone">
                            <div class="cnm-uc-dropzone-copy">
                                <strong>Drop Chapter `.mp4` Video or Browse File</strong>
                                <span>Up to <?php echo esc_html((string) $uploadLimits['max_video_mb']); ?>MB &middot; Stored in protected storage (`is_test_fixture = 0`)</span>
                            </div>
                            <div class="cnm-uc-dropzone-controls">
                                <input type="file" id="cnm-uc-video-file" class="cnm-cur-input" accept="video/mp4,.mp4" aria-label="Select chapter video file">
                                <button type="button" id="cnm-uc-btn-upload-video" class="cnm-cur-btn-primary">Upload .mp4 Now</button>
                            </div>
                        </div>

                        <div id="cnm-uc-video-progress-wrap" class="cnm-u-hidden cnm-s-m-10px-0">
                            <div class="cnm-s-bg-cur-input-bg cnm-s-h-7px cnm-s-rad-4px cnm-s-ov-hidden cnm-s-b-1px-solid-cur-border">
                                <div id="cnm-uc-video-progress-bar" class="cnm-s-bg-cur-emerald-fg cnm-s-w-0pct cnm-s-h-100pct cnm-s-tr-width-0p15s"></div>
                            </div>
                            <div id="cnm-uc-video-progress-text" class="cnm-s-fs-12px cnm-s-c-cur-emerald-fg cnm-u-mt-1">Uploading video...</div>
                        </div>

                        <div class="cnm-cur-grid-2 cnm-u-mt-3 cnm-u-mb-0">
                            <div>
                                <label class="cnm-cur-label" for="cnm-uc-video-ref">Video Reference / Protected Filename (.mp4)</label>
                                <input type="text" id="cnm-uc-video-ref" name="video_reference" class="cnm-cur-input" placeholder="e.g. sample_lecture.mp4 or uploaded .mp4 reference">
                            </div>
                            <div>
                                <label class="cnm-cur-label cnm-u-flex cnm-u-justify-between cnm-u-items-center" for="cnm-uc-duration-seconds">
                                    <span>Lecture Duration (Seconds)</span>
                                    <span id="cnm-uc-duration-readout" class="cnm-adm-tabular cnm-s-c-cur-accent cnm-u-font-bold">15:00</span>
                                </label>
                                <input type="number" id="cnm-uc-duration-seconds" name="duration_seconds" class="cnm-cur-input" min="1" value="900">
                                <div class="cnm-uc-preset-row">
                                    <button type="button" class="cnm-uc-duration-preset cnm-adm-btn-ghost" data-seconds="600">10m</button>
                                    <button type="button" class="cnm-uc-duration-preset cnm-adm-btn-ghost" data-seconds="900">15m</button>
                                    <button type="button" class="cnm-uc-duration-preset cnm-adm-btn-ghost" data-seconds="1200">20m</button>
                                    <button type="button" class="cnm-uc-duration-preset cnm-adm-btn-ghost" data-seconds="1800">30m</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="cnm-cur-subpanel is-sky cnm-u-mb-0">
                        <div class="cnm-uc-pane-head">
                            <div>
                                <strong class="cnm-s-c-cur-sky-fg cnm-s-fs-13p5px">Closed Captions &amp; Transcript (.vtt)</strong>
                                <div class="cnm-s-c-cur-muted cnm-s-fs-12px">Attach WebVTT closed captions for student accessibility and keyword search.</div>
                            </div>
                            <button type="button" id="cnm-uc-btn-sample-captions" class="cnm-adm-btn-ghost">Use sample_captions.vtt</button>
                        </div>
                        <div class="cnm-cur-grid-2 cnm-u-mb-0 cnm-s-ai-end">
                            <div>
                                <label class="cnm-cur-label" for="cnm-uc-captions-url">Captions Filename / URL (.vtt)</label>
                                <input type="text" id="cnm-uc-captions-url" name="captions_url" class="cnm-cur-input" placeholder="e.g. sample_captions.vtt">
                            </div>
                            <div class="cnm-u-flex cnm-u-gap-2 cnm-u-items-center cnm-u-flex-wrap">
                                <input type="file" id="cnm-uc-captions-file" class="cnm-cur-input cnm-s-fx-1-1-180px cnm-s-w-auto" accept=".vtt,text/vtt" aria-label="Select chapter captions file">
                                <button type="button" id="cnm-uc-btn-upload-captions" class="cnm-adm-btn-ghost">Upload .vtt</button>
                            </div>
                        </div>
                        <div id="cnm-uc-captions-status" class="cnm-u-hidden cnm-s-fs-12px cnm-s-c-cur-sky-fg cnm-s-mt-6px"></div>
                    </div>
                </div>

                <!-- Tab 2: Chapter PDF, Notes & Formula Sheet (.pdf) -->
                <div id="cnm-uc-pane-pdf" class="cnm-uc-tab-pane cnm-u-hidden" role="tabpanel" aria-labelledby="cnm-uc-tab-pdf">
                    <div class="cnm-cur-subpanel is-sky">
                        <div class="cnm-uc-pane-head">
                            <div>
                                <strong class="cnm-s-c-cur-sky-fg cnm-s-fs-13p5px">Chapter PDF Study Notes &amp; Printable Worksheet (.pdf)</strong>
                                <div class="cnm-s-c-cur-muted cnm-s-fs-12px">Upload a protected `.pdf` supplement or enter the chapter study guide title and summary.</div>
                            </div>
                        </div>
                        <div id="cnm-uc-pdf-dropzone" class="cnm-uc-dropzone">
                            <div class="cnm-uc-dropzone-copy">
                                <strong>Drop Chapter `.pdf` Notes / Derivation Sheet or Browse File</strong>
                                <span>Max <?php echo esc_html((string) $uploadLimits['max_pdf_mb']); ?>MB &middot; Served to entitled students via protected stream</span>
                            </div>
                            <div class="cnm-uc-dropzone-controls">
                                <input type="file" id="cnm-uc-pdf-file" class="cnm-cur-input" accept="application/pdf,.pdf" aria-label="Select chapter PDF file">
                                <button type="button" id="cnm-uc-btn-upload-pdf" class="cnm-cur-btn-primary">Upload .pdf Now</button>
                            </div>
                        </div>
                        <div id="cnm-uc-pdf-status" class="cnm-u-hidden cnm-s-fs-12px cnm-s-c-cur-emerald-fg cnm-s-mt-6px"></div>

                        <div class="cnm-cur-grid-2 cnm-u-mt-3 cnm-s-mb-10px">
                            <div>
                                <label class="cnm-cur-label" for="cnm-uc-pdf-title">PDF / Study Material Title</label>
                                <input type="text" id="cnm-uc-pdf-title" name="pdf_title" class="cnm-cur-input" placeholder="e.g. Complete Chapter Derivation &amp; Revision Sheet (PDF)">
                            </div>
                            <div>
                                <label class="cnm-cur-label" for="cnm-uc-pdf-url">Attached PDF Filename / URL</label>
                                <input type="text" id="cnm-uc-pdf-url" name="pdf_url" class="cnm-cur-input" placeholder="e.g. chapter_notes.pdf (auto-filled on upload)">
                            </div>
                        </div>
                        <div>
                            <label class="cnm-cur-label" for="cnm-uc-handbook-summary">Chapter Concept Notes / Handbook Summary</label>
                            <textarea id="cnm-uc-handbook-summary" name="handbook_summary" class="cnm-cur-textarea" rows="3" placeholder="Key conceptual takeaways, physical intuition, and core exam revision points..."></textarea>
                        </div>
                    </div>

                    <div class="cnm-cur-subpanel is-gold cnm-u-mb-0">
                        <div class="cnm-uc-pane-head">
                            <div>
                                <strong class="cnm-s-c-cur-accent cnm-s-fs-13p5px">High-Yield Formula Card &amp; Exam Trap Validity Conditions</strong>
                                <div class="cnm-s-c-cur-muted cnm-s-fs-12px">Every JEE/NEET formula card pairs the mathematical expression with explicit validity conditions.</div>
                            </div>
                        </div>
                        <div class="cnm-cur-grid-2 cnm-u-mb-0">
                            <div>
                                <label class="cnm-cur-label" for="cnm-uc-formula-expression">Formula Expression</label>
                                <input type="text" id="cnm-uc-formula-expression" name="formula_expression" class="cnm-cur-input" placeholder="e.g. Ï„_net = I Î±  |  L = I Ï‰  |  Î”G = Î”H - TÎ”S">
                            </div>
                            <div>
                                <label class="cnm-cur-label" for="cnm-uc-formula-conditions">Validity Conditions &amp; When NOT to Use</label>
                                <input type="text" id="cnm-uc-formula-conditions" name="formula_conditions" class="cnm-cur-input" placeholder="e.g. Rigid body about fixed axis or COM; invalid for non-inertial axis without pseudo-torque">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tab 3: Chapter Test (MCQ) & Practice Exercise -->
                <div id="cnm-uc-pane-test" class="cnm-uc-tab-pane cnm-u-hidden" role="tabpanel" aria-labelledby="cnm-uc-tab-test">
                    <div class="cnm-cur-subpanel is-gold">
                        <div class="cnm-uc-pane-head">
                            <div>
                                <strong class="cnm-s-c-cur-accent cnm-s-fs-13p5px">Chapter Concept Test (4-Option Single-Correct MCQ)</strong>
                                <div class="cnm-s-c-cur-muted cnm-s-fs-12px">Appends or updates a concept checkpoint question on this chapter's primary lesson.</div>
                            </div>
                            <button type="button" id="cnm-uc-btn-fill-sample-mcq" class="cnm-adm-btn-gold-outline">+ Fill Sample JEE/NEET MCQ</button>
                        </div>
                        <div class="cnm-s-mb-10px">
                            <label class="cnm-cur-label" for="cnm-uc-mcq-prompt">Question Prompt</label>
                            <textarea id="cnm-uc-mcq-prompt" class="cnm-cur-textarea" rows="2" placeholder="Enter a conceptual JEE/NEET multiple-choice question for this chapter..."></textarea>
                        </div>
                        <div class="cnm-cur-grid-2 cnm-s-mb-10px">
                            <div>
                                <label class="cnm-cur-label" for="cnm-uc-mcq-choice-a">Choice A</label>
                                <input type="text" id="cnm-uc-mcq-choice-a" class="cnm-cur-input" placeholder="Option A">
                            </div>
                            <div>
                                <label class="cnm-cur-label" for="cnm-uc-mcq-choice-b">Choice B</label>
                                <input type="text" id="cnm-uc-mcq-choice-b" class="cnm-cur-input" placeholder="Option B">
                            </div>
                            <div>
                                <label class="cnm-cur-label" for="cnm-uc-mcq-choice-c">Choice C</label>
                                <input type="text" id="cnm-uc-mcq-choice-c" class="cnm-cur-input" placeholder="Option C">
                            </div>
                            <div>
                                <label class="cnm-cur-label" for="cnm-uc-mcq-choice-d">Choice D</label>
                                <input type="text" id="cnm-uc-mcq-choice-d" class="cnm-cur-input" placeholder="Option D">
                            </div>
                        </div>
                        <div class="cnm-cur-grid-2-1 cnm-u-mb-0">
                            <div>
                                <label class="cnm-cur-label" for="cnm-uc-mcq-explanation">Step-by-Step Solution &amp; Explanation</label>
                                <input type="text" id="cnm-uc-mcq-explanation" class="cnm-cur-input" placeholder="Explain why the correct choice holds and why common traps fail...">
                            </div>
                            <div>
                                <label class="cnm-cur-label" for="cnm-uc-mcq-correct">Correct Choice</label>
                                <select id="cnm-uc-mcq-correct" class="cnm-cur-select">
                                    <option value="A">Choice A</option>
                                    <option value="B">Choice B</option>
                                    <option value="C">Choice C</option>
                                    <option value="D">Choice D</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="cnm-cur-subpanel is-emerald cnm-u-mb-0">
                        <div class="cnm-uc-pane-head">
                            <div>
                                <strong class="cnm-s-c-cur-emerald-fg cnm-s-fs-13p5px">Chapter Practice Exercise / Application Drill</strong>
                                <div class="cnm-s-c-cur-muted cnm-s-fs-12px">Add a structured problem-solving exercise with a worked hint/solution for students.</div>
                            </div>
                        </div>
                        <div class="cnm-cur-grid-2 cnm-s-mb-10px">
                            <div>
                                <label class="cnm-cur-label" for="cnm-uc-exercise-title">Exercise Title</label>
                                <input type="text" id="cnm-uc-exercise-title" name="exercise_title" class="cnm-cur-input" placeholder="e.g. Application Drill 1: Conservation &amp; Boundary Analysis">
                            </div>
                            <div>
                                <label class="cnm-cur-label" for="cnm-uc-exercise-solution">Worked Solution / Method Hint</label>
                                <input type="text" id="cnm-uc-exercise-solution" name="exercise_solution" class="cnm-cur-input" placeholder="e.g. Identify the invariant axis first, then equate impulse-momentum...">
                            </div>
                        </div>
                        <div>
                            <label class="cnm-cur-label" for="cnm-uc-exercise-prompt">Exercise Problem Statement</label>
                            <textarea id="cnm-uc-exercise-prompt" name="exercise_prompt" class="cnm-cur-textarea" rows="2" placeholder="Describe the practice problem or derivation task for the student..."></textarea>
                        </div>
                    </div>
                </div>

                <!-- Tab 4: Sequencing & Student Options (Bookmarks & Doubts) -->
                <div id="cnm-uc-pane-options" class="cnm-uc-tab-pane cnm-u-hidden" role="tabpanel" aria-labelledby="cnm-uc-tab-options">
                    <div class="cnm-cur-subpanel is-gold cnm-u-mb-0">
                        <div class="cnm-uc-pane-head">
                            <div>
                                <strong class="cnm-s-c-cur-accent cnm-s-fs-13p5px">Chapter Sequencing &amp; Student Engagement Controls</strong>
                                <div class="cnm-s-c-cur-muted cnm-s-fs-12px">Configure chapter sequence number (`01..N`), student bookmarking, Ask-a-Doubt Q&amp;A thread, and publication status.</div>
                            </div>
                        </div>
                        <div class="cnm-cur-grid-2 cnm-s-mb-14px">
                            <div>
                                <label class="cnm-cur-label" for="cnm-uc-sort-order">Chapter Sequence Number (`sort_order`)</label>
                                <input type="number" id="cnm-uc-sort-order" name="sort_order" class="cnm-cur-input" min="1" max="200" value="1">
                            </div>
                            <div>
                                <label class="cnm-cur-label" for="cnm-uc-publish-status">Chapter Content Publication Status</label>
                                <select id="cnm-uc-publish-status" name="status" class="cnm-cur-select">
                                    <option value="published">Published (Live for entitled students)</option>
                                    <option value="draft">Draft (Hidden from students; Admin Preview enabled)</option>
                                </select>
                            </div>
                        </div>

                        <div class="cnm-uc-checkbox-stack">
                            <label class="cnm-uc-checkbox-card" for="cnm-uc-allow-bookmarks">
                                <input type="checkbox" id="cnm-uc-allow-bookmarks" name="allow_bookmarks" checked>
                                <div class="cnm-uc-checkbox-copy">
                                    <strong>Enable Student Chapter Bookmarks &amp; Timestamp Notes</strong>
                                    <span>Allows students to bookmark key video timestamps, formula cards, and personal revision notes on this chapter.</span>
                                </div>
                            </label>
                            <label class="cnm-uc-checkbox-card" for="cnm-uc-allow-doubts">
                                <input type="checkbox" id="cnm-uc-allow-doubts" name="allow_doubts" checked>
                                <div class="cnm-uc-checkbox-copy">
                                    <strong>Enable Student Ask-a-Doubt Q&amp;A on this Chapter</strong>
                                    <span>Allows students to post timestamp-linked conceptual doubts and view faculty answers inside the chapter player.</span>
                                </div>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="cnm-cur-modal-foot cnm-s-mt-18px">
                    <div class="cnm-s-fs-12px cnm-s-c-cur-muted">
                        Saves directly to this pre-built chapter slot without creating duplicate chapters or manual lessons.
                    </div>
                    <div class="cnm-u-flex cnm-s-g-10px cnm-u-flex-wrap">
                        <button type="button" id="cnm-btn-cancel-chapter-uploader" class="cnm-cur-btn-secondary">Cancel</button>
                        <button type="submit" id="cnm-btn-save-chapter-uploader" class="cnm-cur-btn-primary">Save &amp; Upload to Chapter</button>
                    </div>
                </div>
            </form>
        </div>
    </div>


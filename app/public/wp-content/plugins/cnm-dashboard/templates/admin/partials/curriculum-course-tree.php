<?php if (!defined('ABSPATH')) { exit; } ?>
    <!-- Course Tree List -->
    <div id="cnm-courses-admin-list" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-4">
        <?php if (empty($courses)): ?>
            <div class="cnm-courses-empty-state">
                <p class="cnm-courses-empty-title">No courses created yet.</p>
                <p class="cnm-u-m-0 cnm-s-fs-13p5px">Click "+ Create Course" above to build the curriculum hierarchy.</p>
            </div>
        <?php else: ?>
            <?php
            $nonFixtureRank = 0;
            foreach ($courses as $c):
                $isFixture = $isCourseFixtureFallback($c);
                if (!$isFixture) {
                    $nonFixtureRank++;
                }
                $isDefaultExpanded = (!$isFixture && $nonFixtureRank <= 3);
                $isPublished = ($c['status'] ?? 'draft') === 'published';
                $sections = $c['sections'] ?? [];
                $unsectioned = $c['unsectioned_lessons'] ?? [];
                $totalLessons = 0;
                $publishedLessonsInCourse = 0;
                $publishedDegradedInCourse = 0;
                $readyLessons = 0;
                $videoPendingCount = 0;
                $mappingPendingLessons = 0;
                $searchTokens = ['#' . $c['id'], (string) ($c['title'] ?? ''), (string) ($c['product_code'] ?? '')];

                foreach ($sections as $s) {
                    $searchTokens[] = (string) ($s['title'] ?? '');
                    foreach ($s['lessons'] ?? [] as $sl) {
                        $totalLessons++;
                        $searchTokens[] = '#' . ($sl['id'] ?? '');
                        $searchTokens[] = (string) ($sl['title'] ?? '');
                        $hasMedia = !empty($sl['media_exists']) || !empty($sl['media_available']);
                        $hasTax = !empty($sl['subject_name']);
                        $isSlPub = (($sl['status'] ?? 'draft') === 'published');
                        $durSl = (int) ($sl['duration_seconds'] ?? 0);
                        if (!$hasMedia) $videoPendingCount++;
                        if (!$hasTax) $mappingPendingLessons++;
                        if ($hasMedia && $hasTax) $readyLessons++;
                        if ($isSlPub) {
                            $publishedLessonsInCourse++;
                            if (!$hasMedia || !$hasTax || $durSl <= 0) {
                                $publishedDegradedInCourse++;
                            }
                        }
                    }
                }
                foreach ($unsectioned as $ul) {
                    $totalLessons++;
                    $searchTokens[] = '#' . ($ul['id'] ?? '');
                    $searchTokens[] = (string) ($ul['title'] ?? '');
                    $hasMedia = !empty($ul['media_exists']) || !empty($ul['media_available']);
                    $hasTax = !empty($ul['subject_name']);
                    $isUlPub = (($ul['status'] ?? 'draft') === 'published');
                    $durUl = (int) ($ul['duration_seconds'] ?? 0);
                    if (!$hasMedia) $videoPendingCount++;
                    if (!$hasTax) $mappingPendingLessons++;
                    if ($hasMedia && $hasTax) $readyLessons++;
                    if ($isUlPub) {
                        $publishedLessonsInCourse++;
                        if (!$hasMedia || !$hasTax || $durUl <= 0) {
                            $publishedDegradedInCourse++;
                        }
                    }
                }

                $readyLessons = isset($c['ready_lessons_count']) ? (int) $c['ready_lessons_count'] : $readyLessons;
                $videoPendingCount = isset($c['video_pending_count']) ? (int) $c['video_pending_count'] : $videoPendingCount;
                $mappingPendingLessons = isset($c['mapping_pending_lessons_count']) ? (int) $c['mapping_pending_lessons_count'] : $mappingPendingLessons;
                $publishedDegradedInCourse = isset($c['published_degraded_lessons_count']) ? (int) $c['published_degraded_lessons_count'] : $publishedDegradedInCourse;
                $isCourseLiveDegraded = $isPublished && (!empty($c['is_live_degraded']) || $publishedLessonsInCourse === 0 || $publishedDegradedInCourse > 0);
                $courseStatusClass = $isPublished ? ($isCourseLiveDegraded ? 'is-published-degraded' : 'is-published') : 'is-draft';
                $courseStatusTitle = $isPublished
                    ? ($isCourseLiveDegraded ? 'Published to students with empty or incomplete lessons' : 'Published and ready for students')
                    : 'Draft (hidden from students)';
                $unsectionedCount = count($unsectioned);

                $courseMeta = $c['course_meta'] ?? ($c['meta'] ?? []);
                $rawExamStream = trim((string) ($courseMeta['exam_stream'] ?? ($c['exam_stream'] ?? '')));
                if ($rawExamStream === '') {
                    $titleSlugHay = (string) ($c['title'] ?? '') . ' ' . (string) ($c['slug'] ?? '');
                    $hasNeetHint = (bool) preg_match('/\bneet\b/i', $titleSlugHay);
                    $hasJeeHint = (bool) preg_match('/\bjee\b/i', $titleSlugHay);
                    if ($hasNeetHint && !$hasJeeHint) {
                        $examStream = 'NEET';
                    } elseif ($hasJeeHint && !$hasNeetHint) {
                        $examStream = 'JEE';
                    } else {
                        $examStream = 'NEET & JEE';
                    }
                } else {
                    $examStream = $rawExamStream;
                }
                $streamLower = strtolower($examStream);
                $hasJeeStream = str_contains($streamLower, 'jee');
                $hasNeetStream = str_contains($streamLower, 'neet');
                $streamAttr = ($hasJeeStream && $hasNeetStream) ? 'shared' : ($hasNeetStream ? 'neet' : ($hasJeeStream ? 'jee' : 'shared'));

                $rawClassLevel = trim((string) ($courseMeta['class_level'] ?? ($c['class_level'] ?? '')));
                $classLevelDisplay = '';
                if ($rawClassLevel !== '') {
                    $classLevelDisplay = preg_match('/^class\b/i', $rawClassLevel) ? $rawClassLevel : ('Class ' . $rawClassLevel);
                }
                $has11 = str_contains($rawClassLevel, '11');
                $has12 = str_contains($rawClassLevel, '12');
                $classAttr = ($has11 && $has12) ? 'both' : ($has11 ? '11' : ($has12 ? '12' : 'unset'));
                $streamBadgeText = $classLevelDisplay !== '' ? ($examStream . ' Â· ' . $classLevelDisplay) : $examStream;

                $courseSubjectName = trim((string) ($c['subject_name'] ?? ''));
                if ($courseSubjectName === '' && !empty($sections)) {
                    $secSubjs = array_unique(array_filter(array_map(static fn($s) => trim((string) ($s['subject_name'] ?? '')), $sections)));
                    if (count($secSubjs) === 1) {
                        $courseSubjectName = reset($secSubjs);
                    }
                }
                if ($courseSubjectName !== '') {
                    $searchTokens[] = $courseSubjectName;
                }
                $searchTokens[] = $streamBadgeText;

                $courseTaxStatus = ($c['taxonomy_status'] ?? ($courseMeta['taxonomy_status'] ?? '')) ?: ($courseSubjectName !== '' ? 'mapped' : 'mapping_pending');
                $readinessClass = $totalLessons === 0
                    ? ($isPublished ? 'is-empty-published' : 'is-empty')
                    : ($readyLessons >= $totalLessons ? '' : 'is-partial');
                $readinessLabel = $totalLessons === 0
                    ? ($isPublished ? 'Empty Â· 0 Lessons' : '0 Lessons')
                    : ((int) $readyLessons . '/' . (int) $totalLessons . ' Ready');
                $searchHaystack = strtolower(implode(' ', $searchTokens));
                $courseTitleSplit = $splitDemoTag((string) ($c['title'] ?? ''));
                $secCountNum = count($sections);
            ?>
                <div class="cnm-course-admin-row"
                     data-course-id="<?php echo esc_attr($c['id']); ?>"
                     data-product="<?php echo esc_attr(strtolower($c['product_code'] ?? '')); ?>"
                     data-stream="<?php echo esc_attr($streamAttr); ?>"
                     data-class-level="<?php echo esc_attr($classAttr); ?>"
                     data-is-fixture="<?php echo $isFixture ? '1' : '0'; ?>"
                     data-status="<?php echo esc_attr($c['status'] ?? 'draft'); ?>"
                     data-live-degraded="<?php echo $isCourseLiveDegraded ? '1' : '0'; ?>"
                     data-subject="<?php echo esc_attr($courseSubjectName !== '' ? strtolower($courseSubjectName) : 'mapping_pending'); ?>"
                     data-tax-status="<?php echo esc_attr($courseTaxStatus); ?>"
                     data-video-pending="<?php echo $videoPendingCount > 0 ? '1' : '0'; ?>"
                     data-mapping-pending="<?php echo ($courseTaxStatus !== 'mapped' || $mappingPendingLessons > 0) ? '1' : '0'; ?>"
                     data-unsectioned="<?php echo $unsectionedCount > 0 ? '1' : '0'; ?>"
                     data-search="<?php echo esc_attr($searchHaystack); ?>"
                     style="<?php echo $isFixture ? 'display: none;' : ''; ?>">
                    <!-- Course Header Bar (Deterministic 2-Line Stack) -->
                    <div class="cnm-course-header-bar">
                        <div class="cnm-course-header-left">
                            <button type="button"
                                    class="cnm-course-accordion-btn"
                                    data-course-id="<?php echo esc_attr($c['id']); ?>"
                                    aria-expanded="<?php echo $isDefaultExpanded ? 'true' : 'false'; ?>"
                                    aria-label="Toggle chapters for <?php echo esc_attr($c['title']); ?>">
                                <svg class="cnm-course-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
                            </button>
                            <div class="cnm-course-title-stack">
                                <div class="cnm-course-title-row">
                                    <span class="cnm-course-title-text">
                                        <?php echo esc_html($courseTitleSplit['title']); ?>
                                    </span>
                                    <?php if ($courseTitleSplit['is_demo']): ?>
                                        <span class="cnm-badge-demo">FOUNDER DEMO</span>
                                    <?php endif; ?>
                                    <?php if ($isFixture): ?>
                                        <span class="cnm-badge-fixture">[TEST FIXTURE]</span>
                                    <?php endif; ?>
                                </div>
                                <div class="cnm-course-meta-row">
                                    <span class="cnm-badge-program">
                                        <?php echo esc_html($c['product_code'] ?? 'GENERAL'); ?>
                                    </span>
                                    <span class="cnm-badge-stream">
                                        <?php echo esc_html($streamBadgeText); ?>
                                    </span>
                                    <span class="cnm-adm-tabular cnm-course-meta-counts">
                                        #<?php echo esc_html($c['id']); ?> &middot; <?php echo (int) $secCountNum; ?> <?php echo $secCountNum === 1 ? 'Chapter' : 'Chapters'; ?> &middot; <?php echo (int) $totalLessons; ?> <?php echo $totalLessons === 1 ? 'Lesson' : 'Lessons'; ?>
                                    </span>
                                    <span class="cnm-readiness-pill <?php echo esc_attr($readinessClass); ?>">
                                        <?php echo esc_html($readinessLabel); ?>
                                    </span>
                                    <?php if ($courseTaxStatus === 'mapped' && $courseSubjectName !== ''): ?>
                                        <span class="cnm-badge-mapped">Mapped: <?php echo esc_html($courseSubjectName); ?></span>
                                    <?php else: ?>
                                        <span class="cnm-badge-pending">Mapping pending</span>
                                    <?php endif; ?>
                                    <?php if ($isCourseLiveDegraded): ?>
                                        <span class="cnm-chip-badge is-warn">Live &middot; Gaps</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <div class="cnm-course-actions-row">
                            <button type="button" class="cnm-toggle-course-status-btn cnm-status-toggle-btn <?php echo esc_attr($courseStatusClass); ?>" data-course-id="<?php echo esc_attr($c['id']); ?>" data-current-status="<?php echo esc_attr($c['status'] ?? 'draft'); ?>" title="<?php echo esc_attr($courseStatusTitle); ?>">
                                <?php echo $isPublished ? 'â— Published' : 'â—‹ Draft'; ?>
                            </button>
                            <button type="button" class="cnm-btn-add-section cnm-adm-btn-gold-outline" data-course-id="<?php echo esc_attr($c['id']); ?>" data-course-title="<?php echo esc_attr($c['title']); ?>">
                                + Add Chapter
                            </button>
                            <a href="<?php echo esc_url(site_url('/dashboard/courses/view/' . $c['id'] . '?preview=1')); ?>" target="_blank" class="cnm-adm-btn-ghost">
                                Preview Map
                            </a>
                            <button type="button" class="cnm-btn-edit-course cnm-adm-btn-ghost" data-course-id="<?php echo esc_attr($c['id']); ?>">
                                Edit Course
                            </button>
                            <button type="button" class="cnm-btn-delete-course cnm-adm-btn-danger-quiet" data-course-id="<?php echo esc_attr($c['id']); ?>" data-course-title="<?php echo esc_attr($c['title']); ?>" aria-label="Delete Course">
                                <?php echo $adminSvgIcon('trash-2', 13); ?>
                            </button>
                        </div>
                    </div>

                    <!-- Course Sections & Lessons Content -->
                    <div class="cnm-course-body<?php echo $isDefaultExpanded ? '' : ' is-collapsed'; ?>">
                        <?php if (empty($sections) && empty($unsectioned)): ?>
                            <div class="cnm-empty-course-bar">
                                <span>No chapters or lessons created in this course yet.</span>
                                <button type="button" class="cnm-btn-empty-add-section cnm-adm-btn-gold-outline" data-course-id="<?php echo esc_attr($c['id']); ?>" data-course-title="<?php echo esc_attr($c['title']); ?>">
                                    + Add First Chapter
                                </button>
                            </div>
                        <?php else: ?>
                            <div class="cnm-u-flex cnm-u-flex-col cnm-s-g-14px">
                                <?php foreach ($sections as $secIdx => $sec):
                                    $lessons = $sec['lessons'] ?? [];
                                    $secLesCount = count($lessons);
                                    $secMeta = $sec['section_meta'] ?? ($sec['meta'] ?? []);
                                    $secTaxStatus = $secMeta['taxonomy_status'] ?? ($sec['taxonomy_status'] ?? 'mapping_pending');
                                    $secChapterKey = trim((string) ($secMeta['chapter_key'] ?? ($sec['chapter_key'] ?? '')));
                                    $secTopicName = trim((string) ($sec['topic_name'] ?? ''));
                                    $secSubjectName = trim((string) ($sec['subject_name'] ?? ''));
                                    $secPrereqNote = $secMeta['prerequisite_note'] ?? ($sec['prerequisite_note'] ?? '');
                                    $secMappedLabel = $secTopicName !== '' ? $secTopicName : $secChapterKey;
                                    $chInv = is_array($sec['chapter_inventory'] ?? null)
                                        ? $sec['chapter_inventory']
                                        : $resolveChapterInventoryAndWeightage($sec, $c, (int) $secIdx);
                                ?>
                                    <div class="cnm-section-card cnm-cur-section-block"
                                         data-section-id="<?php echo esc_attr($sec['id']); ?>"
                                         data-course-id="<?php echo esc_attr($c['id']); ?>"
                                         data-primary-lesson-id="<?php echo esc_attr($chInv['primary_lesson_id']); ?>">
                                        <!-- Section Header -->
                                        <div class="cnm-section-header">
                                            <div class="cnm-section-title-group">
                                                <span class="cnm-chapter-seq-pill cnm-adm-tabular"><?php echo esc_html($chInv['seq_label']); ?></span>
                                                <span class="cnm-section-folder-icon"><?php echo $adminSvgIcon('folder', 14); ?></span>
                                                <span class="cnm-section-title-text">
                                                    <?php echo esc_html($sec['title']); ?>
                                                </span>
                                                <span class="cnm-chapter-weightage-badge <?php echo esc_attr($chInv['yield_class']); ?>"
                                                      data-chapter-weightage-badge="1"
                                                      title="Exam Weightage &amp; Pareto 80/20 Yield Classification">
                                                    <?php echo esc_html($chInv['weightage_display']); ?>
                                                </span>
                                                <span class="cnm-adm-tabular cnm-section-order-meta">
                                                    (Order: <span class="cnm-sec-order-num"><?php echo esc_html($sec['sort_order'] ?? ($secIdx + 1)); ?></span> &bull; <?php echo (int) $secLesCount; ?> <?php echo $secLesCount === 1 ? 'Lesson' : 'Lessons'; ?>)
                                                </span>
                                                <?php if ($secTaxStatus === 'mapped' && $secMappedLabel !== ''): ?>
                                                    <span class="cnm-badge-mapped">
                                                        Mapped: <?php echo esc_html($secMappedLabel); ?>
                                                    </span>
                                                <?php elseif ($secSubjectName !== ''): ?>
                                                    <span class="cnm-badge-subj-partial">
                                                        Subject: <?php echo esc_html($secSubjectName); ?> &middot; Topic pending
                                                    </span>
                                                <?php else: ?>
                                                    <span class="cnm-badge-pending">
                                                        Mapping pending
                                                    </span>
                                                <?php endif; ?>
                                                <?php if (!empty($secPrereqNote)): ?>
                                                    <span class="cnm-section-prereq-note">&bull; Prerequisite: <?php echo esc_html($secPrereqNote); ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="cnm-section-actions-row">
                                                <?php if ($secCountNum > 1): ?>
                                                    <button type="button" class="cnm-adm-reorder-btn" data-reorder-type="section" data-direction="up" data-course-id="<?php echo esc_attr($c['id']); ?>" data-section-id="<?php echo esc_attr($sec['id']); ?>" title="Move chapter up" aria-label="Move chapter up" <?php echo $secIdx === 0 ? 'disabled' : ''; ?>>&uarr;</button>
                                                    <button type="button" class="cnm-adm-reorder-btn" data-reorder-type="section" data-direction="down" data-course-id="<?php echo esc_attr($c['id']); ?>" data-section-id="<?php echo esc_attr($sec['id']); ?>" title="Move chapter down" aria-label="Move chapter down" <?php echo $secIdx >= ($secCountNum - 1) ? 'disabled' : ''; ?>>&darr;</button>
                                                <?php endif; ?>
                                                <button type="button"
                                                        class="cnm-cur-btn cnm-cur-btn-upload-chapter cnm-cur-btn-primary"
                                                        data-upload-section-id="<?php echo esc_attr($sec['id']); ?>"
                                                        data-section-id="<?php echo esc_attr($sec['id']); ?>"
                                                        data-course-id="<?php echo esc_attr($c['id']); ?>"
                                                        data-primary-lesson-id="<?php echo esc_attr($chInv['primary_lesson_id']); ?>">
                                                    + Upload Content (Video / PDF / Test / Exercise)
                                                </button>
                                                <button type="button" class="cnm-btn-add-lesson cnm-adm-btn-gold-outline" data-course-id="<?php echo esc_attr($c['id']); ?>" data-product-code="<?php echo esc_attr(strtolower($c['product_code'] ?? '')); ?>" data-section-id="<?php echo esc_attr($sec['id']); ?>">
                                                    + Add Lesson
                                                </button>
                                                <button type="button" class="cnm-btn-edit-section cnm-adm-btn-ghost" data-section-id="<?php echo esc_attr($sec['id']); ?>" data-course-id="<?php echo esc_attr($c['id']); ?>">
                                                    Edit Chapter
                                                </button>
                                                <button type="button" class="cnm-btn-delete-section cnm-adm-btn-danger-quiet" data-section-id="<?php echo esc_attr($sec['id']); ?>" data-section-title="<?php echo esc_attr($sec['title']); ?>" aria-label="Delete Chapter">
                                                    <?php echo $adminSvgIcon('trash-2', 13); ?>
                                                </button>
                                            </div>
                                        </div>

                                        <!-- Udemy-Style Chapter Content Inventory Badges -->
                                        <div class="cnm-chapter-inventory-strip" aria-label="Chapter Content Inventory">
                                            <span class="cnm-inv-badge <?php echo $chInv['has_video'] ? 'is-emerald' : 'is-amber'; ?>" data-inv-badge="video">
                                                &#127916; <?php echo $chInv['has_video'] ? ('Video' . ($chInv['video_reference'] !== '' ? ' &middot; ' . esc_html($chInv['video_reference']) : '')) : 'Video pending'; ?>
                                            </span>
                                            <span class="cnm-inv-badge <?php echo $chInv['pdf_notes_count'] > 0 ? 'is-emerald' : 'is-neutral'; ?>" data-inv-badge="pdf">
                                                &#128196; PDF / Notes (<?php echo (int) $chInv['pdf_notes_count']; ?>)
                                            </span>
                                            <span class="cnm-inv-badge <?php echo $chInv['mcq_count'] > 0 ? 'is-emerald' : 'is-neutral'; ?>" data-inv-badge="mcq">
                                                &#129514; Test / MCQ (<?php echo (int) $chInv['mcq_count']; ?>)
                                            </span>
                                            <span class="cnm-inv-badge <?php echo $chInv['exercise_count'] > 0 ? 'is-emerald' : 'is-neutral'; ?>" data-inv-badge="exercise">
                                                &#127947;&#65039; Exercise (<?php echo (int) $chInv['exercise_count']; ?>)
                                            </span>
                                            <span class="cnm-inv-badge <?php echo $chInv['allow_bookmarks'] ? 'is-sky' : 'is-neutral'; ?>" data-inv-badge="bookmarks">
                                                &#128278; <?php echo $chInv['allow_bookmarks'] ? 'Bookmarks On' : 'Bookmarks Off'; ?>
                                            </span>
                                            <span class="cnm-inv-badge <?php echo $chInv['allow_doubts'] ? 'is-purple' : 'is-neutral'; ?>" data-inv-badge="doubts">
                                                &#128172; <?php echo $chInv['allow_doubts'] ? 'Doubts Q&amp;A On' : 'Doubts Q&amp;A Off'; ?>
                                            </span>
                                        </div>

                                        <!-- Lessons List -->
                                        <?php if (empty($lessons)): ?>
                                            <div class="cnm-section-empty-msg">
                                                No lessons in this chapter &mdash; click <strong>+ Upload Content</strong> above to attach video, PDF, test, or exercises directly.
                                            </div>
                                        <?php else: ?>
                                            <div class="cnm-section-lessons-stack">
                                                <?php foreach ($lessons as $lesIdx => $les) { $renderAdminLessonRow($les, $c, (int) $lesIdx, $secLesCount, true); } ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>

                                <?php if (!empty($unsectioned)): ?>
                                    <!-- Unassigned Lessons Recovery Bucket -->
                                    <div class="cnm-unsectioned-card">
                                        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-s-mb-10px cnm-u-flex-wrap cnm-u-gap-2">
                                            <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2">
                                                <span class="cnm-adm-inline-badge cnm-s-c-cur-amber-fg cnm-s-fw-800 cnm-s-fs-13p5px"><?php echo $adminSvgIcon('alert-triangle', 14); ?><span>Unassigned Lessons &mdash; Assign to a Chapter</span></span>
                                                <span class="cnm-badge-pending"><?php echo count($unsectioned); ?> lesson<?php echo count($unsectioned) === 1 ? '' : 's'; ?></span>
                                            </div>
                                            <span class="cnm-s-fs-11p5px cnm-s-c-cur-muted">Click "Quick Edit &amp; PDF" on any lesson below to assign it to a chapter.</span>
                                        </div>
                                        <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-2">
                                            <?php $unsecTotal = count($unsectioned); foreach ($unsectioned as $uIdx => $uLes) { $renderAdminLessonRow($uLes, $c, (int) $uIdx, $unsecTotal, false); } ?>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>


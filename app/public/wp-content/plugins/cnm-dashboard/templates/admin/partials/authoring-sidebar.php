<?php
/**
 * Partial: RECONNECT Authoring Studio Left Sidebar (6-Gate Validation Checklist & Course Tree).
 *
 * @var array $tree
 * @var int   $currentLessonId
 * @var int   $realCoursesCount
 * @var int   $fixtureCoursesCount
 * @var bool  $activeLessonIsFixture
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<aside class="cnm-authoring-sidebar">
    <!-- 1. Validation Gates Checklist Card (Above the Fold & Interactive) -->
    <div class="cnm-auth-card" id="validationCard">
        <div class="cnm-auth-card-title cnm-mb-2">
            <span>Publishing Readiness Gates</span>
            <span id="gatePassCountBadge" class="cnm-fs-sm cnm-u-text-gold cnm-u-font-bold">0/6</span>
        </div>
        <p class="cnm-mb-2 cnm-fs-xs cnm-u-color-muted">
            Click any gate below to jump straight to its authoring tab.
        </p>
        <div id="validationGatesContainer">
            <div class="cnm-auth-gate-item is-clickable" role="button" tabindex="0" data-target-tab="video" data-focus-id="inputVideoUrl">
                <div class="cnm-auth-gate-item-main">
                    <span class="cnm-auth-gate-icon failed">&#10006;</span>
                    <div>
                        <div class="cnm-auth-gate-name">1. Concept Video &amp; Duration</div>
                        <div class="cnm-auth-gate-desc" id="gateDescVideo">Checking video reference...</div>
                    </div>
                </div>
                <span class="cnm-auth-gate-jump">Tab 2 &rarr;</span>
            </div>
            <div class="cnm-auth-gate-item is-clickable" role="button" tabindex="0" data-target-tab="video" data-focus-id="inputCaptionsUrl">
                <div class="cnm-auth-gate-item-main">
                    <span class="cnm-auth-gate-icon failed">&#10006;</span>
                    <div>
                        <div class="cnm-auth-gate-name">2. Captions or Chapter Outline</div>
                        <div class="cnm-auth-gate-desc" id="gateDescCaptions">Checking captions...</div>
                    </div>
                </div>
                <span class="cnm-auth-gate-jump">Tab 2 &rarr;</span>
            </div>
            <div class="cnm-auth-gate-item is-clickable" role="button" tabindex="0" data-target-tab="visuals" data-focus-id="btnAddFormulaBtn">
                <div class="cnm-auth-gate-item-main">
                    <span class="cnm-auth-gate-icon failed">&#10006;</span>
                    <div>
                        <div class="cnm-auth-gate-name">3. Concept Visual or Formula Cards</div>
                        <div class="cnm-auth-gate-desc" id="gateDescVisuals">Checking visual/formulas...</div>
                    </div>
                </div>
                <span class="cnm-auth-gate-jump">Tab 3 &rarr;</span>
            </div>
            <div class="cnm-auth-gate-item is-clickable" role="button" tabindex="0" data-target-tab="checkpoint" data-focus-id="btnAddQuestionBtn">
                <div class="cnm-auth-gate-item-main">
                    <span class="cnm-auth-gate-icon failed">&#10006;</span>
                    <div>
                        <div class="cnm-auth-gate-name">4. Concept Check (Quiz)</div>
                        <div class="cnm-auth-gate-desc" id="gateDescCheckpoint">Checking questions...</div>
                    </div>
                </div>
                <span class="cnm-auth-gate-jump">Tab 6 &rarr;</span>
            </div>
            <div class="cnm-auth-gate-item is-clickable" role="button" tabindex="0" data-target-tab="core" data-focus-id="selectSubTopic">
                <div class="cnm-auth-gate-item-main">
                    <span class="cnm-auth-gate-icon failed">&#10006;</span>
                    <div>
                        <div class="cnm-auth-gate-name">5. Syllabus Subtopic ID</div>
                        <div class="cnm-auth-gate-desc" id="gateDescSubtopic">Checking subtopic mapping...</div>
                    </div>
                </div>
                <span class="cnm-auth-gate-jump">Tab 1 &rarr;</span>
            </div>
            <div class="cnm-auth-gate-item is-clickable" role="button" tabindex="0" data-target-tab="core" data-focus-id="selectLinkedPractice">
                <div class="cnm-auth-gate-item-main">
                    <span class="cnm-auth-gate-icon failed">&#10006;</span>
                    <div>
                        <div class="cnm-auth-gate-name">6. Canonical REINFORCE Link</div>
                        <div class="cnm-auth-gate-desc" id="gateDescPractice">Checking practice linkage...</div>
                    </div>
                </div>
                <span class="cnm-auth-gate-jump">Tab 1 &rarr;</span>
            </div>
        </div>
        <div id="validationErrorsList" class="cnm-mt-3 cnm-p-2 cnm-bg-error-soft cnm-border-error cnm-radius-ctrl cnm-u-text-error cnm-fs-sm cnm-u-hidden"></div>
    </div>

    <!-- 2. Lesson Hierarchy Card (Bounded Scroll, Real-Course Default, Live Search & Fixture Toggle) -->
    <div class="cnm-auth-card" id="curriculumCard">
        <div class="cnm-auth-card-title">
            <span>Course Curriculum</span>
            <button type="button" class="cnm-btn-secondary cnm-pad-btn-sm cnm-u-minh-44 cnm-min-w-touch cnm-fs-sm" id="btnNewLessonModal">
                + New Lesson
            </button>
        </div>

        <!-- Inline New Lesson Creator Panel -->
        <div id="newLessonPanel" class="cnm-u-hidden cnm-bg-inset cnm-border cnm-radius-ctrl cnm-p-3 cnm-mb-3">
            <h4 class="cnm-mb-2 cnm-fs-md cnm-u-text-gold">Create New Lesson</h4>
            <div class="cnm-auth-form-group cnm-u-mb-2">
                <label class="cnm-auth-label" for="newLessonSectionSelect">Target Section *</label>
                <select id="newLessonSectionSelect" class="cnm-auth-select cnm-u-minh-44 cnm-pad-btn-sm cnm-fs-sm">
                    <?php if (!empty($tree)): ?>
                        <?php foreach ($tree as $c): ?>
                            <?php $isFixOpt = !empty($c['is_fixture_like']); ?>
                            <optgroup label="<?php echo esc_attr($c['title'] . ($isFixOpt ? ' [Fixture]' : '')); ?>" data-is-fixture="<?php echo $isFixOpt ? '1' : '0'; ?>">
                                <?php foreach ($c['sections'] as $s): ?>
                                    <option value="<?php echo (int) $s['id']; ?>"><?php echo esc_html($s['title']); ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>
            <div class="cnm-auth-form-group cnm-mb-2">
                <label class="cnm-auth-label" for="newLessonTitleInput">Title *</label>
                <input type="text" id="newLessonTitleInput" class="cnm-auth-input cnm-u-minh-44 cnm-pad-btn-sm cnm-fs-sm" placeholder="e.g. Parabolic Trajectory Geometry">
            </div>
            <div class="cnm-u-flex cnm-u-gap-2">
                <button type="button" class="cnm-btn-gold cnm-pad-btn-sm cnm-u-minh-44 cnm-fs-sm cnm-flex-1" id="btnSubmitNewLesson">Create</button>
                <button type="button" class="cnm-btn-secondary cnm-pad-btn-sm cnm-u-minh-44 cnm-fs-sm" id="btnCancelNewLesson">Cancel</button>
            </div>
        </div>

        <!-- Search & Fixture Filter Bar -->
        <div class="cnm-auth-tree-toolbar">
            <input type="search" id="treeSearchInput" class="cnm-auth-tree-search" placeholder="Search course, chapter, or lesson..." aria-label="Search curriculum lessons">
            <div class="cnm-auth-tree-filter-row">
                <span id="treeVisibleSummary"><?php echo (int) $realCoursesCount; ?> real courses</span>
                <label class="cnm-auth-fixture-toggle" for="toggleShowTreeFixtures">
                    <input type="checkbox" id="toggleShowTreeFixtures" <?php checked($activeLessonIsFixture); ?>>
                    <span>Fixtures (<?php echo (int) $fixtureCoursesCount; ?>)</span>
                </label>
            </div>
        </div>

        <div class="cnm-auth-tree-list" id="curriculumTreeContainer">
            <?php if (empty($tree)): ?>
                <p class="cnm-u-color-muted cnm-fs-md">No RECONNECT courses authored yet.</p>
            <?php else: ?>
                <?php foreach ($tree as $c): ?>
                    <?php
                    $isFixCourse = !empty($c['is_fixture_like']);
                    $hideFixClass = ($isFixCourse && !$activeLessonIsFixture) ? ' is-hidden-fixture' : '';
                    ?>
                    <div class="cnm-auth-tree-course<?php echo $isFixCourse ? ' is-fixture-course' : ' is-real-course'; ?><?php echo esc_attr($hideFixClass); ?>"
                         data-course-id="<?php echo (int) $c['id']; ?>"
                         data-is-fixture="<?php echo $isFixCourse ? '1' : '0'; ?>">
                        <div class="cnm-auth-tree-course-title"><?php echo esc_html($c['title']); ?></div>
                        <?php if (empty($c['sections'])): ?>
                            <div class="cnm-fs-xs cnm-u-color-muted cnm-pad-chip">0 chapters authored</div>
                        <?php endif; ?>
                        <?php foreach ($c['sections'] as $secIdx => $s): ?>
                            <?php
                            $rawSecOrder = isset($s['sort_order']) && (int) $s['sort_order'] > 0 ? (int) $s['sort_order'] : ($secIdx + 1);
                            $seqBadgeText = sprintf('%02d', $rawSecOrder);
                            $rawSecTitle = (string) ($s['title'] ?? 'Chapter');
                            $cleanSecTitle = (string) preg_replace('/^\s*\d+[\s\.\-\:]*/', '', $rawSecTitle);
                            if ($cleanSecTitle === '') {
                                $cleanSecTitle = $rawSecTitle;
                            }
                            $primaryLessonId = !empty($s['lessons'][0]['id']) ? (int) $s['lessons'][0]['id'] : 0;
                            ?>
                            <div class="cnm-auth-tree-section"
                                 data-section-id="<?php echo (int) $s['id']; ?>"
                                 data-section-order="<?php echo (int) $rawSecOrder; ?>"
                                 data-section-title="<?php echo esc_attr($cleanSecTitle); ?>"
                                 data-primary-lesson-id="<?php echo (int) $primaryLessonId; ?>">
                                <div class="cnm-auth-tree-section-header">
                                    <div class="cnm-auth-tree-section-title">
                                        <span class="cnm-auth-chapter-seq-badge"><?php echo esc_html($seqBadgeText); ?></span>
                                        <span class="cnm-auth-chapter-title-text"><?php echo esc_html($cleanSecTitle); ?></span>
                                    </div>
                                    <button type="button"
                                            class="cnm-auth-upload-chapter-btn"
                                            data-section-id="<?php echo (int) $s['id']; ?>"
                                            data-section-order="<?php echo (int) $rawSecOrder; ?>"
                                            data-section-title="<?php echo esc_attr($cleanSecTitle); ?>"
                                            data-primary-lesson-id="<?php echo (int) $primaryLessonId; ?>"
                                            aria-label="Upload content to chapter <?php echo esc_attr($seqBadgeText . ' ' . $cleanSecTitle); ?>">
                                        Upload to Chapter
                                    </button>
                                </div>
                                <?php foreach ($s['lessons'] as $l): ?>
                                    <?php
                                    $gPassed = (int) ($l['gates_passed'] ?? 0);
                                    $gTotal  = (int) ($l['gates_total'] ?? 6);
                                    ?>
                                    <a href="#lesson-<?php echo (int) $l['id']; ?>"
                                       class="cnm-auth-tree-lesson-item <?php echo (int) $l['id'] === $currentLessonId ? 'active' : ''; ?>"
                                       data-lesson-id="<?php echo (int) $l['id']; ?>"
                                       data-section-id="<?php echo (int) $s['id']; ?>"
                                       data-section-order="<?php echo (int) $rawSecOrder; ?>"
                                       data-course-title="<?php echo esc_attr($c['title']); ?>"
                                       data-section-title="<?php echo esc_attr($s['title']); ?>">
                                        <span class="cnm-auth-lesson-name"><?php echo esc_html($l['title']); ?></span>
                                        <span class="cnm-auth-tree-lesson-badges">
                                            <span class="cnm-auth-tree-gates-mini<?php echo $gPassed === $gTotal ? ' is-ready' : ''; ?>"><?php echo $gPassed . '/' . $gTotal; ?></span>
                                            <span class="cnm-authoring-badge <?php echo $l['status'] === 'published' ? 'badge-published' : 'badge-draft'; ?> cnm-u-text-10 cnm-pad-badge">
                                                <?php echo esc_html(strtoupper($l['status'])); ?>
                                            </span>
                                        </span>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</aside>

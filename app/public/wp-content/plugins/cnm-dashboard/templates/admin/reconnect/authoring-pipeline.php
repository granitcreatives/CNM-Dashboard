<?php
/**
 * RECONNECT 7-Tab Authoring Studio Admin Template (State-of-the-Art 9.9/10 Upgrade)
 *
 * Variables passed from ReconnectAuthoringController:
 * - $tree: array of courses, sections, and lessons (real courses sorted first, with is_fixture_like flag)
 * - $taxonomy: array of subjects, topics, and subtopics
 * - $activeLesson: (optional) active lesson data
 * - $previewData: (optional) student preview payload
 * - $isPreview: (optional) bool
 * - $title: string
 */

$pluginRootFile = dirname(__DIR__, 3) . '/cnm-dashboard.php';
$version = function_exists('cnm_config') ? cnm_config('app.version', '1.1.0') : '1.1.0';
$themeCssVer = @filemtime(dirname(__DIR__, 3) . '/assets/css/refocus-theme.css') ?: $version;
$authCssVer  = @filemtime(dirname(__DIR__, 3) . '/assets/css/reconnect-authoring.css') ?: $version;
$themeCssUrl = plugins_url('assets/css/refocus-theme.css', $pluginRootFile);
$authCssUrl  = plugins_url('assets/css/reconnect-authoring.css', $pluginRootFile);

$currentLessonId = isset($_GET['lesson_id']) ? (int) $_GET['lesson_id'] : (isset($activeLesson['id']) ? (int) $activeLesson['id'] : 0);

// Prefer the first real (non-fixture) RECONNECT lesson when opening the studio without ?lesson_id=
if ($currentLessonId <= 0 && !empty($tree)) {
    foreach ($tree as $cCandidate) {
        if (!empty($cCandidate['is_fixture_like'])) {
            continue;
        }
        foreach (($cCandidate['sections'] ?? []) as $sCandidate) {
            if (!empty($sCandidate['lessons'][0]['id'])) {
                $currentLessonId = (int) $sCandidate['lessons'][0]['id'];
                break 2;
            }
        }
    }
    if ($currentLessonId <= 0) {
        foreach ($tree as $cCandidate) {
            foreach (($cCandidate['sections'] ?? []) as $sCandidate) {
                if (!empty($sCandidate['lessons'][0]['id'])) {
                    $currentLessonId = (int) $sCandidate['lessons'][0]['id'];
                    break 2;
                }
            }
        }
    }
}

$realCoursesCount = 0;
$fixtureCoursesCount = 0;
$activeLessonIsFixture = false;
$initialCourseTitle = 'RECONNECT Course';
$initialSectionTitle = 'Chapter';
$initialLessonTitle = 'Select a lesson';

foreach (($tree ?? []) as $cItem) {
    $isFix = !empty($cItem['is_fixture_like']);
    if ($isFix) {
        $fixtureCoursesCount++;
    } else {
        $realCoursesCount++;
    }
    foreach (($cItem['sections'] ?? []) as $sItem) {
        foreach (($sItem['lessons'] ?? []) as $lItem) {
            if ((int) ($lItem['id'] ?? 0) === $currentLessonId) {
                $activeLessonIsFixture = $isFix;
                $initialCourseTitle = (string) ($cItem['title'] ?? 'RECONNECT Course');
                $initialSectionTitle = (string) ($sItem['title'] ?? 'Chapter');
                $initialLessonTitle = (string) ($lItem['title'] ?? 'Lesson');
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo esc_html($title ?? 'RECONNECT — 7-Tab Authoring Studio'); ?></title>
    <link rel="stylesheet" href="<?php echo esc_url($themeCssUrl); ?>?ver=<?php echo esc_attr((string) $themeCssVer); ?>">
    <link rel="stylesheet" href="<?php echo esc_url($authCssUrl); ?>?ver=<?php echo esc_attr((string) $authCssVer); ?>">
    <script>
        window.wpApiSettings = window.wpApiSettings || {};
        window.wpApiSettings.root = '<?php echo esc_url_raw(rest_url()); ?>';
        window.wpApiSettings.nonce = '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>';
        window.currentLessonId = <?php echo (int) $currentLessonId; ?>;
    </script>
</head>
<body class="cnm-dashboard-theme cnm-refocus-theme">
    <div class="cnm-authoring-container">
        <!-- Studio Header with Admin Navigation Breadcrumbs -->
        <header class="cnm-authoring-header">
            <div class="cnm-authoring-header-left">
                <div class="cnm-auth-breadcrumb-row">
                    <a href="<?php echo esc_url(site_url('/admin')); ?>" class="cnm-auth-breadcrumb-link">
                        &larr; Admin Flight Deck
                    </a>
                    <span>/</span>
                    <a href="<?php echo esc_url(site_url('/admin/courses')); ?>" class="cnm-auth-breadcrumb-link" id="btnBackToCurriculumMatrix">
                        Curriculum Matrix (<?php echo (int) $realCoursesCount; ?> Real RECONNECT Courses)
                    </a>
                    <span>/</span>
                    <span style="color: #F2B84B; font-weight: 700;">7-Tab Authoring Studio</span>
                </div>
                <h1>
                    <span>RECONNECT Authoring Pipeline</span>
                    <span id="lessonStatusBadge" class="cnm-authoring-badge badge-draft">Draft</span>
                </h1>
                <p style="margin: 0; color: #94A3B8; font-size: 13px;">
                    Curriculum engineering: First-principles concept lessons, interactive PEE specs, formula conditions, and canonical practice linking.
                </p>
            </div>
            <div class="cnm-authoring-header-actions">
                <a href="<?php echo esc_url(site_url('/dashboard/courses')); ?>" class="cnm-btn-secondary" id="btnReturnToPlayer">
                    &larr; View Student OS
                </a>
                <button type="button" class="cnm-btn-secondary" id="btnTogglePreview">
                    Toggle Student Preview
                </button>
                <button type="button" class="cnm-btn-secondary" id="btnUnpublishLesson" style="display: none;">
                    Revert to Draft
                </button>
                <button type="button" class="cnm-btn-gold" id="btnPublishLesson">
                    Publish Lesson
                </button>
            </div>
        </header>

        <!-- Main Authoring Grid -->
        <div class="cnm-authoring-grid">
            <!-- Left Sidebar: Above-the-Fold 6-Gate Readiness Checklist + Bounded Real-Course Navigator -->
            <aside class="cnm-authoring-sidebar">
                <!-- 1. Validation Gates Checklist Card (Above the Fold & Interactive) -->
                <div class="cnm-auth-card" id="validationCard">
                    <div class="cnm-auth-card-title" style="margin-bottom: 6px;">
                        <span>Publishing Readiness Gates</span>
                        <span id="gatePassCountBadge" style="font-size: 12px; color: #F2B84B; font-weight: 700;">0/6</span>
                    </div>
                    <p style="margin: 0 0 10px 0; font-size: 11.5px; color: #94A3B8;">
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
                    <div id="validationErrorsList" style="margin-top: 14px; padding: 10px; background: rgba(239,68,68,0.1); border: 1px solid rgba(239,68,68,0.25); border-radius: 8px; color: #F87171; font-size: 12px; display: none;"></div>
                </div>

                <!-- 2. Lesson Hierarchy Card (Bounded Scroll, Real-Course Default, Live Search & Fixture Toggle) -->
                <div class="cnm-auth-card" id="curriculumCard">
                    <div class="cnm-auth-card-title">
                        <span>Course Curriculum</span>
                        <button type="button" class="cnm-btn-secondary" id="btnNewLessonModal" style="padding: 8px 14px; min-height: 44px; min-width: 44px; font-size: 12.5px;">
                            + New Lesson
                        </button>
                    </div>

                    <!-- Inline New Lesson Creator Panel -->
                    <div id="newLessonPanel" style="display: none; background: rgba(0,0,0,0.25); border: 1px solid rgba(255,255,255,0.1); border-radius: 8px; padding: 12px; margin-bottom: 14px;">
                        <h4 style="margin: 0 0 8px 0; font-size: 13px; color: #F2B84B;">Create New Lesson</h4>
                        <div class="cnm-auth-form-group" style="margin-bottom: 8px;">
                            <label class="cnm-auth-label" for="newLessonSectionSelect">Target Section *</label>
                            <select id="newLessonSectionSelect" class="cnm-auth-select" style="min-height: 44px; padding: 8px 10px; font-size: 12.5px;">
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
                        <div class="cnm-auth-form-group" style="margin-bottom: 10px;">
                            <label class="cnm-auth-label" for="newLessonTitleInput">Title *</label>
                            <input type="text" id="newLessonTitleInput" class="cnm-auth-input" placeholder="e.g. Parabolic Trajectory Geometry" style="min-height: 44px; padding: 8px 10px; font-size: 12.5px;">
                        </div>
                        <div style="display: flex; gap: 8px;">
                            <button type="button" class="cnm-btn-gold" id="btnSubmitNewLesson" style="padding: 6px 12px; min-height: 44px; font-size: 12px; flex: 1;">Create</button>
                            <button type="button" class="cnm-btn-secondary" id="btnCancelNewLesson" style="padding: 6px 12px; min-height: 44px; font-size: 12px;">Cancel</button>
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
                            <p style="color: #94A3B8; font-size: 13px;">No RECONNECT courses authored yet.</p>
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
                                        <div style="font-size: 11.5px; color: #64748B; padding: 4px 8px;">0 chapters authored</div>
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
                                                        <span class="cnm-authoring-badge <?php echo $l['status'] === 'published' ? 'badge-published' : 'badge-draft'; ?>" style="font-size: 10px; padding: 2px 6px;">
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

            <!-- Editor Main Area -->
            <main class="cnm-authoring-main">
                <!-- Active Lesson Context Bar -->
                <div class="cnm-auth-context-bar" id="activeLessonContextBanner">
                    <div class="cnm-auth-context-path">
                        <span class="cnm-auth-context-id" id="ctxLessonIdBadge">#<?php echo (int) $currentLessonId; ?></span>
                        <span id="ctxCourseTitle"><?php echo esc_html($initialCourseTitle); ?></span>
                        <span>&rsaquo;</span>
                        <span id="ctxSectionTitle"><?php echo esc_html($initialSectionTitle); ?></span>
                        <span>&rsaquo;</span>
                        <strong id="ctxLessonTitle"><?php echo esc_html($initialLessonTitle); ?></strong>
                    </div>
                    <div class="cnm-auth-context-right">
                        <span class="cnm-auth-gates-progress-pill" id="ctxGatesSummaryPill">Gates: 0/6 Ready</span>
                    </div>
                </div>

                <!-- Dirty Draft Recovery Banner -->
                <div id="dirtyDraftRecoveryBanner" class="cnm-auth-draft-recovery" style="display: none;">
                    <div class="cnm-auth-draft-recovery-text">
                        <strong>Unsaved Local Draft Recovered:</strong> You have uncommitted changes from this browser (<span id="draftSavedTimestamp">recently</span>).
                    </div>
                    <div class="cnm-auth-draft-recovery-actions">
                        <button type="button" class="cnm-btn-gold" id="btnRestoreDraft" style="padding: 8px 14px; font-size: 12.5px;">Restore Draft</button>
                        <button type="button" class="cnm-btn-secondary" id="btnDiscardDraft" style="padding: 8px 14px; font-size: 12.5px;">Discard</button>
                    </div>
                </div>

                <!-- 7-Tab Navigation with Live Per-Tab Status Badges & Roving Keyboard Support -->
                <nav class="cnm-auth-tabs" role="tablist" aria-label="Authoring Sections">
                    <button type="button" class="cnm-auth-tab-btn active" role="tab" aria-selected="true" data-tab="core">
                        <span>1. Core &amp; Taxonomy</span>
                        <span class="cnm-auth-tab-badge" id="tabBadge-core">G5&middot;G6</span>
                    </button>
                    <button type="button" class="cnm-auth-tab-btn" role="tab" aria-selected="false" data-tab="video">
                        <span>2. Video &amp; Captions</span>
                        <span class="cnm-auth-tab-badge" id="tabBadge-video">G1&middot;G2</span>
                    </button>
                    <button type="button" class="cnm-auth-tab-btn" role="tab" aria-selected="false" data-tab="visuals">
                        <span>3. Visuals &amp; Formulas</span>
                        <span class="cnm-auth-tab-badge" id="tabBadge-visuals">0</span>
                    </button>
                    <button type="button" class="cnm-auth-tab-btn" role="tab" aria-selected="false" data-tab="handbook">
                        <span>4. Concept Handbook</span>
                        <span class="cnm-auth-tab-badge" id="tabBadge-handbook">0</span>
                    </button>
                    <button type="button" class="cnm-auth-tab-btn" role="tab" aria-selected="false" data-tab="pee">
                        <span>5. Predict-Explore-Explain</span>
                        <span class="cnm-auth-tab-badge" id="tabBadge-pee">Opt</span>
                    </button>
                    <button type="button" class="cnm-auth-tab-btn" role="tab" aria-selected="false" data-tab="checkpoint">
                        <span>6. Concept Check</span>
                        <span class="cnm-auth-tab-badge" id="tabBadge-checkpoint">0 Q</span>
                    </button>
                    <button type="button" class="cnm-auth-tab-btn" role="tab" aria-selected="false" data-tab="preview">
                        <span>7. Live Preview</span>
                        <span class="cnm-auth-tab-badge is-ok" id="tabBadge-preview">Sim</span>
                    </button>
                </nav>

                <!-- Notification Bar -->
                <div id="authoringNotice" role="status" aria-live="polite" style="display: none; padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-size: 13px;"></div>

                <!-- Tab 1: Core Metadata & Taxonomy -->
                <section class="cnm-auth-tab-pane" id="tabPane-core">
                    <div class="cnm-auth-card">
                        <div class="cnm-auth-card-title">
                            <span>Step 1 of 7 &mdash; Lesson Metadata, Syllabus Subtopic (Gate 5) &amp; REINFORCE Link (Gate 6)</span>
                        </div>
                        <form id="formLessonCore">
                            <div class="cnm-auth-grid-2col">
                                <div class="cnm-auth-form-group">
                                    <label class="cnm-auth-label" for="inputLessonTitle">Lesson Title *</label>
                                    <input type="text" id="inputLessonTitle" class="cnm-auth-input" placeholder="e.g. Projectile Motion: Parabolic Trajectory Proof" required>
                                </div>
                                <div class="cnm-auth-form-group">
                                    <label class="cnm-auth-label" for="inputLessonSlug">URL Slug</label>
                                    <div style="display: flex; gap: 8px; align-items: center;">
                                        <input type="text" id="inputLessonSlug" class="cnm-auth-input" placeholder="e.g. projectile-motion-parabolic-trajectory" style="flex: 1 1 auto;">
                                        <button type="button" id="btnAutoGenerateSlug" class="cnm-auth-quick-chip" style="flex-shrink: 0; white-space: nowrap;">Auto-Slug</button>
                                    </div>
                                </div>
                            </div>
                            <div class="cnm-auth-form-group">
                                <label class="cnm-auth-label" for="inputLessonContent">Lesson Notes / Conceptual Overview</label>
                                <textarea id="inputLessonContent" class="cnm-auth-textarea" placeholder="Detailed conceptual introduction or summary shown below the video stage for students..."></textarea>
                            </div>

                            <div class="cnm-auth-grid-2col">
                                <div class="cnm-auth-form-group">
                                    <label class="cnm-auth-label" for="selectSubTopic">Gate 5: Syllabus Subtopic (sub_topic_id) *</label>
                                    <select id="selectSubTopic" class="cnm-auth-select">
                                        <option value="">-- Select Subtopic --</option>
                                        <?php if (!empty($taxonomy)): ?>
                                            <?php foreach ($taxonomy as $subj): ?>
                                                <optgroup label="<?php echo esc_attr($subj['name']); ?>">
                                                    <?php foreach ($subj['topics'] as $top): ?>
                                                        <?php foreach ($top['subtopics'] as $sub): ?>
                                                            <?php
                                                            $subOptText = $top['topic_name'] . ' > ' . $sub['sub_topic_name'];
                                                            if (!empty($sub['weightage_label'])) {
                                                                $subOptText .= ' (~' . $sub['weightage_label'] . (!empty($sub['yield_short']) ? ' · ' . $sub['yield_short'] : '') . ')';
                                                            }
                                                            ?>
                                                            <option value="<?php echo (int) $sub['sub_topic_id']; ?>">
                                                                <?php echo esc_html($subOptText); ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    <?php endforeach; ?>
                                                </optgroup>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </select>
                                    <div class="cnm-auth-help">Maps lesson to authoritative NEET/JEE syllabus index (required for Gate 5).</div>
                                </div>
                                <div class="cnm-auth-form-group">
                                    <label class="cnm-auth-label" for="selectLinkedPractice">Gate 6: Canonical Linked REINFORCE Practice Lesson *</label>
                                    <select id="selectLinkedPractice" class="cnm-auth-select">
                                        <option value="">-- None (Required for Publishing) --</option>
                                    </select>
                                    <div class="cnm-auth-help">Explicit 1-to-1 handoff into a published REINFORCE practice lesson (required for Gate 6).</div>
                                </div>
                            </div>

                            <!-- Student Engagement Options (Udemy-Style Chapter Controls) -->
                            <div class="cnm-auth-engagement-card" id="studentEngagementOptionsCard">
                                <div class="cnm-auth-engagement-header">
                                    <div>
                                        <h3 class="cnm-auth-engagement-title">Student Engagement Options (Udemy-Style Chapter Controls)</h3>
                                        <p class="cnm-auth-engagement-subtitle">Configure student timestamp bookmarks, Ask-a-Doubt Q&amp;A thread, and chapter sequence order (`1..N`).</p>
                                    </div>
                                    <span class="cnm-authoring-badge badge-published">Udemy Chapter Controls</span>
                                </div>
                                <div class="cnm-auth-engagement-grid">
                                    <label class="cnm-auth-toggle-row" for="inputAllowBookmarks">
                                        <span class="cnm-auth-toggle-copy">
                                            <strong class="cnm-auth-toggle-title">Allow Student Bookmarks &amp; Timestamp Notes on this Chapter</strong>
                                            <span class="cnm-auth-toggle-desc">Enables 1-click saved video moments, formula bookmarks, and personal study labels in the student player.</span>
                                        </span>
                                        <span class="cnm-auth-switch-wrap">
                                            <input type="checkbox" id="inputAllowBookmarks" class="cnm-auth-switch-input" checked>
                                            <span class="cnm-auth-switch-track" aria-hidden="true"></span>
                                        </span>
                                    </label>

                                    <label class="cnm-auth-toggle-row" for="inputAllowDoubts">
                                        <span class="cnm-auth-toggle-copy">
                                            <strong class="cnm-auth-toggle-title">Allow Student Ask-a-Doubt Q&amp;A Thread on this Chapter</strong>
                                            <span class="cnm-auth-toggle-desc">Enables timestamp-linked conceptual doubts, private drafts, and faculty reply threads on this chapter.</span>
                                        </span>
                                        <span class="cnm-auth-switch-wrap">
                                            <input type="checkbox" id="inputAllowDoubts" class="cnm-auth-switch-input" checked>
                                            <span class="cnm-auth-switch-track" aria-hidden="true"></span>
                                        </span>
                                    </label>

                                    <div class="cnm-auth-sequence-row">
                                        <div class="cnm-auth-toggle-copy">
                                            <label class="cnm-auth-label" for="inputChapterSequence" style="margin-bottom: 2px;">Chapter Sequence Order (1..N)</label>
                                            <span class="cnm-auth-toggle-desc">Controls the numbered chapter position (`01`..`N`) in the student course syllabus and Udemy curriculum rail.</span>
                                        </div>
                                        <input type="number" id="inputChapterSequence" class="cnm-auth-input cnm-auth-sequence-input" min="1" max="200" step="1" value="1">
                                    </div>
                                </div>
                            </div>

                            <div class="cnm-auth-step-footer">
                                <button type="submit" class="cnm-btn-gold" id="btnSaveCore">Save Lesson Details</button>
                                <div class="cnm-auth-step-nav-btns">
                                    <button type="button" class="cnm-btn-secondary cnm-auth-jump-tab-btn" data-jump-tab="video">Next: 2. Video &amp; Captions &rarr;</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </section>

                <!-- Tab 2: Video & Captions -->
                <section class="cnm-auth-tab-pane" id="tabPane-video" style="display: none;">
                    <div class="cnm-auth-card">
                        <div class="cnm-auth-card-title">
                            <span>Step 2 of 7 &mdash; Concept Video (Gate 1) &amp; Captions (Gate 2)</span>
                        </div>
                        <form id="formLessonMedia">
                            <div class="cnm-auth-form-group">
                                <label class="cnm-auth-label" for="inputVideoUrl">Gate 1A: Video Reference / Protected Stream URL *</label>
                                <input type="text" id="inputVideoUrl" class="cnm-auth-input" placeholder="e.g. sample_lecture.mp4 or https://cdn.example.com/videos/kinematics-01.mp4">
                                <div class="cnm-auth-quick-chips">
                                    <button type="button" class="cnm-auth-quick-chip" id="btnQuickFillSampleVideo">Use sample_lecture.mp4</button>
                                </div>
                                <div class="cnm-auth-help">Supports protected storage filenames (`sample_lecture.mp4`), MP4 URLs, or HLS streams.</div>
                            </div>

                            <div class="cnm-auth-form-group">
                                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                                    <label class="cnm-auth-label" for="inputDuration" style="margin-bottom: 0;">Gate 1B: Duration (Seconds) *</label>
                                    <span id="durationFormattedReadout" style="font-size: 12px; font-weight: 700; color: #F2B84B;">00:00</span>
                                </div>
                                <input type="number" id="inputDuration" class="cnm-auth-input" placeholder="e.g. 720 (12 minutes)" min="1">
                                <div class="cnm-auth-quick-chips">
                                    <button type="button" class="cnm-auth-quick-chip cnm-duration-preset" data-seconds="600">10 min (600s)</button>
                                    <button type="button" class="cnm-auth-quick-chip cnm-duration-preset" data-seconds="720">12 min (720s)</button>
                                    <button type="button" class="cnm-auth-quick-chip cnm-duration-preset" data-seconds="1080">18 min (1080s)</button>
                                </div>
                            </div>

                            <div class="cnm-auth-form-group">
                                <label class="cnm-auth-label" for="inputCaptionsUrl">Gate 2: Captions File URL (.vtt / .srt) *</label>
                                <input type="text" id="inputCaptionsUrl" class="cnm-auth-input" placeholder="e.g. sample_captions.vtt or https://cdn.example.com/captions/kinematics-01.vtt">
                                <div class="cnm-auth-quick-chips">
                                    <button type="button" class="cnm-auth-quick-chip" id="btnQuickFillSampleCaptions">Use sample_captions.vtt</button>
                                </div>
                                <div class="cnm-auth-help">Required for learning accessibility and Gate 2 readiness.</div>
                            </div>

                            <div class="cnm-auth-step-footer">
                                <button type="submit" class="cnm-btn-gold" id="btnSaveMedia">Save Video Settings</button>
                                <div class="cnm-auth-step-nav-btns">
                                    <button type="button" class="cnm-btn-secondary cnm-auth-jump-tab-btn" data-jump-tab="core">&larr; 1. Core &amp; Taxonomy</button>
                                    <button type="button" class="cnm-btn-secondary cnm-auth-jump-tab-btn" data-jump-tab="visuals">Next: 3. Visuals &amp; Formulas &rarr;</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </section>

                <!-- Tab 3: Concept Visuals & Formula Cards -->
                <section class="cnm-auth-tab-pane" id="tabPane-visuals" style="display: none;">
                    <!-- Concept Visuals -->
                    <div class="cnm-auth-card">
                        <div class="cnm-auth-card-title">
                            <span>Step 3A of 7 &mdash; Concept Visuals &amp; Diagrams (Gate 3 Option A)</span>
                            <button type="button" class="cnm-btn-secondary" id="btnAddVisualBtn" style="padding: 8px 14px; min-height: 44px; min-width: 44px; font-size: 12.5px;">
                                + Add Visual
                            </button>
                        </div>
                        <div id="visualsListContainer">
                            <p style="color: #94A3B8; font-size: 13px;">No concept visuals attached yet.</p>
                        </div>
                        <button type="button" class="cnm-btn-gold" id="btnSaveVisuals" style="margin-top: 10px;">Save Visuals</button>
                    </div>

                    <!-- Formula Cards (with Conditions) -->
                    <div class="cnm-auth-card">
                        <div class="cnm-auth-card-title">
                            <span>Step 3B of 7 &mdash; Formula Cards with Validity Conditions (Gate 3 Option B)</span>
                            <button type="button" class="cnm-btn-secondary" id="btnAddFormulaBtn" style="padding: 8px 14px; min-height: 44px; min-width: 44px; font-size: 12.5px;">
                                + Add Formula
                            </button>
                        </div>
                        <p style="color: #94A3B8; font-size: 12.5px; margin-top: -8px;">
                            NEET/JEE trap prevention: Every formula card must specify non-empty validity conditions and when NOT to use it.
                        </p>
                        <div id="formulasListContainer">
                            <p style="color: #94A3B8; font-size: 13px;">No formula cards defined yet.</p>
                        </div>
                        <div class="cnm-auth-step-footer">
                            <button type="button" class="cnm-btn-gold" id="btnSaveFormulas">Save Formula Cards</button>
                            <div class="cnm-auth-step-nav-btns">
                                <button type="button" class="cnm-btn-secondary cnm-auth-jump-tab-btn" data-jump-tab="video">&larr; 2. Video &amp; Captions</button>
                                <button type="button" class="cnm-btn-secondary cnm-auth-jump-tab-btn" data-jump-tab="handbook">Next: 4. Concept Handbook &rarr;</button>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Tab 4: Concept Handbook -->
                <section class="cnm-auth-tab-pane" id="tabPane-handbook" style="display: none;">
                    <div class="cnm-auth-card">
                        <div class="cnm-auth-card-title">
                            <span>Step 4 of 7 &mdash; Concept Handbook &amp; Revision Notes</span>
                            <button type="button" class="cnm-btn-secondary" id="btnAddHandbookSecBtn" style="padding: 8px 14px; min-height: 44px; min-width: 44px; font-size: 12.5px;">
                                + Add Section
                            </button>
                        </div>
                        <div class="cnm-auth-form-group">
                            <label class="cnm-auth-label" for="inputHandbookTitle">Handbook Title</label>
                            <input type="text" id="inputHandbookTitle" class="cnm-auth-input" placeholder="e.g. Kinematics Concept Handbook">
                        </div>
                        <div id="handbookSectionsContainer">
                            <p style="color: #94A3B8; font-size: 13px;">No handbook sections authored yet.</p>
                        </div>
                        <div class="cnm-auth-step-footer">
                            <button type="button" class="cnm-btn-gold" id="btnSaveHandbook">Save Handbook Sections</button>
                            <div class="cnm-auth-step-nav-btns">
                                <button type="button" class="cnm-btn-secondary cnm-auth-jump-tab-btn" data-jump-tab="visuals">&larr; 3. Visuals &amp; Formulas</button>
                                <button type="button" class="cnm-btn-secondary cnm-auth-jump-tab-btn" data-jump-tab="pee">Next: 5. Predict-Explore-Explain &rarr;</button>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Tab 5: Predict-Explore-Explain (PEE) -->
                <section class="cnm-auth-tab-pane" id="tabPane-pee" style="display: none;">
                    <div class="cnm-auth-card">
                        <div class="cnm-auth-card-title">
                            <span>Step 5 of 7 &mdash; Predict-Explore-Explain (PEE) Mental Model</span>
                            <button type="button" class="cnm-btn-secondary" id="btnFillPeeStarter" style="padding: 8px 14px; min-height: 44px; font-size: 12.5px;">
                                + Fill Starter Template
                            </button>
                        </div>
                        <p style="color: #94A3B8; font-size: 12.5px; margin-top: -8px;">
                            Engage active mental modeling: ask the student to predict physical behavior before revealing the derivation.
                        </p>
                        <form id="formPeeSpec">
                            <div class="cnm-auth-form-group">
                                <label class="cnm-auth-label" for="inputPeePrompt">1. Prediction Prompt</label>
                                <textarea id="inputPeePrompt" class="cnm-auth-textarea" placeholder="e.g. If launch angle increases from 30° to 60° at identical initial speed, what happens to the flight time and horizontal range?"></textarea>
                            </div>
                            <div class="cnm-auth-form-group">
                                <label class="cnm-auth-label" for="inputPeeExpected">2. Expected Observations (Explore)</label>
                                <textarea id="inputPeeExpected" class="cnm-auth-textarea" placeholder="e.g. Flight time increases by factor of √3; maximum height triples; horizontal range remains identical."></textarea>
                            </div>
                            <div class="cnm-auth-form-group">
                                <label class="cnm-auth-label" for="inputPeeExplanation">3. First-Principles Explanation (Explain)</label>
                                <textarea id="inputPeeExplanation" class="cnm-auth-textarea" placeholder="e.g. Because vertical component vy = v*sin(θ) determines time of flight T = 2vy/g, while sin(2*30°) = sin(2*60°)..."></textarea>
                            </div>
                            <div class="cnm-auth-step-footer">
                                <button type="submit" class="cnm-btn-gold" id="btnSavePee">Save PEE Specification</button>
                                <div class="cnm-auth-step-nav-btns">
                                    <button type="button" class="cnm-btn-secondary cnm-auth-jump-tab-btn" data-jump-tab="handbook">&larr; 4. Concept Handbook</button>
                                    <button type="button" class="cnm-btn-secondary cnm-auth-jump-tab-btn" data-jump-tab="checkpoint">Next: 6. Concept Check &rarr;</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </section>

                <!-- Tab 6: Concept Check (Checkpoint) -->
                <section class="cnm-auth-tab-pane" id="tabPane-checkpoint" style="display: none;">
                    <div class="cnm-auth-card">
                        <div class="cnm-auth-card-title">
                            <span>Step 6 of 7 &mdash; Concept Check Questions (Gate 4: Minimum 1 MCQ)</span>
                            <button type="button" class="cnm-btn-secondary" id="btnAddQuestionBtn" style="padding: 8px 14px; min-height: 44px; min-width: 44px; font-size: 12.5px;">
                                + Add Question
                            </button>
                        </div>
                        <p style="color: #94A3B8; font-size: 12.5px; margin-top: -8px;">
                            Edit the question prompt, answer choices (`c1`&ndash;`c3`/`c4`), correct choice, and first-principles explanation.
                        </p>
                        <div id="checkpointQuestionsContainer">
                            <p style="color: #94A3B8; font-size: 13px;">No concept check questions authored yet.</p>
                        </div>
                        <div class="cnm-auth-step-footer">
                            <button type="button" class="cnm-btn-gold" id="btnSaveCheckpoint">Save Concept Check</button>
                            <div class="cnm-auth-step-nav-btns">
                                <button type="button" class="cnm-btn-secondary cnm-auth-jump-tab-btn" data-jump-tab="pee">&larr; 5. Predict-Explore-Explain</button>
                                <button type="button" class="cnm-btn-secondary cnm-auth-jump-tab-btn" data-jump-tab="preview">Next: 7. Live Preview &amp; Publish &rarr;</button>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Tab 7: Live Student Preview Simulator -->
                <section class="cnm-auth-tab-pane" id="tabPane-preview" style="display: none;">
                    <div class="cnm-auth-card">
                        <div class="cnm-auth-card-title">
                            <span>Step 7 of 7 &mdash; Student Experience Simulator</span>
                            <div>
                                <label for="selectPreviewMode" style="font-size: 12.5px; color: #CBD5E1; margin-right: 8px;">View Mode:</label>
                                <select id="selectPreviewMode" class="cnm-auth-select" style="display: inline-block; width: auto; min-height: 44px; padding: 6px 14px;">
                                    <option value="entitled">Entitled Student (Full Access)</option>
                                    <option value="unentitled">Unentitled Student (Locked CTA)</option>
                                </select>
                            </div>
                        </div>

                        <div id="previewSimulatorContainer" class="cnm-preview-frame">
                            <div style="text-align: center; color: #94A3B8; padding: 40px;">
                                Loading live simulation...
                            </div>
                        </div>

                        <div class="cnm-auth-step-footer">
                            <button type="button" class="cnm-btn-secondary cnm-auth-jump-tab-btn" data-jump-tab="checkpoint">&larr; Back to 6. Concept Check</button>
                            <button type="button" class="cnm-btn-gold" id="btnPublishFromPreview">Publish Lesson Now</button>
                        </div>
                    </div>
                </section>
            </main>
        </div>
    </div>

    <!-- Client-Side Pipeline Logic with XSS Safety & Dirty-Draft LocalStorage Recovery -->
    <script>
    (function() {
        const root = window.wpApiSettings.root + 'cnm-dashboard/v1/admin/reconnect-authoring';
        const headers = {
            'Content-Type': 'application/json',
            'X-WP-Nonce': window.wpApiSettings.nonce
        };

        // DOM XSS Safety Helper
        function escHtml(str) {
            if (str === null || str === undefined) return '';
            const div = document.createElement('div');
            div.textContent = String(str);
            return div.innerHTML;
        }

        // Format duration seconds as mm:ss
        function formatDuration(sec) {
            const s = Math.max(0, parseInt(sec, 10) || 0);
            const m = Math.floor(s / 60);
            const rem = s % 60;
            return String(m).padStart(2, '0') + ':' + String(rem).padStart(2, '0');
        }

        function updateDurationReadout() {
            const el = document.getElementById('inputDuration');
            const out = document.getElementById('durationFormattedReadout');
            if (el && out) {
                out.textContent = formatDuration(el.value);
            }
        }

        // Pending action identity: stays stable per dirty draft until server acknowledgment
        let currentDraftActionId = 'act_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9);
        function rotateActionId() {
            currentDraftActionId = 'act_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9);
        }

        let currentLessonData = null;
        let formulaCardsList = [];
        let visualsList = [];
        let handbookSectionsList = [];
        let checkpointQuestionsList = [];
        let activeTabBeforePreview = 'core';

        // Tab Switching + Roving Arrow Key Support
        const tabBtns = Array.prototype.slice.call(document.querySelectorAll('.cnm-auth-tab-btn'));
        tabBtns.forEach((btn, idx) => {
            btn.addEventListener('click', function() {
                const targetTab = this.dataset.tab;
                if (targetTab !== 'preview') {
                    activeTabBeforePreview = targetTab;
                }
                switchTab(targetTab);
            });
            btn.addEventListener('keydown', function(e) {
                let nextIdx = -1;
                if (e.key === 'ArrowRight') nextIdx = (idx + 1) % tabBtns.length;
                else if (e.key === 'ArrowLeft') nextIdx = (idx - 1 + tabBtns.length) % tabBtns.length;
                else if (e.key === 'Home') nextIdx = 0;
                else if (e.key === 'End') nextIdx = tabBtns.length - 1;
                if (nextIdx !== -1) {
                    e.preventDefault();
                    const nextBtn = tabBtns[nextIdx];
                    nextBtn.focus();
                    nextBtn.click();
                }
            });
        });

        function switchTab(tabName, focusFieldId) {
            document.querySelectorAll('.cnm-auth-tab-btn').forEach(b => {
                const isMatch = b.dataset.tab === tabName;
                b.classList.toggle('active', isMatch);
                b.setAttribute('aria-selected', isMatch ? 'true' : 'false');
            });
            document.querySelectorAll('.cnm-auth-tab-pane').forEach(p => p.style.display = 'none');
            const targetPane = document.getElementById('tabPane-' + tabName);
            if (targetPane) targetPane.style.display = 'block';

            if (tabName === 'preview') {
                renderLivePreview();
            }
            if (focusFieldId) {
                setTimeout(() => {
                    const f = document.getElementById(focusFieldId);
                    if (f && typeof f.focus === 'function') f.focus();
                }, 60);
            }
        }

        // Step footer next/prev buttons
        document.querySelectorAll('.cnm-auth-jump-tab-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                const target = this.getAttribute('data-jump-tab');
                if (target) switchTab(target);
            });
        });

        // Interactive 6-Gate Checklist clicks jump to target tab & focus control
        document.querySelectorAll('#validationGatesContainer .cnm-auth-gate-item[data-target-tab]').forEach(gateEl => {
            const triggerJump = () => {
                const tab = gateEl.getAttribute('data-target-tab');
                const focusId = gateEl.getAttribute('data-focus-id');
                if (tab) switchTab(tab, focusId);
            };
            gateEl.addEventListener('click', triggerJump);
            gateEl.addEventListener('keydown', function(e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    triggerJump();
                }
            });
        });

        // Wire #btnTogglePreview
        const btnTogglePreview = document.getElementById('btnTogglePreview');
        if (btnTogglePreview) {
            btnTogglePreview.addEventListener('click', function() {
                const isPreviewActive = document.querySelector('.cnm-auth-tab-btn[data-tab="preview"]').classList.contains('active');
                if (isPreviewActive) {
                    switchTab(activeTabBeforePreview || 'core');
                } else {
                    switchTab('preview');
                }
            });
        }

        // Notice Helper
        function showNotice(text, isError = false) {
            const bar = document.getElementById('authoringNotice');
            bar.textContent = text;
            bar.style.display = 'block';
            bar.style.background = isError ? 'rgba(239, 68, 68, 0.2)' : 'rgba(34, 197, 94, 0.2)';
            bar.style.color = isError ? '#F87171' : '#4ADE80';
            bar.style.border = isError ? '1px solid rgba(239, 68, 68, 0.4)' : '1px solid rgba(34, 197, 94, 0.4)';
            setTimeout(() => { bar.style.display = 'none'; }, 4500);
        }

        // Quick-Fill Helpers (Auto-Slug, Sample Video/Captions, Duration Chips, Starter PEE)
        const btnAutoSlug = document.getElementById('btnAutoGenerateSlug');
        if (btnAutoSlug) {
            btnAutoSlug.addEventListener('click', function() {
                const t = (document.getElementById('inputLessonTitle').value || '').trim();
                if (!t) return;
                const slug = t.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
                const sInput = document.getElementById('inputLessonSlug');
                sInput.value = slug;
                sInput.dispatchEvent(new Event('input', { bubbles: true }));
            });
        }

        const btnQuickVideo = document.getElementById('btnQuickFillSampleVideo');
        if (btnQuickVideo) {
            btnQuickVideo.addEventListener('click', function() {
                const v = document.getElementById('inputVideoUrl');
                v.value = 'sample_lecture.mp4';
                v.dispatchEvent(new Event('input', { bubbles: true }));
                const d = document.getElementById('inputDuration');
                if (!d.value || parseInt(d.value, 10) <= 0) {
                    d.value = '720';
                    d.dispatchEvent(new Event('input', { bubbles: true }));
                }
            });
        }

        const btnQuickCaptions = document.getElementById('btnQuickFillSampleCaptions');
        if (btnQuickCaptions) {
            btnQuickCaptions.addEventListener('click', function() {
                const c = document.getElementById('inputCaptionsUrl');
                c.value = 'sample_captions.vtt';
                c.dispatchEvent(new Event('input', { bubbles: true }));
            });
        }

        document.querySelectorAll('.cnm-duration-preset').forEach(chip => {
            chip.addEventListener('click', function() {
                const d = document.getElementById('inputDuration');
                d.value = this.getAttribute('data-seconds') || '720';
                d.dispatchEvent(new Event('input', { bubbles: true }));
            });
        });

        const durInput = document.getElementById('inputDuration');
        if (durInput) {
            durInput.addEventListener('input', updateDurationReadout);
        }

        const btnFillPeeStarter = document.getElementById('btnFillPeeStarter');
        if (btnFillPeeStarter) {
            btnFillPeeStarter.addEventListener('click', function() {
                const p1 = document.getElementById('inputPeePrompt');
                const p2 = document.getElementById('inputPeeExpected');
                const p3 = document.getElementById('inputPeeExplanation');
                if (p1 && !p1.value.trim()) p1.value = 'If the applied net torque doubles while rotational inertia I remains constant, how does angular acceleration alpha change?';
                if (p2 && !p2.value.trim()) p2.value = 'Angular acceleration alpha doubles linearly in the direction of the net torque vector.';
                if (p3 && !p3.value.trim()) p3.value = 'By Newtons rotational second law tau_net = I * alpha, for a rigid body with fixed mass distribution I, alpha is directly proportional to tau_net.';
                saveDirtyDraft();
                updateTabBadges();
                showNotice('Starter PEE template populated. Click Save PEE Specification to persist.');
            });
        }

        // Tree Search & Show Test Fixtures Filter
        const treeSearchInput = document.getElementById('treeSearchInput');
        const toggleShowTreeFixtures = document.getElementById('toggleShowTreeFixtures');

        function applyTreeFilters() {
            const q = (treeSearchInput ? treeSearchInput.value : '').trim().toLowerCase();
            const showFixtures = toggleShowTreeFixtures ? toggleShowTreeFixtures.checked : false;
            let visibleCourses = 0;

            document.querySelectorAll('#curriculumTreeContainer .cnm-auth-tree-course').forEach(courseEl => {
                const isFix = courseEl.getAttribute('data-is-fixture') === '1';
                const hasActiveLesson = !!courseEl.querySelector(`.cnm-auth-tree-lesson-item[data-lesson-id="${window.currentLessonId}"]`);

                if (isFix && !showFixtures && !hasActiveLesson && q === '') {
                    courseEl.classList.add('is-hidden-fixture');
                    return;
                }
                courseEl.classList.remove('is-hidden-fixture');

                if (q === '') {
                    courseEl.classList.remove('is-search-hidden');
                    courseEl.querySelectorAll('.cnm-auth-tree-section, .cnm-auth-tree-lesson-item').forEach(el => el.classList.remove('is-search-hidden'));
                    visibleCourses++;
                    return;
                }

                const courseTitle = (courseEl.querySelector('.cnm-auth-tree-course-title')?.textContent || '').toLowerCase();
                let courseMatches = courseTitle.includes(q);

                courseEl.querySelectorAll('.cnm-auth-tree-section').forEach(secEl => {
                    const secTitle = (secEl.querySelector('.cnm-auth-tree-section-title')?.textContent || '').toLowerCase();
                    let secMatches = courseMatches || secTitle.includes(q);
                    let anyLessonMatches = false;

                    secEl.querySelectorAll('.cnm-auth-tree-lesson-item').forEach(lesEl => {
                        const lesText = (lesEl.textContent || '').toLowerCase();
                        const lesId = lesEl.getAttribute('data-lesson-id') || '';
                        const match = secMatches || lesText.includes(q) || ('#' + lesId) === q || lesId === q;
                        lesEl.classList.toggle('is-search-hidden', !match);
                        if (match) anyLessonMatches = true;
                    });

                    secEl.classList.toggle('is-search-hidden', !secMatches && !anyLessonMatches);
                    if (secMatches || anyLessonMatches) courseMatches = true;
                });

                courseEl.classList.toggle('is-search-hidden', !courseMatches);
                if (courseMatches) visibleCourses++;
            });

            // Sync New Lesson section dropdown optgroups with fixture toggle
            const secSelect = document.getElementById('newLessonSectionSelect');
            if (secSelect) {
                secSelect.querySelectorAll('optgroup').forEach(og => {
                    const isFixOg = og.getAttribute('data-is-fixture') === '1';
                    og.disabled = (isFixOg && !showFixtures);
                    og.style.display = (isFixOg && !showFixtures) ? 'none' : '';
                });
            }

            const summaryEl = document.getElementById('treeVisibleSummary');
            if (summaryEl) {
                summaryEl.textContent = visibleCourses + (showFixtures || q !== '' ? ' matching courses' : ' real courses');
            }
        }

        if (treeSearchInput) {
            treeSearchInput.addEventListener('input', applyTreeFilters);
        }
        if (toggleShowTreeFixtures) {
            toggleShowTreeFixtures.addEventListener('change', applyTreeFilters);
        }
        applyTreeFilters();

        // Update Per-Tab Badges
        function updateTabBadges() {
            const hasSub = !!(document.getElementById('selectSubTopic') && document.getElementById('selectSubTopic').value);
            const hasPrac = !!(document.getElementById('selectLinkedPractice') && document.getElementById('selectLinkedPractice').value);
            const bCore = document.getElementById('tabBadge-core');
            if (bCore) {
                const cCount = (hasSub ? 1 : 0) + (hasPrac ? 1 : 0);
                bCore.textContent = cCount + '/2';
                bCore.className = 'cnm-auth-tab-badge ' + (cCount === 2 ? 'is-ok' : 'is-warn');
            }

            const hasVid = !!(document.getElementById('inputVideoUrl') && document.getElementById('inputVideoUrl').value.trim()) && (parseInt(document.getElementById('inputDuration')?.value, 10) > 0);
            const hasCap = !!(document.getElementById('inputCaptionsUrl') && document.getElementById('inputCaptionsUrl').value.trim());
            const bVid = document.getElementById('tabBadge-video');
            if (bVid) {
                const vCount = (hasVid ? 1 : 0) + (hasCap ? 1 : 0);
                bVid.textContent = vCount + '/2';
                bVid.className = 'cnm-auth-tab-badge ' + (vCount === 2 ? 'is-ok' : 'is-warn');
            }

            const bVis = document.getElementById('tabBadge-visuals');
            if (bVis) {
                const vfTotal = visualsList.length + formulaCardsList.length;
                bVis.textContent = String(vfTotal);
                bVis.className = 'cnm-auth-tab-badge ' + (vfTotal > 0 ? 'is-ok' : 'is-warn');
            }

            const bHb = document.getElementById('tabBadge-handbook');
            if (bHb) {
                bHb.textContent = String(handbookSectionsList.length);
                bHb.className = 'cnm-auth-tab-badge ' + (handbookSectionsList.length > 0 ? 'is-ok' : '');
            }

            const bPee = document.getElementById('tabBadge-pee');
            if (bPee) {
                const hasPee = !!(document.getElementById('inputPeePrompt') && document.getElementById('inputPeePrompt').value.trim());
                bPee.textContent = hasPee ? 'Set' : 'Opt';
                bPee.className = 'cnm-auth-tab-badge ' + (hasPee ? 'is-ok' : '');
            }

            const bChk = document.getElementById('tabBadge-checkpoint');
            if (bChk) {
                bChk.textContent = checkpointQuestionsList.length + ' Q';
                bChk.className = 'cnm-auth-tab-badge ' + (checkpointQuestionsList.length > 0 ? 'is-ok' : 'is-warn');
            }
        }

        // LocalStorage Dirty Draft Recovery
        function getStorageKey() {
            return 'cnm_reconnect_draft_' + window.currentLessonId;
        }

        function saveDirtyDraft() {
            if (!window.currentLessonId) return;
            rotateActionId();
            updateTabBadges();
            try {
                const draft = {
                    lessonId: window.currentLessonId,
                    savedAt: new Date().toLocaleTimeString(),
                    timestamp: Date.now(),
                    pendingActionId: currentDraftActionId,
                    title: document.getElementById('inputLessonTitle') ? document.getElementById('inputLessonTitle').value : '',
                    slug: document.getElementById('inputLessonSlug') ? document.getElementById('inputLessonSlug').value : '',
                    content: document.getElementById('inputLessonContent') ? document.getElementById('inputLessonContent').value : '',
                    sub_topic_id: document.getElementById('selectSubTopic') ? document.getElementById('selectSubTopic').value : '',
                    linked_practice_lesson_id: document.getElementById('selectLinkedPractice') ? document.getElementById('selectLinkedPractice').value : '',
                    video_url: document.getElementById('inputVideoUrl') ? document.getElementById('inputVideoUrl').value : '',
                    duration: document.getElementById('inputDuration') ? document.getElementById('inputDuration').value : '',
                    captions_url: document.getElementById('inputCaptionsUrl') ? document.getElementById('inputCaptionsUrl').value : '',
                    pee_prompt: document.getElementById('inputPeePrompt') ? document.getElementById('inputPeePrompt').value : '',
                    pee_expected: document.getElementById('inputPeeExpected') ? document.getElementById('inputPeeExpected').value : '',
                    pee_explanation: document.getElementById('inputPeeExplanation') ? document.getElementById('inputPeeExplanation').value : '',
                    formula_cards: formulaCardsList,
                    visuals: visualsList,
                    handbook_title: document.getElementById('inputHandbookTitle') ? document.getElementById('inputHandbookTitle').value : '',
                    handbook_sections: handbookSectionsList,
                    checkpoint_questions: checkpointQuestionsList,
                    allow_bookmarks: document.getElementById('inputAllowBookmarks') ? !!document.getElementById('inputAllowBookmarks').checked : true,
                    allow_doubts: document.getElementById('inputAllowDoubts') ? !!document.getElementById('inputAllowDoubts').checked : true,
                    chapter_sequence: document.getElementById('inputChapterSequence') ? (parseInt(document.getElementById('inputChapterSequence').value, 10) || 1) : 1,
                };
                localStorage.setItem(getStorageKey(), JSON.stringify(draft));
            } catch (e) {}
        }

        function clearDirtyDraft() {
            if (!window.currentLessonId) return;
            try {
                localStorage.removeItem(getStorageKey());
                rotateActionId();
                const banner = document.getElementById('dirtyDraftRecoveryBanner');
                if (banner) banner.style.display = 'none';
            } catch (e) {}
        }

        function checkDirtyDraftRecovery() {
            if (!window.currentLessonId) return;
            try {
                const raw = localStorage.getItem(getStorageKey());
                if (!raw) return;
                const draft = JSON.parse(raw);
                if (draft && draft.lessonId === window.currentLessonId) {
                    const banner = document.getElementById('dirtyDraftRecoveryBanner');
                    const ts = document.getElementById('draftSavedTimestamp');
                    if (banner && ts) {
                        ts.textContent = draft.savedAt || 'earlier';
                        banner.style.display = 'flex';
                    }
                    if (draft.pendingActionId) {
                        currentDraftActionId = draft.pendingActionId;
                    }
                }
            } catch (e) {}
        }

        // Attach auto-save to form inputs
        ['inputLessonTitle', 'inputLessonSlug', 'inputLessonContent', 'selectSubTopic', 'selectLinkedPractice',
         'inputAllowBookmarks', 'inputAllowDoubts', 'inputChapterSequence',
         'inputVideoUrl', 'inputDuration', 'inputCaptionsUrl', 'inputHandbookTitle',
         'inputPeePrompt', 'inputPeeExpected', 'inputPeeExplanation'].forEach(id => {
            const el = document.getElementById(id);
            if (el) {
                el.addEventListener('input', saveDirtyDraft);
                el.addEventListener('change', saveDirtyDraft);
            }
        });

        // Restore Draft Button
        document.getElementById('btnRestoreDraft').addEventListener('click', function() {
            try {
                const raw = localStorage.getItem(getStorageKey());
                if (!raw) return;
                const d = JSON.parse(raw);
                if (d.title !== undefined) document.getElementById('inputLessonTitle').value = d.title;
                if (d.slug !== undefined) document.getElementById('inputLessonSlug').value = d.slug;
                if (d.content !== undefined) document.getElementById('inputLessonContent').value = d.content;
                if (d.sub_topic_id !== undefined) document.getElementById('selectSubTopic').value = d.sub_topic_id;
                if (d.linked_practice_lesson_id !== undefined) document.getElementById('selectLinkedPractice').value = d.linked_practice_lesson_id;
                if (d.allow_bookmarks !== undefined && document.getElementById('inputAllowBookmarks')) {
                    document.getElementById('inputAllowBookmarks').checked = !!d.allow_bookmarks;
                }
                if (d.allow_doubts !== undefined && document.getElementById('inputAllowDoubts')) {
                    document.getElementById('inputAllowDoubts').checked = !!d.allow_doubts;
                }
                if (d.chapter_sequence !== undefined && document.getElementById('inputChapterSequence')) {
                    document.getElementById('inputChapterSequence').value = d.chapter_sequence;
                }
                if (d.video_url !== undefined) document.getElementById('inputVideoUrl').value = d.video_url;
                if (d.duration !== undefined) document.getElementById('inputDuration').value = d.duration;
                if (d.captions_url !== undefined) document.getElementById('inputCaptionsUrl').value = d.captions_url;
                if (d.pee_prompt !== undefined) document.getElementById('inputPeePrompt').value = d.pee_prompt;
                if (d.pee_expected !== undefined) document.getElementById('inputPeeExpected').value = d.pee_expected;
                if (d.pee_explanation !== undefined) document.getElementById('inputPeeExplanation').value = d.pee_explanation;
                if (d.handbook_title !== undefined && document.getElementById('inputHandbookTitle')) document.getElementById('inputHandbookTitle').value = d.handbook_title;

                if (Array.isArray(d.formula_cards)) {
                    formulaCardsList = d.formula_cards;
                    renderFormulaCards();
                }
                if (Array.isArray(d.visuals)) {
                    visualsList = d.visuals;
                    renderVisualsList();
                }
                if (Array.isArray(d.handbook_sections)) {
                    handbookSectionsList = d.handbook_sections;
                    renderHandbookSections();
                }
                if (Array.isArray(d.checkpoint_questions)) {
                    checkpointQuestionsList = d.checkpoint_questions;
                    renderCheckpointQuestions();
                }
                updateDurationReadout();
                updateTabBadges();
                document.getElementById('dirtyDraftRecoveryBanner').style.display = 'none';
                showNotice('Local draft restored into form controls.');
            } catch (e) {
                showNotice('Failed to restore local draft', true);
            }
        });

        // Discard Draft Button
        document.getElementById('btnDiscardDraft').addEventListener('click', function() {
            clearDirtyDraft();
            if (currentLessonData) {
                populateLessonFields(currentLessonData);
            }
            showNotice('Local draft discarded.');
        });

        // Wire #btnNewLessonModal & Inline Creator
        const btnNewLessonModal = document.getElementById('btnNewLessonModal');
        const newLessonPanel = document.getElementById('newLessonPanel');
        const btnCancelNewLesson = document.getElementById('btnCancelNewLesson');
        const btnSubmitNewLesson = document.getElementById('btnSubmitNewLesson');

        if (btnNewLessonModal && newLessonPanel) {
            btnNewLessonModal.addEventListener('click', function() {
                newLessonPanel.style.display = newLessonPanel.style.display === 'none' ? 'block' : 'none';
            });
        }
        if (btnCancelNewLesson && newLessonPanel) {
            btnCancelNewLesson.addEventListener('click', function() {
                newLessonPanel.style.display = 'none';
            });
        }
        if (btnSubmitNewLesson) {
            btnSubmitNewLesson.addEventListener('click', async function() {
                const sectionId = document.getElementById('newLessonSectionSelect').value;
                const title = document.getElementById('newLessonTitleInput').value.trim();
                if (!sectionId || !title) {
                    showNotice('Section and title are required.', true);
                    return;
                }
                try {
                    const actionId = currentDraftActionId;
                    const res = await fetch(`${root}/lessons`, {
                        method: 'POST',
                        headers: Object.assign({}, headers, { 'X-Action-ID': actionId }),
                        body: JSON.stringify({ action_id: actionId, section_id: parseInt(sectionId, 10), title: title })
                    });
                    const data = await res.json();
                    if (data.success && data.lesson_id) {
                        newLessonPanel.style.display = 'none';
                        document.getElementById('newLessonTitleInput').value = '';
                        rotateActionId();
                        showNotice('Lesson created! Loading...');
                        window.location.hash = '#lesson-' + data.lesson_id;
                        window.currentLessonId = data.lesson_id;
                        await reloadTree();
                        loadLesson(data.lesson_id);
                    } else {
                        showNotice(data.error || 'Failed to create lesson', true);
                    }
                } catch (e) {
                    showNotice('Network error creating lesson', true);
                }
            });
        }

        // Tree navigation click wiring & 1-click "Upload to Chapter" slot resolver
        function attachTreeListeners() {
            document.querySelectorAll('.cnm-auth-tree-lesson-item').forEach(link => {
                link.addEventListener('click', function(e) {
                    e.preventDefault();
                    const lessonId = parseInt(this.dataset.lessonId, 10);
                    if (lessonId > 0 && lessonId !== window.currentLessonId) {
                        document.querySelectorAll('.cnm-auth-tree-lesson-item').forEach(el => el.classList.remove('active'));
                        this.classList.add('active');
                        window.currentLessonId = lessonId;
                        window.location.hash = '#lesson-' + lessonId;
                        loadLesson(lessonId);
                    }
                });
            });

            document.querySelectorAll('.cnm-auth-upload-chapter-btn').forEach(btn => {
                btn.addEventListener('click', async function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    const sectionId = parseInt(this.getAttribute('data-section-id'), 10) || 0;
                    const sectionOrder = parseInt(this.getAttribute('data-section-order'), 10) || 1;
                    const sectionTitle = (this.getAttribute('data-section-title') || 'Chapter Lesson').trim();
                    const primaryLessonId = parseInt(this.getAttribute('data-primary-lesson-id'), 10) || 0;

                    const seqInput = document.getElementById('inputChapterSequence');
                    if (seqInput) {
                        seqInput.value = String(sectionOrder);
                    }

                    // If chapter already has a pre-built lesson slot, select and load it directly
                    if (primaryLessonId > 0) {
                        const targetLink = document.querySelector(`.cnm-auth-tree-lesson-item[data-lesson-id="${primaryLessonId}"]`);
                        document.querySelectorAll('.cnm-auth-tree-lesson-item').forEach(el => el.classList.remove('active'));
                        if (targetLink) targetLink.classList.add('active');
                        window.currentLessonId = primaryLessonId;
                        window.location.hash = '#lesson-' + primaryLessonId;
                        await loadLesson(primaryLessonId);
                        showNotice('Selected chapter ' + String(sectionOrder).padStart(2, '0') + ' (' + sectionTitle + ') for direct content upload.');
                        return;
                    }

                    // Otherwise auto-create/load the chapter's primary lesson slot with zero manual modal steps
                    if (sectionId <= 0) return;
                    const origText = this.textContent;
                    this.disabled = true;
                    this.textContent = 'Opening...';
                    try {
                        const actionId = 'act_chap_slot_' + sectionId + '_' + Date.now();
                        const res = await fetch(`${root}/lessons`, {
                            method: 'POST',
                            headers: Object.assign({}, headers, { 'X-Action-ID': actionId }),
                            body: JSON.stringify({
                                action_id: actionId,
                                section_id: sectionId,
                                title: sectionTitle,
                                sort_order: 1
                            })
                        });
                        const data = await res.json();
                        this.disabled = false;
                        this.textContent = origText;
                        if (data.success && data.lesson_id) {
                            rotateActionId();
                            window.currentLessonId = data.lesson_id;
                            window.location.hash = '#lesson-' + data.lesson_id;
                            await reloadTree();
                            await loadLesson(data.lesson_id);
                            showNotice('Initialized chapter ' + String(sectionOrder).padStart(2, '0') + ' (' + sectionTitle + ') slot.');
                        } else {
                            showNotice(data.error || 'Could not initialize chapter slot', true);
                        }
                    } catch (err) {
                        this.disabled = false;
                        this.textContent = origText;
                        showNotice('Network error initializing chapter slot', true);
                    }
                });
            });
        }
        attachTreeListeners();

        async function reloadTree() {
            try {
                const res = await fetch(`${root}/lessons`, { headers });
                const data = await res.json();
                if (data.success && Array.isArray(data.tree)) {
                    renderCurriculumTree(data.tree);
                }
            } catch (e) {}
        }

        function renderCurriculumTree(tree) {
            const container = document.getElementById('curriculumTreeContainer');
            if (!container) return;
            if (!tree.length) {
                container.innerHTML = '<p style="color: #94A3B8; font-size: 13px;">No RECONNECT courses authored yet.</p>';
                return;
            }
            container.innerHTML = tree.map(c => {
                const isFix = !!c.is_fixture_like;
                return `
                <div class="cnm-auth-tree-course ${isFix ? 'is-fixture-course' : 'is-real-course'}"
                     data-course-id="${c.id}"
                     data-is-fixture="${isFix ? '1' : '0'}">
                    <div class="cnm-auth-tree-course-title">${escHtml(c.title)}</div>
                    ${(c.sections || []).map((s, sIdx) => {
                        const rawOrder = (s.sort_order && parseInt(s.sort_order, 10) > 0) ? parseInt(s.sort_order, 10) : (sIdx + 1);
                        const seqBadge = String(rawOrder).padStart(2, '0');
                        const rawTitle = String(s.title || 'Chapter');
                        const cleanTitle = rawTitle.replace(/^\s*\d+[\s.\-:]+/, '') || rawTitle;
                        const firstLessonId = (s.lessons && s.lessons.length > 0 && s.lessons[0].id) ? s.lessons[0].id : 0;
                        return `
                        <div class="cnm-auth-tree-section"
                             data-section-id="${s.id}"
                             data-section-order="${rawOrder}"
                             data-section-title="${escHtml(cleanTitle)}"
                             data-primary-lesson-id="${firstLessonId}">
                            <div class="cnm-auth-tree-section-header">
                                <div class="cnm-auth-tree-section-title">
                                    <span class="cnm-auth-chapter-seq-badge">${escHtml(seqBadge)}</span>
                                    <span class="cnm-auth-chapter-title-text">${escHtml(cleanTitle)}</span>
                                </div>
                                <button type="button"
                                        class="cnm-auth-upload-chapter-btn"
                                        data-section-id="${s.id}"
                                        data-section-order="${rawOrder}"
                                        data-section-title="${escHtml(cleanTitle)}"
                                        data-primary-lesson-id="${firstLessonId}"
                                        aria-label="Upload content to chapter ${escHtml(seqBadge + ' ' + cleanTitle)}">
                                    Upload to Chapter
                                </button>
                            </div>
                            ${(s.lessons || []).map(l => {
                                const gp = l.gates_passed !== undefined ? l.gates_passed : 0;
                                const gt = l.gates_total !== undefined ? l.gates_total : 6;
                                return `
                                <a href="#lesson-${l.id}"
                                   class="cnm-auth-tree-lesson-item ${l.id === window.currentLessonId ? 'active' : ''}"
                                   data-lesson-id="${l.id}"
                                   data-section-id="${s.id}"
                                   data-section-order="${rawOrder}"
                                   data-course-title="${escHtml(c.title)}"
                                   data-section-title="${escHtml(s.title)}">
                                    <span class="cnm-auth-lesson-name">${escHtml(l.title)}</span>
                                    <span class="cnm-auth-tree-lesson-badges">
                                        <span class="cnm-auth-tree-gates-mini ${gp === gt ? 'is-ready' : ''}">${gp}/${gt}</span>
                                        <span class="cnm-authoring-badge ${l.status === 'published' ? 'badge-published' : 'badge-draft'}" style="font-size: 10px; padding: 2px 6px;">
                                            ${escHtml(String(l.status || 'draft').toUpperCase())}
                                        </span>
                                    </span>
                                </a>
                            `}).join('')}
                        </div>
                    `}).join('')}
                </div>
            `}).join('');
            attachTreeListeners();
            applyTreeFilters();
        }

        // Fetch & Populate Lesson Data
        async function loadLesson(lessonId) {
            if (!lessonId) return;
            try {
                const res = await fetch(`${root}/lessons/${lessonId}`, { headers });
                const data = await res.json();
                if (!data.success || !data.lesson) {
                    showNotice('Failed to load lesson', true);
                    return;
                }
                currentLessonData = data.lesson;
                window.currentLessonId = lessonId;
                populateLessonFields(currentLessonData);
                updateValidationUI(currentLessonData.validation);
                await loadPracticeCandidates(currentLessonData.sub_topic_id);
                updateTabBadges();
                checkDirtyDraftRecovery();
            } catch (err) {
                showNotice('Error connecting to authoring API', true);
            }
        }
        window.loadLesson = loadLesson;

        function populateLessonFields(l) {
            document.getElementById('inputLessonTitle').value = l.title || '';
            document.getElementById('inputLessonSlug').value = l.slug || '';
            document.getElementById('inputLessonContent').value = l.content || '';
            document.getElementById('selectSubTopic').value = l.sub_topic_id || '';
            document.getElementById('inputVideoUrl').value = l.video_url || '';
            document.getElementById('inputDuration').value = l.video_duration_seconds || '';
            document.getElementById('inputCaptionsUrl').value = l.captions_url || '';
            updateDurationReadout();

            // Udemy-style Student Engagement Options & Chapter Sequence
            const bmToggle = document.getElementById('inputAllowBookmarks');
            if (bmToggle) {
                bmToggle.checked = (l.allow_bookmarks !== undefined) ? Boolean(l.allow_bookmarks) : true;
            }
            const dbtToggle = document.getElementById('inputAllowDoubts');
            if (dbtToggle) {
                dbtToggle.checked = (l.allow_doubts !== undefined) ? Boolean(l.allow_doubts) : true;
            }
            const seqInput = document.getElementById('inputChapterSequence');
            if (seqInput) {
                const activeTreeEl = document.querySelector(`.cnm-auth-tree-lesson-item[data-lesson-id="${l.id || window.currentLessonId}"]`);
                const treeSecOrder = activeTreeEl ? parseInt(activeTreeEl.getAttribute('data-section-order'), 10) : 0;
                const resolvedOrder = (l.section_sort_order && parseInt(l.section_sort_order, 10) > 0)
                    ? parseInt(l.section_sort_order, 10)
                    : (treeSecOrder > 0 ? treeSecOrder : (parseInt(l.sort_order, 10) || 1));
                seqInput.value = String(Math.max(1, resolvedOrder));
            }

            // Context Bar
            const ctxId = document.getElementById('ctxLessonIdBadge');
            const ctxCourse = document.getElementById('ctxCourseTitle');
            const ctxSec = document.getElementById('ctxSectionTitle');
            const ctxTitle = document.getElementById('ctxLessonTitle');
            if (ctxId) ctxId.textContent = '#' + (l.id || window.currentLessonId);
            if (ctxCourse) ctxCourse.textContent = l.course_title || 'RECONNECT Course';
            if (ctxSec) ctxSec.textContent = l.section_title || 'Chapter';
            if (ctxTitle) ctxTitle.textContent = l.title || 'Untitled Lesson';

            // Status badge & Unpublish button visibility
            const badge = document.getElementById('lessonStatusBadge');
            const isPub = (l.status === 'published');
            badge.textContent = (l.status || 'draft').toUpperCase();
            badge.className = 'cnm-authoring-badge ' + (isPub ? 'badge-published' : 'badge-draft');
            const unpubBtn = document.getElementById('btnUnpublishLesson');
            if (unpubBtn) {
                unpubBtn.style.display = isPub ? 'inline-flex' : 'none';
            }

            // PEE Spec
            const pee = l.pee_spec || {};
            document.getElementById('inputPeePrompt').value = pee.prompt || '';
            document.getElementById('inputPeeExpected').value = pee.expected_observations || '';
            document.getElementById('inputPeeExplanation').value = pee.conceptual_explanation || '';

            // Formulas
            formulaCardsList = Array.isArray(l.formula_cards) ? l.formula_cards : [];
            renderFormulaCards();

            // Visuals
            visualsList = Array.isArray(l.visuals) ? l.visuals : [];
            renderVisualsList();

            // Handbook
            const hb = l.handbook || {};
            if (document.getElementById('inputHandbookTitle')) {
                document.getElementById('inputHandbookTitle').value = hb.title || 'Concept Handbook';
            }
            handbookSectionsList = Array.isArray(hb.sections) ? hb.sections : (Array.isArray(hb) ? hb : []);
            renderHandbookSections();

            // Checkpoints
            checkpointQuestionsList = (l.checkpoint && Array.isArray(l.checkpoint.questions)) ? l.checkpoint.questions : [];
            renderCheckpointQuestions();
            updateTabBadges();
        }

        function updateValidationUI(val) {
            if (!val || !val.gates) return;
            const gates = val.gates;

            const updateGate = (descId, gate, tabLabel) => {
                const desc = document.getElementById(descId);
                if (!desc) return;
                const row = desc.closest('.cnm-auth-gate-item');
                const icon = row ? row.querySelector('.cnm-auth-gate-icon') : desc.parentElement.previousElementSibling;
                const jump = row ? row.querySelector('.cnm-auth-gate-jump') : null;
                const passed = !!(gate && gate.passed);
                if (row) row.classList.toggle('is-passed', passed);
                if (icon) {
                    icon.className = 'cnm-auth-gate-icon ' + (passed ? 'passed' : 'failed');
                    icon.innerHTML = passed ? '&#10004;' : '&#10006;';
                }
                if (jump) {
                    jump.innerHTML = passed ? '&#10003; Ready' : ('Fix in ' + tabLabel + ' &rarr;');
                }
                desc.textContent = gate ? gate.detail : 'Gate pending';
            };

            if (gates.video) updateGate('gateDescVideo', gates.video, 'Tab 2');
            if (gates.captions_outline) updateGate('gateDescCaptions', gates.captions_outline, 'Tab 2');
            if (gates.concept_support) updateGate('gateDescVisuals', gates.concept_support, 'Tab 3');
            if (gates.checkpoint) updateGate('gateDescCheckpoint', gates.checkpoint, 'Tab 6');
            if (gates.subtopic) updateGate('gateDescSubtopic', gates.subtopic, 'Tab 1');
            if (gates.linked_practice) updateGate('gateDescPractice', gates.linked_practice, 'Tab 1');

            const passedCount = Object.values(gates).filter(g => g.passed).length;
            document.getElementById('gatePassCountBadge').textContent = `${passedCount}/6`;

            const ctxPill = document.getElementById('ctxGatesSummaryPill');
            if (ctxPill) {
                ctxPill.textContent = `Gates: ${passedCount}/6 Ready`;
                ctxPill.classList.toggle('is-ready', passedCount === 6);
            }

            // Also update the active lesson's mini gate badge in the sidebar tree
            const activeTreeLink = document.querySelector(`.cnm-auth-tree-lesson-item[data-lesson-id="${window.currentLessonId}"] .cnm-auth-tree-gates-mini`);
            if (activeTreeLink) {
                activeTreeLink.textContent = `${passedCount}/6`;
                activeTreeLink.classList.toggle('is-ready', passedCount === 6);
            }

            const errBox = document.getElementById('validationErrorsList');
            if (val.errors && val.errors.length > 0) {
                errBox.innerHTML = val.errors.map(e => `<div>&bull; ${escHtml(e)}</div>`).join('');
                errBox.style.display = 'block';
            } else {
                errBox.style.display = 'none';
            }
        }

        async function loadPracticeCandidates(subTopicId) {
            const url = subTopicId ? `${root}/practice-candidates?sub_topic_id=${subTopicId}` : `${root}/practice-candidates`;
            try {
                const res = await fetch(url, { headers });
                const data = await res.json();
                const sel = document.getElementById('selectLinkedPractice');
                sel.innerHTML = '<option value="">-- None (Required for Publishing) --</option>';
                if (data.success && Array.isArray(data.candidates)) {
                    data.candidates.forEach(c => {
                        const opt = document.createElement('option');
                        opt.value = c.id;
                        opt.textContent = `${c.title} (${c.course_title || 'REINFORCE'}) [${c.status}]`;
                        if (currentLessonData && currentLessonData.linked_practice_lesson_id == c.id) {
                            opt.selected = true;
                        }
                        sel.appendChild(opt);
                    });
                }
            } catch (e) {}
        }

        // Render Formula Cards (with Validity Bounds, Conditions, Caveats & Units, all >= 44px)
        function renderFormulaCards() {
            const container = document.getElementById('formulasListContainer');
            if (!formulaCardsList.length) {
                container.innerHTML = '<p style="color: #94A3B8; font-size: 13px;">No formula cards defined yet.</p>';
                return;
            }
            container.innerHTML = formulaCardsList.map((fc, i) => `
                <div class="cnm-auth-item-card" data-idx="${i}">
                    <div class="cnm-auth-item-card-header">
                        <input type="text" class="cnm-auth-input fc-title-input" data-idx="${i}" value="${escHtml(fc.title || 'Formula ' + (i + 1))}" aria-label="Formula Title" style="min-height: 44px; width: 60%; font-size: 13px; font-weight: 600;">
                        <span style="font-size: 11px; color: #94A3B8;">ID: ${escHtml(fc.id || 'fc_' + (i + 1))}</span>
                        <button type="button" class="cnm-btn-secondary btn-del-fc" data-idx="${i}" style="padding: 6px 12px; min-height: 44px; min-width: 44px; font-size: 12px;">Remove</button>
                    </div>
                    <div class="cnm-auth-grid-2col" style="margin-bottom: 8px;">
                        <div class="cnm-auth-form-group" style="margin-bottom: 4px;">
                            <label class="cnm-auth-label" style="font-size: 11.5px;">Formula LaTeX / Equation *</label>
                            <input type="text" class="cnm-auth-input fc-formula-input" data-idx="${i}" value="${escHtml(fc.formula || '')}" style="font-family: monospace; color: #F2B84B; min-height: 44px;">
                        </div>
                        <div class="cnm-auth-form-group" style="margin-bottom: 4px;">
                            <label class="cnm-auth-label" style="font-size: 11.5px;">SI Units / Dimensions</label>
                            <input type="text" class="cnm-auth-input fc-units-input" data-idx="${i}" value="${escHtml(fc.units || '')}" placeholder="e.g. m or N·m" style="min-height: 44px;">
                        </div>
                    </div>
                    <div class="cnm-auth-grid-2col">
                        <div class="cnm-auth-form-group" style="margin-bottom: 6px;">
                            <label class="cnm-auth-label" style="font-size: 11.5px;">Validity Conditions * (Required for Gate 3)</label>
                            <input type="text" class="cnm-auth-input fc-cond-input" data-idx="${i}" value="${escHtml(fc.conditions || '')}" placeholder="e.g. Uniform g, flat ground" style="min-height: 44px;">
                        </div>
                        <div class="cnm-auth-form-group" style="margin-bottom: 6px;">
                            <label class="cnm-auth-label" style="font-size: 11.5px;">Caveats / Don't Use When</label>
                            <input type="text" class="cnm-auth-input fc-caveat-input" data-idx="${i}" value="${escHtml(fc.caveats || '')}" placeholder="e.g. Non-zero air drag" style="min-height: 44px;">
                        </div>
                    </div>
                </div>
            `).join('');

            container.querySelectorAll('.fc-title-input').forEach(inp => {
                inp.addEventListener('input', function() {
                    formulaCardsList[parseInt(this.dataset.idx, 10)].title = this.value;
                    saveDirtyDraft();
                });
            });
            container.querySelectorAll('.fc-formula-input').forEach(inp => {
                inp.addEventListener('input', function() {
                    formulaCardsList[parseInt(this.dataset.idx, 10)].formula = this.value;
                    saveDirtyDraft();
                });
            });
            container.querySelectorAll('.fc-units-input').forEach(inp => {
                inp.addEventListener('input', function() {
                    formulaCardsList[parseInt(this.dataset.idx, 10)].units = this.value;
                    saveDirtyDraft();
                });
            });
            container.querySelectorAll('.fc-cond-input').forEach(inp => {
                inp.addEventListener('input', function() {
                    formulaCardsList[parseInt(this.dataset.idx, 10)].conditions = this.value;
                    saveDirtyDraft();
                });
            });
            container.querySelectorAll('.fc-caveat-input').forEach(inp => {
                inp.addEventListener('input', function() {
                    formulaCardsList[parseInt(this.dataset.idx, 10)].caveats = this.value;
                    saveDirtyDraft();
                });
            });

            container.querySelectorAll('.btn-del-fc').forEach(btn => {
                btn.addEventListener('click', function() {
                    formulaCardsList.splice(parseInt(this.dataset.idx, 10), 1);
                    renderFormulaCards();
                    saveDirtyDraft();
                });
            });
        }

        // Add Formula Button
        document.getElementById('btnAddFormulaBtn').addEventListener('click', function() {
            formulaCardsList.push({
                id: 'fc_' + (formulaCardsList.length + 1),
                title: 'New Trajectory Formula',
                formula: 'R = (u^2 * sin(2*theta)) / g',
                conditions: 'Uniform gravity field, flat ground, zero air drag',
                validity_bounds: '0 <= theta <= 90 deg',
                caveats: 'Not valid on inclined planes or with aerodynamic resistance',
                units: 'm'
            });
            renderFormulaCards();
            saveDirtyDraft();
        });

        // Save Formulas
        document.getElementById('btnSaveFormulas').addEventListener('click', async function() {
            const actionId = currentDraftActionId;
            const res = await fetch(`${root}/lessons/${window.currentLessonId}/formula-cards`, {
                method: 'POST',
                headers: Object.assign({}, headers, { 'X-Action-ID': actionId }),
                body: JSON.stringify({ action_id: actionId, formula_cards: formulaCardsList })
            });
            const data = await res.json();
            if (data.success) {
                clearDirtyDraft();
                showNotice('Formula cards saved with validity conditions');
                loadLesson(window.currentLessonId);
            } else {
                showNotice(data.error || 'Failed to save formula cards', true);
            }
        });

        // Render Visuals List (all controls >= 44px)
        function renderVisualsList() {
            const container = document.getElementById('visualsListContainer');
            if (!visualsList.length) {
                container.innerHTML = '<p style="color: #94A3B8; font-size: 13px;">No concept visuals attached yet.</p>';
                return;
            }
            container.innerHTML = visualsList.map((v, i) => `
                <div class="cnm-auth-item-card" data-idx="${i}">
                    <div class="cnm-auth-item-card-header">
                        <input type="text" class="cnm-auth-input vis-title-input" data-idx="${i}" value="${escHtml(v.title || 'Concept Visual')}" aria-label="Visual Title" style="min-height: 44px; width: 60%; font-size: 13px; font-weight: 600;">
                        <span style="font-size: 11px; color: #94A3B8;">ID: ${escHtml(v.id)}</span>
                        <button type="button" class="cnm-btn-secondary btn-del-vis" data-id="${escHtml(v.id)}" style="padding: 6px 12px; min-height: 44px; min-width: 44px; font-size: 12px;">Delete</button>
                    </div>
                    <div class="cnm-auth-form-group" style="margin-bottom: 8px;">
                        <label class="cnm-auth-label" style="font-size: 11.5px;">Image / SVG URL</label>
                        <input type="text" class="cnm-auth-input vis-url-input" data-idx="${i}" value="${escHtml(v.url || '')}" style="min-height: 44px;">
                    </div>
                    <div class="cnm-auth-form-group" style="margin-bottom: 4px;">
                        <label class="cnm-auth-label" style="font-size: 11.5px;">Caption / Concept Breakdown</label>
                        <input type="text" class="cnm-auth-input vis-caption-input" data-idx="${i}" value="${escHtml(v.caption || '')}" style="min-height: 44px;">
                    </div>
                </div>
            `).join('');

            container.querySelectorAll('.vis-title-input').forEach(inp => {
                inp.addEventListener('input', function() {
                    visualsList[parseInt(this.dataset.idx, 10)].title = this.value;
                    saveDirtyDraft();
                });
            });
            container.querySelectorAll('.vis-url-input').forEach(inp => {
                inp.addEventListener('input', function() {
                    visualsList[parseInt(this.dataset.idx, 10)].url = this.value;
                    saveDirtyDraft();
                });
            });
            container.querySelectorAll('.vis-caption-input').forEach(inp => {
                inp.addEventListener('input', function() {
                    visualsList[parseInt(this.dataset.idx, 10)].caption = this.value;
                    saveDirtyDraft();
                });
            });

            container.querySelectorAll('.btn-del-vis').forEach(btn => {
                btn.addEventListener('click', async function() {
                    const id = this.dataset.id;
                    const actionId = currentDraftActionId;
                    const res = await fetch(`${root}/lessons/${window.currentLessonId}/visuals/${encodeURIComponent(id)}`, {
                        method: 'DELETE',
                        headers: Object.assign({}, headers, { 'X-Action-ID': actionId })
                    });
                    if (res.ok) {
                        clearDirtyDraft();
                        showNotice('Visual deleted');
                        loadLesson(window.currentLessonId);
                    }
                });
            });
        }

        // Add Visual Button
        document.getElementById('btnAddVisualBtn').addEventListener('click', function() {
            visualsList.push({
                id: 'vis_' + (visualsList.length + 1),
                title: 'New Concept Visual',
                caption: 'Visual demonstration of concept breakdown.',
                alt_text: 'Concept Diagram',
                url: 'https://cdn.example.com/visuals/concept-' + (visualsList.length + 1) + '.svg',
                labels: ['Component 1', 'Component 2']
            });
            renderVisualsList();
            saveDirtyDraft();
        });

        // Save Visuals Button
        document.getElementById('btnSaveVisuals').addEventListener('click', async function() {
            let allOk = true;
            for (let idx = 0; idx < visualsList.length; idx++) {
                const v = visualsList[idx];
                const itemActionId = `${currentDraftActionId}_${v.id || idx}`;
                const res = await fetch(`${root}/lessons/${window.currentLessonId}/visuals`, {
                    method: 'POST',
                    headers: Object.assign({}, headers, { 'X-Action-ID': itemActionId }),
                    body: JSON.stringify(Object.assign({ action_id: itemActionId }, v))
                });
                if (!res.ok) allOk = false;
            }
            if (allOk) {
                clearDirtyDraft();
                showNotice('Visuals saved');
                loadLesson(window.currentLessonId);
            } else {
                rotateActionId();
                showNotice('Some visuals could not be saved', true);
            }
        });

        // Render Handbook Sections (all controls >= 44px)
        function renderHandbookSections() {
            const container = document.getElementById('handbookSectionsContainer');
            if (!container) return;
            if (!handbookSectionsList.length) {
                container.innerHTML = '<p style="color: #94A3B8; font-size: 13px;">No handbook sections authored yet.</p>';
                return;
            }
            container.innerHTML = handbookSectionsList.map((sec, i) => `
                <div class="cnm-auth-item-card" data-idx="${i}">
                    <div class="cnm-auth-item-card-header">
                        <input type="text" class="cnm-auth-input hb-title-input" data-idx="${i}" value="${escHtml(sec.title || 'Section ' + (i + 1))}" aria-label="Handbook Section Title" style="min-height: 44px; width: 60%; font-size: 13px; font-weight: 600;">
                        <span style="font-size: 11px; color: #94A3B8;">ID: ${escHtml(sec.id || 'hsec_' + (i + 1))}</span>
                        <button type="button" class="cnm-btn-secondary btn-del-hb" data-idx="${i}" style="padding: 6px 12px; min-height: 44px; min-width: 44px; font-size: 12px;">Remove</button>
                    </div>
                    <div class="cnm-auth-form-group" style="margin-bottom: 4px;">
                        <label class="cnm-auth-label" style="font-size: 11.5px;">Section Content</label>
                        <textarea class="cnm-auth-textarea hb-content-input" data-idx="${i}" style="min-height: 70px;">${escHtml(sec.content || '')}</textarea>
                    </div>
                </div>
            `).join('');

            container.querySelectorAll('.hb-title-input').forEach(inp => {
                inp.addEventListener('input', function() {
                    handbookSectionsList[parseInt(this.dataset.idx, 10)].title = this.value;
                    saveDirtyDraft();
                });
            });
            container.querySelectorAll('.hb-content-input').forEach(inp => {
                inp.addEventListener('input', function() {
                    handbookSectionsList[parseInt(this.dataset.idx, 10)].content = this.value;
                    saveDirtyDraft();
                });
            });
            container.querySelectorAll('.btn-del-hb').forEach(btn => {
                btn.addEventListener('click', function() {
                    handbookSectionsList.splice(parseInt(this.dataset.idx, 10), 1);
                    renderHandbookSections();
                    saveDirtyDraft();
                });
            });
        }

        // Add Handbook Section Button
        const btnAddHandbookSecBtn = document.getElementById('btnAddHandbookSecBtn');
        if (btnAddHandbookSecBtn) {
            btnAddHandbookSecBtn.addEventListener('click', function() {
                handbookSectionsList.push({
                    id: 'hsec_' + (handbookSectionsList.length + 1),
                    title: 'Handbook Section ' + (handbookSectionsList.length + 1),
                    content: 'Detailed conceptual summary and derivation notes.'
                });
                renderHandbookSections();
                saveDirtyDraft();
            });
        }

        // Save Handbook
        const btnSaveHandbook = document.getElementById('btnSaveHandbook');
        if (btnSaveHandbook) {
            btnSaveHandbook.addEventListener('click', async function() {
                const actionId = currentDraftActionId;
                const hbTitle = document.getElementById('inputHandbookTitle') ? document.getElementById('inputHandbookTitle').value : 'Concept Handbook';
                const res = await fetch(`${root}/lessons/${window.currentLessonId}/handbook`, {
                    method: 'POST',
                    headers: Object.assign({}, headers, { 'X-Action-ID': actionId }),
                    body: JSON.stringify({ action_id: actionId, title: hbTitle, sections: handbookSectionsList })
                });
                const data = await res.json();
                if (data.success) {
                    clearDirtyDraft();
                    showNotice('Concept handbook sections saved');
                    loadLesson(window.currentLessonId);
                } else {
                    showNotice(data.error || 'Failed to save handbook', true);
                }
            });
        }

        // Render Checkpoint Questions (Full Editable MCQ Choices + Correct Answer Selector + Explanation)
        function renderCheckpointQuestions() {
            const container = document.getElementById('checkpointQuestionsContainer');
            if (!checkpointQuestionsList.length) {
                container.innerHTML = '<p style="color: #94A3B8; font-size: 13px;">No concept check questions authored yet.</p>';
                return;
            }
            container.innerHTML = checkpointQuestionsList.map((q, i) => {
                const choices = Array.isArray(q.choices) && q.choices.length > 0 ? q.choices : [
                    { id: 'c1', text: '0 m/s' },
                    { id: 'c2', text: 'Initial speed v' },
                    { id: 'c3', text: 'g m/s' }
                ];
                q.choices = choices;
                const corrId = q.correct_choice_id || choices[0].id || 'c1';
                return `
                <div class="cnm-auth-item-card" data-idx="${i}">
                    <div class="cnm-auth-item-card-header">
                        <input type="text" class="cnm-auth-input chk-prompt-input" data-idx="${i}" value="${escHtml(q.question_text || 'Question ' + (i + 1))}" aria-label="Question Prompt" style="min-height: 44px; width: 65%; font-size: 13px; font-weight: 600;">
                        <span style="font-size: 11px; color: #94A3B8;">ID: ${escHtml(String(q.id || 'new'))}</span>
                        <button type="button" class="cnm-btn-secondary btn-del-chk" data-idx="${i}" style="padding: 6px 12px; min-height: 44px; min-width: 44px; font-size: 12px;">Remove</button>
                    </div>
                    <div class="cnm-auth-mcq-choices-grid">
                        ${choices.map((ch, cIdx) => `
                            <div class="cnm-auth-mcq-choice-row">
                                <span class="cnm-auth-mcq-choice-tag">${escHtml(ch.id || ('c' + (cIdx + 1)))}</span>
                                <input type="text" class="cnm-auth-input chk-choice-text-input" data-qidx="${i}" data-cidx="${cIdx}" value="${escHtml(ch.text || '')}" aria-label="Choice ${escHtml(ch.id)}" style="min-height: 44px; padding: 6px 10px; font-size: 12.5px;">
                            </div>
                        `).join('')}
                    </div>
                    <div class="cnm-auth-grid-2col" style="margin-top: 8px;">
                        <div class="cnm-auth-form-group" style="margin-bottom: 6px;">
                            <label class="cnm-auth-label" style="font-size: 11.5px;">Correct Choice *</label>
                            <select class="cnm-auth-select chk-correct-select" data-idx="${i}" aria-label="Correct Choice" style="min-height: 44px;">
                                ${choices.map(ch => `
                                    <option value="${escHtml(ch.id)}" ${ch.id === corrId ? 'selected' : ''}>${escHtml(ch.id)} &mdash; ${escHtml(ch.text || '')}</option>
                                `).join('')}
                            </select>
                        </div>
                        <div class="cnm-auth-form-group" style="margin-bottom: 6px;">
                            <label class="cnm-auth-label" style="font-size: 11.5px;">First-Principles Explanation *</label>
                            <input type="text" class="cnm-auth-input chk-expl-input" data-idx="${i}" value="${escHtml(q.explanation || '')}" style="min-height: 44px;">
                        </div>
                    </div>
                </div>
            `}).join('');

            container.querySelectorAll('.chk-prompt-input').forEach(inp => {
                inp.addEventListener('input', function() {
                    checkpointQuestionsList[parseInt(this.dataset.idx, 10)].question_text = this.value;
                    saveDirtyDraft();
                });
            });
            container.querySelectorAll('.chk-choice-text-input').forEach(inp => {
                inp.addEventListener('input', function() {
                    const qi = parseInt(this.getAttribute('data-qidx'), 10);
                    const ci = parseInt(this.getAttribute('data-cidx'), 10);
                    if (checkpointQuestionsList[qi] && checkpointQuestionsList[qi].choices[ci]) {
                        checkpointQuestionsList[qi].choices[ci].text = this.value;
                        saveDirtyDraft();
                    }
                });
            });
            container.querySelectorAll('.chk-correct-select').forEach(sel => {
                sel.addEventListener('change', function() {
                    checkpointQuestionsList[parseInt(this.dataset.idx, 10)].correct_choice_id = this.value;
                    saveDirtyDraft();
                });
            });
            container.querySelectorAll('.chk-expl-input').forEach(inp => {
                inp.addEventListener('input', function() {
                    checkpointQuestionsList[parseInt(this.dataset.idx, 10)].explanation = this.value;
                    saveDirtyDraft();
                });
            });
            container.querySelectorAll('.btn-del-chk').forEach(btn => {
                btn.addEventListener('click', function() {
                    checkpointQuestionsList.splice(parseInt(this.dataset.idx, 10), 1);
                    renderCheckpointQuestions();
                    saveDirtyDraft();
                });
            });
        }

        // Add Question Button
        document.getElementById('btnAddQuestionBtn').addEventListener('click', function() {
            checkpointQuestionsList.push({
                question_text: 'At the apex of projectile motion, what is the vertical velocity component?',
                explanation: 'At maximum altitude, instantaneous vertical velocity vy reverses direction and is strictly zero.',
                hint: 'Consider the vertical velocity component vy(t) = v*sin(theta) - g*t.',
                choices: [
                    { id: 'c1', text: '0 m/s' },
                    { id: 'c2', text: 'Initial speed v' },
                    { id: 'c3', text: 'g m/s' }
                ],
                correct_choice_id: 'c1',
                sort_order: checkpointQuestionsList.length + 1
            });
            renderCheckpointQuestions();
            saveDirtyDraft();
        });

        // Save Checkpoint
        document.getElementById('btnSaveCheckpoint').addEventListener('click', async function() {
            const actionId = currentDraftActionId;
            const res = await fetch(`${root}/lessons/${window.currentLessonId}/checkpoint`, {
                method: 'POST',
                headers: Object.assign({}, headers, { 'X-Action-ID': actionId }),
                body: JSON.stringify({
                    action_id: actionId,
                    title: 'Concept Check',
                    type: 'lesson_quiz',
                    pass_percentage: 80,
                    questions: checkpointQuestionsList
                })
            });
            const data = await res.json();
            if (data.success) {
                clearDirtyDraft();
                showNotice('Concept check saved');
                loadLesson(window.currentLessonId);
            } else {
                showNotice(data.error || 'Failed to save checkpoint', true);
            }
        });

        // Render Live Preview
        async function renderLivePreview() {
            const mode = document.getElementById('selectPreviewMode').value;
            const container = document.getElementById('previewSimulatorContainer');
            container.innerHTML = '<div style="text-align:center; padding: 30px; color: #94A3B8;">Loading student view simulation...</div>';
            try {
                const res = await fetch(`${root}/preview-data/${window.currentLessonId}?simulate=${mode}`, { headers });
                const data = await res.json();
                if (!data.success || !data.preview) {
                    container.innerHTML = '<div style="color: #F87171;">Failed to load preview payload.</div>';
                    return;
                }
                const p = data.preview;
                if (!p.has_access) {
                    container.innerHTML = `
                        <div class="cnm-preview-banner-lock">
                            <h3>${escHtml(p.cta_title)}</h3>
                            <p>${escHtml(p.cta_description)}</p>
                            <button type="button" class="cnm-btn-gold" style="margin-top: 14px;">Enroll / Unlock Course</button>
                        </div>
                    `;
                } else {
                    container.innerHTML = `
                        <div style="margin-bottom: 20px;">
                            <h2 style="font-size: 18px; margin: 0 0 6px 0; color: #F4F7FC;">${escHtml(p.title)}</h2>
                            <div style="font-size: 12.5px; color: #F2B84B;">${escHtml(p.course_title || 'RECONNECT')} &bull; ${escHtml(p.duration || 0)}s duration &bull; Status: ${escHtml(p.status || 'draft')}</div>
                        </div>
                        <div style="background: #000; border-radius: 10px; height: 240px; display: flex; align-items: center; justify-content: center; color: #94A3B8; margin-bottom: 20px;">
                            [ Video Stream Player Simulator: ${escHtml(p.video_url || 'No video loaded')} ]
                        </div>
                        <div class="cnm-auth-grid-2col">
                            <div style="background: rgba(255,255,255,0.02); padding: 14px; border-radius: 8px;">
                                <h4 style="margin: 0 0 8px 0; color: #F2B84B;">Predict-Explore-Explain</h4>
                                <div style="font-size: 12.5px; color: #CBD5E1;">${p.pee_spec ? escHtml(p.pee_spec.prompt || 'No prompt defined') : 'None'}</div>
                            </div>
                            <div style="background: rgba(255,255,255,0.02); padding: 14px; border-radius: 8px;">
                                <h4 style="margin: 0 0 8px 0; color: #F2B84B;">Concept Check</h4>
                                <div style="font-size: 12.5px; color: #CBD5E1;">${(p.checkpoint && p.checkpoint.questions) ? p.checkpoint.questions.length + ' questions ready' : '0 questions'}</div>
                            </div>
                        </div>
                    `;
                }
            } catch (e) {
                container.innerHTML = '<div style="color: #F87171;">Simulation error</div>';
            }
        }

        document.getElementById('selectPreviewMode').addEventListener('change', renderLivePreview);

        // Core Form Save
        document.getElementById('formLessonCore').addEventListener('submit', async function(e) {
            e.preventDefault();
            const actionId = currentDraftActionId;
            const allowBm = document.getElementById('inputAllowBookmarks') ? !!document.getElementById('inputAllowBookmarks').checked : true;
            const allowDbt = document.getElementById('inputAllowDoubts') ? !!document.getElementById('inputAllowDoubts').checked : true;
            const chapSeq = document.getElementById('inputChapterSequence') ? (parseInt(document.getElementById('inputChapterSequence').value, 10) || 1) : 1;
            const body = {
                action_id: actionId,
                title: document.getElementById('inputLessonTitle').value,
                slug: document.getElementById('inputLessonSlug').value,
                content: document.getElementById('inputLessonContent').value,
                sub_topic_id: document.getElementById('selectSubTopic').value || null,
                linked_practice_lesson_id: document.getElementById('selectLinkedPractice').value || null,
                allow_bookmarks: allowBm,
                allow_doubts: allowDbt,
                sort_order: chapSeq
            };
            const res = await fetch(`${root}/lessons/${window.currentLessonId}`, {
                method: 'POST',
                headers: Object.assign({}, headers, { 'X-Action-ID': actionId }),
                body: JSON.stringify(body)
            });
            const data = await res.json();
            if (data.success) {
                // Also sync chapter engagement options & sequence order via section quick-content if section_id is available
                if (currentLessonData && currentLessonData.section_id) {
                    try {
                        await fetch(window.wpApiSettings.root + 'cnm-dashboard/v1/courses/admin/sections/' + currentLessonData.section_id + '/quick-content', {
                            method: 'POST',
                            headers: headers,
                            body: JSON.stringify({
                                allow_bookmarks: allowBm,
                                allow_doubts: allowDbt,
                                sort_order: chapSeq
                            })
                        });
                    } catch (secErr) {}
                }
                clearDirtyDraft();
                showNotice('Lesson core details & Udemy chapter engagement options saved');
                loadLesson(window.currentLessonId);
            } else {
                showNotice(data.error || 'Failed to save', true);
            }
        });

        // Media Form Save
        document.getElementById('formLessonMedia').addEventListener('submit', async function(e) {
            e.preventDefault();
            const actionId = currentDraftActionId;
            const body = {
                action_id: actionId,
                video_url: document.getElementById('inputVideoUrl').value,
                duration: parseInt(document.getElementById('inputDuration').value, 10) || 0,
                captions_url: document.getElementById('inputCaptionsUrl').value
            };
            const res = await fetch(`${root}/lessons/${window.currentLessonId}/media`, {
                method: 'POST',
                headers: Object.assign({}, headers, { 'X-Action-ID': actionId }),
                body: JSON.stringify(body)
            });
            const data = await res.json();
            if (data.success) {
                if (body.captions_url) {
                    await fetch(`${root}/lessons/${window.currentLessonId}/captions`, {
                        method: 'POST',
                        headers: Object.assign({}, headers, { 'X-Action-ID': `${actionId}_captions` }),
                        body: JSON.stringify({ action_id: `${actionId}_captions`, captions_url: body.captions_url })
                    });
                }
                clearDirtyDraft();
                showNotice('Video settings saved');
                loadLesson(window.currentLessonId);
            } else {
                rotateActionId();
                showNotice(data.error || 'Failed to save media', true);
            }
        });

        // PEE Save
        document.getElementById('formPeeSpec').addEventListener('submit', async function(e) {
            e.preventDefault();
            const actionId = currentDraftActionId;
            const body = {
                action_id: actionId,
                prompt: document.getElementById('inputPeePrompt').value,
                expected_observations: document.getElementById('inputPeeExpected').value,
                conceptual_explanation: document.getElementById('inputPeeExplanation').value
            };
            const res = await fetch(`${root}/lessons/${window.currentLessonId}/pee-spec`, {
                method: 'POST',
                headers: Object.assign({}, headers, { 'X-Action-ID': actionId }),
                body: JSON.stringify(body)
            });
            const data = await res.json();
            if (data.success) {
                clearDirtyDraft();
                showNotice('PEE specification saved');
                loadLesson(window.currentLessonId);
            } else {
                showNotice(data.error || 'Failed to save PEE', true);
            }
        });

        // Publish Lesson Button (& Preview Tab Publish button)
        async function triggerPublishLesson() {
            const actionId = currentDraftActionId;
            const res = await fetch(`${root}/lessons/${window.currentLessonId}/publish`, {
                method: 'POST',
                headers: Object.assign({}, headers, { 'X-Action-ID': actionId }),
                body: JSON.stringify({ action_id: actionId })
            });
            const data = await res.json();
            if (data.success) {
                clearDirtyDraft();
                showNotice('Lesson successfully published!');
                loadLesson(window.currentLessonId);
            } else {
                const msg = data.errors ? data.errors.join(' | ') : data.message;
                showNotice('Publish Gate Blocked (422 Unprocessable Entity): ' + msg, true);
            }
        }
        document.getElementById('btnPublishLesson').addEventListener('click', triggerPublishLesson);
        const btnPublishFromPreview = document.getElementById('btnPublishFromPreview');
        if (btnPublishFromPreview) {
            btnPublishFromPreview.addEventListener('click', triggerPublishLesson);
        }

        // Unpublish / Revert to Draft Button
        const btnUnpublishLesson = document.getElementById('btnUnpublishLesson');
        if (btnUnpublishLesson) {
            btnUnpublishLesson.addEventListener('click', async function() {
                const actionId = currentDraftActionId;
                const res = await fetch(`${root}/lessons/${window.currentLessonId}/unpublish`, {
                    method: 'POST',
                    headers: Object.assign({}, headers, { 'X-Action-ID': actionId }),
                    body: JSON.stringify({ action_id: actionId })
                });
                const data = await res.json();
                if (data.success) {
                    clearDirtyDraft();
                    showNotice('Lesson reverted to draft.');
                    loadLesson(window.currentLessonId);
                } else {
                    showNotice(data.error || 'Failed to revert lesson to draft', true);
                }
            });
        }

        // Initial Load
        if (window.currentLessonId > 0) {
            loadLesson(window.currentLessonId);
        }
    })();
    </script>
</body>
</html>

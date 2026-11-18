<?php
/**
 * RECONNECT Authoring Pipeline Admin Template
 *
 * Variables passed from ReconnectAuthoringController:
 * - $tree: array of courses, sections, and lessons
 * - $taxonomy: array of subjects, topics, and subtopics
 * - $activeLesson: (optional) active lesson data
 * - $previewData: (optional) student preview payload
 * - $isPreview: (optional) bool
 * - $title: string
 */

$version = function_exists('cnm_config') ? cnm_config('app.version', '1.1.0') : '1.1.0';
$themeCssUrl = plugins_url('assets/css/refocus-theme.css', dirname(__DIR__, 3) . '/cnm-dashboard.php');
$authCssUrl = plugins_url('assets/css/reconnect-authoring.css', dirname(__DIR__, 3) . '/cnm-dashboard.php');

$currentLessonId = isset($_GET['lesson_id']) ? (int) $_GET['lesson_id'] : (isset($activeLesson['id']) ? (int) $activeLesson['id'] : 0);
if ($currentLessonId <= 0 && !empty($tree[0]['sections'][0]['lessons'][0]['id'])) {
    $currentLessonId = (int) $tree[0]['sections'][0]['lessons'][0]['id'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo esc_html($title ?? 'RECONNECT — Authoring Pipeline'); ?></title>
    <link rel="stylesheet" href="<?php echo esc_url($themeCssUrl); ?>?ver=<?php echo esc_attr($version); ?>">
    <link rel="stylesheet" href="<?php echo esc_url($authCssUrl); ?>?ver=<?php echo esc_attr($version); ?>">
    <script>
        window.wpApiSettings = window.wpApiSettings || {};
        window.wpApiSettings.root = '<?php echo esc_url_raw(rest_url()); ?>';
        window.wpApiSettings.nonce = '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>';
        window.currentLessonId = <?php echo (int) $currentLessonId; ?>;
    </script>
</head>
<body class="cnm-dashboard-theme cnm-refocus-theme">
    <div class="cnm-authoring-container">
        <!-- Header -->
        <header class="cnm-authoring-header">
            <div class="cnm-authoring-header-left">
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
                <button type="button" class="cnm-btn-gold" id="btnPublishLesson">
                    Publish Lesson
                </button>
            </div>
        </header>

        <!-- Main Authoring Grid -->
        <div class="cnm-authoring-grid">
            <!-- Sidebar: Lesson Navigator & Validation Checklist -->
            <aside class="cnm-authoring-sidebar">
                <!-- Lesson Hierarchy Card -->
                <div class="cnm-auth-card">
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
                            <select id="newLessonSectionSelect" class="cnm-auth-select" style="min-height: 38px; padding: 6px 10px; font-size: 12.5px;">
                                <?php if (!empty($tree)): ?>
                                    <?php foreach ($tree as $c): ?>
                                        <optgroup label="<?php echo esc_attr($c['title']); ?>">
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
                            <input type="text" id="newLessonTitleInput" class="cnm-auth-input" placeholder="e.g. Parabolic Trajectory Geometry" style="min-height: 38px; padding: 6px 10px; font-size: 12.5px;">
                        </div>
                        <div style="display: flex; gap: 8px;">
                            <button type="button" class="cnm-btn-gold" id="btnSubmitNewLesson" style="padding: 6px 12px; min-height: 44px; font-size: 12px; flex: 1;">Create</button>
                            <button type="button" class="cnm-btn-secondary" id="btnCancelNewLesson" style="padding: 6px 12px; min-height: 44px; font-size: 12px;">Cancel</button>
                        </div>
                    </div>

                    <div class="cnm-auth-tree-list" id="curriculumTreeContainer">
                        <?php if (empty($tree)): ?>
                            <p style="color: #94A3B8; font-size: 13px;">No RECONNECT courses authored yet.</p>
                        <?php else: ?>
                            <?php foreach ($tree as $c): ?>
                                <div class="cnm-auth-tree-course">
                                    <div class="cnm-auth-tree-course-title"><?php echo esc_html($c['title']); ?></div>
                                    <?php foreach ($c['sections'] as $s): ?>
                                        <div class="cnm-auth-tree-section">
                                            <div class="cnm-auth-tree-section-title"><?php echo esc_html($s['title']); ?></div>
                                            <?php foreach ($s['lessons'] as $l): ?>
                                                <a href="#lesson-<?php echo (int) $l['id']; ?>"
                                                   class="cnm-auth-tree-lesson-item <?php echo (int)$l['id'] === $currentLessonId ? 'active' : ''; ?>"
                                                   data-lesson-id="<?php echo (int) $l['id']; ?>"
                                                   data-section-id="<?php echo (int) $s['id']; ?>">
                                                    <span class="cnm-auth-lesson-name"><?php echo esc_html($l['title']); ?></span>
                                                    <span class="cnm-authoring-badge <?php echo $l['status'] === 'published' ? 'badge-published' : 'badge-draft'; ?>" style="font-size: 10px; padding: 2px 6px;">
                                                        <?php echo esc_html(strtoupper($l['status'])); ?>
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

                <!-- Validation Gates Checklist Card -->
                <div class="cnm-auth-card" id="validationCard">
                    <div class="cnm-auth-card-title">
                        <span>Publishing Readiness Gates</span>
                        <span id="gatePassCountBadge" style="font-size: 12px; color: #F2B84B; font-weight: 700;">0/6</span>
                    </div>
                    <div id="validationGatesContainer">
                        <div class="cnm-auth-gate-item">
                            <span class="cnm-auth-gate-icon failed">&#10006;</span>
                            <div>
                                <div class="cnm-auth-gate-name">1. Concept Video &amp; Duration</div>
                                <div class="cnm-auth-gate-desc" id="gateDescVideo">Checking video reference...</div>
                            </div>
                        </div>
                        <div class="cnm-auth-gate-item">
                            <span class="cnm-auth-gate-icon failed">&#10006;</span>
                            <div>
                                <div class="cnm-auth-gate-name">2. Captions or Chapter Outline</div>
                                <div class="cnm-auth-gate-desc" id="gateDescCaptions">Checking captions...</div>
                            </div>
                        </div>
                        <div class="cnm-auth-gate-item">
                            <span class="cnm-auth-gate-icon failed">&#10006;</span>
                            <div>
                                <div class="cnm-auth-gate-name">3. Concept Visual or Formula Cards</div>
                                <div class="cnm-auth-gate-desc" id="gateDescVisuals">Checking visual/formulas...</div>
                            </div>
                        </div>
                        <div class="cnm-auth-gate-item">
                            <span class="cnm-auth-gate-icon failed">&#10006;</span>
                            <div>
                                <div class="cnm-auth-gate-name">4. Concept Check (Quiz)</div>
                                <div class="cnm-auth-gate-desc" id="gateDescCheckpoint">Checking questions...</div>
                            </div>
                        </div>
                        <div class="cnm-auth-gate-item">
                            <span class="cnm-auth-gate-icon failed">&#10006;</span>
                            <div>
                                <div class="cnm-auth-gate-name">5. Syllabus Subtopic ID</div>
                                <div class="cnm-auth-gate-desc" id="gateDescSubtopic">Checking subtopic mapping...</div>
                            </div>
                        </div>
                        <div class="cnm-auth-gate-item">
                            <span class="cnm-auth-gate-icon failed">&#10006;</span>
                            <div>
                                <div class="cnm-auth-gate-name">6. Canonical REINFORCE Link</div>
                                <div class="cnm-auth-gate-desc" id="gateDescPractice">Checking practice linkage...</div>
                            </div>
                        </div>
                    </div>
                    <div id="validationErrorsList" style="margin-top: 14px; padding: 10px; background: rgba(239,68,68,0.1); border: 1px solid rgba(239,68,68,0.25); border-radius: 8px; color: #F87171; font-size: 12px; display: none;"></div>
                </div>
            </aside>

            <!-- Editor Main Area -->
            <main class="cnm-authoring-main">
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

                <!-- Tabs -->
                <nav class="cnm-auth-tabs" aria-label="Authoring Sections">
                    <button type="button" class="cnm-auth-tab-btn active" data-tab="core">1. Core &amp; Taxonomy</button>
                    <button type="button" class="cnm-auth-tab-btn" data-tab="video">2. Video &amp; Captions</button>
                    <button type="button" class="cnm-auth-tab-btn" data-tab="visuals">3. Visuals &amp; Formulas</button>
                    <button type="button" class="cnm-auth-tab-btn" data-tab="handbook">4. Concept Handbook</button>
                    <button type="button" class="cnm-auth-tab-btn" data-tab="pee">5. Predict-Explore-Explain</button>
                    <button type="button" class="cnm-auth-tab-btn" data-tab="checkpoint">6. Concept Check</button>
                    <button type="button" class="cnm-auth-tab-btn" data-tab="preview">7. Live Preview</button>
                </nav>

                <!-- Notification Bar -->
                <div id="authoringNotice" style="display: none; padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-size: 13px;"></div>

                <!-- Tab 1: Core Metadata & Taxonomy -->
                <section class="cnm-auth-tab-pane" id="tabPane-core">
                    <div class="cnm-auth-card">
                        <div class="cnm-auth-card-title">Lesson Metadata &amp; Taxonomy</div>
                        <form id="formLessonCore">
                            <div class="cnm-auth-form-group">
                                <label class="cnm-auth-label" for="inputLessonTitle">Lesson Title *</label>
                                <input type="text" id="inputLessonTitle" class="cnm-auth-input" placeholder="e.g. Projectile Motion: Parabolic Trajectory Proof" required>
                            </div>
                            <div class="cnm-auth-form-group">
                                <label class="cnm-auth-label" for="inputLessonSlug">URL Slug</label>
                                <input type="text" id="inputLessonSlug" class="cnm-auth-input" placeholder="e.g. projectile-motion-parabolic-trajectory">
                            </div>
                            <div class="cnm-auth-form-group">
                                <label class="cnm-auth-label" for="inputLessonContent">Lesson Notes / Overview</label>
                                <textarea id="inputLessonContent" class="cnm-auth-textarea" placeholder="Detailed conceptual introduction or summary for students..."></textarea>
                            </div>

                            <div class="cnm-auth-grid-2col">
                                <div class="cnm-auth-form-group">
                                    <label class="cnm-auth-label" for="selectSubTopic">Syllabus Subtopic (sub_topic_id) *</label>
                                    <select id="selectSubTopic" class="cnm-auth-select">
                                        <option value="">-- Select Subtopic --</option>
                                        <?php if (!empty($taxonomy)): ?>
                                            <?php foreach ($taxonomy as $subj): ?>
                                                <optgroup label="<?php echo esc_attr($subj['name']); ?>">
                                                    <?php foreach ($subj['topics'] as $top): ?>
                                                        <?php foreach ($top['subtopics'] as $sub): ?>
                                                            <option value="<?php echo (int) $sub['sub_topic_id']; ?>">
                                                                <?php echo esc_html($top['topic_name'] . ' &gt; ' . $sub['sub_topic_name']); ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    <?php endforeach; ?>
                                                </optgroup>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </select>
                                    <div class="cnm-auth-help">Maps lesson to authoritative NEET/JEE syllabus index.</div>
                                </div>
                                <div class="cnm-auth-form-group">
                                    <label class="cnm-auth-label" for="selectLinkedPractice">Canonical Linked REINFORCE Practice Lesson *</label>
                                    <select id="selectLinkedPractice" class="cnm-auth-select">
                                        <option value="">-- None (Required for Publishing) --</option>
                                    </select>
                                    <div class="cnm-auth-help">Explicit 1-to-1 handoff into problem solving (must be published).</div>
                                </div>
                            </div>

                            <button type="submit" class="cnm-btn-gold" id="btnSaveCore">Save Lesson Details</button>
                        </form>
                    </div>
                </section>

                <!-- Tab 2: Video & Captions -->
                <section class="cnm-auth-tab-pane" id="tabPane-video" style="display: none;">
                    <div class="cnm-auth-card">
                        <div class="cnm-auth-card-title">Concept Video &amp; Timestamps</div>
                        <form id="formLessonMedia">
                            <div class="cnm-auth-form-group">
                                <label class="cnm-auth-label" for="inputVideoUrl">Video Reference / Stream URL *</label>
                                <input type="text" id="inputVideoUrl" class="cnm-auth-input" placeholder="https://cdn.example.com/videos/kinematics-01.mp4">
                                <div class="cnm-auth-help">Supports MP4, HLS (.m3u8), or fixture video references.</div>
                            </div>
                            <div class="cnm-auth-form-group">
                                <label class="cnm-auth-label" for="inputDuration">Duration (Seconds) *</label>
                                <input type="number" id="inputDuration" class="cnm-auth-input" placeholder="e.g. 720 (12 minutes)" min="1">
                            </div>
                            <div class="cnm-auth-form-group">
                                <label class="cnm-auth-label" for="inputCaptionsUrl">Captions File URL (.vtt / .srt) *</label>
                                <input type="text" id="inputCaptionsUrl" class="cnm-auth-input" placeholder="https://cdn.example.com/captions/kinematics-01.vtt">
                                <div class="cnm-auth-help">Required for learning accessibility.</div>
                            </div>
                            <button type="submit" class="cnm-btn-gold" id="btnSaveMedia">Save Video Settings</button>
                        </form>
                    </div>
                </section>

                <!-- Tab 3: Concept Visuals & Formula Cards -->
                <section class="cnm-auth-tab-pane" id="tabPane-visuals" style="display: none;">
                    <!-- Concept Visuals -->
                    <div class="cnm-auth-card">
                        <div class="cnm-auth-card-title">
                            <span>Concept Visuals &amp; Diagrams</span>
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
                            <span>Formula Cards (with Validity Conditions)</span>
                            <button type="button" class="cnm-btn-secondary" id="btnAddFormulaBtn" style="padding: 8px 14px; min-height: 44px; min-width: 44px; font-size: 12.5px;">
                                + Add Formula
                            </button>
                        </div>
                        <p style="color: #94A3B8; font-size: 12.5px; margin-top: -8px;">
                            NEET/JEE trap prevention: Every formula must specify its validity bounds and when NOT to use it.
                        </p>
                        <div id="formulasListContainer">
                            <p style="color: #94A3B8; font-size: 13px;">No formula cards defined yet.</p>
                        </div>
                        <button type="button" class="cnm-btn-gold" id="btnSaveFormulas">Save Formula Cards</button>
                    </div>
                </section>

                <!-- Tab 4: Concept Handbook -->
                <section class="cnm-auth-tab-pane" id="tabPane-handbook" style="display: none;">
                    <div class="cnm-auth-card">
                        <div class="cnm-auth-card-title">
                            <span>Concept Handbook &amp; Study Notes</span>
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
                        <button type="button" class="cnm-btn-gold" id="btnSaveHandbook">Save Handbook Sections</button>
                    </div>
                </section>

                <!-- Tab 5: Predict-Explore-Explain (PEE) -->
                <section class="cnm-auth-tab-pane" id="tabPane-pee" style="display: none;">
                    <div class="cnm-auth-card">
                        <div class="cnm-auth-card-title">Predict-Explore-Explain Specification</div>
                        <p style="color: #94A3B8; font-size: 12.5px; margin-top: -8px;">
                            Engage active mental modeling: ask student to predict before revealing the outcome.
                        </p>
                        <form id="formPeeSpec">
                            <div class="cnm-auth-form-group">
                                <label class="cnm-auth-label" for="inputPeePrompt">Prediction Prompt</label>
                                <textarea id="inputPeePrompt" class="cnm-auth-textarea" placeholder="e.g. If launch angle increases from 30° to 60° at identical initial speed, what happens to the flight time and maximum height?"></textarea>
                            </div>
                            <div class="cnm-auth-form-group">
                                <label class="cnm-auth-label" for="inputPeeExpected">Expected Observations</label>
                                <textarea id="inputPeeExpected" class="cnm-auth-textarea" placeholder="e.g. Flight time increases by factor of √3; maximum height triples; horizontal range is identical."></textarea>
                            </div>
                            <div class="cnm-auth-form-group">
                                <label class="cnm-auth-label" for="inputPeeExplanation">First-Principles Explanation</label>
                                <textarea id="inputPeeExplanation" class="cnm-auth-textarea" placeholder="e.g. Because vertical component vy = v*sin(θ) determines time of flight T = 2vy/g..."></textarea>
                            </div>
                            <button type="submit" class="cnm-btn-gold" id="btnSavePee">Save PEE Specification</button>
                        </form>
                    </div>
                </section>

                <!-- Tab 6: Concept Check (Checkpoint) -->
                <section class="cnm-auth-tab-pane" id="tabPane-checkpoint" style="display: none;">
                    <div class="cnm-auth-card">
                        <div class="cnm-auth-card-title">
                            <span>Concept Check Questions (Understanding Verification)</span>
                            <button type="button" class="cnm-btn-secondary" id="btnAddQuestionBtn" style="padding: 8px 14px; min-height: 44px; min-width: 44px; font-size: 12.5px;">
                                + Add Question
                            </button>
                        </div>
                        <div id="checkpointQuestionsContainer">
                            <p style="color: #94A3B8; font-size: 13px;">No concept check questions authored yet.</p>
                        </div>
                        <button type="button" class="cnm-btn-gold" id="btnSaveCheckpoint">Save Concept Check</button>
                    </div>
                </section>

                <!-- Tab 7: Live Student Preview Simulator -->
                <section class="cnm-auth-tab-pane" id="tabPane-preview" style="display: none;">
                    <div class="cnm-auth-card">
                        <div class="cnm-auth-card-title">
                            <span>Student Experience Simulator</span>
                            <div>
                                <label style="font-size: 12.5px; color: #CBD5E1; margin-right: 8px;">View Mode:</label>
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

        // Tab Switching
        document.querySelectorAll('.cnm-auth-tab-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                const targetTab = this.dataset.tab;
                if (targetTab !== 'preview') {
                    activeTabBeforePreview = targetTab;
                }
                switchTab(targetTab);
            });
        });

        function switchTab(tabName) {
            document.querySelectorAll('.cnm-auth-tab-btn').forEach(b => b.classList.remove('active'));
            document.querySelectorAll('.cnm-auth-tab-pane').forEach(p => p.style.display = 'none');
            const targetBtn = document.querySelector(`.cnm-auth-tab-btn[data-tab="${tabName}"]`);
            if (targetBtn) targetBtn.classList.add('active');
            const targetPane = document.getElementById('tabPane-' + tabName);
            if (targetPane) targetPane.style.display = 'block';

            if (tabName === 'preview') {
                renderLivePreview();
            }
        }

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
            setTimeout(() => { bar.style.display = 'none'; }, 4000);
        }

        // LocalStorage Dirty Draft Recovery
        function getStorageKey() {
            return 'cnm_reconnect_draft_' + window.currentLessonId;
        }

        function saveDirtyDraft() {
            if (!window.currentLessonId) return;
            rotateActionId();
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
         'inputVideoUrl', 'inputDuration', 'inputCaptionsUrl', 'inputHandbookTitle',
         'inputPeePrompt', 'inputPeeExpected', 'inputPeeExplanation'].forEach(id => {
            const el = document.getElementById(id);
            if (el) {
                el.addEventListener('input', saveDirtyDraft);
                el.addEventListener('change', saveDirtyDraft);
            }
        });

        // Restore Draft Button (restores all fields including linked_practice_lesson_id)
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

        // Tree navigation click wiring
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
            container.innerHTML = tree.map(c => `
                <div class="cnm-auth-tree-course">
                    <div class="cnm-auth-tree-course-title">${escHtml(c.title)}</div>
                    ${(c.sections || []).map(s => `
                        <div class="cnm-auth-tree-section">
                            <div class="cnm-auth-tree-section-title">${escHtml(s.title)}</div>
                            ${(s.lessons || []).map(l => `
                                <a href="#lesson-${l.id}"
                                   class="cnm-auth-tree-lesson-item ${l.id === window.currentLessonId ? 'active' : ''}"
                                   data-lesson-id="${l.id}"
                                   data-section-id="${s.id}">
                                    <span class="cnm-auth-lesson-name">${escHtml(l.title)}</span>
                                    <span class="cnm-authoring-badge ${l.status === 'published' ? 'badge-published' : 'badge-draft'}" style="font-size: 10px; padding: 2px 6px;">
                                        ${escHtml(String(l.status || 'draft').toUpperCase())}
                                    </span>
                                </a>
                            `).join('')}
                        </div>
                    `).join('')}
                </div>
            `).join('');
            attachTreeListeners();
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
                loadPracticeCandidates(currentLessonData.sub_topic_id);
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

            // Status badge
            const badge = document.getElementById('lessonStatusBadge');
            badge.textContent = (l.status || 'draft').toUpperCase();
            badge.className = 'cnm-authoring-badge ' + (l.status === 'published' ? 'badge-published' : 'badge-draft');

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
        }

        function updateValidationUI(val) {
            if (!val || !val.gates) return;
            const gates = val.gates;

            const updateGate = (descId, gate) => {
                const desc = document.getElementById(descId);
                if (!desc) return;
                const icon = desc.parentElement.previousElementSibling;
                if (gate && gate.passed) {
                    icon.className = 'cnm-auth-gate-icon passed';
                    icon.innerHTML = '&#10004;';
                } else {
                    icon.className = 'cnm-auth-gate-icon failed';
                    icon.innerHTML = '&#10006;';
                }
                desc.textContent = gate ? gate.detail : 'Gate pending';
            };

            if (gates.video) updateGate('gateDescVideo', gates.video);
            if (gates.captions_outline) updateGate('gateDescCaptions', gates.captions_outline);
            if (gates.concept_support) updateGate('gateDescVisuals', gates.concept_support);
            if (gates.checkpoint) updateGate('gateDescCheckpoint', gates.checkpoint);
            if (gates.subtopic) updateGate('gateDescSubtopic', gates.subtopic);
            if (gates.linked_practice) updateGate('gateDescPractice', gates.linked_practice);

            const passedCount = Object.values(gates).filter(g => g.passed).length;
            document.getElementById('gatePassCountBadge').textContent = `${passedCount}/6`;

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

        // Render Formula Cards (with inline in-place rename support)
        function renderFormulaCards() {
            const container = document.getElementById('formulasListContainer');
            if (!formulaCardsList.length) {
                container.innerHTML = '<p style="color: #94A3B8; font-size: 13px;">No formula cards defined yet.</p>';
                return;
            }
            container.innerHTML = formulaCardsList.map((fc, i) => `
                <div class="cnm-auth-item-card" data-idx="${i}">
                    <div class="cnm-auth-item-card-header">
                        <input type="text" class="cnm-auth-input fc-title-input" data-idx="${i}" value="${escHtml(fc.title || 'Formula ' + (i + 1))}" style="min-height: 38px; width: 60%; font-size: 13px; font-weight: 600;">
                        <span style="font-size: 11px; color: #94A3B8;">ID: ${escHtml(fc.id || 'fc_' + (i + 1))}</span>
                        <button type="button" class="cnm-btn-secondary btn-del-fc" data-idx="${i}" style="padding: 6px 12px; min-height: 44px; min-width: 44px; font-size: 12px;">Remove</button>
                    </div>
                    <div class="cnm-auth-form-group" style="margin-bottom: 8px;">
                        <label class="cnm-auth-label" style="font-size: 11.5px;">Formula LaTeX / Equation *</label>
                        <input type="text" class="cnm-auth-input fc-formula-input" data-idx="${i}" value="${escHtml(fc.formula || '')}" style="font-family: monospace; color: #F2B84B; min-height: 38px;">
                    </div>
                    <div class="cnm-auth-grid-2col">
                        <div class="cnm-auth-form-group" style="margin-bottom: 6px;">
                            <label class="cnm-auth-label" style="font-size: 11.5px;">Validity Conditions *</label>
                            <input type="text" class="cnm-auth-input fc-cond-input" data-idx="${i}" value="${escHtml(fc.conditions || '')}" placeholder="e.g. Uniform g, flat ground" style="min-height: 38px;">
                        </div>
                        <div class="cnm-auth-form-group" style="margin-bottom: 6px;">
                            <label class="cnm-auth-label" style="font-size: 11.5px;">Caveats / Don't Use When</label>
                            <input type="text" class="cnm-auth-input fc-caveat-input" data-idx="${i}" value="${escHtml(fc.caveats || '')}" placeholder="e.g. Non-zero air drag" style="min-height: 38px;">
                        </div>
                    </div>
                </div>
            `).join('');

            // In-place edits update array & local draft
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

        // Add Formula Button (inline addition)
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

        // Render Visuals List (with in-place rename support)
        function renderVisualsList() {
            const container = document.getElementById('visualsListContainer');
            if (!visualsList.length) {
                container.innerHTML = '<p style="color: #94A3B8; font-size: 13px;">No concept visuals attached yet.</p>';
                return;
            }
            container.innerHTML = visualsList.map((v, i) => `
                <div class="cnm-auth-item-card" data-idx="${i}">
                    <div class="cnm-auth-item-card-header">
                        <input type="text" class="cnm-auth-input vis-title-input" data-idx="${i}" value="${escHtml(v.title || 'Concept Visual')}" style="min-height: 38px; width: 60%; font-size: 13px; font-weight: 600;">
                        <span style="font-size: 11px; color: #94A3B8;">ID: ${escHtml(v.id)}</span>
                        <button type="button" class="cnm-btn-secondary btn-del-vis" data-id="${escHtml(v.id)}" style="padding: 6px 12px; min-height: 44px; min-width: 44px; font-size: 12px;">Delete</button>
                    </div>
                    <div class="cnm-auth-form-group" style="margin-bottom: 8px;">
                        <label class="cnm-auth-label" style="font-size: 11.5px;">Image / SVG URL</label>
                        <input type="text" class="cnm-auth-input vis-url-input" data-idx="${i}" value="${escHtml(v.url || '')}" style="min-height: 38px;">
                    </div>
                    <div class="cnm-auth-form-group" style="margin-bottom: 4px;">
                        <label class="cnm-auth-label" style="font-size: 11.5px;">Caption / Concept Breakdown</label>
                        <input type="text" class="cnm-auth-input vis-caption-input" data-idx="${i}" value="${escHtml(v.caption || '')}" style="min-height: 38px;">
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

        // Add Visual Button (inline addition)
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

        // Render Handbook Sections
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
                        <input type="text" class="cnm-auth-input hb-title-input" data-idx="${i}" value="${escHtml(sec.title || 'Section ' + (i + 1))}" style="min-height: 38px; width: 60%; font-size: 13px; font-weight: 600;">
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

        // Render Checkpoint Questions (with in-place rename support)
        function renderCheckpointQuestions() {
            const container = document.getElementById('checkpointQuestionsContainer');
            if (!checkpointQuestionsList.length) {
                container.innerHTML = '<p style="color: #94A3B8; font-size: 13px;">No concept check questions authored yet.</p>';
                return;
            }
            container.innerHTML = checkpointQuestionsList.map((q, i) => `
                <div class="cnm-auth-item-card" data-idx="${i}">
                    <div class="cnm-auth-item-card-header">
                        <input type="text" class="cnm-auth-input chk-prompt-input" data-idx="${i}" value="${escHtml(q.question_text || 'Question ' + (i + 1))}" style="min-height: 38px; width: 65%; font-size: 13px; font-weight: 600;">
                        <span style="font-size: 11px; color: #94A3B8;">ID: ${escHtml(String(q.id || 'new'))}</span>
                        <button type="button" class="cnm-btn-secondary btn-del-chk" data-idx="${i}" style="padding: 6px 12px; min-height: 44px; min-width: 44px; font-size: 12px;">Remove</button>
                    </div>
                    <div class="cnm-auth-form-group" style="margin-bottom: 6px;">
                        <label class="cnm-auth-label" style="font-size: 11.5px;">First-Principles Explanation *</label>
                        <input type="text" class="cnm-auth-input chk-expl-input" data-idx="${i}" value="${escHtml(q.explanation || '')}" style="min-height: 38px;">
                    </div>
                    <div class="cnm-auth-form-group" style="margin-bottom: 4px;">
                        <label class="cnm-auth-label" style="font-size: 11.5px;">Correct Choice ID: <strong style="color: #4ADE80;">${escHtml(q.correct_choice_id || 'c1')}</strong></label>
                    </div>
                </div>
            `).join('');

            container.querySelectorAll('.chk-prompt-input').forEach(inp => {
                inp.addEventListener('input', function() {
                    checkpointQuestionsList[parseInt(this.dataset.idx, 10)].question_text = this.value;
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

        // Add Question Button (inline addition)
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
            const body = {
                action_id: actionId,
                title: document.getElementById('inputLessonTitle').value,
                slug: document.getElementById('inputLessonSlug').value,
                content: document.getElementById('inputLessonContent').value,
                sub_topic_id: document.getElementById('selectSubTopic').value || null,
                linked_practice_lesson_id: document.getElementById('selectLinkedPractice').value || null
            };
            const res = await fetch(`${root}/lessons/${window.currentLessonId}`, {
                method: 'POST',
                headers: Object.assign({}, headers, { 'X-Action-ID': actionId }),
                body: JSON.stringify(body)
            });
            const data = await res.json();
            if (data.success) {
                clearDirtyDraft();
                showNotice('Lesson core details saved');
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

        // Publish Lesson Button
        document.getElementById('btnPublishLesson').addEventListener('click', async function() {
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
        });

        // Initial Load
        if (window.currentLessonId > 0) {
            loadLesson(window.currentLessonId);
        }
    })();
    </script>
</body>
</html>

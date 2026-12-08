<?php
/**
 * Partial: RECONNECT Authoring Studio Context Bar, Tabs Nav, Tab 1 (Core), and Tab 2 (Video & Captions).
 *
 * @var int    $currentLessonId
 * @var string $initialCourseTitle
 * @var string $initialSectionTitle
 * @var string $initialLessonTitle
 * @var array  $taxonomy
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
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
<div id="dirtyDraftRecoveryBanner" class="cnm-auth-draft-recovery cnm-u-hidden">
    <div class="cnm-auth-draft-recovery-text">
        <strong>Unsaved Local Draft Recovered:</strong> You have uncommitted changes from this browser (<span id="draftSavedTimestamp">recently</span>).
    </div>
    <div class="cnm-auth-draft-recovery-actions">
        <button type="button" class="cnm-btn-gold cnm-pad-btn-sm cnm-fs-sm" id="btnRestoreDraft">Restore Draft</button>
        <button type="button" class="cnm-btn-secondary cnm-pad-btn-sm cnm-fs-sm" id="btnDiscardDraft">Discard</button>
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
<div id="authoringNotice" role="status" aria-live="polite" class="cnm-u-hidden cnm-pad-card-sm cnm-radius-ctrl cnm-u-mb-4 cnm-fs-md"></div>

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
                    <div class="cnm-u-flex cnm-u-gap-2 cnm-u-items-center">
                        <input type="text" id="inputLessonSlug" class="cnm-auth-input cnm-flex-auto" placeholder="e.g. projectile-motion-parabolic-trajectory">
                        <button type="button" id="btnAutoGenerateSlug" class="cnm-auth-quick-chip cnm-u-shrink-0 cnm-nowrap">Auto-Slug</button>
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
                            <label class="cnm-auth-label cnm-mb-1" for="inputChapterSequence">Chapter Sequence Order (1..N)</label>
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
<section class="cnm-auth-tab-pane cnm-u-hidden" id="tabPane-video">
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
                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-mb-2">
                    <label class="cnm-auth-label cnm-u-mb-0" for="inputDuration">Gate 1B: Duration (Seconds) *</label>
                    <span id="durationFormattedReadout" class="cnm-fs-sm cnm-u-font-bold cnm-u-text-gold">00:00</span>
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

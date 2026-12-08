<?php
/**
 * Partial: RECONNECT Catalogue Concept Library, Revisit & Doubts Secondary Tabs
 */
if (!defined('ABSPATH')) {
    return;
}
?>
<!-- TAB 2: CONCEPT LIBRARY (With Honest No-Results State per Board 4) -->
<div id="cnm-reconnect-tab-library" class="cnm-reconnect-tab-panel cnm-u-hidden">
    <div class="title-row cnm-u-mb-5">
        <div>
            <div class="eyebrow cnm-u-text-gold cnm-fs-sm cnm-u-font-bold cnm-tracking-widest cnm-uppercase cnm-u-mb-1">CNM RECONNECT</div>
            <h2 class="cnm-fs-3xl cnm-fw-extrabold cnm-mb-2">Concept Library</h2>
            <p class="cnm-text-secondary cnm-u-m-0 cnm-fs-base">Find an explanation across your accessible subjects and chapters.</p>
        </div>
    </div>
    <div class="cnm-u-flex cnm-u-gap-3 cnm-u-mb-5 cnm-u-flex-wrap">
        <div class="cnm-relative cnm-flex-1 cnm-min-w-md">
            <span class="cnm-absolute cnm-left-sm cnm-top-0 cnm-transition-transform cnm-u-color-muted cnm-pointer-none">
                <?php echo $renderReconnectSvg('search'); ?>
            </span>
            <input type="search" id="cnm-library-search-input" placeholder="Search concept or chapter..." aria-label="Search concept library" class="cnm-u-w-full cnm-box-border cnm-bg-card cnm-u-color-primary cnm-border cnm-radius-md cnm-pad-card-sm cnm-fs-base cnm-min-h-touch">
        </div>
        <select id="cnm-library-subject-filter" aria-label="Filter by subject" class="cnm-bg-card cnm-u-color-primary cnm-border cnm-radius-md cnm-pad-card-sm cnm-fs-base cnm-min-h-touch">
            <option value="all">All subjects</option>
            <?php foreach ($subjectMap as $sKey => $sInfo): ?>
                <option value="<?php echo esc_attr(strtolower($sInfo['name'] ?? '')); ?>"><?php echo esc_html($sInfo['name'] ?? ''); ?></option>
            <?php endforeach; ?>
        </select>
    </div>

    <div id="cnm-library-results-list" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-3">
        <?php foreach ($allConcepts as $concept): ?>
            <div class="card cnm-library-concept-row cnm-pad-card cnm-bg-card cnm-border cnm-radius-md cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-gap-3 cnm-u-flex-wrap" data-title="<?php echo esc_attr(strtolower($concept['lesson_title'] . ' ' . $concept['chapter_title'])); ?>" data-subject="<?php echo esc_attr(strtolower($concept['subject_name'])); ?>">
                <div>
                    <div class="cnm-fs-sm cnm-u-text-gold cnm-u-font-semi cnm-u-mb-1"><?php echo esc_html($concept['subject_name'] . ' · ' . $concept['chapter_title']); ?></div>
                    <strong class="cnm-fs-lg cnm-u-color-primary"><?php echo esc_html($concept['lesson_title']); ?></strong>
                    <span class="mini cnm-ml-2 cnm-text-secondary"><?php echo esc_html($formatMmSs($concept['duration'])); ?></span>
                </div>
                <a href="<?php echo esc_url(site_url('/dashboard/courses/lesson/' . $concept['lesson_id'])); ?>" class="btn primary cnm-u-minh-44 cnm-pad-btn cnm-u-iflex cnm-u-items-center cnm-gap-2">
                    <?php echo $renderReconnectSvg('play'); ?> Open lesson
                </a>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Honest No-Results State (Matches Approved Board 4) -->
    <div id="cnm-library-no-results" class="card" style="display: <?php echo empty($allConcepts) ? 'block' : 'none'; ?>; text-align: center; padding: 48px 24px; background: #111A2B; border: 1px solid #2B3B52; border-radius: 14px; margin-top: 14px;">
        <div class="cnm-fs-4xl cnm-mb-2 cnm-u-text-info cnm-u-iflex cnm-u-items-center cnm-u-justify-center">
            <?php echo $renderReconnectSvg('search'); ?>
        </div>
        <h3 class="cnm-mb-2 cnm-u-color-primary cnm-fs-xl">No resources match.</h3>
        <p class="mini cnm-mb-5 cnm-text-secondary">Try a different keyword or clear the filters.</p>
        <div class="cnm-u-flex cnm-u-flex-col cnm-gap-2 cnm-max-w-xs cnm-mx-auto">
            <button type="button" id="cnm-btn-clear-library-filters" class="btn primary cnm-u-w-full cnm-u-justify-center cnm-u-minh-44 cnm-u-font-bold">Clear filters</button>
            <button type="button" id="cnm-btn-edit-library-search" class="btn cnm-u-w-full cnm-u-justify-center cnm-u-minh-44">Edit search</button>
            <?php if (!empty($chapterMapUrl)): ?>
                <a href="<?php echo esc_url($chapterMapUrl); ?>" class="cnm-u-text-info cnm-fs-md cnm-no-underline cnm-mt-2">Browse chapters &rarr;</a>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- TAB 3: MY REVISIT LIST -->
<div id="cnm-reconnect-tab-revisit" class="cnm-reconnect-tab-panel cnm-u-hidden">
    <div class="title-row cnm-u-mb-5">
        <div>
            <div class="eyebrow cnm-u-text-gold cnm-fs-sm cnm-u-font-bold cnm-tracking-widest cnm-uppercase cnm-u-mb-1">CNM RECONNECT</div>
            <h2 class="cnm-fs-3xl cnm-fw-extrabold cnm-mb-2">My Revisit List</h2>
            <p class="cnm-text-secondary cnm-u-m-0 cnm-fs-base">Timestamped moments and concept references you saved for revision.</p>
        </div>
    </div>
    <?php if ($bookmarksStatus === 'unavailable'): ?>
        <div class="card cnm-p-6 cnm-bg-gold-soft cnm-border-warning cnm-radius-md cnm-u-text-warning">
            Saved revisit moments temporarily unavailable.
        </div>
    <?php elseif (empty($recentBookmarks)): ?>
        <div class="card cnm-pad-card-lg cnm-u-text-center cnm-bg-card cnm-border cnm-radius-lg">
            <h3 class="cnm-mb-2">No saved moments yet</h3>
            <p class="mini cnm-u-m-0 cnm-text-secondary">Use "Save moment" while watching any concept lesson to bookmark exact timestamps for quick revision.</p>
        </div>
    <?php else: ?>
        <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-3">
            <?php foreach ($recentBookmarks as $bm):
                $bmSec = (int) ($bm['timestamp_seconds'] ?? 0);
                $bmUrl = site_url('/dashboard/courses/lesson/' . (int) $bm['lesson_id'] . '?t=' . $bmSec);
                $bmDisplayTitle = trim((string) ($bm['display_title'] ?? ''));
                if ($bmDisplayTitle === '') {
                    $bmDisplayTitle = $cleanRcxLabel((string) ($bm['title'] ?? ''), 'Saved moment');
                }
                $bmCourseClean = $cleanRcxLabel((string) ($bm['course_title'] ?? 'Course'), 'Concept Course');
                $bmLessonClean = $cleanRcxLabel((string) ($bm['lesson_title'] ?? 'Lesson'), 'Concept Lesson');
            ?>
                <div class="card cnm-pad-card cnm-bg-card cnm-border cnm-radius-md cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-gap-3 cnm-u-flex-wrap">
                    <div>
                        <div class="cnm-fs-sm cnm-u-text-gold cnm-u-font-semi cnm-u-mb-1"><?php echo esc_html($bmCourseClean . ' · ' . $bmLessonClean); ?></div>
                        <strong class="cnm-fs-lg cnm-u-color-primary"><?php echo esc_html($bmDisplayTitle); ?></strong>
                        <span class="tag gold cnm-rcx-tabular cnm-ml-2"><?php echo esc_html($formatMmSs($bmSec)); ?></span>
                    </div>
                    <a href="<?php echo esc_url($bmUrl); ?>" class="btn primary cnm-u-minh-44 cnm-pad-btn cnm-u-iflex cnm-u-items-center cnm-gap-2">
                        <?php echo $renderReconnectSvg('play'); ?> Open at <?php echo esc_html($formatMmSs($bmSec)); ?> &rsaquo;
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php if (empty($isParentReadOnly)): ?>
<!-- TAB 4: DOUBTS -->
<div id="cnm-reconnect-tab-doubts" class="cnm-reconnect-tab-panel cnm-u-hidden">
    <div class="title-row cnm-u-mb-5">
        <div>
            <div class="eyebrow cnm-u-text-gold cnm-fs-sm cnm-u-font-bold cnm-tracking-widest cnm-uppercase cnm-u-mb-1">CNM RECONNECT</div>
            <h2 class="cnm-fs-3xl cnm-fw-extrabold cnm-mb-2">Your Timestamped Doubts</h2>
            <p class="cnm-text-secondary cnm-u-m-0 cnm-fs-base">Questions linked to exact moments in your concept lectures.</p>
        </div>
    </div>
    <?php if ($doubtsStatus === 'unavailable'): ?>
        <div class="card cnm-p-6 cnm-bg-gold-soft cnm-border-warning cnm-radius-md cnm-u-text-warning">
            Recent doubts temporarily unavailable.
        </div>
    <?php elseif (empty($recentDoubts)): ?>
        <div class="card cnm-pad-card-lg cnm-u-text-center cnm-bg-card cnm-border cnm-radius-lg">
            <h3 class="cnm-mb-2">No doubts recorded yet</h3>
            <p class="mini cnm-u-m-0 cnm-text-secondary">Click "Ask about this moment" in any concept lecture to capture the exact video timestamp with your question.</p>
        </div>
    <?php else: ?>
        <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-3">
            <?php foreach ($recentDoubts as $dt):
                $dtSec = (int) ($dt['timestamp_seconds'] ?? 0);
                $dtUrl = site_url('/dashboard/courses/lesson/' . (int) $dt['lesson_id'] . '?t=' . $dtSec . '&open_drawer=doubts');
                $dtStatus = strtolower((string) ($dt['status'] ?? 'submitted'));
                $dtRawText = trim((string) ($dt['title'] ?? ''));
                if ($dtRawText === '') {
                    $dtRawText = trim((string) ($dt['content'] ?? ''));
                }
                if ($dtRawText === '') {
                    $dtRawText = trim((string) ($dt['question_text'] ?? ''));
                }
                $dtDisplayText = $cleanRcxLabel($dtRawText, 'Concept doubt');
                $dtCourseClean = $cleanRcxLabel((string) ($dt['course_title'] ?? 'Course'), 'Concept Course');
                $dtLessonClean = $cleanRcxLabel((string) ($dt['lesson_title'] ?? 'Lesson'), 'Concept Lesson');
            ?>
                <div class="card cnm-pad-card cnm-bg-card cnm-border cnm-radius-md cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-gap-3 cnm-u-flex-wrap">
                    <div>
                        <div class="cnm-fs-sm cnm-text-secondary cnm-u-mb-1"><?php echo esc_html($dtCourseClean . ' · ' . $dtLessonClean); ?> &middot; <strong class="cnm-rcx-tabular cnm-u-text-gold"><?php echo esc_html($formatMmSs($dtSec)); ?></strong></div>
                        <strong class="cnm-fs-body cnm-u-color-primary"><?php echo esc_html($dtDisplayText); ?></strong>
                        <span class="tag <?php echo $dtStatus === 'resolved' ? 'green' : ($dtStatus === 'answered' ? 'gold' : ''); ?> cnm-ml-2"><?php echo esc_html(ucfirst($dtStatus)); ?></span>
                    </div>
                    <a href="<?php echo esc_url($dtUrl); ?>" class="btn cnm-u-minh-44 cnm-pad-btn">Open in lesson &rsaquo;</a>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>

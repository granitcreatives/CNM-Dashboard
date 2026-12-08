<?php
/**
 * RECONNECT v1 Slice 5B — My Revisit List (Student View)
 *
 * Calm, trustworthy personal revisit list combining:
 * - Saved video moments, concept visuals, formula charts, and handbook sections (`wp_cnm_lesson_bookmarks`)
 * - Student self-reported Still unclear concepts (`wp_cnm_universal_tool_states`)
 * - Checks to revisit (`wp_cnm_checkpoint_attempts` + `wp_cnm_review_items` scheduling)
 */
declare(strict_types=1);

$revPayload = is_array($revisit ?? null) ? $revisit : [];
$revStatus = (string) ($revisit_status ?? 'ok');
$revState = ($revStatus === 'query_failure') ? 'query_failure' : (string) ($revPayload['state'] ?? 'empty_list');

$items = is_array($revPayload['items'] ?? null) ? $revPayload['items'] : [];
$allItems = is_array($revPayload['all_items'] ?? null) ? $revPayload['all_items'] : [];
$subjects = is_array($revPayload['subjects'] ?? null) ? $revPayload['subjects'] : [];
$categoryCounts = is_array($revPayload['category_counts'] ?? null)
    ? $revPayload['category_counts']
    : ['all' => 0, 'saved' => 0, 'unclear' => 0, 'checks' => 0];
$unfilteredCounts = is_array($revPayload['unfiltered_category_counts'] ?? null)
    ? $revPayload['unfiltered_category_counts']
    : $categoryCounts;

$totalUnfiltered = (int) ($revPayload['total_unfiltered'] ?? count($allItems));
$filteredCount = (int) ($revPayload['filtered_count'] ?? count($items));
$unavailableCount = (int) ($revPayload['unavailable_items_count'] ?? 0);
$granularityNote = isset($revPayload['curriculum_granularity_note']) && is_string($revPayload['curriculum_granularity_note'])
    ? trim($revPayload['curriculum_granularity_note'])
    : '';

$activeFilters = is_array($revPayload['active_filters'] ?? null) ? $revPayload['active_filters'] : [];
$activeCategory = strtolower(trim((string) ($activeFilters['category'] ?? 'all')));
if (!in_array($activeCategory, ['all', 'saved', 'unclear', 'checks'], true)) {
    $activeCategory = 'all';
}
$activeSubject = strtolower(trim((string) ($activeFilters['subject'] ?? 'all')));
if ($activeSubject === '') {
    $activeSubject = 'all';
}

$hasActiveFilters = ($activeCategory !== 'all' || $activeSubject !== 'all');
$restoredItem = trim((string) ($restored_item_key ?? ''));
$targetStudentId = (int) ($studentId ?? get_current_user_id());
$isParentReadOnly = !empty($isParentViewer) || !empty($revPayload['is_parent_viewer']);
$isPreviewMode = !empty($isAdminPreview);
$chapterMapHref = !empty($chapter_map_url) ? (string) $chapter_map_url : site_url('/dashboard/courses');

// Read-only batched lookup of published lesson formula relations & key derivations for Active-Recall Quick-Flip Mode
$lessonRecallHints = [];
$lessonIdsForRecall = [];
foreach (array_merge($allItems, $items) as $rItm) {
    $lid = (int) ($rItm['lesson_id'] ?? 0);
    if ($lid > 0) {
        $lessonIdsForRecall[$lid] = $lid;
    }
}
$lessonMetaById = [];
if (!empty($lessonIdsForRecall) && class_exists(\CNM\Dashboard\Database\EntityMetaRepository::class)) {
    $lessonMetaById = \CNM\Dashboard\Database\EntityMetaRepository::getMany('lesson', array_values($lessonIdsForRecall));
}
foreach ($lessonIdsForRecall as $lid) {
    $rawMeta = $lessonMetaById[$lid] ?? [];
    if (!is_array($rawMeta) || empty($rawMeta)) {
        continue;
    }
    $hintsForLesson = [];
    $fcEntries = $rawMeta['formula_chart']['entries'] ?? [];
    if (is_array($fcEntries)) {
        foreach (array_slice($fcEntries, 0, 2) as $fe) {
            $expr = trim((string) ($fe['expression'] ?? ''));
            if ($expr !== '') {
                $hintsForLesson[] = [
                    'kind'       => 'formula',
                    'name'       => trim((string) ($fe['name'] ?? '')),
                    'expression' => $expr,
                    'units'      => trim((string) ($fe['units'] ?? '')),
                ];
            }
        }
    }
    if (empty($hintsForLesson) && !empty($rawMeta['handbook']['sections']) && is_array($rawMeta['handbook']['sections'])) {
        foreach ($rawMeta['handbook']['sections'] as $hbSec) {
            $fNote = trim((string) ($hbSec['formula_note'] ?? $hbSec['key_takeaway'] ?? ''));
            if ($fNote !== '') {
                $hintsForLesson[] = [
                    'kind'       => 'derivation',
                    'name'       => trim((string) ($hbSec['title'] ?? 'Key Result')),
                    'expression' => $fNote,
                    'units'      => '',
                ];
                break;
            }
        }
    }
    if (!empty($hintsForLesson)) {
        $lessonRecallHints[(string) $lid] = $hintsForLesson;
    }
}
?>

<div id="cnm-revisit-list-root"
     data-student-id="<?php echo esc_attr((string) $targetStudentId); ?>"
     data-revisit-status="<?php echo esc_attr($revStatus); ?>"
     data-revisit-state="<?php echo esc_attr($revState); ?>"
     data-active-category="<?php echo esc_attr($activeCategory); ?>"
     data-active-subject="<?php echo esc_attr($activeSubject); ?>"
     data-restored-item="<?php echo esc_attr($restoredItem); ?>"
     data-total-unfiltered="<?php echo esc_attr((string) $totalUnfiltered); ?>"
     data-filtered-count="<?php echo esc_attr((string) $filteredCount); ?>"
     data-parent-viewer="<?php echo $isParentReadOnly ? '1' : '0'; ?>"
     data-preview="<?php echo $isPreviewMode ? '1' : '0'; ?>">

    <?php if ($isPreviewMode): ?>
        <div class="card cnm-bg-gold-soft cnm-border-gold cnm-pad-card-sm cnm-u-mb-4 cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-gap-2" id="cnm-revisit-preview-banner">
            <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap">
                <strong class="cnm-u-text-gold">Admin Preview Mode (?preview=1)</strong>
                <span class="mini cnm-u-color-primary">Previewing My Revisit List across RECONNECT lessons.</span>
            </div>
            <a href="<?php echo esc_url(site_url('/admin/curriculum')); ?>" class="btn">Return to Curriculum Studio</a>
        </div>
    <?php endif; ?>

    <?php if ($isParentReadOnly): ?>
        <div class="card cnm-bg-info-soft cnm-border cnm-pad-card-sm cnm-u-mb-4 cnm-u-color-primary" id="cnm-revisit-parent-readonly-banner" role="note">
            <strong class="cnm-text-info">Parent Read-Only View:</strong>
            <span class="mini cnm-text-secondary">You are viewing this student’s revisit items in read-only mode. Private student notes and reflections are hidden, and item modifications are disabled.</span>
        </div>
    <?php endif; ?>

    <!-- Top Header Card -->
    <section class="cnm-revisit-header-card" aria-labelledby="cnm-revisit-page-title">
        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-gap-3 cnm-u-flex-wrap">
            <div class="cnm-min-w-0 cnm-flex-min-md">
                <div class="eyebrow cnm-u-text-gold cnm-fw-extrabold cnm-tracking-wider cnm-fs-sm cnm-mb-2">
                    CNM RECONNECT · MY REVISIT LIST
                </div>
                <h1 id="cnm-revisit-page-title" class="cnm-mb-2 cnm-fs-3xl cnm-fw-extrabold cnm-u-color-primary cnm-leading-tight">
                    My Revisit List
                </h1>
                <p class="cnm-u-m-0 cnm-text-secondary cnm-fs-base cnm-leading-normal cnm-max-w-md">
                    Your calm personal study return list: saved video moments and references, concepts you explicitly marked Still unclear, and completed concept or chapter checks ready to revisit.
                </p>
            </div>
            <div class="cnm-u-flex cnm-u-items-center cnm-gap-2 cnm-u-flex-wrap">
                <span id="cnm-revisit-total-summary-pill" class="tag gold cnm-fs-sm cnm-pad-btn-sm">
                    <?php echo esc_html((string) $totalUnfiltered); ?> <?php echo $totalUnfiltered === 1 ? 'revisit item' : 'revisit items'; ?>
                </span>
                <a href="<?php echo esc_url(site_url('/dashboard/courses/library')); ?>" class="btn cnm-u-minh-44 cnm-u-iflex cnm-u-items-center cnm-gap-2" id="cnm-revisit-open-library-btn">
                    Concept Library
                </a>
                <a href="<?php echo esc_url(site_url('/dashboard/courses')); ?>" class="btn cnm-u-minh-44 cnm-u-iflex cnm-u-items-center cnm-gap-2" id="cnm-revisit-back-home-btn">
                    &larr; RECONNECT Home
                </a>
            </div>
        </div>
    </section>

    <!-- Category & Subject Filter Controls Card -->
    <section class="cnm-revisit-controls-card" id="cnm-revisit-controls-card" aria-label="Filter My Revisit List">
        <form id="cnm-revisit-filter-form" method="get" action="<?php echo esc_url(site_url('/dashboard/courses/revisit')); ?>" novalidate>
            <input type="hidden" id="cnm-revisit-category-input" name="category" value="<?php echo esc_attr($activeCategory); ?>">

            <div class="cnm-revisit-controls-row">
                <div class="cnm-revisit-category-pills" role="group" aria-label="Filter by revisit reason">
                    <button type="button"
                            id="cnm-revisit-pill-all"
                            class="cnm-revisit-category-pill <?php echo $activeCategory === 'all' ? 'active' : ''; ?>"
                            data-category="all"
                            aria-pressed="<?php echo $activeCategory === 'all' ? 'true' : 'false'; ?>">
                        <span>All</span>
                        <span class="cnm-revisit-pill-count" id="cnm-revisit-count-all"><?php echo esc_html((string) ($categoryCounts['all'] ?? 0)); ?></span>
                    </button>
                    <button type="button"
                            id="cnm-revisit-pill-saved"
                            class="cnm-revisit-category-pill <?php echo $activeCategory === 'saved' ? 'active' : ''; ?>"
                            data-category="saved"
                            aria-pressed="<?php echo $activeCategory === 'saved' ? 'true' : 'false'; ?>">
                        <span>Saved</span>
                        <span class="cnm-revisit-pill-count" id="cnm-revisit-count-saved"><?php echo esc_html((string) ($categoryCounts['saved'] ?? 0)); ?></span>
                    </button>
                    <button type="button"
                            id="cnm-revisit-pill-unclear"
                            class="cnm-revisit-category-pill <?php echo $activeCategory === 'unclear' ? 'active' : ''; ?>"
                            data-category="unclear"
                            aria-pressed="<?php echo $activeCategory === 'unclear' ? 'true' : 'false'; ?>">
                        <span>Still unclear</span>
                        <span class="cnm-revisit-pill-count" id="cnm-revisit-count-unclear"><?php echo esc_html((string) ($categoryCounts['unclear'] ?? 0)); ?></span>
                    </button>
                    <button type="button"
                            id="cnm-revisit-pill-checks"
                            class="cnm-revisit-category-pill <?php echo $activeCategory === 'checks' ? 'active' : ''; ?>"
                            data-category="checks"
                            aria-pressed="<?php echo $activeCategory === 'checks' ? 'true' : 'false'; ?>">
                        <span>Checks to revisit</span>
                        <span class="cnm-revisit-pill-count" id="cnm-revisit-count-checks"><?php echo esc_html((string) ($categoryCounts['checks'] ?? 0)); ?></span>
                    </button>
                </div>

                <div class="cnm-revisit-subject-actions">
                    <div class="cnm-revisit-subject-field">
                        <label for="cnm-revisit-subject-filter">Subject</label>
                        <select id="cnm-revisit-subject-filter" name="subject" class="cnm-revisit-select" aria-label="Filter by subject">
                            <option value="all" <?php selected($activeSubject, 'all'); ?>>All Subjects</option>
                            <?php foreach ($subjects as $subj):
                                $sKey = strtolower((string) ($subj['key'] ?? ''));
                                $sName = (string) ($subj['name'] ?? '');
                                $sCount = (int) ($subj['count'] ?? 0);
                            ?>
                                <option value="<?php echo esc_attr($sKey); ?>" <?php selected($activeSubject, $sKey); ?>>
                                    <?php echo esc_html($sName . ' (' . $sCount . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <button type="button"
                            id="cnm-btn-revisit-reset-filters"
                            class="btn"
                            style="min-height: 44px; white-space: nowrap; display: <?php echo $hasActiveFilters ? 'inline-flex' : 'none'; ?>; align-items: center;">
                        Reset filters
                    </button>
                </div>
            </div>
        </form>
    </section>

    <!-- Active-Recall Formula Quick-Flip Occlusion Bar -->
    <section id="cnm-revisit-occlusion-bar" class="cnm-rcx-occlusion-bar" aria-label="Self-Test Active-Recall Occlusion Mode">
        <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-3 cnm-u-flex-wrap cnm-min-w-0">
            <button type="button"
                    id="cnm-revisit-btn-toggle-occlusion"
                    class="cnm-rcx-occlusion-toggle-btn"
                    role="switch"
                    aria-checked="false">
                <span>🧠 Self-Test Occlusion Mode</span>
                <span id="cnm-revisit-occlusion-state-pill" class="cnm-rcx-roi-badge is-cyan">OFF</span>
            </button>
            <span class="mini cnm-text-muted cnm-fs-sm">
                Turn your revisit queue into active flashcards — occludes formula RHS &amp; key takeaways for instant self-testing.
            </span>
        </div>
        <div class="cnm-rcx-occlusion-counters">
            <span class="cnm-rcx-counter-pill is-got-it">Got It ✓: <strong id="cnm-revisit-got-it-count">0</strong></span>
            <span class="cnm-rcx-counter-pill is-review-again">Review Again ↻: <strong id="cnm-revisit-review-again-count">0</strong></span>
            <button type="button" id="cnm-revisit-btn-reset-occlusion" class="btn cnm-u-minh-44 cnm-pad-btn-sm cnm-fs-sm">Reset Deck</button>
        </div>
    </section>

    <!-- Restored Return Context Banner -->
    <div id="cnm-revisit-restored-banner"
         role="status"
         aria-live="polite"
         style="display: <?php echo $restoredItem !== '' ? 'flex' : 'none'; ?>; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; background: rgba(242,184,75,0.10); border: 1px solid rgba(242,184,75,0.40); border-radius: 10px; padding: 10px 14px; margin-bottom: 14px;">
        <span class="mini cnm-u-color-primary">
            <strong class="cnm-u-text-gold">Returned to My Revisit List:</strong> Your active filter selection and list position have been restored.
        </span>
        <button type="button" id="cnm-btn-dismiss-restored-revisit" class="btn sm cnm-u-minh-44 cnm-min-w-touch">Dismiss</button>
    </div>

    <!-- Global Status Feedback Toast / Notice -->
    <div id="cnm-revisit-global-feedback"
         role="status"
         aria-live="polite" class="cnm-u-hidden cnm-bg-success-soft cnm-border-success cnm-radius-md cnm-pad-input cnm-mb-3 cnm-u-text-success cnm-fs-md cnm-u-font-semi"></div>

    <!-- Orphaned Pending Recovery Section (when a pending mutation item is not in the currently rendered filter view) -->
    <div id="cnm-revisit-orphan-recovery-list" class="cnm-u-hidden cnm-u-flex-col cnm-gap-2 cnm-mb-3"></div>

    <!-- Curriculum Granularity Note (when Still unclear items are tracked at lesson granularity) -->
    <div id="cnm-revisit-granularity-note"
         role="note"
         style="display: <?php echo ($granularityNote !== '' && $revStatus === 'ok') ? 'block' : 'none'; ?>; background: #070E1B; border: 1px dashed #2B3B52; border-radius: 10px; padding: 10px 14px; margin-bottom: 14px; color: #9FB0C7; font-size: 12.5px;">
        <strong class="cnm-text-secondary">Curriculum granularity note:</strong>
        <span id="cnm-revisit-granularity-note-text"><?php echo esc_html($granularityNote); ?></span>
    </div>

    <!-- Result Count Summary Bar -->
    <div id="cnm-revisit-results-bar"
         style="display: <?php echo ($revStatus === 'ok' && $filteredCount > 0) ? 'flex' : 'none'; ?>; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; margin-bottom: 12px; padding: 0 2px;">
        <div id="cnm-revisit-results-summary" class="mini cnm-text-secondary cnm-fs-md">
            Showing <strong class="cnm-u-color-primary"><?php echo esc_html((string) $filteredCount); ?></strong>
            <?php echo $filteredCount === 1 ? 'item' : 'items'; ?>
            <?php if ($hasActiveFilters): ?>
                matching your active filters (out of <?php echo esc_html((string) $totalUnfiltered); ?> total)
            <?php endif; ?>
        </div>
        <div class="mini cnm-text-muted cnm-fs-sm">
            Personal revisit actions never alter check scores or topic ratings
        </div>
    </div>

    <!-- Loading State -->
    <div id="cnm-revisit-loading-state"
         role="status"
         aria-live="polite" class="cnm-u-hidden cnm-bg-card cnm-border cnm-radius-lg cnm-pad-card-lg cnm-u-text-center cnm-u-mb-4">
        <strong class="cnm-u-block cnm-u-color-primary cnm-fs-lg cnm-mb-2">Loading My Revisit List…</strong>
        <span class="mini cnm-text-secondary">Fetching your saved references, understanding self-reports, and recorded checks.</span>
    </div>

    <!-- State 1: Failed Read (`query_failure`) -->
    <div id="cnm-revisit-error-state"
         role="alert"
         style="display: <?php echo $revStatus === 'query_failure' ? 'block' : 'none'; ?>; background: #111A2B; border: 1px solid rgba(248,113,113,0.45); border-radius: 14px; padding: 28px 20px; text-align: center; margin-bottom: 16px;">
        <strong class="cnm-u-block cnm-text-error cnm-fs-lg cnm-u-mb-2">My Revisit List could not be loaded right now</strong>
        <p id="cnm-revisit-error-message" class="cnm-mx-auto cnm-mb-4 cnm-max-w-md cnm-text-secondary cnm-fs-base cnm-leading-normal">
            A temporary server or connection error prevented your revisit items from loading. Your active filter selection is preserved.
        </p>
        <div class="cnm-u-flex cnm-u-justify-center cnm-gap-2 cnm-u-flex-wrap">
            <button type="button" id="cnm-btn-revisit-retry-query" class="btn primary cnm-u-minh-44 cnm-u-font-bold">
                Retry loading revisit list
            </button>
        </div>
    </div>

    <!-- State 2: Empty List (`total_unfiltered === 0`) -->
    <div id="cnm-revisit-empty-list-state"
         style="display: <?php echo ($revStatus === 'ok' && $totalUnfiltered === 0) ? 'block' : 'none'; ?>; background: #111A2B; border: 1px solid #2B3B52; border-radius: 14px; padding: 32px 22px; text-align: center; margin-bottom: 16px;">
        <div class="eyebrow cnm-u-text-gold cnm-mb-2">NOTHING QUEUED RIGHT NOW</div>
        <h2 class="cnm-mb-2 cnm-fs-xl cnm-u-color-primary">Your Revisit List is currently empty</h2>
        <p class="cnm-mx-auto cnm-mb-4 cnm-max-w-md cnm-text-secondary cnm-fs-base cnm-leading-relaxed">
            Items appear here automatically when you <strong class="cnm-u-color-primary">save a video moment, visual, formula, or handbook section</strong>, explicitly mark a concept <strong class="cnm-u-color-primary">Still unclear</strong>, or complete a <strong class="cnm-u-color-primary">concept or chapter check</strong> with questions to revisit.
        </p>
        <div class="cnm-u-flex cnm-u-justify-center cnm-gap-2 cnm-u-flex-wrap">
            <a href="<?php echo esc_url($chapterMapHref); ?>" class="btn primary cnm-u-minh-44 cnm-u-iflex cnm-u-items-center" id="cnm-empty-revisit-go-chapters">
                Explore Chapter Map &rarr;
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard/courses/library')); ?>" class="btn cnm-u-minh-44 cnm-u-iflex cnm-u-items-center" id="cnm-empty-revisit-go-library">
                Browse Concept Library
            </a>
        </div>
    </div>

    <!-- State 3: No Filter Matches (`total_unfiltered > 0 && filtered_count === 0`) -->
    <div id="cnm-revisit-no-matches-state"
         style="display: <?php echo ($revStatus === 'ok' && $totalUnfiltered > 0 && $filteredCount === 0) ? 'block' : 'none'; ?>; background: #111A2B; border: 1px solid #2B3B52; border-radius: 14px; padding: 30px 22px; text-align: center; margin-bottom: 16px;">
        <div class="eyebrow cnm-u-text-gold cnm-mb-2">NO FILTER MATCHES</div>
        <h2 class="cnm-mb-2 cnm-fs-xl cnm-u-color-primary">No revisit items match your selected filters</h2>
        <p id="cnm-revisit-no-matches-detail" class="cnm-mx-auto cnm-mb-4 cnm-max-w-md cnm-text-secondary cnm-fs-base cnm-leading-normal">
            You have <?php echo esc_html((string) $totalUnfiltered); ?> <?php echo $totalUnfiltered === 1 ? 'item' : 'items'; ?> in My Revisit List overall, none matching the current category and subject filter combination.
        </p>
        <div class="cnm-u-flex cnm-u-justify-center cnm-gap-2 cnm-u-flex-wrap">
            <button type="button" id="cnm-btn-revisit-clear-filters" class="btn primary cnm-u-minh-44 cnm-u-font-bold">
                Clear filters
            </button>
        </div>
    </div>

    <!-- Revisit Cards List -->
    <div id="cnm-revisit-items-container"
         class="cnm-revisit-items-list"
         style="display: <?php echo ($revStatus === 'ok' && $filteredCount > 0) ? 'flex' : 'none'; ?>;">
        <!-- Hydrated and maintained by authoritative client/SSR renderer below -->
    </div>
</div>

<script id="cnm-revisit-initial-payload" type="application/json"><?php echo wp_json_encode([
    'status'        => $revStatus,
    'revisit'       => $revPayload,
    'recall_hints'  => $lessonRecallHints,
    'restored_item' => $restoredItem,
    'rest_nonce'    => wp_create_nonce('wp_rest'),
    'student_id'    => $targetStudentId,
    'is_parent'     => $isParentReadOnly,
    'is_preview'    => $isPreviewMode,
]); ?></script>

<?php cnm_enqueue_print_script('js/courses-widgets.js', 'cnm-courses-widgets', [], true); ?>

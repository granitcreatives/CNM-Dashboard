<?php
/**
 * RECONNECT v1 Slice 5A — Concept Library (Student View)
 *
 * Scannable, searchable, filterable library of published RECONNECT Concept Visuals,
 * Formula Charts, and Handbook Sections across published, entitled lessons and courses.
 */
declare(strict_types=1);

$libPayload = is_array($library ?? null) ? $library : [];
$libStatus = (string) ($library_status ?? 'ok');
$resources = is_array($libPayload['resources'] ?? null) ? $libPayload['resources'] : [];
$allResources = is_array($libPayload['all_resources'] ?? null) ? $libPayload['all_resources'] : [];
$unavailableResources = is_array($libPayload['unavailable_resources'] ?? null) ? $libPayload['unavailable_resources'] : [];
$subjects = is_array($libPayload['subjects'] ?? null) ? $libPayload['subjects'] : [];
$chapters = is_array($libPayload['chapters'] ?? null) ? $libPayload['chapters'] : [];
$typeCounts = is_array($libPayload['type_counts'] ?? null) ? $libPayload['type_counts'] : ['all' => 0, 'visual' => 0, 'formula_chart' => 0, 'handbook' => 0];
$totalPublished = (int) ($libPayload['total_published'] ?? count($allResources));
$filteredCount = (int) ($libPayload['filtered_count'] ?? count($resources));
$unavailableCount = (int) ($libPayload['unavailable_count'] ?? count($unavailableResources));
$bookmarksStatus = (string) ($libPayload['bookmarks_status'] ?? 'ok');

$activeFilters = is_array($libPayload['active_filters'] ?? null) ? $libPayload['active_filters'] : [];
$activeSubject = strtolower(trim((string) ($activeFilters['subject'] ?? 'all')));
if ($activeSubject === '') {
    $activeSubject = 'all';
}
$activeChapter = strtolower(trim((string) ($activeFilters['chapter'] ?? 'all')));
if ($activeChapter === '') {
    $activeChapter = 'all';
}
$activeType = strtolower(trim((string) ($activeFilters['type'] ?? 'all')));
if (!in_array($activeType, ['all', 'visual', 'formula_chart', 'handbook'], true)) {
    $activeType = 'all';
}
$activeQuery = trim((string) ($activeFilters['q'] ?? ''));

$hasActiveFilters = ($activeSubject !== 'all' || $activeChapter !== 'all' || $activeType !== 'all');
$hasSearchQuery = ($activeQuery !== '');
$restoredItem = trim((string) ($restored_item_key ?? ''));
$targetStudentId = (int) ($studentId ?? get_current_user_id());
$isPreviewMode = !empty($isAdminPreview);
$libCurrentUser = function_exists('wp_get_current_user') ? wp_get_current_user() : null;
$libRoles = ($libCurrentUser && isset($libCurrentUser->roles)) ? (array) $libCurrentUser->roles : [];
$isParentReadOnly = !empty($isParentReadOnly)
    || !empty($is_parent_read_only)
    || !empty($isParentView)
    || $isPreviewMode
    || (!current_user_can('manage_options') && (
        in_array('parent', $libRoles, true)
        || in_array('cnm_parent', $libRoles, true)
        || current_user_can('cnm_view_parent_dashboard')
    ));

$splitFormulaExpression = static function (string $expr, string $fallbackName = ''): array {
    $trimmed = trim($expr);
    if ($trimmed !== '' && preg_match('/^([^=≈≡∝→]+?)\s*([=≈≡∝→])\s*(.+)$/u', $trimmed, $m)) {
        return [
            'lhs' => trim($m[1]) . ' ' . $m[2] . ' ',
            'rhs' => trim($m[3]),
        ];
    }
    $lhsLabel = trim($fallbackName) !== '' ? (trim($fallbackName) . ': ') : '';
    return [
        'lhs' => $lhsLabel,
        'rhs' => $trimmed,
    ];
};
?>

<div id="cnm-concept-library-root"
     data-student-id="<?php echo esc_attr((string) $targetStudentId); ?>"
     data-read-only="<?php echo !empty($isParentReadOnly) ? '1' : '0'; ?>"
     data-library-status="<?php echo esc_attr($libStatus); ?>"
     data-bookmarks-status="<?php echo esc_attr($bookmarksStatus); ?>"
     data-active-subject="<?php echo esc_attr($activeSubject); ?>"
     data-active-chapter="<?php echo esc_attr($activeChapter); ?>"
     data-active-type="<?php echo esc_attr($activeType); ?>"
     data-active-query="<?php echo esc_attr($activeQuery); ?>"
     data-restored-item="<?php echo esc_attr($restoredItem); ?>"
     data-total-published="<?php echo esc_attr((string) $totalPublished); ?>"
     data-filtered-count="<?php echo esc_attr((string) $filteredCount); ?>">

    <?php if ($isPreviewMode): ?>
        <div class="card cnm-bg-gold-soft cnm-border-gold cnm-pad-card-sm cnm-u-mb-4 cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-gap-2" id="cnm-library-preview-banner">
            <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap">
                <strong class="cnm-u-text-gold">Admin Preview Mode (?preview=1)</strong>
                <span class="mini cnm-u-color-primary">Previewing Concept Library resources across curriculum lessons.</span>
            </div>
            <a href="<?php echo esc_url(site_url('/admin/curriculum')); ?>" class="btn">Return to Curriculum Studio</a>
        </div>
    <?php endif; ?>

    <!-- Top Header Card -->
    <section class="cnm-library-header-card" aria-labelledby="cnm-library-page-title">
        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-gap-3 cnm-u-flex-wrap">
            <div class="cnm-min-w-0 cnm-flex-min-md">
                <div class="eyebrow cnm-u-text-gold cnm-fw-extrabold cnm-tracking-wider cnm-fs-sm cnm-mb-2">
                    CNM RECONNECT · CONCEPT LIBRARY
                </div>
                <h1 id="cnm-library-page-title" class="cnm-mb-2 cnm-fs-3xl cnm-fw-extrabold cnm-u-color-primary cnm-leading-tight">
                    Concept Library
                </h1>
                <p class="cnm-u-m-0 cnm-text-secondary cnm-fs-base cnm-leading-normal cnm-max-w-md">
                    Search and filter published Concept Visuals, Formula Charts, and Handbook Sections across your entitled RECONNECT chapters. Open any reference directly in its lesson workspace or save it to your canonical bookmarks.
                </p>
            </div>
            <div class="cnm-u-flex cnm-u-items-center cnm-gap-2 cnm-u-flex-wrap">
                <span id="cnm-library-published-summary-pill" class="tag gold cnm-fs-sm cnm-pad-btn-sm">
                    <?php echo esc_html((string) $totalPublished); ?> published <?php echo $totalPublished === 1 ? 'resource' : 'resources'; ?>
                </span>
                <a href="<?php echo esc_url(site_url('/dashboard/courses')); ?>" class="btn cnm-u-minh-44 cnm-u-iflex cnm-u-items-center cnm-gap-2" id="cnm-library-back-home-btn">
                    &larr; RECONNECT Home
                </a>
            </div>
        </div>
    </section>

    <!-- Search & Filter Controls Card -->
    <section class="cnm-library-controls-card" id="cnm-library-controls-card" aria-label="Search and filter Concept Library">
        <form id="cnm-library-filter-form" method="get" action="<?php echo esc_url(site_url('/dashboard/courses/library')); ?>" novalidate>
            <div class="cnm-library-search-row">
<?php if (!empty($is_trial_expired_readonly) || !empty($viewModel['is_trial_expired_readonly']) || !empty($payload['is_trial_expired_readonly'])) { if (function_exists('cnm_render_pro_upgrade_gate_html')) { echo cnm_render_pro_upgrade_gate_html(['program' => 'reconnect', 'is_readonly_banner' => true]); } } ?>
                <div class="cnm-library-search-input-wrap">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#9FB0C7" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="cnm-absolute cnm-left-sm cnm-top-0 cnm-transition-transform cnm-pointer-none">
                        <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                    </svg>
                    <input type="search"
                           id="cnm-library-search-input"
                           name="q"
                           class="cnm-library-search-input cnm-pl-9"
                          
                           value="<?php echo esc_attr($activeQuery); ?>"
                           placeholder="Search concepts, formulas (e.g. I = M R²), diagrams, or handbook topics..."
                           aria-label="Search Concept Library resources"
                           maxlength="100">
                </div>
                <div class="cnm-u-flex cnm-u-gap-2 cnm-u-items-center cnm-u-flex-wrap">
                    <button type="submit" id="cnm-btn-library-search" class="btn primary cnm-u-minh-44 cnm-pad-btn cnm-u-font-bold">
                        Search
                    </button>
                    <button type="button"
                            id="cnm-btn-library-clear-search"
                            class="btn"
                            style="min-height: 44px; display: <?php echo $hasSearchQuery ? 'inline-flex' : 'none'; ?>; align-items: center;">
                        Clear search
                    </button>
                </div>
            </div>

            <div class="cnm-library-filters-grid">
                <div class="cnm-library-select-group">
                    <div class="cnm-library-select-field">
                        <label for="cnm-library-subject-filter">Subject</label>
                        <select id="cnm-library-subject-filter" name="subject" class="cnm-library-select" aria-label="Filter by subject">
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

                    <div class="cnm-library-select-field">
                        <label for="cnm-library-chapter-filter">Chapter</label>
                        <select id="cnm-library-chapter-filter" name="chapter" class="cnm-library-select" aria-label="Filter by chapter">
                            <option value="all" <?php selected($activeChapter, 'all'); ?>>All Chapters</option>
                            <?php foreach ($chapters as $chap):
                                $cKey = strtolower((string) ($chap['key'] ?? ''));
                                $cTitle = (string) ($chap['title'] ?? '');
                                $cSubjKey = strtolower((string) ($chap['subject_key'] ?? ''));
                                $cCount = (int) ($chap['count'] ?? 0);
                            ?>
                                <option value="<?php echo esc_attr($cKey); ?>"
                                        data-subject-key="<?php echo esc_attr($cSubjKey); ?>"
                                        <?php selected($activeChapter, $cKey); ?>>
                                    <?php echo esc_html($cTitle . ' (' . $cCount . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- Resource Type Filter Pills -->
                <input type="hidden" id="cnm-library-type-input" name="type" value="<?php echo esc_attr($activeType); ?>">
                <div class="cnm-library-type-pills" role="group" aria-label="Filter by resource type">
                    <button type="button"
                            class="cnm-library-type-pill <?php echo $activeType === 'all' ? 'active' : ''; ?>"
                            data-type="all"
                            aria-pressed="<?php echo $activeType === 'all' ? 'true' : 'false'; ?>">
                        <span>All Types</span>
                        <span class="cnm-library-pill-count" id="cnm-library-count-all"><?php echo esc_html((string) ($typeCounts['all'] ?? 0)); ?></span>
                    </button>
                    <button type="button"
                            class="cnm-library-type-pill <?php echo $activeType === 'visual' ? 'active' : ''; ?>"
                            data-type="visual"
                            aria-pressed="<?php echo $activeType === 'visual' ? 'true' : 'false'; ?>">
                        <span>Visuals</span>
                        <span class="cnm-library-pill-count" id="cnm-library-count-visual"><?php echo esc_html((string) ($typeCounts['visual'] ?? 0)); ?></span>
                    </button>
                    <button type="button"
                            class="cnm-library-type-pill <?php echo $activeType === 'formula_chart' ? 'active' : ''; ?>"
                            data-type="formula_chart"
                            aria-pressed="<?php echo $activeType === 'formula_chart' ? 'true' : 'false'; ?>">
                        <span>Formula Charts</span>
                        <span class="cnm-library-pill-count" id="cnm-library-count-formula"><?php echo esc_html((string) ($typeCounts['formula_chart'] ?? 0)); ?></span>
                    </button>
                    <button type="button"
                            class="cnm-library-type-pill <?php echo $activeType === 'handbook' ? 'active' : ''; ?>"
                            data-type="handbook"
                            aria-pressed="<?php echo $activeType === 'handbook' ? 'true' : 'false'; ?>">
                        <span>Handbooks</span>
                        <span class="cnm-library-pill-count" id="cnm-library-count-handbook"><?php echo esc_html((string) ($typeCounts['handbook'] ?? 0)); ?></span>
                    </button>
                </div>
            </div>

            <!-- Active Filter Status Bar -->
            <div id="cnm-library-active-summary-bar" class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-gap-2 cnm-u-flex-wrap cnm-mt-3 cnm-pt-3 cnm-border-t">
                <div id="cnm-library-results-summary-text" class="mini cnm-text-secondary cnm-fs-md">
                    <?php if ($libStatus === 'query_failure'): ?>
                        <span class="cnm-u-text-error">Query failed — your search and filter selections are preserved above.</span>
                    <?php else: ?>
                        Showing <strong id="cnm-library-visible-count" class="cnm-u-color-primary"><?php echo esc_html((string) $filteredCount); ?></strong>
                        of <strong id="cnm-library-total-count" class="cnm-u-color-primary"><?php echo esc_html((string) $totalPublished); ?></strong> published resources
                        <?php if ($hasSearchQuery): ?>
                            matching <strong class="cnm-u-text-gold">"<?php echo esc_html($activeQuery); ?>"</strong>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
                <div class="cnm-u-flex cnm-u-gap-2 cnm-u-items-center cnm-u-flex-wrap">
                    <button type="button"
                            id="cnm-btn-library-reset-filters-bar"
                            class="btn"
                            style="min-height: 38px; padding: 6px 12px; font-size: 13px; display: <?php echo $hasActiveFilters ? 'inline-flex' : 'none'; ?>;">
                        Clear filters
                    </button>
                </div>
            </div>
        </form>
    </section>

    <!-- Active-Recall Formula Quick-Flip Occlusion Bar -->
    <section id="cnm-library-occlusion-bar" class="cnm-rcx-occlusion-bar" aria-label="Self-Test Active-Recall Occlusion Mode">
        <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-3 cnm-u-flex-wrap cnm-min-w-0">
            <button type="button"
                    id="cnm-btn-toggle-occlusion"
                    class="cnm-rcx-occlusion-toggle-btn"
                    role="switch"
                    aria-checked="false">
                <span>🧠 Self-Test Occlusion Mode</span>
                <span id="cnm-occlusion-state-pill" class="cnm-rcx-roi-badge is-cyan">OFF</span>
            </button>
            <span class="mini cnm-text-muted cnm-fs-sm">
                Occludes formula RHS &amp; derivations into instant flashcards — tap to reveal and rate recall.
            </span>
        </div>
        <div class="cnm-rcx-occlusion-counters">
            <span class="cnm-rcx-counter-pill is-got-it">Got It ✓: <strong id="cnm-occlusion-got-it-count">0</strong></span>
            <span class="cnm-rcx-counter-pill is-review-again">Review Again ↻: <strong id="cnm-occlusion-review-again-count">0</strong></span>
            <button type="button" id="cnm-btn-reset-occlusion" class="btn cnm-u-minh-44 cnm-pad-btn-sm cnm-fs-sm">Reset Deck</button>
        </div>
    </section>

    <!-- Restored Return Context Banner -->
    <div id="cnm-library-restored-banner"
         role="status"
         aria-live="polite"
         style="display: <?php echo $restoredItem !== '' ? 'flex' : 'none'; ?>; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; background: rgba(56, 189, 248, 0.1); border: 1px solid rgba(56, 189, 248, 0.4); border-radius: 10px; padding: 10px 14px; margin-bottom: 16px; color: #F4F7FC; font-size: 13.5px;">
        <span>Returned from lesson workspace · Restored your Concept Library search, filters, and list position.</span>
        <button type="button" id="cnm-btn-dismiss-restored-banner" class="btn cnm-min-h-touch cnm-pad-chip cnm-fs-sm">Dismiss</button>
    </div>

    <!-- 1. Loading State (Neutral indicator while querying) -->
    <div id="cnm-library-loading-state"
         role="status"
         aria-live="polite"
         data-state="loading" class="cnm-u-hidden cnm-bg-card cnm-border cnm-radius-lg cnm-pad-card-lg cnm-u-text-center cnm-mb-4">
        <div class="cnm-u-ib cnm-w-icon-lg cnm-h-icon-lg cnm-border-gold cnm-btc-gold cnm-radius-full cnm-mb-2"></div>
        <strong class="cnm-u-block cnm-u-color-primary cnm-fs-body cnm-u-mb-1">Loading Concept Library resources…</strong>
        <p class="mini cnm-u-m-0 cnm-text-muted cnm-fs-md">Checking published visuals, formula charts, and handbook sections across your entitled chapters.</p>
    </div>

    <!-- 2. Query Failure State (Retryable while keeping search and filters intact) -->
    <div id="cnm-library-error-state"
         role="alert"
         data-state="query_failure"
         style="display: <?php echo ($libStatus === 'query_failure') ? 'block' : 'none'; ?>; background: rgba(248, 113, 113, 0.09); border: 1px solid rgba(248, 113, 113, 0.45); border-radius: 14px; padding: 28px 20px; text-align: center; margin-bottom: 18px;">
        <strong class="cnm-u-block cnm-u-text-error cnm-fs-lg cnm-mb-2">
            Concept Library resources could not be loaded right now.
        </strong>
        <p class="cnm-mx-auto cnm-mb-4 cnm-text-secondary cnm-fs-base cnm-max-w-md">
            A temporary query error prevented loading library results. Your current search query and selected filters remain intact above so you can retry without losing your place.
        </p>
        <div class="cnm-u-flex cnm-u-justify-center cnm-gap-2 cnm-u-flex-wrap">
            <button type="button" id="cnm-btn-library-retry-query" class="btn primary cnm-u-minh-44 cnm-u-font-bold">
                Retry loading library
            </button>
        </div>
    </div>

    <!-- 3. No Matches State (Distinguishes Edit search vs Clear filters honestly) -->
    <?php
    $showEmptyState = ($libStatus === 'ok' && empty($resources));
    ?>
    <div id="cnm-library-empty-state"
         data-state="no_matches"
         style="display: <?php echo $showEmptyState ? 'block' : 'none'; ?>; background: #111A2B; border: 1px solid #2B3B52; border-radius: 14px; padding: 32px 20px; text-align: center; margin-bottom: 18px;">
        <?php if ($totalPublished === 0 && !$hasSearchQuery && !$hasActiveFilters): ?>
            <strong id="cnm-library-empty-heading" class="cnm-u-block cnm-u-color-primary cnm-fs-lg cnm-mb-2">
                No Concept Library resources are published for your entitled chapters yet.
            </strong>
            <p id="cnm-library-empty-desc" class="cnm-mx-auto cnm-mb-4 cnm-text-secondary cnm-fs-base cnm-max-w-md">
                Published Concept Visuals, Formula Charts, and Handbook Sections will appear here automatically as chapters are released.
            </p>
        <?php else: ?>
            <strong id="cnm-library-empty-heading" class="cnm-u-block cnm-u-color-primary cnm-fs-lg cnm-mb-2">
                <?php if ($hasSearchQuery): ?>
                    No Concept Library resources match "<span id="cnm-library-empty-query-text" class="cnm-u-text-gold"><?php echo esc_html($activeQuery); ?></span>".
                <?php else: ?>
                    No Concept Library resources match your selected filters.
                <?php endif; ?>
            </strong>
            <p id="cnm-library-empty-desc" class="cnm-mx-auto cnm-mb-4 cnm-text-secondary cnm-fs-base cnm-max-w-md">
                <?php if ($hasSearchQuery && !$hasActiveFilters): ?>
                    Your search term is kept in the search box above so you can edit or refine it directly.
                <?php elseif ($hasSearchQuery && $hasActiveFilters): ?>
                    Try editing your search term or clearing the active Subject, Chapter, or Resource Type filters.
                <?php else: ?>
                    Try clearing your Subject, Chapter, or Resource Type filters to view all published references.
                <?php endif; ?>
            </p>
            <div class="cnm-u-flex cnm-u-justify-center cnm-gap-2 cnm-u-flex-wrap">
                <button type="button"
                        id="cnm-btn-library-edit-search"
                        class="btn <?php echo (!$hasActiveFilters) ? 'primary' : ''; ?>"
                        style="min-height: 44px; display: <?php echo ($hasSearchQuery || !$hasActiveFilters) ? 'inline-flex' : 'none'; ?>; align-items: center; font-weight: 600;">
                    Edit search
                </button>
                <button type="button"
                        id="cnm-btn-library-clear-filters"
                        class="btn <?php echo $hasActiveFilters ? 'primary' : ''; ?>"
                        style="min-height: 44px; display: <?php echo $hasActiveFilters ? 'inline-flex' : 'none'; ?>; align-items: center; font-weight: 600;">
                    Clear filters
                </button>
            </div>
        <?php endif; ?>
    </div>

    <!-- 4. Published Resource Cards Grid -->
    <div id="cnm-library-results-grid"
         class="cnm-library-results-grid"
         style="display: <?php echo ($libStatus === 'ok' && !empty($resources)) ? 'grid' : 'none'; ?>;">
        <?php foreach ($resources as $res):
            $itemKey = (string) ($res['item_key'] ?? '');
            $resType = (string) ($res['type'] ?? 'visual');
            $resTypeLabel = (string) ($res['type_label'] ?? 'Concept Visual');
            $refType = (string) ($res['reference_type'] ?? 'concept_visual');
            $sourceId = (string) ($res['source_id'] ?? '');
            $sourceTitle = (string) ($res['source_title'] ?? $res['title'] ?? '');
            $resTitle = (string) ($res['title'] ?? '');
            $resSummary = (string) ($res['summary'] ?? '');
            $lessonId = (int) ($res['lesson_id'] ?? 0);
            $lessonTitle = (string) ($res['lesson_title'] ?? '');
            $subjName = (string) ($res['subject_name'] ?? 'Physics');
            $subjKey = (string) ($res['subject_key'] ?? 'physics');
            $chapTitle = (string) ($res['chapter_title'] ?? '');
            $chapKey = (string) ($res['chapter_key'] ?? '');
            $openTab = (string) ($res['open_tab'] ?? 'visuals');
            $openParamKey = (string) ($res['open_param_key'] ?? '');
            $openParamVal = (string) ($res['open_param_val'] ?? '');
            $openUrl = (string) ($res['open_url'] ?? site_url('/dashboard/courses/lesson/' . $lessonId));
            $bmStatus = (string) ($res['bookmark_status'] ?? (($res['is_saved'] ?? false) === null ? 'unknown' : (!empty($res['is_saved']) ? 'saved' : 'unsaved')));
            $isUnknownStatus = ($bmStatus === 'unknown' || ($res['is_saved'] ?? false) === null);
            $isSaved = (!$isUnknownStatus && !empty($res['is_saved']));
            $bookmarkId = (int) ($res['bookmark_id'] ?? 0);
            $isRestored = ($restoredItem !== '' && $restoredItem === $itemKey);

            $typeBadgeStyle = 'color: #38bdf8; border-color: rgba(56, 189, 248, 0.4); background: rgba(56, 189, 248, 0.1);';
            if ($resType === 'formula_chart') {
                $typeBadgeStyle = 'color: #F2B84B; border-color: rgba(242, 184, 75, 0.45); background: rgba(242, 184, 75, 0.12);';
            } elseif ($resType === 'handbook') {
                $typeBadgeStyle = 'color: #34d399; border-color: rgba(52, 211, 153, 0.45); background: rgba(52, 211, 153, 0.12);';
            }
        ?>
            <article id="lib-card-<?php echo esc_attr($itemKey); ?>"
                     class="cnm-library-resource-card <?php echo $isRestored ? 'is-restored-target' : ''; ?>"
                     data-item-key="<?php echo esc_attr($itemKey); ?>"
                     data-resource-type="<?php echo esc_attr($resType); ?>"
                     data-reference-type="<?php echo esc_attr($refType); ?>"
                     data-source-id="<?php echo esc_attr($sourceId); ?>"
                     data-source-title="<?php echo esc_attr($sourceTitle); ?>"
                     data-resource-title="<?php echo esc_attr($resTitle); ?>"
                     data-lesson-id="<?php echo esc_attr((string) $lessonId); ?>"
                     data-lesson-title="<?php echo esc_attr($lessonTitle); ?>"
                     data-subject-key="<?php echo esc_attr($subjKey); ?>"
                     data-subject-name="<?php echo esc_attr($subjName); ?>"
                     data-chapter-key="<?php echo esc_attr($chapKey); ?>"
                     data-chapter-title="<?php echo esc_attr($chapTitle); ?>"
                     data-open-tab="<?php echo esc_attr($openTab); ?>"
                     data-open-param-key="<?php echo esc_attr($openParamKey); ?>"
                     data-open-param-val="<?php echo esc_attr($openParamVal); ?>"
                     data-bookmark-status="<?php echo esc_attr($bmStatus); ?>"
                     data-is-saved="<?php echo $isUnknownStatus ? 'unknown' : ($isSaved ? '1' : '0'); ?>"
                     data-bookmark-id="<?php echo esc_attr((string) $bookmarkId); ?>">

                <div>
                    <!-- Top Meta Row: Type Badge & Subject / Chapter Breadcrumb -->
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap cnm-mb-2">
                        <span class="tag cnm-library-type-badge" style="<?php echo esc_attr($typeBadgeStyle); ?> font-weight: 700; font-size: 12px;">
                            <?php echo esc_html($resTypeLabel); ?>
                        </span>
                        <span class="mini cnm-text-muted cnm-fs-sm cnm-u-font-semi">
                            <?php echo esc_html($subjName . ' · ' . $chapTitle); ?>
                        </span>
                    </div>

                    <!-- Resource Title & Lesson Context -->
                    <h2 class="cnm-library-card-title cnm-mb-1 cnm-fs-lg cnm-u-font-bold cnm-u-color-primary cnm-leading-snug" data-no-i18n="1">
                        <?php echo esc_html($resTitle); ?>
                    </h2>
                    <div class="mini cnm-u-text-gold cnm-fs-sm cnm-mb-2 cnm-u-font-semi" data-no-i18n="1">
                        Lesson: <?php echo esc_html($lessonTitle); ?>
                    </div>

                    <!-- Type-Specific Preview Box -->
                    <div class="cnm-library-card-preview" data-no-i18n="1">
                        <?php if ($resType === 'visual'): ?>
                            <div class="cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-gap-2 cnm-mb-2">
                                <span class="mini cnm-u-text-info cnm-u-font-bold cnm-fs-sm">
                                    <?php echo esc_html((string) ($res['badge_label'] ?? 'Concept Diagram')); ?>
                                </span>
                                <span class="mini cnm-text-muted cnm-fs-sm">Interactive SVG Zoom &amp; Pan</span>
                            </div>
                            <?php if ($resSummary !== ''): ?>
                                <div class="cnm-rcx-recall-item" data-recall-key="<?php echo esc_attr($itemKey . '::sum'); ?>">
                                    <p class="mini cnm-rcx-occludable-rhs is-prose cnm-u-m-0">
                                        <?php echo esc_html($resSummary); ?>
                                    </p>
                                    <button type="button" class="cnm-rcx-reveal-pill">✨ Tap to Reveal Formula / Takeaway</button>
                                    <div class="cnm-rcx-verdict-actions">
                                        <button type="button" class="cnm-rcx-btn-got-it" data-verdict="got_it">Got It ✓</button>
                                        <button type="button" class="cnm-rcx-btn-review-again" data-verdict="review_again">Review Again ↻</button>
                                    </div>
                                </div>
                            <?php endif; ?>
                        <?php elseif ($resType === 'formula_chart'):
                            $previewFormulas = is_array($res['formulas_preview'] ?? null) ? $res['formulas_preview'] : [];
                            $formulaCount = (int) ($res['formula_count'] ?? count($previewFormulas));
                        ?>
                            <div class="cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-gap-2 cnm-u-mb-2">
                                <span class="mini cnm-u-text-gold cnm-u-font-bold cnm-fs-sm">
                                    <?php echo esc_html((string) $formulaCount); ?> <?php echo $formulaCount === 1 ? 'Formula Relation' : 'Formula Relations'; ?>
                                </span>
                            </div>
                            <?php if (!empty($previewFormulas)): ?>
                                <div class="cnm-u-flex cnm-u-flex-col cnm-gap-2 cnm-mb-2">
                                    <?php foreach ($previewFormulas as $pfIdx => $pf):
                                        $fSplit = $splitFormulaExpression((string) ($pf['expression'] ?? ''), (string) ($pf['name'] ?? ''));
                                    ?>
                                        <div class="cnm-rcx-recall-item" data-recall-key="<?php echo esc_attr($itemKey . '::f' . $pfIdx); ?>">
                                            <div class="cnm-rcx-recall-expr-line">
                                                <code class="cnm-fs-md">
                                                    <?php if ($fSplit['lhs'] !== ''): ?>
                                                        <span class="cnm-rcx-formula-lhs"><?php echo esc_html($fSplit['lhs']); ?></span>
                                                    <?php endif; ?>
                                                    <span class="cnm-rcx-occludable-rhs"><?php echo esc_html($fSplit['rhs']); ?></span>
                                                </code>
                                                <?php if (!empty($pf['units'])): ?>
                                                    <span class="mini cnm-text-muted cnm-fs-xs">SI: <?php echo esc_html((string) $pf['units']); ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <button type="button" class="cnm-rcx-reveal-pill">✨ Tap to Reveal Formula</button>
                                            <div class="cnm-rcx-verdict-actions">
                                                <button type="button" class="cnm-rcx-btn-got-it" data-verdict="got_it">Got It ✓</button>
                                                <button type="button" class="cnm-rcx-btn-review-again" data-verdict="review_again">Review Again ↻</button>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            <?php if ($resSummary !== ''): ?>
                                <p class="mini cnm-u-m-0 cnm-text-secondary cnm-fs-sm cnm-u-leading-14">
                                    <?php echo esc_html($resSummary); ?>
                                </p>
                            <?php endif; ?>
                        <?php else: ?>
                            <div class="cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-gap-2 cnm-mb-2 cnm-u-flex-wrap">
                                <span class="mini cnm-u-text-success cnm-u-font-bold cnm-fs-sm">
                                    <?php echo esc_html((string) ($res['badge_label'] ?? 'Handbook Section')); ?>
                                </span>
                                <?php if (!empty($res['has_pdf'])): ?>
                                    <span class="mini cnm-u-text-gold cnm-fs-sm">PDF available</span>
                                <?php endif; ?>
                            </div>
                            <?php if ($resSummary !== ''): ?>
                                <div class="cnm-rcx-recall-item" data-recall-key="<?php echo esc_attr($itemKey . '::sum'); ?>">
                                    <p class="mini cnm-rcx-occludable-rhs is-prose cnm-u-m-0">
                                        <?php echo esc_html($resSummary); ?>
                                    </p>
                                    <button type="button" class="cnm-rcx-reveal-pill">✨ Tap to Reveal Derivation</button>
                                    <div class="cnm-rcx-verdict-actions">
                                        <button type="button" class="cnm-rcx-btn-got-it" data-verdict="got_it">Got It ✓</button>
                                        <button type="button" class="cnm-rcx-btn-review-again" data-verdict="review_again">Review Again ↻</button>
                                    </div>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <div>
                    <!-- Card Actions: Open in Lesson & Canonical Save/Remove Bookmark -->
                    <div class="cnm-library-card-actions">
                        <a href="<?php echo esc_url($openUrl); ?>"
                           class="btn primary cnm-library-open-link"
                           data-item-key="<?php echo esc_attr($itemKey); ?>"
                           aria-label="Open <?php echo esc_attr($resTitle); ?> in lesson">
                            Open in lesson &rarr;
                        </a>
                        <button type="button"
                                class="btn cnm-library-bookmark-btn <?php echo $isSaved ? 'is-saved' : ''; ?>"
                                data-item-key="<?php echo esc_attr($itemKey); ?>"
                                data-lesson-id="<?php echo esc_attr((string) $lessonId); ?>"
                                data-reference-type="<?php echo esc_attr($refType); ?>"
                                data-source-id="<?php echo esc_attr($sourceId); ?>"
                                data-source-title="<?php echo esc_attr($sourceTitle); ?>"
                                data-resource-title="<?php echo esc_attr($resTitle); ?>"
                                data-bookmark-status="<?php echo esc_attr($bmStatus); ?>"
                                data-is-saved="<?php echo $isUnknownStatus ? 'unknown' : ($isSaved ? '1' : '0'); ?>"
                                data-bookmark-id="<?php echo esc_attr((string) $bookmarkId); ?>"
                                aria-pressed="<?php echo $isSaved ? 'true' : 'false'; ?>">
                            <?php echo $isUnknownStatus ? 'Status unknown' : ($isSaved ? '✓ Saved' : 'Save reference'); ?>
                        </button>
                    </div>

                    <!-- Per-Card Save/Remove Status & Interrupted-Request Recovery Notice -->
                    <div class="cnm-library-card-recovery"
                         role="alert"
                         style="display: <?php echo $isUnknownStatus ? 'block' : 'none'; ?>; margin-top: 10px; background: rgba(242, 184, 75, 0.1); border: 1px solid rgba(242, 184, 75, 0.45); border-radius: 8px; padding: 10px 12px;">
                        <div class="cnm-library-recovery-msg mini cnm-u-color-primary cnm-fs-sm cnm-u-mb-2"><?php echo $isUnknownStatus ? 'Saved status could not be verified. Reconcile status to check.' : ''; ?></div>
                        <div class="cnm-u-flex cnm-u-gap-2 cnm-u-flex-wrap">
                            <button type="button" class="btn primary cnm-btn-library-retry-bookmark" style="min-height: 38px; padding: 6px 12px; font-size: 12.5px; font-weight: 700; display: <?php echo $isUnknownStatus ? 'none' : 'inline-flex'; ?>;">
                                Retry
                            </button>
                            <button type="button" class="btn cnm-btn-library-reconcile-bookmark cnm-min-h-touch cnm-pad-btn-sm cnm-fs-sm">
                                Reconcile status
                            </button>
                        </div>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>

    <!-- 5. Unavailable Resources Section (Honest reporting when a configured resource file is missing/broken) -->
    <section id="cnm-library-unavailable-section"
             aria-label="Unavailable lesson resources"
             style="display: <?php echo ($libStatus === 'ok' && $unavailableCount > 0) ? 'block' : 'none'; ?>; margin-top: 22px; background: rgba(242, 184, 75, 0.07); border: 1px solid rgba(242, 184, 75, 0.38); border-radius: 14px; padding: 16px 18px;">
        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-gap-2 cnm-u-flex-wrap cnm-mb-2">
            <div>
                <strong class="cnm-u-text-gold cnm-fs-base cnm-u-block">
                    Temporarily Unavailable Resources (<span id="cnm-library-unavailable-count"><?php echo esc_html((string) $unavailableCount); ?></span>)
                </strong>
                <span class="mini cnm-text-secondary cnm-fs-md">
                    These references are registered on published lessons, but their underlying media or document file is currently unavailable.
                </span>
            </div>
        </div>
        <div id="cnm-library-unavailable-list" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-2">
            <?php foreach ($unavailableResources as $unav):
                $uKey = (string) ($unav['item_key'] ?? '');
                $uTitle = (string) ($unav['title'] ?? 'Unavailable Resource');
                $uTypeLabel = (string) ($unav['type_label'] ?? 'Resource');
                $uSubj = (string) ($unav['subject_name'] ?? '');
                $uChap = (string) ($unav['chapter_title'] ?? '');
                $uLessonTitle = (string) ($unav['lesson_title'] ?? '');
                $uLessonId = (int) ($unav['lesson_id'] ?? 0);
                $uReason = (string) ($unav['reason'] ?? 'Resource file is currently unavailable.');
                $uOpenTab = (string) ($unav['open_tab'] ?? 'visuals');
                $uOpenUrl = add_query_arg(['tab' => $uOpenTab, 'return_to' => 'library'], site_url('/dashboard/courses/lesson/' . $uLessonId));
            ?>
                <div class="cnm-library-card-unavailable cnm-bg-page cnm-border cnm-radius-md cnm-pad-card-sm cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-gap-3 cnm-u-flex-wrap"
                     data-item-key="<?php echo esc_attr($uKey); ?>"
                     data-resource-state="unavailable"
                    >
                    <div class="cnm-min-w-0 cnm-flex-min-md">
                        <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap cnm-u-mb-1">
                            <span class="tag cnm-u-text-gold cnm-bc-gold">Unavailable · <?php echo esc_html($uTypeLabel); ?></span>
                            <span class="mini cnm-text-muted cnm-fs-sm"><?php echo esc_html($uSubj . ' · ' . $uChap . ' · ' . $uLessonTitle); ?></span>
                        </div>
                        <strong class="cnm-u-block cnm-u-color-primary cnm-fs-base cnm-mb-1"><?php echo esc_html($uTitle); ?></strong>
                        <span class="mini cnm-text-secondary cnm-fs-sm"><?php echo esc_html($uReason); ?></span>
                    </div>
                    <a href="<?php echo esc_url($uOpenUrl); ?>" class="btn cnm-min-h-touch cnm-fs-md">
                        Open lesson workspace &rarr;
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
</div>

<?php cnm_enqueue_print_script('js/courses-widgets.js', 'cnm-courses-widgets', [], true); ?>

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
        <div class="card" id="cnm-library-preview-banner" style="background: rgba(242,184,75,0.12); border: 1px solid rgba(242,184,75,0.45); padding: 12px 18px; margin-bottom: 16px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                <strong style="color: #F2B84B;">Admin Preview Mode (?preview=1)</strong>
                <span class="mini" style="color: #F4F7FC;">Previewing Concept Library resources across curriculum lessons.</span>
            </div>
            <a href="<?php echo esc_url(site_url('/admin/curriculum')); ?>" class="btn">Return to Curriculum Studio</a>
        </div>
    <?php endif; ?>

    <!-- Top Header Card -->
    <section class="cnm-library-header-card" aria-labelledby="cnm-library-page-title">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 14px; flex-wrap: wrap;">
            <div style="min-width: 0; flex: 1 1 280px;">
                <div class="eyebrow" style="color: #F2B84B; font-weight: 800; letter-spacing: 0.06em; font-size: 12px; margin-bottom: 6px;">
                    CNM RECONNECT · CONCEPT LIBRARY
                </div>
                <h1 id="cnm-library-page-title" style="margin: 0 0 6px 0; font-size: 24px; font-weight: 800; color: #F4F7FC; line-height: 1.25;">
                    Concept Library
                </h1>
                <p style="margin: 0; color: #BBC7D8; font-size: 14px; line-height: 1.5; max-width: 72ch;">
                    Search and filter published Concept Visuals, Formula Charts, and Handbook Sections across your entitled RECONNECT chapters. Open any reference directly in its lesson workspace or save it to your canonical bookmarks.
                </p>
            </div>
            <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                <span id="cnm-library-published-summary-pill" class="tag gold" style="font-size: 12.5px; padding: 6px 12px;">
                    <?php echo esc_html((string) $totalPublished); ?> published <?php echo $totalPublished === 1 ? 'resource' : 'resources'; ?>
                </span>
                <a href="<?php echo esc_url(site_url('/dashboard/courses')); ?>" class="btn" id="cnm-library-back-home-btn" style="min-height: 44px; display: inline-flex; align-items: center; gap: 6px;">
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
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#9FB0C7" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="position: absolute; left: 13px; top: 50%; transform: translateY(-50%); pointer-events: none;">
                        <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                    </svg>
                    <input type="search"
                           id="cnm-library-search-input"
                           name="q"
                           class="cnm-library-search-input"
                           style="padding-left: 38px;"
                           value="<?php echo esc_attr($activeQuery); ?>"
                           placeholder="Search concepts, formulas (e.g. I = M R²), diagrams, or handbook topics..."
                           aria-label="Search Concept Library resources"
                           maxlength="100">
                </div>
                <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                    <button type="submit" id="cnm-btn-library-search" class="btn primary" style="min-height: 44px; padding: 8px 16px; font-weight: 700;">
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
            <div id="cnm-library-active-summary-bar" style="display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; margin-top: 14px; padding-top: 12px; border-top: 1px solid rgba(43, 59, 82, 0.7);">
                <div id="cnm-library-results-summary-text" class="mini" style="color: #BBC7D8; font-size: 13px;">
                    <?php if ($libStatus === 'query_failure'): ?>
                        <span style="color: #f87171;">Query failed — your search and filter selections are preserved above.</span>
                    <?php else: ?>
                        Showing <strong id="cnm-library-visible-count" style="color: #F4F7FC;"><?php echo esc_html((string) $filteredCount); ?></strong>
                        of <strong id="cnm-library-total-count" style="color: #F4F7FC;"><?php echo esc_html((string) $totalPublished); ?></strong> published resources
                        <?php if ($hasSearchQuery): ?>
                            matching <strong style="color: #F2B84B;">"<?php echo esc_html($activeQuery); ?>"</strong>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
                <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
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
        <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap; min-width: 0;">
            <button type="button"
                    id="cnm-btn-toggle-occlusion"
                    class="cnm-rcx-occlusion-toggle-btn"
                    role="switch"
                    aria-checked="false">
                <span>🧠 Self-Test Occlusion Mode</span>
                <span id="cnm-occlusion-state-pill" class="cnm-rcx-roi-badge is-cyan">OFF</span>
            </button>
            <span class="mini" style="color: #9FB0C7; font-size: 12.5px;">
                Occludes formula RHS &amp; derivations into instant flashcards — tap to reveal and rate recall.
            </span>
        </div>
        <div class="cnm-rcx-occlusion-counters">
            <span class="cnm-rcx-counter-pill is-got-it">Got It ✓: <strong id="cnm-occlusion-got-it-count">0</strong></span>
            <span class="cnm-rcx-counter-pill is-review-again">Review Again ↻: <strong id="cnm-occlusion-review-again-count">0</strong></span>
            <button type="button" id="cnm-btn-reset-occlusion" class="btn" style="min-height: 44px; padding: 6px 12px; font-size: 12px;">Reset Deck</button>
        </div>
    </section>

    <!-- Restored Return Context Banner -->
    <div id="cnm-library-restored-banner"
         role="status"
         aria-live="polite"
         style="display: <?php echo $restoredItem !== '' ? 'flex' : 'none'; ?>; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; background: rgba(56, 189, 248, 0.1); border: 1px solid rgba(56, 189, 248, 0.4); border-radius: 10px; padding: 10px 14px; margin-bottom: 16px; color: #F4F7FC; font-size: 13.5px;">
        <span>Returned from lesson workspace · Restored your Concept Library search, filters, and list position.</span>
        <button type="button" id="cnm-btn-dismiss-restored-banner" class="btn" style="min-height: 36px; padding: 4px 10px; font-size: 12.5px;">Dismiss</button>
    </div>

    <!-- 1. Loading State (Neutral indicator while querying) -->
    <div id="cnm-library-loading-state"
         role="status"
         aria-live="polite"
         data-state="loading"
         style="display: none; background: #111A2B; border: 1px solid #2B3B52; border-radius: 14px; padding: 36px 20px; text-align: center; margin-bottom: 18px;">
        <div style="display: inline-block; width: 28px; height: 28px; border: 3px solid rgba(242, 184, 75, 0.25); border-top-color: #F2B84B; border-radius: 50%; margin-bottom: 10px;"></div>
        <strong style="display: block; color: #F4F7FC; font-size: 15px; margin-bottom: 4px;">Loading Concept Library resources…</strong>
        <p class="mini" style="margin: 0; color: #9FB0C7; font-size: 13.5px;">Checking published visuals, formula charts, and handbook sections across your entitled chapters.</p>
    </div>

    <!-- 2. Query Failure State (Retryable while keeping search and filters intact) -->
    <div id="cnm-library-error-state"
         role="alert"
         data-state="query_failure"
         style="display: <?php echo ($libStatus === 'query_failure') ? 'block' : 'none'; ?>; background: rgba(248, 113, 113, 0.09); border: 1px solid rgba(248, 113, 113, 0.45); border-radius: 14px; padding: 28px 20px; text-align: center; margin-bottom: 18px;">
        <strong style="display: block; color: #f87171; font-size: 16px; margin-bottom: 6px;">
            Concept Library resources could not be loaded right now.
        </strong>
        <p style="margin: 0 auto 16px auto; color: #BBC7D8; font-size: 14px; max-width: 58ch;">
            A temporary query error prevented loading library results. Your current search query and selected filters remain intact above so you can retry without losing your place.
        </p>
        <div style="display: flex; justify-content: center; gap: 10px; flex-wrap: wrap;">
            <button type="button" id="cnm-btn-library-retry-query" class="btn primary" style="min-height: 44px; font-weight: 700;">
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
            <strong id="cnm-library-empty-heading" style="display: block; color: #F4F7FC; font-size: 16px; margin-bottom: 6px;">
                No Concept Library resources are published for your entitled chapters yet.
            </strong>
            <p id="cnm-library-empty-desc" style="margin: 0 auto 16px auto; color: #BBC7D8; font-size: 14px; max-width: 56ch;">
                Published Concept Visuals, Formula Charts, and Handbook Sections will appear here automatically as chapters are released.
            </p>
        <?php else: ?>
            <strong id="cnm-library-empty-heading" style="display: block; color: #F4F7FC; font-size: 16px; margin-bottom: 6px;">
                <?php if ($hasSearchQuery): ?>
                    No Concept Library resources match "<span id="cnm-library-empty-query-text" style="color: #F2B84B;"><?php echo esc_html($activeQuery); ?></span>".
                <?php else: ?>
                    No Concept Library resources match your selected filters.
                <?php endif; ?>
            </strong>
            <p id="cnm-library-empty-desc" style="margin: 0 auto 16px auto; color: #BBC7D8; font-size: 14px; max-width: 56ch;">
                <?php if ($hasSearchQuery && !$hasActiveFilters): ?>
                    Your search term is kept in the search box above so you can edit or refine it directly.
                <?php elseif ($hasSearchQuery && $hasActiveFilters): ?>
                    Try editing your search term or clearing the active Subject, Chapter, or Resource Type filters.
                <?php else: ?>
                    Try clearing your Subject, Chapter, or Resource Type filters to view all published references.
                <?php endif; ?>
            </p>
            <div style="display: flex; justify-content: center; gap: 10px; flex-wrap: wrap;">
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
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 10px;">
                        <span class="tag cnm-library-type-badge" style="<?php echo esc_attr($typeBadgeStyle); ?> font-weight: 700; font-size: 12px;">
                            <?php echo esc_html($resTypeLabel); ?>
                        </span>
                        <span class="mini" style="color: #9FB0C7; font-size: 12.5px; font-weight: 600;">
                            <?php echo esc_html($subjName . ' · ' . $chapTitle); ?>
                        </span>
                    </div>

                    <!-- Resource Title & Lesson Context -->
                    <h2 class="cnm-library-card-title" data-no-i18n="1" style="margin: 0 0 4px 0; font-size: 16.5px; font-weight: 700; color: #F4F7FC; line-height: 1.35;">
                        <?php echo esc_html($resTitle); ?>
                    </h2>
                    <div class="mini" data-no-i18n="1" style="color: #F2B84B; font-size: 12.5px; margin-bottom: 10px; font-weight: 600;">
                        Lesson: <?php echo esc_html($lessonTitle); ?>
                    </div>

                    <!-- Type-Specific Preview Box -->
                    <div class="cnm-library-card-preview" data-no-i18n="1">
                        <?php if ($resType === 'visual'): ?>
                            <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 6px;">
                                <span class="mini" style="color: #38bdf8; font-weight: 700; font-size: 12px;">
                                    <?php echo esc_html((string) ($res['badge_label'] ?? 'Concept Diagram')); ?>
                                </span>
                                <span class="mini" style="color: #9FB0C7; font-size: 12px;">Interactive SVG Zoom &amp; Pan</span>
                            </div>
                            <?php if ($resSummary !== ''): ?>
                                <div class="cnm-rcx-recall-item" data-recall-key="<?php echo esc_attr($itemKey . '::sum'); ?>">
                                    <p class="mini cnm-rcx-occludable-rhs is-prose" style="margin: 0;">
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
                            <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 8px;">
                                <span class="mini" style="color: #F2B84B; font-weight: 700; font-size: 12px;">
                                    <?php echo esc_html((string) $formulaCount); ?> <?php echo $formulaCount === 1 ? 'Formula Relation' : 'Formula Relations'; ?>
                                </span>
                            </div>
                            <?php if (!empty($previewFormulas)): ?>
                                <div style="display: flex; flex-direction: column; gap: 6px; margin-bottom: 6px;">
                                    <?php foreach ($previewFormulas as $pfIdx => $pf):
                                        $fSplit = $splitFormulaExpression((string) ($pf['expression'] ?? ''), (string) ($pf['name'] ?? ''));
                                    ?>
                                        <div class="cnm-rcx-recall-item" data-recall-key="<?php echo esc_attr($itemKey . '::f' . $pfIdx); ?>">
                                            <div class="cnm-rcx-recall-expr-line">
                                                <code style="font-size: 13px;">
                                                    <?php if ($fSplit['lhs'] !== ''): ?>
                                                        <span class="cnm-rcx-formula-lhs"><?php echo esc_html($fSplit['lhs']); ?></span>
                                                    <?php endif; ?>
                                                    <span class="cnm-rcx-occludable-rhs"><?php echo esc_html($fSplit['rhs']); ?></span>
                                                </code>
                                                <?php if (!empty($pf['units'])): ?>
                                                    <span class="mini" style="color: #9FB0C7; font-size: 11.5px;">SI: <?php echo esc_html((string) $pf['units']); ?></span>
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
                                <p class="mini" style="margin: 0; color: #BBC7D8; font-size: 12.5px; line-height: 1.4;">
                                    <?php echo esc_html($resSummary); ?>
                                </p>
                            <?php endif; ?>
                        <?php else: ?>
                            <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 6px; flex-wrap: wrap;">
                                <span class="mini" style="color: #34d399; font-weight: 700; font-size: 12px;">
                                    <?php echo esc_html((string) ($res['badge_label'] ?? 'Handbook Section')); ?>
                                </span>
                                <?php if (!empty($res['has_pdf'])): ?>
                                    <span class="mini" style="color: #F2B84B; font-size: 12px;">PDF available</span>
                                <?php endif; ?>
                            </div>
                            <?php if ($resSummary !== ''): ?>
                                <div class="cnm-rcx-recall-item" data-recall-key="<?php echo esc_attr($itemKey . '::sum'); ?>">
                                    <p class="mini cnm-rcx-occludable-rhs is-prose" style="margin: 0;">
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
                        <div class="cnm-library-recovery-msg mini" style="color: #F4F7FC; font-size: 12.5px; margin-bottom: 8px;"><?php echo $isUnknownStatus ? 'Saved status could not be verified. Reconcile status to check.' : ''; ?></div>
                        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                            <button type="button" class="btn primary cnm-btn-library-retry-bookmark" style="min-height: 38px; padding: 6px 12px; font-size: 12.5px; font-weight: 700; display: <?php echo $isUnknownStatus ? 'none' : 'inline-flex'; ?>;">
                                Retry
                            </button>
                            <button type="button" class="btn cnm-btn-library-reconcile-bookmark" style="min-height: 38px; padding: 6px 12px; font-size: 12.5px;">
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
        <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 10px;">
            <div>
                <strong style="color: #F2B84B; font-size: 14.5px; display: block;">
                    Temporarily Unavailable Resources (<span id="cnm-library-unavailable-count"><?php echo esc_html((string) $unavailableCount); ?></span>)
                </strong>
                <span class="mini" style="color: #BBC7D8; font-size: 13px;">
                    These references are registered on published lessons, but their underlying media or document file is currently unavailable.
                </span>
            </div>
        </div>
        <div id="cnm-library-unavailable-list" style="display: flex; flex-direction: column; gap: 8px;">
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
                <div class="cnm-library-card-unavailable"
                     data-item-key="<?php echo esc_attr($uKey); ?>"
                     data-resource-state="unavailable"
                     style="background: #070E1B; border: 1px solid #2B3B52; border-radius: 10px; padding: 12px 14px; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
                    <div style="min-width: 0; flex: 1 1 240px;">
                        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 4px;">
                            <span class="tag" style="color: #F2B84B; border-color: rgba(242, 184, 75, 0.4);">Unavailable · <?php echo esc_html($uTypeLabel); ?></span>
                            <span class="mini" style="color: #9FB0C7; font-size: 12px;"><?php echo esc_html($uSubj . ' · ' . $uChap . ' · ' . $uLessonTitle); ?></span>
                        </div>
                        <strong style="display: block; color: #F4F7FC; font-size: 14px; margin-bottom: 2px;"><?php echo esc_html($uTitle); ?></strong>
                        <span class="mini" style="color: #BBC7D8; font-size: 12.5px;"><?php echo esc_html($uReason); ?></span>
                    </div>
                    <a href="<?php echo esc_url($uOpenUrl); ?>" class="btn" style="min-height: 40px; font-size: 13px;">
                        Open lesson workspace &rarr;
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var rootEl = document.getElementById('cnm-concept-library-root');
    if (!rootEl) return;

    var studentId = parseInt(rootEl.getAttribute('data-student-id') || '0', 10);
    var restNonce = (window.wpApiSettings && window.wpApiSettings.nonce) ? window.wpApiSettings.nonce : '';
    var apiBase = '/wp-json/cnm-dashboard/v1';

    var formEl = document.getElementById('cnm-library-filter-form');
    var searchInput = document.getElementById('cnm-library-search-input');
    var btnSearch = document.getElementById('cnm-btn-library-search');
    var btnClearSearch = document.getElementById('cnm-btn-library-clear-search');
    var subjectSelect = document.getElementById('cnm-library-subject-filter');
    var chapterSelect = document.getElementById('cnm-library-chapter-filter');
    var typeInput = document.getElementById('cnm-library-type-input');
    var typePills = Array.prototype.slice.call(document.querySelectorAll('.cnm-library-type-pill'));
    var btnResetFiltersBar = document.getElementById('cnm-btn-library-reset-filters-bar');

    var loadingStateEl = document.getElementById('cnm-library-loading-state');
    var errorStateEl = document.getElementById('cnm-library-error-state');
    var btnRetryQuery = document.getElementById('cnm-btn-library-retry-query');
    var emptyStateEl = document.getElementById('cnm-library-empty-state');
    var emptyHeadingEl = document.getElementById('cnm-library-empty-heading');
    var emptyDescEl = document.getElementById('cnm-library-empty-desc');
    var btnEditSearch = document.getElementById('cnm-btn-library-edit-search');
    var btnClearFilters = document.getElementById('cnm-btn-library-clear-filters');
    var resultsGridEl = document.getElementById('cnm-library-results-grid');
    var resultsSummaryEl = document.getElementById('cnm-library-results-summary-text');
    var unavailableSectionEl = document.getElementById('cnm-library-unavailable-section');
    var unavailableListEl = document.getElementById('cnm-library-unavailable-list');
    var unavailableCountEl = document.getElementById('cnm-library-unavailable-count');
    var restoredBannerEl = document.getElementById('cnm-library-restored-banner');
    var btnDismissRestored = document.getElementById('cnm-btn-dismiss-restored-banner');

    var RETURN_STORAGE_KEY = 'cnm-library-return-state:' + studentId;

    // Authoritative query sequence counter so delayed older responses never overwrite newer queries
    var libraryQuerySeq = 0;

    // Monotonic causal epoch for bookmark confirmations so older Library query snapshots
    // cannot overwrite newer confirmed bookmark outcomes, while subsequent fresh queries can.
    var bookmarkConfirmationEpoch = 0;
    var confirmedBookmarkOutcomes = {};
    var inFlightBookmarkOps = {};

    // Persistent pending bookmark action store scoped to (student_id, lesson_id, reference_type, source_id)
    var pendingBookmarkActions = {};

    function getBookmarkPendingStorageKey(lessonId, refType, sourceId) {
        return 'cnm-lib-bm-pending:u' + String(studentId)
            + ':' + String(parseInt(lessonId || 0, 10))
            + ':' + String(refType || '').toLowerCase()
            + ':' + String(sourceId || '').toLowerCase();
    }

    function recordConfirmedBookmarkOutcome(lessonId, refType, sourceId, isSaved, bookmarkId) {
        var storageKey = getBookmarkPendingStorageKey(lessonId, refType, sourceId);
        var confirmedEpoch = ++bookmarkConfirmationEpoch;
        var cleanSaved = Boolean(isSaved);
        var cleanBmId = cleanSaved ? parseInt(bookmarkId || 0, 10) : 0;
        confirmedBookmarkOutcomes[storageKey] = {
            lesson_id: parseInt(lessonId || 0, 10),
            reference_type: String(refType || '').toLowerCase(),
            source_id: String(sourceId || '').toLowerCase(),
            is_saved: cleanSaved,
            bookmark_id: cleanBmId,
            bookmark_status: cleanSaved ? 'saved' : 'unsaved',
            confirmed_at_epoch: confirmedEpoch
        };
        return confirmedBookmarkOutcomes[storageKey];
    }

    function resolveResourceForLibraryRender(res, queryStartedAtBookmarkEpoch) {
        if (!res || typeof res !== 'object') return res;
        var lessonId = parseInt(res.lesson_id || 0, 10);
        var refType = String(res.reference_type || 'concept_visual').toLowerCase();
        var sourceId = String(res.source_id || '').toLowerCase();
        var storageKey = getBookmarkPendingStorageKey(lessonId, refType, sourceId);

        if (inFlightBookmarkOps[storageKey] || readPendingBookmarkAction(lessonId, refType, sourceId)) {
            return res;
        }

        var confirmed = confirmedBookmarkOutcomes[storageKey];
        if (!confirmed) {
            return res;
        }

        if (typeof queryStartedAtBookmarkEpoch === 'number' && queryStartedAtBookmarkEpoch < confirmed.confirmed_at_epoch) {
            var copy = {};
            for (var k in res) {
                if (Object.prototype.hasOwnProperty.call(res, k)) {
                    copy[k] = res[k];
                }
            }
            copy.is_saved = confirmed.is_saved;
            copy.bookmark_id = confirmed.bookmark_id;
            copy.bookmark_status = confirmed.bookmark_status;
            return copy;
        }

        if (typeof queryStartedAtBookmarkEpoch === 'number' && queryStartedAtBookmarkEpoch >= confirmed.confirmed_at_epoch) {
            var resStatus = String(res.bookmark_status || '');
            if (resStatus !== 'unknown' && res.is_saved !== null) {
                delete confirmedBookmarkOutcomes[storageKey];
            }
        }

        return res;
    }

    function readPendingBookmarkAction(lessonId, refType, sourceId) {
        var storageKey = getBookmarkPendingStorageKey(lessonId, refType, sourceId);
        if (pendingBookmarkActions[storageKey]) {
            return pendingBookmarkActions[storageKey];
        }
        var raw = null;
        try {
            raw = localStorage.getItem(storageKey);
        } catch (e) {}
        if (!raw) {
            try {
                raw = sessionStorage.getItem(storageKey);
            } catch (e2) {}
        }
        if (!raw) return null;
        try {
            var parsed = JSON.parse(raw);
            if (parsed && parseInt(parsed.student_id || 0, 10) === studentId) {
                pendingBookmarkActions[storageKey] = parsed;
                return parsed;
            }
        } catch (err) {}
        return null;
    }

    function writePendingBookmarkAction(record) {
        if (!record) return;
        var storageKey = getBookmarkPendingStorageKey(record.lesson_id, record.reference_type, record.source_id);
        pendingBookmarkActions[storageKey] = record;
        var jsonStr = JSON.stringify(record);
        try {
            localStorage.setItem(storageKey, jsonStr);
        } catch (e) {}
        try {
            sessionStorage.setItem(storageKey, jsonStr);
        } catch (e2) {}
    }

    function clearPendingBookmarkAction(lessonId, refType, sourceId) {
        var storageKey = getBookmarkPendingStorageKey(lessonId, refType, sourceId);
        delete pendingBookmarkActions[storageKey];
        try {
            localStorage.removeItem(storageKey);
        } catch (e) {}
        try {
            sessionStorage.removeItem(storageKey);
        } catch (e2) {}
    }

    function escapeHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function getCurrentFilters() {
        var qVal = searchInput ? searchInput.value.trim() : '';
        var subjVal = subjectSelect ? (subjectSelect.value || 'all') : 'all';
        var chapVal = chapterSelect ? (chapterSelect.value || 'all') : 'all';
        var typeVal = typeInput ? (typeInput.value || 'all') : 'all';
        return {
            q: qVal,
            subject: subjVal,
            chapter: chapVal,
            type: typeVal
        };
    }

    function syncUrlQueryState(filters, itemKeyOpt) {
        try {
            var url = new URL(window.location.href);
            url.searchParams.delete('view');
            if (filters.q) {
                url.searchParams.set('q', filters.q);
            } else {
                url.searchParams.delete('q');
            }
            if (filters.subject && filters.subject !== 'all') {
                url.searchParams.set('subject', filters.subject);
            } else {
                url.searchParams.delete('subject');
            }
            if (filters.chapter && filters.chapter !== 'all') {
                url.searchParams.set('chapter', filters.chapter);
            } else {
                url.searchParams.delete('chapter');
            }
            if (filters.type && filters.type !== 'all') {
                url.searchParams.set('type', filters.type);
            } else {
                url.searchParams.delete('type');
            }
            if (itemKeyOpt) {
                url.searchParams.set('item', itemKeyOpt);
            } else {
                url.searchParams.delete('item');
            }
            window.history.replaceState({}, '', url.toString());
        } catch (e) {}
    }

    function buildLessonOpenUrl(res, filters) {
        var lessonId = parseInt(res.lesson_id || 0, 10);
        var url = new URL(window.location.origin + '/dashboard/courses/lesson/' + lessonId);
        url.searchParams.set('tab', res.open_tab || 'visuals');
        if (res.open_param_key && res.open_param_val) {
            url.searchParams.set(res.open_param_key, res.open_param_val);
        }
        url.searchParams.set('return_to', 'library');
        if (filters.q) url.searchParams.set('lib_q', filters.q);
        if (filters.subject && filters.subject !== 'all') url.searchParams.set('lib_subject', filters.subject);
        if (filters.chapter && filters.chapter !== 'all') url.searchParams.set('lib_chapter', filters.chapter);
        if (filters.type && filters.type !== 'all') url.searchParams.set('lib_type', filters.type);
        if (res.item_key) url.searchParams.set('lib_item', res.item_key);
        return url.toString();
    }

    function refreshAllOpenLinks() {
        var filters = getCurrentFilters();
        var cards = document.querySelectorAll('.cnm-library-resource-card');
        cards.forEach(function(card) {
            var openLink = card.querySelector('.cnm-library-open-link');
            if (!openLink) return;
            var resObj = {
                lesson_id: card.getAttribute('data-lesson-id'),
                open_tab: card.getAttribute('data-open-tab'),
                open_param_key: card.getAttribute('data-open-param-key'),
                open_param_val: card.getAttribute('data-open-param-val'),
                item_key: card.getAttribute('data-item-key')
            };
            openLink.setAttribute('href', buildLessonOpenUrl(resObj, filters));
        });
    }

    function renderResourceCardHtml(res, filters, restoredKey) {
        var itemKey = String(res.item_key || '');
        var resType = String(res.type || 'visual');
        var resTypeLabel = String(res.type_label || 'Concept Visual');
        var refType = String(res.reference_type || 'concept_visual');
        var sourceId = String(res.source_id || '');
        var sourceTitle = String(res.source_title || res.title || '');
        var resTitle = String(res.title || '');
        var resSummary = String(res.summary || '');
        var lessonId = parseInt(res.lesson_id || 0, 10);
        var lessonTitle = String(res.lesson_title || '');
        var subjName = String(res.subject_name || 'Physics');
        var subjKey = String(res.subject_key || 'physics');
        var chapTitle = String(res.chapter_title || '');
        var chapKey = String(res.chapter_key || '');
        var openTab = String(res.open_tab || 'visuals');
        var openParamKey = String(res.open_param_key || '');
        var openParamVal = String(res.open_param_val || '');
        var openUrl = buildLessonOpenUrl(res, filters);
        var bmStatus = String(res.bookmark_status || (res.is_saved === null ? 'unknown' : (res.is_saved ? 'saved' : 'unsaved')));
        var isUnknown = (bmStatus === 'unknown' || res.is_saved === null);
        var isSaved = (!isUnknown && Boolean(res.is_saved));
        var bookmarkId = parseInt(res.bookmark_id || 0, 10);
        var isRestored = (restoredKey && restoredKey === itemKey);

        var typeBadgeStyle = 'color: #38bdf8; border-color: rgba(56, 189, 248, 0.4); background: rgba(56, 189, 248, 0.1);';
        if (resType === 'formula_chart') {
            typeBadgeStyle = 'color: #F2B84B; border-color: rgba(242, 184, 75, 0.45); background: rgba(242, 184, 75, 0.12);';
        } else if (resType === 'handbook') {
            typeBadgeStyle = 'color: #34d399; border-color: rgba(52, 211, 153, 0.45); background: rgba(52, 211, 153, 0.12);';
        }

        var previewInner = '';
        function splitFormulaExprJs(expr, fallbackName) {
            var trimmed = String(expr || '').trim();
            var m = trimmed.match(/^([^=≈≡∝→]+?)\s*([=≈≡∝→])\s*(.+)$/);
            if (m) {
                return { lhs: m[1].trim() + ' ' + m[2] + ' ', rhs: m[3].trim() };
            }
            var fName = String(fallbackName || '').trim();
            return { lhs: fName ? (fName + ': ') : '', rhs: trimmed };
        }

        if (resType === 'visual') {
            previewInner =
                '<div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 6px;">' +
                    '<span class="mini" style="color: #38bdf8; font-weight: 700; font-size: 12px;">' + escapeHtml(res.badge_label || 'Concept Diagram') + '</span>' +
                    '<span class="mini" style="color: #9FB0C7; font-size: 12px;">Interactive SVG Zoom &amp; Pan</span>' +
                '</div>' +
                (resSummary ? (
                    '<div class="cnm-rcx-recall-item" data-recall-key="' + escapeHtml(itemKey + '::sum') + '">' +
                        '<p class="mini cnm-rcx-occludable-rhs is-prose" style="margin: 0;">' + escapeHtml(resSummary) + '</p>' +
                        '<button type="button" class="cnm-rcx-reveal-pill">✨ Tap to Reveal Formula / Takeaway</button>' +
                        '<div class="cnm-rcx-verdict-actions">' +
                            '<button type="button" class="cnm-rcx-btn-got-it" data-verdict="got_it">Got It ✓</button>' +
                            '<button type="button" class="cnm-rcx-btn-review-again" data-verdict="review_again">Review Again ↻</button>' +
                        '</div>' +
                    '</div>'
                ) : '');
        } else if (resType === 'formula_chart') {
            var pFormulas = Array.isArray(res.formulas_preview) ? res.formulas_preview : [];
            var fCount = parseInt(res.formula_count || pFormulas.length, 10);
            var fRows = '';
            pFormulas.forEach(function(pf, pfIdx) {
                var sp = splitFormulaExprJs(pf.expression || '', pf.name || '');
                fRows +=
                    '<div class="cnm-rcx-recall-item" data-recall-key="' + escapeHtml(itemKey + '::f' + pfIdx) + '">' +
                        '<div class="cnm-rcx-recall-expr-line">' +
                            '<code style="font-size: 13px;">' +
                                (sp.lhs ? '<span class="cnm-rcx-formula-lhs">' + escapeHtml(sp.lhs) + '</span>' : '') +
                                '<span class="cnm-rcx-occludable-rhs">' + escapeHtml(sp.rhs) + '</span>' +
                            '</code>' +
                            (pf.units ? '<span class="mini" style="color: #9FB0C7; font-size: 11.5px;">SI: ' + escapeHtml(pf.units) + '</span>' : '') +
                        '</div>' +
                        '<button type="button" class="cnm-rcx-reveal-pill">✨ Tap to Reveal Formula</button>' +
                        '<div class="cnm-rcx-verdict-actions">' +
                            '<button type="button" class="cnm-rcx-btn-got-it" data-verdict="got_it">Got It ✓</button>' +
                            '<button type="button" class="cnm-rcx-btn-review-again" data-verdict="review_again">Review Again ↻</button>' +
                        '</div>' +
                    '</div>';
            });
            previewInner =
                '<div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 8px;">' +
                    '<span class="mini" style="color: #F2B84B; font-weight: 700; font-size: 12px;">' + fCount + ' ' + (fCount === 1 ? 'Formula Relation' : 'Formula Relations') + '</span>' +
                '</div>' +
                (fRows ? '<div style="display: flex; flex-direction: column; gap: 6px; margin-bottom: 6px;">' + fRows + '</div>' : '') +
                (resSummary ? '<p class="mini" style="margin: 0; color: #BBC7D8; font-size: 12.5px; line-height: 1.4;">' + escapeHtml(resSummary) + '</p>' : '');
        } else {
            previewInner =
                '<div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 6px; flex-wrap: wrap;">' +
                    '<span class="mini" style="color: #34d399; font-weight: 700; font-size: 12px;">' + escapeHtml(res.badge_label || 'Handbook Section') + '</span>' +
                    (res.has_pdf ? '<span class="mini" style="color: #F2B84B; font-size: 12px;">PDF available</span>' : '') +
                '</div>' +
                (resSummary ? (
                    '<div class="cnm-rcx-recall-item" data-recall-key="' + escapeHtml(itemKey + '::sum') + '">' +
                        '<p class="mini cnm-rcx-occludable-rhs is-prose" style="margin: 0;">' + escapeHtml(resSummary) + '</p>' +
                        '<button type="button" class="cnm-rcx-reveal-pill">✨ Tap to Reveal Derivation</button>' +
                        '<div class="cnm-rcx-verdict-actions">' +
                            '<button type="button" class="cnm-rcx-btn-got-it" data-verdict="got_it">Got It ✓</button>' +
                            '<button type="button" class="cnm-rcx-btn-review-again" data-verdict="review_again">Review Again ↻</button>' +
                        '</div>' +
                    '</div>'
                ) : '');
        }

        var btnLabel = isUnknown ? 'Status unknown' : (isSaved ? '✓ Saved' : 'Save reference');
        var dataIsSavedAttr = isUnknown ? 'unknown' : (isSaved ? '1' : '0');

        return (
            '<article id="lib-card-' + escapeHtml(itemKey) + '" ' +
                'class="cnm-library-resource-card' + (isRestored ? ' is-restored-target' : '') + '" ' +
                'data-item-key="' + escapeHtml(itemKey) + '" ' +
                'data-resource-type="' + escapeHtml(resType) + '" ' +
                'data-reference-type="' + escapeHtml(refType) + '" ' +
                'data-source-id="' + escapeHtml(sourceId) + '" ' +
                'data-source-title="' + escapeHtml(sourceTitle) + '" ' +
                'data-resource-title="' + escapeHtml(resTitle) + '" ' +
                'data-lesson-id="' + lessonId + '" ' +
                'data-lesson-title="' + escapeHtml(lessonTitle) + '" ' +
                'data-subject-key="' + escapeHtml(subjKey) + '" ' +
                'data-subject-name="' + escapeHtml(subjName) + '" ' +
                'data-chapter-key="' + escapeHtml(chapKey) + '" ' +
                'data-chapter-title="' + escapeHtml(chapTitle) + '" ' +
                'data-open-tab="' + escapeHtml(openTab) + '" ' +
                'data-open-param-key="' + escapeHtml(openParamKey) + '" ' +
                'data-open-param-val="' + escapeHtml(openParamVal) + '" ' +
                'data-bookmark-status="' + escapeHtml(bmStatus) + '" ' +
                'data-is-saved="' + dataIsSavedAttr + '" ' +
                'data-bookmark-id="' + bookmarkId + '">' +
                '<div>' +
                    '<div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 10px;">' +
                        '<span class="tag cnm-library-type-badge" style="' + typeBadgeStyle + ' font-weight: 700; font-size: 12px;">' + escapeHtml(resTypeLabel) + '</span>' +
                        '<span class="mini" style="color: #9FB0C7; font-size: 12.5px; font-weight: 600;">' + escapeHtml(subjName + ' · ' + chapTitle) + '</span>' +
                    '</div>' +
                    '<h2 class="cnm-library-card-title" data-no-i18n="1" style="margin: 0 0 4px 0; font-size: 16.5px; font-weight: 700; color: #F4F7FC; line-height: 1.35;">' + escapeHtml(resTitle) + '</h2>' +
                    '<div class="mini" data-no-i18n="1" style="color: #F2B84B; font-size: 12.5px; margin-bottom: 10px; font-weight: 600;">Lesson: ' + escapeHtml(lessonTitle) + '</div>' +
                    '<div class="cnm-library-card-preview" data-no-i18n="1">' + previewInner + '</div>' +
                '</div>' +
                '<div>' +
                    '<div class="cnm-library-card-actions">' +
                        '<a href="' + escapeHtml(openUrl) + '" class="btn primary cnm-library-open-link" data-item-key="' + escapeHtml(itemKey) + '" aria-label="Open ' + escapeHtml(resTitle) + ' in lesson">Open in lesson &rarr;</a>' +
                        '<button type="button" class="btn cnm-library-bookmark-btn' + (isSaved ? ' is-saved' : '') + '" ' +
                            'data-item-key="' + escapeHtml(itemKey) + '" ' +
                            'data-lesson-id="' + lessonId + '" ' +
                            'data-reference-type="' + escapeHtml(refType) + '" ' +
                            'data-source-id="' + escapeHtml(sourceId) + '" ' +
                            'data-source-title="' + escapeHtml(sourceTitle) + '" ' +
                            'data-resource-title="' + escapeHtml(resTitle) + '" ' +
                            'data-bookmark-status="' + escapeHtml(bmStatus) + '" ' +
                            'data-is-saved="' + dataIsSavedAttr + '" ' +
                            'data-bookmark-id="' + bookmarkId + '" ' +
                            'aria-pressed="' + (isSaved ? 'true' : 'false') + '">' +
                            btnLabel +
                        '</button>' +
                    '</div>' +
                    '<div class="cnm-library-card-recovery" role="alert" style="display: ' + (isUnknown ? 'block' : 'none') + '; margin-top: 10px; background: rgba(242, 184, 75, 0.1); border: 1px solid rgba(242, 184, 75, 0.45); border-radius: 8px; padding: 10px 12px;">' +
                        '<div class="cnm-library-recovery-msg mini" style="color: #F4F7FC; font-size: 12.5px; margin-bottom: 8px;">' + (isUnknown ? 'Saved status could not be verified. Reconcile status to check.' : '') + '</div>' +
                        '<div style="display: flex; gap: 8px; flex-wrap: wrap;">' +
                            '<button type="button" class="btn primary cnm-btn-library-retry-bookmark" style="min-height: 38px; padding: 6px 12px; font-size: 12.5px; font-weight: 700; display: ' + (isUnknown ? 'none' : 'inline-flex') + ';">Retry</button>' +
                            '<button type="button" class="btn cnm-btn-library-reconcile-bookmark" style="min-height: 38px; padding: 6px 12px; font-size: 12.5px;">Reconcile status</button>' +
                        '</div>' +
                    '</div>' +
                '</div>' +
            '</article>'
        );
    }

    function updateChapterSelectOptions(chapters, selectedChapter) {
        if (!chapterSelect || !Array.isArray(chapters)) return;
        var html = '<option value="all">All Chapters</option>';
        var foundSelected = (selectedChapter === 'all');
        chapters.forEach(function(chap) {
            var cKey = String(chap.key || '').toLowerCase();
            var cTitle = String(chap.title || '');
            var cSubjKey = String(chap.subject_key || '').toLowerCase();
            var cCount = parseInt(chap.count || 0, 10);
            var isSel = (cKey === selectedChapter);
            if (isSel) foundSelected = true;
            html += '<option value="' + escapeHtml(cKey) + '" data-subject-key="' + escapeHtml(cSubjKey) + '"' + (isSel ? ' selected' : '') + '>' +
                escapeHtml(cTitle + ' (' + cCount + ')') +
            '</option>';
        });
        chapterSelect.innerHTML = html;
        if (!foundSelected) {
            chapterSelect.value = 'all';
        }
    }

    function applyLibraryPayloadToDom(library, queryStartedAtBookmarkEpoch) {
        var filters = library.active_filters || getCurrentFilters();
        var activeSubj = String(filters.subject || 'all').toLowerCase();
        var activeChap = String(filters.chapter || 'all').toLowerCase();
        var activeType = String(filters.type || 'all').toLowerCase();
        var activeQ = String(filters.q || '').trim();

        var hasFilters = (activeSubj !== 'all' || activeChap !== 'all' || activeType !== 'all');
        var hasQ = (activeQ !== '');

        rootEl.setAttribute('data-library-status', 'ok');
        rootEl.setAttribute('data-active-subject', activeSubj);
        rootEl.setAttribute('data-active-chapter', activeChap);
        rootEl.setAttribute('data-active-type', activeType);
        rootEl.setAttribute('data-active-query', activeQ);

        if (searchInput && searchInput.value !== activeQ) {
            searchInput.value = activeQ;
        }
        if (subjectSelect && subjectSelect.value !== activeSubj) {
            subjectSelect.value = activeSubj;
        }
        if (typeInput && typeInput.value !== activeType) {
            typeInput.value = activeType;
        }

        var totalPub = parseInt(library.total_published || 0, 10);
        var filtCount = parseInt(library.filtered_count || 0, 10);
        rootEl.setAttribute('data-total-published', String(totalPub));
        rootEl.setAttribute('data-filtered-count', String(filtCount));
        rootEl.setAttribute('data-bookmarks-status', String(library.bookmarks_status || 'ok'));

        var pubPillEl = document.getElementById('cnm-library-published-summary-pill');
        if (pubPillEl) {
            pubPillEl.textContent = String(totalPub) + ' published ' + (totalPub === 1 ? 'resource' : 'resources');
        }

        // Update chapter dropdown options scoped to active subject
        if (Array.isArray(library.chapters)) {
            updateChapterSelectOptions(library.chapters, activeChap);
        }
        if (chapterSelect && chapterSelect.value !== activeChap) {
            chapterSelect.value = activeChap;
        }

        syncUrlQueryState({
            q: activeQ,
            subject: activeSubj,
            chapter: activeChap,
            type: activeType
        }, '');

        // Update type pill counts and active state
        var tCounts = library.type_counts || {};
        var countAllEl = document.getElementById('cnm-library-count-all');
        var countVisEl = document.getElementById('cnm-library-count-visual');
        var countFormEl = document.getElementById('cnm-library-count-formula');
        var countHbEl = document.getElementById('cnm-library-count-handbook');
        if (countAllEl && tCounts.all != null) countAllEl.textContent = String(tCounts.all);
        if (countVisEl && tCounts.visual != null) countVisEl.textContent = String(tCounts.visual);
        if (countFormEl && tCounts.formula_chart != null) countFormEl.textContent = String(tCounts.formula_chart);
        if (countHbEl && tCounts.handbook != null) countHbEl.textContent = String(tCounts.handbook);

        typePills.forEach(function(pill) {
            var pType = pill.getAttribute('data-type') || 'all';
            var isMatch = (pType === activeType);
            pill.classList.toggle('active', isMatch);
            pill.setAttribute('aria-pressed', isMatch ? 'true' : 'false');
        });

        if (btnClearSearch) {
            btnClearSearch.style.display = hasQ ? 'inline-flex' : 'none';
        }
        if (btnResetFiltersBar) {
            btnResetFiltersBar.style.display = hasFilters ? 'inline-flex' : 'none';
        }

        if (resultsSummaryEl) {
            var summaryHtml = 'Showing <strong id="cnm-library-visible-count" style="color: #F4F7FC;">' + filtCount + '</strong> of <strong id="cnm-library-total-count" style="color: #F4F7FC;">' + totalPub + '</strong> published resources';
            if (hasQ) {
                summaryHtml += ' matching <strong style="color: #F2B84B;">"' + escapeHtml(activeQ) + '"</strong>';
            }
            resultsSummaryEl.innerHTML = summaryHtml;
        }

        if (loadingStateEl) loadingStateEl.style.display = 'none';
        if (errorStateEl) errorStateEl.style.display = 'none';

        var resources = Array.isArray(library.resources) ? library.resources : [];
        var restoredKey = rootEl.getAttribute('data-restored-item') || '';

        if (resources.length === 0) {
            if (resultsGridEl) {
                resultsGridEl.innerHTML = '';
                resultsGridEl.style.display = 'none';
            }
            if (emptyStateEl) {
                emptyStateEl.style.display = 'block';
                if (emptyHeadingEl) {
                    if (totalPub === 0 && !hasQ && !hasFilters) {
                        emptyHeadingEl.textContent = 'No Concept Library resources are published for your entitled chapters yet.';
                    } else if (hasQ) {
                        emptyHeadingEl.innerHTML = 'No Concept Library resources match "<span id="cnm-library-empty-query-text" style="color: #F2B84B;">' + escapeHtml(activeQ) + '</span>".';
                    } else {
                        emptyHeadingEl.textContent = 'No Concept Library resources match your selected filters.';
                    }
                }
                if (emptyDescEl) {
                    if (hasQ && !hasFilters) {
                        emptyDescEl.textContent = 'Your search term is kept in the search box above so you can edit or refine it directly.';
                    } else if (hasQ && hasFilters) {
                        emptyDescEl.textContent = 'Try editing your search term or clearing the active Subject, Chapter, or Resource Type filters.';
                    } else {
                        emptyDescEl.textContent = 'Try clearing your Subject, Chapter, or Resource Type filters to view all published references.';
                    }
                }
                if (btnEditSearch) {
                    btnEditSearch.style.display = (hasQ || !hasFilters) ? 'inline-flex' : 'none';
                    btnEditSearch.classList.toggle('primary', !hasFilters);
                }
                if (btnClearFilters) {
                    btnClearFilters.style.display = hasFilters ? 'inline-flex' : 'none';
                    btnClearFilters.classList.toggle('primary', hasFilters);
                }
            }
        } else {
            if (emptyStateEl) emptyStateEl.style.display = 'none';
            if (resultsGridEl) {
                var cardsHtml = '';
                resources.forEach(function(res) {
                    var resolvedRes = resolveResourceForLibraryRender(res, queryStartedAtBookmarkEpoch);
                    cardsHtml += renderResourceCardHtml(resolvedRes, filters, restoredKey);
                });
                resultsGridEl.innerHTML = cardsHtml;
                resultsGridEl.style.display = 'grid';
                if (typeof window.cnmRenderMath === 'function') {
                    window.cnmRenderMath(resultsGridEl);
                }
                restoreAllPendingCardRecoveries();
                if (typeof syncLibraryOcclusionDom === 'function') {
                    syncLibraryOcclusionDom();
                }
            }
        }

        // Unavailable resources section
        var unavList = Array.isArray(library.unavailable_resources) ? library.unavailable_resources : [];
        if (unavailableSectionEl) {
            if (unavList.length > 0) {
                unavailableSectionEl.style.display = 'block';
                if (unavailableCountEl) unavailableCountEl.textContent = String(unavList.length);
                if (unavailableListEl) {
                    var uHtml = '';
                    unavList.forEach(function(u) {
                        var uLessonUrl = window.location.origin + '/dashboard/courses/lesson/' + parseInt(u.lesson_id || 0, 10) + '?tab=' + encodeURIComponent(u.open_tab || 'visuals') + '&return_to=library';
                        uHtml +=
                            '<div class="cnm-library-card-unavailable" data-item-key="' + escapeHtml(u.item_key || '') + '" data-resource-state="unavailable" style="background: #070E1B; border: 1px solid #2B3B52; border-radius: 10px; padding: 12px 14px; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">' +
                                '<div style="min-width: 0; flex: 1 1 240px;">' +
                                    '<div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 4px;">' +
                                        '<span class="tag" style="color: #F2B84B; border-color: rgba(242, 184, 75, 0.4);">Unavailable · ' + escapeHtml(u.type_label || 'Resource') + '</span>' +
                                        '<span class="mini" style="color: #9FB0C7; font-size: 12px;">' + escapeHtml((u.subject_name || '') + ' · ' + (u.chapter_title || '') + ' · ' + (u.lesson_title || '')) + '</span>' +
                                    '</div>' +
                                    '<strong style="display: block; color: #F4F7FC; font-size: 14px; margin-bottom: 2px;">' + escapeHtml(u.title || 'Unavailable Resource') + '</strong>' +
                                    '<span class="mini" style="color: #BBC7D8; font-size: 12.5px;">' + escapeHtml(u.reason || 'Resource file is currently unavailable.') + '</span>' +
                                '</div>' +
                                '<a href="' + escapeHtml(uLessonUrl) + '" class="btn" style="min-height: 40px; font-size: 13px;">Open lesson workspace &rarr;</a>' +
                            '</div>';
                    });
                    unavailableListEl.innerHTML = uHtml;
                }
            } else {
                unavailableSectionEl.style.display = 'none';
            }
        }
    }

    function executeLibraryQuery() {
        var reqSeq = ++libraryQuerySeq;
        var queryStartedAtBookmarkEpoch = bookmarkConfirmationEpoch;
        var filters = getCurrentFilters();
        syncUrlQueryState(filters, '');

        if (loadingStateEl) loadingStateEl.style.display = 'block';
        if (errorStateEl) errorStateEl.style.display = 'none';
        if (emptyStateEl) emptyStateEl.style.display = 'none';
        if (resultsGridEl) resultsGridEl.style.display = 'none';

        var queryUrl = new URL(window.location.origin + apiBase + '/courses/library');
        if (filters.q) queryUrl.searchParams.set('q', filters.q);
        if (filters.subject && filters.subject !== 'all') queryUrl.searchParams.set('subject', filters.subject);
        if (filters.chapter && filters.chapter !== 'all') queryUrl.searchParams.set('chapter', filters.chapter);
        if (filters.type && filters.type !== 'all') queryUrl.searchParams.set('type', filters.type);

        return fetch(queryUrl.toString(), {
            method: 'GET',
            headers: {
                'Accept': 'application/json',
                'X-WP-Nonce': restNonce
            }
        })
        .then(function(res) {
            return res.json().then(function(body) {
                return { status: res.status, ok: res.ok, body: body };
            });
        })
        .then(function(result) {
            if (reqSeq !== libraryQuerySeq) {
                return;
            }
            if (!result.ok || !result.body || !result.body.success || !result.body.library) {
                throw new Error((result.body && result.body.message) ? result.body.message : 'Query failed');
            }
            applyLibraryPayloadToDom(result.body.library, queryStartedAtBookmarkEpoch);
        })
        .catch(function() {
            if (reqSeq !== libraryQuerySeq) {
                return;
            }
            if (loadingStateEl) loadingStateEl.style.display = 'none';
            if (emptyStateEl) emptyStateEl.style.display = 'none';
            if (resultsGridEl) resultsGridEl.style.display = 'none';
            if (errorStateEl) errorStateEl.style.display = 'block';
            rootEl.setAttribute('data-library-status', 'query_failure');
            if (resultsSummaryEl) {
                resultsSummaryEl.innerHTML = '<span style="color: #f87171;">Query failed — your search and filter selections are preserved above.</span>';
            }
        });
    }
    window.__cnmExecuteLibraryQuery = executeLibraryQuery;

    if (formEl) {
        formEl.addEventListener('submit', function(e) {
            e.preventDefault();
            executeLibraryQuery();
        });
    }

    if (subjectSelect) {
        subjectSelect.addEventListener('change', function() {
            if (chapterSelect) chapterSelect.value = 'all';
            executeLibraryQuery();
        });
    }

    if (chapterSelect) {
        chapterSelect.addEventListener('change', function() {
            executeLibraryQuery();
        });
    }

    typePills.forEach(function(pill) {
        pill.addEventListener('click', function() {
            var nextType = pill.getAttribute('data-type') || 'all';
            if (typeInput) typeInput.value = nextType;
            typePills.forEach(function(p) {
                var match = (p.getAttribute('data-type') === nextType);
                p.classList.toggle('active', match);
                p.setAttribute('aria-pressed', match ? 'true' : 'false');
            });
            executeLibraryQuery();
        });
    });

    if (btnClearSearch) {
        btnClearSearch.addEventListener('click', function() {
            if (searchInput) {
                searchInput.value = '';
                searchInput.focus();
            }
            executeLibraryQuery();
        });
    }

    // "Edit search" focuses and selects the search input WITHOUT wiping the student's query
    if (btnEditSearch) {
        btnEditSearch.addEventListener('click', function() {
            if (searchInput) {
                searchInput.focus();
                if (typeof searchInput.select === 'function') {
                    searchInput.select();
                }
            }
        });
    }

    function clearOnlyFilters() {
        if (subjectSelect) subjectSelect.value = 'all';
        if (chapterSelect) chapterSelect.value = 'all';
        if (typeInput) typeInput.value = 'all';
        typePills.forEach(function(p) {
            var isAll = (p.getAttribute('data-type') === 'all');
            p.classList.toggle('active', isAll);
            p.setAttribute('aria-pressed', isAll ? 'true' : 'false');
        });
        executeLibraryQuery();
    }

    if (btnClearFilters) {
        btnClearFilters.addEventListener('click', clearOnlyFilters);
    }
    if (btnResetFiltersBar) {
        btnResetFiltersBar.addEventListener('click', clearOnlyFilters);
    }

    if (btnRetryQuery) {
        btnRetryQuery.addEventListener('click', function() {
            executeLibraryQuery();
        });
    }

    if (btnDismissRestored && restoredBannerEl) {
        btnDismissRestored.addEventListener('click', function() {
            restoredBannerEl.style.display = 'none';
        });
    }

    // Save return scroll position & item key before navigating to lesson player
    rootEl.addEventListener('click', function(e) {
        var openLink = e.target.closest('.cnm-library-open-link');
        if (openLink) {
            var itemKey = openLink.getAttribute('data-item-key') || '';
            var filters = getCurrentFilters();
            var card = openLink.closest('.cnm-library-resource-card');
            if (card) {
                var updatedHref = buildLessonOpenUrl({
                    lesson_id: card.getAttribute('data-lesson-id'),
                    open_tab: card.getAttribute('data-open-tab'),
                    open_param_key: card.getAttribute('data-open-param-key'),
                    open_param_val: card.getAttribute('data-open-param-val'),
                    item_key: itemKey
                }, filters);
                openLink.setAttribute('href', updatedHref);
            }
            try {
                sessionStorage.setItem(RETURN_STORAGE_KEY, JSON.stringify({
                    q: filters.q,
                    subject: filters.subject,
                    chapter: filters.chapter,
                    type: filters.type,
                    item_key: itemKey,
                    scroll_y: window.scrollY || window.pageYOffset || 0,
                    saved_at: Date.now()
                }));
            } catch (err) {}
        }
    });

    // Restore list position on return from lesson player
    function restoreReturnContextOnLoad() {
        var restoredKey = rootEl.getAttribute('data-restored-item') || '';
        var storedState = null;
        try {
            var raw = sessionStorage.getItem(RETURN_STORAGE_KEY);
            if (raw) storedState = JSON.parse(raw);
        } catch (e) {}

        if (restoredKey) {
            var targetCard = document.getElementById('lib-card-' + restoredKey);
            if (targetCard) {
                targetCard.classList.add('is-restored-target');
                if (typeof targetCard.scrollIntoView === 'function') {
                    targetCard.scrollIntoView({ behavior: 'auto', block: 'center' });
                }
            } else if (storedState && typeof storedState.scroll_y === 'number') {
                window.scrollTo(0, storedState.scroll_y);
            }
        }
    }
    restoreReturnContextOnLoad();

    // ------------------------------------------------------------------
    // Canonical Bookmark Save / Remove & Interrupted-Response Recovery
    // ------------------------------------------------------------------
    function findCardByResourceIdentity(lessonId, refType, sourceId) {
        var targetLessonId = parseInt(lessonId || 0, 10);
        var targetRefType = String(refType || '').toLowerCase();
        var targetSourceId = String(sourceId || '').toLowerCase();
        var cards = document.querySelectorAll('.cnm-library-resource-card');
        for (var i = 0; i < cards.length; i++) {
            var c = cards[i];
            var cLessonId = parseInt(c.getAttribute('data-lesson-id') || '0', 10);
            var cRefType = String(c.getAttribute('data-reference-type') || '').toLowerCase();
            var cSourceId = String(c.getAttribute('data-source-id') || '').toLowerCase();
            if (cLessonId === targetLessonId && cRefType === targetRefType && cSourceId === targetSourceId) {
                return c;
            }
        }
        return null;
    }

    function setCardRecoveryButtonsDisabled(card, isDisabled, reconcileText) {
        if (!card) return;
        var recoveryBox = card.querySelector('.cnm-library-card-recovery');
        if (!recoveryBox) return;
        var retryBtn = recoveryBox.querySelector('.cnm-btn-library-retry-bookmark');
        var reconcileBtn = recoveryBox.querySelector('.cnm-btn-library-reconcile-bookmark');
        if (retryBtn) {
            retryBtn.disabled = Boolean(isDisabled);
        }
        if (reconcileBtn) {
            reconcileBtn.disabled = Boolean(isDisabled);
            if (reconcileText) {
                reconcileBtn.textContent = reconcileText;
            }
        }
    }

    function applyCardBookmarkConfirmedState(card, isSaved, bookmarkId) {
        if (!card) return;
        var cleanBmId = isSaved ? parseInt(bookmarkId || 0, 10) : 0;
        card.removeAttribute('data-pending-op');
        card.setAttribute('data-bookmark-status', isSaved ? 'saved' : 'unsaved');
        card.setAttribute('data-is-saved', isSaved ? '1' : '0');
        card.setAttribute('data-bookmark-id', String(cleanBmId));

        var btn = card.querySelector('.cnm-library-bookmark-btn');
        if (btn) {
            btn.disabled = false;
            btn.setAttribute('data-bookmark-status', isSaved ? 'saved' : 'unsaved');
            btn.setAttribute('data-is-saved', isSaved ? '1' : '0');
            btn.setAttribute('data-bookmark-id', String(cleanBmId));
            btn.setAttribute('aria-pressed', isSaved ? 'true' : 'false');
            btn.classList.toggle('is-saved', isSaved);
            btn.textContent = isSaved ? '✓ Saved' : 'Save reference';
        }

        setCardRecoveryButtonsDisabled(card, false, 'Reconcile status');
        var recoveryBox = card.querySelector('.cnm-library-card-recovery');
        if (recoveryBox) {
            recoveryBox.style.display = 'none';
        }
    }

    function applyCardBookmarkUnknownState(card) {
        if (!card) return;
        card.removeAttribute('data-pending-op');
        card.setAttribute('data-bookmark-status', 'unknown');
        card.setAttribute('data-is-saved', 'unknown');
        card.setAttribute('data-bookmark-id', '0');

        var btn = card.querySelector('.cnm-library-bookmark-btn');
        if (btn) {
            btn.disabled = false;
            btn.setAttribute('data-bookmark-status', 'unknown');
            btn.setAttribute('data-is-saved', 'unknown');
            btn.setAttribute('data-bookmark-id', '0');
            btn.setAttribute('aria-pressed', 'false');
            btn.classList.remove('is-saved');
            btn.textContent = 'Status unknown';
        }

        setCardRecoveryButtonsDisabled(card, false, 'Reconcile status');
        var recoveryBox = card.querySelector('.cnm-library-card-recovery');
        if (recoveryBox) {
            var msgEl = recoveryBox.querySelector('.cnm-library-recovery-msg');
            var retryBtn = recoveryBox.querySelector('.cnm-btn-library-retry-bookmark');
            if (msgEl) msgEl.textContent = 'Saved status could not be verified. Reconcile status to check.';
            if (retryBtn) retryBtn.style.display = 'none';
            recoveryBox.style.display = 'block';
        }
    }

    function showCardBookmarkRecovery(card, message, retryLabel) {
        if (!card) return;
        var btn = card.querySelector('.cnm-library-bookmark-btn');
        if (btn) {
            btn.disabled = false;
            var savedAttr = card.getAttribute('data-is-saved') || '0';
            if (savedAttr === 'unknown') {
                btn.classList.remove('is-saved');
                btn.setAttribute('aria-pressed', 'false');
                btn.textContent = 'Status unknown';
            } else {
                var currentlySaved = (savedAttr === '1');
                btn.classList.toggle('is-saved', currentlySaved);
                btn.setAttribute('aria-pressed', currentlySaved ? 'true' : 'false');
                btn.textContent = currentlySaved ? '✓ Saved' : 'Save reference';
            }
        }
        setCardRecoveryButtonsDisabled(card, false, 'Reconcile status');
        var recoveryBox = card.querySelector('.cnm-library-card-recovery');
        if (recoveryBox) {
            var msgEl = recoveryBox.querySelector('.cnm-library-recovery-msg');
            var retryBtn = recoveryBox.querySelector('.cnm-btn-library-retry-bookmark');
            if (msgEl) msgEl.textContent = message;
            if (retryBtn) {
                retryBtn.disabled = false;
                if (retryLabel) {
                    retryBtn.textContent = retryLabel;
                    retryBtn.style.display = 'inline-flex';
                } else {
                    retryBtn.style.display = 'none';
                }
            }
            recoveryBox.style.display = 'block';
        }
    }

    function restoreAllPendingCardRecoveries() {
        var cards = document.querySelectorAll('.cnm-library-resource-card');
        cards.forEach(function(card) {
            var lessonId = parseInt(card.getAttribute('data-lesson-id') || '0', 10);
            var refType = card.getAttribute('data-reference-type') || 'concept_visual';
            var sourceId = card.getAttribute('data-source-id') || '';
            var storageKey = getBookmarkPendingStorageKey(lessonId, refType, sourceId);
            var inFlight = inFlightBookmarkOps[storageKey] || null;
            var pending = readPendingBookmarkAction(lessonId, refType, sourceId);

            if (inFlight && inFlight.kind === 'mutation') {
                card.setAttribute('data-pending-op', inFlight.op);
                if (inFlight.action_id) {
                    card.setAttribute('data-last-action-id', inFlight.action_id);
                }
                if (inFlight.op === 'remove' && inFlight.bookmark_id > 0) {
                    card.setAttribute('data-is-saved', '1');
                    card.setAttribute('data-bookmark-id', String(inFlight.bookmark_id));
                } else if (inFlight.op === 'save') {
                    card.setAttribute('data-is-saved', '0');
                }
                var btnInFlight = card.querySelector('.cnm-library-bookmark-btn');
                if (btnInFlight) {
                    btnInFlight.disabled = true;
                    btnInFlight.textContent = (inFlight.op === 'remove') ? 'Removing…' : 'Saving…';
                }
                var recBoxInFlight = card.querySelector('.cnm-library-card-recovery');
                if (recBoxInFlight) {
                    recBoxInFlight.style.display = 'none';
                }
                setCardRecoveryButtonsDisabled(card, true, 'Reconcile status');
                return;
            }

            if (pending && pending.op) {
                card.setAttribute('data-pending-op', pending.op);
                card.setAttribute('data-bookmark-status', 'pending_recovery');
                if (pending.action_id) {
                    card.setAttribute('data-last-action-id', pending.action_id);
                }
                if (pending.op === 'save') {
                    // Do not show confirmed Saved until recovery or reconciliation completes
                    card.setAttribute('data-is-saved', '0');
                    var btnSave = card.querySelector('.cnm-library-bookmark-btn');
                    if (btnSave) {
                        btnSave.setAttribute('data-bookmark-status', 'pending_recovery');
                        btnSave.setAttribute('data-is-saved', '0');
                        btnSave.setAttribute('aria-pressed', 'false');
                        btnSave.classList.remove('is-saved');
                    }
                    showCardBookmarkRecovery(
                        card,
                        'Save could not be confirmed due to a network or server interruption. Retry with the same action ID or reconcile status.',
                        'Retry save'
                    );
                } else {
                    // Do not show confirmed Unsaved until recovery or reconciliation completes
                    var remBmId = (pending.removal_target && pending.removal_target.bookmark_id)
                        ? parseInt(pending.removal_target.bookmark_id, 10)
                        : parseInt(pending.bookmark_id || card.getAttribute('data-bookmark-id') || '0', 10);
                    card.setAttribute('data-is-saved', '1');
                    if (remBmId > 0) {
                        card.setAttribute('data-bookmark-id', String(remBmId));
                    }
                    var btnRem = card.querySelector('.cnm-library-bookmark-btn');
                    if (btnRem) {
                        btnRem.setAttribute('data-bookmark-status', 'pending_recovery');
                        btnRem.setAttribute('data-is-saved', '1');
                        if (remBmId > 0) {
                            btnRem.setAttribute('data-bookmark-id', String(remBmId));
                        }
                        btnRem.setAttribute('aria-pressed', 'true');
                        btnRem.classList.add('is-saved');
                    }
                    showCardBookmarkRecovery(
                        card,
                        'Removal could not be confirmed due to a network or server interruption. Retry removal or reconcile status.',
                        'Retry remove'
                    );
                }
                if (inFlight && inFlight.kind === 'reconcile') {
                    var btnRec = card.querySelector('.cnm-library-bookmark-btn');
                    if (btnRec) btnRec.disabled = true;
                    setCardRecoveryButtonsDisabled(card, true, 'Checking…');
                }
            } else if (card.getAttribute('data-bookmark-status') === 'unknown' || card.getAttribute('data-is-saved') === 'unknown') {
                applyCardBookmarkUnknownState(card);
                if (inFlight && inFlight.kind === 'reconcile') {
                    var btnUnk = card.querySelector('.cnm-library-bookmark-btn');
                    if (btnUnk) btnUnk.disabled = true;
                    setCardRecoveryButtonsDisabled(card, true, 'Checking…');
                }
            }
        });
    }
    restoreAllPendingCardRecoveries();

    function reconcileCardBookmarkStatus(card, allowInFlightBypass) {
        if (!card) return Promise.resolve();
        var lessonId = parseInt(card.getAttribute('data-lesson-id') || '0', 10);
        var refType = (card.getAttribute('data-reference-type') || 'concept_visual').toLowerCase();
        var sourceId = (card.getAttribute('data-source-id') || '').toLowerCase();
        var storageKey = getBookmarkPendingStorageKey(lessonId, refType, sourceId);
        if (!allowInFlightBypass && inFlightBookmarkOps[storageKey]) {
            return inFlightBookmarkOps[storageKey].promise;
        }
        var expectedResourceKey = refType + ':' + sourceId;

        var liveStartCard = findCardByResourceIdentity(lessonId, refType, sourceId) || card;
        var startBtn = liveStartCard ? liveStartCard.querySelector('.cnm-library-bookmark-btn') : null;
        if (startBtn) {
            startBtn.disabled = true;
        }
        setCardRecoveryButtonsDisabled(liveStartCard, true, 'Checking…');

        var reconcilePromise = fetch(apiBase + '/courses/lessons/' + lessonId + '/bookmarks', {
            method: 'GET',
            headers: {
                'Accept': 'application/json',
                'X-WP-Nonce': restNonce
            }
        })
        .then(function(res) {
            return res.json().then(function(body) {
                return { ok: res.ok, status: res.status, body: body };
            });
        })
        .then(function(result) {
            delete inFlightBookmarkOps[storageKey];
            var targetCard = findCardByResourceIdentity(lessonId, refType, sourceId) || card;
            setCardRecoveryButtonsDisabled(targetCard, false, 'Reconcile status');
            var data = result.body;
            if (!result.ok || !data || !data.success || !Array.isArray(data.bookmarks)) {
                throw new Error('Reconcile lookup failed');
            }
            var matched = null;
            for (var i = 0; i < data.bookmarks.length; i++) {
                var bm = data.bookmarks[i];
                var bmLessonId = parseInt(bm.lesson_id || lessonId, 10);
                var bmRefType = String(bm.reference_type || '').toLowerCase();
                var bmSourceId = String(bm.source_id || '').toLowerCase();
                var bmKey = String(bm.resource_key || (bmRefType + ':' + bmSourceId)).toLowerCase();
                if (bmLessonId === lessonId && (bmKey === expectedResourceKey || (bmRefType === refType && bmSourceId === sourceId))) {
                    matched = bm;
                    break;
                }
            }
            clearPendingBookmarkAction(lessonId, refType, sourceId);
            if (matched) {
                recordConfirmedBookmarkOutcome(lessonId, refType, sourceId, true, matched.id);
                applyCardBookmarkConfirmedState(targetCard, true, matched.id);
            } else {
                recordConfirmedBookmarkOutcome(lessonId, refType, sourceId, false, 0);
                applyCardBookmarkConfirmedState(targetCard, false, 0);
            }
        })
        .catch(function() {
            delete inFlightBookmarkOps[storageKey];
            var targetCard = findCardByResourceIdentity(lessonId, refType, sourceId) || card;
            setCardRecoveryButtonsDisabled(targetCard, false, 'Reconcile status');
            var pending = readPendingBookmarkAction(lessonId, refType, sourceId);
            if (pending && pending.op) {
                if (targetCard) {
                    targetCard.setAttribute('data-pending-op', pending.op);
                    targetCard.setAttribute('data-bookmark-status', 'pending_recovery');
                    if (pending.action_id) {
                        targetCard.setAttribute('data-last-action-id', pending.action_id);
                    }
                    if (pending.op === 'remove') {
                        var remBmId = (pending.removal_target && pending.removal_target.bookmark_id)
                            ? parseInt(pending.removal_target.bookmark_id, 10)
                            : parseInt(pending.bookmark_id || targetCard.getAttribute('data-bookmark-id') || '0', 10);
                        targetCard.setAttribute('data-is-saved', '1');
                        if (remBmId > 0) {
                            targetCard.setAttribute('data-bookmark-id', String(remBmId));
                        }
                    } else {
                        targetCard.setAttribute('data-is-saved', '0');
                    }
                }
                showCardBookmarkRecovery(
                    targetCard,
                    pending.op === 'remove'
                        ? 'Removal could not be confirmed due to a network or server interruption. Retry removal or reconcile status.'
                        : 'Save could not be confirmed due to a network or server interruption. Retry with the same action ID or reconcile status.',
                    pending.op === 'remove' ? 'Retry remove' : 'Retry save'
                );
            } else {
                applyCardBookmarkUnknownState(targetCard);
            }
        });

        inFlightBookmarkOps[storageKey] = {
            kind: 'reconcile',
            op: 'reconcile',
            promise: reconcilePromise
        };
        return reconcilePromise;
    }

    function performCardBookmarkMutation(card, isRetry) {
        if (!card) return Promise.resolve();
        var itemKey = card.getAttribute('data-item-key') || '';
        var lessonId = parseInt(card.getAttribute('data-lesson-id') || '0', 10);
        var refType = card.getAttribute('data-reference-type') || 'concept_visual';
        var sourceId = card.getAttribute('data-source-id') || '';
        var storageKey = getBookmarkPendingStorageKey(lessonId, refType, sourceId);
        if (inFlightBookmarkOps[storageKey]) {
            return inFlightBookmarkOps[storageKey].promise;
        }
        var sourceTitle = card.getAttribute('data-source-title') || '';
        var resTitle = card.getAttribute('data-resource-title') || sourceTitle;
        var lessonTitle = card.getAttribute('data-lesson-title') || '';
        var savedAttr = card.getAttribute('data-is-saved') || '0';
        var currentlySaved = (savedAttr === '1');
        var bookmarkId = parseInt(card.getAttribute('data-bookmark-id') || '0', 10);

        var pending = readPendingBookmarkAction(lessonId, refType, sourceId);
        if (!isRetry && !pending && (savedAttr === 'unknown' || card.getAttribute('data-bookmark-status') === 'unknown')) {
            return reconcileCardBookmarkStatus(card);
        }

        var btn = card.querySelector('.cnm-library-bookmark-btn');
        var recoveryBox = card.querySelector('.cnm-library-card-recovery');
        if (recoveryBox) recoveryBox.style.display = 'none';
        setCardRecoveryButtonsDisabled(card, true, 'Reconcile status');

        var desiredOp = (pending && pending.op) ? pending.op : (currentlySaved ? 'remove' : 'save');
        var actionId = (pending && pending.action_id && pending.op === desiredOp)
            ? pending.action_id
            : ('lib_bm_' + desiredOp + '_' + studentId + '_' + lessonId + '_' + Date.now());

        var targetBmId = bookmarkId;
        if (desiredOp === 'remove' && pending && pending.removal_target && pending.removal_target.bookmark_id) {
            targetBmId = parseInt(pending.removal_target.bookmark_id, 10) || targetBmId;
        } else if (desiredOp === 'remove' && pending && pending.bookmark_id) {
            targetBmId = parseInt(pending.bookmark_id, 10) || targetBmId;
        }

        var payload = (desiredOp === 'save' && pending && pending.payload)
            ? pending.payload
            : {
                reference_type: refType,
                source_id: sourceId,
                source_title: sourceTitle,
                source_context: lessonTitle + ' · ' + resTitle,
                title: resTitle,
                timestamp_seconds: 0,
                action_id: actionId
            };
        payload.action_id = actionId;

        var removalTarget = {
            bookmark_id: targetBmId,
            lesson_id: lessonId,
            reference_type: refType,
            source_id: sourceId,
            resource_key: refType.toLowerCase() + ':' + sourceId.toLowerCase()
        };

        writePendingBookmarkAction({
            student_id: studentId,
            item_key: itemKey,
            lesson_id: lessonId,
            reference_type: refType,
            source_id: sourceId,
            resource_key: refType.toLowerCase() + ':' + sourceId.toLowerCase(),
            op: desiredOp,
            action_id: actionId,
            bookmark_id: targetBmId,
            payload: (desiredOp === 'save') ? payload : null,
            removal_target: (desiredOp === 'remove') ? removalTarget : null,
            pre_op_saved: (desiredOp === 'remove')
        });
        delete confirmedBookmarkOutcomes[storageKey];

        card.setAttribute('data-pending-op', desiredOp);
        card.setAttribute('data-last-action-id', actionId);

        if (btn) {
            btn.disabled = true;
            btn.textContent = (desiredOp === 'remove') ? 'Removing…' : 'Saving…';
        }

        var mutationPromise;
        if (desiredOp === 'save') {
            mutationPromise = fetch(apiBase + '/courses/lessons/' + lessonId + '/bookmarks', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': restNonce
                },
                body: JSON.stringify(payload)
            })
            .then(function(res) {
                return res.json().then(function(body) {
                    return { ok: res.ok, status: res.status, body: body };
                });
            })
            .then(function(result) {
                delete inFlightBookmarkOps[storageKey];
                var targetCard = findCardByResourceIdentity(lessonId, refType, sourceId) || card;
                if (!result.ok || !result.body || !result.body.success || !result.body.bookmark) {
                    throw new Error((result.body && result.body.message) ? result.body.message : 'Save failed');
                }
                clearPendingBookmarkAction(lessonId, refType, sourceId);
                recordConfirmedBookmarkOutcome(lessonId, refType, sourceId, true, result.body.bookmark.id);
                applyCardBookmarkConfirmedState(targetCard, true, result.body.bookmark.id);
            })
            .catch(function() {
                delete inFlightBookmarkOps[storageKey];
                var targetCard = findCardByResourceIdentity(lessonId, refType, sourceId) || card;
                if (targetCard) {
                    targetCard.setAttribute('data-pending-op', 'save');
                    targetCard.setAttribute('data-last-action-id', actionId);
                    targetCard.setAttribute('data-is-saved', '0');
                    targetCard.setAttribute('data-bookmark-status', 'pending_recovery');
                }
                showCardBookmarkRecovery(
                    targetCard,
                    'Save could not be confirmed due to a network or server interruption. Retry with the same action ID or reconcile status.',
                    'Retry save'
                );
            });
        } else {
            // Remove operation
            if (!targetBmId) {
                return reconcileCardBookmarkStatus(card);
            }
            var delUrl = apiBase + '/courses/lessons/' + lessonId + '/bookmarks/' + targetBmId;

            mutationPromise = fetch(delUrl, {
                method: 'DELETE',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': restNonce
                }
            })
            .then(function(res) {
                return res.json().then(function(body) {
                    return { ok: res.ok, status: res.status, body: body };
                });
            })
            .then(function(result) {
                // If 404 (e.g. already removed on a prior interrupted attempt), verify against canonical server state before confirming Unsaved
                if (result.status === 404) {
                    var recCard = findCardByResourceIdentity(lessonId, refType, sourceId) || card;
                    return reconcileCardBookmarkStatus(recCard, true);
                }
                delete inFlightBookmarkOps[storageKey];
                var targetCard = findCardByResourceIdentity(lessonId, refType, sourceId) || card;
                if (!result.ok || !result.body || !result.body.success) {
                    throw new Error((result.body && result.body.message) ? result.body.message : 'Remove failed');
                }
                clearPendingBookmarkAction(lessonId, refType, sourceId);
                recordConfirmedBookmarkOutcome(lessonId, refType, sourceId, false, 0);
                applyCardBookmarkConfirmedState(targetCard, false, 0);
            })
            .catch(function() {
                delete inFlightBookmarkOps[storageKey];
                var targetCard = findCardByResourceIdentity(lessonId, refType, sourceId) || card;
                if (targetCard) {
                    targetCard.setAttribute('data-pending-op', 'remove');
                    targetCard.setAttribute('data-last-action-id', actionId);
                    targetCard.setAttribute('data-is-saved', '1');
                    targetCard.setAttribute('data-bookmark-status', 'pending_recovery');
                    if (targetBmId > 0) {
                        targetCard.setAttribute('data-bookmark-id', String(targetBmId));
                    }
                }
                showCardBookmarkRecovery(
                    targetCard,
                    'Removal could not be confirmed due to a network or server interruption. Retry removal or reconcile status.',
                    'Retry remove'
                );
            });
        }

        inFlightBookmarkOps[storageKey] = {
            kind: 'mutation',
            op: desiredOp,
            action_id: actionId,
            bookmark_id: targetBmId,
            promise: mutationPromise
        };
        return mutationPromise;
    }
    window.__cnmPerformCardBookmarkMutation = performCardBookmarkMutation;
    window.__cnmReconcileCardBookmarkStatus = reconcileCardBookmarkStatus;

    // ------------------------------------------------------------------
    // Active-Recall Formula Quick-Flip Occlusion Mode (Client-Only, Zero DB Writes)
    // ------------------------------------------------------------------
    var occlusionStorageKey = 'cnm_lib_occlusion_v1_' + (rootEl.getAttribute('data-student-id') || '0');
    var occlusionBarEl = document.getElementById('cnm-library-occlusion-bar');
    var btnToggleOcclusion = document.getElementById('cnm-btn-toggle-occlusion');
    var occlusionStatePill = document.getElementById('cnm-occlusion-state-pill');
    var gotItCountEl = document.getElementById('cnm-occlusion-got-it-count');
    var reviewAgainCountEl = document.getElementById('cnm-occlusion-review-again-count');
    var btnResetOcclusion = document.getElementById('cnm-btn-reset-occlusion');

    function loadOcclusionState() {
        try {
            var raw = window.sessionStorage.getItem(occlusionStorageKey);
            if (raw) {
                var parsed = JSON.parse(raw);
                if (parsed && typeof parsed === 'object') {
                    return {
                        active: Boolean(parsed.active),
                        revealed: (parsed.revealed && typeof parsed.revealed === 'object') ? parsed.revealed : {},
                        verdicts: (parsed.verdicts && typeof parsed.verdicts === 'object') ? parsed.verdicts : {}
                    };
                }
            }
        } catch (err) {}
        return { active: false, revealed: {}, verdicts: {} };
    }

    var occlusionState = loadOcclusionState();

    function saveOcclusionState() {
        try {
            window.sessionStorage.setItem(occlusionStorageKey, JSON.stringify(occlusionState));
        } catch (err) {}
    }

    function syncLibraryOcclusionDom() {
        var active = Boolean(occlusionState.active);
        rootEl.classList.toggle('is-occlusion-active', active);
        if (occlusionBarEl) occlusionBarEl.classList.toggle('is-active', active);
        if (btnToggleOcclusion) {
            btnToggleOcclusion.classList.toggle('is-active', active);
            btnToggleOcclusion.setAttribute('aria-checked', active ? 'true' : 'false');
        }
        if (occlusionStatePill) {
            occlusionStatePill.textContent = active ? 'ACTIVE' : 'OFF';
            occlusionStatePill.className = 'cnm-rcx-roi-badge ' + (active ? 'is-emerald' : 'is-cyan');
        }

        var gotCount = 0;
        var revCount = 0;
        Object.keys(occlusionState.verdicts).forEach(function(k) {
            if (occlusionState.verdicts[k] === 'got_it') gotCount++;
            else if (occlusionState.verdicts[k] === 'review_again') revCount++;
        });
        if (gotItCountEl) gotItCountEl.textContent = String(gotCount);
        if (reviewAgainCountEl) reviewAgainCountEl.textContent = String(revCount);

        rootEl.querySelectorAll('.cnm-rcx-recall-item').forEach(function(itemEl) {
            var rKey = itemEl.getAttribute('data-recall-key') || '';
            var isRev = Boolean(rKey && occlusionState.revealed[rKey]);
            var v = rKey ? (occlusionState.verdicts[rKey] || '') : '';
            itemEl.classList.toggle('is-revealed', isRev);
            var gotBtn = itemEl.querySelector('.cnm-rcx-btn-got-it');
            var revBtn = itemEl.querySelector('.cnm-rcx-btn-review-again');
            if (gotBtn) gotBtn.classList.toggle('is-selected', v === 'got_it');
            if (revBtn) revBtn.classList.toggle('is-selected', v === 'review_again');
        });
    }

    if (btnToggleOcclusion) {
        btnToggleOcclusion.addEventListener('click', function() {
            occlusionState.active = !occlusionState.active;
            saveOcclusionState();
            syncLibraryOcclusionDom();
        });
    }

    if (btnResetOcclusion) {
        btnResetOcclusion.addEventListener('click', function() {
            occlusionState.revealed = {};
            occlusionState.verdicts = {};
            saveOcclusionState();
            syncLibraryOcclusionDom();
        });
    }

    syncLibraryOcclusionDom();

    rootEl.addEventListener('click', function(e) {
        var revealBtn = e.target.closest('.cnm-rcx-reveal-pill');
        if (revealBtn) {
            var rItem = revealBtn.closest('.cnm-rcx-recall-item');
            if (rItem) {
                var rKey = rItem.getAttribute('data-recall-key') || '';
                if (rKey) {
                    occlusionState.revealed[rKey] = true;
                    saveOcclusionState();
                }
                rItem.classList.add('is-revealed');
            }
            return;
        }

        var gotBtn = e.target.closest('.cnm-rcx-btn-got-it');
        if (gotBtn) {
            var gItem = gotBtn.closest('.cnm-rcx-recall-item');
            if (gItem) {
                var gKey = gItem.getAttribute('data-recall-key') || '';
                if (gKey) {
                    occlusionState.revealed[gKey] = true;
                    occlusionState.verdicts[gKey] = 'got_it';
                    saveOcclusionState();
                    syncLibraryOcclusionDom();
                }
            }
            return;
        }

        var revAgainBtn = e.target.closest('.cnm-rcx-btn-review-again');
        if (revAgainBtn) {
            var aItem = revAgainBtn.closest('.cnm-rcx-recall-item');
            if (aItem) {
                var aKey = aItem.getAttribute('data-recall-key') || '';
                if (aKey) {
                    delete occlusionState.revealed[aKey];
                    occlusionState.verdicts[aKey] = 'review_again';
                    saveOcclusionState();
                    syncLibraryOcclusionDom();

                    var isReadOnlyViewer = rootEl.getAttribute('data-read-only') === '1';
                    if (isReadOnlyViewer) {
                        return;
                    }
                    if (revAgainBtn.disabled || aItem.dataset.rqInFlight === '1') {
                        return;
                    }

                    // Wire idempotent persistence to Review Queue
                    var card = aItem.closest('.cnm-library-resource-card');
                    var titleEl = card ? card.querySelector('.cnm-library-resource-card__title') : null;
                    var subjectEl = card ? card.querySelector('.cnm-rcx-badge-subject, .badge') : null;
                    var exprEl = aItem.querySelector('code, .cnm-rcx-occludable-rhs');
                    var conceptTitle = (titleEl ? titleEl.textContent.trim() : 'Formula Recall') + ' — ' + (aKey.indexOf('::sum') !== -1 ? 'Summary Recall' : 'Formula Card');
                    var recallPrompt = exprEl ? exprEl.textContent.trim() : (titleEl ? titleEl.textContent.trim() : 'Active recall');
                    var subject = subjectEl ? subjectEl.textContent.trim() : 'General';
                    var sourceKey = 'library_occlusion:' + String(studentId) + ':' + aKey;
                    var actionId = 'rq_' + sourceKey.replace(/[^a-zA-Z0-9_-]/g, '_').slice(0, 64);

                    aItem.dataset.rqInFlight = '1';
                    revAgainBtn.disabled = true;
                    var origBtnText = revAgainBtn.textContent;
                    revAgainBtn.textContent = 'Queuing...';

                    fetch(apiBase + '/review-queue/items', {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-WP-Nonce': restNonce
                        },
                        body: JSON.stringify({
                            concept_title: conceptTitle,
                            subject: subject,
                            recall_prompt: recallPrompt,
                            short_note: 'Queued via Occlusion Self-Test (Review Again ↻)',
                            source_key: sourceKey,
                            action_id: actionId
                        })
                    }).then(function(r) {
                        return r.json().catch(function() { return {}; }).then(function(d) {
                            return { ok: r.ok, status: r.status, data: d };
                        });
                    }).then(function(res) {
                        delete aItem.dataset.rqInFlight;
                        revAgainBtn.disabled = false;
                        if (res.ok && res.data && res.data.status !== 'error' && res.data.success !== false) {
                            revAgainBtn.textContent = '✓ Queued for Review';
                        } else {
                            revAgainBtn.textContent = origBtnText || 'Review Again ↻';
                            var fb = aItem.querySelector('.cnm-rcx-rq-feedback');
                            if (!fb) {
                                fb = document.createElement('div');
                                fb.className = 'cnm-rcx-rq-feedback';
                                fb.setAttribute('role', 'status');
                                fb.style.cssText = 'font-size:12px;color:#fbbf24;margin-top:6px;';
                                aItem.appendChild(fb);
                            }
                            fb.textContent = (res.data && res.data.message) ? res.data.message : 'Review queue temporarily unavailable.';
                        }
                    }).catch(function(err) {
                        delete aItem.dataset.rqInFlight;
                        revAgainBtn.disabled = false;
                        revAgainBtn.textContent = origBtnText || 'Review Again ↻';
                        var fb = aItem.querySelector('.cnm-rcx-rq-feedback');
                        if (!fb) {
                            fb = document.createElement('div');
                            fb.className = 'cnm-rcx-rq-feedback';
                            fb.setAttribute('role', 'status');
                            fb.style.cssText = 'font-size:12px;color:#fbbf24;margin-top:6px;';
                            aItem.appendChild(fb);
                        }
                        fb.textContent = 'Could not reach review queue. Click Review Again to retry.';
                        console.warn('[ReviewQueue Save Warning]', err);
                    });
                }
            }
            return;
        }

        var bmBtn = e.target.closest('.cnm-library-bookmark-btn');
        if (bmBtn) {
            var card = bmBtn.closest('.cnm-library-resource-card');
            performCardBookmarkMutation(card, false);
            return;
        }

        var retryBmBtn = e.target.closest('.cnm-btn-library-retry-bookmark');
        if (retryBmBtn) {
            var rCard = retryBmBtn.closest('.cnm-library-resource-card');
            performCardBookmarkMutation(rCard, true);
            return;
        }

        var reconcileBmBtn = e.target.closest('.cnm-btn-library-reconcile-bookmark');
        if (reconcileBmBtn) {
            var cCard = reconcileBmBtn.closest('.cnm-library-resource-card');
            reconcileCardBookmarkStatus(cCard);
            return;
        }
    });
});
</script>

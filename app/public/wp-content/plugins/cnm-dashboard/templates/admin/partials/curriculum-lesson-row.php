<?php if (!defined('ABSPATH')) { exit; } ?>
    <?php
    $splitDemoTag = static function (string $rawTitle): array {
        $isDemo = (bool) preg_match('/\s*\[Founder\s+Demo\]\s*$/i', $rawTitle);
        $clean = trim((string) preg_replace('/\s*\[Founder\s+Demo\]\s*$/i', '', $rawTitle));
        return ['title' => $clean !== '' ? $clean : $rawTitle, 'is_demo' => $isDemo];
    };

    $adminSvgIcon = static function (string $name, int $size = 13): string {
        $s = max(10, min(20, $size));
        $base = 'width="' . $s . '" height="' . $s . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false" class="cnm-u-shrink-0"';
        return match ($name) {
            'folder' => '<svg ' . $base . '><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>',
            'book-open' => '<svg ' . $base . '><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>',
            'play-circle' => '<svg ' . $base . '><circle cx="12" cy="12" r="10"/><polygon points="10 8 16 12 10 16 10 8"/></svg>',
            'alert-triangle' => '<svg ' . $base . '><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
            'image' => '<svg ' . $base . '><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>',
            'sliders' => '<svg ' . $base . '><line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/></svg>',
            'book' => '<svg ' . $base . '><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>',
            'file-text' => '<svg ' . $base . '><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>',
            'link-2' => '<svg ' . $base . '><path d="M15 7h3a5 5 0 0 1 5 5 5 5 0 0 1-5 5h-3m-6 0H6a5 5 0 0 1-5-5 5 5 0 0 1 5-5h3"/><line x1="8" y1="12" x2="16" y2="12"/></svg>',
            'trash-2' => '<svg ' . $base . '><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/></svg>',
            default => '',
        };
    };

    $renderAdminLessonRow = static function (array $les, array $c, int $lesIdx = 0, int $lesTotal = 1, bool $isSectioned = true) use ($formatAdminDuration, $splitDemoTag, $adminSvgIcon): void {
        $isLesPublished = ($les['status'] ?? 'draft') === 'published';
        $hasPdf = !empty($les['has_resource']);
        $hasCaptions = !empty($les['has_captions']);
        $visualsCount = isset($les['visuals_count']) ? (int) $les['visuals_count'] : (is_array($les['visuals'] ?? null) ? count($les['visuals']) : 0);
        $hasFormulaChart = !empty($les['has_formula_chart']) || !empty($les['formula_chart']);
        $hasHandbook = !empty($les['has_handbook']) || !empty($les['handbook']);
        $mediaAvailable = !empty($les['media_exists']) || !empty($les['media_available']);
        $isTaxMapped = ($les['taxonomy_status'] ?? '') === 'mapped' || !empty($les['subject_name']);
        $durSecs = (int) ($les['duration_seconds'] ?? 0);
        $isLesDegraded = $isLesPublished && (!$mediaAvailable || !$isTaxMapped || $durSecs <= 0);
        $lesStatusClass = $isLesPublished ? ($isLesDegraded ? 'is-published-degraded' : 'is-published') : 'is-draft';
        $lesStatusTitle = $isLesPublished
            ? ($isLesDegraded ? 'Published to students with content gaps (missing video, duration, or taxonomy)' : 'Published and ready for students')
            : 'Draft (hidden from students)';
        $pCodeLower = strtolower((string) ($c['product_code'] ?? ''));
        $isReconnectCourse = ($pCodeLower === 'reconnect');
        $lesTitleSplit = $splitDemoTag((string) ($les['title'] ?? ''));
        $sortOrderVal = (int) ($les['sort_order'] ?? 0);
        $orderPillText = $sortOrderVal === 0 ? ('Lec ' . ($lesIdx + 1) . ' Â· #0') : ('#' . $sortOrderVal);
        $gatesPassed = isset($les['gates_passed']) ? (int) $les['gates_passed'] : null;
        $gatesTotal = isset($les['gates_total']) ? (int) $les['gates_total'] : 6;
        $missingGates = is_array($les['missing_gates'] ?? null) ? $les['missing_gates'] : [];
        ?>
        <div class="cnm-lesson-row" data-lesson-id="<?php echo esc_attr($les['id']); ?>" data-lesson-status="<?php echo esc_attr($les['status'] ?? 'draft'); ?>" data-lesson-degraded="<?php echo $isLesDegraded ? '1' : '0'; ?>">
            <div class="cnm-lesson-main-info">
                <div class="cnm-lesson-title-line">
                    <span class="cnm-lesson-order-pill" title="<?php echo esc_attr('Lesson sort order: ' . $sortOrderVal); ?>"><?php echo esc_html($orderPillText); ?></span>
                    <strong class="cnm-lesson-title-text"><?php echo esc_html($lesTitleSplit['title']); ?></strong>
                    <?php if ($lesTitleSplit['is_demo']): ?>
                        <span class="cnm-badge-demo">FOUNDER DEMO</span>
                    <?php endif; ?>
                    <span class="cnm-adm-tabular cnm-lesson-duration">(<?php echo esc_html($formatAdminDuration($durSecs)); ?>)</span>
                    <?php if ($mediaAvailable): ?>
                        <span class="cnm-chip-badge is-ok"><?php echo $adminSvgIcon('play-circle', 12); ?><span><?php echo esc_html($les['media_reference']); ?></span></span>
                    <?php else: ?>
                        <span class="cnm-chip-badge is-danger"><?php echo $adminSvgIcon('alert-triangle', 12); ?><span>Video pending</span></span>
                    <?php endif; ?>
                    <?php if ($isLesDegraded): ?>
                        <span class="cnm-chip-badge is-warn" title="Students can see this lesson before required media/taxonomy are ready">Live &middot; Gaps</span>
                    <?php endif; ?>
                    <?php if ($isReconnectCourse && $gatesPassed !== null): ?>
                        <span class="cnm-gates-pill <?php echo $gatesPassed >= $gatesTotal ? 'is-complete' : ''; ?>" title="<?php echo esc_attr($gatesPassed >= $gatesTotal ? 'All 6 RECONNECT authoring gates passed' : ('Missing gates: ' . implode(', ', $missingGates))); ?>">
                            Gates: <?php echo (int) $gatesPassed; ?>/<?php echo (int) $gatesTotal; ?>
                        </span>
                    <?php endif; ?>
                    <?php if ($hasCaptions): ?>
                        <span class="cnm-chip-badge is-sky">CC .vtt</span>
                    <?php endif; ?>
                    <?php if ($visualsCount > 0): ?>
                        <span class="cnm-chip-badge is-gold"><?php echo $adminSvgIcon('image', 12); ?><span><?php echo (int) $visualsCount; ?> Visual<?php echo $visualsCount > 1 ? 's' : ''; ?></span></span>
                    <?php endif; ?>
                    <?php if ($hasFormulaChart): ?>
                        <span class="cnm-chip-badge is-purple"><?php echo $adminSvgIcon('sliders', 12); ?><span>Formula Chart</span></span>
                    <?php endif; ?>
                    <?php if ($hasHandbook): ?>
                        <span class="cnm-chip-badge is-sky"><?php echo $adminSvgIcon('book', 12); ?><span>Handbook</span></span>
                    <?php endif; ?>
                    <?php if ($hasPdf): ?>
                        <span class="cnm-chip-badge is-sky">
                            <?php echo $adminSvgIcon('file-text', 12); ?><span><?php echo esc_html($les['resource_title'] ?: 'PDF Notes'); ?></span>
                        </span>
                    <?php endif; ?>
                </div>

                <!-- Taxonomy Breadcrumb & Crosslink -->
                <div class="cnm-lesson-tax-line">
                    <?php
                    $lesSubjName = trim((string) ($les['subject_name'] ?? ''));
                    $lesTopicName = trim((string) ($les['topic_name'] ?? ''));
                    $lesSubTopicName = trim((string) ($les['sub_topic_name'] ?? ''));
                    $taxParts = array_values(array_filter([$lesSubjName, $lesTopicName, $lesSubTopicName]));
                    ?>
                    <?php if (!empty($taxParts)): ?>
                        <span class="cnm-adm-inline-badge"><?php echo $adminSvgIcon('book-open', 12); ?><span><?php
                            $lastIdx = count($taxParts) - 1;
                            foreach ($taxParts as $tIdx => $tPart) {
                                if ($tIdx > 0) {
                                    echo ' &rsaquo; ';
                                }
                                if ($tIdx === $lastIdx && $lastIdx > 0) {
                                    echo '<strong>' . esc_html($tPart) . '</strong>';
                                } else {
                                    echo esc_html($tPart);
                                }
                            }
                        ?></span></span>
                        <?php if ($lesSubjName !== '' && $lesTopicName === ''): ?>
                            <span class="cnm-topic-pending-hint">&middot; Topic pending</span>
                        <?php endif; ?>
                    <?php else: ?>
                        <span class="cnm-topic-pending-hint">Mapping pending</span>
                    <?php endif; ?>

                    <?php if (!empty($les['linked_practice_lesson_id'])): ?>
                        <span class="cnm-adm-inline-badge cnm-s-c-cur-sky-fg">&bull; <?php echo $adminSvgIcon('link-2', 12); ?><span>Linked Practice: Lesson #<?php echo esc_html($les['linked_practice_lesson_id']); ?></span></span>
                    <?php endif; ?>
                    <?php if (!empty($les['linked_concept_lesson_id'])): ?>
                        <span class="cnm-adm-inline-badge cnm-s-c-cur-accent">&bull; <?php echo $adminSvgIcon('link-2', 12); ?><span>Linked Concept: Lesson #<?php echo esc_html($les['linked_concept_lesson_id']); ?></span></span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="cnm-lesson-actions-row">
                <?php if ($isSectioned && $lesTotal > 1): ?>
                    <button type="button" class="cnm-adm-reorder-btn" data-reorder-type="lesson" data-direction="up" data-course-id="<?php echo esc_attr($c['id']); ?>" data-section-id="<?php echo esc_attr($les['section_id'] ?? ''); ?>" data-lesson-id="<?php echo esc_attr($les['id']); ?>" title="Move lesson up" aria-label="Move lesson up" <?php echo $lesIdx === 0 ? 'disabled' : ''; ?>>&uarr;</button>
                    <button type="button" class="cnm-adm-reorder-btn" data-reorder-type="lesson" data-direction="down" data-course-id="<?php echo esc_attr($c['id']); ?>" data-section-id="<?php echo esc_attr($les['section_id'] ?? ''); ?>" data-lesson-id="<?php echo esc_attr($les['id']); ?>" title="Move lesson down" aria-label="Move lesson down" <?php echo $lesIdx >= ($lesTotal - 1) ? 'disabled' : ''; ?>>&darr;</button>
                <?php endif; ?>
                <?php if ($isReconnectCourse): ?>
                    <a href="<?php echo esc_url(site_url('/admin/reconnect-authoring?lesson_id=' . (int) $les['id'])); ?>" class="cnm-studio-bridge-link" title="Open full 7-tab RECONNECT Authoring Studio &amp; 6-gate checklist">
                        Authoring Studio &nearr;
                    </a>
                <?php endif; ?>
                <button type="button" class="cnm-toggle-lesson-status-btn cnm-status-toggle-btn <?php echo esc_attr($lesStatusClass); ?>" data-lesson-id="<?php echo esc_attr($les['id']); ?>" data-current-status="<?php echo esc_attr($les['status'] ?? 'draft'); ?>" title="<?php echo esc_attr($lesStatusTitle); ?>">
                    <?php echo $isLesPublished ? 'â— Published' : 'â—‹ Draft'; ?>
                </button>
                <a href="<?php echo esc_url(site_url('/dashboard/courses/lesson/' . $les['id'] . '?preview=1')); ?>" target="_blank" class="cnm-adm-btn-ghost">
                    Preview
                </a>
                <button type="button" class="cnm-btn-edit-lesson cnm-adm-btn-ghost" data-lesson-id="<?php echo esc_attr($les['id']); ?>" data-course-id="<?php echo esc_attr($c['id']); ?>" data-product-code="<?php echo esc_attr($pCodeLower); ?>">
                    Quick Edit &amp; PDF
                </button>
                <button type="button" class="cnm-btn-manage-checkpoint cnm-adm-btn-ghost" data-lesson-id="<?php echo esc_attr($les['id']); ?>" data-lesson-title="<?php echo esc_attr($les['title']); ?>">Checkpoint</button>
                <button type="button"
                        class="cnm-btn-lesson-workflow cnm-adm-btn-ghost"
                        data-lesson-id="<?php echo esc_attr($les['id']); ?>"
                        data-lesson-title="<?php echo esc_attr($les['title']); ?>"
                        data-workflow-state="<?php echo esc_attr((string) ($les['workflow_state'] ?? ($les['status'] ?? 'draft'))); ?>"
                        data-scheduled-at="<?php echo esc_attr((string) ($les['scheduled_publish_at'] ?? '')); ?>">
                    Workflow (<?php echo esc_html(strtoupper((string) ($les['workflow_state'] ?? ($les['status'] ?? 'draft')))); ?>)
                </button>
                <button type="button" class="cnm-btn-delete-lesson cnm-adm-btn-danger-quiet" data-lesson-id="<?php echo esc_attr($les['id']); ?>" data-lesson-title="<?php echo esc_attr($les['title']); ?>" aria-label="Delete Lesson">
                    <?php echo $adminSvgIcon('trash-2', 13); ?>
                </button>
            </div>
        </div>
        <?php
    };
    ?>


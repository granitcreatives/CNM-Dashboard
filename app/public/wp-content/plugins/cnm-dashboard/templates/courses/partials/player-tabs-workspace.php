<?php
/**
 * Lesson Player Partial — Supplements Tabs Workspace (Key Idea, Visuals, Formulas, Handbook, Notes, Explore, Checkpoint)
 */
?>
            <!-- Interaction & Connected Supplements Tabs Card -->
            <div class="card" id="cnm-lesson-supplements-card">
                <div class="tabs cnm-u-flex cnm-u-flex-wrap cnm-gap-2" id="cnm-lesson-tabs" role="tablist">
                    <button type="button" class="active" data-tab="key-idea" role="tab" aria-selected="true" id="tab-key-idea">Key idea</button>
                    <button type="button" data-tab="visuals" data-expect-published="<?php echo ($visualsStatus !== 'none') ? '1' : '0'; ?>" role="tab" aria-selected="false" id="tab-visuals">
                        Visuals <?php if (!empty($lessonVisuals)): ?><span class="tag gold cnm-ml-1"><?php echo count($lessonVisuals); ?></span><?php elseif ($visualsStatus === 'unavailable'): ?><span class="tag cnm-ml-1 cnm-u-text-gold">!</span><?php endif; ?>
                    </button>
                    <button type="button" data-tab="formula-chart" data-expect-published="<?php echo ($formulaChartStatus !== 'none') ? '1' : '0'; ?>" role="tab" aria-selected="false" id="tab-formula-chart">
                        Formula Chart <?php if ($lessonFormulaChart && !empty($lessonFormulaChart['entries'])): ?><span class="tag gold cnm-ml-1"><?php echo count($lessonFormulaChart['entries']); ?></span><?php endif; ?>
                    </button>
                    <button type="button" data-tab="handbook" data-expect-published="<?php echo ($handbookStatus !== 'none') ? '1' : '0'; ?>" role="tab" aria-selected="false" id="tab-handbook">
                        Handbook <?php if ($lessonHandbook && (!empty($lessonHandbook['sections']) || !empty($lessonHandbook['has_pdf']))): ?><span class="tag gold cnm-ml-1">●</span><?php elseif ($handbookStatus === 'unavailable'): ?><span class="tag cnm-ml-1 cnm-u-text-gold">!</span><?php endif; ?>
                    </button>
                    <button type="button" data-tab="notes" role="tab" aria-selected="false" id="tab-notes">My notes</button>
                    <?php if (!empty($exploration['spec'])): ?>
                        <button type="button" data-tab="explore" role="tab" aria-selected="false" id="tab-explore">Predict &amp; Explore</button>
                    <?php endif; ?>
                    <button type="button" data-tab="checkpoint" role="tab" aria-selected="false" id="tab-checkpoint"><?php echo $isReinforce ? 'Practice' : 'Checkpoint'; ?></button>
                </div>

                <!-- Tab Pane 1: Key Idea & Timestamped Lesson Outline -->
                <div class="cnm-tab-pane" id="pane-key-idea" role="tabpanel" aria-labelledby="tab-key-idea">
                    <h3 class="cnm-u-mt-1"><?php echo esc_html($lesson['title']); ?></h3>
                    <?php
                    $lessonDescriptionHtml = !empty($lesson['description'])
                        ? $lesson['description']
                        : ($lesson['content_notes'] ?? '');
                    ?>
                    <?php if (!empty($lessonDescriptionHtml)): ?>
                        <div class="cnm-lesson-description cnm-text-muted cnm-leading-relaxed cnm-mt-3 cnm-mb-5" data-no-i18n="1">
                            <?php echo wp_kses_post($lessonDescriptionHtml); ?>
                        </div>
                    <?php endif; ?>

                    <div id="cnm-lesson-outline-section" class="cnm-bg-inset cnm-border cnm-radius-ctrl cnm-pad-card-sm cnm-mb-4">
                        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap cnm-mb-2">
                            <div class="eyebrow cnm-text-gold cnm-u-m-0">Timestamped Lesson Outline</div>
                            <?php if (!empty($lessonOutlineItems)): ?>
                                <span class="mini cnm-text-muted">Select a timestamp to jump directly to that concept segment</span>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($lessonOutlineItems)): ?>
                            <div id="cnm-lesson-outline-list" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-2">
                                <?php foreach ($lessonOutlineItems as $oIdx => $oItem):
                                    $rawOSec = max(0, (int) ($oItem['timestamp_seconds'] ?? 0));
                                    $oSec = ($duration > 0) ? min($rawOSec, $duration) : $rawOSec;
                                    $oItemId = (string) ($oItem['id'] ?? ('out_' . ($oIdx + 1) . '_' . $oSec));
                                ?>
                                    <button type="button"
                                            class="cnm-outline-seek-btn"
                                            data-outline-id="<?php echo esc_attr($oItemId); ?>"
                                            data-raw-timestamp="<?php echo esc_attr($rawOSec); ?>"
                                            data-timestamp="<?php echo esc_attr($oSec); ?>">
                                        <span class="tag gold cnm-outline-time-badge cnm-font-mono cnm-u-shrink-0"><?php echo esc_html(gmdate('i:s', $oSec)); ?></span>
                                        <span class="cnm-u-flex cnm-u-flex-col cnm-gap-1 cnm-min-w-0">
                                            <strong class="cnm-text-primary cnm-u-font-semi"><?php echo esc_html($oItem['title'] ?? ''); ?></strong>
                                            <?php if (!empty($oItem['summary'])): ?>
                                                <span class="mini cnm-text-muted"><?php echo esc_html($oItem['summary']); ?></span>
                                            <?php endif; ?>
                                        </span>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div id="cnm-outline-empty-state" data-outline-state="no_outline_published" class="mini cnm-text-muted cnm-py-2">
                                No timestamped outline is published for this lesson yet.
                            </div>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($lesson['resource_url'])): ?>
                        <div id="cnm-key-idea-pdf-card" class="cnm-bg-inset cnm-border cnm-radius-ctrl cnm-pad-card-sm cnm-u-mb-5 cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-gap-2">
                            <div>
                                <small class="cnm-tracking-wide cnm-uppercase"><?php echo $isReinforce ? 'Supplementary material (PDF)' : 'Protected Study Material (PDF)'; ?></small>
                                <div class="cnm-u-font-semi cnm-text-primary cnm-mt-1 cnm-u-flex cnm-u-items-center cnm-gap-2">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#F2B84B" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                                    <span><?php echo esc_html($lesson['resource_title'] ?: ($lesson['title'] . ' Notes')); ?></span>
                                </div>
                            </div>
                            <div class="cnm-u-flex cnm-u-gap-2 cnm-u-flex-wrap">
                                <a href="<?php echo esc_url($lesson['resource_url'] . $previewSuffix); ?>" target="_blank" rel="noopener noreferrer" class="btn">
                                    View PDF ↗
                                </a>
                                <a href="<?php echo esc_url(add_query_arg('download', '1', $lesson['resource_url'] . $previewSuffix)); ?>" class="btn">
                                    Download PDF
                                </a>
                            </div>
                        </div>
                        <?php
                        if (function_exists('cnm_enqueue_print_style')) {
                            cnm_enqueue_print_style('css/student-learning.css', 'cnm-student-learning');
                        }
                        if (function_exists('cnm_enqueue_print_script')) {
                            cnm_enqueue_print_script('js/cnm-offline-pwa.js', 'cnm-offline-pwa', [], true);
                        }
                        $packLessonId = (int) ($lesson['id'] ?? 0);
                        $packUrls = [
                            $lesson['resource_url'] . $previewSuffix,
                            home_url('/dashboard/learning/offline-pack/' . $packLessonId),
                        ];
                        ?>
                        <div class="cnm-offline-pack-bar cnm-u-mb-5"
                             data-cnm-offline-pack="<?php echo esc_attr('lesson_' . $packLessonId); ?>"
                             data-cnm-pack-urls="<?php echo esc_attr(wp_json_encode($packUrls) ?: '[]'); ?>">
                            <div>
                                <strong>Offline Study Pack</strong>
                                <div class="cnm-learning-kpi__meta">Cache chapter PDF, formula sheet &amp; DPP summary on this device</div>
                            </div>
                            <div class="cnm-learning-actions">
                                <span class="cnm-offline-badge" data-cnm-pack-badge>Online only</span>
                                <button type="button" class="cnm-learning-btn" data-cnm-pack-save>Save Offline</button>
                                <button type="button" class="cnm-learning-btn cnm-learning-btn--danger is-hidden" data-cnm-pack-delete>Remove Offline</button>
                            </div>
                        </div>
                    <?php elseif ($pdfStatus === 'unavailable'): ?>
                        <div id="cnm-key-idea-pdf-unavailable" data-resource-state="unavailable" class="cnm-bg-inset cnm-border-gold cnm-radius-ctrl cnm-pad-card-sm cnm-u-mb-5 cnm-text-muted">
                            <strong class="cnm-text-gold">Supplementary PDF unavailable:</strong> The printable PDF file for this lesson is currently unavailable.
                        </div>
                    <?php endif; ?>

                    <?php if ($productCode === 'RECONNECT'):
                        $undPayload = is_array($understanding ?? null) ? $understanding : [];
                        $undState = isset($undPayload['state']) && in_array($undPayload['state'], ['still_unclear', 'clear_to_me'], true)
                            ? (string) $undPayload['state']
                            : '';
                        $isParentReadOnly = !empty($isParentViewer);
                    ?>
                        <div id="cnm-lesson-understanding-card"
                             data-understanding-state="<?php echo esc_attr($undState); ?>" class="cnm-bg-inset cnm-border cnm-radius-ctrl cnm-pad-card-sm cnm-mb-4">
                            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-u-gap-3 cnm-u-flex-wrap">
                                <div class="cnm-min-w-0 cnm-flex-min-md">
                                    <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap cnm-u-mb-1">
                                        <span class="eyebrow cnm-text-gold cnm-u-m-0">PERSONAL CONCEPT UNDERSTANDING</span>
                                        <span id="cnm-lesson-understanding-badge"
                                              class="tag <?php echo $undState === 'still_unclear' ? 'gold' : ($undState === 'clear_to_me' ? 'is-clear-to-me' : ''); ?>"
                                              data-state="<?php echo esc_attr($undState); ?>">
                                            <?php
                                            if ($undState === 'still_unclear') {
                                                echo 'Marked: Still unclear';
                                            } elseif ($undState === 'clear_to_me') {
                                                echo '✓ Marked: Clear to me';
                                            } else {
                                                echo 'Not marked yet';
                                            }
                                            ?>
                                        </span>
                                    </div>
                                    <p class="mini cnm-u-m-0 cnm-text-muted cnm-leading-snug">
                                        Mark <strong class="cnm-text-primary">Still unclear</strong> to place this concept in <a href="<?php echo esc_url(site_url('/dashboard/courses/revisit?category=unclear')); ?>" class="cnm-text-gold cnm-underline">My Revisit List</a>, or <strong class="cnm-text-primary">Clear to me</strong> once it clicks. Personal self-report only — never alters check results, scores, or topic ratings.
                                    </p>
                                </div>
                                <?php if (!$isParentReadOnly): ?>
                                    <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap">
                                        <button type="button"
                                                id="cnm-btn-mark-still-unclear"
                                                class="btn <?php echo $undState === 'still_unclear' ? 'primary' : ''; ?> cnm-u-minh-44 cnm-u-iflex cnm-u-items-center cnm-gap-2"
                                                aria-pressed="<?php echo $undState === 'still_unclear' ? 'true' : 'false'; ?>"
                                               >
                                            Still unclear
                                        </button>
                                        <button type="button"
                                                id="cnm-btn-mark-clear-to-me"
                                                class="btn <?php echo $undState === 'clear_to_me' ? 'primary' : ''; ?> cnm-u-minh-44 cnm-u-iflex cnm-u-items-center cnm-gap-2"
                                                aria-pressed="<?php echo $undState === 'clear_to_me' ? 'true' : 'false'; ?>"
                                               >
                                            Clear to me
                                        </button>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div id="cnm-lesson-understanding-feedback"
                                 role="status"
                                 aria-live="polite"
                                 class="mini cnm-u-hidden cnm-mt-2 cnm-text-muted"
                                ></div>
                            <div id="cnm-lesson-understanding-recovery" class="cnm-u-hidden cnm-mt-2 cnm-pad-input cnm-radius-sm cnm-bg-gold-tint cnm-border-gold">
                                <div id="cnm-lesson-understanding-error-msg" class="mini cnm-text-gold cnm-u-mb-2"></div>
                                <div class="cnm-u-flex cnm-u-gap-2 cnm-u-flex-wrap">
                                    <button type="button" id="cnm-btn-retry-understanding" class="btn sm primary cnm-u-minh-44 cnm-min-w-touch">Retry update</button>
                                    <button type="button" id="cnm-btn-reconcile-understanding" class="btn sm cnm-u-minh-44 cnm-min-w-touch">Reconcile status</button>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="cnm-border-t cnm-pt-4 cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-gap-3">
                        <div class="mini">
                            Duration: <strong class="cnm-text-primary"><?php echo esc_html($durationLabel); ?></strong> · 
                            Threshold: <strong class="cnm-text-primary"><?php echo esc_html($threshold); ?>%</strong>
                        </div>
                        <div>
                            <?php if ($isCompleted): ?>
                                <span class="tag gold cnm-pad-btn-sm">✓ Lesson Completed</span>
                            <?php else: ?>
                                <button type="button" id="cnm-btn-complete-lesson" class="btn primary" style="opacity: <?php echo ($coveragePercent >= $threshold) ? '1' : '0.5'; ?>;" <?php echo ($coveragePercent < $threshold) ? 'disabled' : ''; ?>>
                                    Mark Lesson Completed
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Tab Pane: Concept Visuals / Image Viewer (Section 4) -->
                <div class="cnm-tab-pane cnm-u-hidden" id="pane-visuals" role="tabpanel" aria-labelledby="tab-visuals">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-u-flex-wrap cnm-gap-2 cnm-mb-3 cnm-border-b cnm-pb-3">
                        <div class="cnm-min-w-0">
                            <div class="eyebrow cnm-u-mb-1">CONCEPT VISUAL VIEWER</div>
                            <div class="mini cnm-text-muted"><?php echo esc_html($lessonContextLine); ?></div>
                        </div>
                        <div class="cnm-u-flex cnm-u-gap-2 cnm-u-items-center cnm-u-flex-wrap">
                            <button type="button" id="cnm-btn-save-visual" class="btn" style="display: <?php echo !empty($lessonVisuals) ? 'inline-flex' : 'none'; ?>;">Save visual</button>
                            <button type="button" id="cnm-btn-ask-visual" class="btn" style="display: <?php echo !empty($lessonVisuals) ? 'inline-flex' : 'none'; ?>;">Ask about this visual</button>
                            <span id="cnm-visual-save-status" class="mini cnm-text-gold"></span>
                            <button type="button" class="btn cnm-btn-refresh-supplement" data-resource="visuals">Refresh status</button>
                            <button type="button" id="cnm-btn-return-from-visual" class="btn primary">
                                Return to lesson
                            </button>
                        </div>
                    </div>

                    <!-- Live Resource Status Banner for Visuals -->
                    <div id="cnm-resource-live-state-visuals" class="cnm-resource-live-banner" data-resource-state="<?php echo empty($lessonVisuals) ? ($visualsStatus === 'unavailable' ? 'unavailable' : 'no_resource_published') : 'ready'; ?>" style="display: <?php echo (empty($lessonVisuals)) ? 'block' : 'none'; ?>; background: var(--cnm-lp-inset-bg, #070E1B); border: 1px solid var(--cnm-lp-border, #2B3B52); border-radius: 8px; padding: 18px 16px; margin-bottom: 14px; text-align: center;">
                        <?php if ($visualsStatus === 'unavailable' && empty($lessonVisuals)): ?>
                            <strong class="cnm-u-block cnm-text-gold cnm-mb-2">Concept visual is currently unavailable.</strong>
                            <p class="mini cnm-mb-2 cnm-text-muted">A diagram was registered for this lesson, but its image file could not be loaded or verified.</p>
                            <button type="button" class="btn cnm-btn-refresh-supplement" data-resource="visuals">Retry loading visual</button>
                        <?php elseif (empty($lessonVisuals)): ?>
                            <strong class="cnm-u-block cnm-text-primary cnm-mb-2">No concept visual is published for this lesson yet.</strong>
                            <p class="mini cnm-u-m-0 cnm-text-muted">Continue with the animated explanation or explore the Formula Chart and Handbook.</p>
                        <?php endif; ?>
                    </div>

                    <div id="cnm-visual-partial-unavailable" data-resource-state="<?php echo (!empty($unavailableVisuals) && !empty($lessonVisuals)) ? 'unavailable' : 'ready'; ?>" style="display: <?php echo (!empty($unavailableVisuals) && !empty($lessonVisuals)) ? 'block' : 'none'; ?>; background: rgba(242, 184, 75, 0.08); border: 1px solid rgba(242, 184, 75, 0.35); border-radius: 8px; padding: 10px 14px; margin-bottom: 12px; color: var(--cnm-lp-muted, #BBC7D8);">
                        <?php if (!empty($unavailableVisuals) && !empty($lessonVisuals)): ?>
                            <strong class="cnm-text-gold">Note:</strong> <?php echo count($unavailableVisuals); ?> additional diagram(s) registered for this lesson are currently unavailable.
                        <?php endif; ?>
                    </div>

                    <div id="cnm-visual-viewer-content" style="display: <?php echo empty($lessonVisuals) ? 'none' : 'block'; ?>;">
                        <?php
                        $firstVis = $lessonVisuals[0] ?? [
                            'id' => '',
                            'title' => $lesson['title'] ?? 'Concept Diagram',
                            'label' => 'Concept Diagram',
                            'url' => '',
                            'alt_text' => 'Concept visual diagram',
                            'caption' => '',
                        ];
                        $firstVisUrl = !empty($firstVis['url']) ? ($firstVis['url'] . $previewSuffix) : '';
                        ?>
                        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-gap-2 cnm-u-mb-3">
                            <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap cnm-min-w-0">
                                <span class="tag gold" id="cnm-visual-viewer-badge"><?php echo esc_html(($firstVis['label'] ?? 'Concept Diagram') ?: 'Concept Diagram'); ?></span>
                                <strong id="cnm-visual-viewer-title" class="cnm-section-heading"><?php echo esc_html(($firstVis['title'] ?? '') ?: $lesson['title']); ?></strong>
                            </div>
                            <div class="cnm-visual-toolbar cnm-u-flex cnm-gap-2 cnm-u-items-center cnm-u-flex-wrap" role="toolbar" aria-label="Diagram zoom and pan controls">
                                <button type="button" id="cnm-visual-zoom-out" class="btn" aria-label="Zoom out diagram">&minus;</button>
                                <span id="cnm-visual-zoom-readout" class="mini cnm-min-w-touch cnm-u-text-center cnm-u-font-bold cnm-text-primary">100%</span>
                                <button type="button" id="cnm-visual-zoom-in" class="btn" aria-label="Zoom in diagram">+</button>
                                <button type="button" id="cnm-visual-pan-left" class="btn" aria-label="Pan diagram left" title="Pan left">&larr;</button>
                                <button type="button" id="cnm-visual-pan-up" class="btn" aria-label="Pan diagram up" title="Pan up">&uarr;</button>
                                <button type="button" id="cnm-visual-pan-down" class="btn" aria-label="Pan diagram down" title="Pan down">&darr;</button>
                                <button type="button" id="cnm-visual-pan-right" class="btn" aria-label="Pan diagram right" title="Pan right">&rarr;</button>
                                <button type="button" id="cnm-visual-zoom-reset" class="btn" aria-label="Reset diagram zoom and pan">Reset</button>
                            </div>
                        </div>

                        <div id="cnm-visual-selector-list" style="display: <?php echo count($lessonVisuals) > 1 ? 'flex' : 'none'; ?>; gap: 8px; flex-wrap: wrap; margin-bottom: 12px;">
                            <?php foreach ($lessonVisuals as $vIdx => $vis): ?>
                                <button type="button" class="btn <?php echo $vIdx === 0 ? 'primary' : ''; ?> cnm-visual-select-btn"
                                    data-visual-id="<?php echo esc_attr($vis['id'] ?? ('vis_' . $vIdx)); ?>"
                                    data-url="<?php echo esc_url(($vis['url'] ?? '') . $previewSuffix); ?>"
                                    data-title="<?php echo esc_attr($vis['title'] ?? ''); ?>"
                                    data-label="<?php echo esc_attr($vis['label'] ?? 'Concept Diagram'); ?>"
                                    data-alt="<?php echo esc_attr($vis['alt_text'] ?? $vis['title'] ?? 'Concept diagram'); ?>"
                                    data-caption="<?php echo esc_attr($vis['caption'] ?? ''); ?>">
                                    <?php echo esc_html(($vis['title'] ?? '') ?: ('Diagram #' . ($vIdx + 1))); ?>
                                </button>
                            <?php endforeach; ?>
                        </div>

                        <div id="cnm-visual-stage" tabindex="0" role="region" aria-label="Interactive concept diagram stage (use arrow keys or toolbar buttons to pan, + or - to zoom, 0 to reset)" class="cnm-bg-inset cnm-border cnm-radius-md cnm-overflow-hidden cnm-min-h-panel cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-p-3 cnm-relative cnm-pointer cnm-touch-none">
                            <img id="cnm-visual-stage-img"
                                src="<?php echo esc_url($firstVisUrl); ?>"
                                alt="<?php echo esc_attr($firstVis['alt_text'] ?: $firstVis['title'] ?: 'Concept visual diagram'); ?>" class="cnm-max-w-full cnm-max-h-md cnm-w-auto cnm-h-auto cnm-origin-center cnm-transition-transform cnm-select-none">
                            <div id="cnm-visual-error-state" data-resource-state="unavailable" class="cnm-u-hidden cnm-u-flex-col cnm-u-items-center cnm-u-justify-center cnm-u-text-center cnm-p-5">
                                <strong class="cnm-text-gold cnm-mb-2">Diagram could not be loaded.</strong>
                                <p class="mini cnm-mb-2 cnm-text-muted">This concept visual is currently unavailable or failed validation.</p>
                                <button type="button" id="cnm-btn-retry-visual-img" class="btn">Retry diagram</button>
                            </div>
                        </div>
                        <div class="cnm-bg-inset cnm-border cnm-radius-ctrl cnm-pad-card-sm cnm-mt-2">
                            <div id="cnm-visual-viewer-caption" class="cnm-visual-viewer-caption">
                                <?php echo esc_html($firstVis['caption'] ?: ($firstVis['title'] ?? '')); ?>
                            </div>
                            <div id="cnm-visual-viewer-alt" class="mini cnm-text-muted">
                                <strong>Accessible description:</strong> <span id="cnm-visual-viewer-alt-text"><?php echo esc_html($firstVis['alt_text'] ?: $firstVis['title'] ?: 'Concept diagram'); ?></span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tab Pane: Formula Chart (Section 4) -->
                <div class="cnm-tab-pane cnm-u-hidden" id="pane-formula-chart" role="tabpanel" aria-labelledby="tab-formula-chart">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-u-flex-wrap cnm-gap-2 cnm-mb-3 cnm-border-b cnm-pb-3">
                        <div class="cnm-min-w-0">
                            <div class="eyebrow cnm-u-mb-1">FORMULA RESOURCE VIEWER</div>
                            <div class="mini cnm-text-muted"><?php echo esc_html($lessonContextLine); ?></div>
                        </div>
                        <div class="cnm-u-flex cnm-u-gap-2 cnm-u-items-center cnm-u-flex-wrap">
                            <button type="button" class="btn cnm-btn-refresh-supplement" data-resource="formula-chart">Refresh status</button>
                            <button type="button" id="cnm-btn-return-from-formula" class="btn primary">
                                Return to lesson
                            </button>
                        </div>
                    </div>

                    <!-- Live Resource Status Banner for Formula Chart -->
                    <div id="cnm-resource-live-state-formula-chart" class="cnm-resource-live-banner" data-resource-state="<?php echo (!$lessonFormulaChart || empty($lessonFormulaChart['entries'])) ? 'no_resource_published' : 'ready'; ?>" style="display: <?php echo (!$lessonFormulaChart || empty($lessonFormulaChart['entries'])) ? 'block' : 'none'; ?>; background: var(--cnm-lp-inset-bg, #070E1B); border: 1px solid var(--cnm-lp-border, #2B3B52); border-radius: 8px; padding: 18px 16px; margin-bottom: 14px; text-align: center;">
                        <strong class="cnm-u-block cnm-text-primary cnm-mb-2">No formula chart is published for this lesson yet.</strong>
                        <p class="mini cnm-u-m-0 cnm-text-muted">A structured formula reference has not been published for this concept lesson yet.</p>
                    </div>

                    <div id="cnm-formula-viewer-content" style="display: <?php echo (!$lessonFormulaChart || empty($lessonFormulaChart['entries'])) ? 'none' : 'block'; ?>;">
                        <div class="cnm-mb-3">
                            <h3 id="cnm-formula-chart-title" class="cnm-mb-2"><?php echo esc_html($lessonFormulaChart['title'] ?? 'Formula Chart'); ?></h3>
                            <div id="cnm-formula-chart-overview" class="cnm-formula-chart-overview" style="display: <?php echo !empty($lessonFormulaChart['overview']) ? 'block' : 'none'; ?>;">
                                <?php if (!empty($lessonFormulaChart['overview'])): ?>
                                    <strong class="cnm-text-gold">Axis &amp; Reference Conditions:</strong> <span id="cnm-formula-chart-overview-text"><?php echo esc_html($lessonFormulaChart['overview']); ?></span>
                                <?php else: ?>
                                    <strong class="cnm-text-gold">Axis &amp; Reference Conditions:</strong> <span id="cnm-formula-chart-overview-text"></span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div id="cnm-formula-entries-list" data-no-i18n="1" class="cnm-u-flex cnm-u-flex-col cnm-gap-3">
                            <?php foreach (($lessonFormulaChart['entries'] ?? []) as $fIdx => $fEntry):
                                $fName = (string) ($fEntry['name'] ?? 'Relation');
                                $fExpr = (string) ($fEntry['expression'] ?? '');
                                $fUnits = (string) ($fEntry['units'] ?? '');
                                $fCond = (string) ($fEntry['conditions'] ?? '');
                                $fId = !empty($fEntry['id']) ? (string) $fEntry['id'] : ('formula_' . $fIdx);
                                $fAccessible = (string) ($fEntry['accessible_text'] ?? ($fName . ': ' . $fExpr . ($fUnits !== '' ? ' (SI Unit: ' . $fUnits . ')' : '')));
                            ?>
                                <div class="cnm-formula-entry-card cnm-bg-inset cnm-border cnm-radius-ctrl cnm-pad-card-sm cnm-min-w-0 cnm-scroll-mt-nav" id="formula-card-<?php echo esc_attr($fId); ?>" data-formula-id="<?php echo esc_attr($fId); ?>" data-formula-name="<?php echo esc_attr($fName); ?>" data-formula-expr="<?php echo esc_attr($fExpr); ?>">
                                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-u-gap-2 cnm-u-mb-2">
                                        <strong class="cnm-formula-entry-name"><?php echo esc_html($fName); ?></strong>
                                        <div class="cnm-u-flex cnm-u-items-center cnm-gap-2 cnm-u-flex-wrap">
                                            <?php if ($fUnits !== ''): ?>
                                                <span class="tag gold">SI Unit: <?php echo esc_html($fUnits); ?></span>
                                            <?php endif; ?>
                                            <?php if (!$isParentReadOnly): ?>
                                                <button type="button" class="btn cnm-btn-queue-formula-recall" data-formula-id="<?php echo esc_attr($fId); ?>" data-formula-name="<?php echo esc_attr($fName); ?>" data-formula-expr="<?php echo esc_attr($fExpr); ?>" data-formula-units="<?php echo esc_attr($fUnits); ?>" data-formula-cond="<?php echo esc_attr($fCond); ?>">🧠 Queue Recall</button>
                                            <?php endif; ?>
                                            <button type="button" class="btn cnm-btn-save-formula" data-formula-id="<?php echo esc_attr($fId); ?>" data-formula-name="<?php echo esc_attr($fName); ?>" data-formula-expr="<?php echo esc_attr($fExpr); ?>">Save formula</button>
                                            <button type="button" class="btn cnm-btn-ask-formula" data-formula-id="<?php echo esc_attr($fId); ?>" data-formula-name="<?php echo esc_attr($fName); ?>" data-formula-expr="<?php echo esc_attr($fExpr); ?>">Ask about this formula</button>
                                        </div>
                                    </div>
                                    <div class="cnm-formula-expression-box" role="math" aria-label="<?php echo esc_attr($fAccessible); ?>">
                                        <?php echo esc_html($fExpr); ?>
                                    </div>
                                    <?php if ($fCond !== ''): ?>
                                        <p class="mini cnm-mb-2 cnm-text-muted"><strong>Validity / Axis Condition:</strong> <?php echo esc_html($fCond); ?></p>
                                    <?php endif; ?>
                                    <?php if (!empty($fEntry['symbols']) && is_array($fEntry['symbols'])): ?>
                                        <div class="cnm-formula-symbols-wrap cnm-overflow-x-auto cnm-max-w-full">
                                            <table class="cnm-formula-symbols-table">
                                                <thead>
                                                    <tr>
                                                        <th>Symbol</th>
                                                        <th>Physical Meaning</th>
                                                        <th>Unit</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($fEntry['symbols'] as $sym): ?>
                                                        <tr>
                                                            <td class="cnm-formula-sym-cell"><?php echo esc_html($sym['symbol'] ?? ''); ?></td>
                                                            <td class="cnm-formula-meaning-cell"><?php echo esc_html($sym['meaning'] ?? ''); ?></td>
                                                            <td class="cnm-formula-unit-cell"><?php echo esc_html($sym['unit'] ?? ''); ?></td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- Tab Pane: Handbook View (Section 4) -->
                <div class="cnm-tab-pane cnm-u-hidden" id="pane-handbook" role="tabpanel" aria-labelledby="tab-handbook">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-u-flex-wrap cnm-gap-2 cnm-mb-3 cnm-border-b cnm-pb-3">
                        <div class="cnm-min-w-0 cnm-flex-min-md">
                            <div class="eyebrow cnm-u-mb-1">CONCEPT HANDBOOK READER</div>
                            <h3 id="cnm-handbook-reader-title" class="cnm-mb-1"><?php echo esc_html($lessonHandbook['title'] ?? ($lesson['title'] . ' Handbook')); ?></h3>
                            <div class="mini cnm-text-muted"><?php echo esc_html($lessonContextLine); ?></div>
                            <p id="cnm-handbook-reader-summary" class="mini" style="display: <?php echo !empty($lessonHandbook['summary']) ? 'block' : 'none'; ?>; margin: 4px 0 0 0; color: var(--muted, #9FB0C7);"><?php echo esc_html($lessonHandbook['summary'] ?? ''); ?></p>
                        </div>
                        <div class="cnm-u-flex cnm-u-gap-2 cnm-u-items-center cnm-u-flex-wrap">
                            <div role="group" aria-label="Handbook text size" class="cnm-u-iflex cnm-u-gap-1">
                                <button type="button" class="btn cnm-hb-fontsize-btn" data-size="15px" aria-label="Decrease handbook text size">A-</button>
                                <button type="button" class="btn primary cnm-hb-fontsize-btn" data-size="16px" aria-label="Default handbook text size">A</button>
                                <button type="button" class="btn cnm-hb-fontsize-btn" data-size="18px" aria-label="Increase handbook text size">A+</button>
                            </div>
                            <?php
                            $hbPdfDownloadUrl = !empty($lessonHandbook['pdf_download_url'])
                                ? ($lessonHandbook['pdf_download_url'] . ($isAdminPreview ? '&preview=1' : ''))
                                : (!empty($lessonHandbook['pdf_url']) ? add_query_arg('download', '1', $lessonHandbook['pdf_url'] . $previewSuffix) : '');
                            ?>
                            <a href="<?php echo esc_url($hbPdfDownloadUrl ?: '#'); ?>" id="cnm-handbook-pdf-link" class="btn" style="display: <?php echo (!empty($lessonHandbook['has_pdf']) && $hbPdfDownloadUrl !== '') ? 'inline-flex' : 'none'; ?>; gap: 6px;">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#F2B84B" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                                <span>Download PDF</span>
                            </a>
                            <button type="button" class="btn cnm-btn-refresh-supplement" data-resource="handbook">Refresh status</button>
                            <button type="button" id="cnm-btn-return-from-handbook" class="btn primary">
                                Return to lesson
                            </button>
                        </div>
                    </div>

                    <div id="cnm-handbook-pdf-unavailable-notice" data-resource-state="<?php echo (($lessonHandbook['pdf_status'] ?? $pdfStatus) === 'unavailable') ? 'unavailable' : 'ready'; ?>" style="display: <?php echo (($lessonHandbook['pdf_status'] ?? $pdfStatus) === 'unavailable') ? 'block' : 'none'; ?>; background: rgba(242, 184, 75, 0.08); border: 1px solid rgba(242, 184, 75, 0.35); border-radius: 8px; padding: 10px 14px; margin-bottom: 14px; color: var(--cnm-lp-muted, #BBC7D8);">
                        <strong class="cnm-text-gold">Printable PDF unavailable:</strong> The optional PDF file for this Handbook is currently unavailable on disk. The complete flowing Handbook remains available below.
                    </div>

                    <!-- Section Status Notice (shown when a remembered or linked section was renamed or unpublished/removed) -->
                    <div id="cnm-handbook-section-notice" role="status" aria-live="polite" class="cnm-u-hidden cnm-bg-info-soft cnm-border-info cnm-radius-ctrl cnm-pad-input cnm-mb-3 cnm-text-primary"></div>

                    <!-- Live Resource Status Banner for Handbook -->
                    <?php
                    $hbHasSections = !empty($lessonHandbook['sections']) && is_array($lessonHandbook['sections']);
                    $hbHasPdf = !empty($lessonHandbook['has_pdf']);
                    $hbInitialState = ($hbHasSections || $hbHasPdf) ? 'ready' : ($handbookStatus === 'unavailable' ? 'unavailable' : 'no_resource_published');
                    ?>
                    <div id="cnm-resource-live-state-handbook" class="cnm-resource-live-banner" data-resource-state="<?php echo esc_attr($hbInitialState); ?>" style="display: <?php echo ($hbInitialState === 'ready') ? 'none' : 'block'; ?>; background: var(--cnm-lp-inset-bg, #070E1B); border: 1px solid var(--cnm-lp-border, #2B3B52); border-radius: 8px; padding: 18px 16px; margin-bottom: 14px; text-align: center;">
                        <?php if ($hbInitialState === 'unavailable'): ?>
                            <strong class="cnm-u-block cnm-text-gold cnm-mb-2">Concept Handbook is currently unavailable.</strong>
                            <p class="mini cnm-mb-2 cnm-text-muted">A supplement was registered for this lesson, but its file could not be loaded.</p>
                            <button type="button" class="btn cnm-btn-refresh-supplement" data-resource="handbook">Retry loading Handbook</button>
                        <?php else: ?>
                            <strong class="cnm-u-block cnm-text-primary cnm-mb-2">No Handbook is published for this lesson yet.</strong>
                            <p class="mini cnm-u-m-0 cnm-text-muted">A structured concept handbook has not been published for this lesson yet.</p>
                        <?php endif; ?>
                    </div>

                    <?php
                    $hbSections = $hbHasSections ? $lessonHandbook['sections'] : [];
                    ?>
                    <div id="cnm-handbook-reader-content" style="display: <?php echo ($hbHasSections || $hbHasPdf) ? 'block' : 'none'; ?>;">
                        <div id="cnm-handbook-sections-wrap" style="display: <?php echo !empty($hbSections) ? 'block' : 'none'; ?>;">
                            <!-- In-Handbook Search & Table of Contents -->
                            <div class="cnm-u-flex cnm-gap-2 cnm-u-items-center cnm-mb-3 cnm-u-flex-wrap">
                                <input type="search" id="cnm-handbook-search-input" placeholder="Search within handbook..." aria-label="Search within handbook">
                                <span id="cnm-handbook-search-count" class="mini cnm-text-gold"></span>
                            </div>

                            <details id="cnm-handbook-toc-details" open class="cnm-bg-inset cnm-border cnm-radius-ctrl cnm-pad-input cnm-mb-3">
                                <summary class="cnm-handbook-toc-summary">
                                    <span>Handbook Contents (<span id="cnm-handbook-toc-count"><?php echo count($hbSections); ?></span> sections)</span>
                                    <span class="mini cnm-text-muted cnm-fw-medium">Toggle contents ▾</span>
                                </summary>
                                <nav id="cnm-handbook-toc-nav" aria-label="Handbook sections" class="cnm-u-flex cnm-u-flex-wrap cnm-u-gap-2 cnm-mt-2">
                                    <?php foreach ($hbSections as $sIdx => $hbSec):
                                        $secId = (string) ($hbSec['id'] ?? ('sec_' . ($sIdx + 1)));
                                        $secTitle = (string) ($hbSec['title'] ?? ('Section ' . ($sIdx + 1)));
                                        $cleanSecTitle = (string) preg_replace('/^\d+\.\s*/', '', $secTitle);
                                    ?>
                                        <a href="#hb-section-<?php echo esc_attr($secId); ?>"
                                           class="btn cnm-hb-toc-link"
                                           data-sec-idx="<?php echo esc_attr($sIdx); ?>"
                                           data-section-id="<?php echo esc_attr($secId); ?>"
                                           data-section-title="<?php echo esc_attr($secTitle); ?>">
                                            <?php echo esc_html(($sIdx + 1) . '. ' . $cleanSecTitle); ?>
                                        </a>
                                    <?php endforeach; ?>
                                </nav>
                            </details>

                            <div id="cnm-handbook-no-matches" data-search-state="no_results" class="cnm-u-hidden cnm-u-text-center cnm-pad-card cnm-bg-inset cnm-border cnm-radius-ctrl cnm-mb-3">
                                <strong class="cnm-u-block cnm-text-primary cnm-u-mb-1">No handbook sections match your search.</strong>
                                <p class="mini cnm-mb-3 cnm-text-muted">Try a different concept term, symbol, or clear your search filter.</p>
                                <div class="cnm-u-flex cnm-u-gap-2 cnm-u-justify-center cnm-u-flex-wrap">
                                    <button type="button" id="cnm-btn-clear-handbook-search" class="btn primary">Clear search</button>
                                    <button type="button" id="cnm-btn-edit-handbook-search" class="btn">Edit search</button>
                                </div>
                            </div>

                            <div id="cnm-handbook-article-body" data-no-i18n="1">
                                <?php foreach ($hbSections as $sIdx => $hbSec):
                                    $secId = (string) ($hbSec['id'] ?? ('sec_' . ($sIdx + 1)));
                                    $secTitle = (string) ($hbSec['title'] ?? ('Section ' . ($sIdx + 1)));
                                    $cleanSecTitle = (string) preg_replace('/^\d+\.\s*/', '', $secTitle);
                                    $rawSecContent = (string) ($hbSec['content'] ?? '');
                                    $renderedSecHtml = !empty($hbSec['rendered_html'])
                                        ? (string) $hbSec['rendered_html']
                                        : wp_kses_post(nl2br(esc_html($rawSecContent)));
                                    $plainSearchText = strtolower($secTitle . ' ' . wp_strip_all_tags($rawSecContent) . ' ' . ($hbSec['formula_note'] ?? '') . ' ' . ($hbSec['key_takeaway'] ?? ''));
                                ?>
                                    <article id="hb-section-<?php echo esc_attr($secId); ?>"
                                             class="cnm-handbook-section-card cnm-bg-inset cnm-border cnm-radius-md cnm-p-4 cnm-scroll-mt-nav"
                                             data-sec-idx="<?php echo esc_attr($sIdx); ?>"
                                             data-section-id="<?php echo esc_attr($secId); ?>"
                                             data-section-title="<?php echo esc_attr($secTitle); ?>"
                                             data-search-text="<?php echo esc_attr($plainSearchText); ?>"
                                            >
                                        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-gap-2 cnm-u-flex-wrap cnm-mb-2">
                                            <h4 class="cnm-handbook-section-heading">
                                                <span><?php echo esc_html(($sIdx + 1) . '. ' . $cleanSecTitle); ?></span>
                                                <a href="#hb-section-<?php echo esc_attr($secId); ?>"
                                                   class="cnm-hb-section-anchor-link mini cnm-text-gold cnm-no-underline cnm-u-font-semi"
                                                   data-section-id="<?php echo esc_attr($secId); ?>"
                                                   data-section-title="<?php echo esc_attr($secTitle); ?>"
                                                   aria-label="Direct link to section <?php echo esc_attr($secTitle); ?>"
                                                  >#</a>
                                            </h4>
                                            <div class="cnm-u-flex cnm-gap-2 cnm-u-flex-wrap">
                                                <button type="button" class="btn cnm-btn-save-hb-section" data-section-id="<?php echo esc_attr($secId); ?>" data-section-title="<?php echo esc_attr($secTitle); ?>">Save section</button>
                                                <button type="button" class="btn cnm-btn-ask-hb-section" data-section-id="<?php echo esc_attr($secId); ?>" data-section-title="<?php echo esc_attr($secTitle); ?>">Ask doubt</button>
                                            </div>
                                        </div>
                                        <div class="cnm-hb-section-content cnm-text-muted cnm-mb-2 cnm-overflow-x-auto">
                                            <?php echo $renderedSecHtml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized via CourseRepository::renderSafeHandbookHtml ?>
                                        </div>
                                        <?php if (!empty($hbSec['formula_note'])): ?>
                                            <div class="cnm-hb-formula-note">
                                                <?php echo esc_html($hbSec['formula_note']); ?>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (!empty($hbSec['key_takeaway'])): ?>
                                            <div class="cnm-hb-key-takeaway">
                                                <strong>Key Takeaway:</strong> <?php echo esc_html($hbSec['key_takeaway']); ?>
                                            </div>
                                        <?php endif; ?>
                                    </article>
                                <?php endforeach; ?>
                            </div>

                            <!-- Previous / Next Section Navigation -->
                            <div id="cnm-handbook-prev-next-nav" class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-gap-2 cnm-u-flex-wrap cnm-u-mt-4 cnm-pt-3 cnm-border-t">
                                <button type="button" id="cnm-hb-prev-section" class="btn" disabled>
                                    &larr; Previous section
                                </button>
                                <span id="cnm-hb-active-section-indicator" class="mini cnm-text-muted">
                                    <?php if (!empty($hbSections)): ?>
                                        Section 1 of <?php echo count($hbSections); ?>: <strong class="cnm-text-primary"><?php echo esc_html($hbSections[0]['title'] ?? 'Section 1'); ?></strong>
                                    <?php endif; ?>
                                </span>
                                <button type="button" id="cnm-hb-next-section" class="btn" <?php echo count($hbSections) <= 1 ? 'disabled' : ''; ?>>
                                    Next section &rarr;
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tab Pane 2: My Notes -->
                <div class="cnm-tab-pane cnm-u-hidden" id="pane-notes" role="tabpanel" aria-labelledby="tab-notes">
                    <?php if (empty($isParentViewer)): ?>
                        <label for="cnm-student-note" class="cnm-u-block cnm-u-mb-2 cnm-u-font-semi cnm-text-primary">A note for your next revision</label>
                        <textarea id="cnm-student-note" rows="5" placeholder="Record your key takeaways, formula variations, or questions to revisit..."><?php echo esc_textarea($savedNote ?? ''); ?></textarea>
                        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center">
                            <span id="cnm-note-status" class="mini"></span>
                            <button type="button" id="cnm-btn-save-note" class="btn primary">Save note</button>
                        </div>
                    <?php else: ?>
                        <p class="mini cnm-my-2 cnm-text-muted" id="cnm-parent-private-note-notice">
                            Private lesson notes are visible only to the student.
                        </p>
                    <?php endif; ?>
                </div>

                <!-- Tab Pane 3: Checkpoint Diagnostic -->
                <?php
                $chk = $checkpoint ?? null;
                $chkAttempt = $chk['active_attempt'] ?? null;
                $firstAttemptSum = $chk['first_attempt_summary'] ?? null;
                $isChkCompleted = !empty($chkAttempt) && ($chkAttempt['status'] ?? '') === 'completed';
                $savedAnswers = !empty($chkAttempt['saved_answers']) && is_array($chkAttempt['saved_answers']) ? $chkAttempt['saved_answers'] : [];
                $detailedResults = !empty($chkAttempt['detailed_results']) && is_array($chkAttempt['detailed_results']) ? $chkAttempt['detailed_results'] : [];

                $expSpec = !empty($exploration['spec']) ? $exploration['spec'] : null;
                $expState = !empty($exploration['state']) ? $exploration['state'] : null;
                $isPredictionLocked = !empty($expState['prediction_locked']);
                $isOutcomeWithheld = !empty($expState['outcome_withheld']) || !$isPredictionLocked;
                $hasExplanation = !empty($expState['student_explanation']);
                $isKeyPointsRevealed = !empty($expState['key_points_revealed']);
                $isReflectionDone = !empty($expState['comparison_choice']) || !empty($expState['reflection_skipped']);
                $isExplainUnlocked = !empty($expState['explain_unlocked'])
                    || in_array((string) ($expState['step'] ?? ''), ['explain', 'completed'], true)
                    || $hasExplanation
                    || $isKeyPointsRevealed
                    || $isReflectionDone;
                $currentR = isset($expState['distance_r']) ? (float) $expState['distance_r'] : 0.50;
                $currentI = (!$isOutcomeWithheld && isset($expState['computed_i']) && $expState['computed_i'] !== null)
                    ? (float) $expState['computed_i']
                    : null;
                ?>

                <?php require __DIR__ . '/player-tab-explore.php'; ?>
                <?php require __DIR__ . '/player-tab-checkpoint.php'; ?>

                <div class="section-note cnm-u-mt-6">
                    Lesson coverage records exposure. Your checkpoint gives separate evidence of understanding.
                </div>
            </div>

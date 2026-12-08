<?php
/**
 * Lesson Player Partial — Supplements Tabs Workspace (Key Idea, Visuals, Formulas, Handbook, Notes, Explore, Checkpoint)
 */
?>
            <!-- Interaction & Connected Supplements Tabs Card -->
            <div class="card" id="cnm-lesson-supplements-card">
                <div class="tabs cnm-u-flex cnm-u-flex-wrap cnm-u-x63af93" id="cnm-lesson-tabs" role="tablist">
                    <button type="button" class="active" data-tab="key-idea" role="tab" aria-selected="true" id="tab-key-idea">Key idea</button>
                    <button type="button" data-tab="visuals" data-expect-published="<?php echo ($visualsStatus !== 'none') ? '1' : '0'; ?>" role="tab" aria-selected="false" id="tab-visuals">
                        Visuals <?php if (!empty($lessonVisuals)): ?><span class="tag gold cnm-u-x67e159"><?php echo count($lessonVisuals); ?></span><?php elseif ($visualsStatus === 'unavailable'): ?><span class="tag cnm-u-x67e159 cnm-u-x4b9ce8">!</span><?php endif; ?>
                    </button>
                    <button type="button" data-tab="formula-chart" data-expect-published="<?php echo ($formulaChartStatus !== 'none') ? '1' : '0'; ?>" role="tab" aria-selected="false" id="tab-formula-chart">
                        Formula Chart <?php if ($lessonFormulaChart && !empty($lessonFormulaChart['entries'])): ?><span class="tag gold cnm-u-x67e159"><?php echo count($lessonFormulaChart['entries']); ?></span><?php endif; ?>
                    </button>
                    <button type="button" data-tab="handbook" data-expect-published="<?php echo ($handbookStatus !== 'none') ? '1' : '0'; ?>" role="tab" aria-selected="false" id="tab-handbook">
                        Handbook <?php if ($lessonHandbook && (!empty($lessonHandbook['sections']) || !empty($lessonHandbook['has_pdf']))): ?><span class="tag gold cnm-u-x67e159">●</span><?php elseif ($handbookStatus === 'unavailable'): ?><span class="tag cnm-u-x67e159 cnm-u-x4b9ce8">!</span><?php endif; ?>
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
                        <div class="cnm-lesson-description cnm-u-x614935 cnm-u-x465533 cnm-u-xd1ee63" data-no-i18n="1">
                            <?php echo wp_kses_post($lessonDescriptionHtml); ?>
                        </div>
                    <?php endif; ?>

                    <div id="cnm-lesson-outline-section" class="cnm-u-x19ab41 cnm-u-xea0385 cnm-u-x76ed9a cnm-u-xae39ed cnm-u-xeb7e85">
                        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap cnm-u-x2d98ad">
                            <div class="eyebrow cnm-u-xce94de cnm-u-m-0">Timestamped Lesson Outline</div>
                            <?php if (!empty($lessonOutlineItems)): ?>
                                <span class="mini cnm-u-xbf045a">Select a timestamp to jump directly to that concept segment</span>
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
                                        <span class="tag gold cnm-outline-time-badge cnm-u-xa93517 cnm-u-xc2bafe"><?php echo esc_html(gmdate('i:s', $oSec)); ?></span>
                                        <span class="cnm-u-flex cnm-u-flex-col cnm-u-x43638e cnm-u-x2cd52a">
                                            <strong class="cnm-u-x2f0799 cnm-u-font-semi"><?php echo esc_html($oItem['title'] ?? ''); ?></strong>
                                            <?php if (!empty($oItem['summary'])): ?>
                                                <span class="mini cnm-u-x614935"><?php echo esc_html($oItem['summary']); ?></span>
                                            <?php endif; ?>
                                        </span>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div id="cnm-outline-empty-state" data-outline-state="no_outline_published" class="mini cnm-u-x614935 cnm-u-xdf6767">
                                No timestamped outline is published for this lesson yet.
                            </div>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($lesson['resource_url'])): ?>
                        <div id="cnm-key-idea-pdf-card" class="cnm-u-x19ab41 cnm-u-xea0385 cnm-u-x76ed9a cnm-u-xfb77ce cnm-u-mb-5 cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-u-xa6798b">
                            <div>
                                <small class="cnm-u-x5db9ed cnm-u-x4342a5"><?php echo $isReinforce ? 'Supplementary material (PDF)' : 'Protected Study Material (PDF)'; ?></small>
                                <div class="cnm-u-font-semi cnm-u-x3e06b3 cnm-u-xaeb83f cnm-u-flex cnm-u-items-center cnm-u-x63af93">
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
                        <div id="cnm-key-idea-pdf-unavailable" data-resource-state="unavailable" class="cnm-u-x19ab41 cnm-u-xe4a847 cnm-u-x76ed9a cnm-u-xb5edc1 cnm-u-mb-5 cnm-u-x614935">
                            <strong class="cnm-u-xce94de">Supplementary PDF unavailable:</strong> The printable PDF file for this lesson is currently unavailable.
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
                             data-understanding-state="<?php echo esc_attr($undState); ?>" class="cnm-u-x19ab41 cnm-u-xea0385 cnm-u-x76ed9a cnm-u-xae39ed cnm-u-xeb7e85">
                            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-u-gap-3 cnm-u-flex-wrap">
                                <div class="cnm-u-x2cd52a cnm-u-x127675">
                                    <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap cnm-u-mb-1">
                                        <span class="eyebrow cnm-u-xce94de cnm-u-m-0">PERSONAL CONCEPT UNDERSTANDING</span>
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
                                    <p class="mini cnm-u-m-0 cnm-u-x614935 cnm-u-xda9c52">
                                        Mark <strong class="cnm-u-x2f0799">Still unclear</strong> to place this concept in <a href="<?php echo esc_url(site_url('/dashboard/courses/revisit?category=unclear')); ?>" class="cnm-u-xce94de cnm-u-x744734">My Revisit List</a>, or <strong class="cnm-u-x2f0799">Clear to me</strong> once it clicks. Personal self-report only — never alters check results, scores, or topic ratings.
                                    </p>
                                </div>
                                <?php if (!$isParentReadOnly): ?>
                                    <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap">
                                        <button type="button"
                                                id="cnm-btn-mark-still-unclear"
                                                class="btn <?php echo $undState === 'still_unclear' ? 'primary' : ''; ?> cnm-u-minh-44 cnm-u-iflex cnm-u-items-center cnm-u-x63af93"
                                                aria-pressed="<?php echo $undState === 'still_unclear' ? 'true' : 'false'; ?>"
                                               >
                                            Still unclear
                                        </button>
                                        <button type="button"
                                                id="cnm-btn-mark-clear-to-me"
                                                class="btn <?php echo $undState === 'clear_to_me' ? 'primary' : ''; ?> cnm-u-minh-44 cnm-u-iflex cnm-u-items-center cnm-u-x63af93"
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
                                 class="mini cnm-u-hidden cnm-u-x54d32d cnm-u-x614935"
                                ></div>
                            <div id="cnm-lesson-understanding-recovery" class="cnm-u-hidden cnm-u-x54d32d cnm-u-x96bfe9 cnm-u-xb08f71 cnm-u-xa4e939 cnm-u-x7ffe05">
                                <div id="cnm-lesson-understanding-error-msg" class="mini cnm-u-xce94de cnm-u-mb-2"></div>
                                <div class="cnm-u-flex cnm-u-gap-2 cnm-u-flex-wrap">
                                    <button type="button" id="cnm-btn-retry-understanding" class="btn sm primary cnm-u-minh-44 cnm-u-x121dd7">Retry update</button>
                                    <button type="button" id="cnm-btn-reconcile-understanding" class="btn sm cnm-u-minh-44 cnm-u-x121dd7">Reconcile status</button>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="cnm-u-xda0a5f cnm-u-xe4b0bf cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-u-x1e4e71">
                        <div class="mini">
                            Duration: <strong class="cnm-u-x3e06b3"><?php echo esc_html($durationLabel); ?></strong> · 
                            Threshold: <strong class="cnm-u-x3e06b3"><?php echo esc_html($threshold); ?>%</strong>
                        </div>
                        <div>
                            <?php if ($isCompleted): ?>
                                <span class="tag gold cnm-u-xc53472">✓ Lesson Completed</span>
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
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-u-flex-wrap cnm-u-xa6798b cnm-u-x390758 cnm-u-x0e7ea9 cnm-u-x9800b6">
                        <div class="cnm-u-x2cd52a">
                            <div class="eyebrow cnm-u-mb-1">CONCEPT VISUAL VIEWER</div>
                            <div class="mini cnm-u-x614935"><?php echo esc_html($lessonContextLine); ?></div>
                        </div>
                        <div class="cnm-u-flex cnm-u-gap-2 cnm-u-items-center cnm-u-flex-wrap">
                            <button type="button" id="cnm-btn-save-visual" class="btn" style="display: <?php echo !empty($lessonVisuals) ? 'inline-flex' : 'none'; ?>;">Save visual</button>
                            <button type="button" id="cnm-btn-ask-visual" class="btn" style="display: <?php echo !empty($lessonVisuals) ? 'inline-flex' : 'none'; ?>;">Ask about this visual</button>
                            <span id="cnm-visual-save-status" class="mini cnm-u-xce94de"></span>
                            <button type="button" class="btn cnm-btn-refresh-supplement" data-resource="visuals">Refresh status</button>
                            <button type="button" id="cnm-btn-return-from-visual" class="btn primary">
                                Return to lesson
                            </button>
                        </div>
                    </div>

                    <!-- Live Resource Status Banner for Visuals -->
                    <div id="cnm-resource-live-state-visuals" class="cnm-resource-live-banner" data-resource-state="<?php echo empty($lessonVisuals) ? ($visualsStatus === 'unavailable' ? 'unavailable' : 'no_resource_published') : 'ready'; ?>" style="display: <?php echo (empty($lessonVisuals)) ? 'block' : 'none'; ?>; background: var(--cnm-lp-inset-bg, #070E1B); border: 1px solid var(--cnm-lp-border, #2B3B52); border-radius: 8px; padding: 18px 16px; margin-bottom: 14px; text-align: center;">
                        <?php if ($visualsStatus === 'unavailable' && empty($lessonVisuals)): ?>
                            <strong class="cnm-u-block cnm-u-xce94de cnm-u-x4feedf">Concept visual is currently unavailable.</strong>
                            <p class="mini cnm-u-x2d71c3 cnm-u-x614935">A diagram was registered for this lesson, but its image file could not be loaded or verified.</p>
                            <button type="button" class="btn cnm-btn-refresh-supplement" data-resource="visuals">Retry loading visual</button>
                        <?php elseif (empty($lessonVisuals)): ?>
                            <strong class="cnm-u-block cnm-u-x2f0799 cnm-u-x4feedf">No concept visual is published for this lesson yet.</strong>
                            <p class="mini cnm-u-m-0 cnm-u-x614935">Continue with the animated explanation or explore the Formula Chart and Handbook.</p>
                        <?php endif; ?>
                    </div>

                    <div id="cnm-visual-partial-unavailable" data-resource-state="<?php echo (!empty($unavailableVisuals) && !empty($lessonVisuals)) ? 'unavailable' : 'ready'; ?>" style="display: <?php echo (!empty($unavailableVisuals) && !empty($lessonVisuals)) ? 'block' : 'none'; ?>; background: rgba(242, 184, 75, 0.08); border: 1px solid rgba(242, 184, 75, 0.35); border-radius: 8px; padding: 10px 14px; margin-bottom: 12px; color: var(--cnm-lp-muted, #BBC7D8);">
                        <?php if (!empty($unavailableVisuals) && !empty($lessonVisuals)): ?>
                            <strong class="cnm-u-xce94de">Note:</strong> <?php echo count($unavailableVisuals); ?> additional diagram(s) registered for this lesson are currently unavailable.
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
                        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-u-xa6798b cnm-u-mb-3">
                            <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap cnm-u-x2cd52a">
                                <span class="tag gold" id="cnm-visual-viewer-badge"><?php echo esc_html(($firstVis['label'] ?? 'Concept Diagram') ?: 'Concept Diagram'); ?></span>
                                <strong id="cnm-visual-viewer-title" class="cnm-section-heading"><?php echo esc_html(($firstVis['title'] ?? '') ?: $lesson['title']); ?></strong>
                            </div>
                            <div class="cnm-visual-toolbar cnm-u-flex cnm-u-x63af93 cnm-u-items-center cnm-u-flex-wrap" role="toolbar" aria-label="Diagram zoom and pan controls">
                                <button type="button" id="cnm-visual-zoom-out" class="btn" aria-label="Zoom out diagram">&minus;</button>
                                <span id="cnm-visual-zoom-readout" class="mini cnm-u-x818242 cnm-u-text-center cnm-u-font-bold cnm-u-x2f0799">100%</span>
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

                        <div id="cnm-visual-stage" tabindex="0" role="region" aria-label="Interactive concept diagram stage (use arrow keys or toolbar buttons to pan, + or - to zoom, 0 to reset)" class="cnm-u-x19ab41 cnm-u-xea0385 cnm-u-x420aab cnm-u-x9e7cc8 cnm-u-xf152cc cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-u-xbb27b9 cnm-u-x50666a cnm-u-xafa7d1 cnm-u-x95c477">
                            <img id="cnm-visual-stage-img"
                                src="<?php echo esc_url($firstVisUrl); ?>"
                                alt="<?php echo esc_attr($firstVis['alt_text'] ?: $firstVis['title'] ?: 'Concept visual diagram'); ?>" class="cnm-u-xeef7ea cnm-u-xe3d524 cnm-u-x0a8ca1 cnm-u-xb0d8f7 cnm-u-x868a6e cnm-u-x75efb2 cnm-u-xc6b099">
                            <div id="cnm-visual-error-state" data-resource-state="unavailable" class="cnm-u-hidden cnm-u-flex-col cnm-u-items-center cnm-u-justify-center cnm-u-text-center cnm-u-xf8d354">
                                <strong class="cnm-u-xce94de cnm-u-x4feedf">Diagram could not be loaded.</strong>
                                <p class="mini cnm-u-x2d71c3 cnm-u-x614935">This concept visual is currently unavailable or failed validation.</p>
                                <button type="button" id="cnm-btn-retry-visual-img" class="btn">Retry diagram</button>
                            </div>
                        </div>
                        <div class="cnm-u-x19ab41 cnm-u-xea0385 cnm-u-x76ed9a cnm-u-x3ba727 cnm-u-x54d32d">
                            <div id="cnm-visual-viewer-caption" class="cnm-visual-viewer-caption">
                                <?php echo esc_html($firstVis['caption'] ?: ($firstVis['title'] ?? '')); ?>
                            </div>
                            <div id="cnm-visual-viewer-alt" class="mini cnm-u-x614935">
                                <strong>Accessible description:</strong> <span id="cnm-visual-viewer-alt-text"><?php echo esc_html($firstVis['alt_text'] ?: $firstVis['title'] ?: 'Concept diagram'); ?></span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tab Pane: Formula Chart (Section 4) -->
                <div class="cnm-tab-pane cnm-u-hidden" id="pane-formula-chart" role="tabpanel" aria-labelledby="tab-formula-chart">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-u-flex-wrap cnm-u-xa6798b cnm-u-x390758 cnm-u-x0e7ea9 cnm-u-x9800b6">
                        <div class="cnm-u-x2cd52a">
                            <div class="eyebrow cnm-u-mb-1">FORMULA RESOURCE VIEWER</div>
                            <div class="mini cnm-u-x614935"><?php echo esc_html($lessonContextLine); ?></div>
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
                        <strong class="cnm-u-block cnm-u-x2f0799 cnm-u-x4feedf">No formula chart is published for this lesson yet.</strong>
                        <p class="mini cnm-u-m-0 cnm-u-x614935">A structured formula reference has not been published for this concept lesson yet.</p>
                    </div>

                    <div id="cnm-formula-viewer-content" style="display: <?php echo (!$lessonFormulaChart || empty($lessonFormulaChart['entries'])) ? 'none' : 'block'; ?>;">
                        <div class="cnm-u-x390758">
                            <h3 id="cnm-formula-chart-title" class="cnm-u-x98fa46"><?php echo esc_html($lessonFormulaChart['title'] ?? 'Formula Chart'); ?></h3>
                            <div id="cnm-formula-chart-overview" class="cnm-formula-chart-overview" style="display: <?php echo !empty($lessonFormulaChart['overview']) ? 'block' : 'none'; ?>;">
                                <?php if (!empty($lessonFormulaChart['overview'])): ?>
                                    <strong class="cnm-u-xce94de">Axis &amp; Reference Conditions:</strong> <span id="cnm-formula-chart-overview-text"><?php echo esc_html($lessonFormulaChart['overview']); ?></span>
                                <?php else: ?>
                                    <strong class="cnm-u-xce94de">Axis &amp; Reference Conditions:</strong> <span id="cnm-formula-chart-overview-text"></span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div id="cnm-formula-entries-list" data-no-i18n="1" class="cnm-u-flex cnm-u-flex-col cnm-u-x1e4e71">
                            <?php foreach (($lessonFormulaChart['entries'] ?? []) as $fIdx => $fEntry):
                                $fName = (string) ($fEntry['name'] ?? 'Relation');
                                $fExpr = (string) ($fEntry['expression'] ?? '');
                                $fUnits = (string) ($fEntry['units'] ?? '');
                                $fCond = (string) ($fEntry['conditions'] ?? '');
                                $fId = !empty($fEntry['id']) ? (string) $fEntry['id'] : ('formula_' . $fIdx);
                                $fAccessible = (string) ($fEntry['accessible_text'] ?? ($fName . ': ' . $fExpr . ($fUnits !== '' ? ' (SI Unit: ' . $fUnits . ')' : '')));
                            ?>
                                <div class="cnm-formula-entry-card cnm-u-x19ab41 cnm-u-xea0385 cnm-u-x76ed9a cnm-u-xae39ed cnm-u-x2cd52a cnm-u-xd7fc27" id="formula-card-<?php echo esc_attr($fId); ?>" data-formula-id="<?php echo esc_attr($fId); ?>" data-formula-name="<?php echo esc_attr($fName); ?>" data-formula-expr="<?php echo esc_attr($fExpr); ?>">
                                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-u-gap-2 cnm-u-mb-2">
                                        <strong class="cnm-formula-entry-name"><?php echo esc_html($fName); ?></strong>
                                        <div class="cnm-u-flex cnm-u-items-center cnm-u-x63af93 cnm-u-flex-wrap">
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
                                        <p class="mini cnm-u-x2d71c3 cnm-u-x614935"><strong>Validity / Axis Condition:</strong> <?php echo esc_html($fCond); ?></p>
                                    <?php endif; ?>
                                    <?php if (!empty($fEntry['symbols']) && is_array($fEntry['symbols'])): ?>
                                        <div class="cnm-formula-symbols-wrap cnm-u-x42d445 cnm-u-xeef7ea">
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
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-u-flex-wrap cnm-u-xa6798b cnm-u-x390758 cnm-u-x0e7ea9 cnm-u-x9800b6">
                        <div class="cnm-u-x2cd52a cnm-u-x83462a">
                            <div class="eyebrow cnm-u-mb-1">CONCEPT HANDBOOK READER</div>
                            <h3 id="cnm-handbook-reader-title" class="cnm-u-xa238d6"><?php echo esc_html($lessonHandbook['title'] ?? ($lesson['title'] . ' Handbook')); ?></h3>
                            <div class="mini cnm-u-x614935"><?php echo esc_html($lessonContextLine); ?></div>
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
                        <strong class="cnm-u-xce94de">Printable PDF unavailable:</strong> The optional PDF file for this Handbook is currently unavailable on disk. The complete flowing Handbook remains available below.
                    </div>

                    <!-- Section Status Notice (shown when a remembered or linked section was renamed or unpublished/removed) -->
                    <div id="cnm-handbook-section-notice" role="status" aria-live="polite" class="cnm-u-hidden cnm-u-x9da6c7 cnm-u-x149edb cnm-u-x76ed9a cnm-u-x8ebf6e cnm-u-x390758 cnm-u-x2f0799"></div>

                    <!-- Live Resource Status Banner for Handbook -->
                    <?php
                    $hbHasSections = !empty($lessonHandbook['sections']) && is_array($lessonHandbook['sections']);
                    $hbHasPdf = !empty($lessonHandbook['has_pdf']);
                    $hbInitialState = ($hbHasSections || $hbHasPdf) ? 'ready' : ($handbookStatus === 'unavailable' ? 'unavailable' : 'no_resource_published');
                    ?>
                    <div id="cnm-resource-live-state-handbook" class="cnm-resource-live-banner" data-resource-state="<?php echo esc_attr($hbInitialState); ?>" style="display: <?php echo ($hbInitialState === 'ready') ? 'none' : 'block'; ?>; background: var(--cnm-lp-inset-bg, #070E1B); border: 1px solid var(--cnm-lp-border, #2B3B52); border-radius: 8px; padding: 18px 16px; margin-bottom: 14px; text-align: center;">
                        <?php if ($hbInitialState === 'unavailable'): ?>
                            <strong class="cnm-u-block cnm-u-xce94de cnm-u-x4feedf">Concept Handbook is currently unavailable.</strong>
                            <p class="mini cnm-u-x2d71c3 cnm-u-x614935">A supplement was registered for this lesson, but its file could not be loaded.</p>
                            <button type="button" class="btn cnm-btn-refresh-supplement" data-resource="handbook">Retry loading Handbook</button>
                        <?php else: ?>
                            <strong class="cnm-u-block cnm-u-x2f0799 cnm-u-x4feedf">No Handbook is published for this lesson yet.</strong>
                            <p class="mini cnm-u-m-0 cnm-u-x614935">A structured concept handbook has not been published for this lesson yet.</p>
                        <?php endif; ?>
                    </div>

                    <?php
                    $hbSections = $hbHasSections ? $lessonHandbook['sections'] : [];
                    ?>
                    <div id="cnm-handbook-reader-content" style="display: <?php echo ($hbHasSections || $hbHasPdf) ? 'block' : 'none'; ?>;">
                        <div id="cnm-handbook-sections-wrap" style="display: <?php echo !empty($hbSections) ? 'block' : 'none'; ?>;">
                            <!-- In-Handbook Search & Table of Contents -->
                            <div class="cnm-u-flex cnm-u-xa6798b cnm-u-items-center cnm-u-x390758 cnm-u-flex-wrap">
                                <input type="search" id="cnm-handbook-search-input" placeholder="Search within handbook..." aria-label="Search within handbook">
                                <span id="cnm-handbook-search-count" class="mini cnm-u-xce94de"></span>
                            </div>

                            <details id="cnm-handbook-toc-details" open class="cnm-u-x19ab41 cnm-u-xea0385 cnm-u-x76ed9a cnm-u-x8ebf6e cnm-u-x390758">
                                <summary class="cnm-handbook-toc-summary">
                                    <span>Handbook Contents (<span id="cnm-handbook-toc-count"><?php echo count($hbSections); ?></span> sections)</span>
                                    <span class="mini cnm-u-xbf045a cnm-u-xaf5bb0">Toggle contents ▾</span>
                                </summary>
                                <nav id="cnm-handbook-toc-nav" aria-label="Handbook sections" class="cnm-u-flex cnm-u-flex-wrap cnm-u-gap-2 cnm-u-x54d32d">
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

                            <div id="cnm-handbook-no-matches" data-search-state="no_results" class="cnm-u-hidden cnm-u-text-center cnm-u-x08cda3 cnm-u-x19ab41 cnm-u-xea0385 cnm-u-x76ed9a cnm-u-x390758">
                                <strong class="cnm-u-block cnm-u-x2f0799 cnm-u-mb-1">No handbook sections match your search.</strong>
                                <p class="mini cnm-u-xf31d78 cnm-u-x614935">Try a different concept term, symbol, or clear your search filter.</p>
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
                                             class="cnm-handbook-section-card cnm-u-x19ab41 cnm-u-xea0385 cnm-u-x420aab cnm-u-x0af041 cnm-u-xd7fc27"
                                             data-sec-idx="<?php echo esc_attr($sIdx); ?>"
                                             data-section-id="<?php echo esc_attr($secId); ?>"
                                             data-section-title="<?php echo esc_attr($secTitle); ?>"
                                             data-search-text="<?php echo esc_attr($plainSearchText); ?>"
                                            >
                                        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-u-xa6798b cnm-u-flex-wrap cnm-u-x2d98ad">
                                            <h4 class="cnm-handbook-section-heading">
                                                <span><?php echo esc_html(($sIdx + 1) . '. ' . $cleanSecTitle); ?></span>
                                                <a href="#hb-section-<?php echo esc_attr($secId); ?>"
                                                   class="cnm-hb-section-anchor-link mini cnm-u-xce94de cnm-u-xbc605c cnm-u-font-semi"
                                                   data-section-id="<?php echo esc_attr($secId); ?>"
                                                   data-section-title="<?php echo esc_attr($secTitle); ?>"
                                                   aria-label="Direct link to section <?php echo esc_attr($secTitle); ?>"
                                                  >#</a>
                                            </h4>
                                            <div class="cnm-u-flex cnm-u-x63af93 cnm-u-flex-wrap">
                                                <button type="button" class="btn cnm-btn-save-hb-section" data-section-id="<?php echo esc_attr($secId); ?>" data-section-title="<?php echo esc_attr($secTitle); ?>">Save section</button>
                                                <button type="button" class="btn cnm-btn-ask-hb-section" data-section-id="<?php echo esc_attr($secId); ?>" data-section-title="<?php echo esc_attr($secTitle); ?>">Ask doubt</button>
                                            </div>
                                        </div>
                                        <div class="cnm-hb-section-content cnm-u-x614935 cnm-u-x2d98ad cnm-u-x42d445">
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
                            <div id="cnm-handbook-prev-next-nav" class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-xa6798b cnm-u-flex-wrap cnm-u-mt-4 cnm-u-xcd6488 cnm-u-xe82e48">
                                <button type="button" id="cnm-hb-prev-section" class="btn" disabled>
                                    &larr; Previous section
                                </button>
                                <span id="cnm-hb-active-section-indicator" class="mini cnm-u-x614935">
                                    <?php if (!empty($hbSections)): ?>
                                        Section 1 of <?php echo count($hbSections); ?>: <strong class="cnm-u-x2f0799"><?php echo esc_html($hbSections[0]['title'] ?? 'Section 1'); ?></strong>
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
                        <label for="cnm-student-note" class="cnm-u-block cnm-u-mb-2 cnm-u-font-semi cnm-u-x3e06b3">A note for your next revision</label>
                        <textarea id="cnm-student-note" rows="5" placeholder="Record your key takeaways, formula variations, or questions to revisit..."><?php echo esc_textarea($savedNote ?? ''); ?></textarea>
                        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center">
                            <span id="cnm-note-status" class="mini"></span>
                            <button type="button" id="cnm-btn-save-note" class="btn primary">Save note</button>
                        </div>
                    <?php else: ?>
                        <p class="mini cnm-u-x899db4 cnm-u-x3b2ea3" id="cnm-parent-private-note-notice">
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

                <!-- Tab Pane: Predict & Explore (Physics Simulation & Reflection) -->
                <?php if ($expSpec): ?>
                <div class="cnm-tab-pane cnm-u-hidden" id="pane-explore" role="tabpanel" aria-labelledby="tab-explore">
                        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-x9d2155 cnm-u-x3ac866 cnm-u-xeb7e85 cnm-u-flex-wrap cnm-u-xa6798b">
                            <div>
                                <div class="eyebrow cnm-u-xce94de cnm-u-xa238d6">Predict &rarr; Explore &rarr; Explain</div>
                                <h3 class="cnm-u-m-0"><?php echo esc_html($expSpec['title'] ?? 'Predict & Explore: Moment of Inertia of Point Masses'); ?></h3>
                                <p class="mini cnm-u-x6c63b4 cnm-u-x614935">Active physics modeling &middot; Commit your prediction before running the simulation.</p>
                            </div>
                            <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2">
                                <span class="tag gold" id="cnm-explore-status-badge">
                                    <?php echo $isReflectionDone ? 'Completed' : ($isKeyPointsRevealed ? 'Comparing' : ($isExplainUnlocked ? 'Explaining' : ($isPredictionLocked ? 'Exploring' : 'Predict'))); ?>
                                </span>
                            </div>
                        </div>

                        <div id="cnm-explore-status-msg" role="status" aria-live="polite" class="cnm-u-hidden cnm-u-x8ebf6e cnm-u-xb08f71 cnm-u-xeefff2 cnm-u-mb-4 cnm-u-xfecfda cnm-u-x517194"></div>
                        <div id="cnm-explore-retry-bar" class="cnm-u-hidden cnm-u-mb-4">
                            <button type="button" id="cnm-btn-retry-explore-op" class="btn cnm-u-minh-44 cnm-u-x121dd7 cnm-u-x398bc3 cnm-u-x3e057c cnm-u-x0d755c cnm-u-font-semi">
                                ↻ Retry Preserved Submission
                            </button>
                        </div>

                        <!-- Step 1: Predict -->
                        <div class="card cnm-u-x19ab41 cnm-u-xbc7412 cnm-u-xeb7e85 cnm-u-x0af041" id="cnm-card-predict">
                            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-3 cnm-u-flex-wrap cnm-u-gap-2">
                                <div class="cnm-u-font-bold cnm-u-x2f0799 cnm-u-xf11276 cnm-u-flex cnm-u-items-center cnm-u-gap-2">
                                    <span class="cnm-u-x424e74 cnm-u-xce94de cnm-u-xca63c2 cnm-u-xde3f80 cnm-u-x30e897 cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-u-x7a4594">1</span>
                                    Step 1: Predict Physical Behavior
                                </div>
                                <span id="cnm-predict-lock-indicator" class="tag <?php echo $isPredictionLocked ? 'gold' : ''; ?> cnm-u-xe9e0e4">
                                    <?php echo $isPredictionLocked ? 'Locked in' : 'Choice required'; ?>
                                </span>
                            </div>

                            <p class="cnm-u-xdf6710 cnm-u-x2f0799 cnm-u-x6dbc24 cnm-u-x390758">
                                <?php echo esc_html($expSpec['prediction_prompt'] ?? 'If the distance r of two 1 kg point masses from the rotation axis is doubled from 0.50 m to 1.00 m, how will the total moment of inertia I change?'); ?>
                            </p>

                            <div id="cnm-predict-options-list" class="cnm-u-flex cnm-u-flex-col cnm-u-xa6798b cnm-u-mb-4">
                                <?php foreach (($expSpec['prediction_options'] ?? []) as $opt): 
                                    $optId = $opt['id'];
                                    $isSel = ($expState['prediction_choice'] ?? '') === $optId;
                                ?>
                                    <label class="answer <?php echo $isSel ? 'selected' : ''; ?>" style="display: flex; align-items: center; gap: 12px; min-height: 44px; padding: 10px 14px; border: 1px solid <?php echo $isSel ? '#F2B84B' : '#2B3B52'; ?>; border-radius: 8px; background: <?php echo $isSel ? 'rgba(242,184,75,0.08)' : '#111A2B'; ?>; cursor: <?php echo $isPredictionLocked ? 'default' : 'pointer'; ?>;">
                                        <input type="radio" name="cnm_predict_choice" value="<?php echo esc_attr($optId); ?>" <?php echo $isSel ? 'checked' : ''; ?> <?php echo $isPredictionLocked ? 'disabled' : ''; ?> class="cnm-u-xdc08ca cnm-u-x8410c9">
                                        <strong class="cnm-u-xce94de cnm-u-xdf6710 cnm-u-x896eae"><?php echo esc_html($optId); ?>.</strong>
                                        <span class="cnm-u-x2f0799 cnm-u-x309466"><?php echo esc_html($opt['text']); ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>

                            <?php if (!$isPredictionLocked): ?>
                                <button type="button" id="cnm-btn-lock-prediction" class="btn primary cnm-u-minh-44 cnm-u-x121dd7 cnm-u-x3c4a19 cnm-u-font-semi">
                                    Lock in Prediction &amp; Unlock Model &rarr;
                                </button>
                            <?php else: ?>
                                <div id="cnm-prediction-locked-banner" class="cnm-u-xf64aa7 cnm-u-x53abad cnm-u-xb08f71 cnm-u-x8ebf6e cnm-u-x254d0c cnm-u-xeefff2">
                                    ✓ Your prediction (Option <strong><?php echo esc_html($expState['prediction_choice'] ?? ''); ?></strong>) is locked in. The simulation model is unlocked below.
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Step 2: Explore -->
                        <div class="card" id="cnm-card-explore" <?php echo $isPredictionLocked ? '' : 'inert aria-disabled="true"'; ?> style="background: var(--cnm-lp-inset-bg, #070E1B); border: 1px solid var(--line); margin-bottom: 18px; padding: 18px; <?php echo $isPredictionLocked ? '' : 'opacity: 0.5; pointer-events: none;'; ?>">
                            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-3 cnm-u-flex-wrap cnm-u-gap-2">
                                <div class="cnm-u-font-bold cnm-u-x2f0799 cnm-u-xf11276 cnm-u-flex cnm-u-items-center cnm-u-gap-2">
                                    <span class="cnm-u-x6c29a2 cnm-u-x984182 cnm-u-xca63c2 cnm-u-xde3f80 cnm-u-x30e897 cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-u-x7a4594">2</span>
                                    Step 2: Explore the Physical Model
                                </div>
                                <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2">
                                    <button type="button" id="cnm-btn-reset-explore" class="btn sm cnm-u-minh-44 cnm-u-x121dd7 cnm-u-x1d1c39 cnm-u-xea0385 cnm-u-x614935 cnm-u-x7a4594 cnm-u-x4d580a" <?php echo $isPredictionLocked ? '' : 'disabled'; ?> title="Reset r to 0.50m (preserves prediction)">
                                        ↺ Reset Model (r = 0.50 m)
                                    </button>
                                </div>
                            </div>

                            <div class="cnm-u-x1d1c39 cnm-u-xea0385 cnm-u-x76ed9a cnm-u-xb5edc1 cnm-u-mb-4">
                                <div class="eyebrow cnm-u-x984182 cnm-u-x98fa46 cnm-u-xe9e0e4">Quantities Held Constant</div>
                                <ul class="cnm-u-m-0 cnm-u-xc3e069 cnm-u-xeefff2 cnm-u-x614935 cnm-u-x6dbc24">
                                    <?php foreach (($expSpec['quantities_held_constant'] ?? []) as $qhc): ?>
                                        <li><?php echo esc_html($qhc); ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>

                            <div class="cnm-u-x6610b1 cnm-u-xea0385 cnm-u-x76ed9a cnm-u-x872b66 cnm-u-mb-4 cnm-u-text-center">
                                <svg id="cnm-explore-svg" viewBox="0 0 600 180" aria-label="Rotational axis and two symmetrical point masses on a rod" class="cnm-u-w-full cnm-u-xdc271c cnm-u-xb0d8f7 cnm-u-block cnm-u-xce8ec9">
                                    <line x1="50" y1="90" x2="550" y2="90" stroke="#334155" stroke-width="4" stroke-linecap="round" />
                                    <line x1="300" y1="15" x2="300" y2="165" stroke="#F2B84B" stroke-width="2.5" stroke-dasharray="6,4" />
                                    <text x="300" y="12" fill="#F2B84B" font-size="11" font-weight="700" text-anchor="middle">Axis Ω (x = 0)</text>
                                    
                                    <circle id="cnm-svg-m1" cx="<?php echo 300 - ($currentR * 120); ?>" cy="90" r="16" fill="#38BDF8" stroke="#0284C7" stroke-width="3" />
                                    <text id="cnm-svg-m1-text" x="<?php echo 300 - ($currentR * 120); ?>" y="125" fill="#38BDF8" font-size="12" font-weight="600" text-anchor="middle">m₁ = 1.00 kg</text>
                                    
                                    <circle id="cnm-svg-m2" cx="<?php echo 300 + ($currentR * 120); ?>" cy="90" r="16" fill="#38BDF8" stroke="#0284C7" stroke-width="3" />
                                    <text id="cnm-svg-m2-text" x="<?php echo 300 + ($currentR * 120); ?>" y="125" fill="#38BDF8" font-size="12" font-weight="600" text-anchor="middle">m₂ = 1.00 kg</text>

                                    <line id="cnm-svg-dist-line" x1="<?php echo 300 - ($currentR * 120); ?>" y1="50" x2="<?php echo 300 + ($currentR * 120); ?>" y2="50" stroke="#94A3B8" stroke-width="1.5" stroke-dasharray="2,2" />
                                    <text id="cnm-svg-dist-text" x="300" y="44" fill="#F4F7FC" font-size="12" font-weight="700" text-anchor="middle">r = <?php echo number_format($currentR, 2); ?> m (each side)</text>
                                </svg>
                            </div>

                            <div class="cnm-u-x1d1c39 cnm-u-xea0385 cnm-u-x76ed9a cnm-u-x872b66 cnm-u-mb-4">
                                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-x2d98ad cnm-u-flex-wrap cnm-u-gap-2">
                                    <label for="cnm-explore-r-slider" class="cnm-u-font-semi cnm-u-x2f0799 cnm-u-x309466">
                                        Adjust Distance <span class="cnm-u-x984182">r</span> from rotation axis:
                                    </label>
                                    <div class="cnm-u-flex cnm-u-items-center cnm-u-x63af93 cnm-u-flex-wrap">
                                        <button type="button" id="cnm-btn-step-dec" class="btn sm cnm-u-x4d580a cnm-u-font-bold cnm-u-minh-44 cnm-u-x121dd7" <?php echo $isPredictionLocked ? '' : 'disabled'; ?> title="Decrease distance by 0.05m">-</button>
                                        <button type="button" id="cnm-btn-step-inc" class="btn sm cnm-u-x4d580a cnm-u-font-bold cnm-u-minh-44 cnm-u-x121dd7" <?php echo $isPredictionLocked ? '' : 'disabled'; ?> title="Increase distance by 0.05m">+</button>
                                        <button type="button" id="cnm-btn-preset-half" class="btn sm cnm-u-x7a4594 cnm-u-x966836 cnm-u-minh-44 cnm-u-x121dd7" <?php echo $isPredictionLocked ? '' : 'disabled'; ?>>0.50 m</button>
                                        <button type="button" id="cnm-btn-preset-one" class="btn sm cnm-u-x7a4594 cnm-u-x966836 cnm-u-minh-44 cnm-u-x121dd7" <?php echo $isPredictionLocked ? '' : 'disabled'; ?>>1.00 m</button>
                                    </div>
                                </div>

                                <div class="cnm-u-flex cnm-u-items-center cnm-u-x1e4e71 cnm-u-x390758">
                                    <input type="range" id="cnm-explore-r-slider" min="0.20" max="2.00" step="0.05" value="<?php echo number_format($currentR, 2); ?>" <?php echo $isPredictionLocked ? '' : 'disabled'; ?> aria-label="Distance r in meters" class="cnm-u-xee3d55 cnm-u-minh-44 cnm-u-x7d9069 cnm-u-x8410c9" />
                                    <span id="cnm-readout-r" class="cnm-u-xa93517 cnm-u-xb87efa cnm-u-font-bold cnm-u-x984182 cnm-u-xa8b64b cnm-u-text-right">
                                        <?php echo number_format($currentR, 2); ?> m
                                    </span>
                                </div>

                                <div class="cnm-u-grid cnm-u-xa393f4 cnm-u-gap-3 cnm-u-xe850a7 cnm-u-x19ab41 cnm-u-xb08f71 cnm-u-x74a173">
                                    <div>
                                        <div class="mini cnm-u-x648508">Formula</div>
                                        <div class="cnm-u-xa93517 cnm-u-x2f0799 cnm-u-x309466 cnm-u-xaeb83f">
                                            I = &Sigma; mᵢ · rᵢ&sup2;
                                        </div>
                                    </div>
                                    <div>
                                        <div class="mini cnm-u-x648508">Calculation</div>
                                        <div id="cnm-readout-calc" data-withheld="<?php echo $isOutcomeWithheld ? '1' : '0'; ?>" class="cnm-u-xa93517 cnm-u-x2f0799 cnm-u-x309466 cnm-u-xaeb83f">
                                            <?php if ($isOutcomeWithheld): ?>
                                                Lock in prediction to reveal
                                            <?php else: ?>
                                                2 &times; 1.00 &times; (<?php echo number_format($currentR, 2); ?>)&sup2;
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div>
                                        <div class="mini cnm-u-xce94de">Total Moment of Inertia (I)</div>
                                        <div id="cnm-readout-i" data-withheld="<?php echo $isOutcomeWithheld ? '1' : '0'; ?>" class="cnm-u-xa93517 cnm-u-xce94de cnm-u-x364996 cnm-u-font-bold cnm-u-xaeb83f">
                                            <?php if ($isOutcomeWithheld || $currentI === null): ?>
                                                Lock in prediction to reveal
                                            <?php else: ?>
                                                <?php echo number_format($currentI, 4); ?> kg·m²
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <button type="button" id="cnm-btn-goto-explain" class="btn primary cnm-u-minh-44 cnm-u-x121dd7 cnm-u-x3c4a19 cnm-u-font-semi" <?php echo $isPredictionLocked ? '' : 'disabled'; ?>>
                                Proceed to Explanation &amp; Reflection &rarr;
                            </button>
                        </div>

                        <!-- Step 3: Explain & Reflect -->
                        <div class="card" id="cnm-card-explain" <?php echo $isExplainUnlocked ? '' : 'inert aria-disabled="true"'; ?> style="background: var(--cnm-lp-inset-bg, #070E1B); border: 1px solid var(--line); margin-bottom: 18px; padding: 18px; <?php echo $isExplainUnlocked ? '' : 'opacity: 0.5; pointer-events: none;'; ?>">
                            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-3 cnm-u-flex-wrap cnm-u-gap-2">
                                <div class="cnm-u-font-bold cnm-u-x2f0799 cnm-u-xf11276 cnm-u-flex cnm-u-items-center cnm-u-gap-2">
                                    <span class="cnm-u-x24b0e2 cnm-u-x1b1142 cnm-u-xca63c2 cnm-u-xde3f80 cnm-u-x30e897 cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-u-x7a4594">3</span>
                                    Step 3: Explain &amp; Self-Reflect
                                </div>
                                <span id="cnm-explain-status-indicator" class="tag <?php echo $isReflectionDone ? 'gold' : ''; ?> cnm-u-xe9e0e4">
                                    <?php echo $isReflectionDone ? 'Completed' : ($isKeyPointsRevealed ? 'Comparison pending' : ($isExplainUnlocked ? 'Drafting' : 'Locked')); ?>
                                </span>
                            </div>

                            <div class="cnm-u-mb-4">
                                <label for="cnm-student-explain-text" class="cnm-u-block cnm-u-font-semi cnm-u-x2f0799 cnm-u-x309466 cnm-u-x4feedf">
                                    Explain in your own words why doubling the distance changed the moment of inertia this way:
                                </label>
                                <?php if (!$isParentReadOnly): ?>
                                <div class="cnm-starter-chips-row" id="cnmPeeStarterChips" role="group" aria-label="Explanation starter prompts">
                                    <button type="button" class="cnm-starter-chip" data-pee-starter="If the key variable increases, the outcome will...">If the key variable increases, the outcome will...</button>
                                    <button type="button" class="cnm-starter-chip" data-pee-starter="This quantity stays conserved because...">This quantity stays conserved because...</button>
                                    <button type="button" class="cnm-starter-chip" data-pee-starter="At the limit, the behavior reverses because...">At the limit, the behavior reverses because...</button>
                                </div>
                                <?php endif; ?>
                                <textarea id="cnm-student-explain-text" rows="4" <?php echo $isExplainUnlocked ? '' : 'disabled'; ?> placeholder="When distance doubled, each mass contributed..." class="cnm-u-w-full cnm-u-x9da40e cnm-u-x1d1c39 cnm-u-xea0385 cnm-u-x76ed9a cnm-u-x96bfe9 cnm-u-x2f0799 cnm-u-x309466 cnm-u-xc09af2 cnm-u-x58ccd1"><?php echo esc_textarea($expState['student_explanation'] ?? ''); ?></textarea>
                                <div id="cnm-explain-unsaved-draft-indicator" role="status" aria-live="polite" class="cnm-u-hidden cnm-u-x082f6e cnm-u-x5d9a1b cnm-u-xb08f71 cnm-u-x628601 cnm-u-x17cb32 cnm-u-xce94de cnm-u-x7a4594 cnm-u-font-semi cnm-u-x0c84f6">
                                    Unsaved newer draft shown in editor (saved explanation on server is preserved separately until you update).
                                </div>
                                <div class="cnm-u-mt-2 cnm-u-flex cnm-u-xa6798b cnm-u-items-center cnm-u-flex-wrap">
                                    <button type="button" id="cnm-btn-submit-explain" class="btn primary cnm-u-minh-44 cnm-u-x121dd7 cnm-u-x3c4a19 cnm-u-xeefff2" <?php echo $isExplainUnlocked ? '' : 'disabled'; ?>>
                                        <?php echo $hasExplanation ? 'Update Explanation &amp; Reveal Key Points' : 'Save Explanation &amp; Reveal Key Points &rarr;'; ?>
                                    </button>
                                </div>
                            </div>

                            <div id="cnm-authored-key-points-box" <?php echo $isKeyPointsRevealed ? '' : 'inert aria-hidden="true"'; ?> style="display: <?php echo $isKeyPointsRevealed ? 'block' : 'none'; ?>; background: var(--cnm-lp-card-bg, #111A2B); border: 1px solid var(--cnm-lp-border, #2B3B52); border-radius: 8px; padding: 16px; margin-bottom: 16px;">
                                <div class="eyebrow cnm-u-xce94de cnm-u-x2d71c3 cnm-u-xe9e0e4">Authored Physical Key Points</div>
                                <div id="cnm-key-points-list" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-3 cnm-u-mb-4">
                                    <?php if ($isKeyPointsRevealed): ?>
                                        <?php foreach (($expSpec['authored_key_points'] ?? []) as $kp): ?>
                                            <div class="cnm-key-point-item cnm-u-x19ab41 cnm-u-x74a173 cnm-u-xb08f71 cnm-u-xe850a7">
                                                <div class="cnm-u-font-semi cnm-u-x984182 cnm-u-x309466 cnm-u-mb-1">
                                                    <?php echo esc_html($kp['title']); ?>
                                                </div>
                                                <div class="cnm-u-xeefff2 cnm-u-x614935 cnm-u-xc09af2">
                                                    <?php echo esc_html($kp['detail']); ?>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>

                                <div class="cnm-u-xe82e48 cnm-u-xcd6488">
                                    <div class="cnm-u-font-semi cnm-u-x2f0799 cnm-u-x309466 cnm-u-x2d98ad">
                                        How closely did your explanation match these physical key points?
                                    </div>
                                    <div id="cnm-comparison-choices-list" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-2 cnm-u-x390758">
                                        <?php if ($isKeyPointsRevealed): ?>
                                            <?php foreach (($expSpec['comparison_choices'] ?? []) as $cOpt): 
                                                $cId = $cOpt['id'];
                                                $isCSel = ($expState['comparison_choice'] ?? '') === $cId;
                                            ?>
                                                <label class="answer <?php echo $isCSel ? 'selected' : ''; ?>" style="display: flex; align-items: center; gap: 10px; min-height: 44px; padding: 8px 12px; border: 1px solid <?php echo $isCSel ? '#F2B84B' : '#2B3B52'; ?>; border-radius: 6px; background: <?php echo $isCSel ? 'rgba(242,184,75,0.08)' : '#070E1B'; ?>; cursor: pointer;">
                                                    <input type="radio" name="cnm_reflection_comparison" value="<?php echo esc_attr($cId); ?>" <?php echo $isCSel ? 'checked' : ''; ?> class="cnm-u-xdc08ca cnm-u-x8410c9">
                                                    <span class="cnm-u-x2f0799 cnm-u-xeefff2"><?php echo esc_html($cOpt['label']); ?></span>
                                                </label>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>

                                    <div class="cnm-u-flex cnm-u-items-center cnm-u-xa6798b cnm-u-flex-wrap">
                                        <button type="button" id="cnm-btn-save-reflection" class="btn primary cnm-u-minh-44 cnm-u-x121dd7 cnm-u-x3c4a19 cnm-u-xeefff2" <?php echo $isKeyPointsRevealed ? '' : 'disabled'; ?>>
                                            Save Reflection
                                        </button>
                                        <button type="button" id="cnm-btn-skip-reflection" class="btn sm cnm-u-minh-44 cnm-u-x121dd7 cnm-u-x237f7c cnm-u-xad2a2a cnm-u-x6572da cnm-u-xea0385 cnm-u-x648508" <?php echo $isKeyPointsRevealed ? '' : 'disabled'; ?>>
                                            Skip reflection for now
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div id="cnm-explore-return-box" class="cnm-u-xb26aec cnm-u-xcd6488 cnm-u-x5d21f6">
                                <button type="button" id="cnm-btn-explore-return-playback" class="btn cnm-u-minh-44 cnm-u-x121dd7 cnm-u-x3c4a19 cnm-u-x309466 cnm-u-x8baa02 cnm-u-x8dbb53 cnm-u-x2f0799 cnm-u-x8410c9 cnm-u-iflex cnm-u-items-center cnm-u-gap-2">
                                    <span>▶</span> Return to Lesson Playback (playback paused) &rarr;
                                </button>
                            </div>
                        </div>
                </div>
                <?php endif; ?>

                <div class="cnm-tab-pane cnm-u-hidden" id="pane-checkpoint" role="tabpanel" aria-labelledby="tab-checkpoint">
                    <?php if (!$chk): ?>
                        <div class="cnm-u-text-center cnm-u-x91b301">
                            <h3>No Checkpoint Available</h3>
                            <p class="mini">This lesson does not currently have an assigned checkpoint diagnostic.</p>
                        </div>
                    <?php else: ?>
                        <!-- Checkpoint Header -->
                        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-x9d2155 cnm-u-x3ac866 cnm-u-xeb7e85 cnm-u-flex-wrap cnm-u-xa6798b">
                            <div>
                                <h3 id="cnm-checkpoint-title" class="cnm-u-m-0"><?php echo esc_html($chk['title']); ?></h3>
                                <p class="mini cnm-u-x6c63b4"><?php echo $isReinforce ? 'Independent practice &middot; attempt first, then hint, then worked solution' : ((($chk['scope'] ?? 'lesson') === 'chapter') ? 'Chapter Understanding Check &middot; Conceptual &amp; Formula Mastery' : 'Topic Diagnostic &amp; Conceptual Validation Checkpoint'); ?></p>
                                <?php if ($firstAttemptSum && !empty($firstAttemptSum['attempted'])): ?>
                                    <div id="cnm-first-attempt-record-banner" class="mini cnm-u-x082f6e cnm-u-xce94de cnm-u-font-semi">
                                        First-attempt check: <?php echo (int) $firstAttemptSum['correct_count']; ?> of <?php echo (int) $firstAttemptSum['total_questions']; ?> correct · Practice after feedback is recorded separately<?php if (!empty($firstAttemptSum['practice_attempts_count'])): ?> (<?php echo (int) $firstAttemptSum['practice_attempts_count']; ?> practice retry)<?php endif; ?>.
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap">
                                <span class="tag">Passing: <?php echo esc_html($chk['passing_percentage']); ?>%</span>
                                <span class="tag">Questions: <?php echo esc_html($chk['total_questions']); ?></span>
                                <span id="cnm-checkpoint-status-badge" class="tag <?php echo $isChkCompleted ? 'gold' : ''; ?>">
                                    <?php echo $isChkCompleted ? 'Completed' : (!empty($savedAnswers) ? 'Resumed' : 'Ready'); ?>
                                </span>
                            </div>
                        </div>
                        <?php if ($isReinforce && !$isParentReadOnly):
                            $paceTargetSec = (strtoupper((string) ($dto->targetExam ?? "JEE")) === "NEET") ? 48 : 90;
                            $paceExamTag   = ($paceTargetSec === 48) ? "NEET" : "JEE";
                        ?>
                            <div class="cnm-pace-pacer-bar" id="cnmPracticePacePacer" data-target-sec="<?php echo (int) $paceTargetSec; ?>" role="region" aria-label="Optional exam-pace pacer">
                                <div class="cnm-u-flex cnm-u-items-center cnm-u-xa6798b cnm-u-flex-wrap">
                                    <span id="cnmPracticePaceReadout">Pace: <strong id="cnmPracticeElapsedSec">0s</strong> &middot; Target &le; <?php echo (int) $paceTargetSec; ?>s/Q (<?php echo esc_html($paceExamTag); ?>)</span>
                                    <span class="tag gold" id="cnmPracticeComboBadge">🔥 Independent Combo: <span id="cnmPracticeComboCount">0</span></span>
                                </div>
                                <button type="button" class="btn cnm-u-minh-44 cnm-u-x93c6e1" id="cnmToggleCalmPaceBtn" aria-pressed="false">Calm Untimed Mode</button>
                            </div>
                        <?php endif; ?>

                        <div id="cnm-checkpoint-error-box" role="alert" class="cnm-u-hidden cnm-u-x155aa5 cnm-u-x52457a cnm-u-xdafa35 cnm-u-xb08f71 cnm-u-x8ebf6e cnm-u-xeefff2 cnm-u-mb-4"></div>
                        <div id="cnm-checkpoint-success-box" role="status" aria-live="polite" class="cnm-u-hidden cnm-u-x83b80b cnm-u-x53abad cnm-u-x254d0c cnm-u-xb08f71 cnm-u-x8ebf6e cnm-u-xeefff2 cnm-u-mb-4"></div>

                        <!-- Results Panel (Visible if completed or after submit) -->
                        <div id="cnm-checkpoint-results-panel" style="<?php echo $isChkCompleted ? 'display: block;' : 'display: none;'; ?> margin-bottom: 24px;">
                            <div class="card cnm-u-x19ab41 cnm-u-xbc7412 cnm-u-mb-5">
                                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-u-x1e4e71">
                                    <div>
                                        <small>Earned Score</small>
                                        <div class="metric cnm-u-xeb1458">
                                            <span id="cnm-result-score-percent"><?php echo esc_html($chkAttempt['score_percentage'] ?? 0); ?></span>%
                                            <span class="cnm-u-xdf6710 cnm-u-x3b2ea3">(<span id="cnm-result-correct-count"><?php echo esc_html($chkAttempt['correct_count'] ?? 0); ?></span> / <span id="cnm-result-total-count"><?php echo esc_html($chkAttempt['total_questions'] ?? 0); ?></span> correct)</span>
                                        </div>
                                    </div>
                                    <div class="cnm-u-flex cnm-u-items-center cnm-u-xa6798b cnm-u-flex-wrap">
                                        <?php 
                                        $passed = !empty($chkAttempt) && ((float)($chkAttempt['score_percentage'] ?? 0) >= (float)($chk['passing_percentage'] ?? 80));
                                        $completedAttemptId = !empty($isChkCompleted) ? (int) ($chkAttempt['id'] ?? 0) : 0;
                                        $mockAutopsyAttemptUrl = $completedAttemptId > 0
                                            ? add_query_arg('attempt_id', $completedAttemptId, site_url('/dashboard/refocus/mock-autopsy'))
                                            : site_url('/dashboard/refocus/mock-autopsy');
                                        ?>
                                        <span id="cnm-result-outcome-badge" class="tag <?php echo $passed ? 'gold' : ''; ?> cnm-u-xeefff2 cnm-u-xc53472 cnm-u-font-bold">
                                            <?php echo $passed ? '✓ PASSED' : '✕ NEEDS REVIEW'; ?>
                                        </span>
                                        <button type="button" id="cnm-btn-practice-again-checkpoint" class="btn sm cnm-u-minh-44 cnm-u-x121dd7 cnm-u-x4d580a">
                                            ↻ Practice again (recorded separately)
                                        </button>
                                        <a id="cnm-checkpoint-mock-autopsy-link"
                                           class="btn sm"
                                           href="<?php echo esc_url($mockAutopsyAttemptUrl); ?>"
                                           data-base-url="<?php echo esc_url(site_url('/dashboard/refocus/mock-autopsy')); ?>"
                                           style="<?php echo $completedAttemptId > 0 ? 'display: inline-flex;' : 'display: none;'; ?> min-height: 44px; min-width: 44px; align-items: center; gap: 6px; font-size: 12px; font-weight: 700; padding: 8px 14px; background: rgba(242, 184, 75, 0.14); border: 1px solid rgba(242, 184, 75, 0.45); color: var(--gold, #F2B84B); text-decoration: none; border-radius: 6px;">
                                            Analyse in Mock Autopsy &rarr;
                                        </a>
                                    </div>
                                </div>
                            </div>

                            <?php if (!$isParentReadOnly): ?>
                                <div id="cnmConceptCheckDecompressionHost" data-reset-url="<?php echo esc_url(site_url("/dashboard/rewire/reset")); ?>"></div>
                            <?php endif; ?>

                            <?php if (!$isReinforce): ?>
                                <!-- Independent Checkpoint Mastery Micro-Celebration -->
                                <div id="cnm-checkpoint-mastery-celebration"
                                     class="cnm-rcx-mastery-celebration"
                                     role="status"
                                     aria-live="polite"
                                     style="<?php echo $passed ? 'display: flex;' : 'display: none;'; ?>">
                                    <span class="cnm-u-xef5b6f cnm-u-x9f2af7 cnm-u-x30e897 cnm-u-xd108e1 cnm-u-x6ad4db cnm-u-x254d0c cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-u-x35868d cnm-u-x6b1af0 cnm-u-xc2bafe">✦</span>
                                    <div class="cnm-u-x2cd52a cnm-u-xee3d55">
                                        <strong id="cnm-checkpoint-celebration-heading" class="cnm-u-block cnm-u-x22baad cnm-u-x2f0799">
                                            Concept Checkpoint Mastered — Ready to Lock It In!
                                        </strong>
                                        <span id="cnm-checkpoint-celebration-sub" class="mini cnm-u-x614935 cnm-u-xad2a2a">
                                            Convert fresh conceptual clarity into exam-speed problem solving while neural recall is hot.
                                        </span>
                                    </div>
                                </div>

                                <?php if ($hasLinkedPractice && !$isParentReadOnly): ?>
                                    <section class="cnm-relay-card" id="cnmReconnectMomentumRelay" aria-label="RECONNECT to REINFORCE Momentum Relay">
                                        <div class="cnm-relay-card__copy">
                                            <span class="cnm-relay-card__eyebrow">CLOSED-LOOP MOMENTUM RELAY</span>
                                            <h3 class="cnm-relay-card__title">Momentum Relay: Lock In With Guided Practice &rarr;</h3>
                                        </div>
                                        <a href="<?php echo esc_url($attemptHandoffHref); ?>" class="btn primary cnm-u-minh-44 cnm-u-iflex cnm-u-items-center cnm-u-x93c6e1">Start Guided Practice &rarr;</a>
                                    </section>
                                <?php endif; ?>

                                <!-- Closed-Loop "⚡ Lock It In: Drill in REINFORCE" Handoff Card -->
                                <div id="cnm-checkpoint-lock-it-in-card" class="cnm-rcx-lock-in-card">
                                    <div class="eyebrow cnm-u-xe9e0e4 cnm-u-xce94de cnm-u-x4342a5 cnm-u-x4f3e8b cnm-u-x6b1af0 cnm-u-mb-1">
                                        ⚡ LOCK IT IN: DRILL IN REINFORCE
                                    </div>
                                    <?php if ($hasLinkedPractice): ?>
                                        <strong class="cnm-u-block cnm-u-x1efdc0 cnm-u-x2f0799 cnm-u-x4feedf">
                                            <?php echo esc_html((string) ($lesson['linked_practice_lesson']['title'] ?? 'Canonical REINFORCE Problem Set')); ?>
                                        </strong>
                                        <p class="mini cnm-u-xf31d78 cnm-u-x614935 cnm-u-xad2a2a cnm-u-xc09af2">
                                            Bridge RECONNECT theory directly into independent problem-solving. Worked solutions remain separated so your first-attempt accuracy stays truthful.
                                        </p>
                                        <div class="cnm-u-flex cnm-u-xa6798b cnm-u-flex-wrap">
                                            <a href="<?php echo esc_url($attemptHandoffHref); ?>" id="cnm-btn-checkpoint-lock-in-attempt" class="btn primary cnm-u-minh-44 cnm-u-x3c4a19 cnm-u-xc922f7 cnm-u-x6b1af0 cnm-u-x309466 cnm-u-iflex cnm-u-items-center cnm-u-x63af93">
                                                ⚡ Lock It In: Drill in REINFORCE &rarr;
                                            </a>
                                            <a href="<?php echo esc_url($solutionHandoffHref); ?>" id="cnm-btn-checkpoint-lock-in-solution" class="btn cnm-u-minh-44 cnm-u-x237f7c cnm-u-xc922f7 cnm-u-font-semi cnm-u-xeefff2 cnm-u-iflex cnm-u-items-center cnm-u-x63af93">
                                                View worked solution &rarr;
                                            </a>
                                        </div>
                                    <?php else: ?>
                                        <strong class="cnm-u-block cnm-u-xf11276 cnm-u-x2f0799 cnm-u-x4feedf">
                                            Keep the closed loop rolling in REINFORCE Speed-Lab
                                        </strong>
                                        <p class="mini cnm-u-xf31d78 cnm-u-x614935 cnm-u-xad2a2a cnm-u-xc09af2">
                                            A direct problem set for this specific lecture is not published yet — open REINFORCE Practice Workspace or continue to your next chapter concept.
                                        </p>
                                        <div class="cnm-u-flex cnm-u-xa6798b cnm-u-flex-wrap">
                                            <a href="<?php echo esc_url(site_url('/dashboard/reinforce')); ?>" class="btn primary cnm-u-minh-44 cnm-u-x3c4a19 cnm-u-xc922f7 cnm-u-x6b1af0 cnm-u-x309466 cnm-u-iflex cnm-u-items-center cnm-u-x63af93">
                                                ⚡ Open REINFORCE Workspace &rarr;
                                            </a>
                                            <a href="<?php echo esc_url($nextActionHref); ?>" class="btn cnm-u-minh-44 cnm-u-x237f7c cnm-u-xc922f7 cnm-u-font-semi cnm-u-xeefff2 cnm-u-iflex cnm-u-items-center cnm-u-x63af93">
                                                <?php echo esc_html($nextAction['label'] ?? 'Next concept →'); ?>
                                            </a>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>

                            <!-- REINFORCE evidence summary: independent / assisted / solution-viewed are reported separately -->
                            <?php if ($isReinforce): ?>
                                <div id="cnm-practice-summary" class="card cnm-u-x19ab41 cnm-u-xbc7412 cnm-u-mb-5 cnm-u-hidden" role="status" aria-live="polite"></div>
                                <div id="cnm-practice-capture-status" class="mini cnm-u-x390758 cnm-u-hidden" role="status" aria-live="polite">
                                    <span id="cnm-practice-capture-text"></span>
                                    <button type="button" id="cnm-practice-capture-retry" class="btn sm cnm-u-hidden cnm-u-xc937f3">Retry saving mistakes to Revision</button>
                                </div>
                            <?php endif; ?>

                            <!-- Detailed Review Breakdown -->
                            <div id="cnm-checkpoint-results-list" class="cnm-u-flex cnm-u-flex-col cnm-u-x1e4e71">
                                <?php if (!empty($detailedResults)): ?>
                                    <?php foreach ($detailedResults as $qResult): 
                                        $qId = (int) $qResult['question_id'];
                                        $isQCorrect = !empty($qResult['is_correct']);
                                        $userAns = $qResult['student_answer'] ?? $qResult['user_choice'] ?? '—';
                                        $correctAns = $qResult['correct_answer'] ?? $qResult['correct_choice'] ?? '';
                                    ?>
                                        <div class="card" id="checkpoint-q-<?php echo esc_attr($qId); ?>" data-question-id="<?php echo esc_attr($qId); ?>" style="background: var(--cnm-lp-card-bg, #111A2B); border-left: 3px solid <?php echo $isQCorrect ? 'var(--green)' : 'var(--gold)'; ?>;">
                                            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-u-mb-2">
                                                <strong>Question #<?php echo esc_html($qResult['order_index'] ?? $qId); ?></strong>
                                                <span class="tag <?php echo $isQCorrect ? '' : 'gold'; ?>"><?php echo $isQCorrect ? 'Correct' : 'Incorrect'; ?></span>
                                            </div>
                                            <div class="cnm-u-xeefff2 cnm-u-mb-2"><?php echo esc_html($qResult['question_text'] ?? $qResult['prompt'] ?? ''); ?></div>
                                            <div class="mini">
                                                Your answer: <strong class="cnm-u-x3e06b3"><?php echo esc_html($userAns); ?></strong> · 
                                                Correct: <strong class="cnm-u-x3c372a"><?php echo esc_html($correctAns); ?></strong>
                                            </div>
                                            <?php if (!empty($qResult['explanation'])): ?>
                                                <div class="feedback cnm-u-x54d32d cnm-u-x7a4594">
                                                    <?php echo esc_html($qResult['explanation']); ?>
                                                </div>
                                            <?php endif; ?>
                                            <?php
                                            $expTs = !empty($qResult['explanation_timestamp_seconds']) ? (int) $qResult['explanation_timestamp_seconds'] : (!empty($qResult['video_timestamp_seconds']) ? (int) $qResult['video_timestamp_seconds'] : null);
                                            if ($expTs === null && !empty($qResult['explanation'])) {
                                                if (preg_match('/(?:\[|\bat\s+|\(@\s*|\()(\d{1,2}):(\d{2})(?:\]|\))?/i', $qResult['explanation'], $tm)) {
                                                    $expTs = ((int) $tm[1]) * 60 + ((int) $tm[2]);
                                                }
                                            }
                                            if ($expTs !== null && $expTs >= 0): 
                                                $m = floor($expTs / 60);
                                                $s = $expTs % 60;
                                                $timeStr = sprintf('%02d:%02d', $m, $s);
                                            ?>
                                                <div class="cnm-u-mt-2">
                                                    <button type="button" class="btn sm cnm-btn-return-explanation cnm-u-minh-44 cnm-u-x121dd7 cnm-u-x7a4594 cnm-u-x4d580a cnm-u-x410e58 cnm-u-x5c6fd2 cnm-u-xc5021f cnm-u-x8410c9 cnm-u-iflex cnm-u-items-center cnm-u-x63af93" data-timestamp="<?php echo esc_attr($expTs); ?>">
                                                        <span>▶</span> Return to explanation (<?php echo esc_html($timeStr); ?>) &rarr;
                                                    </button>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (!$isQCorrect): ?>
                                                <div class="cnm-u-mt-3">
                                                    <button type="button" class="btn sm cnm-btn-add-revision cnm-u-minh-44 cnm-u-x121dd7 cnm-u-x7a4594 cnm-u-x4d580a cnm-u-x151b67 cnm-u-x8d6686 cnm-u-x3c372a" data-question-id="<?php echo esc_attr($qId); ?>" data-attempt-id="<?php echo esc_attr($chkAttempt['id'] ?? 0); ?>" data-checkpoint-id="<?php echo esc_attr($chk['id'] ?? 0); ?>">
                                                        Add to Revision Queue →
                                                    </button>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Interactive Form (Visible if not completed) -->
                        <div id="cnm-checkpoint-interactive-panel" style="<?php echo $isChkCompleted ? 'display: none;' : 'display: block;'; ?>">
                            <form id="cnm-checkpoint-quiz-form">
                                <input type="hidden" id="cnm-chk-quiz-checkpoint-id" value="<?php echo esc_attr($chk['id'] ?? $chk['checkpoint_id']); ?>">
                                <input type="hidden" id="cnm-chk-quiz-attempt-number" value="<?php echo esc_attr($chkAttempt['attempt_number'] ?? 1); ?>">
                                <input type="hidden" id="cnm-chk-completed-action-id" value="<?php echo esc_attr($isChkCompleted ? ($chkAttempt['action_id'] ?? '') : ''); ?>">

                                <div id="cnm-quiz-questions-list" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-5 cnm-u-mb-6">
                                    <?php foreach ($chk['questions'] as $qIdx => $q): 
                                        $qId = (int) $q['id'];
                                        $selectedChoice = $savedAnswers[$qId] ?? null;
                                    ?>
                                        <div class="cnm-quiz-question-box" id="checkpoint-active-q-<?php echo esc_attr($qId); ?>" data-question-id="<?php echo esc_attr($qId); ?>">
                                            <div class="cnm-u-font-semi cnm-u-x2d98ad cnm-u-x3e06b3">
                                                <?php echo esc_html($qIdx + 1); ?>. <span data-no-i18n="1"><?php echo esc_html($q['question_text'] ?? $q['prompt'] ?? ''); ?></span>
                                            </div>
                                            <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-2">
                                                <?php foreach ($q['choices'] as $ch): 
                                                    $isSel = ($selectedChoice === $ch['id']);
                                                ?>
                                                    <label class="answer <?php echo $isSel ? 'selected' : ''; ?> cnm-u-flex cnm-u-items-center cnm-u-xa6798b cnm-u-minh-44 cnm-u-x8ebf6e cnm-u-x8410c9">
                                                        <input type="radio" name="checkpoint_q_<?php echo esc_attr($qId); ?>" value="<?php echo esc_attr($ch['id']); ?>" <?php echo $isSel ? 'checked' : ''; ?> class="cnm-quiz-choice-input cnm-u-xb4d802 cnm-u-x8410c9">
                                                        <strong class="cnm-u-x3c372a"><?php echo esc_html($ch['id']); ?>.</strong>
                                                        <span data-no-i18n="1"><?php echo esc_html($ch['text']); ?></span>
                                                    </label>
                                                <?php endforeach; ?>
                                            </div>
                                            <?php if ($isReinforce):
                                                $eng = $practiceEngagement[$qId] ?? [];
                                                $rv = $practiceRevealed[$qId] ?? [];
                                                $hintSeen = !empty($eng['hint_viewed']);
                                                $solSeen  = !empty($eng['solution_viewed']);
                                                $hasHint  = !empty($q['has_hint']);
                                            ?>
                                                <div class="cnm-practice-controls cnm-u-mt-3 cnm-u-x885f72 cnm-u-x40ce1a" data-question-id="<?php echo esc_attr($qId); ?>" data-locked="<?php echo !empty($eng['answer_locked']) ? '1' : '0'; ?>" data-hint-seen="<?php echo $hintSeen ? '1' : '0'; ?>" data-solution-seen="<?php echo $solSeen ? '1' : '0'; ?>">
                                                    <div class="cnm-practice-status mini cnm-u-mb-2" role="status" aria-live="polite"></div>
                                                    <div class="cnm-u-flex cnm-u-gap-2 cnm-u-flex-wrap">
                                                        <?php if ($hasHint): ?>
                                                            <button type="button" class="btn sm cnm-practice-reveal cnm-u-minh-44 cnm-u-x121dd7" data-kind="hint">Show hint</button>
                                                        <?php endif; ?>
                                                        <button type="button" class="btn sm cnm-practice-reveal cnm-u-minh-44 cnm-u-x121dd7" data-kind="solution">Show worked solution</button>
                                                    </div>
                                                    <div class="cnm-practice-gate mini cnm-u-hidden cnm-u-mt-2 cnm-u-x4b9ce8">
                                                        <span>Try this one yourself first &mdash; pick your answer and hints unlock. If you reveal now it is recorded as assisted.</span>
                                                        <button type="button" class="btn sm cnm-practice-skip cnm-u-x09f9b3 cnm-u-minh-44">Reveal anyway (assisted)</button>
                                                    </div>
                                                    <div class="cnm-practice-error mini cnm-u-hidden cnm-u-mt-2 cnm-u-xdafa35">
                                                        <span class="cnm-practice-error-text"></span>
                                                        <button type="button" class="btn sm cnm-practice-retry cnm-u-x09f9b3 cnm-u-minh-44">Retry</button>
                                                    </div>
                                                    <div class="feedback cnm-practice-hint" style="margin-top: 10px; font-size: 12px; <?php echo $hintSeen ? '' : 'display: none;'; ?>"><strong>Hint (assisted):</strong> <span class="cnm-practice-hint-text" data-no-i18n="1"><?php echo esc_html($rv['hint'] ?? ''); ?></span></div>
                                                    <div class="feedback cnm-practice-solution" style="margin-top: 10px; font-size: 12px; <?php echo $solSeen ? '' : 'display: none;'; ?>"><strong>Worked solution (viewed &mdash; not counted as independent):</strong> <span class="cnm-practice-solution-text" data-no-i18n="1"><?php echo esc_html($rv['solution'] ?? ''); ?></span></div>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>

                                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-xda0a5f cnm-u-x36493d cnm-u-flex-wrap cnm-u-gap-3">
                                    <div id="cnm-checkpoint-save-status" class="mini">
                                        <?php echo !empty($savedAnswers) ? 'Answers restored from previous save.' : 'Select your choices above.'; ?>
                                    </div>
                                    <div class="cnm-u-flex cnm-u-xa6798b cnm-u-flex-wrap">
                                        <button type="button" id="cnm-btn-save-checkpoint-progress" class="btn cnm-u-minh-44 cnm-u-x121dd7 cnm-u-x3c4a19">
                                            Save Progress
                                        </button>
                                        <button type="button" id="cnm-btn-retry-checkpoint-submit" class="btn cnm-u-hidden cnm-u-minh-44 cnm-u-x121dd7 cnm-u-x3c4a19 cnm-u-x3e057c cnm-u-x0d755c cnm-u-font-semi">
                                            ↻ Retry Submission
                                        </button>
                                        <button type="submit" id="cnm-btn-submit-checkpoint" class="btn primary cnm-u-minh-44 cnm-u-x121dd7 cnm-u-x3c4a19">
                                            Submit Checkpoint →
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    <?php endif; ?>

                    <?php if ($isReinforce): ?>
                        <!-- Reassessment of captured mistakes (rendered from server state; answers are checked on the server) -->
                        <div id="cnm-reassess-card" class="card cnm-u-mt-5 cnm-u-x19ab41 cnm-u-xbc7412 cnm-u-hidden">
                            <h4 class="cnm-u-x98fa46">Reassess your earlier mistakes</h4>
                            <p class="mini cnm-u-xf31d78">Each missed question comes back once for an independent attempt, after your revision. No hints are offered here.</p>
                            <div id="cnm-reassess-list" class="cnm-u-flex cnm-u-flex-col cnm-u-x1e4e71"></div>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="section-note cnm-u-mt-6">
                    Lesson coverage records exposure. Your checkpoint gives separate evidence of understanding.
                </div>
            </div>

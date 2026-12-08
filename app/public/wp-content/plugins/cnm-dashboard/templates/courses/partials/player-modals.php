<?php
/**
 * Lesson Player Partial — Modals & Contextual Drawer (Spaced Recall Popover, Add to Plan Dialog, Saved/Doubts Drawer)
 */
?>
            <?php if (!$isParentReadOnly): ?>
                <!-- 1-Click Lock into Spaced Recall Popover & Emerald Toast -->
                <div id="cnmRecallBridgePopover" class="cnm-rcx-recall-popover" role="dialog" aria-label="Lock into Spaced Recall Queue" hidden>
                    <div class="cnm-rcx-recall-popover-head">
                        <div>
                            <strong class="cnm-u-block cnm-fs-md cnm-u-text-success cnm-tracking-wider cnm-uppercase">🧠 Lock into Spaced Recall</strong>
                            <span class="cnm-fs-xs cnm-text-muted">Schedules active recall starting tomorrow (1-3-7-14-30d)</span>
                        </div>
                        <button type="button" id="cnmRecallCloseBtn" class="btn text cnm-min-h-touch cnm-min-w-touch cnm-pad-badge cnm-text-muted cnm-fs-body" aria-label="Close Spaced Recall popover">&times;</button>
                    </div>
                    <div id="cnmRecallDeepLinkPreview" class="cnm-rcx-recall-deeplink-pill" title="<?php echo esc_attr($recallBaseLessonUrl); ?>">
                        🔗 Deep link: Lesson Workspace
                    </div>
                    <input type="hidden" id="cnmRecallChapterLink" value="<?php echo esc_attr($recallBaseLessonUrl); ?>">
                    <div class="cnm-rcx-recall-field">
                        <label for="cnmRecallConceptTitle">Concept / Formula Title</label>
                        <input type="text" id="cnmRecallConceptTitle" class="cnm-rcx-recall-input" maxlength="220" value="<?php echo esc_attr($lesson['title'] ?? 'Lesson'); ?>">
                    </div>
                    <div class="cnm-rcx-recall-field">
                        <label for="cnmRecallSubject">Subject</label>
                        <input type="text" id="cnmRecallSubject" class="cnm-rcx-recall-input" maxlength="80" value="<?php echo esc_attr($recallSubjectDefault); ?>">
                    </div>
                    <div class="cnm-rcx-recall-field">
                        <label for="cnmRecallPrompt">Active Recall Prompt</label>
                        <textarea id="cnmRecallPrompt" class="cnm-rcx-recall-textarea" rows="2"><?php echo esc_textarea($recallDefaultPrompt); ?></textarea>
                    </div>
                    <div class="cnm-rcx-recall-field cnm-u-mb-1">
                        <label for="cnmRecallShortNote">Short Note / Answer Cue</label>
                        <textarea id="cnmRecallShortNote" class="cnm-rcx-recall-textarea" rows="2"><?php echo esc_textarea($recallDefaultNote); ?></textarea>
                    </div>
                    <div id="cnmRecallErrorMsg" class="cnm-rcx-recall-error" role="alert" hidden></div>
                    <div class="cnm-rcx-recall-actions">
                        <button type="button" id="cnmRecallCancelBtn" class="cnm-rcx-recall-cancel-btn">Cancel</button>
                        <button type="button" id="cnmRecallSubmitBtn" class="cnm-rcx-recall-submit-btn">🧠 Lock into Spaced Recall</button>
                    </div>
                </div>
                <div id="cnmRecallConfirmToast" class="cnm-rcx-recall-toast" role="status" aria-live="polite" hidden>
                    <span id="cnmRecallConfirmToastText">Locked into Spaced Recall Queue ✓</span>
                    <a href="<?php echo esc_url(site_url('/dashboard#revision')); ?>">Open Queue &nearr;</a>
                </div>
            <?php endif; ?>

                    <!-- Add to Plan Dialog Modal -->
                    <dialog id="cnm-dialog-add-plan" class="cnm-bg-card cnm-text-primary cnm-border cnm-radius-lg cnm-p-6 cnm-w-full cnm-shadow-md cnm-z-modal">
                        <h2 class="cnm-fs-2xl cnm-mb-2 cnm-text-gold">Add Lesson to Plan</h2>
                        <p class="mini cnm-mb-4 cnm-text-muted">Schedule a dedicated study block for &ldquo;<?php echo esc_html($lesson['title']); ?>&rdquo; into your Weekly Plan or Today.</p>
                        
                        <label for="cnm-plan-modal-date" class="cnm-u-block cnm-fs-sm cnm-text-muted cnm-mb-1">Scheduled Date</label>
                        <input type="date" id="cnm-plan-modal-date" value="<?php echo esc_attr(wp_date('Y-m-d')); ?>" min="<?php echo esc_attr(wp_date('Y-m-d')); ?>" class="cnm-u-w-full cnm-bg-inset cnm-text-primary cnm-border cnm-radius-sm cnm-p-2 cnm-mb-3 cnm-box-border">

                        <label for="cnm-plan-modal-duration" class="cnm-u-block cnm-fs-sm cnm-text-muted cnm-mb-1">Estimated Minutes</label>
                        <input type="number" id="cnm-plan-modal-duration" value="25" min="5" max="240" step="5" class="cnm-u-w-full cnm-bg-inset cnm-text-primary cnm-border cnm-radius-sm cnm-p-2 cnm-mb-3 cnm-box-border">

                        <label for="cnm-plan-modal-criterion" class="cnm-u-block cnm-fs-sm cnm-text-muted cnm-mb-1">Done means... (Explicit Completion Condition)</label>
                        <textarea id="cnm-plan-modal-criterion" rows="2" class="cnm-u-w-full cnm-bg-inset cnm-text-primary cnm-border cnm-radius-sm cnm-p-2 cnm-u-mb-4 cnm-box-border"><?php echo $isReinforce ? 'Watch the walkthrough, then attempt every practice question yourself before any hint or solution' : 'Complete concept explanation and solve Checkpoint understanding check'; ?></textarea>

                        <div id="cnm-plan-modal-error" class="cnm-u-hidden cnm-u-text-error cnm-fs-sm cnm-u-mb-3"></div>

                        <div class="cnm-u-flex cnm-u-justify-end cnm-gap-2">
                            <button type="button" id="cnm-btn-cancel-add-plan" class="btn text cnm-text-muted">Cancel</button>
                            <button type="button" id="cnm-btn-confirm-add-plan" class="btn primary">Add to Plan &rarr;</button>
                        </div>
                    </dialog>

    <!-- Saved Moments & Doubts Contextual Drawer (RECONNECT Slice 3) -->
    <div id="cnm-reconnect-drawer"
         class="cnm-reconnect-drawer"
         role="dialog"
         aria-modal="false"
         aria-label="Saved Moments and Doubts Drawer"
         aria-hidden="true"
         hidden
         inert>
        <div class="cnm-drawer-header cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-gap-2 cnm-border-b cnm-pb-3 cnm-mb-3">
            <div class="cnm-min-w-0">
                <div class="eyebrow">RECONNECT WORKSPACE</div>
                <h3 class="cnm-mt-1 cnm-text-primary cnm-fs-xl">Saved Moments &amp; Doubts</h3>
            </div>
            <button type="button" id="cnm-btn-close-reconnect-drawer" class="btn" aria-label="Close Saved Moments and Doubts drawer">&times; Close</button>
        </div>

        <!-- Unsaved Draft Close Guard (Slice 3 Section 6) -->
        <div id="cnm-drawer-unsaved-close-guard"
             role="alertdialog"
             aria-label="Unsaved private draft changes" class="cnm-u-hidden cnm-bg-inset cnm-border-gold cnm-radius-ctrl cnm-p-3 cnm-mb-3">
            <strong class="cnm-u-block cnm-text-gold cnm-mb-2 cnm-fs-body">You have unsaved changes in your private doubt draft.</strong>
            <p class="mini cnm-mb-3 cnm-text-muted cnm-fs-base">Choose how you would like to proceed before closing the drawer:</p>
            <div class="cnm-u-flex cnm-u-gap-2 cnm-u-flex-wrap">
                <button type="button" id="cnm-btn-guard-keep-editing" class="btn primary">Keep editing</button>
                <button type="button" id="cnm-btn-guard-save-and-close" class="btn">Save draft and close</button>
                <button type="button" id="cnm-btn-guard-discard-and-close" class="btn cnm-u-text-error">Discard changes</button>
            </div>
        </div>

        <!-- Primary Drawer Tabs: Saved / Doubts -->
        <div role="tablist" aria-label="Saved Moments and Doubts views" class="cnm-u-flex cnm-u-gap-2 cnm-mb-3">
            <button type="button"
                    role="tab"
                    id="cnm-drawer-tab-moments"
                    aria-selected="true"
                    aria-controls="cnm-drawer-pane-moments"
                    class="btn primary cnm-drawer-tab-btn cnm-flex-1 cnm-u-justify-center"
                    data-drawer-tab="moments"
                   >
                Saved (<span id="cnm-drawer-saved-count"><?php echo count($lessonBookmarks); ?></span>)
            </button>
            <button type="button"
                    role="tab"
                    id="cnm-drawer-tab-doubts"
                    aria-selected="false"
                    aria-controls="cnm-drawer-pane-doubts"
                    class="btn cnm-drawer-tab-btn cnm-flex-1 cnm-u-justify-center"
                    data-drawer-tab="doubts"
                   >
                Doubts (<span id="cnm-drawer-doubts-count"><?php echo count($doubts); ?></span>)
            </button>
        </div>

        <!-- Drawer Tab 1: Saved References (Video Moments, Concept Visuals, Formulas, Handbook Sections) -->
        <div id="cnm-drawer-pane-moments" role="tabpanel" aria-labelledby="cnm-drawer-tab-moments">
            <div role="group" aria-label="Filter saved references by type" class="cnm-u-flex cnm-gap-2 cnm-u-flex-wrap cnm-u-mb-3">
                <button type="button" class="btn primary sm cnm-drawer-filter-btn" data-filter="all">All</button>
                <button type="button" class="btn sm cnm-drawer-filter-btn" data-filter="video_moment">Video Moments</button>
                <button type="button" class="btn sm cnm-drawer-filter-btn" data-filter="concept_visual">Visuals</button>
                <button type="button" class="btn sm cnm-drawer-filter-btn" data-filter="formula_resource">Formulas</button>
                <button type="button" class="btn sm cnm-drawer-filter-btn" data-filter="handbook_section">Handbook</button>
            </div>

            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap cnm-u-mb-3">
                <button type="button" id="cnm-drawer-save-current-moment-btn" class="btn cnm-u-w-full cnm-u-justify-center">
                    + Save current video moment
                </button>
            </div>

            <div id="cnm-drawer-saved-status-msg" role="status" aria-live="polite" class="cnm-u-hidden cnm-bg-inset cnm-border cnm-radius-ctrl cnm-pad-input cnm-u-mb-3 cnm-fs-base cnm-text-primary"></div>

            <p class="mini cnm-mb-3 cnm-text-muted cnm-fs-base">
                Opening a saved reference takes you directly to that timestamp or resource. Removing a reference never alters your coverage, checkpoints, or doubts.
            </p>

            <div id="cnm-drawer-moments-items" class="cnm-u-flex cnm-u-flex-col cnm-gap-2">
                <?php if (empty($lessonBookmarks)): ?>
                    <div id="cnm-drawer-moments-empty" class="mini cnm-p-4 cnm-u-text-center cnm-bg-inset cnm-border cnm-radius-ctrl cnm-fs-base">
                        No saved moments or resource references in this lesson yet.
                    </div>
                <?php else: ?>
                    <?php foreach ($lessonBookmarks as $bm):
                        $bmId = (int) ($bm['id'] ?? 0);
                        $bmTs = (int) ($bm['timestamp_seconds'] ?? 0);
                        $bmRefType = (string) ($bm['reference_type'] ?? 'video_moment');
                        $bmSourceId = (string) ($bm['source_id'] ?? ('t_' . $bmTs));
                        $bmSourceTitle = (string) ($bm['source_title'] ?? '');
                        $rawBmCtx = $bm['source_context'] ?? '';
                        $bmSourceCtx = is_array($rawBmCtx)
                            ? (string) ($rawBmCtx['summary'] ?? $rawBmCtx['source_title'] ?? '')
                            : (string) $rawBmCtx;
                        $bmSourceStatus = (string) ($bm['source_status'] ?? 'available');
                        $bmStatusMsg = (string) ($bm['source_status_message'] ?? '');
                        $bmTitle = !empty($bm['title']) ? (string) $bm['title'] : sprintf('Moment at %02d:%02d', floor($bmTs / 60), $bmTs % 60);
                        $bmNote = (string) ($bm['note'] ?? '');
                        $isResRef = ($bmRefType !== 'video_moment');

                        $typeBadgeLabel = 'Video Moment';
                        $openBtnLabel = '▶ ' . gmdate('i:s', max(0, $bmTs));
                        if ($bmRefType === 'concept_visual') {
                            $typeBadgeLabel = 'Concept Visual';
                            $openBtnLabel = 'Open Visual';
                        } elseif ($bmRefType === 'formula_resource') {
                            $typeBadgeLabel = 'Formula';
                            $openBtnLabel = 'Open Formula';
                        } elseif ($bmRefType === 'handbook_section') {
                            $typeBadgeLabel = 'Handbook Section';
                            $openBtnLabel = 'Open Section';
                        }
                        $canOpenSource = !in_array($bmSourceStatus, ['removed', 'unavailable'], true);
                    ?>
                        <div class="cnm-drawer-moment-card cnm-bg-inset cnm-border cnm-radius-ctrl cnm-p-3"
                             data-bookmark-id="<?php echo esc_attr($bmId); ?>"
                             data-reference-type="<?php echo esc_attr($bmRefType); ?>"
                             data-source-id="<?php echo esc_attr($bmSourceId); ?>"
                             data-source-title="<?php echo esc_attr($bmSourceTitle); ?>"
                             data-source-context="<?php echo esc_attr($bmSourceCtx); ?>"
                             data-source-status="<?php echo esc_attr($bmSourceStatus); ?>"
                             data-timestamp="<?php echo esc_attr($bmTs); ?>"
                             data-kind="<?php echo $isResRef ? 'resource' : 'moment'; ?>"
                            >
                            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-gap-2 cnm-u-flex-wrap cnm-mb-2">
                                <span class="tag"><?php echo esc_html($typeBadgeLabel); ?></span>
                                <?php if ($bmSourceStatus === 'revised'): ?>
                                    <span class="tag gold cnm-bm-source-status-badge" data-status="revised">Updated</span>
                                <?php elseif ($bmSourceStatus === 'removed'): ?>
                                    <span class="tag cnm-bm-source-status-badge cnm-u-text-error cnm-bc-error" data-status="removed">Removed</span>
                                <?php elseif ($bmSourceStatus === 'unavailable'): ?>
                                    <span class="tag cnm-bm-source-status-badge cnm-text-gold cnm-bc-gold" data-status="unavailable">Unavailable</span>
                                <?php endif; ?>
                            </div>

                            <div class="cnm-mb-2">
                                <strong class="cnm-drawer-bm-label cnm-u-block cnm-text-primary cnm-fs-body cnm-break-all"><?php echo esc_html($bmTitle); ?></strong>
                                <?php if ($bmSourceTitle !== '' && $bmSourceTitle !== $bmTitle): ?>
                                    <div class="mini cnm-drawer-bm-source-title cnm-text-muted cnm-fs-md">Source: <?php echo esc_html($bmSourceTitle); ?></div>
                                <?php endif; ?>
                                <?php if ($bmNote !== ''): ?>
                                    <div class="mini cnm-drawer-bm-note cnm-text-muted cnm-mt-1 cnm-fs-md"><?php echo esc_html($bmNote); ?></div>
                                <?php endif; ?>
                            </div>

                            <?php if ($bmSourceStatus !== 'available' && $bmStatusMsg !== ''): ?>
                                <div class="cnm-bm-source-status-notice mini cnm-bg-gold-tint cnm-border-gold cnm-radius-sm cnm-pad-btn-sm cnm-u-mb-2 cnm-text-muted cnm-fs-md">
                                    <?php echo esc_html($bmStatusMsg); ?>
                                </div>
                            <?php endif; ?>

                            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-gap-2 cnm-u-flex-wrap">
                                <button type="button"
                                        class="btn sm cnm-drawer-open-ref-btn cnm-drawer-seek-btn cnm-text-gold"
                                        data-bookmark-id="<?php echo esc_attr($bmId); ?>"
                                        data-reference-type="<?php echo esc_attr($bmRefType); ?>"
                                        data-source-id="<?php echo esc_attr($bmSourceId); ?>"
                                        data-timestamp="<?php echo esc_attr($bmTs); ?>"
                                        <?php echo $canOpenSource ? '' : 'disabled aria-disabled="true"'; ?>
                                       >
                                    <?php echo esc_html($openBtnLabel); ?>
                                </button>
                                <div class="cnm-u-flex cnm-gap-2 cnm-u-flex-wrap">
                                    <button type="button"
                                            class="btn sm cnm-drawer-ask-ref-btn"
                                            data-bookmark-id="<?php echo esc_attr($bmId); ?>"
                                            data-reference-type="<?php echo esc_attr($bmRefType); ?>"
                                            data-source-id="<?php echo esc_attr($bmSourceId); ?>"
                                            data-source-title="<?php echo esc_attr($bmSourceTitle ?: $bmTitle); ?>"
                                            data-source-context="<?php echo esc_attr($bmSourceCtx); ?>"
                                            data-timestamp="<?php echo esc_attr($bmTs); ?>">
                                        Ask doubt
                                    </button>
                                    <button type="button" class="btn sm cnm-drawer-edit-label-btn" data-bookmark-id="<?php echo esc_attr($bmId); ?>">✎ Label</button>
                                    <button type="button" class="btn sm cnm-drawer-request-delete-bm-btn cnm-u-text-error" data-bookmark-id="<?php echo esc_attr($bmId); ?>">Remove</button>
                                </div>
                            </div>

                            <div class="cnm-drawer-label-editor cnm-u-hidden cnm-u-flex-col cnm-u-gap-2 cnm-mt-2 cnm-pt-2 cnm-border-t">
                                <label class="mini cnm-text-muted cnm-fs-md">Personal label</label>
                                <input type="text" class="cnm-drawer-label-input" value="<?php echo esc_attr($bmTitle); ?>" aria-label="Personal bookmark label">
                                <div class="cnm-u-flex cnm-gap-2 cnm-u-justify-end cnm-u-flex-wrap">
                                    <button type="button" class="btn sm cnm-drawer-cancel-label-btn" data-bookmark-id="<?php echo esc_attr($bmId); ?>">Cancel</button>
                                    <button type="button" class="btn primary sm cnm-drawer-save-label-btn" data-bookmark-id="<?php echo esc_attr($bmId); ?>">Save label</button>
                                </div>
                            </div>

                            <div class="cnm-drawer-delete-confirm cnm-u-hidden cnm-u-flex-col cnm-u-gap-2 cnm-mt-2 cnm-pt-2 cnm-border-t-error">
                                <div class="mini cnm-text-primary cnm-fs-md">Remove this saved reference? Your lesson coverage, checkpoints, and doubts will not be affected.</div>
                                <div class="cnm-u-flex cnm-gap-2 cnm-u-justify-end cnm-u-flex-wrap">
                                    <button type="button" class="btn sm cnm-drawer-cancel-delete-bm-btn" data-bookmark-id="<?php echo esc_attr($bmId); ?>">Keep reference</button>
                                    <button type="button" class="btn sm cnm-drawer-confirm-delete-bm-btn cnm-bg-error-soft cnm-bc-error cnm-u-text-error" data-bookmark-id="<?php echo esc_attr($bmId); ?>">Confirm remove</button>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Drawer Tab 2: Private Doubt Drafts, Explicit Submission & Replies -->
        <div id="cnm-drawer-pane-doubts" role="tabpanel" aria-labelledby="cnm-drawer-tab-doubts" class="cnm-u-hidden">
            <!-- Recovery / Session Expiry / Access / Storage Notice Banner -->
            <div id="cnm-drawer-doubt-recovery-banner"
                 role="alert" class="cnm-u-hidden cnm-bg-gold-soft cnm-border-gold cnm-radius-ctrl cnm-p-3 cnm-u-mb-3">
                <strong id="cnm-drawer-recovery-title" class="cnm-u-block cnm-text-gold cnm-u-mb-1 cnm-fs-base"></strong>
                <p id="cnm-drawer-recovery-message" class="mini cnm-mb-2 cnm-text-primary cnm-fs-base"></p>
                <div id="cnm-drawer-recovery-actions" class="cnm-u-flex cnm-u-gap-2 cnm-u-flex-wrap">
                    <button type="button" id="cnm-btn-copy-expired-draft" class="btn sm primary cnm-u-hidden">Copy draft text</button>
                    <button type="button" id="cnm-btn-dismiss-recovery-banner" class="btn sm">Dismiss</button>
                </div>
                <textarea id="cnm-expired-draft-copy-fallback"
                          readonly
                          aria-label="Recoverable draft text for manual copy"
                         
                          rows="3" class="cnm-u-hidden cnm-u-w-full cnm-u-mt-2 cnm-fs-base"></textarea>
            </div>

            <!-- Uncertain Submission Reconciliation Box (Slice 3 Section 6) -->
            <div id="cnm-drawer-uncertain-submission-box"
                 role="region"
                 aria-label="Uncertain submission recovery" class="cnm-u-hidden cnm-bg-inset cnm-border-gold cnm-radius-ctrl cnm-p-3 cnm-u-mb-3">
                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-gap-2 cnm-mb-2">
                    <strong class="cnm-text-gold cnm-fs-base">Submission response interrupted</strong>
                    <span id="cnm-uncertain-op-badge" class="tag gold">Checking</span>
                </div>
                <p id="cnm-uncertain-status-text" class="mini cnm-mb-2 cnm-text-muted cnm-fs-base">
                    Your submission request was sent, but the connection closed before confirmation arrived. Your original submitted question is preserved below.
                </p>
                <div class="cnm-bg-card cnm-border cnm-radius-sm cnm-pad-btn-sm cnm-u-mb-2">
                    <div class="mini cnm-text-muted cnm-fs-sm">Original submitted question payload:</div>
                    <strong id="cnm-uncertain-original-title" class="cnm-u-block cnm-text-primary cnm-fs-base"></strong>
                    <div id="cnm-uncertain-original-note" class="mini cnm-text-muted cnm-fs-md"></div>
                </div>
                <div class="cnm-u-flex cnm-u-gap-2 cnm-u-flex-wrap">
                    <button type="button" id="cnm-btn-reconcile-submission" class="btn sm primary">Check submission status</button>
                    <button type="button" id="cnm-btn-retry-uncertain-submission" class="btn sm">Retry original submission</button>
                    <button type="button" id="cnm-btn-dismiss-uncertain-submission" class="btn sm">Hide notice</button>
                    <button type="button" id="cnm-btn-abandon-uncertain-submission" class="btn sm cnm-u-text-error">Abandon &amp; start new</button>
                </div>
            </div>

            <!-- Compact recovery bar when uncertain submission notice is hidden -->
            <div id="cnm-drawer-uncertain-hidden-pill"
                 role="region"
                 aria-label="Hidden pending submission recovery" class="cnm-u-hidden cnm-bg-inset cnm-border-gold cnm-radius-ctrl cnm-pad-btn-sm cnm-u-mb-3 cnm-u-justify-between cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap">
                <span class="mini cnm-text-gold cnm-fs-md">1 unresolved submission preserved (<span id="cnm-uncertain-pill-op-id"></span>)</span>
                <button type="button" id="cnm-btn-restore-uncertain-submission" class="btn sm primary">Show recovery options</button>
            </div>

            <div class="cnm-u-flex cnm-u-gap-2 cnm-u-mb-3">
                <button type="button" id="cnm-drawer-new-doubt-btn" class="btn primary cnm-u-w-full cnm-u-justify-center">
                    + Ask about current moment or resource
                </button>
            </div>

            <!-- Private Doubt Composer + Explicit Submission Preview -->
            <div id="cnm-drawer-doubt-composer" class="cnm-u-hidden cnm-bg-inset cnm-border cnm-radius-ctrl cnm-p-3 cnm-mb-3">
                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap cnm-u-mb-2">
                    <span id="cnm-drawer-composer-state-badge" class="tag cnm-u-text-info cnm-bc-info">Private draft</span>
                    <span id="cnm-drawer-composer-fork-notice" class="mini cnm-u-hidden cnm-text-gold cnm-fs-sm">New draft (preserving pending submission separately)</span>
                </div>

                <!-- Captured Context Pill (Locked when draft opens) -->
                <div id="cnm-drawer-composer-context-pill"
                     data-ref-type="video_moment"
                     data-source-id="t_0"
                     data-timestamp="0" class="cnm-bg-card cnm-border cnm-radius-sm cnm-pad-btn-sm cnm-mb-2">
                    <div class="cnm-fs-md cnm-text-gold cnm-u-font-semi">
                        Linked Reference: <span id="cnm-drawer-composer-context-label"><?php echo esc_html($lesson['title']); ?> @ 00:00</span>
                    </div>
                    <div class="mini cnm-text-muted cnm-fs-sm cnm-mt-1">
                        Captured when draft opened &middot; Playback or tab changes will not overwrite this reference.
                    </div>
                </div>

                <div id="cnm-drawer-composer-error" role="alert" class="cnm-u-hidden cnm-bg-error-soft cnm-border-error cnm-u-text-error cnm-radius-sm cnm-pad-btn-sm cnm-mb-2 cnm-fs-base"></div>
                <div id="cnm-drawer-composer-status" role="status" aria-live="polite" class="cnm-u-hidden cnm-bg-success-soft cnm-border-success cnm-u-text-success cnm-radius-sm cnm-pad-btn-sm cnm-mb-2 cnm-fs-base"></div>

                <div id="cnm-drawer-composer-fields">
                    <label for="cnm-drawer-doubt-title" class="mini cnm-u-block cnm-text-primary cnm-u-font-semi cnm-u-mb-1 cnm-fs-base">Your question *</label>
                    <textarea id="cnm-drawer-doubt-title" rows="2" placeholder="State the exact concept, step, or formula question..."></textarea>

                    <label for="cnm-drawer-doubt-context-note" class="mini cnm-u-block cnm-text-muted cnm-u-font-semi cnm-u-mb-1 cnm-fs-base">What you tried / optional context</label>
                    <textarea id="cnm-drawer-doubt-context-note" rows="3" placeholder="Optional: share your working, assumption, or where the derivation felt unclear..."></textarea>
                </div>

                <!-- Explicit Submission Preview (Slice 3 Section 4) -->
                <div id="cnm-drawer-submission-preview" class="cnm-u-hidden cnm-bg-card cnm-border-gold cnm-radius-ctrl cnm-p-3 cnm-u-mb-3">
                    <div class="cnm-text-gold cnm-u-font-bold cnm-fs-base cnm-u-mb-2">Submission Preview &amp; Privacy Summary</div>
                    <div class="cnm-mb-2 cnm-fs-base">
                        <span class="cnm-text-muted">Recipient:</span>
                        <strong id="cnm-preview-recipient-role" class="cnm-text-primary">Subject Faculty &amp; Authorized Academic Support</strong>
                    </div>
                    <div class="cnm-mb-2 cnm-fs-base">
                        <span class="cnm-text-muted">Lesson &amp; Source Context:</span>
                        <strong id="cnm-preview-source-context-text" class="cnm-text-primary"></strong>
                    </div>
                    <div class="cnm-bg-inset cnm-border cnm-radius-sm cnm-pad-btn-sm cnm-u-mb-2">
                        <div id="cnm-preview-question-text" class="cnm-u-font-semi cnm-text-primary cnm-fs-base"></div>
                        <div id="cnm-preview-context-note-text" class="cnm-text-muted cnm-fs-md cnm-u-mt-1 cnm-pre-wrap"></div>
                    </div>
                    <div class="mini cnm-text-muted cnm-fs-md cnm-leading-snug cnm-mb-2">
                        <strong class="cnm-u-text-success">Included:</strong> Your question, optional context note, and linked lesson/resource reference.<br>
                        <strong class="cnm-text-gold">Excluded:</strong> Unsubmitted private drafts, personal saved-moment labels, and private lesson notes. Parent accounts cannot view your doubt text.
                    </div>
                    <div class="cnm-u-flex cnm-u-justify-end cnm-u-gap-2 cnm-u-flex-wrap">
                        <button type="button" id="cnm-btn-back-from-preview" class="btn">Edit draft</button>
                        <button type="button" id="cnm-btn-confirm-submit-doubt" class="btn primary">Submit question</button>
                    </div>
                </div>

                <div id="cnm-drawer-composer-actions" class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap">
                    <div class="cnm-u-flex cnm-gap-2 cnm-u-flex-wrap">
                        <button type="button" id="cnm-btn-save-private-draft" class="btn">Save private draft</button>
                        <button type="button" id="cnm-btn-open-submission-preview" class="btn primary">Review &amp; submit</button>
                    </div>
                    <div class="cnm-u-flex cnm-gap-2 cnm-u-flex-wrap">
                        <button type="button" id="cnm-btn-discard-private-draft" class="btn cnm-u-text-error">Discard draft</button>
                        <button type="button" id="cnm-btn-close-composer" class="btn">Close</button>
                    </div>
                </div>
            </div>

            <!-- Saved Private Drafts List -->
            <div id="cnm-drawer-drafts-section" class="cnm-u-mb-4">
                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-2">
                    <strong class="cnm-text-primary cnm-fs-base">Private Drafts (<span id="cnm-drawer-drafts-count"><?php echo count($doubtDrafts); ?></span>)</strong>
                    <span class="mini cnm-text-muted cnm-fs-sm">Visible only to you</span>
                </div>
                <div id="cnm-drawer-drafts-list" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-2">
                    <?php if (empty($doubtDrafts)): ?>
                        <div id="cnm-drawer-drafts-empty" class="mini cnm-pad-input cnm-bg-inset cnm-border cnm-radius-ctrl cnm-text-muted cnm-fs-md">
                            No saved private drafts for this lesson.
                        </div>
                    <?php else: ?>
                        <?php foreach ($doubtDrafts as $dr):
                            $drUid = (string) ($dr['draft_uid'] ?? '');
                            $drRefType = (string) ($dr['reference_type'] ?? 'video_moment');
                            $drSourceId = (string) ($dr['source_id'] ?? 't_0');
                            $drSourceTitle = (string) ($dr['source_title'] ?? '');
                            $rawDrCtx = $dr['source_context'] ?? '';
                            $drSourceCtx = is_array($rawDrCtx)
                                ? (string) ($rawDrCtx['summary'] ?? $rawDrCtx['source_title'] ?? '')
                                : (string) $rawDrCtx;
                            $drTs = (int) ($dr['timestamp_seconds'] ?? 0);
                            $drTitle = (string) ($dr['title'] ?? '');
                            $drNote = (string) ($dr['context_note'] ?? '');
                        ?>
                            <div class="cnm-drawer-draft-card cnm-bg-inset cnm-border-info cnm-radius-ctrl cnm-p-3"
                                 data-draft-uid="<?php echo esc_attr($drUid); ?>"
                                 data-reference-type="<?php echo esc_attr($drRefType); ?>"
                                 data-source-id="<?php echo esc_attr($drSourceId); ?>"
                                 data-source-title="<?php echo esc_attr($drSourceTitle); ?>"
                                 data-source-context="<?php echo esc_attr($drSourceCtx); ?>"
                                 data-timestamp="<?php echo esc_attr($drTs); ?>"
                                 data-title="<?php echo esc_attr($drTitle); ?>"
                                 data-context-note="<?php echo esc_attr($drNote); ?>"
                                >
                                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-gap-2 cnm-mb-2">
                                    <span class="tag cnm-u-text-info cnm-bc-info">Private draft</span>
                                    <span class="mini cnm-text-muted cnm-fs-sm"><?php echo esc_html($drSourceTitle ?: gmdate('i:s', max(0, $drTs))); ?></span>
                                </div>
                                <strong class="cnm-u-block cnm-text-primary cnm-fs-base cnm-u-mb-1"><?php echo esc_html($drTitle ?: '(Untitled draft)'); ?></strong>
                                <?php if ($drNote !== ''): ?>
                                    <p class="mini cnm-mb-2 cnm-text-muted cnm-fs-md"><?php echo esc_html($drNote); ?></p>
                                <?php endif; ?>
                                <div class="cnm-u-flex cnm-u-justify-end cnm-gap-2 cnm-u-flex-wrap">
                                    <button type="button" class="btn sm primary cnm-btn-resume-draft" data-draft-uid="<?php echo esc_attr($drUid); ?>">Resume draft</button>
                                    <button type="button" class="btn sm cnm-btn-delete-draft cnm-u-text-error" data-draft-uid="<?php echo esc_attr($drUid); ?>">Discard</button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Submitted Questions & Contextual Reply Threads -->
            <div>
                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-2">
                    <strong class="cnm-text-primary cnm-fs-base">Submitted Questions &amp; Replies</strong>
                </div>
                <div id="cnm-drawer-doubts-list" class="cnm-u-flex cnm-u-flex-col cnm-gap-2">
                    <?php if (empty($doubts)): ?>
                        <div id="cnm-drawer-doubts-empty" class="mini cnm-p-4 cnm-u-text-center cnm-bg-inset cnm-border cnm-radius-ctrl cnm-fs-base">
                            No questions submitted for this lesson yet.
                        </div>
                    <?php else: ?>
                        <?php foreach ($doubts as $d):
                            $dId = (int) ($d['id'] ?? 0);
                            $dTs = (int) ($d['timestamp_seconds'] ?? $d['video_timestamp_seconds'] ?? 0);
                            $dRefType = (string) ($d['reference_type'] ?? 'video_moment');
                            $dSourceId = (string) ($d['source_id'] ?? ('t_' . $dTs));
                            $dSourceTitle = (string) ($d['source_title'] ?? '');
                            $dContextNote = (string) ($d['context_note'] ?? '');
                            $dStatus = strtolower((string) ($d['status'] ?? 'open'));
                            $dReplies = !empty($d['replies']) && is_array($d['replies']) ? $d['replies'] : [];

                            $statusBadgeText = 'Submitted · Awaiting reply';
                            if ($dStatus === 'answered') {
                                $statusBadgeText = 'Reply available';
                            } elseif ($dStatus === 'resolved') {
                                $statusBadgeText = 'Resolved by student';
                            } elseif ($dStatus === 'reopened') {
                                $statusBadgeText = 'Submitted · Awaiting reply';
                            }

                            $sourceOpenLabel = '▶ ' . gmdate('i:s', max(0, $dTs));
                            if ($dRefType === 'concept_visual') {
                                $sourceOpenLabel = 'Open Visual';
                            } elseif ($dRefType === 'formula_resource') {
                                $sourceOpenLabel = 'Open Formula';
                            } elseif ($dRefType === 'handbook_section') {
                                $sourceOpenLabel = 'Open Section';
                            }
                        ?>
                            <div class="cnm-drawer-doubt-card cnm-bg-inset cnm-border cnm-radius-ctrl cnm-p-3"
                                 data-doubt-id="<?php echo esc_attr($dId); ?>"
                                 data-status="<?php echo esc_attr($dStatus); ?>"
                                 data-reference-type="<?php echo esc_attr($dRefType); ?>"
                                 data-source-id="<?php echo esc_attr($dSourceId); ?>"
                                 data-timestamp="<?php echo esc_attr($dTs); ?>"
                                >
                                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-gap-2 cnm-u-flex-wrap cnm-mb-2">
                                    <span class="tag <?php echo $dStatus === 'answered' ? 'gold' : ''; ?> cnm-drawer-doubt-status-tag" data-status="<?php echo esc_attr($dStatus); ?>">
                                        <?php echo esc_html($statusBadgeText); ?>
                                    </span>
                                    <button type="button"
                                            class="btn sm cnm-drawer-open-ref-btn cnm-drawer-seek-btn cnm-text-gold"
                                            data-reference-type="<?php echo esc_attr($dRefType); ?>"
                                            data-source-id="<?php echo esc_attr($dSourceId); ?>"
                                            data-timestamp="<?php echo esc_attr($dTs); ?>"
                                           >
                                        <?php echo esc_html($sourceOpenLabel); ?>
                                    </button>
                                </div>
                                <strong class="cnm-u-block cnm-text-primary cnm-fs-body cnm-u-mb-1"><?php echo esc_html($d['title']); ?></strong>
                                <?php if ($dSourceTitle !== ''): ?>
                                    <div class="mini cnm-text-muted cnm-fs-sm cnm-u-mb-1">Context: <?php echo esc_html($dSourceTitle); ?></div>
                                <?php endif; ?>
                                <p class="mini cnm-mb-2 cnm-text-muted cnm-fs-base cnm-pre-wrap"><?php echo esc_html($d['content']); ?></p>

                                <!-- Contextual Reply Thread -->
                                <div class="cnm-drawer-doubt-thread cnm-border-t cnm-pt-2 cnm-u-mt-2 cnm-u-mb-2 cnm-u-flex cnm-u-flex-col cnm-u-gap-2" data-doubt-id="<?php echo esc_attr($dId); ?>">
                                    <?php if (empty($dReplies)): ?>
                                        <div class="mini cnm-drawer-thread-empty cnm-text-muted cnm-fs-md">No replies yet. Your question is in the faculty queue.</div>
                                    <?php else: ?>
                                        <?php foreach ($dReplies as $rep):
                                            $isInstr = !empty($rep['is_instructor_reply']);
                                        ?>
                                            <div class="cnm-drawer-reply-item" data-is-instructor="<?php echo $isInstr ? '1' : '0'; ?>" style="background: <?php echo $isInstr ? 'rgba(242, 184, 75, 0.08)' : '#111A2B'; ?>; border: 1px solid <?php echo $isInstr ? 'rgba(242, 184, 75, 0.35)' : '#2B3B52'; ?>; border-radius: 6px; padding: 8px 10px;">
                                                <div class="mini" style="font-weight: 700; color: <?php echo $isInstr ? '#F2B84B' : '#BBC7D8'; ?>; font-size: 12px; margin-bottom: 2px;">
                                                    <?php echo $isInstr ? 'Faculty / Academic Support Reply' : 'Your Follow-up'; ?>
                                                </div>
                                                <div class="mini cnm-text-primary cnm-fs-base cnm-pre-wrap"><?php echo esc_html($rep['content'] ?? ''); ?></div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>

                                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-gap-2 cnm-u-flex-wrap">
                                    <button type="button" class="btn sm cnm-drawer-toggle-followup-btn" data-doubt-id="<?php echo esc_attr($dId); ?>">Ask follow-up</button>
                                    <div class="cnm-u-flex cnm-gap-2 cnm-u-flex-wrap">
                                        <?php if ($dStatus !== 'resolved'): ?>
                                            <button type="button" class="btn sm cnm-drawer-resolve-doubt-btn" data-doubt-id="<?php echo esc_attr($dId); ?>">✓ Mark resolved</button>
                                        <?php else: ?>
                                            <button type="button" class="btn sm cnm-drawer-reopen-doubt-btn" data-doubt-id="<?php echo esc_attr($dId); ?>">↻ Reopen</button>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div class="cnm-drawer-followup-box cnm-u-hidden cnm-u-flex-col cnm-u-gap-2 cnm-mt-2 cnm-pt-2 cnm-border-t" data-doubt-id="<?php echo esc_attr($dId); ?>">
                                    <label class="mini cnm-text-muted cnm-fs-md">Follow-up in this thread</label>
                                    <textarea class="cnm-drawer-followup-input" rows="2" placeholder="Add a follow-up question or clarification..."></textarea>
                                    <div class="cnm-u-flex cnm-u-justify-end cnm-gap-2 cnm-u-flex-wrap">
                                        <button type="button" class="btn sm cnm-drawer-cancel-followup-btn" data-doubt-id="<?php echo esc_attr($dId); ?>">Cancel</button>
                                        <button type="button" class="btn sm primary cnm-drawer-send-followup-btn" data-doubt-id="<?php echo esc_attr($dId); ?>">Send follow-up</button>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

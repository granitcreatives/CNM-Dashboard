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
                            <strong style="display: block; font-size: 13px; color: #34D399; letter-spacing: 0.04em; text-transform: uppercase;">🧠 Lock into Spaced Recall</strong>
                            <span style="font-size: 11.5px; color: var(--muted, #9FB0C7);">Schedules active recall starting tomorrow (1-3-7-14-30d)</span>
                        </div>
                        <button type="button" id="cnmRecallCloseBtn" class="btn text" style="min-height: 36px; min-width: 36px; padding: 2px 8px; color: var(--muted, #9FB0C7); font-size: 15px;" aria-label="Close Spaced Recall popover">&times;</button>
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
                    <div class="cnm-rcx-recall-field" style="margin-bottom: 4px;">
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
                    <dialog id="cnm-dialog-add-plan" style="background: var(--cnm-lp-card-bg, #111A2B); color: var(--text); border: 1px solid var(--cnm-lp-border, #2B3B52); border-radius: 14px; padding: 24px; width: min(480px, calc(100% - 32px)); box-shadow: 0 20px 60px rgba(0,0,0,0.8); z-index: 10000;">
                        <h2 style="font-size: 20px; margin: 0 0 10px 0; color: var(--gold);">Add Lesson to Plan</h2>
                        <p class="mini" style="margin: 0 0 16px 0; color: var(--muted);">Schedule a dedicated study block for &ldquo;<?php echo esc_html($lesson['title']); ?>&rdquo; into your Weekly Plan or Today.</p>
                        
                        <label for="cnm-plan-modal-date" style="display: block; font-size: 12px; color: var(--muted); margin-bottom: 5px;">Scheduled Date</label>
                        <input type="date" id="cnm-plan-modal-date" value="<?php echo esc_attr(wp_date('Y-m-d')); ?>" min="<?php echo esc_attr(wp_date('Y-m-d')); ?>" style="width: 100%; background: var(--cnm-lp-inset-bg, #070E1B); color: var(--text); border: 1px solid var(--cnm-lp-border, #2B3B52); border-radius: 6px; padding: 10px; margin-bottom: 14px; box-sizing: border-box;">

                        <label for="cnm-plan-modal-duration" style="display: block; font-size: 12px; color: var(--muted); margin-bottom: 5px;">Estimated Minutes</label>
                        <input type="number" id="cnm-plan-modal-duration" value="25" min="5" max="240" step="5" style="width: 100%; background: var(--cnm-lp-inset-bg, #070E1B); color: var(--text); border: 1px solid var(--cnm-lp-border, #2B3B52); border-radius: 6px; padding: 10px; margin-bottom: 14px; box-sizing: border-box;">

                        <label for="cnm-plan-modal-criterion" style="display: block; font-size: 12px; color: var(--muted); margin-bottom: 5px;">Done means... (Explicit Completion Condition)</label>
                        <textarea id="cnm-plan-modal-criterion" rows="2" style="width: 100%; background: var(--cnm-lp-inset-bg, #070E1B); color: var(--text); border: 1px solid var(--cnm-lp-border, #2B3B52); border-radius: 6px; padding: 10px; margin-bottom: 16px; box-sizing: border-box;"><?php echo $isReinforce ? 'Watch the walkthrough, then attempt every practice question yourself before any hint or solution' : 'Complete concept explanation and solve Checkpoint understanding check'; ?></textarea>

                        <div id="cnm-plan-modal-error" style="display: none; color: #f87171; font-size: 12px; margin-bottom: 12px;"></div>

                        <div style="display: flex; justify-content: flex-end; gap: 10px;">
                            <button type="button" id="cnm-btn-cancel-add-plan" class="btn text" style="color: var(--muted);">Cancel</button>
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
        <div class="cnm-drawer-header" style="display: flex; justify-content: space-between; align-items: center; gap: 10px; border-bottom: 1px solid var(--cnm-lp-border, #2B3B52); padding-bottom: 12px; margin-bottom: 14px;">
            <div style="min-width: 0;">
                <div class="eyebrow">RECONNECT WORKSPACE</div>
                <h3 style="margin: 2px 0 0 0; color: var(--text, #F4F7FC); font-size: 18px;">Saved Moments &amp; Doubts</h3>
            </div>
            <button type="button" id="cnm-btn-close-reconnect-drawer" class="btn" aria-label="Close Saved Moments and Doubts drawer">&times; Close</button>
        </div>

        <!-- Unsaved Draft Close Guard (Slice 3 Section 6) -->
        <div id="cnm-drawer-unsaved-close-guard"
             role="alertdialog"
             aria-label="Unsaved private draft changes"
             style="display: none; background: var(--cnm-lp-inset-bg, #070E1B); border: 1px solid #F2B84B; border-radius: 8px; padding: 14px; margin-bottom: 14px;">
            <strong style="display: block; color: var(--gold, #F2B84B); margin-bottom: 6px; font-size: 15px;">You have unsaved changes in your private doubt draft.</strong>
            <p class="mini" style="margin: 0 0 12px 0; color: var(--cnm-lp-muted, #BBC7D8); font-size: 14px;">Choose how you would like to proceed before closing the drawer:</p>
            <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                <button type="button" id="cnm-btn-guard-keep-editing" class="btn primary">Keep editing</button>
                <button type="button" id="cnm-btn-guard-save-and-close" class="btn">Save draft and close</button>
                <button type="button" id="cnm-btn-guard-discard-and-close" class="btn" style="color: #f87171;">Discard changes</button>
            </div>
        </div>

        <!-- Primary Drawer Tabs: Saved / Doubts -->
        <div role="tablist" aria-label="Saved Moments and Doubts views" style="display: flex; gap: 8px; margin-bottom: 14px;">
            <button type="button"
                    role="tab"
                    id="cnm-drawer-tab-moments"
                    aria-selected="true"
                    aria-controls="cnm-drawer-pane-moments"
                    class="btn primary cnm-drawer-tab-btn"
                    data-drawer-tab="moments"
                    style="flex: 1; justify-content: center;">
                Saved (<span id="cnm-drawer-saved-count"><?php echo count($lessonBookmarks); ?></span>)
            </button>
            <button type="button"
                    role="tab"
                    id="cnm-drawer-tab-doubts"
                    aria-selected="false"
                    aria-controls="cnm-drawer-pane-doubts"
                    class="btn cnm-drawer-tab-btn"
                    data-drawer-tab="doubts"
                    style="flex: 1; justify-content: center;">
                Doubts (<span id="cnm-drawer-doubts-count"><?php echo count($doubts); ?></span>)
            </button>
        </div>

        <!-- Drawer Tab 1: Saved References (Video Moments, Concept Visuals, Formulas, Handbook Sections) -->
        <div id="cnm-drawer-pane-moments" role="tabpanel" aria-labelledby="cnm-drawer-tab-moments">
            <div role="group" aria-label="Filter saved references by type" style="display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 12px;">
                <button type="button" class="btn primary sm cnm-drawer-filter-btn" data-filter="all">All</button>
                <button type="button" class="btn sm cnm-drawer-filter-btn" data-filter="video_moment">Video Moments</button>
                <button type="button" class="btn sm cnm-drawer-filter-btn" data-filter="concept_visual">Visuals</button>
                <button type="button" class="btn sm cnm-drawer-filter-btn" data-filter="formula_resource">Formulas</button>
                <button type="button" class="btn sm cnm-drawer-filter-btn" data-filter="handbook_section">Handbook</button>
            </div>

            <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 12px;">
                <button type="button" id="cnm-drawer-save-current-moment-btn" class="btn" style="width: 100%; justify-content: center;">
                    + Save current video moment
                </button>
            </div>

            <div id="cnm-drawer-saved-status-msg" role="status" aria-live="polite" style="display: none; background: var(--cnm-lp-inset-bg, #070E1B); border: 1px solid var(--cnm-lp-border, #2B3B52); border-radius: 8px; padding: 10px 12px; margin-bottom: 12px; font-size: 14px; color: var(--text, #F4F7FC);"></div>

            <p class="mini" style="margin: 0 0 12px 0; color: var(--cnm-lp-muted, #BBC7D8); font-size: 14px;">
                Opening a saved reference takes you directly to that timestamp or resource. Removing a reference never alters your coverage, checkpoints, or doubts.
            </p>

            <div id="cnm-drawer-moments-items" style="display: flex; flex-direction: column; gap: 10px;">
                <?php if (empty($lessonBookmarks)): ?>
                    <div id="cnm-drawer-moments-empty" class="mini" style="padding: 16px; text-align: center; background: var(--cnm-lp-inset-bg, #070E1B); border: 1px solid var(--cnm-lp-border, #2B3B52); border-radius: 8px; font-size: 14px;">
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
                        <div class="cnm-drawer-moment-card"
                             data-bookmark-id="<?php echo esc_attr($bmId); ?>"
                             data-reference-type="<?php echo esc_attr($bmRefType); ?>"
                             data-source-id="<?php echo esc_attr($bmSourceId); ?>"
                             data-source-title="<?php echo esc_attr($bmSourceTitle); ?>"
                             data-source-context="<?php echo esc_attr($bmSourceCtx); ?>"
                             data-source-status="<?php echo esc_attr($bmSourceStatus); ?>"
                             data-timestamp="<?php echo esc_attr($bmTs); ?>"
                             data-kind="<?php echo $isResRef ? 'resource' : 'moment'; ?>"
                             style="background: var(--cnm-lp-inset-bg, #070E1B); border: 1px solid var(--cnm-lp-border, #2B3B52); border-radius: 8px; padding: 12px;">
                            <div style="display: flex; justify-content: space-between; align-items: center; gap: 6px; flex-wrap: wrap; margin-bottom: 6px;">
                                <span class="tag"><?php echo esc_html($typeBadgeLabel); ?></span>
                                <?php if ($bmSourceStatus === 'revised'): ?>
                                    <span class="tag gold cnm-bm-source-status-badge" data-status="revised">Updated</span>
                                <?php elseif ($bmSourceStatus === 'removed'): ?>
                                    <span class="tag cnm-bm-source-status-badge" data-status="removed" style="color: #f87171; border-color: rgba(248,113,113,0.4);">Removed</span>
                                <?php elseif ($bmSourceStatus === 'unavailable'): ?>
                                    <span class="tag cnm-bm-source-status-badge" data-status="unavailable" style="color: var(--gold, #F2B84B); border-color: rgba(242,184,75,0.4);">Unavailable</span>
                                <?php endif; ?>
                            </div>

                            <div style="margin-bottom: 6px;">
                                <strong class="cnm-drawer-bm-label" style="display: block; color: var(--text, #F4F7FC); font-size: 15px; word-break: break-word;"><?php echo esc_html($bmTitle); ?></strong>
                                <?php if ($bmSourceTitle !== '' && $bmSourceTitle !== $bmTitle): ?>
                                    <div class="mini cnm-drawer-bm-source-title" style="color: var(--muted, #9FB0C7); font-size: 13px;">Source: <?php echo esc_html($bmSourceTitle); ?></div>
                                <?php endif; ?>
                                <?php if ($bmNote !== ''): ?>
                                    <div class="mini cnm-drawer-bm-note" style="color: var(--cnm-lp-muted, #BBC7D8); margin-top: 2px; font-size: 13px;"><?php echo esc_html($bmNote); ?></div>
                                <?php endif; ?>
                            </div>

                            <?php if ($bmSourceStatus !== 'available' && $bmStatusMsg !== ''): ?>
                                <div class="cnm-bm-source-status-notice mini" style="background: rgba(242, 184, 75, 0.08); border: 1px solid rgba(242, 184, 75, 0.35); border-radius: 6px; padding: 8px 10px; margin-bottom: 8px; color: var(--cnm-lp-muted, #BBC7D8); font-size: 13px;">
                                    <?php echo esc_html($bmStatusMsg); ?>
                                </div>
                            <?php endif; ?>

                            <div style="display: flex; justify-content: space-between; align-items: center; gap: 6px; flex-wrap: wrap;">
                                <button type="button"
                                        class="btn sm cnm-drawer-open-ref-btn cnm-drawer-seek-btn"
                                        data-bookmark-id="<?php echo esc_attr($bmId); ?>"
                                        data-reference-type="<?php echo esc_attr($bmRefType); ?>"
                                        data-source-id="<?php echo esc_attr($bmSourceId); ?>"
                                        data-timestamp="<?php echo esc_attr($bmTs); ?>"
                                        <?php echo $canOpenSource ? '' : 'disabled aria-disabled="true"'; ?>
                                        style="color: var(--gold, #F2B84B);">
                                    <?php echo esc_html($openBtnLabel); ?>
                                </button>
                                <div style="display: flex; gap: 6px; flex-wrap: wrap;">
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
                                    <button type="button" class="btn sm cnm-drawer-request-delete-bm-btn" data-bookmark-id="<?php echo esc_attr($bmId); ?>" style="color: #f87171;">Remove</button>
                                </div>
                            </div>

                            <div class="cnm-drawer-label-editor" style="display: none; flex-direction: column; gap: 8px; margin-top: 10px; padding-top: 10px; border-top: 1px solid var(--cnm-lp-border, #2B3B52);">
                                <label class="mini" style="color: var(--cnm-lp-muted, #BBC7D8); font-size: 13px;">Personal label</label>
                                <input type="text" class="cnm-drawer-label-input" value="<?php echo esc_attr($bmTitle); ?>" aria-label="Personal bookmark label">
                                <div style="display: flex; gap: 6px; justify-content: flex-end; flex-wrap: wrap;">
                                    <button type="button" class="btn sm cnm-drawer-cancel-label-btn" data-bookmark-id="<?php echo esc_attr($bmId); ?>">Cancel</button>
                                    <button type="button" class="btn primary sm cnm-drawer-save-label-btn" data-bookmark-id="<?php echo esc_attr($bmId); ?>">Save label</button>
                                </div>
                            </div>

                            <div class="cnm-drawer-delete-confirm" style="display: none; flex-direction: column; gap: 8px; margin-top: 10px; padding-top: 10px; border-top: 1px solid rgba(248,113,113,0.35);">
                                <div class="mini" style="color: var(--text, #F4F7FC); font-size: 13px;">Remove this saved reference? Your lesson coverage, checkpoints, and doubts will not be affected.</div>
                                <div style="display: flex; gap: 6px; justify-content: flex-end; flex-wrap: wrap;">
                                    <button type="button" class="btn sm cnm-drawer-cancel-delete-bm-btn" data-bookmark-id="<?php echo esc_attr($bmId); ?>">Keep reference</button>
                                    <button type="button" class="btn sm cnm-drawer-confirm-delete-bm-btn" data-bookmark-id="<?php echo esc_attr($bmId); ?>" style="background: rgba(239,68,68,0.2); border-color: rgba(239,68,68,0.5); color: #f87171;">Confirm remove</button>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Drawer Tab 2: Private Doubt Drafts, Explicit Submission & Replies -->
        <div id="cnm-drawer-pane-doubts" role="tabpanel" aria-labelledby="cnm-drawer-tab-doubts" style="display: none;">
            <!-- Recovery / Session Expiry / Access / Storage Notice Banner -->
            <div id="cnm-drawer-doubt-recovery-banner"
                 role="alert"
                 style="display: none; background: rgba(242, 184, 75, 0.1); border: 1px solid #F2B84B; border-radius: 8px; padding: 12px; margin-bottom: 12px;">
                <strong id="cnm-drawer-recovery-title" style="display: block; color: var(--gold, #F2B84B); margin-bottom: 4px; font-size: 14px;"></strong>
                <p id="cnm-drawer-recovery-message" class="mini" style="margin: 0 0 8px 0; color: var(--text, #F4F7FC); font-size: 14px;"></p>
                <div id="cnm-drawer-recovery-actions" style="display: flex; gap: 8px; flex-wrap: wrap;">
                    <button type="button" id="cnm-btn-copy-expired-draft" class="btn sm primary" style="display: none;">Copy draft text</button>
                    <button type="button" id="cnm-btn-dismiss-recovery-banner" class="btn sm">Dismiss</button>
                </div>
                <textarea id="cnm-expired-draft-copy-fallback"
                          readonly
                          aria-label="Recoverable draft text for manual copy"
                          style="display: none; width: 100%; margin-top: 8px; font-size: 14px;"
                          rows="3"></textarea>
            </div>

            <!-- Uncertain Submission Reconciliation Box (Slice 3 Section 6) -->
            <div id="cnm-drawer-uncertain-submission-box"
                 role="region"
                 aria-label="Uncertain submission recovery"
                 style="display: none; background: var(--cnm-lp-inset-bg, #070E1B); border: 1px solid #F2B84B; border-radius: 8px; padding: 12px; margin-bottom: 12px;">
                <div style="display: flex; justify-content: space-between; align-items: center; gap: 6px; margin-bottom: 6px;">
                    <strong style="color: var(--gold, #F2B84B); font-size: 14px;">Submission response interrupted</strong>
                    <span id="cnm-uncertain-op-badge" class="tag gold">Checking</span>
                </div>
                <p id="cnm-uncertain-status-text" class="mini" style="margin: 0 0 8px 0; color: var(--cnm-lp-muted, #BBC7D8); font-size: 14px;">
                    Your submission request was sent, but the connection closed before confirmation arrived. Your original submitted question is preserved below.
                </p>
                <div style="background: var(--cnm-lp-card-bg, #111A2B); border: 1px solid var(--cnm-lp-border, #2B3B52); border-radius: 6px; padding: 8px 10px; margin-bottom: 8px;">
                    <div class="mini" style="color: var(--muted, #9FB0C7); font-size: 12px;">Original submitted question payload:</div>
                    <strong id="cnm-uncertain-original-title" style="display: block; color: var(--text, #F4F7FC); font-size: 14px;"></strong>
                    <div id="cnm-uncertain-original-note" class="mini" style="color: var(--cnm-lp-muted, #BBC7D8); font-size: 13px;"></div>
                </div>
                <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                    <button type="button" id="cnm-btn-reconcile-submission" class="btn sm primary">Check submission status</button>
                    <button type="button" id="cnm-btn-retry-uncertain-submission" class="btn sm">Retry original submission</button>
                    <button type="button" id="cnm-btn-dismiss-uncertain-submission" class="btn sm">Hide notice</button>
                    <button type="button" id="cnm-btn-abandon-uncertain-submission" class="btn sm" style="color: #f87171;">Abandon &amp; start new</button>
                </div>
            </div>

            <!-- Compact recovery bar when uncertain submission notice is hidden -->
            <div id="cnm-drawer-uncertain-hidden-pill"
                 role="region"
                 aria-label="Hidden pending submission recovery"
                 style="display: none; background: var(--cnm-lp-inset-bg, #070E1B); border: 1px solid rgba(242,184,75,0.5); border-radius: 8px; padding: 8px 12px; margin-bottom: 12px; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap;">
                <span class="mini" style="color: var(--gold, #F2B84B); font-size: 13px;">1 unresolved submission preserved (<span id="cnm-uncertain-pill-op-id"></span>)</span>
                <button type="button" id="cnm-btn-restore-uncertain-submission" class="btn sm primary">Show recovery options</button>
            </div>

            <div style="display: flex; gap: 8px; margin-bottom: 12px;">
                <button type="button" id="cnm-drawer-new-doubt-btn" class="btn primary" style="width: 100%; justify-content: center;">
                    + Ask about current moment or resource
                </button>
            </div>

            <!-- Private Doubt Composer + Explicit Submission Preview -->
            <div id="cnm-drawer-doubt-composer" style="display: none; background: var(--cnm-lp-inset-bg, #070E1B); border: 1px solid var(--cnm-lp-border, #2B3B52); border-radius: 8px; padding: 14px; margin-bottom: 14px;">
                <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 8px;">
                    <span id="cnm-drawer-composer-state-badge" class="tag" style="color: #38bdf8; border-color: rgba(56,189,248,0.4);">Private draft</span>
                    <span id="cnm-drawer-composer-fork-notice" class="mini" style="display: none; color: var(--gold, #F2B84B); font-size: 12px;">New draft (preserving pending submission separately)</span>
                </div>

                <!-- Captured Context Pill (Locked when draft opens) -->
                <div id="cnm-drawer-composer-context-pill"
                     data-ref-type="video_moment"
                     data-source-id="t_0"
                     data-timestamp="0"
                     style="background: var(--cnm-lp-card-bg, #111A2B); border: 1px solid var(--cnm-lp-border, #2B3B52); border-radius: 6px; padding: 8px 10px; margin-bottom: 10px;">
                    <div style="font-size: 13px; color: var(--gold, #F2B84B); font-weight: 600;">
                        Linked Reference: <span id="cnm-drawer-composer-context-label"><?php echo esc_html($lesson['title']); ?> @ 00:00</span>
                    </div>
                    <div class="mini" style="color: var(--muted, #9FB0C7); font-size: 12px; margin-top: 2px;">
                        Captured when draft opened &middot; Playback or tab changes will not overwrite this reference.
                    </div>
                </div>

                <div id="cnm-drawer-composer-error" role="alert" style="display: none; background: rgba(239,68,68,0.15); border: 1px solid rgba(239,68,68,0.35); color: #f87171; border-radius: 6px; padding: 8px 10px; margin-bottom: 10px; font-size: 14px;"></div>
                <div id="cnm-drawer-composer-status" role="status" aria-live="polite" style="display: none; background: rgba(16,185,129,0.15); border: 1px solid rgba(16,185,129,0.35); color: #34d399; border-radius: 6px; padding: 8px 10px; margin-bottom: 10px; font-size: 14px;"></div>

                <div id="cnm-drawer-composer-fields">
                    <label for="cnm-drawer-doubt-title" class="mini" style="display: block; color: var(--text, #F4F7FC); font-weight: 600; margin-bottom: 4px; font-size: 14px;">Your question *</label>
                    <textarea id="cnm-drawer-doubt-title" rows="2" placeholder="State the exact concept, step, or formula question..."></textarea>

                    <label for="cnm-drawer-doubt-context-note" class="mini" style="display: block; color: var(--cnm-lp-muted, #BBC7D8); font-weight: 600; margin-bottom: 4px; font-size: 14px;">What you tried / optional context</label>
                    <textarea id="cnm-drawer-doubt-context-note" rows="3" placeholder="Optional: share your working, assumption, or where the derivation felt unclear..."></textarea>
                </div>

                <!-- Explicit Submission Preview (Slice 3 Section 4) -->
                <div id="cnm-drawer-submission-preview" style="display: none; background: var(--cnm-lp-card-bg, #111A2B); border: 1px solid rgba(242,184,75,0.5); border-radius: 8px; padding: 12px; margin-bottom: 12px;">
                    <div style="color: var(--gold, #F2B84B); font-weight: 700; font-size: 14px; margin-bottom: 8px;">Submission Preview &amp; Privacy Summary</div>
                    <div style="margin-bottom: 6px; font-size: 14px;">
                        <span style="color: var(--muted, #9FB0C7);">Recipient:</span>
                        <strong id="cnm-preview-recipient-role" style="color: var(--text, #F4F7FC);">Subject Faculty &amp; Authorized Academic Support</strong>
                    </div>
                    <div style="margin-bottom: 6px; font-size: 14px;">
                        <span style="color: var(--muted, #9FB0C7);">Lesson &amp; Source Context:</span>
                        <strong id="cnm-preview-source-context-text" style="color: var(--text, #F4F7FC);"></strong>
                    </div>
                    <div style="background: var(--cnm-lp-inset-bg, #070E1B); border: 1px solid var(--cnm-lp-border, #2B3B52); border-radius: 6px; padding: 8px 10px; margin-bottom: 8px;">
                        <div style="font-weight: 600; color: var(--text, #F4F7FC); font-size: 14px;" id="cnm-preview-question-text"></div>
                        <div style="color: var(--cnm-lp-muted, #BBC7D8); font-size: 13px; margin-top: 4px; white-space: pre-wrap;" id="cnm-preview-context-note-text"></div>
                    </div>
                    <div class="mini" style="color: var(--cnm-lp-muted, #BBC7D8); font-size: 13px; line-height: 1.45; margin-bottom: 10px;">
                        <strong style="color: #34d399;">Included:</strong> Your question, optional context note, and linked lesson/resource reference.<br>
                        <strong style="color: var(--gold, #F2B84B);">Excluded:</strong> Unsubmitted private drafts, personal saved-moment labels, and private lesson notes. Parent accounts cannot view your doubt text.
                    </div>
                    <div style="display: flex; justify-content: flex-end; gap: 8px; flex-wrap: wrap;">
                        <button type="button" id="cnm-btn-back-from-preview" class="btn">Edit draft</button>
                        <button type="button" id="cnm-btn-confirm-submit-doubt" class="btn primary">Submit question</button>
                    </div>
                </div>

                <div id="cnm-drawer-composer-actions" style="display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap;">
                    <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                        <button type="button" id="cnm-btn-save-private-draft" class="btn">Save private draft</button>
                        <button type="button" id="cnm-btn-open-submission-preview" class="btn primary">Review &amp; submit</button>
                    </div>
                    <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                        <button type="button" id="cnm-btn-discard-private-draft" class="btn" style="color: #f87171;">Discard draft</button>
                        <button type="button" id="cnm-btn-close-composer" class="btn">Close</button>
                    </div>
                </div>
            </div>

            <!-- Saved Private Drafts List -->
            <div id="cnm-drawer-drafts-section" style="margin-bottom: 16px;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                    <strong style="color: var(--text, #F4F7FC); font-size: 14px;">Private Drafts (<span id="cnm-drawer-drafts-count"><?php echo count($doubtDrafts); ?></span>)</strong>
                    <span class="mini" style="color: var(--muted, #9FB0C7); font-size: 12px;">Visible only to you</span>
                </div>
                <div id="cnm-drawer-drafts-list" style="display: flex; flex-direction: column; gap: 8px;">
                    <?php if (empty($doubtDrafts)): ?>
                        <div id="cnm-drawer-drafts-empty" class="mini" style="padding: 10px 12px; background: var(--cnm-lp-inset-bg, #070E1B); border: 1px solid var(--cnm-lp-border, #2B3B52); border-radius: 8px; color: var(--muted, #9FB0C7); font-size: 13px;">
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
                            <div class="cnm-drawer-draft-card"
                                 data-draft-uid="<?php echo esc_attr($drUid); ?>"
                                 data-reference-type="<?php echo esc_attr($drRefType); ?>"
                                 data-source-id="<?php echo esc_attr($drSourceId); ?>"
                                 data-source-title="<?php echo esc_attr($drSourceTitle); ?>"
                                 data-source-context="<?php echo esc_attr($drSourceCtx); ?>"
                                 data-timestamp="<?php echo esc_attr($drTs); ?>"
                                 data-title="<?php echo esc_attr($drTitle); ?>"
                                 data-context-note="<?php echo esc_attr($drNote); ?>"
                                 style="background: var(--cnm-lp-inset-bg, #070E1B); border: 1px solid rgba(56,189,248,0.35); border-radius: 8px; padding: 12px;">
                                <div style="display: flex; justify-content: space-between; align-items: center; gap: 6px; margin-bottom: 6px;">
                                    <span class="tag" style="color: #38bdf8; border-color: rgba(56,189,248,0.4);">Private draft</span>
                                    <span class="mini" style="color: var(--muted, #9FB0C7); font-size: 12px;"><?php echo esc_html($drSourceTitle ?: gmdate('i:s', max(0, $drTs))); ?></span>
                                </div>
                                <strong style="display: block; color: var(--text, #F4F7FC); font-size: 14px; margin-bottom: 4px;"><?php echo esc_html($drTitle ?: '(Untitled draft)'); ?></strong>
                                <?php if ($drNote !== ''): ?>
                                    <p class="mini" style="margin: 0 0 8px 0; color: var(--cnm-lp-muted, #BBC7D8); font-size: 13px;"><?php echo esc_html($drNote); ?></p>
                                <?php endif; ?>
                                <div style="display: flex; justify-content: flex-end; gap: 6px; flex-wrap: wrap;">
                                    <button type="button" class="btn sm primary cnm-btn-resume-draft" data-draft-uid="<?php echo esc_attr($drUid); ?>">Resume draft</button>
                                    <button type="button" class="btn sm cnm-btn-delete-draft" data-draft-uid="<?php echo esc_attr($drUid); ?>" style="color: #f87171;">Discard</button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Submitted Questions & Contextual Reply Threads -->
            <div>
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                    <strong style="color: var(--text, #F4F7FC); font-size: 14px;">Submitted Questions &amp; Replies</strong>
                </div>
                <div id="cnm-drawer-doubts-list" style="display: flex; flex-direction: column; gap: 10px;">
                    <?php if (empty($doubts)): ?>
                        <div id="cnm-drawer-doubts-empty" class="mini" style="padding: 16px; text-align: center; background: var(--cnm-lp-inset-bg, #070E1B); border: 1px solid var(--cnm-lp-border, #2B3B52); border-radius: 8px; font-size: 14px;">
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
                            <div class="cnm-drawer-doubt-card"
                                 data-doubt-id="<?php echo esc_attr($dId); ?>"
                                 data-status="<?php echo esc_attr($dStatus); ?>"
                                 data-reference-type="<?php echo esc_attr($dRefType); ?>"
                                 data-source-id="<?php echo esc_attr($dSourceId); ?>"
                                 data-timestamp="<?php echo esc_attr($dTs); ?>"
                                 style="background: var(--cnm-lp-inset-bg, #070E1B); border: 1px solid var(--cnm-lp-border, #2B3B52); border-radius: 8px; padding: 12px;">
                                <div style="display: flex; justify-content: space-between; align-items: center; gap: 6px; flex-wrap: wrap; margin-bottom: 6px;">
                                    <span class="tag <?php echo $dStatus === 'answered' ? 'gold' : ''; ?> cnm-drawer-doubt-status-tag" data-status="<?php echo esc_attr($dStatus); ?>">
                                        <?php echo esc_html($statusBadgeText); ?>
                                    </span>
                                    <button type="button"
                                            class="btn sm cnm-drawer-open-ref-btn cnm-drawer-seek-btn"
                                            data-reference-type="<?php echo esc_attr($dRefType); ?>"
                                            data-source-id="<?php echo esc_attr($dSourceId); ?>"
                                            data-timestamp="<?php echo esc_attr($dTs); ?>"
                                            style="color: var(--gold, #F2B84B);">
                                        <?php echo esc_html($sourceOpenLabel); ?>
                                    </button>
                                </div>
                                <strong style="display: block; color: var(--text, #F4F7FC); font-size: 15px; margin-bottom: 4px;"><?php echo esc_html($d['title']); ?></strong>
                                <?php if ($dSourceTitle !== ''): ?>
                                    <div class="mini" style="color: var(--muted, #9FB0C7); font-size: 12px; margin-bottom: 4px;">Context: <?php echo esc_html($dSourceTitle); ?></div>
                                <?php endif; ?>
                                <p class="mini" style="margin: 0 0 8px 0; color: var(--cnm-lp-muted, #BBC7D8); font-size: 14px; white-space: pre-wrap;"><?php echo esc_html($d['content']); ?></p>

                                <!-- Contextual Reply Thread -->
                                <div class="cnm-drawer-doubt-thread" data-doubt-id="<?php echo esc_attr($dId); ?>" style="border-top: 1px solid var(--cnm-lp-border, #2B3B52); padding-top: 8px; margin-top: 8px; margin-bottom: 8px; display: flex; flex-direction: column; gap: 8px;">
                                    <?php if (empty($dReplies)): ?>
                                        <div class="mini cnm-drawer-thread-empty" style="color: var(--muted, #9FB0C7); font-size: 13px;">No replies yet. Your question is in the faculty queue.</div>
                                    <?php else: ?>
                                        <?php foreach ($dReplies as $rep):
                                            $isInstr = !empty($rep['is_instructor_reply']);
                                        ?>
                                            <div class="cnm-drawer-reply-item" data-is-instructor="<?php echo $isInstr ? '1' : '0'; ?>" style="background: <?php echo $isInstr ? 'rgba(242, 184, 75, 0.08)' : '#111A2B'; ?>; border: 1px solid <?php echo $isInstr ? 'rgba(242, 184, 75, 0.35)' : '#2B3B52'; ?>; border-radius: 6px; padding: 8px 10px;">
                                                <div class="mini" style="font-weight: 700; color: <?php echo $isInstr ? '#F2B84B' : '#BBC7D8'; ?>; font-size: 12px; margin-bottom: 2px;">
                                                    <?php echo $isInstr ? 'Faculty / Academic Support Reply' : 'Your Follow-up'; ?>
                                                </div>
                                                <div class="mini" style="color: var(--text, #F4F7FC); font-size: 14px; white-space: pre-wrap;"><?php echo esc_html($rep['content'] ?? ''); ?></div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>

                                <div style="display: flex; justify-content: space-between; align-items: center; gap: 6px; flex-wrap: wrap;">
                                    <button type="button" class="btn sm cnm-drawer-toggle-followup-btn" data-doubt-id="<?php echo esc_attr($dId); ?>">Ask follow-up</button>
                                    <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                                        <?php if ($dStatus !== 'resolved'): ?>
                                            <button type="button" class="btn sm cnm-drawer-resolve-doubt-btn" data-doubt-id="<?php echo esc_attr($dId); ?>">✓ Mark resolved</button>
                                        <?php else: ?>
                                            <button type="button" class="btn sm cnm-drawer-reopen-doubt-btn" data-doubt-id="<?php echo esc_attr($dId); ?>">↻ Reopen</button>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div class="cnm-drawer-followup-box" data-doubt-id="<?php echo esc_attr($dId); ?>" style="display: none; flex-direction: column; gap: 8px; margin-top: 10px; padding-top: 10px; border-top: 1px solid var(--cnm-lp-border, #2B3B52);">
                                    <label class="mini" style="color: var(--cnm-lp-muted, #BBC7D8); font-size: 13px;">Follow-up in this thread</label>
                                    <textarea class="cnm-drawer-followup-input" rows="2" placeholder="Add a follow-up question or clarification..."></textarea>
                                    <div style="display: flex; justify-content: flex-end; gap: 6px; flex-wrap: wrap;">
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

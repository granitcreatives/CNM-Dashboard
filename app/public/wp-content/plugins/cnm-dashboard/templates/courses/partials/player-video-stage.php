<?php
/**
 * Lesson Player Partial — Video Stage, HLS/Watermark Viewport, Controls, Stepper & Engagement Bar
 */
?>
            <?php if ($isReinforce && $practiceEntry === 'solution'): ?>
                <div class="card cnm-u-mb-4 cnm-s-p-16px cnm-s-b-1px-solid-rgba-242-184-75-0p4 cnm-s-bg-lp-card-bg-surface-card cnm-s-rad-14px" id="cnm-reinforce-solution-entry-banner">
                    <div class="eyebrow cnm-s-c-gold cnm-s-fs-11px cnm-s-tt-uppercase cnm-s-ls-0p05em cnm-u-mb-1 cnm-u-font-bold">WORKED SOLUTION ENTRY</div>
                    <strong class="cnm-u-block cnm-s-c-text-ink-primary cnm-s-fs-15px cnm-s-mb-6px">
                        Worked solution entry: You opened this REINFORCE lesson via the worked solution route.
                    </strong>
                    <p class="mini cnm-s-m-0-0-10px-0 cnm-s-c-lp-muted-ink-soft cnm-s-fs-13px cnm-s-lh-1p5">
                        Viewing the worked solution is recorded separately from independent problem-solving.
                    </p>
                    <?php if (!empty($practice['first_attempt_summary']) && !empty($practice['first_attempt_summary']['attempted'])): ?>
                        <div id="cnm-preserved-independent-attempt-notice" class="mini cnm-u-mb-3 cnm-s-p-8px-12px cnm-s-bg-rgba-59-130-246-0p12 cnm-s-b-1px-solid-rgba-96-165-250-0p35 cnm-s-rad-8px cnm-s-c-status-info-text">
                            Your earlier first attempt (<?php echo (int) ($practice['first_attempt_summary']['independently_solved'] ?? 0); ?> of <?php echo (int) ($practice['first_attempt_summary']['total_questions'] ?? 0); ?> solved independently) is preserved as a separate record and will not be overwritten.
                        </div>
                    <?php endif; ?>
                    <?php if (empty($isParentViewer)): ?>
                        <div class="cnm-u-flex cnm-s-g-10px cnm-u-flex-wrap">
                            <button type="button" id="cnm-btn-solution-entry-reveal" class="btn primary cnm-u-minh-44 cnm-s-rad-8px cnm-u-font-semi cnm-s-ws-normal cnm-u-text-center cnm-s-lh-1p35 cnm-s-p-10px-14px cnm-s-maxw-100pct cnm-s-bs-border-box">
                                Reveal worked solution (recorded as solution viewed)
                            </button>
                            <button type="button" id="cnm-btn-solution-entry-try-first" class="btn cnm-u-minh-44 cnm-s-rad-8px cnm-u-font-semi cnm-s-ws-normal cnm-u-text-center cnm-s-lh-1p35 cnm-s-p-10px-14px cnm-s-maxw-100pct cnm-s-bs-border-box">
                                Try problem independently first &rarr;
                            </button>
                        </div>
                    <?php else: ?>
                        <p class="mini cnm-s-m-4px-0-0-0 cnm-u-color-muted cnm-s-fs-12px" id="cnm-parent-readonly-solution-notice">
                            Parent read-only view: practice actions are available only to the student.
                        </p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <!-- Cinema Focus Dimmer Backdrop & Exit Pill -->
            <div id="cnm-cinema-dimmer-backdrop" class="cnm-rcx-cinema-backdrop" aria-hidden="true"></div>
            <button type="button" id="cnm-cinema-exit-pill" class="cnm-rcx-cinema-exit-pill" aria-label="Exit Cinema Focus Mode">
                <span>🎭 Exit Cinema Mode</span>
                <span class="cnm-rcx-kbd cnm-s-ml-4px">F / Esc</span>
            </button>

            <?php
            $lpCoreDone = !empty($progress["completed"]) || ((int) ($progress["watch_percentage"] ?? 0) >= 80) || ((int) ($progress["progress_percent"] ?? 0) >= 80);
            $lpSupplementsDone = in_array((string) ($_GET["tab"] ?? ""), ["visuals", "formula-chart"], true);
            $lpCheckDone = !empty($checkpoint["active_attempt"]["status"]) && $checkpoint["active_attempt"]["status"] === "completed";
            ?>
            <div class="cnm-lesson-finish-bar" id="cnmLessonFinishBar" aria-label="Lesson completion progress">
                <div class="cnm-lesson-finish-step<?php echo $lpCoreDone ? " is-done" : ""; ?>" id="cnmFinishStepCore">
                    <span class="cnm-finish-dot" aria-hidden="true"><?php echo $lpCoreDone ? "&#10003;" : "1"; ?></span>
                    <span>1. Core Explanation</span>
                </div>
                <div class="cnm-lesson-finish-step<?php echo $lpSupplementsDone ? " is-done" : ""; ?>" id="cnmFinishStepVisuals">
                    <span class="cnm-finish-dot" aria-hidden="true"><?php echo $lpSupplementsDone ? "&#10003;" : "2"; ?></span>
                    <span>2. Visuals / Formulas</span>
                </div>
                <div class="cnm-lesson-finish-step<?php echo $lpCheckDone ? " is-done" : ""; ?>" id="cnmFinishStepCheck">
                    <span class="cnm-finish-dot" aria-hidden="true"><?php echo $lpCheckDone ? "&#10003;" : "3"; ?></span>
                    <span>3. First-Attempt Check</span>
                </div>
            </div>

            <?php if ($isSamplePlaceholderVideo && !empty($stream_url)): ?>
            <div id="cnm-placeholder-video-notice" role="note" class="cnm-s-mb-10px cnm-s-p-10px-14px cnm-s-rad-10px cnm-s-b-1px-solid-rgba-242-184-75-0p45 cnm-s-bg-rgba-242-184-75-0p1 cnm-s-c-text-primary-ink-primary cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-s-g-10px cnm-u-flex-wrap cnm-s-fs-13px cnm-s-lh-1p45">
                <span class="cnm-u-font-bold cnm-s-c-accent-gold-gold-text">Preview Placeholder &middot; Full HD Chapter Lecture Coming Soon</span>
                <span class="cnm-s-c-text-muted-ink-subtle cnm-s-fs-12px">A sample clip is loaded for player preview. Chapter notes, formulas, and checkpoints below are ready now.</span>
            </div>
            <?php endif; ?>

            <!-- Video Player Card -->
            <div class="card cnm-s-p-0 cnm-s-ov-hidden cnm-s-bg-black cnm-s-b-1px-solid-line" id="cnm-rcx-video-player-card">
                <!-- Dominant 16:9 Viewport -->
                <div id="cnm-video-container" class="cnm-video-container cnm-s-pos-relative" tabindex="0" role="region" aria-label="Video Player Viewport">
                    <video id="cnm-lms-video-element"
                        <?php if (!$isHlsStream): ?>src="<?php echo esc_url($stream_url ?? ''); ?>"<?php endif; ?>
                        data-stream-url="<?php echo esc_attr($stream_url ?? ''); ?>"
                        data-is-hls="<?php echo $isHlsStream ? '1' : '0'; ?>"
                        playsinline
                        preload="metadata"
                        aria-label="<?php echo esc_attr($lesson['title']); ?>"
                    >
                        <?php if ($isHlsStream): ?>
                            <source src="<?php echo esc_url($stream_url ?? ''); ?>" type="application/vnd.apple.mpegurl">
                        <?php endif; ?>
                        <?php if ($captionsUrl): ?>
                            <track kind="captions" src="<?php echo esc_url($captionsUrl); ?>" srclang="<?php echo esc_attr($lesson['captions']['srclang'] ?? 'en'); ?>" label="<?php echo esc_attr($lesson['captions']['label'] ?? 'English'); ?>" default>
                        <?php endif; ?>
                    </video>

                    <!-- Dynamic Anti-Piracy Moving Watermark Overlay -->
                    <div id="cnmVideoWatermark"
                         aria-hidden="true"
                         data-no-i18n="1"
                         data-watermark-interval-ms="18000" class="cnm-s-pos-absolute cnm-s-top-14px cnm-s-right-16px cnm-s-z-4 cnm-s-pe-none cnm-s-us-none cnm-s--webkit-user-select-none cnm-s-op-0p28 cnm-s-bg-rgba-7-14-27-0p55 cnm-s-c-text-ink-primary cnm-s-ff-ui-monospace-sfmono-regular-menlo-consol cnm-s-fs-11px cnm-u-font-semi cnm-s-ls-0p04em cnm-s-p-4px-10px cnm-s-rad-999px cnm-s-b-1px-solid-rgba-255-255-255-0p14 cnm-s-tr-top-0p6s-ease-left-0p6s-ease-right-0p6s">
                        <?php echo esc_html($watermarkBadgeText); ?>
                    </div>

                    <div id="cnm-rcx-hud-toast" class="cnm-rcx-hud-toast" role="status" aria-live="polite"></div>

                    <!-- Honest Video Unavailable State (Matches Approved Board 4) -->
                    <div id="cnm-video-unavailable-state" role="alert" data-video-state="<?php echo empty($stream_url) ? 'unavailable' : 'ready'; ?>" style="display: <?php echo empty($stream_url) ? 'flex' : 'none'; ?>; position: absolute; inset: 0; background: var(--cnm-lp-inset-bg, #070E1B); flex-direction: column; align-items: center; justify-content: center; padding: 20px; text-align: center; z-index: 5; overflow-y: auto;">
                        <div class="cnm-s-w-38px cnm-s-h-38px cnm-s-rad-50pct cnm-s-b-2px-solid-ink-soft cnm-s-c-text-ink-primary cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-u-font-bold cnm-u-mb-2 cnm-u-shrink-0">i</div>
                        <h3 id="cnm-video-unavailable-heading" class="cnm-s-m-0-0-4px-0 cnm-s-c-text-ink-primary cnm-s-fs-17px">Video could not be loaded.</h3>
                        <p id="cnm-video-unavailable-reason" class="mini cnm-u-hidden cnm-s-m-0-0-6px-0 cnm-s-c-gold-gold-text"></p>
                        <p id="cnm-video-unavailable-saved-pos" class="mini" style="display: <?php echo $hasKnownPosition ? 'block' : 'none'; ?>; margin: 0 0 12px 0; color: var(--cnm-lp-muted, #BBC7D8);">
                            Your saved position is <span id="cnm-unavailable-saved-pos"><?php echo esc_html(gmdate('i:s', $effectiveStartPos)); ?></span>.
                        </p>
                        <div class="cnm-u-flex cnm-s-g-10px cnm-u-flex-wrap cnm-u-justify-center cnm-u-mb-2">
                            <button type="button" id="cnm-btn-retry-video" class="btn primary cnm-u-minh-44 cnm-s-p-8px-16px">Retry video</button>
                            <a href="<?php echo esc_url($chapterReturnUrl); ?>" id="cnm-btn-return-chapter" class="btn cnm-u-minh-44 cnm-s-p-8px-16px">Return to chapter</a>
                        </div>
                        <button type="button" id="cnm-link-view-resources" class="btn text cnm-u-text-info cnm-s-fs-13px cnm-s-p-6px-10px cnm-u-minh-44">View available lesson resources &rarr;</button>
                    </div>
                </div>

                <!-- Controls Bar (Placed directly underneath, NEVER shrinks teaching area) -->
                <div class="cnm-player-controls-bar">
                    <!-- Scrubber Track -->
                    <div id="cnm-scrubber-track" class="cnm-scrubber-track" role="slider" aria-label="Seek video position" aria-valuemin="0" aria-valuemax="<?php echo esc_attr($duration); ?>" aria-valuenow="0" tabindex="0">
                        <div id="cnm-scrubber-fill" class="cnm-scrubber-fill cnm-s-w-0pct"></div>
                    </div>

                    <!-- Bottom Controls Row -->
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-s-g-10px cnm-u-flex-wrap">
                        <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap">
                            <button type="button" id="cnm-btn-toggle-play" class="cnm-ctrl-btn cnm-u-minh-44 cnm-s-p-6px-12px" aria-label="Play or pause video">
                                <span>▶ Play</span>
                            </button>
                            <button type="button" id="cnm-btn-mute" class="cnm-ctrl-btn cnm-u-minh-44 cnm-s-p-6px-10px" aria-label="Mute or unmute audio" aria-pressed="false">
                                <span id="cnm-mute-label">Audio</span>
                            </button>
                            <input type="range" id="cnm-volume-slider" min="0" max="1" step="0.05" value="1" aria-label="Volume" class="cnm-s-w-68px cnm-u-minh-44 cnm-s-acc-gold-gold cnm-u-cursor-pointer">
                            <span id="cnm-time-readout" data-duration-provisional="1" class="cnm-s-c-muted cnm-s-fs-12px cnm-s-ff-monospace">
                                00:00 / <?php echo esc_html($durationLabel); ?>
                            </span>
                        </div>

                        <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap">
                            <!-- Playback Speed Toggle -->
                            <button type="button" id="cnm-btn-speed" class="cnm-ctrl-btn cnm-u-minh-44 cnm-s-p-6px-10px" aria-label="Change playback speed" title="Click to cycle speed (0.75x to 2.0x)">
                                1.0x
                            </button>

                            <!-- Honest Captions Button (shown only if real track exists) -->
                            <button type="button" id="cnm-btn-captions" class="cnm-ctrl-btn" aria-pressed="<?php echo $captionsUrl ? 'true' : 'false'; ?>" style="display: <?php echo $captionsUrl ? 'inline-flex' : 'none'; ?>; min-height: 44px; padding: 6px 10px; color: <?php echo $captionsUrl ? '#F2B84B' : 'var(--muted)'; ?>;" aria-label="Toggle subtitles/captions">
                                CC
                            </button>

                            <!-- Fullscreen Button -->
                            <button type="button" id="cnm-btn-fullscreen" class="cnm-ctrl-btn cnm-u-minh-44 cnm-s-p-6px-10px" aria-label="Toggle Fullscreen">
                                Fullscreen
                            </button>

                            <!-- Completion Badge -->
                            <span id="cnm-completion-badge" class="tag <?php echo $isCompleted ? 'gold' : ''; ?>">
                                <?php echo $isCompleted ? '✓ Completed' : round($coveragePercent) . '% watched (Req: ' . $threshold . '%)'; ?>
                            </span>
                            <?php if (!$isCompleted && in_array($provenance, ['legacy_unvalidated', 'migrated_validated'], true) && $legacyProgress > 0): ?>
                                <span id="cnm-legacy-provenance-badge" class="tag cnm-s-bg-rgba-255-255-255-0p06 cnm-s-c-muted" title="Historical unvalidated progress: <?php echo esc_attr(round($legacyProgress)); ?>%">
                                    Legacy: <?php echo esc_html(round($legacyProgress)); ?>%
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Gen-Z Pro Playback Speed Pill Bar, Cinema Dimmer & Shortcuts HUD -->
                    <div class="cnm-rcx-video-hud-bar" id="cnm-pro-video-hud-bar" role="toolbar" aria-label="Pro playback speed and focus controls">
                        <div class="cnm-rcx-speed-pill-group" id="cnm-pro-speed-pill-bar" role="group" aria-label="Playback speed presets">
                            <span class="cnm-rcx-speed-pill-label">Speed</span>
                            <button type="button" class="cnm-rcx-speed-pill is-active" data-speed="1" aria-pressed="true">1x</button>
                            <button type="button" class="cnm-rcx-speed-pill" data-speed="1.25" aria-pressed="false">1.25x</button>
                            <button type="button" class="cnm-rcx-speed-pill" data-speed="1.5" aria-pressed="false">1.5x</button>
                            <button type="button" class="cnm-rcx-speed-pill" data-speed="1.75" aria-pressed="false">1.75x</button>
                            <button type="button" class="cnm-rcx-speed-pill" data-speed="2" aria-pressed="false">2x</button>
                        </div>
                        <div class="cnm-rcx-hud-actions">
                            <?php if (!$isParentReadOnly): ?>
                                <button type="button" id="cnmSendToRecallBtn" class="cnm-rcx-hud-btn cnm-rcx-hud-btn-recall" aria-expanded="false" aria-controls="cnmRecallBridgePopover" aria-label="Lock concept into Spaced Recall Queue">
                                    <span>🧠 + Spaced Recall</span>
                                </button>
                            <?php endif; ?>
                            <button type="button" id="cnm-btn-cinema-mode" class="cnm-rcx-hud-btn" aria-pressed="false" aria-label="Toggle Cinema Focus Dimmer Mode">
                                <span>🎭 Cinema Mode</span>
                            </button>
                            <button type="button" id="cnm-btn-shortcuts-hud" class="cnm-rcx-hud-btn" aria-expanded="false" aria-controls="cnm-shortcuts-hud-popover" aria-label="Toggle keyboard shortcuts guide">
                                <span>⌨️ Shortcuts</span>
                            </button>
                            <div id="cnm-shortcuts-hud-popover" class="cnm-rcx-shortcuts-popover" role="dialog" aria-label="Keyboard shortcuts" hidden>
                                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-2">
                                    <strong class="cnm-s-fs-13px cnm-s-c-gold-gold-text cnm-s-ls-0p04em cnm-s-tt-uppercase">⚡ Pro Study Shortcuts</strong>
                                    <button type="button" id="cnm-btn-close-shortcuts-hud" class="btn text cnm-s-minh-32px cnm-s-minw-32px cnm-s-p-2px-8px cnm-s-c-muted-ink-subtle cnm-s-fs-13px" aria-label="Close shortcuts guide">&times;</button>
                                </div>
                                <div class="cnm-rcx-shortcut-row">
                                    <span>Play / Pause lecture</span>
                                    <kbd class="cnm-rcx-kbd">Space</kbd>
                                </div>
                                <div class="cnm-rcx-shortcut-row">
                                    <span>Rewind / Skip 10s</span>
                                    <span><kbd class="cnm-rcx-kbd">J</kbd> / <kbd class="cnm-rcx-kbd">L</kbd></span>
                                </div>
                                <div class="cnm-rcx-shortcut-row">
                                    <span>Cycle Pro Speed (1x–2x)</span>
                                    <kbd class="cnm-rcx-kbd">S</kbd>
                                </div>
                                <div class="cnm-rcx-shortcut-row">
                                    <span>Save Timestamp Bookmark</span>
                                    <kbd class="cnm-rcx-kbd">B</kbd>
                                </div>
                                <div class="cnm-rcx-shortcut-row">
                                    <span>Cinema Focus Dimmer</span>
                                    <kbd class="cnm-rcx-kbd">F</kbd>
                                </div>
                                <p class="mini cnm-s-m-8px-0-0 cnm-s-fs-11px cnm-s-c-muted-ink-subtle cnm-u-leading-14">
                                    Shortcuts auto-pause whenever you type inside notes, doubts, or search fields.
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- Udemy-Style Chapter Engagement & Resources Bar -->
                    <div class="cnm-udemy-chapter-bar cnm-s-bg-grad-155deg-rgba-17-26-43-0p96-0pct-rgba cnm-s-b-1px-solid-rgba-242-184-75-0p35 cnm-s-rad-12px cnm-s-p-12px-14px cnm-u-mt-3 cnm-u-flex cnm-u-flex-col cnm-s-g-10px cnm-s-bs-border-box" id="cnm-udemy-chapter-engagement-bar" role="region" aria-label="Chapter Engagement and Resources Bar">
                        <div class="cnm-udemy-chapter-bar-top cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-s-g-10px cnm-u-flex-wrap">
                            <div class="cnm-udemy-weightage-cluster cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap">
                                <span class="cnm-s-fs-11px cnm-s-fw-800 cnm-s-ls-0p05em cnm-s-tt-uppercase cnm-s-c-muted-ink-subtle">Chapter Engagement &amp; Resources</span>
                                <?php if (!empty($chapterWeightageInfo['weightage_available'])): ?>
                                    <span class="cnm-rcx-roi-badge" id="cnm-chapter-bar-weightage-badge">
                                        <span>Weightage: ~<?php echo esc_html($chapterWeightageInfo['weightage_label']); ?></span>
                                    </span>
                                    <?php if (!empty($chapterWeightageInfo['yield_short'])): ?>
                                        <span class="cnm-rcx-roi-badge <?php echo ($chapterWeightageInfo['yield_tier'] ?? '') === 'HIGH_YIELD' ? 'is-emerald' : 'is-cyan'; ?>" id="cnm-chapter-bar-yield-badge">
                                            <span><?php echo esc_html($chapterWeightageInfo['yield_short']); ?></span>
                                        </span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="cnm-rcx-roi-badge is-cyan" id="cnm-chapter-bar-weightage-badge">
                                        <span>Core Syllabus Chapter</span>
                                    </span>
                                <?php endif; ?>
                            </div>

                            <div class="cnm-udemy-engagement-actions cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap">
                                <button type="button"
                                        id="cnm-btn-udemy-bookmark-chapter"
                                        class="btn cnm-u-minh-44 cnm-s-minw-44px cnm-s-p-8px-14px cnm-s-rad-8px cnm-s-bg-rgba-242-184-75-0p14 cnm-s-b-1px-solid-rgba-242-184-75-0p48 cnm-s-c-gold-gold-text cnm-u-font-bold cnm-u-iflex cnm-u-items-center cnm-s-g-6px"
                                       
                                        aria-label="Bookmark Chapter or Timestamp">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/></svg>
                                    <span>Bookmark Chapter / Timestamp</span>
                                </button>
                                <button type="button"
                                        id="cnm-btn-udemy-ask-doubt-chapter"
                                        class="btn cnm-u-minh-44 cnm-s-minw-44px cnm-s-p-8px-14px cnm-s-rad-8px cnm-s-bg-rgba-56-189-248-0p14 cnm-s-b-1px-solid-rgba-56-189-248-0p48 cnm-u-text-info cnm-u-font-bold cnm-u-iflex cnm-u-items-center cnm-s-g-6px"
                                       
                                        aria-label="Ask a Doubt on this Chapter">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                                    <span>Ask a Doubt on this Chapter</span>
                                </button>
                            </div>
                        </div>

                        <!-- Udemy-Style Chapter Content Pills -->
                        <div class="cnm-udemy-resource-pills-row cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap cnm-s-pt-8px cnm-s-bt-1px-solid-rgba-255-255-255-0p08" id="cnm-udemy-chapter-content-pills" role="navigation" aria-label="Jump to Chapter Content Resources">
                            <button type="button"
                                    class="btn cnm-udemy-content-pill is-active cnm-u-minh-44 cnm-s-minw-44px cnm-s-p-6px-12px cnm-s-rad-999px cnm-s-fs-12px cnm-u-font-semi cnm-u-iflex cnm-u-items-center cnm-s-g-6px"
                                    data-jump-resource="video"
                                   >
                                <span>Video Lecture</span>
                                <span class="tag gold cnm-u-text-10 cnm-s-p-1px-6px"><?php echo esc_html($durationLabel); ?></span>
                            </button>
                            <button type="button"
                                    class="btn cnm-udemy-content-pill cnm-u-minh-44 cnm-s-minw-44px cnm-s-p-6px-12px cnm-s-rad-999px cnm-s-fs-12px cnm-u-font-semi cnm-u-iflex cnm-u-items-center cnm-s-g-6px"
                                    data-jump-resource="handbook"
                                   >
                                <span>PDF / Handbook</span>
                                <?php if ($hasPdfOrHandbook): ?>
                                    <span class="tag gold cnm-u-text-10 cnm-s-p-1px-6px"><?php echo $handbookSectionsCount > 0 ? (int) $handbookSectionsCount : 'PDF'; ?></span>
                                <?php endif; ?>
                            </button>
                            <button type="button"
                                    class="btn cnm-udemy-content-pill cnm-u-minh-44 cnm-s-minw-44px cnm-s-p-6px-12px cnm-s-rad-999px cnm-s-fs-12px cnm-u-font-semi cnm-u-iflex cnm-u-items-center cnm-s-g-6px"
                                    data-jump-resource="formula-chart"
                                   >
                                <span>Formula Cards</span>
                                <?php if ($formulaCardsCount > 0): ?>
                                    <span class="tag gold cnm-u-text-10 cnm-s-p-1px-6px"><?php echo (int) $formulaCardsCount; ?></span>
                                <?php endif; ?>
                            </button>
                            <button type="button"
                                    class="btn cnm-udemy-content-pill cnm-u-minh-44 cnm-s-minw-44px cnm-s-p-6px-12px cnm-s-rad-999px cnm-s-fs-12px cnm-u-font-semi cnm-u-iflex cnm-u-items-center cnm-s-g-6px"
                                    data-jump-resource="checkpoint"
                                   >
                                <span>Concept Check Quiz</span>
                                <?php if ($checkpointQuestionsCount > 0): ?>
                                    <span class="tag gold cnm-u-text-10 cnm-s-p-1px-6px"><?php echo (int) $checkpointQuestionsCount; ?> Q</span>
                                <?php endif; ?>
                            </button>
                            <button type="button"
                                    class="btn cnm-udemy-content-pill cnm-u-minh-44 cnm-s-minw-44px cnm-s-p-6px-12px cnm-s-rad-999px cnm-s-fs-12px cnm-u-font-semi cnm-u-iflex cnm-u-items-center cnm-s-g-6px"
                                    data-jump-resource="practice-exercise"
                                    data-practice-href="<?php echo esc_url($hasLinkedPractice ? $attemptHandoffHref : ''); ?>"
                                   >
                                <span>Practice Exercise</span>
                                <?php if ($hasLinkedPractice || !empty($chapterExercisesList)): ?>
                                    <span class="tag gold cnm-u-text-10 cnm-s-p-1px-6px">Ready</span>
                                <?php endif; ?>
                            </button>
                        </div>
                    </div>

                    <!-- Saved Moments & Contextual Doubt Actions Row -->
                    <div class="cnm-saved-moments-section">
                        <button type="button" id="cnm-btn-add-to-plan" class="cnm-ctrl-btn cnm-s-bc-rgba-242-184-75-0p4 cnm-s-c-gold cnm-u-minh-44 cnm-s-g-6px" aria-label="Schedule this lesson into your weekly plan">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                            <span>+ Add to plan</span>
                        </button>
                        <span id="cnm-plan-save-status" class="mini cnm-u-hidden cnm-s-c-gold cnm-s-mr-4px"></span>
                        <button type="button" id="cnm-btn-save-moment" class="cnm-ctrl-btn cnm-s-bc-rgba-242-184-75-0p4 cnm-s-c-gold cnm-u-minh-44 cnm-s-g-6px" aria-label="Bookmark current video timestamp">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/></svg>
                            <span>Save Moment</span>
                        </button>
                        <button type="button" id="cnm-btn-ask-moment" class="cnm-ctrl-btn cnm-s-bc-rgba-56-189-248-0p45 cnm-u-text-info cnm-u-minh-44 cnm-s-g-6px" aria-label="Ask a doubt about this exact moment">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                            <span>Ask about this moment</span>
                        </button>
                        <button type="button" id="cnm-btn-open-reconnect-drawer" class="cnm-ctrl-btn cnm-u-minh-44 cnm-s-g-6px" aria-label="Open Saved Moments and Doubts drawer" aria-expanded="false" aria-controls="cnm-reconnect-drawer">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>
                            <span>Saved &amp; Doubts (<span id="cnm-drawer-total-count"><?php echo count($lessonBookmarks) + count($doubts) + count($doubtDrafts); ?></span>)</span>
                        </button>
                        <span id="cnm-moment-save-status" class="mini cnm-u-hidden cnm-s-c-gold cnm-s-mr-4px"></span>
                        <div id="cnm-saved-moments-list" class="cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap">
                            <?php foreach ($lessonBookmarks as $bm): 
                                $bmRefType = (string) ($bm['reference_type'] ?? 'video_moment');
                                if ($bmRefType !== 'video_moment') {
                                    continue;
                                }
                                $bmTs = (int) ($bm['timestamp_seconds'] ?? 0);
                                $bmTitle = !empty($bm['title']) ? $bm['title'] : sprintf('Moment at %02d:%02d', floor($bmTs / 60), $bmTs % 60);
                                $bmId = (int) ($bm['id'] ?? 0);
                            ?>
                                <div class="cnm-moment-chip" data-bookmark-id="<?php echo esc_attr($bmId); ?>" data-timestamp="<?php echo esc_attr($bmTs); ?>" role="group" aria-label="Saved moment at <?php echo esc_attr(gmdate('i:s', $bmTs)); ?>">
                                    <button type="button" class="cnm-moment-jump-btn" data-timestamp="<?php echo esc_attr($bmTs); ?>" aria-label="Jump to moment at <?php echo esc_attr(gmdate('i:s', $bmTs) . ': ' . $bmTitle); ?>">
                                        <span><?php echo esc_html(gmdate('i:s', $bmTs)); ?></span> <span class="cnm-moment-title"><?php echo esc_html($bmTitle); ?></span>
                                    </button>
                                    <button type="button" class="cnm-moment-del-btn" data-del-id="<?php echo esc_attr($bmId); ?>" aria-label="Remove moment at <?php echo esc_attr(gmdate('i:s', $bmTs)); ?>" title="Remove moment">✕</button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Playback Status Alerts -->
                    <div id="cnm-playback-status" role="status" aria-live="polite" class="mini cnm-u-hidden cnm-u-mt-2 cnm-u-text-gold"></div>
                    <div id="cnm-duration-discrepancy-note" role="note" data-duration-mismatch="0" class="mini cnm-u-hidden cnm-s-mt-6px cnm-s-c-muted-ink-subtle cnm-s-fs-12px cnm-s-lh-1p45"></div>
                    <?php if ($isReinforce && !empty($stream_url) && !empty($mediaPlaceholder)): ?>
                        <div id="cnm-reinforce-media-placeholder" role="note" class="cnm-u-mt-2 cnm-s-p-10px-12px cnm-s-b-1px-dashed-gold-text cnm-s-rad-8px cnm-u-text-gold cnm-s-fs-12px cnm-s-lh-1p5">
                            <strong>Placeholder clip:</strong> this site is still serving a local placeholder video, not the real animated problem-solving walkthrough. The real lecture has not been delivered yet.
                        </div>
                    <?php endif; ?>
                    <?php if (empty($stream_url)): ?>
                        <?php if ($isReinforce): ?>
                            <div id="cnm-reinforce-media-gap" role="note" class="cnm-u-mt-2 cnm-s-p-10px-12px cnm-s-b-1px-dashed-gold-text cnm-s-rad-8px cnm-u-text-gold cnm-s-fs-12px cnm-s-lh-1p5">
                                <strong>Content gap:</strong> the animated problem-solving lecture for this lesson has not been uploaded yet. You can still attempt the practice questions, but no walkthrough is available and progress cannot be recorded. A PDF is supplementary and does not replace the lecture.
                            </div>
                        <?php else: ?>
                            <div class="mini cnm-u-mt-2 cnm-u-text-gold">No video stream is configured for this lesson. Progress cannot be recorded.</div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>

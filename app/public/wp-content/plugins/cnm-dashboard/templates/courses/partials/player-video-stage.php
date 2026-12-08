<?php
/**
 * Lesson Player Partial — Video Stage, HLS/Watermark Viewport, Controls, Stepper & Engagement Bar
 */
?>
            <?php if ($isReinforce && $practiceEntry === 'solution'): ?>
                <div class="card cnm-u-mb-4 cnm-u-x872b66 cnm-u-xfcd72f cnm-u-x1d1c39 cnm-u-x41655f" id="cnm-reinforce-solution-entry-banner">
                    <div class="eyebrow cnm-u-x3c372a cnm-u-xe9e0e4 cnm-u-x4342a5 cnm-u-xbd092b cnm-u-mb-1 cnm-u-font-bold">WORKED SOLUTION ENTRY</div>
                    <strong class="cnm-u-block cnm-u-x2f0799 cnm-u-xf11276 cnm-u-x4feedf">
                        Worked solution entry: You opened this REINFORCE lesson via the worked solution route.
                    </strong>
                    <p class="mini cnm-u-x2d71c3 cnm-u-x614935 cnm-u-xeefff2 cnm-u-xc09af2">
                        Viewing the worked solution is recorded separately from independent problem-solving.
                    </p>
                    <?php if (!empty($practice['first_attempt_summary']) && !empty($practice['first_attempt_summary']['attempted'])): ?>
                        <div id="cnm-preserved-independent-attempt-notice" class="mini cnm-u-mb-3 cnm-u-x966836 cnm-u-x410e58 cnm-u-x0d778c cnm-u-x76ed9a cnm-u-xee0034">
                            Your earlier first attempt (<?php echo (int) ($practice['first_attempt_summary']['independently_solved'] ?? 0); ?> of <?php echo (int) ($practice['first_attempt_summary']['total_questions'] ?? 0); ?> solved independently) is preserved as a separate record and will not be overwritten.
                        </div>
                    <?php endif; ?>
                    <?php if (empty($isParentViewer)): ?>
                        <div class="cnm-u-flex cnm-u-xa6798b cnm-u-flex-wrap">
                            <button type="button" id="cnm-btn-solution-entry-reveal" class="btn primary cnm-u-minh-44 cnm-u-x76ed9a cnm-u-font-semi cnm-u-xa9946d cnm-u-text-center cnm-u-xc86ad6 cnm-u-x8ebf6e cnm-u-xeef7ea cnm-u-x9da40e">
                                Reveal worked solution (recorded as solution viewed)
                            </button>
                            <button type="button" id="cnm-btn-solution-entry-try-first" class="btn cnm-u-minh-44 cnm-u-x76ed9a cnm-u-font-semi cnm-u-xa9946d cnm-u-text-center cnm-u-xc86ad6 cnm-u-x8ebf6e cnm-u-xeef7ea cnm-u-x9da40e">
                                Try problem independently first &rarr;
                            </button>
                        </div>
                    <?php else: ?>
                        <p class="mini cnm-u-xbd940d cnm-u-x648508 cnm-u-x7a4594" id="cnm-parent-readonly-solution-notice">
                            Parent read-only view: practice actions are available only to the student.
                        </p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <!-- Cinema Focus Dimmer Backdrop & Exit Pill -->
            <div id="cnm-cinema-dimmer-backdrop" class="cnm-rcx-cinema-backdrop" aria-hidden="true"></div>
            <button type="button" id="cnm-cinema-exit-pill" class="cnm-rcx-cinema-exit-pill" aria-label="Exit Cinema Focus Mode">
                <span>🎭 Exit Cinema Mode</span>
                <span class="cnm-rcx-kbd cnm-u-x67e159">F / Esc</span>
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
            <div id="cnm-placeholder-video-notice" role="note" class="cnm-u-x2d98ad cnm-u-x8ebf6e cnm-u-x420aab cnm-u-xe35ed5 cnm-u-x21b4de cnm-u-xfedfd8 cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-xa6798b cnm-u-flex-wrap cnm-u-xeefff2 cnm-u-xda9c52">
                <span class="cnm-u-font-bold cnm-u-x5011ba">Preview Placeholder &middot; Full HD Chapter Lecture Coming Soon</span>
                <span class="cnm-u-x9f4ac9 cnm-u-x7a4594">A sample clip is loaded for player preview. Chapter notes, formulas, and checkpoints below are ready now.</span>
            </div>
            <?php endif; ?>

            <!-- Video Player Card -->
            <div class="card cnm-u-xbcb0a0 cnm-u-x9e7cc8 cnm-u-x58db52 cnm-u-xbc7412" id="cnm-rcx-video-player-card">
                <!-- Dominant 16:9 Viewport -->
                <div id="cnm-video-container" class="cnm-video-container cnm-u-x50666a" tabindex="0" role="region" aria-label="Video Player Viewport">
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
                         data-watermark-interval-ms="18000" class="cnm-u-x9eb582 cnm-u-x718db1 cnm-u-xf756f8 cnm-u-xc8905c cnm-u-x8a3031 cnm-u-xc6b099 cnm-u-x7de162 cnm-u-x5e5781 cnm-u-x75e010 cnm-u-x2f0799 cnm-u-x55025f cnm-u-xe9e0e4 cnm-u-font-semi cnm-u-xbe57a0 cnm-u-x348ff7 cnm-u-x84b5b1 cnm-u-xbdfdc5 cnm-u-x22dedb">
                        <?php echo esc_html($watermarkBadgeText); ?>
                    </div>

                    <div id="cnm-rcx-hud-toast" class="cnm-rcx-hud-toast" role="status" aria-live="polite"></div>

                    <!-- Honest Video Unavailable State (Matches Approved Board 4) -->
                    <div id="cnm-video-unavailable-state" role="alert" data-video-state="<?php echo empty($stream_url) ? 'unavailable' : 'ready'; ?>" style="display: <?php echo empty($stream_url) ? 'flex' : 'none'; ?>; position: absolute; inset: 0; background: var(--cnm-lp-inset-bg, #070E1B); flex-direction: column; align-items: center; justify-content: center; padding: 20px; text-align: center; z-index: 5; overflow-y: auto;">
                        <div class="cnm-u-xef5b6f cnm-u-x9f2af7 cnm-u-x30e897 cnm-u-x223d0b cnm-u-x2f0799 cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-u-font-bold cnm-u-mb-2 cnm-u-xc2bafe">i</div>
                        <h3 id="cnm-video-unavailable-heading" class="cnm-u-xa238d6 cnm-u-x2f0799 cnm-u-x364996">Video could not be loaded.</h3>
                        <p id="cnm-video-unavailable-reason" class="mini cnm-u-hidden cnm-u-x98fa46 cnm-u-xce94de"></p>
                        <p id="cnm-video-unavailable-saved-pos" class="mini" style="display: <?php echo $hasKnownPosition ? 'block' : 'none'; ?>; margin: 0 0 12px 0; color: var(--cnm-lp-muted, #BBC7D8);">
                            Your saved position is <span id="cnm-unavailable-saved-pos"><?php echo esc_html(gmdate('i:s', $effectiveStartPos)); ?></span>.
                        </p>
                        <div class="cnm-u-flex cnm-u-xa6798b cnm-u-flex-wrap cnm-u-justify-center cnm-u-mb-2">
                            <button type="button" id="cnm-btn-retry-video" class="btn primary cnm-u-minh-44 cnm-u-x398bc3">Retry video</button>
                            <a href="<?php echo esc_url($chapterReturnUrl); ?>" id="cnm-btn-return-chapter" class="btn cnm-u-minh-44 cnm-u-x398bc3">Return to chapter</a>
                        </div>
                        <button type="button" id="cnm-link-view-resources" class="btn text cnm-u-x984182 cnm-u-xeefff2 cnm-u-x5d9a1b cnm-u-minh-44">View available lesson resources &rarr;</button>
                    </div>
                </div>

                <!-- Controls Bar (Placed directly underneath, NEVER shrinks teaching area) -->
                <div class="cnm-player-controls-bar">
                    <!-- Scrubber Track -->
                    <div id="cnm-scrubber-track" class="cnm-scrubber-track" role="slider" aria-label="Seek video position" aria-valuemin="0" aria-valuemax="<?php echo esc_attr($duration); ?>" aria-valuenow="0" tabindex="0">
                        <div id="cnm-scrubber-fill" class="cnm-scrubber-fill cnm-u-xa8a534"></div>
                    </div>

                    <!-- Bottom Controls Row -->
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-xa6798b cnm-u-flex-wrap">
                        <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap">
                            <button type="button" id="cnm-btn-toggle-play" class="cnm-ctrl-btn cnm-u-minh-44 cnm-u-xd11d5c" aria-label="Play or pause video">
                                <span>▶ Play</span>
                            </button>
                            <button type="button" id="cnm-btn-mute" class="cnm-ctrl-btn cnm-u-minh-44 cnm-u-x5d9a1b" aria-label="Mute or unmute audio" aria-pressed="false">
                                <span id="cnm-mute-label">Audio</span>
                            </button>
                            <input type="range" id="cnm-volume-slider" min="0" max="1" step="0.05" value="1" aria-label="Volume" class="cnm-u-xa553e4 cnm-u-minh-44 cnm-u-xdc08ca cnm-u-x8410c9">
                            <span id="cnm-time-readout" data-duration-provisional="1" class="cnm-u-x3b2ea3 cnm-u-x7a4594 cnm-u-xa93517">
                                00:00 / <?php echo esc_html($durationLabel); ?>
                            </span>
                        </div>

                        <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap">
                            <!-- Playback Speed Toggle -->
                            <button type="button" id="cnm-btn-speed" class="cnm-ctrl-btn cnm-u-minh-44 cnm-u-x5d9a1b" aria-label="Change playback speed" title="Click to cycle speed (0.75x to 2.0x)">
                                1.0x
                            </button>

                            <!-- Honest Captions Button (shown only if real track exists) -->
                            <button type="button" id="cnm-btn-captions" class="cnm-ctrl-btn" aria-pressed="<?php echo $captionsUrl ? 'true' : 'false'; ?>" style="display: <?php echo $captionsUrl ? 'inline-flex' : 'none'; ?>; min-height: 44px; padding: 6px 10px; color: <?php echo $captionsUrl ? '#F2B84B' : 'var(--muted)'; ?>;" aria-label="Toggle subtitles/captions">
                                CC
                            </button>

                            <!-- Fullscreen Button -->
                            <button type="button" id="cnm-btn-fullscreen" class="cnm-ctrl-btn cnm-u-minh-44 cnm-u-x5d9a1b" aria-label="Toggle Fullscreen">
                                Fullscreen
                            </button>

                            <!-- Completion Badge -->
                            <span id="cnm-completion-badge" class="tag <?php echo $isCompleted ? 'gold' : ''; ?>">
                                <?php echo $isCompleted ? '✓ Completed' : round($coveragePercent) . '% watched (Req: ' . $threshold . '%)'; ?>
                            </span>
                            <?php if (!$isCompleted && in_array($provenance, ['legacy_unvalidated', 'migrated_validated'], true) && $legacyProgress > 0): ?>
                                <span id="cnm-legacy-provenance-badge" class="tag cnm-u-x99cb54 cnm-u-x3b2ea3" title="Historical unvalidated progress: <?php echo esc_attr(round($legacyProgress)); ?>%">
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
                                    <strong class="cnm-u-xeefff2 cnm-u-xce94de cnm-u-xbe57a0 cnm-u-x4342a5">⚡ Pro Study Shortcuts</strong>
                                    <button type="button" id="cnm-btn-close-shortcuts-hud" class="btn text cnm-u-x11fcc6 cnm-u-x7c48a2 cnm-u-xebf01a cnm-u-xbf045a cnm-u-xeefff2" aria-label="Close shortcuts guide">&times;</button>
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
                                <p class="mini cnm-u-xffbfcc cnm-u-xe9e0e4 cnm-u-xbf045a cnm-u-x0c84f6">
                                    Shortcuts auto-pause whenever you type inside notes, doubts, or search fields.
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- Udemy-Style Chapter Engagement & Resources Bar -->
                    <div class="cnm-udemy-chapter-bar cnm-u-x1b51c8 cnm-u-xe4a847 cnm-u-xf9fa07 cnm-u-x3ba727 cnm-u-mt-3 cnm-u-flex cnm-u-flex-col cnm-u-xa6798b cnm-u-x9da40e" id="cnm-udemy-chapter-engagement-bar" role="region" aria-label="Chapter Engagement and Resources Bar">
                        <div class="cnm-udemy-chapter-bar-top cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-xa6798b cnm-u-flex-wrap">
                            <div class="cnm-udemy-weightage-cluster cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap">
                                <span class="cnm-u-xe9e0e4 cnm-u-x6b1af0 cnm-u-xbd092b cnm-u-x4342a5 cnm-u-xbf045a">Chapter Engagement &amp; Resources</span>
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
                                        class="btn cnm-u-minh-44 cnm-u-x121dd7 cnm-u-x4d580a cnm-u-x76ed9a cnm-u-x4e575d cnm-u-x3de754 cnm-u-xce94de cnm-u-font-bold cnm-u-iflex cnm-u-items-center cnm-u-x63af93"
                                       
                                        aria-label="Bookmark Chapter or Timestamp">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/></svg>
                                    <span>Bookmark Chapter / Timestamp</span>
                                </button>
                                <button type="button"
                                        id="cnm-btn-udemy-ask-doubt-chapter"
                                        class="btn cnm-u-minh-44 cnm-u-x121dd7 cnm-u-x4d580a cnm-u-x76ed9a cnm-u-xaf5f7c cnm-u-x4f85f9 cnm-u-x984182 cnm-u-font-bold cnm-u-iflex cnm-u-items-center cnm-u-x63af93"
                                       
                                        aria-label="Ask a Doubt on this Chapter">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                                    <span>Ask a Doubt on this Chapter</span>
                                </button>
                            </div>
                        </div>

                        <!-- Udemy-Style Chapter Content Pills -->
                        <div class="cnm-udemy-resource-pills-row cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap cnm-u-xd8852e cnm-u-x26a139" id="cnm-udemy-chapter-content-pills" role="navigation" aria-label="Jump to Chapter Content Resources">
                            <button type="button"
                                    class="btn cnm-udemy-content-pill is-active cnm-u-minh-44 cnm-u-x121dd7 cnm-u-xd11d5c cnm-u-x84b5b1 cnm-u-x7a4594 cnm-u-font-semi cnm-u-iflex cnm-u-items-center cnm-u-x63af93"
                                    data-jump-resource="video"
                                   >
                                <span>Video Lecture</span>
                                <span class="tag gold cnm-u-xcdc34a cnm-u-x7e80e0"><?php echo esc_html($durationLabel); ?></span>
                            </button>
                            <button type="button"
                                    class="btn cnm-udemy-content-pill cnm-u-minh-44 cnm-u-x121dd7 cnm-u-xd11d5c cnm-u-x84b5b1 cnm-u-x7a4594 cnm-u-font-semi cnm-u-iflex cnm-u-items-center cnm-u-x63af93"
                                    data-jump-resource="handbook"
                                   >
                                <span>PDF / Handbook</span>
                                <?php if ($hasPdfOrHandbook): ?>
                                    <span class="tag gold cnm-u-xcdc34a cnm-u-x7e80e0"><?php echo $handbookSectionsCount > 0 ? (int) $handbookSectionsCount : 'PDF'; ?></span>
                                <?php endif; ?>
                            </button>
                            <button type="button"
                                    class="btn cnm-udemy-content-pill cnm-u-minh-44 cnm-u-x121dd7 cnm-u-xd11d5c cnm-u-x84b5b1 cnm-u-x7a4594 cnm-u-font-semi cnm-u-iflex cnm-u-items-center cnm-u-x63af93"
                                    data-jump-resource="formula-chart"
                                   >
                                <span>Formula Cards</span>
                                <?php if ($formulaCardsCount > 0): ?>
                                    <span class="tag gold cnm-u-xcdc34a cnm-u-x7e80e0"><?php echo (int) $formulaCardsCount; ?></span>
                                <?php endif; ?>
                            </button>
                            <button type="button"
                                    class="btn cnm-udemy-content-pill cnm-u-minh-44 cnm-u-x121dd7 cnm-u-xd11d5c cnm-u-x84b5b1 cnm-u-x7a4594 cnm-u-font-semi cnm-u-iflex cnm-u-items-center cnm-u-x63af93"
                                    data-jump-resource="checkpoint"
                                   >
                                <span>Concept Check Quiz</span>
                                <?php if ($checkpointQuestionsCount > 0): ?>
                                    <span class="tag gold cnm-u-xcdc34a cnm-u-x7e80e0"><?php echo (int) $checkpointQuestionsCount; ?> Q</span>
                                <?php endif; ?>
                            </button>
                            <button type="button"
                                    class="btn cnm-udemy-content-pill cnm-u-minh-44 cnm-u-x121dd7 cnm-u-xd11d5c cnm-u-x84b5b1 cnm-u-x7a4594 cnm-u-font-semi cnm-u-iflex cnm-u-items-center cnm-u-x63af93"
                                    data-jump-resource="practice-exercise"
                                    data-practice-href="<?php echo esc_url($hasLinkedPractice ? $attemptHandoffHref : ''); ?>"
                                   >
                                <span>Practice Exercise</span>
                                <?php if ($hasLinkedPractice || !empty($chapterExercisesList)): ?>
                                    <span class="tag gold cnm-u-xcdc34a cnm-u-x7e80e0">Ready</span>
                                <?php endif; ?>
                            </button>
                        </div>
                    </div>

                    <!-- Saved Moments & Contextual Doubt Actions Row -->
                    <div class="cnm-saved-moments-section">
                        <button type="button" id="cnm-btn-add-to-plan" class="cnm-ctrl-btn cnm-u-x1f40ee cnm-u-x3c372a cnm-u-minh-44 cnm-u-x63af93" aria-label="Schedule this lesson into your weekly plan">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                            <span>+ Add to plan</span>
                        </button>
                        <span id="cnm-plan-save-status" class="mini cnm-u-hidden cnm-u-x3c372a cnm-u-x043e24"></span>
                        <button type="button" id="cnm-btn-save-moment" class="cnm-ctrl-btn cnm-u-x1f40ee cnm-u-x3c372a cnm-u-minh-44 cnm-u-x63af93" aria-label="Bookmark current video timestamp">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/></svg>
                            <span>Save Moment</span>
                        </button>
                        <button type="button" id="cnm-btn-ask-moment" class="cnm-ctrl-btn cnm-u-x89c357 cnm-u-x984182 cnm-u-minh-44 cnm-u-x63af93" aria-label="Ask a doubt about this exact moment">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                            <span>Ask about this moment</span>
                        </button>
                        <button type="button" id="cnm-btn-open-reconnect-drawer" class="cnm-ctrl-btn cnm-u-minh-44 cnm-u-x63af93" aria-label="Open Saved Moments and Doubts drawer" aria-expanded="false" aria-controls="cnm-reconnect-drawer">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>
                            <span>Saved &amp; Doubts (<span id="cnm-drawer-total-count"><?php echo count($lessonBookmarks) + count($doubts) + count($doubtDrafts); ?></span>)</span>
                        </button>
                        <span id="cnm-moment-save-status" class="mini cnm-u-hidden cnm-u-x3c372a cnm-u-x043e24"></span>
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
                    <div id="cnm-playback-status" role="status" aria-live="polite" class="mini cnm-u-hidden cnm-u-mt-2 cnm-u-x4b9ce8"></div>
                    <div id="cnm-duration-discrepancy-note" role="note" data-duration-mismatch="0" class="mini cnm-u-hidden cnm-u-x082f6e cnm-u-xbf045a cnm-u-x7a4594 cnm-u-xda9c52"></div>
                    <?php if ($isReinforce && !empty($stream_url) && !empty($mediaPlaceholder)): ?>
                        <div id="cnm-reinforce-media-placeholder" role="note" class="cnm-u-mt-2 cnm-u-x96bfe9 cnm-u-xd0aead cnm-u-x76ed9a cnm-u-x4b9ce8 cnm-u-x7a4594 cnm-u-xc09af2">
                            <strong>Placeholder clip:</strong> this site is still serving a local placeholder video, not the real animated problem-solving walkthrough. The real lecture has not been delivered yet.
                        </div>
                    <?php endif; ?>
                    <?php if (empty($stream_url)): ?>
                        <?php if ($isReinforce): ?>
                            <div id="cnm-reinforce-media-gap" role="note" class="cnm-u-mt-2 cnm-u-x96bfe9 cnm-u-xd0aead cnm-u-x76ed9a cnm-u-x4b9ce8 cnm-u-x7a4594 cnm-u-xc09af2">
                                <strong>Content gap:</strong> the animated problem-solving lecture for this lesson has not been uploaded yet. You can still attempt the practice questions, but no walkthrough is available and progress cannot be recorded. A PDF is supplementary and does not replace the lecture.
                            </div>
                        <?php else: ?>
                            <div class="mini cnm-u-mt-2 cnm-u-x4b9ce8">No video stream is configured for this lesson. Progress cannot be recorded.</div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>

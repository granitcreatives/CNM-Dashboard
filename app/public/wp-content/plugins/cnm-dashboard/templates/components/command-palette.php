<?php
/**
 * Component: Universal Command Palette (Ctrl+K / Cmd+K)
 *
 * Ultra-premium spotlight command palette for CNM System Labs.
 * Enables instant keyboard-driven jump to programs, high-utility actions, and curriculum.
 *
 * @var \CNM\Dashboard\DTOs\DashboardDTO|object|null $dto
 */

if (!defined('ABSPATH')) {
    exit;
}

$paletteJsHandle = 'cnm-command-palette';

// Observer / read-only detection (parents and admin previews never write student state from the palette)
$cpCurrentUserId = (int) get_current_user_id();
$cpTargetStudentId = (is_object($dto ?? null) && isset($dto->studentId)) ? (int) $dto->studentId : 0;
if ($cpTargetStudentId <= 0) {
    $cpTargetStudentId = $cpCurrentUserId;
}
$cpUser = function_exists('wp_get_current_user') ? wp_get_current_user() : null;
$cpRoles = ($cpUser && isset($cpUser->roles)) ? (array) $cpUser->roles : [];
$cpIsAdmin = current_user_can('manage_options');
$cpIsParentRole = !$cpIsAdmin && (
    in_array('parent', $cpRoles, true)
    || in_array('cnm_parent', $cpRoles, true)
    || current_user_can('cnm_view_parent_dashboard')
);
$cpIsReadOnly = $cpIsParentRole
    || ($cpCurrentUserId > 0 && $cpTargetStudentId > 0 && $cpTargetStudentId !== $cpCurrentUserId);
$cpRestBase = esc_url_raw(rest_url('cnm-dashboard/v1'));
$cpTargetExam = '';
if (is_object($dto ?? null) && !empty($dto->targetExam)) {
    $cpTargetExam = strtoupper((string) $dto->targetExam);
} else {
    $cpTargetExam = strtoupper((string) (get_user_meta($cpTargetStudentId, 'cnm_target_exam', true) ?: get_user_meta($cpTargetStudentId, 'target_exam', true)));
}
$cpIsNeet = (strpos($cpTargetExam, 'NEET') !== false);
?>
<!-- Universal Command Palette Spotlight Modal -->
<div class="cnm-palette-modal cnm-u-hidden"
     id="cnmCommandPalette"
    
     role="dialog"
     aria-modal="true"
     aria-label="Command Palette"
     aria-hidden="true"
     data-palette-version="2"
     data-read-only="<?php echo $cpIsReadOnly ? '1' : '0'; ?>"
     data-student-id="<?php echo esc_attr((string) $cpTargetStudentId); ?>"
     data-current-user-id="<?php echo esc_attr((string) $cpCurrentUserId); ?>"
     data-rest-base="<?php echo esc_attr($cpRestBase); ?>"
     data-rest-nonce="<?php echo esc_attr(wp_create_nonce('wp_rest')); ?>">
    <div class="cnm-palette-backdrop" id="cnmPaletteBackdrop"></div>
    <div class="cnm-palette-box" role="document">
        <!-- Palette Header & Search Input -->
        <div class="cnm-palette-header">
            <span class="cnm-palette-search-icon" aria-hidden="true">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="11" cy="11" r="8"></circle>
                    <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                </svg>
            </span>
            <input type="text"
                   class="cnm-palette-input"
                   id="cnmPaletteInput"
                   role="combobox"
                   aria-expanded="false"
                   aria-controls="cnmPaletteResults"
                   aria-label="Search chapters, practice sets, or study tools"
                   placeholder="Search chapters, practice sets, or study tools…"
                   autocomplete="off"
                   spellcheck="false"
                   aria-autocomplete="list">
            <kbd class="cnm-palette-kbd">ESC</kbd>
        </div>

        <!-- Inline Command Confirmation Toast -->
        <div class="cnm-palette-toast" id="cnmPaletteToast" role="status" aria-live="polite"></div>

        <!-- Embedded 60-Second 4-4-4-4 Breathing Reset -->
        <div class="cnm-palette-breathe" id="cnmPaletteBreatheView" hidden aria-label="60-second box breathing pacer">
            <div class="cnm-palette-breathe-head">
                <span class="cnm-palette-breathe-eyebrow">🫁 60-Second Breathing Reset · 4-4-4-4</span>
                <span class="cnm-palette-breathe-remaining" id="cnmPaletteBreatheRemaining">60s left</span>
            </div>
            <div class="cnm-palette-breathe-stage">
                <svg class="cnm-palette-breathe-svg" width="168" height="168" viewBox="0 0 128 128" aria-hidden="true">
                    <circle cx="64" cy="64" r="54" fill="none" stroke="rgba(255,255,255,0.08)" stroke-width="8"></circle>
                    <circle id="cnmPaletteBreatheRing" class="cnm-palette-breathe-ring" cx="64" cy="64" r="54" fill="none" stroke="#F2B84B" stroke-width="8" stroke-linecap="round" transform="rotate(-90 64 64)"></circle>
                    <circle id="cnmPaletteBreatheCore" class="cnm-palette-breathe-core" cx="64" cy="64" r="18"></circle>
                </svg>
                <div class="cnm-palette-breathe-readout">
                    <strong class="cnm-palette-breathe-phase" id="cnmPaletteBreathePhase" aria-live="polite">Inhale</strong>
                    <span class="cnm-palette-breathe-count" id="cnmPaletteBreatheCount">4</span>
                </div>
            </div>
            <p class="cnm-palette-breathe-hint" id="cnmPaletteBreatheHint">Breathe in slowly through your nose</p>
            <div class="cnm-palette-breathe-actions">
                <button type="button" class="cnm-palette-breathe-btn" id="cnmPaletteBreatheBack">&larr; Back to Search</button>
                <button type="button" class="cnm-palette-breathe-btn is-primary" id="cnmPaletteBreatheRestart">&#8635; Restart</button>
                <a href="<?php echo esc_url(site_url('/dashboard#today')); ?>" class="cnm-palette-breathe-btn cnm-no-underline cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-u-minh-44" id="cnmPaletteBreatheToToday">Back to Today's Plan &rarr;</a>
            </div>
        </div>

        <!-- Embedded Keyboard Shortcut Reference -->
        <div class="cnm-palette-keys" id="cnmPaletteKeysView" hidden aria-label="Keyboard Shortcuts">
            <div class="cnm-palette-keys-head">
                <div class="cnm-min-w-0">
                    <span class="cnm-palette-breathe-eyebrow">⌨️ Keyboard Shortcuts</span>
                    <p class="cnm-palette-keys-sub">Study shortcuts (auto-disabled while typing inside text inputs)</p>
                </div>
                <button type="button" class="cnm-palette-breathe-btn" id="cnmPaletteKeysBack">&larr; Back to Search</button>
            </div>
            <div class="cnm-palette-keys-grid">
                <section class="cnm-palette-keys-card" aria-label="Global Shortcuts">
                    <h4 class="cnm-palette-keys-group-title">🌐 Global</h4>
                    <div class="cnm-palette-key-row"><span>Quick Search</span><span><kbd class="cnm-palette-kbd">⌘K</kbd> / <kbd class="cnm-palette-kbd">Ctrl+K</kbd></span></div>
                    <div class="cnm-palette-key-row"><span>Close Modal / View</span><kbd class="cnm-palette-kbd">Esc</kbd></div>
                </section>
                <section class="cnm-palette-keys-card" aria-label="RECONNECT Player Shortcuts">
                    <h4 class="cnm-palette-keys-group-title">🎬 RECONNECT Player</h4>
                    <div class="cnm-palette-key-row"><span>Play / Pause Lecture</span><kbd class="cnm-palette-kbd">Space</kbd></div>
                    <div class="cnm-palette-key-row"><span>Rewind / Skip 10s</span><span><kbd class="cnm-palette-kbd">J</kbd> / <kbd class="cnm-palette-kbd">L</kbd></span></div>
                    <div class="cnm-palette-key-row"><span>Cycle Speed (1x–2x)</span><kbd class="cnm-palette-kbd">S</kbd></div>
                    <div class="cnm-palette-key-row"><span>Bookmark Moment</span><kbd class="cnm-palette-kbd">B</kbd></div>
                    <div class="cnm-palette-key-row"><span>Cinema Focus Dimmer</span><kbd class="cnm-palette-kbd">F</kbd></div>
                </section>
                <section class="cnm-palette-keys-card" aria-label="RISE CBT Shortcuts">
                    <h4 class="cnm-palette-keys-group-title">🚀 RISE CBT</h4>
                    <div class="cnm-palette-key-row"><span>Select Option A–D</span><kbd class="cnm-palette-kbd">1-4</kbd></div>
                    <div class="cnm-palette-key-row"><span>Mark for Review</span><kbd class="cnm-palette-kbd">M</kbd></div>
                    <div class="cnm-palette-key-row"><span>Clear Response</span><kbd class="cnm-palette-kbd">C</kbd></div>
                    <div class="cnm-palette-key-row"><span>Save &amp; Next</span><kbd class="cnm-palette-kbd">S</kbd></div>
                </section>
                <section class="cnm-palette-keys-card" aria-label="Spaced Recall Shortcuts">
                    <h4 class="cnm-palette-keys-group-title">🧠 Spaced Recall</h4>
                    <div class="cnm-palette-key-row"><span>Reveal Answer / Cue</span><kbd class="cnm-palette-kbd">Space</kbd></div>
                    <div class="cnm-palette-key-row"><span>Rate Recall Interval</span><kbd class="cnm-palette-kbd">1-3</kbd></div>
                </section>
            </div>
        </div>

        <!-- Palette Results Body -->
        <div class="cnm-palette-body" id="cnmPaletteResults" role="listbox">
            <!-- 00. GEN-Z MOBILE TOUCH POWER-GRID (visible when search input is empty) -->
            <div class="cnm-palette-quick-tiles" id="cnmPaletteQuickTiles" role="group" aria-label="Quick 1-Tap Study Actions">
                <div class="cnm-palette-group-title">⚡ Instant 1-Tap Launchpad</div>
                <div class="cnm-palette-quick-grid">
                    <a href="<?php echo esc_url(add_query_arg('suggested_duration', 25, site_url('/dashboard/refocus/focus-blocks'))); ?>" class="cnm-palette-quick-tile cnm-palette-quick-tile--gold" data-quick-tile="sprint25">
                        <span class="cnm-palette-quick-emoji" aria-hidden="true">⚡</span>
                        <span class="cnm-palette-quick-text">
                            <span class="cnm-palette-quick-label">25m Sprint</span>
                            <span class="cnm-palette-quick-sub">Ready screen</span>
                        </span>
                    </a>
                    <button type="button" class="cnm-palette-quick-tile cnm-palette-quick-tile--cyan" data-quick-action="breathe" data-quick-tile="breathe">
                        <span class="cnm-palette-quick-emoji" aria-hidden="true">🫁</span>
                        <span class="cnm-palette-quick-text">
                            <span class="cnm-palette-quick-label">60s Breathe</span>
                            <span class="cnm-palette-quick-sub">4-4-4-4 Pacer</span>
                        </span>
                    </button>
                    <a href="<?php echo esc_url(site_url('/dashboard/reinforce/drills')); ?>" class="cnm-palette-quick-tile cnm-palette-quick-tile--emerald" data-quick-tile="drill">
                        <span class="cnm-palette-quick-emoji" aria-hidden="true">🔥</span>
                        <span class="cnm-palette-quick-text">
                            <span class="cnm-palette-quick-label">Speed Drill</span>
                            <span class="cnm-palette-quick-sub">REINFORCE</span>
                        </span>
                    </a>
                    <?php if (!$cpIsReadOnly): ?>
                        <button type="button" class="cnm-palette-quick-tile cnm-palette-quick-tile--purple" id="cnmPaletteQuickMvdBtn" data-quick-action="vibe-mvd" data-quick-tile="mvd">
                            <span class="cnm-palette-quick-emoji" aria-hidden="true">🛡️</span>
                            <span class="cnm-palette-quick-text">
                                <span class="cnm-palette-quick-label">Light Day</span>
                                <span class="cnm-palette-quick-sub">15-min focus plan</span>
                            </span>
                        </button>
                    <?php endif; ?>
                </div>
            </div>

            <!-- 0. RECENT TRAIL (sessionStorage, last 4 visited CNM pages) -->
            <div class="cnm-palette-recent cnm-u-hidden" id="cnmPaletteRecentTrail">
                <div class="cnm-palette-group-title">🕒 Recent Pages</div>
                <div class="cnm-palette-recent-list" id="cnmPaletteRecentList"></div>
            </div>

            <!-- 0b. INSTANT ACTIONS -->
            <div class="cnm-palette-group cnm-u-hidden" data-group="commands">
                <div class="cnm-palette-group-title">⚡ Instant Actions</div>
                <div class="cnm-palette-list">
                    <button type="button" class="cnm-palette-item cnm-palette-cmd" role="option" data-command="vibe" data-arg="beast" data-slash="/vibe beast" data-slash-aliases="/beast" data-title="Set Study Pace: High Focus" data-keywords="vibe energy high focus push intensity">
                        <span class="cnm-palette-item-emoji" aria-hidden="true">⚡</span>
                        <span class="cnm-palette-item-content">
                            <span class="cnm-palette-item-title">High Focus Pace</span>
                            <span class="cnm-palette-item-sub">Full study schedule with optional extra practice</span>
                        </span>
                        <span class="cnm-palette-badge cnm-palette-badge--gold cnm-palette-vibe-state"><?php echo $cpIsReadOnly ? 'READ-ONLY' : 'SET'; ?></span>
                    </button>
                    <button type="button" class="cnm-palette-item cnm-palette-cmd" role="option" data-command="vibe" data-arg="flow" data-slash="/vibe flow" data-slash-aliases="/flow" data-title="Set Study Pace: Balanced" data-keywords="vibe energy steady balanced normal">
                        <span class="cnm-palette-item-emoji" aria-hidden="true">🌊</span>
                        <span class="cnm-palette-item-content">
                            <span class="cnm-palette-item-title">Balanced Pace</span>
                            <span class="cnm-palette-item-sub">Your planned study queue as scheduled</span>
                        </span>
                        <span class="cnm-palette-badge cnm-palette-badge--reconnect cnm-palette-vibe-state"><?php echo $cpIsReadOnly ? 'READ-ONLY' : 'SET'; ?></span>
                    </button>
                    <button type="button" class="cnm-palette-item cnm-palette-cmd" role="option" data-command="vibe" data-arg="mvd" data-slash="/vibe mvd" data-slash-aliases="/mvd" data-title="Set Study Pace: Light Day" data-keywords="vibe energy light day low energy tired short plan">
                        <span class="cnm-palette-item-emoji" aria-hidden="true">🛡️</span>
                        <span class="cnm-palette-item-content">
                            <span class="cnm-palette-item-title">Light Day Plan</span>
                            <span class="cnm-palette-item-sub">Low-energy day — focus on your top 15–25 minute task</span>
                        </span>
                        <span class="cnm-palette-badge cnm-palette-badge--rewire cnm-palette-vibe-state"><?php echo $cpIsReadOnly ? 'READ-ONLY' : 'SET'; ?></span>
                    </button>
                    <a href="<?php echo esc_url(add_query_arg('suggested_duration', 25, site_url('/dashboard/refocus/focus-blocks'))); ?>" class="cnm-palette-item cnm-palette-cmd" role="option" data-slash="/sprint 25" data-slash-aliases="/25" data-title="25-Minute Focus Block" data-keywords="sprint 25 focus block pomodoro deep work timer">
                        <span class="cnm-palette-item-emoji" aria-hidden="true">⏱️</span>
                        <span class="cnm-palette-item-content">
                            <span class="cnm-palette-item-title">25-Minute Focus Block</span>
                            <span class="cnm-palette-item-sub">Opens the Focus Block timer ready to start</span>
                        </span>
                        <kbd class="cnm-palette-kbd">↵</kbd>
                    </a>
                    <a href="<?php echo esc_url(add_query_arg('suggested_duration', 50, site_url('/dashboard/refocus/focus-blocks'))); ?>" class="cnm-palette-item cnm-palette-cmd" role="option" data-slash="/sprint 50" data-slash-aliases="/50" data-title="50-Minute Focus Block" data-keywords="sprint 50 focus block deep work long session timer">
                        <span class="cnm-palette-item-emoji" aria-hidden="true">🔥</span>
                        <span class="cnm-palette-item-content">
                            <span class="cnm-palette-item-title">50-Minute Focus Block</span>
                            <span class="cnm-palette-item-sub">Opens the Focus Block timer ready to start</span>
                        </span>
                        <kbd class="cnm-palette-kbd">↵</kbd>
                    </a>
                    <button type="button" class="cnm-palette-item cnm-palette-cmd" role="option" data-command="breathe" data-slash="/breathe" data-slash-aliases="/calm|/box" data-title="60-Second Breathing Reset" data-keywords="breathe breathing calm anxiety box breathing 4-4-4-4 relax pacer">
                        <span class="cnm-palette-item-emoji" aria-hidden="true">🫁</span>
                        <span class="cnm-palette-item-content">
                            <span class="cnm-palette-item-title">60-Second Breathing Reset</span>
                            <span class="cnm-palette-item-sub">Inhale 4s · Hold 4s · Exhale 4s · Hold 4s</span>
                        </span>
                        <kbd class="cnm-palette-kbd">↵</kbd>
                    </button>
                    <a href="<?php echo esc_url(site_url('/dashboard/reinforce/drills')); ?>" class="cnm-palette-item cnm-palette-cmd" role="option" data-slash="/drill" data-slash-aliases="/drills" data-title="REINFORCE Practice Drills" data-keywords="drill drills practice speed problems reinforce">
                        <span class="cnm-palette-item-emoji" aria-hidden="true">🎯</span>
                        <span class="cnm-palette-item-content">
                            <span class="cnm-palette-item-title">REINFORCE Practice Drills</span>
                            <span class="cnm-palette-item-sub">Jump straight into timed practice drills</span>
                        </span>
                        <span class="cnm-palette-badge cnm-palette-badge--reinforce">REINFORCE</span>
                    </a>
                    <a href="<?php echo esc_url(site_url('/dashboard/refocus/mock-autopsy')); ?>" class="cnm-palette-item cnm-palette-cmd" role="option" data-slash="/autopsy" data-title="Test Review (Mock Autopsy)" data-keywords="autopsy mock test analysis mistakes marks recovery">
                        <span class="cnm-palette-item-emoji" aria-hidden="true">🩺</span>
                        <span class="cnm-palette-item-content">
                            <span class="cnm-palette-item-title">Mock Autopsy</span>
                            <span class="cnm-palette-item-sub">Review test mistakes and recoverable marks</span>
                        </span>
                        <span class="cnm-palette-badge cnm-palette-badge--gold">REFOCUS</span>
                    </a>
                    <a href="<?php echo esc_url(site_url('/dashboard/courses/revisit')); ?>" class="cnm-palette-item cnm-palette-cmd" role="option" data-slash="/revisit" data-title="My Revisit List" data-keywords="revisit list saved moments unclear concepts checks formula recall">
                        <span class="cnm-palette-item-emoji" aria-hidden="true">🔁</span>
                        <span class="cnm-palette-item-content">
                            <span class="cnm-palette-item-title">My Revisit List</span>
                            <span class="cnm-palette-item-sub">Saved moments, unclear concepts, and checks to revisit</span>
                        </span>
                        <span class="cnm-palette-badge cnm-palette-badge--reconnect">RECONNECT</span>
                    </a>
                    <a href="<?php echo esc_url(site_url('/dashboard/rewire/reset')); ?>" class="cnm-palette-item cnm-palette-cmd" role="option" data-slash="/reset" data-title="REWIRE Study Reset" data-keywords="reset breathing focus mindset rewire recovery">
                        <span class="cnm-palette-item-emoji" aria-hidden="true">🧘</span>
                        <span class="cnm-palette-item-content">
                            <span class="cnm-palette-item-title">REWIRE Study Reset</span>
                            <span class="cnm-palette-item-sub">Short guided reset protocols in REWIRE</span>
                        </span>
                        <span class="cnm-palette-badge cnm-palette-badge--rewire">REWIRE</span>
                    </a>
                    <a href="<?php echo esc_url(site_url('/dashboard#support')); ?>" class="cnm-palette-item cnm-palette-cmd" role="option" data-slash="/support" data-slash-aliases="/tutorial|/where" data-title="Support &amp; 5R Study Guide" data-keywords="support help tutorial where do i go 5r guide faq assistance matrix">
                        <span class="cnm-palette-item-emoji" aria-hidden="true">💡</span>
                        <span class="cnm-palette-item-content">
                            <span class="cnm-palette-item-title">Support &amp; 5R Study Guide</span>
                            <span class="cnm-palette-item-sub">How to use the 5 programs and study reset tools</span>
                        </span>
                        <span class="cnm-palette-badge cnm-palette-badge--gold">SUPPORT</span>
                    </a>
                    <a href="<?php echo esc_url(site_url('/dashboard/courses/doubts')); ?>" class="cnm-palette-item cnm-palette-cmd" role="option" data-slash="/doubts" data-slash-aliases="/doubt|/ask|/concept-doubts" data-title="Concept Doubts (RECONNECT)" data-keywords="doubts doubt ask faculty question concept theory lecture reconnect">
                        <span class="cnm-palette-item-emoji" aria-hidden="true">🙋</span>
                        <span class="cnm-palette-item-content">
                            <span class="cnm-palette-item-title">Concept Doubts (RECONNECT)</span>
                            <span class="cnm-palette-item-sub">Ask about lecture theory, formulas, and lesson concepts</span>
                        </span>
                        <span class="cnm-palette-badge cnm-palette-badge--reconnect">RECONNECT</span>
                    </a>
                    <a href="<?php echo esc_url(site_url('/dashboard/reinforce/doubts')); ?>" class="cnm-palette-item cnm-palette-cmd" role="option" data-slash="/reinforce-doubts" data-slash-aliases="/practice-doubts|/execution-doubts" data-title="Execution Doubts (REINFORCE)" data-keywords="doubts doubt practice dpp problem solving question execution reinforce">
                        <span class="cnm-palette-item-emoji" aria-hidden="true">🧩</span>
                        <span class="cnm-palette-item-content">
                            <span class="cnm-palette-item-title">Execution Doubts (REINFORCE)</span>
                            <span class="cnm-palette-item-sub">Ask about practice problems, solution steps, and DPPs</span>
                        </span>
                        <span class="cnm-palette-badge cnm-palette-badge--reinforce">REINFORCE</span>
                    </a>
                    <button type="button" class="cnm-palette-item cnm-palette-cmd" role="option" data-command="keys" data-slash="/keys" data-slash-aliases="/shortcuts|/hotkeys|/help" data-title="Keyboard Shortcuts" data-keywords="keys shortcuts keyboard hotkeys cheat sheet help cbt player recall">
                        <span class="cnm-palette-item-emoji" aria-hidden="true">⌨️</span>
                        <span class="cnm-palette-item-content">
                            <span class="cnm-palette-item-title">Keyboard Shortcuts</span>
                            <span class="cnm-palette-item-sub">Global, RECONNECT Player, RISE CBT, and Spaced Recall shortcuts</span>
                        </span>
                        <kbd class="cnm-palette-kbd">↵</kbd>
                    </button>
                </div>
            </div>
            <!-- 1. PROGRAM WORKSPACES -->
            <div class="cnm-palette-group" data-group="workspaces">
                <div class="cnm-palette-group-title">Program Workspaces</div>
                <div class="cnm-palette-list">
                    <a href="<?php echo esc_url(site_url('/dashboard/courses')); ?>" class="cnm-palette-item is-selected" role="option" data-title="RECONNECT: Concept Foundations & Outline" data-keywords="reconnect concept foundations video lectures syllabus course theory outline" data-category="workspace">
                        <span class="cnm-palette-item-icon cnm-palette-item-icon--reconnect" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
                        </span>
                        <div class="cnm-palette-item-content">
                            <div class="cnm-palette-item-title"><strong>RECONNECT:</strong> Concept Foundations &amp; Outline</div>
                            <div class="cnm-palette-item-sub">Foundation theory, interactive video lessons, and curriculum outline</div>
                        </div>
                        <span class="cnm-palette-badge cnm-palette-badge--reconnect">RECONNECT</span>
                    </a>

                    <a href="<?php echo esc_url(site_url('/dashboard/reinforce')); ?>" class="cnm-palette-item" role="option" data-title="REINFORCE: Practice Sets & Problem Topic Map" data-keywords="reinforce practice topic map dpp problem solving exercises spaced recall reassessment" data-category="workspace">
                        <span class="cnm-palette-item-icon cnm-palette-item-icon--reinforce" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m4.93 4.93 4.24 4.24"/><path d="m14.83 9.17 4.24-4.24"/><path d="m14.83 14.83 4.24 4.24"/><path d="m9.17 14.83-4.24 4.24"/><circle cx="12" cy="12" r="4"/></svg>
                        </span>
                        <div class="cnm-palette-item-content">
                            <div class="cnm-palette-item-title"><strong>REINFORCE:</strong> Practice Sets &amp; Problem Topic Map</div>
                            <div class="cnm-palette-item-sub">Deliberate practice, chapter cheat sheets, and active recall reassessment</div>
                        </div>
                        <span class="cnm-palette-badge cnm-palette-badge--reinforce">REINFORCE</span>
                    </a>

                    <a href="<?php echo esc_url(site_url('/dashboard/refocus')); ?>" class="cnm-palette-item" role="option" data-title="REFOCUS: Strategy, Planning & Missions" data-keywords="refocus strategy planning weekly planner daily missions deep work focus blocks blueprint" data-category="workspace">
                        <span class="cnm-palette-item-icon cnm-palette-item-icon--refocus" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"/></svg>
                        </span>
                        <div class="cnm-palette-item-content">
                            <div class="cnm-palette-item-title"><strong>REFOCUS:</strong> Strategy, Planning &amp; Missions</div>
                            <div class="cnm-palette-item-sub">Executive planning, daily priority missions, and weekly capacity tracking</div>
                        </div>
                        <span class="cnm-palette-badge cnm-palette-badge--gold">REFOCUS</span>
                    </a>

                    <a href="<?php echo esc_url(site_url('/dashboard/rewire')); ?>" class="cnm-palette-item" role="option" data-title="REWIRE: Mindset Workspace & Reflections" data-keywords="rewire mindset habits light day reflection weekly contracts consistency" data-category="workspace">
                        <span class="cnm-palette-item-icon cnm-palette-item-icon--rewire" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2a10 10 0 1 0 10 10A10 10 0 0 0 12 2zm0 18a8 8 0 1 1 8-8 8 8 0 0 1-8 8z"/><path d="M12 6v6l4 2"/></svg>
                        </span>
                        <div class="cnm-palette-item-content">
                            <div class="cnm-palette-item-title"><strong>REWIRE:</strong> Mindset Workspace &amp; Reflections</div>
                            <div class="cnm-palette-item-sub">Study habits, Light Day plans, and focus reflections</div>
                        </div>
                        <span class="cnm-palette-badge cnm-palette-badge--rewire">REWIRE</span>
                    </a>

                    <a href="<?php echo esc_url(site_url('/dashboard/rise')); ?>" class="cnm-palette-item" role="option" data-title="RISE: Exam Rehearsals & Tactical Plan" data-keywords="rise exam rehearsals simulation test cockpit autopsy tactical plan exam execution" data-category="workspace">
                        <span class="cnm-palette-item-icon cnm-palette-item-icon--rise" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
                        </span>
                        <div class="cnm-palette-item-content">
                            <div class="cnm-palette-item-title"><strong>RISE:</strong> Exam Rehearsals &amp; Tactical Plan</div>
                            <div class="cnm-palette-item-sub">Full-length NTA simulations, exam triage cockpit, and error debriefs</div>
                        </div>
                        <span class="cnm-palette-badge cnm-palette-badge--rise">RISE</span>
                    </a>
                </div>
            </div>

            <!-- 2. QUICK ACTIONS (High Utility) -->
            <div class="cnm-palette-group" data-group="actions">
                <div class="cnm-palette-group-title">Quick Actions</div>
                <div class="cnm-palette-list">
                    <a href="<?php echo esc_url(site_url('/dashboard/refocus/focus-blocks')); ?>" class="cnm-palette-item" role="option" data-title="Start 25m Focus Block" data-keywords="focus block start timer pomodoro deep work 25m sprint" data-category="action">
                        <span class="cnm-palette-item-emoji" aria-hidden="true">⚡</span>
                        <div class="cnm-palette-item-content">
                            <div class="cnm-palette-item-title">Start 25m Focus Block</div>
                            <div class="cnm-palette-item-sub">Launch structured deep work sprint timer in REFOCUS</div>
                        </div>
                        <kbd class="cnm-palette-kbd">↵</kbd>
                    </a>

                    <a href="<?php echo esc_url(site_url('/dashboard/rewire/reset')); ?>" class="cnm-palette-item" role="option" data-title="Launch 3-Minute Study Reset" data-keywords="reset breathing calm focus relax box breathing 3-minute" data-category="action">
                        <span class="cnm-palette-item-emoji" aria-hidden="true">🧘</span>
                        <div class="cnm-palette-item-content">
                            <div class="cnm-palette-item-title">Launch 3-Minute Study Reset</div>
                            <div class="cnm-palette-item-sub">Short guided breathing and focus reset</div>
                        </div>
                        <kbd class="cnm-palette-kbd">↵</kbd>
                    </a>

                    <a href="<?php echo esc_url(site_url('/dashboard/refocus/daily-missions')); ?>" class="cnm-palette-item" role="option" data-title="Jump to Today's Next Mission" data-keywords="next mission today task priority daily mission refocus" data-category="action">
                        <span class="cnm-palette-item-emoji" aria-hidden="true">🎯</span>
                        <div class="cnm-palette-item-content">
                            <div class="cnm-palette-item-title">Jump to Today's Next Mission</div>
                            <div class="cnm-palette-item-sub">View active assigned daily mission in REFOCUS</div>
                        </div>
                        <kbd class="cnm-palette-kbd">↵</kbd>
                    </a>

                    <a href="<?php echo esc_url(site_url('/dashboard/reinforce/map')); ?>" class="cnm-palette-item" role="option" data-title="Open Problem Solving Topic Map" data-keywords="topic map problem solving reinforce dpp practice questions chapters syllabus" data-category="action">
                        <span class="cnm-palette-item-emoji" aria-hidden="true">🗺️</span>
                        <div class="cnm-palette-item-content">
                            <div class="cnm-palette-item-title">Open Problem Solving Topic Map</div>
                            <div class="cnm-palette-item-sub">Interactive chapter practice grid and mastery tracking</div>
                        </div>
                        <kbd class="cnm-palette-kbd">↵</kbd>
                    </a>

                    <a href="<?php echo esc_url(site_url('/dashboard/refocus/progress-wins')); ?>" class="cnm-palette-item" role="option" data-title="Log Breakthrough Win" data-keywords="log win breakthrough vault progress celebrations achievements" data-category="action">
                        <span class="cnm-palette-item-emoji" aria-hidden="true">🏆</span>
                        <div class="cnm-palette-item-content">
                            <div class="cnm-palette-item-title">Log Breakthrough Win</div>
                            <div class="cnm-palette-item-sub">Record key milestones and breakthroughs in your Win Vault</div>
                        </div>
                        <kbd class="cnm-palette-kbd">↵</kbd>
                    </a>

                    <a href="<?php echo esc_url(site_url('/dashboard/rewire/contracts')); ?>" class="cnm-palette-item" role="option" data-title="Log Study Friction Bug" data-keywords="friction bug habit study habits rewire contract execution blockers" data-category="action">
                        <span class="cnm-palette-item-emoji" aria-hidden="true">🐛</span>
                        <div class="cnm-palette-item-content">
                            <div class="cnm-palette-item-title">Log Study Friction Bug</div>
                            <div class="cnm-palette-item-sub">Document execution blockers, procrastination triggers, and solutions</div>
                        </div>
                        <kbd class="cnm-palette-kbd">↵</kbd>
                    </a>

                    <a href="<?php echo esc_url(site_url('/dashboard/rise/autopsy')); ?>" class="cnm-palette-item" role="option" data-title="Open Rehearsal Autopsy" data-keywords="autopsy test debrief analysis exam errors mistakes rise" data-category="action">
                        <span class="cnm-palette-item-emoji" aria-hidden="true">📝</span>
                        <div class="cnm-palette-item-content">
                            <div class="cnm-palette-item-title">Open Rehearsal Autopsy</div>
                            <div class="cnm-palette-item-sub">Analyze test mistakes, classify error taxonomy, and build recovery plan</div>
                        </div>
                        <kbd class="cnm-palette-kbd">↵</kbd>
                    </a>

                    <a href="<?php echo esc_url(site_url('/dashboard#support')); ?>" class="cnm-palette-item" role="option" data-title="Support & 5R Study Guide" data-keywords="support help 5r guide study tools reset" data-category="action">
                        <span class="cnm-palette-item-emoji" aria-hidden="true">💡</span>
                        <div class="cnm-palette-item-content">
                            <div class="cnm-palette-item-title">Support &amp; 5R Study Guide</div>
                            <div class="cnm-palette-item-sub">How to use the 5 programs and study reset tools</div>
                        </div>
                        <kbd class="cnm-palette-kbd">↵</kbd>
                    </a>

                    <a href="<?php echo esc_url(site_url('/dashboard/courses/doubts')); ?>" class="cnm-palette-item" role="option" data-title="Concept Doubts (RECONNECT)" data-keywords="doubts ask faculty question help lesson concept theory reconnect" data-category="action">
                        <span class="cnm-palette-item-emoji" aria-hidden="true">🙋</span>
                        <div class="cnm-palette-item-content">
                            <div class="cnm-palette-item-title">Concept Doubts (RECONNECT)</div>
                            <div class="cnm-palette-item-sub">Ask about lecture theory, formulas, and lesson concepts</div>
                        </div>
                        <kbd class="cnm-palette-kbd">↵</kbd>
                    </a>

                    <a href="<?php echo esc_url(site_url('/dashboard/reinforce/doubts')); ?>" class="cnm-palette-item" role="option" data-title="Execution Doubts (REINFORCE)" data-keywords="doubts ask faculty question practice dpp problem solving execution reinforce" data-category="action">
                        <span class="cnm-palette-item-emoji" aria-hidden="true">🧩</span>
                        <div class="cnm-palette-item-content">
                            <div class="cnm-palette-item-title">Execution Doubts (REINFORCE)</div>
                            <div class="cnm-palette-item-sub">Ask about practice problems, solution steps, and DPPs</div>
                        </div>
                        <kbd class="cnm-palette-kbd">↵</kbd>
                    </a>
                </div>
            </div>

            <!-- 3. CURRICULUM SHORTCUTS -->
            <div class="cnm-palette-group" data-group="curriculum">
                <div class="cnm-palette-group-title">Curriculum Shortcuts</div>
                <div class="cnm-palette-list">
                    <a href="<?php echo esc_url(site_url('/dashboard/courses?subject=physics')); ?>" class="cnm-palette-item" role="option" data-title="Physics Curriculum" data-keywords="physics mechanics electrodynamics optics thermodynamics modern physics" data-category="curriculum">
                        <span class="cnm-palette-item-dot cnm-bg-card" aria-hidden="true"></span>
                        <div class="cnm-palette-item-content">
                            <div class="cnm-palette-item-title">Physics &middot; Theory &amp; Problems</div>
                            <div class="cnm-palette-item-sub">Mechanics, Electrodynamics, Thermodynamics, Optics</div>
                        </div>
                        <span class="cnm-palette-badge">PHYSICS</span>
                    </a>

                    <a href="<?php echo esc_url(site_url('/dashboard/courses?subject=chemistry')); ?>" class="cnm-palette-item" role="option" data-title="Chemistry Curriculum" data-keywords="chemistry physical organic inorganic chemical equilibrium atomic" data-category="curriculum">
                        <span class="cnm-palette-item-dot cnm-bg-success-cta" aria-hidden="true"></span>
                        <div class="cnm-palette-item-content">
                            <div class="cnm-palette-item-title">Chemistry &middot; Theory &amp; Problems</div>
                            <div class="cnm-palette-item-sub">Physical, Organic, and Inorganic Chemistry modules</div>
                        </div>
                        <span class="cnm-palette-badge">CHEMISTRY</span>
                    </a>

                    <?php if (!$cpIsNeet): ?>
                    <a href="<?php echo esc_url(site_url('/dashboard/courses?subject=mathematics')); ?>" class="cnm-palette-item" role="option" data-title="Mathematics Curriculum" data-keywords="mathematics calculus algebra coordinate geometry trigonometry vectors" data-category="curriculum">
                        <span class="cnm-palette-item-dot cnm-bg-gold" aria-hidden="true"></span>
                        <div class="cnm-palette-item-content">
                            <div class="cnm-palette-item-title">Mathematics &middot; Theory &amp; Problems</div>
                            <div class="cnm-palette-item-sub">Calculus, Algebra, Coordinate Geometry, Vectors</div>
                        </div>
                        <span class="cnm-palette-badge">MATHS</span>
                    </a>
                    <?php endif; ?>

                    <?php if ($cpIsNeet || empty($cpTargetExam)): ?>
                    <a href="<?php echo esc_url(site_url('/dashboard/courses?subject=biology')); ?>" class="cnm-palette-item" role="option" data-title="Biology Curriculum" data-keywords="biology botany zoology genetics ecology physiology human cell" data-category="curriculum">
                        <span class="cnm-palette-item-dot cnm-bg-danger-cta" aria-hidden="true"></span>
                        <div class="cnm-palette-item-content">
                            <div class="cnm-palette-item-title">Biology &middot; Theory &amp; Problems</div>
                            <div class="cnm-palette-item-sub">Botany, Zoology, Genetics, Ecology, Physiology</div>
                        </div>
                        <span class="cnm-palette-badge">BIOLOGY</span>
                    </a>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Empty Search State -->
            <div class="cnm-palette-empty cnm-u-hidden" id="cnmPaletteEmpty">
                <p class="cnm-mb-2 cnm-fs-body cnm-u-font-semi cnm-u-color-primary">No matching results found for &ldquo;<span id="cnmPaletteEmptyQuery"></span>&rdquo;</p>
                <small class="cnm-text-secondary cnm-fs-md">Try program names (RECONNECT, REINFORCE, RISE), subjects (Physics, <?php echo $cpIsNeet ? 'Biology' : 'Math'; ?>), or study tools (Focus, Doubts, Mock Review).</small>
            </div>
        </div>

        <!-- Study Summary Footer -->
        <div class="cnm-palette-telemetry" id="cnmPaletteTelemetry" data-state="idle" aria-live="polite">
            <span class="cnm-palette-telemetry-muted">Today's study summary</span>
        </div>

        <!-- Palette Footer with Keyboard Hints -->
        <div class="cnm-palette-footer">
            <div class="cnm-palette-shortcuts-hint">
                <span><kbd class="cnm-palette-kbd">↑</kbd><kbd class="cnm-palette-kbd">↓</kbd> Navigate</span>
                <span><kbd class="cnm-palette-kbd">↵</kbd> Select</span>
                <span><kbd class="cnm-palette-kbd">ESC</kbd> Close</span>
            </div>
            <div class="cnm-palette-footer-actions">
                <button type="button" class="cnm-palette-keys-trigger" id="cnmPaletteOpenKeysBtn" aria-controls="cnmPaletteKeysView" aria-expanded="false">
                    <span aria-hidden="true">⌨️</span>
                    <span>Shortcuts</span>
                </button>
                <span class="cnm-palette-brand-tag">CNM Exam Prep</span>
            </div>
        </div>
    </div>
</div>

<?php cnm_enqueue_print_style('css/public-chrome.css', 'cnm-public-chrome'); ?>
<?php cnm_enqueue_print_script('js/command-palette.js', $paletteJsHandle, [], true); ?>

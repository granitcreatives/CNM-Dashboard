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

$pluginMainFile = defined('CNM_DASHBOARD_DIR')
    ? (CNM_DASHBOARD_DIR . 'cnm-dashboard.php')
    : (dirname(__DIR__, 2) . '/cnm-dashboard.php');
$paletteJsDisk = dirname(__DIR__, 2) . '/assets/js/command-palette.js';
$paletteJsVer = is_file($paletteJsDisk) ? ('2.6.0.' . (string) filemtime($paletteJsDisk)) : '2.6.0';
$paletteJsUrl = add_query_arg('ver', $paletteJsVer, plugins_url('assets/js/command-palette.js', $pluginMainFile));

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
<div class="cnm-palette-modal"
     id="cnmCommandPalette"
     style="display: none;"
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
                <a href="<?php echo esc_url(site_url('/dashboard#today')); ?>" class="cnm-palette-breathe-btn" id="cnmPaletteBreatheToToday" style="text-decoration: none; display: inline-flex; align-items: center; justify-content: center; min-height: 44px;">Back to Today's Plan &rarr;</a>
            </div>
        </div>

        <!-- Embedded Keyboard Shortcut Reference -->
        <div class="cnm-palette-keys" id="cnmPaletteKeysView" hidden aria-label="Keyboard Shortcuts">
            <div class="cnm-palette-keys-head">
                <div style="min-width: 0;">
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
            <div class="cnm-palette-recent" id="cnmPaletteRecentTrail" style="display: none;">
                <div class="cnm-palette-group-title">🕒 Recent Pages</div>
                <div class="cnm-palette-recent-list" id="cnmPaletteRecentList"></div>
            </div>

            <!-- 0b. INSTANT ACTIONS -->
            <div class="cnm-palette-group" data-group="commands" style="display: none;">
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
                        <span class="cnm-palette-item-dot" style="background: #38BDF8;" aria-hidden="true"></span>
                        <div class="cnm-palette-item-content">
                            <div class="cnm-palette-item-title">Physics &middot; Theory &amp; Problems</div>
                            <div class="cnm-palette-item-sub">Mechanics, Electrodynamics, Thermodynamics, Optics</div>
                        </div>
                        <span class="cnm-palette-badge">PHYSICS</span>
                    </a>

                    <a href="<?php echo esc_url(site_url('/dashboard/courses?subject=chemistry')); ?>" class="cnm-palette-item" role="option" data-title="Chemistry Curriculum" data-keywords="chemistry physical organic inorganic chemical equilibrium atomic" data-category="curriculum">
                        <span class="cnm-palette-item-dot" style="background: #4ADE80;" aria-hidden="true"></span>
                        <div class="cnm-palette-item-content">
                            <div class="cnm-palette-item-title">Chemistry &middot; Theory &amp; Problems</div>
                            <div class="cnm-palette-item-sub">Physical, Organic, and Inorganic Chemistry modules</div>
                        </div>
                        <span class="cnm-palette-badge">CHEMISTRY</span>
                    </a>

                    <?php if (!$cpIsNeet): ?>
                    <a href="<?php echo esc_url(site_url('/dashboard/courses?subject=mathematics')); ?>" class="cnm-palette-item" role="option" data-title="Mathematics Curriculum" data-keywords="mathematics calculus algebra coordinate geometry trigonometry vectors" data-category="curriculum">
                        <span class="cnm-palette-item-dot" style="background: #F2B84B;" aria-hidden="true"></span>
                        <div class="cnm-palette-item-content">
                            <div class="cnm-palette-item-title">Mathematics &middot; Theory &amp; Problems</div>
                            <div class="cnm-palette-item-sub">Calculus, Algebra, Coordinate Geometry, Vectors</div>
                        </div>
                        <span class="cnm-palette-badge">MATHS</span>
                    </a>
                    <?php endif; ?>

                    <?php if ($cpIsNeet || empty($cpTargetExam)): ?>
                    <a href="<?php echo esc_url(site_url('/dashboard/courses?subject=biology')); ?>" class="cnm-palette-item" role="option" data-title="Biology Curriculum" data-keywords="biology botany zoology genetics ecology physiology human cell" data-category="curriculum">
                        <span class="cnm-palette-item-dot" style="background: #EC4899;" aria-hidden="true"></span>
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
            <div class="cnm-palette-empty" id="cnmPaletteEmpty" style="display: none;">
                <p style="margin: 0 0 6px; font-size: 15px; font-weight: 600; color: #F4F7FC;">No matching results found for &ldquo;<span id="cnmPaletteEmptyQuery"></span>&rdquo;</p>
                <small style="color: #BBC7D8; font-size: 13px;">Try program names (RECONNECT, REINFORCE, RISE), subjects (Physics, <?php echo $cpIsNeet ? 'Biology' : 'Math'; ?>), or study tools (Focus, Doubts, Mock Review).</small>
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

<style>
/* Universal Command Palette Scoped Styles */
.cnm-palette-modal {
    position: fixed;
    top: 0;
    left: 0;
    width: 100vw;
    height: 100vh;
    z-index: 10000;
    display: flex;
    align-items: flex-start;
    justify-content: center;
    padding-top: min(15vh, 120px);
    box-sizing: border-box;
}

.cnm-palette-modal.is-active,
.cnm-palette-modal.active,
.cnm-palette-modal[aria-hidden="false"] {
    display: flex !important;
    opacity: 1 !important;
    visibility: visible !important;
}

.cnm-palette-backdrop {
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(4, 9, 18, 0.78);
    backdrop-filter: blur(16px);
    -webkit-backdrop-filter: blur(16px);
}

.cnm-palette-box {
    position: relative;
    z-index: 10001;
    width: 100%;
    max-width: 640px;
    background: #0E1726;
    border: 1px solid #2B3B52;
    border-radius: 14px;
    box-shadow: 0 24px 64px rgba(0, 0, 0, 0.65), 0 0 0 1px rgba(242, 184, 75, 0.15);
    display: flex;
    flex-direction: column;
    overflow: hidden;
    margin: 0 16px;
    animation: cnmPaletteSlideIn 0.15s ease-out;
}

@keyframes cnmPaletteSlideIn {
    from {
        opacity: 0;
        transform: translateY(-8px) scale(0.98);
    }
    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

.cnm-palette-header {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 14px 18px;
    border-bottom: 1px solid #2B3B52;
    background: #111A2B;
}

.cnm-palette-search-icon {
    color: #F2B84B;
    display: flex;
    align-items: center;
    flex-shrink: 0;
}

.cnm-palette-input {
    flex: 1;
    min-width: 0;
    background: transparent;
    border: none;
    outline: none;
    font-family: 'Inter', system-ui, -apple-system, sans-serif;
    font-size: 15px;
    color: #F4F7FC;
}

.cnm-palette-input::placeholder {
    color: #7E8DA4;
    font-size: 14px;
}

.cnm-palette-kbd {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 20px;
    height: 20px;
    padding: 0 6px;
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    font-size: 11px;
    font-weight: 600;
    color: #BBC7D8;
    background: #162238;
    border: 1px solid #2B3B52;
    border-radius: 4px;
    box-shadow: 0 1px 2px rgba(0, 0, 0, 0.2);
}

.cnm-palette-body {
    max-height: min(60vh, 460px);
    overflow-y: auto;
    padding: 10px 0;
    overscroll-behavior: contain;
}

.cnm-palette-group {
    margin-bottom: 8px;
}

.cnm-palette-group-title {
    padding: 6px 18px 4px;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: #7E8DA4;
}

.cnm-palette-list {
    display: flex;
    flex-direction: column;
}

.cnm-palette-item {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 10px 18px;
    text-decoration: none;
    color: #F4F7FC;
    border-left: 3px solid transparent;
    transition: background 0.12s ease, border-color 0.12s ease;
    cursor: pointer;
    min-height: 44px;
    box-sizing: border-box;
}

.cnm-palette-item:hover,
.cnm-palette-item.is-selected,
.cnm-palette-item.is-active {
    background: rgba(242, 184, 75, 0.09);
    border-left-color: #F2B84B;
}

.cnm-palette-item-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 32px;
    height: 32px;
    border-radius: 8px;
    background: #162238;
    border: 1px solid #2B3B52;
    flex-shrink: 0;
}

.cnm-palette-item-icon--reconnect { color: #38BDF8; }
.cnm-palette-item-icon--reinforce { color: #4ADE80; }
.cnm-palette-item-icon--refocus   { color: #F2B84B; }
.cnm-palette-item-icon--rewire    { color: #A855F7; }
.cnm-palette-item-icon--rise      { color: #F2B84B; }

.cnm-palette-item-emoji {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 32px;
    height: 32px;
    font-size: 18px;
    flex-shrink: 0;
}

.cnm-palette-item-dot {
    width: 10px;
    height: 10px;
    border-radius: 50%;
    margin-left: 11px;
    margin-right: 11px;
    flex-shrink: 0;
}

.cnm-palette-item-content {
    flex: 1;
    min-width: 0;
}

.cnm-palette-item-title {
    font-size: 14px;
    font-weight: 600;
    color: #F4F7FC;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.cnm-palette-item-title strong {
    color: #F2B84B;
    font-weight: 700;
}

.cnm-palette-item-sub {
    font-size: 12px;
    color: #BBC7D8;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    margin-top: 1px;
}

.cnm-palette-badge {
    padding: 2px 7px;
    border-radius: 5px;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.06em;
    text-transform: uppercase;
    background: rgba(255, 255, 255, 0.08);
    color: #BBC7D8;
    border: 1px solid rgba(255, 255, 255, 0.12);
    flex-shrink: 0;
}

.cnm-palette-badge--reconnect {
    background: rgba(56, 189, 248, 0.1);
    color: #38BDF8;
    border-color: rgba(56, 189, 248, 0.25);
}

.cnm-palette-badge--reinforce {
    background: rgba(74, 222, 128, 0.1);
    color: #4ADE80;
    border-color: rgba(74, 222, 128, 0.25);
}

.cnm-palette-badge--rewire {
    background: rgba(168, 85, 247, 0.1);
    color: #A855F7;
    border-color: rgba(168, 85, 247, 0.25);
}

.cnm-palette-badge--rise,
.cnm-palette-badge--gold {
    background: rgba(242, 184, 75, 0.12);
    color: #F2B84B;
    border-color: rgba(242, 184, 75, 0.3);
}

.cnm-palette-empty {
    padding: 32px 24px;
    text-align: center;
}

.cnm-palette-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 10px 18px;
    border-top: 1px solid #2B3B52;
    background: #0B121E;
    font-size: 12px;
    color: #7E8DA4;
}

.cnm-palette-shortcuts-hint {
    display: flex;
    align-items: center;
    gap: 14px;
}

.cnm-palette-shortcuts-hint span {
    display: inline-flex;
    align-items: center;
    gap: 4px;
}

.cnm-palette-brand-tag {
    font-size: 11px;
    color: #F2B84B;
    font-weight: 600;
}

@media (max-width: 640px) {
    .cnm-palette-modal {
        padding-top: 10px;
    }
    .cnm-palette-box {
        max-height: 90vh;
    }
    .cnm-palette-shortcuts-hint span:not(:last-child) {
        display: none;
    }
}

/* ==========================================================================
   Command Palette v2: Slash Commands, Recent Trail, Telemetry, Breathe Pacer
   ========================================================================== */
button.cnm-palette-item {
    width: 100%;
    background: transparent;
    border-top: none;
    border-right: none;
    border-bottom: none;
    font-family: inherit;
    font-size: inherit;
    text-align: left;
    color: #F4F7FC;
    margin: 0;
}

.cnm-palette-cmd .cnm-palette-item-content,
.cnm-palette-cmd .cnm-palette-item-title,
.cnm-palette-cmd .cnm-palette-item-sub {
    display: block;
}

.cnm-palette-slash {
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    font-size: 12px;
    font-weight: 700;
    color: #F2B84B;
    background: rgba(242, 184, 75, 0.1);
    border: 1px solid rgba(242, 184, 75, 0.28);
    border-radius: 5px;
    padding: 1px 6px;
    margin-right: 6px;
}

.cnm-palette-cmd.is-current-vibe {
    box-shadow: inset 0 0 0 1px rgba(52, 211, 153, 0.35);
}

.cnm-palette-cmd.is-current-vibe .cnm-palette-vibe-state {
    background: rgba(52, 211, 153, 0.14);
    color: #34D399;
    border-color: rgba(52, 211, 153, 0.4);
}

.cnm-palette-recent {
    padding: 0 18px 10px;
    margin-bottom: 6px;
    border-bottom: 1px solid rgba(43, 59, 82, 0.6);
}

.cnm-palette-recent .cnm-palette-group-title {
    padding: 6px 0 8px;
}

.cnm-palette-recent-list {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.cnm-palette-recent-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    max-width: 100%;
    min-height: 36px;
    padding: 6px 12px;
    border-radius: 999px;
    background: #111A2B;
    border: 1px solid #2B3B52;
    color: #BBC7D8;
    font-size: 12.5px;
    font-weight: 600;
    text-decoration: none;
    box-sizing: border-box;
    transition: border-color 0.14s ease, color 0.14s ease, background 0.14s ease;
}

.cnm-palette-recent-chip:hover,
.cnm-palette-recent-chip:focus-visible {
    border-color: rgba(242, 184, 75, 0.55);
    color: #F4F7FC;
    background: #162238;
    outline: none;
}

.cnm-palette-recent-chip span[aria-hidden="true"] {
    color: #F2B84B;
}

.cnm-palette-recent-label {
    min-width: 0;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: 220px;
}

.cnm-palette-toast {
    display: none;
    margin: 10px 18px 0;
    padding: 9px 12px;
    border-radius: 9px;
    font-size: 13px;
    font-weight: 600;
    background: rgba(56, 189, 248, 0.1);
    border: 1px solid rgba(56, 189, 248, 0.35);
    color: #7DD3FC;
}

.cnm-palette-toast.is-visible {
    display: block;
    animation: cnmPaletteSlideIn 0.15s ease-out;
}

.cnm-palette-toast.is-success {
    background: rgba(16, 185, 129, 0.12);
    border-color: rgba(52, 211, 153, 0.45);
    color: #34D399;
}

.cnm-palette-toast.is-warn {
    background: rgba(242, 184, 75, 0.12);
    border-color: rgba(242, 184, 75, 0.45);
    color: #F2B84B;
}

.cnm-palette-toast.is-error {
    background: rgba(239, 68, 68, 0.12);
    border-color: rgba(248, 113, 113, 0.45);
    color: #FCA5A5;
}

.cnm-palette-telemetry {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
    padding: 8px 18px;
    border-top: 1px solid #2B3B52;
    background: #0A111D;
    min-height: 40px;
    box-sizing: border-box;
}

.cnm-palette-telemetry-chip {
    display: inline-flex;
    align-items: center;
    padding: 3px 9px;
    border-radius: 999px;
    font-size: 11.5px;
    font-weight: 700;
    background: rgba(255, 255, 255, 0.05);
    border: 1px solid rgba(255, 255, 255, 0.1);
    color: #BBC7D8;
    white-space: nowrap;
}

.cnm-palette-telemetry-chip.is-streak {
    color: #FDBA74;
    border-color: rgba(251, 146, 60, 0.4);
    background: rgba(251, 146, 60, 0.1);
}

.cnm-palette-telemetry-chip.is-level,
.cnm-palette-telemetry-chip.is-marks {
    color: #F2B84B;
    border-color: rgba(242, 184, 75, 0.35);
    background: rgba(242, 184, 75, 0.1);
}

.cnm-palette-telemetry-chip.is-vibe {
    color: #7DD3FC;
    border-color: rgba(56, 189, 248, 0.35);
    background: rgba(56, 189, 248, 0.1);
}

.cnm-palette-telemetry[data-state="stale"] .cnm-palette-telemetry-chip {
    opacity: 0.78;
}

.cnm-palette-telemetry-muted {
    font-size: 12px;
    color: #7E8DA4;
}

.cnm-palette-breathe {
    padding: 18px 20px 20px;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 10px;
    text-align: center;
}

.cnm-palette-breathe[hidden] {
    display: none !important;
}

.cnm-palette-box.is-breathe-mode .cnm-palette-body {
    display: none;
}

.cnm-palette-breathe-head {
    width: 100%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}

.cnm-palette-breathe-eyebrow {
    font-size: 11.5px;
    font-weight: 800;
    letter-spacing: 0.07em;
    text-transform: uppercase;
    color: #F2B84B;
}

.cnm-palette-breathe-remaining {
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    font-size: 12px;
    font-weight: 700;
    color: #BBC7D8;
    padding: 3px 9px;
    border-radius: 999px;
    border: 1px solid #2B3B52;
    background: #111A2B;
}

.cnm-palette-breathe-stage {
    position: relative;
    width: 168px;
    height: 168px;
    max-width: 100%;
}

.cnm-palette-breathe-svg {
    display: block;
    width: 100%;
    height: 100%;
    filter: drop-shadow(0 0 14px rgba(242, 184, 75, 0.25));
}

.cnm-palette-breathe-ring {
    transition: stroke-dashoffset 0.22s linear, stroke 0.4s ease;
}

.cnm-palette-breathe-core {
    fill: rgba(242, 184, 75, 0.16);
    stroke: rgba(242, 184, 75, 0.45);
    stroke-width: 1.5;
    transition: r 0.22s linear;
}

.cnm-palette-breathe[data-phase="exhale"] .cnm-palette-breathe-ring,
.cnm-palette-breathe[data-phase="hold_empty"] .cnm-palette-breathe-ring {
    stroke: #38BDF8;
}

.cnm-palette-breathe[data-phase="done"] .cnm-palette-breathe-ring {
    stroke: #34D399;
}

.cnm-palette-breathe-readout {
    position: absolute;
    inset: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    pointer-events: none;
}

.cnm-palette-breathe-phase {
    font-size: 17px;
    font-weight: 800;
    color: #F4F7FC;
    line-height: 1.2;
}

.cnm-palette-breathe-count {
    font-size: 26px;
    font-weight: 900;
    color: #F2B84B;
    font-variant-numeric: tabular-nums;
    line-height: 1.1;
}

.cnm-palette-breathe-hint {
    margin: 0;
    font-size: 13px;
    color: #BBC7D8;
    max-width: 42ch;
    min-height: 2.6em;
}

.cnm-palette-breathe-actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    justify-content: center;
}

.cnm-palette-breathe-btn {
    min-height: 44px;
    min-width: 44px;
    padding: 8px 16px;
    border-radius: 10px;
    border: 1px solid #2B3B52;
    background: #111A2B;
    color: #F4F7FC;
    font-family: inherit;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
}

.cnm-palette-breathe-btn:hover,
.cnm-palette-breathe-btn:focus-visible {
    border-color: rgba(242, 184, 75, 0.55);
    outline: none;
}

.cnm-palette-breathe-btn.is-primary {
    background: #F2B84B;
    border-color: #F2B84B;
    color: #17120A;
}

@media (prefers-reduced-motion: reduce) {
    .cnm-palette-breathe-ring,
    .cnm-palette-breathe-core,
    .cnm-palette-toast.is-visible {
        transition: none;
        animation: none;
    }
}

@media (max-width: 640px) {
    .cnm-palette-recent {
        padding: 0 14px 10px;
    }
    .cnm-palette-recent-label {
        max-width: 150px;
    }
    .cnm-palette-telemetry {
        padding: 8px 14px;
    }
    .cnm-palette-toast {
        margin: 10px 14px 0;
    }
    .cnm-palette-slash {
        margin-right: 4px;
    }
}

@media (max-width: 360px) {
    .cnm-palette-breathe-stage {
        width: 140px;
        height: 140px;
    }
    .cnm-palette-item-sub {
        display: none !important;
    }
}

/* Wave 4: Quick-Tiles Touch Grid & Master Shortcut Cheat-Sheet */
.cnm-palette-quick-tiles {
    padding: 4px 12px 12px;
    border-bottom: 1px solid rgba(43, 59, 82, 0.55);
    margin-bottom: 8px;
    box-sizing: border-box;
}

.cnm-palette-quick-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(128px, 1fr));
    gap: 8px;
}

.cnm-palette-quick-tile {
    min-height: 50px;
    padding: 8px 10px;
    border-radius: 10px;
    border: 1px solid #2B3B52;
    background: #111A2B;
    color: #F4F7FC;
    font-family: inherit;
    text-decoration: none;
    display: flex;
    align-items: center;
    gap: 8px;
    cursor: pointer;
    min-width: 0;
    box-sizing: border-box;
    text-align: left;
    transition: transform 0.14s ease, border-color 0.14s ease, background 0.14s ease;
}

.cnm-palette-quick-tile:hover,
.cnm-palette-quick-tile:focus-visible {
    border-color: rgba(242, 184, 75, 0.65);
    background: rgba(22, 34, 56, 0.96);
    outline: none;
}

.cnm-palette-quick-tile--gold {
    border-color: rgba(242, 184, 75, 0.36);
    background: linear-gradient(135deg, rgba(242, 184, 75, 0.12), rgba(17, 26, 43, 0.95));
}

.cnm-palette-quick-tile--cyan {
    border-color: rgba(56, 189, 248, 0.36);
    background: linear-gradient(135deg, rgba(56, 189, 248, 0.12), rgba(17, 26, 43, 0.95));
}

.cnm-palette-quick-tile--emerald {
    border-color: rgba(52, 211, 153, 0.36);
    background: linear-gradient(135deg, rgba(16, 185, 129, 0.12), rgba(17, 26, 43, 0.95));
}

.cnm-palette-quick-tile--purple {
    border-color: rgba(192, 132, 252, 0.36);
    background: linear-gradient(135deg, rgba(168, 85, 247, 0.12), rgba(17, 26, 43, 0.95));
}

.cnm-palette-quick-tile.is-active-vibe {
    border-color: #34D399;
    box-shadow: 0 0 0 1px rgba(52, 211, 153, 0.35);
}

.cnm-palette-quick-emoji {
    font-size: 17px;
    line-height: 1;
    flex-shrink: 0;
}

.cnm-palette-quick-text {
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.cnm-palette-quick-label {
    font-size: 12.5px;
    font-weight: 800;
    color: #F4F7FC;
    line-height: 1.2;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.cnm-palette-quick-sub {
    font-size: 10.5px;
    color: #9FB0C7;
    line-height: 1.25;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.cnm-palette-keys {
    padding: 16px 18px;
    max-height: min(62vh, 440px);
    overflow-y: auto;
    box-sizing: border-box;
}

.cnm-palette-keys[hidden] {
    display: none !important;
}

.cnm-palette-box.is-keys-mode .cnm-palette-body {
    display: none;
}

.cnm-palette-keys-head {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 12px;
}

.cnm-palette-keys-sub {
    margin: 3px 0 0;
    font-size: 12px;
    color: #9FB0C7;
}

.cnm-palette-keys-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px;
}

.cnm-palette-keys-card {
    background: #0B1324;
    border: 1px solid #23354E;
    border-radius: 10px;
    padding: 10px 12px;
    min-width: 0;
    box-sizing: border-box;
}

.cnm-palette-keys-group-title {
    margin: 0 0 8px;
    font-size: 12px;
    font-weight: 800;
    color: #F2B84B;
    letter-spacing: 0.03em;
}

.cnm-palette-key-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 8px;
    padding: 4px 0;
    font-size: 12px;
    color: #D7E1F0;
    border-bottom: 1px solid rgba(255, 255, 255, 0.05);
}

.cnm-palette-key-row:last-child {
    border-bottom: none;
}

.cnm-palette-footer-actions {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.cnm-palette-keys-trigger {
    min-height: 36px;
    padding: 5px 11px;
    border-radius: 8px;
    border: 1px solid rgba(242, 184, 75, 0.38);
    background: rgba(242, 184, 75, 0.1);
    color: #F2B84B;
    font-family: inherit;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    box-sizing: border-box;
}

.cnm-palette-keys-trigger:hover,
.cnm-palette-keys-trigger.is-active {
    background: rgba(242, 184, 75, 0.22);
    border-color: #F2B84B;
    color: #F4F7FC;
}

@media (max-width: 640px) {
    .cnm-palette-quick-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .cnm-palette-quick-tile {
        min-height: 52px;
    }
    .cnm-palette-keys-grid {
        grid-template-columns: 1fr;
    }
    .cnm-palette-keys {
        padding: 14px;
    }
    .cnm-palette-keys-trigger {
        min-height: 44px;
        padding: 6px 12px;
    }
}

@media (max-width: 350px) {
    .cnm-palette-quick-sub {
        display: none;
    }
    .cnm-palette-quick-tile {
        padding: 8px;
        gap: 6px;
    }
    .cnm-palette-brand-tag {
        display: none;
    }
}
</style>

<script src="<?php echo esc_url($paletteJsUrl); ?>" defer></script>

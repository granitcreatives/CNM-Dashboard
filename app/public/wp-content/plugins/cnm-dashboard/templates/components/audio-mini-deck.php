<?php
/**
 * Shared Component: Docked Adaptive Audio Mini-Deck (Gamified Rank Arena Mode)
 *
 * Strictly hidden in Simple Mode via html[data-cnm-mode="simple"] CSS rules.
 * Uses inline SVGs (zero raw OS emojis) and >= 44px touch targets.
 */
if (!defined('ABSPATH')) {
    exit;
}

$deckStudentId = isset($studentId) ? (int) $studentId : (function_exists('get_current_user_id') ? (int) get_current_user_id() : 0);
$deckPrefs = function_exists('cnm_get_student_preferences') ? cnm_get_student_preferences($deckStudentId) : [];
$deckTools = is_array($deckPrefs['tools'] ?? null) ? $deckPrefs['tools'] : [];
$deckTrack = (string) ($deckTools['music_track'] ?? 'auto');
$deckVol = max(0, min(100, (int) ($deckTools['focus_volume'] ?? 45)));
$deckSfx = array_key_exists('sfx_enabled', $deckTools) ? (bool) $deckTools['sfx_enabled'] : true;
?>
<div class="cnm-audio-mini-deck cnm-gamified-only" id="cnmAudioMiniDeck" aria-label="Study Audio Deck" role="region">
    <button type="button" class="cnm-audio-mini-deck__btn" id="cnmAudioPlayToggle" aria-pressed="false" aria-label="Play or pause study soundtrack" title="Play study soundtrack">
        <svg id="cnmAudioPlayIcon" width="15" height="15" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="6 4 20 12 6 20 6 4"/></svg>
        <svg id="cnmAudioPauseIcon" width="15" height="15" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" hidden><rect x="6" y="4" width="4" height="16"/><rect x="14" y="4" width="4" height="16"/></svg>
    </button>
    <select class="cnm-audio-mini-deck__select" id="cnmAudioTrackSelect" aria-label="Select study soundtrack">
        <option value="auto" <?php selected($deckTrack, 'auto'); ?>>Auto-Match Room</option>
        <option value="lofi" <?php selected($deckTrack, 'lofi'); ?>>Velvet Lo-Fi Pulse</option>
        <option value="synthwave" <?php selected($deckTrack, 'synthwave'); ?>>Deep Focus Synth</option>
        <option value="kinetic" <?php selected($deckTrack, 'kinetic'); ?>>Speed Drill Tempo</option>
        <option value="ambient" <?php selected($deckTrack, 'ambient'); ?>>Analytical Ambient</option>
        <option value="gamma40" <?php selected($deckTrack, 'gamma40'); ?>>40Hz Gamma Focus</option>
        <option value="alpha10" <?php selected($deckTrack, 'alpha10'); ?>>10Hz Alpha Flow</option>
        <option value="rain" <?php selected($deckTrack, 'rain'); ?>>Light Rain</option>
        <option value="forest" <?php selected($deckTrack, 'forest'); ?>>Forest Stream</option>
        <option value="brown" <?php selected($deckTrack, 'brown'); ?>>Warm Brown Noise</option>
    </select>
    <input type="range" class="cnm-audio-mini-deck__vol" id="cnmAudioVolSlider" min="0" max="100" value="<?php echo esc_attr((string) $deckVol); ?>" aria-label="Study audio volume">
    <button type="button" class="cnm-audio-mini-deck__btn<?php echo $deckSfx ? ' is-playing' : ''; ?>" id="cnmAudioSfxToggle" aria-pressed="<?php echo $deckSfx ? 'true' : 'false'; ?>" title="Toggle XP and reward chimes" aria-label="Toggle reward sound effects">
        <span>SFX</span>
    </button>
</div>

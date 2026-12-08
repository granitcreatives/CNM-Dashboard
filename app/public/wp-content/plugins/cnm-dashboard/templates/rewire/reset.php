<?php
/**
 * REWIRE Slice 7: Reset Routine (pauseable, optional, non-judgmental).
 *
 * @var array $payload
 * @var int   $studentId
 */

$protocol = is_array($payload['reset_protocol'] ?? null) ? $payload['reset_protocol'] : ['steps' => []];
$steps    = is_array($protocol['steps'] ?? null) ? $protocol['steps'] : [];
$events   = is_array($payload['reset_events'] ?? null) ? $payload['reset_events'] : [];
$revision = (int) ($payload['revision'] ?? 1);

// Resume the most recent unfinished session, if any.
$active = null;
foreach ($events as $ev) {
    if (in_array($ev['status'] ?? '', ['in_progress', 'paused'], true)) {
        $active = $ev;
        break;
    }
}
$completedIds = $active ? (array) ($active['completed_steps'] ?? []) : [];
$currentStep  = $active ? (string) ($active['current_step'] ?? '') : '';
$status       = $active ? (string) ($active['status'] ?? '') : '';
$recent       = array_slice(array_filter($events, static fn($e) => ($e['status'] ?? '') === 'completed'), 0, 5);
?>
<div class="cnm-rewire-container" id="cnm-rewire-reset-root" data-rewire7-root="1"
     data-revision="<?php echo esc_attr((string) $revision); ?>"
     data-student-id="<?php echo esc_attr((string) $studentId); ?>"
     data-session-id="<?php echo esc_attr((string) ($active['session_id'] ?? '')); ?>">

    <div class="cnm-rewire-hero">
        <div class="cnm-rewire-hero-badge" data-cnm-lex="rewire.nav.reset"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('rewire.nav.reset', (int) $studentId, '2-Minute Calm Break') : 'REWIRE · Bio-Reset & Grounding'); ?></div>
        <h1 data-cnm-lex="rewire.reset.title"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('rewire.reset.title', (int) $studentId, '2-Minute Calm Break') : ($protocol['title'] ?? 'Reset & Refocus Routine')); ?></h1>
        <p class="cnm-rewire-hero-lead" data-cnm-lex="rewire.reset.sub"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('rewire.reset.sub', (int) $studentId, 'Take two quiet minutes to breathe and reset your mind before your next study session.') : ($protocol['lead'] ?? '')); ?></p>
        <div class="cnm-rewire-privacy-pill" role="status">
            <svg class="cnm-rw-svg-icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            <span><span class="cnm-rw-privacy-tag">[Private to student]</span> Your reset sessions are visible only to you.</span>
        </div>
    </div>

    <div id="cnm-rewire-toast" class="cnm-rewire-toast" role="alert" aria-live="polite">
        <span id="cnm-rewire-toast-text">Saved.</span>
    </div>

    <div id="cnm-rewire-conflict-banner" class="cnm-rewire-conflict-banner cnm-u-hidden" role="alert">
        <span id="cnm-rewire-conflict-msg">This page is out of date. Reload to continue.</span>
        <button type="button" class="cnm-rewire-btn cnm-rewire-btn-secondary" onclick="window.location.reload();">Reload &amp; Reconcile</button>
    </div>

    <!-- Wave 2: 3-Protocol Bio-Reset Engine (client-only pacer; nothing is saved or shared) -->
    <section class="cnm-rewire-card cnm-rw-bio" id="cnmRwBioResetEngine" aria-labelledby="cnmRwBioTitle">
        <div class="cnm-rw-bio-head">
            <div>
                <span class="cnm-rw-eyebrow">BIO-RESET ENGINE &middot; OPTIONAL &middot; STOP ANY TIME</span>
                <h2 class="cnm-rewire-card-title" id="cnmRwBioTitle">Pick a 1-minute reset</h2>
                <p class="cnm-rewire-card-sub">Simple breathing and attention exercises many students use before a study block or a mock. If anything feels uncomfortable, stop and breathe normally.</p>
            </div>
            <button type="button" class="cnm-rw-chip" id="cnmRwBioSoundToggle" aria-pressed="false">
                <svg id="cnmRwBioSoundIconOff" class="cnm-rw-svg-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M13.73 21a2 2 0 0 1-3.46 0"/><path d="M18.63 13A17.89 17.89 0 0 1 18 8"/><path d="M6.26 6.26A5.86 5.86 0 0 0 6 8c0 7-3 9-3 9h14"/><path d="M18 8a6 6 0 0 0-9.33-5"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                <svg id="cnmRwBioSoundIconOn" class="cnm-rw-svg-icon cnm-u-hidden" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                <span id="cnmRwBioSoundLabel">Chime: Off</span>
            </button>
        </div>

        <div class="cnm-rw-bio-protocols" role="radiogroup" aria-label="Choose a reset protocol">
            <button type="button" class="cnm-rw-bio-proto is-active" role="radio" aria-checked="true" tabindex="0" data-protocol="box">
                <strong>1. Box Breathing 4-4-4-4</strong>
                <span>Inhale 4 &middot; Hold 4 &middot; Exhale 4 &middot; Hold 4</span>
            </button>
            <button type="button" class="cnm-rw-bio-proto" role="radio" aria-checked="false" tabindex="-1" data-protocol="sigh">
                <strong>2. Double-Inhale Sigh</strong>
                <span>Inhale 2s + top-up 1s &middot; Long exhale 6s</span>
            </button>
            <button type="button" class="cnm-rw-bio-proto" role="radio" aria-checked="false" tabindex="-1" data-protocol="ground">
                <strong>3. 5-4-3-2-1 Exam-Nerves Grounding</strong>
                <span>See 5 &middot; Feel 4 &middot; Hear 3 &middot; Smell 2 &middot; Notice 1</span>
            </button>
        </div>

        <div class="cnm-rw-bio-stage">
            <div class="cnm-rw-bio-ring-wrap">
                <svg class="cnm-rw-bio-ring" viewBox="0 0 200 200" aria-hidden="true" focusable="false">
                    <defs>
                        <linearGradient id="cnmRwBioGrad" x1="0" y1="0" x2="1" y2="1">
                            <stop offset="0%" stop-color="#F2B84B"/>
                            <stop offset="100%" stop-color="#4ADE80"/>
                        </linearGradient>
                    </defs>
                    <circle cx="100" cy="100" r="86" fill="none" stroke="#1E2C42" stroke-width="10"/>
                    <circle id="cnmRwBioRingProgress" cx="100" cy="100" r="86" fill="none" stroke="url(#cnmRwBioGrad)" stroke-width="10" stroke-linecap="round" stroke-dasharray="540.35" stroke-dashoffset="540.35" transform="rotate(-90 100 100)"/>
                </svg>
                <div class="cnm-rw-bio-orb" id="cnmRwBioOrb" aria-hidden="true"></div>
                <div class="cnm-rw-bio-center">
                    <span class="cnm-rw-bio-phase" id="cnmRwBioPhase" aria-live="polite">Ready</span>
                    <span class="cnm-rw-bio-count" id="cnmRwBioCount">64s</span>
                </div>
            </div>
            <div class="cnm-rw-bio-side">
                <p class="cnm-rw-bio-instruction" id="cnmRwBioInstruction">Press Start 1-Min Pacer here (or Begin below) whenever you are ready. Pause or stop at any point.</p>
                <p class="cnm-rw-bio-meta" id="cnmRwBioMeta">Round 0 of 4</p>
                <div class="cnm-rw-bio-actions">
                    <button type="button" class="cnm-rewire-btn cnm-rewire-btn-primary cnm-u-minh-44" id="cnmRwBioStartPause">
                        <svg id="cnmRwBioStartIcon" width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false"><polygon points="6 4 20 12 6 20 6 4"/></svg>
                        <svg id="cnmRwBioPauseIcon" width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false" class="cnm-u-hidden"><rect x="6" y="4" width="4" height="16"/><rect x="14" y="4" width="4" height="16"/></svg>
                        <span id="cnmRwBioStartLabel">Start 1-Min Pacer</span>
                    </button>
                    <button type="button" class="cnm-rewire-btn cnm-rewire-btn-ghost cnm-u-minh-44" id="cnmRwBioStop" disabled>Reset Pacer</button>
                </div>
            </div>
        </div>
    </section>

    <div class="cnm-rewire-card">
        <div class="cnm-rw7-checklist-head">
            <div>
                <h2 class="cnm-rewire-card-title">5-Step Study-Break Checklist</h2>
                <p class="cnm-rw7-wrap cnm-rw7-checklist-note" id="rw7-reset-note"><?php echo esc_html($protocol['note'] ?? ''); ?></p>
            </div>
            <span id="rw7-steps-progress-pill" class="cnm-rw7-progress-pill" aria-live="polite">
                <?php echo esc_html(count($completedIds) . ' of ' . count($steps) . ' steps checked'); ?>
            </span>
        </div>
        <?php
        $statusClass = 'is-idle';
        if ($status === 'paused') { $statusClass = 'is-paused'; }
        elseif ($status === 'in_progress') { $statusClass = 'is-running'; }
        ?>
        <p id="rw7-reset-status" class="cnm-rw7-status <?php echo esc_attr($statusClass); ?>" role="status" aria-live="polite">
            <?php
            if ($status === 'paused') { echo 'Paused. Resume whenever you are ready.'; }
            elseif ($status === 'in_progress') { echo 'In progress. Pause or stop any time.'; }
            else { echo 'Not started. Begin when you want a short reset.'; }
            ?>
        </p>

        <ol id="rw7-reset-steps" class="cnm-rw7-steps">
            <?php foreach ($steps as $stepIndex => $step):
                $sid  = (string) $step['id'];
                $done = in_array($sid, $completedIds, true);
                ?>
                <li class="cnm-rw7-step<?php echo $done ? ' is-done' : ''; ?><?php echo ($sid === $currentStep) ? ' is-current' : ''; ?>"
                    data-step-id="<?php echo esc_attr($sid); ?>"
                    <?php echo ($sid === $currentStep) ? 'aria-current="step"' : ''; ?>>
                    <span class="cnm-rw7-step-num" aria-hidden="true"><?php echo esc_html(sprintf('%02d', ((int) $stepIndex) + 1)); ?></span>
                    <div class="cnm-rw7-step-body">
                        <strong class="cnm-rw7-wrap"><?php echo esc_html($step['title']); ?></strong>
                        <span class="cnm-rw7-wrap"><?php echo esc_html($step['body']); ?></span>
                    </div>
                    <label class="cnm-rw7-check">
                        <input type="checkbox" class="rw7-step-done" <?php checked($done); ?>>
                        <span>Done</span>
                    </label>
                </li>
            <?php endforeach; ?>
        </ol>

        <div class="cnm-rw7-actions cnm-u-flex cnm-u-flex-wrap cnm-gap-2 cnm-u-items-center">
            <button type="button" id="btn-reset-start" class="cnm-rewire-btn cnm-rewire-btn-primary cnm-u-minh-44"><?php echo ($status === 'paused') ? 'Resume' : (($status === 'in_progress') ? 'Continue' : 'Begin'); ?></button>
            <button type="button" id="btn-reset-pause" class="cnm-rewire-btn cnm-rewire-btn-secondary cnm-u-minh-44">Pause</button>
            <button type="button" id="btn-reset-complete" class="cnm-rewire-btn cnm-rewire-btn-secondary cnm-u-minh-44 cnm-min-w-sm">&#10003; Finish &amp; Log Reset</button>
            <a href="<?php echo esc_url(site_url('/dashboard#today')); ?>" class="cnm-rewire-btn cnm-rewire-btn-primary" id="cnmResetReturnTodayBtn" style="display: <?php echo ($status === 'completed') ? 'inline-flex' : 'none'; ?>; min-height: 44px; text-decoration: none; align-items: center; justify-content: center;">Calm &amp; Ready &mdash; Return to Today&#39;s #1 Study Step &rarr;</a>
        </div>

        <div class="cnm-rewire-form-group cnm-u-mt-4">
            <div class="cnm-rw7-note-meta">
                <label for="reset-note" class="cnm-rewire-label cnm-u-mb-0">One thing I control right now (optional)</label>
                <span id="reset-note-counter" class="cnm-rw7-char-counter" aria-live="polite"><?php echo esc_html(strlen((string) ($active['note'] ?? '')) . ' / 500'); ?></span>
            </div>
            <textarea id="reset-note" class="cnm-rewire-textarea" maxlength="500" placeholder="e.g. Solve the next 5 questions calmly without checking the clock..."><?php echo esc_textarea((string) ($active['note'] ?? '')); ?></textarea>
            <span class="cnm-draft-indicator cnm-u-hidden" id="draft-ind-reset-note">Draft recovered</span>
        </div>
    </div>

    <div class="cnm-rewire-card" id="rw7-recent-resets-card">
        <h2 class="cnm-rewire-card-title">Recent resets</h2>
        <div id="rw7-recent-resets-list" class="cnm-rewire-entry-list">
            <?php if (empty($recent)): ?>
                <p class="cnm-rw7-empty" id="rw7-empty-resets">No completed resets logged yet &mdash; take a short pause whenever you want one.</p>
            <?php else: ?>
                <?php foreach ($recent as $r): ?>
                    <div class="cnm-rewire-entry-card rw7-recent-reset-item">
                        <span class="cnm-rewire-entry-date"><?php echo esc_html((string) ($r['updated_at'] ?? '')); ?></span>
                        <div class="cnm-rw7-wrap"><?php echo esc_html(count((array) ($r['completed_steps'] ?? [])) . ' of ' . count($steps) . ' steps completed'); ?></div>
                        <?php if (!empty($r['note'])): ?>
                            <div class="cnm-rw7-recent-note cnm-mt-2 cnm-fs-md cnm-text-muted cnm-italic">&ldquo;<?php echo esc_html((string) $r['note']); ?>&rdquo;</div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include __DIR__ . '/_slice7-js.php'; ?>
<?php
$rewireResetBoot = [
    'status' => (string) ($status ?: 'idle'),
];
?>
<script id="cnmRewireResetBoot" type="application/json"><?php echo wp_json_encode($rewireResetBoot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<?php
if (function_exists('cnm_enqueue_print_script')) {
    cnm_enqueue_print_script('js/rewire-widgets.js', 'cnm-rewire-widgets');
}
?>

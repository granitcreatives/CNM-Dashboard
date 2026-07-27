<?php
/**
 * Component: REWIRE -> Reset Engine (Mental Recovery Room)
 *
 * Premium wellness dashboard inspired by Calm, Headspace, Apple Health, Stoic.
 * Emotional tone: calm, peaceful, restorative.
 *
 * Layout:
 *  - Header bar with title + telemetry chips
 *  - Three-column grid: Left Sidebar | Center Workspace | Right Sidebar
 *  - Footer motivational strip
 *
 * @var object $dto DashboardDTO
 */

$targetExam  = get_user_meta( $dto->studentId, 'cnm_target_exam', true ) ?: 'JEE';
$streak      = (int) ( $dto->streakCount ?? 0 );
$totalXp     = (int) ( $dto->totalXp ?? 0 );
$hasData     = ! empty( $dto->readinessUnlocked );
$readiness   = $hasData ? (int) $dto->readinessScore : 72;

/* Weekly streak dots — last 7 days. Simple: if streak >= n, mark as done */
$weekDays = [ 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun' ];
$dayOfWeek = (int) date( 'N' ); /* 1 = Mon … 7 = Sun */
?>
<div class="cnm-re-wrapper" id="rewireResetWrapper">

    <!-- ══════════════════════════════════════════
         HEADER BAR
    ════════════════════════════════════════════ -->
    <div class="cnm-re-header">
        <div class="cnm-re-header-left">
            <div class="cnm-re-icon-badge">🔄</div>
            <div>
                <h2 class="cnm-re-title">Reset Engine</h2>
                <p class="cnm-re-subtitle">Pause. Reset. Realign. You've got this.</p>
            </div>
        </div>
        <div class="cnm-re-telemetry">
            <div class="cnm-re-chip">
                <span class="cnm-re-chip-lbl">Day Streak</span>
                <span class="cnm-re-chip-val" style="color: var(--primary-gold);">🔥 <?php echo $streak; ?> Days</span>
            </div>
            <div class="cnm-re-chip">
                <span class="cnm-re-chip-lbl">Total XP</span>
                <span class="cnm-re-chip-val" style="color: #A78BFA;"><?php echo number_format( $totalXp ); ?> XP</span>
            </div>
            <div class="cnm-re-chip">
                <span class="cnm-re-chip-lbl">Student</span>
                <span class="cnm-re-chip-val" style="color: var(--text-primary);"><?php echo esc_html( $dto->userName ); ?></span>
            </div>
            <div class="cnm-re-chip">
                <span class="cnm-re-chip-lbl">Program</span>
                <span class="cnm-re-chip-val" style="color: #60A5FA;"><?php echo esc_html( $targetExam ); ?> OS</span>
            </div>
        </div>
    </div>

    <!-- ══════════════════════════════════════════
         THREE-COLUMN GRID
    ════════════════════════════════════════════ -->
    <div class="cnm-re-grid">

        <!-- ─── LEFT SIDEBAR ─── -->
        <div class="cnm-re-left-col">

            <!-- Weekly Streak Snapshot -->
            <div class="cnm-card cnm-glass-card cnm-re-card">
                <div class="cnm-re-card-hdr">
                    <span class="cnm-re-card-title">📅 Weekly Streak</span>
                    <span class="cnm-badge-gold" style="font-size:9.5px; padding:2px 8px;">LIVE</span>
                </div>
                <div class="cnm-re-week-dots">
                    <?php foreach ( $weekDays as $i => $day ) :
                        $filled = ( $i < $dayOfWeek && $streak >= ( $dayOfWeek - $i ) );
                    ?>
                    <div class="cnm-re-day-dot <?php echo $filled ? 'active' : ''; ?>">
                        <div class="cnm-re-dot"></div>
                        <span><?php echo $day; ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
                <div style="margin-top:12px; display:flex; gap:16px;">
                    <div>
                        <span class="cnm-re-stat-lbl">Current Streak</span>
                        <div class="cnm-re-stat-val" style="color:var(--primary-gold);"><?php echo $streak; ?> days</div>
                    </div>
                    <div>
                        <span class="cnm-re-stat-lbl">Consistency</span>
                        <div class="cnm-re-stat-val" style="color:#A78BFA;"><?php echo min(100, round($streak / 30 * 100)); ?>%</div>
                    </div>
                </div>
            </div>

            <!-- Recommended Reset Tools -->
            <div class="cnm-card cnm-glass-card cnm-re-card" style="margin-top:16px;">
                <div class="cnm-re-card-hdr">
                    <span class="cnm-re-card-title">🎯 Recommended Resets</span>
                </div>
                <div style="display:flex; flex-direction:column; gap:8px; margin-top:12px;">
                    <?php
                    $tools = [
                        ['🚶', 'Mindful Walk',    '10 min outdoor break',  '#10B981'],
                        ['🙏', 'Gratitude Log',   '3-minute reflection',   '#A78BFA'],
                        ['🧘', 'Stretch Break',   '5 min body movement',   '#60A5FA'],
                        ['🎵', 'Calm Music',      'Lo-fi focus session',   '#F59E0B'],
                        ['📊', 'Focus Metrics',   'Review your telemetry', '#E879F9'],
                    ];
                    foreach ( $tools as $t ) :
                    ?>
                    <div class="cnm-re-tool-row">
                        <div style="display:flex; align-items:center; gap:10px;">
                            <div class="cnm-re-tool-icon" style="background:<?php echo $t[3]; ?>22; border-color:<?php echo $t[3]; ?>44; color:<?php echo $t[3]; ?>;">
                                <?php echo $t[0]; ?>
                            </div>
                            <div>
                                <div style="font-size:12.5px; font-weight:700; color:var(--text-primary);"><?php echo $t[1]; ?></div>
                                <div style="font-size:11px; color:var(--text-muted);"><?php echo $t[2]; ?></div>
                            </div>
                        </div>
                        <button class="cnm-re-mini-btn" style="border-color:<?php echo $t[3]; ?>55; color:<?php echo $t[3]; ?>;">Start</button>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Focus vs Recovery Doughnut -->
            <div class="cnm-card cnm-glass-card cnm-re-card" style="margin-top:16px;">
                <div class="cnm-re-card-hdr">
                    <span class="cnm-re-card-title">📈 Weekly Balance</span>
                </div>
                <div style="display:flex; align-items:center; justify-content:center; gap:20px; margin-top:14px;">
                    <!-- SVG doughnut -->
                    <div style="position:relative; width:80px; height:80px; flex-shrink:0;">
                        <svg width="80" height="80" viewBox="0 0 80 80">
                            <circle cx="40" cy="40" r="30" fill="none" stroke="rgba(255,255,255,0.05)" stroke-width="10"/>
                            <circle cx="40" cy="40" r="30" fill="none" stroke="#A78BFA" stroke-width="10"
                                    stroke-dasharray="<?php echo 188 * 0.68; ?> 188"
                                    stroke-dashoffset="0" stroke-linecap="round"
                                    style="transform:rotate(-90deg);transform-origin:center;"/>
                            <circle cx="40" cy="40" r="30" fill="none" stroke="#10B981" stroke-width="10"
                                    stroke-dasharray="<?php echo 188 * 0.32; ?> 188"
                                    stroke-dashoffset="<?php echo -(188 * 0.68); ?>" stroke-linecap="round"
                                    style="transform:rotate(-90deg);transform-origin:center;"/>
                        </svg>
                        <span style="position:absolute; inset:0; display:flex; align-items:center; justify-content:center; font-size:11px; font-weight:800; color:var(--text-primary);">68%</span>
                    </div>
                    <div style="display:flex; flex-direction:column; gap:8px;">
                        <div style="display:flex; align-items:center; gap:8px;">
                            <span style="width:10px; height:10px; border-radius:50%; background:#A78BFA; display:inline-block;"></span>
                            <span style="font-size:12px; color:var(--text-secondary);">Focus <strong style="color:#A78BFA;">68%</strong></span>
                        </div>
                        <div style="display:flex; align-items:center; gap:8px;">
                            <span style="width:10px; height:10px; border-radius:50%; background:#10B981; display:inline-block;"></span>
                            <span style="font-size:12px; color:var(--text-secondary);">Recovery <strong style="color:#10B981;">32%</strong></span>
                        </div>
                    </div>
                </div>
            </div>

        </div>

        <!-- ─── CENTER WORKSPACE ─── -->
        <div class="cnm-re-center-col">

            <!-- Hero Wellness Banner -->
            <div class="cnm-card cnm-re-hero-card">
                <div class="cnm-re-hero-glow"></div>
                <div style="position:relative; z-index:1;">
                    <span class="cnm-re-hero-badge">MENTAL RECOVERY ROOM</span>
                    <h3 class="cnm-re-hero-headline">"It's okay to feel overwhelmed."</h3>
                    <p class="cnm-re-hero-body">
                        Reset is not quitting. Reset is recharging.<br>
                        You don't have to be perfect. You just have to <strong style="color:#A78BFA;">continue</strong>.
                    </p>
                    <!-- Decorative wellness gradient bar -->
                    <div class="cnm-re-hero-bar">
                        <div class="cnm-re-hero-bar-fill"></div>
                    </div>
                </div>
            </div>

            <!-- Breathing Engine -->
            <div class="cnm-card cnm-glass-card cnm-re-card" style="margin-top:16px; text-align:center;">
                <div class="cnm-re-card-hdr" style="justify-content:center; border-bottom:1px solid var(--border-color); padding-bottom:10px;">
                    <span class="cnm-re-card-title" style="font-size:15px;">🫁 Breathing Engine</span>
                </div>

                <!-- Animated Ring -->
                <div class="cnm-re-breath-ring-wrap" style="margin-top:24px;">
                    <div class="cnm-re-breath-ring" id="reBreathRing">
                        <div class="cnm-re-breath-inner">
                            <span class="cnm-re-breath-phase" id="reBreathPhase">Inhale</span>
                            <span class="cnm-re-breath-timer" id="reBreathTimer">4</span>
                            <span class="cnm-re-breath-label">seconds</span>
                        </div>
                    </div>
                </div>

                <!-- Breathing Timeline -->
                <div class="cnm-re-breath-timeline" style="margin-top:20px;">
                    <?php
                    $phases = [
                        ['1', 'Inhale', '4s'],
                        ['2', 'Hold',   '4s'],
                        ['3', 'Exhale', '6s'],
                        ['4', 'Hold',   '2s'],
                    ];
                    foreach ( $phases as $pi => $ph ) :
                    ?>
                    <div class="cnm-re-tl-step <?php echo $pi === 0 ? 'active' : ''; ?>" id="reTlStep<?php echo $pi; ?>">
                        <div class="cnm-re-tl-num"><?php echo $ph[0]; ?></div>
                        <div class="cnm-re-tl-lbl"><?php echo $ph[1]; ?></div>
                        <div class="cnm-re-tl-dur"><?php echo $ph[2]; ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <!-- Controls -->
                <div style="display:flex; gap:12px; justify-content:center; margin-top:18px;">
                    <button class="cnm-btn cnm-btn--primary" id="reBreathBtn"
                            style="background:linear-gradient(135deg,#7C3AED,#A78BFA); border-color:transparent; color:#fff; font-weight:800; height:42px; min-width:140px;">
                        ▶ Start Breathing
                    </button>
                    <button class="cnm-re-mini-btn" id="reBreathReset" style="height:42px;">Reset</button>
                </div>
            </div>

            <!-- Reflection Quote -->
            <div class="cnm-card cnm-re-quote-card" style="margin-top:16px;">
                <div class="cnm-re-quote-icon">❝</div>
                <blockquote class="cnm-re-quote-text">
                    "You are not your thoughts.<br>You are the one who <span style="color:#A78BFA;">chooses again</span>."
                </blockquote>
                <div class="cnm-re-quote-attr">— REWIRE Reset Engine</div>
            </div>

            <!-- Today's Reset Reminder -->
            <div class="cnm-card cnm-re-reminder-card" style="margin-top:16px;">
                <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:16px; flex-wrap:wrap;">
                    <div>
                        <span class="cnm-label-small" style="color:#A78BFA;">TODAY'S RESET REMINDER</span>
                        <h4 style="font-size:15px; font-weight:800; color:var(--text-primary); margin:6px 0 6px 0;">
                            Your brain needs recovery to perform at its best.
                        </h4>
                        <p style="font-size:12.5px; color:var(--text-secondary); margin:0; line-height:1.5;">
                            Elite performers build recovery cycles into their schedule — not as a weakness, but as a performance protocol.
                        </p>
                    </div>
                    <button class="cnm-btn cnm-btn--primary"
                            style="background:linear-gradient(135deg,#7C3AED,#A78BFA); border-color:transparent; color:#fff; font-weight:800; height:44px; white-space:nowrap;"
                            onclick="alert('Starting Reset Break... Breathing Engine activated.')">
                        ☕ Take a Reset Break
                    </button>
                </div>
            </div>

        </div>

        <!-- ─── RIGHT SIDEBAR ─── -->
        <div class="cnm-re-right-col">

            <!-- Choose Your Reset Tool -->
            <div class="cnm-card cnm-glass-card cnm-re-card">
                <div class="cnm-re-card-hdr">
                    <span class="cnm-re-card-title">🛠️ Choose Reset Tool</span>
                </div>
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px; margin-top:12px;">
                    <?php
                    $toolCards = [
                        ['📦', 'Box Breathing',     '#7C3AED'],
                        ['🌿', 'Nature Sounds',     '#059669'],
                        ['📝', 'Thought Dump',      '#D97706'],
                        ['💛', 'Positive Reminder', '#E879F9'],
                        ['📒', 'Reset Journal',     '#60A5FA'],
                    ];
                    foreach ( $toolCards as $tc ) :
                    ?>
                    <button class="cnm-re-tool-card" style="border-color:<?php echo $tc[2]; ?>44;">
                        <span style="font-size:18px;"><?php echo $tc[0]; ?></span>
                        <span style="font-size:11.5px; font-weight:700; color:var(--text-primary);"><?php echo $tc[1]; ?></span>
                    </button>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Reset Journal Card -->
            <div class="cnm-card cnm-glass-card cnm-re-card" style="margin-top:14px; border-left:4px solid #60A5FA;">
                <div class="cnm-re-card-hdr">
                    <span class="cnm-re-card-title" style="color:#60A5FA;">📒 Reset Journal</span>
                </div>
                <p style="font-size:12px; color:var(--text-secondary); margin:10px 0 10px 0;">
                    Write your thoughts. Clear your mind. Return stronger.
                </p>
                <textarea class="cnm-input" style="height:70px; resize:none; font-size:12px; padding:10px; background:rgba(0,0,0,0.3);"
                          placeholder="What's on your mind right now?..."></textarea>
                <button class="cnm-btn cnm-btn--secondary" style="margin-top:10px; width:100%; justify-content:center; height:36px; font-size:12px; font-weight:700;">
                    📒 Open Journal
                </button>
            </div>

            <!-- Quick Reset 2-Minute Checklist -->
            <div class="cnm-card cnm-glass-card cnm-re-card" style="margin-top:14px;">
                <div class="cnm-re-card-hdr">
                    <span class="cnm-re-card-title">⚡ Quick Reset (2 Min)</span>
                    <div class="cnm-re-mini-ring" id="reQuickRing">
                        <svg width="38" height="38" viewBox="0 0 38 38">
                            <circle cx="19" cy="19" r="15" fill="none" stroke="rgba(255,255,255,0.06)" stroke-width="3"/>
                            <circle cx="19" cy="19" r="15" fill="none" stroke="#A78BFA" stroke-width="3"
                                    stroke-dasharray="94" stroke-dashoffset="94" stroke-linecap="round"
                                    style="transform:rotate(-90deg);transform-origin:center; transition:stroke-dashoffset 1s linear;"
                                    id="reQuickArc"/>
                        </svg>
                        <span style="position:absolute; font-size:9px; font-weight:800; color:#A78BFA;" id="reQuickTime">2:00</span>
                    </div>
                </div>
                <div style="display:flex; flex-direction:column; gap:7px; margin-top:12px;">
                    <?php
                    $steps = [
                        'Close your eyes',
                        'Take 3 deep breaths',
                        'Focus on what you control',
                        'Choose one small action',
                        'Return to your mission',
                    ];
                    foreach ( $steps as $si => $step ) :
                    ?>
                    <label class="cnm-pz-check" style="font-size:12px;">
                        <input type="checkbox" id="reQuickCheck<?php echo $si; ?>"> <span><?php echo $step; ?></span>
                    </label>
                    <?php endforeach; ?>
                </div>
                <button class="cnm-btn cnm-btn--primary"
                        style="margin-top:12px; width:100%; justify-content:center; height:36px; font-size:12px; font-weight:800; background:linear-gradient(135deg,#7C3AED,#A78BFA); border-color:transparent; color:#fff;"
                        id="reQuickBtn">
                    ▶ Start 2-Min Reset
                </button>
            </div>

            <!-- Recent Resets -->
            <div class="cnm-card cnm-glass-card cnm-re-card" style="margin-top:14px;">
                <div class="cnm-re-card-hdr">
                    <span class="cnm-re-card-title">🕐 Recent Resets</span>
                    <button class="cnm-re-mini-btn">View All</button>
                </div>
                <div style="display:flex; flex-direction:column; gap:8px; margin-top:10px;">
                    <?php
                    $resets = [
                        [ 'date' => 'Today, 11:30 AM', 'reason' => 'Post-Mock Stress',   'dur' => '5 min',  'col' => '#A78BFA' ],
                        [ 'date' => 'Yesterday, 4 PM', 'reason' => 'Exam Anxiety',       'dur' => '10 min', 'col' => '#60A5FA' ],
                        [ 'date' => '20 Jul, 9 PM',    'reason' => 'Mental Fatigue',     'dur' => '15 min', 'col' => '#10B981' ],
                    ];
                    foreach ( $resets as $r ) :
                    ?>
                    <div style="padding:9px 12px; background:rgba(255,255,255,0.02); border:1px solid var(--border-color); border-radius:8px; border-left:3px solid <?php echo $r['col']; ?>;">
                        <div style="display:flex; justify-content:space-between; align-items:center;">
                            <div>
                                <div style="font-size:12px; font-weight:700; color:var(--text-primary);"><?php echo $r['reason']; ?></div>
                                <div style="font-size:10.5px; color:var(--text-muted);"><?php echo $r['date']; ?></div>
                            </div>
                            <span style="font-size:10.5px; font-weight:700; color:<?php echo $r['col']; ?>; padding:2px 8px; background:<?php echo $r['col']; ?>22; border-radius:10px;"><?php echo $r['dur']; ?></span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Future-Ready AI Slot -->
            <div class="cnm-card cnm-glass-card cnm-re-card" style="margin-top:14px; border-left:4px solid var(--primary-gold); opacity:0.85;">
                <div class="cnm-re-card-hdr">
                    <span class="cnm-re-card-title" style="color:var(--primary-gold);">🤖 AI Burnout Detection</span>
                </div>
                <p style="font-size:11.5px; color:var(--text-muted); margin:8px 0 0 0; line-height:1.5;">
                    AI Coach will detect burnout signatures from your telemetry and generate personalized recovery recommendations.
                </p>
                <span class="cnm-label-small" style="color:var(--primary-gold); margin-top:6px; display:block;">COMING SOON</span>
            </div>

        </div>

    </div>

    <!-- ══════════════════════════════════════════
         FOOTER MOTIVATIONAL BANNER
    ════════════════════════════════════════════ -->
    <div class="cnm-re-footer-banner" style="margin-top:20px;">
        <div class="cnm-re-footer-text">
            "The strongest athletes in the world don't avoid rest — they <span style="color:#A78BFA;">engineer it</span>."
        </div>
        <div class="cnm-re-footer-sub">— CNM Reset Engine Protocol</div>
    </div>

</div>

<!-- ══════════════════════════════════════════
     BREATHING ENGINE JAVASCRIPT
════════════════════════════════════════════ -->
<script>
(function() {
    'use strict';

    /* ── Breathing Engine ── */
    var breathPhases = [
        { name: 'Inhale', dur: 4, tlIdx: 0 },
        { name: 'Hold',   dur: 4, tlIdx: 1 },
        { name: 'Exhale', dur: 6, tlIdx: 2 },
        { name: 'Hold',   dur: 2, tlIdx: 3 },
    ];
    var bPhaseIdx = 0, bCount = 0, bTimer = null, bRunning = false;

    var ring   = document.getElementById('reBreathRing');
    var phase  = document.getElementById('reBreathPhase');
    var timer  = document.getElementById('reBreathTimer');
    var btn    = document.getElementById('reBreathBtn');
    var rstBtn = document.getElementById('reBreathReset');

    function setTlActive(idx) {
        for (var i = 0; i < 4; i++) {
            var el = document.getElementById('reTlStep' + i);
            if (el) el.classList.toggle('active', i === idx);
        }
    }

    function breathTick() {
        var cur = breathPhases[bPhaseIdx];
        if (timer) timer.textContent = bCount;
        if (phase) phase.textContent = cur.name;

        /* ring class */
        if (ring) {
            ring.className = 'cnm-re-breath-ring';
            if (cur.name === 'Inhale') ring.classList.add('inhale');
            else if (cur.name === 'Exhale') ring.classList.add('exhale');
            else ring.classList.add('hold');
        }
        setTlActive(cur.tlIdx);

        bCount--;
        if (bCount < 0) {
            bPhaseIdx = (bPhaseIdx + 1) % breathPhases.length;
            bCount = breathPhases[bPhaseIdx].dur;
        }
    }

    function startBreath() {
        if (bRunning) {
            clearInterval(bTimer);
            bRunning = false;
            if (btn) btn.textContent = '▶ Start Breathing';
            if (ring) ring.className = 'cnm-re-breath-ring';
            return;
        }
        bRunning = true;
        bPhaseIdx = 0;
        bCount = breathPhases[0].dur;
        if (btn) btn.textContent = '⏸ Pause';
        breathTick();
        bTimer = setInterval(breathTick, 1000);
    }

    function resetBreath() {
        clearInterval(bTimer);
        bRunning = false;
        bPhaseIdx = 0;
        bCount = breathPhases[0].dur;
        if (timer) timer.textContent = breathPhases[0].dur;
        if (phase) phase.textContent = breathPhases[0].name;
        if (ring) ring.className = 'cnm-re-breath-ring';
        if (btn) btn.textContent = '▶ Start Breathing';
        setTlActive(0);
    }

    if (btn)    btn.addEventListener('click', startBreath);
    if (rstBtn) rstBtn.addEventListener('click', resetBreath);

    /* ── Quick 2-Min Reset Timer ── */
    var quickBtn  = document.getElementById('reQuickBtn');
    var quickArc  = document.getElementById('reQuickArc');
    var quickTime = document.getElementById('reQuickTime');
    var qTimer = null, qRunning = false, qSeconds = 120;

    function fmtTime(s) {
        return Math.floor(s / 60) + ':' + ('0' + (s % 60)).slice(-2);
    }

    function quickTick() {
        if (qSeconds <= 0) {
            clearInterval(qTimer);
            qRunning = false;
            if (quickBtn) quickBtn.textContent = '✓ Reset Complete!';
            if (quickTime) quickTime.textContent = '0:00';
            if (quickArc) quickArc.style.strokeDashoffset = '0';
            return;
        }
        qSeconds--;
        var pct = (120 - qSeconds) / 120;
        if (quickArc) quickArc.style.strokeDashoffset = (94 - 94 * pct).toFixed(2);
        if (quickTime) quickTime.textContent = fmtTime(qSeconds);
    }

    function startQuick() {
        if (qRunning) {
            clearInterval(qTimer);
            qRunning = false;
            if (quickBtn) quickBtn.textContent = '▶ Start 2-Min Reset';
            return;
        }
        qRunning = true;
        qSeconds = 120;
        if (quickBtn) quickBtn.textContent = '⏸ Pause';
        qTimer = setInterval(quickTick, 1000);
    }

    if (quickBtn) quickBtn.addEventListener('click', startQuick);

    /* ── Filter tabs (no-op visual) ── */
    document.querySelectorAll('.cnm-tab-btn').forEach(function(tb) {
        tb.addEventListener('click', function() {
            document.querySelectorAll('.cnm-tab-btn').forEach(function(x) { x.classList.remove('active'); });
            tb.classList.add('active');
        });
    });
})();
</script>

<style>
/* ════════════════════════════════════════════════════
   REWIRE → Reset Engine Presentation Styles
   Purple wellness theme, Calm / Headspace aesthetic
   ════════════════════════════════════════════════════ */

.cnm-re-wrapper {
    display: flex;
    flex-direction: column;
    font-family: inherit;
}

/* ── Header ── */
.cnm-re-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    background: var(--card-bg, rgba(20,20,20,0.65));
    border: 1px solid var(--border-color);
    border-radius: 16px;
    padding: 22px 26px;
    backdrop-filter: blur(14px);
    box-shadow: 0 8px 32px rgba(0,0,0,0.4);
    margin-bottom: 20px;
    border-left: 4px solid #7C3AED;
}
.cnm-re-header-left { display:flex; align-items:center; gap:14px; }
.cnm-re-icon-badge {
    width: 48px; height: 48px; border-radius: 14px;
    background: rgba(124,58,237,0.15); border: 1px solid rgba(124,58,237,0.35);
    display: flex; align-items: center; justify-content: center; font-size: 22px;
}
.cnm-re-title {
    font-size: 22px; font-weight: 800; margin: 0;
    background: linear-gradient(135deg,#A78BFA 0%,#FFFFFF 60%);
    -webkit-background-clip: text; -webkit-text-fill-color: transparent;
}
.cnm-re-subtitle { font-size: 12.5px; color: var(--text-secondary); margin: 3px 0 0; }

.cnm-re-telemetry { display:flex; gap:10px; flex-wrap:wrap; }
.cnm-re-chip {
    background: rgba(255,255,255,0.03); border: 1px solid var(--border-color);
    padding: 8px 14px; border-radius: 10px;
    display: flex; flex-direction: column; gap: 2px;
    min-width: 90px; text-align: center;
}
.cnm-re-chip-lbl { font-size:9.5px; text-transform:uppercase; letter-spacing:.5px; color:var(--text-muted); font-weight:700; }
.cnm-re-chip-val { font-size:13px; font-weight:800; }

/* ── Three-column grid ── */
.cnm-re-grid {
    display: grid;
    grid-template-columns: 240px 1fr 260px;
    gap: 16px;
    align-items: start;
}

/* ── Shared card base ── */
.cnm-re-card { padding: 18px; }
.cnm-re-card-hdr {
    display: flex; justify-content: space-between; align-items: center;
    margin-bottom: 2px;
}
.cnm-re-card-title {
    font-size: 13px; font-weight: 800; color: var(--text-primary);
}

/* ── Weekly streak dots ── */
.cnm-re-week-dots { display:flex; gap:6px; margin-top:12px; }
.cnm-re-day-dot { display:flex; flex-direction:column; align-items:center; gap:4px; flex:1; }
.cnm-re-dot {
    width: 24px; height: 24px; border-radius: 50%;
    background: rgba(255,255,255,0.06); border: 1px solid var(--border-color);
    transition: all 0.2s;
}
.cnm-re-day-dot.active .cnm-re-dot { background:#7C3AED; border-color:#A78BFA; box-shadow:0 0 8px #7C3AED88; }
.cnm-re-day-dot span { font-size:9px; color:var(--text-muted); font-weight:700; text-transform:uppercase; }
.cnm-re-stat-lbl { font-size:10px; text-transform:uppercase; letter-spacing:.4px; color:var(--text-muted); }
.cnm-re-stat-val { font-size:18px; font-weight:800; }

/* ── Recommended tools row ── */
.cnm-re-tool-row {
    display: flex; justify-content: space-between; align-items: center;
    padding: 10px 12px;
    background: rgba(255,255,255,0.02); border: 1px solid var(--border-color);
    border-radius: 8px; transition: background 0.2s;
}
.cnm-re-tool-row:hover { background: rgba(124,58,237,0.06); }
.cnm-re-tool-icon {
    width: 32px; height: 32px; border-radius: 8px; border: 1px solid;
    display: flex; align-items: center; justify-content: center; font-size: 15px;
}

/* ── Mini button ── */
.cnm-re-mini-btn {
    background: transparent; border: 1px solid var(--border-color);
    color: var(--text-secondary); padding: 4px 12px; border-radius: 6px;
    font-size: 11px; font-weight: 700; cursor: pointer; transition: all 0.2s;
}
.cnm-re-mini-btn:hover { border-color:#A78BFA; color:#A78BFA; }

/* ── Hero card ── */
.cnm-re-hero-card {
    position: relative; overflow: hidden;
    padding: 28px 26px;
    background: rgba(20,14,40,0.7);
    border: 1px solid rgba(124,58,237,0.4);
    border-radius: 20px;
    backdrop-filter: blur(16px);
    box-shadow: 0 0 40px rgba(124,58,237,0.18), 0 8px 32px rgba(0,0,0,0.4);
}
.cnm-re-hero-glow {
    position: absolute; top: -60px; right: -60px;
    width: 220px; height: 220px; border-radius: 50%;
    background: radial-gradient(circle, rgba(124,58,237,0.35) 0%, transparent 70%);
    pointer-events: none;
}
.cnm-re-hero-badge {
    font-size: 9.5px; font-weight: 700; letter-spacing: .8px;
    text-transform: uppercase; color: #A78BFA;
    background: rgba(124,58,237,0.15); border: 1px solid rgba(124,58,237,0.3);
    padding: 3px 10px; border-radius: 20px; display: inline-block;
}
.cnm-re-hero-headline {
    font-size: 20px; font-weight: 800; color: #fff;
    margin: 10px 0 8px; line-height: 1.3;
}
.cnm-re-hero-body { font-size: 13px; color: rgba(255,255,255,0.7); margin: 0; line-height: 1.6; }
.cnm-re-hero-bar {
    height: 4px; background: rgba(255,255,255,0.06);
    border-radius: 2px; margin-top: 20px; overflow: hidden;
}
.cnm-re-hero-bar-fill {
    height: 100%; width: 72%;
    background: linear-gradient(90deg, #7C3AED, #A78BFA, #E879F9);
    border-radius: 2px;
    animation: cnmReHeroBarAnim 3s ease-in-out infinite alternate;
}
@keyframes cnmReHeroBarAnim {
    0%   { width: 55%; }
    100% { width: 85%; }
}

/* ── Breathing ring ── */
.cnm-re-breath-ring-wrap { display:flex; justify-content:center; }
.cnm-re-breath-ring {
    width: 160px; height: 160px; border-radius: 50%;
    border: 4px solid rgba(124,58,237,0.3);
    display: flex; align-items: center; justify-content: center;
    position: relative;
    box-shadow: 0 0 30px rgba(124,58,237,0.2);
    transition: all 4s ease-in-out;
}
.cnm-re-breath-ring.inhale {
    transform: scale(1.18);
    box-shadow: 0 0 60px rgba(124,58,237,0.5), 0 0 120px rgba(124,58,237,0.2);
    border-color: #A78BFA;
}
.cnm-re-breath-ring.exhale {
    transform: scale(0.88);
    box-shadow: 0 0 20px rgba(124,58,237,0.15);
    border-color: rgba(124,58,237,0.4);
}
.cnm-re-breath-ring.hold {
    transform: scale(1.0);
    border-color: #7C3AED;
}
.cnm-re-breath-inner { text-align:center; }
.cnm-re-breath-phase { display:block; font-size:13px; font-weight:700; color:#A78BFA; text-transform:uppercase; letter-spacing:.5px; }
.cnm-re-breath-timer { display:block; font-size:36px; font-weight:800; color:#fff; line-height:1.1; margin-top:2px; }
.cnm-re-breath-label { display:block; font-size:10.5px; color:var(--text-muted); margin-top:2px; }

/* ── Breathing timeline ── */
.cnm-re-breath-timeline {
    display: flex; justify-content: center; gap: 6px;
}
.cnm-re-tl-step {
    display: flex; flex-direction: column; align-items: center; gap: 4px;
    padding: 8px 12px; border-radius: 10px;
    border: 1px solid var(--border-color);
    background: rgba(255,255,255,0.02);
    transition: all 0.3s;
    min-width: 56px;
}
.cnm-re-tl-step.active {
    border-color: #A78BFA; background: rgba(124,58,237,0.12);
    box-shadow: 0 0 12px rgba(124,58,237,0.25);
}
.cnm-re-tl-num { font-size:10px; font-weight:800; color:var(--text-muted); }
.cnm-re-tl-step.active .cnm-re-tl-num { color:#A78BFA; }
.cnm-re-tl-lbl { font-size:11.5px; font-weight:700; color:var(--text-secondary); }
.cnm-re-tl-step.active .cnm-re-tl-lbl { color:#fff; }
.cnm-re-tl-dur { font-size:10px; color:var(--text-muted); }

/* ── Quote card ── */
.cnm-re-quote-card {
    padding: 22px 26px;
    background: rgba(124,58,237,0.06);
    border: 1px solid rgba(124,58,237,0.25);
    border-radius: 16px;
    text-align: center;
    backdrop-filter: blur(10px);
}
.cnm-re-quote-icon { font-size:28px; color:#A78BFA; opacity:0.6; }
.cnm-re-quote-text {
    font-size: 15px; font-weight: 700; color: var(--text-primary);
    font-style: italic; margin: 8px 0 6px; line-height: 1.5;
}
.cnm-re-quote-attr { font-size:11px; color:var(--text-muted); }

/* ── Reminder card ── */
.cnm-re-reminder-card {
    padding: 22px 24px;
    background: rgba(20,14,40,0.55);
    border: 1px solid rgba(124,58,237,0.3);
    border-radius: 16px;
    backdrop-filter: blur(12px);
}

/* ── Reset tool grid cards ── */
.cnm-re-tool-card {
    display: flex; flex-direction: column; align-items: center;
    justify-content: center; gap: 6px;
    padding: 12px 8px;
    background: rgba(255,255,255,0.02);
    border: 1px solid;
    border-radius: 12px; cursor: pointer;
    transition: all 0.2s;
}
.cnm-re-tool-card:hover { background: rgba(124,58,237,0.08); transform: translateY(-2px); }

/* ── Mini ring (2-min timer) ── */
.cnm-re-mini-ring {
    position: relative; width: 38px; height: 38px;
    display: flex; align-items: center; justify-content: center;
    flex-shrink: 0;
}

/* ── Footer banner ── */
.cnm-re-footer-banner {
    padding: 22px 26px;
    background: linear-gradient(135deg, rgba(124,58,237,0.2) 0%, rgba(167,139,250,0.1) 100%);
    border: 1px solid rgba(124,58,237,0.35);
    border-radius: 16px;
    text-align: center;
    backdrop-filter: blur(10px);
}
.cnm-re-footer-text { font-size:15px; font-weight:800; color:#fff; }
.cnm-re-footer-sub { font-size:11.5px; color:#A78BFA; margin-top:4px; font-weight:700; }

/* ── Responsive ── */
@media (max-width: 1100px) {
    .cnm-re-grid { grid-template-columns: 220px 1fr; }
    .cnm-re-right-col { display: contents; }
    .cnm-re-right-col > * { grid-column: 2; }
}
@media (max-width: 768px) {
    .cnm-re-grid { grid-template-columns: 1fr; }
    .cnm-re-right-col { display: flex; flex-direction: column; }
    .cnm-re-right-col > * { grid-column: unset; }
    .cnm-re-telemetry { flex-wrap: wrap; gap: 8px; }
}
</style>

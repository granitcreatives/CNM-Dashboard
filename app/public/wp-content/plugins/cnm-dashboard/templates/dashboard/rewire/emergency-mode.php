<?php
/**
 * Component: REWIRE -> Emergency Mode (Momentum Protection System)
 *
 * Psychological recovery dashboard. NOT a study timer.
 * Emotional tone: Reassuring, calming, encouraging.
 *
 * Layout:
 *  1. Header bar (greeting, telemetry chips)
 *  2. Emergency Mode Hero card (full-width status)
 *  3. Main two-column workspace
 *     LEFT (2/3) — MVD checklist, Today's Reminder quote, Recovery Score ring, Parent Insight, Weekly Line Chart
 *     RIGHT (1/3) — Quick Actions, Weekly Insights AI cards
 *  4. Lower section — Last 7 Days momentum cards + Mindfulness + Motivation card
 *  5. Footer motivational banner
 *
 * Product recommendation applied:
 *   First use: "Minimum Viable Day (MVD)" — subsequent uses: "MVD"
 *
 * @var object $dto DashboardDTO
 */

$targetExam  = get_user_meta( $dto->studentId, 'cnm_target_exam', true ) ?: 'JEE';
$streak      = (int)( $dto->streakCount ?? 0 );
$totalXp     = (int)( $dto->totalXp ?? 0 );
$readiness   = ! empty( $dto->readinessUnlocked ) ? (int)$dto->readinessScore : 72;
$firstName   = explode( ' ', $dto->userName )[0];
$consistency = min(100, $streak > 0 ? min(100, $streak * 3) : 62);
$recoveryPct = max(30, min(95, $readiness - 10 + ($streak > 5 ? 8 : 0)));

/* MVD tasks */
$mvdTasks = [
    ['📖', 'Formula Revision',          '45 min', 'done',       100],
    ['📒', 'Learning Ledger Review',    '30 min', 'in-progress', 60],
    ['✏️', 'Solve 5 Easy Questions',   '15 min', 'pending',      0],
    ['🌬️', 'Box Breathing Exercise',   '3 min',  'pending',      0],
];
$doneCount    = count(array_filter($mvdTasks, fn($t) => $t[3] === 'done'));
$inProgCount  = count(array_filter($mvdTasks, fn($t) => $t[3] === 'in-progress'));
$mvdPct       = (int)round(($doneCount + $inProgCount * 0.5) / count($mvdTasks) * 100);

/* Last 7 day types */
$dayTypes = [
    ['Mon', 'Hero Day',     '⚡', '#F5C842'],
    ['Tue', 'MVD Day',      '✅', '#10B981'],
    ['Wed', 'Hero Day',     '⚡', '#F5C842'],
    ['Thu', 'Recovery Day', '🔄', '#60A5FA'],
    ['Fri', 'Hero Day',     '⚡', '#F5C842'],
    ['Sat', 'MVD Day',      '✅', '#10B981'],
    ['Sun', 'Today — MVD',  '🛡️', '#A78BFA'],
];

/* Weekly insight mini-line chart: momentum/recovery/consistency (7 weeks) */
$mLine = [40, 52, 48, 65, 58, 72, 68];   // momentum
$rLine = [55, 50, 62, 57, 70, 65, 72];   // recovery
$cLine = [60, 63, 61, 68, 66, 72, 74];   // consistency

function cnm_em_line(array $data, int $w = 200, int $h = 50, string $col = '#F5C842'): string {
    $n = count($data);
    $pts = [];
    foreach ($data as $i => $v) {
        $x = round($i / ($n-1) * ($w - 8) + 4, 1);
        $y = round($h - ($v / 100 * ($h - 8)) - 4, 1);
        $pts[] = "$x,$y";
    }
    $poly = implode(' ', $pts);
    $fill = 'M' . str_replace(',', ' ', $pts[0]);
    foreach (array_slice($pts, 1) as $p) { $fill .= ' L' . str_replace(',', ' ', $p); }
    $fill .= " L{$w},{$h} L0,{$h} Z";
    $lastPt = end($pts); [$lx,$ly] = explode(',',$lastPt);
    return "<svg width=\"{$w}\" height=\"{$h}\" viewBox=\"0 0 {$w} {$h}\" style=\"display:block;overflow:visible;\">
        <defs><linearGradient id=\"emGrad_{$col}\" x1=\"0\" y1=\"0\" x2=\"0\" y2=\"1\">
            <stop offset=\"0%\" stop-color=\"{$col}\" stop-opacity=\"0.3\"/>
            <stop offset=\"100%\" stop-color=\"{$col}\" stop-opacity=\"0\"/>
        </linearGradient></defs>
        <path d=\"{$fill}\" fill=\"url(#emGrad_{$col})\"/>
        <polyline points=\"{$poly}\" fill=\"none\" stroke=\"{$col}\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\"/>
        <circle cx=\"{$lx}\" cy=\"{$ly}\" r=\"3.5\" fill=\"{$col}\" stroke=\"#000\" stroke-width=\"1.2\"/>
    </svg>";
}
?>
<div class="cnm-em-wrapper" id="rewireEmergencyWrapper">

    <!-- ═══════════════════════════════════════
         1. HEADER
    ════════════════════════════════════════ -->
    <div class="cnm-em-header">
        <div class="cnm-em-header-left">
            <div class="cnm-em-icon-badge">🛡️</div>
            <div>
                <p class="cnm-em-greeting-micro">Good Evening,</p>
                <h2 class="cnm-em-greeting"><?php echo esc_html($dto->userName); ?> 👋</h2>
                <p class="cnm-em-sub">Today doesn't need to be perfect. Let's protect momentum.</p>
            </div>
        </div>
        <div class="cnm-em-telemetry">
            <div class="cnm-em-chip">
                <span class="cnm-em-chip-lbl">Day Streak</span>
                <span class="cnm-em-chip-val" style="color:var(--primary-gold);">🔥 <?php echo $streak; ?> Days</span>
            </div>
            <div class="cnm-em-chip">
                <span class="cnm-em-chip-lbl">Rank XP</span>
                <span class="cnm-em-chip-val" style="color:#A78BFA;"><?php echo number_format($totalXp); ?> XP</span>
            </div>
            <div class="cnm-em-chip">
                <span class="cnm-em-chip-lbl">Student</span>
                <span class="cnm-em-chip-val" style="color:var(--text-primary);"><?php echo esc_html($firstName); ?></span>
            </div>
            <div class="cnm-em-chip">
                <span class="cnm-em-chip-lbl">Program</span>
                <span class="cnm-em-chip-val" style="color:#60A5FA;"><?php echo esc_html($targetExam); ?> OS</span>
            </div>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         2. EMERGENCY MODE HERO CARD
    ════════════════════════════════════════ -->
    <div class="cnm-em-hero-card">
        <div class="cnm-em-hero-glow-left"></div>
        <div class="cnm-em-hero-glow-right"></div>
        <div style="position:relative; z-index:1;">
            <!-- Status row -->
            <div style="display:flex; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:14px;">
                <div class="cnm-em-active-pill">
                    <span class="cnm-em-active-dot"></span>
                    Emergency Mode Active
                </div>
                <span class="cnm-em-status-badge" style="background:rgba(245,158,11,0.15); border-color:rgba(245,158,11,0.4); color:#F59E0B;">⚡ Energy Low</span>
                <span class="cnm-em-status-badge" style="background:rgba(167,139,250,0.12); border-color:rgba(167,139,250,0.4); color:#A78BFA;">💜 Motivation Low</span>
                <span class="cnm-em-status-badge" style="background:rgba(96,165,250,0.12); border-color:rgba(96,165,250,0.4); color:#60A5FA;">🌊 Stress Elevated</span>
            </div>

            <!-- Primary message -->
            <h3 class="cnm-em-hero-msg">
                Your only mission today is to avoid a Zero Day.
            </h3>
            <p class="cnm-em-hero-sub">
                One small action is all it takes. Protect your streak. Protect your momentum.
            </p>

            <!-- Footer stats inside hero -->
            <div class="cnm-em-hero-stats">
                <!-- Momentum + Motivation -->
                <div class="cnm-em-hero-stat-group">
                    <div style="display:flex; align-items:center; gap:8px; margin-bottom:6px;">
                        <span style="font-size:16px;">🔥</span>
                        <span class="cnm-em-hero-stat-lbl">Streak</span>
                    </div>
                    <div class="cnm-em-hero-stat-val" style="color:var(--primary-gold);"><?php echo $streak; ?> Days</div>
                    <div style="font-size:11px; color:#10B981; font-weight:700; margin-top:3px;">Don't break it now.</div>
                </div>
                <!-- Consistency -->
                <div class="cnm-em-hero-stat-group">
                    <div style="display:flex; align-items:center; gap:8px; margin-bottom:6px;">
                        <span style="font-size:16px;">📊</span>
                        <span class="cnm-em-hero-stat-lbl">Consistency</span>
                    </div>
                    <div class="cnm-em-hero-stat-val" style="color:#10B981;"><?php echo $consistency; ?>%</div>
                    <div style="font-size:11px; color:var(--text-muted); font-weight:700; margin-top:3px;">You're building momentum.</div>
                </div>
                <!-- Momentum Protection -->
                <div class="cnm-em-hero-stat-group">
                    <div style="display:flex; align-items:center; gap:8px; margin-bottom:6px;">
                        <span style="font-size:16px;">🛡️</span>
                        <span class="cnm-em-hero-stat-lbl">Momentum</span>
                    </div>
                    <div class="cnm-em-hero-stat-val" style="color:#60A5FA;">Protected</div>
                    <div style="font-size:11px; color:#60A5FA; font-weight:700; margin-top:3px;">Momentum Guard Active</div>
                </div>
            </div>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         3. MAIN TWO-COLUMN WORKSPACE
    ════════════════════════════════════════ -->
    <div class="cnm-em-main-grid">

        <!-- ── LEFT COLUMN (2/3) ── -->
        <div style="display:flex; flex-direction:column; gap:14px;">

            <!-- Today's Minimum Viable Day (MVD) Checklist -->
            <div class="cnm-card cnm-glass-card" style="padding:22px;">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:4px;">
                    <div>
                        <span class="cnm-label-small" style="color:#10B981;">TODAY'S MINIMUM VIABLE DAY (MVD)</span>
                        <h3 style="font-size:16px; font-weight:800; color:var(--text-primary); margin:4px 0 0;">Complete at least one task. Keep your streak alive.</h3>
                    </div>
                    <div style="text-align:right;">
                        <div style="font-size:22px; font-weight:800; color:var(--primary-gold);"><?php echo $mvdPct; ?>%</div>
                        <div style="font-size:10px; color:var(--text-muted);">MVD Complete</div>
                    </div>
                </div>

                <!-- Tasks -->
                <div style="display:flex; flex-direction:column; gap:10px; margin-top:16px;" id="emMvdList">
                    <?php foreach ($mvdTasks as $ti => $task) :
                        $isDone = ($task[3] === 'done');
                        $isIP   = ($task[3] === 'in-progress');
                        $badgeBg  = $isDone ? '#10B981' : ($isIP ? '#F59E0B' : 'rgba(255,255,255,0.07)');
                        $badgeCol = $isDone ? '#fff' : ($isIP ? '#fff' : 'var(--text-muted)');
                        $badgeTxt = $isDone ? '✓ Done' : ($isIP ? '● In Progress' : '○ Pending');
                    ?>
                    <div class="cnm-em-task-row <?php echo $isDone ? 'done' : ''; ?>" id="emTask<?php echo $ti; ?>">
                        <div style="display:flex; align-items:center; gap:10px; flex:1;">
                            <button class="cnm-em-task-check <?php echo $isDone ? 'checked' : ''; ?>" data-ti="<?php echo $ti; ?>" aria-label="Toggle task">
                                <?php echo $isDone ? '✓' : ''; ?>
                            </button>
                            <span style="font-size:18px; flex-shrink:0;"><?php echo $task[0]; ?></span>
                            <div>
                                <div style="font-size:13.5px; font-weight:700; color:var(--text-primary); <?php echo $isDone ? 'text-decoration:line-through; opacity:.55;' : ''; ?>"><?php echo $task[1]; ?></div>
                                <div style="font-size:11px; color:var(--text-muted);"><?php echo $task[2]; ?></div>
                            </div>
                        </div>
                        <span class="cnm-em-task-badge" style="background:<?php echo $badgeBg; ?>; color:<?php echo $badgeCol; ?>;"><?php echo $badgeTxt; ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>

                <!-- MVD progress bar -->
                <div style="margin-top:18px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
                        <span style="font-size:11.5px; font-weight:700; color:var(--text-secondary);">MVD Completion</span>
                        <span style="font-size:12px; font-weight:800; color:var(--primary-gold);"><?php echo $mvdPct; ?>%</span>
                    </div>
                    <div style="height:8px; background:rgba(255,255,255,0.06); border-radius:4px; overflow:hidden;">
                        <div class="cnm-em-progress-fill" style="width:<?php echo $mvdPct; ?>%;"></div>
                    </div>
                </div>
            </div>

            <!-- Today's Reminder quote -->
            <div class="cnm-em-reminder-card">
                <div class="cnm-em-quote-mark">❝</div>
                <div>
                    <p class="cnm-em-reminder-text">
                        Bad days are normal.<br>
                        Zero days are dangerous.<br>
                        Today's goal is not growth.<br>
                        Today's goal is <span style="color:#10B981; font-weight:900;">continuity</span>.
                    </p>
                </div>
            </div>

            <!-- Recovery Score + Parent Insight (side by side) -->
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:14px;">

                <!-- Recovery Score circular ring -->
                <div class="cnm-card cnm-glass-card" style="padding:20px; text-align:center;">
                    <span class="cnm-label-small" style="color:#60A5FA;">RECOVERY SCORE</span>
                    <div style="position:relative; width:100px; height:100px; margin:14px auto 10px;">
                        <svg width="100" height="100" viewBox="0 0 100 100">
                            <circle cx="50" cy="50" r="40" fill="none" stroke="rgba(255,255,255,0.05)" stroke-width="8"/>
                            <circle cx="50" cy="50" r="40" fill="none" stroke="#60A5FA" stroke-width="8"
                                    stroke-dasharray="<?php echo round(251 * $recoveryPct / 100, 1); ?> 251"
                                    stroke-dashoffset="0" stroke-linecap="round"
                                    style="transform:rotate(-90deg);transform-origin:center;"/>
                            <!-- Inner ring -->
                            <circle cx="50" cy="50" r="30" fill="none" stroke="rgba(96,165,250,0.15)" stroke-width="2"/>
                        </svg>
                        <span style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;flex-direction:column;">
                            <span style="font-size:22px; font-weight:800; color:#60A5FA; line-height:1;"><?php echo $recoveryPct; ?>%</span>
                        </span>
                    </div>
                    <p style="font-size:12px; color:var(--text-secondary); margin:0; line-height:1.4;">You showed up despite low energy.</p>
                    <div style="margin-top:10px; display:flex; justify-content:center; gap:8px; flex-wrap:wrap;">
                        <span style="font-size:10px; padding:2px 8px; border-radius:10px; background:rgba(96,165,250,0.12); border:1px solid rgba(96,165,250,0.3); color:#60A5FA; font-weight:700;">Momentum Guard</span>
                        <span style="font-size:10px; padding:2px 8px; border-radius:10px; background:rgba(16,185,129,0.12); border:1px solid rgba(16,185,129,0.3); color:#10B981; font-weight:700;">Streak Safe</span>
                    </div>
                </div>

                <!-- Parent Insight -->
                <div class="cnm-card cnm-em-parent-card">
                    <div class="cnm-em-parent-glow"></div>
                    <div style="position:relative; z-index:1;">
                        <div style="display:flex; align-items:center; gap:8px; margin-bottom:8px;">
                            <span style="font-size:18px;">💛</span>
                            <span class="cnm-label-small" style="color:var(--primary-gold);">PARENT / MENTOR INSIGHT</span>
                        </div>
                        <p style="font-size:12px; color:rgba(255,255,255,0.78); line-height:1.55; margin:0;">
                            Emergency Mode was activated today. Instead of giving up, <?php echo esc_html($firstName); ?> completed a structured recovery plan and protected their study momentum.
                        </p>
                        <div style="margin-top:12px; display:flex; gap:8px;">
                            <button class="cnm-re-mini-btn" onclick="alert('Sharing with parent...')">📤 Share</button>
                            <button class="cnm-re-mini-btn" onclick="alert('Generating report...')">📄 Report</button>
                        </div>
                    </div>
                </div>

            </div>

            <!-- Weekly Insights mini line charts -->
            <div class="cnm-card cnm-glass-card" style="padding:20px;">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px;">
                    <span style="font-size:13.5px; font-weight:800; color:var(--text-primary);">📈 Weekly Insights</span>
                    <span class="cnm-label-small" style="color:var(--text-muted);">Last 7 Weeks</span>
                </div>
                <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:14px;">
                    <?php
                    $wCharts = [
                        ['Momentum',    $mLine, '#F5C842'],
                        ['Recovery',    $rLine, '#60A5FA'],
                        ['Consistency', $cLine, '#10B981'],
                    ];
                    foreach ($wCharts as $wc) :
                    ?>
                    <div>
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
                            <span style="font-size:11px; font-weight:700; color:var(--text-secondary);"><?php echo $wc[0]; ?></span>
                            <span style="font-size:11px; font-weight:800; color:<?php echo $wc[2]; ?>;"><?php echo end($wc[1]); ?>%</span>
                        </div>
                        <?php echo cnm_em_line($wc[1], 200, 45, $wc[2]); ?>
                    </div>
                    <?php endforeach; ?>
                </div>
                <!-- Future AI slot -->
                <div style="margin-top:12px; padding:8px 14px; background:rgba(124,58,237,0.05); border:1px dashed rgba(124,58,237,0.25); border-radius:8px; text-align:center;">
                    <span style="font-size:11px; color:#A78BFA; font-weight:700;">🔮 AI Recovery Coach &amp; Emergency Forecast — Coming Soon</span>
                </div>
            </div>

        </div>

        <!-- ── RIGHT COLUMN (1/3) ── -->
        <div style="display:flex; flex-direction:column; gap:14px;">

            <!-- Quick Actions -->
            <div class="cnm-card cnm-glass-card" style="padding:20px;">
                <span class="cnm-label-small" style="color:#10B981; display:block; margin-bottom:12px;">⚡ QUICK ACTIONS</span>
                <div style="display:flex; flex-direction:column; gap:10px;">
                    <?php
                    $actions = [
                        ['▶',  'Start 45 Min Revision',     '#10B981', 'rgba(16,185,129,0.1)'],
                        ['📘', 'Review Learning Ledger',     '#60A5FA', 'rgba(96,165,250,0.1)'],
                        ['🌬', 'Breathing Reset',            '#A78BFA', 'rgba(167,139,250,0.1)'],
                        ['✅', 'Complete MVD',               '#F59E0B', 'rgba(245,158,11,0.1)'],
                    ];
                    foreach ($actions as $ac) :
                    ?>
                    <button class="cnm-em-action-btn" style="border-color:<?php echo $ac[2]; ?>44; background:<?php echo $ac[3]; ?>; color:<?php echo $ac[2]; ?>;"
                            onclick="alert('Starting: <?php echo esc_js($ac[1]); ?>')">
                        <span style="font-size:18px; flex-shrink:0;"><?php echo $ac[0]; ?></span>
                        <span style="font-size:13px; font-weight:800;"><?php echo $ac[1]; ?></span>
                        <svg style="width:16px; height:16px; margin-left:auto; opacity:.6;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
                    </button>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- AI Insights -->
            <div class="cnm-card cnm-glass-card" style="padding:18px;">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
                    <span style="font-size:13px; font-weight:800; color:var(--text-primary);">🤖 AI Insights</span>
                    <span class="cnm-label-small" style="color:#A78BFA;">LIVE</span>
                </div>
                <div style="display:flex; flex-direction:column; gap:8px;">
                    <?php
                    $aIns = [
                        ['🟢', '#10B981', 'You showed up on a hard day. That\'s what separates great operators.'],
                        ['🟡', '#F59E0B', 'Short 3-minute breathing exercises can restore 40% of your focus.'],
                        ['🔵', '#60A5FA', 'Completing your MVD today keeps your streak and identity intact.'],
                    ];
                    foreach ($aIns as $ai) :
                    ?>
                    <div style="display:flex; gap:9px; align-items:flex-start; padding:9px 11px; background:<?php echo $ai[1]; ?>0e; border:1px solid <?php echo $ai[1]; ?>30; border-radius:8px;">
                        <span style="font-size:14px; flex-shrink:0; margin-top:1px;"><?php echo $ai[0]; ?></span>
                        <span style="font-size:11.5px; color:var(--text-secondary); line-height:1.45;"><?php echo esc_html($ai[2]); ?></span>
                    </div>
                    <?php endforeach; ?>
                    <!-- Future AI slot -->
                    <div style="padding:9px 11px; background:rgba(124,58,237,0.05); border:1px dashed rgba(124,58,237,0.25); border-radius:8px; text-align:center;">
                        <span style="font-size:10.5px; color:#A78BFA; font-weight:700;">🔮 AI Burnout Detection — Coming Soon</span>
                    </div>
                </div>
            </div>

            <!-- Motivation Card (updated hourly) -->
            <div class="cnm-card cnm-em-motivation-card">
                <div class="cnm-em-mot-glow"></div>
                <div style="position:relative; z-index:1;">
                    <span class="cnm-label-small" style="color:var(--primary-gold);">💛 MOTIVATION CARD</span>
                    <p style="font-size:15px; font-weight:800; color:#fff; line-height:1.5; margin:10px 0 8px; font-style:italic;">
                        "Keep up the momentum.<br>We are proud of you."
                    </p>
                    <p style="font-size:11px; color:var(--text-muted); margin:0;">— CNM Emergency Mode Protocol</p>
                    <div style="margin-top:12px; padding:6px 12px; background:rgba(245,158,11,0.08); border:1px solid rgba(245,158,11,0.2); border-radius:8px; display:inline-flex; align-items:center; gap:6px;">
                        <span class="cnm-em-active-dot" style="width:6px; height:6px;"></span>
                        <span style="font-size:10px; color:var(--primary-gold); font-weight:700;">Updated hourly</span>
                    </div>
                </div>
            </div>

        </div>

    </div>

    <!-- ═══════════════════════════════════════
         4. LOWER SECTION
    ════════════════════════════════════════ -->

    <!-- Last 7 Days Momentum cards -->
    <div class="cnm-card cnm-glass-card" style="padding:22px; margin-top:16px;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
            <span style="font-size:14px; font-weight:800; color:var(--text-primary);">📅 Last 7 Days Momentum</span>
            <span class="cnm-label-small" style="color:var(--text-muted);">Streak Protected: <?php echo $streak; ?> Days</span>
        </div>
        <div class="cnm-em-day-grid">
            <?php foreach ($dayTypes as $di => $day) :
                $isToday = ($di === 6);
                $dc = $day[3];
            ?>
            <div class="cnm-em-day-card <?php echo $isToday ? 'today' : ''; ?>" style="border-color:<?php echo $dc; ?>44; <?php echo $isToday ? "background:rgba(167,139,250,0.1); border-color:{$dc}88;" : ''; ?>">
                <div style="font-size:20px; margin-bottom:4px;"><?php echo $day[2]; ?></div>
                <div style="font-size:11.5px; font-weight:800; color:<?php echo $dc; ?>;"><?php echo $day[1]; ?></div>
                <div style="font-size:10px; color:var(--text-muted); margin-top:3px; font-weight:700;"><?php echo $day[0]; ?></div>
                <?php if ($isToday) : ?>
                <span style="font-size:9px; font-weight:700; padding:2px 7px; border-radius:8px; background:<?php echo $dc; ?>22; color:<?php echo $dc; ?>; margin-top:4px; display:inline-block;">Today</span>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Mindfulness Integration + Motivation Row -->
    <div style="display:grid; grid-template-columns:1fr 1fr; gap:14px; margin-top:14px;">

        <!-- Mindfulness -->
        <div class="cnm-card cnm-glass-card" style="padding:20px; border-left:4px solid #A78BFA;">
            <span class="cnm-label-small" style="color:#A78BFA;">🧘 MINDFULNESS INTEGRATION</span>
            <p style="font-size:12.5px; color:var(--text-secondary); margin:10px 0 12px; line-height:1.5;">
                Brief Box Breathing at breaks boosts resilience and sharpens focus without effort.
            </p>
            <div style="display:flex; flex-direction:column; gap:8px;">
                <?php
                $minds = [
                    ['🚶', 'Short Walk',    '5 minutes outdoor',    '#10B981'],
                    ['🧘', 'Stretch',       '3 minutes full body',   '#A78BFA'],
                    ['💧', 'Hydrate',       'Drink water now',       '#60A5FA'],
                    ['🙏', 'Gratitude',     'Name 3 good things',    '#F59E0B'],
                ];
                foreach ($minds as $m) :
                ?>
                <div style="display:flex; align-items:center; gap:10px; padding:7px 10px; background:rgba(255,255,255,0.02); border:1px solid var(--border-color); border-radius:8px;">
                    <span style="font-size:16px;"><?php echo $m[0]; ?></span>
                    <div style="flex:1;">
                        <div style="font-size:12px; font-weight:700; color:var(--text-primary);"><?php echo $m[1]; ?></div>
                        <div style="font-size:10.5px; color:var(--text-muted);"><?php echo $m[2]; ?></div>
                    </div>
                    <button class="cnm-re-mini-btn" style="font-size:10px; padding:3px 10px; border-color:<?php echo $m[3]; ?>44; color:<?php echo $m[3]; ?>;">Do it</button>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Future-ready AI Burnout Detection slot -->
        <div style="display:flex; flex-direction:column; gap:14px;">
            <div class="cnm-card cnm-glass-card" style="padding:18px; border-left:4px solid var(--primary-gold); flex:1;">
                <span class="cnm-label-small" style="color:var(--primary-gold);">📊 EMERGENCY ACTIVATION HISTORY</span>
                <p style="font-size:12px; color:var(--text-muted); margin:8px 0 0; line-height:1.5;">
                    Emergency Mode activation history, recovery analytics, and personalized MVD generator will appear here.
                </p>
                <span class="cnm-label-small" style="color:var(--primary-gold); display:block; margin-top:8px;">COMING SOON — Future AI Feature</span>
            </div>
            <div class="cnm-card cnm-glass-card" style="padding:18px; border-left:4px solid #7C3AED; flex:1; opacity:.88;">
                <span class="cnm-label-small" style="color:#A78BFA;">🔮 AI RECOVERY COACH</span>
                <p style="font-size:12px; color:var(--text-muted); margin:8px 0 0; line-height:1.5;">
                    Personalized recovery protocols, burnout risk scores, and adaptive MVD plans generated by AI Coach.
                </p>
                <span class="cnm-label-small" style="color:#A78BFA; display:block; margin-top:8px;">COMING SOON</span>
            </div>
        </div>

    </div>

    <!-- ═══════════════════════════════════════
         5. FOOTER BANNER
    ════════════════════════════════════════ -->
    <div class="cnm-em-footer" style="margin-top:20px;">
        <div>
            <div class="cnm-em-footer-text">You do not need a perfect day.<br>You only need a <span style="color:#10B981;">completed</span> day.</div>
            <div class="cnm-em-footer-sub">— CNM Emergency Mode · Momentum Protection System</div>
        </div>
        <div class="cnm-em-protected-pill">
            🛡️ Momentum Protected ✓
        </div>
    </div>

</div>

<style>
/* ════════════════════════════════════════════════════════
   REWIRE → Emergency Mode Styles
   Emotional tone: Reassuring, calming, encouraging.
   Palette: Navy, Matte Black, Gold, Emerald, Soft White
   ════════════════════════════════════════════════════════ */

.cnm-em-wrapper { display:flex; flex-direction:column; font-family:inherit; }

/* Header */
.cnm-em-header {
    display:flex; justify-content:space-between; align-items:center;
    flex-wrap:wrap; gap:16px;
    background:var(--card-bg, rgba(18,18,28,0.7));
    border:1px solid var(--border-color);
    border-left:4px solid #10B981;
    border-radius:16px; padding:22px 26px;
    backdrop-filter:blur(14px);
    box-shadow:0 0 40px rgba(16,185,129,0.06), 0 8px 32px rgba(0,0,0,0.45);
    margin-bottom:18px;
}
.cnm-em-header-left { display:flex; align-items:center; gap:14px; }
.cnm-em-icon-badge {
    width:50px; height:50px; border-radius:14px;
    background:rgba(16,185,129,0.12); border:1px solid rgba(16,185,129,0.3);
    display:flex; align-items:center; justify-content:center; font-size:24px;
}
.cnm-em-greeting-micro { font-size:11px; color:var(--text-muted); margin:0; text-transform:uppercase; letter-spacing:.5px; }
.cnm-em-greeting {
    font-size:22px; font-weight:800; margin:2px 0;
    background:linear-gradient(135deg,#FFFFFF 0%,#86EFAC 100%);
    -webkit-background-clip:text; -webkit-text-fill-color:transparent;
}
.cnm-em-sub { font-size:12.5px; color:var(--text-secondary); margin:0; max-width:440px; }
.cnm-em-telemetry { display:flex; gap:10px; flex-wrap:wrap; }
.cnm-em-chip {
    background:rgba(255,255,255,0.03); border:1px solid var(--border-color);
    padding:8px 14px; border-radius:10px;
    display:flex; flex-direction:column; gap:2px;
    min-width:88px; text-align:center;
}
.cnm-em-chip-lbl { font-size:9.5px; text-transform:uppercase; letter-spacing:.5px; color:var(--text-muted); font-weight:700; }
.cnm-em-chip-val { font-size:13px; font-weight:800; }

/* Hero card */
.cnm-em-hero-card {
    position:relative; overflow:hidden;
    padding:28px 30px;
    background:linear-gradient(135deg, rgba(12,20,30,0.85) 0%, rgba(8,14,22,0.92) 100%);
    border:1px solid rgba(16,185,129,0.3);
    border-left:5px solid #10B981;
    border-radius:20px;
    backdrop-filter:blur(18px);
    box-shadow:0 0 60px rgba(16,185,129,0.12), 0 8px 40px rgba(0,0,0,0.5);
    margin-bottom:18px;
}
.cnm-em-hero-glow-left {
    position:absolute; top:-80px; left:-60px; width:280px; height:280px; border-radius:50%;
    background:radial-gradient(circle, rgba(16,185,129,0.15) 0%, transparent 70%);
    pointer-events:none;
}
.cnm-em-hero-glow-right {
    position:absolute; bottom:-80px; right:-60px; width:220px; height:220px; border-radius:50%;
    background:radial-gradient(circle, rgba(96,165,250,0.1) 0%, transparent 70%);
    pointer-events:none;
}

/* Active pill */
.cnm-em-active-pill {
    display:inline-flex; align-items:center; gap:8px;
    padding:6px 14px; border-radius:20px;
    background:rgba(16,185,129,0.15); border:1px solid rgba(16,185,129,0.4);
    color:#10B981; font-size:12px; font-weight:800;
}
.cnm-em-active-dot {
    width:8px; height:8px; border-radius:50%;
    background:#10B981; box-shadow:0 0 8px #10B981;
    animation:cnmEmPulse 1.8s ease-in-out infinite;
    display:inline-block;
}
@keyframes cnmEmPulse { 0%,100%{opacity:1;} 50%{opacity:.35;} }

.cnm-em-status-badge {
    font-size:11px; font-weight:700; padding:4px 12px;
    border-radius:12px; border:1px solid;
}
.cnm-em-hero-msg {
    font-size:20px; font-weight:800; color:#fff;
    margin:0 0 8px; line-height:1.35;
    background:linear-gradient(135deg,#FFFFFF 0%,#86EFAC 80%);
    -webkit-background-clip:text; -webkit-text-fill-color:transparent;
}
.cnm-em-hero-sub { font-size:13px; color:rgba(255,255,255,0.65); margin:0 0 20px; }

/* Hero stats strip */
.cnm-em-hero-stats {
    display:flex; gap:20px; flex-wrap:wrap;
    padding-top:18px; border-top:1px solid rgba(255,255,255,0.07);
}
.cnm-em-hero-stat-group { min-width:120px; }
.cnm-em-hero-stat-lbl { font-size:10.5px; color:var(--text-muted); text-transform:uppercase; letter-spacing:.4px; font-weight:700; }
.cnm-em-hero-stat-val { font-size:20px; font-weight:800; }

/* Main two-column grid */
.cnm-em-main-grid { display:grid; grid-template-columns:1fr 340px; gap:14px; }

/* MVD task rows */
.cnm-em-task-row {
    display:flex; align-items:center; justify-content:space-between; gap:10px;
    padding:12px 14px;
    background:rgba(255,255,255,0.02); border:1px solid var(--border-color);
    border-radius:10px; transition:background .2s;
}
.cnm-em-task-row:hover { background:rgba(16,185,129,0.04); }
.cnm-em-task-row.done { opacity:.6; }

.cnm-em-task-check {
    width:24px; height:24px; border-radius:6px; border:2px solid var(--border-color);
    background:transparent; cursor:pointer; display:flex; align-items:center;
    justify-content:center; font-size:12px; font-weight:800; color:#10B981;
    flex-shrink:0; transition:all .2s;
}
.cnm-em-task-check.checked { background:#10B981; border-color:#10B981; color:#fff; }
.cnm-em-task-check:hover { border-color:#10B981; }

.cnm-em-task-badge {
    font-size:10px; font-weight:700; padding:3px 10px;
    border-radius:10px; white-space:nowrap; flex-shrink:0;
}
.cnm-em-progress-fill {
    height:100%; background:linear-gradient(90deg,#10B981,#34D399);
    border-radius:4px; transition:width .8s ease;
}

/* Today's Reminder */
.cnm-em-reminder-card {
    display:flex; gap:16px; align-items:flex-start;
    padding:22px 24px;
    background:rgba(16,185,129,0.05);
    border:1px solid rgba(16,185,129,0.2);
    border-radius:16px; backdrop-filter:blur(10px);
}
.cnm-em-quote-mark { font-size:36px; color:#10B981; opacity:.5; line-height:1; flex-shrink:0; }
.cnm-em-reminder-text {
    font-size:14.5px; font-weight:700; color:rgba(255,255,255,0.85);
    line-height:1.65; margin:0; font-style:italic;
}

/* Parent card */
.cnm-em-parent-card {
    position:relative; overflow:hidden;
    padding:18px;
    background:linear-gradient(135deg,rgba(20,15,0,0.65),rgba(10,8,0,0.8));
    border:1px solid rgba(245,158,11,0.22); border-radius:16px;
    backdrop-filter:blur(12px);
}
.cnm-em-parent-glow {
    position:absolute; bottom:-50px; right:-50px; width:160px; height:160px; border-radius:50%;
    background:radial-gradient(circle,rgba(245,158,11,0.12) 0%,transparent 70%);
    pointer-events:none;
}

/* Motivation card */
.cnm-em-motivation-card {
    position:relative; overflow:hidden;
    padding:20px;
    background:linear-gradient(135deg,rgba(20,14,0,0.8),rgba(10,8,0,0.9));
    border:1px solid rgba(245,158,11,0.25); border-radius:16px;
    backdrop-filter:blur(14px);
    box-shadow:0 0 30px rgba(245,158,11,0.08);
}
.cnm-em-mot-glow {
    position:absolute; top:-50px; right:-50px; width:160px; height:160px; border-radius:50%;
    background:radial-gradient(circle,rgba(245,158,11,0.18) 0%,transparent 70%);
    pointer-events:none;
}

/* Quick action buttons */
.cnm-em-action-btn {
    display:flex; align-items:center; gap:10px;
    width:100%; padding:13px 16px; border-radius:12px;
    border:1px solid; cursor:pointer;
    transition:all .2s; font-family:inherit;
    text-align:left;
}
.cnm-em-action-btn:hover { transform:translateY(-1px); filter:brightness(1.1); }

/* 7-day momentum cards */
.cnm-em-day-grid { display:grid; grid-template-columns:repeat(7,1fr); gap:10px; }
.cnm-em-day-card {
    padding:14px 10px; border-radius:12px;
    background:rgba(255,255,255,0.02); border:1px solid;
    text-align:center; transition:all .2s;
}
.cnm-em-day-card:hover { transform:translateY(-2px); }
.cnm-em-day-card.today { border-width:2px; }

/* Footer */
.cnm-em-footer {
    display:flex; justify-content:space-between; align-items:center;
    flex-wrap:wrap; gap:14px;
    padding:24px 28px;
    background:linear-gradient(135deg,rgba(16,185,129,0.12) 0%,rgba(6,78,59,0.06) 100%);
    border:1px solid rgba(16,185,129,0.25);
    border-radius:18px; backdrop-filter:blur(12px);
}
.cnm-em-footer-text { font-size:18px; font-weight:800; color:#fff; line-height:1.4; }
.cnm-em-footer-sub { font-size:11px; color:var(--text-muted); margin-top:4px; }
.cnm-em-protected-pill {
    padding:12px 22px; border-radius:20px;
    background:linear-gradient(135deg,rgba(16,185,129,0.2),rgba(16,185,129,0.08));
    border:1px solid rgba(16,185,129,0.4);
    color:#10B981; font-size:14px; font-weight:800; white-space:nowrap;
    box-shadow:0 0 20px rgba(16,185,129,0.12);
}

/* Mini-btn (borrowed) */
.cnm-re-mini-btn {
    background:transparent; border:1px solid var(--border-color);
    color:var(--text-secondary); padding:4px 12px; border-radius:6px;
    font-size:11px; font-weight:700; cursor:pointer; transition:all .2s;
}
.cnm-re-mini-btn:hover { border-color:#10B981; color:#10B981; }

/* Responsive */
@media (max-width:1100px) {
    .cnm-em-main-grid { grid-template-columns:1fr; }
    .cnm-em-day-grid { grid-template-columns:repeat(4,1fr); }
}
@media (max-width:768px) {
    .cnm-em-telemetry { flex-wrap:wrap; gap:8px; }
    .cnm-em-hero-stats { gap:14px; }
    .cnm-em-day-grid { grid-template-columns:repeat(2,1fr); }
}
</style>

<script>
/* ── Emergency Mode: MVD task checkbox toggle ── */
(function(){
    'use strict';
    var checks = document.querySelectorAll('#rewireEmergencyWrapper .cnm-em-task-check');
    var bar    = document.querySelector('#rewireEmergencyWrapper .cnm-em-progress-fill');
    var pctEls = document.querySelectorAll('#rewireEmergencyWrapper .cnm-em-progress-fill');

    checks.forEach(function(btn){
        btn.addEventListener('click', function(){
            var ti   = btn.dataset.ti;
            var row  = document.getElementById('emTask' + ti);
            var isDone = btn.classList.toggle('checked');
            if (row) row.classList.toggle('done', isDone);
            btn.textContent = isDone ? '✓' : '';

            /* Recalculate % */
            var total  = checks.length;
            var done   = document.querySelectorAll('#rewireEmergencyWrapper .cnm-em-task-check.checked').length;
            var pct    = Math.round(done / total * 100);
            if (bar) bar.style.width = pct + '%';
            /* Update badge text of the row */
            var badge = row ? row.querySelector('.cnm-em-task-badge') : null;
            if (badge) {
                badge.textContent = isDone ? '✓ Done' : '○ Pending';
                badge.style.background = isDone ? '#10B981' : 'rgba(255,255,255,0.07)';
                badge.style.color = isDone ? '#fff' : 'var(--text-muted)';
            }
        });
    });
})();
</script>

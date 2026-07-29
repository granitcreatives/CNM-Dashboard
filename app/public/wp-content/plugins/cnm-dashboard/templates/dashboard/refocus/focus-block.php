<?php
/**
 * Component: REFOCUS -> Focus Block Launcher UI Presentation Template
 * 
 * Deep Work Focus Block Launcher with circular countdown timer centerpiece,
 * 4 duration cards, left & right guidance columns, pre-block checklist,
 * today's focus mission, upcoming focus blocks, and bottom statistics bar.
 * 
 * Variables:
 * - $dto: DashboardDTO
 */
$targetExam = get_user_meta($dto->studentId, 'cnm_target_exam', true) ?: 'JEE';
$showBio = ($targetExam === 'NEET');

$weeklyActiveHrs = ($dto->weeklyActiveMinutes ?? 0) > 0 ? round($dto->weeklyActiveMinutes / 60, 1) : 0;
$dailyAvgHrs = $weeklyActiveHrs > 0 ? round($weeklyActiveHrs / 7, 1) : 0;

$studentId = (int)($dto->studentId ?? get_current_user_id());
$analytics = cnm_app(\CNM\Dashboard\Services\ToolAnalyticsService::class);
$repo      = cnm_app(\CNM\Dashboard\Database\UniversalToolRepository::class);

// Database First (Single Source of Truth): Check power_zone active state first, then mission_launch todayPlan
$pzState   = $repo->getCurrentState($studentId, 'power_zone', 'default');
$todayPlan = $analytics->getTodayPlan($studentId);

$pData = [];
$pStatus = 'In Progress';

if ($pzState && !empty($pzState->data_decoded) && strtotime($pzState->updated_at) >= strtotime(wp_date('Y-m-d 00:00:00'))) {
    $pData = $pzState->data_decoded;
    $pStatus = ucfirst($pzState->status ?? 'Active Priority');
} elseif ($todayPlan) {
    $pData = $todayPlan->data_decoded;
    $pStatus = ucfirst($todayPlan->status ?? 'In Progress');
}

$pSubj  = $pData['subject'] ?? 'Physics';
$pTopic = $pData['topic'] ?? ($pData['chapter'] ?? 'Electrostatics Problems');
$pDur   = (int)($pData['duration_minutes'] ?? ($pData['duration'] ?? 90));
?>
<div class="cnm-focus-launcher-wrapper" id="refocusFocusLauncherWrapper">

    <!-- 1. Hero Header -->
    <div class="cnm-focus-header-bar">
        <div class="cnm-focus-title-block">
            <div style="display: flex; align-items: center; gap: 14px;">
                <div class="cnm-focus-icon-badge">⚡</div>
                <div>
                    <h2 class="cnm-focus-main-title">Focus Block</h2>
                    <p class="cnm-focus-sub-title">Close distractions. Study with full focus. Build your rank.</p>
                </div>
            </div>
        </div>

        <div class="cnm-focus-header-telemetry">
            <div class="cnm-focus-chip">
                <span class="cnm-focus-chip-label">Study Streak</span>
                <span class="cnm-focus-chip-val" style="color: var(--primary-gold);">🔥 <?php echo (int) $dto->streakCount; ?> Days</span>
            </div>
            <div class="cnm-focus-chip">
                <span class="cnm-focus-chip-label">Readiness Tier</span>
                <span class="cnm-focus-chip-val" style="color: var(--primary-emerald);">
                    <?php echo !empty($dto->readinessUnlocked) ? esc_html($dto->readinessTier) : 'Building…'; ?>
                </span>
            </div>
            <div class="cnm-focus-chip">
                <span class="cnm-focus-chip-label">Student</span>
                <span class="cnm-focus-chip-val" style="color: var(--text-primary);"><?php echo esc_html($dto->userName); ?></span>
            </div>
        </div>
    </div>

    <!-- 2. Focus Duration Cards (4 Cards Grid) -->
    <div class="cnm-focus-duration-grid">
        <!-- 60 Mins -->
        <div class="cnm-duration-card" onclick="selectDuration(60, this)">
            <div class="cnm-duration-icon">⚡</div>
            <div class="cnm-duration-time">60 Mins</div>
            <div class="cnm-duration-sub">Good start</div>
        </div>

        <!-- 90 Mins (Default Active) -->
        <div class="cnm-duration-card active" onclick="selectDuration(90, this)">
            <div class="cnm-duration-icon">🔥</div>
            <div class="cnm-duration-time">90 Mins</div>
            <div class="cnm-duration-sub">Best for deep focus</div>
        </div>

        <!-- 120 Mins -->
        <div class="cnm-duration-card" onclick="selectDuration(120, this)">
            <div class="cnm-duration-icon">🚀</div>
            <div class="cnm-duration-time">120 Mins</div>
            <div class="cnm-duration-sub">High-output session</div>
        </div>

        <!-- Custom -->
        <div class="cnm-duration-card" onclick="selectDuration('custom', this)">
            <div class="cnm-duration-icon">⚙️</div>
            <div class="cnm-duration-time">Custom</div>
            <div class="cnm-duration-sub">Set your own time</div>
        </div>
    </div>

    <!-- 3. Pro Tip Strip -->
    <div class="cnm-card cnm-glass-card cnm-protip-strip">
        <div style="display: flex; align-items: center; gap: 10px; font-size: 13px; color: var(--text-primary);">
            <span style="font-size: 16px;">💡</span>
            <span><strong>Tip:</strong> 90 minutes works best for JEE and NEET preparation. Your brain retains more when you study without breaks.</span>
        </div>
    </div>

    <!-- 3-Column Centerpiece Layout (Left Guidance | Main Launcher | Right Guidance) -->
    <div class="cnm-focus-main-grid">

        <!-- 5. LEFT GUIDANCE COLUMN -->
        <div class="cnm-guidance-col">
            <div class="cnm-card cnm-glass-card" style="height: 100%; padding: 22px; display: flex; flex-direction: column; gap: 18px;">
                <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                    <h3 class="cnm-title-section">🎯 Before You Start</h3>
                    <span class="cnm-label-small cnm-badge-purple">Checklist</span>
                </div>

                <div class="cnm-guidance-item">
                    <div class="cnm-guidance-icon">📵</div>
                    <div>
                        <h4 class="cnm-guidance-title">Put Your Phone Away</h4>
                        <p class="cnm-guidance-desc">Mute all notifications and keep your phone out of reach. One ping can break 20 minutes of focus.</p>
                    </div>
                </div>

                <div class="cnm-guidance-item">
                    <div class="cnm-guidance-icon">🎧</div>
                    <div>
                        <h4 class="cnm-guidance-title">Get Into Focus Mode</h4>
                        <p class="cnm-guidance-desc">Use headphones or find a quiet spot. Close extra browser tabs. Just you and your textbook.</p>
                    </div>
                </div>

                <div class="cnm-guidance-item">
                    <div class="cnm-guidance-icon">🧠</div>
                    <div>
                        <h4 class="cnm-guidance-title">Know What You'll Study</h4>
                        <p class="cnm-guidance-desc">Open your book or notes to the topic before starting the timer. Don't waste session time on setup.</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- 4. MAIN FOCUS LAUNCHER CENTERPIECE -->
        <div class="cnm-focus-centerpiece">
            <div class="cnm-card cnm-glass-card cnm-centerpiece-card">
                
                <!-- Circular Countdown Ring -->
                <div class="cnm-timer-ring-container">
                    <svg class="cnm-timer-ring-svg" width="240" height="240">
                        <circle class="cnm-timer-ring-bg" stroke="rgba(255, 255, 255, 0.06)" stroke-width="12" fill="transparent" r="105" cx="120" cy="120" />
                        <circle class="cnm-timer-ring-progress" stroke="url(#goldGrad)" stroke-width="12" fill="transparent" r="105" cx="120" cy="120" stroke-dasharray="660" stroke-dashoffset="60" stroke-linecap="round" />
                        <defs>
                            <linearGradient id="goldGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                                <stop offset="0%" stop-color="var(--primary-gold)" />
                                <stop offset="100%" stop-color="#F59E0B" />
                            </linearGradient>
                        </defs>
                    </svg>
                    <div class="cnm-timer-display-inner">
                        <div class="cnm-timer-digits" id="timerDigits"><?php echo sprintf('%02d:00', (int)$pDur); ?></div>
                        <div class="cnm-timer-sublabel" id="timerSublabel">Deep Work Session</div>
                    </div>
                </div>

                <!-- Mission Context Display -->
                <div style="background:rgba(255,255,255,0.03); border:1px solid rgba(255,255,255,0.08); border-radius:10px; padding:12px 16px; margin:16px 0; text-align:center;">
                    <div style="font-size:11px; color:#38bdf8; font-weight:700; text-transform:uppercase;">TODAY'S STUDY PLAN</div>
                    <div style="font-size:15px; font-weight:800; color:#fff; margin-top:2px;" id="fb-mission-title"><?php echo esc_html($pSubj); ?> – <?php echo esc_html($pTopic); ?></div>
                    <div style="display:flex; justify-content:center; gap:16px; margin-top:6px; font-size:12px;">
                        <div><span style="color:#94a3b8;">Duration:</span> <strong style="color:#fbbf24;" id="fb-mission-dur"><?php echo (int)$pDur; ?> Mins</strong></div>
                        <div><span style="color:#94a3b8;">Status:</span> <strong style="color:#38bdf8;" id="fb-mission-status"><?php echo esc_html($pStatus); ?></strong></div>
                    </div>
                </div>

                <!-- Action CTAs -->
                <div class="cnm-focus-cta-group">
                    <button class="cnm-btn cnm-btn--primary cnm-btn--large cnm-start-btn" id="start-focus-session-btn" style="background:#38bdf8; color:#0f172a; font-weight:800;">
                        ▶ Start Focus Session
                    </button>
                    <button class="cnm-btn cnm-btn--secondary cnm-btn--small" id="finish-focus-session-btn" style="display:none; background:#10b981; color:#fff; font-weight:800;">
                        ✔ Finish Session
                    </button>
                </div>

            </div>
        </div>

        <!-- 6. RIGHT GUIDANCE COLUMN -->
        <div class="cnm-guidance-col">
            <div class="cnm-card cnm-glass-card" style="height: 100%; padding: 22px; display: flex; flex-direction: column; gap: 18px;">
                <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                    <h3 class="cnm-title-section">⚡ What You'll Earn</h3>
                    <span class="cnm-label-small cnm-badge-gold">Rewards</span>
                </div>

                <div class="cnm-guidance-item">
                    <div class="cnm-guidance-icon" style="background: rgba(245, 158, 11, 0.15); border-color: rgba(245, 158, 11, 0.3);">⚡</div>
                    <div>
                        <h4 class="cnm-guidance-title">Rank XP</h4>
                        <p class="cnm-guidance-desc">Finish a 90-minute session and earn +350 Rank XP toward your next tier.</p>
                    </div>
                </div>

                <div class="cnm-guidance-item">
                    <div class="cnm-guidance-icon" style="background: rgba(16, 185, 129, 0.15); border-color: rgba(16, 185, 129, 0.3);">📈</div>
                    <div>
                        <h4 class="cnm-guidance-title">Readiness Score Goes Up</h4>
                        <p class="cnm-guidance-desc">Each completed Focus Block improves your Readiness Score. More sessions = better rank prediction.</p>
                    </div>
                </div>

                <div class="cnm-guidance-item">
                    <div class="cnm-guidance-icon" style="background: rgba(139, 92, 246, 0.15); border-color: rgba(139, 92, 246, 0.3);">🏆</div>
                    <div>
                        <h4 class="cnm-guidance-title">Instant XP on Start</h4>
                        <p class="cnm-guidance-desc">You get +150 XP just for starting. So begin — the momentum builds from there.</p>
                    </div>
                </div>
            </div>
        </div>

    </div>

    <!-- 2-Column Grid: Today's Focus Mission & Pre-Block Checklist -->
    <div class="cnm-focus-grid-2col" style="margin-top: 20px;">
        
        <!-- 7. Today's Priority Topic -->
        <div class="cnm-card cnm-glass-card" style="padding: 22px;">
            <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                <h3 class="cnm-title-section">🎯 Focus on This Today</h3>
                <span class="cnm-label-small cnm-badge-gold">Weak Area</span>
            </div>

            <div style="display: flex; flex-direction: column; gap: 12px; margin-top: 14px;">
                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <span style="font-size: 16px; font-weight: 800; color: var(--text-primary);">
                        <?php echo !empty($dto->weaknesses) ? esc_html($dto->weaknesses[0]['topic_name']) : 'Start with your first diagnostic test'; ?>
                    </span>
                    <span class="cnm-badge-purple" style="font-size: 11px; padding: 4px 10px; border-radius: 4px;">Top Priority</span>
                </div>

                <p style="font-size: 13px; color: var(--text-secondary); line-height: 1.5; margin: 0;">
                    This is the topic where you have the most room to improve. Studying it today will give you the biggest boost to your Readiness Score.
                </p>

                <div style="display: flex; gap: 16px; margin-top: 6px; font-size: 12px;">
                    <div><span style="color: var(--text-muted);">Recommended Time:</span> <strong style="color: var(--text-primary);">90 Mins</strong></div>
                    <div><span style="color: var(--text-muted);">XP Reward:</span> <strong style="color: var(--primary-gold);">+350 XP</strong></div>
                    <div><span style="color: var(--text-muted);">Exam Path:</span> <strong style="color: var(--primary-emerald);"><?php echo esc_html($targetExam); ?></strong></div>
                </div>
            </div>
        </div>

        <!-- 8. Pre-Block Checklist -->
        <div class="cnm-card cnm-glass-card" style="padding: 22px;">
            <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                <h3 class="cnm-title-section">☑️ Are You Ready?</h3>
                <span class="cnm-label-small" style="color: var(--primary-emerald);">Quick Check</span>
            </div>

            <div class="cnm-checklist-grid" style="margin-top: 14px;">
                <label class="cnm-checklist-item"><input type="checkbox" checked> <span>Phone is away and on silent</span></label>
                <label class="cnm-checklist-item"><input type="checkbox" checked> <span>Water bottle and stationery ready</span></label>
                <label class="cnm-checklist-item"><input type="checkbox" checked> <span>Notebook and pen nearby</span></label>
                <label class="cnm-checklist-item"><input type="checkbox" checked> <span>All notifications turned off</span></label>
                <label class="cnm-checklist-item"><input type="checkbox" checked> <span>Ready to study without stopping</span></label>
            </div>

            <div style="margin-top: 16px;">
                <button class="cnm-btn cnm-btn--primary" style="width: 100%; justify-content: center; height: 42px; font-weight: 800;" onclick="alert('Great! You are ready. Start your Focus Block now.')">
                    Yes, I’m Ready
                </button>
            </div>
        </div>

    </div>

    <!-- 9. Today's Scheduled Sessions -->
    <div class="cnm-card cnm-glass-card" style="margin-top: 20px; padding: 22px;">
        <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
            <h3 class="cnm-title-section">📅 Today's Study Sessions</h3>
            <span class="cnm-label-small cnm-badge-gold">Scheduled</span>
        </div>

        <div style="margin-top: 14px;">
            <?php if (empty($dto->dailyMissions)): ?>
            <div style="padding: 24px; text-align: center; color: var(--text-muted); font-size: 13px;">
                <p style="margin: 0; font-weight: 600; color: var(--text-secondary);">No sessions scheduled for today.</p>
                <p style="margin: 4px 0 0 0; font-size: 11.5px;">Go to your Study Planner to add focus sessions to your schedule.</p>
            </div>
            <?php else: ?>
            <div style="display: flex; flex-direction: column; gap: 10px;">
                <?php foreach ($dto->dailyMissions as $idx => $m): ?>
                <div style="display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-radius: 8px;">
                    <div style="display: flex; align-items: center; gap: 14px;">
                        <span class="cnm-label-small cnm-badge-purple" style="font-size: 10px;">Block #<?php echo $idx + 1; ?></span>
                        <div>
                            <div style="font-size: 13.5px; font-weight: 700; color: var(--text-primary);"><?php echo esc_html($m['mission_title'] ?? ''); ?></div>
                            <div style="font-size: 11px; color: var(--text-secondary);"><?php echo esc_html($m['description'] ?? ''); ?></div>
                        </div>
                    </div>
                    <span style="font-size: 12px; font-weight: 700; color: var(--primary-gold);">90 Mins</span>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- 10. Bottom Statistics Bar (3 Premium Cards) -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-top: 20px;">
        <div class="cnm-card cnm-glass-card" style="padding: 18px; text-align: center;">
            <span class="cnm-label-small">Best Daily Focus Average</span>
            <div style="font-size: 24px; font-weight: 800; color: var(--primary-gold); margin-top: 4px;">
                <?php echo $dailyAvgHrs > 0 ? $dailyAvgHrs . ' hrs/day' : 'No Data Yet'; ?>
            </div>
            <span style="font-size: 11px; color: var(--text-muted);"><?php echo $weeklyActiveHrs > 0 ? "{$weeklyActiveHrs} total weekly focus hrs" : 'No focus history recorded'; ?></span>
        </div>

        <div class="cnm-card cnm-glass-card" style="padding: 18px; text-align: center;">
            <span class="cnm-label-small">Today's Focus Target</span>
            <?php if ($todayPlan && !empty($pSubj)): ?>
            <div style="font-size: 16px; font-weight: 800; color: var(--primary-emerald); margin-top: 6px;" id="fb-today-target-subj"><?php echo esc_html($pSubj); ?></div>
            <div style="font-size: 12px; color: #94a3b8; margin-top: 2px;" id="fb-today-target-topic"><?php echo esc_html($pTopic); ?></div>
            <div style="font-size: 22px; font-weight: 800; color: #fbbf24; margin-top: 4px;" id="fb-today-target-dur"><?php echo (int)$pDur; ?> Minutes</div>
            <span style="font-size: 10px; color: #64748b; margin-top: 4px; display:block;">Mission Source: Mission Launch</span>
            <?php else: ?>
            <div style="font-size: 24px; font-weight: 800; color: var(--primary-emerald); margin-top: 4px;">No Plan Today</div>
            <span style="font-size: 11px; color: var(--text-muted);">Create a Mission to set today's target</span>
            <?php endif; ?>
        </div>

        <div class="cnm-card cnm-glass-card" style="padding: 18px; text-align: center;">
            <span class="cnm-label-small">Today's Active Focus Time</span>
            <div style="font-size: 24px; font-weight: 800; color: #A78BFA; margin-top: 4px;">
                <?php echo ($dto->weeklyActiveMinutes ?? 0) > 0 ? $dto->weeklyActiveMinutes . ' Mins' : 'No Data Yet'; ?>
            </div>
            <span style="font-size: 11px; color: var(--text-muted);">Recorded focus session time</span>
        </div>
    </div>

    <!-- Focus Session History -->
    <div class="cnm-card cnm-glass-card" style="margin-top: 20px; padding: 22px;">
        <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px; margin-bottom: 14px;">
            <h3 class="cnm-title-section">📋 Focus Session History</h3>
            <span class="cnm-label-small cnm-badge-purple">Permanent Record</span>
        </div>
        <div style="max-height: 260px; overflow-y: auto;">
            <table style="width:100%; border-collapse:collapse; font-size:13px;">
                <thead>
                    <tr style="color:#64748b; font-size:11px; font-weight:700; text-transform:uppercase; border-bottom:1px solid rgba(255,255,255,0.06);">
                        <th style="text-align:left; padding:8px 10px;">Time</th>
                        <th style="text-align:left; padding:8px 10px;">Subject</th>
                        <th style="text-align:left; padding:8px 10px;">Topic</th>
                        <th style="text-align:left; padding:8px 10px;">Duration</th>
                        <th style="text-align:left; padding:8px 10px;">Status</th>
                    </tr>
                </thead>
                <tbody id="focus-history-body">
                    <?php
                    $focusHistory = $analytics->getAllHistory((int)($dto->studentId ?? get_current_user_id()), 'mission_launch', 20);
                    if (!empty($focusHistory)):
                        foreach ($focusHistory as $fRow):
                            $fd = $fRow->data_decoded;
                            $fSubj = !empty($fd['subject']) ? $fd['subject'] : 'General';
                            $fTopic = !empty($fd['topic']) ? $fd['topic'] : '—';
                            $fDur = !empty($fd['duration']) ? (int)$fd['duration'] : 45;
                            $fStatus = $fRow->status ?? 'planned';
                            $fColor = $fStatus === 'completed' ? '#10b981' : ($fStatus === 'in_progress' ? '#38bdf8' : '#fbbf24');
                            $fIcon = $fStatus === 'completed' ? '🟢' : ($fStatus === 'in_progress' ? '🔵' : '🟡');
                            $fDate = date('H:i · M d', strtotime($fRow->created_at));
                    ?>
                    <tr style="border-bottom:1px solid rgba(255,255,255,0.04); transition:background 0.15s;" onmouseover="this.style.background='rgba(255,255,255,0.02)'" onmouseout="this.style.background='transparent'">
                        <td style="padding:9px 10px; color:#64748b;"><?php echo esc_html($fDate); ?></td>
                        <td style="padding:9px 10px; color:#fff; font-weight:700;"><?php echo esc_html($fSubj); ?></td>
                        <td style="padding:9px 10px; color:#cbd5e1;"><?php echo esc_html($fTopic); ?></td>
                        <td style="padding:9px 10px; color:#fbbf24; font-weight:700;"><?php echo $fDur; ?> Mins</td>
                        <td style="padding:9px 10px;"><span style="color:<?php echo $fColor; ?>; font-weight:800; font-size:11px;"><?php echo $fIcon; ?> <?php echo ucfirst(str_replace('_', ' ', $fStatus)); ?></span></td>
                    </tr>
                    <?php
                        endforeach;
                    else:
                    ?>
                    <tr><td colspan="5" style="padding:24px; text-align:center; color:#64748b;">No focus sessions yet. Complete your first Focus Block to populate history.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<script>
function selectDuration(mins, el) {
    document.querySelectorAll('.cnm-duration-card').forEach(card => card.classList.remove('active'));
    el.classList.add('active');
    const digits = document.getElementById('timerDigits');
    if (digits) {
        if (mins === 'custom') {
            digits.innerText = '45:00';
        } else {
            digits.innerText = mins + ':00';
        }
    }
}
</script>

<style>
/* ═══════════════════════════════════════════════════════════════════════════
   REFOCUS -> Focus Block Launcher UI Presentation Styles
   ═══════════════════════════════════════════════════════════════════════════ */

.cnm-focus-launcher-wrapper {
    display: flex;
    flex-direction: column;
    gap: 0;
    font-family: inherit;
}

.cnm-focus-header-bar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    background: var(--card-bg, rgba(20, 20, 20, 0.65));
    border: 1px solid var(--border-color, rgba(255, 255, 255, 0.12));
    border-radius: 14px;
    padding: 22px 26px;
    backdrop-filter: blur(12px);
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.35);
    margin-bottom: 20px;
}

.cnm-focus-icon-badge {
    width: 44px;
    height: 44px;
    border-radius: 12px;
    background: rgba(245, 158, 11, 0.12);
    border: 1px solid rgba(245, 158, 11, 0.3);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 22px;
}

.cnm-focus-main-title {
    font-size: 22px;
    font-weight: 800;
    color: var(--text-primary);
    margin: 0;
    background: linear-gradient(135deg, #FFFFFF 0%, #E2E8F0 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}

.cnm-focus-sub-title {
    font-size: 13px;
    color: var(--text-secondary);
    margin: 4px 0 0 0;
}

.cnm-focus-header-telemetry {
    display: flex;
    gap: 12px;
    align-items: center;
}

.cnm-focus-chip {
    background: var(--sidebar-bg, #141414);
    border: 1px solid var(--border-color);
    padding: 8px 14px;
    border-radius: 10px;
    display: flex;
    flex-direction: column;
    gap: 2px;
    min-width: 100px;
    text-align: center;
}

.cnm-focus-chip-label {
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: var(--text-muted);
    font-weight: 700;
}

.cnm-focus-chip-val {
    font-size: 13px;
    font-weight: 800;
}

/* 2. Focus Duration Cards Grid */
.cnm-focus-duration-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 16px;
    margin-bottom: 16px;
}

.cnm-duration-card {
    background: var(--card-bg, rgba(20, 20, 20, 0.65));
    border: 1px solid var(--border-color);
    border-radius: 12px;
    padding: 18px 20px;
    backdrop-filter: blur(10px);
    cursor: pointer;
    transition: all 0.2s ease;
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    gap: 6px;
}

.cnm-duration-card:hover {
    border-color: rgba(245, 158, 11, 0.5);
    transform: translateY(-2px);
}

.cnm-duration-card.active {
    border: 2px solid var(--primary-gold);
    background: rgba(245, 158, 11, 0.08);
    box-shadow: 0 0 20px rgba(245, 158, 11, 0.2);
}

.cnm-duration-icon {
    font-size: 24px;
}

.cnm-duration-time {
    font-size: 18px;
    font-weight: 800;
    color: var(--text-primary);
}

.cnm-duration-sub {
    font-size: 11.5px;
    color: var(--text-secondary);
}

.cnm-protip-strip {
    padding: 12px 18px;
    margin-bottom: 20px;
    border-left: 3px solid var(--primary-gold);
}

/* 3-Column Centerpiece Layout */
.cnm-focus-main-grid {
    display: grid;
    grid-template-columns: 280px 1fr 280px;
    gap: 20px;
}

.cnm-guidance-col {
    display: flex;
    flex-direction: column;
}

.cnm-guidance-item {
    display: flex;
    align-items: flex-start;
    gap: 12px;
}

.cnm-guidance-icon {
    width: 36px;
    height: 36px;
    border-radius: 10px;
    background: rgba(255,255,255,0.04);
    border: 1px solid var(--border-color);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
    flex-shrink: 0;
}

.cnm-guidance-title {
    font-size: 13px;
    font-weight: 700;
    color: var(--text-primary);
    margin: 0;
}

.cnm-guidance-desc {
    font-size: 11.5px;
    color: var(--text-secondary);
    margin: 2px 0 0 0;
    line-height: 1.4;
}

/* Centerpiece Card */
.cnm-centerpiece-card {
    padding: 36px 24px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    height: 100%;
    box-shadow: 0 12px 36px rgba(0,0,0,0.4);
}

.cnm-timer-ring-container {
    position: relative;
    width: 240px;
    height: 240px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 24px;
}

.cnm-timer-ring-svg {
    transform: rotate(-90deg);
}

.cnm-timer-display-inner {
    position: absolute;
    display: flex;
    flex-direction: column;
    align-items: center;
}

.cnm-timer-digits {
    font-size: 46px;
    font-weight: 800;
    color: var(--text-primary);
    letter-spacing: 1px;
    line-height: 1;
}

.cnm-timer-sublabel {
    font-size: 12px;
    font-weight: 600;
    color: var(--primary-gold);
    margin-top: 6px;
    text-transform: uppercase;
    letter-spacing: 1px;
}

.cnm-focus-cta-group {
    display: flex;
    flex-direction: column;
    gap: 12px;
    width: 100%;
    max-width: 260px;
}

.cnm-start-btn {
    width: 100%;
    justify-content: center;
    height: 48px;
    font-size: 15px;
    font-weight: 800;
    box-shadow: 0 4px 20px rgba(245, 158, 11, 0.3);
}

.cnm-focus-grid-2col {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
    gap: 20px;
}

.cnm-checklist-grid {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.cnm-checklist-item {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 13px;
    color: var(--text-primary);
    cursor: pointer;
    padding: 8px 12px;
    background: rgba(255,255,255,0.02);
    border: 1px solid var(--border-color);
    border-radius: 6px;
}
.cnm-checklist-item input {
    accent-color: var(--primary-emerald);
    width: 16px;
    height: 16px;
}

@media (max-width: 1100px) {
    .cnm-focus-main-grid {
        grid-template-columns: 1fr;
    }
}
</style>

<script>
document.addEventListener('DOMContentLoaded', () => {
    let timerInterval = null;
    let secondsRemaining = 90 * 60;

    const startBtn = document.getElementById('start-focus-session-btn');
    const finishBtn = document.getElementById('finish-focus-session-btn');
    const timerDigits = document.getElementById('timerDigits');
    const statusEl = document.getElementById('fb-mission-status');
    const titleEl = document.getElementById('fb-mission-title');
    const durEl = document.getElementById('fb-mission-dur');

    function resetAndHydrateFocusBlock(plan) {
        if (!plan || !plan.subject) return;

        // 1. Clear previous timer interval & state
        if (timerInterval) {
            clearInterval(timerInterval);
            timerInterval = null;
        }

        // 2. Reset buttons to initial state
        if (startBtn) {
            startBtn.style.display = 'block';
            startBtn.disabled = false;
            startBtn.innerHTML = '▶ Start Focus Session';
        }
        if (finishBtn) {
            finishBtn.style.display = 'none';
            finishBtn.disabled = false;
            finishBtn.textContent = '✔ Finish Session';
            finishBtn.style.background = '#10b981';
        }

        // 3. Hydrate new mission data
        if (titleEl) titleEl.textContent = `${plan.subject} – ${plan.topic}`;
        if (durEl) durEl.textContent = `${plan.duration} Mins`;
        if (statusEl) {
            statusEl.textContent = 'In Progress';
            statusEl.style.color = '#38bdf8';
        }

        const mins = String(plan.duration || 90).padStart(2, '0');
        if (timerDigits) timerDigits.textContent = `${mins}:00`;
        secondsRemaining = (parseInt(plan.duration) || 90) * 60;
    }

    // Subscribe to Event Bus for focus block start (New Mission Event)
    document.addEventListener('cnm:focus-block:start', (e) => {
        resetAndHydrateFocusBlock(e.detail);
    });

    // Hydrate active session on initial page load
    try {
        const stored = sessionStorage.getItem('cnm_active_focus_plan');
        if (stored) resetAndHydrateFocusBlock(JSON.parse(stored));
    } catch(e) {}

    if (startBtn) {
        startBtn.addEventListener('click', () => {
            startBtn.style.display = 'none';
            if (finishBtn) finishBtn.style.display = 'block';

            if (statusEl) statusEl.textContent = 'In Progress';

            // Start countdown
            const durText = document.getElementById('fb-mission-dur')?.textContent || '90';
            const initialMins = parseInt(durText) || 90;
            secondsRemaining = initialMins * 60;

            timerInterval = setInterval(() => {
                secondsRemaining--;
                if (secondsRemaining <= 0) {
                    clearInterval(timerInterval);
                    secondsRemaining = 0;
                    if (finishBtn) finishBtn.click();
                }
                const m = String(Math.floor(secondsRemaining / 60)).padStart(2, '0');
                const s = String(secondsRemaining % 60).padStart(2, '0');
                if (timerDigits) timerDigits.textContent = `${m}:${s}`;
            }, 1000);
        });
    }

    if (finishBtn) {
        finishBtn.addEventListener('click', async () => {
            if (timerInterval) clearInterval(timerInterval);

            finishBtn.disabled = true;
            finishBtn.textContent = 'Saving Completion...';

            let storedPlan = { subject: 'Physics', topic: 'Electrostatics Problems', duration: 90 };
            try {
                const raw = sessionStorage.getItem('cnm_active_focus_plan');
                if (raw) storedPlan = JSON.parse(raw);
            } catch(e) {}

            try {
                const mgr = new UniversalToolManager('mission_launch');
                const res = await mgr.save(storedPlan, 'completed', 100.0);
                mgr.showSuccessToast(res.delta || 5, 'Mission Completed!', '+5 Readiness Awarded');

                // === Inject new row into Focus Session History (no refresh needed) ===
                const historyBody = document.getElementById('focus-history-body');
                if (historyBody) {
                    const noDataRow = historyBody.querySelector('td[colspan]');
                    if (noDataRow) noDataRow.closest('tr').remove();

                    const now = new Date();
                    const timeStr = now.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) + ' · ' +
                                    now.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
                    const newRow = document.createElement('tr');
                    newRow.style.cssText = 'border-bottom:1px solid rgba(255,255,255,0.04);';
                    newRow.innerHTML = `
                        <td style="padding:9px 10px; color:#64748b;">${timeStr}</td>
                        <td style="padding:9px 10px; color:#fff; font-weight:700;">${storedPlan.subject || '—'}</td>
                        <td style="padding:9px 10px; color:#cbd5e1;">${storedPlan.topic || '—'}</td>
                        <td style="padding:9px 10px; color:#fbbf24; font-weight:700;">${storedPlan.duration || 45} Mins</td>
                        <td style="padding:9px 10px;"><span style="color:#10b981; font-weight:800; font-size:11px;">🟢 Completed</span></td>
                    `;
                    historyBody.insertBefore(newRow, historyBody.firstChild);
                }

                // === Update Mission History row status inline in Mission Launch page ===
                const pastTbody = document.getElementById('past-sessions-body');
                if (pastTbody && pastTbody.firstElementChild) {
                    const badge = pastTbody.firstElementChild.querySelector('span');
                    if (badge) {
                        badge.textContent = '🟢 Completed';
                        badge.style.color = '#10b981';
                        badge.style.borderColor = '#10b981';
                    }
                }

                // === Update Focus Insights sidebar widget live ===
                const completedEl = document.getElementById('focus-completed-today');
                const focusTimeEl = document.getElementById('focus-time-today');
                if (completedEl) {
                    const prev = parseInt(completedEl.textContent) || 0;
                    const next = prev + 1;
                    completedEl.textContent = `${next} Sessions`;
                    if (focusTimeEl) {
                        focusTimeEl.textContent = `${next * (parseInt(storedPlan.duration) || 45)} Minutes`;
                    }
                }

                if (statusEl) {
                    statusEl.textContent = 'Completed';
                    statusEl.style.color = '#10b981';
                }

                // Dispatch single completion event across all dashboard listeners
                if (window.cnmDispatch) {
                    window.cnmDispatch('cnm:focus-block:completed', { plan: storedPlan, res });
                }

                finishBtn.textContent = '✔ Session Completed';
                finishBtn.style.background = '#10b981';

                // Automatically Navigate Back to REWIRE -> Mission Launch after 1.2 seconds
                setTimeout(() => {
                    const rewireNav = document.querySelector('.cnm-nav-link[data-target="rewire"]') ||
                                      document.querySelector('.cnm-nav-link[data-target="dashboard"]');
                    if (rewireNav) {
                        rewireNav.click();
                    } else {
                        window.location.hash = 'rewire';
                    }
                }, 1200);

            } catch(err) {
                console.error('Focus block finish error:', err);
                finishBtn.disabled = false;
                finishBtn.textContent = '✔ Finish Session';
            }
        });
    }
});
</script>

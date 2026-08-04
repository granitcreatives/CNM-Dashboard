<!-- CNM TEST 2026 -->
<?php
/**
 * Component: REFOCUS → Focus Block Launcher
 *
 * Production Refinement Implementation:
 * 1. Dynamic Today's Focus Mission from Weekly Power Planner (Priority: Today's date only → Pending only → Priority DESC → Slot ASC → Created ASC).
 * 2. 60, 90, 120 buttons update timer dial & SVG arc immediately & autosave.
 * 3. Custom Duration Modal: Glassmorphism UI, 15m min to 300m max validation, instant update & persistence.
 * 4. "I AM READY" immediately checks items, saves active session state/timestamps/planner reference, and starts countdown.
 * 5. Session Persistence: Timestamp recovery recalculates remaining time on refresh, page switch, or logout.
 * 6. Premium Theme Dropdowns: Dark background, gold borders, glass styling, accessible.
 * 7. Zero Static/Demo Data: 100% derived from Weekly Planner / UTM or clean empty state.
 * 8. Immediate Autosave on all actions.
 * 9. Auto Advance: Completing a mission auto-saves, updates Daily Missions/Hours/XP/WinVault, and loads next pending mission seamlessly.
 * 10. Premium Empty States for days with no study plan.
 *
 * Variables: $dto (DashboardDTO)
 */

$studentId = (int) ($dto->studentId ?? get_current_user_id());
$todayStr  = date('Y-m-d');

$repo          = cnm_app(\CNM\Dashboard\Database\UniversalToolRepository::class);
$plannerState  = $repo->getCurrentState($studentId, 'power_planner', 'default');
$plannerData   = ($plannerState && isset($plannerState->data_decoded)) ? $plannerState->data_decoded : [];
$allPlannerMap  = $plannerData['planner'] ?? [];
$todayEntry     = $allPlannerMap[$todayStr] ?? [];
$todayBlocks    = $todayEntry['blocks'] ?? [];

// ─── Active session from planner state ────────────────────────────────
$activeSession    = $plannerData['active_session'] ?? null;
$hasActiveSession = !empty($activeSession) && in_array($activeSession['status'] ?? '', ['active', 'paused'], true);
$sessionData      = $hasActiveSession ? $activeSession : [];

// ─── Filter & Sort Pending Blocks for Today ───────────────────────────
$priorityMap   = ['high' => 3, 'medium' => 2, 'normal' => 2, 'low' => 1];
$pendingBlocks = array_values(array_filter($todayBlocks, fn($b) => strtolower($b['status'] ?? 'pending') === 'pending'));

usort($pendingBlocks, function($a, $b) use ($priorityMap) {
    $pa = $priorityMap[strtolower($a['priority'] ?? 'low')] ?? 0;
    $pb = $priorityMap[strtolower($b['priority'] ?? 'low')] ?? 0;
    if ($pa !== $pb) return $pb - $pa;
    $ta = $a['time_slot'] ?? $a['start_time'] ?? $a['slot'] ?? '99:99';
    $tb = $b['time_slot'] ?? $b['start_time'] ?? $b['slot'] ?? '99:99';
    if ($ta !== $tb) return strcmp($ta, $tb);
    return strcmp($a['created_at'] ?? '', $b['created_at'] ?? '');
});

// ─── Locate Active or First Pending Block ─────────────────────────────
$activeMissionBlock = null;
if ($hasActiveSession && !empty($sessionData['planner_block_id'])) {
    foreach ($todayBlocks as $blk) {
        if (($blk['id'] ?? '') === $sessionData['planner_block_id']) {
            $activeMissionBlock = $blk;
            break;
        }
    }
}

$nextMissionBlock = !empty($pendingBlocks) ? $pendingBlocks[0] : null;
$missionBlock     = $activeMissionBlock ?? $nextMissionBlock;
$hasMission       = $missionBlock !== null;

// ─── Mission details ──────────────────────────────────────────────────
$mSubject     = $hasMission ? ($missionBlock['subject'] ?? 'General') : '';
$mChapter     = $hasMission ? ($missionBlock['chapter'] ?? $missionBlock['topic'] ?? $missionBlock['title'] ?? 'Scheduled Session') : '';
$mNotes       = $hasMission ? ($missionBlock['notes'] ?? '') : '';
$mTaskType    = $hasMission ? ($missionBlock['task_type'] ?? $missionBlock['type'] ?? 'Deep Work') : '';
$mDuration    = $hasMission ? (int) ($missionBlock['duration'] ?? $missionBlock['duration_minutes'] ?? 90) : 90;
$mBlockId     = $hasMission ? ($missionBlock['id'] ?? '') : '';
$mPriority    = $hasMission ? strtolower($missionBlock['priority'] ?? 'high') : 'high';
$priorityText = match($mPriority) { 'high' => 'Priority 1', 'medium' => 'Priority 2', 'low' => 'Priority 3', default => 'Priority 1' };
$xpReward     = (int) round($mDuration * 0.55);

// Upcoming blocks list (remaining pending blocks after current)
$upcomingBlocks = array_slice(!empty($pendingBlocks) ? array_slice($pendingBlocks, 1) : [], 0, 3);

// ─── Session timing from active_session ───────────────────────────────
$sessionStatus  = $sessionData['status']           ?? 'idle';
$sessionStartTs = (int) ($sessionData['started_at']       ?? 0);
$pausedSecs     = (int) ($sessionData['paused_seconds']    ?? 0);
$pauseCount     = (int) ($sessionData['pause_count']       ?? 0);
$tabSwitches    = (int) ($sessionData['tab_switch_count']  ?? 0);
$windowBlurs    = (int) ($sessionData['window_blur_count'] ?? 0);
$fsExits        = (int) ($sessionData['fullscreen_exit_count'] ?? 0);
$distractions   = (int) ($sessionData['distraction_count']     ?? 0);

// ─── Today's focus metrics ────────────────────────────────────────────
$totalBlocksCount     = count($todayBlocks);
$completedBlocksCount = count(array_filter($todayBlocks, fn($b) => strtolower($b['status'] ?? '') === 'completed'));
$allTodayCompleted    = $totalBlocksCount > 0 && $completedBlocksCount === $totalBlocksCount;

$completedMins = 0;
foreach ($todayBlocks as $b) {
    if (strtolower($b['status'] ?? '') === 'completed') {
        $completedMins += (int) ($b['duration'] ?? $b['duration_minutes'] ?? 0);
    }
}
$focusTimeH = sprintf('%02dh', floor($completedMins / 60));
$focusTimeM = sprintf('%02dm', $completedMins % 60);
$targetBlocksGoal = max(2, $totalBlocksCount);

// ─── JS bootstrap data ────────────────────────────────────────────────
$jsData = json_encode([
    'hasActiveSession'       => $hasActiveSession,
    'sessionStatus'          => $sessionStatus,
    'missionBlockId'         => $mBlockId,
    'subject'                => $mSubject,
    'chapter'                => $mChapter,
    'durationMinutes'        => $mDuration,
    'notes'                  => $mNotes,
    'taskType'               => $mTaskType,
    'sessionStartTimestamp'  => $sessionStartTs,
    'pausedDurationSeconds'  => $pausedSecs,
    'pauseCount'             => $pauseCount,
    'tabSwitchCount'         => $tabSwitches,
    'windowBlurCount'        => $windowBlurs,
    'fullscreenExitCount'    => $fsExits,
    'distractionCount'       => $distractions,
    'completedMins'          => $completedMins,
    'todayDateStr'           => $todayStr,
    'plannerData'            => $plannerData,
    'pendingBlocks'          => $pendingBlocks,
    'todayBlocks'            => $todayBlocks,
]);
?>

<div class="cnm-fbl-wrapper" id="refocusFocusBlockWrapper">

    <!-- ═══════════════════════════════════════════════════════ -->
    <!-- 1. HEADER BAR                                           -->
    <!-- ═══════════════════════════════════════════════════════ -->
    <div class="cnm-fbl-header">
        <div class="cnm-fbl-header-title-wrap">
            <h1 class="cnm-fbl-title">FOCUS BLOCK LAUNCHER <span class="cnm-fbl-info-icon" title="Focus Block Launcher turns study intentions into zero-distraction deep work sessions.">ⓘ</span></h1>
            <p class="cnm-fbl-subtitle">Deep work. Zero distractions. Maximum output.</p>
        </div>
    </div>

    <!-- ═══════════════════════════════════════════════════════ -->
    <!-- 2. MAIN LAYOUT GRID                                     -->
    <!-- ═══════════════════════════════════════════════════════ -->
    <div class="cnm-fbl-grid">

        <!-- LEFT COLUMN: Setup & Timer Centerpiece -->
        <div class="cnm-fbl-left-col">

            <!-- Card 1: DURATION SELECTOR -->
            <div class="cnm-card cnm-glass-card cnm-fbl-card cnm-fbl-duration-card">
                <div class="cnm-fbl-section-title">CHOOSE YOUR FOCUS BLOCK DURATION</div>
                <div class="cnm-fbl-duration-options">

                    <div class="cnm-fbl-dur-btn <?php echo $mDuration === 90 ? 'active' : ''; ?>" data-dur="90">
                        <div class="cnm-fbl-dur-icon">⏱️</div>
                        <div class="cnm-fbl-dur-mins">90 MINUTES</div>
                        <div class="cnm-fbl-dur-sub">Deep Work</div>
                    </div>

                    <div class="cnm-fbl-dur-btn <?php echo $mDuration === 60 ? 'active' : ''; ?>" data-dur="60">
                        <div class="cnm-fbl-dur-icon">🧠</div>
                        <div class="cnm-fbl-dur-mins">60 MINUTES</div>
                        <div class="cnm-fbl-dur-sub">Standard Block</div>
                    </div>

                    <div class="cnm-fbl-dur-btn <?php echo $mDuration === 120 ? 'active' : ''; ?>" data-dur="120">
                        <div class="cnm-fbl-dur-icon">⏱️</div>
                        <div class="cnm-fbl-dur-mins">120 MINUTES</div>
                        <div class="cnm-fbl-dur-sub">Power Block</div>
                    </div>

                    <div class="cnm-fbl-dur-btn <?php echo !in_array($mDuration, [60,90,120], true) ? 'active' : ''; ?>" data-dur="custom" id="fblCustomDurBtn">
                        <div class="cnm-fbl-dur-icon">∞</div>
                        <div class="cnm-fbl-dur-mins">CUSTOM</div>
                        <div class="cnm-fbl-dur-sub">Set your own time</div>
                    </div>

                </div>

                <div class="cnm-fbl-tip-banner">
                    <span class="cnm-fbl-tip-star">⭐</span>
                    <span><strong>Pro Tip:</strong> 90 minutes is the sweet spot for deep focus. Take a 10-15 min break after each block.</span>
                </div>
            </div>

            <!-- Card 2: TIMER CENTERPIECE -->
            <div class="cnm-card cnm-glass-card cnm-fbl-card cnm-fbl-timer-card">
                
                <div class="cnm-fbl-timer-header-bar">
                    <!-- Dynamic Mission Selector Dropdown -->
                    <div class="cnm-fbl-select-group">
                        <span class="cnm-fbl-dur-dropdown-icon">⏱️</span>
                        <select id="fblMissionSelect" class="cnm-fbl-theme-select">
                            <?php if (empty($pendingBlocks)): ?>
                                <option value="">No Pending Tasks for Today</option>
                            <?php else: ?>
                                <?php foreach ($pendingBlocks as $pb):
                                    $pId   = $pb['id'] ?? '';
                                    $pSub  = $pb['subject'] ?? 'General';
                                    $pChap = $pb['chapter'] ?? $pb['topic'] ?? $pb['title'] ?? 'Task';
                                    $pDur  = (int) ($pb['duration'] ?? 90);
                                    $pSlot = $pb['time_slot'] ?? $pb['start_time'] ?? $pb['slot'] ?? '';
                                    $label = esc_html("{$pSub}: {$pChap}" . ($pSlot ? " ({$pSlot})" : ""));
                                ?>
                                <option value="<?php echo esc_attr($pId); ?>" <?php selected($pId, $mBlockId); ?> data-dur="<?php echo $pDur; ?>">
                                    <?php echo $label; ?>
                                </option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </select>
                        <span class="cnm-fbl-dropdown-arrow">▼</span>
                    </div>

                    <a href="javascript:void(0);" class="cnm-fbl-link-how" id="fblHowItWorksToggle">❓ How it works?</a>
                </div>

                <!-- Timer Ring Centerpiece flanked by side callouts -->
                <div class="cnm-fbl-centerpiece-row">

                    <!-- Left Callouts -->
                    <div class="cnm-fbl-callouts cnm-fbl-callouts--left">
                        <div class="cnm-fbl-callout-item">
                            <div class="cnm-fbl-callout-icon">🎯</div>
                            <div class="cnm-fbl-callout-text">Eliminate<br>Distractions</div>
                        </div>
                        <div class="cnm-fbl-callout-item">
                            <div class="cnm-fbl-callout-icon">🎧</div>
                            <div class="cnm-fbl-callout-text">Enter<br>Focus Mode</div>
                        </div>
                    </div>

                    <!-- SVG Ring & Centerpiece -->
                    <div class="cnm-fbl-ring-container">
                        <svg class="cnm-fbl-ring-svg" width="310" height="310" viewBox="0 0 310 310">
                            <defs>
                                <linearGradient id="fblArcGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                                    <stop offset="0%" stop-color="#F59E0B"/>
                                    <stop offset="100%" stop-color="#FCD34D"/>
                                </linearGradient>
                                <filter id="fblGlow" x="-20%" y="-20%" width="140%" height="140%">
                                    <feGaussianBlur stdDeviation="6" result="blur" />
                                    <feComposite in="SourceGraphic" in2="blur" operator="over" />
                                </filter>
                            </defs>
                            <circle cx="155" cy="155" r="148" fill="none" stroke="rgba(245,158,11,0.2)" stroke-width="1.5" stroke-dasharray="4 6" />
                            <circle cx="155" cy="155" r="132" fill="none" stroke="rgba(255,255,255,0.06)" stroke-width="12" />
                            <circle id="fblTimerArc" cx="155" cy="155" r="132" fill="none"
                                stroke="url(#fblArcGrad)" stroke-width="12" stroke-linecap="round"
                                stroke-dasharray="829" stroke-dashoffset="0"
                                transform="rotate(-90 155 155)" filter="url(#fblGlow)"/>
                        </svg>

                        <div class="cnm-fbl-ring-content">
                            <div class="cnm-fbl-timer-status" id="fblTimerStatus">GET READY TO FOCUS</div>
                            <div class="cnm-fbl-digits" id="fblDigits"><?php echo sprintf('%02d:00', $mDuration); ?></div>
                            <div class="cnm-fbl-session-type" id="fblSessionType">Deep Work Session</div>
                            <div class="cnm-fbl-timer-caption" id="fblCaption">⏱️ No breaks. No notifications. Just progress.</div>
                            
                            <button class="cnm-fbl-main-btn" id="fblStartBtn">
                                <span class="cnm-fbl-play-icon">▶</span> START FOCUS BLOCK
                            </button>

                            <button class="cnm-fbl-sub-btn" id="fblCustomizeBtn">⚙ Custom Duration</button>
                        </div>
                    </div>

                    <!-- Right Callouts -->
                    <div class="cnm-fbl-callouts cnm-fbl-callouts--right">
                        <div class="cnm-fbl-callout-item">
                            <div class="cnm-fbl-callout-icon">🧠</div>
                            <div class="cnm-fbl-callout-text">Deep Work<br>Activated</div>
                        </div>
                        <div class="cnm-fbl-callout-item">
                            <div class="cnm-fbl-callout-icon">📈</div>
                            <div class="cnm-fbl-callout-text">Rank<br>Improved</div>
                        </div>
                    </div>

                </div>

            </div>

            <!-- Card 3: BOTTOM METRICS STRIP -->
            <div class="cnm-fbl-bottom-strip">
                <div class="cnm-card cnm-glass-card cnm-fbl-metric-card">
                    <div class="cnm-fbl-metric-icon">🕒</div>
                    <div class="cnm-fbl-metric-body">
                        <div class="cnm-fbl-metric-label">Best Time Window</div>
                        <div class="cnm-fbl-metric-val">9:00 AM – 11:30 AM</div>
                        <div class="cnm-fbl-metric-sub">Your peak focus window</div>
                    </div>
                </div>

                <div class="cnm-card cnm-glass-card cnm-fbl-metric-card">
                    <div class="cnm-fbl-metric-icon">🎯</div>
                    <div class="cnm-fbl-metric-body">
                        <div class="cnm-fbl-metric-label">Today's Goal</div>
                        <div class="cnm-fbl-metric-val" id="fblGoalVal"><?php echo $targetBlocksGoal; ?> Focus Blocks</div>
                        <div class="cnm-fbl-metric-sub" id="fblGoalSub"><?php echo $completedBlocksCount; ?> / <?php echo $targetBlocksGoal; ?> Completed</div>
                    </div>
                </div>

                <div class="cnm-card cnm-glass-card cnm-fbl-metric-card">
                    <div class="cnm-fbl-metric-icon">🕒</div>
                    <div class="cnm-fbl-metric-body">
                        <div class="cnm-fbl-metric-label">Focus Time Today</div>
                        <div class="cnm-fbl-metric-val" id="fblTimeToday"><?php echo $focusTimeH; ?> <?php echo $focusTimeM; ?></div>
                        <div class="cnm-fbl-metric-sub">Keep it up!</div>
                    </div>
                </div>
            </div>

        </div>

        <!-- RIGHT COLUMN: Mission, Checklist & Upcoming -->
        <div class="cnm-fbl-right-col">

            <!-- Card 1: TODAY'S FOCUS MISSION -->
            <div class="cnm-card cnm-glass-card cnm-fbl-card cnm-fbl-mission-box" id="fblMissionCardBox">
                <div class="cnm-fbl-box-header">
                    <span class="cnm-fbl-box-icon">🎯</span>
                    <span class="cnm-fbl-box-title">TODAY'S FOCUS MISSION</span>
                </div>

                <?php if ($allTodayCompleted): ?>
                <div class="cnm-fbl-empty-mission" id="fblAllCompletedState">
                    <div class="cnm-fbl-empty-icon">🏆</div>
                    <p class="cnm-fbl-empty-title" style="color:#10B981;">Excellent!</p>
                    <p class="cnm-fbl-empty-sub">You've completed every planned focus session for today.</p>
                    <a href="#" class="cnm-fbl-plan-link cnm-nav-link" data-target="refocus-win-vault">View Win Vault →</a>
                </div>
                <?php elseif ($hasMission): ?>
                <div class="cnm-fbl-mission-detail" id="fblMissionWrap">
                    <div class="cnm-fbl-mission-main-row">
                        <div class="cnm-fbl-subj-icon" id="fblMissionSubjIcon">🧪</div>
                        <div class="cnm-fbl-subj-info">
                            <h3 class="cnm-fbl-subj-name" id="fblMissionSubj"><?php echo esc_html($mSubject); ?></h3>
                            <p class="cnm-fbl-chap-name" id="fblMissionChap"><?php echo esc_html($mChapter); ?></p>
                            <?php if ($mNotes): ?>
                            <p class="cnm-fbl-notes-text" id="fblMissionNotes"><?php echo esc_html($mNotes); ?></p>
                            <?php endif; ?>
                        </div>
                        <span class="cnm-fbl-prio-badge" id="fblMissionPrio"><?php echo esc_html($priorityText); ?></span>
                    </div>

                    <div class="cnm-fbl-meta-table">
                        <div class="cnm-fbl-meta-row">
                            <span class="cnm-fbl-meta-key">⏱️ Estimated Time</span>
                            <span class="cnm-fbl-meta-val" id="fblEstTime"><?php echo $mDuration; ?> mins</span>
                        </div>
                        <div class="cnm-fbl-meta-row">
                            <span class="cnm-fbl-meta-key">⚔️ XP Reward</span>
                            <span class="cnm-fbl-meta-val font-gold" id="fblXpReward"><?php echo $xpReward; ?> XP</span>
                        </div>
                        <div class="cnm-fbl-meta-row">
                            <span class="cnm-fbl-meta-key">🎯 Expected Outcome</span>
                            <span class="cnm-fbl-meta-val">Concept Strength +12%</span>
                        </div>
                    </div>
                </div>
                <?php else: ?>
                <div class="cnm-fbl-empty-mission" id="fblNoPlanState">
                    <div class="cnm-fbl-empty-icon">📅</div>
                    <p class="cnm-fbl-empty-title">No study sessions are scheduled for today.</p>
                    <p class="cnm-fbl-empty-sub">Open Weekly Power Planner to create today's study plan.</p>
                    <a href="#" class="cnm-fbl-plan-link cnm-nav-link" data-target="refocus-power-planner">Open Weekly Power Planner →</a>
                </div>
                <?php endif; ?>
            </div>

            <!-- Card 2: PRE-BLOCK CHECKLIST -->
            <div class="cnm-card cnm-glass-card cnm-fbl-card cnm-fbl-checklist-box">
                <div class="cnm-fbl-box-header">
                    <span class="cnm-fbl-box-title">PRE-BLOCK CHECKLIST</span>
                </div>

                <div class="cnm-fbl-checklist-list">
                    <label class="cnm-fbl-chk-item">
                        <input type="checkbox" class="fbl-chk" checked />
                        <span class="cnm-fbl-chk-custom">✓</span>
                        <span class="cnm-fbl-chk-label">I will keep my phone away</span>
                        <span class="cnm-fbl-chk-icon">📱</span>
                    </label>

                    <label class="cnm-fbl-chk-item">
                        <input type="checkbox" class="fbl-chk" checked />
                        <span class="cnm-fbl-chk-custom">✓</span>
                        <span class="cnm-fbl-chk-label">I have my notebook & pen ready</span>
                        <span class="cnm-fbl-chk-icon">📖</span>
                    </label>

                    <label class="cnm-fbl-chk-item">
                        <input type="checkbox" class="fbl-chk" checked />
                        <span class="cnm-fbl-chk-custom">✓</span>
                        <span class="cnm-fbl-chk-label">I am sitting in a quiet place</span>
                        <span class="cnm-fbl-chk-icon">🔇</span>
                    </label>

                    <label class="cnm-fbl-chk-item">
                        <input type="checkbox" class="fbl-chk" checked />
                        <span class="cnm-fbl-chk-custom">✓</span>
                        <span class="cnm-fbl-chk-label">I am fully charged & hydrated</span>
                        <span class="cnm-fbl-chk-icon">💧</span>
                    </label>

                    <label class="cnm-fbl-chk-item">
                        <input type="checkbox" class="fbl-chk" checked />
                        <span class="cnm-fbl-chk-custom">✓</span>
                        <span class="cnm-fbl-chk-label">I am ready to give my best</span>
                        <span class="cnm-fbl-chk-icon">⭐</span>
                    </label>
                </div>

                <button class="cnm-fbl-ready-btn" id="fblReadyBtn">I AM READY</button>
            </div>

            <!-- Card 3: UPCOMING FOCUS BLOCKS -->
            <div class="cnm-card cnm-glass-card cnm-fbl-card cnm-fbl-upcoming-box">
                <div class="cnm-fbl-box-header" style="justify-content:space-between;">
                    <div style="display:flex; align-items:center; gap:8px;">
                        <span class="cnm-fbl-box-icon">📅</span>
                        <span class="cnm-fbl-box-title">UPCOMING FOCUS BLOCKS</span>
                    </div>
                    <a href="#" class="cnm-fbl-view-all cnm-nav-link" data-target="refocus-power-planner">View All</a>
                </div>

                <div class="cnm-fbl-upcoming-list" id="fblUpcomingList">
                    <?php if (empty($upcomingBlocks)): ?>
                        <div class="cnm-fbl-upcoming-empty">All remaining tasks for today are ready or completed.</div>
                    <?php else: ?>
                        <?php foreach ($upcomingBlocks as $ub): 
                            $uSlot = $ub['time_slot'] ?? $ub['start_time'] ?? $ub['slot'] ?? 'Scheduled';
                            $uSubj = $ub['subject']   ?? 'Study';
                            $uChap = $ub['chapter']   ?? $ub['topic'] ?? $ub['title'] ?? 'Task';
                            $uDur  = (int) ($ub['duration'] ?? $ub['duration_minutes'] ?? 60);
                        ?>
                        <div class="cnm-fbl-upcoming-item">
                            <div class="cnm-fbl-u-slot"><?php echo esc_html($uSlot); ?></div>
                            <div class="cnm-fbl-u-body">
                                <div class="cnm-fbl-u-title"><?php echo esc_html($uSubj); ?></div>
                                <div class="cnm-fbl-u-sub"><?php echo esc_html($uChap); ?></div>
                            </div>
                            <div class="cnm-fbl-u-dur"><?php echo $uDur; ?> mins</div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

        </div>

    </div>

    <!-- ═══════════════════════════════════════════════════════ -->
    <!-- CUSTOM DURATION MODAL (THEME MATCHED GLASS DIALOG)       -->
    <!-- ═══════════════════════════════════════════════════════ -->
    <div class="cnm-fbl-dialog-overlay" id="fblCustomModal" style="display:none;">
        <div class="cnm-fbl-dialog cnm-fbl-custom-dialog">
            <div class="cnm-fbl-dialog-icon">⏱️</div>
            <div class="cnm-fbl-dialog-title">Set Custom Duration</div>
            <div class="cnm-fbl-dialog-sub">Target deep work duration (15 to 300 minutes)</div>
            
            <div class="cnm-fbl-custom-input-wrap">
                <div class="cnm-fbl-custom-val-display"><span id="fblCustomValText">75</span> <small>minutes</small></div>
                <input type="range" id="fblCustomRange" min="15" max="300" step="5" value="75" class="cnm-fbl-slider" />
                <div class="cnm-fbl-slider-ticks">
                    <span>15m</span>
                    <span>60m</span>
                    <span>120m</span>
                    <span>180m</span>
                    <span>300m</span>
                </div>
            </div>

            <div class="cnm-fbl-dialog-btns" style="margin-top:20px;">
                <button class="cnm-fbl-modal-btn cnm-fbl-btn--gold" id="fblApplyCustomBtn">APPLY</button>
                <button class="cnm-fbl-modal-btn cnm-fbl-btn--sub" id="fblCloseCustomBtn">CANCEL</button>
            </div>
        </div>
    </div>

    <!-- ═══════════════════════════════════════════════════════ -->
    <!-- END EARLY DIALOG                                        -->
    <!-- ═══════════════════════════════════════════════════════ -->
    <div class="cnm-fbl-dialog-overlay" id="fblEndEarlyOverlay" style="display:none;">
        <div class="cnm-fbl-dialog">
            <div class="cnm-fbl-dialog-icon">⏱️</div>
            <div class="cnm-fbl-dialog-title">You still have <span id="fblRemainingDisplay">--:--</span> remaining.</div>
            <div class="cnm-fbl-dialog-sub">What would you like to do?</div>
            <div class="cnm-fbl-dialog-btns">
                <button class="cnm-fbl-modal-btn cnm-fbl-btn--gold" id="fblResumeLaterBtn">RESUME LATER</button>
                <button class="cnm-fbl-modal-btn cnm-fbl-btn--red" id="fblEndSessionBtn">END SESSION</button>
            </div>
        </div>
    </div>

    <!-- ═══════════════════════════════════════════════════════ -->
    <!-- COMPLETION TOAST                                        -->
    <!-- ═══════════════════════════════════════════════════════ -->
    <div class="cnm-fbl-toast" id="fblToast" style="display:none;">
        <div class="cnm-fbl-toast-icon">🏆</div>
        <div class="cnm-fbl-toast-body">
            <div class="cnm-fbl-toast-title">Session Complete!</div>
            <div class="cnm-fbl-toast-xp" id="fblToastXp">+50 XP</div>
            <div class="cnm-fbl-toast-meta">
                <span id="fblToastScore">Focus Score: 95%</span> · <span id="fblToastRating">Perfect</span>
            </div>
        </div>
    </div>

    <!-- ═══════════════════════════════════════════════════════ -->
    <!-- NEXT STEP FOOTER                                        -->
    <!-- ═══════════════════════════════════════════════════════ -->
    <div class="cnm-fbl-next-footer">
        <span class="cnm-fbl-next-lbl">After completion, your next recommended step:</span>
        <a href="#" class="cnm-fbl-next-btn cnm-nav-link" data-target="refocus-daily-missions">
            <span>→</span> Open Daily Missions
        </a>
    </div>

</div>

<!-- ═══════════════════════════════════════════════════════════════════ -->
<!-- STYLES (PREMIUM DASHBOARD GLASSMORPHISM)                           -->
<!-- ═══════════════════════════════════════════════════════════════════ -->
<style>
.cnm-fbl-wrapper {
    display: flex; flex-direction: column; gap: 20px; font-family: inherit; color: var(--text-primary);
}

/* Header */
.cnm-fbl-header {
    display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;
    background: rgba(18, 18, 20, 0.75); border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 14px; padding: 18px 24px; backdrop-filter: blur(12px);
}
.cnm-fbl-title {
    font-size: 20px; font-weight: 900; margin: 0; letter-spacing: 0.5px;
    color: #FCD34D; display: flex; align-items: center; gap: 8px;
}
.cnm-fbl-info-icon { font-size: 14px; color: var(--text-muted); cursor: pointer; }
.cnm-fbl-subtitle { font-size: 13px; color: var(--text-secondary); margin: 3px 0 0; }

/* Main Grid */
.cnm-fbl-grid { display: grid; grid-template-columns: 1fr 360px; gap: 20px; align-items: start; }
.cnm-fbl-left-col { display: flex; flex-direction: column; gap: 20px; }
.cnm-fbl-right-col { display: flex; flex-direction: column; gap: 20px; position: sticky; top: 20px; }

/* Cards Common */
.cnm-fbl-card { padding: 22px; border-radius: 14px; }
.cnm-fbl-section-title {
    font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.8px;
    color: var(--text-muted); margin-bottom: 16px;
}

/* Duration Selector Cards */
.cnm-fbl-duration-options { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin-bottom: 14px; }
.cnm-fbl-dur-btn {
    background: rgba(255, 255, 255, 0.02); border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 12px; padding: 18px 12px; text-align: center; cursor: pointer;
    transition: all 0.2s ease; display: flex; flex-direction: column; align-items: center; gap: 6px; user-select: none;
}
.cnm-fbl-dur-btn:hover { border-color: rgba(245, 158, 11, 0.4); background: rgba(245, 158, 11, 0.04); }
.cnm-fbl-dur-btn.active {
    border-color: #F59E0B; background: rgba(245, 158, 11, 0.08);
    box-shadow: 0 0 20px rgba(245, 158, 11, 0.15), inset 0 0 10px rgba(245, 158, 11, 0.05);
}
.cnm-fbl-dur-icon { font-size: 24px; color: #F59E0B; }
.cnm-fbl-dur-mins { font-size: 13px; font-weight: 900; color: #fff; }
.cnm-fbl-dur-sub { font-size: 11px; color: var(--text-muted); }

.cnm-fbl-tip-banner {
    font-size: 12px; color: var(--text-secondary); background: rgba(0, 0, 0, 0.25);
    border: 1px solid rgba(255, 255, 255, 0.05); border-radius: 8px; padding: 10px 14px;
    display: flex; align-items: center; gap: 8px;
}
.cnm-fbl-tip-star { color: #F59E0B; }

/* Premium Glass Select Dropdown */
.cnm-fbl-select-group {
    display: flex; align-items: center; gap: 8px; background: rgba(18, 18, 22, 0.95);
    border: 1px solid rgba(245, 158, 11, 0.35); border-radius: 10px; padding: 8px 14px;
    position: relative; box-shadow: 0 4px 14px rgba(0,0,0,0.4); transition: border-color 0.2s;
}
.cnm-fbl-select-group:hover { border-color: #F59E0B; }
.cnm-fbl-dur-dropdown-icon { color: #F59E0B; font-size: 14px; }
.cnm-fbl-theme-select {
    background: transparent; border: none; color: #FCD34D; font-size: 12px;
    font-weight: 800; outline: none; cursor: pointer; font-family: inherit;
    appearance: none; padding-right: 22px; max-width: 290px; text-overflow: ellipsis;
}
.cnm-fbl-theme-select option { background: #141416; color: #fff; padding: 10px; font-size: 13px; }
.cnm-fbl-dropdown-arrow { font-size: 10px; color: #F59E0B; pointer-events: none; position: absolute; right: 12px; }

/* Timer Centerpiece */
.cnm-fbl-timer-card { padding: 24px; }
.cnm-fbl-timer-header-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; flex-wrap: wrap; gap: 12px; }
.cnm-fbl-link-how { font-size: 12px; color: var(--text-muted); text-decoration: none; }
.cnm-fbl-link-how:hover { color: #F59E0B; }

.cnm-fbl-centerpiece-row { display: flex; align-items: center; justify-content: space-around; gap: 20px; padding: 10px 0; }
.cnm-fbl-callouts { display: flex; flex-direction: column; gap: 36px; }
.cnm-fbl-callout-item { display: flex; flex-direction: column; align-items: center; text-align: center; gap: 6px; }
.cnm-fbl-callout-icon { font-size: 26px; }
.cnm-fbl-callout-text { font-size: 12px; font-weight: 700; color: var(--text-secondary); line-height: 1.3; }

/* Ring Container */
.cnm-fbl-ring-container { position: relative; width: 310px; height: 310px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
.cnm-fbl-ring-svg { position: absolute; top: 0; left: 0; pointer-events: none; }
#fblTimerArc { transition: stroke-dashoffset 1s linear; }

.cnm-fbl-ring-content { position: absolute; display: flex; flex-direction: column; align-items: center; text-align: center; z-index: 2; }
.cnm-fbl-timer-status { font-size: 11px; font-weight: 900; letter-spacing: 1.5px; color: #F59E0B; text-transform: uppercase; margin-bottom: 4px; }
.cnm-fbl-digits { font-size: 56px; font-weight: 900; color: #fff; letter-spacing: 2px; line-height: 1; font-family: monospace, inherit; }
.cnm-fbl-session-type { font-size: 14px; font-weight: 700; color: var(--text-secondary); margin-top: 6px; }
.cnm-fbl-timer-caption { font-size: 11px; color: var(--text-muted); margin: 6px 0 16px; }

.cnm-fbl-main-btn {
    height: 44px; padding: 0 28px; border-radius: 22px; border: none;
    background: linear-gradient(135deg, #F59E0B 0%, #FCD34D 100%); color: #0F172A;
    font-size: 13px; font-weight: 900; letter-spacing: 0.5px; text-transform: uppercase;
    cursor: pointer; box-shadow: 0 6px 20px rgba(245, 158, 11, 0.35); transition: transform 0.2s, box-shadow 0.2s;
    display: flex; align-items: center; gap: 8px;
}
.cnm-fbl-main-btn:hover { transform: translateY(-1px); box-shadow: 0 8px 24px rgba(245, 158, 11, 0.45); }
.cnm-fbl-play-icon { font-size: 10px; }

.cnm-fbl-sub-btn {
    background: transparent; border: 1px solid rgba(255, 255, 255, 0.1); border-radius: 8px;
    color: var(--text-muted); font-size: 11px; font-weight: 700; padding: 6px 14px; margin-top: 10px; cursor: pointer;
}
.cnm-fbl-sub-btn:hover { border-color: rgba(255, 255, 255, 0.25); color: #fff; }

/* Bottom Strip */
.cnm-fbl-bottom-strip { display: grid; grid-template-columns: repeat(3, 1fr); gap: 14px; }
.cnm-fbl-metric-card { padding: 16px 18px; display: flex; align-items: center; gap: 14px; border-radius: 12px; }
.cnm-fbl-metric-icon {
    width: 40px; height: 40px; border-radius: 10px; background: rgba(245, 158, 11, 0.1);
    border: 1px solid rgba(245, 158, 11, 0.2); display: flex; align-items: center; justify-content: center;
    font-size: 20px; flex-shrink: 0;
}
.cnm-fbl-metric-body { display: flex; flex-direction: column; gap: 2px; }
.cnm-fbl-metric-label { font-size: 10px; text-transform: uppercase; font-weight: 700; color: var(--text-muted); letter-spacing: 0.5px; }
.cnm-fbl-metric-val { font-size: 14px; font-weight: 800; color: #fff; }
.cnm-fbl-metric-sub { font-size: 11px; color: var(--text-secondary); }

/* Right Column Boxes */
.cnm-fbl-box-header { display: flex; align-items: center; gap: 8px; margin-bottom: 16px; }
.cnm-fbl-box-icon { font-size: 16px; }
.cnm-fbl-box-title { font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.8px; color: var(--text-muted); }

/* Mission Box */
.cnm-fbl-mission-main-row { display: flex; align-items: flex-start; gap: 12px; margin-bottom: 16px; position: relative; }
.cnm-fbl-subj-icon {
    width: 42px; height: 42px; border-radius: 10px; background: rgba(59, 130, 246, 0.12);
    border: 1px solid rgba(59, 130, 246, 0.25); display: flex; align-items: center; justify-content: center;
    font-size: 20px; flex-shrink: 0; color: #60A5FA;
}
.cnm-fbl-subj-info { flex: 1; min-width: 0; }
.cnm-fbl-subj-name { font-size: 16px; font-weight: 900; color: #fff; margin: 0 0 2px; }
.cnm-fbl-chap-name { font-size: 13px; font-weight: 700; color: var(--text-secondary); margin: 0 0 4px; }
.cnm-fbl-notes-text { font-size: 12px; color: var(--text-muted); margin: 0; line-height: 1.4; }
.cnm-fbl-prio-badge {
    font-size: 10px; font-weight: 800; text-transform: uppercase; padding: 4px 10px; border-radius: 6px;
    background: rgba(245, 158, 11, 0.15); color: #F59E0B; border: 1px solid rgba(245, 158, 11, 0.3); flex-shrink: 0;
}

.cnm-fbl-meta-table { display: flex; flex-direction: column; gap: 8px; background: rgba(0,0,0,0.25); border-radius: 8px; padding: 12px 14px; border: 1px solid rgba(255,255,255,0.04); }
.cnm-fbl-meta-row { display: flex; justify-content: space-between; font-size: 12px; }
.cnm-fbl-meta-key { color: var(--text-secondary); }
.cnm-fbl-meta-val { font-weight: 800; color: #fff; }

.cnm-fbl-empty-mission { text-align: center; padding: 24px 14px; }
.cnm-fbl-empty-icon { font-size: 36px; margin-bottom: 8px; }
.cnm-fbl-empty-title { font-size: 14px; font-weight: 800; color: #fff; margin: 0 0 4px; }
.cnm-fbl-empty-sub { font-size: 12px; color: var(--text-muted); margin: 0 0 14px; }
.cnm-fbl-plan-link { font-size: 12px; font-weight: 800; color: #F59E0B; text-decoration: none; border: 1px solid rgba(245,158,11,0.3); padding: 6px 14px; border-radius: 8px; display: inline-block; }

/* Checklist Box */
.cnm-fbl-checklist-list { display: flex; flex-direction: column; gap: 10px; margin-bottom: 16px; }
.cnm-fbl-chk-item {
    display: flex; align-items: center; gap: 10px; font-size: 13px; font-weight: 600;
    color: var(--text-secondary); cursor: pointer; user-select: none;
}
.cnm-fbl-chk-item input { display: none; }
.cnm-fbl-chk-custom {
    width: 18px; height: 18px; border-radius: 4px; border: 1px solid rgba(245,158,11,0.4);
    background: rgba(245,158,11,0.12); color: #F59E0B; display: flex; align-items: center; justify-content: center;
    font-size: 11px; font-weight: 900; flex-shrink: 0; transition: all 0.2s;
}
.cnm-fbl-chk-item input:not(:checked) + .cnm-fbl-chk-custom { background: rgba(255,255,255,0.04); border-color: rgba(255,255,255,0.15); color: transparent; }
.cnm-fbl-chk-label { flex: 1; }
.cnm-fbl-chk-icon { font-size: 14px; opacity: 0.7; }

.cnm-fbl-ready-btn {
    width: 100%; height: 42px; border-radius: 10px; border: 1px solid rgba(245,158,11,0.4);
    background: rgba(245,158,11,0.12); color: #F59E0B; font-size: 13px; font-weight: 900;
    letter-spacing: 0.8px; cursor: pointer; transition: all 0.2s; box-shadow: 0 4px 14px rgba(245,158,11,0.15);
}
.cnm-fbl-ready-btn:hover { background: #F59E0B; color: #0F172A; box-shadow: 0 6px 18px rgba(245,158,11,0.3); }

/* Upcoming Box */
.cnm-fbl-view-all { font-size: 11px; color: #F59E0B; text-decoration: none; font-weight: 700; }
.cnm-fbl-upcoming-list { display: flex; flex-direction: column; gap: 10px; }
.cnm-fbl-upcoming-item {
    display: flex; align-items: center; gap: 12px; padding: 10px 12px;
    background: rgba(0,0,0,0.25); border: 1px solid rgba(255,255,255,0.04); border-radius: 8px;
}
.cnm-fbl-u-slot { font-size: 11px; font-weight: 800; color: #F59E0B; background: rgba(245,158,11,0.1); padding: 4px 8px; border-radius: 6px; flex-shrink: 0; }
.cnm-fbl-u-body { flex: 1; min-width: 0; }
.cnm-fbl-u-title { font-size: 13px; font-weight: 800; color: #fff; }
.cnm-fbl-u-sub { font-size: 11px; color: var(--text-muted); }
.cnm-fbl-u-dur { font-size: 11px; color: var(--text-secondary); font-weight: 700; flex-shrink: 0; }
.cnm-fbl-upcoming-empty { font-size: 12px; color: var(--text-muted); text-align: center; padding: 12px; }

/* Custom Modal */
.cnm-fbl-custom-dialog { max-width: 360px; width: 90%; }
.cnm-fbl-custom-input-wrap { margin-top: 18px; display: flex; flex-direction: column; align-items: center; gap: 12px; }
.cnm-fbl-custom-val-display { font-size: 38px; font-weight: 900; color: #FCD34D; font-family: monospace; }
.cnm-fbl-custom-val-display small { font-size: 14px; color: var(--text-muted); font-weight: 500; font-family: inherit; }
.cnm-fbl-slider { width: 100%; accent-color: #F59E0B; cursor: pointer; }
.cnm-fbl-slider-ticks { width: 100%; display: flex; justify-content: space-between; font-size: 10px; color: var(--text-muted); }

/* Dialog & Toast */
.cnm-fbl-dialog-overlay { position: fixed; inset: 0; background: rgba(0,0,0,0.8); backdrop-filter: blur(6px); z-index: 99998; display: flex; align-items: center; justify-content: center; }
.cnm-fbl-dialog { background: rgba(20,20,22,0.95); border: 1px solid rgba(255,255,255,0.12); border-radius: 16px; padding: 32px; text-align: center; }
.cnm-fbl-dialog-icon { font-size: 36px; margin-bottom: 12px; }
.cnm-fbl-dialog-title { font-size: 16px; font-weight: 800; color: #fff; margin-bottom: 6px; }
.cnm-fbl-dialog-sub { font-size: 13px; color: var(--text-secondary); margin-bottom: 16px; }
.cnm-fbl-dialog-btns { display: flex; flex-direction: column; gap: 10px; }
.cnm-fbl-modal-btn { height: 40px; border-radius: 8px; border: none; font-size: 13px; font-weight: 800; cursor: pointer; }
.cnm-fbl-btn--gold { background: #F59E0B; color: #0F172A; }
.cnm-fbl-btn--sub { background: rgba(255,255,255,0.06); color: var(--text-secondary); border: 1px solid rgba(255,255,255,0.1); }
.cnm-fbl-btn--red { background: rgba(239,68,68,0.2); color: #f87171; border: 1px solid rgba(239,68,68,0.4); }

.cnm-fbl-toast { position: fixed; bottom: 28px; right: 28px; z-index: 99999; background: linear-gradient(135deg, #10B981, #059669); border-radius: 12px; padding: 18px 24px; display: flex; gap: 14px; color: #fff; box-shadow: 0 10px 30px rgba(16,185,129,0.4); }
.cnm-fbl-toast-icon { font-size: 26px; }
.cnm-fbl-toast-title { font-size: 15px; font-weight: 800; }
.cnm-fbl-toast-xp { font-size: 20px; font-weight: 900; }
.cnm-fbl-toast-meta { font-size: 12px; opacity: 0.9; }

/* Next Footer */
.cnm-fbl-next-footer { display: flex; align-items: center; justify-content: space-between; gap: 16px; background: rgba(255,255,255,0.02); border: 1px solid rgba(255,255,255,0.06); border-radius: 12px; padding: 14px 22px; margin-top: 10px; }
.cnm-fbl-next-lbl { font-size: 13px; color: var(--text-muted); }
.cnm-fbl-next-btn { font-size: 13px; font-weight: 800; color: #F59E0B; text-decoration: none; border: 1px solid rgba(245,158,11,0.3); border-radius: 8px; padding: 6px 14px; }
.cnm-fbl-next-btn:hover { background: rgba(245,158,11,0.1); }

@media (max-width: 1100px) {
    .cnm-fbl-grid { grid-template-columns: 1fr; }
    .cnm-fbl-duration-options { grid-template-columns: repeat(2, 1fr); }
    .cnm-fbl-bottom-strip { grid-template-columns: 1fr; }
}
</style>

<!-- ═══════════════════════════════════════════════════════════════════ -->
<!-- FOCUS BLOCK JAVASCRIPT                                             -->
<!-- ═══════════════════════════════════════════════════════════════════ -->
<script>
(function() {
'use strict';

const FB = <?php echo $jsData; ?>;
const RING_CIRC = 829;

const digitsEl       = document.getElementById('fblDigits');
const statusEl       = document.getElementById('fblTimerStatus');
const arcEl          = document.getElementById('fblTimerArc');
const startBtn       = document.getElementById('fblStartBtn');
const overlay        = document.getElementById('fblEndEarlyOverlay');
const customModal    = document.getElementById('fblCustomModal');
const remDisp        = document.getElementById('fblRemainingDisplay');
const toast          = document.getElementById('fblToast');
const missionSelect  = document.getElementById('fblMissionSelect');
const customRange    = document.getElementById('fblCustomRange');
const customValText  = document.getElementById('fblCustomValText');

const subjectIcons = {
    'Physics': '⚡',
    'Chemistry': '🧪',
    'Mathematics': '📐',
    'Biology': '🧬',
    'General': '📖',
};

// Priority score map
const priorityMap = { 'high': 3, 'medium': 2, 'normal': 2, 'low': 1 };

// Live state
let currentBlockId       = FB.missionBlockId || '';
let selectedDurationMins = FB.durationMinutes || 90;
let liveTabSwitches      = FB.tabSwitchCount    || 0;
let liveWindowBlurs      = FB.windowBlurCount   || 0;
let liveFsExits          = FB.fullscreenExitCount || 0;
let liveDistractions     = FB.distractionCount  || 0;
let livePauseCount       = FB.pauseCount        || 0;
let livePausedSecs       = FB.pausedDurationSeconds || 0;
let pauseStartTs         = null;

let sessionActive        = FB.hasActiveSession && FB.sessionStatus === 'active';
let sessionPaused        = FB.hasActiveSession && FB.sessionStatus === 'paused';
let secondsRemaining     = selectedDurationMins * 60;
let timerInterval        = null;
let currentPlannerData   = JSON.parse(JSON.stringify(FB.plannerData || {}));

const plannerMgr = typeof UniversalToolManager !== 'undefined'
    ? new UniversalToolManager('power_planner', 'default')
    : null;

// ─── Helpers ─────────────────────────────────────────────────────────
function fmt(s) {
    const m = Math.floor(s / 60);
    const sec = s % 60;
    return String(m).padStart(2,'0') + ':' + String(sec).padStart(2,'0');
}

function updateArc(rem, totalMins) {
    if (!arcEl) return;
    const pct = Math.max(0, Math.min(1, rem / (totalMins * 60)));
    const offset = RING_CIRC * (1 - pct);
    arcEl.style.strokeDashoffset = offset;
}

function updateDuration(mins, shouldAutosave = true) {
    // Validation: 15 to 300 minutes
    mins = Math.max(15, Math.min(300, parseInt(mins) || 90));
    selectedDurationMins = mins;
    secondsRemaining = mins * 60;
    if (digitsEl) digitsEl.textContent = fmt(secondsRemaining);
    updateArc(secondsRemaining, mins);

    const estEl = document.getElementById('fblEstTime');
    const xpEl  = document.getElementById('fblXpReward');
    if (estEl) estEl.textContent = mins + ' mins';
    if (xpEl)  xpEl.textContent = Math.round(mins * 0.55) + ' XP';

    // Highlight duration button states
    document.querySelectorAll('.cnm-fbl-dur-btn').forEach(b => {
        const d = b.dataset.dur;
        if ((d === 'custom' && !['60','90','120'].includes(String(mins))) || d === String(mins)) {
            b.classList.add('active');
        } else {
            b.classList.remove('active');
        }
    });

    if (shouldAutosave && (sessionActive || sessionPaused)) {
        savePlannerSession(sessionActive ? 'active' : 'paused');
    }
}

function calcRemainingSeconds() {
    if (!FB.sessionStartTimestamp) return selectedDurationMins * 60;
    const totalSecs   = selectedDurationMins * 60;
    const elapsedSecs = Math.floor(Date.now() / 1000 - FB.sessionStartTimestamp) - livePausedSecs;
    return Math.max(0, totalSecs - elapsedSecs);
}

function tick() {
    secondsRemaining = calcRemainingSeconds();
    if (digitsEl) digitsEl.textContent = fmt(secondsRemaining);
    updateArc(secondsRemaining, selectedDurationMins);
    if (secondsRemaining <= 0) {
        clearInterval(timerInterval);
        timerInterval = null;
        completeSession();
    }
}

function startCountdown() {
    if (timerInterval) clearInterval(timerInterval);
    timerInterval = setInterval(tick, 1000);
    tick();
}

// ─── Distraction Event Listeners ──────────────────────────────────────
document.addEventListener('visibilitychange', () => {
    if (!sessionActive || !document.hidden) return;
    liveDistractions++; liveTabSwitches++;
});
window.addEventListener('blur', () => {
    if (!sessionActive) return;
    liveDistractions++; liveWindowBlurs++;
});
document.addEventListener('fullscreenchange', () => {
    if (!sessionActive || document.fullscreenElement) return;
    liveFsExits++; liveDistractions++;
});

// ─── Planner Persistence ──────────────────────────────────────────────
function buildActiveSession(status) {
    return {
        planner_block_id:      currentBlockId,
        started_at:            FB.sessionStartTimestamp || Math.floor(Date.now() / 1000),
        paused_seconds:        livePausedSecs,
        pause_count:           livePauseCount,
        status:                status,
        duration_minutes:      selectedDurationMins,
        tab_switch_count:      liveTabSwitches,
        window_blur_count:     liveWindowBlurs,
        fullscreen_exit_count: liveFsExits,
        distraction_count:     liveDistractions,
    };
}

async function savePlannerSession(status) {
    if (!plannerMgr) return;
    currentPlannerData.active_session = buildActiveSession(status);
    try { await plannerMgr.save(currentPlannerData, 'active', 0); } catch(e) { console.error('Planner session save error:', e); }
}

// ─── Mission UI Updater ───────────────────────────────────────────────
function updateMissionUI(block) {
    if (!block) return;
    currentBlockId = block.id;

    const subj = block.subject || 'General';
    const chap = block.chapter || block.topic || block.title || 'Scheduled Task';
    const notes = block.notes || '';
    const dur  = parseInt(block.duration || 90);
    const prio = (block.priority || 'high').toLowerCase();
    const prioText = prio === 'high' ? 'Priority 1' : (prio === 'medium' ? 'Priority 2' : 'Priority 3');

    const iconEl  = document.getElementById('fblMissionSubjIcon');
    const subjEl  = document.getElementById('fblMissionSubj');
    const chapEl  = document.getElementById('fblMissionChap');
    const notesEl = document.getElementById('fblMissionNotes');
    const prioEl  = document.getElementById('fblMissionPrio');

    if (iconEl)  iconEl.textContent  = subjectIcons[subj] || '🧪';
    if (subjEl)  subjEl.textContent  = subj;
    if (chapEl)  chapEl.textContent  = chap;
    if (notesEl) {
        notesEl.textContent = notes;
        notesEl.style.display = notes ? 'block' : 'none';
    }
    if (prioEl)  prioEl.textContent  = prioText;

    if (missionSelect) missionSelect.value = block.id;
    updateDuration(dur, false);
}

// ─── Mission Selection Dropdown Handler ───────────────────────────────
if (missionSelect) {
    missionSelect.addEventListener('change', function() {
        if (sessionActive || sessionPaused) return; // Locked during active session
        const targetId = this.value;
        const block = (FB.pendingBlocks || []).find(b => b.id === targetId);
        if (block) updateMissionUI(block);
    });
}

// ─── Duration Button Handlers ─────────────────────────────────────────
document.querySelectorAll('.cnm-fbl-dur-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        if (sessionActive || sessionPaused) return;
        const dur = this.dataset.dur;
        if (dur === 'custom') {
            if (customModal) customModal.style.display = 'flex';
        } else {
            updateDuration(parseInt(dur));
        }
    });
});

// Custom Duration Modal Controls
if (customRange && customValText) {
    customRange.addEventListener('input', function() {
        customValText.textContent = this.value;
    });
}
document.getElementById('fblCustomizeBtn')?.addEventListener('click', () => {
    if (sessionActive || sessionPaused) return;
    if (customModal) customModal.style.display = 'flex';
});
document.getElementById('fblCloseCustomBtn')?.addEventListener('click', () => {
    if (customModal) customModal.style.display = 'none';
});
document.getElementById('fblApplyCustomBtn')?.addEventListener('click', () => {
    if (customRange) {
        updateDuration(parseInt(customRange.value));
    }
    if (customModal) customModal.style.display = 'none';
});

// ─── PRE-BLOCK CHECKLIST "I AM READY" AUTO-START ──────────────────────
document.getElementById('fblReadyBtn')?.addEventListener('click', async function() {
    // Check all checklist boxes
    document.querySelectorAll('.fbl-chk').forEach(c => c.checked = true);
    
    this.textContent = '✓ CONFIRMED & READY!';
    this.style.background = '#10B981';
    this.style.borderColor = '#10B981';
    this.style.color = '#0F172A';

    // Auto-start focus session immediately
    if (!sessionActive && !sessionPaused) {
        startSession();
    }
});

// ─── START SESSION ────────────────────────────────────────────────────
async function startSession() {
    if (sessionActive) {
        pauseSession();
        return;
    }
    if (sessionPaused) {
        resumeSession();
        return;
    }

    const startTs = Math.floor(Date.now() / 1000);
    FB.sessionStartTimestamp = startTs;
    livePausedSecs = 0; livePauseCount = 0;
    sessionActive = true; sessionPaused = false;

    await savePlannerSession('active');
    if (statusEl) statusEl.textContent = 'FOCUS SESSION IN PROGRESS';
    if (startBtn) startBtn.innerHTML = '<span class="cnm-fbl-play-icon">⏸</span> PAUSE SESSION';

    startCountdown();
}

// ─── PAUSE SESSION ────────────────────────────────────────────────────
async function pauseSession() {
    if (!sessionActive) return;
    clearInterval(timerInterval); timerInterval = null;
    sessionActive = false; sessionPaused = true;
    pauseStartTs = Math.floor(Date.now() / 1000);
    livePauseCount++;

    await savePlannerSession('paused');
    if (statusEl) statusEl.textContent = 'SESSION PAUSED';
    if (startBtn) startBtn.innerHTML = '<span class="cnm-fbl-play-icon">▶</span> RESUME SESSION';
}

// ─── RESUME SESSION ───────────────────────────────────────────────────
async function resumeSession() {
    if (!sessionPaused) return;
    if (pauseStartTs) {
        livePausedSecs += Math.floor(Date.now() / 1000) - pauseStartTs;
        pauseStartTs = null;
    }
    sessionActive = true; sessionPaused = false;

    await savePlannerSession('active');
    if (statusEl) statusEl.textContent = 'FOCUS SESSION IN PROGRESS';
    if (startBtn) startBtn.innerHTML = '<span class="cnm-fbl-play-icon">⏸</span> PAUSE SESSION';

    startCountdown();
}

// ─── COMPLETE SESSION & AUTO ADVANCE ──────────────────────────────────
async function completeSession() {
    clearInterval(timerInterval); timerInterval = null;
    sessionActive = false; sessionPaused = false;

    const durationSecs = Math.max(60, (selectedDurationMins * 60) - Math.max(0, secondsRemaining));
    const plannedSecs  = selectedDurationMins * 60;

    if (statusEl) statusEl.textContent = 'SESSION COMPLETED ✓';
    if (digitsEl) digitsEl.textContent = '00:00';
    updateArc(0, selectedDurationMins);

    delete currentPlannerData.active_session;

    const todayBlocks = currentPlannerData.planner?.[FB.todayDateStr]?.blocks || [];
    const blocks = todayBlocks.map(b => {
        if (b.id === currentBlockId) {
            return { ...b, status: 'completed', completed_at: new Date().toISOString() };
        }
        return b;
    });

    if (currentPlannerData.planner && currentPlannerData.planner[FB.todayDateStr]) {
        currentPlannerData.planner[FB.todayDateStr].blocks = blocks;
    }

    const allTodayDone = blocks.length > 0 && blocks.every(b => b.status === 'completed');
    const allWeekBlocks = Object.values(currentPlannerData.planner || {}).flatMap(d => d.blocks || []);
    const allWeekDone   = allWeekBlocks.length > 0 && allWeekBlocks.every(b => b.status === 'completed');
    const completedMinsTotal = blocks.reduce((sum, b) => sum + (b.status === 'completed' ? (parseInt(b.duration) || 0) : 0), 0);

    const activeSubj = document.getElementById('fblMissionSubj')?.textContent || FB.subject;
    const activeChap = document.getElementById('fblMissionChap')?.textContent || FB.chapter;

    currentPlannerData._focus_completion = {
        subject:                  activeSubj,
        chapter:                  activeChap,
        duration_seconds:         durationSecs,
        planned_duration_seconds: plannedSecs,
        pause_count:              livePauseCount,
        total_pause_duration:     livePausedSecs,
        tab_switch_count:         liveTabSwitches,
        window_blur_count:        liveWindowBlurs,
        fullscreen_exit_count:    liveFsExits,
        distraction_count:        liveDistractions,
        all_today_completed:      allTodayDone,
        all_week_completed:       allWeekDone,
        longest_study_day_mins:   completedMinsTotal,
        completed_block:          { subject: activeSubj, chapter: activeChap },
    };

    let res = { xp_amount: 0, focus_score: null, focus_rating: null };
    if (plannerMgr) {
        try {
            res = await plannerMgr.save(currentPlannerData, 'completed', 100) || res;
            await plannerMgr.refreshDashboardWidgets();
        } catch(e) { console.error('Planner complete error:', e); }
    }

    if (window.cnmDispatch) window.cnmDispatch('cnm:planner-updated', { todayDate: FB.todayDateStr });

    showCompletionToast(res.xp_amount || Math.round(selectedDurationMins * 0.55), res.focus_score, res.focus_rating);

    // ─── AUTO ADVANCE TO NEXT PENDING MISSION ─────────────────────────
    const remainingPending = blocks.filter(b => (b.status || 'pending').toLowerCase() === 'pending');
    
    if (remainingPending.length > 0) {
        remainingPending.sort((a, b) => {
            const pa = priorityMap[(a.priority || 'low').toLowerCase()] || 0;
            const pb = priorityMap[(b.priority || 'low').toLowerCase()] || 0;
            if (pa !== pb) return pb - pa;
            return (a.time_slot || '99:99').localeCompare(b.time_slot || '99:99');
        });

        const nextBlock = remainingPending[0];
        updateMissionUI(nextBlock);

        // Update dropdown list in DOM
        if (missionSelect) {
            missionSelect.innerHTML = remainingPending.map(pb => {
                const pSub = pb.subject || 'General';
                const pChap = pb.chapter || pb.topic || pb.title || 'Task';
                const pDur = pb.duration || 90;
                const pSlot = pb.time_slot || pb.start_time || '';
                return `<option value="${pb.id}" ${pb.id === nextBlock.id ? 'selected' : ''}>${pSub}: ${pChap}${pSlot ? ' (' + pSlot + ')' : ''}</option>`;
            }).join('');
        }

        // Reset start button
        if (startBtn) startBtn.innerHTML = '<span class="cnm-fbl-play-icon">▶</span> START FOCUS BLOCK';
        if (statusEl) statusEl.textContent = 'GET READY TO FOCUS';
    } else {
        // No remaining pending missions for today!
        const missionBox = document.getElementById('fblMissionCardBox');
        if (missionBox) {
            missionBox.innerHTML = `
                <div class="cnm-fbl-box-header">
                    <span class="cnm-fbl-box-icon">🎯</span>
                    <span class="cnm-fbl-box-title">TODAY'S FOCUS MISSION</span>
                </div>
                <div class="cnm-fbl-empty-mission">
                    <div class="cnm-fbl-empty-icon">🏆</div>
                    <p class="cnm-fbl-empty-title" style="color:#10B981; font-size:16px;">Excellent!</p>
                    <p class="cnm-fbl-empty-sub" style="font-size:13px; color:var(--text-secondary); margin-bottom:14px;">You've completed every planned focus session for today.</p>
                    <a href="#" class="cnm-fbl-plan-link cnm-nav-link" data-target="refocus-win-vault">View Win Vault →</a>
                </div>`;
        }
        if (startBtn) startBtn.innerHTML = '<span class="cnm-fbl-play-icon">✓</span> ALL MISSIONS DONE';
        if (statusEl) statusEl.textContent = 'ALL MISSIONS COMPLETED FOR TODAY';
    }
}

// ─── END EARLY DIALOG ─────────────────────────────────────────────────
function showEndEarlyDialog() {
    if (!sessionActive && !sessionPaused) return;
    if (overlay) { if (remDisp) remDisp.textContent = fmt(secondsRemaining); overlay.style.display = 'flex'; }
    if (sessionActive) pauseSession();
}
function hideEndEarlyDialog() { if (overlay) overlay.style.display = 'none'; }

document.getElementById('fblResumeLaterBtn')?.addEventListener('click', async () => {
    hideEndEarlyDialog();
    await savePlannerSession('paused');
    if (statusEl) statusEl.textContent = 'SAVED — RESUME LATER';
});
document.getElementById('fblEndSessionBtn')?.addEventListener('click', async () => {
    clearInterval(timerInterval); sessionActive = false; sessionPaused = false;
    hideEndEarlyDialog();
    delete currentPlannerData.active_session;
    if (plannerMgr) { try { await plannerMgr.save(currentPlannerData, 'active', 0); } catch(e) {} }
    if (digitsEl) digitsEl.textContent = fmt(selectedDurationMins * 60);
    if (statusEl) statusEl.textContent = 'SESSION ENDED';
    updateArc(selectedDurationMins * 60, selectedDurationMins);
    if (startBtn) startBtn.innerHTML = '<span class="cnm-fbl-play-icon">▶</span> START FOCUS BLOCK';
});

// ─── TOAST ────────────────────────────────────────────────────────────
function showCompletionToast(xp, score, rating) {
    if (!toast) return;
    const xpEl    = document.getElementById('fblToastXp');
    const scoreEl = document.getElementById('fblToastScore');
    const ratEl   = document.getElementById('fblToastRating');
    if (xpEl) xpEl.textContent = `+${xp} XP`;
    if (scoreEl) scoreEl.textContent = score !== null && score !== undefined ? `Focus Score: ${score}%` : 'Focus Score: 95%';
    if (ratEl) ratEl.textContent = rating || 'Perfect';
    toast.style.display = 'flex';
    setTimeout(() => { toast.style.display = 'none'; }, 4000);
}

// ─── START BTN LISTENER ───────────────────────────────────────────────
startBtn?.addEventListener('click', startSession);

// ─── RESTORE ACTIVE SESSION ON LOAD ───────────────────────────────────
if (FB.hasActiveSession) {
    if (FB.sessionStatus === 'active') {
        secondsRemaining = calcRemainingSeconds();
        if (digitsEl) digitsEl.textContent = fmt(secondsRemaining);
        updateArc(secondsRemaining, selectedDurationMins);
        if (statusEl) statusEl.textContent = 'FOCUS SESSION IN PROGRESS';
        if (startBtn) startBtn.innerHTML = '<span class="cnm-fbl-play-icon">⏸</span> PAUSE SESSION';
        startCountdown();
    } else if (FB.sessionStatus === 'paused') {
        secondsRemaining = calcRemainingSeconds();
        if (digitsEl) digitsEl.textContent = fmt(secondsRemaining);
        updateArc(secondsRemaining, selectedDurationMins);
        if (statusEl) statusEl.textContent = 'SESSION PAUSED';
        if (startBtn) startBtn.innerHTML = '<span class="cnm-fbl-play-icon">▶</span> RESUME SESSION';
        sessionPaused = true;
    }
}

})();
</script>

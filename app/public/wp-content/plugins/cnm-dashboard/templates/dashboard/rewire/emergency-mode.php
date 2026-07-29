<?php
/**
 * Component: REWIRE -> Emergency Recovery (Emergency Mode)
 * Accent Color: Orange (#f97316)
 */
include __DIR__ . '/_rewire-shared.php';

$studentId = (int) ($dto->studentId ?? get_current_user_id());
$analytics = cnm_app(\CNM\Dashboard\Services\ToolAnalyticsService::class);
$insights  = cnm_app(\CNM\Dashboard\Services\BehaviourInsightService::class);

$history       = $analytics->getCompletedHistory($studentId, 'emergency_mode', 10);
$weekStats     = $analytics->getThisWeekStats($studentId, 'emergency_mode');
$personalBests = $analytics->getPersonalBests($studentId, 'emergency_mode');
$aiInsight     = $insights->generateEmergencyInsight($history, $analytics->getCompletionRate($studentId, 'emergency_mode'));
$stability     = 85;

$mvdItems = [
    ['🌬️', 'Box breathing exercise (3 mins)', 'Slow down and reset mental focus.'],
    ['⏱️', 'Complete one 25-minute Focus block', 'Low friction study block.'],
    ['🏆', 'Log one daily commitment win in planner', 'Keeps study momentum alive.']
];
?>

<div class="cnm-desktop-layout" id="rewireEmergencyWrapper">
    <!-- Page Header -->
    <div class="cnm-desktop-header">
        <div class="cnm-header-left">
            <span class="cnm-eyebrow-tag" style="color: #f97316;">REWIRE • MOMENTUM PROTECTION</span>
            <h1 class="cnm-page-title">Emergency Recovery</h1>
            <p class="cnm-page-subtitle">Today doesn't need to be perfect. Execute your Minimum Viable Day (MVD) to protect your study streak.</p>
        </div>
        <div class="cnm-header-badge">
            Target Exam: <strong style="color:#f97316;"><?php echo esc_html($userTargetExam); ?></strong>
        </div>
    </div>

    <!-- 70% / 30% Responsive Desktop Grid -->
    <div class="cnm-desktop-grid">
        
        <!-- LEFT WORKSPACE (70%) -->
        <div class="cnm-main-workspace">
            <div class="cnm-workspace-card" style="border-top: 3px solid #f97316;">
                <div class="cnm-card-section-title" style="color:#f97316;">
                    <span>🚨</span> MINIMUM VIABLE DAY (MVD) CHECKLIST
                </div>

                <div style="display:flex; flex-direction:column; gap:12px; margin-bottom:20px;">
                    <?php foreach ($mvdItems as $idx => $item): ?>
                        <div style="display:flex; align-items:center; gap:12px; background:rgba(255,255,255,0.03); border:1px solid rgba(255,255,255,0.06); padding:14px; border-radius:10px;">
                            <input type="checkbox" id="mvd-check-<?php echo $idx; ?>" class="cnm-mvd-checkbox" checked style="width:18px; height:18px; accent-color:#f97316;">
                            <div>
                                <div style="font-size:14px; font-weight:700; color:#fff;"><?php echo $item[0]; ?> <?php echo esc_html($item[1]); ?></div>
                                <div style="font-size:12px; color:#94a3b8; margin-top:2px;"><?php echo esc_html($item[2]); ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div style="margin-top:24px;">
                    <button class="cnm-btn-primary-action" id="start-mvd-btn" style="background:#f97316; color:#ffffff;">
                        🚨 Lock In MVD Recovery Plan
                    </button>
                </div>
            </div>
        </div>

        <!-- RIGHT SIDEBAR (30%) -->
        <div class="cnm-sidebar-stack">
            <!-- Emergency Risk Indicator -->
            <div class="cnm-sidebar-card" style="border-left: 3px solid #f97316;">
                <div class="cnm-card-section-title" style="color:#f97316;">RISK LEVEL</div>
                <div style="font-size:20px; font-weight:800; color:#10b981; margin-top:4px;">Low Risk (85%)</div>
                <p style="font-size:12px; color:#94a3b8; margin-top:4px;">Standard routines active. Minimum Viable Day clears focus bottlenecks.</p>
            </div>

            <!-- AI Coach Advice -->
            <div class="cnm-sidebar-card" style="border-left: 3px solid #f97316; background: rgba(249,115,22,0.03);">
                <div class="cnm-card-section-title" style="color:#f97316;">MOMENTUM PROTECTION COACH</div>
                <p style="font-size:13px; line-height:1.5; color:#cbd5e1; margin:0;">
                    "<?php echo esc_html($aiInsight); ?>"
                </p>
            </div>
        </div>

        <!-- FULL-WIDTH BOTTOM HISTORY SECTION -->
        <div class="cnm-bottom-history-section">
            <div class="cnm-workspace-card">
                <div class="cnm-card-section-title">EMERGENCY RECOVERY HISTORY</div>
                <?php if (!empty($history)): ?>
                <table class="cnm-history-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Recovery Type</th>
                            <th>MVD Items Completed</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($history as $row):
                            $dateStr = date('M d, Y · H:i', strtotime($row->created_at));
                        ?>
                        <tr>
                            <td style="color:#94a3b8;"><?php echo esc_html($dateStr); ?></td>
                            <td><strong style="color:#f97316;">Minimum Viable Day</strong></td>
                            <td>3 / 3 Items</td>
                            <td><span style="color:#10b981; font-weight:700;">✔ Streak Protected</span></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <p style="color:#64748b; font-size:13px; margin:0;">No emergency recoveries logged yet.</p>
                <?php endif; ?>
            </div>
        </div>

    </div>
</div>

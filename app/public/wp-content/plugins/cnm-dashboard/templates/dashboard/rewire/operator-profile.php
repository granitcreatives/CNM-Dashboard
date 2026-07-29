<?php
/**
 * Component: REWIRE -> Study Style (Operator Profile)
 * Accent Color: Purple (#a855f7)
 */
include __DIR__ . '/_rewire-shared.php';

$studentId      = (int) ($dto->studentId ?? get_current_user_id());
$analytics      = cnm_app(\CNM\Dashboard\Services\ToolAnalyticsService::class);
$profileService = cnm_app(\CNM\Dashboard\Services\OperatorProfileService::class);
$insights       = cnm_app(\CNM\Dashboard\Services\BehaviourInsightService::class);

$profile        = $profileService->generateProfile($studentId);
$identity       = $profile['operator_identity'] ?? 'Disciplined Practitioner';
$strength       = $profile['primary_strength'] ?? 'High Focus Block Consistency';
$limitation     = $profile['primary_limitation'] ?? 'Occasional Mid-Day Distractions';
$summary        = $profile['behaviour_summary'] ?? 'Sustained daily execution building compound study momentum.';
$focus          = $profile['current_behaviour_focus'] ?? 'Eliminate Phone Distractions';
$lastUpdated    = $profile['profile_last_updated'] ?? date('Y-m-d H:i:s');
$revision       = $profile['profile_version'] ?? 1;

$personalBests  = $analytics->getPersonalBests($studentId, 'operator_profile');
$badges         = $analytics->getUnlockedBadges($studentId);
$aiInsight      = $insights->generateIdentityInsight([], $identity);
?>

<div class="cnm-desktop-layout" id="rewireOperatorProfileWrapper">
    <!-- Page Header -->
    <div class="cnm-desktop-header">
        <div class="cnm-header-left">
            <span class="cnm-eyebrow-tag" style="color: #a855f7;">REWIRE • BEHAVIOURAL IDENTITY</span>
            <h1 class="cnm-page-title">Study Style</h1>
            <p class="cnm-page-subtitle">Your objective behavioural archetype derived directly from your study execution patterns.</p>
        </div>
        <div class="cnm-header-badge">
            Target Exam: <strong style="color:#a855f7;"><?php echo esc_html($userTargetExam); ?></strong>
        </div>
    </div>

    <!-- 70% / 30% Responsive Desktop Grid -->
    <div class="cnm-desktop-grid">
        
        <!-- LEFT WORKSPACE (70%) -->
        <div class="cnm-main-workspace">
            <!-- Current Archetype Card -->
            <div class="cnm-workspace-card" style="border-top: 3px solid #a855f7;">
                <div class="cnm-card-section-title" style="color:#a855f7;">
                    <span>🧘</span> CURRENT STUDY IDENTITY ARCHETYPE
                </div>

                <div style="display:flex; gap:20px; align-items:center; background:rgba(168,85,247,0.06); border:1px solid rgba(168,85,247,0.2); padding:20px; border-radius:12px; margin-bottom:20px;">
                    <div style="font-size:40px;">🧘</div>
                    <div>
                        <h2 style="font-size:24px; font-weight:800; color:#fff; margin:0 0 4px 0;"><?php echo esc_html($identity); ?></h2>
                        <span style="font-size:12px; color:#94a3b8;">Revision <?php echo (int)$revision; ?> • Last Refreshed Today</span>
                    </div>
                </div>

                <div class="cnm-form-group">
                    <label class="cnm-form-label">Behavioural Summary & Patterns</label>
                    <p style="font-size:14px; line-height:1.6; color:#cbd5e1; margin:0; background:rgba(255,255,255,0.03); padding:16px; border-radius:10px;">
                        <?php echo esc_html($summary); ?>
                    </p>
                </div>

                <div style="background:rgba(168,85,247,0.06); border:1px solid rgba(168,85,247,0.2); border-radius:10px; padding:16px; margin-top:20px;">
                    <div style="font-size:11px; color:#a855f7; font-weight:700; text-transform:uppercase;">TODAY'S UPGRADE TARGET</div>
                    <div style="font-size:16px; font-weight:800; color:#fff; margin-top:4px;">⚡ <?php echo esc_html($focus); ?></div>
                </div>

                <div style="margin-top:24px;">
                    <button class="cnm-btn-primary-action" id="accept-upgrade-btn" style="background:#a855f7; color:#ffffff;">
                        ⚡ Start Today's Upgrade Block
                    </button>
                </div>
            </div>
        </div>

        <!-- RIGHT SIDEBAR (30%) -->
        <div class="cnm-sidebar-stack">
            <!-- Greatest Strength Card -->
            <div class="cnm-sidebar-card" style="border-left: 3px solid #10b981;">
                <div class="cnm-card-section-title" style="color:#10b981;">GREATEST STRENGTH</div>
                <p style="font-size:14px; font-weight:700; color:#fff; margin:0;">
                    🌟 <?php echo esc_html($strength); ?>
                </p>
            </div>

            <!-- Biggest Limiting Behaviour Card -->
            <div class="cnm-sidebar-card" style="border-left: 3px solid #f87171;">
                <div class="cnm-card-section-title" style="color:#f87171;">LIMITING BEHAVIOUR</div>
                <p style="font-size:14px; font-weight:700; color:#fff; margin:0;">
                    ⚠️ <?php echo esc_html($limitation); ?>
                </p>
            </div>

            <!-- AI Mentor Observation -->
            <div class="cnm-sidebar-card" style="border-left: 3px solid #a855f7; background: rgba(168,85,247,0.03);">
                <div class="cnm-card-section-title" style="color:#a855f7;">MENTOR OBSERVATION</div>
                <p style="font-size:13px; line-height:1.5; color:#cbd5e1; margin:0;">
                    "<?php echo esc_html($aiInsight); ?>"
                </p>
            </div>
        </div>

        <!-- FULL-WIDTH BOTTOM HISTORY SECTION -->
        <div class="cnm-bottom-history-section">
            <div class="cnm-workspace-card">
                <div class="cnm-card-section-title" style="color:#a855f7;">🏅 UNLOCKED ACHIEVEMENT BADGES</div>
                <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(140px, 1fr)); gap:14px; margin-top:12px;">
                    <?php foreach ($badges as $b): ?>
                        <div style="background:<?php echo $b['unlocked'] ? 'rgba(168,85,247,0.1)' : 'rgba(255,255,255,0.02)'; ?>; border:1px solid <?php echo $b['unlocked'] ? 'rgba(168,85,247,0.3)' : 'rgba(255,255,255,0.05)'; ?>; border-radius:12px; padding:14px; text-align:center; opacity:<?php echo $b['unlocked'] ? '1' : '0.4'; ?>;">
                            <div style="font-size:28px; margin-bottom:6px;"><?php echo $b['icon']; ?></div>
                            <div style="font-size:13px; font-weight:700; color:#fff;"><?php echo esc_html($b['title']); ?></div>
                            <div style="font-size:11px; color:#94a3b8; margin-top:2px;"><?php echo esc_html($b['description']); ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

    </div>
</div>

<?php
/**
 * Shared Component: 4-Tab Student Profile & Account Hub
 *
 * Rendered at `/dashboard/profile` and `/dashboard/account`.
 * Strictly uses inline vector SVGs (zero raw OS emojis), >= 44px touch targets,
 * defensive `cnm_get_student_account_view_data()` fallback, and strict output escaping.
 */
if (!defined('ABSPATH')) {
    exit;
}

$targetStudentId = (int) ($studentId ?? ($dto->studentId ?? get_current_user_id()));
$acc = function_exists('cnm_get_student_account_view_data')
    ? cnm_get_student_account_view_data($targetStudentId)
    : [];

$currentUser = $targetStudentId > 0 ? get_userdata($targetStudentId) : wp_get_current_user();
$isReadOnly  = (bool) ($acc['security']['is_read_only'] ?? (function_exists('cnm_is_lang_observer_mode') ? cnm_is_lang_observer_mode($targetStudentId) : false));
$rollNumber  = (string) ($acc['roll_number'] ?? sprintf('CNM-STD-%04d', $targetStudentId));
$displayName = (string) ($acc['display_name'] ?? ($currentUser ? $currentUser->display_name : 'Student'));
$initials    = (string) ($acc['initials'] ?? 'ST');
$nickname    = (string) ($acc['nickname'] ?? '');
$avatarTheme = in_array((string) ($acc['avatar_theme'] ?? 'gold'), ['gold', 'cyan', 'emerald', 'violet', 'rose'], true) ? (string) $acc['avatar_theme'] : 'gold';
$bioMotto    = (string) ($acc['bio_motto'] ?? '');
$cityState   = (string) ($acc['city_state'] ?? '');
$userEmail   = (string) ($acc['user_email'] ?? ($currentUser ? $currentUser->user_email : ''));
$mobile      = (string) ($acc['mobile'] ?? '');
$memberSince = (string) ($acc['member_since'] ?? '');
$firstLogin  = (string) ($acc['first_login_at'] ?? '');
$lastLogin   = (string) ($acc['last_login'] ?? '');

$admission   = is_array($acc['admission'] ?? null) ? $acc['admission'] : [];
$targetExam  = (string) ($admission['target_exam'] ?? 'JEE');
$targetYear  = (string) ($admission['target_year'] ?? (string) ((int) date('Y') + 1));
$academicCls = (string) ($admission['academic_class'] ?? '12');

$dream       = is_array($acc['dream_target'] ?? null) ? $acc['dream_target'] : [];
$dreamCol    = (string) ($dream['dream_college'] ?? '');
$targetAir   = (int) ($dream['target_air'] ?? 500);

$programs    = is_array($acc['programs'] ?? null) ? $acc['programs'] : [];
$orders      = is_array($acc['orders'] ?? null) ? $acc['orders'] : [];
$checklist   = is_array($acc['onboarding_checklist'] ?? null) ? $acc['onboarding_checklist'] : [];
$milestones  = is_array($checklist['steps'] ?? ($checklist['milestones'] ?? null)) ? ($checklist['steps'] ?? $checklist['milestones']) : [];

$connections = is_array($acc['connections'] ?? null) ? $acc['connections'] : [];
$mentorName  = (string) ($connections['mentor_name'] ?? '');
$sharesCount = (int) ($connections['mentor_shares_count'] ?? 0);
$linkedParents = is_array($connections['linked_parents'] ?? null) ? $connections['linked_parents'] : [];
$shareCode   = (string) ($connections['parent_share_code'] ?? '');

$activeSessions = max(1, (int) ($acc['security']['active_sessions_count'] ?? 1));
$disabledAttr = $isReadOnly ? 'disabled aria-disabled="true"' : '';
?>
<section class="cnm-acc-shell" id="cnmProfileAccountHub" data-read-only="<?php echo $isReadOnly ? '1' : '0'; ?>" data-avatar-theme="<?php echo esc_attr($avatarTheme); ?>">
    <!-- Top Mode Switcher: Profile & Account vs Settings & Preferences -->
    <div class="cnm-acc-top-switcher">
        <div>
            <div class="cnm-set-eyebrow">STUDENT ACCOUNT</div>
            <h1 class="cnm-set-title">Profile &amp; Account Hub</h1>
        </div>
        <div class="cnm-acc-mode-pills" role="navigation" aria-label="Account and Settings Switcher">
            <a href="<?php echo esc_url(site_url('/dashboard/profile')); ?>" class="cnm-acc-mode-pill is-active" aria-current="page">Profile &amp; Account</a>
            <a href="<?php echo esc_url(site_url('/dashboard/settings')); ?>" class="cnm-acc-mode-pill">Settings &amp; Preferences</a>
        </div>
    </div>

    <?php if ($isReadOnly): ?>
        <div class="cnm-set-readonly-banner" role="note">
            Observer preview mode — personal contact details and editing controls are protected.
        </div>
    <?php endif; ?>

    <!-- 4 Accessible In-Page Tabs -->
    <div class="cnm-acc-tabs" role="tablist" aria-label="Profile & Account Sections">
        <button type="button" class="cnm-acc-tab is-active" role="tab" aria-selected="true" tabindex="0" aria-controls="cnmAccPaneOverview" data-acc-tab="overview">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
            <span>Identity &amp; Activation</span>
        </button>
        <button type="button" class="cnm-acc-tab" role="tab" aria-selected="false" tabindex="-1" aria-controls="cnmAccPanePrograms" data-acc-tab="programs">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><line x1="7" y1="8" x2="17" y2="8"/><line x1="7" y1="12" x2="17" y2="12"/><line x1="7" y1="16" x2="13" y2="16"/></svg>
            <span>My 5R Programs &amp; Receipts</span>
        </button>
        <button type="button" class="cnm-acc-tab" role="tab" aria-selected="false" tabindex="-1" aria-controls="cnmAccPaneConnections" data-acc-tab="connections">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
            <span>Mentor &amp; Parent Link</span>
        </button>
        <button type="button" class="cnm-acc-tab" role="tab" aria-selected="false" tabindex="-1" aria-controls="cnmAccPaneSecurity" data-acc-tab="security">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
            <span>Security &amp; Sessions</span>
        </button>
    </div>

    <!-- ==================================================================== -->
    <!-- TAB 1: IDENTITY & ACTIVATION -->
    <!-- ==================================================================== -->
    <div class="cnm-acc-pane" id="cnmAccPaneOverview" role="tabpanel" data-acc-pane="overview">
        <!-- Digital Student ID Card -->
        <div class="cnm-acc-id-hero">
            <div class="cnm-acc-avatar" id="cnmAccAvatarPreview" data-accent="<?php echo esc_attr($avatarTheme); ?>" aria-hidden="true">
                <?php echo esc_html($initials); ?>
            </div>
            <div style="flex: 1 1 240px; min-width: 0;">
                <h2 id="cnmAccHeroName" style="margin: 0 0 4px; font-size: 20px; font-weight: 800;"><?php echo esc_html($displayName); ?></h2>
                <p style="margin: 0 0 10px; font-size: 13.5px; color: var(--cnm-refocus-text-secondary, #BBC7D8);">
                    <?php echo esc_html($targetExam . ' · ' . $targetYear . ' · Class ' . $academicCls); ?>
                </p>
                <div class="cnm-acc-swatches" role="group" aria-label="Avatar Accent Color">
                    <?php
                    $swatches = [
                        'gold'    => '#F2B84B',
                        'cyan'    => '#38BDF8',
                        'emerald' => '#4ADE80',
                        'violet'  => '#A78BFA',
                        'rose'    => '#FB7185',
                    ];
                    foreach ($swatches as $swKey => $swHex): ?>
                        <button type="button"
                                class="cnm-acc-swatch<?php echo $avatarTheme === $swKey ? ' is-active' : ''; ?>"
                                data-avatar-swatch="<?php echo esc_attr($swKey); ?>"
                                aria-label="<?php echo esc_attr('Accent ' . ucfirst($swKey)); ?>"
                                aria-pressed="<?php echo $avatarTheme === $swKey ? 'true' : 'false'; ?>"
                                <?php echo $disabledAttr; ?>>
                            <span style="background: <?php echo esc_attr($swHex); ?>;"></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>
            <button type="button" class="cnm-acc-roll-pill" id="cnmAccCopyRollBtn" data-copy-val="<?php echo esc_attr($rollNumber); ?>" title="Copy Roll ID">
                <span>Roll ID</span>
                <span data-no-i18n="1"><?php echo esc_html($rollNumber); ?></span>
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
            </button>
        </div>

        <!-- Editable Student Identity Card -->
        <div class="cnm-set-card">
            <div class="cnm-set-card-head">
                <div>
                    <h2 class="cnm-set-card-title">Student Identity &amp; Target Goal</h2>
                    <p class="cnm-set-card-desc">Exam stream, target year, and class are admission-verified and locked.</p>
                </div>
                <span class="cnm-set-lock-badge">Admission Verified</span>
            </div>

            <div class="cnm-set-form-grid">
                <div class="cnm-set-field">
                    <label for="cnmAccDisplayName">Display Name</label>
                    <input type="text" class="cnm-set-input" id="cnmAccDisplayName" value="<?php echo esc_attr($displayName); ?>" maxlength="80" <?php echo $disabledAttr; ?>>
                </div>
                <div class="cnm-set-field">
                    <label for="cnmAccNickname">Nickname</label>
                    <input type="text" class="cnm-set-input" id="cnmAccNickname" value="<?php echo esc_attr($nickname); ?>" maxlength="40" placeholder="Optional short name" <?php echo $disabledAttr; ?>>
                </div>
                <div class="cnm-set-field">
                    <label for="cnmAccMobile">Mobile / WhatsApp (10 digits)</label>
                    <input type="tel" class="cnm-set-input" id="cnmAccMobile" value="<?php echo esc_attr($mobile); ?>" maxlength="10" inputmode="numeric" <?php echo $disabledAttr; ?>>
                </div>
                <div class="cnm-set-field">
                    <label for="cnmAccCityState">City / State</label>
                    <input type="text" class="cnm-set-input" id="cnmAccCityState" value="<?php echo esc_attr($cityState); ?>" maxlength="80" placeholder="e.g. Jaipur, Rajasthan" <?php echo $disabledAttr; ?>>
                </div>
                <div class="cnm-set-field">
                    <label for="cnmAccDreamCollege">Dream Institute</label>
                    <input type="text" class="cnm-set-input" id="cnmAccDreamCollege" value="<?php echo esc_attr($dreamCol); ?>" maxlength="80" <?php echo $disabledAttr; ?>>
                </div>
                <div class="cnm-set-field">
                    <label for="cnmAccTargetAir">Target AIR</label>
                    <input type="number" class="cnm-set-input" id="cnmAccTargetAir" value="<?php echo (int) $targetAir; ?>" min="1" max="500000" <?php echo $disabledAttr; ?>>
                </div>
            </div>
            <div class="cnm-set-field" style="margin-top: 14px;">
                <label for="cnmAccBioMotto">Study Motto</label>
                <input type="text" class="cnm-set-input" id="cnmAccBioMotto" value="<?php echo esc_attr($bioMotto); ?>" maxlength="160" placeholder="A short line that keeps you steady on tough days" <?php echo $disabledAttr; ?>>
            </div>

            <?php if (!$isReadOnly): ?>
                <div style="margin-top: 16px;">
                    <button type="button" class="cnm-set-btn-primary" id="cnmAccSaveProfileBtn">Save Identity &amp; Goal</button>
                </div>
            <?php endif; ?>
            <div class="cnm-set-feedback-msg" id="cnmAccProfileFeedback" role="status" aria-live="polite" hidden></div>
        </div>

        <!-- 6-Milestone Onboarding & Activation Progress Card -->
        <div class="cnm-set-card" id="cnmAccountOnboardingCard">
            <div class="cnm-set-card-head">
                <div>
                    <h2 class="cnm-set-card-title">6-Milestone Onboarding &amp; Activation Progress</h2>
                    <p class="cnm-set-card-desc">Track your Day-1 setup and initial 5R workspace activation milestones.</p>
                </div>
                <strong style="color: var(--cnm-refocus-gold, #F2B84B); font-size: 14px;">
                    <?php echo (int) ($checklist['completed_count'] ?? 0); ?> / <?php echo max(6, (int) ($checklist['total_count'] ?? count($milestones) ?: 6)); ?> Complete
                </strong>
            </div>

            <div class="cnm-acc-milestone-list">
                <?php
                $defaultMilestones = [
                    ['label' => 'Profile & Exam Setup', 'completed' => !empty($acc['onboarding_completed'])],
                    ['label' => 'First Concept Lesson', 'completed' => false],
                    ['label' => 'First Practice Drill', 'completed' => false],
                    ['label' => 'Rank Snapshot Started', 'completed' => false],
                    ['label' => 'First Focus Block Logged', 'completed' => false],
                    ['label' => 'First Mock Test Attempt', 'completed' => false],
                ];
                $renderMilestones = !empty($milestones) ? $milestones : $defaultMilestones;
                foreach ($renderMilestones as $ms):
                    $msDone = !empty($ms['completed']) || !empty($ms['done']);
                    $msLabel = (string) ($ms['label'] ?? $ms['title'] ?? 'Milestone');
                ?>
                    <div class="cnm-acc-milestone-item<?php echo $msDone ? ' is-done' : ''; ?>">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="<?php echo $msDone ? '#4ADE80' : '#64748B'; ?>" stroke-width="2.4" aria-hidden="true">
                            <?php if ($msDone): ?>
                                <polyline points="20 6 9 17 4 12"/>
                            <?php else: ?>
                                <circle cx="12" cy="12" r="9"/>
                            <?php endif; ?>
                        </svg>
                        <span><?php echo esc_html($msLabel); ?></span>
                    </div>
                <?php endforeach; ?>
            </div>

            <div style="display: flex; gap: 12px; flex-wrap: wrap;">
                <a href="<?php echo esc_url(home_url('/onboarding?review=1')); ?>" class="cnm-set-btn-secondary">Edit Day-1 Rhythm &rarr;</a>
                <a href="<?php echo esc_url(site_url('/dashboard#today')); ?>" class="cnm-set-btn-primary">Open Today's Plan &rarr;</a>
            </div>
        </div>
    </div>

    <!-- ==================================================================== -->
    <!-- TAB 2: MY 5R PROGRAMS & RECEIPTS -->
    <!-- ==================================================================== -->
    <div class="cnm-acc-pane" id="cnmAccPanePrograms" role="tabpanel" data-acc-pane="programs" hidden>
        <?php
        $accTrial = function_exists('cnm_get_student_trial_status') ? cnm_get_student_trial_status($targetStudentId) : [];
        $accTrialState = (string) ($accTrial['state'] ?? '');
        if ($accTrialState !== '' && $accTrialState !== 'pro_full'): ?>
            <div class="cnm-set-card" style="display: flex; align-items: center; justify-content: space-between; gap: 14px; flex-wrap: wrap;">
                <div>
                    <strong style="display: block; font-size: 15px; margin-bottom: 4px;">
                        <?php echo $accTrialState === 'active'
                            ? esc_html('7-Day Free Trial Active · ' . (int) ($accTrial['days_remaining'] ?? 0) . ' days remaining')
                            : ($accTrialState === 'expired' ? 'Your 7-Day Free Trial Has Ended' : '7-Day Free Trial Available'); ?>
                    </strong>
                    <span class="cnm-set-card-desc">
                        <?php echo $accTrialState === 'expired'
                            ? 'Your logged study progress is safely preserved. Upgrade anytime to unlock all 5 programs.'
                            : 'Unlock full access to all 5 study programs or compare individual program plans.'; ?>
                    </span>
                </div>
                <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                    <?php if (!empty($accTrial['can_start_trial'])): ?>
                        <button type="button" class="cnm-set-btn-primary" data-cnm-start-trial="profile_programs">Start 7-Day Free Trial</button>
                    <?php endif; ?>
                    <a href="<?php echo esc_url(site_url('/dashboard/upgrade')); ?>" class="cnm-set-btn-secondary">Compare All Plans &rarr;</a>
                </div>
            </div>
        <?php endif; ?>
        <div class="cnm-acc-prog-grid">
            <?php
            $accOfferMap = [
                'reconnect' => 'reconnect_full',
                'reinforce' => 'reinforce_full',
                'refocus'   => 'refocus_full',
                'rewire'    => 'rewire_full',
                'rise'      => 'rise_full',
            ];
            foreach ($programs as $prog):
                $pCode = strtolower((string) ($prog['code'] ?? ''));
                $pOffer = $accOfferMap[$pCode] ?? 'full_cnm_pro';
                $pStatus = (string) ($prog['status'] ?? 'not_enrolled');
                $badgeCls = $pStatus === 'active' ? 'active' : ($pStatus === 'expired' ? 'expired' : 'none');
                $badgeLabel = $pStatus === 'active' ? 'Active' : ($pStatus === 'expired' ? 'Expired' : 'Not Enrolled');
            ?>
                <div class="cnm-acc-prog-card">
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px;">
                        <strong style="font-size: 15px;"><?php echo esc_html((string) ($prog['name'] ?? '')); ?></strong>
                        <span class="cnm-acc-status-badge cnm-acc-status-badge--<?php echo esc_attr($badgeCls); ?>"><?php echo esc_html($badgeLabel); ?></span>
                    </div>
                    <div style="font-size: 13px; color: var(--cnm-refocus-text-secondary, #BBC7D8);">
                        <?php echo esc_html((string) ($prog['subtitle'] ?? '')); ?>
                    </div>
                    <div style="font-size: 12px; color: var(--cnm-refocus-text-subtle, #9FB0C7);">
                        <?php if (!empty($prog['is_unlimited'])): ?>
                            Unlimited Access
                        <?php elseif (!empty($prog['expires_at'])): ?>
                            Valid until <?php echo esc_html((string) $prog['expires_at']); ?>
                            <?php if (isset($prog['days_remaining']) && $prog['days_remaining'] !== null): ?>
                                (<?php echo (int) $prog['days_remaining']; ?> days left)
                            <?php endif; ?>
                        <?php elseif (!empty($prog['source_label'])): ?>
                            <?php echo esc_html((string) $prog['source_label']); ?>
                        <?php else: ?>
                            Enrollment required
                        <?php endif; ?>
                    </div>
                    <?php if (!empty($prog['is_active']) && !empty($prog['url'])):
                        $progHref = (string) $prog['url'];
                        if (strpos($progHref, 'http://') !== 0 && strpos($progHref, 'https://') !== 0) {
                            $progHref = site_url($progHref);
                        }
                    ?>
                        <a href="<?php echo esc_url($progHref); ?>" class="cnm-set-btn-secondary" style="margin-top: auto;">Open Program &rarr;</a>
                    <?php else: ?>
                        <a href="<?php echo esc_url(home_url('/checkout?offer=' . rawurlencode($pOffer))); ?>" class="cnm-set-btn-primary" style="margin-top: auto;">Upgrade to Pro &rarr;</a>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="cnm-set-card">
            <div class="cnm-set-card-head">
                <div>
                    <h2 class="cnm-set-card-title">Order &amp; Receipt History</h2>
                    <p class="cnm-set-card-desc">Your enrollment records and payment receipts.</p>
                </div>
            </div>
            <?php if (empty($orders)): ?>
                <p class="cnm-set-card-desc">No purchase receipts on file for this account.</p>
            <?php else: ?>
                <div class="cnm-acc-table-wrap">
                    <table class="cnm-acc-table">
                        <thead>
                            <tr>
                                <th>Order Number</th>
                                <th>Program</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th>Date</th>
                                <th>Receipt</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($orders as $ord): ?>
                                <tr>
                                    <td><strong><?php echo esc_html((string) ($ord['order_number'] ?? '')); ?></strong></td>
                                    <td><?php echo esc_html((string) ($ord['program_summary'] ?? 'CNM Program')); ?></td>
                                    <td><?php echo esc_html((string) ($ord['amount_formatted'] ?? '')); ?></td>
                                    <td><?php echo esc_html((string) ($ord['status'] ?? '')); ?></td>
                                    <td><?php echo esc_html((string) ($ord['created_at'] ?? '')); ?></td>
                                    <td>
                                        <?php if (!empty($ord['receipt_url'])): ?>
                                            <a href="<?php echo esc_url((string) $ord['receipt_url']); ?>" style="color: var(--cnm-refocus-gold, #F2B84B); font-weight: 600;">View Receipt</a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- ==================================================================== -->
    <!-- TAB 3: MENTOR & PARENT LINK -->
    <!-- ==================================================================== -->
    <div class="cnm-acc-pane" id="cnmAccPaneConnections" role="tabpanel" data-acc-pane="connections" hidden>
        <div class="cnm-set-card">
            <div class="cnm-set-card-head">
                <div>
                    <h2 class="cnm-set-card-title">Assigned Mentor</h2>
                    <p class="cnm-set-card-desc">Your mentor sees only study snapshots you explicitly choose to share.</p>
                </div>
            </div>
            <div class="cnm-set-admission-grid">
                <div class="cnm-set-admission-item">
                    <span class="cnm-set-admission-label">Mentor</span>
                    <span class="cnm-set-admission-val"><?php echo esc_html($mentorName !== '' ? $mentorName : 'Not assigned yet'); ?></span>
                </div>
                <div class="cnm-set-admission-item">
                    <span class="cnm-set-admission-label">Active Shared Snapshots</span>
                    <span class="cnm-set-admission-val"><?php echo (int) $sharesCount; ?></span>
                </div>
            </div>
        </div>

        <div class="cnm-set-card">
            <div class="cnm-set-card-head">
                <div>
                    <h2 class="cnm-set-card-title">Parent Observer Link</h2>
                    <p class="cnm-set-card-desc">Share this code with your parent to link read-only academic progress summaries.</p>
                </div>
                <span class="cnm-set-lock-badge">REWIRE &amp; private reflections never shared</span>
            </div>

            <?php if (!empty($linkedParents)):
                $parentNames = [];
                foreach ($linkedParents as $lp) {
                    if (is_array($lp)) {
                        $parentNames[] = (string) ($lp['display_name'] ?? 'Parent Observer');
                    } else {
                        $parentNames[] = (string) $lp;
                    }
                }
            ?>
                <p class="cnm-set-card-desc" style="margin-bottom: 10px;">
                    Linked Parents: <strong><?php echo esc_html(implode(', ', $parentNames)); ?></strong>
                </p>
            <?php else: ?>
                <p class="cnm-set-card-desc" style="margin-bottom: 10px;">No parent observer linked yet.</p>
            <?php endif; ?>

            <?php if (!$isReadOnly): ?>
                <div class="cnm-acc-share-box">
                    <span class="cnm-acc-share-code" id="cnmAccShareCodeText" data-share-code="<?php echo esc_attr($shareCode); ?>"<?php echo $shareCode !== '' ? ' data-no-i18n="1"' : ''; ?>><?php echo esc_html($shareCode !== '' ? $shareCode : 'Not generated yet'); ?></span>
                    <button type="button" class="cnm-set-btn-secondary" id="cnmAccCopyShareCodeBtn">Copy Code</button>
                    <button type="button" class="cnm-set-btn-primary" id="cnmAccRegenShareCodeBtn">Generate New Code</button>
                </div>
                <div class="cnm-set-feedback-msg" id="cnmAccShareFeedback" role="status" aria-live="polite" hidden></div>
            <?php endif; ?>
        </div>
    </div>

    <!-- ==================================================================== -->
    <!-- TAB 4: SECURITY & SESSIONS -->
    <!-- ==================================================================== -->
    <div class="cnm-acc-pane" id="cnmAccPaneSecurity" role="tabpanel" data-acc-pane="security" hidden>
        <div class="cnm-set-card">
            <div class="cnm-set-card-head">
                <div>
                    <h2 class="cnm-set-card-title">Account Activity &amp; Devices</h2>
                    <p class="cnm-set-card-desc">Review your sign-in timeline and active browser sessions.</p>
                </div>
            </div>
            <div class="cnm-set-admission-grid">
                <div class="cnm-set-admission-item">
                    <span class="cnm-set-admission-label">Login Email</span>
                    <span class="cnm-set-admission-val"<?php echo $userEmail !== '' ? ' data-no-i18n="1"' : ''; ?>><?php echo esc_html($userEmail !== '' ? $userEmail : 'Protected'); ?></span>
                </div>
                <div class="cnm-set-admission-item">
                    <span class="cnm-set-admission-label">Member Since</span>
                    <span class="cnm-set-admission-val"><?php echo esc_html($memberSince !== '' ? $memberSince : 'Active'); ?></span>
                </div>
                <div class="cnm-set-admission-item">
                    <span class="cnm-set-admission-label">First Login</span>
                    <span class="cnm-set-admission-val"><?php echo esc_html($firstLogin !== '' ? $firstLogin : 'Recorded'); ?></span>
                </div>
                <div class="cnm-set-admission-item">
                    <span class="cnm-set-admission-label">Last Login</span>
                    <span class="cnm-set-admission-val"><?php echo esc_html($lastLogin !== '' ? $lastLogin : 'Current Session'); ?></span>
                </div>
            </div>

            <div style="display: flex; gap: 12px; flex-wrap: wrap; align-items: center; margin-top: 14px;">
                <span class="cnm-set-card-desc">Active Signed-In Devices: <strong id="cnmAccSessionCount"><?php echo (int) $activeSessions; ?></strong></span>
                <?php if (!$isReadOnly): ?>
                    <button type="button" class="cnm-set-btn-secondary" id="cnmAccRevokeSessionsBtn">Sign Out Other Devices</button>
                <?php endif; ?>
                <a href="<?php echo esc_url(site_url('/dashboard/settings')); ?>" class="cnm-set-btn-secondary">Workspace Preferences</a>
                <a href="<?php echo esc_url(wp_logout_url(home_url('/login'))); ?>" class="cnm-set-btn-danger">Sign Out</a>
            </div>
            <div class="cnm-set-feedback-msg" id="cnmAccSecFeedback" role="status" aria-live="polite" hidden></div>
        </div>

        <div class="cnm-set-card">
            <div class="cnm-set-card-head">
                <div>
                    <h2 class="cnm-set-card-title">Change Password</h2>
                    <p class="cnm-set-card-desc">Use at least 8 characters to keep your account protected.</p>
                </div>
            </div>
            <div class="cnm-set-form-grid">
                <div class="cnm-set-field">
                    <label for="cnmAccCurPass">Current Password</label>
                    <input type="password" class="cnm-set-input" id="cnmAccCurPass" autocomplete="current-password" <?php echo $disabledAttr; ?>>
                </div>
                <div class="cnm-set-field">
                    <label for="cnmAccNewPass">New Password</label>
                    <input type="password" class="cnm-set-input" id="cnmAccNewPass" autocomplete="new-password" minlength="8" <?php echo $disabledAttr; ?>>
                </div>
                <div class="cnm-set-field">
                    <label for="cnmAccConfirmPass">Confirm New Password</label>
                    <input type="password" class="cnm-set-input" id="cnmAccConfirmPass" autocomplete="new-password" minlength="8" <?php echo $disabledAttr; ?>>
                </div>
            </div>
            <?php if (!$isReadOnly): ?>
                <div style="margin-top: 14px;">
                    <button type="button" class="cnm-set-btn-primary" id="cnmAccChangePassBtn">Update Password</button>
                </div>
            <?php endif; ?>
            <div class="cnm-set-feedback-msg" id="cnmAccPassFeedback" role="status" aria-live="polite" hidden></div>
        </div>
    </div>
</section>

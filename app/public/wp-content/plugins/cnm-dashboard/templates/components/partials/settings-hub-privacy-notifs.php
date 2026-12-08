<?php
/**
 * Settings Hub Partial — Notifications & Privacy/Security Tabs
 */
if (!defined('ABSPATH')) {
    exit;
}
?>
            <!-- ============================================================ -->
            <!-- TAB 5: NOTIFICATIONS & NUDGES -->
            <!-- ============================================================ -->
            <div class="cnm-set-pane" id="cnmSetPaneNotifications" role="tabpanel" data-set-pane="notifications" hidden>
                <div class="cnm-set-card">
                    <div class="cnm-set-card-head">
                        <div>
                            <h2 class="cnm-set-card-title">In-App Study Nudges</h2>
                            <p class="cnm-set-card-desc">Choose which helpful reminders appear inside your workspace.</p>
                        </div>
                    </div>

                    <div class="cnm-set-row">
                        <div class="cnm-set-row-copy">
                            <span class="cnm-set-row-label">Weekly Review Nudge</span>
                            <span class="cnm-set-row-sub">Show the Weekly Review reminder link on Today's Plan.</span>
                        </div>
                        <label class="cnm-set-switch">
                            <input type="checkbox" data-pref-toggle="notifications.inapp_weekly_review" <?php checked($inappWeeklyReview); ?> <?php echo $disabledAttr; ?>>
                            <span class="cnm-set-switch-track" aria-hidden="true"></span>
                        </label>
                    </div>

                    <div class="cnm-set-row">
                        <div class="cnm-set-row-copy">
                            <span class="cnm-set-row-label">Due Recall Badge</span>
                            <span class="cnm-set-row-sub">Highlight chapters due for Spaced Recall revision.</span>
                        </div>
                        <label class="cnm-set-switch">
                            <input type="checkbox" data-pref-toggle="notifications.inapp_due_recall" <?php checked($inappDueRecall); ?> <?php echo $disabledAttr; ?>>
                            <span class="cnm-set-switch-track" aria-hidden="true"></span>
                        </label>
                    </div>

                    <div class="cnm-set-row">
                        <div class="cnm-set-row-copy">
                            <span class="cnm-set-row-label">Live Class Banner</span>
                            <span class="cnm-set-row-sub">Show upcoming Live Session alerts when a class is starting soon.</span>
                        </div>
                        <label class="cnm-set-switch">
                            <input type="checkbox" data-pref-toggle="notifications.inapp_live_banner" <?php checked($inappLiveBanner); ?> <?php echo $disabledAttr; ?>>
                            <span class="cnm-set-switch-track" aria-hidden="true"></span>
                        </label>
                    </div>
                </div>

                <div class="cnm-set-card">
                    <div class="cnm-set-card-head">
                        <div>
                            <h2 class="cnm-set-card-title">Email Cadence</h2>
                            <p class="cnm-set-card-desc">Control optional email digests and alerts sent to your registered email.</p>
                        </div>
                    </div>

                    <div class="cnm-set-row">
                        <div class="cnm-set-row-copy">
                            <span class="cnm-set-row-label">Weekly Progress Digests</span>
                            <span class="cnm-set-row-sub">Weekly summary of completed lessons, tests, and revision consistency.</span>
                        </div>
                        <label class="cnm-set-switch">
                            <input type="checkbox" id="settings_email_digests" data-pref-toggle="notifications.email_digests" <?php checked($emailDigests); ?> <?php echo $disabledAttr; ?>>
                            <span class="cnm-set-switch-track" aria-hidden="true"></span>
                        </label>
                    </div>

                    <div class="cnm-set-row">
                        <div class="cnm-set-row-copy">
                            <span class="cnm-set-row-label">Live Class Reminders</span>
                            <span class="cnm-set-row-sub">Email notifications before scheduled live sessions and workshops.</span>
                        </div>
                        <label class="cnm-set-switch">
                            <input type="checkbox" id="settings_mission_pings" data-pref-toggle="notifications.email_live_reminders" <?php checked($emailLiveReminders); ?> <?php echo $disabledAttr; ?>>
                            <span class="cnm-set-switch-track" aria-hidden="true"></span>
                        </label>
                    </div>

                    <div class="cnm-set-row">
                        <div class="cnm-set-row-copy">
                            <span class="cnm-set-row-label">Faculty Doubt Replies</span>
                            <span class="cnm-set-row-sub">Notify by email when faculty answers your Concept or Execution Doubts.</span>
                        </div>
                        <label class="cnm-set-switch">
                            <input type="checkbox" id="settings_radar_alerts" data-pref-toggle="notifications.email_doubt_replies" <?php checked($emailDoubtReplies); ?> <?php echo $disabledAttr; ?>>
                            <span class="cnm-set-switch-track" aria-hidden="true"></span>
                        </label>
                    </div>

                    <div class="cnm-set-row">
                        <div class="cnm-set-row-copy">
                            <span class="cnm-set-row-label">Parent / Sponsor Progress Alerts</span>
                            <span class="cnm-set-row-sub">Allow high-level academic summary updates for linked guardians.</span>
                        </div>
                        <label class="cnm-set-switch">
                            <input type="checkbox" id="settings_sponsor_alerts" data-pref-toggle="notifications.sponsor_alerts" <?php checked($sponsorAlerts); ?> <?php echo $disabledAttr; ?>>
                            <span class="cnm-set-switch-track" aria-hidden="true"></span>
                        </label>
                    </div>
                </div>
            </div>

            <!-- ============================================================ -->
            <!-- TAB 6: PRIVACY & SECURITY -->
            <!-- ============================================================ -->
            <div class="cnm-set-pane" id="cnmSetPanePrivacy" role="tabpanel" data-set-pane="privacy" hidden>
                <div class="cnm-set-card">
                    <div class="cnm-set-card-head">
                        <div>
                            <h2 class="cnm-set-card-title">Rank Arena &amp; Leaderboard Privacy</h2>
                            <p class="cnm-set-card-desc">Control how you appear in weekly JEE/NEET cohort leagues. Your real surname, email, and mock scores are never shown publicly.</p>
                        </div>
                    </div>
                    <div class="cnm-set-row">
                        <div class="cnm-set-row-copy">
                            <span class="cnm-set-row-label">Leaderboard Visibility</span>
                            <span class="cnm-set-row-sub">Active Callsign: <strong><?php echo esc_html($arenaCallsign); ?></strong>. Solo mode hides you from leaderboards while keeping all XP and Rank Momentum active.</span>
                        </div>
                        <div class="cnm-set-seg" role="group" aria-label="Leaderboard Visibility">
                            <button type="button" class="cnm-set-seg-btn<?php echo $leaderboardMode === 'callsign' ? ' is-active' : ''; ?>" data-pref-group="privacy" data-pref-key="leaderboard_mode" data-pref-val="callsign" aria-pressed="<?php echo $leaderboardMode === 'callsign' ? 'true' : 'false'; ?>" <?php echo $disabledAttr; ?>>Show Callsign</button>
                            <button type="button" class="cnm-set-seg-btn<?php echo $leaderboardMode === 'anonymous' ? ' is-active' : ''; ?>" data-pref-group="privacy" data-pref-key="leaderboard_mode" data-pref-val="anonymous" aria-pressed="<?php echo $leaderboardMode === 'anonymous' ? 'true' : 'false'; ?>" <?php echo $disabledAttr; ?>>Anonymous</button>
                            <button type="button" class="cnm-set-seg-btn<?php echo $leaderboardMode === 'hidden' ? ' is-active' : ''; ?>" data-pref-group="privacy" data-pref-key="leaderboard_mode" data-pref-val="hidden" aria-pressed="<?php echo $leaderboardMode === 'hidden' ? 'true' : 'false'; ?>" <?php echo $disabledAttr; ?>>Hide Me (Solo)</button>
                        </div>
                    </div>
                    <div class="cnm-set-row">
                        <div class="cnm-set-row-copy">
                            <span class="cnm-set-row-label">Exam-Month Calm Mode Reminder</span>
                            <span class="cnm-set-row-sub">Suggest switching to calm Simple Mode within 21 days of your target exam.</span>
                        </div>
                        <label class="cnm-set-switch">
                            <input type="checkbox" id="cnmSetExamMonthCalm" data-pref-toggle="privacy.exam_month_auto_calm" <?php checked($examMonthAutoCalm); ?> <?php echo $disabledAttr; ?>>
                            <span class="cnm-set-switch-track" aria-hidden="true"></span>
                        </label>
                    </div>
                </div>

                <div class="cnm-set-card">
                    <div class="cnm-set-card-head">
                        <div>
                            <h2 class="cnm-set-card-title">Mentor Shared Snapshots</h2>
                            <p class="cnm-set-card-desc">Only snapshots you explicitly share are visible to mentors. Revoke access anytime.</p>
                        </div>
                    </div>
                    <div id="cnmSetMentorSharesList">
                        <?php if (empty($mentorShares)): ?>
                            <p class="cnm-set-card-desc">No active mentor-shared snapshots right now.</p>
                        <?php else: ?>
                            <?php foreach ($mentorShares as $sh): ?>
                                <?php $shId = (string) ($sh['id'] ?? $sh['share_id'] ?? ''); ?>
                                <div class="cnm-set-share-row" data-share-id="<?php echo esc_attr($shId); ?>">
                                    <div>
                                        <strong class="cnm-u-block cnm-fs-md"><?php echo esc_html((string) ($sh['title'] ?? 'Shared Study Snapshot')); ?></strong>
                                        <small><?php echo esc_html((string) ($sh['shared_at'] ?? 'Active share')); ?></small>
                                    </div>
                                    <?php if (!$isReadOnly && $shId !== ''): ?>
                                        <button type="button" class="cnm-set-btn-danger" data-revoke-share="<?php echo esc_attr($shId); ?>">Revoke</button>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <?php
                $visData = class_exists(\CNM\Dashboard\Services\Parent\ParentOnboardingAndConsentService::class)
                    ? (new \CNM\Dashboard\Services\Parent\ParentOnboardingAndConsentService())->getStudentVisibilityOverview($targetStudentId)
                    : ['share_code' => '', 'linked_parents' => [], 'pending_requests' => [], 'assigned_mentor' => null];
                $visShareCode = (string) ($visData['share_code'] ?? '');
                $visParents   = is_array($visData['linked_parents'] ?? null) ? $visData['linked_parents'] : [];
                $visPending   = is_array($visData['pending_requests'] ?? null) ? $visData['pending_requests'] : [];
                $visMentor    = is_array($visData['assigned_mentor'] ?? null) ? $visData['assigned_mentor'] : null;
                ?>
                <div class="cnm-set-card" id="who-can-see-my-data"
                     data-nonce="<?php echo esc_attr(wp_create_nonce('wp_rest')); ?>"
                     data-gen-url="<?php echo esc_attr(rest_url('cnm-dashboard/v1/student/parent-links/generate-code')); ?>"
                     data-base-url="<?php echo esc_attr(rest_url('cnm-dashboard/v1/student/parent-links')); ?>">
                    <div class="cnm-set-card-head">
                        <div>
                            <h2 class="cnm-set-card-title">Who Can See My Data</h2>
                            <p class="cnm-set-card-desc">Review and control every parent and mentor linked to your account. Your private REWIRE reflections, daily notes, and doubts remain strictly private.</p>
                        </div>
                        <span class="cnm-set-lock-badge">REWIRE Private</span>
                    </div>

                    <?php if (!$isReadOnly): ?>
                        <div class="cnm-u-mb-3">
                            <p class="cnm-set-card-desc">
                                Single-use Parent Share Code:
                                <strong id="cnmWhoSeeShareCode" data-no-i18n="1"><?php echo esc_html($visShareCode !== '' ? $visShareCode : 'Not generated'); ?></strong>
                            </p>
                            <button type="button" class="cnm-set-btn-secondary" id="cnmWhoSeeGenCodeBtn">Generate Single-Use Share Code</button>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($visPending)): ?>
                        <div class="cnm-u-mb-3" id="cnmWhoSeePendingList">
                            <strong class="cnm-u-block cnm-u-mb-2">Pending Parent Link Approvals</strong>
                            <?php foreach ($visPending as $pr): ?>
                                <div class="cnm-set-share-row" data-request-id="<?php echo (int) $pr['id']; ?>">
                                    <div>
                                        <strong data-no-i18n="1"><?php echo esc_html((string) ($pr['parent_name'] ?: ('Parent #' . (int) $pr['parent_id']))); ?></strong>
                                        <small><?php echo esc_html((string) ($pr['relationship_type'] ?? 'Parent')); ?> · <?php echo esc_html((string) ($pr['status'] ?? 'pending')); ?></small>
                                    </div>
                                    <?php if (!$isReadOnly && ($pr['status'] ?? '') === 'pending_student_approval'): ?>
                                        <div class="cnm-u-flex cnm-u-gap-2">
                                            <button type="button" class="cnm-set-btn-primary" data-approve-link-id="<?php echo (int) $pr['id']; ?>">Approve</button>
                                            <button type="button" class="cnm-set-btn-danger" data-reject-link-id="<?php echo (int) $pr['id']; ?>">Decline</button>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <div class="cnm-u-mb-3" id="cnmWhoSeeActiveParents">
                        <strong class="cnm-u-block cnm-u-mb-2">Active Linked Parents (Read-Only Academic Overview)</strong>
                        <?php if (empty($visParents)): ?>
                            <p class="cnm-set-card-desc">No parent accounts currently have access.</p>
                        <?php else: ?>
                            <?php foreach ($visParents as $lp): ?>
                                <div class="cnm-set-share-row" data-parent-id="<?php echo (int) $lp['parent_id']; ?>">
                                    <div>
                                        <strong data-no-i18n="1"><?php echo esc_html((string) ($lp['display_name'] ?? 'Parent Observer')); ?></strong>
                                        <small>Linked <?php echo esc_html((string) ($lp['linked_at'] ?? '')); ?></small>
                                    </div>
                                    <?php if (!$isReadOnly): ?>
                                        <button type="button" class="cnm-set-btn-danger" data-revoke-parent-id="<?php echo (int) $lp['parent_id']; ?>">Revoke Access</button>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <p class="cnm-set-card-desc cnm-leading-normal">
                        <?php if ($visMentor): ?>
                            Assigned Mentor: <strong data-no-i18n="1"><?php echo esc_html((string) $visMentor['display_name']); ?></strong> (sees only weekly reviews you explicitly share).
                        <?php else: ?>
                            No assigned mentor yet. Mentors only see weekly reviews you explicitly share.
                        <?php endif; ?>
                    </p>
                    <div class="cnm-set-feedback-msg" id="cnmWhoSeeFeedback" role="status" aria-live="polite" hidden></div>
                </div>
                <?php if (function_exists('cnm_enqueue_print_script')) {
                    cnm_enqueue_print_script('js/student-parent-privacy.js', 'cnm-student-parent-privacy', [], true);
                } ?>

                <div class="cnm-set-card">
                    <div class="cnm-set-card-head">
                        <div>
                            <h2 class="cnm-set-card-title">Change Password</h2>
                            <p class="cnm-set-card-desc">Use at least 8 characters to keep your study account secure.</p>
                        </div>
                    </div>
                    <div class="cnm-set-form-grid">
                        <div class="cnm-set-field">
                            <label for="cnmSetCurPass">Current Password</label>
                            <input type="password" class="cnm-set-input" id="cnmSetCurPass" autocomplete="current-password" <?php echo $disabledAttr; ?>>
                        </div>
                        <div class="cnm-set-field">
                            <label for="cnmSetNewPass">New Password</label>
                            <input type="password" class="cnm-set-input" id="cnmSetNewPass" autocomplete="new-password" minlength="8" <?php echo $disabledAttr; ?>>
                        </div>
                        <div class="cnm-set-field">
                            <label for="cnmSetConfirmPass">Confirm New Password</label>
                            <input type="password" class="cnm-set-input" id="cnmSetConfirmPass" autocomplete="new-password" minlength="8" <?php echo $disabledAttr; ?>>
                        </div>
                    </div>
                    <?php if (!$isReadOnly): ?>
                        <div class="cnm-mt-3">
                            <button type="button" class="cnm-set-btn-primary" id="cnmSetChangePassBtn">Update Password</button>
                        </div>
                    <?php endif; ?>
                    <div class="cnm-set-feedback-msg" id="cnmSetPassFeedback" role="status" aria-live="polite" hidden></div>
                </div>

                <div class="cnm-set-card">
                    <div class="cnm-set-card-head">
                        <div>
                            <h2 class="cnm-set-card-title">Sessions &amp; Preference Reset</h2>
                            <p class="cnm-set-card-desc">Active signed-in devices: <strong id="cnmSetSessionCount"><?php echo (int) $activeSessionsCount; ?></strong></p>
                        </div>
                    </div>
                    <?php if (!$isReadOnly): ?>
                        <div class="cnm-u-flex cnm-u-gap-3 cnm-u-flex-wrap">
                            <button type="button" class="cnm-set-btn-secondary" id="cnmSetRevokeSessionsBtn">Sign Out All Other Devices</button>
                            <button type="button" class="cnm-set-btn-danger" id="cnmSetResetPrefsBtn">Reset Preferences to Defaults</button>
                        </div>
                    <?php endif; ?>
                    <div class="cnm-set-feedback-msg" id="cnmSetSecurityFeedback" role="status" aria-live="polite" hidden></div>
                </div>
            </div>

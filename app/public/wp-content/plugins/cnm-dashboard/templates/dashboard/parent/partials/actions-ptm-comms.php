<?php
/**
 * Parent Portal Partial: Mentor Callback, PTM Booking, Notification Prefs & Logs
 */
if (!defined('ABSPATH')) {
    exit;
}

$notifPrefs = is_array($parentPayload['notification_prefs'] ?? null) ? $parentPayload['notification_prefs'] : [];
$notifData  = is_array($parentPayload['notification_logs'] ?? null) ? $parentPayload['notification_logs'] : ['logs' => [], 'digests' => []];
$logs       = is_array($notifData['logs'] ?? null) ? $notifData['logs'] : [];
$digests    = is_array($notifData['digests'] ?? null) ? $notifData['digests'] : [];
$bookings   = is_array($ptm_bookings ?? null) ? $ptm_bookings : [];
?>
<div class="cnm-content-page is-hidden" id="page-actions" hidden>
    <div class="cnm-parent-two-col">
        <!-- 1. Urgent Request Mentor Callback -->
        <section class="cnm-parent-section-card" aria-label="<?php echo cnm_esc_t('Request Mentor Callback', $activeLang); ?>">
            <h2 class="cnm-parent-section-title"><?php echo cnm_esc_t('Request Mentor Callback', $activeLang); ?></h2>
            <p class="cnm-parent-section-sub"><?php echo cnm_esc_t('Creates an urgent staff follow-up task for your child’s mentoring team.', $activeLang); ?></p>
            <form id="cnmParentCallbackForm">
                <div class="cnm-parent-form-field">
                    <label for="cnmCallbackReason" class="cnm-parent-form-label"><?php echo cnm_esc_t('Reason for Callback', $activeLang); ?></label>
                    <input type="text" id="cnmCallbackReason" class="cnm-parent-input" required maxlength="180" placeholder="e.g., Discuss mock score drop or study schedule">
                </div>
                <div class="cnm-parent-form-field">
                    <label for="cnmCallbackSlot" class="cnm-parent-form-label"><?php echo cnm_esc_t('Preferred Window', $activeLang); ?></label>
                    <select id="cnmCallbackSlot" class="cnm-parent-input">
                        <option value="Urgent (Next 4 hours)"><?php echo cnm_esc_t('Urgent (Next 4 hours)', $activeLang); ?></option>
                        <option value="Morning (9:00 - 12:00 IST)"><?php echo cnm_esc_t('Morning (9:00 - 12:00 IST)', $activeLang); ?></option>
                        <option value="Evening (17:00 - 20:00 IST)"><?php echo cnm_esc_t('Evening (17:00 - 20:00 IST)', $activeLang); ?></option>
                    </select>
                </div>
                <div class="cnm-parent-form-field">
                    <label for="cnmCallbackNotes" class="cnm-parent-form-label"><?php echo cnm_esc_t('Notes (Optional)', $activeLang); ?></label>
                    <textarea id="cnmCallbackNotes" rows="2" class="cnm-parent-input" maxlength="500" placeholder="Share any context for the mentor..."></textarea>
                </div>
                <button type="submit" id="cnmBtnRequestCallback" class="cnm-parent-action-btn is-gold">
                    <?php echo cnm_esc_t('Request Mentor Callback', $activeLang); ?>
                </button>
            </form>
        </section>

        <!-- 2. PTM / Mentor Meeting Booking -->
        <section class="cnm-parent-section-card" aria-label="<?php echo cnm_esc_t('Book PTM or Mentor Meeting', $activeLang); ?>">
            <h2 class="cnm-parent-section-title"><?php echo cnm_esc_t('Book PTM / Mentor Meeting', $activeLang); ?></h2>
            <p class="cnm-parent-section-sub"><?php echo cnm_esc_t('Schedule a structured 1-on-1 Parent-Mentor review session.', $activeLang); ?></p>
            <form id="cnmParentPtmForm">
                <div class="cnm-parent-form-grid">
                    <div class="cnm-parent-form-field">
                        <label for="cnmPtmDate" class="cnm-parent-form-label"><?php echo cnm_esc_t('Preferred Date', $activeLang); ?></label>
                        <input type="date" id="cnmPtmDate" class="cnm-parent-input" required min="<?php echo esc_attr(gmdate('Y-m-d')); ?>" value="<?php echo esc_attr(gmdate('Y-m-d', strtotime('+2 days'))); ?>">
                    </div>
                    <div class="cnm-parent-form-field">
                        <label for="cnmPtmSlot" class="cnm-parent-form-label"><?php echo cnm_esc_t('Time Slot', $activeLang); ?></label>
                        <select id="cnmPtmSlot" class="cnm-parent-input">
                            <option value="11:00 - 11:30 IST">11:00 - 11:30 IST</option>
                            <option value="16:30 - 17:00 IST">16:30 - 17:00 IST</option>
                            <option value="18:30 - 19:00 IST">18:30 - 19:00 IST</option>
                        </select>
                    </div>
                </div>
                <div class="cnm-parent-form-field">
                    <label for="cnmPtmTopic" class="cnm-parent-form-label"><?php echo cnm_esc_t('Meeting Agenda', $activeLang); ?></label>
                    <input type="text" id="cnmPtmTopic" class="cnm-parent-input" required maxlength="180" value="Monthly Academic & Strategy Review">
                </div>
                <button type="submit" id="cnmBtnBookPtm" class="cnm-parent-action-btn is-gold">
                    <?php echo cnm_esc_t('Book PTM Slot', $activeLang); ?>
                </button>
            </form>
        </section>
    </div>

    <section class="cnm-parent-section-card" aria-label="<?php echo cnm_esc_t('Recent Callback and PTM Requests', $activeLang); ?>">
        <h2 class="cnm-parent-section-title"><?php echo cnm_esc_t('Recent Callback & PTM Requests', $activeLang); ?></h2>
        <?php if (empty($bookings)): ?>
            <p class="cnm-parent-muted"><?php echo cnm_esc_t('No mentor callbacks or PTM slots requested yet.', $activeLang); ?></p>
        <?php else: ?>
            <div class="cnm-parent-table-wrap">
                <table class="cnm-parent-table">
                    <thead>
                        <tr>
                            <th><?php echo cnm_esc_t('Type', $activeLang); ?></th>
                            <th><?php echo cnm_esc_t('Date / Slot', $activeLang); ?></th>
                            <th><?php echo cnm_esc_t('Topic', $activeLang); ?></th>
                            <th><?php echo cnm_esc_t('Status', $activeLang); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($bookings as $bk): ?>
                            <tr>
                                <td><span class="cnm-parent-scope-badge"><?php echo esc_html(strtoupper((string) ($bk['booking_type'] ?? 'ptm'))); ?></span></td>
                                <td><?php echo esc_html((string) ($bk['preferred_date'] ?? '') . ' · ' . ($bk['slot_label'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($bk['topic'] ?? '')); ?></td>
                                <td><span class="cnm-parent-badge-success"><?php echo esc_html(ucfirst((string) ($bk['status'] ?? 'requested'))); ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>

<div class="cnm-content-page is-hidden" id="page-alerts" hidden>
    <div class="cnm-parent-two-col">
        <!-- 1. Notification Opt-in Preferences -->
        <section class="cnm-parent-section-card" aria-label="<?php echo cnm_esc_t('Parent Alert Preferences', $activeLang); ?>">
            <h2 class="cnm-parent-section-title"><?php echo cnm_esc_t('Digest & Alert Preferences', $activeLang); ?></h2>
            <p class="cnm-parent-section-sub"><?php echo cnm_esc_t('Control weekly digest emails, WhatsApp summaries, test score alerts, and 3+ day inactivity alerts.', $activeLang); ?></p>
            <form id="cnmParentNotifPrefsForm">
                <div class="cnm-parent-toggle-row">
                    <label for="cnmPrefDigestEmail" class="cnm-parent-form-label"><?php echo cnm_esc_t('Weekly Digest via Email', $activeLang); ?></label>
                    <input type="checkbox" id="cnmPrefDigestEmail" class="cnm-parent-checkbox" <?php checked(!empty($notifPrefs['weekly_digest_email'])); ?>>
                </div>
                <div class="cnm-parent-toggle-row">
                    <label for="cnmPrefDigestWa" class="cnm-parent-form-label"><?php echo cnm_esc_t('Weekly Digest via WhatsApp (Staged/Configured)', $activeLang); ?></label>
                    <input type="checkbox" id="cnmPrefDigestWa" class="cnm-parent-checkbox" <?php checked(!empty($notifPrefs['weekly_digest_whatsapp'])); ?>>
                </div>
                <div class="cnm-parent-toggle-row">
                    <label for="cnmPrefTestAlerts" class="cnm-parent-form-label"><?php echo cnm_esc_t('New Test Score Alerts', $activeLang); ?></label>
                    <input type="checkbox" id="cnmPrefTestAlerts" class="cnm-parent-checkbox" <?php checked(!empty($notifPrefs['test_result_alerts'])); ?>>
                </div>
                <div class="cnm-parent-toggle-row">
                    <label for="cnmPrefInactAlerts" class="cnm-parent-form-label"><?php echo cnm_esc_t('3+ Day Study Inactivity Alerts', $activeLang); ?></label>
                    <input type="checkbox" id="cnmPrefInactAlerts" class="cnm-parent-checkbox" <?php checked(!empty($notifPrefs['inactivity_alerts'])); ?>>
                </div>
                <div class="cnm-parent-toolbar-group cnm-u-mt-4">
                    <button type="submit" id="cnmBtnSaveNotifPrefs" class="cnm-parent-action-btn is-gold"><?php echo cnm_esc_t('Save Preferences', $activeLang); ?></button>
                    <button type="button" id="cnmBtnSendDigestNow" class="cnm-parent-action-btn"><?php echo cnm_esc_t('Generate Weekly Digest Now', $activeLang); ?></button>
                </div>
            </form>
        </section>

        <!-- 2. Weekly Digests Snapshot History -->
        <section class="cnm-parent-section-card" aria-label="<?php echo cnm_esc_t('Weekly Digest Archive', $activeLang); ?>">
            <h2 class="cnm-parent-section-title"><?php echo cnm_esc_t('Weekly Digest Archive', $activeLang); ?></h2>
            <p class="cnm-parent-section-sub"><?php echo cnm_esc_t('Persisted weekly snapshots stored in wp_cnm_parent_digests.', $activeLang); ?></p>
            <?php if (empty($digests)): ?>
                <p class="cnm-parent-muted"><?php echo cnm_esc_t('No weekly digests generated yet. Click "Generate Weekly Digest Now" or wait for the weekly cron.', $activeLang); ?></p>
            <?php else: ?>
                <?php foreach ($digests as $dg): ?>
                    <div class="cnm-parent-mobile-card cnm-u-mb-2">
                        <div class="cnm-parent-mobile-card-row">
                            <strong><?php echo esc_html((string) ($dg['week_start_date'] ?? '')); ?></strong>
                            <span class="cnm-parent-badge-success"><?php echo esc_html((string) ($dg['delivered_channel'] ?? 'in_app')); ?></span>
                        </div>
                        <span class="cnm-parent-kpi-sub">
                            <?php echo esc_html((string) ($dg['summary']['verdict_label'] ?? 'Summary')); ?> · <?php echo (int) ($dg['summary']['weekly_focus_minutes'] ?? 0); ?> min focus
                        </span>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
    </div>

    <!-- 3. Notification Delivery Log Viewer -->
    <section class="cnm-parent-section-card" id="cnmParentNotifLogCard" aria-label="<?php echo cnm_esc_t('Notification Delivery Log', $activeLang); ?>">
        <h2 class="cnm-parent-section-title"><?php echo cnm_esc_t('Notification Delivery Log', $activeLang); ?></h2>
        <?php if (empty($logs)): ?>
            <p class="cnm-parent-muted"><?php echo cnm_esc_t('No alerts or digests dispatched to your parent account yet.', $activeLang); ?></p>
        <?php else: ?>
            <div class="cnm-parent-table-wrap">
                <table class="cnm-parent-table">
                    <thead>
                        <tr>
                            <th><?php echo cnm_esc_t('Channel', $activeLang); ?></th>
                            <th><?php echo cnm_esc_t('Event', $activeLang); ?></th>
                            <th><?php echo cnm_esc_t('Status', $activeLang); ?></th>
                            <th><?php echo cnm_esc_t('Timestamp', $activeLang); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($logs as $lg): ?>
                            <tr>
                                <td><span class="cnm-parent-scope-badge"><?php echo esc_html(strtoupper((string) ($lg['channel'] ?? 'in_app'))); ?></span></td>
                                <td><?php echo esc_html((string) ($lg['event_type'] ?? 'general')); ?></td>
                                <td><span class="cnm-parent-badge-success"><?php echo esc_html((string) ($lg['status'] ?? 'sent')); ?></span></td>
                                <td><?php echo esc_html((string) ($lg['created_at'] ?? '')); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>

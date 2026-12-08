<?php
/**
 * Admin Overview Partial: Provision Student Drawer & Governance / Bulk Action Modals
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<!-- SLIDE-OVER SHEET 2: + Provision New Student (#cnm-os-provision-drawer) -->
<div id="cnm-os-provision-drawer-backdrop" class="cnm-os-drawer-backdrop" hidden>
    <aside
        id="cnm-os-provision-drawer"
        class="cnm-os-drawer"
        role="dialog"
        aria-modal="true"
        aria-labelledby="cnm-prov-heading"
        tabindex="-1"
        hidden
    >
        <div class="cnm-os-drawer-head">
            <div class="cnm-student-identity">
                <h2 id="cnm-prov-heading" class="cnm-os-drawer-title">Enroll New Scholar</h2>
                <p class="cnm-os-drawer-sub">Provision a verified scholar identity with multi-engine 5R entitlements, target stream, and duration terms.</p>
            </div>
            <div class="cnm-os-drawer-head-actions">
                <button type="button" id="cnm-prov-close-btn" class="cnm-adm-icon-btn" aria-label="Close Provision Student Drawer" onclick="window.cnmCloseProvisionDrawer()">&#10005;</button>
            </div>
        </div>

        <form
            method="POST"
            action="<?php echo esc_url(home_url('/admin/create-student')); ?>"
            class="cnm-os-drawer-form"
            id="cnm-provision-form"
            onsubmit="return validateProvisionForm(this);"
            novalidate
        >
            <?php wp_nonce_field('cnm_admin_create_student_action', 'cnm_admin_create_student_nonce'); ?>
            <input type="hidden" name="access_level" id="prov-legacy-access-level" value="reconnect">

            <div class="cnm-os-drawer-body">
                <div class="cnm-prov-field">
                    <label for="prov-name" class="cnm-prov-label">Full Name</label>
                    <input type="text" id="prov-name" name="name" class="cnm-adm-ov-input" placeholder="e.g. Aarav Kulkarni" required>
                    <div class="cnm-inline-error" id="error-prov-name" role="alert" hidden></div>
                </div>

                <div class="cnm-prov-row-2col">
                    <div class="cnm-prov-field">
                        <label for="prov-email" class="cnm-prov-label">Email Address</label>
                        <input type="email" id="prov-email" name="email" class="cnm-adm-ov-input" placeholder="student@domain.com" required>
                        <div class="cnm-inline-error" id="error-prov-email" role="alert" hidden></div>
                    </div>
                    <div class="cnm-prov-field">
                        <label for="prov-phone" class="cnm-prov-label">Mobile Number (Optional)</label>
                        <input type="tel" id="prov-phone" name="phone" class="cnm-adm-ov-input" placeholder="+91 9876543210">
                    </div>
                </div>

                <div class="cnm-prov-field">
                    <label for="prov-pwd" class="cnm-prov-label">Generated Password</label>
                    <div class="cnm-prov-pwd-group">
                        <input type="password" name="password" id="prov-pwd" class="cnm-adm-ov-input" value="<?php echo esc_attr(wp_generate_password(12, false)); ?>" autocomplete="new-password" required>
                        <button type="button" class="cnm-adm-icon-btn" aria-label="Show or hide generated password" onclick="togglePasswordVisibility('prov-pwd', this)">
                            <svg class="eye-icon-open" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                            <svg class="eye-icon-closed" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" hidden><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path><line x1="1" y1="1" x2="23" y2="23"></line></svg>
                            <span>Show</span>
                        </button>
                        <button type="button" id="btn-copy-prov-pwd" class="cnm-adm-icon-btn" onclick="copyProvisionPassword(this)">Copy</button>
                        <button type="button" id="btn-regen-prov-pwd" class="cnm-adm-icon-btn" onclick="regenerateProvisionPassword(this)">Regenerate</button>
                    </div>
                    <div class="cnm-inline-error" id="error-prov-pwd" role="alert" hidden></div>
                </div>

                <div class="cnm-prov-row-2col">
                    <div class="cnm-prov-field">
                        <label for="prov-exam" class="cnm-prov-label">Target Exam</label>
                        <select id="prov-exam" name="target_exam" class="cnm-adm-ov-select">
                            <option value="">Unset</option>
                            <option value="NEET UG">NEET UG</option>
                            <option value="JEE Main &amp; Advanced">JEE Main &amp; Advanced</option>
                        </select>
                    </div>
                    <div class="cnm-prov-field">
                        <label for="prov-class" class="cnm-prov-label">Class / Cohort</label>
                        <select id="prov-class" name="class_level" class="cnm-adm-ov-select">
                            <option value="">Unset</option>
                            <option value="11">Class 11</option>
                            <option value="12">Class 12</option>
                            <option value="Dropper">Dropper</option>
                        </select>
                    </div>
                </div>

                <div class="cnm-prov-field">
                    <span class="cnm-prov-label" id="prov-programs-label">Program Entitlements</span>
                    <div class="cnm-prov-presets">
                        <button type="button" class="cnm-adm-btn cnm-adm-btn-outline-gold" onclick="applyProvisionPreset('full')">Full CNM (All 5)</button>
                        <button type="button" class="cnm-adm-btn cnm-adm-btn-ghost" onclick="applyProvisionPreset('core')">Academic Core (RC + RF)</button>
                    </div>
                    <div class="cnm-prov-prog-grid" role="group" aria-labelledby="prov-programs-label">
                        <?php foreach ($canonicalPrograms as $pKey => $pLabel): ?>
                            <label class="cnm-access-check-pill">
                                <span class="cnm-access-check-left">
                                    <input type="checkbox" name="access_programs[]" value="<?php echo esc_attr($pKey); ?>" onchange="syncProvisionLegacyLevel(this.form)" <?php checked($pKey === 'reconnect'); ?>>
                                    <span><?php echo esc_html($pLabel); ?></span>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <div class="cnm-inline-error" id="error-prov-programs" role="alert" hidden></div>
                </div>

                <div class="cnm-prov-field">
                    <label for="prov-duration-type" class="cnm-prov-label">Duration Term</label>
                    <select name="duration_type" id="prov-duration-type" class="cnm-adm-ov-select" onchange="toggleProvExpiry(this.value);" required>
                        <option value="">-- Select Duration Term --</option>
                        <option value="unlimited">Lifetime / Unlimited Access</option>
                        <option value="finite">Finite Expiry Date</option>
                    </select>
                    <div class="cnm-inline-error" id="error-prov-duration" role="alert" hidden></div>
                </div>

                <div class="cnm-prov-field" id="prov-expiry-container" hidden>
                    <label for="prov-expires-at" class="cnm-prov-label">Expiration Date</label>
                    <input type="date" name="expires_at" id="prov-expires-at" class="cnm-adm-ov-input">
                    <div class="cnm-inline-error" id="error-prov-expiry" role="alert" hidden></div>
                </div>
            </div>

            <div class="cnm-os-drawer-foot">
                <button type="button" class="cnm-adm-btn cnm-adm-btn-ghost" onclick="window.cnmCloseProvisionDrawer()">Cancel</button>
                <button type="submit" id="cnm-prov-submit-btn" class="cnm-adm-btn cnm-adm-btn-primary">Create &amp; Enroll Scholar</button>
            </div>
        </form>
    </aside>
</div>

<!-- Accessible Destructive Action Confirmation Modal (z-index: 10050) -->
<div id="cnm-admin-ov-confirm-modal" class="cnm-adm-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="cnm-ov-modal-title" aria-describedby="cnm-ov-modal-desc" hidden>
    <div class="cnm-adm-modal-dialog">
        <h3 id="cnm-ov-modal-title" class="cnm-adm-modal-title">Confirm Access / Account Change</h3>
        <div id="cnm-ov-modal-desc" class="cnm-adm-modal-body"></div>
        <div class="cnm-adm-modal-actions">
            <button type="button" id="cnm-ov-modal-cancel" class="cnm-adm-btn cnm-adm-btn-ghost" onclick="closeAdminConfirmModal()">Cancel</button>
            <button type="button" id="cnm-ov-modal-confirm" class="cnm-adm-btn cnm-adm-btn-primary" onclick="confirmPendingPermSubmit()">Confirm &amp; Update</button>
        </div>
    </div>
</div>

<!-- Bulk Enrol Modal -->
<div id="cnm-bulk-enrol-modal" class="cnm-adm-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="cnm-bulk-enrol-title" hidden>
    <div class="cnm-adm-modal-dialog">
        <h3 id="cnm-bulk-enrol-title" class="cnm-adm-modal-title">Bulk Enrol Selected Scholars</h3>
        <div class="cnm-adm-modal-body">
            <div class="cnm-prov-prog-grid">
                <?php foreach ($canonicalPrograms as $pKey => $pLabel): ?>
                    <label class="cnm-access-check-pill">
                        <span class="cnm-access-check-left">
                            <input type="checkbox" class="cnm-bulk-prog-cb" value="<?php echo esc_attr($pKey); ?>">
                            <span><?php echo esc_html($pLabel); ?></span>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>
            <div class="cnm-grant-terms-bar">
                <label for="cnm-bulk-duration-type">Duration Term</label>
                <select id="cnm-bulk-duration-type" class="cnm-adm-ov-select" onchange="window.cnmToggleBulkExpiry(this.value)">
                    <option value="unlimited">Lifetime / Unlimited</option>
                    <option value="finite">Finite Expiry Date</option>
                </select>
                <div id="cnm-bulk-expiry-wrap" hidden>
                    <label for="cnm-bulk-expires-at">Expiration Date</label>
                    <input type="date" id="cnm-bulk-expires-at" class="cnm-adm-ov-input">
                </div>
            </div>
        </div>
        <div class="cnm-adm-modal-actions">
            <button type="button" class="cnm-adm-btn cnm-adm-btn-ghost" onclick="window.cnmCloseBulkEnrolModal()">Cancel</button>
            <button type="button" id="cnm-bulk-enrol-submit" class="cnm-adm-btn cnm-adm-btn-primary" onclick="window.cnmSubmitBulkEnrol()">Apply Bulk Enrolment</button>
        </div>
    </div>
</div>

<!-- Bulk Staged Message Modal -->
<div id="cnm-bulk-message-modal" class="cnm-adm-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="cnm-bulk-msg-title" hidden>
    <div class="cnm-adm-modal-dialog">
        <h3 id="cnm-bulk-msg-title" class="cnm-adm-modal-title">Queue Staged Outreach Message</h3>
        <div class="cnm-adm-modal-body">
            <p class="cnm-adm-ov-panel-sub">Queues staged entries into <code>wp_cnm_notification_logs</code> (no live external send).</p>
            <div class="cnm-prov-field">
                <label for="cnm-bulk-msg-channel" class="cnm-prov-label">Channel</label>
                <select id="cnm-bulk-msg-channel" class="cnm-adm-ov-select">
                    <option value="whatsapp">WhatsApp (Staged Queue)</option>
                    <option value="email">Email (Staged Queue)</option>
                    <option value="in_app">In-App (Staged Queue)</option>
                </select>
            </div>
            <div class="cnm-prov-field">
                <label for="cnm-bulk-msg-subject" class="cnm-prov-label">Subject / Title</label>
                <input type="text" id="cnm-bulk-msg-subject" class="cnm-adm-ov-input" placeholder="e.g. Weekly Check-In Reminder">
            </div>
            <div class="cnm-prov-field">
                <label for="cnm-bulk-msg-body" class="cnm-prov-label">Message Body</label>
                <textarea id="cnm-bulk-msg-body" class="cnm-adm-ov-textarea" rows="3" placeholder="Message content to stage for selected scholars..."></textarea>
            </div>
        </div>
        <div class="cnm-adm-modal-actions">
            <button type="button" class="cnm-adm-btn cnm-adm-btn-ghost" onclick="window.cnmCloseBulkMessageModal()">Cancel</button>
            <button type="button" id="cnm-bulk-msg-submit" class="cnm-adm-btn cnm-adm-btn-primary" onclick="window.cnmSubmitBulkMessage()">Stage Messages</button>
        </div>
    </div>
</div>

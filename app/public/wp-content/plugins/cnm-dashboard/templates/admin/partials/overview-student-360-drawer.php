<?php
/**
 * Admin Overview Partial: Upgraded Student 360° Inspector Drawer (#cnm-os-student-drawer)
 * Includes: 5R Engine Access, 360° Lab Telemetry, Timeline/Notes/Tags/Orders Dossier, Security & Status.
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<!-- SLIDE-OVER SHEET 1: Student 360° Inspector (#cnm-os-student-drawer) -->
<div id="cnm-os-student-drawer-backdrop" class="cnm-os-drawer-backdrop" hidden>
    <aside
        id="cnm-os-student-drawer"
        class="cnm-os-drawer"
        role="dialog"
        aria-modal="true"
        aria-labelledby="cnm-360-student-name"
        tabindex="-1"
        hidden
    >
        <!-- Sticky Drawer Header -->
        <div class="cnm-os-drawer-head">
            <div class="cnm-os-drawer-identity">
                <span id="cnm-360-avatar" class="cnm-os-avatar" data-tone="0" aria-hidden="true">ST</span>
                <div class="cnm-student-identity">
                    <div class="cnm-student-name-row">
                        <h2 id="cnm-360-student-name" class="cnm-os-drawer-title">Scholar 360&deg; Dossier</h2>
                        <span id="cnm-360-student-id" class="cnm-student-id-pill cnm-adm-tabular">#0</span>
                    </div>
                    <div id="cnm-360-badges" class="cnm-student-name-row cnm-u-x49e486"></div>
                    <div id="cnm-360-meta" class="cnm-os-drawer-sub"></div>
                </div>
            </div>
            <div class="cnm-os-drawer-head-actions">
                <form method="POST" action="<?php echo esc_url(home_url('/admin/switch')); ?>" class="cnm-inline-form">
                    <?php wp_nonce_field('cnm_admin_switch_action', 'cnm_admin_switch_nonce'); ?>
                    <input type="hidden" name="student_id" id="cnm-360-switch-student-id" value="">
                    <button type="submit" id="cnm-360-switch-btn" class="cnm-adm-btn cnm-adm-btn-outline-gold">Enter Scholar Lab &#8599;</button>
                </form>
                <button
                    type="button"
                    id="cnm-360-close-btn"
                    class="cnm-adm-icon-btn"
                    aria-label="Close Scholar 360 Dossier"
                    onclick="window.cnmCloseStudent360()"
                >&#10005;</button>
            </div>
        </div>

        <!-- 4 Sub-Tabs Bar (>= 44px buttons) -->
        <div class="cnm-os-drawer-tabs cnm-os-drawer-tabs-4" role="tablist" aria-label="Scholar 360 dossier sections">
            <button type="button" role="tab" id="cnm-360-tab-btn-entitlements" aria-controls="cnm-360-pane-entitlements" aria-selected="true" class="cnm-os-drawer-tab is-active" onclick="window.cnmSwitch360Tab('entitlements')">5R Access</button>
            <button type="button" role="tab" id="cnm-360-tab-btn-pulse" aria-controls="cnm-360-pane-pulse" aria-selected="false" class="cnm-os-drawer-tab" onclick="window.cnmSwitch360Tab('pulse')">Lab Pulse</button>
            <button type="button" role="tab" id="cnm-360-tab-btn-dossier" aria-controls="cnm-360-pane-dossier" aria-selected="false" class="cnm-os-drawer-tab" onclick="window.cnmSwitch360Tab('dossier')">CRM &amp; Orders</button>
            <button type="button" role="tab" id="cnm-360-tab-btn-security" aria-controls="cnm-360-pane-security" aria-selected="false" class="cnm-os-drawer-tab" onclick="window.cnmSwitch360Tab('security')">Security</button>
        </div>

        <!-- Single Authoritative POST /admin/permissions Form across Tab A + Tab D -->
        <form
            id="cnm-360-perm-form"
            class="cnm-os-drawer-form"
            method="POST"
            action="<?php echo esc_url(home_url('/admin/permissions')); ?>"
            data-student-name=""
            data-student-id=""
            onsubmit="return handleStudentPermSubmit(event, this);"
        >
            <?php wp_nonce_field('cnm_admin_permissions_action', 'cnm_admin_permissions_nonce'); ?>
            <input type="hidden" name="student_id" id="cnm-360-form-student-id" value="">
            <input type="hidden" name="return_query" value="<?php echo esc_attr($return_query); ?>">

            <div class="cnm-os-drawer-body">

                <!-- SUB-TAB A: 5R Entitlements & Terms -->
                <div id="cnm-360-pane-entitlements" role="tabpanel" aria-labelledby="cnm-360-tab-btn-entitlements">
                    <span class="cnm-360-section-label">Canonical 5R Program Matrix</span>
                    <div class="cnm-5r-matrix-list" role="group" aria-label="5R program entitlements">
                        <?php foreach ($canonicalPrograms as $pKey => $pLabel): ?>
                            <label class="cnm-access-check-pill">
                                <span class="cnm-access-check-left">
                                    <input
                                        type="checkbox"
                                        name="access_<?php echo esc_attr($pKey); ?>"
                                        id="cnm-360-chk-<?php echo esc_attr($pKey); ?>"
                                        value="1"
                                        data-initial-active="0"
                                        data-prod-key="<?php echo esc_attr($pKey); ?>"
                                        data-prod-label="<?php echo esc_attr($pLabel); ?>"
                                        onchange="syncFullCnmMatrix(this.form, this)"
                                    >
                                    <span>
                                        <strong><?php echo esc_html($pLabel); ?></strong>
                                        <span class="cnm-student-meta-line cnm-u-block cnm-u-xaf5bb0"><?php echo esc_html($programDescriptions[$pKey] ?? ''); ?></span>
                                    </span>
                                </span>
                                <span id="cnm-360-term-<?php echo esc_attr($pKey); ?>" class="cnm-ent-pill is-none cnm-adm-tabular">Not granted</span>
                            </label>
                        <?php endforeach; ?>

                        <label class="cnm-access-check-pill is-full">
                            <span class="cnm-access-check-left">
                                <input
                                    type="checkbox"
                                    name="access_full_cnm"
                                    id="cnm-360-chk-full_cnm"
                                    value="1"
                                    data-initial-active="0"
                                    data-prod-key="full_cnm"
                                    data-prod-label="FULL CNM (All 5)"
                                    onchange="syncFullCnmMatrix(this.form, this)"
                                >
                                <span>
                                    <strong>FULL CNM (All 5 Programs)</strong>
                                    <span class="cnm-student-meta-line cnm-u-block cnm-u-xaf5bb0">Two-way sync across all 5 canonical programs</span>
                                </span>
                            </span>
                            <span id="cnm-360-term-full_cnm" class="cnm-ent-pill is-none cnm-adm-tabular">Bundle</span>
                        </label>
                    </div>

                    <div class="cnm-grant-terms-bar cnm-u-xb26aec">
                        <label for="cnm-360-duration-type">Grant Terms (for newly enabled programs):</label>
                        <select id="cnm-360-duration-type" name="default_duration_type" class="cnm-adm-ov-select duration-type-select" onchange="toggleStudentExpiry(this)">
                            <option value="" selected>Preserve existing terms / choose for new access</option>
                            <option value="unlimited">Lifetime / Unlimited Access</option>
                            <option value="finite">Finite Expiry Date</option>
                        </select>
                        <div class="student-expiry-container" hidden>
                            <label for="cnm-360-expires-at">Expiration Date:</label>
                            <input type="date" id="cnm-360-expires-at" name="default_expires_at" class="cnm-adm-ov-input">
                        </div>
                    </div>
                    <div class="cnm-inline-error student-term-error cnm-u-x54d32d" role="alert" hidden></div>
                </div>

                <!-- SUB-TAB B: 360° Cognitive & Lab Telemetry -->
                <div id="cnm-360-pane-pulse" role="tabpanel" aria-labelledby="cnm-360-tab-btn-pulse" hidden>
                    <span class="cnm-360-section-label">Enrollment &amp; Engine Posture</span>
                    <div class="cnm-360-pulse-grid">
                        <div class="cnm-360-stat-card">
                            <span class="cnm-adm-ov-kpi-eyebrow">Enrolled</span>
                            <div id="cnm-360-pulse-registered" class="cnm-360-stat-val cnm-adm-tabular">&mdash;</div>
                        </div>
                        <div class="cnm-360-stat-card">
                            <span class="cnm-adm-ov-kpi-eyebrow">Active 5R Engines</span>
                            <div id="cnm-360-pulse-ent-count" class="cnm-360-stat-val cnm-adm-tabular">0 / 5 Active</div>
                        </div>
                    </div>

                    <span class="cnm-360-section-label cnm-u-xb26aec cnm-u-block">360&deg; Cognitive &amp; Lab Telemetry (6-Pod Matrix)</span>
                    <div class="cnm-360-pulse-grid" id="cnm-360-telemetry-grid">
                        <div class="cnm-360-stat-card cnm-360-telemetry-pod">
                            <span class="cnm-adm-ov-kpi-eyebrow">Deep-Work Focus &middot; REFOCUS</span>
                            <div id="cnm-360-pulse-focus" class="cnm-360-stat-val cnm-adm-tabular">0 Blocks &middot; 0m</div>
                        </div>
                        <div class="cnm-360-stat-card cnm-360-telemetry-pod">
                            <span class="cnm-adm-ov-kpi-eyebrow">Consistency &amp; XP &middot; REWIRE</span>
                            <div id="cnm-360-pulse-streak" class="cnm-360-stat-val cnm-adm-tabular">0d Streak &middot; 0 XP</div>
                        </div>
                        <div class="cnm-360-stat-card cnm-360-telemetry-pod">
                            <span class="cnm-adm-ov-kpi-eyebrow">Concept Coverage &middot; RECONNECT</span>
                            <div id="cnm-360-pulse-concepts" class="cnm-360-stat-val cnm-adm-tabular">0/0 Done &middot; 0m</div>
                        </div>
                        <div class="cnm-360-stat-card cnm-360-telemetry-pod">
                            <span class="cnm-adm-ov-kpi-eyebrow">Practice Drills &middot; REINFORCE</span>
                            <div id="cnm-360-pulse-checkpoints" class="cnm-360-stat-val cnm-adm-tabular">0 Runs</div>
                        </div>
                        <div class="cnm-360-stat-card cnm-360-telemetry-pod">
                            <span class="cnm-adm-ov-kpi-eyebrow">Verified Scores &middot; RISE</span>
                            <div id="cnm-360-pulse-scores" class="cnm-360-stat-val cnm-adm-tabular">0 Verified Tests</div>
                        </div>
                        <div class="cnm-360-stat-card cnm-360-telemetry-pod">
                            <span class="cnm-adm-ov-kpi-eyebrow">Triage &amp; Intake</span>
                            <div id="cnm-360-pulse-triage" class="cnm-360-stat-val cnm-adm-tabular">0 Open &middot; 0/0 Paid</div>
                        </div>
                    </div>

                    <div class="cnm-360-pulse-actions">
                        <button type="button" id="cnm-360-followup-btn" class="cnm-adm-btn cnm-adm-btn-outline-gold" onclick="window.cnmCreateFollowUpFromDrawer(this)">Schedule Follow-Up Task</button>
                        <a href="<?php echo esc_url(home_url('/admin/doubts')); ?>" class="cnm-adm-btn cnm-adm-btn-ghost">Doubt Triage &#8599;</a>
                        <a href="<?php echo esc_url(home_url('/admin/orders')); ?>" class="cnm-adm-btn cnm-adm-btn-ghost">Admission Ledger &#8599;</a>
                    </div>

                    <div class="cnm-u-mt-4">
                        <span class="cnm-360-section-label">Linked Parent Sponsors</span>
                        <div id="cnm-360-pulse-parents" class="cnm-360-parent-list"></div>
                    </div>
                </div>

                <!-- SUB-TAB C (NEW): CRM Tags, Staff Notes, Orders & Activity Timeline -->
                <div id="cnm-360-pane-dossier" role="tabpanel" aria-labelledby="cnm-360-tab-btn-dossier" hidden>
                    <div class="cnm-360-dossier-block">
                        <span class="cnm-360-section-label">CRM Tags</span>
                        <div id="cnm-360-tags-list" class="cnm-360-tags-list"></div>
                        <div class="cnm-360-inline-input-row">
                            <label for="cnm-360-new-tag" class="screen-reader-text">New CRM tag</label>
                            <input type="text" id="cnm-360-new-tag" class="cnm-adm-ov-input" placeholder="Add tag (e.g. VIP, At-Risk, Scholarship)...">
                            <button type="button" id="cnm-360-add-tag-btn" class="cnm-adm-btn cnm-adm-btn-ghost" onclick="window.cnmAddDrawerTag()">+ Add Tag</button>
                        </div>
                    </div>

                    <div class="cnm-360-dossier-block">
                        <span class="cnm-360-section-label">Staff Notes</span>
                        <div class="cnm-360-note-composer">
                            <label for="cnm-360-note-category" class="screen-reader-text">Note category</label>
                            <select id="cnm-360-note-category" class="cnm-adm-ov-select">
                                <option value="general">General</option>
                                <option value="followup">Follow-Up</option>
                                <option value="academic">Academic</option>
                                <option value="billing">Billing</option>
                                <option value="escalation">Escalation</option>
                            </select>
                            <label for="cnm-360-new-note" class="screen-reader-text">Staff note</label>
                            <textarea id="cnm-360-new-note" class="cnm-adm-ov-textarea" rows="2" placeholder="Record counselling or support note..."></textarea>
                            <button type="button" id="cnm-360-add-note-btn" class="cnm-adm-btn cnm-adm-btn-primary" onclick="window.cnmAddDrawerNote()">Save Staff Note</button>
                        </div>
                        <div id="cnm-360-notes-list" class="cnm-360-notes-list"></div>
                    </div>

                    <div class="cnm-360-dossier-block">
                        <span class="cnm-360-section-label">Orders &amp; Entitlements Ledger</span>
                        <div id="cnm-360-orders-list" class="cnm-360-orders-list"></div>
                    </div>

                    <div class="cnm-360-dossier-block">
                        <span class="cnm-360-section-label">Recent Activity Timeline</span>
                        <div id="cnm-360-timeline-list" class="cnm-360-timeline-list"></div>
                    </div>
                </div>

                <!-- SUB-TAB D: Security & Status -->
                <div id="cnm-360-pane-security" role="tabpanel" aria-labelledby="cnm-360-tab-btn-security" hidden>
                    <div class="cnm-grant-terms-bar">
                        <label for="cnm-360-new-pwd">Reset Student Password (Optional)</label>
                        <p class="cnm-adm-ov-panel-sub">Leave blank to keep existing credentials unchanged. Minimum 8 characters.</p>
                        <div class="cnm-prov-pwd-group">
                            <input type="password" id="cnm-360-new-pwd" name="new_password" autocomplete="new-password" minlength="8" class="cnm-adm-ov-input" placeholder="New password (min 8 chars)">
                            <button type="button" id="cnm-360-pwd-toggle-btn" class="cnm-adm-icon-btn" aria-label="Show or hide new password" onclick="togglePasswordVisibility('cnm-360-new-pwd', this)">
                                <svg class="eye-icon-open" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                <svg class="eye-icon-closed" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" hidden><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path><line x1="1" y1="1" x2="23" y2="23"></line></svg>
                                <span>Show</span>
                            </button>
                            <button type="button" class="cnm-adm-icon-btn" onclick="generateFieldPassword('cnm-360-new-pwd', this)">Generate</button>
                            <button type="button" class="cnm-adm-icon-btn" onclick="copyFieldPassword('cnm-360-new-pwd', this)">Copy</button>
                        </div>
                        <div class="cnm-inline-error student-pwd-error" role="alert" hidden></div>
                    </div>

                    <div class="cnm-grant-terms-bar cnm-u-xb26aec">
                        <span class="cnm-360-section-label cnm-u-mb-0">Account Login Status</span>
                        <label class="cnm-access-check-pill is-danger-soft">
                            <span class="cnm-access-check-left">
                                <input type="checkbox" id="cnm-360-account-disabled" name="account_disabled" value="1" data-initial-disabled="0">
                                <span>
                                    <strong>Disable Account</strong>
                                    <span class="cnm-student-meta-line cnm-u-block cnm-u-xaf5bb0">Blocks student dashboard login while preserving academic data</span>
                                </span>
                            </span>
                        </label>
                    </div>
                </div>

            </div>

            <div class="cnm-os-drawer-foot">
                <button type="button" class="cnm-adm-btn cnm-adm-btn-ghost" onclick="window.cnmCloseStudent360()">Cancel</button>
                <button type="submit" id="cnm-360-save-btn" class="cnm-adm-btn cnm-adm-btn-primary">Save Entitlements &amp; Security</button>
            </div>
        </form>
    </aside>
</div>

<?php
/**
 * Partial: CRM Identity Confirmation Modal & 360 Identity Detail Modal.
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<!-- Accessible Confirmation Modal -->
<div id="cnmConfirmCommitModal" class="confirm-backdrop" role="dialog" aria-modal="true" aria-labelledby="cnmConfirmCommitTitle" aria-describedby="cnmConfirmCommitMsg">
    <div class="confirm-card">
        <h3 id="cnmConfirmCommitTitle" class="cnm-mb-2 cnm-u-color-primary cnm-fs-lg cnm-u-font-bold">Confirm Action</h3>
        <p id="cnmConfirmCommitMsg" class="cnm-mb-4 cnm-text-secondary cnm-fs-md cnm-leading-normal"></p>
        <div class="cnm-u-flex cnm-u-justify-end cnm-gap-2">
            <button type="button" id="cnmConfirmCommitCancel" class="btn btn-ghost">Cancel</button>
            <button type="button" id="cnmConfirmCommitOk" class="btn btn-gold">Confirm</button>
        </div>
    </div>
</div>

<!-- IDENTITY DETAIL MODAL -->
<div id="identityDetailModal" class="cnm-u-hidden cnm-fixed cnm-inset-0 cnm-bg-backdrop cnm-blur-sm cnm-z-modal cnm-overflow-y-auto cnm-pad-card-lg">
    <div class="cnm-max-w-lg cnm-mx-auto cnm-bg-track cnm-border cnm-radius-md cnm-p-6 cnm-shadow-md">
        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-border-b cnm-pb-4 cnm-u-mb-5">
            <div>
                <h2 id="modalStudentName" class="cnm-mb-2 cnm-fs-2xl cnm-text-gold">Student Profile</h2>
                <div class="cnm-u-flex cnm-u-gap-2 cnm-u-items-center">
                    <span id="modalUnifiedId" class="cnm-font-mono cnm-fw-bold cnm-text-white"></span>
                    <span id="modalTypeBadge" class="badge badge-info">Student</span>
                    <span id="modalStatusBadge" class="badge badge-success">Enrolled</span>
                    <span id="modalWpBadge" class="badge badge-muted">WP User #--</span>
                </div>
            </div>
            <button type="button" class="btn btn-sm btn-outline cnm-fs-lg cnm-leading-none cnm-pad-btn-sm" onclick="closeIdentityDetail()">Close</button>
        </div>

        <!-- Profile Overview Grid -->
        <div class="cnm-u-grid cnm-grid-auto-md cnm-u-gap-3 cnm-u-mb-5 cnm-bg-subtle cnm-p-3 cnm-radius-ctrl cnm-border">
            <div><span class="cnm-fs-xs cnm-text-muted cnm-uppercase">Email</span><div id="modalEmail" class="cnm-fw-medium cnm-fs-md">-</div></div>
            <div><span class="cnm-fs-xs cnm-text-muted cnm-uppercase">Phone</span><div id="modalPhone" class="cnm-fw-medium cnm-fs-md">-</div></div>
            <div><span class="cnm-fs-xs cnm-text-muted cnm-uppercase">Lead ID</span><div id="modalLeadId" class="cnm-fw-medium cnm-fs-md">-</div></div>
            <div><span class="cnm-fs-xs cnm-text-muted cnm-uppercase">Source</span><div id="modalSource" class="cnm-fw-medium cnm-fs-md">-</div></div>
            <div><span class="cnm-fs-xs cnm-text-muted cnm-uppercase">CRM Status</span><div id="modalCrmStatus" class="cnm-fw-bold cnm-fs-md cnm-text-success">-</div></div>
            <div><span class="cnm-fs-xs cnm-text-muted cnm-uppercase">Linked Parents</span><div id="modalParents" class="cnm-fs-sm">-</div></div>
        </div>

        <!-- Section 1: Outstanding Operational Actions -->
        <div id="modalOpActionsCard" class="cnm-u-hidden cnm-u-mb-5 cnm-bg-error-tint cnm-border-error cnm-radius-ctrl cnm-p-4">
            <h3 class="cnm-fs-body cnm-mb-2 cnm-u-text-error">Outstanding Operational Actions</h3>
            <div id="modalOpActionsContent"></div>
        </div>

        <!-- Section 2: Onboarding Progress -->
        <div class="cnm-u-mb-5">
            <h3 class="cnm-fs-body cnm-mb-2 cnm-u-color-secondary">Onboarding Progress</h3>
            <div id="modalOnboardingGrid" class="cnm-u-grid cnm-grid-auto-xs cnm-gap-2"></div>
        </div>

        <!-- Section 3: Purchases (Commerce Authoritative) -->
        <div class="cnm-u-mb-5">
            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-mb-2">
                <h3 class="cnm-fs-body cnm-u-m-0 cnm-u-color-secondary">Purchases</h3>
                <span class="badge badge-info cnm-u-text-10">Commerce Authoritative</span>
            </div>
            <div class="table-responsive">
                <table class="table cnm-fs-sm">
                    <thead>
                        <tr>
                            <th>Order #</th>
                            <th>Product</th>
                            <th>Amount</th>
                            <th>Payment</th>
                            <th>Admission</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody id="modalOrdersTbody"></tbody>
                </table>
            </div>
        </div>

        <!-- Section 4: Program Access (Entitlements Authoritative) -->
        <div class="cnm-mb-2">
            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-mb-2">
                <h3 class="cnm-fs-body cnm-u-m-0 cnm-u-color-secondary">Program Access</h3>
                <span class="badge badge-gold cnm-u-text-10">Entitlements Authoritative</span>
            </div>
            <div class="table-responsive">
                <table class="table cnm-fs-sm">
                    <thead>
                        <tr>
                            <th>Program</th>
                            <th>Source</th>
                            <th>Reference</th>
                            <th>Term Starts</th>
                            <th>Term Expires</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody id="modalEntitlementsTbody"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

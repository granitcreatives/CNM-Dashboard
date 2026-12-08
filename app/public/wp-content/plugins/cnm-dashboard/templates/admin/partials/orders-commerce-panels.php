<?php if (!defined('ABSPATH')) { exit; } ?>

<!-- Coupons & Discounts Tab Pane -->
<section class="cnm-commerce-pane cnm-u-hidden" data-pane="coupons" aria-label="Coupons Management">
    <div class="cnm-panel-card">
        <h2>Create / Update Discount Coupon</h2>
        <form id="cnmCouponForm" class="cnm-form-grid">
            <input type="text" id="coupon-code" class="cnm-orders-input" placeholder="Code (e.g. NEET2026)" required aria-label="Coupon Code">
            <input type="text" id="coupon-title" class="cnm-orders-input" placeholder="Campaign Title" required aria-label="Coupon Title">
            <select id="coupon-type" class="orders-select" aria-label="Discount Type">
                <option value="percent">Percentage (%)</option>
                <option value="flat_paise">Flat (Paise)</option>
            </select>
            <input type="number" id="coupon-value" class="cnm-orders-input" placeholder="Value (e.g. 20 or 50000)" min="1" required aria-label="Discount Value">
            <input type="number" id="coupon-max-redemptions" class="cnm-orders-input" placeholder="Max Redemptions (optional)" min="1" aria-label="Max Redemptions">
            <button type="submit" class="btn btn-gold">Save Coupon</button>
        </form>
        <div class="orders-table-wrapper">
            <table>
                <thead><tr><th>Code</th><th>Title</th><th>Discount</th><th>Redeemed</th><th>Status</th><th>Action</th></tr></thead>
                <tbody id="couponsTableBody"><tr><td colspan="6">Loading coupons...</td></tr></tbody>
            </table>
        </div>
    </div>
</section>

<!-- Fee Instalments Tab Pane -->
<section class="cnm-commerce-pane cnm-u-hidden" data-pane="instalments" aria-label="Fee Instalments Tracking">
    <div class="cnm-panel-card">
        <h2>Schedule Student Fee Instalment Plan</h2>
        <form id="cnmInstalmentForm" class="cnm-form-grid">
            <input type="number" id="inst-student-id" class="cnm-orders-input" placeholder="Student User ID" min="1" required aria-label="Student ID">
            <input type="text" id="inst-plan-title" class="cnm-orders-input" placeholder="Plan Title (e.g. Full 5R EMI)" required aria-label="Plan Title">
            <input type="number" id="inst-count" class="cnm-orders-input" value="3" min="1" max="24" required aria-label="Instalments Count">
            <input type="number" id="inst-amount-inr" class="cnm-orders-input" placeholder="Each Instalment (INR)" min="1" step="0.01" required aria-label="Amount INR">
            <input type="date" id="inst-due-date" class="cnm-orders-input" required aria-label="First Due Date">
            <button type="submit" class="btn btn-gold">Create Instalments</button>
        </form>
        <div class="orders-table-wrapper">
            <table>
                <thead><tr><th>Student</th><th>Plan / No.</th><th>Amount</th><th>Due Date</th><th>Status</th><th>Action</th></tr></thead>
                <tbody id="instalmentsTableBody"><tr><td colspan="6">Loading instalments...</td></tr></tbody>
            </table>
        </div>
    </div>
</section>

<!-- GSTR-1 / GSTR-3B Report Tab Pane -->
<section class="cnm-commerce-pane cnm-u-hidden" data-pane="gstr" aria-label="GSTR Tax Report">
    <div class="cnm-panel-card">
        <h2>GSTR-1 / GSTR-3B Ready GST Summary (SAC 999293)</h2>
        <div class="toolbar-group">
            <input type="date" id="gstrFromDate" class="cnm-orders-input" aria-label="From Date">
            <input type="date" id="gstrToDate" class="cnm-orders-input" aria-label="To Date">
            <button type="button" id="btnGstrRefresh" class="btn">Refresh Summary</button>
            <button type="button" id="btnGstrDownloadCsv" class="btn btn-gold">Download GSTR CSV</button>
        </div>
        <div id="gstrPreviewBox" class="pagination-bar">Click Refresh Summary to compute live GST figures.</div>
    </div>
</section>

<!-- Full & Partial Refund Modal -->
<div id="cnmRefundModal" class="modal" role="dialog" aria-modal="true" aria-labelledby="cnmRefundModalTitle">
    <div class="modal-card">
        <button type="button" class="modal-close" aria-label="Close refund modal" onclick="closeRefundModal()">&times;</button>
        <h3 id="cnmRefundModalTitle">Process Full or Partial Refund &amp; GST Credit Note</h3>
        <p id="refund-order-summary" class="header-sub"></p>
        <form id="cnmRefundForm" class="cnm-form-grid">
            <input type="hidden" id="refund-order-id" value="">
            <div>
                <label for="refund-mode">Refund Type</label>
                <select id="refund-mode" class="orders-select">
                    <option value="full">Full Refund (Revokes Access + Credit Note)</option>
                    <option value="partial">Partial Refund (Retains Access + Partial Credit Note)</option>
                </select>
            </div>
            <div>
                <label for="refund-amount-inr">Refund Amount (INR)</label>
                <input type="number" id="refund-amount-inr" class="cnm-orders-input" min="1" step="0.01" required>
            </div>
            <div>
                <label for="refund-reason">Audit Reason</label>
                <input type="text" id="refund-reason" class="cnm-orders-input" required>
            </div>
            <div>
                <button type="submit" id="cnmBtnConfirmRefund" class="btn btn-gold">Confirm Refund &amp; Issue Credit Note</button>
            </div>
        </form>
    </div>
</div>

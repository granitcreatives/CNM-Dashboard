<?php
/**
 * Parent Portal Partial: Active Plan, Renewal Reminders, Payment History, GST Invoices & Unlink
 */
if (!defined('ABSPATH')) {
    exit;
}

$commerce           = is_array($parentPayload['commerce'] ?? null) ? $parentPayload['commerce'] : [];
$orders             = is_array($commerce['orders'] ?? null) ? $commerce['orders'] : [];
$instalments        = is_array($commerce['instalments'] ?? null) ? $commerce['instalments'] : [];
$instalmentSummary  = is_array($commerce['instalment_summary'] ?? null) ? $commerce['instalment_summary'] : [];
$renewalReminder    = is_array($commerce['renewal_reminder'] ?? null) ? $commerce['renewal_reminder'] : null;
?>
<div class="cnm-content-page is-hidden" id="page-billing" hidden>
    <section class="cnm-parent-section-card" aria-label="<?php echo cnm_esc_t('Subscription and Renewal Status', $activeLang); ?>">
        <div class="cnm-parent-card-head">
            <div>
                <h2 class="cnm-parent-section-title"><?php echo cnm_esc_t('Active Plan & Renewal Status', $activeLang); ?></h2>
                <p class="cnm-parent-section-sub">
                    <?php echo esc_html((string) ($planStatus['tier_label'] ?? 'Starter')); ?> · <?php echo esc_html((string) ($planStatus['expiry_display'] ?? '')); ?>
                </p>
            </div>
            <a href="<?php echo esc_url($checkoutChildUrl); ?>" class="cnm-parent-action-btn is-gold">
                <?php echo cnm_esc_t('Renew / Upgrade for Child', $activeLang); ?> &rarr;
            </a>
        </div>

        <?php if ($renewalReminder !== null): ?>
            <div class="cnm-parent-renewal-alert <?php echo ($renewalReminder['urgency'] ?? '') === 'critical' ? 'is-critical' : ''; ?>">
                <div>
                    <span class="cnm-parent-badge-warning"><?php echo esc_html((string) $renewalReminder['badge']); ?></span>
                    <p class="cnm-u-m-0 cnm-u-mt-1"><?php echo esc_html((string) $renewalReminder['message']); ?></p>
                </div>
                <a href="<?php echo esc_url($checkoutChildUrl); ?>" class="cnm-parent-action-btn is-gold"><?php echo cnm_esc_t('Renew Now', $activeLang); ?></a>
            </div>
        <?php endif; ?>
    </section>

    <section class="cnm-parent-section-card" id="cnmParentInvoicesCard" aria-label="<?php echo cnm_esc_t('Payment History and GST Invoices', $activeLang); ?>">
        <div class="cnm-parent-card-head">
            <div>
                <h2 class="cnm-parent-section-title"><?php echo cnm_esc_t('Payment History & GST Tax Invoices', $activeLang); ?></h2>
                <p class="cnm-parent-section-sub"><?php echo cnm_esc_t('View orders placed for your child and download official SAC 999293 GST invoices.', $activeLang); ?></p>
            </div>
        </div>

        <?php if (empty($orders)): ?>
            <p class="cnm-parent-muted"><?php echo cnm_esc_t('No paid commerce orders recorded for this student yet.', $activeLang); ?></p>
        <?php else: ?>
            <div class="cnm-parent-table-wrap cnm-parent-table-wrap--cards-mobile">
                <table class="cnm-parent-table">
                    <thead>
                        <tr>
                            <th><?php echo cnm_esc_t('Order #', $activeLang); ?></th>
                            <th><?php echo cnm_esc_t('Plan / Product', $activeLang); ?></th>
                            <th><?php echo cnm_esc_t('Amount', $activeLang); ?></th>
                            <th><?php echo cnm_esc_t('Status', $activeLang); ?></th>
                            <th><?php echo cnm_esc_t('GST Invoice', $activeLang); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($orders as $ord): ?>
                            <tr>
                                <td data-no-i18n="1"><strong><?php echo esc_html((string) $ord['order_number']); ?></strong></td>
                                <td><?php echo esc_html((string) ($ord['product_code'] . ' (' . $ord['offer_code'] . ')')); ?></td>
                                <td>&#8377;<?php echo esc_html((string) $ord['amount_inr']); ?></td>
                                <td><span class="cnm-parent-scope-badge"><?php echo esc_html(ucfirst((string) $ord['payment_status'])); ?></span></td>
                                <td>
                                    <?php if (!empty($ord['invoice_url'])): ?>
                                        <a href="<?php echo esc_url((string) $ord['invoice_url']); ?>" class="cnm-parent-action-btn" target="_blank" rel="noopener">
                                            <?php echo !empty($ord['invoice_number']) ? esc_html((string) $ord['invoice_number']) : cnm_esc_t('Download GST Invoice', $activeLang); ?>
                                        </a>
                                    <?php else: ?>
                                        <span class="cnm-parent-muted"><?php echo cnm_esc_t('Pending payment', $activeLang); ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <div class="cnm-parent-mobile-cards">
                    <?php foreach ($orders as $ord): ?>
                        <div class="cnm-parent-mobile-card">
                            <div class="cnm-parent-mobile-card-row">
                                <strong data-no-i18n="1"><?php echo esc_html((string) $ord['order_number']); ?></strong>
                                <strong>&#8377;<?php echo esc_html((string) $ord['amount_inr']); ?></strong>
                            </div>
                            <div class="cnm-parent-mobile-card-row">
                                <span class="cnm-parent-scope-badge"><?php echo esc_html(ucfirst((string) $ord['payment_status'])); ?></span>
                                <?php if (!empty($ord['invoice_url'])): ?>
                                    <a href="<?php echo esc_url((string) $ord['invoice_url']); ?>" class="cnm-parent-action-btn" target="_blank" rel="noopener"><?php echo cnm_esc_t('GST Invoice', $activeLang); ?></a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </section>

    <section class="cnm-parent-section-card" id="cnmParentInstalmentsCard" aria-label="<?php echo cnm_esc_t('Fee Instalment Schedule', $activeLang); ?>">
        <div class="cnm-parent-card-head">
            <div>
                <h2 class="cnm-parent-section-title"><?php echo cnm_esc_t('Fee Instalment Schedule', $activeLang); ?></h2>
                <p class="cnm-parent-section-sub">
                    <?php if (!empty($instalments)): ?>
                        <?php echo sprintf('%d paid · %d pending · Outstanding: ₹%s', (int) ($instalmentSummary['paid_count'] ?? 0), (int) ($instalmentSummary['pending_count'] ?? 0), esc_html((string) ($instalmentSummary['outstanding_inr'] ?? '0.00'))); ?>
                    <?php else: ?>
                        <?php echo cnm_esc_t('Track upcoming or paid fee instalments configured for your child.', $activeLang); ?>
                    <?php endif; ?>
                </p>
            </div>
            <?php if ((int) ($instalmentSummary['pending_count'] ?? 0) > 0): ?>
                <a href="<?php echo esc_url($checkoutChildUrl); ?>" class="cnm-parent-action-btn is-gold">
                    <?php echo cnm_esc_t('Pay / Renew Online', $activeLang); ?> &rarr;
                </a>
            <?php endif; ?>
        </div>

        <?php if (empty($instalments)): ?>
            <p class="cnm-parent-muted"><?php echo cnm_esc_t('No active fee instalment schedule on file for this student.', $activeLang); ?></p>
        <?php else: ?>
            <div class="cnm-parent-table-wrap cnm-parent-table-wrap--cards-mobile">
                <table class="cnm-parent-table">
                    <thead>
                        <tr>
                            <th><?php echo cnm_esc_t('Plan', $activeLang); ?></th>
                            <th><?php echo cnm_esc_t('Instalment', $activeLang); ?></th>
                            <th><?php echo cnm_esc_t('Due Date', $activeLang); ?></th>
                            <th><?php echo cnm_esc_t('Amount', $activeLang); ?></th>
                            <th><?php echo cnm_esc_t('Status', $activeLang); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($instalments as $inst): ?>
                            <?php
                            $st = (string) ($inst['status'] ?? 'pending');
                            $badgeCls = $st === 'paid' ? 'cnm-parent-badge-success' : ($st === 'overdue' ? 'cnm-parent-badge-error' : 'cnm-parent-badge-warning');
                            ?>
                            <tr>
                                <td><strong><?php echo esc_html((string) $inst['plan_title']); ?></strong></td>
                                <td><?php echo (int) $inst['instalment_no']; ?> / <?php echo (int) $inst['total_instalments']; ?></td>
                                <td><?php echo esc_html((string) $inst['due_date']); ?></td>
                                <td>&#8377;<?php echo esc_html((string) $inst['amount_inr']); ?></td>
                                <td><span class="<?php echo esc_attr($badgeCls); ?>"><?php echo esc_html(ucfirst($st)); ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <div class="cnm-parent-mobile-cards">
                    <?php foreach ($instalments as $inst): ?>
                        <?php
                        $st = (string) ($inst['status'] ?? 'pending');
                        $badgeCls = $st === 'paid' ? 'cnm-parent-badge-success' : ($st === 'overdue' ? 'cnm-parent-badge-error' : 'cnm-parent-badge-warning');
                        ?>
                        <div class="cnm-parent-mobile-card">
                            <div class="cnm-parent-mobile-card-row">
                                <strong><?php echo esc_html((string) $inst['plan_title']); ?> (<?php echo (int) $inst['instalment_no']; ?>/<?php echo (int) $inst['total_instalments']; ?>)</strong>
                                <strong>&#8377;<?php echo esc_html((string) $inst['amount_inr']); ?></strong>
                            </div>
                            <div class="cnm-parent-mobile-card-row">
                                <span class="cnm-parent-muted"><?php echo cnm_esc_t('Due', $activeLang); ?> <?php echo esc_html((string) $inst['due_date']); ?></span>
                                <span class="<?php echo esc_attr($badgeCls); ?>"><?php echo esc_html(ucfirst($st)); ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </section>

    <section class="cnm-parent-section-card" aria-label="<?php echo cnm_esc_t('Manage Child Link', $activeLang); ?>">
        <div class="cnm-parent-card-head">
            <div>
                <h2 class="cnm-parent-section-title"><?php echo cnm_esc_t('Parent-Student Link Controls', $activeLang); ?></h2>
                <p class="cnm-parent-section-sub"><?php echo cnm_esc_t('Either you or your child can revoke this Parent Portal link at any time.', $activeLang); ?></p>
            </div>
            <button type="button" id="cnmBtnUnlinkActiveChild" class="cnm-parent-action-btn is-danger" data-student-id="<?php echo (int) $activeChildId; ?>">
                <?php echo cnm_esc_t('Unlink This Child', $activeLang); ?>
            </button>
        </div>
    </section>
</div>

<?php
declare(strict_types=1);

namespace CNM\Dashboard\Commerce;

use CNM\Dashboard\Database\CommerceOrderRepository;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;
use RuntimeException;

/**
 * Indian GST Tax Invoice & Credit Note Engine (SAC 999293 — Commercial Coaching & Training, 18% GST)
 *
 * Responsibilities:
 * - Accurate paise-level 18% GST computation (inclusive or exclusive) with zero rounding drift:
 *   - Intra-state (buyer state == CNM_SUPPLIER_STATE, default Maharashtra): CGST 9% + SGST 9%
 *   - Inter-state (buyer state != CNM_SUPPLIER_STATE): IGST 18%
 * - Atomic sequential numbering per Indian Financial Year (Apr–Mar) guarded by MySQL GET_LOCK:
 *   - Tax Invoice: CNM/FY26-27/00001
 *   - Credit Note: CNM-CN/FY26-27/00001
 * - Idempotent invoice issuance per order and refund credit-note issuance.
 */
class GstInvoiceService
{
    public const DEFAULT_SAC_CODE = '999293';
    public const DEFAULT_GST_RATE_BPS = 1800; // 18.00%
    public const DEFAULT_SUPPLIER_STATE = 'Maharashtra';

    /**
     * Authoritative Indian States & Union Territories with 2-digit GST State Codes.
     *
     * @var array<string, string>
     */
    public const INDIAN_STATES = [
        'Andhra Pradesh'                      => '37',
        'Arunachal Pradesh'                   => '12',
        'Assam'                               => '18',
        'Bihar'                               => '10',
        'Chhattisgarh'                        => '22',
        'Goa'                                 => '30',
        'Gujarat'                             => '24',
        'Haryana'                             => '06',
        'Himachal Pradesh'                    => '02',
        'Jharkhand'                           => '20',
        'Karnataka'                           => '29',
        'Kerala'                              => '32',
        'Madhya Pradesh'                      => '23',
        'Maharashtra'                         => '27',
        'Manipur'                             => '14',
        'Meghalaya'                           => '17',
        'Mizoram'                             => '15',
        'Nagaland'                            => '13',
        'Odisha'                              => '21',
        'Punjab'                              => '03',
        'Rajasthan'                           => '08',
        'Sikkim'                              => '11',
        'Tamil Nadu'                          => '33',
        'Telangana'                           => '36',
        'Tripura'                             => '16',
        'Uttar Pradesh'                       => '09',
        'Uttarakhand'                         => '05',
        'West Bengal'                         => '19',
        'Andaman and Nicobar Islands'         => '35',
        'Chandigarh'                          => '04',
        'Dadra and Nagar Haveli and Daman and Diu' => '26',
        'Delhi'                               => '07',
        'Jammu and Kashmir'                   => '01',
        'Ladakh'                              => '38',
        'Lakshadweep'                         => '31',
        'Puducherry'                          => '34',
    ];

    protected CommerceOrderRepository $orderRepo;

    public function __construct(?CommerceOrderRepository $orderRepo = null)
    {
        $this->orderRepo = $orderRepo ?? new CommerceOrderRepository();
    }

    /**
     * Get configured supplier home state (defaults to Maharashtra).
     */
    public static function getSupplierState(): string
    {
        if (defined('CNM_SUPPLIER_STATE') && is_string(constant('CNM_SUPPLIER_STATE')) && trim((string) constant('CNM_SUPPLIER_STATE')) !== '') {
            return self::normalizeState((string) constant('CNM_SUPPLIER_STATE'));
        }
        $envState = getenv('CNM_SUPPLIER_STATE');
        if (is_string($envState) && trim($envState) !== '') {
            return self::normalizeState($envState);
        }
        return self::DEFAULT_SUPPLIER_STATE;
    }

    /**
     * Get supplier legal entity profile for GST invoice headers.
     */
    public static function getSupplierProfile(): array
    {
        $state = self::getSupplierState();
        return [
            'legal_name' => defined('CNM_SUPPLIER_LEGAL_NAME') ? (string) constant('CNM_SUPPLIER_LEGAL_NAME') : 'CNM Learning Solutions Private Limited',
            'trade_name' => defined('CNM_SUPPLIER_TRADE_NAME') ? (string) constant('CNM_SUPPLIER_TRADE_NAME') : 'CNM Student Dashboard',
            'gstin'      => defined('CNM_SUPPLIER_GSTIN') ? (string) constant('CNM_SUPPLIER_GSTIN') : '27AABCC1234D1Z5',
            'pan'        => defined('CNM_SUPPLIER_PAN') ? (string) constant('CNM_SUPPLIER_PAN') : 'AABCC1234D',
            'state'      => $state,
            'state_code' => self::getStateCode($state),
            'address'    => defined('CNM_SUPPLIER_ADDRESS') ? (string) constant('CNM_SUPPLIER_ADDRESS') : 'Suite 402, Knowledge Park, Baner Road, Pune, Maharashtra 411045, India',
            'email'      => defined('CNM_SUPPORT_EMAIL') ? (string) constant('CNM_SUPPORT_EMAIL') : 'billing@cnmlearning.com',
            'sac_code'   => self::DEFAULT_SAC_CODE,
            'sac_desc'   => 'Commercial Training and Coaching Services (Online JEE/NEET Academic Workspace)',
        ];
    }

    /**
     * Normalize an Indian state name against the canonical list.
     */
    public static function normalizeState(?string $state): string
    {
        $clean = trim((string) $state);
        if ($clean === '') {
            return self::DEFAULT_SUPPLIER_STATE;
        }
        foreach (array_keys(self::INDIAN_STATES) as $canonical) {
            if (strcasecmp($canonical, $clean) === 0) {
                return $canonical;
            }
        }
        return sanitize_text_field($clean);
    }

    /**
     * Resolve 2-digit GST State Code for a state name.
     */
    public static function getStateCode(string $state): string
    {
        $norm = self::normalizeState($state);
        return self::INDIAN_STATES[$norm] ?? '27';
    }

    /**
     * Validate a 15-character Indian GSTIN format.
     */
    public static function isValidGstin(?string $gstin): bool
    {
        if ($gstin === null) {
            return false;
        }
        $clean = strtoupper(trim($gstin));
        return preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/', $clean) === 1;
    }

    /**
     * Compute Indian Financial Year label (Apr 1 – Mar 31), e.g., `FY26-27`.
     */
    public static function getIndianFinancialYearLabel(?DateTimeInterface $date = null): string
    {
        $dt = $date
            ? DateTimeImmutable::createFromInterface($date)->setTimezone(new DateTimeZone('Asia/Kolkata'))
            : new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata'));

        $year = (int) $dt->format('Y');
        $month = (int) $dt->format('n');

        $fyStartYear = ($month >= 4) ? $year : ($year - 1);
        $fyEndYear = $fyStartYear + 1;

        return sprintf('FY%02d-%02d', $fyStartYear % 100, $fyEndYear % 100);
    }

    /**
     * Calculate exact paise-level Indian GST breakdown (18% SAC 999293).
     * Guarantees `taxable_paise + cgst_paise + sgst_paise + igst_paise === total_paise`.
     */
    public static function calculateGstBreakdown(
        int $amountPaise,
        string $buyerState = self::DEFAULT_SUPPLIER_STATE,
        bool $taxInclusive = true,
        int $gstRateBps = self::DEFAULT_GST_RATE_BPS,
        ?string $supplierState = null
    ): array {
        if ($amountPaise < 0) {
            throw new InvalidArgumentException('Amount in paise cannot be negative.');
        }
        if ($gstRateBps < 0 || $gstRateBps > 5000) {
            throw new InvalidArgumentException('GST rate in basis points out of supported range.');
        }

        $resolvedSupplierState = $supplierState !== null ? self::normalizeState($supplierState) : self::getSupplierState();
        $resolvedBuyerState = self::normalizeState($buyerState);
        $isIntraState = (strcasecmp($resolvedBuyerState, $resolvedSupplierState) === 0);

        if ($taxInclusive) {
            $totalPaise = $amountPaise;
            $taxablePaise = $gstRateBps > 0
                ? (int) round(($amountPaise * 10000) / (10000 + $gstRateBps))
                : $amountPaise;
            $gstTotalPaise = $totalPaise - $taxablePaise;
        } else {
            $taxablePaise = $amountPaise;
            $gstTotalPaise = (int) round(($amountPaise * $gstRateBps) / 10000);
            $totalPaise = $taxablePaise + $gstTotalPaise;
        }

        if ($isIntraState) {
            $cgstPaise = intdiv($gstTotalPaise, 2);
            $sgstPaise = $gstTotalPaise - $cgstPaise;
            $igstPaise = 0;
        } else {
            $cgstPaise = 0;
            $sgstPaise = 0;
            $igstPaise = $gstTotalPaise;
        }

        return [
            'sac_code'            => self::DEFAULT_SAC_CODE,
            'gst_rate_bps'        => $gstRateBps,
            'gst_rate_percent'    => $gstRateBps / 100,
            'tax_inclusive'       => $taxInclusive,
            'is_intra_state'      => $isIntraState,
            'supplier_state'      => $resolvedSupplierState,
            'supplier_state_code' => self::getStateCode($resolvedSupplierState),
            'buyer_state'         => $resolvedBuyerState,
            'buyer_state_code'    => self::getStateCode($resolvedBuyerState),
            'taxable_paise'       => $taxablePaise,
            'cgst_paise'          => $cgstPaise,
            'sgst_paise'          => $sgstPaise,
            'igst_paise'          => $igstPaise,
            'gst_total_paise'     => $gstTotalPaise,
            'total_paise'         => $totalPaise,
        ];
    }

    /**
     * Check whether the wp_cnm_gst_invoices table exists.
     */
    public function isTableInstalled(): bool
    {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_gst_invoices';
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table;
    }

    /**
     * Generate the next atomic sequential invoice or credit-note number for the current Indian FY.
     * Example: `CNM/FY26-27/00001` or `CNM-CN/FY26-27/00001`.
     */
    protected function generateNextDocumentNumber(string $documentType, ?DateTimeInterface $issuedAt = null): string
    {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_gst_invoices';
        $fyLabel = self::getIndianFinancialYearLabel($issuedAt);
        $prefixToken = ($documentType === 'credit_note') ? 'CNM-CN' : 'CNM';
        $seriesPrefix = "{$prefixToken}/{$fyLabel}/";

        $likePattern = $wpdb->esc_like($seriesPrefix) . '%';
        $latest = $wpdb->get_var($wpdb->prepare(
            "SELECT invoice_number
             FROM `{$table}`
             WHERE document_type = %s AND invoice_number LIKE %s
             ORDER BY id DESC
             LIMIT 1",
            $documentType,
            $likePattern
        ));

        $nextSeq = 1;
        if (is_string($latest) && str_starts_with($latest, $seriesPrefix)) {
            $suffix = substr($latest, strlen($seriesPrefix));
            if (ctype_digit($suffix)) {
                $nextSeq = ((int) $suffix) + 1;
            }
        }

        return sprintf('%s%05d', $seriesPrefix, $nextSeq);
    }

    /**
     * Execute a callback under a MySQL named advisory lock for atomic GST sequence numbering.
     */
    protected function withSequenceLock(string $documentType, callable $callback)
    {
        global $wpdb;
        $lockName = 'cnm_gst_seq_' . sanitize_key($documentType);
        $acquired = (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 10)', $lockName));
        if ($acquired !== 1) {
            throw new RuntimeException("Could not acquire GST invoice numbering lock for '{$documentType}'.");
        }
        try {
            return $callback();
        } finally {
            $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lockName));
        }
    }

    /**
     * Idempotently issue a GST Tax Invoice for a captured/admitted order.
     */
    public function issueInvoiceForOrder(int $orderId, array $overrides = []): array
    {
        if ($orderId <= 0) {
            throw new InvalidArgumentException('Order ID must be positive.');
        }

        if (!$this->isTableInstalled()) {
            throw new RuntimeException('GST invoices table (wp_cnm_gst_invoices) is not installed.');
        }

        global $wpdb;
        $table = $wpdb->prefix . 'cnm_gst_invoices';

        // Fast idempotency check
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM `{$table}` WHERE order_id = %d AND document_type = 'tax_invoice' LIMIT 1",
            $orderId
        ), ARRAY_A);
        if ($existing) {
            return $existing;
        }

        return $this->withSequenceLock('tax_invoice', function () use ($orderId, $overrides, $wpdb, $table): array {
            $existingLocked = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM `{$table}` WHERE order_id = %d AND document_type = 'tax_invoice' LIMIT 1",
                $orderId
            ), ARRAY_A);
            if ($existingLocked) {
                return $existingLocked;
            }

            $order = $this->orderRepo->findById($orderId);
            if (!$order) {
                throw new RuntimeException("Order #{$orderId} not found for GST invoice generation.");
            }

            $meta = !empty($order['metadata_json']) ? json_decode((string) $order['metadata_json'], true) : [];
            if (!is_array($meta)) {
                $meta = [];
            }

            $billing = is_array($meta['billing'] ?? null) ? $meta['billing'] : [];
            $snapshot = is_array($meta['offer_snapshot'] ?? null) ? $meta['offer_snapshot'] : [];

            $beneficiaryId = (int) $order['student_id'];
            $payerUserId = (int) ($overrides['payer_user_id'] ?? $meta['payer_user_id'] ?? $beneficiaryId);
            if ($payerUserId <= 0) {
                $payerUserId = $beneficiaryId;
            }

            $payerUser = get_userdata($payerUserId);
            $beneficiaryUser = get_userdata($beneficiaryId);

            $buyerName = trim((string) ($overrides['buyer_name'] ?? $billing['buyer_name'] ?? ($payerUser ? $payerUser->display_name : 'Student #' . $beneficiaryId)));
            $buyerState = self::normalizeState((string) ($overrides['buyer_state'] ?? $billing['buyer_state'] ?? self::getSupplierState()));
            $rawGstin = strtoupper(trim((string) ($overrides['buyer_gstin'] ?? $billing['buyer_gstin'] ?? '')));
            $buyerGstin = ($rawGstin !== '' && self::isValidGstin($rawGstin)) ? $rawGstin : null;

            $totalPaise = (int) $order['amount'];
            $gstRateBps = (int) ($overrides['gst_rate_bps'] ?? $snapshot['gst_rate_bps'] ?? self::DEFAULT_GST_RATE_BPS);
            $sacCode = sanitize_text_field((string) ($overrides['sac_code'] ?? $snapshot['sac_code'] ?? self::DEFAULT_SAC_CODE));
            $taxInclusive = array_key_exists('tax_inclusive', $overrides) ? (bool) $overrides['tax_inclusive'] : true;

            $breakdown = self::calculateGstBreakdown($totalPaise, $buyerState, $taxInclusive, $gstRateBps);
            $issuedDt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
            $issuedAtUtc = $issuedDt->format('Y-m-d H:i:s');
            $invoiceNumber = $this->generateNextDocumentNumber('tax_invoice', $issuedDt);

            $supplier = self::getSupplierProfile();
            $payload = [
                'supplier'         => $supplier,
                'buyer_name'       => $buyerName,
                'buyer_email'      => $payerUser ? (string) $payerUser->user_email : '',
                'buyer_state'      => $breakdown['buyer_state'],
                'buyer_state_code' => $breakdown['buyer_state_code'],
                'buyer_gstin'      => $buyerGstin,
                'beneficiary_id'   => $beneficiaryId,
                'beneficiary_name' => $beneficiaryUser ? (string) $beneficiaryUser->display_name : ('Student #' . $beneficiaryId),
                'offer_code'       => (string) $order['offer_code'],
                'offer_title'      => (string) ($snapshot['title'] ?? strtoupper((string) $order['product_code']) . ' Program'),
                'product_code'     => (string) $order['product_code'],
                'gateway_provider' => (string) $order['gateway_provider'],
                'gateway_payment_id' => (string) ($order['gateway_payment_id'] ?? ''),
                'breakdown'        => $breakdown,
            ];

            $inserted = $wpdb->insert($table, [
                'invoice_number'           => $invoiceNumber,
                'document_type'            => 'tax_invoice',
                'order_id'                 => $orderId,
                'order_number'             => (string) $order['order_number'],
                'payer_user_id'            => $payerUserId,
                'beneficiary_student_id'   => $beneficiaryId,
                'buyer_name'               => $buyerName,
                'buyer_state'              => $breakdown['buyer_state'],
                'buyer_gstin'              => $buyerGstin,
                'sac_code'                 => $sacCode ?: self::DEFAULT_SAC_CODE,
                'taxable_paise'            => $breakdown['taxable_paise'],
                'cgst_paise'               => $breakdown['cgst_paise'],
                'sgst_paise'               => $breakdown['sgst_paise'],
                'igst_paise'               => $breakdown['igst_paise'],
                'total_paise'              => $breakdown['total_paise'],
                'currency'                 => strtoupper((string) ($order['currency'] ?: 'INR')),
                'gst_rate_bps'             => $breakdown['gst_rate_bps'],
                'issued_at'                => $issuedAtUtc,
                'reference_invoice_number' => null,
                'payload_json'             => wp_json_encode($payload),
                'created_at'               => $issuedAtUtc,
            ]);

            if ($inserted === false) {
                throw new RuntimeException('Failed to insert GST tax invoice: ' . $wpdb->last_error);
            }

            $invoiceId = (int) $wpdb->insert_id;

            // Link invoice number into order metadata cleanly
            try {
                $meta['gst_invoice_number'] = $invoiceNumber;
                $this->orderRepo->updateMetadata($orderId, $meta);
            } catch (\Throwable $e) {
                // Non-fatal metadata enrichment
            }

            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$table}` WHERE id = %d LIMIT 1", $invoiceId), ARRAY_A);
            return $row ?: [];
        });
    }

    /**
     * Issue an Indian GST Credit Note (`CNM-CN/FYXX-YY/00001`) linked to an order's Tax Invoice on refund or dispute.
     */
    public function issueCreditNoteForRefund(
        int $orderId,
        int $refundPaise,
        string $reason = '',
        ?string $refundReference = null
    ): array {
        if ($orderId <= 0) {
            throw new InvalidArgumentException('Order ID must be positive.');
        }
        if ($refundPaise <= 0) {
            throw new InvalidArgumentException('Refund amount in paise must be positive.');
        }
        if (!$this->isTableInstalled()) {
            throw new RuntimeException('GST invoices table (wp_cnm_gst_invoices) is not installed.');
        }

        global $wpdb;
        $table = $wpdb->prefix . 'cnm_gst_invoices';

        return $this->withSequenceLock('credit_note', function () use ($orderId, $refundPaise, $reason, $refundReference, $wpdb, $table): array {
            // Idempotency check by refund reference if provided
            if (!empty($refundReference)) {
                $existingNotes = $wpdb->get_results($wpdb->prepare(
                    "SELECT * FROM `{$table}` WHERE order_id = %d AND document_type = 'credit_note'",
                    $orderId
                ), ARRAY_A);
                foreach ((array) $existingNotes as $note) {
                    $p = !empty($note['payload_json']) ? json_decode((string) $note['payload_json'], true) : [];
                    if (is_array($p) && ($p['refund_reference'] ?? '') === $refundReference) {
                        return $note;
                    }
                }
            }

            $order = $this->orderRepo->findById($orderId);
            if (!$order) {
                throw new RuntimeException("Order #{$orderId} not found for GST credit note generation.");
            }

            $origInvoice = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM `{$table}` WHERE order_id = %d AND document_type = 'tax_invoice' LIMIT 1",
                $orderId
            ), ARRAY_A);

            if (!$origInvoice) {
                $origInvoice = $this->issueInvoiceForOrder($orderId);
            }

            $effectivePaise = min($refundPaise, (int) $order['amount']);
            $buyerState = (string) ($origInvoice['buyer_state'] ?? self::getSupplierState());
            $gstRateBps = (int) ($origInvoice['gst_rate_bps'] ?? self::DEFAULT_GST_RATE_BPS);
            $breakdown = self::calculateGstBreakdown($effectivePaise, $buyerState, true, $gstRateBps);

            $issuedDt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
            $issuedAtUtc = $issuedDt->format('Y-m-d H:i:s');
            $creditNoteNumber = $this->generateNextDocumentNumber('credit_note', $issuedDt);

            $origPayload = !empty($origInvoice['payload_json']) ? json_decode((string) $origInvoice['payload_json'], true) : [];
            if (!is_array($origPayload)) {
                $origPayload = [];
            }

            $payload = [
                'supplier'                 => $origPayload['supplier'] ?? self::getSupplierProfile(),
                'buyer_name'               => (string) $origInvoice['buyer_name'],
                'buyer_state'              => $breakdown['buyer_state'],
                'buyer_state_code'         => $breakdown['buyer_state_code'],
                'buyer_gstin'              => $origInvoice['buyer_gstin'],
                'reference_invoice_number' => (string) $origInvoice['invoice_number'],
                'refund_reason'            => sanitize_textarea_field($reason) ?: 'Commercial refund / entitlement revocation',
                'refund_reference'         => $refundReference ? sanitize_text_field($refundReference) : null,
                'offer_code'               => (string) $order['offer_code'],
                'product_code'             => (string) $order['product_code'],
                'breakdown'                => $breakdown,
            ];

            $inserted = $wpdb->insert($table, [
                'invoice_number'           => $creditNoteNumber,
                'document_type'            => 'credit_note',
                'order_id'                 => $orderId,
                'order_number'             => (string) $order['order_number'],
                'payer_user_id'            => (int) $origInvoice['payer_user_id'],
                'beneficiary_student_id'   => (int) $origInvoice['beneficiary_student_id'],
                'buyer_name'               => (string) $origInvoice['buyer_name'],
                'buyer_state'              => $breakdown['buyer_state'],
                'buyer_gstin'              => $origInvoice['buyer_gstin'],
                'sac_code'                 => (string) ($origInvoice['sac_code'] ?: self::DEFAULT_SAC_CODE),
                'taxable_paise'            => $breakdown['taxable_paise'],
                'cgst_paise'               => $breakdown['cgst_paise'],
                'sgst_paise'               => $breakdown['sgst_paise'],
                'igst_paise'               => $breakdown['igst_paise'],
                'total_paise'              => $breakdown['total_paise'],
                'currency'                 => (string) ($origInvoice['currency'] ?: 'INR'),
                'gst_rate_bps'             => $breakdown['gst_rate_bps'],
                'issued_at'                => $issuedAtUtc,
                'reference_invoice_number' => (string) $origInvoice['invoice_number'],
                'payload_json'             => wp_json_encode($payload),
                'created_at'               => $issuedAtUtc,
            ]);

            if ($inserted === false) {
                throw new RuntimeException('Failed to insert GST credit note: ' . $wpdb->last_error);
            }

            $noteId = (int) $wpdb->insert_id;
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$table}` WHERE id = %d LIMIT 1", $noteId), ARRAY_A);
            return $row ?: [];
        });
    }

    /**
     * Find a GST document by order number and type.
     */
    public function findByOrderNumber(string $orderNumber, string $documentType = 'tax_invoice'): ?array
    {
        if (!$this->isTableInstalled()) {
            return null;
        }
        $clean = trim($orderNumber);
        if ($clean === '') {
            return null;
        }
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_gst_invoices';
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM `{$table}` WHERE order_number = %s AND document_type = %s ORDER BY id DESC LIMIT 1",
            $clean,
            $documentType
        ), ARRAY_A);
        return $row ?: null;
    }

    /**
     * Find all GST documents (Tax Invoice + any Credit Notes) for an order.
     */
    public function findAllByOrderId(int $orderId): array
    {
        if ($orderId <= 0 || !$this->isTableInstalled()) {
            return [];
        }
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_gst_invoices';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM `{$table}` WHERE order_id = %d ORDER BY id ASC",
            $orderId
        ), ARRAY_A);
        return is_array($rows) ? $rows : [];
    }
}

<?php
declare(strict_types=1);

namespace CNM\Dashboard\Commerce;

use InvalidArgumentException;
use wpdb;

/**
 * Admin Coupon & Discount Management Service (A06).
 */
class CouponService
{
    protected wpdb $wpdb;

    public function __construct(?wpdb $wpdb = null)
    {
        $this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
    }

    public function listCoupons(int $limit = 100): array
    {
        $table = $this->wpdb->prefix . 'cnm_coupons';
        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return [];
        }
        return $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM `{$table}` ORDER BY id DESC LIMIT %d",
            max(1, min(200, $limit))
        ), ARRAY_A) ?: [];
    }

    public function saveCoupon(array $data, int $actorId): array
    {
        $code = strtoupper(preg_replace('/[^A-Z0-9_-]/', '', strtoupper(trim((string) ($data['code'] ?? '')))));
        $title = sanitize_text_field(trim((string) ($data['title'] ?? '')));
        $discountType = strtolower(trim((string) ($data['discount_type'] ?? 'percent')));
        if ($code === '' || strlen($code) < 3) {
            throw new InvalidArgumentException('Coupon code must be at least 3 alphanumeric characters.');
        }
        if ($title === '') {
            $title = $code . ' Discount';
        }
        if (!in_array($discountType, ['percent', 'flat_paise'], true)) {
            throw new InvalidArgumentException('discount_type must be percent or flat_paise.');
        }

        $discountValue = max(1, (int) ($data['discount_value'] ?? 0));
        if ($discountType === 'percent' && $discountValue > 100) {
            throw new InvalidArgumentException('Percentage discount cannot exceed 100%.');
        }

        $maxDiscountPaise = isset($data['max_discount_paise']) && $data['max_discount_paise'] !== '' && $data['max_discount_paise'] !== null
            ? max(0, (int) $data['max_discount_paise'])
            : null;
        $minOrderPaise = max(0, (int) ($data['min_order_paise'] ?? 0));
        $maxRedemptions = isset($data['max_redemptions']) && $data['max_redemptions'] !== '' && $data['max_redemptions'] !== null
            ? max(1, (int) $data['max_redemptions'])
            : null;
        $validFrom = !empty($data['valid_from']) ? sanitize_text_field((string) $data['valid_from']) : null;
        $validUntil = !empty($data['valid_until']) ? sanitize_text_field((string) $data['valid_until']) : null;
        $products = array_values(array_filter(array_map('sanitize_key', (array) ($data['applicable_products'] ?? []))));
        $isActive = array_key_exists('is_active', $data) ? (!empty($data['is_active']) ? 1 : 0) : 1;

        $table = $this->wpdb->prefix . 'cnm_coupons';
        $existingId = (int) $this->wpdb->get_var($this->wpdb->prepare("SELECT id FROM `{$table}` WHERE code = %s LIMIT 1", $code));
        $now = current_time('mysql');

        $row = [
            'code'                     => $code,
            'title'                    => $title,
            'discount_type'            => $discountType,
            'discount_value'           => $discountValue,
            'max_discount_paise'       => $maxDiscountPaise,
            'min_order_paise'          => $minOrderPaise,
            'applicable_products_json' => !empty($products) ? wp_json_encode($products) : null,
            'max_redemptions'          => $maxRedemptions,
            'valid_from'               => $validFrom,
            'valid_until'              => $validUntil,
            'is_active'                => $isActive,
            'updated_at'               => $now,
        ];

        if ($existingId > 0) {
            $this->wpdb->update($table, $row, ['id' => $existingId]);
            $id = $existingId;
        } else {
            $row['created_by'] = $actorId;
            $row['created_at'] = $now;
            $this->wpdb->insert($table, $row);
            $id = (int) $this->wpdb->insert_id;
        }

        return $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM `{$table}` WHERE id = %d LIMIT 1", $id), ARRAY_A) ?: [];
    }

    public function toggleCoupon(int $id, bool $isActive): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $table = $this->wpdb->prefix . 'cnm_coupons';
        $this->wpdb->update($table, [
            'is_active'  => $isActive ? 1 : 0,
            'updated_at' => current_time('mysql'),
        ], ['id' => $id]);

        return $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM `{$table}` WHERE id = %d LIMIT 1", $id), ARRAY_A) ?: null;
    }

    /**
     * Validate a coupon against order amount and optional product code and compute discount in paise.
     */
    public function validateAndCalculate(string $code, int $orderPaise, string $productCode = ''): array
    {
        $cleanCode = strtoupper(trim($code));
        $table = $this->wpdb->prefix . 'cnm_coupons';
        $coupon = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM `{$table}` WHERE code = %s LIMIT 1",
            $cleanCode
        ), ARRAY_A);

        if (!$coupon || empty($coupon['is_active'])) {
            return ['valid' => false, 'error' => 'Coupon code is invalid or inactive.'];
        }

        $now = current_time('mysql');
        if (!empty($coupon['valid_from']) && $now < $coupon['valid_from']) {
            return ['valid' => false, 'error' => 'Coupon is not active yet.'];
        }
        if (!empty($coupon['valid_until']) && $now > $coupon['valid_until']) {
            return ['valid' => false, 'error' => 'Coupon has expired.'];
        }
        if (!empty($coupon['max_redemptions']) && (int) $coupon['redeemed_count'] >= (int) $coupon['max_redemptions']) {
            return ['valid' => false, 'error' => 'Coupon redemption limit reached.'];
        }
        if ($orderPaise < (int) ($coupon['min_order_paise'] ?? 0)) {
            return ['valid' => false, 'error' => 'Order amount below coupon minimum threshold.'];
        }
        if ($productCode !== '' && !empty($coupon['applicable_products_json'])) {
            $allowed = json_decode((string) $coupon['applicable_products_json'], true);
            if (is_array($allowed) && !empty($allowed) && !in_array(strtolower($productCode), $allowed, true)) {
                return ['valid' => false, 'error' => 'Coupon does not apply to this product.'];
            }
        }

        if ($coupon['discount_type'] === 'percent') {
            $discount = (int) round(($orderPaise * (int) $coupon['discount_value']) / 100);
            if (!empty($coupon['max_discount_paise'])) {
                $discount = min($discount, (int) $coupon['max_discount_paise']);
            }
        } else {
            $discount = (int) $coupon['discount_value'];
        }
        $discount = max(0, min($orderPaise, $discount));

        return [
            'valid'          => true,
            'code'           => $cleanCode,
            'discount_paise' => $discount,
            'final_paise'    => $orderPaise - $discount,
            'coupon'         => $coupon,
        ];
    }
}

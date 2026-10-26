<?php
declare(strict_types=1);

namespace CNM\Dashboard\Commerce;

use CNM\Dashboard\Services\Auth\AccessPolicy;

/**
 * Server-Authoritative Offer Catalog
 *
 * Defines commercial products, server-authoritative prices, currency, and access terms.
 * Client requests never dictate prices or access terms.
 *
 * Provisional test offer settings:
 * - Amount: ₹4,999.00 (499,900 paise)
 * - Duration: 365 days (finite UTC access, strictly is_unlimited = false)
 *
 * Commercial Extensions Roadmap (Planned later phases):
 * - Instalment billing plans (multi-part milestone payments)
 * - Bundled multi-program offers (e.g. RECONNECT + REINFORCE + RISE bundle)
 * - Refund, cancellation, and credit policy tracking
 */
class OfferCatalog {
    public const OFFER_RECONNECT_FULL = 'reconnect_full';
    public const OFFER_REWIRE_FULL    = 'rewire_full';

    /**
     * Authoritative commercial offers definition.
     */
    protected static array $offers = [
        self::OFFER_RECONNECT_FULL => [
            'offer_code'    => self::OFFER_RECONNECT_FULL,
            'product_code'  => AccessPolicy::PRODUCT_RECONNECT,
            'title'         => 'RECONNECT — Conceptual Mastery (1 Year)',
            'description'   => 'Comprehensive conceptual learning through curated video lectures, PDFs, notes, and topic checkpoints.',
            'amount'        => 499900, // Provisional ₹4,999.00 INR represented in smallest currency unit (paise)
            'currency'      => 'INR',
            'billing_type'  => 'full', // 'full' payment; 'instalment' and 'bundle' planned as future extensions
            'access_terms'  => [
                'is_unlimited'  => false, // Strictly finite access; finite UTC expiry enforced on orders
                'duration_days' => 365,   // Provisional 1-year duration
                'starts'        => 'immediate',
            ],
            'is_active'     => true,
        ],
        self::OFFER_REWIRE_FULL => [
            'offer_code'    => self::OFFER_REWIRE_FULL,
            'product_code'  => AccessPolicy::PRODUCT_REWIRE,
            'title'         => 'REWIRE — Habit Mastery & Daily Routines (1 Year)',
            'description'   => 'Scientific habit formation, morning RISE routines, and focus tracking.',
            'amount'        => 499900,
            'currency'      => 'INR',
            'billing_type'  => 'full',
            'access_terms'  => [
                'is_unlimited'  => false,
                'duration_days' => 365,
                'starts'        => 'immediate',
            ],
            'is_active'     => true,
        ],
    ];

    /**
     * Get an authoritative offer by offer code.
     */
    public static function getOffer(string $offerCode): ?array {
        $key = strtolower(trim($offerCode));
        return self::$offers[$key] ?? null;
    }

    /**
     * Check if an offer code exists and is active.
     */
    public static function isValidOffer(string $offerCode): bool {
        $offer = self::getOffer($offerCode);
        return $offer !== null && !empty($offer['is_active']);
    }

    /**
     * List all active commercial offers.
     */
    public static function getActiveOffers(): array {
        return array_values(array_filter(self::$offers, fn($o) => !empty($o['is_active'])));
    }
}

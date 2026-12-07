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
    public const OFFER_REINFORCE_FULL = 'reinforce_full';
    public const OFFER_REFOCUS_FULL   = 'refocus_full';
    public const OFFER_RISE_FULL      = 'rise_full';
    public const OFFER_FULL_CNM_PRO   = 'full_cnm_pro';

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
            'sac_code'      => GstInvoiceService::DEFAULT_SAC_CODE,
            'gst_rate_bps'  => GstInvoiceService::DEFAULT_GST_RATE_BPS,
            'tax_inclusive' => true,
            'billing_type'  => 'full', // 'full' payment; 'instalment' and 'bundle' planned as future extensions
            'access_terms'  => [
                'is_unlimited'  => false, // Strictly finite access; finite UTC expiry enforced on orders
                'duration_days' => 365,   // Provisional 1-year duration
                'starts'        => 'immediate',
            ],
            'features'      => [
                'Full Course Outlines & Curated Video Lessons',
                'Downloadable PDF Handbooks & Reference Notes',
                'Personalized Revisit Queue & Checkpoints',
                'Topic Mastery & Concept Doubts Portal',
                'Complete Academic Year Access (365 Days)',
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
            'sac_code'      => GstInvoiceService::DEFAULT_SAC_CODE,
            'gst_rate_bps'  => GstInvoiceService::DEFAULT_GST_RATE_BPS,
            'tax_inclusive' => true,
            'billing_type'  => 'full',
            'access_terms'  => [
                'is_unlimited'  => false,
                'duration_days' => 365,
                'starts'        => 'immediate',
            ],
            'features'      => [
                'Minimum Viable Day (MVD) & Habit Routines',
                'Inner Study Script & Self-Definition Builder',
                'Critic Log & Personal Learning Ledger',
                'Daily Study Contracts & Mentor Snapshots',
                'Mental Battery & Energy Window Optimization',
            ],
            'is_active'     => true,
        ],
        self::OFFER_REINFORCE_FULL => [
            'offer_code'    => self::OFFER_REINFORCE_FULL,
            'product_code'  => AccessPolicy::PRODUCT_REINFORCE,
            'title'         => 'REINFORCE — Problem Solving & DPP Mastery (1 Year)',
            'description'   => 'Structured problem sets, solution walkthroughs, timed speed drills, and mistake analysis.',
            'amount'        => 499900,
            'currency'      => 'INR',
            'sac_code'      => GstInvoiceService::DEFAULT_SAC_CODE,
            'gst_rate_bps'  => GstInvoiceService::DEFAULT_GST_RATE_BPS,
            'tax_inclusive' => true,
            'billing_type'  => 'full',
            'access_terms'  => [
                'is_unlimited'  => false,
                'duration_days' => 365,
                'starts'        => 'immediate',
            ],
            'features'      => [
                'Full Topic & Practice Map Access',
                'All DPP & Problem Solving Workspaces',
                'Timed Speed-Lab Drills & Stress Testing',
                'Mistake Reassessment Queue & Autopsy',
                'Execution & Application Doubts Portal',
            ],
            'is_active'     => true,
        ],
        self::OFFER_REFOCUS_FULL => [
            'offer_code'    => self::OFFER_REFOCUS_FULL,
            'product_code'  => AccessPolicy::PRODUCT_REFOCUS,
            'title'         => 'REFOCUS — Strategic Execution & Planning (1 Year)',
            'description'   => '90-Day Blueprint, Weekly Planner, Mock Autopsy, Strategy Sessions, and Mentorship reviews.',
            'amount'        => 499900,
            'currency'      => 'INR',
            'sac_code'      => GstInvoiceService::DEFAULT_SAC_CODE,
            'gst_rate_bps'  => GstInvoiceService::DEFAULT_GST_RATE_BPS,
            'tax_inclusive' => true,
            'billing_type'  => 'full',
            'access_terms'  => [
                'is_unlimited'  => false,
                'duration_days' => 365,
                'starts'        => 'immediate',
            ],
            'features'      => [
                '90-Day Exam Blueprint & Milestone Mapping',
                'Dynamic Weekly Study Planner & Time Allocation',
                'Mock Autopsy & Systematic Error Synthesis',
                '1:1 Strategy Sessions & Performance Reviews',
                'Personalized Mentor Progress Sharing',
            ],
            'is_active'     => true,
        ],
        self::OFFER_RISE_FULL => [
            'offer_code'    => self::OFFER_RISE_FULL,
            'product_code'  => AccessPolicy::PRODUCT_RISE,
            'title'         => 'RISE — Diagnostic Testing & CBT Rehearsals (1 Year)',
            'description'   => 'Full-length 3-hour NTA/CBT exam simulations, quadrant analytics, panic management, and post-mock autopsy.',
            'amount'        => 499900,
            'currency'      => 'INR',
            'sac_code'      => GstInvoiceService::DEFAULT_SAC_CODE,
            'gst_rate_bps'  => GstInvoiceService::DEFAULT_GST_RATE_BPS,
            'tax_inclusive' => true,
            'billing_type'  => 'full',
            'access_terms'  => [
                'is_unlimited'  => false,
                'duration_days' => 365,
                'starts'        => 'immediate',
            ],
            'features'      => [
                'Full 3-Hour NTA/CBT Timed Rehearsals',
                'Real-Time Exam Cockpit & Pace Guidance',
                '4-Quadrant Debrief & Question Slip Analysis',
                '72-Hour Post-Mock Autopsy & Error Logging',
                'Exam Readiness Meter & Weakness Radar',
            ],
            'is_active'     => true,
        ],
        self::OFFER_FULL_CNM_PRO => [
            'offer_code'    => self::OFFER_FULL_CNM_PRO,
            'product_code'  => AccessPolicy::PRODUCT_FULL_CNM,
            'title'         => 'CNM All-5R Pro Pass — Complete Exam Workspace (1 Year)',
            'description'   => 'Universal umbrella access across all 5 programs: RECONNECT, REINFORCE, REFOCUS, REWIRE, and RISE plus Live Sessions.',
            'amount'        => 1499900, // ₹14,999.00 INR (40% bundle savings vs ₹24,995 separate)
            'currency'      => 'INR',
            'sac_code'      => GstInvoiceService::DEFAULT_SAC_CODE,
            'gst_rate_bps'  => GstInvoiceService::DEFAULT_GST_RATE_BPS,
            'tax_inclusive' => true,
            'billing_type'  => 'bundle',
            'badge'         => 'Best Value · Save 40%',
            'access_terms'  => [
                'is_unlimited'  => false,
                'duration_days' => 365,
                'starts'        => 'immediate',
            ],
            'features'      => [
                'All 5 Programs Unlocked (RECONNECT, REINFORCE, REFOCUS, REWIRE, RISE)',
                'Full Video Lectures, DPPs & Problem Sets',
                '90-Day Blueprint, Weekly Planner & Mock Autopsy',
                'Timed 3-Hour NTA Exam Simulations & Analytics',
                'Live Interactive Masterclasses & Priority Doubts',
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

    /**
     * Compute authoritative 18% GST breakdown (SAC 999293) for an offer and buyer state.
     */
    public static function getGstBreakdownForOffer(string $offerCode, string $buyerState = GstInvoiceService::DEFAULT_SUPPLIER_STATE): ?array {
        $offer = self::getOffer($offerCode);
        if ($offer === null) {
            return null;
        }
        return GstInvoiceService::calculateGstBreakdown(
            (int) $offer['amount'],
            $buyerState,
            (bool) ($offer['tax_inclusive'] ?? true),
            (int) ($offer['gst_rate_bps'] ?? GstInvoiceService::DEFAULT_GST_RATE_BPS)
        );
    }
}

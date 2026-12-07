<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Commerce;

use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Services\Auth\AccessPolicy;
use RuntimeException;

/**
 * Student Free Trial & Pro Upgrade Service
 *
 * Manages the 1-time 7-day free trial lifecycle and subtool authorization matrix.
 * Persists trial status strictly in `wp_usermeta` key `cnm_free_trial_state`.
 *
 * Guarantees:
 * - Strictly ZERO writes to `wp_cnm_universal_tool_states`.
 * - Strictly ZERO writes on GET requests.
 * - Concurrency control via MySQL advisory locks.
 * - Idempotent 409 rejection on duplicate trial attempts.
 */
class StudentTrialService {
    public const META_TRIAL_STATE = 'cnm_free_trial_state';
    public const TRIAL_DURATION_SECONDS = 604800; // 7 * 86400 (7 days)

    protected static ?EntitlementRepository $entitlementRepo = null;

    /**
     * Lazy-resolve EntitlementRepository.
     */
    protected static function getEntitlementRepository(): EntitlementRepository {
        if (self::$entitlementRepo === null) {
            self::$entitlementRepo = function_exists('cnm_app') ? cnm_app(EntitlementRepository::class) : new EntitlementRepository();
            if (self::$entitlementRepo === null) {
                self::$entitlementRepo = new EntitlementRepository();
            }
        }
        return self::$entitlementRepo;
    }

    /**
     * Get trial status for a student. Strictly zero database writes on GET.
     *
     * @param int $studentId
     * @return array{
     *     state: string,
     *     can_start_trial: bool,
     *     days_remaining: int,
     *     hours_remaining: int,
     *     started_at_utc: ?string,
     *     expires_at_utc: ?string,
     *     converted_at_utc: ?string,
     *     converted_order_no: ?string,
     *     converted_product: ?string
     * }
     */
    public static function getTrialStatus(int $studentId): array {
        if ($studentId <= 0) {
            return [
                'state'              => 'eligible',
                'can_start_trial'    => false,
                'days_remaining'     => 7,
                'hours_remaining'    => 168,
                'started_at_utc'     => null,
                'expires_at_utc'     => null,
                'converted_at_utc'   => null,
                'converted_order_no' => null,
                'converted_product'  => null,
            ];
        }

        // Check if student holds active full_cnm or all 5 programs in entitlements
        $repo = self::getEntitlementRepository();
        $hasFullCnm = $repo->hasAccess($studentId, AccessPolicy::PRODUCT_FULL_CNM);
        if (!$hasFullCnm) {
            $hasAllFive = $repo->hasAccess($studentId, AccessPolicy::PRODUCT_RECONNECT)
                && $repo->hasAccess($studentId, AccessPolicy::PRODUCT_REINFORCE)
                && $repo->hasAccess($studentId, AccessPolicy::PRODUCT_REFOCUS)
                && $repo->hasAccess($studentId, AccessPolicy::PRODUCT_REWIRE)
                && $repo->hasAccess($studentId, AccessPolicy::PRODUCT_RISE);
            if ($hasAllFive) {
                $hasFullCnm = true;
            }
        }

        if ($hasFullCnm) {
            return [
                'state'              => 'pro_full',
                'can_start_trial'    => false,
                'days_remaining'     => 0,
                'hours_remaining'    => 0,
                'started_at_utc'     => null,
                'expires_at_utc'     => null,
                'converted_at_utc'   => null,
                'converted_order_no' => null,
                'converted_product'  => null,
            ];
        }

        $meta = get_user_meta($studentId, self::META_TRIAL_STATE, true);
        if (empty($meta) || !is_array($meta)) {
            return [
                'state'              => 'eligible',
                'can_start_trial'    => true,
                'days_remaining'     => 7,
                'hours_remaining'    => 168,
                'started_at_utc'     => null,
                'expires_at_utc'     => null,
                'converted_at_utc'   => null,
                'converted_order_no' => null,
                'converted_product'  => null,
            ];
        }

        $startedAt = !empty($meta['started_at_utc']) ? (string) $meta['started_at_utc'] : null;
        $expiresAt = !empty($meta['expires_at_utc']) ? (string) $meta['expires_at_utc'] : null;
        $now = time();
        $expTime = $expiresAt ? strtotime($expiresAt . ' UTC') : 0;

        if ($expTime > $now) {
            $secsLeft = max(0, $expTime - $now);
            $daysLeft = (int) ceil($secsLeft / 86400);
            $hoursLeft = (int) ceil($secsLeft / 3600);

            return [
                'state'              => 'active',
                'can_start_trial'    => false,
                'days_remaining'     => $daysLeft,
                'hours_remaining'    => $hoursLeft,
                'started_at_utc'     => $startedAt,
                'expires_at_utc'     => $expiresAt,
                'converted_at_utc'   => $meta['converted_at_utc'] ?? null,
                'converted_order_no' => $meta['converted_order_no'] ?? null,
                'converted_product'  => $meta['converted_product'] ?? null,
            ];
        }

        return [
            'state'              => 'expired',
            'can_start_trial'    => false,
            'days_remaining'     => 0,
            'hours_remaining'    => 0,
            'started_at_utc'     => $startedAt,
            'expires_at_utc'     => $expiresAt,
            'converted_at_utc'   => $meta['converted_at_utc'] ?? null,
            'converted_order_no' => $meta['converted_order_no'] ?? null,
            'converted_product'  => $meta['converted_product'] ?? null,
        ];
    }

    /**
     * Start the 1-time 7-day free trial.
     * Enforces concurrency lock and rejects duplicate attempts with 409 Conflict.
     *
     * @param int $studentId
     * @param string $sourceSurface
     * @return array
     * @throws RuntimeException
     */
    public static function startSevenDayTrial(int $studentId, string $sourceSurface = 'upgrade_hub'): array {
        if ($studentId <= 0) {
            throw new RuntimeException('Invalid student ID for trial activation.', 400);
        }

        global $wpdb;
        $lockName = "cnm_trial_lock_{$studentId}";
        $lockAcquired = false;

        if ($wpdb !== null) {
            $lockAcquired = (bool) $wpdb->get_var($wpdb->prepare("SELECT GET_LOCK(%s, 5)", $lockName));
            if (!$lockAcquired) {
                throw new RuntimeException('Trial activation already in progress.', 409);
            }
        }

        try {
            $status = self::getTrialStatus($studentId);
            if ($status['state'] === 'pro_full') {
                throw new RuntimeException('Account already holds active Pro access.', 409);
            }
            if ($status['state'] === 'active' || $status['state'] === 'expired' || !$status['can_start_trial']) {
                throw new RuntimeException('7-day free trial has already been used on this account.', 409);
            }

            $nowUtc = gmdate('Y-m-d H:i:s');
            $expiresAtUtc = gmdate('Y-m-d H:i:s', time() + self::TRIAL_DURATION_SECONDS);

            $record = [
                'status'             => 'active',
                'started_at_utc'     => $nowUtc,
                'expires_at_utc'     => $expiresAtUtc,
                'activated_from'     => sanitize_key($sourceSurface),
                'action_id'          => 'trial_start_' . $studentId . '_' . time(),
                'converted_at_utc'   => null,
                'converted_order_no' => null,
                'converted_product'  => null,
            ];

            update_user_meta($studentId, self::META_TRIAL_STATE, $record);

            // Audit / Outbox event (non-fatal inside try/catch)
            try {
                if ($wpdb !== null) {
                    $json = wp_json_encode($record);
                    $wpdb->insert("{$wpdb->prefix}cnm_outbox_events", [
                        'event_uuid'   => wp_generate_uuid4(),
                        'action_id'    => $record['action_id'],
                        'student_id'   => $studentId,
                        'tool_type'    => 'commerce',
                        'tool_key'     => 'trial',
                        'event_type'   => 'free_trial_started',
                        'payload'      => $json,
                        'payload_hash' => hash('sha256', (string) $json),
                        'status'       => 'pending',
                        'attempts'     => 0,
                        'max_attempts' => 5,
                        'created_at'   => current_time('mysql'),
                        'updated_at'   => current_time('mysql'),
                    ]);
                }
            } catch (\Throwable $oe) {
                // Ignore non-fatal outbox insert
            }

            return self::getTrialStatus($studentId);
        } finally {
            if ($wpdb !== null && $lockAcquired) {
                $wpdb->query($wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lockName));
            }
        }
    }

    /**
     * Mark trial converted upon verified commercial admission.
     *
     * @param int $studentId
     * @param string $orderNumber
     * @param string $productCode
     * @return void
     */
    public static function markTrialConverted(int $studentId, string $orderNumber, string $productCode): void {
        if ($studentId <= 0) {
            return;
        }

        $meta = get_user_meta($studentId, self::META_TRIAL_STATE, true);
        if (is_array($meta) && !empty($meta)) {
            $meta['converted_at_utc'] = gmdate('Y-m-d H:i:s');
            $meta['converted_order_no'] = sanitize_text_field($orderNumber);
            $meta['converted_product'] = sanitize_key($productCode);
            update_user_meta($studentId, self::META_TRIAL_STATE, $meta);
        }
    }

    /**
     * Authoritative single source of truth for subtool tier evaluation.
     *
     * @param int $studentId
     * @param string $programCode
     * @param string $subtoolKey
     * @param bool $isWrite
     * @return array
     */
    public static function evaluateSubtoolAccess(int $studentId, string $programCode, string $subtoolKey, bool $isWrite = false): array {
        $normProgram = strtolower(trim($programCode));
        $normSubtool = strtolower(trim($subtoolKey));

        $recOffer = $normProgram . '_full';
        $bundleOffer = 'full_cnm_pro';

        // 1. Admin Override
        if ($studentId > 0) {
            if (user_can($studentId, 'manage_options') || (function_exists('current_user_can') && current_user_can('manage_options'))) {
                return [
                    'allowed'                => true,
                    'tier'                   => 'pro',
                    'is_read_only'           => false,
                    'can_start_trial'        => false,
                    'trial_days_remaining'   => 0,
                    'recommended_offer_code' => $recOffer,
                    'bundle_offer_code'      => $bundleOffer,
                ];
            }
        }

        // 2. Authoritative Database Entitlement (Paid/Admin grant)
        if ($studentId > 0) {
            $repo = self::getEntitlementRepository();
            if ($repo->hasAccess($studentId, $normProgram) || $repo->hasAccess($studentId, AccessPolicy::PRODUCT_FULL_CNM)) {
                return [
                    'allowed'                => true,
                    'tier'                   => 'pro',
                    'is_read_only'           => false,
                    'can_start_trial'        => false,
                    'trial_days_remaining'   => 0,
                    'recommended_offer_code' => $recOffer,
                    'bundle_offer_code'      => $bundleOffer,
                ];
            }
        }

        // 3. Always-Free Tools
        if (in_array($normSubtool, AccessPolicy::ALWAYS_FREE_SUBTOOLS, true)) {
            return [
                'allowed'                => true,
                'tier'                   => 'free',
                'is_read_only'           => false,
                'can_start_trial'        => false,
                'trial_days_remaining'   => 0,
                'recommended_offer_code' => $recOffer,
                'bundle_offer_code'      => $bundleOffer,
            ];
        }

        // 4. Trial State Evaluation
        $trial = self::getTrialStatus($studentId);
        $isTrialIncluded = in_array($normSubtool, AccessPolicy::TRIAL_INCLUDED_SUBTOOLS, true);

        if ($isTrialIncluded) {
            if ($trial['state'] === 'active') {
                // RISE Preview tools: exploratory preview is read-only during trial; tests/saving plans require Pro
                if (in_array($normSubtool, ['rise_home_preview', 'rise_exam_plan_preview'], true) && $isWrite) {
                    return [
                        'allowed'                => false,
                        'tier'                   => 'trial_active',
                        'is_read_only'           => true,
                        'can_start_trial'        => false,
                        'trial_days_remaining'   => $trial['days_remaining'],
                        'recommended_offer_code' => 'rise_full',
                        'bundle_offer_code'      => $bundleOffer,
                        'error_code'             => 'pro_upgrade_required',
                    ];
                }

                return [
                    'allowed'                => true,
                    'tier'                   => 'trial_active',
                    'is_read_only'           => false,
                    'can_start_trial'        => false,
                    'trial_days_remaining'   => $trial['days_remaining'],
                    'recommended_offer_code' => $recOffer,
                    'bundle_offer_code'      => $bundleOffer,
                ];
            }

            // Post-trial expired read-only guarantee for saved-progress tools
            $savedProgressTools = [
                'refocus_home',
                'rank_snapshot',
                'daily_missions',
                'focus_blocks',
                'progress_wins',
                'rewire_mvd',
                'reinforce_starter',
            ];

            if ($trial['state'] === 'expired' && in_array($normSubtool, $savedProgressTools, true)) {
                if (!$isWrite) {
                    return [
                        'allowed'                => true,
                        'tier'                   => 'trial_expired_readonly',
                        'is_read_only'           => true,
                        'can_start_trial'        => false,
                        'trial_days_remaining'   => 0,
                        'recommended_offer_code' => $recOffer,
                        'bundle_offer_code'      => $bundleOffer,
                    ];
                }

                return [
                    'allowed'                => false,
                    'tier'                   => 'trial_expired_readonly',
                    'is_read_only'           => true,
                    'can_start_trial'        => false,
                    'trial_days_remaining'   => 0,
                    'recommended_offer_code' => $recOffer,
                    'bundle_offer_code'      => $bundleOffer,
                    'error_code'             => 'trial_expired_upgrade_required',
                ];
            }
        }

        // 5. Default Pro-Locked
        return [
            'allowed'                => false,
            'tier'                   => 'pro_locked',
            'is_read_only'           => false,
            'can_start_trial'        => ($trial['state'] === 'eligible'),
            'trial_days_remaining'   => $trial['days_remaining'],
            'recommended_offer_code' => $recOffer,
            'bundle_offer_code'      => $bundleOffer,
            'error_code'             => 'entitlement_required',
        ];
    }

    /**
     * Check if a lesson is the 1st published starter lesson in a course.
     *
     * @param int $courseId
     * @param int $lessonId
     * @return bool
     */
    public static function isStarterReconnectLesson(int $courseId, int $lessonId): bool {
        if ($courseId <= 0 || $lessonId <= 0) {
            return false;
        }

        global $wpdb;
        if ($wpdb === null) {
            return ($lessonId === 1);
        }

        $table = "{$wpdb->prefix}cnm_course_lessons";
        $firstId = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$table} WHERE course_id = %d AND status = 'published' ORDER BY sort_order ASC, id ASC LIMIT 1",
            $courseId
        ));

        return ($firstId > 0 && $firstId === $lessonId);
    }

    /**
     * Check if a practice set is the starter practice set in REINFORCE.
     *
     * @param int $setId
     * @return bool
     */
    public static function isStarterReinforceSet(int $setId): bool {
        if ($setId <= 0) {
            return false;
        }

        global $wpdb;
        if ($wpdb instanceof \wpdb) {
            $p = $wpdb->prefix;
            $starterId = (int) $wpdb->get_var("
                SELECT l.id
                FROM {$p}cnm_course_lessons l
                INNER JOIN {$p}cnm_courses c ON c.id = l.course_id
                WHERE LOWER(c.product_code) = 'reinforce'
                  AND l.status = 'published'
                ORDER BY l.sort_order ASC, l.id ASC
                LIMIT 1
            ");
            if ($starterId > 0) {
                return ($setId === $starterId);
            }
        }

        return ($setId === 1);
    }
}

// Backward-compatible alias
if (!class_exists(\CNM\Dashboard\Commerce\StudentTrialService::class, false)) {
    class_alias(StudentTrialService::class, \CNM\Dashboard\Commerce\StudentTrialService::class);
}

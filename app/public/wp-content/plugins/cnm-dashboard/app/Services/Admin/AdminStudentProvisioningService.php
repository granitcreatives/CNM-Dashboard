<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Admin;

use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\EntitlementRepository;

/**
 * Student provisioning, permission synchronization, entitlement summarization,
 * academic metadata resolution, and omnibar course search extracted from AdminController.
 */
class AdminStudentProvisioningService
{
    public const CANONICAL_PROGRAMS = ['reconnect', 'reinforce', 'refocus', 'rewire', 'rise'];
    public const ALL_ENTITLEMENT_KEYS = ['reconnect', 'reinforce', 'refocus', 'rewire', 'rise', 'full_cnm'];

    private const FIXTURE_PREFIXES = [
        'demo_', 'test_', 'stud_', 'vcb_', 'p2_', 'rf_', 'rcx_', 'rw_', 'rise_', 'f2f3_',
        'mock_', 'wk_', 'sp_', 'sponsor_', 'qa_', 'fixture_', 'adm_nav_', 'tut_nav_',
        'crm_nav_', 'stu_nav_', 'par_nav_', 'audit_', 'ent_', 'tmp_', 'e2e_', 'bench_', 'exploit_',
        'cnm_scale_stu_',
    ];

    public static function isFixtureIdentity(int $userId, string $userLogin, string $userEmail): bool
    {
        if ($userId === 95 || $userId === 1) {
            return false;
        }

        $login = strtolower(trim($userLogin));
        $email = strtolower(trim($userEmail));

        foreach (self::FIXTURE_PREFIXES as $prefix) {
            if (str_starts_with($login, $prefix) || str_starts_with($email, $prefix)) {
                return true;
            }
        }

        if (str_contains($login, 'demo') || str_contains($login, 'test')) {
            return true;
        }

        foreach (['@example.com', '@test.', '.internal', '.local', '@invalid'] as $marker) {
            if (str_contains($email, $marker) || str_ends_with($email, $marker)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Resolve cached academic cohort metadata for a student user.
     *
     * @return array{class_label: string, exam_label: string, exam_stream: string}
     */
    public static function resolveStudentAcademicMetaForUser(int $userId): array
    {
        $rawClass = get_user_meta($userId, 'cnm_class', true);
        if ($rawClass === '' || $rawClass === null || $rawClass === false) {
            $rawClass = get_user_meta($userId, 'class_level', true);
        }

        $classStr = is_scalar($rawClass) ? trim((string) $rawClass) : '';
        $classLower = strtolower($classStr);
        $classLabel = match (true) {
            $classLower === '' || in_array($classLower, ['unset', 'n/a', 'na', 'none', 'null'], true) => 'Unset',
            in_array($classLower, ['11', 'class 11', '11th', 'xi'], true) => 'Class 11',
            in_array($classLower, ['12', 'class 12', '12th', 'xii'], true) => 'Class 12',
            in_array($classLower, ['dropper', '13', 'class 13', 'repeater', 'dropper / repeater'], true) => 'Dropper',
            in_array($classLower, ['9', 'class 9', '9th'], true) => 'Class 9',
            in_array($classLower, ['10', 'class 10', '10th'], true) => 'Class 10',
            default => sanitize_text_field($classStr),
        };

        $examSources = [
            get_user_meta($userId, 'cnm_dream_target', true),
            get_user_meta($userId, 'cnm_target_exam', true),
            get_user_meta($userId, 'target_exam', true),
        ];

        $examLabel = 'Unset';
        $streamCorpus = '';
        foreach ($examSources as $src) {
            $candidate = self::extractReadableExamLabel($src);
            if ($candidate !== '') {
                $streamCorpus .= ' ' . $candidate;
                if ($examLabel === 'Unset') {
                    $examLabel = $candidate;
                }
            }
        }

        $examStream = '';
        if (stripos($streamCorpus, 'neet') !== false) {
            $examStream = 'NEET';
        } elseif (stripos($streamCorpus, 'jee') !== false) {
            $examStream = 'JEE';
        }

        return [
            'class_label' => $classLabel,
            'exam_label'  => $examLabel,
            'exam_stream' => $examStream,
        ];
    }

    public static function extractReadableExamLabel(mixed $rawValue): string
    {
        if ($rawValue === null || $rawValue === false || $rawValue === '') {
            return '';
        }

        $data = $rawValue;
        if (is_string($rawValue)) {
            $trimmed = trim($rawValue);
            if ($trimmed === '') {
                return '';
            }
            if ($trimmed[0] === '{' || $trimmed[0] === '[') {
                $decoded = json_decode($trimmed, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    $data = $decoded;
                }
            }
        }

        $extracted = '';
        if (is_array($data)) {
            foreach (['exam_label', 'target_exam', 'exam', 'stream', 'goal', 'title', 'name'] as $key) {
                if (!empty($data[$key]) && is_scalar($data[$key])) {
                    $extracted = trim((string) $data[$key]);
                    break;
                }
            }
            $year = '';
            foreach (['year', 'target_year', 'exam_year'] as $yKey) {
                if (!empty($data[$yKey]) && is_scalar($data[$yKey])) {
                    $year = trim((string) $data[$yKey]);
                    break;
                }
            }
            if ($extracted !== '' && $year !== '' && !str_contains($extracted, $year)) {
                $extracted .= ' ' . $year;
            }
        } elseif (is_scalar($data)) {
            $extracted = trim((string) $data);
        }

        if ($extracted === '') {
            return '';
        }

        $lower = strtolower($extracted);
        if (in_array($lower, ['unset', 'n/a', 'na', 'none', 'null'], true)) {
            return '';
        }
        if ($lower === 'neet') {
            return 'NEET';
        }
        if ($lower === 'neet ug' || $lower === 'neet_ug') {
            return 'NEET UG';
        }
        if ($lower === 'jee') {
            return 'JEE';
        }
        if (in_array($lower, ['jee main & advanced', 'jee_main_advanced', 'jee main and advanced'], true)) {
            return 'JEE Main & Advanced';
        }

        return sanitize_text_field($extracted);
    }

    /**
     * Evaluate batched entitlement rows for a student.
     *
     * @param array<int, object> $studentEntRows
     * @return array{entitlements: array<string, array<string, mixed>>, active_program_count: int}
     */
    public static function buildEntitlementSummaryForStudent(
        int $studentId,
        array $studentEntRows,
        string $nowUtc,
        int $nowUtcTs,
        ?EntitlementRepository $verifyRepo = null
    ): array {
        $isValidActiveRow = static function (object $row) use ($nowUtc): bool {
            if (($row->status ?? '') !== 'active') {
                return false;
            }
            $startsAt = (string) ($row->starts_at ?? '');
            if ($startsAt === '' || $startsAt > $nowUtc) {
                return false;
            }
            if ((int) ($row->is_unlimited ?? 0) === 1) {
                return true;
            }
            $expiresAt = (string) ($row->expires_at ?? '');
            return $expiresAt !== '' && $expiresAt >= $nowUtc;
        };

        $isExpiredRow = static function (object $row) use ($nowUtc): bool {
            $status = (string) ($row->status ?? '');
            if ($status === 'expired') {
                return true;
            }
            if ($status === 'active' && (int) ($row->is_unlimited ?? 0) === 0) {
                $expiresAt = (string) ($row->expires_at ?? '');
                return $expiresAt !== '' && $expiresAt < $nowUtc;
            }
            return false;
        };

        $pickBestActive = static function (array $candidates): ?object {
            $best = null;
            foreach ($candidates as $cand) {
                if ((int) ($cand->is_unlimited ?? 0) === 1) {
                    return $cand;
                }
                if ($best === null || (string) ($cand->expires_at ?? '') > (string) ($best->expires_at ?? '')) {
                    $best = $cand;
                }
            }
            return $best;
        };

        $activeByProduct = [];
        $expiredByProduct = [];
        foreach ($studentEntRows as $row) {
            $prod = strtolower((string) ($row->product_code ?? ''));
            if ($prod === '') {
                continue;
            }
            if ($isValidActiveRow($row)) {
                $activeByProduct[$prod][] = $row;
            } elseif ($isExpiredRow($row) && !isset($expiredByProduct[$prod])) {
                $expiredByProduct[$prod] = $row;
            }
        }

        $bestFullActive = $pickBestActive($activeByProduct['full_cnm'] ?? []);
        $latestFullExpired = $expiredByProduct['full_cnm'] ?? null;

        $entitlements = [];
        foreach (self::ALL_ENTITLEMENT_KEYS as $prod) {
            $bestDirect = $pickBestActive($activeByProduct[$prod] ?? []);
            if ($prod === 'full_cnm') {
                $effectiveRow = $bestDirect;
            } elseif ($bestDirect !== null && (int) ($bestDirect->is_unlimited ?? 0) === 1) {
                $effectiveRow = $bestDirect;
            } elseif ($bestFullActive !== null && (int) ($bestFullActive->is_unlimited ?? 0) === 1) {
                $effectiveRow = $bestFullActive;
            } elseif ($bestDirect !== null && $bestFullActive !== null) {
                $effectiveRow = ((string) ($bestDirect->expires_at ?? '') >= (string) ($bestFullActive->expires_at ?? ''))
                    ? $bestDirect
                    : $bestFullActive;
            } else {
                $effectiveRow = $bestDirect ?? $bestFullActive;
            }

            $isActive = $verifyRepo !== null
                ? $verifyRepo->hasAccess($studentId, $prod)
                : ($effectiveRow !== null);

            if ($isActive) {
                $isUnlimited = $effectiveRow ? ((int) ($effectiveRow->is_unlimited ?? 0) === 1) : false;
                $expiresAt = (!$isUnlimited && $effectiveRow && !empty($effectiveRow->expires_at))
                    ? (string) $effectiveRow->expires_at
                    : null;
                $source = $effectiveRow ? (string) ($effectiveRow->source ?? 'admin_grant') : 'admin_grant';
                $expTs = $expiresAt !== null ? strtotime($expiresAt . ' UTC') : false;
                $expiringSoon = (!$isUnlimited && $expTs !== false && ($expTs - $nowUtcTs) >= 0 && ($expTs - $nowUtcTs) <= (14 * 86400));
                $expiresLabel = $isUnlimited
                    ? 'Unlimited'
                    : ($expTs !== false ? 'Exp ' . wp_date('M j, Y', $expTs) : '');

                $entitlements[$prod] = [
                    'active'        => true,
                    'is_unlimited'  => $isUnlimited,
                    'expires_at'    => $expiresAt,
                    'expires_label' => $expiresLabel,
                    'source'        => $source,
                    'expiring_soon' => $expiringSoon,
                    'is_expired'    => false,
                ];
            } else {
                $expRow = $expiredByProduct[$prod] ?? ($prod !== 'full_cnm' ? $latestFullExpired : null);
                $isExpired = ($expRow !== null);
                $entitlements[$prod] = [
                    'active'        => false,
                    'is_unlimited'  => false,
                    'expires_at'    => ($expRow && !empty($expRow->expires_at)) ? (string) $expRow->expires_at : null,
                    'expires_label' => $isExpired ? 'Expired' : '',
                    'source'        => $expRow ? (string) ($expRow->source ?? '') : '',
                    'expiring_soon' => false,
                    'is_expired'    => $isExpired,
                ];
            }
        }

        $activeProgramCount = 0;
        foreach (self::CANONICAL_PROGRAMS as $canonProd) {
            if (!empty($entitlements[$canonProd]['active'])) {
                $activeProgramCount++;
            }
        }

        return [
            'entitlements'         => $entitlements,
            'active_program_count' => $activeProgramCount,
        ];
    }

    /**
     * Search real/matching courses for the Admin OS command palette omnibar.
     *
     * @param array<string, bool> $existingTables
     * @return array<int, array<string, mixed>>
     */
    public function searchOmnibarCourses(\wpdb $wpdb, array $existingTables, string $q, int $exactId): array
    {
        $tableCourses = $wpdb->prefix . 'cnm_courses';
        if (!isset($existingTables[$tableCourses])) {
            return [];
        }

        $coursesPayload = [];
        try {
            if ($q === '') {
                $rawCourseRows = $wpdb->get_results(
                    "SELECT id, title, slug, product_code, status, is_test_fixture
                     FROM {$tableCourses}
                     WHERE is_test_fixture = 0
                     ORDER BY CASE WHEN status = 'published' THEN 0 ELSE 1 END, sort_order ASC, id DESC
                     LIMIT 40",
                    ARRAY_A
                ) ?: [];
                $courseRows = [];
                foreach ($rawCourseRows as $cr) {
                    if (CourseRepository::isFixtureLikeCourseRow($cr)) {
                        continue;
                    }
                    $courseRows[] = $cr;
                    if (count($courseRows) >= 4) {
                        break;
                    }
                }
            } else {
                $likeQ = '%' . $wpdb->esc_like($q) . '%';
                if ($exactId > 0) {
                    $courseRows = $wpdb->get_results($wpdb->prepare(
                        "SELECT id, title, slug, product_code, status, is_test_fixture
                         FROM {$tableCourses}
                         WHERE id = %d OR title LIKE %s OR slug LIKE %s
                         ORDER BY is_test_fixture ASC, CASE WHEN id = %d THEN 0 ELSE 1 END, CASE WHEN status = 'published' THEN 0 ELSE 1 END, id DESC
                         LIMIT 6",
                        $exactId,
                        $likeQ,
                        $likeQ,
                        $exactId
                    ), ARRAY_A) ?: [];
                } else {
                    $courseRows = $wpdb->get_results($wpdb->prepare(
                        "SELECT id, title, slug, product_code, status, is_test_fixture
                         FROM {$tableCourses}
                         WHERE title LIKE %s OR slug LIKE %s
                         ORDER BY is_test_fixture ASC, CASE WHEN status = 'published' THEN 0 ELSE 1 END, id DESC
                         LIMIT 6",
                        $likeQ,
                        $likeQ
                    ), ARRAY_A) ?: [];
                }
            }

            foreach ($courseRows as $c) {
                $cid = (int) ($c['id'] ?? 0);
                $prodLower = strtolower((string) ($c['product_code'] ?? ''));
                $coursesPayload[] = [
                    'id'             => $cid,
                    'title'          => (string) ($c['title'] ?? ''),
                    'slug'           => (string) ($c['slug'] ?? ''),
                    'product_code'   => strtoupper($prodLower),
                    'status'         => (string) ($c['status'] ?? 'draft'),
                    'is_fixture'     => CourseRepository::isFixtureLikeCourseRow($c),
                    'curriculum_url' => home_url('/admin/courses?search=' . rawurlencode('#' . $cid)),
                    'studio_url'     => $prodLower === 'reconnect'
                        ? home_url('/admin/reconnect-authoring')
                        : home_url('/admin/courses'),
                ];
            }
        } catch (\Throwable $e) {
            return [];
        }

        return $coursesPayload;
    }

    /**
     * Validate input, create a new student WordPress account, store academic meta, and grant initial entitlements.
     *
     * @param array<string, mixed> $post
     * @return array{ok: bool, error?: string, name?: string, user_id?: int}
     */
    public function provisionStudent(array $post, int $actorId): array
    {
        $name = isset($post['name']) ? sanitize_text_field(wp_unslash((string) $post['name'])) : '';
        $email = isset($post['email']) ? sanitize_email(wp_unslash((string) $post['email'])) : '';
        $password = isset($post['password']) ? (string) wp_unslash($post['password']) : '';

        if ($name === '' || $email === '' || $password === '') {
            return ['ok' => false, 'error' => 'Name, email and password are required fields.'];
        }
        if (strlen($name) < 2 || strlen($name) > 100) {
            return ['ok' => false, 'error' => 'Full Name must be between 2 and 100 characters.'];
        }
        if (!preg_match('/^[a-zA-Z\s\-\'\.]+$/', $name)) {
            return ['ok' => false, 'error' => 'Full Name can only contain letters, spaces, hyphens, periods, and apostrophes.'];
        }
        if (!is_email($email)) {
            return ['ok' => false, 'error' => 'Please enter a valid email address.'];
        }
        if (email_exists($email)) {
            return ['ok' => false, 'error' => 'User with this email already exists.'];
        }
        if (strlen($password) < 8) {
            return ['ok' => false, 'error' => 'Password must be at least 8 characters long.'];
        }

        $programs = $this->resolveProvisioningPrograms($post);
        if (!$programs['ok']) {
            return ['ok' => false, 'error' => $programs['error']];
        }

        $durationType = isset($post['duration_type']) ? sanitize_text_field(wp_unslash((string) $post['duration_type'])) : '';
        $expiresAt = !empty($post['expires_at']) ? sanitize_text_field(wp_unslash((string) $post['expires_at'])) : '';
        if ($durationType === '') {
            return ['ok' => false, 'error' => 'Explicit duration choice (Lifetime/Unlimited or Finite Expiry) is required for student provisioning.'];
        }
        if ($durationType === 'finite') {
            if ($expiresAt === '') {
                return ['ok' => false, 'error' => 'Finite access requires an explicit expiration date.'];
            }
            $ts = strtotime($expiresAt);
            if ($ts === false || $ts <= time()) {
                return ['ok' => false, 'error' => 'Expiration date must be a valid future date.'];
            }
            $isUnlimited = false;
            $normalizedExpiry = gmdate('Y-m-d H:i:s', $ts);
        } elseif ($durationType === 'unlimited') {
            $isUnlimited = true;
            $normalizedExpiry = null;
        } else {
            return ['ok' => false, 'error' => 'Invalid duration choice selected.'];
        }

        $username = $this->generateUniqueUsername($email);
        $userId = wp_insert_user([
            'user_login'   => $username,
            'user_email'   => $email,
            'display_name' => $name,
            'user_pass'    => $password,
            'role'         => 'student',
        ]);
        if (is_wp_error($userId)) {
            error_log('[CNM AdminController::createStudent] ' . $userId->get_error_message());
            return ['ok' => false, 'error' => 'Unable to create student user account. Please verify the submitted details and try again.'];
        }

        $this->saveProvisionedStudentAcademicMeta((int) $userId, $post);

        $entitlementRepo = cnm_app(EntitlementRepository::class) ?: new EntitlementRepository();
        $grantOpts = [
            'source'       => 'admin_grant',
            'is_unlimited' => $isUnlimited,
            'actor_id'     => $actorId,
            'reason'       => 'Initial student provisioning',
        ];
        if (!$isUnlimited) {
            $grantOpts['expires_at'] = $normalizedExpiry;
        }

        $flags = $programs['flags'];
        $acquiredLock = $entitlementRepo->acquireLock((int) $userId, 5);
        $entitlementRepo->beginTransaction();
        try {
            foreach (['full_cnm', 'reconnect', 'reinforce', 'refocus', 'rewire', 'rise'] as $prodKey) {
                if (!empty($flags[$prodKey])) {
                    $entitlementRepo->grantEntitlement((int) $userId, $prodKey, $grantOpts);
                }
            }
            $entitlementRepo->commitTransaction();
        } catch (\Throwable $e) {
            $entitlementRepo->rollbackTransaction();
            error_log('[CNM AdminController::createStudent] ' . $e->getMessage());
            return ['ok' => false, 'error' => 'Failed to assign student entitlements. Please verify duration terms and try again.'];
        } finally {
            $entitlementRepo->releaseLock($acquiredLock);
        }

        foreach ($flags as $prodKey => $val) {
            update_user_meta((int) $userId, 'cnm_access_' . $prodKey, $val);
        }
        AdminOverviewService::invalidateAllCaches();

        return ['ok' => true, 'name' => $name, 'user_id' => (int) $userId];
    }

    /**
     * Update student permissions, disabled state, and optional password from `/admin/permissions` POST payload.
     *
     * @param array<string, mixed> $post
     * @return array{ok: bool, error?: string}
     */
    public function updateStudentPermissionsFromRequest(int $studentId, array $post, int $actorId): array
    {
        $newPassword = isset($post['new_password']) ? (string) wp_unslash($post['new_password']) : '';
        if ($newPassword !== '' && strlen($newPassword) < 8) {
            return ['ok' => false, 'error' => 'New password must be at least 8 characters long.'];
        }

        $options = [];
        $defaultDuration = isset($post['default_duration_type']) ? sanitize_text_field(wp_unslash((string) $post['default_duration_type'])) : '';
        $defaultExpires = !empty($post['default_expires_at']) ? sanitize_text_field(wp_unslash((string) $post['default_expires_at'])) : '';

        foreach (['rewire', 'refocus', 'rise', 'reconnect', 'reinforce', 'full_cnm'] as $prod) {
            $prodDuration = isset($post["access_{$prod}_duration_type"]) ? sanitize_text_field(wp_unslash((string) $post["access_{$prod}_duration_type"])) : $defaultDuration;
            $prodExpires = !empty($post["access_{$prod}_expires_at"]) ? sanitize_text_field(wp_unslash((string) $post["access_{$prod}_expires_at"])) : $defaultExpires;

            if ($prodDuration === 'unlimited' || (isset($post["access_{$prod}_is_unlimited"]) && $post["access_{$prod}_is_unlimited"] === '1')) {
                $options[$prod] = ['duration_type' => 'unlimited', 'is_unlimited' => true, 'expires_at' => null];
            } elseif ($prodDuration === 'finite' || ($prodExpires !== '' && $prodDuration !== 'preserve')) {
                $options[$prod] = ['duration_type' => 'finite', 'is_unlimited' => false, 'expires_at' => sanitize_text_field($prodExpires)];
            } else {
                $options[$prod] = ['duration_type' => 'preserve'];
            }
        }

        try {
            $this->syncStudentPermissions($studentId, [
                'rewire'    => isset($post['access_rewire']) ? 1 : 0,
                'refocus'   => isset($post['access_refocus']) ? 1 : 0,
                'rise'      => isset($post['access_rise']) ? 1 : 0,
                'reconnect' => isset($post['access_reconnect']) ? 1 : 0,
                'reinforce' => isset($post['access_reinforce']) ? 1 : 0,
                'full_cnm'  => isset($post['access_full_cnm']) ? 1 : 0,
            ], $actorId, $options);

            $disabled = isset($post['account_disabled']) ? 1 : 0;
            update_user_meta($studentId, 'cnm_account_disabled', $disabled);
            if ($disabled && class_exists('\WP_Session_Tokens')) {
                \WP_Session_Tokens::get_instance($studentId)->destroy_all();
            }

            if ($newPassword !== '') {
                wp_set_password($newPassword, $studentId);
            }
            AdminOverviewService::invalidateAllCaches();
            return ['ok' => true];
        } catch (\Throwable $e) {
            error_log('[CNM AdminController::updatePermissions] ' . $e->getMessage());
            $safeErrorMsg = 'Unable to update student permissions. Please verify the selected access terms and try again.';
            if ($e instanceof \InvalidArgumentException) {
                $msgLower = strtolower($e->getMessage());
                if (str_contains($msgLower, 'duration') || str_contains($msgLower, 'expires_at') || str_contains($msgLower, 'unlimited')) {
                    $safeErrorMsg = 'Explicit duration terms (Unlimited or Finite future expiry date) are required when granting new program access.';
                } elseif (str_contains($msgLower, 'later than') || str_contains($msgLower, 'invalid date')) {
                    $safeErrorMsg = 'Expiration date must be a valid future date.';
                } elseif (str_contains($msgLower, 'capability') || str_contains($msgLower, 'authorized')) {
                    $safeErrorMsg = 'Administrator privileges are required to modify student permissions.';
                }
            }
            return ['ok' => false, 'error' => $safeErrorMsg];
        }
    }

    /**
     * Synchronize student permissions between legacy usermeta and authoritative entitlements.
     *
     * @param array<string, mixed> $permissions
     * @param array<string, mixed> $options
     * @return array<string, int>
     */
    public function syncStudentPermissions(int $studentId, array $permissions, int $actorId = 0, array $options = []): array
    {
        if ($studentId <= 0) {
            return [];
        }

        $actorId = $actorId ?: get_current_user_id();
        if ($actorId <= 0 || !user_can($actorId, 'manage_options')) {
            throw new \InvalidArgumentException("Actor {$actorId} lacks administrative capability (manage_options).");
        }

        $entitlementRepo = cnm_app(EntitlementRepository::class) ?: new EntitlementRepository();
        $rewire = !empty($permissions['rewire']) ? 1 : 0;
        $refocus = !empty($permissions['refocus']) ? 1 : 0;
        $rise = !empty($permissions['rise']) ? 1 : 0;
        $reconnect = !empty($permissions['reconnect']) ? 1 : 0;
        $reinforce = !empty($permissions['reinforce']) ? 1 : 0;
        $full = ($rewire && $refocus && $rise && $reconnect && $reinforce && !empty($permissions['full_cnm'])) ? 1 : 0;

        $targetMap = [
            'rewire'    => $rewire,
            'refocus'   => $refocus,
            'rise'      => $rise,
            'reconnect' => $reconnect,
            'reinforce' => $reinforce,
            'full_cnm'  => $full,
        ];

        $acquiredLock = $entitlementRepo->acquireLock($studentId, 5);
        $entitlementRepo->beginTransaction();
        try {
            $existingEntitlements = $entitlementRepo->getEntitlements($studentId);
            foreach ($targetMap as $product => $targetActive) {
                $this->applyProductPermissionDelta($entitlementRepo, $studentId, $actorId, $product, $targetActive, $existingEntitlements, $options);
                update_user_meta($studentId, 'cnm_access_' . $product, $entitlementRepo->hasAccess($studentId, $product) ? 1 : 0);
            }
            $entitlementRepo->commitTransaction();
        } catch (\Throwable $e) {
            $entitlementRepo->rollbackTransaction();
            throw $e;
        } finally {
            $entitlementRepo->releaseLock($acquiredLock);
        }

        AdminOverviewService::invalidateAllCaches();

        $out = [];
        foreach (array_keys($targetMap) as $prodKey) {
            $out[$prodKey] = $entitlementRepo->hasAccess($studentId, $prodKey) ? 1 : 0;
        }
        return $out;
    }

    /**
     * @param array<int, array<string, mixed>> $existingEntitlements
     * @param array<string, mixed>             $options
     */
    private function applyProductPermissionDelta(
        EntitlementRepository $entitlementRepo,
        int $studentId,
        int $actorId,
        string $product,
        int $targetActive,
        array $existingEntitlements,
        array $options
    ): void {
        $directActive = null;
        $directRevoked = null;
        foreach ($existingEntitlements as $ent) {
            if (($ent['product_code'] ?? '') !== $product) {
                continue;
            }
            if (($ent['status'] ?? '') === 'active') {
                $directActive = $ent;
            } elseif (in_array($ent['status'] ?? '', ['revoked', 'suspended'], true)) {
                $directRevoked = $ent;
            }
        }

        $productOpts = $options[$product] ?? $options ?? [];
        $durationType = $productOpts['duration_type'] ?? '';
        $hasDeliberateChange = ($durationType === 'unlimited' || $durationType === 'finite')
            || ($durationType !== 'preserve' && (isset($productOpts['is_unlimited']) || !empty($productOpts['expires_at'])));

        if ($targetActive && !$directActive) {
            if ($directRevoked) {
                $entitlementRepo->reinstateEntitlement(
                    $studentId,
                    $product,
                    $actorId,
                    "Admin reinstated {$product} via switchboard",
                    ['source' => $directRevoked['source'] ?? 'admin_grant']
                );
                if ($hasDeliberateChange) {
                    $amendTerms = [];
                    if (isset($productOpts['is_unlimited'])) {
                        $amendTerms['is_unlimited'] = (bool) $productOpts['is_unlimited'];
                    }
                    if (!empty($productOpts['expires_at'])) {
                        $amendTerms['expires_at'] = $productOpts['expires_at'];
                    }
                    $entitlementRepo->amendEntitlement($studentId, $product, $amendTerms, $actorId, 'Admin updated terms upon reinstatement');
                }
                return;
            }

            if ($durationType === 'preserve' || (!isset($productOpts['is_unlimited']) && empty($productOpts['expires_at']))) {
                throw new \InvalidArgumentException("Explicit duration choice (finite with valid expiry or unlimited) is required when granting access to {$product}.");
            }
            $isUnlimited = !empty($productOpts['is_unlimited']);
            $expiresAt = !empty($productOpts['expires_at']) ? $productOpts['expires_at'] : null;
            if (!$isUnlimited && empty($expiresAt)) {
                throw new \InvalidArgumentException("Finite grant for {$product} requires an explicit expires_at.");
            }
            $grantData = [
                'source'       => 'admin_grant',
                'is_unlimited' => $isUnlimited,
                'actor_id'     => $actorId,
                'reason'       => "Admin granted {$product} via switchboard",
            ];
            if (!$isUnlimited) {
                $grantData['expires_at'] = $expiresAt;
            }
            if (!empty($productOpts['starts_at'])) {
                $grantData['starts_at'] = $productOpts['starts_at'];
            }
            $entitlementRepo->grantEntitlement($studentId, $product, $grantData);
        } elseif (!$targetActive && $directActive) {
            $entitlementRepo->revokeEntitlement($studentId, $product, $actorId, "Admin revoked {$product} via switchboard");
        } elseif ($targetActive && $directActive && $hasDeliberateChange) {
            $amendTerms = [];
            if (!empty($productOpts['is_unlimited'])) {
                $amendTerms['is_unlimited'] = true;
                $amendTerms['expires_at'] = null;
            } elseif (!empty($productOpts['expires_at'])) {
                $amendTerms['is_unlimited'] = false;
                $amendTerms['expires_at'] = $productOpts['expires_at'];
            }
            if (!empty($amendTerms)) {
                $entitlementRepo->amendEntitlement($studentId, $product, $amendTerms, $actorId, 'Admin updated terms via switchboard');
            }
        }
    }

    /**
     * @param array<string, mixed> $post
     * @return array{ok: bool, error?: string, flags?: array<string, int>}
     */
    private function resolveProvisioningPrograms(array $post): array
    {
        $postedPrograms = (isset($post['access_programs']) && is_array($post['access_programs']))
            ? array_values(array_intersect(
                array_map('sanitize_key', wp_unslash($post['access_programs'])),
                self::ALL_ENTITLEMENT_KEYS
            ))
            : [];
        $legacyLevel = isset($post['access_level']) ? sanitize_key(wp_unslash((string) $post['access_level'])) : '';

        if (!empty($postedPrograms)) {
            $hasFull = in_array('full_cnm', $postedPrograms, true)
                || count(array_intersect(self::CANONICAL_PROGRAMS, $postedPrograms)) === 5;
            $flags = [
                'reconnect' => ($hasFull || in_array('reconnect', $postedPrograms, true)) ? 1 : 0,
                'reinforce' => ($hasFull || in_array('reinforce', $postedPrograms, true)) ? 1 : 0,
                'refocus'   => ($hasFull || in_array('refocus', $postedPrograms, true)) ? 1 : 0,
                'rewire'    => ($hasFull || in_array('rewire', $postedPrograms, true)) ? 1 : 0,
                'rise'      => ($hasFull || in_array('rise', $postedPrograms, true)) ? 1 : 0,
            ];
            $flags['full_cnm'] = ($flags['reconnect'] && $flags['reinforce'] && $flags['refocus'] && $flags['rewire'] && $flags['rise']) ? 1 : 0;
        } elseif ($legacyLevel !== '' && in_array($legacyLevel, ['rewire', 'refocus', 'rise', 'reconnect', 'reinforce', 'full', 'full_cnm'], true)) {
            $full = ($legacyLevel === 'full' || $legacyLevel === 'full_cnm') ? 1 : 0;
            $flags = [
                'reconnect' => ($legacyLevel === 'reconnect' || $full) ? 1 : 0,
                'reinforce' => ($legacyLevel === 'reinforce' || $full) ? 1 : 0,
                'refocus'   => ($legacyLevel === 'refocus' || $full) ? 1 : 0,
                'rewire'    => ($legacyLevel === 'rewire' || $full) ? 1 : 0,
                'rise'      => ($legacyLevel === 'rise' || $full) ? 1 : 0,
                'full_cnm'  => $full,
            ];
        } else {
            return ['ok' => false, 'error' => 'Please select at least one program entitlement for student provisioning.'];
        }

        if (!$flags['reconnect'] && !$flags['reinforce'] && !$flags['refocus'] && !$flags['rewire'] && !$flags['rise']) {
            return ['ok' => false, 'error' => 'Please select at least one program entitlement for student provisioning.'];
        }

        return ['ok' => true, 'flags' => $flags];
    }

    private function generateUniqueUsername(string $email): string
    {
        $username = sanitize_user((string) current(explode('@', $email)));
        if ($username === '' || username_exists($username)) {
            $base = $username !== '' ? $username : 'student';
            $username = $base . '_' . wp_rand(100, 999);
            while (username_exists($username)) {
                $username = $base . '_' . wp_rand(1000, 9999);
            }
        }
        return $username;
    }

    /**
     * @param array<string, mixed> $post
     */
    private function saveProvisionedStudentAcademicMeta(int $userId, array $post): void
    {
        $rawPhone = isset($post['phone']) ? trim(sanitize_text_field(wp_unslash((string) $post['phone']))) : '';
        if ($rawPhone !== '') {
            update_user_meta($userId, 'cnm_mobile_number', $rawPhone);
        }

        $rawTargetExam = isset($post['target_exam']) ? trim(sanitize_text_field(wp_unslash((string) $post['target_exam']))) : '';
        if ($rawTargetExam !== '' && !in_array(strtolower($rawTargetExam), ['unset', 'none', 'n/a'], true)) {
            $canonicalStream = stripos($rawTargetExam, 'neet') !== false
                ? 'NEET'
                : (stripos($rawTargetExam, 'jee') !== false ? 'JEE' : $rawTargetExam);
            update_user_meta($userId, 'cnm_target_exam', $canonicalStream);
            update_user_meta($userId, 'cnm_dream_target', $rawTargetExam);
        }

        $rawClassLevel = isset($post['class_level']) ? trim(sanitize_text_field(wp_unslash((string) $post['class_level']))) : '';
        if ($rawClassLevel !== '' && !in_array(strtolower($rawClassLevel), ['unset', 'none', 'n/a'], true)) {
            $clLower = strtolower($rawClassLevel);
            $normalizedClass = match (true) {
                in_array($clLower, ['11', 'class 11', '11th'], true) => '11',
                in_array($clLower, ['12', 'class 12', '12th'], true) => '12',
                in_array($clLower, ['dropper', '13', 'class 13', 'repeater', 'dropper / repeater'], true) => 'Dropper',
                default => $rawClassLevel,
            };
            update_user_meta($userId, 'cnm_class', $normalizedClass);
        }
    }
}

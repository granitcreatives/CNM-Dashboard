<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Services;

use InvalidArgumentException;
use RuntimeException;
use WP_Error;

/**
 * Service for Student Profile & Account Hub.
 *
 * Enforces:
 * - Strict Admission Lock (target_exam, target_year, academic_class are immutable by student).
 * - Mobile uniqueness and Indian mobile format validation.
 * - Single-owner boundaries: persistence is strictly wp_users / wp_usermeta ONLY.
 * - ZERO writes to wp_cnm_universal_tool_states.
 */
class StudentAccountService
{
    /**
     * Update student profile fields with strict validation and admission locking.
     *
     * @param int $studentId
     * @param array $payload
     * @return array
     * @throws InvalidArgumentException
     */
    public function updateProfile(int $studentId, array $payload): array
    {
        if ($studentId <= 0) {
            throw new InvalidArgumentException('Valid student ID required.', 400);
        }

        // 1. Strict Admission Lock: strip cohort/admission keys
        unset(
            $payload['target_exam'],
            $payload['cnm_target_exam'],
            $payload['exam_type'],
            $payload['target_year'],
            $payload['cnm_target_year'],
            $payload['class'],
            $payload['cnm_class'],
            $payload['academic_class'],
            $payload['cnm_academic_class']
        );

        // 2. Display Name (2..80 characters)
        if (isset($payload['display_name'])) {
            $displayName = sanitize_text_field(trim((string) $payload['display_name']));
            $len = mb_strlen($displayName);
            if ($len < 2 || $len > 80) {
                throw new InvalidArgumentException('Display name must be between 2 and 80 characters.', 422);
            }
            wp_update_user([
                'ID'           => $studentId,
                'display_name' => $displayName,
            ]);
        }

        // 3. Nickname (<= 40 characters)
        if (isset($payload['nickname'])) {
            $nickname = sanitize_text_field(trim((string) $payload['nickname']));
            if (mb_strlen($nickname) > 40) {
                throw new InvalidArgumentException('Nickname must be 40 characters or fewer.', 422);
            }
            update_user_meta($studentId, 'cnm_nickname', $nickname);
            update_user_meta($studentId, 'nickname', $nickname);
        }

        // 4. Avatar Theme (gold|cyan|emerald|violet|rose)
        if (isset($payload['avatar_theme'])) {
            $avatarTheme = sanitize_text_field(trim((string) $payload['avatar_theme']));
            if (!in_array($avatarTheme, ['gold', 'cyan', 'emerald', 'violet', 'rose'], true)) {
                $avatarTheme = 'gold';
            }
            update_user_meta($studentId, 'cnm_avatar_theme', $avatarTheme);
        }

        // 5. Bio / Study Motto (<= 140 characters)
        if (isset($payload['bio_motto'])) {
            $bioMotto = sanitize_text_field(trim((string) $payload['bio_motto']));
            if (mb_strlen($bioMotto) > 140) {
                throw new InvalidArgumentException('Study motto must be 140 characters or fewer.', 422);
            }
            update_user_meta($studentId, 'cnm_bio_motto', $bioMotto);
        }

        // 6. City / State (<= 80 characters)
        if (isset($payload['city_state'])) {
            $cityState = sanitize_text_field(trim((string) $payload['city_state']));
            if (mb_strlen($cityState) > 80) {
                throw new InvalidArgumentException('City/State must be 80 characters or fewer.', 422);
            }
            update_user_meta($studentId, 'cnm_city_state', $cityState);
        }

        // 7. Mobile Number (10-digit Indian mobile, uniqueness check)
        if (isset($payload['mobile'])) {
            $rawMobile = trim((string) $payload['mobile']);
            if ($rawMobile !== '') {
                $cleanMobile = preg_replace('/\s+/', '', $rawMobile);
                if (function_exists('cnm_is_valid_indian_mobile')) {
                    if (!cnm_is_valid_indian_mobile($cleanMobile)) {
                        throw new InvalidArgumentException('Please enter a valid 10-digit Indian mobile number.', 422);
                    }
                } elseif (!preg_match('/^[6-9][0-9]{9}$/', $cleanMobile)) {
                    throw new InvalidArgumentException('Please enter a valid 10-digit Indian mobile number.', 422);
                }

                global $wpdb;
                $existingUserWithMobile = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = 'cnm_mobile_number' AND meta_value = %s AND user_id != %d LIMIT 1",
                    $cleanMobile,
                    $studentId
                ));
                if ($existingUserWithMobile > 0) {
                    throw new InvalidArgumentException('This mobile number is already registered to another account.', 422);
                }

                update_user_meta($studentId, 'cnm_mobile_number', $cleanMobile);
            }
        }

        // 8. Dream Target (dream_college, target_air)
        if (isset($payload['dream_college']) || isset($payload['target_air'])) {
            $dreamCollege = isset($payload['dream_college']) ? sanitize_text_field(trim((string) $payload['dream_college'])) : null;
            $targetAir = isset($payload['target_air']) && is_numeric($payload['target_air']) ? max(1, min(1000000, (int) $payload['target_air'])) : null;

            if ($dreamCollege !== null && $dreamCollege !== '') {
                update_user_meta($studentId, 'cnm_dream_college', $dreamCollege);
            }
            if ($targetAir !== null) {
                update_user_meta($studentId, 'cnm_target_air', $targetAir);
            }

            if (class_exists('\\CNM\\Dashboard\\App\\Services\\Intelligence\\StudentPulseService')) {
                try {
                    $pulseService = new \CNM\Dashboard\App\Services\Intelligence\StudentPulseService();
                    $pulseData = [];
                    if ($dreamCollege !== null) {
                        $pulseData['dream_college'] = $dreamCollege;
                    }
                    if ($targetAir !== null) {
                        $pulseData['target_air'] = $targetAir;
                    }
                    $pulseService->setDreamTarget($studentId, $pulseData);
                } catch (\Throwable $e) {
                    // silent fallback
                }
            }
        }

        $accountData = function_exists('cnm_get_student_account_view_data')
            ? cnm_get_student_account_view_data($studentId)
            : [];

        return [
            'success'   => true,
            'persisted' => true,
            'message'   => 'Profile updated successfully.',
            'data'      => $accountData,
        ];
    }

    /**
     * Regenerate parent observer link code (e.g., CNM-XXXXXX).
     *
     * @param int $studentId
     * @return array
     * @throws InvalidArgumentException
     */
    public function regenerateParentShareCode(int $studentId): array
    {
        if ($studentId <= 0) {
            throw new InvalidArgumentException('Valid student ID required.', 400);
        }

        $chars = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
        $randStr = '';
        for ($i = 0; $i < 6; $i++) {
            $randStr .= $chars[random_int(0, strlen($chars) - 1)];
        }
        $code = 'CNM-' . $randStr;

        update_user_meta($studentId, 'cnm_student_share_code', $code);

        return [
            'success'    => true,
            'share_code' => $code,
            'message'    => 'Parent observer share code regenerated successfully.',
        ];
    }
}

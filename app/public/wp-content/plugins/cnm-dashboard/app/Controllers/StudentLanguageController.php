<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

/**
 * Controller for student UI language preferences.
 * Handles validation, observer mode isolation, and usermeta persistence.
 *
 * @package CNM\Dashboard\App\Controllers
 */
class StudentLanguageController
{
    /**
     * Update student language preference ('en' or 'hi').
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    public function updateLanguage(WP_REST_Request $request)
    {
        // 1. Authentication check
        $currentUserId = function_exists('get_current_user_id') ? get_current_user_id() : 0;
        if ($currentUserId <= 0) {
            return new WP_Error(
                'rest_not_logged_in',
                'You must be logged in to update language preferences.',
                ['status' => 401]
            );
        }

        // 2. Nonce verification
        $nonce = $request->get_header('x_wp_nonce');
        if (empty($nonce)) {
            $nonce = $request->get_param('_wpnonce');
        }
        if (empty($nonce) || !wp_verify_nonce((string) $nonce, 'wp_rest')) {
            return new WP_Error(
                'rest_forbidden_nonce',
                'Invalid or missing security nonce.',
                ['status' => 403]
            );
        }

        // 3. Language parameter validation
        $rawLang = $request->get_param('lang');
        if (!is_string($rawLang) || !in_array($rawLang, ['en', 'hi'], true)) {
            return new WP_Error(
                'invalid_lang',
                'Language must be either "en" or "hi".',
                ['status' => 422]
            );
        }
        $lang = $rawLang;

        // 4. Target student ID & observer mode check
        $targetStudentId = (int) ($request->get_param('student_id') ?? 0);
        if ($targetStudentId <= 0) {
            $targetStudentId = $currentUserId;
        }

        if (function_exists('cnm_is_lang_observer_mode') && cnm_is_lang_observer_mode($targetStudentId)) {
            // Observers (parents/mentors/cross-student) do not persist to target student's usermeta
            return new WP_REST_Response([
                'success'   => true,
                'lang'      => $lang,
                'persisted' => false,
                'scope'     => 'session',
            ], 200);
        }

        // 5. Persist strictly to wp_usermeta ONLY (ZERO writes to wp_cnm_universal_tool_states)
        update_user_meta($currentUserId, 'cnm_ui_lang', $lang);

        return new WP_REST_Response([
            'success'   => true,
            'lang'      => $lang,
            'persisted' => true,
        ], 200);
    }
}

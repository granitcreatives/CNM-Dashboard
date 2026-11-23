<?php
/**
 * CNM Dashboard — Student Bilingual (English <-> Conversational Hinglish) System Helper
 *
 * Provides language detection, observer isolation, client configuration,
 * and accessible toggle rendering.
 *
 * @package CNM_Dashboard
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('cnm_is_admin_console_request')) {
    /**
     * Determine whether the current HTTP request is for the WordPress or CNM Admin Console.
     *
     * @return bool
     */
    function cnm_is_admin_console_request(): bool {
        if (is_admin()) {
            return true;
        }
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        $path = parse_url($uri, PHP_URL_PATH) ?? '';
        return (bool) preg_match('#^/admin(?:/|$|\?)#i', (string) $path);
    }
}

if (!function_exists('cnm_is_lang_observer_mode')) {
    /**
     * Determine whether the current viewer is in observer/read-only mode.
     * Observers (parents, mentors, cross-student views) must NOT mutate persistent language cookies
     * or user metadata for the target student.
     *
     * @param int $targetStudentId
     * @return bool
     */
    function cnm_is_lang_observer_mode(int $targetStudentId = 0): bool {
        $currentUserId = function_exists('get_current_user_id') ? get_current_user_id() : 0;

        // 1. Parent role without manage_options
        if (function_exists('wp_get_current_user')) {
            $user = wp_get_current_user();
            if ($user && $user->exists()) {
                $roles = (array) ($user->roles ?? []);
                $isParentRole = in_array('parent', $roles, true)
                    || in_array('cnm_parent', $roles, true)
                    || in_array('cnm_view_parent_dashboard', $roles, true)
                    || (function_exists('current_user_can') && current_user_can('cnm_view_parent_dashboard'));
                $canManage = function_exists('current_user_can') && current_user_can('manage_options');
                if ($isParentRole && !$canManage) {
                    return true;
                }
            }
        }

        // 2. Switched student cookie active
        if (!empty($_COOKIE['cnm_admin_switched_student_id'])) {
            return true;
        }

        // 3. Current user viewing another student's record
        if ($currentUserId > 0 && $targetStudentId > 0 && $currentUserId !== $targetStudentId) {
            return true;
        }

        return false;
    }
}

if (!function_exists('cnm_get_student_ui_lang')) {
    /**
     * Get the active student UI language ('en' or 'hi').
     *
     * - Returns 'en' unconditionally on /admin routes.
     * - Returns 'en' if viewer is in observer mode (observers toggle in sessionStorage only).
     * - Reads wp_usermeta for logged-in student, falls back to cookie, defaults to 'en'.
     *
     * @param int $targetStudentId
     * @return string
     */
    function cnm_get_student_ui_lang(int $targetStudentId = 0): string {
        if (cnm_is_admin_console_request()) {
            return 'en';
        }

        if (cnm_is_lang_observer_mode($targetStudentId)) {
            return 'en';
        }

        $uid = function_exists('get_current_user_id') ? get_current_user_id() : 0;
        if ($uid > 0 && function_exists('get_user_meta')) {
            $saved = get_user_meta($uid, 'cnm_ui_lang', true);
            if ($saved === 'hi' || $saved === 'en') {
                return $saved;
            }
        }

        if (!empty($_COOKIE['cnm_ui_lang']) && $_COOKIE['cnm_ui_lang'] === 'hi') {
            return 'hi';
        }

        return 'en';
    }
}

if (!function_exists('cnm_get_lang_client_config')) {
    /**
     * Return JSON-safe configuration array for client-side i18n runtime.
     *
     * @param int $targetStudentId
     * @return array
     */
    function cnm_get_lang_client_config(int $targetStudentId = 0): array {
        return [
            'lang'       => cnm_get_student_ui_lang($targetStudentId),
            'restUrl'    => function_exists('rest_url') ? esc_url_raw(rest_url('cnm-dashboard/v1/student/preferences/lang')) : '/wp-json/cnm-dashboard/v1/student/preferences/lang',
            'nonce'      => function_exists('wp_create_nonce') ? wp_create_nonce('wp_rest') : '',
            'isReadOnly' => cnm_is_lang_observer_mode($targetStudentId),
        ];
    }
}

if (!function_exists('cnm_render_lang_toggle_html')) {
    /**
     * Render the accessible bilingual toggle button group.
     *
     * @param string $activeLang 'en' or 'hi'
     * @param string $variant    'header', 'settings', 'sidebar', etc.
     * @return string Safe escaped HTML
     */
    function cnm_render_lang_toggle_html(string $activeLang = 'en', string $variant = 'header'): string {
        $lang = ($activeLang === 'hi') ? 'hi' : 'en';
        $safeVariant = preg_replace('/[^a-zA-Z0-9_-]/', '', $variant);
        if ($safeVariant === '') {
            $safeVariant = 'header';
        }
        $toggleId = ($safeVariant === 'header') ? 'cnmLangToggle' : 'cnmLangToggle_' . $safeVariant;
        $enActive = ($lang === 'en') ? ' is-active' : '';
        $hiActive = ($lang === 'hi') ? ' is-active' : '';
        $enPressed = ($lang === 'en') ? 'true' : 'false';
        $hiPressed = ($lang === 'hi') ? 'true' : 'false';

        return sprintf(
            '<div class="cnm-lang-toggle cnm-lang-toggle--%s" id="%s" role="group" aria-label="Language" data-no-i18n="1">' .
            '<button type="button" class="cnm-lang-btn%s" data-cnm-lang-btn="en" aria-pressed="%s" style="min-height: 44px; min-width: 44px;">EN</button>' .
            '<button type="button" class="cnm-lang-btn%s" data-cnm-lang-btn="hi" aria-pressed="%s" style="min-height: 44px; min-width: 44px;">हिंदी</button>' .
            '</div>',
            esc_attr($safeVariant),
            esc_attr($toggleId),
            $enActive,
            $enPressed,
            $hiActive,
            $hiPressed
        );
    }
}

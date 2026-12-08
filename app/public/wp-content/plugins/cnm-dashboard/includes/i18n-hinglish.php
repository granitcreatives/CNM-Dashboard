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
        $hiDictUrl = class_exists(\CNM\Dashboard\Services\Assets\AssetManifest::class)
            ? \CNM\Dashboard\Services\Assets\AssetManifest::url('js/cnm-i18n-dict.js', '1.0.0')
            : (function_exists('plugins_url')
                ? plugins_url('assets/js/cnm-i18n-dict.js', dirname(__DIR__) . '/cnm-dashboard.php')
                : '/wp-content/plugins/cnm-dashboard/assets/js/cnm-i18n-dict.js');

        return [
            'lang'       => cnm_get_student_ui_lang($targetStudentId),
            'restUrl'    => function_exists('rest_url') ? esc_url_raw(rest_url('cnm-dashboard/v1/student/preferences/lang')) : '/wp-json/cnm-dashboard/v1/student/preferences/lang',
            'nonce'      => function_exists('wp_create_nonce') ? wp_create_nonce('wp_rest') : '',
            'isReadOnly' => cnm_is_lang_observer_mode($targetStudentId),
            'dictUrl'    => $hiDictUrl,
            'dictUrls'   => [
                'hi' => $hiDictUrl,
            ],
        ];
    }
}

if (!function_exists('cnm_load_i18n_dict')) {
    /**
     * Lazily load and statically cache per-language server-side i18n dictionary.
     * Returns empty array for 'en' without touching disk.
     *
     * @param string $lang 'en' or 'hi'
     * @return array{exact: array<string, string>, exactLower: array<string, string>, phrases: array<string, string>, words: array<string, string>}
     */
    function cnm_load_i18n_dict(string $lang = 'en'): array {
        static $cache = [];

        $normLang = strtolower(trim($lang)) === 'hi' ? 'hi' : 'en';
        if ($normLang === 'en') {
            return ['exact' => [], 'exactLower' => [], 'phrases' => [], 'words' => []];
        }
        if (isset($cache[$normLang])) {
            return $cache[$normLang];
        }

        $dictFile = __DIR__ . '/i18n/' . $normLang . '.php';
        if (!is_file($dictFile)) {
            $cache[$normLang] = ['exact' => [], 'exactLower' => [], 'phrases' => [], 'words' => []];
            return $cache[$normLang];
        }

        $raw = include $dictFile;
        if (!is_array($raw)) {
            $raw = [];
        }

        $exact = is_array($raw['exact'] ?? null) ? $raw['exact'] : [];
        $exactLower = [];
        foreach ($exact as $k => $v) {
            $nk = strtolower(trim((string) preg_replace('/\s+/', ' ', str_replace(["\u{2018}", "\u{2019}", "\u{201C}", "\u{201D}"], ["'", "'", '"', '"'], (string) $k))));
            $exactLower[$nk] = (string) $v;
        }

        $phrases = is_array($raw['phrases'] ?? null) ? $raw['phrases'] : [];
        if (!empty($phrases)) {
            uksort($phrases, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));
        }

        $wordsRaw = is_array($raw['words'] ?? null) ? $raw['words'] : [];
        $words = [];
        foreach ($wordsRaw as $k => $v) {
            $words[strtolower((string) $k)] = (string) $v;
        }

        $cache[$normLang] = [
            'exact'      => $exact,
            'exactLower' => $exactLower,
            'phrases'    => $phrases,
            'words'      => $words,
        ];
        return $cache[$normLang];
    }
}

if (!function_exists('cnm_t')) {
    /**
     * Server-side i18n translation helper using per-language lazily loaded dictionaries.
     *
     * @param string      $text Source English string (supports `{key}` placeholder interpolation).
     * @param string|null $lang Optional explicit language ('en' or 'hi'); defaults to active cnm_get_student_ui_lang().
     * @param array       $vars Optional key => value interpolation pairs.
     * @return string
     */
    function cnm_t(string $text, ?string $lang = null, array $vars = []): string {
        $resolvedLang = $lang !== null
            ? (strtolower(trim($lang)) === 'hi' ? 'hi' : 'en')
            : cnm_get_student_ui_lang();

        $out = $text;
        if ($resolvedLang === 'hi' && $text !== '') {
            $dict = cnm_load_i18n_dict('hi');
            $norm = (string) preg_replace('/\s+/', ' ', trim(str_replace(["\u{2018}", "\u{2019}", "\u{201C}", "\u{201D}"], ["'", "'", '"', '"'], $text)));

            if (isset($dict['exact'][$text])) {
                $out = $dict['exact'][$text];
            } elseif (isset($dict['exact'][$norm])) {
                $out = $dict['exact'][$norm];
            } else {
                $lower = strtolower($norm);
                if (isset($dict['exactLower'][$lower])) {
                    $out = $dict['exactLower'][$lower];
                } else {
                    $candidate = $text;
                    foreach ($dict['phrases'] as $phrase => $hiPhrase) {
                        $pattern = '/(?<![A-Za-z0-9_])' . preg_quote((string) $phrase, '/') . '(?![A-Za-z0-9_])/iu';
                        $replaced = preg_replace($pattern, $hiPhrase, $candidate);
                        if (is_string($replaced)) {
                            $candidate = $replaced;
                        }
                    }
                    $candidate = (string) preg_replace_callback('/\b([A-Za-z]+)\b/', static function (array $m) use ($dict): string {
                        $lw = strtolower($m[1]);
                        return $dict['words'][$lw] ?? $m[0];
                    }, $candidate);
                    $out = $candidate;
                }
            }
        }

        if (!empty($vars)) {
            $replace = [];
            foreach ($vars as $k => $v) {
                $replace['{' . (string) $k . '}'] = (string) $v;
            }
            $out = strtr($out, $replace);
        }

        return $out;
    }
}

if (!function_exists('cnm_esc_t')) {
    /**
     * Escaped server-side i18n translation helper (`esc_html(cnm_t(...))`).
     */
    function cnm_esc_t(string $text, ?string $lang = null, array $vars = []): string {
        $translated = cnm_t($text, $lang, $vars);
        return function_exists('esc_html') ? esc_html($translated) : htmlspecialchars($translated, ENT_QUOTES, 'UTF-8');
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

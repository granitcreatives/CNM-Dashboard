<?php
/**
 * Global Helper Functions
 * 
 * Provides global shortcut accessors to core subsystems.
 */

if (!function_exists('cnm_app')) {
    /**
     * Resolve a class from the application container.
     *
     * @param string|null $abstract Class name or binding key.
     * @return mixed|\CNM\Dashboard\App\Application
     */
    function cnm_app(?string $abstract = null) {
        $container = \CNM\Dashboard\App\Container::getInstance();
        if ($abstract === null) {
            return $container->make(\CNM\Dashboard\App\Application::class);
        }
        return $container->make($abstract);
    }
}

if (!function_exists('cnm_config')) {
    /**
     * Retrieve configuration items.
     *
     * @param string $key     Configuration key using dot-notation.
     * @param mixed  $default Default value if configuration is missing.
     * @return mixed
     */
    function cnm_config(string $key, $default = null) {
        return cnm_app(\CNM\Dashboard\App\Config::class)->get($key, $default);
    }
}

if (!function_exists('cnm_log')) {
    /**
     * Access the application log writer wrapper.
     *
     * @return object
     */
    function cnm_log(): object {
        return new class {
            /**
             * Log message via native error_log.
             *
             * @param string $level
             * @param string $message
             */
            public function log(string $level, string $message): void {
                error_log(sprintf('[CNM %s] %s', strtoupper($level), $message));
            }

            public function info(string $message): void {
                $this->log('info', $message);
            }

            public function warning(string $message): void {
                $this->log('warning', $message);
            }

            public function error(string $message): void {
                $this->log('error', $message);
            }

            public function debug(string $message): void {
                $this->log('debug', $message);
            }
        };
    }
}

if (!function_exists('cnm_view')) {
    /**
     * Render a view template file directly.
     *
     * @param string $view
     * @param array  $data
     * @return string
     */
    function cnm_view(string $view, array $data = []): string {
        return cnm_app(\CNM\Dashboard\App\View::class)->renderViewOnly($view, $data);
    }
}

if (!function_exists('cnm_get_or_generate_student_code')) {
    /**
     * Get or generate a secure random, unique, non-sequential share code for a student.
     * Format: CNM-X8K4M2Q9
     *
     * @param int $studentId
     * @return string
     */
    function cnm_get_or_generate_student_code(int $studentId): string {
        $code = get_user_meta($studentId, 'cnm_student_share_code', true);
        if (empty($code)) {
            $chars = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ'; // Exclude 0, 1, O, I for readability
            $code = 'CNM-';
            for ($i = 0; $i < 8; $i++) {
                $code .= $chars[wp_rand(0, strlen($chars) - 1)];
            }
            
            // Ensure uniqueness
            global $wpdb;
            $exists = $wpdb->get_var($wpdb->prepare(
                "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = 'cnm_student_share_code' AND meta_value = %s LIMIT 1",
                $code
            ));
            if ($exists) {
                return cnm_get_or_generate_student_code($studentId);
            }
            
            update_user_meta($studentId, 'cnm_student_share_code', $code);
        }
        return $code;
    }
}

if (!function_exists('cnm_is_valid_indian_mobile')) {
    /**
     * Check if a mobile number is a valid Indian mobile number and not a placeholder/fake number.
     *
     * @param string $mobile
     * @return bool
     */
    function cnm_is_valid_indian_mobile(string $mobile): bool {
        $mobile = preg_replace('/\s+/', '', $mobile);
        
        // Exactly 10 digits starting with 6, 7, 8, 9
        if (!preg_match('/^[6-9][0-9]{9}$/', $mobile)) {
            return false;
        }
        
        // Reject repeats (e.g. 9999999999)
        if (preg_match('/^(.)\1{9}$/', $mobile)) {
            return false;
        }
        
        // Reject common sequences/placeholders
        $placeholders = [
            '1234567890',
            '9876543210',
            '0987654321',
            '0123456789',
            '6789012345'
        ];
        if (in_array($mobile, $placeholders, true)) {
            return false;
        }
        
        return true;
    }
}

if (!function_exists('cnm_get_allowed_subjects')) {
    /**
     * Get allowed academic subjects for a student based on target exam stream.
     *
     * @param int $studentId
     * @return array Array of subject names exactly as stored in the database.
     */
    function cnm_get_allowed_subjects(int $studentId): array {
        $exam = get_user_meta($studentId, 'cnm_target_exam', true) ?: 'JEE';
        if ($exam === 'NEET') {
            return ['Physics', 'Chemistry', 'Biology'];
        }
        return ['Physics', 'Chemistry', 'Math'];
    }
}

if (!function_exists('cnm_format_subject_name')) {
    /**
     * Format database subject name for presentation in the UI.
     *
     * @param string $name
     * @return string
     */
    function cnm_format_subject_name(string $name): string {
        if (strcasecmp($name, 'Math') === 0 || strcasecmp($name, 'Mathematics') === 0) {
            return 'Mathematics';
        }
        return $name;
    }
}

if (!function_exists('cnm_get_canonical_chapter_taxonomy')) {
    /**
     * Get the single canonical Subject -> Class -> Chapter taxonomy derived directly from
     * ChapterPriorityEngine::getMasterChaptersList() (116 unique chapters: 26 Physics, 24 Chemistry, 28 Maths, 38 Biology).
     *
     * @param string|null $exam           Optional exam filter ('JEE', 'NEET', or null for all 4 subjects)
     * @param bool        $includeNumbers Whether to retain the 2-digit prefix ('01 Electrostatics' vs 'Electrostatics')
     * @return array<string, array<string, array<int, string>>>
     */
    function cnm_get_canonical_chapter_taxonomy(?string $exam = null, bool $includeNumbers = false): array {
        $master = \CNM\Dashboard\Services\ChapterPriorityEngine::getMasterChaptersList();
        $examUpper = strtoupper(trim((string) $exam));
        if ($examUpper !== '' && str_contains($examUpper, 'NEET') && !str_contains($examUpper, 'JEE')) {
            $subjects = ['Physics', 'Chemistry', 'Biology'];
        } elseif ($examUpper !== '' && str_contains($examUpper, 'JEE') && !str_contains($examUpper, 'NEET')) {
            $subjects = ['Physics', 'Chemistry', 'Mathematics'];
        } else {
            $subjects = ['Physics', 'Chemistry', 'Mathematics', 'Biology'];
        }

        $taxonomy = [];
        foreach ($subjects as $subj) {
            $taxonomy[$subj] = [
                'Class 11' => [],
                'Class 12' => [],
            ];
            foreach (['Class 11', 'Class 12'] as $cls) {
                $list = $master[$cls][$subj] ?? [];
                foreach ($list as $ch) {
                    $taxonomy[$subj][$cls][] = $includeNumbers
                        ? $ch
                        : (string) preg_replace('/^\s*\d+[\s\.\-\:]*/', '', $ch);
                }
            }
        }
        return $taxonomy;
    }
}

if (!function_exists('cnm_asset_manager')) {
    /**
     * Resolve the singleton AssetManager instance cleanly.
     */
    function cnm_asset_manager(): \CNM\Dashboard\App\AssetManager {
        static $fallback = null;
        if (function_exists('cnm_app')) {
            try {
                $mgr = cnm_app(\CNM\Dashboard\App\AssetManager::class);
                if ($mgr instanceof \CNM\Dashboard\App\AssetManager) {
                    return $mgr;
                }
            } catch (\Throwable $e) {
                // Fallback below
            }
        }
        if (!$fallback instanceof \CNM\Dashboard\App\AssetManager) {
            $pluginMainFile = defined('CNM_DASHBOARD_DIR')
                ? (CNM_DASHBOARD_DIR . 'cnm-dashboard.php')
                : (dirname(__DIR__) . '/cnm-dashboard.php');
            $assetsUrl = function_exists('plugins_url')
                ? plugins_url('assets', $pluginMainFile)
                : '/wp-content/plugins/cnm-dashboard/assets';
            $fallback = new \CNM\Dashboard\App\AssetManager((string) $assetsUrl, '1.0.0');
        }
        return $fallback;
    }
}

if (!function_exists('cnm_enqueue_print_style')) {
    /**
     * Enqueue and print an isolated stylesheet routed through AssetManifest::url().
     */
    function cnm_enqueue_print_style(string $path, ?string $handle = null, array $deps = [], string $media = 'all'): void {
        cnm_asset_manager()->printStyle($path, $handle, $deps, $media);
    }
}

if (!function_exists('cnm_enqueue_print_script')) {
    /**
     * Enqueue and print an isolated script routed through AssetManifest::url().
     */
    function cnm_enqueue_print_script(string $path, ?string $handle = null, array $deps = [], bool $defer = false, bool $inFooter = true): void {
        cnm_asset_manager()->printScript($path, $handle, $deps, $defer, $inFooter);
    }
}

if (!function_exists('cnm_print_font_preload')) {
    /**
     * Print a font preload link once per request.
     */
    function cnm_print_font_preload(string $relPath): void {
        cnm_asset_manager()->printPreloadFont($relPath);
    }
}

if (!function_exists('cnm_print_manifest_link')) {
    /**
     * Print the PWA manifest link once per request.
     */
    function cnm_print_manifest_link(string $href = '/manifest.webmanifest'): void {
        cnm_asset_manager()->printManifestLink($href);
    }
}


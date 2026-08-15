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
     * Get the single canonical Subject -> Chapter taxonomy used across Bug Tracker, Brain Dump, and Log Study Session.
     *
     * @return array
     */
    function cnm_get_canonical_chapter_taxonomy(): array {
        return [
            'Physics' => [
                'Class 11' => ['Units & Measurements', 'Kinematics', 'Laws of Motion', 'Work, Energy & Power', 'Rotational Motion', 'Gravitation', 'Properties of Matter', 'Thermodynamics', 'Oscillations', 'Waves'],
                'Class 12' => ['Electrostatics', 'Current Electricity', 'Moving Charges & Magnetism', 'Magnetism & Matter', 'Electromagnetic Induction', 'Alternating Current', 'Electromagnetic Waves', 'Ray Optics', 'Wave Optics', 'Dual Nature of Matter', 'Atoms', 'Nuclei', 'Semiconductors']
            ],
            'Chemistry' => [
                'Class 11' => ['Some Basic Concepts', 'Structure of Atom', 'Classification of Elements', 'Chemical Bonding', 'States of Matter', 'Thermodynamics', 'Equilibrium', 'Redox Reactions', 'Organic Chemistry Basics', 'Hydrocarbons'],
                'Class 12' => ['Solid State', 'Solutions', 'Electrochemistry', 'Chemical Kinetics', 'Surface Chemistry', 'Isolation of Elements', 'p-Block Elements', 'd & f Block Elements', 'Coordination Compounds', 'Haloalkanes', 'Alcohols & Ethers', 'Aldehydes & Ketones', 'Amines', 'Biomolecules']
            ],
            'Mathematics' => [
                'Class 11' => ['Sets & Functions', 'Trigonometric Functions', 'Complex Numbers', 'Linear Inequalities', 'Permutations & Combinations', 'Binomial Theorem', 'Sequences & Series', 'Straight Lines', 'Conic Sections', '3D Geometry', 'Limits & Derivatives', 'Statistics', 'Probability'],
                'Class 12' => ['Relations & Functions', 'Inverse Trig Functions', 'Matrices', 'Determinants', 'Continuity & Differentiability', 'Applications of Derivatives', 'Integrals', 'Applications of Integrals', 'Differential Equations', 'Vector Algebra', '3D Geometry', 'Linear Programming', 'Probability']
            ],
            'Biology' => [
                'Class 11' => ['The Living World', 'Biological Classification', 'Plant Kingdom', 'Animal Kingdom', 'Morphology of Flowering Plants', 'Anatomy of Flowering Plants', 'Structural Organisation in Animals', 'Cell: The Unit of Life', 'Biomolecules', 'Cell Cycle & Division', 'Transport in Plants', 'Mineral Nutrition', 'Photosynthesis', 'Respiration in Plants', 'Plant Growth & Development', 'Digestion & Absorption', 'Breathing & Exchange of Gases', 'Body Fluids & Circulation', 'Excretory Products & Elimination', 'Locomotion & Movement', 'Neural Control & Coordination', 'Chemical Coordination & Integration'],
                'Class 12' => ['Reproduction in Organisms', 'Sexual Reproduction in Flowering Plants', 'Human Reproduction', 'Reproductive Health', 'Principles of Inheritance & Variation', 'Molecular Basis of Inheritance', 'Evolution', 'Human Health & Disease', 'Strategies for Enhancement in Food Production', 'Microbes in Human Welfare', 'Biotechnology: Principles & Processes', 'Biotechnology & its Applications', 'Organisms & Populations', 'Ecosystem', 'Biodiversity & Conservation', 'Environmental Issues']
            ]
        ];
    }
}


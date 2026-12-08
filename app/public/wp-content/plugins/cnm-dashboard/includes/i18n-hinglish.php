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
                $isParentRole = (function_exists('cnm_user_has_parent_role') && cnm_user_has_parent_role($user))
                    || in_array('cnm_view_parent_dashboard', $roles, true);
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

if (!function_exists('cnm_get_chrome_i18n_overlay_hi')) {
    /**
     * Exact Hindi/Hinglish translations for Auth, Shell, Sidebar, Today Chrome,
     * and Parent Portal labels rendered server-side via cnm_t().
     *
     * @return array<string, string>
     */
    function cnm_get_chrome_i18n_overlay_hi(): array {
        return [
            'Skip to main content' => 'मुख्य सामग्री पर जाएँ',
            'Choose sign-in method' => 'साइन-इन तरीका चुनें',
            'Password' => 'पासवर्ड',
            'Mobile OTP' => 'मोबाइल OTP',
            'Email Address' => 'ईमेल पता',
            'Enter Email Address' => 'ईमेल पता दर्ज करें',
            'Show password' => 'पासवर्ड दिखाएँ',
            'Show or hide password' => 'पासवर्ड दिखाएँ या छिपाएँ',
            'Registered Mobile Number (India +91)' => 'पंजीकृत मोबाइल नंबर (भारत +91)',
            'Enter the 10-digit mobile number linked to your CNM account. Accepts +91 or 10 digits.' => 'अपने CNM अकाउंट से जुड़ा 10-अंकीय मोबाइल नंबर दर्ज करें। +91 या 10 अंक मान्य हैं।',
            'Send 6-Digit OTP' => '6-अंकीय OTP भेजें',
            '6-Digit Verification Code' => '6-अंकीय सत्यापन कोड',
            'Verify & Sign In' => 'सत्यापित करें और साइन इन करें',
            'Resend OTP (60s)' => 'OTP पुनः भेजें (60s)',
            'Change Number' => 'नंबर बदलें',
            'or' => 'या',
            'Continue with Google' => 'Google के साथ जारी रखें',
            'Google Sign-In coming soon in production' => 'प्रोडक्शन में Google साइन-इन जल्द उपलब्ध होगा',
            'Are you a Parent? Sign up / Sign in with Mobile OTP' => 'क्या आप अभिभावक हैं? मोबाइल OTP से साइन अप / साइन इन करें',
            "Don't have an account?" => 'क्या आपका अकाउंट नहीं है?',
            'Create an account' => 'अकाउंट बनाएँ',
            'CNM 5-Program Study System' => 'CNM 5-प्रोग्राम स्टडी सिस्टम',
            'Build daily study momentum without burnout.' => 'बिना थकान के दैनिक पढ़ाई की गति बनाएँ।',
            'Create your student account to access focus blocks, concept drills, private study resets, and timed mock rehearsals.' => 'फ़ोकस ब्लॉक, कॉन्सेप्ट ड्रिल्स, निजी स्टडी रीसेट और समयबद्ध मॉक अभ्यास के लिए अपना विद्यार्थी अकाउंट बनाएँ।',
            'Focused JEE & NEET prep without burnout.' => 'बिना थकान के केंद्रित JEE और NEET तैयारी।',
            'One calm study workspace built for clear concepts, steady daily practice, private reflections, and timed exam readiness.' => 'स्पष्ट कॉन्सेप्ट्स, नियमित दैनिक प्रैक्टिस, निजी चिंतन और समयबद्ध परीक्षा तैयारी के लिए एक शांत स्टडी वर्कस्पेस।',
            'Master core syllabus concepts through animated video lectures, theory notes, and checkpoint understanding checks.' => 'एनिमेटेड वीडियो लेक्चर, थ्योरी नोट्स और चेकपॉइंट समझ जाँच के साथ मुख्य सिलेबस कॉन्सेप्ट्स में महारत हासिल करें।',
            'Turn weak concepts into reliable marks via spaced retrieval and speed-accuracy drills.' => 'स्पेस्ड रिकॉल और स्पीड-सटीकता ड्रिल्स के ज़रिए कमज़ोर कॉन्सेप्ट्स को पक्के अंकों में बदलें।',
            'Lock core concepts through spaced retrieval and high-yield PYQ checkpoints.' => 'स्पेस्ड रिकॉल और हाई-यील्ड PYQ चेकपॉइंट्स के साथ मुख्य कॉन्सेप्ट्स पक्के करें।',
            'Run calm 25/50m focus blocks, daily missions, and weekly study reviews.' => 'शांत 25/50 मिनट के फ़ोकस ब्लॉक, दैनिक मिशन और साप्ताहिक स्टडी रिव्यू चलाएँ।',
            'Run distraction-free focus sprints, daily missions, and calm weekly plans.' => 'बिना भटकाव के फ़ोकस स्प्रिंट्स, दैनिक मिशन और शांत साप्ताहिक योजनाएँ चलाएँ।',
            'Private mindset reset studio and study habit tracker strictly for your eyes only.' => 'केवल आपके लिए निजी माइंडसेट रीसेट स्टूडियो और स्टडी हैबिट ट्रैकर।',
            'Private self-reflection tools to manage exam stress, procrastination, and low-energy days.' => 'परीक्षा तनाव, टालमटोल और कम-ऊर्जा दिनों को संभालने के लिए निजी आत्म-चिंतन टूल्स।',
            'Timed mock exam rehearsals, score trends, and exam-day pacing plans.' => 'समयबद्ध मॉक परीक्षा अभ्यास, स्कोर ट्रेंड्स और परीक्षा-दिवस पेसिंग प्लान।',
            'Practice timed mock tests, review mistakes, and build calm exam-day pacing.' => 'समयबद्ध मॉक टेस्ट का अभ्यास करें, गलतियों की समीक्षा करें और शांत परीक्षा-दिवस गति बनाएँ।',
            'JEE & NEET Ready' => 'JEE और NEET तैयार',
            'Recorded Study Progress' => 'दर्ज पढ़ाई प्रगति',
            'Private Reflections' => 'निजी विचार',
            'Private Student Reflections' => 'निजी विद्यार्थी विचार',
            'Recorded Mock Progress' => 'दर्ज मॉक प्रगति',
            'Zero Distraction Feed' => 'शून्य भटकाव फ़ीड',
            'Explore 7-Day Free Trial & Pro Plans' => '7-दिन निःशुल्क ट्रायल और Pro प्लान देखें',
            'Join CNM Student Portal to organize and track your prep' => 'अपनी तैयारी व्यवस्थित और ट्रैक करने के लिए CNM विद्यार्थी पोर्टल से जुड़ें',
            'Full Name' => 'पूरा नाम',
            'Mobile Number' => 'मोबाइल नंबर',
            'Create secure password' => 'सुरक्षित पासवर्ड बनाएँ',
            'Min 8 characters — mix uppercase, numbers & symbols' => 'न्यूनतम 8 अक्षर — बड़े अक्षर, संख्याएँ और चिह्न मिलाएँ',
            'Class prep' => 'कक्षा तैयारी',
            'Class 11' => 'कक्षा 11',
            'Class 12' => 'कक्षा 12',
            'Dropper' => 'ड्रॉपर',
            'Target Exam Year' => 'लक्ष्य परीक्षा वर्ष',
            'Date of Birth' => 'जन्म तिथि',
            'India DPDP Act 2023 age check' => 'भारत DPDP अधिनियम 2023 आयु जाँच',
            'Under-18 Parental Consent Notice (DPDP Act 2023):' => '18 वर्ष से कम आयु अभिभावक सहमति सूचना (DPDP Act 2023):',
            'Because you are under 18, we will email a 72-hour verifiable consent link to your Parent or Lawful Guardian.' => 'चूँकि आपकी आयु 18 वर्ष से कम है, हम आपके अभिभावक या कानूनी संरक्षक को 72 घंटे का सत्यापन लिंक ईमेल करेंगे।',
            'Parent / Guardian Full Name' => 'अभिभावक / संरक्षक का पूरा नाम',
            'Parent / Guardian Email Address' => 'अभिभावक / संरक्षक का ईमेल पता',
            'I agree to the' => 'मैं सहमत हूँ',
            'Terms of Service' => 'सेवा की शर्तें',
            'Privacy Policy (DPDP Act 2023)' => 'गोपनीयता नीति (DPDP अधिनियम 2023)',
            'and' => 'और',
            'Refund Policy' => 'रिफंड नीति',
            'Already have an account?' => 'क्या आपके पास पहले से अकाउंट है?',
            'Focus' => 'फ़ोकस',
            'Mocks' => 'मॉक टेस्ट',
            'Toggle sidebar collapse' => 'साइडबार संकुचित/विस्तारित करें',
            'Close navigation menu' => 'नेविगेशन मेन्यू बंद करें',
            'Assigned mentor:' => 'नियुक्त मेंटर:',
            'Contact mentor' => 'मेंटर से संपर्क करें',
            'PARENT PORTAL' => 'अभिभावक पोर्टल',
            'Parent Portal Navigation' => 'अभिभावक पोर्टल नेविगेशन',
            'Weekly Overview' => 'साप्ताहिक झलक',
            'Academic & Score Logs' => 'शैक्षणिक और स्कोर लॉग',
            'Mentor & PTM' => 'मेंटर और PTM',
            'Plans & GST Invoices' => 'प्लान और GST इनवॉइस',
            'Digests & Alerts' => 'सारांश और अलर्ट',
            'Logout' => 'लॉग आउट',
            'Student Readiness' => 'विद्यार्थी तैयारी स्तर',
            'Read-Only Parent Scope' => 'केवल-पठनीय अभिभावक दृश्य',
            'Readiness' => 'तैयारी स्तर',
            'Calibrating' => 'आकलन जारी',
            'Mobile Parent Navigation' => 'मोबाइल अभिभावक नेविगेशन',
            'Scores' => 'स्कोर',
            'Mentor' => 'मेंटर',
            'Invoices' => 'इनवॉइस',
            'Alerts' => 'अलर्ट',
            'Toggle navigation' => 'नेविगेशन खोलें/बंद करें',
            'Select Child' => 'विद्यार्थी चुनें',
            'Switch active child' => 'सक्रिय विद्यार्थी बदलें',
            '+ Link Another Child' => '+ अन्य विद्यार्थी जोड़ें',
            'Weekly Parent Digest' => 'साप्ताहिक अभिभावक सारांश',
            'Parent Overview' => 'अभिभावक मुख्य झलक',
            'Renew / Upgrade for' => 'नवीनीकरण / अपग्रेड करें:',
            'REFOCUS / REVISION · SPACED ACTIVE RECALL DECK' => 'रीफ़ोकस / रिवीज़न · स्पेस्ड सक्रिय रिकॉल डेक',
            'Bring it back to mind.' => 'याद करने की कोशिश करें।',
            'Retrieve before revealing. Rate your recall honestly to lock the optimal spaced interval.' => 'उत्तर देखने से पहले याद करें। सही अंतराल तय करने के लिए अपनी याद को ईमानदारी से आंकें।',
            'Active Recall' => 'सक्रिय रिकॉल',
            'Reveal explanation' => 'व्याख्या दिखाएँ',
            'How did your recall go? This is your own assessment.' => 'आपका रिकॉल कैसा रहा? यह आपका अपना मूल्यांकन है।',
            'I recalled it' => 'मुझे पूरा याद आ गया',
            'Partly recalled' => 'आंशिक रूप से याद आया',
            'Needed the explanation' => 'व्याख्या देखने की ज़रूरत पड़ी',
            '28-DAY MOMENTUM' => '28-दिन की गति',
            'Consistency & Rhythm' => 'निरंतरता और लय',
            'Last 28 Days' => 'अंतिम 28 दिन',
            'Less' => 'कम',
            'More' => 'अधिक',
            'Tap or hover any day to see your study log.' => 'अपना स्टडी लॉग देखने के लिए किसी भी दिन पर टैप या होवर करें।',
            'Open Weekly Planner' => 'साप्ताहिक प्लानर खोलें',
            'done' => 'पूर्ण',
            'NEXT MOVES' => 'अगले कदम',
            'Start #1' => '#1 शुरू करें',
            'Go' => 'आगे बढ़ें',
            'After #1: Show {n} optional bonus moves' => '#1 के बाद: {n} वैकल्पिक बोनस कदम दिखाएँ',
            'Active Focus Session in Progress' => 'सक्रिय फ़ोकस सेशन चल रहा है',
            'Timer running in REFOCUS Cockpit' => 'रीफ़ोकस कॉकपिट में टाइमर चल रहा है',
            'Select Focus Sprint Duration' => 'फ़ोकस स्प्रिंट अवधि चुनें',
            'Study shortcuts' => 'पढ़ाई शॉर्टकट्स',
            'Chapters & lessons' => 'अध्याय और पाठ',
            'Solve topic sets' => 'टॉपिक सेट हल करें',
            'Review wrong answers' => 'गलत उत्तरों की समीक्षा करें',
            'Study Guide & Doubts' => 'स्टडी गाइड और डाउट्स',
            '5R guide & mentor help' => '5R गाइड और मेंटर सहायता',
            'Recoverable Marks & Mistake Patterns' => 'बढ़ाए जा सकने वाले अंक और गलती पैटर्न',
            'Marks Recoverable' => 'बढ़ाए जा सकने वाले अंक',
            'Mistake Pattern Breakdown' => 'गलती पैटर्न विश्लेषण',
            'Concept Gap:' => 'कॉन्सेप्ट कमी:',
            'Formula Slip:' => 'फ़ॉर्मूला चूक:',
            'Calc Trap:' => 'गणना चूक:',
            'Time Panic:' => 'समय दबाव:',
            'Fix Top Mistake' => 'मुख्य गलती सुधारें',
            'Customize Target' => 'लक्ष्य बदलें',
            'Goal: AIR' => 'लक्ष्य: AIR',
            'Trajectory Status' => 'प्रगति पथ स्थिति',
            'study days logged' => 'पढ़ाई के दिन दर्ज',
            'Consistency:' => 'निरंतरता:',
            'Mobile Navigation' => 'मोबाइल नेविगेशन',
            'RISE Exam Rehearsal' => 'राइज़ परीक्षा अभ्यास',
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
        $raw = is_file($dictFile) ? include $dictFile : [];
        if (!is_array($raw)) {
            $raw = [];
        }

        $exact = array_merge(
            is_array($raw['exact'] ?? null) ? $raw['exact'] : [],
            cnm_get_chrome_i18n_overlay_hi()
        );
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

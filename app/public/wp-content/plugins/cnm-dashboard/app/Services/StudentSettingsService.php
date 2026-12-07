<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Services;

use InvalidArgumentException;
use RuntimeException;
use WP_Error;

/**
 * Service for Student Dashboard Settings Hub & End-to-End Preferences.
 *
 * Enforces:
 * - Strict Admission Lock (target_exam, target_year, academic_class are immutable by student).
 * - Single-owner boundaries: persistence is strictly wp_usermeta ONLY.
 * - ZERO writes to wp_cnm_universal_tool_states.
 * - Observer isolation (observers get read-only safe defaults and cannot mutate usermeta).
 */
class StudentSettingsService
{
    /**
     * Get validated student preferences.
     *
     * @param int $studentId
     * @return array
     */
    public function getPreferences(int $studentId): array
    {
        return cnm_get_student_preferences($studentId);
    }

    /**
     * Update student settings with strict allowlisting and admission locking.
     *
     * @param int $studentId
     * @param array $payload
     * @return array
     */
    public function updatePreferences(int $studentId, array $payload): array
    {
        if ($studentId <= 0) {
            throw new InvalidArgumentException('Valid student ID required.', 400);
        }

        // Observer mode isolation: block persistent updates from observers
        if (function_exists('cnm_is_lang_observer_mode') && cnm_is_lang_observer_mode($studentId)) {
            return [
                'success'   => true,
                'persisted' => false,
                'scope'     => 'session',
                'prefs'     => cnm_get_student_preferences($studentId),
                'message'   => 'Observer mode: session preferences applied without persisting.'
            ];
        }

        // 1. Strict Admission Lock: strip any admission field mutations
        unset(
            $payload['target_exam'],
            $payload['exam_type'],
            $payload['target_year'],
            $payload['academic_class'],
            $payload['cnm_class']
        );

        // 2. Display Name update
        if (isset($payload['display_name'])) {
            $displayName = sanitize_text_field((string)$payload['display_name']);
            if ($displayName !== '') {
                wp_update_user([
                    'ID'           => $studentId,
                    'display_name' => $displayName,
                ]);
            }
        }

        // 3. Goal updates (dream_college, target_air, timezone)
        if (isset($payload['dream_college']) || isset($payload['target_air'])) {
            if (class_exists('\\CNM\\Dashboard\\App\\Services\\Intelligence\\StudentPulseService')) {
                try {
                    $pulse = new \CNM\Dashboard\App\Services\Intelligence\StudentPulseService();
                    $pulseInput = [];
                    if (isset($payload['dream_college'])) {
                        $pulseInput['dream_college'] = sanitize_text_field((string)$payload['dream_college']);
                    }
                    if (isset($payload['target_air']) && is_numeric($payload['target_air'])) {
                        $pulseInput['target_air'] = max(1, min(50000, (int)$payload['target_air']));
                    }
                    $pulse->setDreamTarget($studentId, $pulseInput);
                } catch (\Throwable $e) {
                    // Fallback to meta if pulse service throws
                    if (isset($payload['dream_college'])) {
                        update_user_meta($studentId, 'cnm_dream_college', sanitize_text_field((string)$payload['dream_college']));
                    }
                    if (isset($payload['target_air'])) {
                        update_user_meta($studentId, 'cnm_target_air', max(1, min(50000, (int)$payload['target_air'])));
                    }
                }
            }
        }

        if (isset($payload['timezone'])) {
            $tz = sanitize_text_field((string)$payload['timezone']);
            if (in_array($tz, \DateTimeZone::listIdentifiers(), true)) {
                update_user_meta($studentId, 'cnm_timezone', $tz);
            }
        }

        // 4. Read current preferences and merge new values
        $current = cnm_get_student_preferences($studentId);

        // Appearance
        if (isset($payload['appearance']) && is_array($payload['appearance'])) {
            $app = $payload['appearance'];
            if (isset($app['theme']) && in_array($app['theme'], ['dark', 'light'], true)) {
                $current['appearance']['theme'] = $app['theme'];
            }
            if (isset($app['lang']) && in_array($app['lang'], ['en', 'hi'], true)) {
                $current['appearance']['lang'] = $app['lang'];
                update_user_meta($studentId, 'cnm_ui_lang', $app['lang']);
                if (!headers_sent()) {
                    setcookie('cnm_ui_lang', $app['lang'], time() + (365 * 86400), '/', '', false, false);
                }
            }
            if (isset($app['font_scale']) && in_array($app['font_scale'], ['md', 'lg', 'xl'], true)) {
                $current['appearance']['font_scale'] = $app['font_scale'];
            }
            if (isset($app['density']) && in_array($app['density'], ['comfortable', 'compact'], true)) {
                $current['appearance']['density'] = $app['density'];
            }
            if (isset($app['sidebar_default']) && in_array($app['sidebar_default'], ['expanded', 'collapsed'], true)) {
                $current['appearance']['sidebar_default'] = $app['sidebar_default'];
            }
            if (isset($app['start_view']) && in_array($app['start_view'], ['today', 'daily_missions', 'reconnect', 'reinforce'], true)) {
                $current['appearance']['start_view'] = $app['start_view'];
            }
            if (array_key_exists('reduced_motion', $app)) {
                $current['appearance']['reduced_motion'] = !empty($app['reduced_motion']);
            }
            if (isset($app['dashboard_mode']) && in_array($app['dashboard_mode'], ['simple', 'gamified'], true)) {
                $canGamified = function_exists('cnm_can_use_gamified_mode') ? cnm_can_use_gamified_mode($studentId) : true;
                $current['appearance']['dashboard_mode'] = ($app['dashboard_mode'] === 'gamified' && $canGamified) ? 'gamified' : 'simple';
            }
        }

        // Study Rhythm
        if (isset($payload['study_rhythm']) && is_array($payload['study_rhythm'])) {
            $sr = $payload['study_rhythm'];
            if (isset($sr['vibe_mode']) && in_array($sr['vibe_mode'], ['beast', 'flow', 'mvd'], true)) {
                $current['study_rhythm']['vibe_mode'] = $sr['vibe_mode'];
                update_user_meta($studentId, 'cnm_daily_vibe_mode', $sr['vibe_mode']);
            }
            if (isset($sr['default_focus_minutes']) && in_array((int)$sr['default_focus_minutes'], [25, 50, 90], true)) {
                $current['study_rhythm']['default_focus_minutes'] = (int)$sr['default_focus_minutes'];
            }
            if (isset($sr['missions_focus_view']) && in_array($sr['missions_focus_view'], ['single', 'list'], true)) {
                $current['study_rhythm']['missions_focus_view'] = $sr['missions_focus_view'];
            }
            if (isset($sr['batch_cap']) && in_array((int)$sr['batch_cap'], [3, 5, 0], true)) {
                $current['study_rhythm']['batch_cap'] = (int)$sr['batch_cap'];
            }
        }

        // Tools
        if (isset($payload['tools']) && is_array($payload['tools'])) {
            $tl = $payload['tools'];
            $allowedSpeeds = [0.75, 1.0, 1.25, 1.5, 1.75, 2.0];
            if (isset($tl['playback_speed']) && in_array((float)$tl['playback_speed'], $allowedSpeeds, true)) {
                $current['tools']['playback_speed'] = (float)$tl['playback_speed'];
                update_user_meta($studentId, 'cnm_reconnect_playback_speed', (float)$tl['playback_speed']);
            }
            if (array_key_exists('auto_captions', $tl)) {
                $current['tools']['auto_captions'] = !empty($tl['auto_captions']);
            }
            if (array_key_exists('cinema_dimmer', $tl)) {
                $current['tools']['cinema_dimmer'] = !empty($tl['cinema_dimmer']);
            }
            if (array_key_exists('calm_timers', $tl)) {
                $current['tools']['calm_timers'] = !empty($tl['calm_timers']);
            }
            if (array_key_exists('rise_pre_exam_breathing', $tl)) {
                $current['tools']['rise_pre_exam_breathing'] = !empty($tl['rise_pre_exam_breathing']);
            }
            if (array_key_exists('sound_chimes', $tl)) {
                $current['tools']['sound_chimes'] = !empty($tl['sound_chimes']);
                update_user_meta($studentId, 'cnm_dopamine_sound_fx', !empty($tl['sound_chimes']) ? 1 : 0);
                update_user_meta($studentId, 'cnm_rw_bio_chime', !empty($tl['sound_chimes']) ? '1' : '0');
            }
            if (isset($tl['focus_soundscape']) && in_array($tl['focus_soundscape'], ['off', 'brown', 'rain', 'hum'], true)) {
                $current['tools']['focus_soundscape'] = $tl['focus_soundscape'];
            }
            if (isset($tl['focus_volume']) && is_numeric($tl['focus_volume'])) {
                $current['tools']['focus_volume'] = max(0, min(100, (int)$tl['focus_volume']));
            }
            if (array_key_exists('music_enabled', $tl)) {
                $current['tools']['music_enabled'] = !empty($tl['music_enabled']);
            }
            $allowedMusicTracks = ['auto', 'lofi', 'synthwave', 'kinetic', 'ambient', 'gamma40', 'alpha10', 'rain', 'forest', 'brown'];
            if (isset($tl['music_track']) && in_array($tl['music_track'], $allowedMusicTracks, true)) {
                $current['tools']['music_track'] = (string) $tl['music_track'];
            }
            if (array_key_exists('music_auto_match', $tl)) {
                $current['tools']['music_auto_match'] = !empty($tl['music_auto_match']);
            }
            if (array_key_exists('music_auto_duck', $tl)) {
                $current['tools']['music_auto_duck'] = !empty($tl['music_auto_duck']);
            }
            if (array_key_exists('sfx_enabled', $tl)) {
                $current['tools']['sfx_enabled'] = !empty($tl['sfx_enabled']);
            }
        }

        // Privacy (Arena Callsign & Exam-Month Calm)
        if (!isset($current['privacy']) || !is_array($current['privacy'])) {
            $current['privacy'] = ['leaderboard_mode' => 'callsign', 'exam_month_auto_calm' => true];
        }
        if (isset($payload['privacy']) && is_array($payload['privacy'])) {
            $pv = $payload['privacy'];
            if (isset($pv['leaderboard_mode']) && in_array($pv['leaderboard_mode'], ['callsign', 'anonymous', 'hidden'], true)) {
                $current['privacy']['leaderboard_mode'] = (string) $pv['leaderboard_mode'];
            }
            if (array_key_exists('exam_month_auto_calm', $pv)) {
                $current['privacy']['exam_month_auto_calm'] = !empty($pv['exam_month_auto_calm']);
            }
        }

        // Arena Callsign & Crest (wp_usermeta ONLY)
        if (isset($payload['arena_callsign'])) {
            $rawCs = sanitize_text_field((string) $payload['arena_callsign']);
            $cleanCs = preg_replace('/[^A-Za-z0-9_-]/', '', $rawCs);
            if ($cleanCs !== '' && strlen($cleanCs) >= 3) {
                update_user_meta($studentId, 'cnm_arena_callsign', substr($cleanCs, 0, 22));
            }
        }
        if (isset($payload['arena_crest'])) {
            $allowedCrests = ['nova', 'quantum', 'apex', 'prism', 'shield', 'orbit', 'spark', 'crown'];
            $crest = sanitize_key((string) $payload['arena_crest']);
            if (in_array($crest, $allowedCrests, true)) {
                update_user_meta($studentId, 'cnm_arena_crest', $crest);
            }
        }

        // Notifications
        if (isset($payload['notifications']) && is_array($payload['notifications'])) {
            $nt = $payload['notifications'];
            if (array_key_exists('inapp_weekly_review', $nt)) {
                $current['notifications']['inapp_weekly_review'] = !empty($nt['inapp_weekly_review']);
            }
            if (array_key_exists('inapp_due_recall', $nt)) {
                $current['notifications']['inapp_due_recall'] = !empty($nt['inapp_due_recall']);
            }
            if (array_key_exists('inapp_live_banner', $nt)) {
                $current['notifications']['inapp_live_banner'] = !empty($nt['inapp_live_banner']);
            }
            if (array_key_exists('email_digests', $nt)) {
                $current['notifications']['email_digests'] = !empty($nt['email_digests']);
                update_user_meta($studentId, 'cnm_settings_email_digests', !empty($nt['email_digests']) ? 1 : 0);
            }
            if (array_key_exists('email_live_reminders', $nt)) {
                $current['notifications']['email_live_reminders'] = !empty($nt['email_live_reminders']);
            }
            if (array_key_exists('email_doubt_replies', $nt)) {
                $current['notifications']['email_doubt_replies'] = !empty($nt['email_doubt_replies']);
            }
            if (array_key_exists('sponsor_alerts', $nt)) {
                $current['notifications']['sponsor_alerts'] = !empty($nt['sponsor_alerts']);
                update_user_meta($studentId, 'cnm_settings_sponsor_alerts', !empty($nt['sponsor_alerts']) ? 1 : 0);
            }
        }

        // 5. Weekly availability hours bridge (optional)
        if (isset($payload['weekly_availability']) && is_array($payload['weekly_availability'])) {
            $dailyInput = $payload['weekly_availability']['daily_hours'] ?? $payload['weekly_availability'];
            if (is_array($dailyInput)) {
                $cleanDaily = [];
                $days = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];
                foreach ($days as $day) {
                    if (isset($dailyInput[$day]) && is_numeric($dailyInput[$day])) {
                        $cleanDaily[$day] = max(0.0, min(16.0, (float)$dailyInput[$day]));
                    }
                }
                if (!empty($cleanDaily)) {
                    update_user_meta($studentId, 'cnm_weekly_availability_daily', $cleanDaily);
                }
            }
        }

        // 6. MVD floor hours bridge (optional, strictly wp_usermeta ONLY)
        if (isset($payload['mvd_floor']) && is_array($payload['mvd_floor'])) {
            if (isset($payload['mvd_floor']['mvd_hours']) && is_numeric($payload['mvd_floor']['mvd_hours'])) {
                update_user_meta($studentId, 'cnm_mvd_hours', max(0.5, min(12.0, (float)$payload['mvd_floor']['mvd_hours'])));
            }
            if (isset($payload['mvd_floor']['hero_hours']) && is_numeric($payload['mvd_floor']['hero_hours'])) {
                update_user_meta($studentId, 'cnm_hero_hours', max(1.0, min(16.0, (float)$payload['mvd_floor']['hero_hours'])));
            }
        } elseif (isset($payload['mvd_hours']) && is_numeric($payload['mvd_hours'])) {
            update_user_meta($studentId, 'cnm_mvd_hours', max(0.5, min(12.0, (float)$payload['mvd_hours'])));
        }
        if (isset($payload['hero_hours']) && is_numeric($payload['hero_hours'])) {
            update_user_meta($studentId, 'cnm_hero_hours', max(1.0, min(16.0, (float)$payload['hero_hours'])));
        }

        // 7. Persist unified array to wp_usermeta ONLY
        update_user_meta($studentId, 'cnm_student_preferences', $current);

        return [
            'success'   => true,
            'persisted' => true,
            'scope'     => 'user_meta',
            'prefs'     => $current,
            'message'   => 'Preferences updated successfully.'
        ];
    }

    /**
     * Update student account password.
     *
     * @param int $studentId
     * @param string $currentPassword
     * @param string $newPassword
     * @return array
     */
    public function updatePassword(int $studentId, string $currentPassword, string $newPassword): array
    {
        if ($studentId <= 0) {
            throw new InvalidArgumentException('Valid student ID required.', 400);
        }

        // Observers cannot mutate passwords
        if (function_exists('cnm_is_lang_observer_mode') && cnm_is_lang_observer_mode($studentId)) {
            throw new InvalidArgumentException('Observer accounts cannot change student password.', 403);
        }

        $user = get_userdata($studentId);
        if (!$user) {
            throw new InvalidArgumentException('Student user not found.', 404);
        }

        if (empty($currentPassword) || !wp_check_password($currentPassword, $user->user_pass, $studentId)) {
            throw new InvalidArgumentException('Current password does not match.', 422);
        }

        if (strlen($newPassword) < 8) {
            throw new InvalidArgumentException('New password must be at least 8 characters long.', 422);
        }

        wp_set_password($newPassword, $studentId);

        // Keep current session authenticated
        if (function_exists('wp_set_auth_cookie') && !headers_sent()) {
            @wp_set_auth_cookie($studentId, true);
        }

        return [
            'success' => true,
            'message' => 'Password updated successfully.'
        ];
    }

    /**
     * Revoke all other active sessions except the current session.
     *
     * @param int $studentId
     * @return array
     */
    public function revokeOtherSessions(int $studentId): array
    {
        if ($studentId <= 0) {
            throw new InvalidArgumentException('Valid student ID required.', 400);
        }

        if (function_exists('cnm_is_lang_observer_mode') && cnm_is_lang_observer_mode($studentId)) {
            throw new InvalidArgumentException('Observer accounts cannot revoke sessions.', 403);
        }

        $revokedCount = 0;
        if (class_exists('\\WP_Session_Tokens')) {
            $manager = \WP_Session_Tokens::get_instance($studentId);
            $token = function_exists('wp_get_session_token') ? wp_get_session_token() : '';
            if (!empty($token)) {
                $all = $manager->get_all();
                $revokedCount = max(0, count($all) - 1);
                $manager->destroy_others($token);
            }
        }

        return [
            'success'               => true,
            'active_sessions_count' => 1,
            'revoked_count'         => $revokedCount,
            'message'               => 'All other sessions have been logged out.'
        ];
    }

    /**
     * Revoke mentor shared snapshot.
     *
     * @param int $currentUserId
     * @param int $studentId
     * @param string $snapshotUid
     * @return array
     */
    public function revokeMentorShare(int $currentUserId, int $studentId, string $snapshotUid): array
    {
        if (empty($snapshotUid)) {
            throw new InvalidArgumentException('Snapshot UID is required.', 400);
        }

        if (class_exists('\\CNM\\Dashboard\\Services\\Rewire\\RewireContractsService')) {
            $contractsService = new \CNM\Dashboard\Services\Rewire\RewireContractsService();
            return $contractsService->revokeMentorShare($currentUserId, $studentId, $snapshotUid);
        }

        return [
            'success' => true,
            'message' => 'Mentor share revoked.'
        ];
    }

    /**
     * Reset student preferences to defaults.
     *
     * @param int $studentId
     * @return array
     */
    public function resetDefaults(int $studentId): array
    {
        if ($studentId <= 0) {
            throw new InvalidArgumentException('Valid student ID required.', 400);
        }

        if (function_exists('cnm_is_lang_observer_mode') && cnm_is_lang_observer_mode($studentId)) {
            throw new InvalidArgumentException('Observer accounts cannot reset preferences.', 403);
        }

        $defaults = cnm_get_default_student_preferences();

        // Update unified usermeta
        update_user_meta($studentId, 'cnm_student_preferences', $defaults);

        // Sync legacy mirrors
        update_user_meta($studentId, 'cnm_ui_lang', 'en');
        update_user_meta($studentId, 'cnm_daily_vibe_mode', 'flow');
        update_user_meta($studentId, 'cnm_reconnect_playback_speed', 1.0);
        update_user_meta($studentId, 'cnm_dopamine_sound_fx', 1);
        update_user_meta($studentId, 'cnm_rw_bio_chime', '1');
        update_user_meta($studentId, 'cnm_settings_email_digests', 1);
        update_user_meta($studentId, 'cnm_settings_sponsor_alerts', 1);

        if (!headers_sent()) {
            setcookie('cnm_ui_lang', 'en', time() + (365 * 86400), '/', '', false, false);
        }

        return [
            'success' => true,
            'prefs'   => $defaults,
            'message' => 'Preferences have been reset to defaults.'
        ];
    }
}

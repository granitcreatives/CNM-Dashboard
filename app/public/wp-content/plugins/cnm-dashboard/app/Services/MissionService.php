<?php
namespace CNM\Dashboard\Services;

use CNM\Dashboard\Contracts\MissionServiceInterface;
use CNM\Dashboard\DTOs\MissionsSummaryDTO;
use CNM\Dashboard\DTOs\StreakDTO;

/**
 * Real database-driven implementation for Mission and Streak Service.
 */
class MissionService implements MissionServiceInterface {
    protected $wpdb;
    protected ?StudyActivityService $studyActivityService;

    public function __construct(?object $wpdb = null, ?StudyActivityService $studyActivityService = null) {
        if ($wpdb !== null) {
            $this->wpdb = $wpdb;
        } else {
            global $wpdb;
            $this->wpdb = $wpdb;
        }
        $this->studyActivityService = $studyActivityService;
    }

    protected function supportsTableMetadataChecks(object $db): bool {
        return method_exists($db, 'suppress_errors');
    }

    protected function runCheckedDbQuery(object $db, callable $queryFn, string $context): mixed {
        $prevSuppress = null;
        if (method_exists($db, 'suppress_errors')) {
            $prevSuppress = $db->suppress_errors(true);
        }
        if (property_exists($db, 'last_error') || isset($db->last_error)) {
            $db->last_error = '';
        }

        try {
            $result = $queryFn($db);
        } finally {
            if ($prevSuppress !== null && method_exists($db, 'suppress_errors')) {
                $db->suppress_errors($prevSuppress);
            }
        }

        $lastError = (property_exists($db, 'last_error') || isset($db->last_error))
            ? trim((string) $db->last_error)
            : '';
        if ($result === false || $lastError !== '') {
            throw new \RuntimeException(sprintf(
                'Database query failed during %s%s',
                $context,
                $lastError !== '' ? (': ' . $lastError) : '.'
            ));
        }

        return $result;
    }

    protected function tableExistsChecked(object $db, string $table, string $context): bool {
        if (!$this->supportsTableMetadataChecks($db)) {
            return true;
        }

        $found = $this->runCheckedDbQuery(
            $db,
            fn($adapter) => $adapter->get_var($adapter->prepare('SHOW TABLES LIKE %s', $table)),
            "{$context} (table check: {$table})"
        );

        return is_string($found) && $found === $table;
    }

    /**
     * Retrieve the daily missions summary progress metrics.
     *
     * @param int $userId
     * @return MissionsSummaryDTO
     */
    public function getMissionsSummary(int $userId): MissionsSummaryDTO {
        $moduleService = cnm_app(\CNM\Dashboard\Modules\MissionEngine\Services\MissionService::class);
        $missions = $moduleService->getDailyMissions($userId, date('Y-m-d'));

        $completedCount = 0;
        $totalCount = count($missions);
        $missionsList = [];

        foreach ($missions as $m) {
            $isCompleted = (bool) $m->isCompleted;
            if ($isCompleted) {
                $completedCount++;
            }
            $missionsList[] = [
                'id' => $m->missionId,
                'title' => $m->missionTitle,
                'type' => $m->missionSlot === 1 ? 'habit' : 'study_timer',
                'status' => $isCompleted ? 'completed' : 'pending'
            ];
        }

        return new MissionsSummaryDTO($completedCount, $totalCount, $missionsList);
    }

    /**
     * Compute the student's study streak metrics without mutating the database (safe for GET requests / reloads).
     */
    public function getStreakSummaryReadOnly(int $userId): StreakDTO {
        return $this->computeStreakSummaryInternal($userId, false);
    }

    /**
     * Retrieve the student's study streak metrics and persist the computed streak row.
     *
     * @param int $userId
     * @return StreakDTO
     */
    public function getStreakSummary(int $userId): StreakDTO {
        return $this->computeStreakSummaryInternal($userId, true);
    }

    /**
     * Shared streak computation respecting the student's configured timezone and checking DB read errors immediately.
     */
    protected function computeStreakSummaryInternal(int $userId, bool $persist): StreakDTO {
        $db = $this->wpdb ?? ($GLOBALS['wpdb'] ?? null);
        if (!is_object($db)) {
            throw new \RuntimeException('Database adapter unavailable during streak summary computation.');
        }

        $table = $db->prefix . 'cnm_streaks';
        $hasStreakTable = $this->tableExistsChecked($db, $table, 'streak_summary_streaks');

        $row = null;
        if ($hasStreakTable) {
            $row = $this->runCheckedDbQuery(
                $db,
                fn($adapter) => $adapter->get_row($adapter->prepare(
                    "SELECT * FROM {$table} WHERE student_id = %d LIMIT 1",
                    $userId
                )),
                'streak_summary_select'
            );
        }

        $freezeCards = $row ? (int) $row->freeze_tokens : 0;
        $isFrozen = $row ? (bool) $row->is_frozen : false;

        // Calculate the streak dynamically from meaningful study days using the same checked DB adapter
        if ($this->studyActivityService !== null) {
            $studyService = $this->studyActivityService;
        } elseif ($this->wpdb !== null && $this->wpdb !== ($GLOBALS['wpdb'] ?? null)) {
            $studyService = new StudyActivityService($db);
        } elseif (function_exists('cnm_app')) {
            $studyService = cnm_app(StudyActivityService::class);
        } else {
            $studyService = new StudyActivityService($db);
        }

        $dates = array_values(array_unique($studyService->getMeaningfulStudyDays($userId)));

        // Sort dates descending
        usort($dates, static function ($a, $b) {
            return strcmp((string) $b, (string) $a);
        });

        $currentStreak = 0;
        $lastActiveDate = 'Never';

        if (!empty($dates)) {
            $lastActiveDate = $dates[0];
            try {
                $planSvc = function_exists('cnm_app')
                    ? cnm_app(\CNM\Dashboard\App\Services\Refocus\PlanJourneyService::class)
                    : new \CNM\Dashboard\App\Services\Refocus\PlanJourneyService();
                $nowDt = $planSvc->resolveStudentNow($userId);
                $today = $nowDt->format('Y-m-d');
                $yesterday = $nowDt->modify('-1 day')->format('Y-m-d');
            } catch (\Throwable $e) {
                $today = date('Y-m-d');
                $yesterday = date('Y-m-d', strtotime('-1 day'));
            }

            // Check if streak is active (completed today or yesterday in student timezone, or is frozen)
            if ($dates[0] === $today || $dates[0] === $yesterday || $isFrozen) {
                $currentStreak = 1;
                for ($i = 0; $i < count($dates) - 1; $i++) {
                    $d1 = new \DateTime($dates[$i]);
                    $d2 = new \DateTime($dates[$i + 1]);
                    $diff = $d1->diff($d2)->days;
                    if ($diff === 1) {
                        $currentStreak++;
                    } elseif ($diff === 0) {
                        continue;
                    } else {
                        break;
                    }
                }
            }
        }

        if ($persist && $hasStreakTable) {
            if ($row) {
                $this->runCheckedDbQuery(
                    $db,
                    fn($adapter) => $adapter->update(
                        $table,
                        [
                            'current_streak'   => $currentStreak,
                            'last_active_date' => $lastActiveDate,
                        ],
                        ['student_id' => $userId]
                    ),
                    'streak_summary_update'
                );
            } else {
                $this->runCheckedDbQuery(
                    $db,
                    fn($adapter) => $adapter->insert(
                        $table,
                        [
                            'student_id'       => $userId,
                            'current_streak'   => $currentStreak,
                            'is_frozen'        => $isFrozen ? 1 : 0,
                            'freeze_tokens'    => $freezeCards,
                            'last_active_date' => $lastActiveDate,
                        ]
                    ),
                    'streak_summary_insert'
                );
            }
        }

        return new StreakDTO($currentStreak, $isFrozen, $freezeCards, $lastActiveDate);
    }
}

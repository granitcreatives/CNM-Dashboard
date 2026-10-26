<?php
namespace CNM\Dashboard\Modules\MissionEngine\Services;

use CNM\Dashboard\Contracts\EventDispatcherInterface;
use CNM\Dashboard\Modules\MissionEngine\Database\MissionRepository;
use CNM\Dashboard\Modules\MissionEngine\DTOs\MissionDTO;
use CNM\Dashboard\Modules\MissionEngine\Events\MissionGenerated;
use CNM\Dashboard\Modules\MissionEngine\Events\MissionStarted;
use CNM\Dashboard\Modules\MissionEngine\Events\MissionCompleted;
use Exception;

/**
 * Service orchestrating mission daily generations, manual completions, and autoloader triggers.
 */
class MissionService {
    protected MissionRepository $repository;
    protected MissionGenerator $generator;
    protected EventDispatcherInterface $dispatcher;

    /**
     * Constructor.
     *
     * @param MissionRepository        $repository
     * @param MissionGenerator         $generator
     * @param EventDispatcherInterface $dispatcher
     */
    public function __construct(
        MissionRepository $repository,
        MissionGenerator $generator,
        EventDispatcherInterface $dispatcher
    ) {
        $this->repository = $repository;
        $this->generator = $generator;
        $this->dispatcher = $dispatcher;
    }

    /**
     * Get or generate daily missions checklist.
     *
     * @param int    $studentId
     * @param string $date
     * @param bool   $forceRegenerate
     * @return array Array of MissionDTOs
     */
    public function getDailyMissions(int $studentId, string $date = null, bool $forceRegenerate = false): array {
        if (!$date) {
            $date = date('Y-m-d');
        }

        $existing = $this->repository->getMissionsForDay($studentId, $date);

        if (empty($existing) || $forceRegenerate) {
            if (!empty($existing)) {
                global $wpdb;
                $table = $this->repository->getTableName();
                $wpdb->delete($table, ['student_id' => $studentId, 'assigned_date' => $date]);
            }

            $generated = $this->generator->generate($studentId, $date, 1);
            foreach ($generated as $slot => $data) {
                $this->repository->insert($data);
            }

            $existing = $this->repository->getMissionsForDay($studentId, $date);
            $dtos = array_map(fn($row) => new MissionDTO((array) $row), $existing);
            
            $payload = array_map(fn($d) => $d->toArray(), $dtos);
            $this->dispatcher->dispatch(new MissionGenerated($studentId, $payload));
        } else {
            $dtos = array_map(fn($row) => new MissionDTO((array) $row), $existing);
        }

        $this->evaluateAutoCompletions($studentId, $dtos, $date);

        return $dtos;
    }

    protected function evaluateAutoCompletions(int $studentId, array &$dtos, string $date): void {
        global $wpdb;
        
        foreach ($dtos as $dto) {
            if ($dto->isCompleted) {
                continue;
            }
 
            if ($dto->missionTitle === 'Complete morning REWIRE check-in') {
                $table_rewire = $wpdb->prefix . 'cnm_rewire_logs';
                $table_rise = $wpdb->prefix . 'cnm_rise_logs';
                $countRewire = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$table_rewire} 
                     WHERE student_id = %d AND DATE(logged_at) = %s",
                    $studentId,
                    $date
                ));
                $countRise = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$table_rise} 
                     WHERE student_id = %d AND logged_date = %s AND morning_routine_completed = 1",
                    $studentId,
                    $date
                ));
                if ($countRewire > 0 || $countRise > 0) {
                    $this->completeMission($studentId, $dto->missionSlot, $date);
                    $updated = $this->repository->findBySlot($studentId, $dto->missionSlot, $date);
                    if ($updated) {
                        $dto->missionStatus = $updated['mission_status'];
                        $dto->isCompleted = (bool) $updated['is_completed'];
                    }
                    if ($countRise == 0) {
                        $this->syncRoutineToRiseLogs($studentId, $date, 'morning_routine_completed');
                    }
                }
            } elseif ($dto->missionTitle === 'Complete a 25-minute focus session') {
                $table_sessions = $wpdb->prefix . 'cnm_focus_sessions';
                $table_rise = $wpdb->prefix . 'cnm_rise_logs';
                $countSession = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$table_sessions} 
                     WHERE student_id = %d AND DATE(completed_at) = %s AND duration_seconds >= 1500",
                    $studentId,
                    $date
                ));
                $countRise = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$table_rise} 
                     WHERE student_id = %d AND logged_date = %s AND study_routine_completed = 1",
                    $studentId,
                    $date
                ));
                if ($countSession > 0 || $countRise > 0) {
                    $this->completeMission($studentId, $dto->missionSlot, $date);
                    $updated = $this->repository->findBySlot($studentId, $dto->missionSlot, $date);
                    if ($updated) {
                        $dto->missionStatus = $updated['mission_status'];
                        $dto->isCompleted = (bool) $updated['is_completed'];
                    }
                    if ($countRise == 0) {
                        $this->syncRoutineToRiseLogs($studentId, $date, 'study_routine_completed');
                    }
                }
            } elseif ($dto->missionTitle === 'Log evening study reflections' || $dto->missionTitle === 'Complete evening study reflection') {
                $table_dumps = $wpdb->prefix . 'cnm_brain_dump_logs';
                $table_rise = $wpdb->prefix . 'cnm_rise_logs';
                $countDump = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$table_dumps} 
                     WHERE student_id = %d AND DATE(logged_at) = %s",
                    $studentId,
                    $date
                ));
                $countRise = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$table_rise} 
                     WHERE student_id = %d AND logged_date = %s AND evening_routine_completed = 1",
                    $studentId,
                    $date
                ));
                if ($countDump > 0 || $countRise > 0) {
                    $this->completeMission($studentId, $dto->missionSlot, $date);
                    $updated = $this->repository->findBySlot($studentId, $dto->missionSlot, $date);
                    if ($updated) {
                        $dto->missionStatus = $updated['mission_status'];
                        $dto->isCompleted = (bool) $updated['is_completed'];
                    }
                    if ($countRise == 0) {
                        $this->syncRoutineToRiseLogs($studentId, $date, 'evening_routine_completed');
                    }
                }
            } elseif ($dto->missionTitle === 'Complete a Brain Dump session') {
                $table_dumps = $wpdb->prefix . 'cnm_brain_dump_logs';
                $countDump = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$table_dumps} 
                     WHERE student_id = %d AND DATE(logged_at) = %s",
                    $studentId,
                    $date
                ));
                if ($countDump > 0) {
                    $this->completeMission($studentId, $dto->missionSlot, $date);
                    $updated = $this->repository->findBySlot($studentId, $dto->missionSlot, $date);
                    if ($updated) {
                        $dto->missionStatus = $updated['mission_status'];
                        $dto->isCompleted = (bool) $updated['is_completed'];
                    }
                }
            }
        }
    }

    /**
     * Synchronize Routine completion state to cnm_rise_logs.
     */
    protected function syncRoutineToRiseLogs(int $studentId, string $date, string $column): void {
        global $wpdb;
        $table_rise = $wpdb->prefix . 'cnm_rise_logs';
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT log_id FROM {$table_rise} WHERE student_id = %d AND logged_date = %s LIMIT 1",
            $studentId,
            $date
        ));
        if ($existing) {
            $wpdb->update($table_rise, [$column => 1], ['log_id' => $existing->log_id]);
        } else {
            $wpdb->insert($table_rise, [
                'student_id' => $studentId,
                'logged_date' => $date,
                $column => 1,
                'confidence_score' => 5,
                'self_reported_readiness' => 5,
                'study_performance_rating' => 5,
                'focus_hours_manual' => 0.0,
                'exam_state' => 'On Track'
            ]);
        }

        // Invalidate cache
        try {
            $cache = cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class);
            $cache->delete("dashboard:{$studentId}");
        } catch (\Exception $e) {
            error_log("CNM Mission Service - Cache delete fail: " . $e->getMessage());
        }

        // Trigger readiness recalculation cascade
        $container = \CNM\Dashboard\App\Container::getInstance();
        if ($container->has(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class)) {
            try {
                $readinessService = $container->make(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class);
                $readinessService->recalculateReadiness($studentId);
            } catch (\Exception $e) {
                error_log("CNM Mission Service - Routine Sync recalculate fail: " . $e->getMessage());
            }
        }
    }

    /**
     * Start a mission slot.
     *
     * @param int    $studentId
     * @param int    $slot
     * @param string $date
     * @return MissionDTO
     * @throws Exception
     */
    public function startMission(int $studentId, int $slot, string $date = null): MissionDTO {
        if (!$date) {
            $date = date('Y-m-d');
        }

        $existing = $this->repository->findBySlot($studentId, $slot, $date);
        if (!$existing) {
            throw new Exception("Mission slot record not found.");
        }

        if ($existing['mission_status'] === 'Pending') {
            $this->repository->updateSlotStatus($studentId, $slot, $date, [
                'mission_status' => 'Started'
            ]);
            $existing = $this->repository->findBySlot($studentId, $slot, $date);
        }

        $dto = new MissionDTO((array) $existing);
        $this->dispatcher->dispatch(new MissionStarted($studentId, $dto->toArray()));
        return $dto;
    }

    /**
     * Complete a mission slot.
     *
     * @param int    $studentId
     * @param int    $slot
     * @param string $date
     * @return MissionDTO
     * @throws Exception
     */
    public function completeMission(int $studentId, int $slot, string $date = null): MissionDTO {
        if (!$date) {
            $date = date('Y-m-d');
        }

        $existing = $this->repository->findBySlot($studentId, $slot, $date);
        if (!$existing) {
            throw new Exception("Mission slot record not found.");
        }

        if (!$existing['is_completed']) {
            $this->repository->updateSlotStatus($studentId, $slot, $date, [
                'mission_status' => 'Completed',
                'is_completed' => 1
            ]);
            $existing = $this->repository->findBySlot($studentId, $slot, $date);

            // Log to cnm_mission_completions
            global $wpdb;
            $wpdb->insert($wpdb->prefix . 'cnm_mission_completions', [
                'mission_id' => (int) ($existing['mission_slot'] ?? $slot),
                'student_id' => $studentId,
                'completed_at' => date('Y-m-d H:i:s')
            ]);

            // Check if this is the student's first mission completion
            $totalMissionsCompleted = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_mission_completions WHERE student_id = %d",
                $studentId
            ));
            if ($totalMissionsCompleted <= 1) {
                $now = current_time('mysql');
                $actionId = "first_mission_{$studentId}_{$slot}";
                $outboxPayload = [
                    'student_id'    => $studentId,
                    'mission_slot'  => $slot,
                    'mission_title' => $existing['mission_title'] ?? "Mission Slot {$slot}",
                    'completed_at'  => $now,
                ];
                $payloadJson = wp_json_encode($outboxPayload);
                $payloadHash = hash('sha256', $payloadJson);

                $wpdb->insert($wpdb->prefix . 'cnm_outbox_events', [
                    'event_uuid'   => wp_generate_uuid4(),
                    'action_id'    => $actionId,
                    'student_id'   => $studentId,
                    'tool_type'    => 'mission',
                    'tool_key'     => 'daily_mission',
                    'event_type'   => 'first_mission_completed',
                    'payload'      => $payloadJson,
                    'payload_hash' => $payloadHash,
                    'status'       => 'pending',
                    'attempts'     => 0,
                    'max_attempts' => 5,
                    'created_at'   => $now,
                    'updated_at'   => $now,
                ]);

                try {
                    $journeyService = new \CNM\Dashboard\Services\Onboarding\OnboardingJourneyService();
                    $journeyService->syncStaffTasks($studentId);
                } catch (\Throwable $e) {}
            }

            // Award persistent XP
            $xpService = cnm_app(\CNM\Dashboard\Services\XPService::class);
            if ($xpService) {
                $xpService->awardXP(
                    $studentId,
                    \CNM\Dashboard\Services\XPPolicy::DAILY_MISSION,
                    'mission',
                    "{$date}_slot_{$slot}"
                );

                // Check for core completions set bonus (slots 1-3 all completed)
                $todayMissions = $this->repository->getMissionsForDay($studentId, $date);
                $completedCoreCount = 0;
                foreach ($todayMissions as $m) {
                    $mSlot = (int)$m['mission_slot'];
                    $isComp = (bool)$m['is_completed'] || $m['mission_status'] === 'Completed';
                    if ($mSlot >= 1 && $mSlot <= 3 && $isComp) {
                        $completedCoreCount++;
                    }
                }
                if ($completedCoreCount === 3) {
                    $xpService->awardXP(
                        $studentId,
                        \CNM\Dashboard\Services\XPPolicy::ALL_CORE_MISSIONS_BONUS,
                        'mission_all_core',
                        "{$date}_all_core"
                    );
                }
            }
        }

        $dto = new MissionDTO((array) $existing);
        $this->dispatcher->dispatch(new MissionCompleted($studentId, $dto->toArray()));
        return $dto;
    }

    /**
     * Generate bonus set of missions (slots 4-6) for today.
     *
     * @param int    $studentId
     * @param string $date
     * @return array Array of all daily MissionDTOs (slots 1-6)
     * @throws Exception
     */
    public function generateBonusSet(int $studentId, string $date = null): array {
        if (!$date) {
            $date = date('Y-m-d');
        }

        $existing = $this->repository->getMissionsForDay($studentId, $date);
        
        // 1. Verify existing set is completed
        $completedSet1 = true;
        $slotsFound = [];
        foreach ($existing as $m) {
            $slot = (int)$m['mission_slot'];
            $slotsFound[] = $slot;
            if ($slot >= 1 && $slot <= 3) {
                if (!(bool)$m['is_completed']) {
                    $completedSet1 = false;
                }
            }
        }

        if (count(array_intersect([1, 2, 3], $slotsFound)) < 3) {
            throw new Exception("Set 1 must be generated first.");
        }

        if (!$completedSet1) {
            throw new Exception("All 3 missions in Set 1 must be completed before generating a bonus set.");
        }

        // 2. Verify bonus set does not already exist
        if (in_array(4, $slotsFound) || in_array(5, $slotsFound) || in_array(6, $slotsFound)) {
            throw new Exception("Bonus set already exists for today.");
        }

        // 3. Generate Set 2
        $generated = $this->generator->generate($studentId, $date, 2);
        foreach ($generated as $slot => $data) {
            $this->repository->insert($data);
        }

        $allMissions = $this->repository->getMissionsForDay($studentId, $date);
        $dtos = array_map(fn($row) => new MissionDTO((array) $row), $allMissions);
        
        // Dispatch event
        $newDtos = array_filter($dtos, fn($d) => $d->missionSlot >= 4);
        $payload = array_map(fn($d) => $d->toArray(), $newDtos);
        $this->dispatcher->dispatch(new MissionGenerated($studentId, $payload));

        $this->evaluateAutoCompletions($studentId, $dtos, $date);

        return $dtos;
    }
}

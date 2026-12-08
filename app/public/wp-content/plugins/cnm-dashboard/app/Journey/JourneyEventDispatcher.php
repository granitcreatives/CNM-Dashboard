<?php
namespace CNM\Dashboard\Journey;

use CNM\Dashboard\Database\LearningLedgerRepository;
use CNM\Dashboard\Contracts\EventInterface;

/**
 * JourneyEventDispatcher — Single responsibility: register listeners on existing
 * WordPress hooks fired by the V1 EventDispatcher and forward to the normalizer.
 *
 * This class contains NO business logic. It only:
 *  - Registers add_action listeners
 *  - Generates a correlation_id for each originating WordPress request
 *  - Routes EventInterface objects to the normalizer
 */
class JourneyEventDispatcher {
    /**
     * @var JourneyEventNormalizer
     */
    protected JourneyEventNormalizer $normalizer;

    /**
     * @var LearningLedgerRepository
     */
    protected LearningLedgerRepository $repository;

    /**
     * Per-request correlation_id cache (keyed by originating hook name).
     *
     * @var array<string, string>
     */
    protected array $correlationMap = [];

    /**
     * Constructor.
     *
     * @param JourneyEventNormalizer   $normalizer
     * @param LearningLedgerRepository $repository
     */
    public function __construct(JourneyEventNormalizer $normalizer, LearningLedgerRepository $repository) {
        $this->normalizer = $normalizer;
        $this->repository = $repository;
    }

    /**
     * Register all V1 domain-event hook listeners.
     * Called once during plugin boot.
     *
     * @return void
     */
    public function registerListeners(): void {
        // Map: WordPress hook name => Journey event type constant
        // These fire EventInterface objects from existing EventDispatcher infrastructure.
        $hookMap = [
            'cnm_event_TestAttemptSubmitted'   => 'TEST_COMPLETED',
            'cnm_event_FocusSessionCompleted'  => 'FOCUS_SESSION_COMPLETED',
            'cnm_event_MissionCompleted'       => 'MISSION_COMPLETED',
            'cnm_event_ReadinessRecalculated'  => 'READINESS_CHANGED',
            'cnm_event_RankPredicted'          => 'RANK_CHANGED',
            'cnm_event_PotentialRankPredicted' => 'RANK_CHANGED',
            'cnm_event_WeaknessDetected'       => 'WEAKNESS_IDENTIFIED',
            'cnm_event_WeaknessResolved'       => 'WEAKNESS_IMPROVED',
            'cnm_event_WeaknessUpdated'        => 'WEAKNESS_UPDATED',
            'cnm_event_MissionGenerated'       => 'MISSION_GENERATED',
            'cnm_event_MissionStarted'         => 'MISSION_STARTED',
        ];

        foreach ($hookMap as $wpHook => $journeyType) {
            add_action($wpHook, function(EventInterface $event) use ($journeyType, $wpHook) {
                $this->dispatch($event, $journeyType, $wpHook);
            }, 20, 1);
        }

        // Map: Raw WordPress hooks (int $studentId, array $data) for modules that
        // do not use the EventInterface pattern. Brain Dump, REWIRE, RISE, Planner, Streak.
        $rawHookMap = [
            'cnm_brain_dump_written'      => 'BRAIN_DUMP_WRITTEN',
            'cnm_rewire_session_logged'   => 'REWIRE_SESSION_LOGGED',
            'cnm_rise_routine_logged'     => 'RISE_ROUTINE_LOGGED',
            'cnm_planner_task_completed'  => 'PLANNER_TASK_COMPLETED',
            'cnm_streak_incremented'      => 'STREAK_INCREMENTED',
        ];

        foreach ($rawHookMap as $wpHook => $journeyType) {
            add_action($wpHook, function(int $studentId, array $data = []) use ($journeyType, $wpHook) {
                $this->dispatchRaw($studentId, $data, $journeyType, $wpHook);
            }, 20, 2);
        }
    }

    /**
     * Dispatch a captured EventInterface into the Journey pipeline.
     *
     * @param EventInterface $event         The domain event from V1.
     * @param string         $journeyType   The canonical Journey event type string.
     * @param string         $originHook    The WordPress hook that triggered this dispatch.
     * @return void
     */
    public function dispatch(EventInterface $event, string $journeyType, string $originHook): void {
        try {
            $correlationId = $this->getOrCreateCorrelationId($originHook);

            $normalizedEvent = $this->normalizer->normalize($event, $journeyType, $correlationId);

            if (!$normalizedEvent) {
                return;
            }

            $eventId = $this->repository->saveEvent($normalizedEvent);

            if ($eventId) {
                $normalizedEvent['event_id'] = $eventId;
                // Publish to the post-persistence hook — consumed by AI, Parent Reports, etc.
                do_action('cnm_journey_event_recorded', $normalizedEvent);
            }
        } catch (\Throwable $e) {
            // Fault isolation: log error but never interrupt V1 workflows.
            error_log(sprintf(
                '[CNM Journey Pipeline] Failed to record event [%s] for student [%d]: %s',
                $journeyType,
                $event->getStudentId(),
                $e->getMessage()
            ));
        }
    }

    /**
     * Generate a new UUIDv4 correlation_id.
     *
     * @return string
     */
    public function generateCorrelationId(): string {
        return function_exists('wp_generate_uuid4')
            ? wp_generate_uuid4()
            : sprintf(
                '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
                random_int(0, 0xffff), random_int(0, 0xffff),
                random_int(0, 0xffff),
                random_int(0, 0x0fff) | 0x4000,
                random_int(0, 0x3fff) | 0x8000,
                random_int(0, 0xffff), random_int(0, 0xffff), random_int(0, 0xffff)
            );
    }

    /**
     * Return or create a per-request correlation_id for the given origin.
     * All events from the same originating action share one ID.
     *
     * @param string $originHook
     * @return string
     */
    protected function getOrCreateCorrelationId(string $originHook): string {
        if (!isset($this->correlationMap[$originHook])) {
            $this->correlationMap[$originHook] = $this->generateCorrelationId();
        }
        return $this->correlationMap[$originHook];
    }

    /**
     * Dispatch a raw (studentId + data) payload into the Journey pipeline.
     * Used for modules that do not implement EventInterface (Brain Dump, REWIRE, RISE, etc.).
     *
     * @param int    $studentId
     * @param array  $data       Raw module payload.
     * @param string $journeyType Canonical Journey event type.
     * @param string $originHook  The originating WordPress hook name.
     * @return void
     */
    public function dispatchRaw(int $studentId, array $data, string $journeyType, string $originHook): void {
        try {
            $correlationId = !empty($data['correlation_id']) ? (string) $data['correlation_id'] : $this->getOrCreateCorrelationId($originHook);

            $normalizedEvent = $this->normalizer->normalizeRaw($studentId, $data, $journeyType, $correlationId);

            if (!$normalizedEvent) {
                throw new \Exception("Failed to normalize raw Journey event for type '{$journeyType}'.");
            }

            $eventId = $this->repository->saveEvent($normalizedEvent);

            if (!$eventId) {
                throw new \Exception("Failed to persist Journey event in repository for type '{$journeyType}'.");
            }

            $normalizedEvent['event_id'] = $eventId;
            do_action('cnm_journey_event_recorded', $normalizedEvent);
        } catch (\Throwable $e) {
            error_log(sprintf(
                '[CNM Journey Pipeline] Failed to record raw event [%s] for student [%d]: %s',
                $journeyType,
                $studentId,
                $e->getMessage()
            ));
            throw $e;
        }
    }
}

<?php
namespace CNM\Dashboard\Services;

use CNM\Dashboard\Database\LearningLedgerRepository;
use CNM\Dashboard\Journey\JourneyEventNormalizer;

/**
 * OnboardingJourneySeeder — Automatically seeds initial onboarding events into
 * the Learning Ledger for new student accounts so the dashboard is active from Day 1.
 */
class OnboardingJourneySeeder {
    protected LearningLedgerRepository $ledgerRepo;

    /**
     * Constructor.
     *
     * @param LearningLedgerRepository $ledgerRepo
     */
    public function __construct(LearningLedgerRepository $ledgerRepo) {
        $this->ledgerRepo = $ledgerRepo;
    }

    /**
     * Seed onboarding Journey events if the student has no recorded events yet.
     *
     * @param int $studentId
     * @return bool True if seeded, false if already has events.
     */
    public function seedIfNewStudent(int $studentId): bool {
        if ($studentId <= 0) {
            return false;
        }

        // Check if student already has events in the Learning Ledger
        $existing = $this->ledgerRepo->fetchRecentEvents($studentId, 1);
        if (!empty($existing)) {
            return false; // Student is not new
        }

        $now = current_time('mysql');
        $correlationId = function_exists('wp_generate_uuid4')
            ? wp_generate_uuid4()
            : sprintf(
                '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
                random_int(0, 0xffff), random_int(0, 0xffff), random_int(0, 0xffff),
                random_int(0, 0x0fff) | 0x4000, random_int(0, 0x3fff) | 0x8000,
                random_int(0, 0xffff), random_int(0, 0xffff), random_int(0, 0xffff)
            );

        $eventsToSeed = [
            [
                'student_id'     => $studentId,
                'event_type'     => 'SYSTEM_RECOMMENDATION',
                'event_version'  => 1,
                'correlation_id' => $correlationId,
                'category'       => 'growth',
                'importance'     => 'high',
                'title'          => null,
                'subtitle'       => null,
                'score'          => 0.00,
                'xp_earned'      => 50,
                'visibility'     => JourneyEventNormalizer::VIS_ALL,
                'payload_json'   => wp_json_encode([
                    'message' => '🎉 Welcome to CNM Student OS!',
                    'reason'  => 'Your journey to JEE/NEET rank improvement begins today. Diagnostic engines ready.',
                ]),
                'metadata_json'  => wp_json_encode(['source' => 'onboarding_seeder']),
                'occurred_at'    => date('Y-m-d H:i:s', strtotime('-10 minutes')),
            ],
            [
                'student_id'     => $studentId,
                'event_type'     => 'MISSION_GENERATED',
                'event_version'  => 1,
                'correlation_id' => $correlationId,
                'category'       => 'routine',
                'importance'     => 'medium',
                'title'          => null,
                'subtitle'       => null,
                'score'          => 0.00,
                'xp_earned'      => 0,
                'visibility'     => JourneyEventNormalizer::VIS_ALL,
                'payload_json'   => wp_json_encode([
                    'count'         => 1,
                    'mission_title' => '🎯 First Victory: Complete your first 25-minute focus session today.',
                ]),
                'metadata_json'  => wp_json_encode(['source' => 'onboarding_seeder']),
                'occurred_at'    => date('Y-m-d H:i:s', strtotime('-5 minutes')),
            ],
        ];

        foreach ($eventsToSeed as $evData) {
            $this->ledgerRepo->saveEvent($evData);
        }

        return true;
    }
}

<?php
namespace CNM\Dashboard\DTOs;

/**
 * Combined Value Object wrapping all individual domain DTOs compiled from separate services.
 */
class DashboardAggregatedData {
    public ReadinessDTO $readiness;
    public MissionsSummaryDTO $missions;
    public StreakDTO $streak;
    public BrainDumpDTO $brainDump;
    public WeaknessRadarDTO $weaknesses;
    public NotificationsSummaryDTO $notifications;

    public function __construct(
        ReadinessDTO $readiness,
        MissionsSummaryDTO $missions,
        StreakDTO $streak,
        BrainDumpDTO $brainDump,
        WeaknessRadarDTO $weaknesses,
        NotificationsSummaryDTO $notifications
    ) {
        $this->readiness = $readiness;
        $this->missions = $missions;
        $this->streak = $streak;
        $this->brainDump = $brainDump;
        $this->weaknesses = $weaknesses;
        $this->notifications = $notifications;
    }
}

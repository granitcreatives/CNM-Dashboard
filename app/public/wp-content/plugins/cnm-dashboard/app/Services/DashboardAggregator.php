<?php
namespace CNM\Dashboard\Services;

use CNM\Dashboard\Contracts\ReadinessServiceInterface;
use CNM\Dashboard\Contracts\MissionServiceInterface;
use CNM\Dashboard\Contracts\BrainDumpServiceInterface;
use CNM\Dashboard\Contracts\WeaknessRadarServiceInterface;
use CNM\Dashboard\Contracts\NotificationServiceInterface;
use CNM\Dashboard\DTOs\DashboardAggregatedData;

/**
 * Aggregator collecting strongly typed DTO payloads from modular microservices.
 */
class DashboardAggregator {
    protected ReadinessServiceInterface $readiness;
    protected MissionServiceInterface $missions;
    protected BrainDumpServiceInterface $brainDump;
    protected WeaknessRadarServiceInterface $weaknesses;
    protected NotificationServiceInterface $notifications;

    public function __construct(
        ReadinessServiceInterface $readiness,
        MissionServiceInterface $missions,
        BrainDumpServiceInterface $brainDump,
        WeaknessRadarServiceInterface $weaknesses,
        NotificationServiceInterface $notifications
    ) {
        $this->readiness = $readiness;
        $this->missions = $missions;
        $this->brainDump = $brainDump;
        $this->weaknesses = $weaknesses;
        $this->notifications = $notifications;
    }

    /**
     * Gather payloads and bundle them into DashboardAggregatedData.
     *
     * @param int $userId
     * @return DashboardAggregatedData
     */
    public function aggregate(int $userId): DashboardAggregatedData {
        return new DashboardAggregatedData(
            $this->readiness->getReadinessSummary($userId),
            $this->missions->getMissionsSummary($userId),
            $this->missions->getStreakSummary($userId),
            $this->brainDump->getDumpSummary($userId),
            $this->weaknesses->getWeaknesses($userId),
            $this->notifications->getNotifications($userId)
        );
    }
}

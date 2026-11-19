<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Reinforce;

use CNM\Dashboard\Database\Reinforce\ReinforceDrillRepository;
use CNM\Dashboard\Database\Reinforce\ReinforcePracticeRepository;
use RuntimeException;

/**
 * REINFORCE Drill Service (Slice 4)
 *
 * Orchestrates server-timed drills, assisted feedback and the mistake/reassessment queue.
 * Parent viewers are strictly read-only and receive redacted summaries.
 */
class ReinforceDrillService {
    protected ReinforceDrillRepository $drillRepo;
    protected ReinforcePracticeRepository $practiceRepo;
    protected ReinforceWorkspaceService $workspace;

    public function __construct(
        ?ReinforceDrillRepository $drillRepo = null,
        ?ReinforcePracticeRepository $practiceRepo = null,
        ?ReinforceWorkspaceService $workspace = null
    ) {
        $this->drillRepo = $drillRepo ?? (function_exists('cnm_app') ? cnm_app(ReinforceDrillRepository::class) : new ReinforceDrillRepository());
        $this->practiceRepo = $practiceRepo ?? (function_exists('cnm_app') ? cnm_app(ReinforcePracticeRepository::class) : new ReinforcePracticeRepository());
        $this->workspace = $workspace ?? (function_exists('cnm_app') ? cnm_app(ReinforceWorkspaceService::class) : new ReinforceWorkspaceService());
    }

    public function hasEntitlement(int $studentId): bool {
        return $this->workspace->hasEntitlement($studentId);
    }

    public function resolveReturnContext(?string $returnTo): array {
        return $this->workspace->resolveReturnContext($returnTo);
    }

    /** Hub: resumable drills, history and sets that can start a drill. */
    public function getHubData(int $studentId, bool $isParentView, ?string $returnTo): array {
        $this->drillRepo->assertSchema();
        $rows = $this->drillRepo->listForStudent($studentId, 20);
        $active = [];
        $history = [];
        foreach ($rows as $row) {
            if ($row['status'] === 'in_progress') {
                $row = $this->drillRepo->load((string) $row['drill_uid'], $studentId) ?: $row;
            }
            $view = $this->drillRepo->present($row, true);
            if ($view['status'] === 'in_progress') {
                $view['resume_url'] = $this->drillUrl((string) $row['drill_uid'], $isParentView, $studentId, $returnTo);
                $active[] = $view;
            } else {
                $history[] = $view;
            }
        }

        $availableSets = [];
        if (!$isParentView) {
            foreach ($this->practiceRepo->getPublishedPracticeSets($studentId, [], $returnTo, false) as $set) {
                if ((int) $set['checkpoint_id'] > 0 && (int) $set['question_count'] > 0) {
                    $availableSets[] = [
                        'lesson_id'      => (int) $set['lesson_id'],
                        'title'          => (string) $set['title'],
                        'subject_name'   => (string) $set['subject_name'],
                        'chapter_name'   => (string) $set['chapter_name'],
                        'question_count' => (int) $set['question_count'],
                        'sectional_seconds' => $this->drillRepo->durationFor('sectional', (int) $set['question_count']),
                        'speed_seconds'  => $this->drillRepo->durationFor('speed', (int) $set['question_count']),
                    ];
                }
            }
        }

        return [
            'has_access'     => true,
            'is_parent_view' => $isParentView,
            'student'        => ['id' => $studentId],
            'active_drills'  => $active,
            'history'        => $history,
            'available_sets' => $availableSets,
            'marking_rules'  => ['correct' => 4, 'incorrect' => -1, 'unattempted' => 0],
            'queue_summary'  => $this->drillRepo->reassessmentQueue($studentId, true)['counts'],
        ];
    }

    public function start(int $studentId, int $lessonId, string $type, string $actionId): array {
        $res = $this->drillRepo->start($studentId, $lessonId, $type, $actionId);
        $row = $res['drill'];
        $out = $this->drillRepo->present($row, false);
        $out['created'] = $res['created'];
        $out['resumed'] = $res['resumed'];
        $out['idempotent_replay'] = $res['idempotent_replay'];
        return $out;
    }

    public function getDrill(string $uid, int $studentId, bool $isParentView): array {
        $row = $this->drillRepo->load($uid, $studentId);
        if (!$row) {
            throw new RuntimeException('Drill not found.', 404);
        }
        $out = $this->drillRepo->present($row, $isParentView);
        if ($row['status'] !== 'in_progress') {
            $mistakes = $this->drillRepo->mistakesForDrill($row);
            $out['mistakes_queued'] = $isParentView ? count($mistakes) : $mistakes;
            $out['refocus_url'] = site_url('/dashboard/refocus');
            $out['missions_auto_completed'] = false;
        }
        return $out;
    }

    public function answer(string $uid, int $studentId, int $questionId, string $choiceId, string $actionId, ?int $expectedVersion): array {
        $res = $this->drillRepo->saveAnswer($uid, $studentId, $questionId, $choiceId, $actionId, $expectedVersion);
        $out = $this->drillRepo->present($res['drill'], false);
        $out['idempotent_replay'] = $res['idempotent_replay'];
        return $out;
    }

    public function submit(string $uid, int $studentId, string $actionId): array {
        $res = $this->drillRepo->submit($uid, $studentId, $actionId);
        $row = $res['drill'];
        $out = $this->drillRepo->present($row, false);
        $out['idempotent_replay'] = $res['idempotent_replay'];
        $out['mistakes_queued'] = $this->drillRepo->mistakesForDrill($row);
        $out['refocus_url'] = site_url('/dashboard/refocus');
        $out['missions_auto_completed'] = false;
        return $out;
    }

    public function review(string $uid, int $studentId): array {
        return $this->drillRepo->assistedFeedback($uid, $studentId);
    }

    public function queue(int $studentId, bool $isParentView): array {
        return $this->drillRepo->reassessmentQueue($studentId, $isParentView);
    }

    public function answerReassessment(int $studentId, int $reassessmentId, string $choiceId, string $actionId, string $confidenceLevel = 'unspecified'): array {
        return $this->drillRepo->answerReassessment($studentId, $reassessmentId, $choiceId, $actionId, $confidenceLevel);
    }

    public function drillUrl(string $uid, bool $isParentView, int $studentId, ?string $returnTo): string {
        $params = ['drill' => $uid];
        if (!empty($returnTo)) {
            $params['return_to'] = $returnTo;
        }
        if ($isParentView) {
            $params['student_id'] = $studentId;
        }
        return site_url('/dashboard/reinforce/drills') . '?' . http_build_query($params);
    }
}

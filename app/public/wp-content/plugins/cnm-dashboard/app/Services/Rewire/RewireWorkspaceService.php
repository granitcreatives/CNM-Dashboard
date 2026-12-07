<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Rewire;

use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\Rewire\RewireWorkspaceRepository;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use InvalidArgumentException;
use RuntimeException;

/**
 * Service for REWIRE Mindset Workspace & Logs (Slice 6).
 *
 * Implements:
 * - Entitlement checks (`rewire` product).
 * - Strict parent/mentor privacy isolation (`[Private to student]` zero leakage).
 * - Monotonic revisions with stale-tab conflict handling (409 Conflict).
 * - Idempotent action_id replay with cached action receipts.
 * - Non-judgmental, student-centered educational guidance.
 * - Curriculum prompts (Inner Study Script EN/Hinglish, Anti-Critic Protocol, MVD).
 */
class RewireWorkspaceService
{
    protected RewireWorkspaceRepository $repository;
    protected EntitlementRepository $entitlementRepo;
    protected ?AuthorizationService $authService;

    public function __construct(
        ?RewireWorkspaceRepository $repository = null,
        ?EntitlementRepository $entitlementRepo = null,
        ?AuthorizationService $authService = null
    ) {
        $this->repository = $repository ?? new RewireWorkspaceRepository();
        $this->entitlementRepo = $entitlementRepo ?? new EntitlementRepository();
        $this->authService = $authService ?? (function_exists('cnm_app') ? cnm_app(AuthorizationService::class) : null);
    }

    /**
     * Check if a user has active entitlement to REWIRE.
     *
     * @param int $studentId
     * @return bool
     */
    public function hasEntitlement(int $studentId): bool
    {
        if ($studentId <= 0) {
            return false;
        }

        // Admin override
        if (function_exists('current_user_can') && current_user_can('manage_options')) {
            return true;
        }

        return $this->entitlementRepo->hasAccess($studentId, 'rewire');
    }

    /**
     * Assert that the target student is accessible by the caller.
     *
     * @param int $currentUserId
     * @param int $targetStudentId
     * @param string $actionType 'read' or 'write'
     * @return void
     * @throws RuntimeException
     */
    public function assertAccess(int $currentUserId, int $targetStudentId, string $actionType = 'read', string $subtoolKey = 'rewire_mvd'): void
    {
        if ($currentUserId <= 0 || $targetStudentId <= 0) {
            throw new RuntimeException('Unauthorized access.', 401);
        }

        $isAdmin = function_exists('current_user_can') && current_user_can('manage_options');
        if ($isAdmin) {
            return;
        }

        $isSelf = ($currentUserId === $targetStudentId);

        // Check if caller has parent or mentor role
        $callerUser = get_userdata($currentUserId);
        $callerRoles = $callerUser ? (array) $callerUser->roles : [];
        $isParentRole = in_array('parent', $callerRoles, true);
        $isMentorRole = in_array('mentor', $callerRoles, true) || in_array('tutor', $callerRoles, true);

        // Check if caller is verified parent of target student
        $isLinkedParent = false;
        if ($this->authService && method_exists($this->authService, 'isParentOf')) {
            $isLinkedParent = $this->authService->isParentOf($currentUserId, $targetStudentId);
        }
        if (!$isLinkedParent) {
            $childIds = (array) get_user_meta($currentUserId, 'cnm_parent_child_ids', true);
            if (in_array($targetStudentId, array_map('intval', $childIds), true)) {
                $isLinkedParent = true;
            } elseif ((int) get_user_meta($targetStudentId, 'cnm_student_parent_id', true) === $currentUserId) {
                $isLinkedParent = true;
            }
        }

        // Parent role is strictly blocked from private reflections (both self-access and linked student)
        if ($isParentRole || $isLinkedParent) {
            if ($actionType === 'write') {
                throw new RuntimeException('Forbidden: Parents have strictly read-only access.', 403);
            }
            throw new RuntimeException('Forbidden: REWIRE private reflections are strictly private to students.', 403);
        }

        // Mentor role is strictly blocked from unshared private reflections (both self and cross-student)
        if ($isMentorRole) {
            throw new RuntimeException('Forbidden: REWIRE private reflections are strictly private and unshared with mentors.', 403);
        }

        if (!$isSelf) {
            throw new RuntimeException('Forbidden: Cross-student access is denied.', 403);
        }

        // Student self-access: check entitlement or trial access
        if (!$this->hasEntitlement($targetStudentId)) {
            $subtoolAccess = function_exists('cnm_evaluate_subtool_access')
                ? cnm_evaluate_subtool_access($targetStudentId, 'rewire', $subtoolKey, ($actionType === 'write'))
                : ['allowed' => false];
            if (empty($subtoolAccess['allowed'])) {
                $errCode = $subtoolAccess['error_code'] ?? 'rewire_entitlement_required';
                $errMsg = ($errCode === 'trial_expired_upgrade_required')
                    ? 'Your 7-day free trial has expired. Upgrade to CNM Pro to make changes.'
                    : 'Forbidden: Student does not have an active REWIRE entitlement.';
                throw new RuntimeException($errMsg, 403);
            }
        }
    }

    /**
     * Redact private reflection fields for non-owners (defense-in-depth zero leakage).
     *
     * @param array $payload
     * @param int $currentUserId
     * @param int $targetStudentId
     * @return array
     */
    public function redactPrivatePayload(array $payload, int $currentUserId, int $targetStudentId): array
    {
        $isAdmin = function_exists('current_user_can') && current_user_can('manage_options');
        if ($isAdmin || $currentUserId === $targetStudentId) {
            return $payload;
        }

        $redacted = $payload;
        if (isset($redacted['workspace']) && is_array($redacted['workspace'])) {
            unset(
                $redacted['workspace']['inner_script'],
                $redacted['workspace']['self_definition'],
                $redacted['workspace']['critic_logs'],
                $redacted['workspace']['learning_ledger'],
                $redacted['workspace']['daily_wins'],
                $redacted['workspace']['contracts'],
                $redacted['workspace']['worst_case_audit'],
                $redacted['workspace']['circle_of_control'],
                $redacted['workspace']['personal_race_track'],
                $redacted['workspace']['mentor_shares'],
                $redacted['workspace']['action_ledger']
            );
            if (isset($redacted['workspace']['mvd']['notes'])) {
                $redacted['workspace']['mvd']['notes'] = '[Redacted - Private reflection]';
            }
        }

        unset(
            $redacted['critic_logs'],
            $redacted['learning_ledger'],
            $redacted['daily_wins'],
            $redacted['action_ledger'],
            $redacted['action_receipt'],
            $redacted['action_receipts'],
            $redacted['receipt']
        );

        $redacted['privacy_status'] = 'redacted_private_student_content';
        return $redacted;
    }

    /**
     * Get the complete REWIRE workspace payload for a student.
     *
     * @param int $currentUserId
     * @param int $targetStudentId
     * @return array
     */
    public function getWorkspacePayload(int $currentUserId, int $targetStudentId): array
    {
        $this->assertAccess($currentUserId, $targetStudentId, 'read', 'rewire_mvd');

        $state = $this->repository->getWorkspaceState($targetStudentId);
        $prompts = $this->getCurriculumPrompts();

        $payload = [
            'student_id' => $targetStudentId,
            'revision' => (int) ($state['revision'] ?? 1),
            'workspace' => $state,
            'curriculum_prompts' => $prompts,
            'privacy_notice' => 'Strictly private to student. Not shared with parents or mentors without explicit student action.',
        ];

        if (!$this->hasEntitlement($targetStudentId)) {
            $subAccess = function_exists('cnm_evaluate_subtool_access') ? cnm_evaluate_subtool_access($targetStudentId, 'rewire', 'rewire_mvd', false) : [];
            if (!empty($subAccess['is_read_only'])) {
                $payload['is_trial_expired_readonly'] = true;
                $payload['read_only'] = true;
            }
        }

        return $this->redactPrivatePayload($payload, $currentUserId, $targetStudentId);
    }

    /**
     * Save workspace state with strict allowlist sanitization.
     *
     * @param int $currentUserId
     * @param int $targetStudentId
     * @param array $data
     * @param array $options
     * @return array
     */
    public function saveWorkspace(int $currentUserId, int $targetStudentId, array $data, array $options = []): array
    {
        $hasProIdentity = isset($data['inner_script']) || isset($data['self_definition']);
        $this->assertAccess($currentUserId, $targetStudentId, 'write', $hasProIdentity ? 'rewire_pro_identity' : 'rewire_mvd');

        $cleanData = [];

        // Allowlist 1: MVD
        if (isset($data['mvd']) && is_array($data['mvd'])) {
            $cleanMvd = [];
            if (isset($data['mvd']['is_active_today'])) {
                $cleanMvd['is_active_today'] = (bool)$data['mvd']['is_active_today'];
            }
            if (isset($data['mvd']['hero_hours'])) {
                $cleanMvd['hero_hours'] = max(1.0, (float)$data['mvd']['hero_hours']);
            }
            if (isset($data['mvd']['mvd_hours'])) {
                $cleanMvd['mvd_hours'] = max(0.5, (float)$data['mvd']['mvd_hours']);
            }
            if (isset($data['mvd']['components']) && is_array($data['mvd']['components'])) {
                $cleanMvd['components'] = array_map(function ($c) {
                    return [
                        'id' => sanitize_text_field((string)($c['id'] ?? '')),
                        'title' => sanitize_text_field((string)($c['title'] ?? '')),
                        'description' => sanitize_text_field((string)($c['description'] ?? '')),
                        'duration_minutes' => (int)($c['duration_minutes'] ?? 30),
                        'completed' => (bool)($c['completed'] ?? false),
                    ];
                }, $data['mvd']['components']);
            }
            if (isset($data['mvd']['notes'])) {
                $cleanMvd['notes'] = sanitize_textarea_field((string)$data['mvd']['notes']);
            }
            $cleanData['mvd'] = $cleanMvd;
        }

        // Allowlist 2: Inner Study Script
        if (isset($data['inner_script']) && is_array($data['inner_script'])) {
            $cleanData['inner_script'] = [
                'language' => in_array($data['inner_script']['language'] ?? 'en', ['en', 'hinglish'], true) ? $data['inner_script']['language'] : 'en',
                'childhood_conditioning' => sanitize_textarea_field((string)($data['inner_script']['childhood_conditioning'] ?? '')),
                'inherited_beliefs' => sanitize_textarea_field((string)($data['inner_script']['inherited_beliefs'] ?? '')),
                'effort_value_judgments' => sanitize_textarea_field((string)($data['inner_script']['effort_value_judgments'] ?? '')),
                'test_session_energy' => sanitize_textarea_field((string)($data['inner_script']['test_session_energy'] ?? '')),
                'patterns_avoidances' => sanitize_textarea_field((string)($data['inner_script']['patterns_avoidances'] ?? '')),
            ];
        }

        // Allowlist 3: Self Definition Statement
        if (isset($data['self_definition']) && is_array($data['self_definition'])) {
            $sd = $data['self_definition'];
            $cleanData['self_definition'] = [
                'old_script' => sanitize_text_field((string)($sd['old_script'] ?? '')),
                'painful_result' => sanitize_text_field((string)($sd['painful_result'] ?? '')),
                'pillar_1' => [
                    'name' => sanitize_text_field((string)($sd['pillar_1']['name'] ?? 'Discipline')),
                    'trait' => sanitize_text_field((string)($sd['pillar_1']['trait'] ?? '')),
                    'proof' => sanitize_text_field((string)($sd['pillar_1']['proof'] ?? '')),
                ],
                'pillar_2' => [
                    'name' => sanitize_text_field((string)($sd['pillar_2']['name'] ?? 'Focus')),
                    'trait' => sanitize_text_field((string)($sd['pillar_2']['trait'] ?? '')),
                    'proof' => sanitize_text_field((string)($sd['pillar_2']['proof'] ?? '')),
                ],
                'pillar_3' => [
                    'name' => sanitize_text_field((string)($sd['pillar_3']['name'] ?? 'Resilience')),
                    'trait' => sanitize_text_field((string)($sd['pillar_3']['trait'] ?? '')),
                    'proof' => sanitize_text_field((string)($sd['pillar_3']['proof'] ?? '')),
                ],
                'winner_mantra' => sanitize_textarea_field((string)($sd['winner_mantra'] ?? '')),
            ];
        }

        // Disallow arbitrary top-level injection of revision, version, action_ledger, mentor_shares
        unset(
            $cleanData['revision'],
            $cleanData['version'],
            $cleanData['action_ledger'],
            $cleanData['mentor_shares'],
            $cleanData['critic_logs'],
            $cleanData['learning_ledger'],
            $cleanData['daily_wins']
        );

        return $this->repository->saveWorkspaceState($targetStudentId, $cleanData, $options);
    }

    /**
     * Save Inner Study Script reflection.
     *
     * @param int $currentUserId
     * @param int $targetStudentId
     * @param array $scriptData
     * @param array $options
     * @return array
     */
    public function saveInnerScript(int $currentUserId, int $targetStudentId, array $scriptData, array $options = []): array
    {
        $this->assertAccess($currentUserId, $targetStudentId, 'write', 'rewire_pro_identity');

        $sanitized = [
            'language' => in_array($scriptData['language'] ?? 'en', ['en', 'hinglish'], true) ? $scriptData['language'] : 'en',
            'childhood_conditioning' => sanitize_textarea_field((string)($scriptData['childhood_conditioning'] ?? '')),
            'inherited_beliefs' => sanitize_textarea_field((string)($scriptData['inherited_beliefs'] ?? '')),
            'effort_value_judgments' => sanitize_textarea_field((string)($scriptData['effort_value_judgments'] ?? '')),
            'test_session_energy' => sanitize_textarea_field((string)($scriptData['test_session_energy'] ?? '')),
            'patterns_avoidances' => sanitize_textarea_field((string)($scriptData['patterns_avoidances'] ?? '')),
        ];

        return $this->repository->saveInnerScript($targetStudentId, $sanitized, $options);
    }

    /**
     * Save Self-Definition statement.
     *
     * @param int $currentUserId
     * @param int $targetStudentId
     * @param array $data
     * @param array $options
     * @return array
     */
    public function saveSelfDefinition(int $currentUserId, int $targetStudentId, array $data, array $options = []): array
    {
        $this->assertAccess($currentUserId, $targetStudentId, 'write', 'rewire_pro_identity');

        $sanitized = [
            'old_script' => sanitize_text_field((string)($data['old_script'] ?? '')),
            'painful_result' => sanitize_text_field((string)($data['painful_result'] ?? '')),
            'pillar_1' => [
                'name' => sanitize_text_field((string)($data['pillar_1']['name'] ?? 'Discipline')),
                'trait' => sanitize_text_field((string)($data['pillar_1']['trait'] ?? '')),
                'proof' => sanitize_text_field((string)($data['pillar_1']['proof'] ?? '')),
            ],
            'pillar_2' => [
                'name' => sanitize_text_field((string)($data['pillar_2']['name'] ?? 'Focus')),
                'trait' => sanitize_text_field((string)($data['pillar_2']['trait'] ?? '')),
                'proof' => sanitize_text_field((string)($data['pillar_2']['proof'] ?? '')),
            ],
            'pillar_3' => [
                'name' => sanitize_text_field((string)($data['pillar_3']['name'] ?? 'Resilience')),
                'trait' => sanitize_text_field((string)($data['pillar_3']['trait'] ?? '')),
                'proof' => sanitize_text_field((string)($data['pillar_3']['proof'] ?? '')),
            ],
            'winner_mantra' => sanitize_textarea_field((string)($data['winner_mantra'] ?? '')),
        ];

        return $this->repository->saveSelfDefinition($targetStudentId, $sanitized, $options);
    }

    /**
     * Update MVD settings or active status.
     *
     * @param int $currentUserId
     * @param int $targetStudentId
     * @param array $mvdData
     * @param array $options
     * @return array
     */
    public function updateMvd(int $currentUserId, int $targetStudentId, array $mvdData, array $options = []): array
    {
        $this->assertAccess($currentUserId, $targetStudentId, 'write', 'rewire_mvd');

        $clean = [];
        if (isset($mvdData['is_active_today'])) {
            $clean['is_active_today'] = (bool)$mvdData['is_active_today'];
        }
        if (isset($mvdData['hero_hours'])) {
            $clean['hero_hours'] = max(1.0, (float)$mvdData['hero_hours']);
        }
        if (isset($mvdData['mvd_hours'])) {
            $clean['mvd_hours'] = max(0.5, (float)$mvdData['mvd_hours']);
        }
        if (isset($mvdData['components']) && is_array($mvdData['components'])) {
            $clean['components'] = array_map(function ($c) {
                return [
                    'id' => sanitize_text_field((string)($c['id'] ?? '')),
                    'title' => sanitize_text_field((string)($c['title'] ?? '')),
                    'description' => sanitize_text_field((string)($c['description'] ?? '')),
                    'duration_minutes' => (int)($c['duration_minutes'] ?? 30),
                    'completed' => (bool)($c['completed'] ?? false),
                ];
            }, $mvdData['components']);
        }
        if (isset($mvdData['notes'])) {
            $clean['notes'] = sanitize_textarea_field((string)$mvdData['notes']);
        }

        return $this->repository->updateMvd($targetStudentId, $clean, $options);
    }

    /**
     * Add an Inner Critic Externalization log entry.
     *
     * @param int $currentUserId
     * @param int $targetStudentId
     * @param array $entry
     * @param array $options
     * @return array
     */
    public function addCriticLog(int $currentUserId, int $targetStudentId, array $entry, array $options = []): array
    {
        $this->assertAccess($currentUserId, $targetStudentId, 'write', 'rewire_logs');

        $phrase = trim((string)($entry['phrase'] ?? ''));
        if (empty($phrase)) {
            throw new InvalidArgumentException('Critic phrase cannot be empty.', 400);
        }

        $clean = [
            'phrase' => sanitize_text_field($phrase),
            'trigger' => sanitize_text_field((string)($entry['trigger'] ?? '')),
            'critic_name' => sanitize_text_field((string)($entry['critic_name'] ?? 'The Critic')),
            'protocol_step' => sanitize_text_field((string)($entry['protocol_step'] ?? 'Acknowledge, Externalize, Refocus')),
            'reframe' => sanitize_textarea_field((string)($entry['reframe'] ?? '')),
        ];

        $result = $this->repository->addCriticLog($targetStudentId, $clean, $options);
        if (class_exists(\CNM\Dashboard\Services\Gamification\UnifiedXPEngine::class)) {
            try {
                $entryId = (string) ($result['entry']['id'] ?? ($result['id'] ?? md5($phrase . current_time('Y-m-d'))));
                $xpEvt = (new \CNM\Dashboard\Services\Gamification\UnifiedXPEngine())->recordAction(
                    $targetStudentId,
                    'win_or_reframe',
                    'critic_' . $entryId,
                    ['text' => trim($phrase . ' ' . $clean['reframe'])]
                );
                $result['xp_event'] = $xpEvt;
            } catch (\Throwable $e) {
                // Non-fatal to primary REWIRE save
            }
        }
        return $result;
    }

    /**
     * Add an entry to the Learning Ledger.
     *
     * @param int $currentUserId
     * @param int $targetStudentId
     * @param array $entry
     * @param array $options
     * @return array
     */
    public function addLearningLedgerEntry(int $currentUserId, int $targetStudentId, array $entry, array $options = []): array
    {
        $this->assertAccess($currentUserId, $targetStudentId, 'write', 'rewire_logs');

        $subject = trim((string)($entry['subject'] ?? ''));
        $topic = trim((string)($entry['topic'] ?? ''));
        $errorType = strtoupper(trim((string)($entry['error_type'] ?? 'A')));

        if (!in_array($errorType, ['A', 'B', 'C', 'D'], true)) {
            $errorType = 'A';
        }

        $clean = [
            'date' => sanitize_text_field((string)($entry['date'] ?? current_time('Y-m-d'))),
            'subject' => sanitize_text_field($subject ?: 'General'),
            'topic' => sanitize_text_field($topic ?: 'Unspecified'),
            'source_name' => sanitize_text_field((string)($entry['source_name'] ?? 'Practice / Mock Test')),
            'error_type' => $errorType,
            'root_cause' => sanitize_textarea_field((string)($entry['root_cause'] ?? '')),
            'corrective_action' => sanitize_textarea_field((string)($entry['corrective_action'] ?? '')),
            'review_date' => sanitize_text_field((string)($entry['review_date'] ?? '')),
            'status' => in_array($entry['status'] ?? '', ['pending_review', 'reviewed'], true) ? $entry['status'] : 'pending_review',
        ];

        $result = $this->repository->addLearningLedgerEntry($targetStudentId, $clean, $options);
        if (class_exists(\CNM\Dashboard\Services\Gamification\UnifiedXPEngine::class)) {
            try {
                $entryId = (string) ($result['entry']['id'] ?? ($result['id'] ?? md5($clean['topic'] . $clean['root_cause'] . current_time('Y-m-d'))));
                $xpEvt = (new \CNM\Dashboard\Services\Gamification\UnifiedXPEngine())->recordAction(
                    $targetStudentId,
                    'bug_opened',
                    'bug_open_' . $entryId,
                    ['notes' => trim($clean['topic'] . ' ' . $clean['root_cause'] . ' ' . $clean['corrective_action'])]
                );
                $result['xp_event'] = $xpEvt;
            } catch (\Throwable $e) {
                // Non-fatal
            }
        }
        return $result;
    }

    /**
     * Mark an entry in the Learning Ledger as reviewed/reassessed.
     *
     * @param int $currentUserId
     * @param int $targetStudentId
     * @param string $entryId
     * @param string $status
     * @param array $options
     * @return array
     */
    public function updateLearningLedgerStatus(int $currentUserId, int $targetStudentId, string $entryId, string $status, array $options = []): array
    {
        $this->assertAccess($currentUserId, $targetStudentId, 'write', 'rewire_logs');

        $cleanStatus = ($status === 'reviewed') ? 'reviewed' : 'pending_review';
        $updated = $this->repository->updateLearningLedgerEntry($targetStudentId, $entryId, ['status' => $cleanStatus], $options);

        if ($updated === null) {
            throw new InvalidArgumentException("Learning ledger entry {$entryId} not found.", 404);
        }

        if (class_exists(\CNM\Dashboard\Services\Gamification\UnifiedXPEngine::class)) {
            try {
                $xpEngine = new \CNM\Dashboard\Services\Gamification\UnifiedXPEngine();
                if ($cleanStatus === 'reviewed') {
                    $entryDate = (string) ($updated['entry']['created_at'] ?? $updated['entry']['date'] ?? '');
                    $ageHours = ($entryDate !== '' && strtotime($entryDate))
                        ? max(0.0, (time() - strtotime($entryDate)) / 3600.0)
                        : 24.0;
                    $updated['xp_event'] = $xpEngine->recordAction(
                        $targetStudentId,
                        'bug_squashed',
                        'bug_squash_' . $entryId,
                        [
                            'age_hours'                  => $ageHours,
                            'linked_reassessment_passed' => !empty($options['verified_recheck']) || !empty($options['self_verified']),
                            'zero_repeat_bonus'          => true,
                        ]
                    );
                } else {
                    $updated['xp_reversal'] = $xpEngine->reverseAction(
                        $targetStudentId,
                        'bug_squashed',
                        'bug_squash_' . $entryId,
                        'Mistake reopened for further review'
                    );
                }
            } catch (\Throwable $e) {
                // Non-fatal
            }
        }

        return $updated;
    }

    /**
     * Add an entry to the Daily Win Log.
     *
     * @param int $currentUserId
     * @param int $targetStudentId
     * @param array $entry
     * @param array $options
     * @return array
     */
    public function addDailyWin(int $currentUserId, int $targetStudentId, array $entry, array $options = []): array
    {
        $this->assertAccess($currentUserId, $targetStudentId, 'write', 'rewire_logs');

        $clean = [
            'date' => sanitize_text_field((string)($entry['date'] ?? current_time('Y-m-d'))),
            'day' => sanitize_text_field((string)($entry['day'] ?? current_time('l'))),
            'win_effort' => sanitize_textarea_field((string)($entry['win_effort'] ?? '')),
            'win_discipline' => sanitize_textarea_field((string)($entry['win_discipline'] ?? '')),
            'win_learning' => sanitize_textarea_field((string)($entry['win_learning'] ?? '')),
            'proof_persistence' => sanitize_textarea_field((string)($entry['proof_persistence'] ?? '')),
        ];

        $result = $this->repository->addDailyWin($targetStudentId, $clean, $options);
        if (class_exists(\CNM\Dashboard\Services\Gamification\UnifiedXPEngine::class)) {
            try {
                $entryId = (string) ($result['entry']['id'] ?? ($result['id'] ?? md5(implode('|', $clean))));
                $result['xp_event'] = (new \CNM\Dashboard\Services\Gamification\UnifiedXPEngine())->recordAction(
                    $targetStudentId,
                    'win_or_reframe',
                    'win_' . $entryId,
                    ['text' => trim($clean['win_effort'] . ' ' . $clean['win_discipline'] . ' ' . $clean['win_learning'] . ' ' . $clean['proof_persistence'])]
                );
            } catch (\Throwable $e) {
                // Non-fatal
            }
        }
        return $result;
    }

    /**
     * Get all logs (Critic, Learning Ledger, Win Log) for the student.
     *
     * @param int $currentUserId
     * @param int $targetStudentId
     * @return array
     */
    public function getLogs(int $currentUserId, int $targetStudentId): array
    {
        $this->assertAccess($currentUserId, $targetStudentId, 'read', 'rewire_logs');

        $state = $this->repository->getWorkspaceState($targetStudentId);

        $payload = [
            'student_id' => $targetStudentId,
            'revision' => (int) ($state['revision'] ?? 1),
            'critic_logs' => $state['critic_logs'] ?? [],
            'learning_ledger' => $state['learning_ledger'] ?? [],
            'daily_wins' => $state['daily_wins'] ?? [],
        ];

        return $this->redactPrivatePayload($payload, $currentUserId, $targetStudentId);
    }

    /**
     * Get default curriculum prompts and guides for REWIRE tools.
     *
     * @return array
     */
    public function getCurriculumPrompts(): array
    {
        return [
            'inner_script_questions_en' => [
                'childhood_conditioning' => [
                    'title' => 'Childhood Conditioning',
                    'questions' => [
                        'What did I see in my family about studying, marks, or success growing up?',
                        'What emotions were attached to conversations about performance and exams in my home?',
                        'What was said about "toppers" or "highly successful people" around me?',
                        'What was the tone or attitude around coaching/tuitions or teachers when I was young?',
                        'Did I grow up in an environment of extreme pressure, simple stability, or relaxed freedom regarding academic performance?',
                        'Was academic achievement used as a reward, punishment, or source of stress?',
                    ],
                ],
                'inherited_beliefs' => [
                    'title' => 'Inherited Beliefs & Emotional Associations',
                    'questions' => [
                        'Do I associate a high score with safety, freedom, power, or guilt/excessive pressure?',
                        'Do I subconsciously believe "high-scorer = arrogant/no life" or "average = balanced/humble"?',
                        'Is there any part of me that fears achieving a high score or top performance?',
                        'Do I fear losing friendships, social life, or my current identity if I become too focused?',
                        'Do I carry resentment toward students who score consistently higher than I?',
                        'Do I feel guilty taking a break or asking for help — even when I know I need it?',
                    ],
                ],
                'effort_value_judgments' => [
                    'title' => 'Effort & Value Judgments',
                    'questions' => [
                        'What do I believe about studying long hours or using dedicated resources for what I do?',
                        'Do I believe my study plan is worth the effort — or am I just hoping it will work out?',
                        'Do I ever lower my expectations for a chapter or test because I assume it is too difficult for me?',
                        'Do I feel the need to justify lower scores by listing all the external reasons I could not study?',
                    ],
                ],
                'test_session_energy' => [
                    'title' => 'Test / Study Session Energy',
                    'questions' => [
                        'How do I feel before, during, and after a major test or intense study session?',
                        'Do I feel more like a learner or an overwhelmed performer when I open my books?',
                        'Am I secretly afraid of being seen as overly competitive, obsessed, or showing off?',
                        'When a score does not meet my expectations, what does that feel like?',
                        'When I get a low score on a practice test, does it feel personal — or just like objective feedback?',
                    ],
                ],
                'patterns_avoidances' => [
                    'title' => 'Patterns & Avoidance Tactics',
                    'questions' => [
                        'What subtle avoidance tactics do I use when facing difficult concepts or problem sets?',
                        'Do I reorganize notes, clean my desk, or switch to easier topics when resistance is high?',
                        'What patterns trigger procrastination or overthinking during study blocks?',
                        'How can I gently notice avoidance and return to the primary task without frustration?',
                    ],
                ],
            ],
            'inner_script_questions_hinglish' => [
                'childhood_conditioning' => [
                    'title' => 'Bachpan Ki Conditioning',
                    'questions' => [
                        'Maine apne parivaar mein study, marks ya success ko lekar kya dekha?',
                        'Mere ghar mein performance aur exams ki baaton se kaun se emotions jude the (jaise: gussa, khushi, tension)?',
                        'Mere aas-paas "toppers" ya "bahut safal logon" ke baare mein kya kaha jaata tha?',
                        'Jab main chhota tha, tab coaching/tuition ya teachers ke prati kaisa ravaiya tha?',
                        'Kya main academic performance ko lekar bahut zyada pressure, stability, ya relaxed freedom waale maahol mein pala-badha?',
                        'Kya padhai mein safalta ko inaam, saza, ya tanaav ke zariye ki tarah istemaal kiya jaata tha?',
                    ],
                ],
                'inherited_beliefs' => [
                    'title' => 'Chhupe Hue Beliefs Aur Emotions',
                    'questions' => [
                        'Kya main ek high score ko safety, freedom, power, ya guilt/bahut zyada pressure se jodta hoon?',
                        'Kya main andar se maanta hoon ki "zyada scorer = ghamandi/life nahi hai" ya "average = balanced/humble"?',
                        'Kya mere man ka koi hissa accha score karne se darta hai?',
                        'Kya mujhe yeh dar hai ki agar main bahut focused ho gaya, toh main dost, social life ya apni pehchaan kho doonga?',
                        'Kya mujhe un students se resentment hoti hai, jo mujhse lagataar zyada score karte hain?',
                        'Kya mujhe break lene ya madad maangne mein guilt mehsoos hoti hai—bhale hi mujhe pata hai ki mujhe zaroorat hai?',
                    ],
                ],
                'effort_value_judgments' => [
                    'title' => 'Effort Aur Value Ka Judgement',
                    'questions' => [
                        'Main lambe samay tak padhne ya resources ka istemaal karne ke baare mein kya maanta hoon?',
                        'Kya mujhe lagta hai ki mera study plan worth the effort hai—ya bas main ummeed kar raha hoon ki yeh kaam kar jaayega?',
                        'Kya main kisi chapter/test ke liye apni ummeedein kam kar deta hoon kyunki mujhe lagta hai ki yeh mere liye bahut mushkil hai?',
                        'Kya mujhe apne kam score ko justify karne ke liye un sabhi kaaranon ko bataane ki zaroorat mehsoos hoti hai jinki wajah se main padh nahi paaya?',
                    ],
                ],
                'test_session_energy' => [
                    'title' => 'Test / Study Session Energy',
                    'questions' => [
                        'Ek bade test ya study session se pehle, dauraan, aur baad mein mujhe kaisa mehsoos hota hai?',
                        'Jab main kitaabein kholta hoon, toh kya main ek learner ki tarah mehsoos karta hoon ya ek dabav mein kaam karne waale ki tarah?',
                        'Kya mujhe secretly darr hai ki log mujhe bohot competitive bolenge?',
                        'Jab test score ummeed se kam hota hai, toh mujhe kaisa lagta hai?',
                        'Jab kam score aata hai, kya yeh personal failure lagta hai ya bas ek feedback?',
                    ],
                ],
                'patterns_avoidances' => [
                    'title' => 'Patterns Aur Avoidance Tactics',
                    'questions' => [
                        'Mushkil questions ya concepts aane par main kaun si avoidance tactics apnata hoon?',
                        'Kya main notes arrange karna, desk saaf karna ya aasan subjects par switch kar deta hoon?',
                        'Study block ke dauran kaun se patterns procrastination ya overthinking trigger karte hain?',
                        'Main bina kisi guilt ya gusse ke in patterns ko pehchaan kar kaam par kaise wapas aa sakta hoon?',
                    ],
                ],
            ],
            'critic_suggested_names' => [
                ['name' => 'Pappu', 'meaning' => 'Childish / simpleton', 'why_it_works' => 'Sounds completely childish and unserious.'],
                ['name' => 'Ghas Phus', 'meaning' => 'Grass and weeds', 'why_it_works' => 'Implies something lightweight and easily set aside.'],
                ['name' => 'Fattu', 'meaning' => 'Nervous / timid voice', 'why_it_works' => 'Instantly strips the voice of authority.'],
                ['name' => 'Lallu', 'meaning' => 'Foolish / unhelpful', 'why_it_works' => 'A lighthearted, dismissive label making the voice sound harmless.'],
                ['name' => 'Chamcha', 'meaning' => 'Overanxious whisperer', 'why_it_works' => 'Reminds you the critic is just echoing temporary worry.'],
            ],
            'error_types' => [
                'A' => ['label' => 'Type A: Calculation / Rushing Error', 'desc' => 'Knew the concept; made an arithmetic or notation mistake due to rushing.'],
                'B' => ['label' => 'Type B: Conceptual Gap', 'desc' => 'Did not understand the underlying principle or formulation needed for the question.'],
                'C' => ['label' => 'Type C: Misreading / Question Interpretation', 'desc' => 'Interpreted the question stem, diagram, or answer options incorrectly.'],
                'D' => ['label' => 'Type D: Time Management / Pressure', 'desc' => 'Knew the steps but ran out of allocated time or hurried near the end.'],
            ],
            'anti_critic_protocol' => [
                'step_1' => ['title' => 'Acknowledge (5 seconds)', 'text' => 'When the thought appears, pause, identify it, and say: "Thanks for the feedback, [Critic Name], but that is not helpful right now."'],
                'step_2' => ['title' => 'Externalize', 'text' => 'Gently set the thought aside as external background noise.'],
                'step_3' => ['title' => 'Refocus', 'text' => 'Immediately execute the next small, actionable step on your desk.'],
            ],
        ];
    }
}

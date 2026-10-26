<?php
/**
 * Concurrency Worker for Independent PHP Process Testing.
 * Synchronizes execution via a shared barrier file.
 */
require_once __DIR__ . '/../app/public/wp-load.php';

$options = getopt('', [
    'action:',
    'student_id:',
    'sub_id:',
    'item_uid:',
    'entry_uid:',
    'recall_result:',
    'custom_next_date:',
    'ready_file:',
    'barrier_file:',
    'out_file:',
    'lock_timeout:',
    'product:',
    'source:',
    'reference_id:',
    'is_unlimited:',
    'expires_at:',
    'hold_seconds:',
    'action_id:',
    'tool_type:',
    'payload:',
    'payload_base64:',
    'xp_amount:',
    'job_id:',
    'crash_at:',
    'consumer:',
    'claim_token:',
    'outbox_table:',
    'lesson_id:',
    'position:',
    'duration:'
]);

$action = $options['action'] ?? '';
$studentId = (int) ($options['student_id'] ?? 0);
$subId = $options['sub_id'] ?? '';
$itemUid = $options['item_uid'] ?? '';
$entryUid = $options['entry_uid'] ?? '';
$recallResult = $options['recall_result'] ?? 'recalled_independently';
$customNextDate = !empty($options['custom_next_date']) ? $options['custom_next_date'] : null;
$readyFile = $options['ready_file'] ?? '';
$barrierFile = $options['barrier_file'] ?? '';
$outFile = $options['out_file'] ?? '';
$lockTimeout = isset($options['lock_timeout']) ? (int) $options['lock_timeout'] : 5;
$product = $options['product'] ?? 'refocus';
$source = $options['source'] ?? 'order_purchase';
$referenceId = $options['reference_id'] ?? 'ref_default';
$isUnlimited = isset($options['is_unlimited']) ? (bool)$options['is_unlimited'] : true;
$expiresAt = !empty($options['expires_at']) ? $options['expires_at'] : null;
$holdSeconds = isset($options['hold_seconds']) ? (float)$options['hold_seconds'] : 3.0;

// Signal worker readiness
if (!empty($readyFile) && $action !== 'hold_lock' && $action !== 'hold_lecture_lock') {
    touch($readyFile);
}

// Barrier synchronization: wait until release barrier file is created or timeout
if (!empty($barrierFile) && $action !== 'hold_lock' && $action !== 'hold_lecture_lock') {
    $startWait = microtime(true);
    while (!file_exists($barrierFile)) {
        usleep(500); // 0.5ms poll
        if (microtime(true) - $startWait > 10.0) {
            break;
        }
    }
}

$startExec = microtime(true);
$result = [
    'worker_pid'  => getmypid(),
    'start_time'  => $startExec,
    'success'     => false,
    'error'       => null,
    'data'        => null,
    'status_code' => 200,
];

try {
    if ($action === 'record_review') {
        $repo = cnm_app(\CNM\Dashboard\Database\ReviewQueueRepository::class);
        $res = $repo->recordReview($subId, $itemUid, $studentId, $recallResult, $customNextDate);
        $result['success'] = true;
        $result['data'] = $res;
    } elseif ($action === 'add_to_rq') {
        $repo = cnm_app(\CNM\Dashboard\Database\MockAutopsyRepository::class);
        $res = $repo->addToReviewQueue($entryUid, $studentId, null, null, ['lock_timeout' => $lockTimeout]);
        $result['success'] = !empty($res['success']);
        $result['status_code'] = !empty($res['code']) ? (int) $res['code'] : 200;
        $result['data'] = $res;
    } elseif ($action === 'grant_entitlement') {
        $repo = cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class) ?: new \CNM\Dashboard\Database\EntitlementRepository();
        $grantOpts = [
            'source'       => $source,
            'reference_id' => $referenceId,
            'is_unlimited' => $isUnlimited,
            'lock_timeout' => $lockTimeout,
            'actor_id'     => 1,
            'reason'       => 'Concurrent worker grant test',
        ];
        if (!$isUnlimited && $expiresAt) {
            $grantOpts['expires_at'] = $expiresAt;
        }

        $res = $repo->grantEntitlement($studentId, $product, $grantOpts);
        $result['success'] = true;
        $result['data'] = $res;
    } elseif ($action === 'hold_lock') {
        global $wpdb;
        $lockName = "cnm_ent_u" . $studentId;
        $lockAcquired = $wpdb->get_var($wpdb->prepare("SELECT GET_LOCK(%s, 5)", $lockName));

        if ((int)$lockAcquired !== 1) {
            throw new \RuntimeException("Worker failed to acquire advisory lock {$lockName}");
        }

        // Signal readiness that lock is held
        if (!empty($readyFile)) {
            touch($readyFile);
        }

        // Barrier synchronization: if barrier file is passed, wait until release
        if (!empty($barrierFile)) {
            $startWait = microtime(true);
            while (!file_exists($barrierFile)) {
                usleep(500);
                if (microtime(true) - $startWait > 10.0) break;
            }
        } else {
            usleep((int)($holdSeconds * 1000000));
        }

        $wpdb->get_var($wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lockName));
        $result['success'] = true;
        $result['data'] = ['lock' => $lockName];
    } elseif ($action === 'hold_lecture_lock') {
        global $wpdb;
        $lessonId = (int) ($options['lesson_id'] ?? 0);
        $lockName = "cnm_prog_{$studentId}_{$lessonId}";
        $lockAcquired = $wpdb->get_var($wpdb->prepare("SELECT GET_LOCK(%s, 5)", $lockName));

        if ((int)$lockAcquired !== 1) {
            throw new \RuntimeException("Worker failed to acquire advisory lock {$lockName}");
        }

        // Signal readiness that lock is held
        if (!empty($readyFile)) {
            touch($readyFile);
        }

        // Barrier synchronization: if barrier file is passed, wait until release
        if (!empty($barrierFile)) {
            $startWait = microtime(true);
            while (!file_exists($barrierFile)) {
                usleep(500);
                if (microtime(true) - $startWait > 10.0) break;
            }
        } else {
            usleep((int)($holdSeconds * 1000000));
        }

        $wpdb->get_var($wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lockName));
        $result['success'] = true;
        $result['data'] = ['lock' => $lockName];
    } elseif ($action === 'complete_lecture') {
        if (!empty($readyFile)) {
            touch($readyFile);
        }
        if (!empty($barrierFile)) {
            $startWait = microtime(true);
            while (!file_exists($barrierFile)) {
                usleep(500);
                if (microtime(true) - $startWait > 10.0) break;
            }
        }
        $lessonId = (int) ($options['lesson_id'] ?? 0);
        $actionId = (string) ($options['action_id'] ?? '');
        $pos = (int) ($options['position'] ?? 0);
        $dur = (int) ($options['duration'] ?? 0);

        $entRepo = new \CNM\Dashboard\Database\EntitlementRepository();
        $outboxService = new \CNM\Dashboard\Services\OutboxWorkerService();
        $courseRepo = new \CNM\Dashboard\Database\CourseRepository($entRepo, $wpdb);
        $progressRepo = new \CNM\Dashboard\Database\LectureProgressRepository($courseRepo, $outboxService, $wpdb);

        $res = $progressRepo->recordCompletion($studentId, $lessonId, $actionId, $pos, $dur);
        $result['success'] = !empty($res['success']);
        $result['data'] = $res;
    } elseif ($action === 'runtime_complete') {
        if (!empty($readyFile)) {
            touch($readyFile);
        }

        if (!empty($barrierFile)) {
            $startWait = microtime(true);
            while (!file_exists($barrierFile)) {
                usleep(500);
                if (microtime(true) - $startWait > 10.0) break;
            }
        }

        $runtime = cnm_app(\CNM\Dashboard\Services\RuntimeEngine::class);
        $payloadData = !empty($options['payload']) ? json_decode($options['payload'], true) : ['test' => 1];
        $toolType = $options['tool_type'] ?? 'daily_missions';
        $actionId = $options['action_id'] ?? '';
        $xp = isset($options['xp_amount']) ? (int) $options['xp_amount'] : 100;
        $res = $runtime->complete($studentId, $toolType, 'default', $payloadData, $xp, $actionId, null, ['durable_outbox' => true]);
        $result['success'] = !empty($res['success']);
        $result['status_code'] = !empty($res['code']) ? (int) $res['code'] : 200;
        $result['data'] = $res;
    } elseif ($action === 'crash_after_effect_worker') {
        global $wpdb;
        $jobId = (int) ($options['job_id'] ?? 0);
        $crashAt = $options['crash_at'] ?? 'after_consumer_effect_before_receipt';
        $tableName = $options['outbox_table'] ?? ($wpdb->prefix . 'cnm_outbox_events');
        $outboxService = cnm_app(\CNM\Dashboard\Services\OutboxWorkerService::class) ?: new \CNM\Dashboard\Services\OutboxWorkerService();
        $outboxService->setTableName($tableName);
        
        $job = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$tableName} WHERE id = %d", $jobId));
        if (!$job) {
            throw new \Exception("Job {$jobId} not found in {$tableName}.");
        }
        $token = $options['claim_token'] ?? $job->claim_token;
        if (empty($token) || $job->status !== 'claimed') {
            $claimed = $outboxService->claimBatch(1, 300, 'crash_worker_' . getmypid(), ['job_ids' => [$jobId]]);
            if (empty($claimed)) {
                throw new \Exception("Failed to claim job {$jobId}.");
            }
            $job = $claimed[0];
            $token = $job->claim_token;
        }

        // Set fault injection crash point in environment so processJob() triggers real termination
        putenv("CNM_OUTBOX_CRASH_AT={$crashAt}");
        if (!empty($options['consumer'])) {
            putenv("CNM_OUTBOX_CRASH_CONSUMER={$options['consumer']}");
        }

        // Execute actual processJob path with real consumer executions and fault injection
        $outboxService->processJob($job, $token);

        $result['success'] = true;
        $result['data'] = ['job_id' => $jobId];
    } elseif ($action === 'autosave_and_exit') {
        $runtime = cnm_app(\CNM\Dashboard\Services\RuntimeEngine::class);
        $payloadData = !empty($options['payload']) ? json_decode($options['payload'], true) : ['test' => 'autosave_crash_recover'];
        $toolType = $options['tool_type'] ?? 'focus_block';
        $toolKey = $options['tool_key'] ?? 'default';
        $res = $runtime->autosave($studentId, $toolType, $toolKey, $payloadData, 0.5, 'sess_' . getmypid(), 'in_progress');
        $result['success'] = !empty($res['success']);
        $result['status_code'] = !empty($res['code']) ? (int) $res['code'] : 200;
        $result['data'] = $res;
    } elseif ($action === 'submit_test_attempt') {
        if (!empty($readyFile)) {
            touch($readyFile);
        }

        if (!empty($barrierFile)) {
            $startWait = microtime(true);
            while (!file_exists($barrierFile)) {
                usleep(500);
                if (microtime(true) - $startWait > 10.0) break;
            }
        }

        wp_set_current_user($studentId);
        $controller = cnm_app(\CNM\Dashboard\Modules\TestManagement\Controllers\TestController::class);
        $payloadData = [];
        if (!empty($options['payload_base64'])) {
            $payloadData = json_decode(base64_decode($options['payload_base64']), true) ?: [];
        } elseif (!empty($options['payload'])) {
            $payloadData = json_decode(stripslashes($options['payload']), true) ?: [];
        }
        if (!empty($options['action_id'])) {
            $payloadData['action_id'] = $options['action_id'];
        }
        $req = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $req->set_header('content-type', 'application/json');
        $req->set_body(json_encode($payloadData));
        $resp = $controller->submitAttempt($req);

        $result['status_code'] = $resp->get_status();
        $result['data'] = $resp->get_data();
        $result['success'] = ($resp->get_status() >= 200 && $resp->get_status() < 300);
        if (!$result['success']) {
            $result['error'] = is_array($result['data']) ? ($result['data']['error'] ?? json_encode($result['data'])) : (string) $result['data'];
        }
    } else {
        throw new \InvalidArgumentException("Unknown action: {$action}");
    }
} catch (\Throwable $e) {
    $result['success'] = false;
    $result['error'] = $e->getMessage();
    $result['status_code'] = (int) $e->getCode() ?: 500;
    fwrite(STDERR, "[Worker Error] " . $e->getMessage() . "\n");
}

$result['duration'] = microtime(true) - $startExec;

if (!empty($outFile)) {
    file_put_contents($outFile, json_encode($result, JSON_PRETTY_PRINT));
}

exit($result['success'] ? 0 : 1);

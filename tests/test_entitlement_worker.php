<?php
/**
 * Entitlement Concurrency & Lock Worker for Independent PHP Process Testing.
 * Synchronizes execution via a shared barrier file or readiness flag.
 */
require_once __DIR__ . '/../app/public/wp-load.php';

use CNM\Dashboard\Database\EntitlementRepository;

$options = getopt('', [
    'action:',
    'student_id:',
    'product:',
    'source:',
    'reference_id:',
    'is_unlimited:',
    'expires_at:',
    'lock_timeout:',
    'hold_seconds:',
    'ready_file:',
    'barrier_file:',
    'out_file:'
]);

$action       = $options['action'] ?? 'grant';
$studentId    = (int) ($options['student_id'] ?? 0);
$product      = $options['product'] ?? 'refocus';
$source       = $options['source'] ?? 'order_purchase';
$referenceId  = $options['reference_id'] ?? 'ref_default';
$isUnlimited  = isset($options['is_unlimited']) ? (bool)$options['is_unlimited'] : true;
$expiresAt    = !empty($options['expires_at']) ? $options['expires_at'] : null;
$lockTimeout  = isset($options['lock_timeout']) ? (int)$options['lock_timeout'] : 5;
$holdSeconds  = isset($options['hold_seconds']) ? (float)$options['hold_seconds'] : 3.0;
$readyFile    = $options['ready_file'] ?? '';
$barrierFile  = $options['barrier_file'] ?? '';
$outFile      = $options['out_file'] ?? '';

$result = [
    'worker_pid'  => getmypid(),
    'start_time'  => microtime(true),
    'success'     => false,
    'error'       => null,
    'data'        => null,
    'status_code' => 200,
];

try {
    global $wpdb;

    if ($action === 'hold_lock') {
        $lockName = "cnm_ent_u" . $studentId;
        $lockAcquired = $wpdb->get_var($wpdb->prepare("SELECT GET_LOCK(%s, 5)", $lockName));

        if ((int)$lockAcquired !== 1) {
            throw new \RuntimeException("Worker failed to acquire advisory lock {$lockName}");
        }

        // Signal readiness that lock is held
        if (!empty($readyFile)) {
            touch($readyFile);
        }

        // Hold the lock for requested duration
        usleep((int)($holdSeconds * 1000000));

        // Release the lock
        $wpdb->get_var($wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lockName));

        $result['success'] = true;
        $result['data'] = ['lock' => $lockName, 'held_seconds' => $holdSeconds];
    } elseif ($action === 'grant') {
        // Signal worker readiness
        if (!empty($readyFile)) {
            touch($readyFile);
        }

        // Barrier synchronization: wait until barrier file is created or timeout
        if (!empty($barrierFile)) {
            $startWait = microtime(true);
            while (!file_exists($barrierFile)) {
                usleep(500); // 0.5ms poll
                if (microtime(true) - $startWait > 10.0) {
                    break;
                }
            }
        }

        $repo = cnm_app(EntitlementRepository::class) ?: new EntitlementRepository();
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

        $grantRes = $repo->grantEntitlement($studentId, $product, $grantOpts);
        $result['success'] = true;
        $result['data'] = $grantRes;
    } else {
        throw new \InvalidArgumentException("Unknown worker action: {$action}");
    }
} catch (\Throwable $e) {
    $result['success'] = false;
    $result['error'] = $e->getMessage();
    $result['status_code'] = (int) $e->getCode() ?: 500;
}

$result['duration'] = microtime(true) - $result['start_time'];

if (!empty($outFile)) {
    file_put_contents($outFile, json_encode($result, JSON_PRETTY_PRINT));
}

exit($result['success'] ? 0 : 1);

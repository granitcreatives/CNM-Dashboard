<?php
declare(strict_types=1);

/**
 * CNM Scale & Performance Seed Harness (Metrics A02, A12)
 *
 * Seeds 10,000 disposable students + 50,000 disposable orders in batched transactions
 * without ever touching protected Student 95/96 rows or review_history 336/337,
 * runs paginated admin/KPI scale benchmarks, and cleanly removes all seeded rows
 * with `--cleanup`.
 *
 * Usage:
 *   php tests/metrics/scale-seed.php [--students=10000] [--orders=50000] [--benchmark] [--json]
 *   php tests/metrics/scale-seed.php --cleanup [--json]
 */

require_once __DIR__ . '/invariants.php';
if (!defined('ABSPATH')) {
    define('WP_USE_THEMES', false);
    $_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'cnm-student-dashboard.local';
    require_once cnm_qa_resolve_wp_load();
}

$args = $argv ?? [];
$asJson = in_array('--json', $args, true);
$doCleanup = in_array('--cleanup', $args, true);
$doBenchmark = in_array('--benchmark', $args, true);

$numStudents = 10000;
$numOrders = 50000;
foreach ($args as $a) {
    if (str_starts_with($a, '--students=')) {
        $numStudents = max(1, (int) substr($a, 11));
    } elseif (str_starts_with($a, '--orders=')) {
        $numOrders = max(1, (int) substr($a, 9));
    }
}

global $wpdb;
$p = $wpdb->prefix;

$preInv = cnm_qa_verify_invariants($wpdb);
if (!$preInv['ok']) {
    fwrite(STDERR, "FATAL: Pre-run protected DB invariants failed!\n");
    exit(1);
}

$loginPrefix = 'cnm_scale_stu_';
$orderPrefix = 'CNM-SCALE-';

if ($doCleanup) {
    $t0 = microtime(true);

    // Delete orders tagged as scale_seed or matching CNM-SCALE-
    $deletedOrders = 0;
    do {
        $affected = (int) $wpdb->query(
            "DELETE FROM {$p}cnm_orders WHERE gateway_provider = 'scale_seed' OR order_number LIKE '{$orderPrefix}%' LIMIT 5000"
        );
        $deletedOrders += $affected;
    } while ($affected > 0);

    // Delete disposable users and their usermeta strictly matching cnm_scale_stu_% and ID > 200 (never 95/96)
    $deletedMeta = 0;
    $deletedUsers = 0;
    do {
        $batchIds = $wpdb->get_col(
            "SELECT ID FROM {$wpdb->users}
             WHERE user_login LIKE '{$loginPrefix}%' AND ID > 200 AND ID NOT IN (95, 96)
             LIMIT 1000"
        );
        if (!empty($batchIds)) {
            $inList = implode(',', array_map('intval', $batchIds));
            $deletedMeta += (int) $wpdb->query("DELETE FROM {$wpdb->usermeta} WHERE user_id IN ({$inList})");
            $deletedUsers += (int) $wpdb->query("DELETE FROM {$wpdb->users} WHERE ID IN ({$inList})");
        }
    } while (!empty($batchIds));

    // Also remove any orphaned scale_seed usermeta whose user_id no longer exists in wp_users
    $orphanIds = $wpdb->get_col(
        "SELECT DISTINCT um.user_id
         FROM {$wpdb->usermeta} um
         LEFT JOIN {$wpdb->users} u ON u.ID = um.user_id
         WHERE um.meta_key = 'cnm_scale_seed' AND u.ID IS NULL AND um.user_id > 200 AND um.user_id NOT IN (95, 96)"
    );
    if (!empty($orphanIds)) {
        foreach (array_chunk(array_map('intval', $orphanIds), 1000) as $chunk) {
            $inList = implode(',', $chunk);
            $deletedMeta += (int) $wpdb->query("DELETE FROM {$wpdb->usermeta} WHERE user_id IN ({$inList})");
        }
    }

    $elapsedMs = round((microtime(true) - $t0) * 1000, 1);
    $postInv = cnm_qa_verify_invariants($wpdb);

    $res = [
        'action'          => 'cleanup',
        'deleted_orders'  => $deletedOrders,
        'deleted_meta'    => $deletedMeta,
        'deleted_users'   => $deletedUsers,
        'elapsed_ms'      => $elapsedMs,
        'invariants_ok'   => $postInv['ok'],
        'invariants'      => $postInv['checks'],
    ];

    if ($asJson) {
        echo json_encode($res, JSON_PRETTY_PRINT) . PHP_EOL;
    } else {
        echo "=== CNM Scale Seed Cleanup ===\n";
        echo "Deleted orders : {$deletedOrders}\n";
        echo "Deleted meta   : {$deletedMeta}\n";
        echo "Deleted users  : {$deletedUsers}\n";
        echo "Elapsed        : {$elapsedMs} ms\n";
        echo "Invariants OK  : " . ($postInv['ok'] ? 'YES' : 'NO') . "\n";
    }
    exit($postInv['ok'] ? 0 : 1);
}

// Seed mode (idempotent cleanup of any prior scale rows first)
$tStart = microtime(true);
$wpdb->query("DELETE FROM {$p}cnm_orders WHERE gateway_provider = 'scale_seed' OR order_number LIKE '{$orderPrefix}%'");
$wpdb->query("DELETE um FROM {$wpdb->usermeta} um INNER JOIN {$wpdb->users} u ON u.ID = um.user_id WHERE u.user_login LIKE '{$loginPrefix}%' AND u.ID > 200 AND u.ID NOT IN (95, 96)");
$wpdb->query("DELETE FROM {$wpdb->users} WHERE user_login LIKE '{$loginPrefix}%' AND ID > 200 AND ID NOT IN (95, 96)");

$now = gmdate('Y-m-d H:i:s');
$passHash = '$P$BScaleSeedDisposableHashOnly000000';
$studentRoleMeta = serialize(['student' => true]);
$capKey = $p . 'capabilities';

// 1. Batch insert students into wp_users
$userBatchSize = 500;
$seededUserIds = [];

for ($offset = 0; $offset < $numStudents; $offset += $userBatchSize) {
    $limit = min($userBatchSize, $numStudents - $offset);
    $logins = [];
    $values = [];
    for ($i = 0; $i < $limit; $i++) {
        $seq = $offset + $i + 1;
        $login = sprintf('%s%05d', $loginPrefix, $seq);
        $email = $login . '@scale-test.cnm.local';
        $disp = 'Scale Student ' . $seq;
        $logins[] = "'" . esc_sql($login) . "'";
        $values[] = sprintf(
            "('%s','%s','%s','%s','%s','','',0,'%s')",
            esc_sql($login),
            esc_sql($passHash),
            esc_sql($login),
            esc_sql($email),
            esc_sql($now),
            esc_sql($disp)
        );
    }

    $sql = "INSERT INTO {$wpdb->users} (user_login, user_pass, user_nicename, user_email, user_registered, user_url, user_activation_key, user_status, display_name) VALUES ";
    $res = $wpdb->query($sql . implode(',', $values));
    if ($res === false) {
        fwrite(STDERR, "User batch insert failed: " . $wpdb->last_error . "\n");
        exit(1);
    }

    $inLogins = implode(',', $logins);
    $ids = $wpdb->get_col("SELECT ID FROM {$wpdb->users} WHERE user_login IN ({$inLogins}) ORDER BY ID ASC");
    $metaValues = [];
    foreach ($ids as $uidRaw) {
        $uid = (int) $uidRaw;
        $seededUserIds[] = $uid;
        $exam = ($uid % 2 === 0) ? 'JEE' : 'NEET';
        $metaValues[] = sprintf("(%d, '%s', '%s')", $uid, esc_sql($capKey), esc_sql($studentRoleMeta));
        $metaValues[] = sprintf("(%d, 'cnm_scale_seed', '1')", $uid);
        $metaValues[] = sprintf("(%d, 'cnm_target_exam', '%s')", $uid, $exam);
    }
    if (!empty($metaValues)) {
        $wpdb->query("INSERT INTO {$wpdb->usermeta} (user_id, meta_key, meta_value) VALUES " . implode(',', $metaValues));
    }
}

// 2. Batch insert 50,000 disposable orders into wp_cnm_orders
$orderBatchSize = 1000;
$products = ['all_5r', 'reconnect', 'reinforce', 'refocus', 'rise'];
$statuses = ['paid', 'paid', 'paid', 'created', 'refunded'];
$seededOrders = 0;
$userCount = count($seededUserIds);

for ($offset = 0; $offset < $numOrders; $offset += $orderBatchSize) {
    $limit = min($orderBatchSize, $numOrders - $offset);
    $values = [];
    for ($i = 0; $i < $limit; $i++) {
        $seq = $offset + $i + 1;
        $stuId = $seededUserIds[$seq % $userCount];
        $orderNo = sprintf('%s%06d', $orderPrefix, $seq);
        $prod = $products[$seq % count($products)];
        $pStat = $statuses[$seq % count($statuses)];
        $aStat = ($pStat === 'paid') ? 'completed' : (($pStat === 'refunded') ? 'revoked' : 'pending');
        $amt = ($prod === 'all_5r') ? 9999 : 2999;

        $values[] = sprintf(
            "('%s',%d,'scale_%d','%s','%s',%d,'INR','scale_seed','gw_ord_%d','gw_pay_%d',NULL,'%s','%s',NULL,NULL,'%s','%s')",
            esc_sql($orderNo),
            $stuId,
            $seq,
            esc_sql('offer_' . $prod),
            esc_sql($prod),
            $amt,
            $seq,
            $seq,
            esc_sql($pStat),
            esc_sql($aStat),
            esc_sql($now),
            esc_sql($now)
        );
    }
    $sql = "INSERT INTO {$p}cnm_orders (order_number, student_id, checkout_action_id, offer_code, product_code, amount, currency, gateway_provider, gateway_order_id, gateway_payment_id, gateway_signature, payment_status, admission_status, admission_error, metadata_json, created_at, updated_at) VALUES " . implode(',', $values);
    $res = $wpdb->query($sql);
    if ($res === false) {
        fwrite(STDERR, "Order batch insert failed: " . $wpdb->last_error . "\n");
        exit(1);
    }
    $seededOrders += $limit;
}

$seedElapsedMs = round((microtime(true) - $tStart) * 1000, 1);

// 3. Optional scale benchmark queries
$benchmarks = [];
if ($doBenchmark) {
    $queries = [
        'kpi_orders_aggregate' => "SELECT payment_status, COUNT(*) AS cnt, COALESCE(SUM(amount),0) AS total_amt FROM {$p}cnm_orders GROUP BY payment_status",
        'orders_paginated_p1'  => "SELECT id, order_number, student_id, product_code, amount, payment_status, created_at FROM {$p}cnm_orders ORDER BY id DESC LIMIT 50 OFFSET 0",
        'orders_paginated_p50' => "SELECT id, order_number, student_id, product_code, amount, payment_status, created_at FROM {$p}cnm_orders ORDER BY id DESC LIMIT 50 OFFSET 2500",
        'students_search_page' => "SELECT ID, user_login, user_email, display_name FROM {$wpdb->users} WHERE user_login LIKE 'cnm_scale_stu_%' ORDER BY ID DESC LIMIT 50",
    ];
    foreach ($queries as $qName => $qSql) {
        $qt0 = microtime(true);
        $wpdb->get_results($qSql, ARRAY_A);
        $benchmarks[$qName . '_ms'] = round((microtime(true) - $qt0) * 1000, 2);
    }
}

$postInv = cnm_qa_verify_invariants($wpdb);

$out = [
    'action'          => 'seed',
    'seeded_students' => count($seededUserIds),
    'seeded_orders'   => $seededOrders,
    'elapsed_ms'      => $seedElapsedMs,
    'benchmarks'      => $benchmarks,
    'invariants_ok'   => $postInv['ok'],
    'invariants'      => $postInv['checks'],
];

if ($asJson) {
    echo json_encode($out, JSON_PRETTY_PRINT) . PHP_EOL;
} else {
    echo "=== CNM Scale Seed Harness (A02/A12) ===\n";
    echo "Seeded students : " . count($seededUserIds) . "\n";
    echo "Seeded orders   : {$seededOrders}\n";
    echo "Elapsed         : {$seedElapsedMs} ms\n";
    if (!empty($benchmarks)) {
        echo "Benchmarks:\n";
        foreach ($benchmarks as $k => $ms) {
            echo "  - {$k}: {$ms} ms\n";
        }
    }
    echo "Invariants OK   : " . ($postInv['ok'] ? 'YES' : 'NO') . "\n";
}

exit($postInv['ok'] ? 0 : 1);

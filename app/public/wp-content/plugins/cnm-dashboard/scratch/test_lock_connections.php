<?php
require_once __DIR__ . '/../../../../wp-load.php';

$connA = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
$connB = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);

$lockName = 'test_conn_lock_' . time();

$lockA = (int) $connA->get_var($connA->prepare("SELECT GET_LOCK(%s, 1)", $lockName));
echo "Connection A GET_LOCK: " . $lockA . "\n";

$lockB = (int) $connB->get_var($connB->prepare("SELECT GET_LOCK(%s, 1)", $lockName));
echo "Connection B GET_LOCK (should be 0 - timeout): " . $lockB . "\n";

$relA = (int) $connA->get_var($connA->prepare("SELECT RELEASE_LOCK(%s)", $lockName));
echo "Connection A RELEASE_LOCK: " . $relA . "\n";

$lockBRetry = (int) $connB->get_var($connB->prepare("SELECT GET_LOCK(%s, 1)", $lockName));
echo "Connection B GET_LOCK retry (should be 1): " . $lockBRetry . "\n";

$relB = (int) $connB->get_var($connB->prepare("SELECT RELEASE_LOCK(%s)", $lockName));
echo "Connection B RELEASE_LOCK: " . $relB . "\n";

<?php
$target = 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/tests/test_f8_verified_migrations_test.php';
$res = @file_put_contents($target, "<?php\n// test\n");
if ($res !== false) {
    echo "SUCCESS: Wrote $res bytes\n";
    unlink($target);
} else {
    $err = error_get_last();
    echo "FAILED: " . ($err['message'] ?? 'Unknown error') . "\n";
}

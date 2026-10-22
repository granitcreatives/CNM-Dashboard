<?php
require_once __DIR__ . '/../app/public/wp-load.php';
use CNM\Dashboard\Database\Migrations\ShiftSeedDataMigration;

$mig = new ShiftSeedDataMigration();
try {
    $mig->assertPostconditions();
    echo "assertPostconditions PASSED!\n";
} catch (\Throwable $e) {
    echo "assertPostconditions FAILED: " . $e->getMessage() . "\n";
}

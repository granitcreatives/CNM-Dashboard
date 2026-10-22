<?php
require_once __DIR__ . '/../app/public/wp-load.php';
require_once __DIR__ . '/../app/public/wp-content/plugins/cnm-dashboard/cnm-dashboard.php';

try {
    $migration = new \CNM\Dashboard\Database\Migrations\AddTransactionalOutboxTablesMigration();
    echo "Testing UP...\n";
    $migration->up();
    echo "Testing assertPostconditions...\n";
    $migration->assertPostconditions();
    echo "PASS: Up + assertPostconditions succeeded!\n";

    echo "Testing DOWN...\n";
    $migration->down();
    echo "PASS: Down succeeded!\n";

    echo "Re-applying UP...\n";
    $migration->up();
    $migration->assertPostconditions();
    echo "PASS: Re-up succeeded!\n";
} catch (\Throwable $e) {
    echo "FAIL: " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n";
    exit(1);
}

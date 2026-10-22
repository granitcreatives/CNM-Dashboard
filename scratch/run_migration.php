<?php
define('WP_USE_THEMES', false);
require_once 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-load.php';

use CNM\Dashboard\Database\TableInstaller;

echo "Target version: " . TableInstaller::getTargetVersion() . PHP_EOL;
echo "Current DB version before: " . get_option('_cnm_db_version') . PHP_EOL;

try {
    TableInstaller::install();
    echo "TableInstaller::install() executed successfully!" . PHP_EOL;
    echo "Current DB version after: " . get_option('_cnm_db_version') . PHP_EOL;
} catch (\Throwable $e) {
    echo "Migration failed: " . $e->getMessage() . PHP_EOL;
    echo $e->getTraceAsString() . PHP_EOL;
}

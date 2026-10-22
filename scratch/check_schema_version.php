<?php
require_once 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-load.php';

$vm = new \CNM\Dashboard\Database\VersionManager();
echo "Active schema version (_cnm_db_version): " . $vm->getCurrentVersion() . "\n";
echo "Raw persisted version: " . var_export($vm->getRawPersistedVersion(), true) . "\n";
echo "TableInstaller target version: " . \CNM\Dashboard\Database\TableInstaller::getTargetVersion() . "\n";
echo "Needs upgrade to 7.5.0: " . var_export($vm->needsUpgrade('7.5.0'), true) . "\n";

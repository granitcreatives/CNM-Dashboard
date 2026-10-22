<?php
require_once __DIR__ . '/../app/public/wp-load.php';
use CNM\Dashboard\Database\VersionManager;

$vm = new VersionManager();
echo "Current version: " . $vm->getCurrentVersion() . "\n";
echo "Raw persisted version: " . $vm->getRawPersistedVersion() . "\n";
echo "Applied versions:\n";
print_r($vm->getAppliedVersions());

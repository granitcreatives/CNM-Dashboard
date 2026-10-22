<?php
$dir = "C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Database/Migrations";
require_once "C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-load.php";

$files = glob("$dir/*.php");
sort($files);

foreach ($files as $file) {
    require_once $file;
    $content = file_get_contents($file);
    if (preg_match('/class\s+([A-Za-z0-9_]+)\s+extends/i', $content, $m)) {
        $className = "CNM\\Dashboard\\Database\\Migrations\\" . $m[1];
        if (class_exists($className)) {
            $instance = new $className();
            $version = $instance->getVersion();
            
            $ref = new ReflectionClass($instance);
            
            $reqTables = $ref->hasProperty('requiredTables') ? $ref->getProperty('requiredTables')->getValue($instance) : [];
            $reqCols = $ref->hasProperty('requiredColumns') ? $ref->getProperty('requiredColumns')->getValue($instance) : [];
            $reqIdxs = $ref->hasProperty('requiredIndexes') ? $ref->getProperty('requiredIndexes')->getValue($instance) : [];
            $reqColDefs = $ref->hasProperty('requiredColumnDefinitions') ? $ref->getProperty('requiredColumnDefinitions')->getValue($instance) : [];
            $reqIdxDefs = $ref->hasProperty('requiredIndexDefinitions') ? $ref->getProperty('requiredIndexDefinitions')->getValue($instance) : [];

            echo "=== $className ($version) ===\n";
            echo "Tables: " . implode(', ', $reqTables) . "\n";
            foreach ($reqCols as $t => $cols) {
                echo "  Cols on $t: " . implode(', ', $cols) . "\n";
            }
            foreach ($reqIdxs as $t => $idxs) {
                echo "  Idxs on $t: " . implode(', ', $idxs) . "\n";
            }
            if (!empty($reqColDefs)) {
                echo "  ColDefs on: " . implode(', ', array_keys($reqColDefs)) . "\n";
            }
            if (!empty($reqIdxDefs)) {
                echo "  IdxDefs on: " . implode(', ', array_keys($reqIdxDefs)) . "\n";
            }
        }
    }
}

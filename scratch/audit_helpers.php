<?php
$dir = "C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Database/Migrations";
foreach (glob("$dir/*.php") as $file) {
    $content = file_get_contents($file);
    preg_match_all('/(addColumnIfNotExists|dropColumnIfExists|addIndexIfNotExists|dropIndexIfExists)\s*\((.*?)\);/s', $content, $matches, PREG_SET_ORDER);
    foreach ($matches as $m) {
        $method = $m[1];
        $args = trim($m[2]);
        echo basename($file) . ": " . $method . "(" . preg_replace('/\s+/', ' ', $args) . ")\n";
    }
}

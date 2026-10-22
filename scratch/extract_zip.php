<?php
$zipPath = 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/F8_Verified_Migrations.zip';
$zip = new ZipArchive();
if ($zip->open($zipPath) === true) {
    echo "Entries count: " . $zip->numFiles . "\n";
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $stat = $zip->statIndex($i);
        if (str_contains($stat['name'], 'test_f8')) {
            echo "Found: " . $stat['name'] . " (" . $stat['size'] . " bytes)\n";
            $content = $zip->getFromIndex($i);
            $target = 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/tests/test_f8_verified_migrations.php';
            file_put_contents($target, $content);
            echo "Wrote to: $target\n";
        }
    }
    $zip->close();
} else {
    echo "Could not open ZIP\n";
}

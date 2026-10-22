Add-Type -AssemblyName System.IO.Compression.FileSystem
$zipPath = 'C:\Users\Preoator\Local Sites\cnm-student-dashboard\F8_Verified_Migrations.zip'
$zip = [System.IO.Compression.ZipFile]::OpenRead($zipPath)
$entry = $zip.GetEntry('tests/test_f8_verified_migrations.php')
if ($entry) {
    $dest = 'C:\Users\Preoator\Local Sites\cnm-student-dashboard\tests\test_f8_verified_migrations.php'
    [System.IO.Compression.ZipFileExtensions]::ExtractToFile($entry, $dest, $true)
    Write-Host "Extracted successfully to $dest (Length: $($entry.Length))"
} else {
    Write-Host "Entry not found in zip"
}
$zip.Dispose()

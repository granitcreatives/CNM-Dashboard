Add-Type -AssemblyName System.IO.Compression.FileSystem
$zip = [System.IO.Compression.ZipFile]::OpenRead('C:\Users\Preoator\Local Sites\cnm-student-dashboard\F8_Verified_Migrations.zip')
$entry = $zip.GetEntry('tests/test_f8_verified_migrations.php')
if ($null -ne $entry) {
    $target = 'C:\Users\Preoator\Local Sites\cnm-student-dashboard\tests\test_f8_verified_migrations.php'
    $stream = $entry.Open()
    $fs = [System.IO.File]::Create($target)
    $stream.CopyTo($fs)
    $fs.Close()
    $stream.Close()
    Write-Host "Extracted test_f8_verified_migrations.php successfully!"
} else {
    Write-Host "Entry was null!"
}
$zip.Dispose()

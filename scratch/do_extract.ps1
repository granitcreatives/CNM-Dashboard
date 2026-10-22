Add-Type -AssemblyName System.IO.Compression.FileSystem
$zip = [System.IO.Compression.ZipFile]::OpenRead('C:\Users\Preoator\Local Sites\cnm-student-dashboard\F8_Verified_Migrations.zip')
$entry = $zip.GetEntry('tests/test_f8_verified_migrations.php')
$target = 'C:\Users\Preoator\Local Sites\cnm-student-dashboard\tests\test_f8_verified_migrations.php'

$inStream = $entry.Open()
$outStream = [System.IO.File]::Open($target, [System.IO.FileMode]::Create)
$inStream.CopyTo($outStream)
$outStream.Dispose()
$inStream.Dispose()
$zip.Dispose()

Write-Output "Extracted: $(Test-Path $target)"

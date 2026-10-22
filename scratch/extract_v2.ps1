Add-Type -AssemblyName System.IO.Compression.FileSystem
$zip = [System.IO.Compression.ZipFile]::OpenRead('C:\Users\Preoator\Local Sites\cnm-student-dashboard\F8_Verified_Migrations.zip')
$entry = $zip.GetEntry('tests/test_f8_verified_migrations.php')
$target = 'C:\Users\Preoator\Local Sites\cnm-student-dashboard\tests\test_f8_verified_migrations_v2.php'
[System.IO.Compression.ZipFileExtensions]::ExtractToFile($entry, $target, $true)
Write-Host "V2 exists: $(Test-Path $target)"
$zip.Dispose()

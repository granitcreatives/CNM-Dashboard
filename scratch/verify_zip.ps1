Add-Type -AssemblyName System.IO.Compression.FileSystem
$zipPath = 'C:\Users\Preoator\Local Sites\cnm-student-dashboard\F8_Verified_Migrations.zip'
$zip = [System.IO.Compression.ZipFile]::OpenRead($zipPath)

Write-Host "Total entries in ZIP: $($zip.Entries.Count)"

$migrations = $zip.Entries | Where-Object { $_.FullName -like '*Database/Migrations/*' }
Write-Host "Total migration files in ZIP: $($migrations.Count)"
foreach ($m in $migrations) {
    Write-Host "  - $($m.FullName) ($($m.Length) bytes)"
}

$reports = $zip.Entries | Where-Object { $_.FullName -like 'docs/*' }
Write-Host "Documentation reports in ZIP: $($reports.Count)"
foreach ($r in $reports) {
    Write-Host "  - $($r.FullName) ($($r.Length) bytes)"
}

$tests = $zip.Entries | Where-Object { $_.FullName -like 'tests/*' }
Write-Host "Test files in ZIP: $($tests.Count)"
foreach ($t in $tests) {
    Write-Host "  - $($t.FullName) ($($t.Length) bytes)"
}

$zip.Dispose()

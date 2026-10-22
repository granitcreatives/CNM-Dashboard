Add-Type -AssemblyName System.IO.Compression.FileSystem
$zip = [System.IO.Compression.ZipFile]::OpenRead('C:\Users\Preoator\Local Sites\cnm-student-dashboard\F8_Verified_Migrations.zip')
foreach ($e in $zip.Entries) {
    if ($e.FullName -match 'test_f8') {
        Write-Output "MATCH: '$($e.FullName)' (length $($e.Length))"
    }
}
$zip.Dispose()

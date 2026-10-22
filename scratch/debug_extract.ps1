try {
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    $zipPath = 'C:\Users\Preoator\Local Sites\cnm-student-dashboard\F8_Verified_Migrations.zip'
    $target = 'C:\Users\Preoator\Local Sites\cnm-student-dashboard\tests\test_f8_verified_migrations.php'
    
    $zip = [System.IO.Compression.ZipFile]::OpenRead($zipPath)
    $entry = $zip.GetEntry('tests/test_f8_verified_migrations.php')
    if ($null -eq $entry) {
        Write-Host "Entry is NULL!"
        exit 1
    }
    
    Write-Host "Opening entry stream..."
    $inStream = $entry.Open()
    Write-Host "Creating target file $target..."
    $outStream = [System.IO.File]::Create($target)
    Write-Host "Copying..."
    $inStream.CopyTo($outStream)
    $outStream.Dispose()
    $inStream.Dispose()
    $zip.Dispose()
    Write-Host "Done!"
} catch {
    Write-Host "CAUGHT EXCEPTION: $($_.Exception.ToString())"
}

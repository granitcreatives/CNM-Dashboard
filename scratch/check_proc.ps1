Get-Process | ForEach-Object {
    try {
        if ($_.Modules | Where-Object { $_.FileName -like '*cnm*' }) {
            Write-Host "Process $($_.Id) ($($_.ProcessName)) has cnm module"
        }
    } catch {}
}
Write-Host "Check complete"

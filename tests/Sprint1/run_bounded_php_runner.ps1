param(
    [Parameter(Mandatory = $true)][string]$RunnerScript,
    [Parameter(Mandatory = $true)][string]$LogBaseName,
    [int]$ExternalWatchdogSec = 360
)

$ErrorActionPreference = 'Stop'

$repoRoot = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)
$logDir   = Join-Path $repoRoot 'scratch'
if (-not (Test-Path $logDir)) {
    New-Item -ItemType Directory -Path $logDir | Out-Null
}

$phpExe = 'C:\Users\Preoator\AppData\Roaming\Local\lightning-services\php-8.2.29+0\bin\win64\php.exe'
$phpIni = 'C:\Users\Preoator\AppData\Roaming\Local\run\uLJpiaxW1\conf\php\php.ini'

$stdoutLog   = Join-Path $logDir "${LogBaseName}.stdout.log"
$stderrLog   = Join-Path $logDir "${LogBaseName}.stderr.log"
$combinedLog = Join-Path $logDir "${LogBaseName}.log"

foreach ($f in @($stdoutLog, $stderrLog, $combinedLog)) {
    if (Test-Path $f) { Remove-Item -Path $f -Force }
}

$startTs = [DateTime]::UtcNow.ToString('yyyy-MM-ddTHH:mm:ss.fffZ')
$sw = [System.Diagnostics.Stopwatch]::StartNew()

$argString = "-c `"$phpIni`" `"$RunnerScript`""
$proc = Start-Process -FilePath $phpExe `
    -ArgumentList $argString `
    -RedirectStandardOutput $stdoutLog `
    -RedirectStandardError $stderrLog `
    -PassThru `
    -NoNewWindow

$retainedHandle = $proc.Handle
if ($null -eq $retainedHandle) {
    Write-Error "FATAL: Unable to retain native process handle for PID $($proc.Id)"
    exit 1
}

Write-Output "[$startTs] [EXTERNAL_WATCHDOG_START] runner=$(Split-Path -Leaf $RunnerScript) | pid=$($proc.Id) | watchdog_sec=$ExternalWatchdogSec | stdout=$stdoutLog | stderr=$stderrLog"

$finished = $proc.WaitForExit($ExternalWatchdogSec * 1000)
$sw.Stop()
$endTs = [DateTime]::UtcNow.ToString('yyyy-MM-ddTHH:mm:ss.fffZ')
$durationSec = [math]::Round($sw.Elapsed.TotalSeconds, 2)

if (-not $finished) {
    Write-Output "[$endTs] [EXTERNAL_WATCHDOG_KILL] PID $($proc.Id) exceeded ${ExternalWatchdogSec}s external watchdog (duration=${durationSec}s). Terminating tree..."
    & taskkill.exe /PID $proc.Id /T /F 2>&1 | Out-Default
    $hdr = "[RUN] $(Split-Path -Leaf $RunnerScript) | start=$startTs | end=$endTs | duration_sec=$durationSec | exit_code=125 (EXTERNAL_WATCHDOG_KILL)"
    $combinedLines = @($hdr, '--- STDOUT ---')
    if (Test-Path $stdoutLog) { $combinedLines += Get-Content -Path $stdoutLog }
    $combinedLines += @('--- STDERR ---')
    if (Test-Path $stderrLog) { $combinedLines += Get-Content -Path $stderrLog }
    $combinedLines | Set-Content -Path $combinedLog -Encoding UTF8
    exit 125
}

$proc.WaitForExit()
$proc.Refresh()
$rawExit = $proc.ExitCode

if ($null -eq $rawExit -or "$rawExit" -eq '') {
    Write-Output "[$endTs] [EXTERNAL_WATCHDOG_FAIL] Missing/null exit code for PID $($proc.Id)"
    exit 1
}

$exitCode = [int]$rawExit
$hdr = "[RUN] $(Split-Path -Leaf $RunnerScript) | start=$startTs | end=$endTs | duration_sec=$durationSec | exit_code=$exitCode"
$combinedLines = @($hdr)
if (Test-Path $stdoutLog) { $combinedLines += Get-Content -Path $stdoutLog }
if ((Test-Path $stderrLog) -and ((Get-Item $stderrLog).Length -gt 0)) {
    $combinedLines += @('--- STDERR ---')
    $combinedLines += Get-Content -Path $stderrLog
}
$combinedLines | Set-Content -Path $combinedLog -Encoding UTF8

Write-Output $hdr
if (Test-Path $stdoutLog) {
    Get-Content -Path $stdoutLog | Select-Object -Last 45
}
if ((Test-Path $stderrLog) -and ((Get-Item $stderrLog).Length -gt 0)) {
    Write-Output '--- STDERR (tail) ---'
    Get-Content -Path $stderrLog | Select-Object -Last 20
}

if ($exitCode -ne 0) {
    exit $(if ($exitCode -gt 0) { $exitCode } else { 1 })
}
exit 0

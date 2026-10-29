$ErrorActionPreference = 'Stop'

$repoRoot = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)
$logDir   = Join-Path $repoRoot 'scratch'
if (-not (Test-Path $logDir)) {
    New-Item -ItemType Directory -Path $logDir | Out-Null
}

$phpExe     = 'C:\Users\Preoator\AppData\Roaming\Local\lightning-services\php-8.2.29+0\bin\win64\php.exe'
$phpIni     = 'C:\Users\Preoator\AppData\Roaming\Local\run\uLJpiaxW1\conf\php\php.ini'
$testScript = Join-Path $PSScriptRoot 'ReinforceRunnerTimeoutTest.php'

$demoStdout   = Join-Path $logDir 'reinforce_timeout_demo.stdout.log'
$demoStderr   = Join-Path $logDir 'reinforce_timeout_demo.stderr.log'
$watchdogLog  = Join-Path $logDir 'reinforce_timeout_demo.watchdog.log'

foreach ($f in @($demoStdout, $demoStderr, $watchdogLog)) {
    if (Test-Path $f) { Remove-Item -Path $f -Force }
}
Get-ChildItem -Path $logDir -Filter 'reinforce_child_synthetic_stall_*' -ErrorAction SilentlyContinue | Remove-Item -Force

function Write-WatchdogLog([string]$Message) {
    $ts = [DateTime]::UtcNow.ToString('yyyy-MM-ddTHH:mm:ss.fffZ')
    $line = "[$ts] $Message"
    Add-Content -Path $watchdogLog -Value $line -Encoding UTF8
    Write-Output $line
}

$watchdogTimeoutMs = 30000 # Independent 30-second external watchdog outside PHP
$sw = [System.Diagnostics.Stopwatch]::StartNew()

Write-WatchdogLog "[WATCHDOG_START] timeout_ms=$watchdogTimeoutMs | stdout=$demoStdout | stderr=$demoStderr"

$argString = "-c `"$phpIni`" `"$testScript`""
$proc = Start-Process -FilePath $phpExe `
    -ArgumentList $argString `
    -RedirectStandardOutput $demoStdout `
    -RedirectStandardError $demoStderr `
    -PassThru `
    -NoNewWindow

# Retain the native Win32 process handle immediately on startup so Windows PowerShell 5.1
# preserves ExitCode access after child termination.
$retainedHandle = $proc.Handle
if ($null -eq $retainedHandle) {
    Write-WatchdogLog "[WATCHDOG_RESULT] FAILED (unable to retain native process handle for PID $($proc.Id))"
    exit 1
}

Write-WatchdogLog "[WATCHDOG_CHILD_STARTED] php_test_pid=$($proc.Id) | handle_retained=true"

$finishedInTime = $proc.WaitForExit($watchdogTimeoutMs)
$sw.Stop()
$elapsedSec = [math]::Round($sw.Elapsed.TotalSeconds, 3)

if (-not $finishedInTime) {
    Write-WatchdogLog "[EXTERNAL_WATCHDOG_KILL] php_test_pid=$($proc.Id) exceeded 30s external watchdog (elapsed=${elapsedSec}s)! Terminating tree and marking DEMONSTRATION FAILED."
    & taskkill.exe /PID $proc.Id /T /F 2>&1 | ForEach-Object { Write-WatchdogLog "  [WATCHDOG_TASKKILL] $_" }
    exit 125
}

$proc.WaitForExit()
$proc.Refresh()
$rawExitCode = $proc.ExitCode

Write-WatchdogLog "[WATCHDOG_CHILD_EXITED] php_test_pid=$($proc.Id) | elapsed_sec=$elapsedSec | php_exit_code=$rawExitCode"

Write-Output '--- Saved reinforce_timeout_demo.stdout.log ---'
if (Test-Path $demoStdout) { Get-Content -Path $demoStdout }

$runnerStdout = Join-Path $logDir 'reinforce_timeout_runner.stdout.log'
$runnerStderr = Join-Path $logDir 'reinforce_timeout_runner.stderr.log'
Write-Output '--- Saved reinforce_timeout_runner.stdout.log ---'
if (Test-Path $runnerStdout) { Get-Content -Path $runnerStdout }
Write-Output '--- Saved reinforce_timeout_runner.stderr.log ---'
if (Test-Path $runnerStderr) { Get-Content -Path $runnerStderr }

if ($null -eq $rawExitCode -or "$rawExitCode" -eq '') {
    Write-WatchdogLog "[WATCHDOG_RESULT] FAILED (missing/null php_exit_code)"
    exit 1
}

$phpExitCode = [int]$rawExitCode
if ($phpExitCode -ne 0) {
    $failCode = if ($phpExitCode -gt 0) { $phpExitCode } else { 1 }
    Write-WatchdogLog "[WATCHDOG_RESULT] FAILED (php_exit_code=$phpExitCode)"
    exit $failCode
}

if ($elapsedSec -ge 20.0) {
    Write-WatchdogLog "[WATCHDOG_RESULT] FAILED (elapsed_sec=$elapsedSec >= 20.0s budget)"
    exit 1
}

Write-WatchdogLog "[WATCHDOG_RESULT] PASSED (elapsed_sec=${elapsedSec}s < 20s, php_exit_code=$phpExitCode)"
exit 0

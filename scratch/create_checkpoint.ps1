$chk = 'C:\Users\Preoator\.gemini\antigravity\brain\96e37fc0-d16f-4998-8979-94943f45cac9\checkpoints\pre_f1_f9_5defects_20261019_190500'
New-Item -ItemType Directory -Path $chk -Force | Out-Null

git status > (Join-Path $chk 'git_status.txt')
git diff > (Join-Path $chk 'git_diff.patch')

$base = 'C:\Users\Preoator\Local Sites\cnm-student-dashboard\app\public\wp-content\plugins\cnm-dashboard'
Copy-Item (Join-Path $base 'app\Database\EntitlementRepository.php') $chk
Copy-Item (Join-Path $base 'app\Services\Auth\AccessPolicy.php') $chk
Copy-Item (Join-Path $base 'app\Services\Auth\AuthorizationService.php') $chk
Copy-Item (Join-Path $base 'app\Services\Auth\EntitlementReconciliationService.php') $chk
Copy-Item (Join-Path $base 'app\Controllers\AdminController.php') $chk
Copy-Item (Join-Path $base 'modules\Dashboard\Services\DashboardAggregatorService.php') $chk

Write-Host "Checkpoint created at: $chk"
Get-ChildItem $chk

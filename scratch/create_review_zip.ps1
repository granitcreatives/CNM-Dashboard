$zipPath = 'C:\Users\Preoator\Local Sites\cnm-student-dashboard\F1_F9_Policy_Coverage_Review.zip'
if (Test-Path $zipPath) {
    Remove-Item -Force $zipPath
}

$tempDir = [System.IO.Path]::Combine([System.IO.Path]::GetTempPath(), 'f1_f9_review_' + [System.Guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Path $tempDir -Force | Out-Null

$basePlugin = 'C:\Users\Preoator\Local Sites\cnm-student-dashboard\app\public\wp-content\plugins\cnm-dashboard'
$baseTests = 'C:\Users\Preoator\Local Sites\cnm-student-dashboard\tests'
$reportPath = 'C:\Users\Preoator\.gemini\antigravity\brain\96e37fc0-d16f-4998-8979-94943f45cac9\F1_F9_Policy_and_Coverage_Review_Report.md'

$files = @(
    # Core Plugin & Bootstrap
    @{ Source = (Join-Path $basePlugin 'cnm-dashboard.php'); Target = 'wp-content/plugins/cnm-dashboard/cnm-dashboard.php' },

    # Routes & Routing
    @{ Source = (Join-Path $basePlugin 'routes\web.php'); Target = 'wp-content/plugins/cnm-dashboard/routes/web.php' },
    @{ Source = (Join-Path $basePlugin 'app\Routing\Router.php'); Target = 'wp-content/plugins/cnm-dashboard/app/Routing/Router.php' },

    # Services & Auth
    @{ Source = (Join-Path $basePlugin 'app\Services\Auth\AccessPolicy.php'); Target = 'wp-content/plugins/cnm-dashboard/app/Services/Auth/AccessPolicy.php' },
    @{ Source = (Join-Path $basePlugin 'app\Services\Auth\AuthorizationService.php'); Target = 'wp-content/plugins/cnm-dashboard/app/Services/Auth/AuthorizationService.php' },
    @{ Source = (Join-Path $basePlugin 'app\Services\Auth\EntitlementReconciliationService.php'); Target = 'wp-content/plugins/cnm-dashboard/app/Services/Auth/EntitlementReconciliationService.php' },
    @{ Source = (Join-Path $basePlugin 'app\Services\DashboardServiceProvider.php'); Target = 'wp-content/plugins/cnm-dashboard/app/Services/DashboardServiceProvider.php' },
    @{ Source = (Join-Path $basePlugin 'app\Services\BlueprintReadModelService.php'); Target = 'wp-content/plugins/cnm-dashboard/app/Services/BlueprintReadModelService.php' },
    @{ Source = (Join-Path $basePlugin 'app\Services\OperatorProfileReadModelService.php'); Target = 'wp-content/plugins/cnm-dashboard/app/Services/OperatorProfileReadModelService.php' },
    @{ Source = (Join-Path $basePlugin 'app\Services\ProgressRadarReadModelService.php'); Target = 'wp-content/plugins/cnm-dashboard/app/Services/ProgressRadarReadModelService.php' },
    @{ Source = (Join-Path $basePlugin 'modules\Dashboard\Services\DashboardAggregatorService.php'); Target = 'wp-content/plugins/cnm-dashboard/modules/Dashboard/Services/DashboardAggregatorService.php' },
    @{ Source = (Join-Path $basePlugin 'modules\Dashboard\DTOs\DashboardDTO.php'); Target = 'wp-content/plugins/cnm-dashboard/modules/Dashboard/DTOs/DashboardDTO.php' },

    # Templates & Views
    @{ Source = (Join-Path $basePlugin 'templates\dashboard\overview.php'); Target = 'wp-content/plugins/cnm-dashboard/templates/dashboard/overview.php' },
    @{ Source = (Join-Path $basePlugin 'templates\components\sidebar.php'); Target = 'wp-content/plugins/cnm-dashboard/templates/components/sidebar.php' },
    @{ Source = (Join-Path $basePlugin 'templates\dashboard\student-shell.php'); Target = 'wp-content/plugins/cnm-dashboard/templates/dashboard/student-shell.php' },
    @{ Source = (Join-Path $basePlugin 'templates\dashboard\refocus\mock-autopsy.php'); Target = 'wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/mock-autopsy.php' },
    @{ Source = (Join-Path $basePlugin 'templates\dashboard\refocus\daily-missions.php'); Target = 'wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/daily-missions.php' },
    @{ Source = (Join-Path $basePlugin 'templates\dashboard\refocus\power-planner.php'); Target = 'wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/power-planner.php' },
    @{ Source = (Join-Path $basePlugin 'templates\dashboard\refocus\focus-block.php'); Target = 'wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/focus-block.php' },
    @{ Source = (Join-Path $basePlugin 'templates\dashboard\refocus\blueprint.php'); Target = 'wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/blueprint.php' },
    @{ Source = (Join-Path $basePlugin 'templates\dashboard\rewire\mission-launch.php'); Target = 'wp-content/plugins/cnm-dashboard/templates/dashboard/rewire/mission-launch.php' },
    @{ Source = (Join-Path $basePlugin 'templates\dashboard\rewire\operator-hq.php'); Target = 'wp-content/plugins/cnm-dashboard/templates/dashboard/rewire/operator-hq.php' },
    @{ Source = (Join-Path $basePlugin 'templates\dashboard\rewire\identity-audit.php'); Target = 'wp-content/plugins/cnm-dashboard/templates/dashboard/rewire/identity-audit.php' },
    @{ Source = (Join-Path $basePlugin 'templates\dashboard\rewire\operator-profile.php'); Target = 'wp-content/plugins/cnm-dashboard/templates/dashboard/rewire/operator-profile.php' },
    @{ Source = (Join-Path $basePlugin 'templates\dashboard\rewire\progress-radar.php'); Target = 'wp-content/plugins/cnm-dashboard/templates/dashboard/rewire/progress-radar.php' },
    @{ Source = (Join-Path $basePlugin 'templates\dashboard\rewire\reset-engine.php'); Target = 'wp-content/plugins/cnm-dashboard/templates/dashboard/rewire/reset-engine.php' },

    # Controllers
    @{ Source = (Join-Path $basePlugin 'app\Controllers\AbstractUniversalToolController.php'); Target = 'wp-content/plugins/cnm-dashboard/app/Controllers/AbstractUniversalToolController.php' },
    @{ Source = (Join-Path $basePlugin 'app\Controllers\AdminController.php'); Target = 'wp-content/plugins/cnm-dashboard/app/Controllers/AdminController.php' },
    @{ Source = (Join-Path $basePlugin 'modules\Refocus\Controllers\FocusSessionController.php'); Target = 'wp-content/plugins/cnm-dashboard/modules/Refocus/Controllers/FocusSessionController.php' },
    @{ Source = (Join-Path $basePlugin 'modules\StudyPlanner\Controllers\StudyPlannerController.php'); Target = 'wp-content/plugins/cnm-dashboard/modules/StudyPlanner/Controllers/StudyPlannerController.php' },
    @{ Source = (Join-Path $basePlugin 'modules\TestManagement\Controllers\TestController.php'); Target = 'wp-content/plugins/cnm-dashboard/modules/TestManagement/Controllers/TestController.php' },

    # Database Repositories & Migrations
    @{ Source = (Join-Path $basePlugin 'app\Database\EntitlementRepository.php'); Target = 'wp-content/plugins/cnm-dashboard/app/Database/EntitlementRepository.php' },
    @{ Source = (Join-Path $basePlugin 'app\Database\TableInstaller.php'); Target = 'wp-content/plugins/cnm-dashboard/app/Database/TableInstaller.php' },
    @{ Source = (Join-Path $basePlugin 'app\Database\UniversalToolRepository.php'); Target = 'wp-content/plugins/cnm-dashboard/app/Database/UniversalToolRepository.php' },
    @{ Source = (Join-Path $basePlugin 'app\Database\MockAutopsyRepository.php'); Target = 'wp-content/plugins/cnm-dashboard/app/Database/MockAutopsyRepository.php' },
    @{ Source = (Join-Path $basePlugin 'app\Database\ReviewQueueRepository.php'); Target = 'wp-content/plugins/cnm-dashboard/app/Database/ReviewQueueRepository.php' },
    @{ Source = (Join-Path $basePlugin 'app\Database\Migrations\AddEntitlementsTablesMigration.php'); Target = 'wp-content/plugins/cnm-dashboard/app/Database/Migrations/AddEntitlementsTablesMigration.php' },
    @{ Source = (Join-Path $basePlugin 'app\Database\Migrations\AddMockAutopsyTablesMigration.php'); Target = 'wp-content/plugins/cnm-dashboard/app/Database/Migrations/AddMockAutopsyTablesMigration.php' },
    @{ Source = (Join-Path $basePlugin 'app\Database\Migrations\AddReviewQueueTablesMigration.php'); Target = 'wp-content/plugins/cnm-dashboard/app/Database/Migrations/AddReviewQueueTablesMigration.php' },
    @{ Source = (Join-Path $basePlugin 'app\Database\Migrations\AddMissingSprint3DashboardSnapshotColumnsMigration.php'); Target = 'wp-content/plugins/cnm-dashboard/app/Database/Migrations/AddMissingSprint3DashboardSnapshotColumnsMigration.php' },

    # Exceptions
    @{ Source = (Join-Path $basePlugin 'app\Exceptions\StalePlannerConflictException.php'); Target = 'wp-content/plugins/cnm-dashboard/app/Exceptions/StalePlannerConflictException.php' },

    # Test Suites & Concurrency Harness
    @{ Source = (Join-Path $baseTests 'test_f1_f9_implementation_gaps.php'); Target = 'tests/test_f1_f9_implementation_gaps.php' },
    @{ Source = (Join-Path $baseTests 'test_concurrency_worker.php'); Target = 'tests/test_concurrency_worker.php' },
    @{ Source = (Join-Path $baseTests 'test_f1_f9_defects_regression.php'); Target = 'tests/test_f1_f9_defects_regression.php' },
    @{ Source = (Join-Path $baseTests 'test_policy_coverage_review.php'); Target = 'tests/test_policy_coverage_review.php' },
    @{ Source = (Join-Path $baseTests 'test_entitlements_access.php'); Target = 'tests/test_entitlements_access.php' },
    @{ Source = (Join-Path $baseTests 'test_sprint0_rest_http.php'); Target = 'tests/test_sprint0_rest_http.php' },
    @{ Source = (Join-Path $baseTests 'test_mock_autopsy_acceptance.php'); Target = 'tests/test_mock_autopsy_acceptance.php' },

    # Documentation & Audit Report
    @{ Source = $reportPath; Target = 'docs/F1_F9_Policy_and_Coverage_Review_Report.md' }
)

foreach ($f in $files) {
    if (-not (Test-Path $f.Source)) {
        Write-Error ("Source file not found: " + $f.Source)
        exit 1
    }
    $targetFull = [System.IO.Path]::Combine($tempDir, ($f.Target -replace '/', '\'))
    $targetDir = [System.IO.Path]::GetDirectoryName($targetFull)
    if (-not (Test-Path $targetDir)) {
        New-Item -ItemType Directory -Path $targetDir -Force | Out-Null
    }
    Copy-Item -Path $f.Source -Destination $targetFull -Force
}

Compress-Archive -Path (Join-Path $tempDir '*') -DestinationPath $zipPath -Force
Remove-Item -Path $tempDir -Recurse -Force

Write-Host "ZIP created successfully: $zipPath"
Add-Type -AssemblyName System.IO.Compression.FileSystem
$zip = [System.IO.Compression.ZipFile]::OpenRead($zipPath)
Write-Host "Total entries in archive: " $zip.Entries.Count
$zip.Entries | Select-Object FullName, Length | Format-Table -AutoSize
$zip.Dispose()

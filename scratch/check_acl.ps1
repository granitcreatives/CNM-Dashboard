$file = 'C:\Users\Preoator\Local Sites\cnm-student-dashboard\tests\test_f8_verified_migrations.php'
if ([System.IO.File]::Exists($file)) {
    Write-Host "File exists!"
    $acl = Get-Acl $file
    Write-Host "Owner: $($acl.Owner)"
} else {
    Write-Host "File does not exist via [System.IO.File]::Exists"
}

# Try to see if directory has special attributes or permissions
$dir = 'C:\Users\Preoator\Local Sites\cnm-student-dashboard\tests'
$dirAcl = Get-Acl $dir
Write-Host "Directory Owner: $($dirAcl.Owner)"

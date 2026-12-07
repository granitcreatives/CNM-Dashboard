<#
.SYNOPSIS
    Package a clean, verifiable CNM Dashboard staging/production release ZIP + SHA-256 manifest.
.DESCRIPTION
    1. Rebuilds minified esbuild assets (`npm run build`), runs `npm run lint:js` and `npm run guard:native-dialogs`.
    2. Verifies `assets/dist/manifest.json` exists.
    3. Stages a clean `cnm-dashboard/` tree excluding dev/local-only files
       (`node_modules/`, `tests/`, `.git/`, `*.log`, `*.tmp`, `*.bak`, `scratch/`,
        `founder_evidence/`, `wp-config.php`, `.env*`, `app/protected_resources/`).
    4. Creates `releases/cnm-dashboard-v8.31.0-staging.zip` and `.sha256`.
    5. Validates archive contents using `System.IO.Compression.ZipFile::OpenRead`.
#>
param(
    [string]$Version = 'v8.31.0-staging',
    [switch]$SkipBuild
)

$ErrorActionPreference = 'Stop'

$RepoRoot   = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$PluginDir  = Join-Path $RepoRoot 'app\public\wp-content\plugins\cnm-dashboard'
$ReleaseDir = Join-Path $RepoRoot 'releases'
$ZipName    = "cnm-dashboard-$Version.zip"
$ZipPath    = Join-Path $ReleaseDir $ZipName
$ShaPath    = "$ZipPath.sha256"

if (!(Test-Path $PluginDir)) {
    throw "Plugin directory not found: $PluginDir"
}

Push-Location $RepoRoot
try {
    if (-not $SkipBuild) {
        Write-Host '[1/5] Running esbuild production asset build, JS lint & native dialog guard...' -ForegroundColor Cyan
        & npm run build; if ($LASTEXITCODE -ne 0) { throw 'npm run build failed.' }
        & npm run lint:js; if ($LASTEXITCODE -ne 0) { throw 'npm run lint:js failed.' }
        & npm run guard:native-dialogs; if ($LASTEXITCODE -ne 0) { throw 'npm run guard:native-dialogs failed.' }
    }

    $manifestFile = Join-Path $PluginDir 'assets\dist\manifest.json'
    if (!(Test-Path $manifestFile)) {
        throw "Required dist manifest missing: $manifestFile"
    }

    if (!(Test-Path $ReleaseDir)) {
        New-Item -ItemType Directory -Path $ReleaseDir -Force | Out-Null
    }

    $StageParent = Join-Path ([System.IO.Path]::GetTempPath()) ("cnm_release_stage_" + [guid]::NewGuid().ToString('N').Substring(0, 8))
    $StagePlugin = Join-Path $StageParent 'cnm-dashboard'
    New-Item -ItemType Directory -Path $StagePlugin -Force | Out-Null

    Write-Host "[2/5] Staging clean cnm-dashboard/ artifact into $StagePlugin ..." -ForegroundColor Cyan

    $ExcludeTopDirs = @('tests', 'node_modules', '.git', 'scratch', 'founder_evidence', 'releases')
    $ExcludeFilesRegex = '(?i)(\.(log|tmp|bak|swp|zip|sha256)$|^\.env|wp-config\.php$)'

    $pluginPrefixLen = $PluginDir.TrimEnd('\', '/').Length + 1
    $stagedCount = 0

    Get-ChildItem -Path $PluginDir -Recurse -File -Force | ForEach-Object {
        $full = $_.FullName
        $rel  = $full.Substring($pluginPrefixLen)
        $parts = $rel -split '[\\/]'

        if ($parts.Count -gt 1 -and ($ExcludeTopDirs -contains $parts[0].ToLowerInvariant())) {
            return
        }
        if ($rel -match '(?i)(^|[\\/])(node_modules|\.git|scratch|founder_evidence|tests)([\\/]|$)') {
            return
        }
        if ($_.Name -match $ExcludeFilesRegex) {
            return
        }

        $dest = Join-Path $StagePlugin $rel
        $destDir = Split-Path -Parent $dest
        if (!(Test-Path $destDir)) {
            New-Item -ItemType Directory -Path $destDir -Force | Out-Null
        }
        [System.IO.File]::Copy($full, $dest, $true)
        $stagedCount++
    }

    if ($stagedCount -lt 50) {
        throw "Unexpectedly low staged file count ($stagedCount). Aborting."
    }

    if (Test-Path $ZipPath) { Remove-Item -Force $ZipPath }
    if (Test-Path $ShaPath) { Remove-Item -Force $ShaPath }

    Write-Host "[3/5] Compressing $stagedCount files to $ZipPath ..." -ForegroundColor Cyan
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    [System.IO.Compression.ZipFile]::CreateFromDirectory($StageParent, $ZipPath, [System.IO.Compression.CompressionLevel]::Optimal, $false)

    Write-Host '[4/5] Verifying ZIP contents & zero leaked dev/secret files...' -ForegroundColor Cyan
    $hasMainPhp = $false
    $hasManifest = $false
    $entryCount = 0
    $forbiddenHits = @()

    $zip = [System.IO.Compression.ZipFile]::OpenRead($ZipPath)
    try {
        foreach ($entry in $zip.Entries) {
            if ($entry.FullName.EndsWith('/')) { continue }
            $entryCount++
            $norm = $entry.FullName -replace '\\', '/'
            if ($norm -eq 'cnm-dashboard/cnm-dashboard.php') { $hasMainPhp = $true }
            if ($norm -eq 'cnm-dashboard/assets/dist/manifest.json') { $hasManifest = $true }
            if ($norm -match '(?i)(^|/)(node_modules|tests|\.git|scratch|founder_evidence)(/|$)|wp-config\.php|(^|/)\.env|\.(log|tmp|bak)$') {
                $forbiddenHits += $norm
            }
        }
    } finally {
        $zip.Dispose()
    }

    if (-not $hasMainPhp) { throw 'ZIP verification failed: missing cnm-dashboard/cnm-dashboard.php' }
    if (-not $hasManifest) { throw 'ZIP verification failed: missing cnm-dashboard/assets/dist/manifest.json' }
    if ($forbiddenHits.Count -gt 0) { throw ("ZIP verification failed: forbidden files included: " + ($forbiddenHits -join ', ')) }

    Write-Host '[5/5] Writing SHA-256 checksum manifest...' -ForegroundColor Cyan
    $hash = (Get-FileHash -Path $ZipPath -Algorithm SHA256).Hash.ToLowerInvariant()
    [System.IO.File]::WriteAllText($ShaPath, "$hash *$ZipName`n", (New-Object System.Text.UTF8Encoding $false))

    $zipBytes = (Get-Item $ZipPath).Length
    $zipMb = [math]::Round($zipBytes / 1MB, 2)
    Write-Host "PASS: Packaged $entryCount files -> $ZipPath ($zipMb MB / $zipBytes bytes)" -ForegroundColor Green
    Write-Host "SHA256: $hash  ($ShaPath)" -ForegroundColor Green
} finally {
    if ($StageParent -and (Test-Path $StageParent)) {
        Remove-Item -Recurse -Force $StageParent -ErrorAction SilentlyContinue
    }
    Pop-Location
}

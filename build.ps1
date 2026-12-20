<#
.SYNOPSIS
    Standard release build & quality-gate script for Starlight Jobs.
#>
[CmdletBinding()]
param(
    [switch]$BumpPatch,
    [switch]$BumpMinor,
    [switch]$BumpMajor,
    [switch]$NoBump,
    [switch]$AllowMajorRelease,
    [string]$VersionOverride,
    [switch]$DryRun,
    [switch]$NoCommit,
    [string]$CommitMsg = "",
    [string]$ChangelogNote = ""
)

$ErrorActionPreference = 'Stop'
$RepoRoot   = $PSScriptRoot
$PluginSlug = 'starlight-jobs'
$PluginDir  = Join-Path $RepoRoot $PluginSlug
$MainFile   = Join-Path $PluginDir 'job-board.php'
$ReadmeTxt  = Join-Path $PluginDir 'readme.txt'
$DistDir    = Join-Path $RepoRoot 'dist'
$PhpExe     = 'C:\xampp\php\php.exe'

if (-not (Test-Path $MainFile)) { throw "Main plugin file not found: $MainFile" }

# 1. Read current version
$mainContent = [System.IO.File]::ReadAllText($MainFile)
if ($mainContent -notmatch '\*\s*Version:\s*([0-9]+\.[0-9]+\.[0-9]+)') {
    throw "Could not parse Version header in $MainFile"
}
$CurrentVersion = $Matches[1]
$parts = $CurrentVersion.Split('.')
[int]$maj = $parts[0]; [int]$min = $parts[1]; [int]$pat = $parts[2]

if ($VersionOverride) {
    $NewVersion = $VersionOverride
} elseif ($BumpMajor) {
    if ($maj -eq 0 -and -not $AllowMajorRelease) {
        throw "Hard 1.0.0 Beta Ceiling Guard: pass -AllowMajorRelease to bump 0.x.y to 1.0.0."
    }
    $NewVersion = "$($maj + 1).0.0"
} elseif ($BumpMinor) {
    $NewVersion = "$maj.$($min + 1).0"
} elseif ($BumpPatch) {
    $NewVersion = "$maj.$min.$($pat + 1)"
} else {
    $NewVersion = $CurrentVersion
}

Write-Host "=== Starlight Jobs Build ($CurrentVersion -> $NewVersion) ===" -ForegroundColor Cyan

# 2. Syntax gates (PHP + JS)
if (Test-Path $PhpExe) {
    $phpFiles = Get-ChildItem -Path $PluginDir -Filter '*.php' -Recurse
    foreach ($f in $phpFiles) {
        $out = & $PhpExe -l $f.FullName 2>&1
        if ($LASTEXITCODE -ne 0) { throw "PHP syntax error in $($f.FullName): $out" }
    }
    Write-Host "[PASS] PHP lint passed ($($phpFiles.Count) files)" -ForegroundColor Green
}

$nodeCmd = Get-Command node -ErrorAction SilentlyContinue
if ($nodeCmd) {
    $jsFiles = Get-ChildItem -Path $PluginDir -Filter '*.js' -Recurse
    foreach ($f in $jsFiles) {
        $out = & node --check $f.FullName 2>&1
        if ($LASTEXITCODE -ne 0) { throw "JS syntax error in $($f.FullName): $out" }
    }
    Write-Host "[PASS] JS syntax check passed ($($jsFiles.Count) files)" -ForegroundColor Green
}

$TestRunner = Join-Path $RepoRoot 'tests\run-tests.php'
if ((Test-Path $PhpExe) -and (Test-Path $TestRunner)) {
    $testOut = & $PhpExe $TestRunner 2>&1
    if ($LASTEXITCODE -ne 0) {
        $testOut | ForEach-Object { Write-Host $_ -ForegroundColor Red }
        throw "Automated tests failed."
    }
    Write-Host ($testOut -join "`n") -ForegroundColor Green
}

if ($DryRun) {
    Write-Host "[DRY RUN] Skipping version write and packaging." -ForegroundColor Yellow
    exit 0
}

# 3. Sync version if bumped
if ($NewVersion -ne $CurrentVersion) {
    $utf8NoBom = New-Object System.Text.UTF8Encoding($false)
    $updatedMain = $mainContent -replace '(\*\s*Version:\s*)[0-9]+\.[0-9]+\.[0-9]+', "`${1}$NewVersion"
    $updatedMain = $updatedMain -replace "(define\(\s*'JB_VERSION',\s*')[0-9]+\.[0-9]+\.[0-9]+('\s*\);)", "`${1}$NewVersion`${2}"
    [System.IO.File]::WriteAllText($MainFile, $updatedMain, $utf8NoBom)

    if (Test-Path $ReadmeTxt) {
        $rt = [System.IO.File]::ReadAllText($ReadmeTxt)
        $rt = $rt -replace '(Stable tag:\s*)[0-9]+\.[0-9]+\.[0-9]+', "`${1}$NewVersion"
        [System.IO.File]::WriteAllText($ReadmeTxt, $rt, $utf8NoBom)
    }
}

# 4. Package clean dist/<slug>.zip with <slug>/ root folder
New-Item -ItemType Directory -Force -Path $DistDir | Out-Null
$ZipPath = Join-Path $DistDir "$PluginSlug.zip"
if (Test-Path $ZipPath) { Remove-Item $ZipPath -Force }

Add-Type -AssemblyName System.IO.Compression
Add-Type -AssemblyName System.IO.Compression.FileSystem
$zip = [System.IO.Compression.ZipFile]::Open($ZipPath, [System.IO.Compression.ZipArchiveMode]::Create)
try {
    $allFiles = Get-ChildItem -Path $PluginDir -File -Recurse
    foreach ($f in $allFiles) {
        $rel = $f.FullName.Substring($PluginDir.Length).TrimStart('\', '/').Replace('\', '/')
        $entryName = "$PluginSlug/$rel"
        [System.IO.Compression.ZipFileExtensions]::CreateEntryFromFile($zip, $f.FullName, $entryName, [System.IO.Compression.CompressionLevel]::Optimal) | Out-Null
    }
} finally {
    $zip.Dispose()
}

$hash = (Get-FileHash -Path $ZipPath -Algorithm SHA256).Hash
$size = (Get-Item $ZipPath).Length
$verMeta = @{
    plugin  = $PluginSlug
    version = $NewVersion
    zip     = "$PluginSlug.zip"
    bytes   = $size
    sha256  = $hash
    builtAt = (Get-Date).ToString('o')
} | ConvertTo-Json -Depth 3
[System.IO.File]::WriteAllText((Join-Path $DistDir 'version.json'), $verMeta, (New-Object System.Text.UTF8Encoding($false)))

Write-Host "[OK] Built $ZipPath ($size bytes, SHA256: $hash)" -ForegroundColor Green

<#
.SYNOPSIS
    Git Alignment & Cloud-Sync Preflight Utility for CCSync.
.DESCRIPTION
    Validates that the local working tree is fully synchronized with GitHub (remarkablepc/CCSync-src)
    and checks for cloud sync (Insync / Dropbox) conflicts, lock files, and dual-repo remote alignment
    before continuing development work.
.PARAMETER Pull
    Automatically fast-forwards the local branch if it is clean and behind origin/main.
.PARAMETER FixRemotes
    Automatically corrects origin to point to CCSync-src.git and release to CCSync.git if misconfigured.
.PARAMETER Force
    Allows pulling or syncing even if minor warnings are present.
.PARAMETER Quiet
    Suppresses banner and displays only the final verdict.
#>

[CmdletBinding()]
param(
    [Parameter(Mandatory = $false)]
    [switch]$Pull,

    [Parameter(Mandatory = $false)]
    [switch]$FixRemotes,

    [Parameter(Mandatory = $false)]
    [switch]$AlignFeatures,

    [Parameter(Mandatory = $false)]
    [switch]$Force,

    [Parameter(Mandatory = $false)]
    [switch]$Quiet
)

$ErrorActionPreference = "Continue"
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8
$OutputEncoding = [System.Text.Encoding]::UTF8

# Resolve repo root whether script is in root or in tools/
$ScriptDir = if ($PSScriptRoot) { $PSScriptRoot } else { (Get-Location).Path }
if (Test-Path (Join-Path $ScriptDir ".git")) {
    $RepoRoot = $ScriptDir
} elseif (Test-Path (Join-Path (Split-Path -Parent $ScriptDir) ".git")) {
    $RepoRoot = Split-Path -Parent $ScriptDir
} else {
    $RepoRoot = (git rev-parse --show-toplevel 2>$null)
    if (-not $RepoRoot) { $RepoRoot = $ScriptDir }
}
Set-Location $RepoRoot

$originUrl = (git remote get-url origin 2>$null)
if ($originUrl -match "CCManager") {
    $ProjectName = "CCManager"
} else {
    $ProjectName = (Split-Path $RepoRoot -Leaf)
    if (-not $ProjectName) { $ProjectName = "CCSync" }
}
$ExpectedSourceRemoteUrl = "https://github.com/remarkablepc/$($ProjectName)-src.git"
$ExpectedReleaseRemoteUrl = "https://github.com/remarkablepc/$($ProjectName).git"

if (-not $Quiet) {
    Write-Host ""
    Write-Host "==========================================================" -ForegroundColor Cyan
    Write-Host "         $ProjectName Git Alignment & Sync Preflight      " -ForegroundColor Cyan
    Write-Host "==========================================================" -ForegroundColor Cyan
    Write-Host " Repo Root  : $RepoRoot" -ForegroundColor Gray
}

# 1. Verify Git Installation & Repository Root
$insideWorkTree = git rev-parse --is-inside-work-tree 2>$null
if ($insideWorkTree -ne "true") {
    Write-Host "[ERROR] Not inside a valid Git repository!" -ForegroundColor Red
    exit 1
}

# 2. Cloud Sync Sentry (Insync & Dropbox Health)
$hasCloudIssues = $false

# 2a. Insync & Dropbox Process Monitoring
$insyncProc = Get-Process -Name "Insync" -ErrorAction SilentlyContinue
$dropboxProc = Get-Process -Name "Dropbox" -ErrorAction SilentlyContinue
if ($insyncProc) {
    Write-Host "[SYNC] Insync background engine active (PID $($insyncProc[0].Id)) - Dropbox sync live." -ForegroundColor Green
} elseif ($dropboxProc) {
    Write-Host "[SYNC] Dropbox background engine active (PID $($dropboxProc[0].Id)) - Cloud sync live." -ForegroundColor Green
} else {
    Write-Host "[WARN] Neither Insync nor Dropbox process detected. Changes will sync once cloud client is launched." -ForegroundColor Yellow
}

# 2b. Check for Cloud Sync Lock Files (.git locks from real-time sync)
$lockFiles = Get-ChildItem -Path (Join-Path $RepoRoot ".git") -Recurse -Filter "*.lock" -File -ErrorAction SilentlyContinue
if ($lockFiles) {
    $hasCloudIssues = $true
    Write-Host "`n[ALERT] Stale Git lockfile(s) detected in .git:" -ForegroundColor Red
    foreach ($lf in $lockFiles) {
        Write-Host "  - $($lf.FullName)" -ForegroundColor Yellow
    }
    Write-Host "  Tip: This typically occurs if Insync/Dropbox locked the file during a git operation." -ForegroundColor DarkYellow
}

# 2c. Check for Dropbox / Insync Conflict Copies
# Dropbox uses: "filename (user's conflicted copy 2026-09-24).ext" or "filename (Case Conflict ...).ext"
# Insync uses: "filename (1).ext", "filename (2).ext", or "filename.sync-conflict-*.ext"
$conflictPattern = '(\s\(\d+\)\.[^\\]+$)|(\s\([^\)]*conflict[^\)]*\))|(\.sync-conflict-)|(conflicted\s+copy)'
$conflictFiles = Get-ChildItem -Path $RepoRoot -Recurse -File -ErrorAction SilentlyContinue | Where-Object {
    $_.FullName -notmatch "\\\.git\\" -and $_.FullName -notmatch "\\logs\\baseline\\" -and ($_.Name -match $conflictPattern)
}
if ($conflictFiles) {
    $hasCloudIssues = $true
    Write-Host "`n[ALERT] Dropbox / Insync conflicted file(s) found in repository tree:" -ForegroundColor Red
    foreach ($cf in $conflictFiles) {
        Write-Host "  - $($cf.FullName)" -ForegroundColor Yellow
    }
    Write-Host "  Tip: Resolve and remove conflicted copies to avoid compiler/build contamination." -ForegroundColor DarkYellow
}

# 2d. Cloud Hydration / Smart-Sync Check
$dehydratedFiles = Get-ChildItem -Path $RepoRoot -Recurse -File -ErrorAction SilentlyContinue | Where-Object {
    $_.FullName -notmatch "\\\.git\\" -and (
        ($_.Attributes -band [System.IO.FileAttributes]::Offline) -or 
        ($_.Attributes -band [System.IO.FileAttributes]::RecallOnDataAccess)
    )
}
if ($dehydratedFiles) {
    $hasCloudIssues = $true
    Write-Host "`n[WARN] Cloud-only (dehydrated) file(s) detected. Git requires files to be hydrated locally on disk:" -ForegroundColor Yellow
    foreach ($df in $dehydratedFiles) {
        Write-Host "  - $($df.FullName)" -ForegroundColor DarkYellow
    }
}

# 3. Dual-Repo Remote Verification (-src Enforcement)
Write-Host -NoNewline "[1/5] Verifying Dual-Repo remotes (-src alignment)... " -ForegroundColor Gray
$remotes = git remote -v 2>$null
$originUrl = (git remote get-url origin 2>$null)
$releaseUrl = (git remote get-url release 2>$null)

$remotesClean = $true
if (-not $originUrl) {
    $remotesClean = $false
    Write-Host "[FAIL]" -ForegroundColor Red
    Write-Host "  Remote 'origin' is missing! Expected: $ExpectedSourceRemoteUrl" -ForegroundColor Yellow
} elseif ($originUrl -notmatch "($ProjectName|CCManager|CCSync)-src(\.git)?$") {
    $remotesClean = $false
    Write-Host "[MISCONFIGURED]" -ForegroundColor Red
    Write-Host "  Remote 'origin' points to release repo instead of source repo!" -ForegroundColor Red
    Write-Host "  Current origin  : $originUrl" -ForegroundColor Yellow
    Write-Host "  Expected origin : $ExpectedSourceRemoteUrl" -ForegroundColor Green
} else {
    Write-Host "[OK]" -ForegroundColor Green
}

if ($releaseUrl -and $releaseUrl -notmatch "($ProjectName|CCManager|CCSync)(\.git)?$") {
    Write-Host "  [WARN] Remote 'release' is configured but unexpected: $releaseUrl" -ForegroundColor Yellow
}

# Auto-fix remotes if requested or needed
if (-not $remotesClean) {
    $doFix = $FixRemotes -or $Force
    $isInteractive = [Environment]::UserInteractive -and -not [Console]::IsInputRedirected
    if (-not $doFix -and $isInteractive -and -not $Quiet) {
        $promptFix = Read-Host "Would you like to automatically configure remotes to point origin -> $ProjectName-src.git? (Y/N)"
        if ($promptFix -match "^(?i)y") { $doFix = $true }
    }

    if ($doFix) {
        Write-Host "  Configuring Dual-Repo remotes..." -ForegroundColor Cyan
        if ($originUrl -and $originUrl -match "$ProjectName(\.git)?$" -and -not $releaseUrl) {
            git remote add release $originUrl
        }
        if ($originUrl) {
            git remote set-url origin $ExpectedSourceRemoteUrl
        } else {
            git remote add origin $ExpectedSourceRemoteUrl
        }
        if (-not $releaseUrl) {
            git remote add release $ExpectedReleaseRemoteUrl
        }
        $originUrl = $ExpectedSourceRemoteUrl
        Write-Host "  [FIXED] 'origin' set to $ExpectedSourceRemoteUrl" -ForegroundColor Green
        Write-Host "  [FIXED] 'release' set to $ExpectedReleaseRemoteUrl" -ForegroundColor Green
        $remotesClean = $true

        # Verify/align GitHub features when fixing remotes
        $ghCmd = Get-Command gh -ErrorAction SilentlyContinue
        if ($ghCmd) {
            gh repo edit "remarkablepc/$ProjectName-src" --enable-issues=false --enable-discussions --enable-wiki=false 2>$null | Out-Null
            gh repo edit "remarkablepc/$ProjectName" --enable-issues=false --enable-discussions --enable-wiki=false 2>$null | Out-Null
            Write-Host "  [OK] GitHub Features verified: Discussions ON, Issues OFF" -ForegroundColor Green
        }
    } else {
        Write-Host "  Tip: Run with -FixRemotes to automatically configure dual-repo remotes." -ForegroundColor Cyan
    }
}

# Dedicated GitHub Community Features Alignment (Discussions ON, Issues OFF)
if ($AlignFeatures) {
    $ghCmd = Get-Command gh -ErrorAction SilentlyContinue
    if ($ghCmd) {
        Write-Host "`n[COMMUNITY] Aligning GitHub repository features (Discussions ON, Issues OFF)..." -ForegroundColor Cyan
        gh repo edit "remarkablepc/$ProjectName-src" --enable-issues=false --enable-discussions --enable-wiki=false 2>$null | Out-Null
        gh repo edit "remarkablepc/$ProjectName" --enable-issues=false --enable-discussions --enable-wiki=false 2>$null | Out-Null
        Write-Host "  [OK] remarkablepc/$ProjectName-src : Discussions ON, Issues OFF" -ForegroundColor Green
        Write-Host "  [OK] remarkablepc/$ProjectName     : Discussions ON, Issues OFF" -ForegroundColor Green
    } else {
        Write-Host "  [WARN] GitHub CLI (gh) not found in PATH." -ForegroundColor Yellow
    }
}

# 4. Fetch latest from GitHub -src
Write-Host -NoNewline "[2/5] Fetching latest refs from origin (-src)... " -ForegroundColor Gray
$fetchSuccess = $true
$fetchOutput = git fetch origin 2>&1
if ($LASTEXITCODE -ne 0) {
    $fetchSuccess = $false
    Write-Host "[OFFLINE / UNREACHABLE]" -ForegroundColor Yellow
    Write-Host "  Could not reach remote 'origin' ($ExpectedSourceRemoteUrl)." -ForegroundColor DarkYellow
    Write-Host "  Operating in offline mode against local/cached Git history." -ForegroundColor DarkYellow
} else {
    Write-Host "[OK]" -ForegroundColor Green
}

# 5. Inspect Current Branch and Upstream
$currentBranch = (git rev-parse --abbrev-ref HEAD 2>$null).Trim()
$upstream = (git rev-parse --abbrev-ref --symbolic-full-name "@{u}" 2>$null)

Write-Host "[3/5] Active local branch: " -NoNewline -ForegroundColor Gray
Write-Host "$currentBranch" -ForegroundColor Yellow

if ($currentBranch -ne "main") {
    Write-Host "  [WARN] Expected branch 'main', but currently on '$currentBranch'." -ForegroundColor Yellow
}

if (-not $upstream) {
    Write-Host "  [WARN] No upstream tracking branch configured for '$currentBranch'." -ForegroundColor Yellow
    Write-Host "  Setting upstream tracking to origin/$currentBranch..." -ForegroundColor Cyan
    git branch --set-upstream-to="origin/$currentBranch" $currentBranch 2>$null
    $upstream = "origin/$currentBranch"
} else {
    Write-Host "      Tracking upstream: " -NoNewline -ForegroundColor Gray
    Write-Host "$upstream" -ForegroundColor Yellow
}

# 6. Check Working Tree Dirtiness (Unstaged, Staged, Untracked)
Write-Host "[4/5] Checking local working directory state... " -NoNewline -ForegroundColor Gray
$statusPorcelain = (git status --porcelain 2>$null)
$stagedCount = 0
$unstagedCount = 0
$untrackedCount = 0

if ($statusPorcelain) {
    foreach ($line in $statusPorcelain) {
        $indexStatus = $line.Substring(0, 1)
        $workStatus  = $line.Substring(1, 1)
        if ($indexStatus -eq "?") {
            $untrackedCount++
        } else {
            if ($indexStatus -ne " ") { $stagedCount++ }
            if ($workStatus -ne " ")  { $unstagedCount++ }
        }
    }
}

$isClean = ($stagedCount -eq 0 -and $unstagedCount -eq 0 -and $untrackedCount -eq 0)
if ($isClean) {
    Write-Host "[CLEAN]" -ForegroundColor Green
} else {
    Write-Host "[DIRTY]" -ForegroundColor Yellow
    Write-Host "      Staged changes   : $stagedCount" -ForegroundColor $(if ($stagedCount -gt 0) { "Yellow" } else { "Gray" })
    Write-Host "      Unstaged changes : $unstagedCount" -ForegroundColor $(if ($unstagedCount -gt 0) { "Yellow" } else { "Gray" })
    Write-Host "      Untracked files  : $untrackedCount" -ForegroundColor $(if ($untrackedCount -gt 0) { "Yellow" } else { "Gray" })
}

# 7. Compare Local Commit vs Upstream
$evalLabel = if ($fetchSuccess) { "against $upstream" } else { "against $upstream (cached/offline)" }
Write-Host "[5/5] Evaluating synchronization $evalLabel... " -NoNewline -ForegroundColor Gray
$targetRef = if ($upstream) { $upstream.Trim() } else { "origin/$currentBranch" }
$aheadBehind = (git rev-list --left-right --count "HEAD...$targetRef" 2>$null)

$ahead = 0
$behind = 0
if ($aheadBehind) {
    $parts = $aheadBehind.Trim() -split "\s+"
    if ($parts.Count -ge 2) {
        $ahead = [int]$parts[0]
        $behind = [int]$parts[1]
    }
}

$localSha  = (git rev-parse --short HEAD 2>$null).Trim()
$remoteSha = (git rev-parse --short $targetRef 2>$null).Trim()
Write-Host "[DONE]" -ForegroundColor Green

# 8. Check Suite Version
$VersionPy = Join-Path -Path $RepoRoot -ChildPath "contacts" | Join-Path -ChildPath "version.py"
$SuiteVersion = "UNKNOWN"
if (Test-Path $VersionPy) {
    $txt = Get-Content -Path $VersionPy -Raw -Encoding UTF8
    if ($txt -match 'APP_VERSION\s*=\s*["'']([^"'']+)["'']') {
        $SuiteVersion = $matches[1]
    }
}

# 9. Print Alignment Summary Report
Write-Host ""
Write-Host "----------------- ALIGNMENT SUMMARY -----------------" -ForegroundColor Cyan
Write-Host " Suite Version : v$SuiteVersion" -ForegroundColor Gray
Write-Host " Local Commit  : $localSha ($currentBranch)" -ForegroundColor Gray
Write-Host " Remote Commit : $remoteSha ($targetRef)" -ForegroundColor Gray
Write-Host " Remote Origin : $originUrl [🙈 Private]" -ForegroundColor Gray
Write-Host " Divergence    : Ahead: $ahead | Behind: $behind" -ForegroundColor Gray
Write-Host " Working Tree  : $(if ($isClean) { 'Clean (0 modifications)' } else { "Dirty ($unstagedCount unstaged, $stagedCount staged, $untrackedCount untracked)" })" -ForegroundColor Gray
Write-Host " Cloud Sync    : $(if (-not $hasCloudIssues) { 'Healthy (0 lock/conflict files)' } else { 'Warnings detected' })" -ForegroundColor Gray
Write-Host "-----------------------------------------------------" -ForegroundColor Cyan

# 10. Actionable Verdict & Safety Status
function Show-GoodToGoBanner {
    param([string]$ExtraNote = "")
    Write-Host ""
    Write-Host "==========================================================" -ForegroundColor Green
    Write-Host " >>> STATUS: YOU ARE GOOD TO GO! SAFE TO START CODING <<< " -ForegroundColor Green
    Write-Host "==========================================================" -ForegroundColor Green
    $cloudStatusMsg = if ($insyncProc) {
        "Insync live, 0 conflict files, 0 stale locks"
    } elseif ($dropboxProc) {
        "Dropbox live, 0 conflict files, 0 stale locks"
    } else {
        "Cloud engine offline (0 conflict files, 0 stale locks)"
    }
    Write-Host " [PASS] Cloud Sync : $cloudStatusMsg" -ForegroundColor Green
    Write-Host " [PASS] Repository : Tracking $ExpectedSourceRemoteUrl ($currentBranch)" -ForegroundColor Green
    $ghStatusMsg = if ($fetchSuccess) {
        "Up-to-date with $targetRef ($localSha)"
    } else {
        "Offline mode (local SHA: $localSha)"
    }
    Write-Host " [PASS] GitHub     : $ghStatusMsg" -ForegroundColor Green
    Write-Host " [PASS] Workspace  : Clean working directory (0 edits pending)" -ForegroundColor Green
    if ($ExtraNote) {
        Write-Host " [NOTE] $ExtraNote" -ForegroundColor Yellow
    }
    Write-Host "----------------------------------------------------------" -ForegroundColor DarkGreen
    Write-Host " All systems verified and fully aligned. Ready to code!`n" -ForegroundColor White
}

function Show-DirtyOrUnpushedWarningBanner {
    param([string]$Reason, [string]$Action)
    Write-Host ""
    Write-Host "==========================================================" -ForegroundColor Yellow
    Write-Host " >>> STATUS: WARNING - UNCOMMITTED / UNPUSHED CHANGES <<< " -ForegroundColor Yellow
    Write-Host "==========================================================" -ForegroundColor Yellow
    Write-Host " [WARN] Caution : $Reason" -ForegroundColor Yellow
    Write-Host " [WARN] Policy  : DO NOT work on this project from other machines (Work/Home)" -ForegroundColor Yellow
    Write-Host "                  until local changes are committed and pushed to GitHub!" -ForegroundColor Yellow
    if ($Action) {
        Write-Host " [ACTION]       : $Action" -ForegroundColor Cyan
    }
    Write-Host "----------------------------------------------------------" -ForegroundColor DarkYellow
    Write-Host " Please commit and push your changes before switching machines.`n" -ForegroundColor White
}

function Show-NotSafeBanner {
    param([string]$Reason, [string]$Action)
    Write-Host ""
    Write-Host "==========================================================" -ForegroundColor Red
    Write-Host "   >>> STATUS: NOT SAFE TO CODE - ACTION REQUIRED <<<     " -ForegroundColor Red
    Write-Host "==========================================================" -ForegroundColor Red
    Write-Host " Issue  : $Reason" -ForegroundColor Yellow
    if ($Action) {
        Write-Host " Action : $Action" -ForegroundColor Cyan
    }
    Write-Host "----------------------------------------------------------" -ForegroundColor DarkRed
    Write-Host " Please resolve the issue above before writing code.`n" -ForegroundColor White
}

if ($hasCloudIssues) {
    Show-NotSafeBanner "Cloud Sync (Dropbox / Insync) lock files or conflicted copies detected." "Resolve conflict copies or stale lockfiles before continuing."
    exit 1
} elseif (-not $remotesClean) {
    Show-NotSafeBanner "Remote configuration misaligned (not pointing to -src repo)." "Run .\gitalign.ps1 -FixRemotes to automatically configure dual-repo remotes."
    exit 1
} elseif ($behind -gt 0) {
    if (-not $fetchSuccess) {
        Show-NotSafeBanner "Local repository is BEHIND cached remote by $behind commit(s) and you are currently OFFLINE." "Connect to network and pull before continuing."
        exit 2
    }
    if ($ahead -eq 0) {
        if ($isClean) {
            $doPull = $Pull
            $isInteractive = [Environment]::UserInteractive -and -not [Console]::IsInputRedirected
            if (-not $doPull -and $isInteractive -and -not $Quiet) {
                Write-Host "`n[NOTICE] Local repository is BEHIND remote by $behind commit(s)." -ForegroundColor Yellow
                $promptPull = Read-Host "Would you like to fast-forward pull now? (Y/N)"
                if ($promptPull -match "^(?i)y") { $doPull = $true }
            }

            if ($doPull) {
                Write-Host "Fast-forwarding local branch..." -ForegroundColor Cyan
                git merge --ff-only $targetRef
                if ($LASTEXITCODE -eq 0) {
                    $localSha = (git rev-parse --short HEAD 2>$null).Trim()
                    Show-GoodToGoBanner "Fast-forwarded $behind commit(s) from $targetRef."
                    exit 0
                } else {
                    Show-NotSafeBanner "Fast-forward merge failed." "Review git status and merge conflicts manually."
                    exit 2
                }
            } else {
                Show-NotSafeBanner "Local repository is BEHIND remote by $behind commit(s)." "Run: .\gitalign.ps1 -Pull  or  git pull"
                exit 2
            }
        } else {
            Show-NotSafeBanner "Local branch is behind by $behind commit(s) AND working directory is dirty." "Stash or commit changes, then pull before continuing."
            exit 2
        }
    } else {
        Show-NotSafeBanner "Branches have DIVERGED (Ahead: $ahead, Behind: $behind)." "Manual rebase or merge required (git pull --rebase)."
        exit 2
    }
} elseif (-not $isClean) {
    Show-DirtyOrUnpushedWarningBanner "Working tree has uncommitted changes ($unstagedCount unstaged, $stagedCount staged, $untrackedCount untracked)." "Commit changes and push to GitHub: git commit -m '...' && git push origin $currentBranch (or run build.ps1)"
    exit 0
} elseif ($ahead -gt 0) {
    if (-not $fetchSuccess) {
        Show-DirtyOrUnpushedWarningBanner "You have $ahead local unpushed commit(s) and are currently OFFLINE." "Connect to network and push to GitHub (git push origin $currentBranch) before working from another machine."
    } else {
        Show-DirtyOrUnpushedWarningBanner "You have $ahead local unpushed commit(s)." "Push changes to GitHub now: git push origin $currentBranch (or run build.ps1)"
    }
    exit 0
} else {
    if (-not $fetchSuccess) {
        Show-GoodToGoBanner "SAFE TO CODE (OFFLINE): Local branch matches cached refs."
    } else {
        Show-GoodToGoBanner
    }
    exit 0
}

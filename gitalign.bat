@echo off
setlocal enabledelayedexpansion
title CCSync - Git ^& Cloud-Sync Alignment Preflight
cd /d "%~dp0"

powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0gitalign.ps1" %*
set EXIT_CODE=%ERRORLEVEL%

echo.
echo ----------------------------------------------------------
echo Press any key to close this window...
pause >nul
exit /b %EXIT_CODE%

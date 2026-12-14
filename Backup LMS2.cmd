@echo off
setlocal
cd /d "%~dp0"
title LMS2 - Encrypted backup
node bin/backup.mjs create
if errorlevel 1 goto failed
echo Copy the encrypted backup and the recovery key to separate secure locations.
if /i not "%~1"=="--check" pause
exit /b 0
:failed
echo Backup failed. Check Docker Desktop and Node.js. Previous backups have been kept.
if /i not "%~1"=="--check" pause
exit /b 1

@echo off
setlocal
cd /d "%~dp0"
title LMS2 - Local Institute
echo Starting your local institute...
docker info >nul 2>&1
if errorlevel 1 (
    echo Open Docker Desktop and wait for it to finish starting. Then double-click Start LMS2 again.
    goto failed
)
docker compose -p lms2 -f docker-compose.yml -f docker-compose.windows.yml up -d --no-build --wait --wait-timeout 120 nginx queue scheduler mailpit
if errorlevel 1 goto failed
curl.exe -fsS --max-time 30 http://localhost:8082/health -o NUL
if errorlevel 1 goto failed
echo LMS2 is running at http://localhost:8082
echo Staff portal: http://localhost:8082/admin
echo Local test mail: http://localhost:8026
if /i not "%~1"=="--check" start "" "http://localhost:8082"
exit /b 0
:failed
echo LMS2 could not start. Keep the messages above for troubleshooting.
if /i not "%~1"=="--check" pause
exit /b 1

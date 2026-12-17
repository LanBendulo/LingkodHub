@echo off
rem Starts LingkodHub for development, each part in its own window:
rem   - the Laravel API            (php artisan serve)
rem   - the booking scheduler      (php artisan schedule:work: expiry, reminders, no-shows, auto-confirm)
rem   - the React website          (lingkodhub-frontend, npm run dev)
rem Then opens the website in your browser. Close the three windows (or press Ctrl+C in them) to stop.
rem
rem Usage: double-click, or run   start-dev.bat              (API on port 8000, website on 5173)
rem        if those ports are taken: start-dev.bat 8001 5174
setlocal
cd /d "%~dp0"

set "API_PORT=%~1"
if "%API_PORT%"=="" set "API_PORT=8000"
set "WEB_PORT=%~2"
if "%WEB_PORT%"=="" set "WEB_PORT=5173"

start "LingkodHub API (port %API_PORT%)" cmd /k php artisan serve --port=%API_PORT%
start "LingkodHub scheduler" cmd /k php artisan schedule:work
start "LingkodHub website (port %WEB_PORT%)" cmd /k "cd lingkodhub-frontend && set VITE_API_PROXY_TARGET=http://127.0.0.1:%API_PORT%&& npm run dev -- --port %WEB_PORT% --strictPort"

echo Starting LingkodHub: API on port %API_PORT%, website on port %WEB_PORT%...
rem Wait about 6 seconds for the servers (ping works even when there is no console to read keys from).
ping -n 7 127.0.0.1 >nul
start "" http://localhost:%WEB_PORT%
endlocal

@echo off
setlocal
cd /d "%~dp0"

call "%~dp0sail.cmd" up -d --build --wait
if errorlevel 1 exit /b 1

call "%~dp0sail.cmd" artisan db:show --database=pgsql
if errorlevel 1 exit /b 1

call "%~dp0sail.cmd" artisan migrate --force
if errorlevel 1 exit /b 1

set "APP_PORT=8000"
if exist .env for /f "tokens=2 delims==" %%P in ('findstr /B /C:"APP_PORT=" .env') do set "APP_PORT=%%P"
echo Petdiatria disponible en http://localhost:%APP_PORT%

@echo off
setlocal
wsl.exe -d Ubuntu --cd "%~dp0." --exec bash ./vendor/bin/sail %*

@echo off
rem Devixa License Server - local test on Windows. Double-click.
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0start.ps1" %*
if errorlevel 1 pause

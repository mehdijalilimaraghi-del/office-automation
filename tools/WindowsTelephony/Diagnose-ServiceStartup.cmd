@echo off
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0Diagnose-ServiceStartup.ps1" -CollectOnly
pause

@echo off
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0Check-CallerIdParser.ps1" -DataOnly
pause

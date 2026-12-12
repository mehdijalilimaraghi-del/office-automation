@echo off
set "PSSHELL=%SystemRoot%\System32\WindowsPowerShell\v1.0\powershell.exe"
if exist "%SystemRoot%\Sysnative\WindowsPowerShell\v1.0\powershell.exe" set "PSSHELL=%SystemRoot%\Sysnative\WindowsPowerShell\v1.0\powershell.exe"
"%PSSHELL%" -NoProfile -ExecutionPolicy Bypass -File "%~dp0Repair-StaleServiceSession.ps1"
pause

#requires -Version 5.1
param([Parameter(Mandatory=$true)][DateTime]$StartedAfterUtc)
$ErrorActionPreference='Stop'
$root=Join-Path $env:LOCALAPPDATA 'OfficeAutomation/Telephony/InstallDiagnostics'
$latest=Get-ChildItem -LiteralPath $root -Filter 'setup-*.log' | Where-Object LastWriteTimeUtc -ge $StartedAfterUtc | Sort-Object LastWriteTimeUtc -Descending | Select-Object -First 1
if(-not $latest){throw 'No log from this installation run. Keep the error shown by the installer; no older report was copied.'}
$target=Join-Path $PSScriptRoot ('setup-report-'+[DateTime]::UtcNow.ToString('yyyyMMdd-HHmmss')+'-'+[guid]::NewGuid().ToString('N').Substring(0,8)+'.log')
[IO.File]::Copy($latest.FullName,$target,$false)
Write-Output ('Report saved: '+$target)
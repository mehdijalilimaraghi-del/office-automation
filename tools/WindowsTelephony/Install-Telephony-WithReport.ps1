#requires -Version 5.1
$ErrorActionPreference='Stop'
$setup=Join-Path $PSScriptRoot 'OfficeAutomation-Telephony-Setup-RC7.3.exe'
if(-not(Test-Path -LiteralPath $setup)){throw 'Installer is missing from this folder'}
$started=[DateTime]::UtcNow
# The installer is intentionally visible for destination selection and administrator approval.
$process=Start-Process -FilePath $setup -Wait -PassThru
& (Join-Path $PSScriptRoot 'Collect-InstallerLog.ps1') -StartedAfterUtc $started
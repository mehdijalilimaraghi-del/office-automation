#requires -Version 5.1
$ErrorActionPreference='Stop'
$setup=Join-Path $PSScriptRoot 'OfficeAutomation-Telephony-Setup-RC8.3.exe'
if(-not(Test-Path -LiteralPath $setup)){throw 'Installer is missing from this folder'}
$recoveryPrepared=$false
$registration=Get-ItemProperty 'HKLM:\SOFTWARE\OfficeAutomation\Telephony' -ErrorAction SilentlyContinue
if($registration){
 $version=[Diagnostics.FileVersionInfo]::GetVersionInfo((Join-Path $registration.InstallRoot 'OfficeAutomation.Telephony.exe')).ProductVersion
 $failurePath=Join-Path $registration.StateRoot 'service-last-error.json'
 if($version -eq '4.0.0-rc.8.1' -and (Test-Path -LiteralPath $failurePath)){
  $failure=[IO.File]::ReadAllText($failurePath)|ConvertFrom-Json
  $statusPath=Join-Path $registration.StateRoot 'service-status.json'
  $currentStatus=if(Test-Path -LiteralPath $statusPath){[IO.File]::ReadAllText($statusPath)|ConvertFrom-Json}else{$null}
  if($failure.message -like '*Configured greeting exceeds the bounded duration*' -and $currentStatus.error_code -eq 'service_runtime_failed' -and $currentStatus.instance_id -eq $failure.instance_id){
   & (Join-Path $env:WINDIR 'System32/WindowsPowerShell/v1.0/powershell.exe') -NoProfile -ExecutionPolicy Bypass -File (Join-Path $PSScriptRoot 'Stop-TelephonyForUpdate.ps1')
   if($LASTEXITCODE -ne 0){throw 'Safe update preparation failed; installer was not started.'}
   $recoveryPrepared=$true
  }
 }
}
$started=[DateTime]::UtcNow
# The installer is intentionally visible for destination selection and administrator approval.
$process=Start-Process -FilePath $setup -Wait -PassThru
& (Join-Path $PSScriptRoot 'Collect-InstallerLog.ps1') -StartedAfterUtc $started
if($recoveryPrepared -and $process.ExitCode -eq 0){
 $version=[Diagnostics.FileVersionInfo]::GetVersionInfo((Join-Path $registration.InstallRoot 'OfficeAutomation.Telephony.exe')).ProductVersion
 if($version -eq '4.0.0-rc.8.3' -and (Get-Service OfficeAutomationTelephony).Status -eq 'Stopped'){Start-Service OfficeAutomationTelephony -ErrorAction Stop}
}

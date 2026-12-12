#requires -Version 5.1
param([switch]$Elevated)
$ErrorActionPreference='Stop'
try{
 $identity=[Security.Principal.WindowsIdentity]::GetCurrent()
 if(-not ([Security.Principal.WindowsPrincipal]::new($identity)).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)){
  if($Elevated){throw 'Administrator permission was not granted.'}
  $shell=Join-Path $env:WINDIR 'System32/WindowsPowerShell/v1.0/powershell.exe'
  $p=Start-Process -FilePath $shell -ArgumentList ('-NoProfile -ExecutionPolicy Bypass -File "'+$PSCommandPath+'" -Elevated') -Verb RunAs -WindowStyle Hidden -Wait -PassThru
  if($p.ExitCode -ne 0){throw 'Repair failed. See stale-session-repair report in this folder.'};exit 0
 }
 $registration=Get-ItemProperty 'HKLM:\SOFTWARE\OfficeAutomation\Telephony' -ErrorAction Stop
 if($registration.OwnerSid -ne $identity.User.Value){throw 'Use the original installation owner account.'}
 $root=[IO.Path]::GetFullPath([string]$registration.StateRoot)
 $expected=Join-Path ([Environment]::GetFolderPath('CommonApplicationData')) 'OfficeAutomation/Telephony/Service'
 if($root.TrimEnd('\') -ne [IO.Path]::GetFullPath($expected).TrimEnd('\')){throw 'Unexpected service data root.'}
 $private=[IO.File]::ReadAllText((Join-Path $root 'service.json'))|ConvertFrom-Json
 if($private.owner_sid -ne $identity.User.Value){throw 'Private state owner mismatch.'}
 $module=Join-Path $PSScriptRoot 'TelephonyStaleSession.psm1'
 if((Get-FileHash -LiteralPath $module).Hash -ne '222033C3FDBD8E1806AB67B53106D35497E6BB29BD5ABDCDEACA47E1747B9CD8'){throw 'Repair module hash mismatch.'}
 Import-Module $module -Force -DisableNameChecking
 $resume=((Get-Service OfficeAutomationTelephony -ErrorAction Stop).Status -ne 'Stopped')
 $result=Repair-TelephonyStaleSession -LabRoot (Join-Path $root 'PbxLab') -StopReceiver {
  $service=Get-Service OfficeAutomationTelephony -ErrorAction Stop
  if($service.Status -ne 'Stopped'){
   $status=[IO.File]::ReadAllText((Join-Path $root 'service-status.json'))|ConvertFrom-Json
   $age=([DateTimeOffset]::UtcNow-[DateTimeOffset]::Parse($status.observed_at)).TotalSeconds
   if($status.runtime_state -ne 'error' -or $status.error_code -ne 'service_startup_waiting' -or $age -lt 0 -or $age -gt 15){throw 'Fresh startup-waiting error required. No service stopped.'}
   Stop-Service OfficeAutomationTelephony -ErrorAction Stop
   $service.WaitForStatus('Stopped',[timespan]::FromSeconds(60))
  }
  if((Get-Service OfficeAutomationTelephony).Status -ne 'Stopped'){throw 'Service did not stop.'}
 }
 if($resume){Start-Service OfficeAutomationTelephony -ErrorAction Stop}
 $message='SUCCESS: stale session archived; prior service running state restored. Run Install-Telephony-WithReport.cmd now. Settings/passwords unchanged.'
 [IO.File]::WriteAllText((Join-Path $PSScriptRoot 'stale-session-repair-result.txt'),$message+[Environment]::NewLine+'Backup: '+$result.backup)
 Write-Host $message
}catch{
 $message='ERROR: '+$_.Exception.Message
 try{[IO.File]::WriteAllText((Join-Path $PSScriptRoot 'stale-session-repair-result.txt'),$message)}catch{}
 Write-Host $message;exit 1
}

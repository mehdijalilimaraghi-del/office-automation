#requires -Version 5.1
param([switch]$Elevated)
$ErrorActionPreference='Stop'
try{
 $identity=[Security.Principal.WindowsIdentity]::GetCurrent()
 if(-not ([Security.Principal.WindowsPrincipal]::new($identity)).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)){
  if($Elevated){throw 'Administrator permission was not granted.'}
  $p=Start-Process -FilePath (Join-Path $env:WINDIR 'System32/WindowsPowerShell/v1.0/powershell.exe') -ArgumentList ('-NoProfile -ExecutionPolicy Bypass -File "'+$PSCommandPath+'" -Elevated') -Verb RunAs -WindowStyle Hidden -Wait -PassThru
  if($p.ExitCode -ne 0){throw 'Recovery failed. See sync-state-recovery-result.txt.'};exit 0
 }
 $r=Get-ItemProperty 'HKLM:\SOFTWARE\OfficeAutomation\Telephony' -ErrorAction Stop
 if($r.OwnerSid -ne $identity.User.Value){throw 'Use the original installation owner account.'}
 $root=[IO.Path]::GetFullPath([string]$r.StateRoot)
 $expected=Join-Path ([Environment]::GetFolderPath('CommonApplicationData')) 'OfficeAutomation/Telephony/Service'
 if($root.TrimEnd('\') -ne [IO.Path]::GetFullPath($expected).TrimEnd('\')){throw 'Unexpected service state root.'}
 $serviceData=[IO.File]::ReadAllText((Join-Path $root 'service.json'))|ConvertFrom-Json
 if($serviceData.owner_sid -ne $identity.User.Value){throw 'Private state owner mismatch.'}
 $module=Join-Path $PSScriptRoot 'TelephonySyncRecovery.psm1'
 if((Get-FileHash -LiteralPath $module).Hash -ne '9304997CCAAF6A9D24B04FD61083C263891F44F8BB3821D63B31DA38BC0C55E1'){throw 'Recovery module hash mismatch.'}
 $runtime=[IO.Path]::GetFullPath([string]$r.InstallRoot)
 Import-Module (Join-Path $runtime 'TelephonyConnection.psm1') -Force -DisableNameChecking
 $binding=Get-TelephonyConnectionBinding -DataRoot (Join-Path $root 'Connection')
 Import-Module $module -Force -DisableNameChecking
 $result=Repair-TelephonyZeroSyncState -StateRoot $root -ExpectedBinding $binding -AssertIdle {
  if((Get-Service OfficeAutomationTelephony -ErrorAction Stop).Status -ne 'Stopped'){throw 'Service must remain stopped. No recovery performed.'}
  if(Get-Process -Name FreeSwitchConsole -ErrorAction SilentlyContinue){throw 'PBX engine exists. No recovery performed.'}
 }
 $message=if($result.repaired){'SUCCESS: zeroed sync-state archived and restored from the verified applied profile. Run Install-Telephony-WithReport.cmd.'}else{'SUCCESS: sync-state is already valid. No file changed.'}
 [IO.File]::WriteAllText((Join-Path $PSScriptRoot 'sync-state-recovery-result.txt'),$message+[Environment]::NewLine+'Backup: '+$result.backup)
 Write-Host $message
}catch{
 $message='ERROR: '+$_.Exception.Message
 try{[IO.File]::WriteAllText((Join-Path $PSScriptRoot 'sync-state-recovery-result.txt'),$message)}catch{}
 Write-Host $message;exit 1
}

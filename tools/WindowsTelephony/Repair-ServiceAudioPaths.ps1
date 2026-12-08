#requires -Version 5.1
param([switch]$Elevated)
$ErrorActionPreference='Stop'
$identity=[Security.Principal.WindowsIdentity]::GetCurrent()
if(-not ([Security.Principal.WindowsPrincipal]::new($identity)).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)){
 if($Elevated){throw 'Administrator permission was not granted.'}
 $p=Start-Process -FilePath (Join-Path $env:WINDIR 'System32/WindowsPowerShell/v1.0/powershell.exe') -ArgumentList ('-NoProfile -ExecutionPolicy Bypass -File "'+$PSCommandPath+'" -Elevated') -Verb RunAs -WindowStyle Hidden -Wait -PassThru
 exit $p.ExitCode
}
$r=[ordered]@{observed_at=[DateTimeOffset]::UtcNow.ToString('o');repaired=$false;error=$null;status=$null;failure=$null}
try{
 $registration=Get-ItemProperty 'HKLM:\SOFTWARE\OfficeAutomation\Telephony' -ErrorAction Stop
 if($registration.OwnerSid -ne $identity.User.Value){throw 'Use the original Windows owner account.'}
 $state=[IO.Path]::GetFullPath([string]$registration.StateRoot)
 $expected=Join-Path ([Environment]::GetFolderPath('CommonApplicationData')) 'OfficeAutomation/Telephony/Service'
 if($state.TrimEnd('\') -ne [IO.Path]::GetFullPath($expected).TrimEnd('\')){throw 'Unexpected service data root.'}
 $version=[Diagnostics.FileVersionInfo]::GetVersionInfo((Join-Path $registration.InstallRoot 'OfficeAutomation.Telephony.exe')).ProductVersion
 if($version -ne '4.0.0-rc.8.2'){throw 'This targeted repair requires RC8.2.'}
 $module=Join-Path $PSScriptRoot 'ServiceData-PathRepair.psm1'
 if((Get-FileHash -LiteralPath $module).Hash -ne '8A60452CF5324990957E159BB89061FA44B54C13F5AA6B9A93E090DB071FB4FD'){throw 'Repair module hash mismatch.'}
 Import-Module $module -Force -DisableNameChecking
 $null=Assert-TelephonyServicePath $state
 $configPath=Join-Path $state 'service.json';if(-not(Test-Path -LiteralPath $configPath)){throw 'Existing service state is required. No migration from scratch is allowed.'}
 $cfg=[IO.File]::ReadAllText($configPath)|ConvertFrom-Json
 if($cfg.owner_sid -ne $identity.User.Value){throw 'Private state owner mismatch.'}
 $profilePath=Join-Path $state 'PbxLab/lab-state.json'
 $profile=[IO.File]::ReadAllText($profilePath)|ConvertFrom-Json
 $originalPasswords=@($profile.accounts.password)
 $last=[IO.File]::ReadAllText((Join-Path $state 'service-last-error.json'))|ConvertFrom-Json
 if($last.error_id -ne 'UnauthorizedAccessException' -or $last.script -ne 'TelephonyServiceRuntime.psm1' -or $last.message -notlike '*.wav*') {throw 'Expected captured WAV access failure was not found.'}
 $source=Join-Path $env:LOCALAPPDATA 'OfficeAutomation/Telephony'
 # Repair only already-migrated configuration pointers; source/private history and ACLs are unchanged.
 Initialize-TelephonyServiceData -StateRoot $state -OwnerSid $cfg.owner_sid -ServiceSid $cfg.service_sid -SourceLab (Join-Path $source 'PbxLab') -SourceConnection (Join-Path $source 'Connection')
 $after=[IO.File]::ReadAllText($profilePath)|ConvertFrom-Json
 if($profile.profile_id -ne $after.profile_id -or ($originalPasswords -join '|') -ne (@($after.accounts.password) -join '|')){throw 'Unexpected credential/profile change. Review protected path-repair backup.'}
 foreach($path in @($after.ivr.prompt_path,$after.call_flow.audio.closed)|Where-Object {$_}){
  $full=[IO.Path]::GetFullPath($path)
  if(-not $full.StartsWith(($state.TrimEnd('\')+'\'),[StringComparison]::OrdinalIgnoreCase)){throw 'Audio still references storage outside the service root; no permissions were broadened.'}
  if(-not(Test-Path -LiteralPath $full -PathType Leaf)){throw 'Migrated audio file is missing; originals and protected backups were retained.'}
 }
 $r.repaired=$true;$started=[DateTime]::UtcNow
 if((Get-Service OfficeAutomationTelephony).Status -eq 'Stopped'){Start-Service OfficeAutomationTelephony}
 $watch=[Diagnostics.Stopwatch]::StartNew()
 while($watch.ElapsedMilliseconds -lt 90000){
  $statusPath=Join-Path $state 'service-status.json'
  if(Test-Path -LiteralPath $statusPath){$current=[IO.File]::ReadAllText($statusPath)|ConvertFrom-Json;if($current.runtime_state -eq 'ready' -and [DateTimeOffset]::Parse($current.observed_at).UtcDateTime -ge $started){break}}
  Start-Sleep -Milliseconds 500
 }
}catch{$r.error=$_.Exception.Message}
if($state){try{$r.status=[IO.File]::ReadAllText((Join-Path $state 'service-status.json'))|ConvertFrom-Json;$r.failure=[IO.File]::ReadAllText((Join-Path $state 'service-last-error.json'))|ConvertFrom-Json}catch{}}
$report=Join-Path $PSScriptRoot 'service-audio-path-repair.json'
[IO.File]::WriteAllText($report,($r|ConvertTo-Json -Depth 7),[Text.UTF8Encoding]::new($false))
Write-Host ('Report saved: '+$report)

#requires -Version 5.1
param([switch]$Elevated)
$ErrorActionPreference='Stop'
$status=$null;$current=$null;$pbx=$null;$again=$null;$stage='preflight';$trace=@{last=$null}
try{
 $identity=[Security.Principal.WindowsIdentity]::GetCurrent()
 if(-not ([Security.Principal.WindowsPrincipal]::new($identity)).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)){
  if($Elevated){throw 'Administrator permission was not granted.'}
  $p=Start-Process -FilePath (Join-Path $env:WINDIR 'System32/WindowsPowerShell/v1.0/powershell.exe') -ArgumentList ('-NoProfile -ExecutionPolicy Bypass -File "'+$PSCommandPath+'" -Elevated') -Verb RunAs -WindowStyle Hidden -Wait -PassThru
  $reportPath=Join-Path $PSScriptRoot 'clean-pause-recovery-result.txt'
  if(Test-Path -LiteralPath $reportPath){Write-Host ([IO.File]::ReadAllText($reportPath))}
  exit $p.ExitCode
 }
 $registration=Get-ItemProperty 'HKLM:\SOFTWARE\OfficeAutomation\Telephony' -ErrorAction Stop
 if($registration.OwnerSid -ne $identity.User.Value){throw 'Use the original installation owner account.'}
 $root=[IO.Path]::GetFullPath([string]$registration.StateRoot)
 $expected=Join-Path ([Environment]::GetFolderPath('CommonApplicationData')) 'OfficeAutomation/Telephony/Service'
 if($root.TrimEnd('\') -ne [IO.Path]::GetFullPath($expected).TrimEnd('\')){throw 'Unexpected service state root.'}
 $runtime=[IO.Path]::GetFullPath([string]$registration.InstallRoot)
 Import-Module (Join-Path $runtime 'TelephonyServiceData.psm1') -Force -DisableNameChecking
 $null=Assert-TelephonyServicePath $root
 $private=[IO.File]::ReadAllText((Join-Path $root 'service.json'))|ConvertFrom-Json
 if($private.owner_sid -ne $identity.User.Value){throw 'Private owner mismatch.'}
 $module=Join-Path $PSScriptRoot 'TelephonyCleanPauseRecovery.psm1'
 if((Get-FileHash -LiteralPath $module).Hash -ne 'B4612637540CCE8EB0D8CC75069AAF8A0FD9AB2D72AA2B8E438096DF87BB5B06'){throw 'Recovery module hash mismatch.'}
 Import-Module $module -Force -DisableNameChecking
 Import-Module (Join-Path $runtime 'TelephonyConfiguration.psm1') -Force -DisableNameChecking
 $lab=Join-Path $root 'PbxLab';$service=Get-Service OfficeAutomationTelephony -ErrorAction Stop
 $pbx=Get-TelephonyPbxStatus -LabRoot $lab
 if($service.Status -eq 'Stopped' -and -not $pbx.running){$message='SUCCESS: service and engine already stopped. Run Install-Telephony-WithReport.cmd.'}
 else{
  if($service.Status -ne 'Running' -or -not $pbx.running){throw 'Expected running service and owned engine required.'}
  $engine=Get-Process -Id $pbx.process_id -ErrorAction Stop
  Import-Module (Join-Path $runtime 'TelephonyMaintenance.psm1') -Force -DisableNameChecking
  $stage='request_safe_pause'
  $normalPause=Request-TelephonyRecoveryPause -ReadSnapshot {
   $snapshot=Get-TelephonyPbxStatus -LabRoot $lab
   if(-not $snapshot.running -or $snapshot.process_id -ne $pbx.process_id){throw 'Engine changed during maintenance.'}
   $trace.last=[pscustomobject]@{active_calls=$snapshot.active_calls;status=([IO.File]::ReadAllText((Join-Path $root 'service-status.json'))|ConvertFrom-Json)}
   $trace.last
  } -RequestPause {Request-TelephonyServiceMaintenance $root}
  if($normalPause){
   $stage='normal_pause_acknowledgement'
   $request=[IO.File]::ReadAllText((Join-Path $root 'maintenance-request.json'))|ConvertFrom-Json
   $ack=[IO.File]::ReadAllText((Join-Path $root 'maintenance-ack.json'))|ConvertFrom-Json
   $status=[IO.File]::ReadAllText((Join-Path $root 'service-status.json'))|ConvertFrom-Json
   $remaining=([DateTimeOffset]::Parse($request.expires_at)-[DateTimeOffset]::UtcNow).TotalSeconds
   if($request.id -notmatch '\A[a-f0-9]{32}\z' -or $ack.id -ne $request.id -or $ack.state -ne 'ready' -or $request.instance_id -ne $status.instance_id -or $remaining -le 0 -or $remaining -gt 30){throw 'Current maintenance acknowledgement required.'}
   $again=Get-TelephonyPbxStatus -LabRoot $lab
   if($again.process_id -ne $pbx.process_id -or $again.active_calls -ne 0){throw 'Engine/call changed after maintenance acknowledgement.'}
  }else{
  $report=Get-ChildItem -LiteralPath (Join-Path $lab 'calls') -Filter 'modem-bridge-result-*.json' -File | Sort-Object LastWriteTimeUtc -Descending | Select-Object -First 1
  if(-not $report){throw 'Cleanup evidence missing.'}
  $hash=(Get-FileHash -LiteralPath $report.FullName).Hash
  $call=[IO.File]::ReadAllText($report.FullName)|ConvertFrom-Json
  if(-not $call.service_mode){throw 'Service cleanup report required.'}
  $status=[IO.File]::ReadAllText((Join-Path $root 'service-status.json'))|ConvertFrom-Json
  $stage='initial_evidence_check'
  Assert-TelephonyCleanPauseRecovery $status $call.result $pbx.active_calls ([DateTimeOffset]$engine.StartTime.ToUniversalTime()) ([DateTimeOffset]$report.LastWriteTimeUtc)
  $again=Get-TelephonyPbxStatus -LabRoot $lab
  $current=[IO.File]::ReadAllText((Join-Path $root 'service-status.json'))|ConvertFrom-Json
  if($again.process_id -ne $pbx.process_id -or $current.instance_id -ne $status.instance_id -or (Get-FileHash -LiteralPath $report.FullName).Hash -ne $hash){throw 'Runtime changed during inspection.'}
  $stage='final_evidence_check'
  Assert-TelephonyCleanPauseRecovery $current $call.result $again.active_calls ([DateTimeOffset]$engine.StartTime.ToUniversalTime()) ([DateTimeOffset]$report.LastWriteTimeUtc)
  }
  $stage='normal_service_stop'
  Stop-Service OfficeAutomationTelephony -ErrorAction Stop
  $service.WaitForStatus('Stopped',[timespan]::FromSeconds(60))
  if(-not $engine.WaitForExit(30000)){throw 'Engine graceful shutdown pending. No forced stop performed.'}
  if(Get-Process -Name FreeSwitchConsole -ErrorAction SilentlyContinue){throw 'Engine still exists. Do not install yet.'}
  $message='SUCCESS: confirmed clean paused service stopped normally. Run Install-Telephony-WithReport.cmd. Settings/passwords unchanged.'
 }
 [IO.File]::WriteAllText((Join-Path $PSScriptRoot 'clean-pause-recovery-result.txt'),$message)
 Write-Host $message
}catch{
 $message='ERROR: '+$_.Exception.Message
 try{
  $snapshots=@()
  foreach($entry in @($status,$current,$trace.last.status)){
   if(-not $entry){continue}
   $age=$null;try{$age=[Math]::Round(([DateTimeOffset]::UtcNow-[DateTimeOffset]::Parse($entry.observed_at)).TotalSeconds,3)}catch{}
   $snapshots+=@{runtime_state=[string]$entry.runtime_state;error_code=[string]$entry.error_code;observed_at=[string]$entry.observed_at;age_seconds=$age;instance_id_valid=([string]$entry.instance_id -match '\A[a-f0-9]{32}\z')}
  }
  $diagnostic=@{schema_version=1;observed_at=[DateTimeOffset]::UtcNow.ToString('o');stage=$stage;last_observed_call_count=$trace.last.active_calls;status_snapshots=$snapshots;pbx=($pbx|Select-Object configured,running,active_calls,process_id);pbx_recheck=($again|Select-Object running,active_calls,process_id)}
  [IO.File]::WriteAllText((Join-Path $PSScriptRoot 'clean-pause-recovery-diagnostic.json'),($diagnostic|ConvertTo-Json -Depth 6),[Text.UTF8Encoding]::new($false))
  if($snapshots.Count){$last=$snapshots[-1];$message+=' State='+$last.runtime_state+'; code='+$last.error_code+'; age_seconds='+$last.age_seconds+'; instance_valid='+$last.instance_id_valid}
 }catch{}
 try{[IO.File]::WriteAllText((Join-Path $PSScriptRoot 'clean-pause-recovery-result.txt'),$message)}catch{}
 Write-Host $message;exit 1
}

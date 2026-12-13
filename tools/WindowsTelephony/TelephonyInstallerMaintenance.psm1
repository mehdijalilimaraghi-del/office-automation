#requires -Version 5.1
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'TelephonyConfiguration.psm1') -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyMaintenance.psm1') -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyCleanPauseRecovery.psm1') -DisableNameChecking
function Read-TelephonyInstallerSnapshot([string]$Root){
 $statusPath=Join-Path $Root 'service-status.json'
 if((Get-Item -LiteralPath $statusPath).Length -gt 64KB -or ([IO.File]::GetAttributes($statusPath) -band [IO.FileAttributes]::ReparsePoint) -ne 0){throw 'Invalid maintenance status storage.'}
 $pbx=Get-TelephonyPbxStatus -LabRoot (Join-Path $Root 'PbxLab')
 if(-not $pbx.running){throw 'Owned PBX engine required for maintenance.'}
 return [pscustomobject]@{pbx=$pbx;active_calls=$pbx.active_calls;status=([IO.File]::ReadAllText($statusPath)|ConvertFrom-Json)}
}
function Invoke-TelephonyInstallerMaintenanceCore([string]$Root){
 $first=Read-TelephonyInstallerSnapshot $Root
 $engine=Get-Process -Id $first.pbx.process_id -ErrorAction Stop
 $read={
  $current=Read-TelephonyInstallerSnapshot $Root
  if($current.pbx.process_id -ne $first.pbx.process_id){throw 'Engine changed during installer maintenance.'}
  return $current
 }
 $normal=Request-TelephonyRecoveryPause -ReadSnapshot $read -RequestPause {
  Request-TelephonyServiceMaintenance $Root -ObservePending {
   $snapshot=& $read;$age=([DateTimeOffset]::UtcNow-[DateTimeOffset]::Parse($snapshot.status.observed_at)).TotalSeconds
   if($snapshot.active_calls -ne 0 -or $snapshot.status.instance_id -ne $first.status.instance_id -or $age -lt 0 -or $age -gt 6){throw 'Call, instance or freshness changed during installer pause.'}
   if($snapshot.status.runtime_state -eq 'error'){throw 'Receiver reported an error while waiting for maintenance.'}
  }
 }
 if($normal){
  $current=& $read
  $request=Read-TelephonyMaintenanceRequest $Root
  $ack=[IO.File]::ReadAllText((Join-Path $Root 'maintenance-ack.json'))|ConvertFrom-Json
  if(-not $request -or $request.instance_id -ne $current.status.instance_id -or $current.status.instance_id -ne $first.status.instance_id -or $ack.id -ne $request.id -or $ack.state -ne 'ready' -or $current.active_calls -ne 0){throw 'Current zero-call maintenance acknowledgement required.'}
  return
 }
 # Compatibility with an old worker that completed an idle serial pause but
 # classified the same paused session as blocked. Zero PBX calls alone is never enough.
 $report=Get-ChildItem -LiteralPath (Join-Path $Root 'PbxLab/calls') -Filter 'modem-bridge-result-*.json' -File | Sort-Object LastWriteTimeUtc -Descending | Select-Object -First 1
 if(-not $report -or $report.Length -gt 1MB -or ($report.Attributes -band [IO.FileAttributes]::ReparsePoint) -ne 0){throw 'Verified service cleanup evidence required.'}
 $hash=(Get-FileHash -LiteralPath $report.FullName).Hash
 $call=[IO.File]::ReadAllText($report.FullName)|ConvertFrom-Json
 if($call.service_mode -isnot [bool] -or -not $call.service_mode -or $call.result.CleanupConfirmed -isnot [bool] -or $call.result.PausedForConfiguration -isnot [bool] -or $call.result.Answered -isnot [bool] -or $null -eq $call.result.StreamMilliseconds){throw 'Typed service cleanup evidence required.'}
 $current=& $read
 if($current.status.instance_id -ne $first.status.instance_id){throw 'Service instance changed during installer maintenance.'}
 Assert-TelephonyCleanPauseRecovery $current.status $call.result $current.active_calls ([DateTimeOffset]$engine.StartTime.ToUniversalTime()) ([DateTimeOffset]$report.LastWriteTimeUtc)
 $again=& $read
 if($again.status.instance_id -ne $current.status.instance_id -or (Get-FileHash -LiteralPath $report.FullName).Hash -ne $hash -or $engine.HasExited){throw 'Runtime or cleanup evidence changed before installer maintenance.'}
 Assert-TelephonyCleanPauseRecovery $again.status $call.result $again.active_calls ([DateTimeOffset]$engine.StartTime.ToUniversalTime()) ([DateTimeOffset]$report.LastWriteTimeUtc)
}
function Request-TelephonyInstallerMaintenance([string]$Root){
 try{Invoke-TelephonyInstallerMaintenanceCore $Root}catch{
  try{
   $snapshot=Read-TelephonyInstallerSnapshot $Root
   [Console]::WriteLine(('Maintenance evidence: state={0}; code={1}; active_calls={2}; status_age_seconds={3}' -f $snapshot.status.runtime_state,$snapshot.status.error_code,$snapshot.active_calls,[Math]::Round(([DateTimeOffset]::UtcNow-[DateTimeOffset]::Parse($snapshot.status.observed_at)).TotalSeconds,2)))
  }catch{}
  throw
 }
}
Export-ModuleMember -Function Request-TelephonyInstallerMaintenance

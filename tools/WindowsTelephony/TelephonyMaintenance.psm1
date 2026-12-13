#requires -Version 5.1
$ErrorActionPreference='Stop'
function Write-TelephonyMaintenanceJson([string]$Path,$Value){
 & (Get-Module TelephonyHistory) {param($path,$value) Write-TelephonyHistoryJson $path $value} $Path $Value
}
function Read-TelephonyMaintenanceRequest([string]$Root){
 $path=Join-Path $Root 'maintenance-request.json'
 try{
  if(-not (Test-Path -LiteralPath $path) -or ([IO.File]::GetAttributes($path) -band [IO.FileAttributes]::ReparsePoint) -ne 0){return $null}
  $request=[IO.File]::ReadAllText($path)|ConvertFrom-Json
  $remaining=([DateTimeOffset]::Parse($request.expires_at)-[DateTimeOffset]::UtcNow).TotalSeconds
  if($request.id -notmatch '\A[a-f0-9]{32}\z' -or $request.instance_id -notmatch '\A[a-f0-9]{32}\z' -or $remaining -le 0 -or $remaining -gt 45){return $null}
  return $request
 }catch{return $null}
}
function Request-TelephonyServiceMaintenance([string]$Root,[scriptblock]$ObservePending){
 Import-Module (Join-Path $PSScriptRoot 'TelephonyHistory.psm1') -DisableNameChecking
 $status=[IO.File]::ReadAllText((Join-Path $Root 'service-status.json'))|ConvertFrom-Json
 if($status.instance_id -notmatch '\A[a-f0-9]{32}\z'){throw 'Service instance is not ready for a safe pause.'}
 $request=[ordered]@{id=[guid]::NewGuid().ToString('N');instance_id=$status.instance_id;expires_at=[DateTimeOffset]::UtcNow.AddSeconds(30).ToString('o')}
 $path=Join-Path $Root 'maintenance-request.json';$ack=Join-Path $Root 'maintenance-ack.json'
 Write-TelephonyMaintenanceJson $path $request
 try{
  $watch=[Diagnostics.Stopwatch]::StartNew()
  while($watch.ElapsedMilliseconds -lt 20000){
   if(Test-Path -LiteralPath $ack){
    $reply=[IO.File]::ReadAllText($ack)|ConvertFrom-Json
    if($reply.id -eq $request.id){
     if($reply.state -eq 'ready'){return}
     if($reply.state -ne 'busy' -or -not $ObservePending){throw 'Finish calls and wait for confirmed line cleanup before maintenance.'}
     # A busy reply is not a stop acknowledgement. Keep the bounded request alive
     # while the caller independently verifies the same idle engine/instance.
     & $ObservePending
    }
   }
   Start-Sleep -Milliseconds 100
  }
  throw 'Safe maintenance pause was not confirmed. No service stop was requested.'
 }catch{
  $current=Read-TelephonyMaintenanceRequest $Root
  if($current -and $current.id -eq $request.id){Remove-Item -LiteralPath $path -Force}
  throw
 }
}
function Update-TelephonyServiceMaintenance($Run,$Signal,[string]$Root,[int]$ActiveCalls,[bool]$Applying){
 $request=Read-TelephonyMaintenanceRequest $Root
 if($request -and $request.instance_id -ne $Run.instance_id){$request=$null}
 if(-not $request){
  if($Run.pauseForMaintenance){
   if($Run.session -and -not $Run.session.Completed){return}
   $Run.pauseForMaintenance=$false;$Run.desktopBusy=$false;$Run.maintenanceId=$null;$Run.maintenanceReady=$false
   if(-not $Run.wantClose -and -not $Run.line.blocked -and -not $Run.session){$Signal.Requested=$true}
  }
  return
 }
 if($Run.maintenanceId -ne $request.id){$Run.maintenanceReady=$false}
 if($Run.maintenanceId -eq $request.id -and $Run.maintenanceReady){return}
 $busy=$Run.line.blocked -or $Run.line.pending -or $Run.line.active -or $ActiveCalls -gt 0 -or $Applying
 $ownedPause=$Run.pauseForMaintenance -and $Run.maintenanceId -eq $request.id
 if($Run.session -and -not $Run.session.Completed -and $Run.session.Progress -ne 'waiting_ring' -and -not $ownedPause){$busy=$true}
 if($busy){
  Write-TelephonyMaintenanceJson (Join-Path $Root 'maintenance-ack.json') @{id=$request.id;state='busy'}
  if($Run.pauseForMaintenance){$Run.pauseForMaintenance=$false;$Run.desktopBusy=$false};$Run.maintenanceId=$request.id;$Run.maintenanceReady=$false
  return
 }
 $Run.maintenanceId=$request.id;$Run.pauseForMaintenance=$true;$Run.desktopBusy=$true;$Run.nextStart=$null;$Signal.Requested=$false
 if($Run.session -and -not $Run.session.Completed){$Run.session.RequestIdlePause();return}
 if($Run.session -and -not $Run.finished){return}
 if($Run.lastResult -and -not $Run.lastResult.CleanupConfirmed){Write-TelephonyMaintenanceJson (Join-Path $Root 'maintenance-ack.json') @{id=$request.id;state='busy'};return}
 $Run.session=$null;$Run.maintenanceReady=$true
 Write-TelephonyMaintenanceJson (Join-Path $Root 'maintenance-ack.json') @{id=$request.id;state='ready'}
}
Export-ModuleMember -Function Read-TelephonyMaintenanceRequest,Request-TelephonyServiceMaintenance,Update-TelephonyServiceMaintenance

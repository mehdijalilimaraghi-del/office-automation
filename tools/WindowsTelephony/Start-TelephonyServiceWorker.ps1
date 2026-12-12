#requires -Version 5.1
[CmdletBinding()]
param([Parameter(Mandatory=$true)][string]$StateRoot,[Parameter(Mandatory=$true)][string]$StopEvent)
$ErrorActionPreference='Stop'
$StateRoot=[IO.Path]::GetFullPath($StateRoot)
$expected=Join-Path ([Environment]::GetFolderPath('CommonApplicationData')) 'OfficeAutomation/Telephony/Service'
if($StateRoot.TrimEnd('\') -ne [IO.Path]::GetFullPath($expected).TrimEnd('\')){throw 'service_storage_invalid'}
if($StopEvent -notmatch '\AGlobal\\OfficeAutomation\.Telephony\.Service\.Stop\.[a-f0-9]{32}\z'){throw 'service_stop_event_invalid'}
$stop=[Threading.EventWaitHandle]::OpenExisting($StopEvent)
$script:instanceId=$StopEvent.Split('.')[-1]
$lab=Join-Path $StateRoot 'PbxLab';$data=Join-Path $StateRoot 'Connection';$engine=Join-Path $PSScriptRoot 'Engine'
$pbxFolder=if(Test-Path -LiteralPath (Join-Path $PSScriptRoot 'PbxLab.psm1')){$PSScriptRoot}else{Join-Path $PSScriptRoot 'PbxLab'}
Import-Module (Join-Path $pbxFolder 'PbxLab.psm1') -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyConnection.psm1') -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyConfiguration.psm1') -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyHistory.psm1') -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyOperations.psm1') -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyFaxDispatch.psm1') -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyLineRuntime.psm1') -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyServiceRuntime.psm1') -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyMaintenance.psm1') -DisableNameChecking
function Write-ServiceStatus([string]$State,[string]$ErrorCode=''){
 $recent=$script:automation -and (Test-TelephonyAutomationAvailable $script:metadata)
 $value=@{schema_version=1;instance_id=$script:instanceId;runtime_state=$State;error_code=$ErrorCode;observed_at=[DateTimeOffset]::UtcNow.ToString('o');service_mode=$true;automation_mode=[bool]$script:automation;receiver_started=[bool]$script:run;port=$script:port;connected=[bool]$recent;configuration_pending=[bool]$script:metadata.state.pending_revision}
 & (Get-Module TelephonyHistory) {param($path,$value) Write-TelephonyHistoryJson $path $value} (Join-Path $StateRoot 'service-status.json') $value
}
function Write-ServiceFailure($Failure){
 # Keep the original error in protected service storage; never serialize state/credentials.
 $message=[string]$Failure.Exception.Message
 $message=[regex]::Replace($message,'(?i)Bearer\s+\S+','Bearer [redacted]')
 $message=[regex]::Replace($message,'[A-Za-z0-9+/=_-]{40,}','[redacted]')
 if($message.Length -gt 1000){$message=$message.Substring(0,1000)}
 $value=@{schema_version=1;observed_at=[DateTimeOffset]::UtcNow.ToString('o');instance_id=$script:instanceId;error_type=$Failure.Exception.GetType().FullName;error_id=[string]$Failure.FullyQualifiedErrorId;category=[string]$Failure.CategoryInfo.Category;message=$message;script=[IO.Path]::GetFileName([string]$Failure.InvocationInfo.ScriptName);line=[int]$Failure.InvocationInfo.ScriptLineNumber;stack=[string]$Failure.ScriptStackTrace}
 foreach($key in @($value.Keys)){
  if($value[$key] -is [string]){$text=[regex]::Replace($value[$key],'(?i)Bearer\s+\S+','Bearer [redacted]');$text=[regex]::Replace($text,'[A-Za-z0-9+/=_-]{40,}','[redacted]');if($text.Length -gt 2000){$text=$text.Substring(0,2000)};$value[$key]=$text}
 }
 & (Get-Module TelephonyHistory) {param($path,$value) Write-TelephonyHistoryJson $path $value} (Join-Path $StateRoot 'service-last-error.json') $value
}
$run=$null;$operation=$null;$presence=$null;$receiverLock=$null;$script:metadata=$null;$script:port='';$exitCode=0
try{
 for($parent=$StateRoot;$parent;$parent=[IO.Path]::GetDirectoryName($parent)){if((Test-Path -LiteralPath $parent) -and (([IO.File]::GetAttributes($parent) -band [IO.FileAttributes]::ReparsePoint) -ne 0)){throw 'service_storage_redirected'}}
 $config=[IO.File]::ReadAllText((Join-Path $StateRoot 'service.json'))|ConvertFrom-Json
 if($config.schema_version -ne 1 -or $config.modem_port -and $config.modem_port -notmatch '\ACOM[1-9][0-9]*\z'){throw 'service_configuration_invalid'}
 Add-Type -Path @((Join-Path $PSScriptRoot 'VoiceDiagnostics.cs'),(Join-Path $PSScriptRoot 'LocalSipAudioEndpoint.cs'),(Join-Path $PSScriptRoot 'GreetingPrompt.cs'),(Join-Path $PSScriptRoot 'GreetingModeComparison.cs'),(Join-Path $PSScriptRoot 'ModemGreetingBridge.cs'),(Join-Path $PSScriptRoot 'ModemLineEcho.cs'),(Join-Path $PSScriptRoot 'OutboundPbxControl.cs'))
 . (Join-Path $PSScriptRoot 'ModemLineEcho.ps1')
 $sourceFile=Join-Path $lab 'desktop-source.txt'
 $automation=(Test-Path -LiteralPath $sourceFile) -and [IO.File]::ReadAllText($sourceFile).Trim() -eq 'automation'
 while(-not $stop.WaitOne(0)){
  Write-ServiceStatus 'starting'
  $bootMaintenance=Read-TelephonyMaintenanceRequest $StateRoot
  if($bootMaintenance -and $bootMaintenance.instance_id -eq $script:instanceId){
   & (Get-Module TelephonyHistory) {param($path,$value) Write-TelephonyHistoryJson $path $value} (Join-Path $StateRoot 'maintenance-ack.json') @{id=$bootMaintenance.id;state='ready'}
   if($stop.WaitOne(100)){break};continue
  }
  try{
   if(-not (Test-Path -LiteralPath (Join-Path $lab 'lab-state.json'))){throw 'service_configuration_required'}
   $profile=Read-PbxLabState $lab
   if(-not $profile.modem_gateway){Set-PbxModemGateway -Root $lab -Destination ([string]$profile.accounts[0].extension)}
   $ownedPbx=Get-TelephonyPbxStatus -LabRoot $lab
   if($ownedPbx.running -and $ownedPbx.active_calls -gt 0){throw 'service_previous_calls_present'}
   if(-not $ownedPbx.running){
    $profile=Read-PbxLabState $lab
    & (Get-Module PbxLab) {param($root,$profile) Write-LabConfiguration $root $profile -ConfigurationOnly} $lab $profile
    & (Join-Path $pbxFolder 'Start-PbxLab.ps1') -LabRoot $lab -EngineDirectory $engine -NoBrowser -HideConsole
   }
   $pbx=Get-TelephonyPbxStatus -LabRoot $lab;if(-not $pbx.running){throw 'service_pbx_unavailable'}
   $profile=Read-PbxLabState $lab
   $ports=@([IO.Ports.SerialPort]::GetPortNames())
   $script:port=if($config.modem_port){[string]$config.modem_port}elseif($ports.Count -eq 1){[string]$ports[0]}else{''}
   if(-not $script:port -or $script:port -notin $ports){throw 'service_modem_not_ready'}
   $receiverLock=[Threading.Mutex]::new($false,('Global\OfficeAutomation.ModemReceiver.'+$script:port));$owned=$false
   try{$owned=$receiverLock.WaitOne(0)}catch [Threading.AbandonedMutexException]{$owned=$true}
   if(-not $owned){$receiverLock.Dispose();$receiverLock=$null;throw 'service_receiver_already_running'}
   $echo=Initialize-ModemLineEchoLibrary -LabRoot $lab -SourceDirectory (Join-Path $PSScriptRoot 'Dsp')
   break
  }catch{
   try{Write-ServiceFailure $_}catch{}
   $bootError=if($_.Exception.Message -match '\Aservice_[a-z_]+\z'){$_.Exception.Message}else{'service_startup_waiting'}
   if($receiverLock){$receiverLock.ReleaseMutex();$receiverLock.Dispose();$receiverLock=$null}
   $backoff=[Diagnostics.Stopwatch]::StartNew()
   while($backoff.ElapsedMilliseconds -lt 10000 -and -not $stop.WaitOne(0)){
    Write-ServiceStatus 'error' $bootError
    $request=Read-TelephonyMaintenanceRequest $StateRoot
    if($request -and $request.instance_id -eq $script:instanceId){break}
    if($stop.WaitOne(1000)){break}
   }
  }
 }
 if(-not $stop.WaitOne(0)){
  $run=@{instance_id=$script:instanceId;profile=$profile;session=$null;finished=$true;nextStart=$null;hasModemPort=$true;wantClose=$false;stopping=$false;desktopBusy=$false;lastResult=$null;pauseForConfiguration=$false;faxObserver=$null;endpoint=$null;echo=$null}
  Initialize-TelephonyLineRuntime $run $profile
  Write-ServiceStatus 'starting'
  $signal=New-TelephonyServiceStartSignal;$signal.Requested=$true
  $configurationSyncReady=$false
  $nextSync=[datetime]::MinValue;$nextPresence=[datetime]::MinValue;$nextStatus=[datetime]::MinValue;$retryApply=[datetime]::MinValue;$lastStamp='';$sourceFile=Join-Path $lab 'desktop-source.txt'
  $automation=(Test-Path -LiteralPath $sourceFile) -and [IO.File]::ReadAllText($sourceFile).Trim() -eq 'automation'
  while($true){
   if($stop.WaitOne(0) -and -not $run.wantClose){$run.wantClose=$true;$run.stopping=$true;$run.nextStart=$null;$signal.Requested=$false;Stop-TelephonyLineRuntime $run;if($run.session -and -not $run.session.Completed){$run.session.Cancel()}}
   Complete-TelephonyServiceSession $run $lab $signal
   $maintenanceRequest=Read-TelephonyMaintenanceRequest $StateRoot
   if($maintenanceRequest -or $run.pauseForMaintenance){$maintenancePbx=Get-TelephonyPbxStatus -LabRoot $lab;Update-TelephonyServiceMaintenance $run $signal $StateRoot $maintenancePbx.active_calls ([bool]($operation -and $operation.action -eq 'Apply'))}
   if($run.nextStart -and [datetime]::UtcNow -ge $run.nextStart){$run.nextStart=$null;$run.session=$null;$signal.Requested=$true}
   if($operation -and $operation.handle.IsCompleted){
    $action=$operation.action;$result=Receive-TelephonyDesktopOperation $operation;$operation=$null
    if($result.connection){$script:metadata=$result.connection}
    if($action -eq 'Sync'){$configurationSyncReady=[bool]$result.success}
    if($action -eq 'Sync' -and $result.success -and $run.sip -and $run.session -and -not $run.session.Completed -and $run.session.Progress -eq 'waiting_ring'){Set-TelephonyServiceCallerDirectory $run.sip $data $automation}
    if($action -eq 'Apply'){
     $run.desktopBusy=$false;$run.pauseForConfiguration=$false;$retryApply=[datetime]::UtcNow.AddSeconds(15)
     if($result.success){$run.profile=Read-PbxLabState $lab;Update-TelephonyLineProfile $run $run.profile;$run.session=$null;if(-not $run.wantClose){$signal.Requested=$true}}
     elseif($result.error_code -eq 'configuration_busy'){$run.session=$null;if(-not $run.wantClose){$signal.Requested=$true}}
     elseif($result.error_code -ne 'configuration_shutdown_pending'){$run.line.blocked=$true}
    }
   }
   if($presence -and $presence.handle.IsCompleted){$null=Receive-TelephonyDesktopOperation $presence;$presence=$null}
   $script:metadata=Get-TelephonyConnection -DataRoot $data
   if($run.wantClose -and (-not $run.session -or $run.session.Completed) -and -not $operation -and -not $presence){break}
   if(-not $run.wantClose -and -not $run.desktopBusy){
    Update-TelephonyLineRuntime $run $signal
    if($signal.Requested -and -not $run.line.blocked -and (-not $run.session -or $run.session.Completed)){$signal.Requested=$false;Start-TelephonyServiceSession $run $script:port $lab $data $echo $automation}
    if($automation -and $configurationSyncReady -and (Test-TelephonyAutomationAvailable $script:metadata) -and $script:metadata.state.pending_revision -and -not $operation -and [datetime]::UtcNow -ge $retryApply -and -not $run.line.pending -and -not $run.line.active){
     if($run.session -and -not $run.session.Completed -and $run.session.Progress -eq 'waiting_ring'){$run.pauseForConfiguration=$true;$run.session.RequestIdlePause()}
     elseif(-not $run.session){
      $pbx=Get-TelephonyPbxStatus -LabRoot $lab
      if($pbx.active_calls -eq 0){$run.desktopBusy=$true;$operation=Start-TelephonyDesktopOperation 'Apply' @{DataRoot=$data;LabRoot=$lab;EngineDirectory=$engine}}
     }
    }
    if(-not $operation -and -not $run.pauseForConfiguration){
     $stamp=Get-TelephonyHistoryStamp -LabRoot $lab
     if($stamp -and $stamp -ne $lastStamp){$lastStamp=$stamp;$operation=Start-TelephonyDesktopOperation $(if($automation -and $script:metadata.connected){'DeliverHistory'}else{'History'}) @{DataRoot=$data;LabRoot=$lab}}
     elseif([datetime]::UtcNow -ge $nextSync){
      $nextSync=[datetime]::UtcNow.AddSeconds(15);$runtime=if($run.line.blocked){'error'}elseif($run.session -and -not $run.session.Completed){if($run.session.Progress -eq 'waiting_ring'){'ready'}else{'busy'}}else{'stopped'}
      $operation=Start-TelephonyDesktopOperation $(if($automation -and $script:metadata.connected){'Sync'}else{'History'}) @{DataRoot=$data;LabRoot=$lab;EngineDirectory=$engine;RuntimeState=$runtime}
     }elseif($run.profile.fax -and $run.profile.fax.enabled -and -not $script:metadata.state.pending_revision){
      Queue-TelephonyFaxDispatch $run $signal $data $lab $(if($automation){'automation'}else{'local'})
      if($automation -and $script:metadata.connected){$dispatch=Read-TelephonyFaxDispatch -LabRoot $lab;if($dispatch -and $dispatch.status -in @('prepared','start_requested') -and [datetime]::UtcNow -ge $retryApply){$retryApply=[datetime]::UtcNow.AddSeconds(15);$operation=Start-TelephonyDesktopOperation 'FaxAuthorize' @{DataRoot=$data;LabRoot=$lab}}}
     }
    }
    if($automation -and $script:metadata.connected -and -not $presence -and -not $run.pauseForConfiguration -and [datetime]::UtcNow -ge $nextPresence){$nextPresence=[datetime]::UtcNow.AddSeconds(5);$presence=Start-TelephonyDesktopOperation 'Presence' @{DataRoot=$data;LabRoot=$lab}}
   }
   if([datetime]::UtcNow -ge $nextStatus){$nextStatus=[datetime]::UtcNow.AddSeconds(2);$state=if($run.line.blocked){'error'}elseif($run.pauseForMaintenance){'maintenance'}elseif($run.desktopBusy){'starting'}elseif($run.session -and -not $run.session.Completed -and $run.session.Progress -ne 'waiting_ring'){'busy'}else{'ready'};Write-ServiceStatus $state $(if($run.line.blocked){'service_line_requires_inspection'}else{''})}
   Start-Sleep -Milliseconds 100
  }
 }
}catch{$failure=$_;$exitCode=1;try{Write-ServiceFailure $failure}catch{};try{Write-ServiceStatus 'error' 'service_runtime_failed'}catch{}}
finally{
 if($run -and $run.session -and -not $run.session.Completed){$run.session.Cancel();$watch=[Diagnostics.Stopwatch]::StartNew();while(-not $run.session.Completed -and $watch.ElapsedMilliseconds -lt 20000){Start-Sleep -Milliseconds 100};if($run.session.Completed){try{Complete-TelephonyServiceSession $run $lab $signal}catch{$exitCode=1}}}
 if($run){Close-TelephonyLineRuntime $run}
 foreach($job in @($operation,$presence)){if($job){try{$job.pipeline.Stop()}finally{$job.pipeline.Dispose()}}}
 if($receiverLock){$receiverLock.ReleaseMutex();$receiverLock.Dispose()}
 try{$status=Get-TelephonyPbxStatus -LabRoot $lab;if($status.running -and $status.active_calls -eq 0){$profile=Read-PbxLabState $lab;$null=Invoke-PbxLabCommand $profile 'fsctl shutdown elegant';$process=Get-Process -Id $status.process_id -ErrorAction SilentlyContinue;if($process -and -not $process.WaitForExit(15000)){throw 'service_engine_shutdown_pending'}}}catch{$exitCode=1}
 if($exitCode -eq 0){try{Write-ServiceStatus 'stopped'}catch{$exitCode=1}}
 $stop.Dispose()
}
exit $exitCode

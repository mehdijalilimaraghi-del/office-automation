#requires -Version 5.1
$ErrorActionPreference='Stop'
function Initialize-TelephonyLineRuntime($Run,$Profile) {
 if(-not $Run.line){
  $Run.line=@{arbiter=[OfficeAutomation.Telephony.Diagnostics.TelephonyLineArbiter]::new();monitor=$null;receiver=[guid]::Empty;pending=$null;active=$null;direction='incoming';incomingDesired=$false;startingOutgoing=$false;paused=$false;blocked=$false;rejected=[Collections.Generic.HashSet[guid]]::new();handled=[Collections.Generic.HashSet[guid]]::new()}
 }
 Update-TelephonyLineProfile $Run $Profile
}
function Update-TelephonyLineProfile($Run,$Profile) {
 $line=$Run.line;if(-not $line){return}
 if($line.monitor){$line.monitor.Dispose();$line.monitor=$null}
 if($Profile.outgoing -and $Profile.outgoing.enabled){
  $allowed=[string[]]@($Profile.accounts|Where-Object {$_.allow_outbound -eq $true}|ForEach-Object {[string]$_.extension})
  if($allowed.Count){$line.monitor=[OfficeAutomation.Telephony.Bridge.OutboundPbxMonitor]::new($Profile.esl_port,$Profile.esl_secret,$allowed);$line.monitor.Start()}
 }
}
function Reject-TelephonyLineRequest($Line,$Request) {
 if($Request -and $Request.Fax){return}
 if($Line.monitor -and $Request -and $Line.rejected.Add([guid]$Request.Channel)){[void]$Line.monitor.RejectBusy($Request)}
}
function Stop-TelephonyLineRuntime($Run) {
 $line=$Run.line;if(-not $line){return};$line.incomingDesired=$false
 if($line.pending){
  Reject-TelephonyLineRequest $line $line.pending
  [void]$line.arbiter.CancelReservation([guid]$line.pending.Channel);$line.pending=$null;$line.startingOutgoing=$false
 }
}
function Close-TelephonyLineRuntime($Run) {if($Run.faxObserver){$Run.faxObserver.Dispose();$Run.faxObserver=$null};if($Run.line -and $Run.line.monitor){$Run.line.monitor.Dispose();$Run.line.monitor=$null}}
function Enter-TelephonyLineSession($Run) {
 $line=$Run.line
 if($line.blocked){throw 'line_requires_inspection'}
 if($line.startingOutgoing){
  $purpose=if($line.pending -and $line.pending.Fax){[OfficeAutomation.Telephony.Diagnostics.TelephonyLinePurpose]::FaxSend}else{[OfficeAutomation.Telephony.Diagnostics.TelephonyLinePurpose]::OutgoingVoice}
  if(-not $line.pending -or -not $line.arbiter.Owns([guid]$line.pending.Channel,$purpose)){throw 'outgoing_line_not_owned'}
  $line.active=$line.pending;$line.pending=$null;$line.direction='outgoing';$line.startingOutgoing=$false
 }else{
  $line.receiver=[guid]::NewGuid()
  if(-not $line.arbiter.BeginListening($line.receiver)){throw 'line_busy'}
  $line.direction='incoming';$line.incomingDesired=$true
 }
}
function Abort-TelephonyLineStart($Run) {
 $line=$Run.line;if(-not $line){return}
 if($line.direction -eq 'outgoing' -and $line.active){Reject-TelephonyLineRequest $line $line.active;[void]$line.arbiter.Complete([guid]$line.active.Channel,$true);$line.active=$null}
 elseif($line.receiver -ne [guid]::Empty){[void]$line.arbiter.ReceiverReleased($line.receiver,$true,$true);$line.receiver=[guid]::Empty}
}
function New-TelephonyOutgoingEndpoint($Run,$Profile) {
 $allowed=[string[]]@($Profile.accounts|Where-Object {$_.allow_outbound -eq $true}|ForEach-Object {[string]$_.extension})
 $control=[OfficeAutomation.Telephony.Bridge.OutboundPbxControl]::new($Profile.esl_port,$Profile.esl_secret,$allowed)
 $sip=$null
 try{
  $sip=[OfficeAutomation.Telephony.Bridge.LocalSipAudioEndpoint]::ForOutgoingGateway($Profile.bind_address,$Profile.sip_port,$Profile.modem_gateway.password)
  if($Run.line.active.Fax){
   $dispatch=Enter-TelephonyFaxDispatch -DataRoot $Run.line.faxData -LabRoot $Run.line.faxLab
   $source=Join-Path (Join-Path $Run.line.faxLab 'storage/fax-jobs') $dispatch.prepared_file
   return [OfficeAutomation.Telephony.Bridge.OutgoingFaxAudioEndpoint]::new($sip,$control,$Run.line.faxLab,$source,$dispatch.prepared_sha256,$dispatch.job.destination_number,[guid]$dispatch.job.public_id,[guid]$dispatch.attempt_id,($dispatch.origin -eq 'local'),[string]$dispatch.job.destination_extension,$(if($dispatch.job.extension_wait_seconds){[int]$dispatch.job.extension_wait_seconds}else{5}))
  }
  return [OfficeAutomation.Telephony.Bridge.OutboundPbxAudioEndpoint]::new($sip,$control,$Run.line.active)
 }
 catch{if($sip){$sip.Dispose()};$control.Dispose();throw}
}
function Update-TelephonyLineRuntime($Run,$Start) {
 $line=$Run.line;if(-not $line -or $line.blocked -or $Run.wantClose -or $Run.desktopBusy){return}
 if($Run.session -and $line.direction -eq 'incoming'){
  $ring=if($Run.session.Completed){$Run.session.Result.RingDetected}else{$Run.session.Progress -notin @('preparing','waiting_ring','ready','hanging_up','finished')}
  if($ring){[void]$line.arbiter.IncomingRing($line.receiver);if($line.pending){Reject-TelephonyLineRequest $line $line.pending;$line.pending=$null;$line.startingOutgoing=$false}}
 }
 if($line.active -and $line.active.Fax){return}
 if($line.pending -and $line.pending.Fax){
  if($Run.session -and -not $Run.session.Completed -and $Run.session.Progress -eq 'waiting_ring'){$Run.session.RequestIdlePause('outgoing')}
  return
 }
 if(-not $line.monitor){return}
 $snapshot=$line.monitor.Snapshot;if(-not $snapshot){return}
 $fresh=([datetime]::UtcNow.Ticks-$snapshot.UtcTicks) -lt [timespan]::FromSeconds(5).Ticks
 if($line.direction -eq 'outgoing' -and $Run.session -and -not $Run.session.Completed){
  if(-not $fresh -or ($line.active -and -not $snapshot.Contains([guid]$line.active.Channel))){$Run.session.Cancel()}
  return
 }
 if(-not $fresh){return}
 foreach($id in @($line.rejected)){if(-not $snapshot.Contains($id)){[void]$line.rejected.Remove($id)}}
 foreach($id in @($line.handled)){if(-not $snapshot.Contains($id)){[void]$line.handled.Remove($id)}}
 if($Run.session -and $line.direction -eq 'incoming'){
  $ring=if($Run.session.Completed){$Run.session.Result.RingDetected}else{$Run.session.Progress -notin @('preparing','waiting_ring','ready','hanging_up','finished')}
  if($ring){
   [void]$line.arbiter.IncomingRing($line.receiver)
   if($line.pending){Reject-TelephonyLineRequest $line $line.pending;$line.pending=$null;$line.startingOutgoing=$false}
  }
 }
 if($Run.session -and $Run.session.Completed -and -not $Run.finished){return}
 if($line.pending){
  $exists=@($snapshot.Pending|Where-Object {$_.Channel -eq $line.pending.Channel}).Count -gt 0
  if(-not $exists){[void]$line.arbiter.CancelReservation([guid]$line.pending.Channel);$line.pending=$null;return}
  if($Run.session -and -not $Run.session.Completed -and $Run.session.Progress -eq 'waiting_ring'){$Run.session.RequestIdlePause('outgoing')}
  return
 }
 foreach($request in $snapshot.Pending){
  # The background snapshot may still contain a parked request after its session completed.
  # A SIP channel can own at most one attempt; never dial it again from the same snapshot.
  if($line.handled.Contains([guid]$request.Channel)){continue}
  if(-not $Run.hasModemPort){Reject-TelephonyLineRequest $line $request;continue}
  $reservation=$line.arbiter.Reserve([guid]$request.Channel,[OfficeAutomation.Telephony.Diagnostics.TelephonyLinePurpose]::OutgoingVoice)
  if($reservation -eq [OfficeAutomation.Telephony.Diagnostics.TelephonyReservationResult]::Busy){Reject-TelephonyLineRequest $line $request;continue}
  $line.pending=$request
  [void]$line.handled.Add([guid]$request.Channel)
  if($reservation -eq [OfficeAutomation.Telephony.Diagnostics.TelephonyReservationResult]::Granted){
   $line.startingOutgoing=$true;$Run.nextStart=$null;$Start.Enabled=$true;$Start.PerformClick()
  }else{
   $line.paused=$true
   if($Run.session -and -not $Run.session.Completed -and $Run.session.Progress -eq 'waiting_ring'){$Run.session.RequestIdlePause('outgoing')}
  }
  break
 }
}
function Queue-TelephonyFaxDispatch($Run,$Start,[string]$DataRoot,[string]$LabRoot,[string]$Source='automation'){
 $line=$Run.line
 if(-not $line -or $line.blocked -or -not $line.incomingDesired -or $line.pending -or $line.active -or $Run.stopping -or $Run.wantClose -or $Run.desktopBusy -or -not $Run.hasModemPort){return}
 if(-not $Run.profile.fax -or -not $Run.profile.fax.enabled){return}
 if($Run.session -and ($Run.session.Completed -or $Run.session.Progress -ne 'waiting_ring')){return}
 Import-Module (Join-Path $PSScriptRoot 'TelephonyFaxDispatch.psm1') -DisableNameChecking
 $state=Read-TelephonyFaxDispatch -LabRoot $LabRoot
 if(-not $state -or $state.status -ne 'authorized'){return}
 if(($Source -eq 'local') -ne ($state.origin -eq 'local')){return}
 if($state.origin -ne 'local' -and $state.binding -ne (Get-TelephonyConnectionBinding -DataRoot $DataRoot)){return}
 $request=[pscustomobject]@{Channel=[guid]$state.attempt_id;Number=$state.job.destination_number;Fax=$true}
 $reservation=$line.arbiter.Reserve($request.Channel,[OfficeAutomation.Telephony.Diagnostics.TelephonyLinePurpose]::FaxSend)
 if($reservation -eq [OfficeAutomation.Telephony.Diagnostics.TelephonyReservationResult]::Busy){return}
 $line.pending=$request;$line.faxData=$DataRoot;$line.faxLab=$LabRoot
 if($reservation -eq [OfficeAutomation.Telephony.Diagnostics.TelephonyReservationResult]::Granted){$line.startingOutgoing=$true;$Run.nextStart=$null;$Start.Enabled=$true;$Start.PerformClick()}
 else{$line.paused=$true;if($Run.session -and -not $Run.session.Completed){$Run.session.RequestIdlePause('outgoing')}}
}
# Called only after session cleanup and the private report write have completed.
function Complete-TelephonyLineSession($Run,$Result,[bool]$ReportSaved,$Start) {
 $line=$Run.line;if(-not $line){return $false}
 if($line.direction -eq 'incoming'){
  if($Result.RingDetected){[void]$line.arbiter.IncomingRing($line.receiver)}
  [void]$line.arbiter.ReceiverReleased($line.receiver,[bool]$Result.CleanupConfirmed,$ReportSaved);$line.receiver=[guid]::Empty
 }else{$line.active=$null}
 if(-not $Result.CleanupConfirmed -or -not $ReportSaved -or ($line.direction -eq 'incoming' -and $Result.Status -eq 'failed')){$line.blocked=$true;$line.incomingDesired=$false}
 if($line.direction -eq 'outgoing' -or $line.paused){
  $line.paused=$false;$Run.session=$null;$Run.nextStart=$null
  if($Run.stopping -or $Run.wantClose){Stop-TelephonyLineRuntime $Run;return $true}
  $purpose=if($line.pending -and $line.pending.Fax){[OfficeAutomation.Telephony.Diagnostics.TelephonyLinePurpose]::FaxSend}else{[OfficeAutomation.Telephony.Diagnostics.TelephonyLinePurpose]::OutgoingVoice}
  if($line.pending -and -not $line.blocked -and $line.arbiter.Owns([guid]$line.pending.Channel,$purpose)){
   $line.startingOutgoing=$true;$Start.Enabled=$true;$Start.PerformClick()
  }elseif($line.incomingDesired -and -not $line.blocked){
   $line.direction='incoming';$Run.nextStart=[datetime]::UtcNow.AddSeconds(1)
  }
  return $true
 }
 return $false
}
function New-TelephonyVoicePort([string]$Name,[int]$BaudRate=115200) {return [OfficeAutomation.Telephony.Diagnostics.SerialVoicePort]::new($Name,$BaudRate)}
Export-ModuleMember -Function Queue-TelephonyFaxDispatch,New-TelephonyVoicePort, Initialize-TelephonyLineRuntime,Update-TelephonyLineProfile,Stop-TelephonyLineRuntime,Close-TelephonyLineRuntime,Enter-TelephonyLineSession,Abort-TelephonyLineStart,New-TelephonyOutgoingEndpoint,Update-TelephonyLineRuntime,Complete-TelephonyLineSession

#requires -Version 5.1
$ErrorActionPreference='Stop'
function New-TelephonyServiceStartSignal {
 $signal=[pscustomobject]@{Enabled=$true;Requested=$false}
 $signal|Add-Member -MemberType ScriptMethod -Name PerformClick -Value {$this.Requested=$true}
 return $signal
}
function Set-TelephonyServiceCallerDirectory($Sip,[string]$DataRoot,[bool]$Automation){
 if(-not $Sip){return}
 try{
  $directory=if($Automation){Get-TelephonyCallerDirectory -DataRoot $DataRoot}else{$null}
  if($directory){$Sip.SetCallerDirectory($directory.entries,$directory.country_code,[DateTimeOffset]::Parse($directory.expires_at))}
  else{$Sip.SetCallerDirectory([Collections.Generic.Dictionary[string,string]]::new(),'98',[DateTimeOffset]::UtcNow)}
 }catch{ } # Optional cache or ring-race failure must never interrupt reception.
}
function Start-TelephonyServiceSession($Run,[string]$Port,[string]$LabRoot,[string]$DataRoot,[string]$EchoLibrary,[bool]$Automation){
 if($Run.session -and (-not $Run.session.Completed -or -not $Run.finished)){throw 'service_session_already_running'}
 $Run.session=$null;$serial=$null
 Enter-TelephonyLineSession $Run
 $Run.sip=$null;$Run.endpoint=$null;$Run.echo=$null;$Run.finished=$false
 try{
  if($Run.line.direction -eq 'outgoing'){$Run.useLocalGreeting=$false;$Run.endpoint=New-TelephonyOutgoingEndpoint $Run $Run.profile}
  else{
   $profile=$Run.profile
   $Run.useLocalGreeting=$profile.modem_gateway.destination -eq '9197' -and $profile.ivr -and $profile.ivr.enabled
   if($Run.useLocalGreeting){
    $Run.sip=[OfficeAutomation.Telephony.Bridge.LocalSipAudioEndpoint]::new($profile.bind_address,[int]$profile.sip_port,$profile.modem_gateway.username,$profile.modem_gateway.password,'9197',$true)
    $control=[OfficeAutomation.Telephony.Bridge.GreetingCallControl]::new([int]$profile.esl_port,$profile.esl_secret)
    $closed=if($profile.call_flow -and $profile.call_flow.audio.closed){[string]$profile.call_flow.audio.closed}else{$null}
    try{$Run.endpoint=[OfficeAutomation.Telephony.Bridge.ModemGreetingBridge]::new($Run.sip,$control,$profile.ivr.prompt_path,$closed)}catch{$control.Dispose();throw}
   }else{$Run.sip=[OfficeAutomation.Telephony.Bridge.LocalSipAudioEndpoint]::new($profile.bind_address,[int]$profile.sip_port,$profile.modem_gateway.username,$profile.modem_gateway.password,$profile.modem_gateway.destination);$Run.endpoint=$Run.sip}
   Set-TelephonyServiceCallerDirectory $Run.sip $DataRoot $Automation
  }
  $Run.echo=[OfficeAutomation.Telephony.Bridge.ModemLineEcho]::new($EchoLibrary)
  $serial=New-TelephonyVoicePort -Name $Port -BaudRate 115200
  $reports=Join-Path $LabRoot 'calls';[void][IO.Directory]::CreateDirectory($reports)
  if($Run.line.direction -eq 'outgoing'){
   if($Run.line.active.Fax){$Run.session=[OfficeAutomation.Telephony.Diagnostics.VoiceSession]::ForOutgoingFax($serial,$reports,$Run.endpoint,$Run.echo,$Run.line.active.Number,$Run.line.arbiter,[guid]$Run.line.active.Channel)}
   else{$Run.session=[OfficeAutomation.Telephony.Diagnostics.VoiceSession]::ForOutgoingCall($serial,$reports,$Run.endpoint,$Run.echo,$Run.line.active.Number,$Run.line.arbiter,[guid]$Run.line.active.Channel)}
  }else{$Run.session=[OfficeAutomation.Telephony.Diagnostics.VoiceSession]::ForIncomingCalls($serial,$reports,$Run.endpoint,$Run.echo)}
  if($Run.profile.fax -and $Run.profile.fax.enabled -and $Run.sip){$Run.faxObserver=[OfficeAutomation.Telephony.Bridge.GatewayFaxMediaObserver]::new([int]$Run.profile.esl_port,$Run.profile.esl_secret,$Run.sip,$Run.echo)}
  $Run.session.Start()
 }catch{
  if($Run.session -and $Run.session.Started){$Run.session.Cancel()}
  else{if($Run.endpoint){$Run.endpoint.Dispose()};if($Run.sip -and $Run.sip -ne $Run.endpoint){$Run.sip.Dispose()};if($Run.echo){$Run.echo.Dispose()};if($serial){$serial.Dispose()};Abort-TelephonyLineStart $Run;$Run.session=$null}
  throw
 }
}
function Complete-TelephonyServiceSession($Run,[string]$LabRoot,$Signal){
 if(-not $Run.session -or -not $Run.session.Completed -or $Run.finished){return}
 if($Run.faxObserver){$Run.faxObserver.Dispose();$Run.faxObserver=$null}
 $result=$Run.session.Result
 $projection=$result|Select-Object DiagnosticVersion,Direction,DialAccepted,Status,ErrorCode,FailureStage,CleanupConfirmed,CleanupMilliseconds,PbxCloseMilliseconds,PortCloseMilliseconds,HangupSignalUtc,Cancelled,PausedForConfiguration,PausedForOutgoing,EndReason,StreamMilliseconds,CallerIdEnabled,CallerIdRecordSeen,CallerIdNumberDetected,CallerIdWaitMilliseconds,CallerIdReceptionClass,RingDetected,Answered,DuplexStarted,BridgeStarted,Events,Trace
 $report=[ordered]@{report_type='modem_bridge_test';schema_version=1;receiver_mode=$true;service_mode=$true;audio_recorded=$false;result=$projection}
 $path=Join-Path (Join-Path $LabRoot 'calls') ('modem-bridge-result-'+[datetime]::Now.ToString('yyyyMMdd-HHmmss')+'-'+[guid]::NewGuid().ToString('N').Substring(0,6)+'.json')
 & (Get-Module TelephonyHistory) {param($path,$report) Write-TelephonyHistoryJson $path $report} $path $report
 $Run.lastResult=$result;$Run.finished=$true
 $handled=Complete-TelephonyLineSession $Run $result $true $Signal
 if(-not $handled){
  if(($Run.pauseForConfiguration -or $Run.pauseForMaintenance) -and $result.PausedForConfiguration -and $result.CleanupConfirmed){$Run.session=$null;$Run.nextStart=$null}
  elseif([OfficeAutomation.Telephony.Diagnostics.IncomingReception]::CanRearm($result,($Run.stopping -or $Run.wantClose),$true)){$Run.nextStart=[datetime]::UtcNow.AddSeconds(1)}
  else{$Run.session=$null;if(-not $Run.stopping){$Run.line.blocked=$true}}
 }
}
Export-ModuleMember -Function Set-TelephonyServiceCallerDirectory,New-TelephonyServiceStartSignal,Start-TelephonyServiceSession,Complete-TelephonyServiceSession

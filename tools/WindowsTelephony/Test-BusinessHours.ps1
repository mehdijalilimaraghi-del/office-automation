#requires -Version 5.1
param([Parameter(Mandatory=$true)][string]$EngineDirectory,[switch]$Closed,[switch]$TimeWindow)
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'PbxLab/PbxLab.psm1') -Force -DisableNameChecking
Add-Type -Path @((Join-Path $PSScriptRoot 'VoiceDiagnostics.cs'),(Join-Path $PSScriptRoot 'LocalSipAudioEndpoint.cs'),(Join-Path $PSScriptRoot 'GreetingPrompt.cs'),(Join-Path $PSScriptRoot 'ModemGreetingBridge.cs'))
$root=Join-Path $env:TEMP ('office-hours-'+[guid]::NewGuid().ToString('N'));$null=New-PbxLabProfile -Root $root -BindAddress '127.0.0.1' -SipPort 15660
foreach($entry in @(@('greeting',440),@('closed',880))){
 $writer=[IO.BinaryWriter]::new([IO.File]::Create((Join-Path $root ($entry[0]+'.wav'))))
 try{$writer.Write([Text.Encoding]::ASCII.GetBytes('RIFF'));$writer.Write([int]8036);$writer.Write([Text.Encoding]::ASCII.GetBytes('WAVEfmt '));$writer.Write([int]16);$writer.Write([int16]1);$writer.Write([int16]1);$writer.Write([int]8000);$writer.Write([int]16000);$writer.Write([int16]2);$writer.Write([int16]16);$writer.Write([Text.Encoding]::ASCII.GetBytes('data'));$writer.Write([int]8000);for($i=0;$i -lt 4000;$i++){$writer.Write([int16](3000*[Math]::Sin(2*[Math]::PI*$entry[1]*$i/8000)))}}finally{$writer.Dispose()}
}
$today=[int][DateTimeOffset]::UtcNow.ToOffset([timespan]::FromHours(3.5)).DayOfWeek+1
$days=if($Closed){@(($today%7)+1)}else{@(1,2,3,4,5,6,7)}
$configuration=[pscustomobject]@{type='office_telephony_configuration';schema_version=1;extensions=@([pscustomobject]@{number='1001'},[pscustomobject]@{number='1002'});ivr=[pscustomobject]@{enabled=$true;timeout_seconds=8;retries=2;operator_number='1002';choices=@();audio_file='greeting.wav';no_input_action='repeat';no_input_number=$null};call_flow=[pscustomobject]@{ring_seconds=5;unavailable_action='hangup';operator_number=$null;voicemail_key='1';operator_key='0';menu_timeout=8;message_seconds=10;business_enabled=$true;business_timezone='Asia/Tehran';business_days=$days;business_start='00:00';business_end='23:59';closed_action='hangup';closed_number=$null;audio=[pscustomobject]@{closed=[pscustomobject]@{file='closed.wav';sha256=(Get-FileHash (Join-Path $root 'closed.wav')).Hash.ToLowerInvariant()}}}}
if($TimeWindow){
 $now=[DateTimeOffset]::UtcNow.ToOffset([timespan]::FromHours(3.5))
 $configuration.call_flow.business_days=@(1,2,3,4,5,6,7)
 $configuration.call_flow.business_start=$now.AddMinutes($(if($Closed){-15}else{-5})).ToString('HH:mm')
 $configuration.call_flow.business_end=$now.AddMinutes($(if($Closed){-10}else{5})).ToString('HH:mm')
}
Import-PbxOfficeConfiguration -Root $root -Configuration $configuration -SourceDirectory $root
Set-PbxModemGateway -Root $root -Destination '9197';$state=Read-PbxLabState $root;$bridge=$null
try{
 & (Join-Path $PSScriptRoot 'PbxLab/Start-PbxLab.ps1') -LabRoot $root -EngineDirectory $EngineDirectory -NoBrowser -HideConsole
 $sip=[OfficeAutomation.Telephony.Bridge.LocalSipAudioEndpoint]::new('127.0.0.1',$state.sip_port,'office_modem',$state.modem_gateway.password,'9197',$true)
 $control=[OfficeAutomation.Telephony.Bridge.GreetingCallControl]::new($state.esl_port,$state.esl_secret)
 $bridge=[OfficeAutomation.Telephony.Bridge.ModemGreetingBridge]::new($sip,$control,$state.ivr.prompt_path,$state.call_flow.audio.closed)
 $bridge.Open([Threading.CancellationToken]::None)
 if(($sip.InitialPromptRole -eq 'closed') -ne [bool]$Closed){throw ('Wrong native business-hours route; diagnostics: '+$root)}
 $expected=[OfficeAutomation.Telephony.Bridge.GreetingPrompt]::new($(if($Closed){$state.call_flow.audio.closed}else{$state.ivr.prompt_path}),30)
 if($bridge.PromptSha256 -ne $expected.Sha256){throw 'Initial greeting did not select the corresponding normalized asset'}
 $watch=[Diagnostics.Stopwatch]::StartNew();$frame=0
 while($watch.Elapsed.TotalSeconds -lt 8 -and -not $bridge.Ended){
  if($watch.ElapsedMilliseconds -lt $frame*20){Start-Sleep -Milliseconds 1;continue}
  if($bridge.NeedsDuplex){$bridge.BeginDuplex()}
  $null=$bridge.TransmitAudio(160);$frame++
  if(-not $Closed -and $bridge.MenuStarted){break}
 }
 if($Closed -and (-not $bridge.Ended -or -not $bridge.MenuStarted)){throw 'Closed prompt did not finish through the bounded local greeting route'}
 if(-not $Closed -and (-not $bridge.MenuStarted -or $bridge.Ended)){throw 'Open-hours reception did not enter the normal IVR'}
 Write-Output ('PASS: native '+$(if($Closed){'closed-hours prompt and controlled hangup'}else{'open-hours ordinary IVR'})+', verified timezone/day routing and unchanged local transmit-only greeting path; no modem or external call.')
}finally{if($bridge){$bridge.Dispose()};if(Test-Path -LiteralPath (Join-Path $root 'lab-session.json')){& (Join-Path $PSScriptRoot 'PbxLab/Stop-PbxLab.ps1') -LabRoot $root}}

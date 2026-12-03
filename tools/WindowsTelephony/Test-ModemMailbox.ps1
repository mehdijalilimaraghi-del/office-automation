#requires -Version 5.1
param([Parameter(Mandatory=$true)][string]$EngineDirectory,[switch]$LegacyHopBudget)
$ErrorActionPreference='Stop'
$pbx=Join-Path $PSScriptRoot 'PbxLab';Import-Module (Join-Path $pbx 'PbxLab.psm1') -Force -DisableNameChecking
$root=Join-Path $env:TEMP ('office-modem-mailbox-'+[guid]::NewGuid().ToString('N'));$null=New-PbxLabProfile -Root $root -BindAddress '127.0.0.1' -SipPort 15660
$sipSource=Join-Path $PSScriptRoot 'LocalSipAudioEndpoint.cs'
if($LegacyHopBudget){$sipSource=Join-Path $root 'LocalSipAudioEndpoint.cs';[IO.File]::WriteAllText($sipSource,[IO.File]::ReadAllText((Join-Path $PSScriptRoot 'LocalSipAudioEndpoint.cs')).Replace('Max-Forwards: 70','Max-Forwards: 5'),[Text.UTF8Encoding]::new($true))}
Add-Type -Path @((Join-Path $PSScriptRoot 'VoiceDiagnostics.cs'),$sipSource,(Join-Path $PSScriptRoot 'GreetingPrompt.cs'),(Join-Path $PSScriptRoot 'ModemGreetingBridge.cs'))
$audio=[pscustomobject]@{}
foreach($role in @('greeting','no_answer','recording','farewell')){
 $path=Join-Path $root ($role+'.wav');$w=[IO.BinaryWriter]::new([IO.File]::Create($path));$hz=if($role -eq 'recording'){880}else{660}
 try{$w.Write([Text.Encoding]::ASCII.GetBytes('RIFF'));$w.Write([int]8036);$w.Write([Text.Encoding]::ASCII.GetBytes('WAVEfmt '));$w.Write([int]16);$w.Write([int16]1);$w.Write([int16]1);$w.Write([int]8000);$w.Write([int]16000);$w.Write([int16]2);$w.Write([int16]16);$w.Write([Text.Encoding]::ASCII.GetBytes('data'));$w.Write([int]8000);for($i=0;$i -lt 4000;$i++){$w.Write([int16](6000*[Math]::Sin(2*[Math]::PI*$hz*$i/8000)))}}finally{$w.Dispose()}
 if($role -ne 'greeting'){$audio|Add-Member $role ([pscustomobject]@{file=$role+'.wav';sha256=(Get-FileHash $path).Hash.ToLowerInvariant()})}
}
$config=[pscustomobject]@{type='office_telephony_configuration';schema_version=1;extensions=@([pscustomobject]@{number='1001'},[pscustomobject]@{number='1002'});ivr=[pscustomobject]@{enabled=$true;timeout_seconds=8;retries=2;operator_number='1001';choices=@([pscustomobject]@{digit='2';number='1002'});audio_file='greeting.wav';no_input_action='repeat';no_input_number=$null};call_flow=[pscustomobject]@{ring_seconds=5;unavailable_action='voicemail';operator_number='1001';voicemail_key='1';operator_key='0';menu_timeout=8;message_seconds=15;audio=$audio}}
Import-PbxOfficeConfiguration -Root $root -Configuration $config -SourceDirectory $root;Set-PbxModemGateway -Root $root -Destination '9197';$state=Read-PbxLabState $root;$bridge=$null
try{
 & (Join-Path $pbx 'Start-PbxLab.ps1') -LabRoot $root -EngineDirectory $EngineDirectory -NoBrowser -HideConsole
 $sip=[OfficeAutomation.Telephony.Bridge.LocalSipAudioEndpoint]::new('127.0.0.1',$state.sip_port,'office_modem',$state.modem_gateway.password,'9197',$true)
 $control=[OfficeAutomation.Telephony.Bridge.GreetingCallControl]::new($state.esl_port,$state.esl_secret)
 $bridge=[OfficeAutomation.Telephony.Bridge.ModemGreetingBridge]::new($sip,$control,$state.ivr.prompt_path);$bridge.Open([Threading.CancellationToken]::None);$probe=$control.GetType().GetMethod('Api',([Reflection.BindingFlags]::NonPublic -bor [Reflection.BindingFlags]::Instance));$bridge.ReceiveDigit('2')
 $clock=[Diagnostics.Stopwatch]::StartNew();$frame=0;$selected=$false;$stopped=$false;$recordAt=$null;$nextCheck=0;$matched=0
 while(-not $bridge.Ended -and $clock.ElapsedMilliseconds -lt 22000){
  if($clock.ElapsedMilliseconds -lt $frame*20){Start-Sleep -Milliseconds 1;continue}
  if($bridge.NeedsDuplex){$bridge.BeginDuplex()}
  if($bridge.DuplexReady){$bridge.ReceiveAudio([byte[]](100)*160)}
  $bytes=$bridge.TransmitAudio(160)
  if($selected){$real=0.0;$imag=0.0;$energy=0.0;for($i=0;$i -lt 160;$i++){$v=[OfficeAutomation.Telephony.Diagnostics.VoiceCodec]::DecodeMuLaw($bytes[$i]);$phase=2*[Math]::PI*880*$i/8000;$real+=$v*[Math]::Cos($phase);$imag+=$v*[Math]::Sin($phase);$energy+=[double]$v*$v};if($energy -gt 160000 -and 2*($real*$real+$imag*$imag)/(160*$energy) -gt 0.65){$matched++}}
  if($clock.ElapsedMilliseconds -ge $nextCheck){$nextCheck=$clock.ElapsedMilliseconds+250;$app=$probe.Invoke($control,@('uuid_getvar '+$sip.GreetingChannel+' current_application'));$context=$probe.Invoke($control,@('uuid_getvar '+$sip.GreetingChannel+' current_application_data'));if(-not $selected -and $app.Trim() -eq 'ivr' -and $context.Trim() -eq 'office_unavailable_menu'){$bridge.ReceiveDigit('1');$selected=$true};if($app.Trim() -eq 'record' -and $null -eq $recordAt){$recordAt=$clock.ElapsedMilliseconds};if(-not $stopped -and $null -ne $recordAt -and $clock.ElapsedMilliseconds-$recordAt -ge 2400){$bridge.ReceiveDigit('#');$stopped=$true}}
  $frame++
 }
 $files=@(Get-ChildItem (Join-Path $root 'recordings') -Filter 'voicemail-*.wav')
 if($LegacyHopBudget){if(-not $selected -or $files.Count){throw 'Legacy hop limit not reproduced'};Write-Output 'PASS: actual local-greeting modem SIP path reproduces missing recording with legacy hop limit5';return}
 if(-not $selected -or -not $stopped -or $matched -lt 5 -or $files.Count -ne 1 -or $files[0].Length -lt 32044 -or -not $bridge.Ended){throw ('Full modem mailbox failed: selected='+$selected+' stop='+$stopped+' promptFrames='+$matched+' files='+$files.Count+' root='+$root)}
 Write-Output 'PASS: actual modem SIP/local greeting, hardware key2 then key1, selected recording prompt, private WAV and hardware # completion; no serial port opened.'
}finally{if($bridge){$bridge.Dispose()};& (Join-Path $pbx 'Stop-PbxLab.ps1') -LabRoot $root}
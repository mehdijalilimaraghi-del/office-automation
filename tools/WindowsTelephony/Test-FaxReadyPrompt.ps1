#requires -Version 5.1
param([Parameter(Mandatory=$true)][string]$EngineDirectory,[switch]$Automatic,[string]$RuntimeDirectory)
$ErrorActionPreference='Stop'
if(-not $RuntimeDirectory){$RuntimeDirectory=$PSScriptRoot}
$pbx=if(Test-Path (Join-Path $RuntimeDirectory 'PbxLab.psm1')){$RuntimeDirectory}else{Join-Path $RuntimeDirectory 'PbxLab'}
Import-Module (Join-Path $pbx 'PbxLab.psm1') -Force -DisableNameChecking
Add-Type -Path @((Join-Path $RuntimeDirectory 'VoiceDiagnostics.cs'),(Join-Path $RuntimeDirectory 'LocalSipAudioEndpoint.cs'),(Join-Path $RuntimeDirectory 'OutboundPbxControl.cs'),(Join-Path $PSScriptRoot 'FaxTone.Tests.cs'))
$root=Join-Path $env:TEMP ('office-fax-ready-'+[guid]::NewGuid().ToString('N'))
$null=New-PbxLabProfile -Root $root -BindAddress '127.0.0.1' -SipPort 15660
$wave=Join-Path $root 'fax_ready.wav';$writer=[IO.BinaryWriter]::new([IO.File]::Create($wave))
try{
 $writer.Write([Text.Encoding]::ASCII.GetBytes('RIFF'));$writer.Write([int]32036);$writer.Write([Text.Encoding]::ASCII.GetBytes('WAVEfmt '));$writer.Write([int]16);$writer.Write([int16]1);$writer.Write([int16]1);$writer.Write([int]8000);$writer.Write([int]16000);$writer.Write([int16]2);$writer.Write([int16]16);$writer.Write([Text.Encoding]::ASCII.GetBytes('data'));$writer.Write([int]32000)
 for($i=0;$i -lt 16000;$i++){$writer.Write([int16](6000*[Math]::Sin(2*[Math]::PI*440*$i/8000)))}
}finally{$writer.Dispose()}
$configuration=[pscustomobject]@{type='office_telephony_configuration';schema_version=1;extensions=@([pscustomobject]@{number='1001'},[pscustomobject]@{number='1002'});ivr=[pscustomobject]@{enabled=$false;timeout_seconds=8;retries=2;operator_number=$null;choices=@();audio_file=$null};fax=[pscustomobject]@{enabled=$true;number='9195';auto_detect=[bool]$Automatic;ident='';header='Office Automation';max_seconds=60};call_flow=[pscustomobject]@{ring_seconds=30;unavailable_action='hangup';operator_number=$null;voicemail_key='1';operator_key='0';menu_timeout=8;message_seconds=120;audio=[pscustomobject]@{fax_ready=[pscustomobject]@{file='fax_ready.wav';sha256=(Get-FileHash $wave).Hash.ToLowerInvariant()}}}}
Import-PbxOfficeConfiguration -Root $root -Configuration $configuration -SourceDirectory $root
Set-PbxModemGateway -Root $root -Destination $(if($Automatic){'1002'}else{'9195'})
$state=Read-PbxLabState $root;$sip=$null;$control=$null;$observer=$null
try{
 & (Join-Path $pbx 'Start-PbxLab.ps1') -LabRoot $root -EngineDirectory $EngineDirectory -NoBrowser -HideConsole
 $sip=[OfficeAutomation.Telephony.Bridge.LocalSipAudioEndpoint]::new('127.0.0.1',$state.sip_port,'office_modem',$state.modem_gateway.password,$state.modem_gateway.destination);$sip.Open([Threading.CancellationToken]::None)
 $control=[OfficeAutomation.Telephony.Bridge.OutboundPbxControl]::new($state.esl_port,$state.esl_secret,[string[]]@())
 $probe=[FaxDetectorProbe]::new();$observer=[OfficeAutomation.Telephony.Bridge.GatewayFaxMediaObserver]::new($state.esl_port,$state.esl_secret,$sip,$probe)
 $watch=[Diagnostics.Stopwatch]::StartNew();$frame=0;$heard=0;$fax=$false;$voiceBeforeFax=$false
 while($watch.Elapsed.TotalSeconds -lt 14 -and -not $sip.Ended){
  if($watch.ElapsedMilliseconds -lt $frame*20){Start-Sleep -Milliseconds 1;continue}
  $input=if($Automatic){[FaxDetectorProbe]::Cng($frame)}else{[byte[]](0..159|ForEach-Object {[byte]255})}
  $sip.ReceiveAudio($input);$audio=$sip.TransmitAudio(160)
  $fax=$probe.Enabled
  if(-not $Automatic -and -not $fax){foreach($sample in $audio){if([Math]::Abs([OfficeAutomation.Telephony.Diagnostics.VoiceCodec]::DecodeMuLaw($sample)) -gt 1000){$heard++}};if($heard -gt 400){$voiceBeforeFax=$true}}
  if($fax){break};$frame++
 }
 if(-not $fax){throw ('Fax mode not reached; diagnostics: '+$root)}
 if(-not $control.GatewayIsFax([guid]$sip.GreetingChannel,$sip.DialogCallId,[Threading.CancellationToken]::None)){throw 'Fax transition was not bound to this dialog'}
 # Test-only inspection of a fixed variable on our authenticated synthetic dialog.
 $read=$control.GetType().GetMethod('Variable',[Reflection.BindingFlags]'Instance,NonPublic')
 $played=[string]$read.Invoke($control,@([guid]$sip.GreetingChannel,'office_fax_prompt_played'))
 if($Automatic){if($played.Trim() -eq 'true'){throw 'CNG detection played the manual instruction'}}
 else{if(-not $voiceBeforeFax -or $played.Trim() -ne 'true'){throw 'Manual fax did not play audible instruction before fax mode'}}
 Write-Output ('PASS: '+$(if($Automatic){'automatic CNG skips instruction'}else{'manual selection plays audible instruction before fax media'})+'; no modem or external call.')
}finally{if($observer){$observer.Dispose()};if($control){$control.Dispose()};if($sip){$sip.Dispose()};if(Test-Path (Join-Path $root 'lab-session.json')){& (Join-Path $pbx 'Stop-PbxLab.ps1') -LabRoot $root}}

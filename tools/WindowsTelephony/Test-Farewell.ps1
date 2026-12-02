#requires -Version 5.1
param([Parameter(Mandatory=$true)][string]$EngineDirectory,[switch]$Internal,[switch]$LegacyProfile,[ValidateSet('single','sequential','queue')][string]$Strategy='single',[string]$RuntimeDirectory)
$ErrorActionPreference='Stop'
if(-not $RuntimeDirectory){$RuntimeDirectory=$PSScriptRoot}
$pbx=if(Test-Path -LiteralPath (Join-Path $RuntimeDirectory 'PbxLab.psm1')){$RuntimeDirectory}else{Join-Path $RuntimeDirectory 'PbxLab'}
Import-Module (Join-Path $pbx 'PbxLab.psm1') -Force -DisableNameChecking
Add-Type -Path @((Join-Path $RuntimeDirectory 'VoiceDiagnostics.cs'),(Join-Path $RuntimeDirectory 'LocalSipAudioEndpoint.cs'),(Join-Path $PSScriptRoot 'PbxLab/tests/NativeSipSmoke.cs'))
$root=Join-Path $env:TEMP ('office-farewell-'+[guid]::NewGuid().ToString('N'));$null=New-PbxLabProfile -Root $root -BindAddress '127.0.0.1' -SipPort 15660
$path=Join-Path $root 'farewell.wav';$w=[IO.BinaryWriter]::new([IO.File]::Create($path))
try{$w.Write([Text.Encoding]::ASCII.GetBytes('RIFF'));$w.Write([int]24036);$w.Write([Text.Encoding]::ASCII.GetBytes('WAVEfmt '));$w.Write([int]16);$w.Write([int16]1);$w.Write([int16]1);$w.Write([int]8000);$w.Write([int]16000);$w.Write([int16]2);$w.Write([int16]16);$w.Write([Text.Encoding]::ASCII.GetBytes('data'));$w.Write([int]24000);for($i=0;$i -lt 12000;$i++){$w.Write([int16](6000*[Math]::Sin(2*[Math]::PI*880*$i/8000)))}}finally{$w.Dispose()}
$config=[pscustomobject]@{type='office_telephony_configuration';schema_version=1;extensions=@([pscustomobject]@{number='1001'},[pscustomobject]@{number='1002'});ivr=[pscustomobject]@{enabled=$false;timeout_seconds=8;retries=2;operator_number=$null;choices=@();audio_file=$null};call_flow=[pscustomobject]@{ring_seconds=5;unavailable_action='hangup';operator_number=$null;voicemail_key='1';operator_key='0';menu_timeout=8;message_seconds=10;audio=[pscustomobject]@{farewell=[pscustomobject]@{file='farewell.wav';sha256=(Get-FileHash $path).Hash.ToLowerInvariant()}}}}
if($Strategy -ne 'single'){$config.extensions+= [pscustomobject]@{number='3000';ring_strategy=$Strategy;ring_members=@('1002');queue_wait_seconds=15}}
$destination=if($Strategy -eq 'single'){'1002'}else{'3000'}
Import-PbxOfficeConfiguration -Root $root -Configuration $config -SourceDirectory $root
Set-PbxModemGateway -Root $root -Destination $destination;$state=Read-PbxLabState $root;$sip=$null;$ready=[Threading.ManualResetEventSlim]::new()
if($LegacyProfile){
 $xmlPath=Join-Path $root 'conf/freeswitch.xml';$xml=[Xml.XmlDocument]::new();$xml.PreserveWhitespace=$true;$xml.XmlResolver=$null;$xml.Load($xmlPath)
 $context=$xml.SelectSingleNode('//context[@name="office_post_call"]');[void]$context.ParentNode.RemoveChild($context)
 foreach($action in @($xml.SelectNodes('//action[@application="transfer" and contains(@data,"office_post_call")]'))){[void]$action.ParentNode.RemoveChild($action)}
 foreach($action in $xml.SelectNodes('//action[@data="hangup_after_bridge=false"]')){$action.SetAttribute('data','hangup_after_bridge=true')}
 [IO.File]::WriteAllText($xmlPath,$xml.OuterXml,[Text.UTF8Encoding]::new($false))
}
try{
 & (Join-Path $pbx 'Start-PbxLab.ps1') -LabRoot $root -EngineDirectory $EngineDirectory -NoBrowser -HideConsole
 $receiver=[NativeSipSmoke]::ReceiveGatewayEnding($state.sip_port,'1002',$state.accounts[1].password,$ready)
 if(-not $ready.Wait(5000)){throw 'Recipient did not register'}
 $user=if($Internal){'1001'}else{'office_modem'};$password=if($Internal){$state.accounts[0].password}else{$state.modem_gateway.password}
 $sip=[OfficeAutomation.Telephony.Bridge.LocalSipAudioEndpoint]::new('127.0.0.1',$state.sip_port,$user,$password,$destination);$sip.Open([Threading.CancellationToken]::None)
 $clock=[Diagnostics.Stopwatch]::StartNew();$frame=0;$matched=0
 while(-not $sip.Ended -and $clock.ElapsedMilliseconds -lt 12000){
  if($clock.ElapsedMilliseconds -lt $frame*20){Start-Sleep -Milliseconds 1;continue}
  $sip.ReceiveAudio([byte[]](255)*160);$bytes=$sip.TransmitAudio(160);$real=0.0;$imaginary=0.0;$energy=0.0
  for($i=0;$i -lt 160;$i++){$v=[OfficeAutomation.Telephony.Diagnostics.VoiceCodec]::DecodeMuLaw($bytes[$i]);$phase=2*[Math]::PI*880*$i/8000;$real+=$v*[Math]::Cos($phase);$imaginary+=$v*[Math]::Sin($phase);$energy+=[double]$v*$v}
  if($energy -gt 160000 -and 2*($real*$real+$imaginary*$imaginary)/(160*$energy) -gt 0.65){$matched++};$frame++
 }
 if(-not $receiver.Wait(5000) -or -not $receiver.Result){throw 'Recipient hangup failed'}
 if(-not $sip.Ended){throw 'Caller not released after farewell'}
 if($Internal -and $matched -gt 0){throw 'External farewell leaked into internal call'}
 if(-not $Internal -and $matched -lt 20){throw ('Farewell not heard after recipient hangup; packets='+$matched+'; root='+$root)}
 Write-Output ('PASS: recipient hangup, '+$matched+' selected farewell frames, '+$(if($Internal){'internal call unchanged'}else{'external caller heard farewell before release'}))
}finally{if($sip){$sip.Dispose()};$ready.Dispose();& (Join-Path $pbx 'Stop-PbxLab.ps1') -LabRoot $root}
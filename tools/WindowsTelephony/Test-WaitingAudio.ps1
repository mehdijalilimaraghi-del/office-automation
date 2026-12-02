#requires -Version 5.1
param([Parameter(Mandatory=$true)][string]$EngineDirectory,[switch]$SilentEarlyMedia,[switch]$Group,[string]$RuntimeDirectory,[switch]$LegacyProfile)
$ErrorActionPreference='Stop'
if(-not $RuntimeDirectory){$RuntimeDirectory=$PSScriptRoot}
$pbx=if(Test-Path (Join-Path $RuntimeDirectory 'PbxLab.psm1')){$RuntimeDirectory}else{Join-Path $RuntimeDirectory 'PbxLab'}
Import-Module (Join-Path $pbx 'PbxLab.psm1') -Force -DisableNameChecking
Add-Type -Path (Join-Path $PSScriptRoot 'PbxLab/tests/NativeSipSmoke.cs')
$root=Join-Path $env:TEMP ('office-waiting-audio-'+[guid]::NewGuid().ToString('N'))
$null=New-PbxLabProfile -Root $root -BindAddress '127.0.0.1' -SipPort 15660
foreach($entry in @(@('greeting',660),@('waiting',880))){
 $writer=[IO.BinaryWriter]::new([IO.File]::Create((Join-Path $root ($entry[0]+'.wav'))))
 try{
  $writer.Write([Text.Encoding]::ASCII.GetBytes('RIFF'));$writer.Write([int]32036);$writer.Write([Text.Encoding]::ASCII.GetBytes('WAVEfmt '));$writer.Write([int]16);$writer.Write([int16]1);$writer.Write([int16]1);$writer.Write([int]8000);$writer.Write([int]16000);$writer.Write([int16]2);$writer.Write([int16]16);$writer.Write([Text.Encoding]::ASCII.GetBytes('data'));$writer.Write([int]32000)
  for($i=0;$i -lt 16000;$i++){$writer.Write([int16](6000*[Math]::Sin(2*[Math]::PI*$entry[1]*$i/8000)))}
 }finally{$writer.Dispose()}
}
$configuration=[pscustomobject]@{type='office_telephony_configuration';schema_version=1;extensions=@([pscustomobject]@{number='1001'},[pscustomobject]@{number='1002'});ivr=[pscustomobject]@{enabled=$true;timeout_seconds=3;retries=2;operator_number='1001';choices=@();audio_file='greeting.wav';no_input_action='transfer';no_input_number='1002'};call_flow=[pscustomobject]@{ring_seconds=30;unavailable_action='hangup';operator_number=$null;voicemail_key='1';operator_key='0';menu_timeout=8;message_seconds=120;audio=[pscustomobject]@{waiting=[pscustomobject]@{file='waiting.wav';sha256=(Get-FileHash (Join-Path $root 'waiting.wav')).Hash.ToLowerInvariant()}}}}
Import-PbxOfficeConfiguration -Root $root -Configuration $configuration -SourceDirectory $root
if($Group){
 $configuration.extensions+=([pscustomobject]@{number='3000';ring_strategy='simultaneous';ring_members=@('1002')})
 $configuration.ivr.no_input_number='3000'
 Import-PbxOfficeConfiguration -Root $root -Configuration $configuration -SourceDirectory $root
}
if($LegacyProfile){
 $path=Join-Path $root 'conf/freeswitch.xml'
 $xml=[Xml.XmlDocument]::new();$xml.PreserveWhitespace=$true;$xml.XmlResolver=$null;$xml.Load($path)
 foreach($condition in $xml.SelectNodes('//extension[@name="known_extensions" or starts-with(@name,"ring_group_")]/condition')){
  foreach($action in @($condition.SelectNodes('action[starts-with(@data,"ringback=") or starts-with(@data,"ignore_early_media=")]'))){[void]$condition.RemoveChild($action)}
 }
 [IO.File]::WriteAllText($path,$xml.OuterXml,[Text.UTF8Encoding]::new($false))
}
$state=Read-PbxLabState $root
try{
 & (Join-Path $pbx 'Start-PbxLab.ps1') -LabRoot $root -EngineDirectory $EngineDirectory -NoBrowser -HideConsole
 [void][NativeSipSmoke]::RunNoInput($state.sip_port,$state.accounts[0].password,$state.accounts[1].password,$false,880,[bool]$SilentEarlyMedia)
 Write-Output ('PASS: selected waiting WAV frequency, distinct from greeting/default ringing, heard after IVR; '+$(if($Group){'unit group; '}else{''})+$(if($SilentEarlyMedia){'183 with silent RTP'}else{'180 Ringing'})+'; no modem or external call.')
}finally{if(Test-Path (Join-Path $root 'lab-session.json')){& (Join-Path $pbx 'Stop-PbxLab.ps1') -LabRoot $root}}

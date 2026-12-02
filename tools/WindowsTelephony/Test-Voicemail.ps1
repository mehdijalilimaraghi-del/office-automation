#requires -Version 5.1
param([Parameter(Mandatory=$true)][string]$EngineDirectory,[switch]$HangupOnly,[switch]$Farewell)
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'PbxLab/PbxLab.psm1') -Force -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyHistory.psm1') -Force -DisableNameChecking
Add-Type -Path (Join-Path $PSScriptRoot 'PbxLab/tests/NativeSipSmoke.cs')
$root=Join-Path $env:TEMP ('office mailbox-'+[guid]::NewGuid().ToString('N'))
$state=New-PbxLabProfile -Root $root -BindAddress '127.0.0.1' -SipPort 15660
$path=Join-Path $root 'no_answer.wav';$writer=[IO.BinaryWriter]::new([IO.File]::Create($path))
try{$writer.Write([Text.Encoding]::ASCII.GetBytes('RIFF'));$writer.Write([int]3236);$writer.Write([Text.Encoding]::ASCII.GetBytes('WAVEfmt '));$writer.Write([int]16);$writer.Write([int16]1);$writer.Write([int16]1);$writer.Write([int]8000);$writer.Write([int]16000);$writer.Write([int16]2);$writer.Write([int16]16);$writer.Write([Text.Encoding]::ASCII.GetBytes('data'));$writer.Write([int]3200);for($i=0;$i -lt 1600;$i++){$writer.Write([int16](3000*[Math]::Sin(2*[Math]::PI*660*$i/8000)))}}finally{$writer.Dispose()}
Copy-Item -LiteralPath $path -Destination (Join-Path $root 'recording.wav');$hash=(Get-FileHash $path).Hash.ToLowerInvariant()
$configuration=[pscustomobject]@{type='office_telephony_configuration';schema_version=1;extensions=@([pscustomobject]@{number='1001'},[pscustomobject]@{number='1002'});ivr=[pscustomobject]@{enabled=$false;timeout_seconds=8;retries=2;operator_number=$null;choices=@();audio_file=$null};call_flow=[pscustomobject]@{ring_seconds=5;unavailable_action='voicemail';operator_number='1001';voicemail_key='1';operator_key='0';menu_timeout=8;message_seconds=10;audio=[pscustomobject]@{no_answer=[pscustomobject]@{file='no_answer.wav';sha256=$hash};recording=[pscustomobject]@{file='recording.wav';sha256=$hash}}}}
if($Farewell){
 $bytes=[IO.File]::ReadAllBytes($path)
 for($i=0;$i -lt 1600;$i++){[BitConverter]::GetBytes([int16](6000*[Math]::Sin(2*[Math]::PI*880*$i/8000))).CopyTo($bytes,44+$i*2)}
 $last=Join-Path $root 'farewell.wav';[IO.File]::WriteAllBytes($last,$bytes)
 $configuration.call_flow.audio|Add-Member farewell ([pscustomobject]@{file='farewell.wav';sha256=(Get-FileHash $last).Hash.ToLowerInvariant()})
}
try{
 if($HangupOnly){$configuration.call_flow.unavailable_action='hangup'}
 Import-PbxOfficeConfiguration -Root $root -Configuration $configuration -SourceDirectory $root -Revision ('a'*64)
 $state=Read-PbxLabState $root
 & (Join-Path $PSScriptRoot 'PbxLab/Start-PbxLab.ps1') -LabRoot $root -EngineDirectory $EngineDirectory -NoBrowser -HideConsole
 [NativeSipSmoke]::RunMailbox($state.sip_port,'1001',$state.accounts[0].password,'1002',$false)
 if(@(Get-ChildItem -LiteralPath (Join-Path $root 'recordings') -Filter 'voicemail-*.wav').Count){throw 'Recording started before explicit choice'}
 if($HangupOnly){Write-Output 'PASS: native no-answer announcement before hangup, audible RTP and no implicit recording.';return}
 [NativeSipSmoke]::RunMailbox($state.sip_port,'1001',$state.accounts[0].password,'1002',$true,$true,$(if($Farewell){880}else{0}))
 $files=@(Get-ChildItem -LiteralPath (Join-Path $root 'recordings') -Filter 'voicemail-*.wav')
 if($files.Count -ne 1 -or $files[0].Length -lt 32044){throw 'Selected voicemail was not recorded as usable WAV'}
 $watch=[Diagnostics.Stopwatch]::StartNew();$records=@()
 while($watch.ElapsedMilliseconds -lt 5000){$null=Import-TelephonyCallHistory -LabRoot $root;$records=@(Get-TelephonyCallHistory -LabRoot $root);if($records.Count -eq 2){break};Start-Sleep -Milliseconds 100}
 $messages=@($records|Where-Object result -eq 'voicemail')
 if($records.Count -ne 2 -or $messages.Count -ne 1 -or -not $messages[0].caller_selected_voicemail -or $messages[0].voicemail_seconds -lt 2){throw 'Completed native voicemail was not captured durably'}
 $delivery=Sync-TelephonyCallHistory -LabRoot $root -Deliver {param($event,$AudioPath)
  if($event.result -eq 'voicemail' -and (-not $AudioPath -or -not(Test-Path -LiteralPath $AudioPath))){throw 'Durable message file missing from delivery'}
  [pscustomobject]@{external_id=$event.external_id;record_id=42;delivered=$true}
 }
 if($delivery.delivered -ne 2 -or $delivery.failed){throw 'Native call/message delivery acknowledgement failed'}
 if(-not(Test-Path -LiteralPath (Join-Path $root ('storage/calls/'+$messages[0].audio_file)))){throw 'Delivery deleted local voicemail'}
 Write-Output 'PASS: no recording without choice, explicit selection creates a private usable message and # finishes recording.'
}finally{& (Join-Path $PSScriptRoot 'PbxLab/Stop-PbxLab.ps1') -LabRoot $root}

#requires -Version 5.1
$ErrorActionPreference='Stop'
Add-Type -Path @((Join-Path $PSScriptRoot 'VoiceDiagnostics.cs'),(Join-Path $PSScriptRoot 'LocalSipAudioEndpoint.cs'),(Join-Path $PSScriptRoot 'OutboundPbxControl.cs'))
$keys='123456789*0#';$low=@(697,770,852,941);$high=@(1209,1336,1477)
$audio=[OfficeAutomation.Telephony.Bridge.OutgoingFaxAudioEndpoint]::BuildExtensionAudio($keys,1)
if($audio.Length -ne (8000+12*1760+4000)){throw 'Keypad duration mismatch'}
foreach($i in 0..7999){if($audio[$i] -ne 255){throw 'Initial delay is not silence'}}
function Energy($Samples,$Offset,$Frequency){
 $real=0.0;$imaginary=0.0
 for($i=80;$i -lt 880;$i++){
  $sample=[OfficeAutomation.Telephony.Diagnostics.VoiceCodec]::DecodeMuLaw($Samples[$Offset+$i]);$phase=2*[Math]::PI*$Frequency*$i/8000
  $real+=$sample*[Math]::Cos($phase);$imaginary+=$sample*[Math]::Sin($phase)
 }
 return $real*$real+$imaginary*$imaginary
}
foreach($key in 0..11){
 $offset=8000+$key*1760
 $lo=@($low|ForEach-Object {@{frequency=$_;energy=(Energy $audio $offset $_)}}|Sort-Object -Property @{Expression={[double]$_.energy}} -Descending)[0].frequency
 $hi=@($high|ForEach-Object {@{frequency=$_;energy=(Energy $audio $offset $_)}}|Sort-Object -Property @{Expression={[double]$_.energy}} -Descending)[0].frequency
 if($lo -ne $low[[int][Math]::Floor($key/3)] -or $hi -ne $high[$key%3]){throw ("Wrong DTMF frequency pair: key={0}, lo={1}, hi={2}" -f $key,$lo,$hi)}
 if(@($audio[($offset+960)..($offset+1759)]|Where-Object {$_ -ne 255}).Count){throw 'Keypad gap is not silence'}
}
foreach($invalid in @('12;ATH','123,4',"12`n3",('1'*21))){$rejected=$false;try{[void][OfficeAutomation.Telephony.Bridge.OutgoingFaxAudioEndpoint]::BuildExtensionAudio($invalid,5)}catch{$rejected=$true};if(-not $rejected){throw 'Invalid extension accepted'}}
if([OfficeAutomation.Telephony.Bridge.OutgoingFaxAudioEndpoint]::BuildExtensionAudio('',5).Length){throw 'Direct dialing changed'}
'PASS: exact 8kHz mu-law DTMF pairs for all 12 keys, bounded delay, gaps, direct-number compatibility and injection rejection; no hardware call.'

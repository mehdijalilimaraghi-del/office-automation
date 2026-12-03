#requires -Version 5.1
$ErrorActionPreference='Stop'
Add-Type -Path (Join-Path $PSScriptRoot 'VoiceDiagnostics.cs')
foreach($mode in @('busy','speech','continuous','ringing','short','silence')){
 $detector=[OfficeAutomation.Telephony.Diagnostics.RemoteBusyDetector]::new()
 for($frame=0;$frame -lt 240;$frame++){$bytes=[byte[]]::new(160);for($i=0;$i -lt 160;$i++){$t=($frame*160+$i)/8000.0;$on=switch($mode){busy {($frame%50) -lt 25};ringing {($frame%200) -lt 50};short {($frame%10) -lt 5};silence {$false};default {$true}};$v=if($on){if($mode -eq 'speech'){2000*[Math]::Sin(2*[Math]::PI*425*$t)+1700*[Math]::Sin(2*[Math]::PI*850*$t)}else{6000*[Math]::Sin(2*[Math]::PI*425*$t)}}else{0};$bytes[$i]=[OfficeAutomation.Telephony.Diagnostics.VoiceCodec]::EncodeMuLaw([int16]$v)};$detector.Feed($bytes);if($detector.Detected){break}}
 if(($mode -eq 'busy') -ne $detector.Detected){throw ('Incorrect detection: '+$mode)}
 if($mode -eq 'busy' -and ($frame -lt 145 -or $frame -gt 160)){throw 'Busy detection cadence threshold incorrect'}
}
Write-Output 'PASS: repeated received busy cadence detected in about3seconds; continuous tone, speech harmonics, ringing, short bursts and silence do not end calls.'
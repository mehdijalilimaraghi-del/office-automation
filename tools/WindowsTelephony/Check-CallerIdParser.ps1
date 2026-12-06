#requires -Version 5.1
param([string]$Port,[switch]$SelfTest,[switch]$DataOnly)
$ErrorActionPreference='Stop'
$decoderPath=Join-Path $PSScriptRoot 'CallerIdParser-Diagnostics.cs'
if(-not(Test-Path -LiteralPath $decoderPath)){$decoderPath=Join-Path $PSScriptRoot 'VoiceDiagnostics.cs'}
Add-Type -Path $decoderPath
$decoderHash=(Get-FileHash -LiteralPath $decoderPath -Algorithm SHA256).Hash
function New-Observation { return [ordered]@{ring_count=0;number_record_seen=$false;valid_number_seen=$false;number_after_ring_ms=$null;date_seen=$false;time_seen=$false;name_seen=$false;other_lines=0} }
function Observe-Line($State,[string]$Line,[long]$AfterRing) {
 if($Line -match '^\s*RING\s*$'){$State.ring_count++;return}
 $m=[regex]::Match($Line,'^\s*(NMBR|NUMBER|NAME|DATE|TIME)\s*[:=]\s*(.*?)\s*$',[Text.RegularExpressions.RegexOptions]::IgnoreCase)
 if(-not $m.Success){if($Line.Trim()){$State.other_lines++};return}
 switch($m.Groups[1].Value.ToUpperInvariant()) {
  {$_ -in @('NMBR','NUMBER')} {$State.number_record_seen=$true;$State.valid_number_seen=($m.Groups[2].Value -match '^\+?[0-9]{3,20}$');if($null -eq $State.number_after_ring_ms){$State.number_after_ring_ms=$AfterRing}}
  'NAME' {$State.name_seen=$true}
  'DATE' {$State.date_seen=$true}
  'TIME' {$State.time_seen=$true}
 }
}
if($SelfTest){
 $native=[OfficeAutomation.Telephony.Diagnostics.CallerIdDetector]::new()
 foreach($b in [Text.Encoding]::ASCII.GetBytes("NMBR=02112345678`r`n")){$native.Feed($b)}
 if(-not $native.Complete -or -not $native.Number){throw 'Native parser fixture failed'}
 $s=New-Observation;Observe-Line $s 'RING' 0;Observe-Line $s 'NMBR = 02112345678' 8000;Observe-Line $s 'NAME = Private fixture' 8001
 if(-not $s.valid_number_seen -or $s.number_after_ring_ms -ne 8000 -or $s.ring_count -ne 1){throw 'Observation failed'}
 $json=$s|ConvertTo-Json;if($json.Contains('02112345678') -or $json.Contains('Private fixture')){throw 'Private data retained'}
 $s=New-Observation;Observe-Line $s 'NMBR=P' 5;if(-not $s.number_record_seen -or $s.valid_number_seen){throw 'Withheld number fabricated'}
 Observe-Line $s 'NMBR=123;ATZ' 6;if($s.valid_number_seen){throw 'Invalid number accepted'}
 'PASS: late/formatted/withheld/invalid metadata and no caller content retained.';exit 0
}
$serial=$null;$originalClass=$null;$originalCid=$null;$changed=$false
$report=[ordered]@{schema_version=1;computer=$env:COMPUTERNAME;started_utc=[DateTime]::UtcNow.ToString('o');audio_recorded=$false;caller_content_recorded=$false;parser_source_sha256=$decoderHash;observations=@();restored=$false;last_command=$null;error_code=$null}
function Send-Command([string]$Command){
 $report.last_command=$Command;$serial.Write($Command+[char]13);$watch=[Diagnostics.Stopwatch]::StartNew();$reply=''
 while($watch.ElapsedMilliseconds -lt 2500){$reply+=$serial.ReadExisting();if($reply.Length -gt 8192){throw 'reply_limit'};if($reply -match '(?m)^\s*(OK|ERROR)\s*$'){break};Start-Sleep -Milliseconds 10}
 if($reply -notmatch '(?m)^\s*OK\s*$' -or $reply -match '(?m)^\s*ERROR\s*$'){throw 'command_rejected'};return $reply
}
function Read-Setting([string]$Name){
 $reply=Send-Command $(if($Name -eq 'S0'){'ATS0?'}else{'AT+'+$Name+'?'});$lines=@($reply -split '[\r\n]+'|ForEach-Object {($_ -replace ('^\s*\+'+$Name+'\s*:\s*'),'').Trim()}|Where-Object {$_ -match '^[0-9]+$'})
 if($lines.Count -ne 1){throw 'setting_not_confirmed'};return $lines[0]
}
try {
 if(-not $Port){$reports=Join-Path $env:LOCALAPPDATA 'OfficeAutomation/Telephony/PbxLab/calls';$last=Get-ChildItem -LiteralPath $reports -Filter 'modem-bridge-result-*.json'|Sort-Object LastWriteTime -Descending|Select-Object -First 1;if(-not $last){throw 'port_not_found'};$Port=([IO.File]::ReadAllText($last.FullName)|ConvertFrom-Json).port}
 if($Port -notmatch '^COM[1-9][0-9]{0,4}$'){throw 'invalid_port'}
 Write-Host 'Finish calls and stop telephone answering before running this check.'
 [void](Read-Host 'Press Enter when answering is stopped')
 $serial=New-Object IO.Ports.SerialPort($Port,115200,[IO.Ports.Parity]::None,8,[IO.Ports.StopBits]::One)
 $serial.ReadTimeout=1000;$serial.WriteTimeout=1500;$serial.DtrEnable=$true;$serial.RtsEnable=$true;$serial.Open()
 $originalClass=Read-Setting 'FCLASS';$originalCid=Read-Setting 'VCID';if([int](Read-Setting 'S0') -ne 0){throw 'auto_answer_enabled'}
 if($originalClass -notin @('0','8') -or $originalCid -notin @('0','1','2')){throw 'unsupported_original_setting'}
 foreach($mode in $(if($DataOnly){@('0')}else{@('0','8')})){
  $changed=$true;$null=Send-Command ('AT+FCLASS='+$mode);$null=Send-Command 'AT+VCID=1'
  if((Read-Setting 'VCID') -ne '1'){throw 'caller_mode_not_confirmed'}
  $native=[OfficeAutomation.Telephony.Diagnostics.CallerIdDetector]::new();$confirmedClass=Read-Setting 'FCLASS';
  $state=New-Observation;$clock=[Diagnostics.Stopwatch]::StartNew();$firstRing=$null;$buffer='';$overflow=$false;$dle=$false
  Write-Host ('READY - phase '+$(if($mode -eq '0'){'1: DATA'}else{'2: VOICE'})+'. Call the modem line now. This check will NOT answer.') -ForegroundColor Green
  while($clock.ElapsedMilliseconds -lt 90000){
   if($null -ne $firstRing -and $clock.ElapsedMilliseconds-$firstRing -ge 16000){break}
   if($serial.BytesToRead -eq 0){Start-Sleep -Milliseconds 10;continue}
   $b=$serial.ReadByte();$native.Feed([byte]$b)
   if($dle){$dle=$false;if($b -eq 82){if($null -eq $firstRing){$firstRing=$clock.ElapsedMilliseconds};$state.ring_count++};$buffer='';$overflow=$false;continue}
   if($b -eq 16){$dle=$true;$buffer='';$overflow=$false;continue}
   if($b -eq 13 -or $b -eq 10){
    if(-not $overflow -and $buffer.Length){if($buffer -match '^\s*RING\s*$' -and $null -eq $firstRing){$firstRing=$clock.ElapsedMilliseconds};Observe-Line $state $buffer $(if($null -ne $firstRing){$clock.ElapsedMilliseconds-$firstRing}else{-1})};$buffer='';$overflow=$false
   }elseif($b -lt 32 -or $b -gt 126 -or $buffer.Length -ge 256){$overflow=$true}else{$buffer+=[char]$b}
  }
  $state['native_record_seen']=$native.Complete;$state['native_number_seen']=[bool]$native.Number;$state['confirmed_class']=$confirmedClass
  $report.observations+=@([ordered]@{class=$mode;metadata=$state});$state|ConvertTo-Json -Compress|Write-Host
  [void](Read-Host 'Hang up the outside phone now, then press Enter')
 }
}catch{$report.error_code=if($_.Exception -is [UnauthorizedAccessException]){'port_busy_or_denied'}elseif($_.Exception.Message -in @('port_not_found','invalid_port','auto_answer_enabled','unsupported_original_setting','caller_mode_not_confirmed','setting_not_confirmed','command_rejected','reply_limit')){$_.Exception.Message}else{'check_failed'};Write-Host ('Check stopped: '+$report.error_code) -ForegroundColor Red}
finally {
 if($serial -and $serial.IsOpen){
  try{if($changed){$null=Send-Command ('AT+FCLASS='+$originalClass);$null=Send-Command ('AT+VCID='+$originalCid);if((Read-Setting 'FCLASS') -ne $originalClass -or (Read-Setting 'VCID') -ne $originalCid){throw 'restore_not_confirmed'}};$report.restored=$true}catch{$report.error_code='restore_not_confirmed';Write-Host 'WARNING: original modem settings could not be confirmed.' -ForegroundColor Red}finally{$serial.Close();$serial.Dispose()}
 }
 $file=Join-Path $PSScriptRoot ('caller-id-parser-'+[DateTime]::Now.ToString('yyyyMMdd-HHmmss')+'-'+[guid]::NewGuid().ToString('N').Substring(0,6)+'.json');[IO.File]::WriteAllText($file,($report|ConvertTo-Json -Depth 6),[Text.UTF8Encoding]::new($false));Write-Host ('Report saved: '+$file)
}
if($report.error_code){exit 1}

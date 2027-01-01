#requires -Version 5.1
param([string]$EngineDirectory)
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'PbxLab/PbxLab.psm1') -Force -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyHistory.psm1') -Force -DisableNameChecking
$root=Join-Path $env:TEMP ('office-history-tests-'+[guid]::NewGuid().ToString('N'))
$state=New-PbxLabProfile -Root $root -BindAddress '127.0.0.1' -SipPort 15660
$passed=0
function Assert($Condition,[string]$Message){if(-not $Condition){throw $Message};$script:passed++}
try{
 $configurationPath=Join-Path $root 'conf/freeswitch.xml';$xml=[Xml.XmlDocument]::new();$xml.Load($configurationPath)
 foreach($node in @($xml.SelectNodes('/document/section/configuration[@name="cdr_csv.conf"] | /document/section/configuration/modules/load[@module="mod_cdr_csv"] | //variable[@name="office_authenticated_extension" or @name="office_configuration_revision"] | //action[@data="office_target_extension=${destination_number}"]'))){[void]$node.ParentNode.RemoveChild($node)}
 $sentinel=$xml.CreateComment('preserve-existing-media-and-routes');[void]$xml.DocumentElement.AppendChild($sentinel);$xml.Save($configurationPath)
 $passwords=($state.accounts.password -join ',');Initialize-PbxHistoryConfiguration $root
 $updated=[IO.File]::ReadAllText($configurationPath)
 Assert ($updated.Contains('cdr_csv.conf') -and $updated.Contains('preserve-existing-media-and-routes') -and ((Read-PbxLabState $root).accounts.password -join ',') -eq $passwords) 'Existing-profile upgrade changed credentials or replaced custom configuration'
 $before=(Get-FileHash $configurationPath).Hash;Initialize-PbxHistoryConfiguration $root;Assert ((Get-FileHash $configurationPath).Hash -eq $before) 'Existing-profile upgrade is not idempotent'
 foreach($legacyFields in @(19,20)){
  $legacy=[Xml.XmlDocument]::new();$legacy.Load($configurationPath);$template=$legacy.SelectSingleNode('//configuration[@name="cdr_csv.conf"]/templates/template[@name="office"]')
  $template.InnerText=(($template.InnerText.TrimEnd([char]10,[char]13).Split('|')[0..($legacyFields-1)]) -join '|')+[char]10;$legacy.Save($configurationPath)
  Initialize-PbxHistoryConfiguration $root
  $updated=[IO.File]::ReadAllText($configurationPath)
  Assert ($updated.Contains('${office_transfer_chain}|${bridge_hangup_cause}') -and $updated.Contains('preserve-existing-media-and-routes')) 'Known previous CDR shape did not upgrade without losing custom routes'
 }
 $directory=Join-Path $root 'log/cdr-csv';[void][IO.Directory]::CreateDirectory($directory);$path=Join-Path $directory 'Master.csv'
 $id=[guid]::NewGuid().ToString('D');$now=[DateTimeOffset]::UtcNow.ToUnixTimeSeconds();$revision='a'*64
 foreach($case in @(@('USER_BUSY','busy'),@('NO_ANSWER','missed'),@('NO_USER_RESPONSE','missed'),@('ALLOTTED_TIMEOUT','missed'),@('CALL_REJECTED','failed'))){
  $row=[string[]]::new(21);$row[0]=[guid]::NewGuid().ToString('D');$row[1]=$revision;$row[2]='office_modem';$row[3]='1002';$row[5]=[string]($now-30);$row[6]=[string]$now;$row[8]='NORMAL_CLEARING';$row[20]=$case[0]
  $fact=& (Get-Module TelephonyHistory) {param($line) ConvertFrom-TelephonyCdr $line} ($row -join '|')
  Assert ($fact.result -eq $case[1] -and $fact.connected_seconds -eq 0) ('Bridge attempt cause lost after announcement: '+$case[0])
 }
 $row[7]=[string]($now-20);$row[20]='USER_BUSY'
 $fact=& (Get-Module TelephonyHistory) {param($line) ConvertFrom-TelephonyCdr $line} ($row -join '|')
 Assert ($fact.result -eq 'answered') 'An established conversation was reclassified by a later busy cause'
 $extended=[string[]]::new(24);[Array]::Copy($row,$extended,21);$extended[7]='';$extended[20]='NORMAL_CLEARING';$extended[22]='true'
 $fact=& (Get-Module TelephonyHistory) {param($line) ConvertFrom-TelephonyCdr $line} ($extended -join '|')
 Assert ($fact.result -eq 'closed') 'Closed-hours route lost its distinct result'
 $extended[23]='true'
 $fact=& (Get-Module TelephonyHistory) {param($line) ConvertFrom-TelephonyCdr $line} ($extended -join '|')
 Assert ($fact.result -eq 'answered') 'An operator answering after closed-hours announcement was not counted'
 $line="$id|$revision|1001|1002||$($now-30)|$now|$($now-20)|NORMAL_CLEARING|||"
 Assert (-not(Get-TelephonyHistoryStamp $root)) 'Absent CDR file produced a change hint'
 [IO.File]::WriteAllText($path,$line,[Text.Encoding]::ASCII)
 $partialStamp=Get-TelephonyHistoryStamp $root
 Assert ([bool]$partialStamp -and $partialStamp -eq (Get-TelephonyHistoryStamp $root)) 'Stable CDR metadata changed spuriously'
 Assert ((Import-TelephonyCallHistory $root).imported -eq 0) 'Partial row was acknowledged'
 [IO.File]::AppendAllText($path,"`n",[Text.Encoding]::ASCII)
 Assert ($partialStamp -ne (Get-TelephonyHistoryStamp $root)) 'Completed CDR row did not produce a new hint'
 Assert ((Import-TelephonyCallHistory $root).imported -eq 1) 'Completed row was not imported'
 $record=@(Get-TelephonyCallHistory $root)[0]
 Assert ($record.external_id -eq $id -and $record.result -eq 'answered' -and $record.connected_seconds -eq 20 -and $record.configuration_revision -eq $revision) 'Call facts/ownership revision were corrupted'
 Assert ((Import-TelephonyCallHistory $root).imported -eq 0) 'Repeated scan imported a duplicate'
 $rotated=[guid]::NewGuid().ToString('D');[IO.File]::WriteAllText($path,($line.Replace($id,$rotated)+"`n"),[Text.Encoding]::ASCII)
 Assert ((Import-TelephonyCallHistory $root).imported -eq 1) 'Same-length log rotation lost a call'
 [IO.File]::AppendAllText($path,($line.Replace($id,[guid]::NewGuid().ToString('D')).Replace('|1002|','|1002<xml>|')+"`n"),[Text.Encoding]::ASCII)
 Assert ((Import-TelephonyCallHistory $root).rejected -eq 1) 'Malformed destination was accepted'
 # Helpers have exactly twelve fields, with the final flag explicitly set.
 $parts=$line.Split('|');$parts[0]=[guid]::NewGuid().ToString('D');$parts[2]='office_modem';$parts[11]='true'
 [IO.File]::AppendAllText($path,(($parts -join '|')+"`n"),[Text.Encoding]::ASCII)
 Assert ((Import-TelephonyCallHistory $root).imported -eq 0) 'Outgoing modem helper created a duplicate call'
 $cursor=Join-Path $root 'storage/calls/Master.csv.cursor.json';Remove-Item -LiteralPath $cursor
 Assert ((Import-TelephonyCallHistory $root).imported -eq 0) 'Crash replay duplicated a durable event'
 $attempts=[Collections.Generic.List[string]]::new()
 $failed=Sync-TelephonyCallHistory -LabRoot $root -Deliver {param($event) $attempts.Add($event.external_id);throw 'test_network_disconnected'}
 Assert ($failed.failed -eq 2 -and $failed.delivered -eq 0) 'Offline report was acknowledged or lost'
 $retried=Sync-TelephonyCallHistory -LabRoot $root -Deliver {param($event) $attempts.Add($event.external_id);[pscustomobject]@{external_id=$event.external_id;record_id=42;delivered=$true}}
 Assert ($retried.delivered -eq 2 -and $attempts[0] -eq $attempts[2]) 'Retry changed event identity or failed to acknowledge'
 Assert ((Sync-TelephonyCallHistory -LabRoot $root -Deliver {throw 'already delivered'}).delivered -eq 0) 'Acknowledged event was resent'
 Assert (@(Get-TelephonyCallHistory $root).Count -eq 2) 'Delivery deleted local history'
 $bad='00000000-0000-4000-8000-000000000001';$good='ffffffff-ffff-4fff-8fff-ffffffffffff';$later=[guid]::NewGuid().ToString('D')
 foreach($newId in @($bad,$good)){$record.external_id=$newId;[IO.File]::WriteAllText((Join-Path $root ('storage/calls/'+$newId+'.json')),($record|ConvertTo-Json -Depth 8))}
 $partial=Sync-TelephonyCallHistory -LabRoot $root -Deliver {param($event) if($event.external_id -eq $bad){throw 'history_delivery_http_500'};[pscustomobject]@{external_id=$event.external_id;record_id=43;delivered=$true}}
 Assert ($partial.failed -eq 1 -and $partial.delivered -eq 1) 'One failed message blocked a later call'
 $errorPath=Join-Path $root ('storage/calls/'+$bad+'.json.error.json')
 Assert ((Get-Content $errorPath -Raw|ConvertFrom-Json).error_code -eq 'delivery_http_500') 'Safe HTTP status was lost'
 $record.external_id=$later;[IO.File]::WriteAllText((Join-Path $root ('storage/calls/'+$later+'.json')),($record|ConvertTo-Json -Depth 8))
 $progress=Sync-TelephonyCallHistory -LabRoot $root -Deliver {param($event) if($event.external_id -eq $bad){throw 'history_delivery_http_500'};[pscustomobject]@{external_id=$event.external_id;record_id=44;delivered=$true}}
 Assert ($progress.delivered -eq 1 -and $progress.failed -eq 1 -and (Test-Path $errorPath)) 'Persistent failed message starved new history or was lost'
 Assert ((Sync-TelephonyCallHistory -LabRoot $root -Deliver {param($event) [pscustomobject]@{external_id=$event.external_id;record_id=45;delivered=$true}}).delivered -eq 1) 'Failed event did not retain retry identity'
 Assert (@(Get-TelephonyCallHistory $root).Count -eq 5) 'Retry deleted durable local records'
 if($EngineDirectory){
  [IO.File]::WriteAllText($path,'',[Text.Encoding]::ASCII)
  & (Join-Path $PSScriptRoot 'PbxLab/Start-PbxLab.ps1') -LabRoot $root -EngineDirectory $EngineDirectory -NoBrowser -HideConsole
  Add-Type -Path (Join-Path $PSScriptRoot 'PbxLab/tests/NativeSipSmoke.cs')
  $result=[NativeSipSmoke]::Run($state.sip_port,$state.accounts[0].extension,$state.accounts[0].password,$state.accounts[1].extension,$state.accounts[1].password)
  Assert ($result.InternalCallAnswered -and $result.HangupAcknowledged) 'Native call failed'
  $watch=[Diagnostics.Stopwatch]::StartNew();$imported=0
  while($watch.ElapsedMilliseconds -lt 7000 -and $imported -eq 0){Start-Sleep -Milliseconds 100;$imported+=(Import-TelephonyCallHistory $root).imported}
  Assert ($imported -eq 1) 'Actual PBX completion was not captured exactly once'
  $actual=@(Get-TelephonyCallHistory $root|Where-Object external_id -NotIn @($id,$rotated,$bad,$good,$later))
  Assert ($actual.Count -eq 1 -and $actual[0].source_extension -eq '1001' -and $actual[0].target_extension -eq '1002' -and $actual[0].result -eq 'answered') 'Native CDR identity or answered status is wrong'
  $nativeRows=@(Get-Content -LiteralPath $path)
  Assert (@($nativeRows|Where-Object {($_.Split('|')).Count -eq 24 -and $_.Split('|')[23] -eq 'true'}).Count -gt 0) 'Native destination answer hook did not mark the A-leg'
  & (Join-Path $PSScriptRoot 'PbxLab/Stop-PbxLab.ps1') -LabRoot $root
  $raw=[IO.File]::ReadAllText($path)
  foreach($account in $state.accounts){Assert (-not $raw.Contains($account.password)) 'Account password leaked into history'}
 }
 # A caller can leave at every IVR stage; even an empty recorder file must not erase the call or block later facts.
 $cases=@(@('abandoned','',$false,$false),@('missed','1002',$false,$false),@('failed','1002',$true,$false),@('abandoned','1002',$true,$true),@('failed','1002',$true,'invalid'),@('voicemail','1002',$true,'valid'),@('missed','1002',$false,$false))
 $expected=@{};foreach($case in $cases){
  $eventId=[guid]::NewGuid().ToString('D');$row=[string[]]::new(19);$row[0]=$eventId;$row[1]=$revision;$row[2]='office_modem';$row[3]=$case[1];$row[5]=[string]($now-20);$row[6]=[string]$now;$row[8]='NORMAL_CLEARING';$row[12]=if($case[2]){'true'}else{''};$row[18]='b'*64
  if($case[3]){$recordings=Join-Path $root 'recordings';[void][IO.Directory]::CreateDirectory($recordings);$messagePath=Join-Path $recordings ('voicemail-'+$eventId+'.wav')
   if(([string]$case[3]) -eq 'valid'){
    $stream=[IO.MemoryStream]::new();$writer=[IO.BinaryWriter]::new($stream)
    try{$writer.Write([Text.Encoding]::ASCII.GetBytes('RIFF'));$writer.Write([int]48036);$writer.Write([Text.Encoding]::ASCII.GetBytes('WAVEfmt '));$writer.Write([int]16);$writer.Write([int16]1);$writer.Write([int16]1);$writer.Write([int]8000);$writer.Write([int]16000);$writer.Write([int16]2);$writer.Write([int16]16);$writer.Write([Text.Encoding]::ASCII.GetBytes('data'));$writer.Write([int]48000);$writer.Write([byte[]]::new(48000));$writer.Flush();[IO.File]::WriteAllBytes($messagePath,$stream.ToArray())}finally{$writer.Dispose();$stream.Dispose()}
   }elseif(([string]$case[3]) -eq 'invalid'){[IO.File]::WriteAllBytes($messagePath,[byte[]](1,2,3))}else{[IO.File]::WriteAllBytes($messagePath,[byte[]]@())}}
  $expected[$eventId]=$case[0];[IO.File]::AppendAllText($path,(($row -join '|')+"`n"),[Text.Encoding]::ASCII)
 }
 Assert ((Import-TelephonyCallHistory $root).imported -eq $cases.Count) 'A caller leaving an IVR stage or empty recorder blocked durable facts'
 foreach($eventId in $expected.Keys){$event=[IO.File]::ReadAllText((Join-Path $root ('storage/calls/'+$eventId+'.json')))|ConvertFrom-Json;Assert ($event.result -eq $expected[$eventId] -and [bool]$event.audio_file -eq ($expected[$eventId] -eq 'voicemail')) 'Incomplete call was dropped or invalid audio was attached'}
 Assert ((Import-TelephonyCallHistory $root).imported -eq 0) 'Incomplete call replay was duplicated'
 Write-Output ('PASS: '+$passed+' durable history checks; no real line or modem used.')
}finally{
 if(Test-Path -LiteralPath (Join-Path $root 'lab-session.json')){& (Join-Path $PSScriptRoot 'PbxLab/Stop-PbxLab.ps1') -LabRoot $root}
 # Keep the private test directory for failure diagnosis; never delete an unknown PBX profile.
}

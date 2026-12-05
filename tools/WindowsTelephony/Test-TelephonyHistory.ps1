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
 $directory=Join-Path $root 'log/cdr-csv';[void][IO.Directory]::CreateDirectory($directory);$path=Join-Path $directory 'Master.csv'
 $id=[guid]::NewGuid().ToString('D');$now=[DateTimeOffset]::UtcNow.ToUnixTimeSeconds();$revision='a'*64
 $line="$id|$revision|1001|1002||$($now-30)|$now|$($now-20)|NORMAL_CLEARING|||"
 [IO.File]::WriteAllText($path,$line,[Text.Encoding]::ASCII)
 Assert ((Import-TelephonyCallHistory $root).imported -eq 0) 'Partial row was acknowledged'
 [IO.File]::AppendAllText($path,"`n",[Text.Encoding]::ASCII)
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
  & (Join-Path $PSScriptRoot 'PbxLab/Stop-PbxLab.ps1') -LabRoot $root
  $raw=[IO.File]::ReadAllText($path)
  foreach($account in $state.accounts){Assert (-not $raw.Contains($account.password)) 'Account password leaked into history'}
 }
 Write-Output ('PASS: '+$passed+' durable history checks; no real line or modem used.')
}finally{
 if(Test-Path -LiteralPath (Join-Path $root 'lab-session.json')){& (Join-Path $PSScriptRoot 'PbxLab/Stop-PbxLab.ps1') -LabRoot $root}
 # Keep the private test directory for failure diagnosis; never delete an unknown PBX profile.
}

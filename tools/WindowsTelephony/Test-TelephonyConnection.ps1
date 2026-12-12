#requires -Version 5.1
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'TelephonyConnection.psm1') -Force -DisableNameChecking
Add-Type -AssemblyName System.IO.Compression;Add-Type -AssemblyName System.IO.Compression.FileSystem
$testRoot=Join-Path $env:TEMP ('office-connection-test-'+[guid]::NewGuid().ToString('N'));[void][IO.Directory]::CreateDirectory($testRoot)
$dataRoot=Join-Path $testRoot 'Connection';$fixture=Join-Path $testRoot 'configuration.zip'
$roleBytes=[Text.Encoding]::ASCII.GetBytes('asset-hash-fixture');$sha=[Security.Cryptography.SHA256]::Create();try{$roleHash=[BitConverter]::ToString($sha.ComputeHash($roleBytes)).Replace('-','').ToLowerInvariant()}finally{$sha.Dispose()}
$manifest=@{schema_version=1;type='office_telephony_configuration';extensions=@(@{number='1001';label='Office';owner_type='user';user_id=1;department_id=$null});ivr=@{enabled=$false;timeout_seconds=10;retries=2;operator_number=$null;choices=@();audio_file=$null};call_flow=@{ring_seconds=30;unavailable_action='hangup';operator_number=$null;voicemail_key='1';operator_key='0';menu_timeout=8;message_seconds=120;audio=@{recording=@{file='recording.wav';sha256=$roleHash};fax_ready=@{file='fax_ready.wav';sha256=$roleHash}}}}|ConvertTo-Json -Depth 12 -Compress
$json=[Text.UTF8Encoding]::new($false).GetBytes($manifest)
$zip=[IO.Compression.ZipFile]::Open($fixture,[IO.Compression.ZipArchiveMode]::Create)
try{$entry=$zip.CreateEntry('office-telephony.json');$stream=$entry.Open();try{$stream.Write($json,0,$json.Length)}finally{$stream.Dispose()}}finally{$zip.Dispose()}
$hash=[Security.Cryptography.SHA256]::Create();try{$revision=[BitConverter]::ToString($hash.ComputeHash([Text.Encoding]::UTF8.GetBytes($manifest+([string][char]10)))).Replace('-','').ToLowerInvariant()}finally{$hash.Dispose()}
$module=Get-Module TelephonyConnection
& $module {
 param($Fixture,$Revision,$RoleBytes)
 $script:RoleBytes=$RoleBytes;$script:AssetBroken=$false
 $script:Fixture=$Fixture;$script:Revision=$Revision;$script:Broken=$false;$script:NetworkFailure=$false;$script:Requests=0
 function script:Invoke-WebRequest {
  param($Uri,$Method,$Headers,[switch]$UseBasicParsing,$TimeoutSec,$MaximumRedirection,$ContentType,$Body,$OutFile,[switch]$PassThru,$ErrorAction)
  $script:Requests++
  if($MaximumRedirection -ne 0 -or $Uri.Host -ne 'automation.example.test' -or $Uri.AbsolutePath -notlike '/app/telephony/agent/*'){throw 'Unsafe HTTP request'}
  if($script:NetworkFailure){throw ('network '+('a'*64))}
  if($Uri.AbsolutePath.EndsWith('/pair')){
   if($Headers.ContainsKey('Authorization')){throw 'Pairing must not send an existing bearer token'}
   return [pscustomobject]@{Content=(@{device_id=1;name='Test PBX';token=('a'*64)}|ConvertTo-Json)}
  }
  if($Headers.Authorization -ne ('Bearer '+('a'*64))){throw 'Missing scoped device credential'}
  if($Uri.AbsolutePath.EndsWith('/caller-directory')){return [pscustomobject]@{Content=(@{entries=@(@{number='+982112345678';name='Known organization'});country_code='98';expires_at=[DateTimeOffset]::UtcNow.AddMinutes(5).ToString('o')}|ConvertTo-Json -Depth 5)}}
  if($Uri.AbsolutePath.EndsWith('/heartbeat')){if(([Text.Encoding]::UTF8.GetString($Body)|ConvertFrom-Json).agent_protocol -ne 3){throw 'Client did not advertise protocol3'};return [pscustomobject]@{Content=(@{configuration_ready=$true;configuration_revision=$(if($script:Broken){'b'*64}else{$script:Revision})}|ConvertTo-Json)}}
  if($Uri.AbsolutePath.EndsWith('/configuration')){Copy-Item -LiteralPath $script:Fixture -Destination $OutFile;return [pscustomobject]@{Headers=@{'X-Office-Configuration-Revision'=$(if($script:Broken){'b'*64}else{$script:Revision})}}}
  if($Uri.AbsolutePath.EndsWith('/prompts/recording') -or $Uri.AbsolutePath.EndsWith('/prompts/fax_ready')){[IO.File]::WriteAllBytes($OutFile,$(if($script:AssetBroken){[byte[]]@(1,2,3)}else{$script:RoleBytes}));return [pscustomobject]@{Headers=@{}}}
  if($Uri.AbsolutePath.EndsWith('/completions')){
   $event=[Text.Encoding]::UTF8.GetString($Body)|ConvertFrom-Json
   if($event.configuration_revision -ne $script:Revision -or $event.source_extension -ne '1001' -or $event.target_extension -ne '1002'){throw 'Wrong historical ownership or call facts sent'}
   return [pscustomobject]@{Content=(@{external_id=$event.external_id;record_id=123;delivered=$true}|ConvertTo-Json)}
  }
  throw 'Unexpected endpoint'
 }
} $fixture $revision $roleBytes
try {
 $connected=Connect-TelephonyAutomation -ServerUrl 'https://automation.example.test/app/' -PairingCode ('c'*64) -DataRoot $dataRoot
 if(-not $connected.connected -or $connected.device_id -ne 1){throw 'Pairing failed'}
 $stored=[IO.File]::ReadAllText((Join-Path $dataRoot 'connection.json'))
 if($stored.Contains('a'*64) -or $connected.PSObject.Properties.Name -contains 'token' -or $connected.PSObject.Properties.Name -contains 'protected_token'){throw 'Plaintext credential leaked'}
 if(-not (Get-Acl -LiteralPath $dataRoot).AreAccessRulesProtected){throw 'Credential directory is not protected'}
 Sync-TelephonyCallerDirectory -DataRoot $dataRoot
 $directory=Get-TelephonyCallerDirectory -DataRoot $dataRoot
 if(-not $directory -or $directory.entries['+982112345678'] -ne 'Known organization'){throw 'Private bound caller directory was not loaded'}
 $cachePath=Join-Path $dataRoot 'caller-directory.json';$cache=[IO.File]::ReadAllText($cachePath)|ConvertFrom-Json;$cache.binding='f'*64
 & $module {param($Path,$Value) Write-TelephonyPrivateJson $Path $Value} $cachePath $cache
 if(Get-TelephonyCallerDirectory -DataRoot $dataRoot){throw 'Caller names leaked across device/server bindings'}
 Sync-TelephonyCallerDirectory -DataRoot $dataRoot
 $cache=[IO.File]::ReadAllText($cachePath)|ConvertFrom-Json;$cache.expires_at=[DateTimeOffset]::UtcNow.AddSeconds(-1).ToString('o')
 & $module {param($Path,$Value) Write-TelephonyPrivateJson $Path $Value} $cachePath $cache
 if(Get-TelephonyCallerDirectory -DataRoot $dataRoot){throw 'Expired caller names were used'}
 $synced=Sync-TelephonyAutomation -RuntimeState 'busy' -DataRoot $dataRoot
 if($synced.state.error_code -or $synced.state.pending_revision -ne $revision -or -not (Test-Path -LiteralPath (Join-Path $synced.state.pending_path 'office-telephony.json'))){throw ('Pending package failed: '+$synced.state.error_code)}
 if($synced.state.applied_revision){throw 'Downloaded configuration must not be marked applied while busy'}
 if(-not(Test-Path -LiteralPath (Join-Path $synced.state.pending_path 'recording.wav'))){throw 'Role audio was not downloaded alongside the verified configuration'}
 $applied=Complete-TelephonyConfiguration -Revision $revision -DataRoot $dataRoot
 if($applied.state.applied_revision -ne $revision -or $applied.state.pending_path){throw 'Applied configuration status failed'}
 & $module {$script:AssetBroken=$true}
 $rejected=$false;try{& $module {param($Root) $connection=Read-TelephonyPrivateConnection $Root;Save-TelephonyPendingPackage $connection $Root|Out-Null} $dataRoot}catch{if($_.Exception.Message -ne 'configuration_hash_mismatch'){throw};$rejected=$true}
 if(-not $rejected -or (Get-TelephonyConnection -DataRoot $dataRoot).state.applied_revision -ne $revision){throw 'Corrupt role audio changed the active configuration'}
 & $module {$script:AssetBroken=$false}
 & $module {$script:Broken=$true}
 $broken=Sync-TelephonyAutomation -DataRoot $dataRoot
 if($broken.state.error_code -ne 'configuration_hash_mismatch' -or $broken.state.applied_revision -ne $revision){throw 'Unverified package changed applied configuration'}
 & $module {$script:NetworkFailure=$true}
 $failure=Sync-TelephonyAutomation -DataRoot $dataRoot
 if($failure.state.error_code -ne 'connection_failed' -or ($failure|ConvertTo-Json -Depth 12).Contains('a'*64)){throw 'Network failure leaked credentials or changed error contract'}
 if(Test-TelephonyAutomationAvailable $failure){throw 'Network failure allowed configuration interruption'}
 if(-not $failure.connected -or $failure.state.applied_revision -ne $revision){throw 'Offline fallback lost pairing or the last applied revision'}
 & $module {$script:NetworkFailure=$false;$script:Broken=$false}
 $reconnected=Sync-TelephonyAutomation -RuntimeState 'ready' -DataRoot $dataRoot
 if(-not (Test-TelephonyAutomationAvailable $reconnected) -or $reconnected.state.applied_revision -ne $revision){throw 'Automatic reconnect required switching mode or lost the active revision'}
 $reconnected.state.error_code='connection_revoked'
 if(Test-TelephonyAutomationAvailable $reconnected){throw 'Revoked pairing was treated as available'}
 $reconnected.state.error_code=$null
 $reconnected.state.last_contact_at=[DateTimeOffset]::UtcNow.AddSeconds(-41).ToString('o')
 if(Test-TelephonyAutomationAvailable $reconnected){throw 'Stale heartbeat allowed configuration interruption'}
 $reconnected.state.last_contact_at=[DateTimeOffset]::UtcNow.AddSeconds(60).ToString('o')
 if(Test-TelephonyAutomationAvailable $reconnected){throw 'Future heartbeat allowed configuration interruption'}
 & $module {$script:NetworkFailure=$true}
 Import-Module (Join-Path $PSScriptRoot 'TelephonyHistory.psm1') -DisableNameChecking
 $lab=Join-Path $testRoot 'Lab';$logs=Join-Path $lab 'log/cdr-csv';[void][IO.Directory]::CreateDirectory($logs);[IO.File]::WriteAllText((Join-Path $lab 'lab-state.json'),'{}')
 $id=[guid]::NewGuid().ToString('D');$now=[DateTimeOffset]::UtcNow.ToUnixTimeSeconds()
 $binding=Get-TelephonyConnectionBinding -DataRoot $dataRoot
 $parts=@($id,$revision,'1001','1002','',($now-30),$now,($now-20),'NORMAL_CLEARING','','','','','','','','','',$binding)
 [IO.File]::WriteAllText((Join-Path $logs 'Master.csv'),(($parts -join '|')+"`n"),[Text.Encoding]::ASCII)
 if((Import-TelephonyCallHistory -LabRoot $lab).imported -ne 1){throw 'Call capture failed'}
 if((Send-TelephonyCallHistory -DataRoot $dataRoot -LabRoot $lab).failed -ne 1){throw 'Disconnected delivery did not preserve pending state'}
 & $module {$script:NetworkFailure=$false}
 $delivered=Send-TelephonyCallHistory -DataRoot $dataRoot -LabRoot $lab
 if($delivered.delivered -ne 1 -or $delivered.failed -ne 0){throw 'Authenticated call completion delivery failed'}
 if((Send-TelephonyCallHistory -DataRoot $dataRoot -LabRoot $lab).delivered -ne 0 -or @(Get-TelephonyCallHistory -LabRoot $lab).Count -ne 1){throw 'Acknowledgement duplicated or deleted the call'}
 # A transferred call must remain durable until this server supports participant ownership.
 $transferId=[guid]::NewGuid().ToString('D');$parts[0]=$transferId
 [IO.File]::AppendAllText((Join-Path $logs 'Master.csv'),((@($parts)+@('1001;1002') -join '|')+"`n"),[Text.Encoding]::ASCII)
 if((Import-TelephonyCallHistory -LabRoot $lab).imported -ne 1){throw 'Transferred call capture failed'}
 $beforeRequests=& $module {$script:Requests}
 $held=Send-TelephonyCallHistory -DataRoot $dataRoot -LabRoot $lab
 if($held.failed -ne 1 -or $held.delivered -ne 0 -or (& $module {$script:Requests}) -ne $beforeRequests){throw 'Old server received incomplete transferred-call ownership'}
 & $module {param($Root) $state=Read-TelephonySyncState $Root;$state|Add-Member -NotePropertyName server_capabilities -NotePropertyValue @('call_participants') -Force;Write-TelephonyPrivateJson (Join-Path $Root 'sync-state.json') $state} $dataRoot
 $sent=Send-TelephonyCallHistory -DataRoot $dataRoot -LabRoot $lab
 if($sent.delivered -ne 1 -or $sent.failed -ne 0 -or (Send-TelephonyCallHistory -DataRoot $dataRoot -LabRoot $lab).delivered -ne 0){throw 'Transferred call did not release exactly once after server upgrade'}
 foreach($url in @('ftp://automation.example.test','https://user:secret@automation.example.test','https://automation.example.test/?token=secret')){
  $rejected=$false;try{Connect-TelephonyAutomation -ServerUrl $url -PairingCode ('c'*64) -DataRoot $dataRoot|Out-Null}catch{$rejected=$true};if(-not $rejected){throw 'Unsafe server URL accepted'}
 }
 Write-Output 'PASS: one-time pairing client, DPAPI/protected storage, scoped same-origin requests, busy-state download without apply, revision validation and secret-free failure handling; no network/modem/PBX opened'
}finally{
 Remove-Module TelephonyConnection -Force
 $resolved=[IO.Path]::GetFullPath($testRoot);$prefix=[IO.Path]::GetFullPath($env:TEMP).TrimEnd('\')+'\office-connection-test-'
 if($resolved.StartsWith($prefix,[StringComparison]::OrdinalIgnoreCase) -and (Test-Path -LiteralPath $resolved)){Remove-Item -LiteralPath $resolved -Recurse -Force}
}

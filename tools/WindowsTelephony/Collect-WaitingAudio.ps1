#requires -Version 5.1
param([string]$DataDirectory,[string]$OutputDirectory=$PSScriptRoot)
$ErrorActionPreference='Stop'
if(-not $DataDirectory){$DataDirectory=Join-Path $env:LOCALAPPDATA 'OfficeAutomation/Telephony'}
$report=[ordered]@{report_type='office_waiting_audio_check';created_at=[DateTimeOffset]::UtcNow.ToString('o');audio_recorded=$false;credentials_exported=$false}
$desktop=Join-Path $DataDirectory 'Desktop';$lab=Join-Path $DataDirectory 'PbxLab'
$marker=Join-Path $desktop 'current-release.txt'
if(Test-Path -LiteralPath $marker){
 $release=([IO.File]::ReadAllText($marker)).Trim()
 if($release -notmatch '\A[0-9]{14}-[a-f0-9]{8}\z'){throw 'Invalid installed release marker'}
 $runtime=Join-Path $desktop ('Releases/'+$release)
 $exe=Join-Path $runtime 'OfficeAutomation.Telephony.exe'
 $report.release=$release
 if(Test-Path -LiteralPath $exe){$report.product_version=[Diagnostics.FileVersionInfo]::GetVersionInfo($exe).ProductVersion}
 $module=Join-Path $runtime 'PbxLab.psm1'
 if(Test-Path -LiteralPath $module){$report.module_sha256=(Get-FileHash -LiteralPath $module).Hash}
}
$statePath=Join-Path $lab 'lab-state.json'
if(Test-Path -LiteralPath $statePath){
 $state=[IO.File]::ReadAllText($statePath)|ConvertFrom-Json
 $waiting=[string]$state.call_flow.audio.waiting
 $report.waiting_configured=[bool]$waiting
 $report.waiting_file_exists=([bool]$waiting -and (Test-Path -LiteralPath $waiting -PathType Leaf))
 if($report.waiting_file_exists){$report.waiting_sha256=(Get-FileHash -LiteralPath $waiting).Hash;$report.waiting_bytes=(Get-Item -LiteralPath $waiting).Length}
 $report.engine_processes=@(Get-Process -Name FreeSwitchConsole -ErrorAction SilentlyContinue|ForEach-Object {[pscustomobject]@{pid=$_.Id;path=$_.Path}})
 $report.esl_port=[int]$state.esl_port
 $report.esl_listener=@(Get-NetTCPConnection -LocalPort ([int]$state.esl_port) -State Listen -ErrorAction SilentlyContinue|Select-Object LocalAddress,LocalPort,OwningProcess)
 $report.bind_address_present=@(Get-NetIPAddress -AddressFamily IPv4 -ErrorAction SilentlyContinue|Where-Object IPAddress -eq $state.bind_address).Count -gt 0
 $sessionPath=Join-Path $lab 'lab-session.json'
 if(Test-Path -LiteralPath $sessionPath){
  $session=[IO.File]::ReadAllText($sessionPath)|ConvertFrom-Json
  $process=Get-Process -Id $session.process_id -ErrorAction SilentlyContinue
  $report.saved_session_matches=([bool]$process -and $process.Path -eq $session.binary_path -and $process.StartTime.ToUniversalTime().Ticks -eq $session.process_start_ticks -and $session.profile_id -eq $state.profile_id)
 }
 $logFolder=Join-Path $lab 'log'
 if(Test-Path -LiteralPath $logFolder){
  $log=Get-ChildItem -LiteralPath $logFolder -File|Sort-Object LastWriteTime -Descending|Select-Object -First 1
  if($log){
   $tail=Get-Content -LiteralPath $log.FullName -Tail 250
   $report.startup_signals=[ordered]@{log_name=$log.Name;log_modified_at=$log.LastWriteTimeUtc.ToString('o');database_corruption=[bool]($tail -match 'database disk image is malformed|SQLITE_CORRUPT');database_locked=[bool]($tail -match 'database is locked');bind_failure=[bool]($tail -match 'Address already in use|bind.*failed');initialization_failure=[bool]($tail -match 'Cannot Initialize');permission_failure=[bool]($tail -match 'Access is denied|Permission denied')}
  }
 }
 $report.ivr_enabled=[bool]$state.ivr.enabled
 $report.gateway_destination=[string]$state.modem_gateway.destination
 $report.extension_count=@($state.accounts).Count
 $xml=[Xml.XmlDocument]::new();$xml.XmlResolver=$null;$xml.Load((Join-Path $lab 'conf/freeswitch.xml'))
 $report.routes=@(foreach($condition in $xml.SelectNodes('//extension[@name="known_extensions" or starts-with(@name,"ring_group_")]/condition')){
  $item=[ordered]@{name=$condition.ParentNode.GetAttribute('name')}
  foreach($name in @('ringback','transfer_ringback','ignore_early_media')){
   $action=$condition.SelectSingleNode('action[@application="set" and starts-with(@data,"'+$name+'=")]')
   $expected=$name+'='+$(if($name -eq 'ignore_early_media'){'true'}else{$waiting})
   $item[$name+'_matches']=([bool]$action -and $action.GetAttribute('data') -eq $expected)
  }
  [pscustomobject]$item
 })
 $report.data_directory=$DataDirectory
 $report.credential_history=@(foreach($backup in @(Get-ChildItem -LiteralPath $lab -Directory|Where-Object Name -Match '^(backup-|connection-backup-|before-modem)'|Sort-Object LastWriteTime -Descending|Select-Object -First 12)){
  $saved=Join-Path $backup.FullName 'lab-state.json'
  if(Test-Path -LiteralPath $saved){
   $before=[IO.File]::ReadAllText($saved)|ConvertFrom-Json
   $common=0;$changed=0
   foreach($account in $state.accounts){$previous=@($before.accounts|Where-Object extension -eq $account.extension);if($previous.Count){$common++;if($previous[0].password -cne $account.password){$changed++}}}
   [pscustomobject]@{backup=$backup.Name;modified_at=$backup.LastWriteTimeUtc.ToString('o');common_accounts=$common;changed_passwords=$changed;previous_account_count=@($before.accounts).Count}
  }
 })
}
$sync=Join-Path $DataDirectory 'Connection/sync-state.json'
if(Test-Path -LiteralPath $sync){$s=[IO.File]::ReadAllText($sync)|ConvertFrom-Json;$report.sync=$s|Select-Object applied_revision,pending_revision,error_code,last_contact_at}
$call=Get-ChildItem -LiteralPath (Join-Path $lab 'calls') -Filter 'modem-bridge-result-*.json' -ErrorAction SilentlyContinue|Sort-Object LastWriteTime -Descending|Select-Object -First 1
if($call){
 $r=[IO.File]::ReadAllText($call.FullName)|ConvertFrom-Json
 $report.last_call=[ordered]@{report=$call.Name;modified_at=$call.LastWriteTimeUtc.ToString('o');result=($r.result|Select-Object Status,ErrorCode,FailureStage,EndReason,CleanupConfirmed,CleanupMilliseconds,PbxCloseMilliseconds,PortCloseMilliseconds,HangupSignalUtc,Events);greeting=($r.greeting|Select-Object MenuStarted,HardwareKeypadMode,BufferedDigitCount,RelayedDigitCount);sip=($r.sip|Select-Object ReceivedPackets,RejectedPackets,PbxReceivedAudio,ModemPlaybackAudio,ModemPlaybackSilenceFillSamples,Playout)}
}
$output=Join-Path $OutputDirectory ('waiting-audio-check-'+[datetime]::Now.ToString('yyyyMMdd-HHmmss')+'-'+[guid]::NewGuid().ToString('N').Substring(0,6)+'.json')
[IO.File]::WriteAllText($output,($report|ConvertTo-Json -Depth 12),[Text.UTF8Encoding]::new($false))
Write-Output ('Report saved: '+$output)
Write-Output 'Read-only check completed. No calls, settings, passwords or services changed.'
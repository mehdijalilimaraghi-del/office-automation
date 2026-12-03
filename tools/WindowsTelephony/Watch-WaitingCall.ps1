#requires -Version 5.1
param([string]$LabRoot,[string]$RuntimeDirectory,[string]$OutputDirectory=$PSScriptRoot,[ValidateRange(10,120)][int]$Seconds=75)
$ErrorActionPreference='Stop'
if(-not $LabRoot){$LabRoot=Join-Path $env:LOCALAPPDATA 'OfficeAutomation/Telephony/PbxLab'}
$registered=(Get-ItemProperty -LiteralPath 'HKCU:\Software\Microsoft\Windows\CurrentVersion\Uninstall\OfficeAutomation.Telephony' -Name InstallLocation -ErrorAction SilentlyContinue).InstallLocation
if(-not $RuntimeDirectory){$standard=if($registered){$registered}else{Join-Path $env:LOCALAPPDATA 'Programs/OfficeAutomation/Telephony'};if(Test-Path -LiteralPath (Join-Path $standard 'PbxLab.psm1')){$RuntimeDirectory=$standard}}
if(-not $RuntimeDirectory){$desktop=Join-Path $env:LOCALAPPDATA 'OfficeAutomation/Telephony/Desktop';$release=([IO.File]::ReadAllText((Join-Path $desktop 'current-release.txt'))).Trim();if($release -notmatch '\A[0-9]{14}-[a-f0-9]{8}\z'){throw 'Invalid release'};$RuntimeDirectory=Join-Path $desktop ('Releases/'+$release)}
$modulePath=if(Test-Path (Join-Path $RuntimeDirectory 'PbxLab.psm1')){Join-Path $RuntimeDirectory 'PbxLab.psm1'}else{Join-Path $RuntimeDirectory 'PbxLab/PbxLab.psm1'}
$module=Import-Module $modulePath -Force -PassThru -DisableNameChecking
& $module {
 param($root,$outputDirectory,$seconds)
 $report=[ordered]@{report_type='office_waiting_call_watch';created_at=[DateTimeOffset]::UtcNow.ToString('o');audio_recorded=$false;credentials_exported=$false;error_code=$null;snapshots=@()}
 $tcp=$null;$snapshots=[Collections.Generic.List[object]]::new()
 $variables=@('current_application','call_timeout','originate_timeout','progress_timeout','leg_timeout','origination_cancel_key','originate_disposition','bridge_hangup_cause','park_timeout','session_timeout','hangup_after_bridge','continue_on_fail','originate_early_media','instant_ringback','ignore_early_media','rtp_timeout_sec','rtp_hold_timeout_sec','originate_continue_on_timeout','sip_auth_username','office_external_request')
 function Send-ReadOnlyApi([string]$command){
  if($command -ne 'show channels as json'){
   if($command -notmatch '\Auuid_getvar [a-fA-F0-9-]{36} ([a-z_]+)\z' -or $matches[1] -notin $variables){throw 'read_only_command_rejected'}
  }
  $data=[Text.Encoding]::ASCII.GetBytes('api '+$command+"`n`n");$stream.Write($data,0,$data.Length)
  $frame=Read-EslFrame $stream
  if($frame.headers['content-type'] -ne 'api/response'){throw 'unexpected_response'}
  return $frame.body.Trim()
 }
 try{
  $state=Read-PbxLabState $root
  $report.settings=$state.call_flow|Select-Object ring_seconds,unavailable_action,operator_number
  $tcp=[Net.Sockets.TcpClient]::new();$pending=$tcp.BeginConnect('127.0.0.1',[int]$state.esl_port,$null,$null)
  try{if(-not $pending.AsyncWaitHandle.WaitOne(2000)){throw 'connect_timeout'};$tcp.EndConnect($pending)}finally{$pending.AsyncWaitHandle.Close()}
  $stream=$tcp.GetStream();$stream.ReadTimeout=2000;$stream.WriteTimeout=2000
  $frame=Read-EslFrame $stream;if($frame.headers['content-type'] -ne 'auth/request'){throw 'unexpected_greeting'}
  $auth=[Text.Encoding]::ASCII.GetBytes('auth '+$state.esl_secret+"`n`n");$stream.Write($auth,0,$auth.Length)
  $frame=Read-EslFrame $stream;if($frame.headers['reply-text'] -ne '+OK accepted'){throw 'authentication_failed'}
  Write-Output 'Ready. Place an incoming test call, select the internal extension, and leave it unanswered. Keep the outside phone connected.'
  $clock=[Diagnostics.Stopwatch]::StartNew();$seen=$false;$empty=0
  while($clock.Elapsed.TotalSeconds -lt $seconds){
   $channels=(Send-ReadOnlyApi 'show channels as json')|ConvertFrom-Json
   if(@($channels.rows).Count -gt 40){throw 'channel_limit'}
   $found=$false
   foreach($row in @($channels.rows)){
    $id=[string]$row.uuid
    if($id -notmatch '\A[a-fA-F0-9]{8}(?:-[a-fA-F0-9]{4}){3}-[a-fA-F0-9]{12}\z' -or $row.name -notmatch '/office_modem@'){continue}
    if((Send-ReadOnlyApi ('uuid_getvar '+$id+' sip_auth_username')) -ne 'office_modem'){continue}
    if((Send-ReadOnlyApi ('uuid_getvar '+$id+' office_external_request')) -eq 'true'){continue}
    $found=$true;$seen=$true
    $sample=[ordered]@{elapsed_ms=[int]$clock.ElapsedMilliseconds;channel=$id;values=[ordered]@{}}
    foreach($name in $variables|Where-Object {$_ -notin @('sip_auth_username','office_external_request')}){
     $value=Send-ReadOnlyApi ('uuid_getvar '+$id+' '+$name)
     $sample.values[$name]=if($value -match '\A[A-Za-z0-9_,:.*#+ -]{0,256}\z'){$value}else{'not_exported'}
    }
    $snapshots.Add([pscustomobject]$sample)
   }
   if($seen -and -not $found){$empty++;if($empty -ge 3){break}}else{$empty=0}
   Start-Sleep -Milliseconds 1500
  }
 }catch{$report.error_code=if($seen -and -not (Get-Process -Name FreeSwitchConsole -ErrorAction SilentlyContinue)){'engine_stopped_during_capture'}else{'capture_failed'};$report.error_kind=$_.Exception.GetType().Name;Write-Output 'Read-only capture ended early; a partial report will be saved.'}
 finally{
  if($tcp){$tcp.Close()}
  $report.snapshots=@($snapshots.ToArray())
  $file=Join-Path $outputDirectory ('waiting-call-watch-'+[datetime]::Now.ToString('yyyyMMdd-HHmmss')+'-'+[guid]::NewGuid().ToString('N').Substring(0,6)+'.json')
  [IO.File]::WriteAllText($file,($report|ConvertTo-Json -Depth 8),[Text.UTF8Encoding]::new($false))
  Write-Output ('Report saved: '+$file)
 }
} $LabRoot $OutputDirectory $Seconds
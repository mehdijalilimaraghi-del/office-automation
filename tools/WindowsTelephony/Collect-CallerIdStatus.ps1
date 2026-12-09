#requires -Version 5.1
[CmdletBinding()]
param([switch]$SelfTest,[string]$OutputDirectory)
$ErrorActionPreference='Stop'
if(-not $OutputDirectory){$OutputDirectory=$PSScriptRoot}
function Convert-CallerCall($Call,[string]$Name,[string]$Modified){
 $r=$Call.result;$safe=[ordered]@{}
 foreach($field in @('RingDetected','Answered','CleanupConfirmed','CallerIdEnabled','CallerIdRecordSeen','CallerIdNumberDetected')){
  $value=$r.$field;$safe[$field]=if($value -is [bool]){$value}else{$null}
 }
 $safe.has_caller_metadata=[bool]($r.PSObject.Properties.Name -contains 'CallerIdNumberDetected')
 $safe.CallerIdReceptionClass=if([string]$r.CallerIdReceptionClass -in @('0','8')){[string]$r.CallerIdReceptionClass}else{''}
 $safe.CallerIdWaitMilliseconds=if($null -ne $r.CallerIdWaitMilliseconds -and [long]$r.CallerIdWaitMilliseconds -ge 0 -and [long]$r.CallerIdWaitMilliseconds -le 600000){[int]$r.CallerIdWaitMilliseconds}else{$null}
 foreach($field in @('DiagnosticVersion','Direction','Status','ErrorCode','FailureStage','EndReason')){
  $value=[string]$r.$field;$safe[$field]=if($value -match '\A[A-Za-z0-9_.-]{0,80}\z'){$value}else{'redacted'}
 }
 return [ordered]@{report=if($Name -match '\Amodem-bridge-result-[0-9]{8}-[0-9]{6}-[a-f0-9]{6}\.json\z'){$Name}else{'call-report'};modified_at=$Modified;service_mode=[bool]$Call.service_mode;result=$safe}
}
function Convert-CallerFailure($Failure){
 if(-not $Failure){return $null}
 $safe=[ordered]@{}
 foreach($field in @('error_type','error_id','script')){
  $value=[string]$Failure.$field;$safe[$field]=if($value -match '\A[A-Za-z0-9_.-]{1,160}\z'){$value}else{'redacted'}
 }
 $safe.line=[int]$Failure.line
 $safe.observed_at=[string]$Failure.observed_at
 $message=[string]$Failure.message
 $safe.classification=if($message -like '*greeting*exceeds*'){'greeting_duration'}elseif($message -like '*Access to*path*denied*'){'file_access_denied'}elseif($message -like '*port*denied*'){'modem_port_access'}elseif($message -like '*being used*'){'resource_in_use'}elseif($message -like '*not recognized*'){'module_scope'}elseif($message -like '*JSON*'){'invalid_json'}else{'unclassified'}
 if($message -match '\b(service_[a-z0-9_]+|caller_[a-z0-9_]+|line_[a-z0-9_]+)\b'){$safe.code=$matches[1]}
 return $safe
}
if($SelfTest){
 $input=[pscustomobject]@{service_mode=$true;password='FAKE-SECRET';result=[pscustomobject]@{CallerIdEnabled=$true;CallerIdRecordSeen=$true;CallerIdNumberDetected=$false;CallerIdWaitMilliseconds=6500;CallerIdReceptionClass='8';RingDetected=$true;Answered=$true;CallerNumber='989000000001';ErrorCode='';Trace=@('FAKE-SECRET')}}
 $projection=Convert-CallerCall $input 'modem-bridge-result-20261209-120000-abc123.json' '2026-12-09T08:30:00Z'
 $failure=Convert-CallerFailure ([pscustomobject]@{message='Access to path FAKE-SECRET denied 989000000001';error_type='IOException';error_id='InvocationException';script='worker.ps1';line=30;observed_at='2026-12-09T10:00:00Z'})
 $json=@{call=$projection;failure=$failure}|ConvertTo-Json -Depth 6
 if($json -match 'FAKE-SECRET|989000000001|CallerNumber|Trace|password' -or -not $projection.result.CallerIdEnabled -or $projection.result.CallerIdNumberDetected -ne $false){throw 'Caller projection privacy/state check failed'}
 'PASS: caller status projection preserves typed counters and excludes phone numbers, trace, credentials and audio. No registry, modem or service accessed.'
 return
}
$identity=[Security.Principal.WindowsIdentity]::GetCurrent()
if(-not ([Security.Principal.WindowsPrincipal]::new($identity)).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)){
 $args='-NoProfile -ExecutionPolicy Bypass -File "'+$PSCommandPath+'" -OutputDirectory "'+$OutputDirectory+'"'
 $process=Start-Process -FilePath 'powershell.exe' -ArgumentList $args -Verb RunAs -WindowStyle Hidden -Wait -PassThru
 if($process.ExitCode -ne 0){throw 'Read-only caller check did not complete. Use the original installation owner account.'}
 Write-Output ('Report saved: '+(Join-Path $OutputDirectory 'caller-id-status.json'));return
}
$errors=[Collections.Generic.List[string]]::new()
function Read-CallerJson([string]$Path,[string]$Label){
 try{
  if(-not(Test-Path -LiteralPath $Path -PathType Leaf)){return $null}
  $file=Get-Item -LiteralPath $Path
  if($file.Length -gt 4MB -or ($file.Attributes -band [IO.FileAttributes]::ReparsePoint) -ne 0){throw 'Unsupported report file'}
  $value=[IO.File]::ReadAllText($Path)|ConvertFrom-Json
  if($value -isnot [pscustomobject]){throw 'Invalid report'}
  return $value
 }catch{$errors.Add($Label);return $null}
}
$report=[ordered]@{schema_version=1;collector_version=2;observed_at=[DateTimeOffset]::UtcNow.ToString('o');local_time=[DateTimeOffset]::Now.ToString('o');timezone=[TimeZoneInfo]::Local.Id;collection_mode='read_only';audio_recorded=$false;numbers_exported=$false;credentials_exported=$false;calls=@();source_hashes=@{}}
try{
 $registration=Get-ItemProperty 'HKLM:\SOFTWARE\OfficeAutomation\Telephony' -ErrorAction Stop
 if($registration.OwnerSid -ne $identity.User.Value){throw 'Original Windows installation owner required'}
 $install=[IO.Path]::GetFullPath([string]$registration.InstallRoot)
 $state=[IO.Path]::GetFullPath([string]$registration.StateRoot)
 $expected=[IO.Path]::GetFullPath((Join-Path ([Environment]::GetFolderPath('CommonApplicationData')) 'OfficeAutomation/Telephony/Service'))
 if($state.TrimEnd('\') -ne $expected.TrimEnd('\')){throw 'Unexpected service state root'}
 foreach($root in @($install,$state)){for($part=$root;$part;$part=[IO.Path]::GetDirectoryName($part)){if((Test-Path -LiteralPath $part) -and (([IO.File]::GetAttributes($part) -band [IO.FileAttributes]::ReparsePoint) -ne 0)){throw 'Redirected application/state root refused'}}}
 $report.installed_version=[Diagnostics.FileVersionInfo]::GetVersionInfo((Join-Path $install 'OfficeAutomation.Telephony.exe')).ProductVersion
 $report.service_state=[string](Get-Service OfficeAutomationTelephony).Status
 foreach($name in @('VoiceDiagnostics.cs','LocalSipAudioEndpoint.cs','ModemGreetingBridge.cs','TelephonyServiceRuntime.psm1')){if(Test-Path -LiteralPath (Join-Path $install $name)){$report.source_hashes[$name]=(Get-FileHash -LiteralPath (Join-Path $install $name) -Algorithm SHA256).Hash}}
 $failure=Read-CallerJson (Join-Path $state 'service-last-error.json') 'service-last-error'
 $report.failure=Convert-CallerFailure $failure
 $status=Read-CallerJson (Join-Path $state 'service-status.json') 'service-status'
 if($status){$report.failure_matches_current=[bool]($failure -and $failure.instance_id -eq $status.instance_id);$report.service_status=$status|Select-Object runtime_state,error_code,connected,receiver_started,port,observed_at}
 $roots=@(@{label='service';path=(Join-Path $state 'PbxLab')},@{label='interactive';path=(Join-Path $env:LOCALAPPDATA 'OfficeAutomation/Telephony/PbxLab')})
 foreach($root in $roots){
  $profile=Read-CallerJson (Join-Path $root.path 'lab-state.json') ($root.label+'-profile')
  if($profile){$report[($root.label+'_local_ivr')]=[bool]($profile.modem_gateway.destination -eq '9197' -and $profile.ivr.enabled)}
  $count=0
  foreach($file in @(Get-ChildItem -LiteralPath (Join-Path $root.path 'calls') -Filter 'modem-bridge-result-*.json' -ErrorAction SilentlyContinue|Sort-Object LastWriteTimeUtc -Descending|Select-Object -First 40)){
   $call=Read-CallerJson $file.FullName ($root.label+'-call')
   if($call -and $call.result.Direction -ne 'outgoing' -and ($call.result.RingDetected -eq $true -or $call.result.Answered -eq $true)){
    $report.calls+=@{source=$root.label;call=(Convert-CallerCall $call $file.Name $file.LastWriteTimeUtc.ToString('o'))};$count++
    if($count -ge 5){break}
   }
  }
 }
}catch{$report.error='caller_status_collection_failed';$errors.Add('registration_or_protected_state_unavailable')}
$report.read_errors=@($errors.ToArray())
$output=Join-Path $OutputDirectory 'caller-id-status.json'
[IO.File]::WriteAllText($output,($report|ConvertTo-Json -Depth 9),[Text.UTF8Encoding]::new($false))
Write-Output ('Report saved: '+$output)
Write-Output 'Read-only check completed. No settings, services, modem commands, calls or passwords changed.'
if($report.error){exit 1}

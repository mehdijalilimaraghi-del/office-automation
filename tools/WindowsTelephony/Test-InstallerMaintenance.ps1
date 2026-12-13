#requires -Version 5.1
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'TelephonyInstallerMaintenance.psm1') -Force -DisableNameChecking
$module=Get-Module TelephonyInstallerMaintenance
foreach($case in @('normal','blocked','pause-race','active','answered','unclean','old-report','not-service','changed-instance','changed-engine','became-active','typed-string','cancelled')){
 $root=Join-Path $env:TEMP ('office-installer-pause-'+[guid]::NewGuid().ToString('N'));$calls=Join-Path $root 'PbxLab/calls';[void][IO.Directory]::CreateDirectory($calls)
 $result=@{Status='paused';CleanupConfirmed=$true;PausedForConfiguration=$true;EndReason='configuration_pause';ErrorCode='';FailureStage='';StreamMilliseconds=0;Answered=$false}
 if($case -eq 'answered'){$result.Answered=$true};if($case -eq 'unclean'){$result.CleanupConfirmed=$false};if($case -eq 'typed-string'){$result.CleanupConfirmed='true'}
 $report=Join-Path $calls 'modem-bridge-result-fixture.json';[IO.File]::WriteAllText($report,(@{service_mode=($case -ne 'not-service');result=$result}|ConvertTo-Json -Depth 5))
 if($case -eq 'cancelled'){$result.Status='cancelled';$result.PausedForConfiguration=$false;$result.EndReason='user_cancelled';$result.ErrorCode='cancelled_by_user';[IO.File]::WriteAllText($report,(@{service_mode=$true;result=$result}|ConvertTo-Json -Depth 5))}
 if($case -eq 'old-report'){(Get-Item $report).LastWriteTimeUtc=[datetime]::UtcNow.AddMinutes(-3)}
 $fixture=@{case=$case;root=$root;reads=0;blocked=($case -notin @('normal','pause-race','active'));instance=[guid]::NewGuid().ToString('N')}
 & $module {
  param($fixture)
  $script:fixture=$fixture
  function script:Read-TelephonyInstallerSnapshot {
   param($Root,$ObservePending)
   $f=$script:fixture;$f.reads++;$mode=if($f.blocked){'error'}else{'ready'}
   $instance=$f.instance;if($f.case -eq 'changed-instance' -and $f.reads -gt 1){$instance=[guid]::NewGuid().ToString('N')}
   $pidValue=100;if($f.case -eq 'changed-engine' -and $f.reads -gt 1){$pidValue=101}
   $count=if($f.case -eq 'active' -or ($f.case -eq 'became-active' -and $f.reads -gt 1)){1}else{0}
   return [pscustomobject]@{pbx=[pscustomobject]@{running=$true;process_id=$pidValue};active_calls=$count;status=[pscustomobject]@{runtime_state=$mode;error_code=$(if($f.blocked){'service_line_requires_inspection'}else{''});instance_id=$instance;observed_at=[DateTimeOffset]::UtcNow.ToString('o')}}
  }
  function script:Get-Process {param($Id,$ErrorAction) return [pscustomobject]@{StartTime=[datetime]::Now.AddMinutes(-1);HasExited=$false}}
  function script:Request-TelephonyServiceMaintenance {
   param($Root)
   $f=$script:fixture
   if($f.case -eq 'pause-race'){$f.blocked=$true;throw 'Controlled old-worker pause classification race'}
   $id=[guid]::NewGuid().ToString('N');[IO.File]::WriteAllText((Join-Path $Root 'maintenance-request.json'),(@{id=$id;instance_id=$f.instance;expires_at=[DateTimeOffset]::UtcNow.AddSeconds(25).ToString('o')}|ConvertTo-Json));[IO.File]::WriteAllText((Join-Path $Root 'maintenance-ack.json'),(@{id=$id;state='ready'}|ConvertTo-Json))
  }
  function script:Stop-Service {throw 'Proof function must never stop a service'}
 } $fixture
 $failed=$false;try{Request-TelephonyInstallerMaintenance $root}catch{$failed=$true}
 if($case -in @('normal','blocked','pause-race')){if($failed){throw ('Safe fixture was refused: '+$case)}}elseif(-not $failed){throw ('Unsafe installer pause accepted: '+$case)}
}
'PASS: exact integrated installer maintenance accepts current ready acknowledgement or proven idle pre-answer cleanup only; active/answered/unclean/stale/non-service/string-boolean/new-instance/new-engine/new-call cases refused. No service stopped.'

# Exercise the real requester busy->ready exchange, rather than mocking the ACK.
Import-Module (Join-Path $PSScriptRoot 'TelephonyMaintenance.psm1') -Force -DisableNameChecking
$maintenance=Get-Module TelephonyMaintenance
& $maintenance {
 param($Root)
 [IO.File]::WriteAllText((Join-Path $Root 'service-status.json'),(@{instance_id=([guid]::NewGuid().ToString('N'))}|ConvertTo-Json))
 function script:Write-TelephonyMaintenanceJson {
  param($Path,$Value)
  [IO.File]::WriteAllText($Path,($Value|ConvertTo-Json))
  [IO.File]::WriteAllText((Join-Path ([IO.Path]::GetDirectoryName($Path)) 'maintenance-ack.json'),(@{id=$Value.id;state='busy'}|ConvertTo-Json))
 }
 $observed=@{count=0}
 Request-TelephonyServiceMaintenance $Root -ObservePending {
  $observed.count++;$request=Read-TelephonyMaintenanceRequest $Root
  [IO.File]::WriteAllText((Join-Path $Root 'maintenance-ack.json'),(@{id=$request.id;state='ready'}|ConvertTo-Json))
 }
 if($observed.count -ne 1){throw 'Temporary busy ACK did not wait for the real ready ACK'}
 $failed=$false;try{Request-TelephonyServiceMaintenance $Root -ObservePending {throw 'Controlled active-call transition'}}catch{$failed=$true}
 if(-not $failed -or (Test-Path (Join-Path $Root 'maintenance-request.json'))){throw 'Active-call observer failure did not cancel its own request'}
} $root
'PASS: real maintenance requester keeps a transient busy request alive until matching ready ACK; active-call observation cancels the request without stopping a service.'

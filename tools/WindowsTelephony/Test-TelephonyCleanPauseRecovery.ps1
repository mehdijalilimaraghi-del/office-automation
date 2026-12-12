#requires -Version 5.1
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'TelephonyCleanPauseRecovery.psm1') -Force
function New-Evidence {return [pscustomobject]@{Status='paused';CleanupConfirmed=$true;PausedForConfiguration=$true;EndReason='configuration_pause';ErrorCode='';FailureStage='';StreamMilliseconds=0;Answered=$false}}
$status=[pscustomobject]@{runtime_state='error';error_code='service_line_requires_inspection';instance_id=[guid]::NewGuid().ToString('N');observed_at=[DateTimeOffset]::UtcNow.ToString('o')}
$start=[DateTimeOffset]::UtcNow.AddMinutes(-2);$written=[DateTimeOffset]::UtcNow.AddMinutes(-1)
Assert-TelephonyCleanPauseRecovery $status (New-Evidence) 0 $start $written
foreach($case in @('active','unclean','answered','old-report','stale-status','wrong-reason')){
 $result=New-Evidence;$calls=0;$report=$written;$saved=$status.observed_at
 if($case -eq 'active'){$calls=1};if($case -eq 'unclean'){$result.CleanupConfirmed=$false};if($case -eq 'answered'){$result.Answered=$true};if($case -eq 'old-report'){$report=$start.AddSeconds(-1)};if($case -eq 'stale-status'){$status.observed_at=[DateTimeOffset]::UtcNow.AddSeconds(-20).ToString('o')};if($case -eq 'wrong-reason'){$result.EndReason='normal_hangup'}
 $failed=$false;try{Assert-TelephonyCleanPauseRecovery $status $result $calls $start $report}catch{$failed=$true};$status.observed_at=$saved
 if(-not $failed){throw ('Unsafe recovery accepted: '+$case)}
}
Write-Output 'PASS: fresh owned zero-call clean pre-answer pause accepted; active calls, unconfirmed cleanup, answered call, older engine report, stale state and unrelated hangup refused. No service stopped.'

foreach($case in @('ready','blocked','pause-race','active','busy','became-busy','changed-instance','cleanup-progress','persistent-busy')){
 $trial=@{requested=0;reads=0;case=$case;instance=[guid]::NewGuid().ToString('N')}
 $read={
  $trial.reads++;$mode=if($trial.case -eq 'blocked'){'error'}elseif($trial.case -eq 'busy'){'busy'}else{'ready'}
  if($trial.reads -gt 1 -and $trial.case -eq 'pause-race'){$mode='error'}
  if($trial.reads -gt 1 -and $trial.case -eq 'became-busy'){$mode='busy'}
  if($trial.case -eq 'persistent-busy' -and $trial.reads -gt 1){$mode='busy'}
  if($trial.case -eq 'cleanup-progress' -and $trial.reads -eq 2){$mode='busy'}
  if($trial.case -eq 'cleanup-progress' -and $trial.reads -ge 3){$mode='error'}
  $instance=$trial.instance;if($trial.reads -gt 1 -and $trial.case -eq 'changed-instance'){$instance=[guid]::NewGuid().ToString('N')}
  [pscustomobject]@{active_calls=$(if($trial.case -eq 'active' -or ($trial.case -eq 'became-busy' -and $trial.reads -gt 1)){1}else{0});status=[pscustomobject]@{runtime_state=$mode;error_code=$(if($mode -eq 'error'){'service_line_requires_inspection'}else{''});instance_id=$instance;observed_at=[DateTimeOffset]::UtcNow.ToString('o')}}
 }
 $pause={$trial.requested++;if($trial.case -in @('pause-race','became-busy','changed-instance','cleanup-progress','persistent-busy')){throw 'Controlled old maintenance failure'}}
 $failed=$false;$normal=$null;try{$normal=Request-TelephonyRecoveryPause -ReadSnapshot $read -RequestPause $pause}catch{$failed=$true}
 if($case -eq 'ready' -and ($failed -or -not $normal -or $trial.requested -ne 1)){throw 'Ready receiver did not use normal pause'}
 if($case -eq 'blocked' -and ($failed -or $normal -or $trial.requested -ne 0)){throw 'Blocked receiver bypassed its evidence path'}
 if($case -eq 'pause-race' -and ($failed -or $normal -or $trial.requested -ne 1)){throw 'Old cleanup race was not routed to strict evidence recovery'}
 if($case -eq 'cleanup-progress' -and ($failed -or $normal -or $trial.reads -lt 3)){throw 'Zero-call cleanup progress was mistaken for a confirmed active call'}
 if($case -in @('active','busy','became-busy','changed-instance','persistent-busy') -and -not $failed){throw ('Unsafe ready transition accepted: '+$case)}
}
Write-Output 'PASS: ready receiver uses official maintenance; existing/transitioned blocked state requires separate cleanup evidence; active/busy/new instance cannot reach recovery stop.'

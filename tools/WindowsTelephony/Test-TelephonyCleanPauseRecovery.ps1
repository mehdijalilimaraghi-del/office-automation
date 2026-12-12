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

#requires -Version 5.1
$ErrorActionPreference='Stop'
function Assert-TelephonyCleanPauseRecovery {
 param($Status,$Result,[int]$ActiveCalls,[DateTimeOffset]$EngineStarted,[DateTimeOffset]$ReportWritten)
 $age=([DateTimeOffset]::UtcNow-[DateTimeOffset]::Parse($Status.observed_at)).TotalSeconds
 if($Status.runtime_state -ne 'error' -or $Status.error_code -ne 'service_line_requires_inspection' -or $Status.instance_id -notmatch '\A[a-f0-9]{32}\z' -or $age -lt 0 -or $age -gt 6){throw 'Fresh blocked-line status required.'}
 if($ActiveCalls -ne 0){throw 'An active PBX call exists.'}
 if($ReportWritten -lt $EngineStarted -or $ReportWritten -gt [DateTimeOffset]::UtcNow.AddSeconds(5)){throw 'Cleanup report is not from this engine lifetime.'}
 if($Result.Status -ne 'paused' -or -not $Result.CleanupConfirmed -or -not $Result.PausedForConfiguration -or $Result.EndReason -ne 'configuration_pause' -or $Result.ErrorCode -or $Result.FailureStage -or $Result.StreamMilliseconds -ne 0 -or $Result.Answered){throw 'Confirmed pre-call configuration-pause cleanup required.'}
}


function Request-TelephonyRecoveryPause {
 [CmdletBinding()]param([Parameter(Mandatory=$true)][scriptblock]$ReadSnapshot,[Parameter(Mandatory=$true)][scriptblock]$RequestPause)
 $first=& $ReadSnapshot;$state=$first.status
 $age=([DateTimeOffset]::UtcNow-[DateTimeOffset]::Parse($state.observed_at)).TotalSeconds
 if($first.active_calls -ne 0 -or $state.instance_id -notmatch '\A[a-f0-9]{32}\z' -or $age -lt 0 -or $age -gt 6){throw 'Fresh zero-call service state required.'}
 if($state.runtime_state -eq 'error' -and $state.error_code -eq 'service_line_requires_inspection'){return $false}
 if($state.runtime_state -ne 'ready' -or $state.error_code){throw 'Receiver is not ready for a normal maintenance request.'}
 try{& $RequestPause;return $true}catch{
  $failure=$_;$watch=[Diagnostics.Stopwatch]::StartNew()
  while($watch.ElapsedMilliseconds -lt 8000){
   $next=& $ReadSnapshot;$state=$next.status
   $age=([DateTimeOffset]::UtcNow-[DateTimeOffset]::Parse($state.observed_at)).TotalSeconds
   if($next.active_calls -ne 0 -or $state.instance_id -ne $first.status.instance_id){throw 'Call or service instance changed during maintenance.'}
   if($age -ge 0 -and $age -le 6 -and $state.runtime_state -eq 'error' -and $state.error_code -eq 'service_line_requires_inspection'){return $false}
   # Old workers can publish busy during serial cleanup. This is observation only;
   # no stop is allowed until normal acknowledgement or strict clean-pause evidence.
   Start-Sleep -Milliseconds 100
  }
  throw $failure
 }
}
Export-ModuleMember -Function Assert-TelephonyCleanPauseRecovery,Request-TelephonyRecoveryPause

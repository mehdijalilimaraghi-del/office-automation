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
Export-ModuleMember -Function Assert-TelephonyCleanPauseRecovery

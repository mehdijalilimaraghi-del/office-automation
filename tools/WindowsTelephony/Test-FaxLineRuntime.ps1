#requires -Version 5.1
$ErrorActionPreference='Stop'
Add-Type -Path (Join-Path $PSScriptRoot 'VoiceDiagnostics.cs')
Import-Module (Join-Path $PSScriptRoot 'PbxLab/PbxLab.psm1') -Force -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyConnection.psm1') -Force -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyLineRuntime.psm1') -Force -DisableNameChecking
$root=Join-Path $env:TEMP ('office-fax-line-'+[guid]::NewGuid().ToString('N'));$null=New-PbxLabProfile -Root $root -BindAddress '127.0.0.1'
$directory=Initialize-TelephonyPrivateDirectory -Path (Join-Path $root 'storage/fax-jobs');$attempt=[guid]::NewGuid()
Write-TelephonyPrivateJson (Join-Path $directory 'dispatch.json') @{binding=('b'*64);status='authorized';attempt_id=$attempt.ToString('D');job=@{id=7;destination_number='02112345678'}}
& (Get-Module TelephonyLineRuntime) {function script:Get-TelephonyConnectionBinding {param($DataRoot) return ('b'*64)}}
$global:FaxLineCheck=@{starts=0;run=$null}
function New-FaxRuntime {
 $run=@{session=$null;finished=$true;hasModemPort=$true;desktopBusy=$false;wantClose=$false;stopping=$false;nextStart=$null;profile=[pscustomobject]@{fax=[pscustomobject]@{enabled=$true};outgoing=[pscustomobject]@{enabled=$false}}}
 Initialize-TelephonyLineRuntime $run $run.profile;$run.line.incomingDesired=$true;return $run
}
$start=[pscustomobject]@{Enabled=$true};$start|Add-Member ScriptMethod PerformClick {$global:FaxLineCheck.starts++;Enter-TelephonyLineSession $global:FaxLineCheck.run}
$run=New-FaxRuntime;$global:FaxLineCheck.run=$run
Queue-TelephonyFaxDispatch $run $start 'TEST' $root
if($global:FaxLineCheck.starts -ne 1 -or -not $run.line.active.Fax -or -not $run.line.arbiter.Owns($attempt,[OfficeAutomation.Telephony.Diagnostics.TelephonyLinePurpose]::FaxSend)){throw 'Idle fax did not acquire a dedicated line lease'}
Update-TelephonyLineRuntime $run $start
if($global:FaxLineCheck.starts -ne 1){throw 'Active fax was replayed'}
[void]$run.line.arbiter.Complete($attempt,$true)
[void](Complete-TelephonyLineSession $run ([pscustomobject]@{CleanupConfirmed=$true;Status='bridged';RingDetected=$false}) $true $start)
if($run.line.active -or $run.line.direction -ne 'incoming' -or -not $run.nextStart){throw 'Fax completion did not restore reception intent'}
$run=New-FaxRuntime;$global:FaxLineCheck.run=$run
$run.line.receiver=[guid]::NewGuid();$null=$run.line.arbiter.BeginListening($run.line.receiver)
$run.session=[pscustomobject]@{Completed=$false;Progress='waiting_ring';paused=$false};$run.session|Add-Member ScriptMethod RequestIdlePause {param($reason) $this.paused=$true}
Queue-TelephonyFaxDispatch $run $start 'TEST' $root
if(-not $run.session.paused -or -not $run.line.pending -or $run.line.arbiter.Owns($attempt,[OfficeAutomation.Telephony.Diagnostics.TelephonyLinePurpose]::FaxSend)){throw 'Fax took a listening modem before cleanup'}
$run.session.Progress='connecting_pbx';Update-TelephonyLineRuntime $run $start
if($run.line.pending -or $run.line.arbiter.State -ne [OfficeAutomation.Telephony.Diagnostics.TelephonyLineState]::IncomingCall){throw 'An incoming ring did not preempt the pending fax'}
if($global:FaxLineCheck.starts -ne 1){throw 'Incoming preemption started a fax'}
Write-Output 'PASS: fax-only line ownership, no active replay, reception resumption, listener cleanup boundary and incoming-ring priority; no modem or network.'

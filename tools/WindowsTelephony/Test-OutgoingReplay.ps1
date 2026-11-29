#requires -Version 5.1
$ErrorActionPreference='Stop'
Add-Type -Path (Join-Path $PSScriptRoot 'VoiceDiagnostics.cs')
Import-Module (Join-Path $PSScriptRoot 'TelephonyLineRuntime.psm1') -Force -DisableNameChecking
$global:ReplayCheck=@{starts=0;run=@{session=$null;finished=$true;hasModemPort=$true;desktopBusy=$false;wantClose=$false;stopping=$false;nextStart=$null}}
$run=$global:ReplayCheck.run
Initialize-TelephonyLineRuntime $run ([pscustomobject]@{outgoing=[pscustomobject]@{enabled=$false}})
$first=[guid]::NewGuid();$second=[guid]::NewGuid()
$snapshot=[pscustomobject]@{UtcTicks=[datetime]::UtcNow.Ticks;Pending=@([pscustomobject]@{Channel=$first;Extension='1001';Number='01234567890'});Channels=@($first)}
$snapshot|Add-Member -MemberType ScriptMethod -Name Contains -Value {param([guid]$id)return $id -in $this.Channels}
$run.line.monitor=[pscustomobject]@{Snapshot=$snapshot}
$start=[pscustomobject]@{Enabled=$true}
$start|Add-Member -MemberType ScriptMethod -Name PerformClick -Value {$global:ReplayCheck.starts++;Enter-TelephonyLineSession $global:ReplayCheck.run}
Update-TelephonyLineRuntime $run $start
if($global:ReplayCheck.starts -ne 1 -or $run.line.active.Channel -ne $first){throw 'First request was not started'}
[void]$run.line.arbiter.Complete($first,$true)
[void](Complete-TelephonyLineSession $run ([pscustomobject]@{CleanupConfirmed=$true;Status='bridged';RingDetected=$false}) $true $start)
# A delayed background observation still reports the same parked request.
Update-TelephonyLineRuntime $run $start
Update-TelephonyLineRuntime $run $start
if($global:ReplayCheck.starts -ne 1 -or $run.line.active){throw 'Completed request was started again from a stale snapshot'}
$snapshot.Channels=@();$snapshot.Pending=@();$snapshot.UtcTicks=[datetime]::UtcNow.Ticks
Update-TelephonyLineRuntime $run $start
if($run.line.handled.Count){throw 'Completed channel history was not bounded by live channels'}
$snapshot.Channels=@($second);$snapshot.Pending=@([pscustomobject]@{Channel=$second;Extension='1001';Number='01234567890'});$snapshot.UtcTicks=[datetime]::UtcNow.Ticks
Update-TelephonyLineRuntime $run $start
if($global:ReplayCheck.starts -ne 2 -or $run.line.active.Channel -ne $second){throw 'A genuinely new call was incorrectly blocked'}
Write-Output 'PASS: stale parked snapshots cannot restart a completed outgoing request; new calls remain allowed and completed-channel history is pruned.'

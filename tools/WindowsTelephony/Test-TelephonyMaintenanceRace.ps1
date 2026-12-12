#requires -Version 5.1
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'TelephonyMaintenance.psm1') -Force
Import-Module (Join-Path $PSScriptRoot 'TelephonyHistory.psm1') -Force -DisableNameChecking
$root=Join-Path $env:TEMP ('office-maintenance-race-'+[guid]::NewGuid().ToString('N'));[void][IO.Directory]::CreateDirectory($root)
try{
 $instance=[guid]::NewGuid().ToString('N');$id=[guid]::NewGuid().ToString('N')
 $request=@{id=$id;instance_id=$instance;expires_at=[DateTimeOffset]::UtcNow.AddSeconds(30).ToString('o')}
 [IO.File]::WriteAllText((Join-Path $root 'maintenance-request.json'),($request|ConvertTo-Json))
 $session=[pscustomobject]@{Completed=$false;Progress='cleanup'};$session|Add-Member ScriptMethod RequestIdlePause {}
 $run=@{instance_id=$instance;maintenanceId=$id;maintenanceReady=$false;pauseForMaintenance=$true;desktopBusy=$true;session=$session;line=@{blocked=$false;pending=$null;active=$null};finished=$false;lastResult=$null;wantClose=$false;nextStart=$null}
 $signal=[pscustomobject]@{Requested=$false}
 Update-TelephonyServiceMaintenance $run $signal $root 0 $false
 if(-not $run.pauseForMaintenance -or -not $run.desktopBusy){throw 'Owned cleanup was mistaken for a busy call and lost its maintenance intent'}
 $ack=Join-Path $root 'maintenance-ack.json';if(Test-Path $ack){$reply=[IO.File]::ReadAllText($ack)|ConvertFrom-Json;if($reply.state -eq 'ready'){throw 'Maintenance ready before cleanup finished'}}
 $session.Completed=$true;$run.finished=$true;$run.lastResult=[pscustomobject]@{CleanupConfirmed=$true}
 Update-TelephonyServiceMaintenance $run $signal $root 0 $false
 $reply=[IO.File]::ReadAllText($ack)|ConvertFrom-Json
 if($reply.state -ne 'ready' -or $reply.id -ne $id){throw 'Confirmed owned cleanup never acknowledged'}
 $run.maintenanceReady=$false;$run.session=$session;$session.Completed=$false;$session.Progress='talking';$run.pauseForMaintenance=$false;$run.maintenanceId=$null
 Update-TelephonyServiceMaintenance $run $signal $root 0 $false
 $reply=[IO.File]::ReadAllText($ack)|ConvertFrom-Json
 if($reply.state -ne 'busy' -or $run.pauseForMaintenance){throw 'Unowned active session was allowed to pause'}
 Write-Output 'PASS: owned maintenance cleanup is not mistaken for an active call, ready requires completed cleanup, unowned active session remains protected.'
}finally{
 $resolved=[IO.Path]::GetFullPath($root);$prefix=[IO.Path]::GetFullPath($env:TEMP).TrimEnd('\')+'\office-maintenance-race-'
 if($resolved.StartsWith($prefix,[StringComparison]::OrdinalIgnoreCase)){Remove-Item -LiteralPath $resolved -Recurse -Force}
}

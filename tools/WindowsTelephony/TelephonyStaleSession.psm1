#requires -Version 5.1
$ErrorActionPreference='Stop'
function Repair-TelephonyStaleSession {
 [CmdletBinding()]param([Parameter(Mandatory=$true)][string]$LabRoot,[Parameter(Mandatory=$true)][scriptblock]$StopReceiver)
 $sessionPath=Join-Path $LabRoot 'lab-session.json';$profilePath=Join-Path $LabRoot 'lab-state.json'
 $session=[IO.File]::ReadAllText($sessionPath)|ConvertFrom-Json
 $profile=[IO.File]::ReadAllText($profilePath)|ConvertFrom-Json
 if(-not $session.profile_id -or $session.profile_id -ne $profile.profile_id){throw 'Profile/session mismatch. Nothing changed.'}
 $original=(Get-FileHash -LiteralPath $sessionPath).Hash
 $profileHash=(Get-FileHash -LiteralPath $profilePath).Hash
 $candidate=Get-Process -Id $session.process_id -ErrorAction SilentlyContinue
 if($candidate -and $candidate.ProcessName -eq 'FreeSwitchConsole'){throw 'Recorded engine still exists. Nothing changed.'}
 if(Get-Process -Name FreeSwitchConsole -ErrorAction SilentlyContinue){throw 'An engine exists. Nothing changed.'}
 & $StopReceiver
 if(Get-Process -Name FreeSwitchConsole -ErrorAction SilentlyContinue){throw 'Engine appeared during maintenance. Session retained.'}
 if((Get-FileHash -LiteralPath $sessionPath).Hash -ne $original -or (Get-FileHash -LiteralPath $profilePath).Hash -ne $profileHash){throw 'State changed during maintenance. Session retained.'}
 $backup=Join-Path $LabRoot ('lab-session.stale-'+[DateTime]::UtcNow.ToString('yyyyMMdd-HHmmss')+'-'+[guid]::NewGuid().ToString('N')+'.json')
 Move-Item -LiteralPath $sessionPath -Destination $backup -ErrorAction Stop
 return [pscustomobject]@{repaired=$true;backup=$backup}
}
Export-ModuleMember -Function Repair-TelephonyStaleSession

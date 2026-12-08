#requires -Version 5.1
param([string]$LabRoot,[string]$RuntimeDirectory)
$ErrorActionPreference='Stop'
function Stop-FailedGreetingService([string]$Root,[string]$Runtime){
 Import-Module (Join-Path $Runtime 'TelephonyConfiguration.psm1') -DisableNameChecking
 $status=[IO.File]::ReadAllText((Join-Path $Root 'service-status.json'))|ConvertFrom-Json
 $failure=[IO.File]::ReadAllText((Join-Path $Root 'service-last-error.json'))|ConvertFrom-Json
 $age=([DateTimeOffset]::UtcNow-[DateTimeOffset]::Parse($status.observed_at)).TotalSeconds
 if($status.error_code -ne 'service_runtime_failed' -or $failure.message -notlike '*Configured greeting exceeds the bounded duration*' -or $status.instance_id -ne $failure.instance_id -or $age -lt 0 -or $age -gt 120){throw 'Fresh matching greeting failure is required. No service stopped.'}
 $pbx=Get-TelephonyPbxStatus -LabRoot (Join-Path $Root 'PbxLab')
 if(-not $pbx.configured -or $pbx.active_calls -ne 0){throw 'Finish active calls before updating. No service stopped.'}
 $service=Get-Service OfficeAutomationTelephony -ErrorAction Stop
 if($service.Status -ne 'Stopped'){Stop-Service OfficeAutomationTelephony -ErrorAction Stop;$service.WaitForStatus('Stopped',[timespan]::FromSeconds(60))}
 # The worker owns graceful engine cleanup. Never stop/kill an orphan process here.
 $pbx=Get-TelephonyPbxStatus -LabRoot (Join-Path $Root 'PbxLab')
 if($pbx.running){throw 'PBX has not finished cleanup. No forced shutdown was performed.'}
}
try {
 $mutex=$null
 if([Threading.Mutex]::TryOpenExisting('Local\OfficeAutomation.Telephony.Desktop',[ref]$mutex)){$mutex.Dispose();throw 'Close the telephony application and finish calls first. Nothing was stopped.'}
 $registration=Get-ItemProperty 'HKLM:\SOFTWARE\OfficeAutomation\Telephony' -ErrorAction SilentlyContinue
 if($registration){
  if($registration.OwnerSid -ne [Security.Principal.WindowsIdentity]::GetCurrent().User.Value){throw 'Use the original Windows owner account. No service stopped.'}
  Stop-FailedGreetingService ([string]$registration.StateRoot) ([string]$registration.InstallRoot)
  Write-Output 'Failed greeting service stopped after verified zero active calls. Settings/passwords unchanged.'
  return
 }
 if(-not $LabRoot){$LabRoot=Join-Path $env:LOCALAPPDATA 'OfficeAutomation/Telephony/PbxLab'}
 if(-not $RuntimeDirectory){
  $RuntimeDirectory=(Get-ItemProperty -LiteralPath 'HKCU:\Software\Microsoft\Windows\CurrentVersion\Uninstall\OfficeAutomation.Telephony' -Name InstallLocation -ErrorAction SilentlyContinue).InstallLocation
  if(-not $RuntimeDirectory -or -not(Test-Path -LiteralPath (Join-Path $RuntimeDirectory 'PbxLab.psm1'))){
   $desktop=Join-Path $env:LOCALAPPDATA 'OfficeAutomation/Telephony/Desktop';$id=([IO.File]::ReadAllText((Join-Path $desktop 'current-release.txt'))).Trim()
   if($id -notmatch '\A[0-9]{14}-[a-f0-9]{8}\z'){throw 'Invalid installed release. Nothing was stopped.'}
   $RuntimeDirectory=Join-Path $desktop ('Releases/'+$id)
  }
 }
 Import-Module (Join-Path $RuntimeDirectory 'PbxLab.psm1') -Force -DisableNameChecking
 $state=Read-PbxLabState $LabRoot;$session=Get-Content -LiteralPath (Join-Path $LabRoot 'lab-session.json') -Raw|ConvertFrom-Json
 if($session.profile_id -ne $state.profile_id){throw 'Profile/session mismatch. Nothing was stopped.'}
 $process=Get-Process -Id $session.process_id -ErrorAction SilentlyContinue
 if(-not $process){Write-Output 'PBX is already stopped. You can run the installer.';exit 0}
 if($process.Path -ne $session.binary_path -or $process.StartTime.ToUniversalTime().Ticks -ne $session.process_start_ticks){throw 'Process identity changed. Nothing was stopped.'}
 $calls=Invoke-PbxLabCommand $state 'show calls as json'|ConvertFrom-Json
 if('row_count' -notin $calls.PSObject.Properties.Name -or [string]$calls.row_count -notmatch '\A[0-9]+\z'){throw 'Cannot verify active calls. Nothing was stopped.'}
 if([int]$calls.row_count -gt 0){throw 'Active calls exist. Finish them and try again. Nothing was stopped.'}
 Invoke-PbxLabCommand $state 'fsctl shutdown elegant'|Out-Null
 if(-not $process.WaitForExit(15000)){throw 'PBX is still finishing shutdown. No forced termination was performed. Wait before installing.'}
 Write-Output 'PBX stopped normally. You can now run the installer. Settings and passwords were not changed.'
} catch {Write-Host ('ERROR: '+$_.Exception.Message) -ForegroundColor Red;exit 1}
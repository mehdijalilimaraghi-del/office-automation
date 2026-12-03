#requires -Version 5.1
param([string]$LabRoot,[string]$RuntimeDirectory)
$ErrorActionPreference='Stop'
try {
 $mutex=$null
 if([Threading.Mutex]::TryOpenExisting('Local\OfficeAutomation.Telephony.Desktop',[ref]$mutex)){$mutex.Dispose();throw 'Close the telephony application and finish calls first. Nothing was stopped.'}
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
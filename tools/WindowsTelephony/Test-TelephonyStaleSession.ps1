#requires -Version 5.1
$ErrorActionPreference='Stop'
$root=Join-Path $env:TEMP ('office-stale-session-test-'+[guid]::NewGuid().ToString('N'));[void][IO.Directory]::CreateDirectory($root)
$repair=Import-Module (Join-Path $PSScriptRoot 'TelephonyStaleSession.psm1') -Force -PassThru
$config=Import-Module (Join-Path $PSScriptRoot 'TelephonyConfiguration.psm1') -Force -PassThru -DisableNameChecking
try{
 foreach($module in @($repair,$config)){
  & $module {
   $script:mode='stale'
   function script:Get-Process {param($Id,$Name,$ErrorAction)
    if($Name){if($script:mode -in @('owned','wrongTicks','orphan','appeared')){return [pscustomobject]@{Id=77;ProcessName='FreeSwitchConsole'}};return}
    if($script:mode -eq 'missing'){return}
    if($script:mode -in @('owned','wrongTicks')){return [pscustomobject]@{Id=77;ProcessName='FreeSwitchConsole';Path='C:\Fixture\FreeSwitchConsole.exe';StartTime=[datetime]::new(638000000000000000,[DateTimeKind]::Utc)}}
    return [pscustomobject]@{Id=77;ProcessName='powershell';Path=$null}
   }
  }
 }
 $profile=Join-Path $root 'lab-state.json';$session=Join-Path $root 'lab-session.json'
 [IO.File]::WriteAllText($profile,'{"profile_id":"fixture","accounts":[{"password":"synthetic-only"}]}')
 $profileHash=(Get-FileHash $profile).Hash
 function New-Session([long]$Ticks=638000000000000000){[IO.File]::WriteAllText($session,(@{profile_id='fixture';process_id=77;process_start_ticks=$Ticks;binary_path='C:\Fixture\FreeSwitchConsole.exe'}|ConvertTo-Json))}
 & $config {function script:Read-PbxLabState {param($Root) [pscustomobject]@{profile_id='fixture'}};function script:Invoke-PbxLabCommand {param($State,$Command) '{"row_count":2}'}}
 New-Session
 $s=Get-TelephonyPbxStatus -LabRoot $root
 if($s.running -or $s.active_calls -ne 0){throw 'Reused unrelated PID was treated as engine'}
 & $config {$script:mode='owned'}
 $s=Get-TelephonyPbxStatus -LabRoot $root
 if(-not $s.running -or $s.active_calls -ne 2){throw 'Owned active engine lost its calls'}
 foreach($mode in @('wrongTicks','orphan')){
  & $config {param($Mode) $script:mode=$Mode} $mode
  if($mode -eq 'wrongTicks'){New-Session 638000000000000001}
  $failed=$false;try{Get-TelephonyPbxStatus -LabRoot $root|Out-Null}catch{$failed=$true}
  if(-not $failed){throw ('Unsafe engine identity accepted: '+$mode)}
 }
 New-Session
 foreach($mode in @('owned','orphan')){
  & $repair {param($Mode) $script:mode=$Mode} $mode
  $failed=$false;try{Repair-TelephonyStaleSession -LabRoot $root -StopReceiver {throw 'Stop callback must not run'}|Out-Null}catch{$failed=$true}
  if(-not $failed -or -not(Test-Path $session)){throw 'Live or orphan engine was modified'}
 }
 & $repair {$script:mode='stale'}
 $failed=$false;try{Repair-TelephonyStaleSession -LabRoot $root -StopReceiver {& $repair {$script:mode='appeared'}}|Out-Null}catch{$failed=$true}
 if(-not $failed -or -not(Test-Path $session)){throw 'Engine race discarded session'}
 & $repair {$script:mode='stale'}
 $failed=$false;try{Repair-TelephonyStaleSession -LabRoot $root -StopReceiver {New-Session 638000000000000002}|Out-Null}catch{$failed=$true}
 if(-not $failed -or -not(Test-Path $session)){throw 'Concurrent session change discarded session'}
 New-Session;$before=(Get-FileHash $session).Hash
 $script:stopped=$false
 $fixed=Repair-TelephonyStaleSession -LabRoot $root -StopReceiver {$script:stopped=$true}
 if(-not $script:stopped -or (Test-Path $session) -or (Get-FileHash $fixed.backup).Hash -ne $before -or (Get-FileHash $profile).Hash -ne $profileHash){throw 'Stale repair did not preserve original files'}
 Write-Output 'PASS: stale unrelated PID, owned active calls, wrong start time, orphan engine, engine/session races, normal-stop callback and byte-exact archive/profile preservation. No real service/process stopped.'
}finally{
 Remove-Module $repair,$config -ErrorAction SilentlyContinue
 $resolved=[IO.Path]::GetFullPath($root);$prefix=[IO.Path]::GetFullPath($env:TEMP).TrimEnd('\')+'\office-stale-session-test-'
 if($resolved.StartsWith($prefix,[StringComparison]::OrdinalIgnoreCase)){Remove-Item -LiteralPath $resolved -Recurse -Force}
}

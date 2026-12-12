#requires -Version 5.1
param([Parameter(Mandatory=$true)][string]$EngineDirectory,[Parameter(Mandatory=$true)][string]$DspDirectory)
$ErrorActionPreference='Stop'
$modules=@('PbxLab/PbxLab.psm1','TelephonyLineRuntime.psm1','TelephonyHistory.psm1','TelephonyConnection.psm1','TelephonyServiceRuntime.psm1','TelephonyMaintenance.psm1')
foreach($module in $modules){Import-Module (Join-Path $PSScriptRoot $module) -Force -DisableNameChecking}
Add-Type -Path @((Join-Path $PSScriptRoot 'VoiceDiagnostics.cs'),(Join-Path $PSScriptRoot 'VoiceDiagnostics.Tests.cs'),(Join-Path $PSScriptRoot 'LocalSipAudioEndpoint.cs'),(Join-Path $PSScriptRoot 'ModemGreetingBridge.cs'),(Join-Path $PSScriptRoot 'GreetingPrompt.cs'),(Join-Path $PSScriptRoot 'GreetingModeComparison.cs'),(Join-Path $PSScriptRoot 'ModemLineEcho.cs'),(Join-Path $PSScriptRoot 'OutboundPbxControl.cs'),(Join-Path $PSScriptRoot 'PbxLab/tests/NativeSipSmoke.cs'))
$root=Join-Path $env:TEMP ('office-service-runtime-'+[guid]::NewGuid().ToString('N'));$run=$null
$global:ServiceTrialPorts=[Collections.Generic.List[object]]::new();$global:ServiceTrialIdle=$false
& (Get-Module TelephonyServiceRuntime) {
 function script:New-TelephonyVoicePort([string]$Name,[int]$BaudRate){$port=[DiagnosticFakePort]::new();$port.NoRing=$global:ServiceTrialIdle;$port.DuplexEventAfterWrites=90;$port.DuplexEvents=([string][char]16)+'b';$global:ServiceTrialPorts.Add($port);return $port}
}
try{
 $profile=New-PbxLabProfile -Root $root -BindAddress '127.0.0.1' -SipPort 15660;Set-PbxModemGateway -Root $root -Destination '1002';$profile=Read-PbxLabState $root
 & (Join-Path $PSScriptRoot 'PbxLab/Start-PbxLab.ps1') -LabRoot $root -EngineDirectory $EngineDirectory -NoBrowser -HideConsole
 $run=@{profile=$profile;session=$null;finished=$true;nextStart=$null;hasModemPort=$true;wantClose=$false;stopping=$false;desktopBusy=$false;lastResult=$null;pauseForConfiguration=$false;faxObserver=$null;endpoint=$null;echo=$null}
 [IO.File]::WriteAllText((Join-Path $root 'desktop-source.txt'),'automation')
 $profileHash=(Get-FileHash -LiteralPath (Join-Path $root 'lab-state.json')).Hash
 Initialize-TelephonyLineRuntime $run $profile;$signal=New-TelephonyServiceStartSignal
 for($call=0;$call -lt 2;$call++){
  $ready=[Threading.ManualResetEventSlim]::new();$seen=[Threading.ManualResetEventSlim]::new()
  try{
   $receiver=[NativeSipSmoke]::ReceiveIdentity($profile.sip_port,'1002',$profile.accounts[1].password,'anonymous',$null,$ready,$seen)
   if(-not $ready.Wait(5000)){throw 'Recipient registration failed'}
   $run.nextStart=$null
   Start-TelephonyServiceSession $run 'COM_FIXTURE' $root (Join-Path $root 'Connection') (Join-Path $DspDirectory 'libspeexdsp-1.dll') $true
   $watch=[Diagnostics.Stopwatch]::StartNew();while(-not $run.session.Completed -and $watch.ElapsedMilliseconds -lt 20000){Update-TelephonyLineRuntime $run $signal;Start-Sleep -Milliseconds 10}
   if(-not $run.session.Completed){$run.session.Cancel();throw 'Headless session did not finish'}
   $result=$run.session.Result
   if($result.Status -ne 'bridged' -or -not $result.CleanupConfirmed -or -not $seen.IsSet){throw ('Headless call failed: '+$result.ErrorCode)}
   Complete-TelephonyServiceSession $run $root $signal
   if(-not $run.finished -or -not $run.nextStart -or $run.line.blocked){throw 'Successful headless call did not rearm'}
   $count=@(Get-ChildItem -LiteralPath (Join-Path $root 'calls') -Filter 'modem-bridge-result-*.json').Count
   Complete-TelephonyServiceSession $run $root $signal
   if(@(Get-ChildItem -LiteralPath (Join-Path $root 'calls') -Filter 'modem-bridge-result-*.json').Count -ne $count){throw 'Headless completion duplicated reports'}
   if(-not $receiver.Wait(5000)){throw 'Recipient did not receive BYE'}
   $null=$receiver.Result
  }finally{$ready.Dispose();$seen.Dispose()}
 }
 if([IO.File]::ReadAllText((Join-Path $root 'desktop-source.txt')) -ne 'automation' -or (Get-FileHash -LiteralPath (Join-Path $root 'lab-state.json')).Hash -ne $profileHash){throw 'Offline calls changed mode, settings or extension credentials'}
 # Reproduce the owner's pre-ring failure through the actual service session factory.
 $longPrompt=Join-Path $root 'accepted-long-greeting.wav'
 [OfficeAutomation.Telephony.Diagnostics.VoiceCodec]::SaveWave($longPrompt,[byte[]]::new(31*8000))
 $run.profile.modem_gateway.destination='9197'
 $run.profile|Add-Member -NotePropertyName ivr -NotePropertyValue ([pscustomobject]@{enabled=$true;prompt_path=$longPrompt}) -Force
 $run.profile|Add-Member -NotePropertyName call_flow -NotePropertyValue ([pscustomobject]@{audio=[pscustomobject]@{closed=$longPrompt}}) -Force
 $global:ServiceTrialIdle=$true;$run.nextStart=$null;$run.session=$null
 Start-TelephonyServiceSession $run 'COM_FIXTURE' $root (Join-Path $root 'Connection') (Join-Path $DspDirectory 'libspeexdsp-1.dll') $true
 $watch=[Diagnostics.Stopwatch]::StartNew();while($run.session.Progress -ne 'waiting_ring' -and -not $run.session.Completed -and $watch.ElapsedMilliseconds -lt 8000){Start-Sleep -Milliseconds 10}
 $run.instance_id=[guid]::NewGuid().ToString('N');$run.pauseForMaintenance=$false
 $maintenance=@{id=[guid]::NewGuid().ToString('N');instance_id=$run.instance_id;expires_at=[DateTimeOffset]::UtcNow.AddSeconds(30).ToString('o')}
 & (Get-Module TelephonyHistory) {param($Path,$Value) Write-TelephonyHistoryJson $Path $Value} (Join-Path $root 'maintenance-request.json') $maintenance
 Update-TelephonyServiceMaintenance $run $signal $root 1 $false
 $ack=[IO.File]::ReadAllText((Join-Path $root 'maintenance-ack.json'))|ConvertFrom-Json
 if($ack.state -ne 'busy' -or $run.pauseForMaintenance -or $run.session.Completed){throw 'Maintenance interrupted an active PBX call'}
 Update-TelephonyServiceMaintenance $run $signal $root 0 $false
 $watch.Restart();while(-not $run.session.Completed -and $watch.ElapsedMilliseconds -lt 10000){Update-TelephonyServiceMaintenance $run $signal $root 0 $false;if(-not $run.pauseForMaintenance){throw 'Maintenance lost ownership while idle cleanup was in progress'};Start-Sleep -Milliseconds 10}
 if(-not $run.session.Completed -or -not $run.session.Result.PausedForConfiguration -or -not $run.session.Result.CleanupConfirmed){throw 'Idle service maintenance did not clean up safely'}
 Complete-TelephonyServiceSession $run $root $signal
 Update-TelephonyServiceMaintenance $run $signal $root 0 $false
 $ack=[IO.File]::ReadAllText((Join-Path $root 'maintenance-ack.json'))|ConvertFrom-Json
 if($ack.state -ne 'ready' -or $ack.id -ne $maintenance.id -or $signal.Requested -or $run.session){throw 'Maintenance readiness was not bound to confirmed cleanup'}
 $maintenance.expires_at=[DateTimeOffset]::UtcNow.AddSeconds(-1).ToString('o')
 & (Get-Module TelephonyHistory) {param($Path,$Value) Write-TelephonyHistoryJson $Path $Value} (Join-Path $root 'maintenance-request.json') $maintenance
 Update-TelephonyServiceMaintenance $run $signal $root 0 $false
 if($run.pauseForMaintenance -or $run.desktopBusy -or -not $signal.Requested){throw 'Expired maintenance did not rearm the receiver'}
 $maintenance.expires_at=[DateTimeOffset]::UtcNow.AddSeconds(30).ToString('o');$maintenance.instance_id=[guid]::NewGuid().ToString('N')
 & (Get-Module TelephonyHistory) {param($Path,$Value) Write-TelephonyHistoryJson $Path $Value} (Join-Path $root 'maintenance-request.json') $maintenance
 Update-TelephonyServiceMaintenance $run $signal $root 0 $false
 if($run.pauseForMaintenance){throw 'Stale service instance paused a new receiver'}
 Start-TelephonyServiceSession $run 'COM_FIXTURE' $root (Join-Path $root 'Connection') (Join-Path $DspDirectory 'libspeexdsp-1.dll') $true
 $watch.Restart();while($run.session.Progress -ne 'waiting_ring' -and -not $run.session.Completed -and $watch.ElapsedMilliseconds -lt 8000){Start-Sleep -Milliseconds 10}
 $run.stopping=$true;$run.wantClose=$true;Stop-TelephonyLineRuntime $run;$run.session.Cancel()
 $watch.Restart();while(-not $run.session.Completed -and $watch.ElapsedMilliseconds -lt 10000){Start-Sleep -Milliseconds 10}
 if(-not $run.session.Completed -or $run.session.Result.Answered -or -not $run.session.Result.CleanupConfirmed){throw 'Headless idle stop failed'}
 Complete-TelephonyServiceSession $run $root $signal
 if($run.nextStart){throw 'Stopped service rearmed'}
 if(@($global:ServiceTrialPorts|Where-Object {-not $_.Disposed}).Count){throw 'Headless runtime retained a modem port'}
 Write-Output 'PASS: headless runtime including accepted31-second initial/closed prompts, automation-mode offline cached-profile startup, two sequential real SIP calls without a reachable automation server with simulated modem and pinned DSP, durable single completion, rearm, active-call maintenance refusal, confirmed idle pause, expiry/instance protection and safe idle stop; no Windows service or physical line used.'
}finally{
 if($run){if($run.session -and -not $run.session.Completed){$run.session.Cancel();Start-Sleep -Milliseconds 200};Close-TelephonyLineRuntime $run}
 if(Test-Path -LiteralPath (Join-Path $root 'lab-session.json')){& (Join-Path $PSScriptRoot 'PbxLab/Stop-PbxLab.ps1') -LabRoot $root}
 Remove-Variable -Name ServiceTrialPorts,ServiceTrialIdle -Scope Global -ErrorAction SilentlyContinue
}

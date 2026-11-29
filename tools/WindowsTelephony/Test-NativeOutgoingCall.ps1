#requires -Version 5.1
param([Parameter(Mandatory=$true)][string]$EngineDirectory)
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'PbxLab/PbxLab.psm1') -Force -DisableNameChecking
Add-Type -Path @((Join-Path $PSScriptRoot 'VoiceDiagnostics.cs'),(Join-Path $PSScriptRoot 'VoiceDiagnostics.Tests.cs'),(Join-Path $PSScriptRoot 'LocalSipAudioEndpoint.cs'),(Join-Path $PSScriptRoot 'VoiceBridgeLifecycle.Tests.cs'),(Join-Path $PSScriptRoot 'OutboundPbxControl.cs'),(Join-Path $PSScriptRoot 'PbxLab/tests/NativeSipSmoke.cs'),(Join-Path $PSScriptRoot 'PbxLab/tests/NativeOutgoingCall.cs'))
$root=Join-Path $env:TEMP ('office-native-outbound-'+[guid]::NewGuid().ToString('N'))
$control=$null;$session=$null
try{
 $state=New-PbxLabProfile -Root $root -BindAddress '127.0.0.1' -SipPort 15660
 Set-PbxModemGateway -Root $root -Destination '1002'
 $configuration=[pscustomobject]@{schema_version=1;type='office_telephony_configuration';extensions=@([pscustomobject]@{number='1001';label='Allowed';allow_outbound=$true},[pscustomobject]@{number='1002';label='Denied';allow_outbound=$false});outgoing=[pscustomobject]@{enabled=$true;prefix='9'};ivr=[pscustomobject]@{enabled=$false;timeout_seconds=10;retries=2;operator_number=$null;choices=@();audio_file=$null}}
 Import-PbxOfficeConfiguration -Root $root -Configuration $configuration -SourceDirectory $root
 $state=Read-PbxLabState $root
 & (Join-Path $PSScriptRoot 'PbxLab/Start-PbxLab.ps1') -LabRoot $root -EngineDirectory $EngineDirectory -NoBrowser -HideConsole
 $control=[OfficeAutomation.Telephony.Bridge.OutboundPbxControl]::new($state.esl_port,$state.esl_secret,[string[]]@('1001'))
 $denied=[NativeOutgoingCall]::Start($state.sip_port,'1002',$state.accounts[1].password,'901234567890',$true)
 if(-not $denied.Wait(15000) -or $denied.Result.InternalCallAnswered){throw 'Unauthorized outbound caller was not denied'}
 $task=[NativeOutgoingCall]::Start($state.sip_port,'1001',$state.accounts[0].password,'901234567890',$false)
 $watch=[Diagnostics.Stopwatch]::StartNew();$request=$null
 while($watch.ElapsedMilliseconds -lt 10000 -and -not $task.IsCompleted){$pending=@($control.Pending([Threading.CancellationToken]::None));if($pending.Count){$request=$pending[0];break};Start-Sleep -Milliseconds 50}
 if(-not $request){if($task.IsFaulted){throw $task.Exception};throw 'No authenticated outbound request reached local control'}
 if($request.Extension -ne '1001' -or $request.Number -ne '01234567890'){throw 'Wrong external request identity or prefix handling'}
 $arbiter=[OfficeAutomation.Telephony.Diagnostics.TelephonyLineArbiter]::new()
 $id=[guid]::NewGuid();$null=$arbiter.Reserve($id,[OfficeAutomation.Telephony.Diagnostics.TelephonyLinePurpose]::OutgoingVoice)
 $sip=[OfficeAutomation.Telephony.Bridge.LocalSipAudioEndpoint]::ForOutgoingGateway($state.bind_address,$state.sip_port,$state.modem_gateway.password)
 $endpoint=[OfficeAutomation.Telephony.Bridge.OutboundPbxAudioEndpoint]::new($sip,$control,$request)
 $port=[DiagnosticFakePort]::new();$port.NoRing=$true
 $processor=[LifecycleDuplexProcessor]::new($port)
 $session=[OfficeAutomation.Telephony.Diagnostics.VoiceSession]::ForOutgoingCall($port,$root,$endpoint,$processor,$request.Number,$arbiter,$id)
 $session.Start();$wait=[Diagnostics.Stopwatch]::StartNew();while(-not $session.Completed -and $wait.ElapsedMilliseconds -lt 15000){Start-Sleep -Milliseconds 20}
 if(-not $session.Completed){throw 'Outgoing media trial timed out'}
 if(-not $task.Wait(15000)){throw 'Caller did not finish'};$call=$task.Result;$result=$session.Result
 if($result.Status -ne 'bridged' -or -not $result.DialAccepted -or -not $result.CleanupConfirmed -or -not $call.HangupAcknowledged -or $call.ReceivedPacketsA -lt 10 -or $sip.Metrics.ReceivedPackets -lt 10){throw ('Native outbound call/media/cleanup failed: '+$result.Status+'/'+$result.ErrorCode)}
 Write-Output 'PASS: authenticated allowed extension, denied unauthorized extension, prefix removal, bound gateway/channel bridge, simulated modem dial and two-way RTP/hangup; no real external call.'
}finally{
 if($session -and $session.Started -and -not $session.Completed){$session.Cancel();$watch=[Diagnostics.Stopwatch]::StartNew();while(-not $session.Completed -and $watch.ElapsedMilliseconds -lt 5000){Start-Sleep -Milliseconds 20}}
 if($control){$control.Dispose()}
 if(Test-Path -LiteralPath (Join-Path $root 'lab-session.json')){& (Join-Path $PSScriptRoot 'PbxLab/Stop-PbxLab.ps1') -LabRoot $root}
}

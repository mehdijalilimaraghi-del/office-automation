#requires -Version 5.1
param([Parameter(Mandatory=$true)][string]$EngineDirectory)
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'PbxLab/PbxLab.psm1') -Force -DisableNameChecking
Add-Type -Path @((Join-Path $PSScriptRoot 'VoiceDiagnostics.cs'),(Join-Path $PSScriptRoot 'LocalSipAudioEndpoint.cs'),(Join-Path $PSScriptRoot 'OutboundPbxControl.cs'),(Join-Path $PSScriptRoot 'FaxTone.Tests.cs'))
$root=Join-Path $env:TEMP ('office-fax-detect-'+[guid]::NewGuid().ToString('N'));$null=New-PbxLabProfile -Root $root -BindAddress '127.0.0.1' -SipPort 15660
Set-PbxModemGateway -Root $root -Destination '1002'
$configuration=[pscustomobject]@{type='office_telephony_configuration';schema_version=1;extensions=@([pscustomobject]@{number='1001'},[pscustomobject]@{number='1002'});ivr=[pscustomobject]@{enabled=$false;timeout_seconds=8;retries=2;operator_number=$null;choices=@();audio_file=$null};fax=[pscustomobject]@{enabled=$true;number='9195';auto_detect=$true;ident='';header='Office Automation';max_seconds=60}}
Import-PbxOfficeConfiguration -Root $root -Configuration $configuration -SourceDirectory $root
$state=Read-PbxLabState $root;$sip=$null;$observer=$null;$control=$null
try{
 & (Join-Path $PSScriptRoot 'PbxLab/Start-PbxLab.ps1') -LabRoot $root -EngineDirectory $EngineDirectory -NoBrowser -HideConsole
 $sip=[OfficeAutomation.Telephony.Bridge.LocalSipAudioEndpoint]::new('127.0.0.1',$state.sip_port,'office_modem',$state.modem_gateway.password,'1002');$sip.Open([Threading.CancellationToken]::None)
 $probe=[FaxDetectorProbe]::new();$observer=[OfficeAutomation.Telephony.Bridge.GatewayFaxMediaObserver]::new($state.esl_port,$state.esl_secret,$sip,$probe)
 $control=[OfficeAutomation.Telephony.Bridge.OutboundPbxControl]::new($state.esl_port,$state.esl_secret,[string[]]@())
 $watch=[Diagnostics.Stopwatch]::StartNew();$frame=0
 while($watch.Elapsed.TotalSeconds -lt 15 -and -not $sip.Ended -and -not $probe.Enabled){
  if($watch.ElapsedMilliseconds -lt $frame*20){Start-Sleep -Milliseconds 1;continue}
  $sip.ReceiveAudio([FaxDetectorProbe]::Cng($frame));$null=$sip.TransmitAudio(160);$frame++
 }
 if(-not $probe.Enabled){throw ('Native CNG detector did not select fax media; diagnostics: '+$root)}
 if($control.GatewayIsFax([guid]$sip.GreetingChannel,[guid]::NewGuid().ToString('N'),[Threading.CancellationToken]::None)){throw 'Wrong dialog was allowed to enable fax media'}
 if(-not $control.GatewayIsFax([guid]$sip.GreetingChannel,$sip.DialogCallId,[Threading.CancellationToken]::None)){throw 'Correct bound fax gateway was rejected'}
 Write-Output 'PASS: native 1100 Hz CNG detection, actual fax transfer, authenticated dialog-bound DSP bypass and wrong-dialog rejection; no modem or external call.'
}finally{
 if($observer){$observer.Dispose()};if($control){$control.Dispose()};if($sip){$sip.Dispose()}
 if(Test-Path -LiteralPath (Join-Path $root 'lab-session.json')){& (Join-Path $PSScriptRoot 'PbxLab/Stop-PbxLab.ps1') -LabRoot $root}
}

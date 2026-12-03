#requires -Version 5.1
param([Parameter(Mandatory=$true)][string]$EngineDirectory,[switch]$ExpiredDirectory,[switch]$NoMatch)
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'PbxLab/PbxLab.psm1') -Force -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyHistory.psm1') -Force -DisableNameChecking
Add-Type -Path @((Join-Path $PSScriptRoot 'VoiceDiagnostics.cs'),(Join-Path $PSScriptRoot 'LocalSipAudioEndpoint.cs'),(Join-Path $PSScriptRoot 'PbxLab/tests/NativeSipSmoke.cs'))
foreach($gateway in $(if($ExpiredDirectory){@($true)}else{@($true,$false)})){
 $root=Join-Path $env:TEMP ('office-caller-identity-'+[guid]::NewGuid().ToString('N'));$null=New-PbxLabProfile -Root $root -BindAddress '127.0.0.1' -SipPort 15660
 Set-PbxModemGateway -Root $root -Destination '1002';$state=Read-PbxLabState $root;$sip=$null;$ready=[Threading.ManualResetEventSlim]::new();$seen=[Threading.ManualResetEventSlim]::new()
 try{
  & (Join-Path $PSScriptRoot 'PbxLab/Start-PbxLab.ps1') -LabRoot $root -EngineDirectory $EngineDirectory -NoBrowser -HideConsole
  $expected=if($gateway){'+982112345678'}else{'1001'}
  $receiver=[NativeSipSmoke]::ReceiveIdentity($state.sip_port,'1002',$state.accounts[1].password,$expected,$(if($ExpiredDirectory){'!شرکت نمونه'}elseif($gateway){if($NoMatch){'ثبت نشده'}else{'شرکت نمونه'}}else{$null}),$ready,$seen)
  if(-not $ready.Wait(5000)){throw 'Identity receiver did not register'}
  $username=if($gateway){'office_modem'}else{'1001'};$password=if($gateway){$state.modem_gateway.password}else{$state.accounts[0].password}
  $sip=[OfficeAutomation.Telephony.Bridge.LocalSipAudioEndpoint]::new('127.0.0.1',$state.sip_port,$username,$password,'1002')
  $names=[Collections.Generic.Dictionary[string,string]]::new();if(-not $NoMatch){$names.Add('+982112345678','شرکت نمونه')};$sip.SetCallerDirectory($names,'98',$(if($ExpiredDirectory){[DateTimeOffset]::UtcNow.AddSeconds(-1)}else{[DateTimeOffset]::UtcNow.AddMinutes(5)}));$sip.SetCallerNumber('+982112345678');$sip.Open([Threading.CancellationToken]::None)
  $watch=[Diagnostics.Stopwatch]::StartNew()
  while(-not $seen.IsSet -and -not $receiver.IsCompleted -and $watch.ElapsedMilliseconds -lt 8000){$sip.ReceiveAudio([byte[]](255)*160);$null=$sip.TransmitAudio(160);Start-Sleep -Milliseconds 20}
  $sip.Dispose();$sip=$null
  if(-not $receiver.Wait(5000) -or -not $seen.IsSet){throw 'Recipient did not confirm caller identity'}
  $receiver.Result
  & (Join-Path $PSScriptRoot 'PbxLab/Stop-PbxLab.ps1') -LabRoot $root
  $null=Import-TelephonyCallHistory -LabRoot $root;$records=@(Get-TelephonyCallHistory -LabRoot $root)
  if($gateway -and ($records.Count -ne 1 -or $records[0].caller_number -ne '+982112345678')){throw 'Actual caller number was not retained in private call facts'}
  if(-not $gateway -and @($records|Where-Object caller_number -eq '+982112345678').Count){throw 'Ordinary extension spoofed an external caller number'}
 }finally{if($sip){$sip.Dispose()};$ready.Dispose();$seen.Dispose();if(Test-Path -LiteralPath (Join-Path $root 'lab-session.json')){& (Join-Path $PSScriptRoot 'PbxLab/Stop-PbxLab.ps1') -LabRoot $root}}
}
Write-Output 'PASS: actual native SIP caller-number delivery, private completion capture and ordinary-extension spoof rejection; no modem or external call.'

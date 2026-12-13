#requires -Version 5.1
param([Parameter(Mandatory=$true)][string]$EngineDirectory,[switch]$ExpiredDirectory,[switch]$NoMatch,[string]$CallerNumber='+982112345678',[string]$DirectoryNumber='+982112345678',[switch]$AmbiguousDirectory)
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'PbxLab/PbxLab.psm1') -Force -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyHistory.psm1') -Force -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyPresence.psm1') -Force -DisableNameChecking
Add-Type -Path @((Join-Path $PSScriptRoot 'VoiceDiagnostics.cs'),(Join-Path $PSScriptRoot 'LocalSipAudioEndpoint.cs'),(Join-Path $PSScriptRoot 'PbxLab/tests/NativeSipSmoke.cs'))
foreach($gateway in $(if($ExpiredDirectory){@($true)}else{@($true,$false)})){
 $root=Join-Path $env:TEMP ('office-caller-identity-'+[guid]::NewGuid().ToString('N'));$null=New-PbxLabProfile -Root $root -BindAddress '127.0.0.1' -SipPort 15660
 Set-PbxModemGateway -Root $root -Destination '1002';$state=Read-PbxLabState $root;$state.accounts[0]|Add-Member -NotePropertyName caller_display_name -NotePropertyValue 'همکار نمونه — مالی';& (Get-Module PbxLab) {param($root,$state) Write-LabConfiguration $root $state} $root $state;$sip=$null;$ready=[Threading.ManualResetEventSlim]::new();$seen=[Threading.ManualResetEventSlim]::new()
 try{
  & (Join-Path $PSScriptRoot 'PbxLab/Start-PbxLab.ps1') -LabRoot $root -EngineDirectory $EngineDirectory -NoBrowser -HideConsole
  $displayNumber=[OfficeAutomation.Telephony.Bridge.LocalSipAudioEndpoint]::DisplayCallerNumber($CallerNumber)
  $expected=if($gateway){$displayNumber}else{'1001'}
  $receiver=[NativeSipSmoke]::ReceiveIdentity($state.sip_port,'1002',$state.accounts[1].password,$expected,$(if($gateway){if($ExpiredDirectory -or $NoMatch -or $AmbiguousDirectory){('ثبت نشده ('+$displayNumber+')')}else{('شرکت نمونه ('+$displayNumber+')')}}else{'همکار نمونه — مالی'}),$ready,$seen)
  if(-not $ready.Wait(5000)){throw 'Identity receiver did not register'}
  $username=if($gateway){'office_modem'}else{'1001'};$password=if($gateway){$state.modem_gateway.password}else{$state.accounts[0].password}
  $sip=[OfficeAutomation.Telephony.Bridge.LocalSipAudioEndpoint]::new('127.0.0.1',$state.sip_port,$username,$password,'1002')
  $names=[Collections.Generic.Dictionary[string,string]]::new();if(-not $NoMatch){$names.Add($DirectoryNumber,'شرکت نمونه');if($AmbiguousDirectory){$names.Add('02112345678','نام دیگر')}};$sip.SetCallerDirectory($names,'98',$(if($ExpiredDirectory){[DateTimeOffset]::UtcNow.AddSeconds(-1)}else{[DateTimeOffset]::UtcNow.AddMinutes(5)}));$sip.SetCallerNumber($CallerNumber);$sip.Open([Threading.CancellationToken]::None)
  $watch=[Diagnostics.Stopwatch]::StartNew()
  while(-not $seen.IsSet -and -not $receiver.IsCompleted -and $watch.ElapsedMilliseconds -lt 8000){$sip.ReceiveAudio([byte[]](255)*160);$null=$sip.TransmitAudio(160);Start-Sleep -Milliseconds 20}
  if($receiver.IsFaulted){throw $receiver.Exception}
  $presenceWatch=[Diagnostics.Stopwatch]::StartNew()
  do{$sip.ReceiveAudio([byte[]](255)*160);$null=$sip.TransmitAudio(160);$presence=Get-TelephonyPresence -LabRoot $root -IncludeCrm;if(@($presence.extensions|Where-Object {$_.number -eq '1002' -and $_.state -eq 'busy'}).Count){break};Start-Sleep -Milliseconds 100}while($presenceWatch.ElapsedMilliseconds -lt 2500)
  if(@($presence.extensions|Where-Object {$_.number -eq '1002' -and $_.state -eq 'busy'}).Count -ne 1){$debugChannels=Invoke-PbxLabCommand $state 'show channels as json'|ConvertFrom-Json;$debugChannels.rows|Select-Object name,state,callstate,direction|ConvertTo-Json -Compress|Write-Output; $presence.extensions|ConvertTo-Json -Compress|Write-Output}
  if(@($presence.extensions|Where-Object {$_.number -eq '1002' -and $_.state -eq 'busy'}).Count -ne 1){throw 'Native answered recipient was not shown as busy'}
  if(@($presence.extensions|Where-Object {$_.number -notin @('1001','1002')}).Count){throw 'A helper identity leaked into presence'}
  if($gateway -and @($presence.crm_calls|Where-Object {$_.extension -eq '1002' -and $_.number -eq $displayNumber}).Count -ne 1){throw 'Native external caller did not reach isolated CRM projection'}
  if(-not $gateway -and @($presence.crm_calls).Count){throw 'Internal caller leaked into CRM projection'}
  $sip.Dispose();$sip=$null
  if(-not $receiver.Wait(5000) -or -not $seen.IsSet){throw 'Recipient did not confirm caller identity'}
  $receiver.Result
  & (Join-Path $PSScriptRoot 'PbxLab/Stop-PbxLab.ps1') -LabRoot $root
  $null=Import-TelephonyCallHistory -LabRoot $root;$records=@(Get-TelephonyCallHistory -LabRoot $root)
  if($gateway -and ($records.Count -ne 1 -or $records[0].caller_number -ne $CallerNumber)){throw 'Actual caller number was not retained in private call facts'}
  if(-not $gateway -and @($records|Where-Object caller_number -eq $CallerNumber).Count){throw 'Ordinary extension spoofed an external caller number'}
 }finally{if($sip){$sip.Dispose()};$ready.Dispose();$seen.Dispose();if(Test-Path -LiteralPath (Join-Path $root 'lab-session.json')){& (Join-Path $PSScriptRoot 'PbxLab/Stop-PbxLab.ps1') -LabRoot $root}}
}
Write-Output 'PASS: actual native SIP caller-number delivery, private completion capture and ordinary-extension spoof rejection; no modem or external call.'

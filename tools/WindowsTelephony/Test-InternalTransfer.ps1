#requires -Version 5.1
param([Parameter(Mandatory=$true)][string]$EngineDirectory)
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'PbxLab/PbxLab.psm1') -Force -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyHistory.psm1') -Force -DisableNameChecking
Add-Type -Path (Join-Path $PSScriptRoot 'PbxLab/tests/NativeSipSmoke.cs')
function Stop-TransferFixture([string]$Root){
 $saved=[IO.File]::ReadAllText((Join-Path $Root 'lab-session.json'))|ConvertFrom-Json
 $process=Get-Process -Id $saved.process_id -ErrorAction SilentlyContinue
 if(-not $process){return}
 if($process.Path -ne $saved.binary_path -or $process.StartTime.ToUniversalTime().Ticks -ne $saved.process_start_ticks){throw 'Fixture process identity changed; no shutdown requested'}
 $profile=Read-PbxLabState $Root
 $null=Invoke-PbxLabCommand $profile 'shutdown'
 if(-not $process.WaitForExit(30000)){throw 'Fixture shutdown did not finish; no forced termination requested'}
}
foreach($external in @($false,$true)){
 $root=Join-Path $env:TEMP ('office-internal-transfer-'+[guid]::NewGuid().ToString('N'))
 try{
  $profile=New-PbxLabProfile -Root $root -BindAddress '127.0.0.1' -SipPort 15660 -Extensions @('1001','1002','1003')
  Set-PbxModemGateway -Root $root -Destination '1002';$profile=Read-PbxLabState $root
  & (Join-Path $PSScriptRoot 'PbxLab/Start-PbxLab.ps1') -LabRoot $root -EngineDirectory $EngineDirectory -NoBrowser -HideConsole
  $caller=if($external){'office_modem'}else{'1001'};$password=if($external){$profile.modem_gateway.password}else{$profile.accounts[0].password}
  [NativeSipSmoke]::RunInternalTransfer($profile.sip_port,$caller,$password,$profile.accounts[1].password,$profile.accounts[2].password,$external)
  Stop-TransferFixture $root
  $null=Import-TelephonyCallHistory -LabRoot $root;$facts=@(Get-TelephonyCallHistory -LabRoot $root)
  if($facts.Count -ne 1 -or $facts[0].target_extension -ne '1003' -or '1002' -notin $facts[0].participant_extensions -or '1003' -notin $facts[0].participant_extensions){throw 'Transferred call lost a participant or completion fact'}
  $xml=[xml][IO.File]::ReadAllText((Join-Path $root 'conf/freeswitch.xml'))
  if($xml.SelectSingleNode('//param[@name="disable-transfer"]').value -ne 'true'){throw 'Unrestricted SIP REFER was enabled'}
 }finally{if(Test-Path -LiteralPath (Join-Path $root 'lab-session.json')){Stop-TransferFixture $root}}
}
Write-Output 'PASS: internal-only native transfer, immutable original caller, durable participants and disabled unrestricted REFER; no physical/outside call.'

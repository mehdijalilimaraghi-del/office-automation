#requires -Version 5.1
param([Parameter(Mandatory=$true)][string]$EngineDirectory,[switch]$TimeoutOnly)
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'PbxLab/PbxLab.psm1') -Force -DisableNameChecking
Add-Type -Path (Join-Path $PSScriptRoot 'PbxLab/tests/NativeSipSmoke.cs')
foreach($strategy in $(if($TimeoutOnly){@('queue')}else{@('simultaneous','sequential','queue')})){
 $root=Join-Path $env:TEMP ('office-ring-group-'+[guid]::NewGuid().ToString('N'));$null=New-PbxLabProfile -Root $root -BindAddress '127.0.0.1' -SipPort 15660
 $configuration=[pscustomobject]@{type='office_telephony_configuration';schema_version=1;extensions=@([pscustomobject]@{number='1001'},[pscustomobject]@{number='1002'},[pscustomobject]@{number='1003'},[pscustomobject]@{number='1004';ring_strategy=$strategy;ring_members=@('1003','1002');queue_wait_seconds=20});ivr=[pscustomobject]@{enabled=$false;timeout_seconds=8;retries=2;operator_number=$null;choices=@();audio_file=$null}}
 try{
  if($TimeoutOnly){$configuration.extensions[3].queue_wait_seconds=5}
  Import-PbxOfficeConfiguration -Root $root -Configuration $configuration -SourceDirectory $root -Revision ('a'*64)
  $state=Read-PbxLabState $root
  & (Join-Path $PSScriptRoot 'PbxLab/Start-PbxLab.ps1') -LabRoot $root -EngineDirectory $EngineDirectory -NoBrowser -HideConsole
  if($TimeoutOnly){
   $watch=[Diagnostics.Stopwatch]::StartNew();[NativeSipSmoke]::RunMailbox($state.sip_port,'1001',$state.accounts[0].password,'1004',$false,$false)
   if($watch.Elapsed.TotalSeconds -lt 4 -or $watch.Elapsed.TotalSeconds -gt 15){throw 'Queue did not honor its bounded wait'}
   if(@(Get-ChildItem -LiteralPath (Join-Path $root 'recordings') -File).Count){throw 'Queue recorded a call without caller choice'}
  }else{
   $result=[NativeSipSmoke]::Run($state.sip_port,'1001',$state.accounts[0].password,'1002',$state.accounts[1].password,'1004')
   if(-not $result.InternalCallAnswered -or -not $result.HangupAcknowledged -or $result.ReceivedPacketsA -lt 10 -or $result.ReceivedPacketsB -lt 10){throw ('Ring group failed: '+$strategy)}
  }
  & (Join-Path $PSScriptRoot 'PbxLab/Stop-PbxLab.ps1') -LabRoot $root
  $records=[IO.File]::ReadAllLines((Join-Path $root 'log/cdr-csv/Master.csv'))
  if(-not @($records|Where-Object {$_ -match '\|1001\|1004\|'}).Count){throw 'Group call facts were assigned to a different mailbox owner'}
  Write-Output ('PASS: native '+$strategy+$(if($TimeoutOnly){' audible holding, bounded no-agent timeout and no implicit recording'}else{' group, unavailable member fallback, answered member media/hangup and stable group mailbox target'})+'; no modem or external call.')
 }finally{if(Test-Path -LiteralPath (Join-Path $root 'lab-session.json')){& (Join-Path $PSScriptRoot 'PbxLab/Stop-PbxLab.ps1') -LabRoot $root}}
}

#requires -Version 5.1
[CmdletBinding()]
param([ValidateSet('Connect','Sync','Apply','Snapshot','LocalApply','History','DeliverHistory','FaxAuthorize','LocalFaxPrepare','Presence','LocalPresence')][string]$Action='Snapshot',[string]$ServerUrl,[string]$PairingCode,[string]$DataRoot,[string]$LabRoot,[string]$EngineDirectory,[ValidateSet('ready','busy','stopped','error')][string]$RuntimeState='stopped',[switch]$Initialize,[string]$LocalConfigurationPath,[string]$FaxSource,[string]$FaxNumber,[string]$FaxSubject,[string]$FaxDestinationExtension,[int]$FaxExtensionWaitSeconds=5)
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'TelephonyConnection.psm1') -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyConfiguration.psm1') -DisableNameChecking
$paired=$false;$metadata=$null;$status=$null
try{
 if($Action -in @('Presence','LocalPresence')){
  Import-Module (Join-Path $PSScriptRoot 'TelephonyPresence.psm1') -DisableNameChecking
  $includeCrm=$false;if($Action -eq 'Presence'){try{$meta=Get-TelephonyConnection -DataRoot $DataRoot;$includeCrm='crm_live_calls' -in @($meta.state.server_capabilities)}catch{}}
  $snapshot=Get-TelephonyPresence -LabRoot $LabRoot -IncludeCrm:$includeCrm
  if($Action -eq 'LocalPresence'){[pscustomobject]@{success=$true;action=$Action;presence=$snapshot;connection=$null;pbx=$null;error_code=$null};return}
  & (Get-Module TelephonyConnection) {param($root,$snapshot) $connection=Read-TelephonyPrivateConnection (Resolve-TelephonyConnectionRoot $root);$null=Invoke-TelephonyHttp $connection 'presence' 'POST' @{configuration_revision=$snapshot.configuration_revision;extensions=$snapshot.extensions} $null;if($null -ne $snapshot.PSObject.Properties['crm_calls']){try{$null=Invoke-TelephonyHttp $connection 'crm-calls' 'POST' @{configuration_revision=$snapshot.configuration_revision;calls=@($snapshot.crm_calls)} $null}catch{}}} $DataRoot $snapshot
  [pscustomobject]@{success=$true;action=$Action;connection=$null;pbx=$null;error_code=$null};return
 }
 if($Action -eq 'LocalFaxPrepare'){
  Import-Module (Join-Path $PSScriptRoot 'TelephonyFaxDispatch.psm1') -DisableNameChecking
  $dispatch=New-TelephonyLocalFaxDispatch -LabRoot $LabRoot -Source $FaxSource -Number $FaxNumber -Subject $FaxSubject -DestinationExtension $FaxDestinationExtension -ExtensionWaitSeconds $FaxExtensionWaitSeconds
  [pscustomobject]@{success=$true;action=$Action;dispatch=$dispatch;connection=$null;pbx=$null;error_code=$null};return
 }
 if($Action -eq 'FaxAuthorize'){
  Import-Module (Join-Path $PSScriptRoot 'TelephonyFaxDispatch.psm1') -DisableNameChecking
  $dispatch=Authorize-TelephonyFaxDispatch -DataRoot $DataRoot -LabRoot $LabRoot
  [pscustomobject]@{success=$true;action=$Action;dispatch=$dispatch;connection=$null;pbx=$null;error_code=$null};return
 }
 $profileRoot=if($LabRoot){$LabRoot}else{Join-Path $env:LOCALAPPDATA 'OfficeAutomation/Telephony/PbxLab'}
 if($Action -in @('History','DeliverHistory','Sync') -and (Test-Path -LiteralPath (Join-Path $profileRoot 'lab-state.json'))){
  Import-Module (Join-Path $PSScriptRoot 'TelephonyHistory.psm1') -DisableNameChecking
  $history=Import-TelephonyCallHistory -LabRoot $LabRoot
  Import-Module (Join-Path $PSScriptRoot 'TelephonyFax.psm1') -DisableNameChecking
  $faxHistory=Import-TelephonyFaxHistory -LabRoot $LabRoot
  if($Action -eq 'History'){[pscustomobject]@{success=$true;action=$Action;history=$history;connection=$null;pbx=$null;error_code=$null};return}
  $delivery=Send-TelephonyCallHistory -DataRoot $DataRoot -LabRoot $LabRoot
  $faxDelivery=Send-TelephonyFaxHistory -DataRoot $DataRoot -LabRoot $LabRoot
  if($Action -eq 'DeliverHistory'){[pscustomobject]@{success=$true;action=$Action;history=$history;delivery=$delivery;connection=$null;pbx=$null;error_code=$null};return}
 }
 if($Action -eq 'LocalApply'){
  $applied=Apply-TelephonyConfiguration -LabRoot $LabRoot -EngineDirectory $EngineDirectory -DataRoot $DataRoot -LocalConfigurationPath $LocalConfigurationPath
  [pscustomobject]@{success=$true;paired=$false;action=$Action;connection=$applied.connection;pbx=(Get-TelephonyPbxStatus -LabRoot $LabRoot);error_code=$null}
  return
 }elseif($Action -eq 'Connect'){
  if($PairingCode){$metadata=Connect-TelephonyAutomation -ServerUrl $ServerUrl -PairingCode $PairingCode -DataRoot $DataRoot;$paired=$true}
  else{$metadata=Get-TelephonyConnection -DataRoot $DataRoot;if(-not $metadata.connected){throw 'connection_missing'}}
  $metadata=Sync-TelephonyAutomation -RuntimeState $RuntimeState -DataRoot $DataRoot
  if($metadata.state.error_code){throw $metadata.state.error_code}
  if($Initialize){
   if(-not $metadata.state.pending_revision){throw 'configuration_not_ready'}
   $applied=Apply-TelephonyConfiguration -LabRoot $LabRoot -EngineDirectory $EngineDirectory -DataRoot $DataRoot
   $metadata=$applied.connection
  }
 }elseif($Action -eq 'Apply'){
  $metadata=Get-TelephonyConnection -DataRoot $DataRoot
  if(-not $metadata.connected){throw 'connection_missing'}
  $applied=Apply-TelephonyConfiguration -LabRoot $LabRoot -EngineDirectory $EngineDirectory -DataRoot $DataRoot;$metadata=$applied.connection
 }elseif($Action -eq 'Sync'){$metadata=Sync-TelephonyAutomation -RuntimeState $RuntimeState -DataRoot $DataRoot}
 else{$metadata=Get-TelephonyConnection -DataRoot $DataRoot}
 if($Action -eq 'Sync' -and -not $metadata.state.error_code -and (Test-Path -LiteralPath (Join-Path $profileRoot 'lab-state.json'))){
  try{Sync-TelephonyCallerDirectory -DataRoot $DataRoot}catch{ } # An unavailable optional directory never blocks calls or configuration.
  $profile=[IO.File]::ReadAllText((Join-Path $profileRoot 'lab-state.json'))|ConvertFrom-Json
  if($profile.fax -and $profile.fax.enabled){Import-Module (Join-Path $PSScriptRoot 'TelephonyFaxDispatch.psm1') -DisableNameChecking;$null=Receive-TelephonyFaxDispatch -DataRoot $DataRoot -LabRoot $profileRoot}
 }
 $status=Get-TelephonyPbxStatus -LabRoot $LabRoot
 [pscustomobject]@{success=(-not $metadata.state.error_code);paired=$paired;action=$Action;connection=$metadata;pbx=$status;error_code=$metadata.state.error_code}
}catch{
 if($Action -in @('Presence','LocalPresence')){[pscustomobject]@{success=$false;action=$Action;connection=$null;pbx=$null;error_code='presence_unavailable'};return}
 $errorCode=[string]$_.Exception.Message
 if($errorCode -notmatch '\A(configuration_[a-z_]+|connection_[a-z_]+|invalid_[a-z_]+)\z'){
  if($_.Exception.Response -and [int]$_.Exception.Response.StatusCode -in @(401,403)){$errorCode=if($Action -eq 'Connect'){'pairing_rejected'}else{'connection_revoked'}}
  else{$errorCode=if($Action -in @('Apply','LocalApply')){'configuration_apply_failed'}else{'connection_failed'}}
 }
 try{Set-TelephonyConfigurationError -ErrorCode $errorCode -DataRoot $DataRoot;$metadata=Get-TelephonyConnection -DataRoot $DataRoot}catch{}
 [pscustomobject]@{success=$false;paired=$paired;action=$Action;connection=$metadata;pbx=$null;error_code=$errorCode}
}

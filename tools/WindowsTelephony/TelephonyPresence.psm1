#requires -Version 5.1
$ErrorActionPreference='Stop'
function ConvertTo-TelephonyPresence($Profile,$Registrations,$Channels) {
 $states=@{};foreach($account in $Profile.accounts){$states[[string]$account.extension]='offline'}
 $now=[DateTimeOffset]::UtcNow.ToUnixTimeSeconds()
 foreach($row in @($Registrations.rows)){
  if($row -and $states.ContainsKey([string]$row.reg_user) -and [string]$row.realm -eq [string]$Profile.bind_address -and [long]$row.expires -gt $now){$states[[string]$row.reg_user]='available'}
 }
 foreach($row in @($Channels.rows)){
  if(-not $row -or [string]$row.name -notmatch '^sofia/office_lab/(?:sip:)?([1-9][0-9]{2,5})@'){continue}
  $number=$Matches[1];if(-not $states.ContainsKey($number)){continue}
  if($row.callstate -in @('HANGUP','DOWN') -or $row.state -in @('CS_HANGUP','CS_REPORTING','CS_DESTROY')){continue}
  $state=if($row.direction -eq 'outbound' -and $row.callstate -in @('RINGING','EARLY')){'ringing'}else{'busy'}
  if($states[$number] -ne 'busy'){$states[$number]=$state}
 }
 foreach($account in @($Profile.accounts|Where-Object {$_.ring_strategy -in @('simultaneous','sequential','queue')})){
  $members=@($account.ring_members|ForEach-Object {$states[[string]$_]}|Where-Object {$_})
  $states[[string]$account.extension]=if($members -contains 'ringing'){'ringing'}elseif($members -contains 'available'){'available'}elseif($members -contains 'busy'){'busy'}else{'offline'}
 }
 return @($Profile.accounts|ForEach-Object {[ordered]@{number=[string]$_.extension;state=$states[[string]$_.extension]}})
}
function ConvertTo-TelephonyCrmCalls($Profile,$Channels){
 $known=@($Profile.accounts|ForEach-Object {[string]$_.extension});$calls=@()
 foreach($row in @($Channels.rows)){
  if(-not $row -or $row.direction -ne 'outbound' -or [string]$row.name -notmatch '^sofia/office_lab/(?:sip:)?([1-9][0-9]{2,5})@'){continue};$target=$Matches[1]
  if($target -notin $known -or $row.state -in @('CS_HANGUP','CS_REPORTING','CS_DESTROY') -or $row.callstate -notin @('RINGING','EARLY','ACTIVE') -or [string]$row.cid_num -notmatch '^\+?[0-9]{7,20}$' -or [string]$row.uuid -notmatch '^[a-fA-F0-9-]{36}$'){continue}
  $calls+=@{id=([string]$row.uuid).ToLowerInvariant();extension=$target;number=[string]$row.cid_num;state=$(if($row.callstate -in @('RINGING','EARLY')){'ringing'}else{'active'})};if($calls.Count -ge 100){break}
 };return $calls
}
function Get-TelephonyPresence([string]$LabRoot,[switch]$IncludeCrm){
 $module=Join-Path $PSScriptRoot 'PbxLab.psm1';if(-not (Test-Path -LiteralPath $module)){$module=Join-Path $PSScriptRoot 'PbxLab/PbxLab.psm1'}
 Import-Module $module -DisableNameChecking
 $profile=Read-PbxLabState $LabRoot
 $registrations=Invoke-PbxLabCommand $profile 'show registrations as json'|ConvertFrom-Json
 $channels=Invoke-PbxLabCommand $profile 'show channels as json'|ConvertFrom-Json
 foreach($result in @($registrations,$channels)){if($null -eq $result.row_count -or [int]$result.row_count -ne @($result.rows|Where-Object {$_}).Count){throw 'presence_snapshot_invalid'}}
 $snapshot=[ordered]@{configuration_revision=[string]$profile.configuration_revision;extensions=@(ConvertTo-TelephonyPresence $profile $registrations $channels)};if($IncludeCrm){$snapshot.crm_calls=@(ConvertTo-TelephonyCrmCalls $profile $channels)};[pscustomobject]$snapshot
}
Export-ModuleMember -Function Get-TelephonyPresence,ConvertTo-TelephonyPresence,ConvertTo-TelephonyCrmCalls

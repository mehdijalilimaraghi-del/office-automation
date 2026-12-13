#requires -Version 5.1
$ErrorActionPreference='Stop'
$errors=$null;$ast=[Management.Automation.Language.Parser]::ParseFile((Join-Path $PSScriptRoot 'Install-TelephonyService.ps1'),[ref]$null,[ref]$errors);if($errors){throw $errors[0]}
$node=$ast.Find({param($n)$n -is [Management.Automation.Language.FunctionDefinitionAst] -and $n.Name -eq 'Repair-TelephonyInstallerSyncState'},$true)
$fixtureSourceRoot=$PSScriptRoot;. ([scriptblock]::Create($node.Extent.Text.Replace('$PSScriptRoot','$fixtureSourceRoot')))
Import-Module (Join-Path $PSScriptRoot 'TelephonyConnection.psm1') -Force -DisableNameChecking
$root=Join-Path $env:TEMP ('office-installer-sync-'+[guid]::NewGuid().ToString('N'));$data=Join-Path $root 'Connection';$lab=Join-Path $root 'PbxLab'
[void][IO.Directory]::CreateDirectory($lab)
$m=Get-Module TelephonyConnection
& $m {param($Root) $null=Resolve-TelephonyConnectionRoot $Root; $entropy=[Text.Encoding]::UTF8.GetBytes('OfficeAutomation.Telephony.Connection.v1');$bytes=[Text.Encoding]::ASCII.GetBytes(('a'*64));$protected=[Convert]::ToBase64String([Security.Cryptography.ProtectedData]::Protect($bytes,$entropy,[Security.Cryptography.DataProtectionScope]::CurrentUser));Write-TelephonyPrivateJson (Join-Path $Root 'connection.json') @{server_url='https://synthetic.test/';device_id=1;name='fixture';protected_token=$protected}} $data
$binding=Get-TelephonyConnectionBinding -DataRoot $data
$profile=Join-Path $lab 'lab-state.json';[IO.File]::WriteAllText($profile,(@{configuration_revision=('b'*64);device_binding=$binding;accounts=@(@{password='fixture-only'})}|ConvertTo-Json -Depth 5))
$sync=Join-Path $data 'sync-state.json';$profileHash=(Get-FileHash $profile).Hash;$pairHash=(Get-FileHash (Join-Path $data 'connection.json')).Hash
[IO.File]::WriteAllText($sync,'.');$badHash=(Get-FileHash $sync).Hash
if(-not(Repair-TelephonyInstallerSyncState $root)){throw 'Installer did not recover real invalid JSON'}
$state=[IO.File]::ReadAllText($sync)|ConvertFrom-Json
if($state.applied_revision -ne ('b'*64) -or $state.pending_revision -or $state.last_contact_at){throw 'Installer restoration was not bound to actual paired profile'}
$fixedHash=(Get-FileHash $sync).Hash
if((Repair-TelephonyInstallerSyncState $root) -or (Get-FileHash $sync).Hash -ne $fixedHash){throw 'Repeated setup changed valid state'}
if((Get-FileHash $profile).Hash -ne $profileHash -or (Get-FileHash (Join-Path $data 'connection.json')).Hash -ne $pairHash){throw 'Installer changed profile or protected token'}
$backup=Join-Path $data ('sync-'+$badHash.ToLowerInvariant()+'.bak');if((Get-FileHash $backup).Hash -ne $badHash){throw 'Original corrupt bytes lost'}
'PASS: exact new-installer recovery function, real DPAPI binding, corrupt metadata restoration, idempotence and unchanged profile/credentials; no real service opened.'

$gate=$ast.Find({param($n)$n -is [Management.Automation.Language.IfStatementAst] -and $n.Extent.Text.StartsWith("if(`$Action -eq 'StopForUpdate' -and `$existing -and (Repair-TelephonyInstallerSyncState")},$true)
if(-not $gate){throw 'Integrated pre-maintenance recovery gate missing'}
& {
 param($code,$root)
 $Action='StopForUpdate';$state=$root;$serviceName='OfficeAutomationTelephony';$script:started=$false
 $existing=[pscustomobject]@{Status='Stopped'};$existing|Add-Member -MemberType ScriptMethod -Name Refresh -Value {}
 function Repair-TelephonyInstallerSyncState {param($Root) return $true}
 function Get-TelephonyPbxStatus {param($LabRoot) return [pscustomobject]@{running=$false;active_calls=0}}
 function Start-Service {param($Name,$ErrorAction) if($Name -ne 'OfficeAutomationTelephony'){throw 'Wrong service'};$script:started=$true;$existing.Status='Running'}
 function Stop-Service {throw 'Recovery gate must not force-stop a receiver'}
 [IO.File]::WriteAllText((Join-Path $state 'service-status.json'),(@{runtime_state='ready';observed_at=[DateTimeOffset]::UtcNow.ToString('o')}|ConvertTo-Json))
 . ([scriptblock]::Create($code))
 if(-not $script:started -or -not $ready){throw 'Installer did not recover/start the stopped idle fixture'}
} $gate.Extent.Text $root
$stopped=$gate.Find({param($n)$n -is [Management.Automation.Language.IfStatementAst] -and $n.Extent.Text.StartsWith("if(`$existing.Status -eq 'Stopped')")},$true)
& {
 param($code)
 $existing=[pscustomobject]@{Status='Stopped'};$state='fixture';$serviceName='OfficeAutomationTelephony'
 function Get-TelephonyPbxStatus {param($LabRoot) return [pscustomobject]@{running=$true;active_calls=1}}
 function Start-Service {throw 'Existing engine must not be duplicated'}
 . ([scriptblock]::Create($code))
} $stopped.Extent.Text
'PASS: exact integrated setup recovery gate starts only a stopped idle fixture and refuses duplicate engine start; no real service changed.'

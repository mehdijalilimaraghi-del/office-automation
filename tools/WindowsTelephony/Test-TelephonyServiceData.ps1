#requires -Version 5.1
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'TelephonyServiceData.psm1') -Force
Import-Module (Join-Path $PSScriptRoot 'TelephonyConnection.psm1') -Force -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'PbxLab/PbxLab.psm1') -Force -DisableNameChecking
$root=Join-Path $env:TEMP ('office-service-test-'+[guid]::NewGuid().ToString('N'));[void][IO.Directory]::CreateDirectory($root)
$sourceLab=Join-Path $root 'old/PbxLab';$sourceConnection=Join-Path $root 'old/Connection';$target=Join-Path $root 'Service'
$null=New-PbxLabProfile -Root $sourceLab -BindAddress '127.0.0.1'
$sourceConnection=& (Get-Module TelephonyConnection) {param($root) Resolve-TelephonyConnectionRoot $root} $sourceConnection
$token='a'*64;$entropy=[Text.Encoding]::UTF8.GetBytes('OfficeAutomation.Telephony.Connection.v1');$protected=[Convert]::ToBase64String([Security.Cryptography.ProtectedData]::Protect([Text.Encoding]::ASCII.GetBytes($token),$entropy,[Security.Cryptography.DataProtectionScope]::CurrentUser))
[IO.File]::WriteAllText((Join-Path $sourceConnection 'connection.json'),(@{server_url='http://127.0.0.1/';device_id=1;name='Fixture';protected_token=$protected}|ConvertTo-Json))
[IO.File]::WriteAllText((Join-Path $sourceConnection 'sync-state.json'),(@{applied_revision=('b'*64);pending_path=(Join-Path $sourceConnection 'pending/test')}|ConvertTo-Json))
[void][IO.Directory]::CreateDirectory((Join-Path $sourceLab 'calls'))
$facts=Join-Path $sourceLab 'calls/retained.json';[IO.File]::WriteAllText($facts,'{"external_id":"fixture","caller_number":"+982112345678","raw":9007199254740993}')
$cdrFolder=Join-Path $sourceLab 'log/cdr-csv';[void][IO.Directory]::CreateDirectory($cdrFolder)
$pendingId=[guid]::NewGuid().ToString('D');$now=[DateTimeOffset]::UtcNow.ToUnixTimeSeconds()
[IO.File]::WriteAllText((Join-Path $cdrFolder 'Master.csv'),((@($pendingId,('b'*64),'1001','1002','',($now-30),$now,($now-20),'NORMAL_CLEARING','','','') -join '|')+"`n"),[Text.Encoding]::ASCII)
$originalCdr=(Get-FileHash -LiteralPath (Join-Path $cdrFolder 'Master.csv')).Hash
$originalProfile=Get-FileHash -LiteralPath (Join-Path $sourceLab 'lab-state.json');$originalConnection=Get-FileHash -LiteralPath (Join-Path $sourceConnection 'connection.json');$originalFacts=Get-FileHash -LiteralPath $facts
$sid=[Security.Principal.WindowsIdentity]::GetCurrent().User.Value
Initialize-TelephonyServiceData -StateRoot $target -OwnerSid $sid -ServiceSid $sid -SourceLab $sourceLab -SourceConnection $sourceConnection
foreach($pair in @(@((Join-Path $sourceLab 'lab-state.json'),$originalProfile.Hash),@((Join-Path $sourceConnection 'connection.json'),$originalConnection.Hash),@($facts,$originalFacts.Hash))){if((Get-FileHash -LiteralPath $pair[0]).Hash -ne $pair[1]){throw 'Original private data changed'}}
$old=Read-PbxLabState $sourceLab;$new=Read-PbxLabState (Join-Path $target 'PbxLab')
if($old.profile_id -ne $new.profile_id -or $old.accounts[0].password -ne $new.accounts[0].password){throw 'Extension credentials changed during migration'}
if((Get-FileHash -LiteralPath (Join-Path $target 'PbxLab/calls/retained.json')).Hash -ne $originalFacts.Hash){throw 'Historical raw facts were rewritten'}
if((Get-FileHash -LiteralPath (Join-Path $target 'PbxLab/log/cdr-csv/Master.csv')).Hash -ne $originalCdr -or (Get-FileHash -LiteralPath (Join-Path $cdrFolder 'Master.csv')).Hash -ne $originalCdr){throw 'Pending private CDR input changed or was omitted'}
Import-Module (Join-Path $PSScriptRoot 'TelephonyHistory.psm1') -DisableNameChecking
if((Import-TelephonyCallHistory -LabRoot (Join-Path $target 'PbxLab')).imported -ne 1 -or @(Get-TelephonyCallHistory -LabRoot (Join-Path $target 'PbxLab')|Where-Object external_id -eq $pendingId).Count -ne 1){throw 'Pending pre-upgrade call was not recoverable by the service'}
$read=& (Get-Module TelephonyConnection) {param($path) Read-TelephonyPrivateConnection $path} (Join-Path $target 'Connection')
if($read.token -ne $token){throw 'Pairing token changed'}
$metadata=[IO.File]::ReadAllText((Join-Path $target 'Connection/connection.json'))|ConvertFrom-Json
if($metadata.protection_scope -ne 'LocalMachine' -or ($metadata|ConvertTo-Json) -match $token){throw 'Service token protection failed'}
$state=[IO.File]::ReadAllText((Join-Path $target 'Connection/sync-state.json'))|ConvertFrom-Json
if(-not $state.pending_path.StartsWith((Join-Path $target 'Connection'))){throw 'Pending configuration still points to old storage'}
Initialize-TelephonyServiceData -StateRoot $target -OwnerSid $sid -ServiceSid $sid -SourceLab $sourceLab -SourceConnection $sourceConnection
if((Read-PbxLabState (Join-Path $target 'PbxLab')).accounts[0].password -ne $new.accounts[0].password){throw 'Upgrade migration reset passwords'}
Write-Output 'PASS: protected service data migration, original-byte preservation, credentials, CurrentUser-to-machine DPAPI, path remap and repeat-upgrade preservation; no service installed.'

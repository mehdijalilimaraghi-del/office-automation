#requires -Version 5.1
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'TelephonyServiceData.psm1') -Force
Import-Module (Join-Path $PSScriptRoot 'TelephonyConnection.psm1') -Force -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'PbxLab/PbxLab.psm1') -Force -DisableNameChecking
$root=Join-Path $env:TEMP ('office-service-test-'+[guid]::NewGuid().ToString('N'));[void][IO.Directory]::CreateDirectory($root)
$sourceLab=Join-Path $root 'old/PbxLab';$sourceConnection=Join-Path $root 'old/Connection';$target=Join-Path $root 'Service'
$null=New-PbxLabProfile -Root $sourceLab -BindAddress '127.0.0.1'
$audio=Join-Path $sourceLab 'sounds/closed.wav';[void][IO.Directory]::CreateDirectory([IO.Path]::GetDirectoryName($audio));[IO.File]::WriteAllBytes($audio,[byte[]]@(1,2,3,4))
$state=Read-PbxLabState $sourceLab;$state|Add-Member -NotePropertyName call_flow -NotePropertyValue ([pscustomobject]@{audio=[pscustomobject]@{closed=$audio.Replace('\','/')}}) -Force
[IO.File]::WriteAllText((Join-Path $sourceLab 'lab-state.json'),($state|ConvertTo-Json -Depth 40))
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
$serviceSid='S-1-5-80-1364170995-3336894558-1431120146-2445618229-1869745301'
Initialize-TelephonyServiceData -StateRoot $target -OwnerSid $sid -ServiceSid $serviceSid -SourceLab $sourceLab -SourceConnection $sourceConnection
foreach($pair in @(@((Join-Path $sourceLab 'lab-state.json'),$originalProfile.Hash),@((Join-Path $sourceConnection 'connection.json'),$originalConnection.Hash),@($facts,$originalFacts.Hash))){if((Get-FileHash -LiteralPath $pair[0]).Hash -ne $pair[1]){throw 'Original private data changed'}}
$old=Read-PbxLabState $sourceLab;$new=Read-PbxLabState (Join-Path $target 'PbxLab')
if([IO.Path]::GetFullPath($new.call_flow.audio.closed) -ne (Join-Path $target 'PbxLab/sounds/closed.wav')){throw 'Forward-slash audio still points to the original user profile'}
if($old.profile_id -ne $new.profile_id -or $old.accounts[0].password -ne $new.accounts[0].password){throw 'Extension credentials changed during migration'}
if((Get-FileHash -LiteralPath (Join-Path $target 'PbxLab/calls/retained.json')).Hash -ne $originalFacts.Hash){throw 'Historical raw facts were rewritten'}
if((Get-FileHash -LiteralPath (Join-Path $target 'PbxLab/log/cdr-csv/Master.csv')).Hash -ne $originalCdr -or (Get-FileHash -LiteralPath (Join-Path $cdrFolder 'Master.csv')).Hash -ne $originalCdr){throw 'Pending private CDR input changed or was omitted'}
Import-Module (Join-Path $PSScriptRoot 'TelephonyHistory.psm1') -DisableNameChecking
if((Import-TelephonyCallHistory -LabRoot (Join-Path $target 'PbxLab')).imported -ne 1 -or @(Get-TelephonyCallHistory -LabRoot (Join-Path $target 'PbxLab')|Where-Object external_id -eq $pendingId).Count -ne 1){throw 'Pending pre-upgrade call was not recoverable by the service'}
$acl=Get-Acl -LiteralPath (Join-Path $target 'PbxLab/sounds/closed.wav')
$rules=@($acl.GetAccessRules($true,$true,[Security.Principal.SecurityIdentifier])|Where-Object {$_.IdentityReference.Value -eq $serviceSid -and $_.AccessControlType -eq 'Allow' -and ($_.FileSystemRights -band [Security.AccessControl.FileSystemRights]::ReadData)})
if(-not $rules.Count){throw 'Migrated audio lacks service read access'}
$read=& (Get-Module TelephonyConnection) {param($path) Read-TelephonyPrivateConnection $path} (Join-Path $target 'Connection')
if($read.token -ne $token){throw 'Pairing token changed'}
$metadata=[IO.File]::ReadAllText((Join-Path $target 'Connection/connection.json'))|ConvertFrom-Json
if($metadata.protection_scope -ne 'LocalMachine' -or ($metadata|ConvertTo-Json) -match $token){throw 'Service token protection failed'}
$state=[IO.File]::ReadAllText((Join-Path $target 'Connection/sync-state.json'))|ConvertFrom-Json
if(-not $state.pending_path.StartsWith((Join-Path $target 'Connection'))){throw 'Pending configuration still points to old storage'}
# Existing installations must repair the already migrated forward-slash pointer without replacing state.
$existing=Read-PbxLabState (Join-Path $target 'PbxLab');$existing.call_flow.audio.closed=$audio.Replace('\','/')
[IO.File]::WriteAllText((Join-Path $target 'PbxLab/lab-state.json'),($existing|ConvertTo-Json -Depth 40))
Initialize-TelephonyServiceData -StateRoot $target -OwnerSid $sid -ServiceSid $serviceSid -SourceLab $sourceLab -SourceConnection $sourceConnection
if((Read-PbxLabState (Join-Path $target 'PbxLab')).accounts[0].password -ne $new.accounts[0].password){throw 'Upgrade migration reset passwords'}
$repaired=Read-PbxLabState (Join-Path $target 'PbxLab');if([IO.Path]::GetFullPath($repaired.call_flow.audio.closed) -ne (Join-Path $target 'PbxLab/sounds/closed.wav')){throw 'Existing service state was not repaired'}
$fixedHash=(Get-FileHash (Join-Path $target 'PbxLab/lab-state.json')).Hash;Initialize-TelephonyServiceData -StateRoot $target -OwnerSid $sid -ServiceSid $serviceSid -SourceLab $sourceLab -SourceConnection $sourceConnection;if((Get-FileHash (Join-Path $target 'PbxLab/lab-state.json')).Hash -ne $fixedHash){throw 'Repeat repair was not idempotent'}
Write-Output 'PASS: protected service data migration, original-byte preservation, credentials, CurrentUser-to-machine DPAPI, path remap and repeat-upgrade preservation; no service installed.'

$syncFile=Join-Path $target 'Connection/sync-state.json';[IO.File]::WriteAllText($syncFile,'.');$badHash=(Get-FileHash $syncFile).Hash
$profileBefore=(Get-FileHash (Join-Path $target 'PbxLab/lab-state.json')).Hash;$pairBefore=(Get-FileHash (Join-Path $target 'Connection/connection.json')).Hash
Initialize-TelephonyServiceData -StateRoot $target -OwnerSid $sid -ServiceSid $serviceSid -SourceLab $sourceLab -SourceConnection $sourceConnection
$state=[IO.File]::ReadAllText($syncFile)|ConvertFrom-Json
if($state.pending_revision -or $state.pending_path -or $state.last_contact_at){throw 'Corruption recovery invented pending/contact metadata'}
if((Get-FileHash (Join-Path $target 'PbxLab/lab-state.json')).Hash -ne $profileBefore -or (Get-FileHash (Join-Path $target 'Connection/connection.json')).Hash -ne $pairBefore){throw 'Corrupt-state upgrade changed applied profile or credentials'}
$backup=Join-Path ([IO.Path]::GetDirectoryName($syncFile)) ('sync-'+$badHash.ToLowerInvariant()+'.bak');if((Get-FileHash $backup).Hash -ne $badHash){throw 'Upgrade lost original corrupt bytes'}
'PASS: existing-service upgrade repairs corrupt sync metadata with exact backup and no profile/credential changes.'

$legacySync=Join-Path $sourceConnection 'sync-state.json';[IO.File]::WriteAllText($legacySync,'.');$legacyHash=(Get-FileHash $legacySync).Hash
$freshTarget=Join-Path $root 'FreshService'
Initialize-TelephonyServiceData -StateRoot $freshTarget -OwnerSid $sid -ServiceSid $serviceSid -SourceLab $sourceLab -SourceConnection $sourceConnection
$state=[IO.File]::ReadAllText((Join-Path $freshTarget 'Connection/sync-state.json'))|ConvertFrom-Json
if($state.pending_revision -or $state.pending_path -or (Get-FileHash $legacySync).Hash -ne $legacyHash){throw 'Legacy migration lost corrupt bytes or invented pending work'}
if((Read-PbxLabState (Join-Path $freshTarget 'PbxLab')).accounts[0].password -ne $old.accounts[0].password){throw 'Legacy corrupt-state migration reset extension password'}
'PASS: first legacy-to-service migration also recovers malformed synchronization state and preserves original user files/passwords.'

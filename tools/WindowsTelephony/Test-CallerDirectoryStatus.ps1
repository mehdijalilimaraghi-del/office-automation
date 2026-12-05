#requires -Version 5.1
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'TelephonyConnection.psm1') -Force -DisableNameChecking
$root=Join-Path $env:TEMP ('office-caller-cache-'+[guid]::NewGuid().ToString('N'));$root=Initialize-TelephonyPrivateDirectory $root
$entropy=[Text.Encoding]::UTF8.GetBytes('OfficeAutomation.Telephony.Connection.v1')
$token=[Convert]::ToBase64String([Security.Cryptography.ProtectedData]::Protect([Text.Encoding]::ASCII.GetBytes(('a'*64)),$entropy,[Security.Cryptography.DataProtectionScope]::CurrentUser))
Write-TelephonyPrivateJson (Join-Path $root 'connection.json') @{protected_token=$token;server_url='https://fixture.invalid/';device_id=1;name='fixture'}
$module=Get-Module TelephonyConnection
& $module { $script:DirectoryInvalid=$true;function script:Invoke-TelephonyHttp {param($Connection,$Action,$Method,$Body,$OutputPath)
 if($Action -ne 'caller-directory'){throw 'Unexpected request'}
 if($script:DirectoryInvalid){throw 'invalid_caller_directory'}
 return [pscustomobject]@{Content=(@{country_code='98';expires_at=[DateTimeOffset]::UtcNow.AddMinutes(5).ToString('o');entries=@(@{number='+989350001234';name='Example'})}|ConvertTo-Json -Depth 5)}
} }
$rejected=$false;try{Sync-TelephonyCallerDirectory -DataRoot $root}catch{$rejected=$true}
$status=Get-Content (Join-Path $root 'caller-directory-status.json') -Raw|ConvertFrom-Json
if(-not $rejected -or $status.error_code -ne 'invalid_caller_directory' -or (Get-TelephonyCallerDirectory $root)){throw 'Invalid caller directory was accepted or error was lost'}
& $module {$script:DirectoryInvalid=$false}
Sync-TelephonyCallerDirectory -DataRoot $root
if(-not(Get-TelephonyCallerDirectory $root) -or (Get-Content (Join-Path $root 'caller-directory-status.json') -Raw|ConvertFrom-Json).error_code){throw 'Directory recovery did not clear safe error status'}
if([IO.File]::ReadAllText((Join-Path $root 'caller-directory-status.json')).Contains(('a'*64))){throw 'Token leaked into directory status'}
Write-Output 'PASS: optional caller directory failure recorded without credentials, invalid names not used, recovery clears error; no network.'
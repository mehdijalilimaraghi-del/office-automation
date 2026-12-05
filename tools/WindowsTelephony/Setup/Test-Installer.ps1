#requires -Version 5.1
param([Parameter(Mandatory=$true)][string]$SetupPath)
$ErrorActionPreference='Stop'
$setup=(Resolve-Path -LiteralPath $SetupPath).Path
$testHome=Join-Path $env:TEMP ('ou-'+[guid]::NewGuid().ToString('N').Substring(0,8));$root=Join-Path $testHome 'office-setup-test-x';$profile=Join-Path $testHome 'PbxLab';$connection=Join-Path $testHome 'Connection'
Import-Module (Join-Path $PSScriptRoot '../PbxLab/PbxLab.psm1') -Force -DisableNameChecking
$null=New-PbxLabProfile -Root $profile -BindAddress '127.0.0.1'
[void][IO.Directory]::CreateDirectory($connection)
Add-Type -AssemblyName System.Security
$protected=[Convert]::ToBase64String([Security.Cryptography.ProtectedData]::Protect([Text.Encoding]::ASCII.GetBytes(('a'*64)),[Text.Encoding]::UTF8.GetBytes('OfficeAutomation.Telephony.Connection.v1'),[Security.Cryptography.DataProtectionScope]::CurrentUser))
[IO.File]::WriteAllText((Join-Path $connection 'connection.json'),([pscustomobject]@{protected_token=$protected;device_id=1;server_url='https://telephony.invalid';name='Installer fixture'}|ConvertTo-Json),[Text.UTF8Encoding]::new($false))
$hashes=@{};foreach($name in @('lab-state.json','accounts.html','conf/freeswitch.xml')){$hashes[$name]=(Get-FileHash (Join-Path $profile $name)).Hash};$privateHash=(Get-FileHash (Join-Path $connection 'connection.json')).Hash
function Run-Checked([string]$File,[string]$Arguments){$p=Start-Process -FilePath $File -ArgumentList $Arguments -WindowStyle Hidden -Wait -PassThru;if($p.ExitCode -ne 0){throw ('Installer check failed: '+$p.ExitCode)}}
Run-Checked $setup '--verify';Run-Checked $setup ('--test-extract "'+$root+'"');Run-Checked (Join-Path $root 'OfficeAutomation.Telephony.exe') '--verify-runtime'
if(Test-Path (Join-Path $root 'Releases')){throw 'Version folders still created'}
$preserved=Join-Path $root 'existing-user-state.txt';[IO.File]::WriteAllText($preserved,'preserve-me')
$before=(Get-FileHash (Join-Path $root 'OfficeAutomation.Telephony.exe')).Hash
$failureStart=[DateTime]::UtcNow
Run-Checked $setup ('--test-fail-upgrade "'+$root+'"')
$logRoot=Join-Path $env:LOCALAPPDATA 'OfficeAutomation/Telephony/InstallDiagnostics'
$failureLog=Get-ChildItem -LiteralPath $logRoot -Filter 'setup-*.log' | Where-Object LastWriteTimeUtc -ge $failureStart | Where-Object {[IO.File]::ReadAllText($_.FullName).Contains('Simulated activation failure')} | Select-Object -First 1
if(-not $failureLog){throw 'Original installer failure was not logged'}
$failureText=[IO.File]::ReadAllText($failureLog.FullName)
if($failureText -notmatch 'FAIL phase=' -or $failureText -notmatch 'administrator=' -or $failureText -notmatch 'System.IO.IOException'){throw 'Installer failure stage/token/stack incomplete'}
if((Get-FileHash (Join-Path $root 'OfficeAutomation.Telephony.exe')).Hash -ne $before -or [IO.File]::ReadAllText($preserved) -ne 'preserve-me'){throw 'Failed activation did not restore existing installation'}
Run-Checked (Join-Path $root 'OfficeAutomation.Telephony.exe') '--verify-runtime'
$legacy=Join-Path $testHome 'office-setup-test-legacy';[void][IO.Directory]::CreateDirectory((Join-Path $legacy 'Releases/20261202123001-78d17e44'))
[IO.File]::WriteAllText((Join-Path $legacy 'current-release.txt'),'20261202123001-78d17e44');[IO.File]::WriteAllText((Join-Path $legacy 'Releases/20261202123001-78d17e44/owned.bin'),'old-runtime');[IO.File]::WriteAllText((Join-Path $legacy 'extra-user-document.txt'),'keep')
Run-Checked $setup ('--test-clean-legacy "'+$legacy+'"')
if(-not(Test-Path (Join-Path $legacy 'extra-user-document.txt'))){throw 'Legacy cleanup deleted unknown user file'}
Remove-Item -LiteralPath (Join-Path $legacy 'extra-user-document.txt')
Run-Checked $setup ('--test-clean-legacy "'+$legacy+'"')
if(Test-Path $legacy){throw 'Recognized legacy version folders not cleaned'}
$old=Join-Path $root 'obsolete-owned-file.txt';[IO.File]::WriteAllText($old,'old file');Add-Content -LiteralPath (Join-Path $root 'SHA256SUMS') -Value (((Get-FileHash $old).Hash.ToLowerInvariant())+'  obsolete-owned-file.txt')
Run-Checked $setup ('--test-extract "'+$root+'"');Run-Checked (Join-Path $root 'OfficeAutomation.Telephony.exe') '--verify-runtime'
if(Test-Path (Join-Path $root 'Releases')){throw 'Update created version folders'}
if(Test-Path $old){throw 'Obsolete package file retained'}
if([IO.File]::ReadAllText($preserved) -ne 'preserve-me'){throw 'Upgrade discarded extra user state'}
foreach($name in $hashes.Keys){if((Get-FileHash (Join-Path $profile $name)).Hash -ne $hashes[$name]){throw 'Upgrade changed PBX credentials/config'}}
if((Get-FileHash (Join-Path $connection 'connection.json')).Hash -ne $privateHash){throw 'Upgrade changed pairing data'}
$sha=[Security.Cryptography.SHA256]::Create();try{$id=[BitConverter]::ToString($sha.ComputeHash([Text.Encoding]::UTF8.GetBytes([IO.Path]::GetFullPath($root).TrimEnd('\').ToLowerInvariant()))).Replace('-','')}finally{$sha.Dispose()}
$module=Import-Module (Join-Path $root 'TelephonyConnection.psm1') -Force -PassThru -DisableNameChecking
$decrypts=& $module {param($data) $private=Read-TelephonyPrivateConnection $data;return ($private.token -eq ('a'*64) -and $private.device_id -eq 1)} $connection
if(-not $decrypts){throw 'Preserved pairing cannot be decrypted after update'}
$key='HKCU:\Software\OfficeAutomation\Telephony\InstallerTests\'+$id
$meta=Get-ItemProperty -LiteralPath $key
if($meta.InstallLocation -ne $root -or -not $meta.UninstallString -or -not $meta.DisplayVersion){throw 'Installed app registration incomplete'}
$run=Get-ItemProperty -LiteralPath ($key+'\Run');if($run.'OfficeAutomation.Telephony' -ne ('"'+(Join-Path $root 'OfficeAutomation.Telephony.exe')+'" --startup')){throw 'Windows startup entry incorrect'}
Run-Checked $setup ('--test-uninstall "'+$root+'"')
if((Test-Path $root) -or (Test-Path $key) -or (Test-Path ($root+'.maintenance'))){throw 'Uninstall left app/registration/startup files'}
foreach($name in $hashes.Keys){if((Get-FileHash (Join-Path $profile $name)).Hash -ne $hashes[$name]){throw 'Uninstall deleted PBX data'}}
if((Get-FileHash (Join-Path $connection 'connection.json')).Hash -ne $privateHash){throw 'Uninstall deleted pairing data'}
Write-Output 'PASS: package integrity, fixed-path install/update, obsolete-file removal, extra state and PBX/password/pairing preservation, isolated Programs/uninstall/startup registration, clean uninstall with private data retained.'
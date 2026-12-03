#requires -Version 5.1
$ErrorActionPreference='Stop'
Add-Type -Path (Join-Path $PSScriptRoot 'WindowsInstall.cs')
$install=[OfficeAutomation.Telephony.WindowsInstall]
$registered=$install::RegisteredRoot
if(-not $registered -and $install::DefaultRoot -ne (Join-Path $env:ProgramFiles 'OfficeAutomation/Telephony')){throw 'Default is not Program Files'}
$install::CheckIdentity($install::UserSid)
try{$install::CheckIdentity('S-1-0-0');throw 'Different Windows account accepted'}catch [IO.IOException]{}
foreach($path in @('C:\', $env:WINDIR, (Join-Path $env:WINDIR 'Telephony'),$env:USERPROFILE,$env:ProgramFiles,(Join-Path $env:LOCALAPPDATA 'OfficeAutomation/Telephony/PbxLab'),'\\server\share\app','relative/path')){
 $rejected=$false;try{$install::CheckRoot($path)}catch [IO.IOException]{$rejected=$true};if(-not $rejected){throw ('Unsafe path accepted: '+$path)}
}
$custom=Join-Path $env:TEMP ('custom-office-install-'+[guid]::NewGuid().ToString('N'))
$install::CheckRoot($custom)
[void][IO.Directory]::CreateDirectory($custom)
[IO.File]::WriteAllText((Join-Path $custom 'unrelated.txt'),'keep')
$rejected=$false;try{$install::CheckRoot($custom)}catch [IO.IOException]{$rejected=$true}
if(-not $rejected){throw 'Unrelated nonempty folder accepted'}
if([IO.File]::ReadAllText((Join-Path $custom 'unrelated.txt')) -ne 'keep'){throw 'Validation changed data'}
Write-Output 'PASS: Program Files default, custom local destination, reserved/relative/network/private/unrelated-folder rejection and same-Windows-identity guard. No elevated install was executed.'
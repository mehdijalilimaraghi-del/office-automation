#requires -Version 5.1
$ErrorActionPreference='Stop'
Add-Type -Path (Join-Path $PSScriptRoot 'Setup/WindowsInstall.cs')
$root=Join-Path $env:TEMP ('office service action آزمون '+[guid]::NewGuid().ToString('N'));[void][IO.Directory]::CreateDirectory($root)
$scriptPath=Join-Path $root 'Install-TelephonyService.ps1'
$stub="param([string]`$Action,[string]`$AppRoot)`n[IO.File]::WriteAllText((Join-Path `$AppRoot 'received.json'),(@{action=`$Action;root=`$AppRoot}|ConvertTo-Json),[Text.UTF8Encoding]::new(`$false))`nif(`$Action -eq 'Remove'){[Console]::Error.WriteLine('Controlled fixture failure');exit 17}"
[IO.File]::WriteAllText($scriptPath,$stub,[Text.UTF8Encoding]::new($true))
[OfficeAutomation.Telephony.WindowsInstall]::ServiceAction($root,'Install')
$result=[IO.File]::ReadAllText((Join-Path $root 'received.json'))|ConvertFrom-Json
if($result.action -ne 'Install' -or $result.root -ne $root){throw 'Service action argument round-trip failed'}
$failed=$false;try{[OfficeAutomation.Telephony.WindowsInstall]::ServiceAction($root,'Remove')}catch{$failed=$true;if($_.Exception.Message -notmatch 'Controlled fixture failure'){throw}}
if(-not $failed){throw 'Service action failure was reported as success'}
Write-Output 'PASS: installer service-command quoting with Unicode/spaces and real child failure propagation; fixture only, no service registered.'

$staging=Join-Path $root 'verified-staging';[void][IO.Directory]::CreateDirectory($staging)
[IO.File]::WriteAllText((Join-Path $staging 'Install-TelephonyService.ps1'),$stub,[Text.UTF8Encoding]::new($true))
[IO.File]::WriteAllText($scriptPath,"throw 'Old installed script must not be used for upgrade preparation'",[Text.UTF8Encoding]::new($true))
[OfficeAutomation.Telephony.WindowsInstall]::ServiceAction($root,'StopForUpdate',$staging)
$result=[IO.File]::ReadAllText((Join-Path $root 'received.json'))|ConvertFrom-Json
if($result.action -ne 'StopForUpdate' -or $result.root -ne $root){throw 'Verified staged maintenance was not used for installed application'}
'PASS: new staged service installer prepares the existing installation; broken old installer is never invoked.'

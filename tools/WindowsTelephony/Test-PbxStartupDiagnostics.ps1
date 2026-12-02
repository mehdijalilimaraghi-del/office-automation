#requires -Version 5.1
param([Parameter(Mandatory=$true)][string]$EngineDirectory)
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'PbxLab/PbxLab.psm1') -Force -DisableNameChecking
$root=Join-Path $env:TEMP ('office-start-diagnostics-'+[guid]::NewGuid().ToString('N'))
$null=New-PbxLabProfile -Root $root -BindAddress '127.0.0.1' -SipPort 15660
$stateHash=(Get-FileHash (Join-Path $root 'lab-state.json')).Hash
$driver=Join-Path $root 'service-fixture.ps1'
[IO.File]::WriteAllText($driver,('function Get-Service { [CmdletBinding()]param([string]$Name);[pscustomobject]@{Status="Running"} }'+[Environment]::NewLine+'& $args[0] -LabRoot $args[1] -EngineDirectory $args[2] -NoBrowser -HideConsole; exit $LASTEXITCODE'),[Text.ASCIIEncoding]::new())
$start=Join-Path $PSScriptRoot 'PbxLab/Start-PbxLab.ps1'
& powershell.exe -NoProfile -ExecutionPolicy Bypass -File $driver $start $root $EngineDirectory | Out-Null
if($LASTEXITCODE -eq 0){throw 'Active-service fixture unexpectedly started engine'}
$failurePath=Join-Path $root 'log/pbx-start-failure.json'
$failure=[IO.File]::ReadAllText($failurePath)|ConvertFrom-Json
if($failure.stage -ne 'service_check' -or @(Get-ChildItem (Join-Path $root 'log') -Filter 'startup-*.err.log').Count){throw 'Preflight failure not identified or engine was launched'}
if((Get-FileHash (Join-Path $root 'lab-state.json')).Hash -ne $stateHash){throw 'Preflight changed profile credentials'}
$path=Join-Path $root 'conf/freeswitch.xml'
$xml=[xml][IO.File]::ReadAllText($path)
[IO.File]::WriteAllText($path,$xml.OuterXml,[Text.UTF8Encoding]::new($false))
& powershell.exe -NoProfile -ExecutionPolicy Bypass -File $start -LabRoot $root -EngineDirectory $EngineDirectory -NoBrowser -HideConsole | Out-Null
if($LASTEXITCODE -eq 0){throw 'Invalid native XML unexpectedly started engine'}
$failure=[IO.File]::ReadAllText($failurePath)|ConvertFrom-Json
$err=Get-ChildItem (Join-Path $root 'log') -Filter 'startup-*.err.log'|Select-Object -First 1
if($failure.stage -notin @('engine_launch','engine_readiness') -or !$err -or [IO.File]::ReadAllText($err.FullName) -notmatch 'Cannot Initialize'){throw 'Native initialization cause was lost'}
Write-Output 'PASS: active-service preflight recorded without launching engine/changing credentials; native failure stage and private stderr preserved. No modem or paid call.'
#requires -Version 5.1
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'PbxLab/PbxLab.psm1') -Force -DisableNameChecking
$root=Join-Path $env:TEMP ('office-power-loss-test-'+[guid]::NewGuid().ToString('N'))
$null=New-PbxLabProfile -Root (Join-Path $root 'PbxLab') -BindAddress '127.0.0.1'
$null=New-Item -ItemType Directory -Path (Join-Path $root 'Connection')
$sync=Join-Path $root 'Connection/sync-state.json'
[IO.File]::WriteAllBytes($sync,(New-Object byte[] 345))
$statePath=Join-Path $root 'PbxLab/lab-state.json';$stateHash=(Get-FileHash $statePath).Hash
$connectionPath=Join-Path $root 'Connection/connection.json';[IO.File]::WriteAllText($connectionPath,'private-test-connection')
$connectionHash=(Get-FileHash $connectionPath).Hash
$helper=Join-Path $PSScriptRoot 'Repair-TelephonyPowerLoss.ps1'
& powershell.exe -NoProfile -ExecutionPolicy Bypass -File $helper -DataDirectory $root -OutputDirectory $root -RecoverOnly
if($LASTEXITCODE -ne 0){throw 'Zero-cache recovery failed'}
$value=[IO.File]::ReadAllText($sync)|ConvertFrom-Json
if($value.applied_revision -or $value.pending_revision){throw 'Recovery invented an applied acknowledgement'}
if((Get-FileHash $statePath).Hash -ne $stateHash -or (Get-FileHash $connectionPath).Hash -ne $connectionHash){throw 'Profile or connection changed'}
$backups=@(Get-ChildItem (Join-Path $root 'Connection') -Filter 'sync-state.json.corrupt-*')
if($backups.Count -ne 1 -or $backups[0].Length -ne 345){throw 'Original corrupt cache not retained'}
$syncHash=(Get-FileHash $sync).Hash
& powershell.exe -NoProfile -ExecutionPolicy Bypass -File $helper -DataDirectory $root -OutputDirectory $root -RecoverOnly
if($LASTEXITCODE -ne 0 -or (Get-FileHash $sync).Hash -ne $syncHash -or @(Get-ChildItem (Join-Path $root 'Connection') -Filter 'sync-state.json.corrupt-*').Count -ne 1){throw 'Repeated recovery changed valid state'}
[IO.File]::WriteAllText($sync,'{"broken":');$hash=(Get-FileHash $sync).Hash
& powershell.exe -NoProfile -ExecutionPolicy Bypass -File $helper -DataDirectory $root -OutputDirectory $root -RecoverOnly
if($LASTEXITCODE -eq 0 -or (Get-FileHash $sync).Hash -ne $hash){throw 'Unknown nonzero corruption was modified'}
Write-Output 'PASS: zero-cache recovery, original retained, no false applied revision, credentials/connection unchanged, idempotence, nonzero-damage refusal. No modem or PBX opened.'
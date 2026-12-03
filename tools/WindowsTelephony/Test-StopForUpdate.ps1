#requires -Version 5.1
param([Parameter(Mandatory=$true)][string]$RuntimeDirectory)
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'PbxLab/PbxLab.psm1') -Force -DisableNameChecking
$root=Join-Path $env:TEMP ('office-update-stop-test-'+[guid]::NewGuid().ToString('N'))
$null=New-PbxLabProfile -Root $root -BindAddress '127.0.0.1' -SipPort 15760
& (Join-Path $PSScriptRoot 'PbxLab/Start-PbxLab.ps1') -LabRoot $root -EngineDirectory (Join-Path $RuntimeDirectory 'Engine') -NoBrowser -HideConsole
$hash=(Get-FileHash (Join-Path $root 'lab-state.json')).Hash
$helper=Join-Path $PSScriptRoot 'Stop-TelephonyForUpdate.ps1'
& powershell.exe -NoProfile -ExecutionPolicy Bypass -File $helper -LabRoot $root -RuntimeDirectory $RuntimeDirectory
if($LASTEXITCODE -ne 0){throw 'Owned PBX did not stop gracefully'}
if((Get-FileHash (Join-Path $root 'lab-state.json')).Hash -ne $hash){throw 'Credentials changed'}
& powershell.exe -NoProfile -ExecutionPolicy Bypass -File $helper -LabRoot $root -RuntimeDirectory $RuntimeDirectory
if($LASTEXITCODE -ne 0){throw 'Already-stopped check failed'}
$fake=Join-Path $root 'guard-fixture';[void][IO.Directory]::CreateDirectory($fake)
$process=Get-Process -Id $PID
$session=[pscustomobject]@{profile_id='guard';process_id=$PID;binary_path=$process.Path;process_start_ticks=$process.StartTime.ToUniversalTime().Ticks}
[IO.File]::WriteAllText((Join-Path $fake 'lab-session.json'),($session|ConvertTo-Json))
foreach($value in @('1','null','-1')){
 $module="function Read-PbxLabState {param(`$Root) [pscustomobject]@{profile_id='guard'}}`r`nfunction Invoke-PbxLabCommand {param(`$State,`$Command) if(`$Command -ne 'show calls as json'){throw 'UNEXPECTED_SHUTDOWN'}; '{`"row_count`":$value}'}`r`nExport-ModuleMember -Function Read-PbxLabState,Invoke-PbxLabCommand"
 [IO.File]::WriteAllText((Join-Path $fake 'PbxLab.psm1'),$module)
 $output=& powershell.exe -NoProfile -ExecutionPolicy Bypass -File $helper -LabRoot $fake -RuntimeDirectory $fake
 if($LASTEXITCODE -ne 1 -or ($output -join ' ') -notmatch 'Active calls exist|Cannot verify active calls'){throw ('Call guard failed: '+$value+' '+($output -join ' '))}
}
Write-Output 'PASS: graceful owned-engine stop, repeat check, credentials retained, active/unknown-call refusal; no forced termination.'
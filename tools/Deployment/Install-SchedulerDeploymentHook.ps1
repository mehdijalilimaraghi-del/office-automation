#requires -Version 5.1
#requires -RunAsAdministrator
[CmdletBinding()]
param([string]$OfficeRoot = 'E:\Deploy\OfficeAutomation')

$ErrorActionPreference = 'Stop'
$directory = Join-Path $OfficeRoot 'Scripts'
$entry = Join-Path $directory 'Deploy-OfficeAutomation-Server.ps1'
$previous = Join-Path $directory 'Deploy-OfficeAutomation-Server.BeforeScheduler.ps1'
if (!(Test-Path -LiteralPath $entry -PathType Leaf)) { throw 'Deployment entry not found.' }
if ((Get-Item -LiteralPath $entry).Attributes -band [IO.FileAttributes]::ReparsePoint) {
    throw 'Redirected deployment entry refused.'
}
$hook = @'
# OfficeAutomation scheduler deployment hook
$ErrorActionPreference = 'Stop'
$previous = Join-Path $PSScriptRoot 'Deploy-OfficeAutomation-Server.BeforeScheduler.ps1'
& $previous @args
if (!$?) { throw 'Deployment did not finish successfully.' }
$root = Split-Path -Parent $PSScriptRoot
& (Join-Path $PSScriptRoot 'Sync-OfficeAutomationScheduler.ps1') -OfficeRoot $root
'@
$source = Join-Path (Split-Path -Parent $PSScriptRoot) 'Scheduler\Sync-OfficeAutomationScheduler.ps1'
if (!(Test-Path -LiteralPath $source -PathType Leaf)) { throw 'Scheduler synchronization script not found.' }
$sync = Join-Path $directory 'Sync-OfficeAutomationScheduler.ps1'
if ([IO.File]::ReadAllText($entry).Trim() -eq $hook.Trim()) {
    if (!(Test-Path -LiteralPath $previous -PathType Leaf)) { throw 'Original deployment entry missing.' }
    Write-Output 'Scheduler deployment hook already installed.'
    return
}
if ((Test-Path -LiteralPath $previous) -or (Test-Path -LiteralPath $sync)) { throw 'Existing scheduler hook files require review.' }
$candidate = $entry + '.' + [guid]::NewGuid().ToString('N') + '.new'
$installed = $false
$copied = $false
try {
    [IO.File]::Copy($source, $sync, $false)
    $copied = $true
    [IO.File]::WriteAllText($candidate, $hook, [Text.UTF8Encoding]::new($true))
    [IO.File]::Replace($candidate, $entry, $previous)
    $installed = $true
} finally {
    if (Test-Path -LiteralPath $candidate) { Remove-Item -LiteralPath $candidate }
    if ($copied -and !$installed -and !(Test-Path -LiteralPath $previous)) {
        Remove-Item -LiteralPath $sync
    }
}
Write-Output 'Scheduler deployment hook installed. Subsequent deployments synchronize the active IIS release.'

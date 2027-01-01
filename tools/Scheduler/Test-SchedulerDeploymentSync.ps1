#requires -Version 5.1
$ErrorActionPreference = 'Stop'
$root = Join-Path ([IO.Path]::GetTempPath()) ('oa-scheduler-test-' + [guid]::NewGuid().ToString('N'))
$active = Join-Path $root 'Releases\123456789abc'
$old = Join-Path $root 'Releases\abcdef123456'
$runnerRelative = 'tools\Scheduler\Invoke-OfficeAutomationScheduler.ps1'
$testTask = [pscustomobject]@{ TaskPath = '\'; Actions = @([pscustomobject]@{
    Execute = 'powershell.exe'
    Arguments = '-File "{0}" -ApplicationPath "{1}" -PhpPath "C:\PHP84\php.exe" -LogPath "C:\scheduler.log"' -f (Join-Path $old $runnerRelative), $old
}) }
$testState = @{ Writes = 0 }
function Import-Module { param($Name) }
function Get-Website { [pscustomobject]@{ physicalPath = (Join-Path $active 'public') } }
function Get-ScheduledTask { param($TaskName,$TaskPath,$ErrorAction) $testTask }
function New-ScheduledTaskAction {
    param($Execute, $Argument, $WorkingDirectory)
    [pscustomobject]@{ Execute = $Execute; Arguments = $Argument; WorkingDirectory = $WorkingDirectory }
}
function Set-ScheduledTask {
    param($TaskName, $TaskPath, $Action)
    $testState.Writes++
    $testTask.Actions = @($Action)
}
try {
    $runner = Join-Path $active $runnerRelative
    [void][IO.Directory]::CreateDirectory((Split-Path -Parent $runner))
    [IO.File]::WriteAllText($runner, '')
    [IO.File]::WriteAllText((Join-Path $active 'artisan'), '')
    $sync = Join-Path $PSScriptRoot 'Sync-OfficeAutomationScheduler.ps1'
    & $sync -OfficeRoot $root
    & $sync -OfficeRoot $root
    if ($testState.Writes -ne 1 -or $testTask.Actions[0].WorkingDirectory -ne $active -or
        !$testTask.Actions[0].Arguments.Contains($runner)) { throw 'Scheduler action did not converge.' }
    Write-Output 'PASS: scheduler follows the active IIS release and repeated synchronization is idempotent.'
} finally {
    [IO.File]::Delete((Join-Path $active 'artisan'))
    [IO.File]::Delete((Join-Path $active $runnerRelative))
    foreach ($relative in @('tools\Scheduler', 'tools', '.', '..')) {
        $path = [IO.Path]::GetFullPath((Join-Path $active $relative))
        if ($path.StartsWith($root + '\', [StringComparison]::OrdinalIgnoreCase) -and [IO.Directory]::Exists($path)) {
            [IO.Directory]::Delete($path)
        }
    }
    [IO.Directory]::Delete($root)
}

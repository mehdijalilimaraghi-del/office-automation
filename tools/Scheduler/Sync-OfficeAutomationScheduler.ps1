#requires -Version 5.1
[CmdletBinding()]
param(
    [string]$OfficeRoot = 'E:\Deploy\OfficeAutomation',
    [string]$TaskName = 'OfficeAutomation Application Scheduler'
)
$ErrorActionPreference = 'Stop'
Import-Module WebAdministration
$releaseRoot = [IO.Path]::GetFullPath((Join-Path $OfficeRoot 'Releases')).TrimEnd('\')
$publicPaths = @(Get-Website | ForEach-Object {
    $path = [Environment]::ExpandEnvironmentVariables([string]$_.physicalPath)
    if ($path -and [IO.Path]::IsPathRooted($path)) {
        $path = [IO.Path]::GetFullPath($path).TrimEnd('\')
        if ($path.StartsWith($releaseRoot + '\', [StringComparison]::OrdinalIgnoreCase) -and
            $path.Substring($releaseRoot.Length) -match '^\\[a-f0-9]{12}\\public$') { $path }
    }
} | Sort-Object -Unique)
if ($publicPaths.Count -ne 1) { throw 'Expected one active OfficeAutomation IIS release.' }
$application = Split-Path -Parent $publicPaths[0]
$runner = Join-Path $application 'tools\Scheduler\Invoke-OfficeAutomationScheduler.ps1'
foreach ($file in @($runner, (Join-Path $application 'artisan'))) {
    if (!(Test-Path -LiteralPath $file -PathType Leaf)) { throw 'Active scheduler runtime is incomplete.' }
}
$tasks = @(Get-ScheduledTask -TaskName $TaskName -ErrorAction Stop)
if ($tasks.Count -ne 1 -or @($tasks[0].Actions).Count -ne 1) { throw 'Expected one application scheduler action.' }
$task = $tasks[0]
$action = $task.Actions[0]
$pattern = '(?i)"(?<release>' + [regex]::Escape($releaseRoot) + '\\[a-f0-9]{12})(?:\\tools\\Scheduler\\Invoke-OfficeAutomationScheduler\.ps1)?"'
$paths = @([regex]::Matches($action.Arguments, $pattern))
if ($paths.Count -ne 2 -or $paths[0].Groups['release'].Value -ne $paths[1].Groups['release'].Value -or
    $action.Arguments -notmatch '(?i)-File\s+"[^"]+\\Invoke-OfficeAutomationScheduler\.ps1"\s+-ApplicationPath\s+"[^"]+"') {
    throw 'Unrecognized scheduler action. Review the existing configuration.'
}
$previous = $paths[0].Groups['release'].Value
if ($previous -ieq $application) { Write-Output "Scheduler uses active IIS release: $application"; return }
$arguments = $action.Arguments.Replace($previous, $application)
$newAction = New-ScheduledTaskAction -Execute $action.Execute -Argument $arguments -WorkingDirectory $application
Set-ScheduledTask -TaskName $TaskName -TaskPath $task.TaskPath -Action $newAction | Out-Null
$updated = Get-ScheduledTask -TaskName $TaskName -TaskPath $task.TaskPath
if ($updated.Actions[0].Arguments -ne $arguments) { throw 'Scheduler action verification failed.' }
Write-Output "Scheduler updated to active IIS release: $application"

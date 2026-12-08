#requires -Version 5.1
$ErrorActionPreference='Stop'
$ast=[Management.Automation.Language.Parser]::ParseFile((Join-Path $PSScriptRoot 'Stop-TelephonyForUpdate.ps1'),[ref]$null,[ref]$null)
$node=$ast.Find({param($n)$n -is [Management.Automation.Language.FunctionDefinitionAst] -and $n.Name -eq 'Stop-FailedGreetingService'},$true)
. ([scriptblock]::Create($node.Extent.Text))
$root=Join-Path $env:TEMP ('office-greeting-update-'+[guid]::NewGuid().ToString('N'));[void][IO.Directory]::CreateDirectory($root)
$status=@{instance_id='fixture';error_code='service_runtime_failed';observed_at=[DateTimeOffset]::UtcNow.ToString('o')}
$failure=@{instance_id='fixture';message='Configured greeting exceeds the bounded duration'}
foreach($pair in @(@('service-status.json',$status),@('service-last-error.json',$failure))){[IO.File]::WriteAllText((Join-Path $root $pair[0]),($pair[1]|ConvertTo-Json))}
$script:stops=0;$script:calls=1;$script:queries=0
function Import-Module {}
function Get-TelephonyPbxStatus {$script:queries++;return [pscustomobject]@{configured=$true;active_calls=$script:calls;running=($script:stops -eq 0)}}
function Get-Service {$s=[pscustomobject]@{Status='Running'};$s|Add-Member -MemberType ScriptMethod -Name WaitForStatus -Value {};return $s}
function Stop-Service {$script:stops++}
$blocked=$false;try{Stop-FailedGreetingService $root $root}catch{$blocked=$true}
if(-not $blocked -or $script:stops){throw 'Active call was interrupted'}
$script:calls=0;Stop-FailedGreetingService $root $root
if($script:stops -ne 1 -or $script:queries -lt 3){throw 'Fresh call check/cleanup verification missing'}
$status.observed_at=[DateTimeOffset]::UtcNow.AddMinutes(-3).ToString('o');[IO.File]::WriteAllText((Join-Path $root 'service-status.json'),($status|ConvertTo-Json))
$blocked=$false;try{Stop-FailedGreetingService $root $root}catch{$blocked=$true}
if(-not $blocked -or $script:stops -ne 1){throw 'Stale failure allowed a service stop'}
'PASS: exact fresh greeting-failure upgrade, active-call refusal, checked idle stop and cleanup; no real service or engine changed.'

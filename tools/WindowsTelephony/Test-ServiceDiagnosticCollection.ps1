#requires -Version 5.1
$ErrorActionPreference='Stop'
$parse=$null;$ast=[Management.Automation.Language.Parser]::ParseFile((Join-Path $PSScriptRoot 'Diagnose-ServiceStartup.ps1'),[ref]$null,[ref]$parse);if($parse){throw $parse[0]}
$node=$ast.Find({param($n)$n -is [Management.Automation.Language.FunctionDefinitionAst] -and $n.Name -eq 'Read-ServiceDiagnostics'},$true)
. ([scriptblock]::Create($node.Extent.Text))
function Get-Service {return [pscustomobject]@{Status='Running'}}
function Start-Service {throw 'Collector must not start a service'}
function Stop-Service {throw 'Collector must not stop a service'}
$root=Join-Path $env:TEMP ('office-service-readonly-'+[guid]::NewGuid().ToString('N'));[void][IO.Directory]::CreateDirectory($root)
[IO.File]::WriteAllText((Join-Path $root 'service-status.json'),' {"runtime_state":"ready","instance_id":"fixture"}')
[IO.File]::WriteAllText((Join-Path $root 'service-last-error.json'),' {"error_type":"SyntheticFailure","line":123}')
$before=(Get-FileHash (Join-Path $root 'service-status.json')).Hash;$r=[ordered]@{patched=$false}
Read-ServiceDiagnostics $root $r
if($r.service_state -ne 'Running' -or $r.service_status.runtime_state -ne 'ready' -or $r.failure.line -ne 123 -or $r.patched -or (Get-FileHash (Join-Path $root 'service-status.json')).Hash -ne $before){throw 'Running-service read-only collection failed'}
'PASS: active service status/original error collected without patching, starting, stopping or rewriting service state.'

foreach($name in @('Test-ServiceDiagnosticPatch','Start-ServiceForDiagnostics')){$node=$ast.Find({param($n)$n -is [Management.Automation.Language.FunctionDefinitionAst] -and $n.Name -eq $name},$true);. ([scriptblock]::Create($node.Extent.Text))}
$fresh=[pscustomobject]@{runtime_state='error';error_code='service_runtime_failed';observed_at=[DateTimeOffset]::UtcNow.ToString('o')}
if(-not(Test-ServiceDiagnosticPatch 'Running' $fresh) -or -not(Test-ServiceDiagnosticPatch 'Stopped' $null)){throw 'Confirmed failure/stopped guard rejected'}
Start-ServiceForDiagnostics $false
$fresh.observed_at=[DateTimeOffset]::UtcNow.AddMinutes(-3).ToString('o')
if(Test-ServiceDiagnosticPatch 'Running' $fresh){throw 'Stale failure allowed a patch'}
$fresh.observed_at=[DateTimeOffset]::UtcNow.ToString('o');$fresh.runtime_state='ready'
if((Test-ServiceDiagnosticPatch 'Running' $fresh) -or (Test-ServiceDiagnosticPatch 'StartPending' $fresh)){throw 'Healthy/unconfirmed service allowed a patch'}
'PASS: exact failure freshness guard; running-service branch never starts or stops the service.'

$guard=$ast.Find({param($n)$n -is [Management.Automation.Language.IfStatementAst] -and $n.Extent.Text.StartsWith('if(-not $CollectOnly){')},$true)
if(-not $guard){throw 'Read-only mutation guard is missing'}
& {param($code)
 $CollectOnly=$true;$report=[ordered]@{}
 function Get-Service {throw 'Read-only branch entered service preparation'}
 function Start-Service {throw 'Read-only branch started a service'}
 function Stop-Service {throw 'Read-only branch stopped a service'}
 function Copy-Item {throw 'Read-only branch changed installed files'}
 . ([scriptblock]::Create($code))
 if($report.collection_mode -ne 'read_only'){throw 'Actual read-only branch did not complete'}
} $guard.Extent.Text
'PASS: actual CollectOnly branch skips all patch/start/stop operations.'

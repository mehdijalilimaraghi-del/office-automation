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

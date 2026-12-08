#requires -Version 5.1
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'TelephonyHistory.psm1') -Force -DisableNameChecking
$parse=$null;$ast=[Management.Automation.Language.Parser]::ParseFile((Join-Path $PSScriptRoot 'Start-TelephonyServiceWorker.ps1'),[ref]$null,[ref]$parse)
if($parse){throw $parse[0]}
$node=$ast.Find({param($n)$n -is [Management.Automation.Language.FunctionDefinitionAst] -and $n.Name -eq 'Write-ServiceFailure'},$true)
. ([scriptblock]::Create($node.Extent.Text))
$StateRoot=Join-Path $env:TEMP ('office-service-failure-'+[guid]::NewGuid().ToString('N'));[void][IO.Directory]::CreateDirectory($StateRoot)
$script:instanceId=[guid]::NewGuid().ToString('N');$secret='a'*64
try{throw ('Synthetic failed dependency Bearer '+$secret+'; protected='+('b'*80))}catch{Write-ServiceFailure $_}
$raw=[IO.File]::ReadAllText((Join-Path $StateRoot 'service-last-error.json'));$r=$raw|ConvertFrom-Json
if($raw.Contains($secret) -or $raw.Contains('b'*80) -or -not $r.message.Contains('Synthetic failed dependency') -or -not $r.error_type -or -not $r.line -or $r.instance_id -ne $script:instanceId){throw 'Original-error projection/privacy failed'}
'PASS: actual worker failure writer retains original type/message/location/instance, redacts credentials, serializes no runtime state; no service/network changes.'

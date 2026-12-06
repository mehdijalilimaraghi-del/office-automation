#requires -Version 5.1
$ErrorActionPreference='Stop'
$errors=$null;$ast=[Management.Automation.Language.Parser]::ParseFile((Join-Path $PSScriptRoot 'Invoke-TelephonyOperation.ps1'),[ref]$null,[ref]$errors)
if($errors.Count){throw $errors[0]}
$try=$ast.EndBlock.Statements|Where-Object {$_ -is [Management.Automation.Language.TryStatementAst]}|Select-Object -First 1
$fixtureSourceRoot=$PSScriptRoot;$text=$try.Body.Extent.Text.Replace('$PSScriptRoot','$fixtureSourceRoot');$body=[scriptblock]::Create($text.Substring(1,$text.Length-2))
$LabRoot=Join-Path $env:TEMP ('office-history-operation-'+[guid]::NewGuid().ToString('N'));[void][IO.Directory]::CreateDirectory($LabRoot)
[IO.File]::WriteAllText((Join-Path $LabRoot 'lab-state.json'),'{}')
$DataRoot=$LabRoot;$EngineDirectory='unused';$RuntimeState='ready'
$script:imports=0;$script:sends=0;$script:faxSends=0
function Import-Module {}
function Import-TelephonyCallHistory {$script:imports++;return [pscustomobject]@{imported=1;rejected=0}}
function Import-TelephonyFaxHistory {return [pscustomobject]@{imported=0}}
function Send-TelephonyCallHistory {$script:sends++;return [pscustomobject]@{delivered=1;failed=0}}
function Send-TelephonyFaxHistory {$script:faxSends++;return [pscustomobject]@{delivered=0;failed=0}}
function Sync-TelephonyAutomation {throw 'History delivery fetched settings'}
function Get-TelephonyConnection {throw 'History worker fell through into settings snapshot'}
function Apply-TelephonyConfiguration {throw 'History worker applied settings'}
$Action='DeliverHistory';$result=& $body
if(-not $result.success -or $result.delivery.delivered -ne 1 -or $script:sends -ne 1 -or $script:faxSends -ne 1){throw 'Fast history worker did not deliver records'}
$Action='History';$result=& $body
if(-not $result.success -or $script:imports -ne 2 -or $script:sends -ne 1 -or $script:faxSends -ne 1){throw 'Standalone history attempted upload'}
'PASS: actual worker body imports and delivers completed history without configuration polling/apply; standalone action never uploads.'
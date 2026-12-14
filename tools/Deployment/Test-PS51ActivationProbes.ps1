#requires -Version 5.1
param([Parameter(Mandatory=$true)][string]$BootstrapDirectory)
$ErrorActionPreference='Stop'
$path=Join-Path $PSScriptRoot 'Activate-20261214-OnServer.ps1';$errors=$null;$ast=[Management.Automation.Language.Parser]::ParseFile($path,[ref]$null,[ref]$errors);if($errors){throw $errors[0]}
foreach($name in @('Invoke-PrivatePhpProbe','Assert-CanonicalEnvironment')){$node=$ast.Find({param($n)$n -is [Management.Automation.Language.FunctionDefinitionAst] -and $n.Name -eq $name},$true);. ([scriptblock]::Create($node.Extent.Text))}
$legacy=$ast.FindAll({param($n)$n -is [Management.Automation.Language.CommandAst] -and $n.CommandElements.Count -gt 1 -and $n.CommandElements[1].Extent.Text -eq '-r'},$true);if($legacy.Count){throw 'Legacy -r invocation remains'}
$root=Join-Path $env:TEMP ("office PHP آزمون 'quoted' "+[guid]::NewGuid().ToString('N'));New-Item -ItemType Directory $root|Out-Null;$private=Join-Path $root 'private';$php=(Get-Command php.exe).Source
$tree=[IO.Path]::GetFullPath($BootstrapDirectory)
if(-not(Test-Path -LiteralPath (Join-Path $tree 'vendor/autoload.php'))){throw 'Use an isolated prepared build with Composer dependencies.'}
$a=Join-Path $root 'active sample.env';$b=Join-Path $root 'shared sample.env'
[IO.File]::WriteAllText($a,"APP_KEY=synthetic`nAPP_ENV=production`n");[IO.File]::WriteAllText($b,"# comment`nAPP_ENV=production`nAPP_KEY=synthetic`n")
$fn=$ast.Find({param($n)$n -is [Management.Automation.Language.FunctionDefinitionAst] -and $n.Name -eq 'Assert-CanonicalEnvironment'},$true)
$command=$fn.Find({param($n)$n -is [Management.Automation.Language.CommandAst] -and $n.GetCommandName() -eq 'Invoke-PrivatePhpProbe'},$true)
$index=0;for($i=0;$i -lt $command.CommandElements.Count;$i++){if($command.CommandElements[$i].Extent.Text -eq '-Code'){$index=$i+1;break}}
$code=$command.CommandElements[$index].Value
$result=Invoke-PrivatePhpProbe -Php $php -Code $code -Arguments @($tree,$a,$b) -PrivateRoot $private -WorkingDirectory $tree
if($result -ne 'same'){throw 'Equivalent dotenv files failed under PS5.1'}
[IO.File]::AppendAllText($b,"APP_DEBUG=true`n");$result=Invoke-PrivatePhpProbe -Php $php -Code $code -Arguments @($tree,$a,$b) -PrivateRoot $private -WorkingDirectory $tree
if($result -ne 'different'){throw 'Real settings difference was not detected'}
$queue=$ast.Find({param($n)$n -is [Management.Automation.Language.CommandAst] -and $n.GetCommandName() -eq 'Invoke-PrivatePhpProbe' -and $n.Extent.Text.Contains('queue.default')},$true)
for($i=0;$i -lt $queue.CommandElements.Count;$i++){if($queue.CommandElements[$i].Extent.Text -eq '-Code'){$queueCode=$queue.CommandElements[$i+1].Value;break}}
$result=Invoke-PrivatePhpProbe -Php $php -Code $queueCode -PrivateRoot $private -WorkingDirectory $tree
if($result -ne 'database'){throw 'Actual queue configuration probe failed under PS5.1'}
$result=Invoke-PrivatePhpProbe -Php $php -Code 'echo json_encode(array_slice($argv,1),JSON_UNESCAPED_UNICODE);' -Arguments @("spaces and 'apostrophe'",'C:\مسیر فارسی\sample.env') -PrivateRoot $private -WorkingDirectory $root
$argvResult=$result|ConvertFrom-Json;if($argvResult[0] -ne "spaces and 'apostrophe'" -or $argvResult[1] -ne 'C:\مسیر فارسی\sample.env'){throw 'Unicode/spaced argument round trip failed'}
$failed=$false;try{Invoke-PrivatePhpProbe -Php $php -Code 'throw new \RuntimeException("sensitive-fixture-value");' -PrivateRoot $private -WorkingDirectory $root|Out-Null}catch{$failed=$true;if($_.Exception.Message.Contains('sensitive-fixture-value')){throw 'PHP error leaked private message'}}
if(-not $failed){throw 'Probe error was accepted as an environment comparison'}
if(@(Get-ChildItem -LiteralPath $private -Force).Count){throw 'Temporary PHP files retained'}
$acl=Get-Acl -LiteralPath $private;if(-not $acl.AreAccessRulesProtected){throw 'Probe directory inherits public permissions'}
$allowed=@([Security.Principal.WindowsIdentity]::GetCurrent().User.Value,'S-1-5-18','S-1-5-32-544');foreach($rule in $acl.GetAccessRules($true,$true,[Security.Principal.SecurityIdentifier])){if($rule.IdentityReference.Value -notin $allowed){throw 'Probe directory granted an unrelated account'}}
'PASS: exact environment and queue probes under Windows PowerShell5.1; equivalent/different env, real bootstrap, Unicode/spaces/apostrophes, secret-free error separation, private ACL and temporary-file cleanup. No server touched.'

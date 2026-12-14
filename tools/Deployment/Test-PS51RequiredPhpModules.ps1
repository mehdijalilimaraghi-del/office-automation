#requires -Version 5.1
param([Parameter(Mandatory=$true)][string]$Php,[Parameter(Mandatory=$true)][string]$IniPath)
$ErrorActionPreference='Stop'
$source=Join-Path $PSScriptRoot 'Activate-20261214-OnServer.ps1'
$errors=$null;$ast=[Management.Automation.Language.Parser]::ParseFile($source,[ref]$null,[ref]$errors)
if($errors){throw $errors[0]}
foreach($name in @('Add-RequiredPhpModules','Enable-RequiredPhpModules')){
 $node=$ast.Find({param($n)$n -is [Management.Automation.Language.FunctionDefinitionAst] -and $n.Name -eq $name},$true)
 . ([scriptblock]::Create($node.Extent.Text))
}
$ini=[IO.Path]::GetFullPath($IniPath)
$before=(Get-FileHash -LiteralPath $ini).Hash
$text=[IO.File]::ReadAllText($ini)
# Only synthetic candidate files are changed; the installed development php.ini stays intact.
$text=[regex]::Replace($text,'(?im)^[ \t]*extension[ \t]*=[ \t]*[^\r\n]*(?:curl|gd|intl)(?:\.dll)?["'']?[ \t]*(?:;[^\r\n]*)?\r?$','; disabled for synthetic module test')
$ext=Join-Path ([IO.Path]::GetDirectoryName($php)) 'ext'
$dlls=@('curl','gd','intl'|ForEach-Object {Join-Path $ext ('php_'+$_+'.dll')})
foreach($dll in $dlls){if(-not(Test-Path -LiteralPath $dll)){throw 'Bundled fixture DLL missing'}}
$candidate=Add-RequiredPhpModules $text $dlls
if(-not $candidate.EndsWith($text)){throw 'Unrelated ini settings changed'}
foreach($dll in $dlls){if(-not $candidate.Contains('extension="'+$dll+'"')){throw 'Required absolute directive absent'}}
$failed=$false;try{Add-RequiredPhpModules $text @('bad"path.dll')|Out-Null}catch{$failed=$true}
if(-not $failed){throw 'Unsafe directive was accepted'}
$file=Join-Path $env:TEMP ('office-php-modules-'+[guid]::NewGuid().ToString('N')+'.ini')
try{
 [IO.File]::WriteAllText($file,$candidate,[Text.UTF8Encoding]::new($false))
 $scan=$env:PHP_INI_SCAN_DIR
 $emptyScan=Join-Path $env:TEMP ('office-empty-scan-'+[guid]::NewGuid().ToString('N'));[IO.Directory]::CreateDirectory($emptyScan)|Out-Null
 try{$env:PHP_INI_SCAN_DIR=$emptyScan;$loaded=@(& $php -c $file -m)}finally{$env:PHP_INI_SCAN_DIR=$scan;[IO.Directory]::Delete($emptyScan,$false)}
 if($LASTEXITCODE -ne 0){throw 'Synthetic candidate PHP failed'}
 foreach($name in @('curl','gd','intl')){if($name -notin $loaded){throw ('Missing candidate module: '+$name)}}
 Enable-RequiredPhpModules $php 'C:\nonexistent-idempotence-fixture'
 if((Get-FileHash -LiteralPath $ini).Hash -ne $before){throw 'Installed development php.ini was changed'}
 'PASS: PS5.1 parser; curl/gd/intl native candidate load; unrelated settings preserved; unsafe path refused; loaded-module idempotence; real ini untouched.'
}finally{if(Test-Path -LiteralPath $file){[IO.File]::Delete($file)}}
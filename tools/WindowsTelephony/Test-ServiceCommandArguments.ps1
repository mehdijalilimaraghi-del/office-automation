#requires -Version 5.1
$ErrorActionPreference='Stop'
$root=Join-Path $env:TEMP ('office-service-argv-'+[guid]::NewGuid().ToString('N'));[void][IO.Directory]::CreateDirectory($root)
$source=Join-Path $root 'Arguments.cs';$exe=Join-Path $root 'Arguments.exe';$captured=Join-Path $root 'arguments.txt'
$code='using System;using System.IO;using System.Linq;using System.Text;class Program{static int Main(string[] args){File.WriteAllLines(Environment.GetEnvironmentVariable("OFFICE_TELEPHONY_SC_ARGS"),args.Select(a=>Convert.ToBase64String(Encoding.UTF8.GetBytes(a))));return 0;}}'
[IO.File]::WriteAllText($source,$code,[Text.UTF8Encoding]::new($false))
& (Join-Path $env:WINDIR 'Microsoft.NET/Framework64/v4.0.30319/csc.exe') /nologo /target:exe ('/out:'+$exe) $source
if($LASTEXITCODE -ne 0){throw 'Argument fixture compilation failed'}
$errors=$null;$ast=[Management.Automation.Language.Parser]::ParseFile((Join-Path $PSScriptRoot 'Install-TelephonyService.ps1'),[ref]$null,[ref]$errors);if($errors.Count){throw $errors[0]}
foreach($name in @('ConvertTo-TelephonyWindowsArgument','Invoke-ServiceControl')){$node=$ast.Find({param($n)$n -is [Management.Automation.Language.FunctionDefinitionAst] -and $n.Name -eq $name},$true);if($node){. ([scriptblock]::Create($node.Extent.Text))}}
$sc=$exe;$image='"C:\Program Files\OfficeAutomation\تلفن سازمانی\Host.exe" --service "C:\ProgramData\OfficeAutomation\Telephony\Service"'
$old=[Environment]::GetEnvironmentVariable('OFFICE_TELEPHONY_SC_ARGS');[Environment]::SetEnvironmentVariable('OFFICE_TELEPHONY_SC_ARGS',$captured)
try{
 Invoke-ServiceControl -Arguments @('create','Fixture','binPath=',$image,'obj=','NT SERVICE\Fixture')
 $received=@([IO.File]::ReadAllLines($captured)|ForEach-Object {[Text.Encoding]::UTF8.GetString([Convert]::FromBase64String($_))})
 if($received.Count -ne 6 -or $received[3] -ne $image -or $received[5] -ne 'NT SERVICE\Fixture'){throw 'Service command lost argument boundaries or embedded executable quotes'}
 Write-Output 'PASS: actual Windows command-line round-trip preserves service image quotes, Unicode, spaces and virtual identity; no SCM changes.'
}finally{[Environment]::SetEnvironmentVariable('OFFICE_TELEPHONY_SC_ARGS',$old)}

#requires -Version 5.1
$ErrorActionPreference='Stop'
Add-Type -AssemblyName System.IO.Compression.FileSystem
$root=Join-Path $env:TEMP ('office-server-native-tests-'+[guid]::NewGuid().ToString('N'));[IO.Directory]::CreateDirectory($root)|Out-Null
$source=Join-Path $PSScriptRoot 'Launcher.cs';$compiler=Join-Path $env:WINDIR 'Microsoft.NET/Framework64/v4.0.30319/csc.exe'
$harness=Join-Path $root 'Harness.cs'
$code='using System;using System.IO;namespace OfficeAutomation.ServerSetup { internal static class Fixture { static int Main(string[] args){try {foreach(string path in new[]{"../escape","/absolute","C:/escape","a/../escape","a/./bad","a/trailing.","a/trailing "}){bool refused=false;try{Program.SafePath(Path.GetTempPath(),path);}catch(IOException){refused=true;}if(!refused)throw new Exception("Unsafe path accepted");}bool failed=false;try{string staged=Program.Extract();Program.Cleanup(staged);if(Directory.Exists(staged))throw new Exception("Staging cleanup failed");}catch(Exception){failed=true;}if(failed!=(args[0]=="reject"))throw new Exception("Unexpected extraction outcome");return 0;}catch(Exception e){Console.Error.WriteLine(e.Message);return 1;}}}}'
[IO.File]::WriteAllText($harness,$code)
$required=@('ServerSetup.ps1','Install-Server.ps1','ServerDeployment.psm1','ServerDatabase.php','Application/artisan','Application/vendor/autoload.php','Application/public/build/manifest.json','Runtime/php/php.exe','Runtime/php/php-cgi.exe')
foreach($case in @('valid','tamper','escape','duplicate','missing')){
 $zipFile=Join-Path $root ($case+'.zip');$zip=[IO.Compression.ZipFile]::Open($zipFile,'Create');$files=@()
 try{
  foreach($name in $required){if($case -eq 'missing' -and $name -eq 'Runtime/php/php.exe'){continue};$bytes=[Text.Encoding]::UTF8.GetBytes('synthetic package fixture');$sha=[Security.Cryptography.SHA256]::Create();try{$hash=[BitConverter]::ToString($sha.ComputeHash($bytes)).Replace('-','').ToLowerInvariant()}finally{$sha.Dispose()};$files+=@{path=$name;sha256=$hash};if($case -eq 'tamper' -and $name -eq 'Application/artisan'){$bytes=[Text.Encoding]::UTF8.GetBytes('altered')};$entry=$zip.CreateEntry($name);$stream=$entry.Open();try{$stream.Write($bytes,0,$bytes.Length)}finally{$stream.Dispose()}}
  if($case -eq 'escape'){$entry=$zip.CreateEntry('../escape.txt');$entry.Open().Dispose()}
  if($case -eq 'duplicate'){$entry=$zip.CreateEntry('Application/artisan');$entry.Open().Dispose()}
  $manifest=@{schema_version=1;product='OfficeAutomation.Server';source_commit=('a'*40);version='1.0.0';files=$files}|ConvertTo-Json -Depth 6
  $entry=$zip.CreateEntry('server-package.json');$writer=[IO.StreamWriter]::new($entry.Open(),[Text.UTF8Encoding]::new($false));try{$writer.Write($manifest)}finally{$writer.Dispose()}
 }finally{$zip.Dispose()}
 $exe=Join-Path $root ($case+'.exe')
 & $compiler /nologo /target:exe /platform:x64 /main:OfficeAutomation.ServerSetup.Fixture /reference:System.Windows.Forms.dll /reference:System.IO.Compression.dll /reference:System.IO.Compression.FileSystem.dll /reference:System.Web.Extensions.dll ('/resource:'+$zipFile+',Server.Payload') ('/out:'+$exe) $source $harness
 if($LASTEXITCODE -ne 0){throw 'Native fixture compilation failed'}
 $expected=if($case -eq 'valid'){'accept'}else{'reject'}
 & $exe $expected
 if($LASTEXITCODE -ne 0){throw ('Native package test failed: '+$case)}
 Write-Output ('PASS: native archive '+$case)
}
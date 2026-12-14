#requires -Version 5.1
param([Parameter(Mandatory)][string]$Application,[Parameter(Mandatory)][string]$Dependencies,[Parameter(Mandatory)][string]$Output,[string]$Version='1.0.0',[string]$SourceCommit='f048382d4d9279d8551ae91738e7cdd719c35ef7')
$ErrorActionPreference='Stop'
if(Test-Path $Output){throw 'Use a new build output directory.'}
if($Version -notmatch '\A\d+\.\d+\.\d+\z' -or $SourceCommit -notmatch '\A[a-f0-9]{40}\z'){throw 'Invalid build identity.'}
$head=(& git -C $Application rev-parse HEAD).Trim();if($LASTEXITCODE -ne 0){throw 'Application input must be a reviewed checkout/artifact.'}
if($head -ne $SourceCommit){$subject=(& git -C $Application log -1 --format=%s).Trim();if($subject -notmatch ('^Deploy master '+[regex]::Escape($SourceCommit.Substring(0,12))+'(?:\s|$)')){throw 'Application input does not match the declared source commit.'}}
$dirty=@(& git -C $Application status --porcelain --untracked-files=normal);if($LASTEXITCODE -ne 0 -or $dirty.Count){throw 'Application input must have a clean source/artifact working tree.'}
& (Join-Path $PSScriptRoot 'Get-Prerequisites.ps1') -Destination $Dependencies
[IO.Directory]::CreateDirectory($Output)|Out-Null;$outputPath=[IO.Path]::GetFullPath($Output);$payload=Join-Path $outputPath 'payload';[IO.Directory]::CreateDirectory($payload)|Out-Null
foreach($file in @('ServerDeployment.psm1','ServerDatabase.php','Install-Server.ps1','ServerSetup.ps1','ServerGitHub.psm1','Get-Update.ps1')){Copy-Item (Join-Path $PSScriptRoot $file) $payload}
$fonts=Join-Path $payload 'Fonts';[IO.Directory]::CreateDirectory($fonts)|Out-Null;Copy-Item (Join-Path $PSScriptRoot '../WindowsTelephony/Fonts/Vazirmatn-Regular.ttf') $fonts;Copy-Item (Join-Path $PSScriptRoot '../WindowsTelephony/Fonts/OFL.txt') $fonts
$fontLoader=[IO.File]::ReadAllText((Join-Path $PSScriptRoot '../WindowsTelephony/DesktopFont.cs')).Replace('namespace OfficeAutomation.Telephony','namespace OfficeAutomation.Server');[IO.File]::WriteAllText((Join-Path $fonts 'FontLoader.cs'),$fontLoader,[Text.UTF8Encoding]::new($true))
$app=Join-Path $payload 'Application';[IO.Directory]::CreateDirectory($app)|Out-Null
foreach($dir in @('app','bootstrap','config','database','lang','public','resources','routes','vendor')){
 $source=Join-Path $Application $dir;if(-not(Test-Path $source)){throw ('Incomplete build input: '+$dir)}
 Copy-Item $source (Join-Path $app $dir) -Recurse
}
Copy-Item (Join-Path $Application 'artisan') $app
foreach($file in @('composer.json','composer.lock')){Copy-Item (Join-Path $Application $file) $app}
$cache=Join-Path $app 'bootstrap/cache';foreach($file in Get-ChildItem $cache -File -Force){[IO.File]::Delete($file.FullName)}
if(Test-Path (Join-Path $app 'public/storage')){throw 'Build input must not contain public/storage junction.'}
foreach($entry in Get-ChildItem $app -Force -Recurse){if(($entry.Attributes -band [IO.FileAttributes]::ReparsePoint) -ne 0){throw 'Redirected application input.'};if($entry.Name -match '^\.env($|\.)'){throw 'Environment file in application input.'}}
$runtime=Join-Path $payload 'Runtime/php';[IO.Directory]::CreateDirectory($runtime)|Out-Null
Expand-Archive (Join-Path $Dependencies 'php.zip') $runtime
$drivers=Join-Path $outputPath 'driver-stage';Expand-Archive (Join-Path $Dependencies 'sqlsrv.zip') $drivers
foreach($name in @('sqlsrv','pdo_sqlsrv')){$files=@(Get-ChildItem $drivers -Recurse -Filter ('php_'+$name+'_84_nts_x64.dll'));if($files.Count -ne 1){throw 'Matching PHP8.4 NTS x64 driver not found.'};Copy-Item $files[0].FullName (Join-Path $runtime ('ext/php_'+$name+'.dll'))}
$pre=Join-Path $payload 'Prerequisites';[IO.Directory]::CreateDirectory($pre)|Out-Null;foreach($name in @('odbc17.msi','rewrite.msi','vc_redist.x64.exe','sql-express.exe')){Copy-Item (Join-Path $Dependencies $name) $pre}
$files=@(Get-ChildItem $payload -Recurse -File|Sort-Object FullName|ForEach-Object {[ordered]@{path=$_.FullName.Substring($payload.Length+1).Replace('\','/');sha256=(Get-FileHash $_.FullName).Hash.ToLowerInvariant()}})
$manifest=[ordered]@{schema_version=1;product='OfficeAutomation.Server';version=$Version;php_version='8.4.28';source_commit=$SourceCommit;files=$files}
[IO.File]::WriteAllText((Join-Path $payload 'server-package.json'),($manifest|ConvertTo-Json -Depth 6),[Text.UTF8Encoding]::new($false))
Import-Module (Join-Path $PSScriptRoot 'ServerDeployment.psm1') -Force;Get-ServerPackage $payload|Out-Null
Add-Type -AssemblyName System.IO.Compression.FileSystem
$zip=Join-Path $outputPath 'payload.zip';[IO.Compression.ZipFile]::CreateFromDirectory($payload,$zip,[IO.Compression.CompressionLevel]::Optimal,$false)
$compiler=Join-Path $env:WINDIR 'Microsoft.NET/Framework64/v4.0.30319/csc.exe';$exe=Join-Path $outputPath 'OfficeAutomation-Server-Setup.exe'
$launcherSource=Join-Path $outputPath 'Launcher.versioned.cs';$launcher=[IO.File]::ReadAllText((Join-Path $PSScriptRoot 'Launcher.cs')).Replace('1.0.0.0',($Version+'.0'));[IO.File]::WriteAllText($launcherSource,$launcher,[Text.UTF8Encoding]::new($true))
& $compiler /nologo /target:winexe /platform:x64 /optimize+ /reference:System.Windows.Forms.dll /reference:System.IO.Compression.dll /reference:System.IO.Compression.FileSystem.dll /reference:System.Web.Extensions.dll ('/win32icon:'+(Join-Path $PSScriptRoot 'server.ico')) ('/resource:'+$zip+',Server.Payload') ('/out:'+$exe) $launcherSource
if($LASTEXITCODE -ne 0){throw 'Native setup compilation failed.'}
$p=Start-Process $exe -ArgumentList '--verify' -WindowStyle Hidden -PassThru -Wait;if($p.ExitCode -ne 0){throw 'Embedded package verification failed.'}
Write-Output ('Built and verified: '+$exe);Write-Output ('SHA256: '+(Get-FileHash $exe).Hash)
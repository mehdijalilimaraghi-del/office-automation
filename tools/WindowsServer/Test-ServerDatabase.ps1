#requires -Version 5.1
param([string]$PhpPath)
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'ServerDeployment.psm1') -Force
$root=Join-Path $env:TEMP ('office-server-bridge-test-'+[guid]::NewGuid().ToString('N'));[IO.Directory]::CreateDirectory($root)|Out-Null
$helper=Join-Path $PSScriptRoot 'ServerDatabase.php';$php=if($PhpPath){$PhpPath}else{(Get-Command php.exe).Source}
function Bridge($Value){$raw=Invoke-ServerPhp $php $helper -InputJson ($Value|ConvertTo-Json -Compress -Depth 8);$raw|ConvertFrom-Json}
$r=Bridge @{mode='invalid';db_database='office_automation_test'};if($r.ok -or $r.code -ne 'unknown_database_operation'){throw 'Unknown operation not rejected'}
$r=Bridge @{mode='invalid';db_database='bad]; DROP DATABASE x;--'};if($r.ok -or $r.code -ne 'invalid_database_identifier'){throw 'Database injection not rejected'}
$release=Join-Path $root 'release';$migrations=Join-Path $release 'database/migrations';[IO.Directory]::CreateDirectory($migrations)|Out-Null
$file=Join-Path $migrations '2026_01_01_synthetic.php';[IO.File]::WriteAllText($file,'<?php /* synthetic */')
$manifest=@{files=@(@{path='Application/database/migrations/2026_01_01_synthetic.php';sha256=('a'*64)})}
[IO.File]::WriteAllText((Join-Path $root 'server-package.json'),($manifest|ConvertTo-Json -Depth 6))
$r=Bridge @{mode='health';db_database='office_automation_test';release=$release;package_root=$root};if($r.ok -or $r.code -ne 'migration_bytes_not_approved'){throw 'Unreviewed migration not rejected'}
[IO.File]::WriteAllText((Join-Path $root 'server-package.json'),'{bad-json')
$r=Bridge @{mode='health';db_database='office_automation_test';release=$release;package_root=$root};if($r.ok -or $r.code -ne 'database_or_runtime_operation_failed'){throw 'Malformed manifest handling failed'}
'PASS: PHP bridge stdin/JSON across PS5.1, database identifier injection refusal, unapproved migration bytes, malformed-manifest redaction. No database connection was made.'
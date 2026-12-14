#requires -Version 5.1
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'ServerDeployment.psm1') -Force
function Assert([bool]$Condition,[string]$Message){if(-not $Condition){throw $Message}}
function Refuses([scriptblock]$Action){$refused=$false;try{& $Action|Out-Null}catch{$refused=$true};Assert $refused 'Unsafe input was accepted'}
foreach($path in @('C:\','\\host\share','relative\path',($env:WINDIR+'\unsafe'))){Refuses {Assert-ServerPath $path}}
$root=Join-Path $env:TEMP ('office-server-fixture-'+[guid]::NewGuid().ToString('N'))
Assert ((Assert-ServerPath $root) -eq $root) 'Valid dedicated path refused'
$text="APP_KEY=unchanged`r`nAPP_URL=http://previous`r`nOTHER=value`r`n"
$next=Set-ServerEnvValues $text ([ordered]@{APP_URL='http://new-host';DB_PASSWORD='literal$with"quote\slash'})
Assert ($next.Contains('APP_KEY=unchanged')) 'APP_KEY changed'
Assert ($next.Contains('OTHER=value')) 'Unrelated setting changed'
Assert ($next.Contains('APP_URL="http://new-host"')) 'Setting not updated'
Refuses {Set-ServerEnvValues "APP_URL=a`nAPP_URL=b" @{APP_URL='c'}}
Refuses {ConvertTo-ServerEnvValue "bad`nINJECT=true"}
Assert ((Set-ServerEnvValues $next @{APP_URL='http://new-host'}) -eq $next) 'Environment update is not idempotent'
'PASS: path confinement, existing APP_KEY preservation, unrelated settings, literal password escaping, duplicate/newline rejection and idempotence.'
$shared=Join-Path $root 'shared';[IO.Directory]::CreateDirectory((Join-Path $shared 'files'))|Out-Null
[IO.File]::WriteAllText((Join-Path $shared '.env'),'APP_KEY=synthetic-only')
[IO.File]::WriteAllText((Join-Path $shared 'files/example.txt'),'synthetic attachment')
$backup=Join-Path $root 'backup';Save-ServerSharedBackup $shared $backup|Out-Null
Assert ([IO.File]::ReadAllText((Join-Path $backup '.env')) -eq 'APP_KEY=synthetic-only') 'Environment backup lost'
Assert ([IO.File]::ReadAllText((Join-Path $backup 'files/example.txt')) -eq 'synthetic attachment') 'Attachment backup lost'
Refuses {Save-ServerSharedBackup $shared $backup}
'PASS: exact shared-file backup and readback verification, including environment and attachments; existing backup destination refused.'
$config=@{url='http://corrected-host';db_host='localhost\SQLEXPRESS';db_port='';db_database='office_automation_test';db_user='corrected-user';db_password='corrected-password';trust_sql_certificate=$true;integrated=$false}
$pending=Set-ServerPendingEnvironment "APP_KEY=original-key`nKEEP=original-setting`nDB_PASSWORD=old-value" $config
Assert ($pending.Contains('APP_KEY=original-key')) 'Pending retry regenerated original key'
Assert ($pending.Contains('KEEP=original-setting')) 'Pending retry changed unrelated setting'
Assert ($pending.Contains('DB_TRUST_SERVER_CERTIFICATE="true"')) 'Corrected SQL trust choice not applied'
Assert ($pending.Contains('DB_PASSWORD="corrected-password"')) 'Corrected SQL password not applied'
$config.integrated=$true;$pending=Set-ServerPendingEnvironment $pending $config
Assert ($pending.Contains('DB_USERNAME=null') -and $pending.Contains('DB_PASSWORD=null')) 'Integrated credentials must remain null'
Refuses {Set-ServerPendingEnvironment 'APP_URL=http://bad' $config}
'PASS: initial-install retry accepts corrected SQL settings while preserving original APP_KEY and unrelated settings; missing key refused.'
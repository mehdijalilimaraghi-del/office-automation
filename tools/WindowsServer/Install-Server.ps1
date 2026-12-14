#requires -Version 5.1
param([Parameter(Mandatory)][string]$Request,[Parameter(Mandatory)][string]$PackageRoot)
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PackageRoot 'ServerDeployment.psm1') -Force
Add-Type -AssemblyName System.Security
$raw=[Security.Cryptography.ProtectedData]::Unprotect([IO.File]::ReadAllBytes($Request),$null,'LocalMachine')
try{$settings=[Text.Encoding]::UTF8.GetString($raw)|ConvertFrom-Json}finally{[Array]::Clear($raw,0,$raw.Length);[IO.File]::Delete($Request)}
$c=@{};foreach($p in $settings.PSObject.Properties){$c[$p.Name]=$p.Value}
$root=Assert-ServerPath $c.root;$data=Assert-ServerPath $c.data
if($root -eq $data -or $root.StartsWith($data+'\',[StringComparison]::OrdinalIgnoreCase) -or $data.StartsWith($root+'\',[StringComparison]::OrdinalIgnoreCase)){throw 'Program and data folders must be separate.'}
$admin=[Security.Principal.WindowsPrincipal]::new([Security.Principal.WindowsIdentity]::GetCurrent())
if(-not $admin.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)){throw 'Administrator permission required.'}
$mutex=[Threading.Mutex]::new($false,'Global\OfficeAutomation.ServerSetup');$owned=$false;$log=$null
try{
 $owned=$mutex.WaitOne(0);if(-not $owned){throw 'Another server operation is running.'}
 if(-not(Test-Path (Join-Path $data 'installation.json'))){if(-not $c.admin_email -or ([string]$c.admin_password).Length -lt 12){throw 'A valid initial administrator email and password of at least 12 characters are required.'};try{$mail=[Net.Mail.MailAddress]::new($c.admin_email);if($mail.Address -ne $c.admin_email){throw 'invalid'}}catch{throw 'Invalid initial administrator email.'}}
 $package=Get-ServerPackage $PackageRoot
 $poolPaused=$false;$taskWasEnabled=$false;$committed=$false
 $statePath=Join-Path $data 'installation.json';$upgrade=Test-Path $statePath
 $pendingPath=Join-Path $data 'setup-pending.json';$pending=$null
 if(Test-Path $pendingPath){$pending=Get-Content $pendingPath -Raw|ConvertFrom-Json;if($pending.product -ne 'OfficeAutomation.Server' -or $pending.root -ne $root -or $pending.data -ne $data){throw 'Pending setup ownership mismatch.'}}
 if((Test-Path $root) -and -not $upgrade -and -not $pending -and @(Get-ChildItem $root -Force).Count){throw 'Unregistered nonempty program folder refused.'}
 if((Test-Path $data) -and -not $upgrade -and -not $pending -and @(Get-ChildItem $data -Force).Count){throw 'Unregistered nonempty data folder refused.'}
 if(-not $upgrade){Protect-ServerDirectory $data}
 $log=Join-Path $data ('setup-'+(Get-Date -Format yyyyMMdd-HHmmss)+'-'+[guid]::NewGuid().ToString('N')+'.log')
 function Step([string]$Text){[IO.File]::AppendAllText($log,$Text+"`r`n");Write-Output $Text}
 $secretPath=Join-Path $data 'Private/connection.bin'
 if($upgrade){
  $state=Get-Content $statePath -Raw|ConvertFrom-Json
  if($state.product -ne 'OfficeAutomation.Server' -or $state.root -ne $root){throw 'Existing installation identity mismatch.'}
  if([version]$package.version -lt [version]$state.version){throw 'Automatic downgrade is refused.'}
  if($package.version -eq $state.version -and $package.source_commit -eq $state.source_commit){Step 'No new version to install.';return}
  $raw=[Security.Cryptography.ProtectedData]::Unprotect([IO.File]::ReadAllBytes($secretPath),$null,'LocalMachine')
  try{$old=[Text.Encoding]::UTF8.GetString($raw)|ConvertFrom-Json;$saved=@{};foreach($p in $old.PSObject.Properties){$saved[$p.Name]=$p.Value}}finally{[Array]::Clear($raw,0,$raw.Length)}
  $saved.sql_backup_file=$c.sql_backup_file;$c=$saved
 }elseif($pending){$c.instance_id=$pending.instance_id}else{$c.instance_id=[guid]::NewGuid().ToString('N')}
 if($pending -and ($pending.db_host -ne $c.db_host -or $pending.db_database -ne $c.db_database)){throw 'Retry must use the original database identity.'}
 if(-not $upgrade){[IO.File]::WriteAllText($pendingPath,(@{product='OfficeAutomation.Server';root=$root;data=$data;instance_id=$c.instance_id;db_host=$c.db_host;db_database=$c.db_database;pool_owned=([bool]($pending -and $pending.pool_owned))}|ConvertTo-Json),[Text.UTF8Encoding]::new($false))}
 if(-not $upgrade -and $c.integrated){$local='\A(?:localhost|127\.0\.0\.1|\.|'+[regex]::Escape($env:COMPUTERNAME)+')(?:\\[^;\r\n,]+)?\z';if($c.db_host -notmatch $local){throw 'Use SQL credentials for a remote SQL Server; local IIS identities cannot be provisioned there.'}}
 $url=[Uri]$c.url
 if($url.Scheme -ne 'http' -or $url.AbsolutePath -ne '/' -or $url.Query -or $url.UserInfo -or $url.Host -notmatch '\A[a-zA-Z0-9.-]+\z'){throw 'Use an HTTP server origin. HTTPS is not automatically provisioned.'}
 if(-not $upgrade){
  Step 'Enabling IIS prerequisites'
  if((Get-CimInstance Win32_OperatingSystem).ProductType -ne 1){Install-WindowsFeature Web-Server,Web-CGI,Web-Mgmt-Console|Out-Null}else{$r=Enable-WindowsOptionalFeature -Online -FeatureName IIS-WebServerRole,IIS-WebServer,IIS-CommonHttpFeatures,IIS-StaticContent,IIS-DefaultDocument,IIS-HttpErrors,IIS-ApplicationDevelopment,IIS-CGI,IIS-ManagementConsole -All -NoRestart;if($r.RestartNeeded){throw 'Restart Windows, then run setup again.'}}
  foreach($name in @('vc_redist.x64.exe','odbc17.msi','rewrite.msi')){
   $file=Join-Path $PackageRoot ('Prerequisites/'+$name);$sig=Get-AuthenticodeSignature $file
   if($sig.Status -ne 'Valid' -or $sig.SignerCertificate.Subject -notmatch 'O=Microsoft Corporation'){throw 'Untrusted prerequisite.'}
   if($name.EndsWith('.msi')){$p=Start-Process msiexec.exe -ArgumentList ('/i "'+$file+'" /qn /norestart IACCEPTMSODBCSQLLICENSETERMS=YES') -WindowStyle Hidden -Wait -PassThru}else{$p=Start-Process $file -ArgumentList '/install /quiet /norestart' -WindowStyle Hidden -Wait -PassThru}
   if($p.ExitCode -notin @(0,3010,1638)){throw ('Prerequisite failed: '+$name)}
  }
 }
 Import-Module WebAdministration
 $pool='OfficeAutomationServer';$site='OfficeAutomationServer'
 if(-not $upgrade){
  $existingSite=Get-Item ('IIS:\Sites\'+$site) -ErrorAction SilentlyContinue
  if($existingSite -and (-not $pending -or -not ([IO.Path]::GetFullPath([string]$existingSite.physicalPath).StartsWith(($data+'\Releases\'),[StringComparison]::OrdinalIgnoreCase)))){throw 'Existing IIS site is not owned by this setup.'}
  if((Test-Path ('IIS:\AppPools\'+$pool)) -and (-not $pending -or -not $pending.pool_owned)){throw 'Existing application pool is not owned by this setup.'}
  if(-not $existingSite){foreach($binding in Get-WebBinding){if($binding.bindingInformation -match (':'+$url.Port+':') -and ($binding.bindingInformation.EndsWith(':') -or $binding.bindingInformation.EndsWith(':'+$url.Host))){throw 'An existing IIS binding conflicts with the selected address.'}}}
  if(-not(Test-Path ('IIS:\AppPools\'+$pool))){New-WebAppPool $pool|Out-Null;$journal=Get-Content $pendingPath -Raw|ConvertFrom-Json;$journal|Add-Member -NotePropertyName pool_owned -NotePropertyValue $true -Force;[IO.File]::WriteAllText($pendingPath,($journal|ConvertTo-Json),[Text.UTF8Encoding]::new($false));$pending=$journal}
  Set-ItemProperty ('IIS:\AppPools\'+$pool) managedRuntimeVersion ''
 }
 Protect-ServerDirectory $root @('IIS AppPool\'+$pool)
 Protect-ServerDirectory $data @('IIS AppPool\'+$pool)
 foreach($dir in @('Shared/storage/app/private','Shared/storage/app/public','Shared/storage/framework/cache/data','Shared/storage/framework/sessions','Shared/storage/framework/views','Shared/storage/logs','Shared/upload-tmp','Releases','Backups','Private')){[IO.Directory]::CreateDirectory((Join-Path $data $dir))|Out-Null}
 Protect-ServerDirectory (Join-Path $data 'Private');Protect-ServerDirectory (Join-Path $data 'Backups')
 foreach($dir in @('Shared/storage','Shared/upload-tmp')){$path=Join-Path $data $dir;$acl=Get-Acl $path;$acl.AddAccessRule([Security.AccessControl.FileSystemAccessRule]::new(('IIS AppPool\'+$pool),'Modify','ContainerInherit,ObjectInherit','None','Allow'));Set-Acl $path $acl}
 $runtime=Join-Path $root ('Runtime/php-'+$package.php_version)
 if(-not(Test-Path $runtime)){[IO.Directory]::CreateDirectory((Split-Path $runtime))|Out-Null;Copy-Item (Join-Path $PackageRoot 'Runtime/php') $runtime -Recurse}
 $php=Join-Path $runtime 'php.exe';$storage=Join-Path $data 'Shared/storage';$temp=Join-Path $data 'Shared/upload-tmp'
 $ini=@('extension_dir="'+$runtime+'\ext"','extension=curl','extension=fileinfo','extension=gd','extension=intl','extension=mbstring','extension=openssl','extension=zip','extension=pdo_sqlsrv','extension=sqlsrv','date.timezone=Asia/Tehran','memory_limit=256M','upload_max_filesize=32M','post_max_size=40M','upload_tmp_dir="'+$temp+'"','log_errors=On','display_errors=Off','error_log="'+$storage+'\logs\php.log"') -join "`r`n"
 [IO.File]::WriteAllText((Join-Path $runtime 'php.ini'),$ini,[Text.UTF8Encoding]::new($false))
 $release=Join-Path $data ('Releases/'+$package.source_commit.Substring(0,12)+'-'+$package.version+'-'+[guid]::NewGuid().ToString('N').Substring(0,8))
 Copy-Item (Join-Path $PackageRoot 'Application') $release -Recurse
 if(Test-Path (Join-Path $release 'storage')){throw 'Package storage must be omitted.'}
 New-Item -ItemType Junction -Path (Join-Path $release 'storage') -Target $storage|Out-Null
 New-Item -ItemType Junction -Path (Join-Path $release 'public/storage') -Target (Join-Path $storage 'app/public')|Out-Null
 $envFile=Join-Path $data 'Shared/.env'
 if($pending -and ($pending.db_host -ne $c.db_host -or $pending.db_database -ne $c.db_database)){throw 'Retry must use the original database identity.'}
 if($upgrade -or ($pending -and (Test-Path $envFile))){$envText=[IO.File]::ReadAllText($envFile);Copy-Item $envFile (Join-Path $data ('Backups/environment-'+[guid]::NewGuid().ToString('N')+'.bak'))}else{
  $key=New-Object byte[] 32;$rng=[Security.Cryptography.RandomNumberGenerator]::Create();try{$rng.GetBytes($key)}finally{$rng.Dispose()}
  $values=[ordered]@{APP_NAME='اتوماسیون اداری';APP_ENV='production';APP_DEBUG='false';APP_KEY=('base64:'+ [Convert]::ToBase64String($key));APP_URL=$c.url;APP_LOCALE='fa';DB_CONNECTION='sqlsrv';DB_HOST=$c.db_host;DB_PORT=$c.db_port;DB_DATABASE=$c.db_database;DB_USERNAME=$c.db_user;DB_PASSWORD=$c.db_password;DB_ENCRYPT='yes';DB_TRUST_SERVER_CERTIFICATE=([string][bool]$c.trust_sql_certificate).ToLowerInvariant();SESSION_DRIVER='database';SESSION_SECURE_COOKIE='false';QUEUE_CONNECTION='sync';CACHE_STORE='database';TELEPHONY_ENABLED='true';TELEPHONY_TIMEZONE='Asia/Tehran';FILESYSTEM_DISK='local';LOG_CHANNEL='daily'}
  if($c.integrated){$values.DB_USERNAME='';$values.DB_PASSWORD=''}
  $envText=Set-ServerEnvValues '' $values;if($c.integrated){$envText=$envText.Replace('DB_USERNAME=""','DB_USERNAME=null').Replace('DB_PASSWORD=""','DB_PASSWORD=null')};[IO.File]::WriteAllText($envFile,$envText,[Text.UTF8Encoding]::new($false))
 }
 if($pending -and -not $upgrade){$envText=Set-ServerPendingEnvironment $envText $c;[IO.File]::WriteAllText($envFile,$envText,[Text.UTF8Encoding]::new($false))}
 [IO.File]::WriteAllText((Join-Path $release '.env'),$envText,[Text.UTF8Encoding]::new($false))
 $c.package_root=$PackageRoot;$c.release=$release;$helper=Join-Path $PackageRoot 'ServerDatabase.php'
 if($upgrade){
  $current=(Get-Item ('IIS:\Sites\'+$site)).physicalPath
  if([IO.Path]::GetFullPath($current).TrimEnd('\') -ne [IO.Path]::GetFullPath((Join-Path $state.release 'public')).TrimEnd('\')){throw 'Active site does not match registered release.'}
  $task=Get-ScheduledTask -TaskName 'OfficeAutomation Server Scheduler' -ErrorAction SilentlyContinue
  if($task){if(@($task.Actions).Count -ne 1 -or $task.Actions[0].Arguments -notmatch [regex]::Escape((Join-Path $state.release 'artisan'))){throw 'Scheduler ownership mismatch.'};$taskWasEnabled=$task.Settings.Enabled;if($taskWasEnabled){Disable-ScheduledTask -TaskName $task.TaskName|Out-Null};$watch=[Diagnostics.Stopwatch]::StartNew();while((Get-ScheduledTask -TaskName $task.TaskName).State -eq 'Running'){if($watch.Elapsed.TotalSeconds -gt 120){throw 'Scheduler is still running; retry after it finishes.'};Start-Sleep -Milliseconds 500}}
  Stop-WebAppPool $pool;$poolPaused=$true
  Step 'Backing up shared files';$backup=Join-Path $data ('Backups/Files-'+[guid]::NewGuid().ToString('N'));Save-ServerSharedBackup (Join-Path $data 'Shared') $backup|Out-Null
  if(-not $c.sql_backup_file){throw 'SQL Server backup path is required for upgrade.'}
  Step 'Backing up database and verifying restore media';Invoke-ServerDatabase $php $helper $c 'backup'|Out-Null
 }else{Step 'Creating dedicated database';Invoke-ServerDatabase $php $helper $c 'prepare'|Out-Null}
 Step 'Applying exact package migrations';Invoke-ServerDatabase $php $helper $c 'migrate'|Out-Null
 if(-not $upgrade){Step 'Creating initial administrator';Invoke-ServerDatabase $php $helper $c 'bootstrap'|Out-Null}
 Step 'Checking runtime';Invoke-ServerDatabase $php $helper $c 'health'|Out-Null
 $manager=New-Object Microsoft.Web.Administration.ServerManager
 try{$cgi=Join-Path $runtime 'php-cgi.exe';$fast=$manager.GetApplicationHostConfiguration().GetSection('system.webServer/fastCgi').GetCollection();if(-not @($fast|Where-Object {$_['fullPath'] -eq $cgi}).Count){$item=$fast.CreateElement('application');$item['fullPath']=$cgi;$vars=$item.GetCollection('environmentVariables');$v=$vars.CreateElement('environmentVariable');$v['name']='PHPRC';$v['value']=$runtime;$vars.Add($v);$fast.Add($item)};$manager.CommitChanges()}finally{$manager.Dispose()}
 $public=Join-Path $release 'public'
 $xml='<configuration><system.webServer><defaultDocument><files><clear/><add value="index.php"/></files></defaultDocument><handlers><remove name="OfficeAutomationPHP"/><add name="OfficeAutomationPHP" path="*.php" verb="*" modules="FastCgiModule" scriptProcessor="PHP_CGI" resourceType="Either" requireAccess="Script"/></handlers><rewrite><rules><rule name="Laravel" stopProcessing="true"><match url=".*"/><conditions><add input="{REQUEST_FILENAME}" matchType="IsFile" negate="true"/><add input="{REQUEST_FILENAME}" matchType="IsDirectory" negate="true"/></conditions><action type="Rewrite" url="index.php"/></rule></rules></rewrite></system.webServer></configuration>'
 [IO.File]::WriteAllText((Join-Path $public 'web.config'),$xml.Replace('PHP_CGI',[Security.SecurityElement]::Escape($cgi)),[Text.UTF8Encoding]::new($false))
 $prior=$null
 if(Test-Path ('IIS:\Sites\'+$site)){$prior=(Get-Item ('IIS:\Sites\'+$site)).physicalPath;Set-ItemProperty ('IIS:\Sites\'+$site) physicalPath $public}else{New-Website -Name $site -PhysicalPath $public -ApplicationPool $pool -Port $url.Port -HostHeader $url.Host|Out-Null}
 Set-WebConfigurationProperty -PSPath 'IIS:\' -Location $site -Filter 'system.webServer/security/authentication/anonymousAuthentication' -Name userName -Value ''
 Set-ItemProperty ('IIS:\AppPools\'+$pool) startMode AlwaysRunning;Set-ItemProperty ('IIS:\AppPools\'+$pool) processModel.idleTimeout ([TimeSpan]::Zero);Restart-WebAppPool $pool
 try{$r=Invoke-WebRequest -Uri ('http://127.0.0.1:'+$url.Port+'/login') -Headers @{Host=$url.Host} -UseBasicParsing -TimeoutSec 30;if($r.StatusCode -ne 200){throw 'IIS login probe failed'}}catch{if($prior){Set-ItemProperty ('IIS:\Sites\'+$site) physicalPath $prior;Restart-WebAppPool $pool};throw 'IIS acceptance failed. Prior site path restored where available; database was not rolled back.'}
 $action=New-ScheduledTaskAction -Execute $php -Argument ('"'+(Join-Path $release 'artisan')+'" schedule:run --no-interaction') -WorkingDirectory $release
 $trigger=New-ScheduledTaskTrigger -Once -At (Get-Date).AddMinutes(1) -RepetitionInterval (New-TimeSpan -Minutes 1)
 Register-ScheduledTask -TaskName 'OfficeAutomation Server Scheduler' -Action $action -Trigger $trigger -User SYSTEM -RunLevel Highest -Force|Out-Null
 if(-not(Get-NetFirewallRule -Name 'OfficeAutomation.Server.HTTP' -ErrorAction SilentlyContinue)){New-NetFirewallRule -Name 'OfficeAutomation.Server.HTTP' -DisplayName 'Office Automation Server (LAN)' -Direction Inbound -Action Allow -Protocol TCP -LocalPort $url.Port -RemoteAddress LocalSubnet|Out-Null}
 $c.Remove('admin_password');$c.Remove('admin_email');$c.Remove('package_root');$c.Remove('release')
 $secret=[Text.Encoding]::UTF8.GetBytes(($c|ConvertTo-Json -Compress));try{[IO.File]::WriteAllBytes($secretPath,[Security.Cryptography.ProtectedData]::Protect($secret,$null,'LocalMachine'))}finally{[Array]::Clear($secret,0,$secret.Length)}
 $state=[ordered]@{product='OfficeAutomation.Server';instance_id=$c.instance_id;root=$root;data=$data;url=$c.url;version=$package.version;source_commit=$package.source_commit;release=$release}
 [IO.File]::WriteAllText($statePath,($state|ConvertTo-Json),[Text.UTF8Encoding]::new($false))
  $managerDir=Join-Path $root 'Manager';[IO.Directory]::CreateDirectory($managerDir)|Out-Null
 $managerExe=Join-Path $managerDir 'OfficeAutomation-Server.exe'
 if($settings.setup_exe -and [IO.Path]::GetFullPath($settings.setup_exe) -ne $managerExe){if([Diagnostics.FileVersionInfo]::GetVersionInfo($settings.setup_exe).ProductName -ne 'Office Automation Server'){throw 'Invalid management executable.'};[IO.File]::Copy($settings.setup_exe,$managerExe,$true)}
 $key='HKLM:\SOFTWARE\Microsoft\Windows\CurrentVersion\Uninstall\OfficeAutomation.Server';New-Item $key -Force|Out-Null
 foreach($item in @{DisplayName='اتوماسیون اداری — سرور';DisplayVersion=$package.version;Publisher='Office Automation';InstallLocation=$root;DisplayIcon=$managerExe;DataLocation=$data}.GetEnumerator()){Set-ItemProperty $key $item.Key $item.Value}
 New-ItemProperty $key NoRemove -PropertyType DWord -Value 1 -Force|Out-Null
 $menu=Join-Path $env:ProgramData 'Microsoft/Windows/Start Menu/Programs/Office Automation';[IO.Directory]::CreateDirectory($menu)|Out-Null
 $shell=New-Object -ComObject WScript.Shell;$shortcut=$shell.CreateShortcut((Join-Path $menu 'مدیریت سرور اتوماسیون اداری.lnk'));$shortcut.TargetPath=$managerExe;$shortcut.Save()
 if(Test-Path $pendingPath){[IO.File]::Delete($pendingPath)}
 $committed=$true
 Step 'SUCCESS: installation completed; existing data retained.'
}catch{if($log){[IO.File]::AppendAllText($log,'ERROR: '+$_.Exception.Message+"`r`n")};throw}finally{if($poolPaused -and -not $committed){try{Start-WebAppPool 'OfficeAutomationServer'}catch{}};if($taskWasEnabled -and -not $committed){try{Enable-ScheduledTask -TaskName 'OfficeAutomation Server Scheduler'|Out-Null}catch{}};if($owned){$mutex.ReleaseMutex()};$mutex.Dispose()}
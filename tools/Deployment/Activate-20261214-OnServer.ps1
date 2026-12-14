#requires -Version 5.1
param([switch]$Elevated,[string]$ExpectedScriptHash)
$ErrorActionPreference='Stop'
$expectedArtifact='5978a5e403da26037080f7b98e64c821c3c657c8'
$expectedMaster='f048382d4d9279d8551ae91738e7cdd719c35ef7'
$reviewed=@(
 '5978a5e403da26037080f7b98e64c821c3c657c8|2026_12_11_090000_create_sales_workspace|b6aeaec70bfd711b7ddec2363cbbd83f8ff18d362d039895c49c34687d9e73ab',
 '5978a5e403da26037080f7b98e64c821c3c657c8|2026_12_11_090000_create_sales_workspace|d3d220d1bd933d710eadff828049c1775a458244cb39c9bb6305b3ce1461cb90',
 '5978a5e403da26037080f7b98e64c821c3c657c8|2026_12_11_100000_create_sales_tax_profiles|d4a06b8b6a5c2c6f9306cbcbd0f56e65e4df8ce282a3d6126f663148cb55ed19',
 '5978a5e403da26037080f7b98e64c821c3c657c8|2026_12_11_100000_create_sales_tax_profiles|d9652725a2910f6f16ac95ede976e8dc76a0a47f914d8d29fcd70c42a8cc295d',
 '5978a5e403da26037080f7b98e64c821c3c657c8|2026_12_11_110000_create_sales_tax_outbox|8e9f84aa0143438602e50b94075433893c9a90d1fa1744663b6ae6cfe626f570',
 '5978a5e403da26037080f7b98e64c821c3c657c8|2026_12_11_110000_create_sales_tax_outbox|0e87363cf7345e42c33fc993e92627d9167f6b2ab5dc65e29aa6577c7ec3d4d8',
 '5978a5e403da26037080f7b98e64c821c3c657c8|2026_12_12_090000_add_referenced_sales_invoices|372ea8b727beb6a76fbc928f532cb1abec6c6522dcf16cc3d5ba115e155f8ec5',
 '5978a5e403da26037080f7b98e64c821c3c657c8|2026_12_12_090000_add_referenced_sales_invoices|50f3f2d27d7931e294ff26d0a70909b0278c1a8890ed613165a3321cd45d755b',
 '5978a5e403da26037080f7b98e64c821c3c657c8|2026_12_13_090000_create_planning_meetings|00432b93fde68abb41fb294c980c4697c20bc3e78983b1b48d1c84767a8e7c86',
 '5978a5e403da26037080f7b98e64c821c3c657c8|2026_12_13_090000_create_planning_meetings|ea771b912957b3532919e0f648fd40eda4c7150b882632163b66a10fb9e6994f',
 '5978a5e403da26037080f7b98e64c821c3c657c8|2026_12_13_100000_create_task_planning|1fe1303e70283004453af15eda469534fa540cbb52e1cfe721fc14278f8fc271',
 '5978a5e403da26037080f7b98e64c821c3c657c8|2026_12_13_100000_create_task_planning|84a6af275e52551d6af92b181d3df9c258513174d22c4178a1396f636782e928',
 '5978a5e403da26037080f7b98e64c821c3c657c8|2026_12_13_120000_create_operations_requests|704775f0f4894477a103809e87e3f91b02a77187529b4364ae8952cdbd02f064',
 '5978a5e403da26037080f7b98e64c821c3c657c8|2026_12_13_120000_create_operations_requests|01bfe35add190db43b1c11a7e0cb3e69d9d5ee88703152a2dd3ced52653793a3',
 '5978a5e403da26037080f7b98e64c821c3c657c8|2026_12_13_130000_create_hr_records|d5f7088a6a3f2ba390ba3e19fc52132071bfa30ba89597a09645de8d6b8204d0',
 '5978a5e403da26037080f7b98e64c821c3c657c8|2026_12_13_130000_create_hr_records|a2ad92980efaa9c4b295253bd4209170289ad462a84ee0949f298ece21c95435',
 '5978a5e403da26037080f7b98e64c821c3c657c8|2026_12_13_140000_create_inventory_ledger|fb518957be267282876d3c740f908a90896989fe9ddc9c5a4cbc34835954a244',
 '5978a5e403da26037080f7b98e64c821c3c657c8|2026_12_13_140000_create_inventory_ledger|1f69c4581367a338d6e07d256ea5d8befd31598ecbbe202a8180f7e4b377b042',
 '5978a5e403da26037080f7b98e64c821c3c657c8|2026_12_13_150000_create_procurement_cases|3606410b47ab4cc2e46e88d468250ae29c50ddbbaeb395866ace1cb4fc26afc5',
 '5978a5e403da26037080f7b98e64c821c3c657c8|2026_12_13_150000_create_procurement_cases|aca7b75b1c7600b9db133135a3d6ac93eb3a9cc91ff1bfa68481a268bc73b5a5',
 '5978a5e403da26037080f7b98e64c821c3c657c8|2026_12_13_160000_create_organization_assets|32fea7f70cccff3e88746601b1595ab7a1123d849f5faf4557b6fca61e8b42c8',
 '5978a5e403da26037080f7b98e64c821c3c657c8|2026_12_13_160000_create_organization_assets|16f9263e66034e9f791778531d2ea70bd1708e98d32a9ea2787487a16cc2594b',
 '5978a5e403da26037080f7b98e64c821c3c657c8|2026_12_13_170000_create_internal_chat|3b701f99f42294efc411e984824c16dc763a938f540735f4aa99cc63a4e30d6d',
 '5978a5e403da26037080f7b98e64c821c3c657c8|2026_12_13_170000_create_internal_chat|f2dee8f3ff4acc03892b71fcf81da135ee7b66520164df17d7983430eaea3efa',
 '5978a5e403da26037080f7b98e64c821c3c657c8|2026_12_13_180000_create_operations_task_links|ee8dad7c23a856817b6cc5784a349de8a670d93bcafbf83f1557d0790dce3a76',
 '5978a5e403da26037080f7b98e64c821c3c657c8|2026_12_13_180000_create_operations_task_links|1226c4b43d74ca28acb9ed3bad18b96890bafcb4675b1ebb820edbca277fb5f4',
 '5978a5e403da26037080f7b98e64c821c3c657c8|2026_12_13_190000_create_intelligence_automation|56cf6b1206f942ecdea5a6f31e44e2124245d92efea5d8be8a209b21b6732a6a',
 '5978a5e403da26037080f7b98e64c821c3c657c8|2026_12_13_190000_create_intelligence_automation|7909a6a254d995fe88abd81efc357deb92c3843971282eb8904670d24bec21a9',
 '5978a5e403da26037080f7b98e64c821c3c657c8|2026_12_13_200000_create_integration_drivers|c1429d1d52cda4a4d3bfc3d64ea206e0dbe060cbe13867f0522be4bf03f64057',
 '5978a5e403da26037080f7b98e64c821c3c657c8|2026_12_13_200000_create_integration_drivers|55c4612d1b6ba8d3690154f6a29fae5090db5443632ec6595180b7187ae83d18',
 '5978a5e403da26037080f7b98e64c821c3c657c8|2026_12_13_210000_add_production_query_indexes|6233c6e51c5cf38716c39b3ee17b9db758a782c57563e2b0c9f1a883534116e4',
 '5978a5e403da26037080f7b98e64c821c3c657c8|2026_12_13_210000_add_production_query_indexes|855654b8d8087aa119376843ec5b1b2423b04e3d41f9b1dedcc7c20e740e977d',
 '5978a5e403da26037080f7b98e64c821c3c657c8|2026_12_09_090000_add_destination_extension_to_fax_jobs|0fca49c239188f6de3476fa6a394d34eade0011312818cbef45406da5ef207bc',
 '5978a5e403da26037080f7b98e64c821c3c657c8|2026_12_09_090000_add_destination_extension_to_fax_jobs|503fb0af2e54e7f0b2a15830599a38bd1a9d690296e0f9ba50adc1a441ed2e15',
 '5978a5e403da26037080f7b98e64c821c3c657c8|2026_12_09_120000_create_unit_email_tables|01fccf94e312038eeaafc1505107f9e11d5e24e802dd6c5a2b8e35e403a5a570',
 '5978a5e403da26037080f7b98e64c821c3c657c8|2026_12_09_120000_create_unit_email_tables|9b86e4ecfb2a9e2c5b29b391e22f5c6046f7be3bd3f2cfd1cf4d60f21b6629b6'
)
function Assert-ReleaseIdentity {
 $actual=(& $script:git --git-dir $script:repo rev-parse 'refs/heads/release-a65fa1c-build2').Trim()
 if($LASTEXITCODE -ne 0 -or $actual -ne $expectedArtifact){throw 'Server artifact changed; this activation is pinned to one reviewed release.'}
 $title=(& $script:git --git-dir $script:repo log -1 --format=%s $expectedArtifact).Trim()
 if($LASTEXITCODE -ne 0 -or $title -ne ('Deploy master '+$expectedMaster.Substring(0,12))){throw 'Artifact source master mismatch.'}
}
function Get-ReviewedApprovals([string]$ReleaseRoot,[string]$Artifact,[string[]]$Whitelist){
 return @(foreach($name in @($Whitelist|ForEach-Object {$_.Split('|')[1]}|Select-Object -Unique)){
  $file=Join-Path $ReleaseRoot ('database/migrations/'+$name+'.php')
  if(-not(Test-Path -LiteralPath $file -PathType Leaf) -or ([IO.File]::GetAttributes($file) -band [IO.FileAttributes]::ReparsePoint) -ne 0){throw 'Reviewed prepared migration missing or redirected.'}
  $row=$Artifact+'|'+$name+'|'+(Get-FileHash -LiteralPath $file).Hash.ToLowerInvariant()
  if($row -notin $Whitelist){throw 'Prepared migration differs from reviewed bytes; no approvals written.'}
  $row
 })
}
function Save-ReviewedApprovals([string]$Path,[string[]]$Rows){
 $previous=if(Test-Path -LiteralPath $Path){if(([IO.File]::GetAttributes($Path) -band [IO.FileAttributes]::ReparsePoint) -ne 0){throw 'Redirected approval ledger refused.'};[IO.File]::ReadAllText($Path)}else{''}
 $keys=@($Rows|ForEach-Object {($_.Split('|')[0..1] -join '|')})
 $kept=@($previous -split '\r?\n'|Where-Object {$parts=$_.Trim().Split('|');$parts.Count -ne 3 -or (($parts[0..1] -join '|') -notin $keys)})
 $updated=($kept -join [Environment]::NewLine).TrimEnd([char]13,[char]10)+[Environment]::NewLine+($Rows -join [Environment]::NewLine)+[Environment]::NewLine
 if($previous -ne $updated){
  $temp=$Path+'.'+[guid]::NewGuid().ToString('N')+'.new'
  try{$bytes=[Text.UTF8Encoding]::new($false).GetBytes($updated);$stream=[IO.FileStream]::new($temp,[IO.FileMode]::CreateNew,[IO.FileAccess]::Write,[IO.FileShare]::None);try{$stream.Write($bytes,0,$bytes.Length);$stream.Flush($true)}finally{$stream.Dispose()};if(Test-Path -LiteralPath $Path){[IO.File]::Replace($temp,$Path,($Path+'.before-'+[guid]::NewGuid().ToString('N')+'.bak'))}else{[IO.File]::Move($temp,$Path)}}finally{if(Test-Path -LiteralPath $temp){[IO.File]::Delete($temp)}}
 }
 $read=@{};foreach($line in Get-Content -LiteralPath $Path){$parts=$line.Trim().Split('|');if($parts.Count -eq 3){$read[$parts[0]+'|'+$parts[1]]=$parts[2]}}
 foreach($row in $Rows){$parts=$row.Split('|');if($read[$parts[0]+'|'+$parts[1]] -ne $parts[2]){throw 'Persisted approval reader mismatch.'}}
}
function Backup-PrivateFiles([string]$OfficeRoot,[string]$ReleaseId){
 $shared=Join-Path $OfficeRoot 'Shared';if(-not(Test-Path -LiteralPath $shared)){throw 'Shared application data not found.'}
 $backup=Join-Path $OfficeRoot ('Backups/Files/'+(Get-Date -Format 'yyyyMMdd-HHmmss')+'-'+$ReleaseId.Substring(0,12)+'-'+[guid]::NewGuid().ToString('N').Substring(0,6))
 New-Item -ItemType Directory -Path $backup -Force|Out-Null
 $acl=[Security.AccessControl.DirectorySecurity]::new();$acl.SetAccessRuleProtection($true,$false)
 foreach($id in @('S-1-5-18','S-1-5-32-544')){$acl.AddAccessRule([Security.AccessControl.FileSystemAccessRule]::new([Security.Principal.SecurityIdentifier]::new($id),'FullControl','ContainerInherit,ObjectInherit','None','Allow'))};Set-Acl -LiteralPath $backup -AclObject $acl
 $target=Join-Path $backup 'Shared';$robo=Join-Path $env:WINDIR 'System32/robocopy.exe'
 $excluded=@((Join-Path $shared 'storage/framework/cache'),(Join-Path $shared 'storage/framework/sessions'),(Join-Path $shared 'storage/framework/views'),(Join-Path $shared 'storage/logs'),(Join-Path $shared 'upload-tmp'))
 & $robo $shared $target /E /XJ /R:1 /W:1 /COPY:DAT /DCOPY:DAT /NFL /NDL /NJH /NJS /XD @excluded
 if($LASTEXITCODE -ge 8){throw 'Private-file backup failed; activation stopped.'}
 & $robo $shared $target /E /L /XJ /R:0 /W:0 /COPY:DAT /DCOPY:DAT /NFL /NDL /NJH /NJS /XD @excluded
 if($LASTEXITCODE -ne 0){throw 'Shared files changed during backup; retry after file uploads finish.'}
 # Preserve the actual currently active environment too; never print its contents.
 Import-Module WebAdministration
 $index=0
 foreach($site in Get-Website){$public=[Environment]::ExpandEnvironmentVariables([string]$site.physicalPath);if($public.StartsWith(($OfficeRoot+'\Releases\'),[StringComparison]::OrdinalIgnoreCase)){$envPath=Join-Path ([IO.Path]::GetDirectoryName($public.TrimEnd('\'))) '.env';if(Test-Path -LiteralPath $envPath){$copy=Join-Path $backup ('active-environment-'+$index+'.backup');[IO.File]::Copy($envPath,$copy,$false);if((Get-FileHash $envPath).Hash -ne (Get-FileHash $copy).Hash){throw 'Active environment backup verification failed.'};$index++}}}
 Write-Host ('Private file backup verified: '+$backup)
 return $backup
}
function Invoke-PrivatePhpProbe {
 param([string]$Php,[string]$Code,[string[]]$Arguments=@(),[string]$PrivateRoot,[string]$WorkingDirectory)
 $root=[IO.Path]::GetFullPath($PrivateRoot)
 if($root.StartsWith('\\')){throw 'PHP probe requires private local storage.'}
 for($part=$root;$part;$part=[IO.Path]::GetDirectoryName($part)){if((Test-Path -LiteralPath $part) -and (([IO.File]::GetAttributes($part) -band [IO.FileAttributes]::ReparsePoint) -ne 0)){throw 'Redirected PHP probe storage refused.'}}
 [void][IO.Directory]::CreateDirectory($root)
 $sid=[Security.Principal.WindowsIdentity]::GetCurrent().User
 $directory=[IO.DirectoryInfo]::new($root);$acl=$directory.GetAccessControl([Security.AccessControl.AccessControlSections]::Access);$acl.SetAccessRuleProtection($true,$false)
 foreach($rule in @($acl.GetAccessRules($true,$false,[Security.Principal.SecurityIdentifier]))){$null=$acl.RemoveAccessRuleSpecific($rule)}
 foreach($id in @($sid.Value,'S-1-5-18','S-1-5-32-544')|Select-Object -Unique){$acl.AddAccessRule([Security.AccessControl.FileSystemAccessRule]::new([Security.Principal.SecurityIdentifier]::new($id),'FullControl','ContainerInherit,ObjectInherit','None','Allow'))}
 $directory.SetAccessControl($acl)
 $folder=Join-Path $root ('probe-'+[guid]::NewGuid().ToString('N'));[void][IO.Directory]::CreateDirectory($folder)
 $file=Join-Path $folder 'probe.php';$process=$null
 try{
  # PHP source goes in a protected file, never in the legacy native -r command line.
  $program="<?php`ntry {`n"+$Code+"`n} catch (\Throwable `$error) { fwrite(STDERR, get_class(`$error)); exit(1); }`n"
  [IO.File]::WriteAllText($file,$program,[Text.UTF8Encoding]::new($false))
  $quoted=@(@('-f',$file,'--')+@($Arguments)|ForEach-Object {
   if($_ -match '["\r\n\x00]' -or $_.EndsWith('\')){throw 'Invalid PHP probe argument.'}
   '"'+$_+'"'
  })
  $start=[Diagnostics.ProcessStartInfo]::new($Php,($quoted -join ' '));$start.UseShellExecute=$false;$start.CreateNoWindow=$true;$start.WindowStyle='Hidden';$start.RedirectStandardOutput=$true;$start.RedirectStandardError=$true
  $start.StandardOutputEncoding=[Text.UTF8Encoding]::new($false);$start.StandardErrorEncoding=[Text.UTF8Encoding]::new($false)
  $start.WorkingDirectory=[IO.Path]::GetFullPath($WorkingDirectory)
  $process=[Diagnostics.Process]::Start($start);$stdout=$process.StandardOutput.ReadToEndAsync();$stderr=$process.StandardError.ReadToEndAsync()
  if(-not $process.WaitForExit(30000)){$process.Kill();$process.WaitForExit();throw 'PHP configuration probe timed out; only its own read-only child was stopped.'}
  $output=$stdout.Result.Trim();$errorType=$stderr.Result.Trim()
  if($process.ExitCode -ne 0){$suffix=if($errorType -match '\A[A-Za-z_][A-Za-z0-9_\\]{0,180}\z'){': '+$errorType}else{''};throw ('PHP configuration probe failed (exit '+$process.ExitCode+')'+$suffix+'. No environment contents were printed.')}
  if($output.Length -gt 4096){throw 'Unexpected PHP probe output; content withheld.'}
  return $output
 }finally{
  if($process){$process.Dispose()}
  try{if(Test-Path -LiteralPath $file){[IO.File]::Delete($file)};if(Test-Path -LiteralPath $folder){[IO.Directory]::Delete($folder,$false)}}catch{Write-Warning 'Private PHP probe cleanup is pending; no application data was deleted.'}
 }
}
function Add-RequiredPhpModules([string]$IniText,[string[]]$DllPaths){
 $directives=@('; Office Automation: verified required PHP modules')
 foreach($dll in $DllPaths){if($dll -match '["\r\n\x00]'){throw 'Invalid extension path.'};$directives+='extension="'+$dll+'"'}
 return ($directives -join "`r`n")+"`r`n"+$IniText
}
function Enable-RequiredPhpModules([string]$Php,[string]$OfficeRoot){
 $loaded=@(& $Php -m);if($LASTEXITCODE -ne 0){throw 'PHP module inspection failed.'}
 $missing=@('curl','gd','intl'|Where-Object {$_ -notin $loaded})
 if(-not $missing.Count){return}
 $iniLines=@(& $Php --ini);if($LASTEXITCODE -ne 0){throw 'PHP ini inspection failed.'}
 $match=[regex]::Match(($iniLines -join "`n"),'(?m)^Loaded Configuration File:\s*([^\r\n]+)')
 if(-not $match.Success){throw 'Loaded PHP ini file was not identified.'}
 $ini=$match.Groups[1].Value.Trim();if(-not(Test-Path -LiteralPath $ini -PathType Leaf)){throw 'Loaded PHP ini file is missing.'}
 if(([IO.File]::GetAttributes($ini) -band [IO.FileAttributes]::ReparsePoint) -ne 0){throw 'Redirected PHP ini file refused.'}
 $private=Join-Path $OfficeRoot 'Backups/ActivationRuntime'
 $extensionDir=Invoke-PrivatePhpProbe -Php $Php -Code 'echo ini_get("extension_dir");' -PrivateRoot $private -WorkingDirectory ([IO.Path]::GetDirectoryName($ini))
 if(-not [IO.Path]::IsPathRooted($extensionDir)){throw 'Relative extension_dir requires review; no configuration changed.'}
 $dlls=@(foreach($name in $missing){$dll=Join-Path $extensionDir ('php_'+$name+'.dll');if(-not(Test-Path -LiteralPath $dll -PathType Leaf)){throw ('Required bundled DLL missing: '+$dll)};$dll})
 $original=[IO.File]::ReadAllBytes($ini);$originalHash=(Get-FileHash -LiteralPath $ini).Hash
 $text=[IO.File]::ReadAllText($ini);$candidate=Add-RequiredPhpModules $text $dlls
 $temp=$ini+'.office-'+[guid]::NewGuid().ToString('N')+'.new'
 $backup=Join-Path $private ('php.ini.before-extensions-'+[guid]::NewGuid().ToString('N')+'.bak')
 $changed=$false
 try{
  [IO.File]::WriteAllText($temp,$candidate,[Text.UTF8Encoding]::new($false))
  $modules=@(& $Php -c $temp -m);if($LASTEXITCODE -ne 0 -or @($missing|Where-Object {$_ -notin $modules}).Count){throw 'Candidate PHP configuration failed; original ini unchanged.'}
  [IO.File]::WriteAllBytes($backup,$original)
  if((Get-FileHash $backup).Hash -ne $originalHash -or (Get-FileHash $ini).Hash -ne $originalHash){throw 'PHP ini changed during preparation; no replacement performed.'}
  [IO.File]::Replace($temp,$ini,[Management.Automation.Language.NullString]::Value);$changed=$true
  $verified=@(& $Php -m);if($LASTEXITCODE -ne 0 -or @($missing|Where-Object {$_ -notin $verified}).Count){throw 'New PHP modules did not load.'}
 }catch{
  if($changed){[IO.File]::Copy($backup,$ini,$true)}
  throw
 }finally{if(Test-Path -LiteralPath $temp){[IO.File]::Delete($temp)}}
 Write-Host ('PHP modules enabled: '+($missing -join ', '));Write-Host ('Original ini backup: '+$backup)
}
function Restart-OfficeApplicationPools([string]$OfficeRoot){
 Import-Module WebAdministration
 Add-Type -Path (Join-Path $env:WINDIR 'System32/inetsrv/Microsoft.Web.Administration.dll')
 $manager=New-Object Microsoft.Web.Administration.ServerManager
 try{
  $pools=@(@(foreach($site in $manager.Sites){
   $application=$site.Applications['/'];if(-not $application){continue}
   $directory=$application.VirtualDirectories['/'];if(-not $directory){continue}
   $physical=[Environment]::ExpandEnvironmentVariables([string]$directory.PhysicalPath)
   if($physical.StartsWith(($OfficeRoot+'\Releases\'),[StringComparison]::OrdinalIgnoreCase)){$application.ApplicationPoolName}
  })|Select-Object -Unique)
 }finally{$manager.Dispose()}
 if(-not $pools.Count){throw 'Office Automation application pool was not identified; no unrelated pools recycled.'}
 foreach($pool in $pools){Restart-WebAppPool -Name $pool;Write-Host ('Recycled application pool: '+$pool)}
}
function Assert-CanonicalEnvironment([string]$OfficeRoot,[string]$Php){
 $sharedEnv=Join-Path $OfficeRoot 'Shared/.env'
 if(-not(Test-Path -LiteralPath $sharedEnv)){throw 'Canonical Shared/.env is missing; existing configuration was not guessed or replaced.'}
 foreach($site in Get-Website){
  $public=[Environment]::ExpandEnvironmentVariables([string]$site.physicalPath)
  if(-not $public.StartsWith(($OfficeRoot+'\Releases\'),[StringComparison]::OrdinalIgnoreCase)){continue}
  $active=[IO.Path]::GetDirectoryName($public.TrimEnd('\'));$activeEnv=Join-Path $active '.env'
  if(-not(Test-Path -LiteralPath $activeEnv)){throw 'Active environment is missing; no configuration was replaced.'}
  $comparison=Invoke-PrivatePhpProbe -Php $Php -Code 'require $argv[1]."/vendor/autoload.php"; $a=Dotenv\Dotenv::parse(file_get_contents($argv[2])); $b=Dotenv\Dotenv::parse(file_get_contents($argv[3])); ksort($a); ksort($b); $cache=$argv[1]."/bootstrap/cache/config.php"; if(is_file($cache)){ $c=require $cache; if(($c["app"]["key"]??null)!==($a["APP_KEY"]??null)){echo "key_mismatch"; exit(0);}} echo $a===$b?"same":"different";' -Arguments @($active,$activeEnv,$sharedEnv) -PrivateRoot (Join-Path $OfficeRoot 'Backups/ActivationRuntime') -WorkingDirectory $active
  if($comparison -eq 'different'){throw 'Active/shared environment differs. Both files were backed up; no environment files were overwritten.'}
  if($comparison -eq 'key_mismatch'){throw 'Active environment and cached APP_KEY differ. Both files were backed up; no keys were changed.'}
  if($comparison -ne 'same'){throw 'PHP environment comparison returned an invalid response; no difference has been established.'}
 }
}
function Set-ReleaseRuntime([string]$Application,[string]$Php,[string]$QueueDriver){
 $shell=Join-Path $env:WINDIR 'System32/WindowsPowerShell/v1.0/powershell.exe'
 $logRoot='E:\Deploy\OfficeAutomation\Shared\storage\logs'
 foreach($kind in @('scheduler','worker')){
  if($kind -eq 'worker' -and $QueueDriver -eq 'sync'){Write-Host 'Synchronous queue: no worker required.';continue}
  $runner=if($kind -eq 'scheduler'){Join-Path $Application 'tools/Scheduler/Invoke-OfficeAutomationScheduler.ps1'}else{Join-Path $Application 'tools/Workers/Invoke-OfficeAutomationWorker.ps1'}
  $name=if($kind -eq 'scheduler'){'OfficeAutomation Application Scheduler'}else{'OfficeAutomation Queue Worker'}
  $pattern=if($kind -eq 'scheduler'){'schedule:run|Invoke-OfficeAutomationScheduler'}else{'queue:work|Invoke-OfficeAutomationWorker'}
  $found=@(Get-ScheduledTask|Where-Object {($_.Actions|ForEach-Object {$_.Execute+' '+$_.Arguments}) -match $pattern -and (($_.Actions|ForEach-Object {$_.Arguments}) -match [regex]::Escape('E:\Deploy\OfficeAutomation\'))})
  if($found.Count -gt 1){Write-Warning ('Multiple '+$kind+' tasks require review; none changed.');continue}
  $existing=if($found.Count -eq 1){$found[0]}else{Get-ScheduledTask -TaskName $name -ErrorAction SilentlyContinue}
  $arguments='-NoProfile -NonInteractive -ExecutionPolicy Bypass -WindowStyle Hidden -File "'+$runner+'" -ApplicationPath "'+$Application+'" -PhpPath "'+$Php+'" -LogPath "'+(Join-Path $logRoot ($kind+'.log'))+'"'
  $action=New-ScheduledTaskAction -Execute $shell -Argument $arguments
  if($existing){
   if(@($existing.Actions).Count -ne 1){Write-Warning ('Existing '+$kind+' task has multiple actions; none changed.');continue}
   if($existing.State -eq 'Disabled'){Write-Warning ('Existing '+$kind+' task is disabled; its policy was preserved.');continue}
   if(-not(($existing.Actions|ForEach-Object {$_.Arguments}) -match [regex]::Escape('E:\Deploy\OfficeAutomation\'))){Write-Warning ('Task name is owned by another path; '+$kind+' task was not changed.');continue}
   $name=$existing.TaskName
   if($existing.State -eq 'Running' -and $kind -eq 'worker' -and $existing.Actions.Arguments -ne $arguments){Write-Warning 'Existing worker is running another release. Retire it gracefully before updating its supervisor; no process was killed.';continue}
   # Preserve the existing account/credentials, triggers and settings.
   Set-ScheduledTask -TaskName $name -TaskPath $existing.TaskPath -Action $action|Out-Null
   if($existing.State -ne 'Running'){Start-ScheduledTask -TaskName $name -TaskPath $existing.TaskPath}
  }else{
   $principal=New-ScheduledTaskPrincipal -UserId 'SYSTEM' -LogonType ServiceAccount -RunLevel Highest
   $trigger=if($kind -eq 'scheduler'){New-ScheduledTaskTrigger -Once -At (Get-Date).AddSeconds(20) -RepetitionInterval (New-TimeSpan -Minutes 1)}else{New-ScheduledTaskTrigger -AtStartup}
   $settings=New-ScheduledTaskSettingsSet -MultipleInstances IgnoreNew -StartWhenAvailable -ExecutionTimeLimit ([TimeSpan]::Zero) -RestartCount 3 -RestartInterval (New-TimeSpan -Minutes 1)
   Register-ScheduledTask -TaskName $name -Action $action -Trigger $trigger -Principal $principal -Settings $settings|Out-Null
   Start-ScheduledTask -TaskName $name
  }
  Write-Host ('Runtime task checked: '+$name)
 }
}
$office='E:\Deploy\OfficeAutomation';$base=Join-Path $office 'Scripts/Deploy-OfficeAutomation-Server.ps1';$php='C:\PHP84\php.exe'
if(-not(Test-Path -LiteralPath $base) -or -not(Test-Path -LiteralPath $php)){throw 'Run this activation on the actual IIS server.'}
$identity=[Security.Principal.WindowsIdentity]::GetCurrent()
if(-not([Security.Principal.WindowsPrincipal]::new($identity)).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)){
 if($Elevated){throw 'Administrator permission was not granted.'}
 $hash=(Get-FileHash -LiteralPath $PSCommandPath).Hash
 $child=Start-Process -FilePath (Join-Path $env:WINDIR 'System32/WindowsPowerShell/v1.0/powershell.exe') -ArgumentList ('-NoProfile -ExecutionPolicy Bypass -File "'+$PSCommandPath+'" -Elevated -ExpectedScriptHash '+$hash) -Verb RunAs -WindowStyle Hidden -Wait -PassThru
 exit $child.ExitCode
}
if($ExpectedScriptHash -and (Get-FileHash -LiteralPath $PSCommandPath).Hash -ne $ExpectedScriptHash){throw 'Activation script changed during elevation.'}
$script:git=(Get-Command git.exe -ErrorAction Stop).Source;$script:repo=[IO.Path]::GetFullPath([string](Get-SmbShare -Name 'OfficeAutomationGit$' -ErrorAction Stop).Path)
$logRoot=Join-Path $office 'Logs';New-Item -ItemType Directory -Path $logRoot -Force|Out-Null
$log=Join-Path $logRoot ('activation-'+(Get-Date -Format 'yyyyMMdd-HHmmss')+'.log');Start-Transcript -Path $log -Force|Out-Null
$mutex=[Threading.Mutex]::new($false,'Global\OfficeAutomation.ReviewedActivation');$owned=$false
$watchers=@()
try{
 try{$owned=$mutex.WaitOne(0)}catch [Threading.AbandonedMutexException]{$owned=$true}
 if(-not $owned){throw 'Another reviewed activation is running.'}
 Assert-ReleaseIdentity
 # Pause only automatic deployment watchers, not business schedulers or running jobs.
 $watchers=@(Get-ScheduledTask|Where-Object {($_.Actions|ForEach-Object {$_.Arguments}) -match [regex]::Escape($base)}|ForEach-Object {[pscustomobject]@{name=$_.TaskName;path=$_.TaskPath;enabled=$_.Settings.Enabled}})
 foreach($watcher in $watchers){if($watcher.enabled){Disable-ScheduledTask -TaskName $watcher.name -TaskPath $watcher.path|Out-Null};$wait=[Diagnostics.Stopwatch]::StartNew();while((Get-ScheduledTask -TaskName $watcher.name -TaskPath $watcher.path).State -eq 'Running'){if($wait.ElapsedMilliseconds -gt 120000){throw 'An existing deployment is still running. No process was killed.'};Start-Sleep -Milliseconds 500}}
 $fileBackup=Backup-PrivateFiles $office $expectedArtifact
 Assert-CanonicalEnvironment $office $php
 Enable-RequiredPhpModules $php $office
 Restart-OfficeApplicationPools $office
 $release=Join-Path $office ('Releases/'+$expectedArtifact.Substring(0,12))
 $prepared=Test-Path -LiteralPath (Join-Path $release 'database/migrations/2026_12_13_210000_add_production_query_indexes.php')
 $activated=$false
 if(-not $prepared){
  try{Assert-ReleaseIdentity;& $base;$activated=$true}catch{
   $message=$_.Exception.Message;$allowedNames=@($reviewed|ForEach-Object {$_.Split('|')[1]}|Select-Object -Unique)
   if($message -notmatch '^Pending migration is not explicitly approved for this exact commit/hash: ([a-z0-9_]+)' -or $Matches[1] -notin $allowedNames){throw}
   Write-Host 'Release prepared; validating exact reviewed migration bytes.'
  }
 }
 if(-not $activated){$rows=Get-ReviewedApprovals $release $expectedArtifact $reviewed;Save-ReviewedApprovals (Join-Path $office 'Scripts/approved-production-migrations.txt') $rows;Assert-ReleaseIdentity;& $base}
 Import-Module WebAdministration
 $expectedPublic=Join-Path $release 'public'
 if(-not @(Get-Website|Where-Object {[IO.Path]::GetFullPath([Environment]::ExpandEnvironmentVariables([string]$_.physicalPath)).TrimEnd('\') -eq $expectedPublic.TrimEnd('\')}).Count){throw 'IIS did not activate the pinned artifact.'}
 & $php (Join-Path $release 'artisan') queue:restart --no-interaction
 if($LASTEXITCODE -ne 0){throw 'Queue retirement signal failed.'}
 Push-Location -LiteralPath $release
 try{$queueDriver=Invoke-PrivatePhpProbe -Php $php -Code 'require "vendor/autoload.php"; $app=require "bootstrap/app.php"; $app->make("Illuminate\Contracts\Console\Kernel")->bootstrap(); echo config("queue.default");' -PrivateRoot (Join-Path $office 'Backups/ActivationRuntime') -WorkingDirectory $release;if($queueDriver -notmatch '\A[a-z0-9_]+\z'){throw 'Queue configuration reader returned an invalid response.'}}finally{Pop-Location}
 Set-ReleaseRuntime $release $php $queueDriver
 $healthWatch=[Diagnostics.Stopwatch]::StartNew()
 do{
  $healthRaw=& $php (Join-Path $release 'artisan') office:readiness --json
  $healthExit=$LASTEXITCODE;$health=$healthRaw -join [Environment]::NewLine|ConvertFrom-Json
  $runtimeWarnings=@($health.checks|Where-Object {$_.key -in @('scheduler','worker') -and $_.status -ne 'ok'})
  if($healthExit -ne 0 -or -not $health.healthy -or -not $runtimeWarnings.Count -or $healthWatch.ElapsedMilliseconds -gt 70000){break}
  Write-Host 'Waiting for scheduler/worker heartbeat...';Start-Sleep -Seconds 5
 }while($true)
 $warningKeys=@($health.checks|Where-Object status -eq 'warning'|ForEach-Object {$_.key})
 if($warningKeys.Count){Write-Warning ('Readiness warnings: '+($warningKeys -join ', '))}
 [IO.File]::WriteAllText((Join-Path $logRoot ('readiness-'+$expectedArtifact.Substring(0,12)+'.json')),($health|ConvertTo-Json -Depth 12),[Text.UTF8Encoding]::new($false))
 if($healthExit -ne 0 -or -not $health.healthy){throw 'Activation finished, but readiness contains failed checks. See the private readiness report; no data rollback was attempted.'}
 Write-Host ('ACTIVATED: master '+$expectedMaster+'; artifact '+$expectedArtifact)
 Write-Host 'Check the protected system health page and functional acceptance. CLI readiness does not replace IIS/user/provider checks.'
}finally{
 foreach($watcher in $watchers){if($watcher.enabled){try{Enable-ScheduledTask -TaskName $watcher.name -TaskPath $watcher.path|Out-Null}catch{Write-Warning ('Restore deployment watcher: '+$watcher.name)}}}
 if($owned){$mutex.ReleaseMutex()};$mutex.Dispose();Stop-Transcript|Out-Null
}

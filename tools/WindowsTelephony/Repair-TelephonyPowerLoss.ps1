#requires -Version 5.1
param([string]$DataDirectory,[string]$OutputDirectory=$PSScriptRoot,[switch]$RecoverOnly)
$ErrorActionPreference='Stop'
if(-not $DataDirectory){$DataDirectory=Join-Path $env:LOCALAPPDATA 'OfficeAutomation/Telephony'}
$DataDirectory=[IO.Path]::GetFullPath($DataDirectory)
if($DataDirectory.StartsWith('\\')){throw 'Run this helper on the modem computer, using local app data.'}
$report=[ordered]@{report_type='office_power_loss_recovery';created_at=[DateTimeOffset]::UtcNow.ToString('o');sync_recovered=$false;pbx_ready=$false;credentials_changed=$false;error_code=$null}
$mutex=[Threading.Mutex]::new($false,'Local\OfficeAutomation.Telephony.Desktop');$owned=$false
try{
 try{$owned=$mutex.WaitOne(0)}catch [Threading.AbandonedMutexException]{$owned=$true}
 if(-not $owned){throw 'desktop_running_close_it_first'}
 if(Get-Process -Name FreeSwitchConsole -ErrorAction SilentlyContinue){throw 'pbx_already_running_no_settings_changed'}
 $lab=Join-Path $DataDirectory 'PbxLab';$connection=Join-Path $DataDirectory 'Connection'
 $statePath=Join-Path $lab 'lab-state.json'
 if(-not (Test-Path -LiteralPath $statePath)){throw 'existing_profile_missing_no_accounts_created'}
 $state=[IO.File]::ReadAllText($statePath)|ConvertFrom-Json
 if($state.report_type -ne 'office_pbx_lab' -or $state.schema_version -ne 1 -or -not @($state.accounts).Count){throw 'existing_profile_invalid_no_accounts_created'}
 $preserved=@{}
 foreach($path in @($statePath,(Join-Path $lab 'accounts.html'),(Join-Path $lab 'conf/freeswitch.xml'),(Join-Path $connection 'connection.json'))){if(Test-Path -LiteralPath $path){$preserved[$path]=(Get-FileHash -LiteralPath $path).Hash}}
 $sync=Join-Path $connection 'sync-state.json'
 if(Test-Path -LiteralPath $sync){
  if(([IO.File]::GetAttributes($sync) -band [IO.FileAttributes]::ReparsePoint) -ne 0){throw 'sync_storage_redirected'}
  $bytes=[IO.File]::ReadAllBytes($sync)
  $valid=$false;try{$value=[IO.File]::ReadAllText($sync)|ConvertFrom-Json;$valid=$value -is [pscustomobject]}catch{}
  if(-not $valid){
   if($bytes.Length -eq 0 -or @($bytes|Where-Object {$_ -ne 0}).Count -ne 0){throw 'sync_damage_requires_review_no_changes'}
   $backup=$sync+'.corrupt-'+[datetime]::UtcNow.ToString('yyyyMMdd-HHmmss')+'-'+[guid]::NewGuid().ToString('N').Substring(0,6)
   $fresh=[pscustomobject]@{applied_revision=$null;configuration_revision=$null;pending_revision=$null;pending_path=$null;error_code=$null;last_contact_at=$null}
   # This cache is reconstructed from the server; never synthesize credentials or an applied acknowledgement.
   $temporary=$sync+'.'+[guid]::NewGuid().ToString('N')+'.new'
   $data=[Text.UTF8Encoding]::new($false).GetBytes(($fresh|ConvertTo-Json))
   $stream=[IO.FileStream]::new($temporary,[IO.FileMode]::CreateNew,[IO.FileAccess]::Write,[IO.FileShare]::None,4096,[IO.FileOptions]::WriteThrough)
   try{$stream.Write($data,0,$data.Length);$stream.Flush($true)}finally{$stream.Dispose()}
   [IO.File]::Move($sync,$backup)
   [IO.File]::Move($temporary,$sync)
   $report.sync_recovered=$true;$report.corrupt_copy_retained=$true
  }
 }
 foreach($path in $preserved.Keys){if((Get-FileHash -LiteralPath $path).Hash -ne $preserved[$path]){throw 'unexpected_profile_change'}}
 if(-not $RecoverOnly){
  $registered=(Get-ItemProperty -LiteralPath 'HKCU:\Software\Microsoft\Windows\CurrentVersion\Uninstall\OfficeAutomation.Telephony' -Name InstallLocation -ErrorAction SilentlyContinue).InstallLocation
  $runtime=if($registered){$registered}else{Join-Path $env:LOCALAPPDATA 'Programs/OfficeAutomation/Telephony'}
  if(-not(Test-Path -LiteralPath (Join-Path $runtime 'PbxLab.psm1'))){
   $desktop=Join-Path $DataDirectory 'Desktop';$release=([IO.File]::ReadAllText((Join-Path $desktop 'current-release.txt'))).Trim()
   if($release -notmatch '\A[0-9]{14}-[a-f0-9]{8}\z'){throw 'invalid_installed_release'}
   $runtime=Join-Path $desktop ('Releases/'+$release)
  }
  $start=Join-Path $PSScriptRoot 'Start-PbxLab.ps1'
  if(-not (Test-Path -LiteralPath $start)){throw 'startup_helper_missing'}
  $LASTEXITCODE=0
  & $start -LabRoot $lab -EngineDirectory (Join-Path $runtime 'Engine') -RuntimeDirectory $runtime -NoBrowser -HideConsole
  if($LASTEXITCODE -ne 0){throw 'pbx_startup_failed'}
  $report.pbx_ready=$true
 }
}catch{$code=[string]$_.Exception.Message;$report.error_code=if($code -match '\A[a-z_]+\z'){$code}else{'recovery_check_failed'};Write-Host ('Check stopped: '+$report.error_code)}
finally{
 if($owned){$mutex.ReleaseMutex()};$mutex.Dispose()
 $lab=Join-Path $DataDirectory 'PbxLab'
 $failurePath=Join-Path $lab 'log/pbx-start-failure.json'
 if(Test-Path -LiteralPath $failurePath){try{$failure=[IO.File]::ReadAllText($failurePath)|ConvertFrom-Json;$report.startup_failure=$failure|Select-Object stage,exception_kind,exit_code,created_at}catch{}}
 $err=Get-ChildItem -LiteralPath (Join-Path $lab 'log') -Filter 'startup-*.err.log' -ErrorAction SilentlyContinue|Sort-Object LastWriteTime -Descending|Select-Object -First 1
 if($err){$tail=Get-Content -LiteralPath $err.FullName -Tail 30;$report.startup_signals=[ordered]@{log_name=$err.Name;configuration_parse_error=[bool]($tail -match 'unexpected closing tag|error near line|XML_ERR');pid_file_error=[bool]($tail -match 'Cannot (open|lock) pid file');initialization_error=[bool]($tail -match 'Cannot Initialize');missing_library=[bool]($tail -match 'specified module could not be found|DLL|0xc0000135');database_error=[bool]($tail -match 'database|SQLITE')};$report.private_error_log_retained=$true}
 $output=Join-Path $OutputDirectory ('power-loss-recovery-'+[datetime]::Now.ToString('yyyyMMdd-HHmmss')+'-'+[guid]::NewGuid().ToString('N').Substring(0,6)+'.json')
 [IO.File]::WriteAllText($output,($report|ConvertTo-Json -Depth 5),[Text.UTF8Encoding]::new($false))
 Write-Output ('Report saved: '+$output)
}
if($report.error_code){exit 1}
Write-Output 'Sync check completed. Existing extension credentials and connection were preserved.'
if($report.pbx_ready){Write-Output 'PBX is ready. Open the installed Office Automation Telephony desktop.'}
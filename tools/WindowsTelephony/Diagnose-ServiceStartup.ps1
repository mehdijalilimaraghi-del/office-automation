#requires -Version 5.1
param([switch]$Elevated,[switch]$CollectOnly)
$ErrorActionPreference='Stop'
$identity=[Security.Principal.WindowsIdentity]::GetCurrent()
if(-not ([Security.Principal.WindowsPrincipal]::new($identity)).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)){
 if($Elevated){throw 'Administrator permission was not granted.'}
 $child=Start-Process -FilePath (Join-Path $env:WINDIR 'System32/WindowsPowerShell/v1.0/powershell.exe') -ArgumentList ('-NoProfile -ExecutionPolicy Bypass -File "'+$PSCommandPath+'" -Elevated'+$(if($CollectOnly){' -CollectOnly'}else{''})) -Verb RunAs -WindowStyle Hidden -Wait -PassThru
 exit $child.ExitCode
}
function Read-ServiceDiagnostics([string]$Root,$Report){
 foreach($entry in @(@('service-status.json','service_status'),@('service-last-error.json','failure'))){
  $path=Join-Path $Root $entry[0]
  if((Test-Path -LiteralPath $path) -and (Get-Item -LiteralPath $path).Length -le 64KB -and (([IO.File]::GetAttributes($path) -band [IO.FileAttributes]::ReparsePoint) -eq 0)){$Report[$entry[1]]=[IO.File]::ReadAllText($path)|ConvertFrom-Json}
 }
 $Report.service_state=[string](Get-Service OfficeAutomationTelephony).Status
 $path=Join-Path $env:LOCALAPPDATA 'OfficeAutomation/Telephony/Diagnostics/modem-bridge-error.txt'
 if((Test-Path -LiteralPath $path) -and (Get-Item -LiteralPath $path).Length -le 64KB){$text=[IO.File]::ReadAllText($path);$text=[regex]::Replace($text,'(?i)Bearer\s+\S+','Bearer [redacted]');$Report.ui_error=[regex]::Replace($text,'[A-Za-z0-9+/=_-]{40,}','[redacted]')}
}
function Test-ServiceDiagnosticPatch([string]$ServiceState,$Status){
 if($ServiceState -eq 'Stopped'){return $true}
 if($ServiceState -ne 'Running' -or -not $Status -or $Status.runtime_state -ne 'error' -or $Status.error_code -ne 'service_runtime_failed'){return $false}
 try{$age=([DateTimeOffset]::UtcNow-[DateTimeOffset]::Parse($Status.observed_at)).TotalSeconds;return $age -ge 0 -and $age -le 120}catch{return $false}
}
function Start-ServiceForDiagnostics([bool]$WasStopped){if($WasStopped){Start-Service OfficeAutomationTelephony -ErrorAction Stop}}
$reportRootsValidated=$false
$report=[ordered]@{schema_version=1;observed_at=[DateTimeOffset]::UtcNow.ToString('o');patched=$false;error=$null;service_status=$null;failure=$null}
try{
 $registration=Get-ItemProperty 'HKLM:\SOFTWARE\OfficeAutomation\Telephony' -ErrorAction Stop
 if($registration.OwnerSid -ne $identity.User.Value){throw 'Use the same Windows account that installed the telephone application.'}
 $app=[IO.Path]::GetFullPath([string]$registration.InstallRoot)
 $state=[IO.Path]::GetFullPath([string]$registration.StateRoot)
 $expected=Join-Path ([Environment]::GetFolderPath('CommonApplicationData')) 'OfficeAutomation/Telephony/Service'
 if($state.TrimEnd('\') -ne [IO.Path]::GetFullPath($expected).TrimEnd('\')){throw 'Unexpected service state root.'}
 foreach($path in @($app,$state)){for($part=$path;$part;$part=[IO.Path]::GetDirectoryName($part)){if((Test-Path -LiteralPath $part) -and (([IO.File]::GetAttributes($part) -band [IO.FileAttributes]::ReparsePoint) -ne 0)){throw 'Redirected application/state path refused.'}}}
 $reportRootsValidated=$true
 $version=[Diagnostics.FileVersionInfo]::GetVersionInfo((Join-Path $app 'OfficeAutomation.Telephony.exe')).ProductVersion
 $report.installed_version=$version
 $report.install_root=$app
 $report.service_image=(Get-ItemProperty 'HKLM:\SYSTEM\CurrentControlSet\Services\OfficeAutomationTelephony' -Name ImagePath -ErrorAction Stop).ImagePath
 $report.source_hashes=@{}
 foreach($name in @('GreetingPrompt.cs','ModemGreetingBridge.cs','Start-TelephonyServiceWorker.ps1')){$report.source_hashes[$name]=(Get-FileHash -LiteralPath (Join-Path $app $name)).Hash}
 if($version -ne '4.0.0-rc.8.1'){$CollectOnly=$true}
 if(-not $CollectOnly){

 $service=Get-Service OfficeAutomationTelephony -ErrorAction Stop
 Read-ServiceDiagnostics $state $report
 $restartExisting=$service.Status -eq 'Stopped'
 if(-not (Test-ServiceDiagnosticPatch ([string]$service.Status) $report.service_status)){throw 'Service is not stopped or in a freshly confirmed runtime failure. No files or active calls were changed.'}
 $report.patch_mode=if($restartExisting){'diagnostic_start_stopped_service'}else{'logging_only_wait_for_existing_recovery'}

 $worker=Join-Path $app 'Start-TelephonyServiceWorker.ps1';$patch=Join-Path $PSScriptRoot 'ServiceWorker-Diagnostic-RC8.1.ps1'
 if((Get-FileHash -LiteralPath $patch).Hash -ne '50CC8D9BE279269D6F6A5BDDBE70C927CE392887EBA79CE7C09135AA43C30FD8'){throw 'Diagnostic patch integrity check failed.'}
 $current=(Get-FileHash -LiteralPath $worker).Hash
 if($current -ne '50CC8D9BE279269D6F6A5BDDBE70C927CE392887EBA79CE7C09135AA43C30FD8'){
  if($current -notin @('3BE0BAB51C206D4BFF09E20585C3FF51BD4D3119C6F5344DC8020B1817458458','4E13578A442DA9B7AFD1BD1D3E8DB7CA4D4D746EDA42CE497E6C7B78C3F3645A')){throw 'Installed worker differs from the reviewed RC8.1 source. Nothing changed.'}
  $backup=Join-Path $state ('worker-before-diagnostics-'+[guid]::NewGuid().ToString('N')+'.ps1')
  Copy-Item -LiteralPath $worker -Destination $backup
  if((Get-FileHash -LiteralPath $backup).Hash -ne $current){throw 'Worker backup verification failed.'}
  $temporary=$worker+'.diagnostic-'+[guid]::NewGuid().ToString('N')+'.new'
  try{[IO.File]::WriteAllBytes($temporary,[IO.File]::ReadAllBytes($patch));[IO.File]::Replace($temporary,$worker,[Management.Automation.Language.NullString]::Value)}finally{if(Test-Path -LiteralPath $temporary){Remove-Item -LiteralPath $temporary -Force}}
 }
 $report.patched=$true;$started=[DateTime]::UtcNow
 Start-ServiceForDiagnostics $restartExisting
 $watch=[Diagnostics.Stopwatch]::StartNew();$errorPath=Join-Path $state 'service-last-error.json'
 while($watch.ElapsedMilliseconds -lt 90000){
  if((Test-Path -LiteralPath $errorPath) -and (Get-Item -LiteralPath $errorPath).LastWriteTimeUtc -ge $started){$report.failure=[IO.File]::ReadAllText($errorPath)|ConvertFrom-Json;break}
  Start-Sleep -Milliseconds 500
 }
 $statusPath=Join-Path $state 'service-status.json';if(Test-Path -LiteralPath $statusPath){$report.service_status=[IO.File]::ReadAllText($statusPath)|ConvertFrom-Json}
 $report.service_state=[string](Get-Service OfficeAutomationTelephony).Status
 }else{$report.collection_mode='read_only'}
}catch{$report.error=$_.Exception.Message}
if($reportRootsValidated){try{Read-ServiceDiagnostics $state $report}catch{}}
$path=Join-Path $PSScriptRoot 'service-startup-diagnostic.json'
[IO.File]::WriteAllText($path,($report|ConvertTo-Json -Depth 8),[Text.UTF8Encoding]::new($false))
Write-Host ('Report saved: '+$path)

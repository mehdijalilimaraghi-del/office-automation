#requires -Version 5.1
[CmdletBinding()]
param([Parameter(Mandatory=$true)][ValidateSet('Install','StopForUpdate','Resume','Remove')][string]$Action,[Parameter(Mandatory=$true)][string]$AppRoot)
$ErrorActionPreference='Stop'
$serviceName='OfficeAutomationTelephony';$key='HKLM:\SOFTWARE\OfficeAutomation\Telephony';$state=Join-Path ([Environment]::GetFolderPath('CommonApplicationData')) 'OfficeAutomation/Telephony/Service'
$AppRoot=[IO.Path]::GetFullPath($AppRoot).TrimEnd('\')
$identity=[Security.Principal.WindowsIdentity]::GetCurrent();$owner=$identity.User.Value
if(-not ([Security.Principal.WindowsPrincipal]::new($identity)).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)){throw 'Administrator permission is required for the Windows service.'}
$pbxModulePath=Join-Path $PSScriptRoot 'PbxLab.psm1'
if(-not (Test-Path -LiteralPath $pbxModulePath)){$pbxModulePath=Join-Path $PSScriptRoot 'PbxLab/PbxLab.psm1'}
Import-Module $pbxModulePath -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyServiceData.psm1') -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyConfiguration.psm1') -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyHistory.psm1') -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyMaintenance.psm1') -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyServiceNetwork.psm1') -DisableNameChecking
$null=Assert-TelephonyServicePath $AppRoot
$hostFile=Join-Path $AppRoot 'OfficeAutomation.Telephony.Service.exe'
$image='"'+$hostFile+'" --service "'+$state+'"'
$sc=Join-Path $env:WINDIR 'System32/sc.exe'
function ConvertTo-TelephonyWindowsArgument([string]$Value){
 if($Value.IndexOf([char]0) -ge 0 -or $Value.Contains("`r") -or $Value.Contains("`n")){throw 'Invalid service argument.'}
 $builder=[Text.StringBuilder]::new();[void]$builder.Append([char]34);$slashes=0
 foreach($character in $Value.ToCharArray()){
  if($character -eq [char]92){$slashes++;continue}
  if($character -eq [char]34){[void]$builder.Append((([string][char]92)*(2*$slashes+1)));[void]$builder.Append([char]34);$slashes=0;continue}
  if($slashes){[void]$builder.Append((([string][char]92)*$slashes));$slashes=0};[void]$builder.Append($character)
 }
 if($slashes){[void]$builder.Append((([string][char]92)*(2*$slashes)))};[void]$builder.Append([char]34)
 return $builder.ToString()
}
function Invoke-ServiceControl([string[]]$Arguments){
 $commandLine=(@($Arguments|ForEach-Object {ConvertTo-TelephonyWindowsArgument $_}) -join ' ')
 $start=[Diagnostics.ProcessStartInfo]::new($sc,$commandLine);$start.UseShellExecute=$false;$start.CreateNoWindow=$true;$start.WindowStyle='Hidden';$start.RedirectStandardOutput=$true;$start.RedirectStandardError=$true
 $process=[Diagnostics.Process]::Start($start)
 try{$output=$process.StandardOutput.ReadToEnd();$nativeError=$process.StandardError.ReadToEnd();$process.WaitForExit();if($process.ExitCode -ne 0){throw ('Service configuration failed: '+$Arguments[0]+'; exit '+$process.ExitCode+'; '+$nativeError+' '+$output)}}finally{$process.Dispose()}
}
$existing=Get-Service -Name $serviceName -ErrorAction SilentlyContinue
$registration=if(Test-Path -LiteralPath $key){Get-ItemProperty -LiteralPath $key}else{$null}
if($registration -and ([IO.Path]::GetFullPath($registration.InstallRoot).TrimEnd('\') -ne $AppRoot -or $registration.OwnerSid -ne $owner)){throw 'Existing service registration belongs to a different installation or Windows owner.'}
if($existing){
 if(-not $registration -or [IO.Path]::GetFullPath($registration.InstallRoot).TrimEnd('\') -ne $AppRoot -or $registration.OwnerSid -ne $owner){throw 'Existing service belongs to a different installation or Windows owner.'}
 $registered=(Get-ItemProperty -LiteralPath ('HKLM:\SYSTEM\CurrentControlSet\Services\'+$serviceName)).ImagePath
 if($registered -ne $image){throw 'Existing service image does not match this installation.'}
}
function Repair-TelephonyInstallerSyncState([string]$Root){
 $dataRoot=Join-Path $Root 'Connection';$syncPath=Join-Path $dataRoot 'sync-state.json'
 if(-not(Test-Path -LiteralPath $syncPath)){return $false}
 Import-Module (Join-Path $PSScriptRoot 'TelephonyConnection.psm1') -DisableNameChecking
 $connectionModule=Get-Module TelephonyConnection
 return (& $connectionModule {
  param($root,$path)
  $original=Read-TelephonySharedBytes $path;$digest=Get-TelephonyHash $original
  $state=Read-TelephonySyncState $root
  if($state.error_code -ne 'sync_state_recovered' -or -not(Test-Path -LiteralPath (Join-Path $root ('sync-'+$digest+'.bak')))){return $false}
  if((Get-TelephonyHash (Read-TelephonySharedBytes $path)) -ne $digest){throw 'Synchronization state changed during installer recovery; retry installation.'}
  Write-TelephonyPrivateJson $path $state
  return $true
 } $dataRoot $syncPath)
}
# Run preparation from the verified NEW payload. Old installed scripts can fail on
# corrupted JSON before they reach maintenance, so setup must not delegate to them.
if($Action -eq 'StopForUpdate' -and $existing -and (Repair-TelephonyInstallerSyncState $state)){
 $watch=[Diagnostics.Stopwatch]::StartNew();$ready=$false
 while($watch.ElapsedMilliseconds -lt 90000){
  $existing.Refresh()
  if($existing.Status -eq 'Stopped'){
   $pbx=Get-TelephonyPbxStatus -LabRoot (Join-Path $state 'PbxLab')
   if(-not $pbx.running){try{Start-Service -Name $serviceName -ErrorAction Stop}catch{$existing.Refresh();if($existing.Status -notin @('Running','StartPending')){throw}}}
  }
  $statusPath=Join-Path $state 'service-status.json'
  try{
   $status=[IO.File]::ReadAllText($statusPath)|ConvertFrom-Json
   $age=([DateTimeOffset]::UtcNow-[DateTimeOffset]::Parse($status.observed_at)).TotalSeconds
   if($age -ge 0 -and $age -lt 6 -and $status.runtime_state -in @('ready','busy')){$ready=$true;break}
  }catch{}
  Start-Sleep -Milliseconds 500
 }
 if(-not $ready){throw 'Synchronization metadata recovered, but receiver readiness was not confirmed. No call was force-stopped. See service-last-error.json.'}
}
$restartFile=Join-Path $state 'update-restart.json'
if($Action -in @('StopForUpdate','Remove')){
 if(-not $existing){
  if($Action -eq 'Remove' -and $registration){
   $pbx=Get-TelephonyPbxStatus -LabRoot (Join-Path $state 'PbxLab')
   if($pbx.running){throw 'Stop the existing PBX engine before removing this installation.'}
   Remove-TelephonyNetworkRules -AppRoot $AppRoot
   Remove-Item -LiteralPath $key -Force
  }
  return
 }
 $pbx=Get-TelephonyPbxStatus -LabRoot (Join-Path $state 'PbxLab')
 if($pbx.active_calls -gt 0){throw 'Finish active calls before updating or uninstalling.'}
 $wasRunning=$existing.Status -ne 'Stopped'
 if($Action -eq 'StopForUpdate'){
  [IO.File]::WriteAllText($restartFile,(@{was_running=$wasRunning}|ConvertTo-Json),[Text.UTF8Encoding]::new($false))
 }
 if($wasRunning){
  $statusFile=Join-Path $state 'service-status.json'
  $status=if(Test-Path -LiteralPath $statusFile){[IO.File]::ReadAllText($statusFile)|ConvertFrom-Json}else{$null}
  if(-not $status -or ([DateTimeOffset]::UtcNow-[DateTimeOffset]::Parse($status.observed_at)).TotalSeconds -gt 6){throw 'Fresh service state is required before maintenance.'}
  Import-Module (Join-Path $PSScriptRoot 'TelephonyInstallerMaintenance.psm1') -DisableNameChecking
  Request-TelephonyInstallerMaintenance $state
  Stop-Service -Name $serviceName;$existing.WaitForStatus('Stopped',[timespan]::FromSeconds(60))
 }
 if($Action -eq 'Remove'){
  Invoke-ServiceControl -Arguments @('delete',$serviceName)
  Remove-TelephonyNetworkRules -AppRoot $AppRoot
  Remove-Item -LiteralPath $key -Force
 }
 return
}
if($Action -eq 'Resume'){
 if($existing){
  $shouldStart=$true;if(Test-Path -LiteralPath $restartFile){$shouldStart=([IO.File]::ReadAllText($restartFile)|ConvertFrom-Json).was_running}
  if($shouldStart -and $existing.Status -eq 'Stopped'){Start-Service -Name $serviceName}
  if(Test-Path -LiteralPath $restartFile){try{Remove-Item -LiteralPath $restartFile -Force}catch{Write-Output 'Service started; old restart marker was retained for review.'}}
 }
 return
}
if(-not (Test-Path -LiteralPath $hostFile)){throw 'Service host is missing from this package.'}
if($existing -and $existing.Status -ne 'Stopped'){throw 'Stop the installed service safely before replacing its files.'}
$sidText=& $sc showsid $serviceName
$serviceSid=[regex]::Match(($sidText -join ' '),'S-1-5-80-(?:[0-9]+-){4}[0-9]+').Value
if(-not $serviceSid){throw 'Windows could not resolve the virtual service identity.'}
$private=Join-Path $env:LOCALAPPDATA 'OfficeAutomation/Telephony'
Initialize-TelephonyServiceData -StateRoot $state -OwnerSid $owner -ServiceSid $serviceSid -SourceLab (Join-Path $private 'PbxLab') -SourceConnection (Join-Path $private 'Connection')
# A selected custom install directory must be readable by the restricted service account.
$acl=Get-Acl -LiteralPath $AppRoot
$acl.AddAccessRule([Security.AccessControl.FileSystemAccessRule]::new([Security.Principal.SecurityIdentifier]::new($serviceSid),'ReadAndExecute','ContainerInherit,ObjectInherit','None','Allow'));Set-Acl -LiteralPath $AppRoot -AclObject $acl
$created=$false;$networkCreated=@()
try{
 $sipPort=5160;if(Test-Path -LiteralPath (Join-Path $state 'PbxLab/lab-state.json')){$sipPort=[int](Read-PbxLabState (Join-Path $state 'PbxLab')).sip_port}
 $networkCreated=@(Install-TelephonyNetworkRules -AppRoot $AppRoot -SipPort $sipPort)
 if(-not $existing){Invoke-ServiceControl -Arguments @('create',$serviceName,'binPath=',$image,'start=','auto','obj=',('NT SERVICE\'+$serviceName),'DisplayName=','Office Automation Telephony');$created=$true}
 else{Invoke-ServiceControl -Arguments @('config',$serviceName,'binPath=',$image,'start=','auto')}
 Invoke-ServiceControl -Arguments @('sidtype',$serviceName,'unrestricted')
 Invoke-ServiceControl -Arguments @('description',$serviceName,'Receives and routes office telephone calls before Windows sign-in.')
 Invoke-ServiceControl -Arguments @('failure',$serviceName,'reset=','86400','actions=','restart/5000/restart/15000/restart/60000')
 Invoke-ServiceControl -Arguments @('failureflag',$serviceName,'1')
 $security='D:(A;;CCDCLCSWRPWPDTLOCRSDRCWDWO;;;SY)(A;;CCDCLCSWRPWPDTLOCRSDRCWDWO;;;BA)(A;;LCRPWPLOCRRC;;;'+$owner+')'
 Invoke-ServiceControl -Arguments @('sdset',$serviceName,$security)
 $null=New-Item -Path $key -Force
 foreach($item in @{InstallRoot=$AppRoot;StateRoot=$state;OwnerSid=$owner}.GetEnumerator()){Set-ItemProperty -LiteralPath $key -Name $item.Key -Value $item.Value}
 Write-Output 'Windows service configured. Runtime starts only after installer activation is committed; private data and credentials are retained.'
}catch{
 $failure=$_
 if($created){try{$new=Get-Service $serviceName -ErrorAction SilentlyContinue;if($new -and $new.Status -ne 'Stopped'){Stop-Service $serviceName;$new.WaitForStatus('Stopped',[timespan]::FromSeconds(60))};Invoke-ServiceControl -Arguments @('delete',$serviceName);if(Test-Path -LiteralPath $key){Remove-Item -LiteralPath $key -Force}}catch{throw 'Service setup failed and cleanup needs administrator review. Private data was retained.'}}
 if($networkCreated.Count){Remove-TelephonyNetworkRules -AppRoot $AppRoot -Names $networkCreated}
 throw $failure
}

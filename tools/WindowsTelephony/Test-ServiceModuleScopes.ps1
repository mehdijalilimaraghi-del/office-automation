#requires -Version 5.1
param([string]$RuntimeDirectory)
$ErrorActionPreference='Stop'
$runtimeSourceRoot=if($RuntimeDirectory){[IO.Path]::GetFullPath($RuntimeDirectory)}else{$PSScriptRoot}
$installer=[IO.File]::ReadAllText((Join-Path $runtimeSourceRoot 'Install-TelephonyService.ps1'))
$begin=$installer.IndexOf('$pbxModulePath=');if($begin -lt 0){$begin=$installer.IndexOf('Import-Module ')};$end=$installer.IndexOf('$null=Assert-TelephonyServicePath')
$imports=$installer.Substring($begin,$end-$begin).Replace('$PSScriptRoot','$fixtureSourceRoot')
$line=@($installer.Split([char]10)|Where-Object {$_.TrimStart().StartsWith('$sipPort=5160;')})[0]
if(-not $line){throw 'Actual service SIP port selection is missing'}
foreach($case in @('installer','console')){
 $profileRoot=Join-Path $env:TEMP ('office-service-scope-'+[guid]::NewGuid().ToString('N'))
 $pipeline=[PowerShell]::Create()
 try{
  if($case -eq 'installer'){
   [void]$pipeline.AddScript('param($fixtureSourceRoot,$state,$imports,$line) $ErrorActionPreference="Stop"; . ([scriptblock]::Create($imports));$lab=Join-Path $state "PbxLab";$null=New-PbxLabProfile -Root $lab -BindAddress "127.0.0.1" -SipPort 5168; . ([scriptblock]::Create($line));if($sipPort -ne 5168){throw "Saved SIP port was not read"};return $true')
   [void]$pipeline.AddArgument($runtimeSourceRoot).AddArgument($profileRoot).AddArgument($imports).AddArgument($line)
  }else{
   [void]$pipeline.AddScript('param($fixtureSourceRoot,$root) $ErrorActionPreference="Stop"; Import-Module (Join-Path $fixtureSourceRoot "TelephonyServiceConsole.psm1") -DisableNameChecking; & (Get-Module TelephonyServiceConsole) {param($root) $null=New-PbxLabProfile -Root $root -BindAddress "127.0.0.1" -SipPort 5169; if((Read-PbxLabState $root).sip_port -ne 5169){throw "Console cannot read profile"};foreach($name in @("Set-PbxModemGateway","Get-PbxLabLocalAddress","Get-TelephonyConnection","Show-TelephonyLocalSettings","Show-TelephonyLocalAccounts","Show-TelephonyCallHistory","Show-TelephonyFaxCompose")){if(-not(Get-Command $name -ErrorAction Stop)){throw "Missing direct dependency"}};return $true} $root; & (Get-Module -All -Name TelephonyLocalSettings|Select-Object -First 1) {foreach($n in @("Read-PbxLabState","Assert-PbxOfficeConfiguration","Start-TelephonyDesktopOperation","Receive-TelephonyDesktopOperation")){$null=Get-Command $n -ErrorAction Stop}}; & (Get-Module -All -Name TelephonyFaxDispatch|Select-Object -First 1) {$null=Get-Command Start-TelephonyDesktopOperation -ErrorAction Stop;$null=Get-Command Receive-TelephonyDesktopOperation -ErrorAction Stop}')
   [void]$pipeline.AddArgument($runtimeSourceRoot).AddArgument($profileRoot)
  }
  $result=@($pipeline.Invoke());if($pipeline.HadErrors){throw $pipeline.Streams.Error[0]};if($true -notin $result){throw 'Fresh-scope fixture did not complete'}
 }finally{$pipeline.Dispose()}
}
'PASS: actual installer import block/SIP-port selection and console commands in fresh isolated runspaces; no preloaded PBX, service, firewall or registry changes.'

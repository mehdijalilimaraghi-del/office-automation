#requires -Version 5.1
param([Parameter(Mandatory=$true)][string]$OutputDirectory)
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'TelephonyServiceConsole.psm1') -Force -DisableNameChecking
$root=Join-Path $env:TEMP ('office-service-ui-'+[guid]::NewGuid().ToString('N'));[void][IO.Directory]::CreateDirectory($root)
[IO.File]::WriteAllText((Join-Path $root 'service.json'),'{"schema_version":1,"modem_port":"COM_TEST"}')
& (Get-Module TelephonyServiceConsole) {
 param($Root)
 $script:UiFixtureRoot=$Root
 function script:Get-TelephonyServiceRegistration {return [pscustomobject]@{StateRoot=$script:UiFixtureRoot}}
 function script:Get-Service {return [pscustomobject]@{Status='Running'}}
 function script:Read-TelephonyServiceStatus {return [pscustomobject]@{runtime_state='ready';connected=$true;automation_mode=$true}}
 function script:Start-Service {throw 'Visual fixture cannot change a Windows service'}
 function script:Stop-Service {throw 'Visual fixture cannot change a Windows service'}
} $root
[void][IO.Directory]::CreateDirectory($OutputDirectory)
$global:ServiceUiFixture=@{Output=$OutputDirectory;Done=$false;Failure=$null}
$probe=[Windows.Forms.Timer]::new();$probe.Interval=1500
$probe.Add_Tick({
 $window=@([Windows.Forms.Application]::OpenForms|Where-Object {$_.Text.StartsWith('تلفن سازمانی — ')})|Select-Object -First 1
 if(-not $window){return}
 $probe.Stop()
 try{
  if($window.Font.FontFamily.Name -ne 'Vazirmatn' -or $window.RightToLeft -ne 'Yes'){throw 'Service console Persian font/RTL mismatch'}
  foreach($size in @([Drawing.Size]::new(920,720),[Drawing.Size]::new(700,520))){
   $window.Size=$size;$window.Refresh();[Windows.Forms.Application]::DoEvents()
   $panel=$window.Controls[0]
   foreach($control in $panel.Controls){if($control.Width -gt $window.ClientSize.Width){throw 'Service console clipped horizontally'}}
   $bitmap=[Drawing.Bitmap]::new($window.Width,$window.Height)
   try{$window.DrawToBitmap($bitmap,[Drawing.Rectangle]::new(0,0,$window.Width,$window.Height));$bitmap.Save((Join-Path $global:ServiceUiFixture.Output ('service-'+$size.Width+'.png')))}finally{$bitmap.Dispose()}
  }
  $global:ServiceUiFixture.Done=$true
 }catch{$global:ServiceUiFixture.Failure=$_}
 finally{$window.Close()}
})
try{$probe.Start();Show-TelephonyServiceConsole;if($global:ServiceUiFixture.Failure){throw $global:ServiceUiFixture.Failure};if(-not $global:ServiceUiFixture.Done){throw 'Service console did not render'}}
finally{$probe.Stop();$probe.Dispose()}
'PASS: service management console rendered at normal/small sizes with bundled Persian font and RTL; no real service, network or modem was changed.'

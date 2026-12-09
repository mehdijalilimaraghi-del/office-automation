#requires -Version 5.1
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'PbxLab/PbxLab.psm1') -Force -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyDesktop.psm1') -Force -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyFaxDispatch.psm1') -Force -DisableNameChecking
$root=Join-Path $env:TEMP ('office-fax-compose-'+[guid]::NewGuid().ToString('N'));$null=New-PbxLabProfile -Root $root -BindAddress '127.0.0.1'
$source=Join-Path $root 'test.pdf';[IO.File]::WriteAllText($source,'%PDF-1.4 test fixture')
$global:FaxComposeTest=@{phase=0;calls=0;errors=@();source=$source;root=$root;ticks=0;parameters=$null}
& (Get-Module TelephonyFaxDispatch) {
function script:Start-TelephonyDesktopOperation($Action,$Parameters){if($Action -ne 'LocalFaxPrepare'){throw 'Wrong fax operation'};$global:FaxComposeTest.calls++;$global:FaxComposeTest.parameters=$Parameters;return @{action=$Action;handle=[pscustomobject]@{IsCompleted=$true}}}
function script:Receive-TelephonyDesktopOperation($Operation){return [pscustomobject]@{success=$true}}
}
$owner=[Windows.Forms.Form]::new();$owner.ShowInTaskbar=$false;$owner.Opacity=0;$owner.Show();$driver=[Windows.Forms.Timer]::new();$driver.Interval=200
$driver.Add_Tick({
 & (Get-Module TelephonyFaxDispatch) {
  $ui=$script:FaxCompose;if(-not $ui){return};$test=$global:FaxComposeTest;$test.ticks++
  try{
   if($ui.form.Font.FontFamily.Name -ne 'Vazirmatn'){throw 'Fax window did not use the bundled Persian font'}
   if($test.phase -eq 0){
    $ui.send.PerformClick();if($test.calls -or -not $ui.message.Text.Contains('معتبر')){throw 'Invalid submission was not visibly rejected'}
    $ui.destinationExtension.Text='105#';$ui.extensionWait.Value=7;$ui.title.Text='نامه آزمایشی';$ui.number.Text='02112345678';$ui.path.Text=$test.source;$test.phase=1;$ui.send.PerformClick();return
   }
   if($test.phase -eq 1 -and -not $ui.operation){
    if($ui.send.Enabled -or -not $ui.close.Enabled -or -not $ui.message.Text.Contains('آماده')){throw 'Prepared fax had no visible success state'}
    $image=[Drawing.Bitmap]::new($ui.form.Width,$ui.form.Height);try{$ui.form.DrawToBitmap($image,[Drawing.Rectangle]::new(0,0,$image.Width,$image.Height));$image.Save((Join-Path $test.root 'compose.png'))}finally{$image.Dispose()}
    $test.phase=2;$ui.close.PerformClick()
   }
   if($test.ticks -gt 40){throw 'Fax preparation dialog did not finish'}
  }catch{$test.errors+=$_.Exception.Message;$ui.operation=$null;$ui.form.Close()}
 }
})
try{$driver.Start();Show-TelephonyFaxCompose -Owner $owner -LabRoot $root}finally{$driver.Stop();$driver.Dispose();$owner.Dispose()}
if($global:FaxComposeTest.errors.Count){throw ($global:FaxComposeTest.errors -join '; ')}
if($global:FaxComposeTest.calls -ne 1 -or $global:FaxComposeTest.phase -ne 2 -or $global:FaxComposeTest.parameters.FaxNumber -ne '02112345678' -or $global:FaxComposeTest.parameters.FaxDestinationExtension -ne '105#' -or $global:FaxComposeTest.parameters.FaxExtensionWaitSeconds -ne 7){throw 'Fax compose did not submit exactly one validated request'}
Write-Output ('PASS: actual Persian fax compose controls, validation, background operation submission and visible success. Screenshot: '+(Join-Path $root 'compose.png'))

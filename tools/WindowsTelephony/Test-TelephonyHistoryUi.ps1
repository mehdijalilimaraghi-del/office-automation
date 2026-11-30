#requires -Version 5.1
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'TelephonyDesktop.psm1') -Force -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyHistory.psm1') -Force -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'PbxLab/PbxLab.psm1') -Force -DisableNameChecking
$root=Join-Path $env:TEMP ('office-history-ui-'+[guid]::NewGuid().ToString('N'))
$null=New-PbxLabProfile -Root $root -BindAddress '127.0.0.1'
$logs=Join-Path $root 'log/cdr-csv';[void][IO.Directory]::CreateDirectory($logs);$now=[DateTimeOffset]::UtcNow.ToUnixTimeSeconds()
$id=[guid]::NewGuid().ToString('D');[IO.File]::WriteAllText((Join-Path $logs 'Master.csv'),"$id||1001|1002||$($now-30)|$now|$($now-20)|NORMAL_CLEARING|||`n",[Text.Encoding]::ASCII)
$owner=[Windows.Forms.Form]::new();$owner.ShowInTaskbar=$false;$owner.Opacity=0;$owner.Show()
$global:HistoryUiCheck=@{ticks=0;error=$null;image=(Join-Path $root 'history.png');checked=$false}
$timer=[Windows.Forms.Timer]::new();$timer.Interval=200
$timer.Add_Tick({
 $global:HistoryUiCheck.ticks++
 & (Get-Module TelephonyHistory) {
  $ui=$script:HistoryUi;if(-not $ui){return}
  try{
   if($ui.grid.Rows.Count -ne 1){throw 'Actual history dialog failed to render imported call'}
   if($ui.form.Font.Name -notmatch 'Vazirmatn'){throw 'Bundled Persian font was not applied'}
   $screen=[Windows.Forms.Screen]::FromControl($ui.form).WorkingArea
   if($ui.form.Height -gt $screen.Height -or $ui.form.Width -gt $screen.Width){throw 'History dialog exceeds screen'}
   $bitmap=[Drawing.Bitmap]::new($ui.form.Width,$ui.form.Height)
   try{$ui.form.DrawToBitmap($bitmap,[Drawing.Rectangle]::new(0,0,$bitmap.Width,$bitmap.Height));$bitmap.Save($global:HistoryUiCheck.image)}finally{$bitmap.Dispose()}
   $ui.search.Text='9999';if($ui.grid.Rows.Count -ne 0){throw 'History search did not filter records'}
   $ui.search.Text='1002';if($ui.grid.Rows.Count -ne 1){throw 'History search lost the existing record'}
   $global:HistoryUiCheck.checked=$true
  }catch{$global:HistoryUiCheck.error=$_.Exception.Message}finally{$ui.form.Close()}
 }
 if($global:HistoryUiCheck.ticks -gt 30){foreach($window in @([Windows.Forms.Application]::OpenForms)){if($window -ne $owner){$window.Close()}}}
})
try{$timer.Start();Show-TelephonyCallHistory -Owner $owner -LabRoot $root;if($global:HistoryUiCheck.error){throw $global:HistoryUiCheck.error};if(-not $global:HistoryUiCheck.checked){throw 'History dialog was not exercised'};Write-Output ('PASS: actual history dialog, imported row, search, Persian font and screen bounds. Screenshot: '+$global:HistoryUiCheck.image)}finally{$timer.Stop();$timer.Dispose();$owner.Dispose()}

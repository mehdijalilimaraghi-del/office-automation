#requires -Version 5.1
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'PbxLab/PbxLab.psm1') -Force -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyDesktop.psm1') -Force -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyLocalSettings.psm1') -Force -DisableNameChecking
$root=Join-Path $env:TEMP ('office-flow-ui-'+[guid]::NewGuid().ToString('N'))
$null=New-PbxLabProfile -Root $root -BindAddress '127.0.0.1';Set-PbxModemGateway -Root $root -Destination '1002'
$prompt=Join-Path $root 'sample.wav';$bytes=[byte[]]([Text.Encoding]::ASCII.GetBytes('RIFF')+[BitConverter]::GetBytes([int]32036)+[Text.Encoding]::ASCII.GetBytes('WAVEfmt ')+[BitConverter]::GetBytes([int]16)+[BitConverter]::GetBytes([int16]1)+[BitConverter]::GetBytes([int16]1)+[BitConverter]::GetBytes([int]8000)+[BitConverter]::GetBytes([int]16000)+[BitConverter]::GetBytes([int16]2)+[BitConverter]::GetBytes([int16]16)+[Text.Encoding]::ASCII.GetBytes('data')+[BitConverter]::GetBytes([int]32000)+[byte[]]::new(32000));[IO.File]::WriteAllBytes($prompt,$bytes)
$global:FlowEditorTest=@{phase=0;called=0;path=$null;root=$root;prompt=$prompt;errors=@();ticks=0;images=[Collections.Generic.List[string]]::new()}
function global:Start-TelephonyDesktopOperation($Action,$Parameters){if($Action -ne 'LocalApply'){throw 'Editor unexpectedly contacted automation'};$global:FlowEditorTest.called++;$global:FlowEditorTest.path=$Parameters.LocalConfigurationPath;return @{action=$Action;handle=[pscustomobject]@{IsCompleted=$true}}}
function global:Receive-TelephonyDesktopOperation($Operation){return [pscustomobject]@{success=$true}}
$owner=[Windows.Forms.Form]::new();$owner.ShowInTaskbar=$false;$owner.Opacity=0;$owner.Show();$timer=[Windows.Forms.Timer]::new();$timer.Interval=200
$timer.Add_Tick({
 $global:FlowEditorTest.ticks++
 & (Get-Module TelephonyLocalSettings) {
  $ui=$script:LocalUi;if(-not $ui){return}
  try{
   $test=$global:FlowEditorTest
   if($test.phase -eq 0){
    $tab=$ui.form.Controls.Find('callFlow',$true)[0];$tab.Parent.SelectedTab=$tab
    $ui.callFlow.unavailable_action.SelectedIndex=2;$ui.callFlow.operator_number.SelectedItem='1002';$ui.callFlow.voicemail_key.SelectedItem='1';$ui.callFlow.operator_key.SelectedItem='0';$ui.callFlow.ring_seconds.Value=12
    $ui.save.PerformClick();if($test.called -ne 0 -or -not $ui.message.Text.StartsWith('ذخیره نشد')){throw 'Missing choice/recording prompts were not rejected visibly'}
    $image=Join-Path $test.root 'flow.png';$bitmap=[Drawing.Bitmap]::new($ui.form.Width,$ui.form.Height);try{$ui.form.DrawToBitmap($bitmap,[Drawing.Rectangle]::new(0,0,$bitmap.Width,$bitmap.Height));$bitmap.Save($image);$test.images.Add($image)}finally{$bitmap.Dispose()}
    $ui.callAudio.no_answer.Text=$test.prompt;$ui.callAudio.recording.Text=$test.prompt;$ui.callAudio.fax_ready.Text=$test.prompt
    $audio=$ui.form.Controls.Find('callAudio',$true)[0];$audio.Parent.SelectedTab=$audio;$test.phase=1;return
   }
   if($test.phase -eq 1){
    $ui.callAudio.fax_ready.Parent.Parent.ScrollControlIntoView($ui.callAudio.fax_ready.Parent)
    $image=Join-Path $test.root 'audio.png';$bitmap=[Drawing.Bitmap]::new($ui.form.Width,$ui.form.Height);try{$ui.form.DrawToBitmap($bitmap,[Drawing.Rectangle]::new(0,0,$bitmap.Width,$bitmap.Height));$bitmap.Save($image);$test.images.Add($image)}finally{$bitmap.Dispose()}
    $tab=$ui.form.Controls.Find('callFlow',$true)[0];$tab.Parent.SelectedTab=$tab
    if($ui.callFlow.ring_seconds.Value -ne 12 -or $ui.callFlow.voicemail_key.SelectedItem -ne '1' -or $ui.callAudio.recording.Text -ne $test.prompt){throw 'Tab changes lost scenario/audio selections'}
    $ui.fax.enabled.Checked=$true;$ui.fax.number.Text='9195';$ui.fax.ident.Text='02112345678';$ui.fax.max_seconds.Value=300
    $ui.callAudio.closed.Text=$test.prompt;$ui.hours.enabled.Checked=$true;$ui.hours.closed_action.SelectedIndex=0
    [void]$ui.choices.Rows.Add('9','9195')
    $faxTab=$ui.form.Controls.Find('faxSettings',$true)[0];$faxTab.Parent.SelectedTab=$faxTab
    $image=Join-Path $test.root 'fax.png';$bitmap=[Drawing.Bitmap]::new($ui.form.Width,$ui.form.Height);try{$ui.form.DrawToBitmap($bitmap,[Drawing.Rectangle]::new(0,0,$bitmap.Width,$bitmap.Height));$bitmap.Save($image);$test.images.Add($image)}finally{$bitmap.Dispose()}
    $hoursTab=$ui.form.Controls.Find('businessHours',$true)[0];$hoursTab.Parent.SelectedTab=$hoursTab
    $image=Join-Path $test.root 'hours.png';$bitmap=[Drawing.Bitmap]::new($ui.form.Width,$ui.form.Height);try{$ui.form.DrawToBitmap($bitmap,[Drawing.Rectangle]::new(0,0,$bitmap.Width,$bitmap.Height));$bitmap.Save($image);$test.images.Add($image)}finally{$bitmap.Dispose()}
    $test.phase=2;$ui.save.PerformClick();return
   }
   if($test.phase -eq 2 -and $ui.success){$ui.form.Close();$test.phase=3}
   if($test.ticks -gt 50){throw 'Scenario editor did not finish'}
  }catch{$global:FlowEditorTest.errors+=($_.Exception.Message);$ui.form.Close()}
 }
})
try{
 $timer.Start();$saved=Show-TelephonyLocalSettings -Owner $owner -LabRoot $root -DataRoot (Join-Path $root 'Connection') -EngineDirectory 'COM_TEST'
 if($global:FlowEditorTest.errors.Count){throw ($global:FlowEditorTest.errors -join '; ')}
 if(-not $saved -or $global:FlowEditorTest.called -ne 1 -or $global:FlowEditorTest.phase -ne 3){throw 'Actual scenario save was not completed'}
 $configuration=[IO.File]::ReadAllText($global:FlowEditorTest.path)|ConvertFrom-Json
 if($configuration.call_flow.audio.fax_ready.file -ne 'fax_ready.wav' -or -not(Test-Path -LiteralPath (Join-Path (Split-Path $global:FlowEditorTest.path) 'fax_ready.wav'))){throw 'Fax instruction selection or copied asset was lost'}
 if($configuration.call_flow.unavailable_action -ne 'voicemail' -or $configuration.call_flow.ring_seconds -ne 12 -or $configuration.call_flow.audio.recording.file -ne 'recording.wav' -or -not(Test-Path -LiteralPath (Join-Path (Split-Path $global:FlowEditorTest.path) 'recording.wav'))){throw 'Saved scenario or copied assets were wrong'}
 if(-not $configuration.fax.enabled -or $configuration.fax.ident -ne '02112345678' -or $configuration.fax.max_seconds -ne 300 -or $configuration.ivr.choices[0].number -ne '9195'){throw 'Local fax settings or virtual key route were lost'}
 if(-not $configuration.call_flow.business_enabled -or @($configuration.call_flow.business_days).Count -ne 5 -or $configuration.call_flow.business_timezone -ne 'Asia/Tehran' -or $configuration.call_flow.audio.closed.file -ne 'closed.wav'){throw 'Local business-hours controls or prompt were lost'}
 Write-Output ('PASS: actual local scenario/audio tabs, visible missing-prompt validation, selection preservation and Save/Apply payload without automation. Screenshots: '+($global:FlowEditorTest.images -join ', '))
}finally{$timer.Stop();$timer.Dispose();$owner.Dispose()}

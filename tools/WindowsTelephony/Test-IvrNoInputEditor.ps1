#requires -Version 5.1
param([string]$RuntimeDirectory)
$ErrorActionPreference='Stop'
if(-not $RuntimeDirectory){$RuntimeDirectory=$PSScriptRoot}
$pbx=if(Test-Path -LiteralPath (Join-Path $RuntimeDirectory 'PbxLab.psm1')){$RuntimeDirectory}else{Join-Path $RuntimeDirectory 'PbxLab'}
Import-Module (Join-Path $pbx 'PbxLab.psm1') -Force -DisableNameChecking
Import-Module (Join-Path $RuntimeDirectory 'TelephonyDesktop.psm1') -Force -DisableNameChecking
Import-Module (Join-Path $RuntimeDirectory 'TelephonyLocalSettings.psm1') -Force -DisableNameChecking
$root=Join-Path $env:TEMP ('office-noinput-editor-'+[guid]::NewGuid().ToString('N'))
$state=New-PbxLabProfile -Root $root -BindAddress '127.0.0.1';Set-PbxModemGateway $root '1002'
$state=Read-PbxLabState $root
$state|Add-Member -NotePropertyName ivr -NotePropertyValue ([pscustomobject]@{enabled=$false;timeout_seconds=8;retries=3;operator_number=$null;choices=@();prompt_path=$null}) -Force
[IO.File]::WriteAllText((Join-Path $root 'lab-state.json'),($state|ConvertTo-Json -Depth 8),[Text.UTF8Encoding]::new($false))
$global:NoInputEditor=@{files=[Collections.Generic.List[string]]::new();phase=0;errors=@()}
function global:Start-TelephonyDesktopOperation($Action,$Parameters){$global:NoInputEditor.files.Add($Parameters.LocalConfigurationPath);return @{handle=[pscustomobject]@{IsCompleted=$true}}}
function global:Receive-TelephonyDesktopOperation($Operation){return [pscustomobject]@{success=$true}}
$owner=[Windows.Forms.Form]::new();$owner.Opacity=0;$owner.ShowInTaskbar=$false;$owner.Show()
try{
 foreach($action in @('repeat','transfer')){
  $global:NoInputEditor.action=$action;$global:NoInputEditor.phase=0
  $driver=[Windows.Forms.Timer]::new();$driver.Interval=150
  $driver.Add_Tick({
   & (Get-Module TelephonyLocalSettings) {
    $ui=$script:LocalUi;if(-not $ui){return};$check=$global:NoInputEditor
    try{
     if($check.phase -eq 0){
      $check.phase=1;$ui.form.Opacity=0;$ui.noInput.SelectedIndex=if($check.action -eq 'repeat'){0}else{1};$ui.noInputTarget.SelectedItem='1002';$ui.inputTimeout.Value=7
      if($ui.noInputTarget.Enabled -ne ($check.action -eq 'transfer')){throw 'Destination enabled state does not follow silence choice'}
      # The controls must survive switching away and back before submitting.
      $tabs=$ui.form.Controls[0].Controls[0];$silence=@($tabs.TabPages|Where-Object Name -eq 'silencePolicy');if($silence.Count -ne 1){throw 'Silence policy tab is missing'};$tabs.SelectedIndex=0;$tabs.SelectedTab=$silence[0]
      $ui.save.PerformClick()
     }elseif($ui.success){$ui.form.Close()}
    }catch{$check.errors+=$_.Exception.Message;$ui.form.Close()}
   }
  })
  try{$driver.Start();[void](Show-TelephonyLocalSettings -Owner $owner -LabRoot $root -EngineDirectory 'unused' -DataRoot $root)}finally{$driver.Stop();$driver.Dispose()}
 }
}finally{$owner.Close();$owner.Dispose()}
if($global:NoInputEditor.errors.Count -or $global:NoInputEditor.files.Count -ne 2){throw ('Silence editor failed: '+($global:NoInputEditor.errors -join ', '))}
$repeat=[IO.File]::ReadAllText($global:NoInputEditor.files[0])|ConvertFrom-Json
$transfer=[IO.File]::ReadAllText($global:NoInputEditor.files[1])|ConvertFrom-Json
if($repeat.ivr.no_input_action -ne 'repeat' -or $repeat.ivr.no_input_number -or $transfer.ivr.no_input_action -ne 'transfer' -or $transfer.ivr.no_input_number -ne '1002' -or $transfer.ivr.timeout_seconds -ne 7 -or $repeat.ivr.retries -ne 3 -or $transfer.ivr.retries -ne 3){throw 'Saved silence selection or existing invalid-input retries did not match UI'}
Write-Output 'PASS: actual silence controls, dependent destination, tab-switch draft preservation and saved repeat/transfer selections.'

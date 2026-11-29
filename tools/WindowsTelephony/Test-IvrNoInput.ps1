#requires -Version 5.1
param([string]$EngineDirectory,[string]$RuntimeDirectory)
$ErrorActionPreference='Stop'
if(-not $RuntimeDirectory){$RuntimeDirectory=$PSScriptRoot}
$pbx=if(Test-Path -LiteralPath (Join-Path $RuntimeDirectory 'PbxLab.psm1')){$RuntimeDirectory}else{Join-Path $RuntimeDirectory 'PbxLab'}
Import-Module (Join-Path $pbx 'PbxLab.psm1') -Force -DisableNameChecking
$root=Join-Path $env:TEMP ('office-no-input-'+[guid]::NewGuid().ToString('N'))
$state=New-PbxLabProfile -Root $root -BindAddress '127.0.0.1'
$wave=Join-Path $root 'greeting.wav'
$writer=[IO.BinaryWriter]::new([IO.File]::Create($wave))
try{
 $writer.Write([Text.Encoding]::ASCII.GetBytes('RIFF'));$writer.Write([int]3236);$writer.Write([Text.Encoding]::ASCII.GetBytes('WAVEfmt '));$writer.Write([int]16);$writer.Write([int16]1);$writer.Write([int16]1);$writer.Write([int]8000);$writer.Write([int]16000);$writer.Write([int16]2);$writer.Write([int16]16);$writer.Write([Text.Encoding]::ASCII.GetBytes('data'));$writer.Write([int]3200);for($sample=0;$sample -lt 1600;$sample++){$writer.Write([int16](3000*[Math]::Sin(2*[Math]::PI*660*$sample/8000)))}
}finally{$writer.Dispose()}
$config=[pscustomobject]@{schema_version=1;type='office_telephony_configuration';extensions=@([pscustomobject]@{number='1001'},[pscustomobject]@{number='1002'});ivr=[pscustomobject]@{enabled=$true;timeout_seconds=3;retries=2;operator_number='1001';no_input_action='transfer';no_input_number='1002';audio_file='greeting.wav';choices=@()}}
foreach($action in @('transfer','repeat','legacy')){
 $config.ivr.no_input_action=$action
 Import-PbxOfficeConfiguration $root $config $root
 Set-PbxModemGateway $root '9197'
 $saved=Read-PbxLabState $root
 if($saved.ivr.no_input_action -ne $action -or $saved.accounts[0].password -ne $state.accounts[0].password){throw 'Policy or existing credentials were not preserved'}
 $xml=[xml][IO.File]::ReadAllText((Join-Path $root 'conf/freeswitch.xml'))
 foreach($name in @('office_main','office_modem_after_greeting')){
  $menu=$xml.SelectSingleNode('//menu[@name="'+$name+'"]')
  if($menu.GetAttribute('exec-on-max-failures') -ne 'transfer 1001 XML office_lab'){throw 'Invalid input destination changed'}
  switch($action){
   transfer {if($menu.GetAttribute('max-timeouts') -ne '1' -or $menu.GetAttribute('exec-on-max-timeouts') -ne 'transfer 1002 XML office_lab'){throw 'Transfer must occur on first silence timeout'}}
   repeat {if($menu.GetAttribute('max-timeouts') -ne [string][int]::MaxValue -or $menu.HasAttribute('exec-on-max-timeouts')){throw 'Repeat must not silently transfer'}}
   legacy {if($menu.GetAttribute('max-timeouts') -ne '2' -or $menu.GetAttribute('exec-on-max-timeouts') -ne 'transfer 1001 XML office_lab'){throw 'Existing policy changed without saving'}}
  }
 }
}
$config.ivr.no_input_action='transfer';$config.ivr.no_input_number='9999'
$before=(Get-FileHash (Join-Path $root 'lab-state.json')).Hash
$rejected=$false;try{Import-PbxOfficeConfiguration $root $config $root}catch{$rejected=$true}
if(-not $rejected -or (Get-FileHash (Join-Path $root 'lab-state.json')).Hash -ne $before){throw 'Invalid destination was not rejected without mutation'}
Write-Output 'PASS: separate silence transfer/repeat, invalid-input handling, initial/local-greeting menus, legacy compatibility, destination validation and credential preservation.'
if($EngineDirectory){
 Add-Type -Path (Join-Path $PSScriptRoot 'PbxLab/tests/NativeSipSmoke.cs')
 $config.ivr.no_input_number='1002';$config.ivr.choices=@([pscustomobject]@{digit='1';number='1002'})
 foreach($action in @('transfer','repeat')){
  $config.ivr.no_input_action=$action;Import-PbxOfficeConfiguration $root $config $root;$state=Read-PbxLabState $root
  try{
   & (Join-Path $pbx 'Start-PbxLab.ps1') -LabRoot $root -EngineDirectory $EngineDirectory -NoBrowser -HideConsole
   [NativeSipSmoke]::RunNoInput($state.sip_port,$state.accounts[0].password,$state.accounts[1].password,($action -eq 'repeat'))
  }finally{& (Join-Path $pbx 'Stop-PbxLab.ps1') -LabRoot $root}
 }
}

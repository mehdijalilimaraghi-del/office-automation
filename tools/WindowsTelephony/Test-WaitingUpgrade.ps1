#requires -Version 5.1
param([string]$RuntimeDirectory)
$ErrorActionPreference='Stop'
if(-not $RuntimeDirectory){$RuntimeDirectory=$PSScriptRoot}
$module=if(Test-Path (Join-Path $RuntimeDirectory 'PbxLab.psm1')){Join-Path $RuntimeDirectory 'PbxLab.psm1'}else{Join-Path $RuntimeDirectory 'PbxLab/PbxLab.psm1'}
Import-Module $module -Force -DisableNameChecking
$root=Join-Path $env:TEMP ('office-waiting-upgrade-'+[guid]::NewGuid().ToString('N'))
$null=New-PbxLabProfile -Root $root -BindAddress '127.0.0.1' -SipPort 15660
$state=Read-PbxLabState $root
$state|Add-Member call_flow ([pscustomobject]@{audio=[pscustomobject]@{waiting='C:/private/waiting.wav'}}) -Force
$state|ConvertTo-Json -Depth 20|Set-Content (Join-Path $root 'lab-state.json') -Encoding UTF8
$path=Join-Path $root 'conf/freeswitch.xml'
$xml=[Xml.XmlDocument]::new();$xml.PreserveWhitespace=$true;$xml.XmlResolver=$null;$xml.Load($path)
$condition=$xml.SelectSingleNode('//extension[@name="known_extensions"]/condition')
$condition.SelectSingleNode('action[starts-with(@data,"transfer_ringback=")]').SetAttribute('data','transfer_ringback=C:/private/waiting.wav')
$fragment=$xml.CreateDocumentFragment();$fragment.InnerXml='<extension name="ring_group_3000"><condition field="destination_number" expression="^3000$"><action application="set" data="transfer_ringback=C:/private/waiting.wav"/></condition></extension>'
[void]$condition.ParentNode.ParentNode.AppendChild($fragment)
[void]$xml.DocumentElement.AppendChild($xml.CreateComment('preserve unrelated profile content'))
[IO.File]::WriteAllText($path,$xml.OuterXml,[Text.UTF8Encoding]::new($false))
$stateHash=(Get-FileHash (Join-Path $root 'lab-state.json')).Hash
Initialize-PbxHistoryConfiguration $root
$xml=[Xml.XmlDocument]::new();$xml.PreserveWhitespace=$true;$xml.XmlResolver=$null;$xml.Load($path)
foreach($condition in $xml.SelectNodes('//extension[@name="known_extensions" or starts-with(@name,"ring_group_")]/condition')){
 foreach($name in @('ringback','transfer_ringback','ignore_early_media')){
  $expected=$name+'='+$(if($name -eq 'ignore_early_media'){'true'}else{'C:/private/waiting.wav'})
  if(-not $condition.SelectSingleNode('action[@application="set" and @data="'+$expected+'"]')){throw ('Retained profile lacks '+$expected)}
 }
}
if((Get-FileHash (Join-Path $root 'lab-state.json')).Hash -ne $stateHash){throw 'Upgrade changed saved settings or credentials'}
if(-not $xml.SelectSingleNode('//comment()[.="preserve unrelated profile content"]')){throw 'Unrelated XML lost'}
$hash=(Get-FileHash $path).Hash
$count=@(Get-ChildItem (Join-Path $root 'conf') -Filter '*.before-history-*').Count
Initialize-PbxHistoryConfiguration $root
if((Get-FileHash $path).Hash -ne $hash -or @(Get-ChildItem (Join-Path $root 'conf') -Filter '*.before-history-*').Count -ne $count){throw 'Upgrade is not idempotent'}
Write-Output 'PASS: retained legacy waiting profile upgraded for personal/group routes; credentials/settings/unrelated XML preserved; repeated startup makes no changes. No modem opened.'
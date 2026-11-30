#requires -Version 5.1
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'PbxLab/PbxLab.psm1') -Force -DisableNameChecking
$root=Join-Path $env:TEMP ('office-profile-upgrade-'+[guid]::NewGuid().ToString('N'));$null=New-PbxLabProfile -Root $root -BindAddress '127.0.0.1';Set-PbxModemGateway -Root $root -Destination '1002'
$path=Join-Path $root 'conf/freeswitch.xml';$statePath=Join-Path $root 'lab-state.json';$credentials=(Get-FileHash $statePath -Algorithm SHA256).Hash
$xml=[xml][IO.File]::ReadAllText($path)
foreach($node in @($xml.SelectNodes('//configuration[@name="timezones.conf"] | //extension[@name="modem_caller_identity" or @name="modem_caller_name"]'))){[void]$node.ParentNode.RemoveChild($node)}
$custom=$xml.CreateElement('extension');$custom.SetAttribute('name','owner_custom_route');$custom.InnerXml='<condition field="destination_number" expression="^8888$"><action application="hangup"/></condition>';[void]$xml.SelectSingleNode('//context[@name="office_lab"]').AppendChild($custom);$xml.Save($path)
Initialize-PbxHistoryConfiguration -Root $root
$upgraded=[xml][IO.File]::ReadAllText($path)
if(-not $upgraded.SelectSingleNode('//extension[@name="owner_custom_route"]') -or -not $upgraded.SelectSingleNode('//configuration[@name="timezones.conf"]') -or -not $upgraded.SelectSingleNode('//extension[@name="modem_caller_identity"]')){throw 'Additive upgrade discarded a custom route or missed the new capability'}
if((Get-FileHash $statePath -Algorithm SHA256).Hash -ne $credentials){throw 'Additive upgrade changed existing credentials/state'}
$backups=@(Get-ChildItem -LiteralPath (Join-Path $root 'conf') -Filter '*.before-history-*')
if($backups.Count -ne 1){throw 'Original configuration was not backed up exactly once'}
Initialize-PbxHistoryConfiguration -Root $root
if(@(Get-ChildItem -LiteralPath (Join-Path $root 'conf') -Filter '*.before-history-*').Count -ne 1){throw 'Repeated startup rewrote already-upgraded configuration'}
Write-Output 'PASS: additive stopped-profile caller/timezone upgrade, preserved custom routes, unchanged credentials, backup and idempotent startup; no PBX or modem opened.'

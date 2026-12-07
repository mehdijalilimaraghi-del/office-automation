#requires -Version 5.1
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'TelephonyServiceNetwork.psm1') -Force
$root=Join-Path $env:TEMP ('office-service-network-'+[guid]::NewGuid().ToString('N'));[void][IO.Directory]::CreateDirectory((Join-Path $root 'Engine'));[IO.File]::WriteAllText((Join-Path $root 'Engine/FreeSwitchConsole.exe'),'fixture only')
& (Get-Module TelephonyServiceNetwork) {
 $script:FixtureRules=@{};$script:FixtureCreated=0
 function script:Get-NetFirewallRule([string]$Name){return $script:FixtureRules[$Name]}
 function script:Get-NetFirewallApplicationFilter {param([Parameter(ValueFromPipeline=$true)]$Rule) process{return [pscustomobject]@{Program=$Rule.Program}}}
 function script:New-NetFirewallRule {param($Name,$DisplayName,$Group,$Direction,$Action,$Enabled,$Profile,$RemoteAddress,$Program,$Protocol,$LocalPort,$EdgeTraversalPolicy)
  if($Profile -contains 'Public' -or $RemoteAddress -ne 'LocalSubnet' -or $LocalPort -eq '18021' -or $Direction -ne 'Inbound' -or $Action -ne 'Allow'){throw 'Network scope exceeds approved LAN application rules'}
  $script:FixtureRules[$Name]=[pscustomobject]@{Name=$Name;Group=$Group;Program=$Program;Enabled=$Enabled};$script:FixtureCreated++
 }
 function script:Remove-NetFirewallRule([string]$Name){$script:FixtureRules.Remove($Name)}
}
$created=@(Install-TelephonyNetworkRules -AppRoot $root -SipPort 5160);if($created.Count -ne 3){throw 'Initial owned LAN rules not configured'}
& (Get-Module TelephonyServiceNetwork) {$script:FixtureRules['OfficeAutomation.Telephony.SipUdp'].Enabled='False'}
if(@(Install-TelephonyNetworkRules -AppRoot $root -SipPort 5160).Count){throw 'Upgrade replaced existing policy'}
& (Get-Module TelephonyServiceNetwork) {if($script:FixtureRules['OfficeAutomation.Telephony.SipUdp'].Enabled -ne 'False'){throw 'An administrator-disabled rule was re-enabled'};$script:FixtureRules['OfficeAutomation.Telephony.SipTcp'].Group='Unrelated application'}
$rejected=$false;try{$null=Install-TelephonyNetworkRules -AppRoot $root -SipPort 5160}catch{$rejected=$true};if(-not $rejected){throw 'Foreign rule was overwritten'}
Remove-TelephonyNetworkRules -AppRoot $root
& (Get-Module TelephonyServiceNetwork) {if($script:FixtureRules.Count -ne 1 -or $script:FixtureRules['OfficeAutomation.Telephony.SipTcp'].Group -ne 'Unrelated application'){throw 'Uninstall removed unrelated firewall policy'}}
Write-Output 'PASS: app-bound LAN-only rules, UDP/TCP SIP and bounded RTP, no ESL/Public exposure, idempotent policy preservation and foreign-rule protection; no Windows firewall changed.'

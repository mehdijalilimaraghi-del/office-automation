#requires -Version 5.1
$ErrorActionPreference='Stop'
$script:FirewallGroup='OfficeAutomation.Telephony'
function Get-TelephonyNetworkRules([string]$AppRoot,[int]$SipPort){
 if($SipPort -lt 1024 -or $SipPort -gt 65535 -or $SipPort -eq 18021 -or ($SipPort -ge 17000 -and $SipPort -le 17199)){throw 'Invalid SIP firewall port.'}
 $program=Join-Path ([IO.Path]::GetFullPath($AppRoot)) 'Engine/FreeSwitchConsole.exe'
 if(-not (Test-Path -LiteralPath $program)){throw 'Telephony network executable is missing.'}
 return @(
  @{Name='OfficeAutomation.Telephony.SipUdp';Protocol='UDP';LocalPort=[string]$SipPort;Program=$program},
  @{Name='OfficeAutomation.Telephony.SipTcp';Protocol='TCP';LocalPort=[string]$SipPort;Program=$program},
  @{Name='OfficeAutomation.Telephony.Rtp';Protocol='UDP';LocalPort='17000-17199';Program=$program})
}
function Test-TelephonyOwnedRule($Rule,[string]$Program){
 if(-not $Rule -or $Rule.Group -ne $script:FirewallGroup){return $false}
 $application=$Rule|Get-NetFirewallApplicationFilter
 return $application.Program -eq $Program
}
function Install-TelephonyNetworkRules([string]$AppRoot,[int]$SipPort=5160){
 $plans=Get-TelephonyNetworkRules $AppRoot $SipPort;$missing=@();$created=[Collections.Generic.List[string]]::new()
 foreach($plan in $plans){$existing=Get-NetFirewallRule -Name $plan.Name -ErrorAction SilentlyContinue;if($existing){if(-not (Test-TelephonyOwnedRule $existing $plan.Program)){throw 'An unrelated firewall rule uses the telephony name; it was not changed.'}}else{$missing+=$plan}}
 try{
  foreach($plan in $missing){$null=New-NetFirewallRule -Name $plan.Name -DisplayName $plan.Name -Group $script:FirewallGroup -Direction Inbound -Action Allow -Enabled True -Profile Private,Domain -RemoteAddress LocalSubnet -Program $plan.Program -Protocol $plan.Protocol -LocalPort $plan.LocalPort -EdgeTraversalPolicy Block -ErrorAction Stop;$created.Add($plan.Name)}
  return @($created)
 }catch{
  foreach($name in $created){$existing=Get-NetFirewallRule -Name $name -ErrorAction SilentlyContinue;if(Test-TelephonyOwnedRule $existing $plans[0].Program){Remove-NetFirewallRule -Name $name -ErrorAction Stop}}
  throw
 }
}
function Remove-TelephonyNetworkRules([string]$AppRoot,[string[]]$Names=@('OfficeAutomation.Telephony.SipUdp','OfficeAutomation.Telephony.SipTcp','OfficeAutomation.Telephony.Rtp')){
 $program=Join-Path ([IO.Path]::GetFullPath($AppRoot)) 'Engine/FreeSwitchConsole.exe'
 foreach($name in $Names){if($name -notin @('OfficeAutomation.Telephony.SipUdp','OfficeAutomation.Telephony.SipTcp','OfficeAutomation.Telephony.Rtp')){throw 'Invalid owned firewall rule name.'};$existing=Get-NetFirewallRule -Name $name -ErrorAction SilentlyContinue;if(Test-TelephonyOwnedRule $existing $program){Remove-NetFirewallRule -Name $name -ErrorAction Stop}}
}
Export-ModuleMember -Function Install-TelephonyNetworkRules,Remove-TelephonyNetworkRules

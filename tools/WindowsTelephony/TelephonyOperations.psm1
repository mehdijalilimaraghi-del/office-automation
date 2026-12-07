#requires -Version 5.1
$ErrorActionPreference='Stop'
function Start-TelephonyDesktopOperation([string]$Action,[hashtable]$Parameters) {
 $pipeline=[PowerShell]::Create()
 [void]$pipeline.AddCommand((Join-Path $PSScriptRoot 'Invoke-TelephonyOperation.ps1'))
 [void]$pipeline.AddParameter('Action',$Action)
 foreach($key in $Parameters.Keys){if($null -ne $Parameters[$key]){[void]$pipeline.AddParameter($key,$Parameters[$key])}}
 try{$handle=$pipeline.BeginInvoke();return @{pipeline=$pipeline;handle=$handle;action=$Action}}catch{$pipeline.Dispose();throw}
}
function Receive-TelephonyDesktopOperation($Operation) {
 if(-not $Operation -or -not $Operation.handle.IsCompleted){return $null}
 try{
  $output=@($Operation.pipeline.EndInvoke($Operation.handle));$result=@($output|Where-Object {'success' -in $_.PSObject.Properties.Name})|Select-Object -Last 1
  if(-not $result){return [pscustomobject]@{success=$false;paired=$false;error_code='connection_failed';connection=$null;pbx=$null}}
  return $result
 }catch{return [pscustomobject]@{success=$false;paired=$false;error_code='connection_failed';connection=$null;pbx=$null}}
 finally{$Operation.pipeline.Dispose()}
}
Export-ModuleMember -Function Start-TelephonyDesktopOperation,Receive-TelephonyDesktopOperation

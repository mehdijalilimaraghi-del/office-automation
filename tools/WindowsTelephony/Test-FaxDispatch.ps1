#requires -Version 5.1
$ErrorActionPreference='Stop'
Add-Type -AssemblyName System.Drawing
Import-Module (Join-Path $PSScriptRoot 'PbxLab/PbxLab.psm1') -Force -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyFaxDispatch.psm1') -Force -DisableNameChecking
$root=Join-Path $env:TEMP ('office-fax-dispatch-'+[guid]::NewGuid().ToString('N'));$null=New-PbxLabProfile -Root $root -BindAddress '127.0.0.1'
$source=Join-Path $root 'test.png';$bitmap=[Drawing.Bitmap]::new(200,300);$graphics=[Drawing.Graphics]::FromImage($bitmap)
try{$graphics.Clear([Drawing.Color]::White);$graphics.FillRectangle([Drawing.Brushes]::Black,20,20,100,100);$bitmap.Save($source,[Drawing.Imaging.ImageFormat]::Png)}finally{$graphics.Dispose();$bitmap.Dispose()}
$global:FaxDispatchCheck=@{source=$source;hash=(Get-FileHash $source -Algorithm SHA256).Hash.ToLowerInvariant();calls=0;startCalls=0;completeCalls=0;binding=('b'*64);public=[guid]::NewGuid().ToString('D');claim=$null;attempt=$null;server='preparing';loseStart=$true}
& (Get-Module TelephonyFaxDispatch) {
 function script:Get-TelephonyConnectionBinding {param($DataRoot) return $global:FaxDispatchCheck.binding}
 function script:Invoke-TelephonyFaxJob {
  param($DataRoot,$Action,$JobId,$ClaimKey,$Body,$OutputPath)
  $test=$global:FaxDispatchCheck;$test.calls++
  if($Action -eq 'claim'){
   if($test.claim -and $test.claim -ne $ClaimKey){throw 'Claim changed after replay'};$test.claim=$ClaimKey
   return [pscustomobject]@{job=[pscustomobject]@{id=7;public_id=$test.public;subject='Private fax';destination_number='02112345678';status=$test.server;source_kind='png';source_sha256=$test.hash}}
  }
  if($Action -eq 'source'){Copy-Item -LiteralPath $test.source -Destination $OutputPath;return}
  if($Action -eq 'start'){
   if($test.attempt -and $test.attempt -ne $Body.attempt_id){throw 'Physical attempt changed after lost response'}
   $test.attempt=$Body.attempt_id;$test.startCalls++;$test.server='sending'
   if($test.loseStart){$test.loseStart=$false;throw 'simulated_response_loss'}
   return [pscustomobject]@{job=[pscustomobject]@{status='sending'}}
  }
  if($Action -eq 'complete'){$test.completeCalls++;return [pscustomobject]@{job=[pscustomobject]@{status='succeeded'}}}
  throw 'Unexpected fax request'
 }
}
$prepared=Receive-TelephonyFaxDispatch -LabRoot $root
if($prepared.status -ne 'prepared' -or -not $prepared.prepared_sha256){throw 'Source was not privately prepared'}
$failed=$false;try{Authorize-TelephonyFaxDispatch -LabRoot $root|Out-Null}catch{$failed=$true}
if(-not $failed -or (Read-TelephonyFaxDispatch -LabRoot $root).status -ne 'start_requested'){throw 'Lost acknowledgement did not retain the attempt'}
$null=Receive-TelephonyFaxDispatch -LabRoot $root
$authorized=Authorize-TelephonyFaxDispatch -LabRoot $root
if($authorized.status -ne 'authorized' -or $global:FaxDispatchCheck.startCalls -ne 2){throw 'Idempotent authorization retry failed'}
$dial=Enter-TelephonyFaxDispatch -LabRoot $root
if($dial.status -ne 'dialing'){throw 'Dial boundary not durable'}
$rejected=$false;try{Enter-TelephonyFaxDispatch -LabRoot $root|Out-Null}catch{$rejected=$true}
if(-not $rejected){throw 'A second physical attempt was allowed'}
$before=$global:FaxDispatchCheck.calls;$null=Receive-TelephonyFaxDispatch -LabRoot $root
if($global:FaxDispatchCheck.calls -ne ($before+1) -or $global:FaxDispatchCheck.startCalls -ne 2 -or (Read-TelephonyFaxDispatch -LabRoot $root).status -ne 'dialing'){throw 'Reconciliation changed the physical attempt or authorized a redial'}
$event=[pscustomobject]@{job_id=$global:FaxDispatchCheck.public};$ack=[pscustomobject]@{fax_id=42}
Complete-TelephonyFaxDispatch -LabRoot $root -Event $event -Acknowledgement $ack
Complete-TelephonyFaxDispatch -LabRoot $root -Event $event -Acknowledgement $ack
if((Read-TelephonyFaxDispatch -LabRoot $root) -or $global:FaxDispatchCheck.completeCalls -ne 2){throw 'Result replay or archival failed'}
$directory=Join-Path $root 'storage/fax-jobs';$archived=@(Get-ChildItem -LiteralPath $directory -Filter 'completed-*.json')
if($archived.Count -ne 1 -or -not(Test-Path -LiteralPath (Join-Path $directory '7/prepared.tif'))){throw 'Completion discarded the source or duplicated the archive'}
$before=$global:FaxDispatchCheck.calls
$local=New-TelephonyLocalFaxDispatch -LabRoot $root -Source $source -Number '02112345678' -Subject 'Local document'
if($local.origin -ne 'local' -or $local.binding -or $local.status -ne 'authorized'){throw 'Independent job acquired a server binding'}
$duplicate=$false;try{New-TelephonyLocalFaxDispatch -LabRoot $root -Source $source -Number '02112345678' -Subject 'Duplicate'|Out-Null}catch{$duplicate=$true}
if(-not $duplicate){throw 'Concurrent local queue entry was accepted'}
$null=Enter-TelephonyFaxDispatch -LabRoot $root
Complete-TelephonyLocalFaxDispatch -LabRoot $root -Event ([pscustomobject]@{job_id=$local.job.public_id;success=$true})
if((Read-TelephonyFaxDispatch -LabRoot $root) -or $global:FaxDispatchCheck.calls -ne $before){throw 'Independent dispatch used automation or failed to close'}
$review=New-TelephonyLocalFaxDispatch -LabRoot $root -Source $source -Number '02112345678' -Subject 'Uncertain local attempt';$null=Enter-TelephonyFaxDispatch -LabRoot $root
$rejected=$false;try{Close-TelephonyLocalFaxReview -LabRoot $root -AttemptId ([guid]::NewGuid())}catch{$rejected=$true}
if(-not $rejected -or -not(Read-TelephonyFaxDispatch -LabRoot $root)){throw 'Review closed a different physical attempt'}
Close-TelephonyLocalFaxReview -LabRoot $root -AttemptId ([guid]$review.attempt_id)
if((Read-TelephonyFaxDispatch -LabRoot $root) -or -not(Test-Path -LiteralPath (Join-Path $directory $review.prepared_file))){throw 'Explicit review did not preserve the prepared document'}
Write-Output 'PASS: private preparation, lost-response same-attempt retry, durable pre-dial boundary, restart/redial prevention, result replay and retained source; no modem or network.'

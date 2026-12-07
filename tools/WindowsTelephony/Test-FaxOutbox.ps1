#requires -Version 5.1
$ErrorActionPreference='Stop'
Add-Type -AssemblyName System.Drawing
Import-Module (Join-Path $PSScriptRoot 'PbxLab/PbxLab.psm1') -Force -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyFax.psm1') -Force -DisableNameChecking
$root=Join-Path $env:TEMP ('office-fax-outbox-'+[guid]::NewGuid().ToString('N'));$null=New-PbxLabProfile -Root $root -BindAddress '127.0.0.1'
$id=[guid]::NewGuid().ToString('D');$foreign=[guid]::NewGuid().ToString('D');$binding='b'*64;$now=[DateTimeOffset]::UtcNow.ToUnixTimeSeconds()
$bitmap=[Drawing.Bitmap]::new(1728,64,[Drawing.Imaging.PixelFormat]::Format1bppIndexed);$bitmap.SetResolution(204,196)
try{$bitmap.Save((Join-Path $root ('storage/fax-'+$id+'.tif')),[Drawing.Imaging.ImageFormat]::Tiff)}finally{$bitmap.Dispose()}
Copy-Item -LiteralPath (Join-Path $root ('storage/fax-'+$id+'.tif')) -Destination (Join-Path $root ('storage/fax-'+$foreign+'.tif'))
$logs=Join-Path $root 'log/cdr-csv';[void][IO.Directory]::CreateDirectory($logs)
$rows=[Collections.Generic.List[string]]::new()
foreach($entry in @(@($id,$binding),@($foreign,('c'*64)))){$parts=@($entry[0],('a'*64),'office_modem','','',($now-20),$now,'0','NORMAL_CLEARING','','','','','incoming','1','0','1','',$entry[1]);$rows.Add(($parts -join '|')+$(if($entry[0] -eq $id){'||NO_ANSWER'}else{''}))}
[IO.File]::WriteAllText((Join-Path $logs 'Master.csv'),(($rows -join "`n")+"`n"),[Text.Encoding]::ASCII)
$imported=Import-TelephonyFaxHistory -LabRoot $root;if($imported.imported -ne 2){throw 'Fax completion rows were not imported'}
$records=@(Get-TelephonyFaxHistory -LabRoot $root);if($records.Count -ne 2 -or $records[0].document_pages -ne 1){throw 'Durable fax facts or PDF pages missing'}
if((Import-TelephonyFaxHistory -LabRoot $root).imported -ne 0){throw 'Fax replay created duplicates'}
if(-not (Get-Acl -LiteralPath (Join-Path $root 'storage/faxes')).AreAccessRulesProtected){throw 'Fax files do not have private storage'}
$offline=Sync-TelephonyFaxHistory -LabRoot $root -ExpectedBinding $binding -Deliver {throw 'secretariat_unavailable'}
if($offline.failed -ne 1 -or $offline.delivered){throw 'Offline/missing Secretariat fax was acknowledged'}
$sent=Sync-TelephonyFaxHistory -LabRoot $root -ExpectedBinding $binding -Deliver {param($event,$Files)
 if($event.external_id -ne $id -or $Files.Count -ne 2 -or -not(Test-Path -LiteralPath $Files.original) -or -not(Test-Path -LiteralPath $Files.document)){throw 'Wrong receiver binding or documents submitted'}
 [pscustomobject]@{external_id=$event.external_id;fax_id=42;delivered=$true}
}
if($sent.delivered -ne 1 -or $sent.failed){throw 'Fax delivery retry failed'}
if((Sync-TelephonyFaxHistory -LabRoot $root -ExpectedBinding $binding -Deliver {throw 'duplicate delivery'}).delivered){throw 'Acknowledged fax resent'}
foreach($extension in @('.tif','.pdf','.json')){if(-not(Test-Path -LiteralPath (Join-Path $root ('storage/faxes/'+$id+$extension)))){throw 'Delivery removed local fax data'}}
if(Test-Path -LiteralPath (Join-Path $root ('storage/faxes/'+$foreign+'.json.delivered.json'))){throw 'Fax was uploaded to a different server/device binding'}
Write-Output 'PASS: private TIFF/PDF outbox, page projection, replay, offline/missing Secretariat retry, explicit acknowledgement, retained files and cross-connection withholding; no network or modem.'

#requires -Version 5.1
param([Parameter(Mandatory=$true)][string]$EngineDirectory)
$ErrorActionPreference='Stop'
Add-Type -AssemblyName System.Drawing
Import-Module (Join-Path $PSScriptRoot 'PbxLab/PbxLab.psm1') -Force -DisableNameChecking
$root=Join-Path $env:TEMP ('office-fax-engine-'+[guid]::NewGuid().ToString('N'))
$state=New-PbxLabProfile -Root $root -BindAddress '127.0.0.1' -SipPort 15660
$configuration=[pscustomobject]@{type='office_telephony_configuration';schema_version=1;extensions=@([pscustomobject]@{number='1001'},[pscustomobject]@{number='1002'});ivr=[pscustomobject]@{enabled=$false;timeout_seconds=8;retries=2;operator_number=$null;choices=@();audio_file=$null};fax=[pscustomobject]@{enabled=$true;number='9195';auto_detect=$false;ident='';header='Office Automation';max_seconds=60}}
Import-PbxOfficeConfiguration -Root $root -Configuration $configuration -SourceDirectory $root -Revision ('a'*64) -DeviceBinding ('b'*64)
$state=Read-PbxLabState $root
$source=Join-Path $root 'source.tif';$received=$null
$bitmap=[Drawing.Bitmap]::new(1728,400,[Drawing.Imaging.PixelFormat]::Format1bppIndexed);$bitmap.SetResolution(204,196)
try{
 $data=$bitmap.LockBits([Drawing.Rectangle]::new(0,0,1728,400),[Drawing.Imaging.ImageLockMode]::WriteOnly,[Drawing.Imaging.PixelFormat]::Format1bppIndexed)
 try{$pixels=[byte[]]::new($data.Stride*400);for($row=0;$row -lt 400;$row++){for($column=0;$column -lt 216;$column++){$pixels[$row*$data.Stride+$column]=if($row -gt 40 -and $row -lt 360 -and ($column%12) -lt 6){0}else{255}}};[Runtime.InteropServices.Marshal]::Copy($pixels,0,$data.Scan0,$pixels.Length)}finally{$bitmap.UnlockBits($data)}
 $codec=[Drawing.Imaging.ImageCodecInfo]::GetImageEncoders()|Where-Object MimeType -eq 'image/tiff';$options=[Drawing.Imaging.EncoderParameters]::new(1);$options.Param[0]=[Drawing.Imaging.EncoderParameter]::new([Drawing.Imaging.Encoder]::Compression,[long][Drawing.Imaging.EncoderValue]::CompressionCCITT4)
 try{$bitmap.Save($source,$codec,$options)}finally{$options.Dispose()}
}finally{$bitmap.Dispose()}
$xml=[Xml.XmlDocument]::new();$xml.Load((Join-Path $root 'conf/freeswitch.xml'))
$modules=$xml.SelectSingleNode('/document/section/configuration[@name="modules.conf"]/modules')
foreach($name in @('mod_loopback')){$element=$xml.CreateElement('load');$element.SetAttribute('module',$name);[void]$modules.AppendChild($element)}
$xml.SelectSingleNode('/document/section/configuration[@name="cdr_csv.conf"]/settings/param[@name="legs"]').SetAttribute('value','ab')
$xml.Save((Join-Path $root 'conf/freeswitch.xml'))
function Invoke-TestFaxApi([string]$Command){
 # This isolated test-only socket never touches a modem or accepts caller input.
 $client=[Net.Sockets.TcpClient]::new('127.0.0.1',$state.esl_port);$stream=$client.GetStream();$stream.ReadTimeout=5000;$stream.WriteTimeout=5000;$module=Get-Module PbxLab
 try{
  $null=& $module {param($Stream) Read-EslFrame $Stream} $stream
  $bytes=[Text.Encoding]::ASCII.GetBytes('auth '+$state.esl_secret+"`n`n");$stream.Write($bytes,0,$bytes.Length)
  $auth=& $module {param($Stream) Read-EslFrame $Stream} $stream;if($auth.headers['Reply-Text'] -ne '+OK accepted'){throw 'Test ESL authentication failed'}
  $bytes=[Text.Encoding]::UTF8.GetBytes($Command+"`n`n");$stream.Write($bytes,0,$bytes.Length)
  return & $module {param($Stream) Read-EslFrame $Stream} $stream
 }finally{$stream.Dispose();$client.Dispose()}
}
try{
 & (Join-Path $PSScriptRoot 'PbxLab/Start-PbxLab.ps1') -LabRoot $root -EngineDirectory $EngineDirectory -NoBrowser -HideConsole
 $id=[guid]::NewGuid().ToString('D')
 Copy-Item -LiteralPath $source -Destination (Join-Path $root ('storage/fax-'+$id+'.tif'))
 $command="bgapi originate {origination_uuid=$id,office_authenticated_extension=office_fax,office_configuration_revision="+('a'*64)+",office_device_binding="+('b'*64)+",office_fax_direction=outgoing,office_external_number=02112345678,absolute_codec_string=PCMU,loopback_bowout=false,loopback_bowout_on_execute=false,fax_enable_t38=false,fax_use_ecm=true,fax_disable_v17=true,fax_header=OfficeAutomationTest}loopback/9195/office_lab &txfax('"+$source.Replace('\','/')+"')"
 $reply=Invoke-TestFaxApi $command;if($reply.headers['Reply-Text'] -notlike '+OK*'){throw 'Native fax originate was rejected'}
 $watch=[Diagnostics.Stopwatch]::StartNew();$completed=$false
 while($watch.Elapsed.TotalSeconds -lt 90){Start-Sleep -Milliseconds 500;$exists=Invoke-TestFaxApi ('api uuid_exists '+$id);if($exists.body.Trim() -eq 'false' -and $watch.Elapsed.TotalSeconds -gt 2){$completed=$true;break}}
 if(-not $completed){$null=Invoke-TestFaxApi ('api uuid_kill '+$id);throw 'Native fax trial exceeded its deadline'}
 & (Join-Path $PSScriptRoot 'PbxLab/Stop-PbxLab.ps1') -LabRoot $root
 $received=@(Get-ChildItem -LiteralPath (Join-Path $root 'storage') -Filter 'fax-*.tif'|Where-Object Name -ne ('fax-'+$id+'.tif')|Select-Object -First 1).FullName
 if(-not $received){throw ('Native fax did not create a TIFF; private diagnostics: '+$root)}
 $image=[Drawing.Image]::FromFile($received)
 try{if($image.Width -ne 1728 -or $image.GetFrameCount([Drawing.Imaging.FrameDimension]::Page) -ne 1){throw 'Received fax dimensions/pages differ'}}finally{$image.Dispose()}
 $results=[IO.File]::ReadAllLines((Join-Path $root 'log/cdr-csv/Master.csv'))
 if(@($results|Where-Object {$_ -match '\|(incoming|outgoing)\|1\|0\|1\|'}).Count -lt 2){throw ('Native T.30 did not report success for both directions; private diagnostics: '+$root)}
 Import-Module (Join-Path $PSScriptRoot 'TelephonyFax.psm1') -DisableNameChecking
 $spooled=Import-TelephonyFaxHistory -LabRoot $root
 if($spooled.imported -lt 2 -or @(Get-TelephonyFaxHistory -LabRoot $root|Where-Object success -eq $true).Count -lt 2){throw 'Native fax files and facts did not enter the private durable inbox'}
 Write-Output 'PASS: bundled Windows fax engine sends/receives one bilevel TIFF over native audio loopback, with successful T.30 and one transferred page on both ends; no modem or external call.'
}finally{& (Join-Path $PSScriptRoot 'PbxLab/Stop-PbxLab.ps1') -LabRoot $root}

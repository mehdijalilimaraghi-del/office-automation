#requires -Version 5.1
param([Parameter(Mandatory=$true)][string]$EngineDirectory,[switch]$Independent,[switch]$WithExtension,[string]$ControlSource)
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'PbxLab/PbxLab.psm1') -Force -DisableNameChecking
Add-Type -AssemblyName System.Drawing
if(-not $ControlSource){$ControlSource=Join-Path $PSScriptRoot 'OutboundPbxControl.cs'}
Add-Type -Path @((Join-Path $PSScriptRoot 'VoiceDiagnostics.cs'),(Join-Path $PSScriptRoot 'LocalSipAudioEndpoint.cs'),$ControlSource,(Join-Path $PSScriptRoot 'FaxDocument.cs')) -ReferencedAssemblies System.Drawing,System.IO.Compression
$root=Join-Path $env:TEMP ('office-fax-gateway-'+[guid]::NewGuid().ToString('N'))
$null=New-PbxLabProfile -Root $root -BindAddress '127.0.0.1' -SipPort 15660
Set-PbxModemGateway -Root $root -Destination '1002'
$configuration=[pscustomobject]@{type='office_telephony_configuration';schema_version=1;extensions=@([pscustomobject]@{number='1001'},[pscustomobject]@{number='1002'});ivr=[pscustomobject]@{enabled=$false;timeout_seconds=8;retries=2;operator_number=$null;choices=@();audio_file=$null};fax=[pscustomobject]@{enabled=$true;number='9195';auto_detect=$false;ident='';header='Office Automation';max_seconds=90}}
Import-PbxOfficeConfiguration -Root $root -Configuration $configuration -SourceDirectory $root -Revision ('a'*64) -DeviceBinding ('b'*64)
$state=Read-PbxLabState $root
$jobs=Join-Path $root 'storage/fax-jobs';[void][IO.Directory]::CreateDirectory($jobs)
$image=Join-Path $jobs 'page.png';$source=Join-Path $jobs 'prepared.tif'
$bitmap=[Drawing.Bitmap]::new(864,400);$graphics=[Drawing.Graphics]::FromImage($bitmap)
try{$graphics.Clear([Drawing.Color]::White);$graphics.FillRectangle([Drawing.Brushes]::Black,100,100,500,80);$bitmap.Save($image,[Drawing.Imaging.ImageFormat]::Png)}finally{$graphics.Dispose();$bitmap.Dispose()}
$null=[OfficeAutomation.Telephony.FaxDocument]::ToTiff([string[]]@($image),$source)
$sender=$null;$receiver=$null
try{
 & (Join-Path $PSScriptRoot 'PbxLab/Start-PbxLab.ps1') -LabRoot $root -EngineDirectory $EngineDirectory -NoBrowser -HideConsole
 $control=[OfficeAutomation.Telephony.Bridge.OutboundPbxControl]::new($state.esl_port,$state.esl_secret,[string[]]@())
 $sip=[OfficeAutomation.Telephony.Bridge.LocalSipAudioEndpoint]::ForOutgoingGateway('127.0.0.1',$state.sip_port,$state.modem_gateway.password)
 $hash=(Get-FileHash $source -Algorithm SHA256).Hash.ToLowerInvariant()
 $sender=if($WithExtension){[OfficeAutomation.Telephony.Bridge.OutgoingFaxAudioEndpoint]::new($sip,$control,$root,$source,$hash,'02112345678',[guid]::NewGuid(),[guid]::NewGuid(),[bool]$Independent,'105#',1)}else{[OfficeAutomation.Telephony.Bridge.OutgoingFaxAudioEndpoint]::new($sip,$control,$root,$source,$hash,'02112345678',[guid]::NewGuid(),[guid]::NewGuid(),[bool]$Independent)}
 $sender.Open([Threading.CancellationToken]::None)
 $receiver=[OfficeAutomation.Telephony.Bridge.LocalSipAudioEndpoint]::new('127.0.0.1',$state.sip_port,'1001',$state.accounts[0].password,'9195')
 $receiver.Open([Threading.CancellationToken]::None)
 $sender.DialAccepted()
 $watch=[Diagnostics.Stopwatch]::StartNew();$frame=0
 while($watch.Elapsed.TotalSeconds -lt 90 -and -not $sender.Ended -and -not $receiver.Ended){
  if($watch.ElapsedMilliseconds -lt $frame*20){Start-Sleep -Milliseconds 1;continue}
  $receiver.ReceiveAudio($sender.TransmitAudio(160));$sender.ReceiveAudio($receiver.TransmitAudio(160));$frame++
 }
 if($watch.Elapsed.TotalSeconds -ge 90){throw 'Fax RTP exchange timed out'}
 $sender.Dispose();$sender=$null;$receiver.Dispose();$receiver=$null
 & (Join-Path $PSScriptRoot 'PbxLab/Stop-PbxLab.ps1') -LabRoot $root
 $rows=[IO.File]::ReadAllLines((Join-Path $root 'log/cdr-csv/Master.csv'))
 foreach($direction in @('incoming','outgoing')){if(-not @($rows|Where-Object {$_ -match ('\|'+$direction+'\|1\|0\|1\|')}).Count){throw ('Fax '+$direction+' failed; diagnostics: '+$root)}}
 if($Independent){$row=@($rows|Where-Object {$_ -match '\|outgoing\|1\|0\|1\|'})[0].Split('|');if($row[1] -or $row[18]){throw 'Independent fax retained an automation delivery scope'}}
 Write-Output ('PASS: prepared file hash, authenticated private sender, actual G.711 RTP fax send/receive and successful one-page T.30 in both directions. No modem or paid call. Diagnostics: '+$root)
}finally{
 if($sender){$sender.Dispose()};if($receiver){$receiver.Dispose()}
 if(Test-Path -LiteralPath (Join-Path $root 'lab-session.json')){& (Join-Path $PSScriptRoot 'PbxLab/Stop-PbxLab.ps1') -LabRoot $root}
}

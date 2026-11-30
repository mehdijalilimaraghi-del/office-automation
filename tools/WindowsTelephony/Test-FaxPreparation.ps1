#requires -Version 5.1
$ErrorActionPreference='Stop'
Add-Type -AssemblyName System.Drawing
Import-Module (Join-Path $PSScriptRoot 'FaxPreparation.psm1') -Force
Add-Type -Path (Join-Path $PSScriptRoot 'FaxDocument.cs') -ReferencedAssemblies System.Drawing,System.IO.Compression
$root=Join-Path $env:TEMP ('office-fax-preparation-'+[guid]::NewGuid().ToString('N'));[void][IO.Directory]::CreateDirectory($root)
$images=@()
foreach($index in 1..2){
 $path=Join-Path $root ('page-'+$index+'.png');$images+=$path
 $bitmap=[Drawing.Bitmap]::new(864,1100);$bitmap.SetResolution(100,100);$graphics=[Drawing.Graphics]::FromImage($bitmap)
 try{
  $graphics.Clear([Drawing.Color]::White)
  $font=[Drawing.Font]::new('Arial',32)
  try{$graphics.DrawString(('Fax preparation page '+$index),$font,[Drawing.Brushes]::Black,40,40)}finally{$font.Dispose()}
  $graphics.FillRectangle([Drawing.Brushes]::DarkBlue,50,200,500,100*$index)
  $bitmap.Save($path,[Drawing.Imaging.ImageFormat]::Png)
 }finally{$graphics.Dispose();$bitmap.Dispose()}
}
$tiff=Join-Path $root 'source.tif';$pdf=Join-Path $root 'source.pdf';$prepared=Join-Path $root 'prepared.tif';$preview=Join-Path $root 'prepared.pdf'
if([OfficeAutomation.Telephony.FaxDocument]::ToTiff([string[]]$images,$tiff) -ne 2){throw 'Multipage image preparation lost a page'}
$null=[OfficeAutomation.Telephony.FaxDocument]::ToPdf($tiff,$pdf)
$hash=(Get-FileHash $pdf -Algorithm SHA256).Hash
if((ConvertTo-TelephonyFaxTiff -Source $pdf -Destination $prepared -WorkingDirectory $root) -ne 2){throw 'Windows PDF preparation lost a page'}
if((Get-FileHash $pdf -Algorithm SHA256).Hash -ne $hash){throw 'Preparation modified its original document'}
if(@(Get-ChildItem -LiteralPath $root -Directory -Filter 'pdf-render-*').Count){throw 'Private PDF staging was not removed'}
$image=[Drawing.Image]::FromFile($prepared)
try{if($image.Width -ne 1728 -or $image.GetFrameCount([Drawing.Imaging.FrameDimension]::Page) -ne 2 -or $image.PixelFormat -ne [Drawing.Imaging.PixelFormat]::Format1bppIndexed){throw 'Fax output is not compatible multipage bilevel TIFF'}}finally{$image.Dispose()}
$rejected=$false;try{ConvertTo-TelephonyFaxTiff -Source $pdf -Destination $prepared -WorkingDirectory $root|Out-Null}catch{$rejected=$true}
if(-not $rejected){throw 'Preparation overwrote an existing fax'}
$null=[OfficeAutomation.Telephony.FaxDocument]::ToPdf($prepared,$preview)
Write-Output ('PASS: Windows PDF rendering, two-page bilevel TIFF preparation, original preservation, overwrite rejection and staging cleanup. Preview: '+$preview)

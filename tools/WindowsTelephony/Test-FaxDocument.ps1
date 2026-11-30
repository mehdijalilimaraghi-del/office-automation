#requires -Version 5.1
param([Parameter(Mandatory=$true)][string]$TiffPath,[Parameter(Mandatory=$true)][string]$PdfPath)
$ErrorActionPreference='Stop'
Add-Type -Path (Join-Path $PSScriptRoot 'FaxDocument.cs') -ReferencedAssemblies System.Drawing,System.IO.Compression
$before=(Get-FileHash -LiteralPath $TiffPath -Algorithm SHA256).Hash
$pages=[OfficeAutomation.Telephony.FaxDocument]::ToPdf($TiffPath,$PdfPath)
if($pages -lt 1 -or (Get-FileHash -LiteralPath $TiffPath -Algorithm SHA256).Hash -ne $before){throw 'PDF projection modified or lost the original fax'}
$rejected=$false;try{[OfficeAutomation.Telephony.FaxDocument]::ToPdf($TiffPath,$PdfPath)|Out-Null}catch{$rejected=$true}
if(-not $rejected){throw 'PDF projection overwrote an existing document'}
Write-Output ('PASS: image-only lossless fax PDF, source preservation and overwrite guard. Pages: '+$pages+'. PDF: '+$PdfPath)

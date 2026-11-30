#requires -Version 5.1
$ErrorActionPreference='Stop'
function Wait-FaxWindowsOperation($Operation,[Type]$ResultType){
 Add-Type -AssemblyName System.Runtime.WindowsRuntime
 if($ResultType){
  $method=[System.WindowsRuntimeSystemExtensions].GetMethods()|Where-Object {$_.Name -eq 'AsTask' -and $_.IsGenericMethod -and $_.GetGenericArguments().Count -eq 1 -and $_.GetParameters().Count -eq 1}|Select-Object -First 1
  $task=$method.MakeGenericMethod($ResultType).Invoke($null,@($Operation))
 }else{
  $method=[System.WindowsRuntimeSystemExtensions].GetMethods()|Where-Object {$_.Name -eq 'AsTask' -and -not $_.IsGenericMethod -and $_.GetParameters().Count -eq 1 -and $_.GetParameters()[0].ParameterType.Name -eq 'IAsyncAction'}|Select-Object -First 1
  $task=$method.Invoke($null,@($Operation))
 }
 if(-not $task.Wait(60000)){try{$Operation.Cancel()}catch{};throw 'fax_pdf_render_timeout'}
 return $task.GetAwaiter().GetResult()
}
function ConvertTo-TelephonyFaxTiff {
 [CmdletBinding()]param([Parameter(Mandatory=$true)][string]$Source,[Parameter(Mandatory=$true)][string]$Destination,[Parameter(Mandatory=$true)][string]$WorkingDirectory)
 $sourcePath=[IO.Path]::GetFullPath($Source);$working=[IO.Path]::GetFullPath($WorkingDirectory)
 if(-not(Test-Path -LiteralPath $sourcePath) -or (Get-Item -LiteralPath $sourcePath).Length -gt 20MB){throw 'fax_source_invalid'}
 if(-not ('OfficeAutomation.Telephony.FaxDocument' -as [type])){Add-Type -Path (Join-Path $PSScriptRoot 'FaxDocument.cs') -ReferencedAssemblies System.Drawing,System.IO.Compression}
 $images=[Collections.Generic.List[string]]::new();$generated=[Collections.Generic.List[string]]::new();$stage=$null
 try{
  if([IO.Path]::GetExtension($sourcePath).ToLowerInvariant() -eq '.pdf'){
   Add-Type -AssemblyName System.Runtime.WindowsRuntime
   $storageType=[Windows.Storage.StorageFile,Windows.Storage,ContentType=WindowsRuntime];$pdfType=[Windows.Data.Pdf.PdfDocument,Windows.Data.Pdf,ContentType=WindowsRuntime]
   $file=Wait-FaxWindowsOperation ($storageType::GetFileFromPathAsync($sourcePath)) $storageType
   $document=Wait-FaxWindowsOperation ($pdfType::LoadFromFileAsync($file)) $pdfType
   if($document.PageCount -lt 1 -or $document.PageCount -gt 100){throw 'fax_page_limit'}
   $stage=Join-Path $working ('pdf-render-'+[guid]::NewGuid().ToString('N'));[void][IO.Directory]::CreateDirectory($stage)
   for($index=0;$index -lt $document.PageCount;$index++){
    $page=$document.GetPage([uint32]$index);$memory=[Windows.Storage.Streams.InMemoryRandomAccessStream,Windows.Storage.Streams,ContentType=WindowsRuntime]::new()
    try{
     $height=[Math]::Ceiling(1728.0*$page.Size.Height/$page.Size.Width)
     if([double]::IsNaN($height) -or [double]::IsInfinity($height) -or $height -lt 1 -or $height -gt 20000){throw 'fax_image_page_shape'}
     $options=[Windows.Data.Pdf.PdfPageRenderOptions,Windows.Data.Pdf,ContentType=WindowsRuntime]::new();$options.DestinationWidth=1728;$options.DestinationHeight=[uint32]$height
     $null=Wait-FaxWindowsOperation ($page.RenderToStreamAsync($memory,$options)) $null
     $memory.Seek([uint64]0);$input=[IO.WindowsRuntimeStreamExtensions]::AsStreamForRead($memory)
     $path=Join-Path $stage ('page-'+$index.ToString('D3')+'.png');$generated.Add($path)
     $output=[IO.File]::Open($path,[IO.FileMode]::CreateNew,[IO.FileAccess]::Write,[IO.FileShare]::None)
     try{$input.CopyTo($output)}finally{$output.Dispose();$input.Dispose()}
     $images.Add($path)
    }finally{$memory.Dispose();$page.Dispose()}
   }
  }else{$images.Add($sourcePath)}
  return [OfficeAutomation.Telephony.FaxDocument]::ToTiff($images.ToArray(),$Destination)
 }finally{
  foreach($path in $generated){$resolved=[IO.Path]::GetFullPath($path);if($stage -and $resolved.StartsWith(([IO.Path]::GetFullPath($stage).TrimEnd('\')+'\'),[StringComparison]::OrdinalIgnoreCase) -and (Test-Path -LiteralPath $resolved)){Remove-Item -LiteralPath $resolved -Force}}
  if($stage -and [IO.Path]::GetFullPath($stage).StartsWith(($working.TrimEnd('\')+'\pdf-render-'),[StringComparison]::OrdinalIgnoreCase) -and (Test-Path -LiteralPath $stage)){Remove-Item -LiteralPath $stage -ErrorAction SilentlyContinue}
 }
}
Export-ModuleMember -Function ConvertTo-TelephonyFaxTiff

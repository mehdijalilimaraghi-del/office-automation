#requires -Version 5.1
param([Parameter(Mandatory)][string]$Destination)
$ErrorActionPreference='Stop'
$manifest=Get-Content (Join-Path $PSScriptRoot 'dependencies.lock.json') -Raw|ConvertFrom-Json
$root=[IO.Path]::GetFullPath($Destination)
[IO.Directory]::CreateDirectory($root)|Out-Null
foreach($item in $manifest.files){
 if($item.name -notmatch '\A[a-zA-Z0-9_.-]+\z' -or $item.sha256 -notmatch '\A[a-f0-9]{64}\z'){throw 'Invalid prerequisite lock entry.'}
 $uri=[Uri]$item.url;if($uri.Scheme -ne 'https' -or $uri.Host -notin @('windows.php.net','github.com','download.microsoft.com','go.microsoft.com','aka.ms')){throw 'Untrusted prerequisite source.'}
 $file=Join-Path $root $item.name
 if(-not(Test-Path -LiteralPath $file)){
  $temp=$file+'.download-'+[guid]::NewGuid().ToString('N')
  try{
   [Net.ServicePointManager]::SecurityProtocol=[Net.ServicePointManager]::SecurityProtocol -bor [Net.SecurityProtocolType]::Tls12
   Invoke-WebRequest -Uri $item.url -OutFile $temp -UseBasicParsing -TimeoutSec 180
   if((Get-FileHash -LiteralPath $temp).Hash.ToLowerInvariant() -ne $item.sha256){throw 'Prerequisite download hash mismatch; lock updates require review.'}
   [IO.File]::Move($temp,$file)
  }finally{if(Test-Path -LiteralPath $temp){[IO.File]::Delete($temp)}}
 }
 if((Get-FileHash -LiteralPath $file).Hash.ToLowerInvariant() -ne $item.sha256){throw ('Prerequisite integrity failure: '+$item.name)}
 if($item.name -match '\.(exe|msi)$'){$signature=Get-AuthenticodeSignature -LiteralPath $file;if($signature.Status -ne 'Valid' -or $signature.SignerCertificate.Subject -ne $item.publisher){throw 'Prerequisite publisher verification failed.'}}
 Write-Output ('Verified: '+$item.name)
}
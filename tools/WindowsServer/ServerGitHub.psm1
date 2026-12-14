#requires -Version 5.1
function Get-ServerReleaseAsset([object]$Release,[string]$Repository){
 if($Repository -notmatch '\A[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+\z'){throw 'Invalid GitHub repository.'}
 if($Release.draft -or $Release.prerelease){throw 'Only published stable releases are accepted.'}
 $assets=@($Release.assets|Where-Object {$_.name -eq 'OfficeAutomation-Server-Setup.exe'})
 if($assets.Count -ne 1){throw 'Exactly one server installer asset is required.'}
 $asset=$assets[0]
 if($asset.digest -notmatch '\Asha256:[a-f0-9]{64}\z'){throw 'GitHub SHA256 digest is required.'}
 $uri=[Uri]$asset.url
 if($uri.Scheme -ne 'https' -or $uri.Host -ne 'api.github.com' -or -not $uri.AbsolutePath.StartsWith('/repos/'+$Repository+'/releases/assets/',[StringComparison]::Ordinal) -or $uri.UserInfo -or $uri.Query){throw 'Unexpected GitHub asset origin.'}
 if([long]$asset.size -lt 1024 -or [long]$asset.size -gt 1073741824){throw 'Unexpected installer size.'}
 return $asset
}
function Save-ServerGitHubAsset([object]$Asset,[string]$Repository,[string]$Destination,[string]$Token){
 Add-Type -AssemblyName System.Net.Http
 $validated=Get-ServerReleaseAsset ([pscustomobject]@{draft=$false;prerelease=$false;assets=@($Asset)}) $Repository
 if(Test-Path -LiteralPath $Destination){throw 'Download destination already exists.'}
 $handler=[Net.Http.HttpClientHandler]::new();$handler.AllowAutoRedirect=$false
 $client=[Net.Http.HttpClient]::new($handler);$client.Timeout=[TimeSpan]::FromMinutes(15)
 $uri=[Uri]$validated.url;$response=$null;$created=$false
 try{
  for($i=0;$i -lt 6;$i++){
   if($uri.Scheme -ne 'https' -or $uri.UserInfo -or $uri.Host -notin @('api.github.com','github.com','release-assets.githubusercontent.com','objects.githubusercontent.com')){throw 'Untrusted asset redirect.'}
   $request=[Net.Http.HttpRequestMessage]::new([Net.Http.HttpMethod]::Get,$uri)
   $request.Headers.Add('User-Agent','OfficeAutomation-Server');$request.Headers.Add('Accept','application/octet-stream')
   if($Token -and $uri.Host -eq 'api.github.com'){$request.Headers.Authorization=[Net.Http.Headers.AuthenticationHeaderValue]::new('Bearer',$Token)}
   try{$response=$client.SendAsync($request,[Net.Http.HttpCompletionOption]::ResponseHeadersRead).GetAwaiter().GetResult()}finally{$request.Dispose()}
   $status=[int]$response.StatusCode
   if($status -ge 300 -and $status -lt 400){$next=$response.Headers.Location;if(-not $next){throw 'Missing asset redirect.'};$uri=[Uri]::new($uri,$next);$response.Dispose();$response=$null;continue}
   [void]$response.EnsureSuccessStatusCode();break
  }
  if(-not $response -or [int]$response.StatusCode -ge 300){throw 'GitHub redirect limit exceeded.'}
  $input=$response.Content.ReadAsStreamAsync().GetAwaiter().GetResult()
  $output=[IO.File]::Open($Destination,[IO.FileMode]::CreateNew,[IO.FileAccess]::Write,[IO.FileShare]::None);$created=$true
  try{$buffer=New-Object byte[] 65536;$total=0L;while(($count=$input.Read($buffer,0,$buffer.Length)) -gt 0){$total+=$count;if($total -gt [long]$validated.size){throw 'Asset exceeds expected size.'};$output.Write($buffer,0,$count)};if($total -ne [long]$validated.size){throw 'Incomplete asset download.'}}finally{$output.Dispose();$input.Dispose()}
  if(('sha256:'+(Get-FileHash -LiteralPath $Destination).Hash.ToLowerInvariant()) -ne $validated.digest){throw 'Installer digest mismatch.'}
  $version=[Diagnostics.FileVersionInfo]::GetVersionInfo($Destination)
  if($version.ProductName -ne 'Office Automation Server'){throw 'Downloaded file is not the server installer.'}
  return $Destination
 }catch{if($created -and (Test-Path -LiteralPath $Destination)){[IO.File]::Delete($Destination)};throw 'Server update download failed validation; no installation was started.'}finally{if($response){$response.Dispose()};$client.Dispose();$handler.Dispose()}
}
Export-ModuleMember -Function Get-ServerReleaseAsset,Save-ServerGitHubAsset
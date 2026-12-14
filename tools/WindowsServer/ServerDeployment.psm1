#requires -Version 5.1
Set-StrictMode -Version Latest
function Assert-ServerPath([string]$Path) {
 if([string]::IsNullOrWhiteSpace($Path) -or $Path.StartsWith('\\') -or -not [IO.Path]::IsPathRooted($Path) -or $Path -match '["\r\n\x00]'){throw 'Choose a dedicated local absolute folder.'}
 $full=[IO.Path]::GetFullPath($Path).TrimEnd('\')
 if($full -eq [IO.Path]::GetPathRoot($full).TrimEnd('\')){throw 'Drive root is not an installation folder.'}
 foreach($reserved in @($env:WINDIR,$env:ProgramFiles,${env:ProgramFiles(x86)},$env:ProgramData,$env:USERPROFILE)){
  if(-not $reserved){continue};$r=[IO.Path]::GetFullPath($reserved).TrimEnd('\')
  if($r -eq $full -or $r.StartsWith($full+'\',[StringComparison]::OrdinalIgnoreCase) -or ($r -eq $env:WINDIR -and $full.StartsWith($r+'\',[StringComparison]::OrdinalIgnoreCase))){throw 'Use a dedicated application folder, outside Windows.'}
 }
 $cursor=$full
 while($cursor){if(Test-Path -LiteralPath $cursor){if(([IO.File]::GetAttributes($cursor) -band [IO.FileAttributes]::ReparsePoint) -ne 0){throw 'Redirected installation paths are refused.'}};$parent=[IO.Path]::GetDirectoryName($cursor);if($parent -eq $cursor){break};$cursor=$parent}
 return $full
}
function Protect-ServerDirectory([string]$Path,[string[]]$Readers=@()) {
 [IO.Directory]::CreateDirectory($Path)|Out-Null
 $acl=(Get-Item -LiteralPath $Path).GetAccessControl([Security.AccessControl.AccessControlSections]::Access)
 $acl.SetAccessRuleProtection($true,$false)
 foreach($rule in @($acl.Access)){[void]$acl.RemoveAccessRuleSpecific($rule)}
 foreach($sid in @('S-1-5-18','S-1-5-32-544')){$acl.AddAccessRule([Security.AccessControl.FileSystemAccessRule]::new([Security.Principal.SecurityIdentifier]::new($sid),'FullControl','ContainerInherit,ObjectInherit','None','Allow'))}
 foreach($reader in $Readers){$acl.AddAccessRule([Security.AccessControl.FileSystemAccessRule]::new($reader,'ReadAndExecute','ContainerInherit,ObjectInherit','None','Allow'))}
 (Get-Item -LiteralPath $Path).SetAccessControl($acl)
}
function ConvertTo-ServerEnvValue([string]$Value) {
 if($Value -match '[\r\n\x00]'){throw 'Environment values must be single-line.'}
 return '"'+$Value.Replace('\','\\').Replace('"','\"').Replace('$','\$')+'"'
}
function Set-ServerEnvValues([string]$Text,[Collections.IDictionary]$Values) {
 foreach($key in $Values.Keys){
  if($key -notmatch '\A[A-Z][A-Z0-9_]*\z'){throw 'Invalid environment key.'}
  $pattern='(?m)^'+[regex]::Escape($key)+'=[^\r\n]*'
  if([regex]::Matches($Text,$pattern).Count -gt 1){throw ('Duplicate canonical environment setting: '+$key)}
  $line=$key+'='+(ConvertTo-ServerEnvValue ([string]$Values[$key]))
  if([regex]::IsMatch($Text,$pattern)){$Text=[regex]::Replace($Text,$pattern,[Text.RegularExpressions.MatchEvaluator]{param($m)$line}.GetNewClosure())}else{$Text=$Text.TrimEnd("`r","`n")+"`r`n"+$line+"`r`n"}
 }
 return $Text
}
function Get-ServerPackage([string]$Directory) {
 $file=Join-Path $Directory 'server-package.json'
 $package=[IO.File]::ReadAllText($file)|ConvertFrom-Json
 if($package.schema_version -ne 1 -or $package.source_commit -notmatch '\A[a-f0-9]{40}\z' -or $package.product -ne 'OfficeAutomation.Server'){throw 'Invalid server package identity.'}
 $prefix=[IO.Path]::GetFullPath($Directory).TrimEnd('\')+'\'
 $seen=@{}
 foreach($item in $package.files){
  $relative=[string]$item.path
  if($relative -match '(^|/)\.env(?:$|\.)' -or $relative -match '(^|/)(node_modules|\.git)(/|$)' -or $relative.Contains(':') -or $relative.Contains('\') -or $relative.StartsWith('/')){throw 'Forbidden package path.'}
  $path=[IO.Path]::GetFullPath((Join-Path $Directory $relative))
  if(-not $path.StartsWith($prefix,[StringComparison]::OrdinalIgnoreCase) -or $seen.ContainsKey($path)){throw 'Invalid or duplicate package path.'}
  $seen[$path]=$true
  if($item.sha256 -notmatch '\A[a-f0-9]{64}\z' -or -not(Test-Path -LiteralPath $path -PathType Leaf) -or (Get-FileHash -LiteralPath $path -Algorithm SHA256).Hash.ToLowerInvariant() -ne $item.sha256){throw ('Package integrity failed: '+$relative)}
 }
 foreach($entry in Get-ChildItem -LiteralPath $Directory -Recurse -Force){
  if(($entry.Attributes -band [IO.FileAttributes]::ReparsePoint) -ne 0){throw 'Redirected package entry.'}
  if(-not $entry.PSIsContainer -and $entry.FullName -ne $file -and -not $seen.ContainsKey($entry.FullName)){throw 'Unlisted package file.'}
 }
 foreach($required in @('Application/artisan','Application/vendor/autoload.php','Application/public/build/manifest.json','Runtime/php/php.exe','Runtime/php/php-cgi.exe','ServerDatabase.php')){if(-not $seen.ContainsKey([IO.Path]::GetFullPath((Join-Path $Directory $required)))){throw ('Incomplete package: '+$required)}}
 return $package
}
function Invoke-ServerPhp([string]$Php,[string]$Script,[string[]]$Arguments=@(),[string]$InputJson,[string]$WorkingDirectory) {
 $info=New-Object Diagnostics.ProcessStartInfo
 $info.FileName=$Php;$info.UseShellExecute=$false;$info.CreateNoWindow=$true;$info.RedirectStandardOutput=$true;$info.RedirectStandardError=$true
 $info.StandardOutputEncoding=[Text.UTF8Encoding]::new($false);$info.StandardErrorEncoding=[Text.UTF8Encoding]::new($false)
 $parts=@($Script)+$Arguments
 foreach($part in $parts){if($part -match '["\r\n\x00]' -or $part.EndsWith('\')){throw 'Invalid PHP process argument.'}}
 $info.Arguments=($parts|ForEach-Object {'"'+$_+'"'}) -join ' '
 if($WorkingDirectory){$info.WorkingDirectory=$WorkingDirectory}
 if($null -ne $InputJson){$info.RedirectStandardInput=$true}
 $process=New-Object Diagnostics.Process;$process.StartInfo=$info
 try{
  [void]$process.Start();$out=$process.StandardOutput.ReadToEndAsync();$err=$process.StandardError.ReadToEndAsync()
  if($null -ne $InputJson){$inputBytes=[Text.Encoding]::UTF8.GetBytes($InputJson);try{$process.StandardInput.BaseStream.Write($inputBytes,0,$inputBytes.Length);$process.StandardInput.BaseStream.Flush();$process.StandardInput.BaseStream.Close()}finally{[Array]::Clear($inputBytes,0,$inputBytes.Length)}}
  if(-not $process.WaitForExit(900000)){try{$process.Kill()}catch{};throw 'PHP operation timed out; inspect protected installation status before retrying.'}
  $stdout=$out.GetAwaiter().GetResult();$stderr=$err.GetAwaiter().GetResult()
  if($process.ExitCode -ne 0){throw ('PHP operation failed ('+[IO.Path]::GetFileName($Script)+', exit '+$process.ExitCode+'). No private process output is printed.')}
  return $stdout
 }finally{$process.Dispose()}
}
function Invoke-ServerDatabase([string]$Php,[string]$Helper,[Collections.IDictionary]$Configuration,[string]$Mode) {
 $request=@{};foreach($key in $Configuration.Keys){$request[$key]=$Configuration[$key]};$request.mode=$Mode
 $raw=Invoke-ServerPhp -Php $Php -Script $Helper -InputJson ($request|ConvertTo-Json -Depth 8 -Compress)
 $result=$raw|ConvertFrom-Json
 if(-not $result.ok){throw ('Database operation refused: '+$result.code)}
 return $result
}
function Save-ServerSharedBackup([string]$Source,[string]$Destination) {
 if(Test-Path -LiteralPath $Destination){throw 'Backup destination already exists.'}
 $files=@(Get-ChildItem -LiteralPath $Source -Recurse -Force)
 foreach($entry in $files){if(($entry.Attributes -band [IO.FileAttributes]::ReparsePoint) -ne 0){throw 'Shared backup refuses redirected entries.'}}
 Copy-Item -LiteralPath $Source -Destination $Destination -Recurse -Force
 foreach($file in $files|Where-Object {-not $_.PSIsContainer}){
  $relative=$file.FullName.Substring([IO.Path]::GetFullPath($Source).TrimEnd('\').Length+1);$target=Join-Path $Destination $relative
  if(-not(Test-Path -LiteralPath $target -PathType Leaf) -or (Get-FileHash -LiteralPath $file.FullName).Hash -ne (Get-FileHash -LiteralPath $target).Hash){throw 'Shared backup readback verification failed.'}
 }
 return $Destination
}
function Set-ServerPendingEnvironment([string]$Text,[Collections.IDictionary]$Configuration) {
 $keys=[regex]::Matches($Text,'(?m)^APP_KEY=[^\r\n]+')
 if($keys.Count -ne 1){throw 'Pending setup must retain exactly one original APP_KEY.'}
 $original=$keys[0].Value
 $values=[ordered]@{APP_URL=$Configuration.url;DB_HOST=$Configuration.db_host;DB_PORT=$Configuration.db_port;DB_DATABASE=$Configuration.db_database;DB_USERNAME=$Configuration.db_user;DB_PASSWORD=$Configuration.db_password;DB_TRUST_SERVER_CERTIFICATE=([string][bool]$Configuration.trust_sql_certificate).ToLowerInvariant()}
 if($Configuration.integrated){$values.DB_USERNAME='';$values.DB_PASSWORD=''}
 $updated=Set-ServerEnvValues $Text $values
 if($Configuration.integrated){$updated=$updated.Replace('DB_USERNAME=""','DB_USERNAME=null').Replace('DB_PASSWORD=""','DB_PASSWORD=null')}
 if([regex]::Match($updated,'(?m)^APP_KEY=[^\r\n]+').Value -ne $original){throw 'Pending setup key preservation failed.'}
 return $updated
}
Export-ModuleMember -Function *-Server*
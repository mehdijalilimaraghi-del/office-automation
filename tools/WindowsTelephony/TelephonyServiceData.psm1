#requires -Version 5.1
$ErrorActionPreference='Stop'
function Assert-TelephonyServicePath([string]$Path){
 $full=[IO.Path]::GetFullPath($Path);if($full.StartsWith('\\')){throw 'service_requires_local_storage'}
 for($part=$full;$part;$part=[IO.Path]::GetDirectoryName($part)){if((Test-Path -LiteralPath $part) -and (([IO.File]::GetAttributes($part) -band [IO.FileAttributes]::ReparsePoint) -ne 0)){throw 'service_storage_redirected'}}
 return $full
}
function Set-TelephonyServiceAcl([string]$Root,[string]$OwnerSid,[string]$ServiceSid){
 $null=Assert-TelephonyServicePath $Root
 [void][IO.Directory]::CreateDirectory($Root)
 $acl=[Security.AccessControl.DirectorySecurity]::new();$owner=[Security.Principal.SecurityIdentifier]::new($OwnerSid);$acl.SetOwner($owner);$acl.SetAccessRuleProtection($true,$false)
 foreach($id in @($OwnerSid,$ServiceSid,'S-1-5-18','S-1-5-32-544')|Select-Object -Unique){$acl.AddAccessRule([Security.AccessControl.FileSystemAccessRule]::new([Security.Principal.SecurityIdentifier]::new($id),'FullControl','ContainerInherit,ObjectInherit','None','Allow'))}
 Set-Acl -LiteralPath $Root -AclObject $acl
}
function Copy-TelephonyServiceData([string]$Source,[string]$Destination,[string[]]$Skip=@()){
 $Source=Assert-TelephonyServicePath $Source;$Destination=Assert-TelephonyServicePath $Destination
 if(-not (Test-Path -LiteralPath $Source)){[void][IO.Directory]::CreateDirectory($Destination);return}
 $queue=[Collections.Generic.Queue[string]]::new();$queue.Enqueue($Source)
 while($queue.Count){$folder=$queue.Dequeue();$relative=$folder.Substring($Source.Length).TrimStart('\');$target=Join-Path $Destination $relative;[void][IO.Directory]::CreateDirectory($target)
  foreach($entry in [IO.Directory]::GetFileSystemEntries($folder)){
   if($folder -eq $Source -and [IO.Path]::GetFileName($entry) -in $Skip){continue}
   $attributes=[IO.File]::GetAttributes($entry);if(($attributes -band [IO.FileAttributes]::ReparsePoint) -ne 0){throw 'service_source_redirected'}
   if(($attributes -band [IO.FileAttributes]::Directory) -ne 0){$queue.Enqueue($entry)}else{[IO.File]::Copy($entry,(Join-Path $target ([IO.Path]::GetFileName($entry))),$false)}
  }
 }
}
function Convert-TelephonyServicePaths($Value,[hashtable]$Mappings){
 if($Value -is [string]){
  if($Value -notmatch '^[A-Za-z]:[\\/]'){return $Value}
  $candidate=[IO.Path]::GetFullPath($Value.Replace('/','\'))
  foreach($source in $Mappings.Keys){$prefix=[IO.Path]::GetFullPath($source.Replace('/','\')).TrimEnd('\');$target=[IO.Path]::GetFullPath($Mappings[$source])
   if($candidate -eq $prefix){return $target}
   if($candidate.StartsWith(($prefix+'\'),[StringComparison]::OrdinalIgnoreCase)){return $target+$candidate.Substring($prefix.Length)}
  }
  return $Value
 }
 if($Value -is [pscustomobject]){foreach($property in $Value.PSObject.Properties){$property.Value=Convert-TelephonyServicePaths $property.Value $Mappings};return $Value}
 if($Value -is [array]){return ,@($Value|ForEach-Object {Convert-TelephonyServicePaths $_ $Mappings})}
 return $Value
}
function Repair-TelephonyServicePaths([string]$StateRoot,[string]$SourceLab,[string]$SourceConnection){
 $mappings=@{};$mappings[$SourceLab]=Join-Path $StateRoot 'PbxLab';$mappings[$SourceConnection]=Join-Path $StateRoot 'Connection'
 foreach($relative in @('PbxLab/lab-state.json','Connection/sync-state.json')){
  $path=Join-Path $StateRoot $relative;if(-not(Test-Path -LiteralPath $path)){continue};$null=Assert-TelephonyServicePath $path
  if($relative -eq 'Connection/sync-state.json'){
   Import-Module (Join-Path $PSScriptRoot 'TelephonyConnection.psm1') -DisableNameChecking
   $connectionModule=Get-Module TelephonyConnection
   $value=& $connectionModule {param($root) Read-TelephonySyncState $root} ([IO.Path]::GetDirectoryName($path))
   $raw=[IO.File]::ReadAllText($path);$before=$null
   try{$parsed=$raw|ConvertFrom-Json -ErrorAction Stop;if($parsed -is [pscustomobject]){$before=$parsed|ConvertTo-Json -Depth 40 -Compress}}catch{}
  }else{$value=[IO.File]::ReadAllText($path)|ConvertFrom-Json;$before=$value|ConvertTo-Json -Depth 40 -Compress}
  $value=Convert-TelephonyServicePaths $value $mappings;$after=$value|ConvertTo-Json -Depth 40 -Compress
  if($before -eq $after){continue}
  $backup=$path+'.before-path-repair-'+[guid]::NewGuid().ToString('N');[IO.File]::Copy($path,$backup,$false)
  $temporary=$path+'.'+[guid]::NewGuid().ToString('N')+'.new'
  try{
   $bytes=[Text.UTF8Encoding]::new($false).GetBytes($after);$stream=[IO.FileStream]::new($temporary,[IO.FileMode]::CreateNew,[IO.FileAccess]::Write,[IO.FileShare]::None,4096,[IO.FileOptions]::WriteThrough)
   try{$stream.Write($bytes,0,$bytes.Length);$stream.Flush($true)}finally{$stream.Dispose()}
   [IO.File]::Replace($temporary,$path,[Management.Automation.Language.NullString]::Value)
  }finally{if(Test-Path -LiteralPath $temporary){[IO.File]::Delete($temporary)}}
 }
}
function Initialize-TelephonyServiceData {
 [CmdletBinding()]param([string]$StateRoot,[string]$OwnerSid,[string]$ServiceSid,[string]$SourceLab,[string]$SourceConnection)
 $StateRoot=Assert-TelephonyServicePath $StateRoot;$SourceLab=Assert-TelephonyServicePath $SourceLab;$SourceConnection=Assert-TelephonyServicePath $SourceConnection
 $actual=[Security.Principal.WindowsIdentity]::GetCurrent().User.Value;if($actual -ne $OwnerSid){throw 'service_owner_identity_changed'}
 $configFile=Join-Path $StateRoot 'service.json'
 if(Test-Path -LiteralPath $configFile){$existing=[IO.File]::ReadAllText($configFile)|ConvertFrom-Json;if($existing.owner_sid -ne $OwnerSid -or $existing.service_sid -ne $ServiceSid){throw 'service_existing_owner_changed'};Repair-TelephonyServicePaths $StateRoot $SourceLab $SourceConnection;return}
 Set-TelephonyServiceAcl $StateRoot $OwnerSid $ServiceSid
 foreach($name in @('PbxLab','Connection')){if(Test-Path -LiteralPath (Join-Path $StateRoot $name)){throw 'service_incomplete_migration_requires_review'}}
 [void][IO.Directory]::CreateDirectory((Join-Path $StateRoot 'temp'))
 $stage=Join-Path $StateRoot ('migration-'+[guid]::NewGuid().ToString('N'));[void][IO.Directory]::CreateDirectory($stage)
 $stageLab=Join-Path $stage 'PbxLab';$stageConnection=Join-Path $stage 'Connection';$targetLab=Join-Path $StateRoot 'PbxLab';$targetConnection=Join-Path $StateRoot 'Connection'
 Copy-TelephonyServiceData $SourceLab $stageLab -Skip @('log','db','run','cache','temp','lab-session.json')
 # Completed but not yet imported calls/faxes are durable input, not disposable engine logs.
 Copy-TelephonyServiceData (Join-Path $SourceLab 'log/cdr-csv') (Join-Path $stageLab 'log/cdr-csv')
 Copy-TelephonyServiceData $SourceConnection $stageConnection
 Set-TelephonyServiceAcl $stageConnection $OwnerSid $ServiceSid
 $marker=@{kind='office_telephony_service';owner_sid=$OwnerSid;service_sid=$ServiceSid}
 [IO.File]::WriteAllText((Join-Path $stageConnection '.service-token-scope.json'),($marker|ConvertTo-Json),[Text.UTF8Encoding]::new($false))
 $mappings=@{};$mappings[$SourceLab]=$targetLab;$mappings[$SourceConnection]=$targetConnection
 # Rewrite only active configuration pointers. Historical facts and receipts retain exact bytes.
 foreach($file in @((Join-Path $stageLab 'lab-state.json'),(Join-Path $stageConnection 'sync-state.json'))){
  if(-not (Test-Path -LiteralPath $file)){continue}
  if($file -eq (Join-Path $stageConnection 'sync-state.json')){
   Import-Module (Join-Path $PSScriptRoot 'TelephonyConnection.psm1') -DisableNameChecking
   $value=& (Get-Module TelephonyConnection) {param($root) Read-TelephonySyncState $root} $stageConnection
   $value=Convert-TelephonyServicePaths $value $mappings
   & (Get-Module TelephonyConnection) {param($path,$value) Write-TelephonyPrivateJson $path $value} $file $value
  }else{
   $value=[IO.File]::ReadAllText($file)|ConvertFrom-Json
   $value=Convert-TelephonyServicePaths $value $mappings
   [IO.File]::WriteAllText($file,($value|ConvertTo-Json -Depth 40),[Text.UTF8Encoding]::new($false))
  }
 }
 Import-Module (Join-Path $PSScriptRoot 'TelephonyConnection.psm1') -DisableNameChecking
 if(Test-Path -LiteralPath (Join-Path $SourceConnection 'connection.json')){
  & (Get-Module TelephonyConnection) {param($source,$target)
   $connection=Read-TelephonyPrivateConnection $source;$entropy=[Text.Encoding]::UTF8.GetBytes('OfficeAutomation.Telephony.Connection.v1');$bytes=[Text.Encoding]::ASCII.GetBytes($connection.token)
   try{$protected=[Convert]::ToBase64String([Security.Cryptography.ProtectedData]::Protect($bytes,$entropy,[Security.Cryptography.DataProtectionScope]::LocalMachine))}finally{[Array]::Clear($bytes,0,$bytes.Length)}
   Write-TelephonyPrivateJson (Join-Path $target 'connection.json') @{server_url=$connection.server.AbsoluteUri;device_id=$connection.device_id;name=$connection.name;protected_token=$protected;protection_scope='LocalMachine'}
   $check=Read-TelephonyPrivateConnection $target;if($check.token -ne $connection.token){throw 'service_connection_migration_failed'}
  } $SourceConnection $stageConnection
 }
 $ports=@([IO.Ports.SerialPort]::GetPortNames());$port=if($ports.Count -eq 1){[string]$ports[0]}else{''}
 if(-not $port -and (Test-Path -LiteralPath (Join-Path $SourceLab 'calls'))){
  $last=Get-ChildItem -LiteralPath (Join-Path $SourceLab 'calls') -Filter 'modem-bridge-result-*.json' -File|Sort-Object LastWriteTimeUtc -Descending|Select-Object -First 1
  if($last){try{$candidate=([IO.File]::ReadAllText($last.FullName)|ConvertFrom-Json).port;if($candidate -match '\ACOM[1-9][0-9]*\z' -and $candidate -in $ports){$port=[string]$candidate}}catch{}}
 }
 # Activate both private trees only after copying and token verification; retain source trees.
 [IO.Directory]::Move($stageLab,$targetLab)
 try{[IO.Directory]::Move($stageConnection,$targetConnection)}catch{[IO.Directory]::Move($targetLab,$stageLab);throw}
 $config=@{schema_version=1;owner_sid=$OwnerSid;service_sid=$ServiceSid;modem_port=$port;enabled=$true;migrated_at=[DateTimeOffset]::UtcNow.ToString('o')}
 try{[IO.File]::WriteAllText($configFile,($config|ConvertTo-Json),[Text.UTF8Encoding]::new($false))}catch{[IO.Directory]::Move($targetConnection,$stageConnection);[IO.Directory]::Move($targetLab,$stageLab);throw}
 if([IO.Directory]::GetFileSystemEntries($stage).Length -eq 0){[IO.Directory]::Delete($stage)}
}
Export-ModuleMember -Function Assert-TelephonyServicePath,Set-TelephonyServiceAcl,Initialize-TelephonyServiceData

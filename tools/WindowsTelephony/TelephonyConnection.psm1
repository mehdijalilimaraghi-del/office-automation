#requires -Version 5.1
$ErrorActionPreference='Stop'
Add-Type -AssemblyName System.Security
function Resolve-TelephonyConnectionRoot([string]$DataRoot) {
 if(-not $DataRoot){$DataRoot=Join-Path $env:LOCALAPPDATA 'OfficeAutomation\Telephony\Connection'}
 $path=[IO.Path]::GetFullPath($DataRoot)
 if($path.StartsWith('\\')){throw 'connection_requires_local_storage'}
 for($parent=$path;$parent;$parent=[IO.Path]::GetDirectoryName($parent)){if(Test-Path -LiteralPath $parent){if(([IO.File]::GetAttributes($parent) -band [IO.FileAttributes]::ReparsePoint) -ne 0){throw 'connection_storage_redirected'}}}
 if(-not (Test-Path -LiteralPath $path)){
  [void][IO.Directory]::CreateDirectory($path);$acl=[Security.AccessControl.DirectorySecurity]::new();$sid=[Security.Principal.WindowsIdentity]::GetCurrent().User
  $acl.SetOwner($sid);$acl.SetAccessRuleProtection($true,$false)
  foreach($identity in @($sid,[Security.Principal.SecurityIdentifier]::new('S-1-5-18'))){$acl.AddAccessRule([Security.AccessControl.FileSystemAccessRule]::new($identity,'FullControl','ContainerInherit,ObjectInherit','None','Allow'))}
  Set-Acl -LiteralPath $path -AclObject $acl
 }
 return $path
}
function Write-TelephonyPrivateJson([string]$Path,$Value) {
 if((Test-Path -LiteralPath $Path) -and (([IO.File]::GetAttributes($Path) -band [IO.FileAttributes]::ReparsePoint) -ne 0)){throw 'connection_storage_redirected'}
 $temporary=$Path+'.'+[guid]::NewGuid().ToString('N')+'.new'
 try{
  $bytes=[Text.UTF8Encoding]::new($false).GetBytes(($Value|ConvertTo-Json -Depth 12))
  $stream=[IO.FileStream]::new($temporary,[IO.FileMode]::CreateNew,[IO.FileAccess]::Write,[IO.FileShare]::None,4096,[IO.FileOptions]::WriteThrough)
  try{$stream.Write($bytes,0,$bytes.Length);$stream.Flush($true)}finally{$stream.Dispose()}
  if(Test-Path -LiteralPath $Path){[IO.File]::Replace($temporary,$Path,[System.Management.Automation.Language.NullString]::Value)}else{[IO.File]::Move($temporary,$Path)}
 }finally{if(Test-Path -LiteralPath $temporary){[IO.File]::Delete($temporary)}}
}
function Resolve-TelephonyServer([string]$ServerUrl) {
 $uri=$null
 if(-not [uri]::TryCreate($ServerUrl,[UriKind]::Absolute,[ref]$uri) -or $uri.Scheme -notin @('http','https') -or $uri.UserInfo -or $uri.Query -or $uri.Fragment){throw 'invalid_server_url'}
 return [uri]($uri.AbsoluteUri.TrimEnd('/')+'/')
}
function Get-TelephonyTokenScope([string]$Root) {
 $marker=Join-Path $Root '.service-token-scope.json'
 if(-not (Test-Path -LiteralPath $marker)){return [Security.Cryptography.DataProtectionScope]::CurrentUser}
 if(([IO.File]::GetAttributes($marker) -band [IO.FileAttributes]::ReparsePoint) -ne 0){throw 'connection_storage_redirected'}
 $scope=[IO.File]::ReadAllText($marker)|ConvertFrom-Json
 if($scope.kind -ne 'office_telephony_service' -or $scope.owner_sid -notmatch '^S-1-5-21-[0-9-]+$' -or $scope.service_sid -notmatch '^S-1-5-(80|21)-[0-9-]+$'){throw 'invalid_connection_scope'}
 $allowed=@($scope.owner_sid,$scope.service_sid,'S-1-5-18','S-1-5-32-544')
 $acl=Get-Acl -LiteralPath $Root
 if(-not $acl.AreAccessRulesProtected){throw 'connection_storage_permissions'}
 foreach($rule in $acl.GetAccessRules($true,$true,[Security.Principal.SecurityIdentifier])){if($rule.AccessControlType -eq 'Allow' -and $rule.IdentityReference.Value -notin $allowed){throw 'connection_storage_permissions'}}
 return [Security.Cryptography.DataProtectionScope]::LocalMachine
}
function Read-TelephonyPrivateConnection([string]$Root) {
 $path=Join-Path $Root 'connection.json'
 if(-not (Test-Path -LiteralPath $path)){throw 'connection_missing'}
 if(([IO.File]::GetAttributes($path) -band [IO.FileAttributes]::ReparsePoint) -ne 0){throw 'connection_storage_redirected'}
 $value=[IO.File]::ReadAllText($path)|ConvertFrom-Json
 $entropy=[Text.Encoding]::UTF8.GetBytes('OfficeAutomation.Telephony.Connection.v1')
 $scope=if($value.protection_scope -eq 'LocalMachine'){if((Get-TelephonyTokenScope $Root) -ne [Security.Cryptography.DataProtectionScope]::LocalMachine){throw 'invalid_connection_scope'};[Security.Cryptography.DataProtectionScope]::LocalMachine}elseif(-not $value.protection_scope -or $value.protection_scope -eq 'CurrentUser'){[Security.Cryptography.DataProtectionScope]::CurrentUser}else{throw 'invalid_connection_scope'}
 $bytes=[Security.Cryptography.ProtectedData]::Unprotect([Convert]::FromBase64String($value.protected_token),$entropy,$scope)
 try{$token=[Text.Encoding]::ASCII.GetString($bytes)}finally{[Array]::Clear($bytes,0,$bytes.Length)}
 if($token -notmatch '\A[a-f0-9]{64}\z' -or [long]$value.device_id -le 0){throw 'invalid_connection_record'}
 return [pscustomobject]@{server=(Resolve-TelephonyServer $value.server_url);device_id=[long]$value.device_id;name=[string]$value.name;token=$token}
}
function Read-TelephonySharedBytes([string]$Path) {
 if(([IO.File]::GetAttributes($Path) -band [IO.FileAttributes]::ReparsePoint) -ne 0){throw 'connection_storage_redirected'}
 $stream=$null
 for($attempt=0;$attempt -lt 6;$attempt++){
  try{$stream=[IO.FileStream]::new($Path,[IO.FileMode]::Open,[IO.FileAccess]::Read,([IO.FileShare]::ReadWrite -bor [IO.FileShare]::Delete));break}catch{
   $cause=$_.Exception;while($cause.InnerException){$cause=$cause.InnerException}
   if(($cause.HResult -band 0xffff) -notin @(32,33) -or $attempt -eq 5){throw}
   Start-Sleep -Milliseconds 50
  }
 }
 try{
  if($stream.Length -gt 1MB){throw 'connection_state_too_large'}
  $memory=[IO.MemoryStream]::new()
  try{$buffer=[byte[]]::new(4096);while(($count=$stream.Read($buffer,0,$buffer.Length)) -gt 0){if($memory.Length+$count -gt 1MB){throw 'connection_state_too_large'};$memory.Write($buffer,0,$count)};return ,$memory.ToArray()}finally{$memory.Dispose()}
 }finally{$stream.Dispose()}
}
function Read-TelephonySyncState([string]$Root) {
 $path=Join-Path $Root 'sync-state.json'
 $empty=[pscustomobject]@{applied_revision=$null;configuration_revision=$null;pending_revision=$null;pending_path=$null;error_code=$null;last_contact_at=$null}
 if(-not(Test-Path -LiteralPath $path)){return $empty}
 $bytes=Read-TelephonySharedBytes $path
 $valid=$false
 try{
  $text=[Text.UTF8Encoding]::new($false,$true).GetString($bytes).TrimStart([char]0xFEFF)
  $value=$text|ConvertFrom-Json -ErrorAction Stop
  $valid=$text.TrimStart().StartsWith('{') -and $value -is [pscustomobject]
  foreach($field in @('applied_revision','configuration_revision','pending_revision')){if($value.$field -and [string]$value.$field -notmatch '\A[a-f0-9]{64}\z'){$valid=$false}}
 }catch [System.ArgumentException]{}catch [System.Management.Automation.RuntimeException]{}
 if($valid){
  foreach($property in $empty.PSObject.Properties){if($value.PSObject.Properties.Name -notcontains $property.Name){$value|Add-Member -NotePropertyName $property.Name -NotePropertyValue $null}}
  return $value
 }
 # Preserve exact failed bytes before any later synchronization can replace them.
 # Content-addressed names bound repeated boot retries to one backup per failed snapshot.
 $backup=Join-Path $Root ('sync-'+(Get-TelephonyHash $bytes)+'.bak')
 if(-not(Test-Path -LiteralPath $backup)){
  $temporary=Join-Path $Root ('.sync-'+[guid]::NewGuid().ToString('N')+'.new')
  try{
   $stream=[IO.FileStream]::new($temporary,[IO.FileMode]::CreateNew,[IO.FileAccess]::Write,[IO.FileShare]::None,4096,[IO.FileOptions]::WriteThrough)
   try{$stream.Write($bytes,0,$bytes.Length);$stream.Flush($true)}finally{$stream.Dispose()}
   try{[IO.File]::Move($temporary,$backup)}catch [IO.IOException]{if(-not(Test-Path -LiteralPath $backup)){throw}}
  }finally{if(Test-Path -LiteralPath $temporary){[IO.File]::Delete($temporary)}}
 }
 if((Get-TelephonyHash (Read-TelephonySharedBytes $backup)) -ne (Get-TelephonyHash $bytes)){throw 'connection_state_backup_invalid'}
 $empty.error_code='sync_state_recovered'
 # Reuse only an already applied profile belonging to this exact paired device/server.
 # Never reconstruct pending packages, credentials or a successful contact timestamp.
 try{
  $profilePath=Join-Path ([IO.Path]::GetDirectoryName($Root.TrimEnd('\'))) 'PbxLab/lab-state.json'
  $profile=[Text.UTF8Encoding]::new($false,$true).GetString((Read-TelephonySharedBytes $profilePath)).TrimStart([char]0xFEFF)|ConvertFrom-Json -ErrorAction Stop
  if($profile.configuration_revision -match '\A[a-f0-9]{64}\z' -and $profile.device_binding -eq (Get-TelephonyConnectionBinding -DataRoot $Root)){
   $empty.applied_revision=[string]$profile.configuration_revision;$empty.configuration_revision=$empty.applied_revision
  }
 }catch{}
 return $empty
}
function Invoke-TelephonyHttp($Connection,[string]$Action,[string]$Method,$Body,[string]$OutputPath,[string]$FaxClaim) {
 $uri=[uri]::new($Connection.server,('telephony/agent/'+$Action))
 $headers=@{'Accept'='application/json';'Cache-Control'='no-cache'}
 if($Connection.token){$headers.Authorization='Bearer '+$Connection.token}
 if($FaxClaim){if($FaxClaim -notmatch '\A[a-f0-9-]{36}\z'){throw 'invalid_fax_claim'};$headers['X-Office-Fax-Claim']=$FaxClaim}
 $parameters=@{Uri=$uri;Method=$Method;Headers=$headers;UseBasicParsing=$true;TimeoutSec=12;MaximumRedirection=0;ErrorAction='Stop'}
 if($null -ne $Body){$parameters.ContentType='application/json; charset=utf-8';$parameters.Body=[Text.Encoding]::UTF8.GetBytes(($Body|ConvertTo-Json -Depth 8 -Compress))}
 if($OutputPath){$parameters.OutFile=$OutputPath;$parameters.PassThru=$true}
 [Net.ServicePointManager]::SecurityProtocol=[Net.SecurityProtocolType]::Tls12
 try{return Invoke-WebRequest @parameters}
 catch{
  if($_.Exception.Response -and [int]$_.Exception.Response.StatusCode -eq 409 -and $_.Exception.Response.Headers['X-Office-Error'] -eq 'configuration_agent_upgrade_required'){throw 'configuration_agent_upgrade_required'}
  throw
 }
}
function Invoke-TelephonyFaxJob {
 [CmdletBinding()]param([string]$DataRoot,[Parameter(Mandatory=$true)][ValidateSet('claim','source','start','complete')][string]$Action,[long]$JobId,[Parameter(Mandatory=$true)][guid]$ClaimKey,$Body,[string]$OutputPath)
 if($ClaimKey -eq [guid]::Empty -or ($Action -ne 'claim' -and $JobId -lt 1)){throw 'invalid_fax_job'}
 $connection=Read-TelephonyPrivateConnection (Resolve-TelephonyConnectionRoot $DataRoot)
 if($Action -eq 'claim'){$path='fax-jobs/claim';$Body=@{claim_key=$ClaimKey.ToString('D');supports_destination_extension=$true}}else{$path='fax-jobs/'+$JobId+'/'+$Action}
 $method=if($Action -eq 'source'){'GET'}else{'POST'}
 $response=Invoke-TelephonyHttp $connection $path $method $Body $OutputPath $ClaimKey.ToString('D')
 if($Action -eq 'source'){return}
 return ($response.Content|ConvertFrom-Json)
}
Export-ModuleMember -Function Invoke-TelephonyFaxJob
function Get-TelephonyConnection {
 [CmdletBinding()]param([string]$DataRoot)
 $root=Resolve-TelephonyConnectionRoot $DataRoot;$state=Read-TelephonySyncState $root;$file=Join-Path $root 'connection.json'
 if(-not (Test-Path -LiteralPath $file)){return [pscustomobject]@{connected=$false;server_url=$null;device_id=$null;name=$null;state=$state}}
 $metadata=[IO.File]::ReadAllText($file)|ConvertFrom-Json
 return [pscustomobject]@{connected=$true;server_url=$metadata.server_url;device_id=$metadata.device_id;name=$metadata.name;state=$state}
}
function Connect-TelephonyAutomation {
 [CmdletBinding()]param([Parameter(Mandatory=$true)][string]$ServerUrl,[Parameter(Mandatory=$true)][string]$PairingCode,[string]$DataRoot)
 if($PairingCode -notmatch '\A[a-f0-9]{64}\z'){throw 'invalid_pairing_code'}
 $root=Resolve-TelephonyConnectionRoot $DataRoot;$connection=[pscustomobject]@{server=(Resolve-TelephonyServer $ServerUrl);token=$null}
 $response=Invoke-TelephonyHttp $connection 'pair' 'POST' @{pairing_code=$PairingCode;computer_name=$env:COMPUTERNAME} $null
 $value=$response.Content|ConvertFrom-Json
 if([string]$value.token -notmatch '\A[a-f0-9]{64}\z' -or [long]$value.device_id -le 0){throw 'invalid_pairing_response'}
 $entropy=[Text.Encoding]::UTF8.GetBytes('OfficeAutomation.Telephony.Connection.v1');$bytes=[Text.Encoding]::ASCII.GetBytes([string]$value.token)
 $scope=Get-TelephonyTokenScope $root
 try{$protected=[Convert]::ToBase64String([Security.Cryptography.ProtectedData]::Protect($bytes,$entropy,$scope))}finally{[Array]::Clear($bytes,0,$bytes.Length)}
 Write-TelephonyPrivateJson (Join-Path $root 'connection.json') @{server_url=$connection.server.AbsoluteUri;device_id=[long]$value.device_id;name=[string]$value.name;protected_token=$protected;protection_scope=$scope.ToString()}
 Write-TelephonyPrivateJson (Join-Path $root 'sync-state.json') ([pscustomobject]@{applied_revision=$null;configuration_revision=$null;pending_revision=$null;pending_path=$null;error_code=$null;last_contact_at=$null})
 return Get-TelephonyConnection -DataRoot $root
}
function Read-TelephonyZipBytes($Entry,[int]$Maximum) {
 if(-not $Entry -or $Entry.Length -gt $Maximum){throw 'configuration_package_invalid'}
 $memory=[IO.MemoryStream]::new();$stream=$Entry.Open()
 try{$stream.CopyTo($memory);return ,$memory.ToArray()}finally{$stream.Dispose();$memory.Dispose()}
}
function Get-TelephonyHash([byte[]]$Bytes){$hash=[Security.Cryptography.SHA256]::Create();try{return [BitConverter]::ToString($hash.ComputeHash($Bytes)).Replace('-','').ToLowerInvariant()}finally{$hash.Dispose()}}
function Save-TelephonyPendingPackage($Connection,[string]$Root) {
 Add-Type -AssemblyName System.IO.Compression;Add-Type -AssemblyName System.IO.Compression.FileSystem
 $directory=Join-Path $Root ('pending-'+[guid]::NewGuid().ToString('N'));[void][IO.Directory]::CreateDirectory($directory)
 $zipPath=Join-Path $directory 'configuration.zip'
 $response=Invoke-TelephonyHttp $Connection 'configuration' 'GET' $null $zipPath
 if((Get-Item -LiteralPath $zipPath).Length -gt 25MB){throw 'configuration_package_too_large'}
 $revision=[string]$response.Headers['X-Office-Configuration-Revision'];if($revision -notmatch '\A[a-f0-9]{64}\z'){throw 'configuration_revision_missing'}
 $zip=[IO.Compression.ZipFile]::OpenRead($zipPath)
 try{
  foreach($entry in $zip.Entries){if($entry.FullName -notin @('office-telephony.json','greeting.wav')){throw 'configuration_package_invalid'}}
  $json=Read-TelephonyZipBytes ($zip.GetEntry('office-telephony.json')) 1MB
  $manifest=[Text.UTF8Encoding]::new($false,$true).GetString($json)|ConvertFrom-Json
  if($manifest.type -ne 'office_telephony_configuration' -or $manifest.schema_version -ne 1 -or @($manifest.extensions).Count -lt 1 -or @($manifest.extensions).Count -gt 1000 -or $manifest.ivr.enabled -isnot [bool]){throw 'configuration_package_invalid'}
  $audio=$null;$audioHash=''
  if($manifest.ivr.audio_file){if($manifest.ivr.audio_file -ne 'greeting.wav'){throw 'configuration_package_invalid'};$audio=Read-TelephonyZipBytes ($zip.GetEntry('greeting.wav')) 20MB;$audioHash=Get-TelephonyHash $audio}
  if($zip.Entries.Count -ne $(if($null -ne $audio){2}else{1})){throw 'configuration_package_invalid'}
  $tail=[Text.Encoding]::ASCII.GetBytes(([string][char]10)+$audioHash);$digestBytes=[byte[]]::new($json.Length+$tail.Length);[Array]::Copy($json,$digestBytes,$json.Length);[Array]::Copy($tail,0,$digestBytes,$json.Length,$tail.Length)
  if((Get-TelephonyHash $digestBytes) -ne $revision){throw 'configuration_hash_mismatch'}
  foreach($asset in @($manifest.call_flow.audio.PSObject.Properties|Where-Object MemberType -eq 'NoteProperty')){
   if($asset.Name -notin @('waiting','no_answer','busy','closed','recording','farewell','fax_ready','callback_number') -or $asset.Value.file -ne ($asset.Name+'.wav') -or $asset.Value.sha256 -notmatch '\A[a-f0-9]{64}\z'){throw 'configuration_package_invalid'}
   $audioPath=Join-Path $directory $asset.Value.file
   $null=Invoke-TelephonyHttp $Connection ('prompts/'+$asset.Name) 'GET' $null $audioPath
   if((Get-Item -LiteralPath $audioPath).Length -gt 20MB -or (Get-FileHash -LiteralPath $audioPath -Algorithm SHA256).Hash.ToLowerInvariant() -ne $asset.Value.sha256){throw 'configuration_hash_mismatch'}
  }
  [IO.File]::WriteAllBytes((Join-Path $directory 'office-telephony.json'),$json)
  if($null -ne $audio){[IO.File]::WriteAllBytes((Join-Path $directory 'greeting.wav'),$audio)}
 }finally{$zip.Dispose()}
 return [pscustomobject]@{revision=$revision;path=$directory}
}
function Test-TelephonyAutomationAvailable($Connection){
 # Pairing is durable; connected alone does not mean the server is reachable.
 if(-not $Connection -or -not $Connection.connected -or -not $Connection.state.last_contact_at){return $false}
 if($Connection.state.error_code -in @('connection_failed','connection_revoked','connection_missing','invalid_connection_record')){return $false}
 try{$age=([DateTimeOffset]::UtcNow-[DateTimeOffset]::Parse($Connection.state.last_contact_at)).TotalSeconds;return $age -ge 0 -and $age -lt 40}catch{return $false}
}
function Sync-TelephonyAutomation {
 [CmdletBinding()]param([ValidateSet('ready','busy','stopped','error')][string]$RuntimeState='stopped',[string]$DataRoot)
 $root=Resolve-TelephonyConnectionRoot $DataRoot;$state=Read-TelephonySyncState $root
 try{
  $connection=Read-TelephonyPrivateConnection $root
  $response=Invoke-TelephonyHttp $connection 'heartbeat' 'POST' @{runtime_state=$RuntimeState;applied_revision=$state.applied_revision;error_code=$state.error_code;agent_protocol=3} $null
  $heartbeat=$response.Content|ConvertFrom-Json;$state|Add-Member -NotePropertyName server_capabilities -NotePropertyValue @($heartbeat.capabilities|Where-Object {$_ -in @('call_participants','callback_number','extension_presence','crm_live_calls')}) -Force;$state.last_contact_at=[DateTimeOffset]::UtcNow.ToString('o');$state.configuration_revision=$heartbeat.configuration_revision;$state.error_code=$null
  if($heartbeat.configuration_ready -and $heartbeat.configuration_revision -notmatch '\A[a-f0-9]{64}\z'){throw 'configuration_revision_invalid'}
  if($heartbeat.configuration_ready -and $heartbeat.configuration_revision -ne $state.applied_revision -and ($state.pending_revision -ne $heartbeat.configuration_revision -or -not $state.pending_path -or -not (Test-Path -LiteralPath (Join-Path $state.pending_path 'office-telephony.json')))){
   $pending=Save-TelephonyPendingPackage $connection $root;$state.pending_revision=$pending.revision;$state.pending_path=$pending.path
  }
 }catch{
  $code=[string]$_.Exception.Message
  if($code -notmatch '\A(configuration_[a-z_]+|connection_missing|invalid_connection_record)\z'){$code=if($_.Exception.Response -and [int]$_.Exception.Response.StatusCode -in @(401,403)){'connection_revoked'}else{'connection_failed'}}
  $state.error_code=$code
 }
 Write-TelephonyPrivateJson (Join-Path $root 'sync-state.json') $state
 return Get-TelephonyConnection -DataRoot $root
}
function Complete-TelephonyConfiguration {
 [CmdletBinding()]param([Parameter(Mandatory=$true)][string]$Revision,[string]$DataRoot)
 if($Revision -notmatch '\A[a-f0-9]{64}\z'){throw 'configuration_revision_invalid'}
 $root=Resolve-TelephonyConnectionRoot $DataRoot;$state=Read-TelephonySyncState $root
 if($state.pending_revision -ne $Revision){throw 'configuration_revision_changed'}
 $state.applied_revision=$Revision;$state.pending_revision=$null;$state.pending_path=$null;$state.error_code=$null
 Write-TelephonyPrivateJson (Join-Path $root 'sync-state.json') $state
 return Get-TelephonyConnection -DataRoot $root
}

function Get-TelephonyPendingConfiguration {
 [CmdletBinding()]param([string]$DataRoot)
 $root=Resolve-TelephonyConnectionRoot $DataRoot;$state=Read-TelephonySyncState $root
 if(-not $state.pending_path -or -not $state.pending_revision){return $null}
 $directory=[IO.Path]::GetFullPath([string]$state.pending_path)
 if(-not $directory.StartsWith(($root.TrimEnd('\')+'\pending-'),[StringComparison]::OrdinalIgnoreCase)){throw 'configuration_storage_invalid'}
 for($path=$directory;$path -and $path.StartsWith($root,[StringComparison]::OrdinalIgnoreCase);$path=[IO.Path]::GetDirectoryName($path)){if(([IO.File]::GetAttributes($path) -band [IO.FileAttributes]::ReparsePoint) -ne 0){throw 'configuration_storage_invalid'}}
 $jsonPath=Join-Path $directory 'office-telephony.json'
 if((Get-Item -LiteralPath $jsonPath).Length -gt 1MB){throw 'configuration_package_too_large'}
 $json=[IO.File]::ReadAllBytes($jsonPath);$manifest=[Text.UTF8Encoding]::new($false,$true).GetString($json)|ConvertFrom-Json
 $audioHash=''
 if($manifest.ivr.audio_file){if($manifest.ivr.audio_file -ne 'greeting.wav'){throw 'configuration_package_invalid'};$audio=Join-Path $directory 'greeting.wav';if((Get-Item -LiteralPath $audio).Length -gt 20MB){throw 'configuration_package_too_large'};$audioHash=(Get-FileHash -LiteralPath $audio).Hash.ToLowerInvariant()}
 $tail=[Text.Encoding]::ASCII.GetBytes(([string][char]10)+$audioHash);$bytes=[byte[]]::new($json.Length+$tail.Length);[Array]::Copy($json,$bytes,$json.Length);[Array]::Copy($tail,0,$bytes,$json.Length,$tail.Length)
 if((Get-TelephonyHash $bytes) -ne $state.pending_revision){throw 'configuration_hash_mismatch'}
 return [pscustomobject]@{revision=$state.pending_revision;path=$directory;manifest=$manifest}
}
function Set-TelephonyConfigurationError {
 [CmdletBinding()]param([Parameter(Mandatory=$true)][ValidatePattern('\A[a-z0-9_]{1,80}\z')][string]$ErrorCode,[string]$DataRoot)
 $root=Resolve-TelephonyConnectionRoot $DataRoot;$state=Read-TelephonySyncState $root;$state.error_code=$ErrorCode
 Write-TelephonyPrivateJson (Join-Path $root 'sync-state.json') $state
}
function Reset-TelephonyAppliedRevision {
 param([string]$DataRoot)
 $root=Resolve-TelephonyConnectionRoot $DataRoot;$state=Read-TelephonySyncState $root
 $state.applied_revision=$null
 Write-TelephonyPrivateJson (Join-Path $root 'sync-state.json') $state
}
function Send-TelephonyCallHistory {
 [CmdletBinding()]param([string]$DataRoot,[string]$LabRoot)
 Import-Module (Join-Path $PSScriptRoot 'TelephonyHistory.psm1') -DisableNameChecking
 $connection=Read-TelephonyPrivateConnection (Resolve-TelephonyConnectionRoot $DataRoot)
 $serverCapabilities=@((Read-TelephonySyncState (Resolve-TelephonyConnectionRoot $DataRoot)).server_capabilities)
 Sync-TelephonyCallHistory -LabRoot $LabRoot -ExpectedBinding (Get-TelephonyConnectionBinding -DataRoot $DataRoot) -Deliver {param($event,$AudioPath)
  if($event.callback_number -and 'callback_number' -notin $serverCapabilities){throw 'history_server_upgrade_required'}
  if($event.participant_extensions -and 'call_participants' -notin $serverCapabilities){throw 'history_server_upgrade_required'}
  $payload=[ordered]@{}
  foreach($key in @('external_id','configuration_revision','direction','result','source_extension','target_extension','caller_number','callback_number','dialed_number','started_at','ended_at','connected_seconds','caller_selected_voicemail','participant_extensions')){if($event.PSObject.Properties.Name -contains $key -and $null -ne $event.$key){$payload[$key]=$event.$key}}
  if($AudioPath){return Send-TelephonyPrivateAudio $connection $payload $AudioPath}
  $response=Invoke-TelephonyHttp $connection 'completions' 'POST' $payload $null
  return $response.Content|ConvertFrom-Json
 }
}
function Get-TelephonyConnectionBinding {
 [CmdletBinding()]param([string]$DataRoot)
 $connection=Read-TelephonyPrivateConnection (Resolve-TelephonyConnectionRoot $DataRoot)
 return Get-TelephonyHash ([Text.Encoding]::UTF8.GetBytes($connection.server.AbsoluteUri+"`n"+[string]$connection.device_id))
}
function Sync-TelephonyCallerDirectory {
 [CmdletBinding()]param([string]$DataRoot)
 $root=Resolve-TelephonyConnectionRoot $DataRoot
 try{
  Sync-TelephonyCallerDirectoryCore -DataRoot $DataRoot
  Write-TelephonyPrivateJson (Join-Path $root 'caller-directory-status.json') @{error_code=$null;checked_at=[DateTimeOffset]::UtcNow.ToString('o')}
 }catch{
  $code='caller_directory_failed'
  if($_.Exception.Message -eq 'invalid_caller_directory'){$code='invalid_caller_directory'}
  if($_.Exception.Response){$status=[int]$_.Exception.Response.StatusCode;if($status -ge 400 -and $status -le 599){$code='caller_directory_http_'+$status}}
  try{Write-TelephonyPrivateJson (Join-Path $root 'caller-directory-status.json') @{error_code=$code;checked_at=[DateTimeOffset]::UtcNow.ToString('o')}}catch{}
  throw
 }
}
function Sync-TelephonyCallerDirectoryCore {
 [CmdletBinding()]param([string]$DataRoot)
 $root=Resolve-TelephonyConnectionRoot $DataRoot;$file=Join-Path $root 'caller-directory.json';$binding=Get-TelephonyConnectionBinding -DataRoot $DataRoot
 if(Test-Path -LiteralPath $file){
  if(([IO.File]::GetAttributes($file) -band [IO.FileAttributes]::ReparsePoint) -ne 0 -or (Get-Item -LiteralPath $file).Length -gt 1MB){throw 'invalid_caller_directory'}
  $cached=[IO.File]::ReadAllText($file)|ConvertFrom-Json
  if($cached.binding -eq $binding -and [DateTimeOffset]::Parse($cached.expires_at) -gt [DateTimeOffset]::UtcNow.AddSeconds(30)){return}
 }
 $connection=Read-TelephonyPrivateConnection $root;$response=Invoke-TelephonyHttp $connection 'caller-directory' 'GET' $null $null
 if([Text.Encoding]::UTF8.GetByteCount([string]$response.Content) -gt 1MB){throw 'invalid_caller_directory'}
 $value=$response.Content|ConvertFrom-Json
 if(@($value.entries).Count -gt 5000 -or $value.country_code -notmatch '\A[1-9][0-9]{0,2}\z'){throw 'invalid_caller_directory'}
 $expiry=[DateTimeOffset]::Parse($value.expires_at);if($expiry -le [DateTimeOffset]::UtcNow -or $expiry -gt [DateTimeOffset]::UtcNow.AddMinutes(6)){throw 'invalid_caller_directory'}
 $seen=[Collections.Generic.HashSet[string]]::new()
 foreach($entry in $value.entries){if($entry.number -notmatch '\A\+?[0-9]{7,15}\z' -or -not $seen.Add([string]$entry.number) -or [string]::IsNullOrWhiteSpace($entry.name) -or $entry.name.Length -gt 255){throw 'invalid_caller_directory'}}
 Write-TelephonyPrivateJson $file @{binding=$binding;expires_at=$value.expires_at;country_code=$value.country_code;entries=$value.entries}
}
function Get-TelephonyCallerDirectory {
 [CmdletBinding()]param([string]$DataRoot)
 try{
  $root=Resolve-TelephonyConnectionRoot $DataRoot;$file=Join-Path $root 'caller-directory.json'
  if((Read-TelephonySyncState $root).error_code -eq 'connection_revoked'){return $null}
  if(-not(Test-Path -LiteralPath $file) -or (Get-Item -LiteralPath $file).Length -gt 1MB -or ([IO.File]::GetAttributes($file) -band [IO.FileAttributes]::ReparsePoint) -ne 0){return $null}
  $value=[IO.File]::ReadAllText($file)|ConvertFrom-Json
  if($value.binding -ne (Get-TelephonyConnectionBinding -DataRoot $DataRoot) -or [DateTimeOffset]::Parse($value.expires_at) -le [DateTimeOffset]::UtcNow -or $value.country_code -notmatch '\A[1-9][0-9]{0,2}\z' -or @($value.entries).Count -gt 5000){return $null}
  $entries=[Collections.Generic.Dictionary[string,string]]::new([StringComparer]::Ordinal)
  foreach($entry in $value.entries){if($entry.number -notmatch '\A\+?[0-9]{7,15}\z' -or $entry.name.Length -gt 255){return $null};$entries.Add([string]$entry.number,[string]$entry.name)}
  return [pscustomobject]@{entries=$entries;country_code=[string]$value.country_code;expires_at=[string]$value.expires_at}
 }catch{return $null} # Caller-number delivery must remain available if the optional name cache is unavailable.
}
Export-ModuleMember -Function Sync-TelephonyCallerDirectory,Get-TelephonyCallerDirectory
function Initialize-TelephonyPrivateDirectory {
 [CmdletBinding()]param([Parameter(Mandatory=$true)][string]$Path)
 return Resolve-TelephonyConnectionRoot $Path
}
function Send-TelephonyPrivateAudio($Connection,$Payload,[string]$Path){
 return Send-TelephonyPrivateMultipart $Connection $Payload @{audio=$Path} 'completions'
}
function Send-TelephonyPrivateMultipart($Connection,$Payload,[hashtable]$Files,[ValidateSet('completions','faxes')][string]$Action){
 Add-Type -AssemblyName System.Net.Http
 $handler=[Net.Http.HttpClientHandler]::new();$handler.AllowAutoRedirect=$false
 $client=[Net.Http.HttpClient]::new($handler);$client.Timeout=[TimeSpan]::FromSeconds(12);$client.MaxResponseContentBufferSize=16384
 $multipart=[Net.Http.MultipartFormDataContent]::new();$reply=$null
 try{
  [Net.ServicePointManager]::SecurityProtocol=[Net.SecurityProtocolType]::Tls12
  $client.DefaultRequestHeaders.Authorization=[Net.Http.Headers.AuthenticationHeaderValue]::new('Bearer',$Connection.token)
  $client.DefaultRequestHeaders.Accept.ParseAdd('application/json')
  foreach($key in $Payload.Keys){
   if($key -eq 'participant_extensions'){$index=0;foreach($number in @($Payload[$key])){if([string]$number -notmatch '\A[1-9][0-9]{2,5}\z' -or $index -ge 10){throw 'history_participants_invalid'};$multipart.Add([Net.Http.StringContent]::new([string]$number),($key+'['+$index+']'));$index++};continue}
   $value=if($Payload[$key] -is [bool]){if($Payload[$key]){'1'}else{'0'}}else{[Convert]::ToString($Payload[$key],[Globalization.CultureInfo]::InvariantCulture)};$multipart.Add([Net.Http.StringContent]::new($value),$key)
  }
  foreach($kind in $Files.Keys){
   if($kind -notin @('audio','original','document')){throw 'private_upload_field_invalid'}
   $maximum=if($kind -eq 'audio'){4MB}else{20MB};if((Get-Item -LiteralPath $Files[$kind]).Length -gt $maximum){throw 'private_upload_too_large'}
   $bytes=[IO.File]::ReadAllBytes($Files[$kind]);$content=[Net.Http.ByteArrayContent]::new($bytes)
   $mime=if($kind -eq 'audio'){'audio/wav'}elseif($kind -eq 'original'){'image/tiff'}else{'application/pdf'};$name=if($kind -eq 'audio'){'message.wav'}elseif($kind -eq 'original'){'original.tif'}else{'fax.pdf'}
   $content.Headers.ContentType=[Net.Http.Headers.MediaTypeHeaderValue]::new($mime);$multipart.Add($content,$kind,$name)
  }
  $reply=$client.PostAsync([uri]::new($Connection.server,('telephony/agent/'+$Action)),$multipart).GetAwaiter().GetResult()
  if(-not $reply.IsSuccessStatusCode){throw ('history_delivery_http_'+[int]$reply.StatusCode)}
  $json=$reply.Content.ReadAsStringAsync().GetAwaiter().GetResult();if($json.Length -gt 16384){throw 'history_acknowledgement_invalid'}
  return $json|ConvertFrom-Json
 }finally{if($reply){$reply.Dispose()};$multipart.Dispose();$client.Dispose();$handler.Dispose()}
}
function Send-TelephonyFaxHistory {
 [CmdletBinding()]param([string]$DataRoot,[string]$LabRoot)
 Import-Module (Join-Path $PSScriptRoot 'TelephonyFax.psm1') -DisableNameChecking
 $connection=Read-TelephonyPrivateConnection (Resolve-TelephonyConnectionRoot $DataRoot)
 return Sync-TelephonyFaxHistory -LabRoot $LabRoot -ExpectedBinding (Get-TelephonyConnectionBinding -DataRoot $DataRoot) -Deliver {param($event,$Files)
  $payload=[ordered]@{};foreach($key in @('external_id','direction','success','result_code','pages','source_number','destination_number','occurred_at')){if($null -ne $event.$key){$payload[$key]=$event.$key}}
   if($Files.Count){$ack=Send-TelephonyPrivateMultipart $connection $payload $Files 'faxes'}
   else{$response=Invoke-TelephonyHttp $connection 'faxes' 'POST' $payload $null;$ack=$response.Content|ConvertFrom-Json}
   if($ack.delivered -eq $true -and $ack.external_id -eq $event.external_id -and [long]$ack.fax_id -gt 0 -and $event.job_id){
    Import-Module (Join-Path $PSScriptRoot 'TelephonyFaxDispatch.psm1') -DisableNameChecking
    Complete-TelephonyFaxDispatch -DataRoot $DataRoot -LabRoot $LabRoot -Event $event -Acknowledgement $ack
   }
   return $ack
 }
}
Export-ModuleMember -Function Test-TelephonyAutomationAvailable,Send-TelephonyFaxHistory,Initialize-TelephonyPrivateDirectory,Write-TelephonyPrivateJson,Get-TelephonyConnectionBinding,Send-TelephonyCallHistory,Reset-TelephonyAppliedRevision, Get-TelephonyConnection,Connect-TelephonyAutomation,Sync-TelephonyAutomation,Complete-TelephonyConfiguration,Get-TelephonyPendingConfiguration,Set-TelephonyConfigurationError

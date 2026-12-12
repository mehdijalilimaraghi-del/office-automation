#requires -Version 5.1
$ErrorActionPreference='Stop'
function Repair-TelephonyZeroSyncState {
 [CmdletBinding()]param([Parameter(Mandatory=$true)][string]$StateRoot,[Parameter(Mandatory=$true)][string]$ExpectedBinding,[Parameter(Mandatory=$true)][scriptblock]$AssertIdle)
 $StateRoot=[IO.Path]::GetFullPath($StateRoot)
 if($StateRoot.StartsWith('\\')){throw 'Local service storage required.'}
 $sync=Join-Path $StateRoot 'Connection/sync-state.json';$profilePath=Join-Path $StateRoot 'PbxLab/lab-state.json';$connection=Join-Path $StateRoot 'Connection/connection.json'
 foreach($path in @($sync,$profilePath,$connection)){for($part=$path;$part;$part=[IO.Path]::GetDirectoryName($part)){if((Test-Path -LiteralPath $part) -and (([IO.File]::GetAttributes($part) -band [IO.FileAttributes]::ReparsePoint) -ne 0)){throw 'Redirected storage refused.'}}}
 & $AssertIdle
 $bytes=[IO.File]::ReadAllBytes($sync)
 if($bytes.Length -gt 1MB){throw 'Unexpected synchronization file size.'}
 if(@($bytes|Where-Object {$_ -ne 0}).Count -gt 0){
  try{$existing=[IO.File]::ReadAllText($sync)|ConvertFrom-Json -ErrorAction Stop}catch{throw 'Non-zero invalid JSON requires separate review. Nothing changed.'}
  if($existing -isnot [pscustomobject]){throw 'Unexpected synchronization shape. Nothing changed.'}
  return [pscustomobject]@{repaired=$false;backup=$null}
 }
 $profile=[IO.File]::ReadAllText($profilePath)|ConvertFrom-Json
 if($ExpectedBinding -notmatch '\A[a-f0-9]{64}\z' -or $profile.device_binding -ne $ExpectedBinding){throw 'Applied profile does not match the existing connection. Nothing changed.'}
 $revision=[string]$profile.configuration_revision
 if($revision -notmatch '\A[a-f0-9]{64}\z'){throw 'Verified applied configuration revision is required. Nothing changed.'}
 $hashes=@{};foreach($p in @($sync,$profilePath,$connection)){$hashes[$p]=(Get-FileHash -LiteralPath $p).Hash}
 $state=[ordered]@{applied_revision=$revision;configuration_revision=$revision;pending_revision=$null;pending_path=$null;error_code=$null;last_contact_at=$null}
 $backup=$sync+'.zeroed-'+[guid]::NewGuid().ToString('N')+'.bak';$temp=$sync+'.'+[guid]::NewGuid().ToString('N')+'.new'
 try{
  $json=[Text.UTF8Encoding]::new($false).GetBytes(($state|ConvertTo-Json))
  $stream=[IO.FileStream]::new($temp,[IO.FileMode]::CreateNew,[IO.FileAccess]::Write,[IO.FileShare]::None,4096,[IO.FileOptions]::WriteThrough)
  try{$stream.Write($json,0,$json.Length);$stream.Flush($true)}finally{$stream.Dispose()}
  & $AssertIdle
  foreach($p in $hashes.Keys){if((Get-FileHash -LiteralPath $p).Hash -ne $hashes[$p]){throw 'State changed during recovery. Nothing replaced.'}}
  [IO.File]::Copy($sync,$backup,$false)
  [IO.File]::Replace($temp,$sync,[Management.Automation.Language.NullString]::Value)
  return [pscustomobject]@{repaired=$true;backup=$backup}
 }finally{if(Test-Path -LiteralPath $temp){[IO.File]::Delete($temp)}}
}
Export-ModuleMember -Function Repair-TelephonyZeroSyncState

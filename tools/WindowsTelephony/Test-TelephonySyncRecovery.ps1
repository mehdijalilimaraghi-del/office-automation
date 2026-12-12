#requires -Version 5.1
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'TelephonySyncRecovery.psm1') -Force
$root=Join-Path $env:TEMP ('office-sync-recovery-test-'+[guid]::NewGuid().ToString('N'))
[void][IO.Directory]::CreateDirectory((Join-Path $root 'Connection'));[void][IO.Directory]::CreateDirectory((Join-Path $root 'PbxLab'))
$sync=Join-Path $root 'Connection/sync-state.json';$profile=Join-Path $root 'PbxLab/lab-state.json';$connection=Join-Path $root 'Connection/connection.json'
try{
 $binding='b'*64;$revision='a'*64
 [IO.File]::WriteAllText($profile,(@{configuration_revision=$revision;device_binding=$binding;accounts=@(@{password='synthetic-only'})}|ConvertTo-Json -Depth 5))
 [IO.File]::WriteAllText($connection,'{"protected_token":"synthetic-only"}')
 [IO.File]::WriteAllBytes($sync,[byte[]]::new(516));$zeroHash=(Get-FileHash $sync).Hash
 $profileHash=(Get-FileHash $profile).Hash;$connectionHash=(Get-FileHash $connection).Hash
 foreach($case in @('binding','busy','race','invalid')){
  [IO.File]::WriteAllBytes($sync,[byte[]]::new(516))
  $expected=$binding;$guard={};if($case -eq 'binding'){$expected='c'*64};if($case -eq 'busy'){$guard={throw 'Controlled active service'}}
  if($case -eq 'race'){$script:checks=0;$guard={$script:checks++;if($script:checks -eq 2){[IO.File]::WriteAllText($sync,'{"changed":true}')}}}
  if($case -eq 'invalid'){[IO.File]::WriteAllText($sync,'.')}
  $failed=$false;try{Repair-TelephonyZeroSyncState -StateRoot $root -ExpectedBinding $expected -AssertIdle $guard|Out-Null}catch{$failed=$true}
  if(-not $failed){throw ('Unsafe recovery accepted: '+$case)}
  if($case -in @('binding','busy') -and (Get-FileHash $sync).Hash -ne $zeroHash){throw 'Refused recovery modified zeroed file'}
 }
 [IO.File]::WriteAllBytes($sync,[byte[]]::new(516))
 $r=Repair-TelephonyZeroSyncState -StateRoot $root -ExpectedBinding $binding -AssertIdle {}
 $value=[IO.File]::ReadAllText($sync)|ConvertFrom-Json
 if(-not $r.repaired -or $value.applied_revision -ne $revision -or $value.configuration_revision -ne $revision -or $value.pending_revision -or $value.last_contact_at){throw 'Restored state is not the verified applied revision'}
 if((Get-FileHash $r.backup).Hash -ne $zeroHash -or (Get-FileHash $profile).Hash -ne $profileHash -or (Get-FileHash $connection).Hash -ne $connectionHash){throw 'Recovery changed protected input or backup bytes'}
 $hash=(Get-FileHash $sync).Hash
 $again=Repair-TelephonyZeroSyncState -StateRoot $root -ExpectedBinding $binding -AssertIdle {}
 if($again.repaired -or (Get-FileHash $sync).Hash -ne $hash){throw 'Valid state was rewritten'}
 Write-Output 'PASS:516 zero-byte recovery, exact backup, applied revision/binding verification, protected profile/connection preservation, valid-state idempotence; busy/wrong-binding/concurrent-change/nonzero-corruption refused. No real service or private credentials used.'
}finally{
 $resolved=[IO.Path]::GetFullPath($root);$prefix=[IO.Path]::GetFullPath($env:TEMP).TrimEnd('\')+'\office-sync-recovery-test-'
 if($resolved.StartsWith($prefix,[StringComparison]::OrdinalIgnoreCase)){Remove-Item -LiteralPath $resolved -Recurse -Force}
}

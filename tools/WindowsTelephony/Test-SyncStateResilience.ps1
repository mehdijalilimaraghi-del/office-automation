#requires -Version 5.1
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'TelephonyConnection.psm1') -Force -DisableNameChecking
$root=Join-Path $env:TEMP ('office-sync-resilience-'+[guid]::NewGuid().ToString('N'))
$data=Join-Path $root 'Connection';$lab=Join-Path $root 'PbxLab'
[void][IO.Directory]::CreateDirectory($data);[void][IO.Directory]::CreateDirectory($lab)
$module=Get-Module TelephonyConnection
& $module {function script:Get-TelephonyConnectionBinding {param($DataRoot) return ('b'*64)}}
$profile=Join-Path $lab 'lab-state.json';$sync=Join-Path $data 'sync-state.json';$connection=Join-Path $data 'connection.json'
[IO.File]::WriteAllText($connection,'{"server_url":"https://synthetic.test/","device_id":1,"name":"fixture","protected_token":"not-a-real-secret"}')
[IO.File]::WriteAllText($profile,(@{configuration_revision=('a'*64);device_binding=('b'*64);accounts=@(@{password='fixture-only'})}|ConvertTo-Json -Depth 5))
$profileHash=(Get-FileHash $profile).Hash;$connectionHash=(Get-FileHash $connection).Hash
foreach($bad in @('.','', 'null','[]','"text"','{"pending_revision":"invalid"}',(([string][char]0)*516))){
 [IO.File]::WriteAllText($sync,$bad,[Text.UTF8Encoding]::new($false));$hash=(Get-FileHash $sync).Hash
 $metadata=Get-TelephonyConnection -DataRoot $data
 if($metadata.state.applied_revision -ne ('a'*64) -or $metadata.state.pending_revision -or $metadata.state.pending_path -or $metadata.state.last_contact_at){throw 'Corruption recovery invented pending work/contact or lost verified applied revision'}
 $backups=@(Get-ChildItem -LiteralPath $data -Filter ('sync-'+$hash.ToLowerInvariant()+'.bak'))
 if($backups.Count -ne 1 -or (Get-FileHash $backups[0].FullName).Hash -ne $hash -or (Get-FileHash $sync).Hash -ne $hash){throw 'Corrupt bytes not retained exactly before replacement'}
 $again=Get-TelephonyConnection -DataRoot $data
 if(@(Get-ChildItem -LiteralPath $data -Filter ('sync-'+$hash.ToLowerInvariant()+'.bak')).Count -ne 1){throw 'Repeated read created unbounded backups'}
 & $module {param($p,$s) Write-TelephonyPrivateJson $p $s} $sync $metadata.state
 $restored=Get-TelephonyConnection -DataRoot $data
 if($restored.state.applied_revision -ne ('a'*64)){throw 'Recovered metadata did not persist safely'}
}
if((Get-FileHash $profile).Hash -ne $profileHash){throw 'Corruption recovery modified the applied profile/passwords'}
[IO.File]::WriteAllText($profile,'{"configuration_revision":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa","device_binding":"cccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccc"}')
[IO.File]::WriteAllText($sync,'.');$m=Get-TelephonyConnection -DataRoot $data
if($m.state.applied_revision -or $m.state.pending_revision){throw 'Different device binding trusted'}
[IO.File]::WriteAllText($sync,'{"error_code":"connection_revoked","applied_revision":null,"last_contact_at":null}')
$m=Get-TelephonyConnection -DataRoot $data
if($m.state.error_code -ne 'connection_revoked' -or (Test-TelephonyAutomationAvailable $m)){throw 'Valid revoked connection was revived'}
if((Get-FileHash $connection).Hash -ne $connectionHash){throw 'Pairing credentials changed'}
# Restore profile fixture to confirm no read operation changed passwords/profile.
[IO.File]::WriteAllText($profile,(@{configuration_revision=('a'*64);device_binding=('b'*64);accounts=@(@{password='fixture-only'})}|ConvertTo-Json -Depth 5))
if((Get-FileHash $profile).Hash -ne $profileHash){throw 'Profile fixture changed unexpectedly'}
'PASS: malformed/zero/empty/null/array/scalar sync state recovers without receiver crash; exact deduplicated backup, bound revision only, no pending/contact invention, revocation retained, credentials unchanged.'

$signal=Join-Path $root 'lock-ready';$pipeline=[PowerShell]::Create()
try{
 [void]$pipeline.AddScript('param($path,$signal) $stream=[IO.FileStream]::new($path,[IO.FileMode]::Open,[IO.FileAccess]::ReadWrite,[IO.FileShare]::None);try{[IO.File]::WriteAllText($signal,"ready");Start-Sleep -Milliseconds 150}finally{$stream.Dispose()}').AddArgument($sync).AddArgument($signal)
 $handle=$pipeline.BeginInvoke();$watch=[Diagnostics.Stopwatch]::StartNew();while(-not(Test-Path $signal) -and $watch.ElapsedMilliseconds -lt 3000){Start-Sleep -Milliseconds 5}
 if(-not(Test-Path $signal)){throw 'Lock fixture failed'}
 $m=Get-TelephonyConnection -DataRoot $data;$null=$pipeline.EndInvoke($handle)
 if($m.state.error_code -ne 'connection_revoked'){throw 'Transient file sharing lock replaced valid revocation'}
}finally{$pipeline.Dispose()}
'PASS: bounded retry through a real transient exclusive writer lock without treating it as corrupted JSON.'

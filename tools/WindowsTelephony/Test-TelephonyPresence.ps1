#requires -Version 5.1
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'TelephonyPresence.psm1') -Force
$profile=[pscustomobject]@{bind_address='127.0.0.1';accounts=@(
 [pscustomobject]@{extension='1001'},[pscustomobject]@{extension='1002'},[pscustomobject]@{extension='1003'},
 [pscustomobject]@{extension='2001';ring_strategy='simultaneous';ring_members=@('1001','1002')})}
$future=[DateTimeOffset]::UtcNow.AddMinutes(2).ToUnixTimeSeconds()
$reg=[pscustomobject]@{rows=@(@{reg_user='1001';realm='127.0.0.1';expires=$future},@{reg_user='1002';realm='127.0.0.1';expires=$future},@{reg_user='1003';realm='wrong';expires=$future},@{reg_user='office_modem';realm='127.0.0.1';expires=$future})}
$channels=[pscustomobject]@{rows=@(@{name='sofia/office_lab/1002@127.0.0.1';direction='outbound';callstate='RINGING';state='CS_ROUTING'})}
$states=@(ConvertTo-TelephonyPresence $profile $reg $channels)
if($states.Count -ne 4 -or $states[0].state -ne 'available' -or $states[1].state -ne 'ringing' -or $states[2].state -ne 'offline' -or $states[3].state -ne 'ringing'){throw 'Registration/ringing/group classification failed'}
$channels.rows[0].callstate='ACTIVE';$states=@(ConvertTo-TelephonyPresence $profile $reg $channels)
if($states[1].state -ne 'busy' -or $states[3].state -ne 'available'){throw 'Busy leg/group availability failed'}
$channels.rows[0].state='CS_HANGUP';$reg.rows[1].expires=0;$states=@(ConvertTo-TelephonyPresence $profile $reg $channels)
if($states[1].state -ne 'offline'){throw 'Expired/terminated channel remained active'}
if(($states|ConvertTo-Json -Compress) -match '127\.0|office_modem|expires'){throw 'Raw endpoint data leaked'}
Write-Output 'PASS: registration, ringing, busy, groups, expiry, terminated legs and minimal presence projection.'

# Optional presence failures must not rewrite connection/configuration state.
$failureRoot=Join-Path $env:TEMP ('office-presence-failure-'+[guid]::NewGuid().ToString('N'));[void][IO.Directory]::CreateDirectory($failureRoot)
$statePath=Join-Path $failureRoot 'sync-state.json';[IO.File]::WriteAllText($statePath,'{"pending_revision":"preserve-this-fixture"}')
$before=(Get-FileHash -LiteralPath $statePath).Hash
foreach($action in @('Presence','LocalPresence')){
 $result=& (Join-Path $PSScriptRoot 'Invoke-TelephonyOperation.ps1') -Action $action -DataRoot $failureRoot -LabRoot (Join-Path $failureRoot 'MissingLab')
 if($result.success -or $result.error_code -ne 'presence_unavailable' -or (Get-FileHash -LiteralPath $statePath).Hash -ne $before){throw 'Optional presence changed unrelated connection state'}
}
'PASS: both actual optional-presence worker failure paths preserve connection/configuration state.'

$crmChannels=[pscustomobject]@{rows=@(@{uuid='11111111-1111-4111-8111-111111111111';name='sofia/office_lab/1002@127.0.0.1';direction='outbound';callstate='RINGING';state='CS_ROUTING';cid_num='989360000001'},@{uuid='22222222-2222-4222-8222-222222222222';name='sofia/office_lab/1001@127.0.0.1';direction='outbound';callstate='ACTIVE';state='CS_EXECUTE';cid_num='1002'})}
$crm=@(ConvertTo-TelephonyCrmCalls $profile $crmChannels);if($crm.Count -ne 1 -or $crm[0].number -ne '989360000001' -or $crm[0].extension -ne '1002'){throw 'CRM projection must include only external recipient legs'}
$crmChannels.rows[0].state='CS_HANGUP';if(@(ConvertTo-TelephonyCrmCalls $profile $crmChannels).Count){throw 'Ended CRM leg leaked'}
'CRM live projection PASS'

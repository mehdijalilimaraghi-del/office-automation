#requires -Version 5.1
param([string]$RuntimeDirectory)
$ErrorActionPreference='Stop'
if(-not $RuntimeDirectory){$RuntimeDirectory=Join-Path $PSScriptRoot 'PbxLab'}
Import-Module (Join-Path $RuntimeDirectory 'PbxLab.psm1') -Force -DisableNameChecking
Add-Type -Path (Join-Path $RuntimeDirectory 'Normalize-Prompt.cs')
$root=Join-Path $env:TEMP ('office-waiting-level-'+[guid]::NewGuid().ToString('N'))
$null=New-PbxLabProfile -Root $root -BindAddress '127.0.0.1' -SipPort 15660
function Write-TestWave($Path,[int]$Amplitude,[switch]$Transient){
 $w=[IO.BinaryWriter]::new([IO.File]::Create($Path))
 try{
  $w.Write([Text.Encoding]::ASCII.GetBytes('RIFF'));$w.Write([int]32036);$w.Write([Text.Encoding]::ASCII.GetBytes('WAVEfmt '));$w.Write([int]16);$w.Write([int16]1);$w.Write([int16]1);$w.Write([int]8000);$w.Write([int]16000);$w.Write([int16]2);$w.Write([int16]16);$w.Write([Text.Encoding]::ASCII.GetBytes('data'));$w.Write([int]32000)
  for($i=0;$i -lt 16000;$i++){$value=[int16]($Amplitude*[Math]::Sin(2*[Math]::PI*730*$i/8000));if($Transient -and $i -eq 100){$value=[int16]29000};$w.Write($value)}
 }finally{$w.Dispose()}
}
foreach($case in @(@('quiet',1500),@('loud',20000),@('silent',0),@('noise',100),@('transient',1500))){
 $input=Join-Path $root ($case[0]+'.wav');$output=$input+'.out';Write-TestWave $input $case[1] -Transient:($case[0] -eq 'transient')
 $gain=[OfficePromptWave]::ConvertWaiting($input,$output)
 if($case[0] -eq 'quiet' -and ($gain -lt 3.9 -or $gain -gt 4)){throw 'Quiet gain not bounded at 4x'}
 if($case[0] -in @('loud','silent','noise') -and ((Get-FileHash $input).Hash -ne (Get-FileHash $output).Hash)){throw ('Unexpected change: '+$case[0])}
 $bytes=[IO.File]::ReadAllBytes($output);for($i=44;$i -lt $bytes.Length;$i+=2){if([Math]::Abs([int][BitConverter]::ToInt16($bytes,$i)) -gt 30000){throw 'Peak headroom exceeded'}}
 [OfficePromptWave]::Convert($input,$input+'.default');if((Get-FileHash $input).Hash -ne (Get-FileHash ($input+'.default')).Hash){throw 'Default converter changed PCM'}
 [void][OfficePromptWave]::ConvertWaiting($output,$output+'.again');if((Get-FileHash $output).Hash -ne (Get-FileHash ($output+'.again')).Hash -and $case[0] -ne 'quiet'){throw 'Level operation is not idempotent'}
}
# A very quiet asset may require multiple capped steps: migration must always use the original source once.
$waiting=Join-Path $root 'sounds/waiting.wav';Copy-Item (Join-Path $root 'quiet.wav') $waiting
$state=Read-PbxLabState $root;$state|Add-Member call_flow ([pscustomobject]@{audio=[pscustomobject]@{waiting=$waiting}}) -Force
$state|ConvertTo-Json -Depth 20|Set-Content (Join-Path $root 'lab-state.json') -Encoding UTF8
$hashes=@{};foreach($name in @('lab-state.json','accounts.html','conf/freeswitch.xml')){$hashes[$name]=(Get-FileHash (Join-Path $root $name)).Hash}
Initialize-PbxWaitingAudioLevel $root
if(@(Get-ChildItem (Join-Path $root 'sounds') -Filter '*.before-level-*').Count -ne 1){throw 'Original waiting asset backup missing'}
foreach($name in $hashes.Keys){if((Get-FileHash (Join-Path $root $name)).Hash -ne $hashes[$name]){throw 'Credentials or settings changed'}}
$levelHash=(Get-FileHash $waiting).Hash
Initialize-PbxWaitingAudioLevel $root
if((Get-FileHash $waiting).Hash -ne $levelHash){throw 'Repeated startup amplified audio again'}
Remove-Item -LiteralPath ($waiting+'.level-v1.sha256')
Initialize-PbxWaitingAudioLevel $root
if((Get-FileHash $waiting).Hash -ne $levelHash){throw 'Interrupted marker recovery amplified audio again'}
Copy-Item -LiteralPath (Join-Path $root 'quiet.wav') -Destination (Join-Path $root 'waiting.wav')
$configuration=[pscustomobject]@{type='office_telephony_configuration';schema_version=1;extensions=@([pscustomobject]@{number='1001'},[pscustomobject]@{number='1002'});ivr=[pscustomobject]@{enabled=$false;timeout_seconds=3;retries=2;operator_number='1001';choices=@();audio_file=$null};call_flow=[pscustomobject]@{ring_seconds=30;unavailable_action='hangup';operator_number=$null;voicemail_key='1';operator_key='0';menu_timeout=8;message_seconds=120;audio=[pscustomobject]@{waiting=[pscustomobject]@{file='waiting.wav';sha256=(Get-FileHash (Join-Path $root 'quiet.wav')).Hash.ToLowerInvariant()}}}}
$before=Read-PbxLabState $root
Import-PbxOfficeConfiguration -Root $root -Configuration $configuration -SourceDirectory $root
$after=Read-PbxLabState $root
foreach($account in $before.accounts){if(($after.accounts|Where-Object extension -eq $account.extension).password -ne $account.password){throw 'Import changed extension password'}}
$waiting=[string]$after.call_flow.audio.waiting
$levelHash=(Get-FileHash $waiting).Hash
if(-not(Test-Path -LiteralPath ($waiting+'.before-level-v1.wav'))){throw 'Import discarded original recording'}
Remove-Item -LiteralPath ($waiting+'.level-v1.sha256')
Initialize-PbxWaitingAudioLevel $root
if((Get-FileHash $waiting).Hash -ne $levelHash){throw 'Imported audio gained twice after marker recovery'}
$external=Join-Path $root 'quiet.wav';$externalHash=(Get-FileHash $external).Hash
$after.call_flow.audio.waiting=$external
$after|ConvertTo-Json -Depth 20|Set-Content (Join-Path $root 'lab-state.json') -Encoding UTF8
Initialize-PbxWaitingAudioLevel $root
if((Get-FileHash $external).Hash -ne $externalHash -or (Test-Path -LiteralPath ($external+'.level-v1.sha256'))){throw 'External source recording was modified'}
Write-Output 'PASS: waiting gain bounded, peak safe, loud/silent/noise unchanged, default converter unchanged, private original retained, credentials/config preserved.'
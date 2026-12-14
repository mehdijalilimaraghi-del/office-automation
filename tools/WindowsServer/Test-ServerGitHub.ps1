#requires -Version 5.1
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'ServerGitHub.psm1') -Force
$repo='example/office'
function Release([string]$Url='https://api.github.com/repos/example/office/releases/assets/123',[string]$Hash=('sha256:'+('a'*64))){[pscustomobject]@{draft=$false;prerelease=$false;assets=@([pscustomobject]@{name='OfficeAutomation-Server-Setup.exe';digest=$Hash;size=2048;url=$Url})}}
function Refuses([scriptblock]$Action){$ok=$false;try{& $Action|Out-Null}catch{$ok=$true};if(-not $ok){throw 'Untrusted update was accepted'}}
$asset=Get-ServerReleaseAsset (Release) $repo;if($asset.size -ne 2048){throw 'Valid metadata failed'}
foreach($url in @('http://api.github.com/repos/example/office/releases/assets/123','https://evil.invalid/repos/example/office/releases/assets/123','https://api.github.com/repos/other/repo/releases/assets/123')){Refuses {Get-ServerReleaseAsset (Release $url) $repo}}
Refuses {Get-ServerReleaseAsset (Release -Hash '') $repo}
$r=Release;$r.draft=$true;Refuses {Get-ServerReleaseAsset $r $repo}
$r=Release;$r.assets+=($r.assets[0]);Refuses {Get-ServerReleaseAsset $r $repo}
'PASS: exact repository, stable release, unique asset and required digest guards. No network download or installation executed.'
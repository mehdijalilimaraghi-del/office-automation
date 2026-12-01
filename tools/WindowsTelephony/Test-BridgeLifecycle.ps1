#requires -Version 5.1
param([string]$RuntimeDirectory)
$ErrorActionPreference='Stop'
if(-not $RuntimeDirectory){$RuntimeDirectory=$PSScriptRoot}
Add-Type -Path @((Join-Path $RuntimeDirectory 'VoiceDiagnostics.cs'),(Join-Path $PSScriptRoot 'VoiceDiagnostics.Tests.cs'),(Join-Path $RuntimeDirectory 'LocalSipAudioEndpoint.cs'),(Join-Path $PSScriptRoot 'VoiceBridgeLifecycle.Tests.cs'),(Join-Path $PSScriptRoot 'LocalSipAudioEndpoint.Tests.cs'))
[BridgeLifecycleChecks]::Run()
[LocalSipProtocolChecks]::Run()

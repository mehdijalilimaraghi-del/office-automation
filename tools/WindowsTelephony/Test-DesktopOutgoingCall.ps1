#requires -Version 5.1
param([Parameter(Mandatory=$true)][string]$EngineDirectory,[Parameter(Mandatory=$true)][string]$DspDirectory,[string]$RuntimeDirectory)
$ErrorActionPreference='Stop'
Add-Type -AssemblyName System.Windows.Forms
if(-not $RuntimeDirectory){$RuntimeDirectory=$PSScriptRoot}
$pbx=if(Test-Path -LiteralPath (Join-Path $RuntimeDirectory 'PbxLab.psm1')){$RuntimeDirectory}else{Join-Path $RuntimeDirectory 'PbxLab'}
Import-Module (Join-Path $pbx 'PbxLab.psm1') -Force -DisableNameChecking
Import-Module (Join-Path $RuntimeDirectory 'TelephonyLineRuntime.psm1') -Force -DisableNameChecking
Add-Type -Path @((Join-Path $RuntimeDirectory 'VoiceDiagnostics.cs'),(Join-Path $PSScriptRoot 'VoiceDiagnostics.Tests.cs'),(Join-Path $RuntimeDirectory 'LocalSipAudioEndpoint.cs'),(Join-Path $RuntimeDirectory 'ModemGreetingBridge.cs'),(Join-Path $RuntimeDirectory 'GreetingPrompt.cs'),(Join-Path $RuntimeDirectory 'GreetingModeComparison.cs'),(Join-Path $RuntimeDirectory 'ModemLineEcho.cs'),(Join-Path $RuntimeDirectory 'OutboundPbxControl.cs'),(Join-Path $PSScriptRoot 'PbxLab/tests/NativeSipSmoke.cs'),(Join-Path $PSScriptRoot 'PbxLab/tests/NativeOutgoingCall.cs'))
Import-Module (Join-Path $RuntimeDirectory 'TelephonyDesktop.psm1') -Force -DisableNameChecking
$root=Join-Path $env:TEMP ('office-desktop-outbound-'+[guid]::NewGuid().ToString('N'));$LabRoot=$root
$run=$null;$form=$null;$timer=$null
$global:DesktopTrialPorts=[Collections.Generic.List[object]]::new()
function global:New-TelephonyVoicePort([string]$Name,[int]$BaudRate){
 $port=[DiagnosticFakePort]::new();$port.NoRing=$true;$global:DesktopTrialPorts.Add($port);return $port
}
& (Get-Module TelephonyLineRuntime) {
 function script:New-TelephonyVoicePort([string]$Name,[int]$BaudRate){
  $port=[DiagnosticFakePort]::new();$port.NoRing=$true;$global:DesktopTrialPorts.Add($port);return $port
 }
}
try{
 $state=New-PbxLabProfile -Root $root -BindAddress '127.0.0.1' -SipPort 15660
 Set-PbxModemGateway -Root $root -Destination '1002'
 $configuration=[pscustomobject]@{schema_version=1;type='office_telephony_configuration';extensions=@([pscustomobject]@{number='1001';label='Caller';allow_outbound=$true},[pscustomobject]@{number='1002';label='Office';allow_outbound=$false});outgoing=[pscustomobject]@{enabled=$true;prefix='9'};ivr=[pscustomobject]@{enabled=$false;timeout_seconds=10;retries=2;operator_number=$null;choices=@();audio_file=$null}}
 Import-PbxOfficeConfiguration -Root $root -Configuration $configuration -SourceDirectory $root;$state=Read-PbxLabState $root
 & (Join-Path $pbx 'Start-PbxLab.ps1') -LabRoot $root -EngineDirectory $EngineDirectory -NoBrowser -HideConsole
 $DesktopMode=$true;$ReceiveCalls=$true;$CompareGreetingModes=$false;$Pcm16Modem=$false;$NominalTransmitVolume=$false;$LineEchoCancellation=$true
 $lineEchoLibrary=(Resolve-Path (Join-Path $DspDirectory 'libspeexdsp-1.dll')).Path
 $ports=@('COM_TEST');$stateProfile=$state;$reportFolder=Join-Path $root 'calls';[void][IO.Directory]::CreateDirectory($reportFolder)
 $run=@{profile=$state;useLocalGreeting=$false;session=$null;endpoint=$null;echo=$null;mutex=$null;stopping=$false;nextStart=$null;completedCalls=0;hasModemPort=$true;wantClose=$false;finished=$false;report=$null;desktopBusy=$false;pauseForConfiguration=$false}
 Initialize-TelephonyLineRuntime $run $state
 function Release-ReceiverLock {if($run.mutex){$run.mutex.ReleaseMutex();$run.mutex.Dispose();$run.mutex=$null}}
 $form=[Windows.Forms.Form]::new();$form.Opacity=0;$form.ShowInTaskbar=$false
 $start=[Windows.Forms.Button]::new();$start.Text='Start';$stop=[Windows.Forms.Button]::new();$stop.Left=100;$status=[Windows.Forms.Label]::new();$consent=[Windows.Forms.CheckBox]::new();$consent.Checked=$true
 $portChoice=[Windows.Forms.ComboBox]::new();[void]$portChoice.Items.Add('COM_TEST');$portChoice.SelectedIndex=0
 [void]$form.Controls.Add($start);[void]$form.Controls.Add($stop);$form.Show()
 $timer=[Windows.Forms.Timer]::new();$timer.Interval=200
 $errors=$null;$ast=[Management.Automation.Language.Parser]::ParseFile((Join-Path $RuntimeDirectory 'Start-ModemBridge.ps1'),[ref]$null,[ref]$errors);if($errors.Count){throw $errors[0]}
 $startNode=$ast.Find({param($n)$n -is [Management.Automation.Language.InvokeMemberExpressionAst] -and $n.Expression.Extent.Text -eq '$start' -and $n.Member.Value -eq 'Add_Click'},$true)
 $stopNode=$ast.Find({param($n)$n -is [Management.Automation.Language.InvokeMemberExpressionAst] -and $n.Expression.Extent.Text -eq '$stop' -and $n.Member.Value -eq 'Add_Click'},$true)
 $tickNode=$ast.Find({param($n)$n -is [Management.Automation.Language.InvokeMemberExpressionAst] -and $n.Member.Value -eq 'Add_Tick'},$true)
 $start.Add_Click($startNode.Arguments[0].ScriptBlock.GetScriptBlock());$stop.Add_Click($stopNode.Arguments[0].ScriptBlock.GetScriptBlock());$tick=$tickNode.Arguments[0].ScriptBlock.GetScriptBlock()
 $start.PerformClick();$watch=[Diagnostics.Stopwatch]::StartNew()
 while($watch.ElapsedMilliseconds -lt 8000 -and $run.session -and $run.session.Progress -ne 'waiting_ring'){[Windows.Forms.Application]::DoEvents();Start-Sleep -Milliseconds 10}
 if(-not $run.session -or $run.session.Progress -ne 'waiting_ring'){throw ('Receiver did not become ready: '+$status.Text+' '+$Error[0].Exception.ToString())}
 $caller=[NativeOutgoingCall]::Start($state.sip_port,'1001',$state.accounts[0].password,'901234567890',$false)
 $watch.Restart();$resumed=$false;$transitions=[Collections.Generic.List[string]]::new();$lastTransition=''
 while($watch.ElapsedMilliseconds -lt 25000){
  Update-TelephonyLineRuntime $run $start
  if($timer.Enabled){& $tick}
  [Windows.Forms.Application]::DoEvents()
  $transition=([string]$run.line.arbiter.State)+'/'+$run.line.direction+'/'+$run.session.Progress+'/pending='+[bool]$run.line.pending+'/active='+[bool]$run.line.active+'/status='+$status.Text
  if($transition -ne $lastTransition){$transitions.Add($transition);$lastTransition=$transition}
  if($global:DesktopTrialPorts.Count -ge 3 -and $run.session -and $run.session.Progress -eq 'waiting_ring'){$resumed=$true;break}
  if($caller.IsFaulted){throw ($caller.Exception.Flatten().InnerExceptions[0].ToString()+[Environment]::NewLine+($transitions -join [Environment]::NewLine)+[Environment]::NewLine+(@($Error|Select-Object -First 3|ForEach-Object {$_.Exception.ToString()}) -join [Environment]::NewLine))}
  Start-Sleep -Milliseconds 20
 }
 if(-not $resumed){throw ('Desktop did not resume incoming reception: '+$status.Text+'; ports='+$global:DesktopTrialPorts.Count+'; line='+$run.line.arbiter.State)}
 if(-not $caller.Wait(1000) -or -not $caller.Result.HangupAcknowledged){throw 'Originating SIP client did not hang up normally'}
 $reports=@(Get-ChildItem -LiteralPath $reportFolder -Filter '*.json'|ForEach-Object {[IO.File]::ReadAllText($_.FullName)|ConvertFrom-Json})
 $outgoing=@($reports|Where-Object {$_.direction -eq 'outgoing'})
 if($outgoing.Count -ne 1 -or -not $outgoing[0].result.DialAccepted -or -not $outgoing[0].result.CleanupConfirmed -or $outgoing[0].sip.ReceivedPackets -lt 10){throw 'Desktop outgoing journal/media evidence missing'}
 $stop.PerformClick();$watch.Restart();while($run.session -and -not $run.finished -and $watch.ElapsedMilliseconds -lt 8000){if($timer.Enabled){& $tick};Start-Sleep -Milliseconds 20}
 Write-Output 'PASS: actual desktop start/tick/stop handlers, idle receiver pause, authenticated outgoing request, simulated modem dial, native two-way audio, saved journal and automatic incoming rearm; no real modem or external call.'
}finally{
 if($run){Close-TelephonyLineRuntime $run;if($run.session -and -not $run.session.Completed){$run.session.Cancel();$watch=[Diagnostics.Stopwatch]::StartNew();while(-not $run.session.Completed -and $watch.ElapsedMilliseconds -lt 5000){Start-Sleep -Milliseconds 20}};if($run.mutex){$run.mutex.ReleaseMutex();$run.mutex.Dispose()}}
 if($timer){$timer.Stop();$timer.Dispose()};if($form){$form.Close();$form.Dispose()}
 if(Test-Path -LiteralPath (Join-Path $root 'lab-session.json')){& (Join-Path $pbx 'Stop-PbxLab.ps1') -LabRoot $root}
}

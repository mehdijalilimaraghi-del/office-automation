## RC8.9 installer maintenance

Install-TelephonyService.StopForUpdate -> TelephonyInstallerMaintenance.Request-TelephonyInstallerMaintenance -> normal maintenance with bounded ObservePending + existing Request-TelephonyRecoveryPause/Assert-TelephonyCleanPauseRecovery. Current request/ready ACK or strict current-engine pre-answer configuration pause is mandatory. Source tests:Test-InstallerMaintenance,Test-TelephonyCleanPauseRecovery,Test-TelephonyMaintenanceRace. Build-Installer embeds both internal modules; user receives only the EXE. Report:docs/V4_RC89_INSTALLER_MAINTENANCE_20261213.md.

## RC8.8 single installer and sync corruption

TelephonyConnection.Read-TelephonySharedBytes/Read-TelephonySyncState -> exact hash-addressed backup + device-bound applied revision fallback; Write-TelephonyPrivateJson -> WriteThrough/Flush(true)/atomic replacement. TelephonyServiceData covers new/existing service migration. Install-TelephonyService.Repair-TelephonyInstallerSyncState is invoked from verified staged setup via WindowsInstall.ServiceAction(root,action,scriptRoot), before old application replacement. No active-call guard is removed.

DesktopFont.SetApplicationIdentity + TelephonyDesktop/TelephonyServiceConsole use product AppUserModelID/window icon and real informational version; Setup/Installer shows the same version with RTL-safe boundaries. Tests: Test-SyncStateResilience, Test-InstallerSyncRecovery, Test-TelephonyServiceAction, Test-TelephonyServiceData, Test-TelephonyServiceVisual. Delivery is one EXE; no separate repair wrapper. Report:docs/V4_RC88_SINGLE_INSTALLER_20261213.md.

## RC8.6 maintenance cleanup

Ready recovery entry: TelephonyCleanPauseRecovery.Request-TelephonyRecoveryPause -> installed official maintenance request/acknowledgement; bounded old-worker cleanup-race polling routes only to existing strict blocked evidence. Test-TelephonyCleanPauseRecovery includes ready/transient-zero-call-busy/instance transitions and persistent-busy timeout; observation never authorizes stop.

TelephonyMaintenance.Update-TelephonyServiceMaintenance -> same-request owned cleanup guard -> Complete-TelephonyServiceSession pause ownership. Test-TelephonyMaintenanceRace red/green; native Test-TelephonyServiceRuntime polls cleanup. Old installed recovery: pinned Repair-CleanPausedService + TelephonyCleanPauseRecovery.Assert-TelephonyCleanPauseRecovery. See docs/V4_RC86_MAINTENANCE_RACE_20261212.md.

## RC8.5 stale session

Zeroed sync metadata: TelephonySyncRecovery.Repair-TelephonyZeroSyncState -> pinned Repair-ZeroSyncState wrapper -> installed Get-TelephonyConnectionBinding + applied profile revision. Test-TelephonySyncRecovery covers zero bytes, backup, profile preservation and refusal boundaries.

TelephonyConfiguration.Get-TelephonyOwnedPbxStatus -> unrelated PID/no-engine recovery; TelephonyStaleSession.Repair-TelephonyStaleSession -> pinned Repair-StaleServiceSession wrapper for old installed StopForUpdate path. Test-TelephonyStaleSession covers ownership and race boundaries; Test-TelephonyConfiguration supplies synthetic private binding. See docs/V4_RC85_STALE_SESSION_20261212.md.

## RC8.4 automatic offline operation

TelephonyConnection.Test-TelephonyAutomationAvailable -> service pending-Apply gate and desktop Apply controls/request guard. Start-TelephonyServiceWorker starts from local PBX state and logs redacted boot failures; TelephonyServiceConsole distinguishes local startup from server-offline reception. Test-TelephonyConnection covers offline/reconnect; Test-TelephonyServiceRuntime covers cached-profile automation-mode SIP calls. Evidence: docs/V4_RC84_OFFLINE_AUTOMATION_20261212.md.

## Service audio path repair — 2026-12-08

PbxLab imports call_flow audio with forward slashes. TelephonyServiceData.Convert-TelephonyServicePaths now canonicalizes separators; Initialize repairs existing service active configuration via Repair-TelephonyServicePaths rather than returning unchanged. Test-TelephonyServiceData covers slash paths, existing-state repair/idempotence and distinct service-SID audio access; original credentials/history stay intact. Targeted Repair-ServiceAudioPaths uses a pinned shared module and does not widen user-profile ACLs. Server helper-v2 verifies persisted approvals and reports reader snippets before invoking unchanged main deploy.

## RC8.2 accepted prompt duration — 2026-12-08

WavePromptValidator/Normalize-Prompt600sec -> GreetingPrompt.MaximumConfiguredSeconds -> ModemGreetingBridge initial/closed construction -> TelephonyServiceRuntime. Bridge had a hidden30sec limit; use the bounded600sec contract, retain over-limit rejection and codecs. Tests:ModemGreetingBridge.Tests and long-prompt service-factory case. External update wrapper/Stop-TelephonyForUpdate handle only fresh matched greeting failure with zero active calls; never kill orphan engine. See docs/V4_RC82_GREETING_LIMIT_20261208.md.

## RC8.1 module scopes — 2026-12-08

Install-TelephonyService imports PbxLab directly in installer scope. ServiceConsole directly imports connection/history/local-settings/fax; local-settings and fax-dispatch import their async operation dependencies. Test-ServiceModuleScopes executes actual caller import blocks in fresh runspaces for both source and flat payload. Do not mask missing module dependencies with globally preloaded fixture functions; mock in the real consumer scope. See docs/V4_RC81_INSTALLER_FIX_20261208.md.

## Current completion increment — 2026-12-07

- Domestic display: PhoneIdentityService::displayNumber, CallRecordController projection, Calls.vue, LocalSipAudioEndpoint::DisplayCallerNumber and trusted modem context Add-PbxCallerIdentity. Preserve raw office_external_number/CDR and directory normalization. Native identity checks must assert domestic SIP delivery and raw history together.
- Visible version: Start-ModemBridge reads the packaged launcher ProductVersion; no PowerShell-host version or hardcoded major-only label.
- Phonebook: Core ExternalParties/PhonebookAccessService + OrganizationDepartmentRoleService.PHONEBOOK; Telephony/PhonebookController -> Phonebook/Index,Edit.vue. Core contact mutation routes enforce configured unit responsibility. Only selected manager/delegate/settings-admin edit; no mailbox delegation. Independent contacts excluded from old organization-only Task/Correspondence selectors. PhonebookTest covers SQL Server nullable FK, rollback refusal and policy revocation.
- Presence: PresenceController -> ExtensionPresenceService (device/token/revision-bound cache; stale25sec -> unknown) -> shared useExtensionPresence/ExtensionPresenceBadge. Windows TelephonyPresence samples only minimal states; LocalPresence/Presence optional failure is state-neutral. Test-TelephonyPresence + CallHistoryTest.
- Internal transfer: PbxLab.Add-PbxInternalTransferRouting (*2, destination,#), authenticated internal side only, active allowlist/max10 chain, REFER remains disabled.20th CDR field participants -> TelephonyHistory -> capability-gated TelephonyConnection -> CallCompletionService -> CallParticipant. Historical participant canEnter/history scope survives reassignment; final mailbox remains private. Native Test-InternalTransfer and CallHistoryTest.
- Result distinction:21st optional private CDR field bridge_hangup_cause preserves extension busy/no-answer through announcements; old12/13/19/20 shapes readable. CallRecordController separate result counts/filter -> Calls.vue separate labels/cards. Test-TelephonyHistory/FaxOutbox + CallHistoryTest.
- Pre-login: Setup/WindowsInstall + Install-TelephonyService -> Service/ServiceHost -> Start-TelephonyServiceWorker -> TelephonyServiceRuntime + existing TelephonyLineRuntime. Separate TelephonyServiceConsole; TelephonyOperations has no WinForms. ProgramData protected migration/DPAPI via ServiceData; original state/passwords/token and pending CDR retained. Maintenance uses instance-bound idle acknowledgement; never auto-stop orphan engine. ServiceNetwork owns only app-bound LAN Private/Domain SIP/RTP rules. ServiceData/Runtime/Network/Action/CommandArguments/Visual and isolated Setup/Test-Installer cover boundaries; actual reboot/COM acceptance remains separate.
- Migrations:2026_12_07_090000_allow_independent_phonebook_contacts;2026_12_07_100000_create_telephony_call_participants. Backup/review approval required for production; tested SQL Server only. External-number forwarding remains deferred. Final verification/package: docs/V4_COMPLETION_20261207.md.

## RC7.3 caller-reception compatibility restored — 2026-12-06

RC7.9: VoiceDiagnostics.Run restored from7f2de753 plus CallerIdReceptionClass telemetry; CallerIdentity.Tests models voice-class initialization. Native identity checks cover SIP presentation plus CDR importer; RC7.8 history workers are retained.

## Prompt history delivery and unresolved caller identity — 2026-12-06

RC7.8: TelephonyHistory.Get-TelephonyHistoryStamp -> TelephonyDesktop.Request-TelephonyDesktopHistory -> Invoke-TelephonyOperation DeliverHistory. Test-TelephonyDesktop/HistoryDeliveryOperation/TelephonyHistory cover scheduling, worker isolation and durable facts. Check-CallerIdParser.ps1/cmd is standalone manual diagnostic with derived VoiceDiagnostics decoder artifact; no duplicate source tracked.

## Interrupted-call history and display timezone — 2026-12-05

RC7.7: CallRecordController index uses telephone display zone and local-day-to-storage filter conversion; CallHistoryTest adds interrupted-call/admin listing and UTC/Tehran boundary coverage. TelephonyHistory Import-TelephonyCallHistory preserves facts across empty/invalid voicemail, Test-TelephonyHistory covers seven stage/file outcomes and replay. No schema/permissions/API change.

## Data-class caller identity capture — 2026-12-05

RC7.6: VoiceDiagnostics.VoiceSession.WaitForIncomingCall and Run implement class0 ring/CID before class8; cleanup restores CID in class0. Start-ModemBridge projects CallerIdReceptionClass. CallerIdentity.Tests reproduces data-only CID and idle pauses; generic fake modems model data-ring independent of codec. ModemGreetingBridge.Tests updates stale office_after_greeting fixture only; production control unchanged.

## Caller name and number presentation — 2026-12-05

RC7.5: Calls.vue sourceNumber renders incoming number beneath name in history and voicemail dialog. LocalSipAudioEndpoint.Open adds number to display header, leaving numeric identity unchanged. Test-CallerIdentityNative asserts complete displayed value. Start-ModemBridge report projects existing CallerIdEnabled/RecordSeen/NumberDetected/WaitMilliseconds.

# V4 telephony code map

## Fax-start instruction — 2026-12-01

- Owner approved protocol3. CallFlowService::ROLES adds fax_ready; Scenarios.vue and TelephonyLocalSettings expose it. PbxConfigurationService requires3 only while this role exists, DeviceAgentController accepts1..3 and TelephonyConnection advertises3/downloads and verifies the asset.
- Add-PbxFaxConfiguration puts one optional manual instruction before entering fax media/rxfax. CNG callback goes through office_fax_auto only when auto-detection is enabled and marks readiness to skip speech. Do not synthesize a generic beep in place of real fax signalling.
- CallFlowTest covers private upload/download and protocol2 rejection/3 acceptance. Test-FaxReadyPrompt covers actual manual RTP audio/order and automatic bypass, including an extracted RuntimeDirectory. Connection/editor fixtures cover the role and version. Test-FaxGateway verifies unchanged T.30 document transfer.
- USER-GUIDE.fa.html includes real two-line send/receive acceptance and the limits of testing with a mobile phone. Installer is4.0.0-rc.2; update server before the connected client. No migrations or dependency changes.

## Release integration — 2026-11-30 (supersedes earlier pending notes)

- Groups/queues: Extension, PbxController/PbxConfigurationService, Extensions.vue; native Add-PbxRingGroups/Add-PbxQueues and Test-RingGroups. Additive Nov30 migrations add member JSON, bounded queue waiting and fax retry audit links.
- Hours/audio: CallFlowService/Controller, Scenarios.vue, TelephonyLocalSettings; Add-PbxBusinessHours embeds pinned timezones.conf.xml. Test-BusinessHours verifies open/closed routing, CallFlowTest covers validation and protocol gating.
- Caller identity: Core PhoneIdentityService, callerDirectory device endpoint, bound expiring TelephonyConnection cache, ICallerIdentityEndpoint and reversible formatted modem caller-ID mode. Test-CallerIdentity/Native and CallHistoryTest cover privacy, spoofing, expiry and replay.
- Fax desktop: TelephonyFax/TelephonyFaxDispatch, TelephonyLineRuntime, FaxPreparation/FaxDocument and OutgoingFaxAudioEndpoint. Test-FaxGateway/Detection/Outbox/Dispatch/Preparation/LineRuntime/Compose cover integrated paths. Physical-line fax remains owner acceptance.
- Release evidence: docs/V4_ACTIVE_COMPLETION.md. Preserve owner package manifests and scanner/OCR outputs. Owner authorized master/server transfer on2026-11-30.

## Active continuation — 2026-11-29

- Outbound: VoiceDiagnostics.TelephonyLineArbiter / VoiceSession.ForOutgoingCall, OutboundPbxControl.cs, TelephonyLineRuntime.psm1. Bind requests to authenticated extension/channel, preserve single-line ownership and accepted media. Track handled channel IDs so delayed snapshots cannot trigger a second attempt; Test-OutgoingReplay.ps1 is the deterministic regression.
- Configuration: PbxController::saveOutgoing and PbxConfigurationService::outgoing, Extension::allow_outbound, additive 2026_11_29_090000 migration. Both global and per-extension defaults deny outbound. No automatic paid calls in tests.
- Silence: no_input_action/no_input_number in web/local editors, service manifest and PbxLab importer. Repeat has no implicit transfer; transfer occurs on the first timeout. Invalid-input retry/operator remains separate. Test-IvrNoInput exercises both native behaviors, later keypad input and audible post-answer ringback; Test-IvrNoInputEditor exercises actual controls/tab persistence.
- Installer includes OutboundPbxControl.cs and TelephonyLineRuntime.psm1. Run extracted-package desktop/standalone/native checks. The earlier V4 entries below are historical; use current source and docs/V4_TELEPHONY_NEXT.md for remaining scope.

## Confirmed existing entry points

- app/Providers/AppServiceProvider.php conditionally registers TelephonyServiceProvider using config/telephony.php.
- app/Modules/Telephony/routes.php: isolated management and token-report routes. EnsureTelephonyEnabled also protects previously cached routes.
- app/Core/Settings/Services/SystemSettingsService.php: non-secret organization settings.
- app/Core/Users/Http/Controllers/UserController.php and app/Models/User.php: organization users; extension ownership must be explicit.
- app/Core/Departments/Models/Department.php: department context for scoped access.
- app/Modules/Notifications/Services/NotificationService.php: existing notification boundary.
- app/Http/Middleware/HandleInertiaRequests.php: frontend abilities.
- resources/js/Layouts/AuthenticatedLayout.vue: navigation and notifications.
- database/seeders/CorePermissionSeeder.php: permission catalog.
- tests/Feature: SQL Server-backed authorization and HTTP tests.

## V4 implementation and remaining scope

- Implemented: app/Modules/Telephony/Providers/TelephonyServiceProvider.php, routes.php, ModemController, ModemDiscoveryService and Discovery/Modem models. Driver contracts and audio integration remain pending.
- Implemented: resources/js/Pages/Telephony/Index.vue and Discovery.vue. Windows helper and installer: tools/WindowsTelephony. Tests: tests/Feature/Modules/Telephony.
- Pending UI: extensions/phone book, call history, recordings and PBX configuration.
- Dedicated additive migrations and integration tests for the selected supported PBX.
- Feature disablement must avoid registering telephony routes, jobs, listeners or navigation.
- Telephony must not query or require CRM data.

## Decisions needed before integration code

Owner update: PBX host is the existing modem PC, native Windows only; Linux and VM deployment are ruled out. Asterisk-specific deployment assumption is superseded. Evaluate a maintained native Windows provider/build; FreeSWITCH 1.11.4 official Windows package is now hash/signature verified; runtime installation and integration remain untested. Start with Inspect-TelephonyHost.ps1 / Inspect-Computer.cmd and WINDOWS-PBX.md.

The owner has no installed PBX. The modem is a Gnet FM56PCI with LSI PCI-SV92PP Soft Modem driver on another Windows computer. Obtain its capability report, then establish a non-production PBX environment and test the voice path. Do not assume that an Asterisk-compatible distribution exposes the same provisioning API. Read-only discovery comes before any changes to telephone routing.

## Acceptance

Real supported inbound/outbound call tests; authorization for logs/recordings; extension and trunk/queue/IVR behavior; disabled-module isolation; existing module regression checks. Never represent a fake driver as proof of a working PBX integration.

## Controlled audio diagnostic

- tools/WindowsTelephony/VoiceDiagnostics.cs: injectable serial AT engine, G.711 codec, DLE framing, local WAV and conservative acceptance gate.
- tools/WindowsTelephony/VoiceTest.ps1: explicit-consent incoming-call wizard; ModemHelper.ps1 opens it separately from discovery.
- tools/WindowsTelephony/Test-Audio.ps1 and VoiceDiagnostics.Tests.cs: no-hardware session regressions.
- ModemController helper ZIP and Install.ps1 include both runtime dependencies. Local audio results are not silently added to discovery uploads.

- VoiceSettings and CommandTrace in VoiceDiagnostics.cs: complete current-setting snapshots and versioned bounded diagnostics; VoiceTest automatically saves local schema v2 reports. First real owner attempt stopped before answering at current-format parsing; next report must retain that raw response.

- ParseFormat supports the actual descriptive LSI VSM? response, mapping only settable fields. VoiceDiagnostics.Tests includes exact-response session and restore coverage; helper v3 still needs live acceptance.

- RingDetector in VoiceDiagnostics.cs recognizes text and DLE-R ring events; waiting evidence is bounded. VEM/VDR/VLS queries are read-only and optional. Owner v4 report now confirms DLE-R input and local incoming audio acceptance with both human checks and cleanup. Next: PBX bridge, timing/sample-count review and remote-hangup validation; no production line certification.

- Install-PbxEngine.ps1 and Install-PbxEngine.cmd: pinned official core-only Windows engine installer, CheckOnly mode and no automatic line activation. Owner diagnostics now confirm core 1.11.4 installed, Manual/Stopped service and MSI 3010 reboot request; owner subsequently confirmed reboot and version display. Future provider/extension/migration work must support more extensions and another Windows machine.

- Installer path binding fix: resolve omitted MSI path in script body, pass explicit path from CMD and preserve exit status. Test-PbxInstallerPaths.ps1 guards Start-Process while testing Persian/spaced paths and missing root context.

- Actual engine binary is FreeSwitchConsole.exe per MSI File table. Collect-PbxInstallDiagnostics.ps1/.cmd gathers current state without repair or reinstall; English failure logs and Test-PbxInstallerReports.ps1 cover post-check failures with test-only doubles.

## Internal-call lab — 2026-11-22

- tools/WindowsTelephony/PbxLab: Configure/Start/Stop, PbxLab.psm1, isolated freeswitch.template.xml, private accounts page and password-free Collect-PbxLabDiagnostics; README.fa.md describes two-client acceptance.
- tests/Test-PbxLab.ps1: 16 checks with actual native SIP/RTP/hangup via NativeSipSmoke.cs. Expand-TrustedEngine.ps1/TrustedMsiCab.cs extract only the pinned engine for tests, never execute MSI.
- Owner reboot/version already confirmed; do not request another check. Next: physical LAN audio acceptance, application provider/ownership and modem timing/bridge. No V4 completion claim.

- Address-change recovery: Get-PbxLabLocalAddress/Sync-PbxLabAddress in PbxLab.psm1; Start uses the original profile with preserved credentials. Test-PbxLabAddress.ps1 covers seven migration and guard checks.

## Extension and IVR administration

- PbxController + PbxConfigurationService + WavePromptValidator: active ownership, private PCM WAV validation, configuration ZIP; extensions/ivr/configuration routes under existing gate. Extension model and 2026_11_22_120000 migration.
- Pages/Telephony/Extensions.vue, Ivr.vue, Components/TelephonyNav.vue; explicit apply workflow, no connection-status claim from database flags.
- PbxLab/Apply-OfficeConfig.*, Normalize-Prompt.cs, Import-PbxOfficeConfiguration and generated native IVR. Tests: PbxConfigurationTest.php, Test-OfficeProvisioning.ps1 and NativeSipSmoke.RunIvr.
- ModemTiming.ps1/Run-ModemTiming.cmd use VoiceDiagnostics sample windows and VoiceTiming; physical timing result precedes a modem media bridge. Owner LAN calls/audio/hangup already accepted; keep SIP Proxy including port.

- VoiceReceiveFraming/VoiceDecoder in VoiceDiagnostics.cs normalize evidence-proven 60/48 lag-10 repeated tails. Tests cover stream splitting, DLE, linear/tone pass-through, changed and partial framing; existing WAV replay recovered 96048 payload samples. Preserve distinction from untested live bridge/fax.

## Controlled incoming modem bridge

- LocalSipAudioEndpoint.cs + IVoiceAudioEndpoint/VoiceSession: local SIP/PCMU, streaming counters, bounded queues, no recording, cleanup. Setup uses Set-PbxModemGateway in PbxLab.psm1 with a dedicated exact-destination context.
- Prepare-ModemBridge.* / Start-ModemBridge.* and MODEM-BRIDGE.fa.md: owner-controlled one-call 60-second lab; package in storage/app/private/OfficeAutomation-ModemBridge, no embedded credentials.
- Test-BridgeLifecycle.ps1, VoiceBridgeLifecycle.Tests.cs, LocalSipAudioEndpoint.Tests.cs: lifecycle and protocol negatives. ModemBridge.Tests.cs + PbxLab/tests/Test-ModemBridge.ps1 + NativeSipSmoke.ReceiveGateway: actual native engine/fake modem/150 ms inband DTMF/phone BYE integration. Physical modem acceptance remains outstanding.

## Owner real-call gate and greeting helpers — 2026-11-23

Owner confirms real incoming two-way voice to 1002; physical greeting/keys/hangup remain pending. Record-IvrGreeting.ps1/PromptRecorder.cs record a bounded explicit WAV independently of the PBX host. Enable-ModemIvr.ps1 selects a supplied WAV or reuses the enabled menu, preserves all accounts/secrets, uses existing conversion/import/gateway functions and restores protected configuration on failure. Test-IvrActivation.ps1 covers routes, extra accounts, secrets, reuse and invalid-file rollback. Windows mixer session mute is a workaround only; do not disable Multiplicity/global sound.

## Controlled transmit level

VoiceTransmitLevel in VoiceDiagnostics.cs plus optional VoiceSession constructor argument: supported/current VGT, post-codec readback, safe restoration and report fields. Start-ModemBridge-NominalVolume.cmd opts into 128; regular mode untouched. VoiceBridgeLifecycle.Tests.cs / DiagnosticFakePort cover actual LSI evidence and failure/cancel/nonmutation/readback cases. Physical loudness acceptance remains pending.

## External playback metering

AudioLevelMeter / SipBridgeMetrics in LocalSipAudioEndpoint.cs provide numeric-only PBX input and unchanged modem-playback levels/fill counters. LocalSipAudioEndpoint.Tests.cs covers known PCMU/silence levels; ModemBridge.Tests.cs compares with decoded serial bytes on the native PBX/fake modem. Owner rejected VGT 128 as quieter; use regular launcher pending hardware evidence, no further guessed gain.

## Optional PCM16 modem format

VoiceCodec.FindPcm16/Pcm16FromMuLaw and VoiceDecoder PCM pairing adapt only serial media; SIP stays PCMU. VoiceSession optional format constructor verifies advertisement/readback and restores existing settings. Start-ModemBridge-Pcm16.cmd / -Pcm16Modem opts into 230400-baud PCM; baseline unchanged. VoicePcm16.Tests.cs/Test-Pcm16.ps1 and ModemBridge.Tests.cs native integration cover conversion, framing, cleanup and both formats. Test-ModemBridge.ps1 -Pcm16 uses a fresh profile per format; real line loudness pending.

## Failed PCM pilot / driver evidence

Owner PCM report failed timing before any PBX packets; do not promote/repeat hardware trial. VoiceSession elapsed-on-failure and phase maxima plus blocking-write regression fix diagnostic gaps without changing media/guard. tools/WindowsTelephony/DriverVoiceEvidence contains read-only installed PNP/VoiceProfile/WaveDriver/command evidence collector, mock filtering tests and README; no registry/modem mutation. Hardware driver evidence is next, not another guessed volume.

## Flow-control synchronization

IVoiceFlowControlPort/SerialVoicePort/VoiceSession preserve acknowledged IFC mode and synchronize Windows handshake; no unconditional disabling. VoiceBridgeLifecycle.Tests covers 2,2,0,0,unsupported mode and host setup failure. Diagnostic/native fixtures implement host-flow capability; media and codec unchanged. Actual greeting improvement pending; reference mgetty setup is not a device-specific numeric profile.

## Same-call VTX/VTR comparison

GreetingModeComparison.cs implements IGreetingModeComparison with bounded current-prompt read, equal padded frames and source hash. VoiceSession VTX→DLE-ETX→VTR transition and cleanup; normal endpoints unchanged. Compare-ModemGreetingModes.cmd opts into shared UI, skips PBX connection, and writes a distinct nonrecording report. Test-GreetingModeComparison.ps1 covers identical audio, controls, timing and cancellations. Owner flow correction failed to improve loudness; physical mode comparison pending, not a certified fix.

## Initial VTX greeting handoff

GreetingPrompt.cs shared bounded source; ModemGreetingBridge.cs wrapper and fixed loopback GreetingCallControl; LocalSipAudioEndpoint opt-in authenticated parked dialog, UUID/Call-ID binding and parked keepalive without playback meter inflation. PbxLab.psm1 private parked/menu routes clone original choices/retries, skip first greeting only, preserve credentials and backup on upgrade. Start-ModemBridge normal IVR picks new path; comparison stays separate. Test-ModemGreeting.ps1 plus native Test-ModemBridge.ps1 -LocalGreeting; physical integrated acceptance pending.

## Initial-message keypad / barge-in

VoiceDigitDetector in VoiceDiagnostics.cs spans media and stop replies, preserving DLE framing without audio false positives. ModemGreetingBridge owns early queue, greeting interruption, RX warmup and event-vs-inband handoff; GreetingCallControl waits IVR and relays bounded own-channel keys only. PbxLab adds private event-only menu context and profile vtx_initial_v2. Test-ModemGreeting covers mid-message/stop-gap/early-duplex cases and escaping; native Test-ModemBridge -LocalGreeting -BargeIn validates one key routes in the same call. Volume accepted; physical keypad correction pending.

## Duplex downlink transport

LocalSipAudioEndpoint.cs owns RtpPlayoutBuffer/PlayoutMetrics (ordering, bounded jitter/PLC, media epochs, per-second levels). Test-RtpPlayout.ps1 reproduces FIFO gaps with deterministic packets. PbxLab.psm1 scopes timestamp rewriting to modem and receive buffering to its called leg; vtx_initial_v3 triggers safe profile upgrade. NativeSipSmoke.ReceiveGateway uses monotonic media pacing. Greeting/keypad paths remain covered; physical duplex level/continuity pending, not certified from aggregate source RMS.

## Optional modem line echo

VoiceDiagnostics.cs owns IVoiceDuplexProcessor lifecycle. ModemLineEcho.cs implements pinned native DSP and sample-paired bounded queues; ModemLineEcho.ps1 stages only the verified local library. Start-ModemBridge-LineEcho.cmd opts in; default launcher is unchanged. Prepare-LineEchoDsp.ps1 pins the official package; licenses/SpeexDSP-LICENSE retains attribution. Test-ModemLineEcho, Test-LineEchoSetup, Test-BridgeLifecycle and native Test-ModemBridge -DspDirectory cover this path. Hardware acceptance remains pending.

## Graph navigation and current acceptance

Use the local Graphify graph to trace VoiceSession, ModemLineEcho, ModemGreetingBridge and PbxConfigurationService, then verify actual source/test contracts. Refresh with scripts/Update-ProjectGraph.ps1. Owner accepted the line-echo trial and requested the full V4 scope including outbound/history/fax. Continuous incoming reception remains the next dependency; do not equate the current one-call test with a daily receiver or completed V4.

## Continuous receiver

Start-OfficeTelephony.cmd selects ReceiveCalls in Start-ModemBridge.ps1. VoiceSession.ForIncomingCalls and IncomingReception own long-call limits and safe rearm decisions. Test-IncomingReceiver exercises real-DSP fake sessions; Test-IncomingReceiverUi executes actual UI handlers without hardware; native Test-ModemBridge -Receiver uses two calls against one PBX. UI timers must restart on rearm and skip already completed sessions while the rearm deadline is pending. Private local journals are not web call history. Physical caller-disconnect/long-run acceptance and the rest of V4 remain pending.

## Private history and unit responsibility — 2026-11-29

- Server: TelephonyAccessService, CallCompletionService, ConfigurationRevision/CallRecord/UnitResponsibility, CallRecordController and UnitTelephonyController. Device completion route is token-authenticated; private audio uses mailbox-only authorization.
- UI: Telephony/Calls.vue and UnitSettings.vue; shared telephony_access capability exposes history without management permissions. CallHistoryTest covers historical ownership, idempotence, assignment and private audio.
- Windows CDR capture, local mailbox and retry upload remain pending. Do not infer completed delivery from server intake tests.

## Durable Windows history and phone directory

- PbxLab.Add-PbxHistoryConfiguration/Initialize-PbxHistoryConfiguration and Start-PbxLab upgrade stopped existing profiles additively. TelephonyHistory.psm1 owns private durable facts, upload acknowledgements/errors and the native history dialog. Invoke-TelephonyOperation and TelephonyDesktop integrate independent/connected polling without suspending the line coordinator during network work.
- Core ExternalParties.Services.PhoneIdentityService projects active phones and unique identity; Telephony DirectoryController/Directory.vue reuse external_parties.view. CallCompletionService snapshots a unique caller name without changing replay payload identity.
- Test-TelephonyHistory, Test-TelephonyHistoryUi, Test-TelephonyConnection and CallHistoryTest cover these paths. Recording, fax and live caller identity propagation are separate gates.

## Fax dispatch delta — 2026-11-29

- FaxDispatchController / FaxDispatchService / FaxJob and additive180000 migration own private source queue, scoped claim/start/result acknowledgement and uncertain-result review. FaxDispatch.vue is the separate send/status page. FaxTest currently8/119 passing, full Telephony before letter delta48/589.
- Windows TelephonyFaxDispatch.psm1 persists claim/attempt before network/serial boundaries, retains sources and completes via fax outbox acknowledgement. New OutgoingFaxAudioEndpoint + office_fax_send XML context operate the authenticated native gateway; ForOutgoingFax consumes only FaxSend leases and bypasses voice DSP. Native Test-FaxGateway passed one-page send/receive over G.711 RTP, no modem or paid call. Test-FaxPreparation and Test-FaxDispatch passed multi-page Windows PDF conversion and crash/replay boundaries.
- FaxController::prepareLetter calls the public Correspondence IncomingLetterPreparationService; ScannerStagingService::stagePdf preserves source and yields a user-bound30-minute form attachment. No automatic letter registration. Create.vue consumes preparedPdf; final browser/UI regression pending.
- Local fax settings and virtual IVR key destinations pass actual editor controls/save test; fax screenshot reviewed. Full local outgoing compose/status and coordinator integration tests remain active work. Do not declare full V4 completion.

## RC3 waiting media and cleanup — 2026-12-01

PbxLab.Add-PbxConfiguredWaitingMedia owns custom ringback/transfer_ringback/ignore_early_media for personal/group routes. Test-WaitingAudio verifies the distinct selected WAV under180/183/group183, including extracted runtime. VoiceDiagnostics.VoiceSession closes SIP before serial disposal; VoiceBridgeLifecycle.Tests reproduces blocked-driver close. Start-ModemBridge reports CleanupMilliseconds/PbxCloseMilliseconds/PortCloseMilliseconds/HangupSignalUtc. Native regressions pass; physical hangup timing remains acceptance work.

## Retained profile / restart investigation — 2026-12-02

Initialize-PbxHistoryConfiguration upgrades missing custom waiting actions even at unchanged manifest revision. Test-WaitingUpgrade and Test-WaitingAudio -LegacyProfile cover existing XML; Setup/Test-Installer hashes real sibling profile credentials. Collect-WaitingAudio reads startup/listener/media/credential-change counts without secrets. Live ESL timeout, missing waiting audio and post-install password report still require device evidence.

## Power loss and full-path waiting tests — 2026-12-02

Repair-TelephonyPowerLoss / Test-PowerLossRecovery own zero-cache recovery with retained original and no synthetic applied ack. Start-PbxLab / Test-PbxStartupDiagnostics record private native logs and safe preflight metadata; Start-ModemBridge aborts on child startup failure. Test-ModemBridge -WaitingAudio verifies880Hz at fake serial output via local hardware/inband keypad; AutoFax+DspDirectory reproduces enabled processing. Live startup/audio causes still need device confirmation.

Get-PbxLabLocalAddress explicitly rejects a Duplicate configured address before fallback; Test-PbxLabAddress asserts profile preservation even with another unique candidate. The owner device's duplicate address is the confirmed startup cause; router/DHCP correction is external work in progress.

## Live ringing timeline — 2026-12-02

Watch-WaitingCall uses loopback read-only ESL snapshots of the bound office_modem channel; no general API, call control or audio capture. Test-ModemBridge WaitingMilliseconds/GreetingSeconds cover16s ringing and20s greeting in Receiver mode. Current live issue remains10s ORIGINATOR_CANCEL versus30s setting; analog audibility is not established by nonzero playout metrics.

## RC6 real modem path and Windows lifecycle — 2026-12-03

- LocalSipAudioEndpoint Max-Forwards, ModemGreetingBridge.GreetingCallControl hardware ivr/record keys, VoiceDiagnostics CallerIdDetector/RemoteBusyDetector and caller metadata; Test-ModemMailbox/CallerIdentity/RemoteBusy exercise actual path and bounded detection.
- Setup/WindowsInstall.cs + Installer/Launcher implement fixed per-user installation, staged replacement/rollback, HKCU app/uninstall/startup and legacy migration. Setup/Test-Installer isolates registry and preserves private profile/pairing; diagnostic/recovery helpers accept fixed and legacy layouts.
- CallerDisplayService + CallFlowController caller-display action, DeviceAgentController minimal directory and CallCompletion snapshot; Core PhoneIdentityService public department/position; Scenarios caller tab/preview; CallHistoryTest validates formatting, injection/permission/privacy and historical/new-name behavior.

RC7: WindowsInstall registered/Program Files destination and SID guard; Installer folder picker/elevated copy worker; Launcher elevated uninstall; Test-InstallPaths validation and registered-path diagnostic helpers.

RC7.1: Installer pre-elevation runtime check; WindowsInstall Persian busy guidance; Stop-TelephonyForUpdate.ps1/cmd and Test-StopForUpdate owned engine/call-state guards.

RC7.2: Setup/SetupTrace.cs + Installer.Extract/Core primary/secondary exception tracking; Setup/Test-Installer asserts diagnostic log; Install-Telephony-WithReport.cmd + Collect-InstallerLog.ps1 collects real-run report.

RC7.3: VoiceDiagnostics.VoiceSession ReadRingDiagnostics/LineSelection/ReleaseVoiceLine and result hook fields; VoiceDiagnostics.Tests fake line state/sticky/rejected cases. Real business-hours finding is Windows clock skew, not a schedule mapping change.

RC7.4: Core PhoneIdentityService.normalize + LocalSipAudioEndpoint.CallerName; TelephonyHistory.Sync queue retry ordering; TelephonyConnection multipart status/directory status wrapper; CallHistoryTest/NativeCaller/History/VoicemailUpload/CallerDirectoryStatus tests.

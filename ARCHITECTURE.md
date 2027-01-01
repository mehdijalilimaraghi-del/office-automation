## External party response

The external-party service eager-loads the department’s manager contact and custom fields. The Vue page consumes Eloquent’s snake-case relationship keys.

## Telephony date controls

Call history uses the shared JalaliDatePicker. Its layout sizing is scoped to the call filter form.

## Role permission persistence

Role synchronization locks the role and verifies permission IDs and scopes inside the database transaction before recording the audit event. The editor reloads the saved role response.

## Windows server package — 2026-12-14

WindowsServer uses the existing native .NET Framework wrapper/PowerShell approach. One EXE embeds verified application/runtime/prerequisite files; programs and shared data are separate. IIS activation follows verified backups and exact migration bytes. GitHub updates require stable official asset metadata/digest and scoped HTTPS redirects. Request/connection secrets use DPAPI/admin-SYSTEM storage; no GitHub token is persisted.

## Activation runtime follow-up — 2026-12-14

Activation retains protected PHP probes and adds validated bundled curl/gd/intl directives only when absent. Candidate php.ini is loaded before installation; original bytes are backed up and restored if post-write load fails. Only pools hosting this OfficeAutomation release tree are recycled using IIS ServerManager; reruns recycle again to refresh FastCGI. No dependency versions or cookie settings change.

## Approved publication — 2026-12-14

Publication retains the existing clean source-commit worktree -> Composer production install -> locked npm build -> artifact repository -> server backup/migration approval/IIS switch pipeline. No framework/API/data architecture is changed for release. Existing data/private storage/APP_KEY are retained; migrations are additive and automatic down/restore is not part of activation.

## RC8.9 integrated maintenance — 2026-12-13

TelephonyInstallerMaintenance composes existing normal request/acknowledgement and strict TelephonyCleanPauseRecovery proof. Optional ObservePending keeps the existing maintenance lease alive through temporary busy; it never grants stop permission. Default callers retain fail-fast behavior. Ownership, current engine, same service instance, active-call and cleanup guards remain mandatory.

## RC8.8 single installer and startup recovery — 2026-12-13

RC8.8 keeps the existing Windows service/PowerShell worker architecture. The verified EXE extracts staged new maintenance logic before preparing the old installation, then uses normal guarded pause/replace/register/resume. Sync metadata is bounded/validated and backed up before fallback; only an existing device-bound profile restores applied revision. WriteThrough + Flush(true) precedes atomic replacement. Product AppUserModelID and window icon separate desktop branding from its internal host process.

## V8–V9 implementation — 2026-12-13

Intelligence uses source ACLs, transactional event/run/integration outboxes, encrypted provider secrets, scoped SLA policies, current permission/revision checks and bounded/idempotent retries. CRM live data is a separate encrypted25-second cache, never general presence; optional capability-negotiated agent reports preserve standalone PBX. Shared TaskTemplateService serves V6/V8. V9 Support/Operations and OperationalReadinessServiceProvider add best-effort scheduler/worker telemetry, redacted readiness, reversible query indexes, guarded local-test recovery and dry-run retention without new permanent service dependencies. Owner-approved vue-tsc3.4.1 replaces vue-tsc2 only in the build toolchain; application framework/API/data architecture is unchanged.

## RC8.6 maintenance cleanup — 2026-12-12

Recovery helper uses official acknowledged maintenance for ready/zero-call state. After request failure, transient busy with zero calls is observed for at most8sec, never used to authorize stop; persistent busy/active calls/new instance refuse. Only acknowledged pause or strict proven clean blocked state permits normal stop. Red/green transition and timeout tests pass; no installer payload change. Actual owner execution pending. See the RC8.6 report.

Owned maintenance cleanup was wrongly reclassified as busy, clearing pause intent and blocking a clean receiver. Preserve ownership until confirmed cleanup; never relax active-call/line/apply guards. Red/green race test and native SIP/simulated-modem runtime pass. Pinned old-runtime recovery requires fresh blocked state, exact owned engine, zero calls and current-engine confirmed pre-answer pause; normal stop only. Actual modem-host installation remains pending. See docs/V4_RC86_MAINTENANCE_RACE_20261212.md.

## RC8.5 stale process identity — 2026-12-12

Follow-up: owner diagnostic proves Connection/sync-state.json contains516 zero bytes; profile and pairing JSON are valid. Targeted pinned Repair-ZeroSyncState restores only sync metadata from a matching applied profile, preserving exact backup/credentials/history and refusing active/racing state. Native recovery tests pass; actual owner recovery pending. Details in docs/V4_RC85_STALE_SESSION_20261212.md.

Owner diagnostic confirms stale engine PID reused by PowerShell, with no PBX engine. Ignore unrelated PID only when no engine exists; preserve strict ownership/active-call guards. Targeted pinned recovery archives stale session only after normal service stop and race checks; no profile/password reset. See docs/V4_RC85_STALE_SESSION_20261212.md for exact test limitations and delivery. Actual modem-host repair/install remains pending.

## Automatic offline telephony — 2026-12-12

Windows telephony distinguishes durable pairing from recent server reachability via Test-TelephonyAutomationAvailable. Only pending configuration interruption uses that reachability gate; receiver startup remains local and synchronization remains asynchronous. See docs/V4_RC84_OFFLINE_AUTOMATION_20261212.md.

## V5 implementation — 2026-12-12

V5 now has10 sales tables in four additive migrations, including immutable invoice subject/reference/root and permanent acceptance timestamp. SalesDocumentService and TaxOutbox coordinate root-before-document/dispatch locks; profile lock precedes root when fiscal state is involved. Delayed inquiries are generation-checked under the same root lock. PHP TaxJose/TaxApiClient use RS256 and RSA-OAEP-256/A256GCM; no C# product bridge. See docs/V5_IMPLEMENTATION_20261212.md.

## V5 planning history — superseded by implementation above (2026-12-11)

Owner clarification:tax submission must be direct using official organization SDK/docs, not a paid intermediary. Official page23030/source2.0.32 inspected statically; see docs/TAX_DIRECT_INTEGRATION_REVIEW_20261211.md. No tax API call, real invoice or architecture change performed. Earlier provider-document requests below are superseded by this clarification.

Navigation source review identifies duplicated header/mobile/sidebar definitions and inconsistent state/styles. Proposed shared navigation definition must preserve server authorization and reuse existing icons/components. Proposed V5 consumes existing external parties, tasks/workflows/documents; tax adapter contract remains undecided pending docs.

## Publication handoff — 2026-12-09

Dec9 release uses existing source-master to isolated production build to artifact branch workflow. Additive migrations are destination-extension fax fields and five unit_email tables. Server helper validates artifact54e72db3 and exact reviewed migration bytes, retaining permanent backup/migration/IIS gates.

## Unit email module — 2026-12-09

EmailServiceProvider registers authenticated module routes and IMAP/SMTP interface adapters. EmailAccess and EnsureEmailSchema protect unit boundaries and keep other modules usable before additive tables are installed. Webklex/php-imap6.2.0 is the only new Composer package; Symfony SMTP was already present. Five SQL Server tables store encrypted account credentials, delegates, versioned drafts, private attachment metadata and mutation activities; incoming content is read remotely. Isolated sandbox/CSP HTML viewing blocks active content and remote trackers. Durable sending/needs_review/sent states prevent automatic duplicate sends. See the email code map and docs/UNIT_EMAIL_20261209.md.

## RC8.1 installer module-scope correction — 2026-12-08

Confirmed follow-up:the live service exception is an accepted configured greeting exceeding a hidden30-second playback limit; server/normalizer allow600. RC8.2 aligns initial/closed playback with that bounded contract. See docs/V4_RC82_GREETING_LIMIT_20261208.md for tests, safe failure-loop upgrade and actual acceptance boundary. Server follow-up:production approvals use artifactfea0d6c2, not source master22d89375; corrected helper/test are in tools/Deployment and publication evidence. Fresh evidence confirms RC8.2 and a new WAV access failure:forward-slash stage paths were not remapped from the original profile. Canonical path repair, including already-migrated state, is tested; targeted repair awaits live result. Server approval readback/reader diagnostics are pending; no migration/IIS success is claimed.

Owner RC8 install failed before service registration because PBX commands were only nested imports. Direct consumer dependencies and fresh-runspace/package checks are corrected in RC8.1; see [installer fix evidence](docs/V4_RC81_INSTALLER_FIX_20261208.md). Preserve service private data and original user state; no server or database change is needed for this installer-only fix. Actual modem-host installation/reboot acceptance remains separate.

## V4 active implementation — 2026-12-07

Latest implementation and evidence: [V4 completion checkpoint](docs/V4_COMPLETION_20261207.md). Domestic display, trusted internal names, Core phonebook responsibility/independent contacts, ephemeral presence and internal-only transfer are implemented in source. Pre-login service/installer source and RC8 candidate are implemented;605 SQL Server tests/4371 assertions, TypeScript/Vite and native/isolated lifecycle checks pass. Distinguish code verification from actual pre-login/physical acceptance; see the checkpoint for final package evidence. On2026-12-07 the owner explicitly authorized master/server publication of this verified RC8 increment. External-number forwarding remains excluded. Track publication/activation separately in docs/V4_RC8_PUBLICATION_20261207.md.

## Pre-login telephony runtime boundary — 2026-12-06

Current lifecycle uses Start-ModemBridge.ps1/TelephonyDesktop.psm1 and user-session WinForms timers. Planned headless service must reuse line arbitration, accepted modem/audio behavior, history retry and idle-only configuration application. A service identity cannot directly decrypt existing CurrentUser DPAPI pairing: protected migration must preserve originals and restrict state access. Desktop becomes a management/status client; ownership must span Windows sessions. Proposed work, not implemented architecture.

## RC7.3 caller-reception compatibility restored — 2026-12-06

RC7.9 restores RC7.3 setup: enter voice class8, snapshot/configure audio and formatted CID, then wait for ring/CID before opening SIP. Cleanup preserves original settings. Number/name normalization and independent background durable-history upload remain unchanged; no schema/API/policy change.

## Prompt history delivery and unresolved caller identity — 2026-12-06

Get-TelephonyHistoryStamp reads only local active CDR metadata under existing path guards. Desktop samples the stamp, queues one background DeliverHistory on change and keeps pending changes while other operations run. Invoke-TelephonyOperation imports and delivers call/fax facts then returns before configuration sync; local History never uploads. Existing15s retry/config sync and media coordinator remain active. No public API/schema changes.

## Interrupted-call history and display timezone — 2026-12-05

CallRecordController uses config(telephony.timezone) for display and local-day boundaries, converted to config(app.timezone) for SQL comparison. CallCompletionService storage/serialization and permissions stay unchanged. TelephonyHistory catches only history_audio_invalid around recording validation, keeps source file, persists non-audio call fact and continues; unrelated I/O/security errors still propagate.

## Data-class caller identity capture — 2026-12-05

VoiceSession.WaitForIncomingCall is shared by existing generic path and pre-voice class0 identity path. Incoming ICallerIdentityEndpoint enters data class, enables/reversibly snapshots CID, captures ring/identity, then enters class8 and configures existing audio. Outgoing setup remains unchanged. Cleanup restores audio in voice mode, CID in data mode, and original class. CallerIdReceptionClass safe report metadata records acquisition class.

## Caller-ID reception investigation — 2026-12-05

Check-CallerIdReception.ps1/cmd is a standalone manual modem diagnostic, excluded from runtime installer. It compares FCLASS0/8, verifies VCID1 and original settings restoration, refuses auto-answer, and persists metadata only.

## Caller name and number presentation — 2026-12-05

LocalSipAudioEndpoint appends observed number to SIP display name for clients preferring display name, preserving X-Office-Caller-Number and numeric SIP URI. Server history resolves caller_name independently; Calls.vue renders caller_number separately with LTR isolation. Start-ModemBridge includes existing privacy-safe CID counters in report projection.

## Bare-country caller matching and fair history delivery — 2026-12-05

PhoneIdentityService adds plus for bare configured country code with sufficient national digits; LocalSipAudioEndpoint normalizes directory keys and received lookup, omitting all canonical duplicates rather than guessing a name. Call facts remain raw. TelephonyHistory orders untried before oldest retry timestamp, continues after failure but retains max2 attempts; acknowledgements remain idempotent and source-binding checks unchanged. Shared multipart fields encode booleans as1/0, compatible with Laravel boolean validation without relaxing consent. Multipart errors propagate sanitized status and history records4xx/5xx. Caller directory sync wraps existing core with credential-free checked_at/error_code status; expiry/binding/revocation guards unchanged; correct modem clock is required.

## Clock skew and explicit voice-line release — 2026-12-05

VoiceSession reads supported numeric VLS query at startup. ReleaseVoiceLine requests VLS=0 before mandatory ATH; confirms with VLS? when supported and retries query after ATH if needed. Verified nonzero state fails cleanup and existing catch drops DTR; unsupported query/deselection preserve generic ATH fallback. Result adds LineReleaseCommandAccepted/LineOnHookConfirmed/LineReleaseError. Audio DSP, codecs, timezone config and server routes are unchanged.

## RC7.2 installer failure diagnostics — 2026-12-05

SetupTrace writes per-run local InstallDiagnostics logs with process/version/admin/SID and exact verification/create/extract/backup/activation/registration phase. Extract wrapper records original exception; inner rollback logs separately and aggregate failure preserves both causes. Finally cleanup warnings no longer replace the original exception. Elevated worker already reports detailed error; parent avoids a duplicate generic dialog. Shared launcher runs installer interactively then Collect-InstallerLog copies newest setup log; no token/connection/audio contents are read.

## RC7 update preflight and graceful stop — 2026-12-03

Installer checks EnsureRuntimeStopped before starting elevated worker and repeats runtime guard during extraction. WindowsInstall busy messages give Persian recovery instructions. Stop-TelephonyForUpdate resolves registered or legacy runtime, binds lab profile to process path/start ticks, validates call count, refuses active/unknown calls, then requests fsctl shutdown elegant and waits without forced termination.

## Program Files installer and approved RC6 publication — 2026-12-03

RC7 WindowsInstall resolves the registered custom root or Program Files default; dedicated local target validation rejects reserved/private/network/unrelated folders. Installer UI selects destination then elevates only the copying worker with an exact Windows SID guard; normal UI launches runtime without inheriting worker elevation. HKCU Installed Apps/startup preserve the owning user; uninstall worker elevates with the same SID check. Private PBX/Connection/history remain in original user data. Helpers resolve registered root before legacy paths.

## RC6 modem path, display name and standard Windows installation — 2026-12-03

CallerDisplayService validates whitelisted placeholders, sanitizes control characters and caps names120chars. Device directory reads template once per response, eagerly loads public department/position fields and still exports number/name only, excluding inactive/ambiguous identities. CallCompletion derives a snapshot through the same formatter. LocalSipAudioEndpoint now sends Max-Forwards70; GreetingCallControl accepts bounded hardware digits in ivr/record only. RemoteBusyDetector uses precomputed425Hz coefficients and three complete received on/off cycles, never silence alone. WindowsInstall provides guarded flat-root staged directory swap/rollback, HKCU app/uninstall/Run metadata, legacy cleanup and private-data separation; launcher handles startup and detached temporary uninstall worker. Diagnostic helpers resolve fixed layout first, legacy Releases second.

## Server activation and Windows installer requirements — 2026-12-02

Pending installer redesign must keep executable installation and mutable private PBX/connection/history data separate, migrate existing Desktop/Releases installations without regenerating identities, and use one stable installed application path. Plan app registration/uninstaller and Windows startup registration, upgrade recovery and stale-version cleanup. These are requirements, not implemented RC5 behavior; do not select machine-wide identity or move DPAPI secrets to another account silently.

## Caller identity and call-flow correction — 2026-12-02

CallFlowService manifests config telephony.timezone, configurable by TELEPHONY_TIMEZONE with Asia/Tehran default; global app/database timezone is unchanged. CallerIdDetector accepts enumerated and ranged formatted-mode capability replies, then verifies activation/restores prior mode. Generated office_post_call routing preserves unanswered fallback and ordinary internal hangup, adding farewell only to authenticated modem answered calls. Stopped retained-profile startup upgrades this routing with XML backup and unchanged credentials.

## Closed-hours audio status — 2026-12-02

Scenarios.vue renders closed recording status directly from reactive Inertia audioRoles, without duplicated local state. Audio upload/delete responses refresh the status; file selection alone cannot mark it saved.

## Business-hours validation feedback — 2026-12-02

CallFlowController now reports business-hours semantic failures individually; missing closed recording retains the business_enabled error key, equal times use business_end. Validation messages change only; scheduling rules, access policy, APIs and schema remain unchanged.

## Waiting audio level correction — 2026-12-02

OfficePromptWave.ConvertWaiting shares PCM conversion and adds bounded asset gain (active threshold max128/5%peak, >=800 active samples, target RMS6400, <=4x, peak headroom30000). Import verifies source SHA, retains original and records derived SHA. Stopped-engine startup handles private sounds files using File.Replace and retained original; marker loss re-derives from original. External recordings, credentials, protocol3 and schema remain unchanged.

## Live ringing timeline investigation — 2026-12-02

Watch-WaitingCall is a local read-only diagnostic: authenticated existing loopback ESL, maximum40 channel rows, office_modem identity binding, fixed getvar allowlist, bounded sanitized values and75s default. It records no phone identity, credential, SDP, raw event or audio and offers no mutation commands. It does not change application protocol or server APIs.

## Device evidence and power-loss recovery — 2026-12-02

Get-PbxLabLocalAddress now checks whether the explicitly configured address is Duplicate before choosing a fallback address. It reports the conflict and leaves the profile unchanged, even if another unique address is available.

Start-PbxLab accepts an optional runtime directory for the targeted recovery helper, retains startup stdout/stderr under the private profile log and records fixed stage/type/optional exit-code metadata on failure. Start-ModemBridge checks child startup failure before ESL probing. Repair-TelephonyPowerLoss acquires the desktop mutex, refuses running engines, restores only all-zero sync cache using flushed temporary writes and retains the original; it does not alter runtime installation, credentials or device binding.

## Partial diagnostic reports — 2026-12-02

Collect-WaitingAudio uses a guarded JSON-object reader for private state and records generic per-file read_errors. XML load errors are similarly isolated. This diagnostic boundary does not change runtime configuration loading or recover corrupted data.

## Installed-profile and restart investigation — 2026-12-02

Initialize-PbxHistoryConfiguration also checks ringback/transfer_ringback/ignore_early_media for selected custom waiting media on existing personal/group routes. When stale, it patches only those actions under existing stopped-engine guards, saving an XML backup and leaving lab-state and credentials intact. This is a local runtime upgrade, independent of server manifest revision.

## Selected waiting audio and end-call cleanup — 2026-12-01

Owner confirms waiting audio exists/applied (revision6be71ee3...) and reports about6s external-origin hangup delay during both ringing and speech. All reported AT preparation/restore commands are fast; DLE-ETX971ms is the greeting transition, not final cleanup. No physical timing fix is claimed yet.

Reproduced missing custom waiting audio with a registered internal endpoint sending SIP183 plus silent RTP; ordinary180 worked. Add-PbxConfiguredWaitingMedia sets ringback/transfer_ringback and ignore_early_media only when a custom waiting file is selected, for personal and ring-group routes. Distinct880Hz WAV RTP tests pass for180,183 and group183. Default no-file policy remains unchanged; existing IVR silence/transfer regression passes. Reference: https://developer.signalwire.com/freeswitch/reference/channel-variables/ .

Also reproduced a lifecycle defect with a blocked synthetic serial-driver close: SIP stayed alive until the port closed. SIP now closes after AT restoration but before port.Dispose, preserving failure precedence. Lifecycle, real-DSP receiver, native outgoing and voicemail regressions pass. New private diagnostic fields CleanupMilliseconds/PbxCloseMilliseconds/PortCloseMilliseconds/HangupSignalUtc distinguish driver close from delayed modem busy notification; no silence-based automatic hangup or codec/gain/DSP change. Physical6s diagnosis still needs owner acceptance of the updated runtime. Installer4.0.0-rc.3 built; embedded integrity, extraction, upgrade and user-state preservation passed. Lifecycle and all three waiting-audio cases also passed from the extracted final runtime. SHA256: 12ded9ee37cab443e568d4b0f736a4d29959afaa5ebf9991ed3e0e0ebe780c78. Same protocol3; no server changes, migrations or dependency changes. PHP/frontend unchanged from the last successful591/4026 and build.

## Audio upload errors and removal — 2026-12-01

Scenario audio now has separate cancel-new-selection and remove-saved-audio controls; upload/delete failures preserve the current selection and previews. DELETE is manager-gated and validates the role. Optional waiting audio removal returns the native default waiting tone through the next manifest. Required voicemail/active-hours prompts cannot be detached until the dependent feature is disabled or the file replaced. Removal detaches the active setting; private binaries are retained consistently with replaced prompt files, not securely erased. Selected local files are never deleted.

WavePromptValidator supplies Persian PHP upload error messages distinguishing size limits, partial transfer, missing/unwritable temporary directory and extension rejection; both IVR and scenario upload use it. It tolerates malformed array input without a TypeError. This improves reporting; it does not change PHP/IIS upload limits or permissions. The owner's actual server cause is pending reported file size and upload_max_filesize/post_max_size/upload_tmp_dir. Full SQL Server589/4019 and initial TypeScript/Vite passed before two final guard tests; final rerun passed591 tests/4026 assertions and final TypeScript/Vite passed. No master/server deployment or Windows installer change in this continuation.

## Optional fax-start instruction / protocol3 — 2026-12-01

Owner explicitly approved the protocol2-to3 change after approval review requested confirmation. New fax_ready audio role is available in web scenario audio and standalone Windows settings. Manual fax plays it once before fax media/rxfax; automatic CNG transfers through office_fax_auto, skips speech and preserves real fax signalling. No synthetic beep substitutes for a fax handshake. Server requires protocol3 only when this role exists; legacy devices receive409 upgrade-required. New client advertises3. Deploy updated server before installing the new connected client, because the currently deployed server accepts at most2.

Validation: SQL Server586 tests/4004 assertions and TypeScript/Vite pass. Native manual prompt audibility/order and automatic prompt bypass pass. The first automatic fixture was slowed by synchronous diagnostics/sample metering; using the existing background observer and no auto-path sample loop fixed test timing. Local editor preserves/copies fax_ready and connection fixture downloads/hashes it. Native T.30 send/receive regression passes after limiting the auto-detection context to enabled auto-detection; the original fixture also passes on the previous module. Two earlier current runs failed negotiation (48/3 and16/35); retain those logs and do not count them as passes. Final4.0.0-rc.2 installer rebuilt and integrity/extraction/upgrade/user-state preservation passed; manual/automatic fax instruction and extension editor also passed from the extracted final runtime. Installer SHA2567a5591091100f4101efd7f843b35b7bfaeda9a433c2fc13c3eacb7521c23c968. Actual Windows audio-role view was rendered and inspected. Local editor scrolls to the fax instruction and verifies the selected/copied asset. Real modem/line acceptance remains separate. Guide contains two-line send/receive steps; a mobile phone alone only tests prompt/receiver tones. No migration or dependency changes. No master/server deployment or remote modem configuration change in this continuation.

## IVR temporary upload and digit visibility — 2026-12-01

Production log confirmed getRealPath() returned false before WAV validation. WavePromptValidator now rejects missing/unreadable temporary paths with an audio validation message before fopen; this prevents the TypeError but does not establish or repair IIS temporary-upload permissions. A regression test reproduces false realpath. The narrow RTL digit selector now has more width and explicit padding, with Persian display digits and unchanged ASCII values. Frontend type-check/build passed. First backend runs overlapped on the shared test database and were invalid; the subsequent sole full-suite rerun passed585 tests/3992 assertions. No server update has been performed; investigate the upload temporary directory under the actual IIS PHP configuration.

## Pairing-code clipboard compatibility — 2026-12-01

Devices.vue now attempts the Clipboard API and falls back to a temporary selected read-only field for LAN HTTP or denied permissions. Success requires a positive copy result; cleanup restores focus/selection and removes the temporary field. Four isolated control-flow checks pass (modern, absent API, denied API, blocked fallback); browser clipboard acceptance on the deployed LAN remains manual. Graphify query attempted but did not return and was cancelled; direct source inspection verified the affected file. No backend, migration, dependency or permission changes.

## V4 release preparation — 2026-11-30

Telephony remains a modular monolith with a separately installed Windows modem/PBX bridge. Core PhoneIdentityService supplies a minimal authorized directory projection. Telephony owns fax validation/storage/jobs, configuration, device binding and immutable call ownership; Correspondence exposes IncomingLetterPreparationService and Documents exposes user-bound temporary PDF staging. Windows uses pinned native engine/DSP, G.711 fax with explicit authenticated-channel DSP passthrough, durable at-most-once dial state, private retained originals and optional server delivery. Existing engine mod_callcenter supplies bounded queues; isolated configuration embeds the pinned timezone data. No new runtime dependency or architectural replacement.
## Active V4 completion checkpoint — 2026-11-29

CallFlowService/CallFlowController and Scenarios.vue project bounded configuration/audio roles into manifests; token-scoped prompt downloads validate SHA256 before native import. PbxLab imports/normalizes private assets and renders no-answer/operator/explicit-recording contexts. TelephonyHistory durably associates finalized WAVs with the call UUID and keeps acknowledgements separate; Connection posts binary multipart with redirects disabled. Core PhoneIdentityService provides normalized active identities. FaxDocument.cs creates dependency-free lossless image-only PDFs from bounded bilevel TIFF; original files remain unchanged. FaxCompletionService validates TIFF IFD/pages, PDF envelope, immutable content digest and device idempotency; FaxAccessService reuses current Core Secretariat membership/permissions. Device agent_protocol default1 prevents old clients applying advanced protocol2 features.

## Private telephony history and approved ownership — 2026-11-29

TelephonyAccessService scopes history and separately mailbox audio; CallCompletionService accepts authenticated device completions against persisted ConfigurationRevision manifests. CallRecord stores historical ownership and payload digest; private WAV files are served through authorized controllers. UnitResponsibility uses live Core department membership. NotificationService exposes a typed voicemail notification boundary. Additive migration2026_11_29_120000 creates history/revision/responsibility tables; historical owner IDs deliberately avoid SQL Server cascade paths and preserve records across Core deletion. Windows integration is not yet implemented.

## CI view-assets prerequisite — 2026-11-29

GitHub PHP/frontend jobs are isolated. The PHP job now builds Vite assets locally so full HTTP view tests resolve the manifest; SQL Server and existing authorization assertions remain unchanged. CoreRoleSeeder production code is untouched; tests now override/restore all environment readers instead of putenv alone.

## V4 resume and explicit IVR silence policy — 2026-11-29

IVR configuration adds no_input_action (repeat/transfer; internal legacy compatibility) and no_input_number. PbxConfigurationService and PbxController validate/export the policy; PbxLab imports it and renders both main and after-local-greeting menus. Repeat uses a non-transferring timeout counter exceeding the24h call bound; transfer uses max-timeouts=1. Existing invalid-input retries/operator remain separate. The silence policy requires no DB schema or media/codec/gain changes. Outbound authorization adds telephony_extensions.allow_outbound with default false and telephony.outgoing settings; native requests are bound to authenticated SIP identity, a local ESL channel and an exclusive modem-line lease. Post-answer transfer ringback is generated by the PBX without changing modem audio settings.

## Fax send/receive and Secretariat routing — 2026-11-25

Planned fax routing reuses Core OrganizationDepartmentRoleService::SECRETARIAT rather than a hardcoded recipient. Fax decoding/transport, private local document retention, acknowledged device-to-server delivery and Secretariat inbox authorization remain implementation work. Fax and voice share the same line arbiter.

## V4 call-flow continuation and quota guard — 2026-11-25

Planned telephony changes and verified code relationships are captured in docs/V4_TELEPHONY_NEXT.md. Keep Core directory lookup behind an explicit boundary; do not add a CRM dependency to V4. Plan a single-line arbiter and durable private voicemail delivery using existing Windows runtime/device authentication boundaries. These are planned changes, not existing services or migrations.

## Explicit local extension add/edit — 2026-11-24

TelephonyLocalSettings owns the modal extension editor and updates its pending configuration grid, direct/operator target and digit mappings coherently. The shared PbxLab import persists each account label alongside extension/password, preserving existing secrets by unchanged extension number. The desktop refreshes the visible destination after successful local application. No database/API/permission contract changed.

## Independent desktop and Persian UI correction — 2026-11-24

TelephonyLocalSettings provides local configuration and a private native extension-credential viewer. The shared Apply-TelephonyConfiguration service accepts a confined local manifest or validated downloaded revision, retaining the existing idle/busy checks and rollback path. Local changes invalidate the automation applied-revision marker so reconnecting can restore the desired remote revision. A per-profile desktop-source preference defaults to local; no heartbeat or remote apply occurs in that mode. DesktopFont loads Vazirmatn v33.003 privately for WinForms; the installer embeds the same font resource and carries its OFL license. No global font installation, new application dependency or database migration is introduced.

## Integrated Windows telephony desktop — 2026-11-24

Telephony adds additive telephony_devices persistence, manager-gated device routes and separate rate-limited bearer-authenticated machine routes. PbxConfigurationArchive generates a deterministic SHA-256 revision over manifest bytes and optional audio digest. TelephonyConnection handles DPAPI/local protected storage and fixed-origin requests; TelephonyConfiguration validates manifests and owns safe PBX idle application/rollback; TelephonyDesktop runs network/configuration workers outside the WinForms UI thread. VoiceSession.RequestIdlePause is distinct from call cancellation and is observed only while waiting without a ring. The C# installer embeds a fully hashed payload, extracts to a new per-user release and atomically activates a native launcher marker; private PbxLab/Connection data remain outside installed binaries.

## Reception acceptance and next integration boundary — 2026-11-24

Owner confirms the receiver becomes ready for the next incoming call. This confirms rearming only; do not infer caller-originated hangup or long-run acceptance beyond that statement. The next requested work is unified extension management, call scenarios, initial greeting configuration and connection to Office Automation. Web extension/IVR configuration, ZIP export and automatic Windows runtime synchronization are implemented; integrated physical acceptance is still pending. Preserve the accepted audio path and existing credentials; apply configuration only at a safe idle boundary, with validation and visible application status. Full V4 scope still includes outgoing calls, call history and fax.

## Continuous incoming reception — 2026-11-24

VoiceSession.ForIncomingCalls is a separate bridge-only factory requiring an endpoint and duplex processor: indefinite cancellable ring wait and24h per-call upper bound; existing diagnostic constructors retain their original limits. VoiceResult stores the latest120 timing windows; decoded events are unique/bounded. IncomingReception.CanRearm requires bridged status, confirmed cleanup, saved report and no stop request. The existing WinForms launcher adds ReceiveCalls orchestration with a per-COM named mutex, fresh per-call resources, a one-second rearm gap and private local reports. Stop cancels the pending next start and safely ends an active call; failures prevent rearm. No backend schema/API/permission or PBX account/profile contract changed.

## Graphify workflow and V4 continuation — 2026-11-24

Developer-only Graphify runs as an isolated uv tool, outside Composer/npm and outside application runtime. .graphifyignore excludes environment secrets, private storage, dependencies and generated output. scripts/Update-ProjectGraph.ps1 resolves this repository from its own path and creates/updates the structural graph and report. graphify-out is generated locally and Git-ignored. Dynamic container/route/configuration relationships must still be verified in code; no graph query connects to production data.

## Controlled modem line-echo trial — 2026-11-24

VoiceSession accepts an optional IVoiceDuplexProcessor, initialized only after successful VTR; only successfully written duplex PCMU bytes become reference. Receive processing follows modem framing normalization and precedes SIP. ModemLineEcho pairs chronological160-sample RX/reference frames with bounded16000-sample queues, preserving initial framing delay alignment. SpeexDSP linear AEC uses8kHz/2048-sample tail; no denoiser/AGC/speech gate. Normal path has a null processor. Native DLL is hash-pinned, copied into the existing protected local PBX profile and loaded with directory/System32-only dependency lookup. VTX greeting/digit events are excluded; DSP is disposed on all run exits.

## Duplex downlink continuity and level diagnosis — 2026-11-23

LocalSipAudioEndpoint now feeds validated PCMU RTP into RtpPlayoutBuffer instead of an arrival-order byte FIFO. Fixed8192-slot sample/tag arrays enforce a4800-sample horizon; target480 samples, startup cap6 frames, faded concealment cap480 consecutive samples then rebuffer. Sequence/timestamp wrap, reorder/duplicate/late packets, SSRC transitions and new SDP media epochs are handled; repeated re-INVITEs do not reset twice. Present packet bytes are unchanged. PlayoutMetrics adds bounded one-second windows (max120) with waiting/concealment/packet counters and source/playback levels. Parked keepalive does not advance audible playout. Write-LabConfiguration sets timestamp rewriting only on office_modem and exports60:200ms jitterbuffer only to its called leg; vtx_initial_v3 upgrades via existing stopped-PBX backup path. Greeting source, keypad queue, modem gain/codec/TX framing and Laravel contracts unchanged.

## Preserve and synchronize modem flow control — 2026-11-23

Added IVoiceFlowControlPort for explicit host/modem synchronization. SerialVoicePort maps acknowledged IFC 2,2 to Handshake.RequestToSend and 0,0 to Handshake.None; RTS is asserted manually only with None. VoiceSession confirms the modem's existing supported flow mode before setting the host, records EffectiveFlowControl/HostFlowControlSynchronized, and refuses unavailable/unsupported adapters before answering. Existing codec, audio bytes, gain and cleanup policies are retained. Manufacturer VTX greeting versus VTR duplex distinction is research evidence, not yet a changed state machine.

## PCM timing failure and native driver evidence — 2026-11-23

VoiceSession now freezes elapsed stream time before cleanup even on errors, retains final subsecond timing/sample evidence and reports maximum serial availability/read/write, decode/encode, endpoint and cumulative lag durations. The existing >250 ms transmit guard is retained; timing aborts have audio_timing_failure reason. DriverVoiceEvidence resolves installed PNP modem-class keys, exports only whitelisted technical VoiceProfile/WaveDriver/format/voice command data, and marks missing/no-device information explicitly. It never opens a modem or writes registry values. No waveform/volume, PBX route or default codec change.

## Optional PCM16 modem path for quiet greeting — 2026-11-23

VoiceSession retains existing constructors and adds an optional PCM16 modem-format argument. SIP stays PCMU/8 kHz. VoiceCodec converts outgoing PCMU to signed little-endian PCM16 at the serial boundary; VoiceDecoder removes DLE escaping/events before assembling incoming PCM sample pairs, then feeds canonical PCMU to existing evidence-based receive framing. Incomplete terminal PCM samples fail validation. Format is discovered from advertised metadata and read back after VSM setup; default G.711 is unchanged. SerialVoicePort accepts explicit 115200/230400 baud, PCM requesting 230400 to accommodate 16 kB/s plus escaping. Unsupported drivers fail without answering; codec/flow/class cleanup remains acknowledged. No gain/network/service change.

## Nonrecording external-playback level diagnostics — 2026-11-23

AudioLevelMeter accumulates decoded PCMU sample count, peak, total and active RMS (>500 absolute PCM magnitude) without storing samples. SipBridgeMetrics has PbxReceivedAudio and ModemPlaybackAudio meters plus modem-bound silence-fill count. Input meter observes accepted queued RTP payload; output meter observes the unchanged 160-byte block returned to VoiceSession. Windows/analog output remains outside these counters. Null represents empty/silent RMS, avoiding nonfinite JSON values.

## Controlled modem transmit-volume trial — 2026-11-23

VoiceTransmitLevel parses acknowledged scalar/range VGT replies separately from codec settings. VoiceSession has a backward-compatible optional sixth constructor argument for transmit level. It snapshots and validates current and requested levels before modifying, verifies after VSM setup, and restores before leaving voice class. Gain-restore failure does not suppress codec/flow/class restoration and keeps CleanupConfirmed false. Start-ModemBridge.ps1 enables this path only with -NominalTransmitVolume; dedicated CMD makes the trial distinct. No local Windows mixer or firewall settings are changed.

## Physical IVR and final setup requirements — 2026-11-23

Final Windows adapter requirements: separate local process readiness from authenticated-client/LAN diagnostics; identify active interface/profile and scoped firewall status without assuming Public means safe to reclassify. Scope account state to the correct Windows profile and retain secrets. Keep Windows local-monitor routing separate from SIP/modem transport. Greeting preparation needs numeric audio evidence and clipping-safe bounded controls; do not apply universal modem gain commands without querying supported/current values and restoring them. No runtime audio/network implementation was changed in this evidence-only step.

## Local greeting and activation helpers — 2026-11-23

Record-IvrGreeting.ps1 uses PromptRecorder.cs and Windows winmm MCI waveaudio for explicit, bounded local PCM16 8 kHz mono recording; it needs no PBX profile and never opens a modem. Playback is explicit. Enable-ModemIvr.ps1 uses existing Import-PbxOfficeConfiguration and Set-PbxModemGateway, retains the complete account list, snapshots state/XML/account instructions under the protected profile, and restores all three on failure. Existing enabled IVR is reused; replacement PCM WAV is validated/normalized by the existing converter before routing modem calls to 9197. These helpers do not modify Windows mixer settings or create application-server configuration; web management remains the authoritative custom-menu interface.

## Controlled incoming modem bridge — 2026-11-22

VoiceSession accepts an optional IVoiceAudioEndpoint while preserving diagnostic constructors. Streaming drains decoded audio with independent total counters and disables WAV recording; failures restore AT state and dispose SIP. LocalSipAudioEndpoint binds only an IPv4 address assigned to the same PC, requires authenticated INVITE/PCMU, validates local SDP/contact, bounds media buffers and handles ACK/re-INVITE/BYE/cancellation and transient Windows UDP resets. Set-PbxModemGateway adds a protected random office_modem account in an exact-destination-only context with inband start_dtmf and a short pre-greeting delay. Configuration changes require a stopped engine and keep private backups; no anonymous trunk, Windows service/firewall change or web-to-ESL controller was added.

## Modem receive framing correction — 2026-11-22

VoiceReceiveFraming buffers 80 frames (4800 unescaped samples), requires exact 12-sample trailing matches at lag 10 and nonperiodic 48-sample payload, then emits only the first 48 of each 60. Linear streams and periodic tones pass unchanged. After activation, a mismatched full or final partial frame fails explicitly. VoiceDecoder remains linear by default; VoiceSession opts into detection. Reports distinguish RawReceivedSamples, RemovedRepeatedSamples and ReceiveFraming. No modem name, fixed blanket drop ratio or sample-rate resampling selects this behavior.

## V4 extension management and IVR — 2026-11-22

telephony_extensions is an additive SQL Server table with unique number and explicit nullable user/department foreign keys; validation enforces exactly one matching owner. Nonsecret IVR settings use SystemSettingsService; audio stays on the private local disk. PbxConfigurationService exports a versioned password-free manifest; the Windows importer validates destinations and generates protected local credentials/configuration. Native IVR uses mod_dptools/mod_sndfile, exact known extension destinations, a 9197 test entry, bounded retries and operator transfer after timeout/invalid input. XML whitespace must be preserved: flattening the generated document caused native startup failure in testing. No application-to-ESL network controller or automatic agent synchronization is claimed.

## Native Windows internal-call lab — 2026-11-22

Get-PbxLabLocalAddress retains an assigned saved address, otherwise selects the sole private IPv4 or sole address on an adapter with a default gateway. Ambiguity fails without mutation. Sync-PbxLabAddress refuses active PBX processes/services, then regenerates config/state/account instructions with unchanged identity and secrets. No firewall or OS address changes are performed.

PbxLab uses independent per-user conf/log/db/runtime paths and random per-extension/control secrets under a private current-user/SYSTEM ACL. ESL binds loopback only and exposes a controller command whitelist; SIP is authenticated on the selected private IPv4, G.711 RTP uses 17000–17199, no trunk/external route/NAT mapping. Start validates readiness; Stop verifies process ID, start time and executable before graceful shutdown. Diagnostic export projects only nonsecret counters/extension identities, never raw XML/state/account pages/SIP logs. No vendor configuration, Windows service or firewall mutation. This lab is separate from the future application PBX provider and modem bridge.

## Installer diagnostics and executable validation — 2026-11-22

Post-install binary detection now matches FreeSwitchConsole.exe from the pinned MSI File table. Installer failures include phase and MSI exit code, with local JSON/text and adjacent log copies. Per-invocation MSIRESTARTMANAGERCONTROL=Disable and REBOOT=ReallySuppress augment /norestart; no global Windows policy is changed. Collect-PbxInstallDiagnostics reads service/files/uninstall registry/events/own logs only, avoids Win32_Product repair side effects and creates a bounded-source diagnostic archive. No service or installer is started by the collector.

## Installer path binding correction — 2026-11-22

Installer file-context resolution occurs after parameter binding, with no current-directory fallback. CMD passes the installer path explicitly and preserves the PowerShell exit code. Test-PbxInstallerPaths.ps1 uses guarded child copies that forbid Start-Process, so path regressions cannot elevate/install during tests. No engine selection, hash/signature policy or runtime behavior is changed.

## Windows PBX engine preparation — 2026-11-21

Native Windows engine candidate is pinned for lab evaluation to the official FreeSWITCH 1.11.4 x64 MSI, independently of Laravel/Vue/SQL Server packages. Install-PbxEngine.ps1 validates fixed size/hash and trusted SignalWire signature, checks Windows/x64 and refuses existing service/folder, then installs ProductFeature only. Vendor MSI inspection confirms manual service start and stop/delete controls, not start-on-install. The wrapper checks final stopped state and emits a local JSON report; no automatic service activation, firewall change or reboot is added. Provider/media integration and migration contracts remain pending.

## Native Windows PBX requirement — 2026-11-21

The owner Windows-only constraint changes the PBX provider choice, not the existing modular monolith or Laravel/Vue/SQL Server stack. Keep telephony behind a provider contract rather than coupling the module to Asterisk. Evaluate native FreeSWITCH Windows only after verifying a maintained build. Host inventory is a standalone PowerShell 5.1 helper under WindowsTelephony; no new runtime/package or database schema is introduced in this step.

## Voice-mode inbound ring — 2026-11-21

RingDetector is a stateful byte parser shared by the diagnostic wait path: exact text RING lines or DLE-R events, preserving split escapes and rejecting ringback/escaped DLE. VoiceResult v2026.11.21.4 adds RingSignal, RingBytesObserved, RingInputHex capped at 4096 bytes and a truncation flag. Optional VEM/VDR/VLS reads enter existing command traces; rejected/timeout queries do not change settings or block a supported path. No new answer trigger other than a recognized ring.

## Descriptive modem format correction — 2026-11-21

VoiceSettings.ParseFormat normalizes complete descriptive VSM current-value rows to codec/rate/sensitivity/expansion before the shared numeric snapshot validator. Full metadata is retained in raw diagnostics; restoration uses only settable fields. Response success, range rejection and ambiguity validation remain enforced. Diagnostic version changes to 2026.11.21.3; JSON schema stays 2.

## Modem preflight diagnostics — 2026-11-21

VoiceSettings parses complete numeric current-setting lines rather than truncating VSM to two values. VoiceResult v2026.11.21.2 contains bounded CommandTrace entries, current-format/flow raw replies and separate failure-stage/original-error/cleanup-error fields. Voice-stop traces omit residual audio. VoiceTest emits schema_version 2 JSON automatically in the per-user AudioTests folder; manual export remains available. Discovery upload schema and access controls are unchanged.

## Controlled modem audio test — 2026-11-21

WindowsTelephony/VoiceDiagnostics.cs provides the serial AT/G.711 diagnostic engine, isolated behind IVoicePort for tests; VoiceTest.ps1 supplies the RTL wizard. VoiceSession executes on a background task with bounded command replies and explicit cancellation, restores voice/flow/class settings and uses DTR release on unacknowledged cleanup. Audio remains in per-user LocalAppData; local JSON/WAV export is deliberately separate from the authenticated discovery-report schema. No SIP bridge or production enablement state is introduced.

## Equipment compatibility policy

Compatibility must be assessed automatically by the selected equipment adapter, with a human-readable result and reason. Windows modem, FXO gateway and SIP-trunk paths must remain distinct; only the modem discovery adapter is currently implemented. Initial modem queries now run on selection. A positive voice advertisement remains a candidate until an explicit, controlled two-way call test passes; uncertain results must not be presented as proven compatibility or universal incompatibility.

## LSI modem capability report

ModemCapabilityParser accepts successful numeric FCLASS lists with or without the +FCLASS prefix and optional parentheses. Exact class matching and OK/error checks prevent firmware versions, codec rates or classes 18/80 from becoming voice evidence.

## V4 modem discovery — 2026-11-21

TelephonyServiceProvider loads its routes only when telephony.enabled is true. Discovery sessions store only hashed one-use tokens and expire after ten minutes. Report upload has token authentication without browser session/CSRF coupling; management uses the existing active settings.manage capability. A fresh capability report can select a candidate but cannot enable a line.

## V4 discovery and release closeout — 2026-11-21

V4 retains the Laravel modular monolith and introduces a conditionally loaded telephony boundary with a PBX driver contract. Actual read, event and provisioning adapters depend on the verified PBX product/version; no protocol or external interface has yet been selected.

## Approved release preparation

Owner verified notification audio and authorized promotion to master and server deployment. Temporary sound-test controls removed; automatic native audio and conditional browser sound activation remain. Verify release identity, additive migrations, backup and rollback before activation.

## Notification audio playback diagnostics

notificationSound.ts reuses one HTMLAudioElement and a versioned Vite-bundled notification.wav asset. Playback returns playing, blocked or unavailable; the layout exposes a direct user-gesture test without an asynchronous audio-unlock prerequisite.

## Reminder sound and follow-up navigation

Reminder dispatchers emit relative paths. AuthenticatedLayout normalizes historical internal notification URLs and follows the existing mark-read flow. A shared notificationSound utility primes Web Audio on user gestures and plays a brief two-tone chime.

## Scheduled task and archive reminders

Module dispatchers supply reminder payloads to ReminderDeliveryService. A SQL Server delivery ledger plus user row locks make database notification and delivery identity atomic. Task identity includes scheduled timestamp; archive identity includes checkout event and local date. Nullable custody recipient_user_id preserves historical free-text loans. Future external channels require outbox/retry semantics.

## Hierarchical archive locations

ArchiveLocationTree and recursive ArchiveLocationNode project the existing flat department location catalog into a hierarchy. Persistence remains compatible with existing document location strings; DepartmentArchiveController validates uniqueness and protects occupied paths.

## Incoming-letter archive registration

correspondences.archive_document_id is populated under a row lock. Archive records reuse immutable file paths through a primary document version and archive_correspondence_files snapshots for all source files. File deletion skips paths still referenced by versions or archive snapshots. Confidential source-letter access also constrains archive visibility.

## Central archive and document audiences

Nullable documents.archive_visibility preserves the previous archive_restricted behavior for legacy records. archive_audiences stores selected unit/role identifiers. ArchiveAudienceService replaces audience rows atomically while keeping explicit individual grants. Inactive users and inactive roles do not gain audience access.

## Department archive workflow

DepartmentArchiveSetting owns per-unit archivist and JSON category/location catalogs. Nullable document department references allow legacy access behavior. ArchiveAccessService centralizes entry and visibility and is reused by document downloads and Cartable.

## V3 — Central and departmental archives

The central archive department is an independent organization department role and may point to the same department as Secretariat. Future archive ownership and custody checks must distinguish the related unit from the storing unit.

## V3 — Archive access

Archive grants reuse document_accesses and DocumentPolicy. Permission activation is an additive data migration and creates no role assignments.

## V3 — Locations and business references

Location paths are configured as structured arrays in SystemSettings and recorded as display snapshots on the document and custody events. Archive references are separate from attachment links, so they do not change attachment inheritance or file ownership.

## V3 — Category-based checkout approval

The category exception list uses SystemSettings. The custody event stores approval_required, defaulting existing events to true, and Cartable filters out exempt requests.

## V3 — Scan, versions and custody

Archive custody events are append-only and serialized on the document row. Cartable exposes pending approval only to eligible editors other than the requester. Archive scanning reuses the installed Windows helper callback while status, preview and registration remain purpose- and user-scoped.

## V3 — Archive registration

Archive metadata currently extends Documents with nullable type, location and retention columns. Archive uploads use the same document version storage, and downloads continue through DocumentPolicy.

## V3 — Archive scanning

Documents owns temporary PDF staging for Windows scanner uploads. The calling module owns authorization and final attachment. Incoming correspondence retains its existing callback. The Windows helper currently allowlists the correspondence upload path, so a future archive callback needs an explicitly allowlisted path.

## 2026-11-17 — Save feedback and local text sample migration

- HandleInertiaRequests forwards redirect success messages to native Inertia flash data. The app root renders SaveFeedback so it can survive navigation without being restored from browser history.

## V1 and V2 acceptance fixes

- Letter templates use an owner-indexed table. Dashboard counts group existing task access scopes by stored local date.

## 2026-11-16 — Draft preview and scrollable correspondence text

- The existing correspondence.print route handles saved drafts through CorrespondenceAccessService::canView. The renderer distinguishes persisted records from registered records and drops stamp/signature template elements from unregistered responses.

## 2026-11-16 — Editable appendix labels

- Heading is an optional system setting and page_prefix is an optional template element field. The visible heading and appendix height measurement share the same condition.

## 2026-11-15 — Independent appendix numbering and designer preview switch

- The existing template JSON accepts appendix_page_number alongside page_number; no schema migration is required. Both template and print controllers use CorrespondenceTemplatePagination for consistent legacy fallback. correspondence.print.appendix_numbering_configured distinguishes inherited defaults from intentional deletion; saves from the new designer opt in explicitly, while older payloads preserve compatibility. The flag, template and page layout persist in one database transaction. pageNumbers.ts shares formatting between Template.vue and Print.vue; each renderer selects only the counter for its document section and retains the existing normalized coordinates/mm conversion and A4/A5 geometry.

## 2026-11-15 — Reliable preview transport and external-unit manager notice

- CorrespondencePrintController exposes an authenticated same-permission GET token endpoint with Cache-Control no-store, private; it does not regenerate the session or save correspondence. correspondencePreview.ts owns synchronous popup opening, live token retrieval and native POST transport. Create.vue derives the adjacent token URL from the existing preview route so stale Ziggy route metadata does not prevent preview. Existing POST CSRF and authorization remain enforced. CorrespondenceController includes manager_contact_id in external-unit form data; no model/schema/dependency change was needed.

## 2026-11-15 — Automatic editor image preparation and clipboard import

- Client-side editorImages.ts owns bitmap preparation, clipboard snapshot/HTML cleanup and Word PNG/JPEG RTF extraction. CorrespondenceRichTextEditor keeps caret/history integration and emits processing state; Create.vue gates submit/preview until both body and appendix are ready. Prepared data URLs remain at most 200,000 characters and newly inserted HTML fits a 480,000-character working budget, below unchanged server limits (300,000 per data URL / 500,000 body). No remote-image proxy, package, storage service, schema or authorization change was introduced.

## 2026-11-15 — Outgoing preview session-token correction

- CorrespondenceController supplies a csrfToken page prop for both create/edit renders. Create.vue uses that prop for the existing native preview POST. The endpoint, authorization, CSRF middleware and in-memory preview architecture are preserved.

## 2026-11-15 — Validation-only correspondence correction

- No runtime architecture, API, database schema, authorization or dependency change was needed: the defect was outdated HTTP test expectations for the existing controller-owned typography snapshot.
- SQL Server remains the tested database. Local test-process certificate trust and memory overrides are environment invocation details, not changes to production connection policy; see DEVELOPMENT.md.

## 2026-11-15 — SQL Server CI driver prerequisite

- The first SQL Server CI connection attempt confirmed that enabling PHP's `pdo_sqlsrv` extension alone does not install Microsoft's ODBC runtime. The Laravel test job now installs Microsoft ODBC Driver 18 from Microsoft's Ubuntu 24.04 package feed before configuring PHP SQL Server extensions.
- Re-run the workflow and verify the isolated database connection and full PHPUnit suite before marking backend CI operational.

## 2026-11-15 — Frontend CI dependency completion

- The frontend CI job now installs Composer dependencies with scripts disabled before running `vue-tsc` and Vite, because the TypeScript resolver imports Ziggy declarations from `vendor/tightenco/ziggy`. This keeps the generated/vendor type dependency available without executing Composer project scripts in the frontend job.

## 2026-11-15 — CI compatibility corrections

- GitHub Actions exposed two pre-existing environment mismatches: the npm lockfile did not contain all dependencies declared by `package.json`, and the locked Symfony 8.1 packages require PHP 8.4.1 or newer.
- Regenerated and committed `package-lock.json` from the existing manifest without changing declared package versions. The CI frontend job now uses reproducible `npm ci`; the temporary lockfile-export diagnostic step has been removed.
- Updated the CI PHP runtime to 8.5 to match the repository's current development runtime and satisfy the locked Symfony package requirements. The Laravel job uses an isolated SQL Server 2022 service.
- The initial CI run failed as expected on these mismatches; the corrected workflow must complete successfully before this setup is considered validated. npm reported dependency advisories during installation; no automatic audit fixes or dependency upgrades were applied.

## 2026-11-15 — Codex local workflow and GitHub CI preparation

- Updated `AGENTS.md` to reflect the repository's current modular office-automation scope, enforce development-branch-only work, and define validation, diff-review, documentation, and automatic-push gates for Codex.
- Added the repository-local Codex skill at `.agents/skills/validated-development/SKILL.md`.
- Added `.github/workflows/ci.yml`: Laravel PHPUnit tests run against an isolated SQL Server service; the frontend job installs the lockfile dependencies and runs the Vue type-check/production build. The workflow is limited to pushes and pull requests targeting `development`, plus manual dispatch.
- Exposed SQL Server encryption and certificate-trust options through environment variables in `config/database.php`; defaults preserve encrypted connections and certificate validation.
- The authorized automatic push is performed by local Codex only after local validation and diff review. GitHub Actions runs after the push as a second verification layer; it cannot gate a direct push retroactively. The `development` branch was observed unprotected, and no branch-protection settings were changed.
- Workflow execution has not yet been observed. Do not treat CI, PHPUnit, or frontend build as passed until GitHub Actions reports successful runs. Browser and physical printer acceptance remain separate.

## 2026-11-11 — Context-tab pointer timing and dimension readback correction

- Follow-up inspection identified a timing defect in contextual tab navigation: pinning selection in the tab click handler occurs after pointer focus has already moved. A capture-phase pointerdown handler now snapshots the editor range and pins a still-connected selected image, shape, or table cell before focus/selectionchange can run. This applies uniformly to all three object types.
- Dimension fields now prefer the element's authored CSS width/height (converted to millimetres) rather than only offsetWidth/offsetHeight. Rendered dimensions remain the fallback when no explicit CSS dimension exists; this avoids readback values masking the authored setting due to layout constraints and rounding.
- The earlier table sizing logic still needs browser acceptance, especially table/column sizing with merged cells and content-driven row heights. Do not mark dimension editing or contextual tabs complete until image, shape and table are each tested in the browser. Build/browser verification pending. Development branch only.

## 2026-11-11 — Correspondence editor contextual-tab and dimension follow-up

- The contextual toolbar now pins the selected image/table/shape while switching tabs, instead of relying only on browser focus/selectionchange timing. A real pointer interaction inside the editable document releases the pin so selecting a different object refreshes context. The tab strip no longer suppresses native pointer focus; the original selection is captured before switching.
- Dimension controls now resolve the selected table/cell/image/shape from connected element references with a selection-range fallback, so a stale transient ref does not silently make the setter a no-op. Table width uses fixed layout and removes cell max-width constraints; table height also applies a distributed row-height target because CSS table height alone is only a minimum.
- This is a code-level correction, not a verified acceptance. Frontend build and browser checks for tab persistence, image/shape/table width and height, and content persistence are still pending. Development branch only; master, release and server unchanged.

## 2026-11-09 — Print uses the preview's pre-paginated A4 sheets

- Root cause confirmed in `Print.vue`: screen preview renders fixed A4 sheets, each with its own physical coordinate plane and a clipped body slice translated by available content height. The previous print CSS hid every sheet after the first and let Chromium reflow the full body. That was a different layout algorithm, so letterhead, repeating artwork, first-page elements, issuer/signature flow and page counters could not reliably match preview.
- Replaced that divergent print path: `@page` is A4 with zero page margins; every existing `.paper` sheet prints at 210 × 297 mm with an explicit page break. Coordinate plane, letterhead background, repeating elements, page number, content window and translated body slice retain the same absolute positioning and clipping model as screen preview. Chromium no longer repaginates the letter body.
- Page count and slicing still depend on the existing measured-height estimate. Long content, font loading, images and print scaling require actual PDF validation; any mismatch must be addressed in the estimator, not by returning to browser reflow.
- The earlier letterhead-only fixed-position correction is superseded by this unified page-sheet approach. Build, focused PHP tests and PDF acceptance are pending. Development only; master/release/server unchanged.

## 2026-11-09 — Correct letterhead physical-page geometry in Chromium print

- Image comparison exposed a concrete geometry defect: the letterhead background used `position: fixed` but retained the screen rule's `inset: 0`. In Chromium print, the fixed containing area is the `@page` content box after the configured top/bottom margins, so the full-page letterhead image was being anchored and scaled to the reduced content rectangle. This shifted the logo downward and displaced/scaled the artwork at the bottom.
- Updated only the print rule for `.letterhead-background`: explicitly anchor it at physical page top by subtracting the effective top reserved zone from the fixed content-box origin, and set its physical dimensions to 210 × 297 mm. Override all inherited inset edges so the image is no longer sized to the reduced content box.
- This is a targeted correction to the confirmed letterhead defect, not a claim that all print/preview differences are solved. Repeating elements, first-page metadata/heading, flowing body, issuer/signature flow, and page numbering still require comparison in a real Chromium-generated PDF.
- Frontend build, focused PHP tests, and manual PDF acceptance have not yet been run. Development branch only; master/release/server unchanged.

## 2026-11-09 — Print coordinate follow-up: repeating elements and page counter

- The print page now emits one explicit A4 `@page` rule with only the configured effective top/bottom reserved zones and zero CSS side margins; horizontal text margins remain applied once to the flowing document box. This is intended to prevent a second browser-side horizontal margin from being compounded with template margins. The browser/printer's non-printable hardware area remains outside CSS control.
- Repeating header/footer/legacy-repeat elements now receive physical A4 millimetre coordinates for print: their Y coordinate is translated from physical page top by the effective top reserved zone, and X/width are expressed in millimetres against the full 210mm page width.
- Page numbering no longer uses CSS page-margin boxes, which could only snap to a top/bottom margin segment. The print counter is a fixed repeated element positioned from the saved page_number element's physical A4 X/Y/width; its displayed value uses paged-media page/pages counters and the configured format/typography.
- First-page meta/heading elements and the body-flow safe area retain their existing distinct roles. This is an implementation iteration, not yet accepted: frontend build, focused PHP tests, and Chromium PDF comparison remain pending. Specifically verify default vs minimum print-dialog margins, header/footer clearance, page-number X/Y, and multi-page repeat behavior.
- Development only; master/release/server unchanged.

## 2026-11-09 — Page-number coordinate reconciliation and organization postal code

- The page-number mismatch was caused by different coordinate systems: screen previews used raw A4 percentages, while Chromium's print counters are rendered in page-margin boxes. A counter placed inside the body region was moved to the nearest top/bottom print margin only in actual print. Both screen previews now emulate the same margin-box segment, vertical boundary, horizontal anchor/padding and alignment. The printed counter also honors the configured font family, size, weight and format-specific bidi direction instead of hard-coded 9pt Tahoma/LTR preview behavior.
- Page counters are constrained to the reserved top/bottom print margins. If configured in the body area, they snap to the nearest margin boundary. The designer now explains this behavior.
- Added optional organization postal code across settings form, validation, settings persistence, template sample data, repeatable header/footer/legacy-repeat token lists, and print token resolution as `{{postal_code}}`. Older document identity snapshots fall back to the current organization postal code when the snapshot has no non-empty value.
- Regression assertions cover postal-code persistence and print props. PHP tests, frontend build, and Chromium print acceptance are pending owner execution.
- Development only; master, release branch, and server remain unchanged.

﻿# Office Automation System  Architecture

## 1. Architecture Style

The application uses a Modular Monolith architecture.

It is a single Laravel application and a single deployable system.

Microservices are explicitly out of scope.

Modules have clear ownership boundaries and controlled dependencies.

The initial implementation uses a directory-based modular architecture and does not introduce a third-party modularization package unless a future architectural decision explicitly requires one.

---

## 2. High-Level Structure

The target logical structure is:

app/
 Core/
    Authentication/
    Users/
    Authorization/
    Departments/
    Settings/
    Shared/

 Modules/
    Projects/
    Tasks/

 Shared/
     Infrastructure/
     Support/

This structure is an architectural target.

It must not be created prematurely before the relevant implementation phase.

---

## 3. Dashboard\n\nDashboard is an application-facing module that aggregates read-only information from Core, Projects and Tasks. It does not own their business data or modify their records.\n\nDashboard is responsible for:\n\n- My Tasks\n- Today's Tasks\n- Overdue Tasks\n- Active Projects\n- Completed Tasks\n- Recent task activity summary\n\nDashboard access respects the authorization and task visibility rules of the underlying modules.\n\n---\n\n## Custom Fields

Custom Fields are a Core capability for organization-specific metadata that should not become first-class columns on every business table.

The framework uses:
- CustomField: definition scoped to an entity model, with stable key, label, type, required/active state, ordering and select options.
- CustomFieldValue: value attached to a concrete entity through an entity type + entity id pair.

Supported initial field types:
- text
- textarea
- number
- date
- boolean
- select

Stable domain attributes such as employee code, national ID, name and birth date remain first-class profile fields. Custom Fields are intended for genuinely variable attributes such as personnel grade, badge number or organization-specific classifications.

The value service owns type normalization and validation. Business modules consume the service rather than implementing their own custom-field storage.

## 4. Core

Core owns cross-cutting system capabilities and identity.

Responsibilities include:

- Authentication
- Users
- User profile
- Roles
- Permissions
- Departments
- Organizational positions and position assignments
- Settings

### Organization model

Department Membership answers **which organizational units a user belongs to**. Position and Position Assignment answer **which organizational title the user holds within a unit**. These concepts remain separate so a user can belong to multiple departments and hold one or more formal positions without overloading membership data. The current Department Manager reference remains the fast-path current manager used by existing task and approval rules; position-based actor resolution can be added to Workflow without changing membership semantics.

Core must not contain project- or task-specific business rules.

---

## 4. Projects Module

Projects owns project-related business concepts.

Expected concepts include:

- Project
- Project status
- Project manager
- Project membership
- Project lifecycle
- Optional department association
- One shared organization-level default project with department-owned project sections

Projects must expose stable application-level contracts when other modules need project information.

Internal implementation details should not be accessed directly by other modules.

---

## 5. Tasks Module

Tasks owns task-related business concepts.

Expected concepts include:

- Task
- Task assignment
- Task status
- Priority
- Due date
- Comments
- Attachments
- Activity/history
- Completion/report

Tasks may depend on concepts exposed by Core and Projects through controlled application contracts.

Tasks must not directly manipulate internal implementation details of another module.

---

## 6. Dependency Rules

General rules:

1. A module owns its business rules and data.
2. Other modules must not directly modify another module's data.
3. Cross-module communication should use explicit application contracts, interfaces, services, or events when appropriate.
4. Infrastructure details must not leak into unrelated business logic.
5. Circular module dependencies must be avoided.
6. Shared code must remain genuinely generic.
7. A shared folder must not become a dumping ground for business logic.

The exact dependency graph will be refined when modules are implemented.

---

## 7. Layers

Where useful, a module may contain:

- Domain
- Application
- Infrastructure
- Presentation

Not every module must contain every layer.

Layers should be introduced according to actual complexity rather than as empty architectural ceremony.

### Domain

Contains business concepts and rules that are independent of UI and infrastructure.

### Application

Coordinates use cases and application workflows.

### Infrastructure

Contains framework/database/storage/external-service implementations.

### Presentation

Contains controllers, requests, resources and UI-facing integration.

---

## 8. Database Ownership

Each module owns the database structures associated with its business domain.

Initial conceptual ownership:

Core:
- users
- roles
- permissions
- role/permission relationships
- departments
- settings

Projects:
- projects
- project memberships

Tasks:
- tasks
- assignments
- comments
- attachments metadata
- activities
- reports

The exact schema and relationships will be designed before implementation.

Database naming remains English.

---

## 9. Authentication and Authorization

Authentication uses Laravel's web/session authentication model unless a later architectural requirement changes this decision.

Authorization is permission-based.

Roles are collections of permissions.

Business actions must be authorized on the backend.

Frontend permission checks are for UX only and must never replace backend authorization.

---

## 10. Localization Architecture

User-facing strings must not be hard-coded into business logic or Vue components where localization is required.

Persian is the initial locale.

English remains the programming/documentation language.

The application must support a future locale switch without redesigning the UI architecture.

RTL is the default presentation direction for the initial release.

---

## 11. Date, Time and Timezone

Database storage uses standard Gregorian DateTime-compatible values.

The application must distinguish:

- Stored timestamp
- Application timezone
- User-facing formatted date

Jalali presentation belongs to the presentation/localization layer and must not alter database storage semantics.

Timezone must be configurable.

---

## 12. File Storage

File handling must use Laravel's filesystem abstraction.

Business logic should not depend directly on a local filesystem path.

Attachments must have controlled access.

Uploaded files must be validated and stored using safe generated filenames.

The architecture must permit a future switch from local storage to S3-compatible object storage.

---

## 13. Infrastructure Evolution

Redis is not required during the initial bootstrap.

It may later be introduced for:

- Cache
- Queues
- Rate limiting
- Temporary state
- Other justified use cases

Laravel Reverb/WebSocket is also deferred until real-time functionality requires it.

---

## 14. Database Platform

Microsoft SQL Server is the target database.

SQLite may exist in the Laravel skeleton but is not considered the production database architecture.

The application must be tested against SQL Server before database-dependent feature development is considered complete.

---

## 15. Frontend Architecture

Vue 3 + TypeScript + Inertia.js is the frontend architecture.

Components should remain focused.

Avoid large components containing:

- Data fetching
- Business rules
- Complex state management
- Multiple unrelated UI responsibilities

Reusable UI components belong in an appropriate shared UI layer.

Business-specific components remain within their module.

---

## 16. API / Transport

The initial application uses Inertia.js rather than creating a separate SPA/API architecture.

A separate public API is not required unless a future requirement justifies it.

---

## 17. Testing Architecture

Tests should exist at appropriate levels:

- Unit tests for isolated business logic
- Feature tests for application behavior
- Authorization tests for permissions
- Integration tests where infrastructure boundaries require them

Tests must validate actual behavior.

Tests must not be weakened or bypassed merely to obtain a passing result.

---

## 18. Architectural Change Policy

Significant architectural changes require:

1. Identification of the problem.
2. Explanation of alternatives.
3. Selection of the preferred approach.
4. Documentation update.
5. Implementation.
6. Appropriate tests.

No major architectural change should be introduced silently.

## Internal Organization Structure

The initial system represents a single internal company. The internal organization is not modeled as an `organizations` table.

Users and departments have a many-to-many relationship through `department_memberships`. A user may belong to zero, one, or multiple departments. At most one membership per user may be marked `is_primary`; this is an application/domain rule.

Departments support unlimited hierarchy through `parent_id`. Each department may have one manager through `manager_id`, and the department manager must also be a member of that department. A user may manage multiple departments.

The legacy `users.department_id` field is removed after migration of existing assignments to `department_memberships`.

External organizations (customers, suppliers, partners, and their contacts) are a separate future domain and must not be merged with the internal organization structure.

External organizational units own their external manager/addressee configuration. An ExternalDepartment may select one active ExternalContact from that same unit and stores the unit-level organizational title prefix, position, personal salutation and professional title. These fields must not be moved to internal Departments or required on every ExternalContact. Legacy contact-level fields may remain for historical compatibility only.


---

## 18. Operational Backbone Architecture

The original Project/Task-first design remains valid, but the system is now explicitly treated as an enterprise operational platform rather than a collection of isolated CRUD modules.

The stable architectural backbone is:

**Identity & Organization → Cartable → Workflow → Work Items → Documents → Audit/Notifications**

Business modules such as Correspondence, CRM, HR, Procurement and Inventory build on this backbone.

### 18.1 Work Item vs Workflow

A Task is a unit of execution. A Workflow is the process that controls how work moves between actors and states.

Do not encode workflow semantics by continually expanding the Task status enum.

Task execution state and review state are separate concepts. The target lifecycle supports:

- execution: todo, in_progress, submitted
- review: not_required, pending, approved, rejected

Typical flow:

Employee → Submit → Manager Review → Approve → Completed

or:

Employee → Submit → Manager Review → Return with reason → Employee continues

The exact persistence model will be finalized during Workflow V1 design.

### 18.2 Assignment vs Review/Approval

Assignment answers who performs the work.

Review/Approval answers who evaluates the submitted work.

They must remain separate domain concepts.

The first Workflow V1 must support actor resolution such as:

- current task assignee
- task creator
- department manager
- project manager
- specific user
- specific role

Do not hard-code department-manager checks into individual business modules when the same rule can be represented as a workflow actor resolver.

### 18.3 Task Dependencies

Dependencies must support more than a single next-task relation.

The target model must allow at least:

- sequential dependency
- completion-gated next work
- multiple predecessors
- future branching/conditional transitions

A dependency should reference work items/process steps rather than copying task data.

### 18.4 Documents

Documents are a first-class cross-module domain, not merely task attachments.

Target concepts:

- Document
- Document Version
- Document Link
- Document Access
- optional document metadata/type/category

A document may be linked to:

- Project
- Task
- Workflow instance/step
- Correspondence
- future contracts, HR records, CRM records, etc.

When work moves from one task to another, the same document reference should be passed forward rather than duplicating the file.

Storage remains behind Laravel Filesystem abstraction so local storage can later move to S3-compatible storage.

### 18.5 Cartable / Inbox

A unified Cartable is a first-class application concept.

It will eventually aggregate actionable items such as:

- My Tasks
- Tasks awaiting my review
- My referrals
- Documents requiring action
- Incoming correspondence
- future approvals/requests

Modules own their records, but Cartable provides the user's operational entry point through module contracts/read models. It must not become a second owner of business data.

### 18.6 Events and Module Boundaries

Modules must communicate through explicit contracts and domain/application events where appropriate.

Examples:

- TaskSubmitted
- TaskApproved
- TaskReturned
- WorkflowStepCompleted
- DocumentLinked
- CorrespondenceReferred

Events should notify other modules without creating direct database coupling.

### 18.7 Workflow V1 Scope

Workflow V1 is intentionally not a visual workflow designer.

Initial scope:

- workflow definitions
- workflow instances
- ordered steps
- actor resolution
- task creation/execution
- submit
- approve
- reject/return
- transition history
- sequential and dependency-aware progression
- audit integration

A visual designer, conditional branching UI and advanced rule engine are deferred until the domain model proves stable.

### 18.8 Architectural Boundary

The platform should provide shared operational capabilities, not attempt to replace every specialized ERP.

Core/backbone owns:

- identity
- organization
- authorization
- cartable
- workflow
- documents
- notifications
- audit
- shared search/reporting infrastructure

Future business modules own their domain data and rules.

This boundary is mandatory for long-term maintainability.


## User & Organization Onboarding

- Public self-registration is disabled; this is an internal organizational system.
- `SYSTEM_ADMIN` is a normal user with the system role and does not require department membership or an organizational position.
- User profile data is separated from the authentication record in `user_profiles`, including employee code, national ID, birth date and avatar path.
- Initial department membership may be supplied during user creation. Subsequent department membership changes use the dedicated `users.manage_departments` permission and endpoint rather than general user editing.
- New users are created inactive by default and receive an invitation link. The user activates the account by choosing their own password.
- Direct password creation remains possible only when an administrator explicitly creates an active user.

## Correspondence print rendering — physical A4 coordinate model (2026-11-09)

The browser-native print renderer uses two coordinated layers with one physical page origin:

- **Physical template plane:** 210 × 297 mm, positioned against the physical A4 page origin for absolute metadata, heading, repeating header/footer and other template elements.
- **Flowing text plane:** natural document flow for browser pagination. Its horizontal box spans 210 mm and applies the configured left/right text margins once as padding. Its vertical start/end are constrained by `@page` top/bottom margins, each equal to the greater of the text-edge margin and reserved header/footer height.

Horizontal `@page` margins must remain zero in this model; applying them as well as flow-box padding would create a second margin layer and shrink/shift the coordinate plane. The physical template plane is vertically offset from the `@page` content origin by the effective top safe area. Body content remains in normal flow so Chromium can fragment it across pages; repeating template elements remain page-positioned.

The screen A4 preview and browser PDF still require explicit visual acceptance. Browser-specific pagination and fixed-element behavior must not be treated as verified solely from CSS or PHP tests.

## 2026-11-09 — Outgoing dispatch stage and recipient title prefix

- The existing external tracking columns are reused; no duplicate schema was introduced. Outgoing letters in `awaiting_dispatch` are now included in the `needs_action` state filter for all active Secretariat members, fixing the hand-off that previously made the newly registered outgoing letter disappear from the actionable list.
- Final dispatch now requires both a dispatch method and a sent date while the letter is in `awaiting_dispatch`. The workflow service independently enforces the same invariant before recording `dispatched`; external registration number/date remain optional tracking metadata. While awaiting dispatch, only Secretariat members/system administrators may edit this stage; creator/task-owner tracking permissions resume outside that state.
- Added `{{recipient_organizational_title_prefix}}` to the addressing element token allow-list, designer token catalog/sample values, and print resolver. It reads the immutable `organizational_title_prefix` captured from the selected external contact at registration.
- Frontend build, focused correspondence tests, and manual Secretariat workflow verification are pending. Development only; master/release/server unchanged.

## 2026-11-10 — Recipient personal title prefix token

- Added `{{recipient_personal_title_prefix}}` to the addressing/heading element token catalog. It resolves from the external contact's immutable `recipient_addressing_snapshot.personal_salutation` value in print, independently of `{{recipient_title}}` (which continues to combine personal salutation and professional title for backward compatibility).
- No database migration is needed; the personal salutation is already captured in the recipient addressing snapshot. Build and correspondence regression tests are pending. Development only; master/release/server unchanged.

## 2026-11-10 — Rich-text editor and appendix print architecture

- Added `CorrespondenceRichTextEditor.vue` as a shared editor for main-letter body and appendix body. It uses DOM Selection/Range operations and emits HTML through `v-model`; it does not use `document.execCommand` or introduce an npm dependency. Contextual controls are shown for table, image, and shape selections.
- Server-side `sanitizeBody` now permits a constrained set of rich-text tags and formatting properties. Images are restricted to PNG/JPEG/WEBP base64 data URLs with a size ceiling; hyperlinks are restricted to HTTP(S)/mailto. Arbitrary event handlers, external image URLs, scripts, and unapproved styles are not retained.
- Correspondence schema now has `appendix_mode` and `appendix_body`. Appendix files are stored as document links with purpose `correspondence_appendix`, distinct from original incoming-letter scans and main-letter uploads.
- Print preview computes main and appendix page counts independently. Main content includes issuer/signature flow; appendix content starts on the next physical sheet and receives “پیوست ـ صفحه N از M” numbering. Automatic attachment summary combines measured text pages and linked appendix-file count.
- Keep all physical output in the existing preview-generated A4 sheet model. Any page-count mismatch must be corrected in measurement/layout code, never by allowing Chromium to repaginate the content independently.
- Verification remains pending: build, feature tests, interactive browser checks, and Chromium PDF comparison.


## 2026-11-10 — Focused correspondence editor usability improvements

- Kept the existing lightweight correspondence-body editor; no editor-engine migration or new npm dependency was introduced. The editor remains limited to the letter body/appendix body and does not own letterhead, headers, footers, stamps, signatures, or A4 pagination.
- Replaced text-character toolbar symbols with consistent Lucide icons from the already-installed `@lucide/vue` package, using Word-familiar visual metaphors for formatting, alignment, lists, undo/redo, tables, images and shapes.
- Expanded contextual table controls: table width, cell background, border color/thickness, cell padding, and horizontal/vertical cell alignment, alongside existing row/column insertion/deletion.
- Expanded image controls with height and border presets, retaining width, alignment, replacement and removal.
- Expanded shape controls with width, height and border thickness, retaining fill/border colors and removal.
- This is a targeted UI/control improvement, not a replacement for a full Word editor. Advanced freeform resizing/positioning, multi-cell merge/split, and complex image text-wrapping are not included. Existing DOM Selection/Range behavior and HTML sanitization still require interactive verification.
- Verification pending: run `git pull origin development`, `npm run build`, then manually verify toolbar rendering, table/image/shape controls, save/reopen, and preview/print preservation. No build, PHP tests, or browser/PDF acceptance has been run for this change.
- Development branch only; master, release and server unchanged.


## 2026-11-10 — Correction: correspondence editor controls are still in progress

The prior 2026-11-10 entry overstated completion. The initial toolbar/control patch did NOT provide full Word-like table, image, and shape behavior. Do not treat that entry as acceptance or completed functionality.

Current incremental work on `development` adds: numeric millimetre inputs for table/image/shape dimensions; numeric cell width/height and padding; table/row/column selection and Shift-click rectangular cell selection; same-row cell merge and colspan split; border side targeting, border style/color/width; a fixed theme color swatch palette plus custom color input; image text-flow modes (inline, block, float left/right); and pointer-based cell edge resizing. These are implementation attempts only and have not been built or browser-tested.

Known gaps / acceptance blockers:
- Border targeting for inner grid lines and complex selections needs browser verification and may need refinement; the current “split cell” handles colspan, not rowspan or arbitrary multi-cell splitting.
- Table resizing currently acts on a cell edge and may not behave like Word's shared column-boundary drag in every table layout; verify and refine.
- Shape color palette and full Word-style contextual ribbon remain incomplete; native color input behavior is browser-dependent.
- Image wrapping and mm sizing need preview/print verification; float behavior may interact with letter pagination.
- Dragging table row/column boundaries, merge/split edge cases, selection persistence, and sanitized HTML round-trip are not accepted until manually tested.
- There is no claim of Word-equivalent behavior. Build, type-check, browser tests, save/reopen, and A4 preview/print comparison are all pending.

Next validation must start with `git pull origin development`, then `npm run build`. Do not move to master/release/server. Report actual build/test results before claiming completion.


## 2026-11-10 — Further editor implementation (not yet accepted)

The latest development commits further implement rectangular multi-cell selection (Shift-click), table/row/column selection, rectangular cell merge, colspan/rowspan split, per-side border formatting with outer/inner targeting, theme swatches plus custom colors for text/highlight/table cells/shapes, numeric mm sizing for table/image/shape and cells, image text-flow modes, and pointer-based shared table column/row boundary resizing.

These are code-level implementations only. The feature remains **in progress / unverified**. In particular verify: selection behavior across cells; merge/split with tables containing existing spans; border application to rectangular selections; boundary dragging in fixed and auto table layouts; numeric dimension persistence; color palettes in the actual browser; image float/wrapping effects on A4 preview and printed PDF; and HTML sanitization/save-reopen. The current implementation is not equivalent to the full Microsoft Word table engine and must not be described as such. No build, automated tests, or browser acceptance has been run.

## 2026-11-11 — Rich-text editor interaction layer refinement (unverified)

- The Vue editor now presents color controls as compact dropdown palettes rather than inline swatch strips. Current computed color is shown on each palette trigger; palette variants cover text, highlight, table borders, image borders, shape fill and shape outline.
- Table selection supports pointer drag range selection in addition to Shift-click. Table alignment actions set horizontal placement within the editable body.
- Image/shape interaction adds visible selected-state outlines, rotation/flip metadata expressed as inline transforms, and contextual right-click menus. Image sizing uses intrinsic aspect-ratio metadata; shape outline width is adjustable.
- Inline image client cap increased to 350 KB. Base64/data-URL expansion means request validation and server-side sanitizer constraints must be checked before treating this as a supported storage limit.
- These changes do not alter the editor's scope or print architecture. Verify sanitizer allowlisting for transform/aspect-ratio properties, event cleanup, selection across rowspan/colspan, and preview/print rendering before acceptance. Build and browser tests have not been run.

## 2026-11-11 — TypeScript correction
Fixed Vue `ref` access in table pointer-drag selection: assignments and reads now consistently use `dragSelection.value`. This addresses the reported TS2588/TS2339 errors at the drag-selection handlers. The correction is committed to `development`; build has not yet been rerun and no build success is claimed.


## 2026-11-11 — Editor property-panel synchronization

The correspondence editor's contextual property controls now derive displayed width/height from the selected DOM element's rendered bounds (converted from CSS pixels to millimetres), rather than fixed defaults. Image ratio locking is explicit opt-in state; when enabled, the paired dimension is calculated from intrinsic image ratio. Numeric paragraph controls apply a line-height multiplier and paragraph-after spacing in pixels. Color menus are dismissed by an outside-pointer listener scoped to the editor root; clear/no-color operations remove or disable the relevant inline styles. These changes are local to the Vue editor and do not change persisted schema or print architecture. Build, sanitization round-trip, browser and print validation remain pending.


## 2026-11-11 — Editor dimension and border reset refinement

Dimension readback now uses the selected element's untransformed layout box (`offsetWidth`/`offsetHeight`) so rotation does not distort the width/height values shown in the property controls. Clearing a table border disables that side; choosing a color afterward restores a visible solid border. Image intrinsic-ratio handling now registers the load callback before assigning the data URL. These are source-level refinements only; build and browser verification remain pending.


## 2026-11-11 — Text highlight clear action

The highlight palette's no-color action now removes the inline background color from fully selected highlighted ancestor elements instead of applying another transparent wrapper. Partial-selection behavior still requires browser acceptance. This is a source-level correction only; no build or browser verification is claimed.


## 2026-11-11 — Build feedback: unsupported Lucide icon

The user's production build identified `BorderAll` as unavailable from `@lucide/vue`. Replaced the unsupported icon reference in the shape-outline color control with the already-used/exported `RectangleHorizontal` icon and removed `BorderAll` from the import. This is a targeted compile-error correction; the build has not yet been rerun, so further build errors may remain. Development branch only.


## 2026-11-11 — Contextual selection, font-size readout and RTL dropdown refinement

- Preserved the selected image/shape/table-cell context while focus moves between the contenteditable surface and contextual toolbar, preventing selectionchange/focus events from hiding the relevant contextual tab.
- The font-size dropdown now reads the computed size at the current selection range endpoints, displays the actual point size (including custom sizes), and indicates a mixed-size selection rather than silently showing a fixed default.
- Styled editor dropdowns with a consistent left-side chevron, RTL option alignment, reserved arrow space, and control-specific minimum/maximum widths to prevent the arrow overlapping option text and improve fit for long labels.
- Source-level implementation only. Build and browser acceptance are pending; verify image selection/tab persistence, shape/table contextual tabs, font-size readout for preset/custom/mixed selections, and dropdown layout at desktop and narrow widths. Development branch only; master/release/server unchanged.


Follow-up in the same editor refinement: clicking in ordinary text now clears a previously selected table cell and its range anchor, so stale table context cannot keep the table tab visible after the user has moved outside the table. Browser verification remains pending.


## 2026-11-11 — Editor interaction and dimension correction

- Added outside-pointer dismissal for the editor's right-click context menu; interactions inside the menu do not dismiss it prematurely.
- Kept the browser text selection active when switching editor tabs by preventing tab-button pointer focus, while also snapshotting the selected range before toolbar interaction.
- Restored normal caret placement and typing inside table cells. Cell pointer-down no longer unconditionally prevents the browser's default caret action; rectangular drag selection is reserved for Shift+drag, while edge dragging remains available for resizing.
- Added a reactive dimension revision so width/height fields are recalculated after DOM style mutations and commits instead of retaining stale displayed values.
- Improved image dimension application by removing the CSS max-width clamp and applying explicit box sizing; shape dimensions now apply inline-block and border-box sizing; table dimensions validate positive numeric values and remove max-width clamping for explicit widths.
- Implementation is source-level only. Build and browser acceptance are still required. Verify right-click menu outside dismissal, retained text selection while switching tabs, typing/caret placement in table cells, and independently changing/readback of table/image/shape width and height. Development branch only; master/release/server unchanged.

## 2026-11-11 — Rich-text editor dimension persistence and partial highlight clearing

- Prevented the `modelValue` watcher from replacing the editor DOM while focus is anywhere inside the editor shell, including toolbar inputs. This avoids invalidating the selected image/table/shape DOM references during dimension edits. Deferred external synchronization until focus leaves the editor shell.
- Reworked highlight removal to extract the selected range, remove background-color declarations only from the extracted fragment, and restore the selection. Partial selections now clear without erasing the background of unselected text or removing unrelated inline formatting.
- The changes are committed on `development` only. Frontend build and browser acceptance remain pending; verify image, table, cell and shape width/height edits, then test clearing the background of both a whole highlighted phrase and a partial selection.

## 2026-11-11 — Preserve contextual tabs and selected ranges across tab clicks

- Root cause of the contextual tab disappearing: the tab strip itself was outside `.rte-toolbar`. `refreshContext()` therefore treated focus on a contextual tab as leaving the editor/toolbar, cleared table/image/shape context, and forced the active tab back to Home. Added the toolbar marker to the tab strip so contextual object state is retained when switching tabs.
- The same omission prevented `preserveEditorSelection()` from snapshotting a text range when the user clicked the tab strip. The tab strip now participates in the same selection-preservation path as the tool controls, allowing the no-background action to receive the saved selection.
- This is a source-level correction. Build and browser acceptance are still pending; verify contextual tabs remain visible after clicking them and that the no-background action clears both complete and partial text selections.

## 2026-11-11 — Rich-text dimension controls and text highlight clearing follow-up

- Re-inspected the actual editor handlers and template bindings. The previous dimension setters wrote ordinary inline widths while the table remained in automatic table layout; in that mode cell widths are advisory and the browser can redistribute them. The setters now apply explicit important dimensions, disable the table max-width constraint, and use fixed table layout when setting table/column widths. Image and shape dimensions are also applied explicitly so generic editor image constraints cannot cap the requested size. Cell height is applied to its row as well as the cell.
- The previous text-highlight removal only removed the `background-color` longhand from extracted HTML. It left the CSS `background` shorthand and semantic `<mark>` highlights untouched. The revised handler clears both background properties and unwraps selected `mark` fragments while operating on the extracted selection, preserving adjacent unselected formatting.
- These are code-level corrections based on the observed implementation paths. Production build and interactive browser verification have not yet been run; do not mark either behavior accepted until the owner verifies the actual editor. Development branch only; master/release/server unchanged.

## 2026-11-11 — Rich-text dimension controls and inherited highlight clearing

- Re-inspected the actual editor handlers and bindings. The previous dimension setters wrote ordinary inline widths while tables remained in automatic table layout; cell widths are advisory there and the browser may redistribute them. Table/column sizing now uses fixed table layout and explicit dimensions; image and shape dimensions are applied explicitly so generic editor constraints cannot cap the requested size. Cell height is applied to the row as well as the cell.
- The previous highlight remover only cleared the extracted fragment. When the selection was inside a highlighted wrapper, the source `span`/block remained the owner of the background, so reinserting plain selected text still inherited that color. The revised handler captures and clears the source ancestor chain as well as the extracted fragment, removes both `background-color` and `background`, and unwraps `<mark>` nodes.
- These code changes address the implementation paths identified in review. Production build and interactive browser verification have not yet been run; neither behavior is accepted until the owner verifies the editor. Development branch only; master/release/server unchanged.

## 2026-11-11 — Keep contextual tabs active while editing element dimensions

- Confirmed the tab regression was caused by focus being left inside a conditional toolbar panel. Switching tabs unmounted that panel via `v-if`; browser focus then fell back to `body`, and the document `selectionchange` handler ran `refreshContext()`, which interpreted the missing editor selection as deselection and forced the active contextual tab back to Home.
- Added an explicit tab-switch operation that moves focus to the persistent tab-strip button before changing the active panel and snapshots the editor range. `refreshContext()` now treats focus on the tab strip as an intentional editor interaction and does not clear the selected table/image/shape or reset the active tab.
- This also preserves the selected element references required by the width/height controls while moving from the editor or one toolbar panel to the contextual settings panel. The previously updated dimension setters remain in place: fixed table layout for width changes, explicit table/cell dimensions, row height, and explicit image/shape dimensions.
- Build and interactive browser acceptance are still pending. Verify tab persistence and actual element geometry changes before accepting this fix. Development only; master/release/server unchanged.


## 2026-11-11 — Image/shape dimension setters and shape-tab selection correction

- Root cause in contextual selection refresh: the editor-focus path returned early when an older connected image/shape/cell ref existed. That stale ref could mask the newly selected object before the click handler refreshed it. Context refresh now preserves refs only while focus is in a toolbar; with editor focus it resolves the current Selection/Range instead.
- Before toolbar focus changes, contextual pinning now resolves the current object from the saved editor range and updates the image/shape/cell refs and context together. This protects the shape tab from being removed by an intervening selectionchange and avoids pinning a stale object.
- Image and shape dimension fields now read through their selected-object resolvers, not only the transient refs. Their setters validate that the target belongs to this editor and synchronize the active object/context before applying dimensions.
- Shape dimensions now override the editor's minimum-size constraints and maximum-width constraint, in addition to applying explicit important width/height and border-box sizing. Image sizing continues to remove max-width clipping before applying dimensions.
- Code updated on development only. Build and browser acceptance have not yet been run; verify image width/height, shape tab persistence across repeated tab switches, shape width/height, and saved HTML after edits before marking complete.


## 2026-11-11 — Root-cause correction: stable contextual tabs and DOM-target selection

- Previous tab implementation generated the table/image/shape tab buttons conditionally from reactive context. When a selection/focus event briefly cleared context, Vue removed the focused tab button; browser focus fell back to body and the editor then reset the active tab. This explains why tab failures returned across image, table, and shape.
- Contextual tab buttons are now rendered permanently in a stable tab strip. Table/image/shape buttons are disabled when no matching object is selected instead of being mounted/unmounted. Switching a tab therefore cannot destroy the focused button.
- Object identity is now captured from the actual editor pointer/click target (img, [data-editor-shape], td/th, or table) into one persistent contextTarget ref. It is no longer reconstructed from a browser Selection/Range during toolbar focus changes; browser caret positions are unreliable for non-text objects. refreshContext() preserves that DOM target while toolbar controls have focus and resolves it when editor focus returns.
- Image, shape, and table contexts are synchronized from the same target helper. Image/shape dimension setters update the authoritative target ref before applying styles. Context-menu selection and table drag-selection also update the target. Removing an image/shape clears the target and contextual state.
- Image/shape dimension CSS remains explicit; the dimension readback decimal parser was corrected. Build and interactive browser verification are pending. Do not mark the UI issue complete until the project build and browser tests confirm tab persistence and rendered dimensions for all three object types.
- Changes are limited to the development branch; master, release, and server branches were not changed.


## 2026-11-11 — Final selection resolver hardening

- Dimension target resolvers now consult the authoritative contextTarget first, then fall back to the connected typed reference and saved editor range. This prevents a still-connected but previously selected image/shape/cell from being reused after the user clicks another object.
- Image aspect-ratio calculation now falls back to rendered geometry while the image is not yet decoded, avoiding zero/invalid ratios when the dimensions are changed immediately after insertion.
- Decimal authored CSS dimensions are parsed using a literal decimal-point character class. No CI workflow is configured for the development branch; build and browser interaction remain unverified until run in the project environment.


## 2026-11-11 — Contextual settings readback correction

- Root cause found in the object-settings resolver chain: image, shape, cell, and table resolvers could fall back from the latest explicit click target to a still-connected typed reference or the saved text Selection/Range. A stale saved range could therefore make settings display or modify a previously selected object instead of the object just clicked.
- Contextual object resolvers now use only the connected `contextTarget` established by the latest editor pointer/click event. Text Selection/Range remains available for text-editing commands, but is no longer used as a fallback for object-specific settings.
- Editor pointer/click selection now advances the dimension readback revision so width/height controls refresh even when the same object is clicked again. Table-cell and table resolution follow the same explicit target.
- **Validation status:** code committed to `development`; production build and interactive browser verification are still pending. Do not treat the issue as accepted until the user verifies that selecting different images/shapes/tables shows each object's own dimensions and that edits affect only that object. No changes to `master`, `release`, or `server`.


## 2026-11-11 — Restore unmodified table drag selection and editor-shell focus handling

- Table range selection now begins on an ordinary primary-button press and becomes a rectangular multi-cell selection only when the pointer crosses into another cell. A simple click or text drag contained within one cell is left to the browser, preserving caret placement and native text selection. Shift-click range selection remains supported.
- The drag anchor is the cell actually pressed, not a previously focused cell. During a cross-cell drag, the native text range is cleared and the rectangle is painted; the final active cell and contextual target are synchronized at pointer-up.
- Context refresh now treats every focused descendant of the editor shell (tab strip, toolbar controls, color popovers and contextual controls) as an internal editor interaction. It preserves the connected object target and active contextual tab rather than clearing selection because focus is no longer in the contenteditable node. Leaving the entire editor shell still clears contextual selection.
- This is a source-level correction on development only. Production build and browser acceptance remain pending. Verify plain mouse drag across cells (including multi-row and RTL tables), ordinary text selection/caret placement within one cell, Shift-click range selection, and switching among Home/Insert/Table/Picture/Shape tabs without losing the selected object's settings. Do not mark accepted until these checks pass.

## 2026-11-11 — Pin contextual object identity across toolbar focus

- Follow-up inspection found that the editor relied on a single transient `contextTarget` while the browser moved focus from a selected table/shape into contextual toolbar controls. The image path happened to retain a stable target more often, but table/shape controls could resolve against a changed or collapsed document selection.
- Added an explicit pinned object reference captured at the editor-shell pointerdown capture phase before toolbar focus changes. Context refresh and dimension target resolution now prefer that still-connected pinned object; a new pointer interaction inside the editable document clears the old pin and selects the newly targeted object. This applies consistently to images, shapes, table cells and tables.
- This change addresses target identity/focus timing; it does not establish that all dimension changes render correctly. Table/shape/image width and height fields, persistence after editing, and contextual-tab stability still require browser acceptance. No build or browser test has been run for this change. Development branch only; master, release and server unchanged.

## 2026-11-11 — Fix transient contenteditable blur resetting contextual tabs

- Root cause: table cells and shapes are editable content (contenteditable), unlike images. Moving focus from these targets to a toolbar tab/control can emit `selectionchange` during the brief blur/focus handoff. `refreshContext()` previously interpreted the transient `document.activeElement` outside the editor shell as a confirmed exit, cleared the contextual target and reset the active tab to Home. The image path generally did not trigger the same caret/selection transition, explaining the difference.
- `refreshContext(forceClear = false)` now preserves a still-connected pinned contextual object during transient focus gaps. A real exit is confirmed separately: an outside document pointerdown clears context immediately, while shell focusout waits for `nextTick()` and then calls `refreshContext(true)` after focus has settled. This avoids treating selectionchange as proof of leaving the editor.
- The same preservation keeps table/shape targets available while dimension inputs receive focus and their change handlers execute. Existing dimension conversion and CSS application routines were not rewritten in this correction.
- Source-level verification only; no production build or interactive browser test has been run. Acceptance must verify table and shape tabs remain active when clicking their controls, and width/height values update the selected object. Development branch only; master, release and server unchanged.


## 2026-11-11 — Correct contextual toolbar pointer scope and keyup typing

- Fixed the reported `vue-tsc` failure: the contenteditable's `keyup` event no longer passes its `KeyboardEvent` into `refreshContext(forceClear?: boolean)`; it calls a dedicated zero-argument `onEditorKeyUp()` wrapper instead.
- Narrowed contextual selection pinning to pointer interactions originating inside `.rte-toolbar`. The editor-shell capture handler now ignores pointerdowns in the editable document, so selecting a new table or shape cannot first pin a stale previously selected object. The redundant tab-strip capture handler was removed; the shell capture handler still snapshots toolbar targets before focus changes.
- This corrects a concrete event-routing defect and the reported TypeScript error. It is not yet evidence that the contextual-tab or dimension issues are fully resolved. The local production build and browser verification remain pending; specifically verify table/shape tab persistence and numeric width/height changes. Development branch only; master, release and server unchanged.


## 2026-11-11 — Fix mouseup event typing in correspondence editor

- Fixed the next `vue-tsc` event-handler mismatch: the editor content area's `@mouseup` now calls a zero-argument `onEditorMouseUp()` wrapper rather than passing Vue's `MouseEvent` to `refreshContext(forceClear?: boolean)`.
- The wrapper preserves the intended context refresh behavior while preventing a DOM event from being interpreted as the optional force-clear Boolean.
- This is a compile-time correction only. It does not establish that contextual tabs or numeric dimension editing work; those still require the production build and browser interaction verification. Changes are restricted to the `development` branch.

## 2026-11-11 — Draft print preview boundary

- The persisted print route remains read-only and restricted to registered correspondence. A separate authenticated POST correspondence.preview endpoint is used for unsaved outgoing drafts; it validates the submitted snapshot, checks the selected originating department against the current user's active department memberships/management, resolves active external recipient records, and constructs an unsaved Eloquent model in memory.
- Both persisted and draft previews share the same print-prop/template rendering path and Correspondence/Print A4 renderer. The draft path does not call save() and does not write correspondence, document, workflow, or audit records. The preview is explicitly marked so its navigation does not link to a nonexistent persisted record.
- The form sends the snapshot using a native CSRF-protected POST to a new tab. Uploaded file bytes are intentionally excluded; the print page shows a notice when main-file composition is selected.
- The editor toolbar uses one sticky wrapper around the tab strip and the active contextual controls. Its top offset is 4rem to clear the app's 64px sticky topbar; the editor shell uses visible overflow so sticky positioning and popovers are not clipped.
- Verification is pending; do not infer runtime correctness from source changes alone.

## 2026-11-11 — Constrain rich-text tables to printable body width

- The rich-text body is stored as HTML and rendered in the A4 print page through `v-html`. Inline important styles in stored markup outrank normal renderer styles. The previous resize implementation persisted `max-width:none!important` on tables and cells, explaining why only resized tables overflowed.
- The editor now persists a 100% max-width constraint; the print renderer additionally normalizes existing stored tables/cells after mount and before pagination measurement, so old letters are corrected without rewriting database content. Fixed layout and wrapping prevent long cell content from forcing overflow.
- Regression/build verification pending.


## 2026-11-14 — Correspondence editor context menus, object deletion and row-height consistency

- Expanded right-click menus by target: text now exposes common formatting, paragraph alignment, list, clipboard and select-all actions; tables expose row/column insertion and deletion, row/column/table selection, merge/split and table deletion; pictures and shapes expose rotation, flipping, z-order and deletion actions. These are native editor operations, not a replacement editor.
- Added Delete/Backspace handling for the currently selected/pinned image or shape. A table is removed with Delete/Backspace only when the full table is selected; a normal caret inside a cell retains normal text-editing behavior.
- Corrected row-height ownership: changing a cell's height now writes the shared height on its parent row and clears conflicting per-cell height overrides. Reading the height from any cell in that row resolves the parent row's authored/rendered height, so sibling cells report the same value.
- **Status: source changes implemented, not verified.** Run Vue/TypeScript production build and browser acceptance for each right-click menu, clipboard/formatting actions, object Delete/Backspace, full-table selection/deletion, and row-height readback from every sibling cell. Clipboard behavior and browser-specific contenteditable keyboard handling require real-browser confirmation. Development branch only; master/release/server unchanged.


## 2026-11-14 — Organization correspondence settings and numbering templates

- Reorganized the Organization settings navigation labels to `مشخصات سازمان`, `واحدهای اصلی سازمان`, and `مکاتبات`; correspondence now has internal `شماره‌گذاری نامه` and `تنظیمات نامه` views.
- Added separate editable templates for outgoing letter numbers and Secretariat registration numbers. Supported placeholders currently include Persian/Gregorian year, month and day variants, `Dept`, and exactly one `Num-1..12-r|c` sequence token. Separators are literal template text.
- Added a scoped counter table keyed by counter type and template-derived scope. `r` scopes the sequence to the values of non-counter placeholders actually present; `c` uses one continuous scope. Allocation is transactional, row-locked, and checks existing correspondence numbers before returning a value. Existing legacy counters and historical correspondence numbers are retained.
- Added organization defaults for editor font family/color/size and table/shape border colors. New correspondence body content receives an inline typography snapshot; editor table/shape creation uses configured border colors.
- Added A4/A5 setting values in storage/UI; **print pagination remains hard-coded to A4 and A5 is not yet wired to the print pipeline**. Do not treat A5 as supported until print/template measurements are made page-size aware.
- Validation and browser/build/test execution are still pending. The migration must be run before enabling template numbering on an environment.


## 2026-11-14 implementation follow-up

- Added request-level validation for both templates: exactly one `Num-1..12-r|c` token, known date/unit tokens only, no duplicate placeholders, and a 200-character limit.
- Added a reference modal with the token table and examples.
- Added a global per-number-type allocation lock in addition to per-scope counters. This serializes allocations across template scopes before checking existing values, preventing two concurrent template configurations from passing the collision check simultaneously.
- Added feature coverage for `r` resetting by a template-used unit variable and `c` continuing across unit changes; updated organization settings tests for the new persisted fields and existing registration-counter assertions.
- Letter body typography (font family, size and color) is now wrapped into newly created rich-text body HTML so later organization setting changes do not restyle already-created letters. Editor defaults supply table and shape border colors for newly inserted elements.
- Correction to the earlier note: the page-size selector is restricted to A4 because the current preview/print renderer, coordinate system and pagination are A4-specific. A5 is deliberately not offered until that pipeline is refactored; page-size persistence currently represents the supported A4 default only.
- No local PHP/Vue build or PHPUnit run was available from the GitHub editing connection. Tests were added/updated but remain unexecuted. Run migrations and the focused tests before production use.


## Final implementation notes — 2026-11-14

- Persian date fallback now calculates Jalali year/month/day directly when PHP Intl is unavailable, including Persian month names; the Intl calendar formatter is used when available.
- Template validation is enforced both when saving settings and again inside the allocator, including malformed/unclosed placeholder rejection.
- The A4-only page-size control reflects the current A4-only preview/print geometry. A5 is not exposed as a selectable option.
- Focused feature tests were updated for new settings persistence and both counter modes. They have **not been executed** in this editing session; CI status checks returned no reported statuses.


## 2026-11-14 — Correspondence numbering validation and SQLite-compatible counters

- Corrected the registration-numbering request rule to accept the supported `template` format; previously the form rejected every custom registration template before persistence, despite the template parser accepting the tokens.
- Replaced scoped-counter `insertOrIgnore` calls with conflict-safe `upsert` operations that preserve `last_number` on conflict. This avoids Laravel's unsupported SQLite `insertOrIgnore` grammar while retaining unique-key protection and the lock-based allocation path used by supported production databases.
- Kept letter-number and Secretariat-registration-number sequences independent. The registration regression now exercises a templated letter number alongside a simple Secretariat registration number, so it verifies the expected distinct output without incorrectly forcing two independently configured `simple` formats to differ.
- Focused PHPUnit and frontend build have not yet been rerun after these corrections. Development branch only; master, release and server unchanged.


## 2026-11-14 — Correspondence settings cleanup and A5 page support

- Moved organization stamp upload/activation, letterhead upload/removal, and the correspondence-template designer entry point out of the organization-details tab and into Correspondence → Letter Settings. Asset storage and template placement remain separate: uploaded images are managed here, while their position and dimensions remain controlled by the template designer.
- Removed the obsolete numbering preset/order/separator/padding and custom-part-count controls from the organization settings form, request validation, and update persistence. The two explicit token templates are now the only numbering-format inputs; old stored compatibility keys are left intact rather than destructively migrated.
- Replaced native-only color controls for default text, table borders, and shape borders with the same theme palette, standard swatches, and custom color input used by the rich-text editor.
- Added A5 alongside A4. The selected page size is passed to the template designer and print renderer; the designer's paper ratio, millimetre coordinate conversion, safe-area geometry, and page-number placement now use 148×210 mm for A5 or 210×297 mm for A4. Print preview/page slicing, body-height estimation, appendix measurement, and the browser `@page` size use the same selected dimensions. Template-layout validation now checks available width/height against the selected format.
- Added feature coverage for saving A5, A5 designer props, and the unchanged A4 default. PHPUnit and frontend build have not yet been rerun after these changes; browser print acceptance for both A4 and A5 remains required. Development branch only.


## 2026-11-14 — A5 pagination follow-up and obsolete payload removal

- Completed the A5 conversion through the final print-page slicing path: first-page body offset measurement now derives pixels-per-millimetre from the selected page width; body slice translation and page-count estimation use the selected page height; appendix measurement width uses the selected page width. The print toolbar width is also constrained to the selected format, while the print document uses the dynamically generated `@page` size and leaves the outer document width automatic so it does not depend on a descendant CSS variable.
- Removed the old preset/count/order fields from the settings form payload and feature-test payload. The request and controller now consume only the two token templates for numbering, while historical compatibility keys remain stored but are no longer editable through this form.
- The settings feature test now saves A5 and verifies the A5 designer prop; the existing designer preview test verifies the default remains A4. Runtime test/build and browser print checks are still pending.

RC8 deployment follow-up (2026-12-08): approval helper v3 fixes duplicate LF/CRLF rows overwriting each other in the server reader. It selects the actual prepared release hash from the reviewed whitelist, backs up the approval file and replaces only the two exact artifact/migration keys. UTF8/UTF16 duplicate-reader regression and idempotence tests passed. Server activation remains pending. Modem repair report confirms a newer ready receiver instance on COM3; older WAV access failure is historical.

## Incoming-letter attachments and next priorities — 2026-12-09

Incoming registration/edit now exposes the existing appendix controls and preserves appendix mode instead of forcing none. Original scans remain separate from accompanying documents; existing document authorization and storage apply. Correspondence HTTP regression:74 tests/1154 assertions pass; TypeScript/Vite build passes. Full-suite result is tracked in CURRENT_STATUS. Next:fax destination extensions, then unit email send/receive, including deletion on the mail server (not local-only hiding). No mail credentials have been requested or stored.

## Fax destination extension — 2026-12-09

See docs/FAX_DESTINATION_EXTENSION_20261209.md. Source supports optional destination keypad and bounded wait in automation and standalone composer; direct-number behavior is preserved. New additive migration is test-only until approved deployment. Unit email implementation and acceptance boundaries are recorded in docs/UNIT_EMAIL_20261209.md; the owner accepted manager/delegate access.
## اصلاح طراح قالب مکاتبات — 2026-12-14

پیش‌نمایش طراح قالب از مختصات درصدی صفحه استفاده می‌کند و شماره صفحه نیز از همان مسیر عمومی المان‌ها رندر می‌شود تا پیش‌نمایش و خروجی هم‌راستا بمانند.


## Recipient heading variables — 2026-12-26

RecipientAddressing resolves external recipient data for previews and the registration snapshot; registered print uses the stored snapshot.

## External organization addressing — 2026-12-27

ExternalOrganization has a nullable manager contact FK and nullable addressing fields. RecipientAddressing resolves direct and unit addresses and validates contact scope; registered snapshots stay immutable.

InternalOrganizationAddressing reads the singleton organization settings. Direct letters store the manager identity and heading in the existing recipient snapshot and route to the selected user on registration.

## Payroll module
App\\Modules\\Payroll owns payroll settings, encrypted entries and immutable published slips. Legacy Access rows are staged encrypted and imported into the existing users table. The internal source link provides idempotency. See docs/PAYROLL_KPMM.md.

Payroll uses a scoped Inertia draft guard and the shared Modal component for navigation confirmation.
The attendance draft uses the shared payroll calendar and shift settings delivered by the staff-only workspace. Shift filling is a client-side edit saved through the existing validated attendance endpoint.
PayrollWorkSchedule determines the applicable shift or off-day status for summary calculations. The additive weekly schedule migration preserves the previous six-day schedule and copies the existing shift into Thursday.
Payroll attendance and its recalculated summary share one transaction. The server rejects a mismatched client preview.
Payroll annual wage entry supports copying a field downward and atomic saving of changed months. Published payslips remain locked.
Annual wage management selects the employee and year; attendance summaries are managed in the attendance workspace.


## Number presentation

Shared number presentation is implemented in resources/js/Utils/persianNumbers.ts. Editable controls are excluded from display formatting.


## Phonebook and payroll number presentation

Use data-number-phrase to isolate a displayed value from surrounding text for number presentation.


## Persian inputs and tax brackets

Shared Persian numeric and time inputs keep display drafts separate from canonical numeric and HH:mm values.

The tax dialog maps the unlimited checkbox to a null upper bound on submission and restores it when editing an unlimited bracket.

The settings view normalizes SQL numeric values before grouping brackets by year or calculating the next level.


## Payroll holiday settings

Holiday settings use existing payroll holiday endpoints and preserve the stored date format.

## Payroll holiday import

Payroll uses IranHolidaySource for bounded HTTPS requests and server-side validation. Import rechecks the preview fingerprint and inserts missing non-estimated dates transactionally.
The source can fall back to bundled, validated snapshots. Relative import URLs are provided by the settings controller.
The settings view derives same-origin holiday URLs from its settings path when retained Inertia props lack the URLs.
The holiday import updates the nullable occasion column for changed dates in the same transaction, leaving their active state intact.


Holiday preview and import check the occasion column before reading or writing it; settings tolerate older rows.


MonthlyAttendance supplies the same period-filtered roster to the attendance workspace and print preview, using attendance, positive salary workdays and nonzero attendance summaries. Payroll staff authorization protects both. The print view receives names and calendar dates only. The separate new-entry picker excludes roster IDs.

The attendance print component owns A4 sizing, day-row distribution and the separators between employee groups.


## Payslip print layout

PayslipPrintDetails captures available profile, position, organization and period details in the encrypted publication snapshot. The print view reads this snapshot without modifying historical slips.

The logo is stored on the private local disk. The payslip logo endpoint applies the same ownership and payroll-staff checks as the slip.

PayslipPrintData resolves print-only details and payment allocations without changing published amounts. PayrollSettlement calculates reviewable estimates. PayrollPrintController protects staff-only batch printing and encrypted, revision-checked print records.

## Bale notification delivery

The Notifications module observes persisted database notifications and records a durable delivery per notification. The scheduler polls Bale updates for single-use private pairing and dispatches pending deliveries. Bot tokens and chat IDs use encrypted casts. Ambiguous sends remain unconfirmed without automatic resend. Voicemail attachments have separate delivery state and current mailbox authorization.
The protected `bale.settings.*` routes own bot configuration. User pairing and preferences remain in the notification center.


## Telegram delivery

MessengerRouting selects Bale, Telegram, both or Telegram first using durable delivery records. Telegram runs a private CLI MTProto client; the configured proxy is required when present.

## Request-scoped checks

Shared RequestMemo stores read-only results on the current HTTP request. RequestSchema uses it for module readiness checks. CLI and mutating requests resolve checks directly.

Messenger HTTP requests use Windows native CA trust where supported. The Telegram subprocess uses the running PHP installation's CLI executable.

MessengerUserController checks pairing through the existing poller and sends explicit user-requested tests through MessengerConnections.

TelegramProxySecret validates the supported MadelineProto secret formats and produces canonical hex for transport configuration.

The private MTProto worker returns fixed failure categories through TelegramRuntimeFailure; raw exceptions and credentials stay private.

## Telegram bot configuration removal

Telegram bot deletion uses the existing settings permission and a database transaction. The exact current MTProto session is removed under its session lock; stale workers recheck the current bot before using a session. A failed filesystem cleanup is reported.

## Telegram connection diagnostics TG2

The MTProto worker returns a bounded stage and vendor-source reference without exception messages, credentials or local paths. The application validates the reference before displaying it.

## Telegram runtime diagnostics TG3

The CLI worker uses the loaded web php.ini when readable and checks the installed SDK required extensions before Composer autoload. References identify a bounded PHP exception type or SDK source.

## Telegram HTTPS and optional MTProto

TelegramApi routes direct requests to the official HTTPS Bot API and optional proxy requests to the isolated MTProto worker. Transport changes reset the polling cursor and stale poll results cannot overwrite the new cursor. Credentials remain encrypted.

## Telegram token controls

Telegram settings expose only a boolean indicating stored token presence. The existing permission-protected deletion endpoint removes the bot configuration and links, retaining notification history.

## Telegram worker environment

TelegramApi explicitly forwards the process-local PHP scan path to Symfony Process.

## Telegram Windows IPC

Windows MTProto workers inherit process-local SystemRoot and use the parent PHP temporary directory.

## Telegram Windows IPC

TelegramApi supplies SystemRoot and a System32 PATH for the nested MadelineProto proc_open call.

## Telegram proxy and unrouted calls

Telegram dispatch uses the Bot API over direct HTTPS or the isolated MTProto worker. Stored active settings for removed routes return an error until reconfigured.

## Telegram proxy worker diagnostics

The proxy test now distinguishes PHP CLI, ini, execution permission, bootstrap and timeout failures using fixed safe codes. Worker output and credentials are never returned. Focused tests and frontend build passed locally. The actual IIS failure requires server verification.

## Telegram worker failure logging

Failure-only diagnostics record a fixed stage and failure code, process exit code, PHP SAPI and temporary-directory writability. Raw process output, proxy data and credentials are excluded. Repeated identical events are throttled for 60 seconds when cache is available. IIS acceptance remains pending.

## Telegram diagnostic log severity

Failure-only Telegram worker diagnostics use error severity so installations with LOG_LEVEL=error retain them. The existing fixed fields and 60-second deduplication remain in place. No server log configuration is changed.

## Telegram SDK logger initialization

The MTProto worker discards SDK log messages through a callable logger. File logger destinations such as Windows NUL receive a .log suffix and can fail during initialization. A subprocess regression test starts the installed SDK logger without network access. Real proxy acceptance remains pending.

## Telegram pairing normalization

TelegramUpdateNormalizer converts MTProto private messages at the runtime boundary; pairing authorization remains in MessengerConnections.

## Telegram pairing checkpoints

Proxy pairing replays updates from a per-code MTProto checkpoint. Only the matching private command leaves the worker.

## Telegram pairing diagnostics

Pairing diagnostics record counts and a match flag in the separate rotating Telegram pairing log.

## Telegram pairing rejection reasons

Worker rejection counters are validated against a fixed allowlist before logging.

Pairing diagnostics include fixed message shapes and the first and last three characters of up to three code-shaped arguments per poll. Full codes, free text and account identifiers are omitted.

## Telegram private peer decoding

Pairing accepts positive integer user peers decoded by MadelineProto and typed peerUser values. The peer_types diagnostic logs aggregate shape classifications only. Live pairing verification remains pending.

## Scheduler deployment and call notification details

The Scheduler hook wraps the existing release entry and updates only the Windows scheduled task action.

## Callback number for unknown callers

The PBX exports a separate callback_number fact and gates delivery on the server capability. Existing call hashes omit the field when absent.


## Telephony call outcomes and notification numbers — 2027-01-01

The modem CDR records closed-hours routing and destination-answer evidence separately. An answered destination takes precedence over the closed-hours route. Incoming closed-hours calls receive their own result and notification. Display-only Iranian 98 normalization preserves raw caller facts. Telegram receives phone entities for validated standalone phone numbers when previews are enabled. Existing historical records are not reclassified. Upgrade the server before the RC8.11 modem installer. Physical line and messenger-client acceptance remain pending.

## Callback confirmation and notification - 2027-01-01

Unknown-caller callback collection requires a valid eleven-digit local number followed by star. Confirmed entry plays the configured farewell and hangs up; incomplete input is discarded. The modem relays callback DTMF after the greeting, including closed-hours calls. Authorized missed-call notifications include the separately stored callback number. RC8.12 requires the matching server code for notification display. Physical modem and external messenger acceptance remain pending.

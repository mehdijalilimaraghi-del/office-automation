## External department acceptance

Verify that a saved manager remains visible after reopening the unit and that custom fields retain their values when editing.

## Telephony layout acceptance

Verify date filter spacing on narrow and desktop screens in RTL.

## Permission acceptance

Verify role save, reload, and external organization edit with a non-admin account. Contact access additionally depends on the configured phonebook owner.

## Windows server package — 2026-12-14

Current owner priority is the reusable Windows server installer. Next acceptance is a fresh independent Windows/IIS/SQL installation, then approved GitHub Release publishing and real upgrade verification. Do not silently migrate the existing E:\Deploy installation or change HTTPS policy.

## Activation runtime follow-up — 2026-12-14

Release artifact5978a5e is active and migrations/backup/IIS gates passed. Next operational step: rerun the corrected same activation entry to enable bundled curl/gd/intl and recheck readiness, then functional acceptance. No application rebuild or database rollback is needed for this PHP-runtime follow-up.

## Approved publication — 2026-12-14

Owner authorized V5–V9 publication on2026-12-14. Release gates: source review, SQL Server regression, locked clean-worktree production build/audit, fast-forward master, artifact push, exact migration approvals/backup/IIS activation, runtime scheduler/worker checks and human acceptance. No unrelated feature scope is added.

## RC8.9 integrated maintenance — 2026-12-13

RC8.9 follow-up closes the self-contained upgrade maintenance path. Preserve V4 physical acceptance gate: user installs the one stable EXE, confirms ready reception, then tests cold boot without signing into Windows. Other development-version scope and master/server gates are unchanged.

## RC8.8 single installer and startup recovery — 2026-12-13

RC8.8 maintenance is part of closing physical V4 acceptance: deliver one self-contained replacement EXE, install on the modem host, then verify restart without signing in and incoming reception. Do not introduce user-run repair scripts or new package directories. No master/server deployment is implied.

## V8–V9 implementation — 2026-12-13

V6 and V7 are locally implemented/verified and committed. V8 and V9 code/automated gates are implemented; no new development-version feature remains open in the agreed scope. Final release closure is separate: explicit master/deployment approval and actual acceptance after completed local review/commits. The owner-approved vue-tsc3.4.1 security update is applied with npm Audit0. Do not equate implementation-complete with production acceptance. V8/V9 details and constraints:docs/V8_IMPLEMENTATION_20261213.md,docs/V9_IMPLEMENTATION_20261213.md anddocs/V9_OPERATIONS_RUNBOOK.md.

## RC8.6 maintenance cleanup — 2026-12-12

Recovery helper uses official acknowledged maintenance for ready/zero-call state. After request failure, transient busy with zero calls is observed for at most8sec, never used to authorize stop; persistent busy/active calls/new instance refuse. Only acknowledged pause or strict proven clean blocked state permits normal stop. Red/green transition and timeout tests pass; no installer payload change. Actual owner execution pending. See the RC8.6 report.

Owned maintenance cleanup was wrongly reclassified as busy, clearing pause intent and blocking a clean receiver. Preserve ownership until confirmed cleanup; never relax active-call/line/apply guards. Red/green race test and native SIP/simulated-modem runtime pass. Pinned old-runtime recovery requires fresh blocked state, exact owned engine, zero calls and current-engine confirmed pre-answer pause; normal stop only. Actual modem-host installation remains pending. See docs/V4_RC86_MAINTENANCE_RACE_20261212.md.

## RC8.5 stale process identity — 2026-12-12

Follow-up: owner diagnostic proves Connection/sync-state.json contains516 zero bytes; profile and pairing JSON are valid. Targeted pinned Repair-ZeroSyncState restores only sync metadata from a matching applied profile, preserving exact backup/credentials/history and refusing active/racing state. Native recovery tests pass; actual owner recovery pending. Details in docs/V4_RC85_STALE_SESSION_20261212.md.

Owner diagnostic confirms stale engine PID reused by PowerShell, with no PBX engine. Ignore unrelated PID only when no engine exists; preserve strict ownership/active-call guards. Targeted pinned recovery archives stale session only after normal service stop and race checks; no profile/password reset. See docs/V4_RC85_STALE_SESSION_20261212.md for exact test limitations and delivery. Actual modem-host repair/install remains pending.

## Automatic offline telephony — 2026-12-12

V4 maintenance: verify RC8.4 on the modem host with server unavailable during reboot, then server recovery during a call. Preserve automation mode and active-call safety. V5 priorities are unchanged. Evidence: docs/V4_RC84_OFFLINE_AUTOMATION_20261212.md.

## V5 implementation — 2026-12-12

V5 current: commercial/direct-tax/reference implementation and automated security/regression checks are complete locally. Owner approved correction, cancellation and return in V5; these are not deferred to V6. Next gate is owner commercial/printing/real-account acceptance, then separately authorized master/deployment. Preserve V4 RC8.4 reboot acceptance as a separate maintenance check. See docs/V5_IMPLEMENTATION_20261212.md.

## V5 planning history — superseded by implementation above (2026-12-11)

Owner clarification:tax submission must be direct using official organization SDK/docs, not a paid intermediary. Official page23030/source2.0.32 inspected statically; see docs/TAX_DIRECT_INTEGRATION_REVIEW_20261211.md. No tax API call, real invoice or architecture change performed. Earlier provider-document requests below are superseded by this clarification.

V5 proposed sequence:navigation consistency, shared customer/contact records, activities, opportunities, mixed goods/services quotations, orders/invoice drafts, reviewed tax/provider integration, reports. See docs/V5_SCOPE_PROPOSAL_20261211.md; policy and UI agreement precede code.

## Publication handoff — 2026-12-09

Dec9 approved incoming appendices, fax destination extension and unit IMAP/SMTP increment is delivered to server artifact54e72db3. Next acceptance gate:server activation, real mailbox connection and available physical fax testing; no new product scope is added.

## Owner-prioritized increment — 2026-12-09

1. Incoming letter appendices:implemented and tested on development (3bea2e7e).
2. Fax destination with extension:implemented and tested; RC8.3 package prepared (a96043d3), physical acceptance pending.
3. Unit email send/receive and actual server-side deletion:implemented and automated/browser-fixture checked; awaits real account acceptance and approved publication. Calendar/meeting features are outside this scope. Do not select another product version or publish without the owner's instruction. RC8.2 caller-ID follow-up remains active pending current host counters.

## RC8.1 installer module-scope correction — 2026-12-08

Confirmed follow-up:the live service exception is an accepted configured greeting exceeding a hidden30-second playback limit; server/normalizer allow600. RC8.2 aligns initial/closed playback with that bounded contract. See docs/V4_RC82_GREETING_LIMIT_20261208.md for tests, safe failure-loop upgrade and actual acceptance boundary. Server follow-up:production approvals use artifactfea0d6c2, not source master22d89375; corrected helper/test are in tools/Deployment and publication evidence. Fresh evidence confirms RC8.2 and a new WAV access failure:forward-slash stage paths were not remapped from the original profile. Canonical path repair, including already-migrated state, is tested; targeted repair awaits live result. Server approval readback/reader diagnostics are pending; no migration/IIS success is claimed.

Owner RC8 install failed before service registration because PBX commands were only nested imports. Direct consumer dependencies and fresh-runspace/package checks are corrected in RC8.1; see [installer fix evidence](docs/V4_RC81_INSTALLER_FIX_20261208.md). Preserve service private data and original user state; no server or database change is needed for this installer-only fix. Actual modem-host installation/reboot acceptance remains separate.

## V4 active implementation — 2026-12-07

Latest implementation and evidence: [V4 completion checkpoint](docs/V4_COMPLETION_20261207.md). Domestic display, trusted internal names, Core phonebook responsibility/independent contacts, ephemeral presence and internal-only transfer are implemented in source. Pre-login service/installer source and RC8 candidate are implemented;605 SQL Server tests/4371 assertions, TypeScript/Vite and native/isolated lifecycle checks pass. Distinguish code verification from actual pre-login/physical acceptance; see the checkpoint for final package evidence. On2026-12-07 the owner explicitly authorized master/server publication of this verified RC8 increment. External-number forwarding remains excluded. Track publication/activation separately in docs/V4_RC8_PUBLICATION_20261207.md.

## Telephony completion scope clarified — 2026-12-06

Current scope: domestic caller-number display, complete visible app version, controlled internal transfer, responsible phonebook department, contacts without an organization, and reception before Windows sign-in. External-number transfer is explicitly deferred. Boot-time reception requires a Windows service with protected state migration, exclusive receiver ownership, startup retry and installer lifecycle tests. Do not close V4 on the basis of login-only startup or unperformed physical acceptance.

## نیازمندی‌های نسخهٔ بعد تلفن سازمانی — ۲۰۲۶/۱۲/۰۶

این موارد به درخواست مالک محصول برای نسخهٔ بعد ثبت شدند؛ هنوز پیاده‌سازی نشده‌اند و شمارهٔ نسخهٔ بعد تعیین نشده است.

1. نمایش شمارهٔ ایرانی با صفر ابتدایی به‌جای پیش‌شمارهٔ ۹۸: برای نمونه `98XXXXXXXXXX` به شکل `0XXXXXXXXXX` نمایش داده شود. تبدیل فقط برای شمارهٔ معتبر ایران، با پوشش `+98` و `0098`؛ شمارهٔ خام دریافتی و سابقهٔ اصلی حفظ شوند و شمارهٔ خارجی تغییر نکند. نمایش داخلی و سوابق یکسان باشد.
2. نمایش نسخهٔ کامل نصب‌شده در بالای برنامهٔ ویندوز، شامل شمارهٔ اصلاحیه/RC (مانند `4.0.0-rc.7.9`)؛ عنوان ثابت «۴» جای نسخهٔ واقعی را نگیرد. مقدار از اطلاعات همان بستهٔ اجراشده استخراج شود.
3. انتقال تماس برقرارشده از یک داخلی به داخلی دیگر، توسط کاربر داخلی و سازگار با تلفن‌های SIP، همراه با کنترل مقصد مجاز و ثبت نتیجهٔ انتقال در سابقه. فعال‌کردن بی‌قید انتقال سراسری کافی نیست.
4. امکان تعیین مقصد تلفن بیرونی برای زمانی که یک داخلی پاسخ نمی‌دهد، با زمان انتظار قابل تنظیم و رفتار روشن در صورت اشغال/شکست انتقال؛ جلوگیری از حلقهٔ انتقال و رعایت مجوز تماس خروجی. انتقال تماس ورودی بیرونی به شمارهٔ بیرونی به کانال خروجی مستقل یا سرویس انتقال پشتیبانی‌شدهٔ مخابرات نیاز دارد؛ خط فعلی هم‌زمان در اختیار تماس ورودی است.

پیش از شروع این نسخه، نقشهٔ کد و وابستگی‌ها به‌روز شود. پذیرش باید نمایش شماره، ثبت سوابق، انتقال داخلی و شرایط ظرفیت خط را با هم پوشش دهد.

## RC7.3 caller-reception compatibility restored — 2026-12-06

RC7.9 compatibility fix: validate restored RC7.3 incoming initialization with current history delivery; deliver modem package and verify both number display and server call receipt together. Physical acceptance required; do not mark caller identity resolved from synthetic tests.

## Prompt history delivery and unresolved caller identity — 2026-12-06

RC7.8: validate/deliver event-triggered history upload; decoder comparison is complete with no input to either observer. Obtain active VentaFax Caller ID/AON settings before another CID change. Internal live-call transfer is not currently enabled; require controlled targets/ownership/security design before enabling REFER. External-incoming forwarding through another telephone number requires available outbound capacity beyond the occupied single analog line, or supported carrier-side transfer.

## Interrupted-call history and display timezone — 2026-12-05

RC7.7 owner approved server publication: master b6794b6b, artifact 74a287355f522818cf00b3e16132a0d1a8973b83 delivered; server activation remains unverified. Acceptance: update modem client for empty-message import fix, verify all-calls view for no-key/ringing/message abandonment and correct local times. Historical stored timestamps are not rewritten; mailbox tab remains restricted to actual playable messages.

## Data-class caller identity capture — 2026-12-05

V4 RC7.6: deploy Windows client after exact-package validation, then owner verify first-ring caller number, name lookup, IVR/audio and second-call readiness. Server display fix from RC7.5 remains unchanged; do not require server redeploy solely for this client acquisition fix.

## Caller-ID reception investigation — 2026-12-05

V4 caller-ID next evidence: compare data/voice reception using Check-CallerIdReception; desk-phone first-ring CID makes a longer production wait an unsupported remedy. Await physical report before changing acquisition.

## Caller name and number presentation — 2026-12-05

V4 RC7.5 acceptance: verify name plus number in MicroSIP/mobile and history after client/server updates. Separately verify actual modem detection on a known-number call; capture enabled/record-seen/number-detected/wait metadata when absent. Do not mark physical CID resolved from UI-only change.

## Bare-country caller matching and fair history delivery — 2026-12-05

RC7.4 completes bare country-prefix matching and removes history starvation behind a failed voicemail; automated full-suite/exact-package validation passed; owner acceptance and approved server publication remain. Multipart true-string incompatibility is reproduced and fixed with1/0, including fax; verify live retries after update. Correct modem clock skew before directory acceptance. Owner approved server normalizer publication: master ca160cbc, server artifact485f9094fa42db4cfaf4137ff3e2216ff0cb3470 delivered; IIS activation and physical acceptance remain unverified. Preserve original records and current permissions.

## Clock skew and explicit voice-line release — 2026-12-05

RC7.3 line-release correction: finish package validation, deliver modem update and verify actual external caller release using on-hook telemetry. Owner must correct modem clock skew; time/date and applied schedule must be checked before changing business-hours logic. Existing server release and migrations remain unchanged.

## RC7.2 installer failure diagnostics — 2026-12-05

Finish exact-package validation of RC7.2 installer diagnostics and await one real installer run through Install-Telephony-WithReport.cmd. Independent elevated filesystem probe passed; root cause of original access-denied installation remains unverified. Keep original install/rollback/credentials guards and existing server release untouched.

## RC7 update preflight and graceful stop — 2026-12-03

Resolve RC7 engine-running installation block with an explicit graceful-stop helper and accurate preflight feedback, keeping active calls protected. RC7.1 installer message correction does not change call routing or server business logic. Owner reports RC6 server activation success; installed modem upgrade still needs acceptance.

## Program Files installer and approved RC6 publication — 2026-12-03

RC6 server artifact delivered after explicit approval; IIS activation remains owner-side. RC7 supersedes the RC6 per-user executable location: default Program Files, selectable dedicated local folder, existing selected path reused on upgrades, same-account elevation for installation/uninstall. Different upgrade location requires uninstall first; private data remain retained. Do not equate isolated installer tests with a real UAC/reboot acceptance.

## RC6 modem path, display name and standard Windows installation — 2026-12-03

RC6 implements the previously pending Windows installation lifecycle: fixed standard per-user path, Installed Apps/uninstall, replacement upgrade, safe rollback, recognized legacy cleanup and Windows-login startup. Current corrections cover full modem voicemail routing/hardware stop key, CID between-ring wait, received busy cadence and configurable caller-display template. Finish exact-package checks and owner real-line/reboot/uninstall acceptance. New display-template server changes still require explicit approved promotion/deployment; do not treat RC5 approval as blanket future release authority.

## Server activation and Windows installer requirements — 2026-12-02

Next Windows telephony package must complete standard installation lifecycle before handoff: one stable application installation, Windows Programs/Installed Apps entry and uninstall, in-place upgrade of existing RC installation with private settings preserved, and automatic startup. Retain safe update recovery without accumulating user-visible release installations. Server RC5 artifact cf96248c is activated per owner log; physical caller-ID/flow acceptance remains separate.

## Caller identity and call-flow correction — 2026-12-02

V4 correction RC5 covers Caller ID range capability parsing, explicit Iran business timezone and farewell after internal hangup/voicemail recording. Native group/queue/time-window and package checks pass; next is owner physical acceptance. PHP/UI changes require an approved server release; Windows-only CID/farewell fixes require RC5 installation.

## Closed-hours audio status — 2026-12-02

Business-hours UI now distinguishes missing and saved closed-hours audio. Include this frontend correction with the pending validation-message server release.

## Business-hours validation feedback — 2026-12-02

RC4 waiting audio accepted by owner. Current correction is precise business-hours validation feedback; the closed-hours prompt remains required. Server rollout of this message change awaits release authorization.

## Waiting audio level correction — 2026-12-02

V4 remaining acceptance: install Windows RC4 and test the original waiting recording over PSTN. Controlled probe is audible, but original-file acceptance remains open. Preserve intended MicroSIP forwarding. This Windows correction requires no new migration or server promotion.

## Live ringing timeline investigation — 2026-12-02

V4 startup is restored by owner network correction. Active blocker is inaudible analog waiting audio. Early redirect is explained by intentional MicroSIP forwarding=all to1004/delay10 and is not being disabled. Native longer-ring/longer-greeting checks pass. The live timeline was received; await controlled known-level audio-probe acceptance before changing asset processing or codec/gain.

## Device evidence and power-loss recovery — 2026-12-02

Startup cause is confirmed: duplicate configured IPv4. Owner is identifying the conflicting DHCP client and reserving the existing PBX address. Await network correction before restarting the engine and testing real waiting audio; no router settings have been changed by the assistant.

Immediate V4 task: resolve the confirmed LAN-address-selection failure at profile_upgrade using adapter state/SkipAsSource evidence, then restore service safely before another real waiting-audio trial. Zero sync cache was recovered by the owner-run helper with original retained. Missing waiting audio and reported pre-install password changes remain open despite successful local full-path simulations. No additional product scope or publication authorized.

## Partial diagnostic reports — 2026-12-02

Startup diagnosis still awaits the device report. Collector parsing failure is corrected/tested and shared; rerun the same CMD without requiring a working call. Do not infer the contents or origin of the invalid sync file from the parser message alone.

## Installed-profile and restart investigation — 2026-12-02

Active V4 acceptance: diagnose ESL connect timeout after power loss, missing waiting audio after selecting an extension, and reported extension-password changes after installation. Retained-profile startup upgrade is implemented/tested locally; live cause needs the shared read-only device report. Do not publish another installer or claim physical audio fixed from native simulations alone.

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

V4 agreed implementation is ready for release validation and owner acceptance: outbound calls, ring groups/waiting queues, IVR silence/keys and six audio roles, business hours, private voicemail/history, caller identity/Core directory, native fax receive/send and Secretariat workflow. Do not substitute automatic redial for explicit audited retries. Final real-line acceptance must cover inbound/outbound, repeated calls, queue/operator/message paths and multipage fax both directions. Android background/sleep diagnosis remains explicitly deferred. Owner authorized master/server test release on2026-11-30; do not start another roadmap version during this delivery.
## Active V4 completion checkpoint — 2026-11-29

Continue V4 to its full agreed release gate without repeated continuation requests. Native voicemail/local history plus server delivery/directory are implemented with tests. Fax digital engine proof and private Secretariat server inbox are in place; finish Windows received-fax outbox, controlled outgoing fax, authorized Secretariat-to-incoming-letter flow, remaining scenario modes and caller identity. Then run final SQL Server/native/installer/visual checks and produce one reviewable release candidate. No master/server operation before owner approval.

## Private telephony history and approved ownership — 2026-11-29

History/mailbox server authorization and intake are implemented under the approved owner/department-manager/responsible/administrator policy. Next integrate durable Windows call completion capture, independent local mailbox and acknowledged retry upload; then complete configurable scenarios, directory/caller identity and fax send/receive to Secretariat. Full V4 completion and real-device acceptance remain required.

## CI view-assets prerequisite — 2026-11-29

The CI asset prerequisite is corrected as part of the V4 validation gate; all remaining V4 product scope stays unchanged. CI closeout also corrects the bootstrap test fixture across dotenv/process environment precedence; no product/security-policy change.

## V4 resume and explicit IVR silence policy — 2026-11-29

V4 continuation is active again (owner instruction 2026-11-29); Android background-connectivity diagnosis is deferred. IVR no-input repeat/transfer is implemented and automated native routing checks pass. Desktop outbound integration and web per-extension policy now pass automated tests, with real-line owner acceptance pending. Complete remaining call scenarios/voicemail, private history/directory/caller identity and fax send/receive with Secretariat delivery before declaring V4 complete.

## Fax send/receive and Secretariat routing — 2026-11-25

Fax send/receive is an explicit V4 delivery gate. Incoming faxes belong in the configured Secretariat inbox; include outgoing status/retry, configurable fax routing/prompts, private access, offline retention and real-device tests. Detailed requirements are in docs/V4_TELEPHONY_NEXT.md; existing single-line voice calls must not be interrupted.

## V4 call-flow continuation and quota guard — 2026-11-25

Owner expands V4's basic directory beyond extensions to existing Core organizations/contacts, including caller-name lookup; future CRM profiles/customer-linked history remain V8. Continue with outbound calls, then audible transfer and configured failure/voicemail/operator scenarios, message delivery, audio-role settings and caller identity. See docs/V4_TELEPHONY_NEXT.md for sequence, existing dependencies and acceptance; preserve remaining fax/history/queue commitments.

## Explicit local extension add/edit — 2026-11-24

V4 corrective gate: verify explicit local extension add/edit, label persistence, destination updates and private credential viewing on the extracted Windows installer. This remains part of the current incoming-call desktop work and does not change the pending outgoing/history/fax scope.

## Independent desktop and Persian UI correction — 2026-11-24

V4 correction: the Windows desktop is an independently usable telephony application with optional Office Automation integration. Local configuration and explicit configuration-source switching are implemented; a fresh install no longer demands pairing. Deliver/test the replacement standalone installer and retain accepted audio behavior. Remaining V4 scope is still outgoing-call arbitration, web history, fax and physical acceptance; this correction does not close those milestones.

## Integrated Windows telephony desktop — 2026-11-24

V4 incoming reception is accepted for rearming and now has implemented desktop installation, extension/IVR data synchronization and manager device status. Next acceptance gate: install the package on EDARII with the same Windows account, pair against the matching development backend, verify repeated calls plus idle configuration changes without credential loss. Continue the authorized full V4 scope with outgoing-call arbitration, web call history and fax after preserving this accepted incoming path. Do not mark V4 complete or deploy/master-merge before the remaining functionality and acceptance gates pass.

## Reception acceptance and next integration boundary — 2026-11-24

Owner confirms the receiver becomes ready for the next incoming call. This confirms rearming only; do not infer caller-originated hangup or long-run acceptance beyond that statement. The next requested work is unified extension management, call scenarios, initial greeting configuration and connection to Office Automation. Web extension/IVR configuration, ZIP export and automatic Windows runtime synchronization are implemented; integrated physical acceptance is still pending. Preserve the accepted audio path and existing credentials; apply configuration only at a safe idle boundary, with validation and visible application status. Full V4 scope still includes outgoing calls, call history and fax.

## Continuous incoming reception — 2026-11-24

Continuous incoming reception implementation and automated checks are now available. Next physical gate: two consecutive calls without restarting the receiver, including caller-originated hangup and then a new call; verify explicit stop releases the modem. Do not start unattended/autostart operation before real disconnect/long-run acceptance. Full requested V4 scope remains outbound routing, authorized web call history and recording references, fax receiver/inbox, queues and the remaining accepted PBX features. Local numeric receiver reports are not completion of web call history or fax.

## Graphify workflow and V4 continuation — 2026-11-24

Use Graphify for dependency and impact navigation throughout V4 and all subsequent versions; refresh after relevant changes. The owner explicitly requests the full existing V4 scope including outgoing calls, history and fax. The line-echo correction is owner-accepted. Next implement continuous incoming reception with safe stop/rearm, then provider integration/call history and the remaining existing V4 routing/fax gates. Do not call V4 complete or publish from the accepted one-call bridge alone.

## Controlled modem line-echo trial — 2026-11-24

V4 next acceptance: compare the isolated line-echo mode with the current normal bridge on EDARII. Verify delayed headset echo, first syllables, both talk directions, simultaneous speech, greeting/keypad and hangup. Do not promote this mode to default from synthetic success. Always-on/outbound/fax/production trunk work remains outside this one-call trial.

## Preserve and synchronize modem flow control — 2026-11-23

First correct and physically validate the normal G.711 transport's flow-control consistency; no further guessed gain or PCM changes. Same-hardware VentaFax playback is a capability reference, not a mandatory implementation dependency. Do not ask for more Vendor INI/registry collection: current evidence has no runtime serial trace. If greeting remains quiet after the transport correction, isolate documented greeting-transmit state versus full-duplex conversation in a reviewed state-machine design; do not claim that mode difference alone proves the cause.

## Native driver evidence absent; matched recording comparison — 2026-11-23

Owner report matched installed LSI PCI-SV92PP driver 2.2.98.0 (oem11.inf, LSI_PCI_PP, COM3), with no collection errors, but all queried standard VoiceProfile/WaveDriver/voice-command keys are absent. Do not infer intended codec or lack of hardware voice support from absence. Owner copied current VentaFax command.log; it contains application lifecycle/UI events without voice AT commands, not a usable serial protocol trace. Offline matched recording RMS envelopes correlate 0.87025 at tempo 1.0; VentaFax is about 20-21 dB louder across all four matched quarters, suggesting sustained relative attenuation (phone recordings are not calibrated line levels). The shared piper-tts source did not reliably align (r<0.35 even over scale0.5-1.6); do not claim selected-source provenance or a 1.25 sample-rate bug. Original greeting volume remains unresolved; no runtime/audio/driver changes in this step.

## PCM timing failure and native driver evidence — 2026-11-23

Pause physical PCM and gain trials. Owner's latest PCM no-sound is a separate startup timing abort with confirmed restoration, not proof about greeting loudness. Next collect installed driver VoiceProfile, WaveDriver speed/transform and LineSetPlayFormat/StartPlay sequences without opening modem or changing Windows settings. Compare authoritative driver instructions against our serial path before selecting a correction; configuration evidence alone must not be called a captured VentaFax runtime trace. Initial G.711 greeting volume remains open; connected-call quality is owner-good.

## Optional PCM16 modem path for quiet greeting — 2026-11-23

Next acceptance is one real incoming call through Start-ModemBridge-Pcm16.cmd, same greeting, key 2, two-way conversation and extension hangup. Do not repeat volume-128 tests or further config-export rounds: owner confirms no VentaFax volume slider and only greeting is quiet. Compare physical PCM output before choosing a permanent format; regular G.711 stays available. Caller-originated disconnect, persistent operation, outgoing calls and fax remain pending.

## Nonrecording external-playback level diagnostics — 2026-11-23

Next hardware action: launch regular Start-ModemBridge.cmd from the updated shared IVR folder and make one external call with the same greeting; use key 2 and end from the extension. Read numeric levels before selecting the next fix. Do not rerun the rejected NominalVolume launcher or repeatedly boost the file. Permanent calibration awaits measured source/playback versus analog-path evidence; no call recording is needed.

## Rejected nominal transmit-level trial — 2026-11-23

Owner reports the VGT=128 trial made playback worse; do not promote this setting or suggest a higher value without new evidence. Actual report modem-bridge-result-20261123-093202-d5d2b1.json confirms 128 applied and read back, owner cancellation, VGT=0 restored and read back, CleanupConfirmed=true. The live modem is back at its original setting. Use regular Start-ModemBridge.cmd; the nominal-volume launcher remains an explicitly rejected experimental setting for this device. Owner clarified that the audio became quieter, not distorted. External-line low greeting volume remains unresolved; direct SIP 9197 was clear. Next evidence should distinguish RTP-to-modem level, buffering and analog path, without recording conversations or guessing modem gain.

## Controlled modem transmit-volume trial — 2026-11-23

Next physical step: close the old bridge, launch Start-ModemBridge-NominalVolume.cmd from the updated shared IVR folder, call the external line after Ready and compare the same greeting/voice, then hang up from the extension. Inspect automatic report for VGT original/applied/restored and cleanup before considering persistent calibration. Trial 128 is not an accepted permanent fix. Retain the network/mixer/greeting requirements documented below.

## Physical IVR and final setup requirements — 2026-11-23

Final Windows setup must detect host LAN IP/profile and assess SIP reachability beyond local readiness; show actionable Persian diagnostics and offer reviewed, narrowly scoped firewall/network changes rather than disabling security or silently changing Public networks. Preserve account credentials on restart/reconfiguration. Include greeting upload/record/playback, measured level checks and bounded clipping-safe level adjustment; compare direct SIP IVR playback with external-line playback before changing modem gains. Keep local call monitoring separate from media forwarding, preserve Multiplicity/global audio and verify behavior after restart. Comparison completed: direct 9197 is clear while the external line is quiet; controlled modem transmit-level trial is next; caller-side disconnect, persistent operation, outgoing calls and fax remain pending.

## Current V4 acceptance — 2026-11-23

Real incoming call and human two-way speech to 1002 are owner-accepted. Next: owner records or selects a WAV greeting, activates IVR using Enable-ModemIvr.cmd after stopping the lab, then verifies real-line greeting, keys 1/2 and extension-originated release. Recorder and activation helpers are implemented and isolated activation/native call tests passed; microphone capture and real-line IVR are not yet accepted. Caller-originated disconnect, persistent operation, outgoing calls and fax remain pending. The unnamed Windows audio-session mute is an owner-tested workaround, not a diagnosed driver fix.

## Controlled incoming modem bridge — 2026-11-22

V4 next acceptance: owner launches the controlled ModemBridge package on EDARII and verifies a real incoming call reaches an existing extension, two-way human audio and extension-originated line release. Controlled bridge and native simulated integration are implemented. Then validate caller-originated disconnect/latency and design persistent operation; subsequently implement outgoing routing and fax receiver/inbox. Existing internal calls and web extension/IVR management remain available. Do not mark V4 complete or release from a simulated modem test.

## Modem receive framing correction — 2026-11-22

Modem timing diagnosis is resolved for the saved recording: deterministic repeated receive tails, rather than only a startup backlog. The new receiver correction passed canonical mu-law replay of that WAV. Next implement the modem/PBX media bridge and use its physical acceptance to validate the corrected live stream, remote hangup and IVR; fax is not yet implemented. Avoid another standalone duration-only test.

## V4 extension management and IVR — 2026-11-22

V4 completed: owner-accepted LAN calls/audio/hangup; extension user/department management; configurable greeting/key routes/operator-on-timeout; manual package application with preserved passwords; native IVR integration test. Next dependency: new modem timing report must distinguish startup buffering from sustained 10 kHz receive behavior before the modem-to-PBX bridge. Then implement and validate analog incoming/outgoing routing, fax internal destination/inbox, history and remaining V4 acceptance. Finding mod_spandsp.dll in the trusted Windows engine does not prove a working fax receiver. No master/server deployment.

## Native Windows internal-call lab — 2026-11-22

Completed automatic lab IP detection and password-preserving recovery after host address changes. Next acceptance remains owner LAN registration and two-way human audio before modem/provider integration.

V4 internal-call laboratory is implemented and protocol/media tested on native Windows. Next acceptance is two owner LAN SIP clients, ringing/answer/audio/hangup; no repeated installation/version check. Then implement provider integration, user/department extension ownership, call history and modem media timing correction/bridge. Extra extension numbers are configurable at initial lab creation; production scaling, live management and another-PC migration are not yet delivered.

## Installer diagnostics and executable validation — 2026-11-22

Owner installation evidence now confirms the native Windows FreeSWITCH 1.11.4 core is present and service stopped. MSI requested a reboot (3010); the owner has subsequently confirmed reboot and successful version display. Do not rerun MSI. Next: isolated lab configuration and internal extension testing, then modem integration/timing validation and real call acceptance. Explorer instability must not be dismissed as a PBX install failure or assigned an unproven cause.

## Installer path binding correction — 2026-11-22

Resolve the pre-install path-binding blocker with the small installer patch, then obtain the owner installation report before activation/configuration. Keep the verified FreeSWITCH MSI unchanged. Extra extensions, portability, timing validation and modem bridge remain pending as previously scoped.

## Windows PBX engine preparation — 2026-11-21

Next V4 gate: install verified FreeSWITCH 1.11.4 native Windows core on the owner modem PC, then prepare isolated lab configuration, test internal calls and implement modem audio integration. Initial two extensions are a test scenario, not a product limit. Add/manage extensions for people and units; benchmark simultaneous-call capacity. Installation must support another compatible Windows PC without EDARII/IP/hardware hardcoding. Define export/restore/re-enrollment and secret rekeying before claiming migration support. One analog modem line remains one external call channel.

## Native Windows PBX requirement — 2026-11-21

Owner decision: implement the next V4 slice natively on the modem Windows PC without Linux or a virtual machine. First obtain telephony-host-report.json and verify a maintained native Windows PBX build (FreeSWITCH candidate). Then implement the provider driver, audio bridge and extension routing, followed by real call/quality/hangup acceptance. The earlier mandatory Asterisk driver assumption is superseded for this deployment; V4 acceptance outcomes remain unchanged.

## Voice-mode inbound ring — 2026-11-21

The controlled local incoming-call hardware gate is now passed by the owner v4 report: DLE-R, simultaneous audio start, both hearing confirmations and acknowledged cleanup. Next: establish the test PBX environment and implement/test its audio bridge and extension routing. Before live use validate stream timing (reported RX count differs from 8 kHz wall-clock expectation), network quality/echo, remote hangup, outgoing calls, retries and coexistence with fax operation. Do not activate a production trunk from this short local test alone.

## Descriptive modem format correction — 2026-11-21

V4 next gate: run helper v3 on the modem PC after closing VentaFax. Descriptive current-format preparation now passes with the exact owner reply in software tests. Validate the remaining flow-control/duplex commands and actual audio before PBX integration; do not treat the parser fix as hardware acceptance.

## Modem preflight diagnostics — 2026-11-21

V4 hardware evaluation remains open. Run diagnostic helper v2 on the modem PC with VentaFax fully closed, review the raw current-format response if preflight stops, then validate simultaneous audio before implementing the PBX bridge. Owner-observed VentaFax greeting playback is useful playback evidence, not a duplex acceptance result. Do not recommend new hardware solely from the old parser failure.

## Controlled modem audio test — 2026-11-21

V4 equipment evaluation now includes a practical incoming-call wizard. Next acceptance: owner runs it on the LSI/Gnet computer and verifies mobile beeps, recorded challenge speech and line release. Investigate unsupported driver/AT paths from the result before choosing another adapter or equipment. Then establish a test PBX and implement/test the audio bridge and extension routing; no production trunk activation is implied.

## Equipment compatibility policy

Compatibility must be assessed automatically by the selected equipment adapter, with a human-readable result and reason. Windows modem, FXO gateway and SIP-trunk paths must remain distinct; only the modem discovery adapter is currently implemented. Initial modem queries now run on selection. A positive voice advertisement remains a candidate until an explicit, controlled two-way call test passes; uncertain results must not be presented as proven compatibility or universal incompatibility.

## LSI modem capability report

The first physical modem capability report is available and advertises voice mode. Normalize prefixed and bare class responses before selecting candidates. The next hardware gate is controlled two-way audio validation; discovery evidence does not close V4.

## V4 modem discovery — 2026-11-21

V4 stage 1: discover Windows modems, report declared voice capabilities and select a test candidate. Subsequent work remains: validate real full-duplex audio, bridge to a supported PBX, extensions/internal calling, then external routing, history/recordings, IVR and queues. Do not mark V4 complete from discovery tests.

## V4 discovery and release closeout — 2026-11-21

Proceed to the existing V4 Organizational Telephony scope. Create the code map before implementation. Determine supported PBX product/version and integration environment before agreeing the initial delivery slice. Keep remaining central physical-transfer and earlier manual hardware acceptance items visible rather than claiming them complete.

## Approved release preparation

Owner verified notification audio and authorized promotion to master and server deployment. Temporary sound-test controls removed; automatic native audio and conditional browser sound activation remain. Verify release identity, additive migrations, backup and rollback before activation.

## Notification audio playback diagnostics

Notification sound now includes a direct playback test and visible failure diagnostics. Physical audio output remains an acceptance check.

## Reminder sound and follow-up navigation

Reminder presentation now includes top-of-page alerts and audio; local follow-up navigation supports host/port differences. Live server activation remains pending.

## Scheduled task and archive reminders

V1 timed reminder delivery and V3 physical-return follow-up are implemented together. Server activation/acceptance remains pending. SMS integration is a future adapter; no SMS provider is connected.

## Hierarchical archive locations

Hierarchical archive location management is implemented without a schema migration. Central physical transfer remains separate open work.

## Incoming-letter archive registration

Incoming correspondence now enters the archive registration workflow without repeat upload. Its default archive category is configured under correspondence settings. Central physical transfer remains separate open work.

## Central archive and document audiences

Central archive has a distinct entry and registration route. Organizational and selected-unit/role viewing are implemented. The physical central-transfer receipt workflow remains open.

## Department archive workflow

Department archive UI and member filing are implemented. Remaining work includes the agreed central receipt/transfer workflow and browser acceptance. Do not close V3 while these are pending.

## V3 — Central and departmental archives

The approved V3 revision introduces central and unit archives, unit-owned categories and locations, department-scoped access, and transfer without creating a new document. The central unit selector is the first slice.

## V3 — Archive access

V3 acceptance includes role-based archive entry and upload plus per-document viewing, editing and revocation.

## V3 — Locations and business references

Implemented V3 location catalogs and business-record references. Manual acceptance covers real NAPS2 scanning, owner and viewer permissions, custody, and linked records.

## V3 — Category-based checkout approval

Category-based physical checkout approval is implemented. Structured physical locations and links to business records are the remaining archive implementation work.

## V3 — Scan, versions and custody

Archive now supports direct NAPS2 scan, version history, and a custody workflow with approval in Cartable. The current custody policy requires approval for every physical checkout. Remaining scope includes category-based policy, a structured location catalog and archive links to business records.

## V3 — Archive registration

Archive registration, file upload and scoped search are implemented. Continue with direct NAPS2 scan, structured locations, custody and approvals, document version UI and linking to business records.

## 2026-11-17 — Save feedback and local text sample migration

- Verify that successful saves visibly confirm completion, and that failed validation does not show a success message.

## V1 and V2 acceptance fixes

- Owner acceptance covers all four V1/V2 changes before approval for master and deployment.

## 2026-11-16 — Draft preview and scrollable correspondence text

- For acceptance, review a long draft and appendix, open preview before registration, and return to the letter for the existing approval or correction action.

## 2026-11-16 — Editable appendix labels

- During PDF acceptance, include a custom appendix title and a number-only appendix counter.

## 2026-11-15 — Independent appendix numbering and designer preview switch

- Independent appendix page-number formatting and Letter/Appendix designer preview switching are implemented and automatically validated. Owner acceptance: choose each counter, set different positions/formats, switch previews, save/reopen, and compare a multi-page letter plus appendix in A4/A5 PDF or physical print. Existing Word-image acceptance remains open; do not interpret browser print-media tests as physical printer acceptance.

## 2026-11-15 — Reliable preview transport and external-unit manager notice

- Preview follow-up and missing external-unit manager notices are implemented and automatically validated. Owner acceptance: open outgoing preview twice from the current form, verify unsaved content and retry behavior; select a unit without a manager and one with an active manager, checking the notice and default recipient. Keep Word image and A4/A5 print acceptance open. This supersedes the earlier page-prop-only token correction.

## 2026-11-15 — Automatic editor image preparation and clipboard import

- Editor image-size rejection replaced by automatic preparation; clipboard image support and save/reopen regression coverage implemented. Keep manual acceptance open for actual Word documents: mixed text/multiple images, large photos, transparent logos, body/appendix persistence and A4/A5 print quality. Local-file/CORS-inaccessible and unsupported vector-only clipboard images cannot be reconstructed without actual bitmap data; these now show explicit markers instead of disappearing silently.

## 2026-11-15 — Outgoing preview session-token correction

- Outgoing preview CSRF correction is implemented and automated validation passes. Owner acceptance: log in, navigate to create outgoing correspondence without a hard reload, enter unsaved text and open preview; verify no 419 and no saved correspondence. Existing editor and A4/A5 visual acceptance remain open.

## 2026-11-15 — Correspondence automated acceptance checkpoint

- The pending local backend/build gate now passes; see CURRENT_STATUS.md for exact results and environment limitations. Two stale HTTP regression expectations were corrected without changing runtime behavior.
- Keep correspondence editor and A4/A5 print acceptance open until the owner verifies browser interactions, long text/tables/images, independent appendix numbering and preview/PDF parity. Do not advance to unrelated product scope on the strength of the build alone.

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

## 2026-11-09 — Full-page print coordinate alignment

- Restored physical A4 dimensions for the absolute template coordinate plane in print mode. The plane now spans 210 × 297 mm and is aligned to the physical page origin using the configured top/right margin offsets, while the flowing letter body remains within the `@page` content area.
- This addresses horizontal percentage scaling and repeat/header/footer positions being calculated against the reduced printable width. Browser margin-dialog interaction and end-to-end PDF acceptance remain pending. Development only; master/release/server unchanged.

## 2026-11-09 — Print coordinate-origin mismatch correction

- Corrected the first-page coordinate origin in print mode: the absolute meta/heading plane is shifted from the `@page` content origin back to the physical A4 top edge. The flowing body remains in the printable content area, preserving the measured spacing relationship used by the screen preview.
- Pending local build, focused PHP tests and Chromium print/PDF comparison before marking print parity complete. Development only; master, release and server unchanged.

## 2026-11-09 — Page-number coordinate reconciliation and organization postal code

- Root cause confirmed in the current print implementation: the designer and screen print preview positioned the page-number element at its raw A4 percentage Y coordinate, while Chromium print output maps that element into a page-margin box. When the configured Y coordinate fell inside the body area, the actual printed counter snapped to the nearest reserved top/bottom margin but the screen previews did not, creating a visible position mismatch. Horizontal margin-box selection also used only the element's starting X coordinate, ignoring text alignment and width.
- The designer and print preview now map the screen page-number sample to the same nearest printable margin boundary and left/center/right margin-box segment used by the print renderer. Horizontal placement derives from the actual text anchor (alignment plus element width), with matching per-segment padding/offsets in both screen previews and the printed margin box. The printed counter also now honors the element's configured font family, size, weight, alignment and format-specific bidi direction rather than hard-coding 9pt Tahoma/LTR preview behavior. Page counters are browser margin-box content and therefore remain constrained to the reserved top/bottom print margins; placing the element in the body area snaps it to the nearest margin boundary, now consistently shown in both previews.
- Added optional organization postal-code setting end-to-end: organization settings form, request validation, settings controller read/write, template editor sample values and token list, repeatable header/footer/legacy-repeat token availability, and print template resolution. Token: `{{postal_code}}`. Print output falls back to the current organization postal code for older identity snapshots that predate this field.
- Added regression assertions for saving organization postal code and passing it to correspondence print props. PHP tests, frontend production build, and Chromium print comparison are still pending owner execution.
- Development branch only; master, release branch, and server remain unchanged.

## 2026-11-09 — Print preview TypeScript ref typing fix

- Replaced element-ref object bindings in the correspondence print preview with typed-safe callback ref setters. This resolves vue-tsc errors where nullable HTMLElement refs were not assignable to Vue's VNodeRef type.
- No runtime layout behavior was intentionally changed. Frontend build remains pending owner verification.
- Development only; master, release and server remain unchanged.

## 2026-11-09 — Correct body flow, template-controlled print assets and RTL page counter

- The printable letter body now measures the rendered bottom edge of first-page metadata/heading elements and adds the body element's configured spacing after that edge. The same measured offset is applied in the template designer preview and print preview; the A4 safe-area boundary remains a minimum start boundary, not a substitute for spacing from the preceding element.
- Stamp and department-signature data URIs are now passed to the print page only when a corresponding visible stamp/signature element exists in the saved template. The print page no longer automatically appends stamp/signature images merely because legacy organization print flags are enabled. Explicit template elements remain supported.
- CSS page-margin counters now use an RTL base direction for Persian «N از M» formats and LTR only for the slash format. This targets the real browser print margin box, not just the screen sample.
- Added regression coverage that removes stamp/signature elements from the saved template and asserts the print props no longer include either image. Existing coverage still verifies configured assets and the persisted body spacing value.
- Local PHPUnit, frontend production build, and Chromium one-/multi-page print acceptance are pending owner execution. Development only; master, release and server remain unchanged.

## 2026-11-09 — Explicit header/footer zones and protected letter text area

- The correspondence template designer now distinguishes repeating header elements and repeating footer elements as separate roles. Legacy `repeat` elements remain supported for saved templates.
- Print layout settings now include four letter-text edge distances (top/right/bottom/left) plus independently reserved header and footer heights. Effective content boundaries are the greater of the text edge distance and the corresponding reserved zone, so flowing body text cannot enter the header/footer regions.
- Defaults for reserved zones are 70 mm from the top edge and 25 mm from the bottom edge. The existing physical text margins remain 14/18/22/18 mm by default; effective text boundaries therefore respect the reserved regions.
- The body starts at the configured safe-area boundary rather than adding the old 42 mm body offset a second time. Both the designer preview and print renderer use the same effective content area.
- Page counter margin-box positioning and page-count calculations now use the effective reserved boundaries. Feature tests cover saving custom reserved zones, default values and passing the settings into print.
- This is a layout implementation awaiting local PHPUnit, frontend build and browser-print acceptance. Development branch only; master, release and server remain unchanged.

## 2026-11-09 — Multi-page A4 preview and page-counter placement

- This entry supersedes the earlier same-day note below that described the preview as a continuous canvas. The on-screen print preview now renders separate A4 page cards. Each card clips the same measured flowing letter content at the configured printable-area height; first-page metadata/heading remain on page one, while configured repeating header/footer items and the page-number sample appear on every preview card.
- A ResizeObserver recalculates the preview page count when the letter body, issuer elements, images or available dimensions change. This is a layout-based preview estimate; exact browser pagination can still differ at widow/orphan handling, unbreakable tables/images, and other fragmentation decisions.
- Print output remains a single natural-flow document in the print media tree (only the first screen card is used for printing), so Chromium's paged-media engine controls real page breaks and the actual page/pages counters.
- The page counter now uses the selected template format, x/y region and alignment, with explicit LTR bidi isolation. A4 margins are configurable in the designer and persisted independently (defaults 14/18/22/18 mm).
- Regression coverage checks margin persistence, defaults and transfer to the protected print page. Browser-specific multi-page print comparison and physical print acceptance remain mandatory before calling pagination fully verified.
- Development branch only; master, release branch and server remain unchanged.

## 2026-11-09 — Configurable print margins and template-positioned page counters

- Added editable A4 print margins (top/right/bottom/left) to the correspondence template designer, persisted separately from the template element array for backward compatibility. Defaults remain 14/18/22/18 mm; server validation prevents invalid or excessively narrow printable areas.
- The print controller passes the saved margin configuration to the print page. Screen preview uses the same margins; print output converts them into the actual `@page` content area.
- Replaced the hard-coded bottom-center page number with a CSS paged-media margin-box counter selected from the page-number element's configured x/y region and alignment. The counter format is generated from the selected template format and uses LTR bidi isolation so «1 از 1» retains its intended order instead of rendering as «از 1 1». The screen sample displays Persian digits and an estimated total.
- Added a ResizeObserver-based screen estimate of page count from rendered content height. This is explicitly an estimate, not a true page-fragmentation renderer: the screen letter remains a continuous canvas and does not yet show separate A4 page cards. Actual print counters use the browser's page/pages counters.
- Added feature assertions for saving custom margins, default margin values, and passing saved margins into the print page. Browser print compatibility, exact pagination and physical print acceptance still require owner verification.
- Development branch only. No changes to master, release branch or server.

## 2026-11-09 — Outgoing correction lifecycle and printable-area pagination

### Outgoing correspondence workflow
- Added `manager_return_for_correction`: the assigned origin-department manager can return an outgoing draft in `awaiting_manager_approval` to its creator, with a mandatory correction note. The creator can reopen the returned draft for editing.
- After the creator saves a returned outgoing draft, the controller reassigns it to the active manager of its originating department and restores `awaiting_manager_approval`; it is not sent directly to Secretariat.
- Secretariat correction is now permitted only while the outgoing draft is still `draft / approved_for_registration`, before final registration. `SECRETARIAT_RETURN` is rejected once the letter is registered. The previous post-registration correction behavior is intentionally removed for new workflow actions.
- The action controller now redirects an actor to the correspondence index when a successful action transfers a private draft out of that actor's visibility. This addresses the observed false 403 after the manager approval transaction had already moved the draft to Secretariat.
- Feature coverage added/updated for manager correction return, Secretariat pre-registration return, rejection of Secretariat return after registration, and the manager-approval redirect. Legacy registered correction records remain readable through the compatibility path.

### Print pagination and template layout
- Print output now uses an A4 printable area with 14mm top, 18mm side and 22mm bottom page margins. The body begins after the configured first-page spacing (the existing body element's spacing, default 42mm); CSS fragmentation applies that initial offset only at the start of the flowing body, while later page fragments start at the page's printable top margin.
- Existing repeat elements are explicitly described in the template editor as repeatable header/footer items and remain positioned per page in print. The page number is rendered through CSS page-margin counters, not fixed-position content.
- Important remaining limitation: the app's on-screen letter preview is still a continuous scrollable canvas and does not yet render dynamically segmented page cards or a reliable live total-page count. The actual browser print pagination, header/footer clearance, and page counters still require verification in the user's Chromium/browser version and printer settings. Do not mark the full preview-pagination requirement complete until this is verified and the screen preview is implemented or explicitly accepted.
- Changes are committed on `development` only. Tests/build and physical print acceptance are pending user execution. No changes to `master`, release branch, or server.

## 2026-11-09 — Outgoing approval UI, rich-text alignment and print pagination follow-up

- Outgoing drafts awaiting department-manager approval now default the manager action selector to the existing `manager_approve` operation and expose an explicit «تأیید نامه و ارسال به دبیرخانه» option. The backend approval operation remains authoritative: it verifies the assigned department manager and approval policy, then hands the draft to the configured Secretariat manager for final registration.
- The outgoing approval regression now checks the manager's actionable queue, manager visibility of eligible department employees, successful approval/handoff, and the Secretariat manager's subsequent `needs_action` queue.
- Correspondence HTML sanitization now retains only a safe `text-align` value (left/right/center/justify) on allowed content tags, while continuing to strip unrelated style attributes. The direct-registration feature test asserts that justified paragraph alignment survives persistence.
- Print pagination no longer relies on `counter(page)` inside a fixed page-content element, which Chromium rendered as 0/0. It now uses CSS page-margin counters with named page formats for number-of, slash, short and «صفحه» styles. The print content area reserves a 12mm bottom page margin; the page number is currently rendered at bottom-center rather than the designer's arbitrary x/y coordinate. Browser-version compatibility and physical print layout still require owner acceptance.
- Changes are committed on `development` only. PHP tests, frontend type-check/build and browser print acceptance are pending owner execution. No changes to `master`, release branch, or server.

## 2026-11-07 — Fix Vue template preview build syntax

- Fixed the missing closing quote in the preview-mode grid class binding in Correspondence/Template.vue. The malformed attribute caused Vue's template compiler to report an unterminated JavaScript expression at line 93.
- No runtime behavior or data contract changed; this is a template syntax correction. Owner-run production build is pending.

## 2026-11-07 — Organization-backed template designer preview

- Corrected the designer's preview mode so the A4 page expands to a single-column layout rather than leaving the editor's sidebar column reserved.
- Preview resolves organization identity/contact tokens from saved Organization Settings, displays the active organization stamp when available, and uses clearly recognizable sample correspondence values/body text for fields that require a concrete letter (recipient, subject, numbering, creator and body).
- Sample preview content is presentation-only and is not written into the saved template. Missing organization settings use readable sample fallbacks. Letterhead remains sourced from the saved organization letterhead.
- Added feature coverage for the preview props and their organization-settings/sample-data sources. Owner-run PHP test and frontend build are pending; development only, master/server unchanged.

## 2026-11-07 — Template controller parse-error fix

- The first focused owner-run test exposed a PHP ParseError in `CorrespondenceTemplateController::edit` caused by an unbalanced closing parenthesis in the nested saved-template normalization expression introduced with the designer updates.
- Replaced the nested expression with explicit backward-compatible steps: initialize defaults, filter the legacy letterhead entry, normalize saved elements, and then append the body element when missing.
- This was a syntax-level root cause; both the authorized and unauthorized route tests were blocked before controller authorization/render logic could execute. Re-run `OrganizationSettingsTest` to validate both paths.
- No schema, migration, master branch or server changes.

## 2026-11-07 — Letter template designer usability and output corrections

- Fixed horizontal drag direction in the RTL A4 canvas: pointer movement now updates the right-offset coordinate in the opposite numeric direction, matching the visual movement.
- The coordinate plane now spans the full A4 page in both editor and print output. Print uses a zero-margin A4 page box and keeps the document body inset separately; top coordinate 0 is the actual physical page top. Dashed safe-area guides are visual only.
- Clarified positioning semantics: metadata, heading, repeating text and page number use absolute page coordinates; the body and issuer/signature use document flow and their own spacing-before setting. Irrelevant spacing/top controls are hidden for roles where they do not apply.
- Added a configurable automatic body element with spacing-before, width, alignment, size, weight and font selection. The letter's actual rich-text body remains sourced from the correspondence record and continues across pages.
- Added four page-number formats: «1 از 5»، «1/5»، «ص1 از 5» and «صفحه 1 از 5» using print page counters.
- Added per-element font selection, including «فونت پیش‌فرض تنظیمات» which resolves to the organization correspondence font. Existing saved templates are normalized with backward-compatible defaults and receive a body configuration when absent.
- Expanded settings feature coverage for body/font/page-number template persistence and restricted the template to one body element. No migration, new dependency, architecture change, master update or deployment.
- Local PHP test, TypeScript, production build and Chromium multi-page print acceptance are pending owner execution.

## 2026-11-04 — Template preview uses semantic document flow

- The visual designer now previews metadata, addressee/subject, automatic body placeholder, issuer/signature and page-number indicator as a vertical document-flow sequence rather than fixed Y positions.
- Repeating elements remain independently positioned. Preview indicates the content sequence and approximate occupied space; exact pagination and the issuer's final page depend on actual letter content.
- The latest `development` test fixture excludes obsolete `height` fields. The owner's reported failure still expects them, indicating a stale local test revision; pull before rerunning.
- Local validation and physical print acceptance remain pending. Development only; master/server untouched.

## 2026-11-04 — Role-based Persian letter template and automatic body flow

- Reworked the A4 template editor around semantic roles: letter number/date, addressee/subject, page number, issuer/signature, and repeating text. Variable choices are filtered by the selected role.
- The organization letterhead is no longer a configurable element; it is loaded automatically as a page background in the editor and print preview.
- The letter body remains automatic, is not a template element, and is rendered from the stored HTML in normal multi-page document flow. RTL direction/alignment and whitespace/rich HTML formatting are preserved in the print body.
- Metadata and addressee/subject render once before the body; issuer/signature elements follow the body; repeating elements use fixed page coordinates; page numbering is controlled by the page-number role. Flow elements expose width and spacing, not arbitrary page Y coordinates.
- Existing stored template elements are normalized for compatibility; legacy letterhead image elements are removed from the element list because the image is now automatic. No migration or PDF dependency was added.
- Validation and physical multi-page print acceptance remain pending owner execution. Development only; master/server unchanged.

# Office Automation Roadmap

## Product Direction

Office Automation is a Persian, RTL, modular enterprise office-automation platform for a single internal company.

The long-term product goal is to automate operational processes through independent business modules that share a stable backbone:

**Identity & Organization → Cartable → Workflow → Work Items → Documents → Notifications/Audit**

Projects and Tasks are the first business capabilities, not the architectural center of every future module.

---

# Versioning Strategy

The roadmap is now version-oriented.

Each major version must have:

1. A clear product goal.
2. A defined feature boundary.
3. Explicit dependencies on previous versions.
4. Backend authorization and feature tests.
5. Frontend build validation.
6. Manual visual/functional acceptance.
7. Documentation/status reconciliation before the next version starts.

A later version must not silently expand the scope of an earlier version.

Shared capabilities should be strengthened in the version where they are required, but their ownership must remain in Core/shared operational infrastructure rather than being duplicated inside business modules.

---

# V1 — Foundation & Work Management

## Goal

Deliver a usable internal company platform with a stable Core, organizational structure, projects, tasks, and the operational backbone required by those features.

## Scope

### Core / Identity
- Authentication
- Username-based login
- User profiles and contact information
- Invitation-based onboarding
- User lifecycle and activation
- Roles
- Permissions
- Authorization and scopes
- Custom Fields foundation
- System bootstrap administrator
- System administrator outside organizational membership
- Organization settings
- Configurable system-level settings foundation

### Internal Organization
- Departments
- Unlimited department hierarchy
- Department memberships
- Department managers
- Organizational positions
- Position assignments
- Primary position
- Department membership prerequisite for position assignment
- User ↔ department management

### Projects
- Project CRUD
- Project lifecycle
- Project manager
- Project members
- Project roles
- Optional department association
- One shared organizational default project (not one project per department)
- Project sections associated with responsible departments
- Section-specific documents and manager-controlled task creation
- Task creation from a section with manager-first assignment and optional employee referral/history
- Project access and authorization
- Pagination
- Project/task lifecycle boundaries

### Tasks / Work Items
- CRUD
- Assignment
- Referral/history
- Status and priority
- Due dates
- Project/department context
- External follow-up context
- Comments
- Work logs and planned/completed activity records share one `task_activities` table, distinguished by activity type and status
- Reminders
- Activity/timeline
- Filtering/search
- Pagination
- Access scopes
- Task lifecycle rules
- Submit / review / approve / return / resubmit
- Task dependencies

### Operational Backbone
- Controlled documents and task attachments
- Document versions/links/access foundation
- Workflow V1
- Unified Cartable V1
- In-app notifications
- Audit V1 core
- Persian RTL/Jalali presentation foundations

## Explicitly excluded from V1
- Correspondence
- Digital Archive as a full archive product
- Forms & Requests engine
- Meetings & Calendar
- Gantt
- Subtasks
- Recurring tasks
- Visual workflow designer
- Internal Chat
- CRM
- Procurement
- Inventory
- HR
- PBX
- Production deployment/hardening

## V1 Status

**Implementation status: complete.**

**Project-owner status: V1 is closed.** Future corrections may be made when needed, without reopening the version scope; regression coverage should be preserved.

**V2 is authorized and has started.** Remaining V1 validation notes are historical unless a future defect is found. Preserve V1 regression coverage while implementing V2.

---

# V2 — Office Automation

## Goal

Deliver the core administrative correspondence and reusable request processes on top of the V1 Workflow, Cartable, Documents, Notifications and Audit backbone.

## Scope

### Correspondence
- Incoming, outgoing and internal letters
- Registration and numbering
- Draft / registered lifecycle
- Referrals and instructions
- Replies
- Attachments
- Correspondence ↔ Task
- Correspondence ↔ Workflow
- Approval/signature flow
- Correspondence actions in Cartable
- Correspondence notifications and audit

### Forms & Requests
Generic request engine built on Workflow + Cartable + Documents:
- Administrative requests
- Purchase requests
- Equipment requests
- Approval requests
- Request lifecycle/history
- Request attachments
- Reusable approval routing
- Notifications
- Leave requests are included only as a generic request type in V2; HR-specific leave balances and policies belong to the HR version.

### Backbone hardening for V2
- More complete document handoff
- Better workflow actor resolution
- Correspondence/document/task integration contracts
- Expanded audit coverage
- Queue-backed notification delivery where justified

## Explicitly deferred from V2
- Full Digital Archive product and advanced archive search
- Meetings & Calendar and advanced task planning
- PBX / organizational telephony
- CRM and customer-specific call history
- PBX ↔ CRM integration
- Internal Chat
- HR-specific workflows and records

## V2 Acceptance Gate
- Incoming, outgoing and internal correspondence journeys work end to end.
- Correspondence can be referred, instructed, replied to, attached to tasks and routed through Workflow.
- Forms use reusable workflow definitions and appear as actionable items in Cartable.
- Authorization, notifications and audit are enforced for correspondence and requests.
- Existing V1 features remain regression-safe.
- Documentation and manual UI/functional acceptance are complete.

---

# V3 — Digital Archive

## Goal

Deliver a first-class, searchable, access-controlled digital archive that builds on the shared Documents foundation and links to business records.

## Scope
- Central document archive
- Document categories
- Metadata
- Version management
- Searchable archive references
- Retention metadata
- Access control
- Scan/upload integration using the existing NAPS2 Windows helper and shared PDF staging
- Physical originals linked to the same archive record as their digital copy, with structured storage locations
- Custody history for intake, moves, handover and return, including current custodian and due date
- Category-based approval for removal, using existing Workflow and Cartable, with approval and physical handover recorded independently
- Archive links to correspondence, tasks, workflows and other business records
- Reuse existing document/version references instead of duplicating files

## V3 Acceptance Gate
- Archive records are searchable and access-controlled.
- Metadata and version history are preserved.
- Archive documents can be linked to business records without duplicate file storage.
- Correspondence and V1 workflows remain regression-safe.

---

# V4 — Organizational Telephony (PBX)

## Goal

Deliver a usable standalone organizational telephone system before CRM, without making PBX depend on customer records.

## Scope
- PBX driver interface and a verified native Windows provider (owner requirement: no Linux/VM; Asterisk deployment deferred)
- Extension management and registration status
- Trunks and gateways
- IVR
- Queues
- Call routing and call state handling
- Call logs and history
- Recording management and access control
- Conference and voicemail where supported by the selected native Windows PBX integration
- Phone book for internal extensions
- Click-to-call where supported
- PBX dashboard and operational reports
- Events/contracts for incoming, outgoing, answered and ended calls, plus recording and extension status events

## Architectural Boundary
- PBX owns telephony configuration, call state, call logs and recording references.
- PBX must work without CRM being installed or enabled.
- CRM lookups, customer profile opening, customer-linked call history and call-to-customer links are deferred to the explicit integration version.
- Cross-module communication must use stable contracts/events; PBX must not directly query CRM tables.

## V4 Acceptance Gate
- Core inbound/outbound call flows work against the supported native Windows PBX environment.
- Extension, trunk, queue and IVR behavior is covered by integration tests where practical.
- Call logs and recordings respect backend authorization.
- PBX can be disabled without loading its routes, jobs, events or UI.
- PBX functions without CRM.

---

# V5 — CRM & Commercial Operations

## Goal

Add customer-facing operations while keeping external customers and contacts separate from internal users and departments.

## Scope

### CRM
- Customers and customer organizations
- Contacts
- Leads
- Activities and follow-ups
- Customer documents
- Customer tasks
- Communication history
- CRM ↔ Task/Workflow integration

### Sales
- Opportunities
- Sales pipeline
- Quotations
- Orders
- Sales tasks
- Customer approvals
- Sales documents

## Architectural Rule
External organizations and external contacts remain separate from authenticated internal Users and internal Departments. CRM must consume shared Workflow, Documents, Cartable, Notifications and Audit capabilities rather than duplicating them.

## V5 Acceptance Gate
- Customer, contact and activity records enforce scoped authorization.
- Customer tasks and approvals use shared Tasks/Workflow capabilities.
- CRM remains usable when PBX is disabled.
- Existing V1–V4 behavior remains regression-safe.

---

# V6 — Collaboration & Planning

## Goal

Provide a complete daily workspace for planning, scheduling and collaboration around work.

## Scope

### Meetings & Calendar
- Meetings
- Invitations
- Participants
- Agenda
- Minutes
- Follow-up tasks
- Calendar views
- Reminders
- Calendar integration contracts

### My Work / Personal Workspace
- My work
- My tasks
- My approvals
- My referrals
- My documents
- Recent activity
- Calendar summary
- Personal operational dashboard

### Advanced Task Planning
- Board view
- Calendar task view
- Gantt view
- Subtasks
- Recurring tasks
- Better dependency visualization

### Search
- Unified search foundation across tasks, projects, documents, correspondence, requests and employees

---

# V7 — Internal Collaboration, HR, Procurement & Resources

## Goal

Expand employee-oriented workflows and internal collaboration, then automate procurement and resource ownership using the shared platform backbone.

## Scope

### HR
- Employee records
- Employment information
- Organizational positions integration
- Employment documents
- Leave balances and policies
- Attendance
- Personnel requests
- HR workflows
- Employee history

### Internal Chat
- Private chat
- Group chat
- Department channels
- File sharing
- Task/document references
- Realtime messaging
- Notifications

### Procurement
- Supplier management
- RFQ
- Supplier quotations
- Purchase orders
- Approval workflow
- Procurement documents
- Procurement tasks
- Purchase requests should reuse the V2 request engine where applicable

### Inventory & Assets
- Warehouses
- Items
- Stock movements
- Inventory balances
- Stock requests
- Asset registry
- Asset assignment
- Maintenance
- Asset history
- Asset documents
- Approval workflows

## Architectural Rule
HR, Procurement, Inventory and Assets must reuse Workflow, Documents, Cartable and Audit rather than creating parallel approval/document systems.

---

# V8 — Intelligence, Automation & Integrations

## Goal

Automate cross-module work and add operational visibility after the foundational modules and their contracts are stable.

## Scope

### Reporting & Analytics
- Operational reports
- Task performance
- Workflow bottlenecks
- Department performance
- SLA reports
- Correspondence reports
- CRM reports
- PBX reports
- Cross-module dashboards

### SLA & Escalation
- SLA policies
- Due-date rules
- Escalation
- Manager notifications
- Overdue escalation
- Workflow timeout

### Automation Rules
Event-driven automation such as:
- Task completed → create next task
- Document approved → advance workflow
- Letter registered → create task
- Request approved → notify requester
- SLA exceeded → escalate

### Integrations
Driver-based integrations for:
- Email
- SMS
- Storage
- Printer/scanner
- Calendar
- External APIs
- SSO / identity providers

### PBX ↔ CRM Integration
- Incoming call → customer lookup
- Open the matched customer profile when a match is found
- Save call history against the customer
- Link calls to tasks where appropriate
- Show call notifications in the relevant internal workspace
- Keep integration event-driven and optional so PBX and CRM remain independently usable

## V8 Acceptance Gate
- Cross-module automation uses explicit events/contracts and is auditable.
- Reports respect each source module's authorization boundaries.
- PBX/CRM integration can be disabled independently of both modules.
- Retry and failure handling are defined for asynchronous integrations.

---

# V9 — Production & Enterprise Readiness

## Goal

Prepare the platform for production deployment and long-term operation.

## Scope

### Security
- Authorization review
- File access review
- Session/security hardening
- Rate limiting review
- Audit/security review
- Dependency/security scanning

### Performance
- SQL Server query optimization
- Index review
- Caching
- Queues
- Large-file handling
- Large-list pagination
- Background processing

### Deployment & Operations
- Production configuration
- LAN deployment
- VPS/cloud deployment
- Backup/restore
- Logging
- Monitoring
- Queue workers
- Scheduler
- Storage strategy
- Deployment procedure
- Upgrade procedure

### Reliability
- Critical integration tests
- Critical end-to-end tests
- Failure/retry handling
- Queue retry policies
- Disaster recovery
- Data retention policies

---

# Cross-Version Architectural Rules

These rules apply to every version:

1. Core remains responsible for identity, internal organization, roles, permissions and shared settings.
2. Business modules own their own data and rules.
3. Internal users and departments must never be merged with external organizations and contacts.
4. Workflow, Documents, Cartable, Notifications and Audit are shared capabilities and must not be duplicated per module.
5. Cross-module communication uses explicit contracts/services/events where appropriate.
6. Backend authorization is mandatory; frontend permissions are UX only.
7. Modules must not directly manipulate another module's internal data.
8. No major architectural change may be introduced silently.
9. New dependencies require an explicit architectural reason.
10. Every version must preserve regression coverage for previous versions.

---

# Release Acceptance Model

A version is not considered complete merely because its CRUD/UI exists.

A version closes only when all of the following are true:

- Domain and business rules are implemented.
- Backend authorization is enforced.
- Required feature/regression tests pass.
- Frontend production build passes.
- RTL/Persian/Jalali presentation is reviewed where applicable.
- Main user journeys are manually accepted.
- Documentation matches the repository.
- Deferred items are explicitly recorded rather than silently left unfinished.

---

# Current Position — 2026-10-13

**Active development: V3 — Digital Archive, authorized by the project owner.** V2 correspondence has shipped and V2 Forms & Requests remains open.

**V1 implementation status:** complete.

**V1 technical validation:** the project owner confirmed that the full backend suite passed (380 tests) and the frontend production build succeeded.

**V1 manual acceptance:** any remaining visual/functional acceptance notes remain tracked in the status log. V2 kickoff is explicitly authorized by the project owner; remaining V1 acceptance items must not be silently dropped, and V1 regression coverage remains mandatory.

**V2 implementation status:** started. The first implementation slice is the correspondence foundation, beginning with domain boundaries and the draft/registration data model.

## V2 delivery order

1. Inspect existing Workflow, Documents, Cartable, Notifications and Audit capabilities and define correspondence integration contracts.
2. Correspondence foundation: incoming/outgoing/internal types, draft/registered lifecycle, registration numbering, authorization and audit.
3. Referrals, instructions, replies and correspondence attachments.
4. Correspondence ↔ Workflow and Correspondence ↔ Task integration.
5. Correspondence actions in Cartable plus notifications.
6. Forms & Requests using reusable Workflow + Cartable + Documents.
7. V2 acceptance: end-to-end journeys, authorization/regression tests, frontend build and manual Persian RTL acceptance.

The full Digital Archive product remains V3. V2 may create archive references and use existing document/version infrastructure, but must not grow into the V3 archive product.
# Implementation Order

The implementation order is version-based:

1. **V1 — Foundation & Work Management**
2. **V2 — Office Automation (Correspondence and Forms & Requests)**
3. **V3 — Digital Archive**
4. **V4 — Organizational Telephony (standalone PBX)**
5. **V5 — CRM & Commercial Operations**
6. **V6 — Collaboration & Planning**
7. **V7 — Internal Collaboration, HR, Procurement & Resources**
8. **V8 — Intelligence, Automation & Integrations (including PBX ↔ CRM)**
9. **V9 — Production & Enterprise Readiness**

PBX is intentionally scheduled before CRM-dependent telephony features. V4 must be independently usable; customer lookup, customer-linked call history and other PBX ↔ CRM behavior are delivered in V8 after both modules exist.

Within each version, implementation remains incremental:

**Inspect → Design/Boundary Review → Smallest Coherent Change → Test → Build → Manual Acceptance → Documentation → Next Item**

Do not start unrelated later-version scope merely because it appears in this document. Work proceeds from the active version's acceptance criteria. V2 kickoff is explicitly authorized; remaining V1 manual-acceptance notes remain tracked separately.

---

# Modules Intentionally Outside the Product Boundary

The platform is not intended to replace every specialized ERP.

Unless a concrete business requirement changes the decision, these remain outside Core/product scope:

- Full accounting / GL
- Payroll accounting
- Manufacturing / MRP
- Complex ERP warehouse accounting
- Banking
- Full legal practice management

Such systems should integrate with Office Automation rather than distort the Core/Workflow/Documents architecture.


### 2026-10-06 — User identity regression fix
A PHP syntax error introduced in `UpdateUserAction.php` during the display-name derivation change was corrected by simplifying the expression. Focused `UserControllerTest` validation is pending.


### 2026-10-06 — User update compatibility regression
The full `UserControllerTest` exposed a compatibility regression: legacy update callers providing `name` without first/last name no longer updated `users.name`. `UpdateUserAction` now retains the documented fallback while continuing to derive the display name from first/last name for the current UI.

**Status:** fixed; full `UserControllerTest` validation pending.


### 2026-10-06 — Required-field UI consistency
V1 form review found that required controls were not consistently marked visually. A shared frontend indicator now displays a red `*` beside labels associated with required controls, required attributes were completed where missing, and external-party required fields now have visible labels.

**Status:** implemented; frontend build validation pending.


### 2026-10-06 — External parties navigation
The external-parties page was aligned with the standard authenticated layout so the main navigation is preserved. A «بازگشت» action was added for returning to the previous page, with dashboard fallback.

**Status:** implemented; frontend build validation pending.


### 2026-10-06 — External parties hierarchy UI
External departments now use hierarchical ordering and indentation in both the department list and the parent-department selector. The external-parties back action was also moved into a script handler to satisfy Vue/TypeScript template typing.

**Status:** implemented; frontend build validation pending.

### 2026-10-06 — Task default-project visibility
Fixed the gap between department default projects and task creation: system-default projects remain real database records and are now available to department members in task creation, with matching authorization and access rules.
**Status:** implemented; validation pending.

### 2026-10-06 — Project view scope
Project visibility now respects the configured `projects.view` permission scope, including unit-level visibility for projects belonging to the user's departments and their default projects.
**Status:** implemented; validation pending.


### 2026-10-06 — Permission scope audit
A review of role/permission enforcement found that permission existence is generally enforced, but scope is not yet consistent across all module actions. The task creation project selector was specifically corrected to honor `tasks.create` scopes, including organization scope for the system administrator.

The audit identified remaining scope gaps in several task actions and project mutation actions. These require normalization before permission handling can be considered fully consistent across V1.

**Status:** audit in progress; task project-option defect fixed; broader scope normalization pending.


### 2026-10-06 — Permission scope normalization
Project mutation authorization and task workflow actions now enforce permission scopes in addition to contextual rules. This covers project update/delete/member/role management and task create/refer/submit/review/reminder completion or cancellation.
**Status:** implemented; full backend validation pending.


### Permission-scope test fixture normalization (2026-10-06)
- tests/Feature/Modules/Tasks/TaskHttpTest.php now creates task permission fixtures with the same PermissionScope::defaultForPermission() semantics used by production role-permission synchronization.
- This prevents the database default organization scope from masking project-scoped authorization in HTTP tests.
- TaskHttpTest passes after this normalization.


### V1 Permission Scope Normalization — 2026-10-06
- Completed the permission-scope capability audit for the remaining V1 areas. Scope is now explicitly meaningful only for Tasks and Projects; Users, Departments, Roles, External Parties, Cartable, Notifications and other organization-level permissions are not presented as scope-aware permissions.
- Backend validation/action-layer enforcement prevents invalid scope combinations from being persisted. V1 remains in technical validation/manual acceptance; V2 is unchanged.


### UI terminology and task page normalization — 2026-10-06
- V1 UI terminology for `Task/Tasks` is standardized to Persian **وظیفه/وظایف** in the task list/create experience.
- The Tasks page was redesigned so the **وظایف** list is the primary content; creation is opened through **ایجاد وظیفه** in a modal instead of occupying the top of the page.


## V1 — Task Detail UX Refinement (2026-10-07)
- صفحه جزئیات وظیفه به workspace عملیاتی بازطراحی شد؛ ایجاد/ثبت فعالیت، نظر و یادآوری به اقدام‌های سریع منتقل شدند و ویرایش/ارجاع در بالای صفحه قرار گرفتند.
- وظیفه فقط یک مسئول اصلی دارد و رابطه چندنفره «افراد مرتبط/درگیر» در UI وجود ندارد.
- اطلاعات پروژه، پیوست‌ها و پیگیری خارجی در ستون کناری و گزارش فعالیت، خط زمانی، نظرات و یادآوری‌ها در بخش اصلی سازمان‌دهی شدند.


### 2026-10-07 — V1 Task Activities
- مسئول اصلی وظیفه یک نفر باقی می‌ماند؛ فعالیت‌ها و ارجاعات از مسئول اصلی مستقل نمی‌شوند.
- فعالیت بعدی به‌جای ستون ثابت روی `tasks` به‌صورت جدول مستقل `task_activities` پیاده‌سازی شد تا فعالیت‌های برنامه‌ریزی‌شده، فعالیت‌های جانبی و سابقه انجام‌شده قابل نگهداری باشند.
- ایجاد وظیفه اکنون می‌تواند اولین فعالیت را دریافت کند و صفحه جزئیات امکان ثبت فعالیت جدید و تکمیل فعالیت بعدی را فراهم می‌کند.


### 2026-10-07 — Task detail model correction
- وظیفه فقط یک مسئول اصلی دارد و «افراد مرتبط» در UI وظیفه وجود ندارد.
- «ارتباط و پیگیری بیرونی» برای سازمان/واحد/شخص خارج از شرکت استفاده می‌شود.
- «فعالیت‌های بعدی» به‌صورت لیست مستقل با ثبت انجام و زمان تکمیل پیاده‌سازی شد.
- فعالیت بعدی مسئول جداگانه ندارد و مسئول آن همان مسئول اصلی وظیفه است.

### 2026-10-07 — Task detail information layout correction
- جزئیات وظیفه ساده‌سازی شد: «اقدام بعدی» حذف و «فعالیت‌های بعدی» مرجع ثبت فعالیت‌های برنامه‌ریزی‌شده باقی ماند.
- اطلاعات پروژه اکنون مسئول واحد، مسئول وظیفه، شروع، مهلت و توضیحات را نیز نمایش می‌دهد.
- ارتباط و پیگیری بیرونی از ویرایش وظیفه مستقل شد و از بخش اختصاصی خودش مدیریت می‌شود.

### 2026-10-07 — Task referral history build fix
- مدل TypeScript صفحه جزئیات وظیفه با `assignments` هماهنگ شد تا سوابق ارجاع وظیفه در build به‌درستی type-check شوند.

### 2026-10-07 — Task referral/external controls correction
- دسترسی «ارجاع وظیفه» برای مسئول اصلی، مدیر واحد و مدیر پروژه در صورت داشتن مجوز و دسترسی وظیفه فعال شد.
- دکمه «ارجاع وظیفه» در بخش «سوابق ارجاع وظیفه» نمایش داده می‌شود.
- بخش «ارتباط و پیگیری بیرونی» دکمه‌های «ثبت ارتباط / ویرایش ارتباط» و «حذف ارتباط» را مستقیماً در صفحه جزئیات نمایش می‌دهد.

**Status:** implementation complete; frontend build and focused backend validation pending.


### V1 validation correction — Task detail controls
- Referral remains a contextual task action and is authorized through task update access plus assignee/department-manager/project-manager context.
- External follow-up save/display is validated at the HTTP layer and the detail page refreshes its task data after save.


### V1 validation correction — Referral permission
- Any user who has `tasks.refer` and has scoped access to the task can see and use task referral; contextual manager/assignee restrictions are not imposed by the policy.


### 2026-10-07 — Task referral permission migration fix
- برای اطمینان از وجود `tasks.refer` در دیتابیس‌های موجود و دیتابیس تست، migration مستقل ایجاد/به‌روزرسانی این مجوز اضافه شد.
- مدل دسترسی ارجاع همچنان بر پایه مجوز اختصاصی `tasks.refer` و scope وظیفه باقی می‌ماند.

**Status:** implementation complete; focused TaskHttpTest validation pending.


### 2026-10-07 — Task referral member selection correction
- در ارجاع وظایفِ پروژه‌های پیش‌فرض واحد، تمام اعضای واحد به‌عنوان مسئول جدید قابل انتخاب هستند؛ محدودیت backend نیز با همین مدل هم‌راستا شد.
- عنوان کاربرپسند منوی «کار و عملیات» از «تسک‌ها» به «وظایف» اصلاح شد.
- خطای مسئول جدید در پنجره ارجاع به‌صورت مستقیم نمایش داده می‌شود.

**Status:** implementation complete; focused TaskHttpTest validation pending.


### 2026-10-07 — Task detail relation serialization fix
- مشخص شد داده‌های رابطه‌ای Eloquent در پاسخ Inertia با کلیدهای snake_case (`external_organization`, `external_department`, `external_contact`, `from_user`, `to_user`, `assigned_by`) به Vue می‌رسند، در حالی که صفحه جزئیات با نام‌های camelCase آن‌ها را می‌خواند.
- صفحه جزئیات وظیفه اصلاح شد تا «ارتباط و پیگیری بیرونی» بعد از ذخیره واقعاً نمایش داده شود و سوابق ارجاع نیز نام فرستنده، گیرنده و ثبت‌کننده را درست نشان دهند.

**Status:** code fix committed; frontend build validation pending.


### 2026-10-07 — Multiple external contacts for tasks
- «ارتباط و پیگیری بیرونی» در V1 برای یک وظیفه از یک شخص خارجی به چند شخص خارجی توسعه یافت.
- سازمان و واحد همچنان context وظیفه هستند؛ اشخاص خارجی از طریق رابطه مستقل task_external_contacts نگهداری می‌شوند.
- در صفحه جزئیات، هر شخص خارجی با اطلاعات تماس خود در یک کارت مستقل نمایش داده می‌شود.

**Status:** implementation complete; focused TaskHttpTest validation pending.


### 2026-10-07 — Task external relation UI correction
- انتخاب چند شخص خارجی در صفحه وظیفه با toggle صریح اصلاح شد تا انتخاب شخص جدید، شخص قبلی را جایگزین نکند.
- کارت‌های اشخاص در خود بخش «ارتباط و پیگیری بیرونی» صفحه وظیفه قرار گرفتند و اطلاعات سازمان، واحد و اطلاعات تماس نمایش داده می‌شود.
- دکمه اصلی «افزودن ارتباط» است و هر کارت، در صورت دسترسی، عملیات «ویرایش ارتباط» و «حذف ارتباط» دارد.


### 2026-10-07 — اصلاح نهایی ارتباط و پیگیری بیرونی وظیفه
- ارتباط‌های بیرونی وظیفه در جدول `task_external_contacts` به‌صورت چندتایی نگهداری می‌شوند و افزودن ارتباط جدید، ارتباط‌های قبلی را جایگزین نمی‌کند.
- ویرایش هر ارتباط فقط همان رکورد را جایگزین می‌کند و حذف نیز فقط همان ارتباط را حذف می‌کند.
- صفحه جزئیات وظیفه هر ارتباط را در یک کارت مستقل با اطلاعات کامل و دکمه‌های ویرایش/حذف داخل همان کارت نمایش می‌دهد؛ حذف کلی بیرون کارت حذف شد.
- تست HTTP سناریوی افزودن چند ارتباط به‌صورت مرحله‌ای، ویرایش و حذف ارتباط را پوشش می‌دهد.


### 2026-10-07 — اصلاح نمایش سازمان/واحد ارتباط‌های بیرونی وظیفه
- علت مشخص شد: ستون‌های سازمان/واحد در pivot ذخیره می‌شدند، اما رابطه `Task::externalContacts()` آن دو فیلد pivot را در خروجی Eloquent بارگذاری نمی‌کرد؛ بنابراین UI به مقدار مشترک سطح وظیفه fallback می‌کرد و همه کارت‌ها یک سازمان/واحد نشان می‌دادند.
- رابطه اصلاح شد تا `external_organization_id` و `external_department_id` از pivot همراه هر ارتباط بارگذاری شوند.


### 2026-10-07 — تفکیک کامل سازمان/واحد ارتباط‌های بیرونی
- سازمان و واحد ارتباط بیرونی دیگر هنگام ذخیره روی خود وظیفه به‌عنوان مقدار مشترک به‌روزرسانی نمی‌شوند.
- هر شخص ارتباطی، سازمان و واحد مخصوص خودش را در Pivot `task_external_contacts` نگه می‌دارد و نمایش کارت فقط از همین context استفاده می‌کند؛ fallback به مقدار مشترک Task حذف شد.
- تست HTTP برای وجود هم‌زمان ارتباط‌ها با سازمان/واحدهای متفاوت اضافه شد.


### 2026-10-07 — تکمیل دسترسی ثبت نظر و یادآوری در جزئیات وظیفه
- در صفحه جزئیات وظیفه، دکمه‌های «ثبت نظر» و «ثبت یادآوری» به خود بخش‌های مربوطه اضافه شدند و بر اساس Ability نمایش داده می‌شوند.
- مدل داده و روابط فعلی `comments` و `reminders` از نوع `HasMany` هستند؛ بنابراین ثبت چندین نظر و چندین یادآوری برای یک وظیفه پشتیبانی می‌شود و محدودیت تک‌موردی ایجاد نشده است.

### 2026-10-07 — Task reminder date/time picker correction
- انتخاب تاریخ و ساعت یادآوری به جریان مرحله‌ای تاریخ → ساعت → دقیقه → تأیید تغییر کرد.
- پنجره انتخاب تا زمان تأیید باز می‌ماند و مقدار انتخابی قبل از تأیید به فرم والد منتقل نمی‌شود.
- مقدار یادآوری با زمان محلی بدون تبدیل ضمنی timezone ارسال می‌شود تا اختلاف ساعت بین انتخاب و نمایش ایجاد نشود.

**Status:** implementation complete; frontend build validation pending.

### 2026-10-07 — Task comments/reminders edit-delete + time preservation
- امکان ویرایش و حذف رکوردهای نظر و یادآوری در صفحه جزئیات وظیفه اضافه شد؛ مدل داده همچنان چندرکوردی است.
- `TaskReminder.remind_at` با فرمت صریح `Y-m-d H:i:s` serialize می‌شود تا زمان انتخاب‌شده در رابط کاربری بدون تبدیل UTC نمایش داده شود.
- تست HTTP برای زمان دقیق یادآوری و عملیات ویرایش/حذف اضافه شد.

**Status:** implementation complete; focused task test pending.

### 2026-10-07 — تکمیل Routeهای ویرایش/حذف یادآوری وظیفه
- Routeهای `tasks.reminders.update` و `tasks.reminders.destroy` که Controller و تست HTTP به آن‌ها وابسته بودند، به مسیرهای وظایف اضافه شدند.
- Migration مستقل Permission `tasks.create_reminder` نیز در دیتابیس پروژه وجود دارد.

**Status:** implementation complete; focused TaskHttpTest validation pending.

### 2026-10-07 — اصلاح UI یادآوری وظیفه
- ترتیب انتخاب ساعت/دقیقه در پنجره زمان با RTL اصلاح شد تا «ساعت» در سمت چپ و «دقیقه» در سمت راست قرار بگیرد.
- در کارت هر یادآوری، عملیات «ویرایش» و «حذف» به‌صورت مستقیم اضافه شد و از Routeهای اختصاصی ویرایش/حذف استفاده می‌کند.

**Status:** implementation complete; focused TaskHttpTest validation pending.


### 2026-10-07 — Task work log action button
- در صفحه جزئیات وظیفه، بخش «گزارش فعالیت» به دکمه «ثبت فعالیت» مجهز شد تا ثبت Work Log از همان بخش قابل دسترسی باشد و نمایش آن بر اساس مجوز ثبت فعالیت انجام شود.


### 2026-10-10 — Task activity lifecycle and edit/delete
- فعالیت برنامه‌ریزی‌شده بعد از تکمیل از فهرست فعال حذف نمی‌شود؛ در زیربخش «فعالیت‌های انجام‌شده» همراه با زمان تکمیل نمایش داده می‌شود.
- ویرایش و حذف هم برای فعالیت‌های در انتظار انجام و هم فعالیت‌های تکمیل‌شده در دسترس است.
- کنترل‌های frontend با Routeهای اختصاصی backend و بررسی مجوز/تعلق فعالیت به وظیفه هماهنگ شدند.

### 2026-10-10 — Separate pending activities from completed activity log
- «فعالیت‌های بعدی» فقط فعالیت‌های برنامه‌ریزی‌شده و در انتظار انجام را نشان می‌دهد.
- با ثبت «انجام شد»، رکورد به نوع `logged` تغییر می‌کند و در بخش «گزارش فعالیت» نمایش داده می‌شود؛ دیگر در فهرست فعالیت‌های بعدی باقی نمی‌ماند.
- فعالیت‌های منتقل‌شده به گزارش، دکمه‌های ویرایش و حذف را در همان بخش دارند و زمان تکمیل حفظ می‌شود.
- تست HTTP تکمیل فعالیت برای تغییر نوع رکورد به `logged` به‌روزرسانی شد.

**Status:** code committed; focused task test and frontend build validation pending.

### 2026-10-10 — Activity report CRUD completion
- گزارش‌های ثبت‌شده در بخش «گزارش فعالیت» اکنون شناسه رکورد را در timeline دارند و دکمه‌های ویرایش/حذف در همان کارت نمایش داده می‌شوند.
- Route و عملیات backend برای ویرایش/حذف `TaskWorkLog` اضافه شد؛ کنترل تعلق گزارش به همان وظیفه و مجوز ویرایش بررسی می‌شود.
- تست HTTP برای ویرایش و حذف گزارش فعالیت اضافه شد.

**Status:** implementation committed; focused task test and frontend build validation pending.

### 2026-10-10 — Fix completed activity transfer visibility
- تکمیل «فعالیت بعدی» اکنون در یک تراکنش، گزارش واقعی در `task_work_logs` ایجاد می‌کند و سپس رکورد برنامه‌ریزی‌شده را حذف می‌کند؛ بنابراین فعالیت در همان فهرست «گزارش فعالیت» نمایش داده می‌شود و دکمه‌های ویرایش/حذف همان بخش را دارد.
- تست HTTP به‌جای بررسی تغییر نوع رکورد، ایجاد گزارش فعالیت و حذف رکورد برنامه‌ریزی‌شده را بررسی می‌کند.

**Status:** fix committed; focused task test pending.


### 2026-10-10 — Unified task activity model and UI guidance
- `task_activities` منبع واحد فعالیت‌های وظیفه است؛ `planned/pending` برای فعالیت‌های بعدی و `logged/completed` برای گزارش فعالیت انجام‌شده استفاده می‌شود.
- تکمیل فعالیت برنامه‌ریزی‌شده همان رکورد را تغییر می‌دهد؛ داده‌های جدول قدیمی `task_work_logs` با migration داده‌محور منتقل می‌شوند.
- در صفحه جزئیات، عنوان دکمه «ثبت فعالیت انجام‌شده» است؛ راهنمای دائمی تفاوت دو بخش و راهنمای هاور روی ثبت/تکمیل فعالیت وجود دارد.

**Status:** implementation committed; focused task HTTP test and frontend build pending. V1 remains in validation; V2 scope unchanged.


### 2026-10-10 — Task activity report visibility correction
- «گزارش فعالیت» مستقیماً از رکوردهای `task_activities` با نوع `logged` و وضعیت `completed` ساخته می‌شود؛ فهرست به timeline عمومی وابسته نیست.
- راهنمای تفاوت دو نوع ثبت در بالای «فعالیت‌های بعدی» نمایش داده می‌شود.
- تست صفحه جزئیات برای اطمینان از نمایش فعالیت انجام‌شده‌ی قبلاً ثبت‌شده اضافه شد.
- مدل یکپارچه‌ی فعالیت‌ها و محدوده V1 تغییری نکرده‌اند.

### 2026-10-10 — Task activity guide layout correction
- راهنمای فعالیت‌ها در صفحه جزئیات وظیفه به سکشن مستقل و تمام‌عرض زیر چیدمان دو‌ستونه منتقل شد؛ عنوان «فعالیت‌های بعدی» و دکمه ثبت آن بدون متن راهنما در کنار هم باقی می‌مانند.


### 2026-10-10 — Reminder behavior audit
- یادآوری‌های وظیفه در حال حاضر در دیتابیس ذخیره و از صفحه وظیفه مدیریت می‌شوند.
- در کد بررسی‌شده، Scheduler/Command برای یافتن یادآوری‌های سررسیدشده و منطق نمایش پاپ‌آپ یا اعلان فعال در رابط کاربری وجود ندارد؛ بنابراین رسیدن زمان یادآوری به‌تنهایی به کاربر هشدار نمی‌دهد.
- راهنمای دائمی فعالیت‌ها بنا به درخواست کاربر از صفحه جزئیات حذف شد.

### 2026-10-10 — Task activity guide full-width placement
- راهنمای فعالیت‌ها به سکشن مستقلِ تمام‌عرض زیر چیدمان دو‌ستونه جزئیات وظیفه منتقل شد تا متن راهنما در فضای جداگانه و خوانا نمایش داده شود.
- این تغییر صرفاً چیدمان رابط کاربری است و محدوده V1/V2 یا مدل داده را تغییر نمی‌دهد.


### Shared Project / Sections implementation checkpoint — 2026-10-10
The development branch now contains the first implementation of project sections, shared-project migration/seeding, department-to-section provisioning, section-scoped task creation, manager-first referral history, and general/section document uploads. This extension is **pending local test-suite, migration, and frontend-build validation**; it is not yet accepted as complete.


### 2026-10-13 — V2 kickoff authorized
- Roadmap current position advanced to V2 — Office Automation by explicit project-owner instruction.
- V2 starts with correspondence foundation and reuses existing Workflow, Documents, Cartable, Notifications and Audit capabilities.
- The full Digital Archive product remains V3; V2 only uses existing document/version infrastructure and correspondence archive references.
- PBX remains V4 before CRM V5. V4 is standalone; PBX ↔ CRM customer lookup/history remains deferred until both modules exist.
- V1 full-suite validation (380 tests) and frontend production build were reported passing by the project owner; remaining manual-acceptance notes stay tracked and V1 regression coverage remains required.


### 2026-10-13 — V2 correspondence foundation started
- The first code slice is committed: correspondence model/schema and transactional draft creation service.
- Focused tests cover incoming drafts, outgoing/internal types, unsupported type rejection and blank subjects.
- Local migration/test validation is pending; registration-number allocation, routes/UI, authorization and workflow/Cartable integration are not yet complete.


## 2026-10-14 — V2 correspondence configuration and numbering

The first configuration/registration slice is implemented in `development`:
- Organization settings support the three numbering presets plus a custom token order, separator and sequence padding.
- Writing method is configurable as internal editor, Word upload, or both.
- Approval policy is configurable separately for incoming, outgoing and internal correspondence.
- Numbering uses a database counter row locked inside the registration transaction. Registration assigns the immutable official number and registrar metadata only when the draft can be registered.
- Local migration, focused tests, frontend build and manual RTL acceptance are still pending.
- HTTP correspondence screens and editor/Word-upload integration are implemented on development; local test/build validation remains pending.


### 2026-10-21 — Correspondence HTTP foundation
- Added the first usable HTTP/UI slice for V2 correspondence: permission-protected list, create-draft and register actions, Persian RTL list/form, server-side filters and pagination.
- The registration action reuses the existing numbering/approval service; official numbers remain assigned only during final registration.
- Added view/create/register permissions and focused HTTP regression tests.

Status: correspondence list/draft/registration HTTP flow and editor/file/both composition modes are committed to development. Local tests and frontend build are pending; correspondence detail/edit and deeper workflow/Cartable integration remain incomplete.


## 2026-10-31 — Correspondence personal ownership and action filters

- Added a second independent filter to the correspondence list: «همه مکاتبات»، «نیاز به اقدام»، and «اقدام قبلی ثبت‌شده توسط من». It composes with the existing «مکاتبات من / مکاتبات واحد من / همه مکاتبات مجاز» scope and preserves other search filters and pagination query parameters.
- «نیاز به اقدام» is based on the current assignment (current_user_id equals the signed-in user). «اقدام قبلی ثبت‌شده توسط من» requires both a historical referral addressed to that user (correspondence_actions.to_user_id) and an action authored by that user (actor_id), and excludes letters currently assigned back to that user so pending work takes precedence.
- Corrected the «مکاتبات من» ownership scope: an action authored by the user is no longer sufficient by itself. Historical referrals addressed to the user remain included; merely referring a letter to another user/department does not make it the referrer's personal correspondence.
- Added feature regression coverage for pending referrals, previously acted-on referrals, and letters merely referred onward by the current user. No database migration or workflow authorization changes.
- Validation pending: pull development, run php artisan test --filter=CorrespondenceHttpTest, then npm run build. master remains unchanged.


## 2026-11-01 — Formalized correspondence-driven project workflow scope

- Added `CORRESPONDENCE_PROJECT_WORKFLOW.md` as the functional source of truth for Project Management's four employee requests, separate manager decisions, per-project response ownership, response Section/Task creation and generic task-correspondence linking.
- This is a documentation/status correction, not a feature-completion claim. The existing task-to-new-correspondence entry point is only a first slice. The project-specific approval flow and project/response-task/source-letter propagation remain pending.
- Stage-by-stage implementation status and acceptance criteria are maintained in the new reference document. No tests or frontend build were run for this documentation-only change; `master` unchanged.


## 2026-11-01 — Project Management request review: first implementation slice

- Added four employee request actions with mandatory feedback and two separate manager decisions. Employee request does not perform final routing or project creation.
- Manager rejection returns to the same employee; manager approval routes to the selected department, returns the letter to its original recipient department for approved reject/return requests, or sets `project_request_approved` for the next project-creation phase.
- Added manager cartable/index visibility, UI controls and two focused HTTP regression tests.
- **Status:** initial implementation committed on `development`; focused tests and frontend build await local validation. Project creation/response task integration remains pending. `master` unchanged.


## 2026-11-01 — Stage 1 validated; Stage 2 is next

- Project owner confirmed that the focused test run passed and the frontend production build succeeded for the Project Management request/review flow.
- Stage 1 is accepted. Next implementation target is Stage 2: create a real project from a correspondence in `project_request_approved`, require an explicitly selected response department (pre-filled from an organization default that remains editable), and link the project to the source letter.
- Stage 3 response Section/task provisioning and Stage 4 bidirectional task/correspondence links remain separate follow-up stages. `master` unchanged.


## 2026-11-01 — Initial approved-project creation slice

- Added a transaction-backed path from an approved incoming letter to a new project, one response Section and one response task for the selected active department. The source correspondence is linked to the project and task.
- Organization default response-department setting and bidirectional detail links remain pending. Migration, focused HTTP tests and frontend build validation are pending.

## 2026-11-02 — اصلاحات گردش تأیید نامه وارده و کارتابل ایجاد پروژه

- [x] ثبت تصمیم: وقتی تنظیم نامه وارده روی «نیاز به تأیید» است، تأیید نهایی مرحله پیش‌نویس بر عهده مدیر واحد دبیرخانه است؛ کارمند نباید این تأیید را دور بزند.
- [x] پیاده‌سازی اولیه: تخصیص پیش‌نویس وارده به مدیر دبیرخانه تنظیم‌شده، نمایش پیش‌نویس برای مدیر و اقدام پیش‌فرض «تأیید مدیر».
- [x] پیاده‌سازی اولیه: پس از تأیید مدیر، واگذاری ثبت نهایی به ایجادکننده پیش‌نویس در دبیرخانه.
- [x] پیاده‌سازی اولیه: نمایش نامه دارای وضعیت `project_request_approved` در «نیاز به اقدام» مدیر واحد جاری.
- [x] تست Feature برای تأیید مدیر روی نامه وارده و کارتابل درخواست پروژه تأییدشده اضافه/اصلاح شد.
- [ ] اجرای تست‌های هدفمند و کل مجموعه `php artisan test`، build فرانت‌اند و پذیرش UI در محیط محلی.
- [ ] اعتبارسنجی SQL Server و سناریوهای ثبت مستقیم/نیازمند تأیید روی تنظیمات واقعی سازمان.
- وضعیت: کد و مستندات در شاخه `development` به‌روزرسانی شده‌اند؛ تست و build هنوز اجرا/تأیید نشده‌اند. شاخه `master` تغییر نکرده است.


### Correspondence letter-template designer — 2026-11-04 status

First implementation slice exists: a settings-managed A4 text-box editor with move/resize, content editing, visibility, typography/alignment controls, and typed token insertion; saved JSON is rendered in first-page print preview. Remaining work before acceptance: image elements for stamp/signature, explicit recipient/body/footer zones, robust multi-page header/footer behavior, visual guides/snapping/zoom, token completeness and output verification, focused tests, frontend build and manual print/PDF review. This is in progress, not complete.


### 2026-11-04 — Settings UI update

Organization Settings now uses three tabs. Organization letterhead upload is separate from the stamp and can be positioned through the template editor. Validation is pending.


## 2026-11-07 — اصلاح جابه‌جایی و محدوده مختصات طراح قالب نامه

- در طراح قالب، هنگام Drag مختصات افقی و عمودی به دو رقم اعشار گرد می‌شوند و محاسبه با ابعاد واقعی صفحه A4 و کنترل محدوده صفحه انجام می‌شود.
- مقدار مجاز عرض اکنون با فاصله افقی المان هماهنگ است؛ با تغییر دستی عرض یا موقعیت نیز مختصات به محدوده معتبر بازگردانده می‌شوند.
- در زمان ذخیره، مختصات و عرض سمت سرور تا دو رقم اعشار نرمال می‌شوند و تلورانس بسیار کوچک ممیز شناور مانع رد شدن مقدار مرزی ۱۰۰٪ می‌شود؛ خروج واقعی از محدوده همچنان رد می‌شود.
- تست PHP و build پس از pull توسط کاربر اجرا و تأیید می‌شوند. شاخه development؛ master و سرور بدون تغییر.

- تست Feature رگرسیون برای مختصات نزدیک لبه A4 اضافه شد تا گردکردن ممیز شناور و پذیرش مختصات مرزی بررسی شود.

- اصلاح تست مختصات مرزی: JSON ممکن است اعداد صحیحِ گرد‌شده را به‌صورت integer بازگرداند؛ assertionها اکنون برابری عددی را بررسی می‌کنند و به تفاوت نوع integer/float وابسته نیستند.


## 2026-11-07 — Manual attachment page count and draggable stamp/signature

- Added nullable `correspondences.attachment_pages` with a reversible migration. Correspondence create/edit captures a manually entered page count (1–9999); the value is validated, persisted, returned to the print view, and covered by a correspondence HTTP regression assertion. Blank means no attachment pages are declared.
- Added the `{{attachment_pages}}` metadata variable and included it on the default metadata line immediately below the date. Printed text is «پیوست: دارد (N صفحه)» or «پیوست: ندارد» when the field is empty.
- Fixed the designer interaction path for issuer assets: stamp/signature elements now receive pointer selection and dragging, use their actual canvas coordinates, and their image pixels no longer intercept pointer input. Print output applies the stored x/y position to these elements.
- Owner validation remains pending: migration, focused correspondence HTTP test, frontend production build, and manual A4/drag acceptance. Development only; master/server untouched.

## 2026-11-09 — Print page-layout TypeScript contract correction

- Fixed the frontend prop contract in `Correspondence/Print.vue`: `pageLayout` now explicitly types `header_height` and `footer_height`, matching the defaults and values supplied by `CorrespondencePrintController`.
- This resolves the reported `vue-tsc` property-not-found errors without changing print calculations, persisted settings, or runtime behavior.
- The owner must rerun the frontend production build. Browser print acceptance remains pending; development branch only, with master/release/server unchanged.

## 2026-11-09 — Print designer controls, millimeter coordinates and body spacing

- Moved the six A4 print-boundary settings out of the permanent sidebar into a dedicated «تنظیمات محدوده چاپ» dialog. The dialog keeps four text-edge margins separate from the reserved header/footer heights.
- The template preview now visibly shades the reserved header and footer zones and outlines the protected text area, including while viewing the designer's sample preview.
- Element width and absolute x/y position are edited in millimeters against the A4 page dimensions. To preserve existing saved templates and print rendering compatibility, the UI converts these millimeter inputs to/from the existing normalized page-relative coordinates; no bulk data migration is required.
- Restored body-element spacing as a separate «فاصله از بخش قبل» setting. New body elements default to 12 mm; existing saved body spacing is preserved by both template and print controllers and is applied only at the beginning of the flowing body, not as a replacement for the page's top margin.
- Corrected the number_of page-counter content with an RTL isolate around the Persian «از» separator; other counter formats retain their existing output.
- Added a print-controller regression assertion that a saved body spacing value reaches the print page unchanged. Local feature test, npm run build, and browser print/manual layout acceptance are pending. Development branch only; master, release and server remain unchanged.

## 2026-11-09 — Print layout single-origin refactor

- Replaced the previous horizontal print compensation with a single physical A4 origin: zero horizontal `@page` margins, a 210 mm coordinate plane and flow box, and left/right text margins applied once as flow-box padding.
- Retained only effective top/bottom `@page` margins so header/footer reserved heights constrain body flow on every printed page. The template plane is shifted back to physical A4 top while body content remains naturally paginated.
- Implementation committed on `development`. Build, focused PHP test and Chromium preview/PDF acceptance remain pending; print parity is not yet complete. Master/release/server untouched.

## 2026-11-09 — Outgoing dispatch stage and recipient title prefix

- The existing external tracking columns are reused; no duplicate schema was introduced. Outgoing letters in `awaiting_dispatch` are now included in the `needs_action` state filter for all active Secretariat members, fixing the hand-off that previously made the newly registered outgoing letter disappear from the actionable list.
- Final dispatch now requires both a dispatch method and a sent date while the letter is in `awaiting_dispatch`. The workflow service independently enforces the same invariant before recording `dispatched`; external registration number/date remain optional tracking metadata. While awaiting dispatch, only Secretariat members/system administrators may edit this stage; creator/task-owner tracking permissions resume outside that state.
- Added `{{recipient_organizational_title_prefix}}` to the addressing element token allow-list, designer token catalog/sample values, and print resolver. It reads the immutable `organizational_title_prefix` captured from the selected external contact at registration.
- Frontend build, focused correspondence tests, and manual Secretariat workflow verification are pending. Development only; master/release/server unchanged.

## 2026-11-10 — Recipient personal title prefix token

- Added `{{recipient_personal_title_prefix}}` to the addressing/heading element token catalog. It resolves from the external contact's immutable `recipient_addressing_snapshot.personal_salutation` value in print, independently of `{{recipient_title}}` (which continues to combine personal salutation and professional title for backward compatibility).
- No database migration is needed; the personal salutation is already captured in the recipient addressing snapshot. Build and correspondence regression tests are pending. Development only; master/release/server unchanged.

## 2026-11-10 — Correspondence rich-text editor and structured appendix (in progress)

- [x] Add persisted appendix mode and rich-text body fields.
- [x] Separate appendix file links from the main letter's files.
- [x] Remove manual appendix page count entry from the correspondence form while retaining the legacy database field for compatibility.
- [x] Add automatic appendix summary token based on rendered text pages and linked appendix files.
- [x] Split print preview into main-letter and appendix page sequences; keep issuer/signature at the end of the main letter and preserve the existing pre-paginated A4 print architecture.
- [x] Replace the old `execCommand` toolbar with a reusable Home/Insert/contextual-tab editor.
- [x] Add regression tests for text-only and combined appendix creation.
- [ ] Run `npm run build`, focused PHP feature tests, and browser/PDF acceptance. Verify long text, images, tables, signature placement, independent appendix numbering, and exact preview/print sheet parity before closing this roadmap item.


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

## 2026-11-11 — Editor usability refinement (in progress)

- [x] Replace permanently visible color swatches with compact dropdown palette controls for text, highlight, table borders, image borders, shape fill and shape outline; show the current color on the trigger.
- [x] Add theme/standard swatches, custom color input and no-color actions where applicable.
- [x] Add drag-to-select table cell ranges without Shift and table alignment controls.
- [x] Add selected-state visuals, image aspect-ratio-aware sizing, image/shape rotation and flip controls, shape border thickness, and context-specific right-click menus.
- [ ] Verify style transform preservation through backend sanitization and save/reopen.
- [ ] Verify 350 KB inline image limit against request validation, sanitizer and database persistence.
- [ ] Run frontend build and manually test all palette, table, image, shape and context-menu workflows, then verify A4 preview/print parity.

## 2026-11-11 — TypeScript correction
Fixed Vue `ref` access in table pointer-drag selection: assignments and reads now consistently use `dragSelection.value`. This addresses the reported TS2588/TS2339 errors at the drag-selection handlers. The correction is committed to `development`; build has not yet been rerun and no build success is claimed.


## 2026-11-11 — Editor controls follow-up (implementation in progress)

- [x] Close color palettes on outside click without closing when interacting inside the palette.
- [x] Make no-color actions remove fill/border styling (and disable table border sides where requested); add no-color for table borders and shape outline.
- [x] Replace vague paragraph spacing presets with explicit numeric line-height multiplier and paragraph-after spacing in pixels.
- [x] Read dimension values from the selected element; add separate table height control; make image aspect-ratio lock visible and opt-in by default.
- [ ] Verify no-color and palette dismissal in browser; verify numeric spacing, all selected-element dimensions, image ratio lock/unlock, save/reopen, and A4 preview/print.
- [ ] Run frontend production build. No build or browser acceptance is claimed. Development only; master/release/server unchanged.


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

## 2026-11-11 — Correspondence editor usability follow-up

- **Implemented in source / awaiting verification:** sticky contextual tabs and active toolbar controls while scrolling long correspondence content. The sticky region is offset below the fixed-height application navigation.
- **Implemented in source / awaiting verification:** outgoing-only pre-registration preview button beside the form's bottom actions. It opens the shared A4 print renderer with current unsaved form values, template settings, letterhead and configured issuer assets; preview construction is in-memory and does not save the correspondence.
- **Known preview boundary:** uploaded file contents are not merged into the preview; the screen explicitly warns about this. Incoming correspondence remains unchanged.
- Acceptance remains open until production build, focused PHP tests, and browser checks confirm the toolbar stays visible and the preview matches the current form/template.

## 2026-11-11 — A4 table width regression

- **Implemented / awaiting verification:** prevent manually resized tables from exceeding the letter body width. Remove the persisted `max-width:none!important` behavior at editor resize time and normalize legacy table markup in the print renderer before page measurement. Preserve fixed table layout and wrap long cell content.
- Acceptance: resized three-column table stays inside printable text column at smaller and larger widths; an unmodified table remains correctly fitted; no horizontal overflow in print output.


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
## بازبینی نسخه‌های ۱ و ۲ — 2026-12-14

اصلاحات قالب نامه برای جابه‌جایی دقیق شماره صفحه و تنظیم عرض کامل المان‌ها ثبت شد. در ادامه، آزمون مرورگر و چاپ واقعی قالب‌های مکاتبات انجام شود.


## Recipient heading variables — 2026-12-26

Correspondence heading: verify recipient variables with a real letter in browser and print preview during acceptance.

## External organization addressing — 2026-12-27

Verify direct organization-manager addressing and unit title selection in the browser after the additive migration is deployed.

Verify internal organization manager selection, direct routing and printed heading in browser acceptance.

## Payroll acceptance
Validate the KPMM payroll preview against approved historical payslips, complete account setup after bulk import, and verify Excel exchange and physical printing before production use.

Verify payroll period changes and draft confirmation in the browser after deployment.
Verify shift fill against the configured working hours and holidays during payroll acceptance.
Verify both weekly schedules and Thursday calculations against approved payroll examples before financial use.
Include live attendance edits and joint saving in payroll acceptance.
Payroll annual wage entry supports copying a field downward and atomic saving of changed months. Published payslips remain locked.
Annual wage management selects the employee and year; attendance summaries are managed in the attendance workspace.


## Number presentation

Verify mixed-script number presentation in browser and print, including live Inertia navigation.


## Phonebook and payroll number presentation

Verify phonebook and payroll year presentation in RTL browser.


## Persian inputs and tax brackets

Verify the unified payroll tax dialog, year switching and numeric inputs with real users on narrow RTL screens.


## Payroll holiday settings

Consider a reviewed yearly holiday import from the University of Tehran Calendar Center official publications.

## Payroll holiday import

Payroll holiday import is implemented. Verify the source against the official University of Tehran calendar during acceptance.
Verify the online and bundled fallback paths on the deployed server.
Verify holiday preview after refreshing a settings page retained across deployment.
Verify occasion updates and the new nullable SQL Server column during deployment acceptance.


Verify the holiday occasion migration through the approved server deployment process and retry preview after activation.


Verify the monthly roster and paper timesheet with the owner, including employee separators, A4 spacing, long employee names and a physical printer.


## Payslip print layout

Verify the payslip layout on the target printer and confirm any additional personnel fields before adding them to the source model.

Confirm the configured organization logo and name in the physical payslip print.

Verify the A5 margins, A4 batch layout, insurance figures and settlement estimates with payroll staff and the target printer.

## Bale delivery acceptance

Verify bot pairing, notification and reminder delivery, missed-call alerts and optional voicemail attachment with an organization-owned bot. Confirm the provider's current rate limits and business API requirements before broad rollout.
Include the Settings → Bale entry and its administrator permissions in acceptance.


## Telegram delivery

Verify Telegram MTProto pairing, delivery and proxy connectivity on the target server. Browser VPN extensions do not normally expose a proxy to the server process.

## Dashboard performance acceptance

Verify dashboard response time on the development machine after request-local query deduplication. Investigate SQL connection latency separately if the initial connection remains slow.

Verify actual bot authorization and Telegram MTProto connectivity using the configured proxy on the target host.

Verify the new pairing check and test-message delivery with a real connected account for each enabled messenger.

Verify Telegram connectivity through the configured MTProxy on the target host.

Confirm Telegram settings with the real proxy and bot credentials on the target host after deployment.

## Telegram bot configuration removal

Telegram configuration supports removal with confirmation. Verify actual MTProto connectivity from the application host before enabling delivery.

## Telegram connection diagnostics TG2

Verify the target host shows TG2 and capture the safe reference after a failed Telegram save. Investigate the indicated stage before changing proxy settings.

## Telegram runtime diagnostics TG3

After deploying TG3, verify the listed PHP extensions on the target host and retry Telegram. If the error persists, collect the TG3 reference.

## Telegram HTTPS and optional MTProto

On the target host, verify direct bot connection and user pairing. If using MTProto, verify the PHP worker extensions and run the proxy test before saving. Real provider acceptance remains pending.

## Telegram token controls

Verify token deletion visibility and direct versus proxy selection on the target host after deployment. Enable fileinfo in the web PHP runtime only if MTProto is required.

## Telegram worker environment

Retest MTProto authentication using the configured proxy after the Scoop environment fix.

## Telegram Windows IPC

Verify live Telegram proxy login after Windows IPC repair.

## Telegram Windows IPC

Verify Telegram proxy getMe with configured credentials after Windows IPC fix.

## Telegram proxy and unrouted calls

Verify Telegram getMe with the configured MTProto proxy and after-hours call visibility with designated users.

## Telegram proxy worker diagnostics

The proxy test now distinguishes PHP CLI, ini, execution permission, bootstrap and timeout failures using fixed safe codes. Worker output and credentials are never returned. Focused tests and frontend build passed locally. The actual IIS failure requires server verification.

## Telegram worker failure logging

Failure-only diagnostics record a fixed stage and failure code, process exit code, PHP SAPI and temporary-directory writability. Raw process output, proxy data and credentials are excluded. Repeated identical events are throttled for 60 seconds when cache is available. IIS acceptance remains pending.

## Telegram diagnostic log severity

Failure-only Telegram worker diagnostics use error severity so installations with LOG_LEVEL=error retain them. The existing fixed fields and 60-second deduplication remain in place. No server log configuration is changed.

## Telegram SDK logger initialization

The MTProto worker discards SDK log messages through a callable logger. File logger destinations such as Windows NUL receive a .log suffix and can fail during initialization. A subprocess regression test starts the installed SDK logger without network access. Real proxy acceptance remains pending.

## Telegram pairing normalization

Verify a fresh Telegram pairing command through the configured MTProto proxy on IIS.

## Telegram pairing checkpoints

Verify a newly issued pairing command through the configured MTProto proxy after deployment.

## Telegram pairing diagnostics

Verify Telegram pairing and the match counters on the deployed IIS release.

## Telegram pairing rejection reasons

Identify the failing Telegram pairing filter from production counters.

Pairing diagnostics include fixed message shapes and the first and last three characters of up to three code-shaped arguments per poll. Full codes, free text and account identifiers are omitted.

## Telegram private peer decoding

Pairing accepts positive integer user peers decoded by MadelineProto and typed peerUser values. The peer_types diagnostic logs aggregate shape classifications only. Live pairing verification remains pending.

## Scheduler deployment and call notification details

Add caller-entered callback digits for unknown caller IDs on unanswered and closed-hours calls. Keep the network-provided caller ID separate and verify DTMF on the physical modem.

## Callback number for unknown callers

Verify callback capture on physical lines for unknown caller ID, both no-answer and closed-hours cases.


## Telephony call outcomes and notification numbers — 2027-01-01

The modem CDR records closed-hours routing and destination-answer evidence separately. An answered destination takes precedence over the closed-hours route. Incoming closed-hours calls receive their own result and notification. Display-only Iranian 98 normalization preserves raw caller facts. Telegram receives phone entities for validated standalone phone numbers when previews are enabled. Existing historical records are not reclassified. Upgrade the server before the RC8.11 modem installer. Physical line and messenger-client acceptance remain pending.

## Callback confirmation and notification - 2027-01-01

Unknown-caller callback collection requires a valid eleven-digit local number followed by star. Confirmed entry plays the configured farewell and hangs up; incomplete input is discarded. The modem relays callback DTMF after the greeting, including closed-hours calls. Authorized missed-call notifications include the separately stored callback number. RC8.12 requires the matching server code for notification display. Physical modem and external messenger acceptance remain pending.

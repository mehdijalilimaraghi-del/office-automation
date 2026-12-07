## Active source and validation — 2026-12-07

The current continuation is tracked in [V4_COMPLETION_20261207.md](V4_COMPLETION_20261207.md). Historical release handoffs below do not close this increment.

## Current owner additions — 2026-12-06

Historical release handoff below predates the latest owner additions. Current scope is at the top of ROADMAP.md and CURRENT_STATUS.md. Pre-login reception is requested and not implemented; HKCU Run is insufficient. External-number transfer is deferred. Prior completion statements do not establish acceptance of these additions.

## Release handoff — 2026-11-30 (authoritative)

Server commit9b30cad7 and Windows commit9e6272e5 implement the agreed V4 scope. Final tests pass584/3990 and TypeScript/Vite pass; native final batch, extracted installer editor/silence, integrity/upgrade/state preservation and desktop visual checks pass. Details, eleven additive migrations, package installation and acceptance/rollback boundaries are recorded in V4_RELEASE_20261130.md. The default128MB artisan test wrapper exhausted fixture memory; explicit512MB PHPUnit passed. Graphify refreshed6361 nodes/325 communities. Historical notes below are retained as prior evidence, not current unfinished scope. Owner explicitly authorized master/server transfer. Deployment outcome must be recorded after execution.

## V4 fax dispatch integration — 2026-11-29

Private server fax dispatch and native Windows G.711 fax gateway are implemented. Dispatch authorizes one physical attempt; response replay retains its attempt ID, and uncertain outcomes never authorize automatic redial. PDF/image preparation, authenticated native send/receive, durable pre-dial state, private source access and Secretariat-to-incoming-form preparation have targeted passing tests. Source TIFF/PDF remain retained. Desktop coordinator integration is newly wired and still requires end-to-end coordinator, standalone-send and final package regression; do not infer full V4 completion. See docs/V4_ACTIVE_COMPLETION.md for the current checkpoint. No master/release/deploy operation.
# Active V4 completion checkpoint — 2026-11-29

Owner requests full V4 completion, with no repeated partial closeouts. Keep working; Android/Aria sleep diagnosis remains deferred. Latest committed/pushed head is a10c3cf3 on development. Everything described below after that commit is uncommitted. Preserve owner package.json/package-lock.json, .tmp-ocr, WindowsScanner outputs and root Persian text file.

## Implemented and verified in this continuation

- Windows durable whitelisted call facts (mod_cdr_csv), historical configuration ownership, crash/partial-line/duplicate/replacement handling, local Persian searchable history and private WAV playback, separate delivery/error acknowledgements and retry.
- Core PhoneIdentityService and authorized Directory page. Exact normalized unique active matches supply stored caller names; no fake match for ambiguous numbers. Actual modem CID propagation is not implemented.
- Web Scenarios and local settings tabs for initial route, ringing timeout, operator/no-answer/voicemail and six audio roles. Existing incoming route stays unchanged unless explicitly selected. Audio role downloads are token-scoped and SHA256-verified.
- Native unavailable-call menu, operator loop guard, caller-choice-only recording, audible instructions/beep and # stop. Path handling uses forward slashes and single quoting for record arguments; backslashes caused escape corruption in actual native tests and were fixed. Native test sender must pace RTP by elapsed time, not one frame per20ms sleep.
- Native completed voicemail is copied into private durable outbox and acknowledged without deleting local audio. Messages below2 seconds are kept in original recordings but do not become delivered voicemail. Multipart audio uses real HttpClient with redirects disabled; actual loopback HTTP tests passed.
- Windows-only bundled mod_spandsp digital engine send/receive proof (native audio loopback, NOT proof of analog/G.711 transport reliability). Original TIFF projected to a bounded, image-only lossless PDF by FaxDocument.cs. Poppler rendered received.pdf and the image was visually checked.
- Fax server model/migration/intake, private Secretariat inbox/settings and notifications. Current Core Secretariat plus correspondence.view may read; send additionally requires correspondence.create. Missing target rejects new delivery without writing files; exact retry after earlier success is acknowledged even if Secretariat later becomes inactive. TIFF IFD/page/strip bounds validated. Device/history paths and digests stay private.
- Backward safety: additive device agent_protocol default1; heartbeat new clients report2. Advanced roles/flows/fax configuration is refused with409 for protocol1 clients. Downgrade without capability resets to1. New assertion added after last focused fax run; execute it.

## Actual validation

- Full SQL Server572 tests/3808 assertions: before FaxTest and protocol additions.
- Focused telephony45 tests/549 assertions: before added CallFlowTest protocol/downgrade assertions. Earlier flow41/485 and directory39/444 also passed; use latest new run.
- Latest npm TypeScript/Vite build: office-v4-fax-web-build.log passed.
- Test-TelephonyHistory native19 checks; pure14 checks. Test-TelephonyConnection passed including audio-role download/hash corruption guard and offline completion retry.
- Test-Voicemail native passed cancellation-before-choice, explicit key, usable WAV, #, durable outbox and acknowledged local retention.
- Test-VoicemailUpload loopback multipart/no-redirect passed.
- Test-CallFlowEditor actual controls, missing-prompt validation, tab drafts and Save/Apply payload passed; flow/audio screenshots reviewed.
- Test-ModemLineEcho passed original synthetic echo/speech checks and new exact fax passthrough check.
- Test-NativeOutgoingCall most recently passed after fax observer interface changes. Receiver/desktop/IVR/standalone regressions passed earlier in this continuation; rerun after final integration.
- Local dev DB was explicitly checked: environment local, sqlsrv localhost, office_automation. Migrations090000/120000/160000/170000 are applied there. No production operations.

## Current release gate — 2026-11-30

The former unfinished integration list above is superseded: Windows fax compose, durable outbox, line arbitration, Secretariat dispatch, explicit incoming-letter preparation, simultaneous/sequential groups, waiting queues, business hours and caller identity propagation are implemented. Native fax gateway/CNG detection, caller identity and spoof rejection, group strategies, queue timeout and open-hours routing have passing targeted tests. These simulated tests do not certify physical-line fax or carrier caller-ID support.

Verified again on 2026-11-30: full SQL Server suite passes 584 tests / 3989 assertions; TypeScript and Vite build pass. Candidate installer passes embedded integrity, isolated extraction, launcher verification, upgrade, previous-release retention and preservation of existing user state. Final native echo, receiver and voicemail regressions pass; the remaining sequential native batch is running. Its first launch failed solely because the orchestration supplied an unsupported LibraryPath parameter; corrected to DspDirectory without changing production code.

Still required before publication: finish the native batch and extracted-runtime checks, inspect the complete implementation diff and migration effects, reconcile the remaining historical status notes, refresh Graphify, and commit/push only the reviewed development changes. Fax dispatch pagination and private PDF preview behavior require final review. No final package has been copied to the share, no master/release update or production migration/deployment has occurred. Owner has now requested a server test release; release readiness must be established first.

## Current paths and execution constraints

Actual repository D:\KPMM\Office-automation; advertised D:\KPMM\Projects\office-automation does not exist. Always explicit workdir; writes/tests need normal require_escalated approval. No subagents permitted by latest developer instruction. Native PBX tests must run sequentially. Tools cannot observe weekly allowance; owner stop requires checkpoint then stop.

Pinned runtime path: read TEMP\office-v4-test-runtime-path.txt for Engine and Dsp. Candidate in TEMP\office-v4-current-candidate.txt predates voicemail/fax source changes; DO NOT DELIVER IT AS FINAL. No new package was copied to shared folder in this continuation.

Private synthetic fax proof: TEMP\office-fax-engine-750650cf2501454785440ec5478005d0 contains received.tif, received.pdf and received-preview.png. Poppler is available via PATH. Windows PowerShell5.1 is the production host: invoke powershell.exe, not pwsh, for native UI/Drawing tests. Persian PS files require UTF8 BOM.

Latest native mailbox proof: TEMP\office mailbox-bcec46aeb9ca47b28c9013963e8bb9e5. Local editor screenshots: TEMP\office-flow-ui-328414650b52467d9b95005b607a1549. Do not print credentials or full private profiles/logs.

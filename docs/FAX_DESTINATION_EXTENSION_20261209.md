# Fax destination extension — 2026-12-09

## Behavior

Automation fax composer and standalone Windows fax composer now take the main telephone number, optional destination keys (1–20 ASCII digits, star/hash), and a delay of 1–60 seconds (default5) after dialing. The gateway waits, sends 120ms DTMF tones with100ms gaps as8kHz mu-law audio over the existing modem path, then allows500ms routing time and starts the existing fax engine. Direct destinations retain the previous immediate behavior. This is a timed remote IVR route; human operator transfer and automatic prompt recognition are not implemented.

The full destination survives explicit retries. Audit metadata is bound before keypad waiting so an early disconnect remains attributable to the prepared attempt. No automatic redial is introduced. Existing line ownership, source hash, private gateway binding and result reconciliation remain.

## Compatibility and database

Migration2026_12_09_090000_add_destination_extension_to_fax_jobs adds nullable destination_extension and default5 extension_wait_seconds. Existing jobs stay direct. No existing data is changed/deleted. Rollback refuses when extension audit data exists. Tested on the dedicated SQL Server test database only; production migration has not run.

An optional supports_destination_extension claim field prevents old Windows clients from receiving jobs they cannot execute. Deploy server migration/code before using automation extension jobs; update Windows client toRC8.3. Standalone mode has the same fields. New fields require no Windows password or change to installed account credentials.

## Validation

SQL Server full suite607 tests/4388 assertions passed. Focused fax tests10/147 pass, including protocol capability negotiation, retry preservation, input rejection, permissions and existing transfer lifecycle. TypeScript/Vite passes. Native tone tests verify all12 DTMF frequency pairs, silence/gaps and command injection rejection. Native private G.711/T.30 gateway sent/received one page after the extension sequence. Dispatcher, line arbitration and actual Persian standalone composer tests passed. First gateway attempt used a removed old temp engine path; rerun used the verified RC8.2 engine. Initial tone fixture sorted hashtable energy incorrectly; explicit numeric energy sorting corrected the test, not the waveform.

RC8.3 installer lifecycle checks passed:fixed-path install/update, rollback, Programs/startup/uninstall registration and unchanged private passwords/pairing. Final rebuilt package SHA256:5CC8DE4E985D4F789F0CAB636E0058DBE111EB03FE3162D87B6450255409704B. Final payload matches the tested OutboundPbxControl.cs; embedded integrity verification passed. One direct-mode native run during concurrent package building failed T.30(result13/49); unchanged isolated rerun passed. This is recorded as a timing-sensitive integration limitation, not a proven modem defect or physical acceptance. No production deployment or real external fax-device test is claimed. Physical IVR compatibility and wait adjustment require owner acceptance.

## Next: unit email

Owner confirmed IMAP/SMTP. Scope is email send/receive, attachments, reply/all/forward, drafts/sent/trash, search and server-side deletion; excludes calendar/meetings. Mailbox reader/sender/deleter access policy is awaiting explicit owner selection. Never implement local hiding as successful deletion from the mail server. No real email has been sent/deleted and no mailbox credentials are stored.

## Changed paths

- Incoming-letter change is isolated in commit3bea2e7e:CorrespondenceController.php, Correspondence/Create.vue, CorrespondenceHttpTest.php and seven context documents.
- Fax server:FaxDispatchController.php, FaxDispatchService.php, FaxJob.php, Telephony/FaxDispatch.vue, new additive migration and FaxTest.php.
- Windows:OutboundPbxControl.cs, TelephonyLineRuntime.psm1, TelephonyFaxDispatch.psm1, TelephonyConnection.psm1, Invoke-TelephonyOperation.ps1; version metadata in Setup/Installer.cs and Launcher.cs; existing Install-Telephony-WithReport.ps1 selects RC8.3.
- Checks:Test-FaxDestinationExtension.ps1, Test-FaxGateway.ps1 and Test-FaxCompose.ps1. Existing dispatcher, line ownership and safe greeting-upgrade checks were also executed.

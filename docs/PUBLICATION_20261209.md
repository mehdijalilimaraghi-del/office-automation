# Publication — 2026-12-09

Owner explicitly authorized master/server publication. Source master:2c00ec2c758f47276901621c0f46cbcb704dc952; previous source22d893755262da7932a93c828935f196f53a2710 was an ancestor. Fast-forward only; checkout remains development and owner npm manifests/generated scanner files are preserved.

Existing development-PC deploy.ps1 built the exact origin/master source, using a temporary isolated worktree under the Codex worktree root. Composer production install, frontend install, TypeScript/Vite build, staging and artifact push succeeded. Server branch release-a65fa1c-build2 was read back at54e72db3be846104d871a4775048497fdc7c0a12, titled Deploy master 2c00ec2c758f. Dedicated artifact checkout is clean. Temporary build removed by the existing script. Prior SQL Server suite625 tests/4551 assertions passed for this application code.

Only new dependency:webklex/php-imap6.2.0; previous dependencies unchanged. User local npm modifications were excluded. Existing dependency advisory limitations remain described in UNIT_EMAIL_20261209.md; no automatic upgrade was performed.

Reviewed additive migrations:
- 2026_12_09_090000_add_destination_extension_to_fax_jobs:nullable destination_extension and default5 extension_wait_seconds; existing jobs remain direct-dial.
- 2026_12_09_120000_create_unit_email_tables:five new tables, no existing business records deleted. SQL Server NO ACTION relationships exercised in tests.

Deploy-20261209-OnServer.ps1 is pinned to source and artifact above. It verifies the local server Git ref/title. If release files are absent, it invokes the permanent deployment script to prepare them, tolerates only an exact approval refusal for these two migrations, validates actual prepared bytes against reviewed LF/CRLF hashes, preserves unrelated approval rows with backup and replaces only the two exact keys. It then invokes the existing permanent deployment script, retaining database backup/RESTORE VERIFYONLY, migration approval and IIS/login gates. Any unrelated error remains fatal.

Test-20261209Approvals.ps1 passed exact hashes, UTF8/UTF16 previous approval preservation, last-row-wins duplicate handling, idempotency and synthetic preparation/refusal cases. No production files or SQL touched by tests. Shared helper copy SHA256:A5AF9F58FEA70BCB5535A93403F41F07C902DA44F01D2AC666B78327813FA9AA.

Delivery folder remains the existing consolidated share. Copy Deploy-20261209-OnServer.ps1 to E:/Deploy/OfficeAutomation/Scripts and run there from elevated server PowerShell. It is an exact-release approval helper, not a replacement for Deploy-OfficeAutomation-Server.ps1. Remote elevated execution is unavailable in this development session. Artifact delivery is observed; actual server activation, backup validity and production migrations remain unobserved until server execution output arrives.

Application rollback can return IIS to its previously recorded release while preserving additive schema. Do not run destructive down migrations or restore a database over newer writes without a separately reviewed recovery action. Retain the verified backup produced by server activation.

Client:OfficeAutomation-Telephony-Setup-RC8.3.exe in the same folder, SHA2565CC8DE4E985D4F789F0CAB636E0058DBE111EB03FE3162D87B6450255409704B. Shared hash verified. Existing modem reports RC8.2; installation of RC8.3 is not performed by server artifact publication. Update client after server success and no active calls. Real fax remains pending availability; email requires a real IMAP/SMTP account and the existing scheduler.

Post-publication helper/tests and this handoff are operational metadata committed only on development; they do not change the pinned application source/artifact above.

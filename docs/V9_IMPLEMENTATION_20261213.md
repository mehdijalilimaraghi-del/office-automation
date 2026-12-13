# V9 production-readiness implementation — 2026-12-13

Implementation committed locally as26bf3156 (dependenciesd3f23606); production/owner acceptance and the dependency decision below remain explicit gates. No master/server deployment was performed. See V9_OPERATIONS_RUNBOOK.md and V9_SECURITY_REVIEW_20261213.md.

## Delivered

- Active-session invalidation preserving existing403 denials, secret non-flashing/non-trimming, nosniff/referrer headers and bounded authenticated diagnostics/live endpoints. Existing login/device/scanner/attachment and domain ACLs retain regression coverage; no role expansion or TLS bypass.
- office:readiness and settings-manager-only /system/health:PHP/extensions, valid stable encryption key, actual private/upload storage permissions/capacity, build/migrations/DB/cache, SQL certificate/secure-cookie warnings, scheduler/worker heartbeat/failure classes and backlog counts. No credentials/payloads/paths in diagnostics. Monitoring failure does not stop jobs.
- Best-effort durable scheduler/worker telemetry; minute heartbeat and Windows boot worker supervisor scripts with explicit PHP/release, retry/timeout/max-time policy. No task/service was installed by the agent. Upgrade/restart/rollback/backup/LAN/VPS procedures are documented.
- Source/caller/customer queries batched; bounded query-count regression. SQL Server composite indexes for customer-call lookup, source/target chronological calls and extension ownership, repeat/rollback tested without data loss. Existing scoped pagination, exact aggregates, large-file/streaming and background outbox contracts reused.
- Guarded local synthetic SQL Server backup/restore drill:source office_automation_test on this machine only; COPY_ONLY/CHECKSUM, VERIFYONLY, isolated random temporary restore, row counts, a real inserted synthetic marker and CHECKDB. Only the newly created target and its own source fixture are removed; backup retained. Production and arbitrary targets are refused.
- Retention report30..3650days is dry-run counts only; no destructive command/scheduled deletion. Financial records/sequences/audit/legal holds require explicit reviewed policy/backup/owner approval.
- Security scans and release documentation. Safe-range npm fixes removed all critical/high warnings while preserving owner manifest and Jalali lock changes/backups. Three moderate vue-tsc2/minimatch9 dev-tool warnings await explicit owner approval for the separately tested vue-tsc3.4.1 upgrade, as required by the owner's original major-version rule. Candidate Build/Audit0 passed; it was not silently applied. This is the only outstanding implementation decision, not an ordinary phase pause.

## Actual verification

- Full Laravel:796tests /5960assertions PASS;3m12s/128MB peak under512MB process-only limit.
- Eight inactive-user response regressions were identified and fixed by preserving403 with logout; related161tests/2127assertions PASS.
- Latest focused readiness/CRM/call-history:51tests/667assertions PASS.
- TypeScript/Vite PASS after safe-range security dependency changes. Browser15states PASS, no runtime exceptions/horizontal overflow, live panel/dismiss/task dialog/driver tabs/health. Isolated candidate vue-tsc3 Build/Audit0 PASS.
- Native SIP/RTP/Caller ID/CRM integration PASS; optional presence/failure isolation PASS. RC8.7 installer fixed-path install/update/failed-upgrade recovery/uninstall and password/pairing/startup-registration preservation PASS in a separate test hive/path.
- SQL recovery with one synthetic source user marker PASS:VERIFYONLY/CHECKDB/counts/marker; production_touched=false. Source fixture and temporary restore database cleaned; backup artifact retained.
- Composer audit0; current npm0critical/0high/3moderate pending the explicit major-toolchain decision. No security scan is called clean when it is not.
- Local development additive210000 index migration and three previously approved older prerequisites were applied only after localhost/machine/database identity checks and protected users/departments/documents/contacts/calls/fax-job counts. Development readiness now has no pending migrations and healthy=true; warnings remain for local upload limits and intentionally uninstalled runtime scheduler/worker. No Production migration or .env edit.

Evidence:%TEMP%/v89-complete-regression.log,v9-session-regression.log,v89-focused-final.log,v89-browser.log,v9-recovery-marker.log,v8-native-crm.log,v8-installer-tests.log,v9-local-readiness-final.json. Browser screenshots:office-intelligence-browser-TAUqbq. Real providers, physical line/fax/scanner/printing, cold boot without interactive login and deployed scheduler/worker/IIS health require actual owner acceptance after separately authorized publication.

Final verification: full796/5960 PASS, final integration suite26/180 PASS after decoded-response bounds hardening, project Build and independent HEAD-manifest npm ci/Build PASS. Final code remains on development; no major toolchain override or publication.

# V9 operations runbook

## Readiness and runtime identity

Run `php artisan office:readiness --json` using the exact PHP executable and active release directory, not the machine PATH default. On Windows deployment this is currently C:\PHP84\php.exe; verify the server script rather than assume. PHP>=8.4.1, pdo_sqlsrv, openssl, mbstring, fileinfo, curl, zip, gd and intl are checked. The authorized `/system/health` page checks the actual IIS PHP process; CLI success does not prove IIS extensions/temporary-directory permissions. Public `/up` is liveness only; detailed diagnostics require settings.manage and contain no connection credentials, keys, payloads or internal paths.

Use `--offline` for configuration-only checks and `--strict` to treat warnings as failed readiness. Connected reporting probes the default DB/cache and checks pending migration names without running migrations. Scheduler/worker timestamps and exception classes are redacted; monitoring failure is best-effort and must not stop business jobs. No automatic security configuration changes.

Production:APP_ENV=production, APP_DEBUG=false, durable unchanged APP_KEY, private storage ACL, appropriately restricted logs, HTTPS and secure cookies. LAN deployment can use an organization-trusted certificate; external VPS deployments also need a restricted reverse proxy/IIS firewall and real certificate/hostname. Do not expose SQL Server, modem SIP/event socket or diagnostic endpoints publicly. Configure proxy trust only for known infrastructure; do not blindly trust all forwarded addresses. Keep SQL TLS certificate validation and existing deployment approval/backup rules.

## Scheduler and queue

Existing tools/Scheduler/Register-OfficeAutomationScheduler.ps1 and Invoke-OfficeAutomationScheduler.ps1 remain the minute scheduler entry points. Run schedule:list and verify the actual scheduled task output after activation. New heartbeat is expected every minute; missing heartbeat warns after180seconds. Do not use a developer login session as production supervision.

For asynchronous queues, tools/Workers/Register-OfficeAutomationWorker.ps1 prepares an administrator-installed Windows SYSTEM boot task using a fixed explicit ApplicationPath/PhpPath/LogPath. It supports WhatIf and is not run by development tests. Invoke-OfficeAutomationWorker.ps1 restarts queue:work with sleep3/tries3/timeout60/max-time3600. Set connection retry_after greater than60, preferably90or more. The application/service account must have private storage/log/config access. On Linux/VPS use an equivalent restricted systemd/supervisor service for the exact release and PHP, Restart=always, queue:work --sleep=3 --tries=3 --timeout=60 --max-time=3600.

On upgrades: put workers into orderly retirement with queue:restart, stop/update the supervisor, activate only the approved release through the existing deployment script, point scheduler/worker at that active release, then restart and verify fresh heartbeat/queue receipts. Inspect failed_jobs before an explicit selected retry; never bulk replay uncertain SMTP/fax/tax/webhook outcomes. Queue and integration retries are distinct: integration_jobs are durable, permission/revision checked and do not replay uncertain non-idempotent sends. A crashed worker lease becomes unknown/manual review. Physical calls continue independently of optional CRM connectivity.

## Backup and recovery

Production activation still requires the existing SQL backup with CHECKSUM/RESTORE VERIFYONLY, exact migration commit/hash approvals, application/private-file backup, secure APP_KEY/certificate/key backup and a documented previous release. Never regenerate APP_KEY during deployment. A database backup alone does not include private attachments or signing keys. Store encrypted backups separately with restricted ACL and a tested retention plan.

`php artisan office:recovery-drill` defaults to dry run. `--execute` is hard-restricted to local/testing, localhost SQL Server on this machine and office_automation_test. It inserts a uniquely identified synthetic user, takes COPY_ONLY/CHECKSUM backup, verifies, restores into a random unused office_automation_test_restore_* database using the instance's own data/log directories, checks counts/marker/CHECKDB, drops only that newly created temporary restore database, then removes only its synthetic source fixture. Backup artifact remains for inspection. Run separately from other tests. It cannot restore production or accept an arbitrary restore target. This local drill is not production-backup acceptance.

Production rollback: pause incoming background work, preserve the current database/files, inspect whether new additive schema is compatible with the previous application, then switch to an explicitly approved previous release. Never automatically roll back migrations or replace a live database with an old backup: that can discard new data. A production database restore requires owner approval and an isolated rehearsal, defined restore point/data-loss window and post-restore consistency checks.

## Logging and retention

Use private daily application logs and bounded infrastructure log retention under the organization's policy. Do not write tokens, passwords, private bodies or provider responses into health/monitor logs. Monitor disk space, queue backlog, scheduler heartbeat, integration unknown/failed counts and SQL backup age/verification. Readiness is an operational signal, not proof of end-to-end availability.

`office:retention-report --days=365` returns counts only;30..3650days are allowed. There is deliberately no destructive retention command or scheduled deletion. Financial identities/sequences/invoices, audit evidence, open matters and legal holds are retained until an owner-approved policy and verified backup allow a separate reviewed action. The report's cutoff is not authorization to delete.

## Acceptance after approved deployment

Verify login/roles, correspondence preview/attachments, document ACL, reminders/scheduler, unit email, commercial/tax permissions, planning/HR/resource privacy and chat membership. Verify CRM call panel appears only for authorized customer+target users, task linking and history. On modem host install the matching RC8.7 package when approved, preserve pairing/PBX data, test cold boot without interactive login, server-offline cached operation, real caller ID/DTMF/two-way audio, hangup cleanup and fax. Real SMTP/SMS/OIDC/tax/fax acceptance requires the actual configured services; mocks and native loopback SIP do not prove external provider/line behavior.

# V9 production-readiness code map — 2026-12-13

Starting points verified: tests/TestCase.php enforces dedicated local SQL Server test identity; routes/console.php defines existing scheduler jobs; tools/Scheduler/Register-OfficeAutomationScheduler.ps1 and Invoke-OfficeAutomationScheduler.ps1 are the Windows scheduler entry points. tools/Deployment/Deploy-RC8-OnServer.ps1 and Deploy-20261209-OnServer.ps1 preserve the existing server activation/backup/migration-hash approval checks. Actual production deployment script lives on the server and is not assumed to be this checkout.

Security review: bootstrap/app.php middleware/rate limits, config/session.php, Core authorization/Audit, Documents DocumentPolicy/DocumentService/private inheritance, Email credentials, Sales tax credentials/outbox, Telephony agent pairing. Preserve existing authentication/permissions and require explicit authorization for sensitive policy changes. No real secrets or .env in test evidence.

Performance/reliability: source-scoped pagination and SQL Server indexes; exact inventory ledger/control locking; Operations/chat notice outboxes; V6 recurrence/reminders; existing email/tax retries. Query plans must be checked against synthetic local data, never production test writes. Queue/scheduler health needs durable heartbeat and failure details without sensitive payloads.

Operational work: reusable readiness command/report, bounded health endpoints, scheduler/worker setup and upgrade guidance, backup/restore verification in an isolated target, logging/monitoring, opt-in retention dry-run, disaster-recovery instructions. Never run destructive retention/restore, production migration, IIS switch, server restart or deployment as part of verification without separate authorization.

Owner's modem reboot failure remains a separate physical acceptance item; code/simulation does not prove a real phone line answers after power loss.

Verified completion paths:app/Support/Operations/{RuntimeHealth,Readiness,RecoveryDrill};app/Providers/OperationalReadinessServiceProvider;app/Modules/Intelligence/{Services/LiveCrmCalls,Http/Controllers/CrmCallsController};resources/js/Components/LiveCustomerCalls.vue;resources/js/Pages/System/Health.vue;tools/Workers;tests/Feature/System/OperationalReadinessTest.php. V8 agent changes are optional TelephonyPresence/Invoke-TelephonyOperation capability reports, not a call-engine rewrite.

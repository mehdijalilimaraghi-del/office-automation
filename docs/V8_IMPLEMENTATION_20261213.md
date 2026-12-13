# V8 implementation — 2026-12-13

Status: implementation complete on development; owner/production acceptance pending. V7 is committed as72123f4a. Code committed locally as26bf3156; dependency commitd3f23606. No push/master/server deployment was performed. Owner npm manifests and generated/private files were preserved.

## Implemented

- Source-authorized operational reports for tasks, correspondence, requests, sales/CRM and PBX; Tehran day boundaries, Persian chart grouping, exact Rial string aggregates, workflow bottlenecks, current resource summaries and bounded CSV with formula neutralization.
- Owner-scoped SLA policies, bounded scans/cursors, current-manager/approver rechecks, idempotent warning/escalation receipts, generic notification previews and terminal-state resolution. Durations are elapsed calendar minutes, not business-hour calendars.
- Transactional domain events and revision-pinned rules: notify authorized recipients, create next tasks from a frozen authorized template, or queue a configured integration. Existing WorkflowService remains authoritative for task-backed workflow progression. Eight-level chain bound, source-state/department/permission rechecks, idempotent run receipts and bounded retry history. Shared TaskTemplateService is reused by V6 recurrence.
- Encrypted owner-scoped providers/jobs. HTTPS webhook and JSON SMS driver enforce exact allowed hosts, pinned DNS/cURL, verified TLS, no redirects/proxy inheritance, bounded responses and special-address rejection. LAN destinations require explicit configuration. SMS uses explicitly configured field names/recipient/fixed text; provider acceptance is not handset delivery.
- Private-local-storage driver writes bounded event JSON to stable normalized UUID paths, verifies content/readback and refuses overwriting conflicting content. Public disks and arbitrary paths are rejected. Cloud remote storage is not implemented.
- Email driver reuses existing unit EmailAccess/EmailDraftService and one durable draft per job. Current mailbox permission is checked; sending/needs_review outcomes are unknown and never blindly resubmitted. No duplicate SMTP engine or mailbox credentials.
- Optional OpenID Connect discovery/code+PKCE S256 flow, one-time session state/nonce, RS256 JWT/JWKS validation with bounded rotation, issuer/audience/azp/time/subject checks and at_hash when present. Explicit encrypted subject→existing active user mappings; no email auto-linking, account creation or role provisioning. Local login remains. HTTPS callback required. Failures/logs do not expose tokens or response bodies.
- Optional CRM/PBX lookup reuses PhoneIdentityService normalization. Unique-at-capture customer links preserve history after phone changes or later duplicates; ambiguous new calls remain unlinked. Bounded backfill infers older unlinked calls from the current directory. Customer profile shows at most25 currently call-authorized records; CRM access grants no voicemail access. Existing filtered call links support record_id.
- Separate Persian RTL responsive reports, SLA, rules, integration and identity pages using existing layouts/components and font. Driver-specific forms, secret-preservation/clear behavior and paginated job status.

## Verified results

| Check | Actual result |
|---|---|
| Full Laravel checkpoint before the final CRM-history extension |784tests /5889assertions PASS;3m11s,124MB peak,512MB process-only limit|
| Latest Intelligence focused suite, including customer-profile HTTP rendering |21tests /152assertions PASS|
| Sales+Telephony+Intelligence regression before fixture correction |167cases completed with one test-only dynamic-route lookup error; other cases passed. Corrected fixture and reran Intelligence successfully; do not claim a green167-case rerun.|
| TypeScript + Vite after customer-history UI |PASS|
| Independent build using committed npm manifests before customer-history UI extension |PASS; owner package.json/lock were not changed|
| Browser after integration adapters |11desktop/mobile states PASS, no runtime exceptions or horizontal overflow; email/storage/SMS panel switching verified|
| Composer audit |0known advisories /0abandoned packages|
| Graphify local code refresh |9147nodes /21706edges /399communities|
| git diff --check |PASS|

Browser evidence:%TEMP%/v8-panels-check.log, synthetic pages/screenshots at office-intelligence-browser-nkqOoq. Full-suite evidence:%TEMP%/v8-full-tests-adapters.log. Latest HTTP evidence:%TEMP%/v8-crm-http-final.log. Browser fixtures and test databases contain synthetic data only. No real external provider delivery/login, SMTP/SMS account, physical phone/fax/scanner or production acceptance is claimed.

Initial full run hit the PHP CLI default128MB limit during an existing image fixture; only the test process limit was raised. An old Sales rollback fixture needed the new dependent intelligence schema torn down/rebuilt in dependency order; previous production migrations were not edited.

## Database and dependencies

New additive migrations:2026_12_13_190000_create_intelligence_automation and2026_12_13_200000_create_integration_drivers. Populated/configured rollback is refused. SQL Server identity-verified local development migration applied190000;200000 initially rolled back transactionally because the existing unit-email prerequisite had never been applied locally. Verified no partial integration tables survived. Applied existing additive2026_12_09_120000_create_unit_email_tables, then reran200000 successfully. Guard required local environment/sqlsrv/localhost/exactoffice_automation database/server-machine identity. Protected users/departments/documents counts were unchanged. No production migration or .env/TLS change.

Installed firebase/php-jwt7.3.0 without upgrading existing runtime packages. Updated Pint within its existing major to fix GHSA-x3fj-vxgr-g763. Specification/package references:[OpenID Connect Core](https://openid.net/specs/openid-connect-core-1_0.html),[PHP JWT](https://packagist.org/packages/firebase/php-jwt),[Pint advisory](https://github.com/laravel/pint/security/advisories/GHSA-x3fj-vxgr-g763).

## Completion and acceptance

The remaining live customer panel, optional agent CRM channel and exposed call→Task search/link UI/API are implemented. The panel automatically opens a minimal authorized customer card without navigating away from an unsaved form. General presence remains identity-free. Agent capability negotiation and failure isolation preserve old-server compatibility and standalone calls. Native FreeSWITCH loopback verifies the actual recipient-leg caller projection, internal-leg exclusion, caller identity/audio/history and spoof rejection. RC8.7 package6DB06FF970BA3E3B914DD308C0156393A8B833CE8EE1E0FF0FE103C23EDE1935 passed integrity/fixed-path install/update/uninstall/password/pairing preservation tests. Artifact:artifacts/telephony-4.0.0-rc.8.7/OfficeAutomation-Telephony-Setup-RC8.7.exe; never staged in Git.

Final full Laravel796/5960 PASS; browser15states PASS includes live customer panel/dismiss, task-link dialog, health mobile/desktop, driver switching. Latest focused51/667 PASS. V9 report and runbook document operational/security completion and the one pending major dev-tool decision. Real modem cold boot/line/fax, actual external services and approved server activation remain human acceptance gates. No master/server deployment ran.

## Changed files

- `.agents/skills/validated-development/references/v8-code-map.md`
- `.agents/skills/validated-development/references/v9-code-map.md`
- `AGENTS.md`
- `AI_CONTEXT.md`
- `ARCHITECTURE.md`
- `CURRENT_STATUS.md`
- `DEVELOPMENT.md`
- `PROJECT_CONTEXT.md`
- `ROADMAP.md`
- `app/Http/Controllers/Auth/AuthenticatedSessionController.php`
- `app/Http/Middleware/HandleInertiaRequests.php`
- `app/Modules/Intelligence/Contracts/DnsResolver.php`
- `app/Modules/Intelligence/Http/Controllers/IdentityController.php`
- `app/Modules/Intelligence/Http/Controllers/IntegrationsController.php`
- `app/Modules/Intelligence/Http/Controllers/PoliciesController.php`
- `app/Modules/Intelligence/Http/Controllers/ReportsController.php`
- `app/Modules/Intelligence/Models/AutomationEvent.php`
- `app/Modules/Intelligence/Models/AutomationRule.php`
- `app/Modules/Intelligence/Models/AutomationRun.php`
- `app/Modules/Intelligence/Models/CrmCallLink.php`
- `app/Modules/Intelligence/Models/IdentityLink.php`
- `app/Modules/Intelligence/Models/IntegrationJob.php`
- `app/Modules/Intelligence/Models/IntegrationProvider.php`
- `app/Modules/Intelligence/Models/IntelligenceSetting.php`
- `app/Modules/Intelligence/Models/SlaCase.php`
- `app/Modules/Intelligence/Models/SlaPolicy.php`
- `app/Modules/Intelligence/Providers/IntelligenceServiceProvider.php`
- `app/Modules/Intelligence/Services/AutomationEvents.php`
- `app/Modules/Intelligence/Services/AutomationRules.php`
- `app/Modules/Intelligence/Services/AutomationRunner.php`
- `app/Modules/Intelligence/Services/CrmCalls.php`
- `app/Modules/Intelligence/Services/EndpointPolicy.php`
- `app/Modules/Intelligence/Services/IntegrationDispatcher.php`
- `app/Modules/Intelligence/Services/IntegrationEmail.php`
- `app/Modules/Intelligence/Services/IntegrationGateway.php`
- `app/Modules/Intelligence/Services/IntegrationStorage.php`
- `app/Modules/Intelligence/Services/OperationalReports.php`
- `app/Modules/Intelligence/Services/OrganizationIdentity.php`
- `app/Modules/Intelligence/Services/SlaService.php`
- `app/Modules/Intelligence/Services/SourceCatalog.php`
- `app/Modules/Intelligence/Services/SystemDnsResolver.php`
- `app/Modules/Intelligence/routes.php`
- `app/Modules/Planning/Services/TaskPlanning.php`
- `app/Modules/Sales/Http/Controllers/SalesController.php`
- `app/Modules/Tasks/Services/TaskTemplateService.php`
- `app/Modules/Telephony/Http/Controllers/CallRecordController.php`
- `bootstrap/providers.php`
- `composer.json`
- `composer.lock`
- `database/migrations/2026_12_13_190000_create_intelligence_automation.php`
- `database/migrations/2026_12_13_200000_create_integration_drivers.php`
- `docs/V8_IMPLEMENTATION_20261213.md`
- `resources/js/Components/IntelligenceLayout.vue`
- `resources/js/Pages/Auth/Login.vue`
- `resources/js/Pages/Intelligence/Identity.vue`
- `resources/js/Pages/Intelligence/Integrations.vue`
- `resources/js/Pages/Intelligence/Reports.vue`
- `resources/js/Pages/Intelligence/Rules.vue`
- `resources/js/Pages/Intelligence/Sla.vue`
- `resources/js/Pages/Sales/CustomerShow.vue`
- `resources/js/Pages/Telephony/Calls.vue`
- `resources/js/Utils/navigation.ts`
- `resources/js/types/index.d.ts`
- `resources/js/types/intelligence.ts`
- `routes/console.php`
- `tests/Browser/check-intelligence-workspace.cjs`
- `tests/Browser/run-intelligence-workspace.cjs`
- `tests/Browser/sales-fixture-server.cjs`
- `tests/Feature/Modules/Intelligence/ReportsAndAutomationTest.php`
- `tests/Feature/Modules/Sales/SalesMigrationsTest.php`

Final verification: full796/5960 PASS, final integration suite26/180 PASS after decoded-response bounds hardening, project Build and independent HEAD-manifest npm ci/Build PASS. Final code remains on development; no major toolchain override or publication.

# V8 intelligence/integration code map — 2026-12-13

Preflight: verified Graphify AST nodes for ApprovalChainService, WorkflowService, AuditService and CallCompletionService; actual source paths inspected. Keep the existing Laravel/SQL Server/Vue stack and no new service dependency.

## Existing contracts

- Tasks: app/Modules/Tasks/Actions/ReviewTaskAction.php dispatches TaskApproved after completion; ChangeTaskStatusAction only cancels/cannot_continue. CreateTaskAction is the authoritative constructor. Recheck TaskPolicy, TaskAccessService and creator/template/assignee scope on every automatic creation.
- WorkflowService::advanceAfterTaskApproval already advances a task-backed workflow and hands off Documents. Do not duplicate or automatically approve an unapproved task/document. Generic document approval has no standalone state machine; integrate only existing verified approval events/contracts.
- CorrespondenceNumberingService sets registered_at/registered_by. CorrespondenceAccessService is the report/automation source ACL; no unrestricted query that leaks classified letters.
- Operations RequestService, RequestEffects and ApprovalChainService are the shared request approval/fulfillment contracts. Private HR fields and ChatMessage bodies never belong in operational dashboards or automation payloads.
- SalesAccess::{customers,pending,document} controls CRM/invoice visibility; SalesCalculator remains the integer-Rial calculator. Sales Customer references existing Core organizations/contacts.
- PBX: Telephony CallRecord/CallCompletionService, TelephonyAccessService and CallerDisplayService; normalize through Core ExternalParties PhoneIdentityService. Preserve V4 standalone behavior. CRM matching is optional, unique-only and independent of receipt/history idempotency.
- Notifications: ReminderDeliveryService::sendOnce and current notification UI; durable receipts/outbox, no false delivery claim. Scope recipients through the source ACL.
- Email: existing Unit IMAP/SMTP module and SmtpEmailSender/EmailAccess; scanner/printing: existing WindowsScanner/NAPS2 bridge; calendar: V6 authenticated ICS. Reuse these adapters rather than introducing competing features.

## V8 implementation constraints

Operational reports aggregate only source-authorized rows, with UTC storage/Tehran display and explicit date ranges. SLA policies use explicit source/status/basis/durations; escalation alerts authorized current managers/approvers and never silently approves work. Automation uses a durable event contract/outbox, idempotent per-rule execution, bounded retries/chains and auditable results; no arbitrary PHP/SQL or unrestricted user-supplied callback.

Integration driver settings default disabled, secrets encrypted and omitted from responses/logs. External send tests use synthetic local mocks; actual accounts/providers require separate acceptance. Optional identity integration must preserve current local login, explicit account linking and existing roles; never grant roles from untrusted claims. Production configuration changes/deploy remain separately authorized.

Tests: SQL event rollback/idempotence/ACL, current-manager revocation, retries/chain bounds, scoped aggregates, ambiguous CRM phone matches, adapter contract failures and RTL/mobile browser checks. Map is a verified starting point, not a completion claim.


Implemented paths: app/Modules/Intelligence/{Services,Http/Controllers,Models,Providers}; resources/js/Pages/Intelligence; shared Tasks/Services/TaskTemplateService reused by Planning recurrence. IntegrationGateway/Dispatcher revision-pin encrypted jobs; driver services IntegrationEmail/IntegrationStorage and HTTPS webhook/SMS use current ACLs. OrganizationIdentity/IdentityController provide optional code+PKCE existing-user links with firebase/php-jwt. Telephony CallRecordController adds authorized record_id filtering and optional CrmCalls customer projection. No Windows agent protocol changes. Tests: tests/Feature/Modules/Intelligence/ReportsAndAutomationTest.php and tests/Browser/run-intelligence-workspace.cjs. Graphify AST refresh9138nodes/21686edges; actual source paths remain authoritative.

Verified completion paths:app/Support/Operations/{RuntimeHealth,Readiness,RecoveryDrill};app/Providers/OperationalReadinessServiceProvider;app/Modules/Intelligence/{Services/LiveCrmCalls,Http/Controllers/CrmCallsController};resources/js/Components/LiveCustomerCalls.vue;resources/js/Pages/System/Health.vue;tools/Workers;tests/Feature/System/OperationalReadinessTest.php. V8 agent changes are optional TelephonyPresence/Invoke-TelephonyOperation capability reports, not a call-engine rewrite.

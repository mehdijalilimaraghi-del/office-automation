## Windows server package — 2026-12-14

For Windows server packaging start at docs/WINDOWS_SERVER_INSTALLER.md. Owner refused HTTPS; keep cookie warning and current server untouched. Preserve APP_KEY/storage/credentials, refuse foreign database/site adoption, require SQL/file backup verification before migration and never claim VM/IIS/SQL acceptance from native mocks. No master/release publication is authorized merely by building the installer.

## Activation runtime follow-up — 2026-12-14

Treat owner activation logs as confirmed: artifact5978a5e active,16 migrations completed, backup verified. Fix curl/gd/intl through the existing activation entry with a validated candidate and original ini backup; preserve environment/APP_KEY and cookie policy. Report local PS5.1 test success separately from pending server extension/readiness acceptance.

## Approved publication — 2026-12-14

The owner explicitly approved current master/server transfer on2026-12-14; do not ask for that same approval again. Preserve owner changes and fast-forward destination history only after review/QA. Keep server migration allowlist scoped to exact reviewed bytes and artifact commit; require backup verification through the existing script. Remote administrative access is not assumed, and artifact push must not be reported as verified activation.

## RC8.9 integrated maintenance — 2026-12-13

Do not deliver separate maintenance helpers. RC8.9 installer is allowed to wait through transient busy only for bounded independently verified same-engine/same-instance/zero-call state; stop requires matching ready ACK or strict fresh pre-answer configuration-pause cleanup evidence. Do not equate CleanupConfirmed on a user_cancelled report with configuration-pause evidence.

## RC8.8 single installer and startup recovery — 2026-12-13

Owner explicitly requires a SINGLE final EXE installer for Windows modem-host installation/update, with integrated recovery; never ask operators to run separate repair/setup PowerShell files. Preserve existing settings/passwords/history and safety guards. Show actual version and product identity/icon in application and installer. Actual cold boot without Windows sign-in must be manually verified; do not claim it from tests.

## V8–V9 implementation — 2026-12-13

Owner requires continuous V8→V9 execution without phase pauses. V8/V9 code and local automated gates are implemented; do not resume stale unfinished lists from historical logs. Owner explicitly approved vue-tsc2→3 on 2026-12-13; the limited upgrade to3.4.1 is applied and npm Audit0. This dependency decision is closed. Preserve owner npm/generated/private changes. Never mark real modem reboot/fax/email/SMS/OIDC/tax/server acceptance complete from mocks or loopback tests. No master/deploy permission is implied. Review docs/V8_IMPLEMENTATION_20261213.md and docs/V9_IMPLEMENTATION_20261213.md before publication.

## RC8.6 maintenance cleanup — 2026-12-12

Recovery helper uses official acknowledged maintenance for ready/zero-call state. After request failure, transient busy with zero calls is observed for at most8sec, never used to authorize stop; persistent busy/active calls/new instance refuse. Only acknowledged pause or strict proven clean blocked state permits normal stop. Red/green transition and timeout tests pass; no installer payload change. Actual owner execution pending. See the RC8.6 report.

Owned maintenance cleanup was wrongly reclassified as busy, clearing pause intent and blocking a clean receiver. Preserve ownership until confirmed cleanup; never relax active-call/line/apply guards. Red/green race test and native SIP/simulated-modem runtime pass. Pinned old-runtime recovery requires fresh blocked state, exact owned engine, zero calls and current-engine confirmed pre-answer pause; normal stop only. Actual modem-host installation remains pending. See docs/V4_RC86_MAINTENANCE_RACE_20261212.md.

## RC8.5 stale process identity — 2026-12-12

Follow-up: owner diagnostic proves Connection/sync-state.json contains516 zero bytes; profile and pairing JSON are valid. Targeted pinned Repair-ZeroSyncState restores only sync metadata from a matching applied profile, preserving exact backup/credentials/history and refusing active/racing state. Native recovery tests pass; actual owner recovery pending. Details in docs/V4_RC85_STALE_SESSION_20261212.md.

Owner diagnostic confirms stale engine PID reused by PowerShell, with no PBX engine. Ignore unrelated PID only when no engine exists; preserve strict ownership/active-call guards. Targeted pinned recovery archives stale session only after normal service stop and race checks; no profile/password reset. See docs/V4_RC85_STALE_SESSION_20261212.md for exact test limitations and delivery. Actual modem-host repair/install remains pending.

## Automatic offline telephony — 2026-12-12

For offline telephone startup preserve desktop-source=automation, last applied profile/passwords and private pairing. Do not gate incoming reception on HTTP connectivity or conceal a local LAN/engine error as server outage. Preserve active-call/idle-apply and caller-directory privacy guards. See docs/V4_RC84_OFFLINE_AUTOMATION_20261212.md.

## V5 implementation — 2026-12-12

V5 references are owner-approved:correction/cancellation/return. Use InvoiceReferenceService and consistent root locks; never edit a registered invoice in place or revive an accepted parent after later cancellation. Buyer/goods IDs and VAT rate are frozen; returns contain remaining quantities. Preserve permanent reference_accepted_at, request hashes and no-resend semantics; a late inquiry may not overwrite a newer claim. No C# runtime bridge, real send, V5 master or deploy authorization exists. See docs/V5_IMPLEMENTATION_20261212.md.

## V5 planning history — superseded by implementation above (2026-12-11)

Owner clarification:tax submission must be direct using official organization SDK/docs, not a paid intermediary. Official page23030/source2.0.32 inspected statically; see docs/TAX_DIRECT_INTEGRATION_REVIEW_20261211.md. No tax API call, real invoice or architecture change performed. Earlier provider-document requests below are superseded by this clarification.

Before frontend changes consult docs/UI_NAVIGATION_REVIEW_20261211.md and apply web-design-guidelines when available, preserving project RTL and Material conventions. Review code and actual browser separately; do not infer visual acceptance from source review or Build. Do not implement unsettled V5 commercial/tax policies.

## Publication handoff — 2026-12-09

Dec9 activation: do not reuse RC8 approval helper pinned to fea0d6c2. The reviewed new artifact is54e72db3 from source2c00ec2c; Deploy-20261209-OnServer.ps1 approves only its two reviewed migrations and calls the existing server deployment script. Never equate artifact push with successful activation.

## Unit email invariants — 2026-12-09

Start email work from .agents/skills/validated-development/references/email-code-map.md and docs/UNIT_EMAIL_20261209.md. Never use global mailbox EXPUNGE or a library move fallback that expunges unrelated messages. Preserve UIDVALIDITY checks, hidden/encrypted credentials and no-secret session flashing. Unknown SMTP submissions must remain durable and must not auto-resend. Unit delegates must still be active members; account administration alone is not mailbox-read authority. Use synthetic protocol fixtures for development; actual external sends/deletes require the user's explicit account operation. RC8.2 caller-ID report is unresolved:use fresh status collection without stopping calls, opening COM ports or changing accepted voice initialization.

## RC8.1 installer module-scope correction — 2026-12-08

Confirmed follow-up:the live service exception is an accepted configured greeting exceeding a hidden30-second playback limit; server/normalizer allow600. RC8.2 aligns initial/closed playback with that bounded contract. See docs/V4_RC82_GREETING_LIMIT_20261208.md for tests, safe failure-loop upgrade and actual acceptance boundary. Server follow-up:production approvals use artifactfea0d6c2, not source master22d89375; corrected helper/test are in tools/Deployment and publication evidence. Fresh evidence confirms RC8.2 and a new WAV access failure:forward-slash stage paths were not remapped from the original profile. Canonical path repair, including already-migrated state, is tested; targeted repair awaits live result. Server approval readback/reader diagnostics are pending; no migration/IIS success is claimed.

Owner RC8 install failed before service registration because PBX commands were only nested imports. Direct consumer dependencies and fresh-runspace/package checks are corrected in RC8.1; see [installer fix evidence](docs/V4_RC81_INSTALLER_FIX_20261208.md). Preserve service private data and original user state; no server or database change is needed for this installer-only fix. Actual modem-host installation/reboot acceptance remains separate.

## V4 active implementation — 2026-12-07

Latest implementation and evidence: [V4 completion checkpoint](docs/V4_COMPLETION_20261207.md). Domestic display, trusted internal names, Core phonebook responsibility/independent contacts, ephemeral presence and internal-only transfer are implemented in source. Pre-login service/installer source and RC8 candidate are implemented;605 SQL Server tests/4371 assertions, TypeScript/Vite and native/isolated lifecycle checks pass. Distinguish code verification from actual pre-login/physical acceptance; see the checkpoint for final package evidence. On2026-12-07 the owner explicitly authorized master/server publication of this verified RC8 increment. External-number forwarding remains excluded. Track publication/activation separately in docs/V4_RC8_PUBLICATION_20261207.md.

## Windows service startup requirement — 2026-12-06

Owner requires pre-login telephone startup. Do not enable Windows autologon, store Windows passwords, silently run the GUI as SYSTEM, or destroy CurrentUser DPAPI pairing. Preserve approved modem/audio behavior and private state; coordinate one receiver across service and desktop sessions. Keep reboot-before-login acceptance pending until actually tested.

## RC7.3 caller-reception compatibility restored — 2026-12-06

Owner sequential version A/B is material regression evidence. Do not dismiss it from one intermittent success in another run. RC7.3 initialization compatibility is current baseline; earlier class0-only mandate is superseded. Keep history delivery fixes while validating captured number and CDR together.

## Prompt history delivery and unresolved caller identity — 2026-12-06

Do not infer analog disconnect latency from CDR-end-to-upload delay. Keep delivery off GUI thread, single-operation guards and periodic retry. Do not reduce settings poll interval globally to hide delivery latency. Physical CID remains unconfirmed despite class0; compare exact decoder before changing parsing. Keep current disabled SIP REFER policy until owner approves a controlled implementation; do not silently enable profile-wide transfer.

## Interrupted-call history and display timezone — 2026-12-05

For missing-call reports compare CDR, durable JSON, exact .json.delivered.json receipts, server visibility and date/time filters separately. Do not broaden access to resolve display bugs. Keep malformed/empty voicemail from suppressing call facts without uploading invalid audio, deleting originals or loosening consent; never repair local display by rewriting historical UTC facts.

## Data-class caller identity capture — 2026-12-05

Preserve confirmed data-before-voice CID ordering for incoming identity-aware sessions. Never compensate for missing class8 CID by increasing ring delay or altering approved audio processing. Keep caller privacy and reversible settings; trace acquisition class without caller content. Historical7.3/7.5 reception source equality is verified.

## Caller-ID reception investigation — 2026-12-05

When real CID telemetry says record unseen, inspect acquisition rather than repeating display-only fixes. Desk-phone first-ring evidence does not justify simply extending answer delay. Diagnostic comparisons must preserve modem settings and never retain actual caller content.

## Caller name and number presentation — 2026-12-05

For caller display regressions, distinguish absent captured number from hidden numeric SIP URI. Preserve raw numbers, template name, withheld/ambiguous/expiry protections. Include privacy-safe CallerId counters in modem report; never expose private caller records or infer all calls have numbers from one sample.

## Bare-country caller matching and fair history delivery — 2026-12-05

Never fix caller matching by rewriting contacts or previously recorded raw call facts. Normalize equivalent country-code forms at lookup boundaries and retain ambiguity protection. Failed history must stay durable without starving unrelated later records; keep binding/ack/permissions and bounded attempts. Do not equate synthetic HTTP500 test with the actual production voicemail error. Use1/0 form booleans; never loosen explicit recording consent or directory expiry to mask clock skew.

## Clock skew and explicit voice-line release — 2026-12-05

For hours/hangup reports, verify actual modem date/time/timezone/applied revision and recent call timestamp before changing logic. Never claim analog line is released from silence or generic OK alone. Keep explicit on-hook and supported query telemetry separate from caller network-clearing acceptance. Preserve ATH and unsupported-query fallback, and reject cleanup success on verified still-off-hook state.

## RC7.2 installer failure diagnostics — 2026-12-05

For installer access failures, separate effective elevation, destination ACL and exact failing operation. Preserve first exception before rollback/finally cleanup; record secondary failures separately. Do not change filesystem security from a generic access-denied message. Owner real-machine rerun is still required despite passing independent probe.

## RC7 update preflight and graceful stop — 2026-12-03

When an upgrade refuses a running PBX, preserve the guard and distinguish this from UAC failure. Stop-TelephonyForUpdate must verify owned process/profile and no active calls, use graceful shutdown only and refuse unknown state. Do not silently stop the real modem engine or claim server health from a generic owner success message.

## Program Files installer and approved RC6 publication — 2026-12-03

Owner correction supersedes the per-user executable-location decision: Windows client installer must default to Program Files and allow folder selection. Preserve original Windows user data/DPAPI identity; elevation must not switch to another user account. Upgrade registered target in place; keep application registration/uninstall and user-login startup. Never claim real UAC or reboot acceptance from isolated temp-root tests.

## RC6 installation lifecycle implemented — 2026-12-03

The next-package requirements below are implemented in RC6 source: per-user fixed LocalAppData/Programs/OfficeAutomation/Telephony, HKCU Installed Apps/uninstall/startup, flat staged replacement with rollback, and recognized legacy cleanup. Keep private PBX/Connection/history under the original data root and Windows identity. Installer tests use isolated temp roots/registry keys; real restart and owner acceptance remain separate. Test actual LocalSipAudioEndpoint voicemail routing/hardware keys, because prior native-only fixtures hid a5-hop SIP limit. Do not claim CID or faster disconnect solved on the real line from synthetic tests alone.

## Windows telephony installation lifecycle

For the next modem-desktop update, implement the owner requirements: one stable standard installation path; Windows Installed Apps/Programs registration and uninstall; update the existing installation instead of accumulating Releases folders; retain extension credentials, encrypted pairing and runtime data; automatic Windows startup with single-instance protection. Existing RC5 does not implement this lifecycle. Do not equate its extraction/upgrade tests with acceptance of these new requirements, silently discard private data, or change the Windows identity used for DPAPI pairing.

## Shared handoff location

The owner consolidated project deliveries under `\\edarii\مدارک شرکت\OfficeAutomation`. Place future shared installers, helpers and reports inside that directory; reuse the existing relevant subfolder for follow-up checks instead of creating scattered sibling folders at the share root. Historical paths in earlier notes may predate the move.

## Explicit stop and resume

On the owner message «توقف», checkpoint current work and stop. Resume only on the owner explicit continuation instruction, including after the weekly allowance resets. The assistant cannot observe weekly allowance percentage; do not infer a stop or a resume from elapsed time.

## Weekly allowance checkpoint rule

The owner requests a stop when 5% of the weekly allowance remains. This percentage is not exposed to the assistant. When the owner reports the threshold reached, checkpoint the branch/commit, uncommitted work, validation and next step, then stop further development. Never promise automatic quota detection.

# AGENTS.md

## Project Role

You are working on a Persian-language internal company office automation system.

Act as a Senior Software Architect and Senior Laravel/Vue Developer.

The project must be developed incrementally. Before making a structural or architectural change, understand the existing implementation and preserve established decisions unless there is a clear technical reason to change them.

## Core Project Goals

* Product: a Persian-language internal office-automation platform.
* Implemented areas include Core/organization/settings, Projects, Tasks, Dashboard, Cartable, Documents, Notifications, Workflows, and Correspondence. Confirm the current code and roadmap before assuming any feature is complete.
* Continue extending the Modular Monolith; do not reduce the product scope to the original Projects/Tasks bootstrap.
* Initial deployment: company LAN.
* Future deployment may be VPS, hosting, or cloud.
* Do not introduce microservices.
* Target organization size: approximately 10–300 users.
* No accounting module in the initial system.

## Fixed Technology Stack

Backend:

* Laravel 12
* PHP 8.3+ minimum; current development environment uses PHP 8.5
* Microsoft SQL Server

Frontend:

* Vue 3
* TypeScript
* Inertia.js
* Vite
* Tailwind CSS 4
* shadcn-vue
* Reka UI
* Lucide icons
* Noto Sans

Infrastructure/future:

* Redis only when actually needed.
* Laravel Reverb/WebSockets only when actually needed.
* Storage abstraction should allow future S3-compatible storage.

## Language and UI

* All user-facing UI is Persian.
* UI direction is RTL.
* Technical identifiers remain English:

  * class names
  * method names
  * variable names
  * database table/column names
  * technical documentation
* Database dates/times use Gregorian DateTime values.
* Persian/Jalali formatting belongs to the presentation layer.
* Application timezone is configurable through environment configuration.
* Current timezone: Asia/Tehran.
* Localization must remain extensible for future languages.

* Product screens must provide clear Persian workflows, organized settings and visible save/error feedback. Do not leave diagnostic consent or vendor-specific prerequisites in normal user flows. Bundle the Persian desktop font and visually inspect the actual windows, including smaller-screen bounds.

## Architecture

Use a directory-based Modular Monolith.

Target structure:

```text
app/
├── Core/                 # identity, organization, permissions, settings, shared capabilities
├── Modules/
│   ├── Projects/
│   ├── Tasks/
│   ├── Dashboard/
│   ├── Cartable/
│   ├── Documents/
│   ├── Notifications/
│   ├── Workflows/
│   └── Correspondence/
└── Shared/               # intentionally small cross-cutting infrastructure/support
```

Rules:

1. Core owns identity and system-wide capabilities.
2. Projects owns project-specific business concepts.
3. Each business module owns its own business concepts. Current module directories are listed in the architecture tree; verify the repository before adding or moving modules.
4. Modules must not directly access another module's internal implementation.
5. Cross-module communication should use explicit contracts, application services, interfaces, or events when appropriate.
6. Avoid circular dependencies.
7. Keep Shared small and intentional; do not turn it into a dumping ground.
8. Do not add a third-party modularization package unless explicitly approved.
9. Introduce Domain/Application/Infrastructure/Presentation sublayers only when complexity justifies them.
10. Avoid premature overengineering.
11. Do not redesign the architecture without explaining the reason first.

## Current Business Model

Core entities:

* users
* departments
* roles
* permissions
* role_user
* permission_role
* settings

Projects:

* projects
* project_user

Tasks:

* tasks
* task_user
* task_comments
* task_attachments
* task_activities
* task_reports

Relationships:

* Department 1 -> many Users
* Department 1 -> many Departments through optional parent_id
* User many-to-many Role
* Role many-to-many Permission
* User creates/manages Projects
* Project many-to-many User as members
* Project 1 -> many Tasks
* User creates Tasks
* Task many-to-many User as assignees
* Task 1 -> many Comments
* Task 1 -> many Attachments
* Task 1 -> many Activities
* Task 1 -> many Reports

Business decisions:

* Users belong to a department and may have multiple roles.
* Departments support parent/child hierarchy.
* Roles and permissions are dynamic, not hard-coded.
* Initial roles: Administrator, Manager, Employee.
* Initial permission examples:

  * projects.view
  * projects.create
  * projects.edit
  * projects.delete
  * tasks.view
  * tasks.create
  * tasks.edit
  * tasks.delete
  * tasks.assign
  * tasks.complete
  * users.view
  * users.create
  * users.edit
  * users.delete
* A project has one manager and one creator and can have multiple members.
* A task belongs to one project.
* A task can have multiple assignees even if the first UI uses a single assignee.
* Task status and priority are application-controlled values initially.
* A general workflow engine is deferred.
* Comments represent discussion.
* Attachments represent secure file metadata.
* Activities represent system/task history and audit-oriented events.
* Reports represent completion/work reports.
* Attachment records use logical disk/path values.
* Storage implementation must remain replaceable.
* Deletion/soft-delete policy is decided per entity; do not introduce global soft deletes without justification.

## Security

Always consider:

* Authentication
* Backend authorization
* Permission checks on the server
* CSRF protection
* Request validation
* Secure password hashing
* Mass-assignment protection
* Secure file upload handling
* File type and size validation
* Safe generated filenames
* Path traversal prevention
* Authorization before file access/download
* Do not expose private attachment paths directly
* Do not trust frontend permission checks
* Do not put secrets in source control

## Development Workflow

Work incrementally.

Preferred sequence:

1. Inspect the existing implementation.
2. State the smallest necessary change.
3. Make only that change.
4. Run the relevant test/build/check.
5. Inspect the result.
6. Continue to the next small step.

Do not perform a large unrelated refactor while implementing a feature.

When troubleshooting:

* Find the root cause first.
* Change one thing at a time.
* Re-run the failing check.
* Do not hide errors or bypass tests merely to get a green result.

## Package Rules

* Do not install a package without a concrete reason.
* Prefer Laravel/Vue native functionality when sufficient.
* Before adding a dependency, check whether the existing stack already solves the problem.
* Do not replace established packages or libraries without a technical reason.
* Keep dependencies compatible with the fixed stack.

Current frontend UI choices:

* shadcn-vue
* Reka UI
* Lucide
* Noto Sans
* Tailwind CSS 4

## Database Rules

Database:

* Microsoft SQL Server
* Current database: office_automation
* Current development connection uses localhost and Windows authentication.

Rules:

* Do not switch the project back to SQLite.
* Do not delete migrations or database data to hide migration errors.
* Create intentional migrations for schema changes.
* Do not edit an already-applied migration to change database history without a specific controlled reason.
* Use database-appropriate types and constraints.
* Prefer explicit foreign keys and indexes where justified.
* Do not run destructive database commands without explicit approval.

## Laravel Rules

* Keep Laravel conventions where they fit the architecture.
* Use Form Requests for non-trivial validation.
* Use Policies/Gates/authorization services for backend authorization as appropriate.
* Keep controllers thin.
* Keep business rules out of Vue components.
* Do not put large business logic into routes.
* Use events for meaningful cross-module/domain notifications when appropriate.
* Do not introduce event-driven complexity where direct application services are clearer.

## Vue / Inertia Rules

* Use Vue 3 Composition API with `<script setup lang="ts">`.
* Keep TypeScript strict.
* Prefer reusable components for repeated UI patterns.
* Keep page components focused on page composition.
* Keep business rules on the backend.
* Use Inertia for server-driven page navigation and forms where appropriate.
* Do not introduce a client-side state-management library unless a real requirement emerges.
* Preserve accessibility.
* All user-facing forms must support Persian RTL properly.

## UI / UX

Before implementing a new workflow, agree on who uses it, what decisions they make, and which screens support those tasks. Separate browsing, registration, document details and administration when the tasks or roles differ. Use configured selections for controlled fields and define validation, empty, loading, error and success states. Check the workflow with representative user roles and RTL desktop and mobile layouts.


The UI should be:

* Persian
* RTL
* responsive
* accessible
* professional and suitable for business/office software
* consistent through shadcn-vue components and design tokens

Avoid:

* arbitrary inline styles when Tailwind/component styling is appropriate
* duplicated UI patterns
* hard-coded colors throughout components
* English text visible to users unless it is deliberately technical

## Testing and Verification

After relevant changes, use the smallest meaningful verification.

Examples:

```text
php artisan test
npx vue-tsc --noEmit
npm run build
```

Also use appropriate Laravel commands for migrations, configuration, routes, etc.

Rules:

* Do not claim a test passed unless it was actually run.
* If a command fails, report the actual failure and fix the root cause.
* Do not skip tests merely to continue development.

## Git and branch safety

Normal development takes place on `development`. A direct owner instruction such as «انتقال بده»، «منتشر کن» or «به سرور بفرست» authorizes publishing the latest reviewed and validated development changes to `master` and the server artifact branch, including the existing server activation procedure. Do not ask for a separate branch exception or repeat approval for that same release.

* Before any Git operation, inspect `git status --short` and `git branch --show-current`.
* Make development changes and commits on `development`. Explicit owner approval permits fast-forward publication to the release destinations.
* On a transfer request, verify the exact source commit and applicable test results, publish by fast-forward to `master`, build the production artifact using the existing deployment workflow, and publish the artifact to the server branch. Use isolated worktrees where needed and leave the development checkout and unrelated changes intact.
* Run the existing guarded activation procedure when server administrative access is available. Preserve database/file backups, migration hash approval, APP_KEY, credentials and IIS safety checks. If activation requires an operator, provide the exact server command and distinguish artifact publication from activation.
* Never bypass branch protection. Stop only for a concrete failed check, conflicting changes, non-fast-forward history, or unavailable required access.
* Never force-push, reset, clean, or discard user changes. Do not rewrite history.
* Do not switch branches to bypass this restriction. If the working tree is not on `development`, stop and report it.
* Keep commits focused and meaningful. Never include `.env`, credentials, tokens, private keys, generated secrets, or local machine files.
* Before committing, inspect the complete diff and confirm that only intended files changed.
* The user authorized Codex to push completed work automatically after validation. Push only after all applicable local checks pass, the diff is reviewed, and no secrets or unrelated changes are present. Release publication requires explicit owner approval. If any required check fails or cannot run, do not push.
* Do not force or bypass GitHub rules. The current branch protection state must be checked rather than assumed. Do not change repository/branch protection settings without explicit authorization.
* GitHub Actions validates commits after they reach GitHub; it does not retroactively gate a direct push. The pre-push validation gate is therefore the local Codex workflow.

## Codex execution protocol

For every implementation task:

1. Read this file and the relevant sections of `AI_CONTEXT.md`, `CURRENT_STATUS.md`, `ROADMAP.md`, `PROJECT_CONTEXT.md`, `ARCHITECTURE.md`, and `DEVELOPMENT.md`.
2. Inspect the current branch, working tree, relevant implementation, tests, and recent history before editing.
3. Make the smallest coherent change. Do not mix unrelated refactors.
4. Run the relevant focused tests, then the full Laravel test suite when feasible, plus `npm run build` (which includes `vue-tsc`). Run additional checks required by the change.
5. Inspect test output and the full Git diff. Never claim a check passed unless it actually ran and passed.
6. Update all six project context documents when implementation, architecture, behavior, test coverage, or project status changes.
7. Commit and push to `origin development` when the validation and review gates above are satisfied. On «انتقال بده» or an equivalent direct request, continue through the reviewed master and server artifact publication and guarded activation where access permits. Reuse valid checks for the exact unchanged commit. Never push a release with failing required checks.

For correspondence templates and printing, a successful PHP test or frontend build does not prove browser rendering or physical print correctness. Keep browser/print acceptance explicitly pending until it is actually verified.

## Project Phases

### Phase 0 — Architecture

* environment inspection
* Laravel installation
* project structure
* Modular Monolith boundaries
* initial database design
* localization/RTL architecture
* authentication/authorization architecture
* documentation

### Phase 1 — Bootstrap

* Laravel configuration
* Vue
* TypeScript
* Inertia
* Tailwind
* shadcn-vue
* Persian locale
* RTL
* base layout
* authentication
* SQL Server
* Git
* build/test

### Phase 2 — Core

* users
* departments
* roles
* permissions
* settings
* core authorization

### Phase 3 — Projects

### Phase 4 — Tasks

### Phase 5 — Dashboard

### Phase 6 — Stabilization

* security
* testing
* performance
* RTL/Persian review
* responsive UI
* production readiness

Do not skip directly to later phases unless explicitly instructed.

## Current Bootstrap State

Already established:

* Laravel 12.69.2
* PHP 8.5.10
* SQL Server connection works
* Database: office_automation
* Inertia Laravel installed
* Vue 3 installed
* TypeScript installed
* Vite configured
* Tailwind CSS 4 installed
* shadcn-vue initialized
* Reka UI selected
* Lucide selected
* Noto Sans selected
* Neutral selected as base color
* Persian locale configured
* Application timezone configured as Asia/Tehran
* Default Laravel migrations have been applied
* Inertia/Vue Welcome page works
* `vue-tsc --noEmit` passes
* `npm run build` passes

## Existing Compatibility Fix

The project initially had TypeScript 7.0.2, which was incompatible with the installed vue-tsc version.

TypeScript is now:

```text
typescript 5.9.3
```

The Inertia page resolver in `resources/js/app.ts` currently uses a type assertion around `resolvePageComponent` because of the resolver type mismatch detected by `vue-tsc`.

Do not change this workaround unless there is a demonstrated compatibility reason.

## Existing Configuration

`.env` includes:

```text
APP_LOCALE=fa
APP_FALLBACK_LOCALE=fa
APP_TIMEZONE=Asia/Tehran
```

`config/app.php` reads timezone using:

```php
env('APP_TIMEZONE', 'UTC')
```

Current session driver uses the database.

Current cache driver uses file storage.

Do not change these settings without a reason.

## Files to Respect

Before changing architecture or conventions, inspect:

* PROJECT_SPEC.md
* ARCHITECTURE.md
* DEVELOPMENT.md
* AGENTS.md

If these documents conflict with the actual implementation, inspect the current code and explain the conflict before making a broad change.

## Prohibited Behaviors

Do not:

* rewrite the project from scratch
* switch architecture without discussion
* install unnecessary packages
* create microservices
* delete migrations to solve errors
* delete user data to solve errors
* bypass authorization
* trust only frontend permission checks
* expose private files
* hard-code secrets
* make broad unrelated refactors
* claim commands were run when they were not
* silently change established technology choices
* create placeholder business functionality and present it as complete

## Communication Style

When working with the user:

* Respond in Persian.
* Be concise and practical.
* For implementation work, give one small step at a time when troubleshooting.
* Explain architectural decisions briefly.
* When a command must be run by the user, provide the exact command.
* Wait for the result before proceeding when the result determines the next step.

## Project graph workflow

The owner requires Graphify for ongoing work and before each subsequent version. Graphify is a user-level development tool, not an application dependency.

* Start relationship, caller, dependency and impact investigations with `graphify query "<symbols or question>" --budget 1200` or `graphify explain "<symbol>"` from the verified repository root. Read the returned source locations and relevant tests before editing.
* If no graph exists, run `powershell.exe -NoProfile -ExecutionPolicy Bypass -File scripts/Update-ProjectGraph.ps1`. Run it again after related changes so future queries use current code; `-Rebuild` requests cached structural extraction explicitly.
* Graph generation is local structural code analysis. Do not silently upload the codebase or switch to paid semantic extraction. Use `.graphifyignore` to exclude credentials, private data, dependencies and generated output.
* Keep `graphify-out/` local and outside Git. It is a navigation aid: missing symbols, dynamic Laravel routes/container bindings, Vue behavior and configuration still require targeted source inspection. Use `rg` when the graph is missing the needed relationship or to verify actual code; never claim complete dependency coverage from the graph alone.
* Continue using the version-specific code map for product decisions, authorization boundaries and acceptance requirements; Graphify supplements it.

RC8 deployment follow-up (2026-12-08): approval helper v3 fixes duplicate LF/CRLF rows overwriting each other in the server reader. It selects the actual prepared release hash from the reviewed whitelist, backs up the approval file and replaces only the two exact artifact/migration keys. UTF8/UTF16 duplicate-reader regression and idempotence tests passed. Server activation remains pending. Modem repair report confirms a newer ready receiver instance on COM3; older WAV access failure is historical.

## Incoming-letter attachments and next priorities — 2026-12-09

Incoming registration/edit now exposes the existing appendix controls and preserves appendix mode instead of forcing none. Original scans remain separate from accompanying documents; existing document authorization and storage apply. Correspondence HTTP regression:74 tests/1154 assertions pass; TypeScript/Vite build passes. Full-suite result is tracked in CURRENT_STATUS. Next:fax destination extensions, then unit email send/receive, including deletion on the mail server (not local-only hiding). No mail credentials have been requested or stored.

## Fax destination extension — 2026-12-09

See docs/FAX_DESTINATION_EXTENSION_20261209.md. Source supports optional destination keypad and bounded wait in automation and standalone composer; direct-number behavior is preserved. New additive migration is test-only until approved deployment. Unit email implementation and acceptance boundaries are recorded in docs/UNIT_EMAIL_20261209.md; the owner accepted manager/delegate access.

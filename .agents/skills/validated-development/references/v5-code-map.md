# V5 code map — 2026-12-12

Start with docs/V5_IMPLEMENTATION_20261212.md and V5_REFERENCED_INVOICES_20261212.md. Work on development only; preserve owner package.json/package-lock.json, scanner outputs and OCR scratch data. No V5 master/deploy/real-tax-send approval exists.

## Entry points

- Sales/routes.php -> SalesController, DocumentController, TaxSettingsController, TaxController, SalesReportController; middleware EnsureSalesAccess checks schema/read authority.
- Models:Customer/Activity/Opportunity/CatalogItem/SalesDocument/SalesEvent/SalesSetting/TaxProfile/TaxDispatch. Four migrations:2026_12_11_090000,100000,110000 and2026_12_12_090000.10 new tables; referenced-invoice fields and permanent acceptance timestamp are additive, rollback refuses populated business/fiscal history.
- SalesAccess:active configured unit manager/delegates, current-cycle approvers, selected fiscal readers. Customer CRM access is not implicitly granted by fiscal-read authority. External party records are reused.
- SalesDocumentService:exact-rial snapshots, generation-scoped approvals, quotation acceptance/order/invoice conversion, reference drafts and unsent-reference withdrawal. Shared Workflows/ApprovalChainService reuses actor/transition resolution.
- InvoiceReferenceService:subject/reference/root, frozen identity/anchored rows, remaining-quantity returns, cancellation restrictions, permanent replacement history, options and effective void/replacement display. Root-before-document lock order; TaxProfile precedes root in fiscal operations.
- TaxJose:RS256 x5c/sigT and RSA-OAEP-256/A256GCM. TaxApiClient:fixed official host, fresh nonce, no redirect/retry, issuer ownership preflight. TaxIdentifier:official SDK vectors. TaxInvoiceMapper:goods/services pattern1, subjects1/2/3/4, no buyer fields for references, minimal cancellation payload.
- TaxOutbox:persistent UID/TaxID/serial/payload hash before POST, unknown-result inquiry only, generation-safe completion under root lock, separate buyer status/permanent reference_accepted_at. PollTaxDispatches + routes/console.php schedule inquiries only; never scheduled invoice sends.
- TaxCredentialValidator + TaxSettingsController:PEM/DER normalization, matching time-valid RSA2048 key, exact password preservation, encrypted/hidden secrets and HTTPS-only uploads. TaxProfile settings shown in Sales/TaxSettings.vue.
- Activities reuse Tasks/CreateTaskAction/CreateTaskReminderAction; assigned tasks derive normal task read scope. Sales followups feed Sales/Index and Cartable without granting general tasks.create.

## UI

Shared navigation:Utils/navigation.ts -> AppNavigation.vue -> AuthenticatedLayout.vue. SalesLayout provides common tabs/focus states. Pages/Sales contains independent CRM, catalog, document, settings, reports and fiscal workspaces. InvoiceReferencePanel handles reference drafting/history/withdrawal; TaxDispatchCard separates registration/buyer/effective status; SalesDocumentPaper prints dates/reference identity and obsolete-record notices. DocumentForm preserves source identities and works without crypto.randomUUID over HTTP.

## Verification

Feature/Modules/Sales:SalesWorkflowTest, TaxSettingsTest, TaxOutboxTest, ReferencedInvoiceTest, SalesMigrationsTest. Unit:TaxProtocolTest, TaxIdentifierTest, SqlServerTestDatabaseGuardTest. Tests/TestCase + Support/SqlServerTestDatabase reject production/nonlocal/wrong database before RefreshDatabase; SQL tests sequential only.

npm run build; node tests/Frontend/navigation.test.cjs; node tests/Browser/run-sales-workspace.cjs. Browser runner captures synthetic guarded Sales pages, serves localhost, uses isolated Chromium and checks1440/900/390, frozen reference fields, dialogs, menu focus and HTTP-compatible row addition. Current final results belong in docs/V5_IMPLEMENTATION_20261212.md; do not repeat stale counts from earlier phases. Graphify code update follows finalized code.

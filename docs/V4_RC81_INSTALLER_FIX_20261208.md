# RC8.1 installer module-scope correction — 2026-12-08

## Evidence and root cause

Owner RC8 failure:Install-TelephonyService.ps1 line94 could not resolve Read-PbxLabState while selecting the saved SIP port. PbxLab was imported only inside TelephonyConfiguration's private module scope. Importing that module does not expose its private nested commands to the installer. Existing fixtures had preloaded PBX or skipped actual SCM installation and did not verify this fresh caller scope. The first new isolated reproduction failed to read the saved port; direct imports fix that path.

The same dependency flaw affected service-console contact with connection/local editor/accounts/history/fax commands and local-editor/fax background operations. Those consumers now import their used modules explicitly; the local editor resolves the existing Desktop error-message formatter through its actual loaded module. No -Global workaround, changed business policy, credential regeneration or broad re-export was added.

## Files and verification

- Install-TelephonyService.ps1:direct PbxLab import, supporting source and flat installed layouts.
- TelephonyServiceConsole.psm1:direct PBX/connection/history/local-settings/fax-dispatch imports.
- TelephonyLocalSettings.psm1 and TelephonyFaxDispatch.psm1:direct PBX/async-operation dependencies in their own scopes.
- Setup Installer/Launcher ProductVersion:4.0.0-rc.8.1; common installer helper targets OfficeAutomation-Telephony-Setup-RC8.1.exe.
- Test-ServiceModuleScopes.ps1:actual installer import block and saved SIP-port selection plus console/editor/fax command resolution in fresh isolated runspaces, both source and extracted package. Passed. No real service/firewall/registry operations.
- Service command arguments, installer child failure propagation, protected migration/password/token preservation, narrow mocked network-rule ownership, desktop maintenance/history worker, authenticated connection, fax-dispatch persistence tests passed.
- Service console normal/small RTL/Vazirmatn render passed. Local settings desktop render and fax compose controls/validation/success passed. The old fax mock needed moving into its real consumer scope after explicit imports; the AST visual fixture needed the source-root parameter instead of empty generated-script PSScriptRoot. These fixture corrections do not alter product behavior.
- Backend/Vue are unchanged; the605 SQL Server tests/4371 assertions and committed-lock TypeScript/Vite results belong to the preceding RC8 revision and were not claimed as newly rerun for this Windows-only fix.
- Final rebuilt package SHA256:582C966FBF20F17504588112D07053D05F778AA42DFC9312B476BD56E32E2A6A. Engine/DSP/media/caller-ID source and application server remain unchanged.
- Final RC8.1 isolated installer lifecycle result and delivery are recorded after completion below; do not infer actual Windows service installation from these fixtures.

## Recovery / acceptance

The failure occurred before SCM create/network-rule activation. Private migration may already have completed; keep ProgramData/OfficeAutomation/Telephony/Service and original LocalAppData state intact. Re-run the corrected installer with the same Windows account; do not delete settings, reset passwords or unpair. Migration is idempotent and preserves the existing state. Normal safety guards still refuse a live PBX/active call.

Use the existing consolidated share and Install-Telephony-WithReport.cmd after its helper has been updated to RC8.1. No server redeploy or database migration is required for this fix. Actual service creation, COM access and reboot-before-sign-in reception still need modem-host acceptance. The previous server activation helper remains pinned to source22d89375/artifactfea0d6c2; client-only RC8.1 does not change those identities.

## Final candidate evidence

Final RC8.1 embedded integrity and full isolated install/update/activation-failure rollback/uninstall lifecycle passed with exit0. Fixed-path replacement, unknown-extra-file preservation, original PBX configuration/password bytes and encrypted pairing/decryption survived. Source/package copies of the four corrected production scripts match, and packaged ProductVersion is4.0.0-rc.8.1. Fresh-runspace module checks also passed against the flat extracted payload. These checks do not register an actual SCM service and do not establish modem-host COM/reboot acceptance.

Graphify refreshed6707 nodes/15773 edges/340 communities. Shared delivery uses the existing consolidated folder; the common Install-Telephony-WithReport.ps1 selects RC8.1. Original RC8 artifact remains for traceability. No PHP/Vue/dependency/SQL/audio/media changes, master move or server deploy was performed for this fix.

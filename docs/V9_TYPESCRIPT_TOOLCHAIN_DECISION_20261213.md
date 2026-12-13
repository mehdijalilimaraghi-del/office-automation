# TypeScript toolchain security decision — 2026-12-13

Status: owner explicitly approved the limited vue-tsc major upgrade on 2026-12-13. Applied devDependencies.vue-tsc ^2.0.24 → ^3.4.1 (installed3.4.1) and its transitive lock entries. Laravel, Vue, TypeScript and Vite major versions are unchanged; no API/data/migration change.

Root cause: vue-tsc2 pulled @vue/language-core2/minimatch9 with three moderate development-tool audit findings. vue-tsc3 removes that minimatch chain. Actual project npm audit now reports zero vulnerabilities at every severity; TypeScript/Vite Build passes. No force upgrade or unsupported minimatch override was used.

Preservation: original working manifests were copied to the independent temp folder recorded in vue-tsc-approved-backup-path.txt. Owner allowScripts and Jalali0.4.2/root metadata choices remain in the working tree; only the approved vue-tsc change is staged. Exact staged manifests are independently tested by npm ci/Audit/Build, excluding owner changes.

Actual evidence: %TEMP%/v9-approved-vue-{install.log,audit.json,build.log,browser.log,full.log}; staged-manifest evidence v9-approved-vue-{ci.log,index-audit.json,index-build.log}. Browser test includes guarded SQL Server regression and15 desktop/mobile states. No server/master publication is part of this approval.

Final executed results: full Laravel796tests/5960assertions PASS (3m50s,128MB); focused26/180 PASS; browser15states PASS with zero runtime errors; project and exact staged-manifest npm ci/Audit0/TypeScript/Vite PASS. Owner settings/Jalali lock preservation assertions PASS. No remaining npm advisory at this scan.

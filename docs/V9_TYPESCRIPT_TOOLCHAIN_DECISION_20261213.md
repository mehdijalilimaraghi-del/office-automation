# TypeScript toolchain security decision — 2026-12-13

Current project:vue-tsc2.2.12 → @vue/language-core2.2.12 → minimatch9.0.9. After nonbreaking npm audit fixes, three moderate development-tool findings remain. No high/critical findings remain in the current project. Owner package.json is byte-for-byte preserved; owner Jalali lock version0.4.2 is preserved. Original files are separately backed up under the local temp path recorded in v9-owner-npm-backup-path.txt.

Candidate tested independently using committed npm manifests and current source:vue-tsc^3.4.1, remaining packages fixed only within their existing declared ranges. TypeScript+Vite build PASS; npm audit0vulnerabilities. No Laravel, Vue, TypeScript or Vite major change. The project itself has not received the vue-tsc major upgrade pending explicit owner approval under the owner's original major-dependency rule.

Proposed concrete change:only devDependencies.vue-tsc from^2.0.24 to^3.4.1, with its regenerated lock entries, preserving owner allowScripts/Jalali changes. Re-run project Build, navigation/browser tests and audit afterward. No API/data/migration change. Avoid force-upgrading all dependencies or overriding minimatch across an unsupported major.

Evidence:%TEMP%/v9-vue-tsc-candidate-{install,audit,build}.log. Authoritative findings:[globparts amplification](https://github.com/advisories/GHSA-g3hv-75wg-m249),[escape literal mismatch](https://github.com/advisories/GHSA-c859-jr93-m5j4).

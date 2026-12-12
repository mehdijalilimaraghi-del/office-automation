# RC8.4 — automatic offline operation (2026-12-12)

Owner requirement: retain automation mode after reboot/server outage, receive calls using the last applied local profile, retry server synchronization automatically, and resume synchronization without switching modes or interrupting an active call.

## Implementation

- A durable pairing is no longer treated as proof of server availability when deciding to interrupt an idle receiver for a pending configuration. Both service and legacy desktop require a successful synchronization in the current process plus a recent, non-future heartbeat without a connection failure/revocation. A heartbeat left over from an earlier process cannot trigger an idle receiver pause. Pending data and the applied profile remain local; background synchronization continues using the existing pairing.
- Incoming service sessions continue from the applied PBX profile and local audio; they do not call the automation server to start reception. Configuration changes retain the existing active-call and confirmed-idle safety checks. Extension passwords, private pairing, call facts and delivery receipts are not reset.
- Service startup reports automation mode before the PBX becomes ready. Local startup exceptions are retained using the existing redacted failure writer; the GUI distinguishes local LAN/engine readiness from an unavailable automation server.
- No backend, database, authorization, caller-ID initialization, audio DSP or server deployment change. Explicit revocation and expired caller-directory protections remain unchanged. Automatic operation requires a previously applied valid configuration and a usable local LAN/modem; it cannot repair duplicate IP addresses or an absent/corrupt profile.

## Verification

- Test-TelephonyConnection: PASS — simulated server failure retains pairing/applied revision; restored heartbeat reconnects without mode switching; stale/future heartbeat cannot trigger configuration interruption; existing protected storage/package-integrity/history-delivery checks pass.
- Test-TelephonyServiceRuntime: PASS — actual service session factory and local SIP engine with simulated modem, automation mode and no reachable automation server; two sequential calls, unchanged profile/extension credentials and source mode; safe maintenance/idle rearm and long greeting regressions.
- Test-ServiceFailureReport: PASS — original exception retained with secret redaction.
- Test-TelephonyServiceVisual: PASS — normal/small RTL management window, bundled font, no real service changed.

These are local/simulated checks. The owner's reported post-reboot “waiting for network” has not been reproduced on the actual modem host in this session. A real reboot with the server unavailable, followed by server recovery during a call, remains an acceptance check; do not claim that physical acceptance or installation has occurred.

## Delivery

RC8.4 installer uses the existing Program Files upgrade/Windows service lifecycle. Build/integrity: PASS. Final isolated installer lifecycle: PASS (fixed-path install/update, rollback, private data/DPAPI/password preservation, Programs/startup registration, uninstall retaining private data). Service data migration and child-action error propagation tests also PASS. PowerShell syntax and scoped git diff --check PASS.

Final installer ProductVersion: `4.0.0-rc.8.4`.
SHA256: `177F5101FB10402BC55EBE80AC64E086A238F56045A7B86B12C6A4160956C4FC`.
Shared filename: `OfficeAutomation-Telephony-Setup-RC8.4.exe` in the existing `OfficeAutomation/OfficeAutomation-Telephony-V4-RC3-20261201` delivery folder.

The shared report launcher previously selected RC8.2 explicitly. Its maintained source now targets RC8.4; the original shared PS1 is retained as `Install-Telephony-WithReport.pre-RC8.4.ps1`. The executable and helper are hash-checked after transfer. No installer is executed on the modem host by this delivery.

Changed implementation files: TelephonyConnection.psm1, Start-TelephonyServiceWorker.ps1, TelephonyDesktop.psm1, TelephonyServiceConsole.psm1; Setup/Installer.cs and Setup/Launcher.cs only update informational version. Changed tests: Test-TelephonyConnection.ps1 and Test-TelephonyServiceRuntime.ps1. Updated existing report launcher: Install-Telephony-WithReport.ps1 (the CMD wrapper is unchanged). Updated all seven root context documents and the V4 code map; Graphify updated locally. Backend/SQL Server tests and frontend Build were not rerun for this Windows-only increment; their unrelated V5 validation remains separate. No master merge or deployment was performed for this increment.

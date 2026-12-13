# RC8.8: integrated installation and startup recovery

Owner evidence: Service Control Manager7031/7023 recorded943 restarts at60-second recovery intervals. Automatic start/recovery were already occurring. The protected service error identifies ConvertFrom-Json at TelephonyConnection.Read-TelephonySyncState line53; malformed sync-state.json terminated the worker. StartMode=Unknown in a restricted WMI view does not prove a disabled start configuration.

## Final design

- One self-contained EXE performs install/update/recovery. No separate operator repair scripts, CMD or PowerShell commands are required. The setup extracts/verifies its new payload before preparing the existing service, so an obsolete installed setup script cannot block the fix.
- Read bounded1MB shared snapshots; retry sharing/lock errors only, at most250ms. Reject malformed/empty/zero/null/array/scalar/revision-invalid state. Preserve exact failed bytes in one hash-addressed private backup per snapshot, then return safe metadata. Never invent pending configuration, credentials or a successful contact timestamp. Restore applied revision only from the current device/server-bound profile.
- Durable temporary writes use WriteThrough/Flush(true), followed by atomic replacement. This reduces power-loss exposure; it does not replace physical disk/UPS reliability.
- Setup repairs failed sync metadata before maintenance, can allow the existing service to recover normally, and then uses the existing confirmed-idle pause path. Active calls are not killed, ownership/image/ACL checks are retained, and indeterminate cleanup refuses replacement. Initial legacy migration and existing service migration handle corrupt metadata too.
- Keep chosen Program Files/custom directory, Programs/uninstall registration, passwords, DPAPI pairing and history. Own AppUserModelID and executable icon are assigned to the runtime window; installer and runtime show4.0.0-rc.8.8 with RTL-safe version text. Reception remains a Windows service running before sign-in; the UI is separate.

## Verification

- Reproduced the exact invalid-JSON failure before the fix; corruption tests pass afterward, including exact deduplicated backups, correct/wrong device binding, missing fields, revocation retention and a real transient exclusive writer lock.
- Actual installer recovery function tested with real synthetic DPAPI binding: malformed metadata restored, repeated setup idempotent, profile/credentials unchanged.
- Existing and initial service-data migration tests pass; original user files and extension passwords retained.
- Service-action subprocess tests pass with Unicode/spaces and controlled failures; verified staged preparation bypasses a deliberately broken old installer.
- Native headless runtime: first attempt failed audio_transmit_timing_failed while other packaging/tests ran. An isolated retry passed two real SIP calls/offline cached-profile reception, rearm and guarded maintenance with a simulated modem/pinned DSP. This is not a physical line or cold-boot test.
- UI rendering verifies bundled Vazirmatn/RTL, normal/small sizes, product icon, actual release version and actual OS AppUserModelID. Screenshots retained in local temp.
- Final EXE build/integrity/install/update/rollback/uninstall results and artifact SHA256 are recorded below after the package gate completes.

No Laravel/Vue/database source changed; no production/server service or IIS/migration was touched. User npm/Jalali/allowScripts and generated/private files remain outside this commit. Actual modem-host installation, reboot without signing in, and incoming-call acceptance remain owner checks after delivery.

Final package gate PASS: exact EXE verified; fixed-path install/update/controlled failure rollback/Programs/startup/uninstall and private-data preservation passed. SHA256: 450FE7A303DF8BAE84B8FD535C77ADF9BF409EF9C360BD862B1028F8A672163E. Single delivery: \\edarii\مدارک شرکت\OfficeAutomation\OfficeAutomation-Telephony-Setup.exe. No repair wrapper was delivered. Graphify local AST update:9248nodes/22054edges/395communities. Native runtime retry passed; no physical cold-boot acceptance claimed.

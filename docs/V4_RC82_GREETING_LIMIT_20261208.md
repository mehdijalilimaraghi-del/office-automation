# RC8.2 greeting duration compatibility — 2026-12-08

## Confirmed cause

The owner diagnostic at06:11Z captured InvalidDataException from TelephonyServiceRuntime Start-TelephonyServiceSession line30:Configured greeting exceeds the bounded duration. Failure instance matched current service-status,COM3/receiver_started=true. The failure was during ModemGreetingBridge construction, before live receiver startup, not proven SQL/network/modem malfunction.

WavePromptValidator and Normalize-Prompt accept up to600 seconds, but ModemGreetingBridge passed30 seconds to GreetingPrompt for both initial and closed-hours messages. An accepted configured file could therefore crash every receiver start. The bridge now uses GreetingPrompt.MaximumConfiguredSeconds=600 for both roles. GreetingPrompt validates1..600 to retain a bounded allocation and avoid overflow. Codec, level, echo processing, DTMF, caller-ID ordering and existing audio files are unchanged; no truncation or re-upload is needed.

## Changes and evidence

- GreetingPrompt.cs:bounded shared maximum; ModemGreetingBridge.cs:consistent initial/closed roles.
- ModemGreetingBridge.Tests.cs:31-second accepted prompt, actual initial/closed constructor, inclusive600-second bound,600-seconds-plus-one-sample rejection, existing mid-message DTMF, audio, cancellation and authenticated control tests passed.
- Test-TelephonyServiceRuntime adds31-second initial and closed prompts to the actual service factory with a simulated no-ring modem. Two prior native SIP conversations, safe idle/maintenance/resume and the previously failing factory passed. A legacy ten-second lab shutdown wait emitted a timeout without force kill; this does not change call/assertion results or prove physical acceptance.
- RC8.2 ProductVersion4.0.0-rc.8.2; rebuilt/embedded-verified installer SHA256A60DE93F4EA9CA7146A889B5432EEB2C9DB23876CD62570D3409CB349DCE7E4B.
- Fresh isolated module-scope checks passed against the final extracted payload. Full final installer lifecycle result is recorded after completion. No PHP/Vue/dependency/SQL migration changes; preceding605/4371 and Vue build evidence is not claimed as newly rerun for this Windows-only change.

## Upgrade from the observed failure loop

The RC8.1 maintenance loop may not acknowledge a pause once its receiver constructor has failed. Existing common Install-Telephony-WithReport.ps1 therefore invokes the external Stop-TelephonyForUpdate.ps1 compatibility preparation only for installed RC8.1 with the exact captured greeting error. Preparation requires original Windows owner, no management-window mutex, a fresh matching status/error instance and known owned PBX state with zero calls. It uses the public Get-TelephonyPbxStatus API, refuses active/unknown/stale states, stops the failed Windows service and verifies normal worker engine cleanup. It does not kill/shutdown an orphan PBX. Tests cover active-call refusal, idle stop and stale-failure refusal without real service changes. Preparation failure prevents installer launch.

After an actual successful RC8.2 installation is verified by ProductVersion and installer exit0, the wrapper starts the existing stopped service again. Credentials, pairing, private recordings/settings and configured files are retained. The wrapper/source remains in the same shared folder; no new folders or server redeploy are needed. Real installation/long-message playback and reboot-before-sign-in remain modem-host acceptance.

## Final candidate result

Final RC8.2 isolated install/update/activation-failure rollback/uninstall lifecycle passed. Original configuration/password bytes, encrypted pairing/decryption and unknown extra state were preserved. Current greeting source and diagnostic worker match the extracted final payload. Shared executable and helper hashes are verified after copy. Run Install-Telephony-WithReport.cmd with Administrator rights after closing the management window/finishing calls so the compatibility preflight can inspect the service-owned engine and prepare the failed service before the normal graphical installer. The actual modem-host update/playback result remains owner acceptance; no real service or server change was performed from this workstation.

Graphify refreshed6728 nodes/15798 edges/355 communities. Source changes are development-only; no new master/server publication is needed for this client repair. Existing owner package manifests/lock and generated scanner/OCR files remain excluded.

Owner now confirms client installation finished and failure is after opening the application; do not keep assuming pre-install failure. Await a fresh CollectOnly report containing installed ProductVersion, actual service image, current GreetingPrompt/ModemGreetingBridge/worker hashes and status/failure timestamps/instances. The existing diagnostic CMD now explicitly forwards CollectOnly through elevation and never patches/stops/restarts; installed versions beyondRC8.1 force read-only mode. Last shared failure is still the earlier06:11 report and is not evidence that the final RC8.2 code failed.

## Confirmed RC8.2 post-install WAV access failure

Fresh owner report07:14Z proves installed version4.0.0-rc.8.2 and matching service image under Program Files. The new UnauthorizedAccessException is in the four-argument greeting constructor, with a forward-slash WAV path redacted in the message; it is not the former duration exception. Producer PbxLab line484 stores stage-audio paths with forward slashes, while Convert-TelephonyServicePaths matched only backslash-root prefixes. Initial greeting paths used native separators; closed/stage paths could remain under the original user profile. The regression fixture reproduced that exact slash-form path remaining unmapped before the fix.

Conversion now canonicalizes drive-rooted strings and known source roots before ordinal boundary-safe comparison. Existing service.json no longer skips path repair: only active lab-state/sync-state pointers are repaired, with original protected backups and atomic replacement. History/original source trees/pairing data are not rewritten. Test-TelephonyServiceData now passes fresh migration and already-migrated repair, idempotency, password/token/original-byte preservation, pending CDR recovery and read access on copied WAV using a service SID distinct from the user. No ACL broadening was introduced.

Repair-ServiceAudioPaths.cmd/ps1 uses the existing share, original Windows identity, fixed protected service root, captured WAV access failure, exact hashed repair module and existing configuration. It does not remigrate from scratch, reset credentials, stop service/calls or grant access to the user's profile. It repairs private configuration and waits for existing recovery; it may start an already stopped service. It writes service-audio-path-repair.json for actual readiness/error evidence. Syntax and migration tests pass; actual modem-host result is pending. This targeted repair does not require reinstalling RC8.2 or redeploying server code.

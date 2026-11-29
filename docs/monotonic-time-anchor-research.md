# Simplest Monotonic Time Anchor for Flutter Scanners

## Question

What is the smallest defensible implementation for OF-04 that derives scanner capture timestamps from a server UTC anchor and monotonic elapsed time, ignores device wall-clock changes, avoids suspicious-scan or quarantine workflows, and has explicit restart/reboot behavior?

## Decision

Use a **process-scoped trusted-time anchor backed by each platform's continuous monotonic clock**:

- Android reads `SystemClock.elapsedRealtime()`.
- iOS reads `mach_continuous_time()` and converts its ticks to milliseconds.
- Flutter accesses the one integer-returning native method through a small platform channel.
- An online activation or scanner-session validation response supplies `server_time_utc` and an opaque `time_anchor_id`.
- At receipt, the app records the server UTC value and current native monotonic value in memory.
- Each capture computes `captured_at_utc = server_time_utc + (current_monotonic_ms - anchor_monotonic_ms)`.
- The device wall clock is not consulted for capture time, drift checks, warning flags, quarantine, or rejection.

The anchor is deliberately **not restored as a live anchor after a cold process start**. App suspension/resume is safe while the process and anchor remain alive. If the operating system kills the app process, or if the device reboots, the restored scanner session may synchronize already committed scans but must obtain a new online anchor before accepting another scan.

This is the simplest cross-platform policy because it gives process restart and device reboot the same safe recovery action. It does not need Android boot-count handling, an iOS boot-session identifier, wall-clock comparison, or confidence states.

## Why these clocks

Android documents that the wall clock can jump when changed by the user or network. It recommends `elapsedRealtime()` for general-purpose interval timing because it is monotonic, measured since boot, and continues through deep sleep. `uptimeMillis()` is unsuitable here because it stops during deep sleep ([Android `SystemClock`](https://developer.android.com/reference/android/os/SystemClock)).

Apple documents `mach_continuous_time()` as a monotonic tick counter that continues while the system sleeps. By contrast, `mach_absolute_time()` does not advance during sleep, so it is not the right attendance clock when a phone may sleep between activation and capture ([Apple `mach_continuous_time`](https://developer.apple.com/documentation/kernel/1646199-mach_continuous_time), [Apple `mach_absolute_time`](https://developer.apple.com/documentation/driverkit/mach_absolute_time)).

Dart's `Stopwatch` measures elapsed ticks on a running object, but its public contract exposes no persistent epoch or device-reboot identity. It is useful for in-process durations but does not provide the explicit Android/iOS deep-sleep semantics needed for this policy ([Dart `Stopwatch`](https://api.dart.dev/dart-core/Stopwatch-class.html)). Flutter officially supports calling these small native APIs through platform channels ([Flutter platform channels](https://docs.flutter.dev/platform-integration/platform-channels)).

## Restart and reboot boundary

| Transition | Anchor state | New capture | Existing committed scans |
|---|---|---|---|
| Foreground to background and back, process retained | Available | Allowed | Unchanged |
| App process killed or force-stopped, device not rebooted | Unavailable after cold launch | Block until online reactivation | Retained and syncable |
| Device reboot | Unavailable after cold launch | Block until online reactivation | Retained and syncable |

Android exposes a documented `BOOT_COUNT` from API level 24, so a more elaborate Android implementation could preserve an anchor across process death and invalidate it only on reboot ([Android `Settings.Global.BOOT_COUNT`](https://developer.android.com/reference/android/provider/Settings.Global#BOOT_COUNT)). There is no equally simple documented iOS boot-session identifier in the reviewed public APIs. Cross-process anchor restoration would therefore create platform-specific behavior or additional heuristics without improving the settled requirement. It is intentionally excluded.

## Minimal contract and evidence

### Activation or online validation response

Return only:

- `server_time_utc`: server-generated UTC instant;
- `time_anchor_id`: opaque identifier bound to the scanner session and issued instant.

The client records in memory:

- `server_time_utc`;
- `anchor_monotonic_ms` sampled when the response is accepted;
- `time_anchor_id`.

### Each locally committed scan

Keep the existing `scanned_at` field, but populate it with the derived UTC value. Add only:

- `time_anchor_id`;
- `elapsed_ms_since_anchor`.

The sync payload sends the same two evidence fields. The backend resolves the opaque anchor to its scanner session and server-issued UTC, verifies that elapsed time is non-negative, and persists the evidence with the raw scan. No wall-clock reading, drift value, suspicion flag, confidence level, or quarantine status is needed.

The opaque anchor may be implemented as either a small immutable server record or a signed/encrypted server token. The implementation ticket should choose the option that best matches existing Laravel conventions after version-specific documentation review; the behavior is the same.

## Fit with the current scanner

The current capture path in `Application/lib/features/scanner/presentation/scanner_controller.dart` calls `DateTime.now()` through `_nowFactory`, uses that value for local scan-window matching, and writes it as `OfflineScan.scannedAt`. The new time source should replace that single capture-time dependency so both window selection and persisted `scanned_at` use the derived trusted UTC value.

`ScannerSessionSnapshot` currently restores a scanner token and event windows after app closure. It should continue to restore those values, but must not make `canCaptureScans` true until a fresh process has obtained an online time anchor. This does not affect recovery or synchronization of scans already committed to SQLite.

## iOS privacy requirement

Apple classifies system-boot-time access as a required-reason API category. The app must add `NSPrivacyAccessedAPICategorySystemBootTime` to `PrivacyInfo.xcprivacy` with the applicable approved reason. Apple's `8FFB.1` reason expressly covers using boot time to calculate absolute timestamps for events occurring in the app and permits those absolute timestamps to be sent off-device ([Apple required-reason API types](https://developer.apple.com/documentation/bundleresources/app-privacy-configuration/nsprivacyaccessedapitypes/nsprivacyaccessedapitype), [Apple privacy-manifest guidance](https://developer.apple.com/documentation/bundleresources/describing-use-of-required-reason-api)).

## Verification targets for implementation

1. Changing the device date/time does not change the derived capture timestamp.
2. Time continues correctly across device sleep while the app process remains alive.
3. Background/resume with the same process can still capture.
4. A cold app restart restores pending scans but blocks new capture until online reactivation.
5. A device reboot has the same safe behavior as a cold process restart.
6. After reactivation, new scans use a new anchor while older scans retain their original anchor evidence.
7. The backend rejects an unknown anchor or a negative elapsed duration but introduces no suspicion/quarantine workflow.

## Sources

- [Dart `Stopwatch`](https://api.dart.dev/dart-core/Stopwatch-class.html)
- [Flutter platform channels](https://docs.flutter.dev/platform-integration/platform-channels)
- [Android `SystemClock`](https://developer.android.com/reference/android/os/SystemClock)
- [Android `Settings.Global.BOOT_COUNT`](https://developer.android.com/reference/android/provider/Settings.Global#BOOT_COUNT)
- [Apple `mach_continuous_time`](https://developer.apple.com/documentation/kernel/1646199-mach_continuous_time)
- [Apple `mach_absolute_time`](https://developer.apple.com/documentation/driverkit/mach_absolute_time)
- [Apple required-reason API types](https://developer.apple.com/documentation/bundleresources/app-privacy-configuration/nsprivacyaccessedapitypes/nsprivacyaccessedapitype)
- [Apple privacy-manifest guidance](https://developer.apple.com/documentation/bundleresources/describing-use-of-required-reason-api)

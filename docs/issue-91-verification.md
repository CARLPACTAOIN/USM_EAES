# Issue #91 integrated outline-defense verification

Verification ran on 2026-11-26 (Asia/Manila) against `51c1bbe` and the organization analytics fix. The [approved acceptance matrix], [parent specification], and [issue #91] govern the verification. The [progress audit](../PRD_PROGRESS_AUDIT.md) summarizes PRD status for the [Wayfinder map].

## Laravel and PostgreSQL

Disposable PostgreSQL 16 databases were used for fresh `php artisan migrate --seed --no-interaction`, the `phpunit.pgsql.xml` concurrency suite, and targeted HTTP and database feature tests. The seeded evaluation cutover scenario in `EventAnalyticsPageTest` reinstates the legacy schema and fields against populated fixtures before applying the retirement migration. It checks attendance identities and timestamps, raw scan keys and timestamps, ratings, and comments after migration. The concurrency suite used two independent Laravel processes and verified one raw scan and one Pending QR Link for the competing writes.

The first PostgreSQL feature run exposed a 500 in the organization analytics dashboard. `OrganizationAnalyticsService` queried `organization_memberships.academic_year` after the schema had switched to `school_year_id`. The broader rerun also found that a valid School Year label was compared with a UUID column. The service now applies the membership constraint whenever it resolves a stored School Year, directs labels and UUIDs to their respective columns, and returns an empty membership result for unresolved explicit years when School Year data exists. The dashboard, Gawad API, and School Year analytics checks passed on PostgreSQL after the fixes.

Focused SQLite verification passed 86 tests and 679 assertions. The PostgreSQL analytics run passed 21 tests and 236 assertions. A follow-up test with active and inactive memberships also passed eight assertions covering UUID and label parity and an unknown year. The separate PostgreSQL contention suite passed one test and three assertions.

The PostgreSQL scanner and venue workflow run passed 67 tests and 507 assertions. Laravel test storage was isolated after concurrent test runs collided on fixture files. The permit immutability test now uses a savepoint for its deliberately rejected SQL update, then confirms that the immutable row remains readable and the permit certificate downloads. The updated permit and hierarchy test files passed 14 tests and 110 assertions on SQLite. The final full Laravel suite passed 506 tests and 3,546 assertions with its own test storage.

`flutter analyze --no-pub` passed. The three focused Flutter scanner test files passed 48 tests, and the full Flutter suite passed 76 tests.

## Acceptance scenarios

| Items | Evidence |
| --- | --- |
| OF-02 and OF-03, PRD Epics 4–6 and §§5–7 | The web and API evaluation tests exercise the approved form and compare attendance before and after submission. `EventAnalyticsPageTest`, `EventAnalyticsCacheTest`, `OrganizationAnalyticsTest`, and the export scenarios in `WebPortalTest` cover scoped comments, aggregate API/PDF/XLSX results, and deterministic reporting without an AI service. The seeded retirement migration preserves source evidence. [Evaluation and AI cutover][#85] |
| OF-04, PRD §3.4 | The activation and validation endpoints issue a session-bound anchor and the scanner controller persists derived UTC and elapsed evidence with each scan. Issue #87 recorded Android 16 wall-clock change, suspend/resume, cold restart, reboot, reactivation, and sync. The 2026-11-30 Android-only approval removes the iOS runtime result from this release. [Trusted time issue][#87] · [Android runtime record](issue-87-verification.md) |
| OF-05, OF-06, and OF-10, PRD §§3.3–3.4, Epic 3, and §5.1 | `AttendanceSyncConcurrencyTest` sent two devices’ uploads in reverse capture order through the HTTP endpoint and ran the database queue worker after each batch. Attendance moved from 09:00–11:00 to 08:00–12:00 for one student, scope, day, and session. Replay added no receipt, job, or attendance row. `ScannerAccessReconciliationTest` covers scoped visibility of receipts and processing, the 72-hour grace, routine closure, security revocation and one audited lost-device incident. Prior Android verification records an injected SQLite insert failure, force-stop recovery, and replay after a lost reply. [Recovery issue][#88] · [Recovery record](issue-88-verification.md) · [Scanner Access issue][#89] |
| OF-09, PRD Epic 2 | `ProposalWorkflowTest`, `VenueConfirmationTest`, `ParticipantWorkflowGateTest`, and `DigitalPermitGateTest` cover submissions, successor templates and retained bindings, exact-venue Custodian eligibility and reassignment, exceptions, replacement venue approval, preserved approvals and Approval Trail, permit supersession and reissue, and scanner lock and unlock. [Venue Custodian issue][#86] |
| Development/test cleanup, PRD Features 2.1–2.5 | The [cleanup record](issue-90-cleanup.md) inventories one deleted dummy Workflow Run and its five tasks and records a rolled-back local PostgreSQL submission-to-permit probe. A read-only PostgreSQL recheck found zero rows for the removed run and its tasks, the retained parent event in `submitted` status, and the published successor with one active rule and a Venue Custodian step. The legacy version has no active applicability rule. [Cleanup issue][#90] |

## Platform outcomes

- **Android passed.** An isolated Android 16 emulator and a debug harness exercised the production Flutter HTTP, controller, native clock, and SQLite paths against an HTTP Laravel development server backed by disposable PostgreSQL. The harness used a scoped test account token and the real assignment activation, validation, and hydration endpoints. A SQLite trigger forced an insert to fail, with no capture confirmation or row. A confirmed offline capture then committed. With the app backgrounded and the display asleep, the wall clock advanced 10,979 seconds. Capture resumed in the same process and the timestamps advanced 178,270 milliseconds from the same anchor. After force-stop and cold launch, the reopened SQLite database contained both original scan keys, timestamps and anchor identifiers. The abandoned `syncing` row recovered to `pending`, and the `failed` row remained available for retry. Both rows survived a full emulator reboot. The scanner blocked new captures until online reactivation, retried the original keys after the harness dropped the first successful server reply, and confirmed both rows. PostgreSQL contained two distinct anchored raw scans. The database queue worker finished `ResolveAttendanceJob` and produced one attendance identity.
- **iOS.** The working copy has a `mach_continuous_time` channel and declares the system boot-time reason in the Runner privacy manifest. **Out of scope for this release and untested** under the 2026-11-30 [Android-only approval](../PRD_PROGRESS_AUDIT.md#off-prd--deviations). The Windows host has no Xcode, iOS simulator, or macOS-backed iOS runner. No iOS runtime or packaging result was obtained. Any future iOS release must first run the same native wall-clock, suspension, restart, reactivation, and sync scenarios on a macOS-backed target.

[approved acceptance matrix]: https://github.com/CARLPACTAOIN/USM_EAES/issues/83#issuecomment-7095354440
[parent specification]: https://github.com/CARLPACTAOIN/USM_EAES/issues/92
[issue #91]: https://github.com/CARLPACTAOIN/USM_EAES/issues/91
[Wayfinder map]: https://github.com/CARLPACTAOIN/USM_EAES/issues/77
[#85]: https://github.com/CARLPACTAOIN/USM_EAES/issues/85#issuecomment-7100275712
[#86]: https://github.com/CARLPACTAOIN/USM_EAES/issues/86
[#87]: https://github.com/CARLPACTAOIN/USM_EAES/issues/87
[#88]: https://github.com/CARLPACTAOIN/USM_EAES/issues/88
[#89]: https://github.com/CARLPACTAOIN/USM_EAES/issues/89
[#90]: https://github.com/CARLPACTAOIN/USM_EAES/issues/90#issuecomment-7153290206

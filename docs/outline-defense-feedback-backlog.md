# Outline Defense Feedback Backlog

**Captured:** October 26, 2026  
**Last decision update:** October 27, 2026  
**Status:** Tentative discussion backlog — not yet approved as PRD or implementation changes  
**Purpose:** Organize the panel's feedback so each concern can be clarified, decided, implemented, and verified one at a time.

## How to Use This File

For every item, complete the following sequence:

1. Confirm what the panel meant and whether the adviser requires the change.
2. Decide whether to accept, revise, or reject the recommendation.
3. If accepted, reconcile it with `PRD_V1.md` before changing the system.
4. Identify the affected manuscript sections, diagrams, code, and tests.
5. Implement and verify the change before marking the item resolved.

### Status Legend

- **For decision** — needs discussion with the adviser or panel before implementation.
- **Decision recorded** — the proponent has selected a direction for outline revision, but adviser or panel confirmation and implementation authorization remain pending.
- **Confirmed for outline revision** — the proponent has confirmed the decision for use in the revised manuscript; PRD and implementation changes remain separately controlled.
- **Needs clarification** — the expected workflow or requirement is still ambiguous.
- **Recommended** — there is a technically preferred direction, but it is not yet approved.
- **Documentation revision** — primarily affects the manuscript or diagrams.
- **Implementation and testing** — requires code and test changes after approval.
- **Resolved** — decision, implementation, documentation, and evidence are complete.

## Decision Summary

| ID | Feedback area | Current position | Suggested next action | Status |
|---|---|---|---|---|
| OF-01 | Duplicate names in QR identification | Identity must not depend on name + program | Confirm the actual physical-ID QR payload and adopt a unique identifier rule | Recommended |
| OF-02 | Optional evaluation vs attendance validity | Confirmed: attendance and evaluation will be treated as independent facts | Revise the outline, seek adviser/panel acknowledgement, and defer implementation | Confirmed for outline revision |
| OF-03 | Remove AI | Confirmed: remove all AI-dependent features while retaining deterministic analytics and reports | Revise the outline, seek adviser/panel acknowledgement, and defer implementation | Confirmed for outline revision |
| OF-04 | Scanner time manipulation | Device wall-clock timestamps can be manipulated | Design trusted-time anchoring plus monotonic elapsed-time checks | Recommended |
| OF-05 | Multi-scanner, out-of-order sync | EILO already makes upload order irrelevant after all scans arrive | Add reconciliation visibility; avoid making all processing wait indefinitely | Recommended |
| OF-06 | Device cannot sync | Unsynced records remain on that device only | Define recovery, escalation, and sync-grace procedures | Needs clarification |
| OF-07 | Deployment specs, diagram, and fallback | Repository has deployment hardening, but manuscript coverage is not confirmed | Ask adviser whether full deployment documentation is required | For decision |
| OF-08 | Confusing use case diagram | Current diagrams still combine some actors with distinct roles | Redraw by subsystem and preserve separate actors | Documentation revision |
| OF-09 | Venue approval workflow | External venue confirmation and internal approval tasks are easy to confuse | Define one explicit first-release workflow and boundary | Needs clarification |
| OF-10 | App crash and retained data | Committed SQLite scans survive normal app restart; some loss cases remain | Run crash/restart and interrupted-sync tests | Implementation and testing |
| OF-11 | Chapter 1 is too long | Feedback is nonspecific | Request marked sections or perform a purpose-based content audit | For decision |

## Recommended Tackling Order

1. **Scope decisions:** OF-02 evaluation gate, OF-03 AI removal, and OF-07 deployment requirement.
2. **Identity and attendance integrity:** OF-01 QR identity, OF-04 trusted time, OF-05 multi-scanner reconciliation, OF-06 failed sync, and OF-10 crash retention.
3. **Workflow clarity:** OF-09 venue approval.
4. **Manuscript cleanup:** OF-08 use case diagrams and OF-11 Chapter 1.

The scope decisions come first because they can change the manuscript, database meaning, UI, tests, deployment needs, and several diagrams.

---

## OF-01 — Duplicate Names in the Same Program

### Panel concern

The current explanation implies that the QR code contains the student's name and program. Two students can have the same full name and program, even if the case is rare. How will the system distinguish them?

### Current system and PRD position

PRD §3.1 hydrates a `student_id` and `qr_code_value` alongside the name and program. The backend stores `users.qr_code_value` as unique and resolves scans using that value. Therefore, name and program should be display information, not the student's identity key.

### Preliminary assessment

The panel's concern is correct if the QR payload is literally only `name + program`. Rarity is not an acceptable uniqueness guarantee. The system should use a stable unique value such as the institutional student ID or an opaque random identifier. Name, program, and other personal information should not be used as the lookup key and ideally should not be embedded in a system-generated QR because they expose personal data.

If the QR comes from an existing physical ID, the system should register the complete raw QR value to exactly one account and reject or manually review any attempted duplicate registration.

### Proposed direction

- Treat `qr_code_value` as an opaque, unique identifier.
- Resolve it to the canonical user UUID on the backend or hydrated local roster.
- Display name and program only after the unique lookup succeeds.
- Enforce one QR value to one active person record.
- Provide a controlled correction process for replaced IDs or duplicate registrations.

### Questions to decide

- What does the university's physical ID QR actually encode?
- Is the student ID number guaranteed unique and stable by the institution?
- Will EAES only register existing ID QRs, or will it also generate its own QRs?
- What is the authorized process when a student replaces an ID?

### Acceptance evidence if approved

- Two students with the same name and program can both register different unique QRs.
- A QR already assigned to one account cannot silently be assigned to another.
- Scanner matching never uses name + program as the canonical identity.
- Documentation explains that visible student details are not the QR's uniqueness mechanism.

---

## OF-02 — Evaluation Must Not Determine Whether Attendance Is Valid

### Panel concern

It is unfair to invalidate a student's attendance merely because the student did not answer an optional evaluation. Evaluation is reportedly optional under the current institutional policy.

### Current system and PRD position

This directly conflicts with **Epic 5: Student Evaluation Portal & Gate Enforcement**. The current implementation initially marks resolved attendance as invalid and sets it to valid after evaluation submission. The progress audit also records this gate as implemented.

### Preliminary assessment

If evaluation is institutionally optional, attendance and evaluation completion should be independent facts:

- Attendance validity should depend on valid scans, participant eligibility, event/session rules, and authorized corrections.
- Evaluation completion should be tracked separately as `submitted` or `not submitted`.
- The system may encourage evaluation through reminders or a separate completion indicator, but it should not erase or invalidate genuine attendance.

This is not a small wording change. It changes business rules, analytics, exports, messages, tests, and the meaning of the `valid` field. It requires an explicit PRD revision before implementation.

### Proposed direction

Remove the mandatory evaluation gate. Preserve evaluation as an optional post-event feature and report its response rate separately from attendance validity.

### Confirmed decision — October 27, 2026

**Decision:** Accept OF-02 with revision for the outline paper.

- Attendance will be determined independently from evaluation submission.
- Evaluation will remain optional and will be tracked as a separate post-event response status.
- Failure to submit an evaluation will not invalidate or remove an otherwise legitimate attendance record.
- Organizers will not be allowed to reintroduce the gate by marking evaluation as required for individual events unless a later institution-wide policy explicitly changes this decision.
- Attendance reporting will distinguish accepted attendance evidence, session completion (`complete` or `partial`), punctuality, and evaluation response instead of combining them under one evaluation-dependent validity measure.

**Decision authority:** Confirmed by the proponent for outline revision on October 27, 2026. Adviser or panel acknowledgement remains pending.

**Implementation status:** Not authorized. No changes will be made to `PRD_V1.md`, `PRD_PROGRESS_AUDIT.md`, the database, application behavior, analytics, exports, or tests at this stage.

**Still to clarify before implementation:** The institution must define the conditions for credited or complete attendance, including whether both time-in and time-out are required, how required sessions are handled, and how late or left-early records are classified.

### Questions to decide

- Can the adviser or OSA confirm in writing that evaluation is optional?
- Does the adviser or panel confirm that organizers cannot make evaluation a condition for attendance credit on individual events?
- What exact conditions will make attendance valid after the gate is removed?
- Should existing records currently marked invalid solely for missing evaluations be migrated?

### Acceptance evidence if approved

- A qualified attendance record becomes valid without an evaluation.
- Submitting or skipping an evaluation does not change attendance facts.
- Evaluation response rate is reported separately.
- Portal copy, exports, analytics, API responses, tests, PRD Epic 5, and the progress audit use the revised rule consistently.

---

## OF-03 — Remove AI Features

### Panel concern

AI introduces reliability, privacy, cost, and deployment risks. It may be unnecessary for the capstone's core purpose and may complicate the requested deployment.

### Current system and PRD position

PRD §6 specifies AI sentiment analysis and an NLP analytics assistant. The backend currently contains Gemini/Ollama abstractions, sentiment jobs, AI insight endpoints and interfaces, configuration, UI, and tests.

### Preliminary assessment

Removing AI is a defensible scope reduction. Attendance capture, event approval, evaluations, reports, and deterministic analytics do not require an LLM. Removal would reduce external-service dependency, privacy review, unpredictable output, quota failures, secret management, and deployment configuration.

However, this is a formal scope change rather than a cleanup. We must define whether "remove AI" means:

1. remove only the conversational analytics assistant;
2. remove both the assistant and AI sentiment analysis; or
3. hide the features for deployment but retain dormant code.

The cleanest option is full removal from the documented product and active code while retaining ordinary evaluation summaries and response statistics.

### Confirmed decision — October 27, 2026

**Decision:** Accept OF-03 and remove AI completely from the revised system scope.

- Remove both AI-based sentiment analysis and the conversational or NLP analytics assistant.
- Do not replace AI sentiment classification with another automated sentiment model or external AI service.
- Retain deterministic analytics and reports, including attendance counts and rates, evaluation response rates, Likert averages and distributions, demographic breakdowns, event comparisons, and PDF/Excel exports.
- Retain evaluation comments as ordinary protected feedback data, but do not send them to an AI provider or assign automated sentiment labels.
- Remove AI-specific claims, objectives, research discussion, diagrams, workflows, test cases, screenshots, deployment requirements, provider configuration, API-key requirements, and fallback-provider claims from the revised scope where applicable.
- The deployed system must not require Gemini, Ollama, another LLM, or an AI API key to operate.

**Decision rationale:** AI is not necessary for the system's core attendance, evaluation, approval, reporting, or deployment functions. Removing it reduces manuscript scope, privacy exposure, external-service dependency, configuration burden, cost uncertainty, reliability concerns, and deployment complexity.

**Decision authority:** Confirmed by the proponent for outline revision on October 27, 2026. Adviser or panel acknowledgement remains pending.

**Implementation status:** Not authorized. No changes will be made to `PRD_V1.md`, `PRD_PROGRESS_AUDIT.md`, application code, database fields, configuration, deployment files, or tests at this stage.

**Known PRD deviation:** This decision conflicts with PRD §1.3's AI objective, §5.3's sentiment-processing lifecycle dependency, §6's Embedded AI Engine Specification, Epic 6.1's sentiment trends, and the `evaluations.sentiment` fields in §7. These sections must be revised together before implementation.

### Follow-up matters before implementation

- Identify every manuscript objective, claim, diagram, methodology section, test case, and screenshot that currently depends on AI.
- Decide how existing `sentiment` and `sentiment_score` database values or fields will be handled during a later migration.
- Confirm whether raw evaluation comments remain visible in authorized reports or only in restricted event-level views.
- Verify that all required reports remain complete using deterministic statistics only.

### Acceptance evidence if approved

- PRD §6 and manuscript claims are revised or removed.
- AI routes, jobs, services, UI, scheduler hooks, environment variables, and deployment checks are removed or safely migrated.
- Core reports continue to work without any AI provider or API key.
- Evaluation comments remain protected and are not sent to third parties.

---

## OF-04 — Time and Date Manipulation on Scanner Devices

### Panel concern

The panel suggested using a monotonic clock on mobile so scanner operators cannot manipulate attendance by changing the device date or time.

### Current system and PRD position

The Flutter scanner currently records `DateTime.now()` and sends that captured timestamp during synchronization. The backend checks whether the timestamp falls within the authorized scan window, but an offline device's wall clock can still be changed before capture.

### Preliminary assessment

A monotonic clock is useful but is not a complete timestamp source. It measures elapsed time and does not know the actual calendar date or time. A process-level stopwatch may also reset when the app or device restarts.

A stronger approach is to combine:

- a server-issued UTC time anchor obtained during scanner activation or the last successful online contact;
- the device's monotonic elapsed time since that anchor;
- the device wall-clock value for comparison;
- a recorded clock-drift or clock-change flag; and
- backend review rules for suspicious offline timestamps.

When online, the server can compare receipt time, claimed capture time, and expected offset. When offline, the app can estimate time from the trusted anchor plus monotonic elapsed duration. After reboot or loss of the anchor, the app should not pretend the time is tamper-proof; it should mark confidence appropriately and require reconnection or later review based on the approved policy.

### Questions to decide

- Must scanning continue after a device reboot while offline?
- What clock drift is acceptable before warning or blocking capture?
- Should suspicious scans be rejected, quarantined for review, or accepted with an audit flag?
- Which platform-backed monotonic API will be used on Android/iOS?

### Acceptance evidence if approved

- Changing the wall clock during an active scanner session is detected.
- Legitimate offline scans retain a defensible event-relative time.
- Reboot and stale-anchor behavior is explicitly defined.
- The backend records enough evidence to audit suspicious timestamps without silently discarding legitimate attendance.

---

## OF-05 — Multi-Scanner Synchronization and Out-of-Order Uploads

### Panel scenario

A student scans at Gate 1 at 8:00 AM, forgets, and scans again at Gate 2 at 8:30 AM. Gate 2 synchronizes first. What happens? The panel also suggested a staging panel that waits until every phone has synchronized before the backend processes attendance.

### Current system and PRD position

Under PRD §3.3 and **Epic 4: Earliest-In / Latest-Out Resolution**, raw scans are durable inputs and canonical attendance is recomputed by capture time. If both records are `time_in` scans, the 8:30 scan may temporarily appear first, but when the 8:00 scan arrives, canonical time-in becomes 8:00. Upload order does not determine the final attendance time.

Local duplicate cooldown only catches repeated scans on the same device within a short period. Separate offline devices cannot know about each other's captures, so both raw scans are expected and safe.

### Preliminary assessment

The backend should continue processing incrementally. A strict barrier that blocks all attendance work until every phone reports "synced" can fail indefinitely if a phone is lost, damaged, uncharged, unassigned incorrectly, or never reconnects.

The useful part of the staging suggestion is operational visibility. A reconciliation dashboard should show each assigned device/session and its state, such as:

- last contact and last successful sync;
- pending, failed, synced, and unresolved counts;
- scanner session status;
- sync-grace deadline; and
- `ready`, `needs attention`, `overdue`, or `waived/lost device` reconciliation state.

Reports may be labeled **provisional** until reconciliation or the grace deadline, then **finalized** by an authorized user. Late accepted scans should trigger safe recomputation rather than depend on arrival order.

### Questions to decide

- Does finalization happen automatically at the sync-grace deadline or manually by an organizer?
- Who may mark a lost or failed device as waived?
- Can finalized attendance be reopened when authorized late recovery occurs?
- What counts as "all scanners accounted for"?

### Acceptance evidence if approved

- Syncing 8:30 before 8:00 still produces an official time-in of 8:00 after both arrive.
- Replayed or concurrently uploaded batches do not create conflicting canonical records.
- One missing device does not permanently block the event.
- Administrators can identify which scanner sessions still need action before finalization.

---

## OF-06 — What If a Mobile Device Cannot Synchronize?

### Panel concern

What happens to attendance records if a scanner phone cannot upload its locally captured data?

### Current system and PRD position

The scanner stores pending and failed records in local SQLite, retries synchronization, and does not wipe the roster when unsynced scans remain. The app warns the operator not to uninstall while records are pending. However, records that exist only on one phone cannot reach the backend if that device is permanently lost, damaged, reset, or cleared.

### Preliminary assessment

The design should distinguish temporary sync failure from permanent device loss:

- **Temporary network/server failure:** keep records locally, retry safely, and show an actionable error.
- **Expired or revoked session:** permit recovery sync during the approved grace path when policy allows it.
- **App restart/crash:** reopen the saved scanner session and retain pending rows.
- **Permanent device loss/reset/uninstall:** unsynced records may be unrecoverable unless an approved backup/export mechanism exists.

An encrypted recovery export may be considered, but it introduces its own privacy, key-management, duplicate-import, and chain-of-custody risks. It should not be added casually.

### Questions to decide

- What is the maximum sync-grace period?
- Who is responsible for verifying that every assigned device has reconciled?
- Is an encrypted local recovery export required, or is operational device custody sufficient?
- What manual attendance correction process applies when recovery is impossible?

### Acceptance evidence if approved

- Temporary failures retain all committed scans and retry without duplicates.
- The operator sees the exact pending/failed state and recovery action.
- The system has a documented lost-device escalation and authorized manual-correction process.
- No unsynced data is silently deleted at event end.

---

## OF-07 — Deployment Specifications, Diagram, and Fallback Plan

### Panel concern

The manuscript should include deployment specifications, a deployment diagram, and fallback procedures because the panel expects the system to be deployed.

### Current system and PRD position

The repository already includes `DEPLOYMENT_HARDENING.md`, production environment guidance, Supervisor worker configuration, Redis production guidance, a database-queue local/demo fallback, deployment checks, security checks, and deployment tests. This does not automatically mean the manuscript contains the requested deployment architecture and operational fallback.

### Preliminary assessment

Discuss the requirement with the adviser before expanding the paper. If deployment remains required, a bounded section can document the actual design without turning the capstone into an infrastructure project.

Minimum useful coverage would be:

- deployment topology diagram: client/browser, Flutter scanners, HTTPS web/API, Laravel application, PostgreSQL, Redis/queue workers, storage, scheduler, and backup destination;
- minimum and recommended server specifications;
- environment and secret handling;
- HTTPS/domain requirements;
- database backup and restore procedure;
- Redis/worker outage behavior;
- application rollback procedure;
- monitoring/health checks; and
- degraded-operation fallback, especially offline scanning and delayed sync.

The paper should not claim successful production deployment unless it was actually deployed and verified.

### Questions to decide

- Is live production deployment an acceptance requirement or a panel recommendation?
- What hosting environment and budget are available?
- Who will own the domain, server, backups, credentials, and maintenance after turnover?
- Is a deployment-ready design sufficient if production hosting would delay the manuscript?

### Acceptance evidence if approved

- The diagram matches the deployed or deployment-ready architecture.
- Specifications identify realistic capacity, queue, database, storage, and network needs.
- Backup, restore, rollback, and outage fallback steps are testable.
- The manuscript clearly distinguishes local demo, staging, and production environments.

---

## OF-08 — Use Case Diagrams Are Confusing

### Panel concern

Use case diagrams should be grouped by actor or subsystem. Actors with different roles should not be merged into one actor.

### Current system and PRD position

`docs/use-case-diagrams.md` already uses six smaller diagrams, but several actor labels still merge roles with different authority, including `Student / Faculty Attendee`, `Academic Unit / Office Admin`, `Chief Security / Venue Custodian`, and broad `Institutional Approver` groupings.

### Preliminary assessment

The panel's criticism is reasonable. Grouping by subsystem is likely the clearest approach for this system, while each distinct role remains a separate actor. UML actor generalization may be used only when the actors genuinely inherit the same use cases; it should not hide different permissions or approval responsibilities.

The diagrams should focus on user goals. Internal implementation actions such as writing an approval trail or resolving attendance may belong in activity, sequence, or component diagrams unless an external actor directly initiates or receives value from them.

### Proposed direction

Redraw by subsystem:

1. Identity and self-service;
2. Organization and officer governance;
3. Event/PPA proposal;
4. Institutional approval and digital permit;
5. Scanner assignment and attendance capture;
6. Evaluation, analytics, and reporting.

Keep Student, Faculty/Staff, President, Secretary, Adviser, Department Chairperson, College Dean, Chief Security, OSA Reviewer, Venue Custodian, Scanner Operator, Organization Admin, Academic Unit Admin, Office Admin, and HR Admin separate where their use cases differ.

### Acceptance evidence if approved

- No combined actor label hides materially different permissions.
- Every actor-system association can be explained from the PRD role map and workflow.
- Each diagram remains readable and has a clear system boundary.
- Use cases describe actor goals rather than database or background-job internals.

---

## OF-09 — Clarify the Venue Approval Workflow

### Panel concern

The panel could not understand who approves the venue, when approval occurs, and how that relates to the event proposal and permit.

### Current system and PRD position

PRD **Epic 2: Event Proposal & Permit System** currently contains multiple venue-related concepts:

1. For an organizer/co-organizer proposal, the organizer obtains venue confirmation externally and submits the office, date, reference, and private evidence before first submission.
2. The event proposal and permit then pass through configured institutional approval tasks in EAES.
3. A Venue Custodian task may occur after the permit route if the published workflow template requires it.
4. Participant organizations inherit the parent event's venue and do not repeat venue confirmation.
5. EAES does not provide a reservation calendar or guarantee venue availability in the first release.

### Preliminary assessment

The confusion likely comes from calling all three concepts "venue approval." They should be named and drawn separately:

- **Venue availability/confirmation:** an external prerequisite evidenced in EAES;
- **Proposal and permit approval:** the institution's decision on the event packet;
- **Venue-use acknowledgement/task:** an optional configured task for the actual custodian, if required by institutional procedure.

For the first release, the simplest defensible workflow is: organizer obtains external venue confirmation → uploads evidence in the Canonical PPA Packet → proposal/permit is reviewed → approved event uses that confirmed venue. Add a Venue Custodian workflow task only if the institution confirms that it is a real, required, system-tracked decision.

### Questions to decide

- Which office actually confirms or approves each venue today?
- Is confirmation obtained before proposal submission, after permit approval, or both?
- Does the custodian make an approval decision or merely acknowledge an approved permit?
- What happens if the venue changes after permit approval?
- Is off-campus confirmation governed differently?

### Acceptance evidence if approved

- One numbered workflow identifies the actor, input, decision, output, and next step at every stage.
- The manuscript consistently distinguishes confirmation, permit approval, and custodian action.
- Participant organizations do not duplicate the organizer's venue process.
- Venue changes use the documented amendment and permit-version process.

---

## OF-10 — App Crash and Data Retention

### Panel concern

If the scanner app crashes, how much attendance data is retained? The panel suggested testing simulated crashes.

### Current system and PRD position

Each captured scan is inserted into SQLite before the UI reports a successful save. Committed rows are persistent and should survive a normal crash, force-stop, or process restart. Saved scanner-session snapshots allow offline reopening. Pending records remain until successful synchronization.

The practical risk boundaries are:

- a crash before the current SQLite insert commits may lose that one in-progress capture;
- a crash after commit should retain that scan;
- interruption during upload should be safe through local status tracking and server idempotency;
- uninstalling, clearing app data, storage corruption, or losing the phone can destroy unsynced local-only records.

### Proposed test matrix

1. Force-stop immediately after one confirmed offline scan, reopen offline, and verify it remains pending.
2. Force-stop during a batch upload, reopen, retry, and verify no scan is lost or counted twice.
3. Restart the device while offline and verify session restoration and pending rows.
4. Simulate a database write failure and verify the UI does not show a false success.
5. Complete an event with pending scans and verify cleanup does not delete them.
6. Simulate corrupted local storage and document the supported recovery/escalation behavior.

### Questions to decide

- Does the study need only automated tests, or also a documented physical-device crash test?
- What exact crash and device-loss scenarios will be reported in the manuscript?
- Is an encrypted recovery export justified for catastrophic local storage failure?

### Acceptance evidence if approved

- The report states the precise durability boundary: committed SQLite records, not merely scans shown by the camera UI.
- Crash/restart and interrupted-sync tests prove retention and idempotent recovery.
- The UI never confirms a scan before durable local storage succeeds.
- Known unrecoverable cases and the manual fallback are disclosed.

---

## OF-11 — Remove Unnecessary Chapter 1 Content

### Panel concern

Chapter 1 appears too long, but the panel did not identify specific passages to remove.

### Preliminary assessment

This feedback is not yet specific enough for blind deletion. Chapter 1 should be reviewed paragraph by paragraph according to purpose, not shortened only to hit an arbitrary page count.

Keep content that directly establishes:

- the institutional problem and affected users;
- evidence of the current attendance/evaluation/workflow problem;
- the research or development gap;
- the general and specific objectives;
- scope, limitations, and key definitions required to understand the study; and
- why the proposed system addresses the stated problem.

Condense or move content that consists of:

- repeated explanations of the same problem;
- detailed implementation, architecture, algorithms, or database design better placed in later chapters;
- long generic discussions of technology without connection to the local problem;
- feature-by-feature marketing language;
- unsupported claims; or
- literature review material duplicated elsewhere.

### Questions to decide

- Can the panel or adviser mark the specific sections they consider unnecessary?
- Is there a required page or word range for Chapter 1?
- Which manuscript file is the latest authoritative Chapter 1 draft?

### Acceptance evidence if approved

- Every remaining subsection has a distinct purpose and supports an objective or research need.
- Repetition and misplaced technical detail are removed or relocated.
- Scope statements match the final decisions on evaluation, AI, deployment, and venue workflow.
- No required institutional thesis section is accidentally deleted.

---

## Cross-Cutting Decisions to Record

When we begin resolving these items, record each approved decision here before implementation.

| Date | ID | Decision | Approved by | PRD/manuscript impact | Implementation impact |
|---|---|---|---|---|---|
| 2026-10-27 | OF-02 | Confirmed for outline revision: remove the mandatory evaluation gate; keep evaluation optional and independent from attendance; do not implement yet | Proponent confirmed; adviser/panel acknowledgement pending | Revise the outline's scope, objectives, requirements, diagrams, and evaluation/attendance discussion | Deferred; later work will affect attendance resolution semantics, portal copy, analytics, exports, migration treatment, and tests |
| 2026-10-27 | OF-03 | Confirmed for outline revision: remove AI sentiment analysis and the NLP analytics assistant; retain deterministic analytics and reports; do not implement yet | Proponent confirmed; adviser/panel acknowledgement pending | Remove AI-specific objectives, claims, methodology, diagrams, privacy/deployment discussion, and provider requirements while preserving non-AI reporting scope | Deferred; later work will remove AI routes, jobs, services, UI, configuration, scheduler hooks, deployment checks, related fields or compatibility paths, and tests |

## Immediate Adviser Questions

The next adviser discussion can be kept focused on five questions:

1. Please confirm the recorded OF-02 decision that evaluation is optional and completely separate from attendance validity; also clarify the institution's rule for credited or complete attendance.
2. Please acknowledge the recorded OF-03 decision to remove both AI sentiment analysis and the AI analytics assistant while retaining deterministic analytics and reports.
3. Is actual production deployment required, or is a deployment-ready architecture and documented fallback sufficient?
4. What is the institution's real venue confirmation/approval sequence and responsible office?
5. Which exact Chapter 1 sections should be shortened, and what length is expected?

## Notes on Project Tracking

Creating this backlog does not change the product scope or implementation status. `PRD_V1.md` and `PRD_PROGRESS_AUDIT.md` should be updated only after a feedback item is explicitly accepted and materially changes the approved requirements or delivered system.

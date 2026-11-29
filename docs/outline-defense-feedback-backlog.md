# Outline Defense Feedback Backlog

**Captured:** October 26, 2026  
**Last decision update:** October 27, 2026  
**Status:** Tentative discussion backlog — not yet approved as PRD or implementation changes  
**Purpose:** Organize the panel's feedback so each concern can be clarified, decided, implemented, and verified one at a time.

**Manuscript revision plan:** [`outline-paper-revision-plan.md`](outline-paper-revision-plan.md)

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
- **Deferred** — intentionally postponed because it is not a current outline-revision priority; the concern remains open for later review.
- **Needs clarification** — the expected workflow or requirement is still ambiguous.
- **Recommended** — there is a technically preferred direction, but it is not yet approved.
- **Documentation revision** — primarily affects the manuscript or diagrams.
- **Implementation and testing** — requires code and test changes after approval.
- **Resolved** — decision, implementation, documentation, and evidence are complete.

## Decision Summary

| ID | Feedback area | Current position | Suggested next action | Status |
|---|---|---|---|---|
| OF-01 | Duplicate names in QR identification | Technically relevant but not a current outline-paper priority | Defer from the current outline revision and revisit during later technical review | Deferred |
| OF-02 | Optional evaluation vs attendance validity | Confirmed: attendance and evaluation will be treated as independent facts | Revise the outline, seek adviser/panel acknowledgement, and defer implementation | Confirmed for outline revision |
| OF-03 | Remove AI | Confirmed: remove all AI-dependent features while retaining deterministic analytics and reports | Revise the outline, seek adviser/panel acknowledgement, and defer implementation | Confirmed for outline revision |
| OF-04 | Scanner time manipulation | Too implementation-specific for the current outline revision | Defer to later system coding and testing | Deferred |
| OF-05 | Multi-scanner, out-of-order sync | Too implementation-specific for the current outline revision | Defer to later system coding and testing | Deferred |
| OF-06 | Device cannot sync | Too implementation-specific for the current outline revision | Defer to later system coding and testing | Deferred |
| OF-07 | Deployment specs, diagram, and fallback | Confirmed: add Phase 5: Deployment Planning and Readiness to the Modified Waterfall Model | Revise the methodology and model diagram, then seek adviser/panel acknowledgement | Confirmed for outline revision |
| OF-08 | Confusing use case diagram | Confirmed: organize diagrams by subsystem and represent materially different roles as separate actors | Redraw six diagrams and add an Actor Responsibilities Matrix | Confirmed for outline revision |
| OF-09 | Venue approval workflow | Confirmed: managed on-campus venues require an in-system Venue Custodian decision before permit issuance | Revise the workflow narrative and diagrams; defer PRD and implementation alignment | Confirmed for outline revision |
| OF-10 | App crash and retained data | Confirmed: document the durability boundary and include crash-recovery testing in the outline | Revise the testing plan; defer the sync-recovery fix and test execution | Confirmed for outline revision |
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

### Recorded disposition — October 27, 2026

**Decision:** Defer OF-01 from the current outline-paper revision because it is not a priority for the outline at this stage.

This item is not rejected or considered technically resolved. The duplicate-name and QR-identity concern remains open for later requirements or implementation review, particularly before finalizing the scanner identity contract and QR registration rules.

**Current action:** No manuscript, PRD, database, scanner, or test changes will be made for OF-01 at this stage.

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

### Recorded disposition — October 27, 2026

**Decision:** Defer OF-04 from the current outline-paper revision because trusted-time and monotonic-clock handling are detailed scanner implementation concerns.

This concern remains open for the later system coding and testing phase. No manuscript, PRD, mobile application, backend, or test changes will be made for OF-04 at this stage.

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

### Recorded disposition — October 27, 2026

**Decision:** Defer OF-05 from the current outline-paper revision because multi-scanner ordering, reconciliation, staging visibility, and finalization behavior are detailed system-processing concerns.

This concern remains open for the later system coding and testing phase. No manuscript, PRD, synchronization, dashboard, backend, or test changes will be made for OF-05 at this stage.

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

### Recorded disposition — October 27, 2026

**Decision:** Defer OF-06 from the current outline-paper revision because failed synchronization, recovery, device-loss handling, and manual correction are detailed operational and implementation concerns.

This concern remains open for the later system coding and testing phase. No manuscript, PRD, mobile storage, synchronization, recovery, or test changes will be made for OF-06 at this stage.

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

The panel wrote **"deployment spec & diagrams & fallback"** on the outline paper. No explicit instruction to complete a live production deployment was included in that written note.

### Current system and PRD position

The repository already includes `DEPLOYMENT_HARDENING.md`, production environment guidance, Supervisor worker configuration, Redis production guidance, a database-queue local/demo fallback, deployment checks, security checks, and deployment tests. This does not automatically mean the manuscript contains the requested deployment architecture and operational fallback.

### Preliminary assessment

The written feedback is best treated as a request to document how the system is intended to be deployed and how it behaves when infrastructure or connectivity fails. It should not automatically be interpreted as proof that actual production deployment is an acceptance requirement.

A bounded manuscript section can satisfy the note without turning the capstone into a separate infrastructure project. It should contain three deliverables:

1. **Deployment specifications:** a concise table covering the proposed hosting environment, application runtime, PostgreSQL database, Redis and queue worker, storage, HTTPS and network requirements, backup destination, and supported browser/mobile environment.
2. **Deployment diagram:** one readable diagram showing web users and Flutter scanners connecting through HTTPS to the Laravel web/API application, with PostgreSQL, Redis/queue workers, file storage, scheduler, and backup destination. The diagram should also show local SQLite storage and delayed synchronization on scanner phones.
3. **Fallback plan:** short procedures for mobile internet loss, delayed scanner synchronization, Redis or queue-worker outage, application release failure and rollback, database backup and restore, and temporary service interruption.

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

### Clarification recorded — October 27, 2026

**Confirmed panel wording:** "deployment spec & diagrams & fallback."

**Confirmed interpretation:** OF-07 requires deployment planning and readiness documentation consisting of deployment specifications, a deployment diagram, and fallback procedures. Actual live or production deployment is outside this decision.

**Scope control:** Preparing these manuscript artifacts does not authorize infrastructure provisioning, hosting purchases, domain registration, production data migration, or deployment of the application.

### Confirmed manuscript direction — October 27, 2026

**Decision:** Add **Phase 5: Deployment Planning and Readiness** after **Phase 4: Testing and Refinement** in the Modified Waterfall Model.

The Deployment Planning and Readiness phase will contain the following outputs:

1. **Deployment specifications** covering the proposed server and software environment, database, queue service, storage, network and HTTPS requirements, supported clients, and backup requirements.
2. **Deployment diagram or diagrams** showing the relationship among browser users, Flutter scanner devices, local SQLite storage, the Laravel web/API application, PostgreSQL, Redis and queue workers, file storage, scheduler, and backup destination.
3. **Fallback procedures** for offline scanning, delayed synchronization, queue or Redis interruption, application rollback, database backup and restoration, and temporary server or network failure.

The revised Modified Waterfall flow will be:

`Requirements Analysis → System Design → Implementation → Testing and Refinement → Deployment Planning and Readiness`

**Writing boundary:** This phase describes the proposed deployment environment, readiness activities, and fallback plan only. It does not include live deployment, infrastructure provisioning, production release, or production-data migration, and the manuscript must not claim that the system was deployed in production.

**Decision authority:** Confirmed by the proponent for outline revision on October 27, 2026. Adviser or panel acknowledgement remains pending.

**Implementation status:** This decision authorizes a later manuscript and methodology-diagram revision only. It does not authorize application, infrastructure, hosting, or production-data changes at this stage.

### Questions to decide

- Can the adviser or panel acknowledge that Phase 5 covers deployment planning and readiness only, not live production deployment?
- What hosting environment and budget are available?
- Who will own the domain, server, backups, credentials, and maintenance after turnover?
- Is one deployment diagram sufficient, or does the panel also expect separate production and fallback diagrams?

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

### Confirmed decision — October 27, 2026

**Decision:** Redraw the use-case diagrams **by subsystem**, not by actor area. Within every subsystem diagram, actors with materially different responsibilities, authority, or scope will be represented separately.

The revised set will contain six diagrams:

1. **Identity and Personal Self-Service** — Student and Faculty/Staff as separate actors.
2. **Officer and Organization Governance** — President, Secretary, Adviser, and OSA Admin as separate actors.
3. **Event Proposal and PPA Management** — USG Admin, LSG Admin, Society Admin, Academic Unit Admin, Office Event Admin, Participant Organization Admin, and HR Admin where applicable.
4. **Institutional Approval and Digital Permit** — Proponent, Organization Head, Adviser, Department Chairperson, College Dean, Chief Security, OSA Reviewer, and Venue Custodian as separate actors.
5. **Scanner and Attendance Management** — Scanner Manager, Scanner Operator, Organization Admin, HR Admin, and OSA Admin where applicable.
6. **Evaluation, Analytics, and Reporting** — Student, Faculty/Staff, Organization Admin, Academic Unit Admin, Office Event Admin, HR Admin, and OSA Admin as separate actors where their access differs.

The revision will follow these rules:

- Use one clearly named Eventia subsystem boundary per figure.
- Place actors outside and user-goal use cases inside the system boundary.
- Do not combine President and Secretary, Chief Security and Venue Custodian, Academic Unit Admin and Office Event Admin, Student and Faculty/Staff, or OSA Admin and HR Admin.
- Use **Scanner Operator**, not `Scanner`, because the human operating the application is the actor.
- Do not use a vague combined `Institutional Approver` actor when the actual assigned approvers have distinct responsibilities.
- Remove internal processes such as writing approval trails, generating authority projections, storing local data, and resolving attendance as primary actor use cases; document those in activity, sequence, component, or architecture diagrams instead.
- Apply OF-02 by removing evaluation-dependent attendance validation from the use-case diagrams.
- Apply OF-03 by removing the NLP analytics query and all AI or automated-sentiment use cases.
- Add an **Actor Responsibilities Matrix** after the diagrams to map every actor to its permitted use cases and scope.

The manuscript will state the organizing rule explicitly: **The use-case diagrams are organized by subsystem, while actors with different responsibilities and authority are represented separately.**

**Decision authority:** Confirmed by the proponent for outline revision on October 27, 2026.

**Implementation status:** This decision authorizes a later manuscript and diagram revision only. No PRD, application, database, authorization, or test changes will be made at this stage.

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

1. For an off-campus organizer/co-organizer proposal, the organizer obtains confirmation externally and submits the office, date, reference, and private evidence before first submission.
2. For a managed on-campus venue, the organizer selects the venue from the maintained catalog and the workflow can resolve its responsible Venue Custodian.
3. The event proposal and permit then pass through configured institutional approval tasks in EAES. The current PRD permits a Venue Custodian task, but the current default published workflow does not automatically create one.
4. Participant organizations inherit the parent event's venue and do not repeat venue confirmation.
5. EAES does not provide a reservation calendar or guarantee venue availability in the first release.

### Preliminary assessment

The confusion likely comes from calling all three concepts "venue approval." They should be named and drawn separately:

- **Venue availability/confirmation:** an external prerequisite evidenced in EAES;
- **Proposal and permit approval:** the institution's decision on the event packet;
- **Venue-use acknowledgement/task:** an optional configured task for the actual custodian, if required by institutional procedure.

For the first release, the workflow must branch by location type instead of treating every venue as externally confirmed.

### Confirmed decision — October 27, 2026

**Decision:** Venue Custodian confirmation will be a required in-system workflow decision for every managed on-campus venue.

The intended workflow is:

1. The organizer selects a managed on-campus venue from the Eventia venue catalog.
2. Eventia resolves the responsible Venue Custodian through the configured institutional assignment and creates the required venue-use Workflow Task.
3. The Venue Custodian reviews the venue details and makes an explicit `approved`, `revision_requested`, or `rejected` decision.
4. The Digital Permit cannot be issued until the required Venue Custodian task and all other permit-gating requirements are satisfied.
5. If the approved venue changes, the existing venue-amendment process must reopen the venue-dependent task and require a new custodian decision before a new permit version is issued.

Location branches remain distinct:

- **Managed on-campus venue:** required in-system Venue Custodian confirmation.
- **Off-campus venue:** confirmation is obtained from the external venue authority and uploaded as evidence; a USM Venue Custodian decision is not required by default.
- **Online event:** no physical-venue confirmation task.
- **Participant organization:** inherits the parent event's confirmed venue and does not repeat venue confirmation.

The Venue Custodian decision records institutional authorization to use the managed venue. Eventia does not automatically determine availability, manage payments, or provide a reservation calendar or conflict-free reservation guarantee.

**Decision authority:** Confirmed by the proponent for outline revision on October 27, 2026. Adviser or panel acknowledgement remains pending.

**Known PRD and implementation gap:** PRD Epic 2 currently describes the Venue Custodian step as configurable rather than mandatory, and the default Standard Event Proposal Workflow does not seed a Venue Custodian task. These must be aligned later before the manuscript can claim that the required task is implemented.

**Implementation status:** Not authorized. No PRD, workflow template, assignment, database, application, test, or Word-file changes will be made at this stage.

### Follow-up matters before implementation

- Confirm which office or account is the custodian for each managed on-campus venue.
- Define how a manually entered on-campus venue is assigned to a custodian or alternative confirmation path.
- Confirm where the custodian task appears relative to the other institutional approval tasks while preserving the rule that it must finish before permit issuance.
- Define the action when no active Venue Custodian account can be resolved.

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
- interruption during upload exposes a current recovery gap because rows marked `syncing` are not returned by queries for `pending` and `failed` scans after restart;
- uninstalling, clearing app data, storage corruption, or losing the phone can destroy unsynced local-only records.

### Proposed test matrix

1. Force-stop immediately after one confirmed offline scan, reopen offline, and verify it remains pending.
2. Force-stop during a batch upload, reopen, retry, and verify no scan is lost or counted twice.
3. Restart the device while offline and verify session restoration and pending rows.
4. Simulate a database write failure and verify the UI does not show a false success.
5. Complete an event with pending scans and verify cleanup does not delete them.
6. Simulate corrupted local storage and document the supported recovery/escalation behavior.

### Confirmed decision — October 27, 2026

**Decision:** Include OF-10 in the outline as a concise crash-recovery and data-retention testing commitment.

The outline's testing plan will require:

1. an automated or controlled test showing that a scan reported as successfully saved remains in SQLite after app restart;
2. at least one documented Android device or emulator force-stop test after a confirmed offline scan;
3. an interrupted-synchronization test proving that locally committed scans can be retried without data loss or duplicate backend attendance;
4. a simulated local database write failure proving that the UI does not display a false successful capture; and
5. a retention test proving that event completion or cleanup does not remove pending or failed scans.

The manuscript will state the durability boundary precisely:

- A successfully confirmed scan is one whose SQLite insert has completed and should survive a normal crash, force-stop, or process restart.
- A crash before the SQLite insert commits may lose the one in-progress capture, but the UI must not report it as saved.
- Synced records remain protected by the backend even if the phone later fails.
- Unsynced local-only records cannot be guaranteed after uninstall, app-data clearing, device loss, or storage corruption.

**Known implementation gap:** A crash after a sync batch is marked `syncing` can leave those rows outside the current `pending` and `failed` retry queries. Later implementation must recover abandoned `syncing` rows safely, for example by resetting them to `pending` during startup or using a recoverable sync lease, while relying on stable deduplication keys and backend idempotency.

**Scope boundary:** An encrypted recovery export is not included in this decision. Catastrophic device or storage loss will be documented as a limitation and operational escalation case unless separately approved later.

**Decision authority:** Confirmed by the proponent for outline revision on October 27, 2026.

**Implementation status:** Not authorized. No Flutter code, backend behavior, tests, PRD, progress-audit, or Word-file changes will be made at this stage.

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
| 2026-10-27 | OF-01 | Deferred from the current outline revision because it is not a present outline-paper priority; retain for later technical review | Proponent | No current manuscript revision required | No implementation authorized; identity and QR uniqueness rules remain open |
| 2026-10-27 | OF-02 | Confirmed for outline revision: remove the mandatory evaluation gate; keep evaluation optional and independent from attendance; do not implement yet | Proponent confirmed; adviser/panel acknowledgement pending | Revise the outline's scope, objectives, requirements, diagrams, and evaluation/attendance discussion | Deferred; later work will affect attendance resolution semantics, portal copy, analytics, exports, migration treatment, and tests |
| 2026-10-27 | OF-03 | Confirmed for outline revision: remove AI sentiment analysis and the NLP analytics assistant; retain deterministic analytics and reports; do not implement yet | Proponent confirmed; adviser/panel acknowledgement pending | Remove AI-specific objectives, claims, methodology, diagrams, privacy/deployment discussion, and provider requirements while preserving non-AI reporting scope | Deferred; later work will remove AI routes, jobs, services, UI, configuration, scheduler hooks, deployment checks, related fields or compatibility paths, and tests |
| 2026-10-27 | OF-04 | Deferred from the current outline revision because trusted-time handling is a detailed scanner implementation concern | Proponent | No current manuscript revision required | Revisit during later mobile/backend coding and tamper-resistance testing |
| 2026-10-27 | OF-05 | Deferred from the current outline revision because multi-scanner ordering and reconciliation are detailed synchronization concerns | Proponent | No current manuscript revision required | Revisit during later sync, reconciliation, finalization, and concurrency work |
| 2026-10-27 | OF-06 | Deferred from the current outline revision because failed-sync recovery and device-loss behavior are detailed operational concerns | Proponent | No current manuscript revision required | Revisit during later local-storage, retry, recovery, and failure testing |
| 2026-10-27 | OF-07 | Confirmed for outline revision: add Phase 5: Deployment Planning and Readiness to the Modified Waterfall Model, containing deployment specifications, deployment diagram(s), and fallback procedures | Proponent confirmed; adviser/panel acknowledgement pending | Revise the methodology narrative and Modified Waterfall diagram; state explicitly that the phase is readiness/planning only | No application deployment, infrastructure provisioning, or production-data migration is authorized |
| 2026-10-27 | OF-08 | Confirmed for outline revision: organize six use-case diagrams by subsystem, preserve distinct actors, show user goals only, and add an Actor Responsibilities Matrix | Proponent confirmed | Redraw the use-case diagram set and update its explanatory text consistently with OF-02 and OF-03 | No application behavior or authorization changes are authorized by the diagram revision |
| 2026-10-27 | OF-09 | Confirmed for outline revision: require an in-system Venue Custodian decision for every managed on-campus venue before Digital Permit issuance; keep off-campus confirmation external and exempt online events | Proponent confirmed; adviser/panel acknowledgement pending | Revise the venue workflow narrative, use-case/activity diagrams, scope boundary, and permit prerequisites | Deferred; later work must revise PRD Epic 2 and the default workflow template, assignment rules, tests, and related UI text |
| 2026-10-27 | OF-10 | Confirmed for outline revision: document the committed-SQLite durability boundary and require crash/restart, interrupted-sync, write-failure, and pending-data-retention tests | Proponent confirmed | Add a concise crash-recovery subsection and test cases to the methodology/testing plan | Deferred; later Flutter work must recover abandoned `syncing` rows and execute automated plus Android device/emulator tests |

## Immediate Adviser Questions

The next adviser discussion can be kept focused on five questions:

1. Please confirm the recorded OF-02 decision that evaluation is optional and completely separate from attendance validity; also clarify the institution's rule for credited or complete attendance.
2. Please acknowledge the recorded OF-03 decision to remove both AI sentiment analysis and the AI analytics assistant while retaining deterministic analytics and reports.
3. Please acknowledge that OF-07 will be addressed through a Deployment Planning and Readiness phase containing a specification table, diagram, and fallback plan, without claiming or requiring live production deployment.
4. Please acknowledge the OF-09 rule that managed on-campus venues require Venue Custodian approval before permit issuance, and identify the responsible custodian office for each managed venue.
5. Which exact Chapter 1 sections should be shortened, and what length is expected?

## Notes on Project Tracking

Creating this backlog does not change the product scope or implementation status. `PRD_V1.md` and `PRD_PROGRESS_AUDIT.md` should be updated only after a feedback item is explicitly accepted and materially changes the approved requirements or delivered system.

# Outline Paper Revision Plan

**Prepared:** October 27, 2026  
**Planning basis:** `docs/outline-defense-feedback-backlog.md`  
**Status:** Ready for manuscript revision; no implementation authorized  
**Primary working format:** Markdown sources first; Word integration only after content approval

**Revision record:** [`outline-paper-revision-log.md`](outline-paper-revision-log.md)

## 1. Revision Objective

Revise the outline paper so that its objectives, scope, literature, methodology, requirements, diagrams, and test plan consistently reflect the decisions confirmed after the outline defense.

The revision must:

- separate optional evaluation from attendance determination (OF-02);
- remove AI-dependent functions and deployment dependencies (OF-03);
- add Deployment Planning and Readiness as the fifth Modified Waterfall phase (OF-07);
- reorganize the use-case diagrams by subsystem and keep materially different actors separate (OF-08);
- require Venue Custodian confirmation for managed on-campus venues before Digital Permit issuance (OF-09); and
- document and test the scanner application's crash-recovery and data-retention boundary (OF-10).

OF-01 and OF-04 through OF-06 remain deferred from the present outline revision. OF-11 will be handled as a conservative content audit because no specific passages or required length have been identified.

## 2. Revision Boundaries

### Included in this revision

- Markdown manuscript sources under `chapters/`
- Markdown diagram specifications and source diagrams referenced by the manuscript
- Functional-test-plan and appendix wording
- Cross-chapter terminology, figure, table, and citation consistency checks
- A later, separately approved integration of the accepted Markdown revisions into the official Word manuscript

### Not included at this stage

- Application or database changes
- PRD or progress-audit changes
- Test implementation or execution
- Live deployment, hosting, infrastructure provisioning, or production-data migration
- Changes to the existing Word discussion paper or official outline file
- Detailed resolution of OF-01 and OF-04 through OF-06

The paper may describe the intended final design, but it must not claim that a changed requirement has already been implemented or verified.

## 3. Approved Decision Baseline

| ID | Manuscript rule to apply |
|---|---|
| OF-02 | Attendance is determined independently of evaluation. Evaluation is optional, and non-submission cannot invalidate attendance. Attendance evidence, completion, punctuality, and evaluation response must be reported separately. |
| OF-03 | Remove AI sentiment classification and the NLP/query assistant. Retain protected comments, deterministic statistics, dashboards, and PDF/Excel reports. |
| OF-07 | Add **Phase 5: Deployment Planning and Readiness** after Testing and Refinement. Its outputs are deployment specifications, deployment diagram(s), and fallback procedures; it is not a live-deployment phase. |
| OF-08 | Use six subsystem-based use-case diagrams, represent materially different roles as separate actors, show user goals rather than internal processes, and add an Actor Responsibilities Matrix. |
| OF-09 | A managed on-campus venue requires an explicit in-system Venue Custodian decision before permit issuance. Off-campus venues use external confirmation evidence; online events require no physical-venue confirmation; participant organizations inherit the parent venue. |
| OF-10 | State the committed-SQLite durability boundary and include crash/restart, interrupted-sync, write-failure, and pending-record-retention test cases. |

## 4. Revision Sequence

The phases below must be completed in order because later diagrams and tests depend on the wording established in the earlier chapters.

### Phase 1 — Establish the manuscript change dictionary

**Purpose:** Prevent inconsistent terms from reappearing across chapters.

Tasks:

- Define attendance as a fact derived from accepted attendance evidence and applicable session rules, not from evaluation submission.
- Use separate terms for attendance evidence, attendance completion, punctuality, and evaluation response.
- Define evaluation as an optional post-event function.
- Replace AI-oriented analytics language with deterministic summaries, distributions, rates, comparisons, and authorized report exports.
- Distinguish the location branches: managed on-campus, off-campus, online, and participant-organization inheritance.
- Use **Venue Custodian confirmation** for the mandatory in-system managed-venue decision.
- Use **Deployment Planning and Readiness** consistently and avoid wording that promises live production deployment.
- Use **Scanner Operator** for the human actor; reserve scanner application/device terms for system components.

**Exit criterion:** One consistent vocabulary is available for every subsequent chapter and diagram revision.

### Phase 2 — Revise Chapter 1 scope and commitments

**Files in scope:**

- `chapters/01-introduction/01-introduction.md`
- `chapters/01-introduction/02-statement-of-the-problem.md`
- `chapters/01-introduction/03-significance-of-the-study.md`
- `chapters/01-introduction/04-project-objectives.md`
- `chapters/01-introduction/05-scope-and-limitations-of-the-project.md`
- `chapters/01-introduction/06-expected-outputs-of-the-study.md`
- `chapters/01-introduction/07-operational-definition-of-terms.md`
- `chapters/01-introduction/08-conceptual-framework.md`
- `chapters/01-introduction/conceptual-framework.mmd`
- the corresponding rendered conceptual-framework assets

Tasks:

1. Remove AI from the general objective, specific objectives, scope, expected outputs, limitations, operational terms, and conceptual framework.
2. Preserve deterministic evaluation analytics and authorized access to protected written comments.
3. Rewrite the evaluation objective and scope so evaluation is optional and independent from attendance.
4. Remove or redefine **Attendance Validity** wherever it means evaluation-dependent attendance. Do not replace it with another ambiguous single status.
5. Revise venue wording to show the required Venue Custodian decision for managed on-campus venues and the distinct rules for other location types.
6. Add Deployment Planning and Readiness to the project process and expected documentation outputs without claiming a production release.
7. Update the conceptual-framework diagram and narrative to match the revised inputs, five-phase process, outputs, and boundaries.
8. Preserve the current limitation that the project conducts requirements-based functional testing rather than a respondent-based usability or effectiveness study.

**Exit criterion:** Chapter 1 describes one coherent proposed system and contains no evaluation-gate or AI commitment.

### Phase 3 — Refocus the Review of Related Literature

**Files in scope:**

- `chapters/02-review-of-related-literature/related-literature.md`
- `chapters/references.md`

Tasks:

1. Remove or rewrite passages whose only purpose is to justify AI sentiment analysis or an AI query assistant.
2. Retain literature that supports digital evaluations, privacy, reporting, analytics, offline attendance, institutional workflows, and deployment readiness without making AI a system requirement.
3. Reframe evaluation literature so it supports voluntary feedback collection and separate response-rate reporting, not attendance enforcement.
4. Verify each remaining citation is used in the text.
5. Remove an AI-specific reference only after confirming that no retained passage still cites it.

**Exit criterion:** The literature review supports the revised objectives and scope, with no orphan citations or unsupported feature rationale.

### Phase 4 — Revise Chapter 3 methodology, requirements, and deployment planning

**Primary file:** `chapters/03-methodology/chapter-3-methodology-and-project-development.md`

Tasks:

1. Extend the Modified Waterfall model from four phases to five:
   1. Requirements Analysis
   2. System Design
   3. Implementation
   4. Testing and Refinement
   5. Deployment Planning and Readiness
2. Define Phase 5 deliverables:
   - deployment specifications;
   - deployment diagram(s); and
   - fallback procedures.
3. State that Phase 5 evaluates readiness and prepares deployment documentation; it does not claim live deployment.
4. Consolidate the existing software, server, mobile-device, network, queue, backup, and storage requirements into the deployment-readiness discussion instead of duplicating them.
5. Remove the AI Integration row and all Gemini/Ollama/API-key requirements.
6. Rewrite the event-evaluation functional requirement so one eligible response may be submitted during the allowed period without changing attendance status.
7. Add or clarify the managed on-campus Venue Custodian requirement and its permit-gating effect.
8. Add crash recovery and local data retention to the functional-testing method, test environment, and evidence expectations.
9. Ensure future-tense wording is used for requirements and planned tests unless evidence of implementation is explicitly being presented.

**Deployment fallback categories to document:**

- failed or unstable application release and rollback to the last verified build;
- web/API or database outage and restoration from a verified backup;
- queue/worker interruption and safe resumption of pending background work;
- temporary loss of connectivity, with prepared scanners continuing offline and synchronizing later; and
- unresolved scanner data or device failure, with documented escalation and the limits of recoverability.

**Exit criterion:** Chapter 3 explains how the revised system will be designed, tested, and prepared for deployment, with no AI dependency or evaluation-gate requirement.

### Phase 5 — Revise diagrams and actor documentation

#### 5.1 Modified Waterfall diagram

- Add Phase 5: Deployment Planning and Readiness.
- Preserve controlled feedback loops to earlier phases when readiness findings reveal a requirement, design, implementation, or test issue.

#### 5.2 Use-case diagrams

**Primary source:** `docs/use-case-diagrams.md`

Replace the current grouping with these six subsystem diagrams:

1. **Identity and Personal Self-Service** — Student; Faculty/Staff.
2. **Officer and Organization Governance** — President; Secretary; Adviser; OSA Admin.
3. **Event Proposal and PPA Management** — USG Admin; LSG Admin; Society Admin; Academic Unit Admin; Office Event Admin; Participant Organization Admin; HR Admin where applicable.
4. **Institutional Approval and Digital Permit** — Proponent; Organization Head; Adviser; Department Chairperson; College Dean; Chief Security; OSA Reviewer; Venue Custodian.
5. **Scanner and Attendance Management** — Scanner Manager; Scanner Operator; Organization Admin; HR Admin; OSA Admin where applicable.
6. **Evaluation, Analytics, and Reporting** — Student; Faculty/Staff; Organization Admin; Academic Unit Admin; Office Event Admin; HR Admin; OSA Admin where access differs.

Rules for every diagram:

- one clearly named subsystem boundary;
- actors outside and user goals inside the boundary;
- no combined actors where responsibilities or authority differ;
- no internal storage, audit-writing, background-job, or record-resolution process shown as a primary actor goal;
- no evaluation-dependent attendance validation; and
- no NLP query, sentiment classification, or other AI use case.

Add an **Actor Responsibilities Matrix** after the diagrams. Each row must identify the actor, subsystem, permitted goal, authority/scope boundary, and any prerequisite.

#### 5.3 Venue workflow and activity diagrams

Review and revise at minimum:

- `chapters/03-methodology/activity-diagrams/figure-19-event-proposal-submission.puml`
- `chapters/03-methodology/activity-diagrams/figure-22-canonical-ppa-submission-and-institutional-workflow-review.puml`

Show a clear location-type branch. For managed on-campus venues, show Venue Custodian review and make its approval a prerequisite to Digital Permit issuance. Show revision and rejection outcomes, and show that a venue amendment reopens the venue-dependent task.

#### 5.4 Evaluation, analytics, and data-model diagrams

Review and revise at minimum:

- `chapters/03-methodology/activity-diagrams/figure-25-evaluation-submission-and-attendance-validation.puml`
- `chapters/03-methodology/activity-diagrams/figure-27-analytics-review-and-report-export.puml`
- `chapters/03-methodology/figures/eaes-academic-erd.puml`
- `chapters/03-methodology/figures/eaes-simplified-class-diagram.puml`

Replace the evaluation-gate flow with optional evaluation submission that does not mutate attendance. Remove sentiment fields, AI service operations, and AI query paths from the manuscript diagrams while retaining non-AI evaluation summaries and protected comments.

#### 5.5 Deployment diagram

Create a deployment diagram showing, at minimum:

- user browser/client computer;
- Android scanner device and local SQLite storage;
- web server hosting the Laravel portal/API;
- PostgreSQL database;
- Redis/queue worker when used in the planned environment;
- file/backup storage; and
- network boundaries and offline/synchronization path.

Do not include an AI provider. Label planned or recommended infrastructure honestly rather than implying it is already provisioned.

**Exit criterion:** Every diagram agrees with the prose, and every figure can be explained actor by actor or component by component without hidden role merging.

### Phase 6 — Revise the functional-test plan and appendix

**Files in scope:**

- `chapters/revision/revised-methodology-development-and-functional-test-plan.md`
- `chapters/revision/appendix-test-cases.md`

Tasks:

1. Rewrite FT-26 so it verifies a valid optional evaluation submission without changing attendance status.
2. Keep negative evaluation tests for duplicates, ineligible users, and closed periods, but do not treat non-submission as an attendance failure.
3. Add test cases that verify:
   - a successfully committed offline scan survives application restart;
   - an Android device/emulator force-stop after a confirmed scan retains the pending record;
   - an interrupted sync can be retried without loss or duplicate backend attendance;
   - a local database write failure produces no false success message; and
   - event completion or cleanup does not delete pending or failed scans.
4. State the limits clearly: uninstalling the app, clearing app data, losing the device, or corrupting storage may destroy unsynced local-only records.
5. Treat the abandoned `syncing`-row behavior as a known implementation gap to be corrected before the corresponding test can pass; do not claim it is already resolved.
6. Update the traceability matrix so each revised objective and functional requirement maps to at least one planned test or document inspection.

**Exit criterion:** The planned tests directly verify OF-02 and OF-10, and no test expects AI behavior or evaluation-gated attendance.

### Phase 7 — Conduct the conditional Chapter 1 content audit (OF-11)

This phase is a purpose-based edit, not an arbitrary page-cutting exercise.

For each Chapter 1 paragraph, classify it as:

- **Keep** — necessary to establish the local problem, affected users, objectives, scope, limitations, definitions, or conceptual framework;
- **Condense** — relevant but repetitive or more detailed than necessary;
- **Move** — useful technical, methodological, or literature content that belongs in a later chapter; or
- **Remove** — duplicated, unsupported, obsolete after the confirmed decisions, or unrelated to the objectives.

Do not remove required institutional sections. If the adviser or panel provides marked passages or a page limit, apply those instructions before finalizing this phase.

**Exit criterion:** Every retained subsection has a distinct function, repeated feature lists are reduced, and the chapter remains complete.

### Phase 8 — Run manuscript consistency and quality assurance

Perform a cross-document review for:

- `AI`, `artificial intelligence`, `sentiment`, `Gemini`, `Ollama`, `NLP`, and `query assistant`;
- `evaluation gate`, evaluation-dependent `valid` attendance, and equivalent wording;
- optional evaluation wording and separate evaluation-response reporting;
- Venue Custodian prerequisites and the managed/off-campus/online branches;
- Deployment Planning and Readiness terminology and its non-production boundary;
- distinct actor names and consistent scope descriptions;
- future-tense versus implemented-feature claims;
- figure and table numbering, titles, and in-text references;
- abbreviation definitions and operational terms;
- citation/reference correspondence; and
- objective-to-requirement-to-test traceability.

Resolve every occurrence by context. A search result is not automatically an error—for example, a limitations paragraph may correctly state that AI is excluded.

**Exit criterion:** No contradiction remains among Chapters 1–3, diagram sources, the test appendix, and the references.

### Phase 9 — Integrate into the official Word manuscript later

This phase requires separate approval after the Markdown revisions are reviewed.

Planned tasks:

1. Identify the latest official Word manuscript, currently expected to be `chapters/Official_Document/Outline_Scope_Revised.docx` unless the user designates another file.
2. Transfer only the approved Markdown content and regenerated figures.
3. Preserve required institutional formatting, captions, numbering, headers, pagination, and the table of contents.
4. Render the revised Word file to PDF/images and inspect every page for overflow, broken tables, missing figures, and caption/reference errors.
5. Produce a final panel-ready copy only after content and visual verification.

**Exit criterion:** The approved manuscript content is transferred and visually verified. Until this phase is authorized, no `.docx` file is to be changed.

## 5. Working Checklist

- [x] Phase 1 — Change dictionary recorded from the confirmed decisions
- [ ] Phase 2 — Chapter 1 Markdown revised; conceptual-framework PNG/SVG regeneration remains pending
- [x] Phase 3 — Related literature and references aligned with optional evaluation and removal of AI scope
- [x] Phase 4 — Chapter 3 methodology, requirements, deployment-readiness specifications, and fallback procedures revised; diagram production remains Phase 5
- [ ] Phase 5 — Diagrams and Actor Responsibilities Matrix revised
- [ ] Phase 6 — Functional-test plan and appendix revised
- [ ] Phase 7 — Chapter 1 content audit completed or deferred pending adviser markings
- [ ] Phase 8 — Cross-document quality assurance passed
- [ ] Adviser/panel acknowledgement recorded for decisions that remain pending
- [ ] Phase 9 — Word integration separately authorized and completed

## 6. Completion Standard

The outline revision is ready for Word integration only when:

1. all confirmed decisions appear consistently in the manuscript;
2. deferred items have not been accidentally introduced as present scope;
3. no AI feature or evaluation-attendance gate remains as a requirement;
4. the venue workflow has an unambiguous actor, decision, prerequisite, and outcome;
5. the five-phase Modified Waterfall model and deployment-readiness outputs agree across prose and diagrams;
6. the crash-retention boundary and planned tests are precise and do not overpromise recovery;
7. use cases are subsystem-based and materially different actors remain separate;
8. requirements, diagrams, and tests are traceable to the revised objectives; and
9. the paper distinguishes proposed behavior from behavior already implemented or tested.

## 7. Recommended Starting Point

Begin with **Phase 1 and Phase 2**, specifically the objectives, scope and limitations, expected outputs, operational definitions, and conceptual framework. These sections establish the contract that Chapter 3, the diagrams, and the test plan must follow.

Because the revision crosses multiple chapters and diagrams with several dependencies, following this plan is materially necessary. A mid-tier coding/reasoning model is the lowest practical tier for the full revision and consistency pass; a lightweight model is suitable only for narrow mechanical tasks such as formatting or updating a single approved caption.

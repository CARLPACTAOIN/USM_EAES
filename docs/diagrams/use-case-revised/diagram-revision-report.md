# Eventia UML Use Case Diagram Revision Report

## Purpose and Result

This report documents the revised Eventia UML use case diagram set prepared after the outline defense. The six subsystem diagrams follow the paper-first decisions recorded on October 27, 2026. They replace the legacy Mermaid specifications for manuscript revision purposes without overwriting the earlier files or changing application code, the PRD, the progress audit, or authoritative manuscript prose.

A single system-wide diagram was not generated. Showing every documented actor and goal in one boundary would be overcrowded and would conflict with the confirmed OF-08 decision to use six subsystem diagrams with materially different actors kept separate. The six diagrams collectively define the Eventia system boundary.

## Sources Reviewed

### Primary revision sources

- `docs/outline-defense-feedback-backlog.md`, especially confirmed decisions OF-02, OF-03, OF-08, OF-09, and OF-10.
- `docs/outline-paper-revision-plan.md`, especially Phase 5.2 and its six required subsystem boundaries and actor lists.
- `docs/outline-paper-revision-log.md`, which identifies the revised Markdown manuscript as the current revision work product and records diagram production as pending.
- Revised Chapter 1 Markdown sections for objectives, scope and limitations, expected outputs, operational definitions, and the conceptual framework.
- `chapters/03-methodology/chapter-3-methodology-and-project-development.md`, especially FR-01 through FR-13, role-based functional-test tables, and the Figure 17 through Figure 22 explanatory text.

### Supporting sources

- `CONTEXT.md` for settled domain terms and authority distinctions.
- Relevant role, workflow, scanner, attendance, evaluation, and analytics sections of `PRD_V1.md` only where they do not conflict with the confirmed paper revisions.
- `PRD_PROGRESS_AUDIT.md` only to identify paper-versus-implementation gaps; implementation status did not define diagram scope.
- `chapters/Official_Document/Outline_Softbound_Chapter3_Final.docx` as the latest discovered Word manuscript for conflict checking.

## Existing Diagrams Reviewed

| Existing artifact | Finding | Revision action |
|---|---|---|
| `docs/use-case-diagrams.md` Figure 1 | Shows Student only and places evaluation in the self-service diagram; omits Faculty / Staff | Replaced by Figure 17 with separate Student and Faculty / Staff actors and identity/personal goals only |
| `docs/use-case-diagrams.md` Figure 2 | Combines President and Secretary and shows internal Authority Projection generation | Replaced by Figure 18 with distinct President, Secretary, Adviser, and OSA Admin actors; internal projection generation removed |
| `docs/use-case-diagrams.md` Figure 3 | Combines organizer roles and does not preserve all scope distinctions | Replaced by Figure 19 with distinct USG, LSG, Society, Academic Unit, Office Event, Participant Organization, and HR actors |
| `docs/use-case-diagrams.md` Figure 4 | Combines institutional approvers, combines Chief Security with Venue Custodian, and shows internal approval-trail writing | Replaced by Figure 20 with distinct approval actors, a dedicated Venue Custodian goal, and no audit-writing use case |
| `docs/use-case-diagrams.md` Figure 5 | Uses a device-like `Scanner` actor and shows offline storage and attendance resolution as actor goals | Replaced by Figure 21 using the human Scanner Operator; offline work is expressed as a user goal and server-side resolution is explicitly internal |
| `docs/use-case-diagrams.md` Figure 6 | Contains evaluation-gated attendance validation, an NLP query, merged administrative actors, and no protected-comment boundary | Replaced by Figure 22 with optional evaluation, separate response status, deterministic analytics, protected comments, and no AI use cases |
| Figures embedded in `Outline_Softbound_Chapter3_Final.docx` | Figure titles and surrounding prose reflect the six-diagram sequence, but the embedded diagram content requires replacement with the revised renderings | Preserved; Word integration is outside this task and requires separate approval |

## Revised Diagram Inventory

| Figure | Subsystem boundary | PlantUML source | Rendered formats |
|---|---|---|---|
| 17 | Identity and Personal Self-Service | `figure-17-identity-and-personal-self-service.puml` | SVG and 300-DPI PNG |
| 18 | Officer and Organization Governance | `figure-18-officer-and-organization-governance.puml` | SVG and 300-DPI PNG |
| 19 | Event Proposal and PPA Management | `figure-19-event-proposal-and-ppa-management.puml` | SVG and 300-DPI PNG |
| 20 | Institutional Approval and Digital Permit | `figure-20-institutional-approval-and-digital-permit.puml` | SVG and 300-DPI PNG |
| 21 | Scanner and Attendance Management | `figure-21-scanner-and-attendance-management.puml` | SVG and 300-DPI PNG |
| 22 | Evaluation, Analytics, and Reporting | `figure-22-evaluation-analytics-and-reporting.puml` | SVG and 300-DPI PNG |

All sources use traditional actor and use-case notation, a named rectangular subsystem boundary, monochrome styling, white backgrounds, consistent Arial typography, and 300-DPI PNG output settings. PlantUML selects a compact portrait, square, or landscape arrangement according to each subsystem's actor and use-case count.

## Revision Decisions Applied

| Decision | Diagram effect |
|---|---|
| OF-02 Optional evaluation independent from attendance | Figure 22 treats evaluation as optional and does not contain attendance validation, invalidation, or evaluation-gate relationships |
| OF-03 Remove AI | Figure 22 contains deterministic summaries, protected comment review, filters, and exports only; NLP queries and sentiment classification are absent |
| OF-08 Reorganize confusing use cases | Six subsystem boundaries are used; President/Secretary, approval offices, organizer types, Scanner Operator, attendee types, and analytics viewers remain visibly distinct |
| OF-09 Venue Custodian permit prerequisite | Figure 20 gives Venue Custodian a dedicated managed-venue decision goal and states the Digital Permit gate and location-type branches |
| OF-10 Scanner crash and retention boundary | Figure 21 describes the Scanner Operator's offline and synchronization goals and states the committed-SQLite durability boundary without presenting storage mechanics as a separate actor |

## UML Relationship Review

Most relationships are direct actor-to-use-case associations. Generalization is used only for documented role families where concrete actors share the parent actor's goals while retaining their distinct names and scope boundaries. Figure 20 uses `<<include>>` only where completing final OSA approval or confirming managed venue use necessarily records an allowed task decision. No `<<extend>>` relationship was added because the revised manuscript does not establish an optional extension with a sufficiently precise extension point.

## Consistency Validation

| Check | Result |
|---|---|
| Every actor appears in the revised diagram plan or supporting revised manuscript terminology | Pass |
| Every use case is supported by the revised manuscript, confirmed decision baseline, or non-conflicting role scope documentation | Pass |
| Each diagram has one named Eventia subsystem boundary | Pass |
| Actor associations preserve organization, office, event, participation, HR, or assigned-task scope | Pass |
| Managed on-campus venue approval is shown as a permit prerequisite | Pass |
| Off-campus evidence, online-event exemption, and participant venue inheritance are stated | Pass |
| Evaluation is optional and attendance-independent | Pass |
| AI sentiment and natural-language query functions are absent | Pass |
| Internal audit writing, queue jobs, persistence, and official attendance resolution are not primary actor goals | Pass |
| PlantUML source parses and renders to SVG and PNG | Pass with PlantUML 1.2026.9 |
| Rendered labels are readable and non-overlapping | Pass after full-image inspection of all six PNG files |

## Identified Conflicts and Unresolved Questions

1. **Latest Word manuscript retains stale AI content.** `Outline_Softbound_Chapter3_Final.docx` includes revised optional-evaluation, Venue Custodian, deployment-readiness, and six-use-case-diagram text, but it also still contains an AI-assisted expected output and AI/sentiment literature and references. This conflicts with confirmed OF-03 and the revised Markdown manuscript. The diagrams follow OF-03 and contain no AI actor goal. The Word manuscript requires a later controlled cleanup rather than diagram changes.
2. **Adviser or panel acknowledgement remains pending.** The backlog records external acknowledgement as pending for OF-02, OF-03, OF-07, and OF-09. The diagram set reflects the proponent-confirmed outline-revision baseline and should be reviewed with the adviser before final paper integration.
3. **Attendance completion criteria remain unresolved.** The institution has not yet defined the exact rule for credited or complete attendance across Time-In, Time-Out, days, and sessions. The diagrams therefore show capture, history, and reporting goals without encoding a disputed completion rule.
4. **Venue-to-custodian office mapping is unspecified.** The required Venue Custodian actor and decision are clear, but the responsible custodian office for each managed venue still requires institutional confirmation. The diagram intentionally uses the generic documented actor.
5. **OSA scanner oversight is conditional.** The Phase 5.2 plan includes OSA Admin where applicable. Figure 21 limits OSA to status oversight and does not grant ordinary organizer-owned assignment authority.

## Other Diagram Work Still Required by the Revision Plan

The following non-use-case diagrams remain outside this deliverable but still require revision or generation before the manuscript is fully aligned:

- Modified Waterfall diagram with Phase 5 Deployment Planning and Readiness.
- Regenerated conceptual-framework SVG and PNG from the revised Mermaid source.
- Event proposal and institutional workflow activity diagrams with the managed/on-campus, off-campus, online, and venue-amendment branches.
- Optional evaluation activity diagram with no attendance mutation.
- Analytics activity diagram with no AI path.
- Academic ERD and simplified class diagram with no sentiment fields or AI service operations.
- Deployment diagram showing browser, Android scanner and SQLite, Laravel portal/API, PostgreSQL, Redis/worker, file/backup storage, network boundaries, and offline/later-sync paths.

## Regeneration

Render every source with PlantUML 1.2026.9 or a compatible later version. The source files request 300-DPI PNG output and render directly to SVG without raster conversion. If a renderer enforces the default 4096-pixel canvas, set `PLANTUML_LIMIT_SIZE=16384` before rendering so high-resolution output is not clipped. Future revisions should edit the `.puml` files first, regenerate both formats, and repeat syntax and visual validation before inserting the figures into the manuscript.

# Eventia manuscript independent second review

Reviewed the revised Outline_Softbound_Final.docx against the backup, supplied PDF, diagram assets and generators, Laravel and Flutter source, targeted PRD sections, and the first audit. Page numbers below are printed page numbers. The supplied PDF has 273 physical pages and the body starts on physical page 16. DOCX paragraph numbers (¶) count top-level paragraphs in word/document.xml from one, including empty paragraphs and excluding table cells. A location such as “Table 44, A3” refers to the printed specification.

High findings affect an authorization boundary, a required operational outcome, or the accuracy of a primary workflow. Medium findings affect technical traceability or a meaningful requirement. Low findings affect documentary evidence, navigation, or presentation.

## Findings

### V-01 — High — Security revocation blocks earlier captures too

**Location.** FR-07 (p. 69), UC-33 A3 (Table 44), UC-37, UC-42 A3 (Table 53), Figures 59 and 62, and FT-16.

**Evidence.** DOCX ¶670 and UC-33 explicitly allow pre-revocation uploads. Security revocation and routine closure are distinct actions in Web/app/Livewire/Dashboard/EventScannerAccess.php:180–235 and Web/app/Services/ScannerAssignmentService.php:109–149. Sync authorizes the session before evaluating items or receipts (Web/app/Http/Controllers/Api/AttendanceSyncController.php:103–125). Web/app/Services/ScannerSessionService.php:305–332 rejects security and unresolved legacy closures and checks the deadline, and lines 345–356 check the original device. Web/app/Models/ScannerSession.php:107–117 requires a routine closure timestamp and bound device. AttendanceSyncController.php:197–205 excludes captures at or after either routine cutoff. PRD_V1.md:184–192 specifies a deployment-wide 72-hour default from the final scheduled session. Figure 59 already shows the correct server-level distinction, but places the block in the operator lane. Figure 62 sends every session denial down “Retry later.” FT-16 checks activation alone.

**Required correction.** Allow only eligible pre-routine-closure uploads on the original device within grace. State that security revocation, including an escalation from routine closure, blocks any further upload through that session, including earlier local captures. Distinguish server enforcement from offline client awareness, which requires contact. Show terminal authorization and retryable transport outcomes separately, retain unconfirmed local evidence, document scoped legacy review and lost-device receipt reconciliation, and cover closure, cutoff equality, wrong device, expiry and revocation with separate planned checks.

### V-02 — Medium — Offline capture and hydration contracts are overstated or incomplete

**Location.** FR-08 (p. 69), UC-38 through UC-41 (Tables 49–52), Figures 60–61.

**Evidence.** UC-41 promises “zero-loss capture” and UC-39/40 suggest offline status or sync grace can permit a new capture. Application/lib/features/scanner/presentation/scanner_controller.dart:141–142,450–521 samples a process-valid time anchor and checks capture readiness before either QR or manual entry. Web/app/Http/Controllers/Api/AttendanceSyncController.php:174–208 validates anchor ID and elapsed time and applies a limited legacy cutover exception. FT-34 only verifies persistence of a committed scan after restart. UC-38 step 4 adds roster version metadata although AttendanceSyncController.php:39–59 returns ordinary scoped JSON and Application/lib/features/scanner/data/scanner_api_client.dart:37–49 reads its roster. PRD_V1.md:129–144 describes a gzip and footprint target. The proposed topology alone supplies no evidence that production transfer meets it.

**Required correction.** Describe retained, committed scans and blocked unsaved captures, along with the online revalidation needed for new captures after process restart. State the anchor evidence recorded with each new capture, the distinction between a capture window and upload grace, and the limited legacy exception. Describe the observed JSON hydration contract. Treat transfer compression and related timing as deployment requirements to verify and drop the roster-version claim unless an implemented contract is identified.

### V-03 — Medium — Assignment creation and conflicting activation follow different rules from the prose

**Location.** UC-33, UC-37, Figures 59–60 and Table 11 Scanner Manager row.

**Evidence.** Figure 59 says “Create or update assignment with device limit” and UC-33 allows reuse of an active duplicate. The dashboard calls a create path with maxDevices set to one (Web/app/Livewire/Dashboard/EventScannerAccess.php:112–173). Web/app/Services/ScannerAssignmentService.php:75–88,521–548 checks duplicates, then creates. The alternate web controller can persist a larger max_devices (Web/app/Http/Controllers/Web/DashboardController.php:1060–1110), but the mobile activation route denies another live device or another active assignment for the operator, resumes the same device with a token reissue, and refuses a previously closed device on that assignment (Web/app/Http/Controllers/Api/ScannerAssignmentController.php:118–171,300–336). UC-37 step 3 suggests automatic revocation of an incompatible session.

**Required correction.** Show create and duplicate denial on the dashboard path. Show one active device per assignment, denial for conflicting active sessions, same-device resume, and separately authorized closure or revocation before a replacement activation. Avoid presenting max_devices as an effective multi-device control. If the alternate endpoint remains documented as providing a configurable limit, record the disparity in 04.

### V-04 — High — Evaluation eligibility and opening gaps are only partly recorded

**Location.** FR-10, UC-44, Figure 65, FT-27, and 04 G-1/G-2.

**Evidence.** The direct web GET computes window status from the closing time alone and does not check attendance before returning the view. The web POST checks attendance but calls only isClosed (Web/app/Http/Controllers/Web/PortalController.php:147–165,188–218). Web/app/Support/EvaluationWindow.php:37–51 also defines isOpen using the closing boundary alone. The API checks the deadline and existing response and then inserts (Web/app/Http/Controllers/Api/EvaluationController.php:40–89). Its route adds tenant permission, which does not establish attendance or lifecycle opening (Web/routes/api.php:55–56 and Web/app/Http/Middleware/TenantScopeMiddleware.php:29–33,66–75). Lifecycle computation has a separate post-event opening check (Web/app/Services/EventLifecycleService.php:95–111). The API and web duplicate checks are separate from insertion and the base evaluation migration defines no event/student uniqueness constraint (Web/database/migrations/0001_01_01_000003_create_usm_tables.php:133–146). The duplicate race is a static inference.

**Required correction.** Keep the approved attendee-only, bounded, one-response requirement. Label intended versus observed enforcement wherever the flow is described as implemented, and extend G-1 to cover premature web form display and web submission as well as the API. Keep G-2 open until durable uniqueness and concurrent behavior are verified.

### V-05 — High — Evaluation response rates can use different populations for numerator and denominator

**Location.** UC-47 (Table 58), evaluation analytics narrative, and 04 G-1/G-2.

**Evidence.** Web/app/Support/EvaluationEligibility.php:12–17 counts any attendance record for submission eligibility. Web/app/Services/EventAnalyticsService.php:44–56,211–238 counts non-null Time-In for the attended denominator but loads the event's evaluations without applying that criterion. Lines 281–317 count all distinct evaluators in the attended-rate numerator, and lines 726–729 do not cap the ratio. Static consequence: if enough Time-Out-only or otherwise ineligible respondents exist alongside a positive attended denominator, the computed attended response rate can exceed 100%. No live occurrence is asserted.

**Required correction.** Record the population mismatch separately in 04. Define the displayed denominator and require its matching eligible population in the numerator if the label remains attendee response rate. Add planned coverage for Time-Out-only records, respondents outside the denominator and an empty denominator.

### V-06 — Medium — Evaluation test design still combines independent outcomes

**Location.** Appendix B, FT-26 and FT-27 (pp. 244–245).

**Evidence.** FT-26 compares before and after submission, which corrects the retired attendance gate, but has no eligible non-submission observation. FT-27 still combines duplicate, ineligible and late conditions in a single precondition and expected result (DOCX FT-27 table, rows 1–4). Web/app/Http/Controllers/Web/PortalController.php:196–218 and Web/app/Http/Controllers/Api/EvaluationController.php:51–89 have different guards. The opening boundary is an independent rule in PRD_V1.md:232–237.

**Required correction.** Add an eligible non-submission run that checks unchanged attendance. Give duplicate, ineligible, pre-opening and late scenarios distinct executions and verdicts. Exercise the web form, web submission and API where each requirement applies. The existing FT-27 identifier can contain parameterized subcases.

### V-07 — High — Ordinary sign-in does not grant all pictured self-service and review paths

**Location.** Table 11 Faculty / Staff, Adviser and Chief Security rows, Figures 31, 34, 36 and 47, UC-01/03/04/05/25–28/44/45, and 04 G-3.

**Evidence.** Web/app/Http/Controllers/Auth/GoogleAuthController.php:85–104 redirects handled administrators and Venue Custodians, then signs out users who lack the Student role. Faculty-only and Chief-Security-only accounts are absent from the handled branches. The web portal routes, including evaluation status, expressly require Student (Web/routes/web.php:53–66). Task assignment and web session establishment are separate checks (Web/app/Services/ProposalWorkflowTaskService.php:382–449,671–685). Figure 47 shows the fallback, while Figures 31 and 36 and the matrix present the affected web goals unconditionally. G-3 includes UC-02, which is Student-only in the manuscript, and omits UC-45.

**Required correction.** Qualify affected actor goals and document the actual sign-in prerequisite and current implementation gap consistently. Correct the G-3 use-case references, include response status and distinguish a separately handled role from authority to decide the exact task. Preserve the manuscript's approved scope exclusions.

### V-08 — Medium — Scanner management, scoped delegation and OSA oversight are conflated

**Location.** Table 11 OSA Admin, Participant Organization Admin, Scanner Manager and Organization Admin rows, UC-33–35 and Figure 35.

**Evidence.** Scope management requires assign-scanners-own, the precise School Year and the owner derived from capture mode, including delegated, organizer or scoped participant authority (Web/app/Livewire/Dashboard/EventScannerAccess.php:456–472,500–521 and Web/app/Services/ParticipationScopeService.php:365–415). The seeded OSA role lacks that ordinary scanner-management permission (Web/database/seeders/RolePermissionSeeder.php:64–92), but can view aggregate scanner evidence on the event analytics page and act on unmatched QR records where authorized (Web/resources/views/dashboard/analytics/event.blade.php:1360–1395 and Web/app/Http/Controllers/Web/DashboardController.php:1673–1694). UC-34 gives managers and OSA one detailed flow with receipt and operational review even though the managed receipt/loss actions use the separate scanner-management path (EventScannerAccess.php:246–265).

**Required correction.** Describe the qualified participant or delegated administrator who can also act as Scanner Manager, and distinguish the manager's detailed actions from OSA event-level read-only telemetry and OSA unmatched-QR authority. Specify the actual visibility guard for unmatched QR records. Keep individual receipt review and loss action in the properly scoped management path.

### V-09 — Medium — Governance actor rows and diagram disagree with authorization

**Location.** Figure 32, Table 11 governance rows and UC-06–11 (especially Tables 18–21).

**Evidence.** Figure 32 omits the OSA links to drafting and submission although its narrative and UC-06/07 include OSA (docs/diagrams/manuscript/src/usecases.py:64–68). UC-08/09 list OSA but give an Adviser relationship as an unconditional prerequisite. Web/app/Services/OfficerRosters/OfficerRosterAuthorization.php:18–43,131–166 checks OSA independently of the Adviser path. Lines 170–195 also permit an active verified Adviser and OSA to submit an officer change, whereas UC-10 and the diagram show only President and Secretary.

**Required correction.** Align the matrix, Figure 32 and UC-06–11 with OSA preparation and verification, conditional Adviser preparation, and the code's allowed officer-change initiators. Describe actor-specific prerequisites and the active or transition-valid authority checks.

### V-10 — High — Task decisions are misrepresented as an OSA-only or free-standing waiver

**Location.** Figure 34, OSA Reviewer row in Table 11, UC-25–31 and Figure 54.

**Evidence.** Figure 34 connects Venue Custodian only to UC-32 and OSA Reviewer only to UC-29–31 even though UC-25–28 list both among the exact-task actors (docs/diagrams/manuscript/src/usecases.py:77–83). UC-30 casts Not Required as an OSA-only decision with a mandatory reason. Web/app/Services/ProposalWorkflowTaskService.php:671–721 requires the resolved actor and an available optional or specially configured task. It bars manual Not Required for fixed Custodian and submitter-based Organization Head steps and requires remarks for rejection and revision requests. The web request also requires remarks for those two outcomes (Web/app/Http/Requests/DecideWorkflowTaskRequest.php:30–48). System non-applicability is handled on a separate path (Web/app/Services/ProposalWorkflowService.php:223–236,875–885).

**Required correction.** Model Not Required as a configured decision by the exact authorized task assignee and distinguish system-recorded non-applicability. Remove the mandatory-reason implementation claim or identify it as an unimplemented proposed rule. Connect both actor types to their shared exact-task goals and retain distinct reassignment, venue and final approval authority.

### V-11 — Medium — The proposed process overgeneralizes approval and endorsement

**Location.** Figure 2 (p. 12) and Figure 52 (p. 205).

**Evidence.** docs/diagrams/manuscript/src/overview_figs.py:6–17 gives the combined revision/rejection action one outgoing edge back to preparation, so the printed flow has no terminal rejection branch. It routes an approval directly to permit issuance with the other gates only in the destination label. Figure 52 presents President endorsement or assignment for every organizer (docs/diagrams/manuscript/src/activity_defs.py:49–57). Web/app/Models/ProposalProcessStep.php:32–38 and Web/app/Services/ProposalWorkflowService.php:875–885 limit Organization Head endorsement by organizer type. WorkflowTaskService.php:246–354 distinguishes rejection, return and approval, and EventPermitService.php:97–131,281–336 verifies the terminal organizer gate.

**Required correction.** Give revision a return path to the existing workflow and rejection its own terminal state. Show the latest required tasks and final OSA gate before issuance. In Figure 52, branch on applicable organization type before applying the President submission rule.

### V-12 — Medium — Venue and permit diagrams omit boundaries represented in code

**Location.** Figures 53, 56 and 58 (pp. 206, 209 and 211), UC-31 and UC-32.

**Evidence.** Figure 53 shows three parent event venue branches, with no explicit scope limit or participant inheritance. Figure 58 supplies inherited parent details without making the inherited venue and no independent Custodian decision explicit (docs/diagrams/manuscript/src/activity_defs.py:59–69,105–111). Figure 56 shows tasks, revision state and locked form, omitting the separate recheck of proposal readiness including off-campus evidence (activity_defs.py:89–96 and Web/app/Services/EventPermitService.php:107–125). On-campus catalog eligibility, off-campus address, confirming office/date/private evidence, and online details are separately validated in Web/app/Services/EventProposalSubmissionGuard.php:158–287. System non-applicability for an inherited venue is visible in Web/app/Services/ProposalWorkflowService.php:199–236.

**Required correction.** Label Figure 53 as organizer routing and cross-reference the participant inheritance branch, or draw it explicitly. Show the separate readiness and location evidence check before issuance and distinguish automatic non-applicability from an assigned venue decision.

### V-13 — Medium — Comments, export and filtering describe authorization or behavior beyond the endpoint

**Location.** UC-48–50 (Tables 59–61), FR-12, Figures 36 and 66.

**Evidence.** UC-48 still states a comment-view permission and a supported comment-filter action. UC-50 says an export permission is required for the exact scope. The event view authorizes once and adds comments and written answers without a separate permission or filter (Web/app/Http/Controllers/Web/EventAnalyticsController.php:15–36 and Web/resources/views/dashboard/analytics/event.blade.php:1268–1304). Web/app/Support/EventTenantScope.php:34–51 uses OSA or exact event organization on this path. Web/app/Http/Controllers/Web/EventExportController.php:21–84 checks an active admin scope, exact event access for ordinary admins, and non-draft status for OSA. Web/app/Support/EventExportData.php:21–71 builds the whole authorized event dataset. The event page builds the summary before passing separate participant-row filters (EventAnalyticsController.php:17–36 and Web/app/Services/EventAnalyticsService.php:72–151). The overview's hierarchy filters follow a different path (Web/app/Http/Controllers/Web/AnalyticsOverviewController.php:26–106).

**Required correction.** Describe event-level authorization and the named respondents visible in the authorized web view. Clarify that participant-scope ownership alone does not grant the parent event's detailed view or export. Distinguish overview filters, event participant list filters and unfiltered exports. Keep 04 C-5 for the policy decision on named written feedback.

### V-14 — Medium — Notification scope and the email activity diagram merge distinct channels

**Location.** FR-13 (p. 70), FT-30 and FT-37, Figures 5 and 67, and 04 C-8.

**Evidence.** FR-13 promises notification delivery or display for proposal, approval, scanner, attendance and evaluation without defining those triggers or recipients. Figure 67 sends a workflow event or an evaluation opening through an in-app notification step before email (docs/diagrams/manuscript/src/activity_defs.py:177–188). Workflow notifications schedule the in-app write and enqueue workflow email (Web/app/Services/EventNotificationService.php:633–670). Evaluation opening follows a separate scheduler-to-eligible-student-email path (Web/routes/console.php:41–46,187–191 and Web/app/Services/EmailDeliveryService.php:64–128). Delivery is configurable and quota- and recipient-gated (EmailDeliveryService.php:145–185,290–351 and Web/config/services.php:49–56). Scanner state and receipts use operational views and API responses. No corresponding automatic scanner/attendance notification trigger was found in the traced paths.

**Required correction.** Enumerate the notified events, recipients and channels, with independent branches for workflow and evaluation email. Distinguish status surfaces, durable enqueue, SMTP acceptance and controlled mailbox receipt. Cite the quota policy or show it by reference in the proposed topology. Keep FT-37's mailbox check as a planned execution.

### V-15 — Medium — Physical ERDs omit central multipart identity constraints

**Location.** Figures 19, 23, 25, 28 and 30 (pp. 95, 99, 101, 104, 105).

**Evidence.** docs/diagrams/manuscript/src/schema.sql:1–5 exports individual column PK/FK and single-column, unconditional uniqueness. docs/diagrams/manuscript/src/erd.py:34–50,103–120 uses those flags for key and multiplicity labels. Thus the diagrams omit program-code uniqueness within department (Web/database/migrations/2026_09_28_235340_enforce_department_owned_program_integrity.php:48–54), permit version uniqueness within event (2026_09_13_152612_create_event_permit_versions_table.php:36), the optional scope-key versus single organizer-run identity (2026_09_28_151022_add_participation_scope_to_proposal_workflow_runs_table.php:22–27), attendance scope/session and legacy partial identities (2026_09_17_235712_create_event_day_sessions_table.php:69–74), and email user/delivery-key identity (2026_11_30_142200_create_email_deliveries_table.php:31). The program code is no longer erroneously a standalone unique key.

**Required correction.** Add a constraint legend or companion keyed notes for the selected composite and partial identities. Separate ordinary FK cardinality from conditional uniqueness. Keep the zero-or-many evaluation relationship until its database constraint changes.

### V-16 — Medium — Some ERD and class relationships and types disagree with the models

**Location.** Figures 18, 27, 37, 41, 43 and 46.

**Evidence.** Figure 18 routes one optional workflow run directly to a packet with one optional packet per run (docs/diagrams/manuscript/src/overview.py:30–33). The physical tables relate these through the event and optional Participation Scope, without a direct run/packet FK (docs/diagrams/manuscript/src/schema.txt:6,40). Figure 27's raw scan time-anchor identifier is a nullable UUID without an FK (Web/database/migrations/2026_11_24_234233_add_anchor_evidence_to_raw_scans.php:16), validated by the controller for the current scanner session (AttendanceSyncController.php:128–135,174–189). Figure 37 makes a membership's organization optional (docs/diagrams/manuscript/src/classes.py:89,107), whereas the required organization_id and BelongsTo are in Web/database/migrations/2026_07_03_000001_add_participation_scopes_memberships_and_hr_domain.php:21–25 and Web/app/Models/OrganizationMembership.php:43–46. Figure 41 labels assigned_scope as JSON (classes.py:201), which is defined as nullable string (Web/database/migrations/2026_09_26_180000_create_proposal_workflow_tables.php:118). Figure 46 labels nullable OfflineScan evidence fields as non-nullable (classes.py:332 and Application/lib/features/scanner/domain/offline_scan.dart:25–44).

**Required correction.** Label logical links as such and include the two physical parent relationships. Correct the membership multiplicity, task type and field nullability, and use the same convention throughout the class panels. Preserve nullable historical scanner fields. In a further pass, distinguish abbreviated operation listings from full method signatures.

### V-17 — Low — ERD panel descriptions mislocate entities and hide model distinctions

**Location.** Figure 28 narrative (p. 104), class-diagram introduction (p. 188), and Figure 17 (p. 92).

**Evidence.** Figure 28's prose says it details the attendance outbox. Figure 28's generator includes raw_scans, pending_student_links, attendance_records and reference tables. The outbox is in Figure 30 (docs/diagrams/manuscript/src/erd.py:132–135). DOCX ¶1051 says all classes outside four stated stereotypes are stored records, although Figure 46 includes interfaces and nonpersistent application objects (classes.py:329–352). The Figure 17 layer diagram places SQLite in a common data layer whose only depicted route runs through backend processing (docs/diagrams/manuscript/src/overview_figs.py:97–117). Figure 5 and scanner source show the direct mobile-to-SQLite write (Application/lib/features/scanner/presentation/scanner_controller.dart:568–591).

**Required correction.** Cite Figure 30 for the outbox, define the UML interfaces and application objects accurately, and draw or label the direct on-device data path in Figure 17.

### V-18 — Low — Rendered pagination is correct but editable navigation remains fragile

**Location.** DOCX front matter, Figure 1 and Tables 11–63.

**Evidence.** Number and caption comparisons against n.pdf found the printed Table 1–63, Figure 1–68 and TOC/List page targets at their expected pages. All 124 Related Use Cases ID occurrences resolve to a defined use case, and the 51 diagram IDs match the specifications. UC-34 has one punctuation-only title variation in Figure 35. DOCX ¶167–168 are literal TOC text and page numbers for Use Case Specification and Class Diagram, without PAGEREF fields. The list cells are static generated values and the use-case captions literal numbers (docs/documentation-audit/tools/revise.py:388–437,455–510). Figure 1 still uses an anchored caption, whose alternate representations are both present in XML at ¶213 and render as one caption.

**Required correction.** Unify the caption and TOC field strategy or formally make the static regeneration step part of pagination. Use a single caption placement and consistent UC-34 title across Word, lists and diagrams. Recheck final pagination after edits.

### V-19 — Medium — The gap ledger overlooks measurable requirements already in the PRD

**Location.** Requirements and deployment methodology (pp. 67–80) and 04 C-6.

**Evidence.** docs/documentation-audit/04-unresolved-issues.md:22 says no measurable non-functional requirements are stated. The manuscript does omit measurable acceptance criteria, but PRD_V1.md:129–144,591–599 already states the under-three-second hydration objective for its specified workload and transfer assumptions, SQLite commits under 100 ms during continuous scanning, and 2,000 scans per minute for bulk sync. PRD_PROGRESS_AUDIT.md:206–214 documents engineering controls and a contention suite. Those entries do not establish the three quantitative outcomes. Appendix B has functional cases and 04 C-14 records manuscript tests as unexecuted.

**Required correction.** Distinguish omission from the manuscript from absence in product requirements. Bring across the in-scope targets as unverified engineering criteria or record their intentional exclusion and the evidence required for a later performance check. Keep Table 10 sizing and monitoring explicitly proposed.

### V-20 — Medium — Proposal and scanner tests still need reproducible branch evidence

**Location.** FT-36 and FT-38–40 (pp. 252–256), Appendix C (pp. 257–258), and 04 G-4/G-5.

**Evidence.** FT-36 still permits selecting either link or flag and uses one combined expected outcome. The code links and queues resolution on one path, while flagging writes an audit row and leaves the raw scan without student assignment (Web/app/Http/Controllers/Web/DashboardController.php:1203–1297). Web/app/Services/EventLifecycleService.php:186–204 blocks completion for unresolved raw scans, and the web/API audit changes preserve QR values (DashboardController.php:1243–1250,1287–1295 and Web/app/Http/Controllers/Api/PendingStudentLinkController.php:89–97,143–151). FT-38 directs a repeat after transition closure without explicitly proving that the same previous-year action was permitted during the open transition. FT-39 expects a scanner restriction lasting until a new permit version is issued but ends after requesting amendment. Appendix C adds build, result, verdict, evidence and disposition but has no separate environment or conditions field (docs/documentation-audit/tools/revise.py:380–389).

**Required correction.** Give link, flag and out-of-scope actions distinct executions and inspect lifecycle and audit outcomes. Retain G-4/G-5, and do not claim terminal event processing from a flagged link. Explicitly execute the positive transition case and run the amended proposal through subsequent reviews to observe the new version. Record environment and conditions in the regression template.

### V-21 — Low — Screenshot and schedule presentation still need confirmation

**Location.** Figures 11, 12, 15 and 68, and 04 C-2/C-4/C-13.

**Evidence.** n.pdf pp. 86–87 show the older scanner interface and a flattened mask over the ID card. The original unmasked Figure 12 asset's bytes are absent from the revised DOCX media. Page 90 visibly compresses export-card text into narrow columns. Figure 68's generator uses approximate within-phase bars and milestone labels that read “Functional testing complete” and “Readiness package complete” (docs/diagrams/manuscript/src/gantt.py:4–8). The body describes a schedule (DOCX ¶1160) and docs/documentation-audit/04-unresolved-issues.md:20,29–30 explicitly records the remaining evidence issues. No completion claim was inferred from the planned chart alone.

**Required correction.** Recapture scanner screens from the accepted Android build with synthetic data. Recapture or crop the export view so the card wording is legible. Explicitly mark the Gantt dates as planned milestones and retain the approval check before substituting activities or dates.

### V-22 — Low — A retained reference misspells the lead author's name

**Location.** QR-Based Attendance Capture and Record Integrity (DOCX ¶401) and Literature Cited (¶1203).

**Evidence.** The manuscript spells the lead author of Design of QR Based Smart Student Attendance System “Sai Harshit Reddy.” The conference's accepted-paper abstract lists Sangu Venkata Sai Harsith Reddy. The paper title and topic are corroborated, and the issue is author attribution. [ICAIC 2023 conference abstract book](https://icaic.gyancity.com/ICAIC_2023.pdf).

**Required correction.** Match the spelling “Harsith” in both places and confirm initials, name order and final author order against the publisher citation export.

### V-23 — Low — Local evidence and planned test language need clearer provenance

**Location.** Introduction and Statement of the Problem (DOCX ¶197–198 and ¶207), Figure 1, scope (¶274), methodology (¶437), and 04 C-14.

**Evidence.** The introduction attributes central observations to interviews with the OSA head but provides no dated, traceable source in those paragraphs or the supplied appendices. The manuscript says results “are recorded” and that resulting records “document” outcomes, while Appendix B contains expected outcomes and Appendix C is blank. docs/documentation-audit/04-unresolved-issues.md:30 explicitly records that manuscript tests have not been executed. Repository verification records have a separate scope, such as docs/issue-91-verification.md.

**Required correction.** Add a permissible date or requirements-evidence locator for the interviews and identify which observations come from them. Keep the planned manuscript execution and any separately cited engineering verification distinct. The supplied files do not establish that any claim was fabricated.

## Checks completed and limits

- The general objective and all eight specific objectives match the backup verbatim (revised ¶237–246 and backup ¶235–244). Preserve them during corrections.
- UC-01–51 occur exactly once in the specifications and in the six use-case diagram definitions. The existing Related Use Cases references resolve to the intended IDs, including shortened names. The PDF contains Tables 1–63 and Figures 1–68 in sequence. The TOC and both lists were checked against matching PDF heading or caption pages. ST-01–10 and FT-01–40 are consecutive.
- Reviewed the 13 ERDs, 10 class figures, 21 activities, six use-case figures and proposed process, deployment, architecture and Gantt figures through source and PDF renders. All 54 generated PNG assets match embedded DOCX media byte for byte. The supplied PDF contact sheets and selected detail renders showed no page-edge crop of the generated diagram labels or boxes. Source SVG text bounds were also checked. Dense diagrams use small print labels, and Figure 15 has the confirmed screenshot issue reported above. This was a page-fit review with selected enlarged inspection, without a physical print proof.
- No literal HR terminology or named AI provider was found in the manuscript text or presented diagram sources. The references to AI in the declaration, scope exclusions and a cited conference title are distinct from product integrations. The missing manuscript disclosure remains C-1. The legacy worker and retired job in C-10 are source artifacts.
- All 23 retained bibliography entries map to manuscript citations. Selected external metadata and cited research claims were cross-checked using publisher, research repository and conference sources. Some IEEE publisher pages limited access and a full-text source-by-source validation was outside the observed evidence. No fabricated bibliography or functional-test results were identified.
- The implementation findings are based on static inspection and existing test source, without a live database, SMTP test or application test execution. G-4/G-5 are consistent with the traced paths. C-12 is a local database observation from the previous audit. Migration source confirms its definition and does not establish the local migration state on this review. C-3, C-4, C-5, C-7, C-9 and C-11 remain confirmation items under their stated scope. The additional omissions and incorrect ledger references are identified in V-03–05, V-07, V-14 and V-19.

## EA-01 through EA-42 disposition

“Partial” means some prior corrective work is visible and a remainder requires correction or explicit recording. “Recorded” points to the existing 04 ledger. Statuses below are based on the revised artifact and code.

| Item | Status | Evidence or remaining action |
| --- | --- | --- |
| EA-01 | Partial | Figures 2 and 65 separate optional feedback from attendance. Figure 2 still conflates revision and rejection and compresses the permit gate. V-11. |
| EA-02 | Partial | FT-26 checks unchanged attendance after submission. Add eligible non-submission and distinct FT-27 runs. V-06. |
| EA-03 | Recorded, incomplete | 04 G-1 identifies API eligibility/opening and web display attendance omissions. Add web opening enforcement gaps. V-04. |
| EA-04 | Recorded | 04 G-2 correctly records the response uniqueness gap. V-04. |
| EA-05 | Resolved with confirmations | Figures 6–10 and 13–16 now show current-style Eventia paths, task detail and aggregate exports. 04 C-3/C-13 remain. |
| EA-06 | Partial, recorded | The problematic Figure 12 media was replaced with a flattened mask. 04 C-2 requires synthetic current captures and C-3 covers demo confirmation. V-21. |
| EA-07 | Partial | Figures 19, 22, 28 and 29 show the corrected physical columns and nullable venue. Composite/partial identities remain missing. V-15. |
| EA-08 | Resolved with a placement correction | Figures 18–30 provide the requested module diagrams. The Figure 28 narrative needs to point to Figure 30 for the outbox. V-17. |
| EA-09 | Partial | Retired methods and fields were removed. Figures 37, 41 and 46 still contain type or multiplicity errors. V-16–17. |
| EA-10 | Resolved | Figure 51 separates draft, invalid publication, successful publication and retirement. |
| EA-11 | Partial | Figures 52–57 now show revision, amendment and location branches. Correct the overview terminal rejection, endorsement applicability and permit recheck. V-11–12. |
| EA-12 | Open | FR-07 and UC-33/42 have incorrect revocation wording and omit important boundary checks. V-01 and V-03. |
| EA-13 | Resolved on the original issue | FR-09 and Figures 62–64 separate receipt, queued resolution and unmatched-QR handling. Correct the authorization failure branch separately in V-01. |
| EA-14 | Recorded, references need correction | 04 G-3 identifies the login gap. Qualify the affected matrix/specification paths and include UC-45. V-07. |
| EA-15 | Recorded | 04 G-4 records completion blocking after flagging. V-20. |
| EA-16 | Resolved | Excluded HR terminology did not appear in the reviewed text/diagram sources. The two removed cases are absent and remaining IDs are contiguous. |
| EA-17 | Partial | Table 11 and distinct actors are present. Correct missing and conflated links and their scope boundaries. V-07–10. |
| EA-18 | Resolved on the original issue | UC-31, FR-04 and FT-31–33 now describe automatic Not Required and submission-time evidence blocking. Add clearer inherited routing. V-12. |
| EA-19 | Partial | FR-04/05, Figure 55 and the use cases add endorsement and structured revision. Qualify endorsement by organization type in Figure 52. V-11. |
| EA-20 | Resolved | FR-10, UC-44 and Figure 65 distinguish custom questions and the optional overall comment. |
| EA-21 | Partial, recorded | Masking and threshold claims were removed. 04 C-5 records name visibility. UC-48 still asserts an independent permission and filtering. V-13. |
| EA-22 | Partial | FR-12, UC-50 and Figure 66 describe unfiltered aggregate event reports. Clarify actual authority and views. V-13. |
| EA-23 | Resolved on local backlog visibility | UC-34 explicitly keeps pending local records on the device. Distinguish OSA and managed-session access. V-08. |
| EA-24 | Resolved in the plan | FT-24 covers an upload interrupted by application closure and a lost post-commit response. Execution remains C-14. |
| EA-25 | Recorded, incomplete | 04 C-8 covers mailbox and trigger uncertainty. FR-13 and Figure 67 still need the actual trigger and channel distinction. V-14. |
| EA-26 | Partial | Figure 5/Table 10 include OAuth, SMTP, scheduler, workers and local SQLite. Clarify email dispatch and quota by reference. V-14. |
| EA-27 | Resolved, residual recorded | Table 7 lists Laravel 12 and Dart 3.10.7. Table 10 uses schedule:work. Legacy worker is 04 C-10. |
| EA-28 | Recorded, incomplete | 04 C-6 records the omission from the manuscript. The PRD already supplies measurable values. V-19. |
| EA-29 | Recorded | Figure 68 reflects the functional-only scope and 04 C-4 records approval and approximate bars. V-21. |
| EA-30 | Partial | Appendix C adds most required fields. Capture execution environment and conditions as well. V-20. |
| EA-31 | Partial | FT-31–33 and FT-38–40 add coverage. Positive transition and permit reissuance steps need completion. V-20. |
| EA-32 | Resolved on evidence/completion wording | FR-09, glossary and Figure 63 separate evidence, completion and punctuality. Add the database identities to the ERD notes. V-15. |
| EA-33 | Partial | Figure 61 shows trusted time and commit failure. The scanner use cases still need the accurate offline/time contract. V-02. |
| EA-34 | Resolved in diagram, gap recorded | Figure 64 makes link and flag explicit. Separate FT-36 executions, retain 04 G-4/G-5. V-20. |
| EA-35 | Resolved in PDF | Both entries and headings are present at the expected pages. Editable Word field issue remains V-18. |
| EA-36 | Partial | Printed numbering and page targets are correct. Static lists and captions and an anchored caption remain. V-18. |
| EA-37 | Resolved on removed citations | The seven old uncited entries are absent and 04 C-7 records confirmation. One retained reference needs an author spelling correction. V-22. |
| EA-38 | Substantially resolved | Exclusion separated and Phase 5 wording consolidated. Use Scanner Operator consistently in editable prose outside the fixed objectives. |
| EA-39 | Resolved, confirmation recorded | Table 63 presents estimates totaling PHP 9,000 and the Gantt row is 3.4. 04 C-9 retains cost confirmation. |
| EA-40 | Recorded | 04 G-5 matches QR retention on both paths. V-20. |
| EA-41 | Resolved | Figure 48 shows portal entry before profile completion and has a validation failure path. |
| EA-42 | Recorded | 04 C-1 covers the missing author disclosure. The declaration still points to it. |

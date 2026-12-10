# Change Log

Target: `chapters/Official_Document/Outline_Softbound_Final.docx`
Original: `chapters/Official_Document/backup/Outline_Softbound_Final_2026-11-30_original.docx` (unchanged; SHA-256 `95889aee…f3b55`)

No system source code was changed. The general and specific objectives were not changed. Every text replacement, with old and new wording, is listed in `tools/content.py`. `tools/revise.py` rebuilds the document from the backup.

## Text

| Area | Change | Reason | Finding |
| --- | --- | --- | --- |
| Problem, scope, FR-10, definitions, UC Submit Evaluation | Describes 1 to 10 ordered Likert or open-ended questions, required or optional items, a separate overall comment, and the locked form version | Matches implemented form | EA-20 |
| Scope, FR-04, UC Submit Proposal | Adds the President's endorsement gate | Matches implemented workflow | EA-19 |
| FR-05 | Adds structured revision targets | Matches implemented workflow | EA-19 |
| Scope, FR-04, UC venue and final approval, FT-31 to FT-33 | Off-campus and online custodian steps are recorded as Not Required; missing off-campus evidence blocks submission; step order corrected | Matches implemented routing | EA-18, EA-31 |
| FR-07, UC scanner assignment and sync | Adds session binding, time anchor, closure, revocation, upload grace, lost-device limit | Matches implemented scanner rules | EA-12 |
| FR-09, UC Synchronize, sync results | Separates sync confirmation from official attendance | Removes conflation | EA-13, EA-24 |
| Definitions, scope, FR-09 | Separates complete or partial completion from punctuality | Matches attendance records | EA-32 |
| FR-12, UC Export | Event-level, unfiltered, aggregate evaluation exports | Matches export code and PRD section 6 | EA-22 |
| UC scanner status | Device-side pending counts are visible only in the app | Matches implementation | EA-23 |
| UC comments | Removes masking and threshold claims that are neither implemented nor in the PRD | Avoids overstatement | EA-21 |
| UC Review Officer Change | Removes the return decision | Only approve or reject exists | Claude |
| UC roster | Adds OSA as preparer and verifier | Matches authorization rules | Claude |
| UC participation scopes | Actors corrected to proposal creators; OSA excluded | Matches controller check | Claude |
| UC approvals | "Institutional Approver" replaced by named approvers | Distinct authority | EA-17 |
| UC pending QR | Only linking a student queues attendance | Matches implementation | EA-34 |
| FT-24 and related paragraph | Adds interrupted upload and lost-response conditions | Coverage | EA-24 |
| FT-26 | Evaluation no longer validates attendance | Contradicted scope | EA-02 |
| FT-38 to FT-40 | New cases for rosters, custodian revision and amendment, participant gate | Coverage, still within 25 to 40 cases | EA-31 |
| Regression template | Adds build, actual result, status, evidence, disposition | Required by the procedure text | EA-30 |
| Tables 7 and 10 | Versions and services match `composer.json`, `pubspec.yaml`, and the Supervisor file | Outdated | EA-26, EA-27 |
| Out-of-scope HR content | Two use cases and all mentions removed; use cases renumbered UC-01 to UC-51 and tables to Table 63 | Outside the outlined scope | EA-16 |
| Scope, definitions, Phase 5, cost | Merged sentence split, "Scanner Operator" term, "estimated project expenditures", number agreement | Clarity | EA-38, EA-39 |
| Literature Cited | Seven uncited entries removed (Dalipi 2021; Grimalt-Álvaro 2024; Hujala 2020; Hynninen 2020; Misuraca 2021; Zawacki-Richter 2019; Zhou 2023) | Not cited anywhere | EA-37 |
| Front matter | TOC entries added; lists rebuilt with rendered page numbers | Missing or outdated | EA-35, EA-36 |

## Figures

| Figures | Change | Reason |
| --- | --- | --- |
| 1, 3, 4 | Unchanged | Accurate |
| 2 | Redrawn | Evaluation gated attendance; single OSA approval; spelling errors |
| 5 | Redrawn | Missing Google identity, SMTP, scheduler; wrong report worker |
| 6 to 10, 13 to 16 | Recaptured from the current build with synthetic records | Showed retired AI and sentiment features, old branding, personal identifiers |
| 12 | ID card covered | Exposed a real QR and emergency contact |
| 17 | New system architecture | Methodology promises an architecture design |
| 18 to 30 | 13 ERDs replace one | Based on the real schema |
| 31 to 36 | Six use-case diagrams redrawn; Actor Responsibilities Matrix added as Table 11 | Merged actors, out-of-scope content |
| 37 to 46 | 10 class diagrams replace one | Based on real classes |
| 47 to 67 | 21 activity diagrams replace 11 | Corrected gates, routes, and end states |
| 68 | Redrawn | "Usability and acceptance testing" conflicts with the approved scope; misnumbered row; bars did not match their labels. Phase dates are kept |

Editable sources: `docs/diagrams/manuscript/svg/` and the generators in `docs/diagrams/manuscript/src/`. Renders: `docs/diagrams/manuscript/png/` (300 dpi). Screenshots: `docs/documentation-audit/ui-screenshots/`.

## Second review corrections

Applied after `phase4-codex-findings.md`:

| Finding | Correction |
| --- | --- |
| V-01, V-02, V-03 | Closure, revocation, time anchor, restart, roster, and activation wording; Figures 59 and 62; FT-16 |
| V-06, V-20 | Separate runs in FT-26, FT-27, FT-36; added steps in FT-38 and FT-39; environment row in the regression template |
| V-08, V-09 | Actor matrix, UC-08 to UC-10, UC-34, Figure 32 |
| V-10 | UC-30, Figure 34, and the matrix: Not Required belongs to the assigned approver |
| V-11, V-12 | Figures 2, 52, 56, and 58 and the Figure 53 text |
| V-13, V-14 | UC-48, FR-13, Figure 67 |
| V-15, V-16, V-17 | Composite unique rules in ERD text; class types and multiplicity; Figure 17 and class introduction |
| V-21, V-22 | Gantt target milestones; author name |
| V-04, V-05, V-07, V-18, V-19, V-23 | Recorded in `04-unresolved-issues.md` |

Not applied: V-16 claimed that Figure 18 links a workflow run directly to a packet, but the figure has no such line. The missing optional link from the workflow run to the participation scope was added. Part of V-10 claimed that the Venue Custodian lacks the shared review goals, but the generalization arrow already gives them.

The closing check (`phase4-codex-closing.md`) found related wording still open. FR-04, FR-08, FR-11, FR-13, UC-06 to UC-09, UC-18, UC-27, UC-30, UC-33 to UC-35, UC-38, UC-40, UC-42, UC-47, UC-49, UC-50, FT-26, FT-27, Table 11, and Figures 2, 18, 28, 34, 37, 41, 59, 62, 66, and 67 were aligned.

## 2026-12-01, after manual formatting

Edited in place on the proponent's formatted file (backup: `Outline_Softbound_Final_2026-12-01_user-formatted.docx`). Added Objective 9. Corrected page numbers in the TOC, List of Tables, and List of Figures. Restored two TOC page fields. Moved the Table 10 caption above its table. Kept table captions and two headings with the content that follows.

# Outline Paper Revision Log

**Started:** October 27, 2026  
**Source plan:** `docs/outline-paper-revision-plan.md`  
**Scope:** Markdown manuscript revision only; Word, PRD, audit, and application implementation are excluded until separately authorized.

> **Pending from the application UX work (2026-12-08):** interface labels were renamed (for example, Workflow Tasks → Approvals, Event Proposals → Events). Apply [docs/ux/MANUSCRIPT-TERMINOLOGY.md](ux/MANUSCRIPT-TERMINOLOGY.md) when the manuscript is written.

## Approved Terminology Baseline

| Term | Approved manuscript meaning |
|---|---|
| Attendance Evidence | Accepted scan or authorized correction records used to establish recorded participation. |
| Attendance Completion | Whether attendance evidence satisfies the defined Time-In, Time-Out, day, and session requirements. |
| Punctuality | A separate classification based on the applicable attendance window; it is not evaluation status. |
| Evaluation Response Status | Whether an eligible participant submitted the optional evaluation within its allowed period. It does not change attendance. |
| Deterministic Analytics | Counts, rates, averages, distributions, comparisons, filters, and exports computed from recorded data without AI interpretation. |
| Venue Custodian Confirmation | A required in-system approve, revision-request, or reject decision for a managed on-campus venue before Digital Permit issuance. |
| Off-campus Venue Confirmation | Evidence obtained from the external venue authority and recorded in Eventia; no USM Venue Custodian task is required by default. |
| Online Event | An event with no physical-venue confirmation task. |
| Deployment Planning and Readiness | Preparation of deployment specifications, deployment diagram(s), and fallback procedures; it is not live production deployment. |
| Scanner Operator | The human authorized to operate the mobile scanner; the device and application are system components, not actors. |

## Revision Records

| Date | Chapter/section | Source file | Decisions applied | Revision made | Status |
|---|---|---|---|---|---|
| 2026-10-27 | Chapter 1 — Introduction | `chapters/01-introduction/01-introduction.md` | OF-02, OF-03 | Removed the AI-sentiment rationale and described evaluation as optional while retaining digital attendance, offline collection, analytics, and reporting rationale. | Revised; cross-chapter QA pending |
| 2026-10-27 | Chapter 1 — Statement of the Problem | `chapters/01-introduction/02-statement-of-the-problem.md` | OF-02, OF-03, OF-09 | Added the venue-location branches and mandatory managed-venue custodian task; separated optional evaluation from attendance; removed sentiment analysis and evaluation-gated attendance claims. | Revised; diagrams pending |
| 2026-10-27 | Chapter 1 — Project Objectives | `chapters/01-introduction/04-project-objectives.md` | OF-02, OF-03, OF-07 | Rewrote the general and evaluation objectives, removed the AI objective, retained deterministic analytics, and added deployment-readiness documentation as a specific objective. | Revised; cross-chapter QA pending |
| 2026-10-27 | Chapter 1 — Scope and Limitations | `chapters/01-introduction/05-scope-and-limitations-of-the-project.md` | OF-02, OF-03, OF-07, OF-09, OF-10 | Clarified venue branches, optional evaluation, non-AI analytics, crash-retention testing, deployment-readiness scope, exclusions, and technical limitations. | Revised; cross-chapter QA pending |
| 2026-10-27 | Chapter 1 — Expected Outputs | `chapters/01-introduction/06-expected-outputs-of-the-study.md` | OF-02, OF-03, OF-07, OF-09 | Revised venue and evaluation outputs, removed AI outputs, and added deployment specifications, diagrams, and fallback procedures. | Revised; cross-chapter QA pending |
| 2026-10-27 | Chapter 1 — Operational Definition of Terms | `chapters/01-introduction/07-operational-definition-of-terms.md` | OF-02, OF-03, OF-07, OF-08, OF-09 | Replaced evaluation-dependent Attendance Validity and Sentiment Classification with separate attendance/evaluation terms; added deployment and venue-custodian definitions; renamed the human actor Scanner Operator. | Revised; cross-chapter QA pending |
| 2026-10-27 | Chapter 1 — Conceptual Framework narrative | `chapters/01-introduction/08-conceptual-framework.md` | OF-02, OF-03, OF-07, OF-09 | Added the fifth Modified Waterfall phase, mandatory managed-venue confirmation, optional evaluation, deterministic analytics, and readiness deliverables; removed AI and evaluation-validity controls. | Revised; rendered figure pending |
| 2026-10-27 | Figure 3 — Conceptual Framework source | `chapters/01-introduction/figures/conceptual-framework.mmd` | OF-02, OF-03, OF-07, OF-09 | Updated the process and output boxes to show five phases, venue workflow, optional evaluation independent from attendance, deterministic reporting, and deployment-readiness documents. | Source revised; PNG/SVG regeneration pending |
| 2026-10-27 | Chapter 2 — Review of Related Literature introduction | `chapters/02-review-of-related-literature/related-literature.md` | OF-03 | Replaced AI-assisted analysis in the chapter framing with privacy and functional testing, consistent with the retained literature and system scope. | Revised; cross-chapter QA pending |
| 2026-10-27 | Chapter 2 — Digital Event Evaluation and Response Interpretation | `chapters/02-review-of-related-literature/related-literature.md` | OF-02 | Clarified that accepted attendance evidence may establish eligibility to respond, but evaluation is optional, response status is separate, and non-response does not erase attendance. | Revised; cross-chapter QA pending |
| 2026-10-27 | Chapter 2 — AI-Assisted Analysis of Open-Ended Feedback | `chapters/02-review-of-related-literature/related-literature.md` | OF-03 | Removed the complete AI/sentiment-analysis subsection because those functions are no longer part of the proposed system. | Removed from revised scope |
| 2026-10-27 | Chapter 2 — Privacy, Access Control, and Responsible Data Use | `chapters/02-review-of-related-literature/related-literature.md` | OF-03 | Removed the AI-processing rationale and reframed privacy around protected comments, legitimate access, and purpose-limited reporting. | Revised; cross-chapter QA pending |
| 2026-10-27 | Chapter 2 — Research and Knowledge Gap | `chapters/02-review-of-related-literature/related-literature.md` | OF-02, OF-03 | Removed educational-AI and AI-assisted feedback claims; retained the contextual integration gap using optional evaluation, deterministic analytics, privacy, and testing. | Revised; cross-chapter QA pending |
| 2026-10-27 | References — AI/sentiment-only sources | `chapters/references.md` | OF-03 | Removed Dalipi et al. (2021), Grimalt-Álvaro and Usart (2024), Hujala et al. (2020), Hynninen et al. (2020), Misuraca et al. (2021), Zawacki-Richter et al. (2019), and Zhou and Ye (2023) after confirming that their only remaining manuscript use was the removed AI subsection. | Revised and citation-matched |
| 2026-10-27 | References — software-testing standards | `chapters/references.md` | Phase 3 citation QA | Added the three ISO/IEC/IEEE 29119 standards cited by the functional-testing subsection and removed uncited ISO/IEC 25010 and 25040 entries. Titles and reference numbers were checked against official ISO records. | Revised and citation-matched |
| 2026-10-27 | Chapter 3 — Research Design and Project Development Approach | `chapters/03-methodology/chapter-3-methodology-and-project-development.md` | OF-07 | Extended the Modified Waterfall approach to five phases and added Deployment Planning and Readiness after Testing and Refinement, with controlled return to earlier phases and an explicit no-live-deployment boundary. | Revised; Figure 4 redraw pending |
| 2026-10-27 | Chapter 3 — Test Environment and Scope of Functional Testing | `chapters/03-methodology/chapter-3-methodology-and-project-development.md` | OF-02, OF-09, OF-10 | Added managed-venue confirmation coverage, optional-evaluation behavior, force-stop and restart retention, interrupted-sync recovery, write-failure handling, pending-record retention, and the known in-progress sync-state test condition. | Revised; appendix cases pending Phase 6 |
| 2026-10-27 | Chapter 3 — Role-Based Functional-Test Tables | `chapters/03-methodology/chapter-3-methodology-and-project-development.md` | OF-02, OF-08, OF-09, OF-10 | Replaced Assigned Scanner with Scanner Operator, added Venue Custodian and crash-recovery coverage, and separated attendance history from optional evaluation-response status. | Revised; cross-document QA pending |
| 2026-10-27 | Chapter 3 — Functional Requirements FR-04 and FR-07 through FR-11 | `chapters/03-methodology/chapter-3-methodology-and-project-development.md` | OF-02, OF-03, OF-08, OF-09, OF-10 | Required managed on-campus Venue Custodian approval, clarified Scanner Operator terminology, defined committed-SQLite durability and truthful failure feedback, required retry-safe interrupted sync, made evaluation optional and attendance-independent, and limited analytics to deterministic separate indicators. | Revised; implementation remains unauthorized |
| 2026-10-27 | Chapter 3 — Software Requirements Specification | `chapters/03-methodology/chapter-3-methodology-and-project-development.md` | OF-03, OF-07 | Removed the Gemini/Ollama AI Integration row and reframed the table as a development and deployment-readiness baseline. | Revised; cross-document QA pending |
| 2026-10-27 | Chapter 3 — Deployment Planning and Readiness Specifications | `chapters/03-methodology/chapter-3-methodology-and-project-development.md` | OF-07, OF-10 | Added the deployment baseline, required deployment-diagram contents, six fallback procedures, readiness evidence, and exclusions for production release and infrastructure operation. | Revised; deployment diagram pending Phase 5 |
| 2026-10-27 | Chapter 3 — Project Design explanatory text | `chapters/03-methodology/chapter-3-methodology-and-project-development.md` | OF-02, OF-03, OF-08, OF-09, OF-10 | Updated venue, use-case, class, evaluation, scanner, synchronization, cost, and schedule descriptions to match the revised manuscript contract without altering the diagram source files. | Prose revised; diagram sources pending Phase 5 |

## Sections Reviewed but Not Substantively Revised

| Date | Chapter/section | Source file | Reason |
|---|---|---|---|
| 2026-10-27 | Chapter 1 — Significance of the Study | `chapters/01-introduction/03-significance-of-the-study.md` | Existing wording already treats evaluation as participant feedback and makes no AI, evaluation-gate, mandatory-venue, or live-deployment claim. A later OF-11 concision audit may still shorten it. |
| 2026-10-27 | Chapter 1 index | `chapters/01-introduction/Introduction.md` | Navigation-only file; no content decision required. |

## Open Items from This Revision Pass

- Regenerate and visually inspect `conceptual-framework.svg` and `conceptual-framework.png` from the revised Mermaid source.
- Redraw the Modified Waterfall, use-case, activity, data-model, and deployment diagrams to match the revised prose.
- Align the separate revised-methodology draft and functional-test appendix with the revised Chapters 1 through 3 contract during Phase 6.
- Conduct the conditional OF-11 content audit after the substantive revisions are stable or after the adviser identifies specific passages or a target length.
- Obtain adviser or panel acknowledgement for the decisions that remain pending external confirmation.

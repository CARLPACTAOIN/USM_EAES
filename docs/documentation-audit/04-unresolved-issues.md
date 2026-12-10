# Unresolved Issues, Implementation Gaps, and Matters for Confirmation

## Implementation gaps (the manuscript keeps the commitment)

| No. | Gap | Commitment affected |
| --- | --- | --- |
| G-1 | The evaluation API does not check attendance or the opening time. The web form page checks neither attendance nor the opening time before display, and web submission does not check the opening time | FR-10, FT-27 |
| G-2 | No database uniqueness rule prevents two concurrent evaluation responses | FR-10 "once" |
| G-3 | Faculty-only and Chief-Security-only web accounts are signed out by the Google callback, so faculty self-service and web review are unavailable to them | UC-01, UC-03 to UC-05, UC-25 to UC-28, UC-44, UC-45 |
| G-4 | A flagged unmatched QR leaves its raw scan without a student, which keeps the event from reaching completed processing | UC-35, FT-36 |
| G-5 | The pending-QR audit log stores the raw QR value | UC-35 BR2, UC-03 BR2 |
| G-6 | The attended response rate counts every respondent against attendees who have a Time-In only, so a respondent with a Time-Out only can push the rate above its true value | UC-47 |
| G-7 | One web controller can save a device limit above one, but mobile activation allows one active device for each assignment | UC-33, UC-37 |

## Needs confirmation from the proponents or adviser

| No. | Matter |
| --- | --- |
| C-1 | The declaration says AI use is specified in an AI disclosure statement, but the manuscript has none. The proponents must write it. |
| C-2 | Figures 11 and 12 are older phone captures. Replace them with captures from the current app build using synthetic data. |
| C-3 | Figures 6 to 10 and 13 to 16 show demonstration names and "Eventia Demo" titles. Confirm they are acceptable. |
| C-4 | Gantt rows 4.2, 4.4, and 5.3 and the Oct 31 and Nov 30 milestones were reworded because the scope excludes usability and acceptance testing. Confirm whether the panel had approved those activities. Bar positions within each phase are approximate. |
| C-5 | Administrators with event-scoped access can see respondent names beside comments. Confirm whether names should be hidden. |
| C-6 | The manuscript states no measurable non-functional requirements. The PRD has targets (roster load under 3 seconds, SQLite write under 100 ms, 2,000 scans per minute) that have not been measured. Decide whether to add them; they must not be presented as achieved. |
| C-7 | Seven uncited references were removed. Restore any that the panel required by citing them. |
| C-8 | Email notification rules per trigger, role, and channel are not fully specified. FT-37 needs a controlled mailbox. Delivery is off when email is disabled. |
| C-9 | Cost items are treated as estimates. Confirm if receipts make them actual expenditures. |
| C-10 | The Supervisor file still defines an unused `ai` worker, and `AnalyzeEventSentimentsJob` remains as an empty retired job. Neither is described in the manuscript. |
| C-11 | The deployment domain, hosting, and server sizes in Table 10 are proposals that USM must confirm. |
| C-12 | The `email_deliveries` migration was still pending in the local database at audit time. |
| C-13 | The report export cards wrap their text into a narrow column in the current build (visible in Figure 15). |
| C-14 | Functional tests have not been executed for this manuscript. No result is claimed. |
| C-15 | Interviews with the OSA head are described without a date or supporting record. Add the date or an appendix if permitted. |
| C-16 | The lists of tables and figures, and some captions, hold static numbers. After editing in Word, update the pages by hand. Do not rerun the build script, because it removes manual formatting. |
| C-17 | The name spelling "Sai Harsith Reddy" was corrected from indexed records. Confirm the name order against the IEEE citation export. |
| C-18 | Dense diagrams use small labels. Print one proof copy before binding. |
| C-19 | Objective 9 (deployment readiness) was added at the proponent's request on 2026-12-01. Confirm it with the adviser. It excludes live deployment, as the scope does. |

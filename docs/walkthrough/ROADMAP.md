# Eventia walkthrough roadmap

Stages 0 to 13: the owner drove the UI, one task at a time. From Stage 14 (owner decision 2026-12-09), Claude drives the UI with Playwright and dev login, logs results and findings, and batches fixes for owner approval at the end of each stage. The owner joins only for the phone: Google sign-in in the app and camera scanning. Setup through tinker is limited to scenario data and is logged. Findings are discussed before any code change. Database: `eaes`, port 8000. On 2026-12-02 the owner approved wiping `eaes` (seeded dummy data); no other database may be reset. Code baseline: `39ba213` plus a large uncommitted working tree.

Scenario: USM deploys Eventia for A.Y. 2026-2027. PSITS (CEIT, ICT Department) hosts an ICT event with a participating organization.

| # | Stage | Role | Notes from the implementation |
| --- | --- | --- | --- |
| 0 | Environment, migrations, seeders, first OSA | Deployer | No supported first-admin path (F-001) |
| 1 | School Year: create, activate | OSA | JSON endpoints only (F-002) |
| 2 | Departments and organizations | OSA | Organizations have UI; departments do not (F-003) |
| 3 | Staff and student accounts | Deployer | Google creates accounts; local substitute needed (F-005, F-008) |
| 4 | Student onboarding | Student | Creates the membership officers need, so it precedes rosters |
| 5 | Officer roster: prepare, verify, change | OSA, Adviser, President | JSON endpoints only (F-006); verification projects admin authority |
| 6 | Approving offices | OSA, Deployer | Chair, Dean, Chief Security have no setup path (F-004) |
| 7 | Venues and custodians | OSA | Admin Access, then Venue Catalog |
| 8 | Workflow templates | OSA | Draft, steps, dependencies, rules, publish, retire, route preview |
| 9 | Proposal draft, evaluation form, checklist | Secretary | Includes venue confirmation evidence |
| 10 | Submission: template becomes workflow run | Secretary, President | Template choice and assignee resolution |
| 11 | Review, return, resubmission, reassignment | All approvers | Full versus venue-only re-approval |
| 12 | OSA gate and permit | OSA | Versioned snapshots and copy owners |
| 13 | Participating organizations | Organizer, participant admin | Separate PPA packet and workflow run |
| 14 | Venue amendment | Organizer | Supersedes permit, revokes scanner sessions; before the first event day only |
| 15 | Scanner assignment and mobile activation | Organizer, Scanner | App login is Google-only (F-008) |
| 16 | Roster download, offline capture, sync, conflicts | Scanner | Real clock: scan windows depend on event times |
| 17 | Revocation, device loss, pending QR links | Organizer | Security versus routine closure |
| 18 | Evaluation and eligibility | Student | Queue and scheduler required |
| 19 | Analytics, exports, audit | Organizer, OSA | AI stays disabled until explicitly approved |
| 20 | Completion, School Year transition and rollover | OSA | Scheduler-driven; needs a second officer set |

HR modules exist in code. Cover them only if the owner asks.

Negative scenarios run inside the stage they belong to. Stages 14 to 18 need at least two events: one future (amendment) and one scheduled on the scanning day.

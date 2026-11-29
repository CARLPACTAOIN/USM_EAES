---
name: usm-attendance-system
description: Eventia domain routing and non-negotiable business invariants for repository work on governance, PPA workflows, scanner sync, attendance, evaluations, analytics, or cross-platform behavior. Use when implementing, reviewing, or debugging the Laravel web/API or Flutter scanner; pair it with the applicable framework, testing, security, or UI skill.
---

# Eventia Domain Guide

Use this skill to find the current rule and preserve Eventia domain boundaries. It is a router, not a cached copy of the product specification.

## Establish Current Truth

Before planning or editing behavior:

1. Read the relevant section of `PRD_V1.md`. The PRD defines intended behavior and wins over legacy code unless the user explicitly approves a deviation.
2. Read the matching entry and latest relevant sprint note in `PRD_PROGRESS_AUDIT.md`. The audit reports evidence and gaps; it does not redefine the requirement.
3. Read `CONTEXT.md` when the task changes domain language, ownership, lifecycle, hierarchy, or proposal/governance concepts.
4. Trace the real path through routes, authorization, services, persistence, queues, UI/client state, and focused tests. A visible screen or audit status is not proof that the end-to-end behavior exists.
5. Load the applicable specialized skill required by `AGENTS.md`. UI/UX work starts with `ui-ux-pro-max`; Laravel, Livewire, Flutter testing, access-control, and other domains use their matching skills.

If the request conflicts with the PRD, identify the section and obtain an explicit override before implementation. Record an approved deviation in `PRD_PROGRESS_AUDIT.md`.

## Domain Routing

| Work area | Read first | Preserve |
|---|---|---|
| Identity, hierarchy, officer governance, tenant access | PRD §2, Epic 1, §7; `CONTEXT.md` | School-Year-bound authority, institutional hierarchy, exact scope |
| Organizer or participant PPA, approval, revision, permit | Epic 2 and its §7 tables; `CONTEXT.md` | Canonical packet, configured Workflow Run/Tasks, immutable evidence |
| Scanner assignment, activation, hydration, offline sync | PRD §3, Epic 3, §8 | Assignment-to-session chain, participant scope, retry safety |
| Attendance, sessions, evaluation gate, lifecycle | Epics 4–5 and §5 | EILO identity, event/session windows, evaluation validity |
| Analytics, exports, AI queries | Epic 6, §6, §8 | tenant scope, historical snapshots, safe query boundaries |

Use current code and tests to locate implementations; do not rely on filenames cached in this skill. Useful discovery terms include:

```powershell
rg -n "Authority Projection|OfficerRoster|CanonicalPpa|ProposalWorkflow|ProposalRevision|ParticipationScope|ScannerSession|AttendanceSync|ResolveAttendance|EvaluationWindow" Web Application
```

## Non-Negotiable Invariants

### Authority and institutional scope

- Adviser-verified Officer Rosters are the normal source of recognized student-organization authority. `admin_assignments` and Spatie roles are permission-facing Authority Projections, not independent proof of cross-scope access.
- Resolve authority for the exact active or transition-valid School Year and the relevant organization, Department, College, or University scope. Student profile and membership fields describe audience/demographics; they do not grant administrative authority.
- A broad permission makes a user eligible to act. Proposal decisions additionally require assignment to the exact Workflow Task, an authorized reassignment, or an audited OSA exception.
- Keep normal officer governance, OSA Authority Overrides, institutional approver accounts, HR provisioning, and scanner delegation as distinct authority paths.

### Canonical PPA and approval workflow

- `canonical_ppa_packets` and typed canonical attachments are the proposal content source. Organizer and invited-participant packets are different proposal subjects with different governance context.
- First submission binds the subject to one published template version and creates its Workflow Run and Tasks. Workflow progress is distinct from proposal status and event runtime lifecycle.
- Decisions flow through assigned Workflow Tasks and append immutable Approval Trails. Revisions reuse the bound run, preserve prior decisions, and use Revision Cycles/items/changes rather than rewriting history.
- Digital Permit issuance depends on the latest state of every required task and any open Revision Cycle. Permit versions, approval metadata, evidence, and historical governance snapshots remain immutable.
- Participant PPA approval gates participant-owned scanner assignment, activation, hydration, sync, and analytics eligibility. Participant workflows resolve from the participant organization's governance, not the parent organizer's.

### Scanner, sync, and attendance

- Dashboard assignment authorizes intent; activation creates the revocable, expiring, device-bound scanner session used by hydrate and sync endpoints. Validate access again at activation, hydration, and sync.
- Hydrate only the activated participation scope and its approved audience. Treat PostgreSQL as durable truth and local SQLite as an offline working set.
- Preserve locally captured scans until the backend confirms persistence. Stable scan/request identifiers, database uniqueness, idempotent writes, and retry-safe queue handoff must tolerate replay, partial failure, concurrent devices, and reconnects.
- Redis may coordinate queues, cache, locks, and throttling; it is never the sole durable store. The database queue is a documented local-development fallback, not the production target.
- Enforce capture windows for new scans while allowing already-valid offline scans through the approved sync-grace path. Do not clear unsynced data on event end.
- Resolve official attendance with the PRD's scope/day/session identity and Earliest-In/Latest-Out rules. Client checks improve feedback; backend scope, lifecycle, session, token, and audience checks are authoritative.

### Evaluation, history, and privacy

- Attendance validity remains subject to the event-level evaluation gate and its configured window where the PRD requires it.
- Historical analytics and exports use immutable event, participation, membership, governance, workflow, and permit snapshots where provided; later master-data edits must not rewrite historical meaning.
- Keep QR payloads, credentials, OAuth/Sanctum/scanner tokens, private evidence, and student PII out of logs and user-facing exceptions.

## Completion

- Add or update focused tests for the actual risk, including denial and retry/concurrency cases when applicable. Run Laravel commands from `Web/` and Flutter commands from `Application/`.
- For cross-platform contracts, verify both the Laravel endpoint behavior and Flutter persistence/state behavior; success on one side is incomplete.
- Review `PRD_PROGRESS_AUDIT.md` after every tracked change. Update only affected entries when status, evidence, gaps, sprint notes, or an off-PRD deviation materially changed.
- In the handoff, cite the governing PRD section and state any remaining audit gap. When recommending the next implementation step, say whether a plan is materially useful and name the lowest-cost capable model tier, as required by `AGENTS.md`.

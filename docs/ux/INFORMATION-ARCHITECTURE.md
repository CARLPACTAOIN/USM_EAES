# Information architecture

Decision status: **Decided** (owner or prior agreement, do not reopen), **Proposed** (the agent's recommendation, apply once its roadmap task starts unless the owner objects), **Open** (needs the owner).

## 1. Navigation before P1-01 (2026-12-08)

Historical: P1-01 replaced this with §2. The sidebar is now defined in `Web/app/Support/Navigation/SidebarNavigation.php`. Former source: `Web/resources/views/components/layouts/app.blade.php`. Visibility depends on role and the active authority context.

| Group | Item | Route | Shown to |
| --- | --- | --- | --- |
| Events | Overview | `dashboard` | Admin roles |
| | Event Proposals | `dashboard.events` | Admin roles |
| | Workflow Tasks | `dashboard.workflow-tasks.index` | Admin roles |
| | Venue Availability | `dashboard.venue-availability` | `create-proposals` |
| Attendance and results | Pending QR Links | `dashboard.pending-links` | Admin roles |
| | Analytics | `dashboard.analytics` | Admin roles |
| Administration | Organization Profile | `dashboard.organization-profile` | Non-OSA admin with an organization |
| | My Organizations | `dashboard.officer-roster-workspace.index` | Roster access, non-OSA |
| | Venue Catalog, Workflow Templates, Admin Access, Officer Rosters, Master Data, School Years | various | OSA |
| Student Portal | Portal Home, My Profile, Evaluations | `portal*` | Student role |
| Approvals | Workflow Tasks, Notifications, My Organizations | | Approvers without admin or student role (Notifications: Faculty and Chief Security only) |

Pages without a nav entry, reached only from rows, menus, or notifications: organizer checklist, proposal draft editor, proposal preview, permit preview, certificate, and history, participant PPA editor, event analytics, workflow task detail, officer roster manage page, notifications (admins use the bell), and the authority context page.

## 2. Proposed navigation

Principle: group by **what the person is doing**, then by how often. Daily work comes first, setup last. Each group gets one noun the person would use.

### Organization admins (Society, LSG, USG, Academic Unit, Office Event)

| Group | Item (rename) | Holds |
| --- | --- | --- |
| — | **Home** (was Overview) | What needs you: returned proposals, setup warnings, invitations, tasks |
| Events | **Events** (was Event Proposals) | Event register; each row opens the event workspace |
| | **Approvals** (was Workflow Tasks) | Only if the person holds a step (for example, the President). Hidden when empty and never assigned |
| | Venue Availability | Unchanged |
| Attendance | **Unlinked scans** (was Pending QR Links) · Analytics | |
| Organization | **Organization** (merges Organization Profile and My Organizations) | Profile, officers and roster, admins |
| Student Portal | Unchanged | |

### OSA

| Group | Item | Holds |
| --- | --- | --- |
| — | Home | Tasks awaiting OSA, assignment failures, unlinked scans, expiring terms |
| Events | Events · Approvals · Venue Availability | Same pages, OSA scope |
| Attendance | Unlinked scans · Analytics | |
| Organizations and people | **Organizations** (registry plus rosters plus profiles) · **Access and appointments** (was Admin Access) | |
| Setup | School Years · **Academic structure** (was Master Data) · **Venues** (was Venue Catalog) · **Approval routes** (was Workflow Templates) | |

That gives OSA 11 items in 5 groups instead of 12 in 3, but daily work sits in the first two groups and setup is clearly separate. A "collapsible Setup group" is optional (P1-01).

### Approvers only (Adviser, Chair, Dean, Chief Security, Custodian)

Approvals · Notifications · Organization (advisers with roster access). Custodians get Notifications too (Q-02 decided 2026-12-08, task P1-06) and Venue schedule (owner request, 2026-12-23).

**Status:** Decided (owner, 2026-12-08, Q-03). The outline paper is not final, so the interface uses these labels and the manuscript follows later. Every rename is logged in [MANUSCRIPT-TERMINOLOGY.md](MANUSCRIPT-TERMINOLOGY.md). Renames touch tests that assert labels (`OfficerRosterTest` asserts "My Organizations"); update them in the same task.

### Count badges (2026-12-23)

A badge counts only what the signed-in person must act on, and disappears at zero. Rules live in `SidebarBadgeService`.

| Item | Counts |
| --- | --- |
| Home | Everything in "Waiting for you"; Events and Approvals show their share of the same list |
| Events | Returned proposals, invitations and participant PPAs to complete, missing attendance rules (organization admins) |
| Approvals | Tasks the person can decide now; for OSA, also paused tasks that need reassignment |
| Unlinked scans | Pending scans of the officer's own organization |
| Officer rosters, or Organization when there is no roster list | Submitted rosters and pending change requests (Adviser); rosters returned for changes (outgoing officers) |
| My profile | 1 while the profile is incomplete or the School Year's organization is unconfirmed |
| Evaluations | Unanswered evaluations whose window is open |

OSA has no badge on Events, Unlinked scans, or Organizations: those lists are oversight, and other people act on them.

## 3. Consolidation decisions

| ID | Decision | Rationale | Status |
| --- | --- | --- | --- |
| D-01 | **One event workspace page** (`/dashboard/events/{event}`) is the home of every event: status and next action, proposal, approval route and trail, participants (scopes and participant PPAs), attendance setup (rules, scanners), results (analytics, exports), and permit. Existing pages (checklist, preview, analytics, participant editor) stay as sub-pages reached from it; the row menu and View Details modal retire. | RC-1. Users already think "the event". The checklist layout already proves the pattern. | Shipped 2026-12-09 |
| D-02 | **Keep Events and Approvals as separate destinations.** Events is the register of everything you can see; Approvals is the queue of decisions assigned to you. The task page links to the event workspace and back. | They answer different questions ("what is happening" vs "what must I decide"), and the PRD keeps Workflow Tasks as the decision record (§2.2, Epic 2). Merging would hide the personal queue among other events. | Proposed |
| D-03 | **Assign Admin and Institutional appointments stay separate operations inside one "Access and appointments" workspace.** Tabs: Organization admins · Approvers · OSA staff · Overrides · Audit history. All use the same person picker, term fields, list row, and revoke confirmation. Each tab opens with one sentence on what the authority allows. | Both create term-bound, audited `AdminAssignment` records via `AdminAssignmentService`, are OSA-only, and are revoked the same way. But the PRD (§2.2) says organization administration and institutional approval are **separate authority paths** with different validation (`OSA_DIRECT_ASSIGNABLE_ROLES` vs `INSTITUTIONAL_APPOINTMENTS`). One form would blur that; one workspace with tabs keeps it and removes the "where is it" problem. | Shipped 2026-12-09 |
| D-04 | **Venue Custodian is listed under Approvers** in D-03's workspace while keeping its current assignment endpoint. | It approves a workflow step; it administers no organization. Presentation only; the endpoint and rules are unchanged. | Decided (owner, 2026-12-08, Q-01) |
| D-05 | **Organizations become a registry with a detail page**: profile, officers (roster, change requests), admins and appointments scoped to that organization, and recent events. Admin Access → Organizations, Officer Rosters, and Organization Profile point to it. | RC-2. Three names for one thing. | Shipped 2026-12-09 |
| D-06 | **Master Data → Academic structure**; Departments and Programs stay as tabs. | "Master Data" is a developer term. | Shipped 2026-12-09 |
| D-07 | Student portal is unchanged apart from the shared components. | It already tested well in the walkthrough. | Decided (scope) |

## 4. Terminology

**Decided** (owner, 2026-12-08, Q-03). Use the right-hand term in every label, heading, button, and message. Keep code identifiers unchanged. Log each shipped rename in [MANUSCRIPT-TERMINOLOGY.md](MANUSCRIPT-TERMINOLOGY.md).

| Avoid | Use | Notes |
| --- | --- | --- |
| Canonical PPA Packet | proposal (PPA) | "PPA" stays where USM forms use it |
| Published Template Version, workflow template | approval route | Templates page: "Approval routes" |
| Workflow Task | approval task; nav "Approvals" | |
| Workflow Run | approval | |
| Authority, Authority Projection | role (for example, "Society Admin for PSITS, 2026-2027") | Switcher label: "Acting as" |
| Pending QR Links | Unlinked scans | |
| Scopes (event) | Participating organizations | |
| Master Data | Academic structure | |
| Osa, dept_chair (raw keys) | Labels from `ProposalWorkflowAssignmentResolver::REVIEWER_ROLES` | |
| Back to inbox | Breadcrumb "Approvals / …" (P1-05) | Match the nav label |

## 5. Page relationships (target)

```
Home ──► Approvals ──► Approval task ──► Event workspace
  │                                         ▲
  └────► Events ────────────────────────────┘
              Event workspace ─► Proposal (editor | preview) ─► Checklist
                              ─► Approval route and trail
                              ─► Participating organizations ─► Participant PPA
                              ─► Attendance setup (rules, scanners)
                              ─► Results (analytics, exports)
                              ─► Permit (certificate, history)
Organizations ─► Organization ─► Profile | Officers | Admins and appointments | Events
Access and appointments ─► tabs (D-03)
```

Every sub-page shows a breadcrumb back to its parent (UX-STANDARDS §1). List filters persist in the query string, so Back returns to the same view.

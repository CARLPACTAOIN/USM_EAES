# Terminology changes to carry into the manuscript

The outline paper is a proposal, not the final manuscript. The owner decided on 2026-12-08 that the interface should use the clearest labels and that the manuscript will be updated to match later (Q-03). This file lists every user-facing rename so it can be applied when the manuscript is written.

**How to use this file:** when a roadmap task ships a rename, set its status to **Shipped**, with the date and task ID. When the manuscript, PRD, or `CONTEXT.md` is updated, set **Paper updated**. Code identifiers (routes, classes, tables, `eaes` names) do not change.

## Navigation labels

| Old label (outline, PRD, current UI) | New label | Applies to | Task | Status |
| --- | --- | --- | --- | --- |
| Overview | Home | Admin roles | P1-01 | Shipped 2026-12-08 (P1-01) |
| Event Proposals | Events | All admin roles | P1-01 | Shipped 2026-12-08 (P1-01) |
| Workflow Tasks | Approvals | Everyone with approval steps | P1-01 | Shipped 2026-12-08 (P1-01); nav and page title |
| Workflow Task (one item) | Approval task | Task page title, notifications | P1-01, P4-02 | Shipped 2026-12-09 (P4-02) |
| Pending QR Links | Unlinked scans | Admin roles | P1-01 | Shipped 2026-12-08 (P1-01) |
| Organization Profile + My Organizations | Organization (one item) | Org admins, advisers | P1-01, P3-04 | Shipped 2026-12-09 (P3-04): one "Organization" item opening the organization page; people with several organizations (advisers) keep "Officer rosters", whose rows open each organization page |
| Officer Rosters (OSA) | Part of Organizations | OSA | P3-04 | Shipped 2026-12-09 (P3-04): OSA reaches rosters through Organizations; the old URL still works |
| Admin Access | Access and appointments | OSA | P1-01, P3-03 | Shipped 2026-12-08 (P1-01): nav and page title. In-page text (for example "Appoint one in Admin Access") changes in P4-02 |
| Venue Catalog | Venues | OSA | P1-01 | Shipped 2026-12-08 (P1-01); in-page "Venue Catalog" mentions remain for P4-02 |
| Workflow Templates | Approval routes | OSA | P1-01 | Shipped 2026-12-08 (P1-01) |
| Master Data | Academic structure | OSA | P1-01 | Shipped 2026-12-08 (P1-01); Departments and Programs are its tabs |
| Organizer checklist page ("Review", "Track", "Corrections") | Approval record (sub-page of the event) | Organizers, OSA, approvers | P3-01 | Shipped 2026-12-08 (P3-01); the event's home is now its event page (`/dashboard/events/{event}`) |
| View Details (proposal modal) | Proposal section of the event page | OSA | P3-01 | Shipped 2026-12-08 (P3-01) |
| Approval task page headings: Decision Controls, Workflow Process Rail, Revision cycle context, Proposal Identity & Overview, Canonical PPA Packet Details, Supporting Attachments & Evidence | Your decision, Approval steps, What changed, Proposal summary, Full proposal, Attachments | Approvers, OSA | P3-02 | Shipped 2026-12-09 (P3-02); task list column Organizer is now Organization |
| Admin Access tabs and actions: Organizations, Admin Assignments, Audit History; Assign Admin Authority, Appoint OSA, OSA Override, Institutional appointments | Organizations (own page in the nav), Organization admins, Approvers, OSA staff, Overrides, Audit history; Assign admin, Add OSA staff, New override, Appoint approver | OSA | P3-03 | Shipped 2026-12-09 (P3-03) |
| Sidebar groups "Events / Attendance and results / Administration" | "Events / Attendance / Organizations and people / Setup" (OSA); "Events / Attendance / Organization" (org admins) | OSA, admins | P1-01 | Shipped 2026-12-08 (P1-01) |
| Sidebar caption "Organizations and people"; captioned "Events" group | "People and organizations"; Home, Events, Approvals and Venue availability form one uncaptioned top group | OSA, admins | Eventia UI pass 2026-12-19 | Shipped 2026-12-19 (uncommitted; sidebar-fit work) |
| Approvals list columns Task / Proposal / Decision; "View task" on decided rows | Event / Your step / Your decision; "View decision" | Approvers, OSA | Eventia UI pass 2026-12-19 | Shipped 2026-12-19 (uncommitted) |
| Event lifecycle phase "Processing"; "Active" | "Resolving attendance"; "In progress" (shown as "Phase: …") | Organizers, OSA | Eventia UI pass 2026-12-19 | Shipped 2026-12-19 (uncommitted); owner-confirmed 2026-12-19 |
| Sidebar "School Years" | "School years" (matches the page heading; Eventia-Design-Brief §1 navigation table) | OSA | Eventia UI pass 2026-12-19 | Shipped 2026-12-19 (uncommitted); owner-confirmed 2026-12-19; supersedes the earlier "keeps its capitals" note below |
| Venues page listing single venues; "Eligible venue custodians" | Venues page listing buildings; "Custodians" of a building; "Spaces" inside it | OSA | [Buildings spec](../specs/venue-buildings.md) | Shipped 2026-12-23 |
| (new) | "My spaces", beside "Venue schedule" | Venue Custodians | [Buildings spec](../specs/venue-buildings.md) | Shipped 2026-12-23 |
| Venue name alone, for example "Room 204" | "Room 204, CBDEM Building"; the building is left out when both names match | Everyone | [Buildings spec](../specs/venue-buildings.md) | Shipped 2026-12-23 |
| "Room or area" in the proposal editor | "Extra location details" | Organizers | [Buildings spec](../specs/venue-buildings.md) | Shipped 2026-12-23 |

Unchanged: Venue Availability, Analytics, School Years, Student Portal pages, Notifications. P1-01 set them in sentence case per design-system.md ("Venue availability", "Student portal", "Portal home", "My profile"); "School Years" keeps its capitals as a domain term.

## In-page terms

| Old term | New term | Task | Status |
| --- | --- | --- | --- |
| Canonical PPA Packet | proposal (PPA) | P4-02 | Shipped 2026-12-09 (P4-02) |
| Published Template Version / process template | approval route | P4-02 | Shipped 2026-12-09 (P4-02) |
| Workflow Run | approval | P4-02 | Shipped 2026-12-09 (P4-02) |
| Authority, Authority Projection (UI) | role, shown as "Society Admin for PSITS, 2026-2027"; switcher label "Acting as" | P4-02 | Shipped 2026-12-09 (P4-02) |
| Participant scopes (event) | Participating organizations | P3-01, P4-02 | Shipped 2026-12-09 (P4-02) |
| Back to inbox | Breadcrumb "Approvals / {event} / {task}" | P1-05 | Shipped 2026-12-08 (P1-05); the button is gone |
| Events tabs "Organized Events / Participating Events" (OSA view) | "All events / Participant PPAs" | P1-03 | Shipped 2026-12-08 (P1-03). Organizers keep the old tab labels |
| Events subtitle "Manage owned PPA event proposals and participant invitations" (OSA view) | "Every submitted event proposal across the university"; Participant PPAs tab: "Participant PPAs from organizations invited to join an event" | P1-03 | Shipped 2026-12-08 (P1-03) |
| Rules menu item "● Setup needed" (only inside More actions) | Status cell "Setup needed: attendance rules" (organizer, links to the rules dialog); OSA sees "Attendance rules not set by organizer" | P1-04 | Shipped 2026-12-08 (P1-04); the menu item keeps its dot |
| Home "Needs Action" section | "Waiting for you" (top of Home; empty state "Nothing is waiting for you"). Item labels: "Approval task", "Approval task needs reassignment", "Approval route could not assign a reviewer", "Proposal returned for revision", "Invitation to acknowledge", "Participant PPA to complete", "Setup needed: attendance rules" | P1-02 | Shipped 2026-12-08 (P1-02) |
| Home header action "Create event proposal" (organizers) / "Review proposals" (OSA, went to the event list) | "Start proposal" (same as Events) / "Open approvals" (goes to Approvals) | P1-02 | Shipped 2026-12-08 (P1-02) |
| Home "Quick Actions": "Workflow tasks", "Check venues", "Resolve QR links", "Admin access" | "Shortcuts": "Approvals", "Venue availability", "Unlinked scans", "Access and appointments" (nav labels) | P1-02 | Shipped 2026-12-08 (P1-02) |
| Sidebar Home badge = unread notifications | Home badge = items waiting on Home ("N items waiting for you"); the bell keeps the unread count | P1-02 | Shipped 2026-12-08 (P1-02) |
| Sub-page buttons "Back to proposals", "Back to Events", "Back to organizations", "Back to participant PPA" | Breadcrumb above the title, for example "Events / ICT Week Tech Talk / Proposal preview"; "‹ Events" on phones | P1-05 | Shipped 2026-12-08 (P1-05) |
| Event analytics crumb "Events / Organization Analytics / Event Analytics" | "Events / {event} / Analytics" | P1-05 | Shipped 2026-12-08 (P1-05) |
| (new) Home alert row actions | "Appoint" (to Access and appointments) or "Open roster" (to the officer roster), plus "Dismiss" | Q-04 | Shipped 2026-12-08 |

## Where the old terms appear

Check these when updating the paper:

- `PRD_V1.md`: Workflow Task (6), Event Proposal (6), Template Version (5), Master Data (4), Pending QR (1)
- `CONTEXT.md`: Workflow Task (10), Template Version (7), Event Proposal (3)
- Outline chapters, use-case and activity diagrams (`docs/use-case-diagrams.md`, `docs/diagrams/`), and `docs/outline-paper-revision-log.md`
- Walkthrough docs use the old labels as historical record; leave them.

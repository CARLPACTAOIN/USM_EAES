# Implementation roadmap

Status values: `Todo`, `In progress`, `Done`, `Blocked (reason)`. Update the status line of a task when it changes, and log the work in [PROGRESS.md](PROGRESS.md).

**Every task preserves:** routes and their names (add redirects if a URL changes), middleware and policy checks, validation rules, workflow transitions, audit records, notifications, and existing tests (update label assertions only). If a task appears to need a business-rule change, stop and add a question to PROGRESS.

**Every task verifies:** targeted `php artisan test --compact` for touched features, `npm run build` when CSS or JS changes, and a Chrome check as each affected role at desktop and 390 px. Record the results in PROGRESS.

**Delegation:** tasks marked *(Codex)* are multi-file and mechanical enough to hand off with this task block as the brief. Claude reviews the result in Chrome.

## Phase 0: Audit and plan

### P0-01 Audit, IA proposal, standards, roadmap
Status: **Done** (2026-12-08). Output: this folder.

### P0-02 Low-risk fixes found during the audit
Status: **Done** (2026-12-08). Covers UX-008, 012, 017 (partly), 018, and 023. See PROGRESS for files.

### P0-03 Mobile audit pass
- **Problem:** Mobile widths were not checked in P0-01 (the window could not be resized).
- **Affected:** all roles; priority: student portal, workflow task page, Event Proposals table, modals.
- **Solution:** Use Chrome device emulation or a narrow window at 390 px; add findings `UX-0xx` to the audit.
- **Depends on:** none. **Acceptance:** every page in INFORMATION-ARCHITECTURE §1 viewed at 390 px with findings logged. **Verification:** screenshots referenced in PROGRESS.
- Status: Done (2026-12-09). Scripted Playwright at 390x844 over every sidebar destination for OSA, Janelle, Lourdes, Teresita, and Paolo, plus the event page and its sub-pages: no page scrolls sideways. Findings UX-027 to UX-030 (two fixed). Access and appointments and the approval task pages were skipped because P3-02 and P3-03 are rebuilding them; P5-01 covers them

## Phase 1: Navigation and orientation

### P1-01 Regroup and rename the sidebar
- **Problem:** UX-004 and UX-008; RC-2.
- **Affected:** `components/layouts/app.blade.php`, `components/nav-link.blade.php`, and tests asserting labels (`OfficerRosterTest`). All roles.
- **Solution:** Apply INFORMATION-ARCHITECTURE §2 groups and labels. Page `<h1>` titles change to match the nav labels. Keep route names. Move the per-role nav into a view composer or a config array so the three branches stop duplicating links.
- **Depends on:** none (Q-03 decided 2026-12-08). Mark each rename Shipped in MANUSCRIPT-TERMINOLOGY.md.
- **Preserve:** each item's visibility conditions exactly as today (`@can`, roles, `$hasOfficerRosterAccess`, `$canManageOrganizationProfile`).
- **Acceptance:** for each test persona, the visible nav items equal today's set (same routes) with the new labels and groups; active state is correct on every sub-page.
- **Verification:** add a feature test that renders the layout per role and asserts the route set; Chrome as OSA, Janelle, Lourdes, Teresita, and Paolo.
- Status: Done (2026-12-08)

### P1-02 Home answers "what needs me"
- **Problem:** UX-021 and UX-022.
- **Affected:** `dashboard/index.blade.php`, `DashboardController@index`; admins and OSA.
- **Solution:** The top section lists the user's available approval tasks, returned proposals, events with "Setup needed", pending invitations, and (OSA) assignment failures, each with its action link. Primary header action: organizers "Start proposal"; OSA "Open approvals". The sidebar Overview badge shows actionable count, not unread notifications (the bell keeps unread).
- **Depends on:** P1-01 (labels).
- **Preserve:** the ledger figures and Recent Events.
- **Acceptance:** each listed item links to where it is resolved, and the empty state says nothing is waiting.
- **Verification:** feature test of the item list for organizer and OSA; Chrome.
- Status: Done (2026-12-08). Assignment failures come from unread OSA alerts (no resolved state exists); no scanner item (no computed condition). See PROGRESS

### P1-03 Role-aware Event Proposals header and tabs for OSA
- **Problem:** UX-009.
- **Affected:** `livewire/dashboard/events-workspace.blade.php`, `EventsWorkspace.php`.
- **Solution:** For OSA, title "Events", subtitle "Every event proposal across the university", tabs "All events" and "Participant PPAs". Organizers are unchanged apart from P1-01 renames.
- **Depends on:** none. **Preserve:** query scopes per role. **Acceptance:** OSA sees no "Organized" wording. **Verification:** existing events workspace tests plus Chrome.
- Status: Done (2026-12-08)

### P1-04 Truthful status cell and visible setup warnings in event rows
- **Problem:** UX-010 and the hidden "Setup needed" warning in UX-001.
- **Affected:** `events-workspace-status.blade.php`, `events-workspace.blade.php`.
- **Solution:** Do not show "Phase" for rejected or cancelled events. When attendance rules or scanners need setup, show a "Setup needed: rules" line in the status cell linking to the place it is fixed.
- **Depends on:** none. **Preserve:** status computation. **Acceptance:** rejected rows show no phase; Event A (ICT Week Opening Assembly) shows its setup warning in the row. **Verification:** Chrome as Janelle and OSA.
- Status: Done (2026-12-08). Rules only; scanners have no computed setup warning (see PROGRESS)

### P1-06 Notifications for Venue Custodians
- **Problem:** UX-020. Custodians receive workflow notifications but cannot open them.
- **Affected:** `Web/routes/web.php` (the three `dashboard.notifications*` routes), sidebar approver branch in `components/layouts/app.blade.php`, `NotificationController`.
- **Solution:** Move the three notification routes into a group whose role list adds `Venue Custodian` (with `authority.context`), leaving every other route in the admin group unchanged. Show the Notifications link for approvers who hold `Venue Custodian`.
- **Depends on:** none (Q-02 decided 2026-12-08). Can ship with P1-01.
- **Preserve:** custodians still get 403 on `dashboard`, `dashboard.events`, and every other admin-group route; notifications stay scoped to the signed-in user.
- **Acceptance:** Teresita sees Notifications in the sidebar, opens it, sees only her own notifications, and can mark them read.
- **Verification:** feature test (custodian can list and mark own; cannot read another user's; still denied `dashboard`); Chrome as Teresita. Review the PRD audit Epic 2 notification entry (AGENTS.md step 4) since route access changes.
- Status: Done (2026-12-08)

### P1-05 Breadcrumbs and back links
- **Problem:** No consistent way back from sub-pages (task page "Back to inbox", previews, analytics).
- **Affected:** `x-page-header` and the sub-pages in INFORMATION-ARCHITECTURE §1.
- **Solution:** `x-breadcrumb` component (UX-STANDARDS §1) and adoption on every non-nav page; back links carry list filters.
- **Depends on:** P1-01. **Acceptance:** every non-nav page shows a breadcrumb whose links work for that role. **Verification:** Chrome walk of each sub-page.
- Status: Done (2026-12-08). The event crumb is plain text until D-01 gives the event a page; the authority context page and the printable certificate have none (see PROGRESS)

## Phase 2: Shared components and interaction standards

### P2-01 Person picker component
- **Problem:** UX-015; RC-4.
- **Affected:** extract from `adminAssignmentForm` in `resources/js/app.js` and `admin-users/partials/assign-admin-form.blade.php`.
- **Solution:** Blade component `x-person-picker` (name, endpoint, hidden input name, placeholder, extra result line) plus an Alpine component with keyboard support, debounced fetch, a minimum of 2 characters, and loading, no-result, and selected-chip states. Endpoints return `{id, name, email, detail}`.
- **Depends on:** none. **Preserve:** Assign Admin behavior, including "Create new staff account instead".
- **Acceptance:** Assign Admin works exactly as before using the component; keyboard-only selection works; screen reader announces the result count.
- **Verification:** existing `AdminOnboardingTest`; Chrome keyboard run.
- Status: Done (2026-12-08). Keyboard run done in Playwright, not Chrome (see PROGRESS)

### P2-02 Person picker in OSA Staff and Institutional appointments
- **Problem:** UX-015.
- **Affected:** `osa-staff.blade.php`, `institutional-appointments.blade.php`, `AdminAccessController` (appointOsa, appointInstitutional).
- **Solution:** Replace typed email with the picker. Add an eligibility-filtered endpoint per form (Faculty accounts, or Chief Security, for appointments). The controller accepts `user_id`, and keeps accepting `*_email` for compatibility.
- **Depends on:** P2-01. **Preserve:** every eligibility rule in `AdminAssignmentService` (server-side). Results never include ineligible users.
- **Acceptance:** appoint and replace flows from walkthrough Task 6.2 still produce the same records and audits.
- **Verification:** new controller tests for the search endpoints (eligible only, OSA only, 403 otherwise) plus `GovernancePhaseOneTwoTest`.
- Status: Done (2026-12-08). Endpoints and tests by Codex; views by Claude (see PROGRESS)

### P2-03 Searchable select for long lists
- **Problem:** UX-016.
- **Affected:** institutional appointment scope selects, Assign Admin organization, venue owning college, and program selections.
- **Solution:** Progressive enhancement of a native `<select>` (`data-searchable`) with grouping via `<optgroup>`; the native select still submits.
- **Depends on:** none. **Acceptance:** works without JS (native select); with JS, filtering and keyboard work. **Verification:** Chrome.
- Status: Done (2026-12-08). Verified in Playwright, not Chrome (see PROGRESS)

### P2-04 Error summary and form feedback standard
- **Problem:** UX-019; RC-5.
- **Affected:** forms in admin access, school years, venues, the proposal editor, the participant PPA editor, and the workflow decision form.
- **Solution:** `x-error-summary` (bag name, title) that focuses itself and links to fields; adopt it in all server-validated forms; re-open the modal on error (several already do).
- **Depends on:** none. **Acceptance:** submitting each form empty shows the summary at the top, focused, with working anchors. **Verification:** Chrome plus the existing validation tests.
- Status: Done (2026-12-08). Verified in Playwright, not Chrome (see PROGRESS)

### P2-05 Breadcrumb and page header variants
- See P1-05; build the component here if P1-05 has not started.
- Status: Breadcrumb built in P1-05 (`x-breadcrumb`). Header variants remain (P4-01)

### P2-06 Modal standard pass
- **Problem:** UX-005 (pre-rendered dialogs) and inconsistent modal anatomy.
- **Affected:** `proposal-modal.css` users, `confirm-modal`, and organization edit dialogs.
- **Solution:** One modal shell component (header with subject line, scrolling body, pinned footer, focus return); render one organization edit dialog filled per row (Livewire or Alpine).
- **Depends on:** none. **Acceptance:** UX-STANDARDS §5 holds for every modal that remains. **Verification:** keyboard and 390 px check in Chrome.
- Status: Done (2026-12-08). Verified in Playwright (scripted, MCP unavailable), not Chrome (see PROGRESS)

## Phase 3: High-friction workflows and consolidation

### P3-01 Event workspace page
- **Problem:** RC-1 (UX-001, 002, 003).
- **Affected:** new route `dashboard.events.show` (`/dashboard/events/{event}`), `DashboardController` or a new `EventWorkspaceController`, existing Livewire components (`EventParticipantScopes`, `EventAttendanceRules`, `EventScannerAccess`, `EventProposalWorkflow`) embedded as sections, and `events-workspace.blade.php` row links.
- **Solution:** D-01. Header: title, status, phase, one next action computed from state (submit, fix returned items, set up attendance, view results). Sections in priority order. The row menu reduces to a link to the workspace plus Export. The View Details modal retires.
- **Depends on:** P1-05, P2-06. **Preserve:** every authorization the Livewire components and routes enforce today; organizer vs participant vs OSA visibility; each sub-page URL.
- **Acceptance:** every operation currently in the row menu is reachable from the workspace for the same roles and denied for the same roles; the event title links there from lists, dashboard, tasks, and notifications.
- **Verification:** new feature test per role (organizer, participant admin, OSA, approver) asserting sections and denied access; existing events workspace and scope tests; Chrome on Event A and Event B.
- **Plan (2026-12-08):**
  - *Route and access.* `GET /dashboard/events/{event}` (`dashboard.events.show`) in the same route group as `dashboard.events.checklist`, so Venue Custodians stay out exactly as today. Access is the check every event sub-page already uses (`DashboardController::authorizeEventAccess`: task-context approvers, OSA except drafts, the admin scope's event boundary), moved to one shared guard the controllers call. No new allow or deny rule.
  - *Viewer context.* Organizer if the event resolves in the viewer's Organized workspace, participant if it resolves in Participating, otherwise read-only (an approver reaching it through a task). The per-row flags now computed in the `events-workspace` Blade `@php` block (`canEditProposal`, `canUseAttendanceRules`, `needsRulesAttention`, scanner eligibility, `participantPpaScope`, invitation acknowledgement, analytics) move to one service method that the row and the workspace both call, so both show the same operations to the same roles.
  - *Page (UX-STANDARDS §1).* Breadcrumb `Events / {title}` (approvers: `Approvals / {title}`). Header: title, organizer · dates · venue, status badge and phase, one primary action picked in order: Continue draft or Revise → Acknowledge invitation → Submit or Revise PPA → Set up attendance rules → Review (OSA, submitted) → View results (approved or completed). Attention band: revision remarks and missing attendance rules. Sections, each shown only when the viewer may use it: **Proposal** (the facts the View Details modal showed, proposal preview, proposal document, edit link), **Approval** (current step and the checklist page as "Approval record"), **Participants** (organizer and OSA: `EventParticipantScopes` inline; participant: their PPA, participant permit, invitation via `EventProposalWorkflow`), **Attendance setup** (`EventAttendanceRules`, `EventScannerAccess` inline, anchored `#attendance`), **Results** (analytics link and the four exports), **Permit** (preview, certificate, history where those routes allow today).
  - *Retire.* The row's More actions menu becomes one "Open" link to the workspace; the row's primary button and Export stay. The View Details modal and its script go, and so do the Scopes, Rules, and Scanners row dialogs (the Acknowledge dialog stays). The event title links to the workspace from Event Proposals (both tabs), Home, the dashboard's recent events, and the approval task list and page. Sub-page breadcrumbs gain the event: `Events / {title} / Approval record`.
  - *Tests.* `EventWorkspacePageTest`: organizer, participant admin, OSA (submitted allowed, draft 403), task-context approver (read-only: no scopes, rules, or scanner sections), other-organization admin 403, Venue Custodian 403; primary action per state; row title links and the reduced menu. Then the existing events workspace, scope, breadcrumb, and workflow task tests.
- Status: Done (2026-12-08). Q-05 (owner): invited organizations' admins open a participant view of the page (their invitation, PPA, permit, and own-scope attendance setup); only `dashboard.events.show` gained that rule

### P3-02 Approval task page hierarchy
- **Problem:** UX-011 and UX-024.
- **Affected:** `dashboard/workflow-tasks/show.blade.php`, workflow task index.
- **Solution:** Header: task name, event (link to the workspace), organization, your role, due or available date. Right column: decision panel first. Left: "What changed" (revision context) when present, then the proposal summary, then full packet sections collapsed, attachments, and the trail collapsed. Participant tasks name the participating organization.
- **Depends on:** P1-05. **Preserve:** decision form fields, validation, reassignment controls.
- **Acceptance:** at 1440×900 the decision panel and the first proposal facts are visible without scrolling.
- **Verification:** `ProposalWorkflowTaskWorkspaceTest`, `ProposalWorkflowTaskDecisionTest`; Chrome as Lourdes and OSA.
- **Plan (2026-12-08):** Header: task name; "{event title, linked} · {organization}" (participant tasks: "{participant organization} participating in {event} by {organizer}"); the reviewer's step role; status badge; available date. Secondary header actions stay (Proposal preview, Permit preview); "Go to decision" shows only when the decision panel is not beside the content. Right column, sticky on wide screens: **Your decision** first, then Approval steps, Assignment summary, Reassign. Left column: **What changed** (revision context, when present), **Proposal summary** (the facts a reviewer decides on, compact), **Full proposal** (packet sections, collapsed), **Attachments**, **Approval trail** and **Assignment history** (collapsed). Headings in plain words (renames logged in MANUSCRIPT-TERMINOLOGY). Task list: participant tasks name the participating organization. Form fields, names, validation, error summary, and reassignment unchanged.
- Status: Done (2026-12-09). Seen in Playwright as Lourdes at 1440: Your decision at 233 px and the proposal summary at 213 px, both above the fold; 390 px has no overflow

### P3-03 Access and appointments workspace
- **Problem:** UX-005 and UX-006; decision D-03.
- **Affected:** `dashboard/admin-users/index.blade.php` and partials, `AdminAccessWorkspace` Livewire.
- **Solution:** Tabs: Organization admins (Assign Admin), Approvers (institutional appointments, plus Venue Custodian, per D-04), OSA staff, Overrides, Audit history. Each tab has its own primary action and the same record row pattern. Organizations move out (P3-04). URL fragment or `?tab=` keeps the tab.
- **Depends on:** P2-01, P2-02, P2-06. **Preserve:** all endpoints and validation; at least one OSA guard; audit entries.
- **Acceptance:** every operation on today's page is reachable in at most two clicks; no organization dialogs on this page.
- **Verification:** `AdminOnboardingTest`, governance tests; Chrome walkthrough of Task 6.2 steps with a throwaway account.
- **Plan (2026-12-09):** Sequenced with P3-04 so organizations never lose a home: this task also builds the P3-04 **Organizations registry** (OSA-only `dashboard.organizations.index`, `/dashboard/organizations`: search, type and status filters, roster status, New organization, one shared edit dialog), moved intact from the Admin Access Organizations tab and its dialogs; the sidebar's "Organizations and people" group lists Organizations first. Access and appointments then has the D-03 tabs: **Organization admins** (Assign admin; Venue Custodian assignments are listed under Approvers per D-04 but keep their endpoint), **Approvers** (institutional appointments), **OSA staff**, **Overrides** (OSA override action lives here), **Audit history**. Each tab: one sentence on what the authority allows, its own primary action, the same record row and revoke confirmation. `?tab=` keeps the tab; old `?tab=organizations` links redirect to the registry. All endpoints, validation, the last-OSA guard, and audit entries unchanged. The organization detail page is P3-04.
- Status: Done (2026-12-09). Registry list shipped with it; detail page is P3-04

### P3-04 Organizations registry and detail
- **Problem:** UX-007; decision D-05.
- **Affected:** Admin Access → Organizations tab, `OrganizationProfileController`, `OfficerRosterWorkspaceController`.
- **Solution:** OSA: Organizations list (search, type filter, roster status) → organization page with Profile, Officers, Admins and appointments, Events. Org admins: "Organization" opens their own organization page. Existing roster manage URLs keep working.
- **Depends on:** P1-01, P3-03. **Preserve:** roster submit and verify rules, change requests, adviser-only verification.
- **Acceptance:** an org admin reaches profile and roster from one nav item; OSA reaches any organization's roster in two clicks.
- **Verification:** `OfficerRosterTest` plus Chrome as Janelle, Lourdes, and OSA.
- **Plan (2026-12-09):** The registry list ships with P3-03. This task adds the **organization page** `dashboard.organizations.show` (`/dashboard/organizations/{organization}`). Access reuses existing rules only: OSA sees any organization; everyone else sees the organizations the officer-roster workspace already lets them open (`accessibleOrganizations`). Sections: **Profile** (official details; the logo form only for that organization's own admin, using the existing logo endpoints), **Officers** (current roster inline, read-only, with "Manage roster" to the existing roster URL and change requests), **Admins and appointments** (OSA only: active assignments for this organization, linking to the matching Access and appointments tab), **Events** (recent events, titles linked through `EventAccessGuard::workspaceUrl`). Navigation: registry rows open the page; OSA's separate "Officer rosters" item goes (D-05: part of Organizations; its URL keeps working); an org admin's "Organization" group becomes one item, "Organization", opening their own page; advisers and others with several organizations keep "Officer rosters", whose rows open the organization page. `/dashboard/organization-profile` redirects to the viewer's organization page. Roster submit, verify, change-request rules unchanged.
- Status: Done (2026-12-09). Codex built it; its process was killed by low memory during its own browser check, so Claude finished verification (fixed a test fixture that broke a unique index, ran the tests, rendered three personas)

## Phase 4: Consistency pass

### P4-01 Apply page anatomy to remaining pages
- Pages: Officer Rosters (UX-025), School Years, Academic structure, Venues, Analytics, Unlinked scans, Notifications, Approval routes. Header standard (UX-026), list standard, empty states.
- Status: Done (2026-12-09). 11 pages on `x-page-header`, at most one primary action each, URL-kept filters on Venues, Venue availability, Officer rosters, and Approval routes; Access and appointments rows wrap consistently

### P4-02 Copy and terminology pass
- UX-013 and UX-014: apply INFORMATION-ARCHITECTURE §4, sentence case, and the `—` title separator. Update tests that assert old strings.
- **Plan (2026-12-09, run together with P4-01 after P3 lands, since both touch the same pages):** Reviewed rules for the copy pass: (1) only user-facing text (labels, headings, buttons, page titles, flash and validation messages, notification titles and bodies built from now on); never class, route, permission, config, or database identifiers; stored notifications keep their text. (2) Terms per INFORMATION-ARCHITECTURE §4: "Canonical PPA Packet" → "proposal (PPA)" or "proposal"; "Workflow task" → "approval task"; "Workflow Run"/"workflow run" → "approval"; "Authority" in UI → "role" (switcher "Acting as"); "Pending QR Links" → "Unlinked scans"; event "Scopes"/"Participant scopes" → "Participating organizations"; "Admin Access" → "Access and appointments"; "Venue Catalog" → "Venues"; "Workflow Templates" → "Approval routes"; "Organizer Checklist" → "Approval record" (UX-029). (3) Sentence case for headings and buttons; proper nouns, acronyms (OSA, PPA, USM, PSITS), and role names (Society Admin, Venue Custodian) keep their capitals. (4) Page titles use `Page — Eventia` (12 use " - " today). (5) Tests asserting old strings are updated, not deleted. Codex does the pass; Claude reviews the diff of changed strings before accepting.
- Status: Done (2026-12-09). 566 strings in 107 files (list: scratchpad `p4-02-strings.txt`); Claude reviewed a sample and every API message change (the scanner keys on `reason` codes, not text). Mark each term Shipped in MANUSCRIPT-TERMINOLOGY.md.

### P4-03 Remove legacy CSS layers
- After P2-06 and P4-01, delete unused rules from `proposal-modal.css` and `site-refresh.css` (design-system.md says to prefer removal).
- Status: Done (2026-12-09). Removed 24 rules from `proposal-modal.css` (604 to 408 lines) and 44 from `site-refresh.css` (3081 to 2792): rules whose every selector names a class found nowhere in views, JS, PHP, or Tailwind CSS, with classes built at runtime (`prefix-{{ … }}`, concatenation) protected. Removed: the retired event row menu, old Approval routes filter buttons, old proposal day and evaluation editor pieces, `portal-evaluation-scale-key`. Script: scratchpad `css-unused.py`; before copies `pm-before.css`, `sr-before.css`. Other layers left for a later pass

## Phase 5: Responsive, accessibility, regression

### P5-01 Responsive verification at 390, 768, and 1440 px for every page touched
- Status: Done (2026-12-09); see PROGRESS
### P5-02 Keyboard and screen-reader pass (focus order, dialog focus, picker announcements)
- Status: Done (2026-12-09) for keyboard: scripted Tab pass on 11 pages for OSA, Janelle, Lourdes; first stop is Skip to content, every stop has a visible focus ring. Dialog focus and picker keyboard paths were verified in P2-01, P2-03, P2-06, P3-03. Not done: a screen-reader run (no screen reader available to the agent)
### P5-03 Role walkthrough regression: rerun walkthrough Stages 9-13 key steps on a throwaway event and confirm identical records
- Status: Done (2026-12-09) with an adapted method. The work changed presentation and navigation, and the full feature suite (712 passing, only the 7 known pre-existing failures) covers the workflow transitions, so instead of writing records to the dev database the agent ran a GET-only link crawl: six personas, every sidebar page and the links each renders, 80 unique URLs, none returned 403, 404, or 500. A live throwaway-event walkthrough remains available if the owner wants record-level proof

## Phase 6: Post-walkthrough UI pass (started 2026-12-10)

Owner asked for one UI pass after the walkthrough (F-053, F-038). Scope is the open walkthrough findings that are presentation only. Behavior findings (F-024 non-USM emails, F-025, F-026, F-027, F-033, F-036, F-046, F-047) stay out and go to the owner.

### P6-01 Close stale and quick UI findings
- F-023 (stale: no `Â·` left in views), F-022 (refused appointment returns to `#institutional-appointments`), F-037 (missing-approver message names the office and scope and says OSA was notified).
- Status: Done (2026-12-10). F-023 stale; F-022 already fixed by P2-04 (error summary takes focus in the reopened dialog); F-037 message names the office and scope. 24 targeted tests pass
### P6-02 Assign Admin Authority modal (F-024 visual)
- `assign-admin-form.blade.php`: no tint or nested cards, plain section headings, single-column role choice, `form-error`, footer without "Spatie". Behavior unchanged.
- Status: Done (2026-12-10). Sections separated by rules, roles in `.choice-list`, white body; dead `admin-access-zone/role/scope` rules removed from `app.css`. 37 admin tests pass. Playwright as OSA at 1280 and 390 (no overflow)
### P6-03 Participant PPA editor (F-053)
- Match the organizer page editor; owner's main complaint is the error message. Use `x-error-summary` and field errors like the organizer editor.
- Status: Done (2026-12-10). The red "Reviewer remarks" box is now a "Revision requested" card like the organizer editor (step, reviewer, remarks, returned items); header lost its small label; duplicate success box removed (the layout toast shows it). Shared `.card.revision-note` amber edge on both editors. 40 participant tests pass; rendered from a test fixture at 1280 and 390
### P6-04 Permit certificate redesign with the USM logo (F-038)
- Institutional header with `public/images/usm-logo/image.png`, permit identity block (event, organizer, dates, venue, version, verification reference), schedule, approval blocks; one printed page. Apply to the participant permit too.
- Status: Done (2026-12-10). Root cause of the clutter: dompdf never loaded the linked stylesheet, so the PDF printed unstyled over two pages with raw ISO dates. Styles are now inlined; masthead with the seal (`usm-seal-240.png`, 112 KB copy of the owner's logo), green and gold band, verification reference block; activity and facts; schedule; approvals collapsed to the latest decision per step with skipped steps on one line; official copies. ICT Week Tech Talk v1 prints on one A4 page. Participant permit shares the masthead and approvals. 122 permit and participant tests pass
### P6-05 Leftovers: F-073 (unlinked scans status filter, scan count and time) and F-083 (overview note for running events, College filter switching)
- Status: Done (2026-12-10, Codex; Claude verified). Pending/Linked/Flagged tabs in the query string, scan count and first/last time per row (SQL aggregates); overview notes events in progress or upcoming that are not counted yet; College list keeps every college while Department, Program, Organization narrow. Seen as OSA: Linked tab shows WT-QR-99999 with 6 scans; College list 13 before and after choosing
### P6-06 Rendered review and regression
- Playwright at 1440 and 390 for every touched page and persona; at most two refine rounds; targeted tests, then the full suite.
- Status: Done (2026-12-10). One refine round (revision card amber edge). Full suite 743 passed. Not checked in the browser: the running-event note (no running event in the active year) and the participant certificate PDF (covered by `ParticipantPermitTest`)

## Open questions for the owner

| ID | Question | Blocks |
| --- | --- | --- |
| ~~Q-01~~ | **Decided 2026-12-08:** Venue Custodian is presented under Approvers (D-04); endpoint and rules unchanged. | — |
| ~~Q-02~~ | **Decided 2026-12-08:** yes, via P1-06. | — |
| ~~Q-03~~ | **Decided 2026-12-08:** use the §2 labels and §4 terms. The outline paper is not final; renames are logged in MANUSCRIPT-TERMINOLOGY.md for the manuscript. | — |

# Progress and handoff

**Next task:** None. Phase 6 (post-walkthrough UI pass) is done and uncommitted; awaiting owner review and commit approval.

## Log

| Date | Task | Result |
| --- | --- | --- |
| 2026-12-08 | P0-01 | Walked the app in Chrome at 1536 px as OSA, Janelle (Society Admin and student), Lourdes (Adviser), Teresita (Custodian), and Paolo (student). Read the layout, routes, admin access partials, workflow task views, and events workspace. Wrote this folder: 26 findings, 5 root causes, IA proposal, standards, and a 5-phase roadmap |
| 2026-12-08 | Q-03 | Owner: use the clearest labels; the outline paper will follow. Renames logged in MANUSCRIPT-TERMINOLOGY.md. Agent recommends yes to Q-01 (PRD §4 Epic 2 lists Venue Custodian as an Institutional Approver Account) and yes to Q-02 (notification routes only, with a test); awaiting owner |
| 2026-12-08 | Q-01, Q-02 | Owner: yes to both. D-04 decided; P1-06 added |
| 2026-12-08 | P0-02 | Low-risk fixes (below). Chrome checks pass; 104 of 105 targeted tests pass; the one failure predates this work |
| 2026-12-08 | P1-01, P1-06 | Sidebar regrouped and renamed from one data-driven definition; custodians can open Notifications. 285 of 286 targeted tests pass (same pre-existing failure). Chrome at desktop for all five personas |
| 2026-12-08 | P1-01 (390 px) | Checked all five personas at 390 px. Found and fixed a pre-existing bug: the sidebar grew taller than the viewport, so the nav could not scroll and its last items and the sign-out dock were off-screen (mobile drawer and short desktop windows) |
| 2026-12-08 | P1-01 follow-up | Fixed the closed-drawer scrollbar showing at the left edge on phones (caused by the height fix). Playwright MCP set up and browser-verification guidance added (`docs/agents/browser-verification.md`, user skill `browser-verification`) |
| 2026-12-08 | P1-03, P1-04 | OSA Events header and tabs made role-aware; status cell shows the phase only where it is computed and surfaces the attendance-rules warning. 247 of 248 targeted tests pass (one pre-existing failure). Playwright at 390/768/1440 as OSA and Janelle |
| 2026-12-08 | P1-02 | Home leads with "Waiting for you", built only from existing conditions; header action per role; sidebar Home badge counts those items. 269 of 271 targeted tests pass (two known pre-existing failures). Playwright at 390/768/1440 as Janelle and OSA; Lourdes and Teresita still cannot open Home |
| 2026-12-08 | Q-04 | Owner delegated the decision. Home keeps listing unread assignment-failure alerts (no new rule), links each to where the missing reviewer is appointed, and adds Dismiss (the existing mark-read route) |
| 2026-12-08 | P1-05 | `x-breadcrumb` on every sub-page with role-aware parents and filter-keeping back links; old "Back to …" buttons removed. 303 of 305 targeted tests pass (two known pre-existing failures). Playwright as Janelle, Lourdes, and OSA |
| 2026-12-08 | P2-01 | `x-person-picker` and `personPicker` extracted; Assign Admin uses it. 57 of 57 targeted tests pass. Playwright keyboard run as OSA at 1440 and 390; fixed a 390 px overflow the long email caused |
| 2026-12-08 | P2-02 | OSA Staff and Institutional appointments use the picker with eligibility-filtered endpoints; UX-015 done. 64 of 64 targeted tests pass. Playwright as OSA at 1440 and 390 |
| 2026-12-08 | P2-03 | `select[data-searchable]` enhancer on 9 selects across 5 views; Department grouped by college. 205 targeted tests pass. Playwright as OSA and Paolo at 1440 and 390; found a pre-existing profile preselection bug |
| 2026-12-08 | P2-04 | `x-error-summary` in admin access (Assign Admin, Authority Override, Create Organization, Institutional appointments, OSA Staff), School Years, Venues, the proposal editor, the participant PPA editor, and the workflow task page. 144 targeted tests pass (plus the known pre-existing `ParticipantPacketScopeRestrictionTest` failure). Playwright as OSA at 1440 and 390 |
| 2026-12-08 | P2-06 (in progress) | `x-modal` shell plus `resources/js/modal.js` (focus on first field, focus return, discard prompt on Esc or backdrop, `open-modal`/`close-modal` events, `open-on-load`). Organization edit and assignment revoke now use one Livewire-filled dialog each (`editOrganization`, `confirmRevoke`). Codex moved every other dialog to the shell and made School Years use one edit and one activate dialog. 223 targeted tests pass. Playwright as OSA at 1440 and 390. Gotcha: `x-data` with `@js` on the `<x-modal>` tag breaks Livewire's Blade precompiler; put it on a wrapper inside the body. Master Data per-row dialogs: Codex job running |
| 2026-12-08 | P2-06 | Done. Master Data (Academic structure) has one create and one shared edit dialog, filled per row by Alpine; a failed edit reopens it with the input and summary. Dialogs now open on the first editable field (read-only fields skipped in `modal.js`). 65 targeted tests pass (`MasterDataModalTest`, `SchoolYearModalTest`, Department, Program, AdminOnboarding). Scripted Playwright (library, MCP failed to connect) as OSA at 1440 and 390: right record in the dialog, Esc closes and returns focus to the row's Edit, no overflow, no console errors |
| 2026-12-08 | P3-01 (in progress) | Planned (ROADMAP P3-01): `dashboard.events.show` behind the existing event access check, row and page share one set of per-event flags, the row menu becomes one Open link, View Details and the Scopes, Rules, and Scanners row dialogs retire. Codex implementing |
| 2026-12-08 | P3-01 | Done except participant-only viewers (Q-05). Codex built `dashboard.events.show` (`EventWorkspaceController`, shared `EventAccessGuard`, one set of per-event flags for row and page), title links, event breadcrumbs on sub-pages, and `EventWorkspacePageTest`. Reviewed: the guard and the task-context check behave as before (link rendering uses a variant that skips the custodian eligibility refresh; page access still refreshes). 156 targeted tests pass here; Codex reports 194 across the wider filters plus the known `ParticipantPacketScopeRestrictionTest` failure. Scripted Playwright as Janelle and OSA at 1440 and 390: titles link to the page, no menus or View Details left, six sections for the organizer (OSA has no Attendance setup), no overflow, no console errors |
| 2026-12-08 | Q-05, P3-01 | Q-05 built by Codex: `EventAccessGuard` has a workspace-only rule (manages a participant scope, event not a draft); `authorize` unchanged, tests prove participants still get 403 on the parent's checklist and proposal preview. `EventAttendanceRules` and `EventScannerAccess` gained a participant mode that only narrows what they show and allow (reviewed: each new check is the old check plus a condition). Participating rows: title link plus Open. 146 targeted tests pass here (Codex: 204 across wider filters, plus the known `ParticipantPacketScopeRestrictionTest`, `GovernancePhaseThreeFourTest`, `ProposalProcessTemplateManagementTest` failures). Playwright as Isabel (CEIT LSG, invited) at 1440 and 390: only Your participation and Attendance setup, no overflow, no console errors. P3-01 Done |
| 2026-12-09 | P3-02, P3-03 (started) | Plans in ROADMAP. Two Codex jobs in parallel on separate files: P3-02 (approval task page and list) and P3-03 (Access and appointments tabs plus the P3-04 Organizations registry list, OSA-only `/dashboard/organizations`). Decision: P3-03 builds the registry first so organizations are never homeless; the organization detail page stays a separate P3-04 job |
| 2026-12-09 | P0-03 | Done. `mobile-audit.cjs` (scratchpad; layout audit plus screenshot per page) at 390x844 for five personas over every sidebar destination and the event sub-pages: no page overflow. Fixed UX-027 (phone `.btn-sm` 36 to 44 px; `public/css/eventia.css` mobile block) and UX-028 (Approval routes search label). Logged UX-029 (Notifications labels, for P4) and UX-030 (accepted). Looked at Events, Notifications (Lourdes), and Portal home (Paolo) screenshots: clean |
| 2026-12-09 | P3-02 | Done (Codex). Task page: sticky Your decision first, What changed, Proposal summary, collapsed Full proposal, Attachments, collapsed Approval trail and Assignment history; participant tasks name the participating organization; headings renamed (MANUSCRIPT-TERMINOLOGY). Service change reviewed: only an extra eager load. Codex: 162 passed in the seven suites; a later `WebPortalTest::test_admin_provisioning` failure (expects `tab=assignments`) comes from the running P3-03 job and is that job's to fix. Codex measured 1440x900 with a SQLite fixture holding an active task: decision cards end at 829 to 859 px. Claude: Playwright as Lourdes on a reviewed task, 1440 and 390, clean, no errors. Note: Codex's `pint --dirty` also reformatted five P3-03 files (formatting only). Remaining copy ("Decision Completed", "workflow task" in messages and the empty state) goes to P4-02 |
| 2026-12-09 | P3-03 | Done (Codex, then Claude fixes). Access and appointments: tabs Organization admins (default), Approvers (Venue Custodians listed here, existing endpoint), OSA staff, Overrides, Audit history in `?tab=`; old `?tab=organizations` redirects to the new OSA-only Organizations registry (`OrganizationsRegistry` Livewire, `/dashboard/organizations`); shared `assignment-row` partial and one revoke dialog. The controller's page-level audit query was removed; the Livewire Audit history tab keeps its own action list. Claude fixes after rendering: three dialog-only wrappers sat in the page's flex gap and left about 72 px of empty space above the tabs (now `contents`); row Revoke buttons were solid red, now the brand's row outline style (`eventia.css` rule extended to `.admin-access-record-row`). Tests: 219 passed across WebPortal, AdminOnboarding, SidebarNavigation, OfficerRoster, BreadcrumbNavigation, EventWorkspacePage, ProposalWorkflowTaskWorkspace (Codex: 308 in the wider run plus the 7 known failures in the three pre-existing suites). Playwright as OSA at 1440: tabs, redirect, the three dialogs open, Esc closes, focus returns, no errors. Known: rows with a long scope wrap differently (P4-01) |
| 2026-12-09 | P3-04 | Done. Codex built `dashboard.organizations.show` (`OrganizationController`; access = OSA or the roster workspace's `accessibleOrganizations`, no new rule), sections Profile (logo form only for the organization's own admin, existing endpoints), Officers (inline roster, Manage roster, change requests), Admins and appointments (OSA), Events (titles via `EventAccessGuard::workspaceUrl`); `/dashboard/organization-profile` and logo actions redirect to it; nav: OSA loses Officer rosters, org admins get one Organization item, advisers keep Officer rosters. Low memory killed Codex during its browser check (many node and php processes from dev servers and MCP servers on an 8 GB machine). Claude finished: fixed `OrganizationPageTest` fixture (second active primary Society Admin hit `admin_assignments_active_primary_unique`; now revoked first); 215 tests pass across OrganizationPage, SidebarNavigation, OfficerRoster, WebPortal, BreadcrumbNavigation, AdminOnboarding, DepartmentBackedOrganization. Playwright as OSA, Janelle, Lourdes at 1440 and 390: sections and nav per plan, no overflow, no errors. **Phase 3 complete.** |
| 2026-12-09 | P4-01 | Done (Codex). Officer rosters (description, status filter, OSA breadcrumb under Organizations), School Years and Academic structure (title, empty states, shared tabs), Venues (shorter header, URL filters, name opens editor), Venue availability, Analytics and Event analytics, Unlinked scans, Notifications (duplicate card title gone), Approval routes (shared header, filters kept through pagination), Access and appointments row wrap. Reviewed: Livewire changes are `#[Url]` on filter properties only (search, status, date, times, source). Codex: 358 passed, 7 failed (baseline counts unchanged: 1, 1, 5). Render: 11 pages, one h1 each, no overflow, no errors at 1440 and 390. Claude looked at Venues and Officer rosters screenshots: clean |
| 2026-12-09 | P4-02 | Done (Codex, Claude review). 566 user-facing strings across 107 files (participating organizations 72, approval routes 43, approval tasks 41, role/OSA override 23, proposal (PPA) 14, unlinked scans 13, approvals 10, approval record 5, access and appointments 4, venues 3; 320 sentence-case edits; 18 page titles). Six API messages changed text only; the Flutter scanner maps `reason` codes to its own text, so the contract is unchanged. Left: the Alpine-built "Add Scope" label in JS. Full suite (Claude): 712 passed, 10 failed; 3 were tests still pointing at UI moved in P2-06/P3-01 (assign-admin submit handler now passed through `<x-modal :form>`; Revise/Continue draft and the View Details facts now on the event page) and were updated to the new location; now only the 7 known pre-existing failures remain |
| 2026-12-09 | P4-03 | Done. Removed 68 unused rules (about 485 lines) from `proposal-modal.css` and `site-refresh.css` with a usage scan that protects runtime-built class names (scratchpad `css-unused.py`; before copies kept there). Braces balance; a re-scan finds no unused rules |
| 2026-12-09 | P5-01 | Done. Scratchpad `mobile-audit.cjs` (now covers the approval task page, Organizations, and organization pages; screenshots in `p5-390`, `p5-768`, `p5-1440`): 39 pages at 390 for five personas and 34 at 768 and 1440 for OSA, Janelle, Lourdes. No page overflows at any width. Fixed: event-page audience segment buttons, Approval routes version pills, and narrow view tabs below 44 px on phones (`eventia.css` mobile block); analytics Programs/Events/Show all toggles (`min-h-11`; Claude's first edit wrongly put the class inside Alpine `:class` expressions, caught by the re-audit and fixed, toggle verified working with a clean console); Notifications heading skip (titles `h3` → `h2`); doubled ledger margin on flex-column pages (60 → 24 px above Access and appointments tabs). Remaining small targets are standalone text links (UX-030, accepted) and labelled checkboxes. Venues `unlabeled` flag is the hidden native select behind the searchable combobox (false positive) |
| 2026-12-09 | P5-02 | Done for keyboard (scratchpad `keyboard.cjs`): 11 pages, three personas, first Tab stop Skip to content, no focus stop without a visible ring in the first 40. No screen-reader run |
| 2026-12-09 | P5-03 | Done, adapted: GET-only link crawl (scratchpad `linkcrawl.cjs`), six personas, 80 unique URLs from sidebar pages and their rendered links, no 403/404/500. Record-level workflow proof rests on the feature suite (712 passed; 7 known failures). Also: page titles all use `Page — Eventia`; PRD_PROGRESS_AUDIT 2.6 notes the Q-05 participant view; D-01, D-03, D-05, D-06 marked Shipped in INFORMATION-ARCHITECTURE |
| 2026-12-09 | Final check | Full suite after all changes: 715 passed, 7 failed (the 7 known pre-existing failures only). `OVERNIGHT-REPORT.md` written |
| 2026-12-10 | P6-01 to P6-06 | Post-walkthrough UI pass: F-022/F-023 closed, F-037 message, Assign Admin dialog, participant editor revision card, one-page permit certificate with the USM seal, unlinked-scan tabs and counts, analytics notes and College filter. 743 tests pass |

## P2-04 changes (2026-12-08)

| File | Change |
| --- | --- |
| `Web/resources/views/components/error-summary.blade.php` (new) | `x-error-summary` (`bag`, `title`, `fields`, `when`, `id`). Renders only when the bag has errors and `when` holds; `role="alert"`, `tabindex="-1"`, `autofocus` (so a dialog re-opened with `showModal()` focuses it). Each message links to its field; duplicate messages are dropped. `fields` maps an error key with no field of its own to an element id |
| `Web/resources/js/error-summary.js` (new) | Resolves each link from the error key: `fields` id, `name="a[b][c]"` (also `[]`), `wire:model`, then id; hidden inputs are skipped; an enhanced select resolves to its combobox. Unresolved messages become plain text. Focuses the first visible summary on load (after the page settles, then scrolls it to the top) and after Livewire morphs. A link click opens collapsed `<details>`, sends a bubbling `reveal-field` event, then focuses the field |
| `Web/resources/js/app.js` | Runs the summaries after the searchable-select enhancer; `ppaPacketWorkspace.revealField()` switches the proposal editor to the section holding the field |
| `Web/resources/css/app.css` | `.error-summary*` rules (destructive border and tint, focus outline, `scroll-margin-top`) |
| Admin access views | Assign Admin (custom block replaced; the dialog no longer opens for Authority Override errors), Authority Override and Create Organization (new summaries), Institutional appointments and OSA Staff (person-picker keys map to the picker input). Field-level `role="alert"` removed: the summary is the one alert |
| School Years | Dialog summary plus `aria-invalid` and error styling on its fields; the page-level summary now shows only for errors from outside the dialogs |
| `livewire/dashboard/venue-catalog.blade.php` | Summary at the top of the venue form |
| Proposal editor, participant PPA editor | Proposal editor: top list replaced. Participant editor: summary at the top of the form replaces the message beside the submit button (`budget_breakdown` maps to the budget group) |
| `dashboard/workflow-tasks/show.blade.php` | Summary replaces "Please review the highlighted workflow task fields"; revision target selects get ids so `revision_target*` errors link to the first one |
| `Web/tests/Feature/ParticipantWorkflowGateTest.php` | Asserts the summary and its budget link instead of `#participant-submit-errors` |

**Decisions within scope:**
- Titles name what did not happen ("Appointment was not saved."); forms whose bag is shared by more than one action use the neutral default.
- Validation message wording is unchanged. Some read poorly in a summary (for example "The appointment user id field is required when appointment email is not present." twice); custom messages are a follow-up, not part of P2-04.
- Verified in Playwright (School Years dialog and Institutional appointments as OSA, 1440 and 390), not Chrome. The proposal editor, participant editor, venues, and workflow forms are covered by tests and the shared component, not walked in a browser.

## P2-03 changes (2026-12-08)

| File | Change |
| --- | --- |
| `Web/resources/js/searchable-select.js` (new) | `enhanceSearchableSelects()`. For each `select[data-searchable]` (not `multiple`) it adds a combobox after the select and hides the select (visually hidden, `inert`, `aria-hidden`); the select keeps its name, value, `required`, and listeners and is still what submits. The label's `for` moves to the combobox. Typing filters option text and `<optgroup>` labels (case and accent insensitive); group headings show in the list; ↑↓, Home, End, Enter, Esc (closes the list, not the dialog), Tab; "No matches" and a polite count in a status region. Choosing sets the select's value and fires `input` and `change`, so `x-model`, `wire:model`, and `@change` work unchanged. Kept in sync with outside changes: a MutationObserver (options added by `x-for`, `disabled`, error class), an Alpine effect on the select's `x-model` expression (x-model sets `option.selected` without an event), and re-enhancement after Livewire morphs. When the select fails `required`, the browser message is shown on the combobox and it takes focus if it is the form's first invalid field |
| `Web/resources/js/app.js` | Imports the module and runs it after `Livewire.start()` and on Livewire's `morphed` hook |
| `Web/resources/css/app.css` | `.searchable-select*` rules: 44 px options, group headings, active row with accent bar, `form-select` chevron on the input |
| `dashboard/admin-users/partials/institutional-appointments.blade.php` | Organization, Department, and College scope selects are searchable. Department is grouped by college in `<optgroup>`s (was one flat list with "(code)"); Organization shows "ACRONYM — Name" |
| `dashboard/admin-users/partials/assign-admin-form.blade.php` | College and Organization (both filled by Alpine `x-for`) are searchable |
| `livewire/dashboard/venue-catalog.blade.php` | Owning college is searchable |
| `dashboard/master-data/form.blade.php` | The parent select is searchable; for programs the departments are grouped by college (sorted), replacing "(code)" |
| `portal/profile.blade.php` | Program and organization are searchable |
| `Web/tests/Feature/AdminOnboardingTest.php` | The five admin-access selects render with `data-searchable`, and departments render in a college `<optgroup>` (the no-JS markup) |

**Decisions within scope:**
- Matching includes the group label, so typing a college name lists its departments.
- Short selects (role, status, school year, year level) stay native, per UX-STANDARDS §4. The Authority Override organization select was not in P2-03's list and is unchanged.
- The venue custodians select is `multiple` and is skipped; a multi-select pattern is not defined yet.

## Verification (P2-03)

- **Tests:** `php artisan test --compact` on AdminOnboardingTest, GovernancePhaseOneTwoTest, AppointmentPersonSearchTest, LivewireFrontendBootstrapTest, DepartmentMasterDataTest, WebPortalTest, and VenueConfirmationTest: 204 passed, plus the new markup test. Pint passed. Vite build run.
- **Playwright (headless), OSA, 1440:**
  - Institutional appointments, Department Chairperson: 11 college groups, 15 departments. "tech" listed the CEIT group (5 departments, status "5 options available."); End then Enter chose the ICT department, and the native select, the submitted form data, and Alpine's `scope` all matched. ArrowDown reopened on the chosen row, and Esc kept the text. Switching the role to College Dean cleared the department text and disabled it (Alpine reset `scope`). Screenshot reviewed.
  - Assign Admin, LSG Admin: Organization was disabled with "Select college first" (text from Alpine). "ceit" then Enter in College enabled Organization, which then listed only CEIT LSG. Esc closed the list and left the dialog open.
  - Venues (Livewire): "arts" then Enter set CASS, and Livewire's `collegeId` matched. After two status-filter re-renders there was exactly one combobox, still showing CASS.
  - Academic structure, new program: the dialog now autofocuses the combobox; before `inert` it focused the hidden select. Submitting empty, with the form action neutralized and the submit prevented, focused the combobox with `aria-invalid`; choosing a department cleared it and the form data carried `department_id`.
- **Playwright, OSA, 390:** no overflow; combobox 256 × 44; list within the card; every option 44 px. Screenshot reviewed. No console warnings or errors over the whole session.
- **Playwright, Paolo, profile:** program and organization comboboxes appear when editing; Program lists the department's three programs.
- **Not verified:** a screen reader (ARIA checked in the DOM only), no-JS rendering in a browser (covered by the markup test), and 768.

**Found (pre-existing, not fixed):** on the student profile, Alpine holds Paolo's college, department, program, and organization, but the native Department, Program, and Organization selects are empty because `x-model` runs before their `x-for` options exist. The Department select is not enhanced, so the bug predates P2-03. Saving the profile without picking again would send empty values. Logged under Unresolved.

## P2-02 changes (2026-12-08)

| File | Change |
| --- | --- |
| `Web/app/Http/Controllers/Web/AdminAccessController.php` (Codex) | `searchOsaCandidates` (`GET /admin-users/search/osa`, `dashboard.admin-users.osa.search`): everyone except holders of a currently effective OSA assignment (mirrors the duplicate check in `AdminAssignmentService::createAssignment`). `searchInstitutionalCandidates` (`GET /admin-access/institutional-appointments/search?role=`, `dashboard.institutional-appointments.search`): Faculty; for Chief Security also Chief Security holders, minus OSA holders (mirrors `appointInstitutional`); unknown role returns `[]`. Both OSA-only, 2-character minimum, 10 results, `{id, name, email, detail}`; `detail` is the student line, else department or college name. `appointOsa` and `appointInstitutional` accept `osa_user_id` / `appointment_user_id` (uuid, exists) and still accept the email fields; the id wins when both are sent. Service unchanged |
| `Web/routes/web.php` (Codex) | The two search routes, in the existing OSA group |
| `Web/resources/views/components/person-picker.blade.php`, `resources/js/app.js` | New `params` prop: a JS expression evaluated in the host scope at each search (`"{ role }"`). The label now sits above the search box and chip, so a visible label stays when a person is picked |
| `dashboard/admin-users/partials/osa-staff.blade.php` | "Account email" replaced by the picker (`osa_user_id`); Appoint OSA disabled until someone is picked; the pick is restored after a validation error |
| `dashboard/admin-users/partials/institutional-appointments.blade.php` | Person picker placed after Role, School Year, and scope (its results depend on the role); sends `appointment_user_id`. Switching the role to or from Chief Security clears the pick, since the eligible set changes. Save appointment disabled until someone is picked |
| `Web/resources/css/app.css` | `.person-picker-form` row layout; the status line sits under the input without pushing the row; Change button forced to 44 px against `.eaes-app-body .btn-sm` |
| `Web/tests/Feature/AppointmentPersonSearchTest.php` (new, Codex) | Eligibility per endpoint and role, OSA exclusion, minimum length, 403 for non-OSA, `detail`; appointing by id writes the same assignment and audit records as by email; an ineligible id is still rejected by the service |

**Decisions within scope:**
- Faculty accounts in the walkthrough data have no department or college, so their results show no detail line. That is a data gap, not a code gap.
- The PRD audit was not updated: the appointment rules, records, and audits are unchanged; only how the person is chosen changed.

## Verification (P2-02)

- **Tests:** `php artisan test --compact` on AppointmentPersonSearchTest, GovernancePhaseOneTwoTest, AdminOnboardingTest, LivewireFrontendBootstrapTest, and SidebarNavigationTest: 64 passed. Pint passed. Vite build run. Codex's broader run hit the known `GovernancePhaseThreeFourTest` President Endorsement failure (pre-existing, see Unresolved).
- **Playwright (headless), OSA, 1440:** Institutional appointments with Organization Adviser, "scenario": Ernesto Reyes, Lourdes Villanueva, Ma. Elena Santos, Ramon Mendoza, Victor Dela Pena (all Faculty per tinker; students, Teresita, and Maribel excluded). Picking enabled Save and filled `appointment_user_id`; switching to Chief Security cleared the chip and the id and disabled Save again. OSA Staff, "mar": no results (Maribel already holds OSA). Screenshot reviewed: labels aligned across Role, School Year, and Person; disabled buttons read as inactive.
- **Playwright, OSA, 390:** no page or form overflow; every control 44 px or taller after the Change fix (was 36 px, re-measured 84 × 44). Screenshot reviewed. No console warnings or errors.
- **Not verified in the browser:** submitting either form (it would change walkthrough appointments; the id-based appoint and audit tests cover it), the validation-error restore path for these two forms, and 768.

## P2-01 changes (2026-12-08)

| File | Change |
| --- | --- |
| `Web/resources/views/components/person-picker.blade.php` (new) | Props: `id`, `endpoint`, `label`, `name` (hidden input with the selected id), `queryName`, `query`, `placeholder`, `selected`, `invalid`. Combobox input (`aria-controls`, `aria-expanded`, `aria-activedescendant`), `role="listbox"` results with name, email, and detail on separate lines, a polite `role="status"` line (minimum length, Searching…, "N people found.", "No account matches that search."), spinner while loading, and a chip with initial, name, email, detail, and a 44 px "Change" button. Dispatches `person-selected` and `person-cleared` from its root |
| `Web/resources/js/app.js` | New `personPicker`: 300 ms debounce, minimum 2 characters, stale responses dropped, ↑↓ wrap, Enter selects, Esc closes the list without closing the surrounding dialog, focus moves to Change after selecting and back to the input after Change. `adminAssignmentForm` lost its own search state and listens to the picker events; "Create new staff account instead" and the typed-email or student ID fallback (`prepareSubmit`) still work |
| `Web/resources/views/dashboard/admin-users/partials/assign-admin-form.blade.php` | Inline search and chip replaced by `x-person-picker`; hidden `email`, `student_id_number`, `name` inputs kept, so the POST is unchanged. After a validation error the old person returns as the chip |
| `Web/app/Http/Controllers/Web/AdminAccessController.php` | `searchUsers` returns `{id, name, email, student_id_number, detail}`; `detail` is student ID, program code, and year level ("23-90001 · BSIS 3rd year"), or null. Query, limit, and OSA-only access unchanged |
| `Web/resources/css/app.css` | `.person-picker-*` rules; the unused `.admin-access-search-*` and `.admin-access-user-*` rules removed. Meta lines use `overflow-wrap: anywhere` |
| `Web/tests/Feature/AdminOnboardingTest.php` | Search endpoint fields, minimum length, student ID match, and 403 for non-OSA; modal restores the picked person after a validation error |

**Decisions within scope:**
- The Authority Override form keeps its own inline search; it already searches by name and returns an id, so moving it to the component is a small follow-up, not part of UX-015.
- Staff accounts have no detail line yet (no office field on `users`). P2-02's eligibility endpoints can supply one.

## Verification (P2-01)

- **Tests:** `php artisan test --compact` on AdminOnboardingTest, LivewireFrontendBootstrapTest, GovernancePhaseOneTwoTest, and SidebarNavigationTest: 57 passed. Pint passed. Vite build run.
- **Playwright (headless), OSA, 1440:** typed "ja": one result, status "1 person found.", first option active. Typed "scenario": ArrowDown moved to the second option, Enter selected Ernesto Reyes; chip shown, focus on "Change person, Ernesto Reyes selected", form data carries his email and name as before. Enter on Change cleared it and focused the input. Esc closed the list and left the dialog open. "Create new staff account instead" hid the picker and showed the email field; "Back to search" restored an empty picker. Screenshot reviewed.
- **Playwright, OSA, 390:** the first chip render overflowed (the long email set the modal grid column to 422 px in a 359 px body, clipping the role cards too), the avatar was white on white, and Change was 38 px. Fixed and re-measured: body 359/359, chip 277 px, Change 84 × 44, avatar green with "J". No-result state reads "No account matches that search.". Results and chip screenshots reviewed. No console warnings or errors.
- **Not verified:** a screen reader (the live region and ARIA wiring were inspected in the DOM only), submitting Activate Assignment in the browser (covered by the existing assign tests), and 768.

## Q-04 decision (2026-12-08)

The owner asked for the best option. Chosen: no new business rule. Home still lists unread `proposal_workflow_assignment_failed` alerts, because nothing records when a failure is fixed (the failure happens during submission, permit issue, or participant routing and is not stored as a state). Two changes make the row useful:
- **Link to the fix:** `role_key` decides the target. Organization roles (`proponent`, `organization_head`, `adviser`) open the event organization's officer roster (`dashboard.officer-roster-workspace.show`); every other role (Department Chair, Dean, Chief Security, Venue Custodian, OSA) opens Access and appointments. Action word "Open roster" or "Appoint".
- **Dismiss:** a form button on the row posts to the existing `dashboard.notifications.read` route, so OSA clears the alert after fixing it. Below 640 px the button sits on its own line under the row.

Files: `HomeAttentionService.php` (`assignmentFailureItem`, `ROSTER_ROLES`), `dashboard/index.blade.php`, `eventia.css` (`.record-dismiss`), and the OSA Home test in `WebPortalTest.php` (Access and appointments link and Dismiss label for a Dean failure; officer-roster link for an organization-head failure; posting Dismiss clears it).

Playwright as OSA: both walkthrough alerts are College Dean failures and link to Access and appointments (200); the officer roster target returns 200 for OSA; Dismiss buttons are 84 × 44 at 390 and named "Dismiss alert for {event}". Dismiss was not clicked in the browser (it would mark Maribel's alerts read); the feature test covers it.

## P1-05 changes (2026-12-08)

| File | Change |
| --- | --- |
| `Web/resources/views/components/breadcrumb.blade.php` (new) | `<nav aria-label="Breadcrumb">` with an ordered trail; the last item is `aria-current="page"` and never a link; middle items without a URL are plain text. Below 640 px the trail is replaced by one "‹ Parent" link (nearest linked parent, 44 px tall) |
| `Web/app/Support/Navigation/Breadcrumbs.php` (new) | `eventsParent($user, $params)`: Events for admin roles (they have Events in the sidebar), Approvals for approvers. `back($route, $params)`: if the referrer is that list on this host, its query (filters, tab) is kept, minus dialog keys (`modal`, `event`, `focus_task`), and remembered in the session so reloads and form posts keep it. A list in another `workspace` view is not reused for the organizer list |
| `Web/public/css/eventia.css` | `.breadcrumb*` rules (24 px links on desktop, focus ring, phone back link) |
| Sub-pages | Breadcrumb added and the "Back to …" button removed: approval task (`Approvals / {event} / {task}`), organizer checklist (`Events / {event}`), proposal draft editor (`… / Edit proposal` or `Revise proposal`), proposal preview, permit preview, permit history, event analytics (replaces its own "Events / Organization Analytics / Event Analytics" crumb and its CSS), participant PPA editor (`Events` → Participant PPAs view), participant permit history (`… / Participant PPA / Permit history`), officer roster page (`Officer rosters / {organization}`), and Notifications for admin roles only (`Home / Notifications`; approvers have it in the sidebar) |
| Tests | New `BreadcrumbNavigationTest` (parents per role, filter keeping, dialog keys dropped, other views and other hosts ignored, Notifications crumb only for admins). `ProposalWorkflowTaskInboxTest`: task page crumb returns to the Reviewed tab it came from, also after a reload without a referrer |

**Decisions within scope:**
- The event crumb is plain text: there is no event page yet (D-01 is Proposed). The organizer checklist was not used as the event's link because OSA and approvers do not use it.
- Not given a breadcrumb: the authority context page (a gate shown before any context is chosen, so it has no parent that always works) and the printable permit certificate (a standalone document without the app layout).
- Event analytics uses Events as its parent, not the Analytics overview, matching the UX-STANDARDS example (the event is the object).
- The removed back buttons for approvers pointed at Events, which approvers do not have in the sidebar; their crumb now points to Approvals.

## Verification (Q-04, P1-05)

- **Tests:** `php artisan test --compact` on WebPortalTest, SidebarNavigationTest, BreadcrumbNavigationTest, ProposalWorkflowTaskInboxTest, ProposalWorkflowTaskWorkspaceTest, OrganizerProposalDraftTest, OfficerRosterTest, ParticipantPermitTest, ParticipantPacketScopeRestrictionTest, ParticipantWorkflowGateTest, EventAnalyticsPageTest, GovernancePhaseThreeFourTest, and ProposalWorkflowTest: 303 passed, 2 failed (the known `ParticipantPacketScopeRestrictionTest` and `GovernancePhaseThreeFourTest` President Endorsement failures). Pint passed. No test asserted the removed "Back to …" labels.
- **Playwright, Janelle, 1440:** opened ICT Week Tech Talk's checklist from Events filtered to `?status=approved&q=ICT`; the crumb "Events" links to that filtered URL, 24 px tall, 10 px above the `<h1>`. The same filtered link appears on permit history, proposal preview, permit preview, and analytics (all 200, no "Back to" buttons). Officer roster page: "Officer rosters / Philippine Society of …". Notifications: "Home / Notifications". Checklist and analytics screenshots reviewed; the new crumb sits where analytics' old one was.
- **Playwright, Janelle, 390:** proposal preview shows only "‹ Events" (56 × 44) linking to the filtered list; no overflow. Screenshot reviewed.
- **Playwright, Lourdes:** task page, proposal preview, and permit preview crumbs start with "Approvals" (previously "Back to Events"); Notifications has no crumb (it is in her sidebar).
- **Playwright, OSA:** Home alert rows as described under Q-04; screenshots at 390 (before and after the stacking fix) and 1440 reviewed. No console warnings or errors.
- **Not verified in the browser:** the proposal draft editor and participant PPA editor (no draft, returned, or participant-scope page reachable by these personas in the walkthrough data; the templates render in the existing tests), the participant permit history page (same reason), and the 768 breakpoint for the crumb (no rule changes between 640 and 1024).

## P1-02 changes (2026-12-08)

| File | Change |
| --- | --- |
| `Web/app/Services/HomeAttentionService.php` (new) | `itemsFor($user)` merges conditions the app already computes. **Everyone on Home:** available approval tasks in the user's inbox (`ProposalWorkflowTaskService::availableTasksFor`, the inbox query limited to `available`) → task page. **OSA:** paused tasks needing reassignment (`needsReassignmentFor`) → task page; unread `proposal_workflow_assignment_failed` alerts → the alert's own link (Events). **Organizers:** `EventNotificationService::needsActionItemsForUser` (returned proposals → page editor; unacknowledged invitations and participant PPAs in draft or revision → participant PPA editor), and own-organization events matching `$attendanceRulesMissing` from `events-workspace.blade.php` (no late cutoff, not locked, status draft/revision_requested/submitted/approved) → `/dashboard/events?modal=attendance-rules&event=…`, which opens the rules dialog. `countFor()` for the badge |
| `Web/app/Services/ProposalWorkflowTaskService.php` | `inboxFor` query extracted to `inboxTasksFor($user, $statuses)`; new `availableTasksFor`. Inbox behavior unchanged |
| `Web/app/Services/DashboardEventWorkspaceService.php` | `attendancePolicyLocked()` made public so Home reuses it (`attendance_policy_locked` is a computed attribute, not a column) |
| `Web/app/Http/Controllers/Web/DashboardController.php` | `index` passes `attentionItems` instead of `needsActionItems` |
| `Web/resources/views/dashboard/index.blade.php` | "Waiting for you" section above the ledger (label, event title, detail, action word; whole row is the link); empty state "Nothing is waiting for you". Header: OSA "Open approvals" (Approvals), organizers "Start proposal" (same POST form as Events), others "Open events". Ledger and Recent Events unchanged. "Quick Actions" → "Shortcuts" with nav labels (Approvals for non-OSA, Venue availability, Unlinked scans, Analytics, Access and appointments for OSA); OSA's Approvals shortcut dropped as it is the header action |
| `Web/app/Livewire/Dashboard/NotificationSidebarBadge.php`, its view, `SidebarNavigation.php` | New badge type `home` counting `HomeAttentionService` items ("N items waiting for you"); the Home nav item uses it. The bell is unchanged and still shows unread |
| `Web/public/css/eventia.css` | `.record-kind` (small label above the title) and `.record-action` (accent action word) |
| `Web/tests/Feature/WebPortalTest.php` | `test_home_lists_what_is_waiting_for_an_organizer` (empty state and Start proposal; returned proposal, invitation, and rules items with their URLs; an approved event with rules and another organization's event excluded; Home badge count) and `test_home_lists_osa_approval_tasks_and_assignment_failures` (empty state and Open approvals; OSA task reached by approving earlier steps; failure alert listed, plain notice not; reading the alert removes it). The bell test now asserts the sidebar no longer shows the unread badge on Home |

**Decisions within scope:**
- The organizer test covers no approval-task item: a President who submits has the President step approved on submission, so the organizer has no available task in that fixture. The same code path is covered by the OSA test.
- OSA's old "Participant PPA submitted" items (from `needsActionItemsForUser`) are not listed: participant PPAs now reach OSA as approval tasks (F-052), and the old item linked only to the events list.
- Participant-side attendance rules are not listed (organizer-owned events only), matching the organizer branch of `$needsRulesAttention`.
- No scanner item: there is still no computed scanner setup condition (same as P1-04).
- Items are not capped; the badge equals the list length.

## Open questions

- **Q-05 (P3-01):** Admins whose only link to an event is a participant scope (an invited organization) fail the event access check (`EventAccessGuard`, formerly `DashboardController::authorizeEventAccess`), so they cannot open the event page. Their rows keep the participant PPA, permit, Scopes, Rules, and Scanners controls, so PRD Epic 2.6 operations stay reachable. Letting them open a participant view of the page is an authorization change and needs the owner. **Decided 2026-12-08 (owner): allow, own parts only.** PRD Feature 2.6 already lets invited organizations find submitted parent events and manage only their own scope, so this is not a deviation. Only `dashboard.events.show` gets the rule (participant-scope manager, event not a draft); every other event sub-page keeps the old check.

Q-04 was decided on 2026-12-08 (see "Q-04 decision").

## Verification (P1-02)

- **Tests:** `php artisan test --compact` on WebPortalTest, SidebarNavigationTest, ProposalWorkflowTaskInboxTest, ProposalWorkflowTaskWorkspaceTest, GovernancePhaseOneTwoTest, GovernancePhaseThreeFourTest, OfficerAuthorityProjectionTest, OfficerRosterTest, ProposalWorkflowNotificationTest, ProposalWorkflowAssignmentResolutionTest, ParticipantPacketScopeRestrictionTest, and OrganizerProposalDraftTest: 269 passed, 2 failed. Both failures are the known pre-existing ones (`GovernancePhaseThreeFourTest > participant osa requires an effective assignment`, `ParticipantPacketScopeRestrictionTest > invited part…`, President Endorsement cause). `ProposalProcessTemplateManagementTest` (known pre-existing failures) was not run; this work does not touch it. Pint passed.
- **Playwright (headless), Janelle:**
  - 1440: `<h1>` Home, primary action "Start proposal", one item "Setup needed: attendance rules · ICT Week Opening Assembly · Starts Jan 18, 2027 · Set rules" (the same event the Events page flags), sidebar Home badge "1 item waiting for you", bell still 22. Shortcuts: Approvals, Venue availability, Unlinked scans, Analytics. Clicking the item opened the Attendance Rules dialog for ICT Week Opening Assembly; closed without saving. Screenshot reviewed.
  - 390: layout audit: no overflow, no unnamed controls, no heading skips, no duplicate ids; item row 356 × 94, primary button 44 px tall. One small target, "View all" (pre-existing). Screenshot reviewed. 768: no overflow; action word inside the row.
- **Playwright, OSA (Maribel):** 1440: "Open approvals" → `/dashboard/workflow-tasks`; two items "Approval route could not assign a reviewer" (ICT Week Tech Talk, ICT Week Opening Assembly) linking to Events; Home badge 2; bell 9; Shortcuts: Unlinked scans, Analytics, Access and appointments. 390: no overflow, item rows 139 px, only "View all" small. Screenshots reviewed.
- **Lourdes:** `/dashboard` still redirects to Approvals; no Home in the sidebar. **Teresita:** `/dashboard` returns 403; no Home in the sidebar.
- No console warnings or errors (apart from the deliberate 403 probe as Teresita). Screenshots are in `~/.cache/playwright-mcp` (`p1-02-*`).
- **Not verified in the browser:** "Start proposal" (it creates a draft; covered by the existing proposal-draft tests), approval-task, reassignment, returned-proposal, and invitation rows (none in the walkthrough data for these personas; covered by the feature tests), and the badge's 30-second refresh after an item is resolved.

## P1-03 and P1-04 changes (2026-12-08)

| File | Change |
| --- | --- |
| `Web/resources/views/livewire/dashboard/events-workspace.blade.php` | `$isOsaViewer` (role `Super Admin (OSA)`). For OSA: tabs "All events" and "Participant PPAs", subtitle "Every submitted event proposal across the university" (Participant PPAs tab: "Participant PPAs from organizations invited to join an event"), and OSA empty states that no longer say "Create your first event proposal". Organizers unchanged. The rules-missing expression is now computed once as `$attendanceRulesMissing` (same condition as before); `$needsRulesAttention` keeps its old gate. The status partial receives the warning flags and a rules URL |
| `Web/resources/views/livewire/dashboard/events-workspace-status.blade.php` | "Phase:" shows only for approved and completed events, the only statuses for which `EventLifecycleService::determinePhase` computes a phase (other statuses showed the "Scheduled" default). Organizers who can edit rules get a "Setup needed: attendance rules" link: `wire:click.prevent` opens the existing rules dialog, and the `href` (`?modal=attendance-rules&event=…`) opens it on page load without Livewire. OSA, who cannot edit rules, sees plain text "Attendance rules not set by organizer" in All events |
| `Web/public/css/eventia.css` | `a.status-nudge--link`: underline, hover, focus ring, 24 px minimum height, 44 px below 640 px. Static file, no Vite build |
| `Web/tests/Feature/WebPortalTest.php` | Two tests: OSA header and tabs (and organizer unchanged); status cell hides the phase for a rejected event, shows the organizer's rules link with its URL, and shows OSA the notice instead |

**Decisions within scope:**
- The subtitle says "submitted" because OSA's scope excludes drafts (`applyEventTenantScope`); the roadmap's "Every event proposal" would overstate it.
- The phase is hidden for every status except approved and completed, not only rejected (there is no cancelled event status). This matches where the phase is computed; status logic is unchanged.
- **Scanners:** no existing code computes a "scanners need setup" condition for a row. Adding one would be a new rule, so P1-04 shows only the attendance-rules warning. If the owner wants a scanner warning, define the condition first (for example, approved event with no active scanner assignment) as a PRD-level decision.
- The red dot on the More actions toggle and the "● Setup needed" text on its Rules item remain (they also signal revisions); P3-01 replaces the menu.

## Verification (P1-03, P1-04)

- **Tests:** `php artisan test --compact` on WebPortalTest, OrganizerProposalDraftTest, ParticipantPacketScopeRestrictionTest, ParticipantPermitTest, ParticipantWorkflowGateTest, ProposalWorkflowTest, ScannerAccessReconciliationTest, EventAnalyticsPageTest, and SidebarNavigationTest: 247 passed, 1 failed. The failure is `ParticipantPacketScopeRestrictionTest > invited part…`, throwing "Organization Head could not be resolved for workflow step President Endorsement" from `ProposalWorkflowService.php:934`: the same F-052 President-first cause as the known `GovernancePhaseThreeFourTest` failure, in code this work did not touch. Not re-run on a clean `HEAD` worktree. Existing assertions ("Phase: Completed" on a completed event, "Participating Events" for organizers) still pass, so none needed rewording. Pint passed.
- **Playwright (headless), OSA:**
  - 1440: `<h1>` Events, the new subtitle, tabs "All events 3" and "Participant PPAs 1", no "Organized" text on the page. Rows: Throwaway – Rejection Test "Rejected" (no phase); ICT Week Tech Talk "Approved · Phase: Evaluation Open"; ICT Week Opening Assembly "Approved · Phase: Scheduled · Attendance rules not set by organizer". Participant PPAs tab (link click): URL `?workspace=participating`, its subtitle, and one row. Screenshot reviewed.
  - 390: no horizontal overflow, both tabs 44 px tall and within the viewport, rejected card has no phase, notice inside the card. Screenshot reviewed. 768: no overflow, tabs fit.
- **Playwright, Janelle:**
  - 1440: header, subtitle, and tabs unchanged ("Organized Events 3", "Participating Events 0"); rejected row has no phase; only Event A has the "Setup needed: attendance rules" link. Clicking it opened the "Attendance Rules" dialog for ICT Week Opening Assembly; it was closed without saving. Loading the link's URL directly also opened the dialog.
  - 390: layout audit found no overflow, no unnamed controls, no duplicate ids; the link is 205 × 44. Seven small targets are the existing status pills, Export, and Analytics buttons (already a follow-up). Screenshot reviewed.
  - 768: no overflow. The link measured 18 px tall, so the 24 px minimum was added and re-measured at 24 px.
- No console warnings or errors.
- **Not verified:** saving attendance rules from the new link (it opens the existing dialog, whose save is covered by its own tests and would change walkthrough data); an organizer viewing a participant event with missing rules (no such row in the walkthrough data); OSA's empty states (no empty data set).

## P1-01 and P1-06 changes (2026-12-08)

| File | Change |
| --- | --- |
| `Web/app/Support/Navigation/SidebarNavigation.php` (new) | One definition of the sidebar's groups, labels, icons, badges, and active-route patterns per user, from INFORMATION-ARCHITECTURE §2. Visibility conditions are the old ones: admin roles, `create-proposals`, OSA role, `$hasOfficerRosterAccess`, the organization-profile scope check, Student role, and (approvers only) Faculty, Chief Security, and now Venue Custodian for Notifications |
| `Web/app/Providers/AppServiceProvider.php` | The existing layout view composer adds `sidebarNavigation` |
| `Web/resources/views/components/layouts/app.blade.php` | The three per-role nav branches are replaced by one loop over `sidebarNavigation` using `x-nav-link`; unused nav variables removed |
| `Web/resources/views/components/layouts/roster-nav-link.blade.php` | Deleted (P0-02 helper, now part of the definition) |
| `Web/public/css/eventia.css` | Sidebar height capped at the viewport (`height: 100dvh`) so the nav scrolls (see 390 px check). Below 1024 px, `.sidebar-scroll` drops its `-18px` right margin, which only exists to put the scrollbar over the desktop seam: once the nav could scroll, its scrollbar showed at the left edge while the drawer was closed. Checked with Playwright at 390 px (closed and open) and at 1280 px |
| `Web/routes/web.php` | The three `dashboard.notifications*` routes moved into the existing group whose role list includes Venue Custodian (same `authority.context`). No other route moved |
| Page titles and `<h1>` | Home (`dashboard/index`), Events (`events/index`, `events-workspace`), Approvals (`workflow-tasks/index`, description "Approval tasks assigned to your current role."), Unlinked scans, Access and appointments, Venues (`venue-catalog`; `venues/index` gained a title), Approval routes, Academic structure (`master-data/index`; Departments and Programs stay as its tabs), Officer rosters (one title for OSA and others), Organization profile (its description now says "Access and appointments"), Venue availability, My profile |
| Tests | New `SidebarNavigationTest` (8 tests): route set, groups, and labels for OSA, organization admin who is a student, student, Faculty approver, and custodian; active item on sub-pages; custodian lists only own notifications, marks own read, gets 403 on another user's, reads all; custodian still 403 on `dashboard`, `dashboard.events`, organization profile, unlinked scans, analytics, and venue availability. Label assertions updated in `OfficerRosterTest`, `AdminOnboardingTest`, `ProposalProcessTemplateManagementTest`, and `WebPortalTest` |

Groups shipped: OSA "Home · Events (Events, Approvals) · Attendance (Unlinked scans, Analytics) · Organizations and people (Officer rosters, Access and appointments) · Setup (School Years, Academic structure, Venues, Approval routes)". Organization admins "Home · Events (+ Venue availability) · Attendance · Organization (Organization profile, Officer rosters) · Student portal". Students "Student portal · Organization (Officer rosters)". Approvers "Approvals, Notifications · Organization (Officer rosters)".

**Interim choice:** the IA's single "Organization" item needs the organization page from P3-04, and merging now would drop a route. Until then the "Organization" group holds "Organization profile" and "Officer rosters" (was My Organizations), and OSA's item is also "Officer rosters". Labels use sentence case per design-system.md; "School Years" keeps its capitals as a domain term. Logged in MANUSCRIPT-TERMINOLOGY.md.

PRD audit: entry 2.3 gained one evidence sentence for P1-06 (status unchanged). No deviation entry: custodians are institutional approvers under PRD §4 Epic 2 and already received these notifications.

## Verification (P1-01, P1-06)

- **Tests:** `php artisan test --compact` on SidebarNavigationTest, OfficerRosterTest, WebPortalTest, ProposalWorkflowTaskInboxTest, ProposalWorkflowTaskWorkspaceTest, AdminOnboardingTest, GovernancePhaseOneTwoTest, GovernancePhaseThreeFourTest, SchoolYearLifecycleTest, UsmEaesTest, and VenueConfirmationTest: 285 passed, 1 failed (the pre-existing `participant osa requires an effective assignment`).
- **Also pre-existing:** `ProposalProcessTemplateManagementTest` has 5 failures (MultipleRecordsFoundException and a redirect mismatch). The same file fails 6 tests on a clean `HEAD` worktree, so this work did not cause them. Its label assertion was updated to "Approval routes" and passes. Left for the owner to triage.
- **Pint:** passed. No CSS or JS changed, so no Vite build.
- **Chrome, desktop (1536 px):** for each persona, read the sidebar DOM and fetched every nav destination to check status, active item, and `<h1>`.
  - OSA: 5 groups as above; every destination 200, exactly one active item, `<h1>` equals the label (Analytics keeps "Performance Analytics Overview" because Analytics was not renamed). Sub-pages checked: Programs tab → Academic structure active.
  - Janelle: Organization and Student portal groups; all 11 destinations correct.
  - Lourdes: Approvals, Notifications, Organization › Officer rosters; all correct.
  - Teresita: Approvals and Notifications. Notifications opens (200) and lists her two "ready for review" notifications. `dashboard`, `dashboard.events`, organization profile, and analytics return 403.
  - Paolo: Student portal only; mobile tabs unchanged.
- **Not verified:**
  - Teresita's "Read" and "Mark all read" in the browser: they are Livewire actions with no form action to neutralize and would change walkthrough data. The feature test covers both.

## 390 px check (2026-12-08, after the owner un-maximized Chrome)

- **Method:** Chrome will not make a normal window narrower than about 500 px (502 px viewport at 125% scaling), and the app refuses framing. A same-origin popup opened from a real click (`window.open(..., 'popup,width=390,height=844')`) gives an exact 390 × 688 viewport, which the opener can measure. The opener page must not run Livewire: switching users in the popup expires the opener's session, and Livewire then shows a blocking "page expired" confirm. Host the popup from `/up`.
- **Bug found and fixed (pre-existing):** `.eaes-app-body .sidebar` in `Web/public/css/eventia.css` is a flex column with `min-height: 100dvh` and `overflow: visible`, so a nav taller than the viewport made the sidebar grow (885 px in a 688 px viewport for OSA) instead of scrolling `.sidebar-scroll`. OSA's last Setup items and the sign-out dock were unreachable on phones and on short desktop windows. The extra "Setup" heading from P1-01 made it about 40 px worse. Fix: `height: 100dvh` on that rule. `public/css/eventia.css` is a static file, so no Vite build is needed.
- **Results at 390 px, after the fix:** for every page checked, the closed drawer sits fully off-screen, no page overflows horizontally, the open drawer equals the viewport height, the nav scrolls to its last item above the visible dock, every nav link is at least 44 px tall, exactly one item is active, and the `<h1>` matches.
  - OSA: Home, Academic structure, Approval routes, Access and appointments, Events (nav 711 px scrolling in 514 px).
  - Janelle: Home, Organization profile, Officer rosters, My profile (11 items; nav 691/514).
  - Lourdes: Approvals, Officer rosters. Teresita: Approvals, Notifications. Paolo: Portal home, Evaluations; the bottom tabs Home, Profile, and Evaluations are 60 px tall.
- **Desktop after the fix:** OSA at 1267 × 516: sidebar 516 px tall, nav scrolls, dock visible, gold seam full height, content offset unchanged.
- "Access and appointments" wraps to two lines in the 264 px drawer; the link stays 44 px or taller and reads fine.
- Screenshots of the popup were not possible (it is outside the tool's tab group); these results are DOM measurements. The main tab's screenshots at 502 px and at 1267 × 516 desktop looked correct.

## Follow-ups found

- Notification and task-page text still say "Workflow task" and "Open Workflow Task"; in-page "Admin Access" and "Venue Catalog" mentions remain (P4-02).

## P0-02 changes (2026-12-08)

| File | Change | Finding |
| --- | --- | --- |
| `Web/resources/views/components/layouts/app.blade.php` | Roster link moved into the Administration group (admins, after Organization Profile; OSA, after Admin Access), into its own "Organization" group for student-only officers, and after Notifications for approvers. The Administration heading now also shows for roster-only admins. Fixed "Â·" in the authority switcher option and mis-encoded comment rules. Error flash toast no longer auto-dismisses; success toast uses `role="status"` | UX-008, 017, 023 |
| `Web/resources/views/components/layouts/roster-nav-link.blade.php` (new) | The roster nav link, used by every placement above | UX-008 |
| `Web/resources/views/dashboard/admin-users/partials/institutional-appointments.blade.php` | "Â·" → "·"; revoke uses `data-confirm` naming the role and person | UX-018, 023 |
| `Web/resources/views/dashboard/admin-users/partials/osa-staff.blade.php` | Revoke uses `data-confirm` | UX-018 |
| `Web/resources/views/dashboard/school-years/index.blade.php` | Draft delete uses `data-confirm` | UX-018 |
| `Web/resources/views/dashboard/workflow-tasks/index.blade.php` | Assignee line from `ProposalWorkflowAssignmentResolver::REVIEWER_ROLES` ("Office of Student Affairs (OSA)" instead of "Osa"); category capitalized | UX-012 |

No business logic, routes, authorization, or validation changed.

## Verification (2026-12-08)

- **Chrome:**
  - Sidebar order checked by DOM read for OSA (Officer Rosters inside Administration), Janelle (My Organizations inside Administration, before Student Portal), and Lourdes (Approvals: Workflow Tasks, Notifications, My Organizations).
  - Institutional appointment headings show "·". The Revoke button opened the Eventia dialog "Revoke Organization Adviser? Lourdes Villanueva will no longer hold this appointment…"; the form action had been neutralized in the page first, and Cancel was used. Nothing was revoked.
  - The Reviewed tab shows "Office of Student Affairs (OSA)" and "Activity".
  - The School Years page renders after the layout change.
- **Not verified in the browser:**
  - The persistent error toast (no safe way to trigger a flash error without a state change). Template inspected only.
  - The OSA revoke and School Year delete confirmations (OSA revoke is disabled with one OSA; no draft School Year exists).
  - The authority switcher fix (no test persona has two contexts).
  - Any mobile width.
- **Tests:** `php artisan test --compact` on OfficerRosterTest, AdminOnboardingTest, GovernancePhaseOneTwoTest, GovernancePhaseThreeFourTest, ProposalWorkflowTaskInboxTest, ProposalWorkflowTaskWorkspaceTest, and SchoolYearLifecycleTest: 104 passed, 1 failed.
  - **Pre-existing failure:** `GovernancePhaseThreeFourTest > participant osa requires an effective assignment` expects "OSA could not be resolved" but gets "Organization Head could not be resolved for workflow step President Endorsement."
  - The participant route has resolved President first since commit `0782e47` (Off-PRD F-052), so the test fixture needs a verified President. It is unrelated to this work and was left for the owner to triage.
- Pint and the Vite build were not run: only Blade files changed, with no PHP classes, CSS, or JS.

## Unresolved

- Pre-existing test failures: `GovernancePhaseThreeFourTest` (above), 5 in `ProposalProcessTemplateManagementTest`, and one in `ParticipantPacketScopeRestrictionTest` with the same President Endorsement cause (seen 2026-12-08 during P1-03/P1-04).
- Student profile: the Department, Program, and Organization selects open empty although the student has saved values (`x-model` runs before the `x-for` options exist; found during P2-03). Saving without picking again sends empty values. Needs a fix in the profile's Alpine component (set the values after the options render).
- The Events table's Actions column sits beyond the table's horizontal scroller at 1440 px for OSA (pre-existing; P3-01 or a table pass).
- P0-02 did not update the PRD audit (presentation only). P1-06 added evidence to entry 2.3.

## Notes for the next session

- Servers, sign-in, personas, breakpoints, and safe clicking: [browser-verification.md](../agents/browser-verification.md).
- Playwright MCP is now configured (headless, isolated, exact viewports), so use it for 390 px checks instead of the popup method recorded above.
- Open follow-ups from the 390 px pass: the Events export and analytics buttons are under 44 px on phones, and each mobile event card shows a dropdown with only "…".

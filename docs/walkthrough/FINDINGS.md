# Findings log

Evidence: **Run** = observed in execution. **Code** = read in source, not reproduced. Findings fixed by the governance module (2026-12-05, see GOVERNANCE-PLAN.md) carry a **Status** line; all others are open. Severity is provisional until discussed with the owner.

## F-001 No supported way to create the first administrator
- **Status:** Fixed 2026-12-05 (governance module, uncommitted on `chore/eventia-rename-and-cleanup`). Phase 1: `eaes:create-first-osa` command (refuses when an OSA exists); OSA Staff appoint/revoke in Admin Access with last-OSA guard; audited.
- **Module / role:** bootstrap / deployer. **Severity:** High. **Evidence:** Run (0 users after seeding), Code
- **Steps:** migrate, seed, look for an administrator.
- **Expected / actual:** a command or seeder / none. The UI needs an existing OSA user, and `OSA_DIRECT_ASSIGNABLE_ROLES` excludes OSA.
- **Impact:** production needs tinker or SQL. A second OSA cannot be appointed in the UI.
- **Root cause:** every assignment path assumes an OSA already exists.
- **Recommendation:** an artisan command that refuses to run when an OSA exists, plus an OSA succession path.

## F-002 School Years have no UI
- **Status:** Fixed 2026-12-05 (governance module, uncommitted on `chore/eventia-rename-and-cleanup`). Phase 2: School Years page (`/dashboard/school-years/manage`) using `SchoolYearLifecycleService`.
- **Module / role:** governance / OSA. **Severity:** High. **Evidence:** Code (no reference in views, JS, or Livewire); Run (POST works)
- **Steps:** sign in as OSA and look for School Year administration.
- **Expected / actual:** create, activate, transition screens / JSON endpoints only.
- **Impact:** onboarding is blocked without an active year.
- **Root cause:** `SchoolYearController` returns only JSON and nothing calls it.
- **Recommendation:** School Year administration page.

## F-003 Master data lacks management screens
- **Status:** Fixed 2026-12-05 (governance module, uncommitted on `chore/eventia-rename-and-cleanup`). Phase 3: Master Data pages for Departments and Programs; Colleges stay seeded.
- **Module / role:** master data / OSA. **Severity:** Medium. **Evidence:** Code
- **Steps:** look for department, college, or program management.
- **Expected / actual:** screens / departments have JSON endpoints only; colleges and programs have no path.
- **Impact:** changes need a seeder or SQL. Non-CEIT colleges with programs get a synthetic "Academic Programs" department. CFCST has neither departments nor programs.
- **Root cause:** institutional data is owned by `UsmInstitutionalDataSeeder`.
- **Recommendation:** one master-data screen.

## F-004 Department Chair, Dean, and Chief Security cannot be appointed
- **Status:** Fixed 2026-12-05 (governance module, uncommitted on `chore/eventia-rename-and-cleanup`). Phase 4: Institutional appointments in Admin Access (`osa_designation`, School-Year-bound); Chief Security and OSA role-only resolver fallbacks removed.
- **Module / role:** approvals / OSA. **Severity:** Critical. **Evidence:** Run (owner, Task 6.1: no Chair or Dean in the role list; POST with `Department Chairperson` rejected, nothing created), Code. Also: Chief Security resolves from any holder of the Spatie role, which `syncUserProjection` never manages because it is not in `ADMIN_ROLES`
- **Steps:** try to assign these roles in Admin Access.
- **Expected / actual:** assignable / absent from direct and override role lists. Only `DemoScenarioSeeder` creates these assignments.
- **Impact:** a clean deployment cannot route a society proposal; resolution throws at submission.
- **Root cause:** the resolver expects role names that the assignment services do not allow.
- **Recommendation:** institutional office assignment in Admin Access.

## F-005 Google login rejects Faculty-only and Chief Security accounts
- **Status:** Fixed 2026-12-05 (governance module, uncommitted on `chore/eventia-rename-and-cleanup`). Phase 7: pending-HR logout removed; shared `HomeRouteResolver` for Google, password, and dev login.
- **Module / role:** authentication / Adviser, Chair, Dean, Security. **Severity:** Critical. **Evidence:** Code
- **Steps:** sign in with Google as a Faculty account.
- **Expected / actual:** Workflow Tasks / logged out with "pending HR roster activation".
- **Impact:** required approvers cannot act in production. Dev login hides this.
- **Root cause:** `GoogleAuthController::handleGoogleCallback` does not recognize roles that the dashboard routes allow.
- **Recommendation:** redirect these roles to Workflow Tasks and align `AuthController::redirectByRole`.

## F-006 Officer rosters and change requests have no UI
- **Status:** Fixed 2026-12-05 (governance module, uncommitted on `chore/eventia-rename-and-cleanup`). Phase 5: organization roster page with change requests, OSA Officer Rosters overview, My Organizations.
- **Module / role:** rosters / President, Adviser, OSA. **Severity:** Critical. **Evidence:** Code
- **Steps:** look for roster preparation or verification.
- **Expected / actual:** screens / JSON endpoints only.
- **Impact:** the main workflow resolves President and Adviser from a verified roster, so it depends on API calls.
- **Root cause:** nothing in the interface calls `OfficerRosterController`.
- **Recommendation:** roster, verification, and change-request screens.

## F-007 Unrelated staff can apparently prepare and verify a roster
- **Status:** Fixed 2026-12-05 (governance module, uncommitted on `chore/eventia-rename-and-cleanup`). Phase 5: only the OSA-designated Adviser for the organization and School Year may initiate or verify rosters and decide change requests.
- **Module / role:** rosters / Faculty. **Severity:** High (privilege escalation). **Evidence:** Run (owner, Task 5.1: Lourdes submitted and verified her own PSITS roster; no OSA step), Code
- **Steps:** as unrelated Faculty, submit a roster naming yourself Adviser for an organization without officers, then verify it.
- **Expected / actual:** denied / appears to be allowed.
- **Impact:** selected members receive organization admin authority.
- **Root cause:** `isEligibleAdviser` accepts any email not starting with `s.`; `authorizePreparer` treats eligibility as permission; `canVerifyRoster` trusts the adviser named in that roster.
- **Recommendation:** OSA-appointed adviser record; separate preparer from verifier.

## F-008 Testing several identities locally is constrained
- **Module / role:** authentication / tester. **Severity:** Medium. **Evidence:** Code
- **Steps:** try to sign in as a new fictional person on web or mobile.
- **Expected / actual:** a test sign-in / web offers Google plus an allowlisted dev login; the app calls only Google, although the API has a password endpoint.
- **Impact:** scanner stages need a real account in the allowed domain or a test arrangement.
- **Root cause:** no mobile equivalent of dev login.
- **Recommendation:** decide before stage 15.

## F-009 Dev login role route writes institutional data on GET
- **Module / role:** developer tooling. **Severity:** Medium, local only. **Evidence:** Code; Run (2026-12-02 13:37 local: `/dev/login/psits-admin` created user "Admin of PSITS" and a self-approved primary Society Admin assignment for PSITS, which blocked Task 5.1)
- **Steps:** open `/dev/login/{role}`.
- **Expected / actual:** sign in / also creates missing institutional data and assignments, including an OSA.
- **Impact:** contaminates any local database.
- **Root cause:** the route bootstraps data with `firstOrCreate`.
- **Recommendation:** look up existing accounts only.

## F-010 Term dates are enforced only for Custodians and OSA overrides
- **Module / role:** authority / all admins. **Severity:** High. **Evidence:** Code
- **Steps:** give an ordinary assignment a past `term_end`.
- **Expected / actual:** authority ends / `AdminAssignment::scopeCurrentlyEffective` ignores the date.
- **Impact:** authority outlives its stated term while the School Year is active.
- **Root cause:** date conditions are limited to those two cases.
- **Recommendation:** apply dates uniformly after checking transition behavior.

## F-011 Default academic year follows the calendar year
- **Status:** Fixed 2026-12-05 (governance module, uncommitted on `chore/eventia-rename-and-cleanup`). Phase 2: academic-year defaults use the active School Year.
- **Module / role:** Admin Access / OSA. **Severity:** Medium. **Evidence:** Code
- **Steps:** in January 2027, assign a role without choosing a year.
- **Expected / actual:** 2026-2027 / stores the text 2027-2028. If that year does not exist, the record links the active year instead.
- **Impact:** text and linked School Year can disagree.
- **Root cause:** `AdminAccessController::defaultAcademicYear` uses `now()->year`.
- **Recommendation:** default from the active School Year.

## F-012 `composer dev` does not start the scheduler
- **Module / role:** operations / developer. **Severity:** Low. **Evidence:** Code
- **Steps:** run `composer dev` and wait for a scheduled lifecycle change.
- **Expected / actual:** phases advance / scheduled updates and reminders never run; phases change only when some request triggers an update.
- **Impact:** confusing local behavior.
- **Root cause:** the script starts only server, queue, and Vite.
- **Recommendation:** add `schedule:work`.

## F-013 School Year input and activation are weakly validated
- **Status:** Fixed 2026-12-05 (governance module, uncommitted on `chore/eventia-rename-and-cleanup`). Phase 2: label format, in-range dates, overlap checks; draft edit/delete; typed-label activation confirmation with a date warning.
- **Module / role:** governance / OSA. **Severity:** Medium. **Evidence:** Code
- **Steps:** create a year with any label or overlapping dates, then activate it.
- **Expected / actual:** format, overlap, and date checks / only uniqueness, length, and end-after-start are checked. Activation ignores dates and immediately closes the previous active year.
- **Impact:** a mistaken activation closes the real year, and closed years cannot be reactivated. There is no edit or delete endpoint.
- **Root cause:** `StoreSchoolYearRequest` and `SchoolYearLifecycleService::activate` lack these rules.
- **Recommendation:** validate label and overlap, warn when dates do not include today, confirm before activation, allow editing drafts.

## F-014 OSA authority checks the role without a current assignment
- **Module / role:** authority / OSA. **Severity:** High. **Evidence:** Code
- **Steps:** leave an OSA role in place while its assignment is not current (direct SQL, or lapse without a sync).
- **Expected / actual:** access denied / `AdminScopeService::forUser` and `lacksAuthorityAssignment` accept the role alone.
- **Impact:** full OSA access can outlive its assignment. Normal service revocation does sync, so this needs a bypass or missed sync.
- **Root cause:** OSA bypasses the assignment lookup that other admin roles receive.
- **Recommendation:** require a currently effective assignment for OSA too.

## F-015 Create Organization hides the department requirement and its error
- **Status:** Fixed 2026-12-05 (governance module, uncommitted on `chore/eventia-rename-and-cleanup`). Phase 3: explicit Department select filters Covered Programs; `department_id` error rendered.
- **Module / role:** Admin Access / OSA. **Severity:** Medium. **Evidence:** Run (owner, Task 2.1), Code
- **Steps:** create a society without choosing programs, or with programs from two departments.
- **Expected / actual:** a department field and a visible error / no department field. The service infers it from covered programs and otherwise returns a `department_id` error that `organization-fields.blade.php` never renders.
- **Impact:** creation fails with no field explaining why. Programs are effectively required but not marked so.
- **Root cause:** the form and `OrganizationManagementService::normalizePayload` disagree about the input.
- **Recommendation:** add a department select that filters programs, or at least render the error.

## F-016 Signed-in Faculty are sent to a forbidden student portal
- **Status:** Fixed 2026-12-05 (governance module, uncommitted on `chore/eventia-rename-and-cleanup`). Phase 7: `/` sends workflow-only users to Workflow Tasks; no-workspace page for users without roles.
- **Module / role:** authentication / Faculty. **Severity:** Medium. **Evidence:** Run (owner, Task 3.1 D2), Code
- **Steps:** sign in as Faculty through dev login, then open `/`.
- **Expected / actual:** Workflow Tasks / 403.
- **Impact:** approvers who open the home page appear locked out.
- **Root cause:** `AuthController::redirectByRole` defaults every unrecognized role to the portal.
- **Recommendation:** fix together with F-005.

## F-017 Student identity and membership are self-declared but marked verified
- **Module / role:** onboarding / Student. **Severity:** High. **Evidence:** Code
- **Steps:** save any unused student ID and QR value with a matching program and organization.
- **Expected / actual:** check against an institutional record / accepted and stored as an active membership with `verified_at`.
- **Impact:** the first account to claim an ID or QR value owns it; the real owner is then refused. Membership unlocks officer eligibility and event audiences.
- **Root cause:** `StudentProfileService::update` has no verification step.
- **Recommendation:** match a registrar list, or record membership as pending until confirmed.

## F-018 Web and scanner disagree on the student ID format
- **Module / role:** onboarding, scanner / Student. **Severity:** Medium. **Evidence:** Code; Run (Task 4.1: `3-90002` was saved)
- **Steps:** save a profile with the ID `hello` or `3-90002`.
- **Expected / actual:** one format on both platforms / web accepts any text up to 20 characters; Flutter `student_id_validator.dart` requires `^\d{2}-\d{5}$`.
- **Impact:** a student can hold an ID the scanner's manual entry rejects; typos go unnoticed.
- **Root cause:** `UpdateStudentProfileRequest` has no format rule.
- **Recommendation:** one shared format rule, confirmed with the registrar.

## F-019 Officer authority survives loss of membership
- **Status:** Fixed 2026-12-05 (governance module, uncommitted on `chore/eventia-rename-and-cleanup`). Phase 5: an active verified President or Secretary cannot change organization in My Profile.
- **Module / role:** rosters, authority / Officer. **Severity:** High. **Evidence:** Code
- **Steps:** verify a student as an officer, then have the student switch organization in My Profile.
- **Expected / actual:** officer position and admin authority end or are flagged / the old membership becomes `inactive`, but the position and `AdminAssignment` stay.
- **Impact:** a non-member keeps organization admin access for the year.
- **Root cause:** membership is checked only when a roster is applied (`OfficerRosterOfficerSynchronizer` lines 66, 130). `StudentProfileService::update` deactivates rows with a query-builder update, so no model events fire, and nothing re-checks officers.
- **Recommendation:** block organization changes for current officers, or route them through an officer change request.

## F-020 Roster submission and projected admin authority are not audited
- **Status:** Fixed 2026-12-05 (governance module, uncommitted on `chore/eventia-rename-and-cleanup`). Phase 5: roster draft save, submission, request-changes, and projected grants/revokes are audited.
- **Module / role:** rosters, audit / OSA. **Severity:** Low. **Evidence:** Run (Task 5.1 audit log shows only `verify-officer-roster`), Code
- **Steps:** submit and verify a roster, then read the audit log.
- **Expected / actual:** entries for submission and each created assignment / only the verification is logged.
- **Impact:** who submitted is recorded only on the roster row; assignment creation by projection has no audit trail of its own.
- **Root cause:** `OfficerRosterApplicationManager::submit` and `OfficerAuthorityProjectionService::synchronize` write no `AuditLog`.
- **Recommendation:** audit submission, and log each projected grant or revoke.

## F-021 Two pending change requests for one officer can both be approved
- **Status:** Fixed 2026-12-05 (governance module, uncommitted on `chore/eventia-rename-and-cleanup`). Phase 5: duplicate pending requests refused; approval re-checks officer and position under lock.
- **Module / role:** rosters / Adviser. **Severity:** High. **Evidence:** Run (owner, Task 5.2: PSITS ended with two active Secretaries, Mikaela and Nico, both Society Admin)
- **Steps:** file two replacement requests for the same officer, then approve both.
- **Expected / actual:** the second is refused because the old officer is no longer active / both approved; the old record's `replacement_officer_id` is overwritten by the second.
- **Impact:** a position can hold several people, each receiving admin authority; the replacement history loses a link.
- **Root cause:** `OfficerChangeRequestManager::createChangeRequest` checks that the old officer is active, but `approveChangeRequest` checks only that the request is pending. No rule limits pending requests per officer.
- **Recommendation:** at approval, re-check that the old officer is active and the position is still single-holder; reject or block duplicate pending requests.

## F-022 Appointment errors scroll to the top and use a different style from success
- **Status:** Open.
- **Module / role:** Admin Access / OSA. **Severity:** Low. **Evidence:** Run (owner, Task 6.2 B and C)
- **Steps:** save an institutional appointment that is refused.
- **Expected / actual:** stay at the Institutional appointments section, with feedback in the same style as success / page returns to the top; the error sits in an inline box while success uses a corner toast.
- **Impact:** OSA must scroll back to find why a save failed; feedback is inconsistent.
- **Root cause:** `AdminAccessController::appointInstitutional` returns `back()` without the `#institutional-appointments` fragment that `redirectToAppointments` uses for success.
- **Recommendation:** redirect errors to the same fragment. Keep field errors inline (accessibility), and decide one pattern for page-level feedback.

## F-023 Separator shows as "Â·" in appointment and assignment lists
- **Status:** Open.
- **Module / role:** Admin Access, layout / OSA. **Severity:** Low. **Evidence:** Code (`institutional-appointments.blade.php`, 3 places; `components/layouts/app.blade.php:136`)
- **Expected / actual:** "·" / "Â·" (UTF-8 middle dot saved through a Latin-1 round trip).
- **Recommendation:** replace with `·` or `&middot;` and add a check for `Â` in views.

## F-024 Assign Admin Authority modal uses the old visual design
- **Status:** Open. Owner decision 2026-12-05: fix after stage 7.
- **Module / role:** Admin Access / OSA. **Severity:** Low (visual only). **Evidence:** Run (owner, during stage 7), browser comparison with the redesigned Admin Access page
- **Expected / actual:** matches the page's flat cards, plain headings, and plain language / green-tinted body with nested bordered cards, numbered step badges, a cramped two-column role card grid whose descriptions wrap word by word, a hand-styled error box, and "Assignments update Spatie admin roles only" in the footer.
- **Location:** `Web/resources/views/dashboard/admin-users/partials/assign-admin-form.blade.php`.
- **Recommendation:** drop the tint and nested cards, use plain section headings, make the role choice a single-column list or select, use `form-error`, and reword the footer without Spatie. Check in the browser; keep behavior unchanged.

## F-024 Admin Access creates staff accounts with non-USM emails
- **Status:** Open.
- **Module / role:** Admin Access / OSA. **Severity:** High. **Evidence:** Run (owner, Task 7.1 C: `teresita.ramos@gmail.com` created as `faculty_or_staff_pending` with an active Venue Custodian assignment), Code
- **Expected / actual:** refused; PRD Feature 1.1 requires `@usm.edu.ph` / account created and given authority.
- **Root cause:** `AdminAccessController::store` validates `email` format only; `resolveOrCreateUser` creates any missing email.
- **Recommendation:** require the USM domain when creating an account; refuse authority for non-USM accounts. The owner's second attempt with the same email reported "invalid"; message not captured.

## F-025 One person can hold duplicate active custodian assignments
- **Status:** Open.
- **Module / role:** Admin Access, Venue Catalog / OSA. **Severity:** Medium. **Evidence:** Run (owner, Task 7.1 D: two active 2026-2027 assignments for `scenario.custodian@usm.edu.ph`)
- **Expected / actual:** second save refused or returns the existing assignment / a second assignment; the Venue Catalog picker lists the same name and year twice.
- **Root cause:** custodian assignments are forced non-primary, so `assertPrimarySlotAvailable` never runs and nothing else checks duplicates.
- **Recommendation:** refuse a second active assignment for the same user, role, and School Year.

## F-026 Custodian term dates are not bound to the School Year
- **Status:** Open.
- **Module / role:** Admin Access / OSA. **Severity:** Medium. **Evidence:** Run (owner, Task 7.1: modal asks for dates manually; saved term 2026-12-05 to 2027-12-05 inside School Year 2026-2027, which ends 2027-06-30), Code
- **Expected / actual:** term defaults to and stays within the School Year / free dates, end past the year.
- **Related:** F-010 (term dates). Recommendation: default to the School Year dates and refuse a term outside them.

## F-027 Venue names are not normalized, so near-duplicates pass
- **Status:** Open.
- **Module / role:** Venue Catalog / OSA. **Severity:** Low. **Evidence:** Run (owner, Task 7.1 E-F: "USM Gymnasium." and "USM Gymnasium" at the same campus both created)
- **Root cause:** uniqueness is exact on name and campus. Task 7.2: exact duplicate refused ("The name has already been taken."); "usm gymnasium" accepted (case).
- **Recommendation:** compare trimmed, case-insensitive names without trailing punctuation.

## F-028 Venue Custodian sees an authority context switcher
- **Status:** Symptom of F-025. Task 7.2: switcher gone once the duplicate assignment was revoked; fixing F-025 fixes this.
- **Module / role:** dashboard layout / Venue Custodian. **Severity:** Low. **Evidence:** Run (owner, Task 7.1 H)
- **Expected / actual:** a custodian with only venue authority sees no context choice / sidebar shows "Active authority" with a switcher. Owner found it confusing. Possibly caused by the duplicate assignments (F-025); recheck after cleanup.

## F-029 Create Template modal opens on the wrong step and cannot scroll
- **Status:** Fixed 2026-12-05 (stage 8 UI/UX pass); confirmed by owner in Task 8.2.
- **Module / role:** Workflow Templates / OSA. **Severity:** Medium. **Evidence:** Run (owner, Task 8.1 I)
- **Expected / actual:** wizard opens at "1. Basic Details" and the modal scrolls / opens at "2. Review Steps (4)" and the modal does not scroll, so a new template cannot be created.
- **Impact:** OSA cannot create a template from scratch in the UI; only "New draft" from an existing version works.
- **Recommendation:** UI/UX pass on the Workflow Templates page (owner request): wizard start step, modal scrolling, and the related items in Task 8.1 notes.

## F-030 Proposal drafts have no event times, days, or sessions
- **Status:** Fixed 2026-12-06 (commit abfa92e); confirmed by owner in Task 9.1b. Inline time errors and budget warning added after owner feedback. Per-day schedule with sessions in Schedule and venue; stored on the draft and written to `event_days` and sessions at first submission and resubmission; readiness blocks a missing or invalid schedule. 79 tests in OrganizerProposalDraftTest and ProposalWorkflowTest passed on rerun.
- **Module / role:** proposal draft editor / Secretary. **Severity:** High. **Evidence:** Run (owner, Task 9.1 I: no place to set times or sessions; database: 0 `event_days`, readiness 100% and submittable), Code
- **Expected / actual:** the packet captures each day's start and end time and its sessions (PRD Feature 2.1 schedule details; Epic 4 and Feature 5.3 compute attendance and lifecycle from `event_days`) / the document workspace (`proposal-draft-editor.blade.php`, `OrganizerProposalDraftService`) saves only start and end dates. Days and sessions are written only by `EventProposalDraftService`, which serves the legacy Livewire revision modal and the API.
- **Impact:** a draft can be submitted and approved with no schedule, which leaves the scanner, scan windows, lifecycle phases, and evaluation window without data (stages 15 to 18).
- **Recommendation:** add a per-day schedule with sessions to the Schedule and venue section, saved through the same day/session normalizer, and add a readiness check requiring at least one complete day.

## F-031 Budget items are not reconciled with the total budget
- **Status:** Fixed 2026-12-06 (commit abfa92e); confirmed by owner in Task 9.1b. Inline time errors and budget warning added after owner feedback.
- **Module / role:** proposal draft editor / Secretary. **Severity:** Medium. **Evidence:** Run (owner, Task 9.1 G: total 5,000, items 300; readiness 100%)
- **Root cause:** `hasCompleteBudgetBreakdown` only needs one item with a name and a numeric amount.
- **Recommendation:** show the item sum next to the total and flag a mismatch before submission, or derive the total from the items.

## F-032 Proposal dates are not checked for order or lead time
- **Status:** Fixed 2026-12-06 (commit abfa92e); confirmed by owner in Task 9.1b. Inline time errors and budget warning added after owner feedback.
- **Module / role:** proposal draft editor / Secretary. **Severity:** Medium. **Evidence:** Run (owner, Task 9.1 E: end before start not flagged; the saved draft starts 2026-12-06, the day after it was written, at 100%)
- **Root cause:** the guard only checks that both dates are present; the request accepts any date.
- **Recommendation:** require end on or after start, and a start date in the future. A minimum lead time is an OSA policy question to ask before adding one.

## F-033 Off-campus evidence stays on the proposal after switching to on-campus
- **Status:** Open.
- **Module / role:** proposal draft editor / Secretary. **Severity:** Low. **Evidence:** Run (Task 9.1 F; database: on-campus draft still has `venue_confirmation_document_original_name` "img002.pdf" on the event and packet, with no attachment row)
- **Expected / actual:** switching away from off-campus clears or hides the private evidence / the file reference and stored file remain, so it may reappear in previews or permit snapshots.
- **Recommendation:** clear the evidence (and delete the private file) when the location type leaves off-campus, or keep it only while off-campus is selected; check the preview and permit snapshot paths.

## F-034 Location dropdown shows On-campus when nothing is saved
- **Status:** Fixed 2026-12-06 (uncommitted): the dropdown starts on a disabled "Select where the activity will happen" option until a type is saved, and no venue branch shows until then. Draft tests pass (21).
- **Module / role:** proposal draft editor / Secretary, President. **Severity:** Medium. **Evidence:** Run (owner, Task 9.1 D; Task 9.2 E: Event B at 93% with "Select a venue classification" while the dropdown read On-campus and USM Gymnasium was saved; database `location_type` null)
- **Root cause:** the view defaulted the displayed type to `on-campus` when `location_type` was null; only a change event saved it.

## F-035 Program of activities has no date and repeats the schedule
- **Status:** Fixed 2026-12-06 (Codex, uncommitted; 80 tests in OrganizerProposalDraftTest and ProposalWorkflowTest pass, Codex ran 408; Claude checked add item and the out-of-session error in Chrome with saving blocked); awaiting owner check. Owner decision: the program stays (it is part of USM's PPA) and is required for Activity proposals; its rows are generated from the schedule, one per session per day, with date, time and session filled in, so the organizer types only the activity and person-in-charge. A session can hold several program items: its first row is automatic, more can be added, and each item's times must fall inside its session. An earlier per-day agenda design and a removal were both abandoned and backed out.
- **Module / role:** proposal draft editor / Secretary, President. **Severity:** Medium. **Evidence:** Run (owner, Task 9.2: no date field; preview shows N/A for Date; times are free text such as "8-9"; the same times are entered again after the day/session schedule)
- **Root cause:** the editor saves `{time, activity, person_in_charge}` while the preview reads `date`; the program predates the per-day schedule (F-030).

## F-036 Draft proposals and draft template versions cannot be deleted
- **Status:** Open (owner request, deferred).
- **Module / role:** Events, Workflow Templates / organizer, OSA. **Severity:** Low. **Evidence:** Run (owner, Stage 9 close: a test draft had to be deleted by Claude in the database)
- **Expected / actual:** an organizer can delete an unsubmitted draft, and OSA can delete an unpublished template draft / no delete action exists.
- **Recommendation:** allow deletion only before first submission (proposal) or publication (template), with confirmation and an audit entry; never for submitted proposals or published versions.

## F-037 Missing-approver error does not say what is missing or what to do
- **Status:** Open.
- **Module / role:** proposal submission / Secretary, President. **Severity:** Low. **Evidence:** Run (owner, Task 10.1 B and E: toast "College Dean could not be resolved for workflow step College Dean Endorsement."; cause: the only active Dean is appointed to CFCST, PSITS is in CEIT)
- **Expected / actual:** the submitter learns that the CEIT Dean is not appointed and that OSA has been alerted / the message names neither the college nor the next step. OSA did receive "Workflow assignment failed" (as the PRD requires).
- **Recommendation:** name the office and scope ("No active College Dean for CEIT") and add "OSA has been notified; your draft is unchanged."

## F-038 Permit certificate looks cluttered and has no USM logo
- **Status:** Open (owner request). The USM logo file is not in the repository; the owner needs to supply an approved copy.
- **Module / role:** permit certificate / OSA, organizer. **Severity:** Medium. **Evidence:** Run (owner, Task 12.1 B: v1 certificate "cluttered and unorganized")
- **Recommendation:** redesign the certificate layout (UI/UX pass): institutional header with the USM logo, clear permit identity block (event, organizer, dates, venue, version, verification reference), schedule, and the approval metadata blocks, printable on one page.

## F-039 Approvers have no history of the proposals they reviewed
- **Status:** Fixed 2026-12-06 (Codex, uncommitted): Workflow Tasks has a Reviewed tab (decided tasks with decision, date, event status, task, preview, and permit certificate links). Claude reran the plan's 268 targeted tests, including the new pause tests (pass), pint and build pass. Chrome: Ernesto's Reviewed tab lists Events A and B; all six links open (200).
- **Module / role:** Workflow Tasks / institutional approvers (Security, Custodian, Chair, Dean, Adviser). **Severity:** Medium. **Evidence:** Run (owner, Task 12.1 E: Ernesto and Teresita could not find Event B after approval), Code (the Workflow Tasks inbox lists only open tasks; `userCanAccessEventTaskContext` already lets an assigned approver open the event's documents and certificate at any status, so this is a navigation gap, not a permission block)
- **Expected / actual:** an approver can look back at the proposals they decided and their permits; the Office of Security, a Permit Copy Owner (PRD Feature 2.5), can open its permit copies / once decided, the proposal disappears from their view.
- **Recommendation:** add a "Reviewed" or history view to Workflow Tasks (decided tasks with decision, date, event status, and links to the task page, previews, and permit certificate).

## F-040 Returned proposals open the old edit popup, so they cannot be corrected or resubmitted
- **Status:** Fixed 2026-12-06 (Codex, uncommitted): revisions move to the page editor with the reviewer's remarks, jump links, and Resubmit; the old popup (`EventProposalCreate`) is deleted; N/A fields re-sourced. Claude reran 93 proposal tests (pass), repaired the demo seeder (program format and future-start rule), and confirmed in Chrome that Corrections → Edit proposal opens the editor with the remarks banner without saving anything. Awaiting owner redo of Task 11.2 C-G.
- **Module / role:** Events, revision loop / Secretary, President. **Severity:** High. **Evidence:** Run (owner, Task 11.2 C-G: "Edit Proposal" opened the legacy create/edit popup, which has no budget breakdown or schedule/program rows; nothing could be resubmitted; several displayed values show N/A because they read fields only the old popup filled). Database: Event A unchanged by the popup.
- **Expected / actual:** a returned proposal opens in the same editor it was drafted in, shows the remarks, and can be corrected and resubmitted (PRD Feature 2.4) / the old popup opens and the loop stops.

## F-041 Editor says "Saved just now" when nothing was saved
- **Status:** Fixed 2026-12-06 (Codex, uncommitted): the editor starts with "Last saved {time}" from the packet's `updated_at` (or "Not saved yet"); "Saved just now" only after a save. Claude reran the plan's 268 targeted tests, including the new pause tests (pass), pint and build pass. Covered by `OrganizerProposalDraftTest` and Codex's headless check on a SQLite fixture; not shown in `eaes` (no editable draft there).
- **Module / role:** proposal draft editor / organizer. **Severity:** Low. **Evidence:** Run (Claude, Chrome: opening Event A in revision mode showed "Saved just now"; database packet `updated_at` unchanged)
- **Recommendation:** show the last real save time from the server ("Last saved 2:10 PM") until the first autosave in this visit.

## F-042 Revision links do not lead to the section that needs correction
- **Status:** Fixed 2026-12-06 (Codex, uncommitted): `ProposalRevisionTargets` maps targets to editor sections; for returned proposals, Edit proposal and Review target links open the editor at the first returned section (`?section=N#field`), with a separate View link to the preview. Claude reran the plan's 268 targeted tests, including the new pause tests (pass), pint and build pass. Covered by `ProposalOrganizerChecklistTest` (Budget opens `section=4`); owner confirms at the next return.
- **Module / role:** checklist, revision editor / Secretary, President. **Severity:** Low. **Evidence:** Run (owner, Task 11.2 C and E: checklist "Edit proposal" opens the editor at Basics; the checklist's "Review target: Budget and funding" link opens the proposal preview at `#packet-section-budget` instead of the editor)
- **Expected / actual:** both lead into the editor at the returned section (Budget) / the editor's first section, or the read-only preview.
- **Recommendation:** for revision_requested proposals, link review targets and "Edit proposal" to the editor with the first returned section selected (`?section=4` plus the field anchor); keep the preview link as a separate "View" action.

## F-043 OSA has no way to open another approver's task to reassign it
- **Status:** Fixed 2026-12-06 (Codex, uncommitted): for OSA, checklist step titles and an Approval steps list on the task page link every task; Workflow Tasks has a Needs reassignment section; an empty replacement list shows "No other eligible account. Appoint one in Admin Access first." Claude reran the plan's 268 targeted tests, including the new pause tests (pass), pint and build pass. Chrome: OSA sees links to all 7 Event A steps on the checklist and the Chair task page (empty-list message not visible: the task is completed).
- **Module / role:** Workflow Tasks / OSA. **Severity:** Medium. **Evidence:** Run (owner, Task 11.3 A), Code (`ProposalWorkflowTaskService::inboxFor` lists only tasks assigned to the user; the checklist links only the viewer's own task)
- **Steps:** as OSA, try to reach Event A's Department Chair task from Workflow Tasks.
- **Expected / actual:** OSA can open any active task of a run to reassign it (PRD Feature 2.3, Submitter-Based Organization Endorsement: "OSA keeps its administrative view so it can reassign") / only OSA's own task is listed; other tasks open only by typed URL. On OSA's own task the replacement list is empty with no explanation, because the controller drops the current assignee and Maribel is the only OSA.
- **Impact:** controlled reassignment is unreachable in practice.
- **Recommendation:** link every task in the run's process rail to its task page for OSA; when no other eligible account exists, show "No other eligible account" instead of an empty list.

## F-044 Replacing a Chair or Dean strands their open tasks with no alert
- **Status:** Fixed 2026-12-06 (Codex, uncommitted): revoking, replacing, or expiring a Chair, Dean, Chief Security, or Custodian appointment pauses that holder's open tasks ("Paused: needs reassignment") and notifies each OSA once with a task link; reassignment restores the previous status (old custodian key still read). Claude restored the optional argument used by the 15-minute custodian schedule. Claude reran the plan's 268 targeted tests, including the new pause tests (pass), pint and build pass. New `ProposalWorkflowEligibilityPauseTest`; owner confirms at the next appointment change.
- **Module / role:** Admin Access, Workflow Tasks / OSA. **Severity:** Medium. **Evidence:** Run (owner, Task 11.3 B-C; no OSA notification in the database), Code (`AdminAssignmentService` pauses only custodian tasks on revocation)
- **Steps:** with a Chair task available, appoint a new Chair for the same department.
- **Expected / actual:** OSA is told the task's assignee is no longer eligible and the task is marked as needing reassignment (PRD Feature 2.5 applies this to custodians; Decision Integrity requires the exact role to decide) / the task stays with Ramon, who can no longer see it; nothing tells OSA.
- **Impact:** the proposal stalls silently until someone notices; with F-043, OSA also has no link to the task.
- **Recommendation:** on revocation or replacement of any institutional appointment, flag open tasks of that holder (as custodian tasks are paused) and notify OSA with a link to reassign.

## F-045 Event Proposals marks Venue as incomplete when no evidence is needed
- **Status:** Fixed 2026-12-06 (Codex, uncommitted): `EventProposalSubmissionGuard::venueStatus` drives the Venue indicator (online ok; off-campus needs evidence; managed on-campus follows the Custodian task). Claude reran the plan's 268 targeted tests, including the new pause tests (pass), pint and build pass. Chrome: all three events show a Venue check.
- **Module / role:** Event Proposals list / organizer, OSA. **Severity:** Low. **Evidence:** Run (owner, after Task 11.4), Code (`events-workspace-packet.blade.php:36` checks only `venue_confirmation_document_path`; `EventProposalSubmissionGuard` requires the document only for off-campus venues)
- **Steps:** open Event Proposals and look at the PPA Packet column for Event B (managed on-campus, approved) or the online throwaway.
- **Expected / actual:** a check when the venue is satisfied for its type (managed venue: Custodian step; online: nothing needed; off-campus: evidence uploaded) / "!" for any event without an uploaded document. Event A shows a check only because of a leftover upload (F-033).
- **Impact:** a finished, approved proposal looks incomplete.
- **Recommendation:** reuse the submission guard's venue rule for this indicator; for managed venues, reflect the Custodian task state.

## F-046 A society can invite participant scopes, which the PRD gives only to other organizer types
- **Status:** Open. Owner chose to test it as built (2026-12-06) and decide later.
- **Module / role:** Event Proposals, Participating organizations / Society Admin. **Severity:** Medium (PRD conflict). **Evidence:** Code (`EventParticipantScopes::canAddScopes` and `DashboardController::storeParticipantScope` check only `create-proposals` and event access; `invite-participant-scopes` is never checked)
- **Steps:** as PSITS (society), open an approved event and add CEIT LSG as a participant.
- **Expected / actual:** PRD Feature 2.6 lets USG, LSG, academic-unit, and office organizers invite, and the PRD role table gives `invite-participant-scopes` only to Academic Unit and Office admins / any organizer with `create-proposals` can invite.
- **Impact:** a society can bring a higher-level body (its own LSG) under its permit, the reverse of the "sub-organizational PPAs" the PRD describes.
- **Recommendation:** owner decides which organizer types may invite; then enforce one permission and align the PRD role table with Feature 2.6.

## F-047 Onboarding allows one organization, so an LSG officer cannot also belong to their society
- **Status:** Open
- **Module / role:** Student onboarding / Student. **Severity:** Medium. **Evidence:** Code (`StudentProfileService::update` deactivates the previous `primary_academic` membership and creates one; there is no other membership type or path). Seen while setting up the CEIT LSG roster
- **Steps:** a PSITS member is elected CEIT LSG President.
- **Expected / actual:** they can hold both memberships (rosters require membership; PRD §3.1 mentions multi-membership hydration) / they must switch their single organization to CEIT LSG and leave PSITS, which also removes them from PSITS rosters and audiences.
- **Impact:** LSG and USG officers, and students in more than one organization, cannot be represented.
- **Recommendation:** decide how secondary memberships are created (student request, officer or OSA approval) and allow more than one active membership per School Year.

## F-048 Participant scope messages appear at the top of the modal, out of view
- **Status:** Fixed 2026-12-07 (Codex, uncommitted): full-page Participant PPA editor (`ParticipantPpaEditorController`, `participant-ppa-editor.blade.php`) with read-only parent-event details, status badge, editable participant fields and budget items, field-level errors and errors beside Submit; supporting file optional. Codex: 199 targeted tests pass, pint and build pass. Claude reran 64 participant tests (pass), viewed Isabel's page in Chrome without saving, and fixed a stray `>` in `ppa-budget-items.blade.php` that printed raw markup. Owner confirms in Task 13.1b.
- **Module / role:** Event Proposals, Scopes modal / organizer, participant. **Severity:** Low. **Evidence:** Run (owner, Task 13.1 A and F)
- **Steps:** add the organizer itself as a participant (A), or submit an incomplete participant PPA (F).
- **Expected / actual:** the message shows next to the action or field / it shows at the top of the modal and is missed unless the user scrolls up; the submission error is one sentence listing every missing item.
- **Recommendation:** errors at the field and beside the submit action, as in the proposal page editor.

## F-049 A participant PPA with a budget cannot be submitted
- **Status:** Fixed 2026-12-07 (Codex, uncommitted): full-page Participant PPA editor (`ParticipantPpaEditorController`, `participant-ppa-editor.blade.php`) with read-only parent-event details, status badge, editable participant fields and budget items, field-level errors and errors beside Submit; supporting file optional. Codex: 199 targeted tests pass, pint and build pass. Claude reran 64 participant tests (pass), viewed Isabel's page in Chrome without saving, and fixed a stray `>` in `ppa-budget-items.blade.php` that printed raw markup. Owner confirms in Task 13.1b.
- **Module / role:** Participant PPA / participant admin. **Severity:** High (blocks Feature 2.6). **Evidence:** Run (owner, Task 13.1 G), Code (`EventProposalSubmissionGuard::missingParticipantRequirements` requires a complete budget breakdown when the contribution is above zero)
- **Steps:** as Isabel, enter a budget contribution and submit.
- **Expected / actual:** the participant can itemize its own budget / "budget breakdown" is required but the owner found no way to edit it.
- **Recommendation:** participant-owned budget items in the participant editor (F-051).

## F-050 Participant PPA requires supporting checklist evidence
- **Status:** Fixed 2026-12-07 (Codex, uncommitted): full-page Participant PPA editor (`ParticipantPpaEditorController`, `participant-ppa-editor.blade.php`) with read-only parent-event details, status badge, editable participant fields and budget items, field-level errors and errors beside Submit; supporting file optional. Codex: 199 targeted tests pass, pint and build pass. Claude reran 64 participant tests (pass), viewed Isabel's page in Chrome without saving, and fixed a stray `>` in `ppa-budget-items.blade.php` that printed raw markup. Owner confirms in Task 13.1b.
- **Module / role:** Participant PPA / participant admin. **Severity:** Medium. **Evidence:** Run (owner, Task 13.1 F), Code (`missingParticipantRequirements` requires a `supporting` attachment). The PRD (Features 2.1, 2.6) does not require a file
- **Expected / actual:** owner: the invitation recorded in Eventia is the evidence, so the file is optional / submission is refused without it.
- **Recommendation:** make the supporting file optional.

## F-051 Participant PPA is edited in a modal, not in the proposal page editor
- **Status:** Fixed 2026-12-07 (Codex, uncommitted): full-page Participant PPA editor (`ParticipantPpaEditorController`, `participant-ppa-editor.blade.php`) with read-only parent-event details, status badge, editable participant fields and budget items, field-level errors and errors beside Submit; supporting file optional. Codex: 199 targeted tests pass, pint and build pass. Claude reran 64 participant tests (pass), viewed Isabel's page in Chrome without saving, and fixed a stray `>` in `ppa-budget-items.blade.php` that printed raw markup. Owner confirms in Task 13.1b.
- **Module / role:** Participant PPA / participant admin. **Severity:** Medium. **Evidence:** Run (owner, Task 13.1 B, G)
- **Expected / actual:** owner: a page like the proposal editor, with the parent event's fields read-only and the participant's own fields editable (delegate count, budget, budget breakdown, source of fund, proponent details, optional files), and a visible PPA status / a section of the Scopes modal; the owner could not find the PPA status.
- **Recommendation:** reuse the page editor and its readiness panel for participant packets (PRD Feature 2.6 allows a participant-specific checklist and revision loop).

## F-052 Participant PPAs go to OSA alone, skipping the organization's approvers
- **Status:** Fixed 2026-12-07 (Codex, uncommitted): participant Template Version 2 (migration `2026_12_07_021315_publish_participant_route_template_successor`), participant President gate and visibility, `ParticipantApprovalRouteTest`. Claude reran the targeted suites (90 pass). Migrated `eaes` (owner approved); Chrome: Workflow Templates shows Standard Participant PPA Workflow v2, 5 steps, Active.
- **Module / role:** Participant PPA workflow / OSA, approvers. **Severity:** High (owner). **Evidence:** Run (owner, Task 13.2 C3, D: resubmission went straight to OSA, which approved), Code (`ensureDefaultPublishedParticipantTemplate` creates one step, `participant_osa_approval`)
- **Expected / actual:** owner: a participant PPA goes through the same approvers as an organizer proposal of its organization type; for an LSG, every approver except Department Chairperson (no department) / OSA is the only step.
- **PRD conflict:** Feature 2.6 allows a participant-specific template but forbids duplicating venue-use, permit-copy-owner, and Venue Custodian routing unless an approved template adds it; Submitter-Based Organization Endorsement (Feature 2.2 clarification) gives participant PPAs no Organization Head task. Needs an explicit owner override recorded in Off-PRD / Deviations before implementing.
- **Owner decision (2026-12-07, approved override of the PRD sections above):** participant route = President endorsement (automatic Approved when the President submits, see F-055), then Adviser, Department Chairperson, and College Dean as the organizer applicability rules give for the participant's organization type (Chair for academic organizations such as societies; not for an LSG, which has no department), then OSA. Never Venue Custodian or Chief Security. CEIT LSG: President, Adviser, College Dean, OSA. A society participant: President, Adviser, Chair, Dean, OSA. Record in Off-PRD / Deviations and update the PRD clarification when implemented.
- **Safe fix:** publish a successor participant Template Version; the existing CEIT LSG run (approved 2026-12-07 01:37) keeps its bound version, per Feature 2.1.

## F-053 Participant PPA editor looks poor
- **Module / role:** Participant PPA editor / participant admin. **Severity:** Low. **Evidence:** Run (owner, Task 13.2 C1: "Yes, pero pangit": opens with remarks at Budget, but looks bad)
- **Expected / actual:** visual quality matching the organizer page editor / owner finds it unattractive. Specifics not yet given.
- **Recommendation:** UI/UX pass with the owner's specifics, when F-052 changes the participant flow.

## F-054 Approved participant has no permit of its own
- **Status:** Fixed 2026-12-07 (Codex, uncommitted): `participant_permit_versions`, `ParticipantPermitService`, participant certificate and history routes, backfill `eaes:issue-participant-permits`, `ParticipantPermitTest`. Versioned with the parent permit (resolves the open question). Owner-approved backfill issued CEIT LSG v1 on Event B (dry run found 1, rerun found 0). Chrome: Isabel's permit history lists v1 under the parent permit; the certificate renders Role Participant, CEIT LSG, parent venue and dates, its approval trail, no copy owners. The certificate is a PDF download, like the organizer permit.
- **Module / role:** Participant PPA / permit, participant admin. **Severity:** Medium. **Evidence:** Run (owner, Task 13.2 D: no permit to view after Maribel approved CEIT LSG's PPA)
- **Expected / actual:** owner (2026-12-07): an approved participant gets its own permit, the same certificate design as the organizer's, with activity role Participant, its organization, and its approval / none.
- **PRD fit:** Feature 2.1 already gives the Student Activity Permit an activity role (Organizer, Co-Organizer, Participant) rendered from the packet; Feature 2.6 says the participant inherits the parent's venue, dates, and permit context and must not duplicate permit-copy-owner routing. So: render from the parent permit's details plus the participant packet; no separate copy owners, no venue confirmation. A parent permit supersession (Stage 14) should supersede it too.
- **Open:** whether the participant permit is versioned with the parent permit or regenerated on view.

## F-055 President's own submission is recorded as Not Required instead of an automatic approval
- **Status:** Fixed 2026-12-07 (Codex, uncommitted): `recordPresidentSubmissionApproval` for first submission and resubmission; legacy Not Required trails still validate for permits. Chrome: Event B keeps its original Not Required entry.
- **Module / role:** Proposal workflow, organizer and participant / President. **Severity:** Medium. **Evidence:** Run (Task 10.2 E: Event B submitted by Janelle shows President Not Required in the Approval Trail), Code
- **Expected / actual:** owner (2026-12-07): the endorsement is still required, so when the President submits, the President task is recorded as Approved automatically, with submitter, reason, and time / recorded as Not Required.
- **PRD conflict:** Submitter-Based Organization Endorsement (Feature 2.2 clarification) says Not Required. Owner approved the override for organizer and participant proposals; record in Off-PRD / Deviations and update the PRD when implemented.
- **Safe fix:** affects new submissions and resubmissions only; existing Approval Trail entries stay as recorded. The rule that an earlier President approval never carries over to a Secretary resubmission still applies.

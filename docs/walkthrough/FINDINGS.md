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
- **Status:** Closed 2026-12-10 without code (owner approved). Settled in practice: scanner stages used a real allowed-domain account plus API-token simulation.
- **Module / role:** authentication / tester. **Severity:** Medium. **Evidence:** Code
- **Steps:** try to sign in as a new fictional person on web or mobile.
- **Expected / actual:** a test sign-in / web offers Google plus an allowlisted dev login; the app calls only Google, although the API has a password endpoint.
- **Impact:** scanner stages need a real account in the allowed domain or a test arrangement.
- **Root cause:** no mobile equivalent of dev login.
- **Recommendation:** decide before stage 15.

## F-009 Dev login role route writes institutional data on GET
- **Status:** Closed 2026-12-10 without code (owner approved). Local only: every `/dev/login/*` route returns 404 unless `APP_ENV=local` and `EAES_ENABLE_DEV_LOGIN=true` (default false in `.env.example`).
- **Module / role:** developer tooling. **Severity:** Medium, local only. **Evidence:** Code; Run (2026-12-02 13:37 local: `/dev/login/psits-admin` created user "Admin of PSITS" and a self-approved primary Society Admin assignment for PSITS, which blocked Task 5.1)
- **Steps:** open `/dev/login/{role}`.
- **Expected / actual:** sign in / also creates missing institutional data and assignments, including an OSA.
- **Impact:** contaminates any local database.
- **Root cause:** the route bootstraps data with `firstOrCreate`.
- **Recommendation:** look up existing accounts only.

## F-010 Term dates are enforced only for Custodians and OSA overrides
- **Status:** Fixed 2026-12-10 (Codex, uncommitted; owner approved). `scopeCurrentlyEffective` applies term_start/term_end to every assignment; null means open. Migration `2026_12_10_141115_remove_school_year_end_from_open_officer_terms` clears the year-end term_end on active, still-open verified-officer projections so PRD 1.3 transition continuity holds; officer authority now ends at roster handoff.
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
- **Status:** Fixed 2026-12-10 (Claude, uncommitted). `composer dev` now also runs `php artisan schedule:work`.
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
- **Status:** Fixed 2026-12-10 (Codex, uncommitted; owner approved). OSA access needs the role plus a currently effective OSA assignment (`AdminAssignment::effectiveOsa`). First-OSA setup, demo seeding, and dev login checked; local `scenario.osa` has one effective assignment.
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
- **Status:** Closed 2026-12-10 without code (owner approved): manuscript limitation drafted in `F-017-LIMITATION-DRAFT.md`; reviewed and revised by Claude 2026-12-12 against the PRD and code (limitation justified); owner approved the wording 2026-12-12 and decided it need not be written explicitly in the manuscript.
- **Module / role:** onboarding / Student. **Severity:** High. **Evidence:** Code
- **Steps:** save any unused student ID and QR value with a matching program and organization.
- **Expected / actual:** check against an institutional record / accepted and stored as an active membership with `verified_at`.
- **Impact:** the first account to claim an ID or QR value owns it; the real owner is then refused. Membership unlocks officer eligibility and event audiences.
- **Root cause:** `StudentProfileService::update` has no verification step.
- **Recommendation:** match a registrar list, or record membership as pending until confirmed.

## F-018 Web and scanner disagree on the student ID format
- **Status:** Fixed 2026-12-10 (Codex, uncommitted; owner approved). `UpdateStudentProfileRequest` requires `^\d{2}-\d{5}$`, same as the scanner, with the error "Enter a valid student ID number, example: 23-72634." The portal is the only web or API writer of student IDs. Existing stored IDs are not rechecked.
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
- **Status:** Resolved by UX P2-04 (confirmed 2026-12-10 in code): a refused appointment reopens the dialog and its `x-error-summary` takes focus, so OSA no longer lands at the page top. Page-level feedback pattern is UX-STANDARDS §6.
- **Module / role:** Admin Access / OSA. **Severity:** Low. **Evidence:** Run (owner, Task 6.2 B and C)
- **Steps:** save an institutional appointment that is refused.
- **Expected / actual:** stay at the Institutional appointments section, with feedback in the same style as success / page returns to the top; the error sits in an inline box while success uses a corner toast.
- **Impact:** OSA must scroll back to find why a save failed; feedback is inconsistent.
- **Root cause:** `AdminAccessController::appointInstitutional` returns `back()` without the `#institutional-appointments` fragment that `redirectToAppointments` uses for success.
- **Recommendation:** redirect errors to the same fragment. Keep field errors inline (accessibility), and decide one pattern for page-level feedback.

## F-023 Separator shows as "Â·" in appointment and assignment lists
- **Status:** Closed 2026-12-10, stale: no `Â·` remains in `Web/resources` or `Web/app`.
- **Module / role:** Admin Access, layout / OSA. **Severity:** Low. **Evidence:** Code (`institutional-appointments.blade.php`, 3 places; `components/layouts/app.blade.php:136`)
- **Expected / actual:** "·" / "Â·" (UTF-8 middle dot saved through a Latin-1 round trip).
- **Recommendation:** replace with `·` or `&middot;` and add a check for `Â` in views.

## F-024 Assign Admin Authority modal uses the old visual design
- **Status:** Fixed 2026-12-10 (UX P6-02).
- **Module / role:** Admin Access / OSA. **Severity:** Low (visual only). **Evidence:** Run (owner, during stage 7), browser comparison with the redesigned Admin Access page
- **Expected / actual:** matches the page's flat cards, plain headings, and plain language / green-tinted body with nested bordered cards, numbered step badges, a cramped two-column role card grid whose descriptions wrap word by word, a hand-styled error box, and "Assignments update Spatie admin roles only" in the footer.
- **Location:** `Web/resources/views/dashboard/admin-users/partials/assign-admin-form.blade.php`.
- **Recommendation:** drop the tint and nested cards, use plain section headings, make the role choice a single-column list or select, use `form-error`, and reword the footer without Spatie. Check in the browser; keep behavior unchanged.

## F-024 Admin Access creates staff accounts with non-USM emails
- **Status:** Fixed 2026-12-12. Admin Access and the legacy dashboard create form refuse non-USM emails; `AdminAssignmentService` (every assignment, OSA appointment, institutional appointment, first-OSA bootstrap) and OSA authority overrides refuse authority to non-USM accounts (`User::isInstitutionalEmail`, configured domain). The user factory now uses USM emails; the demo seeder no longer builds `pice-usm sc.admin@…`. Local `teresita.ramos@gmail.com` has no password and no active assignment, so it was left in place. Test: `AdminOnboardingTest::test_admin_access_refuses_to_create_or_grant_authority_to_non_usm_accounts`; full suite passed.
- **Module / role:** Admin Access / OSA. **Severity:** High. **Evidence:** Run (owner, Task 7.1 C: `teresita.ramos@gmail.com` created as `faculty_or_staff_pending` with an active Venue Custodian assignment), Code
- **Expected / actual:** refused; PRD Feature 1.1 requires `@usm.edu.ph` / account created and given authority.
- **Root cause:** `AdminAccessController::store` validates `email` format only; `resolveOrCreateUser` creates any missing email.
- **Recommendation:** require the USM domain when creating an account; refuse authority for non-USM accounts. The owner's second attempt with the same email reported "invalid"; message not captured.

## F-025 One person can hold duplicate active custodian assignments
- **Status:** Fixed 2026-12-12 (Codex, reviewed by Claude). `AdminAssignmentService::prepareCustodianAssignment` locks the user and refuses a second active Venue Custodian assignment for the same person and School Year on every path (Admin Access, `createAssignment`, OSA authority overrides). A partial unique index `admin_assignments_active_custodian_year_unique` backs it; its migration keeps the earliest active row and revokes later duplicates with a reason, copying their venue links. The Venue Catalog picker lists each person and year once. Local data: the walkthrough duplicates were already revoked, so the migration changed nothing. Tests: `AdminOnboardingTest` (refusal, reissue after revocation or expiry, other year allowed), `VenueConfirmationTest::test_walkthrough_migrations_keep_legacy_venue_ids_and_revoke_duplicate_custodian_grants`.
- **Module / role:** Admin Access, Venue Catalog / OSA. **Severity:** Medium. **Evidence:** Run (owner, Task 7.1 D: two active 2026-2027 assignments for `scenario.custodian@usm.edu.ph`)
- **Expected / actual:** second save refused or returns the existing assignment / a second assignment; the Venue Catalog picker lists the same name and year twice.
- **Root cause:** custodian assignments are forced non-primary, so `assertPrimarySlotAvailable` never runs and nothing else checks duplicates.
- **Recommendation:** refuse a second active assignment for the same user, role, and School Year.

## F-026 Custodian term dates are not bound to the School Year
- **Status:** Fixed 2026-12-12 (Codex, reviewed by Claude). Custodian terms default to the selected School Year's dates and the service refuses a start before or an end after it, or a missing School Year. The earlier "must start today or earlier" rule was removed so OSA can assign custodians for an upcoming School Year; effectiveness still follows the term dates. Other roles keep open-ended terms (officer transitions depend on them). Claude also hid the Primary checkbox and the empty scope heading for custodians, which are always non-primary. Verified in the browser (OSA, 1440): dates follow the School Year and the pickers are bounded. Test: `AdminOnboardingTest::test_custodian_terms_use_selected_school_year_boundaries_and_refuse_dates_outside_them`. The one active local custodian row predates the fix and has open dates.
- **Module / role:** Admin Access / OSA. **Severity:** Medium. **Evidence:** Run (owner, Task 7.1: modal asks for dates manually; saved term 2026-12-05 to 2027-12-05 inside School Year 2026-2027, which ends 2027-06-30), Code
- **Expected / actual:** term defaults to and stays within the School Year / free dates, end past the year.
- **Related:** F-010 (term dates). Recommendation: default to the School Year dates and refuse a term outside them.

## F-027 Venue names are not normalized, so near-duplicates pass
- **Status:** Fixed 2026-12-12 (Codex, reviewed by Claude). `Venue` stores `normalized_name` and `normalized_campus` (lowercase, trimmed, collapsed spaces, punctuation removed) in a saving hook and refuses a collision with "A venue with this name already exists at this campus."; display names keep their spelling. A partial unique index enforces it. Existing near-duplicates are kept and flagged `legacy_name_collision` so their events keep their venue ids (local: "USM Gymnasium" and "usm gymnasium" flagged beside "USM Gymnasium."); renaming one requires a unique name. Test: `VenueConfirmationTest::test_venue_catalog_compares_normalized_names_and_campuses_and_allows_unchanged_edits`. Not clicked in the browser because a save is real; the test covers the message.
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
- **Status:** Fixed 2026-12-12 (Codex, reviewed by Claude). Saving a draft or revision as on-campus or online clears the confirmation office, date, reference, document path and name on the event and the packet, removes the venue-confirmation attachment row, and deletes the private file after commit unless a permit version, revision record or snapshot still references it (`App\Support\VenueConfirmationEvidence`). Applies to the page editor, the compatibility API, and venue amendments. Proposal and permit previews and the evidence download ignore confirmation evidence when the location is not off-campus. Tests: `OrganizerProposalDraftTest` (switch clears and deletes after commit, historical file kept, previews ignore legacy evidence), `VenueConfirmationTest::test_compatibility_api_update_clears_off_campus_evidence_from_a_draft`.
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
- **Status:** Fixed 2026-12-12 (owner approved permanent deletion with safeguards). Root cause: no delete path existed. **Proposal drafts:** a DELETE route on the draft editor; only a verified President or Secretary with editor access for that organization and School Year (OSA, other organizations, and students get 403). Eligibility is re-checked under a row lock: status draft, never submitted, no workflow run, approval trail, permit version, venue amendment, organizer-scope submission marker, participant scope or packet (including revoked invitations), linked events, locked or used evaluation form, notification, scan, attendance, evaluation, scanner assignment or session, email delivery, or permit copy owner. The event cascade removes the packet, attachments, schedule, sessions, and organizer scope; private files are deleted after commit only if nothing else references them; an audit entry (`delete-organizer-proposal-draft`, actor, title, organization, reason) is kept. **Template drafts:** OSA only; never-published, never-retired versions with no workflow run and no active applicability rule; steps, dependencies, and inactive rules cascade; an empty never-published template is removed too; audit entry kept. **UI:** "Delete draft" in the draft editor header (outlined destructive, after the previews) and on draft template versions, both through the Eventia confirmation dialog and shown only when eligible. Codex implemented most of it before its job stalled; Claude finished it (added the missing `OrganizationFactory` the new tests needed, fixed a test notification id, restyled the button). Tests: OrganizerProposalDraftTest and ProposalProcessTemplateManagementTest (71 passed), full suite 782 passed. Browser (Playwright, Nico Tolentino, 1280): throwaway draft deleted through the dialog, redirected to Events with "Proposal draft deleted.", event gone and audit row present, no console warnings. The template delete button was not clicked in the browser; tests cover it.
- **Module / role:** Events, Workflow Templates / organizer, OSA. **Severity:** Low. **Evidence:** Run (owner, Stage 9 close: a test draft had to be deleted by Claude in the database)
- **Expected / actual:** an organizer can delete an unsubmitted draft, and OSA can delete an unpublished template draft / no delete action exists.
- **Recommendation:** allow deletion only before first submission (proposal) or publication (template), with confirmation and an audit entry; never for submitted proposals or published versions.

## F-037 Missing-approver error does not say what is missing or what to do
- **Status:** Fixed 2026-12-10 (UX P6-01). `WorkflowAssignmentResolutionException::submitterMessage()`: "Not submitted. No active College Dean for {college} is assigned to “{step}”. Your draft is unchanged and OSA has been notified..." The scope name comes from the step's scope (organization, department, college, venue). Used by the proposal page and the participant PPA submission.
- **Module / role:** proposal submission / Secretary, President. **Severity:** Low. **Evidence:** Run (owner, Task 10.1 B and E: toast "College Dean could not be resolved for workflow step College Dean Endorsement."; cause: the only active Dean is appointed to CFCST, PSITS is in CEIT)
- **Expected / actual:** the submitter learns that the CEIT Dean is not appointed and that OSA has been alerted / the message names neither the college nor the next step. OSA did receive "Workflow assignment failed" (as the PRD requires).
- **Recommendation:** name the office and scope ("No active College Dean for CEIT") and add "OSA has been notified; your draft is unchanged."

## F-038 Permit certificate looks cluttered and has no USM logo
- **Status:** Fixed 2026-12-10 (UX P6-04): redesigned one-page certificate with the USM seal; see docs/ux/ROADMAP P6-04.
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
- **Status:** Fixed 2026-12-12 (Codex, reviewed by Claude; owner direction 2026-12-12: follow the PRD). `ParticipationScopeService::canInviteParticipants` requires the event's organizer type to be USG, LSG, academic unit, or administrative office, the `invite-participant-scopes` permission, and the actor's organizer scope for that event. Livewire, the web route, the API, and event linking all use it; linking an event can complete an existing invitation but can no longer create one. USG and LSG Admin received the permission (seeder plus migration for both guards), and the PRD §2.2 role table now matches Feature 2.6. Existing scopes are kept. Local check: USG and LSG Admin have the permission, Society Admin does not. Tests: `WebPortalTest::test_participant_invitations_require_both_an_eligible_organizer_type_and_permission` (data set incl. society and non-academic refused), `ParticipantScopeConcurrencyTest::test_event_linking_cannot_create_an_uninvited_scope_for_another_organizer`, invitation migration test.
- **Module / role:** Event Proposals, Participating organizations / Society Admin. **Severity:** Medium (PRD conflict). **Evidence:** Code (`EventParticipantScopes::canAddScopes` and `DashboardController::storeParticipantScope` check only `create-proposals` and event access; `invite-participant-scopes` is never checked)
- **Steps:** as PSITS (society), open an approved event and add CEIT LSG as a participant.
- **Expected / actual:** PRD Feature 2.6 lets USG, LSG, academic-unit, and office organizers invite, and the PRD role table gives `invite-participant-scopes` only to Academic Unit and Office admins / any organizer with `create-proposals` can invite.
- **Impact:** a society can bring a higher-level body (its own LSG) under its permit, the reverse of the "sub-organizational PPAs" the PRD describes.
- **Recommendation:** owner decides which organizer types may invite; then enforce one permission and align the PRD role table with Feature 2.6.

## F-047 Onboarding allows one organization, so an LSG officer cannot also belong to their society
- **Status:** Fixed 2026-12-12 (owner-approved bounded design, [assessment](F-047-ASSESSMENT.md); Codex, reviewed by Claude). Root cause: `StudentProfileService` only ever wrote one `primary_academic` membership; the read side already handled several. Now the profile has an "Other organizations" section: for the active School Year a student adds their College's LSG, the USG, or a University-wide or same-College non-academic organization (`secondary_org` / `non_academic`, self-declared, active). The Society path stays the primary. Removing marks the membership inactive; it is refused while the student holds an active office in that organization. A College change deactivates the former College's LSG and College-scoped memberships (blocked while an office depends on them). New School Years do not carry them over. A partial unique index `organization_memberships_active_year_unique` allows one active membership per student, organization, and School Year (local data had no duplicates; migration run). Removal is scoped to the student's own memberships. Tests: `StudentSecondaryMembershipTest` (18 cases: add, list, remove, ineligible and other-College refusals, duplicate, officer lock, primary save keeps others, College change, new year, LSG roster eligibility, audiences, distinct analytics counts, one attendance record per scope). Browser (Playwright, Paolo Aquino, 1440 and 390): CEIT LSG and USG offered, added, listed, removed through the Eventia dialog with success messages, no overflow or small targets, no console warnings; this left one inactive CEIT LSG membership row for Paolo.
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
- **Status:** Fixed 2026-12-10 (UX P6-03): revision remarks shown as a "Revision requested" card like the organizer editor.
- **Module / role:** Participant PPA editor / participant admin. **Severity:** Low. **Evidence:** Run (owner, Task 13.2 C1: "Yes, pero pangit": opens with remarks at Budget, but looks bad)
- **Expected / actual:** visual quality matching the organizer page editor / owner finds it unattractive. Owner (2026-12-07): mainly the error message; the whole UI is improved in one pass after the walkthrough is finished.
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

## F-056 After a venue change starts, readiness says 100% and resubmission fails with an approver error
- **Status:** Fixed 2026-12-09 (Claude, uncommitted; Codex unavailable). Root cause: `beginVenueAmendment` cleared `events.venue_id` but not `canonical_ppa_packets.venue_id`, which readiness and the submission guard read first. It now clears the packet's `venue_id` and `location_details`; during an amendment the guard reports "Choose the new venue before resubmitting.", so resubmission stops before approvers are resolved and OSA gets no alert. Test: `VenueConfirmationTest::test_amendment_without_a_new_venue_is_flagged_and_refused_before_approvers_are_resolved`.
- **Module / role:** Venue amendment / Secretary, OSA. **Severity:** Medium. **Evidence:** Run (Claude, Task 14.1 E)
- **Steps:** start a venue change on Event A, open the editor, resubmit without choosing a venue.
- **Expected / actual:** the editor flags the missing venue and Resubmit is held back / the amendment cleared `events.venue_id`, the editor shows "Select a campus venue" but readiness reads "100% complete, 0 items missing"; Resubmit returns "Venue Custodian could not be resolved for workflow step Venue Custodian Approval." and OSA receives a "Workflow assignment failed" alert for what is an organizer omission. Nothing changed in the data.
- **Recommendation:** readiness should require a replacement venue during an amendment and resubmission should refuse with "Choose the new venue" before resolving approvers, with no OSA alert.

## F-057 Scanner card shows "Active" while scanning is locked for a venue change
- **Status:** Fixed 2026-12-10 (Codex, uncommitted). Active scanner assignments show "Scanning locked" while a venue change is pending.
- **Module / role:** Scanner assignments / organizer. **Severity:** Low. **Evidence:** Run (Task 14.1 D)
- **Expected / actual:** the event page shows that scanning is locked until the replacement permit is approved / Nico's card still reads "Active, 0 active sessions" with no lock note. The checklist banner says "Scanning stays locked", but the scanner section does not.

## F-058 Permit preview during a venue change looks like a valid permit
- **Status:** Fixed 2026-12-10 (Claude; owner approved). While a venue change is pending, the permit preview shows "Venue change in progress. Permit version vN is superseded and no longer valid..." and the version reads "vN (superseded)". Decision history shows a "Venue change started" entry with the reason, read from the existing `venue-amendment-initiated` audit records (no new approval trail rows). Assertions in `VenueConfirmationTest`; 741 tests pass.
- **Module / role:** Permit / organizer. **Severity:** Low. **Evidence:** Run (Task 14.1 D)
- **Expected / actual:** a superseded or pending notice / the preview shows the old venue and "Permit version v1" with no notice. The certificate route correctly returns 404 and the event page hides the certificate link; Permit history marks v1 Superseded.
- **Also:** the checklist's Decision history has no entry for the amendment start (it is in the audit log as `venue-amendment-initiated` and in the banner), so the three "Revision requested" steps appear without a matching history line.

## F-059 Reviewers see raw field names and IDs in "Packet and attachment changes"
- **Status:** Fixed 2026-12-09 (Claude, uncommitted). `App\Support\ProposalRevisionChangePresenter` labels fields, resolves venues and accounts to names, formats dates, money and lists, shows "None" for empty values, and hides derived rows; the task page section is now "What the organizer changed". Recorded data unchanged. Tests: `ProposalRevisionChangePresenterTest`, page assertion in `VenueConfirmationTest`. Playwright: Ernesto's Event A task shows Venue USM Gymnasium → CEIT Audio-Visual Room and Venue confirmation file img002.pdf → None.
- **Module / role:** Approval task / Chief Security, Custodian, OSA. **Severity:** Medium. **Evidence:** Run (Task 14.1 G, Ernesto)
- **Expected / actual:** "Venue: USM Gymnasium → CEIT Audio-Visual Room" / `Packet Field: venue_id  Before: {"value":"01a24570-…"}`, then `location_details` and `venue_confirmation_document_original_name` in raw JSON.
- **Recommendation:** label fields, resolve IDs to names, and hide derived fields.

## F-060 One approval sends several notifications to each organizer, and blocked approvers are told it was resubmitted
- **Status:** Fixed 2026-12-10 (Codex, uncommitted). One specific final-approval notice per organizer; blocked approvers are notified only when their step opens. PRD 2.4 coverage kept.
- **Module / role:** Notifications / organizers, approvers. **Severity:** Low. **Evidence:** Run (Task 14.1 F, I)
- **Actual:** OSA's final decision sent each organizer "Approval task approved", "Proposal approval advanced", "Venue Amendment Approved", and "Digital permit approved"; Janelle received 10 notifications for this one amendment. On resubmission Teresita and Maribel were told "Returned approval task resubmitted" while their steps were still blocked behind Security.

## F-061 The venue change is only reachable from the Approval record page
- **Status:** Fixed 2026-12-10 (Codex, uncommitted). Eligible organizers get a link from the approved event page to the existing venue-change form.
- **Module / role:** Venue amendment / organizer. **Severity:** Low. **Evidence:** Run (Task 14.1 B), Code (`show.blade.php` renders the workflow component only for invitations)
- **Expected / actual:** an action on the approved event's page / a collapsed "Change the approved venue" disclosure on the Approval record page; the event page shows nothing about it.

## F-062 Empty sections: "Approval steps" on the task page and "Your next step" on an approved record
- **Status:** Fixed 2026-12-10 (Codex, uncommitted). Empty approval rail shows a state line; "Your next step" is hidden when there is no action. Original empty rail not reproduced (Ernesto's task now lists seven steps), so the cause stays untraced.
- **Module / role:** Approval task, checklist. **Severity:** Low. **Evidence:** Run (screenshots Task 14.1 A and G). Cause not traced.
- **Actual:** Ernesto's task page shows the "Approval steps" heading with nothing below it; Event A's Approval record, when fully approved, shows "Your next step" with nothing below it.

## F-063 Add venue keeps the college and custodian after creating, and venue cards do not show the custodian
- **Status:** Fixed 2026-12-10 (Codex, uncommitted). Add venue resets college and custodian after saving; venue list shows custodian names.
- **Module / role:** Venues / OSA. **Severity:** Low. **Evidence:** Run (Task 14.1 A)
- **Actual:** after "Venue created.", name, location and office clear but Owning college (CEIT) and the custodian stay selected, so the next venue inherits them. The venue cards list office, ownership and status but no custodian, so OSA cannot see which venues lack one.

## F-064 A time-in during a running session is counted for the next session
- **Status:** Fixed 2026-12-09 (Claude, uncommitted; owner approved the rule: a running session wins, the early window applies only when none is running). `EventSessionScheduleService::resolveSessionForScan`; test `EventDaySessionTest::test_time_in_during_a_running_session_is_not_moved_to_the_next_session`. On `eaes`, 23:35 on Dec 9 now resolves to Awarding. The four Task 15.1 records keep Day 2 (resolved before the fix). Time-out matching unchanged: during a session's checkout grace it still prefers the session that just ended.
- **Module / role:** Attendance resolution / scanner, organizer. **Severity:** High. **Evidence:** Run (Task 15.1: Janelle, Mikaela, Paolo timed in 23:35-23:36 during Awarding, Dec 9 23:20-23:59; all four records went to Day 2 "Extended session", 00:00-02:00), Code (`EventSessionScheduleService::resolveSessionForScan`)
- **Cause:** time-in opens 60 minutes before a session and runs until its end, so two windows overlap; the tie-break prefers the nearest *upcoming* start and puts sessions already in progress last (86,400 + seconds).
- **Impact:** at any event with back-to-back sessions, a late arrival to session 1 within an hour of session 2 is recorded for session 2 and marked absent from session 1. Not specific to the midnight extension.
- **Recommendation:** prefer the session in progress; use the early window only when no session is running.

## F-065 Attendance is processed only by a worker on the `attendance` queue, which nothing runs in development
- **Status:** Fixed 2026-12-09 (Claude, uncommitted). Root cause: `ResolveAttendanceJob` uses the `attendance` queue, but `composer dev`, `composer demo`, README, and DEPLOYMENT_HARDENING ran `queue:work` on the default queue only. All now use `--queue=attendance,default`, with a README note. Nothing starts a worker automatically for a bare `php artisan serve`.
- **Module / role:** Sync / deployment. **Severity:** Medium. **Evidence:** Run (14 raw scans, 0 attendance records until Claude ran `queue:work --queue=attendance,default`; a plain `queue:work` left the job waiting)
- **Impact:** organizers see no attendance after a successful sync. Production needs a documented worker for the `attendance` queue (and the default queue for notifications). Record in TECHNICAL-NOTES and deployment docs.

## F-066 Old app builds lose every scan without telling the scanner, and the server gives the wrong reason
- **Module / role:** Scanner app, sync API. **Severity:** High. **Evidence:** Run (Task 15.1 attempt 1: build older than `62805b4` sent scans without `time_anchor_id`; all 5 rejected `legacy_capture_after_cutover`; the app showed them as saved; response message "every new scan was outside the allowed event window")
- **Recommendation:** the API should refuse outdated clients at activation (minimum app version) instead of accepting the session; the sync message must match the rejection reason; the app must show rejected scans.
- **Status:** Fixed 2026-12-10. Phone: new build activated and synced with time anchors; the rejected-scan list was not exercised on the phone (widget tests cover it).

## F-067 A code left in the camera frame is captured again every few seconds
- **Module / role:** Scanner app / scanner. **Severity:** Medium. **Evidence:** Run (owner: Janelle again after 10 s not marked duplicate; WT-QR-99999 captured 6 times in 45 s, Janelle 3 times, Paolo twice; `AppConfig.requireQrExitFrame` is off)
- **Impact:** server resolution collapses them (one record each, one pending link), so attendance is correct, but raw scans, the pending-sync count (15), and Unlinked scans evidence are inflated, and the scanner never sees "already scanned".
- **Recommendation:** per-student "already timed in for this session" feedback from the local roster, and require the code to leave the frame.
- **Status:** Fixed and verified on the phone 2026-12-10.

## F-068 Scanner header shows the event a day early
- **Module / role:** Scanner app. **Severity:** Medium. **Evidence:** Run (owner screenshot: "Dec 8, 2026 10:40 PM - Dec 9" for an event on Dec 9 22:40 to Dec 10 02:00)
- **Likely cause:** `start_date` is serialized as UTC midnight (2026-12-08T16:00Z) and combined with the local start time. Not traced.
- **Status:** Fixed and verified on the phone 2026-12-10.

## F-069 Manual entry is covered by the keyboard
- **Module / role:** Scanner app. **Severity:** Low. **Evidence:** Run (owner, attempt 1: overflow when the keyboard opens)
- **Status:** Fixed and verified on the phone 2026-12-10.

## F-070 Students have no QR in the portal, so testing needs printed IDs
- **Status:** Closed 2026-12-10, by design (owner approved).
- **Module / role:** Student portal. **Severity:** Observation. **Evidence:** Run (owner had no codes for scenario students; Claude generated test QR images)
- **Note:** by design students register the QR printed on their ID. Not a defect; recorded so later stages reuse the generated codes (scratchpad `qr-codes/`, values `WT-QR-9000x`).

## F-071 A time-out during a running session is counted for the previous session
- **Status:** Fixed 2026-12-10 (Claude, uncommitted; owner approved). Time-out now prefers the running session; the checkout grace applies only when none is running. Test added to `EventDaySessionTest`. Janelle repaired: scan moved to Awarding, stray Morning record deleted, Awarding record complete.
- **Module / role:** Attendance resolution / scanner. **Severity:** High. **Evidence:** Run (Task 17.2: Janelle's time-out at 23:50:59, during Awarding 23:20-23:59, was filed under Morning, which ended 23:20; a stray Morning record with only a time-out was created and her Awarding record has none), Code (`resolveSessionForScan` time-out branch prefers the session that ended most recently while its 60-minute checkout grace is open)
- **Mirror of F-064.** Recommendation: a running session wins; the grace window applies only when no session is running. Then repair Janelle's records.

## F-072 Resolving an unlinked scan requires pasting the student's internal account UUID
- **Status:** Fixed 2026-12-10 (Claude, uncommitted). The field is now a student search (name, student ID, email) that lists only students the link may resolve to (`ParticipationScopeService::canResolveStudentForPendingLink`), with Change to reselect. Test `WebPortalTest::test_pending_qr_link_is_resolved_by_student_search_and_refusals_are_shown`. Not viewed in the browser: no unlinked scan is pending.
- **Module / role:** Unlinked scans / organizer. **Severity:** High (usability). **Evidence:** Run (Task 17.1: field "Student UUID — Paste the student account UUID"; a name gives "The student id field must be a valid UUID."; no screen shows account UUIDs, so Claude took Nico's from the database)
- **Recommendation:** a student search (name, student ID, email) limited to the organization's members.

## F-073 Refused unlinked-scan resolutions fail silently
- **Status:** Fixed 2026-12-10 for the silent refusal: the form shows "{name} is not in this event's audience for {org}, so this scan cannot be linked to them." instead of a 403. Remainder fixed 2026-12-10 (UX P6-05): Pending, Linked, and Flagged tabs; scan count and first/last time per row.
- **Module / role:** Unlinked scans / organizer. **Severity:** Medium. **Evidence:** Run (Task 17.1: linking to Carmela, not a PSITS member, returned HTTP 403 "Student is outside the pending link organization boundary." from the Livewire update; the page kept the previous "must be a valid UUID" error and showed nothing new)
- **Recommendation:** show the boundary message in the form. Related: the list has no status filter, so resolved and flagged links disappear with no history view, and rows do not show scan count or time (WT-QR-99999 had 6 scans).

## F-074 Scanner Access counts and wording mislead
- **Status:** Fixed 2026-12-10 (Codex, uncommitted). Counts distinct unlinked QR codes; rejection wording points to reasons instead of retry; receipts show linked student names; routine close asks for confirmation and logs `scanner-session-closed`.
- **Module / role:** Scanner Access / organizer. **Severity:** Low. **Evidence:** Run (Task 17.2)
- **Actual:** "6 awaiting QR link" counts raw scans, not unlinked codes (one). "Upload has rejections ... retry eligible scans" for a terminal out_of_scope rejection. Confirmed receipts list scan keys and types but no student. A routine "Close for new scans" is logged as `scanner-session-revoked`, the same action name as a security revocation, and it acts on one click with no confirmation.

## F-075 The scanner-app evaluation API accepts evaluations from non-attendees
- **Status:** Fixed 2026-12-10 (Claude, uncommitted; owner approved). One rule, `EvaluationEligibility::refusal`, used by the portal and `POST /api/v1/evaluations`: attendee only, one submission, open from the final session end (`EvaluationWindow::opensAt`) to the 24-hour close. Test `WebPortalTest::test_evaluation_is_limited_to_attendees_inside_the_window_on_portal_and_api`; five older tests moved into the window. 377 tests pass.
- **Module / role:** Evaluation / student (API). **Severity:** High (data integrity). **Evidence:** Code (`Api\EvaluationController::store` checks the window and duplicates only; the portal adds `EvaluationEligibility::attendees` and returns 403 "Only attendees can submit an evaluation."), Test (throwaway feature test: a non-attendee POST `/api/v1/evaluations` returned 201; test removed afterwards, no live data written)
- **PRD:** 5.1 ("attendees may answer"). **Recommendation:** apply the same attendee check in the API, ideally in one shared guard used by both entry points.

## F-076 Evaluation opens before the event ends
- **Status:** Fixed 2026-12-10 (Claude, uncommitted; owner approved). One rule, `EvaluationEligibility::refusal`, used by the portal and `POST /api/v1/evaluations`: attendee only, one submission, open from the final session end (`EvaluationWindow::opensAt`) to the 24-hour close. Test `WebPortalTest::test_evaluation_is_limited_to_attendees_inside_the_window_on_portal_and_api`; five older tests moved into the window. 377 tests pass.
- **Kept:** Paolo's evaluation submitted at 00:06 during Day 2 stays; it predates the fix and removing it would delete data.
- **Module / role:** Evaluation / student. **Severity:** Medium. **Evidence:** Run (Task 18.1: at 00:06 on Dec 10, with Day 2 running until 02:00 and lifecycle `active`, Paolo's evaluation was listed and accepted), Code (`EvaluationWindow::isOpen` checks only the close time; `EventLifecycleService` enters `evaluation_open` only after the final session ends)
- **PRD:** 5.3 (lifecycle phases `ended` then `evaluation_open`). **Recommendation:** open the portal form and API at the final session end, matching the lifecycle.

## F-077 A non-attendee can open the evaluation form by URL
- **Status:** Fixed 2026-12-10 with F-075/F-076. Non-attendees see "You cannot evaluate this event"; early visitors see "Evaluation opens after the event" with the opening time; no form either way. Checked in the browser (Janelle and Carmela, 00:25).
- **Module / role:** Evaluation / student. **Severity:** Low. **Evidence:** Run (Task 18.2: Carmela's list showed nothing, but `/portal/evaluations/{event}` rendered the full form with "Attendance: Pending evaluation"; submitting gave a generic 403 "Access restricted" page)
- **Recommendation:** show "Only attendees can evaluate this event" on the page instead of the form.

## F-078 Student-facing wording in evaluation and attendance
- **Status:** Fixed 2026-12-10 (Codex, uncommitted). The portal badge reads "Late" for late cutoff. Anonymity notice closed by owner decision.
- **Module / role:** Student portal. **Severity:** Low. **Evidence:** Run (Task 18.1)
- **Actual:** the portal's recent-attendance badge reads "Late cutoff" (the policy name) in red instead of "Late". The form does not tell students that organizers see their name beside written answers and comments (analytics Written answers tab lists "Paolo Aquino"; exports leave the text out by design). No PRD rule on anonymity. Owner decided 2026-12-10: no notice needed; named answers stay as designed.

## F-079 Exports show "N/A" for packet fields the PPA approved
- **Status:** Fixed 2026-12-10 (Claude, uncommitted; owner approved). `EventExportData` reads implementing office, collaborating office, target participants (beneficiaries), source of fund, and budget from the canonical packet, falling back to legacy event JSON. Event A re-export shows PSITS, all bsinfosys student, Membership fee, PHP 5,000.00 (peso sign renders). Test `WebPortalTest::test_event_export_summary_reads_the_approved_ppa_packet`.
- **Module / role:** Exports / organizer. **Severity:** Medium. **Evidence:** Run (Task 19.2: attendance and evaluation PDF and XLSX show Implementing office, Source of fund, Budget / cost as N/A; the canonical packet has PSITS, Membership fee, 5000.00), Code (`EventExportData` reads the legacy `events.target_demographics` and `budget_allocations` JSON; Event A's `target_demographics` holds only evaluation questions)
- **Recommendation:** read these from the canonical PPA packet (or permit snapshot), like the rest of the approval flow.

## F-080 Attendance reports have no session level
- **Status:** Fixed 2026-12-10. Exports add a Session column after Day ("Whole day" when none); the analytics daily table lists each session with time, optional flag, attended, and complete counts. Event A shows Morning 0 of 5, Awarding 5 of 5, Extended session optional 0 of 5. Test `EventDaySessionTest::test_analytics_and_exports_report_attendance_per_session`; two export-index tests updated. Drilldown rows still show no session.
- **Module / role:** Analytics, exports / organizer. **Severity:** Medium. **Evidence:** Run (Task 19.1, 19.2: Event A Day 1 has Morning and Awarding; every record is on Awarding and Morning had nobody, but the export rows say only "Day 1" and the analytics daily table shows Day 1 "5 of 5")
- **PRD:** 4.3 ("Attendance reports present session-level completion"). **Recommendation:** a Session column in exports and a per-session row in the daily table and drilldown.

## F-081 Analytics status mix omits late-cutoff and counts an optional, running session as absent
- **Status:** Fixed 2026-12-10. Status mix adds Late cutoff (Event A Day 1: 1 late, 4 late cutoff); absences count only after a day with a required session ends, otherwise "Absences not counted: Optional day / Not ended yet". Covered by the F-080 test.
- **Module / role:** Event analytics / organizer. **Severity:** Medium. **Evidence:** Run (Task 19.1 at 00:40: Day 1 "0 on time, 1 late, 0 absent" while 4 records are Late Cutoff; Day 2 "Extended session", not required and still running until 02:00, shows "0 of 5, 5 absent")
- **Recommendation:** add Late cutoff to the mix so it sums to attendance; do not count absences for sessions not required or not yet ended.

## F-082 Unlinked-scan resolution audit lacks reason, scope, and outcome
- **Status:** Fixed 2026-12-10 for new records. Resolve and flag audits (dashboard page and controller) add organization, participation scope, reason (officer's note), and outcome (`linked` with raw-scan count, or `flagged`). Earlier records are unchanged. Test assertions in `WebPortalTest::test_pending_qr_link_is_resolved_by_student_search_and_refusals_are_shown`. No audit screen added.
- **Module / role:** Audit / organizer. **Severity:** Medium. **Evidence:** Data (Task 19.4: `resolve-pending-student-link` details hold event, student, QR value only; the officer's note "Nico used a temporary card; confirmed at the AVR door." is only on the pending link; no participation scope or linked-scan count). Scanner revocation and device-loss entries carry actor, reason or outcome, time, and session.
- **PRD:** 8 (Audit Trail Compliance: actor, scope, reason, time, outcome). **Recommendation:** add notes, scope id, and linked raw-scan count to the audit details (and to the flag action). Note: there is no screen to review audit records; the PRD only requires retention.

## F-083 Analytics overview and access observations
- **Status:** Adviser access added 2026-12-10 (Claude, uncommitted; owner approved; recorded in PRD_PROGRESS_AUDIT Off-PRD / Deviations). The designated Adviser can open the event's analytics (no Written answers tab, no named comments) and all four exports, from "View event report" on their approval page. Other faculty stay 403. Test `WebPortalTest::test_designated_adviser_gets_read_only_reports_without_written_answers`; checked live as Lourdes. Overview wording and College filter items remain open. Remainder fixed 2026-12-10 (UX P6-05): overview notes events not counted yet; College list keeps every college.
- **Module / role:** Analytics overview / OSA, adviser. **Severity:** Low. **Evidence:** Run (Task 19.3, 19.5)
- **Actual:** the overview counts only completed events (by design), yet the PSITS card shows "1 event" with 0% attendance, no score, "0 Active" of 5, with no note that a running event is not counted yet. After choosing a College, the College list shows only that College (switch needs "All colleges" first). PSITS's Adviser gets 403 on the PSITS event analytics and exports. **Question for owner:** should advisers see their organization's reports?

## F-084 Evaluation-open email omits the deadline
- **Status:** Fixed 2026-12-10 (Codex, uncommitted). Evaluation-open email states the closing date, time, and UTC offset.
- **Module / role:** Evaluation email / student. **Severity:** Low. **Evidence:** Run (Task 18.4: "Your event evaluation is open" names the event and links to the form but not the close time, Dec 11 01:10)
- **Recommendation:** add "Closes {date time}" to the message. Note: the link uses the configured APP_URL (`localhost:8000` here); production must set APP_URL to the public host.

## F-085 No screen to prepare or verify the incoming officer roster during a transition
- **Module / role:** Officer rosters / outgoing President, Adviser. **Severity:** High. **Evidence:** Run (Task 20.2: with 2026-2027 transition open and 2027-2028 created as draft, Janelle's Officer rosters page and PSITS Manage roster show only 2026-2027; Lourdes's list shows only 2026-2027 and she gets no roster notification), Code (`OfficerRosterWorkspaceController::authorizeOrganization` always uses `SchoolYear::active()`; the server allows drafting for the incoming year in `assertSchoolYearOpen`)
- **PRD:** 1.3 (outgoing President drafts the incoming roster during the transition; Adviser verifies). **Workaround used:** draft, submit, and verify posted to the existing endpoints from Janelle's and Lourdes's sessions (logged in PROGRESS). **Recommendation:** a School Year switch (active and incoming) on the roster pages during an open transition, plus an Adviser notification on submit.
- **Status:** Fixed 2026-12-10. Roster list and roster page show "2026-2027 (current) / 2027-2028 (incoming)" tabs and a transition note; outgoing officers can open and submit the incoming roster; saving returns to the incoming year; the designated Adviser gets "Officer roster ready for verification". Verified live as Nico (list, incoming tab) and by tests.

## F-086 After the incoming roster is verified, proposal authority and dashboard authority disagree
- **Module / role:** Governance / officers. **Severity:** High. **Evidence:** Run (Task 20.2 after verification at 01:28: `resolveOrganizationHead(PSITS)` returns Nico Tolentino, the incoming President, but Nico's login lands on "No active administrative role is assigned to this account" and /dashboard/events is 403; Janelle and Mikaela, the outgoing officers, still have PSITS dashboard scope), Code (`ProposalGovernanceService::resolveVerifiedRoster` prefers the verified incoming roster during a transition; `AdminScopeService` assignments are limited to the active School Year, so 2027-2028 assignments are unusable until activation)
- **PRD:** 1.3 (outgoing officers remain "until incoming officers are adviser-verified"). **Impact:** a new PSITS proposal would assign its Organization Head task to Nico, who cannot open it. **Recommendation:** once the incoming roster is verified, give the incoming officers usable authority (and end the outgoing pair's), or keep proposal authority with the outgoing officers until activation. Owner decision on which reading of 1.3.
- **Status:** Fixed 2026-12-10 (owner chose the literal reading). Verification of the incoming roster expires the outgoing President and Secretary assignments (audit `end-outgoing-officer-authority`); incoming officers get usable authority scoped to the active year until activation. Live: re-ran the projection for the PSITS 2027-2028 roster; Nico lands on Home and opens Events (200, Event A listed); Janelle lands on the student portal.

## F-087 School Year and role-chooser wording
- **Module / role:** School Years / OSA; role chooser. **Severity:** Low. **Evidence:** Run (Task 20.1, 20.2)
- **Actual:** creating a School Year and opening a transition show no success message; the Open transition dialog does not say what a transition does. An account with no admin role (Nico) sees "No active administrative role is assigned to this account" with no link to the student portal. Works: overlapping dates refused ("These dates overlap another School Year."); audit entries for School Year creation, transition, appointment, roster draft, submit, verify, and authority grants.
- **Correction to F-082:** OSA has a governance Audit history (Access and appointments > Audit history) covering appointments, School Years, transitions, and organizations; scanner and unlinked-scan actions are not in its filter.
- **Status:** Fixed 2026-12-10. Correction: the layout already shows a 4-second success toast, so the "no success message" observation was a miss; the duplicate message added on the School Years page was removed. Otherwise: the Open transition dialog explains what a transition does; the no-role page links students to the portal.

## F-088 After rollover, past-year events leak into the new officers' events list and analytics
- **Module / role:** Events, Analytics / incoming President. **Severity:** Medium. **Evidence:** Run (Task 20.3, after activating 2027-2028: Nico's /dashboard/events lists Event A (2026-2027) and /analytics for it returns 200, but the event page returns 403), Code (`AdminScope::canAccessEvent` enforces the School Year; the events list and `EventTenantScope` used by analytics and exports do not)
- **PRD:** Section 3 tenant rule (line 60): administrative queries resolve the Authority Projection "for the exact School Year". **Recommendation:** apply the School Year check in the events list, analytics, and exports the same way as the event page.
- **Status:** Fixed 2026-12-10 with F-089: events list defaults to the active School Year; `EventTenantScope` enforces the year.

## F-089 After rollover, the organization loses access to its own past events (owner decision)
- **Module / role:** Reports / officers, Adviser. **Severity:** Medium (decision). **Evidence:** Run (Task 20.3: Nico gets 403 on Event A's page; Lourdes, still PSITS Adviser for 2027-2028, now gets 403 on Event A analytics and exports because her 2026-2027 appointment belongs to a closed year; Janelle has no dashboard. Only OSA can open Event A's records. Students still see their own history in the portal)
- **PRD:** line 60 (exact School Year scope) and 6.1 (historical reports by School Year). The PRD does not say who in the organization may read past years. **Options:** keep strict year scope (OSA only), or give the organization's current officers and Adviser read-only access to its past-year reports (no edits, Adviser still without named comments).
- **Decision (owner, 2026-12-10):** read-only access for the organization's current officers and Adviser. Fix approved with F-088 and F-090.
- **Status:** Fixed 2026-12-10. School Year selector on Events lists past years as read-only; event page, analytics, and exports open read-only (deviation in PRD_PROGRESS_AUDIT).

## F-090 Activation audit does not record what it closed
- **Module / role:** School Years / OSA. **Severity:** Low. **Evidence:** Run (Task 20.3: `activate-school-year` details hold only the new year's label and dates; no entry or detail records that 2026-2027 was closed and its transition ended at 02:05)
- **Recommendation:** include the previous year and its transition closure in the activation audit details.
- **Status:** Fixed 2026-12-10: details carry the prior year's id and label, whether its transition was open, and the closure time.

## F-091 Evaluation API and portal validated answers before checking the window
- **Module / role:** Evaluation / student. **Severity:** Low. **Evidence:** Run (Stage 18 close check: an empty API submission after the window closed returned 422 field errors instead of `closed`)
- **Status:** Fixed 2026-12-10 (follow-up to the approved F-076 fix): eligibility is checked before the answers on both the API and the portal. Live: API now returns 403 `closed`; evaluation suites (186 tests) pass.

## F-092 After rollover, no student has a membership in the new School Year, and nothing asks them to renew
- **Module / role:** Student onboarding, scanner roster / student, organizer. **Severity:** High. **Evidence:** Run (phone session setup: all seven PSITS memberships are 2026-2027; 2027-2028 has none), Code (`StudentProfileService::update` creates the active-year membership only when the profile is saved; `PortalController::index` treats the profile as complete from profile fields alone; scanner rosters hydrate active-year memberships only)
- **Impact:** every event in the new year has an empty scanner roster until each student happens to re-save their profile; Gawad membership ratios read zero.
- **PRD:** 1.2 (School-Year-specific memberships) and 1.3 (the active School Year sets onboarding defaults and memberships). **Recommendation:** treat a profile without an active-year membership as incomplete, and prompt the student to confirm their organization for the new year (prefilled). Decision needed only if the owner prefers automatic carry-over.
- **Status:** Fixed 2026-12-10 (owner approved the confirmation prompt): the portal home shows "Confirm your organization for {year}" and the profile checklist adds "Organization confirmed for {year}" until the student saves their profile, which creates the active-year membership. No automatic carry-over. 128 portal tests and 79 related tests pass.

## F-093 Officials cannot take over a closed-year task after rollover (failing test)
- **Status:** Fixed 2026-12-10 (Claude; owner approved). Cause: the F-089 read-only guard in `ProposalWorkflowTaskService::decide` blocked non-OSA decisions on closed-year officer steps, including after OSA reassignment. The guard now lets the current assignee decide when the latest assignment history entry (OSA-only `reassign`) names them; outgoing officers still get 403 (assertion added). Full suite 741 passed.
- **Module / role:** Approval workflow / OSA, incoming officials. **Severity:** Medium. **Evidence:** Test (`ProposalWorkflowAssignmentResolutionTest::test_current_officials_can_take_over_tasks_after_school_year_rollover` fails with an HttpException at committed HEAD `26868a2`, before the 2026-12-10 fixes; reproduced in a clean worktree)
- **Actual:** after rollover, OSA reassigns a pending task to the incoming official, and `decide` is refused, apparently by the closed-year decision guard.
- **Recommendation:** decide whether reassigned tasks from a closed year may be decided (PRD 1.3 transition), then fix the guard or the test. Not yet traced.

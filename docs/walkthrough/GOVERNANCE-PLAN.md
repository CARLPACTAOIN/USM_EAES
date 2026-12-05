# Governance module: implementation plan

Status: **approved by owner** (2026-12-05), including Phase 7. **Implemented 2026-12-05**: Phases 1-5 and 7 in the working tree (uncommitted); the two Phase 4 migrations were run on `eaes` with owner approval; Phase 6 done (FINDINGS.md statuses, audit note). Feature 1.3 stays Partial until stage 6 of the walkthrough passes. Build in a fresh session. This file is the handoff: read it, [GOVERNANCE-PRD-CHECK.md](GOVERNANCE-PRD-CHECK.md) (owner decisions), and the findings it cites in [FINDINGS.md](FINDINGS.md). Nothing else from the walkthrough session is needed.

## Ground rules

- PRD governs: Feature 1.3, Onboarding Master Data Rule, §2.2, Feature 2.3, Decision Integrity, §7. Owner decisions in GOVERNANCE-PRD-CHECK.md fill PRD gaps; they are not deviations.
- Use the existing services. Screens call the same services the JSON endpoints call, so rules live in one place. Keep the JSON endpoints.
- Every authority change goes through `AdminAssignmentService` so `syncUserProjection` runs. No raw role grants.
- Follow `docs/agents/laravel.md` and the UI UX Pro Max skill for screens. Match the existing dashboard look (Admin Access workspace).
- The walkthrough database `eaes` holds scenario data (PSITS, verified roster). Do not reset it. Migrations must be additive.
- Run targeted tests per phase, not the whole suite.

## Phase 1: Bootstrap and OSA succession (F-001)

1. Artisan command `eaes:create-first-osa {email} {name}`: refuses if any active OSA assignment exists; creates or finds the user and calls `AdminAssignmentService::createAssignment` with `source_type = bootstrap`; audited.
2. Admin Access: an OSA may appoint another OSA and revoke one. Separate action from the organization-role form. Refuse revoking the last active OSA, and refuse self-revocation when it would leave none.
3. Tests: command refuses second run; appoint and revoke OSA; last-OSA guard.

## Phase 2: School Years (F-002, F-013, F-011, owner note 1.A)

1. OSA page "School Years": list (label, dates, status, transition state), create, edit and delete **draft** years, activate, open and close transition. Uses `SchoolYearController`/`SchoolYearLifecycleService`.
2. Validation in `StoreSchoolYearRequest` (and a new update request): label `^\d{4}-\d{4}$` with second year = first + 1; dates inside the label's years; `ends_on` after `starts_on`; no date overlap with other years.
3. Activation: confirmation dialog that names the year being closed and requires typing the new label. Warn (never block) when today is outside the year's dates. PRD: lifecycle actions, not calendar inference, are authoritative.
4. When OSA signs in and no School Year is active, the dashboard shows a prominent prompt that links to the page (owner note 1.A).
5. `AdminAccessController::defaultAcademicYear` and any similar defaults use the active School Year, not `now()->year` (F-011).
6. Tests: label, overlap, draft-only edit/delete, activation closes previous, prompt shown only without an active year.

## Phase 3: Master data and organization form (F-003, F-015, owner note 2)

1. OSA screens for **Departments** (per College) and **Programs** (per Department): create, edit, deactivate. Colleges stay seeded. Reuse `DepartmentController` rules; add equivalent Program rules (code unique per department).
2. Create/Edit Organization: add a Department select (required for society and academic types) that filters Covered Programs; render the `department_id` error in `organization-fields.blade.php`; mark programs required where the service requires them. `OrganizationManagementService::normalizePayload` accepts the explicit department and still rejects programs from another department.
3. Tests: department and program CRUD; organization with mismatched programs shows a visible error; existing `DepartmentBackedOrganizationTest` and `DepartmentMasterDataTest` stay green.

## Phase 4: Institutional appointments (F-004, F-007 part 1)

One mechanism: OSA-created `admin_assignments` with a new `source_type = osa_designation`, School-Year-bound, scoped:

| Appointment | Role name | Scope |
| --- | --- | --- |
| Organization Adviser | `Organization Adviser` | organization + school year |
| Department Chairperson | `Department Chairperson` (already read by `ProposalGovernanceService::institutionalApprovers`) | department + school year |
| College Dean | `College Dean` (already read) | college + school year |
| Chief Security | `Chief Security` | university + school year |

1. Admin Access gets an "Institutional appointments" form and list, separate from organization admin roles. These role names are **not** added to `ADMIN_ROLES`; they grant no dashboard role by themselves. Faculty accounts already reach Workflow Tasks through the `Faculty` role.
2. One active primary appointment per role and scope per year; replacing one revokes the previous, audited.
3. Resolver: Chief Security resolves only from an effective appointment. Remove the `User::role('Chief Security')` fallback in `ProposalWorkflowAssignmentResolver` (PRD §2.2 violation). Check the analogous OSA fallback and `allowsMissingRequiredAssignee`; keep the PRD rule that a missing assignee leaves the proposal in draft.
4. Tests: appointment create/replace/revoke; Chair and Dean resolve from appointments; Chief Security without appointment does not resolve; role-only Chief Security does not resolve.

## Phase 5: Officer roster and change request screens (F-006, F-007 part 2, F-019, F-020, F-021)

Rule changes first, in `app/Services/OfficerRosters/`:

1. **Adviser = designated** (owner decision 1). `OfficerRosterAuthorization::isEligibleAdviser($user, $organization)` returns true only for the current `Organization Adviser` appointment for that organization and roster School Year. Remove the "any non-`s.` email" and generic Faculty paths. The roster's adviser entry must be the designated Adviser. `canVerifyRoster` and change-request decisions require the designated Adviser (or OSA). The Adviser may verify a roster they prepared (owner decision 2).
2. **F-021:** `approveChangeRequest` re-checks that the old officer is still active and the position has no other active holder; otherwise refuse. `createChangeRequest` refuses a second pending request for the same officer.
3. **F-019** (owner decision 3): `UpdateStudentProfileRequest` refuses an organization change while the student is an active President or Secretary on a verified roster for the active year, with a message pointing to the officer change request process.
4. **F-020:** audit roster draft save, submission, request-changes, and each grant and revoke made by `OfficerAuthorityProjectionService::synchronize`.

Screens:

5. **Organization roster page** (organization admins, designated Adviser, OSA): current roster with officers and statuses; prepare/edit draft with a member picker for President and Secretary (from `eligible-members`) and the designated Adviser prefilled and locked; evidence upload or attestation; submit; Adviser actions verify and request changes with remarks; history of replaced, revoked, expired officers.
6. **Change requests** on the same page: create (replacement, resignation, revocation, correction), list with status, Adviser approve/reject with remarks.
7. **OSA overview**: all organizations for the active year with roster status (none, draft, submitted, changes requested, verified, locked) and a link to each roster.
8. Navigation entries for these pages, visible by permission.
9. Tests: designated Adviser required everywhere; unrelated Faculty denied (reproduces F-007 as a regression test); duplicate change request and double approval refused; officer cannot change organization; audits written; existing `OfficerRosterTest`, `OfficerAuthorityProjectionTest`, `OfficerTransitionClosureTest` updated to the new adviser rule.

## Phase 7: Google sign-in for every account (F-005, F-016)

Owner decision (2026-12-05): every account signs in with Google. PRD Feature 1.1 and Onboarding Separation: `@usm.edu.ph` is required; `faculty_or_staff_pending` limits trusted faculty/staff **attendance scanning** until HR verification, not sign-in.

1. One redirect resolver (for example `App\Support\HomeRouteResolver`) used by `GoogleAuthController::handleGoogleCallback`, `AuthController::redirectByRole`, and `DevLoginController::loginAsDemoUser`, so the three never disagree.
2. Destinations: any role in `AdminAssignmentService::ADMIN_ROLES` except Venue Custodian goes to `/dashboard` (authority context selection still applies); Venue Custodian, Chief Security, Faculty, and holders of a Phase 4 appointment go to Workflow Tasks; Student-only goes to `/portal`. A user with Student and an admin role goes to `/dashboard`.
3. Remove the "pending HR roster activation" logout for Faculty and Chief Security. Keep the domain check and the rejected-session cleanup.
4. `/` for a signed-in Faculty user opens Workflow Tasks instead of a forbidden portal (F-016).
5. Tests: Google callback per role (OSA, Society Admin, Student, Faculty, Chief Security, Venue Custodian, Student plus Society Admin), non-USM domain refused, `/` redirect per role. Mock Socialite as existing tests do.
6. Mobile app sign-in is unchanged and out of scope.

## Phase 6: Audit and docs

1. `PRD_PROGRESS_AUDIT.md` Feature 1.3: set **Partial** before work starts, **Done** only after Phases 2 to 5 pass end to end. Note owner decisions 1 to 4 as clarifications.
2. Update FINDINGS.md: mark each closed finding with the fixing change.

## Existing data in `eaes`

After Phase 5, the PSITS roster verified by Lourdes stays valid, but she is not a designated Adviser until OSA appoints her. The walkthrough will do that through the new screen when it resumes. No data migration.

## Not in this module

F-009 (dev login writes data), F-010 (term dates), F-014 (OSA role without assignment), F-017, F-018 also stay separate.

## Delegation

Sequential Codex tasks at default effort, because phases share files:

1. Phases 1 and 2.
2. Phases 3 and 4.
3. Phase 5.
4. Phase 7 (small; independent files, may run after task 1).

Each task returns changed files, decisions, and test results. Claude reviews each against this plan and checks the screens in the browser before the next task starts.

## Resuming the walkthrough

Start at stage 6 with the new screens: OSA appoints Lourdes as PSITS Adviser, Ramon as ICT Chair, Ma. Elena as CEIT Dean, and Ernesto as Chief Security; then continue with stage 7 in ROADMAP.md.

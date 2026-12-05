# Governance module: PRD check

Date: 2026-12-05. Sources: PRD §2.1, §2.2, Epic 1 (Feature 1.3, Onboarding Master Data Rule), Epic 2 (Feature 2.3, Decision Integrity), §7 (school_years, officer rosters, change requests, admin_assignments, osa_authority_overrides). Owner notes from the walkthrough are included.

## What the PRD already decides

| Topic | PRD says | Code today | Gap type |
| --- | --- | --- | --- |
| School Years | OSA creates and explicitly activates exactly one; lifecycle actions, not calendar inference, are authoritative (Feature 1.3, §7 school_years) | JSON endpoints only (F-002); weak validation (F-013) | Missing UI. Activation must not be blocked by dates, but warnings and confirmation are allowed |
| Master data | Colleges, Departments, Programs, School Years, and Organizations are maintained by OSA (Onboarding Master Data Rule) | Departments JSON only; colleges and programs seeder-only (F-003) | Missing UI |
| Society department | Each Society is Department-backed and covers only that Department's Programs | Department inferred from programs; error hidden (F-015) | UI bug |
| Officer rosters | Outgoing President or Secretary prepares; Adviser may initiate when neither is available; President, Secretary, Adviser required; evidence or attestation required; Adviser Verification makes it official (Feature 1.3) | Service logic present; no UI (F-006) | Missing UI |
| Who the Adviser is | "Adviser selection resolves an eligible institutional account" (§7); approvals use "the verified organization adviser" (§2.2) | Any Faculty or non-`s.` account is eligible and verifies its own roster (F-007) | **PRD silent on how the first Adviser is established. Owner decision** |
| Self-verification | Not addressed | Preparer and verifier can be the same person | **Owner decision** |
| Officer change requests | Preserve replaced, revoked, expired history; adviser decision; OSA override metadata (§7) | Works, but duplicate approvals create two Secretaries (F-021) | Bug |
| Officer who leaves membership | President and Secretary must be selected from registered members; deciders must hold the matching active office (Decision Integrity) | Officer keeps office and authority after leaving (F-019) | **PRD silent on later departure. Owner decision** |
| Authority audit | Overrides carry audit metadata; Approval Trail is immutable | Roster submission and projected grants are not audited (F-020) | Bug |
| Chair, Dean | Institutional Approver Accounts from the organizer's Department and its College; a missing assignee leaves the proposal in draft until OSA corrects configuration (Feature 2.3) | No way to create them (F-004) | Missing UI |
| Chief Security | Distinct entity from OSA; a broad Spatie role never authorizes a decision by itself (§2.2) | Falls back to any holder of the role, outside the guard (F-004) | **Violates PRD §2.2**: remove fallback |
| First OSA | "Super Admin bootstrap ... remain separate" (Feature 1.3) | No supported path (F-001) | Missing command; succession is an owner decision |
| OSA prompt to create a School Year (owner note 1.A) | Not specified | None | Compatible addition, no deviation |

## Audit correction

`PRD_PROGRESS_AUDIT.md` marks Feature 1.3 **Done**. AGENTS.md requires end-to-end behavior; rosters, change requests, and School Years have no UI, and F-007, F-019, F-021 break the rules. It should be **Partial** until the module ships.

## Owner decisions

Answered 2026-12-05. These fill PRD gaps; none contradicts a PRD statement.

1. **Adviser:** OSA designates each organization's Adviser in organization settings. Only the designated Adviser may initiate (when no outgoing officers exist) or verify rosters and change requests. Closes F-007.
2. **Verifier:** the designated Adviser may verify a roster they prepared (literal PRD reading). Acceptable because decision 1 removes self-appointment.
3. **Leaving:** a verified President or Secretary cannot change organization in My Profile until replaced or revoked through a change request. Closes F-019.
4. **OSA accounts:** an artisan command creates the first OSA only when none exists. Afterwards OSA may appoint or revoke other OSA staff in Admin Access, audited; the last active OSA cannot be revoked. Closes F-001.

Defaults Claude will use unless the owner objects: School Year activation warns about dates and requires confirmation but is not blocked; Departments and Programs get OSA screens (Colleges stay seeded); Chair, Dean, and Chief Security become OSA-assignable Institutional Approver assignments scoped to Department, College, and University, and the Chief Security role-only fallback is removed.

## Out of scope for this module

F-017 (membership verification), F-018 (ID format). They are separate onboarding work.

# F-047 assessment: more than one organization membership per student

Status: the owner-approved version was implemented on 2026-12-12. Students self-declare memberships in their College LSG, USG, and eligible non-academic organizations. Their Society stays their main organization. The assessment below records the state before implementation.

## Verdict

**F-047 is a PRD gap, not a feature outside scope.** PRD Feature 1.2 says "A student may hold multiple School-Year-specific organization memberships, but every membership preserves its own organization, Department, Program, status, and School Year context." The `organization_memberships` schema (PRD §7) lists `membership_type` values `primary_academic`, `secondary_org`, and `non_academic`, and PRD §3.1 hydrates "active `organization_memberships`" for non-academic scanners. The system implements only `primary_academic`.

**It is mostly a write-side gap.** Most of the system already reads memberships as a set:

| Area | Current behavior | Multi-membership ready? |
| --- | --- | --- |
| Onboarding / profile (`StudentProfileService::update`, `UpdateStudentProfileRequest`) | One organization field. Saving deactivates the previous `primary_academic` membership for the year and creates one. Only path that creates memberships. | **No.** This is the gap. |
| `users.organization_id`, `program_id`, `department_id`, `college_id` | One academic path per student. Used by the portal home, mobile auth payload, and program analytics. | Yes, if it stays the *primary academic* path. |
| Officer rosters (`OfficerRosterService`, `OfficerRosterOfficerSynchronizer`) | Eligible officers must hold an active membership in the roster's organization (`whereHas` / `exists`). | Yes |
| Officer organization lock (`officerMustStayInOrganization`) | An active officer cannot change their profile organization. | Needs care: must apply to the membership the office depends on, not only the primary. |
| Event audiences (`ParticipationScopeService`) | `whereIn(user_id, memberships …)` subqueries and `exists` checks. | Yes |
| Scanner hydration and authorization (`ScannerAssignmentService`) | `whereHas('activeOrganizationMemberships…')`. | Yes |
| Attendance and evaluation | Keyed by student and event, not by membership. One attendance record per student per event. | Yes |
| Analytics (`OrganizationAnalyticsService`) | Per-organization counts use `distinct` user ids from memberships. No totals are summed across organizations. | Yes. A student counts once in each organization they belong to, which is the correct per-organization figure. |

## Recommended approach (bounded)

1. **Keep one primary academic membership.** The College → Department → Program → Society path stays exactly as it is and keeps driving `users.*` columns.
2. **Add "Other organizations" to the student profile.** A student may add secondary memberships for the active School Year in organizations whose type is `lsg` (their own College only), `usg`, or `non_academic_org` (University-wide or their College). Another Society or academic unit is not offered; academic membership stays single, which matches Feature 1.2's Program-coverage rule. Stored as `membership_type = secondary_org` (or `non_academic` for non-academic organizations), `source = profile`, active, with the same School Year and the student's academic context.
3. **Removing a secondary membership** marks it inactive, never deletes it. The officer lock blocks removing the membership behind an active office in that organization.
4. **School Year confirmation.** The existing "Confirm your organization for {year}" flow (F-092) confirms the primary; secondary memberships do not carry over automatically and are re-added each School Year, consistent with School-Year-specific memberships.
5. **Self-declared, like the primary.** This keeps the F-017 limitation true as written. An approval step (officer or OSA confirms) is possible later but adds a review screen and queue; not recommended before the defense.

## Affected components

`StudentProfileService`, `UpdateStudentProfileRequest`, the portal profile view and onboarding checklist, `officerMustStayInOrganization`, a uniqueness guard (one active membership per user, organization, and School Year), and tests in `WebPortalTest`, `OfficerRosterTest`, participation-scope, scanner hydration, and analytics. No schema change is needed beyond an index; `membership_type` already exists.

## Regression risks

- **Officer lock:** today it assumes one organization. It must check the specific membership. Medium risk; covered by existing officer roster tests plus new cases.
- **Scope resolution:** a student in both a Society scope and an LSG scope of the same event already happens with College-wide scopes, so attendance should still resolve to one record. Needs one explicit test.
- **Analytics reading:** an LSG's member count would now include students whose primary is a Society. That is correct per organization, but the analytics page should not present per-organization counts as additive.
- **Mobile payload:** still returns only the primary `organization_id`; the scanner does not use it for authorization. Low risk.

## Is it needed before the defense?

**Recommended: yes, the bounded version, if the schedule allows about one Codex task plus review.** LSG and USG officers are core actors in Feature 2.6 (they are the organizer types that invite participants, see F-046). Today an LSG officer must give up their Society membership to be on the LSG roster, which panelists may notice in a demo. The read side is ready, so the change is contained.

**Alternative: defer and document.** If time is short, keep the single-organization rule and add a manuscript limitation: "A student declares one organization in their profile; officers of student government bodies are recorded under that body for the School Year." This is weaker because it contradicts PRD Feature 1.2 and would need an entry in Off-PRD / Deviations.

## Decisions for the owner

1. Implement the bounded version now, or defer it as a limitation (and record the deviation)?
2. Which organization types may be secondary: LSG, USG, and non-academic (recommended), or also a second Society?
3. Self-declared secondary memberships (recommended), or confirmed by an officer or OSA first?

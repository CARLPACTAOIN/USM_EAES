# F-017 manuscript limitation (draft for owner review)

Status: draft, 2026-12-10; reviewed and revised by Claude 2026-12-12 (see Review below). Owner approved handling F-017 as a documented limitation with no code change. Place it in the Scope and Limitations section. Final wording and approval are the owner's.

## Proposed text

**Student identity and membership are self-declared.** On first sign-in, Eventia accepts the student's institutional Google account (`@usm.edu.ph`) as proof of identity. The student then enters their own student ID, scans the QR code on their physical ID, and selects their College, Department, Program, and organization, and may add other organizations such as their College's student government. The system checks that these choices are consistent with each other, that the student ID follows the university format, and that no other account has already claimed the same student ID or QR value. It does not check them against an official registrar list, because the study had no access to one. As a result:

- the first account to register a student ID or QR value owns it. A later claim by the real owner is refused, and Eventia has no screen for correcting it; an administrator must fix the record directly in the database;
- attendance is credited to the account that registered the scanned QR value;
- a student's declared Program and organizations take effect as soon as they are saved, and the student can change them later from their profile. These declarations decide which events the student is in the audience for, whether the student appears in an organization's scanner roster and analytics, and whether they can be chosen as an organization officer.

Officer authority does not rely on self-declaration alone. An officer roster takes effect only after the organization's Adviser verifies it, and a student who holds an active office cannot leave that organization from their profile.

**Recommendation for future work.** Match student IDs, QR values, and Program enrollment against an official registrar list, and give OSA a screen to resolve disputed student IDs and QR values. Until such a list is available, keep new memberships pending until an officer or Adviser confirms them.

## Review (Claude, 2026-12-12)

- **Limitation, not defect: justified.** PRD Feature 1.2 requires only that the academic path be consistent (Department in College, Program in Department, organization covers Program) and that student ID and QR be captured; it names no registrar source. Section 1 scope has no registrar integration. Treating registrar matching as future work does not contradict the PRD.
- **Checked against the code:** `UpdateStudentProfileRequest` enforces the `NN-NNNNN` format (F-018 shipped, so the format clause stays), unique student ID and QR value, and the path consistency rules. `StudentProfileService::update` creates the membership as active immediately. The officer organization lock exists (`officerMustStayInOrganization`).
- **Changes made:** added that attendance follows the registered QR value; that students can change their Program and organization later; that declarations also drive scanner rosters and analytics; that there is no in-app correction screen (the earlier "corrected manually" was vague); and the officer lock. Removed the F-018 note, now shipped.
- **Accuracy note, no manuscript impact:** profile memberships store a `verified_at` time although nobody verifies them. The code uses it only as a "confirmed at" timestamp for ordering. Do not describe memberships as "verified" in the manuscript.
- **F-047 shipped (2026-12-12):** wording updated for additional self-declared organizations; the officer lock also protects those memberships.
- **Owner to confirm:** "because the study had no access to one" is a statement about the project, not the system.
- Do not mention HR or faculty/staff verification here; HR is outside the manuscript's scope.

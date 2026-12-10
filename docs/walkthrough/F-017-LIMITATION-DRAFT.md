# F-017 manuscript limitation (draft for owner review)

Status: draft, 2026-12-10. Owner approved handling F-017 as a documented limitation with no code change. Place it in the Scope and Limitations section. Wording is for the owner to adapt.

## Proposed text

**Student identity and membership are self-declared.** On first sign-in, Eventia accepts the student's institutional Google account (`@usm.edu.ph`) as proof of identity. The student then enters their own student ID, scans the QR code on their physical ID, and selects their College, Department, Program, and organization. The system checks that these choices are consistent with each other, that the student ID follows the university format, and that no other account has already claimed the same student ID or QR value. It does not check them against an official registrar list, because the study had no access to one. As a result:

- the first account to register a student ID or QR value owns it, and a later claim by the real owner is refused until the record is corrected manually;
- a student's declared Program and organization membership take effect as soon as they are saved. These declarations decide which events the student is in the audience for and whether they can be chosen as an organization officer.

Officer authority does not rely on self-declaration alone. An officer roster takes effect only after the organization's Adviser verifies it.

**Recommendation for future work.** Match student IDs, QR values, and Program enrollment against an official registrar list. Until such a list is available, keep new memberships pending until an officer or Adviser confirms them.

## Notes for the owner

- Do not mention HR or faculty/staff verification here; HR is outside the manuscript's scope.
- "Follows the university format" depends on the F-018 fix (`NN-NNNNN`, same rule on web and scanner). Remove that clause if F-018 is not shipped.

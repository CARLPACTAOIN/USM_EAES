# Scenario data

Planned values. Record creation in PROGRESS.md.

- School Year: `2026-2027`, 2026-08-03 to 2027-06-30 (dates assumed, not an official calendar)
- College: CEIT. Department: ICT. Programs: BSIS, BSCS (seeded)
- Organizer: Philippine Society of Information Technology Students (PSITS), society, created in the UI
- Participant: CEIT LSG (seeded)
- Venues: USM Gymnasium, Kabacan Main Campus; CEIT Audio-Visual Room (added Stage 14, custodian Teresita)
- Event A: ICT Week Opening Assembly, 2027-01-18, for returns and the venue amendment. Since Stage 14: CEIT Audio-Visual Room, permit v2, scanner Nico (Gym Entrance). Shifted 2026-12-09 for Stage 15 to 2026-12-09 22:40-23:59 (permit snapshot keeps Jan 18)
- Event B: ICT Week Tech Talk, 2026-12-07 18:00-20:00 (one session), the scanning day; dates may be shifted by script for testing (record each shift in PROGRESS.md)

## Baseline after migrate and seed (verified on scratch SQLite)

| Table | Rows |
| --- | --- |
| users, school_years, venues, admin_assignments | 0 each |
| roles / permissions | 24 / 48 (12 and 24 names, each for web and api) |
| universities / colleges / departments / programs | 1 / 12 / 15 / 39 |
| organizations | 13 (12 LSGs and USG; no societies) |
| proposal templates / versions / steps | 1 / 1 published / 7 |

- 2026-12-10 01:19 (Claude, tinker, owner asked to speed up the email check): Event A Day 2 "Extended session" end moved from 02:00 to 01:10 (no scans or records on Day 2). Evaluation window now Dec 10 01:10 to Dec 11 01:10.

- 2026-12-10 01:28 (Stage 20): PSITS 2027-2028 roster drafted and submitted by Janelle and verified by Lourdes through the existing roster endpoints (no screen yet, F-085). Incoming officers: Nico Tolentino (President), Paolo Aquino (Secretary), Lourdes Villanueva (Adviser).
- 2026-12-10 (after the F-086 fix): tinker re-ran `OfficerAuthorityProjectionService::synchronize` for that roster (actor Lourdes) so the handover applies to data verified before the fix. Janelle's and Mikaela's 2026-2027 PSITS officer assignments are now expired; Nico and Paolo hold PSITS Society Admin.
- 2026-12-10 ~02:00 (owner asked to speed up the window close): Event A's timeline shifted back one day in one transaction: event and event_days dates, attendance time_in/time_out, raw_scans scanned/received/processed, evaluation submitted_at, scanner session and assignment times, pending link resolved/flagged, email delivery times. Day 1 is now Dec 8 22:40-23:59, Day 2 Dec 9 00:00-01:10; window Dec 9 01:10 to Dec 10 01:10. created_at/updated_at, audit logs and the PPA packet's planned date (Jan 18, 2027) were left unchanged. A temporary Sanctum token for Janelle was created for the API check and deleted.
- 2026-12-10 13:45 (Claude, tinker, phone session for F-066 to F-069): copied the seven 2026-2027 PSITS memberships to 2027-2028 (source `walkthrough_phone_check`) as a workaround for F-092; created Event C "Phone Check - Scanner App" (copy of Event B, 2027-2028, approved, today 14:00-18:00, one Afternoon Session) with the organizer scope; assigned the owner as scanner ("Phone Check Door", assigned by Nico). Not a real proposal: no workflow run or permit.

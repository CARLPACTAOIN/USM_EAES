# Scenario data

Planned values. Record creation in PROGRESS.md.

- School Year: `2026-2027`, 2026-08-03 to 2027-06-30 (dates assumed, not an official calendar)
- College: CEIT. Department: ICT. Programs: BSIS, BSCS (seeded)
- Organizer: Philippine Society of Information Technology Students (PSITS), society, created in the UI
- Participant: CEIT LSG (seeded)
- Venue: USM Gymnasium, Kabacan Main Campus
- Event A: ICT Week Opening Assembly, future date, for returns and the venue amendment
- Event B: ICT Week Tech Talk, 2026-12-07 18:00-20:00 (one session), the scanning day; dates may be shifted by script for testing (record each shift in PROGRESS.md)

## Baseline after migrate and seed (verified on scratch SQLite)

| Table | Rows |
| --- | --- |
| users, school_years, venues, admin_assignments | 0 each |
| roles / permissions | 24 / 48 (12 and 24 names, each for web and api) |
| universities / colleges / departments / programs | 1 / 12 / 15 / 39 |
| organizations | 13 (12 LSGs and USG; no societies) |
| proposal templates / versions / steps | 1 / 1 published / 7 |

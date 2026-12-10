# Test accounts

Fictional, no passwords. Sign in only through `http://127.0.0.1:8000/dev/login/as/{email}`. That route accepts only emails in `DemoScenarioSeeder::LOGIN_EMAILS`, and the user must already exist.

Never use `/dev/login/{role}` or `/dev/login/psits-admin`: they can create colleges, organizations, and assignments. Never run `DemoScenarioSeeder` or `DemoDataSeeder` in this database.

| Persona | Email | Created at stage | Status |
| --- | --- | --- | --- |
| Maribel de la Cruz, OSA | scenario.osa@usm.edu.ph | 0 | Created |
| Janelle Dizon, President | s.scenario.president@usm.edu.ph | 3 | Verified President, Society Admin (primary); officer access ended Dec 10 when the 2027-2028 roster was verified (Stage 20) |
| Paolo Aquino, former Secretary | s.scenario.secretary@usm.edu.ph | 3 | Replaced in Task 5.2; member only |
| Mikaela Bautista, Secretary (from Task 5.2) | s.scenario.student@usm.edu.ph | 3 | Verified Secretary, Society Admin |
| Nico Tolentino, scanner | s.scenario.scanner@usm.edu.ph | 3 | Created; incoming 2027-2028 PSITS President, Society Admin from Dec 10 (Stage 20) |
| Carmela Flores, incomplete profile | s.scenario.incomplete@usm.edu.ph | 3 | Created |
| Lourdes Villanueva, Adviser | scenario.adviser@usm.edu.ph | 3 | Designated PSITS Adviser; verified roster (self-verified, F-007). Also CEIT LSG Adviser from 2026-12-06 (prepared and verified that roster) |
| Ramon Mendoza, Department Chair | scenario.chair@usm.edu.ph | 3, authority at 6 | Appointed (Task 6.2) |
| Ma. Elena Santos, Dean | scenario.dean@usm.edu.ph | 3, authority at 6 | Appointed Dean of CFCST in Task 6.2 (should be CEIT; correction in Task 10.2) |
| Ernesto Reyes, Chief Security | scenario.security@usm.edu.ph | 3, authority at 6 | Created by Claude; appointed Chief Security (Task 6.2) |
| Teresita Ramos, Venue Custodian | scenario.custodian@usm.edu.ph | 7 | Custodian 2026-2027, linked to USM Gymnasium (Task 7.2); renamed from "Scenario Custodian" |
| Victor Dela Pena, acting Department Chair | scenario.acting.chair@usm.edu.ph | 11 | Created by Claude 2026-12-06 (Faculty, no appointment yet); allowlisted in `LOGIN_EMAILS` |
| Isabel Garcia, CEIT LSG President | s.scenario.lsg@usm.edu.ph | 13 | Created by Claude 2026-12-06 (BSCS 3rd year, 23-90005, organization CEIT LSG); verified President, LSG Admin |
| Rafael Torres, CEIT LSG Secretary | s.scenario.lsg.secretary@usm.edu.ph | 13 | Created by Claude 2026-12-06 (BSCS 2nd year, 24-90006, organization CEIT LSG); verified Secretary, LSG Admin |

## Real account for the phone

The owner's own USM Google account (`s.cjhpactao-in@usm.edu.ph`) is available as the scanner for Stages 15 and 16, because the app sign-in is Google-only (F-008). Not yet created or onboarded in `eaes`.

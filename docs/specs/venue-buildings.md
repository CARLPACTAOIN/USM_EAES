# Spec: buildings, custodians, and bookable spaces

Status: approved by the owner on 2026-12-23. Implemented 2026-12-23.
Overrides: PRD Epic 2 (OSA maintains the venue catalog), Feature 2.3 and the `venues` table in the
data model (Custodian assigned to the exact venue). The deviation is recorded in
`PRD_PROGRESS_AUDIT.md` under Off-PRD / Deviations.

## Objective

OSA creates buildings and assigns their Custodians. Each Custodian maintains the bookable spaces in
their own buildings. Organizers pick a building, then a space. Approval goes to the building's
Custodian. Overlap checks stay per space.

## Terms

- **Building**: a place OSA puts in someone's custody, such as CBDEM Building. It may be an outdoor
  area and may have no college.
- **Space**: one separately bookable place in a building. This is the existing `venues` record, so
  event, packet, and permit references do not change.

## Rules

1. Only OSA creates, edits, retires, or reactivates buildings, assigns Custodians, or moves a space
   to another building.
2. A Custodian adds, renames, edits, retires, and reactivates spaces only in buildings in their
   current custody. Recheck this on the server for every action. Access ends with the assignment.
3. New spaces are usable immediately. OSA can do everything a Custodian can.
4. Spaces and buildings are retired, never deleted. Before retiring a space, show its upcoming
   events. Retiring does not cancel them, but an unapproved proposal must choose another space
   before it can be submitted again.
5. Organizers see only active spaces in active buildings. The submission guard enforces the same.
6. A space name is unique within its building. Two buildings may each have a Room 204.
7. Issued permits keep their stored names after any rename or move.
8. Audit every building, custody, and space change with its actor.
9. A space that needs a different Custodian belongs in its own building record.

Out of scope: several spaces per event, whole-building bookings that block every space, holds, and
reservations.

## Data

- `venue_buildings`: UUID id, name, campus_location, nullable college_id, managing_office,
  inquiry_instructions, is_active, retired_at, timestamps. Unique on normalized name and campus.
- `building_custodian_assignments`: building_id, admin_assignment_id, timestamps. It replaces
  `venue_custodian_assignments`.
- `venues.building_id`: required after backfill, restrict on delete.
- The building owns campus, college, and managing office. The `venues` copies stay because permits,
  the API, and searches read them; `VenueCatalogService` is the only code that syncs them.
- `Venue::custodianAssignments()` stays, resolved through `building_id`, so existing callers work.

**Backfill:** create one building per existing venue with the same details and Custodian links.
This keeps current custody and open tasks exactly as they are. OSA then moves spaces into the real
buildings and retires the leftovers. Do not guess groupings from names or colleges. `down()` must
restore the old custody links.

## Known traps

- `VenueAvailabilityService` groups and merges usage by normalized venue **name**
  (`usageRows`, `mergeRows`, `warningsForVenueSchedule`). Two spaces called Room 204 would share
  each other's events. Match catalog spaces by id; use names only for typed venues.
- Replace the unique index on name and campus, and the matching check in `Venue::booted()`, with
  one on building and name. Handle rows already flagged `legacy_name_collision`.
- Several places print `venue->name` alone: permit snapshots, exports, internal events, availability,
  and the API. "Room 204" is ambiguous there. Use one shared label, "Room 204, CBDEM Building", and
  omit the building when both names match, as they will after the backfill.
- `ProposalWorkflowTaskService` queries `venue_custodian_assignments` directly in `reassign` and
  `usersWithVenueCustodianAssignment`. Open tasks store `venue_id`, so resolve the building from it.
- Changing a building's Custodians, or moving a space, must run the existing eligibility pause for
  the former Custodians.
- If a building has two Custodians, the resolver's choice is not stable. Break ties by oldest
  assignment.
- `VenueConfirmationTest` runs the 2026-12-12 custodian migration directly and expects the old table.

## Screens

- **OSA, Venues:** buildings list with college, Custodian, and number of spaces. Flags: "No
  custodian" and "No spaces yet". Opening a building shows its details, Custodians, and spaces, with
  "Move to another building".
- **Custodian, My spaces:** new page beside Venue schedule. Spaces grouped by building, with Add,
  Edit, and Retire. The building's own details are read-only.
- **Custodian, Venue schedule:** the venue filter is grouped by building.
- **Organizer, proposal editor:** one searchable picker grouped by building. Reword "Room or area"
  to "Extra location details", with the example "Stage area only".
- **Internal events and Venue availability:** use the same grouping and label.

## Phases

1. **Data and services** (Codex): schema, backfill, custody through buildings, routing, eligibility,
   availability matching, shared label, permission checks, seeders, and tests.
2. **Screens** (Claude): the screens above, checked in the browser at desktop and phone widths.
3. **Records** (Claude): audit entry and deviation, `CONTEXT.md` terms, `docs/eaes.dbml`,
   manuscript terminology log, and the manuscript's Custodian role and database design.

## Acceptance criteria

- After migration, every venue has a building, the same Custodians as before, and unchanged open
  tasks and permits. Rolling back restores the old custody links.
- A Custodian adds a space to their building; an organizer can choose it at once; the approval task
  reaches that Custodian.
- A Custodian cannot change a space in another building, move a space, edit a building, or act after
  their assignment ends, including by sending the request directly.
- Events in Room 204 of one building never appear as usage of Room 204 in another.
- Replacing a building's Custodian pauses the former Custodian's open tasks for OSA to reassign.
- Renaming or moving a space leaves issued permits unchanged.
- Retired spaces, and spaces in retired buildings, cannot be chosen or submitted.

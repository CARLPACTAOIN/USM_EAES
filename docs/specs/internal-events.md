# Internal events

Owner-approved 2026-12-22 as a deviation from PRD Section 2.2 (OSA universal access), Epic 2 (PPA workflow), Feature 5.1 (OSA-reviewed evaluation form), and Feature 5.3 (evaluation window). PPA and HR events are unchanged.

An **Internal event** is an attendance-only event for the organizer's own members that needs no Student Activity Permit. The organizer publishes it directly. It has no PPA packet workflow, permit, or evaluation.

## Rules

1. **Type.** `events.approval_mode` is `ppa` (default, all existing rows) or `internal`. It is separate from `event_domain`. HR units cannot create Internal events.
2. **Create and publish.** Users who can prepare an organizer proposal for an organization can create, edit, delete (draft only), and publish its Internal events. OSA cannot. Required to publish: title, at least one valid event day/session, venue or location, attendance rules, an active School Year, at least one active member, and the confirmation in rule 3. Publishing sets status `approved` and the organizer scope to `ppa_required = false`, `ppa_status = not_required`. It creates no workflow run, tasks, permit version, or evaluation form.
3. **Confirmation.** The organizer must confirm that the activity needs no Student Activity Permit. Store who and when on the event, and write an audit entry.
4. **Type lock.** `approval_mode` is set at creation and never changes through any request. An activity that turns out to need a permit is created as a new PPA event.
5. **Own members only.** The roster is the organizer's active `organization_memberships` for the event's School Year, for every organizer type including USG and LSG. This applies to hydration, sync, manual entry, and attendance resolution. No participant scopes, parent event, or child events.
6. **Visibility.** Only current admins/officers of the exact organizing organization and School Year, scanners assigned to the event (scanner access only), and members (their own attendance only). OSA, approvers, advisers, and other organizations are excluded, including LSG/USG admins of a wider boundary. Direct URLs and API calls are refused, not only hidden from lists.
7. **Exclusions.** Internal events do not appear in OSA or cross-organization lists, search, home counts, notifications, email, analytics, exports, Gawad Parangal metrics, unlinked-scan lists, or audit views reachable by those users.
8. **OSA count.** OSA sees only the number of published Internal events (`approved` or `completed`) per organization for the selected or active School Year, on an existing OSA organization page. No titles, dates, venues, or links.
9. **Venue availability.** On-campus use by a published Internal event shows as `Used` with its time, without title, organizer, or link, to everyone outside the organizer. Submission warnings follow the same rule.
10. **Lifecycle.** After the final session: resolve attendance, then complete. Never enter `evaluation_open` or `evaluation_closed`. Existing scan and sync grace rules must keep working.
11. **Reports.** The organizer gets attendance analytics and attendance exports. Evaluation UI, routes, exports, and API submission are absent or refused.
12. **Scanner.** The existing scanner flow and API contract stay the same; no Flutter change is expected.

## Interface

- The existing "Start proposal" button stays primary. Next to it is a secondary "Create internal event" action, on Home and Events, for eligible organizers only.
- One short page using the existing layout and form components: Details (title, venue/location), Schedule, Attendance rules, Confirmation. Actions: "Save draft" and "Publish event".
- Intro: "For members-only activities that don't need a Student Activity Permit. OSA sees only how many internal events your organization has published."
- Confirmation: "I confirm this activity is for our own members and does not need a Student Activity Permit."
- Events list and event page show an "Internal" label. The event page omits proposal, approval, permit, participant organization, and evaluation sections.

## Acceptance

Feature tests cover every rule above, including direct-URL and API refusal for OSA, adviser, LSG/USG and other organizations, tampering with `approval_mode`, a non-member scan, lifecycle completion without evaluation, venue redaction, the OSA count, and unchanged PPA and HR behavior.

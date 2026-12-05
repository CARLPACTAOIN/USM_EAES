# Technical notes

## Bootstrap
- `DatabaseSeeder` runs RolePermission, UsmInstitutionalData, and ProposalProcessTemplate. They create reference data, no users.
- Migrations alone insert 2 roles (Venue Custodian for web and api).
- The first OSA needs an `AdminAssignment`, not just a Spatie role. `AdminAssignmentService::syncUserProjection` removes admin roles that no current assignment supports.
- `artisan serve` drops inherited variables from its child process unless `--no-reload` is passed (`ServeCommand::startProcess`). This matters only when overriding `.env`; the walkthrough uses `.env` and `eaes` directly.
- `migrate:fresh` clears tables, including sessions, cache, and queued jobs. It does not delete uploads in `Web/storage/app` or logs. Cloud AI settings in `.env` are live: decide before stage 18.

## Dependency chain
School Year -> society with programs -> student profile (creates membership) -> roster -> verification -> projected admin authority -> proposal. Most approvers are resolved when the workflow run is created.

## Authority has three layers
1. Spatie role: which routes open (`routes/web.php`).
2. `AdminAssignment`: which organization and year (`AdminScopeService::forUser`).
3. Workflow task: who may decide (`ProposalWorkflowTaskService`).

## Default organizer workflow
Defined in `ProposalWorkflowService::ensureDefaultPublishedTemplate`:
President -> Adviser; Adviser -> Chair -> Dean; Adviser -> Security -> Custodian; Dean + Security + Custodian -> OSA.
Steps excluded by organization type become `not_required`.

## Entry points
- Submit: `EventPermitService::submit` -> `ProposalWorkflowService::bindFirstSubmission` -> `createRunFromTemplate`
- Template selection: `findApplicableTemplateVersion`
- Assignee: `ProposalWorkflowAssignmentResolver::resolve`
- Decision: `ProposalWorkflowTaskService::decide` -> `unblockSatisfiedDependents`
- Permit: `EventPermitService::issueIfCompletedOrganizerOsaPermitGateDecision`
- Venue change: `EventPermitService::beginVenueAmendment`

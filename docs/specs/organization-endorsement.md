# Codex spec: organization endorsement and decision integrity

Status: ready for implementation, not implemented.
Governs: PRD Epic 2, "Submitter-Based Organization Endorsement" and "Decision Integrity"; Features 2.2-2.5.

## Objective

Secretary-submitted proposals require President endorsement. A President's own submission
counts as endorsement. Fix the decision-integrity defects that would undermine that rule.

## Before starting

- The working tree has uncommitted changes in files this spec edits (`EventPermitService`,
  `ProposalWorkflowService`, `OrganizerChecklistService`, and others). Build on them. Do not
  revert, stash, reformat, or commit them.
- Read `docs/agents/laravel.md`. Run commands from `Web/`.
- Deliver phase 1 with passing tests before phase 2.

## Phase 1: decision integrity

Paths are under `Web/app/Services/`.

1. **Final rejection** (`ProposalWorkflowTaskService`). Inside the transaction, lock the run and
   refuse `decide` and `reassign` when it is rejected. Lock the run before its tasks so sibling
   decisions serialize, and give submit and revision paths a compatible lock order. Remaining
   tasks must leave inboxes and not appear actionable. Do not build the OSA exception UI.
2. **Officer lookup** (`ProposalGovernanceService`). One shared method resolves the active
   officer for an organization, School Year, and position. Use that year's verified roster. If
   there is none and an open School Year Transition Period applies, use the outgoing year's
   verified roster. Confirm in `SchoolYearLifecycleService` which year carries the transition.
   Stop matching President by primary-admin flag or `%president%` title.
3. **Live authority** (`userCanViewTaskWithStatuses`, decision path). Pending `proponent`,
   `organization_head`, and `adviser` tasks require the assignee to hold the matching active
   office (proponent: President or Secretary). Former officers keep read access to tasks they
   already decided.
4. **Reassignment** (`eligibleReplacements`). Those three roles draw candidates from the roster
   lookup above. Re-check eligibility under lock and keep assignment history.
5. **Current approvers** (`ProposalWorkflowAssignmentResolver`). At first submission, resolve
   Organization Head, Chair, and Dean live instead of preferring draft snapshots. Keep stored
   event snapshots unchanged. Already-bound runs keep their assignees.
6. **Exact Chair/Dean roles.** Resolver, replacement, and decision eligibility must agree on
   role, scope, School Year, and `currentlyEffective()`. LSG Admin is not a Dean; Academic Unit
   Admin is not a Chair. No eligible account: existing missing-assignee failure and OSA alert.

## Phase 2: organization endorsement

1. **Templates.** Add a successor cutover service and forward migration, following
   `VenueCustodianTemplateCutover`. For each active non-HR organizer/co-organizer template with
   an Adviser step: remove any Proponent step, rewiring its dependents to its prerequisites, and
   ensure exactly one required Organization Head step that every Adviser step depends on,
   reusing an existing one. Templates without an Adviser step (for example, the office template)
   only lose a Proponent step, unless their rules can match an applicable organization type; in
   that case fail with a clear configuration error. Copy and switch applicability rules together.
   Skip participant templates. Keep the Custodian graph valid, be idempotent, and leave published
   versions and existing runs untouched. Update the default template code and
   `DemoScenarioSeeder` to match.
2. **Publish guard** (`ProposalProcessTemplateManagementService`). Reject publishing an organizer
   template with a Proponent step, or whose rules can match an applicable organization type
   without a required Organization Head step preceding every Adviser step.
3. **Submission** (`ProposalWorkflowService::createRunFromTemplate`). Decide from `$actor`:
   - organization type outside `society`, `usg`, `lsg`, `non_academic_org`: system Not Required;
   - no verified President: `WorkflowAssignmentResolutionException`, proposal stays draft;
   - `$actor` is the verified President: system Not Required;
   - otherwise: task assigned to the President.

   An applicable type must never bind to a template without an Organization Head step; fail
   closed through the existing configuration error path.
4. **Evidence.** Store the reason (`submitted_by_organization_head` or
   `organization_type_exempt`), submitter, and time in task metadata and the Approval Trail.
   Generalize `recordSystemNotRequired`. Humans cannot choose Not Required for this step.
5. **Resubmission** (`reopenReturnedTasksForResubmission`, including the no-cycle legacy path).
   Re-evaluate with the current actor and re-resolve the President live. For a non-President
   submitter the task is required again and Adviser waits for it. For a President submitter it
   becomes Not Required. Venue amendments leave the task untouched. Pre-cutover runs without the
   step are unchanged; pre-cutover runs with one keep their assignee.
6. **Permit gate** (`EventPermitService::assertDigitalPermitGateSatisfied`). Accept Organization
   Head Not Required only with a system reason that is valid for the recorded submitter or
   organization type. Do not set `allow_not_required`.
7. **UI.** Route preview, checklist, and review screens share the submission rule; the preview
   reflects the viewer. Submit label: "Submit to President" when the President must endorse,
   otherwise "Submit proposal". Not Required text: "Endorsed by President's submission". Reuse
   existing components; no redesign. Web, Livewire, and API submissions behave identically.

## Acceptance tests

- Secretary submits: President task available, Adviser blocked; President approves, Adviser opens.
- President submits: Organization Head Not Required with trail, Adviser available.
- President starts a draft, Secretary submits: President task required. Reverse: Not Required.
- President submits, revision requested, Secretary resubmits: President task required.
- Secretary submits, revision requested, President resubmits: Not Required.
- Secretary-submitted venue amendment: existing endorsement preserved.
- No President, including with an OSA override or a "Vice President" primary admin: blocked.
- Open transition: outgoing President and Adviser resolve. Closed, or incoming verified: they do not.
- Office and academic unit: no President task. Participant PPA: unchanged.
- President-submitted proposal reaches permit issuance; a forged Organization Head Not Required does not.
- Dean rejects while Security is open: Security cannot approve, return, or be reassigned. Reverse too.
- President replaced mid-review: the old President cannot decide; OSA can reassign to the new one.
- President, Chair, or Dean changed while in draft: first submission assigns the current one.
- LSG Admin and Academic Unit Admin never resolve as Dean or Chair.
- Cutover twice produces one successor; existing runs keep their version and assignees.
- Existing tests that conflict with the PRD are updated, never weakened.

Run the affected proposal, workflow, revision, permit, roster, venue, and participant feature
tests, plus Pint on changed PHP files.

## Out of scope

Same person in several roles, revision scope reduction, approval deadlines, withdrawal,
participant endorsement, OSA exception UI, role or permission changes, mobile app.

## Report back

Changed files, decisions, test results, blockers. Update audit entries 2.2-2.5 only for verified
behavior. No code dumps. Do not commit or push.

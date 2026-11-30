# Codex spec: organization endorsement and decision integrity

Status: phases 1, 2A and 2B implemented.
Governs: PRD Epic 2, "Submitter-Based Organization Endorsement", "Step Applicability by
Organization Type", and "Decision Integrity"; Features 2.2-2.5.

## Objective

Secretary-submitted proposals require President endorsement. A President's own submission
counts as endorsement. Fix the decision-integrity defects that would undermine that rule. Let one
template serve every organizer type through explicit step applicability.

## Before starting

- Build on the current branch head. Leave untracked files alone. Do not commit, stash, or reset.
- Read `docs/agents/laravel.md`. Run commands from `Web/`.
- Phase 1 is done; reuse its officer lookup and lock order. Deliver 2A with passing tests before 2B.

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

## Phase 2A: flexible step applicability

1. **Model.** Store the list as `condition_config.organization_types`; absent means every type.
   Copy it in draft revisions and cutovers. Saving a draft must preserve every existing
   `condition_config` key the form does not edit.
2. **Binding and resubmission** (`ProposalWorkflowService`). Snapshot the organization type in run
   metadata at binding. An excluded step becomes system Not Required with reason
   `organization_type_excluded` and is not resolved to a user. Resubmission and amendment use the
   snapshot and never reopen an excluded step. Runs without a snapshot behave as today.
3. **Never skip on missing data.** An applicable step without an approver keeps the existing
   missing-assignee failure and OSA alert.
4. **Publish validation** (`ProposalProcessTemplateManagementService`, form requests). For each
   type the version's rules can match: every reviewer role has a dedicated resolver; the required
   Custodian and OSA gates exist and satisfy `assertSafeGraph`; OSA and Custodian steps have no
   list. Return field-level validation errors. Existing participant and HR templates remain
   publishable under their own rules. Refuse retiring the only active default organizer version.
5. **OSA form.** Reviewer is a select of supported roles, including Organization Head and Venue
   Custodian; remove OSAS Director, VP Academic Affairs, and University President suggestions.
   Add a venue scope. Add an "Applies to" checklist per step, disabled with an explanation for
   OSA, Custodian, and Organization Head. Fix built-in presets so they pass validation.
   Opening a draft with an unsupported role keeps the value visible as an error.
6. **Route preview.** Before publishing, OSA picks an organization type and sees which steps apply,
   using the same applicability code as binding. Reuse existing components; no redesign.
7. **Default template** successor (one cutover shared with 2B.1), provisional until OSA confirms
   (`non_academic_org` skipping Chair and Dean was confirmed on 2026-11-30):

   | Step | Applies to |
   | --- | --- |
   | Organization Head | fixed by PRD |
   | Adviser | society, lsg, usg, non_academic_org |
   | Department Chairperson | society, academic_unit |
   | College Dean | society, lsg, academic_unit |
   | Chief Security, Venue Custodian, OSA | every type |

   Preserve prerequisites. A system-skipped step satisfies its dependents only once its own
   prerequisites are satisfied, so skipping never lets a later review start early. Custom templates
   get no lists added.

## Phase 2B: organization endorsement

1. **Templates.** Extend `OrganizerStepApplicabilityTemplateCutover` into the one combined cutover
   and add the forward migration that runs it. For every active non-HR organizer/co-organizer
   template: remove any Proponent step, rewiring its dependents to its prerequisites; ensure
   exactly one required Organization Head step, reusing an existing one, with no prerequisites and
   no list; make every other root step depend on it, so all other steps do transitively. The
   default template also gets the 2A lists. Copy and switch applicability rules together. Skip
   participant templates. Keep the Custodian graph valid, be idempotent, and leave published
   versions and existing runs untouched. Update the default template code, form presets, and
   `DemoScenarioSeeder` to match.
2. **Publish guard** (`ProposalProcessTemplateManagementService`). Reject an organizer template
   with a Proponent step, or without exactly one required, listless, prerequisite-free
   Organization Head step that every other step transitively depends on. Remove Proponent from the
   reviewer select for organizer templates. Publishing deactivates active rules of earlier
   published versions of the same template in the same transaction, and is refused if no active
   default organizer route would remain. Reactivation or retirement must not revive them.
3. **Submission** (`ProposalWorkflowService::createRunFromTemplate`). Decide from `$actor`:
   - organization type outside `society`, `usg`, `lsg`, `non_academic_org`: system Not Required
     through the 2A mechanism;
   - no verified President: `WorkflowAssignmentResolutionException`, proposal stays draft;
   - `$actor` is the verified President: system Not Required;
   - otherwise: task assigned to the President.

   An applicable type must never bind to a template without an Organization Head step; fail
   closed through the existing configuration error path.
   Assignment notifications go out only when a task is available, so no other reviewer is told
   about the proposal before the President approves.
4. **Evidence.** Store the reason (`submitted_by_organization_head` or
   `organization_type_excluded`), submitter, and time in task metadata and the Approval Trail.
   Generalize `recordSystemNotRequired`. Humans cannot choose Not Required for this step.
5. **Resubmission** (`reopenReturnedTasksForResubmission`, including the no-cycle legacy path).
   Re-evaluate with the current actor and re-resolve the President live. For a non-President
   submitter the task is required again and every other open or reopened review waits for it. For a President submitter it
   becomes Not Required. Venue amendments leave the task untouched. Pre-cutover runs without the
   step are unchanged; pre-cutover runs with one keep their assignee.
6. **Permit gate** (`EventPermitService::assertDigitalPermitGateSatisfied`). Accept a system Not
   Required only after re-deriving it: the bound step's list excludes the snapshotted type, or the
   recorded submitter was the President at submission. Keep that evidence per endorsement, apart
   from the organizer scope's `submitted_by`, which a venue amendment overwrites, and keep it valid
   if the President is replaced later. Do not trust task metadata alone and do not
   set `allow_not_required`. Keep the stricter Custodian rule.
7. **Proponent.** For the four applicable types, the Proponent of a new organizer draft is the
   verified Secretary or President who starts it, and does not change when the other officer edits
   or submits. If an admin holding neither office starts it, keep the existing Secretary-then-
   President default. Derive proponent name, email, and position (from the roster office) on the
   server for Web, Livewire, and API drafts and show them read-only; ignore client values. Contact
   number stays editable. `prepared_by_user_id` is the account that started the draft: stop
   `EventProposalDraftService` overwriting it with `proponent_user_id`. The submitter stays the
   submit actor. Show Proponent and Submitted by separately on review and permit views. Existing
   drafts, events, and permits keep their stored values. Other organization types and participant
   packets keep current behavior.
8. **UI.** Route preview, checklist, and review screens share the submission rule; the preview
   reflects the viewer. Submit label: "Submit to President" when the President must endorse,
   otherwise "Submit proposal". Not Required text: "Endorsed by President's submission" or
   "Not part of this organization's route". Reuse
   existing components; no redesign. Web, Livewire, and API submissions behave identically.

## Acceptance tests

Phase 2A:

- The default template binds, without a custom template, for a USG with no department or college,
  an LSG with no department, and each other organizer type, producing exactly the table's steps.
- A USG proposal runs from submission to an issued permit.
- A society with no Chair is blocked and OSA is alerted.
- Changing an organization's type after binding does not change its run or its resubmission.
- A forged excluded-step Not Required does not pass the permit gate.
- Publishing fails for: an unsupported role, a missing Custodian or OSA gate, a list on OSA or
  Custodian, and a broken order. A template built through the form publishes and binds.
- Editing and saving a draft preserves unedited condition keys.
- The route preview matches the bound run for every organizer type.

Phases 1 and 2B:

- Secretary submits: only the President task is available and notified, on the default template and
  on a custom template with parallel reviews; the President approves and the next reviews open.
- The President requests revision or rejects: no other reviewer ever saw an actionable task.
- President-approved, then replaced, then a Secretary venue amendment: the permit is reissued.
- President-submitted, then a Secretary venue amendment: the permit is reissued.
- Publishing a revision deactivates the older version; retiring the revision does not revive it.
- President submits: Organization Head Not Required with trail, Adviser available.
- President starts a draft, Secretary submits: President task required. Reverse: Not Required.
- President submits, revision requested, Secretary resubmits: President task required.
- The officer who starts the draft is the Proponent and stays so when the other officer edits or
  submits. Client-sent proponent identity is ignored.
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

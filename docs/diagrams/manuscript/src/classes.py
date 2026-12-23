"""UML class diagrams. Classes sit on a 3-column grid; relations join neighbours,
so no line passes through a class. kind: assoc, comp, dep, impl."""
from common import *

FS, LH, W = 6.7, 8.4, 417


def draw(name, grid, rels, cw=117, vgap=27, m=1):
    s = Svg()
    gut = (W - 2 * m - 3 * cw) / 2
    B, y = {}, 2
    for row in grid:
        mh = 0
        for ci, cl in enumerate(row):
            if not cl:
                continue
            nm, st, at, op = cl
            hh = 22 if st else 13.5
            h = hh + (LH * len(at) + 4 if at else 0) + (LH * len(op) + 4 if op else 0)
            x = m + ci * (cw + gut)
            B[nm] = (x, y, h, ci)
            s.rect(x, y, cw, h, sw=.9)
            s.rect(x, y, cw, hh, fill="#e3e3e3", sw=.9)
            if st:
                s.text(x + cw / 2, y + 8, f"«{st}»", 6.2, anchor="middle", italic=True)
            s.text(x + cw / 2, y + hh - 4, nm, min(7.8, 7.8 * (cw - 5) / tw(nm, 7.8, True)), True, "middle", italic=st == "interface")
            yy = y + hh
            for k, part in enumerate((at, op)):
                if part:
                    if k and at:
                        s.line([(x, yy), (x + cw, yy)], .6)
                    for l in part:
                        yy += LH
                        s.text(x + 3, yy, "+ " + l, min(FS, FS * (cw - 6) / tw("+ " + l, FS)))
                    yy += 4
            mh = max(mh, h)
        y += mh + vgap
    for r in rels:
        a, b, kind = r[:3]
        o = r[3] if len(r) > 3 else {}
        ax, ay, ah, ac = B[a]
        bx, by, bh, bc = B[b]
        lo, hi = max(ay, by), min(ay + ah, by + bh)
        if abs(ac - bc) == 1 and lo < hi - 4:
            yy = lo + o.get("y", (hi - lo) / 2)
            pts = [(ax + cw, yy), (bx, yy)] if bc > ac else [(ax, yy), (bx + cw, yy)]
        elif ac == bc:
            x = ax + cw / 2 + o.get("x", 0)
            pts = [(x, ay + ah), (x, by)] if by > ay else [(x, ay), (x, by + bh)]
        else:
            x1, x2 = ax + cw / 2 + o.get("x", 0), bx + cw / 2 + o.get("x2", 0)
            up = by < ay
            y1, y2 = (ay, by + bh) if up else (ay + ah, by)
            mid = (ay - o.get("mid", 13)) if up else (by - o.get("mid", 13))
            pts = [(x1, y1), (x1, mid), (x2, mid), (x2, y2)]
        s.line(pts, dash="3 2" if kind in ("dep", "impl") else "", end={"dep": "open", "impl": "tri"}.get(kind, ""), start="dia" if kind == "comp" else "")

        def lab(p, q, t, off, n):
            if not t:
                return
            if abs(p[0] - q[0]) < .5:
                down = q[1] > p[1]
                s.text(p[0] + 2.5, p[1] + (off if down else -off + 4.5), t, 6.2)
            else:
                right = q[0] > p[0]
                s.text(p[0] + (n if right else -n), p[1] - 2.8, t, 6.2, anchor="start" if right else "end")
        lab(pts[0], pts[1], o.get("ma"), 14 if kind == "comp" else 7.5, 8 if kind == "comp" else 2.5)
        lab(pts[-1], pts[-2], o.get("mb"), 7.5, 1.5)
    s.save("class-" + name, W, y - vgap + 2)


def c(n, at=(), op=(), st=""):
    return (n, st, at, op)


def sv(n, *op, st="service"):
    return (n, st, (), op)


def mm(a="1", b="0..*", **k):
    return dict(ma=a, mb=b, **k)


draw("01-institution", [
    [c("University", ["name: string", "domain: string"]), c("College", ["name: string", "code: string"]), c("Department", ["name: string", "code: string", "status: string"])],
    [c("VenueBuilding", ["name: string", "campus_location: string", "managing_office: string", "is_active: boolean"], ["displayName(): string"]),
     c("Organization", ["name: string", "acronym: string", "type: string", "status: string"], ["resolvedCollege(): College"]),
     c("Program", ["name: string", "code: string", "status: string"])],
    [c("Venue", ["name: string", "normalized_name: string", "is_active: boolean"], ["label(): string"]), None, None],
    [c("OrganizationMembership", ["membership_type: string", "status: string", "year_level: string", "verified_at: datetime"]),
     c("User", ["name: string", "email: string", "google_sub: string", "user_type: string", "student_id_number: string", "qr_code_value: string", "year_level: string"]),
     c("SchoolYear", ["label: string", "starts_on: date", "ends_on: date", "status: string", "transition_ends_at: datetime"], ["active(): SchoolYear", "isTransitionOpen(): boolean"])],
    [sv("StudentProfileService", "update(user, data)"),
     c("AdminAssignment", ["role_name: string", "position_title: string", "status: string", "source_type: string", "term_start: date", "term_end: date"], ["scopeCurrentlyEffective()"]),
     sv("SchoolYearLifecycleService", "create()", "activate()", "openTransition()", "closeTransition()")],
    [c("AdminScope", ["roleName: string", "schoolYearId: string"], ["isSuperAdmin(): boolean", "canAccessOrganization()", "canAccessDepartment()", "canAccessEvent(): boolean"]),
     sv("AdminScopeService", "forUser(): AdminScope", "availableAssignmentsFor()", "requiresSelection(): boolean"),
     sv("AdminAssignmentService", "createAssignment()", "revokeAssignment()", "expireAssignment()", "syncUserProjection()")],
], [
    ("University", "College", "comp", mm()),
    ("College", "Department", "comp", mm(y=12)),
    ("College", "Organization", "assoc", mm("0..1", "0..*")),
    ("College", "VenueBuilding", "assoc", mm("0..1", "0..*", x=-40)),
    ("VenueBuilding", "Venue", "assoc", mm()),
    ("Department", "Program", "comp", mm(x=25)),
    ("Department", "Organization", "assoc", mm("0..1", "0..*", x=-30, x2=40)),
    ("Organization", "Program", "assoc", mm("0..*", "0..*")),
    ("Organization", "User", "assoc", mm("0..1", "0..*")),
    ("Organization", "OrganizationMembership", "assoc", mm("1", "0..*", x=-40)),
    ("User", "OrganizationMembership", "assoc", mm()),
    ("User", "AdminAssignment", "assoc", mm()),
    ("SchoolYear", "AdminAssignment", "assoc", mm("0..1", "0..*", x=-30, x2=40)),
    ("StudentProfileService", "User", "dep", dict(x2=-35)),
    ("SchoolYearLifecycleService", "SchoolYear", "dep", dict(x=20)),
    ("AdminScopeService", "AdminAssignment", "dep"),
    ("AdminScopeService", "AdminScope", "dep"),
    ("AdminAssignmentService", "AdminAssignment", "dep", dict(x2=35)),
])

draw("02-officer-governance", [
    [c("Organization", ["name: string", "type: string", "status: string"]), c("SchoolYear", ["label: string", "status: string"], ["isTransitionOpen(): boolean"]), c("User", ["name: string", "email: string"])],
    [c("OrganizationOfficerRoster", ["status: string", "attestation_text: text", "evidence_file_path: string", "submitted_at: datetime", "verified_at: datetime"], ["president()", "secretary()", "adviser()", "isEditable(): boolean", "isVerified(): boolean"]),
     c("OrganizationOfficer", ["position_key: string", "position_title: string", "status: string", "effective_start: datetime", "effective_end: datetime"], ["isPresident(): boolean", "isSecretary(): boolean", "isAdviser(): boolean"]),
     c("OfficerChangeRequest", ["request_type: string", "position_key: string", "status: string", "reason: text", "decided_at: datetime", "decision_remarks: text"], ["isPending(): boolean", "isApproved(): boolean", "isRejected(): boolean"])],
    [sv("OfficerRosterService", "saveDraft()", "submit()", "verifyRoster()", "requestChanges()", "createChangeRequest()", "approveChangeRequest()", "rejectChangeRequest()"),
     sv("OfficerAuthorityProjectionService", "synchronize()"),
     c("AdminAssignment", ["role_name: string", "status: string", "source_type: string", "source_id: uuid"])],
    [sv("OfficerRosterApplicationManager", st="manager"), sv("OfficerRosterVerificationManager", st="manager"), sv("OfficerChangeRequestManager", st="manager")],
    [None, sv("OfficerRosterAuthorization", st="policy"), None],
    [c("OsaAuthorityOverride", ["action: string", "status: string", "role_name: string", "reason: text", "starts_at: datetime", "expires_at: datetime"]), sv("OsaAuthorityOverrideService", "execute()"), sv("AdminAssignmentService", "createAssignment()", "revokeAssignment()", "syncUserProjection()")],
], [
    ("Organization", "OrganizationOfficerRoster", "assoc", mm()),
    ("SchoolYear", "OrganizationOfficerRoster", "assoc", mm(x=-35, x2=35)),
    ("User", "OrganizationOfficer", "assoc", mm(x=-35, x2=35)),
    ("User", "OfficerChangeRequest", "assoc", mm(x=15)),
    ("OrganizationOfficerRoster", "OrganizationOfficer", "comp", mm()),
    ("OrganizationOfficer", "OfficerChangeRequest", "assoc", mm("0..1", "0..*", y=40)),
    ("OfficerRosterService", "OrganizationOfficerRoster", "dep"),
    ("OfficerAuthorityProjectionService", "OrganizationOfficer", "dep"),
    ("OfficerAuthorityProjectionService", "AdminAssignment", "dep"),
    ("OfficerRosterService", "OfficerRosterApplicationManager", "dep"),
    ("OfficerRosterService", "OfficerRosterVerificationManager", "dep", dict(x=40)),
    ("OfficerRosterService", "OfficerChangeRequestManager", "dep", dict(x=40)),
    ("OfficerRosterApplicationManager", "OfficerRosterAuthorization", "dep", dict(x2=-40)),
    ("OfficerRosterVerificationManager", "OfficerRosterAuthorization", "dep"),
    ("OfficerChangeRequestManager", "OfficerRosterAuthorization", "dep", dict(x2=40)),
    ("OsaAuthorityOverrideService", "OsaAuthorityOverride", "dep", dict(y=12)),
    ("OsaAuthorityOverrideService", "AdminAssignmentService", "dep", dict(y=12)),
])

draw("03-proposal-preparation", [
    [c("Organization", ["name: string", "type: string"]), c("SchoolYear", ["label: string", "status: string"]), c("Venue", ["name: string", "is_active: boolean"])],
    [c("EventDay", ["day_number: integer", "date: date", "start_time: time", "end_time: time"]),
     c("Event", ["title: string", "status: string", "lifecycle_phase: string", "event_domain: string", "start_date: datetime", "end_date: datetime", "location_type: string", "permit_version: integer", "governance_snapshots: json"], ["requiresVenueConfirmation(): boolean", "lateCutoffMinutesFor(): integer", "usesRosterProponent(): boolean"]),
     c("CanonicalPpaPacket", ["activity_role: string", "title: string", "rationale: text", "general_objective: text", "methodology: text", "program_activities: json", "budget_breakdown: json", "venue_confirmation_date: date"], ["isOrganizer(): boolean", "isParticipant(): boolean"])],
    [c("EventDaySession", ["session_number: integer", "name: string", "start_time: time", "end_time: time", "required_for_attendance: boolean"]),
     c("EventParticipationScope", ["participation_role: string", "participant_type: string", "ppa_required: boolean", "ppa_status: string", "capture_mode: string", "status: string"], ["isOrganizer(): boolean", "isParticipant(): boolean", "isApprovedForRuntime(): boolean"]),
     c("CanonicalPpaAttachment", ["attachment_type: string", "path: string", "original_name: string", "mime_type: string", "size_bytes: integer"])],
    [sv("OrganizerProposalDraftService", "start()", "save()", "view()"), sv("ParticipationScopeService", "ensureOrganizerScope()", "createParticipantScopes()", "runtimeGuard()", "canManageScope()", "audienceQuery()"),
     sv("ParticipantPpaPacketService", "getOrCreatePacket()", "saveDraft()", "submitPacket()")],
    [sv("ProposalGovernanceService", "resolveActiveSchoolYear()", "resolveProponent()", "resolveOrganizationHead()", "resolveDepartmentChairperson()", "resolveCollegeDean()"), None, sv("EventProposalSubmissionGuard", "missingRequirements()", "readiness()", "assertSubmittable()", "assertParticipantSubmittable()")],
], [
    ("Organization", "Event", "assoc", mm(x2=-40)),
    ("SchoolYear", "Event", "assoc", mm("0..1", "0..*")),
    ("Venue", "Event", "assoc", mm("0..1", "0..*", x=-25, x2=40)),
    ("Venue", "CanonicalPpaPacket", "assoc", mm("0..1", "0..*", x=15)),
    ("Event", "EventDay", "comp", mm("1", "0..*", y=25)),
    ("Event", "CanonicalPpaPacket", "comp", mm("1", "0..*")),
    ("EventDay", "EventDaySession", "comp", mm()),
    ("Event", "EventParticipationScope", "comp", mm()),
    ("EventParticipationScope", "CanonicalPpaPacket", "assoc", mm("0..1", "0..1", x=40, x2=-40)),
    ("CanonicalPpaPacket", "CanonicalPpaAttachment", "comp", mm(x=20)),
    ("ParticipationScopeService", "EventParticipationScope", "dep"),
    ("ParticipantPpaPacketService", "EventParticipationScope", "dep", dict(x=-30, x2=40)),
    ("ParticipantPpaPacketService", "EventProposalSubmissionGuard", "dep"),
    ("OrganizerProposalDraftService", "ProposalGovernanceService", "dep"),
])

draw("04-workflow-template", [
    [c("ProposalProcessTemplate", ["name: string", "description: text", "status: string"]), c("ProposalProcessTemplateVersion", ["version_number: integer", "status: string", "summary: text", "published_at: datetime", "retired_at: datetime"]),
     c("ProposalTemplateApplicabilityRule", ["priority: integer", "organizer_role: string", "organization_type: string", "event_domain: string", "location_type: string", "is_default: boolean", "effective_start: date", "effective_end: date"])],
    [c("ProposalProcessStepDependency", ["step_id: uuid", "prerequisite_step_id: uuid"]),
     c("ProposalProcessStep", ["step_key: string", "title: string", "step_type: string", "phase: string", "display_order: integer", "is_required: boolean", "is_gate: boolean", "condition_config: json"], ["excludesOrganizationType(): boolean", "requiresOrganizationEndorsement()"]),
     sv("ProposalProcessTemplateManagementService", "create()", "updateDraft()", "previewRoute()", "publish()", "retire()", "createDraftFrom()")],
    [sv("ProposalWorkflowAssignmentResolver", "resolve()", "normalizeRoleKey()"),
     sv("ProposalWorkflowService", "resolveApplicableTemplateVersion()", "previewOrganizerRoute()", "bindFirstSubmission()", "bindParticipantSubmission()"),
     c("ProposalWorkflowRun", ["status: string", "started_at: datetime", "completed_at: datetime"])],
], [
    ("ProposalProcessTemplate", "ProposalProcessTemplateVersion", "comp", mm(y=26)),
    ("ProposalProcessTemplateVersion", "ProposalTemplateApplicabilityRule", "comp", mm(y=26)),
    ("ProposalProcessTemplateVersion", "ProposalProcessStep", "comp", mm()),
    ("ProposalProcessStep", "ProposalProcessStepDependency", "comp", mm("1", "0..*", y=18)),
    ("ProposalProcessTemplateManagementService", "ProposalTemplateApplicabilityRule", "dep"),
    ("ProposalProcessTemplateManagementService", "ProposalProcessStep", "dep"),
    ("ProposalWorkflowService", "ProposalProcessStep", "dep"),
    ("ProposalWorkflowService", "ProposalWorkflowAssignmentResolver", "dep"),
    ("ProposalWorkflowService", "ProposalWorkflowRun", "dep"),
])

draw("05-workflow-execution", [
    [c("Event", ["title: string", "status: string"]), c("ProposalWorkflowRun", ["status: string", "started_at: datetime", "submitted_at: datetime", "completed_at: datetime"], ["organizationEndorsementIsPending()"]), c("ProposalProcessTemplateVersion", ["version_number: integer", "status: string"])],
    [c("ApprovalTrail", ["reference_id: string", "decision: string", "remarks: text", "previous_status: string", "resulting_status: string", "assigned_role: string", "decided_at: datetime"]),
     c("ProposalWorkflowTask", ["step_key: string", "status: string", "assigned_role: string", "assigned_scope: string?", "available_at: datetime", "decision: string", "remarks: text", "decided_at: datetime"], ["satisfiesDependents(): boolean"]),
     c("WorkflowTaskAssignmentHistory", ["former_assignee_id: uuid", "new_assignee_id: uuid", "reason: text", "reassigned_at: datetime"])],
    [c("ProposalRevisionChange", ["change_type: string", "field_key: string", "before_value: json", "after_value: json"]),
     c("ProposalRevisionCycle", ["cycle_number: integer", "status: string", "overall_remarks: text", "baseline: json", "opened_at: datetime", "resubmitted_at: datetime"]),
     c("ProposalRevisionItem", ["target_type: string", "target_key: string", "item_note: text", "status: string", "organizer_response: text", "confirmed_at: datetime"])],
    [sv("ProposalWorkflowService", "bindFirstSubmission()", "bindParticipantSubmission()", "reopenReturnedTasksForResubmission()", "returnVenueDependentTasksForAmendment()"),
     sv("ProposalWorkflowTaskService", "inboxFor()", "decide()", "reassign()", "eligibleReplacements()", "pauseIneligibleCustodianTasks()"),
     c("ProposalRevisionItemTransition", ["status: string", "occurred_at: datetime"])],
    [sv("ProposalWorkflowAssignmentResolver", "resolve()"), sv("ProposalGovernanceService", "activeOfficers()", "resolveOrganizationHead()"), sv("ProposalRevisionTargets", st="support")],
], [
    ("Event", "ProposalWorkflowRun", "comp", mm(y=12)),
    ("ProposalProcessTemplateVersion", "ProposalWorkflowRun", "assoc", mm(y=12)),
    ("ProposalWorkflowRun", "ProposalWorkflowTask", "comp", mm()),
    ("ProposalWorkflowTask", "ApprovalTrail", "assoc", mm("1", "0..*", y=35)),
    ("ProposalWorkflowTask", "WorkflowTaskAssignmentHistory", "comp", mm("1", "0..*")),
    ("ProposalWorkflowRun", "ApprovalTrail", "assoc", mm("1", "0..*", x=-45, x2=30)),
    ("ProposalWorkflowTask", "ProposalRevisionCycle", "assoc", mm("0..1", "0..*")),
    ("ProposalRevisionCycle", "ProposalRevisionItem", "comp", mm()),
    ("ProposalRevisionCycle", "ProposalRevisionChange", "comp", mm()),
    ("ProposalRevisionItem", "ProposalRevisionItemTransition", "comp", mm()),
    ("ProposalWorkflowTaskService", "ProposalRevisionCycle", "dep"),
    ("ProposalWorkflowService", "ProposalRevisionChange", "dep"),
    ("ProposalWorkflowService", "ProposalWorkflowAssignmentResolver", "dep"),
    ("ProposalWorkflowTaskService", "ProposalGovernanceService", "dep"),
    ("ProposalWorkflowTaskService", "ProposalRevisionTargets", "dep", dict(x=40)),
    ("ProposalWorkflowAssignmentResolver", "ProposalGovernanceService", "dep"),
], vgap=24)

draw("06-permit", [
    [c("ProposalWorkflowRun", ["status: string"]), c("Event", ["title: string", "status: string", "permit_version: integer", "pending_venue_amendment_reason: text"], ["requiresVenueConfirmation(): boolean"]), c("Venue", ["name: string", "managing_office: string", "is_active: boolean"])],
    [c("PermitCopyOwner", ["owner_type: string", "owner_name: string", "owner_role: string", "copy_label: string", "assigned_at: datetime"]),
     c("EventPermitVersion", ["version_number: integer", "verification_reference: string", "location_type: string", "approved_at: datetime", "superseded_at: datetime", "amendment_reason: text", "canonical_packet_snapshot: json", "proposal_snapshot: json", "permit_snapshot: json", "evidence_snapshot: json", "approval_metadata_snapshot: json"]),
     c("ParticipantPermitVersion", ["version_number: integer", "verification_reference: string", "participant_snapshot: json", "approved_at: datetime", "superseded_at: datetime", "amendment_reason: text"])],
    [sv("EventProposalSubmissionGuard", "readiness()", "assertSubmittable()"), sv("EventPermitService", "submit()", "issueIfCompletedOrganizerOsaPermitGateDecision()", "beginVenueAmendment()"), sv("ParticipantPermitService", "issue()", "issueForEvent()", "supersedeForEvent()")],
    [sv("ProposalWorkflowService", "bindFirstSubmission()", "reopenReturnedTasksForResubmission()", "returnVenueDependentTasksForAmendment()"), sv("ScannerSessionService", "revoke()"), sv("ParticipationScopeService", "ensureOrganizerScope()")],
], [
    ("Event", "ProposalWorkflowRun", "comp", mm(y=12)),
    ("Venue", "Event", "assoc", mm("0..1", "0..*", y=22)),
    ("Event", "EventPermitVersion", "comp", mm()),
    ("EventPermitVersion", "PermitCopyOwner", "comp", mm()),
    ("EventPermitVersion", "ParticipantPermitVersion", "assoc", mm("1", "0..*", y=30)),
    ("EventPermitService", "EventPermitVersion", "dep"),
    ("EventPermitService", "EventProposalSubmissionGuard", "dep"),
    ("EventPermitService", "ParticipantPermitService", "dep"),
    ("ParticipantPermitService", "ParticipantPermitVersion", "dep"),
    ("EventPermitService", "ScannerSessionService", "dep"),
    ("EventPermitService", "ProposalWorkflowService", "dep", dict(x=-35)),
    ("EventPermitService", "ParticipationScopeService", "dep", dict(x=35)),
])

draw("07-scanner", [
    [c("Event", ["title: string", "lifecycle_phase: string"]), c("EventParticipationScope", ["participation_role: string", "ppa_status: string", "status: string"], ["isApprovedForRuntime(): boolean"]), c("User", ["name: string", "email: string"])],
    [c("EventDaySession", ["name: string", "start_time: time", "end_time: time"]),
     c("EventScannerAssignment", ["status: string", "max_devices: integer", "expires_at: datetime", "closure_kind: string", "routine_closed_at: datetime", "revocation_reason: text"], ["isActive(): boolean", "isActiveForSync(): boolean", "markRevoked()", "markExpired()"]),
     sv("ScannerAssignmentService", "eligibleUsers()", "assign()", "revoke()", "closeRoutine()")],
    [c("RawScan", ["qr_code_value: string", "scan_type: string", "scanned_at: datetime", "manual_entry: boolean", "dedup_key: string", "elapsed_ms_since_anchor: bigint", "server_received_at: datetime", "processed_at: datetime", "rejection_reason: string"]),
     c("ScannerSession", ["device_id: string", "status: string", "issued_at: datetime", "expires_at: datetime", "last_seen_at: datetime", "closure_kind: string", "routine_closed_at: datetime"], ["allowsRoutineUpload(): boolean"]),
     sv("ScannerSessionService", "createSession()", "issueTimeAnchor()", "validateRequest()", "validateScanTimestamp()", "revoke()", "closeRoutine()", "reportDeviceLoss()")],
    [c("ResolveAttendanceJob", (), ["handle()", "failed()"], "job"), sv("QueueOutboxService", "recordAttendanceResolution()", "dispatch()", "dispatchPending()"), sv("AttendanceSyncController", "hydrate()", "sync()", st="controller")],
    [c("AttendanceRecord", ["time_in: datetime", "time_out: datetime", "society_status: string", "left_early: boolean", "completion_status: string"]), c("PendingStudentLink", ["qr_code_value: string", "status: string", "notes: text", "resolved_at: datetime", "flagged_at: datetime"]), sv("AttendanceSyncPersistenceService", "persist()", "persistWithResolutionOutbox()")],
], [
    ("Event", "EventParticipationScope", "comp", mm(y=12)),
    ("EventParticipationScope", "EventScannerAssignment", "assoc", mm("0..1", "0..*")),
    ("User", "EventScannerAssignment", "assoc", mm(x=-35, x2=40)),
    ("ScannerAssignmentService", "EventScannerAssignment", "dep"),
    ("EventScannerAssignment", "ScannerSession", "assoc", mm("0..1", "0..*")),
    ("EventDaySession", "RawScan", "assoc", mm("0..1", "0..*")),
    ("ScannerSession", "RawScan", "assoc", mm("0..1", "0..*")),
    ("ScannerAssignmentService", "ScannerSessionService", "dep"),
    ("ScannerSessionService", "ScannerSession", "dep"),
    ("AttendanceSyncController", "ScannerSessionService", "dep"),
    ("AttendanceSyncController", "AttendanceSyncPersistenceService", "dep"),
    ("AttendanceSyncPersistenceService", "PendingStudentLink", "dep", dict(y=32)),
    ("AttendanceSyncPersistenceService", "QueueOutboxService", "dep", dict(x=-35, x2=35)),
    ("QueueOutboxService", "ResolveAttendanceJob", "dep"),
    ("ResolveAttendanceJob", "RawScan", "dep"),
    ("ResolveAttendanceJob", "AttendanceRecord", "dep"),
], vgap=24)

draw("08-evaluation-analytics", [
    [c("EvaluationFormVersion", ["title: string", "questions: json", "locked_at: datetime"]), c("Event", ["title: string", "status: string", "lifecycle_phase: string"]), c("AttendanceRecord", ["time_in: datetime", "time_out: datetime", "society_status: string", "left_early: boolean", "completion_status: string"])],
    [sv("EventEvaluationForm", "proposedQuestions()", "questionsForEvent()", "lockForSubmission()", "hasLockedForm(): boolean", st="support"),
     c("Evaluation", ["section_scores: json", "text_answers: json", "open_comment: text", "submitted_at: datetime"]),
     c("User", ["name: string", "student_id_number: string"])],
    [sv("EvaluationQuestions", "normalize()", "isRequired(): boolean", "hasLikert(): boolean", st="support"),
     sv("PortalController", "evaluation()", "submitEvaluation()", st="controller"),
     sv("EvaluationEligibility", "attendees(event)", "submissions(event)", st="support")],
    [sv("EvaluationAnswers", st="support"),
     sv("EvaluationWindow", "closesAt(): datetime", "isOpen(): boolean", "isClosed(): boolean", st="support"), sv("EventEvaluationExport", "sheets()", st="export")],
    [sv("EventAnalyticsController", st="controller"), sv("EventReportAccess", "authorize(event, user)", "canViewHistory(event, user)", "isAdviserViewer(event, user)", st="support"), sv("EventExportController", st="controller")],
    [sv("EventAnalyticsService", "summary()", "participantRows()", "commentsForEvent()", "textAnswersForEvent()"), sv("EventAttendanceExport", "sheets()", st="export"), sv("EventExportData", "build(event, user)", "filename()", st="support")],
    [sv("OrganizationAnalyticsService", "resolveSchoolYear()", "organizationMetrics()", "programMetrics()"), sv("AnalyticsOverviewController", "index()", st="controller"), None],
], [
    ("Event", "EvaluationFormVersion", "comp", mm("1", "0..*", y=12)),
    ("Event", "AttendanceRecord", "comp", mm("1", "0..*", y=12)),
    ("Event", "Evaluation", "comp", mm()),
    ("EvaluationFormVersion", "Evaluation", "assoc", mm("0..1", "0..*", x=35, x2=-40)),
    ("User", "AttendanceRecord", "assoc", mm()),
    ("User", "Evaluation", "assoc", mm(y=12)),
    ("EventEvaluationForm", "EvaluationFormVersion", "dep", dict(x=-20)),
    ("EventEvaluationForm", "EvaluationQuestions", "dep"),
    ("PortalController", "Evaluation", "dep"),
    ("PortalController", "EvaluationEligibility", "dep", dict(y=14)),
    ("PortalController", "EvaluationWindow", "dep"),
    ("PortalController", "EvaluationAnswers", "dep", dict(x=-40)),
    ("EventAnalyticsController", "EventAnalyticsService", "dep"),
    ("AnalyticsOverviewController", "OrganizationAnalyticsService", "dep"),
    ("EventAnalyticsController", "EventReportAccess", "dep", dict(y=12)),
    ("EventExportController", "EventReportAccess", "dep", dict(y=12)),
    ("EventExportController", "EventExportData", "dep"),
    ("EventExportController", "EventEvaluationExport", "dep"),
    ("EventExportController", "EventAttendanceExport", "dep", dict(x=-40, x2=40)),
], vgap=22)

draw("09-notification", [
    [c("User", ["name: string", "email: string"]), c("EmailDelivery", ["category: string", "delivery_key: string", "subject: string", "body: text", "action_url: string", "status: string", "attempts: integer", "available_at: datetime", "sent_at: datetime", "last_error: text"]), c("Event", ["title: string", "status: string"])],
    [sv("EventNotificationService", "notifyWorkflowTaskResubmitted()", "notifyParticipantScopeSubmitted()", "notifyParticipantScopeReviewed()", "sendParticipantScopeReminders()"), sv("EmailDeliveryService", "enqueueWorkflow()", "enqueueEvaluation()", "enqueueOpenEvaluations()", "dispatchPending()"), c("DispatchEmails", (), ["handle()"], "job")],
    [sv("AdminScopeService", "forUser()"), c("EventiaNotificationMail", (), (), "mailable"), c("EventWorkflowNotification", (), ["via()", "toDatabase()"], "notification")],
], [
    ("User", "EmailDelivery", "assoc", mm(y=12)),
    ("Event", "EmailDelivery", "assoc", mm("0..1", "0..*", y=12)),
    ("EventNotificationService", "User", "dep"),
    ("EventNotificationService", "EmailDeliveryService", "dep"),
    ("EmailDeliveryService", "EmailDelivery", "dep"),
    ("DispatchEmails", "EmailDeliveryService", "dep"),
    ("EventNotificationService", "AdminScopeService", "dep"),
    ("EmailDeliveryService", "EventiaNotificationMail", "dep"),
    ("EventNotificationService", "EventWorkflowNotification", "dep", dict(x=45)),
])

draw("10-mobile", [
    [sv("GoogleAuthGateway", "initialize()", "authenticate()", "signOut()", st="interface"), c("AuthController", (), ["initialize()", "signInWithGoogle()", "refreshAssignments()", "activateAssignment()", "signOut()"], "controller"), sv("AuthRemoteApi", "loginWithGoogle()", "assignments()", "activateAssignment()", "logout()", st="interface")],
    [sv("GoogleSignInGateway", st="adapter"), c("ScannerAssignment", st="entity"), sv("AuthApiClient", st="adapter")],
    [c("RosterStudent", ["studentId: String", "qrCodeValue: String", "name: String", "programCode: String", "studentIdNumber: String"], st="entity"), c("ScannerSession", ["token: String", "eventId: String", "assignmentId: String", "eventParticipationScopeId: String", "eventDays: List"], st="entity"), c("OfflineScan", ["qrCodeValue: String", "scanType: ScanType", "scannedAt: DateTime", "timeAnchorId: String?", "elapsedMsSinceAnchor: int?", "deviceId: String", "manualEntry: bool", "dedupKey: String", "syncStatus: ScanSyncStatus", "failureReason: String?", "retryCount: int"], st="entity")],
    [sv("ScannerLocalStore", "replaceRoster()", "findStudentByQr()", "insertScan()", "unsyncedScans()", "markSyncing()", "markSynced()", "markFailed()", "resetFailedToPending()", st="interface"), c("ScannerController", ["scanType: ScanType", "syncing: bool"], ["activateSession()", "restoreCachedSession()", "hydrateRoster()", "recordQr()", "syncPending()", "canCaptureScans: bool"], "controller"), sv("ScannerRemoteApi", "validateSession()", "hydrateRoster()", "syncScans()", st="interface")],
    [sv("ScannerLocalDatabase", st="adapter"), sv("NetworkStatusChecker", "checkConnectivity()", st="interface"), sv("ScannerApiClient", st="adapter")],
    [None, sv("ConnectivityStatusChecker", st="adapter"), None],
], [
    ("AuthController", "GoogleAuthGateway", "dep"),
    ("AuthController", "AuthRemoteApi", "dep"),
    ("GoogleSignInGateway", "GoogleAuthGateway", "impl"),
    ("AuthApiClient", "AuthRemoteApi", "impl"),
    ("AuthController", "ScannerAssignment", "assoc", mm("1", "0..*")),
    ("ScannerController", "ScannerSession", "assoc", mm("1", "0..1")),
    ("ScannerController", "ScannerLocalStore", "dep"),
    ("ScannerController", "ScannerRemoteApi", "dep", dict(y=30)),
    ("ScannerLocalStore", "RosterStudent", "dep"),
    ("ScannerController", "OfflineScan", "dep", dict(x=40, x2=-30)),
    ("ScannerController", "NetworkStatusChecker", "dep"),
    ("ScannerLocalDatabase", "ScannerLocalStore", "impl"),
    ("ScannerApiClient", "ScannerRemoteApi", "impl"),
    ("ConnectivityStatusChecker", "NetworkStatusChecker", "impl"),
], vgap=24)

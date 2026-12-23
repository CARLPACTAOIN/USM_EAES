"""Activity diagram definitions (engine in activity.py).
Kinds: s start, e end, a action, t action followed by a final node, d decision."""
from activity import draw

draw("01-sign-in", ["User", "Eventia Web Application", "Google Identity Service"], [
    ("s", 0, 0, "s", ""), ("a1", 0, 1, "a", "Open Eventia and select Google sign-in"), ("a2", 2, 1, "a", "Authenticate the Google account"),
    ("d1", 1, 2, "d", "Authenticated?"), ("x1", 0, 2, "t", "View sign-in error"),
    ("d2", 1, 3, "d", "@usm.edu.ph account?"), ("x2", 0, 3, "t", "View access restriction"),
    ("a3", 1, 4, "a", "Find or create the user and resolve roles"),
    ("d3", 1, 5, "d", "Administrative role?"), ("a4", 0, 5, "t", "Open administrative dashboard"),
    ("d4", 1, 6, "d", "Institutional approver?"), ("a5", 0, 6, "t", "Open Approvals page"),
    ("d5", 1, 7, "d", "Student role?"), ("x3", 0, 7, "t", "Show that no workspace is assigned to the account"),
    ("a6", 0, 8, "t", "Open Student portal"),
], [("s", "a1"), ("a1", "a2"), ("a2", "d1", "", "VH"), ("d1", "x1", "No"), ("d1", "d2", "Yes"), ("d2", "x2", "No"), ("d2", "a3", "Yes"), ("a3", "d3"), ("d3", "a4", "Yes"), ("d3", "d4", "No"), ("d4", "a5", "Yes"), ("d4", "d5", "No"), ("d5", "x3", "No"), ("d5", "a6", "Yes", "VH")])

draw("02-profile-qr", ["Student", "Eventia Student Portal"], [
    ("s", 0, 0, "s", ""), ("a1", 0, 1, "a", "Open the Student portal"), ("d1", 1, 1, "d", "Profile and QR value complete?"),
    ("a0", 1, 6, "t", "Show portal with attendance and evaluations"), ("a2", 0, 2, "a", "Open profile and select year level, college, department, program, and organization"),
    ("a3", 0, 3, "a", "Enter student ID number and register the QR value of the existing physical ID"), ("a4", 1, 3, "a", "Validate fields, hierarchy, and uniqueness"),
    ("d2", 1, 4, "d", "Valid and not already registered?"), ("x", 0, 4, "a", "Review validation errors"), ("a5", 1, 5, "t", "Save profile, QR value, and organization membership"),
], [("s", "a1"), ("a1", "d1"), ("d1", "a0", "Yes", "RT"), ("d1", "a2", "No", "VHV"), ("a2", "a3"), ("a3", "a4"), ("a4", "d2"), ("d2", "x", "No"), ("x", "a2", "", "L"), ("d2", "a5", "Yes")])

draw("03-officer-roster", ["Roster Preparer", "Eventia", "Roster Verifier (Adviser or OSA Admin)"], [
    ("s", 0, 0, "s", ""), ("a1", 0, 1, "a", "Open organization roster for a School Year"), ("d0", 1, 2, "d", "Eligible preparer and open year?"), ("ed", 0, 2, "t", "Access denied"),
    ("a2", 0, 3, "a", "Encode officers, positions, attestation, and evidence"),
    ("a3", 0, 4, "a", "Submit roster"), ("d1", 1, 4, "d", "Roster complete?"), ("x1", 1, 5, "a", "Show missing requirements"),
    ("a4", 1, 6, "a", "Mark roster submitted"), ("a5", 2, 6, "a", "Review officers and evidence"),
    ("d2", 2, 7, "d", "Acceptable?"), ("a6", 1, 7, "a", "Record required remarks and return roster for changes"),
    ("a7", 2, 8, "a", "Verify roster"), ("a8", 1, 8, "a", "Supersede the previous roster and expire its officers"),
    ("a9", 1, 9, "t", "Activate officers and project dashboard authority"),
], [("s", "a1"), ("a1", "d0", "", "HV"), ("d0", "ed", "No"), ("d0", "a2", "Yes", "VH"), ("a2", "a3"), ("a3", "d1"), ("d1", "x1", "No"), ("x1", "a2", "", "L:3"), ("d1", "a4", "Yes", "RT"), ("a4", "a5"), ("a5", "d2"), ("d2", "a6", "No"), ("a6", "a2", "", "L:-3"), ("d2", "a7", "Yes"), ("a7", "a8"), ("a8", "a9")])

draw("04-officer-change", ["Authorized Officer", "Eventia", "Roster Verifier (Adviser or OSA Admin)"], [
    ("s", 0, 0, "s", ""), ("a1", 0, 1, "a", "Request an officer change with reason and evidence"), ("d1", 1, 2, "d", "Verified roster and valid request?"), ("ed", 0, 2, "t", "Request denied"),
    ("a2", 1, 3, "a", "Store pending change request"), ("a3", 2, 3, "a", "Review the requested change"), ("d2", 2, 4, "d", "Approve?"),
    ("a4", 1, 4, "t", "Record rejection and remarks; keep current officers"), ("a5", 1, 5, "a", "Record approval and effective dates; preserve officer history"),
    ("a6", 1, 6, "a", "Synchronize authority projection"), ("a7", 0, 6, "t", "View approved change"),
], [("s", "a1"), ("a1", "d1", "", "HV"), ("d1", "ed", "No"), ("d1", "a2", "Yes"), ("a2", "a3"), ("a3", "d2"), ("d2", "a4", "No"), ("d2", "a5", "Yes", "VH"), ("a5", "a6"), ("a6", "a7")])

draw("05-template", ["OSA Admin", "Eventia"], [
    ("s", 0, 0, "s", ""), ("d0", 0, 1, "d", "Retire a version?"), ("r", 1, 1, "a", "Prepare retirement"),
    ("a1", 0, 2, "a", "Create an approval route or copy a published version"), ("b1", 1, 2, "a", "Create draft version"),
    ("a2", 0, 3, "a", "Configure steps, prerequisites, gates, exclusions, and applicability"), ("a3", 1, 3, "a", "Save draft version"),
    ("a4", 0, 4, "a", "Preview route and request publication"), ("d2", 1, 5, "d", "Valid for each organization type?"), ("a5", 0, 5, "a", "Review validation errors"),
    ("a6", 1, 6, "a", "Publish version and deactivate rules it supersedes"), ("d3", 1, 7, "d", "Default organizer route remains?"), ("x", 0, 7, "t", "View error; the change is rolled back"),
    ("a7", 1, 8, "t", "Commit change and audit log; existing runs keep their bound version"),
], [("s", "d0"), ("d0", "r", "Yes"), ("r", "d3", "", "R"), ("d0", "a1", "No"), ("a1", "b1"), ("b1", "a2", "", "VHV"), ("a2", "a3"), ("a3", "a4", "", "VHV"), ("a4", "d2", "", "HV"), ("d2", "a5", "No"), ("a5", "a2", "", "L"), ("d2", "a6", "Yes"), ("a6", "d3"), ("d3", "x", "No"), ("d3", "a7", "Yes")])

draw("06-ppa-submission", ["Organizer Administrator", "Eventia", "Reviewer / OSA Admin"], [
    ("s", 0, 0, "s", ""), ("a1", 0, 1, "a", "Start a proposal in the active organizer scope"), ("d0", 1, 2, "d", "Authorized scope and School Year?"), ("x0", 0, 2, "t", "Creation denied"),
    ("a2", 1, 3, "a", "Create draft event and PPA proposal"), ("a3", 0, 4, "a", "Complete proposal, schedule, location, attachments, and evaluation questions"),
    ("a4", 0, 5, "a", "Save draft and submit when ready"), ("d1", 1, 5, "d", "Submission ready?"), ("x1", 0, 6, "a", "Review the listed missing requirements"),
    ("d2", 1, 7, "d", "Route and assignees resolved?"), ("x2", 2, 7, "t", "Receive alert; submission is rolled back"),
    ("a5", 1, 8, "a", "Lock evaluation form; create one workflow run bound to the published approval route"),
    ("a6", 1, 9, "a", "Where endorsement applies, record it as Approved if the President submitted; otherwise assign it to the President"),
    ("a7", 1, 10, "a", "Create tasks; block tasks whose prerequisites are open"), ("a8", 2, 10, "t", "Receive notification of available task"),
], [("s", "a1"), ("a1", "d0", "", "HV"), ("d0", "x0", "No"), ("d0", "a2", "Yes"), ("a2", "a3", "", "VHV"), ("a3", "a4"), ("a4", "d1"), ("d1", "x1", "No", "VHV:0"), ("x1", "a3", "", "L"), ("d1", "d2", "Yes", "RT"), ("d2", "x2", "No"), ("d2", "a5", "Yes"), ("a5", "a6"), ("a6", "a7"), ("a7", "a8")], gap=13)

draw("07-venue-routing", ["Managed On-Campus Venue", "Off-Campus Venue", "Online Event"], [
    ("s", 1, 0, "s", ""), ("d1", 1, 1, "d", "Location type?"),
    ("a1", 0, 2, "a", "Organizer selects an active managed venue"), ("b1", 1, 2, "a", "Organizer records external office, date, and evidence"), ("c1", 2, 2, "a", "Organizer records platform details"),
    ("a2", 0, 3, "d", "Eligible Venue Custodian?"), ("b2", 1, 3, "d", "Evidence valid?"), ("c2", 2, 3, "d", "Details complete?"),
    ("x1", 0, 4, "t", "Submission blocked"), ("x2", 1, 4, "t", "Submission blocked"), ("x3", 2, 4, "t", "Submission blocked"),
    ("a3", 0, 5, "a", "Eventia creates the assigned venue-use task"), ("b3", 1, 5, "t", "Eventia marks the custodian step Not Required"), ("c3", 2, 5, "t", "Eventia marks the custodian step Not Required"),
    ("a4", 0, 6, "d", "Custodian approves?"), ("a6", 0, 7, "t", "Proposal returned for revision or rejected"),
    ("a5", 0, 8, "t", "Venue-use requirement satisfied"),
], [("s", "d1"), ("d1", "a1", "On-campus", "HV"), ("d1", "b1", "Off-campus"), ("d1", "c1", "Online", "HV"), ("a1", "a2"), ("b1", "b2"), ("c1", "c2"),
    ("a2", "x1", "No"), ("b2", "x2", "No"), ("c2", "x3", "No"), ("a2", "a3", "Yes", "L"), ("b2", "b3", "Yes", "L"), ("c2", "c3", "Yes", "L"),
    ("a3", "a4"), ("a4", "a5", "Yes", "L"), ("a4", "a6", "No")], gap=15)

draw("08-review", ["Assigned Approver", "Eventia", "Organizer Administrator"], [
    ("s", 0, 0, "s", ""), ("a1", 0, 1, "a", "Open assigned approval task"), ("d1", 1, 2, "d", "Assigned, eligible, and available?"), ("x1", 0, 2, "t", "Decision not permitted; state unchanged"),
    ("a2", 0, 3, "a", "Review packet, schedule, evidence, and prior decisions"), ("a3", 0, 4, "a", "Select an allowed decision and enter remarks or revision targets"),
    ("d2", 1, 4, "d", "Required inputs valid?"), ("x2", 1, 5, "a", "Show validation errors"),
    ("a4", 1, 6, "a", "Record task decision, approval trail, and audit log"), ("d3", 1, 7, "d", "Approved or Not Required?"),
    ("d4", 2, 7, "d", "Rejected?"), ("x4", 2, 8, "t", "Receive final rejection of proposal"), ("x5", 2, 9, "t", "Receive revision request and open revision cycle"),
    ("a5", 1, 8, "a", "Confirm revision items and release dependent tasks"), ("d5", 1, 9, "d", "OSA permit gate completed?"),
    ("a6", 0, 9, "t", "Next assigned approver notified"), ("a7", 1, 10, "t", "Continue to permit issuance"),
], [("s", "a1"), ("a1", "d1", "", "HV"), ("d1", "x1", "No"), ("d1", "a2", "Yes", "VH"), ("a2", "a3"), ("a3", "d2"), ("d2", "x2", "No"), ("x2", "a3", "", "HU"), ("d2", "a4", "Yes", "RT"), ("a4", "d3"), ("d3", "d4", "No"), ("d4", "x4", "Yes"), ("d4", "x5", "No", "R"), ("d3", "a5", "Yes"), ("a5", "d5"), ("d5", "a6", "No"), ("d5", "a7", "Yes")], gap=13)

draw("09-revision", ["Organizer Administrator", "Eventia", "Returning Reviewer"], [
    ("s", 2, 0, "s", ""), ("a1", 2, 1, "a", "Request revision with remarks and target items"), ("a2", 1, 1, "a", "Pause active tasks, open a numbered cycle, and keep the baseline"),
    ("a3", 0, 1, "a", "Open revision items"), ("a4", 0, 2, "a", "Edit the packet or evidence and respond to each item"), ("a5", 0, 3, "a", "Resubmit proposal"),
    ("d1", 1, 3, "d", "Packet valid and items addressed?"), ("x1", 1, 4, "a", "List remaining corrections"),
    ("a6", 1, 5, "a", "Record before-and-after changes and item responses"), ("a7", 1, 6, "a", "Reopen returned tasks in the same run; prior decisions stay in the trail"),
    ("a8", 2, 6, "a", "Review corrections"), ("d2", 2, 7, "d", "Corrections accepted?"), ("a9", 1, 8, "a", "Confirm items, close the cycle, and release tasks"), ("a10", 2, 8, "t", "Continue the same workflow run"),
], [("s", "a1"), ("a1", "a2"), ("a2", "a3"), ("a3", "a4"), ("a4", "a5"), ("a5", "d1"), ("d1", "x1", "No"), ("x1", "a4", "", "L"), ("d1", "a6", "Yes", "RT"), ("a6", "a7"), ("a7", "a8"), ("a8", "d2"), ("d2", "a1", "No", "R"), ("d2", "a9", "Yes", "VHV"), ("a9", "a10")])

draw("10-permit", ["OSA Reviewer", "Eventia", "Organizer Administrator"], [
    ("s", 0, 0, "s", ""), ("a1", 0, 1, "a", "Approve the final OSA permit-gate task"), ("a2", 1, 1, "a", "Lock event and reload current workflow state"),
    ("d1", 1, 2, "d", "All required tasks satisfied?"), ("x1", 0, 2, "t", "Permit withheld; pending gates remain"),
    ("d2", 1, 3, "d", "Revision cycle open or submitted?"), ("x2", 0, 3, "t", "Permit withheld"),
    ("d3", 1, 4, "d", "Form locked and proposal still ready?"), ("x3", 0, 4, "t", "Permit withheld"),
    ("a3", 1, 5, "a", "Supersede any earlier permit version"), ("a4", 1, 6, "a", "Create numbered permit version with packet, evidence, and approval snapshots and copy owners"),
    ("a5", 1, 7, "a", "Set the event to approved and scheduled; issue permits of approved participant scopes; notify users"), ("a6", 2, 7, "t", "Open or download the Digital Permit"),
], [("s", "a1"), ("a1", "a2"), ("a2", "d1"), ("d1", "x1", "No"), ("d1", "d2", "Yes"), ("d2", "x2", "Yes"), ("d2", "d3", "No"), ("d3", "x3", "No"), ("d3", "a3", "Yes"), ("a3", "a4"), ("a4", "a5"), ("a5", "a6")])

draw("11-amendment", ["Organizer Administrator", "Eventia", "Venue-Dependent Reviewers"], [
    ("s", 0, 0, "s", ""), ("a1", 0, 1, "a", "Request venue amendment with reason"), ("d1", 1, 2, "d", "Approved, scheduled, and before first event day?"), ("x1", 0, 2, "t", "Amendment denied"),
    ("a2", 1, 3, "a", "Return venue-dependent tasks and supersede the current and linked participant permits"), ("a3", 1, 4, "a", "Revoke scanner sessions and clear venue details and confirmation evidence"),
    ("a4", 0, 5, "a", "Update the venue and resubmit"), ("d2", 1, 5, "d", "Submission ready?"), ("a5", 2, 5, "a", "Review the amended venue"),
    ("x2", 1, 6, "a", "List missing requirements"), ("d3", 2, 6, "d", "All required tasks satisfied?"), ("a6", 1, 7, "t", "Issue the next organizer and participant permit versions; keep earlier versions"), ("x3", 2, 8, "t", "Remain in review, revision, or rejected state"),
], [("s", "a1"), ("a1", "d1", "", "HV"), ("d1", "x1", "No"), ("d1", "a2", "Yes"), ("a2", "a3"), ("a3", "a4", "", "VHV"), ("a4", "d2"), ("d2", "a5", "Yes"), ("d2", "x2", "No"), ("x2", "a4", "", "HU"), ("a5", "d3"), ("d3", "x3", "No", "R"), ("d3", "a6", "Yes", "VHV")])

draw("12-participation", ["Parent Organizer", "Eventia", "Participant Organization Admin", "Reviewer / OSA"], [
    ("s", 0, 0, "s", ""), ("a1", 0, 1, "a", "Invite an organization or audience to the event"), ("d1", 1, 1, "d", "Permitted and not duplicate?"), ("x1", 1, 2, "t", "Invitation rejected"),
    ("a2", 2, 2, "a", "Receive and acknowledge the invitation"), ("d2", 2, 3, "d", "PPA required?"), ("x2", 1, 3, "t", "Scope needs no participant approval"),
    ("a3", 2, 4, "a", "Complete participant PPA; parent details and venue are inherited"), ("a4", 2, 5, "a", "Submit participant PPA"), ("d3", 1, 5, "d", "Ready?"),
    ("a5", 1, 6, "a", "Create or reopen the scope's own workflow run"), ("a6", 3, 6, "a", "Review and decide assigned tasks"), ("d4", 3, 7, "d", "Revision?"),
    ("d5", 3, 8, "d", "Approved?"), ("x5", 2, 8, "t", "Scope rejected; scanning locked"), ("a7", 1, 9, "t", "Approve scope and issue a participant permit linked to the parent permit"),
], [("s", "a1"), ("a1", "d1"), ("d1", "x1", "No"), ("d1", "a2", "Yes", "HV"), ("a2", "d2"), ("d2", "x2", "No"), ("d2", "a3", "Yes"), ("a3", "a4"), ("a4", "d3"), ("d3", "a3", "No", "Ux"), ("d3", "a5", "Yes"), ("a5", "a6"), ("a6", "d4"), ("d4", "a3", "Yes", "R"), ("d4", "d5", "No"), ("d5", "x5", "No"), ("d5", "a7", "Yes", "VH")], gap=14)

draw("13-scanner-assignment", ["Scanner Manager", "Eventia", "Scanner Operator"], [
    ("s", 0, 0, "s", ""), ("a1", 0, 1, "a", "Select event scope and Scanner Operator"), ("d1", 1, 2, "d", "Active authority over the scope?"), ("x1", 0, 2, "t", "Assignment denied"),
    ("d2", 1, 3, "d", "Scope active and approved?"), ("x2", 0, 3, "t", "Assignment locked"), ("d3", 1, 4, "d", "Eligible operator in scope?"), ("x3", 0, 4, "t", "Operator rejected"),
    ("a2", 1, 5, "a", "Create one-device assignment; deny a duplicate"), ("a3", 2, 5, "a", "View assignment in the mobile application"),
    ("d4", 0, 6, "d", "End access before expiry?"), ("x4", 0, 7, "t", "Assignment stays active until expiry"), ("d5", 1, 6, "d", "Security reason?"),
    ("a4", 1, 7, "t", "Routine closure: stop new scans; accept eligible earlier scans from the same device"), ("a5", 1, 8, "t", "Security revocation: server denies activation and every upload"),
], [("s", "a1"), ("a1", "d1", "", "HV"), ("d1", "x1", "No"), ("d1", "d2", "Yes"), ("d2", "x2", "No"), ("d2", "d3", "Yes"), ("d3", "x3", "No"), ("d3", "a2", "Yes"), ("a2", "a3"), ("a3", "d4", "", "VHV"), ("d4", "x4", "No"), ("d4", "d5", "Yes"), ("d5", "a5", "Yes", "R"), ("d5", "a4", "No")])

draw("14-activation", ["Scanner Operator", "Mobile Application", "Eventia Server"], [
    ("s", 0, 0, "s", ""), ("a1", 0, 1, "a", "Sign in with Google and select an assignment"), ("a2", 1, 1, "a", "Send assignment and device identity"),
    ("d1", 2, 2, "d", "Assignment, scope, and event eligible?"), ("x4", 1, 3, "t", "Show device or session conflict"), ("d3", 2, 3, "d", "Closed device or other session?"),
    ("x1", 1, 2, "t", "Show reason; no session created"),
    ("a3", 2, 4, "a", "Create or resume device-bound session and issue time anchor"), ("a4", 1, 4, "a", "Store session securely and request scoped roster"),
    ("a5", 2, 5, "a", "Revalidate and return the minimum roster"), ("a6", 1, 5, "a", "Replace the local SQLite roster"), ("d4", 1, 6, "d", "Saved?"),
    ("x2", 0, 6, "a", "Review error and retry"), ("a7", 0, 7, "t", "Ready for online or offline capture"),
], [("s", "a1"), ("a1", "a2"), ("a2", "d1", "", "HV"), ("d1", "d3", "Yes"), ("d1", "x1", "No"), ("d3", "x4", "Yes"), ("d3", "a3", "No"), ("a3", "a4"), ("a4", "a5", "", "VHV"), ("a5", "a6"), ("a6", "d4"), ("d4", "x2", "No"), ("x2", "a4", "", "L"), ("d4", "a7", "Yes", "VH")])

draw("15-capture", ["Scanner Operator", "Mobile Application", "Local SQLite Database"], [
    ("s", 0, 0, "s", ""), ("a1", 0, 1, "a", "Select Time-In or Time-Out; scan QR or enter ID"), ("d1", 1, 2, "d", "Session validated with trusted time?"), ("x1", 0, 2, "t", "Capture blocked; reconnect and reactivate"),
    ("d2", 1, 3, "d", "Within capture window?"), ("x2", 0, 3, "t", "Capture blocked"), ("d3", 1, 4, "d", "Value readable and valid?"), ("x3", 0, 4, "t", "Correct or scan again"),
    ("a2", 1, 5, "a", "Request local roster match"), ("a3", 2, 5, "a", "Look up identifier in scoped roster"), ("d4", 1, 6, "d", "Repeated within cooldown?"), ("x4", 0, 6, "t", "View duplicate warning"),
    ("a4", 1, 7, "a", "Build scan with stable key and time evidence; mark unlinked values for server lookup"), ("a5", 2, 7, "a", "Insert scan record"), ("d5", 2, 8, "d", "Insert committed?"),
    ("x5", 1, 8, "t", "Show error; do not report as saved"), ("a6", 1, 9, "a", "Show saved or unresolved result; keep pending"), ("a7", 0, 9, "t", "Continue to next attendee"),
], [("s", "a1"), ("a1", "d1", "", "HV"), ("d1", "x1", "No"), ("d1", "d2", "Yes"), ("d2", "x2", "No"), ("d2", "d3", "Yes"), ("d3", "x3", "No"), ("d3", "a2", "Yes"), ("a2", "a3"), ("a3", "d4", "", "VHV"), ("d4", "x4", "Yes"), ("d4", "a4", "No"), ("a4", "a5"), ("a5", "d5"), ("d5", "x5", "No"), ("d5", "a6", "Yes", "VH"), ("a6", "a7")], gap=13)

draw("16-sync", ["Scanner Operator", "Mobile Application", "Eventia Server"], [
    ("s", 0, 0, "s", ""), ("a1", 0, 1, "a", "Start sync or reconnect"), ("d0", 1, 2, "d", "Pending scans exist?"), ("x0", 0, 2, "t", "Nothing to synchronize"),
    ("a2", 1, 3, "a", "Mark a bounded batch as syncing and upload it"), ("d1", 2, 4, "d", "Session, device, and scope valid?"),
    ("x1", 1, 4, "a", "Keep unconfirmed scans as failed with a reason"), ("dx", 0, 4, "d", "Access denied?"), ("x2", 0, 5, "t", "Contact the scoped administrator; saved scans remain"), ("x3", 0, 7, "t", "Temporary failure: retry later; saved scans remain"), ("a3", 2, 5, "a", "Check each scan: key, time evidence, window, and scope"),
    ("a4", 2, 6, "a", "Classify as accepted, already stored, or rejected"), ("a5", 2, 7, "a", "Store accepted scans, pending links, and the resolution task in one transaction"),
    ("a6", 2, 8, "a", "Return a result for each scan key"), ("d2", 1, 8, "d", "Response received?"),
    ("a7", 1, 9, "a", "Mark accepted and already stored scans synced; keep rejected scans as failed with reason"), ("d3", 1, 10, "d", "More batches?"), ("a8", 0, 11, "t", "Review synchronization results"),
], [("s", "a1"), ("a1", "d0", "", "HV"), ("d0", "x0", "No"), ("d0", "a2", "Yes"), ("a2", "d1", "", "HV"), ("d1", "x1", "No"), ("d1", "a3", "Yes"), ("x1", "dx"), ("dx", "x2", "Yes"), ("dx", "x3", "No", "L"), ("a3", "a4"), ("a4", "a5"), ("a5", "a6"), ("a6", "d2"), ("d2", "x1", "No", "U"), ("d2", "a7", "Yes"), ("a7", "d3"), ("d3", "a8", "No", "VH"), ("d3", "a2", "Yes", "L:-2")], gap=13)

draw("17-resolution", ["Outbox Dispatcher and Queue", "Attendance Worker", "PostgreSQL Database"], [
    ("s", 0, 0, "s", ""), ("a1", 0, 1, "a", "Dispatch stored resolution entry"), ("a2", 1, 1, "a", "Load accepted scans of the event scope and participants"), ("a3", 2, 1, "a", "Return raw scans and schedule"),
    ("d1", 1, 2, "d", "Scope still eligible?"), ("x1", 0, 2, "t", "No attendance update"),
    ("a4", 1, 3, "a", "Group scans by participant and day session"), ("a5", 1, 4, "a", "Select earliest valid Time-In and latest Time-Out after it; reject a Time-Out without an earlier Time-In"),
    ("a6", 1, 5, "a", "Determine punctuality, late cutoff, and early departure"), ("a7", 1, 6, "a", "Set completion to complete when both scans exist without early departure; otherwise partial"),
    ("a8", 2, 6, "a", "Create or update one record per participant, scope, and session"), ("d2", 1, 7, "d", "Job succeeded?"), ("x2", 0, 7, "d", "Attempts remain?"), ("a9", 1, 8, "t", "Attendance available to analytics; evaluation status is not considered"), ("x3", 0, 8, "t", "Record failure for follow-up"),
], [("s", "a1"), ("a1", "a2"), ("a2", "a3"), ("a3", "d1", "", "VHV"), ("d1", "x1", "No"), ("d1", "a4", "Yes"), ("a4", "a5"), ("a5", "a6"), ("a6", "a7"), ("a7", "a8"), ("a8", "d2", "", "VHV"), ("d2", "x2", "No"), ("x2", "a1", "Yes", "L"), ("x2", "x3", "No"), ("d2", "a9", "Yes")], gap=13)

draw("18-pending-qr", ["Authorized Administrator", "Eventia", "Attendance Worker"], [
    ("s", 0, 0, "s", ""), ("a1", 0, 1, "a", "Open an unlinked scan"), ("d1", 1, 2, "d", "In scope and still pending?"), ("x1", 0, 2, "t", "Action denied"),
    ("a2", 0, 3, "a", "Search eligible students and choose a disposition"), ("d2", 0, 4, "d", "Link to a student?"), ("d3", 1, 4, "d", "Student within the record's boundary?"), ("x3", 1, 6, "t", "Selection denied"),
    ("a3", 0, 5, "a", "Flag record and enter optional notes"), ("a4", 1, 5, "a", "Update raw scans and mark link resolved; write audit log"), ("a5", 2, 5, "t", "Process attendance of the linked student"),
    ("a6", 1, 7, "t", "Mark link flagged; write audit log; attendance is not changed"),
], [("s", "a1"), ("a1", "d1", "", "HV"), ("d1", "x1", "No"), ("d1", "a2", "Yes", "VH"), ("a2", "d2"), ("d2", "d3", "Yes"), ("d3", "x3", "No", "R"), ("d3", "a4", "Yes"), ("a4", "a5"), ("d2", "a3", "No"), ("a3", "a6", "", "VH")])

draw("19-evaluation", ["Student Attendee", "Eventia Student Portal"], [
    ("s", 0, 0, "s", ""), ("d0", 0, 1, "d", "Choose to evaluate?"), ("x0", 1, 1, "t", "No response stored; attendance unchanged"),
    ("a1", 0, 2, "a", "Open the event evaluation"), ("a2", 1, 2, "a", "Show locked form version and response status"),
    ("a3", 0, 3, "a", "Answer rating and open-ended questions; add an optional comment"), ("d1", 1, 3, "d", "Required answers valid?"),
    ("d2", 1, 4, "d", "Has an attendance record?"), ("x2", 0, 4, "t", "Submission denied"), ("d3", 1, 5, "d", "Window still open?"), ("x3", 0, 5, "t", "Evaluation closed"),
    ("d4", 1, 6, "d", "Already submitted?"), ("x4", 0, 6, "t", "Duplicate rejected"), ("a4", 1, 7, "t", "Store one response; attendance evidence, completion, and punctuality remain unchanged"),
], [("s", "d0"), ("d0", "x0", "No"), ("d0", "a1", "Yes"), ("a1", "a2"), ("a2", "a3", "", "VHV"), ("a3", "d1"), ("d1", "a3", "No", "RU"), ("d1", "d2", "Yes"), ("d2", "x2", "No"), ("d2", "d3", "Yes"), ("d3", "x3", "No"), ("d3", "d4", "Yes"), ("d4", "x4", "Yes"), ("d4", "a4", "No")])

draw("20-analytics-export", ["Authorized Administrator or Adviser", "Eventia"], [
    ("s", 0, 0, "s", ""), ("a1", 0, 1, "a", "Open event or organization analytics"), ("d1", 1, 2, "d", "Within authorized scope?"), ("x1", 0, 2, "t", "Access denied"),
    ("a2", 0, 3, "a", "Select permitted overview or participant-row filters"), ("a3", 1, 3, "a", "Compute deterministic attendance and evaluation summaries"),
    ("a4", 0, 4, "a", "Review results"), ("d2", 0, 5, "d", "Export an event report?"), ("x2", 0, 6, "t", "Finish review"), ("d3", 1, 5, "d", "Event authorized for this user?"), ("x3", 1, 6, "t", "Export denied"),
    ("a6", 1, 7, "a", "Rebuild the event dataset for the attendance or evaluation report"), ("a7", 1, 8, "a", "Generate PDF or XLSX; written answers appear as counts only"), ("a8", 0, 8, "t", "Download report"),
], [("s", "a1"), ("a1", "d1", "", "HV"), ("d1", "x1", "No"), ("d1", "a2", "Yes", "VHV"), ("a2", "a3"), ("a3", "a4", "", "VHV"), ("a4", "d2"), ("d2", "x2", "No"), ("d2", "d3", "Yes"), ("d3", "x3", "No"), ("d3", "a6", "Yes", "RT"), ("a6", "a7"), ("a7", "a8")])

draw("21-email", ["Eventia Services", "Email Dispatcher", "External SMTP Service"], [
    ("s", 0, 0, "s", ""), ("a1", 0, 1, "a", "Workflow event occurs, or scheduler finds an eligible student during open evaluation"), ("d0", 0, 2, "d", "Workflow event?"), ("a2", 0, 3, "a", "Store in-app notification"), ("d1", 0, 4, "d", "Email enabled?"), ("x1", 0, 5, "t", "No email queued"),
    ("a3", 0, 6, "a", "Store one email delivery per user and key"), ("a4", 1, 6, "a", "Select due deliveries; workflow messages first"),
    ("d2", 1, 7, "d", "Still eligible and recipient allowed?"), ("x2", 0, 7, "t", "Mark expired or failed"), ("d3", 1, 8, "d", "Quota available?"), ("x3", 0, 8, "t", "Keep pending for a later run"),
    ("a5", 1, 9, "a", "Claim delivery and send message"), ("a6", 2, 9, "a", "Process message"), ("d4", 1, 10, "d", "Accepted?"), ("x4", 0, 10, "t", "Schedule retry or mark failed"), ("a7", 1, 11, "t", "Mark sent; the link still requires authorized sign-in"),
], [("s", "a1"), ("a1", "d0"), ("d0", "a2", "Yes"), ("d0", "d1", "No", "L"), ("a2", "d1"), ("d1", "x1", "No"), ("d1", "a3", "Yes", "RT"), ("a3", "a4"), ("a4", "d2"), ("d2", "x2", "No"), ("d2", "d3", "Yes"), ("d3", "x3", "No"), ("d3", "a5", "Yes"), ("a5", "a6"), ("a6", "d4", "", "VHV"), ("d4", "x4", "No"), ("d4", "a7", "Yes")], gap=20)

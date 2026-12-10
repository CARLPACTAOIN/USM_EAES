"""Six use-case diagrams, one subsystem boundary each. Straight associations, hollow
triangles for actor generalization. UC numbers follow the revised specification."""
from common import *

W = 417


def actor(s, x, y, name, w=62, italic=False):
    s.circle(x, y - 13, 4.2)
    s.line([(x, y - 8.8), (x, y + 3)])
    s.line([(x - 7, y - 4.5), (x + 7, y - 4.5)])
    s.line([(x, y + 3), (x - 6, y + 11)])
    s.line([(x, y + 3), (x + 6, y + 11)])
    for i, l in enumerate(wrap(name, w, 7.4)):
        it = ' font-style="italic"' if italic else ""
        s.add(f'<text x="{x:.1f}" y="{y+19+i*8.6:.1f}" font-size="7.4" text-anchor="middle" stroke="#fff" stroke-width="3" paint-order="stroke"{it}>{esc(l)}</text>')


def draw(name, title, ucs, actors, links, gens=(), bx=120, bw=177, rh=34, top=8):
    s = Svg()
    n = len(ucs)
    H = top * 2 + 22 + n * rh + 4
    ys = {u: top + 22 + rh * (i + .5) for i, (u, _) in enumerate(ucs)}
    cx, ew, eh = bx + bw / 2, bw - 26, rh - 8
    P = {k: (x, (y if y >= 0 else 0) if not isinstance(y, str) else ys[y]) for k, (x, y, *_) in actors.items()}
    L = []
    for a, us in links.items():
        x, y = P[a]
        left = x < cx
        sx = x + (11 if left else -11)
        for u in us:
            L.append(([(sx, y - 3), (cx - ew / 2 if left else cx + ew / 2, ys[u])]))
    s.rect(bx, top, bw, H - 2 * top, sw=1)
    s.mtext(cx, top + 11, wrap(title, bw - 8, 8.2, True), 8.2, True)
    for l in L:
        s.line(l, .7)
    for u, t in ucs:
        s.add(f'<ellipse cx="{cx:.1f}" cy="{ys[u]:.1f}" rx="{ew/2:.1f}" ry="{eh/2:.1f}" fill="#fff" stroke="#000" stroke-width=".8"/>')
        s.mtext(cx, ys[u], wrap(f"{u}: {t}", ew * .86, 7.3), 7.3, lh=1.12)
    fam = {}
    for g in gens:
        if len(g) > 2:
            s.line(g[2], .7, end="tri")
        else:
            fam.setdefault(g[1], []).append(g[0])
    for p, cs in fam.items():
        px, py = P[p]
        bus = (P[cs[0]][0] + 10 + px - 12) / 2 - 2
        ysb = [P[k][1] - 3 for k in cs] + [py - 3]
        s.line([(bus, min(ysb)), (bus, max(ysb))], .7)
        for k in cs:
            s.line([(P[k][0] + 10, P[k][1] - 3), (bus, P[k][1] - 3)], .7)
        s.line([(bus, py - 3), (px - 10, py - 3)], .7, end="tri")
    for k, v in actors.items():
        actor(s, *P[k], k, v[2] if len(v) > 2 else 64, len(v) > 3)
    s.save(name, W, H if not any(len(v) > 4 for v in actors.values()) else H)


draw("usecase-01-identity", "Identity and Personal Self-Service", [
    ("UC-01", "Sign In Using a USM Institutional Account"), ("UC-02", "Complete Student Academic Path"), ("UC-03", "Register or Update Physical ID QR"), ("UC-04", "View Personal Attendance History"), ("UC-05", "Log Out")],
    {"Student": (50, "UC-03"), "Faculty / Staff": (367, "UC-03")},
    {"Student": ["UC-01", "UC-02", "UC-03", "UC-04", "UC-05"], "Faculty / Staff": ["UC-01", "UC-03", "UC-04", "UC-05"]}, rh=40, bx=110, bw=197)

draw("usecase-02-governance", "Officer and Organization Governance", [
    ("UC-10", "Submit Officer Change Request"), ("UC-06", "Draft Officer Roster"), ("UC-07", "Submit Officer Roster"), ("UC-08", "Verify Officer Roster"), ("UC-09", "Request Roster Changes"), ("UC-11", "Review Officer Change Request"),
    ("UC-12", "Manage Institutional Master Data"), ("UC-13", "Manage School Years and Transition Periods"), ("UC-14", "Record Reasoned Authority Override")],
    {"President": (50, "UC-10"), "Secretary": (367, "UC-10"), "Organization Adviser": (50, "UC-09"), "OSA Admin": (367, "UC-14")},
    {"President": ["UC-10", "UC-06", "UC-07"], "Secretary": ["UC-10", "UC-06", "UC-07"], "Organization Adviser": ["UC-10", "UC-07", "UC-08", "UC-09", "UC-11", "UC-06"], "OSA Admin": ["UC-10", "UC-06", "UC-07", "UC-08", "UC-09", "UC-11", "UC-12", "UC-13", "UC-14"]}, rh=42, bx=110, bw=197)

draw("usecase-03-proposal", "Event Proposal and PPA Management", [
    ("UC-15", "Create Parent Event Proposal"), ("UC-16", "Prepare Canonical PPA Packet"), ("UC-17", "Attach Required Supporting Evidence"), ("UC-18", "Submit Parent Proposal"), ("UC-20", "Respond to Revision Request and Resubmit Proposal"), ("UC-21", "Create or Invite Participation Scopes"),
    ("UC-19", "Monitor Proposal and Workflow Status"), ("UC-22", "Open Invited Participation Scope"), ("UC-23", "Prepare Participant PPA Packet"), ("UC-24", "Submit or Resubmit Participant PPA Packet")],
    {"USG Admin": (33, 60), "LSG Admin": (33, 125), "Society Admin": (33, 190), "Academic Unit Admin": (33, 255), "Office Event Admin": (33, 328), "Organizer Administrator": (108, 190, 56, 1), "Participant Organization Admin": (382, "UC-22", 58)},
    {"Organizer Administrator": ["UC-15", "UC-16", "UC-17", "UC-18", "UC-20", "UC-21", "UC-19"], "Participant Organization Admin": ["UC-19", "UC-22", "UC-23", "UC-24"]},
    [(c, "Organizer Administrator") for c in ("USG Admin", "LSG Admin", "Society Admin", "Academic Unit Admin", "Office Event Admin")], bx=165, bw=175, rh=40)

draw("usecase-04-approval", "Institutional Approval and Digital Permit", [
    ("UC-32", "Confirm Managed On-Campus Venue Use"), ("UC-25", "Open Assigned Workflow Task"), ("UC-26", "Review Proposal Packet and Supporting Evidence"), ("UC-27", "Record Allowed Task Decision"), ("UC-28", "View Approval Trail and Reviewer Remarks"),
    ("UC-30", "Mark Conditional Task as Not Required"), ("UC-29", "Reassign Workflow Task"), ("UC-31", "Complete Final OSA Approval and Issue Digital Permit")],
    {"Organization Head": (33, 66), "Proponent": (33, 127), "Adviser": (33, 186), "Department Chairperson": (33, 245), "College Dean": (33, 313), "Chief Security": (33, 370), "Task Approver": (112, 262, 56, 1), "Venue Custodian": (382, "UC-32", 58), "OSA Reviewer": (382, "UC-29", 58)},
    {"Task Approver": ["UC-25", "UC-26", "UC-27", "UC-28", "UC-30"], "Venue Custodian": ["UC-32"], "OSA Reviewer": ["UC-29", "UC-31"]},
    [(c, "Task Approver") for c in ("Organization Head", "Proponent", "Adviser", "Department Chairperson", "College Dean", "Chief Security")] +
    [("Venue Custodian", "Task Approver", [(382, 54), (382, 14), (112, 14), (112, 243)]), ("OSA Reviewer", "Task Approver", [(382, 352), (382, 407), (112, 407), (112, 292)])], bx=165, bw=175, rh=43, top=28)

draw("usecase-05-scanner", "Scanner and Attendance Management", [
    ("UC-33", "Assign or Revoke Eligible Scanner Operator"), ("UC-34", "Review Scanner Assignment, Session, and Sync Status"), ("UC-35", "Resolve or Flag Unmatched QR Record"), ("UC-36", "View Assigned Events"), ("UC-37", "Activate Device-Bound Scanner Session"), ("UC-38", "Load Authorized Scoped Roster"),
    ("UC-39", "Capture QR Time-In or Time-Out"), ("UC-40", "Record Manual ID Time-In or Time-Out"), ("UC-41", "Continue Authorized Attendance Capture Offline"), ("UC-42", "Synchronize Pending Scans"), ("UC-43", "Review Synchronization Results")],
    {"Scanner Manager": (50, "UC-33"), "Organization Admin": (50, "UC-36"), "OSA Admin": (367, "UC-34"), "Scanner Operator": (374, "UC-40")},
    {"Scanner Manager": ["UC-33", "UC-34"], "Organization Admin": ["UC-35"], "OSA Admin": ["UC-34", "UC-35"], "Scanner Operator": ["UC-36", "UC-37", "UC-38", "UC-39", "UC-40", "UC-41", "UC-42", "UC-43"]}, rh=40, bx=110, bw=197)

draw("usecase-06-evaluation", "Evaluation, Analytics, and Reporting", [
    ("UC-44", "Submit Optional Event Evaluation"), ("UC-45", "View Personal Evaluation Response Status"), ("UC-46", "Review Deterministic Attendance Summaries"), ("UC-47", "Review Deterministic Evaluation Summaries"), ("UC-48", "Review Protected Evaluation Comments"), ("UC-49", "Apply Authorized Scope and Demographic Filters"),
    ("UC-50", "Export Authorized PDF or Spreadsheet Report"), ("UC-51", "Review University-Wide Organization Indicators")],
    {"Student": (112, 70, 50), "Faculty / Staff": (382, 70, 58), "USG Admin": (33, 120), "LSG Admin": (33, 180), "Society Admin": (33, 240), "Academic Unit Admin": (33, 300), "Office Event Admin": (33, 365), "Administrative Viewer": (112, 230, 58, 1), "OSA Admin": (382, "UC-51", 58)},
    {"Student": ["UC-44", "UC-45"], "Faculty / Staff": ["UC-44", "UC-45"], "Administrative Viewer": ["UC-46", "UC-47", "UC-48", "UC-49", "UC-50"], "OSA Admin": ["UC-51"]},
    [(c, "Administrative Viewer") for c in ("USG Admin", "LSG Admin", "Society Admin", "Academic Unit Admin", "Office Event Admin")] +
    [("OSA Admin", "Administrative Viewer", [(382, 410), (382, 424), (112, 424), (112, 262)])], bx=165, bw=175, rh=45, top=22)

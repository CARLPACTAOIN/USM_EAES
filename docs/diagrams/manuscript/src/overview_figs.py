"""Figure 2 proposed process, system architecture, and proposed deployment diagram."""
from common import *
from activity import draw

draw("process-proposed", ["Organizer", "Approvers and OSA", "Scanner Operator", "Student", "Eventia"], [
    ("s", 0, 0, "s", ""), ("a1", 0, 1, "a", "Prepare and submit PPA proposal and evaluation form"), ("b1", 4, 1, "a", "Validate and start workflow"),
    ("c1", 1, 2, "a", "Review assigned tasks and venue use"), ("d1", 1, 3, "d", "All gates passed?"),
    ("r1", 0, 2, "a", "Correct and resubmit, or await other reviews, in the same run"), ("a2", 0, 3, "d", "Rejected?"), ("t2", 0, 4, "t", "Proposal rejected"), ("b2", 4, 4, "a", "Issue permit after all tasks and final OSA approval; a participant permit follows its own approval"),
    ("a3", 0, 5, "a", "Assign Scanner Operator to scope"), ("e1", 2, 6, "a", "Activate session; load roster"),
    ("f1", 3, 6, "a", "Present USM ID QR"), ("e2", 2, 7, "a", "Scan QR or enter ID (In or Out)"), ("e3", 2, 8, "a", "Save scan on device first"),
    ("d2", 2, 9, "d", "Online?"), ("e4", 2, 10, "a", "Keep scan pending until online"), ("b3", 4, 9, "a", "Store scans and queue processing"),
    ("b4", 4, 10, "a", "Resolve earliest In and latest Out; reject an Out without an earlier In"), ("b5", 4, 11, "a", "Open optional evaluation when the last session ends"),
    ("f2", 3, 11, "a", "Optionally submit evaluation"), ("b7", 4, 12, "t", "Scoped analytics; attendance and evaluation stay separate"),
], [("s", "a1"), ("a1", "b1"), ("b1", "c1", "", "VHV"), ("c1", "d1"), ("d1", "a2", "No"), ("a2", "t2", "Yes"), ("a2", "r1", "No", "U"), ("r1", "c1"), ("d1", "b2", "Yes", "VH"), ("b2", "a3", "", "VH"), ("a3", "e1", "", "VH"), ("e1", "f1"), ("f1", "e2", "", "VH"), ("e2", "e3"), ("e3", "d2"), ("d2", "e4", "No"), ("e4", "d2", "", "L"), ("d2", "b3", "Yes"), ("b3", "b4"), ("b4", "b5"), ("b5", "f2"), ("f2", "b7", "", "VH"), ("b5", "b7")], gap=10)


def box(s, x, y, w, h, t, st="", fill="#fff", fs=7.4):
    s.rect(x, y, w, h, fill=fill, sw=.8)
    L = ([f"«{st}»"] if st else []) + wrap(t, w - 6, fs, True)
    cy = y + h / 2 - (len(L) - 1) * 4.4
    for i, l in enumerate(L):
        s.text(x + w / 2, cy + i * 8.8 + 2.6, l, 6.4 if st and i == 0 else fs, not (st and i == 0), "middle", bool(st and i == 0))


def node(s, x, y, w, h, t, st):
    s.poly([(x, y), (x + 6, y - 6), (x + w + 6, y - 6), (x + w, y)], "#ececec", .9)
    s.poly([(x + w, y), (x + w + 6, y - 6), (x + w + 6, y + h - 6), (x + w, y + h)], "#ececec", .9)
    s.rect(x, y, w, h, sw=.9)
    s.text(x + w / 2, y + 9, f"«{st}»", 6.4, anchor="middle", italic=True)
    for i, l in enumerate(wrap(t, w - 4, 8, True)):
        s.text(x + w / 2, y + 18.5 + 9 * i, l, 8, True, "middle")


def cyl(s, x, y, w, h, t):
    s.add(f'<path d="M{x},{y+5} v{h-10} a{w/2},5 0 0 0 {w},0 v-{h-10}" fill="#fff" stroke="#000" stroke-width=".8"/><ellipse cx="{x+w/2}" cy="{y+5}" rx="{w/2}" ry="5" fill="#ececec" stroke="#000" stroke-width=".8"/>')
    s.mtext(x + w / 2, y + h / 2 + 4, wrap(t, w - 6, 7.2, True), 7.2, True)


def lab(s, x, y, t, anchor="middle"):
    for i, l in enumerate(t.split("\n")):
        s.add(f'<text x="{x}" y="{y+i*7.8}" font-size="6.6" text-anchor="{anchor}" stroke="#fff" stroke-width="2.2" paint-order="stroke">{esc(l)}</text>')


s = Svg()
node(s, 4, 12, 96, 70, "Client Computer", "device")
box(s, 12, 40, 80, 32, "Web Browser", "component")
node(s, 4, 150, 96, 150, "Android Scanner Device", "device")
box(s, 12, 182, 80, 38, "Eventia Flutter Scanner Application", "component")
cyl(s, 22, 252, 60, 36, "Local SQLite")
s.line([(52, 220), (52, 252)], end="arr", start="arr")
lab(s, 56, 239, "save first", "start")
node(s, 158, 12, 120, 288, "Application Server (proposed)", "node")
for i, t in enumerate(["Nginx and PHP-FPM", "Laravel Web Portal", "Laravel REST API", "Queue Workers: attendance and default"]):
    box(s, 166, [44, 92, 158, 212][i], 104, [34, 36, 36, 36][i], t, "component" if i else "service")
box(s, 166, 258, 104, 32, "Scheduler: lifecycle, reminders, outbox, email", "component")
node(s, 330, 12, 78, 62, "Data Service", "node")
cyl(s, 338, 38, 62, 32, "PostgreSQL 16")
box(s, 330, 108, 78, 34, "Redis Queue and Cache", "service")
cyl(s, 336, 168, 66, 36, "Private File Storage")
cyl(s, 336, 238, 66, 36, "Off-Server Backup")
s.line([(106, 56), (158, 56)], end="arr")
lab(s, 132, 51, "HTTPS")
s.line([(92, 201), (128, 201), (128, 72), (158, 72)], end="arr")
lab(s, 122, 108, "HTTPS: sign-in,\nactivation, roster,\nsynchronization", "end")
s.line([(218, 78), (218, 92)], end="arr")
s.line([(202, 78), (202, 84), (162, 84), (162, 176), (166, 176)], end="arr")
s.line([(270, 110), (294, 110)])
s.line([(270, 170), (294, 170)])
s.line([(270, 235), (294, 235), (294, 60), (338, 60)], end="arr")
s.circle(294, 110, 1.4, "#000")
s.circle(294, 170, 1.4, "#000")
lab(s, 312, 56, "SQL")
s.line([(270, 182), (306, 182), (306, 118), (330, 118)], end="arr")
lab(s, 316, 114, "jobs")
s.line([(330, 133), (318, 133), (318, 222), (270, 222)], end="arr")
s.line([(284, 280), (326, 280), (326, 186), (336, 186)], end="arr", start="arr")
lab(s, 306, 288, "files")
s.line([(369, 204), (369, 238)], end="arr", dash="3 2")
s.line([(408, 54), (414, 54), (414, 256), (402, 256)], end="arr", dash="3 2")
s.line([(170, 258), (170, 248)], end="arr")
s.rect(4, 336, 408, 62, dash="4 2", sw=.8)
s.text(208, 347, "External Services", 8, True, "middle")
box(s, 20, 354, 120, 34, "Google Identity Service", "external service")
box(s, 270, 354, 120, 34, "SMTP Email Service", "external service")
s.line([(158, 112), (148, 112), (148, 322), (80, 322), (80, 354)], end="arr")
lab(s, 92, 319, "OAuth sign-in and token check")
s.line([(270, 240), (288, 240), (288, 322), (330, 322), (330, 354)], end="arr")
lab(s, 318, 319, "queued email")
s.text(208, 412, "Solid arrows are online requests or job flow. Dashed arrows are scheduled backups.", 6.8, anchor="middle", italic=True)
s.text(208, 422, "All infrastructure shown is proposed for deployment-readiness planning and is not yet provisioned.", 6.8, anchor="middle", italic=True)
s.save("deployment-proposed", 417, 428)

s = Svg()
def layer(y, h, t):
    s.rect(1, y, 415, h, sw=.9)
    s.rect(1, y, 66, h, fill="#e3e3e3", sw=.9)
    s.mtext(34, y + h / 2, wrap(t, 60, 8, True), 8, True)
def row(y, items, h=28, x0=73, x1=412, st=""):
    g = 5
    w = (x1 - x0 - g * (len(items) - 1)) / len(items)
    for i, t in enumerate(items):
        box(s, x0 + i * (w + g), y, w, h, t, st, fs=7)
layer(2, 40, "Presentation")
row(8, ["Student Portal", "Administrative Dashboard (Blade, Livewire)", "Flutter Scanner Application"])
layer(58, 40, "Access")
row(64, ["Web Routes and Controllers", "REST API v1 (Sanctum)", "Google Sign-In, Roles, and Tenant Scope"])
layer(114, 110, "Application Services")
row(120, ["Officer Governance and Authority", "Proposal, PPA, and Workflow", "Permit and Venue"])
row(155, ["Participation Scopes", "Scanner Assignment and Sessions", "Attendance Synchronization"])
row(190, ["Evaluation", "Analytics and Reports", "Notifications and Email Delivery"])
layer(240, 40, "Background Processing")
row(246, ["Scheduler", "Attendance Resolution Worker", "Outbox and Email Dispatchers"])
layer(296, 40, "Data")
row(302, ["PostgreSQL (authoritative)", "Redis (queue and cache)", "Private Files", "SQLite (scanner device, direct)"])
for y in (42, 98, 224, 280):
    s.line([(240, y), (240, y + 16)], end="arr", start="arr")
s.save("architecture", 417, 338)

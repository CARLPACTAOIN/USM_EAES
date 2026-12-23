"""Conceptual framework (IPOO) for the final manuscript, Chapter 1."""
from common import *

COLS = [
    ("INPUT", None, [
        "Problems in the existing event-documentation process",
        "Approved objectives, requirements, and scope",
        "User roles, authority, and access scopes",
        "Proposal, venue, attendance, and evaluation data needs",
        "Intermittent connectivity at event venues",
    ]),
    ("PROCESS", "Modified Waterfall", [
        "Requirements analysis",
        "System design",
        "Implementation and integration",
        "Testing and refinement: smoke, functional, and regression testing",
        "Deployment planning and readiness",
    ]),
    ("OUTPUT", None, [
        "Eventia web portal and Android scanner application",
        "Proposal, approval, venue, and permit workflow",
        "Offline QR attendance, synchronization, and resolution",
        "Optional event evaluation",
        "Email notifications, analytics, and reports",
        "Functional testing records",
        "Deployment-readiness package",
    ]),
    ("INTENDED OUTCOME", "Not measured in this study", [
        "Centralized and traceable event records",
        "Less repeated manual encoding",
        "Accessible information for authorized users",
        "Timelier review and reporting",
    ]),
]

W, GAP, FS, HS, PAD = 92.5, 15.5, 7.2, 7.8, 6
s = Svg()
blocks = []
for title, sub, items in COLS:
    lines = [wrap(t, W - 2 * PAD, FS) for t in items]
    h = 24 + (11 if sub else 0) + sum(len(l) * FS * 1.2 + 6 for l in lines) + 4
    blocks.append((title, sub, lines, h))
H = max(b[3] for b in blocks)
top = 4
for i, (title, sub, lines, h) in enumerate(blocks):
    x = i * (W + GAP)
    dash = "3,2" if title.startswith("INTENDED") else ""
    s.rect(x + .5, top, W, H, sw=.9, dash=dash)
    s.text(x + W / 2, top + 15, title, HS, True, "middle")
    y = top + 24
    if sub:
        s.text(x + W / 2, y + 2, sub, FS - .6, False, "middle", italic=True)
        y += 11
    for l in lines:
        for k, ln in enumerate(l):
            s.text(x + W / 2, y + FS + k * FS * 1.2, ln, FS, False, "middle")
        y += len(l) * FS * 1.2 + 6
    if i < 3:
        s.line([(x + W + 1, top + H / 2), (x + W + GAP - 1, top + H / 2)], .9, end="arr")
# feedback loop from Output back to Process: correction and retesting
x1 = 1 * (W + GAP) + W / 2
x2 = 2 * (W + GAP) + W / 2
yb = top + H
s.line([(x2, yb), (x2, yb + 12), (x1, yb + 12), (x1, yb + 1)], .8, dash="3,2", end="arr")
s.text((x1 + x2) / 2, yb + 22, "defect correction and regression testing", 6.6, False, "middle", italic=True)
s.save("framework-ipoo", 4 * W + 3 * GAP + 1, yb + 27)

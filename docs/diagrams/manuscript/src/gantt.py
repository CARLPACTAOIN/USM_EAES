"""Project schedule. Dates follow the phase durations in the original chart."""
from common import *
P = [("1. Requirements Analysis", "Apr 2026", [("1.1 Review existing event-management workflow", 0, .4), ("1.2 Gather stakeholder requirements", .15, .55), ("1.3 Define user roles, access rules, and scope", .35, .75), ("1.4 Finalize the Software Requirements Specification", .55, .95)], "requirements approved, Apr 30", 1),
     ("2. System and UI/UX Design", "May 2026", [("2.1 Design system architecture and database", 1, 1.4), ("2.2 Define proposal, venue, and approval workflows", 1.15, 1.6), ("2.3 Create web and mobile interface designs", 1.3, 1.75), ("2.4 Review and approve the system design", 1.5, 1.95)], "design approved, May 31", 2),
     ("3. Core System Development", "Jun to Aug 2026", [("3.1 Develop authentication and role-based access", 2, 3.4), ("3.2 Develop organization and officer management", 2.3, 3.7), ("3.3 Implement proposal, venue, and approval workflows", 2.6, 3.9), ("3.4 Develop QR attendance and offline synchronization", 2.9, 4.4), ("3.5 Implement optional event evaluations", 3.4, 4.7), ("3.6 Develop analytics, reports, and notifications", 3.7, 4.95)], "core development done, Aug 31", 5),
     ("4. Testing and Refinement", "Sep to Oct 2026", [("4.1 Integrate the web portal and mobile scanner", 5, 5.8), ("4.2 Conduct smoke and functional testing", 5.2, 6.2), ("4.3 Test offline attendance synchronization", 5.5, 6.4), ("4.4 Review results against documented requirements", 5.9, 6.7), ("4.5 Fix defects, retest, and refine the system", 6.1, 6.95)], "functional testing done, Oct 31", 7),
     ("5. Deployment Planning and Readiness", "Nov 2026", [("5.1 Prepare deployment specifications and fallbacks", 7, 7.5), ("5.2 Finalize user and technical documentation", 7.2, 7.7), ("5.3 Conduct final readiness review", 7.4, 7.85), ("5.4 Complete project presentation and handover", 7.6, 7.95)], "readiness package done, Nov 30", 8)]
s = Svg(); L = 205; M = (417 - L) / 8; y = 22; R = 11.4
n = sum(len(p[2]) + 2 for p in P); H = 22 + n * R
s.rect(0, 0, 417, 22, fill="#e3e3e3", sw=.8)
s.text(6, 14, "Phase and Activity", 8, True)
for i, m in enumerate("Apr May Jun Jul Aug Sep Oct Nov".split()):
    s.text(L + M * (i + .5), 14, m, 7.6, True, "middle")
    s.line([(L + M * i, 0), (L + M * i, H)], .4, color="#999") if "color" in Svg.line.__code__.co_varnames else s.line([(L + M * i, 0), (L + M * i, H)], .3)
for t, dur, items, ms, at in P:
    s.rect(0, y, 417, R, fill="#f0f0f0", sw=.5)
    s.text(4, y + 8.3, t, 7.2, True); s.text(L - 3, y + 8.3, dur, 6.4, anchor="end")
    s.rect(L + M * items[0][1], y + 3.4, M * (at - items[0][1]), 4.6, fill="#000", sw=.3)
    y += R
    for a, b, c in items:
        s.text(10, y + 8.3, a, 6.8); s.rect(L + M * b, y + 2.6, M * (c - b), 6.2, fill="#8a8a8a", sw=.4); y += R
    s.text(10, y + 8.3, "Target milestone: " + ms, 6.8, italic=True) 
    x = L + M * at - 4
    s.poly([(x - 4, y + 5.7), (x, y + 1.7), (x + 4, y + 5.7), (x, y + 9.7)], "#000"); y += R
s.rect(0, 0, 417, H, fill="none", sw=.8)
s.save("gantt", 417, H + 1)

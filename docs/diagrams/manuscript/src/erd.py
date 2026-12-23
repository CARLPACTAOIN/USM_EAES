"""Module ERDs generated from schema.txt (PostgreSQL catalog export).
Tables sit in two columns; foreign keys are routed orthogonally in the gutters."""
from common import *
import itertools
import re

T = {}
for l in (ROOT / "src" / "schema.txt").read_text(encoding="utf-8").splitlines():
    n, c = l.split("|", 1)
    cols = [re.match(r"(\w+):(\w+)(\??)(\*?)(!?)(?:>(\w+))?$", x).groups() for x in c.split(" ")]
    T[n] = [x for x in cols if x[0] not in ("created_at", "updated_at")]
TY = {"str": "varchar", "ts": "timestamp", "int4": "integer", "int2": "smallint", "int8": "bigint", "bool": "boolean"}
W = 417
FS = 6.9


def pk(t):
    return next(c[0] for c in T[t] if c[3])


def draw(name, columns, refs=(), nolink=(), rowh=8.7, gap=13, gut=60, m=22):
    s = Svg()
    cw = (W - 2 * m - gut) / 2
    xs = [m, m + cw + gut]
    pos, row, H = {}, {}, 0
    inn = sum(columns, [])
    for ci, col in enumerate(columns):
        y = 4
        for t in col:
            ref = t in refs
            cols = [c for c in T[t] if not ref or c[3]]
            h = 13 + rowh * len(cols) + 3
            pos[t] = (ci, xs[ci])
            s.rect(xs[ci], y, cw, h, sw=.9, dash="3 2" if ref else "")
            s.rect(xs[ci], y, cw, 13, fill="#f7f7f7" if ref else "#e3e3e3", sw=.9, dash="3 2" if ref else "")
            s.text(xs[ci] + cw / 2, y + 9.3, t, min(7.8, 7.8 * (cw - 6) / tw(t, 7.8, True)), True, "middle")
            yy = y + 13
            for c in cols:
                row[t, c[0]] = yy + rowh / 2 + .8
                key = "PK,FK" if c[3] and c[5] else "PK" if c[3] else "FK" if c[5] else ""
                if c[4] and not c[3]:
                    key = key + ",U" if key else "U"
                s.text(xs[ci] + 2.5, yy + rowh - 1.6, key, 5.4, True)
                ext = c[5] and (c[5] not in inn or (t, c[0]) in nolink or c[0].endswith("_by"))
                typ = ("→ " + c[5] if ext else TY.get(c[1], c[1])) + (" ?" if c[2] else "")
                fs = FS
                need = tw(c[0], fs) + tw(typ, 6) + 25
                if need > cw:
                    fs = max(4.6, FS * (cw - 25) / (need - 25))
                tfs = min(6, 6 * fs / FS) if need > cw else 6
                s.text(xs[ci] + 20, yy + rowh - 1.6, c[0], fs, under=bool(c[3]))
                s.text(xs[ci] + cw - 2.5, yy + rowh - 1.6, typ, tfs, anchor="end", fill="#333")
                yy += rowh
            y += h + gap
        H = max(H, y - gap + 4)
    trunks = {}
    for t in inn:
        for c in T[t]:
            if c[5] in inn and (t, c[0]) in row and (t, c[0]) not in nolink and not c[0].endswith("_by"):
                a, b = pos[t][0], pos[c[5]][0]
                side = "C" if a != b else ("L" if a == 0 else "R")
                trunks.setdefault((side, c[5], b, bool(c[2])), []).append((t, c))
    byside = {}
    for k in sorted(trunks, key=lambda k: row[k[1], pk(k[1])]):
        byside.setdefault(k[0], []).append(k)

    def off(k):
        if (k[0], k[1], k[2], not k[3]) in trunks:
            return 3 if k[3] else -2
        return 0

    def edge_x(t, side):
        ci, x = pos[t]
        return x + cw if (ci == 0 and side == "C") or side == "R" else x

    for side, ks in byside.items():
        n = len(ks)
        lo, hi = {"C": (m + cw + 13, m + cw + gut - 13), "L": (2, m - 11), "R": (W - m + 11, W - 2)}[side]
        slots = [lo + (hi - lo) * (i + .5) / n for i in range(n)]

        def geom(k, x):
            p = k[1]
            hs = [(row[p, pk(p)] + off(k), edge_x(p, side))] + [(row[t, c[0]], edge_x(t, side)) for t, c in trunks[k]]
            return hs, min(h[0] for h in hs), max(h[0] for h in hs)

        best = None
        for perm in (itertools.permutations(slots) if n <= 7 else [slots]):
            G = [geom(k, x) for k, x in zip(ks, perm)]
            cr = 0
            for i in range(n):
                for j in range(n):
                    if i != j:
                        _, a, b = G[j]
                        cr += sum(1 for y, x in G[i][0] if a - .1 < y < b + .1 and min(x, perm[i]) < perm[j] < max(x, perm[i]))
            if best is None or cr < best[0]:
                best = (cr, perm)
        if best[0]:
            print("  crossings", name, side, best[0])
        for k, x in zip(ks, best[1]):
            hs, a, b = geom(k, x)
            s.line([(x, a), (x, b)])
            for i, (y, px) in enumerate(hs):
                d = 1 if x > px else -1
                s.line([(px, y), (x, y)])
                if i == 0:
                    s.line([(px + d * 3.5, y - 2.6), (px + d * 3.5, y + 2.6)])
                    if all(c[2] for _, c in trunks[k]):
                        s.circle(px + d * 6.8, y, 1.7)
                    elif not any(c[2] for _, c in trunks[k]):
                        s.line([(px + d * 5.7, y - 2.6), (px + d * 5.7, y + 2.6)])
                else:
                    t, c = trunks[k][i - 1]
                    sole = c[3] and sum(1 for q in T[t] if q[3]) == 1
                    if c[4] or sole:
                        s.line([(px + d * 3.5, y - 2.6), (px + d * 3.5, y + 2.6)])
                    else:
                        s.line([(px, y - 2.8), (px + d * 5, y), (px, y + 2.8)])
                    s.circle(px + d * 6.8, y, 1.7)
                    s.circle(x, y, .9, "#000", .1)
    s.save(name, W, H)


M = {
    "erd-02-institution-users": dict(columns=[["universities", "colleges", "departments", "programs", "organization_programs", "school_years"], ["organizations", "users", "organization_memberships"]]),
    "erd-03-access-authority": dict(columns=[["roles", "role_has_permissions", "permissions", "model_has_permissions", "model_has_roles", "building_custodian_assignments"], ["admin_assignments", "osa_authority_overrides"]]),
    "erd-04-officer-governance": dict(columns=[["organizations", "organization_officer_rosters", "school_years"], ["organization_officers", "officer_change_requests"]], refs=("organizations", "school_years")),
    "erd-05-event-participation": dict(columns=[["events", "venue_buildings"], ["event_days", "event_day_sessions", "event_participation_scopes", "venues"]]),
    "erd-06-ppa-permit": dict(columns=[["events", "canonical_ppa_packets", "canonical_ppa_attachments"], ["event_permit_versions", "permit_copy_owners", "participant_permit_versions", "event_participation_scopes", "proposal_workflow_runs"]], refs=("events", "event_participation_scopes", "proposal_workflow_runs"), nolink=(("event_participation_scopes", "event_id"), ("proposal_workflow_runs", "event_id"), ("proposal_workflow_runs", "event_participation_scope_id"))),
    "erd-07-workflow-template": dict(columns=[["proposal_process_templates", "proposal_process_template_versions", "proposal_template_applicability_rules"], ["proposal_process_steps", "proposal_process_step_dependencies"]]),
    "erd-08-workflow-execution": dict(columns=[["events", "proposal_workflow_runs", "event_participation_scopes", "approval_trails"], ["proposal_process_template_versions", "proposal_process_steps", "proposal_workflow_tasks", "workflow_task_assignment_history"]], refs=("events", "event_participation_scopes", "proposal_process_template_versions", "proposal_process_steps"), nolink=(("proposal_process_steps", "template_version_id"),)),
    "erd-09-revision": dict(columns=[["proposal_workflow_runs", "proposal_revision_cycles", "proposal_revision_changes"], ["proposal_workflow_tasks", "proposal_revision_items", "proposal_revision_item_transitions"]], refs=("proposal_workflow_runs", "proposal_workflow_tasks")),
    "erd-10-scanner": dict(columns=[["event_scanner_assignments", "scanner_sessions"], ["events", "event_participation_scopes", "scanner_time_anchors", "raw_scans"]], refs=("events", "event_participation_scopes")),
    "erd-11-attendance": dict(columns=[["raw_scans", "pending_student_links"], ["events", "event_days", "event_day_sessions", "event_participation_scopes", "attendance_records"]], refs=("events", "event_days", "event_day_sessions", "event_participation_scopes", "raw_scans")),
    "erd-12-evaluation": dict(columns=[["events", "evaluation_form_versions"], ["evaluations"]], refs=("events",)),
    "erd-13-notification-audit": dict(columns=[["users", "notifications", "audit_logs"], ["email_deliveries", "queue_outbox_entries"]], refs=("users",)),
}
if __name__ == "__main__":
    for k, v in M.items():
        draw(k, **v)
    used = {t for v in M.values() for c in v["columns"] for t in c if t not in v.get("refs", ())}
    print("not drawn:", sorted(set(T) - used))

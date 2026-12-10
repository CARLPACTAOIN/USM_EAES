"""UML activity diagrams with swimlanes.
Node: (id, lane, row, kind, text); kind a=action d=decision s=start e=end.
Edge: (from, to[, label[, route]]). Routes: '' auto; 'HV' side then down; 'VH' down then
side; 'VHV' down, across above target, down; 'L'/'R' loop along left/right lane channel."""
from common import *

W, FS = 417, 7.4


def draw(name, lanes, nodes, edges, gap=15, widths=None):
    s = Svg()
    n = len(lanes)
    lw = widths or [W / n] * n
    lx = [sum(lw[:i]) for i in range(n)]
    N, rh, tail = {}, {}, {}
    for i, l, r, k, t in nodes:
        w = lw[l] - 24
        if k == "d":
            w -= 14
            lines = wrap(t, w * .66, FS)
            h = max(30, len(lines) * FS * 1.18 + 21)
        elif k in "at":
            lines = wrap(t, w - 8, FS)
            h = len(lines) * FS * 1.18 + 8
        else:
            lines, w, h = [], 11, 11
        N[i] = [lx[l] + lw[l] / 2, 0, w, h, k, lines, l, r]
        rh[r] = max(rh.get(r, 0), h + (40 if k == "t" else 0) * 0)
        tail[r] = max(tail.get(r, 0), 17 if k == "t" else 0)
    y, ry = 30, {}
    for r in sorted(rh):
        ry[r] = (y, y + rh[r])
        mx = max((v[3] for v in N.values() if v[7] == r and v[4] == "t"), default=0)
        y += max(rh[r] + gap, (rh[r] + mx) / 2 + (tail[r] + gap * .62 if tail[r] else 0))
    last = max(rh)
    H = y - gap * .3
    for i in range(n):
        s.rect(lx[i], 0, lw[i], H, sw=.8)
        s.rect(lx[i], 0, lw[i], 20, fill="#e3e3e3", sw=.8)
        s.mtext(lx[i] + lw[i] / 2, 10, wrap(lanes[i], lw[i] - 6, 7.6, True), 7.6 if len(wrap(lanes[i], lw[i] - 6, 7.6, True)) < 2 else 7.2, True, 1.1)
    for v in N.values():
        a, b = ry[v[7]]
        v[1] = (a + b) / 2
    lines = []
    for e in edges:
        a, b = N[e[0]], N[e[1]]
        lab = e[2] if len(e) > 2 else ""
        rt = e[3] if len(e) > 3 else ""
        ax, ay, aw, ah = a[:4]
        bx, by, bw, bh = b[:4]
        ab, bt = ay + ah / 2, by - bh / 2
        d = 1 if bx > ax else -1
        off = 0
        if ":" in rt:
            rt, off = rt.split(":")
            off = float(off)
        if not rt:
            if a[6] == b[6] and b[7] > a[7]:
                rt = "V"
            elif a[7] == b[7]:
                rt = "H"
            elif b[7] > a[7]:
                rt = "HV" if a[4] == "d" else "VHV"
            else:
                rt = "L"
        if rt == "V":
            pts = [(ax, ab), (bx, bt)]
        elif rt == "H":
            pts = [(ax + d * aw / 2, ay), (bx - d * bw / 2, by)]
        elif rt == "HV":
            pts = [(ax + d * aw / 2, ay), (bx + off, ay), (bx + off, bt)]
        elif rt == "VH":
            pts = [(ax, ab), (ax, by), (bx - d * bw / 2, by)]
        elif rt == "VHV":
            m = ry[b[7]][0] - gap * .55
            pts = [(ax, ab), (ax, m), (bx + off, m), (bx + off, bt)]
        elif rt == "HVb":  # leave side, enter the target's top
            pts = [(ax + d * aw / 2, ay), (bx, ay), (bx, bt)]
        elif rt in ("HU", "U"):  # leave side (or top) and enter from below
            pts = [(ax + d * aw / 2, ay), (bx, ay), (bx, by + bh / 2)] if rt == "HU" else [(ax, ay - ah / 2), (bx, by + bh / 2)]
        elif rt == "UU":  # from top, over, into target's top-left
            pts = [(ax, ay - ah / 2), (ax, by - bh / 2 + 2), (bx - bw / 4, by - bh / 2 + 2), (bx - bw / 4, by - bh / 4)]
        elif rt == "RT":  # right channel, then into the target's top
            c = lx[a[6]] + lw[a[6]] - 5
            pts = [(ax + aw / 2, ay), (c, ay), (c, bt - 8), (bx, bt - 8), (bx, bt)]
        elif rt == "Lz":  # side, down the lane border, into target's right side
            c = lx[a[6]] + 5
            pts = [(ax - aw / 2, ay), (c, ay), (c, by - bh / 2 - 8), (bx, by - bh / 2 - 8), (bx, bt)]
        elif rt == "Lx":  # to the channel beside target, into its side
            c = lx[a[6]] + 6
            pts = [(ax - aw / 2, ay), (c, ay), (c, by + (-5 if ay < by else 5)), (bx + bw / 2, by + (-5 if ay < by else 5))]
        elif rt == "Ux":  # decision right side up into left side of target in next lane
            c = lx[b[6]] + 5
            pts = [(ax, ay - ah / 2), (ax, by), (bx - bw / 2, by)]
        elif rt == "RU":  # below own row, back under the target
            m = ay + ah / 2 + 6
            pts = [(ax + aw / 2, ay), (lx[a[6]] + lw[a[6]] - 4, ay), (lx[a[6]] + lw[a[6]] - 4, by - bh / 2 - 7), (bx + 30, by - bh / 2 - 7), (bx + 30, bt)]
        else:
            g = 1 if rt == "R" else -1
            c = (max(lx[a[6]], lx[b[6]]) + max(lw[a[6]], lw[b[6]]) if g > 0 else min(lx[a[6]], lx[b[6]])) - g * (6 + off)
            pts = [(ax + g * aw / 2, ay), (c, ay), (c, by), (bx + g * bw / 2, by)]
        s.line(pts, end="arr")
        if lab:
            p, q = pts[0], pts[1]
            if abs(p[0] - q[0]) < .5:
                lines.append((p[0] + 3, p[1] + (8 if q[1] > p[1] else -3), lab, "start"))
            else:
                g = 1 if q[0] > p[0] else -1
                lines.append((p[0] + g * 1.5, p[1] - 2.6, lab, "start" if g > 0 else "end"))
    for x, yy, w, h, k, tl, *_ in N.values():
        if k == "s":
            s.circle(x, yy, 5, "#000")
        elif k == "e":
            s.circle(x, yy, 5.5)
            s.circle(x, yy, 3.4, "#000")
        elif k == "d":
            s.poly([(x - w / 2, yy), (x, yy - h / 2), (x + w / 2, yy), (x, yy + h / 2)])
            s.mtext(x, yy, tl, FS)
        else:
            if k == "t":
                s.line([(x, yy + h / 2), (x, yy + h / 2 + 7.5)], end="arr")
                s.circle(x, yy + h / 2 + 11.5, 4)
                s.circle(x, yy + h / 2 + 11.5, 2.4, "#000")
            s.rect(x - w / 2, yy - h / 2, w, h, rx=5)
            s.mtext(x, yy, tl, FS)
    for x, yy, t, an in lines:
        s.add(f'<text x="{x:.1f}" y="{yy:.1f}" font-size="6.8" font-style="italic" text-anchor="{an}" stroke="#fff" stroke-width="2.4" paint-order="stroke">{esc(t)}</text>')
    s.save(name if name.startswith("process") else "activity-" + name, W, H)

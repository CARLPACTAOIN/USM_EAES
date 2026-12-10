"""Shared SVG helpers. 1 user unit = 1 pt at printed size; max 417 x 590 pt."""
import pathlib
from html import escape as esc
from PIL import ImageFont

ROOT = pathlib.Path(__file__).resolve().parent.parent
_c = {}


def tw(s, size, bold=False):
    if bold not in _c:
        _c[bold] = ImageFont.truetype("arialbd.ttf" if bold else "arial.ttf", 200)
    return _c[bold].getlength(s) * size / 200


def wrap(s, w, size, bold=False):
    out = []
    for para in s.split("\n"):
        cur = ""
        for word in para.split():
            t = (cur + " " + word).strip()
            if cur and tw(t, size, bold) > w:
                out.append(cur)
                cur = word
            else:
                cur = t
        out.append(cur)
    return out


DEFS = """<defs>
<marker id="arr" viewBox="0 0 10 10" refX="9.5" refY="5" markerWidth="6.5" markerHeight="6.5" orient="auto-start-reverse" markerUnits="userSpaceOnUse"><path d="M0,0.8 L10,5 L0,9.2 z"/></marker>
<marker id="open" viewBox="0 0 10 10" refX="9.5" refY="5" markerWidth="7" markerHeight="7" orient="auto" markerUnits="userSpaceOnUse"><path d="M0.5,0.8 L9.5,5 L0.5,9.2" fill="none" stroke="#000" stroke-width="1.1"/></marker>
<marker id="tri" viewBox="0 0 10 10" refX="9.5" refY="5" markerWidth="9" markerHeight="9" orient="auto" markerUnits="userSpaceOnUse"><path d="M0.5,0.5 L9.5,5 L0.5,9.5 z" fill="#fff" stroke="#000"/></marker>
<marker id="dia" viewBox="0 0 14 10" refX="13.5" refY="5" markerWidth="11" markerHeight="8" orient="auto-start-reverse" markerUnits="userSpaceOnUse"><path d="M0.5,5 L7,0.8 L13.5,5 L7,9.2 z"/></marker>
</defs>"""


class Svg:
    def __init__(s):
        s.o = []

    def add(s, x):
        s.o.append(x)

    def rect(s, x, y, w, h, fill="#fff", sw=.8, rx=0, dash="", stroke="#000"):
        d = f' stroke-dasharray="{dash}"' if dash else ""
        s.add(f'<rect x="{x:.1f}" y="{y:.1f}" width="{w:.1f}" height="{h:.1f}" rx="{rx}" fill="{fill}" stroke="{stroke}" stroke-width="{sw}"{d}/>')

    def text(s, x, y, t, size=8, bold=False, anchor="start", italic=False, fill="#000", under=False):
        e = (' font-weight="bold"' if bold else "") + (' font-style="italic"' if italic else "") + (' text-decoration="underline"' if under else "")
        s.add(f'<text x="{x:.1f}" y="{y:.1f}" font-size="{size:.2f}" text-anchor="{anchor}" fill="{fill}"{e}>{esc(t)}</text>')

    def mtext(s, cx, cy, lines, size=8, bold=False, lh=1.18):
        y = cy - (len(lines) - 1) * size * lh / 2 + size * .35
        for l in lines:
            s.text(cx, y, l, size, bold, "middle")
            y += size * lh

    def line(s, pts, sw=.8, dash="", end="", start="", color="#000"):
        p = " ".join(f"{x:.1f},{y:.1f}" for x, y in pts)
        e = (f' stroke-dasharray="{dash}"' if dash else "") + (f' marker-end="url(#{end})"' if end else "") + (f' marker-start="url(#{start})"' if start else "")
        s.add(f'<polyline points="{p}" fill="none" stroke="{color}" stroke-width="{sw}" stroke-linejoin="round"{e}/>')

    def circle(s, x, y, r, fill="#fff", sw=.8):
        s.add(f'<circle cx="{x:.1f}" cy="{y:.1f}" r="{r}" fill="{fill}" stroke="#000" stroke-width="{sw}"/>')

    def poly(s, pts, fill="#fff", sw=.8):
        p = " ".join(f"{x:.1f},{y:.1f}" for x, y in pts)
        s.add(f'<polygon points="{p}" fill="{fill}" stroke="#000" stroke-width="{sw}"/>')

    def save(s, name, w, h):
        if w > 418 or h > 592:
            print("TOO BIG", name, w, h)
        w, h = int(w + .99), int(h + .99)
        (ROOT / "svg" / f"{name}.svg").write_text(
            f'<svg xmlns="http://www.w3.org/2000/svg" width="{w}pt" height="{h}pt" viewBox="0 0 {w} {h}" font-family="Arial, Helvetica, sans-serif">{DEFS}<rect width="100%" height="100%" fill="#fff"/>\n' + "\n".join(s.o) + "\n</svg>",
            encoding="utf-8")
        print(name, w, h)

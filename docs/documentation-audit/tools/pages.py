"""Exported PDF -> pages.json (printed page numbers for TOC, List of Tables, List of Figures)."""
import fitz, json, re, sys, os
H = os.path.dirname(os.path.abspath(__file__))
d = fitz.open(sys.argv[1]); ix = json.load(open(H + "/index.json"))
norm = lambda s: re.sub(r"\s+", " ", s.replace("\u2019", "'"))
P = [norm(p.get_text()) for p in d]
start = max(i for i, t in enumerate(P[:40]) if "INTRODUCTION" in t and "University of Southern Mindanao (USM), a state" in t)
out = {}
for k, name in (("tables", "Table"), ("figures", "Figure")):
    for n, t in ix[k]:
        pat = norm(f"{name} {n}. {t}")[:(50 if (name,n)==("Table",10) else 60)].lower()
        hit = [i for i in range(start, len(P)) if pat in P[i].lower()]
        if not hit: print("NOT FOUND", name, n, t); continue
        out[f"{name} {n}"] = str(hit[0] - start + 1)
for t in ix["toc"]:
    k = norm(t)
    lines = [i for i in range(start, len(d)) if any(norm(l).strip() == k for l in d[i].get_text().split("\n"))]
    if not lines:
        w = k[:34]
        lines = [i for i in range(start, len(d)) if any(norm(l).strip() and w.startswith(norm(l).strip()) and len(norm(l).strip()) > 14 for l in d[i].get_text().split("\n"))]
    if lines: out["TOC " + t] = str(lines[0] - start + 1)
    else: print("TOC?", t)
json.dump(out, open(H + "/pages.json", "w"), indent=0)
print(len(d), "pages; intro at", start, {k: v for k, v in out.items() if k.startswith("TOC")})

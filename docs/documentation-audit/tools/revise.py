import sys
if "--overwrite-manual-edits" not in sys.argv:
    sys.exit("Stopped: this would remove manual formatting made after 2026-12-01.")
"""Rebuilds the revised manuscript from the untouched backup. Safe to rerun.
Page numbers for the TOC and lists come from pages.json (written by pages.py)."""
import copy, json, os, re
import docx
from docx.shared import Emu, Inches
from docx.text.paragraph import Paragraph
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from PIL import Image
from content import *

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.abspath(HERE + "/../../..")
DOC = ROOT + "/chapters/Official_Document"
PNG = ROOT + "/docs/diagrams/manuscript/png/"
UI = ROOT + "/docs/documentation-audit/ui-screenshots/"
d = docx.Document(DOC + "/backup/Outline_Softbound_Final_2026-11-30_original.docx")
body = d.element.body
B = list(body)
T = list(d.tables)
misses = []
wt = qn("w:t")


def tx(e):
    return "".join(t.text or "" for t in e.iter(wt))


def swap(e, old, new):
    """Replace text inside one paragraph, keeping run formatting; may span runs."""
    ts = [t for t in e.iter(wt)]
    full = "".join(t.text or "" for t in ts)
    i = full.find(old)
    if i < 0:
        return False
    j, pos = i + len(old), 0
    first = True
    for t in ts:
        s = t.text or ""
        a, b = pos, pos + len(s)
        pos = b
        if b <= i or a >= j:
            continue
        t.text = s[:max(0, i - a)] + (new if first else "") + s[max(0, j - a):]
        t.set("{http://www.w3.org/XML/1998/namespace}space", "preserve")
        first = False
    return True


def sub(idx, old, new):
    if not swap(B[idx], old, new):
        misses.append(("P", idx, old[:60]))


def tsub(n, old, new):
    for p in T[n]._tbl.iter(qn("w:p")):
        if swap(p, old, new):
            return
    misses.append(("T", n, old[:60]))


for i, o, n in PARA:
    sub(i, o, n)
for u, o, n in UC:
    tsub(14 + u, o, n)
for t, o, n in TAB:
    tsub(t, o, n)

# ---------------------------------------------------------------- figures
TEXT, CAP = B[763], B[848]
figs, tabs = [], []


def body_par(text, after=0):
    p = OxmlElement("w:p")
    p.append(copy.deepcopy(TEXT.find(qn("w:pPr"))))
    jc = OxmlElement("w:jc")
    jc.set(qn("w:val"), "both")
    p.pPr.insert_element_before(jc, "w:textDirection", "w:textAlignment", "w:textboxTightWrap", "w:outlineLvl", "w:divId", "w:cnfStyle", "w:rPr")
    sp = p.pPr.find(qn("w:spacing"))
    sp.set(qn("w:after"), str(after))
    r = OxmlElement("w:r")
    r.append(copy.deepcopy(TEXT.find(qn("w:r")).find(qn("w:rPr"))))
    t = OxmlElement("w:t")
    t.text = text
    r.append(t)
    p.append(r)
    return p


def field(n):
    f = OxmlElement("w:fldSimple")
    f.set(qn("w:instr"), r" SEQ Figure \* ARABIC ")
    r = OxmlElement("w:r")
    t = OxmlElement("w:t")
    t.text = str(n)
    r.append(t)
    f.append(r)
    return f


def run(text):
    r = OxmlElement("w:r")
    t = OxmlElement("w:t")
    t.text = text
    t.set("{http://www.w3.org/XML/1998/namespace}space", "preserve")
    r.append(t)
    return r


def caption(n, title):
    p = OxmlElement("w:p")
    p.append(copy.deepcopy(CAP.find(qn("w:pPr"))))
    p.append(run("Figure "))
    p.append(field(n))
    p.append(run(". " + title))
    return p


def picture(path, maxw=5.8, maxh=8.0):
    w, h = Image.open(path).size
    natural = w / 300 if "/png/" in path.replace("\\", "/") else maxw
    width = min(maxw, natural)
    if width * h / w > maxh:
        width = maxh * w / h
    p = d.add_paragraph()
    el = p._p
    body.remove(el)
    pPr = el.get_or_add_pPr()
    p.paragraph_format.keep_with_next = True
    p.paragraph_format.alignment = 1
    p.paragraph_format.line_spacing = 1.0
    p.paragraph_format.space_before = p.paragraph_format.space_after = docx.shared.Pt(4)
    p.add_run().add_picture(path, width=Inches(width))
    return el


def figure(n, title, text, path, maxh=8.0, newpage=False):
    room = 8.1 - 0.385 * (len(text) // 60 + 1)
    w, h = Image.open(path).size
    nat = h / 300 if "/png/" in path.replace("\\", "/") else 0
    if nat > room >= 0.82 * nat:  # slight scaling keeps the explanation and figure on one page
        maxh = room
    el = [body_par(text), picture(path, maxh=maxh), caption(n, title)]
    el[0].pPr.insert(1, OxmlElement("w:keepLines"))
    h = int(next(el[1].iter(qn("wp:extent"))).get("cy")) / 914400
    if h <= room + 0.01:  # text and figure fit on one page: keep them together
        el[0].pPr.insert(1, OxmlElement("w:keepNext"))
    sp = OxmlElement("w:spacing")
    sp.set(qn("w:after"), "240")
    pp = el[2].find(qn("w:pPr"))
    pp.insert_element_before(sp, "w:ind", "w:contextualSpacing", "w:jc", "w:rPr")
    return el


def replace(a, b, els):
    ref = B[a]
    for e in els:
        ref.addprevious(e)
    for i in range(a, b + 1):
        body.remove(B[i])


def drop_drawings(e):
    for r in list(e.iter(qn("w:r"))):
        if any(x.tag.split("}")[1] in ("drawing", "pict", "AlternateContent") for x in r.iter()):
            if r.getparent() is not None and not any(a.tag == qn("w:txbxContent") for a in r.iterancestors()):
                r.getparent().remove(r)


# Figure 2
drop_drawings(B[227])
B[228].addprevious(picture(PNG + "process-proposed.png", maxh=7.6))
# Table 10 caption was a floating text box
drop_drawings(B[723])
c10 = copy.deepcopy(B[710])
ts = list(c10.iter(wt))
full = [t.text for t in ts]
swap(c10, "Mobile Hardware Requirement Specification", "Proposed Eventia Production Deployment Specification")
for t in c10.iter(wt):
    if t.text.strip() == "9":
        t.text = "10"
B[724].addprevious(c10)
def keep_next(e):
    pp = e.find(qn("w:pPr"))
    if pp is None:
        pp = OxmlElement("w:pPr")
        e.insert(0, pp)
    if pp.find(qn("w:keepNext")) is None:
        pp.insert(1 if pp.find(qn("w:pStyle")) is not None else 0, OxmlElement("w:keepNext"))


for e in B[1180:]:
    if e.tag == qn("w:p") and tx(e).startswith("Test Case No."):
        keep_next(e)
        q = e.getprevious()
        while q is not None and q.tag == qn("w:p"):
            if not tx(q):
                keep_next(q)
            elif len(tx(q)) < 70 and not tx(q).startswith("Regression"):
                keep_next(q)
            else:
                break
            q = q.getprevious()
e = next(x for x in B[1190:] if x.tag == qn("w:p") and tx(x).startswith("Viberg")).getnext()
while tx(e):
    e = e.getnext()
pb = OxmlElement("w:pageBreakBefore")
keep_next(e)
kn = e.pPr.find(qn("w:keepNext"))
kn.addprevious(pb)
e.pPr.remove(kn)

for i in (229, 230, 231, 1146, 1147, 1148, 1155, 1156, 1157, 822, 823, 824, 827, 828, 829, 1128, 1129, 1130, 1132, 1133, 1134):
    keep_next(B[i])
st = B[439].pPr.find(qn("w:pStyle"))
src = next(e for e in B[389:450] if e.tag == qn("w:p") and Paragraph(e, d._body).style.name == "Heading 2")
new = copy.deepcopy(src.pPr)
B[439].replace(B[439].pPr, new)
for i in (590, 621, 626, 631, 636, 641, 695, 704, 710):
    pp = B[i].get_or_add_pPr()
    if pp.find(qn("w:keepNext")) is None:
        k = OxmlElement("w:keepNext")
        pp.insert(1 if pp.find(qn("w:pStyle")) is not None else 0, k)
for i in (174, 175, 176):
    if not tx(B[i]).strip() and not any(x.tag.endswith(("}br", "}sectPr", "}fldChar", "}bookmarkStart", "}bookmarkEnd")) for x in B[i].iter()):
        body.remove(B[i])
# Figure 5
n5 = B[740]
drop_drawings(n5)
for e in [picture(PNG + "deployment-proposed.png"), caption(5, "Proposed Deployment Diagram of Eventia")]:
    B[741].addprevious(e)
for i in range(725, 737):  # spacer paragraphs that held room for the floating figure
    if not tx(B[i]).strip() and i > 726:
        body.remove(B[i])

num = 6
els = []
for title, text, f in UIFIGS:
    els += figure(num, title, text, UI + f, maxh=6.2 if f.startswith("mobile") else 8)
    num += 1
replace(759, 820, els)


def heading(text):
    p = copy.deepcopy(B[822])
    ts = list(p.iter(wt))
    ts[0].text = text
    for t in ts[1:]:
        t.text = ""
    for x in list(p):
        if x.tag in (qn("w:bookmarkStart"), qn("w:bookmarkEnd")):
            p.remove(x)
    return p


h = [heading("System Architecture"), copy.deepcopy(B[823]), copy.deepcopy(B[823])] + figure(num, ARCH[0], ARCH[1], PNG + ARCH[2])
num += 1
for e in h:
    B[822].addprevious(e)
br = OxmlElement("w:p")


BLANK = copy.deepcopy(B[823])


def section(a, b, intro, items, tail=()):
    global num
    els = [copy.deepcopy(BLANK), copy.deepcopy(BLANK), body_par(intro)]
    for title, text, f in items:
        els += figure(num, title, f"Figure {num} " + text, PNG + f + ".png", maxh=7.9)
        num += 1
    replace(a, b, els + list(tail))


section(823, 826, ERD_INTRO, ERDS)


def matrix():
    tbl = copy.deepcopy(T[15]._tbl)
    rows = tbl.tr_lst
    hdr = copy.deepcopy(rows[0])
    tpl = copy.deepcopy(rows[1])
    for r in rows:
        tbl.remove(r)
    W = [1250, 1250, 1950, 2050, 1864]
    g = tbl.tblGrid
    for c in list(g):
        g.remove(c)
    for w in W:
        c = OxmlElement("w:gridCol")
        c.set(qn("w:w"), str(w))
        g.append(c)

    def mk(src, vals, head=False):
        tr = OxmlElement("w:tr")
        pr = OxmlElement("w:trPr")
        pr.append(OxmlElement("w:cantSplit"))
        if head:
            pr.append(OxmlElement("w:tblHeader"))
        tr.append(pr)
        for w, v in zip(W, vals):
            tc = copy.deepcopy(src.tc_lst[0 if head else 1])
            for p in tc.p_lst[1:]:
                tc.remove(p)
            tc.tcPr.find(qn("w:tcW")).set(qn("w:w"), str(w))
            ts = list(tc.iter(wt))
            ts[0].text = v
            for t in ts[1:]:
                t.text = ""
            for rp in tc.iter(qn("w:rPr")):
                for s in ("w:sz", "w:szCs"):
                    x = rp.find(qn(s))
                    if x is not None:
                        x.set(qn("w:val"), "18")
            for pp in tc.iter(qn("w:pPr")):
                j = pp.find(qn("w:jc"))
                if j is not None:
                    j.set(qn("w:val"), "left")
            tr.append(tc)
        return tr
    tbl.append(mk(hdr, ["Actor", "Subsystem", "Permitted Goals", "Authority or Scope Boundary", "Prerequisite"], True))
    for r in MATRIX:
        tbl.append(mk(tpl, r))
    return tbl


# manual table captions are renumbered below, so "Table 0" is only a placeholder
mcap = copy.deepcopy(B[868])
swap(mcap, "Table 11. Sign In Using a USM Institutional Account Use Case Specification", "Table 11. Actor Responsibilities Matrix")
sp = OxmlElement("w:p")
section(828, 862, UC_INTRO, USECASES, [body_par(MATRIX_INTRO), mcap, matrix(), sp])
section(1129, 1131, CLASS_INTRO, CLASSES)
section(1133, 1145, ACT_INTRO, ACTS)

# remove the two out-of-scope use case specifications with their captions and spacers
for n in (25, 37):
    t = T[14 + n]._tbl
    prev = t.getprevious()
    while not tx(prev).startswith("Table "):
        prev = prev.getprevious()
    nxt = t.getnext()
    body.remove(prev)
    while nxt is not None and nxt.tag == qn("w:p") and not tx(nxt).strip() and not any(x.tag == qn("w:br") for x in nxt.iter()):
        k = nxt.getnext()
        body.remove(nxt)
        nxt = k
    body.remove(t)

# Gantt: keep the paragraph that carries the section break, replace its floating image
g = B[1160]
drop_drawings(g)
g.addprevious(picture(PNG + "gantt.png"))
g.addprevious(caption(num, "Gantt Chart"))
if tx(B[1159]).strip() == "":
    body.remove(B[1159])
gantt_no = num

# references that are not cited anywhere in the text
for i in (1174, 1181, 1186, 1188, 1208, 1222, 1224):
    body.remove(B[i])
    k = B[i + 1]
    if k.tag == qn("w:p") and not tx(k).strip() and k.getparent() is not None and not any(x.tag.endswith(("}sectPr", "}drawing")) for x in k.iter()) and i != 1224:
        body.remove(k)

# ---------------------------------------------------------------- extra test cases
anchor = B[1508]
capsrc = B[1507]
ref = B[1509]
for head, title, goal, pre, steps, exp in NEWTESTS:
    els = []
    if head:
        hp = copy.deepcopy(B[1505])
        ts = list(hp.iter(wt))
        ts[0].text = head
        for t in ts[1:]:
            t.text = ""
        els += [copy.deepcopy(B[1506]), hp, copy.deepcopy(B[1506])]
    cp = copy.deepcopy(capsrc)
    ts = list(cp.iter(wt))
    ts[0].text = "Test Case No. " + title
    for t in ts[1:]:
        t.text = ""
    tb = copy.deepcopy(anchor)
    for row, val in zip(tb.tr_lst, [goal, pre, steps, exp]):
        tc = row.tc_lst[-1]
        ps = tc.p_lst
        vals = val if isinstance(val, list) else [val]
        tmpl = copy.deepcopy(ps[0])
        for p in ps:
            tc.remove(p)
        for v in vals:
            p = copy.deepcopy(tmpl)
            ts = list(p.iter(wt))
            ts[0].text = v
            for t in ts[1:]:
                t.text = ""
            tc.append(p)
    for e in els + [cp, tb]:
        ref.addprevious(e)
if True:  # regression template rows
    tb = T[116]._tbl
    rows = tb.tr_lst
    for lab in ("Build or Version:", "Test Environment and Conditions:", "Actual Result:", "Retest Status (Passed, Failed, or Needs Revision):", "Evidence Reference:", "Disposition:"):
        r = copy.deepcopy(rows[1])
        ts = list(r.tc_lst[0].iter(wt))
        ts[0].text = lab
        for t in ts[1:]:
            t.text = ""
        rows[-2].addprevious(r)

# ---------------------------------------------------------------- renumber use cases and tables


def ucmap(m):
    n = int(m.group(1))
    return f"UC-{n - (n > 25) - (n > 37):02d}"


for t in T[15:68]:
    for p in t._tbl.iter(qn("w:p")):
        s = tx(p)
        for phrase, repl in (("; UC-25 Create and Maintain HR-Domain Event", ""), ("; UC-37 Manage Faculty Staff Attendance Roster", "")):
            if phrase in s:
                swap(p, phrase, repl)
                s = tx(p)
        if "UC-" in s:
            new = re.sub(r"UC-(\d\d)", ucmap, s)
            if new != s:
                ts = list(p.iter(wt))
                rest = [t.text or "" for t in ts]
                ts[0].text = new
                for t in ts[1:]:
                    t.text = ""
k = 11
for e in body:
    if e.tag == qn("w:p"):
        s = tx(e)
        m = re.match(r"Table (\d+)\. (.*(Use Case Specification|Actor Responsibilities Matrix|Project Cost Estimate).*|Actor Resp.*)", s)
        if m and not list(e.iter(qn("w:fldSimple"))):
            old = f"Table {m.group(1)}."
            swap(e, old, f"Table {k}.")
            tabs.append((k, re.sub(r"^Table \d+\. ", "", tx(e))))
            k += 1
cost = k - 1
for e in body:
    if e.tag == qn("w:p") and tx(e).startswith("Table 64 presents"):
        swap(e, "Table 64", f"Table {cost}")

# ---------------------------------------------------------------- front matter
pages = json.load(open(HERE + "/pages.json")) if os.path.exists(HERE + "/pages.json") else {}


def fill(tbl, rows):
    tr = tbl._tbl.tr_lst
    tmpl = copy.deepcopy(tr[10])
    for r in tr:
        tbl._tbl.remove(r)
    for a, b, c in rows:
        r = copy.deepcopy(tmpl)
        for tc, v in zip(r.tc_lst, (a, b, c)):
            ts = list(tc.iter(wt))
            ts[0].text = str(v)
            for t in ts[1:]:
                t.text = ""
        tbl._tbl.append(r)


keep = [(int(r.cells[0].text), r.cells[1].text) for r in T[3].rows][:10]
keep[6:7] = [(7, "Development Software Requirement Specification")]
fill(T[3], [(a, b, pages.get(f"Table {a}", "0")) for a, b in keep + tabs])
F = [(1, "Current Process Diagram"), (2, "Proposed Process Diagram"), (3, "Conceptual Framework of Eventia"), (4, "Modified Waterfall Development Model for Eventia"), (5, "Proposed Deployment Diagram of Eventia")]
n = 6
for t in [x[0] for x in UIFIGS] + [ARCH[0]] + [x[0] for x in ERDS + USECASES + CLASSES + ACTS] + ["Gantt Chart"]:
    F.append((n, t))
    n += 1
assert n - 1 == gantt_no, (n, gantt_no)
fill(T[4], [(a, b, pages.get(f"Figure {a}", "0")) for a, b in F])


def toc_clone(src, text):
    p = copy.deepcopy(src)
    title = tx(src).split("\t")[0] if "\t" in tx(src) else tx(src)
    return p


def set_toc(p, title=None, page=None):
    ts = [t for t in p.iter(wt)]
    full = tx(p)
    m = re.match(r"^(.*?)([ivxl]+|\d+)?$", full)
    last = ts[-1]
    if page is not None and re.fullmatch(r"[\divxl]+", last.text or ""):
        last.text = str(page)
    if title:
        lead = [t for t in ts if t is not last]
        lead[0].text = title
        for t in lead[1:]:
            t.text = ""


toc = {}
for i in range(135, 174):
    ts = [t for t in B[i].iter(wt)]
    title = "".join(t.text or "" for t in ts[:-1])
    if not re.fullmatch(r"[\divxl]+", (ts[-1].text or "")):
        m = re.match(r"(.*?)([ivxl]+|\d+)$", tx(B[i]))
        misses.append(("TOC", i, tx(B[i])))
    toc[title.strip()] = B[i]
for src, title, before in (("Research and Knowledge Gap", "Functional Testing and Quality Assurance", "Research and Knowledge Gap"), ("Class Diagram", "Use Case Specification", "Class Diagram"), ("Entity Relationship Diagram", "System Architecture", "Entity Relationship Diagram")):
    p = copy.deepcopy(toc[src])
    set_toc(p, title)
    toc[before].addprevious(p)
    toc[title] = p
for t, p in toc.items():
    if "TOC " + t in pages:
        set_toc(p, page=pages["TOC " + t])

SA = next(e for e in body if e.tag == qn("w:p") and tx(e) == "System Architecture" and "instrText" not in "".join(x.tag for x in e.iter()))
for k, (title, h_el) in enumerate((("Functional Testing and Quality Assurance", B[439]), ("System Architecture", SA), ("Entity Relationship Diagram", B[822]), ("Use Case Diagram", B[827]), ("Use Case Specification", B[864]))):
    nm = f"_TocEventia{k}"
    for tag in ("w:bookmarkStart", "w:bookmarkEnd"):
        bm = OxmlElement(tag)
        bm.set(qn("w:id"), str(9000 + k))
        if tag == "w:bookmarkStart":
            bm.set(qn("w:name"), nm)
            h_el.insert(1 if h_el.find(qn("w:pPr")) is not None else 0, bm)
        else:
            h_el.append(bm)
    for it in toc[title].iter(qn("w:instrText")):
        if "PAGEREF" in it.text:
            it.text = rf" PAGEREF {nm} \h "

ap = [e for e in body if e.tag == qn("w:p") and tx(e).startswith("Appendix C.")][-1]
q = ap.getprevious()
while q is not None and q.tag == qn("w:p") and not tx(q):
    nx = q.getprevious()
    if nx.tag != qn("w:tbl") and not any(x.tag.endswith(("}sectPr", "}fldChar", "}bookmarkStart", "}drawing")) or x.get(qn("w:type")) == "page" for x in q.iter()):
        body.remove(q)
    elif nx.tag == qn("w:tbl") or any(x.tag.endswith("}sectPr") for x in q.iter()):
        pp = q.get_or_add_pPr()
        for sp in pp.findall(qn("w:spacing")):
            pp.remove(sp)
        sp = OxmlElement("w:spacing")
        for k, v in (("before", "0"), ("after", "0"), ("line", "20"), ("lineRule", "exact")):
            sp.set(qn("w:" + k), v)
        pp.insert_element_before(sp, "w:ind", "w:contextualSpacing", "w:jc", "w:textDirection", "w:textAlignment", "w:outlineLvl", "w:divId", "w:cnfStyle", "w:rPr", "w:sectPr")
    q = nx
# ---------------------------------------------------------------- drop unreferenced media and save
xml = docx.oxml.xmlchemy.serialize_for_reading(d.element) if hasattr(docx.oxml.xmlchemy, "serialize_for_reading") else ""
used = set(re.findall(r'r:(?:embed|id|link|pict)="(rId\d+)"', xml))
for rid, rel in list(d.part.rels.items()):
    if rel.reltype.endswith("/image") and rid not in used:
        del d.part.rels[rid]
# unique drawing ids
for i, e in enumerate(d.element.iter(qn("wp:docPr")), 1):
    e.set("id", str(i))
out = DOC + "/Outline_Softbound_Final.docx"
d.save(out)
json.dump({"tables": keep + tabs, "figures": F, "toc": list(toc)}, open(HERE + "/index.json", "w"), indent=0)
print("saved; figures", gantt_no, "cost table", cost)
for m in misses:
    print("MISS", m)

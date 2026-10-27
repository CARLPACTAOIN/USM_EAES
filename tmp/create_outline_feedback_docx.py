from pathlib import Path

from docx import Document
from docx.enum.section import WD_SECTION
from docx.enum.table import WD_CELL_VERTICAL_ALIGNMENT, WD_TABLE_ALIGNMENT
from docx.enum.text import WD_ALIGN_PARAGRAPH, WD_BREAK, WD_LINE_SPACING
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Cm, Inches, Pt, RGBColor


ROOT = Path(__file__).resolve().parents[1]
OUTPUT = ROOT / "docs" / "Outline_Defense_Feedback_Discussion_Paper.docx"

NAVY = "17365D"
PALE_BLUE = "EAF1F8"
PALE_GRAY = "F4F5F7"
MID_GRAY = "D9D9D9"
TEXT_GRAY = RGBColor(68, 68, 68)


def set_cell_shading(cell, fill):
    tc_pr = cell._tc.get_or_add_tcPr()
    shd = tc_pr.find(qn("w:shd"))
    if shd is None:
        shd = OxmlElement("w:shd")
        tc_pr.append(shd)
    shd.set(qn("w:fill"), fill)


def set_cell_margins(cell, top=110, start=120, bottom=110, end=120):
    tc = cell._tc
    tc_pr = tc.get_or_add_tcPr()
    tc_mar = tc_pr.first_child_found_in("w:tcMar")
    if tc_mar is None:
        tc_mar = OxmlElement("w:tcMar")
        tc_pr.append(tc_mar)
    for margin, value in (("top", top), ("start", start), ("bottom", bottom), ("end", end)):
        node = tc_mar.find(qn(f"w:{margin}"))
        if node is None:
            node = OxmlElement(f"w:{margin}")
            tc_mar.append(node)
        node.set(qn("w:w"), str(value))
        node.set(qn("w:type"), "dxa")


def set_table_borders(table, color=MID_GRAY, size="6"):
    tbl_pr = table._tbl.tblPr
    borders = tbl_pr.find(qn("w:tblBorders"))
    if borders is None:
        borders = OxmlElement("w:tblBorders")
        tbl_pr.append(borders)
    for edge in ("top", "left", "bottom", "right", "insideH", "insideV"):
        element = borders.find(qn(f"w:{edge}"))
        if element is None:
            element = OxmlElement(f"w:{edge}")
            borders.append(element)
        element.set(qn("w:val"), "single")
        element.set(qn("w:sz"), size)
        element.set(qn("w:space"), "0")
        element.set(qn("w:color"), color)


def repeat_table_header(row):
    tr_pr = row._tr.get_or_add_trPr()
    tbl_header = OxmlElement("w:tblHeader")
    tbl_header.set(qn("w:val"), "true")
    tr_pr.append(tbl_header)


def prevent_row_split(row):
    tr_pr = row._tr.get_or_add_trPr()
    cant_split = OxmlElement("w:cantSplit")
    tr_pr.append(cant_split)


def set_run_font(run, name, size=None, bold=None, color=None, italic=None):
    run.font.name = name
    run._element.get_or_add_rPr().get_or_add_rFonts().set(qn("w:ascii"), name)
    run._element.get_or_add_rPr().get_or_add_rFonts().set(qn("w:hAnsi"), name)
    if size is not None:
        run.font.size = Pt(size)
    if bold is not None:
        run.bold = bold
    if italic is not None:
        run.italic = italic
    if color is not None:
        run.font.color.rgb = color


def add_page_field(paragraph):
    paragraph.add_run("Page ")
    run = paragraph.add_run()
    begin = OxmlElement("w:fldChar")
    begin.set(qn("w:fldCharType"), "begin")
    instr = OxmlElement("w:instrText")
    instr.set(qn("xml:space"), "preserve")
    instr.text = " PAGE "
    separate = OxmlElement("w:fldChar")
    separate.set(qn("w:fldCharType"), "separate")
    text = OxmlElement("w:t")
    text.text = "1"
    end = OxmlElement("w:fldChar")
    end.set(qn("w:fldCharType"), "end")
    run._r.extend([begin, instr, separate, text, end])


def add_paragraph(doc, text="", style=None, bold_lead=None, keep=False):
    paragraph = doc.add_paragraph(style=style)
    if bold_lead and text.startswith(bold_lead):
        lead = paragraph.add_run(bold_lead)
        lead.bold = True
        paragraph.add_run(text[len(bold_lead):])
    else:
        paragraph.add_run(text)
    paragraph.paragraph_format.keep_with_next = keep
    return paragraph


def add_bullets(doc, items, level=0):
    for item in items:
        paragraph = doc.add_paragraph(style="List Bullet" if level == 0 else "List Bullet 2")
        paragraph.add_run(item)


def add_numbered(doc, items):
    for number, item in enumerate(items, start=1):
        paragraph = doc.add_paragraph()
        paragraph.paragraph_format.left_indent = Cm(0.65)
        paragraph.paragraph_format.first_line_indent = Cm(-0.65)
        paragraph.paragraph_format.space_after = Pt(3)
        number_run = paragraph.add_run(f"{number}.  ")
        number_run.bold = False
        paragraph.add_run(item)


def remove_paragraph_border(paragraph_or_style):
    p_pr = paragraph_or_style._element.get_or_add_pPr()
    border = p_pr.find(qn("w:pBdr"))
    if border is not None:
        p_pr.remove(border)


def add_decision_line(doc):
    paragraph = doc.add_paragraph()
    paragraph.paragraph_format.space_before = Pt(5)
    paragraph.paragraph_format.space_after = Pt(2)
    run = paragraph.add_run("Panel or adviser direction   [ ] Accept   [ ] Revise   [ ] Do not pursue   [ ] Defer")
    run.bold = True
    paragraph = doc.add_paragraph("Notes  __________________________________________________________________________________")
    paragraph.paragraph_format.space_after = Pt(2)
    doc.add_paragraph("________________________________________________________________________________________")


items = [
    {
        "id": "OF 01",
        "title": "QR Identity and Duplicate Names",
        "status": "Recommended",
        "feedback": (
            "The panel asked how the system would distinguish two students who have the same full name and program if those details are contained in the QR code."
        ),
        "basis": (
            "PRD Section 3.1 hydrates a student identifier and a unique QR value together with the student's name and program. The backend currently enforces uniqueness for the registered QR value and resolves attendance through that value. Name and program are therefore intended for display, not as the canonical identity key."
        ),
        "assessment": (
            "The concern is valid if the QR payload is only a combination of name and program. Rarity cannot serve as a uniqueness guarantee. A stable institutional student number or an opaque random identifier should identify the student. Personal details should be displayed only after a successful lookup and should not be the basis of identity matching."
        ),
        "recommendation": (
            "Treat the complete QR value as an opaque, unique identifier mapped to one canonical user record. If EAES registers an existing physical ID QR, it should preserve the complete raw value, enforce one QR to one active person, and require a controlled correction when an ID is replaced or registered to the wrong account."
        ),
        "questions": [
            "What information does the university's physical ID QR actually encode?",
            "Is the institutional student number guaranteed to be unique and stable?",
            "Will EAES only register existing physical IDs, or will it generate its own QR codes?",
            "Who may correct a replaced, duplicated, or incorrectly registered QR?",
        ],
        "evidence": [
            "Students with the same name and program can register distinct QR values.",
            "A QR already assigned to one account cannot silently be assigned to another.",
            "Scanner matching never uses name and program as the canonical identity.",
        ],
    },
    {
        "id": "OF 02",
        "title": "Evaluation and Attendance Validity",
        "status": "Decision required",
        "feedback": (
            "The panel advised that attendance should not be invalidated merely because a student did not answer an evaluation, particularly if evaluation is optional under institutional practice."
        ),
        "basis": (
            "This feedback conflicts with Epic 5 of the current PRD. The implemented evaluation gate initially leaves resolved attendance invalid and validates it after evaluation submission. The progress audit records this behavior as delivered."
        ),
        "assessment": (
            "If evaluation is officially optional, attendance and evaluation completion should be recorded as independent facts. Attendance validity should depend on eligible participation, valid time in and time out evidence, event and session rules, and authorized corrections. Evaluation completion should be reported separately as a response indicator."
        ),
        "recommendation": (
            "Remove the mandatory evaluation gate after formal confirmation. Continue to offer the evaluation after the event, encourage participation through reminders, and report the evaluation response rate without changing genuine attendance. This requires a coordinated PRD, data, interface, analytics, export, and test revision."
        ),
        "questions": [
            "Can OSA or the adviser formally confirm that event evaluation is optional?",
            "Must evaluation always remain optional, or may an organizer require it for a particular event?",
            "What exact conditions should make an attendance record valid after the gate is removed?",
            "Should existing records invalid only because of a missing evaluation be migrated?",
        ],
        "evidence": [
            "Qualified attendance becomes valid without an evaluation submission.",
            "Submitting or skipping an evaluation does not alter attendance facts.",
            "Evaluation response rate is shown separately in reports and analytics.",
        ],
    },
    {
        "id": "OF 03",
        "title": "Removal of Artificial Intelligence Features",
        "status": "Decision required",
        "feedback": (
            "The panel raised reliability, privacy, and deployment concerns related to the artificial intelligence components and suggested removing them from the system."
        ),
        "basis": (
            "PRD Section 6 currently specifies AI sentiment analysis and a natural language analytics assistant. The implementation includes provider integrations, queued sentiment jobs, AI insight interfaces, configuration, routes, and tests."
        ),
        "assessment": (
            "Removing AI is a defensible scope reduction. The core system can deliver proposal processing, attendance, evaluation collection, and deterministic reporting without sending evaluation text to an external model. Removal also reduces secret management, quota, cost, reliability, and privacy risks during deployment."
        ),
        "recommendation": (
            "Remove both AI sentiment analysis and the natural language analytics assistant from the approved product unless the panel identifies a specific required use. Retain ordinary evaluation summaries, response rates, score distributions, filters, and exports. Avoid leaving a feature presented as available when it merely fails gracefully without an API key."
        ),
        "questions": [
            "Is removal a formal panel requirement or a recommendation for simplification?",
            "Does removal cover both sentiment analysis and the analytics assistant?",
            "Do any objectives, diagrams, screenshots, or research claims depend on AI?",
            "Must historical sentiment fields be retained for compatibility?",
        ],
        "evidence": [
            "Core reports operate without an AI provider or API key.",
            "Evaluation comments are not transmitted to an external AI service.",
            "PRD, manuscript, interfaces, scheduler hooks, configuration, and tests reflect the same scope.",
        ],
    },
    {
        "id": "OF 04",
        "title": "Trusted Scanner Time and Clock Manipulation",
        "status": "Recommended",
        "feedback": (
            "The panel suggested a monotonic clock on the mobile scanner to prevent operators from manipulating attendance by changing the device date or time."
        ),
        "basis": (
            "The scanner presently captures the device wall clock and submits the captured timestamp. The backend validates the timestamp against authorized event and session windows, but an offline wall clock can still be altered before capture."
        ),
        "assessment": (
            "A monotonic clock is useful for detecting changes and measuring elapsed duration, but it does not know the actual date and time. It may also reset after process or device restart. It should therefore support a trusted-time design rather than replace calendar time by itself."
        ),
        "recommendation": (
            "At scanner activation or the latest online contact, store a server-issued UTC time anchor together with a platform-backed monotonic elapsed-time value. During offline capture, estimate event time from the trusted anchor and elapsed duration, compare it with the wall clock, and record drift or clock-change evidence. Suspicious records should follow an explicit reject, quarantine, or review policy rather than being silently discarded."
        ),
        "questions": [
            "Must the scanner continue capturing after a device reboot while offline?",
            "How much clock drift is acceptable before a warning or review is triggered?",
            "Should suspicious timestamps be rejected, quarantined, or accepted with an audit flag?",
            "Which Android and iOS monotonic APIs will be supported?",
        ],
        "evidence": [
            "Changing the wall clock during an active session is detected.",
            "Legitimate offline scans retain defensible event-relative time.",
            "Reboot, stale-anchor, and reconnection behavior is explicitly tested and documented.",
        ],
    },
    {
        "id": "OF 05",
        "title": "Multi Scanner Synchronization and Reconciliation",
        "status": "Recommended",
        "feedback": (
            "The panel asked what happens when a student scans at Gate 1 at 8:00 AM, scans again at Gate 2 at 8:30 AM, and the Gate 2 device synchronizes first. It also suggested a staging panel that waits for all phones before backend processing."
        ),
        "basis": (
            "PRD Section 3.3 and Epic 4 use Earliest In and Latest Out resolution. Raw scans are retained, ordered by capture time, and recomputed into canonical attendance. Separate offline devices cannot always know about each other's captures, so both records may legitimately reach the backend."
        ),
        "assessment": (
            "If both records are time-in scans, the 8:30 record may appear first temporarily, but the later arrival of the 8:00 record changes canonical time-in to 8:00. Upload order does not determine the final value. A strict processing barrier would be fragile because a lost or damaged device could block the entire event indefinitely."
        ),
        "recommendation": (
            "Continue incremental backend processing and add a reconciliation dashboard rather than an absolute synchronization barrier. The dashboard should show every assigned scanner, last contact, last successful synchronization, pending and failed counts, unresolved scans, grace deadline, and a ready or needs-attention state. Reports may remain provisional until reconciliation or an authorized finalization."
        ),
        "questions": [
            "Should finalization occur automatically at the grace deadline or require an organizer?",
            "Who may mark a lost or failed scanner as waived?",
            "Can finalized attendance be reopened after an authorized late recovery?",
            "What conditions establish that all scanners have been accounted for?",
        ],
        "evidence": [
            "Synchronizing 8:30 before 8:00 still produces an official time-in of 8:00.",
            "Concurrent or replayed batches do not create conflicting canonical records.",
            "A missing phone does not permanently block event processing.",
        ],
    },
    {
        "id": "OF 06",
        "title": "Failure to Synchronize a Scanner Device",
        "status": "Clarification required",
        "feedback": (
            "The panel asked what happens when a mobile scanner cannot synchronize its captured attendance records."
        ),
        "basis": (
            "The scanner stores pending and failed records in local SQLite, retries synchronization, and does not clean up while unsynchronized scans remain. It warns the operator not to uninstall the application. Data that exists only on a phone cannot reach the backend if that phone is permanently lost, reset, damaged, or cleared."
        ),
        "assessment": (
            "Temporary network or server failure should retain records locally and permit idempotent retries. App restart should restore the saved scanner session and pending records. Permanent device loss requires a documented escalation because local-only records may be unrecoverable unless a separate encrypted recovery mechanism is approved."
        ),
        "recommendation": (
            "Define an operational reconciliation procedure with a sync-grace period, responsible officer, per-device status, retry guidance, lost-device escalation, and authorized manual correction. Consider an encrypted export only if its privacy, key management, import deduplication, and chain-of-custody requirements can be justified."
        ),
        "questions": [
            "What is the maximum synchronization grace period?",
            "Who must verify that every assigned device has reconciled?",
            "Is an encrypted recovery export required, or is controlled device custody sufficient?",
            "What manual correction process applies when recovery is impossible?",
        ],
        "evidence": [
            "Temporary failures retain committed scans and retry without duplicates.",
            "Operators can see the exact pending or failed state and required action.",
            "No unsynchronized record is silently deleted at event end.",
        ],
    },
    {
        "id": "OF 07",
        "title": "Deployment Specifications Diagram and Fallback",
        "status": "Decision required",
        "feedback": (
            "The panel requested deployment specifications, a deployment diagram, and fallback procedures because the system is expected to be deployed."
        ),
        "basis": (
            "The repository already includes deployment hardening guidance, production environment settings, queue-worker configuration, Redis production guidance, a database-queue local fallback, deployment checks, and tests. The manuscript may not yet present this information as a formal deployment design."
        ),
        "assessment": (
            "The extent of the manuscript addition should be confirmed with the adviser. A bounded deployment section can describe the actual topology, capacity assumptions, security, backups, queue behavior, recovery, and offline operation without turning the study into a separate infrastructure project. The paper should not claim successful production deployment until it has been performed and verified."
        ),
        "recommendation": (
            "If deployment documentation remains required, add a topology diagram covering clients, scanners, HTTPS web and API access, Laravel, PostgreSQL, Redis and queue workers, scheduled jobs, file storage, monitoring, and backup storage. State minimum and recommended specifications and distinguish local demo, staging, deployment-ready, and production environments."
        ),
        "questions": [
            "Is live production deployment an acceptance requirement or a recommendation?",
            "What hosting platform, budget, and domain are available?",
            "Who will own backups, credentials, monitoring, and maintenance after turnover?",
            "Is a deployment-ready design sufficient if hosting would delay the manuscript?",
        ],
        "evidence": [
            "The diagram matches the actual deployed or deployment-ready architecture.",
            "Specifications identify realistic database, queue, storage, and network requirements.",
            "Backup, restore, rollback, and degraded-operation steps are testable.",
        ],
    },
    {
        "id": "OF 08",
        "title": "Use Case Diagram Structure",
        "status": "Documentation revision",
        "feedback": (
            "The panel found the use case diagram confusing and advised grouping by actor or subsystem without merging actors that have different roles."
        ),
        "basis": (
            "The current documentation uses six smaller diagrams but still combines several materially different roles, including Student and Faculty Attendee, Academic Unit and Office Admin, Chief Security and Venue Custodian, and broad Institutional Approver groupings."
        ),
        "assessment": (
            "Grouping by subsystem is likely the clearest approach for a system with many actors, provided each role remains distinct. Actor generalization should be used only when the actors genuinely inherit the same use cases. Internal mechanics such as writing audit rows or running background resolution generally belong in activity, sequence, or component diagrams rather than the user-facing use case view."
        ),
        "recommendation": (
            "Redraw the use cases by subsystem: identity and self-service; officer governance; event and PPA proposal; institutional approval and digital permit; scanner assignment and attendance; and evaluation, analytics, and reporting. Keep separate actors where permissions or decisions differ."
        ),
        "questions": [
            "Does the panel prefer one diagram per subsystem or one diagram per primary actor?",
            "Which actor generalizations, if any, are acceptable to the panel?",
            "Should background system behavior be moved to activity or sequence diagrams?",
        ],
        "evidence": [
            "No combined actor label hides materially different authority.",
            "Every actor association is explainable from the role map and workflow.",
            "Each diagram has a clear boundary and remains readable when printed.",
        ],
    },
    {
        "id": "OF 09",
        "title": "Venue Confirmation and Approval Workflow",
        "status": "Clarification required",
        "feedback": (
            "The panel was unclear about who approves the venue, when that approval occurs, and how it relates to proposal and permit approval."
        ),
        "basis": (
            "Epic 2 currently distinguishes external venue confirmation, the internal proposal and permit workflow, and an optional Venue Custodian task. Organizer proposals provide venue confirmation evidence before submission; participant organizations inherit the parent venue; and the first release does not promise a reservation calendar or reservation guarantee."
        ),
        "assessment": (
            "The likely source of confusion is that three different actions are all being described as venue approval. They should be named separately: venue availability confirmation, proposal and permit approval, and venue-use acknowledgement or custodian action."
        ),
        "recommendation": (
            "For the first release, use the simplest institutionally accurate sequence: the organizer obtains external venue confirmation, records the evidence in the Canonical PPA Packet, and submits the proposal and permit for review. Add a separate Venue Custodian decision only if the institution confirms that it is a real required step. Preserve the existing venue-amendment route when an approved event changes venue."
        ),
        "questions": [
            "Which office actually confirms or approves each venue?",
            "Does confirmation occur before proposal submission, after permit approval, or both?",
            "Does the custodian approve venue use or merely acknowledge the approved permit?",
            "How do on-campus, off-campus, and post-approval venue changes differ?",
        ],
        "evidence": [
            "One numbered workflow names the actor, input, decision, output, and next step.",
            "The manuscript distinguishes confirmation, permit approval, and custodian action.",
            "Participant organizations do not duplicate the organizer's venue process.",
        ],
    },
    {
        "id": "OF 10",
        "title": "Application Crash and Data Retention",
        "status": "Testing required",
        "feedback": (
            "The panel asked how much attendance data would be retained if the scanner application crashed and recommended simulated crash testing."
        ),
        "basis": (
            "The scanner inserts each captured record into SQLite before reporting a successful save. Committed rows should survive a crash, force-stop, or process restart. Saved scanner-session information supports offline reopening, and pending records remain available for synchronization."
        ),
        "assessment": (
            "A crash before the current SQLite transaction commits can lose that one in-progress capture. A crash after commit should retain it. An interrupted upload should recover through local status tracking and server idempotency. Uninstalling, clearing application data, storage corruption, or losing the phone can destroy unsynchronized local-only records."
        ),
        "recommendation": (
            "Add automated and physical-device tests for force-stop after capture, force-stop during upload, device restart while offline, database write failure, completed-event cleanup with pending records, and corrupted local storage. The manuscript should report the precise durability boundary as committed SQLite records, not merely QR images seen by the camera."
        ),
        "questions": [
            "Does the study require automated evidence, a physical-device test, or both?",
            "Which crash and device-loss scenarios must be reported in the manuscript?",
            "Is a recovery export justified for catastrophic local storage failure?",
        ],
        "evidence": [
            "A confirmed offline scan remains pending after force-stop and restart.",
            "Interrupted synchronization loses no committed scan and creates no duplicate attendance.",
            "The interface never confirms a scan before durable local storage succeeds.",
        ],
    },
    {
        "id": "OF 11",
        "title": "Chapter One Scope and Length",
        "status": "Decision required",
        "feedback": (
            "The panel indicated that Chapter One contains unnecessary material or is too long but did not identify the specific passages to remove."
        ),
        "basis": (
            "The comment is not specific enough to support indiscriminate deletion. Chapter One still needs to establish the institutional problem, affected users, evidence of the gap, objectives, scope, limitations, and essential terms."
        ),
        "assessment": (
            "Revision should be purpose-based rather than driven only by page count. Repeated problem statements, detailed implementation, architecture, algorithms, database design, generic technology discussion, feature marketing, unsupported claims, and duplicated literature are likely candidates for condensation or relocation."
        ),
        "recommendation": (
            "Ask the panel or adviser to identify the sections that felt excessive and confirm the expected length. Then audit each paragraph against a clear purpose: establish the problem, justify the project, state the objectives, or define scope and limitations. Move technical detail to the appropriate later chapter instead of deleting necessary context."
        ),
        "questions": [
            "Which exact sections does the panel consider unnecessary?",
            "Is there a required page or word range for Chapter One?",
            "Which manuscript file is the authoritative current draft?",
            "Do the final scope decisions on evaluation, AI, deployment, and venue require Chapter One revisions?",
        ],
        "evidence": [
            "Every remaining subsection has a distinct purpose tied to the problem or objectives.",
            "Repeated and misplaced technical content is removed or relocated.",
            "Scope statements match the panel's final decisions.",
        ],
    },
]


doc = Document()
section = doc.sections[0]
section.page_width = Cm(21.0)
section.page_height = Cm(29.7)
section.top_margin = Cm(2.2)
section.bottom_margin = Cm(2.0)
section.left_margin = Cm(2.3)
section.right_margin = Cm(2.1)
section.header_distance = Cm(1.0)
section.footer_distance = Cm(1.0)
section.different_first_page_header_footer = True

styles = doc.styles
normal = styles["Normal"]
normal.font.name = "Times New Roman"
normal._element.rPr.rFonts.set(qn("w:ascii"), "Times New Roman")
normal._element.rPr.rFonts.set(qn("w:hAnsi"), "Times New Roman")
normal.font.size = Pt(10.5)
normal.font.color.rgb = RGBColor(0, 0, 0)
normal.paragraph_format.space_after = Pt(6)
normal.paragraph_format.line_spacing = 1.12
normal.paragraph_format.alignment = WD_ALIGN_PARAGRAPH.JUSTIFY

title_style = styles["Title"]
title_style.font.name = "Arial"
title_style._element.rPr.rFonts.set(qn("w:ascii"), "Arial")
title_style._element.rPr.rFonts.set(qn("w:hAnsi"), "Arial")
title_style.font.size = Pt(25)
title_style.font.bold = True
title_style.font.color.rgb = RGBColor(0, 0, 0)
title_style.paragraph_format.space_after = Pt(12)
title_style.paragraph_format.alignment = WD_ALIGN_PARAGRAPH.CENTER
remove_paragraph_border(title_style)

for style_name, size, before, after in (
    ("Heading 1", 16, 16, 8),
    ("Heading 2", 11.5, 10, 4),
    ("Heading 3", 10.5, 8, 3),
):
    style = styles[style_name]
    style.font.name = "Arial"
    style._element.rPr.rFonts.set(qn("w:ascii"), "Arial")
    style._element.rPr.rFonts.set(qn("w:hAnsi"), "Arial")
    style.font.size = Pt(size)
    style.font.bold = True
    style.font.color.rgb = RGBColor(0, 0, 0)
    style.paragraph_format.space_before = Pt(before)
    style.paragraph_format.space_after = Pt(after)
    style.paragraph_format.keep_with_next = True

for list_style in ("List Bullet", "List Bullet 2", "List Number"):
    styles[list_style].font.name = "Times New Roman"
    styles[list_style]._element.rPr.rFonts.set(qn("w:ascii"), "Times New Roman")
    styles[list_style]._element.rPr.rFonts.set(qn("w:hAnsi"), "Times New Roman")
    styles[list_style].font.size = Pt(10.5)
    styles[list_style].paragraph_format.space_after = Pt(3)

# Header and footer for pages after the cover.
header_p = section.header.paragraphs[0]
header_p.text = "USM Event Attendance and Evaluation System    Outline Defense Feedback"
header_p.alignment = WD_ALIGN_PARAGRAPH.CENTER
for run in header_p.runs:
    set_run_font(run, "Arial", 8.5, color=TEXT_GRAY)

footer_p = section.footer.paragraphs[0]
footer_p.alignment = WD_ALIGN_PARAGRAPH.CENTER
add_page_field(footer_p)
for run in footer_p.runs:
    set_run_font(run, "Arial", 8.5, color=TEXT_GRAY)

# Cover page.
doc.add_paragraph().paragraph_format.space_after = Pt(42)
eyebrow = doc.add_paragraph()
eyebrow.alignment = WD_ALIGN_PARAGRAPH.CENTER
eyebrow.paragraph_format.space_after = Pt(14)
run = eyebrow.add_run("USM EVENT ATTENDANCE AND EVALUATION SYSTEM")
set_run_font(run, "Arial", 10, bold=True, color=TEXT_GRAY)

title = doc.add_paragraph(style="Title")
title.add_run("Outline Defense Feedback\nDiscussion Paper")
remove_paragraph_border(title)

subtitle = doc.add_paragraph()
subtitle.alignment = WD_ALIGN_PARAGRAPH.CENTER
subtitle.paragraph_format.space_after = Pt(26)
run = subtitle.add_run("Organized concerns preliminary assessments and decision questions")
set_run_font(run, "Times New Roman", 13, italic=True)

meta = doc.add_table(rows=4, cols=2)
meta.alignment = WD_TABLE_ALIGNMENT.CENTER
meta.autofit = False
meta.columns[0].width = Cm(4.2)
meta.columns[1].width = Cm(9.2)
meta_data = [
    ("Purpose", "Panel and adviser consultation"),
    ("Document status", "For deliberation; no proposed change is final until approved"),
    ("Project basis", "PRD V1 and the current implementation progress audit"),
    ("Date prepared", "26 October 2026"),
]
for idx, (label, value) in enumerate(meta_data):
    row = meta.rows[idx]
    prevent_row_split(row)
    row.cells[0].text = label
    row.cells[1].text = value
    set_cell_shading(row.cells[0], PALE_BLUE)
    for cell in row.cells:
        set_cell_margins(cell, 130, 150, 130, 150)
        cell.vertical_alignment = WD_CELL_VERTICAL_ALIGNMENT.CENTER
        for paragraph in cell.paragraphs:
            paragraph.paragraph_format.space_after = Pt(0)
            paragraph.alignment = WD_ALIGN_PARAGRAPH.LEFT
            for cell_run in paragraph.runs:
                set_run_font(cell_run, "Arial" if cell is row.cells[0] else "Times New Roman", 10, bold=cell is row.cells[0])
set_table_borders(meta)

cover_note = doc.add_paragraph()
cover_note.paragraph_format.space_before = Pt(34)
cover_note.alignment = WD_ALIGN_PARAGRAPH.CENTER
run = cover_note.add_run(
    "This paper separates confirmed system behavior from tentative panel recommendations so that each concern can be decided and addressed individually."
)
set_run_font(run, "Times New Roman", 10.5, italic=True, color=TEXT_GRAY)

doc.add_page_break()

doc.add_heading("Purpose and Scope", level=1)
add_paragraph(
    doc,
    "This discussion paper organizes the concerns raised during the outline defense of the USM Event Attendance and Evaluation System. It is intended to support a focused consultation with the panel and adviser. Each item states the concern, identifies the current project basis, provides a preliminary technical assessment, proposes a direction for discussion, and lists the evidence that would be required if the recommendation is adopted.",
)
add_paragraph(
    doc,
    "The recommendations in this paper are not yet changes to the approved product requirements. Items involving evaluation, artificial intelligence, deployment scope, or other existing requirements must be formally confirmed before the PRD, manuscript, implementation, or progress audit is revised.",
)

doc.add_heading("Principal Decisions Requested", level=1)
add_numbered(
    doc,
    [
        "Confirm whether evaluation is optional and must be separated from attendance validity.",
        "Confirm whether both AI sentiment analysis and the natural language analytics assistant should be removed.",
        "Determine whether live production deployment is required or whether a deployment-ready design is sufficient.",
        "Define the institution's actual venue confirmation and approval sequence.",
        "Identify the specific Chapter One material that should be shortened or relocated.",
    ],
)

doc.add_heading("Recommended Consultation Sequence", level=1)
add_numbered(
    doc,
    [
        "Resolve scope decisions on evaluation, AI, and deployment.",
        "Resolve attendance-integrity concerns covering QR identity, trusted time, multi-scanner reconciliation, failed synchronization, and crash retention.",
        "Clarify the venue workflow and responsible institutional actors.",
        "Revise the use case diagrams and Chapter One after the final scope is known.",
    ],
)
add_paragraph(
    doc,
    "This order reduces rework because the first three decisions affect objectives, scope statements, diagrams, system behavior, testing, deployment requirements, and several manuscript sections.",
)

doc.add_page_break()
summary_heading = doc.add_heading("Feedback Summary", level=1)
summary_heading.paragraph_format.space_before = Pt(0)
summary = doc.add_table(rows=1, cols=4)
summary.alignment = WD_TABLE_ALIGNMENT.CENTER
summary.autofit = False
summary.columns[0].width = Cm(1.5)
summary.columns[1].width = Cm(4.4)
summary.columns[2].width = Cm(8.1)
summary.columns[3].width = Cm(2.8)
headers = ["Item", "Concern", "Preliminary direction", "Status"]
for idx, header in enumerate(headers):
    cell = summary.rows[0].cells[idx]
    cell.text = header
    set_cell_shading(cell, NAVY)
    set_cell_margins(cell, 120, 120, 120, 120)
    cell.vertical_alignment = WD_CELL_VERTICAL_ALIGNMENT.CENTER
    for paragraph in cell.paragraphs:
        paragraph.alignment = WD_ALIGN_PARAGRAPH.CENTER
        paragraph.paragraph_format.space_after = Pt(0)
        for run in paragraph.runs:
            set_run_font(run, "Arial", 9, bold=True, color=RGBColor(255, 255, 255))
repeat_table_header(summary.rows[0])

summary_directions = [
    "Use a unique QR value; never identify a student by name and program.",
    "Separate optional evaluation completion from attendance validity.",
    "Remove AI while preserving deterministic evaluation analytics.",
    "Combine server time anchoring with monotonic elapsed time and drift evidence.",
    "Keep incremental EILO processing and add scanner reconciliation visibility.",
    "Define retry, grace-period, lost-device, and manual-correction procedures.",
    "Confirm required deployment scope and document the actual topology and fallback.",
    "Redraw by subsystem while keeping actors with different authority separate.",
    "Separate venue confirmation, permit approval, and custodian action.",
    "Test committed-scan retention across crash, restart, and interrupted sync.",
    "Request specific guidance, then remove repetition and misplaced technical detail.",
]
for row_idx, (item, direction) in enumerate(zip(items, summary_directions), start=1):
    cells = summary.add_row().cells
    values = [item["id"], item["title"], direction, item["status"]]
    for col_idx, value in enumerate(values):
        cells[col_idx].text = value
        set_cell_margins(cells[col_idx], 110, 120, 110, 120)
        cells[col_idx].vertical_alignment = WD_CELL_VERTICAL_ALIGNMENT.CENTER
        if row_idx % 2 == 0:
            set_cell_shading(cells[col_idx], PALE_GRAY)
        for paragraph in cells[col_idx].paragraphs:
            paragraph.paragraph_format.space_after = Pt(0)
            paragraph.paragraph_format.line_spacing = 1.0
            paragraph.alignment = WD_ALIGN_PARAGRAPH.CENTER if col_idx in (0, 3) else WD_ALIGN_PARAGRAPH.LEFT
            for run in paragraph.runs:
                set_run_font(run, "Arial" if col_idx in (0, 3) else "Times New Roman", 8.3, bold=col_idx == 0)
    prevent_row_split(summary.rows[-1])
set_table_borders(summary)

doc.add_page_break()
doc.add_heading("Detailed Feedback Items", level=1)
add_paragraph(
    doc,
    "The following sections are arranged as consultation records. The panel or adviser may accept, revise, defer, or decline each proposed direction. Decision spaces are included for handwritten notes during the meeting.",
)

for index, item in enumerate(items, start=1):
    if index > 1:
        doc.add_page_break()
    heading = doc.add_heading(f"{index}  {item['title']}", level=1)
    heading.paragraph_format.space_before = Pt(0)

    status_p = doc.add_paragraph()
    status_p.paragraph_format.space_after = Pt(9)
    run = status_p.add_run(f"Reference {item['id']}    Consultation status {item['status']}")
    set_run_font(run, "Arial", 9.5, bold=True, color=TEXT_GRAY)

    doc.add_heading("Panel Feedback", level=2)
    add_paragraph(doc, item["feedback"])

    doc.add_heading("Current Project Basis", level=2)
    add_paragraph(doc, item["basis"])

    doc.add_heading("Preliminary Assessment", level=2)
    add_paragraph(doc, item["assessment"])

    doc.add_heading("Recommended Direction for Discussion", level=2)
    add_paragraph(doc, item["recommendation"])

    doc.add_heading("Questions for the Panel and Adviser", level=2)
    add_bullets(doc, item["questions"])

    doc.add_heading("Evidence Required if Adopted", level=2)
    add_bullets(doc, item["evidence"])

    doc.add_heading("Decision Record", level=2)
    add_decision_line(doc)

doc.add_page_break()
doc.add_heading("Consolidated Decision Record", level=1)
add_paragraph(
    doc,
    "Use this table to record the final direction, responsible person, and target date after the discussion. Detailed notes may be written in the corresponding feedback section.",
)

record = doc.add_table(rows=1, cols=5)
record.alignment = WD_TABLE_ALIGNMENT.CENTER
record.autofit = False
for idx, width in enumerate((1.5, 5.4, 3.2, 3.0, 3.6)):
    record.columns[idx].width = Cm(width)
for idx, header in enumerate(("Item", "Final direction", "Responsible", "Target date", "Follow-up evidence")):
    cell = record.rows[0].cells[idx]
    cell.text = header
    set_cell_shading(cell, NAVY)
    set_cell_margins(cell, 130, 110, 130, 110)
    for paragraph in cell.paragraphs:
        paragraph.alignment = WD_ALIGN_PARAGRAPH.CENTER
        paragraph.paragraph_format.space_after = Pt(0)
        for run in paragraph.runs:
            set_run_font(run, "Arial", 8.7, bold=True, color=RGBColor(255, 255, 255))
repeat_table_header(record.rows[0])
for row_idx, item in enumerate(items, start=1):
    cells = record.add_row().cells
    values = [item["id"], "", "", "", ""]
    for idx, value in enumerate(values):
        cells[idx].text = value
        set_cell_margins(cells[idx], 210, 110, 210, 110)
        cells[idx].vertical_alignment = WD_CELL_VERTICAL_ALIGNMENT.CENTER
        if row_idx % 2 == 0:
            set_cell_shading(cells[idx], PALE_GRAY)
        for paragraph in cells[idx].paragraphs:
            paragraph.paragraph_format.space_after = Pt(0)
            paragraph.alignment = WD_ALIGN_PARAGRAPH.CENTER if idx in (0, 2, 3) else WD_ALIGN_PARAGRAPH.LEFT
            for run in paragraph.runs:
                set_run_font(run, "Arial" if idx == 0 else "Times New Roman", 8.8, bold=idx == 0)
    prevent_row_split(record.rows[-1])
set_table_borders(record)

doc.add_heading("Immediate Questions for the Meeting", level=1)
add_numbered(
    doc,
    [
        "Is evaluation officially optional, and should it be completely separated from attendance validity?",
        "Should both AI sentiment analysis and the AI analytics assistant be removed from the approved scope?",
        "Is actual production deployment required, or is a deployment-ready architecture with documented fallback sufficient?",
        "What is the institution's actual venue confirmation and approval sequence, and which office is responsible at each stage?",
        "Which Chapter One sections should be shortened, and what page or word range is expected?",
    ],
)

doc.add_heading("Document Control Note", level=1)
add_paragraph(
    doc,
    "This discussion paper records recommendations and unresolved questions. It does not amend PRD V1 or the implementation progress audit. Those documents should be revised only after a feedback item is formally accepted and the resulting requirement or implementation status materially changes.",
)

# Apply consistent table typography and layout after construction.
for table in doc.tables:
    table.alignment = WD_TABLE_ALIGNMENT.CENTER
    for row in table.rows:
        for cell in row.cells:
            cell.vertical_alignment = WD_CELL_VERTICAL_ALIGNMENT.CENTER

doc.core_properties.title = "Outline Defense Feedback Discussion Paper"
doc.core_properties.subject = "USM Event Attendance and Evaluation System panel consultation"
doc.core_properties.author = "USM Event Attendance and Evaluation System"
doc.core_properties.keywords = "outline defense, panel feedback, attendance, evaluation, scanner, deployment"

OUTPUT.parent.mkdir(parents=True, exist_ok=True)
doc.save(OUTPUT)
print(OUTPUT)

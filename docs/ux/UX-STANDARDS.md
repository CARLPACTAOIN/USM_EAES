# UX standards

These rules extend [design-system.md](../agents/design-system.md), which governs identity (type, color, tokens, `x-page-header`, `x-ledger`, `.route`, `.checklist-layout`, `eventiaConfirm`). When a rule here is implemented as a shared component, move its one-line summary into design-system.md and link back.

## 1. Page anatomy

1. **Breadcrumb** on every page that is not a nav destination: `Events / ICT Week Tech Talk / Proposal`. The last item is the current page and is not a link. (Component: `x-breadcrumb`, shipped in P1-05. Below 640 px it shows only "‹ Parent". Parent links come from `App\Support\Navigation\Breadcrumbs`, which keeps the list's filters and sends approvers to Approvals.)
2. **Header** (`x-page-header`): title (the object's name on detail pages), one sentence saying what this page is for, the status badge on detail pages, and **at most one primary action**. Other actions go in a secondary button or the section they affect.
3. **Attention band** (optional): blocking problems and required next actions, worded as what to do. Only things the user can act on.
4. **Content** ordered by priority: current task → status and warnings → supporting details → secondary records → history (behind `.disclosure`).

The page title (`<title>`) is `Page — Eventia` with an em dash.

## 2. Lists and registers

- Tables use `.data-table` (stacked records on narrow screens).
- The row's name is the link to the record. Row actions: at most one visible button plus the link; no overflow menus for core operations.
- Filters use `.view-tab`; search sits above the table; both persist in the query string.
- Empty state: what will appear here and how it gets here. A filter that matches nothing offers "Clear filters".

## 3. Detail and review pages

- Use `.checklist-layout` or `.review-layout`: material on the left, decision or next action on the right, stacking below 1100 px with a jump link to the decision.
- The decision panel shows: what you are deciding, the options as `.choice-list`, required fields only for the chosen option, and the consequence.
- History (approval trail, versions, audit) is collapsed by default, with a count in the summary.

## 4. Selecting people and records

- **Never ask someone to type an email or ID to identify an existing user.** Use the person picker (P2-01): search by name, email, or student ID; results show name, email, and one distinguishing line (program and year, or office); keyboard (↑↓, Enter, Esc); selected person shown as a removable chip; loading, no-result, and minimum-length states.
- Server endpoints return only people the current role may assign, filtered by eligibility. Never filter eligibility only on the client.
- Plain `<select>` is fine up to about 15 options. Longer lists use the searchable select (P2-03), grouped where a hierarchy exists (Department grouped by College).
- Typed email stays only where the person may not exist yet (Assign Admin's "Create new staff account instead").

## 5. Modals

Use a modal only for a short, self-contained action on the current page (confirm, a form of about 6 fields or fewer, a quick edit). Use a page for long forms, anything with its own URL worth sharing, and read-only details.

- Header: action title and, beneath it, the event or person it changes. Close button top right.
- Body scrolls; footer actions stay pinned: secondary on the left of the primary, destructive actions in red.
- On open, focus goes to the first field; on close, it returns to the trigger. Esc closes unless there is unsaved input.
- Validation errors appear at the top of the body as a summary linked to the fields, and the modal re-opens after a server error.
- Do not pre-render one dialog per row. Render one dialog and load the row's data.

## 6. Feedback

| Situation | Pattern |
| --- | --- |
| Field invalid | Inline message under the field, `aria-invalid`, `aria-describedby` |
| Form failed | Error summary at the top (`role="alert"`, focused, links to fields), and field messages |
| Action failed on the server (flash `error`) | Toast that stays until dismissed (done 2026-12-08). For a blocked workflow step, also show it in the page's attention band |
| Success | Toast, `role="status"`, auto-dismiss after 4 s |
| Prerequisite missing | Attention band item: what is missing, why it matters, and a link to fix it |
| No permission | Say who can do it ("Only OSA can …"), not just "Unauthorized" |
| Consequential action | `data-confirm` or `eventiaConfirm`, naming the object and the consequence. Never `confirm()` |
| Long work | Button shows a busy state and is disabled until the response |

A message says what happened, why when known, and what to do next.

## 7. Accessibility and responsive

- 44 px touch targets on phones; visible focus ring; skip link (present).
- Every icon-only button has `aria-label`; every dialog has `aria-labelledby`.
- Check each changed page at 390 px, 768 px, and 1440 px. Tables must stack, and modals become full-height sheets below 640 px.
- Status never relies on color alone; the badge always has text.

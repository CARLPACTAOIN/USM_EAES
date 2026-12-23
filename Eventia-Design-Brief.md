# Eventia | Overnight UI implementation brief

Use this brief with Eventia-UI.md in IMPLEMENT mode. The user's top requirement is to see the complete sidebar in a normal window without entering fullscreen or scrolling through navigation. Deliver this first. Continue through the remaining UI work without waiting for a design review between batches.

## Evidence and scope

The review-first archive has 79 captures across 35 state IDs and seven personas. Desktop is 1440×900 and mobile is 390×844. There is no short laptop viewport in this sample. Treat the reported laptop problem as a required reproduction case. The tasks in this archive have already been decided. Inspect the real pending, returned, revised and validation states before changing them. Use the later full archive when available. If CAPTURE is still writing files, complete or isolate its baseline against the unchanged app before editing shared styles. Keep all original captures.

Eventia-Reference.html is an offline visual study. Open it in a browser, switch viewport presets and toggle the mobile drawer. Only the viewport and mobile menu are interactive. Use the real logo, project fonts, existing icons, labels from authorized data, permissions and live routes. The viewer scales a miniature for comparison. Never scale the actual application. Keep the green and gold identity, warm page background and clear active state. Preserve the existing landing page.

## 1. Fix the shared navigation first

**Evidence** — UI-0010 and UI-0052 show 11 OSA destinations. The first link starts around y=113. The last label is around y=774 and the account footer begins around y=827. Four group headings include an “Events” heading directly above “Events”. “Access and appointments” takes two lines. In UI-0011 the footer starts around y=771 and clips “Approval routes” on initial open. UI-0063 has fewer links and more spare room. Preserve separate organizer, adviser and student capabilities.

**Required outcome** — At default text size and 100% browser zoom, all 11 authorized OSA links, the badge, account identity and sign-out must be fully visible together on a 1280×600 CSS viewport and larger standard laptop windows. The last link must be reachable with no wheel, focus scroll, hidden submenu or fullscreen action. Never remove destinations to pass this test.

### Navigation order

| Section | Direct destinations |
| --- | --- |
| Top, no redundant heading | Home · Events · Approvals |
| Attendance | Unlinked scans · Analytics |
| People & organizations | Organizations · Access & appointments |
| Setup | School years · Academic structure · Venues · Approval routes |

Keep existing route names. Use one shared list for desktop and drawer. Preserve visible labels and group semantics. “Access & appointments” is an optional compact label. Give its active weight enough space, with no ellipsis or collision with the gold diamond. On short layouts simplify the brand subtitle to USM or the active office. Show account name and role when space is limited, retaining full account details and sign-out in an accessible location. Keep the original logo. Do not shrink sparse roles just because OSA has many links.

### Height targets in CSS pixels

| Available height | Brand | Each of 11 links | Each of 3 group captions including gaps | Account footer | Total |
| --- | ---: | ---: | ---: | ---: | ---: |
| 600–639 | 60 | 36 | 22 | 56 | 578 |
| 640–709 | 66 | 39 | 25 | 58 | 628 |
| 710–839 | 74 | 42 | 29 | 64 | 687 |
| 840 and above | 88 | 46 | 40 | 76 | 790 |

These are starting budgets with no extra vertical margins. Adapt to measured production fonts and actual content. At 600px the 22px reserve must cover all extra borders, safe areas and gaps. Prefer a 14–15px readable nav font. Use a compact single-line header before compressing targets further. Keep a subtle gold seam and a single clear active marker inside available space.

- Inspect the computed sidebar box, header, footer, group margins, item line heights and any inherited minimum heights at each breakpoint. Measure the available CSS height, including after resizing the browser. Never infer height from screen resolution or fullscreen state.
- Give the shell a viewport-bounded block size with a 100vh fallback and 100dvh where supported. If the shell sits below a real top bar, account for its height exactly once. Use grid rows auto minmax(0,1fr) auto, or the flex equivalent. Keep header and footer in flow. Use min-block-size:0 on the middle pane and its flex ancestors. Keep overflow-y:auto on the nav only as a fallback. Never cover links with an absolutely positioned account panel.
- Apply density by available height as well as width. Do not use CSS zoom, scale, overflow:hidden on navigation, invisible scrollbars, icon-only mode or forced collapsed sections. If the active marker needs extra room, use an inset accent or move it to the start of the row.
- On mobile, use a drawer with a visible close button, at least 44px row targets, safe-area padding and one scrollable middle region. For 375×667 aim for 56px brand + 11×44px links + 3×18px captions + 54px footer = 648px before safe areas. At 390×844 every row must be visible when first opened. Preserve Escape, outside click, focused close action, background scroll lock, focus containment and focus return.
- For extreme heights, larger text, extra permissions or zoom, allow necessary navigation scrolling. Never clip the current item or remove options. Keep the last link, sign-out and focus ring reachable. Avoid page scroll leaking into the open drawer.

### Tests that must accompany the change

Capture before and after at 1280×600, 1280×620, 1366×650, 1366×768, 1440×900, 390×844, 375×667 and 360×740. Also test a live desktop resize from 900px to 600px and back without reloading. Use the OSA Home page and Approval routes as the active page, then check the longest label active. Test all other real roles. Use actual viewport screenshots before interacting with any link. A full-page screenshot can conceal this bug.

Adapt this Playwright helper to the actual component, passing locators for the visible sidebar, its middle scrolling element, all authorized links in that pane and its footer. Assert the expected labels or hrefs independently from the real role menu. Run after fonts and Livewire settle. On ordinary OSA targets expect 11 for this baseline. Reconcile additional real permissions explicitly.

```js
async function checkNavFit({ shell, nav, links, footer, expected }) {
  await expect(shell).toBeVisible()
  await expect(footer).toBeVisible()
  await expect(links).toHaveCount(expected)
  const area = await nav.evaluate(el => {
    const r = el.getBoundingClientRect()
    return { top:r.top, bottom:r.bottom, excess:el.scrollHeight-el.clientHeight,
      scroll:el.scrollTop, height:innerHeight, width:innerWidth }
  })
  expect(area.excess).toBeLessThanOrEqual(1)
  expect(area.scroll).toBe(0)
  const foot = await footer.boundingBox()
  expect(foot.y + foot.height).toBeLessThanOrEqual(area.height + 1)
  for (const link of await links.all()) {
    await expect(link).toBeVisible()
    const b = await link.boundingBox()
    expect(b.y).toBeGreaterThanOrEqual(Math.max(0,area.top) - 1)
    expect(b.y + b.height).toBeLessThanOrEqual(Math.min(area.bottom,foot.y) + 1)
    expect(b.x).toBeGreaterThanOrEqual(0)
    expect(b.x + b.width).toBeLessThanOrEqual(area.width + 1)
    expect(await link.evaluate(el => {
      const b = el.getBoundingClientRect()
      return el.contains(document.elementFromPoint(b.x+b.width/2,b.y+b.height/2))
        && el.scrollWidth <= el.clientWidth + 1
    })).toBe(true)
  }
}
```

Measure before tabbing or clicking, since Playwright may scroll a link into view. Also test sign-out visibility without executing it, Tab order, active state after navigation, badge growth, long account names, 125% and 200% zoom, and a 500px-tall window. At extremes check reachability instead of the no-scroll assertion. Report measured excess pixels, first and last visible links and footer clearance.

## 2. Restore access to mobile controls

- **UI-0012, Home notifications** — At 390px the panel extends past the left edge, cutting off the title, filters, body and actions. Use a bounded mobile sheet or panel with 12–16px side gutters independent of bell position. Keep its heading, dismiss button and mark-all-read action available. Contain the notification list within remaining height. Preserve desktop anchoring with collision handling. Check open, filter, read, dismiss, Escape and focus return at 320, 360, 390 and 768px. Assert both panel edges and all controls are in bounds.
- **UI-0020 and UI-0061, event lists** — The second tab row cuts through a status label on phones. Keep audience tabs. Replace the long status row on narrow widths with a labeled status selector exposing all current options and counts. Preserve the selected tab, search, filters, pagination and back position when opening an event. Align mobile actions and prioritize opening the event. Preserve all export and analytics permissions.
- **UI-0051, Assign admin** — The mobile header and large footer consume much of the screen. Keep title, close and actions accessible. Move the explanatory revocation text into the form near the affected choice. Use a short search placeholder and a persistent label describing searchable fields. Keep the selected role visibly distinct from focus. Check the last role, scope, term, validation and keyboard-open state. Ensure a single scrollable dialog body. Confirm headers and footers do not cover the focused field.
- **UI-0021, Export event** — Preserve the clear Attendance and Evaluation grouping. Give each option an accessible name including report and format. Remove redundant footer copy. Avoid two stacked dismiss actions consuming phone height. Carry the same dialog behavior across confirmations and forms.

## 3. Separate the reviewer's decision from event tracking

**UI-0030–0035 and UI-0070–0071** — Approvals is the task queue at /dashboard/workflow-tasks. Events is the event record. The approval record is the history of one event. Keep their routes and return context. Reuse a common event heading and status vocabulary across them.

1. In Reviewed, foreground the event title and task type. Keep the reviewer's decision distinct from the event's overall status. Replace generic “View task” with “View decision” for decided tasks only. Preserve proposal preview. In Assigned, lead with the next action and relevant deadline or availability if present. Keep the empty state concise.
2. In detail, make the event title the heading. Show the task name once in context near the heading and distinguish participant approval from organizer approval. Keep organization and document access close. Reduce repeated title, organization, office and status text. Preserve the original event link and permission checks.
3. Use a desktop reading column and a narrower decision column of approximately 30–34%. At 390px in UI-0032, “Your decision” currently begins around y=1,785. Put the outcome, actor, time and meaningful remarks immediately below the heading on mobile, ahead of the long details. For pending tasks show what needs review first, with a clear way to reach the decision controls. Do not preselect an irreversible action or skip evidence. Show rejection reasons and revision requests prominently.
4. In UI-0032 the venue request appears twice. In UI-0035 an internal-looking budget validation message dominates the page. Use one concise change summary with an expandable request, response and original details. Preserve raw remarks and audit records. Keep unresolved issues visible. Never generate a new explanation for a missing reason.
5. Keep schedule, venue, budget, proponent and category easy to scan. Use compact disclosures for full proposal, assignment details and audit trail. Required documents belong in the visible evidence area. In UI-0034, long technical identifiers dominate the trail. Lead with the step, actor, decision, timestamp and remarks. Retain identifiers in secondary details. Distinguish the ordered approval steps from chronological actions. Derive counts from real workflow data.
6. Verify opening a filtered queue, reviewing a task, opening and cancelling a return dialog, and returning to the same queue state. Test a completed, rejected, pending, returned and participant task in the isolated instance. Preserve all workflow transitions and server-side validation.

## 4. Resolve confusing status displays and shared inconsistencies

| Evidence | Work to perform |
| --- | --- |
| UI-0042 and UI-0062 | “Approved”, “Phase: Processing” and “Awaiting submission” appear together. Trace each value to its actual entity, version and fallback. If they refer to separate records, label the records. If data is inconsistent, document it and avoid guessing a replacement. |
| UI-0040, UI-0043 and UI-0046 | Remove repeated identical status badges only when semantically redundant. “Review complete” can coexist with generic text about items still needed for a permit. Match explanatory text to verified state. |
| UI-0040–0043 | Lead with the event's status, next action or blocker, and relevant schedule. Bring the short Approval summary closer to the title on mobile. Keep approval history and document previews easy to find. Move low-value empty metadata out of the main view while keeping required fields and formal previews intact. |
| UI-0010 and UI-0060 | Replace repeated all-caps warnings with event-specific action summaries. Show the unresolved reviewer role once. Group items only if each appointment and dismissal remains separately actionable. Keep the count accurate. |
| UI-0050–0052 and UI-0072 | Apply consistent tab, filter, heading and action spacing. Avoid wrapped multi-row tab grids on phones. Clarify an active route versus an unpublished draft. |
| UI-0080 and UI-0081 | Verify whether the restricted and no-active-role views are expected for these fixtures. Offer valid routes back to the correct workspace. Do not loosen permissions to clear a test. |
| UI-0090–0092 | Preserve the lightweight student portal and bottom tabs. Verify final fields and actions scroll clear of the bottom bar and device safe area. |

## 5. Overnight execution and handoff

Claude owns visual direction, integration and final browser review. Delegate a bounded test and measurement pass to codex-rescue while working on the shared components. Once the shell is stable, delegate independent migrations with explicit file ownership. Keep the accessibility and regression checks from Eventia-UI.md. Avoid conflicting edits and stop duplicate jobs on resume. Checkpoint each batch. If Codex reaches its own allowance, continue independent work and record unfinished handoffs. Let the interactive Claude runtime manage its own reset waits.

Work in this order. Fix the sidebar and mobile notifications, verify them, implement one complete OSA review flow, compare desktop and mobile, propagate shared changes, then cover the rest of the inventory. Do not spend the night generating another plan. Leave unresolved domain questions for me with evidence. No production operations, real notifications, authority changes, deployment or commits.

Include a short-window comparison first in the morning report. Record measured nav fit, mobile panel bounds, first-screen decision placement, actual test outcomes, blockers and exact archive paths. Preserve before and after evidence and list anything still unverified. Never claim completion from the visual study alone.

# Eventia web design system

The signed-in app takes its identity from the landing page. The landing (`login.blade.php`, the guest layout, `public/css/landing.css`) is the benchmark and is not changed by app work.

## Where things live

- `Web/public/css/eventia.css` holds the tokens and shared components. It loads last in the app layout and on the standalone status page. Change design here, not in page styles.
- `resources/css/app.css`, `site-refresh.css`, and `proposal-modal.css` are older layers that still supply page layout. Prefer removing from them over adding to them.
- The older layers hold only rules a view still uses; unused selectors, overridden declarations, and `.dark` rules were removed on 2026-11-30.
- Blade components: `x-page-header`, `x-ledger`, `x-nav-link`.

Navigation, page anatomy, pickers, modals, and feedback standards for the system-wide UX initiative live in [docs/ux/UX-STANDARDS.md](../ux/UX-STANDARDS.md).

## Rules

- Type is Mona Sans. Sentence case; no small label above a page title. Do not use tabular figures: the font's tabular set has slashed zeros.
- Green is structure and action. Gold marks the current place. Amber, red, and green tints appear only when a status means it. Metrics never get their own hue.
- Related figures go in one `x-ledger`. Use `attention` only for a figure someone must act on. Do not build a row of stat cards.
- A card groups content. Facts inside it are separated by rules, not by more boxes.
- Filters on one list use `.view-tab`, so the page keeps one primary action.
- The app is light only. `dark:` utilities respond to a `.dark` class that is never set, not to the OS preference.
- Charts: one series uses `#17804a`; a second uses `#c98500` with a legend and a table. Ordered values use one hue; rating scales diverge from red through gray to green.
- Keep 44px touch targets on phones, and a visible focus ring.

## Patterns

- `.route`: an ordered sequence with diamonds (workflow rail, checklist, packet sections, profile progress, template steps). Gold marks the current step.
- `.task-card`, `.eval-*`: one student task with its deadline. `.turnout`: rates with their numerator and denominator in words.
- `.choice-list`: radio options that each state their consequence. A form shows only the fields its selected action needs (workflow decision, authority override).
- `.review-layout` and `.checklist-layout`: material on one side, decision or next action on the other. Below 1100px they stack with a jump to the decision.
- `.fact-grid`, `.facts`, `.disclosure`, `.person-results`: label and value pairs, history on demand, and picking a person. Never ask for a UUID.
- `window.eventiaConfirm()` or `data-confirm` on a form: every consequential confirmation. Do not use `alert`, `confirm`, or `wire:confirm`.
- `.is-record`: `app.js` measures each `.data-table` and `.analytics-table` and turns one that does not fit into labeled records. Give new tables one of those classes.
- A dialog names the event or person it changes under its title.

## Scanner app

The Flutter scanner in `Application/` uses the same identity.

- Tokens live in `lib/config/app_colors.dart` and mirror `eventia.css`; the theme is `lib/config/app_theme.dart`. When a web token changes, change it there too. Shared widgets are in `lib/ui/`.
- Mona Sans is bundled in `assets/fonts/` so the app looks right offline. `MonaSansWide` is for page and event titles.
- Sign-in follows the landing page: gate photo with its credit, gold seam, one action. It stays light in both modes.
- The app opens light and keeps a dark mode for dim venues. The web app is light only.
- `Tone` sets status colors. A diamond marks the current tab and each readiness check: green is ready, gold needs a look.
- Time-In is solid green and Time-Out is outlined, so an operator cannot mistake one for the other.

## Landing entrance

One gesture: the gold seam is drawn, then its curve sweeps across and uncovers the panel. Everything follows that edge, so keep one clock and one easing (`--sweep`, `--sweep-at`, `--sweep-ease` in `landing.css`).

- The guest layout adds `.enter` before first paint; `landing.js` measures the curve, plays it, and removes the class. The settled page has no entrance styles.
- Never hide, mask, or move the sign-in button. Scroll, touch, or a key speeds the sequence up.
- It is skipped for reduced motion, history returns, deep links, and sign-in errors, and gives up if it cannot start within 1.8 seconds of first paint.

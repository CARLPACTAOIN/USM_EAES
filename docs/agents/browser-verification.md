# Browser verification in Eventia

Project facts for checking the rendered web app. The general workflow (which tool, evidence ladder, standard pass) lives in the Claude `browser-verification` skill; this page holds only what is specific to Eventia.

## Run and sign in

- From `Web/`: `php artisan serve` (http://127.0.0.1:8000) and `npm run dev`. While `public/hot` exists, pages lose their CSS and JS unless Vite is running.
- Sign in only through `/dev/login/as/{email}` with the accounts in [TEST-ACCOUNTS.md](../walkthrough/TEST-ACCOUNTS.md). Never enter passwords. Never run demo seeders against the `eaes` database.
- Signing in as another user changes the session for every open tab of the app.

## Personas

| Persona | Use for |
| --- | --- |
| Maribel de la Cruz (OSA) | Setup pages, approval routes, access and appointments, cross-organization views; the longest sidebar |
| Janelle Dizon (Society Admin and student) | Organizer flows, Organization group, admin plus Student portal navigation |
| Lourdes Villanueva (Adviser) | Approver-only navigation, roster verification |
| Teresita Ramos (Venue Custodian) | Narrowest approver role: Approvals, Venue schedule, and Notifications only |
| Paolo Aquino (student) | Student portal and its bottom tabs |

Check only the personas whose view the change affects.

## Layout facts

- Below 1024 px the sidebar becomes a drawer (hamburger in `.mobile-topbar`); `eventia.css` has further rules below 640 px. [UX-STANDARDS](../ux/UX-STANDARDS.md) sets the targets: stacked tables and sheet modals below 640 px, stacked review layouts below 1100 px, and checks at 390, 768, and 1440. Treat a page that misses them as a finding, not a given.
- Students without an admin role get `.mobile-tabs` at the bottom on narrow screens.
- Styles come from two places: `Web/resources/css/app.css` (Vite) and `Web/public/css/eventia.css` (static, loads later, no build). Check both when finding which rule wins.
- Wide tables sit in horizontal scroll containers (for example `.events-table-scroll`). A column cut off at the edge may be scrollable rather than broken; check with the layout audit.

## Safe interaction

- Forms: set the form's `action` to a dummy path in the page, click, inspect the confirmation (`data-confirm` opens the Eventia dialog), then Cancel.
- Livewire actions (`wire:click`) cannot be neutralized that way. Use a throwaway record or rely on the feature test, and say which.
- Prefer a throwaway event (the scenario data has "Throwaway – Rejection Test") over the walkthrough's main events.

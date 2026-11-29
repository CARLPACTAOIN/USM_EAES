# Laravel workflow

Use this guide for Laravel work in `Web/`. Follow the [repository workflow](../../AGENTS.md#workflow) for product scope, PRD conflicts, and audit updates.

## Before planning or editing

1. Open the [project rules index](../../Web/.ai/rules/index.md). Match paths relative to `Web/`, read every matching rule, and search by topic with `rg -in '<keyword>' Web/.ai/rules` from the repository root.
2. Start with [Laravel best practices](../../.agents/skills/laravel-best-practices/SKILL.md). Use the [Livewire](../../.agents/skills/livewire-development/SKILL.md), [Socialite](../../.agents/skills/socialite-development/SKILL.md), and [Tailwind CSS](../../.agents/skills/tailwindcss-development/SKILL.md) skills when the work touches them. Follow the root UI/UX route for design decisions.
3. Before changing code, confirm the installed versions (`composer show <vendor/package>` and [`package.json`](../../Web/package.json)) and use Boost `search-docs` with several topic queries scoped to the relevant packages. Check neighboring code for conventions and reusable components.

## Implementation

- Run Composer, Artisan, npm, and Pint from `Web/`. Use Artisan `make:` commands with `--no-interaction` for Laravel scaffolding. Get approval before changing dependencies or adding top-level application directories.
- Prefer Boost `database-query` for read-only inspection and `database-schema` before changing models or migrations. Use `get-absolute-url` before sharing a project URL and `browser-logs` for recent browser errors. Prefer factories and focused tests over creating records through Tinker. Use Boost `record-rule` for durable, path-scoped repository rules.
- Follow project PHP conventions, including typed methods, braces, constructor property promotion where appropriate, and TitleCase enum cases. Preserve column attributes when altering migrations. Use named routes and the existing versioned API and resource conventions. Authorize and validate Livewire actions as HTTP requests.

## Verification

- For each application change, add or update focused PHPUnit coverage using existing factories and tests where possible. Include relevant success, denial, and edge cases. Run each touched test file or a targeted filter with `php artisan test --compact`. Get approval before removing tests.
- Format modified PHP with `vendor/bin/pint --dirty --format agent`. Check the Vite build when frontend assets affect verification.

Boost MCP and skills are configured in [`Web/boost.json`](../../Web/boost.json). This guide and the scoped rules are maintained in the repository. Keep Boost guideline generation disabled to avoid reintroducing a second instruction file.

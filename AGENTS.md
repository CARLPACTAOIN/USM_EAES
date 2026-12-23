# AGENTS.md

Eventia: USM Event Attendance and Evaluation System uses Laravel in [`Web/`](Web/) and a Flutter scanner in [`Application/`](Application/).

## Workflow

1. **Read requirements before planning product work.** Use the [PRD task index](PRD_V1.md#find-requirements-by-task). The PRD governs scope, behavior, architecture, contracts, and acceptance criteria. [CONTEXT.md](CONTEXT.md) defines domain terms. The progress audit records implementation status. For changes to existing features, read the matching [progress audit entry](PRD_PROGRESS_AUDIT.md#find-implementation-evidence).
2. **Resolve PRD conflicts before implementing.** Follow the PRD when existing code differs. If the requested behavior conflicts with it, cite the specific section and obtain an explicit override. Record the approved and implemented deviation in [Off-PRD / Deviations](PRD_PROGRESS_AUDIT.md#off-prd--deviations). Apply any approval only to its stated scope.
3. **Verify the actual behavior.** Trace the feature through its real entry points and check the relevant tests or runtime evidence. Mark a feature Done only when the end-to-end behavior meets the requirement. UI stubs, demo data, and partial CRUD alone are insufficient.
4. **Review the audit after changes that affect product behavior.** Skip it for docs, formatting, tooling, and behavior-neutral refactors. Update only affected entries when implementation status, gaps, evidence, or deviations materially change. Keep the status legend and put detailed sprint notes in the [audit history](docs/agents/audit-history.md). Cite the governing PRD section when explaining product changes.

## Task routing

| When the task involves | Open |
| --- | --- |
| Documentation and agent instructions | Start with the document being edited and verify its references. Use the PRD and matching audit section when the edit describes product behavior. |
| Governance, PPA, attendance, scanner sync, evaluation, analytics, or cross-platform behavior | Use the [Eventia domain skill](.agents/skills/usm-attendance-system/SKILL.md) to find the governing sections and domain invariants. |
| Laravel application work | Follow the [Laravel workflow](docs/agents/laravel.md) for scoped rules, Boost, conventions, and verification. |
| Flutter scanner work | Run Flutter commands from `Application/`. Use the [widget test skill](.agents/skills/flutter-add-widget-test/SKILL.md) or the [integration test skill](.agents/skills/flutter-add-integration-test/SKILL.md) as applicable. Verify both platforms when changing the API contract. |
| UI/UX, including design reviews, except small style fixes | Start with [UI UX Pro Max](.agents/skills/ui-ux-pro-max/SKILL.md) before choosing a layout, style, or interaction. Follow its routing to the specialized skills in [`.agents/skills/`](.agents/skills/) and keep design decisions within PRD scope. For navigation, page structure, or cross-page consistency work, resume the [UX consolidation initiative](docs/ux/README.md) from its progress file. Check rendered pages with the [browser verification notes](docs/agents/browser-verification.md). |
| Issue tracking and triage | Follow the [GitHub issue workflow](docs/agents/issue-tracker.md) and [triage labels](docs/agents/triage-labels.md). |
| Domain terminology, ownership, or architecture decisions | Read the [domain docs guide](docs/agents/domain.md) and the relevant glossary terms and ADRs. |

## Context economy

- Product name: **Eventia**. Use it in all user-facing text and docs. Keep existing technical `eaes` identifiers (package IDs, `EAES_*` variables, `eaes:*` commands, config keys, database names) unless a migration is requested.
- Open the PRD and audit through their task indexes: find the heading, then read that line range only. Never load either file whole.
- Skip `docs/agents/audit-history.md` unless the task needs history; it is not current requirements.
- `.ignore` hides vendored and generated files from search. Cap output with `head` or line ranges.

## Repository safeguards

- Keep `AGENTS.md`, `PRD_V1.md`, and `PRD_PROGRESS_AUDIT.md` at the repository root. Use links from tool-specific instructions.
- Keep `.env` files, API keys, OAuth credentials, and other secrets out of version control.
- When recommending implementation, state whether planning materially helps or work can proceed directly. Recommend the lowest-cost capable Codex tier and briefly explain the choice.

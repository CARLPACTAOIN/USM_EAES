# Eventia UX consolidation

This folder is the source of truth for the system-wide UX and information architecture initiative that started on 2026-12-08. It covers the Laravel web app in `Web/`. The Flutter scanner is out of scope unless a task names it.

## Resume in a fresh session

1. Read [PROGRESS.md](PROGRESS.md): the handoff, what changed last, and the **Next task**.
2. Open that task in [ROADMAP.md](ROADMAP.md) and read its dependencies and acceptance criteria.
3. Check the decisions it relies on in [INFORMATION-ARCHITECTURE.md](INFORMATION-ARCHITECTURE.md) and the patterns in [UX-STANDARDS.md](UX-STANDARDS.md). Do not reopen a decision marked **Decided** without the owner.
4. Use [UX-AUDIT.md](UX-AUDIT.md) for evidence (finding IDs `UX-nnn`).
5. Run `git status` and `git log -5` to confirm the repository matches PROGRESS before editing.

## Files

| File | Holds |
| --- | --- |
| [UX-AUDIT.md](UX-AUDIT.md) | Findings with evidence, severity, root cause, and proposed fix |
| [INFORMATION-ARCHITECTURE.md](INFORMATION-ARCHITECTURE.md) | Current and proposed navigation, page relationships, terminology, consolidation decisions |
| [UX-STANDARDS.md](UX-STANDARDS.md) | Shared layout, interaction, component, feedback, and accessibility rules (extends [design-system.md](../agents/design-system.md)) |
| [ROADMAP.md](ROADMAP.md) | Phases and tasks with IDs, dependencies, preservation rules, acceptance criteria, verification, status |
| [PROGRESS.md](PROGRESS.md) | Completed work, modified files, verification results, open issues, next task |
| [OVERNIGHT-REPORT.md](OVERNIGHT-REPORT.md) | Results of the 2026-12-08/09 unattended run and what needs the owner |
| [MANUSCRIPT-TERMINOLOGY.md](MANUSCRIPT-TERMINOLOGY.md) | Every user-facing rename, to carry into the manuscript, PRD, and glossary later |

## Ground rules

- The PRD governs behavior. This initiative changes presentation, navigation, and page structure. A task that would change authorization, workflow transitions, validation, or data must stop and be recorded as an open question in PROGRESS.
- Visual identity comes from [design-system.md](../agents/design-system.md). Extend it there when a pattern becomes shared; keep this folder for the initiative's plan and decisions.
- Verify in the rendered app following [browser-verification.md](../agents/browser-verification.md): servers, sign-in, personas, breakpoints, and safe clicking.

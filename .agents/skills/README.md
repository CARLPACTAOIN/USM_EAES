# Agent skills (Eventia)

Authoritative UI/UX skill bundle for local agents (based on [ui-ux-pro-max-skill](https://github.com/nextlevelbuilder/ui-ux-pro-max-skill) v2.11.0 bundle plus companion skills).

Installed from upstream `main` at `f8ac5e1266dba8354ea96e19994d9f4345e7ec31`.

| Path | Role |
|------|------|
| `.agents/skills/ui-ux-pro-max/SKILL.md` | UI/UX routing entrypoint (read this first for UI/UX tasks) |
| `.agents/skills/ui-ux-pro-max/scripts/` | Local copy of the upstream search scripts |
| `.agents/skills/ui-ux-pro-max/data/` | Local copy of the upstream CSV dataset |
| `.agents/skills/ui-ux-pro-max/references/` | Local quick-reference and pre-delivery rules |
| `.agents/skills/ui-styling/`, `.agents/skills/design/`, `.agents/skills/design-system/`, `.agents/skills/brand/`, `.agents/skills/slides/`, `.agents/skills/banner-design/` | Specialized design skills used as task-specific companions |
| `.agents/skills/ui-ux-pro-max-skill/` | Upstream source bundle: `skill.json`, `src/`, docs, previews (duplicate `.claude/` and `cli/` copies removed) |

## Search examples (repo root)

```powershell
python .agents/skills/ui-ux-pro-max/scripts/search.py "education event dashboard" --stack laravel -f markdown
python .agents/skills/ui-ux-pro-max/scripts/search.py "USM student portal" --design-system -p "Eventia" -f markdown
```

Requires Python 3.x.

## Maintenance

The full upstream bundle is source data. Keep project guidance under `.agents/skills/`; do not paste the full upstream README into skill entrypoints. If upstream `src/ui-ux-pro-max/` files change, refresh the matching local `data/`, `scripts/`, or `references/` directory.

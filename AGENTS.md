# AGENTS.md

Instructions for AI coding agents other than Claude Code (Codex, Cursor, Copilot…).

The project's rules are maintained in one place, for every agent:

1. **[CLAUDE.md](CLAUDE.md)** — stack, global rules, git workflow, commands. Read it first.
2. **`.claude/rules/**`** — detailed rules, each scoped by file glob in its `paths:` frontmatter:
   read the ones matching the files you touch, and always `business/pharenos.md`.
3. **`.claude/skills/*/SKILL.md`** — step-by-step procedures (CRUD, listing, spec-driven feature,
   ADR, audit). Follow them as checklists when the task matches.
4. **`docs/`** — functional reference in French: `cahier-des-charges.md`, `modele-de-donnees.dbml`,
   ADRs in `docs/adr/`. Keep it current in the same commit as the code.

Symfony-generic advice (Flex recipes, attributes, autowiring, `bin/console debug:*`, reading
`vendor/` instead of guessing APIs) is in
[symfony-best-practices.md](.claude/rules/technical/symfony-best-practices.md).

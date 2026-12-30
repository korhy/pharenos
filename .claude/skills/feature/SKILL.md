---
name: feature
description: The single entry point for building a Pharenos feature — spec (what/why) → plan (how, with conformance, V1-scope and ADR gates) → test plan → failing tests → code → review → pull request, delegating to the test-planner, test-writer, coder, reviewer and pr-opener agents. Takes a need in plain words or a GitHub issue number. Use for any new feature, CRUD, listing or business change, or "/feature".
argument-hint: <need in plain words | #issue>
---

# /feature — Spec-driven, test-first feature lifecycle

Need: `$ARGUMENTS`

You (the main session) **orchestrate**: you write the spec and the plan with the user, then delegate
tests, code, review and the PR to the agents, and carry context between them. You never write tests
or production code yourself. The constitution is `CLAUDE.md` + `.claude/rules/**`: reference it,
don't restate it.

All artifacts of a feature live in **one folder**, committed with the code:

```
docs/specs/NNN-slug/
├── spec.md        # WHAT & WHY — no technology            (you, with the user)
├── plan.md        # HOW — gates, design, recipes, order    (you)
└── test-plan.md   # acceptance criteria → tests by level   (test-planner)
```

`Status` (header of `spec.md`): `Draft → Clarified → Planned → Tests written → In review → Done`.

## Sizing — is this skill needed?

| Change | Path |
|---|---|
| Typo, wording, a one-file bug fix with an obvious test | No skill: fix it, add the test, `make lint-all && make phpunit` |
| Plain CRUD (admin referential) or a listing for an existing entity | `/feature` with a **short** spec; the plan maps the work to the `/new-feature` or `/make-listing` recipe |
| Anything with a lifecycle, a payment, geolocation, several entities, a role/confidentiality rule | `/feature`, full spec |

Any payment change is always the full path ([payments-stripe.md](../../rules/technical/payments-stripe.md)).

---

## Phase 0 — Setup

1. **Issue**: if the argument is `#N`, read it (`gh issue view N`, or
   `gh api repos/{owner}/{repo}/issues/N` in a cloud session) and use it as the need. Otherwise
   ask whether an issue exists; note its number for the PR (`Closes #N`). Every feature has one
   branch and one PR ([CLAUDE.md](../../../CLAUDE.md) — Git workflow).
2. **Branch**: on `main` → `git switch -c feat/<slug>`. Already on a branch that is not this
   feature's → stop and ask the user. Never work on `main`.
3. **Folder — create vs resume, never duplicate**: scan `docs/specs/` for this feature.
   Found → you are iterating: update the files in place, add a dated changelog line at the top of
   `spec.md`, resume at the phase its `Status` points to. Not found → create `docs/specs/NNN-slug/`,
   `NNN` = next free 3-digit index.
4. Read the CDC section(s) the need touches (`docs/cahier-des-charges.md`), the tables involved in
   `docs/modele-de-donnees.dbml`, and [pharenos.md](../../rules/business/pharenos.md).

## Phase 1 — `spec.md` (WHAT & WHY)

- **Header**: name, date, `Status: Draft`, issue, the need verbatim.
- **User stories**, each with a **Priority** (P1/P2/P3), a one-line **Goal**, an **Independent test**
  (how this story alone delivers value) and **Acceptance** scenarios in Given / When / Then.
- **Edge cases**, **Functional requirements** (numbered `FR-1`…, each testable — no "fast", "easy"),
  **Key entities** (names + meaning, no schema), **Success criteria**, **Assumptions / out of scope**.
- Forbidden: technology, architecture, class names. Mark every unknown inline as
  `[NEEDS CLARIFICATION: …]`. Never invent a business rule the CDC doesn't state.

### ⏸ Gate — Clarify
Resolve every `[NEEDS CLARIFICATION]` with the user (AskUserQuestion), update the spec, set
`Status: Clarified`. Do not plan while one remains.

## Phase 2 — `plan.md` (HOW)

- **Summary**: the requirement and the chosen approach, one paragraph.
- **🔒 Gate — V1 scope**: check against CDC §8 / the V1 list in pharenos.md. A post-V1 item is
  flagged to the user before planning it.
- **🔒 Gate — Conformance**: list each rule that applies and how the plan satisfies it — security
  (voters, `PickupRequestVoter`, `#[IsGranted]`, `access_control`, confidentiality); no business
  logic or Doctrine in controllers; invariants in `src/Validator`; enums; cents; Workflow +
  `status_history` ([workflow-messenger.md](../../rules/technical/workflow-messenger.md)); Stripe
  ([payments-stripe.md](../../rules/technical/payments-stripe.md)); migrations + DBML
  ([database.md](../../rules/technical/database.md)); Turbo vs Stimulus
  ([ux-stimulus-turbo.md](../../rules/technical/ux-stimulus-turbo.md)); shadcn kit; English
  identifiers; and the **required tests** of [testing.md](../../rules/technical/testing.md) that this
  feature triggers.
- **ADR check**: a structural choice (new bundle, engine, external service, storage, payment mode)?
  Run `/new-adr` **now**, before any code, and link the ADR here.
- **Reuse check**: for each capability, the existing entity / service / validator / Twig component /
  Stimulus controller it reuses, or why a new one is needed. A new composer/npm package is proposed
  here with its justification (verified on Packagist / npm), never installed silently.
- **Design**: data model changes, routes (method, URL, access), forms, services, templates, emails.
- **Recipes**: CRUD or listing slices → "follow `.claude/skills/new-feature/SKILL.md`" or
  "`.claude/skills/make-listing/SKILL.md`" — the coder applies their generation steps.
- **Implementation order**: numbered slices, foundational first, then by user story priority.
- **Docs to update** (rule 13): CDC section, DBML tables, `docs/workflow-demande.md`, ADR.
- **Complexity tracking**: `Deviation | Why needed | Simpler alternative rejected because`. Empty is good.

Re-check both gates once the design is written.

### ⏸ Gate — Plan approval
Show the user a summary (scope, gates, design, ADR, new packages, deviations). On approval set
`Status: Planned`.

## Phase 3 — Test plan → **test-planner**

Delegate with: the folder path, and "read `spec.md`, `plan.md` and `.claude/rules/technical/testing.md`".
It writes `docs/specs/NNN-slug/test-plan.md`.

- It lists `Questions ouvertes` → relay them to the user, update spec/plan, re-run it.
- ⏸ Show the user the acceptance criteria and the test count per level; wait for approval.

## Phase 4 — Failing tests → **test-writer**

Delegate with the test-plan path. Check its answer: every plan ID has a test, and each one fails
**for the right reason** (missing class/route/method or wrong assertion — not a syntax, config or
database error). If not, send it back. Then set `Status: Tests written`.

## Phase 5 — Code → **coder**

Delegate with the folder path. It implements in the plan's order until the **whole** suite and every
linter pass, and updates the docs listed in the plan.

A hook stops it from touching `tests/`, `docs/specs/`, the test runner configs, the `Makefile` and
`.claude/`. Hooks don't run in a project's cloud threads, so **check it with git every time you
delegate to the coder**, first run and review rounds alike:

1. Before: commit everything pending in those paths (`test: …`), including your own `Status` change.
   Note the commit: `git rev-parse HEAD`.
2. After, before you edit anything, both commands must print nothing:
   ```bash
   git diff --stat <commit> -- tests docs/specs phpunit.dist.xml playwright.config.js Makefile .claude
   git status --porcelain --ignored -- tests docs/specs phpunit.xml .claude
   ```
   `phpunit.xml`, a new test or an edited one → stop and show the user; don't restore silently.
   Files that were already listed before the run (`.claude/settings.local.json`…) don't count.

If the `coder` agent isn't available, stop and tell the user: never replace it with another agent or
write the code yourself. If it reports that a test looks wrong → **stop and ask
the user**; only the user decides to send it back to test-planner/test-writer.

## Phase 6 — Review → **reviewer**

Delegate with the folder path. Set `Status: In review`.
- `VERDICT: APPROVED` → Phase 7.
- `VERDICT: CHANGES_REQUESTED` → back to the coder with the list, then a new review. **At most 3
  rounds**; beyond, stop and report the state to the user.
- The reviewer blames a test, the plan or the spec → stop and ask the user.

## Phase 7 — Consistency check (you)

Cross-check `spec ↔ plan ↔ test-plan ↔ code`: every FR maps to ≥1 acceptance criterion and test;
every test traces back; the plan's gates hold in the code; the docs listed in the plan were updated.
Report gaps to the user — don't close them silently. Then set `Status: Done` in `spec.md`.

## Phase 8 — Pull request → **pr-opener**

Delegate with: the branch, the issue number, the spec folder, the **exact list of files** to commit
(from test-writer's and coder's outputs plus `docs/`), the migrations, and the reviewer's open minor
remarks. It returns the PR URL. Merge stays a human decision after a green CI.

## Report

A few lines: spec folder, user stories delivered, tests added per level, files changed, migrations,
docs updated, review rounds, deviations from Complexity tracking, PR URL.

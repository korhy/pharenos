---
name: spec-feature
description: Spec-driven workflow for non-trivial features — produces spec.md (what/why), plan.md (how, with a conformance gate) and tasks.md (ordered, testable), then delegates implementation to /new-feature & /make-listing where they fit. Use for complex/novel features that go beyond plain CRUD, or "/spec-feature".
---

# /spec-feature — Spec-driven feature development

Adapts the spec-kit methodology (separate the *what/why* from the *how*, refine in multiple steps,
keep everything testable) to **this** project's standards. The "constitution" is **not** recreated:
`CLAUDE.md` + `.claude/rules/**` already are it.

IMPORTANT: This skill is for **non-trivial** work. Pick the right tool first:
- Plain CRUD (entity → form → templates, typically admin referentials) → use `/new-feature`.
- Just a listing/table for an existing entity → use `/make-listing`.
- A feature with real ambiguity, business workflow, integration, multi-entity logic, or anything
  non-CRUD → **`/spec-feature`** (it will *call* the two skills above for the CRUD parts).

**Artifacts** live in `docs/specs/NNN-short-slug/`: `spec.md`, `plan.md`, `tasks.md`.
Number `NNN` = next free 3-digit index in `docs/specs/`.

## Operating principles

- **Separate concerns**: `spec.md` = WHAT & WHY (no tech). `plan.md` = HOW. `tasks.md` = ordered work.
- **Multi-step, not one-shot**: stop for human validation between phases. Never jump to code.
- **Everything testable**: each requirement is verifiable; mark every unknown inline as
  `[NEEDS CLARIFICATION: what is missing]`.
- **Reuse before build**: prefer existing entities, services, `src/Validator` constraints, Twig
  components and Stimulus controllers over new ones.

---

## Phase 0 — Setup (create vs resume — never duplicate)

1. **Look first**: scan `docs/specs/` for an existing folder matching this feature (by slug/intent).
   - **It exists** → you are *iterating*: **update the files in place**. git is the version history;
     bump the `Status` and add a dated changelog line at the top of `spec.md`. Never overwrite blindly
     into a fresh number.
   - **It does not exist** → create `docs/specs/NNN-slug/` where `NNN` = next free 3-digit index.
2. Load the constitution = `CLAUDE.md` + `.claude/rules/**`. Reference it, don't duplicate it.

> The committed `docs/specs/` tree **is** the project's memory of features (reviewed in PRs,
> versioned by git). `Status` values track lifecycle: `Draft → Clarified → Planned → In progress →
> Done`.

## Phase 1 — `spec.md` (WHAT & WHY) — no technology

Write `docs/specs/NNN-slug/spec.md`:

- **Header**: feature name, date, **Status**, and input (the user's request, verbatim).
- **User Scenarios & Testing**: one block per user story, each with a **Priority** (P1/P2/P3), a
  one-line **Goal**, an **Independent Test** (how to verify this story alone delivers value), and
  **Acceptance** scenarios in **Given / When / Then** form.
- **Edge Cases**.
- **Functional Requirements**: numbered, each *testable* (avoid "fast", "easy").
- **Key Entities** (names + meaning only, no schema).
- **Success Criteria** (quantified, observable).
- **Assumptions** (scope boundaries, dependencies, out-of-scope).

Forbidden in `spec.md`: implementation/tech-stack/architecture details. Mark anything uncertain as
`[NEEDS CLARIFICATION: …]`.

## Phase 2 — Clarify (gate)

Resolve **every** `[NEEDS CLARIFICATION]` with the user (AskUserQuestion). Update `spec.md`.
**Gate**: do not proceed to planning while any `[NEEDS CLARIFICATION]` remains. Get explicit sign-off.

## Phase 3 — `plan.md` (HOW) — with a conformance gate

Write `docs/specs/NNN-slug/plan.md`:

- **Summary**: primary requirement + chosen technical approach (1 short paragraph).
- **Technical Context**: stack is known — PHP 8.5, Symfony 8, Doctrine 3 on MariaDB 11.8, Symfony UX
  (Stimulus/Turbo/Twig Components), shadcn kit, Tailwind CSS 4, Webpack Encore, KnpPaginator,
  Messenger + Scheduler, Workflow, Stripe Connect. State storage,
  testing approach, anything feature-specific.
- **🔒 GATE — Conformance (Constitution Check)**: list which rules apply and how the plan satisfies
  them — security via voters/`#[IsGranted]`/`access_control`; `declare(strict_types=1)` + `final`;
  no business logic / no Doctrine in controllers (repositories only); real invariants in
  `src/Validator`; enums for statuses; amounts in cents; listings via KnpPaginator + the `Table`
  component in a Turbo Frame; status changes only through the Workflow
  ([workflow-messenger.md](../../rules/technical/workflow-messenger.md)); payment rules
  ([payments-stripe.md](../../rules/technical/payments-stripe.md)); migrations + DBML
  ([database.md](../../rules/technical/database.md)); UX choice per
  [ux-stimulus-turbo.md](../../rules/technical/ux-stimulus-turbo.md); the **required** tests of
  [testing.md](../../rules/technical/testing.md). **Must pass before continuing.**
- **🔒 GATE — Scope**: check the feature against the V1 scope of the CDC (§8). A post-V1 item is
  flagged to the user before planning it.
- **ADR check**: does the plan make a structural choice (a new brick, engine, external service,
  payment mode, storage)? Then it needs an ADR — run `/new-adr` as the first task.
- **Reuse check**: for every capability, note the existing entity / service / validator / Twig
  component / Stimulus controller it reuses, or justify why a new one is needed. Never propose a new
  composer/npm package without justifying it here.
- **Design**: data model (entities/fields/relations), contracts (routes/inputs/outputs), services.
- **Skill mapping**: for each CRUD/listing slice, note the delegation — e.g. "Entity X CRUD →
  `/new-feature`", "Entity Y listing → `/make-listing`".
- **Complexity Tracking**: a table for any deviation from the rules —
  `Violation | Why needed | Simpler alternative rejected because`. Empty table = good.

Re-check the GATE after the design is written.

## Phase 4 — `tasks.md` (ordered, testable)

Write `docs/specs/NNN-slug/tasks.md`. Organize by **phases**, tasks formatted `[ID] [P?] [Story] …`:

- `[ID]` = `T001`… · `[P]` = parallel-safe (different files, no dep) · `[Story]` = `US1`/`US2`/… .
- **Phase 1 — Setup** · **Phase 2 — Foundational** (mark `CRITICAL — blocks all stories`) ·
  **Phase 3+ — per User Story** (priority order), each ending with a **Checkpoint** that restates its
  **Independent Test** · **Phase N — Polish** (docs, perf, a11y).
- Emit the test tasks [testing.md](../../rules/technical/testing.md) requires for the area
  (payment, voter, workflow guards, E2E journeys…), first in each story (they MUST fail before
  implementation).
- Always end with a **Docs** task: CDC, `docs/modele-de-donnees.dbml`, `docs/workflow-demande.md`
  or ADR updated in the same commit as the code when they are affected (global rule 13).
- Where a task is covered by a skill, say so: e.g. `T0xx [US1] Run /new-feature for …`.

## Phase 5 — Implement (only after approval)

Execute `tasks.md` in order **after the user approves it**. For CRUD/listing tasks, invoke
`/new-feature` and `/make-listing` rather than hand-writing. Apply all rules. Then verify:

```bash
make migration                   # review the SQL, update the DBML
make db-migrate
make lint-all
make phpunit
make e2e                         # when a journey changed
```

## Phase 6 — Analyze (consistency check)

Cross-check `spec ↔ plan ↔ tasks ↔ code`: every requirement maps to ≥1 task; every task traces to a
requirement; the conformance GATE is actually honored in the code. Report gaps; don't silently close
them.

---

## Report
Summarize the three artifacts, any deviation logged in Complexity Tracking, and the verification
results. Never install a package that wasn't justified in `plan.md`.

---
name: audit-existing
description: Audit the existing codebase against the project standards (English naming, shadcn components, Symfony validation, security, no duplication, accessibility, typing) and produce a prioritized report of what should be redone vs kept. Read-only — proposes work, does not implement. Use when the user asks to audit the code, find what doesn't follow the standards, or "/audit-existing".
---

# /audit-existing — Standards audit of the existing code

Produce a prioritized, evidence-based report of where the current code diverges from this project's
standards, and what to redo vs keep. **This skill does not implement anything** — it inventories and
recommends; fixes go through `/new-feature`, `/make-listing`, `/spec-feature` or manual work.

## Constitution = the standards to audit against
`CLAUDE.md` + `.claude/rules/**`. The audit dimensions:

1. **Naming** ([naming.md](../../rules/technical/naming.md)) — French/franglais identifiers,
   non-English method/variable/route names, accented or abbreviated names.
2. **Components / shadcn** ([components-shadcn.md](../../rules/technical/components-shadcn.md)) —
   hand-rolled components that have a shadcn equivalent; ad-hoc modals not using `Dialog`; duplicated
   markup that should be a shared component.
3. **Forms & validation** ([security.md](../../rules/technical/security.md),
   [backend-php.md](../../rules/technical/backend-php.md)) — forms/inputs not backed by a Symfony Form
   Type + Validator; business rules not expressed as constraints in `src/Validator`.
4. **Security** — routes without `#[IsGranted]`/`access_control`; raw role-string checks; unsanitized
   `|raw`; secrets in code.
5. **Backend conventions** — missing `declare(strict_types=1)`; business logic or Doctrine queries in
   controllers; non-`final` where it should be; untyped signatures.
6. **Duplication** — repeated markup/logic that should be factored into a component/service.
7. **Accessibility** ([frontend-twig.md](../../rules/technical/frontend-twig.md)) — missing labels,
   non-semantic clickable `div`s, missing `alt`/`aria-*`.
8. **Tests** ([testing.md](../../rules/technical/testing.md)) — the required tests missing: payment
   paths, webhook idempotence, `PickupRequestVoter` (third-party collector can't read an address),
   workflow guards, the two E2E journeys.
9. **Workflow** ([workflow-messenger.md](../../rules/technical/workflow-messenger.md)) — `status`
   assigned outside `Workflow::apply()`; transitions without a `status_history` row; slow side
   effects done inline instead of through Messenger; non-idempotent handlers.
10. **Payments** ([payments-stripe.md](../../rules/technical/payments-stripe.md)) — state changed on
    the browser return; webhook without signature check or event-id dedup; Stripe call without
    idempotency key; floats for money; amounts not frozen.
11. **Database** ([database.md](../../rules/technical/database.md)) — DBML out of sync with the
    mapping; missing indexes on filtered columns; N+1 on listings; string statuses instead of enums.
12. **Personal data** ([security.md](../../rules/technical/security.md)) — address/phone exposed
    before acceptance or after closure; uploads without real-type check or EXIF stripping; hard
    deletes instead of anonymization.

## Method (read-only)
1. **Inventory** the surface: controllers (`src/Controller`), entities, forms (`src/Form`),
   validators (`src/Validator`), templates (`templates/**`), components
   (`templates/components/**`, `src/Twig/Components/**`), Stimulus controllers (`assets/controllers`).
2. For each dimension, grep/scan for the divergence and record **file:line evidence** — never a vague
   claim. Useful signals: `grep -L 'declare(strict_types=1)' src/**/*.php`; controllers building DQL;
   `<div` with `onclick`/`data-action` acting as buttons; French identifiers; components duplicating a
   shadcn primitive; modal markup outside `Dialog`; `->setStatus(` outside the workflow; `float`
   on money; `|raw`; diff between `doctrine:mapping:info` and the DBML tables.
3. **Classify** each finding: `redo` (rewrite to standard) / `keep` (fine as-is) /
   `investigate` (needs a decision), with an **effort** (S/M/L) and **impact** (user-facing / risk /
   cosmetic).
4. **Don't fix anything.** If a quick win is obvious, note it as a recommendation.

## Output — `docs/audit/audit-<date>.md`
Write a committed report (create `docs/audit/` if missing):

- **Summary**: counts per dimension, top risks, top quick wins.
- **Findings table**: `# | dimension | file:line | issue | classification | effort | recommended skill`
  (e.g. → `/spec-feature`, `/new-feature`, manual). Most impactful first.
- **Suggested migration order**: primitives/components first (unblocks the rest), then screens, then
  cleanups. Call out anything that **blocks** others (e.g. a shared component still non-shadcn).
- **Explicitly "keep"** list — so the team knows what was reviewed and deliberately left alone.

## Report
Summarize the biggest divergences, the recommended sequencing, and which skill handles each cluster.
Offer to start the highest-value slice via the relevant skill — but only on
request.

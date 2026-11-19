---
name: new-adr
description: Record an Architecture Decision Record in docs/adr/ (context, decision, alternatives, consequences) and index it in docs/README.md. Use when a structural technical choice is made — a new brick or bundle, an engine, an external service, a payment or storage mode, a deployment change — or "/new-adr".
---

# /new-adr — Architecture Decision Record

The CDC (§2) requires structural decisions to be recorded in the repository as ADRs. One decision
per file, written in **French** (like the rest of `docs/`), short enough to read in two minutes.

## When an ADR is needed
- Adding a bundle/library that shapes the code (Workflow, VichUploader, UX Map, Nelmio…).
- Choosing between technical options with lasting consequences (engine, payment mode, storage,
  queue, deployment topology).
- Deliberately deviating from a rule in `CLAUDE.md` / `.claude/rules/**`.

Not needed for: a CRUD, a bug fix, a refactor that keeps the architecture.

## Step 1 — Gather (AskUserQuestion only if unclear)
The decision in one sentence, the context that forces it, the options really considered, and what
tipped the balance. If the decision is not taken yet, the ADR starts as `Proposé`.

## Step 2 — Write `docs/adr/NNNN-slug.md`
`NNNN` = next free 4-digit number in `docs/adr/` (`0001`, `0002`…), slug in French kebab-case.

```markdown
# NNNN. Titre de la décision

- Statut : Proposé | Accepté | Remplacé par [NNNN](NNNN-slug.md)
- Date : AAAA-MM-JJ

## Contexte
Le problème, les contraintes (CDC, délai, coût, compétences), ce qui rend la décision nécessaire.

## Décision
Ce qui est retenu, formulé de façon affirmative (« Nous utilisons… »).

## Alternatives écartées
- Option — pourquoi elle n'a pas été retenue.

## Conséquences
Ce que ça implique : positif, négatif, ce qu'il faudra surveiller ou revoir (et quand).
```

## Step 3 — Index and link
- Add the line to the ADR table in `docs/README.md`.
- If the decision changes a rule, update `CLAUDE.md` or the relevant `.claude/rules/**` file in the
  same commit, and link the ADR from it.
- An ADR is never rewritten after acceptance: a new ADR supersedes it (update the old one's status
  to « Remplacé par … »).

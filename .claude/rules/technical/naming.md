---
description: Naming conventions — English identifiers everywhere, framework casing rules. French only for user-facing text.
paths:
  - "**/*.php"
  - "**/*.twig"
  - "**/*.js"
  - "**/config/**/*.yaml"
---

# Naming conventions

> **All code identifiers are in English.** French is reserved for **user-facing text only**
> (labels, buttons, flash messages, page titles, emails) — and that text lives in `translations/`
> or templates, never in identifier names.

## English, always — the code

Everything a developer names is **English** and follows the framework's casing:

| Kind | Convention | Example |
|---|---|---|
| Class / interface / enum / trait | `PascalCase`, English | `PickupStatus`, `CollectionPointRepository` |
| Method / function | `camelCase`, verb-first, English | `findPublishedWithinRadius()`, `isBulky()` |
| Variable / property / argument | `camelCase`, English | `$startDate`, `$coursePeriod` |
| Constant / enum case | `UPPER_SNAKE_CASE` | `ROLE_ADMIN`, `STATUS_DRAFT` |
| Route **name** | `snake_case`, `app_` prefix, English | `app_intervention_new` |
| Route **path** | `kebab`/lowercase, English | `/course-period`, `/intervention/new` |
| Doctrine entity + column | English (`camelCase` property → framework maps the column) | `hoursCount`, `teachingBlock` |
| Twig template / partial | `snake_case` file, English | `templates/course_period/index.html.twig` |
| Twig component | `PascalCase`, English | `<twig:Dialog>`, `<twig:Button>` |
| Stimulus controller | `kebab-case`, English | `assets/controllers/tom_select_controller.js` |
| Translation **key** | `snake_case`, English, dotted | `intervention.start_date`, `flash.saved` |
| CSS class you author | `kebab-case`, English (rare — prefer components) | `.map-popup` |

- **No French, no franglais, no abbreviations** in identifiers: not `$dateDebut`, not `saison`,
  not `getEnseignants()`, not `app_ajouter`. Use `$startDate`, `season`, `getCollector()`,
  `app_..._new`.
- **No transliteration of accents** in code (`saison`, `annee`) — translate the concept
  (`season`, `year`).
- Booleans read as predicates: `isRemote`, `hasCapstoneProject`, `canEdit`.
- Collections are plural (`$interventions`); a single item is singular (`$intervention`).

## French — the words users read

- Labels, buttons, headings, flash messages, validation messages, emails: **French**, but authored
  as **translation keys** resolved from `translations/` (English keys → French values). Don't inline
  French strings as identifiers.
- Translation *values* are French; translation *keys* are English (`intervention.start_date: "Date
  de début"`).

## Migrating existing names

The current codebase has some French / snake mixed identifiers (e.g. `saison`, `start_date`
properties, `app_module_add`). When you touch such code:
- **Rename toward the convention** (English `camelCase`) if the rename is safely scoped (update all
  usages, add a Doctrine migration if a column name changes).
- If a rename is too wide to do safely in the current change, leave a `// TODO(naming):` note and
  raise it — don't propagate the old style into new code.
- New code always follows this rule from the start; consistency within a file wins for tiny local
  edits, the convention wins for anything new.

## See also
- Backend conventions: [backend-php.md](backend-php.md)
- Domain vocabulary (English entity names + their French meaning): [../business/pharenos.md](../business/pharenos.md)

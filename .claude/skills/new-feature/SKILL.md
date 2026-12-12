---
name: new-feature
description: Recipe for a complete CRUD (entity, enum, repository, migration, DBML, form, controller, paginated listing in a Turbo Frame, templates, translations, navigation entry, tests) following the Pharenos conventions. Typically for admin referentials (categories, collection points). Applied by the coder when a /feature plan points to it; call it directly only for a quick scaffold outside the pipeline, or "/new-feature".
---

# /new-feature — CRUD scaffolding

Generate a consistent CRUD for an entity. This is **plain Symfony CRUD**: Turbo Drive request /
redirect, listing in a Turbo Frame with KnpPaginator + the shadcn `Table`, shadcn `Dialog` for the
delete confirmation. Anything with a lifecycle, a payment or real business workflow is **not** a CRUD
→ use `/feature` with a full spec.

**Inside `/feature`** this file is a recipe: the coder applies Steps 0, 2 and 4 to what the plan
scoped; inputs (Step 1) come from `spec.md` / `plan.md`, and tests (Step 3) were already written by
test-writer from `test-plan.md`. **Called directly** (outside the pipeline), every step applies.

**Reference implementation**: the first CRUD built with this skill (planned: admin
`DeviceCategory`, CDC §7 IV.E) becomes the pattern to mirror. Until it exists, follow the steps
below literally; once it exists, read it before generating.

## Step 0 — Read the rules first
[backend-php.md](../../rules/technical/backend-php.md), [database.md](../../rules/technical/database.md),
[security.md](../../rules/technical/security.md), [frontend-twig.md](../../rules/technical/frontend-twig.md),
[components-shadcn.md](../../rules/technical/components-shadcn.md),
[ux-stimulus-turbo.md](../../rules/technical/ux-stimulus-turbo.md),
[testing.md](../../rules/technical/testing.md), and the domain in
[pharenos.md](../../rules/business/pharenos.md). Read the matching CDC section
(`docs/cahier-des-charges.md` §7) and the table in `docs/modele-de-donnees.dbml`.

## Step 1 — Gather inputs (AskUserQuestion only for what the CDC/DBML don't answer)
- **Entity name** (singular, PascalCase, English) and its **fields** — start from the DBML table.
  Enum-like columns → a backed enum in `src/Enum`. Money → `int` cents.
- **Relations** to existing entities.
- **Operations**: list / create / edit / delete. CDC rule: referential data **in use is deactivated,
  not deleted** — the delete action refuses (with a message) when rows depend on it.
- **Listing**: columns, search/filters, default sort (CDC lists them per screen).
- **Access**: admin referential → `ROLE_ADMIN` under `/admin`.

Derive names: `DeviceCategory` → route prefix `app_admin_device_category`, URL
`/admin/categories`, templates `templates/admin/device_category/`, translation prefix
`device_category.`.

## Step 2 — Generate files

Every PHP file: `declare(strict_types=1)`, typed params/returns, constructor injection, `final`
(except entities).

### 2a. Entity — `src/Entity/{Entity}.php` (+ `src/Enum/*` if needed)
- Attribute mapping, auto-increment int id, `datetime_immutable`, enums with `enumType:`.
- `#[ORM\Index]` on filtered columns; `#[UniqueEntity]` + `#[Assert\*]` for validation; business
  invariants in a custom constraint under `src/Validator`.

### 2b. Repository — `src/Repository/{Entity}Repository.php`
- `final`, extends `ServiceEntityRepository` with the `@extends` docblock.
- A `createListQueryBuilder(?{Entity}Filter $filter)` method returning a `QueryBuilder` with the
  joins the listing displays (`addSelect` — no N+1).

### 2c. Migration + DBML
```bash
make migration      # read the generated SQL
make db-migrate
```
Then update `docs/modele-de-donnees.dbml` so the table matches **exactly** (same commit).

### 2d. Forms — `src/Form/Admin/{Entity}Type.php` (+ `src/Form/Filter/{Entity}FilterType.php`)
- `final`, `data_class`. Proper field types (`EnumType`, `EntityType`, `MoneyType` with
  `divisor: 100` for cents). Labels are translation keys.
- Filter form: `GET`, `csrf_protection: false`, bound to a small readonly filter DTO.

### 2e. Controller — `src/Controller/Admin/{Entity}Controller.php`
- `final extends AbstractController`, `#[Route('/admin/…')]` + `#[IsGranted('ROLE_ADMIN')]` on the class.
- **index**: filter form → repository query builder → `PaginatorInterface::paginate(…, 10)`.
- **new / edit**: on valid submit persist, flash, `redirectToRoute(…, status: 303)`; on invalid
  submit render with **status 422** (Turbo needs it to display errors).
- **delete**: `POST` + CSRF check; refuse with a flash when the row is in use (offer deactivation).
- If an admin action must be logged (CDC: every admin action is journaled), dispatch through the
  existing admin-log service once it exists — don't invent a second one.

### 2f. Templates — `templates/admin/{entity}/`
- `index.html.twig`: title, « Ajouter » button, filter form and the list wrapped in
  `<turbo-frame id="{entity}_list" data-turbo-action="advance">`; shadcn `Table`;
  `{{ knp_pagination_render(pagination) }}`. Empty state when there is no row.
- `new.html.twig` / `edit.html.twig`: `form_row` per field (never split label/widget/errors).
- Delete: shadcn `Dialog` confirmation wrapping the CSRF-protected POST form.
- Install missing kit components first: `php bin/console ux:install <component> --kit shadcn`.

### 2g. Translations — `translations/messages.fr.xlf`
French labels, titles, flash messages, empty state. Keys in English `snake_case`, dotted.

### 2h. Navigation
Add the entry to the admin navigation (sidebar on desktop), with `aria-current="page"` on the active item.

## Step 3 — Tests (required, see testing.md)
- Functional: anonymous → redirected to login; `ROLE_USER` → 403; admin can list, create (valid +
  one invalid case → 422), and the « in use » delete is refused.
- Unit: any custom validator or rule-bearing method.
- A Foundry factory `src/Factory/{Entity}Factory.php` (`make:factory`), used by tests and the `main`
  story so fixtures contain realistic rows.

## Step 4 — Verify
```bash
make lint-all
make phpunit
make db-reset   # the migration chain still builds from zero, fixtures still load
```

## Step 5 — Report
Created/edited files, the migration to review, the DBML diff, and any choice that changed along the
way. Never install a composer/npm package without proposing it first.

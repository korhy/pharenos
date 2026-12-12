---
name: make-listing
description: Scaffold a paginated, filterable listing for an existing entity — repository query builder (no N+1), filter form + DTO, KnpPaginator in the controller, shadcn Table inside a Turbo Frame, empty state, translations. Applied by the coder when a /feature plan points to it; call it directly only for a quick listing outside the pipeline, or "/make-listing".
---

# /make-listing — Paginated listing scaffolding

Generate a listing for an **existing** entity: « Mes demandes », « Demandes à proximité »,
« Mes collectes », the admin lists… For a full entity → form → delete CRUD, use `/new-feature`.

**Inside `/feature`** this file is a recipe: the coder applies Steps 0 and 2–5 to what the plan
scoped; inputs (Step 1) come from `spec.md` / `plan.md`, and the tests of Step 6 were already written
by test-writer from `test-plan.md` (the verify part still applies). **Called directly**, every step
applies.

## Step 0 — Read the rules
[backend-php.md](../../rules/technical/backend-php.md), [database.md](../../rules/technical/database.md),
[security.md](../../rules/technical/security.md), [ux-stimulus-turbo.md](../../rules/technical/ux-stimulus-turbo.md),
and the screen's section in `docs/cahier-des-charges.md` §7 (it lists columns and filters).

## Step 1 — Gather inputs (from the CDC first, AskUserQuestion for the rest)
- **Entity** (must exist under `src/Entity`) and the **scope**: whose rows? (the current user's
  requests, requests within the collector's radius, everything for an admin).
- **Columns**, in order, with French headers. Statuses render through the `StatusBadge` component.
- **Filters** and **search**; **default sort**; page size **10** (CDC rule).
- **Row link** (detail route) and **access** (`ROLE_USER`, `ROLE_COLLECTOR`, `ROLE_ADMIN`).
- **Confidentiality**: for collector-facing lists of unaccepted requests, only city + rounded
  distance + content — never the address (see [pharenos.md](../../rules/business/pharenos.md)).

## Step 2 — Repository query
- A method returning a `QueryBuilder`, taking a readonly filter DTO (`src/Dto/Filter/…`) and the
  scope (e.g. the requester). Join + `addSelect` everything the columns show. **All DQL here.**
- Radius-based lists: bounding box on indexed coordinates, then `ST_Distance_Sphere`, sort by
  distance — see [database.md](../../rules/technical/database.md).
- Check that filtered/sorted columns are indexed; add an index (migration + DBML) if not.

## Step 3 — Filter form
`src/Form/Filter/{Entity}FilterType.php`: `GET`, `csrf_protection: false`, `data_class` = the DTO,
enum choices via `EnumType`, labels as translation keys.

## Step 4 — Controller action
- `GET`, `#[IsGranted(…)]` (and the voter when rows are scoped to the user).
- Filter form `handleRequest`, repository query builder, `paginate($qb, $request->query->getInt('page', 1), 10)`.
- Render the page; no Doctrine beyond the repository call.

## Step 5 — Template
- Filter form targeting the frame (`data-turbo-frame="{entity}_list"`), list wrapped in
  `<turbo-frame id="{entity}_list" data-turbo-action="advance">` so filters and pagination refresh
  only the list and stay bookmarkable.
- shadcn `Table` on desktop; on mobile (390 px first) rows become cards — same data, one component
  with responsive classes, not two templates.
- `{{ knp_pagination_render(pagination) }}` and an explicit **empty state** (Figma has one per list).
- Headers and empty-state text in `translations/messages.fr.xlf`.

## Step 6 — Tests & verify
- Functional: access control (anonymous / wrong role), scoping (a user never sees another user's
  rows), one filter applied. For collector lists: the address is **not** in the response.
- `make lint-all && make phpunit`; check the profiler's Doctrine panel shows a constant number of
  queries whatever the page size.

Report the created/edited files and any column/filter choice that changed along the way.

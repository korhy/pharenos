---
description: Database rules — MariaDB 11.8, migrations only, DBML kept in sync, enums, money in cents, geo columns, indexes, no N+1.
paths:
  - "**/src/Entity/**"
  - "**/src/Repository/**"
  - "**/migrations/**"
  - "**/config/packages/doctrine*.yaml"
  - "**/docs/modele-de-donnees.dbml"
---

# Database & Doctrine

> Source: CDC §5 « Modèle logique de données » and `docs/modele-de-donnees.dbml`.

## Engine
**MariaDB 11.8 LTS**, `utf8mb4`, identical in dev (`compose.yaml`), CI (`ci.yml` services) and
production (Coolify resource). `serverVersion=11.8.2-MariaDB` in every `DATABASE_URL`. See ADR 0001.

## The schema only evolves through migrations
- **Dev, CI and production all build the schema with `doctrine:migrations:migrate`.** Never
  `doctrine:schema:update` or `schema:create`, never hand-written SQL against a database. (Since ORM 3
  `schema:update` always diffs the full schema and would drop `messenger_messages` and
  `doctrine_migration_versions`.)
- Workflow: change the mapping → `make migration` → **read the generated SQL** (rename vs
  drop+add, data loss, default values on non-null columns over existing rows) → `make db-migrate`
  → `make db-reset` must still work from zero.
- One migration per coherent change, with a `getDescription()`. Never edit a migration already
  merged on `main`; write a new one.
- Production applies migrations at boot (`entrypoint.prod.sh`). A migration must be safe while the
  previous release is still serving (add first, remove in a later release).

## The DBML follows the entities
Any migration that adds, removes or changes a table or column updates
`docs/modele-de-donnees.dbml` **in the same commit** (global rule 13). Table and column names in
the DBML are the real `snake_case` names Doctrine generates.

## Mapping conventions
- Attributes only (`#[ORM\…]`), auto-increment `int` ids, `?int $id` with `#[ORM\GeneratedValue]`.
- **Enums**: statuses, types, reasons, conditions are PHP backed enums in `src/Enum`
  (`PickupStatus`, `CollectorStatus`, `VehicleType`, `CollectionPointType`, `ItemCondition`,
  `PaymentStatus`, `ReportStatus`, `UserStatus`) mapped with `enumType:` — the DBML lists the
  allowed values.
- **Money**: integer cents (`amount_cents`, `price_cents`), currency `char(3)` `EUR`. Prices and the
  split are **frozen** at payment time in `payment` / `pickup_item.unit_price_cents`: changing a
  tariff or the commission never modifies an already paid request.
- **Coordinates**: `DECIMAL(10,7)` (`latitude`, `longitude`), mapped as `string` in PHP (Doctrine
  returns decimals as strings) and converted at the boundary in a small `GeoPoint` value object.
- **Dates**: `datetime_immutable`, always set from `ClockInterface` (testable).
- **Address snapshot**: the request copies the address at publication (`street`, `postal_code`,
  `city`, `latitude`, `longitude`, `access_info`). Editing or deleting an address book entry never
  changes past requests.
- **Deletion = anonymization** for users (`status = anonymized`, personal fields cleared).
  Referential data in use (categories, collection points) is **deactivated**, not deleted.

## Queries
- All queries live in repositories; listings return a `QueryBuilder` handed to KnpPaginator
  (10 per page).
- **No N+1 on lists**: explicit `join` + `addSelect` for what the view displays; check the
  profiler's Doctrine panel for each new listing.
- **Indexes** on every filtered column: status, dates, `(latitude, longitude)`, foreign keys
  (Doctrine adds FK indexes; add the others with `#[ORM\Index]`).
- **Radius search**: a bounding-box `BETWEEN` on the indexed latitude/longitude first, then
  `ST_Distance_Sphere(POINT(lng, lat), POINT(:lng, :lat))` on the remaining rows. Register the DQL
  function rather than dropping to raw SQL.
- **Concurrent acceptance**: two collectors accepting at once → only the first wins. Use a
  pessimistic lock (`LockMode::PESSIMISTIC_WRITE`) or an atomic conditional `UPDATE … WHERE status =
  'published'` inside a transaction; the loser gets a clear message.

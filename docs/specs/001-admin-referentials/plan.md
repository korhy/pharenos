# Plan — 001 Référentiels d'administration

## Summary
Two admin CRUDs under `/admin` — device categories (with their price) and collection points — plus
the two foundations they need: **server-side geocoding** of collection-point addresses through the
Base Adresse Nationale (IGN Géoplateforme), behind a `Geocoder` interface, and an **admin action
log** written by a Doctrine listener for every create/update of a referential entity. Both CRUDs
follow the `/new-feature` recipe (listing in a Turbo Frame, KnpPaginator, shadcn `Table`), with
deactivation instead of deletion.

## 🔒 Gate — V1 scope
- In V1 (CDC §8): « Administration minimale : … catégories et tarifs, points de collecte ».
- Kept out (post-V1, CDC §8): bulk import, map, admin dashboard.
- Deferred by decision (spec Changelog): deletion and the « linked devices » column, until
  `pickup_item` / `pickup_request` exist. **CDC §8 updated** to say so.
- Pulled in by decision: admin action log (CDC §7.IV header, every admin action). Built once, reused
  by the later admin screens.

## 🔒 Gate — Conformance
| Rule | How the plan satisfies it |
|---|---|
| Security (security.md, CLAUDE.md #2) | `access_control ^/admin → ROLE_ADMIN` (exists) **and** `#[IsGranted('ROLE_ADMIN')]` on each admin controller class. No pickup request is touched, so no `PickupRequestVoter`. |
| No business logic / Doctrine in controllers (#3, #4) | Controllers orchestrate: filter form → repository query builder → paginator; save through `DeviceCategoryRepository::save()` / `CollectionPointEditor::save()`. Geocoding and change detection live in `CollectionPointEditor`; logging in a Doctrine listener. |
| Validation (#9) | Form Types + `#[Assert\*]` on entities; `UniqueEntity` on `DeviceCategory.name`; `Count(min: 1)` on accepted categories; postal code `Regex(^\d{5}$)`; price `Positive` + `LessThanOrEqual(1_000_000)`. Geocoding failure → `FormError` on the address fields. State changes POST + CSRF (Symfony forms). |
| Enums (#5) | `CollectionPointType` (`dechetterie`, `recycling_center`, `drop_off_point` — DBML values), `AdminAction` (`created`, `updated`). |
| Cents (#5) | `price_cents int`; `MoneyType` with `divisor: 100`, `currency: 'EUR'` (accepts « 12,50 » in `fr`). |
| Coordinates (database.md) | `DECIMAL(10,7)` mapped as `string`; converted at the boundary with a readonly `GeoPoint` value object. |
| Migrations + DBML (#13, database.md) | One migration for `device_category`, `collection_point`, `collection_point_device_category`, `admin_action_log`; DBML updated in the same commit (new `admin_action_log` table + `admin_action` enum). Indexes as in the DBML; `admin_action_log (subject_type, subject_id)` and `(occurred_at)`. |
| No N+1 (database.md) | Lists: categories have no relation shown; collection points list shows no categories (CDC columns), so no join needed. Edit form loads categories with one query (`EntityType` `query_builder` ordered by name). |
| Turbo vs Stimulus (ux-stimulus-turbo.md) | Turbo Drive for forms (redirect 303 / 422 on invalid); listing + filters + pagination in `<turbo-frame data-turbo-action="advance">`. No new Stimulus controller. |
| shadcn kit (#8) | Install `table`, `pagination`, `badge`, `textarea` (and `select` if the kit provides it; otherwise the form theme's styled native select) with `ux:install … --kit shadcn`. Reuse `Button`, `Card`, `Field`, `Input`, `Checkbox`, `Alert`. |
| English identifiers (#7) | Routes `app_admin_device_category_*`, `app_admin_collection_point_*`; URLs `/admin/categories`, `/admin/collection-points`; French only in `translations/`. |
| Accessibility | Sidebar `<nav aria-label>` with `aria-current="page"`; table `<caption>` (sr-only); filter form labelled; touch targets `h-11 md:h-9`; errors linked by the existing form theme. |
| Required tests (testing.md) | Functional per controller: anonymous → login redirect, `ROLE_USER` → 403, admin list/search/filter/paginate, create valid, create invalid → 422 with field error, edit, deactivate. Unit: `BanGeocoder` (MockHttpClient: found, not found, low score, postcode mismatch, transport error/timeout, 5xx), `GeoPoint`. Kernel (real database, they depend on the UnitOfWork): `CollectionPointEditor` (geocodes on new / changed address only), admin log listener (created with initial values, updated with changes, no-op update, no log without an admin user). E2E: one admin journey (create a category, then a collection point accepting it); the admin account is created by a Playwright `globalSetup` that pipes a password into `app:user:create-admin` in the test env and tolerates an existing account. |

## ADR check
- **ADR 0006 — Géocodage par la Base Adresse Nationale (Géoplateforme IGN)**: external service.
  Written now: `docs/adr/0006-geocodage-ban.md`.
- **ADR 0007 — Journal des actions d'administration par écouteur Doctrine**: cross-cutting
  mechanism every admin screen will rely on. Written now: `docs/adr/0007-journal-administration.md`.

## Reuse check
| Capability | Reuses | New because |
|---|---|---|
| Admin access | `access_control ^/admin`, `ROLE_ADMIN`, `UserFactory::admin()` | — |
| Forms | `form/form_theme_layout.html.twig` (labels, help, errors, ARIA) | — |
| Flash messages | `_flash_messages.html.twig` | — |
| Pagination | KnpPaginator (installed) | shadcn `pagination` template for Knp (recipe step 2f) |
| HTTP | `symfony/http-client` (installed) — scoped client | — |
| Clock | `ClockInterface` (already used by `LastLoginListener`) for `occurred_at` | — |
| Geocoding | — | No geocoder exists; the « new request » form will reuse it |
| Admin layout | `base.html.twig`, `_header.html.twig` | First admin page: needs a sidebar layout (CDC §3) |
| **New packages** | **None.** | |

## Design

### Data model
- `src/Enum/CollectionPointType.php`, `src/Enum/AdminAction.php`.
- `src/Entity/DeviceCategory.php` — table `device_category`: `name` varchar(100) unique (setter
  trims; MariaDB `utf8mb4_unicode_ci` makes the unique index and `UniqueEntity` case-insensitive),
  `description` text null, `priceCents` int, `isBulky` bool default false, `isActive` bool default true.
- `src/Entity/CollectionPoint.php` — table `collection_point`, DBML columns; `latitude`/`longitude`
  `DECIMAL(10,7)` as `string`; `getGeoPoint(): GeoPoint`, `locate(GeoPoint)`; `source` null for
  points created in the admin; `acceptedCategories` ManyToMany → join table
  `collection_point_device_category` (both FKs `ON DELETE CASCADE`, matching the DBML pk).
- `src/Geo/GeoPoint.php` — readonly `latitude`/`longitude` floats, range-checked; `toDecimalStrings()`.
- `src/Entity/AdminActionLog.php` — table `admin_action_log`: `id`, `admin_id` → `user.id` not null
  (users are anonymized, never deleted → `RESTRICT`), `action` `AdminAction`, `subject_type`
  varchar(100) (short class name), `subject_id` int, `changes` json null
  (`{field: {old, new}}`; collections as sorted id lists), `occurred_at` datetime_immutable.
- Marker interface `src/Admin/AdminAuditable.php` implemented by `DeviceCategory` and `CollectionPoint`.

### Geocoding
- `src/Geo/Geocoder.php` interface: `geocode(string $street, string $postalCode, string $city): GeoPoint`;
  throws `AddressNotFound` or `GeocodingUnavailable` (`src/Geo/Exception/`).
- `src/Geo/BanGeocoder.php`: scoped HTTP client `geocoder.client` (`base_uri: '%env(GEOCODER_BASE_URI)%'`,
  default `https://data.geopf.fr/geocodage` in `.env`, timeout 5 s). `GET /search?q=<street city>&postcode=<postalCode>&limit=1`.
  Accept the first feature only if `properties.score ≥ 0.6`, `properties.postcode` equals the input
  and `properties.type` is `housenumber` or `street`; coordinates are `[lon, lat]`. Transport errors,
  timeouts and non-2xx → `GeocodingUnavailable`.
- Test env: `src/Geo/InMemoryGeocoder.php` aliased to `Geocoder` in `when@test` (services.yaml);
  returns fixed coordinates, throws `AddressNotFound` for a street containing « introuvable » and
  `GeocodingUnavailable` for « indisponible ». E2E runs in `test` env, so it never calls the real API.

### Services
- `src/Service/CollectionPointEditor.php` — `save(CollectionPoint $point): void`: geocodes when the
  point is new or when street/postal code/city differ from the UnitOfWork's original data, then
  persists and flushes. Geocoding exceptions propagate (nothing persisted).
- `src/EventListener/AdminActionLogListener.php` — `#[AsDoctrineListener]` on `onFlush` + `postFlush`:
  in `onFlush`, for `AdminAuditable` insertions/updates (and their collection updates) when the
  current user (`Security::getUser()`) is a `User` granted `ROLE_ADMIN`, record the action and the
  change set (insertions: every field as `{old: null, new}`; skip empty update change sets); in `postFlush`, persist the `AdminActionLog` rows (insert ids
  now known) and flush once more, with a re-entrancy guard. No user (fixtures, console) → no log.

### Routes (all `ROLE_ADMIN`)
| Method | URL | Name |
|---|---|---|
| GET | `/admin` | `app_admin` → 302 to the categories list |
| GET | `/admin/categories` | `app_admin_device_category_index` (`?q=`, `?page=`) |
| GET, POST | `/admin/categories/new` | `app_admin_device_category_new` |
| GET, POST | `/admin/categories/{id}/edit` | `app_admin_device_category_edit` |
| GET | `/admin/collection-points` | `app_admin_collection_point_index` (`?q=`, `?type=`, `?page=`) |
| GET, POST | `/admin/collection-points/new` | `app_admin_collection_point_new` |
| GET, POST | `/admin/collection-points/{id}/edit` | `app_admin_collection_point_edit` |

### Forms
- `src/Form/Admin/DeviceCategoryType.php`: name, description (`TextareaType`, optional), priceCents
  (`MoneyType` divisor 100, EUR), isBulky, isActive.
- `src/Form/Admin/CollectionPointType.php`: name, type (`EnumType`, translated labels), street,
  postalCode, city, openingHours (optional), acceptedCategories (`EntityType` multiple expanded,
  ordered by name, inactive ones labelled « (inactive) »), isActive.
- Filters (GET, no CSRF) bound to readonly DTOs: `src/Form/Filter/DeviceCategoryFilterType.php` →
  `src/Dto/DeviceCategoryFilter.php` (`query`); `CollectionPointFilterType` → `CollectionPointFilter`
  (`query`, `type`); an unknown `type` makes the filter field invalid and is ignored.
- Repositories: `createListQueryBuilder(Filter)` — `LIKE` on name (categories), on name or city
  (points), `type =` filter, ordered by name.

### Controllers
`src/Controller/Admin/DashboardController.php` (redirect), `DeviceCategoryController.php`,
`CollectionPointController.php` — `final`, `#[IsGranted('ROLE_ADMIN')]`. Collection point save:
catch `AddressNotFound` → `FormError('collection_point.address.not_found')` on `street`;
`GeocodingUnavailable` → `FormError('collection_point.address.geocoding_unavailable')`; render 422.

### Templates
- `templates/admin/layout.html.twig` (extends `base.html.twig`): sidebar on `md:` and up, horizontal
  nav on mobile; entries Catégories, Points de collecte.
- `templates/admin/device_category/{index,new,edit,_form}.html.twig`,
  `templates/admin/collection_point/{index,new,edit,_form}.html.twig`; empty states; active/bulky as `Badge`.
- `_header.html.twig`: « Administration » link when `is_granted('ROLE_ADMIN')`.
- Knp pagination template from the shadcn `Pagination` component (`knp_paginator.template.pagination`).

### Translations
`messages.fr.xlf`: `admin.*`, `device_category.*`, `collection_point.*` (incl. type labels),
`flash.device_category.*`, `flash.collection_point.*`; `validators.fr.xlf`: unique name, price
bounds, postal code, at least one category, address not found, geocoding unavailable.

### Fixtures
`src/Factory/DeviceCategoryFactory.php`, `src/Factory/CollectionPointFactory.php` (fixed realistic
coordinates, no geocoding). `AppStory`: ~8 categories (one bulky, one inactive) and 2 points of each
type, each accepting several categories.

## Recipes
- Both CRUDs: follow `.claude/skills/new-feature/SKILL.md` steps 0, 2, 4 (minus delete).
- Both listings: follow `.claude/skills/make-listing/SKILL.md` for the filter DTO + Turbo Frame.
- `DeviceCategory` becomes the reference CRUD the recipe points to.

## Implementation order
1. Enums, `GeoPoint`, entities, repositories, migration, DBML.
2. `Geocoder` interface, `BanGeocoder`, `InMemoryGeocoder` (test alias), `.env` `GEOCODER_BASE_URI`.
3. `AdminAuditable`, `AdminActionLog`, `AdminActionLogListener`.
4. Admin layout, header link, `/admin` redirect, kit components, Knp pagination template.
5. US-1: device category list/search/new/edit (+ factory).
6. US-2: collection point list/search/filter/new/edit with `CollectionPointEditor` (+ factory).
7. Fixtures in `AppStory`, translations, E2E journey.
8. Docs.

## Docs to update
- `docs/modele-de-donnees.dbml`: `admin_action_log` + `admin_action` enum (others already match;
  adjust if the migration differs).
- `docs/cahier-des-charges.md` §8: « Reporté » — suppression des catégories et points de collecte
  (désactivation seulement d'ici là).
- ADR 0006, ADR 0007, and their rows in `docs/README.md`.
- README: `GEOCODER_BASE_URI` in the env notes.

## Complexity tracking
| Deviation | Why needed | Simpler alternative rejected because |
|---|---|---|
| Second `flush()` in `postFlush` of the log listener | Insert ids exist only after the first flush | Logging from each controller duplicates change-set code and is easy to forget on the next admin screen |
| `CollectionPointEditor` reads the UnitOfWork's original data | Geocode only when the address changed | Re-geocoding every save adds latency and a failure mode to an hours-only edit |
| Admin lists stay a horizontally scrolling `Table` on mobile, not cards (make-listing step 5) | Admin screens are designed desktop-first (CDC §3: side menu, 1280 px mock-ups); the mobile E2E journey passes | Card rows double the markup of two admin-only lists for a rare mobile use; revisit with the Figma admin theme |

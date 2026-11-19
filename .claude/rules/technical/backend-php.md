---
description: Backend conventions — PHP 8.5, Symfony 8, Doctrine 3, DI, typing.
paths:
  - "**/*.php"
  - "**/composer.json"
  - "**/composer.lock"
  - "**/config/**/*.yaml"
  - "**/config/**/*.php"
---

# Backend PHP / Symfony

## Base
- **PHP 8.5** (min `8.4`). `declare(strict_types=1)` at the top of **every** PHP file.
- Strict typing on params and returns; typed properties.
- `final` classes by default; open only when a class is genuinely meant to be extended. Doctrine
  entities are **not** `final` (proxies) — follow the existing `App\Entity\*`.
- Prefer DTOs, enums and Value Objects over loose arrays for structured data.

## Symfony
- Constructor injection everywhere; autowire/autoconfigure (`config/services.yaml`). No
  `ContainerAware`, no `new` of a service that has dependencies.
- **Thin controllers**: orchestration only — read the request, call a service/repository, render.
  No Doctrine queries and no business rules in the controller.
- Move real logic into dedicated services under `src/` (e.g. `src/Service/**`); a controller action
  should read as a short sequence of calls.
- All user input goes through a **Form Type + Validator** (Assert constraints on the entity /
  DTO) — never trust `$request` data directly. Custom rules live in `src/Validator`.
- **Statuses, types and reasons are PHP backed enums** (`src/Enum`), never free strings (CDC §9).
  Doctrine maps them with `enumType`.
- **Amounts are integers in cents** (`int $amountCents`), never floats.

## Doctrine
- Queries live in the **Repository** (or a dedicated Query service), never in a controller or
  template. This project uses paginated lists via `Knp\Component\Pager\PaginatorInterface` — build
  the `QueryBuilder`/query in the repository and pass it to the paginator.
- Avoid N+1: `join`/`addSelect` or configure fetch mode for the fields the view needs.
- Cohesive entities: mapping + light derived getters. No heavy application logic on the entity.
- Schema changes go through a migration (`make:migration`) — **review the generated SQL** before
  applying it, never hand-edit the DB.

## Conventions in this repo
- Entities use auto-increment integer IDs (`#[ORM\GeneratedValue] #[ORM\Column] private ?int $id`);
  keep that unless there's a reason to change.
- Collections initialised in the constructor (`new ArrayCollection()`), with `add*/remove*` keeping
  both sides of the association in sync.
- Repositories extend `ServiceEntityRepository` with the `@extends`/`@method` docblock.

## See also
- Security (authorization, secrets, input sanitization): [security.md](security.md)
- Testing strategy (PHPUnit, fixtures, isolation): [testing.md](testing.md)
- Frontend / Twig conventions: [frontend-twig.md](frontend-twig.md)
- UX decision tree (Stimulus / Turbo): [ux-stimulus-turbo.md](ux-stimulus-turbo.md)
- Database, migrations, DBML: [database.md](database.md)
- Payments: [payments-stripe.md](payments-stripe.md) · Workflow & async: [workflow-messenger.md](workflow-messenger.md)
- Domain model, roles, naming: [../business/pharenos.md](../business/pharenos.md)

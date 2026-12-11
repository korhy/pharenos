---
description: Testing strategy — PHPUnit (unit + functional), DAMA isolation, Foundry factories, Playwright E2E on the two key journeys.
paths:
  - "**/tests/**"
  - "**/*Test.php"
  - "**/phpunit.dist.xml"
  - "**/playwright.config.js"
  - "**/src/DataFixtures/**"
  - "**/src/Factory/**"
  - "**/src/Story/**"
---

# Testing

> Companion to [backend-php.md](backend-php.md). Unlike gestion-bachelor, tests are **not opt-in**
> here: the CDC (§2, §8, §9) makes some of them deliverables. « Une fonctionnalité est terminée quand
> elle est testée et déployée ».

## What must be tested (non-negotiable)

| Area | Test | Why |
|---|---|---|
| Payment | Functional: payment confirmed, payment abandoned, refund on cancellation, **single** transfer at closure | CDC §9 Paiement |
| Webhooks | Functional: invalid signature rejected, the same event delivered twice is processed once | Idempotence |
| Authorization | Functional: a third-party collector can **never** read the address of a request they did not accept; anonymous → login; wrong role → 403 | CDC §9 Sécurité |
| Workflow | Unit/functional: each transition's guard (who, from which status), and that it writes a `status_history` row | CDC §5, §7 |
| Business rules | Unit: price computation, caps (5 open requests, 3 accepted), handover code, distance | Rules in services |
| E2E (Playwright) | « publier une demande » and « accepter, collecter, déposer » | CDC §8 Livrables |

Beyond that, cover what carries a rule. Skip trivial getters, a listing returning 200, and
form-field-presence assertions.

## Stack
- **PHPUnit** — config `phpunit.dist.xml`, bootstrap `tests/bootstrap.php`.
- **`dama/doctrine-test-bundle`** — each test runs in a rolled-back transaction. Never truncate
  tables by hand.
- **Zenstruck Foundry** — factories in `src/Factory` (`make:factory`), stories in `src/Story`.
  Build test data with factories (`UserFactory::createOne(['roles' => ['ROLE_COLLECTOR']])`), not
  inline arrays. Fixtures (`make db-fixtures`) load the `main` story: accounts of each profile,
  requests in each status, categories, collection points (CDC §8 « Jeu d'essai »).
- **Stripe** is never called for real in tests: the payment gateway sits behind an interface
  (`PaymentGatewayInterface`) with an in-memory fake registered in `when@test`. Webhook tests post
  signed payloads built with the test secret.
- **Clock**: time-based rules (30-day expiry, 7-day auto-close) use `ClockInterface` and are tested
  with `MockClock`, never `sleep()` or real dates.

## Layout & naming
```
tests/
├── Unit/          # mirrors src/ — pure PHP, no kernel when avoidable (TestCase)
├── Functional/    # mirrors src/ — WebTestCase / KernelTestCase, real DB in a transaction
└── e2e/           # Playwright *.spec.js
```
- `declare(strict_types=1)`, `final` test classes, one class per subject suffixed `Test`.
- Hard-code URLs in functional tests (`'/demandes/nouvelle'`, not `generateUrl()`), so a renamed
  route fails the test.
- Services from `static::getContainer()`; never `new` a service that has dependencies.

## Running
```bash
make db-test                       # once: create + migrate the test database
make phpunit                       # full suite
make phpunit TEST=tests/Unit       # a subset
make e2e                           # Playwright (clears the test cache first)
```

## Playwright (E2E)
- `tests/e2e/*.spec.js`, config `playwright.config.js`: the Symfony CLI serves the app in the `test`
  env with **debug off** and the **production asset build** (CDC: « Playwright sur une application
  construite comme en production »). Two projects: `mobile` (Pixel 7) and `desktop`.
- After changing routes, security or templates locally, `make e2e` clears the test cache — with
  `APP_DEBUG=0` Symfony does not rebuild it on its own.
- Keep E2E specs on journeys; unit coverage belongs in PHPUnit.
- The `playwright-skill` under `.claude/skills/` is for exploratory checks; `tests/e2e` is the CI
  source of truth.

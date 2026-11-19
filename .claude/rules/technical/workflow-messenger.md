---
description: Pickup request lifecycle — Symfony Workflow (state machine, guards, status_history), Messenger, Scheduler (expiry/auto-close), emails.
paths:
  - "**/src/**/*.php"
  - "**/config/packages/workflow.yaml"
  - "**/config/packages/messenger.yaml"
  - "**/config/packages/scheduler.yaml"
  - "**/templates/emails/**"
---

# Workflow, Messenger & Scheduler

> Source: CDC §5 (règles de modélisation), §7 « Cycle de vie d'une demande », §9 « Briques
> complémentaires ». Human-readable reference: `docs/workflow-demande.md`.

## The request lifecycle is a state machine (`symfony/workflow`)
- One `state_machine` named `pickup_request`, `marking_store` = the `status` property backed by the
  `PickupStatus` enum. Places: `draft`, `published`, `accepted`, `collected`, `deposited`, `closed`,
  `cancelled`, `expired`.
- Transitions (and who fires them):

  | Transition | From → To | Actor |
  |---|---|---|
  | `publish` | draft → published | system, on the **payment confirmed** webhook |
  | `accept` | published → accepted | a validated collector (not the requester) |
  | `withdraw` | accepted → published | the accepted collector |
  | `confirm_handover` | accepted → collected | the collector, with the right handover code |
  | `declare_deposit` | collected → deposited | the collector, with a collection point + proof photo |
  | `close` | deposited → closed | the requester, or the scheduler after 7 days |
  | `cancel` | published, accepted → cancelled | the requester (or an admin) |
  | `expire` | published → expired | the scheduler after 30 days without a collector |

- **Never assign `status` directly.** Every change goes through `WorkflowInterface::apply()`; a
  status setter, if any, is not called from application code.
- **Guards** carry the rules: `#[AsGuardListener]` / `guard:` expressions using the voter
  (`is_granted('ACCEPT', subject)`), caps (5 open requests per requester, 3 accepted-not-deposited
  per collector), « a collector cannot accept their own request », « `close` is blocked while a report
  is open or the collector cannot receive payouts ».
- **Every transition writes a `status_history` row** (from, to, actor — null for automatic ones,
  timestamp) in one listener on `workflow.pickup_request.completed`. Not in each controller.
- Side effects (email to the other party, refund on `cancel`/`expire`, transfer on `close`) are
  listeners on `workflow.pickup_request.completed.<transition>` that **dispatch messages**; they
  don't do the slow work inline.
- Controllers expose one POST action per transition (CSRF), check the voter, call `apply()`,
  answer with a redirect or a Turbo Stream — see [ux-stimulus-turbo.md](ux-stimulus-turbo.md).

## Messenger (transport Doctrine)
- Transports: `async` (Doctrine, `messenger_messages` created by migration — `auto_setup=0`),
  `failed`. Emails (`SendEmailMessage`) are routed to `async`.
- Messages are small, serializable DTOs carrying **ids**, not entities. Handlers reload the entity
  and are **idempotent**: a message handled twice must not send two emails or pay twice.
- The worker runs as its own container (`worker` in `compose.yaml`; `APP_MODE=worker` in
  production) with `messenger:consume --all --exclude-receivers=failed`. Failed messages are
  inspected with `messenger:failed:show` and retried with `messenger:failed:retry`.

## Scheduler (`symfony/scheduler`)
- One schedule (`#[AsSchedule('default')]`) with recurring messages: **expire** published requests
  older than 30 days, **auto-close** deposited requests older than 7 days (skipping those with an
  open report). The worker consumes the `scheduler_default` transport (`--all` includes it).
- The handlers select the candidate requests in a repository and apply the transition one by one,
  each in its own transaction — one failure doesn't block the batch.
- Time comes from `ClockInterface` (tested with `MockClock`).

## Emails
- Symfony Mailer + Twig templates under `templates/emails/` (`TemplatedEmail`), French content via
  translations, sender from `MAIL_SENDER`. Absolute links need `DEFAULT_URI` (no request in the
  worker).
- Each status change emails the **other** party (CDC §7). Dev catches everything in Mailpit
  (http://localhost:8027).

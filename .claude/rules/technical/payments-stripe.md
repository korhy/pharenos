---
description: Stripe Connect payments — separate charges & transfers, Checkout, Connect onboarding, signed idempotent webhooks, idempotency keys, frozen amounts in cents.
paths:
  - "**/src/**/*.php"
  - "**/config/packages/*.yaml"
  - "**/.env*"
---

# Payments — Stripe Connect

> Source: CDC §9 « Paiement » and ADR 0004. **Any payment-related change is non-trivial → use
> `/feature` (full spec).**

## Model: separate charges and transfers
The requester pays the **platform** at publication (Stripe Checkout, hosted page). The collector's
share is **transferred** to their connected account at closure, referencing the original charge
(`source_transaction`). The collector is unknown at payment time and funds are held until the
deposit is proven — this is why this mode is used.

## Non-negotiable rules
1. **No card, identity or IBAN data ever transits through the app.** Checkout for payments, the
   hosted Connect onboarding for collectors. We store Stripe ids only (`checkout_session_id`,
   `payment_intent_id`, `transfer_id`, `refund_id`, `payment_account_id`).
2. **A payment's state only changes on a webhook whose signature is verified** — never on the
   browser's return URL (the success page only displays « paiement en cours de confirmation »).
3. **Webhooks are idempotent**: the Stripe event id is recorded; an event already recorded is
   acknowledged (200) and ignored. The controller verifies the signature, stores the event, and
   **dispatches a Messenger message**; the handler does the work (retried on error).
4. **Every transfer and refund carries an idempotency key derived from the request**
   (`transfer-<reference>`, `refund-<reference>`): a double click or a replayed job never pays twice.
5. **Amounts are integer cents, frozen** in `payment` at payment time (`amount_cents`,
   `platform_fee_cents`, `collector_amount_cents`). Tariff or commission changes never touch a paid
   request.
6. **The transfer is fired by the `close` transition** and refused if a report is open or the
   collector's account has `payouts_enabled = false`.
7. **Refunds**: automatic and full on `cancel` (before collection) and `expire`. After collection, a
   refund goes through a report and an admin decision (full or partial).

## Code structure
- All Stripe calls go through **one interface** (`App\Payment\PaymentGatewayInterface`) with a
  `StripePaymentGateway` implementation (`stripe/stripe-php`). Tests use an in-memory fake — Stripe is
  never called in the test suite.
- Webhook endpoint: `POST /webhook/stripe`, outside the firewall's login requirement, CSRF-exempt
  (the signature is the authentication), rate-limited.
- Keys: `STRIPE_SECRET_KEY`, `STRIPE_WEBHOOK_SECRET` from the environment / secrets vault, **test
  keys everywhere except production**. Local webhooks: `make stripe-listen` (Stripe CLI container),
  then copy the printed `whsec_…` into `.env.local`.

## Tests (required — see [testing.md](testing.md))
Payment confirmed → request published; payment abandoned → stays draft and can be resumed; refund on
cancellation; transfer happens **once** at closure; a replayed webhook changes nothing; a bad
signature is rejected (400).

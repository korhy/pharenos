---
description: Pharenos business rules — domain model, roles, request lifecycle, confidentiality, caps, V1 scope. Always loaded.
paths:
  - "**/*"
---

# Pharenos — business rules

Pharenos connects **particuliers** who want to get rid of electronic devices with independent
**collecteurs** who pick them up at home and drop them at a referenced **point de collecte**
(déchetterie, recycling centre, drop-off point). The requester pays online at publication; the
collector is paid only once the deposit is proven. Every step is traced.

Full specification: `docs/cahier-des-charges.md` (read the relevant section before building a
feature). Data model: `docs/modele-de-donnees.dbml`. Mockups: Figma (64 screens), linked from
`docs/README.md`.

## Domain model (English entity names — French meaning)

| Entity | Meaning | Notes |
|---|---|---|
| `User` | compte | One account per person; status `active` / `suspended` / `anonymized` |
| `CollectorProfile` | profil collecteur | 1-1 optional extension of `User`; `pending` / `approved` / `rejected`; SIRET, vehicle, radius (5/10/20/50 km), base city + coordinates, Stripe account |
| `Address` | adresse du carnet | Address book entry, geocoded (post-V1: addresses typed in the request) |
| `DeviceCategory` | catégorie d'appareil | Name (unique), `price_cents`, bulky flag, active flag |
| `CollectionPoint` | point de collecte | Type, address + coordinates, opening hours, accepted categories (N-N), active flag |
| `PickupRequest` | demande de ramassage | The aggregate root: unique `reference`, status, address **snapshot**, hashed handover code, deposit proof |
| `PickupItem` | appareil | Category, label, quantity, condition (`working` / `out_of_order`), photo, frozen `unit_price_cents` |
| `AvailabilitySlot` | créneau | 1 to 5 slots within the next 30 days; one `is_selected` at acceptance |
| `StatusHistory` | historique | One row per transition (from, to, actor, date) |
| `Payment` | paiement | 1-1 with the request; frozen amounts in cents; Stripe ids |
| `Report` | signalement | Opened by either party from `accepted`; blocks auto-close and payout |

## Roles
- **Visiteur** (anonymous): public pages, sign-up, login.
- **Particulier** — `ROLE_USER`, every account: publish, follow, cancel requests, confirm the
  handover, report a problem.
- **Collecteur** — `ROLE_COLLECTOR` *in addition*, only after admin approval of the collector profile
  **and** a payout-ready Stripe account. Keeps the particulier space.
- **Administrateur** — `ROLE_ADMIN`: validate collectors, moderate requests, handle reports, manage
  categories/tariffs and collection points, refunds. Created by console or by another admin.

## Request lifecycle
`draft → published → accepted → collected → deposited → closed`, with `withdraw` (back to published),
`cancel` (before collection) and `expire` (30 days without collector). Details, actors and side
effects: [../technical/workflow-messenger.md](../technical/workflow-messenger.md) and
`docs/workflow-demande.md`.

## Rules that are easy to get wrong
- **Confidentiality**: before acceptance a collector sees only the city, the distance rounded to the
  km and the content; the exact address, access info and phone are revealed to the accepting
  collector only, until closure. On maps, unaccepted requests are placed imprecisely.
- **Handover code**: 4 digits shown to the requester at acceptance, entered by the collector at
  pickup; stored hashed; 5 wrong codes → locked + report opened.
- **Caps**: a requester has at most **5 open requests**; a collector at most **3 accepted and not
  deposited**. A collector cannot accept their own request.
- **First collector wins** when two accept at the same time (database lock).
- **Deposit**: collection point chosen among those accepting **all** the categories of the request,
  sorted by distance; proof photo mandatory.
- **Closure**: by the requester's confirmation or 7 days after deposit; blocked by an open report;
  triggers the collector's payout.
- **The request is published only when the payment is confirmed server-side** (webhook). A failed or
  abandoned payment leaves it in `draft`, resumable.
- **Data wipe checkbox**: at step 3 the requester confirms they erased personal data from the devices.
- Lists are paginated by **10**; forms validated server-side with one message per field; every
  deletion asks for confirmation (`Dialog`).
- Every status change emails the other party.

## V1 scope (first production: 28/11/2026 — CDC §8)
**In**: sign-up/verification/login/reset; new request + payment + my requests + detail + cancellation
with refund; collector profile with SIRET + Stripe account; nearby requests (list sorted by distance),
acceptance, handover code, deposit with photo; closure, payout, 30-day expiry; minimal admin
(validate collectors, categories & tariffs, collection points, refund); legal pages; status emails.

**Post-V1** (don't build unless asked): address book, maps, report form (a contact email replaces it),
admin dashboard, advanced filters, bulk import, self-service data export, collector pause and
self-service withdrawal, detailed user guides, full Figma theme. Bonus list: CDC §10.

## Vocabulary (UI in French, code in English)
demande de ramassage → `PickupRequest` · collecteur → collector · particulier / demandeur →
requester · point de collecte → `CollectionPoint` · code de remise → handover code · dépôt →
deposit · désistement → withdrawal · signalement → `Report` · créneau → `AvailabilitySlot` ·
versement → transfer / payout · commission → platform fee.

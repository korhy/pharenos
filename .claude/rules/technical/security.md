---
description: Security rules — authorization (roles + PickupRequestVoter), authentication, rate limiting, uploads, secrets, GDPR.
paths:
  - "**/*.php"
  - "**/config/packages/security.yaml"
  - "**/config/packages/*.yaml"
  - "**/templates/**/*.twig"
  - "**/.env*"
---

# Security

> Companion to [backend-php.md](backend-php.md). Security concerns are never optional — apply these
> rules to every controller, form, entity and template. Source: CDC §6 and §9 « Sécurité et données
> personnelles ».

## Authorization (never bypass)
- **Always** enforce access through Symfony's security layer: `#[IsGranted]` attributes,
  `access_control` in `security.yaml`, voters, or `$this->isGranted()` / the `Security` service.
- Never hand-roll role checks with raw string comparisons in business code. The roles are
  `ROLE_USER` (particulier — every account), `ROLE_COLLECTOR` (validated collector, inherits
  `ROLE_USER`) and `ROLE_ADMIN`. See [../business/pharenos.md](../business/pharenos.md).
- `ROLE_COLLECTOR` is granted **only** once the collector profile is approved by an admin, and
  removed when the approval is withdrawn or the collector pauses. The role alone never proves that a
  user may act on a given request.
- **Every access to a pickup request goes through `PickupRequestVoter`** (CDC §6): the voter checks
  the link between the user and the request (requester, accepted collector, admin) and the status.
  Attributes are explicit (`VIEW`, `VIEW_CONTACT`, `ACCEPT`, `CANCEL`, `CONFIRM_HANDOVER`,
  `DECLARE_DEPOSIT`…), never a generic `EDIT`.
- **Address & phone confidentiality**: until acceptance, collectors see only the city, the rounded
  distance and the content. The exact address, access info and phone are visible to the accepting
  collector only, and only until closure. A functional test proves a third-party collector can never
  read an address of a request they did not accept.
- Admin actions live under `^/admin` (`access_control` → `ROLE_ADMIN`) **and** carry
  `#[IsGranted('ROLE_ADMIN')]` (defence in depth). Every admin action is logged (who, what, when).
- Admin accounts are created by a console command or by another admin — never by public sign-up.

## Authentication
- `form_login` against `App\Entity\User` (provider on `email`), CSRF on, « remember me ».
- Identical error message whether the email exists or not (login, forgotten password).
- Email verification (`symfonycasts/verify-email-bundle`) before publishing or accepting a request;
  password reset (`symfonycasts/reset-password-bundle`): single-use link valid 1 hour.
- Passwords: 12 characters minimum + `#[Assert\NotCompromisedPassword]`; hashed with the `auto`
  hasher, never stored or compared in plaintext.
- Suspended accounts cannot log in (user checker).

## Rate limiting (`symfony/rate-limiter`)
Login (5 failures / 15 min — `login_throttling`), sign-up, forgotten password, and the **handover
code** entry (5 wrong codes → locked + a report is opened). The handover code is **hashed** and
compared in constant time (`hash_equals` / password hasher), never stored in clear.

## Input handling & injection
- All user input passes through a **Form Type + Validator** (or `#[MapRequestPayload]` DTO).
  Never trust `$request` data directly.
- **State changes are POST only, CSRF-protected** — including every workflow transition button
  (accept, cancel, confirm…). No state change on GET.
- Doctrine: always parameter binding, never concatenate input into DQL/SQL.
- Any user HTML rendered with `|raw` is sanitized first (`symfony/html-sanitizer`) — default: don't.

## Uploaded files (photos, deposit proofs)
- Check the **real MIME type** (`#[Assert\Image]` / `File` with `mimeTypes`: JPEG, PNG, WebP) and the
  size (5 MB max); regenerate the file name; store **outside the web root** (`var/storage`, served
  through a controller that runs the voter).
- **Strip EXIF metadata** (it can contain GPS coordinates) before storing.

## Secrets
- No secrets in code, fixtures or templates. `.env` holds non-secret defaults only; real values in
  `.env.local` (git-ignored), the Symfony secrets vault, or Coolify's environment variables.
- Stripe keys and the webhook secret are distinct between test and production; development uses
  test mode only. See [payments-stripe.md](payments-stripe.md).
- Never log secrets, tokens, card data or full credentials.

## Transport & headers
- HTTPS everywhere; cookies `Secure`, `HttpOnly`, `SameSite=Lax`.
- Security headers through NelmioSecurityBundle (CSP, HSTS, Referrer-Policy) once installed.

## Personal data (GDPR)
- Minimal collection; retention periods documented in the GDPR register.
- Account deletion **anonymizes** (closed requests stay for statistics, without personal data);
  refused while a request is in progress.
- Contact data is masked after closure. Data export on request (self-service is post-V1).

## Output / templates
- Rely on Twig auto-escaping; `|raw` only on server-sanitized content.
- Never expose internal IDs or personal data beyond what the view needs — use the request
  `reference` in URLs shown to users where possible.

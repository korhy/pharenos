---
description: Official Symfony framework best practices, reconciled with this project's stack. Applies to controllers, services, config, forms, templates, security and tests.
paths:
  - "**/*.php"
  - "**/config/**/*.yaml"
  - "**/templates/**/*.twig"
  - "**/translations/**"
---

# Symfony best practices

> The official list: <https://symfony.com/doc/current/best_practices.html>. These are the framework
> authors' recommendations. This file restates them **as rules for this repo** and reconciles the
> few points where a deliberate project choice overrides the default. Where an existing rule already
> covers a topic in more detail, follow that rule — links under each section.

## Project reconciliation (read first)

One best practice is **intentionally overridden** by this project's stack — do **not** "fix" the
code toward the Symfony default here:

- **Web assets → Webpack Encore, not AssetMapper.** Symfony now recommends AssetMapper, but this
  project builds assets with **Webpack Encore** (`webpack.config.js`, `encore_entry_*_tags`). That is
  the standard here — see [frontend-twig.md](frontend-twig.md) and
  [frontend-styling.md](frontend-styling.md). Don't migrate to AssetMapper or propose it as cleanup.

Interactivity uses **Stimulus + Turbo** (Drive everywhere, Frames for filters/pagination, Streams
for status updates) and Twig Components; see [ux-stimulus-turbo.md](ux-stimulus-turbo.md).

Everything else below is in force.

## Creating the project
- **Default directory structure.** Keep the flat, standard layout (`src/`, `config/`, `templates/`,
  `public/`…). Don't reorganize into custom top-level folders.

## Configuration
- **Environment variables for infrastructure config** (DB URL, mailer DSN, hostnames) — values that
  change per machine. Real values in `.env.local` / the environment, never committed. See the
  secrets rules in [security.md](security.md).
- **Secrets vault for sensitive values** (API keys, tokens) — `symfony/dotenv` + Symfony secrets,
  never hardcoded. See [security.md](security.md).
- **Parameters for application config** — values that are the same on every machine (feature toggles,
  a sender address) go in `config/services.yaml` under a **short, `app.`-prefixed** name
  (`app.some_option`) to avoid collisions.
- **Constants for options that rarely change** — expose them as class constants (usable from Twig and
  entities) rather than parameters when they're effectively fixed (e.g. page size).

## Business logic
- **No bundles for your own application code.** Organize under the `App\` namespace in `src/`. Bundles
  are only for genuinely reusable, cross-project components.
- **Autowiring + autoconfiguration.** Rely on the default `services.yaml`; inject by type-hint. No
  manual wiring unless a service genuinely needs it. See [backend-php.md](backend-php.md).
- **Services are private.** Don't fetch services via `$container->get()`; inject them. `public`
  services are the exception, justified case by case.
- **Doctrine mapping via PHP attributes** (`#[ORM\*]`) on the entity — the project already does this;
  keep it. See [backend-php.md](backend-php.md).

## Controllers
- **Extend `AbstractController`.** Use its shortcuts (`render`, `redirectToRoute`, `isGranted`,
  `addFlash`, `createForm`, `isCsrfTokenValid`).
- **Attributes for routing / caching / security** — `#[Route]`, `#[IsGranted]`, `#[Cache]` on the
  action, not YAML/XML config files. Referential mutations carry `#[IsGranted('ROLE_ADMIN')]` — see
  [security.md](security.md) and the domain roles in
  [../business/pharenos.md](../business/pharenos.md).
- **Dependency injection, not the container.** Type-hint services as action/constructor arguments.
- **Entity Value Resolver** — type-hint the entity (`function show(PickupRequest $pickupRequest)`) to auto-fetch it
  and get a 404 when missing. When the lookup needs real query logic, do it in a repository instead.
- **Thin controllers.** Orchestration only — no business logic, no Doctrine queries in the controller
  (queries live in repositories). This is the project's rule #3/#4 — see
  [backend-php.md](backend-php.md).

## Templates
- **Snake_case template names and variables** (`school_year/index.html.twig`, `{{ used_hours }}`).
  See [naming.md](naming.md) (English identifiers; French only in user-facing text via translations).
- **Prefix partial/fragment templates with an underscore** (`_delete_form.html.twig`,
  `_pagination.html.twig`) so partials are distinguishable from full pages. *Adopt this for new
  partials*; some existing partials (`delete_form.html.twig`, `pagination/knp_pagination.html.twig`,
  `flashMessages.html.twig`) predate it and are renamed when touched (update every `include`).
- Reuse Twig components over duplicated markup — see [components-shadcn.md](components-shadcn.md) and
  [frontend-twig.md](frontend-twig.md).

## Forms
- **Forms are PHP classes** (`src/Form/**`, one per use case), not built inline in controllers.
- **Buttons live in the template**, not in the form type, so a form stays agnostic to where it's used
  (this project renders submit buttons with `<twig:Button type="submit">`).
- **Validation constraints on the underlying object** (`#[Assert\*]` on the entity / DTO), so the
  rules are reused everywhere the object is. For unmapped form fields, put the constraints in the
  field's `constraints` option. Custom business rules are constraints in `src/Validator`. See
  [backend-php.md](backend-php.md) and [security.md](security.md).
- **One action renders and processes the form** (`handleRequest` + `isSubmitted() && isValid()`), not
  separate new/create actions.
- **Render fields with `{{ form_row(...) }}`, not split `form_label` + `form_widget` + `form_errors`.**
  `form_row` is the single source of truth for a field's markup: it applies the project form theme
  (`form_theme_layout.html.twig`), including custom `block_prefix` rows like `switch_row` (the shadcn
  Switch) and the help-tooltip label. Splitting the parts silently bypasses the theme — e.g.
  `form_widget` on a `block_prefix: 'switch'` field falls back to a plain checkbox. Wrap `form_row` in
  a layout `<div>` for spacing/grid; pass field tweaks through the type or `form_row`'s variables.
  **Rare, justified exceptions only** — and then keep the label/errors on their own
  `form_label`/`form_errors` calls so the field stays accessible.

## Internationalization
- **XLIFF format** for translation files under `translations/` (best tooling + XML validation +
  translator notes).
- **Translation keys, not content, as the message id** — English, dotted, `snake_case`
  (`pickup_request.created_at`), describing purpose not location; French text is the *value*. See
  [naming.md](naming.md).

## Security
- **A single (real) firewall.** The `main` firewall handles auth; the `dev` entry only disables
  security for profiler/assets. Don't add firewalls unless there are genuinely two auth systems.
- **`auto` password hasher** (already configured) — never store or compare plaintext; hash through the
  password hasher. See [security.md](security.md).
- **Voters for fine-grained / object-level authorization.** When access depends on the object
  (requester, assigned collector) or the logic gets complex, write a Voter instead of inlining checks in
  the controller or a long `#[IsGranted]` expression. See [security.md](security.md).

## Tests
- **Smoke-test your URLs.** A PHPUnit data-provider test that each key route returns a successful (or
  expected) status catches trivial breakage cheaply.
- **Hard-code URLs in functional tests** (use the literal path, not `generateUrl()`), so renaming a
  route makes the test fail and forces you to add a redirect. See [testing.md](testing.md).

## See also
- Backend / Symfony conventions: [backend-php.md](backend-php.md)
- Security (authorization, secrets, input): [security.md](security.md)
- Naming (English identifiers, translation keys): [naming.md](naming.md)
- Templates / components: [frontend-twig.md](frontend-twig.md) · [components-shadcn.md](components-shadcn.md)
- Assets & interactivity (project overrides): [frontend-styling.md](frontend-styling.md) · [ux-stimulus-turbo.md](ux-stimulus-turbo.md)
- Testing strategy: [testing.md](testing.md)

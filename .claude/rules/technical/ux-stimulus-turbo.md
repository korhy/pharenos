---
description: Decision tree — Turbo Drive / Frames / Streams vs Stimulus, and how to wrap JS libraries (maps).
paths:
  - "**/assets/**/*.js"
  - "**/src/Twig/Components/**/*.php"
  - "**/templates/components/**/*.twig"
  - "**/*.twig"
---

# UX — Turbo / Stimulus

The CDC (§9) fixes the Turbo usage. Pick the **lightest layer that does the job**:

| Need | Use | Example in Pharenos |
|---|---|---|
| Navigation, form submit + redirect | **Turbo Drive** (on everywhere, free) | Every CRUD, the request steps |
| Refresh one region without a full page | **Turbo Frame** | Filters and pagination of every listing |
| Server pushes a fragment after an action | **Turbo Stream** | Status badge / timeline after a transition |
| Client-only behaviour, library glue | **Stimulus** | Dialog, tabs, clipboard, the map, address autocomplete |

- **Turbo Drive**: forms answer with a redirect (303) on success and **422** on validation errors,
  otherwise Turbo does not render the errors.
- **Turbo Frames for filters & pagination**: wrap the listing in `<turbo-frame id="…_list">`, the
  filter form targets the frame (`data-turbo-frame`), and advance the URL (`data-turbo-action="advance"`)
  so the filtered page is bookmarkable. The controller does not change: it renders the full page,
  Turbo extracts the frame.
- **Turbo Streams for status updates**: after a transition, return `turbo_stream` templates
  (`*.stream.html.twig`) that replace the status badge and the timeline, with a normal redirect
  as the non-Turbo fallback. Live updates through Mercure are a bonus (CDC §10), not V1.
- **Live Components are not part of the stack.** Do not add `symfony/ux-live-component` without an ADR.

## Stimulus
- Controllers in `assets/controllers/`, auto-registered (`stimulus_bootstrap.js`,
  `assets/controllers.json` for UX packages). Reuse/extend before adding one.
- Every POST action button keeps the CSRF token (`csrf_protection_controller.js` is installed).

## Wrapping a JS library — always via a Stimulus controller
Maps (Symfony UX Map + Leaflet + OpenStreetMap) and address autocomplete (Base Adresse Nationale,
called **server-side** through `HttpClient`) follow the same pattern:

- Add the dependency only when used, after proposing it (global rule 1).
- Initialise in `connect()`, read options from `data-*-value`, **tear down in `disconnect()`** so
  instances don't leak across Turbo navigations.
- Library-owned DOM is styled in `assets/styles/**`; your own markup uses Tailwind utilities — see
  [frontend-styling.md](frontend-styling.md).
- Map positions of unaccepted requests are **deliberately imprecise** (city centre or a random
  offset of a few hundred metres) — the precision is decided server-side, never in JS.

## See also
- Template conventions (no inline JS, Encore): [frontend-twig.md](frontend-twig.md)
- Workflow transitions behind the buttons: [workflow-messenger.md](workflow-messenger.md)

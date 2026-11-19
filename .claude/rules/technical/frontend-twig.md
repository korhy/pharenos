---
description: Frontend conventions — Twig templates, Twig Components, Webpack Encore, accessibility.
paths:
  - "**/*.twig"
  - "**/assets/**"
  - "**/*.css"
  - "**/*.js"
  - "**/webpack.config.js"
---

# Frontend Twig

## Principles
- Twig stays **declarative**: minimal logic, no heavy processing, no Doctrine queries.
- **Components start from the shadcn kit.** New UI components are installed from the Symfony UX
  Toolkit shadcn kit and composed from — see [components-shadcn.md](components-shadcn.md). Modals use
  the `Dialog` component.
- **Reuse partials/components instead of duplicating markup.** Before adding markup, check for an
  existing component under `templates/components/**` (kit-installed like `Dialog`, `Table`,
  `Badge`, or project ones like `StatusBadge`, the navigation bars…). Extract a component as soon as markup
  repeats.
- **No inline `<script>`**: JS goes through Webpack Encore + Stimulus/Turbo (see
  [ux-stimulus-turbo.md](ux-stimulus-turbo.md)).
- Load assets with the Encore helpers — `{{ encore_entry_link_tags('app') }}` /
  `{{ encore_entry_script_tags('app') }}` (already wired in `base.html.twig`). New entrypoints are
  declared in `webpack.config.js` via `addEntry`.
- Styling is **Tailwind utility-first** — see [frontend-styling.md](frontend-styling.md).

## Twig Components (authoring rules)

> Applies to components under `templates/components/**` (anonymous) and `src/Twig/Components/**`
> (class-backed). Namespacing is configured in `config/packages/twig_component.yaml`
> (`anonymous_template_directory: components/`, `App\Twig\Components\ → components/`).

- **Forward the caller's HTML attributes.** A reusable component should let consumers pass `class`,
  `id`, `data-*`, `aria-*` without enumerating each. Merge the caller's classes with the component's
  own (via `tailwind_merge`, as the kit components do) rather than overwriting them.
- **Anonymous vs class-backed — decided by the data source.** Purely presentational components fed
  by literal props (labels, static copy, links, pre-built rows) stay **anonymous**
  (`templates/components/*.html.twig`). As soon as a component needs to **derive data from the
  database** (repository results, counts, settings), make it a **class-backed component**: a PHP
  class under `src/Twig/Components` with `#[AsTwigComponent]`, typed properties, logic in
  mount/computed methods — never Doctrine access from a template. Repositories only.
- One component = one responsibility. Don't bundle unrelated widgets in one file.

## Accessibility (mandatory)

> **Target: RGAA & EAA conformance** (both built on **WCAG 2.1 AA**). Accessibility is a legal
> obligation, not a polish step — it is treated as an acceptance criterion.
> - **RGAA** (Référentiel Général d'Amélioration de l'Accessibilité) — the French implementation of
>   WCAG 2.1 AA.
> - **EAA** (European Accessibility Act — directive 2019/882, applicable since June 2025) — makes
>   accessibility of digital services mandatory across the EU.
> - Reference / primer: <https://www.w3.org/WAI/fundamentals/accessibility-intro/fr>
>
> Any new or migrated component that is not RGAA/EAA-conformant is **not done**.

- **Semantic HTML first.** Use the right element (`<button>`, `<a>`, `<nav>`, `<main>`, `<header>`,
  `<ul>/<ol>`, `<h1>`…`<h6>`). One `<h1>` per page; don't skip heading levels. ARIA is a last
  resort — a native element beats `role=`.
- **Landmarks & structure.** Wrap regions in landmarks (`<nav aria-label>`, `<main>`, `<footer>`);
  keep the breadcrumb (`<nav aria-label="Breadcrumb">` in `base.html.twig`) accurate per page.
- **Forms.** Every field has a programmatically-associated `<label>` (`for`/`id`). Errors are linked
  via `aria-describedby`; required fields are marked. Never rely on placeholder as the only label.
- **Interactive elements.** `<button>` for actions, `<a href>` for navigation — never a `<div>` with
  a click handler. Everything usable by keyboard (Tab/Enter/Space/Escape) in a logical order; no
  positive `tabindex`.
- **Visible focus.** Keep a clear `focus-visible` style; never `outline: none` without a
  replacement.
- **ARIA state reflects reality.** Toggles/menus/disclosures update `aria-expanded`,
  `aria-controls`, `aria-current="page"` for the active nav item, `aria-hidden` on decorative icons.
- **Images & media.** Meaningful images need a descriptive `alt`; decorative images use `alt=""`.
  Icon-only buttons/links need an accessible name (`aria-label` or visually-hidden text). Decorative
  SVGs get `aria-hidden="true"`.
- **Color & contrast.** Meet AA contrast (4.5:1 body, 3:1 large text / UI). Never convey information
  by color alone.
- **Motion.** Respect `prefers-reduced-motion`. No content flashing > 3×/s.
- **Language & titles.** `<html lang="fr">` should be set; each page has a unique, descriptive
  `<title>` block.
- **Verify.** Check keyboard-only navigation and run an automated pass (axe / Lighthouse a11y)
  before considering a screen done.

## See also
- Tailwind utility-first styling & extracting reusable UI: [frontend-styling.md](frontend-styling.md)
- Interactivity layer (Stimulus / Turbo, wrapping JS libs): [ux-stimulus-turbo.md](ux-stimulus-turbo.md)
- Backend conventions feeding the templates: [backend-php.md](backend-php.md)
- Output escaping / sanitized `|raw`: [security.md](security.md)

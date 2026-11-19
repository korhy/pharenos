---
description: Styling conventions — Tailwind CSS 4 utility-first, extracting reusable UI into Twig components.
paths:
  - "**/*.twig"
  - "**/*.css"
  - "**/assets/styles/**"
---

# Frontend styling — Tailwind CSS 4 (utility-first)

This project styles with **Tailwind CSS 4 utility classes directly in the markup** — that is the
existing convention (see `templates/components/Table.html.twig`, `base.html.twig`). Tailwind is
imported in `assets/styles/app.css` via `@import "tailwindcss";` and built by Webpack Encore + the
`@tailwindcss/postcss` plugin. **There is no SASS/BEM layer — do not introduce one.**

## Golden rule — utilities in markup, reuse via components

- **Style with Tailwind utilities on the element.** Keep classes readable and grouped logically
  (layout → spacing → color → state), the way the existing templates do.
- **Reuse is achieved with Twig components/partials, not with a CSS component layer.** When the same
  visual block repeats or needs variants (a card, a badge, a toolbar, a table…), extract it into a
  **Twig component** under `templates/components/**` (or class-backed under `src/Twig/Components`
  when it needs data) and let it carry the utility classes — see
  [frontend-twig.md](frontend-twig.md). Callers pass overrides through `class` (merged, not
  replaced).
- **Always ask first: does a component already do this?** Check `templates/components/**` before
  building new markup. Reuse or extend before creating.

## When plain CSS is acceptable

`assets/styles/app.css` holds a small amount of hand-written CSS — keep it for the cases Tailwind
utilities can't reach cleanly:

- **Third-party overrides** — styling library-owned DOM you don't control (e.g. the Leaflet map of
  Symfony UX Map). These belong in `app.css` (or a dedicated `*.custom.css`), scoped to the
  vendor's classes.
- Genuine global element defaults / resets.

Everything you *do* control should be utilities in the markup, not new bespoke CSS classes. Avoid
`!important` except where a third-party library forces it .

**When you must write CSS in `assets/styles/**`, prefer Tailwind `@apply`** over raw property
declarations wherever the utilities can express the rule — keep the stylesheet in the design
system's vocabulary. Reach for raw CSS only where Tailwind genuinely can't reach (some vendor
overrides, properties without a utility). Design tokens themselves (`:root` / `@theme` custom
properties like `--sidebar`, `--font-sans`) are the token layer and stay as CSS variables — they are
not `@apply`-able.

## Design tokens
- Prefer Tailwind's scale (`text-slate-700`, `gap-3`, `rounded-lg`) over arbitrary values. An
  arbitrary value (`text-[13px]`, `bg-[#334155]`) that recurs is a smell — promote it to a token in
  the Tailwind config / `@theme` so the design system stays the single source of truth.
- Keep the color palette consistent with what's already used (slate/gray neutrals, blue accents).

## Mockup sizing is indicative, not pixel-perfect
When porting from a mockup (Figma, screenshot…), treat the mockup's **pixel dimensions as
intent, not spec**. Do **not** reproduce raw pixel values (`w-[240px]`, `py-[13px]`,
`text-[15px]`) to match a design 1:1. Instead:
- Use the **shadcn + Tailwind conventions** for element sizing — the standard scale (`w-64`,
  `h-9`/`h-10` controls, `px-4`, `gap-2`, `text-sm`/`text-base`, `rounded-lg`) and the shadcn
  component defaults (Button/Input heights, Avatar `size-*`, etc.).
- Match the design's **proportions, hierarchy and spacing rhythm**, snapping to the nearest scale
  step rather than the exact px. Colors/tokens still map faithfully (via `@theme` tokens).
- Arbitrary px is reserved for the rare value the scale genuinely can't express (e.g. a 1px
  separator), never as the default way to hit a mockup measurement.

## Migrating legacy / mockup screens
When porting a screen (e.g. from the Figma or a legacy page), do **not** paste foreign CSS:
1. Inventory the visual blocks (header, card, list item, form block…). Each repeated block becomes a
   **Twig component**.
2. Reuse before recreating — check `templates/components/**` first.
3. Rebuild markup as Twig components/partials (declarative, no logic) — see
   [frontend-twig.md](frontend-twig.md).
4. Recreate styling with **Tailwind utilities**; map legacy colors/sizes to Tailwind tokens.
5. Pick the interactivity layer per behaviour (Stimulus vs Turbo) — see
   [ux-stimulus-turbo.md](ux-stimulus-turbo.md). Don't port legacy jQuery handlers as-is.
6. Run `make lint` (Prettier/ESLint) and `make twig-cs-fixer` before calling it done.

## See also
- Twig templates / components / Encore / a11y: [frontend-twig.md](frontend-twig.md)
- Interactivity layer (Stimulus / Turbo): [ux-stimulus-turbo.md](ux-stimulus-turbo.md)

## Pharenos design tokens (Figma « Pharenos » collection — CDC §4)

The twelve Figma colour variables are exposed under the **same names** as Tailwind colours in
`assets/styles/app.css` (`@theme`), mapped onto the shadcn tokens. Use them, never raw hex values:

| Token / utility | Value | Use |
|---|---|---|
| `bg` / `fg` | #FFFFFF / #18181B | Page & card background / main text |
| `muted` / `muted-fg` | #F4F4F5 / #71717A | Secondary surfaces, table headers / secondary text |
| `border` | #E4E4E7 | Borders, separators |
| `primary` / `primary-fg` | #7D9C65 / #17210F | Main buttons, active items / text **on** primary |
| `primary-soft` / `primary-strong` | #EEF3EA / #4F6B3C | Highlighted backgrounds, positive badges / green links & icons |
| `destructive` | #B93636 | Destructive actions, errors |
| `warning` / `warning-soft` | #B45309 / #FEF3C7 | Pending badges & alerts (text / background) |

- **Text on `primary` is `primary-fg` (very dark green), never white** — white fails AA contrast on #7D9C65.
- **Status colours are fixed across every space**: green (`primary-soft` + `primary-strong`) for
  Acceptée / Collectée / Déposée, neutral (`muted` + `muted-fg`) for Publiée / Clôturée, amber
  (`warning-soft` + `warning`) for Expirée / Annulée / En attente. Render them through one
  `StatusBadge` component fed by the status enum — never pick a colour per template.
- **Mobile first (390 px)**; on desktop (1280 px) the bottom navigation becomes a top bar and the
  admin uses a sidebar. Touch targets ≥ 44 px. Font: Inter. Light theme only (dark is a bonus).


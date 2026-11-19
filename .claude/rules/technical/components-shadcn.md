---
description: Component standard — every UI component starts from the Symfony UX Toolkit shadcn kit. Modals use Dialog. Reuse over duplication.
paths:
  - "**/*.twig"
  - "**/src/Twig/Components/**/*.php"
  - "**/assets/controllers/**/*.js"
---

# UI Components — shadcn (Symfony UX Toolkit)

**Every visual component starts from the shadcn kit** of the Symfony UX Toolkit
(<https://ux.symfony.com/toolkit/kits/shadcn>). Do **not** hand-write a new component from raw
Tailwind when the kit provides one — install it and compose from it.

## How the kit works

- Package: `symfony/ux-toolkit`. Supporting deps: `twig/html-extra`,
  `tales-from-a-dev/twig-tailwind-extra` (`tailwind_merge`), `symfony/ux-icons` — all registered in
  `config/bundles.php`.
- The shadcn CSS theme (color tokens, `@theme`, light/dark, `tw-animate-css`) lives in
  `assets/styles/app.css`. Keep it; rebrand by editing the `:root` tokens, not the components.
- **Install a component** into the project:
  ```bash
  php bin/console ux:install <component> --kit shadcn
  ```
  Files are copied into `templates/components/<Name>.html.twig` (and `templates/components/<Name>/…`
  for compound components) plus any `assets/controllers/*_controller.js`. You then **own** them —
  edit freely, like shadcn/ui.
- **Render** in Twig as namespaced components: `<twig:Button>`, `<twig:Dialog>`, `<twig:Card>`, …
  Pass classes/attrs through — they're merged via `tailwind_merge`.
- Available components (47): Accordion, Alert, Alert Dialog, Avatar, Badge, Breadcrumb, Button, Card,
  Checkbox, Combobox, **Dialog**, Field, Input, Label, Pagination, Select, Separator, Switch, Table,
  Tabs, Textarea, Tooltip, Typography, … (see the kit page for the full list).

## Rules

1. **New component → install from the kit first.** Only build a bespoke component when the kit has no
   equivalent, and even then follow the kit's conventions (anonymous vs class-backed per
   [frontend-twig.md](frontend-twig.md), `tailwind_merge` for class forwarding).
2. **Modals / dialogs → always the `Dialog` component** . Never hand-roll a modal. Structure:
   ```twig
   <twig:Dialog id="confirm_delete">
       <twig:Dialog:Trigger><twig:Button variant="destructive">Supprimer</twig:Button></twig:Dialog:Trigger>
       <twig:Dialog:Content>
           <twig:Dialog:Header>
               <twig:Dialog:Title>Confirmer la suppression</twig:Dialog:Title>
               <twig:Dialog:Description>Cette action est irréversible.</twig:Dialog:Description>
           </twig:Dialog:Header>
           <twig:Dialog:Footer>
               <twig:Dialog:Close><twig:Button variant="outline">Annuler</twig:Button></twig:Dialog:Close>
               <twig:Button type="submit">Confirmer</twig:Button>
           </twig:Dialog:Footer>
       </twig:Dialog:Content>
   </twig:Dialog>
   ```
3. **Reuse over duplication.** Before writing markup, look for an existing `templates/components/**`
   or a kit component. Extract a component the moment markup repeats or needs variants — don't
   copy-paste blocks. Variants are component props (`variant`, `size`), not duplicated markup.
4. **User-facing text stays French; component/prop names stay English** (see [naming.md](naming.md)).
5. **Accessibility is mandatory — every component must be RGAA & EAA conformant.** The shadcn kit
   ships correct `aria-*`, focus management and keyboard wiring: **keep it, never strip it.** When you
   compose, extend or migrate a component, it must still satisfy **RGAA / EAA (WCAG 2.1 AA)** — keyboard
   operability, accessible names on icon-only controls, `aria-*` state that reflects reality, visible
   focus, AA contrast, `lang`, semantic HTML. A component that regresses accessibility is not shippable.
   See the mandatory a11y checklist in [frontend-twig.md](frontend-twig.md); primer:
   <https://www.w3.org/WAI/fundamentals/accessibility-intro/fr>.

## See also
- Anonymous vs class-backed, attribute forwarding, a11y: [frontend-twig.md](frontend-twig.md)
- Tailwind tokens & where CSS lives: [frontend-styling.md](frontend-styling.md)
- Stimulus controllers shipped with components: [ux-stimulus-turbo.md](ux-stimulus-turbo.md)
- Audit command: skill `/audit-existing`

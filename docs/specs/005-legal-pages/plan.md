# Plan — 005 Pages légales

## Summary
Un contrôleur sans logique, cinq gabarits, un pied de page et un bandeau inclus dans `base.html.twig`.
Aucune table, aucun paquet, aucun ADR.

## 🔒 Gates
- **V1** : « Pages légales » est dans la V1 (CDC §8). ✅
- **Conformance** : pages publiques en GET, sans donnée personnelle ; texte français long dans les
  gabarits (naming.md l'autorise), titres et liens dans `translations/` ; un `h1` par page, repères
  `aside` / `nav` / `footer`, cibles de 44 px sur mobile.

## Design
| Route | URL | Gabarit |
|---|---|---|
| `app_legal_notice` | `/legal-notice` | `legal/notice.html.twig` |
| `app_terms` | `/terms` | `legal/terms.html.twig` |
| `app_privacy` | `/privacy` | `legal/privacy.html.twig` |
| `app_accessibility` | `/accessibility` | `legal/accessibility.html.twig` |
| `app_sitemap` | `/sitemap` | `legal/sitemap.html.twig` |

- `legal/layout.html.twig` : titre, date de mise à jour, mise en forme du texte.
- `_footer.html.twig`, `_demo_banner.html.twig` : inclus dans `base.html.twig`. Le bandeau est fixe :
  préproduction et production sont toutes deux des démonstrations.
- Plan du site : chaque lien dépend du même droit que la page (`app.user`).

## Docs to update
CDC §3, §7.I.B et §8 : accessibilité, plan du site, bandeau.

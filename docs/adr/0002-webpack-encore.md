# 0002. Webpack Encore plutôt qu'AssetMapper

- Statut : Accepté
- Date : 2026-11-19

## Contexte
Symfony recommande désormais AssetMapper, installé par défaut dans le squelette. Le cahier des
charges (§9) impose Webpack Encore avec Tailwind 4 branché via PostCSS (`@tailwindcss/postcss`), et
le kit shadcn de Symfony UX Toolkit s'appuie sur Tailwind.

## Décision
Nous construisons les assets avec **Webpack Encore** (`webpack.config.js`, Stimulus bridge,
PostCSS). AssetMapper est retiré. Les sources Tailwind sont déclarées explicitement (`@source`) avec
la détection automatique désactivée (`source(none)`), car l'étage de build Docker n'a pas de
`.gitignore` et Tailwind scannait `vendor/` et `node_modules/` (CSS de 320 Ko au lieu de 9 Ko).

## Alternatives écartées
- **AssetMapper + symfonycasts/tailwind-bundle** : sans Node, plus simple, mais contraire au
  cahier des charges et à l'outillage des autres projets (ESLint, Prettier, Playwright demandent Node
  de toute façon).
- **Vite** : non prévu par le cahier des charges, aucun gain décisif pour un rendu serveur.

## Conséquences
- Node 22 est nécessaire en développement (service `node` de `compose.yaml`) et dans l'étage
  `assets` de `Dockerfile.prod`.
- Les règles du projet ne doivent pas proposer de « migrer vers AssetMapper » comme nettoyage.

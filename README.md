# Pharenos

Plateforme de ramassage à domicile d'appareils électroniques. Un **particulier** publie une demande
(appareils, photos, adresse, créneaux) et la paie en ligne ; un **collecteur** indépendant
l'accepte, récupère les appareils et prouve leur dépôt dans un point de collecte référencé. Chaque
étape est tracée, et le collecteur n'est payé qu'une fois le dépôt prouvé.

- L'adresse exacte et le téléphone ne sont révélés qu'au collecteur qui a accepté la demande.
- Application web responsive, pensée mobile d'abord.
- Première mise en production visée le **28 novembre 2026**.

Spécifications complètes : [docs/cahier-des-charges.md](docs/cahier-des-charges.md).

## Stack

| Couche | Technologies |
|---|---|
| Back-end | PHP 8.5, Symfony 8.2, Doctrine ORM 3 |
| Base de données | MariaDB 11.8 LTS (dev, CI et production) |
| Front-end | Twig, Tailwind 4, Stimulus, Turbo |
| Composants UI | [Symfony UX Toolkit — kit shadcn](https://ux.symfony.com/toolkit/kits/shadcn) |
| Build | Webpack Encore |
| Asynchrone | Messenger (transport Doctrine), Scheduler, Workflow |
| Paiement | Stripe Connect (charges et transferts séparés) |
| Qualité | PHP-CS-Fixer, Twig-CS-Fixer, ESLint, Prettier, PHPStan niveau 8, hook pre-commit |
| Tests | PHPUnit (+ DAMA, Foundry), Playwright |
| CI/CD | GitHub Actions → GHCR → Coolify (préprod sur `main`, production sur tag) |

## Installation

Prérequis : Docker, PHP 8.5 avec Composer, Node.js 22, et le [Symfony CLI](https://symfony.com/download)
pour les tests E2E.

```bash
make install     # dépendances PHP + JS, hook pre-commit
make up          # FrankenPHP + worker + MariaDB + Node + Adminer + Mailpit
make db-fixtures # jeu de données de dev (le schéma est créé au démarrage par les migrations)
```

| Service | URL |
|---|---|
| Application | http://localhost:8092 |
| Adminer | http://localhost:8084 (serveur `database`, root / root) |
| Mailpit | http://localhost:8027 |

Comptes de démonstration créés par `make db-fixtures`, tous avec le mot de passe
`pharenos-demo-password` (`UserFactory::DEFAULT_PASSWORD`, dev uniquement) :

| Profil | Email |
|---|---|
| Particulier | `particulier@pharenos.test` |
| Particulier, email non vérifié | `non-verifie@pharenos.test` |
| Collecteur | `collecteur@pharenos.test` |
| Candidat collecteur, en attente (compte de paiement à créer) | `candidat@pharenos.test` |
| Candidat collecteur, en attente (compte de paiement prêt) | `candidat-pret@pharenos.test` |
| Candidature refusée | `refuse@pharenos.test` |
| Administrateur | `admin@pharenos.test` |
| Compte suspendu | `suspendu@pharenos.test` |

Un administrateur ne s'inscrit jamais par le site (CDC §6) ; en préproduction et en production :

```bash
php bin/console app:user:create-admin <email> <first-name> <last-name>   # mot de passe demandé en masqué
```

`.env` ne porte que des valeurs par défaut. Les vraies valeurs (clés Stripe de test, secrets) vont
dans `.env.local`, jamais versionné. Le paiement lit `STRIPE_SECRET_KEY` (clé secrète de test) et
`STRIPE_WEBHOOK_SECRET` (le `whsec_…` affiché par `make stripe-listen`, à recopier aussi dans
`STRIPE_CONNECT_WEBHOOK_SECRET`), vides par défaut dans `.env` ;
en test, une passerelle en mémoire remplace Stripe. L'application épingle la version d'API Stripe (`StripePaymentGateway::API_VERSION`) : le
endpoint webhook du tableau de bord Stripe doit utiliser la même version. `GEOCODER_BASE_URI` (API de géocodage de la Base Adresse
Nationale, Géoplateforme IGN — ADR 0006) a une valeur par défaut publique dans `.env`, sans clé ; en
test, un géocodeur en mémoire remplace l'API.

Détails, CI/CD et déploiement Coolify : [docs/deploiement.md](docs/deploiement.md).

## Commandes utiles

```bash
make help                   # toutes les commandes
make up / down / logs / sh  # stack Docker de dev
make migration              # générer une migration (relire le SQL, mettre à jour le DBML)
make db-migrate / db-reset  # appliquer les migrations / repartir de zéro avec les fixtures
make lint-all               # tous les linters + PHPStan
make phpunit                # tests PHPUnit (make db-test la première fois)
make e2e                    # tests Playwright
make stripe-listen          # relayer les webhooks Stripe de test vers l'application
```

## Tests

- **PHPUnit** (`tests/Unit`, `tests/Functional`) : chaque test tourne dans une transaction annulée
  (DAMA) ; les données viennent des fabriques Foundry.
- **Playwright** (`tests/e2e`) : l'application est servie en environnement `test`, debug coupé, avec
  les assets de production, sur deux profils (mobile et bureau).

Les parcours de paiement, le contrôle d'accès aux adresses et les deux parcours « publier une
demande » et « accepter, collecter, déposer » sont couverts obligatoirement.

## Organisation du code

```
src/
├── Controller/   contrôleurs fins (Admin/ pour l'administration)
├── Entity/       modèle de données, aligné sur docs/modele-de-donnees.dbml
├── Enum/         statuts, types, motifs
├── Repository/   toutes les requêtes ; les listes renvoient un QueryBuilder à paginer
├── Form/         formulaires de saisie et de filtre
├── Security/     voters (PickupRequestVoter)
├── Payment/      passerelle de paiement (interface + Stripe)
├── Message/ MessageHandler/   travail asynchrone
├── Factory/ Story/            fabriques Foundry et jeux de données
└── Validator/    contraintes métier
```

## Normes de développement

Les règles complètes vivent dans [CLAUDE.md](CLAUDE.md) et `.claude/rules/**`. En résumé :

- **Nommage en anglais** pour tout identifiant ; le **français** est réservé au texte affiché, via
  `translations/`.
- **Composants UI issus du kit shadcn**, modales avec `Dialog`, couleurs issues des jetons Figma.
- **Sécurité via Symfony** : voters et `#[IsGranted]`, actions qui changent un état en POST + CSRF.
- **Le statut d'une demande ne change que par le composant Workflow**, et chaque transition est
  historisée.
- **Un paiement ne change d'état que sur webhook Stripe signé** et traité de façon idempotente.
- **Le schéma n'évolue que par migrations**, et la documentation (cahier des charges, DBML, ADR)
  est mise à jour dans le même commit que le code.
- **Un changement n'est terminé** qu'avec ses linters, PHPStan et ses tests au vert.

## Outillage Claude Code

Le dépôt est configuré pour [Claude Code](https://claude.com/claude-code) (`CLAUDE.md` +
`.claude/rules/**`). Commandes disponibles :

| Commande | Rôle |
|---|---|
| `/feature` | Cycle complet d'une fonctionnalité : spec → plan → plan de tests → tests rouges → code → revue → PR, via cinq agents (`test-planner`, `test-writer`, `coder`, `reviewer`, `pr-opener`) ; tout est consigné dans `docs/specs/NNN-slug/` |
| `/new-feature` | Recette de CRUD complet (entité → migration → listing → formulaire → menu), appliquée par `/feature` |
| `/make-listing` | Recette de listing paginé et filtrable, appliquée par `/feature` |
| `/new-adr` | Consigner une décision d'architecture dans `docs/adr/` |
| `/audit-existing` | Auditer le code vis-à-vis des normes |

## Documentation

- [Documentation fonctionnelle et technique](docs/README.md)
- [Maquettes Figma](https://www.figma.com/design/IB5yYuLvuuqoe8WRBBlmDx)

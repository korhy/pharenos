# Documentation Pharenos

| Document | Contenu |
| --- | --- |
| [cahier-des-charges.md](cahier-des-charges.md) | Objectifs, rôles, spécifications fonctionnelles, périmètre de la première version, contraintes techniques |
| [modele-de-donnees.dbml](modele-de-donnees.dbml) | Modèle logique de données : tables, types, index, relations |
| [workflow-demande.md](workflow-demande.md) | Machine à états d'une demande : transitions, gardes, effets, tâches planifiées |
| [deploiement.md](deploiement.md) | Environnement Docker, CI/CD, préproduction et production Coolify |
| [Maquettes Figma](https://www.figma.com/design/IB5yYuLvuuqoe8WRBBlmDx) | 64 écrans, composants et jetons de couleur |
| `adr/` | Décisions d'architecture, une par fichier |
| `specs/` | Une fonctionnalité par dossier (`/feature`) : `spec.md`, `plan.md`, `test-plan.md` |

## Décisions d'architecture

| ADR | Décision |
| --- | --- |
| [0001](adr/0001-mariadb.md) | MariaDB 11.8 comme unique moteur de base de données |
| [0002](adr/0002-webpack-encore.md) | Webpack Encore plutôt qu'AssetMapper |
| [0003](adr/0003-deploiement-ghcr-coolify.md) | Image construite par la CI, tirée par Coolify ; préprod sur `main`, production sur tag |
| [0004](adr/0004-stripe-connect.md) | Stripe Connect, charges et transferts séparés |
| [0005](adr/0005-authentification.md) | Authentification : Symfony Security, bundles SymfonyCasts, limitation de débit |
| [0006](adr/0006-geocodage-ban.md) | Géocodage par la Base Adresse Nationale (Géoplateforme IGN) |
| [0007](adr/0007-journal-administration.md) | Journal des actions d'administration par écouteur Doctrine |
| [0008](adr/0008-cycle-de-vie-et-webhooks.md) | Cycle de vie des demandes : Workflow, historique et webhooks Stripe via Messenger |
| [0009](adr/0009-comptes-connectes-collecteurs.md) | Comptes de paiement des collecteurs : Accounts v2 et second webhook |

## Tenir la documentation à jour

- Le cahier des charges décrit ce que l'application doit faire. Toute évolution du périmètre ou d'une règle métier le modifie dans le même commit que le code.
- Le fichier DBML suit les entités Doctrine. Toute migration qui ajoute, retire ou change une table ou une colonne le modifie dans le même commit.
- Une décision d'architecture structurante (choix d'une brique, d'un moteur, d'un mode de paiement) fait l'objet d'un ADR (`/new-adr`).

## Voir le schéma de la base

Coller le contenu de `modele-de-donnees.dbml` dans [dbdiagram.io](https://dbdiagram.io), ou l'importer dans drawDB.

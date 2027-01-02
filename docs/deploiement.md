# Déploiement & environnement Docker

Environnement de développement, pipeline CI/CD, préproduction et production sur Coolify (serveur
OVH). Décision : [ADR 0003](adr/0003-deploiement-ghcr-coolify.md).

- Serveur applicatif : **FrankenPHP** (PHP 8.5 + Caddy, ni nginx ni php-fpm)
- Base de données : **MariaDB 11.8 LTS**
- Worker : **Messenger** (emails, webhooks Stripe, tâches planifiées), même image

---

## 1. Développement local

```bash
make install   # dépendances + hook pre-commit
make up        # = docker compose up -d --build
make logs / sh / down
```

| Service | Rôle | Accès local |
|---|---|---|
| `frankenphp` | Application Symfony | http://localhost:8092 |
| `worker` | `messenger:consume --all` (redémarre toutes les heures) | — |
| `node` | Watcher Webpack Encore | — |
| `database` | MariaDB 11.8 | `127.0.0.1:3308` (root / root) |
| `adminer` | Console base de données | http://localhost:8084 |
| `mailer` | Mailpit, attrape tous les emails | http://localhost:8027 |
| `stripe` | Stripe CLI (profil `stripe`, `make stripe-listen`) | — |

Les ports sont décalés pour tourner à côté des autres projets. Un `compose.local.yaml` non versionné
permet de les changer localement (pris en compte par le Makefile).

Au démarrage, `docker/frankenphp/dev-entrypoint.sh` installe les dépendances Composer si besoin,
attend la base et **joue les migrations** (`RUN_MIGRATIONS=0` pour s'en passer).

Les commandes `make` (console, tests, linters) tournent sur l'hôte et joignent la base via
`127.0.0.1:3308` (`.env`) et Mailpit via `127.0.0.1:1027` (`.env.dev`).

> `DATABASE_URL` et `MAILER_DSN` sont **figés** dans `compose.yaml` (hôtes `database`, `mailer`) :
> Compose lit le `.env` de Symfony (orienté hôte) pour l'interpolation, il ne faut donc pas les
> interpoler.

---

## 2. CI/CD

`.github/workflows/ci.yml`, sur chaque push sur `main` et chaque pull request :

| Job | Contenu |
|---|---|
| `php-cs-fixer`, `twig-cs-fixer`, `javascript` | Style PHP, Twig, ESLint + Prettier |
| `static` | PHPStan niveau 8, `lint:twig/yaml/container`, `doctrine:schema:validate`, `composer audit`, `npm audit` |
| `tests` | MariaDB 11.8, migrations, PHPUnit |
| `e2e` | Build de production, migrations + fixtures, Playwright (mobile + bureau) |
| `build-images` | Push sur `main` uniquement, tous les jobs verts → `ghcr.io/korhy/pharenos/frankenphp:{latest,<sha>}` |
| `deploy-preprod` | Webhook Coolify de préproduction |

`.github/workflows/release.yml`, sur un tag `vX.Y.Z` : retague l'image du commit en `vX.Y.Z` et
`prod`, puis appelle le webhook Coolify de production.

```bash
git tag -a v1.0.0 -m "Release v1.0.0" && git push origin v1.0.0
```

### Réglages GitHub (une fois)

- **Branch protection** sur `main` : pull request obligatoire, checks requis = les six jobs de
  contrôle (`PHP-CS-Fixer`, `Twig-CS-Fixer`, `ESLint + Prettier`, `PHPStan`, `PHPUnit`, `Playwright`).
- **Secrets**, rangés dans les *environments* GitHub et non au niveau du dépôt, pour que la
  préproduction n'ait jamais accès au token de production :

  | Environment | `COOLIFY_TOKEN` | URL de déploiement |
  |---|---|---|
  | `preprod` | Token Coolify limité à l'environnement `preprod`, droit *deploy* seul | `COOLIFY_WEBHOOK_PREPROD` |
  | `production` (approbation requise) | Token Coolify limité à l'environnement `production`, droit *deploy* seul | `COOLIFY_WEBHOOK_PROD` |

  L'URL est `https://<coolify>/api/v1/deploy?uuid=<app>,<worker>`, appelée en `POST` (Coolify répond
  405 à un `GET`). Limiter un token à un environnement demande Coolify 4.6.0 ou plus récent. Tant que
  les secrets sont absents, les jobs de déploiement se terminent avec un avertissement.
- **Package GHCR** : public, comme le dépôt : le serveur le tire sans identifiant. S'il devenait
  privé, `docker login ghcr.io` sur le serveur avec un PAT `read:packages`.

---

## 3. Séquence de démarrage de l'image

`docker/frankenphp/entrypoint.prod.sh` :

- `APP_MODE=web` (défaut) : cache prod, préchargement des icônes, attente de la base
  (30 × 2 s), **migrations**, puis FrankenPHP sur `:8080` (`/healthz` répond `OK`).
- `APP_MODE=worker` : cache prod, attente de la base, puis
  `messenger:consume --all --exclude-receivers=failed --time-limit=3600` (pas de migration).

Un message en échec sur la file `async` (emails, webhooks) est repris 7 fois : après 10 s, 40 s,
2 min 40, 11 min, 43 min, 2 h 50 puis 11 h 20, soit une quinzaine d'heures. Il est ensuite mis de côté
(`messenger:failed:show`, puis `messenger:failed:retry`).

Étapes débrayables : `APP_CLEAR_CACHE=0`, `APP_WARM_ICONS=0`, `APP_RUN_MIGRATIONS=0`.

---

## 4. Coolify — préproduction et production

Un projet Coolify, deux environnements (`preprod`, `production`), chacun avec trois ressources :

| Ressource | Type | Réglages |
|---|---|---|
| `pharenos-db` | Database → MariaDB 11.8 | Sauvegardes planifiées activées (production) |
| `pharenos-app` | Application → Docker Image | Image `ghcr.io/korhy/pharenos/frankenphp:latest` (préprod) ou `:prod` (production), port **8080**, domaine, healthcheck `/healthz` |
| `pharenos-worker` | Application → Docker Image | Même image, `APP_MODE=worker`, sans domaine, healthcheck désactivé |

1. Créer la base avec l'image `mariadb:11.8` et le nom `pharenos` avant le premier démarrage, puis
   relever l'URL interne (le nom de conteneur est l'hôte de `DATABASE_URL`).
   Mot de passe alphanumérique : `@ : / ? # % $` cassent la DSN, et Coolify interprète `$`.
2. Créer l'application et le worker sur la même destination que la base, dont ils partagent alors le
   réseau (l'option « Predefined network » ne concerne que Docker Compose). Retirer le domaine que
   Coolify génère pour le worker.
3. Renseigner les variables de [`.env.prod.example`](../.env.prod.example) — variables
   d'exécution, case « Build Variable? » décochée, sans guillemets. Clés Stripe de **test** en
   préproduction comme en production (application de démonstration), avec un secret de webhook
   par environnement.
4. Monter un **volume persistant** sur `/app/var/storage` (photos et preuves de dépôt) pour
   l'application **et** le worker.
5. Copier l'URL de déploiement (webhook) dans l'*environment* GitHub correspondant (§2).
6. Webhooks Stripe, en mode test, version d'API `2026-11-18.endive`. Deux endpoints, chacun avec son secret :

   | Endpoint | « Events from » | Événement | Variable |
   |---|---|---|---|
   | `https://<domaine>/webhook/stripe` | Your account | `checkout.session.completed`, `refund.created`, `refund.updated`, `refund.failed` | `STRIPE_WEBHOOK_SECRET` |
   | `https://<domaine>/webhook/stripe/connect` | Connected accounts | `account.updated` | `STRIPE_CONNECT_WEBHOOK_SECRET` |

### Vérifications après déploiement
1. `https://<domaine>/healthz` → `OK`.
2. La page d'accueil s'affiche avec ses styles.
3. Les logs du worker montrent `Consuming messages from transports`.
4. En préproduction : un parcours complet avec une carte de test Stripe.

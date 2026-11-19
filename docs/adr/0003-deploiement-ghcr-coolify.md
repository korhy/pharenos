# 0003. Déploiement : image construite par la CI, tirée par Coolify

- Statut : Accepté
- Date : 2026-11-19

## Contexte
Le cahier des charges (§2, §8) demande un déploiement automatisé dès la première semaine, une
préproduction accessible à l'équipe et une fusion bloquée si la CI échoue. Le serveur OVH héberge
déjà Radiant et Cookbook sous Coolify, avec des images construites par GitHub Actions et publiées
sur GHCR.

## Décision
- La CI construit l'image de production (`docker/frankenphp/Dockerfile.prod`) **uniquement** sur un
  push sur `main` dont tous les contrôles sont verts, et la pousse sur
  `ghcr.io/korhy/pharenos/frankenphp` avec les tags `latest` et `<sha>`.
- **Préproduction** : suit `main`. Le job `deploy-preprod` appelle le webhook Coolify, qui tire
  `latest` et redéploie l'application et le worker.
- **Production** : promue par un tag `vX.Y.Z` (`release.yml`), qui retague l'image déjà testée pour
  ce commit (`vX.Y.Z` et `prod`) sans la reconstruire, puis appelle le webhook Coolify de production.
- Une seule image pour l'application et le worker Messenger (`APP_MODE=worker`).
- Base de données : ressource MariaDB gérée par Coolify, avec ses sauvegardes planifiées.

## Alternatives écartées
- **Build Dockerfile par Coolify sur le serveur** : compile extensions PHP et assets sur la machine
  de production, plusieurs minutes, sans cache partagé.
- **Déploiement SSH + `git pull`** : pas d'artefact immuable, retour arrière fragile.
- **Production qui suit `main`** : pas de recette en préproduction avant la mise en production.

## Conséquences
- Retour arrière = retaguer `prod` sur une image précédente et redéployer.
- Les migrations sont jouées au démarrage de l'application : elles doivent rester compatibles avec
  la version précédente pendant le déploiement.
- Secrets GitHub à créer : `COOLIFY_TOKEN`, `COOLIFY_WEBHOOK_PREPROD`, `COOLIFY_WEBHOOK_PROD`.

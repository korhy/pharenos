# 0001. MariaDB 11.8 comme unique moteur de base de données

- Statut : Accepté
- Date : 2026-11-19

## Contexte
Le cahier des charges (§9) laisse le choix entre MySQL et MariaDB, à condition d'utiliser un seul
moteur, identique en développement, en CI et en production. Le squelette Symfony avait été généré
avec PostgreSQL. La recherche par rayon s'appuie sur `ST_Distance_Sphere` (§5).

## Décision
Nous utilisons **MariaDB 11.8 LTS** partout : service `database` de `compose.yaml`, service des jobs
`tests` et `e2e` de la CI, ressource base de données Coolify en préproduction et en production.
`DATABASE_URL` porte `serverVersion=11.8.2-MariaDB&charset=utf8mb4`. Le schéma n'évolue que par
migrations Doctrine, y compris en développement et en CI.

## Alternatives écartées
- **PostgreSQL** (recette par défaut) : écarté par le cahier des charges.
- **MySQL 8** : équivalent fonctionnellement ; MariaDB est déjà l'outillage des autres projets de
  l'espace de travail (images, sauvegardes Coolify, habitudes), et la CI de gestion-bachelor sur
  MySQL alors que le dev est sur MariaDB a montré le risque d'écart entre environnements.

## Conséquences
- `ST_Distance_Sphere` est disponible (MariaDB ≥ 10.2.38) ; la fonction DQL est à enregistrer.
- Les décimaux (`DECIMAL(10,7)`) reviennent en chaînes côté PHP : conversion dans un objet valeur.
- Version LTS : support jusqu'en 2028, pas de montée de version imposée pendant le projet.

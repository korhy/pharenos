# 0007. Journal des actions d'administration par écouteur Doctrine

- Statut : Accepté
- Date : 2026-12-12

## Contexte
Le CDC §7.IV exige que chaque action d'administration soit journalisée (qui, quoi, quand). Les
premiers écrans sont les référentiels (catégories, points de collecte) ; suivront la validation des
collecteurs, la modération des demandes, les signalements et les remboursements.

## Décision
- Une table `admin_action_log` : administrateur, action (`created`, `updated`), type et identifiant
  de l'élément, changements `{champ: {old, new}}` en JSON, date (horloge Symfony).
- Les entités concernées implémentent l'interface marqueur `AdminAuditable`.
- Un écouteur Doctrine (`onFlush` + `postFlush`) relève les insertions et modifications de ces
  entités quand l'utilisateur connecté est administrateur, ignore les enregistrements sans
  changement, et écrit les entrées après le flush principal (les identifiants des créations n'existent
  qu'à ce moment), avec une garde contre la réentrance.
- Sans utilisateur connecté (fixtures, commandes console), rien n'est journalisé.
- Les actions qui ne sont pas des modifications d'entité (remboursement, validation avec motif)
  écriront leur entrée explicitement via le même modèle lorsqu'elles arriveront.

## Alternatives écartées
- **Appel explicite dans chaque contrôleur** : duplique le calcul des changements et s'oublie
  facilement sur le prochain écran.
- **Bundle d'audit (`damienharper/auditor-bundle`, `gedmo/doctrine-extensions` Loggable)** : une table d'audit par entité ou un
  modèle générique sans la notion d'administrateur ; dépendance de plus pour un besoin simple.
- **Journal applicatif (Monolog)** : non interrogeable depuis l'application, et non conservé avec
  les données.

## Conséquences
- Chaque enregistrement d'une entité auditée par un administrateur coûte une requête de plus.
- Aucun écran de consultation pour l'instant (non décrit par le CDC) ; le journal se lit en base.
- Le compte d'un administrateur ne peut pas être supprimé tant qu'il a des entrées : cohérent avec
  la règle d'anonymisation plutôt que de suppression.

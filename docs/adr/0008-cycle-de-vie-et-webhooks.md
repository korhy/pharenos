# 0008. Cycle de vie des demandes : Workflow, historique et webhooks Stripe via Messenger

- Statut : Accepté
- Date : 2026-12-13

## Contexte
Le CDC (§5, §7, §9) impose que chaque changement de statut d'une demande passe par un cycle de vie
unique et laisse une trace, et que le paiement ne change d'état que sur un webhook signé, traité de
façon idempotente et rejouable. La première transition, `publish`, arrive avec le paiement ; les
suivantes (acceptation, collecte, dépôt, clôture, annulation, expiration) s'appuieront sur le même
socle.

## Décision
- Nous utilisons le composant **Symfony Workflow** : une `state_machine` `pickup_request`, marquage
  sur la propriété `status` (énumération `PickupStatus`), les 8 places et 8 transitions déclarées dès
  maintenant. Les règles d'accès aux transitions sont des gardes (`#[AsGuardListener]`).
- **Un seul écouteur** (`workflow.pickup_request.completed`) écrit `status_history` (de, vers,
  auteur connecté ou nul, date de l'horloge Symfony). Les effets d'une transition sont des écouteurs
  `completed.<transition>`.
- Le webhook Stripe : le contrôleur vérifie la signature (`Stripe\Webhook`). Si la session de
  paiement de l'événement correspond à un paiement connu, il insère l'identifiant de l'événement dans
  la table **`stripe_event`** (clé primaire : un doublon est acquitté sans effet) et envoie un message
  **Messenger** `ProcessStripeEvent` sur le transport `async` ; les autres événements, sans effet,
  sont acquittés sans être enregistrés. Le handler, idempotent, change l'état du paiement et applique
  la transition.
- En environnement `test`, ce message est routé sur `sync://` : le serveur des tests de bout en bout
  n'a pas de worker.

## Alternatives écartées
- **Statut modifié à la main dans les services** : règles dispersées, historique oublié à la
  première transition ajoutée ; le CDC impose le Workflow.
- **Traitement du webhook dans la requête, sans Messenger** : une erreur temporaire ferait répondre
  une erreur à Stripe, qui rejoue lui-même pendant trois jours sans contrôle de notre côté ; Messenger
  donne les reprises et la file `failed` inspectable.
- **Idempotence par l'état du paiement seul** : ne protège pas contre deux livraisons simultanées ;
  la clé primaire sur l'identifiant d'événement, si.

## Conséquences
- `symfony/workflow` et `stripe/stripe-php` deviennent des dépendances.
- La publication n'est visible qu'après le passage du worker (quelques secondes) : la page de retour
  affiche « paiement en cours de confirmation ».
- La table `stripe_event` grossit d'une ligne par événement reçu ; une purge (plus de 90 jours) pourra
  être ajoutée au Scheduler.
- Le comportement en test (`sync://`) diffère de la production (`async`) sur ce seul message.

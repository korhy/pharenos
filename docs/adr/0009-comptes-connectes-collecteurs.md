# 0009. Comptes de paiement des collecteurs : Accounts v2 et second webhook

- Statut : Accepté
- Date : 2026-12-31

## Contexte
L'ADR 0004 prévoit un compte connecté par collecteur, créé par le parcours hébergé de Stripe. Il reste à
choisir l'API de création, le type de compte et la façon de suivre son état.

## Décision
- **Accounts v2**, que Stripe recommande aux nouvelles plateformes : configuration `recipient` avec la seule
  capacité `stripe_transfers`, tableau de bord `express`. Stripe impose alors que la plateforme porte les frais
  et les soldes négatifs.
- Le parcours demande **toutes** les informations d'un coup (`eventually_due`), pour ne pas bloquer un
  versement plus tard.
- L'état est suivi par l'événement `account.updated` sur un **second endpoint**, `/webhook/stripe/connect` :
  Stripe rattache cet événement à la portée « Connected accounts », qui a son propre secret.
- L'événement n'est qu'un signal : le handler **relit le compte chez Stripe**. Il est « prêt » quand les
  transferts et les virements sont actifs.

## Alternatives écartées
- **Accounts v1 (comptes Express)** : toujours pris en charge, mais Stripe oriente les nouvelles plateformes vers la v2.
- **Événements v2 (« thin events »)** : la CLI Stripe ne sait pas les relayer, donc pas d'essai en local.
- **Lire `payouts_enabled` dans l'événement** : deux événements reçus dans le désordre laisseraient un état faux.

## Conséquences
- Un secret de plus par environnement : `STRIPE_CONNECT_WEBHOOK_SECRET`.
- La fermeture d'un compte par le collecteur n'émet qu'un événement v2, non suivi : désactiver cette option
  dans les réglages de l'Express Dashboard. Le transfert échouerait de toute façon.
- Chaque changement de compte coûte un appel à Stripe, repris par Messenger en cas d'échec.

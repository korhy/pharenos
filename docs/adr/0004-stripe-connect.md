# 0004. Paiement par Stripe Connect, « charges et transferts séparés »

- Statut : Accepté
- Date : 2026-11-19

## Contexte
Le particulier paie à la publication ; le collecteur, indépendant, n'est connu qu'à l'acceptation
et n'est payé qu'après la preuve du dépôt (§1, §7). La plateforme prélève une commission. Aucune
donnée de carte, d'identité ou d'IBAN ne doit transiter par l'application (§9).

## Décision
Nous utilisons **Stripe Connect en mode « separate charges and transfers »** :
- le particulier paie la plateforme via **Stripe Checkout** (page hébergée) ;
- le collecteur crée son compte connecté via le **parcours d'inscription hébergé** de Connect ;
- à la clôture, la part du collecteur lui est **transférée** en référençant le paiement d'origine ;
- les états de paiement ne changent que sur **webhook signé**, traité de façon idempotente via
  Messenger ; transferts et remboursements portent une clé d'idempotence dérivée de la demande.

Règles détaillées : `.claude/rules/technical/payments-stripe.md`.

## Alternatives écartées
- **Destination charges** : le compte du collecteur doit être connu au moment du paiement — ce
  n'est pas le cas.
- **Paiement direct au collecteur / hors plateforme** : pas de rétention des fonds jusqu'à la preuve
  du dépôt, pas de commission, pas de remboursement maîtrisé.
- **Autre prestataire (Mangopay, Lemonway)** : adaptés aux places de marché, mais intégration plus
  lourde et moins documentée pour un délai de deux semaines.

## Conséquences
- La plateforme porte le risque de remboursement et les frais Stripe ; la commission doit les
  couvrir.
- Les fonds restent sur le solde de la plateforme jusqu'au transfert (délai de clôture de 7 jours au
  plus après le dépôt).
- Le compte plateforme Stripe et l'activation de Connect sont à ouvrir dès les jours 1-2 (§8).
- Les appels Stripe passent par une interface, remplacée par un faux en test.

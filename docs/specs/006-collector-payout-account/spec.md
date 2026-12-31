# 006 — Compte de paiement du collecteur (profil collecteur, lot 2)

- Date : 2026-12-31
- Status: Done
- Issue : #16
- Besoin : le candidat collecteur crée son compte de paiement chez Stripe et voit s'il est prêt.
  Validation par l'administrateur (lot 3), versements et emails exclus.
- Sources : CDC §7.III.A et F, §9 « Paiement » ; ADR 0004 et 0008.

## Changelog
- 2026-12-31 — Création. Clément a accepté que les arrêts de validation (spec, plan, tests) soient
  sautés : les choix ci-dessous sont pris par Claude et rappelés dans la PR.

## User stories

### US-1 — Créer son compte de paiement (P1)
1. Given un profil sans compte, Then la page du profil l'affiche « À créer » avec un bouton.
2. When il clique, Then un compte est créé chez Stripe avec sa seule adresse email, son identifiant est
   enregistré, et il arrive sur le parcours hébergé.
3. Given un compte non prêt, Then la page l'affiche « À compléter » ; le bouton reprend le même compte.
4. Given un double clic, Then un seul compte est créé.
5. When il revient de Stripe, Then un message annonce la vérification en cours ; l'état n'a pas changé.
6. When le lien Stripe a expiré, Then il revient à son profil, qui l'invite à reprendre.
7. Given Stripe indisponible, Then un message l'invite à réessayer. Si le compte n'a pas pu être créé, rien
   n'est enregistré ; s'il l'a été mais que le lien échoue, son identifiant est gardé et la reprise le réutilise.

### US-2 — Suivre l'état du compte (P1)
1. Given un webhook signé `account.updated` et un compte apte aux versements chez Stripe, Then le compte
   passe à « Prêt ».
2. Given un compte prêt que Stripe restreint, Then il repasse à « À compléter ».
3. Given un compte prêt, Then un bouton ouvre l'espace Stripe du collecteur.

## Exigences
- FR-1 : seul le titulaire agit sur son compte ; un visiteur va à la connexion, un compte sans profil à la
  candidature, un profil refusé n'a pas accès au bloc.
- FR-2 : chaque action est un POST avec jeton CSRF, limité à 10 par heure et par compte.
- FR-3 : « prêt » = transferts **et** virements actifs. L'état est relu chez Stripe à chaque événement :
  l'ordre d'arrivée des événements ne compte pas.
- FR-4 : le webhook vérifie sa signature avec un secret propre, enregistre l'événement une fois et délègue
  à Messenger. Un compte inconnu ou un autre type d'événement est acquitté sans être enregistré.
- FR-5 : aucune pièce d'identité ni IBAN dans l'application ; le statut du profil et les rôles ne changent pas.

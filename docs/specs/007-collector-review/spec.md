# 007 — Validation des collecteurs par l'administrateur (profil collecteur, lot 3)

- Date : 2026-12-31
- Status: Tests written
- Issue : #19
- Besoin : l'administrateur valide ou refuse une candidature, ou retire une validation ; le candidat est
  prévenu par email et peut corriger une candidature refusée.
- Sources : CDC §7.III.A et F, §7.IV.C ; réponses de Clément du 2026-12-31.

## Changelog
- 2026-12-31 — Création. Clément a accepté que les arrêts de validation (spec, plan, tests) soient
  sautés : les choix pris par Claude sont marqués « choix » et rappelés dans la PR.

## User stories

### US-1 — Trouver les candidatures (P1)
1. Given des profils de tous statuts, When l'admin ouvre « Collecteurs », Then il voit les profils En attente,
   les plus anciens d'abord, par 10.
2. When il filtre par un autre statut, ou par « Tous », Then la liste suit et l'adresse garde le filtre.
3. Given aucun résultat, Then un message l'annonce.
4. When il ouvre une fiche, Then il voit nom, email, commune, rayon, véhicule, SIRET, date de candidature,
   statut, état du compte de paiement et, selon le cas, date et auteur de la validation, ou motif du refus.

### US-2 — Valider (P1)
1. Given un profil En attente au compte de paiement prêt, When l'admin valide, Then le profil est Validé, la date
   et l'admin sont enregistrés, le compte obtient l'accès collecteur et le candidat reçoit un email.
2. Given un compte de paiement non prêt, Then la fiche explique pourquoi et ne propose pas de valider ; une
   requête envoyée quand même ne change rien.

### US-3 — Refuser ou retirer une validation (P1)
1. Given un profil En attente, When l'admin refuse avec un motif, Then le profil est Refusé et le candidat reçoit
   le motif par email.
2. Given un profil Validé, When l'admin retire la validation avec un motif, Then le profil est Refusé, la date et
   l'auteur de la validation sont effacés, l'accès collecteur est coupé dès la requête suivante et le collecteur
   reçoit le motif par email.
3. Given un motif vide ou trop long (plus de 1000 caractères, choix), Then un message l'explique, rien ne change.

### US-4 — Corriger une candidature refusée (P1)
1. Given un profil Refusé, Then son titulaire voit le motif et un lien pour corriger sa candidature.
2. When il la renvoie, SIRET compris, avec la charte acceptée de nouveau (choix), Then le profil repasse En
   attente avec une nouvelle date de candidature ; le motif disparaît, le compte de paiement est conservé.
3. Given un SIRET inchangé, Then il est accepté ; given celui d'un autre compte, Then il est refusé avec un message.
4. Given un profil En attente ou Validé, Then le renvoi est impossible et le SIRET ne change pas.

### US-5 — Compte de paiement à compléter après la validation (P2)
1. Given un collecteur Validé dont le compte n'est plus prêt, Then il garde son statut et son accès, et sa page lui
   demande de compléter son compte.

### US-6 — Attendre la fin d'une panne (P2)
1. Given un traitement en arrière-plan qui échoue, Then il est repris 7 fois, sur une quinzaine d'heures, avant
   d'être mis de côté.

## Cas limites
- Deux admins, ou un double clic : la première décision compte, la seconde affiche « déjà traitée » ; un seul email.
- L'état du compte de paiement change pendant la validation : la décision lit l'état le plus récent.
- Une décision impossible dans le statut actuel ramène à la fiche avec un message.
- Un collecteur validé connecté peut devoir se reconnecter pour obtenir son accès : l'email le dit (choix).

## Exigences
- FR-1 : réservé aux administrateurs : visiteur → connexion, autre compte → 403.
- FR-2 : chaque décision est un POST avec jeton CSRF. Le motif se saisit sur une page dédiée qui sert de
  confirmation (choix).
- FR-3 : chaque décision est journalisée : qui, quoi (statut avant et après, motif), quand.
- FR-4 : valider exige un compte de paiement prêt, vérifié au moment de la décision.
- FR-5 : seul le titulaire d'un profil Refusé renvoie sa candidature.
- FR-6 : le motif est affiché comme du texte, jamais interprété.
- FR-7 : les autres rôles du compte (administrateur) ne changent pas.

## Hors lot
Interdire d'accepter une demande quand le compte n'est plus prêt et l'effet d'un retrait sur les collectes en cours
(parcours collecteur), utilisateurs, tableau de bord, email aux admins à chaque candidature.
